<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Date;
use Modules\Bots\Services\BotAcsService;
use Modules\Bots\Services\BotTurnService;
use OGame\Models\Alliance;
use OGame\Models\AllianceMember;
use OGame\Models\Enums\PlanetType;
use OGame\Models\EspionageReport;
use OGame\Models\FleetMission;
use OGame\Models\FleetUnion;
use OGame\Models\Message;
use OGame\Models\Resources;
use OGame\Models\User;
use OGame\Services\PlayerService;
use Tests\IsolatedAccountTestCase;

/**
 * Feature tests for BotAcsService — attaques groupées ACS entre bots d'alliance.
 */
class BotAcsAttackTest extends IsolatedAccountTestCase
{
    /**
     * Alliance partagée entre les bots pour les tests.
     */
    private Alliance $sharedAlliance;

    protected function setUp(): void
    {
        parent::setUp();

        Cache::lock('bot_run_execution_lock', 60)->forceRelease();
        Cache::lock("bot_turn_{$this->currentUserId}", 120)->forceRelease();

        // Marquer le compte de test comme bot
        User::where('id', $this->currentUserId)->update(['is_bot' => true]);

        // Créer une alliance partagée pour les tests
        $this->sharedAlliance = Alliance::create([
            'alliance_tag' => 'TSACS',
            'alliance_name' => 'Test ACS Alliance',
            'founder_user_id' => $this->currentUserId,
        ]);

        // Ajouter le bot courant à l'alliance
        AllianceMember::create([
            'alliance_id' => $this->sharedAlliance->id,
            'user_id' => $this->currentUserId,
            'rank_id' => null,
            'joined_at' => now(),
        ]);

        User::where('id', $this->currentUserId)->update([
            'alliance_id' => $this->sharedAlliance->id,
        ]);
    }

    protected function tearDown(): void
    {
        Cache::lock('bot_run_execution_lock', 60)->forceRelease();
        Cache::lock("bot_turn_{$this->currentUserId}", 120)->forceRelease();

        parent::tearDown();
    }

    /**
     * Helper : crée un rapport d'espionnage simulé pour une planète cible.
     *
     * @param int $metal
     * @param int $crystal
     * @param int $deut
     * @param int $defenseUnits Nombre total de défenses/vaisseaux ennemis
     * @return array{report: EspionageReport, galaxy: int, system: int, position: int}
     */
    private function createEspionageReport(
        int $metal,
        int $crystal,
        int $deut,
        int $defenseUnits = 0,
    ): array {
        $foreignPlanet = $this->createForeignPlanet();
        $coords = $foreignPlanet->getPlanetCoordinates();

        $report = new EspionageReport();
        $report->planet_galaxy = $coords->galaxy;
        $report->planet_system = $coords->system;
        $report->planet_position = $coords->position;
        $report->planet_type = PlanetType::Planet->value;
        $report->planet_user_id = $foreignPlanet->getPlayer()?->getId() ?? 0;
        $report->player_info = [
            'player_id' => (string)($foreignPlanet->getPlayer()?->getId() ?? 0),
            'player_name' => 'TargetEnemy',
        ];
        $report->resources = ['metal' => $metal, 'crystal' => $crystal, 'deuterium' => $deut];
        $report->ships = $defenseUnits > 0 ? ['light_fighter' => $defenseUnits] : [];
        $report->defense = [];
        $report->buildings = [];
        $report->research = [];
        $report->save();

        // Lier le rapport au bot via Message
        $message = new Message();
        $message->user_id = $this->currentUserId;
        $message->key = 'espionage_report';
        $message->espionage_report_id = $report->id;
        $message->created_at = Date::now();
        $message->save();

        return [
            'report' => $report,
            'galaxy' => $coords->galaxy,
            'system' => $coords->system,
            'position' => $coords->position,
        ];
    }

    /**
     * Test : findAcsTarget retourne null si aucun rapport d'espionnage n'existe.
     */
    public function testFindAcsTargetReturnsNullWithNoReports(): void
    {
        /** @var PlayerService $playerService */
        $playerService = app(PlayerService::class);
        $playerService->load($this->currentUserId);

        $botAcsService = app(BotAcsService::class);
        $result = $botAcsService->findAcsTarget($playerService, $this->planetService);

        $this->assertNull($result, 'findAcsTarget should return null when no espionage reports exist.');
    }

    /**
     * Test : findAcsTarget ignore les cibles non défendues (traitées en raid solo).
     */
    public function testFindAcsTargetIgnoresUndefendedTargets(): void
    {
        // Cible avec beaucoup de ressources mais SANS défenses
        $this->createEspionageReport(metal: 500000, crystal: 300000, deut: 100000, defenseUnits: 0);

        /** @var PlayerService $playerService */
        $playerService = app(PlayerService::class);
        $playerService->load($this->currentUserId);

        $botAcsService = app(BotAcsService::class);
        $result = $botAcsService->findAcsTarget($playerService, $this->planetService);

        $this->assertNull($result, 'findAcsTarget should ignore undefended targets (handled by solo raid).');
    }

    /**
     * Test : findAcsTarget ignore les cibles avec trop peu de ressources.
     */
    public function testFindAcsTargetIgnoresLowValueTargets(): void
    {
        // Cible défendue mais avec trop peu de ressources (butin < 50 000)
        $this->createEspionageReport(metal: 10000, crystal: 5000, deut: 0, defenseUnits: 100);

        /** @var PlayerService $playerService */
        $playerService = app(PlayerService::class);
        $playerService->load($this->currentUserId);

        $botAcsService = app(BotAcsService::class);
        $result = $botAcsService->findAcsTarget($playerService, $this->planetService);

        $this->assertNull($result, 'findAcsTarget should ignore targets with insufficient loot.');
    }

    /**
     * Test : findAcsTarget retourne une cible défendue et riche.
     */
    public function testFindAcsTargetReturnsDefendedRichTarget(): void
    {
        // Cible bien défendue et riche
        $targetInfo = $this->createEspionageReport(metal: 500000, crystal: 300000, deut: 100000, defenseUnits: 200);

        /** @var PlayerService $playerService */
        $playerService = app(PlayerService::class);
        $playerService->load($this->currentUserId);

        $botAcsService = app(BotAcsService::class);
        $result = $botAcsService->findAcsTarget($playerService, $this->planetService);

        $this->assertNotNull($result, 'findAcsTarget should find a defended, resource-rich target.');
        $this->assertEquals($targetInfo['galaxy'], $result['coordinate']->galaxy);
        $this->assertEquals($targetInfo['system'], $result['coordinate']->system);
        $this->assertEquals($targetInfo['position'], $result['coordinate']->position);
        $this->assertGreaterThanOrEqual(50000, $result['total_loot']);
        $this->assertGreaterThanOrEqual(200, $result['total_defense']);
    }

    /**
     * Test : coordinateAcsAttacks ne fait rien si le profil n'est pas RAIDEUR.
     */
    public function testCoordinateAcsAttacksDoesNothingForNonRaiderProfile(): void
    {
        $this->createEspionageReport(metal: 500000, crystal: 300000, deut: 100000, defenseUnits: 200);
        $this->planetAddUnit('battle_ship', 10);
        $this->planetAddUnit('large_cargo', 5);
        $this->planetAddResources(new Resources(0, 0, 100000, 0));

        /** @var PlayerService $playerService */
        $playerService = app(PlayerService::class);
        $playerService->load($this->currentUserId);

        $botAcsService = app(BotAcsService::class);

        // Profil MINEUR : pas d'ACS
        $botAcsService->coordinateAcsAttacks($playerService, BotTurnService::PROFILE_MINER);

        $missionCount = FleetMission::where('user_id', $this->currentUserId)->count();
        $this->assertEquals(0, $missionCount, 'MINER profile should not launch ACS attacks.');
    }

    /**
     * Test : coordinateAcsAttacks crée une union ACS et une mission d'attaque pour un RAIDEUR.
     */
    public function testCoordinateAcsAttacksCreatesUnionForRaider(): void
    {
        $targetInfo = $this->createEspionageReport(metal: 600000, crystal: 400000, deut: 150000, defenseUnits: 200);

        // Équiper le bot de vaisseaux de combat et de deutérium
        $this->planetAddUnit('battle_ship', 10);
        $this->planetAddUnit('large_cargo', 5);
        $this->planetAddResources(new Resources(0, 0, 200000, 0));

        /** @var PlayerService $playerService */
        $playerService = app(PlayerService::class);
        $playerService->load($this->currentUserId);

        $botAcsService = app(BotAcsService::class);
        $botAcsService->coordinateAcsAttacks($playerService, BotTurnService::PROFILE_RAIDER);

        // Une mission ACS Attack (type 2) doit avoir été créée
        $mission = FleetMission::where('user_id', $this->currentUserId)
            ->where('mission_type', 2) // ACS Attack
            ->where('galaxy_to', $targetInfo['galaxy'])
            ->where('system_to', $targetInfo['system'])
            ->where('position_to', $targetInfo['position'])
            ->first();

        $this->assertNotNull($mission, 'An ACS Attack mission (type 2) should have been created.');

        // Une FleetUnion doit exister pour cette mission
        $this->assertNotNull($mission->union_id, 'The mission should be linked to a FleetUnion.');
        $union = FleetUnion::find($mission->union_id);
        $this->assertNotNull($union, 'A FleetUnion should have been created.');
        $this->assertEquals($targetInfo['galaxy'], $union->galaxy_to);
    }

    /**
     * Test : tryJoinUnion permet à un bot allié de rejoindre une union existante.
     */
    public function testAllyBotCanJoinExistingUnion(): void
    {
        $targetInfo = $this->createEspionageReport(metal: 600000, crystal: 400000, deut: 150000, defenseUnits: 200);

        // Bot initiateur (utilisateur courant) avec des vaisseaux
        $this->planetAddUnit('battle_ship', 10);
        $this->planetAddUnit('large_cargo', 5);
        $this->planetAddResources(new Resources(0, 0, 200000, 0));

        /** @var PlayerService $initiatorService */
        $initiatorService = app(PlayerService::class);
        $initiatorService->load($this->currentUserId);

        // Créer l'union ACS
        $botAcsService = app(BotAcsService::class);
        $botAcsService->coordinateAcsAttacks($initiatorService, BotTurnService::PROFILE_RAIDER);

        $initiatorMission = FleetMission::where('user_id', $this->currentUserId)
            ->where('mission_type', 2)
            ->first();

        $this->assertNotNull($initiatorMission, 'Initiator ACS mission must exist.');

        // Créer un bot allié dans la même alliance
        $allyUser = User::withoutEvents(fn (): User => User::factory()->create([
            'username' => 'AllyBot_' . rand(1000, 9999),
            'is_bot' => true,
            'alliance_id' => $this->sharedAlliance->id,
        ]));
        AllianceMember::create([
            'alliance_id' => $this->sharedAlliance->id,
            'user_id' => $allyUser->id,
            'rank_id' => null,
            'joined_at' => now(),
        ]);

        resolve(\OGame\Services\InitialUserDataService::class)->createFor($allyUser);

        /** @var PlayerService $allyService */
        $allyService = app(PlayerService::class);
        $allyService->load($allyUser->id);

        // Équiper le bot allié
        $allyPlanet = $allyService->planets->current();
        $allyPlanet->addUnit('battle_ship', 5);
        $allyPlanet->addResources(new Resources(0, 0, 100000, 0));
        $allyPlanet->reloadPlanet();

        /** @var FleetUnion $union */
        $union = FleetUnion::find($initiatorMission->union_id);

        // Le bot allié rejoint l'union
        $botAcsService->tryJoinUnion($allyService, $union);

        // Une mission ACS Attack doit exister pour le bot allié
        $allyMission = FleetMission::where('user_id', $allyUser->id)
            ->where('mission_type', 2)
            ->where('union_id', $union->id)
            ->first();

        $this->assertNotNull($allyMission, 'Allied bot should have joined the ACS union with a mission type 2.');
    }

    /**
     * Test : tryJoinUnion échoue pour un bot qui n'est pas allié du créateur.
     */
    public function testNonAllyBotCannotJoinUnion(): void
    {
        $targetInfo = $this->createEspionageReport(metal: 600000, crystal: 400000, deut: 150000, defenseUnits: 200);

        $this->planetAddUnit('battle_ship', 10);
        $this->planetAddUnit('large_cargo', 5);
        $this->planetAddResources(new Resources(0, 0, 200000, 0));

        /** @var PlayerService $initiatorService */
        $initiatorService = app(PlayerService::class);
        $initiatorService->load($this->currentUserId);

        $botAcsService = app(BotAcsService::class);
        $botAcsService->coordinateAcsAttacks($initiatorService, BotTurnService::PROFILE_RAIDER);

        $initiatorMission = FleetMission::where('user_id', $this->currentUserId)
            ->where('mission_type', 2)
            ->first();

        $this->assertNotNull($initiatorMission, 'Initiator ACS mission must exist.');

        // Créer un bot SANS alliance (non allié)
        $strangerUser = User::withoutEvents(fn (): User => User::factory()->create([
            'username' => 'StrangerBot_' . rand(1000, 9999),
            'is_bot' => true,
            'alliance_id' => null, // Pas d'alliance
        ]));

        resolve(\OGame\Services\InitialUserDataService::class)->createFor($strangerUser);

        /** @var PlayerService $strangerService */
        $strangerService = app(PlayerService::class);
        $strangerService->load($strangerUser->id);

        $strangerPlanet = $strangerService->planets->current();
        $strangerPlanet->addUnit('battle_ship', 5);
        $strangerPlanet->addResources(new Resources(0, 0, 100000, 0));
        $strangerPlanet->reloadPlanet();

        /** @var FleetUnion $union */
        $union = FleetUnion::find($initiatorMission->union_id);

        // Le bot étranger tente de rejoindre — doit échouer silencieusement (exception catchée)
        $botAcsService->tryJoinUnion($strangerService, $union);

        $strangerMission = FleetMission::where('user_id', $strangerUser->id)
            ->where('union_id', $union->id)
            ->first();

        $this->assertNull($strangerMission, 'Non-ally bot should not be able to join the ACS union.');
    }

    /**
     * Test : un raider avec 1 seul heavy_fighter ne doit pas initier une attaque ACS suicide contre un bunker.
     */
    public function testCoordinateAcsAttacksSkipsSingleHeavyFighterSuicideAgainstBunker(): void
    {
        $this->createEspionageReport(metal: 600000, crystal: 400000, deut: 150000, defenseUnits: 2000);

        $this->planetAddUnit('heavy_fighter', 1);
        $this->planetAddResources(new Resources(0, 0, 200000, 0));

        /** @var PlayerService $initiatorService */
        $initiatorService = app(PlayerService::class);
        $initiatorService->load($this->currentUserId);

        $unionsBefore = FleetUnion::count();
        $botAcsService = app(BotAcsService::class);
        $botAcsService->coordinateAcsAttacks($initiatorService, BotTurnService::PROFILE_RAIDER);

        $this->assertSame(0, FleetMission::where('user_id', $this->currentUserId)->count());
        $this->assertSame($unionsBefore, FleetUnion::count());
    }
}
