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

        // 2. Purge bot inbox messages pointing to pure bot battle reports older than cutoff
        //    using PK-chunked deletes and SQL NOT EXISTS (never loading unbounded ID lists into PHP).
        $deletedMessagesCount = 0;
        $lastMessageId = 0;
        while (true) {
            $msgIds = Message::query()
                ->where('id', '>', $lastMessageId)
                ->whereNotIn('user_id', $humanUserIds)
                ->whereNotNull('battle_report_id')
                ->where('created_at', '<=', $cutoff)
                ->whereNotExists(function ($sub) use ($humanUserIds): void {
                    $sub->select(DB::raw(1))
                        ->from('battle_reports')
                        ->whereColumn('battle_reports.id', 'messages.battle_report_id')
                        ->whereIn('battle_reports.planet_user_id', $humanUserIds);
                })
                ->whereNotExists(function ($sub) use ($humanUserIds): void {
                    $sub->select(DB::raw(1))
                        ->from('messages as hm')
                        ->whereColumn('hm.battle_report_id', 'messages.battle_report_id')
                        ->whereIn('hm.user_id', $humanUserIds);
                })
                ->orderBy('id')
                ->limit($chunkSize)
                ->pluck('id')
                ->all();

            if ($msgIds === []) {
                break;
            }

            $lastMessageId = (int) end($msgIds);
            $deleted = Message::query()->whereIn('id', $msgIds)->delete();
            $deletedMessagesCount += $deleted;
            if ($deleted > 0) {
                $this->output->write('.');
            }
        }

        if ($deletedMessagesCount > 0) {
            $this->newLine();
        }
        $this->info("Deleted {$deletedMessagesCount} bot battle message(s).");

        // 3. Purge pure bot Hall of Fame entries older than cutoff (PK-chunked)
        $deletedHofCount = 0;
        $lastHofId = 0;
        while (true) {
            $hofQuery = HallOfFameEntry::query()
                ->where('id', '>', $lastHofId)
                ->where('battle_date', '<=', $cutoff)
                ->whereNotExists(function ($sub) use ($humanUserIds): void {
                    $sub->select(DB::raw(1))
                        ->from('battle_reports')
                        ->whereColumn('battle_reports.id', 'hall_of_fame_entries.battle_report_id')
                        ->whereIn('battle_reports.planet_user_id', $humanUserIds);
                });

            foreach ($humanUserIds as $hid) {
                $hofQuery->whereJsonDoesntContain('attacker_user_ids', $hid)
                    ->whereJsonDoesntContain('defender_user_ids', $hid);
            }

            $hofIds = $hofQuery->orderBy('id')->limit($chunkSize)->pluck('id')->all();
            if ($hofIds === []) {
                break;
            }

            $lastHofId = (int) end($hofIds);
            $deleted = HallOfFameEntry::query()->whereIn('id', $hofIds)->delete();
            $deletedHofCount += $deleted;
            if ($deleted > 0) {
                $this->output->write('.');
            }
        }

        if ($deletedHofCount > 0) {
            $this->newLine();
        }
        $this->info("Deleted {$deletedHofCount} bot Hall of Fame entry/entries.");

        // 4. Purge BattleReport records older than cutoff (cursor-paginated PK-chunked loop)
        $deletedBattleCount = 0;
        $extraDeletedMessagesCount = 0;
        $lastId = 0;
        while (true) {
            $brQuery = BattleReport::query()
                ->where('id', '>', $lastId)
                ->where('created_at', '<=', $cutoff)
                ->where(function ($q) use ($humanUserIds): void {
                    $q->whereNotIn('planet_user_id', $humanUserIds)
                        ->orWhereNull('planet_user_id');
                })
                ->whereNotExists(function ($sub) use ($humanUserIds): void {
                    $sub->select(DB::raw(1))
                        ->from('messages')
                        ->whereColumn('messages.battle_report_id', 'battle_reports.id')
                        ->whereIn('messages.user_id', $humanUserIds);
                })
                ->whereNotExists(function ($sub) use ($humanUserIds): void {
                    $sub->select(DB::raw(1))
                        ->from('hall_of_fame_entries')
                        ->whereColumn('hall_of_fame_entries.battle_report_id', 'battle_reports.id')
                        ->where(function ($q) use ($humanUserIds): void {
                            foreach ($humanUserIds as $hid) {
                                $q->orWhereJsonContains('attacker_user_ids', $hid)
                                    ->orWhereJsonContains('defender_user_ids', $hid);
                            }
                        });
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
