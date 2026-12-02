<?php

namespace OGame\Console\Commands\Scheduler;

use DirectoryIterator;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Date;

#[Description('Purge stale bot AI trajectory backups, expired rotated logs, and old dataset archives.')]
#[Signature('ogamex:scheduler:cleanup-bot-ai-data
        {--retention-days=7 : Retention days for rotated .jsonl.1 logs and scratch dataset exports}
        {--dry-run : Report eligible files without deleting them}')]
class CleanupBotAiData extends Command
{
    public function handle(): int
    {
        $retentionDays = max(1, (int) $this->option('retention-days'));
        $dryRun = (bool) $this->option('dry-run');
        $cutoffTs = Date::now()->subDays($retentionDays)->timestamp;
        $datasetCutoffTs = Date::now()->subDay()->timestamp;
        $onnxBakCutoffTs = Date::now()->subDays(max(30, $retentionDays))->timestamp;

        $activePath = (string) config('bots.trajectory_log_path', storage_path('app/bot_ai/trajectories.jsonl'));
        $activeRealPath = is_file($activePath) ? realpath($activePath) : false;
        $botAiDir = dirname($activePath);

        $deletedCount = 0;
        $freedBytes = 0;

        if (is_dir($botAiDir)) {
            foreach (new DirectoryIterator($botAiDir) as $entry) {
                if ($entry->isDot() || !$entry->isFile()) {
                    continue;
                }
                $path = $entry->getPathname();
                if ($activeRealPath !== false && realpath($path) === $activeRealPath) {
                    continue;
                }

                $name = $entry->getFilename();
                $mtime = (int) $entry->getMTime();
                $shouldDelete = false;

                if (preg_match('/\.jsonl\.bak(\.\d+)?$/', $name) === 1) {
                    $shouldDelete = true;
                } elseif (preg_match('/^dataset.*\.jsonl\.gz$/', $name) === 1 && $mtime <= $datasetCutoffTs) {
                    $shouldDelete = true;
                } elseif (preg_match('/\.jsonl\.\d+$/', $name) === 1 && $mtime <= $cutoffTs) {
                    $shouldDelete = true;
                }

                if ($shouldDelete) {
                    $size = max(0, (int) $entry->getSize());
                    if ($dryRun || @unlink($path)) {
                        $deletedCount++;
                        $freedBytes += $size;
                    }
                }
            }
        }

        $scratchBotAiDir = base_path('scratch/bot_ai');
        if (is_dir($scratchBotAiDir)) {
            foreach (new DirectoryIterator($scratchBotAiDir) as $entry) {
                if ($entry->isDot() || !$entry->isFile()) {
                    continue;
                }
                $name = $entry->getFilename();
                $mtime = (int) $entry->getMTime();
                $shouldDelete = false;

                if (preg_match('/^dataset.*\.jsonl\.gz$/', $name) === 1 && $mtime <= $cutoffTs) {
                    $shouldDelete = true;
                } elseif ($name === 'bot_brain.prev.onnx.bak' && $mtime <= $cutoffTs) {
                    $shouldDelete = true;
                } elseif (preg_match('/\.onnx\.bak$/', $name) === 1 && $mtime <= $onnxBakCutoffTs) {
                    $shouldDelete = true;
                }

                if ($shouldDelete) {
                    $size = max(0, (int) $entry->getSize());
                    if ($dryRun || @unlink($entry->getPathname())) {
                        $deletedCount++;
                        $freedBytes += $size;
                    }
                }
            }
        }

        $freedMb = round($freedBytes / (1024 * 1024), 2);
        $prefix = $dryRun ? '[DRY-RUN] ' : '';
        $this->info("{$prefix}Bot AI cleanup complete: {$deletedCount} file(s), {$freedMb} MB freed.");

        return self::SUCCESS;
    }
}
