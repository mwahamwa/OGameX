<?php

namespace OGame\Http\Controllers\Admin;

use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Str;
use Illuminate\View\View;
use OGame\Http\Controllers\OGameController;
use OGame\Services\SettingsService;
use Throwable;

class CronTasksController extends OGameController
{
    /**
     * Allowed artisan command signatures that can be run or toggled from the admin UI.
     *
     * @var list<string>
     */
    private const ALLOWED_COMMANDS = [
        'ogamex:scheduler:generate-highscores',
        'ogamex:scheduler:generate-alliance-highscores',
        'ogamex:scheduler:generate-highscore-ranks',
        'ogamex:scheduler:reset-debris-fields',
        'ogamex:scheduler:cleanup-wreckfields',
        'ogamex:scheduler:delete-old-messages',
        'ogamex:scheduler:cleanup-destroyed-planets',
        'ogamex:scheduler:darkmatter-regenerate',
        'ogamex:scheduler:process-fleet-arrivals',
        'bot:run',
        'ogamex:scheduler:delete-inactive-players',
        'ogamex:scheduler:spawn-galaxy-anomalies',
    ];

    /**
     * Friendly labels for known scheduler commands.
     *
     * @var array<string, string>
     */
    private const COMMAND_LABELS = [
        'ogamex:scheduler:generate-highscores' => 'Generate player highscores',
        'ogamex:scheduler:generate-alliance-highscores' => 'Generate alliance highscores',
        'ogamex:scheduler:generate-highscore-ranks' => 'Generate highscore ranks',
        'ogamex:scheduler:reset-debris-fields' => 'Reset empty debris fields',
        'ogamex:scheduler:cleanup-wreckfields' => 'Clean up wreck fields',
        'ogamex:scheduler:delete-old-messages' => 'Delete old messages',
        'ogamex:scheduler:cleanup-destroyed-planets' => 'Cleanup destroyed planets & moons',
        'ogamex:scheduler:darkmatter-regenerate' => 'Dark Matter regeneration',
        'ogamex:scheduler:process-fleet-arrivals' => 'Process overdue fleet arrivals',
        'bot:run' => 'Bot AI decision cycle',
        'ogamex:scheduler:delete-inactive-players' => 'Delete inactive players',
        'ogamex:scheduler:spawn-galaxy-anomalies' => 'Spawn dynamic galaxy anomalies',
    ];

    /**
     * Human-readable schedule summaries for common cron expressions.
     *
     * @var array<string, string>
     */
    private const SCHEDULE_LABELS = [
        '* * * * *' => 'Every minute',
        '*/5 * * * *' => 'Every 5 minutes',
        '*/10 * * * *' => 'Every 10 minutes',
        '*/30 * * * *' => 'Every 30 minutes',
        '0 * * * *' => 'Hourly',
        '0 0 * * *' => 'Daily at 00:00',
        '0 3 * * *' => 'Daily at 03:00',
        '0 1 * * 1' => 'Weekly (Monday 01:00)',
    ];

    /**
     * Shows scheduled cron tasks and allows manual runs and activation toggling.
     */
    public function index(SettingsService $settingsService): View
    {
        $this->setBodyId('admin-crontasks');

        $tasks = [];

        foreach ($this->resolveSchedule()->events() as $event) {
            $command = $this->extractCommandName($event->command ?? '');
            $enabled = $settingsService->get("cron_enabled_{$command}", '1') === '1';

            $tasks[] = [
                'expression' => __(self::SCHEDULE_LABELS[$event->expression] ?? $event->expression),
                'description' => __(self::COMMAND_LABELS[$command] ?? ($event->description ?: $command)),
                'command' => $command,
                'next_due' => $event->nextRunDate()->format('Y-m-d H:i:s'),
                'without_overlapping' => (bool)$event->withoutOverlapping,
                'runnable' => in_array($command, self::ALLOWED_COMMANDS, true),
                'enabled' => $enabled,
            ];
        }

        return view('ingame.admin.crontasks', [
            'tasks' => $tasks,
        ]);
    }

    /**
     * Toggle active/inactive status of a scheduled command.
     */
    public function toggle(Request $request, SettingsService $settingsService): RedirectResponse
    {
        $validated = $request->validate([
            'command' => 'required|string|max:255',
        ]);

        $command = $validated['command'];

        if (!in_array($command, self::ALLOWED_COMMANDS, true)) {
            return redirect()->route('admin.crontasks.index')
                ->with('error', __('This command cannot be toggled from the admin panel.'));
        }

        try {
            $currentStatus = $settingsService->get("cron_enabled_{$command}", '1');
            $newStatus = ($currentStatus === '1') ? '0' : '1';
            $settingsService->set("cron_enabled_{$command}", $newStatus);

            $label = __(self::COMMAND_LABELS[$command]);
            $statusText = ($newStatus === '1') ? __('activated') : __('deactivated');

            return redirect()->route('admin.crontasks.index')
                ->with('success', __('Cron task ":task" has been :status.', ['task' => $label, 'status' => $statusText]));
        } catch (Throwable $e) {
            return redirect()->route('admin.crontasks.index')
                ->with('error', __('Failed to toggle task: :error', ['error' => $e->getMessage()]));
        }
    }

    /**
     * Manually run a scheduled command.
     */
    public function run(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'command' => 'required|string|max:255',
        ]);

        $command = $validated['command'];

        if (!in_array($command, self::ALLOWED_COMMANDS, true)) {
            return redirect()->route('admin.crontasks.index')
                ->with('error', __('This command cannot be run from the admin panel.'));
        }

        try {
            Artisan::call($command);
            $output = trim(Artisan::output());
            $message = __('Command ran successfully: :command', ['command' => $command]);
            if ($output !== '') {
                $message .= ' — ' . Str::limit($output, 200);
            }

            return redirect()->route('admin.crontasks.index')->with('success', $message);
        } catch (Throwable $e) {
            return redirect()->route('admin.crontasks.index')
                ->with('error', __('Failed to run command: :error', ['error' => $e->getMessage()]));
        }
    }

    /**
     * Resolve the application schedule, loading console schedule definitions
     * when running in an HTTP context (where routes/console.php is not auto-loaded).
     */
    private function resolveSchedule(): Schedule
    {
        $schedule = app(Schedule::class);

        if (count($schedule->events()) === 0) {
            // Schedule:: definitions live in routes/console.php and are only
            // registered automatically during Artisan bootstrap.
            require base_path('routes/console.php');
        }

        return $schedule;
    }

    /**
     * Extract a readable command identifier from a scheduled event command string.
     */
    private function extractCommandName(string $command): string
    {
        // Typical format: '/usr/bin/php' 'artisan' ogamex:scheduler:generate-highscores
        // or: php artisan ogamex:scheduler:generate-highscores
        if (preg_match("/artisan['\"]?\s+['\"]?([^\s'\"]+)/", $command, $matches)) {
            return $matches[1];
        }

        // Some Laravel versions store the signature/FQCN directly.
        if (str_starts_with($command, 'ogamex:') || str_starts_with($command, 'bot:')) {
            return $command;
        }

        return $command;
    }
}
