<?php

namespace OGame\Services;

use Exception;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use OGame\GameObjects\Models\Enums\GameObjectType;
use OGame\Models\Planet;
use OGame\Models\ResearchQueue;
use OGame\Models\Resources;
use OGame\Models\User;
use OGame\ViewModels\Queue\ResearchQueueListViewModel;
use OGame\ViewModels\Queue\ResearchQueueViewModel;
use RuntimeException;

/**
 * Class ResearchQueueService.
 *
 * ResearchQueueService object.
 *
 * @package OGame\Services
 */
class ResearchQueueService
{
    /**
     * The queue model where this class should get its data from.
     *
     * @var ResearchQueue
     */
    private ResearchQueue $model;

    /** @var array<int, Collection<int, ResearchQueue>> */
    private static array $queueItemsByUserCache = [];

    public static function clearCache(int|null $userId = null): void
    {
        if ($userId === null) {
            self::$queueItemsByUserCache = [];
            return;
        }
        unset(self::$queueItemsByUserCache[$userId]);
    }

    /**
     * Retrieve raw active research queue items for a player (memoized per user).
     *
     * @return Collection<int, ResearchQueue>
     */
    public function retrieveQueueItemsForPlayer(PlayerService $player): Collection
    {
        $userId = $player->getId();
        if (!isset(self::$queueItemsByUserCache[$userId])) {
            self::$queueItemsByUserCache[$userId] = $this->model
                ->join('planets', 'research_queues.planet_id', '=', 'planets.id')
                ->join('users', 'planets.user_id', '=', 'users.id')
                ->where([
                    ['users.id', $userId],
                    ['research_queues.processed', 0],
                    ['research_queues.canceled', 0],
                ])
                ->select('research_queues.*')
                ->orderBy('research_queues.time_start', 'asc')
                ->orderBy('research_queues.id', 'asc')
                ->get();
        }

        return self::$queueItemsByUserCache[$userId];
    }

    /**
     * ResearchQueueService constructor.
     */
    public function __construct()
    {
        $this->model = new ResearchQueue();
    }

    /**
     * Retrieve queued items that are not being built yet.
     *
     * @return \Illuminate\Support\Collection
     *  Array when an item exists. False if it does not.
     */
    public function retrieveQueuedFromQueue(\Illuminate\Support\Collection $queue_items): \Illuminate\Support\Collection
    {
        foreach ($queue_items as $key => $record) {
            if ($record['building'] === 1) {
                unset($queue_items[$key]);
            }
        }

        return $queue_items;
    }

    /**
     * Retrieve all build queue items that already should be finished for a planet.
     *
     * @param int $planet_id
     * The planet ID for which to retrieve the finished items.
     *
     * @return Collection<int, ResearchQueue>
     */
    public function retrieveFinished(int $planet_id): Collection
    {
        // Fetch queue items from model
        return $this->model->where([
            ['planet_id', $planet_id],
            ['time_end', '<=', Date::now()->timestamp],
            ['building', 1],
            ['processed', 0],
            ['canceled', 0],
        ])
            ->orderBy('time_start', 'asc')
            ->orderBy('id', 'asc')
            ->get();
    }

    /**
     * Retrieve all build queue items that already should be finished for a given user.
     */
    public function retrieveFinishedForUser(PlayerService $player): \Illuminate\Support\Collection
    {
        // Fetch queue items from model
        return $this->model
            ->join('planets', 'research_queues.planet_id', '=', 'planets.id')
            ->join('users', 'planets.user_id', '=', 'users.id')
            ->where([
                ['users.id', $player->getId()],
                ['research_queues.time_end', '<=', Date::now()->timestamp],
                ['research_queues.building', 1],
                ['research_queues.processed', 0],
                ['research_queues.canceled', 0],
            ])
            ->select('research_queues.*')
            ->orderBy('research_queues.time_start', 'asc')
            ->orderBy('research_queues.id', 'asc')
            ->get();
    }

    /**
     * Add a research object to the research queue for the current planet.
     *
     * @param PlayerService $player
     * @param PlanetService $planet
     * @param int $research_object_id
     * @return void
     * @throws Exception
     */
    public function add(PlayerService $player, PlanetService $planet, int $research_object_id): void
    {
        DB::transaction(function () use ($player, $planet, $research_object_id): void {
            User::where('id', $player->getId())->lockForUpdate()->first();
            Planet::where('id', $planet->getPlanetId())->lockForUpdate()->first();
            if (!$planet->getPlanet()->isDirty()) {
                $planet->reloadPlanet();
            }
            self::clearCache($player->getId());

            $research_queue = $this->retrieveQueue($planet);

            // Max amount of research items that can be in the queue at a given time.
            if ($research_queue->isQueueFull()) {
                // Max amount of research queue items already exist, throw exception.
                throw new Exception('Maximum number of items already in queue.');
            }

            $object = ObjectService::getObjectById($research_object_id);

            // Only research objects can be added to the research queue.
            if ($object->type !== GameObjectType::Research) {
                throw new Exception('Only research objects can be added to the research queue.');
            }

            if ($planet->getPlayer()?->getId() !== $player->getId()) {
                throw new Exception('Cannot add research on a planet not owned by this player.');
            }
            $current_level = $player->getResearchLevel($object->machine_name);

            // Check to see how many other items of this technology there are already
            // in the queue, because if so then the level needs to be higher than that.
            $amount = $this->activeResearchQueueItemCount($player, $research_object_id);
            $next_level = $current_level + $amount + 1;

            // Check if user satisfies requirements to research this object.
            $requirements_met = ObjectService::objectRequirementsMetWithQueue($object->machine_name, $next_level, $planet);
            if (!$requirements_met) {
                throw new Exception('Requirements not met to build this object.');
            }

            $queue = new $this->model();
            $queue->planet_id = $planet->getPlanetId();
            $queue->object_id = $research_object_id;
            $queue->object_level_target = $next_level;

            // Save the new queue item
            $queue->save();
            self::clearCache($player->getId());

            // Set the new queue item to start (if applicable)
            $this->start($player);
        }, 5);
    }

    /**
     * Retrieve current research queue for a player.
     *
     * @param PlanetService $planet
     * @return ResearchQueueListViewModel
     * @throws Exception
     */
    public function retrieveQueue(PlanetService $planet): ResearchQueueListViewModel
    {
        $player = $planet->getPlayer();
        if ($player === null) {
            throw new Exception('Planet has no owner.');
        }

        // Fetch queue items from memoized per-player cache
        $queue_items = $this->retrieveQueueItemsForPlayer($player);

        // Convert to ViewModel array
        $list = [];
        foreach ($queue_items as $item) {
            $object = ObjectService::getResearchObjectById($item->object_id);
            $planetService = $player->planets->getById($item['planet_id']);
            $time_countdown = $item->time_end - (int)Date::now()->timestamp;
            if ($time_countdown < 0) {
                $time_countdown = 0;
            }

            $viewModel = new ResearchQueueViewModel(
                $item['id'],
                $object,
                $time_countdown,
                $item['time_end'] - $item['time_start'],
                $planetService,
                $item['building'],
                $item['object_level_target'],
                (bool)($item['dm_halved'] ?? false),
            );

            $list[] = $viewModel;
        }

        return new ResearchQueueListViewModel($list);
    }

    /**
     * Retrieve current research queue for a specific planet only (not all player planets).
     * Used by planet relocation to check if research is running on the planet being moved.
     *
     * @param PlanetService $planet
     * @return ResearchQueueListViewModel
     * @throws Exception
     */
    public function retrieveQueueForPlanet(PlanetService $planet): ResearchQueueListViewModel
    {
        $player = $planet->getPlayer();
        if ($player === null) {
            throw new Exception('Planet has no owner.');
        }

        // Fetch queue items from model scoped to this specific planet.
        $queue_items = $this->model
            ->where([
                ['research_queues.planet_id', $planet->getPlanetId()],
                ['research_queues.processed', 0],
                ['research_queues.canceled', 0],
            ])
            ->orderBy('research_queues.time_start', 'asc')
            ->orderBy('research_queues.id', 'asc')
            ->get();

        // Convert to ViewModel array
        $list = [];
        foreach ($queue_items as $item) {
            $object = ObjectService::getResearchObjectById($item->object_id);
            $planetService = $player->planets->getById($item['planet_id']);
            $time_countdown = $item->time_end - (int)Date::now()->timestamp;
            if ($time_countdown < 0) {
                $time_countdown = 0;
            }

            $viewModel = new ResearchQueueViewModel(
                $item['id'],
                $object,
                $time_countdown,
                $item['time_end'] - $item['time_start'],
                $planetService,
                $item['building'],
                $item['object_level_target'],
                (bool)($item['dm_halved'] ?? false),
            );

            $list[] = $viewModel;
        }

        return new ResearchQueueListViewModel($list);
    }

    /**
     * Get the amount of player active research queue items.
     *
     * @param PlayerService $player
     * @param int $tech_id
     * @return int
     */
    public function activeResearchQueueItemCount(PlayerService $player, int $tech_id = 0): int
    {
        $items = $this->retrieveQueueItemsForPlayer($player);
        if ($tech_id !== 0) {
            return $items->where('object_id', $tech_id)->count();
        }

        return $items->count();
    }

    /**
     * Start researching the next item in the queue (if available).
     *
     * This actually starts the research process and deducts the resources
     * from the planet. If there are not enough resources the build attempt
     * will fail.
     *
     * @param PlayerService $player
     *
     * @param int $time_start
     *  Optional parameter to indicate when the new item should start, this
     *  is used for when a few research queue items are finished at the exact
     *  same time, e.g. when a user closes its session and logs back in
     *  after a while.
     * @return void
     * @throws Exception
     */
    public function start(PlayerService $player, int $time_start = 0): void
    {
        DB::transaction(function () use ($player, $time_start): void {
            User::where('id', $player->getId())->lockForUpdate()->first();
            self::clearCache($player->getId());

            $queue_items = $this->model
                ->join('planets', 'research_queues.planet_id', '=', 'planets.id')
                ->join('users', 'planets.user_id', '=', 'users.id')
                ->where([
                    ['users.id', $player->getId()],
                    ['building', 0],
                    ['processed', 0],
                    ['canceled', 0],
                ])
                ->select('research_queues.*')
                ->orderBy('research_queues.id', 'asc')
                ->lockForUpdate()
                ->get();

            foreach ($queue_items as $queue_item) {
                Planet::where('id', $queue_item->planet_id)->lockForUpdate()->first();
                $planet = $player->planets->getById($queue_item->planet_id);
                if (!$planet->getPlanet()->isDirty()) {
                    $planet->reloadPlanet();
                }
                $object = ObjectService::getResearchObjectById($queue_item->object_id);

                // See if the planet has enough resources for this research attempt.
                $price = ObjectService::getObjectPrice($object->machine_name, $planet);
                $research_time = $planet->getTechnologyResearchTime($object->machine_name);

                // Only start the queue item if there are no other queue items researching
                // for this player.
                self::clearCache($player->getId());
                $research_queue = $this->retrieveQueue($planet);
                $currently_researching = $research_queue->getCurrentlyBuildingFromQueue();

                if ($currently_researching !== null) {
                    break;
                }

                // Sanity check: check if the Research Lab is being upgraded
                if ($player->isBuildingObject('research_lab')) {
                    $this->cancel($player, $queue_item->id, $queue_item->object_id);
                    continue;
                }

                // Sanity check: check if target level is current_level + 1
                $current_level = $player->getResearchLevel($object->machine_name);
                if ($queue_item->object_level_target !== ($current_level + 1)) {
                    $this->cancel($player, $queue_item->id, $queue_item->object_id);
                    continue;
                }

                // Sanity check: check if the researching requirements are still met.
                if (!ObjectService::objectRequirementsWithLevelsMet($object->machine_name, $queue_item->object_level_target, $planet)) {
                    $this->cancel($player, $queue_item->id, $queue_item->object_id);
                    continue;
                }

                // Deduct resources
                try {
                    $planet->deductResources($price);
                } catch (RuntimeException) {
                    $this->cancel($player, $queue_item->id, $queue_item->object_id);
                    continue;
                }

                $effectiveTimeStart = $time_start ?: (int)Date::now()->timestamp;

                $queue_item->time_duration = (int)$research_time;
                $queue_item->time_start = $effectiveTimeStart;
                $queue_item->time_end = $queue_item->time_start + $queue_item->time_duration;
                $queue_item->building = 1;
                $queue_item->metal = $price->metal->get();
                $queue_item->crystal = $price->crystal->get();
                $queue_item->deuterium = $price->deuterium->get();
                $queue_item->save();
                self::clearCache($player->getId());

                if ($queue_item->time_end <= Date::now()->timestamp) {
                    $player->updateResearchQueue();
                }
            }
        }, 5);
    }

    /**
     * Cancels an active research queue record.
     *
     * @param PlayerService $player
     * @param int $research_queue_id
     * @param int $research_id
     * @throws Exception
     */
    public function cancel(PlayerService $player, int $research_queue_id, int $research_id): void
    {
        DB::transaction(function () use ($player, $research_queue_id, $research_id): void {
            User::where('id', $player->getId())->lockForUpdate()->first();

            $queue_item = $this->model
                ->join('planets', 'research_queues.planet_id', '=', 'planets.id')
                ->join('users', 'planets.user_id', '=', 'users.id')
                ->where([
                    ['users.id', $player->getId()],
                    ['research_queues.id', $research_queue_id],
                    ['object_id', $research_id],
                    ['processed', 0],
                    ['canceled', 0],
                ])
                ->select('research_queues.*')
                ->lockForUpdate()
                ->first();

            // If object is found: add canceled flag and refund atomically.
            if ($queue_item) {
                $queue_item = $queue_item instanceof ResearchQueue ? $queue_item : new ResearchQueue($queue_item->getAttributes());
                Planet::where('id', $queue_item->planet_id)->lockForUpdate()->first();
                $planet = $player->planets->getById($queue_item->planet_id);
                if (!$planet->getPlanet()->isDirty()) {
                    $planet->reloadPlanet();
                }

                if ($queue_item->building === 1) {
                    $planet->addResources(new Resources($queue_item->metal, $queue_item->crystal, $queue_item->deuterium, 0));
                }

                $queue_item->building = 0;
                $queue_item->canceled = 1;
                $queue_item->save();
                self::clearCache($player->getId());

                $this->cancelItemMissingRequirements($player, $planet);

                $build_queue = resolve(BuildingQueueService::class);
                $build_queue->cancelItemMissingRequirements($planet);

                // Set the next queue item to start (if applicable)
                $this->start($player);
            }
        }, 5);
    }

    /**
     * Get is object in research queue
     *
     * @param PlayerService $player
     * @param string $machine_name
     * @param int $level
     * @return bool
     */
    public function objectInResearchQueue(PlayerService $player, string $machine_name, int $level): bool
    {
        $queue_items = $this->retrieveQueueItemsForPlayer($player);

        foreach ($queue_items as $item) {
            $object = ObjectService::getObjectById($item->object_id);

            if ($object->machine_name === $machine_name && $item->object_level_target === $level) {
                return true;
            }
        }

        return false;
    }

    /**
     * Cancel first research queue item missing requirements.
     * This function will be called recursively when it cancels the item.
     *
     * @return void
     */
    public function cancelItemMissingRequirements(PlayerService $player, PlanetService $planet): void
    {
        // Fetch queue items from model
        $research_queue_items = $this->model
            ->join('planets', 'research_queues.planet_id', '=', 'planets.id')
            ->join('users', 'planets.user_id', '=', 'users.id')
            ->where([
                ['users.id', $player->getId()],
                ['research_queues.processed', 0],
                ['research_queues.canceled', 0],
            ])
            ->select('research_queues.*')
            ->orderBy('research_queues.time_start', 'asc')
            ->orderBy('research_queues.id', 'asc')
            ->get();

        foreach ($research_queue_items as $research_queue_item) {
            $object = ObjectService::getObjectById($research_queue_item->object_id);
            $researchPlanet = $player->planets->getById($research_queue_item->planet_id);

            if (!ObjectService::objectRequirementsMetWithQueue($object->machine_name, $research_queue_item->object_level_target, $researchPlanet)) {
                $this->cancel($player, $research_queue_item->id, $object->id);
                break;
            }
        }
    }

    /**
     * Get a queue item by ID and user ID.
     *
     * @param int $queueItemId The queue item ID
     * @param int $userId The user ID
     * @return ResearchQueue|null The queue item or null if not found
     */
    public function getQueueItemById(int $queueItemId, int $userId): ResearchQueue|null
    {
        return $this->model
            ->join('planets', 'research_queues.planet_id', '=', 'planets.id')
            ->where('research_queues.id', $queueItemId)
            ->where('planets.user_id', $userId)
            ->where('research_queues.processed', 0)
            ->where('research_queues.canceled', 0)
            ->select('research_queues.*')
            ->first();
    }

    /**
     * Update the time_end field of a queue item.
     *
     * @param int $queueItemId The queue item ID
     * @param int $userId The user ID
     * @param int $newTimeEnd The new time_end value (Unix timestamp)
     * @return void
     */
    public function updateTimeEnd(int $queueItemId, int $userId, int $newTimeEnd): void
    {
        ResearchQueue::where('id', $queueItemId)->update(['time_end' => $newTimeEnd]);
        self::clearCache($userId);
    }
}
