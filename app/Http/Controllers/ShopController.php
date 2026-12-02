<?php

namespace OGame\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use OGame\Services\ItemService;
use OGame\Services\PlayerService;
use OGame\Services\SettingsService;

class ShopController extends OGameController
{
    /**
     * Shows the shop index page
     *
     * @param PlayerService $player
     * @param ItemService $itemService
     * @param SettingsService $settingsService
     * @return View
     */
    public function index(PlayerService $player, ItemService $itemService, SettingsService $settingsService): View
    {
        $this->setBodyId('shop');
        $economySpeed = max(1, $settingsService->economySpeed());

        $shopItems = [];
        foreach ($itemService->getCatalog() as $item) {
            $price = $itemService->getItemPrice($item, $economySpeed);
            $shopItems[] = array_merge($item, [
                'title' => $itemService->getItemTitle($item),
                'description' => $itemService->getItemDescription($item),
                'effect' => $itemService->getItemEffect($item),
                'image_url' => $itemService->getItemImageUrl($item),
                'price' => $price,
                'price_label' => number_format($price, 0, ',', '.'),
            ]);
        }

        $inventoryItems = [];
        foreach ($itemService->getUserInventory($player->getId()) as $invItem) {
            $inventoryItems[] = array_merge($invItem, [
                'title' => $itemService->getItemTitle($invItem),
                'description' => $itemService->getItemDescription($invItem),
                'effect' => $itemService->getItemEffect($invItem),
                'image_url' => $itemService->getItemImageUrl($invItem),
            ]);
        }

        return view('ingame.shop.index', [
            'shopItems' => $shopItems,
            'inventoryItems' => $inventoryItems,
            'darkMatter' => $player->getDarkMatter(),
            'economySpeed' => $economySpeed,
        ]);
    }

    /**
     * Buy an item from the shop using Dark Matter.
     *
     * @param Request $request
     * @param PlayerService $player
     * @param ItemService $itemService
     * @param SettingsService $settingsService
     * @return JsonResponse
     */
    public function buy(Request $request, PlayerService $player, ItemService $itemService, SettingsService $settingsService): JsonResponse
    {
        $itemRef = (string)$request->input('item_ref');
        $economySpeed = max(1, $settingsService->economySpeed());
        $result = $itemService->buyItem($player, $itemRef, $economySpeed);

        return response()->json($result, $result['success'] ? 200 : 400);
    }

    /**
     * Activate a booster item from inventory on the current planet.
     *
     * @param Request $request
     * @param PlayerService $player
     * @param ItemService $itemService
     * @return JsonResponse
     */
    public function activate(Request $request, PlayerService $player, ItemService $itemService): JsonResponse
    {
        $itemRef = (string)$request->input('item_ref');
        $planet = $player->planets->current();
        $result = $itemService->activateItem($player, $planet, $itemRef);

        return response()->json($result, $result['success'] ? 200 : 400);
    }
}
