<?php

namespace Tests\Feature;

use Illuminate\Contracts\Container\BindingResolutionException;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\Log;
use Modules\Bots\Services\BotMoonService;
use Modules\Bots\Services\BotTurnService;
use OGame\Factories\PlanetServiceFactory;
use OGame\Models\BuildingQueue;
use OGame\Models\FleetMission;
use OGame\Models\Planet;
use OGame\Models\Planet\Coordinate;
use OGame\Models\Resources;
use OGame\Models\User;
use OGame\Services\ObjectService;
use OGame\Services\PlayerService;
use Tests\IsolatedAccountTestCase;

/**
 * Tests fonctionnels pour la gestion lunaire et les missions de destruction de lune par les bots.
 */
class BotMoonAndDestructionTest extends IsolatedAccountTestCase
{
    /**
     * Teste que le bot construit en priorité une base lunaire lorsque les cases sont limitées.
     *
     * @throws BindingResolutionException
     */
    public function testBotBuildsMoonBaseWhenFieldsAreLow(): void
    {
        $botMoonService = app(BotMoonService::class);
        $planetServiceFactory = app(PlanetServiceFactory::class);

        // Créer une lune pour la planète active
        $moon = $planetServiceFactory->createMoonForPlanet($this->planetService, 2000000, 20);

        /** @var PlayerService $player */
        $player = app(PlayerService::class);
        $player->load($this->currentUserId);

        // Donner des ressources à la lune
        $moon->addResources(new Resources(100000, 100000, 100000, 0));

        // Exécuter la gestion lunaire
        $botMoonService->processMoonInfrastructure($player, 'MINEUR');

        // Vérifier que la Base lunaire (lunar_base) a été mise en file de construction
        $moonBaseObj = ObjectService::getObjectByMachineName('lunar_base');
        $queueItem = BuildingQueue::where('planet_id', $moon->getPlanetId())
            ->where('object_id', $moonBaseObj->id)
            ->first();

        $this->assertNotNull($queueItem, 'La base lunaire doit être construite en priorité.');
    }

    /**
     * Teste que le bot développe les installations lunaires (robots, phalange) quand des cases sont disponibles.
     *
     * @throws BindingResolutionException
     */
    public function testBotBuildsRobotFactoryAndPhalanx(): void
    {
        $botMoonService = app(BotMoonService::class);
        $planetServiceFactory = app(PlanetServiceFactory::class);

        // Créer une lune
        $moon = $planetServiceFactory->createMoonForPlanet($this->planetService, 2000000, 20);

        /** @var PlayerService $player */
        $player = app(PlayerService::class);
        $player->load($this->currentUserId);

        // Donner un niveau de base lunaire pour avoir des cases libres
        $moonBaseObj = ObjectService::getObjectByMachineName('lunar_base');
        $moon->setObjectLevel($moonBaseObj->id, 3);
        $moon->addResources(new Resources(200000, 200000, 200000, 0));

        $botMoonService->processMoonInfrastructure($player, 'RAIDEUR');

        // Vérifier qu'un bâtiment (robot_factory ou sensor_phalanx) a été mis en file
        $queueItem = BuildingQueue::where('planet_id', $moon->getPlanetId())->first();
        $this->assertNotNull($queueItem, 'Une installation lunaire doit être mise en construction.');
    }

    /**
     * Teste qu'un bot raideur possédant une RIP déclenche une mission de destruction de lune vers une lune ennemie.
     *
     * @throws BindingResolutionException
     */
    public function testBotLaunchesMoonDestructionMissionWithDeathstar(): void
    {
        $botMoonService = app(BotMoonService::class);
        $planetServiceFactory = app(PlanetServiceFactory::class);

        $coords = $this->planetService->getPlanetCoordinates();
        $targetPos = $coords->position === 1 ? 2 : 1;

        $enemyUser = User::factory()->create([
            'username' => 'TargetEnemy_' . uniqid(),
            'is_bot' => false,
        ]);

        /** @var PlayerService $enemyPlayer */
        $enemyPlayer = app(PlayerService::class);
        $enemyPlayer->load($enemyUser->id);

        $enemyPlanet = $planetServiceFactory->createAdditionalPlanetForPlayer(
            $enemyPlayer,
            new Coordinate($coords->galaxy, $coords->system, $targetPos)
        );

        $planetServiceFactory->createMoonForPlanet($enemyPlanet, 2000000, 20);

        // Ajouter une RIP (deathstar) et du deutérium sur la planète du bot
        $this->planetAddUnit('deathstar', 2);
        $this->planetAddResources(new Resources(0, 0, 100000, 0));

        /** @var PlayerService $player */
        $player = app(PlayerService::class);
        $player->load($this->currentUserId);

        // Déclencher la destruction de lune
        $botMoonService->processMoonDestruction($player, 'RAIDEUR');

        // Vérifier la mission de destruction (Type 9)
        $destructionMission = FleetMission::where('user_id', $this->currentUserId)
            ->where('mission_type', 9)
            ->first();

        $this->assertNotNull($destructionMission, 'La mission de destruction de lune doit être lancée.');
        $this->assertGreaterThanOrEqual(1, $destructionMission->deathstar);
    }

    /**
     * Teste l'intégration complète du cycle lunaire dans BotTurnService.
     *
     * @throws BindingResolutionException
     */
    public function testBotTurnExecutesMoonManagement(): void
    {
        $botTurnService = app(BotTurnService::class);
        $planetServiceFactory = app(PlanetServiceFactory::class);

        $botUser = User::find($this->currentUserId);
        $this->assertNotNull($botUser);
        $botUser->is_bot = true;
        $botUser->save();

        // Créer une lune avec ressources
        $moon = $planetServiceFactory->createMoonForPlanet($this->planetService, 2000000, 20);
        $moon->addResources(new Resources(100000, 100000, 100000, 0));

        // Exécuter le tour complet
        $botTurnService->processBotTurn($this->currentUserId, null, true);

        // Vérifier qu'une construction a été lancée sur la lune
        $queueItem = BuildingQueue::where('planet_id', $moon->getPlanetId())->first();
        $this->assertNotNull($queueItem, 'Le tour de bot doit gérer et développer la lune.');
    }

    /**
     * Vérifie qu'une lune possédant Usine de robots niv.4 sans Base lunaire construit la Base lunaire sans lancer BOT_MOON_BUILD_ERROR.
     */
    public function testBotBuildsLunarBaseInsteadOfThrowingRequirementsErrorWhenMoonHasRobotsWithoutLunarBase(): void
    {
        $botMoonService = app(BotMoonService::class);
        $planetServiceFactory = app(PlanetServiceFactory::class);

        $moon = $planetServiceFactory->createMoonForPlanet($this->planetService, 2000000, 20);
        $robotObj = ObjectService::getObjectByMachineName('robot_factory');
        Planet::where('id', $moon->getPlanetId())->update(['field_max' => 6]);
        $moon = $planetServiceFactory->make($moon->getPlanetId(), true);
        $this->assertNotNull($moon);
        $moon->setObjectLevel($robotObj->id, 4);
        $moon->addResources(new Resources(200000, 200000, 200000, 0));

        $moonErrors = [];
        Log::listen(function (MessageLogged $event) use (&$moonErrors): void {
            if (str_contains($event->message, 'BOT_MOON_BUILD_ERROR')) {
                $moonErrors[] = $event->message;
            }
        });

        /** @var PlayerService $player */
        $player = app(PlayerService::class);
        $player->load($this->currentUserId);

        $botMoonService->processMoonInfrastructure($player, 'RAIDEUR');

        $this->assertSame([], $moonErrors);

        $moonBaseObj = ObjectService::getObjectByMachineName('lunar_base');
        $queueItem = BuildingQueue::where('planet_id', $moon->getPlanetId())
            ->where('object_id', $moonBaseObj->id)
            ->first();
        $this->assertNotNull($queueItem, 'La Base lunaire doit être choisie avant la Phalange lorsque lunar_base == 0.');
    }
}
