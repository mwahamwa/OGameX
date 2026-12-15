<?php

namespace OGame\Services;

use Cache;
use Exception;
use Illuminate\Support\Facades\DB;
use OGame\Enums\AllianceClass;
use OGame\Enums\HighscoreTypeEnum;
use OGame\Facades\AppUtil;
use OGame\Factories\PlayerServiceFactory;
use OGame\GameObjects\CivilShipObjects;
use OGame\GameObjects\MilitaryShipObjects;
use OGame\Models\Alliance;
use OGame\Models\AllianceHighscore;
use OGame\Models\FleetMission;
use OGame\Models\Highscore;
use OGame\Models\Planet;
use OGame\Models\Planet\Coordinate;
use OGame\Models\Resources;

/**
 * Class Highscore.
 *
 * Service object for calculating and retrieving highscores.
 *
 * @package OGame\Services
 */
class HighscoreService
{
    private const CACHE_VERSION_KEY = 'highscore-cache-version';

    /**
     * Get the current monotonic cache version for O(1) highscore cache invalidation.
     */
    public static function getCacheVersion(): int
    {
        return (int) Cache::get(self::CACHE_VERSION_KEY, 0);
    }

    /**
     * Invalidate all cached highscore pages and counts in O(1) via a single atomic version bump.
     */
    public static function invalidateCache(): void
    {
        Cache::increment(self::CACHE_VERSION_KEY);
        Cache::forget('highscore-player-count');
    }

    /**
     * Highscore type to calculate.
     * @var HighscoreTypeEnum
     */
    private HighscoreTypeEnum $highscoreType = HighscoreTypeEnum::general;

    /**
     * Military highscore subcategory (0=built, 1=destroyed, 2=lost).
     * Only used when highscoreType is military.
     * @var int|null
     */
    private ?int $militarySubcategory = null;

    /**
     * Highscore constructor.
     *
     * @param PlayerServiceFactory $playerServiceFactory PlayerServiceFactory object.
     * @param SettingsService $settingsService SettingsService object.
     */
    public function __construct(private PlayerServiceFactory $playerServiceFactory, private SettingsService $settingsService)
    {
    }

    /**
     * Get the database score column name for the current highscore type.
     *
     * @return string
     */
    private function getHighscoreScoreColumn(): string
    {
        if ($this->highscoreType === HighscoreTypeEnum::military) {
            return match ($this->militarySubcategory) {
                1 => 'military_destroyed',
                2 => 'military_lost',
                default => 'military_built',
            };
        }
        if ($this->highscoreType === HighscoreTypeEnum::honor) {
            return 'honor_points';
        }
        if ($this->highscoreType === HighscoreTypeEnum::lifeform) {
            return 'lifeform';
        }
        return $this->highscoreType->name;
    }

    /**
     * Get the database rank column name for the current highscore type.
     *
     * @return string
     */
    private function getHighscoreRankColumn(): string
    {
        if ($this->highscoreType === HighscoreTypeEnum::military) {
            return match ($this->militarySubcategory) {
                1 => 'military_destroyed_rank',
                2 => 'military_lost_rank',
                default => 'military_built_rank',
            };
        }
        if ($this->highscoreType === HighscoreTypeEnum::lifeform) {
            return 'lifeform_rank';
        }
        return $this->highscoreType->name . '_rank';
    }

    /**
     * Check if admin users should be visible in highscores.
     *
     * @return bool
     */
    public function isAdminVisibleInHighscore(): bool
    {
        return $this->settingsService->highscoreAdminVisible();
    }

    /**
     * Set the highscore type to calculate.
     *
     * @param int $type
     * @param int|null $militarySubcategory Military subcategory (0=built, 1=destroyed, 2=lost)
     * @return void
     */
    public function setHighscoreType(int $type, int|null $militarySubcategory = null): void
    {
        // 0 = general score, 1 = economy, 2 = research, 3 = military, 7 = honor, 8 = lifeform, 20/21 = achievements (trophies)
        if ($type === 21) {
            $type = HighscoreTypeEnum::achievements->value;
        }
        $this->highscoreType = HighscoreTypeEnum::tryFrom($type) ?? HighscoreTypeEnum::general;
        $this->militarySubcategory = $militarySubcategory ?? 0;
    }

    /**
     * Get player fleet mission score for ships currently in transit.
     * This calculates the general score of all ships that are on active fleet missions.
     *
     * @param PlayerService $player
     * @return int
     * @throws Exception
     */
    private function getPlayerFleetMissionScore(PlayerService $player): int
    {
        $fleetMissionService = resolve(FleetMissionService::class, ['player' => $player]);
        $activeMissions = $fleetMissionService->getActiveFleetMissionsSentByCurrentPlayer();

        $resources_spent = new Resources(0, 0, 0, 0);

        foreach ($activeMissions as $mission) {
            // Skip processed missions (already counted on planet)
            if ($mission->processed) {
                continue;
            }

            // Calculate score for all ships in this mission
            foreach (ObjectService::getShipObjects() as $ship) {
                $amount = $mission->{$ship->machine_name} ?? 0;
                if ($amount > 0) {
                    $raw_price = ObjectService::getObjectRawPrice($ship->machine_name);
                    $resources_spent->add($raw_price->multiply($amount));
                }
            }
        }

        $divisor = 1000 * max(1, $this->settingsService->economySpeed());
        return (int)floor($resources_spent->sum() / $divisor);
    }

    /**
     * Get player fleet mission military score for ships currently in transit.
     * Military score includes:
     * - 100% military ships
     * - 50% civil ships
     *
     * @param PlayerService $player
     * @return int
     * @throws Exception
     */
    private function getPlayerFleetMissionScoreMilitary(PlayerService $player): int
    {
        $fleetMissionService = resolve(FleetMissionService::class, ['player' => $player]);
        $activeMissions = $fleetMissionService->getActiveFleetMissionsSentByCurrentPlayer();

        $resources_spent = 0;

        foreach ($activeMissions as $mission) {
            // Skip processed missions (already counted on planet)
            if ($mission->processed) {
                continue;
            }

            // Military ships (100%)
            foreach (ObjectService::getMilitaryShipObjects() as $ship) {
                $amount = $mission->{$ship->machine_name} ?? 0;
                if ($amount > 0) {
                    $raw_price = ObjectService::getObjectRawPrice($ship->machine_name);
                    $resources_spent += $raw_price->multiply($amount)->sum();
                }
            }

            // Civil ships (50%)
            foreach (ObjectService::getCivilShipObjects() as $ship) {
                $amount = $mission->{$ship->machine_name} ?? 0;
                if ($amount > 0) {
                    $raw_price = ObjectService::getObjectRawPrice($ship->machine_name);
                    $resources_spent += $raw_price->multiply($amount)->sum() * 0.5;
                }
            }
        }

        $divisor = 1000 * max(1, $this->settingsService->economySpeed());
        return (int)floor($resources_spent / $divisor);
    }

    /**
     * Get player fleet mission economy score for ships currently in transit.
     * Economy score includes:
     * - 50% civil ships
     *
     * @param PlayerService $player
     * @return int
     * @throws Exception
     */
    private function getPlayerFleetMissionScoreEconomy(PlayerService $player): int
    {
        $fleetMissionService = resolve(FleetMissionService::class, ['player' => $player]);
        $activeMissions = $fleetMissionService->getActiveFleetMissionsSentByCurrentPlayer();

        $resources_spent = 0;

        foreach ($activeMissions as $mission) {
            // Skip processed missions (already counted on planet)
            if ($mission->processed) {
                continue;
            }

            // Civil ships (50%)
            foreach (ObjectService::getCivilShipObjects() as $ship) {
                $amount = $mission->{$ship->machine_name} ?? 0;
                if ($amount > 0) {
                    $raw_price = ObjectService::getObjectRawPrice($ship->machine_name);
                    $resources_spent += $raw_price->multiply($amount)->sum() * 0.5;
                }
            }
        }

        $divisor = 1000 * max(1, $this->settingsService->economySpeed());
        return (int)floor($resources_spent / $divisor);
    }

    /**
     * Get player score.
     *
     * @param PlayerService $player
     * @return int
     * @throws Exception
     */
    public function getPlayerScore(PlayerService $player): int
    {
        return (int) Cache::remember('player_score_general_' . $player->getId(), now()->addMinutes(10), function () use ($player) {
            $score = Highscore::where('player_id', $player->getId())->value('general');
            if ($score !== null) {
                return (int)$score;
            }

            $score = 0;
            // Get score for buildings and units on player owned planets
            foreach ($player->planets->all() as $planet) {
                $score += $planet->getPlanetScore();
            }

            // Get score for research levels of player
            $score += $player->getResearchScore();

            // Get score for lifeforms of player
            $score += resolve(LifeformService::class)->getPlayerScoreLifeform($player);

            // Get score for fleets that are on missions (in transit)
            $score += $this->getPlayerFleetMissionScore($player);

            // Cap at PHP_INT_MAX to prevent overflow on PHP 8.5+
            if ($score > PHP_INT_MAX) {
                return PHP_INT_MAX;
            }

            return $score;
        });
    }

    /**
     * Get player research score.
     *
     * @param PlayerService $player
     * @return int
     */
    public function getPlayerScoreResearch(PlayerService $player): int
    {
        return (int) Cache::remember('player_score_research_' . $player->getId(), now()->addMinutes(10), function () use ($player) {
            $score = Highscore::where('player_id', $player->getId())->value('research');
            return $score !== null ? (int)$score : $player->getResearchScore();
        });
    }

    /**
     * Get player military score.
     *
     * @param PlayerService $player
     * @return int
     * @throws Exception
     */
    public function getPlayerScoreMilitary(PlayerService $player): int
    {
        return (int) Cache::remember('player_score_military_' . $player->getId(), now()->addMinutes(10), function () use ($player) {
            $score = Highscore::where('player_id', $player->getId())->value('military_built');
            if ($score !== null) {
                return (int)$score;
            }

            $points = 0;
            // Get points (sum of all unit amounts) for units on player owned planets.
            foreach ($player->planets->all() as $planet) {
                $points += $planet->getPlanetMilitaryScore();
            }

            // Get military score for fleets that are on missions (in transit)
            $points += $this->getPlayerFleetMissionScoreMilitary($player);

            return $points;
        });
    }

    /**
     * Get player economy score.
     *
     * @param PlayerService $player
     * @return int
     * @throws Exception
     */
    public function getPlayerScoreEconomy(PlayerService $player): int
    {
        return (int) Cache::remember('player_score_economy_' . $player->getId(), now()->addMinutes(10), function () use ($player) {
            $score = Highscore::where('player_id', $player->getId())->value('economy');
            if ($score !== null) {
                return (int)$score;
            }

            $points = 0;
            // Get score for buildings and units on player owned planets (economy specific calculation).
            foreach ($player->planets->all() as $planet) {
                $points += $planet->getPlanetScoreEconomy();
            }

            // Get economy score for fleets that are on missions (in transit)
            $points += $this->getPlayerFleetMissionScoreEconomy($player);

            return $points;
        });
    }

    /**
     * Get player lifeform score.
     *
     * @param PlayerService $player
     * @return int
     */
    public function getPlayerScoreLifeform(PlayerService $player): int
    {
        return (int) Cache::remember('player_score_lifeform_' . $player->getId(), now()->addMinutes(10), function () use ($player) {
            $score = Highscore::where('player_id', $player->getId())->value('lifeform');
            return $score !== null ? (int)$score : resolve(LifeformService::class)->getPlayerScoreLifeform($player);
        });
    }

    /**
     * Calculate all highscore scores (general, economy, research, military) for a player in a single pass.
     *
     * @param PlayerService $player
     * @return array<string, int>
     * @throws Exception
     */
    public function calculatePlayerScores(PlayerService $player): array
    {
        $economySpeed = max(1, $this->settingsService->economySpeed());
        $divisor = 1000 * $economySpeed;

        $researchScore = $player->getResearchScore();

        $buildingObjects = [...ObjectService::getBuildingObjects(), ...ObjectService::getStationObjects()];
        $defenseObjects = ObjectService::getDefenseObjects();
        $militaryShipObjects = ObjectService::getMilitaryShipObjects();
        $civilShipObjects = ObjectService::getCivilShipObjects();

        $planetBuildingsCost = 0.0;
        $planetMoonMilitaryBuildingsCost = 0.0;
        $planetDefenseCost = 0.0;
        $planetMilitaryShipsCost = 0.0;
        $planetCivilShipsCost = 0.0;

        foreach ($player->planets->all() as $planet) {
            // Buildings
            foreach ($buildingObjects as $object) {
                $level = $planet->getObjectLevel($object->machine_name);
                if ($level > 0) {
                    $cumulativeCost = ObjectService::getObjectCumulativeCost($object->machine_name, $level);
                    $costSum = $cumulativeCost->sum();
                    $planetBuildingsCost += $costSum;
                    if (in_array($object->machine_name, ['sensor_phalanx', 'jump_gate'], true)) {
                        $planetMoonMilitaryBuildingsCost += $costSum;
                    }
                }
            }

            // Defenses
            foreach ($defenseObjects as $object) {
                $amount = $planet->getObjectAmount($object->machine_name);
                if ($amount > 0) {
                    $rawPrice = ObjectService::getObjectRawPrice($object->machine_name);
                    $planetDefenseCost += $rawPrice->multiply($amount)->sum();
                }
            }

            // Military ships
            foreach ($militaryShipObjects as $object) {
                $amount = $planet->getObjectAmount($object->machine_name);
                if ($amount > 0) {
                    $rawPrice = ObjectService::getObjectRawPrice($object->machine_name);
                    $planetMilitaryShipsCost += $rawPrice->multiply($amount)->sum();
                }
            }

            // Civil ships
            foreach ($civilShipObjects as $object) {
                $amount = $planet->getObjectAmount($object->machine_name);
                if ($amount > 0) {
                    $rawPrice = ObjectService::getObjectRawPrice($object->machine_name);
                    $planetCivilShipsCost += $rawPrice->multiply($amount)->sum();
                }
            }
        }

        // Fleet missions in transit
        $fleetMissionService = resolve(FleetMissionService::class, ['player' => $player]);
        $activeMissions = $fleetMissionService->getActiveFleetMissionsSentByCurrentPlayer();

        $fleetMilitaryShipsCost = 0.0;
        $fleetCivilShipsCost = 0.0;

        foreach ($activeMissions as $mission) {
            if ($mission->processed) {
                continue;
            }

            foreach ($militaryShipObjects as $ship) {
                $amount = $mission->{$ship->machine_name} ?? 0;
                if ($amount > 0) {
                    $rawPrice = ObjectService::getObjectRawPrice($ship->machine_name);
                    $fleetMilitaryShipsCost += $rawPrice->multiply($amount)->sum();
                }
            }

            foreach ($civilShipObjects as $ship) {
                $amount = $mission->{$ship->machine_name} ?? 0;
                if ($amount > 0) {
                    $rawPrice = ObjectService::getObjectRawPrice($ship->machine_name);
                    $fleetCivilShipsCost += $rawPrice->multiply($amount)->sum();
                }
            }
        }

        // Sum components
        $clampInt = static function (float $val): int {
            if ($val >= PHP_INT_MAX) {
                return PHP_INT_MAX;
            }
            if ($val <= 0) {
                return 0;
            }
            return (int)floor($val);
        };

        $totalBuildings = $clampInt($planetBuildingsCost / $divisor);
        $totalDefense = $clampInt($planetDefenseCost / $divisor);
        $totalMilitaryShips = $clampInt(($planetMilitaryShipsCost + $fleetMilitaryShipsCost) / $divisor);
        $totalCivilShips = $clampInt(($planetCivilShipsCost + $fleetCivilShipsCost) / $divisor);

        $lifeformScore = resolve(LifeformService::class)->getPlayerScoreLifeform($player);

        $general = $clampInt($totalBuildings + $totalDefense + $totalMilitaryShips + $totalCivilShips + $researchScore + $lifeformScore);
        $economy = $clampInt((($planetBuildingsCost - $planetMoonMilitaryBuildingsCost * 0.5) + $planetDefenseCost + ($planetCivilShipsCost + $fleetCivilShipsCost) * 0.5) / $divisor);
        $military = $clampInt((($planetMoonMilitaryBuildingsCost * 0.5) + $planetDefenseCost + ($planetMilitaryShipsCost + $fleetMilitaryShipsCost) + ($planetCivilShipsCost + $fleetCivilShipsCost) * 0.5) / $divisor);

        return [
            'general' => $general,
            'economy' => $economy,
            'research' => $researchScore,
            'military' => $military,
            'lifeform' => $lifeformScore,
        ];
    }

    /**
     * Get player's total ship count across all planets and fleets.
     *
     * @param PlayerService $player
     * @return int
     * @throws Exception
     */
    public function getPlayerTotalShipCount(PlayerService $player): int
    {
        $totalShips = 0;

        // Get all ship objects (military + civil)
        $shipObjects = [...MilitaryShipObjects::get(), ...CivilShipObjects::get()];

        // Count ships on all planets
        foreach ($player->planets->all() as $planet) {
            foreach ($shipObjects as $ship) {
                $totalShips += $planet->getObjectAmount($ship->machine_name);
            }
        }

        // Count ships in active fleet missions (exclude processed missions)
        $fleetMissions = FleetMission::where('user_id', $player->getId())
            ->where('processed', false)
            ->get();
        foreach ($fleetMissions as $mission) {
            // Count ships in the mission
            foreach ($shipObjects as $ship) {
                $shipAmount = $mission->{$ship->machine_name} ?? 0;
                $totalShips += $shipAmount;
            }
        }

        return $totalShips;
    }

    /**
     * Get highscores.
     *
     * @param int $perPage
     * @param int $pageOn
     * @return array<int, array<string,mixed>>
     */
    public function getHighscorePlayers(int $perPage = 100, int $pageOn = 1): array
    {
        // Get all player highscores
        $adminVisible = $this->isAdminVisibleInHighscore();
        $scoreColumn = $this->getHighscoreScoreColumn();
        $rankColumn = $this->getHighscoreRankColumn();

        $version = self::getCacheVersion();

        return Cache::remember(sprintf('highscores-v%d-%s-%d-%s', $version, $scoreColumn, $pageOn, $adminVisible ? '1' : '0'), now()->addMinutes(5), function () use ($perPage, $pageOn, $adminVisible, $scoreColumn, $rankColumn) {
            $parsedHighscores = [];

            $query = Highscore::query()
                ->whereHas('player.tech')
                ->with([
                    'player.planets' => function ($q) {
                        $q->where('planet_type', 1)->orderBy('id');
                    },
                    'player.alliance',
                    'player.roles',
                ])
                ->validRanks()
                ->orderBy($rankColumn);

            // Filter out admin users if setting is disabled
            if (!$adminVisible) {
                $query->whereHas('player', function ($q) {
                    $q->whereDoesntHave('roles', function ($roleQuery) {
                        $roleQuery->where('name', 'admin');
                    });
                });
            }

            $highscores = $query->paginate(perPage: $perPage, page: $pageOn);

            // Precompute total ships in bulk if military highscore is requested
            $totalShipsByPlayer = [];
            if ($this->highscoreType === HighscoreTypeEnum::military) {
                $playerIds = $highscores->pluck('player_id')->all();
                if (!empty($playerIds)) {
                    $shipObjects = [...MilitaryShipObjects::get(), ...CivilShipObjects::get()];
                    $shipColumns = array_map(fn ($ship) => $ship->machine_name, $shipObjects);

                    $planetSums = [];
                    foreach ($shipColumns as $col) {
                        $planetSums[] = "COALESCE(SUM({$col}), 0)";
                    }
                    $planetSql = implode(' + ', $planetSums) . ' as total_ships';

                    $planetCounts = Planet::whereIn('user_id', $playerIds)
                        ->select('user_id', DB::raw($planetSql))
                        ->groupBy('user_id')
                        ->pluck('total_ships', 'user_id');

                    // Filter columns that exist in the fleet_missions table (exclude non-flyable solar_satellite and crawler)
                    $fleetShipColumns = array_values(array_diff($shipColumns, ['solar_satellite', 'crawler']));
                    $fleetSums = [];
                    foreach ($fleetShipColumns as $col) {
                        $fleetSums[] = "COALESCE(SUM({$col}), 0)";
                    }
                    $fleetSql = implode(' + ', $fleetSums) . ' as total_ships';

                    $fleetCounts = FleetMission::whereIn('user_id', $playerIds)
                        ->where('processed', false)
                        ->select('user_id', DB::raw($fleetSql))
                        ->groupBy('user_id')
                        ->pluck('total_ships', 'user_id');

                    foreach ($playerIds as $pid) {
                        $totalShipsByPlayer[$pid] = (int)(($planetCounts[$pid] ?? 0) + ($fleetCounts[$pid] ?? 0));
                    }
                }
            }

            foreach ($highscores as $playerScore) {
                /** @var Planet|null $mainPlanet */
                $mainPlanet = $playerScore->player->planets->first();

                // Skip players without any planets
                if ($mainPlanet === null) {
                    continue;
                }

                $score = $playerScore->{$scoreColumn} ?? 0;
                $score_formatted = AppUtil::formatNumber($score);

                // Get player's alliance information if they're in one
                $allianceTag = null;
                $allianceId = null;
                if ($playerScore->player->alliance_id && $playerScore->player->alliance) {
                    /** @var Alliance $alliance */
                    $alliance = $playerScore->player->alliance;
                    $allianceTag = $alliance->alliance_tag;
                    $allianceId = $alliance->id;
                }

                // Get total ship count for military highscore
                $totalShips = null;
                if ($this->highscoreType === HighscoreTypeEnum::military) {
                    $totalShips = $totalShipsByPlayer[$playerScore->player_id] ?? 0;
                }

                $isAdmin = $playerScore->player->roles->contains('name', 'admin');
                $honorPoints = (int) ($playerScore->honor_points ?? 0);

                $honorPointsService = resolve(HonorPointsService::class);
                $honorRankId = $honorPointsService->getHonorRankId($honorPoints, $playerScore->honor_rank);
                $honorRankCss = $honorPointsService->getHonorRankCssClass($honorRankId);
                $honorRankTitle = $honorPointsService->getHonorRankTitle($honorRankId);
                $isOutlaw = $honorPoints <= -500;

                $parsedHighscores[] = [
                    'id' => $playerScore->player_id,
                    'name' => $playerScore->player->username,
                    'points' => $score,
                    'points_formatted' => $score_formatted,
                    'honor_points' => $honorPoints,
                    'honor_points_formatted' => AppUtil::formatNumber($honorPoints),
                    'honor_rank_id' => $honorRankId,
                    'honor_rank_css' => $honorRankCss,
                    'honor_rank_title' => $honorRankTitle,
                    'is_outlaw' => $isOutlaw,
                    'planet_coords' => new Coordinate($mainPlanet->galaxy, $mainPlanet->system, $mainPlanet->planet),
                    'rank' => $playerScore->{$rankColumn},
                    'is_admin' => $isAdmin,
                    'alliance_tag' => $allianceTag,
                    'alliance_id' => $allianceId,
                    'total_ships' => $totalShips,
                ];
            }
            return $parsedHighscores;
        });
    }

    /**
     * Return rank of player.
     *
     * @param PlayerService $player
     * @return int
     * @throws Exception
     */
    public function getHighscorePlayerRank(PlayerService $player): int
    {
        // Find the player in the highscore list to determine its rank.
        $rankColumn = $this->getHighscoreRankColumn();
        return Highscore::where('player_id', $player->getId())->first()->{$rankColumn} ?? 0;
    }

    /**
     * Returns the amount of players in the game to determine paging for highscore page.
     *
     * @return int
     */
    public function getHighscorePlayerAmount(): int
    {
        $adminVisible = $this->isAdminVisibleInHighscore();
        $version = self::getCacheVersion();
        return Cache::remember(sprintf('highscore-player-count-v%d-%s', $version, $adminVisible ? '1' : '0'), now()->addMinutes(5), function () use ($adminVisible) {
            $query = Highscore::query()->validRanks();

            // Filter out admin users if setting is disabled
            if (!$adminVisible) {
                $query->whereHas('player', function ($q) {
                    $q->whereDoesntHave('roles', function ($roleQuery) {
                        $roleQuery->where('name', 'admin');
                    });
                });
            }

            return $query->count();
        });
    }

    /**
     * Get alliance highscores.
     *
     * @param int $perPage
     * @param int $pageOn
     * @return array<int, array<string,mixed>>
     */
    public function getHighscoreAlliances(int $perPage = 100, int $pageOn = 1): array
    {
        if ($this->highscoreType === HighscoreTypeEnum::honor || $this->highscoreType === HighscoreTypeEnum::achievements) {
            return [];
        }

        // Get all alliance highscores
        $version = self::getCacheVersion();
        return (array) Cache::remember(sprintf('alliance-highscores-v%d-%s-%d', $version, $this->highscoreType->name, $pageOn), now()->addMinutes(5), function () use ($perPage, $pageOn): array {
            $parsedHighscores = [];
            $rankColumn = match ($this->highscoreType) {
                HighscoreTypeEnum::military => 'military_built_rank',
                HighscoreTypeEnum::lifeform => 'lifeform_rank',
                default => $this->highscoreType->name . '_rank',
            };

            $highscores = AllianceHighscore::query()
                ->with(['alliance.members.user', 'alliance.members.rank'])
                ->validRanks()
                ->orderBy($rankColumn)
                ->paginate(perPage: $perPage, page: $pageOn);

            foreach ($highscores as $allianceScore) {
                // Skip if alliance doesn't exist
                if (!$allianceScore->alliance) {
                    continue;
                }

                $score = match ($this->highscoreType) {
                    HighscoreTypeEnum::general => $allianceScore->general,
                    HighscoreTypeEnum::economy => $allianceScore->economy,
                    HighscoreTypeEnum::research => $allianceScore->research,
                    HighscoreTypeEnum::lifeform => $allianceScore->lifeform,
                    default => $allianceScore->military,
                };
                $rank = match ($this->highscoreType) {
                    HighscoreTypeEnum::general => $allianceScore->general_rank,
                    HighscoreTypeEnum::economy => $allianceScore->economy_rank,
                    HighscoreTypeEnum::research => $allianceScore->research_rank,
                    HighscoreTypeEnum::lifeform => $allianceScore->lifeform_rank,
                    default => $allianceScore->military_built_rank,
                };

                $score_formatted = AppUtil::formatNumber($score);
                $memberCount = $allianceScore->alliance->members->count();
                $averageScore = $memberCount > 0 ? $score / $memberCount : 0;
                $averageScore_formatted = AppUtil::formatNumber($averageScore);

                $allianceClass = $allianceScore->alliance->alliance_class instanceof AllianceClass
                    ? $allianceScore->alliance->alliance_class
                    : (AllianceClass::tryFrom((int)$allianceScore->alliance->alliance_class) ?? AllianceClass::NONE);

                $members = [];
                foreach ($allianceScore->alliance->members as $member) {
                    $members[] = [
                        'id' => $member->user_id,
                        'name' => $member->user->username ?? '',
                        'rank_name' => $member->rank->rank_name ?? '',
                    ];
                }

                $parsedHighscores[] = [
                    'id' => $allianceScore->alliance_id,
                    'name' => $allianceScore->alliance->alliance_name,
                    'tag' => $allianceScore->alliance->alliance_tag,
                    'points' => $score,
                    'points_formatted' => $score_formatted,
                    'average_points' => $averageScore,
                    'average_points_formatted' => $averageScore_formatted,
                    'member_count' => $memberCount,
                    'rank' => $rank,
                    'alliance_class_id' => $allianceClass->value,
                    'alliance_class_name' => $allianceClass->getName(),
                    'alliance_class_css' => $allianceClass->getCssClass(),
                    'members' => $members,
                ];
            }
            return $parsedHighscores;
        });
    }

    /**
     * Return rank of alliance.
     *
     * @param int $allianceId
     * @return int
     */
    public function getHighscoreAllianceRank(int $allianceId): int
    {
        if ($this->highscoreType === HighscoreTypeEnum::honor || $this->highscoreType === HighscoreTypeEnum::achievements) {
            return 0;
        }

        // Find the alliance in the highscore list to determine its rank.
        $allianceHighscore = AllianceHighscore::where('alliance_id', $allianceId)->first();
        if (!$allianceHighscore) {
            return 0;
        }
        return match ($this->highscoreType) {
            HighscoreTypeEnum::general => $allianceHighscore->general_rank ?? 0,
            HighscoreTypeEnum::economy => $allianceHighscore->economy_rank ?? 0,
            HighscoreTypeEnum::research => $allianceHighscore->research_rank ?? 0,
            HighscoreTypeEnum::lifeform => $allianceHighscore->lifeform_rank ?? 0,
            default => $allianceHighscore->military_built_rank ?? 0,
        };
    }

    /**
     * Returns the amount of alliances in the game to determine paging for highscore page.
     *
     * @return int
     */
    public function getHighscoreAllianceAmount(): int
    {
        $version = self::getCacheVersion();
        return Cache::remember(sprintf('highscore-alliance-count-v%d', $version), now()->addMinutes(5), function () {
            return AllianceHighscore::query()->validRanks()->count();
        });
    }
}
