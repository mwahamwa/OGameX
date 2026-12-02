#!/bin/sh

export RUSTFLAGS="${RUSTFLAGS:--C target-cpu=native}"

# On memory-constrained containers (e.g. prod ARM64 1.5 GiB cgroup limit),
# compiling tract-onnx with parallel jobs or LTO=thin/fat triggers SIGKILL OOM.
# Detect cgroup v2/v1 limit or host MemTotal and throttle Cargo automatically.
MEM_LIMIT_KB=$(awk '/MemTotal/ {print $2}' /proc/meminfo 2>/dev/null || echo 0)
for cg_file in /sys/fs/cgroup/memory.max /sys/fs/cgroup/memory/memory.limit_in_bytes; do
    if [ -f "$cg_file" ]; then
        CG_MAX=$(cat "$cg_file" 2>/dev/null || echo "max")
        case "$CG_MAX" in
            ''|*[!0-9]*) ;;
            *)
                # Ignore unconstrained cgroup v1 sentinel values (>= 1 TiB)
                if [ "$CG_MAX" -lt 1099511627776 ]; then
                    CG_KB=$((CG_MAX / 1024))
                    if [ "$CG_KB" -lt "$MEM_LIMIT_KB" ] || [ "$MEM_LIMIT_KB" -eq 0 ]; then
                        MEM_LIMIT_KB="$CG_KB"
                    fi
                fi
                ;;
        esac
    fi
done

if [ "$MEM_LIMIT_KB" -gt 0 ] && [ "$MEM_LIMIT_KB" -lt 3145728 ]; then
    export CARGO_BUILD_JOBS="${CARGO_BUILD_JOBS:-1}"
    export CARGO_PROFILE_RELEASE_LTO="${CARGO_PROFILE_RELEASE_LTO:-false}"
    export CARGO_PROFILE_RELEASE_CODEGEN_UNITS="${CARGO_PROFILE_RELEASE_CODEGEN_UNITS:-16}"
    export CARGO_PROFILE_RELEASE_OPT_LEVEL="${CARGO_PROFILE_RELEASE_OPT_LEVEL:-2}"
    echo "Low-RAM mode enabled (${MEM_LIMIT_KB} KB): jobs=${CARGO_BUILD_JOBS}, lto=${CARGO_PROFILE_RELEASE_LTO}, codegen-units=${CARGO_PROFILE_RELEASE_CODEGEN_UNITS}"
fi

# Compile the production battle engine library in its own cargo invocation.
# A workspace-wide build would unify features across all member crates, so any
# debug/test crate enabling e.g. memory-metrics would silently compile that
# feature into the production .so as well.
echo "Compiling battle_engine_ffi (production)..."
if ! cargo build "--manifest-path=rust/Cargo.toml" "--release" "-p" "battle_engine_ffi"; then
    echo "ERROR: Rust compilation failed!"
    exit 1
fi

# Copy the compiled rust libraries to the storage/rust-libs directory.
# Use --remove-destination to unlink the destination before writing, preventing
# in-memory mmap corruption in running queue workers and php-fpm processes.
if [ -f rust/target/release/libbattle_engine_ffi.so ]; then
    cp --remove-destination rust/target/release/libbattle_engine_ffi.so storage/rust-libs/
    echo "Copied libbattle_engine_ffi.so"
else
    echo "ERROR: libbattle_engine_ffi.so not found after compilation!"
    exit 1
fi

echo "Compiling bot_ai_ffi (production)..."
if [ "$MEM_LIMIT_KB" -gt 0 ] && [ "$MEM_LIMIT_KB" -lt 3145728 ]; then
    echo "NOTE: Low-RAM sequential build active — expect ~25 min on ARM64 (prod .196) due to tract-onnx."
else
    echo "NOTE: Expect ~2-3 min on x86_64 (first build) / a few seconds when cached."
fi
BOT_AI_BUILD_START=$(date +%s)
if ! cargo build "--manifest-path=rust/Cargo.toml" "--release" "-p" "bot_ai_ffi"; then
    echo "ERROR: Rust bot_ai_ffi compilation failed!"
    exit 1
fi
BOT_AI_BUILD_END=$(date +%s)
echo "Compiled bot_ai_ffi in $((BOT_AI_BUILD_END - BOT_AI_BUILD_START))s"

if [ -f rust/target/release/libbot_ai_ffi.so ]; then
    cp --remove-destination rust/target/release/libbot_ai_ffi.so storage/rust-libs/
    echo "Copied libbot_ai_ffi.so"
else
    echo "ERROR: libbot_ai_ffi.so not found after compilation!"
    exit 1
fi

# Compile secondary workspace members (test_ffi, battle_engine_debug) on first build or when --all is passed.
if [ "${1:-}" = "--all" ] || [ ! -f storage/rust-libs/libtest_ffi.so ]; then
    echo "Compiling Rust workspace..."
    if ! cargo build "--manifest-path=rust/Cargo.toml" "--release"; then
        echo "ERROR: Rust compilation failed!"
        exit 1
    fi

    if [ -f rust/target/release/libtest_ffi.so ]; then
        cp --remove-destination rust/target/release/libtest_ffi.so storage/rust-libs/
        echo "Copied libtest_ffi.so"
    fi
fi

echo "Rust compilation completed successfully!"
