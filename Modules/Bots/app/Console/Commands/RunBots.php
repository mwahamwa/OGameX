<?php

namespace Modules\Bots\Console\Commands;

use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Modules\Bots\Jobs\ExecuteBotTurnJob;
use Modules\Bots\Services\BotTurnService;
use OGame\Models\User;
use OGame\Services\FleetMissionService;
use Symfony\Component\Console\Attribute\AsCommand;
use Throwable;

/**
 * Command to execute autonomous bot turn cycles.
 * Supports synchronous execution, parallel queued workers, and single bot targeting.
 */
#[AsCommand(name: 'bot:run', description: 'Run autonomous AI bot cycles using dynamic utility decision engine (synchronous or queued)')]
#[Description('Run autonomous AI bot cycles using dynamic utility decision engine (synchronous or queued)')]
#[Signature('bot:run {--test : Fast test mode (executes 1 bot without lock)} {--bot= : Target a specific bot username or ID} {--limit= : Maximum number of bots to execute} {--async : Dispatch bots in parallel via background queue jobs} {--sync : Force synchronous sequential execution} {--purge : Run message and report cleanup cycle}')]
class RunBots extends Command
{
    public function handle(
        BotTurnService $botTurnService,
        FleetMissionService $fleetMissionService
    ): int {
        $isTest = (bool)$this->option('test') || app()->environment('testing');
        $isSync = (bool)$this->option('sync') || ((bool)$this->option('test') && !(bool)$this->option('async'));
        $shouldPurge = (bool)$this->option('purge');
        $botFilter = $this->option('bot');
        $limit = match (true) {
            $this->option('limit') !== null => (int)$this->option('limit'),
            (bool)$this->option('test') => 1,
            !$botFilter => max(1, (int) config('bots.run_batch_limit', 14)),
            default => null,
        };

        if ($shouldPurge) {
            $this->info('Running message and report purge...');
            $this->call('ogamex:scheduler:delete-old-messages', ['--days' => 7]);
        }

        $lock = null;
        if (!$isTest) {
            $lock = Cache::lock('bot_run_execution_lock', 60);

            if (!$lock->get()) {
                $this->warn("An instance of 'bot:run' is already active. Aborting command execution.");
                $this->logJson('CYCLE_LOCK_ABORTED', ['reason' => 'Lock active']);
                return Command::SUCCESS;
            }
        }

        try {
            date_default_timezone_set('Europe/Paris');

            $query = User::where('is_bot', true);
            if ($botFilter) {
                if (is_numeric($botFilter)) {
                    $query->where('id', (int)$botFilter);
                } else {
                    $query->where('username', 'LIKE', "%{$botFilter}%");
                }
            }

            $query->orderBy('updated_at', 'asc');

            if ($limit !== null) {
                $query->limit($limit);
            }

            $bots = $query->get();
            if ($bots->isEmpty()) {
                $this->warn('No active bots found.');
                $this->logJson('CYCLE_EMPTY', ['total_bots' => 0]);
                return Command::SUCCESS;
            }

            if ($isSync) {
                $this->info("Sequential synchronous execution of {$bots->count()} bot(s)...");
                $this->logJson('CYCLE_START_SYNC', ['total_bots' => $bots->count(), 'test_mode' => $isTest]);

                foreach ($bots as $bot) {
                    $this->info("\n=======================================================");
                    $botTurnService->processBotTurn(
                        botId: $bot->id,
                        logger: fn (string $message) => $this->info($message),
                        force: $isTest
                    );
                }

                $this->info("\nSynchronous cycle completed successfully.");
                $this->logJson('CYCLE_END_SYNC', ['total_bots' => $bots->count()]);
            } else {
                $this->info("Dispatching {$bots->count()} bot(s) to the queue worker in parallel...");
                $this->logJson('CYCLE_DISPATCHED_ASYNC', ['total_bots' => $bots->count()]);

                foreach ($bots as $bot) {
                    ExecuteBotTurnJob::dispatch($bot->id);
                }

                $this->info("Successfully dispatched {$bots->count()} bot jobs to the queue.");
            }

            return Command::SUCCESS;
        } catch (Throwable $e) {
            if (BotTurnService::isTransientDbDisconnect($e)) {
                $this->warn('Transient DB disconnect while running bot:run; skipping cycle cleanly.');
                $this->logJson('BOT_CYCLE_DB_UNAVAILABLE', ['message' => $e->getMessage()]);
                return Command::SUCCESS;
            }
            $this->error('Critical error executing bot:run: ' . $e->getMessage());
            $this->logJson('BOT_COMMAND_CRITICAL_ERROR', [], $e);
            return Command::FAILURE;
        } finally {
            if ($lock !== null) {
                $lock->release();
            }
        }
    }

    /**
     * @param array<string, mixed> $data
     */
    private function logJson(string $eventType, array $data, Throwable|null $exception = null): void
    {
        $logEntry = array_merge([
            'timestamp' => now()->format('Y-m-d H:i:s'),
            'event' => $eventType,
            'memory_mb' => round(memory_get_usage(true) / 1024 / 1024, 2),
        ], $data);

        if ($exception !== null) {
            $logEntry['exception'] = [
                'class' => get_class($exception),
                'message' => $exception->getMessage(),
                'file' => $exception->getFile(),
                'line' => $exception->getLine(),
                'code' => $exception->getCode(),
            ];
        }

        $json = json_encode($logEntry, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if ($json !== false) {
            Log::channel('bots')->info($json);
        }
    }
}
