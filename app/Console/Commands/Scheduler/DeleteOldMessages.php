<?php

namespace OGame\Console\Commands\Scheduler;

use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Builder;
use OGame\Models\BattleReport;
use OGame\Models\ChatMessage;
use OGame\Models\EspionageReport;
use OGame\Models\HallOfFameEntry;
use OGame\Models\Message;
use OGame\Models\User;

#[Description('Deletes player inbox messages, associated reports and archives chat messages older than the retention period.')]
#[Signature('ogamex:scheduler:delete-old-messages {--days=7 : Number of days to retain messages} {--bot-days=1 : Number of days to retain bot messages} {--bot-hours= : Number of hours to retain bot messages (overrides bot-days)} {--purge-bot-flavor : Purge all bot messages not used by bot AI}')]
class DeleteOldMessages extends Command
{
    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        $days = (int)$this->option('days');
        if ($days <= 0) {
            $days = 7;
        }

        $botCutoff = now()->subDays(1);
        if ($this->option('bot-hours') !== null) {
            $botHours = max(0, (int)$this->option('bot-hours'));
            $botCutoff = now()->subHours($botHours);
        } else {
            $botDays = (int)$this->option('bot-days');
            if ($botDays <= 0) {
                $botDays = 1;
            }
            $botCutoff = now()->subDays($botDays);
        }

        $cutoff = now()->subDays($days);
        $deletedCount = 0;
        $deletedEspionageReports = 0;
        $deletedBattleReports = 0;
        $archivedCount = 0;

        $purgeMessages = function (Builder $query) use (&$deletedCount, &$deletedEspionageReports, &$deletedBattleReports): void {
            $query->chunkById(1000, function ($messages) use (&$deletedCount, &$deletedEspionageReports, &$deletedBattleReports): void {
                $espionageIds = $messages->pluck('espionage_report_id')->filter()->unique()->all();
                $battleIds = $messages->pluck('battle_report_id')->filter()->unique()->all();

                // Delete messages first to satisfy foreign key constraints
                $deletedCount += retry(3, fn () => Message::whereIn('id', $messages->modelKeys())->delete(), 50);

                // Clean up orphaned espionage reports
                if (!empty($espionageIds)) {
                    $referencedEspionageIds = Message::whereIn('espionage_report_id', $espionageIds)
                        ->pluck('espionage_report_id')
                        ->filter()
                        ->all();
                    $orphanEspionageIds = array_diff($espionageIds, $referencedEspionageIds);
                    if (!empty($orphanEspionageIds)) {
                        $deletedEspionageReports += retry(3, fn () => EspionageReport::whereIn('id', $orphanEspionageIds)->delete(), 50);
                    }
                }

                // Clean up orphaned battle reports (excluding those immortalized in the Hall of Fame involving humans)
                if (!empty($battleIds)) {
                    $referencedBattleIds = Message::whereIn('battle_report_id', $battleIds)
                        ->pluck('battle_report_id')
                        ->filter()
                        ->all();
                    $humanUserIds = User::realPlayers()->pluck('id')->all();
                    $hofBattleIds = HallOfFameEntry::whereIn('battle_report_id', $battleIds)
                        ->where(function ($query) use ($humanUserIds) {
                            foreach ($humanUserIds as $hid) {
                                $query->orWhereJsonContains('attacker_user_ids', $hid)
                                      ->orWhereJsonContains('defender_user_ids', $hid);
                            }
                        })
                        ->pluck('battle_report_id')
                        ->all();
                    $protectedBattleIds = array_unique(array_merge($referencedBattleIds, $hofBattleIds));
                    $orphanBattleIds = array_diff($battleIds, $protectedBattleIds);
                    if (!empty($orphanBattleIds)) {
                        HallOfFameEntry::whereIn('battle_report_id', $orphanBattleIds)->delete();
                        $deletedBattleReports += retry(3, fn () => BattleReport::whereIn('id', $orphanBattleIds)->delete(), 50);
                    }
                }
            });
        };

        // 1. Purge bot messages older than bot retention window
        $botUserIds = User::bots()->pluck('id')->all();
        if (!empty($botUserIds)) {
            if ($this->option('purge-bot-flavor')) {
                $purgeMessages(
                    Message::whereIn('user_id', $botUserIds)
                        ->whereNotIn('key', ['espionage_report', 'espionage_detected', 'battle_report'])
                );
            }

            $purgeMessages(
                Message::whereIn('user_id', $botUserIds)->where('created_at', '<=', $botCutoff)
            );
        }

        // 2. Purge remaining messages older than standard retention window
        $purgeMessages(
            Message::where('created_at', '<=', $cutoff)
        );

        // 3. Purge old chat messages
        ChatMessage::where('created_at', '<=', $cutoff)
            ->chunkById(1000, function ($messages) use (&$archivedCount): void {
                $archivedCount += retry(3, fn () => ChatMessage::whereIn('id', $messages->modelKeys())->delete(), 50);
            });

        $this->info("Deleted {$deletedCount} inbox message(s) ({$deletedEspionageReports} spy reports, {$deletedBattleReports} battle reports).");
        $this->info("Archived {$archivedCount} chat message(s) older than {$days} days.");

        return Command::SUCCESS;
    }
}
