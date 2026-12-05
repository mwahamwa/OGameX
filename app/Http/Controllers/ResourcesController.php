<?php

namespace OGame\Http\Controllers;

use Exception;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Date;
use Illuminate\View\View;
use OGame\Enums\LifeformType;
use OGame\Http\Controllers\Abstracts\AbstractBuildingsController;
use OGame\Models\{
    ProductionIndex,
    Resources,
};
use OGame\Services\BuildingQueueService;
use OGame\Services\CharacterClassService;
use OGame\Services\LifeformService;
use OGame\Services\ObjectService;
use OGame\Services\PlayerService;
use OGame\Services\SettingsService;
use OGame\Services\UnitQueueService;

class ResourcesController extends AbstractBuildingsController
{
    /**
     * ResearchController constructor.
     */
    public function __construct(BuildingQueueService $queue)
    {
        $this->route_view_index = 'resources.index';
        parent::__construct($queue);
    }

    /**
     * Shows the resources index page
     *
     * @param Request $request
     * @param PlayerService $player
     * @return View
     * @throws Exception
     */
    public function index(Request $request, PlayerService $player): View
    {
        $this->setBodyId('resources');
        $this->planet = $player->planets->current();

        if ($this->planet->isPlanet()) {
            $this->header_filename_objects = [1, 2, 3, 4, 12, 212];
        } elseif ($this->planet->isMoon()) {
            $this->header_filename_objects = [41, 42, 43];
        }

        $resourceObjects = ['metal_mine', 'crystal_mine', 'deuterium_synthesizer', 'solar_plant', 'fusion_plant', 'solar_satellite', 'metal_store', 'crystal_store', 'deuterium_store'];
        if ($this->planet->isPlanet()) {
            array_splice($resourceObjects, 6, 0, ['crawler']);
        }
        $this->objects = [0 => $resourceObjects];

        $unitQueue = resolve(UnitQueueService::class);
        $unit_full_queue = $unitQueue->retrieveQueue($this->planet);
        $unit_build_active = $unit_full_queue->getCurrentlyBuildingFromQueue();
        $unit_build_queue = $unit_full_queue->getQueuedFromQueue();

        $unit_queue_time_end = $unitQueue->retrieveQueueTimeEnd($this->planet);
        $unit_queue_time_countdown = 0;
        if ($unit_queue_time_end > 0) {
            $unit_queue_time_countdown = $unit_queue_time_end - (int)Date::now()->timestamp;
        }

        return view('ingame.resources.index')->with(
            parent::indexPageParams($request, $player) + [
                'unit_build_active' => $unit_build_active,
                'unit_build_queue' => $unit_build_queue,
                'unit_queue_time_countdown' => $unit_queue_time_countdown,
            ]
        );
    }

    /**
     * Handles the resources page AJAX requests.
     *
     * @param Request $request
     * @param PlayerService $player
     * @return JsonResponse
     * @throws Exception
     */
    public function ajax(Request $request, PlayerService $player): JsonResponse
    {
        return $this->ajaxHandler($request, $player);
    }

    /**
     * Resources settings page.
     *
     * @param Request $request
     * @param PlayerService $player
     * @return View
     * @throws Exception
     */
    public function settings(Request $request, PlayerService $player): View
    {
        $this->setBodyId('resourceSettings');
        $this->planet = $player->planets->current();
        $this->planet->updateResourceProductionStats(true);
        $user = $player->getUser();

        $building_resource_rows = [];
        $building_energy_rows = [];

        $productionindex_total = new ProductionIndex();
        $productionindex_total->total->add($this->planet->getPlanetBasicIncome());

        $baseMetalMine = 0;
        $baseCrystalMine = 0;
        $baseDeuteriumMine = 0;
        $baseEnergy = 0;

        foreach (ObjectService::getGameObjectsWithProduction() as $building) {
            $level = $this->planet->getObjectLevel($building->machine_name);
            $productionindex = $this->planet->getObjectProductionIndex($building, $level);

            $productionindex_total->add($productionindex);

            if ($building->machine_name === 'metal_mine') {
                $baseMetalMine = $productionindex->mine->metal->get();
            } elseif ($building->machine_name === 'crystal_mine') {
                $baseCrystalMine = $productionindex->mine->crystal->get();
            } elseif ($building->machine_name === 'deuterium_synthesizer') {
                $baseDeuteriumMine = $productionindex->mine->deuterium->get();
            }

            if ($productionindex->mine->energy->get() > 0) {
                $baseEnergy += $productionindex->mine->energy->get();
            }

            $production_without_class = new Resources();
            $production_without_class->add($productionindex->mine);
            $production_without_class->add($productionindex->plasma_technology);
            $production_without_class->add($productionindex->planet_slot);
            $production_without_class->add($productionindex->engineer);
            $production_without_class->add($productionindex->geologist);
            $production_without_class->add($productionindex->commanding_staff);
            $production_without_class->add($productionindex->items);
            $production_without_class->add($productionindex->lifeforms);

            $production_without_class->metal->set(ceil($production_without_class->metal->get()));
            $production_without_class->crystal->set(ceil($production_without_class->crystal->get()));
            $production_without_class->deuterium->set(ceil($production_without_class->deuterium->get()));
            $production_without_class->energy->set(floor($production_without_class->energy->get()));

            $percentage = $this->planet->getBuildingPercent($building->machine_name);

            if ($production_without_class->energy->get() < 0) {
                $building_resource_rows[] = [
                    'id' => $building->id,
                    'title' => $building->title,
                    'level' => $level,
                    'production' => $production_without_class,
                    'actual_energy_use' => floor($production_without_class->energy->get() * ($this->planet->getResourceProductionFactor() / 100)),
                    'percentage' => $percentage,
                ];
            } else {
                $building_energy_rows[] = [
                    'id' => $building->id,
                    'type' => $building->type,
                    'title' => $building->title,
                    'level' => $level,
                    'production' => $production_without_class,
                    'percentage' => $percentage,
                ];
            }
        }

        if ($user->hasOfficer('geologist')) {
            $productionindex_total->geologist->metal->set(floor($baseMetalMine * 0.10));
            $productionindex_total->geologist->crystal->set(floor($baseCrystalMine * 0.10));
            $productionindex_total->geologist->deuterium->set(floor($baseDeuteriumMine * 0.10));
        }

        if ($user->hasOfficer('engineer')) {
            $productionindex_total->engineer->energy->set(floor($baseEnergy * 0.10));
        }

        if ($user->hasCommandStaff()) {
            $productionindex_total->commanding_staff->metal->set(floor($baseMetalMine * 0.02));
            $productionindex_total->commanding_staff->crystal->set(floor($baseCrystalMine * 0.02));
            $productionindex_total->commanding_staff->deuterium->set(floor($baseDeuteriumMine * 0.02));
            $productionindex_total->commanding_staff->energy->set(floor($baseEnergy * 0.02));
        }

        $metalMine = ObjectService::getGameObjectsWithProductionByMachineName('metal_mine');
        $settingsService = app(SettingsService::class);
        $metalMine->production->planetService = $this->planet;
        $metalMine->production->playerService = $player;
        $metalMine->production->characterClassService = app(CharacterClassService::class);
        $metalMine->production->universe_speed = $settingsService->economySpeed();
        $crawlerEnergy = $metalMine->production->getCrawlerEnergyConsumption();
        $productionindex_total->crawler->energy->set($crawlerEnergy);

        $production_factor = $this->planet->getResourceProductionFactor();

        // Use the same stored planet values as the header so both always match.
        $productionindex_total->total->metal->set($this->planet->getMetalProductionPerHour());
        $productionindex_total->total->crystal->set($this->planet->getCrystalProductionPerHour());
        $productionindex_total->total->deuterium->set($this->planet->getDeuteriumProductionPerHour());
        $productionindex_total->total->energy->set($this->planet->energy()->get());

        $crawler_count = $this->planet->getObjectAmount('crawler');
        $metalMineLevel = $this->planet->getObjectLevel('metal_mine');
        $crystalMineLevel = $this->planet->getObjectLevel('crystal_mine');
        $deuteriumMineLevel = $this->planet->getObjectLevel('deuterium_synthesizer');
        $max_crawlers = ($metalMineLevel + $crystalMineLevel + $deuteriumMineLevel) * 8;
        $crawler_percentage = $this->planet->getBuildingPercent('crawler');

        $characterClassService = app(CharacterClassService::class);
        $max_crawlers = (int)floor($max_crawlers * $characterClassService->getUsableCrawlersMultiplier($user, $player->hasGeologist()));
        $max_crawler_overload = $characterClassService->getMaxCrawlerOverload($user);

        $lifeformService = app(LifeformService::class);
        $lifeform = $lifeformService->getLifeform($this->planet->getPlanet());

        $lifeform_building_rows = [];
        if ($lifeform->lifeform_type !== LifeformType::NONE) {
            $lfBuildings = ObjectService::getLifeformBuildingObjectsByType($lifeform->lifeform_type);
            foreach ($lfBuildings as $b) {
                if ($b->slot_index >= 3 && $b->slot_index <= 12) {
                    $bLevel = $lifeformService->getBuildingLevel($this->planet->getPlanet(), $b->id);
                    $energyCost = $lifeformService->getBuildingCurrentEnergyCost($this->planet->getPlanet(), $b->id);
                    $lifeform_building_rows[] = [
                        'id' => $b->id,
                        'title' => $b->title,
                        'level' => $bLevel,
                        'metal' => 0,
                        'crystal' => 0,
                        'deuterium' => 0,
                        'energy' => $energyCost > 0 ? -$energyCost : 0,
                    ];
                }
            }
        }

        $planetBonuses = $lifeformService->getPlanetBonuses($this->planet->getPlanet());
        $empireBonuses = $lifeformService->getEmpireBonuses($user);

        $metalBonusPct = ($planetBonuses['metal_production'] ?? 0.0) + ($planetBonuses['all_mine_production'] ?? 0.0) + ($planetBonuses['all_production'] ?? 0.0)
            + ($empireBonuses['metal_production'] ?? 0.0) + ($empireBonuses['all_mine_production'] ?? 0.0) + ($empireBonuses['all_production'] ?? 0.0);
        $crystalBonusPct = ($planetBonuses['crystal_production'] ?? 0.0) + ($planetBonuses['all_mine_production'] ?? 0.0) + ($planetBonuses['all_production'] ?? 0.0)
            + ($empireBonuses['crystal_production'] ?? 0.0) + ($empireBonuses['all_mine_production'] ?? 0.0) + ($empireBonuses['all_production'] ?? 0.0);
        $deutBonusPct = ($planetBonuses['deuterium_production'] ?? 0.0) + ($planetBonuses['all_mine_production'] ?? 0.0) + ($planetBonuses['all_production'] ?? 0.0)
            + ($empireBonuses['deuterium_production'] ?? 0.0) + ($empireBonuses['all_mine_production'] ?? 0.0) + ($empireBonuses['all_production'] ?? 0.0);
        $energyBonusPct = ($planetBonuses['energy_production'] ?? 0.0) + ($empireBonuses['energy_production'] ?? 0.0);

        $lfMetal = (int) floor($baseMetalMine * $metalBonusPct);
        $lfCrystal = (int) floor($baseCrystalMine * $crystalBonusPct);
        $lfDeut = (int) floor($baseDeuteriumMine * $deutBonusPct);
        $lfEnergy = (int) floor($baseEnergy * $energyBonusPct);

        $productionindex_total->lifeforms->metal->set($lfMetal);
        $productionindex_total->lifeforms->crystal->set($lfCrystal);
        $productionindex_total->lifeforms->deuterium->set($lfDeut);
        $productionindex_total->lifeforms->energy->set($lfEnergy);

        return view('ingame.resources.settings')->with([
            'currentPlayer' => $player,
            'basic_income' => $this->planet->getPlanetBasicIncome(),
            'planet_name' => $this->planet->getPlanetName(),
            'building_resource_rows' => $building_resource_rows,
            'building_energy_rows' => $building_energy_rows,
            'lifeform_building_rows' => $lifeform_building_rows,
            'production_total' => $productionindex_total,
            'production_factor' => $production_factor,
            'metal' => $this->planet->metal()->get(),
            'metal_storage' => $this->planet->metalStorage()->get(),
            'metal_storage_formatted' => $this->planet->metalStorage()->getFormatted(),
            'crystal' => $this->planet->crystal()->get(),
            'crystal_storage' => $this->planet->crystalStorage()->get(),
            'crystal_storage_formatted' => $this->planet->crystalStorage()->getFormatted(),
            'deuterium' => $this->planet->deuterium()->get(),
            'deuterium_storage' => $this->planet->deuteriumStorage()->get(),
            'deuterium_storage_formatted' => $this->planet->deuteriumStorage()->getFormatted(),
            'plasma_technology_level' => $player->getResearchLevel('plasma_technology'),
            'crawler_count' => $crawler_count,
            'max_crawlers' => $max_crawlers,
            'crawler_percentage' => $crawler_percentage,
            'max_crawler_overload' => $max_crawler_overload,
            'officers' => [
                'commanding_staff' => $user->hasCommandStaff(),
                'engineer'  => $user->hasOfficer('engineer'),
                'geologist' => $user->hasOfficer('geologist'),
            ]
        ]);
    }

    /**
     * Resources settings page.
     *
     * @param Request $request
     * @param PlayerService $player
     *
     * @return RedirectResponse
     * @throws Exception
     */
    public function settingsUpdate(Request $request, PlayerService $player): RedirectResponse
    {
        $this->planet = $player->planets->current();

        $updated = false;
        foreach ($request->input() as $key => $value) {
            if (stristr($key, 'last')) {
                $object_id = (int)str_replace('last', '', $key);
                $this->planet->setBuildingPercent($object_id, (int)$value, false);
                $updated = true;
            }
        }

        if ($updated) {
            $this->planet->updateResourceProductionStats(true);
        }

        return redirect()->route('resources.settings', ['cp' => $this->planet->getPlanetId()]);
    }
}
