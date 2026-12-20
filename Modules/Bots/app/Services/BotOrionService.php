<?php

namespace Modules\Bots\Services;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\Log;
use Modules\ProjectOrion\Models\OrionAnomaly;
use Modules\ProjectOrion\Models\OrionGroup;
use Modules\ProjectOrion\Models\OrionGroupMember;
use Modules\ProjectOrion\Services\ControlCenterService;
use Modules\ProjectOrion\Services\LithiumService;
use Modules\ProjectOrion\Services\OrionAnomalyService;
use Modules\ProjectOrion\Services\OrionGroupService;
use OGame\Enums\LifeformType;
use OGame\Models\Resources;
use OGame\Models\User;
use OGame\Services\BuildingQueueService;
use OGame\Services\LifeformService;
use OGame\Services\ObjectService;
use OGame\Services\PlanetService;
use OGame\Services\PlayerService;
use Throwable;

/**
 * Deterministic Phase 5A Project Orion controller for bots:
 * - Guarded Interstellar Anomaly Scanner (IAS, object #38) upgrades respecting save_resources & planet fields
 * - Surplus-only Lithium conversion (never draining saved resources or scarce deuterium)
 * - ROI-ranked Control Center upgrades within safe stockpile caps
 * - Rate-limited PvE/PvP Orion anomaly scan, wave engagement (with combat power safety margin), and reward claiming
 */
class BotOrionService
{
    public const int IAS_OBJECT_ID = 38;

    /** Minimum free planet fields required before queueing IAS so colonies never saturate. */
    public const int MIN_FREE_FIELDS_FOR_IAS = 10;

    /** Maximum fraction of planet resources spent on a single IAS level when not saving. */
    public const float IAS_MAX_STOCKPILE_RATIO = 0.25;

    /** Trivial micro-budget allowed for IAS on wealthy worlds (>= 100k metal) even while saving for huge mines. */
    public const float IAS_MICRO_BUDGET_WHILE_SAVING = 0.01;

    /** Maximum fraction of planet resources spent on a single Control Center upgrade when not saving. */
    public const float CONTROL_CENTER_MAX_STOCKPILE_RATIO = 0.30;

    /** Trivial micro-budget allowed for Control Center upgrades on wealthy worlds (>= 500k metal) while saving. */
    public const float CONTROL_CENTER_MICRO_BUDGET_WHILE_SAVING = 0.02;

    /** Maximum Control Center building level bots target automatically. */
    public const int CONTROL_CENTER_MAX_BOT_LEVEL = 25;

    /** Minimum combat power multiplier required before engaging a combat anomaly wave. */
    public const float WAVE_COMBAT_SAFETY_MULTIPLIER = 1.80;

    /** Maximum share of any single ship stack committed to an Orion anomaly wave. */
    public const float WAVE_MAX_SHIP_SHARE = 0.50;

    /** Conservative share of combat ships staged into an allied Orion Group pool (never starves fleetsave/raids). */
    public const float GROUP_STAGING_SHIP_SHARE = 0.15;

    /** Maximum active Orion Groups automatically formed per alliance by bots. */
    public const int MAX_BOT_GROUPS_PER_ALLIANCE = 2;

    /**
     * Approximate combat power weights per ship type for fast, zero-SQL wave safety checks.
     *
     * @var array<string, float>
     */
    private const array SHIP_COMBAT_POWER = [
        'light_fighter' => 4.0,
        'heavy_fighter' => 10.0,
        'cruiser' => 29.0,
        'battle_ship' => 60.0,
        'battlecruiser' => 85.0,
        'bomber' => 90.0,
        'destroyer' => 125.0,
        'reaper' => 160.0,
        'pathfinder' => 31.0,
        'deathstar' => 9000.0,
    ];

    /**
     * Profile-specific Control Center priority weights (higher = preferred per MSU cost).
     *
     * @var array<string, array<string, float>>
     */
    private const array CONTROL_CENTER_WEIGHTS = [
        BotTurnService::PROFILE_SCIENTIST => [
            'scanner_range_enhancer' => 2.2,
            'tactical_coordination_hub' => 1.8,
            'lifeform_xp_amplifier' => 1.7,
            'artifact_collector' => 1.6,
            'lithium_efficiency_matrix' => 1.5,
            'crystal_yield_booster' => 1.1,
            'deuterium_yield_booster' => 1.1,
            'metal_yield_booster' => 1.0,
            'ship_reward_enhancer' => 0.9,
        ],
        BotTurnService::PROFILE_RAIDER => [
            'ship_reward_enhancer' => 2.2,
            'lithium_efficiency_matrix' => 1.8,
            'scanner_range_enhancer' => 1.6,
            'tactical_coordination_hub' => 1.5,
            'deuterium_yield_booster' => 1.3,
            'metal_yield_booster' => 1.2,
            'crystal_yield_booster' => 1.1,
            'artifact_collector' => 1.0,
            'lifeform_xp_amplifier' => 0.9,
        ],
        BotTurnService::PROFILE_MINER => [
            'metal_yield_booster' => 2.0,
            'crystal_yield_booster' => 1.9,
            'deuterium_yield_booster' => 1.7,
            'lithium_efficiency_matrix' => 1.6,
            'scanner_range_enhancer' => 1.5,
            'artifact_collector' => 1.3,
            'tactical_coordination_hub' => 1.1,
            'lifeform_xp_amplifier' => 1.0,
            'ship_reward_enhancer' => 0.8,
        ],
    ];

    public function __construct(
        private BuildingQueueService $buildingQueueService,
        private LifeformService $lifeformService,
    ) {
    }

    public function isEnabled(): bool
    {
        return (bool) config('bots.orion_enabled', true)
            && app()->bound('projectorion.enabled')
            && app()->bound(ControlCenterService::class)
            && app()->bound(LithiumService::class)
            && app()->bound(OrionAnomalyService::class);
    }

    /**
     * Compute the conservative IAS target cap for a planet based on profile and mine progression.
     */
    public function getTargetIasLevelForPlanet(PlanetService $planet, string $profile): int
    {
        if ($planet->isMoon()) {
            return 0;
        }

        $avgMine = (
            $planet->getObjectLevel('metal_mine')
            + $planet->getObjectLevel('crystal_mine')
            + $planet->getObjectLevel('deuterium_synthesizer')
        ) / 3.0;

        return match ($profile) {
            BotTurnService::PROFILE_SCIENTIST => min(18, max(2, (int) floor($avgMine * 0.60))),
            BotTurnService::PROFILE_RAIDER => min(14, max(1, (int) floor($avgMine * 0.45))),
            default => min(10, max(1, (int) floor($avgMine * 0.35))),
        };
    }

    /**
     * Handle per-planet IAS upgrade and surplus-only Lithium converter management.
     *
     * @param (callable(string): void)|null $logger
     */
    public function processPlanetOrion(
        PlayerService $player,
        PlanetService $planet,
        string $profile,
        bool $shouldSaveResources,
        callable|null $logger,
        int &$turnActions,
        int $maxActionsPerTurn,
        float $turnDeadline,
    ): void {
        if (!$this->isEnabled() || $planet->isMoon() || microtime(true) >= $turnDeadline) {
            return;
        }

        // 1. Guarded IAS construction (queue idle, fields >= 10, energy >= 0; strict save guard on early worlds, <= 1% micro-budget on wealthy worlds)
        if ($turnActions < $maxActionsPerTurn) {
            if ($this->tryQueueIasUpgrade($player, $planet, $profile, $shouldSaveResources, $logger)) {
                $turnActions++;
            }
        }

        // 2. Smart surplus-only Lithium converter control
        $this->managePlanetLithiumConverter($player, $planet, $shouldSaveResources, $logger);
    }

    /**
     * Handle empire-wide Control Center ROI upgrades and rate-limited Orion anomalies.
     *
     * @param (callable(string): void)|null $logger
     */
    public function processEmpireOrion(
        PlayerService $player,
        string $profile,
        string $subType,
        bool $empireSavingResources,
        callable|null $logger,
        int &$turnActions,
        int $maxActionsPerTurn,
        float $turnDeadline,
    ): void {
        if (!$this->isEnabled() || microtime(true) >= $turnDeadline) {
            return;
        }

        /** @var ControlCenterService $controlCenter */
        $controlCenter = app(ControlCenterService::class);
        if (!$controlCenter->hasUnlockedOrion($player)) {
            return;
        }

        if ($turnActions < $maxActionsPerTurn) {
            if ($this->tryStartControlCenterUpgrade($player, $controlCenter, $profile, $empireSavingResources, $logger)) {
                $turnActions++;
            }
        }

        if ($turnActions < $maxActionsPerTurn && microtime(true) < $turnDeadline) {
            $this->manageBotOrionGroup($player, $logger);
            $this->processOrionAnomalies($player, $controlCenter, $profile, $subType, $logger, $turnActions, $maxActionsPerTurn);
        }
    }

    /**
     * Execute a neural V12 Orion macro action (`upgrade_ias` or `upgrade_control_center`).
     *
     * @param (callable(string): void)|null $logger
     */
    public function executeMacroAction(
        PlayerService $player,
        PlanetService $planet,
        string $target,
        string $profile,
        callable|null $logger = null,
    ): bool {
        if (!$this->isEnabled() || $planet->isMoon()) {
            return false;
        }

        if ($target === 'upgrade_ias') {
            return $this->tryQueueIasUpgrade($player, $planet, $profile, false, $logger);
        }

        if ($target === 'upgrade_control_center') {
            /** @var ControlCenterService $controlCenter */
            $controlCenter = app(ControlCenterService::class);
            if (!$controlCenter->hasUnlockedOrion($player)) {
                return false;
            }

            return $this->tryStartControlCenterUpgrade($player, $controlCenter, $profile, false, $logger);
        }

        return false;
    }

    /**
     * @param (callable(string): void)|null $logger
     */
    private function tryQueueIasUpgrade(
        PlayerService $player,
        PlanetService $planet,
        string $profile,
        bool $shouldSaveResources,
        callable|null $logger,
    ): bool {
        if ($shouldSaveResources && $planet->metal()->get() < 100_000.0) {
            return false;
        }

        if ($planet->energy()->get() < 0) {
            return false;
        }

        $remainingFields = $planet->getPlanetFieldMax() - $planet->getBuildingCount();
        if ($remainingFields < self::MIN_FREE_FIELDS_FOR_IAS) {
            return false;
        }

        // Prerequisites: astrophysics >= 5, shipyard >= 5, combustion_drive >= 1
        if (
            $player->getResearchLevel('astrophysics') < 5
            || $planet->getObjectLevel('shipyard') < 5
            || $player->getResearchLevel('combustion_drive') < 1
        ) {
            return false;
        }

        // Never steal a building queue slot from mines/energy/facilities
        if ($this->buildingQueueService->retrieveQueueItems($planet)->isNotEmpty()) {
            return false;
        }

        $currentLevel = $planet->getObjectLevel('interstellar_anomaly_scanner');
        $targetCap = $this->getTargetIasLevelForPlanet($planet, $profile);
        if ($currentLevel >= $targetCap) {
            return false;
        }

        $nextLevel = $currentLevel + 1;
        $cost = ObjectService::getObjectPrice('interstellar_anomaly_scanner', $planet);
        $budgetRatio = $shouldSaveResources ? self::IAS_MICRO_BUDGET_WHILE_SAVING : self::IAS_MAX_STOCKPILE_RATIO;
        if (!$this->fitsStockpileBudget($planet, $cost, $budgetRatio)) {
            return false;
        }

        try {
            $this->buildingQueueService->add($planet, self::IAS_OBJECT_ID);
            if ($logger) {
                $logger("   🛰️ [Orion] Scanneur d'anomalies Niv.{$nextLevel} lancé sur {$planet->getPlanetName()}");
            }
            $this->logEvent('BOT_ORION_IAS_UPGRADE', [
                'bot_id' => $player->getId(),
                'planet_id' => $planet->getPlanetId(),
                'target_level' => $nextLevel,
                'cap' => $targetCap,
            ]);

            return true;
        } catch (Throwable) {
            return false;
        }
    }

    /**
     * @param (callable(string): void)|null $logger
     */
    private function managePlanetLithiumConverter(
        PlayerService $player,
        PlanetService $planet,
        bool $shouldSaveResources,
        callable|null $logger,
    ): void {
        if ($planet->getObjectLevel('interstellar_anomaly_scanner') < 1) {
            return;
        }

        /** @var LithiumService $lithiumService */
        $lithiumService = app(LithiumService::class);
        $userId = $player->getId();
        $converter = $lithiumService->getPlanetConverter($planet->getPlanetId());
        $currentResource = $converter?->conversion_resource;
        $currentRate = $converter !== null ? (int) $converter->conversion_rate_percent : 0;

        $weeklyCap = $lithiumService->getWeeklyStorageCap($player);
        $balance = $lithiumService->getLithiumBalance($userId);

        $desiredResource = null;
        $desiredRate = 0;

        if ($weeklyCap <= 0 || $balance < $weeklyCap * 0.90) {
            $metalRatio = $planet->metal()->get() / max(10000.0, (float) $planet->metalStorage()->get());
            $crystalRatio = $planet->crystal()->get() / max(10000.0, (float) $planet->crystalStorage()->get());
            $deutRatio = $planet->deuterium()->get() / max(10000.0, (float) $planet->deuteriumStorage()->get());

            $minTriggerRatio = $shouldSaveResources ? 0.85 : 0.45;
            $candidates = [
                'metal' => $metalRatio,
                'crystal' => $crystalRatio,
            ];
            if ($deutRatio >= ($shouldSaveResources ? 0.90 : 0.70)) {
                $candidates['deuterium'] = $deutRatio;
            }

            arsort($candidates);
            $topResource = array_key_first($candidates);
            $topRatio = $topResource !== null ? $candidates[$topResource] : 0.0;

            if ($topResource !== null && $topRatio >= $minTriggerRatio) {
                $desiredResource = $topResource;
                $desiredRate = $topRatio >= 0.75 ? 100 : ($topRatio >= 0.55 ? 50 : 25);
            } elseif (!$shouldSaveResources) {
                // Opportunistic food conversion when surplus Lifeform food exists
                $lifeform = $this->lifeformService->getLifeform($planet->getPlanet());
                if ($lifeform->lifeform_type !== LifeformType::NONE && (int) $lifeform->food >= 500_000) {
                    $desiredResource = 'food';
                    $desiredRate = 50;
                } elseif ($currentResource !== null && $topRatio >= 0.35 && $topResource === $currentResource) {
                    // Hysteresis band [0.35..0.45] avoids flapping writes
                    $desiredResource = $currentResource;
                    $desiredRate = max(25, $currentRate);
                }
            }
        }

        if ($desiredResource === $currentResource && abs($desiredRate - $currentRate) < 25) {
            return;
        }

        try {
            $lithiumService->setPlanetConverter($planet, $desiredResource, $desiredRate);
            if ($logger && $desiredResource !== null) {
                $logger("   ⚡ [Orion] Convertisseur Lithium ({$desiredResource} @ {$desiredRate}%) sur {$planet->getPlanetName()}");
            }
        } catch (Throwable) {
            // Safe skip
        }
    }

    /**
     * @param (callable(string): void)|null $logger
     */
    private function tryStartControlCenterUpgrade(
        PlayerService $player,
        ControlCenterService $controlCenter,
        string $profile,
        bool $empireSavingResources,
        callable|null $logger,
    ): bool {
        $userId = $player->getId();
        $records = $controlCenter->getUserBuildings($userId);
        foreach ($records as $record) {
            if ($record->upgrade_ends_at !== null) {
                return false;
            }
        }

        $fundingPlanet = $this->selectWealthiestPlanet($player);
        if ($fundingPlanet === null) {
            return false;
        }
        if ($empireSavingResources && $fundingPlanet->metal()->get() < 500_000.0) {
            return false;
        }

        $budgetRatio = $empireSavingResources
            ? self::CONTROL_CENTER_MICRO_BUDGET_WHILE_SAVING
            : self::CONTROL_CENTER_MAX_STOCKPILE_RATIO;

        $totalIas = $controlCenter->getTotalIasLevel($player);
        $definitions = $controlCenter->getBuildingsDefinition();
        $weights = self::CONTROL_CENTER_WEIGHTS[$profile] ?? self::CONTROL_CENTER_WEIGHTS[BotTurnService::PROFILE_MINER];

        $bestKey = null;
        $bestScore = 0.0;

        foreach ($definitions as $key => $def) {
            $unlockLevel = (int) ($def['unlock_anomaly_level'] ?? 1);
            if ($totalIas < $unlockLevel) {
                continue;
            }

            $currentLevel = isset($records[$key]) ? (int) $records[$key]->level : 0;
            $maxLevel = min(self::CONTROL_CENTER_MAX_BOT_LEVEL, (int) ($def['max_level'] ?? 100));
            if ($currentLevel >= $maxLevel) {
                continue;
            }

            $cost = $controlCenter->getUpgradeCost($key, $currentLevel + 1);
            if (!$this->fitsStockpileBudget($fundingPlanet, $cost, $budgetRatio)) {
                continue;
            }

            $msuCost = max(1.0, $cost->metal->get() + ($cost->crystal->get() * 1.5) + ($cost->deuterium->get() * 2.5));
            $weight = $weights[$key] ?? 1.0;
            $score = ($weight * 1_000_000.0) / $msuCost;

            if ($score > $bestScore) {
                $bestScore = $score;
                $bestKey = $key;
            }
        }

        if ($bestKey === null) {
            return false;
        }

        try {
            $result = $controlCenter->startUpgrade($player, $fundingPlanet, $bestKey);
            if ($logger) {
                $logger("   🏛️ [Orion] Centre de contrôle '{$bestKey}' lancé (niv. {$result['level']}) depuis {$fundingPlanet->getPlanetName()}");
            }
            $this->logEvent('BOT_ORION_CONTROL_UPGRADE', [
                'bot_id' => $player->getId(),
                'planet_id' => $fundingPlanet->getPlanetId(),
                'building_key' => $bestKey,
                'level' => $result['level'],
            ]);

            return true;
        } catch (Throwable) {
            return false;
        }
    }

    /**
     * @param (callable(string): void)|null $logger
     */
    private function processOrionAnomalies(
        PlayerService $player,
        ControlCenterService $controlCenter,
        string $profile,
        string $subType,
        callable|null $logger,
        int &$turnActions,
        int $maxActionsPerTurn,
    ): void {
        /** @var OrionAnomalyService $anomalyService */
        $anomalyService = app(OrionAnomalyService::class);
        /** @var LithiumService $lithiumService */
        $lithiumService = app(LithiumService::class);

        $userId = $player->getId();
        $anomalies = $anomalyService->getPlayerAnomalies($userId);

        // 1. Claim completed OWN anomalies first (never claim a human/teammate's group anomaly, never spend Dark Matter)
        foreach ($anomalies as $anomaly) {
            if ($turnActions >= $maxActionsPerTurn) {
                return;
            }
            if ($anomaly->user_id !== $userId || $anomaly->status !== OrionAnomaly::STATUS_COMPLETED) {
                continue;
            }

            $claimPlanet = $this->selectWealthiestPlanet($player);
            if ($claimPlanet === null) {
                continue;
            }

            $balance = $lithiumService->getLithiumBalance($userId);
            $claimCost = (float) $anomaly->claim_lithium_cost;
            $rewards = $anomaly->rewards_payload;
            $expiresAt = isset($rewards['claim_expires_at']) ? (int) $rewards['claim_expires_at'] : null;
            $nearExpiry = $expiresAt !== null && ($expiresAt - (int) Date::now()->timestamp) <= 300;
            $allowPartial = $nearExpiry && $balance >= 1.0 && $balance < $claimCost;

            if ($balance < $claimCost && !$allowPartial) {
                continue;
            }

            try {
                $anomalyService->claimRewards($player, $claimPlanet, $anomaly->id, false, $allowPartial);
                $turnActions++;
                if ($logger) {
                    $logger("   🎁 [Orion] Récompenses anomalie #{$anomaly->id} (niv.{$anomaly->level}) récupérées sur {$claimPlanet->getPlanetName()}");
                }
                $this->logEvent('BOT_ORION_ANOMALY_CLAIMED', [
                    'bot_id' => $userId,
                    'anomaly_id' => $anomaly->id,
                    'level' => $anomaly->level,
                    'mode' => $anomaly->mode,
                    'partial' => $allowPartial,
                ]);
            } catch (Throwable) {
                // Safe skip
            }
        }

        // 2. Engage idle waves on active OWN anomalies (teammates assist via Orion Group staged ships)
        foreach ($anomalies as $anomaly) {
            if ($turnActions >= $maxActionsPerTurn) {
                return;
            }
            if (
                $anomaly->user_id !== $userId
                || !in_array($anomaly->status, [OrionAnomaly::STATUS_DISCOVERED, OrionAnomaly::STATUS_IN_PROGRESS], true)
                || $anomaly->wave_resolves_at !== null
            ) {
                continue;
            }

            if ($this->tryLaunchAnomalyWave($player, $anomalyService, $anomaly, $logger)) {
                $turnActions++;

                return;
            }

            // Abandon unwinnable idle own anomaly after 4 hours so the bot isn't permanently stuck
            if ($anomaly->created_at !== null && $anomaly->created_at->diffInHours(Date::now()) >= 4) {
                try {
                    $anomalyService->abandonAnomaly($player, $anomaly->id);
                } catch (Throwable) {
                    // Safe skip
                }
            }

            return;
        }

        // 3. Scan at most 1 active own anomaly per bot, gated by Valkey cooldown
        $ownActive = $anomalies->contains(static fn (OrionAnomaly $a): bool => $a->user_id === $userId);
        if ($ownActive || $turnActions >= $maxActionsPerTurn) {
            return;
        }

        $cooldownSeconds = max(60, (int) config('bots.orion_anomaly_cooldown_seconds', 600));
        $cooldownKey = "bot_orion_scan_cd:{$userId}";
        if (Cache::has($cooldownKey)) {
            return;
        }

        $maxIas = $controlCenter->getMaxIasLevel($player);
        if ($maxIas < 1) {
            return;
        }

        $bestScanPlanet = $this->selectBestCombatOrCargoPlanet($player);
        if ($bestScanPlanet === null) {
            return;
        }

        $safeFleetLevel = $this->estimateSafeAnomalyLevel($bestScanPlanet);
        $hasDeliveryCargos = ($bestScanPlanet->getObjectAmount('large_cargo') >= 4 || $bestScanPlanet->getObjectAmount('small_cargo') >= 15);

        $missionType = 'combat';
        if ($safeFleetLevel < 1) {
            if (!$hasDeliveryCargos) {
                return;
            }
            $missionType = 'delivery';
            $scanLevel = 1;
        } else {
            $preferDelivery = ($profile === BotTurnService::PROFILE_MINER || $subType === BotTurnService::SUBTYPE_DEFENSIVE)
                && $hasDeliveryCargos
                && $safeFleetLevel < 3;
            $missionType = $preferDelivery ? 'delivery' : 'combat';
            $scanLevel = min($maxIas, max(1, $safeFleetLevel));
        }

        $scanCost = $anomalyService->getScanLithiumCost($userId, $scanLevel);
        $claimCost = $anomalyService->getClaimLithiumCost($userId, $scanLevel);
        $balance = $lithiumService->getLithiumBalance($userId);
        if ($balance < ($scanCost + $claimCost)) {
            return;
        }

        // Only offensive Raiders with solid fleets host PvP anomalies (2x rewards & live human competition).
        // shortcut: bots host PvP anomalies rather than auto-sniping human PvP waves; revisit if PvP bot interception is requested.
        $mode = ($profile === BotTurnService::PROFILE_RAIDER && $subType === BotTurnService::SUBTYPE_OFFENSIVE && $missionType === 'combat' && $scanLevel >= 3)
            ? OrionAnomaly::MODE_PVP
            : OrionAnomaly::MODE_PVE;

        try {
            $created = $anomalyService->scanAnomaly($player, $bestScanPlanet, $mode, $scanLevel, null, $missionType);
            Cache::put($cooldownKey, 1, $cooldownSeconds);
            $turnActions++;

            if ($logger) {
                $logger("   🔭 [Orion] Anomalie #{$created->id} scannée ({$mode}/{$missionType}, niv.{$scanLevel}) depuis {$bestScanPlanet->getPlanetName()}");
            }
            $this->logEvent('BOT_ORION_ANOMALY_SCANNED', [
                'bot_id' => $userId,
                'anomaly_id' => $created->id,
                'level' => $scanLevel,
                'mode' => $mode,
                'mission_type' => $missionType,
            ]);
        } catch (Throwable) {
            // Safe skip
        }
    }

    /**
     * @param (callable(string): void)|null $logger
     */
    private function tryLaunchAnomalyWave(
        PlayerService $player,
        OrionAnomalyService $anomalyService,
        OrionAnomaly $anomaly,
        callable|null $logger,
    ): bool {
        $waveIndex = max(0, $anomaly->current_wave - 1);
        $waves = $anomaly->waves_payload;
        if (!isset($waves[$waveIndex])) {
            return false;
        }

        $wave = $waves[$waveIndex];
        $isDelivery = (bool) ($wave['delivery_only'] ?? false)
            || $anomalyService->getMissionType($anomaly->mission_archetype) === 'delivery';

        $chosenPlanet = null;
        $chosenShips = [];

        foreach ($player->planets->allPlanets() as $planet) {
            if ($planet->isMoon()) {
                continue;
            }

            $ships = $isDelivery
                ? $this->buildSafeDeliveryFleet($planet, (int) ($wave['required_cargo'] ?? 25000))
                : $this->buildSafeCombatFleet($planet, is_array($wave['npc_ships'] ?? null) ? $wave['npc_ships'] : []);

            if ($ships !== []) {
                $chosenPlanet = $planet;
                $chosenShips = $ships;
                break;
            }
        }

        if ($chosenPlanet === null || $chosenShips === []) {
            return false;
        }

        $useGroup = false;
        if (!$isDelivery && app()->bound(OrionGroupService::class)) {
            /** @var OrionGroupService $groupService */
            $groupService = app(OrionGroupService::class);
            $activeGroup = $groupService->getActiveGroupForUser($player->getId());
            if ($activeGroup !== null) {
                $alliesWithShips = $activeGroup->members->filter(
                    static fn (OrionGroupMember $m): bool => $m->user_id !== $player->getId() && !empty($m->committed_ships)
                )->count();
                $useGroup = $alliesWithShips >= 1;
            }
        }

        try {
            $anomalyService->launchWave($player, $chosenPlanet, $anomaly->id, $chosenShips, $useGroup);
            if ($logger) {
                $logger("   🚀 [Orion] Vague {$anomaly->current_wave}/{$anomaly->total_waves} lancée sur anomalie #{$anomaly->id} depuis {$chosenPlanet->getPlanetName()}");
            }
            $this->logEvent('BOT_ORION_WAVE_LAUNCHED', [
                'bot_id' => $player->getId(),
                'anomaly_id' => $anomaly->id,
                'wave' => $anomaly->current_wave,
                'planet_id' => $chosenPlanet->getPlanetId(),
                'ships' => $chosenShips,
            ]);

            return true;
        } catch (Throwable) {
            return false;
        }
    }

    /**
     * @return array<string, int>
     */
    private function buildSafeDeliveryFleet(PlanetService $planet, int $requiredCargo): array
    {
        $maxLarge = (int) floor($planet->getObjectAmount('large_cargo') * 0.60);
        $maxSmall = (int) floor($planet->getObjectAmount('small_cargo') * 0.60);

        $needed = max(5000, $requiredCargo);
        $ships = [];

        if ($maxLarge > 0) {
            $useLarge = min($maxLarge, (int) ceil($needed / 25000));
            if ($useLarge > 0) {
                $ships['large_cargo'] = $useLarge;
                $needed -= $useLarge * 25000;
            }
        }

        if ($needed > 0 && $maxSmall > 0) {
            $useSmall = min($maxSmall, (int) ceil($needed / 5000));
            if ($useSmall > 0) {
                $ships['small_cargo'] = $useSmall;
                $needed -= $useSmall * 5000;
            }
        }

        if ($needed > 0 || $ships === []) {
            return [];
        }

        return $ships;
    }

    /**
     * @param array<string, mixed> $npcShips
     * @return array<string, int>
     */
    private function buildSafeCombatFleet(PlanetService $planet, array $npcShips): array
    {
        $npcPower = 0.0;
        $npcShipCount = 0;
        $npcHasDeathstar = false;
        $npcHasLightFighters = false;
        foreach ($npcShips as $machineName => $amount) {
            $qty = max(0, (int) $amount);
            if ($qty === 0) {
                continue;
            }
            if ($machineName === 'deathstar') {
                $npcHasDeathstar = true;
            }
            if ($machineName === 'light_fighter') {
                $npcHasLightFighters = true;
            }
            $npcShipCount += $qty;
            $npcPower += $qty * (self::SHIP_COMBAT_POWER[$machineName] ?? 10.0);
        }

        // Require both combat power margin (2.2x) and enough shots/hull count to wipe NPC swarms within 6 OGame rounds
        $targetPower = max(150.0, $npcPower * max(2.2, self::WAVE_COMBAT_SAFETY_MULTIPLIER));
        $minShipCount = max(4, (int) ceil($npcShipCount * 0.6));

        // Prefer Cruisers first against Light Fighter swarms (OGame RF=6 vs LF), then heavy capital ships
        $candidateOrder = $npcHasLightFighters
            ? ['cruiser', 'battlecruiser', 'battle_ship', 'destroyer', 'heavy_fighter', 'light_fighter', 'bomber']
            : ['destroyer', 'battlecruiser', 'battle_ship', 'cruiser', 'bomber', 'heavy_fighter', 'light_fighter'];
        if ($npcHasDeathstar) {
            array_unshift($candidateOrder, 'deathstar');
        }

        $selected = [];
        $accumulatedPower = 0.0;
        $selectedCount = 0;

        foreach ($candidateOrder as $ship) {
            if ($accumulatedPower >= $targetPower && $selectedCount >= $minShipCount) {
                break;
            }
            $available = (int) floor($planet->getObjectAmount($ship) * self::WAVE_MAX_SHIP_SHARE);
            if ($available <= 0) {
                continue;
            }

            $unitPower = self::SHIP_COMBAT_POWER[$ship];
            $needByPower = $accumulatedPower < $targetPower
                ? (int) ceil(($targetPower - $accumulatedPower) / $unitPower)
                : 0;
            $needByCount = $selectedCount < $minShipCount
                ? ($minShipCount - $selectedCount)
                : 0;
            $take = min($available, max(1, max($needByPower, $needByCount)));
            $selected[$ship] = $take;
            $accumulatedPower += $take * $unitPower;
            $selectedCount += $take;
        }

        return ($accumulatedPower >= $targetPower && $selectedCount >= $minShipCount) ? $selected : [];
    }

    /**
     * Cooperate with alliance mates (humans and bots) in Project Orion Groups:
     * join open alliance squads (prioritizing human-led squads), form a squad when none is open,
     * and stage a conservative combat detachment when idle.
     *
     * @param (callable(string): void)|null $logger
     */
    private function manageBotOrionGroup(PlayerService $player, callable|null $logger): void
    {
        if (!app()->bound(OrionGroupService::class)) {
            return;
        }

        $user = $player->getUser();
        $allianceId = $user->alliance_id;
        if ($allianceId === null) {
            return;
        }

        /** @var OrionGroupService $groupService */
        $groupService = app(OrionGroupService::class);
        $userId = $player->getId();
        $activeGroup = $groupService->getActiveGroupForUser($userId);

        if ($activeGroup === null) {
            $allianceMemberIds = User::where('alliance_id', $allianceId)->pluck('id')->all();
            if ($allianceMemberIds === []) {
                return;
            }

            // Look for active alliance Orion Groups, prioritizing human-led groups first
            $allianceGroups = OrionGroup::where('status', OrionGroup::STATUS_ACTIVE)
                ->whereIn('leader_user_id', $allianceMemberIds)
                ->withCount('members')
                ->with('leader:id,is_bot')
                ->get()
                ->sortBy(static fn (OrionGroup $g): int => (int) ($g->leader->is_bot ?? 1));

            $bestPlanet = $this->selectBestCombatOrCargoPlanet($player);
            if ($bestPlanet === null) {
                return;
            }

            foreach ($allianceGroups as $candidate) {
                if ((int) ($candidate->members_count ?? 0) < (int) $candidate->max_members) {
                    try {
                        $activeGroup = $groupService->joinGroup($player, $bestPlanet, $candidate->invite_code);
                        if ($logger) {
                            $logger("   🤝 [Orion] Groupe d'alliance '{$activeGroup->name}' rejoint");
                        }
                        $this->logEvent('BOT_ORION_GROUP_JOINED', [
                            'bot_id' => $userId,
                            'group_id' => $activeGroup->id,
                            'leader_user_id' => $activeGroup->leader_user_id,
                        ]);
                    } catch (Throwable) {
                        // Safe skip (concurrently filled or already in group)
                    }
                    break;
                }
            }

            // If no open alliance group exists, form one if under alliance cap and bot has Alliance Depot + combat fleet
            if ($activeGroup === null && $allianceGroups->count() < self::MAX_BOT_GROUPS_PER_ALLIANCE) {
                $depotPlanet = $this->selectAllianceDepotPlanet($player);
                if ($depotPlanet !== null && $this->estimateSafeAnomalyLevel($bestPlanet) >= 3) {
                    try {
                        $tag = $user->alliance->alliance_tag ?? 'ALLY';
                        $activeGroup = $groupService->createGroup($player, $depotPlanet, "[{$tag}] Orion Squad");
                        if ($logger) {
                            $logger("   🛡️ [Orion] Groupe d'alliance '{$activeGroup->name}' créé sur {$depotPlanet->getPlanetName()}");
                        }
                        $this->logEvent('BOT_ORION_GROUP_CREATED', [
                            'bot_id' => $userId,
                            'group_id' => $activeGroup->id,
                            'planet_id' => $depotPlanet->getPlanetId(),
                        ]);
                    } catch (Throwable) {
                        // Safe skip
                    }
                }
            }
        }

        if ($activeGroup === null) {
            return;
        }

        // Stage a conservative 15% combat contribution when idle and no group wave is currently in flight
        /** @var OrionGroupMember|null $membership */
        $membership = $activeGroup->members->firstWhere('user_id', $userId);
        if ($membership === null || !empty($membership->committed_ships)) {
            return;
        }

        $waveInFlight = OrionAnomaly::where('group_id', $activeGroup->id)
            ->where('status', OrionAnomaly::STATUS_IN_PROGRESS)
            ->whereNotNull('wave_resolves_at')
            ->exists();
        if ($waveInFlight) {
            return;
        }

        $combatPlanet = $this->selectBestCombatOrCargoPlanet($player);
        if ($combatPlanet === null) {
            return;
        }

        $staged = $this->buildGroupStagingFleet($combatPlanet);
        if ($staged === []) {
            return;
        }

        try {
            $groupService->commitShips($player, $combatPlanet, $staged);
            if ($logger) {
                $logger("   🚀 [Orion] Flotte coopérative engagée dans '{$activeGroup->name}' depuis {$combatPlanet->getPlanetName()}");
            }
        } catch (Throwable) {
            // Safe skip
        }
    }

    private function selectAllianceDepotPlanet(PlayerService $player): PlanetService|null
    {
        $best = null;
        $bestLevel = 0;

        foreach ($player->planets->allPlanets() as $planet) {
            if ($planet->isMoon()) {
                continue;
            }
            $depotLevel = $planet->getObjectLevel('alliance_depot');
            if ($depotLevel > $bestLevel) {
                $bestLevel = $depotLevel;
                $best = $planet;
            }
        }

        return $best;
    }

    /**
     * Build a safe <= 15% combat ship detachment for allied Orion Group staging.
     *
     * @return array<string, int>
     */
    private function buildGroupStagingFleet(PlanetService $planet): array
    {
        $staged = [];
        foreach (['cruiser', 'battlecruiser', 'battle_ship', 'destroyer'] as $ship) {
            $available = $planet->getObjectAmount($ship);
            if ($available < 10) {
                continue;
            }
            $take = (int) floor($available * self::GROUP_STAGING_SHIP_SHARE);
            if ($take > 0) {
                $staged[$ship] = $take;
            }
        }

        return $staged;
    }

    /**
     * Exact worst-case final-wave NPC combat power for anomaly level L, matching OrionAnomalyService::generateWaves() 1:1
     * so bots only scan levels whose boss wave (including Lv>=8 Deathstar) they can actually clear.
     */
    public function estimateBossWavePowerForLevel(int $level): float
    {
        $level = max(1, $level);
        $waveCount = $level >= 15 ? 5 : ($level >= 10 ? 4 : ($level >= 6 ? 3 : ($level >= 3 ? 2 : 1)));
        $scale = $level * $waveCount;

        if ($waveCount === 1) {
            return (6 * $scale * self::SHIP_COMBAT_POWER['light_fighter'])
                + (2 * $scale * self::SHIP_COMBAT_POWER['heavy_fighter'])
                + ($level >= 2 ? max(1, (int) floor($scale / 2)) * self::SHIP_COMBAT_POWER['cruiser'] : 0.0);
        }

        if ($waveCount === 2) {
            return (5 * $scale * self::SHIP_COMBAT_POWER['heavy_fighter'])
                + (2 * $scale * self::SHIP_COMBAT_POWER['cruiser'])
                + (max(1, (int) floor($scale / 3)) * self::SHIP_COMBAT_POWER['battle_ship']);
        }

        // Waves 3..5: Cruisers + Battlecruisers + Destroyers + worst-case Deathstar (alien_dreadnought Lv>=8, all Lv>=12)
        return (3 * $scale * self::SHIP_COMBAT_POWER['cruiser'])
            + (max(1, (int) floor($scale / 2)) * self::SHIP_COMBAT_POWER['battlecruiser'])
            + (max(1, (int) floor($scale / 4)) * self::SHIP_COMBAT_POWER['destroyer'])
            + ($level >= 8 ? self::SHIP_COMBAT_POWER['deathstar'] : 0.0);
    }

    public function estimateSafeAnomalyLevel(PlanetService $planet): int
    {
        $availablePower = 0.0;
        foreach (['deathstar', 'destroyer', 'battlecruiser', 'battle_ship', 'cruiser', 'bomber', 'heavy_fighter', 'light_fighter'] as $ship) {
            $usable = (int) floor($planet->getObjectAmount($ship) * self::WAVE_MAX_SHIP_SHARE);
            $availablePower += $usable * self::SHIP_COMBAT_POWER[$ship];
        }

        // Match exact 2.2x boss-wave combat margin required by buildSafeCombatFleet()
        $requiredMultiplier = max(2.2, self::WAVE_COMBAT_SAFETY_MULTIPLIER);
        $safePower = $availablePower / $requiredMultiplier;
        if ($safePower < $this->estimateBossWavePowerForLevel(1)) {
            return 0;
        }

        $level = 1;
        while ($level < 20) {
            if ($safePower < $this->estimateBossWavePowerForLevel($level + 1)) {
                break;
            }
            $level++;
        }

        return $level;
    }

    private function selectWealthiestPlanet(PlayerService $player): PlanetService|null
    {
        $best = null;
        $bestMsu = -1.0;

        foreach ($player->planets->allPlanets() as $planet) {
            if ($planet->isMoon()) {
                continue;
            }
            $msu = $planet->metal()->get() + ($planet->crystal()->get() * 1.5) + ($planet->deuterium()->get() * 2.5);
            if ($msu > $bestMsu) {
                $bestMsu = $msu;
                $best = $planet;
            }
        }

        return $best;
    }

    private function selectBestCombatOrCargoPlanet(PlayerService $player): PlanetService|null
    {
        $best = null;
        $bestScore = -1.0;

        foreach ($player->planets->allPlanets() as $planet) {
            if ($planet->isMoon()) {
                continue;
            }
            $power = 0.0;
            foreach (self::SHIP_COMBAT_POWER as $ship => $weight) {
                if ($ship === 'deathstar') {
                    continue;
                }
                $power += $planet->getObjectAmount($ship) * $weight;
            }
            $cargoScore = ($planet->getObjectAmount('large_cargo') * 25.0) + ($planet->getObjectAmount('small_cargo') * 5.0);
            $score = $power + ($cargoScore * 0.1);
            if ($score > $bestScore) {
                $bestScore = $score;
                $best = $planet;
            }
        }

        return $best;
    }

    private function fitsStockpileBudget(PlanetService $planet, Resources $cost, float $maxRatio): bool
    {
        $mCost = $cost->metal->get();
        $cCost = $cost->crystal->get();
        $dCost = $cost->deuterium->get();

        if ($mCost > 0 && $planet->metal()->get() * $maxRatio < $mCost) {
            return false;
        }
        if ($cCost > 0 && $planet->crystal()->get() * $maxRatio < $cCost) {
            return false;
        }
        if ($dCost > 0 && $planet->deuterium()->get() * $maxRatio < $dCost) {
            return false;
        }

        return $planet->hasResources($cost);
    }

    /**
     * @param array<string, mixed> $payload
     */
    private function logEvent(string $event, array $payload): void
    {
        $json = json_encode(array_merge([
            'timestamp' => Date::now()->format('Y-m-d H:i:s'),
            'event' => $event,
        ], $payload), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

        if ($json !== false) {
            Log::channel('bots')->info($json);
        }
    }
}
