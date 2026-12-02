<?php

namespace Tests\Feature;

use OGame\Models\Planet as PlanetModel;
use OGame\Services\PlanetListService;
use OGame\Services\PlayerService;
use Tests\IsolatedAccountTestCase;

/**
 * Test planet sidebar and list sorting by emergence, coordinates, alphabet, size, and used fields.
 */
class PlanetSidebarSortingTest extends IsolatedAccountTestCase
{
    /**
     * Start with only 1 planet (homeworld) so setupTestPlanets can create exactly 2 colonies for 3 planets total.
     */
    protected int $userPlanetAmount = 1;

    /**
     * Set up 3 planets with known attributes for sorting tests.
     *
     * @return array{0: int, 1: int, 2: int}
     */
    private function setupTestPlanets(PlayerService $playerService): array
    {
        // Clear test coordinate slots in Galaxy 9 System 488 to avoid uniqueness collisions
        PlanetModel::where('galaxy', 9)->where('system', 488)->whereIn('planet', [2, 5, 8])->delete();

        // Planet 1 (Homeworld)
        $p1 = $playerService->planets->first();
        $this->assertNotNull($p1);
        $p1Model = $p1->getPlanet();
        $p1Model->name = 'Mars';
        $p1Model->galaxy = 9;
        $p1Model->system = 488;
        $p1Model->planet = 5;
        $p1Model->diameter = 12000;
        $p1Model->metal_mine = 10;
        $p1Model->save();

        // Planet 2 (Colony 1)
        $p2 = $this->createPlanetAtSafeCoordinate($playerService->getId());
        $p2Model = $p2->getPlanet();
        $p2Model->name = 'Alpha';
        $p2Model->galaxy = 9;
        $p2Model->system = 488;
        $p2Model->planet = 8;
        $p2Model->diameter = 16000;
        $p2Model->metal_mine = 2;
        $p2Model->save();

        // Planet 3 (Colony 2)
        $p3 = $this->createPlanetAtSafeCoordinate($playerService->getId());
        $p3Model = $p3->getPlanet();
        $p3Model->name = 'Zulu';
        $p3Model->galaxy = 9;
        $p3Model->system = 488;
        $p3Model->planet = 2;
        $p3Model->diameter = 8000;
        $p3Model->metal_mine = 25;
        $p3Model->save();

        return [$p1->getPlanetId(), $p2->getPlanetId(), $p3->getPlanetId()];
    }

    /**
     * Get planet IDs in current sorted order.
     *
     * @return array<int>
     */
    private function getSortedPlanetIds(): array
    {
        $playerService = resolve(PlayerService::class, ['player_id' => $this->currentUserId]);
        $planetListService = resolve(PlanetListService::class, ['player' => $playerService]);

        return array_map(fn ($p) => $p->getPlanetId(), $planetListService->allPlanets());
    }

    /**
     * Test sorting by emergence (creation order / ID).
     */
    public function testSortByEmergence(): void
    {
        $playerService = resolve(PlayerService::class, ['player_id' => $this->currentUserId]);
        [$p1Id, $p2Id, $p3Id] = $this->setupTestPlanets($playerService);

        // Emergence Ascending (sort=0, order=0)
        $playerService->setPlanetSort(0);
        $playerService->setPlanetSortOrder(0);
        $playerService->save();

        $this->assertEquals([$p1Id, $p2Id, $p3Id], $this->getSortedPlanetIds());

        // Emergence Descending (sort=0, order=1)
        $playerService->setPlanetSortOrder(1);
        $playerService->save();

        $this->assertEquals([$p3Id, $p2Id, $p1Id], $this->getSortedPlanetIds());
    }

    /**
     * Test sorting by coordinates (Galaxy -> System -> Position).
     */
    public function testSortByCoordinates(): void
    {
        $playerService = resolve(PlayerService::class, ['player_id' => $this->currentUserId]);
        [$p1Id, $p2Id, $p3Id] = $this->setupTestPlanets($playerService);

        // Coordinates: P3 (9:488:2), P1 (9:488:5), P2 (9:488:8)
        // Coordinates Ascending (sort=1, order=0)
        $playerService->setPlanetSort(1);
        $playerService->setPlanetSortOrder(0);
        $playerService->save();

        $this->assertEquals([$p3Id, $p1Id, $p2Id], $this->getSortedPlanetIds());

        // Coordinates Descending (sort=1, order=1)
        $playerService->setPlanetSortOrder(1);
        $playerService->save();

        $this->assertEquals([$p2Id, $p1Id, $p3Id], $this->getSortedPlanetIds());
    }

    /**
     * Test sorting by alphabet (Name case-insensitive).
     */
    public function testSortByAlphabet(): void
    {
        $playerService = resolve(PlayerService::class, ['player_id' => $this->currentUserId]);
        [$p1Id, $p2Id, $p3Id] = $this->setupTestPlanets($playerService);

        // Names: Alpha (P2), Mars (P1), Zulu (P3)
        // Alphabet Ascending (sort=2, order=0)
        $playerService->setPlanetSort(2);
        $playerService->setPlanetSortOrder(0);
        $playerService->save();

        $this->assertEquals([$p2Id, $p1Id, $p3Id], $this->getSortedPlanetIds());

        // Alphabet Descending (sort=2, order=1)
        $playerService->setPlanetSortOrder(1);
        $playerService->save();

        $this->assertEquals([$p3Id, $p1Id, $p2Id], $this->getSortedPlanetIds());
    }

    /**
     * Test sorting by size (diameter / max fields).
     */
    public function testSortBySize(): void
    {
        $playerService = resolve(PlayerService::class, ['player_id' => $this->currentUserId]);
        [$p1Id, $p2Id, $p3Id] = $this->setupTestPlanets($playerService);

        // Diameters: P3 (8000), P1 (12000), P2 (16000)
        // Size Ascending (sort=3, order=0)
        $playerService->setPlanetSort(3);
        $playerService->setPlanetSortOrder(0);
        $playerService->save();

        $this->assertEquals([$p3Id, $p1Id, $p2Id], $this->getSortedPlanetIds());

        // Size Descending (sort=3, order=1)
        $playerService->setPlanetSortOrder(1);
        $playerService->save();

        $this->assertEquals([$p2Id, $p1Id, $p3Id], $this->getSortedPlanetIds());
    }

    /**
     * Test sorting by used fields (constructed buildings).
     */
    public function testSortByUsedFields(): void
    {
        $playerService = resolve(PlayerService::class, ['player_id' => $this->currentUserId]);
        [$p1Id, $p2Id, $p3Id] = $this->setupTestPlanets($playerService);

        // Metal mine levels: P2 (2), P1 (10), P3 (25)
        // Used fields Ascending (sort=4, order=0)
        $playerService->setPlanetSort(4);
        $playerService->setPlanetSortOrder(0);
        $playerService->save();

        $this->assertEquals([$p2Id, $p1Id, $p3Id], $this->getSortedPlanetIds());

        // Used fields Descending (sort=4, order=1)
        $playerService->setPlanetSortOrder(1);
        $playerService->save();

        $this->assertEquals([$p3Id, $p1Id, $p2Id], $this->getSortedPlanetIds());
    }

    /**
     * Test saving planet sort preferences via options form.
     */
    public function testSavePlanetSortOptions(): void
    {
        $response = $this->post('/options', [
            'settings_sort' => '2',
            'settings_order' => '1',
            '_token' => csrf_token(),
        ]);

        $response->assertRedirect('/options');
        $response->assertSessionHas('success');

        $playerService = resolve(PlayerService::class, ['player_id' => $this->currentUserId]);
        $this->assertEquals(2, $playerService->getPlanetSort());
        $this->assertEquals(1, $playerService->getPlanetSortOrder());

        // Check options page view displays the selected values
        $viewResponse = $this->get('/options');
        $viewResponse->assertStatus(200);
        $viewResponse->assertSee('<option value="2" selected>', false);
        $viewResponse->assertSee('<option value="1" selected>', false);
    }
}
