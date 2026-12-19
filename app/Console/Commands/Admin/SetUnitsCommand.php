<?php

namespace OGame\Console\Commands\Admin;

use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use OGame\Factories\PlanetServiceFactory;
use OGame\Factories\PlayerServiceFactory;
use OGame\Models\Planet;
use OGame\Models\User;
use OGame\Services\ObjectService;

#[Description('Set fleet and defense units to an exact amount on a planet.')]
#[Signature('ogamex:admin:set-units {user : User ID or username} {planet : Planet ID} {amount : Unit count (e.g. 10000000)} {--type=all : all, fleet, defense}')]
class SetUnitsCommand extends Command
{
    /**
     * Execute the console command.
     */
    public function handle(PlayerServiceFactory $playerServiceFactory, PlanetServiceFactory $planetServiceFactory): int
    {
        $rawUserArg = $this->argument('user');
        $userArg = is_scalar($rawUserArg) ? (string) $rawUserArg : '';
        $planetId = (int) $this->argument('planet');
        $amount = (int) $this->argument('amount');
        $rawType = $this->option('type');
        $type = is_string($rawType) ? $rawType : '';

        $user = is_numeric($userArg)
            ? User::find((int) $userArg)
            : User::where('username', $userArg)->first();

        if ($user === null) {
            $this->error("User '{$userArg}' not found.");
            return self::FAILURE;
        }

        $planet = Planet::where('id', $planetId)->where('user_id', $user->id)->first();
        if ($planet === null) {
            $this->error("Planet ID {$planetId} for user '{$user->username}' not found.");
            return self::FAILURE;
        }

        $playerService = $playerServiceFactory->make($user->id);
        $planetService = $planetServiceFactory->make($planet->id);
        if ($planetService === null) {
            $this->error("Could not load PlanetService for planet ID {$planet->id}.");
            return self::FAILURE;
        }

        $objectsToSet = [];
        if ($type === 'fleet' || $type === 'all') {
            $objectsToSet = array_merge($objectsToSet, ObjectService::getShipObjects());
        }
        if ($type === 'defense' || $type === 'all') {
            $objectsToSet = array_merge($objectsToSet, ObjectService::getDefenseObjects());
        }

        foreach ($objectsToSet as $object) {
            // Remove existing, then add desired exact amount
            $currentAmount = $planetService->getObjectAmount($object->machine_name);
            if ($currentAmount > 0) {
                $planetService->removeUnit($object->machine_name, $currentAmount);
            }
            if ($amount > 0) {
                $planetService->addUnit($object->machine_name, $amount);
            }
        }

        $this->info("Successfully set units on planet {$planet->name} [{$planet->galaxy}:{$planet->system}:{$planet->planet}] to " . number_format($amount) . " for user '{$user->username}'.");
        return self::SUCCESS;
    }
}
