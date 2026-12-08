<?php

namespace OGame\Queue;

use Illuminate\Contracts\Queue\Queue;
use Illuminate\Database\Connection;
use Illuminate\Queue\Connectors\DatabaseConnector;
use RuntimeException;

class DeadlockRetryingDatabaseConnector extends DatabaseConnector
{
    /**
     * Establish a database queue connection backed by DeadlockRetryingDatabaseQueue.
     *
     * @param  array<string, mixed>  $config
     */
    public function connect(array $config): Queue
    {
        $connection = $this->connections->connection($config['connection'] ?? null);
        if (!$connection instanceof Connection) {
            throw new RuntimeException('DeadlockRetryingDatabaseQueue requires an Illuminate\Database\Connection instance.');
        }

        return new DeadlockRetryingDatabaseQueue(
            $connection,
            (string) $config['table'],
            (string) $config['queue'],
            (int) ($config['retry_after'] ?? 60),
            (bool) ($config['after_commit'] ?? false)
        );
    }
}
