<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Modules\Bots\Services\BotContext;
use Modules\Bots\Services\BotLifeformService;
use Modules\Bots\Services\BotTurnService;
use OGame\Enums\LifeformType;
use OGame\Models\Resources;
use OGame\Services\LifeformService;
use Tests\IsolatedAccountTestCase;

/**
 * Tests for Bot AI Phase 1 Lifeforms sanitation: mineral_research_centre fix,
 * population/food caps, energy & save guards, anti-wipe protection, artifact swaps,
 * ROI tech ranking, and zero-SQL evaluation after preload.
 */
class BotLifeformServiceTest extends IsolatedAccountTestCase
{
    private LifeformService $lifeformService;

    private BotLifeformService $botLifeformService;

    protected function setUp(): void
    {
        parent::setUp();
        LifeformService::clearCache();
        $this->lifeformService = resolve(LifeformService::class);
        $this->botLifeformService = resolve(BotLifeformService::class);
    }

    protected function tearDown(): void
    {
        LifeformService::clearCache();
        parent::tearDown();
    }

    public function test_mineral_research_centre_applies_all_mine_production_bonus(): void
    {
        $planet = $this->planetService->getPlanet();
        $this->planetSetObjectLevel('metal_mine', 20);
        $this->planetSetObjectLevel('crystal_mine', 18);
        $this->planetSetObjectLevel('deuterium_synthesizer', 16);
        $this->planetSetObjectLevel('solar_plant', 30);

        $this->lifeformService->chooseSpecies($planet, LifeformType::ROCKTAL);
        $this->planetService->updateResourceProductionStats();
        $baseMetalProd = $this->planetService->getMetalProductionPerHour();
        $baseCrystalProd = $this->planetService->getCrystalProductionPerHour();

        // Upgrade Rock'tal Slot 11 mineral_research_centre (12111) to level 5 (+5% all_mine_production)
        for ($i = 0; $i < 5; $i++) {
            $this->lifeformService->upgradeBuilding($planet, 12111);
        }

        $bonuses = $this->lifeformService->getPlanetBonuses($planet);
        $this->assertEqualsWithDelta(0.05, $bonuses['all_mine_production'], 0.0001);

        $this->planetService->updateResourceProductionStats();
        $this->assertGreaterThan($baseMetalProd, $this->planetService->getMetalProductionPerHour());
        $this->assertGreaterThan($baseCrystalProd, $this->planetService->getCrystalProductionPerHour());
    }

    public function test_population_cap_stops_housing_and_food_spam_when_all_slots_unlocked(): void
    {
        $planet = $this->planetService->getPlanet();
        $player = $this->planetService->getPlayer();
        $this->assertNotNull($player);
        $user = $player->getUser();
        $this->lifeformService->discoverSpecies($user, LifeformType::ROCKTAL);

        $this->planetSetObjectLevel('metal_mine', 26);
        $this->planetSetObjectLevel('crystal_mine', 24);
        $this->planetSetObjectLevel('deuterium_synthesizer', 22);
        $this->planetSetObjectLevel('solar_plant', 40);
        $this->planetService->updateResourceProductionStats();
        $this->planetService->addResources(new Resources(50_000_000, 30_000_000, 15_000_000, 0));

        $this->lifeformService->chooseSpecies($planet, LifeformType::ROCKTAL);
        $lifeform = $this->lifeformService->getLifeform($planet);
        // Set housing/food/schools high enough to unlock all 18 tech slots, leaving econ buildings affordable.
        // Note: Slot 4 = rune_forge (12104) acts as school_t2 in LifeformService demographics cascade.
        $lifeform->buildings = [
            12101 => 56, // meditation_enclave (housing T1)
            12102 => 60, // crystal_farm (food)
            12103 => 20, // rune_technologium
            12104 => 20, // rune_forge (metal_production + school T2 slot 4)
            12110 => 20, // deuterium_synthesizer_booster — school T3 slot 10
        ];
        $lifeform->save();
        $this->lifeformService->updateLifeformState($planet);
        $lifeform = $this->lifeformService->getLifeform($planet);

        $this->assertTrue($this->lifeformService->isSlotUnlocked($planet, 18));

        $popUnlock = $this->botLifeformService->computePopulationUnlockTarget($planet, $lifeform);
        $this->assertFalse($popUnlock['needs_unlock']);
        $this->assertNull($popUnlock['recommended_slot_index']);

        Config::set('bots.max_lifeform_upgrades_per_planet', 1);
        $turnActions = 0;
        $this->botLifeformService->processPlanetLifeforms(
            $player,
            $this->planetService,
            BotTurnService::PROFILE_MINER,
            false,
            null,
            $turnActions
        );

        $updated = $this->lifeformService->getLifeform($planet);
        // Housing (12101) and food (12102) MUST stay untouched; econ/gateway building must advance instead.
        $this->assertSame(56, (int) ($updated->buildings[12101] ?? 0));
        $this->assertSame(60, (int) ($updated->buildings[12102] ?? 0));
        $this->assertGreaterThan(0, $turnActions);
    }

    public function test_process_planet_lifeforms_respects_should_save_resources(): void
    {
        $planet = $this->planetService->getPlanet();
        $this->lifeformService->chooseSpecies($planet, LifeformType::HUMANS);

        $this->planetService->addResources(new Resources(1_000_000, 1_000_000, 500_000, 0));
        $metalBefore = $this->planetService->metal()->get();
        $crystalBefore = $this->planetService->crystal()->get();
        $deutBefore = $this->planetService->deuterium()->get();

        $turnActions = 0;
        $player = $this->planetService->getPlayer();
        $this->assertNotNull($player);
        $this->botLifeformService->processPlanetLifeforms(
            $player,
            $this->planetService,
            BotTurnService::PROFILE_SCIENTIST,
            true,
            null,
            $turnActions
        );

        $lifeform = $this->lifeformService->getLifeform($planet);
        $this->assertSame(0, $turnActions);
        $this->assertEmpty($lifeform->buildings ?? []);
        $this->assertSame($metalBefore, $this->planetService->metal()->get());
        $this->assertSame($crystalBefore, $this->planetService->crystal()->get());
        $this->assertSame($deutBefore, $this->planetService->deuterium()->get());
    }

    public function test_energy_guard_blocks_energy_hungry_lf_building_on_energy_deficit(): void
    {
        $planet = $this->planetService->getPlanet();
        // Force negative net energy (-200) via high mine levels with 0 solar plant.
        $this->planetSetObjectLevel('metal_mine', 15);
        $this->planetSetObjectLevel('crystal_mine', 12);
        $this->planetSetObjectLevel('solar_plant', 0);
        $this->planetService->updateResourceProductionStats();
        $this->planetService->addResources(new Resources(2_000_000, 2_000_000, 1_000_000, 0));

        $this->lifeformService->chooseSpecies($planet, LifeformType::ROCKTAL);
        $lifeform = $this->lifeformService->getLifeform($planet);
        // Unlock prerequisites for energy-free disruption_chamber (12107) AND energy-hungry oriktorium (12105, E_base=60)
        // plus energy-producing magma_forge (12106, energy_production).
        $lifeform->buildings = [
            12101 => 56,
            12102 => 60,
            12103 => 8,
            12104 => 20,
            12110 => 20,
        ];
        $lifeform->save();
        $this->lifeformService->updateLifeformState($planet);
        $lifeform = $this->lifeformService->getLifeform($planet);

        $this->assertLessThan(0, $this->planetService->energy()->get());

        $ranked = $this->botLifeformService->rankBuildingCandidatesByRoi(
            $this->planetService,
            $planet,
            $lifeform,
            BotTurnService::PROFILE_MINER,
            false
        );

        $rankedIds = array_map(static fn (array $item): int => $item['building']->id, $ranked);
        // Energy-consuming 12105 (oriktorium, E_base=60) MUST be blocked when net energy < 0.
        $this->assertNotContains(12105, $rankedIds);
        // Energy-exempt magma_forge (12106, energy_production) and E=0 disruption_chamber (12107) remain eligible.
        $this->assertContains(12106, $rankedIds);
        $this->assertContains(12107, $rankedIds);
    }

    public function test_anti_wipe_protects_developed_humans_planet_while_fresh_colony_switches(): void
    {
        $player = $this->planetService->getPlayer();
        $this->assertNotNull($player);
        $user = $player->getUser();
        $this->lifeformService->discoverSpecies($user, LifeformType::ROCKTAL);

        // Planet 1: developed Humans planet (>= 8 invested levels) must NOT be wiped to Rock'tal.
        $developedPlanet = $this->planetService->getPlanet();
        $this->lifeformService->chooseSpecies($developedPlanet, LifeformType::HUMANS);
        $lf1 = $this->lifeformService->getLifeform($developedPlanet);
        $lf1->buildings = [11101 => 10, 11102 => 8];
        $lf1->save();

        $after1 = $this->botLifeformService->ensureSpeciesSelection(
            $developedPlanet,
            $user,
            BotTurnService::PROFILE_MINER,
            'Homeworld'
        );
        $this->assertSame(LifeformType::HUMANS, $after1->lifeform_type);
        $this->assertSame(10, (int) ($after1->buildings[11101] ?? 0));

        // Fresh second planet (NONE): adopts Rock'tal directly once discovered.
        $this->assertNotNull($this->secondPlanetService);
        $freshPlanet = $this->secondPlanetService->getPlanet();
        $after2 = $this->botLifeformService->ensureSpeciesSelection(
            $freshPlanet,
            $user,
            BotTurnService::PROFILE_MINER,
            'Colony2'
        );
        $this->assertSame(LifeformType::ROCKTAL, $after2->lifeform_type);
    }

    public function test_cross_species_artifact_swap_and_roi_tech_ranking(): void
    {
        $player = $this->planetService->getPlayer();
        $this->assertNotNull($player);
        $user = $player->getUser();
        $this->lifeformService->discoverSpecies($user, LifeformType::ROCKTAL);
        $user->artifacts = 400;
        $user->save();

        $planet = $this->planetService->getPlanet();
        $this->planetSetObjectLevel('metal_mine', 28);
        $this->planetSetObjectLevel('crystal_mine', 25);
        $this->planetSetObjectLevel('deuterium_synthesizer', 24);
        $this->planetSetObjectLevel('solar_plant', 40);
        $this->planetService->updateResourceProductionStats();
        $this->planetService->addResources(new Resources(20_000_000, 15_000_000, 10_000_000, 0));

        $this->lifeformService->chooseSpecies($planet, LifeformType::ROCKTAL);
        $lf = $this->lifeformService->getLifeform($planet);
        $lf->buildings = [12101 => 30, 12102 => 30, 12103 => 8, 12104 => 12];
        $lf->save();
        $this->lifeformService->updateLifeformState($planet);
        $lf = $this->lifeformService->getLifeform($planet);

        $this->assertTrue($this->lifeformService->isSlotUnlocked($planet, 8));

        // Slot 8 (T2, 400 artifacts): Miner should swap Rock'tal heavy_fighter_boost (12208) -> Human plasma_igniters (11208).
        $swapped = $this->botLifeformService->maybeSwapTechWithArtifacts(
            $planet,
            $user,
            8,
            BotTurnService::PROFILE_MINER,
            [LifeformType::HUMANS->value, LifeformType::ROCKTAL->value],
            2
        );

        $this->assertTrue($swapped);
        $freshUser = $user->fresh();
        $this->assertNotNull($freshUser);
        $this->assertSame(0, (int) $freshUser->artifacts);
        $slot8Info = $this->lifeformService->getTechSlotInfo($planet, 8);
        $this->assertSame(11208, $slot8Info['tech_id']);

        // Rank techs on this Miner planet (no Ambassador priority): plasma_igniters (11208) or metal/crystal tech must outrank volcanic_batteries energy Slot 1.
        $lf = $this->lifeformService->getLifeform($planet);
        $ranked = $this->botLifeformService->rankTechCandidatesByRoi(
            $this->planetService,
            $planet,
            $lf,
            $user,
            BotTurnService::PROFILE_MINER,
            'all',
            false,
            null,
            2,
            false
        );

        $this->assertNotEmpty($ranked);
        $slotOrder = array_column($ranked, 'slot_index');
        $this->assertLessThan(
            array_search(1, $slotOrder, true),
            array_search(2, $slotOrder, true),
            'Acoustic scanning (slot 2 metal prod) must rank higher in Miner ROI than energy-only slot 1.'
        );
    }

    public function test_evaluate_lifeform_state_runs_with_zero_sql_after_preload(): void
    {
        $planet = $this->planetService->getPlanet();
        $this->planetSetObjectLevel('metal_mine', 18);
        $this->planetSetObjectLevel('crystal_mine', 16);
        $this->planetSetObjectLevel('solar_plant', 30);

        $this->lifeformService->chooseSpecies($planet, LifeformType::ROCKTAL);
        $lf = $this->lifeformService->getLifeform($planet);
        $lf->buildings = [12101 => 15, 12102 => 15, 12103 => 3, 12104 => 2];
        $lf->save();
        $this->lifeformService->updateLifeformState($planet);

        LifeformService::clearCache();
        $this->lifeformService->preloadForPlanets([$this->planetService]);

        $player = $this->planetService->getPlayer();
        $this->assertNotNull($player);
        $context = new BotContext(
            botId: $player->getId(),
            botName: 'test_bot',
            planetId: $planet->id,
            planetName: 'Main',
            profile: BotTurnService::PROFILE_MINER,
            playerService: $player,
            planetService: $this->planetService,
        );

        DB::flushQueryLog();
        DB::enableQueryLog();
        $state = $this->botLifeformService->evaluateLifeformState($context);
        $queries = DB::getQueryLog();
        DB::disableQueryLog();

        $this->assertCount(0, $queries, 'Expected zero SQL queries after LifeformService::preloadForPlanets().');
        $this->assertTrue($state['has_lifeform']);
        $this->assertSame(LifeformType::ROCKTAL->value, $state['species']);
        $this->assertGreaterThan(0, $state['unlocked_slots']);
    }
}
