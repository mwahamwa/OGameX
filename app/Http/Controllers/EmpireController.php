<?php

namespace OGame\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\View\View;
use OGame\Facades\AppUtil;
use OGame\Services\BuildingQueueService;
use OGame\Services\LifeformService;
use OGame\Services\ObjectService;
use OGame\Services\PlanetService;
use OGame\Services\PlayerService;
use OGame\Services\ResearchQueueService;
use OGame\Services\UnitQueueService;

class EmpireController extends OGameController
{
    /**
     * Shows the empire overview page.
     *
     * @param Request $request
     * @param PlayerService $player
     * @param BuildingQueueService $buildingQueue
     * @param ResearchQueueService $researchQueue
     * @param UnitQueueService $unitQueue
     * @return View
     */
    public function index(
        Request $request,
        PlayerService $player,
        BuildingQueueService $buildingQueue,
        ResearchQueueService $researchQueue,
        UnitQueueService $unitQueue
    ): View {
        $this->setBodyId('empire');

        $planetType = (int) $request->input('planetType', 0);
        if ($planetType !== 1) {
            $planetType = 0;
        }

        $isMoon = ($planetType === 1);
        $planets = $player->planets->allPlanets();
        $moons = $player->planets->allMoons();
        $colonies = $isMoon ? $moons : $planets;

        $colonyIds = array_map(static fn (PlanetService $colony): int => $colony->getPlanetId(), $colonies);
        if ($colonyIds !== []) {
            app(LifeformService::class)->preloadForPlanets($colonies);
            BuildingQueueService::preloadForPlanets($colonyIds);
            UnitQueueService::preloadForPlanets($colonyIds);
            PlanetService::preloadActiveItemsForPlanets($colonies);
        }

        // Update colonies to ensure up-to-date resources and queues
        foreach ($colonies as $colony) {
            $colony->update();
        }

        $groups = $this->getGroups($isMoon);
        $colonyData = [];
        $colonyStatuses = [];

        foreach ($colonies as $colony) {
            $colonyId = $colony->getPlanetId();
            $colonyData[$colonyId] = $this->extractColonyData($colony, $isMoon);
            $colonyStatuses[$colonyId] = $this->extractQueueStatuses($colony, $buildingQueue, $researchQueue, $unitQueue);
        }

        $summaryData = $this->calculateSummary($colonies, $colonyData, $groups, $player);

        return view('ingame.empire.index', [
            'planetType'     => $planetType,
            'isMoon'         => $isMoon,
            'planets'        => $planets,
            'moons'          => $moons,
            'colonies'       => $colonies,
            'groups'         => $groups,
            'colonyData'     => $colonyData,
            'colonyStatuses' => $colonyStatuses,
            'summaryData'    => $summaryData,
        ]);
    }

    /**
     * Returns the group definitions and their items for the empire overview.
     *
     * @param bool $isMoon
     * @return array<string, array{title: string, items: array<string, string>}>
     */
    private function getGroups(bool $isMoon): array
    {
        $groups = [
            'resources' => [
                'title' => __('t_ingame.layout.menu_resources'),
                'items' => [
                    'metal'     => __('Metal'),
                    'crystal'   => __('Crystal'),
                    'deuterium' => __('Deuterium'),
                    'energy'    => __('Energy'),
                ],
            ],
            'production' => [
                'title' => __('t_ingame.empire.production'),
                'items' => [
                    'metal_prod'     => __('t_ingame.empire.metal_prod'),
                    'crystal_prod'   => __('t_ingame.empire.crystal_prod'),
                    'deuterium_prod' => __('t_ingame.empire.deuterium_prod'),
                    'energy_balance' => __('t_ingame.empire.energy_balance'),
                ],
            ],
        ];

        // Supply (Buildings)
        $supplyKeys = $isMoon
            ? ['metal_store', 'crystal_store', 'deuterium_store', 'solar_satellite']
            : [
                'metal_mine', 'crystal_mine', 'deuterium_synthesizer', 'solar_plant',
                'fusion_plant', 'solar_satellite', 'crawler', 'metal_store',
                'crystal_store', 'deuterium_store',
            ];

        $groups['supply'] = [
            'title' => __('t_ingame.overview.buildings'),
            'items' => $this->buildItemLabels($supplyKeys),
        ];

        // Station (Facilities)
        $stationKeys = $isMoon
            ? ['robot_factory', 'shipyard', 'lunar_base', 'sensor_phalanx', 'jump_gate']
            : [
                'robot_factory', 'shipyard', 'research_lab', 'alliance_depot',
                'missile_silo', 'nano_factory', 'terraformer', 'space_dock',
            ];

        $groups['station'] = [
            'title' => __('t_ingame.layout.menu_facilities'),
            'items' => $this->buildItemLabels($stationKeys),
        ];

        // Research
        $researchKeys = [
            'energy_technology', 'laser_technology', 'ion_technology', 'hyperspace_technology',
            'plasma_technology', 'combustion_drive', 'impulse_drive', 'hyperspace_drive',
            'espionage_technology', 'computer_technology', 'astrophysics',
            'intergalactic_research_network', 'graviton_technology', 'weapon_technology',
            'shielding_technology', 'armor_technology',
        ];

        $groups['research'] = [
            'title' => __('t_ingame.layout.menu_research'),
            'items' => $this->buildItemLabels($researchKeys),
        ];

        // Fleet
        $fleetKeys = [
            'small_cargo', 'large_cargo', 'light_fighter', 'heavy_fighter', 'cruiser',
            'battle_ship', 'colony_ship', 'recycler', 'espionage_probe', 'bomber',
            'destroyer', 'deathstar', 'battlecruiser', 'reaper', 'pathfinder',
        ];

        $groups['fleet'] = [
            'title' => __('t_ingame.layout.menu_fleet'),
            'items' => $this->buildItemLabels($fleetKeys),
        ];

        // Defense
        $defenseKeys = [
            'rocket_launcher', 'light_laser', 'heavy_laser', 'gauss_cannon',
            'ion_cannon', 'plasma_turret', 'small_shield_dome', 'large_shield_dome',
            'anti_ballistic_missile', 'interplanetary_missile',
        ];

        $groups['defense'] = [
            'title' => __('t_ingame.layout.menu_defense'),
            'items' => $this->buildItemLabels($defenseKeys),
        ];

        return $groups;
    }

    /**
     * Map machine names to their localized object titles.
     *
     * @param array<string> $keys
     * @return array<string, string>
     */
    private function buildItemLabels(array $keys): array
    {
        $items = [];
        foreach ($keys as $key) {
            $object = ObjectService::getObjectByMachineName($key);
            $items[$key] = $object->title;
        }

        return $items;
    }

    /**
     * Extract raw values and formatted stats for a single colony.
     *
     * @param PlanetService $colony
     * @param bool $isMoon
     * @return array<string, mixed>
     */
    private function extractColonyData(PlanetService $colony, bool $isMoon): array
    {
        $name = $colony->getPlanetName();
        $shortName = mb_strlen($name) > 13 ? mb_substr($name, 0, 11) . '...' : $name;

        $image = $isMoon
            ? asset('img/moons/big/' . $colony->getPlanetImageType() . '.gif')
            : asset('img/planets/empire/' . $colony->getPlanetBiomeType() . '_' . $colony->getPlanetImageType() . '.jpg');

        $energyBalance = (int) ($colony->energyProduction()->get() - $colony->energyConsumption()->get());

        $values = [
            // Resources
            'metal'          => (int) $colony->metal()->get(),
            'crystal'        => (int) $colony->crystal()->get(),
            'deuterium'      => (int) $colony->deuterium()->get(),
            'energy'         => (int) $colony->energy()->get(),
            // Production
            'metal_prod'     => (int) $colony->getMetalProductionPerHour(),
            'crystal_prod'   => (int) $colony->getCrystalProductionPerHour(),
            'deuterium_prod' => (int) $colony->getDeuteriumProductionPerHour(),
            'energy_balance' => $energyBalance,
        ];

        // Buildings, Facilities, Ships, Defenses
        $objectTypes = [
            'metal_mine', 'crystal_mine', 'deuterium_synthesizer', 'solar_plant',
            'fusion_plant', 'solar_satellite', 'crawler', 'metal_store', 'crystal_store', 'deuterium_store',
            'robot_factory', 'shipyard', 'research_lab', 'alliance_depot', 'missile_silo',
            'nano_factory', 'terraformer', 'space_dock', 'lunar_base', 'sensor_phalanx', 'jump_gate',
            'small_cargo', 'large_cargo', 'light_fighter', 'heavy_fighter', 'cruiser',
            'battle_ship', 'colony_ship', 'recycler', 'espionage_probe', 'bomber',
            'destroyer', 'deathstar', 'battlecruiser', 'reaper', 'pathfinder',
            'rocket_launcher', 'light_laser', 'heavy_laser', 'gauss_cannon',
            'ion_cannon', 'plasma_turret', 'small_shield_dome', 'large_shield_dome',
            'anti_ballistic_missile', 'interplanetary_missile',
        ];

        foreach ($objectTypes as $key) {
            $values[$key] = $colony->getObjectLevel($key);
        }

        // Research levels (player global)
        $researchKeys = [
            'energy_technology', 'laser_technology', 'ion_technology', 'hyperspace_technology',
            'plasma_technology', 'combustion_drive', 'impulse_drive', 'hyperspace_drive',
            'espionage_technology', 'computer_technology', 'astrophysics',
            'intergalactic_research_network', 'graviton_technology', 'weapon_technology',
            'shielding_technology', 'armor_technology',
        ];

        foreach ($researchKeys as $key) {
            $values[$key] = $colony->getPlayer()?->getResearchLevel($key) ?? 0;
        }

        return [
            'id'               => $colony->getPlanetId(),
            'name'             => $name,
            'short_name'       => $shortName,
            'image'            => $image,
            'coordinates'      => $colony->getPlanetCoordinates()->asString(),
            'coordinates_link' => route('overview.index', ['cp' => $colony->getPlanetId()]),
            'field_used'       => $colony->getBuildingCount(),
            'field_max'        => $colony->getPlanetFieldMax(),
            'temperature'      => $colony->getPlanetTempMin() . '°C ' . __('t_ingame.overview.temp_to') . ' ' . $colony->getPlanetTempMax() . '°C',
            'diameter'         => $colony->getPlanetDiameter(),
            'energy'           => $colony->energy()->get(),
            'values'           => $values,
        ];
    }

    /**
     * Determine active and queued states for objects on a colony.
     *
     * @param PlanetService $colony
     * @param BuildingQueueService $buildingQueue
     * @param ResearchQueueService $researchQueue
     * @param UnitQueueService $unitQueue
     * @return array<string, string>
     */
    private function extractQueueStatuses(
        PlanetService $colony,
        BuildingQueueService $buildingQueue,
        ResearchQueueService $researchQueue,
        UnitQueueService $unitQueue
    ): array {
        $statuses = [];

        // Building queue
        $buildingItems = $buildingQueue->retrieveQueueItems($colony);
        foreach ($buildingItems as $item) {
            $obj = ObjectService::getObjectById($item->object_id);
            $status = ($item->building === 1) ? 'active' : 'loop';
            $statuses[$obj->machine_name] = $status;
        }

        // Research queue
        $researchList = $researchQueue->retrieveQueue($colony);
        $activeResearch = $researchList->getCurrentlyBuildingFromQueue();
        if ($activeResearch && !empty($activeResearch->object->machine_name)) {
            $statuses[$activeResearch->object->machine_name] = 'active';
        }
        foreach ($researchList->getQueuedFromQueue() as $queuedResearch) {
            if (!empty($queuedResearch->object->machine_name) && !isset($statuses[$queuedResearch->object->machine_name])) {
                $statuses[$queuedResearch->object->machine_name] = 'loop';
            }
        }

        // Unit queue
        $unitList = $unitQueue->retrieveQueue($colony);
        $activeUnit = $unitList->getCurrentlyBuildingFromQueue();
        if ($activeUnit && !empty($activeUnit->object->machine_name)) {
            $statuses[$activeUnit->object->machine_name] = 'active';
        }

        return $statuses;
    }

    /**
     * Compute empire summary column values.
     *
     * @param array<PlanetService> $colonies
     * @param array<int, array<string, mixed>> $colonyData
     * @param array<string, array{title: string, items: array<string, string>}> $groups
     * @param PlayerService $player
     * @return array<string, mixed>
     */
    private function calculateSummary(
        array $colonies,
        array $colonyData,
        array $groups,
        PlayerService $player
    ): array {
        $summary = [];
        $colonyCount = count($colonies);

        foreach ($groups as $groupKey => $group) {
            foreach ($group['items'] as $itemKey => $itemTitle) {
                if ($groupKey === 'research') {
                    $summary[$itemKey] = [
                        'value'       => $player->getResearchLevel($itemKey),
                        'display'     => (string) $player->getResearchLevel($itemKey),
                        'tooltip'     => null,
                    ];
                    continue;
                }

                $total = 0;
                foreach ($colonies as $colony) {
                    $colonyId = $colony->getPlanetId();
                    $total += $colonyData[$colonyId]['values'][$itemKey] ?? 0;
                }

                if ($groupKey === 'supply' || $groupKey === 'station') {
                    $avg = ($colonyCount > 0) ? round($total / $colonyCount, 1) : 0;
                    $summary[$itemKey] = [
                        'value'   => $avg,
                        'display' => '&#x00F8; ' . number_format($avg, 1, '.', ''),
                        'tooltip' => null,
                    ];
                } elseif ($groupKey === 'production' && in_array($itemKey, ['metal_prod', 'crystal_prod', 'deuterium_prod'], true)) {
                    $hourly = $total;
                    $daily = $hourly * 24;
                    $weekly = $hourly * 168;

                    $tooltip = '<table>' .
                        '<tr><td>' . __('t_ingame.empire.hourly') . ':</td><td style="text-align: right;">' . AppUtil::formatNumber($hourly) . '</td></tr>' .
                        '<tr><td>' . __('t_ingame.empire.daily') . ':</td><td style="text-align: right;">' . AppUtil::formatNumber($daily) . '</td></tr>' .
                        '<tr><td>' . __('t_ingame.empire.weekly') . ':</td><td style="text-align: right;">' . AppUtil::formatNumber($weekly) . '</td></tr>' .
                        '</table>';

                    $summary[$itemKey] = [
                        'value'   => $total,
                        'display' => AppUtil::formatNumber($total),
                        'tooltip' => $tooltip,
                    ];
                } else {
                    $summary[$itemKey] = [
                        'value'   => $total,
                        'display' => AppUtil::formatNumber($total),
                        'tooltip' => null,
                    ];
                }
            }
        }

        return $summary;
    }
}
