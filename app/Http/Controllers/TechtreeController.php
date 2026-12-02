<?php

namespace OGame\Http\Controllers;

use Exception;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Modules\ProjectOrion\Services\LithiumService;
use OGame\Enums\LifeformType;
use OGame\Facades\AppUtil;
use OGame\GameObjects\Models\Abstracts\GameObject;
use OGame\GameObjects\Models\Calculations\CalculationType;
use OGame\GameObjects\Models\Enums\GameObjectType;
use OGame\GameObjects\Models\Techtree\TechtreeRequiredBy;
use OGame\GameObjects\Models\Techtree\TechtreeRequirement;
use OGame\Services\LifeformService;
use OGame\Services\ObjectService;
use OGame\Services\PlanetService;
use OGame\Services\PlayerService;
use OGame\Services\WreckFieldService;
use Throwable;

class TechtreeController extends OGameController
{
    /**
     * Returns tech tree ajax content.
     *
     * @param Request $request
     * @param PlayerService $player
     * @return View
     * @throws Exception
     */
    public function ajax(Request $request, PlayerService $player): View
    {
        $object_id = (int)$request->input('object_id');
        $tab = (int)$request->input('tab');

        if ($object_id <= 0) {
            abort(404, 'Game object not found.');
        }

        try {
            // Load object
            $object = ObjectService::getObjectById($object_id);
        } catch (Throwable) {
            if ($object_id === 45 && app()->bound('projectorion.enabled')) {
                try {
                    $object = ObjectService::getObjectByMachineName('interstellar_anomaly_scanner');
                } catch (Throwable) {
                    abort(404, 'Game object not found.');
                }
            } else {
                abort(404, 'Game object not found.');
            }
        }

        if ($tab === 1) {
            ['nodes' => $techtree_unique, 'edges' => $techtree] = $this->buildPrunedTechtree($object, $player->planets->current());

            // Create techtree array with all unique items for a specific depth as a sub-array.
            // Compact columns densely (never exceeding official CSS .columns_1..columns_10).
            $techtree_by_depth = [];
            $used_columns = [];
            foreach ($techtree_unique as $requirement) {
                $techtree_by_depth[$requirement->depth][$requirement->column] = $requirement;
                $used_columns[$requirement->column] = true;
            }

            // Re-index non-empty columns to 0..N-1 cleanly.
            $sorted_cols = array_keys($used_columns);
            sort($sorted_cols);
            $col_map = array_flip($sorted_cols);
            $compacted_by_depth = [];
            foreach ($techtree_by_depth as $depth => $row) {
                ksort($row);
                foreach ($row as $col => $req) {
                    $newCol = $col_map[$col];
                    $req->column = $newCol;
                    $compacted_by_depth[$depth][$newCol] = $req;
                }
            }
            $techtree_by_depth = $compacted_by_depth;
            $amount_of_columns = max(1, count($sorted_cols));

            // Center root node (depth 0) cleanly above its dependency columns like official OGame.
            if ($amount_of_columns > 1 && isset($techtree_by_depth[0]) && count($techtree_by_depth[0]) === 1) {
                $rootNode = reset($techtree_by_depth[0]);
                $centerCol = (int) floor($amount_of_columns / 2);
                $rootNode->column = $centerCol;
                $techtree_by_depth[0] = [$centerCol => $rootNode];
            }

            return view('ingame.techtree.techtree')->with([
                'object' => $object,
                'amount_of_columns' => min(10, $amount_of_columns),
                'techtree' => $techtree,
                'techtree_unique' => $techtree_unique,
                'techtree_by_depth' => $techtree_by_depth,
            ]);
        } elseif ($tab === 2) {
            $current_level = 0;
            if ($object->type === GameObjectType::LifeformBuilding) {
                $lifeformService = resolve(LifeformService::class);
                $current_level = $lifeformService->getBuildingLevel($player->planets->current()->getPlanet(), $object->id);
            } elseif ($object->type === GameObjectType::Research) {
                $current_level = $player->getResearchLevel($object->machine_name);
            } elseif ($object->type === GameObjectType::Building || $object->type === GameObjectType::Station) {
                $current_level = $player->planets->current()->getObjectLevel($object->machine_name);
            }

            $has_level_table = !empty($object->production)
                || !empty($object->storage)
                || in_array($object->machine_name, ['plasma_technology', 'astrophysics', 'ship_architect', 'interstellar_anomaly_scanner', 'space_dock', 'missile_silo'], true)
                || $object->type === GameObjectType::LifeformBuilding;

            $default_start = max(1, $current_level > 2 ? $current_level - 2 : 1);
            $start_level = $request->has('start_level') ? max(1, (int)$request->input('start_level')) : $default_start;
            $range = $object->machine_name === 'space_dock' ? 15 : 20;

            return view('ingame.techtree.techinfo')->with([
                'object' => $object,
                'has_level_table' => $has_level_table,
                'start_level' => $start_level,
                'current_level' => $current_level,
                'range' => $range,
                'production_table' => $this->getProductionTable($object, $player, $start_level, $range),
                'storage_table' => $this->getStorageTable($object, $player, $start_level, $range),
                'rapidfire_table' => $this->getRapidfireTable($object),
                'properties_table' => $this->getPropertiesTable($object, $player),
                'plasma_table' => $this->getPlasmaTable($object, $player, $start_level, $range),
                'astrophysics_table' => $this->getAstrophysicsTable($object, $player, $start_level, $range),
                'space_dock_table' => $this->getSpaceDockTable($object, $player, $start_level, $range),
                'missile_silo_table' => $this->getMissileSiloTable($object, $player, $start_level, $range),
                'ship_architect_table' => $this->getShipArchitectTable($object, $player, $start_level, $range),
                'ias_table' => $this->getInterstellarAnomalyScannerTable($object, $player, $start_level, $range),
            ]);
        } elseif ($tab === 3) {
            return view('ingame.techtree.technology')->with([
                'object' => $object,
                'technology_categories' => $this->getTechnologyCategories(
                    $player->planets->current()
                ),
            ]);
        } elseif ($tab === 4) {
            return view('ingame.techtree.applications')->with([
                'object' => $object,
                'required_by' => $this->getRequiredBy($object, $player->planets->current())
            ]);
        }

        return view('empty');
    }

    /**
     * Returns tech tree production table.
     *
     * @param GameObject $object
     * @param PlayerService $player
     * @param int $startLevel
     * @param int $range
     * @return View
     * @throws Exception
     */
    public function getProductionTable(GameObject $object, PlayerService $player, int $startLevel = 0, int $range = 20): View
    {
        if ($object->type === GameObjectType::LifeformBuilding) {
            return $this->getLifeformBuildingTable($object, $player, $startLevel, $range);
        }

        if ($object->type !== GameObjectType::Building) {
            return view('empty');
        }

        // Reload object to get the BuildingObject
        $object = ObjectService::getBuildingObjectByMachineName($object->machine_name);

        $planet = $player->planets->current();
        $current_level = $player->planets->current()->getObjectLevel($object->machine_name);

        $production_table = [];
        if (!empty($object->production)) {
            $test_production = $planet->getObjectProduction($object->machine_name, 1, true);
            $resource_type = null;

            if ($test_production->metal->get() > 0) {
                $resource_type = 'metal';
            } elseif ($test_production->crystal->get() > 0) {
                $resource_type = 'crystal';
            } elseif ($test_production->deuterium->get() > 0) {
                $resource_type = 'deuterium';
            } elseif ($test_production->energy->get() > 0) {
                $resource_type = 'energy';
            }

            $production_amount_current_level = $resource_type ? $planet->getObjectProduction($object->machine_name, $current_level, true)->{$resource_type}->get() : 0;

            // Create production table array value
            $min_level = ($startLevel > 0) ? $startLevel : max(1, $current_level - 2);
            for ($i = $min_level; $i < $min_level + $range; $i++) {
                $production_resources = $planet->getObjectProduction($object->machine_name, $i, true);
                $production_amount_previous_level = $resource_type ? $planet->getObjectProduction($object->machine_name, $i - 1, true)->{$resource_type}->get() : 0;
                $production_amount = $resource_type ? $production_resources->{$resource_type}->get() : 0;

                $production_table[] = [
                    'level' => $i,
                    'production' => $production_amount,
                    'production_difference' => $production_amount - $production_amount_current_level,
                    'production_difference_per_level' => ($i === $current_level) ? 0 : (($i - 1 < $current_level) ? ($production_amount - $production_amount_previous_level) * -1 : $production_amount - $production_amount_previous_level),
                    'energy_balance' => $production_resources->energy->get(),
                    'energy_difference' => ($i === $current_level) ? 0 : ($production_resources->energy->get() - $planet->getObjectProduction($object->machine_name, $current_level, true)->energy->get()),
                    'deuterium_consumption' => $production_resources->deuterium->get(),
                    'deuterium_consumption_per_level' => ($i === $current_level) ? 0 : ($production_resources->deuterium->get() - $planet->getObjectProduction($object->machine_name, $current_level, true)->deuterium->get()),
                    'protected' => 0,
                ];
            }
        }

        return view('ingame.techtree.info.production')->with([
            'object' => $object,
            'planet' => $planet,
            'production_table' => $production_table,
            'current_level' => $player->planets->current()->getObjectLevel($object->machine_name),
        ]);
    }

    /**
     * Returns tech tree lifeform building general details table.
     *
     * @param GameObject $object
     * @param PlayerService $player
     * @param int $startLevel
     * @param int $range
     * @return View
     */
    private function getLifeformBuildingTable(GameObject $object, PlayerService $player, int $startLevel = 0, int $range = 20): View
    {
        $lifeformService = resolve(LifeformService::class);
        $planetService = $player->planets->current();
        $planet = $planetService->getPlanet();
        $currentLevel = $lifeformService->getBuildingLevel($planet, $object->id);

        $slot = $object->slot_index ?? 1;

        $isHousing = in_array($slot, [1, 9, 11]);
        $isFood = in_array($slot, [2, 7, 10]);

        if ($isHousing) {
            $prodColTitle = __('t_lifeforms.population');
            $capColTitle = __('t_lifeforms.food_consumption');
        } elseif ($isFood) {
            $prodColTitle = __('t_lifeforms.food_production');
            $capColTitle = __('t_ingame.techtree.storage_capacity');
        } else {
            $prodColTitle = __('t_ingame.ajax_object.production');
            $capColTitle = __('t_ingame.techtree.capacity');
        }

        $minLevel = ($startLevel > 0) ? $startLevel : max(1, $currentLevel - 2);
        $maxLevel = $minLevel + $range - 1;

        $tableRows = [];
        for ($lvl = $minLevel; $lvl <= $maxLevel; $lvl++) {
            if ($isHousing) {
                $factor = ($slot === 11) ? 1.22 : (($slot === 9) ? 1.20 : 1.18);
                $base = ($slot === 11) ? 2_000_000 : (($slot === 9) ? 500_000 : 100_000);
                $prod = (int) ($base * $lvl * ($factor ** $lvl));
                $prevProd = (int) ($base * ($lvl - 1) * ($factor ** ($lvl - 1)));
                $currentProd = $currentLevel > 0 ? (int) ($base * $currentLevel * ($factor ** $currentLevel)) : 0;

                $cap = (int) ($prod / 1000);
                $prevCap = (int) ($prevProd / 1000);
                $currentCap = (int) ($currentProd / 1000);
                $protected = 100;
            } elseif ($isFood) {
                $factor = 1.19;
                $base = 100;
                $prod = (int) ($base * $lvl * ($factor ** $lvl));
                $prevProd = (int) ($base * ($lvl - 1) * ($factor ** ($lvl - 1)));
                $currentProd = $currentLevel > 0 ? (int) ($base * $currentLevel * ($factor ** $currentLevel)) : 0;

                $cap = (int) (10_000 * $lvl * (1.20 ** $lvl));
                $prevCap = (int) (10_000 * ($lvl - 1) * (1.20 ** ($lvl - 1)));
                $currentCap = $currentLevel > 0 ? (int) (10_000 * $currentLevel * (1.20 ** $currentLevel)) : 0;
                $protected = 0;
            } else {
                $prod = $lvl * 10;
                $prevProd = ($lvl - 1) * 10;
                $currentProd = $currentLevel * 10;
                $cap = $lvl * 100;
                $prevCap = ($lvl - 1) * 100;
                $currentCap = $currentLevel * 100;
                $protected = 0;
            }

            $prodDiff = ($currentLevel > 0) ? ($prod - $currentProd) : $prod;
            $prodLevelDiff = $prod - $prevProd;
            $capDiff = ($currentLevel > 0) ? ($cap - $currentCap) : $cap;
            $capLevelDiff = $cap - $prevCap;

            $tableRows[] = [
                'level' => $lvl,
                'is_current' => ($lvl === $currentLevel),
                'prod' => $prod,
                'prod_formatted' => AppUtil::formatNumber($prod),
                'prod_diff' => $prodDiff,
                'prod_diff_formatted' => ($prodDiff > 0 ? '+' : '') . AppUtil::formatNumber($prodDiff),
                'prod_level_diff' => $prodLevelDiff,
                'prod_level_diff_formatted' => AppUtil::formatNumber($prodLevelDiff),
                'protected' => $protected,
                'protected_formatted' => AppUtil::formatNumber($protected),
                'cap' => $cap,
                'cap_formatted' => AppUtil::formatNumber($cap),
                'cap_diff' => $capDiff,
                'cap_diff_formatted' => ($capDiff > 0 ? '+' : '') . AppUtil::formatNumber($capDiff),
                'cap_level_diff' => $capLevelDiff,
                'cap_level_diff_formatted' => AppUtil::formatNumber($capLevelDiff),
            ];
        }

        return view('ingame.techtree.info.lifeform_building', [
            'object' => $object,
            'prodColTitle' => $prodColTitle,
            'capColTitle' => $capColTitle,
            'table_rows' => $tableRows,
        ]);
    }

    /**
     * Returns tech tree storage table.
     *
     * @param GameObject $object
     * @param PlayerService $player
     * @param int $startLevel
     * @param int $range
     * @return View
     * @throws Exception
     */
    public function getStorageTable(GameObject $object, PlayerService $player, int $startLevel = 0, int $range = 20): View
    {
        if ($object->type !== GameObjectType::Building) {
            return view('empty');
        }

        // Reload object to get the BuildingObject
        $object = ObjectService::getBuildingObjectByMachineName($object->machine_name);

        $planet = $player->planets->current();
        $current_level = $player->planets->current()->getObjectLevel($object->machine_name);

        $storage_table = [];
        if (!empty($object->storage)) {
            $storage_amount_current_level = $planet->getBuildingMaxStorage($object->machine_name, $current_level)->sum();

            // Create storage table array value
            $min_level = ($startLevel > 0) ? $startLevel : max(1, $current_level - 2);
            for ($i = $min_level; $i < $min_level + $range; $i++) {
                $storage_amount_previous_level = $planet->getBuildingMaxStorage($object->machine_name, $i - 1)->sum();
                $storage_amount = $planet->getBuildingMaxStorage($object->machine_name, $i)->sum();

                $storage_table[] = [
                    'level' => $i,
                    'storage' => $storage_amount,
                    'storage_difference' => $storage_amount - $storage_amount_current_level,
                    'storage_difference_per_level' => ($i === $current_level) ? 0 : (($i - 1 < $current_level) ? ($storage_amount - $storage_amount_previous_level) * -1 : $storage_amount - $storage_amount_previous_level),
                    'protected' => 0,
                ];
            }
        }

        return view('ingame.techtree.info.storage')->with([
            'object' => $object,
            'planet' => $planet,
            'storage_table' => $storage_table,
            'current_level' => $player->planets->current()->getObjectLevel($object->machine_name),
        ]);
    }

    /**
     * Returns tech tree rapidfire table.
     *
     * @param GameObject $object
     * @return View
     */
    public function getRapidfireTable(GameObject $object): View
    {
        if ($object->type !== GameObjectType::Ship && $object->type !== GameObjectType::Defense) {
            return view('empty');
        }

        // Loop through all other objects and see if they have rapidfire against this object
        // if so, create a new array with the rapidfire data same as above.

        // Rapidfire array structure:
        // [
        //     'rapidfire' => GameObjectRapidfire,
        //      'object' => GameObject
        // ]

        $rapidfire_from = [];
        foreach (ObjectService::getObjects() as $from_object) {
            if (empty($from_object->rapidfire)) {
                continue;
            }

            foreach ($from_object->rapidfire as $rapidfire) {
                if ($rapidfire->object_machine_name === $object->machine_name) {
                    $rapidfire_from[$from_object->id] = [
                        'rapidfire' => $rapidfire,
                        'object' => $from_object,
                    ];
                }
            }
        }

        // Get rapidfire against other objects.
        $rapidfire_against = [];
        if (!empty($object->rapidfire)) {
            foreach ($object->rapidfire as $rapidfire) {
                // Add object name to rapidfire array
                $object = ObjectService::getObjectByMachineName($rapidfire->object_machine_name);
                $rapidfire_against[$object->id] = [
                    'rapidfire' => $rapidfire,
                    'object' => $object,
                ];
            }
        }

        return view('ingame.techtree.info.rapidfire')->with([
            'object' => $object,
            'rapidfire_from' => $rapidfire_from,
            'rapidfire_against' => $rapidfire_against,
        ]);
    }

    /**
     * Returns tech tree properties table.
     *
     * @param GameObject $object
     * @param PlayerService $player
     * @return View
     * @throws Exception
     */
    public function getPropertiesTable(GameObject $object, PlayerService $player): View
    {
        if ($object->type !== GameObjectType::Ship && $object->type !== GameObjectType::Defense) {
            return view('empty');
        }

        // Add tooltips for object properties
        if (empty($object->properties)) {
            return view('empty');
        }

        // Load object again to get the UnitObject
        $object = ObjectService::getUnitObjectByMachineName($object->machine_name);
        // Get UnitObject properties...
        $properties = $object->properties;

        $structural_integrity = $properties->structural_integrity->calculate($player);
        $shield = $properties->shield->calculate($player);
        $attack = $properties->attack->calculate($player);
        $speed = $properties->speed->calculate($player);
        $capacity = $properties->capacity->calculate($player);
        $fuel = $properties->fuel->calculate($player);

        $properties_array = [];
        $properties_array['structural_integrity'] = $structural_integrity->totalValue;
        $properties_array['shield'] = $shield->totalValue;
        $properties_array['attack'] = $attack->totalValue;

        if ($object->type !== GameObjectType::Defense) {
            $properties_array['speed'] = $speed->totalValue;
            $properties_array['capacity'] = $capacity->totalValue;
            $properties_array['fuel'] = $fuel->totalValue;
        }

        $tooltips_array = [];
        $tooltips_array['structural_integrity'] = $this->getPropertyTooltip($properties->structural_integrity->name, $structural_integrity->breakdown, $structural_integrity->totalValue);
        $tooltips_array['shield'] = $this->getPropertyTooltip($properties->shield->name, $shield->breakdown, $shield->totalValue);
        $tooltips_array['attack'] = $this->getPropertyTooltip($properties->attack->name, $attack->breakdown, $attack->totalValue);

        if ($object->type !== GameObjectType::Defense) {
            $tooltips_array['speed'] = $this->getPropertyTooltip($properties->speed->name, $speed->breakdown, $speed->totalValue);
            $tooltips_array['capacity'] = $this->getPropertyTooltip($properties->capacity->name, $capacity->breakdown, $capacity->totalValue);
            $tooltips_array['fuel'] = $this->getPropertyTooltip($properties->fuel->name, $fuel->breakdown, $fuel->totalValue);
        }

        return view('ingame.techtree.info.properties')->with([
            'object' => $object,
            'tooltips' => $tooltips_array,
            'properties' => $properties_array,
        ]);
    }

    /**
     * Returns techtree property tooltip.
     *
     * @param string $name
     * @param array<string,array<int, array<string, float|int|string>>|float|int> $breakdown
     * @param int $value
     * @return View
     */
    public function getPropertyTooltip(string $name, array $breakdown, int $value): View
    {
        return view('ingame.techtree.info.property_tooltip')->with([
            'property_name' => $name,
            'property_breakdown' => $breakdown,
            'property_value' => $value,
        ]);
    }

    /**
     * Returns techtree plasma table.
     *
     * @param GameObject $object
     * @param PlayerService $player
     * @param int $startLevel
     * @param int $range
     * @return View
     * @throws Exception
     */
    public function getPlasmaTable(GameObject $object, PlayerService $player, int $startLevel = 0, int $range = 20): View
    {
        if ($object->type !== GameObjectType::Research || $object->machine_name !== 'plasma_technology') {
            return view('empty');
        }

        $current_level = $player->getResearchLevel($object->machine_name);
        $plasma_table = [];
        $min_level = ($startLevel > 0) ? $startLevel : max(1, $current_level - 2);

        for ($i = $min_level; $i < $min_level + $range; $i++) {
            $plasma_table[] = [
                'level' => $i,
                'metal_bonus' => $i,
                'crystal_bonus' => $i * 0.66,
                'deuterium_bonus' => $i * 0.33
            ];
        }

        return view('ingame.techtree.info.plasma')->with([
            'object' => $object,
            'plasma_table' => $plasma_table,
            'current_level' => $current_level,
        ]);
    }

    /**
     * Returns techtree astrophysics.
     *
     * @param GameObject $object
     * @param PlayerService $player
     * @param int $startLevel
     * @param int $range
     * @return View
     * @throws Exception
     */
    public function getAstrophysicsTable(GameObject $object, PlayerService $player, int $startLevel = 0, int $range = 20): View
    {
        if ($object->type !== GameObjectType::Research || $object->machine_name !== 'astrophysics') {
            return view('empty');
        }

        $current_level = $player->getResearchLevel($object->machine_name);
        $astrophysics_table = [];
        $min_level = ($startLevel > 0) ? $startLevel : max(1, $current_level - 2);

        for ($i = $min_level; $i < $min_level + $range; $i++) {
            $astrophysics_table[] = [
                'level' => $i,
                'max_colonies' => $object->performCalculation(CalculationType::MAX_COLONIES, $i),
                'max_expedition_slots' => $object->performCalculation(CalculationType::MAX_EXPEDITION_SLOTS, $i),
            ];
        }

        return view('ingame.techtree.info.astrophysics')->with([
            'object' => $object,
            'astrophysics_table' => $astrophysics_table,
            'current_level' => $current_level,
        ]);
    }

    /**
     * Returns tech tree wreckage recovery percentage table for Space Dock.
     */
    public function getSpaceDockTable(GameObject $object, PlayerService $player, int $startLevel = 0, int $range = 15): View
    {
        if ($object->machine_name !== 'space_dock') {
            return view('empty');
        }

        $current_level = $player->planets->current()->getObjectLevel($object->machine_name);
        $wreckFieldService = app(WreckFieldService::class);
        $basePercent = $wreckFieldService->getRecoverableWreckFieldPercentage(max(1, $current_level));
        $space_dock_table = [];
        $min_level = ($startLevel > 0) ? min(15, $startLevel) : 1;
        $max_level = min(15, $min_level + $range - 1);

        for ($i = $min_level; $i <= $max_level; $i++) {
            $pct = $wreckFieldService->getRecoverableWreckFieldPercentage($i);
            $space_dock_table[] = [
                'level' => $i,
                'percent' => $pct,
                'difference' => round($pct - $basePercent, 1),
            ];
        }

        return view('ingame.techtree.info.space_dock')->with([
            'object' => $object,
            'space_dock_table' => $space_dock_table,
            'current_level' => $current_level,
        ]);
    }

    /**
     * Returns tech tree storage capacity table for Missile Silo.
     */
    public function getMissileSiloTable(GameObject $object, PlayerService $player, int $startLevel = 0, int $range = 20): View
    {
        if ($object->machine_name !== 'missile_silo') {
            return view('empty');
        }

        $current_level = $player->planets->current()->getObjectLevel($object->machine_name);
        $current_capacity = $current_level * 10;
        $missile_silo_table = [];
        $min_level = ($startLevel > 0) ? $startLevel : max(1, $current_level - 2);

        for ($i = $min_level; $i < $min_level + $range; $i++) {
            $capacity = $i * 10;
            $missile_silo_table[] = [
                'level' => $i,
                'capacity' => $capacity,
                'difference' => $capacity - $current_capacity,
                'difference_per_level' => 10,
            ];
        }

        return view('ingame.techtree.info.missile_silo')->with([
            'object' => $object,
            'missile_silo_table' => $missile_silo_table,
            'current_level' => $current_level,
        ]);
    }

    /**
     * Returns tech tree technical points and slots table for Ship Architect.
     *
     * @param GameObject $object
     * @param PlayerService $player
     * @param int $startLevel
     * @param int $range
     * @return View
     */
    public function getShipArchitectTable(GameObject $object, PlayerService $player, int $startLevel = 0, int $range = 20): View
    {
        if ($object->machine_name !== 'ship_architect') {
            return view('empty');
        }

        $current_level = $player->planets->current()->getObjectLevel($object->machine_name);
        $architect_table = [];
        $min_level = ($startLevel > 0) ? $startLevel : max(1, $current_level - 2);

        for ($i = $min_level; $i < $min_level + $range; $i++) {
            $cost_metal = 50000 * pow(2, $i - 1);
            $cost_crystal = 40000 * pow(2, $i - 1);
            $cost_deuterium = 20000 * pow(2, $i - 1);

            $architect_table[] = [
                'level' => $i,
                'max_blueprints' => $i,
                'engineering_budget' => 100 + ($i * 20),
                'cost_metal' => $cost_metal,
                'cost_crystal' => $cost_crystal,
                'cost_deuterium' => $cost_deuterium,
            ];
        }

        return view('ingame.techtree.info.ship_architect')->with([
            'object' => $object,
            'architect_table' => $architect_table,
            'current_level' => $current_level,
        ]);
    }

    /**
     * Returns tech tree table for Interstellar Anomaly Scanner.
     *
     * @param GameObject $object
     * @param PlayerService $player
     * @param int $startLevel
     * @param int $range
     * @return View
     */
    public function getInterstellarAnomalyScannerTable(GameObject $object, PlayerService $player, int $startLevel = 0, int $range = 20): View
    {
        if ($object->machine_name !== 'interstellar_anomaly_scanner' || !app()->bound(LithiumService::class)) {
            return view('empty');
        }

        $lithiumService = app(LithiumService::class);
        $current_level = $player->planets->current()->getObjectLevel($object->machine_name);
        $currentRate = $lithiumService->getHourlyLithiumRate($current_level);
        $ias_table = [];
        $min_level = ($startLevel > 0) ? $startLevel : max(1, $current_level - 2);

        for ($i = $min_level; $i < $min_level + $range; $i++) {
            $rate = $lithiumService->getHourlyLithiumRate($i);
            $prevRate = $i > 1 ? $lithiumService->getHourlyLithiumRate($i - 1) : 0;
            $ias_table[] = [
                'level' => $i,
                'lithium_per_hour' => $rate,
                'difference' => $rate - $currentRate,
                'difference_per_level' => $rate - $prevRate,
                'max_anomaly_level' => $i,
            ];
        }

        return view('ingame.techtree.info.interstellar_anomaly_scanner')->with([
            'object' => $object,
            'ias_table' => $ias_table,
            'current_level' => $current_level,
        ]);
    }

    /**
     * Returns all game objects grouped by their technology category.
     *
     * @param PlanetService $planet
     * @return array<string, array<int, array{
     *     object: GameObject,
     *     requirements: array<int, array{
     *         object: GameObject,
     *         current_level: int,
     *         required_level: int,
     *         fulfilled: bool
     *     }>
     * }>>
     */
    private function getTechnologyCategories(PlanetService $planet): array
    {
        $categories = [
            't_ingame.techtree.category_construction' => $this->getTechnologyObjects(
                [
                    ...ObjectService::getBuildingObjects(),
                    ...ObjectService::getStationObjects(),
                ],
                $planet
            ),
            't_ingame.techtree.category_research' => $this->getTechnologyObjects(
                ObjectService::getResearchObjects(),
                $planet
            ),
            't_ingame.techtree.category_shipyard' => $this->getTechnologyObjects(
                ObjectService::getShipObjects(),
                $planet
            ),
            't_ingame.techtree.category_defense' => $this->getTechnologyObjects(
                ObjectService::getDefenseObjects(),
                $planet
            ),
        ];

        $lifeformService = app(LifeformService::class);
        $lifeform = $lifeformService->getLifeform($planet->getPlanet());
        if ($lifeform->lifeform_type !== LifeformType::NONE) {
            $lfBuildings = ObjectService::getLifeformBuildingObjectsByType($lifeform->lifeform_type);
            $lfTechs = ObjectService::getLifeformTechObjectsByType($lifeform->lifeform_type);

            $categories['Bâtiments des formes de vie'] = $this->getTechnologyObjects($lfBuildings, $planet);
            $categories['Recherche des formes de vie'] = $this->getTechnologyObjects($lfTechs, $planet);
        }

        return $categories;
    }

    /**
     * Builds the technology overview data for the given objects.
     *
     * @param array<GameObject> $objects
     * @param PlanetService $planet
     * @return array<int, array{
     *     object: GameObject,
     *     requirements: array<int, array{
     *         object: GameObject,
     *         current_level: int,
     *         required_level: int,
     *         fulfilled: bool
     *     }>
     * }>
     */
    private function getTechnologyObjects(array $objects, PlanetService $planet): array
    {
        $technology_objects = [];

        foreach ($objects as $object) {
            $requirements = [];

            foreach ($object->requirements as $requirement) {
                $requirement_object = ObjectService::getObjectByMachineName(
                    $requirement->object_machine_name
                );

                $current_level = $this->getTechnologyObjectLevel(
                    $requirement_object,
                    $planet
                );

                $requirements[] = [
                    'object' => $requirement_object,
                    'current_level' => $current_level,
                    'required_level' => $requirement->level,
                    'fulfilled' => $current_level >= $requirement->level,
                ];
            }

            $technology_objects[] = [
                'object' => $object,
                'requirements' => $requirements,
            ];
        }

        return $technology_objects;
    }

    /**
     * Returns the current level of a building or research object.
     */
    private function getTechnologyObjectLevel(
        GameObject $object,
        PlanetService $planet
    ): int {
        if ($object->type === GameObjectType::Research) {
            return $planet->getPlayer()?->getResearchLevel(
                $object->machine_name
            ) ?? 0;
        } elseif ($object->type === GameObjectType::LifeformBuilding) {
            return app(LifeformService::class)->getBuildingLevel($planet->getPlanet(), $object->id);
        } elseif ($object->type === GameObjectType::LifeformTech) {
            return app(LifeformService::class)->getTechLevel($planet->getPlanet(), $object->id);
        }

        return $planet->getObjectLevel($object->machine_name);
    }

    /**
     * Returns the objects that require the given object including status if requirements have been met for current
     * player and planet.
     *
     * @param GameObject $object
     * @param PlanetService $planet
     * @return array<TechtreeRequiredBy>
     */
    private function getRequiredBy(GameObject $object, PlanetService $planet): array
    {
        $all_objects = ObjectService::getObjects();
        $required_by = [];

        $require_objects = array_filter($all_objects, function ($a_object) use ($object) {
            $has_object_required = false;
            foreach ($a_object->requirements as $requirement) {
                if ($requirement->object_machine_name === $object->machine_name) {
                    $has_object_required = true;
                }
            }

            return $has_object_required;
        });

        foreach ($require_objects as $r_object) {
            $required_by[] = new TechtreeRequiredBy($r_object, ObjectService::objectRequirementsMet($r_object->machine_name, $planet));
        }

        return $required_by;
    }

    /**
     * Builds the pruned techtree DAG with one canonical max-level node per object
     * placed at its deepest dependency depth, plus all dependency edges.
     *
     * @return array{nodes: array<int, TechtreeRequirement>, edges: array<int, TechtreeRequirement>}
     */
    private function buildPrunedTechtree(GameObject $rootObject, PlanetService $planet): array
    {
        $objectsById = [$rootObject->id => $rootObject];
        $maxLevelById = [$rootObject->id => 1];
        $edgesByKey = [];
        $visited = [];

        $collect = function (GameObject $parentObj) use (&$collect, &$objectsById, &$maxLevelById, &$edgesByKey, &$visited): void {
            if (isset($visited[$parentObj->id])) {
                return;
            }
            $visited[$parentObj->id] = true;

            foreach ($parentObj->requirements as $req) {
                $childObj = ObjectService::getObjectByMachineName($req->object_machine_name);
                $objectsById[$childObj->id] = $childObj;
                $maxLevelById[$childObj->id] = max($maxLevelById[$childObj->id] ?? 0, $req->level);

                $edgeKey = $parentObj->id . '|' . $childObj->id;
                if (!isset($edgesByKey[$edgeKey]) || $req->level > $edgesByKey[$edgeKey]['level']) {
                    $edgesByKey[$edgeKey] = [
                        'parentId' => $parentObj->id,
                        'childId' => $childObj->id,
                        'level' => $req->level,
                    ];
                }

                $collect($childObj);
            }
        };

        $collect($rootObject);

        // Compute longest-path depth from root across unique requirement edges.
        $depthById = [$rootObject->id => 0];
        $maxAllowedDepth = count($objectsById);
        $changed = true;
        while ($changed) {
            $changed = false;
            foreach ($edgesByKey as $edge) {
                $pId = $edge['parentId'];
                $cId = $edge['childId'];
                if (!isset($depthById[$pId])) {
                    continue;
                }
                $candidateDepth = $depthById[$pId] + 1;
                if ($candidateDepth <= $maxAllowedDepth && ($depthById[$cId] ?? -1) < $candidateDepth) {
                    $depthById[$cId] = $candidateDepth;
                    $changed = true;
                }
            }
        }

        // Assign each non-root node to its deepest parent for spanning-tree column placement.
        $primaryParentById = [];
        $childrenByParent = [];
        foreach ($edgesByKey as $edge) {
            $pId = $edge['parentId'];
            $cId = $edge['childId'];
            if ($cId === $rootObject->id) {
                continue;
            }
            $pDepth = $depthById[$pId] ?? 0;
            if (!isset($primaryParentById[$cId]) || $pDepth > $primaryParentById[$cId]['depth']) {
                $primaryParentById[$cId] = ['parentId' => $pId, 'depth' => $pDepth];
            }
        }
        foreach ($primaryParentById as $cId => $info) {
            $childrenByParent[$info['parentId']][] = $cId;
        }

        $canonicalNodes = [];
        $nextColumn = 0;
        $occupied = [];

        $assignColumns = function (int $objId, TechtreeRequirement|null $parentNode, int $preferredCol) use (
            &$assignColumns,
            &$canonicalNodes,
            &$nextColumn,
            &$occupied,
            $objectsById,
            $maxLevelById,
            $depthById,
            $childrenByParent,
            $planet
        ): void {
            $depth = $depthById[$objId] ?? 0;
            $col = $preferredCol;
            while (isset($occupied[$depth][$col])) {
                $col = $nextColumn++;
            }
            if ($col >= $nextColumn) {
                $nextColumn = $col + 1;
            }
            $occupied[$depth][$col] = true;

            $obj = $objectsById[$objId];
            $lvl = $maxLevelById[$objId];
            $curLvl = $this->getTechnologyObjectLevel($obj, $planet);
            $node = new TechtreeRequirement($depth, $col, $parentNode, $obj, $lvl, $curLvl, $lvl);
            $canonicalNodes[$objId] = $node;

            $isFirstChild = true;
            foreach ($childrenByParent[$objId] ?? [] as $childId) {
                $childCol = $isFirstChild ? $col : $nextColumn++;
                $isFirstChild = false;
                $assignColumns($childId, $node, $childCol);
            }
        };

        $assignColumns($rootObject->id, null, $nextColumn++);

        $edges = [];
        foreach ($edgesByKey as $edge) {
            $parentNode = $canonicalNodes[$edge['parentId']] ?? null;
            $childNode = $canonicalNodes[$edge['childId']] ?? null;
            if ($parentNode === null || $childNode === null) {
                continue;
            }
            $edges[] = new TechtreeRequirement(
                $childNode->depth,
                $childNode->column,
                $parentNode,
                $childNode->gameObject,
                $edge['level'],
                $childNode->levelCurrent,
                $childNode->levelRequired,
            );
        }

        return [
            'nodes' => array_values($canonicalNodes),
            'edges' => $edges,
        ];
    }
}
