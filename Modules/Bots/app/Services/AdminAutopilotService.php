<?php

namespace Modules\Bots\Services;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\Log;
use Modules\ProjectOrion\Services\LithiumService;
use OGame\Factories\PlayerServiceFactory;
use OGame\Models\Message;
use OGame\Models\PlanetActiveItem;
use OGame\Models\User;
use OGame\Models\UserItem;
use OGame\Services\BuildingQueueService;
use OGame\Services\ItemService;
use OGame\Services\LifeformService;
use OGame\Services\ObjectService;
use OGame\Services\PlanetService;
use OGame\Services\PlayerService;
use OGame\Services\ResearchQueueService;
use OGame\Services\SettingsService;
use OGame\Services\UnitQueueService;
use Throwable;

/**
 * Safe opt-in Economy + Bunker Defense + Utility Fleet autopilot for human Admin accounts.
 *
 * Strictly preserves `is_bot = 0` human protections and NEVER runs:
 * - Attacks, raids, ACS strikes, moon destruction, missile strikes, or offensive espionage
 * - Dark Matter spending (EXCEPT auto-renewing "Booster de ressources +40% (90 jours)" every 89 days), Merchant trades, Auctions, or Import/Export
 * - Alliance diplomacy, wars, pacts, ceasefires, applications, or chat/messages
 * - Building demolitions or AI training trajectory logging
 */
class AdminAutopilotService
{
    public const string SETTING_KEY_ENABLED = 'admin_autopilot_enabled';

    /** Exact shop ref for "Booster de ressources +40% (90 jours)" (auto-renewed every 89 days). */
    public const string RESOURCE_BOOSTER_90D_REF = 'item_84b1aedd775abad5_162';

    private const int RESOURCE_BOOSTER_RENEW_BEFORE_SECONDS = 86400;

    /** @var array<int, string> */
    private const array ALLOWED_CIVIL_UNITS = [
        'small_cargo',
        'large_cargo',
        'recycler',
        'pathfinder',
        'solar_satellite',
        'crawler',
    ];

    /** @var array<int, string> */
    private const array ALLOWED_DEFENSE_UNITS = [
        'rocket_launcher',
        'light_laser',
        'heavy_laser',
        'gauss_cannon',
        'ion_cannon',
        'plasma_turret',
        'small_shield_dome',
        'large_shield_dome',
    ];

    /**
     * Target balanced Bunker ratio for uncapped surplus defense spending.
     *
     * @var array<string, float>
     */
    private const array BUNKER_RATIO = [
        'plasma_turret' => 0.25,
        'gauss_cannon' => 0.50,
        'ion_cannon' => 0.50,
        'heavy_laser' => 2.00,
        'light_laser' => 5.00,
        'rocket_launcher' => 10.00,
    ];

    /** @var array<int, string> */
    private const array RESEARCH_KEYS = [
        'energy_technology', 'laser_technology', 'ion_technology', 'hyperspace_technology',
        'plasma_technology', 'combustion_drive', 'impulse_drive', 'hyperspace_drive',
        'espionage_technology', 'computer_technology', 'astrophysics',
        'intergalactic_research_network', 'graviton_technology', 'weapon_technology',
        'shielding_technology', 'armor_technology',
    ];

    public function __construct(
        private SettingsService $settingsService,
        private PlayerServiceFactory $playerServiceFactory,
        private BotAiFfiService $botAiFfiService,
        private BotTurnService $botTurnService,
        private BotOrionService $botOrionService,
        private BotCombatService $botCombatService,
        private BotFleetsaveService $botFleetsaveService,
        private BotColonizationService $botColonizationService,
        private BotPlanetNamer $botPlanetNamer,
        private UnitQueueService $unitQueueService,
        private ObjectService $objectService,
        private ItemService $itemService,
    ) {
    }

    public function isEnabled(): bool
    {
        $fallback = config('bots.admin_autopilot_enabled', false) ? '1' : '0';

        try {
            return $this->settingsService->get(self::SETTING_KEY_ENABLED, $fallback) === '1';
        } catch (Throwable) {
            return $fallback === '1';
        }
    }

    public function setEnabled(bool $enabled): void
    {
        $this->settingsService->set(self::SETTING_KEY_ENABLED, $enabled ? '1' : '0');
    }

    /**
     * @return array<int, int>
     */
    public function getConfiguredUserIds(): array
    {
        $raw = (string) config('bots.admin_autopilot_user_ids', '2');
        $ids = [];
        foreach (explode(',', $raw) as $part) {
            $id = (int) trim($part);
            if ($id > 0) {
                $ids[] = $id;
            }
        }

        return array_values(array_unique($ids));
    }

    public function isActionAllowed(BotAction $action): bool
    {
        if (in_array($action->type, ['build_building', 'launch_research', 'lifeform', 'orion', 'strategic'], true)) {
            return true;
        }

        if ($action->type === 'build_unit') {
            return in_array($action->target, self::ALLOWED_CIVIL_UNITS, true)
                || in_array($action->target, self::ALLOWED_DEFENSE_UNITS, true);
        }

        return false;
    }

    /**
     * Run a single safe autopilot turn for a human Admin account (keeps is_bot=0 untouched).
     *
     * @param (callable(string): void)|null $logger
     * @return array{executed: int, bunker_built: int, skipped: bool, reason: string|null}
     */
    public function processAccount(int $userId, callable|null $logger = null, bool $dryRun = false, bool $force = false): array
    {
        $lock = Cache::lock("admin_autopilot_{$userId}", 120);
        if (!$force && !$lock->get()) {
            return ['executed' => 0, 'bunker_built' => 0, 'skipped' => true, 'reason' => 'locked'];
        }

        $executed = 0;
        $bunkerBuilt = 0;

        try {
            $user = User::find($userId);
            if ($user === null || $user->vacation_mode) {
                return ['executed' => 0, 'bunker_built' => 0, 'skipped' => true, 'reason' => 'missing_or_vacation'];
            }

            if ($user->is_bot) {
                return ['executed' => 0, 'bunker_built' => 0, 'skipped' => true, 'reason' => 'account_is_bot'];
            }

            $playerService = $this->playerServiceFactory->make($user->id, true);
            $profile = BotTurnService::PROFILE_MINER;
            $subType = BotTurnService::SUBTYPE_DEFENSIVE;
            $maxActions = max(10, (int) config('bots.admin_autopilot_max_actions', 80));
            $maxActionsPerPlanet = max(1, min(6, (int) config('bots.admin_autopilot_max_actions_per_planet', 3)));
            $deadline = microtime(true) + max(5.0, (float) config('bots.admin_autopilot_max_seconds', 15.0));

            $allBodies = $playerService->planets->all();
            $allBodyIds = array_map(static fn (PlanetService $b): int => $b->getPlanetId(), $allBodies);
            if ($allBodyIds !== []) {
                app(LifeformService::class)->preloadForPlanets($allBodies);
                BuildingQueueService::preloadForPlanets($allBodyIds);
                UnitQueueService::preloadForPlanets($allBodyIds);
                PlanetService::preloadActiveItemsForPlanets($allBodies);
                if (app()->bound(LithiumService::class)) {
                    LithiumService::preloadConvertersForPlanets($allBodyIds);
                }
                $this->botFleetsaveService->preloadIncomingThreatsForPlanets($allBodyIds);
            }
            BotAiFfiService::preloadOrionAndAllianceForPlayer($playerService);

            $researches = [];
            foreach (self::RESEARCH_KEYS as $tech) {
                $researches[$tech] = $playerService->getResearchLevel($tech);
            }

            $allPlanets = $playerService->planets->allPlanets();
            $empireSaving = false;
            /** @var array<int, bool> $planetSavingMap */
            $planetSavingMap = [];
            /** @var array<int, string> $bunkerSaveReasonMap */
            $bunkerSaveReasonMap = [];

            // PASS 1 (strict priority): Emergency fleetsave + Buildings/Research/LF/Orion/Civil ships across ALL colonies
            foreach ($allPlanets as $planet) {
                if (microtime(true) >= $deadline || $executed >= $maxActions) {
                    break;
                }

                $planet->update();
                $this->ensureResourceBooster90d($playerService, $planet, $dryRun, $logger);
                if (!$dryRun) {
                    $this->botTurnService->managePlanetEnergyAndPower($playerService, $planet, $logger);
                }
                $hasThreat = $this->botFleetsaveService->hasIncomingThreat($planet->getPlanetId());
                if ($hasThreat && !$dryRun) {
                    $this->botFleetsaveService->processFleetsave($playerService, $planet, $logger);
                }

                $planetSaving = false;
                $maxSteps = $dryRun ? 1 : $maxActionsPerPlanet;
                /** @var array<string, true> $seenActionKeys */
                $seenActionKeys = [];

                for ($step = 0; $step < $maxSteps; $step++) {
                    if ($step > 0) {
                        if (microtime(true) >= $deadline || $executed >= $maxActions) {
                            break;
                        }
                        $planet->reloadPlanet();
                        $planet->update();
                        BuildingQueueService::clearCache($planet->getPlanetId());
                    }

                    $ctx = new BotContext(
                        botId: $user->id,
                        botName: $user->username,
                        planetId: $planet->getPlanetId(),
                        planetName: $planet->getPlanetName(),
                        profile: $profile,
                        playerService: $playerService,
                        planetService: $planet,
                        researches: $researches,
                        characterClass: (int) ($user->character_class ?? 0),
                        subType: $subType,
                        incomingThreat: $hasThreat,
                    );

                    $prediction = $this->botAiFfiService->isAvailable() ? $this->botAiFfiService->predict($ctx) : null;
                    $candidates = $prediction !== null
                        ? $this->botAiFfiService->buildAutonomousActions($ctx, $prediction)
                        : [];

                    // Strongly favor buildings, research, lifeforms, and Orion ahead of defense/civil units
                    usort($candidates, static function (BotAction $a, BotAction $b): int {
                        $prio = static fn (BotAction $act): int => match ($act->type) {
                            'build_building', 'launch_research' => 3,
                            'orion', 'lifeform' => 2,
                            'build_unit' => in_array($act->target, self::ALLOWED_CIVIL_UNITS, true) ? 1 : 0,
                            default => 0,
                        };
                        $pa = $prio($a);
                        $pb = $prio($b);
                        if ($pa !== $pb) {
                            return $pb <=> $pa;
                        }

                        return $b->score <=> $a->score;
                    });

                    // Scan ALL candidates before executing/breaking so Pass 2 never spends savings
                    // earmarked for a pending building or research (even when Pass 1 executes a cheaper action).
                    unset($bunkerSaveReasonMap[$planet->getPlanetId()]);
                    foreach ($candidates as $candidate) {
                        if ($candidate->type !== 'strategic' || $candidate->target !== 'save_resources') {
                            continue;
                        }
                        $saveTargetIdx = $candidate->payload['save_target'] ?? null;
                        $savingTop = (bool) ($candidate->payload['saving_for_top_target'] ?? false);
                        if ($savingTop || $saveTargetIdx !== null) {
                            $pct = (int) round(((float) ($candidate->payload['save_progress'] ?? 0.0)) * 100);
                            $targetLabel = is_int($saveTargetIdx) && isset(BotAiFfiService::MACRO_ACTIONS[$saveTargetIdx])
                                ? BotAiFfiService::MACRO_ACTIONS[$saveTargetIdx]
                                : 'bâtiment/recherche';
                            $bunkerSaveReasonMap[$planet->getPlanetId()] = $pct > 0 ? "{$targetLabel} ({$pct}%)" : $targetLabel;
                        }
                        break;
                    }

                    $stepExecuted = false;
                    foreach ($candidates as $action) {
                        if (!$this->isActionAllowed($action)) {
                            continue;
                        }
                        // Defer defense builds to Pass 2 so mines, research, LF, and Orion always spend first
                        if ($action->type === 'build_unit' && in_array($action->target, self::ALLOWED_DEFENSE_UNITS, true)) {
                            continue;
                        }
                        // Skip research_lab upgrades while any research is actively running on the account
                        if ($action->type === 'build_building' && $action->target === 'research_lab' && $playerService->isResearching()) {
                            continue;
                        }
                        if ($action->type === 'strategic' && $action->target === 'save_resources') {
                            $planetSaving = true;
                            $empireSaving = true;
                            break;
                        }
                        $actionKey = "{$action->type}:{$action->target}:{$action->targetLevel}";
                        if (isset($seenActionKeys[$actionKey])) {
                            continue;
                        }
                        if ($dryRun) {
                            $executed++;
                            $stepExecuted = true;
                            if ($logger) {
                                $logger("   [AUTOPILOT DRY-RUN] {$planet->getPlanetName()} -> {$action->type}:{$action->target} (lvl/qty {$action->targetLevel})");
                            }
                            break;
                        }
                        if ($this->botTurnService->executeAutopilotAction($ctx, $action, $logger)) {
                            $executed++;
                            $stepExecuted = true;
                            $seenActionKeys[$actionKey] = true;
                            if ($action->type === 'launch_research') {
                                ResearchQueueService::clearCache($user->id);
                                $playerService->updateResearchQueue();
                                $researches[$action->target] = (int) $playerService->getResearchLevel($action->target);
                            }
                            $this->logEvent('AUTOPILOT_ACTION', [
                                'user_id' => $user->id,
                                'planet_id' => $planet->getPlanetId(),
                                'action' => $action->type . ':' . $action->target,
                                'target_level' => $action->targetLevel,
                                'step' => $step + 1,
                            ]);
                            break;
                        }
                    }

                    if ($planetSaving || !$stepExecuted) {
                        break;
                    }
                }
                $planetSavingMap[$planet->getPlanetId()] = $planetSaving;

                // Queue missing Crawlers (up to usable cap, respecting savings), re-optimize Fusion % / 150% crawler overload,
                // scrap redundant satellites, and proactively reclaim obsolete solar_plant fields (0 DM).
                if (!$dryRun) {
                    $savingForUpgrade = $planetSaving || isset($bunkerSaveReasonMap[$planet->getPlanetId()]);
                    if ($this->botTurnService->ensureOptimalCrawlers($playerService, $planet, $savingForUpgrade, $logger)) {
                        $executed++;
                    }
                    $this->botTurnService->managePlanetEnergyAndPower($playerService, $planet, $logger);
                    $this->botTurnService->manageFullPlanetFields($playerService, $planet, $logger, false);
                }

                // Project Orion (IAS + Lithium converter, zero DM)
                if (!$dryRun && microtime(true) < $deadline && $executed < $maxActions) {
                    $this->botOrionService->processPlanetOrion(
                        $playerService,
                        $planet,
                        $profile,
                        $planetSaving,
                        $logger,
                        $executed,
                        $maxActions,
                        $deadline
                    );
                }

                // Debris recycling (strictly non-offensive)
                if (!$dryRun && microtime(true) < $deadline) {
                    $this->botCombatService->harvestNearbyDebris($planet, $playerService, 5, $logger);
                }
            }

            // Empire-wide non-offensive operations (Orion CC/anomalies, expeditions, intra-empire consolidation) BEFORE Bunker
            if (!$dryRun && microtime(true) < $deadline) {
                $this->botOrionService->processEmpireOrion(
                    $playerService,
                    $profile,
                    $subType,
                    $empireSaving,
                    $logger,
                    $executed,
                    $maxActions,
                    $deadline
                );
                $this->botTurnService->runGlobalExpeditions($playerService, $profile, $logger, $executed, $maxActions, $deadline, 0.85);
                $this->botTurnService->runResourceConsolidation($playerService, $profile, $logger);
                if ($playerService->planets->planetCount() < $playerService->getMaxPlanetAmount()) {
                    $this->botColonizationService->processColonization($playerService, $profile, $logger);
                }
            } elseif ($dryRun && $playerService->planets->planetCount() < $playerService->getMaxPlanetAmount()) {
                $target = $this->botColonizationService->findBestAvailableCoordinate($playerService, $playerService->planets->current(), $profile);
                if ($target !== null && $logger) {
                    $cur = $playerService->planets->planetCount();
                    $max = $playerService->getMaxPlanetAmount();
                    $logger("   [AUTOPILOT DRY-RUN] colonization -> [{$target->asString()}] ({$cur}/{$max})");
                }
            }

            // Rename any planets still carrying generic default names ("Planète mère", "Colonie", etc.)
            $this->botPlanetNamer->renameGenericPlanets($playerService, $logger, $dryRun);

            // PASS 2 (leftover surplus ONLY): Balanced uncapped Bunker defense across all colonies
            // that are NOT saving for a building or research (unless storages are saturated >= 95%).
            foreach ($allPlanets as $planet) {
                if (microtime(true) >= $deadline || $executed >= $maxActions) {
                    break;
                }
                if ($planetSavingMap[$planet->getPlanetId()] ?? false) {
                    continue;
                }
                $planet->reloadPlanet();
                $planet->update();
                $saveReason = $bunkerSaveReasonMap[$planet->getPlanetId()] ?? null;
                $built = $this->spendSurplusOnBunker($playerService, $planet, $dryRun, $logger, $saveReason);
                if ($built > 0) {
                    $bunkerBuilt += $built;
                    $executed++;
                }
            }

            // J+1 cleanup of fleet/expedition/autopilot noise messages (never touches combat/spy/chat/alliance).
            if (!$dryRun) {
                $this->pruneAutopilotMessages($user->id, $logger);
            }

            $this->logEvent('AUTOPILOT_CYCLE_END', [
                'user_id' => $user->id,
                'executed' => $executed,
                'bunker_built' => $bunkerBuilt,
                'dry_run' => $dryRun,
            ]);

            return ['executed' => $executed, 'bunker_built' => $bunkerBuilt, 'skipped' => false, 'reason' => null];
        } catch (Throwable $e) {
            $this->logEvent('AUTOPILOT_ERROR', ['user_id' => $userId, 'error' => $e->getMessage()]);

            return ['executed' => $executed, 'bunker_built' => $bunkerBuilt, 'skipped' => false, 'reason' => $e->getMessage()];
        } finally {
            $this->playerServiceFactory->clearInstances();
            BotAiFfiService::clearCache();
            if (app()->bound(LithiumService::class)) {
                LithiumService::clearCache();
            }
            if ($force || $lock->owner() !== null) {
                $lock->release();
            }
        }
    }

    /**
     * Auto-renew "Booster de ressources +40% (90 jours)" when missing or within 24h of expiry (every 89 days).
     * Uses existing inventory first, otherwise purchases ONLY this single booster ref with Dark Matter.
     *
     * @param (callable(string): void)|null $logger
     */
    private function ensureResourceBooster90d(
        PlayerService $playerService,
        PlanetService $planet,
        bool $dryRun,
        callable|null $logger = null,
    ): bool {
        if ($planet->isMoon()) {
            return false;
        }

        $item = $this->itemService->getItemByRef(self::RESOURCE_BOOSTER_90D_REF);
        if ($item === null) {
            return false;
        }

        $renewThreshold = (int) Date::now()->timestamp + self::RESOURCE_BOOSTER_RENEW_BEFORE_SECONDS;
        $hasActive = $planet->getActiveItems()->contains(
            static fn (PlanetActiveItem $ai): bool => (
                $ai->item_ref === self::RESOURCE_BOOSTER_90D_REF
                || ($ai->item_type === 'booster_all' && $ai->percentage >= 40)
            ) && $ai->time_end > $renewThreshold
        );
        if ($hasActive) {
            return false;
        }

        $userId = $playerService->getId();
        $hasInInventory = UserItem::where('user_id', $userId)
            ->where('item_ref', self::RESOURCE_BOOSTER_90D_REF)
            ->where('amount', '>', 0)
            ->exists();

        $economySpeed = max(1, (int) $this->settingsService->economySpeed());
        $price = $hasInInventory ? 0 : $this->itemService->getItemPrice($item, $economySpeed);

        if (!$hasInInventory) {
            $freshUser = $playerService->getUser()->fresh();
            if ($freshUser === null || $freshUser->dark_matter < $price) {
                return false;
            }
        }

        if ($dryRun) {
            if ($logger) {
                $src = $hasInInventory ? 'inventaire' : number_format($price) . ' AM';
                $logger("   [AUTOPILOT DRY-RUN] {$planet->getPlanetName()} -> booster_40_90d:" . self::RESOURCE_BOOSTER_90D_REF . " ({$src})");
            }

            return true;
        }

        if (!$hasInInventory) {
            $buy = $this->itemService->buyItem($playerService, self::RESOURCE_BOOSTER_90D_REF, $economySpeed);
            if (!($buy['success'] ?? false)) {
                $this->logEvent('AUTOPILOT_BOOSTER_ERROR', [
                    'user_id' => $userId,
                    'planet_id' => $planet->getPlanetId(),
                    'stage' => 'buy',
                    'message' => $buy['message'] ?? 'unknown',
                ]);

                return false;
            }
        }

        $activate = $this->itemService->activateItem($playerService, $planet, self::RESOURCE_BOOSTER_90D_REF);
        if (!($activate['success'] ?? false)) {
            $this->logEvent('AUTOPILOT_BOOSTER_ERROR', [
                'user_id' => $userId,
                'planet_id' => $planet->getPlanetId(),
                'stage' => 'activate',
                'message' => $activate['message'] ?? 'unknown',
            ]);

            return false;
        }

        $this->logEvent('AUTOPILOT_BOOSTER', [
            'user_id' => $userId,
            'planet_id' => $planet->getPlanetId(),
            'item_ref' => self::RESOURCE_BOOSTER_90D_REF,
            'dm_cost' => $price,
            'from_inventory' => $hasInInventory,
        ]);

        if ($logger) {
            $src = $hasInInventory ? 'inventaire' : number_format($price) . ' AM';
            $logger("   ⚡ [Autopilot Booster] {$planet->getPlanetName()} : +40% (90j) activé ({$src})");
        }

        return true;
    }

    /**
     * Spend free planet surplus on uncapped balanced Bunker defense (plus shield domes if missing).
     *
     * @param (callable(string): void)|null $logger
     */
    private function spendSurplusOnBunker(
        PlayerService $playerService,
        PlanetService $planet,
        bool $dryRun,
        callable|null $logger = null,
        string|null $saveReason = null,
    ): int {
        if ($planet->isMoon() || $planet->getObjectLevel('shipyard') < 1 || $planet->energy()->get() < 0) {
            return 0;
        }
        if ($this->unitQueueService->retrieveQueueItems($planet)->count() >= 3) {
            return 0;
        }

        // Hold Bunker defense whenever the planet is saving for a building or research,
        // except when both metal and crystal storages are saturated (>= 95%) and saving wastes production.
        $metalCap = max(1.0, (float) $planet->metalStorage()->get());
        $crystalCap = max(1.0, (float) $planet->crystalStorage()->get());
        $metalFill = $planet->metal()->get() / $metalCap;
        $crystalFill = $planet->crystal()->get() / $crystalCap;
        $isSaturated = $metalFill >= 0.95 && $crystalFill >= 0.95;

        if (!$isSaturated) {
            if ($saveReason !== null) {
                if ($logger) {
                    $logger("   ⏸️ [Autopilot Bunker] {$planet->getPlanetName()} : reporté (économie pour {$saveReason})");
                }

                return 0;
            }
            if ($metalFill < 0.85 && $crystalFill < 0.85) {
                foreach (['metal_mine', 'crystal_mine', 'deuterium_synthesizer'] as $mine) {
                    if (!$planet->hasResources($this->objectService->getObjectPrice($mine, $planet))) {
                        if ($logger) {
                            $logger("   ⏸️ [Autopilot Bunker] {$planet->getPlanetName()} : reporté (économie pour {$mine})");
                        }

                        return 0;
                    }
                }
            }
        }

        // 1. Missing shield domes first (if requirements met & affordable)
        foreach (['large_shield_dome', 'small_shield_dome'] as $dome) {
            if ($planet->getObjectAmount($dome) >= 1) {
                continue;
            }
            if (!ObjectService::objectRequirementsMet($dome, $planet)) {
                continue;
            }
            $price = $this->objectService->getObjectPrice($dome, $planet);
            if ($planet->hasResources($price)) {
                if ($dryRun) {
                    if ($logger) {
                        $logger("   [AUTOPILOT DRY-RUN] {$planet->getPlanetName()} -> bunker:{$dome} x1");
                    }

                    return 1;
                }
                $obj = $this->objectService->getUnitObjectByMachineName($dome);
                $this->unitQueueService->add($planet, $obj->id, 1);
                $this->logEvent('AUTOPILOT_BUNKER', ['planet_id' => $planet->getPlanetId(), 'unit' => $dome, 'amount' => 1]);

                return 1;
            }
        }

        // 2. Uncapped balanced Bunker ratio: pick the most under-represented affordable defense unit
        //    with a safe per-batch cap (50,000/turn) so ultra-wealthy worlds build mixed defenses cleanly
        //    without overflowing int32 or dumping 50% of metal into a single unit stack.
        $rlCurrent = $planet->getObjectAmount('rocket_launcher');
        $rlBase = max(100, $rlCurrent);
        $bestUnit = null;
        $bestDeficitRatio = -INF;
        $bestQty = 0;

        foreach (self::BUNKER_RATIO as $unitName => $ratioPerTenRl) {
            if (!ObjectService::objectRequirementsMet($unitName, $planet)) {
                continue;
            }
            $unitObj = $this->objectService->getUnitObjectByMachineName($unitName);
            $price = $this->objectService->getObjectPrice($unitName, $planet);
            $cm = (float) $price->metal->get();
            $cc = (float) $price->crystal->get();
            $cd = (float) $price->deuterium->get();
            $maxM = $cm > 0 ? (int) floor($planet->metal()->get() / $cm) : PHP_INT_MAX;
            $maxC = $cc > 0 ? (int) floor($planet->crystal()->get() / $cc) : PHP_INT_MAX;
            $maxD = $cd > 0 ? (int) floor($planet->deuterium()->get() / $cd) : PHP_INT_MAX;
            $maxAff = max(0, min($maxM, $maxC, $maxD));
            if ($maxAff <= 0) {
                continue;
            }

            $current = $planet->getObjectAmount($unitName);
            $target = max(1.0, ($rlBase / 10.0) * $ratioPerTenRl);
            $deficitRatio = ($target - $current) / $target;

            if ($deficitRatio > $bestDeficitRatio) {
                $bestDeficitRatio = $deficitRatio;
                $bestUnit = $unitObj;
                $perBatchCap = match ($unitName) {
                    'plasma_turret' => 1000,
                    'gauss_cannon', 'ion_cannon' => 2500,
                    'heavy_laser' => 10000,
                    'light_laser' => 25000,
                    default => 50000,
                };
                $bestQty = min($maxAff, $perBatchCap, max(1, (int) ceil($maxAff * 0.25)));
            }
        }

        if ($bestUnit === null || $bestQty <= 0) {
            return 0;
        }

        if ($dryRun) {
            if ($logger) {
                $logger("   [AUTOPILOT DRY-RUN] {$planet->getPlanetName()} -> bunker:{$bestUnit->machine_name} x{$bestQty}");
            }

            return $bestQty;
        }

        $this->unitQueueService->add($planet, $bestUnit->id, $bestQty);
        $this->logEvent('AUTOPILOT_BUNKER', [
            'user_id' => $playerService->getId(),
            'planet_id' => $planet->getPlanetId(),
            'unit' => $bestUnit->machine_name,
            'amount' => $bestQty,
        ]);

        if ($logger) {
            $logger("   🛡️ [Autopilot Bunker] {$planet->getPlanetName()} : {$bestQty}x {$bestUnit->machine_name}");
        }

        return $bestQty;
    }

    /**
     * Delete autopilot/fleet noise messages older than 24h (J+1), preserving combat/spy reports and human messages.
     *
     * @param (callable(string): void)|null $logger
     */
    private function pruneAutopilotMessages(int $userId, callable|null $logger = null): int
    {
        $cutoff = Date::now()->subDay();
        $deleted = Message::where('user_id', $userId)
            ->where('created_at', '<', $cutoff)
            ->whereNull('espionage_report_id')
            ->whereNull('battle_report_id')
            ->where(static function ($q): void {
                $q->where('key', 'return_of_fleet')
                    ->orWhere('key', 'like', 'expedition_%')
                    ->orWhere('key', 'like', 'transport_%')
                    ->orWhere('key', 'like', 'debris_%')
                    ->orWhere('key', 'like', 'colon%')
                    ->orWhere('key', 'like', 'fleet_return%')
                    ->orWhere('key', 'like', 'recycle%');
            })
            ->delete();

        if ($deleted > 0) {
            $this->logEvent('AUTOPILOT_MESSAGES_PRUNED', [
                'user_id' => $userId,
                'deleted' => $deleted,
            ]);
            if ($logger) {
                $logger("   🧹 [Autopilot] {$deleted} message(s) flotte/expé J+1 supprimé(s).");
            }
        }

        return (int) $deleted;
    }

    /**
     * @param array<string, mixed> $data
     */
    private function logEvent(string $event, array $data): void
    {
        $payload = json_encode(array_merge([
            'timestamp' => Date::now()->format('Y-m-d H:i:s'),
            'event' => $event,
        ], $data), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

        if ($payload !== false) {
            Log::channel('bots')->info($payload);
        }
    }
}
