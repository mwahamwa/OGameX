<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Cache;
use Modules\Bots\Jobs\ExecuteBotTurnJob;
use Modules\Bots\Services\BotTurnService;
use OGame\Models\User;
use Tests\IsolatedAccountTestCase;

/**
 * Test Bot Parallel and Synchronous execution modes.
 */
class BotParallelExecutionTest extends IsolatedAccountTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Cache::lock('bot_run_execution_lock', 60)->forceRelease();
        Cache::lock("bot_turn_{$this->currentUserId}", 120)->forceRelease();

        // Mark the test account created by AccountTestCase as bot
        User::where('id', $this->currentUserId)->update(['is_bot' => true]);
    }

    protected function tearDown(): void
    {
        Cache::lock('bot_run_execution_lock', 60)->forceRelease();
        Cache::lock("bot_turn_{$this->currentUserId}", 120)->forceRelease();

        parent::tearDown();
    }

    /**
     * Test synchronous execution of a bot turn via command.
     */
    public function testBotRunSyncExecutesSuccessfully(): void
    {
        $this->artisan('bot:run', [
            '--sync' => true,
            '--bot' => (string)$this->currentUserId,
        ]);

        $updatedBot = User::find($this->currentUserId);
        $this->assertNotNull($updatedBot);
        $this->assertNotNull($updatedBot->time);
    }

    /**
     * Test asynchronous dispatching of bot turn jobs via queue.
     */
    public function testBotRunAsyncDispatchesQueueJobs(): void
    {
        Bus::fake();

        $this->artisan('bot:run', [
            '--async' => true,
            '--bot' => (string)$this->currentUserId,
        ]);

        Bus::assertDispatched(ExecuteBotTurnJob::class, function (ExecuteBotTurnJob $job) {
            return $job->botId === $this->currentUserId;
        });
    }

    /**
     * Test that ExecuteBotTurnJob handle method executes cleanly.
     */
    public function testExecuteBotTurnJobHandle(): void
    {
        $job = new ExecuteBotTurnJob($this->currentUserId);
        $botTurnService = app(BotTurnService::class);

        $job->handle($botTurnService);

        $updatedBot = User::find($this->currentUserId);
        $this->assertNotNull($updatedBot);
        $this->assertNotNull($updatedBot->time);
    }

    /**
     * Test that atomic lock prevents concurrent execution of the same bot.
     */
    public function testBotTurnAtomicLockPreventsConcurrency(): void
    {
        $lock = Cache::lock("bot_turn_{$this->currentUserId}", 60);
        $this->assertTrue($lock->get());

        $botTurnService = app(BotTurnService::class);
        $logged = false;
        $botTurnService->processBotTurn($this->currentUserId, function () use (&$logged) {
            $logged = true;
        }, force: false);

        // When locked and not forced, logger is not invoked and execution is skipped
        $this->assertFalse($logged);

        $lock->release();
    }
}
