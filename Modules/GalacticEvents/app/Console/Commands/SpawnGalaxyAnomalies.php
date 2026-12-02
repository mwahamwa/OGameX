<?php

namespace Modules\GalacticEvents\Console\Commands;

use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Modules\GalacticEvents\Services\GalaxyAnomalyService;

#[Description('Spawn random space events and clean up expired galaxy anomalies')]
#[Signature('ogamex:scheduler:spawn-anomalies')]
class SpawnGalaxyAnomalies extends Command
{
    public function __construct(private readonly GalaxyAnomalyService $anomalyService)
    {
        parent::__construct();
    }

    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        $this->info('Starting galaxy anomalies update cycle...');

        // 1. Clean up expired/depleted anomalies
        $cleaned = $this->anomalyService->cleanupExpiredAnomalies();
        if ($cleaned > 0) {
            $this->info("Cleaned up {$cleaned} expired or depleted galaxy anomalies.");
        }

        // 2. Spawn new anomalies if below cap
        $spawned = $this->anomalyService->spawnRandomAnomalies(count: 3, maxActiveCap: 15);
        $spawnedCount = count($spawned);
        $this->info("Spawned {$spawnedCount} new dynamic space anomalies.");

        foreach ($spawned as $anomaly) {
            $this->line(" - [{$anomaly->type}] at {$anomaly->galaxy}:{$anomaly->system}:{$anomaly->position} (Intensity: {$anomaly->intensity}%, expires at {$anomaly->expires_at->toDateTimeString()})");
        }

        $this->info('Galaxy anomalies update cycle completed successfully.');
        return 0;
    }
}
