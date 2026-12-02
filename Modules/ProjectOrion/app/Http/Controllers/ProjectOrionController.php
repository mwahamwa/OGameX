<?php

namespace Modules\ProjectOrion\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Modules\ProjectOrion\Models\OrionAnomaly;
use Modules\ProjectOrion\Services\ControlCenterService;
use Modules\ProjectOrion\Services\LithiumService;
use Modules\ProjectOrion\Services\OrionAnomalyService;
use Modules\ProjectOrion\Services\OrionGroupService;
use OGame\Facades\AppUtil;
use OGame\Http\Controllers\OGameController;
use OGame\Models\FleetMission;
use OGame\Services\ObjectService;
use OGame\Services\PlanetService;
use OGame\Services\PlayerService;
use RuntimeException;
use Throwable;

class ProjectOrionController extends OGameController
{
    public function __construct(
        private LithiumService $lithiumService,
        private ControlCenterService $controlCenterService,
        private OrionAnomalyService $anomalyService,
        private OrionGroupService $groupService
    ) {
        parent::__construct();
    }

    /**
     * Render the main Project Orion hub (#orion / #orioncomponent / #controlcenter / #orionActiveAnomalies).
     */
    public function index(Request $request, PlayerService $player): View
    {
        $this->setBodyId('orion');

        $currentPlanet = $player->planets->current();
        $rawTab = (string) $request->query('tab', 'missions');
        $tabMap = [
            'overview' => 'lithium',
            'anomalies' => 'missions',
            'missions' => 'missions',
            'scanner' => 'scanner',
            'lithium' => 'lithium',
            'controlcenter' => 'controlcenter',
        ];
        $tab = $tabMap[$rawTab] ?? 'missions';

        $userId = $player->getId();
        $hasUnlocked = $this->controlCenterService->hasUnlockedOrion($player);
        $maxIasLevel = $this->controlCenterService->getTotalIasLevel($player);
        $highestIasLevel = $this->controlCenterService->getHighestSinglePlanetIasLevel($player);
        $profile = $this->lithiumService->getProfile($userId);
        $conversionSummary = $this->lithiumService->getUserConversionSummary($player);
        $controlBuildings = $this->controlCenterService->getBuildingsViewData($player, $currentPlanet);
        $globalBonusesSummary = $this->controlCenterService->getGlobalBonusesSummary($userId);
        $maxScanResults = $this->controlCenterService->getMaxScanResults($userId);
        $discoveryLimit = $this->controlCenterService->getAnomalyDiscoveryLimit($userId);
        $iasObject = ObjectService::getObjectByMachineName('interstellar_anomaly_scanner');

        $playerAnomalies = $this->anomalyService->getPlayerAnomalies($userId);
        $candidateAnomalies = $playerAnomalies->where('status', OrionAnomaly::STATUS_DISCOVERED)->values();
        $activeMissions = $playerAnomalies->whereIn('status', [
            OrionAnomaly::STATUS_IN_PROGRESS,
            OrionAnomaly::STATUS_COMPLETED,
        ])->values();
        $inFlightMissions = FleetMission::where('user_id', $userId)
            ->where('mission_type', 19)
            ->where('processed', 0)
            ->get();

        $publicPvpAnomalies = $this->anomalyService->getPublicPvpAnomalies($userId);
        $orionGroup = $this->groupService->getGroupSummaryForUser($userId);
        $maxGroupMembers = $this->groupService->getMaxGroupMembersForPlanet($currentPlanet);
        $scanCost = $maxIasLevel >= 1 ? $this->anomalyService->getScanLithiumCost($userId, $maxIasLevel) : 0;

        $planetShips = [];
        foreach (ObjectService::getShipObjects() as $shipObj) {
            $qty = $currentPlanet->getObjectAmount($shipObj->machine_name);
            if ($qty > 0) {
                $planetShips[] = [
                    'machine_name' => $shipObj->machine_name,
                    'title' => $shipObj->title,
                    'amount' => $qty,
                ];
            }
        }

        return view('projectorion::index', [
            'tab' => $tab,
            'currentPlanet' => $currentPlanet,
            'hasUnlocked' => $hasUnlocked,
            'maxIasLevel' => $maxIasLevel,
            'highestIasLevel' => $highestIasLevel,
            'planetCount' => count($conversionSummary['planet_rates']),
            'profile' => $profile,
            'conversionSummary' => $conversionSummary,
            'supportedResources' => $this->lithiumService->getSupportedResources(),
            'controlBuildings' => $controlBuildings,
            'globalBonusesSummary' => $globalBonusesSummary,
            'maxScanResults' => $maxScanResults,
            'discoveryLimit' => $discoveryLimit,
            'scanRangeTiers' => (array) config('projectorion.anomalies.scan_range_tiers', [10, 50, 150]),
            'iasObject' => $iasObject,
            'playerAnomalies' => $playerAnomalies,
            'candidateAnomalies' => $candidateAnomalies,
            'activeMissions' => $activeMissions,
            'inFlightMissions' => $inFlightMissions,
            'publicPvpAnomalies' => $publicPvpAnomalies,
            'orionGroup' => $orionGroup,
            'maxGroupMembers' => $maxGroupMembers,
            'scanCost' => $scanCost,
            'planetShips' => $planetShips,
            'isVacationMode' => $player->isInVacationMode(),
        ]);
    }

    /**
     * Configure or pause Lithium resource conversion on a planet.
     */
    public function updateConverter(Request $request, PlayerService $player): JsonResponse|RedirectResponse
    {
        $validated = $request->validate([
            'planet_id' => 'nullable|integer',
            'conversion_resource' => 'nullable|string|in:none,metal,crystal,deuterium,food',
            'conversion_rate_percent' => 'nullable|integer|min:0|max:100',
        ]);

        try {
            $targetPlanet = $this->resolveOwnedPlanet($player, isset($validated['planet_id']) ? (int) $validated['planet_id'] : null);
            $resource = $validated['conversion_resource'] ?? null;
            $ratePercent = isset($validated['conversion_rate_percent']) ? (int) $validated['conversion_rate_percent'] : 100;

            $this->lithiumService->setPlanetConverter($targetPlanet, $resource, $ratePercent);
            $summary = $this->lithiumService->getUserConversionSummary($player);

            if ($request->expectsJson() || $request->ajax()) {
                return response()->json([
                    'status' => 'success',
                    'message' => __('projectorion::t_orion.messages.converter_updated'),
                    'lithium_balance' => (int) floor($summary['balance']),
                    'lithium_formatted' => AppUtil::formatNumberShort((int) floor($summary['balance'])),
                    'hourly_lithium' => $summary['hourly_lithium'],
                    'newAjaxToken' => csrf_token(),
                ]);
            }

            return redirect()
                ->route('projectorion.index', ['tab' => 'lithium'])
                ->with('success', __('projectorion::t_orion.messages.converter_updated'));
        } catch (Throwable $e) {
            return $this->errorResponse($request, $e->getMessage(), 'lithium');
        }
    }

    /**
     * Bulk configure or stop all SAI-equipped Lithium converters across colonies.
     */
    public function bulkUpdateConverter(Request $request, PlayerService $player): JsonResponse|RedirectResponse
    {
        $validated = $request->validate([
            'conversion_resource' => 'required|string|in:none,metal,crystal,deuterium,food',
            'conversion_rate_percent' => 'nullable|integer|min:0|max:100',
        ]);

        try {
            $resource = (string) $validated['conversion_resource'];
            $ratePercent = $resource === 'none' ? 0 : (int) ($validated['conversion_rate_percent'] ?? 100);
            $updated = $this->lithiumService->bulkUpdatePlanetConverter($player, $resource, $ratePercent);

            return $this->successResponse($request, __('projectorion::t_orion.messages.converter_updated'), 'lithium', [
                'updated_planets' => $updated,
            ]);
        } catch (Throwable $e) {
            return $this->errorResponse($request, $e->getMessage(), 'lithium');
        }
    }

    /**
     * Start upgrading one of the 9 Control Center sub-buildings.
     */
    public function upgradeControlBuilding(Request $request, PlayerService $player): JsonResponse|RedirectResponse
    {
        $validated = $request->validate([
            'building_key' => 'required|string|max:64',
        ]);

        try {
            $result = $this->controlCenterService->startUpgrade(
                $player,
                $player->planets->current(),
                (string) $validated['building_key']
            );

            return $this->successResponse($request, $result['message'], 'controlcenter', $result);
        } catch (Throwable $e) {
            return $this->errorResponse($request, $e->getMessage(), 'controlcenter');
        }
    }

    /**
     * Cancel an active Control Center sub-building upgrade and refund resources.
     */
    public function cancelControlBuilding(Request $request, PlayerService $player): JsonResponse|RedirectResponse
    {
        $validated = $request->validate([
            'building_key' => 'required|string|max:64',
        ]);

        try {
            $result = $this->controlCenterService->cancelUpgrade(
                $player,
                (string) $validated['building_key']
            );

            return $this->successResponse($request, $result['message'], 'controlcenter', $result);
        } catch (Throwable $e) {
            return $this->errorResponse($request, $e->getMessage(), 'controlcenter');
        }
    }

    /**
     * Scan deep space using Lithium to reveal a PvE, 2x PvP, or batch of candidate anomalies.
     */
    public function scanAnomaly(Request $request, PlayerService $player): JsonResponse|RedirectResponse
    {
        $validated = $request->validate([
            'mode' => 'nullable|string|in:pve,pvp,random',
            'level' => 'nullable|integer|min:1|max:5000',
            'range_systems' => 'nullable|integer|in:10,50,150',
            'mission_type' => 'nullable|string|in:combat,delivery,any',
            'batch' => 'nullable|boolean',
        ]);

        try {
            $mode = (string) ($validated['mode'] ?? 'pve');
            $level = isset($validated['level']) ? (int) $validated['level'] : null;
            $rangeSystems = isset($validated['range_systems']) ? (int) $validated['range_systems'] : 50;
            $missionType = isset($validated['mission_type']) ? (string) $validated['mission_type'] : 'combat';
            $isBatch = (bool) ($validated['batch'] ?? false);

            if ($isBatch) {
                $batch = $this->anomalyService->scanAnomalyBatch(
                    $player,
                    $player->planets->current(),
                    $mode,
                    $level,
                    $rangeSystems,
                    $missionType
                );
                $first = $batch->first();

                return $this->successResponse($request, __('projectorion::t_orion.messages.anomaly_scanned'), 'scanner', [
                    'anomaly_id' => $first?->id,
                    'count' => $batch->count(),
                    'anomaly_ids' => $batch->pluck('id')->all(),
                ]);
            }

            $anomaly = $this->anomalyService->scanAnomaly(
                $player,
                $player->planets->current(),
                $mode,
                $level,
                $rangeSystems,
                $missionType
            );

            return $this->successResponse($request, __('projectorion::t_orion.messages.anomaly_scanned'), 'scanner', [
                'anomaly_id' => $anomaly->id,
                'mode' => $anomaly->mode,
                'level' => $anomaly->level,
            ]);
        } catch (Throwable $e) {
            return $this->errorResponse($request, $e->getMessage(), 'scanner');
        }
    }

    /**
     * Activate ("Rechercher") a scanned candidate anomaly into active missions & Galaxy view.
     */
    public function researchAnomaly(Request $request, PlayerService $player): JsonResponse|RedirectResponse
    {
        $validated = $request->validate([
            'anomaly_id' => 'required|integer',
        ]);

        try {
            $anomaly = $this->anomalyService->activateAnomaly($player, (int) $validated['anomaly_id']);

            return $this->successResponse($request, __('projectorion::t_orion.messages.anomaly_researched'), 'missions', [
                'anomaly_id' => $anomaly->id,
                'anomaly_status' => $anomaly->status,
            ]);
        } catch (Throwable $e) {
            return $this->errorResponse($request, $e->getMessage(), 'scanner');
        }
    }

    /**
     * Abandon/remove an active anomaly mission from Aperçu des missions.
     */
    public function abandonAnomaly(Request $request, PlayerService $player): JsonResponse|RedirectResponse
    {
        $validated = $request->validate([
            'anomaly_id' => 'required|integer',
        ]);

        try {
            $this->anomalyService->abandonAnomaly($player, (int) $validated['anomaly_id']);

            return $this->successResponse($request, __('projectorion::t_orion.messages.anomaly_abandoned'), 'missions');
        } catch (Throwable $e) {
            return $this->errorResponse($request, $e->getMessage(), 'missions');
        }
    }

    /**
     * Espionage an Orion anomaly to reveal full wave compositions and NPC techs.
     */
    public function spyAnomaly(Request $request, PlayerService $player): JsonResponse|RedirectResponse
    {
        $validated = $request->validate([
            'anomaly_id' => 'required|integer',
        ]);

        try {
            $report = $this->anomalyService->spyAnomaly($player, (int) $validated['anomaly_id']);

            return $this->successResponse($request, __('projectorion::t_orion.anomalies.wave_details_title'), 'missions', [
                'report' => $report,
            ]);
        } catch (Throwable $e) {
            return $this->errorResponse($request, $e->getMessage(), 'missions');
        }
    }

    /**
     * Launch a fleet wave against an active Orion anomaly.
     */
    public function launchWave(Request $request, PlayerService $player): JsonResponse|RedirectResponse
    {
        $validated = $request->validate([
            'anomaly_id' => 'required|integer',
            'ships' => 'required|array',
            'use_group' => 'nullable|boolean',
        ]);

        try {
            /** @var array<string, mixed> $ships */
            $ships = $validated['ships'];
            $anomaly = $this->anomalyService->launchWave(
                $player,
                $player->planets->current(),
                (int) $validated['anomaly_id'],
                $ships,
                (bool) ($validated['use_group'] ?? false)
            );

            return $this->successResponse($request, __('projectorion::t_orion.messages.wave_launched'), 'anomalies', [
                'anomaly_id' => $anomaly->id,
                'current_wave' => $anomaly->current_wave,
                'wave_resolves_at' => $anomaly->wave_resolves_at?->timestamp,
            ]);
        } catch (Throwable $e) {
            return $this->errorResponse($request, $e->getMessage(), 'anomalies');
        }
    }

    /**
     * Intercept/contest a rival player's public PvP anomaly wave.
     */
    public function interceptPvp(Request $request, PlayerService $player): JsonResponse|RedirectResponse
    {
        $validated = $request->validate([
            'anomaly_id' => 'required|integer',
            'ships' => 'required|array',
        ]);

        try {
            /** @var array<string, mixed> $ships */
            $ships = $validated['ships'];
            $outcome = $this->anomalyService->interceptPvpAnomaly(
                $player,
                $player->planets->current(),
                (int) $validated['anomaly_id'],
                $ships
            );

            $msgKey = $outcome['winner'] === 'interceptor'
                ? 'projectorion::t_orion.messages.pvp_intercept_won'
                : 'projectorion::t_orion.messages.pvp_intercept_lost';

            return $this->successResponse($request, __($msgKey), 'anomalies', [
                'winner' => $outcome['winner'],
                'engine' => $outcome['engine'],
                'rounds' => $outcome['rounds'],
            ]);
        } catch (Throwable $e) {
            return $this->errorResponse($request, $e->getMessage(), 'anomalies');
        }
    }

    /**
     * Claim previewed rewards from a completed Orion anomaly (full, partial, or with DM top-up).
     */
    public function claimRewards(Request $request, PlayerService $player): JsonResponse|RedirectResponse
    {
        $validated = $request->validate([
            'anomaly_id' => 'required|integer',
            'use_dm_topup' => 'nullable|boolean',
            'partial_claim' => 'nullable|boolean',
        ]);

        try {
            $rewards = $this->anomalyService->claimRewards(
                $player,
                $player->planets->current(),
                (int) $validated['anomaly_id'],
                (bool) ($validated['use_dm_topup'] ?? false),
                (bool) ($validated['partial_claim'] ?? false)
            );

            return $this->successResponse($request, __('projectorion::t_orion.messages.rewards_claimed'), 'missions', [
                'rewards' => $rewards,
            ]);
        } catch (Throwable $e) {
            return $this->errorResponse($request, $e->getMessage(), 'missions');
        }
    }

    /**
     * Create an Orion Group at the current planet's Alliance Depot.
     */
    public function createGroup(Request $request, PlayerService $player): JsonResponse|RedirectResponse
    {
        $validated = $request->validate([
            'name' => 'required|string|max:64',
        ]);

        try {
            $group = $this->groupService->createGroup(
                $player,
                $player->planets->current(),
                (string) $validated['name']
            );

            return $this->successResponse($request, __('projectorion::t_orion.messages.group_created'), 'anomalies', [
                'group_id' => $group->id,
                'invite_code' => $group->invite_code,
            ]);
        } catch (Throwable $e) {
            return $this->errorResponse($request, $e->getMessage(), 'anomalies');
        }
    }

    /**
     * Join an Orion Group using an invite code.
     */
    public function joinGroup(Request $request, PlayerService $player): JsonResponse|RedirectResponse
    {
        $validated = $request->validate([
            'invite_code' => 'required|string|max:16',
        ]);

        try {
            $group = $this->groupService->joinGroup(
                $player,
                $player->planets->current(),
                (string) $validated['invite_code']
            );

            return $this->successResponse($request, __('projectorion::t_orion.messages.group_joined'), 'anomalies', [
                'group_id' => $group->id,
            ]);
        } catch (Throwable $e) {
            return $this->errorResponse($request, $e->getMessage(), 'anomalies');
        }
    }

    /**
     * Leave or disband the current Orion Group.
     */
    public function leaveGroup(Request $request, PlayerService $player): JsonResponse|RedirectResponse
    {
        try {
            $this->groupService->leaveOrDisbandGroup($player);

            return $this->successResponse($request, __('projectorion::t_orion.messages.group_left'), 'anomalies');
        } catch (Throwable $e) {
            return $this->errorResponse($request, $e->getMessage(), 'anomalies');
        }
    }

    /**
     * Commit ships from current planet to the active Orion Group staging pool.
     */
    public function commitGroupShips(Request $request, PlayerService $player): JsonResponse|RedirectResponse
    {
        $validated = $request->validate([
            'ships' => 'required|array',
        ]);

        try {
            /** @var array<string, int> $ships */
            $ships = $validated['ships'];
            $this->groupService->commitShips($player, $player->planets->current(), $ships);

            return $this->successResponse($request, __('projectorion::t_orion.messages.group_ships_committed'), 'anomalies');
        } catch (Throwable $e) {
            return $this->errorResponse($request, $e->getMessage(), 'anomalies');
        }
    }

    /**
     * Withdraw staged ships from the active Orion Group back to origin planet.
     */
    public function withdrawGroupShips(Request $request, PlayerService $player): JsonResponse|RedirectResponse
    {
        try {
            $this->groupService->withdrawCommittedShips($player);

            return $this->successResponse($request, __('projectorion::t_orion.messages.group_ships_withdrawn'), 'anomalies');
        } catch (Throwable $e) {
            return $this->errorResponse($request, $e->getMessage(), 'anomalies');
        }
    }

    /**
     * @param array<string, mixed> $extra
     */
    private function successResponse(
        Request $request,
        string $message,
        string $tab,
        array $extra = []
    ): JsonResponse|RedirectResponse {
        if ($request->expectsJson() || $request->ajax()) {
            return response()->json(array_merge($extra, [
                'status' => 'success',
                'message' => $message,
                'newAjaxToken' => csrf_token(),
            ]));
        }

        return redirect()
            ->route('projectorion.index', ['tab' => $tab])
            ->with('success', $message);
    }

    private function errorResponse(
        Request $request,
        string $message,
        string $tab
    ): JsonResponse|RedirectResponse {
        if ($request->expectsJson() || $request->ajax()) {
            return response()->json([
                'status' => 'error',
                'message' => $message,
                'newAjaxToken' => csrf_token(),
            ], 422);
        }

        return redirect()
            ->route('projectorion.index', ['tab' => $tab])
            ->with('error', $message);
    }

    /**
     * Resolve a planet owned by the player or default to the current planet.
     */
    private function resolveOwnedPlanet(PlayerService $player, int|null $planetId): PlanetService
    {
        if ($planetId === null) {
            return $player->planets->current();
        }

        foreach ($player->planets->allPlanets() as $planet) {
            if ($planet->getPlanetId() === $planetId) {
                return $planet;
            }
        }

        throw new RuntimeException(__('projectorion::t_orion.errors.planet_not_owned'));
    }
}
