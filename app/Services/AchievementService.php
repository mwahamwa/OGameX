<?php

namespace OGame\Services;

use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\Lang;
use OGame\Models\User;
use Throwable;

class AchievementService
{
    /**
     * Achievement catalog definition with 5 tiers each.
     *
     * @var array<string, array{key: string, category: string, title: string, description: string, icon: string, tiers: array<int, int>, tier_points: array<int, int>, reward_title?: string}>
     */
    public const CATALOG = [
        // --- ÉCONOMIE ---
        'mine_builder' => [
            'key' => 'mine_builder',
            'category' => 'economy',
            'title' => 'Bâtisseur Minier',
            'description' => 'Développez les niveaux cumulés de vos mines de métal, cristal et deutérium.',
            'icon' => '⛏️',
            'tiers' => [10, 30, 60, 100, 150],
            'tier_points' => [10, 25, 50, 100, 250],
            'reward_title' => 'grand_builder',
        ],
        'resource_tycoon' => [
            'key' => 'resource_tycoon',
            'category' => 'economy',
            'title' => 'Magnat des Ressources',
            'description' => 'Produisez ou accumulez un stock massif de ressources interstellaires.',
            'icon' => '💎',
            'tiers' => [100000, 1000000, 10000000, 100000000, 1000000000],
            'tier_points' => [10, 25, 50, 100, 250],
            'reward_title' => 'apex_raider',
        ],
        'energy_master' => [
            'key' => 'energy_master',
            'category' => 'economy',
            'title' => 'Maître de l\'Énergie',
            'description' => 'Produisez de l\'énergie à travers vos centrales solaires et de fusion.',
            'icon' => '⚡',
            'tiers' => [1000, 5000, 20000, 50000, 150000],
            'tier_points' => [10, 25, 50, 100, 250],
        ],
        'storage_baron' => [
            'key' => 'storage_baron',
            'category' => 'economy',
            'title' => 'Baron des Réserves',
            'description' => 'Étendez la capacité de vos hangars et réservoirs planétaires.',
            'icon' => '🛢️',
            'tiers' => [5, 15, 30, 50, 80],
            'tier_points' => [10, 25, 50, 100, 250],
        ],

        // --- MILITAIRE ---
        'armada_admiral' => [
            'key' => 'armada_admiral',
            'category' => 'military',
            'title' => 'Amiral d\'Armada',
            'description' => 'Construisez une puissante flotte spatiale au chantier spatial.',
            'icon' => '🚀',
            'tiers' => [25, 150, 1000, 5000, 25000],
            'tier_points' => [10, 25, 50, 100, 250],
            'reward_title' => 'scourge_of_the_void',
        ],
        'warlord_strikes' => [
            'key' => 'warlord_strikes',
            'category' => 'military',
            'title' => 'Seigneur de Guerre',
            'description' => 'Infligez des pertes dévastatrices aux flottes et défenses ennemies.',
            'icon' => '⚔️',
            'tiers' => [50000, 500000, 5000000, 50000000, 500000000],
            'tier_points' => [10, 25, 50, 100, 250],
            'reward_title' => 'warlord',
        ],
        'cosmic_scavenger' => [
            'key' => 'cosmic_scavenger',
            'category' => 'military',
            'title' => 'Moissonneur Cosmique',
            'description' => 'Recyclez les débris spatiaux flottant après d\'épiques affrontements.',
            'icon' => '🛸',
            'tiers' => [50000, 500000, 5000000, 50000000, 500000000],
            'tier_points' => [10, 25, 50, 100, 250],
            'reward_title' => 'grand_harvester',
        ],
        'deathstar_ruler' => [
            'key' => 'deathstar_ruler',
            'category' => 'military',
            'title' => 'Maître de l\'Étoile Noire',
            'description' => 'Construisez des Étoiles de la Mort ou détruisez des lunes ennemies.',
            'icon' => '🌑',
            'tiers' => [1, 2, 5, 10, 25],
            'tier_points' => [20, 50, 100, 200, 500],
            'reward_title' => 'deathstar_overlord',
        ],
        'planetary_fortress' => [
            'key' => 'planetary_fortress',
            'category' => 'military',
            'title' => 'Forteresse Planétaire',
            'description' => 'Bâtissez une défense inexpugnable (lanceurs, lasers, gauss, plasma).',
            'icon' => '🛡️',
            'tiers' => [50, 250, 1000, 5000, 25000],
            'tier_points' => [10, 25, 50, 100, 250],
        ],

        // --- EXPLORATION ---
        'colony_pioneer' => [
            'key' => 'colony_pioneer',
            'category' => 'exploration',
            'title' => 'Pionnier Galactique',
            'description' => 'Étendez votre empire en établissant de nouvelles colonies florissantes.',
            'icon' => '🪐',
            'tiers' => [2, 4, 6, 9, 12],
            'tier_points' => [10, 25, 50, 100, 250],
            'reward_title' => 'champion_of_the_stars',
        ],
        'deep_space_explorer' => [
            'key' => 'deep_space_explorer',
            'category' => 'exploration',
            'title' => 'Explorateur de l\'Abîme',
            'description' => 'Menez des expéditions fructueuses dans les secteurs inconnus (position 16).',
            'icon' => '🛰️',
            'tiers' => [5, 25, 100, 500, 1500],
            'tier_points' => [10, 25, 50, 100, 250],
            'reward_title' => 'celestial_explorer',
        ],
        'moon_architect' => [
            'key' => 'moon_architect',
            'category' => 'exploration',
            'title' => 'Architecte Stellaire',
            'description' => 'Faites émerger des lunes issues de champs de débris cosmiques.',
            'icon' => '🌕',
            'tiers' => [1, 2, 4, 7, 10],
            'tier_points' => [15, 30, 60, 120, 300],
        ],
        'cosmic_anomaly_hunter' => [
            'key' => 'cosmic_anomaly_hunter',
            'category' => 'exploration',
            'title' => 'Chasseur d\'Anomalies',
            'description' => 'Découvrez et explorez les anomalies spatiales galactiques.',
            'icon' => '🌀',
            'tiers' => [3, 10, 25, 50, 100],
            'tier_points' => [10, 25, 50, 100, 250],
        ],

        // --- ALLIANCE & SOCIAL ---
        'daily_task_completions' => [
            'key' => 'daily_task_completions',
            'category' => 'social',
            'title' => 'Maître du Devoir',
            'description' => 'Accomplissez vos missions et directives quotidiennes.',
            'icon' => '📋',
            'tiers' => [5, 25, 75, 200, 500],
            'tier_points' => [10, 25, 50, 100, 250],
        ],
        'brotherhood_member' => [
            'key' => 'brotherhood_member',
            'category' => 'social',
            'title' => 'Fraternité Spatiale',
            'description' => 'Fondez ou rejoignez une alliance spatiale solidaire.',
            'icon' => '🤝',
            'tiers' => [1],
            'tier_points' => [25],
        ],
        'war_veteran' => [
            'key' => 'war_veteran',
            'category' => 'social',
            'title' => 'Vétéran des Guerres',
            'description' => 'Participez à des conflits d\'alliance majeurs.',
            'icon' => '🎖️',
            'tiers' => [1, 3, 5, 10, 20],
            'tier_points' => [15, 35, 75, 150, 300],
        ],
    ];

    /**
     * Categories definition.
     *
     * @var array<string, array{name: string, icon: string}>
     */
    public const CATEGORIES = [
        'economy' => ['name' => 'Economy & Mines', 'icon' => ''],
        'military' => ['name' => 'Fleet & Combat', 'icon' => ''],
        'exploration' => ['name' => 'Exploration & Space', 'icon' => ''],
        'social' => ['name' => 'Alliance & Duties', 'icon' => ''],
    ];

    public function __construct(private readonly UserTitleService $userTitleService)
    {
    }

    /**
     * Get user achievement data with catalog formatting.
     *
     * @return array<string, array{key: string, category: string, title: string, description: string, icon: string, current_value: int, current_tier: int, max_tier: int, next_target: int, progress_pct: float, points_earned: int, is_completed: bool, reward_title: string|null}>
     */
    public function getUserAchievements(User $user): array
    {
        $userData = $user->achievements ?? [];
        $result = [];

        foreach (self::CATALOG as $key => $ach) {
            $userProgress = $userData[$key] ?? ['value' => 0, 'tier' => 0, 'unlocked_at' => null];
            $currentVal = (int) ($userProgress['value'] ?? 0);
            $currentTier = (int) ($userProgress['tier'] ?? 0);
            $maxTier = count($ach['tiers']);

            $nextTarget = $ach['tiers'][$currentTier] ?? max($ach['tiers']);
            $progressPct = $nextTarget > 0 ? min(100.0, ($currentVal / $nextTarget) * 100.0) : 100.0;

            $pointsEarned = 0;
            for ($i = 0; $i < $currentTier; $i++) {
                $pointsEarned += $ach['tier_points'][$i];
            }

            $titleKey = 't_achievements.achievements.' . $key . '.title';
            $descKey = 't_achievements.achievements.' . $key . '.description';

            $result[$key] = [
                'key' => $key,
                'category' => $ach['category'],
                'title' => Lang::has($titleKey) ? (string) __($titleKey) : $ach['title'],
                'description' => Lang::has($descKey) ? (string) __($descKey) : $ach['description'],
                'icon' => '',
                'current_value' => $currentVal,
                'current_tier' => $currentTier,
                'max_tier' => $maxTier,
                'next_target' => $nextTarget,
                'progress_pct' => round($progressPct, 1),
                'points_earned' => $pointsEarned,
                'is_completed' => $currentTier >= $maxTier,
                'reward_title' => $ach['reward_title'] ?? null,
            ];
        }

        return $result;
    }

    /**
     * Increment or set progress for an achievement.
     */
    public function incrementProgress(User $user, string $key, int $amount = 1): void
    {
        if ($user->is_bot || !isset(self::CATALOG[$key])) {
            return;
        }

        $ach = self::CATALOG[$key];

        for ($attempt = 0; $attempt < 3; $attempt++) {
            try {
                if ($attempt > 0) {
                    $user->refresh();
                }

                $userData = $user->achievements ?? [];
                $userProgress = $userData[$key] ?? ['value' => 0, 'tier' => 0, 'unlocked_at' => null];

                $oldVal = (int) ($userProgress['value'] ?? 0);
                $newVal = $oldVal + $amount;
                $userProgress['value'] = $newVal;

                $currentTier = (int) ($userProgress['tier'] ?? 0);
                $maxTier = count($ach['tiers']);
                $newTier = $currentTier;

                while ($newTier < $maxTier && $newVal >= $ach['tiers'][$newTier]) {
                    $newTier++;
                }

                if ($newTier > $currentTier) {
                    $userProgress['tier'] = $newTier;
                    $userProgress['unlocked_at'] = Date::now()->toIso8601String();

                    // Calculate additional points
                    $addedPoints = 0;
                    for ($i = $currentTier; $i < $newTier; $i++) {
                        $addedPoints += $ach['tier_points'][$i];
                    }
                    $user->achievement_points = (int) $user->achievement_points + $addedPoints;

                    // Award title if top tier reached and reward title is defined
                    if ($newTier >= $maxTier && !empty($ach['reward_title'])) {
                        $this->userTitleService->awardTitle($user, $ach['reward_title']);
                    }
                }

                $userData[$key] = $userProgress;
                $user->achievements = $userData;
                $user->save();
                break;
            } catch (Throwable) {
                // Retry if record changed during concurrent processing
            }
        }
    }

    /**
     * Directly update absolute progress (e.g. mine levels, total energy).
     */
    public function setProgress(User $user, string $key, int $absoluteValue): void
    {
        if ($user->is_bot || !isset(self::CATALOG[$key])) {
            return;
        }

        $ach = self::CATALOG[$key];
        $userData = $user->achievements ?? [];
        $userProgress = $userData[$key] ?? ['value' => 0, 'tier' => 0, 'unlocked_at' => null];

        $oldVal = (int) ($userProgress['value'] ?? 0);
        if ($absoluteValue <= $oldVal) {
            return;
        }

        $userProgress['value'] = $absoluteValue;
        $currentTier = (int) ($userProgress['tier'] ?? 0);
        $maxTier = count($ach['tiers']);
        $newTier = $currentTier;

        while ($newTier < $maxTier && $absoluteValue >= $ach['tiers'][$newTier]) {
            $newTier++;
        }

        if ($newTier > $currentTier) {
            $userProgress['tier'] = $newTier;
            $userProgress['unlocked_at'] = Date::now()->toIso8601String();

            $addedPoints = 0;
            for ($i = $currentTier; $i < $newTier; $i++) {
                $addedPoints += $ach['tier_points'][$i];
            }
            $user->achievement_points = (int) $user->achievement_points + $addedPoints;

            if ($newTier >= $maxTier && !empty($ach['reward_title'])) {
                $this->userTitleService->awardTitle($user, $ach['reward_title']);
            }
        }

        $userData[$key] = $userProgress;
        $user->achievements = $userData;
        $user->save();
    }

    /**
     * Get user total achievement points and summary statistics.
     *
     * @return array{total_points: int, completed_count: int, total_count: int, completion_percentage: float}
     */
    public function getSummary(User $user): array
    {
        $achievements = $this->getUserAchievements($user);
        $totalPoints = (int) $user->achievement_points;
        $completedCount = 0;
        $totalCount = count($achievements);

        foreach ($achievements as $ach) {
            if ($ach['is_completed']) {
                $completedCount++;
            }
        }

        $pct = $totalCount > 0 ? round(($completedCount / $totalCount) * 100.0, 1) : 0.0;

        return [
            'total_points' => $totalPoints,
            'completed_count' => $completedCount,
            'total_count' => $totalCount,
            'completion_percentage' => $pct,
        ];
    }
}
