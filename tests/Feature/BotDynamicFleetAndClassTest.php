<?php

namespace Tests\Feature;

use Modules\Bots\Services\BotTurnService;
use OGame\Enums\CharacterClass;
use OGame\Models\Resources;
use OGame\Models\UnitQueue;
use OGame\Services\ObjectService;
use OGame\Services\PlayerService;
use Tests\IsolatedAccountTestCase;

class BotDynamicFleetAndClassTest extends IsolatedAccountTestCase
{
    public function test_bot_adopts_correct_character_class_according_to_profile(): void
    {
        $botTurnService = resolve(BotTurnService::class);
        $player = $this->planetService->getPlayer();
        $this->assertNotNull($player);
        $user = $player->getUser();

        // 1. Miner profile -> Collector
        $user->is_bot = true;
        $user->bot_profile = BotTurnService::PROFILE_MINER;
        $user->character_class = null;
        $user->save();

        $playerService = resolve(PlayerService::class);
        $playerService->load($user->id);

        $botTurnService->processBotTurn($user->id);

        $user->refresh();
        $this->assertSame(CharacterClass::COLLECTOR->value, $user->character_class);

        // 2. Raider profile -> General
        $user->bot_profile = BotTurnService::PROFILE_RAIDER;
        $user->save();

        $botTurnService->processBotTurn($user->id);

        $user->refresh();
        $this->assertSame(CharacterClass::GENERAL->value, $user->character_class);

        // 3. Scientist profile -> Discoverer
        $user->bot_profile = BotTurnService::PROFILE_SCIENTIST;
        $user->save();

        $botTurnService->processBotTurn($user->id);

        $user->refresh();
        $this->assertSame(CharacterClass::DISCOVERER->value, $user->character_class);
    }

    public function test_bot_dynamically_scales_shipyard_production_with_rich_resources(): void
    {
        $botTurnService = resolve(BotTurnService::class);
        $player = $this->planetService->getPlayer();
        $this->assertNotNull($player);
        $user = $player->getUser();
        $user->is_bot = true;
        $user->bot_profile = BotTurnService::PROFILE_RAIDER;
        $user->bot_sub_type = BotTurnService::SUBTYPE_OFFENSIVE;
        $user->save();

        $objectService = resolve(ObjectService::class);

        // Setup shipyard and research prerequisites for light fighters & cruisers
        $this->planetService->setObjectLevel($objectService->getObjectByMachineName('shipyard')->id, 4);
        $this->planetService->setObjectLevel($objectService->getObjectByMachineName('robot_factory')->id, 2);
        $player->setResearchLevel('combustion_drive', 2);

        // Inject 3,000,000 metal and 1,000,000 crystal into planet
        $this->planetService->addResources(new Resources(3000000, 1000000, 0, 0));

        // Process bot turn
        $botTurnService->processBotTurn($user->id);

        // Verify that unit queue contains a dynamically scaled batch (far exceeding base 50 units)
        $queuedLightFighters = UnitQueue::where('planet_id', $this->planetService->getPlanetId())
            ->where('processed', 0)
            ->sum('object_amount');

        $this->assertGreaterThan(50, $queuedLightFighters);
    }

    public function test_collector_bot_produces_crawlers_up_to_useful_cap(): void
    {
        $botTurnService = resolve(BotTurnService::class);
        $player = $this->planetService->getPlayer();
        $this->assertNotNull($player);
        $user = $player->getUser();
        $user->is_bot = true;
        $user->bot_profile = BotTurnService::PROFILE_MINER;
        $user->bot_sub_type = BotTurnService::SUBTYPE_DEFENSIVE;
        $user->character_class = CharacterClass::COLLECTOR->value;
        $user->save();

        $objectService = resolve(ObjectService::class);

        // Setup prerequisites for crawler (shipyard 5, combustion 4, armor 4, laser 4)
        $this->planetService->setObjectLevel($objectService->getObjectByMachineName('shipyard')->id, 5);
        $this->planetService->setObjectLevel($objectService->getObjectByMachineName('robot_factory')->id, 2);
        $this->planetService->setObjectLevel($objectService->getObjectByMachineName('metal_mine')->id, 10);
        $this->planetService->setObjectLevel($objectService->getObjectByMachineName('crystal_mine')->id, 10);
        $this->planetService->setObjectLevel($objectService->getObjectByMachineName('deuterium_synthesizer')->id, 5);
        $player->setResearchLevel('combustion_drive', 4);
        $player->setResearchLevel('armor_technology', 4);
        $player->setResearchLevel('laser_technology', 4);

        $this->planetService->addResources(new Resources(1000000, 1000000, 500000, 0));

        $botTurnService->processBotTurn($user->id);

        $queuedUnits = UnitQueue::where('planet_id', $this->planetService->getPlanetId())
            ->where('processed', 0)
            ->sum('object_amount');

        $this->assertGreaterThan(0, $queuedUnits);
    }

    public function test_scientist_bot_produces_pathfinder_when_prerequisites_met(): void
    {
        $botTurnService = resolve(BotTurnService::class);
        $player = $this->planetService->getPlayer();
        $this->assertNotNull($player);
        $user = $player->getUser();
        $user->is_bot = true;
        $user->bot_profile = BotTurnService::PROFILE_SCIENTIST;
        $user->bot_sub_type = BotTurnService::SUBTYPE_OFFENSIVE;
        $user->character_class = CharacterClass::DISCOVERER->value;
        $user->save();

        $objectService = resolve(ObjectService::class);

        // Setup prerequisites for pathfinder (shipyard 5, shield tech 5, energy tech 5, hyperspace tech 3, hyperspace drive 2)
        $this->planetService->setObjectLevel($objectService->getObjectByMachineName('shipyard')->id, 5);
        $this->planetService->setObjectLevel($objectService->getObjectByMachineName('robot_factory')->id, 2);
        $player->setResearchLevel('hyperspace_drive', 2);
        $player->setResearchLevel('hyperspace_technology', 3);
        $player->setResearchLevel('shielding_technology', 5);
        $player->setResearchLevel('energy_technology', 5);

        $this->planetService->addResources(new Resources(1000000, 1000000, 500000, 0));

        $botTurnService->processBotTurn($user->id);

        $queuedUnits = UnitQueue::where('planet_id', $this->planetService->getPlanetId())
            ->where('processed', 0)
            ->sum('object_amount');

        $this->assertGreaterThan(0, $queuedUnits);
    }
}
