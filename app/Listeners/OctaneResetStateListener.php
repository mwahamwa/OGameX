<?php

namespace OGame\Listeners;

use Modules\Bots\Services\BotAiFfiService;
use Modules\Bots\Services\BotCombatService;
use Modules\Bots\Services\BotFleetsaveService;
use Modules\Bots\Services\BotThreatAdaptationService;
use Modules\GalacticEvents\Services\GalaxyAnomalyService;
use Modules\ProjectOrion\Services\ControlCenterService;
use Modules\ProjectOrion\Services\LithiumService;
use Modules\ProjectOrion\Services\OrionAnomalyService;
use Modules\ProjectOrion\Services\OrionGroupService;
use OGame\Factories\PlanetServiceFactory;
use OGame\Factories\PlayerServiceFactory;
use OGame\Services\AllianceJumpBeaconService;
use OGame\Services\BuildingQueueService;
use OGame\Services\LifeformService;
use OGame\Services\PlayerService;
use OGame\Services\ResearchQueueService;
use OGame\Services\SettingsService;
use OGame\Services\UnitQueueService;

/**
 * Reset in-memory application state and cached singletons after each Octane request.
 */
class OctaneResetStateListener
{
    /**
     * Handle the event.
     *
     * @param mixed $event
     * @return void
     */
    public function handle(mixed $event = null): void
    {
        // 1. Forget request-scoped PlayerService instance and shared layout flags
        app()->forgetInstance(PlayerService::class);
        if (app()->bound('view')) {
            view()->share('planet_move_in_progress', false);
        }

        // 2. Clear factory & settings in-memory caches
        if (app()->bound(SettingsService::class)) {
            app(SettingsService::class)->clearCache();
        }

        if (app()->bound(PlayerServiceFactory::class)) {
            app(PlayerServiceFactory::class)->clearInstances();
        }

        if (app()->bound(PlanetServiceFactory::class)) {
            app(PlanetServiceFactory::class)->clearInstances();
        }

        // 3. Clear in-memory static caches
        AllianceJumpBeaconService::clearCache();
        LifeformService::clearCache();
        if (app()->bound(BotThreatAdaptationService::class)) {
            BotThreatAdaptationService::clearCache();
        }
        BuildingQueueService::clearCache();
        UnitQueueService::clearCache();
        ResearchQueueService::clearCache();
        PlayerService::clearFleetSlotCache();
        if (app()->bound(BotCombatService::class)) {
            BotCombatService::clearCache();
        }
        if (class_exists(BotFleetsaveService::class)) {
            BotFleetsaveService::clearCache();
        }
        if (class_exists(BotAiFfiService::class)) {
            BotAiFfiService::clearCache();
        }
        if (app()->bound(ControlCenterService::class)) {
            ControlCenterService::clearCache();
        }
        if (app()->bound(LithiumService::class)) {
            LithiumService::clearCache();
        }
        if (app()->bound(OrionAnomalyService::class)) {
            OrionAnomalyService::clearCache();
        }
        if (app()->bound(OrionGroupService::class)) {
            OrionGroupService::clearCache();
        }
        if (class_exists(GalaxyAnomalyService::class)) {
            GalaxyAnomalyService::clearCache();
        }
    }
}
