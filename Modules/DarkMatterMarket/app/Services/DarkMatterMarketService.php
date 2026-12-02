<?php

namespace Modules\DarkMatterMarket\Services;

use OGame\Enums\DarkMatterTransactionType;
use OGame\Models\Resources;
use OGame\Services\DarkMatterService;
use OGame\Services\PlanetService;
use OGame\Services\PlayerService;

class DarkMatterMarketService
{
    /**
     * Predefined Dark Matter packs available for purchase with planet resources.
     *
     * @var array<string, array{name_key: string, dark_matter: int}>
     */
    public const DM_PACKS = [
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
     * @return array{metal: int, crystal: int, deuterium: int}
     */
    public function calculateResourceCost(int $darkMatter, string $paymentMode, int $economySpeed): array
    {
        $economySpeed = max(1, $economySpeed);

        return match ($paymentMode) {
            'crystal' => ['metal' => 0, 'crystal' => $darkMatter * 50 * $economySpeed, 'deuterium' => 0],
            'deuterium' => ['metal' => 0, 'crystal' => 0, 'deuterium' => $darkMatter * 25 * $economySpeed],
            'mix' => [
                'metal' => (int) ceil(($darkMatter * 100 / 3) * $economySpeed),
                'crystal' => (int) ceil(($darkMatter * 50 / 3) * $economySpeed),
                'deuterium' => (int) ceil(($darkMatter * 25 / 3) * $economySpeed),
            ],
            default => ['metal' => $darkMatter * 100 * $economySpeed, 'crystal' => 0, 'deuterium' => 0],
        };
    }

    /**
     * Build pack catalog with calculated resource costs for the given economy speed.
     *
     * @return array<string, array{id: string, name_key: string, dark_matter: int, costs: array<string, array{metal: int, crystal: int, deuterium: int}>}>
     */
    public function buildPacks(int $economySpeed): array
    {
        $packs = [];
        foreach (self::DM_PACKS as $packId => $pack) {
            $dm = $pack['dark_matter'];
            $packs[$packId] = [
                'id' => $packId,
                'name_key' => $pack['name_key'],
                'dark_matter' => $dm,
                'costs' => [
                    'metal' => $this->calculateResourceCost($dm, 'metal', $economySpeed),
                    'crystal' => $this->calculateResourceCost($dm, 'crystal', $economySpeed),
                    'deuterium' => $this->calculateResourceCost($dm, 'deuterium', $economySpeed),
                    'mix' => $this->calculateResourceCost($dm, 'mix', $economySpeed),
                ],
            ];
        }

        return $packs;
    }

    /**
     * Credit Dark Matter for a pack after deducting resources from planet.
     */
    public function creditPackPurchase(PlayerService $player, PlanetService $planet, DarkMatterService $darkMatterService, string $packKey, string $resourceType, int $dmAmount, Resources $cost): void
    {
        $planet->deductResources($cost, true);
        $darkMatterService->credit(
            $player->getUser(),
            $dmAmount,
            DarkMatterTransactionType::RESOURCE_PURCHASE->value,
            "Purchased {$dmAmount} Dark Matter pack ({$packKey}) with {$resourceType} on planet {$planet->getPlanetId()}"
        );
        $player->getUser()->refresh();
    }

    /**
     * Convert custom planet resources into Dark Matter.
     */
    public function convertResourcesToDarkMatter(PlayerService $player, PlanetService $planet, DarkMatterService $darkMatterService, Resources $cost, int $dmAmount): void
    {
        $metal = (int) $cost->metal->get();
        $crystal = (int) $cost->crystal->get();
        $deuterium = (int) $cost->deuterium->get();

        $planet->deductResources($cost, true);
        $darkMatterService->credit(
            $player->getUser(),
            $dmAmount,
            DarkMatterTransactionType::RESOURCE_PURCHASE->value,
            "Converted resources ({$metal} metal, {$crystal} crystal, {$deuterium} deut) to {$dmAmount} Dark Matter on planet {$planet->getPlanetId()}"
        );
        $player->getUser()->refresh();
    }
}
