<?php

namespace OGame\Http\Controllers;

use Exception;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use OGame\Services\CombatSimulatorService;
use OGame\Services\PlayerService;

class CombatSimulatorController extends OGameController
{
    /**
     * Shows the combat simulator page.
     *
     * @param Request $request
     * @param PlayerService $player
     * @param CombatSimulatorService $simulatorService
     * @return View
     */
    public function index(Request $request, PlayerService $player, CombatSimulatorService $simulatorService): View
    {
        $this->setBodyId('combatSimulator');

        $reportId = $request->filled('report_id') ? (int)$request->input('report_id') : null;
        $initialData = $simulatorService->getInitialData($player, $reportId);

        return view('ingame.simulator.index', array_merge($initialData, [
            'reportId' => $reportId,
        ]));
    }

    /**
     * Run combat simulation.
     *
     * @param Request $request
     * @param PlayerService $player
     * @param CombatSimulatorService $simulatorService
     * @return JsonResponse
     */
    public function simulate(Request $request, PlayerService $player, CombatSimulatorService $simulatorService): JsonResponse
    {
        try {
            $params = $request->all();
            $iterations = (int)$request->input('iterations', 10);

            $result = $simulatorService->simulate($player, $params, $iterations);

            return response()->json([
                'success' => true,
                'data' => $result,
            ]);
        } catch (Exception $e) {
            return response()->json([
                'success' => false,
                'message' => $e->getMessage(),
            ], 400);
        }
    }
}
