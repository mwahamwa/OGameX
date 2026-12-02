<?php

namespace OGame\GameMessages;

use OGame\Enums\CharacterClass;
use OGame\Facades\AppUtil;
use OGame\GameMessages\Abstracts\GameMessage;
use OGame\GameMissions\BattleEngine\Models\BattleResultRound;
use OGame\GameObjects\Models\Units\UnitCollection;
use OGame\Models\Enums\PlanetType;
use OGame\Models\Planet\Coordinate;
use OGame\Models\Resources;
use OGame\Services\DebrisFieldService;
use OGame\Services\ObjectService;
use Throwable;

class BattleReport extends GameMessage
{
    /**
     * @var \OGame\Models\BattleReport|null The battle report model from database.
     */
    private \OGame\Models\BattleReport|null $battleReportModel = null;

    protected function initialize(): void
    {
        $this->key = 'battle_report';
        $this->params = [];
        $this->tab = 'fleets';
        $this->subtab = 'combat_reports';
    }

    /**
     * Load battle report model from database. If already loaded, return the cached model.
     *
     * @return \OGame\Models\BattleReport
     */
    private function loadBattleReportModel(): \OGame\Models\BattleReport
    {
        if ($this->battleReportModel !== null) {
            // Already loaded.
            return $this->battleReportModel;
        }

        // Load battle report model from database associated with the message.
        $battleReport = \OGame\Models\BattleReport::where('id', $this->message->battle_report_id)->first();
        if ($battleReport === null) {
            // If battle report is not found, we use an empty model. This is for testing purposes.
            $this->battleReportModel = new \OGame\Models\BattleReport();
        } else {
            $this->battleReportModel = $battleReport;
        }

        return $this->battleReportModel;
    }

    /**
     * @inheritdoc
     */
    public function getFrom(): string
    {
        $from = parent::getFrom();
        $sharedBy = $this->message->params['shared_by'] ?? null;
        if (is_string($sharedBy) && $sharedBy !== '') {
            return $from . ' (' . __('t_ingame.messages.shared_by', ['player' => $sharedBy]) . ')';
        }

        return $from;
    }

    /**
     * @inheritdoc
     */
    public function getSubject(): string
    {
        $battleReportModel = $this->loadBattleReportModel();

        // Load the planet name from the references table and return the subject filled with the planet name.
        $coordinate = new Coordinate($battleReportModel->planet_galaxy, $battleReportModel->planet_system, $battleReportModel->planet_position);
        $planet = $this->planetServiceFactory->makeForCoordinate($coordinate, true, PlanetType::from($battleReportModel->planet_type));
        if ($planet) {
            $subject = __('Combat report :planet', ['planet' => '[planet]' . $planet->getPlanetId() . '[/planet]']);
        } else {
            $subject = __('Combat report  :planet', ['planet' => '[coordinates]' . $coordinate->asString() . '[/coordinates]']);
        }

        return $this->replacePlaceholders($subject);
    }

    /**
     * @inheritdoc
     */
    public function getBody(): string
    {
        $this->loadBattleReportModel();

        $params = $this->getBattleReportParams();
        return view('ingame.messages.templates.battle_report', $params)->render();
    }

    /**
     * @inheritdoc
     */
    public function getBodyFull(): string
    {
        $this->loadBattleReportModel();

        $params = $this->getBattleReportParams();
        return view('ingame.messages.templates.battle_report_full', $params)->render();
    }

    /**
     * @inheritdoc
     */
    public function getFooterDetails(): string
    {
        $moreDetailsLabel = e(__('t_ingame.more_details'));

        // Show more details link in the footer of the battle report.
        return ' <a class="fright txt_link msg_action_link overlay"
                   href="' . $this->getFullMessageUrl() . '"
                   data-overlay-title="' . $moreDetailsLabel . '">
                    ' . $moreDetailsLabel . '
                </a>';
    }

    /**
     * Get the battle report params.
     *
     * @return array<string, mixed>
     */
    private function getBattleReportParams(): array
    {
        // Sanity check to make sure the battle report model is loaded.
        $battleReportModel = $this->loadBattleReportModel();

        // Load planet by coordinate. Planet may be null if it was destroyed (e.g. after a
        // successful moon destruction). In that case we fall back to the coordinates and
        // player ID stored in the battle report model so the report remains readable.
        $coordinate = new Coordinate($battleReportModel->planet_galaxy, $battleReportModel->planet_system, $battleReportModel->planet_position);
        $planet = $this->planetServiceFactory->makeForCoordinate($coordinate, true, PlanetType::from($battleReportModel->planet_type));

        // Resolve defender planet display values, using stored data when planet no longer exists.
        $defenderPlanetName   = $planet?->getPlanetName()                      ?? $coordinate->asString();
        $defenderPlanetCoords = $planet?->getPlanetCoordinates()->asString()   ?? $coordinate->asString();
        $defenderPlanetGalaxy = $planet?->getPlanetCoordinates()->galaxy       ?? $battleReportModel->planet_galaxy;
        $defenderPlanetSystem = $planet?->getPlanetCoordinates()->system       ?? $battleReportModel->planet_system;
        $defenderPlanetPos    = $planet?->getPlanetCoordinates()->position     ?? $battleReportModel->planet_position;

        // Handle defender
        if ($battleReportModel->planet_user_id === null) {
            $defender_name = __('Unknown');
            $defender = null;
        } else {
            try {
                $defender = $this->playerServiceFactory->make($battleReportModel->planet_user_id, true);
                $defender_name = $defender->getUsername(false);
            } catch (Throwable $e) {
                $defender = null;
                $defender_name = __('Unknown');
            }
        }

        // Handle attacker
        $attackerPlayerId = (int) ($battleReportModel->attacker['player_id'] ?? 0);
        $attackerPlanetId = $battleReportModel->attacker['planet_id'] ?? null;

        // NPC attacker - translate name based on player ID
        if ($attackerPlayerId < 0) {
            $attacker = null;
            $attacker_name = match ($attackerPlayerId) {
                -1 => __('Pirates'),
                -2 => __('Aliens'),
                default => __('Unknown'),
            };
        } else {
            // Real player - try to load from database
            try {
                $attacker = $this->playerServiceFactory->make($attackerPlayerId, true);
                $attacker_name = $attacker->getUsername(false);
            } catch (Throwable $e) {
                // If attacker can't be loaded (e.g., user deleted), use "Unknown"
                $attacker = null;
                $attacker_name = __('Unknown');
            }
        }

        // Load attacker's origin planet info
        // For NPCs (planet_id is null), translate "Deep space" dynamically
        if ($attackerPlayerId < 0 && $attackerPlanetId === null) {
            $attacker_planet_name = __('Deep space');
            $attacker_planet_coords = $battleReportModel->attacker['planet_coords'] ?? '';
            $attacker_planet_type = '';
        } elseif ($attackerPlanetId !== null) {
            // Try to load from database for real players
            try {
                $attackerPlanet = $this->planetServiceFactory->make($attackerPlanetId, true);
                if ($attackerPlanet !== null) {
                    $attacker_planet_name = $attackerPlanet->getPlanetName();
                    $attacker_planet_coords = $attackerPlanet->getPlanetCoordinates()->asString();
                    $attacker_planet_type = $attackerPlanet->getPlanetType() === PlanetType::Moon ? 'Moon' : 'Planet';
                } else {
                    $attacker_planet_name = $battleReportModel->attacker['planet_name'] ?? __('Unknown');
                    $attacker_planet_coords = $battleReportModel->attacker['planet_coords'] ?? '';
                    $attacker_planet_type = $battleReportModel->attacker['planet_type'] ?? '';
                }
            } catch (Throwable) {
                // If attacker planet can't be loaded (e.g., planet deleted), use snapshotted data
                $attacker_planet_name = $battleReportModel->attacker['planet_name'] ?? __('Unknown');
                $attacker_planet_coords = $battleReportModel->attacker['planet_coords'] ?? '';
                $attacker_planet_type = $battleReportModel->attacker['planet_type'] ?? '';
            }
        } else {
            // No planet info available
            $attacker_planet_name = $battleReportModel->attacker['planet_name'] ?? __('Unknown');
            $attacker_planet_coords = $battleReportModel->attacker['planet_coords'] ?? '';
            $attacker_planet_type = $battleReportModel->attacker['planet_type'] ?? '';
        }

        $defender_weapons = ($battleReportModel->defender['weapon_technology'] ?? 0) * 10;
        $defender_shields = ($battleReportModel->defender['shielding_technology'] ?? 0) * 10;
        $defender_armor = ($battleReportModel->defender['armor_technology'] ?? 0) * 10;

        // Extract params from the battle report model.
        $attackerLosses = $battleReportModel->attacker['resource_loss'] ?? 0;
        $defenderLosses = $battleReportModel->defender['resource_loss'] ?? 0;
        $attackerHonorPoints = $battleReportModel->attacker['honor_points'] ?? 0;
        $defenderHonorPoints = $battleReportModel->defender['honor_points'] ?? 0;

        $lootPercentage = $battleReportModel->loot['percentage'] ?? 0;
        $lootMetal = $battleReportModel->loot['metal'] ?? 0;
        $lootCrystal = $battleReportModel->loot['crystal'] ?? 0;
        $lootDeuterium = $battleReportModel->loot['deuterium'] ?? 0;
        $lootFood = (int) ($battleReportModel->loot['food'] ?? 0);
        $lootResources = new Resources($lootMetal, $lootCrystal, $lootDeuterium, $lootFood);

        $debrisMetal = $battleReportModel->debris['metal'] ?? 0;
        $debrisCrystal = $battleReportModel->debris['crystal'] ?? 0;
        $debrisDeuterium = $battleReportModel->debris['deuterium'] ?? 0;
        $debrisResources = new Resources($debrisMetal, $debrisCrystal, $debrisDeuterium, 0);

        // Extract collected debris (Reaper auto-collection)
        $collectedDebrisMetal = $battleReportModel->debris['collected_metal'] ?? 0;
        $collectedDebrisCrystal = $battleReportModel->debris['collected_crystal'] ?? 0;
        $collectedDebrisDeuterium = $battleReportModel->debris['collected_deuterium'] ?? 0;
        $collectedDebrisResources = new Resources($collectedDebrisMetal, $collectedDebrisCrystal, $collectedDebrisDeuterium, 0);

        // Extract attacker collected debris
        $attackerCollectedMetal = $battleReportModel->debris['attacker_collected_metal'] ?? 0;
        $attackerCollectedCrystal = $battleReportModel->debris['attacker_collected_crystal'] ?? 0;
        $attackerCollectedDeuterium = $battleReportModel->debris['attacker_collected_deuterium'] ?? 0;
        $attackerCollectedDebrisResources = new Resources($attackerCollectedMetal, $attackerCollectedCrystal, $attackerCollectedDeuterium, 0);

        // Extract defender collected debris
        $defenderCollectedMetal = $battleReportModel->debris['defender_collected_metal'] ?? 0;
        $defenderCollectedCrystal = $battleReportModel->debris['defender_collected_crystal'] ?? 0;
        $defenderCollectedDeuterium = $battleReportModel->debris['defender_collected_deuterium'] ?? 0;
        $defenderCollectedDebrisResources = new Resources($defenderCollectedMetal, $defenderCollectedCrystal, $defenderCollectedDeuterium, 0);

        // Calculate remaining debris (debris created - collected by Reapers)
        $remainingDebrisMetal = $debrisMetal - $collectedDebrisMetal;
        $remainingDebrisCrystal = $debrisCrystal - $collectedDebrisCrystal;
        $remainingDebrisDeuterium = $debrisDeuterium - $collectedDebrisDeuterium;
        $remainingDebrisResources = new Resources($remainingDebrisMetal, $remainingDebrisCrystal, $remainingDebrisDeuterium, 0);

        $isExpeditionBattle = !empty($battleReportModel->general['expedition_battle']);

        // Calculate the amount of recyclers (or pathfinders for expeditions) needed using DebrisFieldService
        $debrisFieldService = resolve(DebrisFieldService::class);
        $debrisFieldService->appendResources($debrisResources);
        $debrisRecyclersNeeded = $isExpeditionBattle
            ? $debrisFieldService->calculateRequiredPathfinders()
            : $debrisFieldService->calculateRequiredRecyclers();

        // Calculate recyclers (or pathfinders) needed for remaining debris
        $remainingDebrisFieldService = resolve(DebrisFieldService::class);
        $remainingDebrisFieldService->appendResources($remainingDebrisResources);
        $remainingDebrisRecyclersNeeded = $isExpeditionBattle
            ? $remainingDebrisFieldService->calculateRequiredPathfinders()
            : $remainingDebrisFieldService->calculateRequiredRecyclers();

        // Calculate Reapers that collected debris
        $reaperObject = ObjectService::getShipObjectByMachineName('reaper');
        $reaperCargoCapacity = $reaperObject->properties->capacity->rawValue;
        $attackerReapersUsed = $reaperCargoCapacity > 0 ? (int)ceil($attackerCollectedDebrisResources->sum() / $reaperCargoCapacity) : 0;
        $defenderReapersUsed = $reaperCargoCapacity > 0 ? (int)ceil($defenderCollectedDebrisResources->sum() / $reaperCargoCapacity) : 0;
        $totalReapersUsed = $attackerReapersUsed + $defenderReapersUsed;

        $wreckageCount = 0;
        $wreckageUnits = new UnitCollection();
        if (!empty($battleReportModel->wreckage)) {
            foreach ($battleReportModel->wreckage as $machine_name => $count) {
                $wreckageCount += $count;
                if ($count > 0) {
                    $wreckageUnits->addUnit(ObjectService::getUnitObjectByMachineName($machine_name), $count);
                }
            }
        }

        $repairedDefensesCount = 0;
        $repairedDefenses = new UnitCollection();
        if (!empty($battleReportModel->repaired_defenses)) {
            foreach ($battleReportModel->repaired_defenses as $defense_key => $defense_count) {
                $repairedDefensesCount += $defense_count;
                if ($defense_count > 0) {
                    $repairedDefenses->addUnit(ObjectService::getUnitObjectByMachineName($defense_key), $defense_count);
                }
            }
        }

        $attackerWreckageCount = 0;
        $attackerWreckageUnits = new UnitCollection();
        if (!empty($battleReportModel->general['attacker_wreckage'])) {
            foreach ($battleReportModel->general['attacker_wreckage'] as $machine_name => $count) {
                $attackerWreckageCount += $count;
                if ($count > 0) {
                    $attackerWreckageUnits->addUnit(ObjectService::getUnitObjectByMachineName($machine_name), $count);
                }
            }
        }

        $moonExisted = false;
        $moonChance = 0;
        $moonCreated = false;
        $hamillManoeuvreTriggered = false;
        $tacticalRetreatRatio = 1;
        $tacticalRetreatDefenderFled = false;
        $tacticalRetreatDeuteriumCost = 0;

        if (isset($battleReportModel->general['moon_existed'])) {
            $moonExisted = $battleReportModel->general['moon_existed'];
        }
        if (isset($battleReportModel->general['moon_chance'])) {
            $moonChance = $battleReportModel->general['moon_chance'];
        }
        if (isset($battleReportModel->general['moon_created'])) {
            $moonCreated = $battleReportModel->general['moon_created'];
        }
        if (isset($battleReportModel->general['hamill_manoeuvre_triggered'])) {
            $hamillManoeuvreTriggered = $battleReportModel->general['hamill_manoeuvre_triggered'];
        }
        if (isset($battleReportModel->general['tactical_retreat']['ratio'])) {
            $tacticalRetreatRatio = (int)$battleReportModel->general['tactical_retreat']['ratio'];
        }
        if (isset($battleReportModel->general['tactical_retreat']['defender_fled'])) {
            $tacticalRetreatDefenderFled = (bool)$battleReportModel->general['tactical_retreat']['defender_fled'];
        }
        if (isset($battleReportModel->general['tactical_retreat']['deuterium_cost'])) {
            $tacticalRetreatDeuteriumCost = (int)$battleReportModel->general['tactical_retreat']['deuterium_cost'];
        }

        // Load attacker research levels
        $attacker_weapons = ($battleReportModel->attacker['weapon_technology'] ?? 0) * 10;
        $attacker_shields = ($battleReportModel->attacker['shielding_technology'] ?? 0) * 10;
        $attacker_armor = ($battleReportModel->attacker['armor_technology'] ?? 0) * 10;

        $attacker_units = new UnitCollection();
        foreach ($battleReportModel->attacker['units'] ?? [] as $machine_name => $amount) {
            $attacker_units->addUnit(ObjectService::getUnitObjectByMachineName($machine_name), $amount);
        }

        $defender_units = new UnitCollection();
        foreach ($battleReportModel->defender['units'] ?? [] as $machine_name => $amount) {
            $defender_units->addUnit(ObjectService::getUnitObjectByMachineName($machine_name), $amount);
        }

        // Load rounds and cast to battle result round object.
        $rounds = [];
        if ($battleReportModel->rounds !== null) {
            foreach ($battleReportModel->rounds as $round) {
                $obj = new BattleResultRound();
                $obj->fullStrengthAttacker = $round['full_strength_attacker'];
                $obj->fullStrengthDefender = $round['full_strength_defender'];
                $obj->absorbedDamageAttacker = $round['absorbed_damage_attacker'];
                $obj->absorbedDamageDefender = $round['absorbed_damage_defender'];
                $obj->hitsAttacker = $round['hits_attacker'];
                $obj->hitsDefender = $round['hits_defender'];
                $obj->defenderShips = new UnitCollection();
                foreach ($round['defender_ships'] as $machine_name => $amount) {
                    $unit = ObjectService::getUnitObjectByMachineName($machine_name);
                    $obj->defenderShips->addUnit($unit, $amount);
                }
                $obj->attackerShips = new UnitCollection();
                foreach ($round['attacker_ships'] as $machine_name => $amount) {
                    $unit = ObjectService::getUnitObjectByMachineName($machine_name);
                    $obj->attackerShips->addUnit($unit, $amount);
                }
                $obj->defenderLosses = new UnitCollection();
                foreach ($round['defender_losses'] as $machine_name => $amount) {
                    $unit = ObjectService::getUnitObjectByMachineName($machine_name);
                    $obj->defenderLosses->addUnit($unit, $amount);
                }
                $obj->attackerLosses = new UnitCollection();
                foreach ($round['attacker_losses'] as $machine_name => $amount) {
                    $unit = ObjectService::getUnitObjectByMachineName($machine_name);
                    $obj->attackerLosses->addUnit($unit, $amount);
                }
                $obj->defenderLossesInRound = new UnitCollection();
                foreach ($round['defender_losses_in_this_round'] as $machine_name => $amount) {
                    $unit = ObjectService::getUnitObjectByMachineName($machine_name);
                    $obj->defenderLossesInRound->addUnit($unit, $amount);
                }
                $obj->attackerLossesInRound = new UnitCollection();
                foreach ($round['attacker_losses_in_this_round'] as $machine_name => $amount) {
                    $unit = ObjectService::getUnitObjectByMachineName($machine_name);
                    $obj->attackerLossesInRound->addUnit($unit, $amount);
                }
                $rounds[] = $obj;
            }
        }

        // Determine if attacker or defender won the battle or if it was a draw.
        // We do this based on last round result.
        if (count($rounds) === 0) {
            // No rounds, attacker wins.
            $winner = 'attacker';
        } else {
            $lastRound = $rounds[count($rounds) - 1];
            if ($lastRound->attackerShips->getAmount() > 0 && $lastRound->defenderShips->getAmount() > 0) {
                // Both players have ships left, draw.
                $winner = 'draw';
            } elseif ($lastRound->attackerShips->getAmount() > 0) {
                // Attacker has ships left, attacker wins.
                $winner = 'attacker';
            } else {
                // Defender has ships left, defender wins.
                $winner = 'defender';
            }
        }

        // Determine if the message recipient is any attacker or a defender.
        // This is used to show only the relevant wreckage section to each player.
        $viewerUserId = (int) $this->message->user_id;
        $viewerIsAttacker = $viewerUserId > 0 && $viewerUserId === $attackerPlayerId;
        if (!$viewerIsAttacker && $viewerUserId > 0 && !empty($battleReportModel->attacker['fleets']) && is_array($battleReportModel->attacker['fleets'])) {
            foreach ($battleReportModel->attacker['fleets'] as $fleetEntry) {
                if ((int) ($fleetEntry['player_id'] ?? 0) === $viewerUserId) {
                    $viewerIsAttacker = true;
                    break;
                }
            }
        }

        $attackerFleets = $this->normalizeParticipantFleets(
            is_array($battleReportModel->attacker['fleets'] ?? null) ? $battleReportModel->attacker['fleets'] : [],
            [
                'fleet_mission_id' => 1,
                'player_id' => $attackerPlayerId,
                'player_name' => $attacker_name,
                'character_class' => $battleReportModel->attacker['character_class'] ?? '',
                'weapon_technology' => (int) ($battleReportModel->attacker['weapon_technology'] ?? 0),
                'shielding_technology' => (int) ($battleReportModel->attacker['shielding_technology'] ?? 0),
                'armor_technology' => (int) ($battleReportModel->attacker['armor_technology'] ?? 0),
                'planet_id' => $attackerPlanetId ?? 0,
                'planet_name' => $attacker_planet_name,
                'planet_coords' => $attacker_planet_coords,
                'planet_type' => $attacker_planet_type,
                'units' => $battleReportModel->attacker['units'] ?? [],
                'units_lost' => count($rounds) > 0 ? end($rounds)->attackerLosses->toArray() : [],
                'units_result' => count($rounds) > 0 ? end($rounds)->attackerShips->toArray() : ($battleReportModel->attacker['units'] ?? []),
                'resource_loss' => $attackerLosses,
            ]
        );

        $defenderPlanetTypeLabel = PlanetType::from($battleReportModel->planet_type) === PlanetType::Moon ? 'Moon' : 'Planet';
        $defenderFleets = $this->normalizeParticipantFleets(
            is_array($battleReportModel->defender['fleets'] ?? null) ? $battleReportModel->defender['fleets'] : [],
            [
                'fleet_mission_id' => 0,
                'player_id' => (int) ($battleReportModel->planet_user_id ?? 0),
                'player_name' => $defender_name,
                'character_class' => $battleReportModel->defender['character_class'] ?? '',
                'weapon_technology' => (int) ($battleReportModel->defender['weapon_technology'] ?? 0),
                'shielding_technology' => (int) ($battleReportModel->defender['shielding_technology'] ?? 0),
                'armor_technology' => (int) ($battleReportModel->defender['armor_technology'] ?? 0),
                'planet_id' => $planet?->getPlanetId() ?? 0,
                'planet_name' => $defenderPlanetName,
                'planet_coords' => $defenderPlanetCoords,
                'planet_type' => $defenderPlanetTypeLabel,
                'units' => $battleReportModel->defender['units'] ?? [],
                'units_lost' => count($rounds) > 0 ? end($rounds)->defenderLosses->toArray() : [],
                'units_result' => count($rounds) > 0 ? end($rounds)->defenderShips->toArray() : ($battleReportModel->defender['units'] ?? []),
                'resource_loss' => $defenderLosses,
            ]
        );

        $combatData = $this->buildCombatDataPayload(
            (int) ($battleReportModel->id ?: 0),
            $isExpeditionBattle,
            $attackerFleets,
            $defenderFleets,
            $rounds
        );

        $lastRoundStats = [
            'hits_attacker' => count($rounds) > 0 ? (int) end($rounds)->hitsAttacker : 0,
            'strength_attacker' => count($rounds) > 0 ? (int) end($rounds)->fullStrengthAttacker : 0,
            'absorbed_attacker' => count($rounds) > 0 ? (int) end($rounds)->absorbedDamageAttacker : 0,
            'hits_defender' => count($rounds) > 0 ? (int) end($rounds)->hitsDefender : 0,
            'strength_defender' => count($rounds) > 0 ? (int) end($rounds)->fullStrengthDefender : 0,
            'absorbed_defender' => count($rounds) > 0 ? (int) end($rounds)->absorbedDamageDefender : 0,
        ];

        $attackerUnitsLost = count($rounds) > 0 ? end($rounds)->attackerLosses : new UnitCollection();
        $defenderUnitsLost = count($rounds) > 0 ? end($rounds)->defenderLosses : new UnitCollection();

        return [
            'subject' => $this->getSubject(),
            'from' => $this->getFrom(),
            'viewer_is_attacker' => $viewerIsAttacker,
            'report_datetime' => $this->getDateFormatted(),
            'battle_report_id' => (int) ($battleReportModel->id ?: 0),
            'defender_galaxy' => $defenderPlanetGalaxy,
            'defender_system' => $defenderPlanetSystem,
            'defender_position' => $defenderPlanetPos,
            'defender_planet_type_id' => $battleReportModel->planet_type,
            'attacker_name' => $attacker_name,
            'attacker_planet_name' => $attacker_planet_name,
            'attacker_planet_coords' => $attacker_planet_coords,
            'attacker_planet_type' => $this->translatePlanetType($attacker_planet_type),
            'attacker_fleets' => $attackerFleets,
            'defender_name' => $defender_name,
            'defender_fleets' => $defenderFleets,
            'attacker_class' => ($winner === 'attacker') ? 'undermark' : (($winner === 'draw') ? 'middlemark' : 'overmark'),
            'defender_class' => ($winner === 'defender') ? 'undermark' : (($winner === 'draw') ? 'middlemark' : 'overmark'),
            'attacker_character_class' => $this->translateCharacterClass($battleReportModel->attacker['character_class'] ?? null),
            'defender_character_class' => $this->translateCharacterClass($battleReportModel->defender['character_class'] ?? null),
            'defender_planet_name' => $defenderPlanetName,
            'defender_planet_coords' => $defenderPlanetCoords,
            'defender_planet_link' => route('galaxy.index', ['galaxy' => $defenderPlanetGalaxy, 'system' => $defenderPlanetSystem, 'position' => $defenderPlanetPos]),
            'attacker_losses' => AppUtil::formatNumberLong($attackerLosses),
            'defender_losses' => AppUtil::formatNumberLong($defenderLosses),
            'attacker_honor_points' => $attackerHonorPoints,
            'defender_honor_points' => $defenderHonorPoints,
            'attacker_honor_points_formatted' => ($attackerHonorPoints > 0 ? '+' : '') . AppUtil::formatNumberLong($attackerHonorPoints),
            'defender_honor_points_formatted' => ($defenderHonorPoints > 0 ? '+' : '') . AppUtil::formatNumberLong($defenderHonorPoints),
            'loot' => AppUtil::formatNumberShort($lootResources->sum()),
            'loot_resources' => $lootResources,
            'loot_percentage' => $lootPercentage,
            'loot_food' => $lootFood,
            'loot_food_formatted' => AppUtil::formatNumberShort($lootFood),
            'loot_food_formatted_long' => AppUtil::formatNumberLong($lootFood),
            'is_expedition_battle' => $isExpeditionBattle,
            'debris_sum_formatted' => AppUtil::formatNumberLong($debrisResources->sum()),
            'debris_resources' => $debrisResources,
            'debris_recyclers_needed' => $debrisRecyclersNeeded,
            'collected_debris_resources' => $collectedDebrisResources,
            'attacker_collected_debris_resources' => $attackerCollectedDebrisResources,
            'defender_collected_debris_resources' => $defenderCollectedDebrisResources,
            'remaining_debris_resources' => $remainingDebrisResources,
            'remaining_debris_recyclers_needed' => $remainingDebrisRecyclersNeeded,
            'total_reapers_used' => $totalReapersUsed,
            'wreckage_count' => $wreckageCount,
            'wreckage_units' => $wreckageUnits,
            'repaired_defenses_count' => $repairedDefensesCount,
            'repaired_defenses' => $repairedDefenses,
            'attacker_wreckage_count' => $attackerWreckageCount,
            'attacker_wreckage_units' => $attackerWreckageUnits,
            'moon_existed' => $moonExisted,
            'moon_chance' => $moonChance,
            'moon_created' => $moonCreated,
            'hamill_manoeuvre_triggered' => $hamillManoeuvreTriggered,
            'tactical_retreat_ratio' => $tacticalRetreatRatio,
            'tactical_retreat_defender_fled' => $tacticalRetreatDefenderFled,
            'tactical_retreat_deuterium_cost' => $tacticalRetreatDeuteriumCost,
            'tactical_retreat_deuterium_cost_formatted' => AppUtil::formatNumberLong($tacticalRetreatDeuteriumCost),
            'attacker_weapons' => $attacker_weapons,
            'attacker_shields' => $attacker_shields,
            'attacker_armor' => $attacker_armor,
            'defender_weapons' => $defender_weapons,
            'defender_shields' => $defender_shields,
            'defender_armor' => $defender_armor,
            'military_objects' => ObjectService::getMilitaryShipObjects(),
            'civil_objects' => ObjectService::getCivilShipObjects(),
            'defense_objects' => ObjectService::getDefenseObjects(),
            'attacker_units_start' => $attacker_units,
            'defender_units_start' => $defender_units,
            'attacker_units_lost' => $attackerUnitsLost,
            'defender_units_lost' => $defenderUnitsLost,
            'rounds' => $rounds,
            'combat_data' => $combatData,
            'last_round_stats' => $lastRoundStats,
            'message_id' => $this->message->id,
            'comments' => is_array($this->message->params['comments'] ?? null) ? $this->message->params['comments'] : [],
        ];
    }

    /**
     * Translate stored planet type labels ('Planet' / 'Moon') into the active locale.
     */
    private function translatePlanetType(string|null $planetType): string
    {
        return match (strtolower(trim((string) $planetType))) {
            'moon' => (string) __('t_ingame.fleet.moon'),
            'planet' => (string) __('t_ingame.messages.battle_planet'),
            default => (string) ($planetType ?? ''),
        };
    }

    /**
     * Translate stored English/French character class names into the active locale.
     */
    private function translateCharacterClass(mixed $characterClass): string|null
    {
        $raw = is_string($characterClass) ? trim($characterClass) : '';
        if ($raw === '') {
            return null;
        }

        return match (mb_strtolower($raw)) {
            'collector', 'collecteur' => CharacterClass::COLLECTOR->getName(),
            'general', 'général' => CharacterClass::GENERAL->getName(),
            'discoverer', 'explorateur' => CharacterClass::DISCOVERER->getName(),
            default => $raw,
        };
    }

    /**
     * Normalize stored per-fleet battle entries (or build a single-fleet fallback for legacy reports).
     *
     * @param array<int, array<string, mixed>> $storedFleets
     * @param array<string, mixed> $fallbackFleet
     * @return array<int, array<string, mixed>>
     */
    private function normalizeParticipantFleets(array $storedFleets, array $fallbackFleet): array
    {
        $rawFleets = !empty($storedFleets) ? $storedFleets : [$fallbackFleet];
        $normalized = [];

        foreach ($rawFleets as $index => $entry) {
            $fleetKey = (string) ($entry['fleet_mission_id'] ?? $index);
            // Ensure unique keys even if legacy/synthetic fixtures share fleet_mission_id = 0
            while (isset($normalized[$fleetKey])) {
                $fleetKey .= '_' . $index;
            }

            $playerId = (int) ($entry['player_id'] ?? 0);
            $playerName = (string) ($entry['player_name'] ?? '');
            if ($playerName === '') {
                if ($playerId < 0) {
                    $playerName = match ($playerId) {
                        -1 => __('Pirates'),
                        -2 => __('Aliens'),
                        default => __('Unknown'),
                    };
                } elseif ($playerId > 0) {
                    try {
                        $playerName = $this->playerServiceFactory->make($playerId, true)->getUsername(false);
                    } catch (Throwable) {
                        $playerName = __('Unknown');
                    }
                } else {
                    $playerName = __('Unknown');
                }
            }

            $planetTypeStr = (string) ($entry['planet_type'] ?? 'Planet');
            $planetTypeId = strcasecmp($planetTypeStr, 'Moon') === 0 ? 3 : 1;

            $unitsStartById = $this->mapMachineUnitsToId($entry['units'] ?? []);
            $unitsLostById = $this->mapMachineUnitsToId($entry['units_lost'] ?? []);
            $unitsResultById = $this->mapMachineUnitsToId($entry['units_result'] ?? []);

            $normalized[$fleetKey] = [
                'fleet_key' => $fleetKey,
                'fleet_mission_id' => (int) ($entry['fleet_mission_id'] ?? 0),
                'player_id' => $playerId,
                'player_name' => $playerName,
                'character_class' => $this->translateCharacterClass($entry['character_class'] ?? '') ?? '',
                'weapon_percentage' => (int) ($entry['weapon_technology'] ?? 0) * 10,
                'shield_percentage' => (int) ($entry['shielding_technology'] ?? 0) * 10,
                'armor_percentage' => (int) ($entry['armor_technology'] ?? 0) * 10,
                'planet_id' => (int) ($entry['planet_id'] ?? 0),
                'planet_name' => (string) ($entry['planet_name'] ?? __('Unknown')),
                'planet_coords' => (string) ($entry['planet_coords'] ?? ''),
                'planet_type' => $planetTypeStr,
                'planet_type_id' => $planetTypeId,
                'resource_loss' => (int) ($entry['resource_loss'] ?? 0),
                'units_start_by_id' => $unitsStartById,
                'units_lost_by_id' => $unitsLostById,
                'units_result_by_id' => $unitsResultById,
            ];
        }

        return array_values($normalized);
    }

    /**
     * Convert a machine_name => amount map into a unit_id => amount map (positive counts only).
     *
     * @param array<string, int> $unitsByMachineName
     * @return array<int, int>
     */
    private function mapMachineUnitsToId(array $unitsByMachineName): array
    {
        $byId = [];
        foreach ($unitsByMachineName as $machineName => $amount) {
            $intAmount = (int) $amount;
            if ($intAmount <= 0) {
                continue;
            }
            try {
                $unit = ObjectService::getUnitObjectByMachineName((string) $machineName);
                $byId[$unit->id] = $intAmount;
            } catch (Throwable) {
                continue;
            }
        }

        return $byId;
    }

    /**
     * Build the full combatData structure consumed by ogame.messages.combatreport in JS.
     *
     * @param int $combatId
     * @param bool $isExpedition
     * @param array<int, array<string, mixed>> $attackerFleets
     * @param array<int, array<string, mixed>> $defenderFleets
     * @param array<int, BattleResultRound> $rounds
     * @return array<string, mixed>
     */
    private function buildCombatDataPayload(
        int $combatId,
        bool $isExpedition,
        array $attackerFleets,
        array $defenderFleets,
        array $rounds
    ): array {
        $combatRoundsMeta = [
            [
                'statistics' => null,
                'attackerLosses' => null,
                'defenderLosses' => null,
            ],
        ];
        foreach ($rounds as $round) {
            $combatRoundsMeta[] = [
                'statistic' => [
                    'hitsAttacker' => (string) $round->hitsAttacker,
                    'hitsDefender' => (string) $round->hitsDefender,
                    'absorbedDamageAttacker' => (string) $round->absorbedDamageAttacker,
                    'absorbedDamageDefender' => (string) $round->absorbedDamageDefender,
                    'fullStrengthAttacker' => (string) $round->fullStrengthAttacker,
                    'fullStrengthDefender' => (string) $round->fullStrengthDefender,
                ],
            ];
        }

        $attackerMembers = [];
        foreach ($attackerFleets as $fleet) {
            $shipDetails = [];
            foreach ($fleet['units_start_by_id'] as $unitId => $amount) {
                $shipDetails[(string) $unitId] = [
                    'armor' => 0,
                    'weapon' => 0,
                    'shield' => 0,
                    'count' => $amount,
                ];
            }
            $attackerMembers[$fleet['fleet_key']] = [
                'ownerName' => $fleet['player_name'],
                'ownerCharacterClassId' => 0,
                'ownerCharacterClassName' => $fleet['character_class'],
                'ownerID' => $fleet['player_id'],
                'ownerCoordinates' => $fleet['planet_coords'],
                'ownerPlanetType' => $fleet['planet_type_id'],
                'ownerHomePlanet' => $fleet['planet_name'],
                'planetId' => $fleet['planet_id'],
                'fleetID' => $fleet['fleet_mission_id'],
                'armorPercentage' => $fleet['armor_percentage'],
                'weaponPercentage' => $fleet['weapon_percentage'],
                'shieldPercentage' => $fleet['shield_percentage'],
                'shipDetails' => $shipDetails,
            ];
        }

        $defenderMembers = [];
        foreach ($defenderFleets as $fleet) {
            $shipDetails = [];
            foreach ($fleet['units_start_by_id'] as $unitId => $amount) {
                $shipDetails[(string) $unitId] = $amount;
            }
            $defenderMembers[$fleet['fleet_key']] = [
                'ownerName' => $fleet['player_name'],
                'ownerCharacterClassId' => 0,
                'ownerCharacterClassName' => $fleet['character_class'],
                'ownerID' => $fleet['player_id'],
                'ownerCoordinates' => $fleet['planet_coords'],
                'ownerPlanetType' => $fleet['planet_type_id'],
                'ownerHomePlanet' => $fleet['planet_name'],
                'planetId' => $fleet['planet_id'],
                'fleetID' => $fleet['fleet_mission_id'],
                'armorPercentage' => $fleet['armor_percentage'],
                'weaponPercentage' => $fleet['weapon_percentage'],
                'shieldPercentage' => $fleet['shield_percentage'],
                'shipDetails' => $shipDetails,
            ];
        }

        return [
            'combatId' => $combatId,
            'combatRounds' => $combatRoundsMeta,
            'isExpedition' => $isExpedition,
            'attackerJSON' => [
                'member' => $attackerMembers,
                'combatRounds' => $this->buildPerFleetRounds($attackerFleets, $rounds, true),
            ],
            'defenderJSON' => [
                'member' => $defenderMembers,
                'combatRounds' => $this->buildPerFleetRounds($defenderFleets, $rounds, false),
            ],
        ];
    }

    /**
     * Build per-round per-fleet ship and loss maps for combatreport JS.
     *
     * @param array<int, array<string, mixed>> $fleets
     * @param array<int, BattleResultRound> $rounds
     * @param bool $isAttacker
     * @return array<int, array<string, mixed>>
     */
    private function buildPerFleetRounds(array $fleets, array $rounds, bool $isAttacker): array
    {
        $startShips = [];
        foreach ($fleets as $fleet) {
            $fleetShips = [];
            foreach ($fleet['units_start_by_id'] as $unitId => $amount) {
                $fleetShips[(string) $unitId] = $amount;
            }
            $startShips[$fleet['fleet_key']] = $fleetShips;
        }

        $resultRounds = [
            [
                'lossesInThisRound' => null,
                'statistic' => ['hits' => 0, 'absorbedDamage' => 0, 'fullStrength' => 0],
                'losses' => null,
                'ships' => $startShips,
            ],
        ];

        $fleetCount = count($fleets);
        $roundCount = count($rounds);
        $prevCumulativeLosses = [];
        foreach ($fleets as $fleet) {
            $prevCumulativeLosses[$fleet['fleet_key']] = [];
        }

        // Precompute starting totals per unit ID across fleets on this side for proportional intermediate split
        $totalStartById = [];
        foreach ($fleets as $fleet) {
            foreach ($fleet['units_start_by_id'] as $unitId => $amount) {
                $totalStartById[$unitId] = ($totalStartById[$unitId] ?? 0) + $amount;
            }
        }

        foreach ($rounds as $roundIdx => $round) {
            $isLastRound = ($roundIdx === $roundCount - 1);
            $roundShipsCol = $isAttacker ? $round->attackerShips : $round->defenderShips;
            $roundLossesCol = $isAttacker ? $round->attackerLosses : $round->defenderLosses;
            $roundLossesInRoundCol = $isAttacker ? $round->attackerLossesInRound : $round->defenderLossesInRound;

            $roundShipsById = [];
            foreach ($roundShipsCol->units as $unit) {
                $roundShipsById[$unit->unitObject->id] = $unit->amount;
            }
            $roundLossesById = [];
            foreach ($roundLossesCol->units as $unit) {
                $roundLossesById[$unit->unitObject->id] = $unit->amount;
            }
            $roundLossesInRoundById = [];
            foreach ($roundLossesInRoundCol->units as $unit) {
                $roundLossesInRoundById[$unit->unitObject->id] = $unit->amount;
            }

            $shipsPerFleet = [];
            $lossesPerFleet = [];
            $lossesInRoundPerFleet = [];

            if ($fleetCount === 1) {
                $fleetKey = $fleets[0]['fleet_key'];
                $shipsPerFleet[$fleetKey] = [];
                foreach ($roundShipsById as $unitId => $amount) {
                    $shipsPerFleet[$fleetKey][(string) $unitId] = $amount;
                }
                $lossesPerFleet[$fleetKey] = [];
                foreach ($roundLossesById as $unitId => $amount) {
                    $lossesPerFleet[$fleetKey][(string) $unitId] = (string) $amount;
                }
                $lossesInRoundPerFleet[$fleetKey] = [];
                foreach ($roundLossesInRoundById as $unitId => $amount) {
                    $lossesInRoundPerFleet[$fleetKey][(string) $unitId] = (string) $amount;
                }
            } else {
                foreach ($fleets as $fleet) {
                    $fleetKey = $fleet['fleet_key'];
                    $shipsPerFleet[$fleetKey] = [];
                    $lossesPerFleet[$fleetKey] = [];
                    $lossesInRoundPerFleet[$fleetKey] = [];

                    foreach ($fleet['units_start_by_id'] as $unitId => $startAmount) {
                        if ($isLastRound) {
                            $lostTotal = (int) ($fleet['units_lost_by_id'][$unitId] ?? 0);
                            $remaining = max(0, $startAmount - $lostTotal);
                            if (isset($fleet['units_result_by_id'][$unitId])) {
                                $remaining = (int) $fleet['units_result_by_id'][$unitId];
                                $lostTotal = max(0, $startAmount - $remaining);
                            }
                        } else {
                            $totalStart = max(1, (int) ($totalStartById[$unitId] ?? $startAmount));
                            $totalLostSoFar = (int) ($roundLossesById[$unitId] ?? 0);
                            $lostTotal = min($startAmount, (int) round($totalLostSoFar * ($startAmount / $totalStart)));
                            $remaining = max(0, $startAmount - $lostTotal);
                        }

                        $prevLost = (int) ($prevCumulativeLosses[$fleetKey][$unitId] ?? 0);
                        $lostInThisRound = max(0, $lostTotal - $prevLost);
                        $prevCumulativeLosses[$fleetKey][$unitId] = $lostTotal;

                        $shipsPerFleet[$fleetKey][(string) $unitId] = $remaining;
                        if ($lostTotal > 0) {
                            $lossesPerFleet[$fleetKey][(string) $unitId] = (string) $lostTotal;
                        }
                        if ($lostInThisRound > 0) {
                            $lossesInRoundPerFleet[$fleetKey][(string) $unitId] = (string) $lostInThisRound;
                        }
                    }
                }
            }

            $resultRounds[] = [
                'lossesInThisRound' => $lossesInRoundPerFleet,
                'statistic' => [
                    'hits' => (string) ($isAttacker ? $round->hitsAttacker : $round->hitsDefender),
                    'absorbedDamage' => (string) ($isAttacker ? $round->absorbedDamageAttacker : $round->absorbedDamageDefender),
                    'fullStrength' => (string) ($isAttacker ? $round->fullStrengthAttacker : $round->fullStrengthDefender),
                ],
                'losses' => $lossesPerFleet,
                'ships' => $shipsPerFleet,
            ];
        }

        return $resultRounds;
    }
}
