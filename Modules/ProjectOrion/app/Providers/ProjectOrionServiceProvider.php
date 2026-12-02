<?php

namespace Modules\ProjectOrion\Providers;

use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Auth;
use Modules\ProjectOrion\Console\Commands\ResolveOrionAnomalies;
use Modules\ProjectOrion\Services\ControlCenterService;
use Modules\ProjectOrion\Services\LithiumService;
use Modules\ProjectOrion\Services\OrionAnomalyService;
use Modules\ProjectOrion\Services\OrionGroupService;
use Nwidart\Modules\Support\ModuleServiceProvider;
use OGame\Services\ModuleSlotService;
use OGame\Services\PlayerService;

class ProjectOrionServiceProvider extends ModuleServiceProvider
{
    protected string $name = 'ProjectOrion';

    protected string $nameLower = 'projectorion';

    protected array $providers = [
        RouteServiceProvider::class,
    ];

    public function boot(): void
    {
        parent::boot();

        $this->loadViewsFrom(module_path('ProjectOrion', '/resources/views'), 'projectorion');
        $this->loadTranslationsFrom(module_path('ProjectOrion', '/lang'), 'projectorion');

        if ($this->app->runningInConsole()) {
            $this->commands([ResolveOrionAnomalies::class]);
        }

        $this->callAfterResolving(Schedule::class, function (Schedule $schedule): void {
            $schedule->command(ResolveOrionAnomalies::class)
                ->everyMinute()
                ->withoutOverlapping(5);
        });

        ModuleSlotService::register('menu.after_facilities', static function (): string {
            return view('projectorion::partials.menu-item')->render();
        });

        ModuleSlotService::register('header.resources', static function (): string {
            if (!Auth::check()) {
                return '';
            }

            $player = app()->bound(PlayerService::class)
                ? app(PlayerService::class)
                : resolve(PlayerService::class, ['player_id' => (int) Auth::id()]);

            if ($player->getId() <= 0) {
                return '';
            }

            $summary = resolve(LithiumService::class)->getUserConversionSummary($player);

            return view('projectorion::partials.lithium-tile', [
                'lithiumBalance' => $summary['balance'],
                'hourlyLithium' => $summary['hourly_lithium'],
                'activePlanets' => $summary['active_planets'],
            ])->render();
        });

        ModuleSlotService::register('alliancedepot.bottom', static function (array $data): string {
            if (!Auth::check()) {
                return '';
            }

            $player = app()->bound(PlayerService::class)
                ? app(PlayerService::class)
                : resolve(PlayerService::class, ['player_id' => (int) Auth::id()]);

            if ($player->getId() <= 0) {
                return '';
            }

            $groupService = resolve(OrionGroupService::class);
            $currentPlanet = $player->planets->current();

            return view('projectorion::partials.alliancedepot-groups', [
                'orionGroup' => $groupService->getGroupSummaryForUser($player->getId()),
                'orionMaxMembers' => $groupService->getMaxGroupMembersForPlanet($currentPlanet),
                'allianceDepotLevel' => (int) ($data['alliance_depot_level'] ?? $currentPlanet->getObjectLevel('alliance_depot')),
            ])->render();
        });
    }

    public function register(): void
    {
        parent::register();

        $this->mergeConfigFrom(module_path('ProjectOrion', '/config/config.php'), 'projectorion');
        $this->app->instance('projectorion.enabled', true);
        $this->app->singleton(ControlCenterService::class);
        $this->app->singleton(LithiumService::class);
        $this->app->singleton(OrionGroupService::class);
        $this->app->singleton(OrionAnomalyService::class);
    }
}
