<?php

namespace Modules\ShipArchitect\Services;

use Exception;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Modules\ShipArchitect\Models\CustomShipBlueprint;
use Modules\ShipArchitect\Models\CustomShipQueue;
use Modules\ShipArchitect\Models\PlanetCustomShip;
use OGame\Models\Planet;
use OGame\Services\PlanetService;
use OGame\Services\SettingsService;

class CustomShipProductionService
{
    /**
     * Calculate construction time in seconds for 1 unit of the blueprint on a planet.
     */
    public function calculateUnitBuildTime(CustomShipBlueprint $blueprint, PlanetService|Planet $planet): int
    {
        $shipyardLevel = $planet instanceof PlanetService
            ? $planet->getObjectLevel('shipyard')
            : (int) ($planet->shipyard ?? 0);

        $naniteLevel = $planet instanceof PlanetService
            ? $planet->getObjectLevel('nano_factory')
            : (int) ($planet->nano_factory ?? 0);

        $speed = (new SettingsService())->fleetSpeed();
        if ($speed <= 0) {
            $speed = 1;
        }

        $resourcesTotal = $blueprint->cost_metal + $blueprint->cost_crystal;
        $divider = 2500 * (1 + $shipyardLevel) * pow(2, $naniteLevel) * $speed;

        // OGame formula in hours, converted to seconds
        $timeInSeconds = ($resourcesTotal / $divider) * 3600;

        return max(1, (int) round($timeInSeconds));
    }

    /**
     * Process completed ship production queues for a planet.
     */
    public function processPlanetQueue(PlanetService|Planet $planet): void
    {
        $planetId = $planet instanceof PlanetService ? $planet->getPlanetId() : $planet->id;
        $now = (int) Date::now()->timestamp;

        $dueQueues = CustomShipQueue::where('planet_id', $planetId)
            ->where('processed', false)
            ->where('time_end', '<=', $now)
            ->get();

        foreach ($dueQueues as $queue) {
            DB::transaction(function () use ($queue) {
                // Award completed ships
                $customShip = PlanetCustomShip::firstOrCreate(
                    [
                        'planet_id' => $queue->planet_id,
                        'blueprint_id' => $queue->blueprint_id,
                    ],
                    ['amount' => 0]
                );

                $customShip->increment('amount', $queue->amount);

                $queue->update(['processed' => true]);
            });
        }
    }

    /**
     * Add custom ships production order on a planet.
     *
     * @param PlanetService $planet
     * @param int $blueprintId
     * @param int $amount
     * @return CustomShipQueue
     * @throws Exception
     */
    public function addProductionOrder(PlanetService $planet, int $blueprintId, int $amount): CustomShipQueue
    {
        if ($amount <= 0) {
            throw new Exception(__('t_ship_architect.error_invalid_amount'));
        }

        $player = $planet->getPlayer();
        $userId = $player !== null ? $player->getId() : 0;

        $blueprint = CustomShipBlueprint::where('user_id', $userId)
            ->where('id', $blueprintId)
            ->firstOrFail();

        $totalMetal = $blueprint->cost_metal * $amount;
        $totalCrystal = $blueprint->cost_crystal * $amount;
        $totalDeut = $blueprint->cost_deuterium * $amount;

        // Verify resources on planet
        if ($planet->metal()->get() < $totalMetal ||
            $planet->crystal()->get() < $totalCrystal ||
            $planet->deuterium()->get() < $totalDeut) {
            throw new Exception(__('t_ship_architect.error_not_enough_resources'));
        }

        $unitBuildTime = $this->calculateUnitBuildTime($blueprint, $planet);
        $totalDuration = $unitBuildTime * $amount;

        return DB::transaction(function () use ($planet, $blueprint, $amount, $totalMetal, $totalCrystal, $totalDeut, $totalDuration) {
            // Deduct resources
            $planet->deductResources(new \OGame\Models\Resources($totalMetal, $totalCrystal, $totalDeut, 0));

            // Find last active queue end time
            $lastQueue = CustomShipQueue::where('planet_id', $planet->getPlanetId())
                ->where('processed', false)
                ->orderByDesc('time_end')
                ->first();

            $now = (int) Date::now()->timestamp;
            $timeStart = ($lastQueue && $lastQueue->time_end > $now) ? $lastQueue->time_end : $now;
            $timeEnd = $timeStart + $totalDuration;

            return CustomShipQueue::create([
                'planet_id' => $planet->getPlanetId(),
                'blueprint_id' => $blueprint->id,
                'amount' => $amount,
                'time_duration' => $totalDuration,
                'time_start' => $timeStart,
                'time_end' => $timeEnd,
                'time_progress' => $timeStart,
                'processed' => false,
            ]);
        });
    }

    /**
     * Retrieve current custom ships on a planet.
     *
     * @param PlanetService|Planet $planet
     * @return \Illuminate\Database\Eloquent\Collection<int, PlanetCustomShip>
     */
    public function getPlanetCustomShips(PlanetService|Planet $planet)
    {
        $this->processPlanetQueue($planet);
        $planetId = $planet instanceof PlanetService ? $planet->getPlanetId() : $planet->id;

        return PlanetCustomShip::with('blueprint')
            ->where('planet_id', $planetId)
            ->where('amount', '>', 0)
            ->get();
    }
}
