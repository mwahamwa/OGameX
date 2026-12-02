<?php

namespace Modules\ShipArchitect\Http\Controllers;

use Exception;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Modules\ShipArchitect\Models\CustomShipBlueprint;
use Modules\ShipArchitect\Models\CustomShipQueue;
use Modules\ShipArchitect\Services\CustomShipProductionService;
use OGame\Http\Controllers\OGameController;
use OGame\Services\PlayerService;

class ShipProductionController extends OGameController
{
    public function __construct(
        private CustomShipProductionService $productionService
    ) {
        parent::__construct();
    }

    /**
     * Show the naval production view.
     */
    public function index(PlayerService $player): View
    {
        $currentPlanet = $player->planets->current();
        $this->productionService->processPlanetQueue($currentPlanet);

        $blueprints = CustomShipBlueprint::where('user_id', $player->getId())->get();
        $activeQueues = CustomShipQueue::with('blueprint')
            ->where('planet_id', $currentPlanet->getPlanetId())
            ->where('processed', false)
            ->orderBy('time_start', 'asc')
            ->get();

        $planetShips = $this->productionService->getPlanetCustomShips($currentPlanet);

        // Precalculate unit times
        $blueprintBuildTimes = [];
        foreach ($blueprints as $bp) {
            $blueprintBuildTimes[$bp->id] = $this->productionService->calculateUnitBuildTime($bp, $currentPlanet);
        }

        return view('shiparchitect::production', [
            'blueprints' => $blueprints,
            'activeQueues' => $activeQueues,
            'planetShips' => $planetShips,
            'blueprintBuildTimes' => $blueprintBuildTimes,
            'currentPlanet' => $currentPlanet,
            'body_id' => 'ship_production',
        ]);
    }

    /**
     * Add a naval production order.
     */
    public function order(Request $request, PlayerService $player): RedirectResponse
    {
        $blueprintId = (int) $request->input('blueprint_id');
        $amount = (int) $request->input('amount', 1);

        try {
            $this->productionService->addProductionOrder($player->planets->current(), $blueprintId, $amount);
            return redirect()->route('shiparchitect.production')->with('success', __('t_ship_architect.success_order_placed'));
        } catch (Exception $e) {
            return redirect()->back()->with('error', $e->getMessage());
        }
    }
}
