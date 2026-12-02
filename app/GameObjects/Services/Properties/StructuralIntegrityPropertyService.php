<?php

namespace OGame\GameObjects\Services\Properties;

use Exception;
use OGame\Enums\AllianceClass;
use OGame\GameObjects\Services\Properties\Abstracts\ObjectPropertyService;
use OGame\Services\PlayerService;

/**
 * Class StructuralIntegrityPropertyService.
 *
 * @package OGame\Services
 */
class StructuralIntegrityPropertyService extends ObjectPropertyService
{
    protected string $propertyName = 'structural_integrity';

    /**
     * @inheritdoc
     * @throws Exception
     */
    protected function getBonusPercentage(PlayerService $player): int
    {
        $armor_technology_level = $player->getResearchLevel('armor_technology');
        if ($player->hasAllianceClass(AllianceClass::WARRIOR)) {
            $armor_technology_level += 1;
        }

        // Every level of armor technology gives 10% bonus.
        return $armor_technology_level * 10;
    }
}
