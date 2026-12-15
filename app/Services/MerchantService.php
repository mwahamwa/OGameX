<?php

namespace OGame\Services;

use Exception;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use OGame\Enums\DarkMatterTransactionType;
use OGame\Models\Planet;
use OGame\Models\Resources;
use RuntimeException;

/**
 * Class MerchantService
 *
 * Handles all merchant-related operations including:
 * - Calculating trade rates
 * - Executing resource trades
 * - Managing dark matter costs
 *
 * @package OGame\Services
 */
class MerchantService
{
    /**
     * Dark matter cost to call a merchant.
     */
    public const DARK_MATTER_COST = 3500;

    /**
     * Minimum resource amount offered per daily production pack.
     */
    public const DAILY_PACK_MIN_AMOUNT = 10000;

    /**
     * Minimum dark matter cost per resource in a daily production pack.
     */
    public const DAILY_PACK_MIN_DM_COST = 2500;

    /**
     * Call a merchant.
     *
     * @param PlayerService $player
     * @param string $merchantType ('metal', 'crystal', or 'deuterium')
     * @return array{success: bool, message: string, tradeRates?: array{give: string, receive: array<string, array{rate: float, display: string}>}}
     * @throws Exception
     */
    public static function callMerchant(PlayerService $player, string $merchantType): array
    {
        // Validate merchant type
        if (!in_array($merchantType, ['metal', 'crystal', 'deuterium'])) {
            throw new Exception('Invalid merchant type.');
        }

        // Check if player has enough dark matter
        $user = $player->getUser();
        if ($user->dark_matter < self::DARK_MATTER_COST) {
            return [
                'success' => false,
                'message' => __('t_merchant.error.trade.insufficient_dark_matter', ['cost' => number_format(self::DARK_MATTER_COST)]),
            ];
        }

        // Deduct dark matter cost atomically using DarkMatterService to prevent race conditions
        try {
            $darkMatterService = resolve(DarkMatterService::class);
            $darkMatterService->debit($user, self::DARK_MATTER_COST, 'merchant_call', 'Called ' . $merchantType . ' merchant');
        } catch (Exception $e) {
            return [
                'success' => false,
                'message' => __('t_merchant.error.trade.insufficient_dark_matter', ['cost' => number_format(self::DARK_MATTER_COST)]),
            ];
        }

        // Generate trade rates for this merchant call
        $tradeRates = self::generateTradeRates($merchantType);

        return [
            'success' => true,
            'message' => __('t_merchant.success.merchant_called'),
            'tradeRates' => $tradeRates,
        ];
    }

    /**
     * Generate randomized trade rates for a merchant.
     * Based on OGame mechanics: The resource being sold always has its maximum value.
     * The two resources you can receive have variable rates with weighted probabilities.
     *
     * Rates follow a triangular distribution:
     * - Metal: 2.10 to 3.00 (sold resource always 3.00)
     * - Crystal: 1.40 to 2.00 (sold resource always 2.00)
     * - Deuterium: 0.70 to 1.00 (sold resource always 1.00)
     *
     * The median rate is 2.70:1.80:0.90, with 3.00:2.00:1.00 having highest probability (14.97%).
     *
     * @param string $merchantType
     * @return array{give: string, receive: array<string, array{rate: float, display: string}>}
     */
    public static function generateTradeRates(string $merchantType): array
    {
        $rates = [];
        $rates['give'] = $merchantType;
        $rates['receive'] = [];

        // The merchant takes the specified resource type and gives the other two
        $receiveTypes = array_diff(['metal', 'crystal', 'deuterium'], [$merchantType]);

        foreach ($receiveTypes as $receiveType) {
            // Generate a random rate using weighted triangular distribution
            $rate = self::generateWeightedRate($receiveType);

            $rates['receive'][$receiveType] = [
                'rate' => round($rate, 2),  // Display with 2 decimal places
                'display' => self::formatTradeRate($merchantType, $receiveType, $rate),
            ];
        }

        return $rates;
    }

    /**
     * Generate a weighted random rate for a resource type.
     * Uses triangular distribution where 3.00:2.00:1.00 has the highest probability (14.97%).
     *
     * Rate ranges:
     * - Metal: 2.10 to 3.00 (in 0.03 increments)
     * - Crystal: 1.40 to 2.00 (in 0.02 increments)
     * - Deuterium: 0.70 to 1.00 (in 0.01 increments)
     *
     * @param string $resourceType
     * @return float
     */
    private static function generateWeightedRate(string $resourceType): float
    {
        // Define rate ranges and increments based on resource type
        $ranges = [
            'metal' => ['min' => 2.10, 'max' => 3.00, 'increment' => 0.03],
            'crystal' => ['min' => 1.40, 'max' => 2.00, 'increment' => 0.02],
            'deuterium' => ['min' => 0.70, 'max' => 1.00, 'increment' => 0.01],
        ];

        $range = $ranges[$resourceType];
        $min = $range['min'];
        $max = $range['max'];
        $increment = $range['increment'];

        // Calculate number of steps
        $steps = round(($max - $min) / $increment);

        // Generate weights for triangular distribution
        // Weights increase from 1 to (steps+1), then decrease symmetrically
        // The maximum value has the highest weight
        $weights = [];
        $totalWeight = 0;

        for ($i = 0; $i <= $steps; $i++) {
            // Triangular distribution: weight increases to middle, then decreases
            // Maximum value (at $i = $steps) gets highest weight
            if ($i <= $steps / 2) {
                $weight = $i + 1;
            } else {
                $weight = $steps - $i + 1;
            }

            // Maximum value (3.00, 2.00, 1.00) gets extra weight for 14.97% probability
            if ($i == $steps) {
                $weight = round($weight * 3.14);  // Boost to achieve ~15% probability
            }

            $weights[$i] = $weight;
            $totalWeight += $weight;
        }

        // Select a random weighted index
        $randomValue = rand(1, (int)$totalWeight);
        $cumulativeWeight = 0;

        foreach ($weights as $index => $weight) {
            $cumulativeWeight += $weight;
            if ($randomValue <= $cumulativeWeight) {
                return round($min + ($index * $increment), 2);
            }
        }

        // Fallback (should never reach here)
        return $max;
    }

    /**
     * Get the base rate for a resource type.
     * Base rates represent relative resource values: Metal=3, Crystal=2, Deuterium=1
     *
     * @param string $resourceType
     * @return float
     */
    public static function getBaseRate(string $resourceType): float
    {
        return match ($resourceType) {
            'metal' => 3.00,
            'crystal' => 2.00,
            'deuterium' => 1.00,
            default => 1.00,
        };
    }

    /**
     * Format a trade rate for display (e.g., "1,000 deuterium = 2,400 metal").
     *
     * @param string $giveType
     * @param string $receiveType
     * @param float $rate
     * @return string
     */
    private static function formatTradeRate(string $giveType, string $receiveType, float $rate): string
    {
        $baseAmount = 1000;
        $giveRate = self::getBaseRate($giveType);
        $receiveAmount = (int)round($baseAmount * $rate / $giveRate);

        return number_format($baseAmount) . ' ' . ucfirst($giveType) .
               ' = ' .
               number_format($receiveAmount) . ' ' . ucfirst($receiveType);
    }

    /**
     * Execute a resource trade with the merchant.
     *
     * Exchange rate is fetched from the server-side cache to prevent frontend spoofing.
     * Supports trading into multiple receive resources in a single transaction.
     *
     * @param PlayerService $player
     * @param PlanetService $planet
     * @param string $giveResource
     * @param array<string, int> $receiveResources Map of resource name => desired amount to receive
     * @param int $giveAmount Maximum amount of give_resource the player is willing to spend
     * @return array{success: bool, message: string, given?: int, received?: array<string, int>}
     */
    public static function executeTrade(
        PlayerService $player,
        PlanetService $planet,
        string $giveResource,
        array $receiveResources,
        int $giveAmount
    ): array {
        $validResources = ['metal', 'crystal', 'deuterium'];

        if (!in_array($giveResource, $validResources)) {
            return [
                'success' => false,
                'message' => __('t_merchant.error.trade.invalid_resource_type'),
            ];
        }

        if (empty($receiveResources)) {
            return [
                'success' => false,
                'message' => __('t_merchant.error.trade.invalid_resource_type'),
            ];
        }

        $cacheKey = 'active_merchant_' . $player->getId();

        try {
            /** @var array{success: bool, message: string, given?: int, received?: array<string, int>} $tradeResult */
            $tradeResult = Cache::lock('merchant_trade:' . $player->getId(), 10)->block(5, function () use (
                $cacheKey,
                $planet,
                $giveResource,
                $receiveResources,
                $giveAmount,
                $validResources
            ): array {
                // Atomically claim the one-time merchant; restore it if validation or execution fails.
                $activeMerchant = Cache::pull($cacheKey);
                if (!$activeMerchant) {
                    return [
                        'success' => false,
                        'message' => __('t_merchant.error.trade.no_active_merchant'),
                    ];
                }

                $restoreMerchant = static function () use ($cacheKey, $activeMerchant): void {
                    Cache::forever($cacheKey, $activeMerchant);
                };

                // Verify the merchant type matches the give resource
                if ($activeMerchant['type'] !== $giveResource) {
                    $restoreMerchant();
                    return [
                        'success' => false,
                        'message' => __('t_merchant.error.trade.merchant_type_mismatch'),
                    ];
                }

                $giveRate = self::getBaseRate($giveResource);

                try {
                    /** @var array{success: bool, message: string, given?: int, received?: array<string, int>} $txResult */
                    $txResult = DB::transaction(function () use (
                        $planet,
                        $giveResource,
                        $receiveResources,
                        $giveAmount,
                        $validResources,
                        $activeMerchant,
                        $giveRate
                    ): array {
                        // Lock planet row so concurrent trades/arrivals cannot double-spend resources or overflow storage
                        Planet::where('id', $planet->getPlanetId())->lockForUpdate()->firstOrFail();
                        $planet->reloadPlanet();
                        $currentResources = $planet->getResources();

                        $tradePlan = [];
                        foreach ($receiveResources as $receiveResource => $desiredAmount) {
                            if (!in_array($receiveResource, $validResources)) {
                                return [
                                    'success' => false,
                                    'message' => __('t_merchant.error.trade.invalid_resource_type'),
                                ];
                            }

                            if (!isset($activeMerchant['trade_rates']['receive'][$receiveResource])) {
                                return [
                                    'success' => false,
                                    'message' => __('t_merchant.error.trade.invalid_resource_type'),
                                ];
                            }

                            $receiveRate = $activeMerchant['trade_rates']['receive'][$receiveResource]['rate'];
                            $exchangeRate = $receiveRate / $giveRate;

                            $storageCapacity = $planet->{$receiveResource . 'Storage'}()->get();
                            $currentReceiveAmount = $currentResources->{$receiveResource}->get();
                            $availableStorage = max(0, (int)floor($storageCapacity - $currentReceiveAmount));
                            $receiveAmount = min((int)$desiredAmount, $availableStorage);

                            if ($receiveAmount <= 0) {
                                continue;
                            }

                            $giveCost = (int)ceil($receiveAmount / $exchangeRate);
                            $tradePlan[$receiveResource] = [
                                'receive' => $receiveAmount,
                                'give_cost' => $giveCost,
                            ];
                        }

                        if (empty($tradePlan)) {
                            return [
                                'success' => false,
                                'message' => __('t_merchant.error.trade.storage_full', [
                                    'resource' => implode(', ', array_keys($receiveResources)),
                                ]),
                            ];
                        }

                        $totalGiveCost = array_sum(array_column($tradePlan, 'give_cost'));
                        $effectiveBudget = min($giveAmount, (int)floor($currentResources->{$giveResource}->get()));

                        if ($totalGiveCost > $effectiveBudget) {
                            if ($effectiveBudget <= 0) {
                                return [
                                    'success' => false,
                                    'message' => __('t_merchant.error.trade.not_enough_resource', [
                                        'resource' => $giveResource,
                                        'have' => number_format((int)floor($currentResources->{$giveResource}->get())),
                                        'need' => number_format($totalGiveCost),
                                    ]),
                                ];
                            }

                            $scaleFactor = $effectiveBudget / $totalGiveCost;
                            $newTotalCost = 0;
                            foreach ($tradePlan as $res => &$data) {
                                $data['receive'] = max(1, (int)floor($data['receive'] * $scaleFactor));
                                $exchangeRate = $activeMerchant['trade_rates']['receive'][$res]['rate'] / $giveRate;
                                $data['give_cost'] = (int)ceil($data['receive'] / $exchangeRate);
                                $newTotalCost += $data['give_cost'];
                            }
                            unset($data);

                            while ($newTotalCost > $effectiveBudget && !empty($tradePlan)) {
                                $lastRes = array_key_last($tradePlan);
                                $exchangeRate = $activeMerchant['trade_rates']['receive'][$lastRes]['rate'] / $giveRate;
                                $tradePlan[$lastRes]['receive']--;
                                if ($tradePlan[$lastRes]['receive'] <= 0) {
                                    $newTotalCost -= $tradePlan[$lastRes]['give_cost'];
                                    unset($tradePlan[$lastRes]);
                                    continue;
                                }
                                $oldCost = $tradePlan[$lastRes]['give_cost'];
                                $tradePlan[$lastRes]['give_cost'] = (int)ceil($tradePlan[$lastRes]['receive'] / $exchangeRate);
                                $newTotalCost -= ($oldCost - $tradePlan[$lastRes]['give_cost']);
                            }

                            if (empty($tradePlan)) {
                                return [
                                    'success' => false,
                                    'message' => __('t_merchant.error.trade.not_enough_resource', [
                                        'resource' => $giveResource,
                                        'have' => number_format($effectiveBudget),
                                        'need' => number_format($totalGiveCost),
                                    ]),
                                ];
                            }

                            $totalGiveCost = $newTotalCost;
                        }

                        $deductResources = new Resources(
                            $giveResource === 'metal' ? $totalGiveCost : 0,
                            $giveResource === 'crystal' ? $totalGiveCost : 0,
                            $giveResource === 'deuterium' ? $totalGiveCost : 0
                        );
                        $planet->deductResources($deductResources, true);

                        $receivedAmounts = [];
                        foreach ($tradePlan as $receiveResource => $data) {
                            $addResources = new Resources(
                                $receiveResource === 'metal' ? $data['receive'] : 0,
                                $receiveResource === 'crystal' ? $data['receive'] : 0,
                                $receiveResource === 'deuterium' ? $data['receive'] : 0
                            );
                            $planet->addResources($addResources, true);
                            $receivedAmounts[$receiveResource] = $data['receive'];
                        }

                        return [
                            'success' => true,
                            'message' => __('t_merchant.success.trade_completed'),
                            'given' => $totalGiveCost,
                            'received' => $receivedAmounts,
                        ];
                    }, 5);

                    if (!$txResult['success']) {
                        $restoreMerchant();
                    }

                    return $txResult;
                } catch (RuntimeException) {
                    $restoreMerchant();
                    return [
                        'success' => false,
                        'message' => __('t_merchant.error.trade.not_enough_resource', [
                            'resource' => $giveResource,
                            'have' => '0',
                            'need' => number_format($giveAmount),
                        ]),
                    ];
                } catch (Exception $e) {
                    $restoreMerchant();
                    return [
                        'success' => false,
                        'message' => __('t_merchant.error.trade.execution_failed', ['error' => $e->getMessage()]),
                    ];
                }
            });

            return $tradeResult;
        } catch (LockTimeoutException) {
            return [
                'success' => false,
                'message' => __('t_merchant.error.trade.no_active_merchant'),
            ];
        }
    }

    /**
     * Add expedition merchant bonus to player.
     * Expeditions only call RESOURCE TRADERS (metal/crystal/deuterium), never scrap merchants.
     *
     * Behavior:
     * - If no active resource trader: Call a random resource trader for free
     * - If active resource trader exists: Keep same type, potentially improve rates (never worsen)
     *
     * @param PlayerService $player
     * @return array{improved: bool, merchant_type: string, called_new: bool}
     */
    public static function addExpeditionBonus(PlayerService $player): array
    {
        // Check if there's an active resource trader in cache (persists across sessions)
        $cacheKey = 'active_merchant_' . $player->getId();
        $activeMerchant = cache()->get($cacheKey);

        if ($activeMerchant) {
            // Merchant already active - keep same type but potentially improve rates
            $merchantType = $activeMerchant['type'];
            $currentRates = $activeMerchant['trade_rates'];

            // Generate new rates for the same merchant type
            $newRates = self::generateTradeRates($merchantType);

            // Check if new rates are better for ALL receive resources
            $improved = false;
            foreach ($newRates['receive'] as $receiveResource => $rateData) {
                $currentRate = $currentRates['receive'][$receiveResource]['rate'] ?? 0;
                $newRate = $rateData['rate'];

                // Better rate = higher exchange rate (you get more)
                if ($newRate > $currentRate) {
                    $improved = true;
                    // Update to the better rate
                    $currentRates['receive'][$receiveResource] = $rateData;
                }
                // If any rate is worse, keep the old rate (don't update)
            }

            if ($improved) {
                // Update cache with improved rates (persists until used/replaced)
                cache()->forever($cacheKey, [
                    'type' => $merchantType,
                    'trade_rates' => $currentRates,
                    'called_at' => $activeMerchant['called_at'],
                ]);
            }

            return [
                'improved' => $improved,
                'merchant_type' => $merchantType,
                'called_new' => false,
            ];
        } else {
            // No active merchant - call a random RESOURCE TRADER for free
            // Expeditions ONLY call resource traders, never scrap merchants
            $resourceTypes = ['metal', 'crystal', 'deuterium'];
            $merchantType = $resourceTypes[array_rand($resourceTypes)];

            // Generate trade rates
            $tradeRates = self::generateTradeRates($merchantType);

            // Store in cache (no dark matter cost for expedition merchants, persists until used/replaced)
            cache()->forever($cacheKey, [
                'type' => $merchantType,
                'trade_rates' => $tradeRates,
                'called_at' => time(),
            ]);

            return [
                'improved' => false,
                'merchant_type' => $merchantType,
                'called_new' => true,
            ];
        }
    }

    /**
     * Compute the daily production resource packs offered in "Get more resources".
     *
     * @return array<string, mixed>
     */
    public static function getDailyProductionPackages(PlayerService $player): array
    {
        $hourlyMetal = 0.0;
        $hourlyCrystal = 0.0;
        $hourlyDeuterium = 0.0;

        foreach ($player->planets->all() as $planet) {
            if ($planet->isPlanet()) {
                $hourlyMetal += $planet->getMetalProductionPerHour();
                $hourlyCrystal += $planet->getCrystalProductionPerHour();
                $hourlyDeuterium += $planet->getDeuteriumProductionPerHour();
            }
        }

        $dailyAmounts = [
            'metal' => max(self::DAILY_PACK_MIN_AMOUNT, (int) floor($hourlyMetal * 24)),
            'crystal' => max(self::DAILY_PACK_MIN_AMOUNT, (int) floor($hourlyCrystal * 24)),
            'deuterium' => max(self::DAILY_PACK_MIN_AMOUNT, (int) floor($hourlyDeuterium * 24)),
        ];

        $basePrices = [
            'metal' => max(self::DAILY_PACK_MIN_DM_COST, min(120000, (int) round($dailyAmounts['metal'] / 20))),
            'crystal' => max(self::DAILY_PACK_MIN_DM_COST, min(120000, (int) round($dailyAmounts['crystal'] / 12))),
            'deuterium' => max(self::DAILY_PACK_MIN_DM_COST, min(120000, (int) round($dailyAmounts['deuterium'] / 8))),
        ];

        $currentPlanet = $player->planets->current();
        $freeStorage = [
            'metal' => max(0, (int) floor($currentPlanet->metalStorage()->get() - $currentPlanet->metal()->get())),
            'crystal' => max(0, (int) floor($currentPlanet->crystalStorage()->get() - $currentPlanet->crystal()->get())),
            'deuterium' => max(0, (int) floor($currentPlanet->deuteriumStorage()->get() - $currentPlanet->deuterium()->get())),
        ];

        $packages = [];
        $singleSpecs = [
            'pack_metal' => ['metal'],
            'pack_crystal' => ['crystal'],
            'pack_deuterium' => ['deuterium'],
            'pack_all' => ['metal', 'crystal', 'deuterium'],
        ];

        foreach ($singleSpecs as $uuid => $resList) {
            $isBundle = ($uuid === 'pack_all');
            $amounts = [];
            $prices = [];
            $isResourceCapped = [];
            $isCapped = false;
            $totalCost = 0;

            foreach ($resList as $res) {
                $amount = $dailyAmounts[$res];
                $price = $isBundle
                    ? max(self::DAILY_PACK_MIN_DM_COST, (int) round($basePrices[$res] * 0.9))
                    : $basePrices[$res];
                $capped = $amount > $freeStorage[$res];
                if ($capped) {
                    $isCapped = true;
                }
                $amounts[$res] = $amount;
                $prices[$res] = $price;
                $isResourceCapped[$res] = $capped;
                $totalCost += $price;
            }

            $packages[$uuid] = [
                'uuid' => $uuid,
                'resources' => $resList,
                'amounts' => $amounts,
                'prices' => $prices,
                'total_cost' => $totalCost,
                'min_cost' => self::DAILY_PACK_MIN_DM_COST,
                'is_resource_capped' => $isResourceCapped,
                'is_capped' => $isCapped,
                'is_buyable' => true,
            ];
        }

        return [
            'daily_amounts' => $dailyAmounts,
            'free_storage' => $freeStorage,
            'packages' => $packages,
        ];
    }

    /**
     * Purchase a daily production resource pack with Dark Matter and credit it to the active planet.
     *
     * @param array<string, mixed> $userInputAmounts
     * @return array<string, mixed>
     */
    public static function buyDailyProductionPackage(PlayerService $player, string $itemUuid, array $userInputAmounts = []): array
    {
        $catalog = self::getDailyProductionPackages($player);
        $packages = $catalog['packages'];

        if (!isset($packages[$itemUuid])) {
            throw new Exception(__('t_merchant.pack_invalid'));
        }

        $package = $packages[$itemUuid];
        $chosenAmounts = [];
        $totalCost = 0;

        foreach ($package['resources'] as $res) {
            $maxAmount = (int) $package['amounts'][$res];
            $fullPrice = (int) $package['prices'][$res];
            if (array_key_exists($res, $userInputAmounts)) {
                $rawAmount = (int) preg_replace('/[^0-9]/', '', (string) $userInputAmounts[$res]);
                $chosenAmount = max(0, min($maxAmount, $rawAmount));
            } else {
                $chosenAmount = $maxAmount;
            }

            $chosenAmounts[$res] = $chosenAmount;
            if ($chosenAmount > 0) {
                $resPrice = (int) round($fullPrice * $chosenAmount / max(1, $maxAmount));
                if ($resPrice < self::DAILY_PACK_MIN_DM_COST) {
                    $resPrice = self::DAILY_PACK_MIN_DM_COST;
                }
                $totalCost += $resPrice;
            }
        }

        if (array_sum($chosenAmounts) <= 0 || $totalCost <= 0) {
            throw new Exception(__('t_merchant.pack_empty_amount'));
        }

        $user = $player->getUser();
        if ($user->dark_matter < $totalCost) {
            throw new Exception(__('t_merchant.not_enough_dark_matter'));
        }

        $planet = $player->planets->current();
        $added = ['metal' => 0, 'crystal' => 0, 'deuterium' => 0];

        DB::transaction(function () use ($user, $planet, $chosenAmounts, $totalCost, $itemUuid, &$added): void {
            Planet::where('id', $planet->getPlanetId())->lockForUpdate()->firstOrFail();
            $planet->reloadPlanet();

            $freeMetal = max(0, (int) floor($planet->metalStorage()->get() - $planet->metal()->get()));
            $freeCrystal = max(0, (int) floor($planet->crystalStorage()->get() - $planet->crystal()->get()));
            $freeDeut = max(0, (int) floor($planet->deuteriumStorage()->get() - $planet->deuterium()->get()));

            $added['metal'] = min((int) ($chosenAmounts['metal'] ?? 0), $freeMetal);
            $added['crystal'] = min((int) ($chosenAmounts['crystal'] ?? 0), $freeCrystal);
            $added['deuterium'] = min((int) ($chosenAmounts['deuterium'] ?? 0), $freeDeut);

            $toAdd = new Resources($added['metal'], $added['crystal'], $added['deuterium'], 0);
            if (!$toAdd->any()) {
                throw new Exception(__('t_merchant.pack_empty_amount'));
            }

            $darkMatterService = resolve(DarkMatterService::class);
            $darkMatterService->debit(
                $user,
                $totalCost,
                DarkMatterTransactionType::RESOURCE_PURCHASE->value,
                'Purchased daily production package: ' . $itemUuid
            );

            $planet->addResources($toAdd);
        }, 5);

        return [
            'status' => 'success',
            'message' => __('t_merchant.pack_purchased_success'),
            'cost' => $totalCost,
            'added' => $added,
        ];
    }
}
