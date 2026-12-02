<?php

namespace OGame\Http\Controllers;

use Illuminate\View\View;
use OGame\Services\BuildingQueueService;
use OGame\Services\PlayerService;
use OGame\Services\ResearchQueueService;
use OGame\Services\UnitQueueService;

class ProductionQueueController extends OGameController
{
    /**
     * Shows the production queue index page.
     */
    public function index(
        PlayerService $player,
        BuildingQueueService $buildingQueue,
        ResearchQueueService $researchQueue,
        UnitQueueService $unitQueue
    ): View {
        $this->setBodyId("productionqueue");

        $currentPlanet = $player->planets->current();

        $planetsData = [];
        foreach ($player->planets->all() as $planet) {
            $bQueue = $buildingQueue->retrieveQueue($planet);
            $uQueue = $unitQueue->retrieveQueue($planet);

            $planetsData[] = [
                "planet" => $planet,
                "building_active" => $bQueue->getCurrentlyBuildingFromQueue(),
                "building_queued" => $bQueue->getQueuedFromQueue(),
                "shipyard_active" => $uQueue->getCurrentlyBuildingFromQueue(),
                "shipyard_queued" => $uQueue->getQueuedFromQueue(),
            ];
        }

        $rQueue = $researchQueue->retrieveQueue($currentPlanet);

        return view("ingame.productionqueue.index", [
            "planetsData" => $planetsData,
            "researchActive" => $rQueue->getCurrentlyBuildingFromQueue(),
            "researchQueued" => $rQueue->getQueuedFromQueue(),
            "currentPlanet" => $currentPlanet,
        ]);
    }
}
