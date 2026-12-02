<?php

namespace Modules\ProjectOrion\Console\Commands;

use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Modules\ProjectOrion\Services\OrionAnomalyService;

#[Description('Resolve due Project Orion anomaly waves and expire untouched scans.')]
#[Signature('ogamex:orion:resolve-anomalies')]
class ResolveOrionAnomalies extends Command
{
    public function handle(OrionAnomalyService $anomalyService): int
    {
        $resolved = $anomalyService->resolveAllDueWaves();
        $this->info("Resolved {$resolved} due Project Orion wave(s).");

        return self::SUCCESS;
    }
}
