@props(['building', 'build_queue_max', 'is_in_vacation_mode' => false])
@php /** @var OGame\ViewModels\ResearchViewModel $building */ @endphp
<li class="technology {{ $building->object->class_name }} hasDetails tooltip hideTooltipOnMouseenter js_hideTipOnMobile ipiHintable tpd-hideOnClickOutside"
    data-technology="{{ $building->object->id }}"
    data-is-spaceprovider=""
    aria-label="{{ $building->object->title }}"
    data-ipi-hint="ipiTechnology{{ $building->object->class_name }}"
    @if ($building->currently_building)
        data-status="active"
        data-is-spaceprovider=""
        data-progress="26"
        data-start="1713521207"
        data-end="1713604880"
        data-total="61608"
        title="{{ $building->object->title }}<br/>{{ __('t_ingame.buildings.under_construction') }}"
    @elseif ($is_in_vacation_mode)
        data-status="disabled"
        title="{{ $building->object->title }}<br/>{{ __('t_ingame.buildings.vacation_mode_error') }}"
    @elseif (!$building->requirements_met)
        data-status="off"
        title="{{ $building->object->title }}<br/>{{ __('t_ingame.buildings.requirements_not_met') }}"
    @elseif ($building->research_lab_upgrading)
        data-status="disabled"
        title="{{ $building->object->title }}<br/>{{ __('t_ingame.buildings.research_lab_expanding') }}"
    @elseif (!$building->enough_resources)
        data-status="disabled"
        title="{{ $building->object->title }}<br/>{{ __('t_ingame.buildings.not_enough_resources') }}@if (!empty($building->time_until_resources_formatted))<br/>{{ __('t_ingame.buildings.construction_possible_in', ['time' => $building->time_until_resources_formatted]) }}@endif"
    @elseif ($build_queue_max)
        data-status="disabled"
        title="{{ $building->object->title }}<br/>{{ __('t_ingame.buildings.queue_full') }}"
    @else
        data-status="on"
        title="{{ $building->object->title }}"
    @endif
>

                        <span class="icon sprite sprite_small small {{ $building->object->class_name }}">
                            @if ($building->currently_building)
                            @elseif ($is_in_vacation_mode)
                            @elseif (!$building->requirements_met)
                            @elseif ($building->research_lab_upgrading)
                            @elseif (!$building->enough_resources)
                            @elseif ($build_queue_max)
                            @else
                                <button
                                        class="upgrade tooltip hideOthers js_hideTipOnMobile"
                                        aria-label="{{ __('t_ingame.buildings.expand_button', ['title' => $building->object->title, 'level' => $building->current_level + 1]) }}" title="{{ __('t_ingame.buildings.expand_button', ['title' => $building->object->title, 'level' => $building->current_level + 1]) }}"
                                        data-technology="{{ $building->object->id }}" data-is-spaceprovider="">
                                </button>
                                <button
                                        class="buildmulti tooltip js_hideTipOnMobile"
                                        title="+5 ({{ $building->object->title }})"
                                        data-technology="{{ $building->object->id }}">+5
                                </button>
                            @endif
                            @if ($building->currently_building)
                                <span class="targetlevel" data-value="{{ $building->current_level + 1 }}" data-bonus="{{ $building->bonus_level > 0 ? '(+' . $building->bonus_level . ')' : '0' }}">{{ $building->current_level + 1 }}</span>
                                <div class="cooldownBackground"></div>
                                <time-counter><time class="countdown researchCountdown" id="countdownbuildingDetails" data-segments="2">...</time></time-counter>
                            @endif
                            <span class="level" data-value="{{ $building->current_level }}" data-bonus="{{ $building->bonus_level > 0 ? '(+' . $building->bonus_level . ')' : '0' }}">
                            <span class="stockAmount">{{ $building->current_level }}</span>
                            <span class="bonus">@if($building->bonus_level > 0)(+{{ $building->bonus_level }})@endif</span>
                            </span>
                        </span>
</li>