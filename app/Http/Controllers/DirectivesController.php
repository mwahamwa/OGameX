<?php

namespace OGame\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;
use Modules\ProjectOrion\Models\OrionAnomaly;
use Modules\ProjectOrion\Models\OrionPlanetConverter;
use OGame\Services\LifeformService;
use OGame\Services\PlayerService;

class DirectivesController extends OGameController
{
    /**
     * Entry point for /directives: if requested via AJAX, returns layer, else redirects to overview with overlay opened.
     */
    public function index(Request $request, PlayerService $player): Response|RedirectResponse
    {
        if ($request->ajax() || $request->wantsJson()) {
            return $this->layer($request, $player);
        }

        return redirect()->route('overview.index', ['openDirectives' => 1]);
    }

    /**
     * Shows the directives overlay layer for a given chapter with dynamically evaluated tasks.
     */
    public function layer(Request $request, PlayerService $player): Response
    {
        $chapterId = (int) $request->input("chapterId", 4001);
        $viewName = match ($chapterId) {
            4002 => "ingame.directives.chapters.4002",
            4003 => "ingame.directives.chapters.4003",
            4004 => "ingame.directives.chapters.4004",
            4005 => "ingame.directives.chapters.4005",
            4006 => "ingame.directives.chapters.4006",
            4007 => "ingame.directives.chapters.4007",
            4008 => "ingame.directives.chapters.4008",
            default => "ingame.directives.chapters.4001",
        };

        $html = (string) view($viewName)->render();

        $processedHtml = $this->processChapterHtml($html, $player, $chapterId);

        return response($processedHtml, 200)->header("Content-Type", "text/html; charset=UTF-8");
    }

    /**
     * Handles directive task/chapter tracking or collecting actions.
     */
    public function action(Request $request, PlayerService $player): Response
    {
        $taskId = (int) $request->input("taskId", 0);
        $chapterId = (int) $request->input("chapterId", 0);

        $collected = $this->getCollectedTaskIds($player);
        $collectedChapters = $this->getCollectedChapterIds($player);

        if ($chapterId > 0) {
            if (!in_array($chapterId, $collectedChapters)) {
                $collectedChapters[] = $chapterId;
                $this->saveCollectedChapterIds($player, $collectedChapters);
            }
            $chapterTasks = $this->getChapterTaskIds($chapterId);
            foreach ($chapterTasks as $id) {
                if (!in_array($id, $collected)) {
                    $collected[] = $id;
                }
            }
            $this->saveCollectedTaskIds($player, $collected);
            $message = __('t_ingame.directives.all_rewards_collected');
        } elseif ($taskId > 0) {
            if (!in_array($taskId, $collected)) {
                $collected[] = $taskId;
                $this->saveCollectedTaskIds($player, $collected);
            }
            $message = __('t_ingame.directives.reward_collected');
        } else {
            $message = __('t_ingame.directives.success');
        }

        $unclaimed = max(0, $this->countUnclaimedTasks($player));

        $payload = [
            "success" => true,
            "newAjaxToken" => csrf_token(),
            "unclaimedRewards" => $unclaimed,
            "claimedRewardsRendered" => $message,
            "trackedAction" => [
                "title" => "",
                "highlights" => [],
            ],
        ];

        $jsonContent = json_encode($payload);

        return response($jsonContent !== false ? $jsonContent : '{}', 200)
            ->header("Content-Type", "text/plain");
    }

    /**
     * List task IDs for a given chapter.
     *
     * @return array<int, int>
     */
    public function getChapterTaskIds(int $chapterId): array
    {
        return match ($chapterId) {
            4001 => [5001, 5002, 5003, 5004, 5005, 5006, 5007, 5008, 5009, 5010, 5011, 5012, 5013],
            4002 => [5014, 5015, 5016, 5017, 5018, 5019, 5020, 5021, 5022, 5023],
            4003 => [5024, 5025, 5026, 5027, 5028, 5029, 5030, 5031, 5032],
            4004 => [5033, 5034, 5035, 5036, 5037, 5038, 5039, 5040, 5041, 5042],
            4005 => [5043, 5044, 5045, 5046, 5047, 5048, 5049, 5050, 5051, 5052, 5053],
            4006 => [5054, 5055, 5056, 5057, 5058, 5059, 5060, 5061, 5062, 5063, 5064, 5065, 5066],
            4007 => [5067, 5068, 5069, 5070],
            4008 => [5071, 5072, 5073, 5074, 5075, 5076, 5077],
            default => [],
        };
    }

    /**
     * Check if a task requirement is fulfilled by the player empire.
     */
    public function isTaskFulfilled(int $taskId, PlayerService $player): bool
    {
        $planet = $player->planets->current();

        $lifeformService = app(LifeformService::class);
        $maxHousing = 0;
        $maxFood = 0;
        $maxResearchCentre = 0;
        $maxTech1 = 0;
        $slot3Unlocked = false;

        foreach ($player->planets->all() as $p) {
            $pl = $p->getPlanet();
            $h = max($lifeformService->getBuildingLevelBySlot($pl, 1), $lifeformService->getBuildingLevel($pl, 11101));
            if ($h > $maxHousing) {
                $maxHousing = $h;
            }
            $f = max($lifeformService->getBuildingLevelBySlot($pl, 2), $lifeformService->getBuildingLevel($pl, 11102));
            if ($f > $maxFood) {
                $maxFood = $f;
            }
            $rc = max($lifeformService->getBuildingLevelBySlot($pl, 3), $lifeformService->getBuildingLevel($pl, 11103));
            if ($rc > $maxResearchCentre) {
                $maxResearchCentre = $rc;
            }
            $slotInfo = $lifeformService->getTechSlotInfo($pl, 1);
            $t1 = max((int) ($slotInfo['level'] ?? 0), $lifeformService->getTechLevel($pl, 11201));
            if ($t1 > $maxTech1) {
                $maxTech1 = $t1;
            }
            if ($lifeformService->isSlotUnlocked($pl, 3)) {
                $slot3Unlocked = true;
            }
        }

        return match ($taskId) {
            // Directive I : Une économie solide
            5001 => true,
            5002 => $planet->getObjectLevel('metal_mine') >= 1,
            5003 => $planet->getObjectLevel('solar_plant') >= 1,
            5004 => $planet->getObjectLevel('metal_mine') >= 2,
            5005 => $planet->getObjectLevel('metal_mine') >= 1,
            5006 => $planet->getObjectLevel('solar_plant') >= 1,
            5007 => $planet->getObjectLevel('metal_mine') >= 1,
            5008 => $planet->getObjectLevel('metal_mine') >= 3 || $planet->getObjectLevel('solar_plant') >= 3,
            5009 => $planet->getObjectLevel('crystal_mine') >= 1,
            5010 => ($planet->getObjectLevel('metal_mine') >= 4 && $planet->getObjectLevel('crystal_mine') >= 2) || $planet->getObjectLevel('metal_mine') >= 5 || $planet->getObjectLevel('crystal_mine') >= 3 || $planet->getObjectLevel('solar_plant') >= 4,
            5011 => $planet->getObjectLevel('deuterium_synthesizer') >= 1,
            5012 => $planet->getObjectLevel('deuterium_synthesizer') >= 2 || ($planet->getObjectLevel('metal_mine') >= 6 && $planet->getObjectLevel('crystal_mine') >= 4),
            5013 => $planet->getObjectLevel('metal_store') >= 1 || $planet->getObjectLevel('crystal_store') >= 1 || $planet->getObjectLevel('deuterium_store') >= 1,

            // Directive II : Le premier vaisseau
            5014 => true,
            5015 => $planet->getObjectLevel('research_lab') >= 1,
            5016 => $player->getResearchLevel('energy_technology') >= 1,
            5017 => $player->getResearchLevel('combustion_drive') >= 2,
            5018 => $planet->getObjectLevel('robot_factory') >= 2,
            5019 => $planet->getObjectLevel('shipyard') >= 2,
            5020 => $planet->getObjectAmount('small_cargo') >= 1,
            5021 => true,
            5022 => true,
            5023 => true,

            // Directive III : Le savoir, c'est le pouvoir
            5024 => $player->getResearchLevel('energy_technology') >= 3,
            5025 => $planet->getObjectLevel('fusion_plant') >= 1,
            5026 => true,
            5027 => $planet->getObjectAmount('solar_satellite') >= 2 || ($planet->getObjectLevel('metal_mine') >= 8 && $planet->getObjectLevel('crystal_mine') >= 7),
            5028 => $planet->getObjectLevel('research_lab') >= 3 && $player->getResearchLevel('espionage_technology') >= 2 && $planet->getObjectLevel('shipyard') >= 3 && $player->getResearchLevel('combustion_drive') >= 3,
            5029 => $planet->getObjectAmount('espionage_probe') >= 1,
            5030 => true,
            5031 => true,
            5032 => true,

            // Directive IV : Espaces infinis
            5033 => $planet->getObjectLevel('metal_mine') >= 14 && $planet->getObjectLevel('crystal_mine') >= 12 && $planet->getObjectLevel('deuterium_synthesizer') >= 10,
            5034 => $player->getResearchLevel('espionage_technology') >= 4 && $player->getResearchLevel('impulse_drive') >= 3,
            5035 => $player->getResearchLevel('astrophysics') >= 1,
            5036 => $planet->getObjectLevel('shipyard') >= 4,
            5037 => $planet->getObjectAmount('colony_ship') >= 1,
            5038 => $player->planets->planetCount() >= 2,
            5039 => $player->planets->planetCount() >= 2,
            5040 => $player->planets->planetCount() >= 2,
            5041 => $player->getResearchLevel('computer_technology') >= 1,
            5042 => true,

            // Directive V : Protéger les frontières
            5043 => $planet->getObjectAmount('rocket_launcher') >= 1,
            5044 => $player->getResearchLevel('laser_technology') >= 3,
            5045 => $planet->getObjectAmount('light_laser') >= 1,
            5046 => $player->getResearchLevel('laser_technology') >= 6,
            5047 => $planet->getObjectAmount('heavy_laser') >= 1,
            5048 => $player->getResearchLevel('armor_technology') >= 2,
            5049 => $planet->getObjectLevel('research_lab') >= 4,
            5050 => $player->getResearchLevel('weapon_technology') >= 1,
            5051 => $planet->getObjectLevel('research_lab') >= 6,
            5052 => $player->getResearchLevel('shielding_technology') >= 1,
            5053 => $planet->getObjectAmount('heavy_fighter') >= 1,

            // Directive VI : Vie extraterrestre
            5054 => $maxHousing >= 21 && $maxFood >= 22,
            5055 => $maxResearchCentre >= 1,
            5056 => $maxTech1 >= 1,
            5057 => $player->getResearchLevel('computer_technology') >= 2,
            5058 => true,
            5059 => true,
            5060 => true,
            5061 => $maxHousing >= 22 && $maxFood >= 23,
            5062 => true,
            5063 => true,
            5064 => true,
            5065 => $maxHousing >= 23 && $maxFood >= 24 && $slot3Unlocked,
            5066 => true,

            // Directive VII : Autres conseils
            5067 => $planet->getObjectAmount('recycler') >= 1,
            5068 => true,
            5069 => true,
            5070 => true,

            // Directive VIII : Orion
            5071 => $this->countPlanetsWithIasLevel($player, 1) >= 1,
            5072 => $this->hasOrionAnomaly($player),
            5073 => $this->hasOrionAnomalyWaveStarted($player),
            5074 => $this->hasOrionLithiumConverter($player),
            5075 => $this->hasOrionAnomalyClaimed($player),
            5076 => $this->countPlanetsWithIasLevel($player, 10) >= 2,
            5077 => $this->hasOrionPvpAnomaly($player),
            default => false,
        };
    }

    /**
     * Returns total unclaimed rewards count across all chapters.
     */
    public function countUnclaimedTasks(PlayerService $player): int
    {
        $collected = $this->getCollectedTaskIds($player);
        $allTaskIds = [
            5001, 5002, 5003, 5004, 5005, 5006, 5007, 5008, 5009, 5010, 5011, 5012, 5013,
            5014, 5015, 5016, 5017, 5018, 5019, 5020, 5021, 5022, 5023,
            5024, 5025, 5026, 5027, 5028, 5029, 5030, 5031, 5032,
            5033, 5034, 5035, 5036, 5037, 5038, 5039, 5040, 5041, 5042,
            5043, 5044, 5045, 5046, 5047, 5048, 5049, 5050, 5051, 5052, 5053,
            5054, 5055, 5056, 5057, 5058, 5059, 5060, 5061, 5062, 5063, 5064, 5065, 5066,
            5067, 5068, 5069, 5070,
            5071, 5072, 5073, 5074, 5075, 5076, 5077,
        ];

        $unclaimed = 0;
        foreach ($allTaskIds as $id) {
            if (!in_array($id, $collected) && $this->isTaskFulfilled($id, $player)) {
                $unclaimed++;
            }
        }

        return $unclaimed;
    }

    /**
     * @return array<int>
     */
    private function getCollectedTaskIds(PlayerService $player): array
    {
        $user = $player->getUser();
        if (is_array($user->directives_collected)) {
            return array_map('intval', $user->directives_collected);
        }

        return array_map('intval', Cache::get("user_{$player->getId()}_directives_collected", []));
    }

    /**
     * @return array<int>
     */
    private function getCollectedChapterIds(PlayerService $player): array
    {
        $user = $player->getUser();
        if (is_array($user->directives_chapters_collected)) {
            return array_map('intval', $user->directives_chapters_collected);
        }

        return array_map('intval', Cache::get("user_{$player->getId()}_directives_chapters_collected", []));
    }

    /**
     * @param array<int> $taskIds
     */
    private function saveCollectedTaskIds(PlayerService $player, array $taskIds): void
    {
        $user = $player->getUser();
        $taskIds = array_values(array_unique(array_map('intval', $taskIds)));
        $user->directives_collected = $taskIds;
        $user->save();
        Cache::forever("user_{$player->getId()}_directives_collected", $taskIds);
    }

    /**
     * @param array<int> $chapterIds
     */
    private function saveCollectedChapterIds(PlayerService $player, array $chapterIds): void
    {
        $user = $player->getUser();
        $chapterIds = array_values(array_unique(array_map('intval', $chapterIds)));
        $user->directives_chapters_collected = $chapterIds;
        $user->save();
        Cache::forever("user_{$player->getId()}_directives_chapters_collected", $chapterIds);
    }

    /**
     * Dynamically transforms chapter HTML to reflect player task states and enable chapter reward buttons.
     */
    private function processChapterHtml(string $html, PlayerService $player, int $chapterId): string
    {
        $collected = $this->getCollectedTaskIds($player);
        $collectedChapters = $this->getCollectedChapterIds($player);

        $checkMark = '<span class="ipiTaskCompletedMark"><img src="/img/icons/b1c7ef5b1164eba44e55b7f6d25d35.gif"></span>';
        $actionCheckMark = '<span class="ipiActionCompletedMark"><img src="/img/icons/b1c7ef5b1164eba44e55b7f6d25d35.gif"></span>';

        // Update each task block
        $html = (string) preg_replace_callback(
            "/(<div\s+class=\"ipiTaskItem\"[^>]*data-taskid=\"(\d+)\"[^>]*)(>[\s\S]*?)(?=(?:<div\s+class=\"ipiTaskItem\"|<div id=\"ipiOverviewChapterRewards\"|\z))/i",
            function ($matches) use ($player, $collected, $checkMark, $actionCheckMark) {
                $openingTag = (string) $matches[1];
                $taskId = (int) $matches[2];
                $body = (string) $matches[3];

                $isCollected = in_array($taskId, $collected);
                $isFulfilled = $this->isTaskFulfilled($taskId, $player);

                $newState = match (true) {
                    $isCollected => "collected",
                    $isFulfilled => "completed",
                    default => "none",
                };

                // Replace data-state
                if (preg_match("/data-state=\"[^\"]*\"/", $openingTag)) {
                    $openingTag = (string) preg_replace("/data-state=\"[^\"]*\"/", "data-state=\"" . $newState . "\"", $openingTag);
                } else {
                    $openingTag .= " data-state=\"" . $newState . "\"";
                }

                if ($isFulfilled || $isCollected) {
                    // Ensure checkmark in title
                    if (!str_contains($body, "ipiTaskCompletedMark")) {
                        $body = (string) preg_replace_callback(
                            "/(<div class=\"ipiTaskItemTitle\">[\s\S]*?)(<\/div>)/i",
                            fn ($m) => $m[1] . " " . $checkMark . $m[2],
                            $body,
                            1
                        );
                    }
                    // Update track text
                    $trackText = $isCollected ? "Terminé" : "Récupérer la récompense";
                    $body = (string) preg_replace_callback(
                        "/(<div class=\"ipiTaskItemTrack\"[^>]*>)([\s\S]*?)(<\/div>)/i",
                        fn ($m) => $m[1] . "\n        " . $trackText . "\n    " . $m[3],
                        $body,
                        1
                    );

                    // Update progress
                    $body = (string) preg_replace("/data-progress=\"\s*\d+\s*\"/", "data-progress=\"1\"", $body);
                    $body = (string) preg_replace("/data-total=\"\s*\d+\s*\"/", "data-total=\"1\"", $body);
                    $body = (string) preg_replace_callback(
                        "/(<div class=\"ipiTaskItemProgress\"[^>]*>)\s*\d+\s*\/\s*\d+/i",
                        fn ($m) => $m[1] . " 1 / 1",
                        $body
                    );

                    // Add checkmark to action items
                    if (!str_contains($body, 'ipiActionCompletedMark')) {
                        $body = (string) preg_replace_callback(
                            '/(<li class="ipiActionItem">[\s\S]*?)(<\/li>)/i',
                            fn ($m) => $m[1] . ' ' . $actionCheckMark . $m[2],
                            $body
                        );
                    }
                }

                if ($isCollected) {
                    // Update claimTaskRewards button to disabled and "Terminé"
                    $body = (string) preg_replace_callback(
                        '/(<a[^>]*class="[^"]*claimTaskRewards)([^"]*"[^>]*>)([\s\S]*?)(<\/a>)/i',
                        function ($m) {
                            $opening = (string) $m[1];
                            if (!str_contains($opening, 'disabled')) {
                                $opening .= ' disabled';
                            }

                            return $opening . $m[2] . "\n        Terminé\n    " . $m[4];
                        },
                        $body
                    );
                } elseif ($isFulfilled) {
                    // Make sure button is active (remove disabled) and says "Récupérer la récompense"
                    $body = (string) preg_replace_callback(
                        '/(<a[^>]*class="[^"]*claimTaskRewards)([^"]*"[^>]*>)([\s\S]*?)(<\/a>)/i',
                        function ($m) {
                            $opening = str_replace('disabled', '', (string) $m[1]);

                            return $opening . $m[2] . "\n        Récupérer la récompense\n    " . $m[4];
                        },
                        $body
                    );
                }

                return $openingTag . $body;
            },
            $html
        );

        // Check if all chapter tasks are fulfilled
        $chapterTasks = $this->getChapterTaskIds($chapterId);
        $allFulfilled = !empty($chapterTasks);
        foreach ($chapterTasks as $tid) {
            if (!$this->isTaskFulfilled($tid, $player) && !in_array($tid, $collected)) {
                $allFulfilled = false;
                break;
            }
        }

        $isChapterCollected = in_array($chapterId, $collectedChapters);

        if ($allFulfilled && !$isChapterCollected) {
            // Remove disabled class from chapter collect button
            $html = (string) preg_replace_callback(
                '/(<a[^>]*class="[^"]*claimRewards)\s+disabled(\s+[^"]*"[^>]*>)/is',
                fn ($m) => $m[1] . $m[2],
                $html
            );
        } elseif ($isChapterCollected) {
            // Mark chapter collected
            $html = (string) preg_replace_callback(
                '/(<a[^>]*class="[^"]*claimRewards[^\"]*\"[^>]*>)([\s\S]*?)(<\/a>)/i',
                fn ($m) => $m[1] . "\n                    Directive exécutée\n                " . $m[3],
                $html
            );
        }

        // Update badges on chapter tabs
        foreach ([4001, 4002, 4003, 4004, 4005, 4006, 4007, 4008] as $cid) {
            $cTasks = $this->getChapterTaskIds($cid);
            $cUnclaimed = 0;
            foreach ($cTasks as $tid) {
                if (!in_array($tid, $collected) && $this->isTaskFulfilled($tid, $player)) {
                    $cUnclaimed++;
                }
            }
            $html = (string) preg_replace_callback(
                '/(<a\s+href="[^"]*chapterId=' . $cid . '"[^>]*>)([\s\S]*?)(<\/a>)/i',
                function ($m) use ($cUnclaimed) {
                    $cleanContent = (string) preg_replace('/<span class="ipiHintCollect">\d+<\/span>/', '', (string) $m[2]);
                    $badge = $cUnclaimed > 0 ? "\n                        <span class=\"ipiHintCollect\">{$cUnclaimed}</span>\n                    " : '';

                    return $m[1] . $cleanContent . $badge . $m[3];
                },
                $html
            );
        }

        return $html;
    }

    /**
     * Count player planets having at least the given Interstellar Anomaly Scanner level.
     */
    private function countPlanetsWithIasLevel(PlayerService $player, int $minLevel): int
    {
        $count = 0;
        foreach ($player->planets->all() as $p) {
            if ($p->getObjectLevel('interstellar_anomaly_scanner') >= $minLevel) {
                $count++;
            }
        }

        return $count;
    }

    private function hasOrionAnomaly(PlayerService $player): bool
    {
        if (!app()->bound('projectorion.enabled') || !Schema::hasTable('orion_anomalies')) {
            return false;
        }

        return OrionAnomaly::where('user_id', $player->getId())->exists();
    }

    private function hasOrionAnomalyWaveStarted(PlayerService $player): bool
    {
        if (!app()->bound('projectorion.enabled') || !Schema::hasTable('orion_anomalies')) {
            return false;
        }

        return OrionAnomaly::where('user_id', $player->getId())
            ->where('current_wave', '>=', 1)
            ->exists();
    }

    private function hasOrionLithiumConverter(PlayerService $player): bool
    {
        if (!app()->bound('projectorion.enabled') || !Schema::hasTable('orion_planet_converters')) {
            return false;
        }

        return OrionPlanetConverter::where('user_id', $player->getId())
            ->whereNotNull('conversion_resource')
            ->exists();
    }

    private function hasOrionAnomalyClaimed(PlayerService $player): bool
    {
        if (!app()->bound('projectorion.enabled') || !Schema::hasTable('orion_anomalies')) {
            return false;
        }

        return OrionAnomaly::where('user_id', $player->getId())
            ->where('status', OrionAnomaly::STATUS_CLAIMED)
            ->exists();
    }

    private function hasOrionPvpAnomaly(PlayerService $player): bool
    {
        if (!app()->bound('projectorion.enabled') || !Schema::hasTable('orion_anomalies')) {
            return false;
        }

        return OrionAnomaly::where('user_id', $player->getId())
            ->where('mode', OrionAnomaly::MODE_PVP)
            ->exists();
    }
}
