<?php

namespace OGame\GameMissions;

use Exception;
use Illuminate\Support\Facades\Date;
use OGame\Enums\FleetMissionStatus;
use OGame\Enums\FleetSpeedType;
use OGame\Enums\LifeformType;
use OGame\GameMessages\LifeformDiscoveryArtifacts;
use OGame\GameMessages\LifeformDiscoveryNothing;
use OGame\GameMessages\LifeformDiscoverySpeciesUnlocked;
use OGame\GameMessages\LifeformDiscoveryXpGain;
use OGame\GameMissions\Abstracts\GameMission;
use OGame\Models\FleetMission;
use OGame\Models\LifeformDiscoveryLog;
use OGame\Models\Planet\Coordinate;
use OGame\Services\LifeformService;
use RuntimeException;

class LifeformDiscoveryMission extends GameMission
{
    protected static string $name = 'Lifeform Discovery';
    protected static int $typeId = 18;
    protected static bool $hasReturnMission = false;
    protected static FleetSpeedType $fleetSpeedType = FleetSpeedType::peaceful;
    protected static FleetMissionStatus $friendlyStatus = FleetMissionStatus::Friendly;

    /**
     * @inheritdoc
     * @throws Exception
     */
    protected function processArrival(FleetMission $mission): void
    {
        if ($mission->galaxy_to === null || $mission->system_to === null || $mission->position_to === null) {
            throw new RuntimeException('Lifeform discovery mission has no target coordinate.');
        }

        $target = new Coordinate((int) $mission->galaxy_to, (int) $mission->system_to, (int) $mission->position_to);
        $player = $this->playerServiceFactory->make($mission->user_id, true);

        $user = $player->getUser();
        $lifeformService = resolve(LifeformService::class);

        // Roll outcome: 60% Artifacts, 38% Fail/Nothing, 2% Species/XP
        $roll = rand(1, 100);
        $resultType = 'empty';
        $amount = 0;
        $speciesDiscovered = null;

        if ($roll <= 60) {
            // Artifacts find: 4 - 24 units, empire max cap 3600
            $resultType = 'artifacts';
            $amount = rand(4, 24);
            $currentArtifacts = (int) ($user->artifacts ?? 0);
            $user->artifacts = min(3600, $currentArtifacts + $amount);
            $user->save();

            $this->messageService->sendSystemMessageToPlayer($player, LifeformDiscoveryArtifacts::class, [
                'coordinates' => $target->asString(),
                'artifacts_amount' => (string) $amount,
                'message_variation_id' => 1,
            ]);
        } elseif ($roll <= 98) {
            // Empty scan / Nothing found
            $resultType = 'empty';
            $this->messageService->sendSystemMessageToPlayer($player, LifeformDiscoveryNothing::class, [
                'coordinates' => $target->asString(),
                'message_variation_id' => 1,
            ]);
        } else {
            // 2% Lifeform contact: 25% chance per race (Humans, Rocktal, Mechas, Kaelesh)
            $races = [LifeformType::HUMANS, LifeformType::ROCKTAL, LifeformType::MECHAS, LifeformType::KAELESH];
            $pickedRace = $races[array_rand($races)];
            $discoveredSpeciesList = $lifeformService->getDiscoveredSpecies($user);

            if (!in_array($pickedRace->value, $discoveredSpeciesList, true)) {
                // First contact: unlock species
                $resultType = 'species';
                $speciesDiscovered = $pickedRace->value;
                $lifeformService->discoverSpecies($user, $pickedRace);

                $this->messageService->sendSystemMessageToPlayer($player, LifeformDiscoverySpeciesUnlocked::class, [
                    'coordinates' => $target->asString(),
                    'species_name' => $pickedRace->getName(),
                    'message_variation_id' => 1,
                ]);
            } else {
                // Known species: gain XP (20 - 100 XP)
                $resultType = 'xp';
                $speciesDiscovered = $pickedRace->value;
                $amount = rand(20, 100);
                $lifeformService->addRaceXp($user, $pickedRace, $amount);

                $this->messageService->sendSystemMessageToPlayer($player, LifeformDiscoveryXpGain::class, [
                    'coordinates' => $target->asString(),
                    'species_name' => $pickedRace->getName(),
                    'xp_amount' => (string) $amount,
                    'message_variation_id' => 1,
                ]);
            }
        }

        // Update discovery log entry
        $log = LifeformDiscoveryLog::where('user_id', $user->id)
            ->where('galaxy', $target->galaxy)
            ->where('system', $target->system)
            ->where('position', $target->position)
            ->latest()
            ->first();

        if ($log !== null) {
            $log->result_type = $resultType;
            $log->amount = $amount;
            $log->discovered_species = $speciesDiscovered;
            $log->save();
        } else {
            $log = new LifeformDiscoveryLog();
            $log->user_id = $user->id;
            $log->galaxy = $target->galaxy;
            $log->system = $target->system;
            $log->position = $target->position;
            $log->result_type = $resultType;
            $log->amount = $amount;
            $log->discovered_species = $speciesDiscovered;
            $log->created_at = Date::now();
            $log->save();
        }

        // Complete the mission (single-trip, no return)
        $mission->processed = 1;
        $mission->save();
    }

    /**
     * @inheritdoc
     */
    protected function processReturn(FleetMission $mission): void
    {
        $mission->processed = 1;
        $mission->save();
    }
}
