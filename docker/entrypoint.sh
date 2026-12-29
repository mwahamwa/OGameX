#!/bin/sh

# Disable core dumps inside containers to avoid multi-hundred-megabyte core files on disk
ulimit -c 0 2>/dev/null || true

role=${CONTAINER_ROLE:-none}

if [ ! -f /var/www/.env ]; then
    if [ -f /var/www/.env.example ]; then
        cp /var/www/.env.example /var/www/.env
        echo ".env file not found, copied .env.example to .env"
    else
        echo "Error: .env and .env.example files not found. Please create an .env file." >&2
        exit 1
    fi
fi

# Extract environment information
is_production=false
if grep -q "^APP_ENV=production" .env; then
    is_production=true
fi

# Configure Git to trust the working directory
git config --global --add safe.directory /var/www

if [ "$role" = "scheduler" ]; then
    last_schedule_ts=0
    while true; do
        now_ts=$(date +%s)
        if [ $((now_ts - last_schedule_ts)) -ge 60 ]; then
            php /var/www/artisan schedule:run --verbose --no-interaction &
            last_schedule_ts="$now_ts"
        fi

        bot_every_sec=$(grep -E '^BOT_RUN_EVERY_SECONDS=' /var/www/.env 2>/dev/null | tail -n 1 | cut -d '=' -f 2 | tr -d '[:space:]\r"')
        bot_every_sec="${bot_every_sec:-${BOT_RUN_EVERY_SECONDS:-0}}"
        if [ -n "$bot_every_sec" ] && [ "$bot_every_sec" -gt 0 ] 2>/dev/null && [ "$bot_every_sec" -lt 60 ]; then
            php /var/www/artisan bot:run --no-interaction >/dev/null 2>&1 || true
            sleep "$bot_every_sec"
        else
            sleep 60
        fi
    done
elif [ "$role" = "queue" ]; then
    fleet_workers="${QUEUE_WORKERS_FLEET:-1}"
    default_workers="${QUEUE_WORKERS_DEFAULT:-1}"
    bot_workers="${QUEUE_WORKERS_BOTS:-1}"
    queue_sleep="${QUEUE_WORKER_SLEEP:-3}"
    # Note: Laravel queue:work --rest is in SECONDS (not milliseconds); keep at 1s so workers never fall behind cron dispatch.
    queue_rest="${QUEUE_WORKER_REST:-1}"
    echo "Starting tuned queue worker pools (fleet=${fleet_workers}, default=${default_workers}, bots=${bot_workers})..."

    # Fleet arrivals & combat simulations (database driver)
    i=1
    while [ "$i" -le "$fleet_workers" ]; do
        while true; do
            php /var/www/artisan queue:work database --queue=fleet-arrivals,fleet-arrivals-heavy --sleep="$queue_sleep" --rest="$queue_rest" --max-jobs=200 --max-time=1800 --memory=256 --timeout=120 --verbose --no-interaction || true
            sleep 1
        done &
        i=$((i + 1))
    done

    # Default database queue (notifications, user actions; only fall back to fleet lanes if no dedicated fleet workers exist)
    default_queues="default"
    if [ "$fleet_workers" -le 0 ] 2>/dev/null; then
        default_queues="default,fleet-arrivals,fleet-arrivals-heavy"
    fi
    i=1
    while [ "$i" -le "$default_workers" ]; do
        while true; do
            php /var/www/artisan queue:work database --queue="$default_queues" --sleep="$queue_sleep" --rest="$queue_rest" --max-jobs=200 --max-time=1800 --memory=256 --timeout=120 --verbose --no-interaction || true
            sleep 1
        done &
        i=$((i + 1))
    done

    # Autonomous AI bot cycles in memory (Valkey / redis driver)
    i=1
    while [ "$i" -le "$bot_workers" ]; do
        while true; do
            php /var/www/artisan queue:work redis --queue=bots --sleep="$queue_sleep" --rest="$queue_rest" --max-jobs=200 --max-time=1800 --memory=256 --timeout=300 --verbose --no-interaction || true
            sleep 1
        done &
        i=$((i + 1))
    done
    wait
elif [ "$role" = "reverb" ]; then
    php /var/www/artisan reverb:start --host="${REVERB_SERVER_HOST:-0.0.0.0}" --port="${REVERB_SERVER_PORT:-8090}"
elif [ "$role" = "app" ]; then
    # Check APP_ENV and run appropriate composer install (keep dev tools if SERVICE_TAGS is dev)
    if [ "$is_production" = true ] && [ "$SERVICE_TAGS" != "dev" ]; then
        echo "Production environment detected. Running composer install --no-dev..."
        composer install --no-dev
    else
        echo "Development environment detected. Running composer install..."
        composer install
    fi

    # Generate APP_KEY if not set or empty in the .env file
    app_key=$(grep -E "^APP_KEY=" .env | cut -d '=' -f2 | tr -d '[:space:]' | tr -d '\r')
    if [ -z "$app_key" ]; then
        echo "APP_KEY is empty or not set. Generating a new key..."
        php artisan key:generate --force
    else
        echo "APP_KEY is set to: $app_key"
    fi

    # Compile rust modules only when a crate's FFI library is missing or that crate's own sources are newer
    chmod +x ./rust/compile.sh
    need_rust_build=0
    if [ ! -f /var/www/storage/rust-libs/libbattle_engine_ffi.so ] \
        || [ -n "$(find /var/www/rust/battle_engine_ffi -maxdepth 3 \( -name '*.rs' -o -name 'Cargo.toml' \) -newer /var/www/storage/rust-libs/libbattle_engine_ffi.so 2>/dev/null)" ]; then
        need_rust_build=1
    fi
    if [ ! -f /var/www/storage/rust-libs/libbot_ai_ffi.so ] \
        || [ -n "$(find /var/www/rust/bot_ai_ffi -maxdepth 3 \( -name '*.rs' -o -name 'Cargo.toml' \) -newer /var/www/storage/rust-libs/libbot_ai_ffi.so 2>/dev/null)" ]; then
        need_rust_build=1
    fi
    if [ "$need_rust_build" -eq 1 ]; then
        ./rust/compile.sh
    fi

    # Ensure storage and bootstrap/cache directories have correct ownership for www-data
    chown -R www-data:www-data /var/www/storage /var/www/bootstrap/cache

    # Run migrations as www-data to ensure log files are created with correct ownership
    su -s /bin/sh -c "php artisan migrate --force" www-data

    # Only run caching in production (as www-data to ensure correct file ownership)
    if [ "$is_production" = true ]; then
        echo "Production environment: Caching configurations..."
        su -s /bin/sh -c "php artisan cache:clear && php artisan config:cache && php artisan route:cache && php artisan view:cache" www-data
    fi

    if [ "${OCTANE_ENABLE:-1}" = "1" ]; then
        # Prefer patched system FrankenPHP binary from image (dunglas/frankenphp:1.14.2-php8.5);
        # avoid stale /var/www/frankenphp binaries overriding PATH.
        if ! command -v frankenphp >/dev/null 2>&1 && [ ! -f /var/www/frankenphp ]; then
            FP_VER="${FRANKENPHP_VERSION:-v1.14.2}"
            FP_ARCH="$(uname -m)"
            [ "$FP_ARCH" = "arm64" ] && FP_ARCH="aarch64"
            echo "FrankenPHP binary not found, downloading pinned ${FP_VER} (${FP_ARCH})..."
            if curl -fsSL "https://github.com/php/frankenphp/releases/download/${FP_VER}/frankenphp-linux-${FP_ARCH}" -o /var/www/frankenphp.tmp; then
                chmod +x /var/www/frankenphp.tmp && mv /var/www/frankenphp.tmp /var/www/frankenphp
            else
                rm -f /var/www/frankenphp.tmp
                php artisan octane:install --server=frankenphp --no-interaction
            fi
        fi
        echo "Starting Laravel Octane (FrankenPHP: $(frankenphp version 2>/dev/null | head -n1 || echo local)) on port 8000..."
        exec php artisan octane:start --server=frankenphp --host=0.0.0.0 --port=8000 --workers="${OCTANE_WORKERS:-auto}" --max-requests="${OCTANE_MAX_REQUESTS:-500}"
    else
        echo "Starting standard PHP-FPM on port 9000..."
        exec php-fpm
    fi
else
    echo "Could not match the container role \"$role\""
    exit 1
fi