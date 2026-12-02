<?php

namespace Modules\GalacticEvents\Http\Controllers\Admin;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Modules\GalacticEvents\Services\GalacticEventService;
use OGame\Http\Controllers\OGameController;

class GalacticEventsAdminController extends OGameController
{
    /**
     * Shows galactic events management panel.
     */
    public function index(GalacticEventService $galacticEventService): View
    {
        $this->setBodyId('adminGalacticEvents');

        $events = [];
        foreach (GalacticEventService::EVENT_DEFINITIONS as $key => $def) {
            $nameKey = 't_galacticevents.events.' . $key . '.name';
            $descKey = 't_galacticevents.events.' . $key . '.description';
            $bonusKey = 't_galacticevents.events.' . $key . '.bonus_text';

            $events[$key] = [
                'key' => $key,
                'name' => __($nameKey) !== $nameKey ? __($nameKey) : $def['name'],
                'description' => __($descKey) !== $descKey ? __($descKey) : $def['description'],
                'icon' => $def['icon'],
                'bonus_text' => __($bonusKey) !== $bonusKey ? __($bonusKey) : $def['bonus_text'],
                'is_active' => $galacticEventService->isEventActive($key),
            ];
        }

        return view('galacticevents::admin.index', [
            'events' => $events,
        ]);
    }

    /**
     * Toggle or set an event state.
     */
    public function toggle(
        Request $request,
        GalacticEventService $galacticEventService
    ): RedirectResponse {
        $eventKey = (string) $request->input('event_key');
        $durationHours = (int) $request->input('duration_hours', 48);

        if (isset(GalacticEventService::EVENT_DEFINITIONS[$eventKey])) {
            $currentState = $galacticEventService->isEventActive($eventKey);
            $galacticEventService->setEvent($eventKey, !$currentState, $durationHours);
        }

        return redirect()->route('admin.galactic-events.index')->with('success', __('t_galacticevents.status_updated'));
    }
}
