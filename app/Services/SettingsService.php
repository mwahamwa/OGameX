<?php

namespace OGame\Services;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Date;
use Modules\GalacticEvents\Services\GalacticEventService;
use OGame\Factories\GameMissionFactory;
use OGame\GameConstants\UniverseConstants;
use OGame\Models\Setting;

/**
 * Class SettingsService.
 *
 * SettingsService object.
 *
 * @package OGame\Services
 */
class SettingsService
{
    private const CACHE_KEY = 'server_settings_all';

    /**
     * Array of setting values keyed by setting key.
     *
     * @var array<string, string>
     */
    private array $settings = [];

    /**
     * SettingsService constructor.
     */
    public function __construct()
    {
    }

    /**
     * Clear the per-instance in-memory settings cache so long-lived Octane/queue
     * workers pick up updated settings from Redis/DB on the next request or job.
     */
    public function clearCache(): void
    {
        $this->settings = [];
    }

    /**
     * Load all settings from cache/database and store locally.
     *
     * @return void
     */
    private function loadFromDatabase(): void
    {
        /** @var array<string, string> $cached */
        $cached = Cache::remember(self::CACHE_KEY, 3600, function (): array {
            $settings = [];
            foreach (Setting::all() as $setting) {
                $settings[$setting->key] = (string) $setting->value;
            }

            return $settings;
        });

        $this->settings = $cached;
    }

    /**
     * Get a setting value by key.
     *
     * @param string $key
     * @param string|int $default
     * @return string
     */
    public function get(string $key, string|int $default = ''): string
    {
        // When a setting is accessed, load everything from database.
        // We do it here instead of in constructor so call to database
        // is only made when something on the page actually accesses
        // a settings value.
        if (empty($this->settings)) {
            $this->loadFromDatabase();
        }

        // If it doesn't exist, return default.
        if (!isset($this->settings[$key])) {
            return (string)$default;
        }

        return $this->settings[$key];
    }

    /**
     * Set a setting value by key.
     *
     * @param string $key
     * @param string|int $value
     * @return void
     */
    public function set(string $key, string|int $value): void
    {
        // When a setting is accessed, load everything from database.
        // We do it here instead of in constructor so call to database
        // is only made when something on the page actually accesses
        // a settings value.
        if (empty($this->settings)) {
            $this->loadFromDatabase();
        }

        // Normalize to string so int/float request values compare correctly with DB strings.
        $value = (string)$value;

        // Check if to be saved value is actually different from current one.
        $currentValue = $this->get($key, '');
        if ($currentValue !== '' && $currentValue === $value) {
            // To be saved value is same as current value, skip update to prevent unnecessary db call.
            return;
        }

        Setting::updateOrCreate(['key' => $key], ['value' => $value]);
        $this->settings[$key] = $value;
        Cache::forget(self::CACHE_KEY);
    }

    /**
     * Returns the fleet speed setting.
     *
     * @return int
     */
    public function fleetSpeed(): int
    {
        return (int)$this->get('fleet_speed', 1);
    }

    /**
     * Returns the war fleet speed setting.
     *
     * @return int
     */
    public function fleetSpeedWar(): int
    {
        return (int)$this->get('fleet_speed_war', 1);
    }

    /**
     * Returns the holding fleet speed setting.
     *
     * @return int
     */
    public function fleetSpeedHolding(): int
    {
        return (int)$this->get('fleet_speed_holding', 1);
    }

    /**
     * Returns the peaceful fleet speed setting.
     *
     * @return int
     */
    public function fleetSpeedPeaceful(): int
    {
        return (int)$this->get('fleet_speed_peaceful', 1);
    }

    /**
     * Returns the fleet speed setting.
     *
     * @return int
     */
    public function economySpeed(): int
    {
        return (int)$this->get('economy_speed', 1);
    }

    /**
     * Returns the fleet speed setting.
     *
     * @return int
     */
    public function researchSpeed(): int
    {
        return (int)$this->get('research_speed', 1);
    }

    /**
     * Returns the construction speed setting.
     *
     * @return int
     */
    public function constructionSpeed(): int
    {
        return max(1, (int)$this->get('construction_speed', 1));
    }

    /**
     * Returns whether the minimum 1-second construction time is enabled.
     *
     * @return bool
     */
    public function minimumConstructionTimeOn(): bool
    {
        return (bool)$this->get('minimum_construction_time_on', 1);
    }

    /**
     * Returns the basic income metal setting.
     *
     * @return int
     */
    public function basicIncomeMetal(): int
    {
        return (int)$this->get('basic_income_metal', 30);
    }

    /**
     * Returns the basic income crystal setting.
     *
     * @return int
     */
    public function basicIncomeCrystal(): int
    {
        return (int)$this->get('basic_income_crystal', 15);
    }

    /**
     * Returns the basic income deuterium setting.
     *
     * @return int
     */
    public function basicIncomeDeuterium(): int
    {
        return (int)$this->get('basic_income_deuterium', 0);
    }

    /**
     * Returns the basic income energy setting.
     *
     * @return int
     */
    public function basicIncomeEnergy(): int
    {
        return (int)$this->get('basic_income_energy', 0);
    }

    /**
     * Returns the amount of planets that should be created for a new player
     * upon registration. Defaults to 1.
     *
     * @return int
     */
    public function registrationPlanetAmount(): int
    {
        return (int)$this->get('registration_planet_amount', 1);
    }

    /**
     * Returns the amount of planet fields bonus given upon planet creation.
     *
     * @return int
     */
    public function planetFieldsBonus(): int
    {
        return (int)$this->get('planet_fields_bonus', 0);
    }

    /**
     * Returns the amount of dark matter given for a new player.
     *
     * Uses dark_matter_initial (seeded / used by UserObserver). Falls back to
     * legacy dark_matter_bonus for older installs that only have that key.
     *
     * @return int
     */
    public function darkMatterBonus(): int
    {
        $initial = $this->get('dark_matter_initial', '');
        if ($initial !== '') {
            return (int)$initial;
        }

        return (int)$this->get('dark_matter_bonus', 8000);
    }

    /**
     * Allowed universe deuterium consumption multipliers (classic OGame options).
     *
     * @var list<float>
     */
    public const array DEUTERIUM_CONSUMPTION_OPTIONS = [0.5, 0.6, 0.7, 0.8, 0.9, 1.0];

    /**
     * Returns whether espionage probes have cargo capacity enabled.
     * When enabled, each probe has a cargo capacity of 5. Default is off.
     *
     * @return bool
     */
    public function espionageProbeCapacityOn(): bool
    {
        return (bool)$this->get('espionage_probe_capacity_on', 0);
    }

    /**
     * Returns the effective espionage probe cargo capacity for this universe.
     * Zero when the setting is off; classic OGame grants 5 when enabled.
     */
    public function espionageProbeCargoCapacity(): int
    {
        if (!$this->espionageProbeCapacityOn()) {
            return 0;
        }

        return UniverseConstants::ESPIONAGE_PROBE_CARGO_CAPACITY;
    }

    /**
     * Returns the universe-wide deuterium consumption multiplier for fleets.
     * Allowed values typically range from 0.5 to 1.0. Default is 1.0.
     *
     * @return float
     */
    public function deuteriumConsumption(): float
    {
        return self::normalizeDeuteriumConsumption((float)$this->get('deuterium_consumption', '1.0'));
    }

    /**
     * Snap a deuterium consumption value to the nearest allowed option (default 1.0).
     */
    public static function normalizeDeuteriumConsumption(float $value): float
    {
        foreach (self::DEUTERIUM_CONSUMPTION_OPTIONS as $option) {
            if (abs($value - $option) < 0.001) {
                return $option;
            }
        }

        return 1.0;
    }

    /**
     * Returns the number of systems per galaxy.
     *
     * @return int
     */
    public function numberOfSystems(): int
    {
        return (int)$this->get('number_of_systems', UniverseConstants::MAX_SYSTEM_COUNT);
    }

    /**
     * Returns the status of the Alliance Combat System.
     *
     * @return int
     */
    public function allianceCombatSystemOn(): int
    {
        return (int)$this->get('alliance_combat_system_on', 1);
    }

    /**
     * Returns the alliance cooldown period in days.
     * This is the number of days a player must wait after leaving an alliance
     * before they can create or join another alliance.
     *
     * @return int
     */
    public function allianceCooldownDays(): int
    {
        return (int)$this->get('alliance_cooldown_days', 3);
    }

    /**
     * Returns the percentage of debris field generated from destroyed ships.
     *
     * @return int
     */
    public function debrisFieldFromShips(): int
    {
        if (app()->bound(GalacticEventService::class) && resolve(GalacticEventService::class)->isEventActive(GalacticEventService::EVENT_DEBRIS_BOOST)) {
            return 70;
        }

        return (int)$this->get('debris_field_from_ships', 30);
    }

    /**
     * Returns the percentage of debris field generated from destroyed defensive structures.
     *
     * @return int
     */
    public function debrisFieldFromDefense(): int
    {
        return (int)$this->get('debris_field_from_defense', 0);
    }

    /**
     * Returns the minimum resource loss required for wreck field formation.
     *
     * @return int
     */
    public function wreckFieldMinResourcesLoss(): int
    {
        return (int)$this->get('wreck_field_min_resources_loss', 150000);
    }

    /**
     * Returns the minimum fleet percentage that must be destroyed for wreck field formation.
     *
     * @return int
     */
    public function wreckFieldMinFleetPercentage(): int
    {
        return (int)$this->get('wreck_field_min_fleet_percentage', 5);
    }

    /**
     * Returns the lifetime of wreck fields in hours.
     *
     * @return int
     */
    public function wreckFieldLifetimeHours(): int
    {
        return (int)$this->get('wreck_field_lifetime_hours', 72);
    }

    /**
     * Returns the maximum repair time in hours for wreck fields.
     *
     * @return int
     */
    public function wreckFieldRepairMaxHours(): int
    {
        return (int)$this->get('wreck_field_repair_max_hours', 12);
    }

    /**
     * Returns the minimum repair time in minutes for wreck fields.
     *
     * @return int
     */
    public function wreckFieldRepairMinMinutes(): int
    {
        return (int)$this->get('wreck_field_repair_min_minutes', 30);
    }

    /**
     * Returns the status of Deuterium in debris fields.
     *
     * @return int
     */
    public function debrisFieldDeuteriumOn(): int
    {
        return (int)$this->get('debris_field_deuterium_on', 0);
    }

    /**
     * Returns the maximum percentage chance of a moon forming after battle.
     *
     * @return int
     */
    public function maximumMoonChance(): int
    {
        if (app()->bound(GalacticEventService::class) && resolve(GalacticEventService::class)->isEventActive(GalacticEventService::EVENT_MOONSHOT_BOOST)) {
            return 30;
        }

        return (int)$this->get('maximum_moon_chance', 20);
    }

    /**
     * Returns the status of ignoring empty systems.
     *
     * @return int
     */
    public function ignoreEmptySystemsOn(): int
    {
        return (int)$this->get('ignore_empty_systems_on', 0);
    }

    /**
     * Returns the status of ignoring inactive systems.
     *
     * @return int
     */
    public function ignoreInactiveSystemsOn(): int
    {
        return (int)$this->get('ignore_inactive_systems_on', 0);
    }

    /**
     * Returns the number of galaxies in the universe.
     *
     * @return int
     */
    public function numberOfGalaxies(): int
    {
        return (int)$this->get('number_of_galaxies', 9);
    }

    /**
     * Returns the name of the universe.
     *
     * @return string
     */
    public function universeName(): string
    {
        return $this->get('universe_name', "Universe");
    }

    /**
     * Returns the battle engine setting.
     *
     * @return string
     */
    public function battleEngine(): string
    {
        return $this->get('battle_engine', 'rust');
    }

    /**
     * Returns the configured attack block end timestamp.
     *
     * @return int
     */
    public function attackBlockUntil(): int
    {
        return (int)$this->get('attack_block_until', 0);
    }

    /**
     * Returns whether the server-wide attack block is currently active.
     *
     * @return bool
     */
    public function attackBlockActive(): bool
    {
        $until = $this->attackBlockUntil();

        return $until > Date::now()->timestamp;
    }

    /**
     * Returns whether the given mission type is blocked by attack block.
     *
     * @param int $missionType
     * @return bool
     */
    public function missionBlockedByAttackBlock(int $missionType): bool
    {
        return $this->attackBlockActive() && GameMissionFactory::getMissionById($missionType, [])->isBlockedByServerAttackBlock();
    }

    /**
     * Returns if expedition failed outcome is enabled.
     *
     * @return bool
     */
    public function expeditionFailedEnabled(): bool
    {
        return (bool)$this->get('expedition_failed', 1);
    }

    /**
     * Returns if expedition failed and delay outcome is enabled.
     *
     * @return bool
     */
    public function expeditionFailedAndDelayEnabled(): bool
    {
        return (bool)$this->get('expedition_failed_and_delay', 1);
    }

    /**
     * Returns if expedition failed and speedup outcome is enabled.
     *
     * @return bool
     */
    public function expeditionFailedAndSpeedupEnabled(): bool
    {
        return (bool)$this->get('expedition_failed_and_speedup', 1);
    }

    /**
     * Returns if expedition gain ships outcome is enabled.
     *
     * @return bool
     */
    public function expeditionGainShipsEnabled(): bool
    {
        return (bool)$this->get('expedition_gain_ships', 1);
    }

    /**
     * Returns if expedition gain dark matter outcome is enabled.
     *
     * @return bool
     */
    public function expeditionGainDarkMatterEnabled(): bool
    {
        return (bool)$this->get('expedition_gain_dark_matter', 1);
    }

    /**
     * Returns if expedition gain resources outcome is enabled.
     *
     * @return bool
     */
    public function expeditionGainResourcesEnabled(): bool
    {
        return (bool)$this->get('expedition_gain_resources', 1);
    }

    /**
     * Returns if expedition gain merchant trade outcome is enabled.
     *
     * @return bool
     */
    public function expeditionGainMerchantTradeEnabled(): bool
    {
        return (bool)$this->get('expedition_gain_merchant_trade', 1);
    }

    /**
     * Returns if expedition gain item outcome is enabled.
     *
     * @return bool
     */
    public function expeditionGainItemEnabled(): bool
    {
        return (bool)$this->get('expedition_gain_item', 1);
    }

    /**
     * Returns if expedition loss of fleet outcome is enabled.
     *
     * @return bool
     */
    public function expeditionLossOfFleetEnabled(): bool
    {
        return (bool)$this->get('expedition_loss_of_fleet', 1);
    }

    /**
     * Returns if expedition battle outcome is enabled.
     *
     * @return bool
     */
    public function expeditionBattleEnabled(): bool
    {
        return (bool)$this->get('expedition_battle', 1);
    }

    /**
     * Returns the defense repair rate percentage (0-100).
     * After a battle, destroyed defenses have this percentage chance of being repaired.
     * Default is 70% as per official game rules.
     *
     * @return int
     */
    public function defenseRepairRate(): int
    {
        return (int)$this->get('defense_repair_rate', 70);
    }

    /**
     * Returns the bonus expedition slots setting.
     *
     * @return int
     */
    public function bonusExpeditionSlots(): int
    {
        return (int)$this->get('bonus_expedition_slots', 0);
    }

    /**
     * Returns the expedition rewards multiplier.
     *
     * @return float
     */
    public function expeditionRewardsMultiplier(): float
    {
        return (float)$this->get('expedition_rewards_multiplier', '1.0');
    }

    /**
     * Returns the expedition resource rewards multiplier.
     *
     * @return float
     */
    public function expeditionRewardMultiplierResources(): float
    {
        return (float)$this->get('expedition_reward_multiplier_resources', '1.0');
    }

    /**
     * Returns the expedition ship rewards multiplier.
     *
     * @return float
     */
    public function expeditionRewardMultiplierShips(): float
    {
        return (float)$this->get('expedition_reward_multiplier_ships', '1.0');
    }

    /**
     * Returns the expedition dark matter rewards multiplier.
     *
     * @return float
     */
    public function expeditionRewardMultiplierDarkMatter(): float
    {
        if (app()->bound(GalacticEventService::class) && resolve(GalacticEventService::class)->isEventActive(GalacticEventService::EVENT_EXPEDITION_DM)) {
            return 9.0;
        }

        return (float)$this->get('expedition_reward_multiplier_dark_matter', '1.0');
    }

    /**
     * Returns the expedition item rewards multiplier.
     *
     * @return float
     */
    public function expeditionRewardMultiplierItems(): float
    {
        return (float)$this->get('expedition_reward_multiplier_items', '1.0');
    }

    /**
     * Returns the expedition outcome weight for ships (0-100 scale, relative).
     *
     * @return float
     */
    public function expeditionWeightShips(): float
    {
        return (float)$this->get('expedition_weight_ships', '17');
    }

    /**
     * Returns the expedition outcome weight for resources (0-100 scale, relative).
     *
     * @return float
     */
    public function expeditionWeightResources(): float
    {
        return (float)$this->get('expedition_weight_resources', '35');
    }

    /**
     * Returns the expedition outcome weight for delay (0-100 scale, relative).
     *
     * @return float
     */
    public function expeditionWeightDelay(): float
    {
        return (float)$this->get('expedition_weight_delay', '7.5');
    }

    /**
     * Returns the expedition outcome weight for speedup (0-100 scale, relative).
     *
     * @return float
     */
    public function expeditionWeightSpeedup(): float
    {
        return (float)$this->get('expedition_weight_speedup', '2.75');
    }

    /**
     * Returns the expedition outcome weight for nothing/failed (0-100 scale, relative).
     *
     * @return float
     */
    public function expeditionWeightNothing(): float
    {
        return (float)$this->get('expedition_weight_nothing', '25');
    }

    /**
     * Returns the expedition outcome weight for black hole/fleet loss (0-100 scale, relative).
     *
     * @return float
     */
    public function expeditionWeightBlackHole(): float
    {
        return (float)$this->get('expedition_weight_black_hole', '0.2');
    }

    /**
     * Returns the expedition outcome weight for pirates (0-100 scale, relative).
     *
     * @return float
     */
    public function expeditionWeightPirates(): float
    {
        return (float)$this->get('expedition_weight_pirates', '3.0');
    }

    /**
     * Returns the expedition outcome weight for aliens (0-100 scale, relative).
     *
     * @return float
     */
    public function expeditionWeightAliens(): float
    {
        return (float)$this->get('expedition_weight_aliens', '1.5');
    }

    /**
     * Returns the expedition outcome weight for dark matter (0-100 scale, relative).
     *
     * @return float
     */
    public function expeditionWeightDarkMatter(): float
    {
        return (float)$this->get('expedition_weight_dark_matter', '7.5');
    }

    /**
     * Returns the expedition outcome weight for merchant (0-100 scale, relative).
     *
     * @return float
     */
    public function expeditionWeightMerchant(): float
    {
        return (float)$this->get('expedition_weight_merchant', '0.4');
    }

    /**
     * Returns the expedition outcome weight for items (0-100 scale, relative).
     *
     * @return float
     */
    public function expeditionWeightItems(): float
    {
        return (float)$this->get('expedition_weight_items', '0');
    }

    /**
     * Get the Hamill Manoeuvre probability (Light Fighter destroying Deathstar).
     * This is the probability denominator (1 in X chance).
     * Default is 1000 (0.1% chance = 1 in 1000).
     * Setting this to 10 means 10% chance (1 in 10), useful for testing.
     *
     * @return int
     */
    public function hamillManoeuvreChance(): int
    {
        return (int)$this->get('hamill_manoeuvre_chance', 1000);
    }

    /**
     * Returns whether admin users should be visible in highscores.
     * When disabled (default), admins are excluded from highscore rankings entirely.
     * When enabled, admins appear in highscores with orange-highlighted names.
     *
     * @return bool
     */
    public function highscoreAdminVisible(): bool
    {
        return (bool)$this->get('highscore_admin_visible', 0);
    }

    /**
     * Returns the server rules content (BBCode).
     *
     * @return string
     */
    public function rulesContent(): string
    {
        return $this->get('rules_content', '');
    }

    /**
     * Returns the legal content (BBCode).
     *
     * @return string
     */
    public function legalContent(): string
    {
        return $this->get('legal_content', '');
    }

    /**
     * Returns the privacy policy content (BBCode).
     *
     * @return string
     */
    public function privacyPolicyContent(): string
    {
        return $this->get('privacy_policy_content', '');
    }

    /**
     * Returns the terms and conditions content (BBCode).
     *
     * @return string
     */
    public function termsContent(): string
    {
        return $this->get('terms_content', '');
    }

    /**
     * Returns the contact content (BBCode).
     *
     * @return string
     */
    public function contactContent(): string
    {
        return $this->get('contact_content', '');
    }

    /**
     * Returns the number of days of inactivity after which a player is
     * permanently deleted. Returns 0 when the feature is disabled (default).
     *
     * @return int
     */
    public function inactivePlayerDeletionDays(): int
    {
        return (int)$this->get('inactive_player_deletion_days', 0);
    }

    /**
     * Whether bots are prevented from targeting admin accounts.
     *
     * @return bool
     */
    public function botProtectAdmins(): bool
    {
        return (bool) $this->get('bot_protect_admins', 0);
    }

    /**
     * Whether newbie protection is enabled on the server.
     *
     * @return bool
     */
    public function noobProtectionEnabled(): bool
    {
        return (bool) $this->get('noob_protection_enabled', 1);
    }

    /**
     * The general points cutoff for newbie protection (default: 500,000 points).
     *
     * @return int
     */
    public function noobProtectionPoints(): int
    {
        return (int) $this->get('noob_protection_points', 500000);
    }

    /**
     * The point ratio divisor for newbie protection under 50k points (default: 5, rule of 1:5).
     *
     * @return int
     */
    public function noobProtectionFactorLow(): int
    {
        return (int) $this->get('noob_protection_factor_low', 5);
    }

    /**
     * The point ratio divisor for newbie protection between 50k and 500k points (default: 10, rule of 1:10).
     *
     * @return int
     */
    public function noobProtectionFactorHigh(): int
    {
        return (int) $this->get('noob_protection_factor_high', 10);
    }
}
