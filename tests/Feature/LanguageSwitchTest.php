<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\App;
use OGame\Http\Middleware\Locale;
use OGame\Models\User;
use Tests\IsolatedAccountTestCase;

/**
 * Verify language switching supports French and persists the selection.
 */
class LanguageSwitchTest extends IsolatedAccountTestCase
{
    /**
     * French must be registered as a supported application locale.
     */
    public function testFrenchIsSupportedLocale(): void
    {
        $this->assertContains('fr', Locale::SUPPORTED_LOCALES);
    }

    /**
     * Switching language updates session, user preference, and French translations.
     */
    public function testSwitchToFrenchPersistsPreference(): void
    {
        $response = $this->get(route('language.switch', ['lang' => 'fr']));
        $response->assertRedirect();

        $this->assertSame('fr', session('locale'));

        $user = User::findOrFail($this->currentUserId);
        $this->assertSame('fr', $user->lang);

        App::setLocale('fr');
        $this->assertSame('Connexion', __('t_external.login.btn'));
        $this->assertSame('Vue générale', __('t_overview.overview'));
    }

    /**
     * Ingame layout exposes a French language switcher link.
     */
    public function testIngameLayoutShowsFrenchSwitcher(): void
    {
        $response = $this->get('/overview');
        $response->assertStatus(200);
        $response->assertSee(route('language.switch', ['lang' => 'fr']), false);
        $response->assertSee('>FR</a>', false);
    }

    /**
     * Guest visiting login page automatically detects browser language from Accept-Language header.
     */
    public function testAutomaticLanguageDetectionFromAcceptLanguageHeader(): void
    {
        // Logout to act as guest
        $this->post('/logout');

        // Visiting as guest with French header
        $response = $this->withHeaders([
            'Accept-Language' => 'fr-FR,fr;q=0.9,en;q=0.8',
        ])->get('/login');

        $response->assertStatus(200);
        $this->assertSame('fr', App::getLocale());
        $response->assertSee(__('t_external.login.btn'));

        // Visiting with Dutch header
        $response = $this->withHeaders([
            'Accept-Language' => 'nl-NL,nl;q=0.9,en;q=0.8',
        ])->get('/login');

        $response->assertStatus(200);
        $this->assertSame('nl', App::getLocale());

        // Visiting with unsupported header falls back to default English
        $response = $this->withHeaders([
            'Accept-Language' => 'es-ES,es;q=0.9',
        ])->get('/login');

        $response->assertStatus(200);
        $this->assertSame('en', App::getLocale());
    }

    /**
     * Switch to Chinese Traditional (zh-TW) works without 500 error on ingame and outgame pages.
     */
    public function testSwitchToChineseTraditional(): void
    {
        $response = $this->get(route('language.switch', ['lang' => 'zh-TW']));
        $response->assertRedirect();

        $this->assertSame('zh-TW', session('locale'));

        $overviewResponse = $this->get('/overview');
        $overviewResponse->assertStatus(200);

        $resourcesResponse = $this->get('/resources');
        $resourcesResponse->assertStatus(200);

        $facilitiesResponse = $this->get('/facilities');
        $facilitiesResponse->assertStatus(200);

        $shipyardResponse = $this->get('/shipyard');
        $shipyardResponse->assertStatus(200);

        $defenseResponse = $this->get('/defense');
        $defenseResponse->assertStatus(200);

        $fleetResponse = $this->get('/fleet');
        $fleetResponse->assertStatus(200);

        $galaxyResponse = $this->get('/galaxy');
        $galaxyResponse->assertStatus(200);

        $shopResponse = $this->get('/shop');
        $shopResponse->assertStatus(200);
    }
}
