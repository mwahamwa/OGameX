<?php

namespace OGame\Http\Controllers;

use Exception;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use OGame\Enums\AllianceClass;
use OGame\Factories\PlanetServiceFactory;
use OGame\GameConstants\UniverseConstants;
use OGame\Models\Enums\PlanetType;
use OGame\Models\Planet;
use OGame\Models\Planet\Coordinate;
use OGame\Models\Resources;
use OGame\Services\PhalanxService;
use OGame\Services\PlanetService;
use OGame\Services\PlayerService;
use OGame\Services\SettingsService;

class PhalanxController extends OGameController
{
    /**
     * Scan a planet using sensor phalanx.
     *
     * @param Request $request
     * @param PlayerService $player
     * @param PlanetServiceFactory $planetServiceFactory
     * @param PhalanxService $phalanxService
     * @param SettingsService $settingsService
     * @return JsonResponse
     * @throws Exception
     */
    public function scan(Request $request, PlayerService $player, PlanetServiceFactory $planetServiceFactory, PhalanxService $phalanxService, SettingsService $settingsService): JsonResponse
    {
        // Validate request
        $request->validate([
            'galaxy' => 'required|integer|min:1|max:' . $settingsService->numberOfGalaxies(),
            'system' => 'required|integer|min:1|max:' . $settingsService->numberOfSystems(),
            'position' => 'required|integer|min:1|max:' . UniverseConstants::MAX_PLANET_POSITION,
        ]);

        // Create default response structure
        $response = [
            'success' => true,
            'server_time' => time(),
            'target' => [
                'galaxy' => (int)$request->input('galaxy'),
                'system' => (int)$request->input('system'),
                'position' => (int)$request->input('position'),
                'planet_name' => '',
                'player_name' => '',
            ],
        ];

        $current_planet = $player->planets->current();

        // Create target coordinates
        $target_coordinate = new Coordinate(
            (int)$request->input('galaxy'),
            (int)$request->input('system'),
            (int)$request->input('position')
        );

        $validationError = $this->validatePhalanxOrigin($current_planet, $player, $target_coordinate, $phalanxService);
        if ($validationError !== null) {
            $response['is_error'] = true;
            $response['error_message'] = $validationError;
            return response()->json($response);
        }

        // Load target planet
        try {
            $target_planet = $planetServiceFactory->makePlanetForCoordinate($target_coordinate);
        } catch (Exception $e) {
            $response['is_error'] = true;
            $response['error_message'] = 'No planet found at these coordinates.';
            return response()->json($response);
        }

        if ($target_planet === null) {
            $response['is_error'] = true;
            $response['error_message'] = 'No planet found at these coordinates.';
            return response()->json($response);
        }

        $target_player = $target_planet->getPlayer();
        if ($target_player === null) {
            $response['is_error'] = true;
            $response['error_message'] = 'No planet found at these coordinates.';
            return response()->json($response);
        }

        // Cannot scan moons (OGame rule)
        if ($target_planet->isMoon()) {
            $response['target']['planet_name'] = $target_planet->getPlanetName();
            $response['target']['player_name'] = $target_player->getUsername();
            $response['is_error'] = true;
            $response['error_message'] = 'Moons cannot be scanned with Sensor Phalanx.';
            return response()->json($response);
        }

        // Cannot scan admin planets
        if ($target_player->isAdmin()) {
            $response['target']['planet_name'] = $target_planet->getPlanetName();
            $response['target']['player_name'] = $target_player->getUsername();
            $response['is_error'] = true;
            $response['error_message'] = 'Administrator planets cannot be scanned.';
            return response()->json($response);
        }

        // Cannot scan own planets
        if ($target_player->getId() === $player->getId()) {
            $response['target']['planet_name'] = $target_planet->getPlanetName();
            $response['target']['player_name'] = $target_player->getUsername();
            $response['is_error'] = true;
            $response['error_message'] = 'You cannot scan your own planets.';
            return response()->json($response);
        }

        // Perform scan
        $fleet_movements = $phalanxService->scanPlanetFleets($target_planet->getPlanetId(), $player->getId());

        // Deduct deuterium cost
        $scan_cost = new Resources(0, 0, $phalanxService->getScanCost(), 0);
        $current_planet->deductResources($scan_cost);

        $content_html = view('ingame.phalanx.content', [
            'fleet_movements' => $fleet_movements,
            'server_time' => time(),
            'scanner_player_id' => $player->getId(),
        ])->render();

        // Return scan results
        return response()->json([
            'success' => true,
            'server_time' => time(),
            'target' => [
                'galaxy' => $target_coordinate->galaxy,
                'system' => $target_coordinate->system,
                'position' => $target_coordinate->position,
                'planet_name' => $target_planet->getPlanetName(),
                'player_name' => $target_player->getUsername(),
            ],
            'scan_cost' => $phalanxService->getScanCost(),
            'fleet_count' => count($fleet_movements),
            'content_html' => $content_html,
        ]);
    }

    /**
     * Scan an entire solar system using the Researcher alliance system phalanx.
     *
     * @throws Exception
     */
    public function scanSystem(
        Request $request,
        PlayerService $player,
        PlanetServiceFactory $planetServiceFactory,
        PhalanxService $phalanxService,
        SettingsService $settingsService
    ): JsonResponse {
        $request->validate([
            'galaxy' => 'required|integer|min:1|max:' . $settingsService->numberOfGalaxies(),
            'system' => 'required|integer|min:1|max:' . $settingsService->numberOfSystems(),
        ]);

        $galaxy = (int) $request->input('galaxy');
        $system = (int) $request->input('system');

        $response = [
            'success' => true,
            'server_time' => time(),
            'target' => [
                'galaxy' => $galaxy,
                'system' => $system,
                'position' => 0,
                'planet_name' => __('t_ingame.galaxy.system_phalanx_summary_title', ['galaxy' => $galaxy, 'system' => $system]),
                'player_name' => '',
            ],
        ];

        if (!$player->hasAllianceClass(AllianceClass::RESEARCHER)) {
            $response['is_error'] = true;
            $response['error_message'] = __('t_ingame.galaxy.phalanx_restricted');
            return response()->json($response);
        }

        $currentPlanet = $player->planets->current();
        $targetCoordinate = new Coordinate($galaxy, $system, 1);
        $validationError = $this->validatePhalanxOrigin($currentPlanet, $player, $targetCoordinate, $phalanxService);
        if ($validationError !== null) {
            $response['is_error'] = true;
            $response['error_message'] = $validationError;
            return response()->json($response);
        }

        $planetsInSystem = Planet::where('galaxy', $galaxy)
            ->where('system', $system)
            ->where('planet_type', PlanetType::Planet->value)
            ->where('destroyed', 0)
            ->where('user_id', '!=', $player->getId())
            ->orderBy('planet')
            ->get();

        $fleetMovements = [];
        $seenMissionIds = [];
        $scannableTargets = 0;

        foreach ($planetsInSystem as $planetModel) {
            $targetPlanet = $planetServiceFactory->makeFromModel($planetModel);
            $targetPlayer = $targetPlanet->getPlayer();
            if ($targetPlayer === null || $targetPlayer->isAdmin()) {
                continue;
            }

            $scannableTargets++;
            foreach ($phalanxService->scanPlanetFleets($targetPlanet->getPlanetId(), $player->getId()) as $movement) {
                $missionId = $movement['mission_id'] ?? null;
                if ($missionId !== null && isset($seenMissionIds[$missionId])) {
                    continue;
                }
                if ($missionId !== null) {
                    $seenMissionIds[$missionId] = true;
                }
                $fleetMovements[] = $movement;
            }
        }

        if ($scannableTargets === 0) {
            $response['is_error'] = true;
            $response['error_message'] = __('t_ingame.galaxy.system_phalanx_no_targets');
            return response()->json($response);
        }

        usort($fleetMovements, fn (array $a, array $b): int => ($a['display_time'] ?? 0) <=> ($b['display_time'] ?? 0));

        $scanCost = new Resources(0, 0, $phalanxService->getScanCost(), 0);
        $currentPlanet->deductResources($scanCost);

        $contentHtml = view('ingame.phalanx.content', [
            'fleet_movements' => $fleetMovements,
            'server_time' => time(),
            'scanner_player_id' => $player->getId(),
        ])->render();

        return response()->json([
            'success' => true,
            'server_time' => time(),
            'target' => $response['target'],
            'scan_cost' => $phalanxService->getScanCost(),
            'fleet_count' => count($fleetMovements),
            'content_html' => $contentHtml,
        ]);
    }

    /**
     * Validate moon origin, phalanx level, range, and deuterium availability.
     */
    private function validatePhalanxOrigin(
        PlanetService $currentPlanet,
        PlayerService $player,
        Coordinate $targetCoordinate,
        PhalanxService $phalanxService
    ): string|null {
        if (!$currentPlanet->isMoon()) {
            return 'Sensor Phalanx can only be used from a moon.';
        }

        $phalanxLevel = $currentPlanet->getObjectLevel('sensor_phalanx');
        if ($phalanxLevel === 0) {
            return 'No Sensor Phalanx built on this moon.';
        }

        $moonCoordinates = $currentPlanet->getPlanetCoordinates();
        if (!$phalanxService->canScanTarget($moonCoordinates->galaxy, $moonCoordinates->system, $phalanxLevel, $targetCoordinate, $player->getId())) {
            $maxRange = $phalanxService->calculatePhalanxRange($phalanxLevel, $player->getId());
            return 'Target is out of range. Your sensor phalanx (Level ' . $phalanxLevel . ') can scan up to ' . $maxRange . ' systems away.';
        }

        if (!$phalanxService->hasEnoughDeuterium($currentPlanet->deuterium()->get())) {
            return 'Not enough Deuterium!';
        }

        return null;
    }
}
