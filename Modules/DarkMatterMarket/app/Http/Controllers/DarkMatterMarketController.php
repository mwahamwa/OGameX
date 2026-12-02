<?php

namespace Modules\DarkMatterMarket\Http\Controllers;

use Exception;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Modules\DarkMatterMarket\Services\DarkMatterMarketService;
use OGame\Http\Controllers\OGameController;
use OGame\Models\Resources;
use OGame\Services\DarkMatterService;
use OGame\Services\PlayerService;
use OGame\Services\SettingsService;

class DarkMatterMarketController extends OGameController
{
    public function index(
        PlayerService $player,
        SettingsService $settingsService,
        DarkMatterMarketService $marketService
    ): View {
        $this->setBodyId('darkmatter');
        $economySpeed = max(1, $settingsService->economySpeed());
        $planet = $player->planets->current();

        return view('darkmattermarket::index', [
            'darkMatter' => $player->getDarkMatter(),
            'economySpeed' => $economySpeed,
            'planetResources' => $planet->getResources(),
            'packs' => $marketService->buildPacks($economySpeed),
        ]);
    }

    public function buyDarkMatterPack(
        Request $request,
        PlayerService $player,
        DarkMatterService $darkMatterService,
        SettingsService $settingsService,
        DarkMatterMarketService $marketService
    ): RedirectResponse|JsonResponse {
        $request->validate([
            'pack' => 'required|string|in:discovery,staff,expert,supreme',
            'resource_type' => 'required|string|in:metal,crystal,deuterium,mix',
        ]);

        $packKey = (string) $request->input('pack');
        $resourceType = (string) $request->input('resource_type');
        $packData = DarkMatterMarketService::DM_PACKS[$packKey] ?? null;

        if ($packData === null) {
            $error = __('t_ingame.premium.error_invalid_pack');

            return ($request->wantsJson() || $request->ajax())
                ? response()->json(['status' => 'error', 'message' => $error], 400)
                : redirect()->back()->with('error', $error);
        }

        $dmAmount = $packData['dark_matter'];
        $economySpeed = max(1, $settingsService->economySpeed());
        $cost = $marketService->calculateResourceCost($dmAmount, $resourceType, $economySpeed);
        $planet = $player->planets->current();
        $resourcesRequired = new Resources($cost['metal'], $cost['crystal'], $cost['deuterium'], 0);

        if (!$planet->hasResources($resourcesRequired)) {
            $error = __('t_ingame.premium.error_insufficient_resources');

            return ($request->wantsJson() || $request->ajax())
                ? response()->json(['status' => 'error', 'message' => $error], 400)
                : redirect()->back()->with('error', $error);
        }

        try {
            $marketService->creditPackPurchase($player, $planet, $darkMatterService, $packKey, $resourceType, $dmAmount, $resourcesRequired);
        } catch (Exception $e) {
            return ($request->wantsJson() || $request->ajax())
                ? response()->json(['status' => 'error', 'message' => $e->getMessage()], 400)
                : redirect()->back()->with('error', $e->getMessage());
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

    public function convertDarkMatter(
        Request $request,
        PlayerService $player,
        DarkMatterService $darkMatterService,
        SettingsService $settingsService,
        DarkMatterMarketService $marketService
    ): RedirectResponse|JsonResponse {
        $request->validate([
            'metal' => 'nullable|integer|min:0',
            'crystal' => 'nullable|integer|min:0',
            'deuterium' => 'nullable|integer|min:0',
        ]);

        $metal = max(0, (int) $request->input('metal', 0));
        $crystal = max(0, (int) $request->input('crystal', 0));
        $deuterium = max(0, (int) $request->input('deuterium', 0));

        if ($metal === 0 && $crystal === 0 && $deuterium === 0) {
            $error = __('t_ingame.premium.error_zero_conversion');

            return ($request->wantsJson() || $request->ajax())
                ? response()->json(['status' => 'error', 'message' => $error], 400)
                : redirect()->back()->with('error', $error);
        }

        $planet = $player->planets->current();
        $resourcesToDeduct = new Resources($metal, $crystal, $deuterium, 0);
        if (!$planet->hasResources($resourcesToDeduct)) {
            $error = __('t_ingame.premium.error_insufficient_resources');

            return ($request->wantsJson() || $request->ajax())
                ? response()->json(['status' => 'error', 'message' => $error], 400)
                : redirect()->back()->with('error', $error);
        }

        $economySpeed = max(1, $settingsService->economySpeed());
        $dmAmount = (int) floor(($metal / 100 + $crystal / 50 + $deuterium / 25) / $economySpeed);

        if ($dmAmount < 10) {
            $error = __('t_ingame.premium.error_min_conversion', ['min' => 10]);

            return ($request->wantsJson() || $request->ajax())
                ? response()->json(['status' => 'error', 'message' => $error], 400)
                : redirect()->back()->with('error', $error);
        }

        try {
            $marketService->convertResourcesToDarkMatter($player, $planet, $darkMatterService, $resourcesToDeduct, $dmAmount);
        } catch (Exception $e) {
            return ($request->wantsJson() || $request->ajax())
                ? response()->json(['status' => 'error', 'message' => $e->getMessage()], 400)
                : redirect()->back()->with('error', $e->getMessage());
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
