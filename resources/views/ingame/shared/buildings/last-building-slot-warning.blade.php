@php /** @var OGame\Services\PlanetService $planet */ @endphp

<script type="text/javascript">
    var lastBuildingSlot = {
        "showWarning": @if (($planet->getBuildingCount() + 1) >= $planet->getPlanetFieldMax()) true @else false @endif,
        "exemptTechnologyIds": [33, 41],
        "shouldWarnForTechnologyId": function (technologyId) {
            return this.showWarning && this.exemptTechnologyIds.indexOf(Number(technologyId)) === -1;
        },
@if ($planet->isMoon())
        "slotWarning": {!! json_encode(__('t_ingame.buildings.last_slot_warning_moon')) !!}
@else
        "slotWarning": {!! json_encode(__('t_ingame.buildings.last_slot_warning_planet')) !!}
@endif
    };
</script>
