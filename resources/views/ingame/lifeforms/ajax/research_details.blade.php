<div id="technologydetails" class="lifeformTech{{ $object->id }}" data-technology-id="{{ $object->id }}">
    <div class="lifeformsprite sprite_large building {{ $object->class_name }}">
        @if (!empty($has_requirements))
            <button class="technology_tree tooltip js_hideTipOnMobile overlay ipiHintable"
                    aria-label="{{ __('t_ingame.ajax_object.open_techtree') }}"
                    data-target="{{ route('techtree.ajax', ['tab' => 1, 'object_id' => $object->id]) }}"
                    data-tooltip-title="{{ __('t_ingame.ajax_object.open_techtree') }}">
                {{ __('t_ingame.ajax_object.techtree') }}
            </button>
        @else
            <button class="technology_tree no_prerequisites tooltip js_hideTipOnMobile overlay ipiHintable"
                    aria-label="{{ __('t_ingame.ajax_object.open_techtree') }}"
                    title="{{ __('t_ingame.ajax_object.no_requirements') }}"
                    data-target="{{ route('techtree.ajax', ['tab' => 1, 'object_id' => $object->id]) }}">
                {{ __('t_ingame.ajax_object.techtree') }}
            </button>
        @endif
    </div>

    <div class="content">
        <button class="close">&times;</button>
        <h3>{!! $title !!}</h3>

        <div class="information">
            <span class="level" data-value="{{ $next_level }}">
                {{ __('t_ingame.ajax_object.level') }} {!! $current_level !!}
            </span>
            <ul class="narrow">
                <li class="build_duration"><strong>{{ __('t_ingame.ajax_object.research_duration') }}</strong>
                    <time class="value tooltip" datetime="{{ $production_datetime }}">{!! $production_time !!}</time>
                </li>
                @if (!empty($required_population))
                    <li class="required_population">
                        <strong>{{ __('t_lifeforms.population') }}:</strong>
                        <span class="value tooltip {{ ($current_population ?? 0) < $required_population ? 'overmark' : '' }}"
                              data-value="{{ $required_population }}"
                              title="{{ number_format($required_population, 0, ',', '.') }} ({{ __('t_lifeforms.research_page.tier_research_header', ['tier' => $required_tier ?? 1]) }})">
                            {{ number_format($required_population, 0, ',', '.') }} ({{ __('t_lifeforms.research_page.tier_research_header', ['tier' => $required_tier ?? 1]) }})
                        </span>
                    </li>
                @endif
            </ul>

            @if (!empty($price))
                <div class="costs">
                    <p>{{ __('t_ingame.ajax_object.required_to_improve') }} {!! $next_level !!} :</p>
                    <ul class="ipiHintable">
                        @if (!empty($price->metal->get()))
                            <li class="resource metal icon sufficient tooltip js_hideTipOnMobile @if ($planet->metal()->get() < $price->metal->get()) insufficient @else sufficient @endif" data-value="{{ $price->metal->get() }}"
                                aria-label="{!! $price->metal->getFormattedLong() !!} {{ __('t_ingame.ajax_object.metal') }}" title="{!! $price->metal->getFormattedLong() !!} {{ __('t_ingame.ajax_object.metal') }}">
                                {!! $price->metal->getFormatted() !!}
                            </li>
                        @endif
                        @if (!empty($price->crystal->get()))
                            <li class="resource crystal icon sufficient tooltip js_hideTipOnMobile @if ($planet->crystal()->get() < $price->crystal->get()) insufficient @else sufficient @endif" data-value="{{ $price->crystal->get() }}"
                                aria-label="{!! $price->crystal->getFormattedLong() !!} {{ __('t_ingame.ajax_object.crystal') }}" title="{!! $price->crystal->getFormattedLong() !!} {{ __('t_ingame.ajax_object.crystal') }}">
                                {!! $price->crystal->getFormatted() !!}
                            </li>
                        @endif
                        @if (!empty($price->deuterium->get()))
                            <li class="resource deuterium icon sufficient tooltip js_hideTipOnMobile @if ($planet->deuterium()->get() < $price->deuterium->get()) insufficient @else sufficient @endif" data-value="{{ $price->deuterium->get() }}"
                                aria-label="{!! $price->deuterium->getFormattedLong() !!} {{ __('t_ingame.ajax_object.deuterium') }}" title="{!! $price->deuterium->getFormattedLong() !!} {{ __('t_ingame.ajax_object.deuterium') }}">
                                {!! $price->deuterium->getFormatted() !!}
                            </li>
                        @endif
                        @if (!empty($price->energy->get()))
                            <li class="resource energy icon sufficient tooltip js_hideTipOnMobile @if ($planet->energy()->get() < $price->energy->get()) insufficient @else sufficient @endif" data-value="{{ $price->energy->get() }}"
                                aria-label="{!! $price->energy->getFormattedLong() !!} {{ __('t_ingame.ajax_object.energy') }}" title="{!! $price->energy->getFormattedLong() !!} {{ __('t_ingame.ajax_object.energy') }}">
                                {!! $price->energy->getFormatted() !!}
                            </li>
                        @endif
                    </ul>
                </div>
            @endif

            <div class="build-it_wrap">
                <button class="upgrade"
                        @if (!$is_unlocked || !$can_afford) disabled @endif
                        data-technology="{{ $object->id }}">
                    <span class="tooltip" title="{{ !$is_unlocked ? __('t_lifeforms.research_page.tech_tree_locked_desc') : (!$can_afford ? __('t_ingame.buildings.not_enough_resources') : '') }}">
                        {{ __('t_ingame.ajax_object.research_btn') }}
                    </span>
                </button>
            </div>
        </div>
    </div>

    <div class="description">
        <div class="txt_box">
            <button class="details tooltip js_hideTipOnMobile overlay"
                    aria-label="{{ __('t_ingame.ajax_object.more_details') }}"
                    title="{{ __('t_ingame.ajax_object.more_details') }}"
                    data-target="{{ route('techtree.ajax', ['tab' => 2, 'object_id' => $object->id]) }}"
                    data-overlay-title="{{ $title }}">
                ?
            </button>
            <span class="text">
                {!! $description !!}
            </span>
        </div>
    </div>
</div>

<script type="text/javascript">
    var planetMoveInProgress = {{ !empty($planet_move_in_progress) ? 'true' : 'false' }};
    var lastBuildingSlot = {
        "showWarning": false,
        "exemptTechnologyIds": [],
        "shouldWarnForTechnologyId": function () { return false; },
        "slotWarning": ""
    };
    var showLifeformBonusCapReached = false;
    var buttonClass = "build-it";
    var pageToReload = "{{ $page_to_reload }}";
    initOverlays();
</script>
