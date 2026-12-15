<?php

namespace Modules\DailyTasks\Services;

use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Lang;
use OGame\Enums\DarkMatterTransactionType;
use OGame\Models\Planet;
use OGame\Models\Resources;
use OGame\Models\User;
use OGame\Services\AchievementService;
use OGame\Services\DarkMatterService;
use OGame\Services\ItemService;
use OGame\Services\PlanetService;
use Random\Engine\Mt19937;
use Random\Randomizer;
use Throwable;

class DailyTaskService
{
    /**
     * All available daily task templates.
     *
     * @var array<string, array{key: string, title: string, description: string, target: int, points: int, icon: string}>
     */
    public const TASK_TEMPLATES = [
        'build_ships' => [
            'key' => 'build_ships',
            'title' => 'Busy Shipyard',
            'description' => 'Build 25 ships of any type.',
            'target' => 25,
            'points' => 150,
            'icon' => '',
        ],
        'build_defense' => [
            'key' => 'build_defense',
            'title' => 'Planetary Shield',
            'description' => 'Build 20 defensive structures.',
            'target' => 20,
            'points' => 150,
            'icon' => '',
        ],
        'upgrade_building' => [
            'key' => 'upgrade_building',
            'title' => 'Colonial Expansion',
            'description' => 'Upgrade or build 1 building or mine.',
            'target' => 1,
            'points' => 150,
            'icon' => '',
        ],
        'launch_expeditions' => [
            'key' => 'launch_expeditions',
            'title' => 'Beyond the Unknown',
            'description' => 'Send 2 fleets on expedition missions.',
            'target' => 2,
            'points' => 200,
            'icon' => '',
        ],
        'recycle_debris' => [
            'key' => 'recycle_debris',
            'title' => 'Cosmic Harvest',
            'description' => 'Send 1 fleet to recycle a debris field.',
            'target' => 1,
            'points' => 150,
            'icon' => '',
        ],
        'spy_planets' => [
            'key' => 'spy_planets',
            'title' => 'Galactic Intelligence',
            'description' => 'Espionage 3 other planets.',
            'target' => 3,
            'points' => 150,
            'icon' => '',
        ],
        'raid_resources' => [
            'key' => 'raid_resources',
            'title' => 'Stellar Plunder',
            'description' => 'Plunder or harvest at least 50,000 resources.',
            'target' => 50000,
            'points' => 200,
            'icon' => '',
        ],
        'spend_deuterium' => [
            'key' => 'spend_deuterium',
            'title' => 'Heavy Propellant',
            'description' => 'Consume at least 2,500 deuterium in fleet movements.',
            'target' => 2500,
            'points' => 150,
            'icon' => '',
        ],
    ];

    /**
     * Milestones definitions.
     *
     * @var array<int, array{required_points: int, metal: int, crystal: int, deuterium: int, dark_matter: int, item_ref: string|null, label: string}>
     */
    public const MILESTONES = [
        1 => [
            'required_points' => 200,
            'metal' => 50000,
            'crystal' => 25000,
            'deuterium' => 0,
            'dark_matter' => 500,
            'item_ref' => null,
            'label' => 'Coffre de Bronze',
        ],
        2 => [
            'required_points' => 450,
            'metal' => 150000,
            'crystal' => 75000,
            'deuterium' => 30000,
            'dark_matter' => 1000,
            'item_ref' => '40f6c78e11be01ad3389b7dccd6ab8efa9347f3c', // Kraken Bronze
            'label' => 'Coffre d\'Argent',
        ],
        3 => [
            'required_points' => 750,
            'metal' => 400000,
            'crystal' => 200000,
            'deuterium' => 100000,
            'dark_matter' => 2000,
            'item_ref' => '9d663cfc317ff987d605273b5a76c8c634d0b13d', // Newtron Argent
            'label' => 'Coffre d\'Or',
        ],
        4 => [
            'required_points' => 1100,
            'metal' => 1000000,
            'crystal' => 500000,
            'deuterium' => 250000,
            'dark_matter' => 4000,
            'item_ref' => '929d5e15709cc51a4500de4499e19763c879f7f7', // Kraken Or
            'label' => 'Coffre de Platine',
        ],
    ];

    public function __construct(
        private readonly ItemService $itemService,
        private readonly AchievementService $achievementService
    ) {
    }

    /**
     * Ensure daily tasks are initialized for today.
     */
    public function ensureDailyTasksInitialized(User $user): void
    {
        if ($user->is_bot) {
            return;
        }

        $today = Date::now()->toDateString();
        if ($user->daily_tasks_date !== $today || empty($user->daily_tasks)) {
            // Select 6 tasks deterministically based on user ID and date
            $taskKeys = array_keys(self::TASK_TEMPLATES);
            // Deterministic rotation using an isolated PRNG so process-wide mt_rand state is never mutated
            $seed = crc32($user->id . '_' . $today);
            $randomizer = new Randomizer(new Mt19937($seed));
            $taskKeys = $randomizer->shuffleArray($taskKeys);
            $selectedKeys = array_slice($taskKeys, 0, 6);

            $tasks = [];
            foreach ($selectedKeys as $key) {
                $template = self::TASK_TEMPLATES[$key];
                $tasks[$key] = [
                    'key' => $template['key'],
                    'title' => $template['title'],
                    'description' => $template['description'],
                    'target' => $template['target'],
                    'current' => 0,
                    'points' => $template['points'],
                    'icon' => $template['icon'],
                    'completed' => false,
                ];
            }

            $user->daily_tasks = $tasks;
            $user->daily_tasks_date = $today;
            $user->daily_tasks_points = 0;
            $user->daily_tasks_claimed_milestones = [];
            $user->save();
        }
    }

    /**
     * Get active daily tasks and progress for a user.
     *
     * @return array<string, array{key: string, title: string, description: string, target: int, current: int, points: int, icon: string, completed: bool}>
     */
    public function getDailyTasks(User $user): array
    {
        $this->ensureDailyTasksInitialized($user);
        $tasks = $user->daily_tasks ?? [];

        foreach ($tasks as $key => $task) {
            $titleKey = 't_dailytasks.tasks.' . $key . '.title';
            $descKey = 't_dailytasks.tasks.' . $key . '.description';
            if (Lang::has($titleKey)) {
                $tasks[$key]['title'] = (string) __($titleKey);
            }
            if (Lang::has($descKey)) {
                $tasks[$key]['description'] = (string) __($descKey);
            }
            $tasks[$key]['icon'] = '';
        }

        return $tasks;
    }

    /**
     * Increment progress for a task type.
     */
    public function incrementProgress(User $user, string $taskType, int $amount = 1): void
    {
        if ($user->is_bot) {
            return;
        }

        for ($attempt = 0; $attempt < 3; $attempt++) {
            try {
                if ($attempt > 0) {
                    $user->refresh();
                }
                $this->ensureDailyTasksInitialized($user);
                $tasks = $user->daily_tasks ?? [];

                if (isset($tasks[$taskType])) {
                    $task = $tasks[$taskType];
                    if (!$task['completed']) {
                        $task['current'] = min($task['target'], (int) $task['current'] + $amount);
                        if ($task['current'] >= $task['target']) {
                            $task['completed'] = true;
                            $user->daily_tasks_points = (int) $user->daily_tasks_points + (int) $task['points'];
                        }
                        $tasks[$taskType] = $task;
                        $user->daily_tasks = $tasks;
                        $user->save();

                        // Track achievement for daily tasks if completed
                        if ($task['completed']) {
                            $this->achievementService->incrementProgress($user, 'daily_task_completions', 1);
                        }
                    }
                }
                break;
            } catch (Throwable) {
                // Retry if record changed during concurrent processing
            }
        }
    }

    /**
     * Get milestones with claim status.
     *
     * @return array<int, array{id: int, required_points: int, metal: int, crystal: int, deuterium: int, dark_matter: int, item_ref: string|null, label: string, reached: bool, claimed: bool}>
     */
    public function getMilestones(User $user): array
    {
        $this->ensureDailyTasksInitialized($user);
        $points = (int) $user->daily_tasks_points;
        $claimed = $user->daily_tasks_claimed_milestones ?? [];

        $result = [];
        foreach (self::MILESTONES as $id => $ms) {
            $result[$id] = [
                'id' => $id,
                'required_points' => $ms['required_points'],
                'metal' => $ms['metal'],
                'crystal' => $ms['crystal'],
                'deuterium' => $ms['deuterium'],
                'dark_matter' => $ms['dark_matter'],
                'item_ref' => $ms['item_ref'],
                'label' => __('t_dailytasks.rewards.tier_' . $id . '_title'),
                'reached' => $points >= $ms['required_points'],
                'claimed' => in_array($id, $claimed, true),
            ];
        }

        return $result;
    }

    /**
     * Claim milestone reward.
     *
     * @return array{success: bool, message: string, metal: int, crystal: int, deuterium: int, dark_matter: int, item: string|null}
     */
    public function claimMilestone(User $user, int $milestoneId, PlanetService $planetService): array
    {
        if (!isset(self::MILESTONES[$milestoneId])) {
            return ['success' => false, 'message' => (string) __('t_dailytasks.rewards.milestone_not_found'), 'metal' => 0, 'crystal' => 0, 'deuterium' => 0, 'dark_matter' => 0, 'item' => null];
        }

        /** @var array{success: bool, message: string, metal: int, crystal: int, deuterium: int, dark_matter: int, item: string|null} $result */
        $result = DB::transaction(function () use ($user, $milestoneId, $planetService): array {
            /** @var User $lockedUser */
            $lockedUser = User::where('id', $user->id)->lockForUpdate()->firstOrFail();
            $this->ensureDailyTasksInitialized($lockedUser);

            $ms = self::MILESTONES[$milestoneId];
            $points = (int) $lockedUser->daily_tasks_points;
            $claimed = $lockedUser->daily_tasks_claimed_milestones ?? [];

            if ($points < $ms['required_points']) {
                return ['success' => false, 'message' => (string) __('t_dailytasks.rewards.claim_error_points'), 'metal' => 0, 'crystal' => 0, 'deuterium' => 0, 'dark_matter' => 0, 'item' => null];
            }

            if (in_array($milestoneId, $claimed, true)) {
                return ['success' => false, 'message' => (string) __('t_dailytasks.rewards.claim_error_already'), 'metal' => 0, 'crystal' => 0, 'deuterium' => 0, 'dark_matter' => 0, 'item' => null];
            }

            // Mark claimed first under the user row lock
            $claimed[] = $milestoneId;
            $lockedUser->daily_tasks_claimed_milestones = $claimed;
            $lockedUser->save();

            // Credit resources under planet row lock
            $rewardResources = new Resources($ms['metal'], $ms['crystal'], $ms['deuterium'], 0);
            if ($rewardResources->any()) {
                Planet::where('id', $planetService->getPlanetId())->lockForUpdate()->first();
                $planetService->reloadPlanet();
                $planetService->addResources($rewardResources);
            }

            // Credit Dark Matter through audited DarkMatterService
            resolve(DarkMatterService::class)->credit(
                $lockedUser,
                $ms['dark_matter'],
                DarkMatterTransactionType::INITIAL_BONUS->value,
                "Daily Tasks milestone #{$milestoneId} reward"
            );

            // Add item
            $itemName = null;
            if (!empty($ms['item_ref'])) {
                $this->itemService->addItemToUser($lockedUser->id, $ms['item_ref'], 1);
                $itemName = 'Booster';
            }

            return [
                'success' => true,
                'message' => (string) __('t_dailytasks.rewards.claim_success'),
                'metal' => $ms['metal'],
                'crystal' => $ms['crystal'],
                'deuterium' => $ms['deuterium'],
                'dark_matter' => $ms['dark_matter'],
                'item' => $itemName,
            ];
        }, 5);

        $user->refresh();

        return $result;
    }
}
