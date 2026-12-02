<?php

namespace Modules\Bots\Console\Commands;

use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Process;

/**
 * Orchestrates Phase 19 Bot AI v3 Colab API training with strict Compute Unit guardrails.
 */
#[Description('Export dataset and trigger/check credit-safe Google Colab T4 training via official Colab API.')]
#[Signature('bot:train-colab
        {--run : Provision a T4 runtime via Colab API, train, download bot_brain.onnx, and immediately delete runtime}
        {--check : Check subscription tier & eligible T4 spec via Colab API without spending Compute Units (default)}
        {--cleanup : Delete any active Colab runtimes immediately}
        {--cli : Print zero-setup google-colab-cli commands instead of calling REST API}
        {--skip-export : Skip running bot:export-ai-dataset before calling Colab API}
        {--max-minutes=8.0 : Hard wall-clock training limit in minutes}
        {--token= : Colab OAuth2 bearer token (defaults to COLAB_OAUTH_TOKEN env)}')]
class TrainBotAiColab extends Command
{
    public function handle(): int
    {
        if ((bool) $this->option('cli')) {
            $this->line('1. Authenticate (0.00 CU) & check balance: colab --auth oauth2 usage');
            $this->line('2. Run automated T4 pipeline (< 0.5 CU, auto-stops VM): ./scripts/run_colab_cli_training.sh');

            return self::SUCCESS;
        }

        $isCleanup = (bool) $this->option('cleanup');
        $isRun = (bool) $this->option('run');
        $isCheck = !$isCleanup && !$isRun;

        if ($isRun && !(bool) $this->option('skip-export')) {
            $this->info('Exporting anonymized OGameX AI dataset...');
            $exportExit = $this->call('bot:export-ai-dataset');
            if ($exportExit !== self::SUCCESS) {
                return $exportExit;
            }
        }

        $cmd = [
            'python3',
            base_path('ml/colab_api_runner.py'),
            '--max-minutes=' . (string) $this->option('max-minutes'),
            '--dataset=' . storage_path('app/bot_ai/dataset.jsonl.gz'),
            '--battle-lib=' . base_path('storage/rust-libs/libbattle_engine_ffi.so'),
            '--ml-dir=' . base_path('ml'),
            '--output=' . base_path('Modules/Bots/resources/models/bot_brain.onnx'),
        ];

        if ($isCleanup) {
            $cmd[] = '--cleanup';
        } elseif ($isCheck) {
            $cmd[] = '--check';
        }

        $token = $this->option('token');
        if (is_string($token) && $token !== '') {
            $cmd[] = '--token=' . $token;
        }

        $result = Process::timeout((int) ceil((float) $this->option('max-minutes') * 60) + 180)
            ->run($cmd, function (string $type, string $output): void {
                $this->output->write($output);
            });

        return $result->exitCode() ?? self::FAILURE;
    }
}
