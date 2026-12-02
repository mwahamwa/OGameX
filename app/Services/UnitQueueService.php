<?php

namespace OGame\Services;

use Exception;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Modules\DailyTasks\Services\DailyTaskService;
use OGame\GameObjects\Models\Enums\GameObjectType;
use OGame\Models\Planet;
use OGame\Models\UnitQueue;
use OGame\ViewModels\Queue\UnitQueueListViewModel;
use OGame\ViewModels\Queue\UnitQueueViewModel;
use RuntimeException;

/**
 * Class UnitQueueService.
 *
 * UnitQueueService object.
 *
 * @package OGame\Services
 */
class UnitQueueService
{
    /**
     * The queue model where this class should get its data from.
     *
     * @var UnitQueue
     */
    private UnitQueue $model;

    /** @var array<int, Collection<int, UnitQueue>> */
    private static array $queueItemsCache = [];

    public static function clearCache(int|null $planetId = null): void
    {
        if ($planetId === null) {
            self::$queueItemsCache = [];
            return;
        }
        unset(self::$queueItemsCache[$planetId]);
    }

    /**
     * Batch-preload active unit queue items for multiple planets into the static cache.
     *
     * @param array<int, int> $planetIds
     */
    public static function preloadForPlanets(array $planetIds): void
    {
        $missingIds = [];
        foreach ($planetIds as $planetId) {
            if (!isset(self::$queueItemsCache[$planetId])) {
                $missingIds[] = $planetId;
                self::$queueItemsCache[$planetId] = new Collection();
            }
        }

        if ($missingIds === []) {
            return;
        }

        $items = UnitQueue::whereIn('planet_id', $missingIds)
            ->where('processed', 0)
            ->orderBy('time_start', 'asc')
            ->get();

        foreach ($items as $item) {
            self::$queueItemsCache[$item->planet_id]->push($item);
        }
    }

    /**
     * Retrieve raw active unit queue items for a planet (memoized per planet).
     *
     * @param PlanetService|int $planet
     * @return Collection<int, UnitQueue>
     */
    public function retrieveQueueItems(PlanetService|int $planet): Collection
    {
        $planetId = $planet instanceof PlanetService ? $planet->getPlanetId() : $planet;
        if (!isset(self::$queueItemsCache[$planetId])) {
            self::$queueItemsCache[$planetId] = $this->model->where([
                ['planet_id', $planetId],
                ['processed', 0],
            ])
                ->orderBy('time_start', 'asc')
                ->get();
        }

        return self::$queueItemsCache[$planetId];
    }

    /**
     * UnitQueueService constructor.
     */
    public function __construct()
    {
        $this->model = new UnitQueue();
    }

    /**
     * Compute timing progress metrics for a unit queue item at a given timestamp.
     *
     * @return array{time_per_unit: float, last_update: int, elapsed: int}
     */
    public function calculateUnitProgress(UnitQueue $item, int $now): array
    {
        $timePerUnit = ($item->time_end - $item->time_start) / max(1, $item->object_amount);
        $lastUpdate = max((int) $item->time_start, (int) $item->time_progress);

        return [
            'time_per_unit' => (float) $timePerUnit,
            'last_update' => $lastUpdate,
            'elapsed' => $now - $lastUpdate,
        ];
    }

    /**
     * Retrieve current unit build queue for a planet.
     *
     * @param PlanetService $planet
     * @return UnitQueueListViewModel
     * @throws Exception
     */
    public function retrieveQueue(PlanetService $planet): UnitQueueListViewModel
    {
        $queue_items = $this->retrieveQueueItems($planet);
        $now = (int) Date::now()->timestamp;

        // Convert to ViewModel array
        $list = array();
        foreach ($queue_items as $item) {
            $object = ObjectService::getObjectById($item['object_id']);

            $time_countdown = $item->time_end - $now;
            if ($time_countdown < 0) {
                $time_countdown = 0;
            }

            // Calculate when next unit will be processed and given.
            $progress = $this->calculateUnitProgress($item, $now);
            $time_per_unit = (int) $progress['time_per_unit'];
            $time_countdown_next_single = (int) ($progress['time_per_unit'] - $progress['elapsed']);

            $viewModel = new UnitQueueViewModel(
                $item['id'],
                $object,
                $time_countdown,
                $item['time_end'] - $item['time_start'],
                $item['object_amount'],
                $item['object_amount'] - $item['object_amount_progress'],
                $time_countdown_next_single,
                $time_per_unit,
                (bool)$item['dm_halved'],
            );

            $list[] = $viewModel;
        }

        // Create QueueListViewModel
        return new UnitQueueListViewModel($list);
    }

    /**
     * Retrieve current unit build queue for a planet.
     *
     * @param int $planet_id
     * @return Collection<int, UnitQueue>
     */
    public function retrieveBuilding(int $planet_id): Collection
    {
        $now = Date::now()->timestamp;

        return $this->retrieveQueueItems($planet_id)
            ->filter(static fn (UnitQueue $item): bool => (int) $item->time_start <= $now)
            ->values();
    }

    /**
     * Get the amount of already existing queue items for a particular
     * building.
     *
     * @param PlanetService $planet
     * @param int $building_id
     * @return int
     */
    public function activeBuildingQueueItemCount(PlanetService $planet, int $building_id): int
    {
        return $this->retrieveQueueItems($planet)->where('object_id', $building_id)->count();
    }

    public function isBuildingShipsOrDefense(int $planet_id): bool
    {
        $shipObjectIds = Cache::rememberForever('ship-and-defense-object-ids', function () {
            return array_column([...ObjectService::getShipObjects(), ...ObjectService::getDefenseObjects()], 'id');
        });

        return $this->retrieveQueueItems($planet_id)->whereIn('object_id', $shipObjectIds)->isNotEmpty();
    }

    /**
     * Add a building to the building queue for the current planet.
     *
     * @param PlanetService $planet
     * @param int $object_id
     * @param int $requested_build_amount
     *
     * @return void
     * @throws Exception
     */
    public function add(PlanetService $planet, int $object_id, int $requested_build_amount): void
    {
        // Only allow positive numbers.
        if ($requested_build_amount < 1) {
            return;
        }

        $object = ObjectService::getObjectById($object_id);

        // Only ships and defense units can be added to the unit queue.
        if ($object->type !== GameObjectType::Ship && $object->type !== GameObjectType::Defense) {
            throw new Exception('Only ships and defense units can be added to the unit queue.');
        }

        retry(3, function () use ($planet, $object, $object_id, $requested_build_amount): void {
            DB::transaction(function () use ($planet, $object, $object_id, $requested_build_amount) {
                // Pessimistic lock on planet row to prevent race conditions during unit orders
                Planet::where('id', $planet->getPlanetId())->lockForUpdate()->firstOrFail();
                $planet->reloadPlanet();

                // Check if user satisifes requirements to build this object.
                $requirements_met = ObjectService::objectRequirementsMet($object->machine_name, $planet);

                // Check if user satisifes character class requirements to build this object.
                $character_class_met = ObjectService::objectCharacterClassMet($object->machine_name, $planet);
                if (!$character_class_met) {
                    return;
                }

                // Sanity check: check if the planet has enough resources to build the amount requested.
                $max_build_amount = ObjectService::getObjectMaxBuildAmount($object->machine_name, $planet, $requirements_met);
                $actualAmount = min($requested_build_amount, $max_build_amount);
                if ($actualAmount < 1) {
                    return;
                }

                // Get price per unit
                $price_per_unit = ObjectService::getObjectPrice($object->machine_name, $planet);
                $total_price = $price_per_unit->multiply($actualAmount);

                // Calculate build time per unit
                $build_time_unit = $planet->getUnitConstructionTime($object->machine_name);
                $build_time_total = $build_time_unit * $actualAmount;

                // Time this order will start
                $time_start = (int)Date::now()->timestamp;

                // If there are other orders already in the queue, use the highest time_end as the start time
                $last_time_end = $this->retrieveQueueTimeEnd($planet);
                if ($last_time_end) {
                    $time_start = $last_time_end;
                }

                $queue = new $this->model();
                $queue->planet_id = $planet->getPlanetId();
                $queue->object_id = $object_id;
                $queue->object_amount = $actualAmount;
                $queue->time_duration = $build_time_total;
                $queue->time_start = $time_start;
                $queue->time_end = $queue->time_start + $queue->time_duration;
                $queue->metal = $total_price->metal->get();
                $queue->crystal = $total_price->crystal->get();
                $queue->deuterium = $total_price->deuterium->get();

                // Deduct resources
                try {
                    $planet->deductResources($total_price);
                } catch (RuntimeException $e) {
                    // Insufficient resources (atomic check failed) so we don't create the queue item.
                    return;
                }

                // Save the new queue item which will automatically start it.
                $queue->save();

                // Increment daily tasks and achievements progress for ships/defense (human players only)
                $player = $planet->getPlayer();
                if ($player !== null && !$player->getUser()->is_bot) {
                    $dailyTaskService = app()->bound(DailyTaskService::class) ? resolve(DailyTaskService::class) : null;
                    $achievementService = resolve(AchievementService::class);
                    if ($object->type === GameObjectType::Ship) {
                        $dailyTaskService?->incrementProgress($player->getUser(), 'build_ships', $actualAmount);
                        $achievementService->incrementProgress($player->getUser(), 'armada_admiral', $actualAmount);
                    } elseif ($object->type === GameObjectType::Defense) {
                        $dailyTaskService?->incrementProgress($player->getUser(), 'build_defense', $actualAmount);
                        $achievementService->incrementProgress($player->getUser(), 'planetary_fortress', $actualAmount);
                    }
                }

                if ($queue->time_end <= Date::now()->timestamp) {
                    $planet->updateUnitQueue();
                }
            });
        }, 50);
    }

    /**
     * Retrieve the end time of any items that are already in the queue.
     *
     * If there are no items in the queue, FALSE will be returned.
     *
     * @param PlanetService $planet
     * @return int
     */
    public function retrieveQueueTimeEnd(PlanetService $planet): int
    {
        $maxTimeEnd = $this->retrieveQueueItems($planet)->max('time_end');

        return is_numeric($maxTimeEnd) ? (int) $maxTimeEnd : 0;
    }

    /**
     * Get a queue item by ID and planet ID.
     *
     * @param int $queueItemId The queue item ID
     * @param int $planetId The planet ID
     * @return UnitQueue|null The queue item or null if not found
     */
    public function getQueueItemById(int $queueItemId, int $planetId): UnitQueue|null
    {
        return $this->model->where('id', $queueItemId)
            ->where('planet_id', $planetId)
            ->where('processed', 0)
            ->first();
    }

    /**
     * Update the time_end field of a queue item.
     *
     * @param int $queueItemId The queue item ID
     * @param int $planetId The planet ID
     * @param int $newTimeEnd The new time_end value (Unix timestamp)
     * @return void
     */
    public function updateTimeEnd(int $queueItemId, int $planetId, int $newTimeEnd): void
    {
        $this->model->where('id', $queueItemId)
            ->where('planet_id', $planetId)
            ->update(['time_end' => $newTimeEnd]);
        self::clearCache($planetId);
    }
}
