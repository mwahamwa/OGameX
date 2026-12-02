<?php

namespace OGame\Http\Controllers;

use Exception;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use OGame\Enums\LifeformType;
use OGame\Facades\AppUtil;
use OGame\GameObjects\Models\Enums\GameObjectType;
use OGame\GameObjects\Models\LifeformTechObject;
use OGame\Models\Planet;
use OGame\Services\LifeformService;
use OGame\Services\ObjectService;
use OGame\Services\PlayerService;
use OGame\Services\SettingsService;
use Throwable;

class LifeformController extends OGameController
{
    public function __construct()
    {
        parent::__construct();
    }

    /**
     * Shows the main Lifeforms overview or race selection.
     *
     * @param Request $request
     * @param PlayerService $player
     * @param LifeformService $lifeformService
     * @return View
     */
    public function index(Request $request, PlayerService $player, LifeformService $lifeformService): View
    {
        $this->setBodyId('lifeforms');
        $planetService = $player->planets->current();
        /** @var Planet $planet */
        $planet = $planetService->getPlanet();

        $lifeform = $lifeformService->getLifeform($planet);
        $planetBonuses = $lifeformService->getPlanetBonuses($planet);
        $empireBonuses = $lifeformService->getEmpireBonuses($player->getUser());
        $demographics = $lifeformService->getPlanetDemographics($planet);

        $user = $player->getUser();
        $raceLevel = $lifeformService->getRaceLevel($user, $lifeform->lifeform_type);
        $raceXp = $lifeformService->getRaceXp($user, $lifeform->lifeform_type);
        $raceXpPct = $lifeformService->getXpProgressPercentage($user, $lifeform->lifeform_type);
        $xpNext = $lifeformService->getXpForLevel($raceLevel);
        $discovered = $lifeformService->getDiscoveredSpecies($user);

        $allSpeciesTypes = [
            LifeformType::HUMANS,
            LifeformType::ROCKTAL,
            LifeformType::MECHAS,
            LifeformType::KAELESH,
        ];

        $descriptions = [
            1 => [
                'title' => (string) __('t_lifeforms.species_headers.humans'),
                'desc' => (string) __('t_lifeforms.species_lore.humans'),
                'function' => (string) __('t_lifeforms.species_functions.humans'),
            ],
            2 => [
                'title' => (string) __('t_lifeforms.species_headers.rocktal'),
                'desc' => (string) __('t_lifeforms.species_lore.rocktal'),
                'function' => (string) __('t_lifeforms.species_functions.rocktal'),
            ],
            3 => [
                'title' => (string) __('t_lifeforms.species_headers.mechas'),
                'desc' => (string) __('t_lifeforms.species_lore.mechas'),
                'function' => (string) __('t_lifeforms.species_functions.mechas'),
            ],
            4 => [
                'title' => (string) __('t_lifeforms.species_headers.kaelesh'),
                'desc' => (string) __('t_lifeforms.species_lore.kaelesh'),
                'function' => (string) __('t_lifeforms.species_functions.kaelesh'),
            ],
        ];

        $speciesList = [];
        foreach ($allSpeciesTypes as $speciesType) {
            $id = $speciesType->value;
            $isClaimed = ($lifeform->lifeform_type === $speciesType);
            $isDiscovered = in_array($id, $discovered, true);
            $level = $lifeformService->getRaceLevel($user, $speciesType);
            $xp = $lifeformService->getRaceXp($user, $speciesType);
            $xpPct = $lifeformService->getXpProgressPercentage($user, $speciesType);
            $xpNext = $lifeformService->getXpForLevel($level);

            $speciesBuildings = ObjectService::getLifeformBuildingObjectsByType($speciesType);
            $speciesTechs = ObjectService::getLifeformTechObjectsByType($speciesType);

            $buildingsList = [];
            foreach ($speciesBuildings as $b) {
                $buildingsList[] = [
                    'id' => $b->id,
                    'name' => $b->title,
                    'description' => $b->description,
                ];
            }

            $techsList = [];
            foreach ($speciesTechs as $t) {
                $techsList[] = [
                    'id' => $t->id,
                    'name' => $t->title,
                    'description' => $t->description,
                ];
            }

            $speciesList[] = [
                'id' => $id,
                'type' => $speciesType,
                'title' => $descriptions[$id]['title'],
                'description' => $descriptions[$id]['desc'],
                'function' => $descriptions[$id]['function'],
                'isClaimed' => $isClaimed,
                'isDiscovered' => $isDiscovered,
                'level' => $level,
                'xp' => $xp,
                'xpPct' => $xpPct,
                'xpNext' => $xpNext,
                'buildings' => $buildingsList,
                'techs' => $techsList,
            ];
        }

        return view('ingame.lifeforms.index', [
            'planet' => $planetService,
            'lifeform' => $lifeform,
            'planetBonuses' => $planetBonuses,
            'empireBonuses' => $empireBonuses,
            'demographics' => $demographics,
            'raceLevel' => $raceLevel,
            'raceXp' => $raceXp,
            'raceXpPct' => $raceXpPct,
            'xpNext' => $xpNext,
            'discoveredSpecies' => $discovered,
            'speciesList' => $speciesList,
            'artifacts' => $user->artifacts ?? 0,
        ]);
    }

    /**
     * Shows the Lifeform Buildings view.
     *
     * @param Request $request
     * @param PlayerService $player
     * @param LifeformService $lifeformService
     * @return View
     */
    public function buildings(Request $request, PlayerService $player, LifeformService $lifeformService): View
    {
        $this->setBodyId('lifeform_buildings');
        $planetService = $player->planets->current();
        /** @var Planet $planet */
        $planet = $planetService->getPlanet();

        $lifeform = $lifeformService->getLifeform($planet);

        $buildingsData = [];
        if ($lifeform->lifeform_type !== LifeformType::NONE) {
            $buildings = ObjectService::getLifeformBuildingObjectsByType($lifeform->lifeform_type);
            foreach ($buildings as $b) {
                $level = $lifeformService->getBuildingLevel($planet, $b->id);
                $price = $lifeformService->getBuildingPrice($planet, $b->id);
                $canAfford = $planetService->hasResources($price);
                $requirementsMet = ObjectService::objectRequirementsMet($b->machine_name, $planetService);

                $buildingsData[] = [
                    'object' => $b,
                    'level' => $level,
                    'price' => $price,
                    'canAfford' => $canAfford,
                    'requirementsMet' => $requirementsMet,
                ];
            }
        }

        return view('ingame.lifeforms.buildings', [
            'planet' => $planetService,
            'lifeform' => $lifeform,
            'buildingsData' => $buildingsData,
        ]);
    }

    /**
     * Handles TechnologyDetails slide-down ajax request for lifeform buildings.
     *
     * @param Request $request
     * @param PlayerService $player
     * @param LifeformService $lifeformService
     * @return JsonResponse
     */
    public function buildingsAjax(Request $request, PlayerService $player, LifeformService $lifeformService): JsonResponse
    {
        $techId = (int) $request->input('technology');
        if (!$techId) {
            return response()->json(['status' => 'failure', 'errors' => [['message' => (string) __('t_lifeforms.buildings_page.no_tech_id')]]]);
        }

        $object = ObjectService::getObjectById($techId);
        $planetService = $player->planets->current();
        $planet = $planetService->getPlanet();

        $currentLevel = $lifeformService->getBuildingLevel($planet, $techId);
        $nextLevel = $currentLevel + 1;
        $price = $lifeformService->getBuildingPrice($planet, $techId);
        $canAfford = $planetService->hasResources($price);
        $requirementsMet = ObjectService::objectRequirementsMet($object->machine_name, $planetService);

        $requirementsList = [];
        foreach ($object->requirements as $req) {
            $reqObj = ObjectService::getObjectByMachineName($req->object_machine_name);
            $currLvl = 0;
            if ($reqObj->type === GameObjectType::LifeformBuilding) {
                $currLvl = $lifeformService->getBuildingLevel($planet, $reqObj->id);
            } elseif ($reqObj->type === GameObjectType::LifeformTech) {
                $currLvl = $lifeformService->getTechLevel($planet, $reqObj->id);
            } elseif ($reqObj->type === GameObjectType::Research) {
                $currLvl = $player->getResearchLevel($reqObj->machine_name);
            } else {
                $currLvl = $planetService->getObjectLevel($reqObj->machine_name);
            }
            $requirementsList[] = [
                'object' => $reqObj,
                'current_level' => $currLvl,
                'required_level' => $req->level,
                'fulfilled' => $currLvl >= $req->level,
            ];
        }

        $universeSpeed = max(1, resolve(SettingsService::class)->economySpeed());
        $duration = $lifeformService->getBuildingDuration($planet, $techId, $universeSpeed);

        $viewHtml = view('ingame.lifeforms.ajax.building_details', [
            'object' => $object,
            'current_level' => $currentLevel,
            'next_level' => $nextLevel,
            'title' => $object->title,
            'description' => $object->description,
            'price' => $price,
            'planet' => $planetService,
            'can_afford' => $canAfford,
            'requirements_met' => $requirementsMet,
            'has_requirements' => count($object->requirements) > 0,
            'requirements_list' => $requirementsList,
            'production_time' => AppUtil::formatTimeDuration($duration),
            'production_datetime' => AppUtil::formatDateTimeDuration($duration),
            'page_to_reload' => route('lifeforms.buildings'),
        ])->render();

        return response()->json([
            'target' => 'technologydetails',
            'content' => [
                'technologydetails' => $viewHtml,
            ],
            'files' => [
                'js' => [],
                'css' => [],
            ],
            'newAjaxToken' => csrf_token(),
            'page' => [
                'stateObj' => [],
                'title' => 'OGameX',
                'url' => route('lifeforms.buildings'),
            ],
            'serverTime' => time(),
        ]);
    }

    /**
     * Upgrades a lifeform building on the current planet.
     *
     * @param Request $request
     * @param PlayerService $player
     * @param LifeformService $lifeformService
     * @return JsonResponse|RedirectResponse
     */
    public function build(Request $request, PlayerService $player, LifeformService $lifeformService): JsonResponse|RedirectResponse
    {
        $buildingId = (int) ($request->input('building_id') ?: $request->input('technologyId'));
        $amount = max(1, min(5, (int) $request->input('amount', 1)));
        $planetService = $player->planets->current();
        /** @var Planet $planet */
        $planet = $planetService->getPlanet();

        $upgradedCount = 0;
        $lastError = null;

        for ($i = 0; $i < $amount; $i++) {
            $building = ObjectService::getObjectById($buildingId);
            if (!ObjectService::objectRequirementsMet($building->machine_name, $planetService)) {
                $lastError = (string) __('t_lifeforms.buildings_page.requirements_not_met');
                break;
            }

            $price = $lifeformService->getBuildingPrice($planet, $buildingId);
            if (!$planetService->hasResources($price)) {
                $lastError = (string) __('t_lifeforms.buildings_page.not_enough_resources');
                break;
            }

            $planetService->deductResources($price, true);
            $lifeformService->upgradeBuilding($planet, $buildingId);
            $lifeformObj = $lifeformService->getLifeform($planet);
            if ($lifeformObj->lifeform_type !== LifeformType::NONE) {
                $xpGain = (int) floor(($price->metal->get() + $price->crystal->get() + $price->deuterium->get()) / 100);
                if ($xpGain > 0) {
                    $lifeformService->addRaceXp($player->getUser(), $lifeformObj->lifeform_type, $xpGain);
                }
            }
            $upgradedCount++;
        }

        if ($upgradedCount === 0 && $lastError !== null) {
            if ($request->wantsJson() || $request->ajax()) {
                return response()->json([
                    'status' => 'failure',
                    'success' => false,
                    'message' => $lastError,
                    'newAjaxToken' => csrf_token(),
                    'errors' => [['message' => $lastError]],
                ], 400);
            }
            return redirect()->back()->with('error', $lastError);
        }

        if ($request->wantsJson() || $request->ajax()) {
            return response()->json([
                'status' => 'success',
                'success' => true,
                'message' => __('t_ingame.buildings.building_started'),
                'newAjaxToken' => csrf_token(),
                'level' => $lifeformService->getBuildingLevel($planet, $buildingId),
                'population' => $lifeformService->getLifeform($planet)->population,
                'food' => $lifeformService->getLifeform($planet)->food,
            ]);
        }

        return redirect()->back()->with('success', (string) __('t_lifeforms.buildings_page.upgraded_success'));
    }

    /**
     * Shows the Lifeform Research / Tech Tree view.
     *
     * @param Request $request
     * @param PlayerService $player
     * @param LifeformService $lifeformService
     * @return View
     */
    public function research(Request $request, PlayerService $player, LifeformService $lifeformService): View
    {
        $this->setBodyId('lifeform_research');
        $planetService = $player->planets->current();
        /** @var Planet $planet */
        $planet = $planetService->getPlanet();

        $lifeform = $lifeformService->getLifeform($planet);
        $demographics = $lifeformService->getPlanetDemographics($planet);
        $user = $player->getUser();

        $slotsData = [];
        if ($lifeform->lifeform_type !== LifeformType::NONE) {
            for ($slot = 1; $slot <= 18; $slot++) {
                $isUnlocked = $lifeformService->isSlotUnlocked($planet, $slot);
                $info = $lifeformService->getTechSlotInfo($planet, $slot);
                $techObject = null;
                if ($info['tech_id']) {
                    try {
                        $techObject = ObjectService::getObjectById($info['tech_id']);
                    } catch (Throwable) {
                        $techObject = null;
                    }
                }
                $price = $isUnlocked && $info['tech_id'] ? $lifeformService->getTechPrice($planet, $slot) : null;
                $canAfford = $price ? $planetService->hasResources($price) : false;
                $threshold = LifeformService::TECH_SLOT_THRESHOLDS[$slot];

                $slotsData[$slot] = [
                    'slot' => $slot,
                    'isUnlocked' => $isUnlocked,
                    'tier' => $threshold['tier'],
                    'threshold' => $threshold['req'],
                    'tech' => $techObject,
                    'level' => $info['level'],
                    'price' => $price,
                    'canAfford' => $canAfford,
                ];
            }
        }

        return view('ingame.lifeforms.research', [
            'planet' => $planetService,
            'lifeform' => $lifeform,
            'slotsData' => $slotsData,
            'demographics' => $demographics,
            'discoveredSpecies' => $lifeformService->getDiscoveredSpecies($user),
            'artifacts' => $user->artifacts ?? 0,
        ]);
    }

    /**
     * Handles TechnologyDetails slide-down ajax request for lifeform research.
     *
     * @param Request $request
     * @param PlayerService $player
     * @param LifeformService $lifeformService
     * @return JsonResponse
     */
    public function researchAjax(Request $request, PlayerService $player, LifeformService $lifeformService): JsonResponse
    {
        $techId = (int) $request->input('technology');
        if (!$techId) {
            return response()->json(['status' => 'failure', 'errors' => [['message' => (string) __('t_lifeforms.buildings_page.no_tech_id')]]]);
        }

        $object = ObjectService::getObjectById($techId);
        $planetService = $player->planets->current();
        $planet = $planetService->getPlanet();

        $lifeformService->updateLifeformState($planet);
        $slotIndex = null;
        for ($s = 1; $s <= 18; $s++) {
            $info = $lifeformService->getTechSlotInfo($planet, $s);
            if ((int)$info['tech_id'] === $techId) {
                $slotIndex = $s;
                break;
            }
        }

        $currentLevel = 0;
        $price = $object->price->resources;
        $canAfford = false;
        $isUnlocked = false;
        $universeSpeed = max(1, resolve(SettingsService::class)->economySpeed());
        $duration = $object instanceof LifeformTechObject
            ? (int) floor($object->duration_base * $object->duration_factor / $universeSpeed)
            : 0;

        if ($slotIndex !== null) {
            $info = $lifeformService->getTechSlotInfo($planet, $slotIndex);
            $currentLevel = $info['level'];
            $isUnlocked = $lifeformService->isSlotUnlocked($planet, $slotIndex);
            $price = $lifeformService->getTechPrice($planet, $slotIndex);
            $canAfford = $isUnlocked && $planetService->hasResources($price);
            $duration = $lifeformService->getTechDuration($planet, $slotIndex, $universeSpeed);
        }

        $nextLevel = $currentLevel + 1;
        $threshold = $slotIndex !== null ? LifeformService::TECH_SLOT_THRESHOLDS[$slotIndex] : null;

        $viewHtml = view('ingame.lifeforms.ajax.research_details', [
            'object' => $object,
            'slot_index' => $slotIndex,
            'current_level' => $currentLevel,
            'next_level' => $nextLevel,
            'title' => $object->title,
            'description' => $object->description,
            'price' => $price,
            'planet' => $planetService,
            'can_afford' => $canAfford,
            'is_unlocked' => $isUnlocked,
            'has_requirements' => count($object->requirements) > 0,
            'required_population' => $threshold['req'] ?? 0,
            'required_tier' => $threshold['tier'] ?? 1,
            'current_population' => (int) ($lifeformService->getLifeform($planet)->population ?? 0),
            'production_time' => AppUtil::formatTimeDuration($duration),
            'production_datetime' => AppUtil::formatDateTimeDuration($duration),
            'page_to_reload' => route('lifeforms.research'),
        ])->render();

        return response()->json([
            'target' => 'technologydetails',
            'content' => [
                'technologydetails' => $viewHtml,
            ],
            'files' => [
                'js' => [],
                'css' => [],
            ],
            'newAjaxToken' => csrf_token(),
            'page' => [
                'stateObj' => [],
                'title' => 'OGameX',
                'url' => route('lifeforms.research'),
            ],
            'serverTime' => time(),
        ]);
    }

    /**
     * Upgrades a lifeform technology in a slot on the current planet.
     *
     * @param Request $request
     * @param PlayerService $player
     * @param LifeformService $lifeformService
     * @return JsonResponse|RedirectResponse
     */
    public function upgradeTech(Request $request, PlayerService $player, LifeformService $lifeformService): JsonResponse|RedirectResponse
    {
        $slotIndex = (int) $request->input('slot_index');
        $planetService = $player->planets->current();
        /** @var Planet $planet */
        $planet = $planetService->getPlanet();

        if (!$slotIndex && $request->filled('technologyId')) {
            $techId = (int) $request->input('technologyId');
            for ($s = 1; $s <= 18; $s++) {
                $info = $lifeformService->getTechSlotInfo($planet, $s);
                if ((int)$info['tech_id'] === $techId) {
                    $slotIndex = $s;
                    break;
                }
            }
        }

        $amount = max(1, min(5, (int) $request->input('amount', 1)));
        $upgradedCount = 0;
        $lastError = null;

        for ($i = 0; $i < $amount; $i++) {
            if (!$slotIndex || !$lifeformService->isSlotUnlocked($planet, $slotIndex)) {
                $lastError = __('Technology slot is locked.');
                break;
            }

            $price = $lifeformService->getTechPrice($planet, $slotIndex);
            if (!$planetService->hasResources($price)) {
                $lastError = __('Not enough resources.');
                break;
            }

            $planetService->deductResources($price, true);
            $lifeformService->upgradeTech($planet, $slotIndex);
            $lifeformObj = $lifeformService->getLifeform($planet);
            if ($lifeformObj->lifeform_type !== LifeformType::NONE) {
                $xpGain = (int) floor(($price->metal->get() + $price->crystal->get() + $price->deuterium->get()) / 100);
                if ($xpGain > 0) {
                    $lifeformService->addRaceXp($player->getUser(), $lifeformObj->lifeform_type, $xpGain);
                }
            }
            $upgradedCount++;
        }

        if ($upgradedCount === 0 && $lastError !== null) {
            if ($request->wantsJson() || $request->ajax()) {
                return response()->json([
                    'status' => 'failure',
                    'success' => false,
                    'message' => $lastError,
                    'newAjaxToken' => csrf_token(),
                    'errors' => [['message' => $lastError]],
                ], 400);
            }
            return redirect()->back()->with('error', $lastError);
        }

        $info = $lifeformService->getTechSlotInfo($planet, $slotIndex);

        if ($request->wantsJson() || $request->ajax()) {
            return response()->json([
                'status' => 'success',
                'success' => true,
                'message' => __('t_ingame.buildings.building_started'),
                'newAjaxToken' => csrf_token(),
                'slot' => $slotIndex,
                'tech_id' => $info['tech_id'],
                'level' => $info['level'],
            ]);
        }

        return redirect()->back()->with('success', __('Technology upgraded successfully!'));
    }

    /**
     * Chooses or changes the lifeform species on this planet.
     *
     * @param Request $request
     * @param PlayerService $player
     * @param LifeformService $lifeformService
     * @return RedirectResponse
     */
    public function chooseRace(Request $request, PlayerService $player, LifeformService $lifeformService): RedirectResponse
    {
        $typeInt = (int) $request->input('species');
        $species = LifeformType::tryFrom($typeInt) ?? LifeformType::NONE;
        $planetService = $player->planets->current();
        /** @var Planet $planet */
        $planet = $planetService->getPlanet();

        $lifeformService->chooseSpecies($planet, $species);

        return redirect()->route('lifeforms.index')->with('success', __('Lifeform species updated!'));
    }

    /**
     * Reroll technology on a slot randomly across discovered species.
     *
     * @param Request $request
     * @param PlayerService $player
     * @param LifeformService $lifeformService
     * @return JsonResponse
     */
    public function rerollRandom(Request $request, PlayerService $player, LifeformService $lifeformService): JsonResponse
    {
        $slotIndex = (int) $request->input('slot_index');
        $planet = $player->planets->current()->getPlanet();

        try {
            $newTechId = $lifeformService->rerollTechRandom($planet, $slotIndex);
            $techObject = ObjectService::getObjectById($newTechId);

            return response()->json([
                'success' => true,
                'tech_id' => $newTechId,
                'name' => $techObject->title,
                'message' => __('Technology rerolled successfully!'),
            ]);
        } catch (Exception $e) {
            return response()->json(['success' => false, 'error' => $e->getMessage()], 400);
        }
    }

    /**
     * Swap technology on a slot with targeted choice using artifacts.
     *
     * @param Request $request
     * @param PlayerService $player
     * @param LifeformService $lifeformService
     * @return JsonResponse
     */
    public function swapArtifacts(Request $request, PlayerService $player, LifeformService $lifeformService): JsonResponse
    {
        $slotIndex = (int) $request->input('slot_index');
        $techId = (int) $request->input('tech_id');
        $planet = $player->planets->current()->getPlanet();

        try {
            $lifeformService->swapTechWithArtifacts($planet, $slotIndex, $techId);
            $techObject = ObjectService::getObjectById($techId);

            return response()->json([
                'success' => true,
                'tech_id' => $techId,
                'name' => $techObject->title,
                'artifacts' => $player->getUser()->artifacts,
                'message' => __('Technology chosen with artifacts!'),
            ]);
        } catch (Exception $e) {
            return response()->json(['success' => false, 'error' => $e->getMessage()], 400);
        }
    }

    /**
     * Reset all lifeform tech levels in a tier for the current planet.
     *
     * @param Request $request
     * @param PlayerService $player
     * @param LifeformService $lifeformService
     * @return JsonResponse
     */
    public function resetTier(Request $request, PlayerService $player, LifeformService $lifeformService): JsonResponse
    {
        $tier = (int) $request->input('tier');
        $planet = $player->planets->current()->getPlanet();

        try {
            $resetLevels = $lifeformService->resetTier($planet, $tier);

            return response()->json([
                'success' => true,
                'tier' => $tier,
                'levels_reset' => $resetLevels,
                'message' => __('t_lifeforms.tier_research_reset', ['tier' => $tier]),
                'newAjaxToken' => csrf_token(),
            ]);
        } catch (Exception $e) {
            return response()->json([
                'success' => false,
                'error' => $e->getMessage(),
                'newAjaxToken' => csrf_token(),
            ], 400);
        }
    }

    /**
     * Shows the Lifeform Bonuses overview.
     *
     * @param Request $request
     * @param PlayerService $player
     * @param LifeformService $lifeformService
     * @return View
     */
    public function bonuses(Request $request, PlayerService $player, LifeformService $lifeformService): View
    {
        $this->setBodyId('lifeform_bonuses');
        $planetService = $player->planets->current();
        /** @var Planet $planet */
        $planet = $planetService->getPlanet();

        $lifeformService->updateLifeformState($planet);
        $lifeform = $lifeformService->getLifeform($planet);
        $planetBonuses = $lifeformService->getPlanetBonuses($planet);
        $empireBonuses = $lifeformService->getEmpireBonuses($player->getUser());

        return view('ingame.lifeforms.bonuses', [
            'planet' => $planetService,
            'lifeform' => $lifeform,
            'planetBonuses' => $planetBonuses,
            'empireBonuses' => $empireBonuses,
        ]);
    }
}
