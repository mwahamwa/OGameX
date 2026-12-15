<?php

namespace Modules\ShipArchitect\Services;

use Exception;
use Modules\ShipArchitect\Models\CustomShipBlueprint;
use Modules\ShipArchitect\Models\CustomShipQueue;
use Modules\ShipArchitect\Models\PlanetCustomShip;
use OGame\Models\Planet;
use OGame\Models\User;
use OGame\Services\PlayerService;

class ShipArchitectService
{
    /**
     * Get the maximum level of Ship Architect building owned by the player across their planets.
     */
    public function getPlayerArchitectLevel(PlayerService|User $player): int
    {
        $userId = $player instanceof PlayerService ? $player->getId() : $player->id;

        $max = Planet::where('user_id', $userId)
            ->where('destroyed', 0)
            ->max('ship_architect');

        return $max !== null ? (int) $max : 0;
    }

    /**
     * Get maximum blueprint slots allowed for a player.
     */
    public function getMaxBlueprintsAllowed(PlayerService|User $player): int
    {
        $level = $this->getPlayerArchitectLevel($player);

        // Minimum 1 slot if building is unlocked or exists, +1 per level
        return max(1, $level);
    }

    /**
     * Get engineering budget for a player based on their Architect level.
     */
    public function getEngineeringBudget(PlayerService|User $player): int
    {
        $level = $this->getPlayerArchitectLevel($player);

        return 100 + ($level * 20);
    }

    /**
     * Calculate all stats, costs (Metal, Crystal, Deuterium) and rapidfire for a design configuration.
     *
     * @param array<string, mixed> $config
     * @return array<string, mixed>
     */
    public function calculateDesignStats(array $config): array
    {
        $chassisKey = (string) ($config['base_chassis'] ?? 'light');
        $hullKey = (string) ($config['hull_module'] ?? 'standard');
        $weaponKey = (string) ($config['weapon_module'] ?? 'laser');
        $engineKey = (string) ($config['engine_module'] ?? 'combustion');
        $specialKey = (string) ($config['special_module'] ?? 'none');
        $rfSettings = is_array($config['rapidfire_settings'] ?? null) ? $config['rapidfire_settings'] : [];

        $allChassis = config('shiparchitect.chassis', []);
        $allModules = config('shiparchitect.modules', []);
        $allRfTargets = config('shiparchitect.rapidfire_targets', []);

        $chassis = $allChassis[$chassisKey] ?? $allChassis['light'];
        $hull = $allModules['hull'][$hullKey] ?? $allModules['hull']['standard'];
        $weapon = $allModules['weapon'][$weaponKey] ?? $allModules['weapon']['laser'];
        $engine = $allModules['engine'][$engineKey] ?? $allModules['engine']['combustion'];
        $special = $allModules['special'][$specialKey] ?? $allModules['special']['none'];

        // Base costs
        $metal = (int) ($chassis['base_cost']['metal'] ?? 0)
            + (int) ($hull['cost']['metal'] ?? 0)
            + (int) ($weapon['cost']['metal'] ?? 0)
            + (int) ($engine['cost']['metal'] ?? 0)
            + (int) ($special['cost']['metal'] ?? 0);

        $crystal = (int) ($chassis['base_cost']['crystal'] ?? 0)
            + (int) ($hull['cost']['crystal'] ?? 0)
            + (int) ($weapon['cost']['crystal'] ?? 0)
            + (int) ($engine['cost']['crystal'] ?? 0)
            + (int) ($special['cost']['crystal'] ?? 0);

        $deuterium = (int) ($chassis['base_cost']['deuterium'] ?? 0)
            + (int) ($hull['cost']['deuterium'] ?? 0)
            + (int) ($weapon['cost']['deuterium'] ?? 0)
            + (int) ($engine['cost']['deuterium'] ?? 0)
            + (int) ($special['cost']['deuterium'] ?? 0);

        // Engineering cost
        $engineeringCost = (int) ($chassis['engineering_cost'] ?? 0)
            + (int) ($hull['engineering_cost'] ?? 0)
            + (int) ($weapon['engineering_cost'] ?? 0)
            + (int) ($engine['engineering_cost'] ?? 0)
            + (int) ($special['engineering_cost'] ?? 0);

        // Calculate Rapid Fire costs & additions
        $cleanRfSettings = [];
        $validRfCount = 0;
        $totalRfCostMetal = 0;
        $totalRfCostCrystal = 0;
        $totalRfCostDeut = 0;

        foreach ($rfSettings as $targetKey => $rfValue) {
            $rfInt = (int) $rfValue;
            if ($rfInt > 1 && isset($allRfTargets[$targetKey])) {
                $targetInfo = $allRfTargets[$targetKey];
                $cleanRfSettings[$targetKey] = $rfInt;
                $validRfCount++;

                // Power factor based on RF intensity
                $rfFactor = pow($rfInt - 1, 1.25);
                $targetBaseCost = (int) $targetInfo['base_cost'];

                // RF cost is heavily concentrated in Deuterium (advanced targeting computation) & Crystal (sensors)
                $rfCostMetal = (int) round(($targetBaseCost * 0.05) * $rfFactor);
                $rfCostCrystal = (int) round(($targetBaseCost * 0.10) * $rfFactor);
                $rfCostDeut = (int) round(($targetBaseCost * 0.15) * $rfFactor);

                $totalRfCostMetal += $rfCostMetal;
                $totalRfCostCrystal += $rfCostCrystal;
                $totalRfCostDeut += $rfCostDeut;
                $engineeringCost += (int) min(30, max(2, round($rfInt * 1.5)));
            }
        }

        $metal += $totalRfCostMetal;
        $crystal += $totalRfCostCrystal;
        $deuterium += $totalRfCostDeut;

        // Progressive Overload Surcharge: More modules and more RF targets ramp up the price
        $advancedComponentsCount = ($hullKey !== 'standard' ? 1 : 0)
            + ($weaponKey !== 'laser' ? 1 : 0)
            + ($engineKey !== 'combustion' ? 1 : 0)
            + ($specialKey !== 'none' ? 1 : 0);

        $complexityIndex = $advancedComponentsCount + ($validRfCount * 1.5);
        $surchargeMultiplier = 1.0 + (0.04 * pow($complexityIndex, 1.3));

        $finalMetal = (int) round($metal * $surchargeMultiplier);
        $finalCrystal = (int) round($crystal * $surchargeMultiplier);
        $finalDeut = (int) round($deuterium * $surchargeMultiplier);

        // Structural Integrity = Metal + Crystal (OGame official formula)
        $structuralIntegrity = $finalMetal + $finalCrystal;

        // Combat Stats
        $attack = (int) ($chassis['base_stats']['attack'] ?? 0)
            + (int) ($weapon['stat_modifiers']['attack'] ?? 0)
            + (int) ($special['stat_modifiers']['attack'] ?? 0);

        $shield = (int) ($chassis['base_stats']['shield'] ?? 0)
            + (int) ($hull['stat_modifiers']['shield'] ?? 0)
            + (int) ($weapon['stat_modifiers']['shield'] ?? 0)
            + (int) ($special['stat_modifiers']['shield'] ?? 0);

        $speed = (int) ($chassis['base_stats']['speed'] ?? 0)
            + (int) ($hull['stat_modifiers']['speed'] ?? 0)
            + (int) ($engine['stat_modifiers']['speed'] ?? 0)
            + (int) ($special['stat_modifiers']['speed'] ?? 0);

        $capacity = (int) ($chassis['base_stats']['capacity'] ?? 0)
            + (int) ($special['stat_modifiers']['capacity'] ?? 0);

        $fuelConsumption = (int) ($chassis['base_stats']['fuel_consumption'] ?? 0)
            + (int) ($weapon['stat_modifiers']['fuel_consumption'] ?? 0)
            + (int) ($engine['stat_modifiers']['fuel_consumption'] ?? 0)
            + (int) ($special['stat_modifiers']['fuel_consumption'] ?? 0);

        return [
            'base_chassis' => $chassisKey,
            'hull_module' => $hullKey,
            'weapon_module' => $weaponKey,
            'engine_module' => $engineKey,
            'special_module' => $specialKey,
            'rapidfire_settings' => $cleanRfSettings,
            'cost_metal' => max(500, $finalMetal),
            'cost_crystal' => max(300, $finalCrystal),
            'cost_deuterium' => max(0, $finalDeut),
            'cost_energy' => 0,
            'structural_integrity' => max(800, $structuralIntegrity),
            'shield' => max(5, $shield),
            'attack' => max(5, $attack),
            'speed' => max(500, $speed),
            'capacity' => max(10, $capacity),
            'fuel_consumption' => max(5, $fuelConsumption),
            'engineering_cost' => $engineeringCost,
            'surcharge_multiplier' => round($surchargeMultiplier, 2),
            'rf_targets_count' => $validRfCount,
        ];
    }

    /**
     * Save a new or existing custom ship blueprint for a user.
     *
     * @param User $user
     * @param array<string, mixed> $inputData
     * @return CustomShipBlueprint
     * @throws Exception
     */
    public function saveBlueprint(User $user, array $inputData): CustomShipBlueprint
    {
        $blueprintId = !empty($inputData['blueprint_id']) ? (int) $inputData['blueprint_id'] : null;

        // Check blueprint slots limit if creating new
        if ($blueprintId === null) {
            $currentCount = CustomShipBlueprint::where('user_id', $user->id)->count();
            $maxAllowed = $this->getMaxBlueprintsAllowed($user);
            if ($currentCount >= $maxAllowed) {
                throw new Exception(__('t_ship_architect.error_max_blueprints_reached', ['max' => $maxAllowed]));
            }
        }

        $stats = $this->calculateDesignStats($inputData);
        $name = trim((string) ($inputData['name'] ?? 'Prototype Navire'));
        if ($name === '') {
            $name = 'Prototype ' . strtoupper(substr(uniqid(), -4));
        }

        $budget = $this->getEngineeringBudget($user);
        if ($stats['engineering_cost'] > $budget) {
            throw new Exception(__('t_ship_architect.error_engineering_budget_exceeded', [
                'cost' => $stats['engineering_cost'],
                'budget' => $budget,
            ]));
        }

        if ($blueprintId !== null) {
            $blueprint = CustomShipBlueprint::where('user_id', $user->id)->where('id', $blueprintId)->firstOrFail();

            $hasBuiltOrQueuedShips = PlanetCustomShip::where('blueprint_id', $blueprint->id)
                ->where('amount', '>', 0)
                ->exists()
                || CustomShipQueue::where('blueprint_id', $blueprint->id)
                    ->where('processed', false)
                    ->exists();

            $specsChanged = $blueprint->base_chassis !== $stats['base_chassis']
                || $blueprint->hull_module !== $stats['hull_module']
                || $blueprint->weapon_module !== $stats['weapon_module']
                || $blueprint->engine_module !== $stats['engine_module']
                || $blueprint->special_module !== $stats['special_module']
                || $blueprint->rapidfire_settings != $stats['rapidfire_settings'];

            if ($hasBuiltOrQueuedShips && $specsChanged) {
                throw new Exception('Cannot modify combat or cost specifications of a blueprint with existing or queued ships.');
            }

            $blueprint->update([
                'name' => $name,
                'base_chassis' => $stats['base_chassis'],
                'hull_module' => $stats['hull_module'],
                'weapon_module' => $stats['weapon_module'],
                'engine_module' => $stats['engine_module'],
                'special_module' => $stats['special_module'],
                'rapidfire_settings' => $stats['rapidfire_settings'],
                'cost_metal' => $stats['cost_metal'],
                'cost_crystal' => $stats['cost_crystal'],
                'cost_deuterium' => $stats['cost_deuterium'],
                'cost_energy' => $stats['cost_energy'],
                'structural_integrity' => $stats['structural_integrity'],
                'shield' => $stats['shield'],
                'attack' => $stats['attack'],
                'speed' => $stats['speed'],
                'capacity' => $stats['capacity'],
                'fuel_consumption' => $stats['fuel_consumption'],
            ]);
            return $blueprint;
        }

        return CustomShipBlueprint::create([
            'user_id' => $user->id,
            'name' => $name,
            'base_chassis' => $stats['base_chassis'],
            'hull_module' => $stats['hull_module'],
            'weapon_module' => $stats['weapon_module'],
            'engine_module' => $stats['engine_module'],
            'special_module' => $stats['special_module'],
            'rapidfire_settings' => $stats['rapidfire_settings'],
            'cost_metal' => $stats['cost_metal'],
            'cost_crystal' => $stats['cost_crystal'],
            'cost_deuterium' => $stats['cost_deuterium'],
            'cost_energy' => $stats['cost_energy'],
            'structural_integrity' => $stats['structural_integrity'],
            'shield' => $stats['shield'],
            'attack' => $stats['attack'],
            'speed' => $stats['speed'],
            'capacity' => $stats['capacity'],
            'fuel_consumption' => $stats['fuel_consumption'],
        ]);
    }

    /**
     * Delete a blueprint owned by the user.
     */
    public function deleteBlueprint(User $user, int $blueprintId): bool
    {
        return (bool) CustomShipBlueprint::where('user_id', $user->id)
            ->where('id', $blueprintId)
            ->delete();
    }
}
