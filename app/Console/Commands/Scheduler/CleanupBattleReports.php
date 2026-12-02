<?php

namespace OGame\Console\Commands\Scheduler;

use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use OGame\Models\BattleReport;
use OGame\Models\HallOfFameEntry;
use OGame\Models\Message;
use OGame\Models\User;

#[Description('Purges old bot-vs-bot battle reports and bot Hall of Fame entries to maintain database performance.')]
#[Signature('ogamex:scheduler:cleanup-battle-reports {--bot-hours=24 : Retention hours for bot-vs-bot battle reports} {--chunk=5000 : Batch size for deletions}')]
class CleanupBattleReports extends Command
{
    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        $botHours = max(1, (int) $this->option('bot-hours'));
        $chunkSize = max(500, (int) $this->option('chunk'));
        $cutoff = Date::now()->subHours($botHours);

        $this->info("Starting cleanup of bot battle reports older than {$botHours} hours (cutoff: {$cutoff->toDateTimeString()})...");

        // 1. Identify all real (human) players to protect their battles
        $humanUserIds = User::realPlayers()->pluck('id')->filter()->all();
        if (empty($humanUserIds)) {
            $humanUserIds = [1, 2]; // Default safeguard
        }

        $this->info("Protected human players: " . implode(', ', $humanUserIds));

        // 2. Identify battle report IDs involving human players (strictly protected)
        $protectedHofBattleIds = HallOfFameEntry::query()
            ->where(function ($query) use ($humanUserIds) {
                foreach ($humanUserIds as $hid) {
                    $query->orWhereJsonContains('attacker_user_ids', $hid)
                          ->orWhereJsonContains('defender_user_ids', $hid);
                }
            })
            ->pluck('battle_report_id')
            ->filter()
            ->all();

        $protectedMsgBattleIds = Message::query()
            ->whereIn('user_id', $humanUserIds)
            ->whereNotNull('battle_report_id')
            ->pluck('battle_report_id')
            ->filter()
            ->all();

        $protectedPlanetBattleIds = BattleReport::query()
            ->whereIn('planet_user_id', $humanUserIds)
            ->pluck('id')
            ->filter()
            ->all();

        $protectedBattleIds = array_unique(array_merge(
            $protectedHofBattleIds,
            $protectedMsgBattleIds,
            $protectedPlanetBattleIds
        ));

        $this->info("Protected battle report IDs: " . count($protectedBattleIds));

        // 3. Purge bot inbox messages pointing to battle reports older than cutoff
        $deletedMessagesCount = 0;
        do {
            $msgQuery = Message::query()
                ->whereNotIn('user_id', $humanUserIds)
                ->whereNotNull('battle_report_id')
                ->where('created_at', '<=', $cutoff);

            if (!empty($protectedBattleIds)) {
                $msgQuery->whereNotIn('battle_report_id', $protectedBattleIds);
            }

            $deleted = $msgQuery->limit($chunkSize)->delete();
            $deletedMessagesCount += $deleted;
            if ($deleted > 0) {
                $this->output->write(".");
            }
        } while ($deleted > 0);

        if ($deletedMessagesCount > 0) {
            $this->newLine();
        }
        $this->info("Deleted {$deletedMessagesCount} bot battle message(s).");

        // 4. Purge pure bot Hall of Fame entries older than cutoff
        $deletedHofCount = 0;
        do {
            $hofQuery = HallOfFameEntry::query()
                ->where('battle_date', '<=', $cutoff);

            if (!empty($protectedBattleIds)) {
                $hofQuery->whereNotIn('battle_report_id', $protectedBattleIds);
            }

            foreach ($humanUserIds as $hid) {
                $hofQuery->whereJsonDoesntContain('attacker_user_ids', $hid)
                         ->whereJsonDoesntContain('defender_user_ids', $hid);
            }

            $deleted = $hofQuery->limit($chunkSize)->delete();
            $deletedHofCount += $deleted;
            if ($deleted > 0) {
                $this->output->write(".");
            }
        } while ($deleted > 0);

        if ($deletedHofCount > 0) {
            $this->newLine();
        }
        $this->info("Deleted {$deletedHofCount} bot Hall of Fame entry/entries.");

        // 5. Purge BattleReport records older than cutoff (cursor-paginated chunked loop)
        $deletedBattleCount = 0;
        $extraDeletedMessagesCount = 0;
        $lastId = 0;
        while (true) {
            $brQuery = BattleReport::query()
                ->where('id', '>', $lastId)
                ->where('created_at', '<=', $cutoff);

            if (!empty($protectedBattleIds)) {
                $brQuery->whereNotIn('id', $protectedBattleIds);
            }

            $brQuery->where(function ($q) use ($humanUserIds) {
                $q->whereNotIn('planet_user_id', $humanUserIds)
                  ->orWhereNull('planet_user_id');
            });

            // Double safeguard: ensure no human message points to this battle
            $brQuery->whereNotExists(function ($sub) use ($humanUserIds) {
                $sub->select(DB::raw(1))
                    ->from('messages')
                    ->whereColumn('messages.battle_report_id', 'battle_reports.id')
                    ->whereIn('messages.user_id', $humanUserIds);
            });

            $candidateIds = $brQuery->orderBy('id')->limit($chunkSize)->pluck('id')->all();
            if (empty($candidateIds)) {
                break;
            }

            $lastId = (int) end($candidateIds);

            $extraDeletedMessages = Message::query()
                ->whereNotIn('user_id', $humanUserIds)
                ->whereIn('battle_report_id', $candidateIds)
                ->delete();
            $extraDeletedMessagesCount += $extraDeletedMessages;

            $deleted = BattleReport::query()
                ->whereIn('id', $candidateIds)
                ->whereNotExists(function ($sub) {
                    $sub->select(DB::raw(1))
                        ->from('messages')
                        ->whereColumn('messages.battle_report_id', 'battle_reports.id');
                })
                ->delete();
            $deletedBattleCount += $deleted;
            if ($deleted > 0 || $extraDeletedMessages > 0) {
                $this->output->write(".");
            }
        }

        if ($extraDeletedMessagesCount > 0) {
            $this->info("Deleted {$extraDeletedMessagesCount} remaining bot battle message(s) referencing expired battle reports.");
        }

        if ($deletedBattleCount > 0) {
            $this->newLine();
        }
        $this->info("Deleted {$deletedBattleCount} old bot battle report(s).");

        return Command::SUCCESS;
    }
}
