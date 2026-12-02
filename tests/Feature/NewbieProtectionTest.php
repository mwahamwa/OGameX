<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Date;
use OGame\GameObjects\Models\Units\UnitCollection;
use OGame\Models\Enums\PlanetType;
use OGame\Models\Highscore;
use OGame\Models\Resources;
use OGame\Services\ObjectService;
use OGame\Services\PlayerService;
use OGame\Services\SettingsService;
use Tests\FleetDispatchTestCase;

class NewbieProtectionTest extends FleetDispatchTestCase
{
    protected int $missionType = 1;
    protected string $missionName = 'Attack';

    protected function setUp(): void
    {
        parent::setUp();
        $this->basicSetup();
    }

    protected function basicSetup(): void
    {
        $this->planetAddResources(new Resources(100000, 100000, 100000, 0));
        $this->planetAddUnit('cruiser', 10);
        $this->planetAddUnit('large_cargo', 50);
        $this->planetAddUnit('espionage_probe', 10);
        $this->playerSetResearchLevel('combustion_drive', 5);
        $this->playerSetResearchLevel('impulse_drive', 5);
        $this->playerSetResearchLevel('espionage_technology', 5);

        $settings = resolve(SettingsService::class);
        $settings->set('noob_protection_enabled', 1);
        $settings->set('noob_protection_points', 500000);
        $settings->set('noob_protection_factor_low', 5);
        $settings->set('noob_protection_factor_high', 10);
    }

    private function setPlayerScore(PlayerService $player, int $generalScore): void
    {
        Highscore::updateOrCreate(
            ['player_id' => $player->getId()],
            ['general' => $generalScore, 'economy' => $generalScore, 'research' => 0, 'military' => 0]
        );
        $player->clearScoreCache();
    }

    /**
     * Test the 1:5 ratio rule for players with under 50,000 points.
     */
    public function testNewbieRatioUnder50kPoints(): void
    {
        $strongPlayer = $this->planetService->getPlayer();
        $this->assertNotNull($strongPlayer);
        $this->setPlayerScore($strongPlayer, 30000);

        $weakPlanet = $this->createForeignPlanet();
        $weakPlayer = $weakPlanet->getPlayer();
        $this->assertNotNull($weakPlayer);

        // 5,000 points < (30,000 / 5 = 6,000) => weakPlayer is a newbie to strongPlayer
        $this->setPlayerScore($weakPlayer, 5000);
        $this->assertTrue($weakPlayer->isNewbie($strongPlayer));
        $this->assertTrue($strongPlayer->isStrong($weakPlayer));

        // 7,000 points >= (30,000 / 5 = 6,000) => weakPlayer is NOT a newbie
        $this->setPlayerScore($weakPlayer, 7000);
        $this->assertFalse($weakPlayer->isNewbie($strongPlayer));
        $this->assertFalse($strongPlayer->isStrong($weakPlayer));
    }

    /**
     * Test the 1:10 ratio rule for players with between 50,000 and 500,000 points.
     */
    public function testNewbieRatioBetween50kAnd500kPoints(): void
    {
        $strongPlayer = $this->planetService->getPlayer();
        $this->assertNotNull($strongPlayer);
        $this->setPlayerScore($strongPlayer, 1000000);

        $midPlanet = $this->createForeignPlanet();
        $midPlayer = $midPlanet->getPlayer();
        $this->assertNotNull($midPlayer);

        // 80,000 points < (1,000,000 / 10 = 100,000) => midPlayer is a newbie to strongPlayer
        $this->setPlayerScore($midPlayer, 80000);
        $this->assertTrue($midPlayer->isNewbie($strongPlayer));
        $this->assertTrue($strongPlayer->isStrong($midPlayer));

        // 120,000 points >= (1,000,000 / 10 = 100,000) => midPlayer is NOT a newbie
        $this->setPlayerScore($midPlayer, 120000);
        $this->assertFalse($midPlayer->isNewbie($strongPlayer));
        $this->assertFalse($strongPlayer->isStrong($midPlayer));
    }

    /**
     * Test that newbie protection ceases completely at or above 500,000 points.
     */
    public function testNewbieProtectionCeasesAt500kPoints(): void
    {
        $topPlayer = $this->planetService->getPlayer();
        $this->assertNotNull($topPlayer);
        $this->setPlayerScore($topPlayer, 10000000);

        $targetPlanet = $this->createForeignPlanet();
        $targetPlayer = $targetPlanet->getPlayer();
        $this->assertNotNull($targetPlayer);

        // 550,000 points is < (10,000,000 / 10 = 1,000,000), but >= 500,000 cutoff => NOT protected
        $this->setPlayerScore($targetPlayer, 550000);
        $this->assertFalse($targetPlayer->isNewbie($topPlayer));
        $this->assertFalse($topPlayer->isStrong($targetPlayer));
    }

    /**
     * Test that inactive players lose newbie protection.
     */
    public function testInactivePlayerLosesNewbieProtection(): void
    {
        $strongPlayer = $this->planetService->getPlayer();
        $this->assertNotNull($strongPlayer);
        $this->setPlayerScore($strongPlayer, 100000);

        $weakPlanet = $this->createForeignPlanet();
        $weakPlayer = $weakPlanet->getPlayer();
        $this->assertNotNull($weakPlayer);
        $this->setPlayerScore($weakPlayer, 5000);

        // When active => protected
        $this->assertTrue($weakPlayer->isNewbie($strongPlayer));

        // Set last activity to 8 days ago
        $weakUser = $weakPlayer->getUser();
        $weakUser->time = (string) Date::now()->subDays(8)->timestamp;
        $weakUser->save();

        $this->assertTrue($weakPlayer->isInactive());
        $this->assertFalse($weakPlayer->isNewbie($strongPlayer));
    }

    /**
     * Test that outlaw players lose newbie protection.
     */
    public function testOutlawPlayerLosesNewbieProtection(): void
    {
        $strongPlayer = $this->planetService->getPlayer();
        $this->assertNotNull($strongPlayer);
        $this->setPlayerScore($strongPlayer, 100000);

        $weakPlanet = $this->createForeignPlanet();
        $weakPlayer = $weakPlanet->getPlayer();
        $this->assertNotNull($weakPlayer);
        $this->setPlayerScore($weakPlayer, 5000);

        // When not outlaw => protected
        $this->assertTrue($weakPlayer->isNewbie($strongPlayer));

        // Mark as outlaw
        $weakPlayer->getUser()->setOutlaw(7);
        $this->assertTrue($weakPlayer->isOutlaw());
        $this->assertFalse($weakPlayer->isNewbie($strongPlayer));
    }

    /**
     * Test that attacking a protected newbie is blocked in check-target and dispatch.
     */
    public function testAttackBlockedAgainstNewbie(): void
    {
        $attackerPlayer = $this->planetService->getPlayer();
        $this->assertNotNull($attackerPlayer);
        $this->setPlayerScore($attackerPlayer, 100000);

        $weakPlanet = $this->createForeignPlanet();
        $weakPlayer = $weakPlanet->getPlayer();
        $this->assertNotNull($weakPlayer);
        $this->setPlayerScore($weakPlayer, 2000);

        $unitCollection = new UnitCollection();
        $unitCollection->addUnit(ObjectService::getUnitObjectByMachineName('cruiser'), 5);

        // Check target returns order 1 (Attack) as false with error
        $response = $this->post('/ajax/fleet/dispatch/check-target', [
            'galaxy' => $weakPlanet->getPlanetCoordinates()->galaxy,
            'system' => $weakPlanet->getPlanetCoordinates()->system,
            'position' => $weakPlanet->getPlanetCoordinates()->position,
            'type' => PlanetType::Planet->value,
            'mission' => 1,
            '_token' => csrf_token(),
            'am206' => 5,
        ]);

        $response->assertStatus(200);
        $response->assertJson([
            'targetIsNewbie' => true,
            'orders' => [
                1 => false,
            ],
        ]);

        // Sending fleet directly should fail
        $post = $this->post('/ajax/fleet/dispatch/send-fleet', [
            'galaxy' => $weakPlanet->getPlanetCoordinates()->galaxy,
            'system' => $weakPlanet->getPlanetCoordinates()->system,
            'position' => $weakPlanet->getPlanetCoordinates()->position,
            'type' => PlanetType::Planet->value,
            'mission' => 1,
            'metal' => 0,
            'crystal' => 0,
            'deuterium' => 0,
            '_token' => csrf_token(),
            'holdingtime' => 0,
            'speed' => 10,
            'am206' => 5,
        ]);

        $post->assertStatus(200);
        $post->assertJson([
            'success' => false,
        ]);
    }

    /**
     * Test that espionage against a protected newbie is blocked.
     */
    public function testEspionageBlockedAgainstNewbie(): void
    {
        $attackerPlayer = $this->planetService->getPlayer();
        $this->assertNotNull($attackerPlayer);
        $this->setPlayerScore($attackerPlayer, 100000);

        $weakPlanet = $this->createForeignPlanet();
        $weakPlayer = $weakPlanet->getPlayer();
        $this->assertNotNull($weakPlayer);
        $this->setPlayerScore($weakPlayer, 2000);

        // Check target returns order 6 (Espionage) as false
        $response = $this->post('/ajax/fleet/dispatch/check-target', [
            'galaxy' => $weakPlanet->getPlanetCoordinates()->galaxy,
            'system' => $weakPlanet->getPlanetCoordinates()->system,
            'position' => $weakPlanet->getPlanetCoordinates()->position,
            'type' => PlanetType::Planet->value,
            'mission' => 6,
            '_token' => csrf_token(),
            'am210' => 5,
        ]);

        $response->assertStatus(200);
        $response->assertJson([
            'targetIsNewbie' => true,
            'orders' => [
                6 => false,
            ],
        ]);
    }

    /**
     * Test that launching an attack against a strong player sets Outlaw status for 7 days.
     */
    public function testAttackingStrongPlayerSetsOutlawStatus(): void
    {
        $attackerPlayer = $this->planetService->getPlayer();
        $this->assertNotNull($attackerPlayer);
        // Attacker is weak (5,000 points)
        $this->setPlayerScore($attackerPlayer, 5000);

        $strongPlanet = $this->createForeignPlanet();
        $strongPlayer = $strongPlanet->getPlayer();
        $this->assertNotNull($strongPlayer);
        // Defender is strong (50,000 points > 5 * 5,000)
        $this->setPlayerScore($strongPlayer, 50000);

        $this->assertTrue($strongPlayer->isStrong($attackerPlayer));
        $this->assertFalse($attackerPlayer->isOutlaw());

        $unitCollection = new UnitCollection();
        $unitCollection->addUnit(ObjectService::getUnitObjectByMachineName('cruiser'), 2);

        // Attacker launches attack against strong player
        $unitsArray = [];
        foreach ($unitCollection->units as $unit) {
            $unitsArray['am' . $unit->unitObject->id] = $unit->amount;
        }

        $post = $this->post('/ajax/fleet/dispatch/send-fleet', [
            'galaxy' => $strongPlanet->getPlanetCoordinates()->galaxy,
            'system' => $strongPlanet->getPlanetCoordinates()->system,
            'position' => $strongPlanet->getPlanetCoordinates()->position,
            'type' => PlanetType::Planet->value,
            'mission' => 1,
            'metal' => 0,
            'crystal' => 0,
            'deuterium' => 0,
            '_token' => csrf_token(),
            'holdingtime' => 0,
            'speed' => 10,
            ...$unitsArray,
        ]);

        $post->assertStatus(200);
        $post->assertJson(['success' => true]);

        // Check that attacker is now an outlaw
        $attackerPlayer->getUser()->refresh();
        $this->assertTrue($attackerPlayer->isOutlaw());
        $this->assertNotNull($attackerPlayer->getUser()->outlaw_until);
        $this->assertTrue($attackerPlayer->getUser()->outlaw_until->isFuture());
    }

    /**
     * Test that the galaxy view returns correct newbie and strong flags.
     */
    public function testGalaxyViewReturnsNewbieAndStrongStatus(): void
    {
        $currentPlayer = $this->planetService->getPlayer();
        $this->assertNotNull($currentPlayer);
        $this->setPlayerScore($currentPlayer, 100000);

        $foreignPlanet = $this->createForeignPlanet();
        $foreignPlayer = $foreignPlanet->getPlayer();
        $this->assertNotNull($foreignPlayer);
        $this->setPlayerScore($foreignPlayer, 2000);

        $coords = $foreignPlanet->getPlanetCoordinates();

        $response = $this->post('/ajax/galaxy', [
            'galaxy' => $coords->galaxy,
            'system' => $coords->system,
            '_token' => csrf_token(),
        ]);

        $response->assertStatus(200);
        $json = $response->json();

        $this->assertArrayHasKey('system', $json);
        $this->assertArrayHasKey('galaxyContent', $json['system']);
        $found = false;
        foreach ($json['system']['galaxyContent'] as $row) {
            if (isset($row['player']['playerId']) && $row['player']['playerId'] === $foreignPlayer->getId()) {
                $this->assertTrue($row['player']['isNewbie']);
                $this->assertFalse($row['player']['isStrong']);
                $found = true;
                break;
            }
        }
        $this->assertTrue($found, 'Foreign player row should be found in galaxy response');
    }
}
