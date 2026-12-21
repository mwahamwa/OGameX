<?php

namespace OGame\Services;

use Illuminate\Support\Facades\Date;
use OGame\Models\ExpeditionDepletion;

class ExpeditionDepletionService
{
    public const int LEVEL_PRISTINE = 0;
    public const int LEVEL_LOW = 1;
    public const int LEVEL_MEDIUM = 2;
    public const int LEVEL_EXHAUSTED = 3;

    public const int THRESHOLD_PRISTINE = 5;
    public const int THRESHOLD_LOW = 15;
    public const int THRESHOLD_MEDIUM = 25;

    public function __construct(
        protected SettingsService $settingsService
    ) {
    }

    /**
     * Seconds required for 1 visit to regenerate.
     * Base: 1800 seconds (30 mins), divided by peaceful fleet speed.
     */
    public function getRegenerationInterval(): int
    {
        $fleetSpeed = max(1, $this->settingsService->fleetSpeedPeaceful());
        return max(300, (int) round(1800 / $fleetSpeed));
    }

    /**
     * Get the current depletion state for a solar system slot 16.
     *
     * @return array{
     *     galaxy: int,
     *     system: int,
     *     visits: int,
     *     level: int,
     *     level_key: string,
     *     multiplier: float,
     *     failed_weight_addition: int,
     *     last_visit_at: int
     * }
     */
    public function getDepletion(int $galaxy, int $system): array
    {
        $record = ExpeditionDepletion::query()
            ->where('galaxy', $galaxy)
            ->where('system', $system)
            ->first();

        if ($record === null) {
            return $this->formatDepletionData($galaxy, $system, 0, 0);
        }

        $now = (int) Date::now()->timestamp;
        $elapsed = max(0, $now - $record->last_visit_at);
        $interval = $this->getRegenerationInterval();
        $decayedVisits = (int) floor($elapsed / $interval);

        $currentVisits = max(0, $record->visits_count - $decayedVisits);

        return $this->formatDepletionData($galaxy, $system, $currentVisits, $record->last_visit_at);
    }

    /**
     * Record a new expedition arrival at slot 16 and increment the depletion counter.
     *
     * @return array{
     *     galaxy: int,
     *     system: int,
     *     visits: int,
     *     level: int,
     *     level_key: string,
     *     multiplier: float,
     *     failed_weight_addition: int,
     *     last_visit_at: int
     * }
     */
    public function recordExpedition(int $galaxy, int $system): array
    {
        $now = (int) Date::now()->timestamp;
        $interval = $this->getRegenerationInterval();

        $record = ExpeditionDepletion::firstOrNew([
            'galaxy' => $galaxy,
            'system' => $system,
        ]);

        if ($record->exists && $record->last_visit_at > 0) {
            $elapsed = max(0, $now - $record->last_visit_at);
            $decayedVisits = (int) floor($elapsed / $interval);
            $baseVisits = max(0, $record->visits_count - $decayedVisits);
        } else {
            $baseVisits = 0;
        }

        $newVisits = $baseVisits + 1;
        $record->visits_count = $newVisits;
        $record->last_visit_at = $now;
        $record->save();

        return $this->formatDepletionData($galaxy, $system, $newVisits, $now);
    }

    /**
     * Compute depletion level from visit count.
     */
    public function computeLevel(int $visits): int
    {
        if ($visits <= self::THRESHOLD_PRISTINE) {
            return self::LEVEL_PRISTINE;
        }
        if ($visits <= self::THRESHOLD_LOW) {
            return self::LEVEL_LOW;
        }
        if ($visits <= self::THRESHOLD_MEDIUM) {
            return self::LEVEL_MEDIUM;
        }

        return self::LEVEL_EXHAUSTED;
    }

    /**
     * Find the best (least depleted) system in proximity to a given starting system.
     *
     * @param int $galaxy
     * @param int $fromSystem
     * @param int $maxDistance
     * @return int
     */
    public function findBestExpeditionSystem(int $galaxy, int $fromSystem, int $maxDistance = 5): int
    {
        $bestSystem = $fromSystem;

        // Check home system first
        $homeDepletion = $this->getDepletion($galaxy, $fromSystem);
        if ($homeDepletion['level'] === self::LEVEL_PRISTINE) {
            return $fromSystem;
        }

        $bestVisits = $homeDepletion['visits'];

        for ($dist = 1; $dist <= $maxDistance; $dist++) {
            foreach ([$fromSystem - $dist, $fromSystem + $dist] as $targetSystem) {
                if ($targetSystem < 1 || $targetSystem > 499) {
                    continue;
                }

                $depletion = $this->getDepletion($galaxy, $targetSystem);
                if ($depletion['level'] === self::LEVEL_PRISTINE) {
                    return $targetSystem;
                }

                if ($depletion['visits'] < $bestVisits) {
                    $bestVisits = $depletion['visits'];
                    $bestSystem = $targetSystem;
                }
            }
        }

        return $bestSystem;
    }

    /**
     * Format depletion state array.
     *
     * @return array{
     *     galaxy: int,
     *     system: int,
     *     visits: int,
     *     level: int,
     *     level_key: string,
     *     multiplier: float,
     *     failed_weight_addition: int,
     *     last_visit_at: int
     * }
     */
    protected function formatDepletionData(int $galaxy, int $system, int $visits, int $lastVisitAt): array
    {
        $level = $this->computeLevel($visits);

        $keys = [
            self::LEVEL_PRISTINE => 'pristine',
            self::LEVEL_LOW => 'low',
            self::LEVEL_MEDIUM => 'medium',
            self::LEVEL_EXHAUSTED => 'exhausted',
        ];

        $multipliers = [
            self::LEVEL_PRISTINE => 1.0,
            self::LEVEL_LOW => 0.85,
            self::LEVEL_MEDIUM => 0.65,
            self::LEVEL_EXHAUSTED => 0.40,
        ];

        $failedAdditions = [
            self::LEVEL_PRISTINE => 0,
            self::LEVEL_LOW => 5,
            self::LEVEL_MEDIUM => 15,
            self::LEVEL_EXHAUSTED => 30,
        ];

        return [
            'galaxy' => $galaxy,
            'system' => $system,
            'visits' => $visits,
            'level' => $level,
            'level_key' => $keys[$level],
            'multiplier' => $multipliers[$level],
            'failed_weight_addition' => $failedAdditions[$level],
            'last_visit_at' => $lastVisitAt,
        ];
    }

    /**
     * Return the translation key for the communications officer logbook entry.
     */
    public function getLogbookEntryKey(int $level): string
    {
        $variation = random_int(1, 2);

        return match ($level) {
            self::LEVEL_PRISTINE => "t_messages.expedition_depletion.logbook_level_0_{$variation}",
            self::LEVEL_LOW => "t_messages.expedition_depletion.logbook_level_1_{$variation}",
            self::LEVEL_MEDIUM => "t_messages.expedition_depletion.logbook_level_2_{$variation}",
            default => 't_messages.expedition_depletion.logbook_level_3_1',
        };
    }

    /**
     * Generate communication officer logbook entry for espionage probes on expedition.
     */
    public function getLogbookEntry(int $level): string
    {
        return __($this->getLogbookEntryKey($level));
    }
}
