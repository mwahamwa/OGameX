<?php

namespace OGame\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use OGame\Factories\PlanetServiceFactory;
use OGame\Models\Planet\Coordinate;
use OGame\Services\BuildingQueueService;
use OGame\Services\DarkMatterService;
use OGame\Services\FleetMissionService;
use OGame\Services\PlanetMoveService;
use OGame\Services\PlayerService;
use OGame\Services\ResearchQueueService;
use OGame\Services\SettingsService;
use OGame\Services\UnitQueueService;

class PlanetMoveController extends OGameController
{
    public function index(): RedirectResponse
    {
        return redirect()->route('galaxy.index');
    }

    /**
     * Schedule a planet relocation (24-hour countdown).
     */
    public function move(Request $request, PlayerService $player, PlanetServiceFactory $planetServiceFactory, DarkMatterService $darkMatterService, SettingsService $settingsService, BuildingQueueService $buildingQueueService, ResearchQueueService $researchQueueService, UnitQueueService $unitQueueService, FleetMissionService $fleetMissionService, PlanetMoveService $planetMoveService): JsonResponse
    {
        $galaxy = (int) $request->input('galaxy');
        $system = (int) $request->input('system');
        $position = (int) $request->input('position');

        $maxGalaxies = $settingsService->numberOfGalaxies();
        $maxSystems = $settingsService->numberOfSystems();
        if ($galaxy < 1 || $galaxy > $maxGalaxies || $system < 1 || $system > $maxSystems || $position < 1 || $position > 15) {
            return response()->json(['error' => __('t_ingame.planet_move.target_not_empty')], 422);
        }

        $targetCoordinate = new Coordinate($galaxy, $system, $position);

        $planet = $player->planets->current();
        if ($planet->isMoon()) {
            return response()->json(['error' => __('t_ingame.planet_move.target_not_empty')], 422);
        }
        if ($player->isInVacationMode()) {
            return response()->json(['error' => __('t_ingame.planet_move.cannot_relocate_fleets')], 422);
        }

        // Validate the target position is empty.
        $existingPlanet = $planetServiceFactory->makePlanetForCoordinate($targetCoordinate, false);
        if ($existingPlanet !== null) {
            return response()->json(['error' => __('t_ingame.planet_move.target_not_empty')]);
        }

        $user = $player->getUser();

        // Validate the player doesn't already have an active move for this planet.
        $activeMove = $planetMoveService->getActiveMoveForPlanet($planet);
        if ($activeMove !== null) {
            return response()->json(['error' => __('t_ingame.planet_move.relocation_in_progress')]);
        }

        // Validate the planet is not on cooldown from a recent relocation.
        if ($planetMoveService->getCooldownSecondsForPlanet($planet) > 0) {
            return response()->json(['error' => __('t_ingame.planet_move.relocation_cooldown')]);
        }

        // Validate the player can afford the relocation cost (check only, don't deduct yet).
        $cost = (int) $settingsService->get('planet_relocation_cost', 240000);
        if (!$darkMatterService->canAfford($user, $cost)) {
            return response()->json(['error' => __('t_ingame.planet_move.insufficient_dm', ['amount' => number_format($cost)])]);
        }

        // Validate no active building queue on the current planet.
        $buildingQueue = $buildingQueueService->retrieveQueueItems($planet);
        if ($buildingQueue->isNotEmpty()) {
            return response()->json(['error' => __('t_ingame.planet_move.cannot_relocate_building')]);
        }

        // Validate no active research queue on the current planet.
        $researchQueue = $researchQueueService->retrieveQueueForPlanet($planet);
        if (count($researchQueue->queue) > 0) {
            return response()->json(['error' => __('t_ingame.planet_move.cannot_relocate_research')]);
        }

        // Validate no active unit queue on the current planet.
        $unitQueue = $unitQueueService->retrieveQueue($planet);
        if (count($unitQueue->queue) > 0) {
            return response()->json(['error' => __('t_ingame.planet_move.cannot_relocate_units')]);
        }

        // Validate no active fleet missions from/to the current planet.
        $activeMissions = $fleetMissionService->getActiveMissionsByPlanetIds([$planet->getPlanetId()]);
        if ($activeMissions->isNotEmpty()) {
            return response()->json(['error' => __('t_ingame.planet_move.cannot_relocate_fleets')]);
        }

        // Schedule the move (DM will be deducted when the countdown expires).
        $planetMoveService->scheduleMoveForPlanet($planet, $targetCoordinate, $settingsService);

        return response()->json(['error' => '']);
    }

    /**
     * Cancel a pending planet relocation.
     */
    public function cancel(PlayerService $player, PlanetMoveService $planetMoveService): JsonResponse
    {
        $planet = $player->planets->current();
        $activeMove = $planetMoveService->getActiveMoveForPlanet($planet);

        if ($activeMove === null) {
            return response()->json(['error' => __('t_ingame.planet_move.no_active_relocation')]);
        }

        $planetMoveService->cancelMove($activeMove);

        return response()->json(['error' => '']);
    }
}
