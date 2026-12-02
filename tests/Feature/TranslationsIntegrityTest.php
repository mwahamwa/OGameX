<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\App;
use OGame\Enums\LifeformType;
use OGame\GameObjects\LifeformBuildingObjects;
use Tests\TestCase;

class TranslationsIntegrityTest extends TestCase
{
    /**
     * Test that all new translation files in EN have corresponding FR translations.
     */
    public function testTranslationFilesIntegrity(): void
    {
        $langEnPath = resource_path('lang/en');
        $langFrPath = resource_path('lang/fr');

        $filesToCheck = [
            't_dailytasks.php',
            't_galacticevents.php',
            't_achievements.php',
            't_admin.php',
            't_profile.php',
            't_lifeforms.php',
        ];

        foreach ($filesToCheck as $file) {
            $this->assertFileExists($langEnPath . '/' . $file);
            $this->assertFileExists($langFrPath . '/' . $file);

            $enData = require $langEnPath . '/' . $file;
            $frData = require $langFrPath . '/' . $file;

            $this->assertIsArray($enData, "{$file} in EN must return an array");
            $this->assertIsArray($frData, "{$file} in FR must return an array");

            $this->assertArrayKeysMatchRecursively($enData, $frData, $file);
        }
    }

    /**
     * Test that Lifeform game objects resolve dynamically localized titles in FR and EN.
     */
    public function testLifeformGameObjectsDynamicLocalization(): void
    {
        App::setLocale('fr');
        $frBuildings = LifeformBuildingObjects::get();
        $this->assertSame('Secteur résidentiel', $frBuildings[0]->title);

        App::setLocale('en');
        $enBuildings = LifeformBuildingObjects::get();
        $this->assertSame('Residential Sector', $enBuildings[0]->title);
    }

    /**
     * Test that LifeformType Enum methods resolve translated names.
     */
    public function testLifeformTypeEnumLocalization(): void
    {
        App::setLocale('fr');
        $this->assertSame('Humains', LifeformType::HUMANS->getName());

        App::setLocale('en');
        $this->assertSame('Humans', LifeformType::HUMANS->getName());
    }

    /**
     * Test that general game phrases and default planet names are properly localized in FR.
     */
    public function testGeneralFrenchTranslationsCoverage(): void
    {
        App::setLocale('fr');
        $this->assertSame('Colonie', __('Colony'));
        $this->assertSame('Planète mère', __('Homeworld'));
        $this->assertSame('Lune', __('Moon'));
        $this->assertSame('Vitesse', __('Speed'));
        $this->assertSame("Cette mission n'est pas possible.", __('This mission is not possible.'));
        $this->assertSame("Le blocage des attaques est actif. Durant cette période, seules les flottes amies ou pacifiques peuvent décoller.", __('The attack block is active. In that time only friendly fleets can be started.'));
        $this->assertSame("La porte de saut spatial ne peut être utilisée que depuis une lune.", __('Jump Gate can only be used from a moon.'));
    }

    /**
     * Helper to recursively compare array keys.
     *
     * @param array<string, mixed> $expected
     * @param array<string, mixed> $actual
     */
    private function assertArrayKeysMatchRecursively(array $expected, array $actual, string $context): void
    {
        foreach ($expected as $key => $value) {
            $this->assertArrayHasKey($key, $actual, "Missing key [{$key}] in French translation for {$context}");

            if (is_array($value)) {
                $this->assertIsArray($actual[$key], "Key [{$key}] in French translation for {$context} should be an array");
                $this->assertArrayKeysMatchRecursively($value, $actual[$key], "{$context} -> {$key}");
            }
        }
    }
}
