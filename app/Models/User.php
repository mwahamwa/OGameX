<?php

namespace OGame\Models;

use Database\Factories\UserFactory;
use DateTimeInterface;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Notifications\DatabaseNotificationCollection;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Date;
use Lab404\Impersonate\Models\Impersonate;
use Laravel\Fortify\TwoFactorAuthenticatable;
use OGame\Enums\CharacterClass;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\Traits\HasRoles;
use Throwable;

/**
 * @property int $id
 * @property string $username
 * @property string $email
 * @property string $password
 * @property string|null $two_factor_secret
 * @property string|null $two_factor_recovery_codes
 * @property string|null $two_factor_confirmed_at
 * @property string $lang
 * @property string|null $last_ip
 * @property string|null $time
 * @property string|null $register_ip
 * @property string|null $register_time
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property int|null $planet_current
 * @property int $planet_sort
 * @property int $planet_sort_order
 * @property int $dark_matter
 * @property int $tactical_retreat_ratio
 * @property Carbon|null $dark_matter_last_regen
 * @property bool $vacation_mode
 * @property Carbon|null $vacation_mode_activated_at
 * @property Carbon|null $vacation_mode_until
 * @property int|null $character_class
 * @property bool $character_class_free_used
 * @property Carbon|null $character_class_changed_at
 * @property int $military_units_destroyed_points
 * @property int $military_units_lost_points
 * @property Carbon|null $officer_commander_until
 * @property Carbon|null $officer_admiral_until
 * @property Carbon|null $officer_engineer_until
 * @property Carbon|null $officer_geologist_until
 * @property Carbon|null $officer_technocrat_until
 * @property array<int>|null $directives_collected
 * @property array<int>|null $directives_chapters_collected
 * @property array<string, mixed>|null $daily_tasks
 * @property string|null $daily_tasks_date
 * @property int $daily_tasks_points
 * @property array<int>|null $daily_tasks_claimed_milestones
 * @property array<string, mixed>|null $achievements
 * @property int $achievement_points
 * @property int $artifacts
 * @property array<string, mixed>|null $lifeform_discoveries
 * @property string|null $avatar_badge
 * @property int|null $alliance_id
 * @property Carbon|null $alliance_left_at
 * @property array<int, int>|string|null $lifeform_xp
 * @property-read DatabaseNotificationCollection<int, DatabaseNotification> $notifications
 * @property-read int|null $notifications_count
 * @property-read UserTech|null $tech
 * @property-read Collection<int, Planet> $planets
 * @property-read Alliance|null $alliance
 * @method static UserFactory factory($count = null, $state = [])
 * @method static Builder|User newModelQuery()
 * @method static Builder|User newQuery()
 * @method static Builder|User query()
 * @method static Builder|User whereCreatedAt($value)
 * @method static Builder|User whereEmail($value)
 * @method static Builder|User whereId($value)
 * @method static Builder|User whereLang($value)
 * @method static Builder|User whereLastIp($value)
 * @method static Builder|User wherePassword($value)
 * @method static Builder|User wherePlanetCurrent($value)
 * @method static Builder|User whereRegisterIp($value)
 * @method static Builder|User whereRegisterTime($value)
 * @method static Builder|User whereTime($value)
 * @method static Builder|User whereTwoFactorConfirmedAt($value)
 * @method static Builder|User whereTwoFactorRecoveryCodes($value)
 * @method static Builder|User whereTwoFactorSecret($value)
 * @method static Builder|User whereUpdatedAt($value)
 * @method static Builder|User whereUsername($value)
 * @property-read Collection<int, Permission> $permissions
 * @property-read int|null $permissions_count
 * @property-read Collection<int, Role> $roles
 * @property-read int|null $roles_count
 * @method static Builder|User permission($permissions, $without = false)
 * @method static Builder|User role($roles, $guard = null, $without = false)
 * @method static Builder|User withoutPermission($permissions)
 * @method static Builder|User withoutRole($roles, $guard = null)
 * @property string|null $username_updated_at
 * @property string|null $bot_profile
 * @property bool $disable_discovery_warning
 * @property array<string, mixed>|null $options
 * @property string|null $bot_sub_type
 * @property Carbon|null $outlaw_until
 * @method static Builder|User whereUsernameUpdatedAt($value)
 * @mixin \Eloquent
 */
#[Fillable([
    'username', 'email', 'password', 'lang', 'espionage_probes_amount', 'is_bot', 'bot_profile', 'bot_sub_type',
    'daily_tasks', 'daily_tasks_date', 'daily_tasks_points', 'daily_tasks_claimed_milestones', 'achievements', 'achievement_points', 'avatar_badge',
    'disable_discovery_warning', 'activate_autofocus', 'options', 'outlaw_until', 'planet_sort', 'planet_sort_order',
])]
#[Hidden([
    'password',
    'two_factor_secret',
    'two_factor_recovery_codes',
])]
class User extends Authenticatable
{
    use HasFactory;
    use HasRoles;
    use Impersonate;
    use Notifiable;
    use TwoFactorAuthenticatable;

    /**
     * Disable use of default "remember_token" laravel behavior.
     * @var bool
     */
    public $remember_token = false;

    /**
     * Boot method to attach model events.
     */
    protected static function boot(): void
    {
        parent::boot();

        static::created(function (User $user) {
            if ($user->username === 'Legor') {
                return;
            }

            $nonLegorUserCount = User::where('username', '!=', 'Legor')->where('id', '!=', $user->id)->count();

            if ($nonLegorUserCount === 0) {
                $user->assignRole('admin');
                $user->username = 'Admin';
                $user->save();
            }
        });
    }

    /**
     * Check if the user is a bot.
     */
    public function isBot(): bool
    {
        return (bool) $this->is_bot;
    }

    /**
     * Scope a query to only include bot accounts.
     *
     * @param Builder<User> $query
     * @return Builder<User>
     */
    #[Scope]
    protected function bots(Builder $query): Builder
    {
        return $query->where('is_bot', true);
    }

    /**
     * Scope a query to only include real human players (non-bots).
     *
     * @param Builder<User> $query
     * @return Builder<User>
     */
    #[Scope]
    protected function realPlayers(Builder $query): Builder
    {
        return $query->where('is_bot', false);
    }

    /**
     * Get the user tech record associated with the user.
     *
     * @return HasOne
     */
    public function tech(): HasOne
    {
        return $this->hasOne(UserTech::class);
    }

    /**
     * Get the planets for the user.
     *
     * @return HasMany<Planet, $this>
     */
    public function planets(): HasMany
    {
        return $this->hasMany(Planet::class);
    }

    /**
     * Get the dark matter transactions for the user.
     *
     * @return HasMany
     */
    public function darkMatterTransactions()
    {
        return $this->hasMany(DarkMatterTransaction::class);
    }

    /**
     * Get the highscore record associated with the user.
     *
     * @return HasOne
     */
    public function highscore(): HasOne
    {
        return $this->hasOne(Highscore::class, 'player_id');
    }

    /**
     * Get the alliance that the user belongs to.
     *
     * @return BelongsTo<Alliance, $this>
     */
    public function alliance(): BelongsTo
    {
        return $this->belongsTo(Alliance::class, 'alliance_id');
    }

    /**
     * Check if the user is currently online.
     * A user is considered online if they were active within the last 15 minutes.
     *
     * @return bool
     */
    public function isOnline(): bool
    {
        if (!$this->time) {
            return false;
        }

        $lastActivity = (int)$this->time;
        $currentTime = time();
        $timeDifference = $currentTime - $lastActivity;

        return $timeDifference <= 900;
    }

    /**
     * Get the user's character class as an enum.
     *
     * @return CharacterClass|null
     */
    public function getCharacterClassEnum(): CharacterClass|null
    {
        if ($this->character_class === null) {
            return null;
        }

        return CharacterClass::tryFrom($this->character_class);
    }

    /**
     * Check if user is a Collector.
     *
     * @return bool
     */
    public function isCollector(): bool
    {
        return $this->character_class === CharacterClass::COLLECTOR->value;
    }

    /**
     * Check if user is a General.
     *
     * @return bool
     */
    public function isGeneral(): bool
    {
        return $this->character_class === CharacterClass::GENERAL->value;
    }

    /**
     * Check if user is a Discoverer.
     *
     * @return bool
     */
    public function isDiscoverer(): bool
    {
        return $this->character_class === CharacterClass::DISCOVERER->value;
    }

    /**
     * Check if user has a character class selected.
     *
     * @return bool
     */
    public function hasCharacterClass(): bool
    {
        return $this->character_class !== null;
    }

    /**
     * All ban records for this user.
     *
     * @return HasMany
     */
    public function bans(): HasMany
    {
        return $this->hasMany(Ban::class);
    }

    /**
     * Returns the current active ban, or null if the user is not banned.
     *
     * @return Ban|null
     */
    public function currentBan(): Ban|null
    {
        /** @var Ban|null $ban */
        $ban = $this->bans()
            ->where('canceled', false)
            ->where(function ($q) {
                $q->whereNull('banned_until')
                    ->orWhere('banned_until', '>', now());
            })
            ->latest()
            ->first();

        return $ban;
    }

    /**
     * Check if the user is currently banned.
     */
    public function isBanned(): bool
    {
        return $this->bans()
            ->where('canceled', false)
            ->where(function ($q) {
                $q->whereNull('banned_until')
                    ->orWhere('banned_until', '>', now());
            })
            ->exists();
    }

    /**
     * Only admins can impersonate other users.
     */
    public function canImpersonate(): bool
    {
        return $this->hasRole('admin');
    }

    /**
     * Users can be impersonated except when they are the same as the impersonator (enforced in UI).
     */
    public function canBeImpersonated(): bool
    {
        return true;
    }

    /**
     * Check whether an officer is active.
     */
    public function hasOfficer(string $type): bool
    {
        $map = [
            'geologe' => 'geologist',
            'ingenieur' => 'engineer',
            'commandeur' => 'commander',
            'amiral' => 'admiral',
            'technocrate' => 'technocrat',
        ];

        $typeKey = $map[strtolower($type)] ?? strtolower($type);

        $possibleKeys = [
            'officer_' . $typeKey . '_until',
            'officer_' . $typeKey,
            $typeKey . '_until',
            $typeKey,
        ];

        foreach ($possibleKeys as $key) {
            $val = $this->getAttribute($key);
            if ($val !== null && $val !== false && $val !== 0 && $val !== '0') {
                if ($val instanceof DateTimeInterface) {
                    if ($val > Date::now()) {
                        return true;
                    }
                } elseif (is_numeric($val)) {
                    if ((int)$val > time()) {
                        return true;
                    }
                } elseif (is_string($val)) {
                    try {
                        if (Date::parse($val)->isFuture()) {
                            return true;
                        }
                    } catch (Throwable) {
                        // ignore invalid date strings
                    }
                } elseif (is_bool($val) && $val) {
                    return true;
                }
            }
        }

        return false;
    }

    public function hasCommander(): bool
    {
        return $this->hasOfficer('commander');
    }

    public function hasAdmiral(): bool
    {
        return $this->hasOfficer('admiral');
    }

    public function hasEngineer(): bool
    {
        return $this->hasOfficer('engineer');
    }

    public function hasGeologist(): bool
    {
        return $this->hasOfficer('geologist');
    }

    public function hasTechnocrat(): bool
    {
        return $this->hasOfficer('technocrat');
    }

    public function hasCommandStaff(): bool
    {
        return $this->hasOfficer('commander')
            && $this->hasOfficer('admiral')
            && $this->hasOfficer('engineer')
            && $this->hasOfficer('geologist')
            && $this->hasOfficer('technocrat');
    }

    public function hasCommandingStaff(): bool
    {
        return $this->hasCommandStaff();
    }

    public function getMineProductionMultiplier(): float
    {
        $multiplier = 1.0;
        if ($this->hasOfficer('geologist')) {
            $multiplier += 0.10;
        }
        if ($this->hasCommandStaff()) {
            $multiplier += 0.02;
        }
        return $multiplier;
    }

    public function getEnergyProductionMultiplier(): float
    {
        $multiplier = 1.0;
        if ($this->hasOfficer('engineer')) {
            $multiplier += 0.10;
        }
        if ($this->hasCommandStaff()) {
            $multiplier += 0.02;
        }
        return $multiplier;
    }

    public function getFleetSlotsBonus(): int
    {
        $bonus = 0;
        if ($this->hasOfficer('admiral')) {
            $bonus += 2;
        }
        if ($this->hasCommandStaff()) {
            $bonus += 1;
        }
        return $bonus;
    }

    public function getExpeditionSlotsBonus(): int
    {
        $bonus = 0;
        if ($this->hasOfficer('admiral')) {
            $bonus += 1;
        }
        return $bonus;
    }

    public function getEspionageLevelBonus(): int
    {
        $bonus = 0;
        if ($this->hasOfficer('technocrat')) {
            $bonus += 2;
        }
        if ($this->hasCommandStaff()) {
            $bonus += 1;
        }
        return $bonus;
    }

    public function getResearchTimeMultiplier(): float
    {
        return $this->hasOfficer('technocrat') ? 0.75 : 1.0;
    }

    public function getDefenseLossMultiplier(): float
    {
        return $this->hasOfficer('engineer') ? 0.50 : 1.0;
    }

    /**
     * Get player's current honor points.
     */
    public function getHonorPoints(): int
    {
        return (int) ($this->honor_points ?? 0);
    }

    /**
     * Check if player has bandit / outlaw status (active outlaw_until or <= -500 HP).
     */
    public function isOutlaw(): bool
    {
        if ($this->outlaw_until !== null && $this->outlaw_until->isFuture()) {
            return true;
        }

        return $this->getHonorPoints() <= -500;
    }

    /**
     * Set the outlaw status until a specified number of days in the future.
     */
    public function setOutlaw(int $days = 7): void
    {
        $this->outlaw_until = Date::now()->addDays($days);
        $this->save();
    }

    /**
     * Get all titles unlocked by the user.
     */
    public function titles(): HasMany
    {
        return $this->hasMany(UserTitle::class, 'user_id');
    }

    /**
     * Get the active title of the user.
     */
    public function activeTitle(): HasOne
    {
        return $this->hasOne(UserTitle::class, 'user_id')->where('is_active', true);
    }

    /**
     * The attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'is_bot' => 'boolean',
            'vacation_mode' => 'boolean',
            'vacation_mode_activated_at' => 'datetime',
            'vacation_mode_until' => 'datetime',
            'outlaw_until' => 'datetime',
            'dark_matter_last_regen' => 'datetime',
            'character_class_free_used' => 'boolean',
            'character_class_changed_at' => 'datetime',
            'alliance_left_at' => 'datetime',
            'officer_commander_until' => 'datetime',
            'officer_admiral_until' => 'datetime',
            'officer_engineer_until' => 'datetime',
            'officer_geologist_until' => 'datetime',
            'officer_technocrat_until' => 'datetime',
            'directives_collected' => 'array',
            'directives_chapters_collected' => 'array',
            'daily_tasks' => 'array',
            'daily_tasks_points' => 'integer',
            'daily_tasks_claimed_milestones' => 'array',
            'achievements' => 'array',
            'achievement_points' => 'integer',
            'artifacts' => 'integer',
            'lifeform_discoveries' => 'array',
            'activate_autofocus' => 'boolean',
            'options' => 'array',
            'planet_sort' => 'integer',
            'planet_sort_order' => 'integer',
        ];
    }

    /**
     * Default preference values for extensible JSON user options.
     *
     * @return array<string, bool|int>
     */
    public static function defaultOptions(): array
    {
        return [
            'disable_chat_bar' => false,
            'disable_outlaw_warning' => false,
            'show_mobile_version' => false,
            'show_old_dropdowns' => false,
            'events_show' => 1,
            'show_detail_overlay' => true,
            'animated_sliders' => true,
            'animated_overview' => true,
            'popups_notices' => false,
            'popups_combatreport' => false,
            'spio_report_pictures' => false,
            'msg_results_per_page' => 10,
            'auctioneer_notifications' => true,
            'economy_notifications' => false,
            'show_activity_minutes' => true,
            'preserve_system_on_planet_change' => false,
        ];
    }

    /**
     * Merge saved options with defaults.
     *
     * @return array<string, bool|int>
     */
    public function getOptionsWithDefaults(): array
    {
        return array_merge(self::defaultOptions(), is_array($this->options) ? $this->options : []);
    }

    /**
     * Read a single user option with fallback to defaults.
     */
    public function getOption(string $key, mixed $default = null): mixed
    {
        $merged = $this->getOptionsWithDefaults();

        return array_key_exists($key, $merged) ? $merged[$key] : $default;
    }
}
