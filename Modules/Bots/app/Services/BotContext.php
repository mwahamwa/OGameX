<?php

namespace Modules\Bots\Services;

use OGame\Services\PlanetService;
use OGame\Services\PlayerService;
use OGame\Services\ResearchQueueService;
use OGame\Services\UnitQueueService;

class BotContext
{
    /**
     * @param array<string, int> $researches
     */
    public function __construct(
        public int $botId,
        public string $botName,
        public int $planetId,
        public string $planetName,
        public string $profile,
        public PlayerService $playerService,
        public PlanetService $planetService,
        public array $researches = [],
        public int $characterClass = 0,
        public string $subType = 'EQUILIBRE',
        public bool $incomingThreat = false,
    ) {
    }

    public function getEnergy(): float
    {
        return (float) $this->planetService->energy()->get();
    }

    public function getMetal(): float
    {
        return (float) $this->planetService->metal()->get();
    }

    public function getCrystal(): float
    {
        return (float) $this->planetService->crystal()->get();
    }

    public function getDeuterium(): float
    {
        return (float) $this->planetService->deuterium()->get();
    }

    public function getBuildingLevel(string $machineName): int
    {
        return $this->planetService->getObjectLevel($machineName);
    }

    public function getResearchLevel(string $machineName): int
    {
        return $this->researches[$machineName] ?? $this->playerService->getResearchLevel($machineName);
    }

    public function isResearchInProgress(): bool
    {
        return app(ResearchQueueService::class)
            ->retrieveQueueItemsForPlayer($this->playerService)
            ->isNotEmpty();
    }

    public function getUsedFields(): int
    {
        return $this->planetService->getBuildingCount();
    }

    public function getMaxFields(): int
    {
        return $this->planetService->getPlanetFieldMax();
    }

    public function getMetalStorage(): float
    {
        return (float) $this->planetService->metalStorage()->get();
    }

    public function getCrystalStorage(): float
    {
        return (float) $this->planetService->crystalStorage()->get();
    }

    public function getDeuteriumStorage(): float
    {
        return (float) $this->planetService->deuteriumStorage()->get();
    }

    public function hasCargoShips(): bool
    {
        $dockedCargos = $this->planetService->getObjectAmount('small_cargo') + $this->planetService->getObjectAmount('large_cargo');
        if ($dockedCargos > 0) {
            return true;
        }

        // Also treat as having cargo if cargo ships are currently being built in unit queue
        return app(UnitQueueService::class)
            ->retrieveQueueItems($this->planetId)
            ->whereIn('object_id', [202, 203])
            ->isNotEmpty();
    }
}
