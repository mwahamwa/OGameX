<?php

namespace Tests\Feature;

use OGame\Services\PlayerService;
use Tests\IsolatedAccountTestCase;

/**
 * Test options page functionality.
 */
class OptionsTest extends IsolatedAccountTestCase
{
    /**
     * Test that options page loads successfully.
     */
    public function testOptionsPageLoads(): void
    {
        $response = $this->get('/options');
        $response->assertStatus(200);
        $response->assertSee('Options');
        $response->assertSeeHtml('id="one"');
        $response->assertSeeHtml('id="two"');
        $response->assertSeeHtml('id="three"');
        $response->assertSeeHtml('id="four"');
        $response->assertSeeHtml('data-element="usertwofactor"');
        $response->assertSeeHtml('id="twoFactorSection"');
    }

    /**
     * Test that saving espionage probes amount persists the value.
     */
    public function testSaveEspionageProbesAmount(): void
    {
        $playerService = resolve(PlayerService::class, ['player_id' => $this->currentUserId]);

        // Initially should be null
        $this->assertNull($playerService->getEspionageProbesAmount());

        // Save a value
        $response = $this->post('/options', [
            'espionage_probes_amount' => '10',
            '_token' => csrf_token(),
        ]);

        $response->assertRedirect('/options');
        $response->assertSessionHas('success');

        // Reload player service to get fresh data
        $playerService = resolve(PlayerService::class, ['player_id' => $this->currentUserId]);

        // Verify the value was saved
        $this->assertEquals(10, $playerService->getEspionageProbesAmount());
    }

    /**
     * Test that saving empty espionage probes amount clears the value.
     */
    public function testSaveEspionageProbesAmountEmpty(): void
    {
        $playerService = resolve(PlayerService::class, ['player_id' => $this->currentUserId]);

        // Set an initial value
        $playerService->setEspionageProbesAmount(10);
        $playerService->save();

        // Verify it's set
        $this->assertEquals(10, $playerService->getEspionageProbesAmount());

        // Save empty value
        $response = $this->post('/options', [
            'espionage_probes_amount' => '',
            '_token' => csrf_token(),
        ]);

        $response->assertRedirect('/options');

        // Reload player service to get fresh data
        $playerService = resolve(PlayerService::class, ['player_id' => $this->currentUserId]);

        // Verify the value was cleared
        $this->assertNull($playerService->getEspionageProbesAmount());
    }

    /**
     * Test that saved espionage probes amount is displayed in the options view.
     */
    public function testEspionageProbesAmountDisplayedInView(): void
    {
        $playerService = resolve(PlayerService::class, ['player_id' => $this->currentUserId]);

        // Set a value
        $playerService->setEspionageProbesAmount(15);
        $playerService->save();

        // Load the options page
        $response = $this->get('/options');
        $response->assertStatus(200);

        // Check that the value is in the input field
        $response->assertSeeHtml('value="15"');
    }

    /**
     * Test that invalid espionage probes amount (less than 1) shows error.
     */
    public function testSaveEspionageProbesAmountInvalid(): void
    {
        $playerService = resolve(PlayerService::class, ['player_id' => $this->currentUserId]);

        // Try to save invalid value (0)
        $response = $this->post('/options', [
            'espionage_probes_amount' => '0',
            '_token' => csrf_token(),
        ]);

        $response->assertRedirect('/options');
        $response->assertSessionHas('error');

        // Verify the value was not saved
        $playerService = resolve(PlayerService::class, ['player_id' => $this->currentUserId]);
        $this->assertNull($playerService->getEspionageProbesAmount());
    }

    /**
     * Test that all extended general/display preference toggles and selects persist cleanly.
     */
    public function testSaveExtendedPreferencesPersistence(): void
    {
        $response = $this->post('/options', [
            '_token' => csrf_token(),
            'submitted_general_settings' => '1',
            'submitted_display_settings' => '1',
            'disable_chat_bar' => 'on',
            'disable_outlaw_warning' => 'on',
            'show_mobile_version' => 'on',
            'show_old_dropdowns' => 'on',
            'eventsShow' => '2',
            'msgResultsPerPage' => '25',
            'spioReportPictures' => 'on',
            'economyNotifications' => 'on',
            'preserveSystemOnPlanetChange' => '1',
            'popups' => [
                'notices' => 'on',
                'combatreport' => 'on',
            ],
        ]);

        $response->assertRedirect('/options');
        $response->assertSessionHas('success');

        $playerService = resolve(PlayerService::class, ['player_id' => $this->currentUserId]);
        $options = $playerService->getUser()->getOptionsWithDefaults();

        $this->assertTrue($options['disable_chat_bar']);
        $this->assertTrue($options['disable_outlaw_warning']);
        $this->assertTrue($options['show_mobile_version']);
        $this->assertTrue($options['show_old_dropdowns']);
        $this->assertSame(2, $options['events_show']);
        $this->assertFalse($options['show_detail_overlay']);
        $this->assertFalse($options['animated_sliders']);
        $this->assertFalse($options['animated_overview']);
        $this->assertTrue($options['popups_notices']);
        $this->assertTrue($options['popups_combatreport']);
        $this->assertTrue($options['spio_report_pictures']);
        $this->assertSame(25, $options['msg_results_per_page']);
        $this->assertFalse($options['auctioneer_notifications']);
        $this->assertTrue($options['economy_notifications']);
        $this->assertFalse($options['show_activity_minutes']);
        $this->assertTrue($options['preserve_system_on_planet_change']);

        $viewResponse = $this->get('/options');
        $viewResponse->assertStatus(200);
        $viewResponse->assertSeeHtml('<option value="2" selected>');
        $viewResponse->assertSeeHtml('<option value="25" selected>');
        $viewResponse->assertDontSeeHtml('rel="dropdown57"');
        $viewResponse->assertDontSeeHtml('rel="dropdown178"');
    }
}
