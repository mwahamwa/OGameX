<?php

namespace OGame\Http\Controllers;

use Exception;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;
use Log;
use Modules\DailyTasks\Services\DailyTaskService;
use Modules\GalacticEvents\Services\GalaxyAnomalyService;
use Modules\ProjectOrion\Services\OrionAnomalyService;
use OGame\Enums\AllianceClass;
use OGame\Facades\AppUtil;
use OGame\Factories\PlanetServiceFactory;
use OGame\GameConstants\UniverseConstants;
use OGame\GameMissions\EspionageMission;
use OGame\GameObjects\Models\Units\UnitCollection;
use OGame\Jobs\ProcessFleetArrival;
use OGame\Models\Alliance;
use OGame\Models\DebrisField;
use OGame\Models\Enums\PlanetType;
use OGame\Models\FleetMission;
use OGame\Models\Highscore;
use OGame\Models\LifeformDiscoveryLog;
use OGame\Models\Planet;
use OGame\Models\Planet\Coordinate;
use OGame\Models\Resources;
use OGame\Services\BuddyService;
use OGame\Services\CharacterClassService;
use OGame\Services\DebrisFieldService;
use OGame\Services\ExpeditionDepletionService;
use OGame\Services\FleetMissionService;
use OGame\Services\LifeformService;
use OGame\Services\ObjectService;
use OGame\Services\PhalanxService;
use OGame\Services\PlanetMoveService;
use OGame\Services\PlanetService;
use OGame\Services\PlayerService;
use OGame\Services\SettingsService;
use Throwable;

class GalaxyController extends OGameController
{
    /**
     * @var PlayerService
     */
    private PlayerService $playerService;

    /**
     * @var PlanetServiceFactory
     */
    private PlanetServiceFactory $planetServiceFactory;

    /**
     * @var BuddyService
     */
    private BuddyService $buddyService;

    /**
     * Cache for alliances loaded during the galaxy request.
     *
     * @var array<int, Alliance|null>
     */
    private array $cachedAlliances = [];

    /**
     * Get alliance information with request-level memoization.
     */
    private function getAlliance(int $allianceId): Alliance|null
    {
        if (!array_key_exists($allianceId, $this->cachedAlliances)) {
            $this->cachedAlliances[$allianceId] = Alliance::with('highscore')->find($allianceId);
        }

        return $this->cachedAlliances[$allianceId];
    }

    /**
     * Shows the galaxy index page.
     *
     * @param Request $request
     * @param PlayerService $player
     * @param SettingsService $settingsService
     * @param PlanetServiceFactory $planetServiceFactory
     * @param LifeformService $lifeformService
     * @return View
     */
    public function index(Request $request, PlayerService $player, SettingsService $settingsService, PlanetServiceFactory $planetServiceFactory, LifeformService $lifeformService): View
    {
        $this->playerService = $player;
        $this->planetServiceFactory = $planetServiceFactory;

        // Get current galaxy and system from current planet.
        $planet = $player->planets->current();
        $coordinates = $planet->getPlanetCoordinates();
        $galaxy = $coordinates->galaxy;
        $system = $coordinates->system;

        // Get galaxy and system querystring params if set instead.
        $galaxy_qs = $request->input('galaxy', '0');
        $system_qs = $request->input('system', '0');
        if (!empty($galaxy_qs) && !empty($system_qs)) {
            $galaxy = (int)$galaxy_qs;
            $system = (int)$system_qs;
        }

        return view('ingame.galaxy.index')->with([
            'current_galaxy' => $galaxy,
            'current_system' => $system,
            'espionage_probe_count' => $planet->getObjectAmount('espionage_probe'),
            'recycler_count' => $planet->getObjectAmount('recycler'),
            'interplanetary_missiles_count' => $planet->getObjectAmount('interplanetary_missile'),
            'used_slots' => $player->getFleetSlotsInUse(),
            'max_slots' => $player->getFleetSlotsMax(),
            'max_galaxies' => $settingsService->numberOfGalaxies(),
            'is_in_vacation_mode' => $player->isInVacationMode(),
            'planet_relocation_cost' => (int)$settingsService->get('planet_relocation_cost', 240000),
            'discovery_count' => $lifeformService->getDiscoveryCountToday($player->getUser()),
            'has_ambassador_tech' => $lifeformService->hasAmbassadorTech($player->getUser()),
            'expedition_depletion' => app(ExpeditionDepletionService::class)->getDepletion($galaxy, $system),
        ]);
    }

    /**
     * Get galaxy table (used for both static and AJAX requests).
     *
     * @param int $galaxy
     * @param int $system
     * @param PlayerService $player
     * @param PlanetServiceFactory $planetServiceFactory
     * @param PhalanxService $phalanxService
     *
     * @return array<mixed>
     * @throws Exception
     */
    public function getGalaxyArray(int $galaxy, int $system, PlayerService $player, PlanetServiceFactory $planetServiceFactory, PhalanxService $phalanxService): array
    {
        $this->playerService = $player;
        $this->planetServiceFactory = $planetServiceFactory;

        // Retrieve all planets from this galaxy and system.
        $planet_list = Planet::where([
            'galaxy' => $galaxy,
            'system' => $system,
            'planet_type' => PlanetType::Planet->value
        ])->get();

        $planets = [];
        foreach ($planet_list as $planet) {
            $planetService = $planetServiceFactory->makeFromModel($planet);
            $planets[$planet->planet] = $planetService;
        }

        // Batch retrieve all moons in this galaxy and system in 1 query
        $moon_list = Planet::where([
            'galaxy' => $galaxy,
            'system' => $system,
            'planet_type' => PlanetType::Moon->value,
        ])->get()->keyBy('planet');

        // Batch retrieve all debris fields in this galaxy and system in 1 query
        $debris_fields = DebrisField::where('galaxy', $galaxy)
            ->where('system', $system)
            ->get()
            ->keyBy('planet');

        // Warm up buddy relationships for current player
        $this->buddyService = app(BuddyService::class);
        $this->buddyService->getBuddyUserIds($this->playerService->getId());

        // Batch retrieve active player missions heading to coordinates in this galaxy and system
        $activeFleetMap = $this->getActiveFleetMap($this->playerService->getId(), $galaxy, $system);

        // Render galaxy rows.
        $galaxy_rows = [];
        for ($i = 1; $i <= 15; $i++) {
            if (!empty($planets[$i])) {
                $debrisModel = $debris_fields->get($i);
                $moonModel = $moon_list->get($i);
                $galaxy_rows[] = $this->createPlanetRow(
                    $galaxy,
                    $system,
                    $i,
                    $planets[$i],
                    $phalanxService,
                    $debrisModel,
                    $moonModel !== null ? $planetServiceFactory->makeFromModel($moonModel) : null,
                    $activeFleetMap
                );
            } else {
                $galaxy_rows[] = $this->createEmptySpaceRow($galaxy, $system, $i);
            }
        }

        // Add position 16 (expedition position) with debris field if Discoverer class
        $characterClassService = app(CharacterClassService::class);
        if ($characterClassService->hasExpeditionDebrisFieldsVisible($player->getUser())) {
            $expeditionDebrisRow = $this->createExpeditionDebrisRow($galaxy, $system, 16, $activeFleetMap);
            // Only add the row if there's actually debris at position 16
            if ($expeditionDebrisRow['planets'] !== null) {
                $galaxy_rows[] = $expeditionDebrisRow;
            }
        }

        return $galaxy_rows;
    }

    /**
     * Creates a row for a planet in the galaxy view.
     *
     * @param int $galaxy
     * @param int $system
     * @param int $position
     * @param PlanetService $planet
     * @param PhalanxService $phalanxService
     * @param DebrisField|null $debrisFieldModel
     * @param PlanetService|null $moonService
     * @return array<string, mixed>
     */
    /**
     * Creates a row for a planet in the galaxy view.
     *
     * @param int $galaxy
     * @param int $system
     * @param int $position
     * @param PlanetService $planet
     * @param PhalanxService $phalanxService
     * @param DebrisField|null $debrisFieldModel
     * @param PlanetService|null $moonService
     * @param array<string, array<int, array{class: string, text: string}>> $activeFleetMap
     * @return array<string, mixed>
     */
    private function createPlanetRow(
        int $galaxy,
        int $system,
        int $position,
        PlanetService $planet,
        PhalanxService $phalanxService,
        DebrisField|null $debrisFieldModel = null,
        PlanetService|null $moonService = null,
        array $activeFleetMap = []
    ): array {
        $isDestroyed = $planet->isDestroyed();
        $availableMissions = $isDestroyed ? [] : $this->getAvailableMissions($galaxy, $system, $position, $planet);
        $planets_array = $this->createPlanetsArray($planet, $availableMissions, $debrisFieldModel, $moonService, $activeFleetMap);

        $planetPlayer = $planet->getPlayer();
        $rowAvailableMissions = [$this->getDiscoveryMission($galaxy, $system, $position)];

        return [
            'actions' => $isDestroyed ? [] : $this->getPlanetActions($planet, $galaxy, $system, $position, $phalanxService),
            'availableMissions' => $rowAvailableMissions,
            'galaxy' => $galaxy,
            'planets' => $planets_array,
            'player' => $isDestroyed
                ? ['playerId' => 99999, 'playerName' => 'Deep space']
                : ($planetPlayer !== null ? $this->getPlayerInfo($planetPlayer) : []),
            'position' => $position,
            'positionFilters' => '',
            'system' => $system,
            'playerId' => $isDestroyed ? 99999 : $planetPlayer?->getId(),
            'playerName' => $isDestroyed ? 'Deep space' : ($planetPlayer?->getUsername() ?? ''),
        ];
    }

    /**
     * Creates an array of planets for the galaxy view.
     *
     * @param PlanetService $planet
     * @param array<int, array<string, string>> $availableMissions
     * @param DebrisField|null $debrisFieldModel
     * @param PlanetService|null $moonService
     * @param array<string, array<int, array{class: string, text: string}>> $activeFleetMap
     * @return array<int, mixed>
     */
    private function createPlanetsArray(
        PlanetService $planet,
        array $availableMissions,
        DebrisField|null $debrisFieldModel = null,
        PlanetService|null $moonService = null,
        array $activeFleetMap = []
    ): array {
        $isDestroyed = $planet->isDestroyed();
        $position = $planet->getPlanetCoordinates()->position;

        $planets_array = [
            [
                'activity' => $isDestroyed ? null : $this->getPlanetActivityStatus($planet),
                'availableMissions' => $availableMissions,
                'fleet' => $activeFleetMap[$position . '_1'] ?? [],
                'imageInformation' => $planet->getPlanetBiomeType() . '_' . $planet->getPlanetImageType(),
                'isDestroyed' => $isDestroyed,
                'planetId' => $planet->getPlanetId(),
                'planetName' => $isDestroyed ? __('t_galaxy.planet.destroyed') : $planet->getPlanetName(),
                'playerId' => $isDestroyed ? 99999 : $planet->getPlayer()?->getId(),
                'planetType' => 1,
            ]
        ];

        if ($debrisFieldModel !== null) {
            $debrisField = app(DebrisFieldService::class);
            $debrisField->loadFromModel($debrisFieldModel);
            if ($debrisField->getResources()->any()) {
                $planets_array[] = $this->createDebrisFieldArray($debrisField, $activeFleetMap[$position . '_2'] ?? []);
            }
        }

        if ($moonService !== null) {
            $planets_array[] = $this->createMoonArray($moonService, $activeFleetMap[$position . '_3'] ?? []);
        }

        return $planets_array;
    }

    /**
     * Creates an array for a debris field in the galaxy view.
     *
     * @param DebrisFieldService $debrisField
     * @param array<int, array{class: string, text: string}> $fleet
     * @return array<string, mixed>
     */
    private function createDebrisFieldArray(DebrisFieldService $debrisField, array $fleet = []): array
    {
        $debrisResources = $debrisField->getResources();

        return [
            'planetId' => 0,
            'planetName' => 'debris_field',
            'imageInformation' => 'debris_1',
            'availableMissions' => [
                [
                    'missionType' => 8,
                    'name' => __('t_ingame.galaxy.mission_harvest'),
                ],
            ],
            'fleet' => $fleet,
            'requiredShips' => $debrisField->calculateRequiredRecyclers(),
            'planetType' => 2,
            'resources' => [
                'metal' => [
                    'name' => 'Metal',
                    'amount' => $debrisResources->metal->get(),
                ],
                'crystal' => [
                    'name' => 'Crystal',
                    'amount' => $debrisResources->crystal->get(),
                ],
                'deuterium' => [
                    'name' => 'Deuterium',
                    'amount' => $debrisResources->deuterium->get(),
                ],
            ],
            'recyclePossible' => true,
        ];
    }

    /**
     * Creates an array for a moon in the galaxy view.
     *
     * @param PlanetService $moon
     * @param array<int, array{class: string, text: string}> $fleet
     * @return array<string, mixed>
     */
    private function createMoonArray(PlanetService $moon, array $fleet = []): array
    {
        $isDestroyed = $moon->isDestroyed();
        $availableMissions = $isDestroyed ? [] : $this->getAvailableMissions(
            $moon->getPlanetCoordinates()->galaxy,
            $moon->getPlanetCoordinates()->system,
            $moon->getPlanetCoordinates()->position,
            $moon
        );

        return [
            'activity' => $isDestroyed ? null : $this->getPlanetActivityStatus($moon),
            'availableMissions' => $availableMissions,
            'fleet' => $fleet,
            // Destroyed moons use the red-border moon_c sprite.
            'imageInformation' => $isDestroyed ? 'moon_c' : 'moon_a',
            'isDestroyed' => $isDestroyed,
            'planetId' => $moon->getPlanetId(),
            'planetName' => $moon->getPlanetName(),
            'playerId' => $isDestroyed ? 99999 : $moon->getPlayer()?->getId(),
            'planetType' => 3,
            'size' => $moon->getPlanetDiameter(),
            'tooltipInfo' => [
                'diameter' => $moon->getPlanetDiameter(),
                'name' => $moon->getPlanetName(),
            ],
        ];
    }

    /**
     * Gets available missions for a planet
     *
     * @param int $galaxy
     * @param int $system
     * @param int $position
     * @param PlanetService $planet
     * @return array<int, mixed>
     */
    private function getAvailableMissions(int $galaxy, int $system, int $position, PlanetService $planet): array
    {
        $this->buddyService = app(BuddyService::class);
        $availableMissions = [];

        // Transport.
        $availableMissions[] = [
            'missionType' => 3,
            'link' => route('fleet.index', ['galaxy' => $galaxy, 'system' => $system, 'position' => $position, 'type' => $planet->getPlanetType()->value, 'mission' => 3]),
            'name' => __('t_ingame.fleet.mission_transport'),
        ];

        $targetPlayer = $planet->getPlayer();
        if ($targetPlayer === null) {
            return $availableMissions;
        }

        if ($targetPlayer->getId() !== $this->playerService->getId()) {
            // Skip aggressive missions (Espionage, Attack) against Legor
            $isLegor = $targetPlayer->getUsername(false) === 'Legor';

            if (!$isLegor) {
                // Espionage (only if foreign planet and not Legor).
                $availableMissions[] = [
                    'missionType' => 6,
                    'canSpy' => true,
                    'reportId' => '',
                    'reportLink' => '',
                    'link' => route('fleet.dispatch.sendfleet', ['galaxy' => $galaxy, 'system' => $system, 'position' => $position, 'type' => $planet->getPlanetType()->value, 'mission' => 6, 'am210' => 1]),
                    'name' => __('t_ingame.fleet.mission_espionage'),
                ];

                // Attack (only if foreign planet and not Legor).
                $availableMissions[] = [
                    'missionType' => 1,
                    'link' => route('fleet.index', ['galaxy' => $galaxy, 'system' => $system, 'position' => $position, 'type' => $planet->getPlanetType()->value, 'mission' => 1]),
                    'name' => __('t_ingame.fleet.mission_attack'),
                ];
            }

            // Check if target player is a buddy or ally member
            $currentUserId = $this->playerService->getUser()->id;
            $targetUserId = $targetPlayer->getUser()->id;

            $isBuddy = $this->buddyService->areBuddies($currentUserId, $targetUserId);

            // ACS Defend (only if target is buddy or ally member).
            if ($isBuddy) {
                $availableMissions[] = [
                    'missionType' => 5,
                    'link' => route('fleet.index', ['galaxy' => $galaxy, 'system' => $system, 'position' => $position, 'type' => $planet->getPlanetType()->value, 'mission' => 5]),
                    'name' => __('t_ingame.fleet.mission_acs_defend'),
                ];
            }

            // Moon destruction (only if planet is a moon).
            if ($planet->isMoon()) {
                $availableMissions[] = [
                    'missionType' => 9,
                    'link' => route('fleet.index', ['galaxy' => $galaxy, 'system' => $system, 'position' => $position, 'type' => $planet->getPlanetType()->value, 'mission' => 9]),
                    'name' => __('t_ingame.fleet.mission_destroy_moon'),
                ];
            }
        } else {
            // Deployment (only if own planet).
            $availableMissions[] = [
                'missionType' => 4,
                'link' => route('fleet.index', ['galaxy' => $galaxy, 'system' => $system, 'position' => $position, 'type' => $planet->getPlanetType()->value, 'mission' => 4]),
                'name' => __('t_ingame.fleet.mission_deploy'),
            ];
        }

        return $availableMissions;
    }

    /**
     * Gets available actions for a planet.
     *
     * @param PlanetService $planet
     * @param int $galaxy
     * @param int $system
     * @param int $position
     * @param PhalanxService $phalanxService
     * @return array<string, bool|string>
     */
    private function getPlanetActions(PlanetService $planet, int $galaxy, int $system, int $position, PhalanxService $phalanxService): array
    {
        // Check if the current planet of the player has enough espionage probes and research level
        // to be able to spy on the target planet.
        $canEspionage = $this->playerService->planets->current()->getObjectAmount('espionage_probe') > 0 && $this->playerService->getResearchLevel('espionage_technology') > 0;

        // Check if current planet is a moon with sensor phalanx and target is in range
        // Note: Moons cannot be scanned (OGame rule)
        // Note: Cannot scan own planets
        // Note: Admin planets cannot be scanned
        $can_phalanx = false;
        $phalanx_inactive_reason = '';
        $current_planet = $this->playerService->planets->current();

        // Check if phalanx can be used: must be on moon, target must be planet, not own planet, not admin
        if ($current_planet->isMoon()
            && !$planet->isMoon()
            && $planet->getPlayer()?->getId() !== $this->playerService->getId()
            && !$planet->getPlayer()?->isAdmin()) {
            // All basic checks passed, now check phalanx level and range
            $phalanx_level = $current_planet->getObjectLevel('sensor_phalanx');
            if ($phalanx_level > 0) {
                $target_coordinate = new Coordinate($galaxy, $system, $position);
                $moon_coordinates = $current_planet->getPlanetCoordinates();
                $in_range = $phalanxService->canScanTarget(
                    $moon_coordinates->galaxy,
                    $moon_coordinates->system,
                    $phalanx_level,
                    $target_coordinate
                );

                if ($in_range) {
                    // Check deuterium
                    $has_deuterium = $phalanxService->hasEnoughDeuterium($current_planet->deuterium()->get());
                    if ($has_deuterium) {
                        $can_phalanx = true;
                    } else {
                        $phalanx_inactive_reason = __('t_ingame.galaxy.phalanx_no_deut');
                    }
                }
            }
        }

        // Check if buddy request can be sent:
        // - Must be foreign planet (not own)
        // - Target player must not be admin (can't send requests to admins)
        $canBuddyRequest = $planet->getPlayer()?->getId() !== $this->playerService->getId()
            && !$planet->getPlayer()?->isAdmin();

        // Check if missile attack is possible:
        // - Must be foreign planet (not own)
        // - Target must be within range (missiles = 0 is allowed: overlay shows disabled button)
        $canMissileAttack = false;
        $missileAttackLink = route('galaxy.index');

        if ($planet->getPlayer()?->getId() !== $this->playerService->getId()) {
            $currentPlanet = $this->playerService->planets->current();
            $missileRange = $this->playerService->getMissileRange();
            $targetCoordinate = new Coordinate($galaxy, $system, $position);
            $distance = $this->calculateSystemDistance($currentPlanet->getPlanetCoordinates(), $targetCoordinate);

            if ($distance <= $missileRange) {
                $canMissileAttack = true;
                $missileAttackLink = route('galaxy.missile-attack.overlay', [
                    'galaxy' => $galaxy,
                    'system' => $system,
                    'position' => $position,
                    'type' => $planet->getPlanetType()->value,
                ]);
            }
        }

        $lifeformService = resolve(LifeformService::class);
        $hasAmbassador = $lifeformService->hasAmbassadorTech($this->playerService->getUser());
        $canDiscover = false;
        $discoverReason = '';

        if ($hasAmbassador) {
            $check = $lifeformService->canDiscover($this->playerService->getUser(), new Coordinate($galaxy, $system, $position));
            $canDiscover = $check['can'];
            $discoverReason = $check['reason'];
        } else {
            $discoverReason = __('t_lifeforms.discovery_locked');
        }

        return [
            'canBeIgnored' => false,
            'canBuddyRequests' => $canBuddyRequest,
            'canEspionage' => $canEspionage,
            'canMissileAttack' => $canMissileAttack,
            'canPhalanx' => $can_phalanx || !empty($phalanx_inactive_reason),
            'phalanxActive' => $can_phalanx,
            'phalanxInactive' => !empty($phalanx_inactive_reason),
            'phalanxInactiveReason' => $phalanx_inactive_reason,
            'canSendProbes' => $canEspionage,
            'canWrite' => false,
            'canDiscover' => $canDiscover,
            'discoverReason' => $discoverReason,
            'hasAmbassadorTech' => $hasAmbassador,
            'discoveryUnlocked' => $hasAmbassador ? '' : __('t_lifeforms.discovery_locked'),
            'missileAttackLink' => $missileAttackLink,
        ];
    }

    /**
     * Gets player information for the galaxy view.
     *
     * @param PlayerService $player
     * @return array<string, mixed>
     */
    private function getPlayerInfo(PlayerService $player): array
    {
        // Check if this is a foreign player (not self)
        $isForeignPlayer = $player->getId() !== $this->playerService->getId();

        // Check if target player is admin (cannot send buddy requests or ignore admins)
        $isTargetAdmin = $player->isAdmin();

        // Get player's highscore rank
        /** @var Highscore|null $highscore */
        $highscore = $player->getUser()->highscore;
        $playerRank = $highscore?->general_rank;

        // Calculate which page this player is on in the highscore (100 players per page)
        $highscorePage = $playerRank !== null ? (int)ceil($playerRank / 100) : 1;

        // Get player's alliance information
        $alliance = null;
        $allianceTag = null;
        $allianceName = null;
        $allianceData = null;

        if ($player->getUser()->alliance_id) {
            $alliance = $this->getAlliance($player->getUser()->alliance_id);
            if ($alliance) {
                $allianceTag = $alliance->alliance_tag;
                $allianceName = $alliance->alliance_name;

                // Get member count
                $memberCount = $alliance->member_count;

                // Get highscore rank (default to general rank)
                $highscoreRank = $alliance->highscore->general_rank ?? '?';

                // Calculate which page this alliance is on in the highscore
                $highscorePage = $highscoreRank !== '?' ? (int)ceil($highscoreRank / 100) : 1;

                // Check if current player is in same alliance
                $isAllianceMember = $player->getUser()->alliance_id === $this->playerService->getUser()->alliance_id;
                $allianceClass = $alliance->alliance_class instanceof AllianceClass
                    ? $alliance->alliance_class
                    : (AllianceClass::tryFrom((int) $alliance->alliance_class) ?? AllianceClass::NONE);

                $allianceData = [
                    'available' => true,
                    'allianceId' => $alliance->id,
                    'allianceTag' => $allianceTag,
                    'allianceName' => $allianceName,
                    'memberCount' => $memberCount,
                    'highscoreLink' => route('highscore.index', ['category' => 2, 'page' => $highscorePage]),
                    'highscoreTitle' => (string)$highscoreRank,
                    'infoPageLink' => route('alliance.index'),
                    'infoPageTitle' => __('t_ingame.galaxy.alliance_page'),
                    'allianceClassName' => $allianceClass !== AllianceClass::NONE
                        ? $allianceClass->getName()
                        : null,
                    'allianceClassCss' => $allianceClass !== AllianceClass::NONE
                        ? $allianceClass->getCssClass()
                        : null,
                    // Application link - show if alliance is open and player is not in an alliance
                    'applicationLink' => (!$this->playerService->getUser()->alliance_id && $alliance->is_open)
                        ? route('alliance.index', ['alliance_id' => $alliance->id])
                        : null,
                    'applicationTitle' => (!$this->playerService->getUser()->alliance_id && $alliance->is_open)
                        ? __('t_ingame.galaxy.apply')
                        : null,
                ];
            }
        }

        return [
            'actions' => [
                'alliance' => $allianceData ?? [
                    'available' => false,
                ],
                'buddies' => [
                    'available' => $isForeignPlayer && !$isTargetAdmin,
                    'playerId' => $player->getId(),
                    'link' => 'javascript:void(0);',
                    'title' => __('t_buddies.ui.buddy_request_to_player'),
                    'playerName' => $player->getUsername(),
                ],
                'ignore' => [
                    'available' => $isForeignPlayer && !$isTargetAdmin,
                    'playerId' => $player->getId(),
                    'link' => 'javascript:void(0);',
                    'title' => __('t_buddies.ui.ignore_player_title'),
                    'playerName' => $player->getUsername(),
                ],
                'support' => [
                    'available' => $isTargetAdmin,
                    'playerId' => $player->getId(),
                    'link' => route('contact.ajax'),
                    'title' => __('t_ingame.galaxy.contact_support'),
                    'playerName' => $player->getUsername(),
                ],
                'highscore' => [
                    'available' => $playerRank !== null,
                    'rank' => $playerRank,
                    'title' => __('t_ingame.galaxy.ranking'),
                    'link' => route('highscore.index', ['category' => 1, 'page' => $highscorePage]),
                ],
                'message' => [
                    'available' => $isForeignPlayer && !$isTargetAdmin,
                    'disabledChatBar' => false,
                    'title' => __('t_ingame.highscore.write_message'),
                    'link' => 'javascript:void(0);',
                    'playerId' => $player->getId(),
                ],
            ],
            'playerId' => $player->getId(),
            'playerName' => $player->getUsername(),
            'isAdmin' => $player->isAdmin(),
            'isInactive' => $player->isInactive(),
            'isLongInactive' => $player->isLongInactive(),
            'isNewbie' => $player->isNewbie($this->playerService),
            'isStrong' => $player->isStrong($this->playerService),
            'isOnVacation' => $player->isInVacationMode(),
            'allianceId' => $alliance?->id,
            'allianceTag' => $allianceTag,
            'allianceName' => $allianceName,
            'isAllianceMember' => $alliance !== null && $player->getUser()->alliance_id === $this->playerService->getUser()->alliance_id,

            'isBanned' => $player->isBanned(),
            'isHonorableTarget' => $isForeignPlayer && $player->isHonorableTarget($this->playerService),
            'isOutlaw' => $player->isOutlaw(),
            'rank' => [
                'hasRank' => $player->getHonorRankCssClass() !== null,
                'rankClass' => $player->getHonorRankCssClass() ?? '',
                'rankTitle' => $player->getHonorRankTitle() ?? '',
            ],
        ];
    }

    /**
     * Creates a row for an empty space in the galaxy view.
     *
     * @param int $galaxy
     * @param int $system
     * @param int $position
     * @return array<string, mixed>
     */
    private function createEmptySpaceRow(int $galaxy, int $system, int $position): array
    {
        $planet_description = $this->planetServiceFactory->getPlanetDescription(new Coordinate($galaxy, $system, $position));
        $has_colonize_ship = $this->playerService->planets->current()->getObjectAmount('colony_ship') > 0;
        $colonize_ship_message = "<br><div><img src='/img/galaxy/activity.gif' />" . __('t_galaxy.mission.colonize.no_ship') . "</div>";

        $astrophysicsLevel = $this->playerService->getResearchLevel('astrophysics');
        $canColonizePosition = $this->playerService->canColonizePosition($position);
        $hasFreePlanetSlots = $this->playerService->planets->planetCount() < $this->playerService->getMaxPlanetAmount();
        $usedFleetSlots = $this->playerService->getFleetSlotsInUse();
        $maximumFleetSlots = $this->playerService->getFleetSlotsMax();
        $canFly = $usedFleetSlots < $maximumFleetSlots;
        $hasAdmiral = $this->playerService->hasAdmiral();

        $description = __('t_galaxy.mission.colonize.name') . "<br>{$planet_description}";
        if (!$has_colonize_ship) {
            $description .= $colonize_ship_message;
        }
        if ($astrophysicsLevel === 0 || !$canColonizePosition || !$hasFreePlanetSlots) {
            $description .= '<br>' . __('t_ingame.galaxy.astro_required');
        }
        if (!$canFly) {
            $description .= '<br>' . __('t_ingame.fleet.no_free_slots');
            if (!$hasAdmiral) {
                $description .= '<br>' . __('t_ingame.galaxy.hire_admiral');
            }
        }

        $canColonize = $has_colonize_ship
            && $astrophysicsLevel > 0
            && $canColonizePosition
            && $hasFreePlanetSlots
            && $canFly;

        // Check if the current planet already has a pending move.
        $planetMoveService = app(PlanetMoveService::class);
        $activeMove = $planetMoveService->getActiveMoveForPlanet($this->playerService->planets->current());
        $planetMovePossible = $activeMove === null;

        $missions_available = [
            [
                'missionType' => 0,
                'planetMovePossible' => $planetMovePossible,
                'moveAction' => 'prepareMove',
                'moveLink' => route('planetMove.move'),
                'galaxyLink' => route('galaxy.index', ['galaxy' => $galaxy, 'system' => $system]),
                'title' => __('t_ingame.galaxy.relocate_action')
            ],
            [
                'missionType' => 7,
                'link' => $canColonize ? "/fleet?galaxy={$galaxy}&system={$system}&position={$position}&type=1&mission=7" : '#',
                'description' => $description,
            ],
            $this->getDiscoveryMission($galaxy, $system, $position),
        ];

        return [
            'actions' => [],
            'availableMissions' => $missions_available,
            'galaxy' => $galaxy,
            'planets' => [],
            'player' => [
                'playerId' => 99999,
                'playerName' => __('t_ingame.fleet.deep_space')
            ],
            'playerId' => 99999,
            'playerName' => __('t_ingame.fleet.deep_space'),
            'position' => $position,
            'positionFilters' => 'empty_filter',
            'system' => $system
        ];
    }

    /**
     * Creates a row for the expedition position (16) with debris field if it exists.
     * Only visible to Discoverer class.
     *
     * @param int $galaxy
     * @param int $system
     * @param int $position
     * @param array<string, array<int, array{class: string, text: string}>> $activeFleetMap
     * @return array<string, mixed>
     */
    private function createExpeditionDebrisRow(int $galaxy, int $system, int $position, array $activeFleetMap = []): array
    {
        // Check if there's a debris field at position 16
        $debrisField = app(DebrisFieldService::class);
        $debrisFieldExists = $debrisField->loadForCoordinates(new Coordinate($galaxy, $system, $position));

        // For expedition debris (position 16), the JavaScript expects 'planets' to be a single debris field object,
        // not an array. This is different from normal positions where 'planets' is an array.
        $debrisFieldObject = null;
        if ($debrisFieldExists && $debrisField->getResources()->any()) {
            $debrisFieldObject = $this->createDebrisFieldArray($debrisField, $activeFleetMap[$position . '_2'] ?? []);
        }

        return [
            'actions' => [],
            'availableMissions' => [],
            'galaxy' => $galaxy,
            'planets' => $debrisFieldObject,
            'player' => [
                'playerId' => 99999,
                'playerName' => __('t_ingame.fleet.deep_space')
            ],
            'playerId' => 99999,
            'playerName' => __('t_ingame.fleet.deep_space'),
            'position' => $position,
            'positionFilters' => 'expedition_debris',
            'system' => $system
        ];
    }

    /**
     * Get active outbound missions mapped by coordinate position and planet type.
     * Key format: "{position}_{planetType}" (e.g., "3_1" for planet 3, "3_2" for debris 3, "3_3" for moon 3)
     *
     * @param int $userId
     * @param int $galaxy
     * @param int $system
     * @return array<string, array<int, array{class: string, text: string}>>
     */
    private function getActiveFleetMap(int $userId, int $galaxy, int $system): array
    {
        $missions = FleetMission::query()
            ->where('user_id', $userId)
            ->where('processed', 0)
            ->whereNull('parent_id')
            ->where('galaxy_to', $galaxy)
            ->where('system_to', $system)
            ->get();

        $grouped = [];
        foreach ($missions as $mission) {
            $key = $mission->position_to . '_' . $mission->type_to;
            $grouped[$key][] = $mission;
        }

        $result = [];
        foreach ($grouped as $key => $missionList) {
            $fleetEntries = [];
            foreach ($missionList as $m) {
                if (in_array($m->mission_type, [1, 2, 9, 10], true)) {
                    $fleetEntries[] = [
                        'class' => 'fleetHostile',
                        'text' => __('t_ingame.galaxy.fleet_attacking'),
                        'priority' => 1,
                    ];
                } elseif ($m->mission_type === 6) {
                    $fleetEntries[] = [
                        'class' => 'fleetNeutral',
                        'text' => __('t_ingame.galaxy.fleet_spying'),
                        'priority' => 2,
                    ];
                } else {
                    $fleetEntries[] = [
                        'class' => 'fleetNormal',
                        'text' => __('t_ingame.galaxy.fleet_underway'),
                        'priority' => 3,
                    ];
                }
            }

            usort($fleetEntries, fn ($a, $b) => $a['priority'] <=> $b['priority']);

            $result[$key] = array_map(fn ($item) => [
                'class' => $item['class'],
                'text' => $item['text'],
            ], $fleetEntries);
        }

        return $result;
    }

    /**
     * Handles AJAX requests for the galaxy view.
     *
     * @param Request $request
     * @param PlayerService $player
     * @param PlanetServiceFactory $planetServiceFactory
     * @param PhalanxService $phalanxService
     * @return JsonResponse
     */
    public function ajax(Request $request, PlayerService $player, PlanetServiceFactory $planetServiceFactory, PhalanxService $phalanxService): JsonResponse
    {
        $this->playerService = $player;
        $this->planetServiceFactory = $planetServiceFactory;

        if ($player->isInVacationMode()) {
            return response()->json([
                'success' => false,
                'error' => __('t_ingame.galaxy.vacation_error'),
            ], 403);
        }

        $planet = $player->planets->current();
        $galaxy = $request->input('galaxy');
        $system = $request->input('system');
        $galaxyContent = $this->getGalaxyArray($galaxy, $system, $player, $planetServiceFactory, $phalanxService);
        $slotsColonized = $this->calculateColonizedSlots($galaxyContent);

        // Check if current planet is a moon with sensor phalanx in range + Researcher alliance class
        $hasPhalanxOnMoon = $planet->isMoon() && $planet->getObjectLevel('sensor_phalanx') > 0;
        $inPhalanxRange = $hasPhalanxOnMoon && $phalanxService->canScanTarget(
            $planet->getPlanetCoordinates()->galaxy,
            $planet->getPlanetCoordinates()->system,
            $planet->getObjectLevel('sensor_phalanx'),
            new Coordinate((int) $galaxy, (int) $system, 1),
            $player->getId()
        );
        $hasResearcherAlliance = $player->hasAllianceClass(AllianceClass::RESEARCHER);
        $hasPhalanxDeuterium = $phalanxService->hasEnoughDeuterium($planet->deuterium()->get());
        $can_system_phalanx = $inPhalanxRange && $hasResearcherAlliance && $hasPhalanxDeuterium;

        $hasSpySystemUnlock = $player->hasCommandingStaff() || $player->hasAllianceClass(AllianceClass::WARRIOR);
        $availableProbes = $planet->getObjectAmount('espionage_probe');
        $usedFleetSlots = $player->getFleetSlotsInUse();
        $maximumFleetSlots = $player->getFleetSlotsMax();
        $can_system_espionage = $hasSpySystemUnlock && $availableProbes > 0 && $usedFleetSlots < $maximumFleetSlots;

        $lifeformService = resolve(LifeformService::class);
        $hasAmbassador = $lifeformService->hasAmbassadorTech($player->getUser());
        $discoveryCount = $lifeformService->getDiscoveryCountToday($player->getUser());
        $planetModel = $planet->getPlanet();
        $hasDiscoveryResources = $planetModel->metal >= 5_000 && $planetModel->crystal >= 1_000 && $planetModel->deuterium >= 500;
        $canSendSystemDiscovery = $hasAmbassador && $discoveryCount < 50 && $hasDiscoveryResources;

        $anomalies = [];
        if (app()->bound(GalaxyAnomalyService::class)) {
            $anomalyService = app(GalaxyAnomalyService::class);
            foreach ($anomalyService->getAnomaliesForSystem((int)$galaxy, (int)$system) as $anomaly) {
                $anomalies[] = [
                    'id' => $anomaly->id,
                    'type' => $anomaly->type,
                    'position' => $anomaly->position,
                    'intensity' => $anomaly->intensity,
                    'properties' => $anomaly->properties,
                    'is_depleted' => $anomaly->is_depleted,
                    'expires_at' => $anomaly->expires_at->toIso8601String(),
                    'seconds_remaining' => max(0, (int) $anomaly->expires_at->timestamp - (int) Date::now()->timestamp),
                ];
            }
        }

        $orionAnomalies = [];
        if (app()->bound(OrionAnomalyService::class)) {
            $orionService = app(OrionAnomalyService::class);
            $nowTs = (int) Date::now()->timestamp;
            foreach ($orionService->getAnomaliesForSystem((int) $galaxy, (int) $system) as $orionAnomaly) {
                $waves = $orionAnomaly->waves_payload;
                $waveIdx = max(0, $orionAnomaly->current_wave - 1);
                $currentWaveData = $waves[$waveIdx] ?? [];
                $rewards = $orionAnomaly->rewards_payload;
                $missionType = $orionService->getMissionType($orionAnomaly->mission_archetype);

                $orionAnomalies[] = [
                    'id' => $orionAnomaly->id,
                    'mode' => $orionAnomaly->mode,
                    'level' => $orionAnomaly->level,
                    'stars' => (int) ($rewards['stars'] ?? min(5, max(1, (int) ceil($orionAnomaly->level / 2)))),
                    'mission_type' => $missionType,
                    'position' => $orionAnomaly->position,
                    'archetype' => $orionAnomaly->mission_archetype,
                    'status' => $orionAnomaly->status,
                    'current_wave' => $orionAnomaly->current_wave,
                    'total_waves' => $orionAnomaly->total_waves,
                    'holder_name' => $orionAnomaly->activeUser?->username,
                    'claim_lithium_cost' => (int) ceil($orionAnomaly->claim_lithium_cost),
                    'expires_in_seconds' => max(0, (int) $orionAnomaly->expires_at->timestamp - $nowTs),
                    'npc_tech' => (int) ($currentWaveData['npc_tech'] ?? 0),
                    'npc_ships' => $currentWaveData['npc_ships'] ?? [],
                    'rewards' => [
                        'metal' => (int) ($rewards['metal'] ?? 0),
                        'crystal' => (int) ($rewards['crystal'] ?? 0),
                        'deuterium' => (int) ($rewards['deuterium'] ?? 0),
                        'dark_matter' => (int) ($rewards['dark_matter'] ?? 0),
                        'artifacts' => (int) ($rewards['artifacts'] ?? 0),
                    ],
                ];
            }
        }

        return response()->json([
            'components' => [],
            'filterSettings' => [],
            'lifeformEnabled' => true,
            'token' => csrf_token(),
            'newAjaxToken' => csrf_token(),
            'reservedPositions' => $this->getReservedPositions($galaxy, $system),
            'success' => true,
            'system' => [
                'anomalies' => $anomalies,
                'orion_anomalies' => $orionAnomalies,
                'availableMissiles' => $planet->getObjectAmount('interplanetary_missile'),
                'availablePathfinders' => $planet->getObjectAmount('pathfinder'),
                'availableProbes' => $availableProbes,
                'availableRecyclers' => $planet->getObjectAmount('recycler'),
                'canColonize' => $player->getResearchLevel('astrophysics') > 0 && $player->planets->planetCount() < $player->getMaxPlanetAmount(),
                'canExpedition' => true,
                'canFly' => $usedFleetSlots < $maximumFleetSlots,
                'canSendSystemDiscovery' => $canSendSystemDiscovery,
                'canSwitchGalaxy' => true,
                'canSystemEspionage' => $can_system_espionage,
                'canSystemPhalanx' => $can_system_phalanx,
                'hasResearcherAlliance' => $hasResearcherAlliance,
                'hasPhalanxOnMoon' => $hasPhalanxOnMoon,
                'hasPhalanxInRange' => $inPhalanxRange,
                'hasPhalanxDeuterium' => $hasPhalanxDeuterium,
                'hasSpySystemUnlock' => $hasSpySystemUnlock,
                'hasAmbassadorTech' => $hasAmbassador,
                'hasDiscoveryResources' => $hasDiscoveryResources,
                'discoveryCount' => $discoveryCount,
                'currentPlanetId' => $planet->getPlanetId(),
                'deuteriumInDebris' => true,
                'galaxy' => $galaxy,
                'system' => $system,
                'galaxyContent' => $galaxyContent,
                'hasAdmiral' => $player->hasAdmiral(),
                'hasBirthdayPlanet' => false,
                'isOutlaw' => $player->isOutlaw(),
                'maximumFleetSlots' => $maximumFleetSlots,
                'playerId' => $player->getId(),
                'settingsProbeCount' => $player->getEspionageProbesAmount() ?? 3,
                'showOutlawWarning' => true,
                'slotsColonized' => $slotsColonized,
                'switchGalaxyDeuteriumCosts' => 10,
                'toGalaxyLink' => route('galaxy.index', ['galaxy' => $galaxy, 'system' => $system]),
                'usedFleetSlots' => $usedFleetSlots,
            ],
        ]);
    }

    /**
     * Get the activity status of the planet based on the last update time.
     *
     * @param PlanetService $planet
     * @return array{
     *     idleTime: int|null,
     *     showActivity: int|bool,
     *     showMinutes: bool
     * }
     */
    private function getPlanetActivityStatus(PlanetService $planet): array
    {
        $lastActivity = $planet->getMinutesSinceLastUpdate();

        $result = [
            'showMinutes' => (bool) $this->playerService->getUser()->getOption('show_activity_minutes', true),
        ];

        if ($lastActivity > 60) {
            $result['idleTime'] = null;
            $result['showActivity'] = false;
        } elseif ($lastActivity >= 15) {
            $result['idleTime'] = $lastActivity;
            $result['showActivity'] = 60;
        } else {
            $result['idleTime'] = null;
            $result['showActivity'] = 15;
        }

        return $result;
    }

    /**
     * Calculate the number of colonized slots in the galaxy.
     *
     * @param array<int, array<string, mixed>> $galaxyContent
     * @return int
     */
    private function calculateColonizedSlots(array $galaxyContent): int
    {
        $slotsColonized = 0;

        foreach ($galaxyContent as $record) {
            if (!empty($record['planets'])) {
                $activePlanets = array_filter($record['planets'], function ($planet) {
                    return empty($planet['isDestroyed']) && !empty($planet['playerId']);
                });
                $slotsColonized += count($activePlanets);
            }
        }

        return $slotsColonized;
    }

    /**
     * Get reserved positions for a galaxy+system (positions with pending planet moves).
     *
     * @param int $galaxy
     * @param int $system
     * @return array<int, array<string, mixed>>
     */
    private function getReservedPositions(int $galaxy, int $system): array
    {
        $planetMoveService = app(PlanetMoveService::class);
        $activeMoves = $planetMoveService->getActiveMovesForSystem($galaxy, $system);
        if ($activeMoves->isEmpty()) {
            return [];
        }

        $planetOwners = Planet::whereIn('id', $activeMoves->pluck('planet_id'))
            ->pluck('user_id', 'id');

        $reserved = [];
        foreach ($activeMoves as $move) {
            $reserved[$move->target_position] = [
                'isReserved' => true,
                'user_id' => $planetOwners->get($move->planet_id),
                'cooldown' => max(0, $move->time_arrive - time()),
            ];
        }

        return $reserved;
    }

    /**
     * Shows the missile attack overlay.
     *
     * @param Request $request
     * @param PlayerService $player
     * @param PlanetServiceFactory $planetServiceFactory
     * @param SettingsService $settingsService
     * @return View
     */
    public function missileAttackOverlay(Request $request, PlayerService $player, PlanetServiceFactory $planetServiceFactory, SettingsService $settingsService): View
    {
        $this->playerService = $player;
        $this->planetServiceFactory = $planetServiceFactory;

        // Get target coordinates from request
        $galaxy = (int)$request->input('galaxy');
        $system = (int)$request->input('system');
        $position = (int)$request->input('position');
        $type = (int)$request->input('type', PlanetType::Planet->value);

        $data = [
            'galaxy' => $galaxy,
            'system' => $system,
            'position' => $position,
            'type' => $type,
            'target_coords' => "$galaxy:$system:$position",
            'target_planet_name' => '',
            'target_player_name' => '',
            'available_missiles' => 0,
            'missile_range' => 0,
            'target_abm_count' => 0,
            'error' => null,
        ];

        // Get current planet and missile info
        $currentPlanet = $player->planets->current();
        $data['available_missiles'] = $currentPlanet->getObjectAmount('interplanetary_missile');
        $data['missile_range'] = $player->getMissileRange();

        // Load target planet
        $targetCoordinate = new Coordinate($galaxy, $system, $position);
        $targetPlanetType = PlanetType::from($type);
        $targetPlanet = $planetServiceFactory->makeForCoordinate($targetCoordinate, true, $targetPlanetType);

        if ($targetPlanet === null) {
            $data['error'] = __('Target planet does not exist');
            return view('ingame.galaxy.missileattack', $data);
        }

        // Check if target is own planet
        if ($currentPlanet->getPlayer()?->equals($targetPlanet->getPlayer())) {
            $data['error'] = __('You cannot attack your own planet');
            return view('ingame.galaxy.missileattack', $data);
        }

        // Check if target is within range
        $distance = $this->calculateSystemDistance($currentPlanet->getPlanetCoordinates(), $targetCoordinate);
        if ($distance > $data['missile_range']) {
            $data['error'] = __('Target is out of missile range');
            return view('ingame.galaxy.missileattack', $data);
        }

        // Get target info
        $data['target_planet_name'] = $targetPlanet->getPlanetName();
        $data['target_player_name'] = $targetPlanet->getPlayer()?->getUsername() ?? '';

        // Get ABM count for warning
        $targetAbmCount = $targetPlanet->getObjectAmount('anti_ballistic_missile');

        // If target is a moon, also count parent planet's ABMs
        if ($targetPlanet->isMoon()) {
            $parentPlanet = $planetServiceFactory->makeForCoordinate($targetCoordinate, true, PlanetType::Planet);
            if ($parentPlanet !== null) {
                $targetAbmCount += $parentPlanet->getObjectAmount('anti_ballistic_missile');
            }
        }

        $data['target_abm_count'] = $targetAbmCount;

        // Calculate flight time: (30 + 60 × distance) / fleet_speed_war seconds
        $fleetSpeedWar = max(1, $settingsService->fleetSpeedWar());
        $flightTime = max(1, (int) ((30 + 60 * $distance) / $fleetSpeedWar));
        $arrivalTime = time() + $flightTime;

        $data['flight_duration'] = $flightTime;
        $data['flight_duration_formatted'] = AppUtil::formatTimeDuration($flightTime);
        $data['arrival_time'] = date('d.m.y H:i:s', $arrivalTime);

        return view('ingame.galaxy.missileattack', $data);
    }

    /**
     * Handles missile attack submission.
     *
     * @param Request $request
     * @param PlayerService $player
     * @param PlanetServiceFactory $planetServiceFactory
     * @param SettingsService $settingsService
     * @return JsonResponse
     */
    public function missileAttack(Request $request, PlayerService $player, PlanetServiceFactory $planetServiceFactory, SettingsService $settingsService): JsonResponse
    {
        $this->playerService = $player;
        $this->planetServiceFactory = $planetServiceFactory;

        // Validate input
        $validated = $request->validate([
            'galaxy' => 'required|integer|min:1',
            'system' => 'required|integer|min:1',
            'position' => 'required|integer|min:1|max:15',
            'type' => 'required|integer',
            'missile_count' => 'required|integer|min:0',
            'target_priority' => 'required|integer|min:0|max:7',
        ]);

        $galaxy = $validated['galaxy'];
        $system = $validated['system'];
        $position = $validated['position'];
        $type = $validated['type'];
        $missileCount = $validated['missile_count'];
        $targetPriority = $validated['target_priority'];

        // Get current planet
        $currentPlanet = $player->planets->current();

        // Check if player has enough missiles
        $availableMissiles = $currentPlanet->getObjectAmount('interplanetary_missile');
        if ($missileCount === 0 || $availableMissiles === 0) {
            return response()->json([
                'success' => false,
                'error' => __('t_ingame.galaxy.insufficient_range'),
                'close_overlay' => true,
            ], 400);
        }
        if ($missileCount > $availableMissiles) {
            return response()->json([
                'success' => false,
                'error' => __('t_ingame.galaxy.not_enough_missiles'),
            ], 400);
        }

        // Load target planet
        $targetCoordinate = new Coordinate($galaxy, $system, $position);
        $targetPlanetType = PlanetType::from($type);
        $targetPlanet = $planetServiceFactory->makeForCoordinate($targetCoordinate, true, $targetPlanetType);

        if ($targetPlanet === null) {
            return response()->json([
                'success' => false,
                'error' => __('Target planet does not exist'),
            ], 400);
        }

        // Check if target is own planet
        if ($currentPlanet->getPlayer()?->equals($targetPlanet->getPlayer())) {
            return response()->json([
                'success' => false,
                'error' => __('You cannot attack your own planet'),
            ], 403);
        }

        // Check range
        $missileRange = $player->getMissileRange();
        $distance = $this->calculateSystemDistance($currentPlanet->getPlanetCoordinates(), $targetCoordinate);
        if ($distance > $missileRange) {
            return response()->json([
                'success' => false,
                'error' => __('Target is out of missile range'),
            ], 400);
        }

        // Calculate flight time: (30 + 60 × distance) / fleet_speed_war seconds
        $fleetSpeedWar = max(1, $settingsService->fleetSpeedWar());
        $flightTime = max(1, (int) ((30 + 60 * $distance) / $fleetSpeedWar));

        // Create fleet mission
        $mission = new FleetMission();
        $mission->user_id = $player->getId();
        $mission->planet_id_from = $currentPlanet->getPlanetId();
        $mission->planet_id_to = $targetPlanet->getPlanetId();
        $mission->galaxy_from = $currentPlanet->getPlanetCoordinates()->galaxy;
        $mission->system_from = $currentPlanet->getPlanetCoordinates()->system;
        $mission->position_from = $currentPlanet->getPlanetCoordinates()->position;
        $mission->galaxy_to = $galaxy;
        $mission->system_to = $system;
        $mission->position_to = $position;
        $mission->type_from = $currentPlanet->getPlanetType()->value;
        $dispatchMoment = Date::now();
        $mission->mission_type = 10; // Missile attack mission
        $mission->time_departure = (int) $dispatchMoment->timestamp;
        $mission->time_arrival = (int) $dispatchMoment->timestamp + $flightTime;
        $mission->time_arrival_ms = (int) $dispatchMoment->valueOf() + ($flightTime * 1000);
        $mission->canceled = 0;
        $mission->processed = 0;

        // Store missile count and priority in dedicated columns
        $mission->interplanetary_missile = $missileCount;
        $mission->target_priority = $targetPriority;

        // Save mission
        $mission->save();

        // Remove missiles from planet
        $currentPlanet->removeUnit('interplanetary_missile', $missileCount);
        $currentPlanet->save();

        Log::info('Missile Attack Launched', [
            'player_id' => $player->getId(),
            'mission_id' => $mission->id,
            'from' => $currentPlanet->getPlanetCoordinates()->asString(),
            'to' => "$galaxy:$system:$position",
            'missile_count' => $missileCount,
            'target_priority' => $targetPriority,
            'flight_time' => $flightTime,
        ]);

        return response()->json([
            'success' => true,
            'message' => __('Missiles launched successfully!'),
            'mission_id' => $mission->id,
            'arrival_time' => $mission->time_arrival,
        ]);
    }

    /**
     * Executes lifeform discovery scan on a planet coordinate.
     *
     * @param Request $request
     * @param PlayerService $player
     * @param LifeformService $lifeformService
     * @return JsonResponse
     */
    public function discover(Request $request, PlayerService $player, LifeformService $lifeformService): JsonResponse
    {
        $galaxy = (int) $request->input('galaxy');
        $system = (int) $request->input('system');
        $position = (int) $request->input('position');

        $currentPlanet = $player->planets->current();
        $target = new Coordinate($galaxy, $system, $position);
        $user = $player->getUser();

        try {
            $check = $lifeformService->canDiscover($user, $target);
            if (!$check['can']) {
                throw new Exception($check['reason']);
            }

            $duration = $this->dispatchSingleDiscovery($currentPlanet, $target, $lifeformService);
            $discoveryCount = LifeformDiscoveryLog::where('user_id', $user->id)
                ->where('created_at', '>=', Date::today())
                ->count();

            return response()->json([
                'newAjaxToken' => csrf_token(),
                'response' => [
                    'success' => true,
                    'message' => __('t_ingame.galaxy.discovery_success'),
                    'coordinates' => [
                        'galaxy' => $galaxy,
                        'system' => $system,
                        'position' => $position,
                    ],
                    'discovery' => [
                        'canSendDiscovery' => $discoveryCount < 50 ? true : __('t_ingame.galaxy.discovery_unavailable'),
                        'discoveryCount' => (string) max(0, 50 - $discoveryCount),
                        'galaxyHeader' => [
                            'LOCA_GALAXY_LIFEFORM_DISCOVERY_COUNT' => __('t_ingame.galaxy.discoveries') . ': ' . $discoveryCount . '/50',
                        ],
                    ],
                ],
                'success' => true,
                'flight_duration' => $duration,
                'discovery_count' => $discoveryCount,
            ]);
        } catch (Exception $e) {
            $discoveryCount = $lifeformService->getDiscoveryCountToday($player->getUser());

            return response()->json([
                'newAjaxToken' => csrf_token(),
                'response' => [
                    'success' => false,
                    'message' => $e->getMessage(),
                    'coordinates' => [
                        'galaxy' => $galaxy,
                        'system' => $system,
                        'position' => $position,
                    ],
                    'discovery' => [
                        'canSendDiscovery' => $e->getMessage(),
                        'discoveryCount' => (string) max(0, 50 - $discoveryCount),
                        'galaxyHeader' => [
                            'LOCA_GALAXY_LIFEFORM_DISCOVERY_COUNT' => __('t_ingame.galaxy.discoveries') . ': ' . $discoveryCount . '/50',
                        ],
                    ],
                ],
                'success' => false,
                'error' => $e->getMessage(),
            ], 200);
        }
    }

    /**
     * Dispatch lifeform discovery missions to all available positions in a solar system.
     */
    public function discoverSystem(Request $request, PlayerService $player, LifeformService $lifeformService): JsonResponse
    {
        $galaxy = (int) $request->input('galaxy');
        $system = (int) $request->input('system');
        $user = $player->getUser();
        $currentPlanet = $player->planets->current();

        if (!$lifeformService->hasAmbassadorTech($user)) {
            return response()->json([
                'newAjaxToken' => csrf_token(),
                'response' => [
                    'success' => false,
                    'message' => __('t_ingame.galaxy.system_discovery_prerequisite'),
                    'sentToCoordinates' => [],
                ],
            ]);
        }

        $discoveryCount = LifeformDiscoveryLog::where('user_id', $user->id)
            ->where('created_at', '>=', Date::today())
            ->count();

        if ($discoveryCount >= 50) {
            return response()->json([
                'newAjaxToken' => csrf_token(),
                'response' => [
                    'success' => false,
                    'message' => __('t_ingame.galaxy.discovery_limit_reached'),
                    'sentToCoordinates' => [],
                ],
            ]);
        }

        $recentPositions = LifeformDiscoveryLog::where('user_id', $user->id)
            ->where('galaxy', $galaxy)
            ->where('system', $system)
            ->where('created_at', '>=', Date::now()->subDays(7))
            ->pluck('position')
            ->all();

        $sentCoords = [];
        $stopReason = '';

        for ($position = 1; $position <= UniverseConstants::MAX_PLANET_POSITION; $position++) {
            if ($discoveryCount >= 50) {
                $stopReason = __('t_ingame.galaxy.discovery_limit_reached');
                break;
            }
            if (in_array($position, $recentPositions, true)) {
                continue;
            }

            try {
                $this->dispatchSingleDiscovery($currentPlanet, new Coordinate($galaxy, $system, $position), $lifeformService);
                $sentCoords[] = [
                    'galaxy' => $galaxy,
                    'system' => $system,
                    'position' => $position,
                ];
                $discoveryCount++;
            } catch (Exception $e) {
                $stopReason = $e->getMessage();
                break;
            }
        }

        $planetModel = $currentPlanet->getPlanet();
        $hasResources = $planetModel->metal >= 5_000 && $planetModel->crystal >= 1_000 && $planetModel->deuterium >= 500;
        $sentCount = count($sentCoords);

        if ($sentCount === 0) {
            return response()->json([
                'newAjaxToken' => csrf_token(),
                'response' => [
                    'success' => false,
                    'message' => $stopReason !== '' ? $stopReason : __('t_ingame.galaxy.system_discovery_none'),
                    'sentToCoordinates' => [],
                    'discoveryCount' => $discoveryCount,
                    'canSendSystemDiscovery' => $discoveryCount < 50 && $hasResources,
                    'galaxyHeader' => [
                        'LOCA_GALAXY_LIFEFORM_DISCOVERY_COUNT' => __('t_ingame.galaxy.discoveries') . ': ' . $discoveryCount . '/50',
                    ],
                ],
            ]);
        }

        return response()->json([
            'newAjaxToken' => csrf_token(),
            'response' => [
                'success' => true,
                'message' => __('t_ingame.galaxy.system_discovery_sent', ['count' => $sentCount]),
                'type' => 2,
                'planetType' => PlanetType::Planet->value,
                'shipsSent' => 1,
                'slots' => $player->getFleetSlotsInUse(),
                'probes' => $currentPlanet->getObjectAmount('espionage_probe'),
                'recyclers' => $currentPlanet->getObjectAmount('recycler'),
                'missiles' => $currentPlanet->getObjectAmount('interplanetary_missile'),
                'sentToCoordinates' => $sentCoords,
                'discoveryCount' => $discoveryCount,
                'canSendSystemDiscovery' => $discoveryCount < 50 && $hasResources,
                'galaxyHeader' => [
                    'LOCA_GALAXY_LIFEFORM_DISCOVERY_COUNT' => __('t_ingame.galaxy.discoveries') . ': ' . $discoveryCount . '/50',
                ],
            ],
        ]);
    }

    /**
     * Dispatch espionage probes to all eligible foreign planets in a solar system.
     */
    public function spySystem(
        Request $request,
        PlayerService $player,
        FleetMissionService $fleetMissionService,
        SettingsService $settingsService
    ): JsonResponse {
        $galaxy = (int) $request->input('galaxy');
        $system = (int) $request->input('system');

        if (!$player->hasCommandingStaff() && !$player->hasAllianceClass(AllianceClass::WARRIOR)) {
            return response()->json([
                'newAjaxToken' => csrf_token(),
                'success' => false,
                'count' => 0,
                'planets' => [],
                'text' => __('t_ingame.galaxy.system_espionage_prerequisite'),
            ]);
        }

        if ($settingsService->missionBlockedByAttackBlock(6)) {
            return response()->json([
                'newAjaxToken' => csrf_token(),
                'success' => false,
                'count' => 0,
                'planets' => [],
                'text' => __('The attack block is active. In that time only friendly fleets can be started.'),
            ]);
        }

        $currentPlanet = $player->planets->current();
        $probeObj = ObjectService::getUnitObjectByMachineName('espionage_probe');
        $probesPerPlanet = max(1, (int) ($player->getEspionageProbesAmount() ?? 3));

        if ($currentPlanet->getObjectAmount('espionage_probe') < $probesPerPlanet) {
            return response()->json([
                'newAjaxToken' => csrf_token(),
                'success' => false,
                'count' => 0,
                'planets' => [],
                'text' => __('t_ingame.galaxy.system_espionage_no_probes'),
            ]);
        }

        if ($player->getFleetSlotsInUse() >= $player->getFleetSlotsMax()) {
            return response()->json([
                'newAjaxToken' => csrf_token(),
                'success' => false,
                'count' => 0,
                'planets' => [],
                'text' => __('t_ingame.fleet.no_free_slots'),
            ]);
        }

        $espionageMission = app(EspionageMission::class);
        $units = new UnitCollection();
        $units->addUnit($probeObj, $probesPerPlanet);

        $targetPlanets = Planet::where('galaxy', $galaxy)
            ->where('system', $system)
            ->where('planet_type', PlanetType::Planet->value)
            ->where('destroyed', 0)
            ->where('user_id', '!=', $player->getId())
            ->orderBy('planet')
            ->get();

        $sentPlanets = [];
        $totalFuelSpent = 0;

        foreach ($targetPlanets as $targetPlanetModel) {
            if ($player->getFleetSlotsInUse() >= $player->getFleetSlotsMax()) {
                break;
            }
            if ($currentPlanet->getObjectAmount('espionage_probe') < $probesPerPlanet) {
                break;
            }

            $targetCoord = new Coordinate($galaxy, $system, (int) $targetPlanetModel->planet);
            $possibleStatus = $espionageMission->isMissionPossible($currentPlanet, $targetCoord, PlanetType::Planet, $units);
            if (!$possibleStatus->possible) {
                continue;
            }

            try {
                $fleetMission = DB::transaction(function () use (
                    $currentPlanet,
                    $targetCoord,
                    $units,
                    $fleetMissionService
                ) {
                    Planet::where('id', $currentPlanet->getPlanetId())->lockForUpdate()->firstOrFail();
                    $currentPlanet->reloadPlanet();

                    if ($currentPlanet->getObjectAmount('espionage_probe') < $units->getAmount()) {
                        throw new Exception(__('t_ingame.galaxy.system_espionage_no_probes'));
                    }

                    return $fleetMissionService->createNewFromPlanet(
                        $currentPlanet,
                        $targetCoord,
                        PlanetType::Planet,
                        6,
                        $units,
                        new Resources(0, 0, 0, 0),
                        10
                    );
                }, 5);

                $totalFuelSpent += (int) ($fleetMission->deuterium_consumption ?? 0);
                PlayerService::clearFleetSlotCache($player->getId());
                $sentPlanets[] = [
                    'position' => (int) $targetPlanetModel->planet,
                    'type' => PlanetType::Planet->value,
                ];
            } catch (Throwable) {
                continue;
            }
        }

        $sentCount = count($sentPlanets);
        $user = $player->getUser();
        if ($sentCount > 0) {
            try {
                $dailyTaskService = app()->bound(DailyTaskService::class) ? app(DailyTaskService::class) : null;
                $dailyTaskService?->incrementProgress($user, 'spy_planets', $sentCount);
                if ($totalFuelSpent > 0) {
                    $dailyTaskService?->incrementProgress($user, 'spend_deuterium', $totalFuelSpent);
                }
            } catch (Throwable) {
                // Non-critical background task tracking
            }
        }

        return response()->json([
            'newAjaxToken' => csrf_token(),
            'success' => $sentCount > 0,
            'count' => $sentCount,
            'planets' => $sentPlanets,
            'slots' => $player->getFleetSlotsInUse(),
            'probes' => $currentPlanet->getObjectAmount('espionage_probe'),
            'text' => $sentCount > 0
                ? __('t_ingame.galaxy.system_espionage_sent', ['count' => $sentCount])
                : __('t_ingame.galaxy.system_espionage_no_targets'),
        ]);
    }

    /**
     * Deduct discovery cost, dispatch mission 18, and log the pending coordinate scan.
     *
     * @throws Exception
     */
    private function dispatchSingleDiscovery(
        PlanetService $currentPlanet,
        Coordinate $target,
        LifeformService $lifeformService
    ): int {
        $costMetal = 5_000;
        $costCrystal = 1_000;
        $costDeut = 500;

        $planetModel = $currentPlanet->getPlanet();
        if ($planetModel->metal < $costMetal || $planetModel->crystal < $costCrystal || $planetModel->deuterium < $costDeut) {
            throw new Exception(__('t_ingame.galaxy.discovery_no_resources'));
        }

        $planetModel->metal -= $costMetal;
        $planetModel->crystal -= $costCrystal;
        $planetModel->deuterium -= $costDeut;
        $planetModel->save();

        $duration = $lifeformService->calculateFlightDuration($currentPlanet, $target);
        $now = Date::now();
        $departureTime = (int) $now->timestamp;
        $arrivalTime = $departureTime + $duration;

        $user = $currentPlanet->getPlayer()?->getUser();
        if ($user === null) {
            throw new Exception('Player not found.');
        }

        $mission = new FleetMission();
        $mission->user_id = $user->id;
        $mission->planet_id_from = $currentPlanet->getPlanetId();
        $mission->galaxy_from = $currentPlanet->getPlanetCoordinates()->galaxy;
        $mission->system_from = $currentPlanet->getPlanetCoordinates()->system;
        $mission->position_from = $currentPlanet->getPlanetCoordinates()->position;
        $mission->type_from = $currentPlanet->getPlanetType()->value;
        $mission->galaxy_to = $target->galaxy;
        $mission->system_to = $target->system;
        $mission->position_to = $target->position;
        $mission->type_to = PlanetType::Planet->value;
        $mission->mission_type = 18;
        $mission->time_departure = $departureTime;
        $mission->time_arrival = $arrivalTime;
        $mission->time_arrival_ms = ((int) $now->valueOf()) + ($duration * 1000);
        $mission->processed = 0;
        $mission->save();

        ProcessFleetArrival::dispatch($mission->id)->delay($duration);

        $log = new LifeformDiscoveryLog();
        $log->user_id = $user->id;
        $log->galaxy = $target->galaxy;
        $log->system = $target->system;
        $log->position = $target->position;
        $log->result_type = 'pending';
        $log->amount = 0;
        $log->created_at = Date::now();
        $log->save();

        PlayerService::clearFleetSlotCache($user->id);

        return $duration;
    }

    /**
     * Get discovery mission array for a position in the galaxy.
     *
     * @param int $galaxy
     * @param int $system
     * @param int $position
     * @return array<string, mixed>
     */
    private function getDiscoveryMission(int $galaxy, int $system, int $position): array
    {
        $lifeformService = resolve(LifeformService::class);
        $user = $this->playerService->getUser();
        $hasAmbassador = $lifeformService->hasAmbassadorTech($user);

        $canSend = false;
        $todayCount = $lifeformService->getDiscoveryCountToday($user);

        if (!$hasAmbassador) {
            $canSend = __('t_ingame.galaxy.discovery_locked');
        } else {
            $check = $lifeformService->canDiscover($user, new Coordinate($galaxy, $system, $position));
            if ($check['can']) {
                $canSend = true;
            } else {
                $canSend = $check['reason'];
            }
        }

        return [
            'missionType' => 18,
            'canSend' => $canSend,
            'discoveryCount' => (string) max(0, 50 - $todayCount),
            'link' => route('galaxy.discover'),
        ];
    }

    /**
     * Calculate distance in systems between two coordinates.
     *
     * @param Coordinate $from
     * @param Coordinate $to
     * @return int
     */
    private function calculateSystemDistance(Coordinate $from, Coordinate $to): int
    {
        // In the same galaxy and system = 0 distance
        if ($from->galaxy === $to->galaxy && $from->system === $to->system) {
            return 0;
        }

        // Different galaxy = not allowed (missiles can't cross galaxies)
        if ($from->galaxy !== $to->galaxy) {
            return PHP_INT_MAX; // Return very large number to make it out of range
        }

        // Same galaxy, different system
        return abs($from->system - $to->system);
    }
}
