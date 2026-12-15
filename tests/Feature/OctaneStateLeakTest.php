<?php

namespace Tests\Feature;

use Modules\Bots\Services\BotCombatService;
use Modules\Bots\Services\BotThreatAdaptationService;
use OGame\Factories\PlanetServiceFactory;
use OGame\Factories\PlayerServiceFactory;
use OGame\Listeners\OctaneResetStateListener;
use OGame\Models\Planet;
use OGame\Services\BuildingQueueService;
use OGame\Services\LifeformService;
use OGame\Services\PlayerService;
use OGame\Services\ResearchQueueService;
use OGame\Services\SettingsService;
use OGame\Services\UnitQueueService;
use ReflectionClass;
use Tests\IsolatedAccountTestCase;

/**
 * Test memory state isolation and anti-leak listeners for Laravel Octane (Phase 7).
 */
class OctaneStateLeakTest extends IsolatedAccountTestCase
{
    /**
     * Test that OctaneResetStateListener flushes player instances, factory caches and static models.
     */
    public function testOctaneResetStateListenerClearsAllCaches(): void
    {
        $player = $this->planetService->getPlayer();
        $this->assertNotNull($player);

        // Bind request-scoped instance
        app()->instance(PlayerService::class, $player);
        $this->assertTrue(app()->bound(PlayerService::class));

        // Warm up factories
        $playerFactory = app(PlayerServiceFactory::class);
        $playerFactory->make($player->getId());

        $planetFactory = app(PlanetServiceFactory::class);
        $planetFactory->make($this->planetService->getPlanetId());

        // Warm up lifeform & queue/slot static caches
        $planetModel = Planet::find($this->planetService->getPlanetId());
        $this->assertNotNull($planetModel);
        $lifeformService = resolve(LifeformService::class);
        $lifeformService->getLifeform($planetModel);

        resolve(BuildingQueueService::class)->retrieveQueueItems($this->planetService);
        resolve(UnitQueueService::class)->retrieveQueueItems($this->planetService);
        resolve(ResearchQueueService::class)->retrieveQueueItemsForPlayer($player);
        $player->getFleetSlotsInUse();
        $player->getExpeditionSlotsInUse();

        // Warm up SettingsService in-memory cache and shared layout flags
        $settingsService = app(SettingsService::class);
        $settingsService->economySpeed();
        view()->share('planet_move_in_progress', true);

        // Trigger the listener
        $listener = new OctaneResetStateListener();
        $listener->handle();

        // 1. Verify request-scoped instance was cleared
        $this->assertFalse(app()->isShared(PlayerService::class));

        // 2. Verify factory caches were flushed (making a new instance creates fresh reference)
        $newPlayerService = $playerFactory->make($player->getId());
        $this->assertNotSame($player, $newPlayerService);

        // 3. Verify static caches were purged
        $refLifeform = new ReflectionClass(LifeformService::class);
        $this->assertEmpty($refLifeform->getProperty('lifeformCache')->getValue());

        $refThreat = new ReflectionClass(BotThreatAdaptationService::class);
        $this->assertEmpty($refThreat->getProperty('threatCache')->getValue());

        $refBuildingQueue = new ReflectionClass(BuildingQueueService::class);
        $this->assertEmpty($refBuildingQueue->getProperty('queueItemsCache')->getValue());

        $refUnitQueue = new ReflectionClass(UnitQueueService::class);
        $this->assertEmpty($refUnitQueue->getProperty('queueItemsCache')->getValue());

        $refResearchQueue = new ReflectionClass(ResearchQueueService::class);
        $this->assertEmpty($refResearchQueue->getProperty('queueItemsByUserCache')->getValue());

        $refPlayer = new ReflectionClass(PlayerService::class);
        $this->assertEmpty($refPlayer->getProperty('fleetSlotsInUseCache')->getValue());
        $this->assertEmpty($refPlayer->getProperty('expeditionSlotsInUseCache')->getValue());

        $refBotCombat = new ReflectionClass(BotCombatService::class);
        $this->assertEmpty($refBotCombat->getProperty('enemyAllianceIdsCache')->getValue());

        $refSettings = new ReflectionClass(SettingsService::class);
        $this->assertEmpty($refSettings->getProperty('settings')->getValue($settingsService));
        $this->assertFalse(view()->shared('planet_move_in_progress'));
    }
}
