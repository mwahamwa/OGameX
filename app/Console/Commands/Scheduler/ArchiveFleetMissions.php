<?php

namespace OGame\Console\Commands\Scheduler;

use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;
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
    private const int CHUNK_SIZE = 2000;

    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        $lock = Cache::lock('ogamex:archive_fleet_missions_lock', 3600);
        if (!$lock->get()) {
            $this->info('ArchiveFleetMissions is already running; skipping overlapping execution.');

            return Command::SUCCESS;
        }

        try {
            $days = (int) $this->option('days');
            if ($days <= 0) {
                $days = 3;
            }

            $cutoffDate = Date::now()->subDays($days);
            $cutoffTimestamp = $cutoffDate->timestamp;
            // LifeformService::canDiscover() enforces a 7-day per-coordinate scan cooldown.
            $lifeformLogCutoffDate = Date::now()->subDays(max($days, 7));
            $deletedCount = 0;

            DB::statement('SET FOREIGN_KEY_CHECKS=0');

            try {
                // Split (processed = 1 OR canceled = 1) into index-friendly branches matching
                // fleet_missions_arrival_processing_index (processed, canceled, time_arrival, ...)
                // so each chunk uses a B-Tree range scan instead of scanning the full table.
                foreach ([[1, 0], [0, 1], [1, 1]] as [$processedFlag, $canceledFlag]) {
                    $deletedCount += $this->purgeInChunks(
                        fn (): Builder => FleetMission::query()
                            ->where('processed', $processedFlag)
                            ->where('canceled', $canceledFlag)
                            ->where('time_arrival', '<=', $cutoffTimestamp)
                    );
                }

                $deletedUnits = $this->purgeInChunks(
                    fn (): Builder => UnitQueue::query()
                        ->where('processed', 1)
                        ->where('time_end', '<=', $cutoffTimestamp)
                );

                $deletedBuildings = $this->purgeInChunks(
                    fn (): Builder => BuildingQueue::query()
                        ->where(function (Builder $query): void {
                            $query->where('processed', 1)
                                ->orWhere('canceled', 1);
                        })
                        ->where('updated_at', '<=', $cutoffDate)
                );

                $deletedResearch = $this->purgeInChunks(
                    fn (): Builder => ResearchQueue::query()
                        ->where(function (Builder $query): void {
                            $query->where('processed', 1)
                                ->orWhere('canceled', 1);
                        })
                        ->where('updated_at', '<=', $cutoffDate)
                );

                $deletedLogs = $this->purgeInChunks(
                    fn (): Builder => LifeformDiscoveryLog::query()
                        ->where('created_at', '<=', $lifeformLogCutoffDate)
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
        } finally {
            $lock->release();
        }
    }

    /**
     * Delete matching records by small primary-key batches to avoid InnoDB secondary-index
     * gap locks (which would stall concurrent INSERTs) and disk write bursts.
     *
     * @template TModel of Model
     * @param callable(): Builder<TModel> $buildQuery
     */
    private function purgeInChunks(callable $buildQuery): int
    {
        $totalDeleted = 0;

        while (true) {
            $query = $buildQuery();
            /** @var array<int, int|string> $ids */
            $ids = $query->limit(self::CHUNK_SIZE)->pluck('id')->all();
            if ($ids === []) {
                break;
            }

            $deleted = $query->getModel()->newQuery()->whereIn('id', $ids)->delete();
            $totalDeleted += $deleted;

            if (count($ids) === self::CHUNK_SIZE) {
                // Pace bulk purges so InnoDB page_cleaner does not saturate disk write bandwidth.
                usleep(30_000);
            }
        }

        return $totalDeleted;
    }
}
