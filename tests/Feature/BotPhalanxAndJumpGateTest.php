<?php

namespace Tests\Feature;

use Illuminate\Contracts\Container\BindingResolutionException;
use Modules\Bots\Services\BotMoonService;
use OGame\Factories\PlanetServiceFactory;
use OGame\GameObjects\Models\Units\UnitCollection;
use OGame\Models\Enums\PlanetType;
use OGame\Models\FleetMission;
use OGame\Models\Planet\Coordinate;
use OGame\Models\Resources;
use OGame\Models\User;
use OGame\Services\FleetMissionService;
use OGame\Services\JumpGateService;
use OGame\Services\ObjectService;
use OGame\Services\PlayerService;
use Tests\IsolatedAccountTestCase;

/**
 * Tests fonctionnels pour la gestion avancée de la Phalange de capteurs
 * et le transfert par Porte de saut spatial pour les bots.
 */
class BotPhalanxAndJumpGateTest extends IsolatedAccountTestCase
{
    /**
     * Teste que le bot transfère des vaisseaux d'une lune secondaire vers sa lune principale via la porte de saut spatial.
     *
     * @throws BindingResolutionException
     */
    public function testBotTransfersShipsViaJumpGate(): void
    {
        $botMoonService = app(BotMoonService::class);
        $jumpGateService = app(JumpGateService::class);
        $planetServiceFactory = app(PlanetServiceFactory::class);

        // 1. Créer une première lune (Moon A - Principale avec Chantier élevé)
        $moonA = $planetServiceFactory->createMoonForPlanet($this->planetService, 2000000, 20);
        $jumpGateObj = ObjectService::getObjectByMachineName('jump_gate');
        $shipyardObj = ObjectService::getObjectByMachineName('shipyard');
        $moonA->setObjectLevel($jumpGateObj->id, 1);
        $moonA->setObjectLevel($shipyardObj->id, 5);

        // 2. Créer une deuxième colonie avec lune (Moon B - Secondaire avec des vaisseaux)
        $coordsA = $this->planetService->getPlanetCoordinates();
        $targetPos = $coordsA->position === 1 ? 2 : 1;

        /** @var PlayerService $player */
        $player = app(PlayerService::class);
        $player->load($this->currentUserId);

        $colony = $planetServiceFactory->createAdditionalPlanetForPlayer(
            $player,
            new Coordinate($coordsA->galaxy, $coordsA->system, $targetPos)
        );
        $moonB = $planetServiceFactory->createMoonForPlanet($colony, 2000000, 20);
        $moonB->setObjectLevel($jumpGateObj->id, 1);
        $moonB->setObjectLevel($shipyardObj->id, 1);

        // Ajouter des vaisseaux sur la lune B
        $moonB->addUnit('cruiser', 10, false);
        $moonB->addUnit('battle_ship', 5, false);
        $moonB->save();

        $this->assertEquals(10, $moonB->getObjectAmount('cruiser'));
        $this->assertEquals(5, $moonB->getObjectAmount('battle_ship'));
        $this->assertEquals(0, $moonA->getObjectAmount('cruiser'));
        $this->assertEquals(0, $moonA->getObjectAmount('battle_ship'));

        // Recharger le player pour voir toutes les lunes
        $player->load($this->currentUserId);

        // Exécuter le rapatriement par Porte de saut
        $botMoonService->processBotJumpGateTransfers($player, 'RAIDEUR');

        // Recharger les lunes
        $moonA->reloadPlanet();
        $moonB->reloadPlanet();

        // Vérifier que les vaisseaux ont bien été transférés sur la lune principale
        $this->assertEquals(10, $moonA->getObjectAmount('cruiser'), 'Les croiseurs doivent avoir sauté vers la lune principale.');
        $this->assertEquals(5, $moonA->getObjectAmount('battle_ship'), 'Les vaisseaux de bataille doivent avoir sauté vers la lune principale.');
        $this->assertEquals(0, $moonB->getObjectAmount('cruiser'), 'La lune secondaire ne doit plus avoir les croiseurs transférés.');
        $this->assertEquals(0, $moonB->getObjectAmount('battle_ship'), 'La lune secondaire ne doit plus avoir les vaisseaux de bataille.');

        // Vérifier que les deux lunes sont en cooldown
        $this->assertTrue($jumpGateService->isOnCooldown($moonA), 'La lune principale doit être en cooldown.');
        $this->assertTrue($jumpGateService->isOnCooldown($moonB), 'La lune secondaire doit être en cooldown.');
    }

    /**
     * Teste que le bot scanne une planète ennemie avec la phalange de capteurs et déduit 5000 deutérium.
     *
     * @throws BindingResolutionException
     */
    public function testBotScansEnemyPlanetWithPhalanx(): void
    {
        $botMoonService = app(BotMoonService::class);
        $planetServiceFactory = app(PlanetServiceFactory::class);

        // Créer une lune pour le bot avec une phalange niveau 3 (portée = 3^2 - 1 = 8 systèmes)
        $moon = $planetServiceFactory->createMoonForPlanet($this->planetService, 2000000, 20);
        $phalanxObj = ObjectService::getObjectByMachineName('sensor_phalanx');
        $moon->setObjectLevel($phalanxObj->id, 3);
        $moon->addResources(new Resources(0, 0, 5000, 0)); // 5k deut (permet 1 scan de 5k)

        /** @var PlayerService $player */
        $player = app(PlayerService::class);
        $player->load($this->currentUserId);

        // Créer un joueur ennemi avec une planète dans le même système
        $enemyUser = User::factory()->create([
            'username' => 'TargetEnemyPhalanx_' . uniqid(),
            'is_bot' => false,
        ]);

        /** @var PlayerService $enemyPlayer */
        $enemyPlayer = app(PlayerService::class);
        $enemyPlayer->load($enemyUser->id);

        $coords = $this->planetService->getPlanetCoordinates();
        $targetPos = $coords->position === 1 ? 2 : 1;
        $enemyPlanet = $planetServiceFactory->createAdditionalPlanetForPlayer(
            $enemyPlayer,
            new Coordinate($coords->galaxy, $coords->system, $targetPos)
        );

        $initialDeut = $moon->deuterium()->get();
        $this->assertEquals(5000, $initialDeut);

        // Exécuter le scan de phalange
        $botMoonService->processBotPhalanxScans($player, 'RAIDEUR');

        $moon->reloadPlanet();
        $finalDeut = $moon->deuterium()->get();

        // 1 scan a été réalisé (5000 deut déduits)
        $this->assertEquals(5000, $initialDeut - $finalDeut, '5000 deutérium doivent être consommés par le scan de phalange.');
        $this->assertEquals(0, $finalDeut, 'Le deutérium restant sur la lune doit être 0.');
    }

    /**
     * Teste que la détection d'une flotte ennemie chargée via phalange déclenche une opportunité d'attaque par le bot.
     *
     * @throws BindingResolutionException
     */
    public function testBotLaunchesOpportunityAttackUponPhalanxDetection(): void
    {
        $botMoonService = app(BotMoonService::class);
        $planetServiceFactory = app(PlanetServiceFactory::class);
        $fleetMissionService = app(FleetMissionService::class);

        // 1. Lune du bot avec phalange
        $moon = $planetServiceFactory->createMoonForPlanet($this->planetService, 2000000, 20);
        $phalanxObj = ObjectService::getObjectByMachineName('sensor_phalanx');
        $moon->setObjectLevel($phalanxObj->id, 3);
        $moon->addResources(new Resources(0, 0, 10000, 0));

        /** @var PlayerService $player */
        $player = app(PlayerService::class);
        $player->load($this->currentUserId);

        // 2. Équiper la planète du bot avec une flotte d'attaque et des ressources pour le vol
        $this->planetAddUnit('battle_ship', 5);
        $this->planetAddUnit('cruiser', 5);
        $this->planetAddUnit('large_cargo', 10);
        $this->planetAddResources(new Resources(100000, 100000, 100000, 0));

        // 3. Créer un ennemi et sa planète
        $enemyUser = User::factory()->create([
            'username' => 'LoadedEnemy_' . uniqid(),
            'is_bot' => false,
        ]);
        /** @var PlayerService $enemyPlayer */
        $enemyPlayer = app(PlayerService::class);
        $enemyPlayer->load($enemyUser->id);

        $coords = $this->planetService->getPlanetCoordinates();
        $targetPos = $coords->position === 1 ? 2 : 1;
        $enemyPlanet = $planetServiceFactory->createAdditionalPlanetForPlayer(
            $enemyPlayer,
            new Coordinate($coords->galaxy, $coords->system, $targetPos)
        );

        // 4. Créer une mission entrante vers la planète ennemie avec des ressources
        $this->planetAddUnit('large_cargo', 10);
        $enemyUnits = new UnitCollection();
        $enemyUnits->addUnit(ObjectService::getUnitObjectByMachineName('large_cargo'), 10);

        $fleetMissionService->createNewFromPlanet(
            planet: $this->planetService,
            targetCoordinate: $enemyPlanet->getPlanetCoordinates(),
            targetType: PlanetType::Planet,
            missionType: 3, // Transport
            units: $enemyUnits,
            resources: new Resources(50000, 50000, 50000, 0),
            speedPercent: 10.0,
            holdingHours: 0,
            parent_id: 0,
            retreatAfterDefenderRetreat: false
        );

        // 5. Exécuter le scan de phalange du bot
        $botMoonService->processBotPhalanxScans($player, 'RAIDEUR');

        // 6. Vérifier qu'une mission d'attaque (Mission 1) a été lancée par le bot vers la planète cible
        $attackMission = FleetMission::where('user_id', $this->currentUserId)
            ->where('mission_type', 1)
            ->where('galaxy_to', $enemyPlanet->getPlanetCoordinates()->galaxy)
            ->where('system_to', $enemyPlanet->getPlanetCoordinates()->system)
            ->where('position_to', $enemyPlanet->getPlanetCoordinates()->position)
            ->first();

        $this->assertNotNull($attackMission, 'Le bot doit lancer une attaque opportuniste suite à la détection via phalange.');
        $this->assertGreaterThan(0, $attackMission->battle_ship);
    }
}
