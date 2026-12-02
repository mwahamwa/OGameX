<?php

namespace OGame\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use OGame\Services\PlanetMoveService;
use OGame\Services\PlayerService;
use Throwable;

class GlobalGame
{
    /**
     * Laravel route names that only read game state (technology detail popups).
     * These requests skip the heavy update cycle to respond instantly.
     * They serve the technologyDetails panel which only displays info.
     *
     * @var string[]
     */
    private const READ_ONLY_AJAX_ROUTES = [
        'resources.ajax',
        'facilities.ajax',
        'facilities.wreckfieldstatus',
        'facilities.destroy-rockets-overlay',
        'research.ajax',
        'shipyard.ajax',
        'defense.ajax',
        'lifeforms.buildings.ajax',
        'lifeforms.research.ajax',
        'techtree.ajax',
        'directives.layer',
        'fleet.eventbox.fetch',
        'fleet.eventlist.fetch',
        'fleet.eventlist.checkevents',
        'fleet.templates.index',
        'fleet.dispatch.checktarget',
        'fleet.union.available',
        'fleet.federation.overlay',
        'buddies.online',
        'messages.ajax.gettabcontents',
        'messages.ajax.getmessage',
        'messages.share.overlay',
        'galaxy.ajax',
        'galaxy.missile-attack.overlay',
        'jumpgate.index',
        'alliance-depot.index',
        'alliance.ajax.create',
        'alliance.ajax.overview',
        'alliance.ajax.management',
        'alliance.ajax.broadcast',
        'alliance.ajax.applications',
        'alliance.ajax.classes',
        'alliance.ajax.new-application',
        'alliance.ajax.handleapplication',
        'highscore.ajax',
        'search.overlay',
        'search.ajax',
        'notes.view',
        'planetabandon.overlay',
        'changenick.overlay',
        'payment.overlay',
        'payment.iframesrc',
        'serversettings.overlay',
        'premium.ajax',
    ];

    /**
     * Handle an incoming request.
     *
     * @param Request $request
     * @param Closure $next
     * @return mixed
     * @throws Throwable
     */
    public function handle(Request $request, Closure $next): mixed
    {
        if (Auth::check()) {
            $user = $request->user();
            if ($user === null) {
                return $next($request);
            }

            // Load current player and make it available as a request singleton via PlayerService.
            $player = resolve(PlayerService::class, ['player_id' => $user->id]);

            /** @var PlayerService $player */
            app()->instance(PlayerService::class, $player);

            // Check if current planet change querystring parameter exists, if so, change current planet.
            if (!empty($request->query('cp'))) {
                $player->setCurrentPlanetId((int)$request->query('cp'));
            }

            // For read-only AJAX requests (technologyDetails popup), skip the heavy update cycle
            // entirely. These requests only display info; they do not mutate game state.
            if ($this->isReadOnlyAjaxRequest($request)) {
                return $next($request);
            }

            // Update player and planet state, guarded against transient concurrency / lock contention.
            try {
                // Update player.
                $player->update();

                // Update current planet of player.
                $player->planets->current()->update();

                // Update all fleet missions of player that are associated with any of the player's planets.
                $player->updateFleetMissions();
            } catch (Throwable $e) {
                // Log warning and allow request to proceed without fatal 500
                Log::warning('Transient concurrency exception in GlobalGame update cycle: ' . $e->getMessage(), [
                    'user_id' => $user->id,
                    'route' => $request->route()?->getName(),
                ]);
            }

            // Process any due planet moves.
            $planetMoveService = resolve(PlanetMoveService::class);
            $planetMoveService->processDueMoves();

            // Share planet_move_in_progress for all views.
            $activeMove = $planetMoveService->getActiveMoveForPlanet($player->planets->current());
            view()->share('planet_move_in_progress', $activeMove !== null);
        }

        return $next($request);
    }

    /**
     * Determines whether the incoming request is a read-only AJAX action that does not
     * need a full game-state update (resources, queues, fleet missions).
     *
     * Detection is based on the matched Laravel route name. The technologyDetails popup
     * fires a GET request to routes like resources.ajax, research.ajax, etc., sending
     * only a `technology` query parameter — no state is mutated.
     */
    private function isReadOnlyAjaxRequest(Request $request): bool
    {
        if (!$request->ajax() && !$request->wantsJson() && !$request->has('ajax')) {
            return false;
        }

        $routeName = $request->route()?->getName() ?? '';
        return in_array($routeName, self::READ_ONLY_AJAX_ROUTES, true);
    }
}
