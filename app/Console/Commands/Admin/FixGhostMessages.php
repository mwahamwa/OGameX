<?php

declare(strict_types=1);

namespace OGame\Console\Commands\Admin;

use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use OGame\Factories\GameMessageFactory;
use OGame\Models\Message;

#[Description('Detect and repair ghost messages and reconcile unread message counts.')]
#[Signature('ogamex:admin:fix-ghost-messages {--dry-run : Only report anomalies without modifying data}')]
class FixGhostMessages extends Command
{
    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        $this->info('Scanning for orphan messages and unrecognized message keys...');

        // 1. Identify orphan messages whose user no longer exists
        $orphanCount = Message::whereNotExists(function ($query) {
            $query->select(DB::raw(1))->from('users')->whereColumn('users.id', 'messages.user_id');
        })->count();

        $this->line("Orphan messages (user deleted): {$orphanCount}");

        // 2. Identify messages with keys not registered in GameMessageFactory
        $validKeys = array_keys(GameMessageFactory::getAllGameMessages());
        $unknownMessages = Message::whereNotIn('key', $validKeys)->get();

        $this->line("Messages with unregistered keys: " . $unknownMessages->count());

        if ($this->option('dry-run')) {
            $this->warn('Dry-run mode: no changes applied.');
            return self::SUCCESS;
        }

        // Delete orphan messages
        if ($orphanCount > 0) {
            $deleted = Message::whereNotExists(function ($query) {
                $query->select(DB::raw(1))->from('users')->whereColumn('users.id', 'messages.user_id');
            })->delete();
            $this->info("✓ Deleted {$deleted} orphan message(s).");
        }

        // Mark unread messages with unregistered keys as read so they no longer inflate the unread counter
        if ($unknownMessages->isNotEmpty()) {
            $unreadUnknown = Message::whereNotIn('key', $validKeys)->where('viewed', 0)->update(['viewed' => 1]);
            $this->info("✓ Marked {$unreadUnknown} unhandled message(s) as read.");
        }

        $this->info('Message integrity successfully reconciled!');
        return self::SUCCESS;
    }
}
