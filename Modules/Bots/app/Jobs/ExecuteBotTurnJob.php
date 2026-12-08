<?php

namespace Modules\Bots\Jobs;

use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Modules\Bots\Services\BotTurnService;
use Throwable;

class ExecuteBotTurnJob implements ShouldQueue, ShouldBeUnique
{
    use Queueable;

    public int $tries = 3;
    public int $timeout = 300;
    public int $uniqueFor = 600;

    public function __construct(
        public int $botId
    ) {
        if (!app()->environment('testing')) {
            $this->onConnection(config('queue.bot_connection', 'redis'));
            $this->onQueue('bots');
        }
    }

    public function uniqueId(): string
    {
        return (string) $this->botId;
    }

    public function handle(BotTurnService $botTurnService): void
    {
        $execLock = Cache::lock('bot_turn_exec_' . $this->botId, 240);
        if (!$execLock->get()) {
            return;
        }

        try {
            $botTurnService->processBotTurn($this->botId);
        } catch (Throwable $e) {
            if (BotTurnService::isTransientDbDisconnect($e)) {
                Log::channel('bots')->warning("Transient DB disconnect during bot turn {$this->botId}; releasing job for 15s.");
                $this->release(15);

                return;
            }
            Log::channel('bots')->error("Failed to execute bot turn for bot ID {$this->botId}: " . $e->getMessage(), [
                'exception' => $e,
            ]);
        } finally {
            $execLock->release();
        }
    }
}
