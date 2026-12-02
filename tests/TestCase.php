<?php

namespace Tests;

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\DB;
use OGame\Models\Planet\Coordinate;
use OGame\Services\SettingsService;

abstract class TestCase extends BaseTestCase
{
    /**
     * @var array<string, string>
     */
    protected array $originalServerSettings = [];

    /**
     * Creates the application.
     *
     * @return Application
     */
    public function createApplication(): Application
    {
        $app = require __DIR__ . '/../bootstrap/app.php';

        $app->make(Kernel::class)->bootstrap();

        return $app;
    }

    /**
     * Set up test environment and snapshot server settings before each test.
     */
    protected function setUp(): void
    {
        parent::setUp();

        $this->originalServerSettings = DB::table('settings')->pluck('value', 'key')->toArray();
    }

    /**
     * Tear down test environment and restore server settings.
     */
    protected function tearDown(): void
    {
        if (!empty($this->originalServerSettings)) {
            $currentKeys = DB::table('settings')->pluck('key')->toArray();
            $keysToDelete = array_diff($currentKeys, array_keys($this->originalServerSettings));
            if (!empty($keysToDelete)) {
                DB::table('settings')->whereIn('key', $keysToDelete)->delete();
            }
            foreach ($this->originalServerSettings as $key => $value) {
                retry(3, fn () => DB::table('settings')->updateOrInsert(['key' => $key], ['value' => $value]), 50);
            }
        }

        parent::tearDown();
    }

    /**
     * Find an empty coordinate near the given anchor using the shared collision-safe test logic.
     */
    protected function getSafeEmptyCoordinate(
        Coordinate $anchor,
        int $minPosition = 4,
        int $maxPosition = 12,
        int $minSystemDistance = 0
    ): Coordinate {
        $settingsService = resolve(SettingsService::class);
        $maxGalaxies = $settingsService->numberOfGalaxies();

        $galaxy = $anchor->galaxy <= $maxGalaxies ? $anchor->galaxy : 1;
        $coordinate = new Coordinate($galaxy, 0, 0);
        $tryCount = 0;

        while ($tryCount < 100) {
            $tryCount++;

            do {
                $offset = rand(-10, 10);
            } while ($minSystemDistance > 0 && abs($offset) < $minSystemDistance);

            $coordinate->system = max(1, min(499, $anchor->system + $offset));
            $coordinate->position = rand($minPosition, $maxPosition);

            $planetCount = DB::table('planets')
                ->where('galaxy', $coordinate->galaxy)
                ->where('system', $coordinate->system)
                ->where('planet', $coordinate->position)
                ->count();

            if ($planetCount === 0) {
                return $coordinate;
            }
        }

        $this->fail('Failed to find an empty coordinate for testing.');
    }
}
