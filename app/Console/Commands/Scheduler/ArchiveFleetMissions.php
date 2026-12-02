<?php

namespace OGame\Console\Commands\Scheduler;

use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use OGame\Models\BuildingQueue;
use OGame\Models\FleetMission;
use OGame\Models\LifeformDiscoveryLog;
use OGame\Models\ResearchQueue;
use OGame\Models\UnitQueue;

#[Description('Purges processed and canceled fleet missions and stale queues older than the retention period.')]
#[Signature('ogamex:scheduler:archive-fleet-missions {--days=3 : Number of days of processed missions to retain}')]
class ArchiveFleetMissions extends Command
{
    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        $days = (int) $this->option('days');
        if ($days <= 0) {
            $days = 3;
        }

        $cutoffDate = Date::now()->subDays($days);
        $cutoffTimestamp = $cutoffDate->timestamp;
        $deletedCount = 0;

        DB::statement('SET FOREIGN_KEY_CHECKS=0');

        try {
            $deletedCount = $this->purgeInChunks(
                fn () => FleetMission::query()
                    ->where(function ($query): void {
                        $query->where('processed', 1)
                            ->orWhere('canceled', 1);
                    })
                    ->where('time_arrival', '<=', $cutoffTimestamp)
            );

            $deletedUnits = $this->purgeInChunks(
                fn () => UnitQueue::query()
                    ->where('processed', 1)
                    ->where('time_end', '<=', $cutoffTimestamp)
            );

            $deletedBuildings = $this->purgeInChunks(
                fn () => BuildingQueue::query()
                    ->where(function ($query): void {
                        $query->where('processed', 1)
                            ->orWhere('canceled', 1);
                    })
                    ->where('updated_at', '<=', $cutoffDate)
            );

            $deletedResearch = $this->purgeInChunks(
                fn () => ResearchQueue::query()
                    ->where(function ($query): void {
                        $query->where('processed', 1)
                            ->orWhere('canceled', 1);
                    })
                    ->where('updated_at', '<=', $cutoffDate)
            );

            $deletedLogs = $this->purgeInChunks(
                fn () => LifeformDiscoveryLog::query()
                    ->where('created_at', '<=', $cutoffDate)
            );
        } finally {
            DB::statement('SET FOREIGN_KEY_CHECKS=1');
        }

        $this->info(
            "Archived/Deleted {$deletedCount} fleet mission(s), {$deletedUnits} unit queue(s), "
            . "{$deletedBuildings} building queue(s), {$deletedResearch} research queue(s), "
            . "and {$deletedLogs} lifeform log(s) older than {$days} days."
        );

        return Command::SUCCESS;
    }

    /**
     * Delete matching records in 10,000-row batches to avoid long table locks.
     */
    private function purgeInChunks(callable $buildQuery): int
    {
        $totalDeleted = 0;

        do {
            $deleted = $buildQuery()->limit(10000)->delete();
            $totalDeleted += $deleted;
        } while ($deleted > 0);

        return $totalDeleted;
    }
}
