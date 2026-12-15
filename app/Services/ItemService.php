<?php

namespace OGame\Services;

use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Lang;
use OGame\Enums\CharacterClass;
use OGame\Enums\DarkMatterTransactionType;
use OGame\Factories\PlanetServiceFactory;
use OGame\Models\BuildingQueue;
use OGame\Models\Planet;
use OGame\Models\PlanetActiveItem;
use OGame\Models\ResearchQueue;
use OGame\Models\Resources;
use OGame\Models\UnitQueue;
use OGame\Models\User;
use OGame\Models\UserItem;
use Throwable;

class ItemService
{
    /** @var array<string, array{ref: string, name_key: string, category: string, tier_key: string, rarity: string, duration: string, base_price: int, price_label: string, image_hash: string, titles?: array<string, string>, descriptions?: array<string, string>, durations?: array<string, string>}>|null */
    private static array|null $rawCatalogCache = null;

    /** @var array<string, array<string, array{ref: string, name_key: string, category: string, tier_key: string, rarity: string, duration: string, base_price: int, price_label: string, image_hash: string, titles?: array<string, string>, descriptions?: array<string, string>, durations?: array<string, string>}>> */
    private static array $localizedCatalogCache = [];

    /** @var array<string, string> */
    private static array $imageUrlCache = [];

    /**
     * Get all available catalog items.
     *
     * @return array<string, array{ref: string, name_key: string, category: string, tier_key: string, rarity: string, duration: string, base_price: int, price_label: string, image_hash: string}>
     */
    public function getCatalog(): array
    {
        $locale = app()->getLocale();
        if (isset(self::$localizedCatalogCache[$locale])) {
            return self::$localizedCatalogCache[$locale];
        }

        if (self::$rawCatalogCache === null) {
            $jsonPath = storage_path('app/items_catalog.json');
            if (file_exists($jsonPath)) {
                $content = file_get_contents($jsonPath);
                if ($content !== false) {
                    /** @var array<string, array{ref: string, name_key: string, category: string, tier_key: string, rarity: string, duration: string, base_price: int, price_label: string, image_hash: string, titles?: array<string, string>, descriptions?: array<string, string>, durations?: array<string, string>}>|null $decoded */
                    $decoded = json_decode($content, true);
                    if (is_array($decoded) && !empty($decoded)) {
                        self::$rawCatalogCache = $decoded;
                    }
                }
            }
        }

        if (self::$rawCatalogCache !== null) {
            $localized = self::$rawCatalogCache;
            foreach ($localized as &$item) {
                if (!empty($item['titles'][$locale])) {
                    $item['title'] = $item['titles'][$locale];
                }
                if (!empty($item['descriptions'][$locale])) {
                    $item['description'] = $item['descriptions'][$locale];
                    $item['effect'] = $item['descriptions'][$locale];
                }
                if (!empty($item['durations'][$locale])) {
                    $item['duration'] = $item['durations'][$locale];
                }
            }
            unset($item);

            self::$localizedCatalogCache[$locale] = $localized;

            return self::$localizedCatalogCache[$locale];
        }

        return $this->getDefaultCatalog();
    }

    /**
     * Get default core catalog items.
     *
     * @return array<string, array{ref: string, name_key: string, category: string, tier_key: string, rarity: string, duration: string, base_price: int, price_label: string, image_hash: string}>
     */
    public function getDefaultCatalog(): array
    {
        return [
            // ================= KRAKEN (Building Boosters) =================
            '40f6c78e11be01ad3389b7dccd6ab8efa9347f3c' => [
                'ref' => '40f6c78e11be01ad3389b7dccd6ab8efa9347f3c',
                'name_key' => 'kraken',
                'category' => 'construction',
                'tier_key' => 'bronze',
                'rarity' => 'common',
                'duration' => '30m',
                'base_price' => 3000,
                'price_label' => '3K',
                'image_hash' => '5dbf1cc479110bc65469477c127b81870e4af9a2',
            ],
            '4a58d4978bbe24e3efb3b0248e21b3b4b1bfbd8a' => [
                'ref' => '4a58d4978bbe24e3efb3b0248e21b3b4b1bfbd8a',
                'name_key' => 'kraken',
                'category' => 'construction',
                'tier_key' => 'silver',
                'rarity' => 'uncommon',
                'duration' => '2h',
                'base_price' => 10000,
                'price_label' => '10K',
                'image_hash' => 'd25f5ba50e9b154aba44bd5616019450b9165b4a',
            ],
            '929d5e15709cc51a4500de4499e19763c879f7f7' => [
                'ref' => '929d5e15709cc51a4500de4499e19763c879f7f7',
                'name_key' => 'kraken',
                'category' => 'construction',
                'tier_key' => 'gold',
                'rarity' => 'rare',
                'duration' => '6h',
                'base_price' => 26000,
                'price_label' => '26K',
                'image_hash' => 'f3c070b68fcc9a9fb5189056cfcbc657daafe34e',
            ],
            'e8c5e31a89c445698b671a9a8f4c9b2e10a9f8b1' => [
                'ref' => 'e8c5e31a89c445698b671a9a8f4c9b2e10a9f8b1',
                'name_key' => 'kraken',
                'category' => 'construction',
                'tier_key' => 'platinum',
                'rarity' => 'epic',
                'duration' => '24h',
                'base_price' => 72000,
                'price_label' => '72K',
                'image_hash' => 'fc59d4cb4bb28d6b9f43a8dd8bdd8ff9bb36674c',
            ],

            // ================= DETROID (Shipyard Boosters) =================
            'd3d541ecc23e4daa0c698e44c32f04afd2037d84' => [
                'ref' => 'd3d541ecc23e4daa0c698e44c32f04afd2037d84',
                'name_key' => 'detroid',
                'category' => 'construction',
                'tier_key' => 'bronze',
                'rarity' => 'common',
                'duration' => '30m',
                'base_price' => 3000,
                'price_label' => '3K',
                'image_hash' => '48ca2adbb95b37db83777b659cfc4042c179fece',
            ],
            '27cbcd52f16693023cb966e5026d8a1efbbfc0f9' => [
                'ref' => '27cbcd52f16693023cb966e5026d8a1efbbfc0f9',
                'name_key' => 'detroid',
                'category' => 'construction',
                'tier_key' => 'silver',
                'rarity' => 'uncommon',
                'duration' => '2h',
                'base_price' => 10000,
                'price_label' => '10K',
                'image_hash' => '4b999ea0089c6358b5531635b37e280cfae62da2',
            ],
            '0968999df2fe956aa4a07aea74921f860af7d97f' => [
                'ref' => '0968999df2fe956aa4a07aea74921f860af7d97f',
                'name_key' => 'detroid',
                'category' => 'construction',
                'tier_key' => 'gold',
                'rarity' => 'rare',
                'duration' => '6h',
                'base_price' => 26000,
                'price_label' => '26K',
                'image_hash' => '5df93e894bb92e987219fc9d669c9a276ceb5499',
            ],
            'f1d4a8e2bc77894a9a089cd8f2910ba678c4129e' => [
                'ref' => 'f1d4a8e2bc77894a9a089cd8f2910ba678c4129e',
                'name_key' => 'detroid',
                'category' => 'construction',
                'tier_key' => 'platinum',
                'rarity' => 'epic',
                'duration' => '24h',
                'base_price' => 72000,
                'price_label' => '72K',
                'image_hash' => '4b999ea0089c6358b5531635b37e280cfae62da2',
            ],

            // ================= NEWTRON (Research Boosters) =================
            'da4a2a1bb9afd410be07bc9736d87f1c8059e66d' => [
                'ref' => 'da4a2a1bb9afd410be07bc9736d87f1c8059e66d',
                'name_key' => 'newtron',
                'category' => 'construction',
                'tier_key' => 'bronze',
                'rarity' => 'common',
                'duration' => '30m',
                'base_price' => 3000,
                'price_label' => '3K',
                'image_hash' => '0bd67f2ea31a389bfd33629b4e611e9261597c81',
            ],
            'd26f4dab76fdc5296e3ebec11a1e1d2558c713ea' => [
                'ref' => 'd26f4dab76fdc5296e3ebec11a1e1d2558c713ea',
                'name_key' => 'newtron',
                'category' => 'construction',
                'tier_key' => 'silver',
                'rarity' => 'uncommon',
                'duration' => '2h',
                'base_price' => 10000,
                'price_label' => '10K',
                'image_hash' => '18145145a76b71f151ba97b7c17891a5389ceeb5',
            ],
            '8a4f9e8309e1078f7f5ced47d558d30ae15b4a1b' => [
                'ref' => '8a4f9e8309e1078f7f5ced47d558d30ae15b4a1b',
                'name_key' => 'newtron',
                'category' => 'construction',
                'tier_key' => 'gold',
                'rarity' => 'rare',
                'duration' => '6h',
                'base_price' => 26000,
                'price_label' => '26K',
                'image_hash' => 'c48c8ca23fb22d8860962109799a1f2e0285a64e',
            ],
            'c98a7f10b284e93d8b104928f7a60b9c3e2918a4' => [
                'ref' => 'c98a7f10b284e93d8b104928f7a60b9c3e2918a4',
                'name_key' => 'newtron',
                'category' => 'construction',
                'tier_key' => 'platinum',
                'rarity' => 'epic',
                'duration' => '24h',
                'base_price' => 72000,
                'price_label' => '72K',
                'image_hash' => 'c7e79db86d95d22b033627c706cb47d9342f5ec1',
            ],

            // ================= EXTENSION D'EMPIRE ET ESPACE =================
            'e101_planet_fields_bronze' => [
                'ref' => 'e101_planet_fields_bronze',
                'name_key' => 'fields_planet',
                'category' => 'construction',
                'tier_key' => 'bronze',
                'rarity' => 'common',
                'duration' => 'permanent',
                'base_price' => 75000,
                'price_label' => '75K',
                'image_hash' => '34b21de1e58cdcfe271ac19798c6a877dfd7bc16',
            ],
            'e102_planet_fields_silver' => [
                'ref' => 'e102_planet_fields_silver',
                'name_key' => 'fields_planet',
                'category' => 'construction',
                'tier_key' => 'silver',
                'rarity' => 'uncommon',
                'duration' => 'permanent',
                'base_price' => 150000,
                'price_label' => '150K',
                'image_hash' => '67c8a380625953698ae109c3af85075419c8fe36',
            ],
            'e103_planet_fields_gold' => [
                'ref' => 'e103_planet_fields_gold',
                'name_key' => 'fields_planet',
                'category' => 'construction',
                'tier_key' => 'gold',
                'rarity' => 'rare',
                'duration' => 'permanent',
                'base_price' => 300000,
                'price_label' => '300K',
                'image_hash' => 'ddc59021e1e5cec24be946c7f2dcc55721a540fa',
            ],
            'e104_planet_fields_platinum' => [
                'ref' => 'e104_planet_fields_platinum',
                'name_key' => 'fields_planet',
                'category' => 'construction',
                'tier_key' => 'platinum',
                'rarity' => 'epic',
                'duration' => 'permanent',
                'base_price' => 450000,
                'price_label' => '450K',
                'image_hash' => '9771e15c04acfadc55cbd513efc8235ccfe5205d',
            ],

            'e201_moon_fields_bronze' => [
                'ref' => 'e201_moon_fields_bronze',
                'name_key' => 'fields_moon',
                'category' => 'construction',
                'tier_key' => 'bronze',
                'rarity' => 'common',
                'duration' => 'permanent',
                'base_price' => 30000,
                'price_label' => '30K',
                'image_hash' => 'fc59d4cb4bb28d6b9f43a8dd8bdd8ff9bb36674c',
            ],
            'e202_moon_fields_silver' => [
                'ref' => 'e202_moon_fields_silver',
                'name_key' => 'fields_moon',
                'category' => 'construction',
                'tier_key' => 'silver',
                'rarity' => 'uncommon',
                'duration' => 'permanent',
                'base_price' => 50000,
                'price_label' => '50K',
                'image_hash' => 'c21ff33ba8f0a7eadb6b7d1135763366f0c4b8bf',
            ],
            'e203_moon_fields_gold' => [
                'ref' => 'e203_moon_fields_gold',
                'name_key' => 'fields_moon',
                'category' => 'construction',
                'tier_key' => 'gold',
                'rarity' => 'rare',
                'duration' => 'permanent',
                'base_price' => 100000,
                'price_label' => '100K',
                'image_hash' => '5dbf1cc479110bc65469477c127b81870e4af9a2',
            ],

            // ================= PRODUCTION BOOSTERS (7 Days) =================
            'b101_metal_bronze' => [
                'ref' => 'b101_metal_bronze',
                'name_key' => 'booster_metal',
                'category' => 'resources',
                'tier_key' => 'bronze',
                'rarity' => 'common',
                'duration' => '7d',
                'base_price' => 2500,
                'price_label' => '2.5K',
                'image_hash' => '446d0d01503f8b845c3d3330c4dab673166570e1',
            ],
            'b102_metal_silver' => [
                'ref' => 'b102_metal_silver',
                'name_key' => 'booster_metal',
                'category' => 'resources',
                'tier_key' => 'silver',
                'rarity' => 'uncommon',
                'duration' => '7d',
                'base_price' => 8500,
                'price_label' => '8.5K',
                'image_hash' => 'ba85cc2b8a5d986bbfba6954e2164ef71af95d4a',
            ],
            'b103_metal_gold' => [
                'ref' => 'b103_metal_gold',
                'name_key' => 'booster_metal',
                'category' => 'resources',
                'tier_key' => 'gold',
                'rarity' => 'rare',
                'duration' => '7d',
                'base_price' => 25000,
                'price_label' => '25K',
                'image_hash' => '3d0e872a750a6dae2f2a5a7011ec79794bb0e676',
            ],
            'b104_metal_platinum' => [
                'ref' => 'b104_metal_platinum',
                'name_key' => 'booster_metal',
                'category' => 'resources',
                'tier_key' => 'platinum',
                'rarity' => 'epic',
                'duration' => '7d',
                'base_price' => 50000,
                'price_label' => '50K',
                'image_hash' => '34752e40512a574a74464006d326bd6aebecb1f1',
            ],

            'b201_crystal_bronze' => [
                'ref' => 'b201_crystal_bronze',
                'name_key' => 'booster_crystal',
                'category' => 'resources',
                'tier_key' => 'bronze',
                'rarity' => 'common',
                'duration' => '7d',
                'base_price' => 2500,
                'price_label' => '2.5K',
                'image_hash' => 'dbaa137369a212345f0ab33e18f8bb2335f9bedf',
            ],
            'b202_crystal_silver' => [
                'ref' => 'b202_crystal_silver',
                'name_key' => 'booster_crystal',
                'category' => 'resources',
                'tier_key' => 'silver',
                'rarity' => 'uncommon',
                'duration' => '7d',
                'base_price' => 8500,
                'price_label' => '8.5K',
                'image_hash' => '422db99aac4ec594d483d8ef7faadc5d40d6f7d3',
            ],
            'b203_crystal_gold' => [
                'ref' => 'b203_crystal_gold',
                'name_key' => 'booster_crystal',
                'category' => 'resources',
                'tier_key' => 'gold',
                'rarity' => 'rare',
                'duration' => '7d',
                'base_price' => 25000,
                'price_label' => '25K',
                'image_hash' => '118d34e685b5d1472267696d1010a393a59aed03',
            ],
            'b204_crystal_platinum' => [
                'ref' => 'b204_crystal_platinum',
                'name_key' => 'booster_crystal',
                'category' => 'resources',
                'tier_key' => 'platinum',
                'rarity' => 'epic',
                'duration' => '7d',
                'base_price' => 50000,
                'price_label' => '50K',
                'image_hash' => '35d96e441c21ef112a84c618934d9d0f026998fd',
            ],

            'b301_deut_bronze' => [
                'ref' => 'b301_deut_bronze',
                'name_key' => 'booster_deuterium',
                'category' => 'resources',
                'tier_key' => 'bronze',
                'rarity' => 'common',
                'duration' => '7d',
                'base_price' => 2500,
                'price_label' => '2.5K',
                'image_hash' => 'd52a66ed7b32cf220746cc3618a885876fce520e',
            ],
            'b302_deut_silver' => [
                'ref' => 'b302_deut_silver',
                'name_key' => 'booster_deuterium',
                'category' => 'resources',
                'tier_key' => 'silver',
                'rarity' => 'uncommon',
                'duration' => '7d',
                'base_price' => 8500,
                'price_label' => '8.5K',
                'image_hash' => 'e4b78acddfa6fd0234bcb814b676271898b0dbb3',
            ],
            'b303_deut_gold' => [
                'ref' => 'b303_deut_gold',
                'name_key' => 'booster_deuterium',
                'category' => 'resources',
                'tier_key' => 'gold',
                'rarity' => 'rare',
                'duration' => '7d',
                'base_price' => 25000,
                'price_label' => '25K',
                'image_hash' => '5560a1580a0330e8aadf05cb5bfe6bc3200406e2',
            ],
            'b304_deut_platinum' => [
                'ref' => 'b304_deut_platinum',
                'name_key' => 'booster_deuterium',
                'category' => 'resources',
                'tier_key' => 'platinum',
                'rarity' => 'epic',
                'duration' => '7d',
                'base_price' => 50000,
                'price_label' => '50K',
                'image_hash' => '4b51d903560edd102467b110586000bd64fdb954',
            ],

            // ================= BOOSTERS 30 JOURS =================
            'b30d_metal_gold' => [
                'ref' => 'b30d_metal_gold',
                'name_key' => 'booster_metal',
                'category' => 'boosters_30d',
                'tier_key' => 'gold',
                'rarity' => 'rare',
                'duration' => '30d',
                'base_price' => 63750,
                'price_label' => '63.7K',
                'image_hash' => 'eacc8d23eef74f5dd4b91b99a654e0d63450fa07',
            ],
            'b30d_crystal_gold' => [
                'ref' => 'b30d_crystal_gold',
                'name_key' => 'booster_crystal',
                'category' => 'boosters_30d',
                'tier_key' => 'gold',
                'rarity' => 'rare',
                'duration' => '30d',
                'base_price' => 63750,
                'price_label' => '63.7K',
                'image_hash' => '36fb611e71d42014f5ebd0aa5a52bc0c81a0c1cb',
            ],
            'b30d_deut_gold' => [
                'ref' => 'b30d_deut_gold',
                'name_key' => 'booster_deuterium',
                'category' => 'boosters_30d',
                'tier_key' => 'gold',
                'rarity' => 'rare',
                'duration' => '30d',
                'base_price' => 63750,
                'price_label' => '63.7K',
                'image_hash' => '300493ddc756869578cb2888a3a1bc0c3c66765f',
            ],

            // ================= BOOSTERS 90 JOURS =================
            'b90d_metal_gold' => [
                'ref' => 'b90d_metal_gold',
                'name_key' => 'booster_metal',
                'category' => 'boosters_90d',
                'tier_key' => 'gold',
                'rarity' => 'rare',
                'duration' => '90d',
                'base_price' => 170000,
                'price_label' => '170K',
                'image_hash' => '21c1a65ca6aecf54ffafb94c01d0c60d821b325d',
            ],
            'b90d_crystal_gold' => [
                'ref' => 'b90d_crystal_gold',
                'name_key' => 'booster_crystal',
                'category' => 'boosters_90d',
                'tier_key' => 'gold',
                'rarity' => 'rare',
                'duration' => '90d',
                'base_price' => 170000,
                'price_label' => '170K',
                'image_hash' => 'efdf5966695a147aaa26442f811346e8b749ec6d',
            ],
            'b90d_deut_gold' => [
                'ref' => 'b90d_deut_gold',
                'name_key' => 'booster_deuterium',
                'category' => 'boosters_90d',
                'tier_key' => 'gold',
                'rarity' => 'rare',
                'duration' => '90d',
                'base_price' => 170000,
                'price_label' => '170K',
                'image_hash' => 'dc5896bed3311434224d511fa7ced6fdbe41b4e8',
            ],

            // ================= OFFRES SPECIALES / PACKS / MOONS =================
            'p101_pack_metal' => [
                'ref' => 'p101_pack_metal',
                'name_key' => 'pack_metal',
                'category' => 'resources',
                'tier_key' => 'bronze',
                'rarity' => 'common',
                'duration' => 'now',
                'base_price' => 51000,
                'price_label' => '51K',
                'image_hash' => '0bd67f2ea31a389bfd33629b4e611e9261597c81',
            ],
            'p102_pack_crystal' => [
                'ref' => 'p102_pack_crystal',
                'name_key' => 'pack_crystal',
                'category' => 'resources',
                'tier_key' => 'silver',
                'rarity' => 'uncommon',
                'duration' => 'now',
                'base_price' => 102000,
                'price_label' => '102K',
                'image_hash' => 'c48c8ca23fb22d8860962109799a1f2e0285a64e',
            ],
            'p103_pack_deuterium' => [
                'ref' => 'p103_pack_deuterium',
                'name_key' => 'pack_deuterium',
                'category' => 'resources',
                'tier_key' => 'gold',
                'rarity' => 'rare',
                'duration' => 'now',
                'base_price' => 153000,
                'price_label' => '153K',
                'image_hash' => 'c7e79db86d95d22b033627c706cb47d9342f5ec1',
            ],
            'p104_pack_full' => [
                'ref' => 'p104_pack_full',
                'name_key' => 'pack_metal',
                'category' => 'special',
                'tier_key' => 'platinum',
                'rarity' => 'epic',
                'duration' => 'now',
                'base_price' => 306000,
                'price_label' => '306K',
                'image_hash' => '18145145a76b71f151ba97b7c17891a5389ceeb5',
            ],
            'e301_moons_bronze' => [
                'ref' => 'e301_moons_bronze',
                'name_key' => 'moons',
                'category' => 'special',
                'tier_key' => 'bronze',
                'rarity' => 'common',
                'duration' => '1h 30m',
                'base_price' => 25500,
                'price_label' => '25.5K',
                'image_hash' => '65f9589a497c3613d22e000e807329c34ad42077',
            ],
            'e302_moons_silver' => [
                'ref' => 'e302_moons_silver',
                'name_key' => 'moons',
                'category' => 'special',
                'tier_key' => 'silver',
                'rarity' => 'uncommon',
                'duration' => '1h',
                'base_price' => 42500,
                'price_label' => '42.5K',
                'image_hash' => '68522d45e2962071dd7ad69d36e5835e6c537170',
            ],
            'e303_moons_gold' => [
                'ref' => 'e303_moons_gold',
                'name_key' => 'moons',
                'category' => 'special',
                'tier_key' => 'gold',
                'rarity' => 'rare',
                'duration' => '30m',
                'base_price' => 85000,
                'price_label' => '85K',
                'image_hash' => '6a9a75066da0a9fb929def1f2c6cd3a9bcf84afa',
            ],
        ];
    }

    /**
     * Find an item by reference hash.
     *
     * @param string $ref
     * @return array{ref: string, name_key: string, category: string, tier_key: string, rarity: string, duration: string, base_price: int, price_label: string, image_hash: string}|null
     */
    public function getItemByRef(string $ref): array|null
    {
        $catalog = $this->getCatalog();
        if (isset($catalog[$ref])) {
            return $catalog[$ref];
        }

        $defaultCatalog = $this->getDefaultCatalog();
        return $defaultCatalog[$ref] ?? null;
    }

    /**
     * Get a random item from catalog with weighted tier probabilities.
     *
     * @return array<string, mixed>
     */
    public function getRandomItem(): array
    {
        $catalog = $this->getCatalog();
        $items = array_values($catalog);

        // Weighted selection: 50% Bronze, 30% Silver, 15% Gold, 5% Platinum
        $rand = mt_rand(1, 100);
        $tier = 'bronze';
        if ($rand > 95) {
            $tier = 'platinum';
        } elseif ($rand > 80) {
            $tier = 'gold';
        } elseif ($rand > 50) {
            $tier = 'silver';
        }

        $tierItems = array_values(array_filter($items, fn ($i) => $i['tier_key'] === $tier));
        if (!empty($tierItems)) {
            return $tierItems[array_rand($tierItems)];
        }

        return $items[array_rand($items)];
    }

    /**
     * Add an item to user's inventory.
     *
     * @param int $userId
     * @param string $itemRef
     * @param int $amount
     * @return UserItem
     */
    public function addItemToUser(int $userId, string $itemRef, int $amount = 1): UserItem
    {
        $itemData = $this->getItemByRef($itemRef);
        $itemType = $itemData['name_key'] ?? 'unknown';
        $tier = $itemData['tier_key'] ?? 'bronze';

        /** @var UserItem $userItem */
        $userItem = DB::transaction(function () use ($userId, $itemRef, $amount, $itemType, $tier): UserItem {
            $existing = UserItem::where('user_id', $userId)
                ->where('item_ref', $itemRef)
                ->lockForUpdate()
                ->first();

            if ($existing !== null) {
                $existing->amount += $amount;
                $existing->save();
                return $existing;
            }

            $created = new UserItem();
            $created->user_id = $userId;
            $created->item_ref = $itemRef;
            $created->item_type = $itemType;
            $created->tier = $tier;
            $created->amount = $amount;
            $created->save();

            return $created;
        }, 5);

        return $userItem;
    }

    /**
     * Get all items owned by a user.
     *
     * @param int $userId
     * @return array<int, array<string, mixed>>
     */
    public function getUserInventory(int $userId): array
    {
        $items = UserItem::where('user_id', $userId)->where('amount', '>', 0)->get();
        $result = [];

        foreach ($items as $userItem) {
            $itemInfo = $this->getItemByRef($userItem->item_ref);
            if ($itemInfo !== null) {
                $result[] = array_merge($itemInfo, [
                    'amount' => $userItem->amount,
                ]);
            }
        }

        return $result;
    }

    /**
     * Get duration in seconds.
     *
     * @param string $duration
     * @return int
     */
    public function durationToSeconds(string $duration): int
    {
        $duration = strtolower(trim($duration));
        if (preg_match('/^(\d+)\s*h$/', $duration, $m)) {
            return (int)$m[1] * 3600;
        }
        if (preg_match('/^(\d+)\s*m(?:in)?$/', $duration, $m)) {
            return (int)$m[1] * 60;
        }
        if (preg_match('/^(\d+)\s*(?:d|j|jour|jours|day|days)$/', $duration, $m)) {
            return (int)$m[1] * 86400;
        }
        if (preg_match('/^(\d+)\s*(?:w|semaine|semaines|week|weeks)$/', $duration, $m)) {
            return (int)$m[1] * 7 * 86400;
        }

        return match ($duration) {
            '96h' => 345600,
            '48h' => 172800,
            '24h' => 86400,
            '12h' => 43200,
            '8h' => 28800,
            '6h' => 21600,
            '4h' => 14400,
            '2h' => 7200,
            '1h' => 3600,
            '30m' => 1800,
            '7d', '7 jours', '1 semaine', '1 week' => 7 * 86400,
            '3d', '3 jours' => 3 * 86400,
            '1d', '1 jour', '24 heures' => 86400,
            '30d', '30 jours' => 30 * 86400,
            '90d', '90 jours' => 90 * 86400,
            default => 86400,
        };
    }

    /**
     * Get price in Dark Matter for an item, adapted for universe economy speed.
     *
     * @param array{base_price?: int} $item
     * @param int $economySpeed
     * @return int
     */
    public function getItemPrice(array $item, int $economySpeed = 1): int
    {
        $basePrice = $item['base_price'] ?? 3000;

        if ($economySpeed > 1) {
            // Adaptive scaling: balances faster resource accumulation with item value
            $factor = max(0.5, 1 / (1 + 0.08 * log10($economySpeed)));
            return max(100, (int) round($basePrice * $factor));
        }

        return $basePrice;
    }

    /**
     * Get item image URL.
     *
     * @param array<string, mixed> $item
     * @return string
     */
    public function getItemImageUrl(array $item): string
    {
        $hash = (string)($item['image_hash'] ?? '');
        if ($hash === '') {
            return '/img/icons/items/04a81c90bef54ef77807be06f8dedf8d.webp';
        }

        if (isset(self::$imageUrlCache[$hash])) {
            return self::$imageUrlCache[$hash];
        }

        $resolved = "/img/icons/items/{$hash}.webp";
        if (file_exists(public_path("img/icons/items/{$hash}.webp"))) {
            $resolved = "/img/icons/items/{$hash}.webp";
        } elseif (file_exists(public_path("img/icons/items/{$hash}-100x.png"))) {
            $resolved = "/img/icons/items/{$hash}-100x.png";
        } elseif (file_exists(public_path("img/icons/items/{$hash}.png"))) {
            $resolved = "/img/icons/items/{$hash}.png";
        }

        self::$imageUrlCache[$hash] = $resolved;

        return $resolved;
    }

    /**
     * Get item title in French.
     *
     * @param array<string, mixed> $item
     * @return string
     */
    public function getItemTitle(array $item): string
    {
        $locale = app()->getLocale();
        if (!empty($item['titles'][$locale])) {
            return (string) $item['titles'][$locale];
        }

        if (!empty($item['title'])) {
            return (string) $item['title'];
        }

        $tierKey = (string) ($item['tier_key'] ?? '');
        $nameKey = $this->normalizeItemNameKey((string) ($item['name_key'] ?? ''));

        $tierNoun = match ($tierKey) {
            'bronze' => (string) __('t_ingame.shop.tier_bronze'),
            'silver' => (string) __('t_ingame.shop.tier_silver'),
            'gold' => (string) __('t_ingame.shop.tier_gold'),
            'platinum' => (string) __('t_ingame.shop.tier_platinum'),
            default => '',
        };

        $tierAdj = match ($tierKey) {
            'bronze' => (string) __('t_ingame.shop.tier_bronze_adj'),
            'silver' => (string) __('t_ingame.shop.tier_silver_adj'),
            'gold' => (string) __('t_ingame.shop.tier_gold_adj'),
            'platinum' => (string) __('t_ingame.shop.tier_platinum_adj'),
            default => '',
        };

        $tierParam = in_array($nameKey, ['kraken', 'detroid', 'newtron'], true) ? $tierNoun : $tierAdj;
        if (Lang::has('t_ingame.shop.item_titles.' . $nameKey)) {
            return trim((string) __('t_ingame.shop.item_titles.' . $nameKey, ['tier' => $tierParam]));
        }

        return ucfirst(str_replace('_', ' ', $nameKey !== '' ? $nameKey : 'Item'));
    }

    /**
     * Get item description in current locale.
     *
     * @param array<string, mixed> $item
     * @return string
     */
    public function getItemDescription(array $item): string
    {
        $locale = app()->getLocale();
        if (!empty($item['descriptions'][$locale])) {
            return (string) $item['descriptions'][$locale];
        }

        if (!empty($item['description'])) {
            return (string) $item['description'];
        }

        $duration = (string) ($item['duration'] ?? '');
        $nameKey = $this->normalizeItemNameKey((string) ($item['name_key'] ?? ''));
        $tierKey = (string) ($item['tier_key'] ?? '');

        if (in_array($nameKey, ['kraken', 'detroid', 'newtron', 'moons', 'pack_full', 'pack_metal', 'pack_crystal', 'pack_deuterium'], true)) {
            return (string) __('t_ingame.shop.item_descs.' . $nameKey, ['duration' => $duration]);
        }

        if (in_array($nameKey, ['fields_planet', 'fields_moon', 'metal_booster', 'crystal_booster', 'deuterium_booster', 'energy_booster'], true)) {
            $suffix = in_array($tierKey, ['bronze', 'silver', 'gold', 'platinum'], true) ? $tierKey : 'default';

            return (string) __('t_ingame.shop.item_descs.' . $nameKey . '_' . $suffix);
        }

        return (string) __('t_ingame.shop.special_item_desc');
    }

    /**
     * Get item effect in current locale.
     *
     * @param array<string, mixed> $item
     * @return string
     */
    public function getItemEffect(array $item): string
    {
        if (!empty($item['effect'])) {
            return (string) $item['effect'];
        }

        $nameKey = $this->normalizeItemNameKey((string) ($item['name_key'] ?? ''));

        $effectKey = match ($nameKey) {
            'kraken', 'detroid', 'newtron' => 'speedup',
            'fields_planet', 'fields_moon' => 'fields',
            'metal_booster', 'crystal_booster', 'deuterium_booster', 'energy_booster' => 'booster',
            'moons' => 'moons',
            'pack_full', 'pack_metal', 'pack_crystal', 'pack_deuterium' => 'pack',
            default => null,
        };

        return $effectKey !== null
            ? (string) __('t_ingame.shop.item_effects.' . $effectKey)
            : (string) __('t_ingame.shop.special_item_effect');
    }

    /**
     * Normalize legacy and catalog item name keys to canonical i18n keys.
     */
    private function normalizeItemNameKey(string $nameKey): string
    {
        return match ($nameKey) {
            'booster_metal' => 'metal_booster',
            'booster_crystal' => 'crystal_booster',
            'booster_deuterium' => 'deuterium_booster',
            'booster_energy' => 'energy_booster',
            default => $nameKey,
        };
    }

    /**
     * Buy an item from the shop using Dark Matter.
     *
     * @param PlayerService $player
     * @param string $itemRef
     * @param int $economySpeed
     * @return array{success: bool, message: string}
     */
    public function buyItem(PlayerService $player, string $itemRef, int $economySpeed = 1): array
    {
        $item = $this->getItemByRef($itemRef);
        if ($item === null) {
            return [
                'success' => false,
                'message' => 'Objet introuvable dans la boutique.',
            ];
        }

        $price = $this->getItemPrice($item, $economySpeed);
        $user = $player->getUser();

        if ($user->dark_matter < $price) {
            return [
                'success' => false,
                'message' => 'Matière Noire insuffisante.',
            ];
        }

        try {
            /** @var DarkMatterService $dmService */
            $dmService = app(DarkMatterService::class);
            DB::transaction(function () use ($dmService, $user, $price, $item, $itemRef): void {
                $dmService->debit(
                    $user,
                    $price,
                    DarkMatterTransactionType::RESOURCE_PURCHASE->value,
                    "Purchased item {$item['name_key']} ({$item['tier_key']}) for {$price} DM"
                );

                $this->addItemToUser($user->id, $itemRef, 1);
            }, 5);

            return [
                'success' => true,
                'message' => "Objet acheté avec succès et ajouté à votre inventaire !",
            ];
        } catch (Throwable $e) {
            return [
                'success' => false,
                'message' => 'Erreur lors de l\'achat : ' . $e->getMessage(),
            ];
        }
    }

    /**
     * Activate a booster item from the player's inventory.
     *
     * @param PlayerService $player
     * @param PlanetService $planet
     * @param string $itemRef
     * @return array{success: bool, message: string}
     */
    public function activateItem(PlayerService $player, PlanetService $planet, string $itemRef): array
    {
        $item = $this->getItemByRef($itemRef);
        if ($item === null) {
            return [
                'success' => false,
                'message' => 'Objet introuvable.',
            ];
        }

        $user = $player->getUser();

        /** @var array{success: bool, message: string} $result */
        $result = DB::transaction(function () use ($player, $planet, $user, $item, $itemRef): array {
            $userItem = UserItem::where('user_id', $user->id)
                ->where('item_ref', $itemRef)
                ->where('amount', '>', 0)
                ->lockForUpdate()
                ->first();

            if ($userItem === null) {
                return [
                    'success' => false,
                    'message' => 'Vous ne possédez pas cet objet dans votre inventaire.',
                ];
            }

            // Lock planet row for the duration of item activation so field/resource/queue updates are serialized.
            Planet::where('id', $planet->getPlanetId())->lockForUpdate()->first();
            $planet->reloadPlanet();

            $seconds = $this->durationToSeconds($item['duration']);
            $now = (int)Date::now()->timestamp;
            $nameKey = $item['name_key'] ?? '';
            $category = $item['category'] ?? '';
            $customMessage = null;

            if ($nameKey === 'kraken' || str_contains($nameKey, 'kraken')) {
                $queueItem = BuildingQueue::where('planet_id', $planet->getPlanetId())
                    ->where('processed', 0)
                    ->where('canceled', 0)
                    ->where('building', 1)
                    ->orderBy('id', 'asc')
                    ->lockForUpdate()
                    ->first();

                if ($queueItem === null) {
                    return [
                        'success' => false,
                        'message' => 'Aucune construction de bâtiment en cours sur cette planète.',
                    ];
                }

                $originalTimeEnd = (int)$queueItem->time_end;
                $newTimeEnd = max($now, $originalTimeEnd - $seconds);
                $queueItem->time_end = $newTimeEnd;
                $queueItem->save();

                $diff = $originalTimeEnd - $newTimeEnd;
                if ($diff > 0) {
                    BuildingQueue::where('planet_id', $planet->getPlanetId())
                        ->where('processed', 0)
                        ->where('canceled', 0)
                        ->where('id', '>', $queueItem->id)
                        ->update([
                            'time_start' => DB::raw("GREATEST({$now}, time_start - {$diff})"),
                            'time_end' => DB::raw("GREATEST({$now}, time_end - {$diff})"),
                        ]);
                    BuildingQueueService::clearCache($planet->getPlanetId());
                }

                $planet->updateBuildingQueue();
            } elseif ($nameKey === 'detroid' || str_contains($nameKey, 'detroid')) {
                $queueItem = UnitQueue::where('planet_id', $planet->getPlanetId())
                    ->where('processed', 0)
                    ->orderBy('id', 'asc')
                    ->lockForUpdate()
                    ->first();

                if ($queueItem === null) {
                    return [
                        'success' => false,
                        'message' => 'Aucun vaisseau ou défense en cours de construction sur cette planète.',
                    ];
                }

                $originalTimeEnd = (int)$queueItem->time_end;
                $newTimeEnd = max($now, $originalTimeEnd - $seconds);
                $queueItem->time_end = $newTimeEnd;
                $queueItem->save();

                $diff = $originalTimeEnd - $newTimeEnd;
                if ($diff > 0) {
                    UnitQueue::where('planet_id', $planet->getPlanetId())
                        ->where('processed', 0)
                        ->where('id', '>', $queueItem->id)
                        ->update([
                            'time_start' => DB::raw("GREATEST({$now}, time_start - {$diff})"),
                            'time_end' => DB::raw("GREATEST({$now}, time_end - {$diff})"),
                        ]);
                    UnitQueueService::clearCache($planet->getPlanetId());
                }

                $planet->updateUnitQueue();
            } elseif ($nameKey === 'newtron' || str_contains($nameKey, 'newtron')) {
                $queueItem = ResearchQueue::query()
                    ->whereHas('planet', function ($q) use ($user) {
                        $q->where('user_id', $user->id);
                    })
                    ->where('processed', 0)
                    ->where('canceled', 0)
                    ->where('building', 1)
                    ->orderBy('id', 'asc')
                    ->lockForUpdate()
                    ->first();

                if ($queueItem === null) {
                    return [
                        'success' => false,
                        'message' => 'Aucune recherche en cours.',
                    ];
                }

                $originalTimeEnd = (int)$queueItem->time_end;
                $newTimeEnd = max($now, $originalTimeEnd - $seconds);
                $queueItem->time_end = $newTimeEnd;
                $queueItem->save();

                $diff = $originalTimeEnd - $newTimeEnd;
                if ($diff > 0) {
                    ResearchQueue::query()
                        ->whereHas('planet', function ($q) use ($user) {
                            $q->where('user_id', $user->id);
                        })
                        ->where('processed', 0)
                        ->where('canceled', 0)
                        ->where('id', '>', $queueItem->id)
                        ->update([
                            'time_start' => DB::raw("GREATEST({$now}, time_start - {$diff})"),
                            'time_end' => DB::raw("GREATEST({$now}, time_end - {$diff})"),
                        ]);
                    ResearchQueueService::clearCache($user->id);
                }

                $player->updateResearchQueue();
            } elseif ($category === 'fields_planet' || $nameKey === 'fields_planet' || str_contains($nameKey, 'fields_planet') || ((str_contains($nameKey, 'plan') || str_contains($nameKey, 'planet')) && !str_contains($nameKey, 'moon') && !str_contains($nameKey, 'lunaire'))) {
                if ($planet->isMoon()) {
                    return [
                        'success' => false,
                        'message' => 'L\'extension planétaire ne peut être activée que sur une planète.',
                    ];
                }

                $bonus = match ($item['tier_key'] ?? '') {
                    'platinum' => 20,
                    'gold' => 15,
                    'silver' => 9,
                    'bronze' => 4,
                    default => 4,
                };

                $planetModel = Planet::find($planet->getPlanetId());
                if ($planetModel !== null) {
                    $planetModel->field_max += $bonus;
                    $planetModel->save();
                    $planet->reloadPlanet();
                }
            } elseif ($category === 'fields_moon' || $nameKey === 'fields_moon' || str_contains($nameKey, 'fields_moon') || (str_contains($nameKey, 'lunaire') || str_contains($nameKey, 'moon')) && !str_contains($nameKey, 'moons') && !str_contains($nameKey, 'm_o_o_n_s')) {
                if (!$planet->isMoon()) {
                    return [
                        'success' => false,
                        'message' => 'L\'extension lunaire ne peut être activée que sur une lune.',
                    ];
                }

                $bonus = match ($item['tier_key'] ?? '') {
                    'platinum' => 8,
                    'gold' => 6,
                    'silver' => 4,
                    'bronze' => 2,
                    default => 2,
                };

                $planetModel = Planet::find($planet->getPlanetId());
                if ($planetModel !== null) {
                    $planetModel->field_max += $bonus;
                    $planetModel->save();
                    $planet->reloadPlanet();
                }
            } elseif ($category === 'resources_metal' || str_starts_with($nameKey, 'pack_metal') || str_starts_with($nameKey, 'lot_de_m')) {
                $storage = $planet->metalStorage()->get();
                $current = $planet->metal()->get();
                $toAdd = max(0, $storage - $current);
                $planet->addResources(new Resources($toAdd, 0, 0, 0));
            } elseif ($category === 'resources_crystal' || str_starts_with($nameKey, 'pack_crystal') || str_starts_with($nameKey, 'lot_de_c')) {
                $storage = $planet->crystalStorage()->get();
                $current = $planet->crystal()->get();
                $toAdd = max(0, $storage - $current);
                $planet->addResources(new Resources(0, $toAdd, 0, 0));
            } elseif ($category === 'resources_deuterium' || str_starts_with($nameKey, 'pack_deuterium') || str_starts_with($nameKey, 'lot_de_d')) {
                $storage = $planet->deuteriumStorage()->get();
                $current = $planet->deuterium()->get();
                $toAdd = max(0, $storage - $current);
                $planet->addResources(new Resources(0, 0, $toAdd, 0));
            } elseif ($category === 'resources_full' || str_starts_with($nameKey, 'pack_full') || str_starts_with($nameKey, 'lot_de_ressources')) {
                $toAddMetal = max(0, $planet->metalStorage()->get() - $planet->metal()->get());
                $toAddCrystal = max(0, $planet->crystalStorage()->get() - $planet->crystal()->get());
                $toAddDeut = max(0, $planet->deuteriumStorage()->get() - $planet->deuterium()->get());
                $planet->addResources(new Resources($toAddMetal, $toAddCrystal, $toAddDeut, 0));
            } elseif (str_contains($nameKey, 'booster') || str_starts_with($category, 'booster') || in_array($nameKey, ['metal_booster', 'crystal_booster', 'deuterium_booster', 'energy_booster'])) {
                $itemType = match (true) {
                    str_contains($nameKey, 'energy') || str_contains($nameKey, 'energie') || str_contains($nameKey, 'nergie') || str_contains($nameKey, 'énergie') => 'booster_energy',
                    str_contains($nameKey, 'deuterium') || str_contains($nameKey, 'deut__rium') || str_contains($nameKey, 'deut_rium') || str_contains($nameKey, 'deutérium') => 'booster_deuterium',
                    str_contains($nameKey, 'crystal') || str_contains($nameKey, 'cristal') => 'booster_crystal',
                    str_contains($nameKey, 'metal') || str_contains($nameKey, 'm__tal') || str_contains($nameKey, 'm_tal') || str_contains($nameKey, 'métal') => 'booster_metal',
                    default => 'booster_metal',
                };

                $tierKey = $item['tier_key'] ?? 'bronze';
                if ($itemType === 'booster_energy') {
                    $percentage = match ($tierKey) {
                        'platinum' => 80,
                        'gold' => 60,
                        'silver' => 40,
                        'bronze' => 20,
                        default => 20,
                    };
                } else {
                    $percentage = match ($tierKey) {
                        'platinum' => 40,
                        'gold' => 30,
                        'silver' => 20,
                        'bronze' => 10,
                        default => 10,
                    };
                }

                if (preg_match('/\+(\d+)%/', ($item['description'] ?? '') . ' ' . ($item['effect'] ?? ''), $pm)) {
                    $percentage = (int)$pm[1];
                }

                $durationSeconds = $this->durationToSeconds($item['duration'] ?? '7d');
                if ($durationSeconds <= 0) {
                    $durationSeconds = 7 * 86400;
                }

                $existing = PlanetActiveItem::where('planet_id', $planet->getPlanetId())
                    ->where('item_type', $itemType)
                    ->where('time_end', '>', $now)
                    ->lockForUpdate()
                    ->first();

                if ($existing !== null) {
                    $existing->percentage = max($existing->percentage, $percentage);
                    $existing->time_end = max($existing->time_end, $now) + $durationSeconds;
                    $existing->tier = $tierKey;
                    $existing->item_ref = $itemRef;
                    $existing->save();
                } else {
                    PlanetActiveItem::create([
                        'planet_id' => $planet->getPlanetId(),
                        'user_id' => $user->id,
                        'item_ref' => $itemRef,
                        'item_type' => $itemType,
                        'tier' => $tierKey,
                        'percentage' => $percentage,
                        'time_start' => $now,
                        'time_end' => $now + $durationSeconds,
                    ]);
                }

                $planet->updateResourceProductionStats();
            } elseif (str_contains($nameKey, 'terraformeur')) {
                $planetModel = Planet::find($planet->getPlanetId());
                if ($planetModel !== null) {
                    $planetModel->field_max += 5;
                    $planetModel->save();
                    $planet->reloadPlanet();
                }
            } elseif (str_contains($nameKey, 'classe') || $category === 'classes') {
                $characterClass = match (true) {
                    str_contains($nameKey, 'collector') || str_contains($nameKey, 'collecteur') => CharacterClass::COLLECTOR,
                    str_contains($nameKey, 'general') || str_contains($nameKey, 'g_n_ral') => CharacterClass::GENERAL,
                    str_contains($nameKey, 'discoverer') || str_contains($nameKey, 'explorateur') => CharacterClass::DISCOVERER,
                    default => null,
                };

                if ($characterClass !== null) {
                    $userModel = User::find($user->id);
                    if ($userModel !== null) {
                        $userModel->character_class = $characterClass->value;
                        $userModel->save();
                        $player->load($user->id);
                    }
                }
            } elseif (str_contains($nameKey, 'artefact')) {
                $planet->save();
            } elseif (str_contains($nameKey, 'm_o_o_n_s') || str_contains($nameKey, 'moons') || $category === 'moons') {
                if ($planet->isMoon()) {
                    return [
                        'success' => false,
                        'message' => 'Impossible d\'activer un objet M.O.O.N.S. sur une lune.',
                    ];
                }

                if ($planet->hasMoon()) {
                    return [
                        'success' => false,
                        'message' => 'Cette planète possède déjà une lune.',
                    ];
                }

                $moonChance = 20;
                $debrisAmount = 2000000;
                $roll = mt_rand(1, 100);

                if ($roll <= $moonChance) {
                    /** @var PlanetServiceFactory $planetServiceFactory */
                    $planetServiceFactory = resolve(PlanetServiceFactory::class);
                    $moon = $planetServiceFactory->createMoonForPlanet($planet, $debrisAmount, $moonChance);
                    $moonSize = $moon->getPlanetDiameter();
                    $player->load($user->id);

                    $customMessage = "Une lune de {$moonSize} km s'est formée avec succès autour de votre planète !";
                } else {
                    $customMessage = "La tentative M.O.O.N.S. n'a pas permis la formation d'une lune cette fois-ci (20% de chance).";
                }
            } elseif (str_contains($nameKey, 'ferrailleur') || $category === 'scrap') {
                $planet->save();
            } elseif (str_contains($nameKey, 'slot') || str_contains($nameKey, 'turbo') || $category === 'fleets') {
                $planet->save();
            } else {
                return [
                    'success' => false,
                    'message' => 'Type d\'objet non reconnu.',
                ];
            }

            // Deduct item atomically within the same transaction
            $userItem->amount -= 1;
            if ($userItem->amount <= 0) {
                $userItem->delete();
            } else {
                $userItem->save();
            }

            return [
                'success' => true,
                'message' => $customMessage ?? "Objet activé avec succès !",
            ];
        }, 5);

        return $result;
    }

    /**
     * Sanitize active item records and correct misclassified item_type or percentage.
     *
     * @param PlanetActiveItem $activeItem
     * @return void
     */
    public function sanitizeActiveItem(PlanetActiveItem $activeItem): void
    {
        $itemDef = $this->getItemByRef($activeItem->item_ref);
        if ($itemDef === null) {
            return;
        }

        $nameKey = $itemDef['name_key'] ?? '';
        $correctType = match (true) {
            str_contains($nameKey, 'energy') || str_contains($nameKey, 'energie') || str_contains($nameKey, 'nergie') || str_contains($nameKey, 'énergie') => 'booster_energy',
            str_contains($nameKey, 'deuterium') || str_contains($nameKey, 'deut__rium') || str_contains($nameKey, 'deut_rium') || str_contains($nameKey, 'deutérium') => 'booster_deuterium',
            str_contains($nameKey, 'crystal') || str_contains($nameKey, 'cristal') => 'booster_crystal',
            str_contains($nameKey, 'metal') || str_contains($nameKey, 'm__tal') || str_contains($nameKey, 'm_tal') || str_contains($nameKey, 'métal') => 'booster_metal',
            default => $activeItem->item_type,
        };

        $changed = false;
        if ($activeItem->item_type !== $correctType) {
            $activeItem->item_type = $correctType;
            $changed = true;
        }

        if ($changed) {
            $activeItem->save();
        }
    }
}
