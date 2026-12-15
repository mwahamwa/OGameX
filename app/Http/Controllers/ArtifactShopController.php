<?php

namespace OGame\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;
use OGame\Models\User;
use OGame\Services\ItemService;
use OGame\Services\LifeformService;
use OGame\Services\PlayerService;
use RuntimeException;

class ArtifactShopController extends OGameController
{
    /**
     * Definition of the 8 reward tiers and their items in the Artifact Shop.
     */
    public const TIERS = [
        1 => [
            'name' => 'Rang 1',
            'cost' => 235,
            'standard' => [
                ['id' => 'kraken_platine_lf', 'item_ref' => 'item_d30adc014f454f6a_200', 'name' => 'KRAKEN en platine (formes de vie)', 'desc' => 'Le temps de construction des bâtiments en cours diminue de 1j.', 'amount' => 3, 'price' => 235, 'img' => '/img/icons/items/d30adc014f454f6af9e14240313969dd.webp'],
                ['id' => 'newtron_platine_lf', 'item_ref' => 'item_fe8319443e8bb6de_272', 'name' => 'NEWTRON en platine (formes de vie)', 'desc' => 'Le temps des recherches en cours diminue de 1j.', 'amount' => 3, 'price' => 235, 'img' => '/img/icons/items/fe8319443e8bb6de8c1d8bbeb4d7a445.webp'],
                ['id' => 'detroid_platine_lf', 'item_ref' => 'item_87fc3ea1fd093731_85', 'name' => 'DETROID en platine (chantier spatial méca)', 'desc' => 'Le temps de construction des ordres du chantier diminue de 1j.', 'amount' => 3, 'price' => 235, 'img' => '/img/icons/items/87fc3ea1fd093731279076027d029a3a.webp'],
            ],
            'bonus' => [
                'id' => 'metal_booster_platine',
                'item_ref' => 'item_d6139fe75fe33446_240',
                'name' => 'Boosteur de métal en platine',
                'desc' => '+40% de production dans les mines de métal d\'une planète.',
                'amount' => 2,
                'price' => 0,
                'img' => '/img/icons/items/f8edf5ac07208288baba1394cf0faa00.webp',
            ],
        ],
        2 => [
            'name' => 'Rang 2',
            'cost' => 470,
            'standard' => [
                ['id' => 'lf_xp_40k', 'item_ref' => null, 'name' => 'Expérience de forme de vie (+40 000)', 'desc' => 'Expérience de forme de vie +40.000 pour vos espèces découvertes.', 'amount' => 1, 'price' => 470, 'img' => '/img/icons/items/04a81c90bef54ef77807be06f8dedf8d.webp'],
                ['id' => 'fleet_slots_silver', 'item_ref' => 'item_d26e56e59142849d_359', 'name' => 'Slots pour flottes argent', 'desc' => '+4 slots pour flottes supplémentaires pendant 4s 2j.', 'amount' => 1, 'price' => 470, 'img' => '/img/icons/items/d26e56e59142849dc2a7dac6b3447da8.webp'],
                ['id' => 'item_shipyard_plus', 'item_ref' => '40f6c78e11be01ad3389b7dccd6ab8efa9347f3c', 'name' => '[Item] Chantier spatial+', 'desc' => 'Amélioration permanente du chantier spatial.', 'amount' => 1, 'price' => 470, 'img' => '/img/icons/items/5dbf1cc479110bc65469477c127b81870e4af9a2-100x.png'],
            ],
            'bonus' => [
                'id' => 'crystal_booster_platine',
                'item_ref' => 'item_dc1f91edf8e59c39_55',
                'name' => 'Boosteur de cristal en platine',
                'desc' => '+40% de production dans les mines de cristal d\'une planète.',
                'amount' => 2,
                'price' => 0,
                'img' => '/img/icons/items/dc1f91edf8e59c3916d56d383fc625f7.webp',
            ],
        ],
        3 => [
            'name' => 'Rang 3',
            'cost' => 700,
            'standard' => [
                ['id' => 'crystal_pack_20h', 'item_ref' => 'item_eaf5c8b2e6b9e28c_57', 'name' => 'Lot de cristal (20 h)', 'desc' => '+ de cristal (20 heures de votre production journalière).', 'amount' => 2, 'price' => 700, 'img' => '/img/icons/items/eaf5c8b2e6b9e28ca0f23de04d871a7e.webp'],
                ['id' => 'deuterium_pack_20h', 'item_ref' => 'item_893bbef27fab764e_93', 'name' => 'Lot de deutérium (20 h)', 'desc' => '+ de deutérium (20 heures de votre production journalière).', 'amount' => 3, 'price' => 700, 'img' => '/img/icons/items/893bbef27fab764e94407d446db37f38.webp'],
                ['id' => 'metal_pack_20h', 'item_ref' => 'item_961b85c0b9cc480c_243', 'name' => 'Lot de métal (20 h)', 'desc' => '+ de métal (20 heures de votre production journalière).', 'amount' => 1, 'price' => 700, 'img' => '/img/icons/items/961b85c0b9cc480c78473706a387515b.webp'],
            ],
            'bonus' => [
                'id' => 'full_pack',
                'item_ref' => 'item_0f377c6a3bcee183_52',
                'name' => 'Lot de ressources complet',
                'desc' => 'En l\'activant, vous recevez une production du jour de toutes les ressources.',
                'amount' => 1,
                'price' => 0,
                'img' => '/img/icons/items/0f377c6a3bcee1837694023323685c82.webp',
            ],
        ],
        4 => [
            'name' => 'Rang 4',
            'cost' => 940,
            'standard' => [
                ['id' => 'scrapper_discount_90', 'item_ref' => 'item_bbb8c219ae03659a_346', 'name' => 'Promo chez le ferrailleur : 90 %', 'desc' => 'Promo de 90 % chez le ferrailleur.', 'amount' => 1, 'price' => 940, 'img' => '/img/icons/items/bbb8c219ae03659a3ef69148ce8dae53.webp'],
                ['id' => 'expedition_slots_silver', 'item_ref' => 'item_a8d2dcfc3a36eae7_353', 'name' => 'Slots d\'expédition argent', 'desc' => '+2 slots d\'expédition supplémentaires.', 'amount' => 2, 'price' => 940, 'img' => '/img/icons/items/a8d2dcfc3a36eae7919497994e6dc4e4.webp'],
                ['id' => 'fleet_slots_bronze', 'item_ref' => 'item_ff47ed192de7a1af_41', 'name' => 'Slots pour flottes bronze', 'desc' => '+2 slots pour flottes supplémentaires.', 'amount' => 1, 'price' => 940, 'img' => '/img/icons/items/ff47ed192de7a1affc448546c693eabd.webp'],
            ],
            'bonus' => [
                'id' => 'moon_fields_platine',
                'item_ref' => 'item_2ef0543b5a45c30d_285',
                'name' => 'Extension lunaire en platine',
                'desc' => '+8 cases supplémentaires sur une lune de manière permanente.',
                'amount' => 1,
                'price' => 0,
                'img' => '/img/icons/items/2ef0543b5a45c30d8cb6ab237282050c.webp',
            ],
        ],
        5 => [
            'name' => 'Rang 5',
            'cost' => 1180,
            'standard' => [
                ['id' => 'expedition_computer_bronze', 'item_ref' => 'item_40d2bf78782e73f4_169', 'name' => 'Ordinateur d\'expédition Bronze', 'desc' => 'Chances accrues d\'avoir de meilleurs résultats d\'expéditions.', 'amount' => 1, 'price' => 1180, 'img' => '/img/icons/items/40d2bf78782e73f4d324c145d0b5affb.webp'],
                ['id' => 'collector_pack', 'item_ref' => 'item_d7a207085cfa3f08_51', 'name' => 'Le Collecteur', 'desc' => 'Bonus classe Collecteur : +25% mines, +10% énergie, +100% vitesse transporteurs.', 'amount' => 1, 'price' => 1180, 'img' => '/img/icons/items/d7a207085cfa3f0828c3f06b63afa708.webp'],
                ['id' => 'item_weapon_tech_plus', 'item_ref' => null, 'name' => '[Item] Technologie Armes+', 'desc' => '+10% de puissance des armes de base.', 'amount' => 1, 'price' => 1180, 'img' => '/img/icons/items/2fa215f7fe22370b9fd83796dc6baa17aed3f75a-100x.png'],
            ],
            'bonus' => [
                'id' => 'detroid_platine_lf',
                'item_ref' => 'item_87fc3ea1fd093731_85',
                'name' => 'DETROID en platine',
                'desc' => 'Le temps de construction des ordres du chantier spatial diminue de 1j.',
                'amount' => 2,
                'price' => 0,
                'img' => '/img/icons/items/87fc3ea1fd093731279076027d029a3a.webp',
            ],
        ],
        6 => [
            'name' => 'Rang 6',
            'cost' => 1410,
            'standard' => [
                ['id' => 'resource_booster_25_bronze', 'item_ref' => 'item_84b1aedd775abad5_162', 'name' => 'Boosteur de ressources (25 %) Bronze', 'desc' => '+25% sur la production de métal, cristal et deutérium d\'une planète.', 'amount' => 2, 'price' => 1410, 'img' => '/img/icons/items/84b1aedd775abad5aa59022e5cc32f98.webp'],
                ['id' => 'explorer_pack', 'item_ref' => 'item_33a6eaa5abccfbde_117', 'name' => 'L\'Explorateur', 'desc' => 'Bonus classe Explorateur : -25% temps recherche, +2 expéditions, débris visibles.', 'amount' => 1, 'price' => 1410, 'img' => '/img/icons/items/33a6eaa5abccfbde616dd5f001ef6839.webp'],
                ['id' => 'fleet_slots_gold', 'item_ref' => 'item_b405bf0d2518285d_186', 'name' => 'Slots pour flottes or', 'desc' => '+6 slots pour flottes supplémentaires.', 'amount' => 1, 'price' => 1410, 'img' => '/img/icons/items/b405bf0d2518285d57d31e1339abab72.webp'],
            ],
            'bonus' => [
                'id' => 'kraken_platine_lf',
                'item_ref' => 'item_d30adc014f454f6a_200',
                'name' => 'KRAKEN en platine',
                'desc' => 'Le temps de construction des bâtiments en cours diminue de 1j.',
                'amount' => 2,
                'price' => 0,
                'img' => '/img/icons/items/d30adc014f454f6af9e14240313969dd.webp',
            ],
        ],
        7 => [
            'name' => 'Rang 7',
            'cost' => 1650,
            'standard' => [
                ['id' => 'expedition_turbo', 'item_ref' => 'item_f5119b2a6513a3f1_356', 'name' => 'Turbo d\'expédition', 'desc' => 'Les retards d\'expéditions diminuent de 100 %.', 'amount' => 1, 'price' => 1650, 'img' => '/img/icons/items/f5119b2a6513a3f12a4e4ffbcef991b9.webp'],
                ['id' => 'item_impulse_drive_plus', 'item_ref' => null, 'name' => '[Item] Réacteur à impulsion+', 'desc' => '+20% de vitesse pour les vaisseaux utilisant le réacteur à impulsion.', 'amount' => 1, 'price' => 1650, 'img' => '/img/icons/items/1ba0e8436af518f0014af352af7d20c8d174fb53-100x.png'],
                ['id' => 'artifact_pack_2000', 'item_ref' => null, 'name' => 'Lot d\'artéfacts (2.000)', 'desc' => '+2 000 artéfacts galactiques ajoutés à votre stock.', 'amount' => 1, 'price' => 1650, 'img' => '/img/icons/items/2b9fb2eafc1a380830c5f616b7c1a1c2.webp'],
            ],
            'bonus' => [
                'id' => 'newtron_platine_lf',
                'item_ref' => 'item_fe8319443e8bb6de_272',
                'name' => 'NEWTRON en platine',
                'desc' => 'Diminue le temps des recherches en cours de 1j.',
                'amount' => 2,
                'price' => 0,
                'img' => '/img/icons/items/fe8319443e8bb6de8c1d8bbeb4d7a445.webp',
            ],
        ],
        8 => [
            'name' => 'Rang 8',
            'cost' => 1880,
            'standard' => [
                ['id' => 'item_espionage_tech_plus', 'item_ref' => null, 'name' => '[Item] Technologie Espionnage+', 'desc' => 'Cette technologie permet d\'obtenir des informations sur les autres planètes.', 'amount' => 1, 'price' => 1880, 'img' => '/img/icons/items/40224d1fb7b7d7a244b2f40d3cf281dcf484cfd3-100x.png'],
                ['id' => 'expedition_res_booster_30', 'item_ref' => 'item_84b1aedd775abad5_162', 'name' => 'Boosteur de ressources d\'expédition (30 %) Bronze', 'desc' => 'Ressources d\'expédition +30 %.', 'amount' => 2, 'price' => 1880, 'img' => '/img/icons/items/84b1aedd775abad5aa59022e5cc32f98.webp'],
                ['id' => 'deuterium_pack_day', 'item_ref' => 'item_893bbef27fab764e_93', 'name' => 'Lot de deutérium', 'desc' => 'En l\'activant, vous recevez une production du jour de deutérium.', 'amount' => 3, 'price' => 1880, 'img' => '/img/icons/items/893bbef27fab764e94407d446db37f38.webp'],
            ],
            'bonus' => [
                'id' => 'deuterium_booster_platine',
                'item_ref' => 'item_cacc3810e7cf6ab5_91',
                'name' => 'Booster de deutérium en platine',
                'desc' => '+40% de production par synthétiseur de deutérium sur une planète.',
                'amount' => 3,
                'price' => 0,
                'img' => '/img/icons/items/cacc3810e7cf6ab5257e67b769a80941.webp',
            ],
        ],
    ];

    /**
     * Display the Artifact Shop.
     *
     * @param Request $request
     * @param PlayerService $player
     * @param LifeformService $lifeformService
     * @return View
     */
    public function index(Request $request, PlayerService $player, LifeformService $lifeformService): View
    {
        $this->setBodyId('shop');
        $user = $player->getUser();
        $artifacts = $user->artifacts ?? 0;
        $hasCommandingStaff = $player->hasCommandingStaff();
        $claimedStandardTiers = DB::table('artifact_shop_claims')
            ->where('user_id', $user->id)
            ->where('slot_type', 'standard')
            ->pluck('tier_id')
            ->map(static fn (mixed $v): int => (int) $v)
            ->all();
        $currentTier = min(8, ($claimedStandardTiers === [] ? 0 : max($claimedStandardTiers)) + 1);

        $localizedTiers = [];
        foreach (self::TIERS as $tierId => $tier) {
            $localizedTier = $tier;
            $localizedTier['name'] = (string) __('t_lifeforms.artifact_shop.tier_name', ['tier' => $tierId]);

            $localizedTier['standard'] = array_map(static function (array $item): array {
                $itemKey = (string) $item['id'];
                $item['name'] = (string) __('t_lifeforms.artifact_shop.items.' . $itemKey . '.name');
                $item['desc'] = (string) __('t_lifeforms.artifact_shop.items.' . $itemKey . '.desc');

                return $item;
            }, $tier['standard']);

            $bonusItem = $tier['bonus'];
            $bonusKey = in_array($bonusItem['id'], ['detroid_platine_lf', 'kraken_platine_lf', 'newtron_platine_lf'], true)
                ? $bonusItem['id'] . '_bonus'
                : (string) $bonusItem['id'];
            $bonusItem['name'] = (string) __('t_lifeforms.artifact_shop.items.' . $bonusKey . '.name');
            $bonusItem['desc'] = (string) __('t_lifeforms.artifact_shop.items.' . $bonusKey . '.desc');
            $localizedTier['bonus'] = $bonusItem;

            $localizedTiers[$tierId] = $localizedTier;
        }

        return view('ingame.artifactshop.index', [
            'player' => $player,
            'artifacts' => $artifacts,
            'hasCommandingStaff' => $hasCommandingStaff,
            'currentTier' => $currentTier,
            'tiers' => $localizedTiers,
            'discoveryCount' => $lifeformService->getDiscoveryCountToday($user),
        ]);
    }

    /**
     * Purchase or claim an item in the Artifact Shop.
     *
     * @param Request $request
     * @param PlayerService $player
     * @param LifeformService $lifeformService
     * @param ItemService $itemService
     * @return JsonResponse
     */
    public function buy(Request $request, PlayerService $player, LifeformService $lifeformService, ItemService $itemService): JsonResponse
    {
        $tierId = (int) $request->input('tier_id');
        $itemId = (string) $request->input('item_id');

        $tierDef = self::TIERS[$tierId] ?? null;
        if ($tierDef === null) {
            return response()->json(['success' => false, 'error' => (string) __('t_lifeforms.artifact_shop.invalid_tier')], 400);
        }

        $isBonus = ($itemId === 'bonus_item' || $itemId === $tierDef['bonus']['id']);
        $slotType = $isBonus ? 'bonus' : 'standard';
        $targetItem = null;

        if ($isBonus) {
            if (!$player->hasCommandingStaff()) {
                return response()->json(['success' => false, 'error' => (string) __('t_lifeforms.artifact_shop.council_required_error')], 400);
            }
            $targetItem = $tierDef['bonus'];
        } else {
            foreach ($tierDef['standard'] as $sItem) {
                if ($sItem['id'] === $itemId) {
                    $targetItem = $sItem;
                    break;
                }
            }

            if ($targetItem === null) {
                return response()->json(['success' => false, 'error' => (string) __('t_lifeforms.artifact_shop.item_not_found')], 400);
            }
        }

        $userId = $player->getId();

        try {
            $updatedArtifacts = DB::transaction(function () use ($userId, $tierId, $tierDef, $isBonus, $slotType, $targetItem, $itemId, $itemService): int {
                /** @var User $lockedUser */
                $lockedUser = User::whereKey($userId)->lockForUpdate()->firstOrFail();

                // Enforce sequential tier unlocks (tier T > 1 requires tier T-1 standard slot claimed)
                if ($tierId > 1) {
                    $prevUnlocked = DB::table('artifact_shop_claims')
                        ->where('user_id', $userId)
                        ->where('tier_id', $tierId - 1)
                        ->where('slot_type', 'standard')
                        ->exists();
                    if (!$prevUnlocked) {
                        throw new RuntimeException((string) __('t_lifeforms.artifact_shop.invalid_tier'));
                    }
                }

                // Each tier's standard and bonus slots are strictly one-time claims (prevents infinite bonus / +350 artifact loops)
                $alreadyClaimed = DB::table('artifact_shop_claims')
                    ->where('user_id', $userId)
                    ->where('tier_id', $tierId)
                    ->where('slot_type', $slotType)
                    ->exists();
                if ($alreadyClaimed) {
                    throw new RuntimeException((string) __('t_lifeforms.artifact_shop.already_claimed'));
                }

                if (!$isBonus) {
                    $cost = (int) $tierDef['cost'];
                    if (($lockedUser->artifacts ?? 0) < $cost) {
                        throw new RuntimeException((string) __('t_lifeforms.artifact_shop.not_enough_artifacts_error'));
                    }
                    $lockedUser->artifacts = (int) $lockedUser->artifacts - $cost;
                }

                // Specific one-time bonus for Tier 7 artifact pack
                if (!$isBonus && $itemId === 'artifact_pack_2000') {
                    $lockedUser->artifacts = (int) ($lockedUser->artifacts ?? 0) + 2000;
                }

                DB::table('artifact_shop_claims')->insert([
                    'user_id' => $userId,
                    'tier_id' => $tierId,
                    'slot_type' => $slotType,
                    'item_id' => (string) $targetItem['id'],
                    'claimed_at' => Date::now(),
                ]);

                if (!empty($targetItem['item_ref'])) {
                    $amount = (int) $targetItem['amount'];
                    $itemService->addItemToUser($userId, (string) $targetItem['item_ref'], $amount);
                }

                $lockedUser->save();

                return (int) ($lockedUser->artifacts ?? 0);
            });
        } catch (RuntimeException $e) {
            return response()->json(['success' => false, 'error' => $e->getMessage()], 400);
        }

        $message = $isBonus
            ? (string) __('t_lifeforms.artifact_shop.bonus_claimed_success')
            : (string) __('t_lifeforms.artifact_shop.item_bought_success');

        return response()->json([
            'success' => true,
            'message' => $message,
            'artifacts' => $updatedArtifacts,
            'next_tier' => min(8, $tierId + 1),
        ]);
    }
}
