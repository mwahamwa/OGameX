<?php

namespace Modules\ShipArchitect\Http\Controllers;

use Exception;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Modules\ShipArchitect\Models\CustomShipBlueprint;
use Modules\ShipArchitect\Services\CustomShipProductionService;
use Modules\ShipArchitect\Services\ShipArchitectService;
use OGame\Http\Controllers\OGameController;
use OGame\Services\PlayerService;

class ShipArchitectController extends OGameController
{
    public function __construct(
        private ShipArchitectService $architectService,
        private CustomShipProductionService $productionService
    ) {
        parent::__construct();
    }

    /**
     * Display the Ship Architect Overview.
     */
    public function index(PlayerService $player): View
    {
        $currentPlanet = $player->planets->current();
        $this->productionService->processPlanetQueue($currentPlanet);

        $blueprints = CustomShipBlueprint::where('user_id', $player->getId())->get();
        $architectLevel = $this->architectService->getPlayerArchitectLevel($player);
        $maxBlueprints = $this->architectService->getMaxBlueprintsAllowed($player);
        $budget = $this->architectService->getEngineeringBudget($player);
        $planetShips = $this->productionService->getPlanetCustomShips($currentPlanet);

        return view('shiparchitect::index', [
            'blueprints' => $blueprints,
            'architectLevel' => $architectLevel,
            'maxBlueprints' => $maxBlueprints,
            'budget' => $budget,
            'planetShips' => $planetShips,
            'currentPlanet' => $currentPlanet,
            'body_id' => 'ship_architect',
        ]);
    }

    /**
     * Show the Ship Designer Studio.
     */
    public function designer(Request $request, PlayerService $player): View
    {
        $blueprintId = $request->query('id') ? (int) $request->query('id') : null;
        $blueprint = null;
        if ($blueprintId !== null) {
            $blueprint = CustomShipBlueprint::where('user_id', $player->getId())->where('id', $blueprintId)->first();
        }

        $architectLevel = $this->architectService->getPlayerArchitectLevel($player);
        $budget = $this->architectService->getEngineeringBudget($player);

        return view('shiparchitect::designer', [
            'blueprint' => $blueprint,
            'architectLevel' => $architectLevel,
            'budget' => $budget,
            'chassisList' => config('shiparchitect.chassis', []),
            'modulesList' => config('shiparchitect.modules', []),
            'rfTargets' => config('shiparchitect.rapidfire_targets', []),
            'body_id' => 'ship_designer',
        ]);
    }

    /**
     * Calculate design stats via AJAX live preview.
     */
    public function calculateAjax(Request $request): JsonResponse
    {
        $data = $request->all();
        $calculated = $this->architectService->calculateDesignStats($data);

        return response()->json([
            'success' => true,
            'stats' => $calculated,
        ]);
    }

    /**
     * Save / Update a custom blueprint.
     */
    public function saveBlueprint(Request $request, PlayerService $player): RedirectResponse
    {
        try {
            $this->architectService->saveBlueprint($player->getUser(), $request->all());
            return redirect()->route('shiparchitect.index')->with('success', __('t_ship_architect.success_blueprint_saved'));
        } catch (Exception $e) {
            return redirect()->back()->withInput()->with('error', $e->getMessage());
        }
    }

    /**
     * Delete a blueprint.
     */
    public function deleteBlueprint(Request $request, PlayerService $player, int $id): RedirectResponse
    {
        $this->architectService->deleteBlueprint($player->getUser(), $id);

        return redirect()->route('shiparchitect.index')->with('success', __('t_ship_architect.success_blueprint_deleted'));
    }
}
