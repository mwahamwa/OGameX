<?php

namespace Modules\Bots\Console\Commands;

use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Modules\Bots\Services\AdminAutopilotService;

#[Signature('bot:autopilot {--user= : Specific admin user ID (defaults to config bots.admin_autopilot_user_ids)} {--dry-run : Preview actions without executing} {--force : Ignore lock and enabled toggle}')]
#[Description('Run safe economy, defense bunker, research, LF, Orion, and utility-fleet autopilot for configured human Admin accounts (never attacks or spends DM).')]
class RunAdminAutopilot extends Command
{
    public function handle(AdminAutopilotService $autopilot): int
    {
        $force = (bool) $this->option('force');
        $dryRun = (bool) $this->option('dry-run');

        if (!$force && !$dryRun && !$autopilot->isEnabled()) {
            $this->info('Admin autopilot is currently disabled (enable via /admin/bots or ADMIN_AUTOPILOT_ENABLED=true).');

            return self::SUCCESS;
        }

        $userOpt = $this->option('user');
        $userIds = is_string($userOpt) && trim($userOpt) !== ''
            ? [(int) trim($userOpt)]
            : $autopilot->getConfiguredUserIds();

        if ($userIds === []) {
            $this->warn('No admin autopilot user IDs configured.');

            return self::SUCCESS;
        }

        foreach ($userIds as $userId) {
            if ($userId <= 0) {
                continue;
            }
            $res = $autopilot->processAccount(
                $userId,
                fn (string $msg) => $this->line($msg),
                $dryRun,
                $force
            );
            $this->info(sprintf(
                'Autopilot user #%d: executed=%d bunker_built=%d skipped=%s%s',
                $userId,
                $res['executed'],
                $res['bunker_built'],
                $res['skipped'] ? 'yes' : 'no',
                $res['reason'] !== null ? " ({$res['reason']})" : ''
            ));
        }

        return self::SUCCESS;
    }
}
