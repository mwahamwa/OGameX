<?php

namespace OGame\Http\Controllers;

use Exception;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Date;
use Illuminate\View\View;
use Modules\DarkMatterMarket\Services\DarkMatterMarketService;
use OGame\Enums\DarkMatterTransactionType;
use OGame\Models\Resources;
use OGame\Services\DarkMatterService;
use OGame\Services\PlayerService;
use OGame\Services\SettingsService;

class PremiumController extends OGameController
{
    /**
     * Officers data configuration.
     *
     * @var array<string, array<string, mixed>>
     */
    protected array $officers = [
        'commander' => [
            'ref' => 2,
            'machine_name' => 'commander',
            'title_key' => 't_ingame.premium.info_commander',
            'costs' => [
                7 => 10000,
                90 => 100000,
            ],
            'benefits' => [
                't_ingame.premium.hire_commander_tooltip',
            ],
            'description_key' => 't_ingame.premium.intro_text',
        ],
        'admiral' => [
            'ref' => 3,
            'machine_name' => 'admiral',
            'title_key' => 't_ingame.premium.info_admiral',
            'costs' => [
                7 => 5000,
                90 => 50000,
            ],
            'benefits' => [
                't_ingame.premium.hire_admiral_tooltip',
            ],
            'description_key' => 't_ingame.premium.intro_text',
        ],
        'engineer' => [
            'ref' => 4,
            'machine_name' => 'engineer',
            'title_key' => 't_ingame.premium.info_engineer',
            'costs' => [
                7 => 5000,
                90 => 50000,
            ],
            'benefits' => [
                't_ingame.premium.hire_engineer_tooltip',
            ],
            'description_key' => 't_ingame.premium.intro_text',
        ],
        'geologist' => [
            'ref' => 5,
            'machine_name' => 'geologist',
            'title_key' => 't_ingame.premium.info_geologist',
            'costs' => [
                7 => 12500,
                90 => 125000,
            ],
            'benefits' => [
                't_ingame.premium.hire_geologist_tooltip',
            ],
            'description_key' => 't_ingame.premium.intro_text',
        ],
        'technocrat' => [
            'ref' => 6,
            'machine_name' => 'technocrat',
            'title_key' => 't_ingame.premium.info_technocrat',
            'costs' => [
                7 => 10000,
                90 => 100000,
            ],
            'benefits' => [
                't_ingame.premium.hire_technocrat_tooltip',
            ],
            'description_key' => 't_ingame.premium.intro_text',
        ],
        'commanding_staff' => [
            'ref' => 12,
            'machine_name' => 'allOfficers',
            'title_key' => 't_ingame.premium.info_commanding_staff',
            'costs' => [
                7 => 42500,
                90 => 425000,
            ],
            'benefits' => [
                't_ingame.premium.benefit_fleet_slots',
                't_ingame.premium.benefit_energy',
                't_ingame.premium.benefit_mines',
                't_ingame.premium.benefit_espionage',
            ],
            'description_key' => 't_ingame.premium.intro_text',
        ],
    ];

    /**
     * Map of numeric ref IDs to officer machine names.
     *
     * @var array<int, string>
     */
    protected array $refMap = [
        1 => 'dark_matter',
        2 => 'commander',
        3 => 'admiral',
        4 => 'engineer',
        5 => 'geologist',
        6 => 'technocrat',
        12 => 'commanding_staff',
    ];

    /**
     * Dark Matter resource packs.
     *
     * @var array<string, array{name_key: string, dark_matter: int}>
     */
    protected array $dmPacks = [
        'discovery' => [
            'name_key' => 't_ingame.premium.pack_discovery',
            'dark_matter' => 10000,
        ],
        'staff' => [
            'name_key' => 't_ingame.premium.pack_staff',
            'dark_matter' => 42500,
        ],
        'expert' => [
            'name_key' => 't_ingame.premium.pack_expert',
            'dark_matter' => 100000,
        ],
        'supreme' => [
            'name_key' => 't_ingame.premium.pack_supreme',
            'dark_matter' => 425000,
        ],
    ];

    /**
     * Calculate resource cost for a given Dark Matter amount and payment mode.
     *
     * @param int $darkMatter
     * @param string $paymentMode 'metal', 'crystal', 'deuterium', 'mix'
     * @param int $economySpeed
     * @return array{metal: int, crystal: int, deuterium: int}
     */
    public function calculateResourceCost(int $darkMatter, string $paymentMode, int $economySpeed): array
    {
        $economySpeed = max(1, $economySpeed);

        return match ($paymentMode) {
            'metal' => [
                'metal' => $darkMatter * 100 * $economySpeed,
                'crystal' => 0,
                'deuterium' => 0,
            ],
            'crystal' => [
                'metal' => 0,
                'crystal' => $darkMatter * 50 * $economySpeed,
                'deuterium' => 0,
            ],
            'deuterium' => [
                'metal' => 0,
                'crystal' => 0,
                'deuterium' => $darkMatter * 25 * $economySpeed,
            ],
            'mix' => [
                'metal' => (int)ceil(($darkMatter * 100 / 3) * $economySpeed),
                'crystal' => (int)ceil(($darkMatter * 50 / 3) * $economySpeed),
                'deuterium' => (int)ceil(($darkMatter * 25 / 3) * $economySpeed),
            ],
            default => [
                'metal' => $darkMatter * 100 * $economySpeed,
                'crystal' => 0,
                'deuterium' => 0,
            ],
        };
    }

    /**
     * Show the premium officers page.
     *
     * @param Request $request
     * @param PlayerService $player
     * @return View
     */
    public function index(Request $request, PlayerService $player): View
    {
        $this->setBodyId('premium');
        $user = $player->getUser();

        $hasCommander = $user->hasCommander();
        $hasAdmiral = $user->hasAdmiral();
        $hasEngineer = $user->hasEngineer();
        $hasGeologist = $user->hasGeologist();
        $hasTechnocrat = $user->hasTechnocrat();
        $hasStaff = $user->hasCommandStaff();

        $activeCount = ($hasCommander ? 1 : 0)
            + ($hasAdmiral ? 1 : 0)
            + ($hasEngineer ? 1 : 0)
            + ($hasGeologist ? 1 : 0)
            + ($hasTechnocrat ? 1 : 0);

        return view('ingame.premium.index', [
            'hasCommander' => $hasCommander,
            'hasAdmiral' => $hasAdmiral,
            'hasEngineer' => $hasEngineer,
            'hasGeologist' => $hasGeologist,
            'hasTechnocrat' => $hasTechnocrat,
            'hasStaff' => $hasStaff,
            'activeCount' => $activeCount,
            'darkMatter' => $player->getDarkMatter(),
            'openDetail' => $request->query('openDetail'),
        ]);
    }

    /**
     * AJAX endpoint for officer and dark matter detail screens.
     *
     * @param Request $request
     * @param PlayerService $player
     * @param SettingsService $settingsService
     * @return View|JsonResponse
     */
    public function ajax(Request $request, PlayerService $player, SettingsService $settingsService): View|JsonResponse
    {
        $type = $request->input('type');
        $refId = is_numeric($type) ? (int)$type : null;
        $officerKey = $refId !== null ? ($this->refMap[$refId] ?? null) : (string)$type;

        if ($officerKey === null) {
            return response()->json(['error' => __('t_ingame.premium.invalid_officer_type')], 400);
        }

        $user = $player->getUser();

        if ($officerKey === 'dark_matter') {
            $economySpeed = max(1, $settingsService->economySpeed());
            $planet = $player->planets->current();
            $planetResources = $planet->getResources();

            $packs = app()->bound(DarkMatterMarketService::class)
                ? app(DarkMatterMarketService::class)->buildPacks($economySpeed)
                : [];

            return view('ingame.premium.detail-darkmatter', [
                'darkMatter' => $player->getDarkMatter(),
                'economySpeed' => $economySpeed,
                'planetResources' => $planetResources,
                'packs' => $packs,
            ]);
        }

        $officerData = $this->officers[$officerKey] ?? null;
        if ($officerData === null) {
            return response()->json(['error' => __('t_ingame.premium.officer_not_found')], 404);
        }

        $isActive = false;
        $expireDate = null;
        $isStaff = $officerKey === 'commanding_staff';

        if ($isStaff) {
            $isActive = $user->hasCommandStaff();
        } else {
            $isActive = $user->hasOfficer($officerKey);
            $col = 'officer_' . $officerKey . '_until';
            $expireDate = $user->{$col};
        }

        return view('ingame.premium.detail', [
            'officerKey' => $officerKey,
            'officer' => $officerData,
            'isActive' => $isActive,
            'expireDate' => $expireDate,
            'isStaff' => $isStaff,
            'darkMatter' => $player->getDarkMatter(),
        ]);
    }

    /**
     * Hire or extend an individual officer.
     *
     * @param Request $request
     * @param PlayerService $player
     * @param DarkMatterService $darkMatterService
     * @return RedirectResponse|JsonResponse
     */
    public function hire(Request $request, PlayerService $player, DarkMatterService $darkMatterService): RedirectResponse|JsonResponse
    {
        $request->validate([
            'officer' => 'required|string|in:commander,admiral,engineer,geologist,technocrat',
            'days' => 'nullable|integer|in:7,90',
        ]);

        $officerKey = (string)$request->input('officer');
        $days = (int)($request->input('days', 7));
        if ($days !== 7 && $days !== 90) {
            $days = 7;
        }

        $officerData = $this->officers[$officerKey] ?? null;
        if ($officerData === null) {
            if ($request->wantsJson() || $request->ajax()) {
                return response()->json(['status' => 'error', 'message' => __('t_ingame.premium.invalid_officer')], 400);
            }
            return redirect()->back()->with('error', __('t_ingame.premium.invalid_officer'));
        }

        $cost = $officerData['costs'][$days] ?? 10000;
        $user = $player->getUser();

        try {
            $darkMatterService->debit(
                $user,
                $cost,
                DarkMatterTransactionType::COMMANDING_STAFF->value,
                "Recruited officer {$officerKey} for {$days} days"
            );
        } catch (Exception $e) {
            if ($request->wantsJson() || $request->ajax()) {
                return response()->json(['status' => 'error', 'message' => $e->getMessage()], 400);
            }
            return redirect()->back()->with('error', $e->getMessage());
        }

        // Calculate new expiration
        $col = 'officer_' . $officerKey . '_until';
        $currentExpire = $user->{$col};
        if ($currentExpire && $currentExpire->isFuture()) {
            $newExpire = $currentExpire->addDays($days);
        } else {
            $newExpire = Date::now()->addDays($days);
        }

        $user->{$col} = $newExpire;
        $user->save();

        $officerTitle = __($officerData['title_key']);
        $msg = "Officer {$officerTitle} recruited successfully for {$days} days!";

        if ($request->wantsJson() || $request->ajax()) {
            return response()->json([
                'status' => 'success',
                'message' => $msg,
                'dark_matter' => $user->dark_matter,
                'expires_at' => $newExpire->toIso8601String(),
            ]);
        }

        return redirect()->route('premium.index')->with('status', $msg);
    }

    /**
     * Hire or extend the complete Commanding Staff (all 5 officers).
     *
     * @param Request $request
     * @param PlayerService $player
     * @param DarkMatterService $darkMatterService
     * @return RedirectResponse|JsonResponse
     */
    public function hirePack(Request $request, PlayerService $player, DarkMatterService $darkMatterService): RedirectResponse|JsonResponse
    {
        $request->validate([
            'days' => 'nullable|integer|in:7,90',
        ]);

        $days = (int)($request->input('days', 7));
        if ($days !== 7 && $days !== 90) {
            $days = 7;
        }

        $staffData = $this->officers['commanding_staff'];
        $cost = $staffData['costs'][$days] ?? 42500;
        $user = $player->getUser();

        try {
            $darkMatterService->debit(
                $user,
                $cost,
                DarkMatterTransactionType::COMMANDING_STAFF->value,
                "Recruited Commanding Staff for {$days} days"
            );
        } catch (Exception $e) {
            if ($request->wantsJson() || $request->ajax()) {
                return response()->json(['status' => 'error', 'message' => $e->getMessage()], 400);
            }
            return redirect()->back()->with('error', $e->getMessage());
        }

        $officers = ['commander', 'admiral', 'engineer', 'geologist', 'technocrat'];
        foreach ($officers as $officerKey) {
            $col = 'officer_' . $officerKey . '_until';
            $currentExpire = $user->{$col};
            if ($currentExpire && $currentExpire->isFuture()) {
                $newExpire = $currentExpire->addDays($days);
            } else {
                $newExpire = Date::now()->addDays($days);
            }
            $user->{$col} = $newExpire;
        }
        $user->save();

        $msg = "Commanding Staff recruited successfully for {$days} days!";

        if ($request->wantsJson() || $request->ajax()) {
            return response()->json([
                'status' => 'success',
                'message' => $msg,
                'dark_matter' => $user->dark_matter,
            ]);
        }

        return redirect()->route('premium.index')->with('status', $msg);
    }

    /**
     * Purchase a predefined Dark Matter pack with in-game planet resources.
     *
     * @param Request $request
     * @param PlayerService $player
     * @param DarkMatterService $darkMatterService
     * @param SettingsService $settingsService
     * @return RedirectResponse|JsonResponse
     */
    public function buyDarkMatterPack(
        Request $request,
        PlayerService $player,
        DarkMatterService $darkMatterService,
        SettingsService $settingsService
    ): RedirectResponse|JsonResponse {
        $request->validate([
            'pack' => 'required|string|in:discovery,staff,expert,supreme',
            'resource_type' => 'required|string|in:metal,crystal,deuterium,mix',
        ]);

        $packKey = (string)$request->input('pack');
        $resourceType = (string)$request->input('resource_type');
        $packData = $this->dmPacks[$packKey] ?? null;

        if ($packData === null) {
            $error = __('t_ingame.premium.error_invalid_pack');
            if ($request->wantsJson() || $request->ajax()) {
                return response()->json(['status' => 'error', 'message' => $error], 400);
            }
            return redirect()->back()->with('error', $error);
        }

        $planet = $player->planets->current();
        $economySpeed = max(1, $settingsService->economySpeed());
        $dmAmount = $packData['dark_matter'];
        $cost = $this->calculateResourceCost($dmAmount, $resourceType, $economySpeed);
        $resourcesRequired = new Resources($cost['metal'], $cost['crystal'], $cost['deuterium'], 0);

        if (!$planet->hasResources($resourcesRequired)) {
            $error = __('t_ingame.premium.error_insufficient_resources');
            if ($request->wantsJson() || $request->ajax()) {
                return response()->json(['status' => 'error', 'message' => $error], 400);
            }
            return redirect()->back()->with('error', $error);
        }

        try {
            $planet->deductResources($resourcesRequired, true);
            $darkMatterService->credit(
                $player->getUser(),
                $dmAmount,
                DarkMatterTransactionType::RESOURCE_PURCHASE->value,
                "Purchased {$dmAmount} Dark Matter pack ({$packKey}) with {$resourceType} on planet {$planet->getPlanetId()}"
            );
        } catch (Exception $e) {
            if ($request->wantsJson() || $request->ajax()) {
                return response()->json(['status' => 'error', 'message' => $e->getMessage()], 400);
            }
            return redirect()->back()->with('error', $e->getMessage());
        }

        $msg = __('t_ingame.premium.pack_purchased_success', ['amount' => number_format($dmAmount, 0, ',', '.')]);

        if ($request->wantsJson() || $request->ajax()) {
            return response()->json([
                'status' => 'success',
                'message' => $msg,
                'dark_matter' => $player->getDarkMatter(),
            ]);
        }

        return redirect()->route('premium.index')->with('status', $msg);
    }

    /**
     * Custom Dark Matter conversion using planet resources.
     *
     * @param Request $request
     * @param PlayerService $player
     * @param DarkMatterService $darkMatterService
     * @param SettingsService $settingsService
     * @return RedirectResponse|JsonResponse
     */
    public function convertDarkMatter(
        Request $request,
        PlayerService $player,
        DarkMatterService $darkMatterService,
        SettingsService $settingsService
    ): RedirectResponse|JsonResponse {
        $request->validate([
            'metal' => 'nullable|integer|min:0',
            'crystal' => 'nullable|integer|min:0',
            'deuterium' => 'nullable|integer|min:0',
        ]);

        $metal = max(0, (int)$request->input('metal', 0));
        $crystal = max(0, (int)$request->input('crystal', 0));
        $deuterium = max(0, (int)$request->input('deuterium', 0));

        if ($metal === 0 && $crystal === 0 && $deuterium === 0) {
            $error = __('t_ingame.premium.error_zero_conversion');
            if ($request->wantsJson() || $request->ajax()) {
                return response()->json(['status' => 'error', 'message' => $error], 400);
            }
            return redirect()->back()->with('error', $error);
        }

        $planet = $player->planets->current();

        $resourcesToDeduct = new Resources($metal, $crystal, $deuterium, 0);
        if (!$planet->hasResources($resourcesToDeduct)) {
            $error = __('t_ingame.premium.error_insufficient_resources');
            if ($request->wantsJson() || $request->ajax()) {
                return response()->json(['status' => 'error', 'message' => $error], 400);
            }
            return redirect()->back()->with('error', $error);
        }

        $economySpeed = max(1, $settingsService->economySpeed());
        $dmAmount = (int)floor(($metal / 100 + $crystal / 50 + $deuterium / 25) / $economySpeed);

        if ($dmAmount < 10) {
            $error = __('t_ingame.premium.error_min_conversion', ['min' => 10]);
            if ($request->wantsJson() || $request->ajax()) {
                return response()->json(['status' => 'error', 'message' => $error], 400);
            }
            return redirect()->back()->with('error', $error);
        }

        try {
            $planet->deductResources($resourcesToDeduct, true);
            $darkMatterService->credit(
                $player->getUser(),
                $dmAmount,
                DarkMatterTransactionType::RESOURCE_PURCHASE->value,
                "Converted resources ({$metal} metal, {$crystal} crystal, {$deuterium} deut) to {$dmAmount} Dark Matter on planet {$planet->getPlanetId()}"
            );
        } catch (Exception $e) {
            if ($request->wantsJson() || $request->ajax()) {
                return response()->json(['status' => 'error', 'message' => $e->getMessage()], 400);
            }
            return redirect()->back()->with('error', $e->getMessage());
        }

        $msg = __('t_ingame.premium.conversion_success', ['amount' => number_format($dmAmount, 0, ',', '.')]);

        if ($request->wantsJson() || $request->ajax()) {
            return response()->json([
                'status' => 'success',
                'message' => $msg,
                'dark_matter' => $player->getDarkMatter(),
            ]);
        }

        return redirect()->route('premium.index')->with('status', $msg);
    }
}
