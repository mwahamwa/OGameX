<?php

namespace Tests\Feature;

use OGame\Enums\CharacterClass;
use OGame\Services\ObjectService;
use PHPUnit\Framework\AssertionFailedError;
use Tests\IsolatedAccountTestCase;

/**
 * Test that the tech tree works as expected.
 */
class TechtreeTest extends IsolatedAccountTestCase
{
    /**
     * Verify that techtree techinfo popups for all objects return HTTP 200.
     */
    public function testTechtreeInfoPopups(): void
    {
        // Get all objects
        foreach (ObjectService::getObjects() as $object) {
            $response = $this->get('ajax/techtree?tab=2&object_id=' . $object->id);

            try {
                $response->assertStatus(200);
            } catch (AssertionFailedError $e) {
                $this->fail('AJAX techtree info page for "' . $object->title . '" does not return HTTP 200.');
            }
        }
    }

    /**
     * Verify that techtree applications popups for all objects return HTTP 200.
     */
    public function testTechtreeApplicationsPopupsHttp200(): void
    {
        // Get all objects
        $objectService = new ObjectService();

        foreach (ObjectService::getObjects() as $object) {
            $response = $this->get('ajax/techtree?tab=4&object_id=' . $object->id);

            try {
                $response->assertStatus(200);
            } catch (AssertionFailedError $e) {
                $this->fail('AJAX techtree applications page for "' . $object->title . '" does not return HTTP 200.');
            }
        }
    }

    /**
     * Verify that techtree applications popups for all objects return HTTP 200.
     */
    public function testTechtreeApplicationsPopupsLogic(): void
    {
        // User/planet without any levels/prerequisites.
        $object = ObjectService::getObjectByMachineName('laser_technology');

        $response = $this->get('ajax/techtree?tab=4&object_id=' . $object->id);
        // Assert that no prerequisites are met for any of the applications.
        $response->assertSeeHtml('data-prerequisites-met="false"');
        $response->assertDontSeeHtml('data-prerequisites-met="true"');

        // Set character class to Collector (required for Crawler)
        $player = $this->planetService->getPlayer();
        if ($player === null) {
            $this->fail('No player found for planet.');
        }
        $user = $player->getUser();
        $user->character_class = CharacterClass::COLLECTOR->value;
        $user->save();

        // User/planet with all levels/prerequisites for laser technology applications.
        $this->planetSetObjectLevel('research_lab', 12);
        $this->planetSetObjectLevel('shipyard', 12);
        $this->playerSetResearchLevel('laser_technology', 12);
        $this->playerSetResearchLevel('energy_technology', 12);
        $this->playerSetResearchLevel('ion_technology', 12);
        $this->playerSetResearchLevel('hyperspace_technology', 8);
        $this->playerSetResearchLevel('shielding_technology', 8);
        $this->playerSetResearchLevel('combustion_drive', 4); // Required for Crawler
        $this->playerSetResearchLevel('armor_technology', 4); // Required for Crawler

        $response = $this->get('ajax/techtree?tab=4&object_id=' . $object->id);
        $content = $response->getContent();
        if ($content === false) {
            $this->fail('AJAX techtree applications page for "' . $object->title . '" does not return any content.');
        }
        $metCount = substr_count($content, 'data-prerequisites-met="true"');
        $notMetCount = substr_count($content, 'data-prerequisites-met="false"');

        // Assert that 5 applications are met and 1 is not (Battlecruiser missing hyperspace_drive).
        $this->assertEquals(5, $metCount);
        $this->assertEquals(1, $notMetCount);

        // Set hyperspace drive to level 5 so the battlecruiser application is also met.
        $this->playerSetResearchLevel('hyperspace_drive', 5);
        $response = $this->get('ajax/techtree?tab=4&object_id=' . $object->id);

        // Assert that all prerequisites are now met for all applications.
        $response->assertDontSeeHtml('data-prerequisites-met="false"');
        $response->assertSeeHtml('data-prerequisites-met="true"');
    }

    /**
     * Verify that defense types do not show speed, cargo, or fuel in techinfo.
     */
    public function testTechinfoPropertiesDefenseHiddenProperties(): void
    {
        // Get defense specific objects to test.
        $defenseObjects = ObjectService::getDefenseObjects();

        foreach ($defenseObjects as $defenseObject) {
            $response = $this->get('ajax/techtree?tab=2&object_id=' . $defenseObject->id);

            try {
                $response->assertStatus(200);
                $response->assertDontSee(['Speed','Cargo Capacity','Fuel usage (Deuterium)']);
            } catch (AssertionFailedError $e) {
                $this->fail('AJAX techinfo applications page for "' . $defenseObject->title . '"');
            }
        }
    }

    /**
     * Verify that non defense types do  show speed, cargo, or fuel in techinfo.
     */
    public function testTechinfoPropertiesNoneDefenseShowsHiddenDefenseProperties(): void
    {
        // Get non defense specific objects to test.
        $civilShipObjects = ObjectService::getCivilShipObjects();

        foreach ($civilShipObjects as $nonDefenseObject) {
            $response = $this->get('ajax/techtree?tab=2&object_id=' . $nonDefenseObject->id);

            try {
                $response->assertStatus(200);
                $response->assertSee(['Speed','Cargo Capacity','Fuel usage (Deuterium)']);
            } catch (AssertionFailedError $e) {
                $this->fail('AJAX techinfo applications page for "' . $nonDefenseObject->title . '"');
            }
        }
    }

    /**
     * Verify that technology overview popups return HTTP 200 for all objects.
     */
    public function testTechtreeTechnologyPopupsHttp200(): void
    {
        foreach (ObjectService::getObjects() as $object) {
            $response = $this->get(
                'ajax/techtree?tab=3&object_id=' . $object->id
            );

            try {
                $response->assertStatus(200);
            } catch (AssertionFailedError $e) {
                $this->fail(
                    'AJAX technology page for "' .
                    $object->title .
                    '" does not return HTTP 200.'
                );
            }
        }
    }

    /**
     * Verify that technology requirements show their current status.
     */
    public function testTechtreeTechnologyPopupRequirementStatus(): void
    {
        $object = ObjectService::getObjectByMachineName('metal_mine');

        $this->planetSetObjectLevel('deuterium_synthesizer', 0);
        $this->playerSetResearchLevel('energy_technology', 0);

        $response = $this->get(
            'ajax/techtree?tab=3&object_id=' . $object->id
        );

        $response->assertStatus(200);
        $response->assertSeeHtml('data-object="fusion_plant"');

        $response->assertSeeHtmlInOrder([
            'data-requirement="deuterium_synthesizer"',
            'data-current-level="0"',
            'data-required-level="5"',
            'data-requirement-met="false"',
        ]);

        $response->assertSeeHtmlInOrder([
            'data-requirement="energy_technology"',
            'data-current-level="0"',
            'data-required-level="3"',
            'data-requirement-met="false"',
        ]);

        $this->planetSetObjectLevel('deuterium_synthesizer', 5);
        $this->playerSetResearchLevel('energy_technology', 3);

        $response = $this->get(
            'ajax/techtree?tab=3&object_id=' . $object->id
        );

        $response->assertSeeHtmlInOrder([
            'data-requirement="deuterium_synthesizer"',
            'data-current-level="5"',
            'data-required-level="5"',
            'data-requirement-met="true"',
        ]);

        $response->assertSeeHtmlInOrder([
            'data-requirement="energy_technology"',
            'data-current-level="3"',
            'data-required-level="3"',
            'data-requirement-met="true"',
        ]);
    }

    /**
     * Verify that techinfo dynamic pagination works properly across ranges.
     */
    public function testTechtreeInfoPagination(): void
    {
        $metalMine = ObjectService::getObjectByMachineName('metal_mine');

        // Test default pagination (start level 1, range 20)
        $response = $this->get('ajax/techtree?tab=2&object_id=' . $metalMine->id);
        $response->assertStatus(200);
        $response->assertSeeHtml('techinfo-pagination');
        $response->assertSeeHtml('1 - 20');
        $response->assertSeeHtml('start_level=21');

        // Test next slice (start level 21)
        $responseNext = $this->get('ajax/techtree?tab=2&object_id=' . $metalMine->id . '&start_level=21');
        $responseNext->assertStatus(200);
        $responseNext->assertSeeHtml('21 - 40');
        $responseNext->assertSeeHtml('start_level=1');
        $responseNext->assertSeeHtml('start_level=41');

        // Test high slice (start level 41)
        $responseHigh = $this->get('ajax/techtree?tab=2&object_id=' . $metalMine->id . '&start_level=41');
        $responseHigh->assertStatus(200);
        $responseHigh->assertSeeHtml('41 - 60');
    }

    /**
     * Verify that techtree pruning merges duplicate lower-level prerequisites
     * and keeps Deathstar (214) / Reaper (218) compact and faithful.
     */
    public function testTechtreePrunesDuplicatePrerequisitesAndMatchesOfficialLevels(): void
    {
        $response214 = $this->get('ajax/techtree?tab=1&object_id=214');
        $response214->assertStatus(200);
        $response214->assertSeeHtml('techt214l1');
        $response214->assertSeeHtml('techt114l6');
        $response214->assertDontSeeHtml('techt114l3');
        $response214->assertDontSeeHtml('techt113l3');

        $response218 = $this->get('ajax/techtree?tab=1&object_id=218');
        $response218->assertStatus(200);
        $response218->assertSeeHtml('techt218l1');
        $response218->assertSeeHtml('techt21l10');
        $response218->assertDontSeeHtml('techt109l8');

        $response124 = $this->get('ajax/techtree?tab=1&object_id=124');
        $response124->assertStatus(200);
        $response124->assertSeeHtml('techt31l3');
        $response124->assertDontSeeHtml('techt31l1');
        $response124->assertDontSeeHtml('techt31l2');
    }
}
