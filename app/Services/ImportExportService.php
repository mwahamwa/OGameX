<?php

namespace OGame\Services;

use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use OGame\Models\ImportExport;
use OGame\Models\Resources;
use OGame\Models\UserItem;

class ImportExportService
{
    public const MAX_REROLLS = 2;
    public const REROLL_COST_1 = 500;
    public const REROLL_COST_2 = 1000;

    public function __construct(
        protected ItemService $itemService,
        protected DarkMatterService $darkMatterService,
        protected SettingsService $settingsService
    ) {
    }

    /**
     * Get or initialize today's daily crate for the player.
     *
     * @param PlayerService $player
     * @return ImportExport
     */
    public function getDailyCrate(PlayerService $player): ImportExport
    {
        $today = Date::today()->toDateString();
        $user = $player->getUser();

        $crate = ImportExport::where('user_id', $user->id)
            ->where('date', $today)
            ->first();

        if ($crate === null) {
            $crate = $this->generateDailyCrate($player);
        }

        return $crate;
    }

    /**
     * Generate today's daily crate with costs based on universe economy speed.
     *
     * @param PlayerService $player
     * @return ImportExport
     */
    public function generateDailyCrate(PlayerService $player): ImportExport
    {
        $today = Date::today()->toDateString();
        $user = $player->getUser();
        $item = $this->itemService->getRandomItem();

        $economySpeed = (int)$this->settingsService->get('economy_speed', 1);
        $economySpeed = max(1, $economySpeed);

        // Standard base cost scaled with economy speed
        $baseMetal = 100000 * $economySpeed;
        $baseCrystal = 50000 * $economySpeed;
        $baseDeut = 25000 * $economySpeed;

        return ImportExport::create([
            'user_id' => $user->id,
            'date' => $today,
            'item_ref' => $item['ref'],
            'item_type' => $item['name_key'],
            'tier' => $item['tier_key'],
            'cost_metal' => $baseMetal,
            'cost_crystal' => $baseCrystal,
            'cost_deuterium' => $baseDeut,
            'is_bought' => false,
            'reroll_count' => 0,
        ]);
    }

    /**
     * Buy the daily container using planet resources.
     *
     * @param PlayerService $player
     * @return array{success: bool, message: string, item?: array<string, mixed>|null}
     */
    public function buyDailyCrate(PlayerService $player): array
    {
        $crate = $this->getDailyCrate($player);

        if ($crate->is_bought) {
            return [
                'success' => false,
                'message' => __('t_merchant.crate_already_bought'),
            ];
        }

        $planet = $player->planets->current();
        $planetResources = $planet->getResources();

        if (
            $planetResources->metal->get() < $crate->cost_metal ||
            $planetResources->crystal->get() < $crate->cost_crystal ||
            $planetResources->deuterium->get() < $crate->cost_deuterium
        ) {
            return [
                'success' => false,
                'message' => __('t_merchant.not_enough_resources'),
            ];
        }

        return DB::transaction(function () use ($player, $planet, $crate) {
            // Deduct resources
            $planet->deductResources(new Resources($crate->cost_metal, $crate->cost_crystal, $crate->cost_deuterium, 0));

            // Mark crate bought
            $crate->is_bought = true;
            $crate->save();

            // Grant item into inventory
            $user = $player->getUser();
            $this->itemService->addItemToUser($user->id, $crate->item_ref, 1);

            $itemInfo = $this->itemService->getItemByRef($crate->item_ref);

            return [
                'success' => true,
                'message' => __('t_merchant.crate_bought_success'),
                'item' => $itemInfo,
            ];
        });
    }

    /**
     * Reroll / exchange the item in the daily container for Dark Matter.
     *
     * @param PlayerService $player
     * @return array{success: bool, message: string, item?: array<string, mixed>|null}
     */
    public function rerollDailyCrate(PlayerService $player): array
    {
        $crate = $this->getDailyCrate($player);

        if (!$crate->is_bought) {
            return [
                'success' => false,
                'message' => __('t_merchant.buy_crate_first'),
            ];
        }

        if ($crate->reroll_count >= self::MAX_REROLLS) {
            return [
                'success' => false,
                'message' => __('t_merchant.max_rerolls_reached'),
            ];
        }

        $cost = ($crate->reroll_count === 0) ? self::REROLL_COST_1 : self::REROLL_COST_2;
        $user = $player->getUser();

        if ($user->dark_matter < $cost) {
            return [
                'success' => false,
                'message' => __('t_merchant.error.trade.insufficient_dark_matter', ['cost' => number_format($cost, 0, ',', '.')]),
            ];
        }

        return DB::transaction(function () use ($user, $crate, $cost) {
            // Debit DM
            $this->darkMatterService->debit($user, $cost, 'import_export_reroll', 'Import/Export item exchange');

            // Deduct previous item from inventory
            $previousUserItem = UserItem::where('user_id', $user->id)
                ->where('item_ref', $crate->item_ref)
                ->where('amount', '>', 0)
                ->first();

            if ($previousUserItem !== null) {
                $previousUserItem->amount -= 1;
                $previousUserItem->save();
            }

            // Draw new item (different from current one)
            $newItem = $this->itemService->getRandomItem();
            while ($newItem['ref'] === $crate->item_ref) {
                $newItem = $this->itemService->getRandomItem();
            }

            // Update crate
            $crate->item_ref = $newItem['ref'];
            $crate->item_type = $newItem['name_key'];
            $crate->tier = $newItem['tier_key'];
            $crate->reroll_count += 1;
            $crate->save();

            // Grant new item to inventory
            $this->itemService->addItemToUser($user->id, $newItem['ref'], 1);

            return [
                'success' => true,
                'message' => __('t_merchant.item_rerolled_success'),
                'item' => $newItem,
            ];
        });
    }

    /**
     * Get the next reroll cost.
     *
     * @param ImportExport $crate
     * @return int
     */
    public function getNextRerollCost(ImportExport $crate): int
    {
        if ($crate->reroll_count === 0) {
            return self::REROLL_COST_1;
        }
        return self::REROLL_COST_2;
    }
}
