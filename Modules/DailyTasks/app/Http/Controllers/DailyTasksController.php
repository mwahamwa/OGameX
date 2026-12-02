<?php

namespace Modules\DailyTasks\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Modules\DailyTasks\Services\DailyTaskService;
use Modules\GalacticEvents\Services\GalacticEventService;
use OGame\Factories\PlanetServiceFactory;
use OGame\Http\Controllers\OGameController;
use OGame\Services\PlayerService;

class DailyTasksController extends OGameController
{
    /**
     * Shows the daily tasks and rewards page.
     */
    public function index(
        Request $request,
        PlayerService $player,
        DailyTaskService $dailyTaskService
    ): View {
        $this->setBodyId('dailyTasks');

        $user = $player->getUser();
        $tasks = $dailyTaskService->getDailyTasks($user);
        $milestones = $dailyTaskService->getMilestones($user);
        $activeEvents = app()->bound(GalacticEventService::class) ? app(GalacticEventService::class)->getActiveEvents() : [];

        return view('dailytasks::index', [
            'tasks' => $tasks,
            'milestones' => $milestones,
            'points' => (int) $user->daily_tasks_points,
            'activeEvents' => $activeEvents,
        ]);
    }

    /**
     * Claims a milestone reward.
     */
    public function claim(
        Request $request,
        PlayerService $player,
        DailyTaskService $dailyTaskService,
        PlanetServiceFactory $planetServiceFactory
    ): JsonResponse {
        $milestoneId = (int) $request->input('milestone_id', 0);
        $user = $player->getUser();
        $planet = $player->planets->current();

        $result = $dailyTaskService->claimMilestone($user, $milestoneId, $planet);

        return response()->json($result);
    }
}
