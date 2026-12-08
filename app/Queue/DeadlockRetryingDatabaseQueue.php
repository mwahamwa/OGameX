<?php

namespace OGame\Queue;

use Closure;
use Illuminate\Contracts\Queue\Job;
use Illuminate\Database\DeadlockException;
use Illuminate\Queue\DatabaseQueue;
use Illuminate\Queue\Jobs\DatabaseJob;
use Throwable;

/**
 * Extends Laravel's DatabaseQueue so MariaDB/MySQL InnoDB deadlocks (SQLSTATE 40001)
 * and lock wait timeouts during concurrent worker pop/delete/release calls retry cleanly
 * with jittered backoff before a job can ever be marked failed.
 */
class DeadlockRetryingDatabaseQueue extends DatabaseQueue
{
    private const int TRANSACTION_ATTEMPTS = 5;

    /**
     * Pop the next job off of the queue with deadlock retries.
     *
     * @param  string|null  $queue
     */
    public function pop($queue = null): Job|null
    {
        $queue = $this->getQueue($queue);
        $jobRecord = null;

        try {
            return $this->runWithDeadlockRetry(function () use ($queue, &$jobRecord): Job|null {
                $jobRecord = null;
                if ($jobRecord = $this->getNextAvailableJob($queue)) {
                    return $this->marshalJob($queue, $jobRecord);
                }

                return null;
            });
        } catch (Throwable $e) {
            if ($jobRecord) {
                try {
                    (new DatabaseJob(
                        $this->container,
                        $this,
                        $jobRecord,
                        $this->connectionName,
                        $queue
                    ))->fail($e);
                } catch (Throwable) {
                    // Ignore and throw the original exception.
                }
            }

            throw $e;
        }
    }

    /**
     * Delete a reserved job from the queue with deadlock retries.
     *
     * @param  string  $queue
     * @param  string  $id
     */
    public function deleteReserved($queue, $id): void
    {
        $this->runWithDeadlockRetry(function () use ($id): void {
            if ($this->database->table($this->table)->lockForUpdate()->find($id)) {
                $this->database->table($this->table)->where('id', $id)->delete();
            }
        });
    }

    /**
     * Delete a reserved job from the reserved queue and release it with deadlock retries.
     *
     * @param  string  $queue
     * @param  DatabaseJob  $job
     * @param  int  $delay
     */
    public function deleteAndRelease($queue, $job, $delay): void
    {
        $this->runWithDeadlockRetry(function () use ($queue, $job, $delay): void {
            if ($this->database->table($this->table)->lockForUpdate()->find($job->getJobId())) {
                $this->database->table($this->table)->where('id', $job->getJobId())->delete();
            }

            $this->release($queue, $job->getJobRecord(), $delay);
        });
    }

    /**
     * @template TReturn
     *
     * @param  Closure(): TReturn  $callback
     * @return TReturn
     */
    private function runWithDeadlockRetry(Closure $callback): mixed
    {
        return retry(
            self::TRANSACTION_ATTEMPTS,
            fn (): mixed => $this->database->transaction(fn (): mixed => $callback()),
            static fn (): int => random_int(15, 45),
            static fn (Throwable $e): bool => self::isConcurrencyFailure($e)
        );
    }

    private static function isConcurrencyFailure(Throwable $e): bool
    {
        if ($e instanceof DeadlockException) {
            return true;
        }

        $msg = $e->getMessage();

        return str_contains($msg, 'SQLSTATE[40001]')
            || str_contains($msg, '1213 Deadlock')
            || str_contains($msg, 'Deadlock found')
            || str_contains($msg, '1205 Lock wait timeout');
    }
}
