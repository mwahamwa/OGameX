<?php

namespace OGame\Jobs;

use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;
use OGame\Listeners\OctaneResetStateListener;
use OGame\Services\FleetMissionService;
use Throwable;

class ProcessFleetArrival implements ShouldQueue
{
    use Queueable;

    /**
     * Allow up to 250 attempts across lock-contention releases (redispatched at 200 before tinyint overflow),
     * while capping uncaught exceptions at 5 retries.
     */
    public int $tries = 250;

    public int $maxExceptions = 5;

    /**
     * The jobs.attempts column is a tinyint unsigned (max 255). Every release() increments it, so
     * before reaching that limit the job is replaced by a fresh one (attempts reset to 0).
     */
    private const MAX_ATTEMPTS_BEFORE_REDISPATCH = 200;

    /**
     * Must stay below FleetMissionService::DESTINATION_LOCK_TTL (90s) so the destination
     * lock never expires while a job is still running. Mission resolution is also guarded
     * by a row lock in FleetMissionService::updateMission().
     */
    public int $timeout = 60;

    public function __construct(public int $missionId)
    {
        $this->onQueue(FleetMissionService::ARRIVAL_QUEUE_NAME);
    }

    public function handle(FleetMissionService $fleetMissionService): void
    {
        try {
            $fleetMissionService->processDueMissionEventsForMissionId($this->missionId);
        } catch (LockTimeoutException) {
            // Another worker is already processing this destination (e.g. a large battle).
            // Release back to the queue so this job is retried once the lock is free.
            Log::warning('Fleet destination lock busy, re-queuing job', ['mission_id' => $this->missionId]);
            $this->releaseOrRedispatch(5);
        } catch (Throwable $e) {
            if (str_contains($e->getMessage(), 'Deadlock') || str_contains($e->getMessage(), '1213') || str_contains($e->getMessage(), 'Lock wait timeout')) {
                Log::warning('DB deadlock or lock wait during fleet arrival, retrying', ['mission_id' => $this->missionId, 'error' => $e->getMessage()]);
                $this->releaseOrRedispatch(2);
                return;
            }
            throw $e;
        } finally {
            app(OctaneResetStateListener::class)->handle();
        }
    }

    /**
     * Release the job back to the queue, or replace it by a fresh job when the attempts counter
     * is close to overflowing the jobs.attempts column.
     */
    private function releaseOrRedispatch(int $delay): void
    {
        $jitteredDelay = max(1, $delay + random_int(0, 3));

        try {
            retry(4, function () use ($jitteredDelay): void {
                if ($this->attempts() >= self::MAX_ATTEMPTS_BEFORE_REDISPATCH) {
                    self::dispatch($this->missionId)->delay($jitteredDelay);
                    $this->delete();
                    return;
                }

                $this->release($jitteredDelay);
            }, 40);
        } catch (Throwable $e) {
            Log::warning('DatabaseQueue release deadlock persisted; scheduler fallback will process mission', [
                'mission_id' => $this->missionId,
                'error' => $e->getMessage(),
            ]);
        }
    }

    public function failed(Throwable $exception): void
    {
        Log::error('Fleet arrival job failed permanently', [
            'mission_id' => $this->missionId,
            'error' => $exception->getMessage(),
        ]);
    }
}
