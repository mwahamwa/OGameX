<div id="eventListWrap">
    <div id="eventHeader">
        <a class="close_details eventToggle" href="javascript:toggleEvents();">
        </a>
        <h2>{{ __('Events') }}</h2>
        <h2>{{ __('t_ingame.fleetevents.events') }}</h2>
    </div>
    <table id="eventContent">
        <tbody>
        {{-- Parse the fleet events as separate rows --}}
        @foreach ($fleet_events as $fleet_event)
            @if ($fleet_event->is_union_summary)
                @include ('ingame.fleetevents.eventrow-union', ['fleet_event_row' => $fleet_event])
            @else
                @include ('ingame.fleetevents.eventrow', ['fleet_event_row' => $fleet_event])
            @endif
        @endforeach
        </tbody>
    </table>
    <div id="eventFooter"></div>
</div>
@php
    $eventListLoca = [
        'status' => ['ready' => __('t_ingame.layout.js_time_done')],
        'question' => __('t_ingame.layout.js_question'),
        'error' => __('t_ingame.shared.error'),
        'loading' => __('t_ingame.layout.loading'),
        'notice' => __('t_ingame.buildings.loca_notice'),
        'yes' => __('t_ingame.shared.yes'),
        'no' => __('t_ingame.shared.no'),
        'ok' => __('t_ingame.layout.js_ok'),
        'attention' => __('t_ingame.shared.caution'),
        'outlawWarning' => __('t_ingame.layout.js_outlaw_warning'),
        'lastSlotWarningMoon' => __('t_ingame.layout.js_last_slot_moon'),
        'lastSlotWarningPlanet' => __('t_ingame.layout.js_last_slot_planet'),
        'forcedVacationWarning' => __('t_ingame.layout.js_forced_vacation'),
        'planetMoveBreakUpWarning' => __('t_ingame.buildings.planet_move_warning'),
        'moreDetails' => __('t_ingame.layout.js_more_details'),
        'lessDetails' => __('t_ingame.layout.js_less_details'),
        'planetOrder' => ['lock' => __('t_ingame.layout.js_planet_lock'), 'unlock' => __('t_ingame.layout.js_planet_unlock')],
        'darkMatter' => __('t_ingame.layout.res_dark_matter'),
        'errorNotEnoughDM' => __('t_ingame.alliance.no_dark_matter'),
        'activateItem' => [
            'upgradeItemQuestion' => __('t_ingame.layout.js_activate_item_question'),
            'upgradeItemQuestionHeader' => __('t_ingame.layout.js_activate_item_header'),
        ],
        'LOCA_ALL_NETWORK_ATTENTION' => __('t_ingame.shared.caution'),
        'LOCA_ALL_YES' => __('t_ingame.shared.yes'),
        'LOCA_ALL_NO' => __('t_ingame.shared.no'),
        'redirectMessage' => __('t_ingame.alliance.redirect_confirm'),
    ];
    $recallTitle = __('t_ingame.fleetevents.recall');
    $recallText = __('t_ingame.fleetevents.recall_fleet');
@endphp
<script type="text/javascript">
    var timeDelta = 1713793145000 - (new Date()).getTime();
    window.LocalizationStrings = $.extend(true, window.LocalizationStrings || {}, @json($eventListLoca));
    var LocalizationStrings = window.LocalizationStrings;
    $("a.icon_link.recallFleet").click(function (e) {
        e.preventDefault();
        var fleetId = $(this).attr("data-fleet-id");
        errorBoxDecision(
            "{{ __('Recall') }}",
            "{{ __('Recall fleet') }}",
            "{{ __('Oui') }}",
            "{{ __('Non') }}",
            @json($recallTitle),
            @json($recallText),
            LocalizationStrings.yes,
            LocalizationStrings.no,
            function() {
                $.post(ajaxRecallFleetURI, {fleet_mission_id: fleetId, _token: '{{ csrf_token() }}'}, (data) => {
                    token = data.newAjaxToken

                    if (data.success) {
                        let currentUrl = window.location.href
                        let params = new URLSearchParams(currentUrl)
                        let currentComponent = params.get("component")

                        switch (currentComponent) {
                            case "movement":
                                window.location.reload()
                                return;
                            case "galaxy":
                                if (
                                    submitForm &&
                                    typeof submitForm === "function" &&
                                    typeof galaxy !== "undefined" &&
                                    typeof system !== "undefined"
                                ) {
                                    submitForm();
                                }
                                break;
                        }

                        getAjaxEventbox()
                        refreshFleetEvents()
                    }
                })
            }
        );
        return false;
    });
</script>


