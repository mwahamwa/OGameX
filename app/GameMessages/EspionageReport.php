<?php

namespace OGame\GameMessages;

use OGame\Enums\AllianceClass;
use OGame\Enums\CharacterClass;
use OGame\GameMessages\Abstracts\GameMessage;
use OGame\Models\Alliance;
use OGame\Models\Enums\PlanetType;
use OGame\Models\Planet\Coordinate;
use OGame\Models\Resources;
use OGame\Services\HonorPointsService;
use OGame\Services\ObjectService;
use OGame\ViewModels\UnitViewModel;
use Throwable;

class EspionageReport extends GameMessage
{
    /**
     * @var \OGame\Models\EspionageReport|null The espionage report model from database.
     */
    private \OGame\Models\EspionageReport|null $espionageReportModel = null;

    protected function initialize(): void
    {
        $this->key = 'espionage_report';
        $this->params = [];
        $this->tab = 'fleets';
        $this->subtab = 'espionage';
    }

    /**
     * Load espionage report model from database. If already loaded, return the cached model.
     *
     * @return \OGame\Models\EspionageReport
     */
    private function loadEspionageReportModel(): \OGame\Models\EspionageReport
    {
        if ($this->espionageReportModel !== null) {
            // Already loaded.
            return $this->espionageReportModel;
        }

        // Load espionage report model from database associated with the message.
        $espionageReport = \OGame\Models\EspionageReport::where('id', $this->message->espionage_report_id)->first();
        if ($espionageReport === null) {
            // If espionage report is not found, we use an empty model. This is for testing purposes.
            $this->espionageReportModel = new \OGame\Models\EspionageReport();
        } else {
            $this->espionageReportModel = $espionageReport;
        }

        return $this->espionageReportModel;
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
        $espionageReportModel = $this->loadEspionageReportModel();

        // Load the planet name from the references table and return the subject filled with the planet name.
        $coordinate = new Coordinate($espionageReportModel->planet_galaxy, $espionageReportModel->planet_system, $espionageReportModel->planet_position);
        $planet = $this->planetServiceFactory->makeForCoordinate($coordinate, true, PlanetType::from($espionageReportModel->planet_type));
        if ($planet) {
            $subject = __('Espionage report from :planet', ['planet' => '[planet]' . $planet->getPlanetId() . '[/planet]']);
        } else {
            $subject = __('Espionage report from :planet', ['planet' => '[coordinates]' . $coordinate->asString() . '[/coordinates]']);
        }

        return $this->replacePlaceholders($subject);
    }

    /**
     * @inheritdoc
     */
    public function getBody(): string
    {
        $espionageReportModel = $this->loadEspionageReportModel();

        // Load planet by coordinate.
        $coordinate = new Coordinate($espionageReportModel->planet_galaxy, $espionageReportModel->planet_system, $espionageReportModel->planet_position);
        $planet = $this->planetServiceFactory->makeForCoordinate($coordinate, true, PlanetType::from($espionageReportModel->planet_type));

        if ($planet === null) {
            return __('Planet has been deleted and espionage report is no longer available.');
        }

        $params = $this->getEspionageReportParams();
        return view('ingame.messages.templates.espionage_report', $params)->render();
    }

    /**
     * @inheritdoc
     */
    public function getBodyFull(): string
    {
        $espionageReportModel = $this->loadEspionageReportModel();

        // Load planet by coordinate.
        $coordinate = new Coordinate($espionageReportModel->planet_galaxy, $espionageReportModel->planet_system, $espionageReportModel->planet_position);
        $planet = $this->planetServiceFactory->makeForCoordinate($coordinate, true, PlanetType::from($espionageReportModel->planet_type));

        if ($planet === null) {
            return __('Planet has been deleted and espionage report is no longer available.');
        }

        $params = $this->getEspionageReportParams();
        return view('ingame.messages.templates.espionage_report_full', $params)->render();
    }

    /**
     * @inheritdoc
     */
    public function getFooterDetails(): string
    {
        $espionageReportModel = $this->loadEspionageReportModel();
        $links = [];
        if ($espionageReportModel->id && $espionageReportModel->planet_galaxy && $espionageReportModel->planet_system && $espionageReportModel->planet_position) {
            $attackUrl = route('fleet.index', [
                'galaxy' => $espionageReportModel->planet_galaxy,
                'system' => $espionageReportModel->planet_system,
                'position' => $espionageReportModel->planet_position,
                'type' => $espionageReportModel->planet_type,
                'mission' => 1,
            ]);
            $links[] = '<a class="fleft txt_link msg_action_link" href="' . $attackUrl . '">' . __('t_ingame.messages.battle_attack') . '</a>';

            $simUrl = route('simulator.index', ['report_id' => $espionageReportModel->id]);
            $links[] = '<a class="fleft txt_link msg_action_link" href="' . $simUrl . '">' . __('t_ingame.simulator.simulate') . '</a>';
        }

        // Show more details link in the footer of the espionage report.
        $links[] = '<a class="fright txt_link msg_action_link overlay"
                   href="' . $this->getFullMessageUrl() . '"
                   data-overlay-title="' . __('t_ingame.more_details') . '">
                    ' . __('t_ingame.more_details') . '
                </a>';

        return implode(' ', $links);
    }

    /**
     * Get the espionage report params.
     *
     * @return array<string, mixed>
     */
    private function getEspionageReportParams(): array
    {
        // Sanity check to make sure the espionage report model is loaded.
        $espionageReportModel = $this->loadEspionageReportModel();

        // Load planet by coordinate.
        $coordinate = new Coordinate($espionageReportModel->planet_galaxy, $espionageReportModel->planet_system, $espionageReportModel->planet_position);
        $planet = $this->planetServiceFactory->makeForCoordinate($coordinate, true, PlanetType::from($espionageReportModel->planet_type));

        // If planet owner is the same as the player, we load the player by planet owner which is already loaded.
        $planetPlayer = $planet?->getPlayer();
        if ($planetPlayer !== null && $espionageReportModel->planet_user_id === $planetPlayer->getId()) {
            $player = $this->playerServiceFactory->make($planetPlayer->getId());
        } else {
            // It is theoretically possible that the original player has deleted their planet and another user has
            // colonized the same position of the original planet. In that case, we should load the player by user_id
            // from the espionage report.
            try {
                $player = $espionageReportModel->planet_user_id !== null
                    ? $this->playerServiceFactory->make($espionageReportModel->planet_user_id, true)
                    : null;
            } catch (Throwable) {
                $player = null;
            }
        }

        // Extract resources
        $resources = new Resources($espionageReportModel->resources['metal'] ?? 0, $espionageReportModel->resources['crystal'] ?? 0, $espionageReportModel->resources['deuterium'] ?? 0, $espionageReportModel->resources['energy'] ?? 0);

        // Extract debris if available.
        $debris = new Resources(0, 0, 0, 0);
        if ($espionageReportModel->debris !== null) {
            $debris = new Resources($espionageReportModel->debris['metal'] ?? 0, $espionageReportModel->debris['crystal'] ?? 0, $espionageReportModel->debris['deuterium'] ?? 0, 0);
        }

        // Extract ships and defense view models with total resource values
        $ships = [];
        $fleetValue = $this->populateUnitViewModels($espionageReportModel->ships, $ships);

        $defense = [];
        $defenseValue = $this->populateUnitViewModels($espionageReportModel->defense, $defense);

        // Extract buildings
        $buildings = [];
        if ($espionageReportModel->buildings !== null) {
            foreach ($espionageReportModel->buildings as $machine_name => $amount) {
                // Get object
                $unit = ObjectService::getObjectByMachineName($machine_name);

                $unitViewModel = new UnitViewModel();
                $unitViewModel->amount = $amount;
                $unitViewModel->object = $unit;

                $buildings[$unit->machine_name] = $unitViewModel;
            }
        }

        // Extract research
        $research = [];
        if ($espionageReportModel->research !== null) {
            foreach ($espionageReportModel->research as $machine_name => $amount) {
                // Get object
                $unit = ObjectService::getObjectByMachineName($machine_name);

                $unitViewModel = new UnitViewModel();
                $unitViewModel->amount = $amount;
                $unitViewModel->object = $unit;

                $research[$unit->machine_name] = $unitViewModel;
            }
        }

        $lootPercentage = 50;
        if (!empty($this->message->user_id) && $player !== null) {
            $viewerPlayer = $this->playerServiceFactory->make((int) $this->message->user_id);
            if ($viewerPlayer->getId() !== $player->getId()) {
                $lootPercentage = resolve(HonorPointsService::class)->getLootPercentage($viewerPlayer, $player);
            }
        }
        $lootRatio = $lootPercentage / 100;
        $lootMetal = (int) floor($resources->metal->get() * $lootRatio);
        $lootCrystal = (int) floor($resources->crystal->get() * $lootRatio);
        $lootDeuterium = (int) floor($resources->deuterium->get() * $lootRatio);
        $totalLoot = $lootMetal + $lootCrystal + $lootDeuterium;

        // Calculate needed cargos for calculated plunder (base capacities: Small Cargo = 5000, Large Cargo = 25000)
        $smallCargosNeeded = $totalLoot > 0 ? (int) ceil($totalLoot / 5000) : 0;
        $largeCargosNeeded = $totalLoot > 0 ? (int) ceil($totalLoot / 25000) : 0;

        $playerStatusClass = $player === null ? 'status_abbr_inactive' : match (true) {
            $player->isAdmin() => 'status_abbr_admin',
            $player->isBanned() => 'status_abbr_banned',
            $player->isInVacationMode() => 'status_abbr_vacation',
            $player->isLongInactive() => 'status_abbr_longinactive',
            $player->isInactive() => 'status_abbr_inactive',
            $player->isOutlaw() => 'status_abbr_outlaw',
            default => 'status_abbr_active',
        };

        // Resolve character class and alliance class for the spied player
        $characterClassName = null;
        $characterClassMachine = null;
        $userModel = $player?->getUser();
        if ($userModel !== null && $userModel->character_class !== null) {
            $charEnum = CharacterClass::tryFrom($userModel->character_class);
            if ($charEnum !== null) {
                $characterClassName = $charEnum->getName();
                $characterClassMachine = $charEnum->getMachineName();
            }
        }

        $allianceClassName = null;
        $allianceClassCss = null;
        if ($userModel !== null && $userModel->alliance_id !== null) {
            $alliance = Alliance::find($userModel->alliance_id);
            if ($alliance !== null && $alliance->alliance_class instanceof AllianceClass && $alliance->alliance_class !== AllianceClass::NONE) {
                $allianceClassName = $alliance->alliance_class->getName();
                $allianceClassCss = $alliance->alliance_class->getCssClass();
            }
        }

        $activityMinutes = $espionageReportModel->activity_minutes ?? ($planet !== null ? $planet->getMinutesSinceLastUpdate() : 999);
        $comments = is_array($this->message->params['comments'] ?? null)
            ? $this->message->params['comments']
            : (is_array($espionageReportModel->player_info['comments'] ?? null) ? $espionageReportModel->player_info['comments'] : []);

        return [
            'subject' => $this->getSubject(),
            'from' => $this->getFrom(),
            'playername' => $player !== null ? $player->getUsername() : ($espionageReportModel->player_info['player_name'] ?? __('Unknown')),
            'character_class_name' => $characterClassName,
            'character_class_machine' => $characterClassMachine,
            'alliance_class_name' => $allianceClassName,
            'alliance_class_css' => $allianceClassCss,
            'date' => $this->getDateFormatted(),
            'resources' => $resources,
            'debris' => $debris,
            'ships' => $ships,
            'defense' => $defense,
            'buildings' => $buildings,
            'research' => $research,
            'counter_espionage_chance' => $espionageReportModel->counter_espionage_chance ?? 0,
            'activity_minutes' => $activityMinutes,
            'galaxy' => $espionageReportModel->planet_galaxy,
            'system' => $espionageReportModel->planet_system,
            'position' => $espionageReportModel->planet_position,
            'planet_type' => $espionageReportModel->planet_type,
            'report_id' => $espionageReportModel->id,
            'message_id' => $this->message->id,
            'comments' => $comments,
            'loot' => $totalLoot,
            'loot_percentage' => $lootPercentage,
            'fleet_value' => $fleetValue,
            'defense_value' => $defenseValue,
            'player_status_class' => $playerStatusClass,
            'small_cargos_needed' => $smallCargosNeeded,
            'large_cargos_needed' => $largeCargosNeeded,
        ];
    }

    /**
     * Populate unit view models from machine-name counts and return total resource value.
     *
     * @param array<string, int>|null $unitCounts
     * @param array<string, UnitViewModel> $viewModels
     * @return int|null
     */
    private function populateUnitViewModels(array|null $unitCounts, array &$viewModels): int|null
    {
        if ($unitCounts === null) {
            return null;
        }

        $totalValue = 0;
        foreach ($unitCounts as $machineName => $amount) {
            $unit = ObjectService::getUnitObjectByMachineName($machineName);

            $unitViewModel = new UnitViewModel();
            $unitViewModel->amount = $amount;
            $unitViewModel->object = $unit;

            $viewModels[$unit->machine_name] = $unitViewModel;
            $unitCost = (int) ($unit->price->resources->metal->get() + $unit->price->resources->crystal->get() + $unit->price->resources->deuterium->get());
            $totalValue += ((int) $amount) * $unitCost;
        }

        return $totalValue;
    }
}
