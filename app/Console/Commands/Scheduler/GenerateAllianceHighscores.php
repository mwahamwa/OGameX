<?php

namespace OGame\Console\Commands\Scheduler;

use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use OGame\Models\Alliance;
use OGame\Models\AllianceHighscore;
use OGame\Models\Highscore;

#[Description('Generates Alliance Highscore data by aggregating member scores')]
#[Signature('ogamex:scheduler:generate-alliance-highscores')]
class GenerateAllianceHighscores extends Command
{
    /**
     * Execute the console command.
     */
    public function handle(): void
    {
        $this->info('Generating alliance highscores...');

        $alliances = Alliance::query();
        $bar = $this->output->createProgressBar();
        $bar->start($alliances->count());

        $alliances->chunk(100, function ($allianceChunk) use (&$bar) {
            $allianceIds = $allianceChunk->pluck('id')->all();
            $memberScores = Highscore::query()
                ->join('users', 'highscores.player_id', '=', 'users.id')
                ->whereIn('users.alliance_id', $allianceIds)
                ->groupBy('users.alliance_id')
                ->selectRaw('
                    users.alliance_id,
                    COALESCE(SUM(highscores.general), 0) as total_general,
                    COALESCE(SUM(highscores.economy), 0) as total_economy,
                    COALESCE(SUM(highscores.research), 0) as total_research,
                    COALESCE(SUM(highscores.military_built), 0) as total_military,
                    COALESCE(SUM(highscores.lifeform), 0) as total_lifeform,
                    COALESCE(SUM(highscores.honor_points), 0) as total_honor
                ')
                ->get()
                ->keyBy('alliance_id');

            $records = [];
            $now = now();
            foreach ($allianceChunk as $alliance) {
                $scores = $memberScores->get($alliance->id);
                $records[] = [
                    'alliance_id' => $alliance->id,
                    'general' => $scores->total_general ?? 0,
                    'economy' => $scores->total_economy ?? 0,
                    'research' => $scores->total_research ?? 0,
                    'military' => $scores->total_military ?? 0,
                    'lifeform' => $scores->total_lifeform ?? 0,
                    'honor_points' => $scores->total_honor ?? 0,
                    'created_at' => $now,
                    'updated_at' => $now,
                ];
                $bar->advance();
            }

            if (!empty($records)) {
                AllianceHighscore::upsert(
                    $records,
                    ['alliance_id'],
                    ['general', 'economy', 'research', 'military', 'lifeform', 'honor_points', 'updated_at']
                );
            }
        });

        $bar->finish();
        $this->info("\nAlliance highscores generated successfully!");
    }
}
