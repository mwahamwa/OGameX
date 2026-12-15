@php /** @var OGame\Services\PlayerService $currentPlayer */ @endphp
@php /** @var OGame\Services\SettingsService $settings */ @endphp
        <!DOCTYPE html>
<html lang="{{ app()->getLocale() }}">
<head>
    <!--
     ===========================================
       ____   _____                     __   __
      / __ \ / ____|                    \ \ / /
     | |  | | |  __  __ _ _ __ ___   ___ \ V /
     | |  | | | |_ |/ _` | '_ ` _ \ / _ \ > <
     | |__| | |__| | (_| | | | | | |  __// . \
      \____/ \_____|\__,_|_| |_| |_|\___/_/ \_\
     ===========================================

     Powered by OGameX - Explore the universe! Conquer your enemies!
     GitHub: https://github.com/lanedirt/OGameX
     Version: {{ \OGame\Facades\GitInfoUtil::getAppVersionBranchCommit() }}

    This application is released under the MIT License. For more details, visit the GitHub repository.
    -->
    <!-- CSRF Token -->
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=5.0"/>
    <meta name="robots" content="noindex,nofollow,noarchive,nosnippet"/>
    <link rel="apple-touch-icon" href="/img/icons/20da7e6c416e6cd5f8544a73f588e5.png"/>
    <link rel="manifest" href="/manifest.webmanifest"/>
    <meta name="mobile-web-app-capable" content="yes"/>
    <meta name="apple-mobile-web-app-capable" content="yes"/>
    <meta name="apple-mobile-web-app-status-bar-style" content="black-translucent"/>
    <meta name="theme-color" content="#0d1014"/>
    <meta http-equiv="Content-Type" content="text/html; charset=utf-8"/>
    <meta http-equiv="Language" content="{{ app()->getLocale() }}"/>
    <meta name="ogame-session" content="3c442273a6de4c8f79549e78f4c3ca50e7ea7580"/>
    <meta name="ogame-version" content="{{ \OGame\Facades\GitInfoUtil::getAppVersion() }}"/>
    <meta name="ogame-timestamp" content="1513426692"/>
    <meta name="ogame-universe" content="s1"/>
    <meta name="ogame-universe-name" content="Home"/>
    <meta name="ogame-universe-speed" content="{{ $settings->economySpeed() }}"/>
    <meta name="ogame-universe-speed-fleet" content="{{ $settings->fleetSpeed() }}"/>
    <meta name="ogame-language" content="{{ app()->getLocale() }}"/>
    <meta name="ogame-donut-galaxy" content="1"/>
    <meta name="ogame-donut-system" content="1"/>
    <meta name="ogame-player-id" content="{{ $currentPlayer->getId() }}"/>
    <meta name="ogame-player-name" content="{{ $currentPlayer->getUsername(false) }}"/>
    @php
        $currentAlliance = $currentPlayer->getAlliance();
    @endphp
    <meta name="ogame-alliance-id" content="{{ $currentAlliance?->id ?? '' }}"/>
    <meta name="ogame-alliance-name" content="{{ $currentAlliance?->alliance_name ?? '' }}"/>
    <meta name="ogame-alliance-tag" content="{{ $currentAlliance?->alliance_tag ?? '' }}"/>
    <meta name="ogame-planet-id" content="{{ $currentPlanet->getPlanetId() }}"/>
    <meta name="ogame-planet-name" content="{{ $currentPlanet->getPlanetName() }}"/>
    <meta name="ogame-planet-coordinates" content="{{ $currentPlanet->getPlanetCoordinates()->asString() }}"/>
    <meta name="ogame-planet-type" content="{{ $currentPlanet->isMoon() ? 'moon' : 'planet' }}"/>

    <title>{{ config('app.name', 'Laravel') }}</title>

    <script type="text/javascript">
        var isMobile = false;
        var isMobileApp = false;
        var isMobileOnly = false;
        var mobile = false;
        window.isMobile = false;
        window.isMobileApp = false;
        window.isMobileOnly = false;
        window.mobile = false;
        var constants = {
            "espionage": 6,
            "missleattack": 10,
            "discover": 18,
            "lifeformEnabled": true,
            "language": "{{ app()->getLocale() }}",
            "name": "144"
        };
        window.constants = constants;
    </script>

    @vite(['resources/css/ingame.css', 'resources/js/ingame.js'])

    <script type="text/javascript">
        // Define timerHandler globally to prevent simpleCountdown errors
        if (!window.timerHandler) {
            window.timerHandler = {
                timers: [],
                callbacks: [],
                register: function(timer) {
                    this.timers.push(timer);
                },
                unregister: function(timer) {
                    var index = this.timers.indexOf(timer);
                    if (index > -1) {
                        this.timers.splice(index, 1);
                    }
                },
                appendCallback: function(callback) {
                    this.callbacks.push(callback);
                    return this.callbacks.length - 1;
                },
                removeCallback: function(index) {
                    if (typeof index === 'number' && index >= 0 && index < this.callbacks.length) {
                        this.callbacks[index] = null;
                    } else if (typeof index === 'function') {
                        var i = this.callbacks.indexOf(index);
                        if (i > -1) this.callbacks[i] = null;
                    }
                },
                init: function() {
                    // Initialize timer handler
                },
                stop: function() {
                    // Stop all timers
                }
            };
        }

        // Define LocalizationStrings for time formatting
        if (!window.LocalizationStrings) {
            window.LocalizationStrings = {
                timeunits: {
                    short: {
                        day: '{{ __('t_ingame.time.short_day') }}',
                        hour: '{{ __('t_ingame.time.short_hour') }}',
                        minute: '{{ __('t_ingame.time.short_minute') }}',
                        second: '{{ __('t_ingame.time.short_second') }}'
                    },
                    long: {
                        day: '{{ __('t_ingame.time.day') }}',
                        hour: '{{ __('t_ingame.time.hour') }}',
                        minute: '{{ __('t_ingame.time.minute') }}',
                        second: '{{ __('t_ingame.time.second') }}'
                    }
                }
            };
        }
        window.LocalizationStrings.close = @json(__('t_ingame.layout.close'));
        window.LocalizationStrings.menu = @json(__('t_ingame.layout.menu'));
        window.LocalizationStrings.attention = @json(__('t_ingame.shared.caution'));
        window.LocalizationStrings.yes = @json(__('t_ingame.shared.yes'));
        window.LocalizationStrings.no = @json(__('t_ingame.shared.no'));
        window.LocalizationStrings.ok = @json(__('t_ingame.layout.js_ok'));
        window.LocalizationStrings.error = @json(__('t_ingame.shared.error'));
        window.LocalizationStrings.confirm_demolish = @json(__('t_ingame.layout.demolish_confirm'));

        var token = "{{ csrf_token() }}";
        window.token = token;
        var darkMatter = {{ (int) ($resources['darkmatter']['amount'] ?? 0) }};
        window.darkMatter = darkMatter;
        var planetMoveInProgress = {{ !empty($planet_move_in_progress) ? 'true' : 'false' }};
        window.planetMoveInProgress = planetMoveInProgress;
        var inventoryObj;
        if (typeof initEmpireEquipment !== "function") {
            $.holdReady(true);
            var s = setInterval(function () {
                if (typeof initEmpireEquipment === "function") {
                    $.holdReady(false);
                    clearInterval(s);
                }
            }, 50);
        }
    </script>

    <script type="text/javascript">
        // Auto-detect client hardware & display profile
        (function () {
            try {
                var isMobile = (window.matchMedia && window.matchMedia('(max-width: 768px)').matches) ||
                               ('ontouchstart' in window) ||
                               (navigator.maxTouchPoints > 0);
                var isLowEnd = (navigator.hardwareConcurrency && navigator.hardwareConcurrency <= 4);
                if (isMobile || isLowEnd) {
                    document.documentElement.classList.add('device-eco');
                    document.addEventListener('DOMContentLoaded', function () {
                        if (document.body) {
                            document.body.classList.add('device-eco');
                        }
                    });
                }
            } catch (e) {}
        })();
    </script>
</head>
<body id="{{ !empty($body_id) ? $body_id : 'ingamepage' }}" class="ogame lang-{{ app()->getLocale() }} default no-touch">
<div id="initial_welcome_dialog" title="{{ __('t_ingame.welcome_dialog.title') }}" style="display: none;">
    {!! __('t_ingame.welcome_dialog.body') !!}
</div>
@if ($currentPlayer->isAdmin() || !empty($isImpersonating))
    @include ('ingame.layouts.admin-menu', ['currentPlayer' => $currentPlayer, 'isImpersonating' => $isImpersonating ?? false, 'impersonateLeaveUrl' => $impersonateLeaveUrl ?? null])
@endif
<div id="pageContent">
    <div id="mobileDrawerBackdrop"></div>
    <div id="mobileHeaderBar">
        <button type="button" id="mobileNavToggle" class="mobile-nav-btn" aria-label="Toggle Navigation Menu">
            <span>&equiv; {{ __('t_ingame.layout.menu') }}</span>
        </button>
        <div class="mobile-planet-summary">
            <span class="planet-name">{!! $currentPlanet->getPlanetName() !!}</span>
            <span class="planet-coords">[{!! $currentPlanet->getPlanetCoordinates()->asString() !!}]</span>
        </div>
        <button type="button" id="mobilePlanetsToggle" class="mobile-nav-btn" aria-label="Toggle Planet List">
            <span>{{ $currentPlayer->planets->planetCount() }}/{{ $currentPlayer->getMaxPlanetAmount() }}</span>
        </button>
    </div>
    <div id="top">
        <div id="pageReloader" onclick="javascript: redirectOverview();"></div>
        <div id="headerbarcomponent" class="">
            <div id="bar">
                <ul>
                    <li id="playerName">
                        {{ __('t_ingame.layout.player') }}:
                        <selected-language-icon
                                style="background-image: url('/img/flags/a176fcd6f3e3de2bed6a73a8b1d5e7.png');"></selected-language-icon>

                        @if($currentPlayer->getHonorRankCssClass() !== null)
                            <span class="honorRank {{ $currentPlayer->getHonorRankCssClass() }} tooltip js_hideTipOnMobile" title="{{ $currentPlayer->getHonorRankTitle() }}"></span>
                        @endif

                        <span class="textBeefy">
                                <a href="{{ route('changenick.overlay') }}"
                                   class="overlay textBeefy{{ $currentPlayer->isOutlaw() ? ' status_abbr_outlaw' : '' }}"
                                   data-overlay-title="{{ __('t_ingame.layout.change_player_name') }}"
                                   data-overlay-popup-width="400"
                                   data-overlay-popup-height="200"
                                >
                                    {!! $currentPlayer->getUsername() !!}
                                </a>
                            </span>
                    </li>
                    <li>
                        <a href="{{ route('highscore.index') }}" accesskey="h">{{ __('t_ingame.layout.highscore') }} ({{ $highscoreRank }})</a>
                    </li>
                    <li>
                        <a href="{{ route('profile.index') }}" accesskey="">{{ __('t_ingame.layout.profile') }}</a>
                    </li>
                    <li>
                        <a href="{{ Route::has('dailytasks.index') ? route('dailytasks.index') : route('quests.index') }}" accesskey="">{{ __('t_ingame.layout.quests') }}</a>
                    </li>
                    <li>
                        <a href="{{ route('halloffame.index') }}" accesskey="">{{ __('t_ingame.layout.hall_of_fame') }}</a>
                    </li>
                    <li>
                        <a href="{{ route('notes.overlay') }}"
                           class="overlay" data-overlay-title="{{ __('t_ingame.layout.notes_overlay_title') }}"
                           data-overlay-class="notices"
                           data-overlay-popup-width="750"
                           data-overlay-popup-height="480"
                           accesskey="">
                            {{ __('t_ingame.layout.notes') }}</a>
                    </li>
                    <li>
                        <a class=""
                           accesskey=""
                           href="{{ route('buddies.index') }}"
                        >
                            {{ __('t_ingame.layout.buddies') }}@if($buddyRequestCount > 0) <span style="color: white;">({{ $buddyRequestCount }})</span>@endif</a>
                    </li>
                    <li><a class="overlay"
                           href="{{ route('search.overlay') }}"
                           data-overlay-title="{{ __('t_ingame.layout.search_overlay_title') }}"
                           data-overlay-close="__default closeSearch"
                           data-overlay-class="search"
                           accesskey="">{{ __('t_ingame.layout.search') }}</a>
                    </li>
                    <li><a href="{{ route('options.index') }}" accesskey="">{{ __('t_ingame.layout.options') }}</a></li>
                    <li><a href="#">{{ __('t_ingame.layout.support') }}</a></li>
                    <li>
                        <a href="{{ route('logout') }}" onclick="event.preventDefault();
                                                     document.getElementById('logout-form').submit();">{{ __('t_ingame.layout.log_out') }}</a>

                        <form id="logout-form" action="{{ route('logout') }}" method="POST"
                              style="display: none;">
                            {{ csrf_field() }}
                        </form>
                    </li>
                    <li class="OGameClock">{{ \Carbon\Carbon::now()->format('d.m.Y H:i:s') }}</li>
                </ul>
            </div>
        </div>
        <div id="resourcesbarcomponent" class="">
            <div id="resources">

                <div class="resource_tile metal">
                    <div id="metal_box" class="metal tooltipHTML resource ipiHintable tpd-hideOnClickOutside"
                         title="{{ __('t_ingame.layout.res_metal') }}|<table class=&quot;resourceTooltip&quot;><tr><th>{{ __('t_ingame.layout.res_available') }}:</th><td><span class=&quot;&quot;>{!! $resources['metal']['amount_formatted'] !!}</span></td></tr><tr><th>{{ __('t_ingame.layout.res_storage_capacity') }}</th><td><span class=&quot;&quot;>{!! $resources['metal']['storage_formatted'] !!}</span></td></tr><tr><th>{{ __('t_ingame.layout.res_current_production') }}:</th><td><span class=&quot;undermark&quot;>+{!! $resources['metal']['production_hour_formatted'] !!}</span></td></tr><tr><th>{{ __('t_ingame.layout.res_den_capacity') }}:</th><td><span class=&quot;middlemark&quot;>0</span></td></tr></table>"
                         data-shop-url="{{ route('shop.index') }}"
                         data-ipi-hint="ipiResourcemetal">
                        <div class="resourceIcon metal"></div>
                        <span class="value">
                        <span id="resources_metal"
                              class="{{ $resources['metal']['storage_almost_full'] ? 'middlemark' : '' }}{{ $resources['metal']['amount'] >= $resources['metal']['storage'] ? 'overmark' : '' }}"
                              data-raw="{!! $resources['metal']['amount'] !!}">{!! $resources['metal']['amount_formatted'] !!}</span>
                    </span>
                    </div>
                </div>
                <div class="resource_tile crystal">
                    <div id="crystal_box" class="crystal tooltipHTML resource ipiHintable tpd-hideOnClickOutside"
                         title="{{ __('t_ingame.layout.res_crystal') }}|<table class=&quot;resourceTooltip&quot;><tr><th>{{ __('t_ingame.layout.res_available') }}:</th><td><span class=&quot;&quot;>{!! $resources['crystal']['amount_formatted'] !!}</span></td></tr><tr><th>{{ __('t_ingame.layout.res_storage_capacity') }}</th><td><span class=&quot;&quot;>{!! $resources['crystal']['storage_formatted'] !!}</span></td></tr><tr><th>{{ __('t_ingame.layout.res_current_production') }}:</th><td><span class=&quot;undermark&quot;>+{!! $resources['crystal']['production_hour_formatted'] !!}</span></td></tr><tr><th>{{ __('t_ingame.layout.res_den_capacity') }}:</th><td><span class=&quot;middlemark&quot;>0</span></td></tr></table>"
                         data-shop-url="{{ route('shop.index') }}"
                         data-ipi-hint="ipiResourcecrystal">
                        <div class="resourceIcon crystal"></div>
                        <span class="value">
                        <span id="resources_crystal"
                              class="{{ $resources['crystal']['storage_almost_full'] ? 'middlemark' : '' }}{{ $resources['crystal']['amount'] >= $resources['crystal']['storage'] ? 'overmark' : '' }}"
                              data-raw="{!! $resources['crystal']['amount'] !!}">{!! $resources['crystal']['amount_formatted'] !!}</span>
                    </span>
                    </div>
                </div>
                <div class="resource_tile deuterium">
                    <div id="deuterium_box" class="deuterium tooltipHTML resource ipiHintable tpd-hideOnClickOutside"
                         title="{{ __('t_ingame.layout.res_deuterium') }}|<table class=&quot;resourceTooltip&quot;><tr><th>{{ __('t_ingame.layout.res_available') }}:</th><td><span class=&quot;&quot;>{!! $resources['deuterium']['amount_formatted'] !!}</span></td></tr><tr><th>{{ __('t_ingame.layout.res_storage_capacity') }}</th><td><span class=&quot;&quot;>{!! $resources['deuterium']['storage_formatted'] !!}</span></td></tr><tr><th>{{ __('t_ingame.layout.res_current_production') }}:</th><td><span class=&quot;undermark&quot;>+{!! $resources['deuterium']['production_hour_formatted'] !!}</span></td></tr><tr><th>{{ __('t_ingame.layout.res_den_capacity') }}:</th><td><span class=&quot;middlemark&quot;>0</span></td></tr></table>"
                         data-shop-url="{{ route('shop.index') }}"
                         data-ipi-hint="ipiResourcedeuterium">
                        <div class="resourceIcon deuterium"></div>
                        <span class="value">
                        <span id="resources_deuterium"
                              class="{{ $resources['deuterium']['storage_almost_full'] ? 'middlemark' : '' }}{{ $resources['deuterium']['amount'] >= $resources['deuterium']['storage'] ? 'overmark' : '' }}"
                              data-raw="{!! $resources['deuterium']['amount'] !!}">{!! $resources['deuterium']['amount_formatted'] !!}</span>
                    </span>
                    </div>
                </div>
                <div class="resource_tile energy">
                    <div id="energy_box" class="energy tooltipHTML resource ipiHintable tpd-hideOnClickOutside"
                         title="{{ __('t_ingame.layout.res_energy') }}|<table class=&quot;resourceTooltip&quot;><tr><th>{{ __('t_ingame.layout.res_available') }}:</th><td><span class=&quot;&quot;>{!! $resources['energy']['amount_formatted'] !!}</span></td></tr><tr><th>{{ __('t_ingame.layout.res_current_production') }}:</th><td><span class=&quot;undermark&quot;>+{!! $resources['energy']['production_formatted'] !!}</span></td></tr><tr><th>{{ __('t_ingame.layout.res_consumption') }}</th><td><span class=&quot;overmark&quot;>-{!! $resources['energy']['consumption_formatted'] !!}</span></td></tr></table>"
                         data-ipi-hint="ipiResourceenergy">
                        <div class="resourceIcon energy"></div>
                        <span class="value">
                        <span id="resources_energy" class="{{ $resources['energy']['amount'] < 0 ? 'overmark' : '' }}"
                              data-raw="{!! $resources['energy']['amount'] !!}">{!! $resources['energy']['amount_formatted'] !!}</span>
                    </span>
                    </div>
                </div>
                <div class="resource_tile population">
                    <div id="population_box" class="population tooltipHTML resource ipiHintable tpd-hideOnClickOutside"
                         title="{{ __('t_lifeforms.resources.population') }}|<table class=&quot;resourceTooltip&quot;><tr><th>{{ __('t_lifeforms.resources.available') }}:</th><td><span class=&quot;{{ $resources['population']['hungry'] > 0 ? 'overmark' : 'undermark' }}&quot;>{!! $resources['population']['amount_formatted'] !!}</span></td></tr><tr><th>{{ __('t_lifeforms.resources.living_space') }}:</th><td><span class=&quot;&quot;>{!! $resources['population']['living_space_formatted'] !!}</span></td></tr><tr><th>{{ __('t_lifeforms.resources.satisfied') }}:</th><td><span class=&quot;undermark&quot;>{!! $resources['population']['satisfied_formatted'] !!}</span></td></tr><tr><th>{{ __('t_lifeforms.resources.hungry') }}:</th><td><span class=&quot;overmark&quot;>{!! $resources['population']['hungry_formatted'] !!}</span></td></tr><tr><th>{{ __('t_lifeforms.resources.growth_rate') }}:</th><td><span class=&quot;&quot;>{!! $resources['population']['growth'] > 0 ? ('+' . $resources['population']['growth_formatted'] . '/h') : '&plusmn;0/h' !!}</span></td></tr><tr><th>{{ __('t_lifeforms.resources.bunker_space') }}:</th><td><span class=&quot;middlemark&quot;>{!! $resources['population']['bunker_formatted'] !!}</span></td></tr></table>"
                         data-ipi-hint="ipiResourcepopulation">
                        <div class="resourceIcon population"></div>
                        <span class="value">
                        <span id="resources_population" data-raw="{!! $resources['population']['amount'] !!}" class="{{ $resources['population']['hungry'] > 0 ? 'overmark' : '' }}">{!! $resources['population']['amount_formatted'] !!}</span>
                    </span>
                    </div>
                </div>
                <div class="resource_tile food">
                    <div id="food_box" class="food tooltipHTML resource ipiHintable tpd-hideOnClickOutside"
                         title="{{ __('t_lifeforms.resources.food') }}|<table class=&quot;resourceTooltip&quot;><tr><th>{{ __('t_lifeforms.resources.available') }}:</th><td><span class=&quot;&quot;>{!! $resources['food']['amount_formatted'] !!}</span></td></tr><tr><th>{{ __('t_lifeforms.resources.storage_capacity') }}:</th><td><span class=&quot;&quot;>{!! $resources['food']['storage_formatted'] !!}</span></td></tr><tr><th>{{ __('t_lifeforms.resources.overproduction') }}:</th><td><span class=&quot;undermark&quot;>{!! $resources['food']['production_hour'] > 0 ? ('+' . $resources['food']['production_hour_formatted']) : '0' !!}</span></td></tr><tr><th>{{ __('t_lifeforms.resources.consumption') }}:</th><td><span class=&quot;overmark&quot;>-{!! $resources['food']['consumption_hour_formatted'] !!}</span></td></tr><tr><th>{{ __('t_lifeforms.resources.consumed_in') }}:</th><td><span class=&quot;overmark timeTillFoodRunsOut&quot;>{!! $resources['food']['time_left_formatted'] !!}</span></td></tr></table>"
                         data-ipi-hint="ipiResourcefood">
                        <div class="resourceIcon food"></div>
                        <span class="value">
                        <span id="resources_food" data-raw="{!! $resources['food']['amount'] !!}" class="{{ $resources['food']['amount'] <= 0 ? 'overmark' : '' }}">{!! $resources['food']['amount_formatted'] !!}</span>
                    </span>
                    </div>
                </div>
                @moduleSlot('header.resources')
                <div class="resource_tile darkmatter">
                    <div id="darkmatter_box" class="darkmatter tooltipHTML resource ipiHintable tpd-hideOnClickOutside"
                         title="{{ __('t_ingame.layout.res_dark_matter') }}|<table class=&quot;resourceTooltip&quot;><tr><th>{{ __('t_ingame.layout.res_available') }}:</th><td><span class=&quot;&quot;>{!! $resources['darkmatter']['amount_formatted'] !!}</span></td></tr></table>"
                         data-tooltip-button="{{ __('t_ingame.layout.res_purchase_dm') }}" data-ipi-hint="ipiResourcedarkmatter"
                         onclick="window.location.href='{{ Route::has('darkmatter.index') ? route('darkmatter.index') : route('premium.index') }}';" style="cursor: pointer;">
                        <a href="{{ Route::has('darkmatter.index') ? route('darkmatter.index') : route('premium.index') }}" class="overlay">
                            <img src="/img/icons/401d1a91ff40dc7c8acfa4377d3d65.gif">
                            <div class="resourceIcon darkmatter"></div>
                        </a>
                        <span class="value">
                            <span id="resources_darkmatter" data-raw="{!! $resources['darkmatter']['amount'] !!}" class="overlay">{!! $resources['darkmatter']['amount_formatted'] !!}</span>
                        </span>
                    </div>
                </div>
            </div>
        </div>
        <div id="commandercomponent" class="">
            <div id="lifeform" class="fleft">
                @php
                    $lifeformId = isset($currentLifeform) && $currentLifeform->lifeform_type->value > 0 ? $currentLifeform->lifeform_type->value : 0;
                    $lifeformName = isset($currentLifeform) && $currentLifeform->lifeform_type->value > 0 ? $currentLifeform->lifeform_type->getName() : __('t_lifeforms.title');
                @endphp
                <a href="{{ route('lifeforms.index') }}" class="tooltipHTML js_hideTipOnMobile ipiHintable"
                   title="{{ $lifeformName }}|{{ __('t_ingame.layout.lifeform_manager') }}" data-ipi-hint="ipiLifeformSettings">
                    <div class="lifeform-item-icon small lifeform{{ $lifeformId }}"></div>
                </a>
            </div>
            <div id="characterclass" class="fleft">
                @php
                    $userClass = $currentPlayer->getUser()->getCharacterClassEnum();
                    $classTitle = __('t_ingame.layout.class_none');
                    $classIcon = 'none';
                    $classBonuses = [];

                    if ($userClass) {
                        $classTitle = __('t_ingame.layout.class_selected', ['name' => $userClass->getName()]);
                        $classIcon = $userClass->getMachineName();
                        $classBonuses = $userClass->getBonuses();
                    }
                @endphp
                <a href="{{ route('characterclass.index') }}"
                   class="tooltipHTML js_hideTipOnMobile ipiHintable"
                   title="{{ $classTitle }}|@if($classBonuses){{ implode('<br>', $classBonuses) }}@else {{ __('t_ingame.layout.class_click_select') }}@endif"
                   data-ipi-hint="ipiCharacterclassSettings">
                    <div class="sprite characterclass medium {{ $classIcon }}"></div>
                </a>
            </div>
            @php
                $activeOfficersCount = ($currentPlayer->hasCommander() ? 1 : 0)
                    + ($currentPlayer->hasAdmiral() ? 1 : 0)
                    + ($currentPlayer->hasEngineer() ? 1 : 0)
                    + ($currentPlayer->hasGeologist() ? 1 : 0)
                    + ($currentPlayer->hasTechnocrat() ? 1 : 0);
            @endphp
            <div id="officers" class="{{ $activeOfficersCount === 5 ? 'all' : ($activeOfficersCount > 0 ? 'one' : '') }} fright">
                <a href="{{ route('premium.index', ['openDetail' => 2]) }}"
                   onclick="if (typeof showOfficerDetail === 'function') { showOfficerDetail('2'); return false; }"
                   class="tooltipHTML commander js_hideTipOnMobile {{ $currentPlayer->hasCommander() ? 'on' : '' }}"
                   title="{!! __('t_ingame.premium.hire_commander_tooltip') !!}">
                    <img src="/img/layout/pixel.gif" width="30" height="30">
                </a>
                <a href="{{ route('premium.index', ['openDetail' => 3]) }}"
                   onclick="if (typeof showOfficerDetail === 'function') { showOfficerDetail('3'); return false; }"
                   class="tooltipHTML admiral js_hideTipOnMobile {{ $currentPlayer->hasAdmiral() ? 'on' : '' }}"
                   title="{!! __('t_ingame.premium.hire_admiral_tooltip') !!}">
                    <img src="/img/layout/pixel.gif" width="30" height="30">
                </a>
                <a href="{{ route('premium.index', ['openDetail' => 4]) }}"
                   onclick="if (typeof showOfficerDetail === 'function') { showOfficerDetail('4'); return false; }"
                   class="tooltipHTML engineer js_hideTipOnMobile {{ $currentPlayer->hasEngineer() ? 'on' : '' }}"
                   title="{!! __('t_ingame.premium.hire_engineer_tooltip') !!}">
                    <img src="/img/layout/pixel.gif" width="30" height="30">
                </a>
                <a href="{{ route('premium.index', ['openDetail' => 5]) }}"
                   onclick="if (typeof showOfficerDetail === 'function') { showOfficerDetail('5'); return false; }"
                   class="tooltipHTML geologist js_hideTipOnMobile {{ $currentPlayer->hasGeologist() ? 'on' : '' }}"
                   title="{!! __('t_ingame.premium.hire_geologist_tooltip') !!}">
                    <img src="/img/layout/pixel.gif" width="30" height="30">
                </a>
                <a href="{{ route('premium.index', ['openDetail' => 6]) }}"
                   onclick="if (typeof showOfficerDetail === 'function') { showOfficerDetail('6'); return false; }"
                   class="tooltipHTML technocrat js_hideTipOnMobile {{ $currentPlayer->hasTechnocrat() ? 'on' : '' }}"
                   title="{!! __('t_ingame.premium.hire_technocrat_tooltip') !!}">
                    <img src="/img/layout/pixel.gif" width="30" height="30">
                </a>
            </div>
        </div>
        <div id="newmessagesindicatorcomponent" class="">
            <a class="messagesIndicator tooltipBottom @if($unreadMessagesCount > 0) new @endif js_hideTipOnMobile"
               href="{{ route('messages.index') }}"
               title="{{ $unreadMessagesCount }} {{ __('t_ingame.layout.unread_messages') }}"
               data-new-messages="{{ $unreadMessagesCount }}"
               style="display: block; text-decoration: none;">
                <span class="newCount new_msg_count totalMessages news @if($unreadMessagesCount === 0) noMessage @endif"
                      @if($unreadMessagesCount === 0) style="display: none;" @endif
                      data-new-messages="{{ $unreadMessagesCount }}">{{ $unreadMessagesCount }}</span>
            </a>
            <a class="chatIndicator tooltipBottom @if($unreadChatCount > 0) new @endif js_hideTipOnMobile"
               href="{{ route('chat.index') }}"
               title="{{ $unreadChatCount }} {{ __('t_ingame.layout.unread_messages') }}"
               data-new-messages="{{ $unreadChatCount }}"
               style="display: block; text-decoration: none;">
                <span class="newCount new_msg_count totalChatMessages @if($unreadChatCount === 0) noMessage @endif"
                      @if($unreadChatCount === 0) style="display: none;" @endif
                      data-new-messages="{{ $unreadChatCount }}">{{ $unreadChatCount }}</span>
            </a>
        </div>
        <div id="notificationbarcomponent" class="">
            <div id="message-wrapper">
                <div id="messages_collapsed">
                    <div id="eventboxFilled" class="eventToggle" style="display: none;">
                        <a id="js_eventDetailsClosed" class="tooltipRight js_hideTipOnMobile"
                           href="javascript:void(0);"
                           title="{{ __('t_ingame.layout.js_more_details') }}"></a>
                        <a id="js_eventDetailsOpen" class="tooltipRight open js_hideTipOnMobile"
                           href="javascript:void(0);"
                           title="{{ __('t_ingame.layout.js_less_details') }}"></a>


                    </div>
                    <div id="eventboxLoading" class="textCenter textBeefy" style="display: block;">
                        <img height="16" width="16"
                             src="/img/icons/3f9884806436537bdec305aa26fc60.gif"/>{{ __('t_ingame.layout.loading') }}
                    </div>
                    <div id="eventboxBlank" class="textCenter" style="display: none;">
                        {{ __('t_ingame.layout.no_fleet_movement') }}
                    </div>
                </div>
            @php
                    // Check for wreck fields on current player's planets
                    $playerWreckFields = [];

                    foreach ($currentPlayer->planets->allPlanets() as $planet) {
                        $wreckFieldService = new \OGame\Services\WreckFieldService($currentPlayer, app(\OGame\Services\SettingsService::class));
                        // Load only active or blocked wreck fields (skip repairing ones)
                        $wreckFieldLoaded = $wreckFieldService->loadActiveOrBlockedForCoordinates($planet->getPlanetCoordinates());

                        if ($wreckFieldLoaded) {
                            $wreckField = $wreckFieldService->getWreckField();
                            if ($wreckField && $wreckField->getTotalShips() > 0) {
                                // Check if THIS planet (where the wreck field is) has a Space Dock
                                $hasSpaceDock = $planet->getObjectLevel('space_dock') > 0;

                                $playerWreckFields[] = [
                                    'planet' => $planet,
                                    'wreckField' => $wreckField,
                                    'hasSpaceDock' => $hasSpaceDock
                                ];
                            }
                        }
                    }
                @endphp

                <div id="attack_alert" class="@if ($underAttack) soon @elseif (!empty($playerWreckFields) && !$underAttack) wreckField @else noAttack @endif"
                     @if ($underAttack) title="{{ __('t_ingame.layout.under_attack') }}" @endif>
                    @if ($underAttack)
                        <a href="{{ route('fleet.movement') }}" class=" tooltipHTML js_hideTipOnMobile"></a>
                    @elseif (!empty($playerWreckFields))
                        @php
                            // Fix time calculation - use proper timezone
                            if (!empty($playerWreckFields[0])) {
                                $wreckFieldObj = $playerWreckFields[0]['wreckField'];
                                $now = now();

                                // For repairing wreck fields, use repair completion time
                                // For active/blocked wreck fields, use expiration time
                                if ($wreckFieldObj->status === 'repairing' && $wreckFieldObj->repair_completed_at) {
                                    $endTime = $wreckFieldObj->repair_completed_at;
                                } else {
                                    $endTime = $wreckFieldObj->expires_at;
                                }

                                // Use Carbon's proper diff calculation
                                $timeRemaining = max(0, $now->diffInSeconds($endTime, false));
                            } else {
                                $timeRemaining = 0;
                            }
                        @endphp
                        @if ($timeRemaining > 0)
                            @php
                                $days = floor($timeRemaining / 86400);
                                $hours = floor(($timeRemaining % 86400) / 3600);
                                $minutes = floor(($timeRemaining % 3600) / 60);

                                if ($days > 0) {
                                    $timeText = $days . 'd ' . $hours . 'h ' . $minutes . 'm';
                                } elseif ($hours > 0) {
                                    $timeText = $hours . 'h ' . $minutes . 'm';
                                } else {
                                    $timeText = $minutes . 'm';
                                }
                            @endphp
                            @php
                        // Build ship breakdown tooltip
                        $shipTooltipContent = "<span style='color: #00aaff;'>:</span> <br/>";
                        if (!empty($playerWreckFields[0])) {
                            // Try to get ship data from different possible locations
                            $shipData = null;
                            if (isset($playerWreckFields[0]['ship_data'])) {
                                $shipData = $playerWreckFields[0]['ship_data'];
                            } elseif (isset($playerWreckFields[0]['wreckField']) && method_exists($playerWreckFields[0]['wreckField'], 'getShipData')) {
                                $shipData = $playerWreckFields[0]['wreckField']->getShipData();
                            } elseif (isset($playerWreckFields[0]['wreckField']->ship_data)) {
                                $shipData = $playerWreckFields[0]['wreckField']->ship_data;
                            }

                            if (!empty($shipData) && is_array($shipData)) {
                                foreach ($shipData as $ship) {
                                    $machineName = $ship['machine_name'] ?? 'Unknown Ship';
                                    $quantity = $ship['quantity'] ?? 0;
                                    $shipName = ucfirst(str_replace('_', ' ', $machineName));
                                    $shipTooltipContent .= $shipName . ': ' . $quantity . '<br/>';
                                }
                            } else {
                                $shipTooltipContent .= __('t_ingame.layout.no_ships_in_wreck');
                            }
                        } else {
                            $shipTooltipContent .= __('t_ingame.layout.no_wreck_available');
                        }
                    @endphp
                    @php
                    // Check if wreck field is active (not being repaired or burned)
                    $isWreckFieldActive = false;
                    $hasSpaceDockOnWreckFieldPlanet = false;
                    if ($timeRemaining > 0 && !empty($playerWreckFields[0])) {
                        $wreckField = $playerWreckFields[0]['wreckField'] ?? null;
                        $hasSpaceDockOnWreckFieldPlanet = $playerWreckFields[0]['hasSpaceDock'] ?? false;
                        if ($wreckField) {
                            // Show icon ONLY for active or blocked wreck fields (NOT repairing)
                            $isWreckFieldActive = in_array($wreckField->status, ['active', 'blocked']);
                        }
                    }
                    @endphp
                    @if ($isWreckFieldActive && $hasSpaceDockOnWreckFieldPlanet)
                    <a href="javascript:void(0);" class="wreckFieldIcon tooltip js_hideTipOnMobile" title="{{ $shipTooltipContent }}" style="cursor: pointer;" onclick="openWreckFieldDetailsPopup(); return false;"></a>
                            <span id="wreckFieldCountDown" class="wreckFieldCountDown" data-duration="{{ $timeRemaining }}" title="">{{ $timeText }}</span>
                    @endif
                                                        <script>
                            // Initialize wreck field countdown if not already done
                            if (typeof window.simpleCountdown !== 'undefined') {
                                var wreckfield = $("#wreckFieldCountDown");
                                if (wreckfield.length) {
                                    new simpleCountdown(wreckfield, wreckfield.data('duration'), null);
                                }
                            }
                            </script>
                        @endif
                    @endif
                </div>
            </div>
        </div>

    </div>


    <div id="left">
        <div class="drawer-close-btn js-close-drawer">
            <span>&equiv; {{ __('t_ingame.layout.menu') }}</span>
            <span>&times;</span>
        </div>
        <div id="ipimenucomponent" class="">
            <div id="ipiMenuWrapper" class="ipiMenuTrackedAction ipiHintable " title="" data-ipi-hint="ipiMenu">
                <div id="ipimenucontent"><a
                            href="{{ route('directives.layer', ['chapterId' => 4001]) }}"
                            class="overlay textBeefy"
                            data-overlay-title="{{ __('t_ingame.layout.menu_directives') }}"
                            data-overlay-class="ipioverviewlayer"
                            data-overlay-width="950"
                            data-overlay-popup-width="950"
                            data-overlay-popup-height="750"
                            id="ipiInnerMenuContentHolder">
                        @php
                            $unclaimedCount = app(\OGame\Http\Controllers\DirectivesController::class)->countUnclaimedTasks(app(\OGame\Services\PlayerService::class, ['player_id' => auth()->id()]));
                        @endphp
                        <div class="ipiMenuHead{{ $unclaimedCount > 0 ? ' hasBadge' : '' }}">
                            <span class="menuImage rewarding ipiMenuIcon" style="display: inline-block; width: 20px; height: 20px; background-size: 432px 81px; background-position: -280px 0;"></span>
                            <span class="ipiMenuTitle" title="{{ __('t_ingame.layout.menu_directives') }}">{{ __('t_ingame.layout.menu_directives') }}</span>
                            @if ($unclaimedCount > 0)
                                <span class="ipiHintCollect">{{ $unclaimedCount }}</span>
                            @endif
                        </div>

                        <div class="ipiMenuBody hidden"></div>
                        <div class="ipiMenuFooter hidden"></div>
                    </a>
                </div>
            </div>
        </div>
        <div id="toolbarcomponent" class="">
            <div id="links">
                <ul id="menuTable" class="leftmenu">

                    <li>
                        <span class="menu_icon">
                            <a href="{{ route('productionqueue.index') }}"
                               class="tooltipRight js_hideTipOnMobile "
                               target="_self"
                               title="{{ __('t_ingame.layout.production_queue') }}">
                                <div class="menuImage overview {{(Request::is('productionqueue') || Request::is('rewards') || Request::is('overview') ? 'highlighted' : '') }}"></div>
                            </a>
                        </span>
                        <a class="menubutton {{(Request::is('overview') ? 'selected' : '') }}"
                           href="{{ route('overview.index') }}"
                           accesskey="o"
                           target="_self"
                        >
                            <span class="textlabel">{{ __('t_ingame.layout.menu_overview') }}</span>
                        </a>
                    </li>

                    <li>
                        <span class="menu_icon">
                            <a href="{{ route('resources.settings') }}"
                               class="tooltipRight js_hideTipOnMobile "
                               target="_self"
                               title="{{ __('t_ingame.layout.menu_resource_settings_title') }}">
                                <div class="menuImage resources {{(Request::is('resources*') ? 'highlighted' : '') }}"></div>
                            </a>
                        </span>
                        <a class="menubutton {{(Request::is('resources*') ? 'selected' : '') }}"
                           href="{{ route('resources.index') }}"
                           accesskey="r"
                           target="_self"
                        >
                            <span class="textlabel">{{ __('t_ingame.layout.menu_resources') }}</span>
                        </a>
                    </li>

                    <li>
                        <span class="menu_icon">
                            <a href="{{ route('lifeforms.research') }}" class="tooltipRight js_hideTipOnMobile" target="_self" title="{{ __('t_ingame.layout.lifeform_evolution') }}">
                                <div class="menuImage lifeform {{ (Request::is('lifeforms/research*') ? 'highlighted active' : '') }} ipiHintable" data-ipi-hint="ipiToolbarLifeformresearch"></div>
                            </a>
                        </span>
                        <a class="menubutton {{ (Request::is('lifeforms*') && !Request::is('lifeforms/research*') && !Request::is('artifact-shop*')) ? 'selected' : '' }} ipiHintable"
                           href="{{ route('lifeforms.buildings') }}"
                           accesskey="l"
                           target="_self"
                           data-ipi-hint="ipiToolbarLifeformbuildings"
                        >
                            <span class="textlabel">{{ __('t_ingame.layout.menu_lifeforms') }}</span>
                        </a>
                    </li>

                    <li>
                        <span class="menu_icon">
                            @if ($currentPlanet->isMoon() && $currentPlanet->getObjectLevel('jump_gate') > 0)
                                <a href="{{ route('jumpgate.index') }}"
                                class="overlay tooltipRight js_hideTipOnMobile"
                                target="_self"
                                data-overlay-title="{{ __('t_ingame.layout.menu_jump_gate') }}"
                                title="{{ __('t_ingame.layout.menu_jump_gate') }}">
                                    <div class="menuImage station highlighted ipiHintable"
                                        data-ipi-hint="ipiToolbarJumpgate"></div>
                                </a>
                            @elseif ($currentPlanet->isPlanet())
                                <a href="{{ route('facilities.index') }}?openSpaceDock=1"
                                class="tooltipRight js_hideTipOnMobile"
                                target="_self"
                                title="{{ __('t_resources.space_dock.title') }}">
                                    <div class="menuImage station"></div>
                                </a>
                            @else
                                <div class="menuImage station"></div>
                            @endif
                        </span>
                        <a class="menubutton {{(Request::is('facilities') ? 'selected' : '') }}"
                           href="{{ route('facilities.index') }}"
                           accesskey="f"
                           target="_self"
                        >
                            <span class="textlabel">{{ __('t_ingame.layout.menu_facilities') }}</span>
                        </a>
                    </li>

                    @moduleSlot('menu.after_facilities')

                    <li>
                        <span class="menu_icon">
                            <a href="{{ route('merchant.resource-market') }}"
                               class="trader tooltipRight js_hideTipOnMobile "
                               target="_self"
                               title="{{ __('t_ingame.layout.menu_resource_market_title') }}">
                                <div class="menuImage traderOverview {{(Request::is('merchant*') ? 'highlighted' : '') }}">
                                </div>
                            </a>
                        </span>
                        <a class="menubutton premiumHighligt {{(Request::is('merchant*') ? 'selected' : '') }}"
                           href="{{ route('merchant.index') }}"
                           accesskey="m"
                           target="_self"
                        >
                            <span class="textlabel">{{ __('t_ingame.layout.menu_merchant') }}</span>
                        </a>
                    </li>

                    <li>
                        <span class="menu_icon">
                            <a href="{{ route('techtree.ajax', ['tab' => 3, 'object_id' => 1, 'open' => 'all']) }}"
                               class="overlay tooltipRight js_hideTipOnMobile "
                               target="_blank"
                               title="{{ __('t_ingame.layout.menu_technology_title') }}">
                                <div class="menuImage research {{(Request::is('research') ? 'highlighted' : '') }}">
                                </div>
                            </a>
                        </span>
                        <a class="menubutton {{(Request::is('research') ? 'selected' : '') }}"
                           href="{{ route('research.index') }}"
                           accesskey="t"
                           target="_self"
                        >
                            <span class="textlabel">{{ __('t_ingame.layout.menu_research') }}</span>
                        </a>
                    </li>

                    <li>
                        <span class="menu_icon">
                            <div class="menuImage shipyard {{(Request::is('shipyard') ? 'highlighted' : '') }}"></div>
                        </span>
                        <a class="menubutton {{(Request::is('shipyard') ? 'selected' : '') }}"
                           href="{{ route('shipyard.index') }}"
                           accesskey="s"
                           target="_self"
                        >
                            <span class="textlabel">{{ __('t_ingame.layout.menu_shipyard') }}</span>
                        </a>
                    </li>

                    @moduleSlot('menu.after_shipyard')

                    <li>
                        <span class="menu_icon">
                            <div class="menuImage defense {{(Request::is('defense') ? 'highlighted' : '') }}"></div>
                        </span>
                        <a class="menubutton {{(Request::is('defense') ? 'selected' : '') }}"
                           href="{{ route('defense.index') }}"
                           accesskey="d"
                           target="_self"
                        >
                            <span class="textlabel">{{ __('t_ingame.layout.menu_defense') }}</span>
                        </a>
                    </li>

                    <li>
                        <span class="menu_icon">
                            <a href="{{ route('fleet.movement') }}"
                               class="tooltipRight js_hideTipOnMobile "
                               target="_self"
                               title="{{ __('t_ingame.layout.menu_fleet_movement_title') }}">
                                <div class="menuImage fleet1 {{(Request::is('fleet*') ? 'highlighted' : '') }}">
                                </div>
                            </a>
                        </span>
                        <a class="menubutton {{(Request::is('fleet*') ? 'selected' : '') }}"
                           href="{{ route('fleet.index') }}"
                           accesskey="v"
                           target="_self"
                        >
                            <span class="textlabel">{{ __('t_ingame.layout.menu_fleet') }}</span>
                        </a>
                    </li>

                    <li>
                        <span class="menu_icon">
                            <div class="menuImage galaxy {{(Request::is('galaxy') ? 'highlighted' : '') }}"></div>
                        </span>
                        <a class="menubutton {{(Request::is('galaxy') ? 'selected' : '') }}"
                           href="{{ route('galaxy.index') }}"
                           accesskey="g"
                           target="_self"
                        >
                            <span class="textlabel">{{ __('t_ingame.layout.menu_galaxy') }}</span>
                        </a>
                    </li>

                    @moduleSlot('menu.after_galaxy')

                    <li>
                        <span class="menu_icon">
                            <a href="{{ route('empire.index') }}"
                               class="tooltipRight js_hideTipOnMobile"
                               target="_self"
                               title="{{ __('t_ingame.layout.menu_empire') }}">
                                <div class="menuImage empire {{(Request::is('empire*') ? 'highlighted' : '') }}"></div>
                            </a>
                        </span>
                        <a class="menubutton {{(Request::is('empire*') ? 'selected' : '') }}"
                           href="{{ route('empire.index') }}"
                           accesskey="e"
                           target="_self"
                        >
                            <span class="textlabel">{{ __('t_ingame.layout.menu_empire') }}</span>
                        </a>
                    </li>

                    <li>
                        <span class="menu_icon">
                            <div class="menuImage alliance {{(Request::is('alliance') ? 'highlighted' : '') }}"></div>
                        </span>
                        <a class="menubutton {{(Request::is('alliance') ? 'selected' : '') }}"
                           href="{{ route('alliance.index') }}"
                           accesskey="a"
                           target="_self"
                        >
                            <span class="textlabel">{{ __('t_ingame.layout.menu_alliance') }}</span>
                        </a>
                    </li>

                    <li>
                        <span class="menu_icon">
                            <div class="menuImage premium {{(Request::is('premium') ? 'highlighted' : '') }}"></div>
                        </span>
                        <a class="menubutton premiumHighligt officers {{(Request::is('premium') ? 'selected' : '') }}"
                           href="{{ route('premium.index') }}"
                           accesskey=""
                           target="_self"
                        >
                            <span class="textlabel">{{ __('t_ingame.layout.menu_officers') }}</span>
                        </a>
                    </li>
                    <li>
                        <span class="menu_icon">
                            <a href="{{ route('shop.index') }}#page=inventory"
                               class="tooltipRight js_hideTipOnMobile "
                               target="_self"
                               title="{{ __('t_ingame.layout.menu_inventory_title') }}"
                               data-tooltip-title="{{ __('t_ingame.layout.menu_inventory_title') }}">
                                <div class="menuImage shop {{(Request::is('shop') ? 'highlighted' : '') }}">
                                </div>
                            </a>
                        </span>
                        <a class="menubutton premiumHighligt {{(Request::is('shop') ? 'selected' : '') }}"
                           href="{{ route('shop.index') }}"
                           accesskey=""
                           target="_self"
                        >
                            <span class="textlabel">{{ __('t_ingame.layout.menu_shop') }}</span>
                        </a>
                    </li>
                    <li>
                        <span class="menu_icon">
                            <a href="{{ route('artifactshop.index') }}"
                               class="tooltipRight js_hideTipOnMobile"
                               target="_self"
                               title="{{ __('t_ingame.layout.artifact_shop') }}"
                               data-tooltip-title="{{ __('t_ingame.layout.artifact_shop') }}">
                                <div class="menuImage marketplace {{(Request::is('artifact-shop*') ? 'highlighted' : '') }}">
                                </div>
                            </a>
                        </span>
                        <a class="menubutton premiumHighligt {{(Request::is('artifact-shop*') ? 'selected' : '') }}"
                           href="{{ route('artifactshop.index') }}"
                           accesskey=""
                           target="_self"
                        >
                            <span class="textlabel">{{ __('t_ingame.layout.artifact_shop') }}</span>
                        </a>
                    </li>
                    <li>
                        <span class="menu_icon">
                            <a href="{{ Route::has('dailytasks.index') ? route('dailytasks.index') : route('quests.index') }}"
                               class="tooltipRight js_hideTipOnMobile"
                               target="_self"
                               title="{{ __('t_ingame.layout.daily_tasks') }}">
                                <div class="menuImage rewarding {{ (Request::is('daily-tasks') ? 'highlighted' : '') }}"></div>
                            </a>
                        </span>
                        <a class="menubutton {{(Request::is('daily-tasks') ? 'selected' : '') }}"
                           href="{{ Route::has('dailytasks.index') ? route('dailytasks.index') : route('quests.index') }}"
                           accesskey=""
                           target="_self"
                        >
                            <span class="textlabel">{{ __('t_ingame.layout.daily_tasks') }}</span>
                        </a>
                    </li>
                </ul>

                @if ($attackBlockActive)
                    <style>
                        #attackblock {
                            clear: both;
                            margin: 0 0 0 49px;
                            padding-top: 8px;
                            width: 38px;
                        }
                        #attackblock .attackBlockIcon {
                            position: relative;
                            display: block;
                            width: 34px;
                            height: 34px;
                            border-radius: 4px;
                            border: 2px solid #6e2e00;
                            background: linear-gradient(180deg, #d88020 0%, #be5d00 46%, #8c3800 100%);
                            box-shadow:
                                inset 0 0 0 2px rgba(255, 185, 70, 0.45),
                                inset 0 -4px 8px rgba(80, 25, 0, 0.42),
                                0 0 4px rgba(220, 100, 0, 0.55);
                        }
                        #attackblock .attackBlockIcon::before {
                            content: "";
                            position: absolute;
                            left: 3px;
                            top: 3px;
                            width: 28px;
                            height: 28px;
                            border: 4px solid #fff;
                            border-radius: 50%;
                            box-sizing: border-box;
                            box-shadow: 0 0 2px rgba(255, 255, 255, 0.55);
                        }
                        #attackblock .attackBlockIcon::after {
                            content: "";
                            position: absolute;
                            left: 6px;
                            top: 14px;
                            width: 22px;
                            height: 5px;
                            border-radius: 3px;
                            background: #fff;
                            transform: rotate(45deg);
                            transform-origin: center;
                            box-shadow: 0 0 2px rgba(255, 255, 255, 0.55);
                        }
                    </style>
                    <div id="attackblock">
                        <a href="javascript:void(0);"
                           class="tooltipHTML js_hideTipOnMobile attackBlockIcon"
                           title="Attack block|{{ $attackBlockTooltip }}"></a>
                    </div>
                @endif

                <div id="toolLinksWrapper">
                    <ul id="menuTableTools" class="leftmenu"></ul>
                </div>
                <br class="clearfloat">
            </div>
        </div>
        <div id="advicebarcomponent" class="">
            <div class="adviceWrapper">

                <div id="advice-bar">
                </div>
            </div>

        </div>
    </div>
    <div id="middle">
        <div id="eventlistcomponent" class="">
            <div id="eventboxContent" style="display: none;">
            </div>

            <script type="text/javascript">
                var session = "3c442273a6de4c8f79549e78f4c3ca50e7ea7580";
                var vacation = 0;
                var timerHandler = new TimerHandler();

                function redirectPremium() {
                    location.href = "{{ route('premium.index', ['showDarkMatter' => 1]) }}";
                }

                var playerId = "{{ $currentPlayer->getId() }}";
                var playerName = "{{ $currentPlayer->getUsername(false) }}";
                var player = {
                    "playerId": {{ $currentPlayer->getId() }},
                    "name": "{{ $currentPlayer->getUsername(false) }}",
                    "hasCommander": false,
                    "hasAPassword": true
                };
                var hasAPassword = true;
                var jsloca = {!! json_encode([
                    'INTERNAL_ERROR'               => __('t_ingame.layout.js_internal_error'),
                    'LOCA_ALL_YES'                 => __('t_ingame.shared.yes'),
                    'LOCA_ALL_NO'                  => __('t_ingame.shared.no'),
                    'LOCA_NOTIFY_ERROR'            => __('t_ingame.shared.error'),
                    'LOCA_NOTIFY_INFO'             => __('t_ingame.layout.js_notify_info'),
                    'LOCA_NOTIFY_SUCCESS'          => __('t_ingame.layout.js_notify_success'),
                    'LOCA_NOTIFY_WARNING'          => __('t_ingame.layout.js_notify_warning'),
                    'COMBATSIM_PLANNING'           => __('t_ingame.layout.js_combatsim_planning'),
                    'COMBATSIM_PENDING'            => __('t_ingame.layout.js_combatsim_pending'),
                    'COMBATSIM_DONE'               => __('t_ingame.layout.js_combatsim_done'),
                    'MSG_RESTORE'                  => __('t_ingame.layout.js_msg_restore'),
                    'MSG_DELETE'                   => __('t_ingame.layout.js_msg_delete'),
                    'COPIED_TO_CLIPBOARD'          => __('t_ingame.layout.js_copied'),
                    'LOCA_ALL_NETWORK_ATTENTION'   => __('t_ingame.shared.caution'),
                    'LOCA_NETWORK_MSG_GAMEOPERATOR'=> __('t_ingame.layout.js_report_operator'),
                ]) !!};
                var session = "3c442273a6de4c8f79549e78f4c3ca50e7ea7580";
                var isMobile = false;
                window.isMobile = false;
                var isMobileApp = false;
                window.isMobileApp = false;
                var isMobileOnly = false;
                window.isMobileOnly = false;
                var isFacebookUser = false;
                var overlayWidth = 770;
                var overlayHeight = 600;
                var isRTLEnabled = 0;
                var activateToken = "e018389e3827e1499e41d35e3c811283";
                var miniFleetToken = "4002a42efaeb2808f6c232594fb09aa4";
                var currentPage = "overview";
                // BBCode preview is handled client-side with custom parser (buddyBBCodeParser)
                // Empty string prevents CORS errors while custom handlers override the preview
                var bbcodePreviewUrl = "";
                var popupWindows = [];
                var fleetDeutSaveFactor = 1;
                var honorScore = 0;
                var darkMatter = {{ (int) ($resources['darkmatter']['amount'] ?? 0) }};
                var serverTime = new Date('{{ Carbon\Carbon::now() }}');
                var localTime = new Date();
                var timeDiff = serverTime - localTime;
                localTS = localTime.getTime();
                var startServerTime = localTime.getTime() - (0) - localTime.getTimezoneOffset() * 60 * 1000;
                var LocalizationStrings = {!! json_encode([
                    'timeunits'            => ['short' => ['year' => 'y', 'month' => 'm', 'week' => 'w', 'day' => 'd', 'hour' => 'h', 'minute' => 'm', 'second' => 's']],
                    'status'               => ['ready' => __('t_ingame.layout.js_time_done')],
                    'decimalPoint'         => '.',
                    'thousandSeperator'    => ',',
                    'unitKilo'             => __('t_ingame.units.thousand'),
                    'unitMega'             => __('t_ingame.units.million'),
                    'unitMilliard'         => __('t_ingame.units.milliard'),
                    'unitBillion'          => __('t_ingame.units.billion'),
                    'unitBilliard'         => __('t_ingame.units.billiard'),
                    'question'             => __('t_ingame.layout.js_question'),
                    'notice'               => __('t_ingame.layout.js_question'),
                    'error'                => __('t_ingame.shared.error'),
                    'errorNotEnoughDM'     => __('t_ingame.alliance.no_dark_matter'),
                    'loading'              => __('t_ingame.layout.loading'),
                    'yes'                  => __('t_ingame.shared.yes'),
                    'no'                   => __('t_ingame.shared.no'),
                    'ok'                   => __('t_ingame.layout.js_ok'),
                    'attention'            => __('t_ingame.shared.caution'),
                    'LOCA_ALL_NETWORK_ATTENTION' => __('t_ingame.shared.caution'),
                    'LOCA_ALL_YES'         => __('t_ingame.shared.yes'),
                    'LOCA_ALL_NO'          => __('t_ingame.shared.no'),
                    'outlawWarning'        => __('t_ingame.layout.js_outlaw_warning'),
                    'lastSlotWarningMoon'  => __('t_ingame.layout.js_last_slot_moon'),
                    'lastSlotWarningPlanet'=> __('t_ingame.layout.js_last_slot_planet'),
                    'forcedVacationWarning'=> __('t_ingame.layout.js_forced_vacation'),
                    'moreDetails'          => __('t_ingame.layout.js_more_details'),
                    'lessDetails'          => __('t_ingame.layout.js_less_details'),
                    'planetOrder'          => ['lock' => __('t_ingame.layout.js_planet_lock'), 'unlock' => __('t_ingame.layout.js_planet_unlock')],
                    'darkMatter'           => __('t_ingame.layout.res_dark_matter'),
                    'activateItem'         => ['upgradeItemQuestion' => __('t_ingame.layout.js_activate_item_question'), 'upgradeItemQuestionHeader' => __('t_ingame.layout.js_activate_item_header')],
                ]) !!};
                window.LocalizationStrings = LocalizationStrings;
                var constants = {
                    "espionage": 6,
                    "missleattack": 10,
                    "discover": 18,
                    "lifeformEnabled": true,
                    "language": "en",
                    "name": "144"
                };
                window.constants = constants;
                var userData = {
                    "id": "108130"
                };
                var missleAttackLink = "{{ route('galaxy.missile-attack.overlay') }}?width=669&height=250";
                var changeNickLink = "{{ route('changenick.overlay') }}";
                var showOutlawWarning = true;
                var showDiscoveryWarning = {{ !empty($currentPlayer) && $currentPlayer->getDisableDiscoveryWarning() ? 'false' : 'true' }};
                var miniFleetLink = "{{ route('fleet.dispatch.sendminifleet') }}";
                var ogameUrl = window.location.origin;
                var startpageUrl = window.location.origin;
                // Laravel Reverb / Echo configuration for real-time chat (config()-backed for config:cache safety)
                @php
                    use Illuminate\Support\Facades\Vite;
                    $reverbEnabled = config('broadcasting.default') === 'reverb' && !empty(config('reverb.apps.apps.0.key'));
                    $reverbAppKey = $reverbEnabled ? (string) config('reverb.apps.apps.0.key', '') : '';
                    $reverbHost = (string) (config('reverb.apps.apps.0.options.host') ?: '');
                    $reverbPort = (string) (config('reverb.apps.apps.0.options.port') ?: '8090');
                    $reverbScheme = (string) (config('reverb.apps.apps.0.options.scheme') ?: 'http');
                    $realtimeJsUrl = rescue(fn () => Vite::asset('resources/js/realtime.js'), '/resources/js/realtime.js', false);
                @endphp
                var reverbAppKey = @json($reverbAppKey);
                var reverbHost = @json($reverbHost);
                var reverbPort = @json($reverbPort);
                var reverbScheme = @json($reverbScheme);
                var realtimeJsUrl = @json($realtimeJsUrl);
                if (reverbAppKey) {
                    var loadRealtimeBundle = function () {
                        if (window.__ogxRealtimeLoaded) {
                            return;
                        }
                        window.__ogxRealtimeLoaded = true;
                        var script = document.createElement('script');
                        script.src = realtimeJsUrl;
                        script.async = true;
                        document.head.appendChild(script);
                    };
                    if (document.readyState === 'complete') {
                        loadRealtimeBundle();
                    } else {
                        window.addEventListener('load', loadRealtimeBundle);
                    }
                }
                var chatUrl = "{{ route('chat.send') }}";
                var chatHistoryUrl = "{{ route('chat.history') }}";
                var chatUrlLoadMoreMessages = "{{ route('chat.more') }}";
                var chatReportUrl = "{{ route('chat.report') }}";
                var chatLoca = {!! json_encode([
                    'TEXT_EMPTY'               => __('t_ingame.layout.chat_text_empty'),
                    'TEXT_TOO_LONG'            => __('t_ingame.layout.chat_text_too_long'),
                    'SAME_USER'                => __('t_ingame.layout.chat_same_user'),
                    'IGNORED_USER'             => __('t_ingame.layout.chat_ignored_user'),
                    'NO_DATABASE_CONNECTION'   => __('t_ingame.layout.js_internal_error'),
                    'INVALID_PARAMETERS'       => __('t_ingame.layout.js_internal_error'),
                    'SEND_FAILED'              => __('t_ingame.layout.js_internal_error'),
                    'LOCA_ALL_ERROR_NOTACTIVATED' => __('t_ingame.layout.chat_not_activated'),
                    'X_NEW_CHATS'              => __('t_ingame.layout.chat_new_chats'),
                    'MORE_USERS'               => __('t_ingame.layout.chat_more_users'),
                    'REPORT_MESSAGE'           => __('t_ingame.chat.report_message'),
                    'REPORT_CONFIRM'           => __('t_ingame.chat.report_confirm'),
                    'REPORT_SUCCESS'           => __('t_ingame.chat.report_success'),
                    'ALREADY_REPORTED'         => __('t_ingame.chat.already_reported'),
                ]) !!};
                var eventboxLoca = {!! json_encode([
                    'mission'      => __('t_ingame.layout.eventbox_mission'),
                    'missions'     => __('t_ingame.layout.eventbox_missions'),
                    'next misson'  => 'DUMMY_KEY_Nächster_fertig',
                    'type'         => 'DUMMY_KEY_Art',
                    'friendly'     => __('t_ingame.layout.eventbox_own'),
                    'neutral'      => __('t_ingame.layout.eventbox_friendly'),
                    'hostile'      => __('t_ingame.layout.eventbox_hostile'),
                    'nextEvent'    => __('t_ingame.layout.eventbox_next'),
                    'nextEventText'=> __('t_ingame.layout.eventbox_type'),
                ]) !!};

                var ajaxEventboxURI = "{{ route('fleet.eventbox.fetch') }}";
                var ajaxRecallFleetURI = "{{ route('fleet.dispatch.recallfleet') }}";
                var currentSpaceObjectId = {{ $currentPlanet->getPlanetId() }};
                var ajaxReloadComponentURI = "";

                function redirectLogout() {
                    location.href = "{{ route('overview.index') }}";
                }

                function redirectOverview() {
                    location.href = "{{ route('overview.index') }}";
                }

                function redirectPlatformLogout() {
                    location.href = "{{ route('overview.index') }}";
                }

                function redirectSpaceDock() {
                    location.href = "{{ route('facilities.index', ['openTech' => 36]) }}";
                }

                // Global function to open facilities and trigger space dock click
                function openFacilitiesSpaceDock() {
                    // Store a flag to trigger space dock click after page loads
                    sessionStorage.setItem('triggerSpaceDock', 'true');

                    // Redirect to facilities page with parameter as backup
                    location.href = "{{ route('facilities.index') }}?openSpaceDock=1";
                }

                // Global function to open wreck field details popup
                function openWreckFieldDetailsPopup() {
                    // Make AJAX call to get wreck field details popup content
                    $.ajax({
                        url: "{{ route('facilities.wreckfieldstatus') }}",
                        method: 'GET',
                        success: function(response) {
                            if (response.success && response.wreckField) {
                                // Create popup content similar to the Details button
                                createWreckFieldPopup(response.wreckField);
                            } else {
                                // Fallback: go to facilities and trigger space dock
                                openFacilitiesSpaceDock();
                            }
                        },
                        error: function() {
                            // Fallback: go to facilities and trigger space dock
                            openFacilitiesSpaceDock();
                        }
                    });
                }

                // Function to create wreck field popup content
                function createWreckFieldPopup(wreckFieldData) {
                    const timeRemaining = wreckFieldData.time_remaining || 0;
                    const shipCount = wreckFieldData.ship_data ? wreckFieldData.ship_data.reduce((total, ship) => total + ship.quantity, 0) : 0;

                    let timeDisplay = '';
                    if (timeRemaining > 0) {
                        const days = Math.floor(timeRemaining / 86400);
                        const hours = Math.floor((timeRemaining % 86400) / 3600);
                        const minutes = Math.floor((timeRemaining % 3600) / 60);
                        const seconds = timeRemaining % 60;
                        timeDisplay = `${days}d ${hours}h ${minutes}m ${seconds}s`;
                    }

                    const formatWreckDuration = function(totalSec) {
                        const sec = Math.max(0, Math.floor(Number(totalSec) || 0));
                        const h = Math.floor(sec / 3600);
                        const m = Math.floor((sec % 3600) / 60);
                        const s = sec % 60;
                        return h > 0 ? `${h}h ${m}m ${s}s` : `${m}m ${s}s`;
                    };
                    const estimatedRepairSeconds = wreckFieldData.estimated_repair_time > 0
                        ? wreckFieldData.estimated_repair_time
                        : Math.min(43200, Math.max(300, Math.round(Math.sqrt(Math.max(0, shipCount) * 30) * 10)));
                    const estimatedRepairFormatted = formatWreckDuration(estimatedRepairSeconds);

                    // Create proper popup content matching facilities page
                    let shipHtml = '';
                    if (wreckFieldData.ship_data && wreckFieldData.ship_data.length > 0) {
                        wreckFieldData.ship_data.forEach(ship => {
                            const shipName = ship.machine_name ? ship.machine_name.replace(/_/g, ' ').replace(/\b\w/g, l => l.toUpperCase()) : 'Unknown Ship';
                            const totalQuantity = ship.quantity || 0;
                            const repairProgress = wreckFieldData.repair_progress || 0;
                            const repairedCount = wreckFieldData.is_repairing ?
                                Math.floor(totalQuantity * (repairProgress / 100)) : 0;

                            // Calculate real-time repair progress if repairs are active
                            let currentRepairedCount = repairedCount;
                            if (wreckFieldData.is_repairing && wreckFieldData.remaining_repair_time >= 0 && wreckFieldData.repair_completion_time && wreckFieldData.repair_started_at) {
                                const totalRepairTime = (new Date(wreckFieldData.repair_completion_time).getTime() - new Date(wreckFieldData.repair_started_at).getTime()) / 1000;
                                const elapsedTime = totalRepairTime - wreckFieldData.remaining_repair_time;
                                const currentProgress = Math.min(100, Math.max(0, (elapsedTime / totalRepairTime) * 100));
                                currentRepairedCount = Math.floor(totalQuantity * (currentProgress / 100));
                            }

                            // Map machine names to ship IDs for CSS background positioning
                            const shipIdMap = {
                                'fighter_light': '204',
                                'light_fighter': '204',
                                'fighter_heavy': '205',
                                'heavy_fighter': '205',
                                'cruiser': '206',
                                'battleship': '207',
                                'battle_ship': '207',
                                'battlecruiser': '215',
                                'interceptor': '215',
                                'bomber': '211',
                                'destroyer': '213',
                                'deathstar': '214',
                                'reaper': '218',
                                'crawler': '217',
                                'pathfinder': '219',
                                'transporter_small': '202',
                                'small_cargo': '202',
                                'transporter_large': '203',
                                'large_cargo': '203',
                                'colony_ship': '208',
                                'recycler': '209',
                                'espionage_probe': '210',
                                'solar_satellite': '212'
                            };

                            const shipId = shipIdMap[ship.machine_name] || '204';

                            // Use different display format based on repair status
                            if (wreckFieldData.is_repairing) {
                                // During repairs: show progress like "102/451"
                                shipHtml += `
                                    <div class="tooltipHTML fleft ships" id="ship${shipId}" data-tooltip-title="${shipName}|${currentRepairedCount}/${totalQuantity}" title="${shipName}">
                                        <span class="ecke">
                                            <span class="level">${currentRepairedCount}/${totalQuantity}</span>
                                        </span>
                                    </div>
                                `;
                            } else {
                                // Before repairs: show calculated repair duration for this wreck field
                                shipHtml += `
                                    <div class="tooltip fleft ships" id="ship${shipId}" title="${shipName}">
                                        <span class="ecke">
                                            <span class="level">${totalQuantity}</span>
                                        </span>
                                        <div class="repairTime">
                                            <span style="color: whitesmoke">${estimatedRepairFormatted}</span>
                                        </div>
                                    </div>
                                `;
                            }
                        });
                    }

                    let repairContent = '';
                    @php
                        $wreckLocaData = [
                            'noWreckage' => __('wreck_field.no_wreckage_at_position'),
                            'burnUp' => __('t_ingame.layout.wreck_burn_up'),
                            'burnConfirm' => __('t_ingame.layout.wreck_burn_confirm'),
                            'yes' => __('t_ingame.layout.yes'),
                            'no' => __('t_ingame.layout.no'),
                            'description' => __('t_ingame.layout.wreck_description'),
                            'burnsIn' => __('t_ingame.layout.wreck_burns_in'),
                            'remainingRepairTime' => __('t_ingame.layout.wreck_remaining_repair_time'),
                            'autoRecommissionAt' => __('t_ingame.layout.wreck_auto_recommission_at'),
                            'recommissionRepaired' => __('t_ingame.layout.wreck_recommission_repaired'),
                            'repairsCompletedCollect' => __('t_ingame.layout.wreck_repairs_completed_collect'),
                            'repairTime' => __('t_ingame.layout.wreck_repair_time'),
                            'startRepairs' => __('t_ingame.layout.wreck_start_repairs'),
                            'repairingShips' => __('t_ingame.layout.wreck_repairing_ships'),
                            'repairableShips' => __('t_ingame.layout.wreck_repairable_ships'),
                            'facilitiesUrl' => route('facilities.index'),
                            'localeTag' => str_replace('_', '-', app()->getLocale()),
                        ];
                    @endphp
                    const wreckLoca = @json($wreckLocaData);
                    const escWreckAttr = function(val) {
                        return String(val === null || val === undefined ? '' : val)
                            .replace(/&/g, '&amp;')
                            .replace(/"/g, '&quot;')
                            .replace(/</g, '&lt;')
                            .replace(/>/g, '&gt;');
                    };
                    if (wreckFieldData.is_repairing) {
                        repairContent = '<span>' + escWreckAttr(wreckLoca.noWreckage) + '</span>';
                    } else {
                        let burnUpBtn = '';
                        if (!wreckFieldData.is_repairing && !wreckFieldData.is_completed && wreckFieldData.can_repair) {
                            burnUpBtn = '<div class="btn btn_dark fright burnUpButton">' +
                                '<input type="button" class="overmark burnUpButton" value="' + escWreckAttr(wreckLoca.burnUp) + '" data-loca_box_text="' + escWreckAttr(wreckLoca.burnUp) + '" data-loca_decision_text="' + escWreckAttr(wreckLoca.burnConfirm) + '" data-loca_yes="' + escWreckAttr(wreckLoca.yes) + '" data-loca_no="' + escWreckAttr(wreckLoca.no) + '" onclick="goToSpaceDockAndBurnUp();">' +
                                '</div>';
                        }
                        repairContent = '<div>' +
                            '<div class="descriptionText">' + escWreckAttr(wreckLoca.description) + '</div>' +
                            '<div class="rightArea">' +
                            '<div class="boxed">' +
                            '<p>' + escWreckAttr(wreckLoca.burnsIn) + '</p>' +
                            '<p id="burnUpCountDownForRepairOverlay" data-duration="' + escWreckAttr(timeRemaining) + '">' + escWreckAttr(timeDisplay) + '</p>' +
                            '</div>' +
                            '<br>' +
                            burnUpBtn +
                            '</div>' +
                            '</div>';
                    }

                    let repairFooter = '';
                    if (wreckFieldData.is_repairing) {
                        const remainingTime = wreckFieldData.remaining_repair_time || 0;
                        let timeDisplayVal;
                        let timeLabel = wreckLoca.remainingRepairTime;
                        if (remainingTime === 0 && wreckFieldData.repair_started_at && wreckFieldData.total_repair_time > 0) {
                            const repairStartTime = new Date(wreckFieldData.repair_started_at);
                            const totalRepairTime = wreckFieldData.total_repair_time;
                            const repairCompletionTime = new Date(repairStartTime.getTime() + (totalRepairTime * 1000));
                            const autoReturnTime = new Date(repairCompletionTime.getTime() + (72 * 60 * 60 * 1000));
                            const options = { year: 'numeric', month: 'short', day: 'numeric', hour: '2-digit', minute: '2-digit' };
                            timeDisplayVal = autoReturnTime.toLocaleDateString(wreckLoca.localeTag, options);
                            timeLabel = wreckLoca.autoRecommissionAt;
                        } else {
                            const hours = Math.floor(remainingTime / 3600);
                            const minutes = Math.floor((remainingTime % 3600) / 60);
                            const seconds = remainingTime % 60;
                            timeDisplayVal = hours + 'h ' + minutes + 'm ' + seconds + 's';
                        }

                        let timeSinceRepairStart = 0;
                        if (wreckFieldData.repair_started_at) {
                            const repairStartTime = new Date(wreckFieldData.repair_started_at);
                            timeSinceRepairStart = Math.floor((Date.now() - repairStartTime) / 1000);
                        }
                        const minRepairTime = 30 * 60;
                        const minTimePassed = timeSinceRepairStart >= minRepairTime;

                        const repairedShips = wreckFieldData.ship_data ? wreckFieldData.ship_data.reduce((sum, ship) => {
                            return sum + Math.floor((ship.quantity * (wreckFieldData.repair_progress || 0)) / 100);
                        }, 0) : 0;

                        const canPartialCollect = minTimePassed && repairedShips > 0;
                        const buttonDisabled = canPartialCollect ? '' : 'disabled="disabled"';
                        const buttonClass = canPartialCollect ? 'middlemark' : 'disabled';

                        repairFooter = '<p>' + escWreckAttr(timeLabel) + '<span id="repairTimeCountDownForRepairOverlay" data-duration="' + escWreckAttr(remainingTime) + '">' + escWreckAttr(timeDisplayVal) + '</span></p>' +
                            '<div class="btn btn_dark fright tooltip reCommissionButton" title="">' +
                            '<input type="button" class="' + buttonClass + ' reCommissionButton tooltip partial-collect-btn" value="' + escWreckAttr(wreckLoca.recommissionRepaired) + '" ' + buttonDisabled + '>' +
                            '</div>';
                    } else if (wreckFieldData.is_completed) {
                        repairFooter = '<div class="btn btn_dark fright">' +
                            '<input type="button" class="middlemark" value="' + escWreckAttr(wreckLoca.repairsCompletedCollect) + '" onclick="location.href=\'' + escWreckAttr(wreckLoca.facilitiesUrl) + '\';">' +
                            '</div>';
                    } else {
                        const repairTimeSeconds = wreckFieldData.remaining_repair_time > 0
                            ? wreckFieldData.remaining_repair_time
                            : estimatedRepairSeconds;
                        const repairTimeText = formatWreckDuration(repairTimeSeconds);
                        repairFooter = '<label>' + escWreckAttr(wreckLoca.repairTime) + '</label><span id="repairTime">' + escWreckAttr(repairTimeText) + '</span>' +
                            '<div class="btn btn_dark fright startRepairsButton">' +
                            '<input type="button" class="middlemark startRepairsButton" value="' + escWreckAttr(wreckLoca.startRepairs) + '" onclick="goToSpaceDockAndRepair();">' +
                            '</div>';
                    }

                    const popupHeading = wreckFieldData.is_repairing ? wreckLoca.repairingShips : wreckLoca.repairableShips;

                    const popupContent = '<div id="repairlayer">' +
                        '<div class="repairableShips">' +
                        repairContent +
                        '<div class="clearfix"></div>' +
                        '<br>' +
                        '<hr style="height: 2px; width: 644px; margin: 5.5px 0; background-color: #ffffff; border: none;">' +
                        '<h3>' + escWreckAttr(popupHeading) + '</h3>' +
                        '<div class="ships_wrapper clearfix">' +
                        shipHtml +
                        '<div class="clearfix"></div>' +
                        '<br>' +
                        repairFooter +
                        '</div>' +
                        '</div>' +
                        '</div>';

                    // Create jQuery UI dialog with proper background styling
                    const $dialog = $('<div>')
                        .addClass('overlayDiv repairlayer')
                        .html(popupContent)
                        .dialog({
                            modal: false,
                            resizable: false,
                            draggable: true,
                            width: 656,
                            title: '{{ __('t_facilities.space_dock.name') }}',
                            dialogClass: 'repairlayer',
                            closeOnEscape: true,
                            close: function() {
                                $(this).dialog('destroy').remove();
                            },
                            open: function() {
                                // Remove unwanted "Close" text from title bar
                                $(this).parent().find('.ui-dialog-titlebar-close').contents().filter(function() {
                                    return this.nodeType === 3 && $.trim(this.nodeValue) === 'Close';
                                }).remove();

                                // Also remove any span elements containing just "Close" text
                                $(this).parent().find('.ui-dialog-titlebar-close span').each(function() {
                                    const $this = $(this);
                                    if (!$this.hasClass('ui-icon') && !$this.hasClass('ui-button-icon-space') && $.trim($this.text()) === 'Close') {
                                        $this.remove();
                                    }
                                });

                                // Initialize repair time countdown timer
                                const $repairCountdown = $('#repairTimeCountDownForRepairOverlay');
                                if ($repairCountdown.length) {
                                    let duration = $repairCountdown.data('duration');

                                    // Only start countdown if there's time remaining (duration > 0)
                                    // If duration is 0, we're showing the auto-return date, not a countdown
                                    if (duration > 0) {
                                        const repairTimerInterval = setInterval(function() {
                                            if (duration <= 0) {
                                                $repairCountdown.text('0h 0m 0s');
                                                clearInterval(repairTimerInterval);
                                                return;
                                            }

                                            const hours = Math.floor(duration / 3600);
                                            const minutes = Math.floor((duration % 3600) / 60);
                                            const seconds = duration % 60;

                                            $repairCountdown.text(`${hours}h ${minutes}m ${seconds}s`);
                                            duration--;
                                        }, 1000);

                                        // Store interval on the element for cleanup
                                        $repairCountdown.data('repairTimerInterval', repairTimerInterval);
                                    }
                                }

                                // Bind click handler for partial collection button
                                $(this).find('.partial-collect-btn').on('click', function(e) {
                                    e.preventDefault();
                                    e.stopPropagation();
                                    collectPartialRepairedShips(e);
                                });
                            },
                            close: function() {
                                // Cleanup repair timer interval
                                const $repairCountdown = $('#repairTimeCountDownForRepairOverlay');
                                if ($repairCountdown.length) {
                                    const interval = $repairCountdown.data('repairTimerInterval');
                                    if (interval) {
                                        clearInterval(interval);
                                    }
                                }
                                $(this).dialog('destroy').remove();
                            }
                        });

                    // Initialize countdown timer if present
                    if (timeRemaining > 0 && typeof window.simpleCountdown !== 'undefined') {
                        const $countdown = $('#burnUpCountDownForRepairOverlay');
                        if ($countdown.length) {
                            new simpleCountdown($countdown, $countdown.data('duration'), null);
                        }
                    }
                }

                // Functions for popup actions
                function goToSpaceDockAndBurnUp() {
                    // Show confirmation dialog first
                    errorBoxDecision(
                        @json(__('t_ingame.facilities_page.burn_up_btn')),
                        @json(__('t_ingame.facilities_page.burn_confirm')),
                        LocalizationStrings.yes,
                        LocalizationStrings.no,
                        function() {
                            // User confirmed, proceed with burn up
                            $.ajax({
                                url: "{{ route('facilities.burnwreckfield') }}",
                                method: "POST",
                                data: {
                                    _token: "{{ csrf_token() }}"
                                },
                                success: function(response) {
                                    if (response.success) {
                                        fadeBox(response.message, false);
                                        // Close the dialog
                                        $('.ui-dialog:has(.repairlayer)').find('.ui-dialog-titlebar-close').click();
                                    } else {
                                        fadeBox(response.message || @json(__('t_ingame.facilities_page.burn_error')), true);
                                    }
                                },
                                error: function() {
                                    fadeBox(@json(__('t_ingame.facilities_page.burn_error')), true);
                                }
                            });
                        },
                        function() {
                            // User cancelled, do nothing
                        }
                    );
                }

                function goToSpaceDockAndRepair() {
                    // Start repairs directly via AJAX
                    $.ajax({
                        url: '{{ route("facilities.startrepairs") }}',
                        method: 'POST',
                        data: {
                            _token: '{{ csrf_token() }}'
                        },
                        success: function(response) {
                            if (response.success) {
                                // Show success message
                                fadeBox(@json(__('wreck_field.repairs_started')));
                                // Close the dialog to prevent confusion
                                $('.ui-dialog:has(.repairlayer)').find('.ui-dialog-titlebar-close').click();

                                // Redirect to facilities page to show repair progress
                                setTimeout(() => {
                                    location.href = "{{ route('facilities.index') }}?openSpaceDock=1";
                                }, 500);
                            } else {
                                // Show error message
                                fadeBox(response.message || @json(__('t_ingame.facilities_page.repairs_start_error')), true);
                            }
                        },
                        error: function(xhr) {
                            // Show error message on AJAX failure
                            console.error('AJAX error:', xhr.status, xhr.statusText);
                            console.error('Response text:', xhr.responseText);

                            // Try to parse JSON if we get a 400 response with JSON body
                            let errorMsg = @json(__('t_ingame.facilities_page.repairs_start_error')) + ': ' + xhr.status;
                            if (xhr.status === 400 && xhr.responseText) {
                                try {
                                    const jsonResponse = JSON.parse(xhr.responseText);
                                    if (jsonResponse.message) {
                                        errorMsg = jsonResponse.message;
                                    }
                                } catch (e) {
                                    // If parsing fails, fall back to default error
                                }
                            }

                            fadeBox(errorMsg, true);
                        }
                    });
                }

                function collectPartialRepairedShips(event) {
                    // Prevent any other event handlers from firing
                    if (event) {
                        event.preventDefault();
                        event.stopPropagation();
                    }

                    // Collect partially repaired ships (after 30 minutes)
                    $.ajax({
                        url: '{{ route("facilities.completerepairs") }}',
                        method: 'POST',
                        data: {
                            _token: '{{ csrf_token() }}'
                        },
                        success: function(response) {
                            if (response.success) {
                                // Close the dialog completely first
                                $('.ui-dialog:has(.repairlayer)').dialog('destroy').remove();

                                // Show success message
                                fadeBox(response.message || @json(__('wreck_field.all_ships_deployed')));

                                // Redirect immediately to facilities page
                                setTimeout(function() {
                                    window.location.href = "{{ route('facilities.index') }}?openSpaceDock=1";
                                }, 100);
                            } else {
                                fadeBox(response.message || @json(__('t_ingame.facilities_page.ships_collect_error')), true);
                            }
                        },
                        error: function(xhr) {
                            let errorMsg = @json(__('t_ingame.facilities_page.ships_collect_error'));
                            if (xhr.responseJSON && xhr.responseJSON.message) {
                                errorMsg = xhr.responseJSON.message;
                            }
                            fadeBox(errorMsg, true);
                        }
                    });
                }

                @php
                    use OGame\Facades\AppUtil;
                    $protectedRes = (isset($currentPlanet) && $currentPlanet !== null) ? $currentPlanet->getProtectedResources() : null;
                @endphp
                reloadResources({
                    "resources": {
                        "population": {
                            "amount": {!! $resources['population']['amount'] !!},
                            "storage": {!! $resources['population']['living_space'] !!},
                            "safeCapacity": {!! $resources['population']['bunker'] !!},
                            "growthRate": {!! $resources['population']['growth_second'] !!},
                            "capableToFeed": {!! $resources['population']['capable_to_feed'] !!},
                            "needFood": {!! $resources['population']['hungry'] > 0 ? 1 : 0 !!},
                            "singleFoodConsumption": {!! $resources['population']['single_food_consumption'] !!},
                            "tooltip": "{{ __('t_lifeforms.resources.population') }}|<table class=\"resourceTooltip\"><tr><th>{{ __('t_lifeforms.resources.available') }}:<\/th><td><span class=\"{{ $resources['population']['hungry'] > 0 ? 'overmark' : 'undermark' }}\">{!! $resources['population']['amount_formatted'] !!}<\/span><\/td><\/tr><tr><th>{{ __('t_lifeforms.resources.living_space') }}:<\/th><td><span class=\"\">{!! $resources['population']['living_space_formatted'] !!}<\/span><\/td><\/tr><tr><th>{{ __('t_lifeforms.resources.satisfied') }}:<\/th><td><span class=\"undermark\">{!! $resources['population']['satisfied_formatted'] !!}<\/span><\/td><\/tr><tr><th>{{ __('t_lifeforms.resources.hungry') }}:<\/th><td><span class=\"overmark\">{!! $resources['population']['hungry_formatted'] !!}<\/span><\/td><\/tr><tr><th>{{ __('t_lifeforms.resources.growth_rate') }}:<\/th><td><span class=\"\">{!! $resources['population']['growth'] > 0 ? ('+' . $resources['population']['growth_formatted'] . '/h') : '&plusmn;0/h' !!}<\/span><\/td><\/tr><tr><th>{{ __('t_lifeforms.resources.bunker_space') }}:<\/th><td><span class=\"middlemark\">{!! $resources['population']['bunker_formatted'] !!}<\/span><\/td><\/tr><\/table>",
                            "classesListItem": ""
                        },
                        "food": {
                            "amount": {!! $resources['food']['amount'] !!},
                            "storage": {!! $resources['food']['storage'] !!},
                            "capableToFeed": {!! $resources['population']['capable_to_feed'] !!},
                            "production": {!! $resources['food']['production_second'] !!},
                            "consumption": {!! $resources['food']['consumption_second'] !!},
                            "timeTillFoodRunsOut": {!! $resources['food']['time_left_seconds'] !!},
                            "vacationMode": "",
                            "tooltip": "{{ __('t_lifeforms.resources.food') }}|<table class=\"resourceTooltip\"><tr><th>{{ __('t_lifeforms.resources.available') }}:<\/th><td><span class=\"\">{!! $resources['food']['amount_formatted'] !!}<\/span><\/td><\/tr><tr><th>{{ __('t_lifeforms.resources.storage_capacity') }}:<\/th><td><span class=\"\">{!! $resources['food']['storage_formatted'] !!}<\/span><\/td><\/tr><tr><th>{{ __('t_lifeforms.resources.overproduction') }}:<\/th><td><span class=\"undermark\">{!! $resources['food']['production_hour'] > 0 ? ('+' . $resources['food']['production_hour_formatted']) : '0' !!}<\/span><\/td><\/tr><tr><th>{{ __('t_lifeforms.resources.consumption') }}:<\/th><td><span class=\"overmark\">-{!! $resources['food']['consumption_hour_formatted'] !!}<\/span><\/td><\/tr><tr><th>{{ __('t_lifeforms.resources.consumed_in') }}:<\/th><td><span class=\"overmark timeTillFoodRunsOut\">{!! $resources['food']['time_left_formatted'] !!}<\/span><\/td><\/tr><\/table>",
                            "classesListItem": ""
                        },
                        "metal": {
                            "amount": {!! $resources['metal']['amount'] !!},
                            "storage": {!! $resources['metal']['storage'] !!},
                            "baseProduction": {!! $resources['metal']['base_production'] !!},
                            "production": {!! $resources['metal']['production_second'] !!},
                            "tooltip": "{{ __('t_ingame.layout.res_metal') }}|<table class=\"resourceTooltip\"><tr><th>{{ __('t_ingame.layout.res_available') }}:<\/th><td><span class=\"\">{!! $resources['metal']['amount_formatted'] !!}<\/span><\/td><\/tr><tr><th>{{ __('t_ingame.layout.res_storage_capacity') }}<\/th><td><span class=\"\">{!! $resources['metal']['storage_formatted'] !!}<\/span><\/td><\/tr><tr><th>{{ __('t_ingame.layout.res_current_production') }}:<\/th><td><span class=\"@if ($resources['metal']['production_hour'] <= 0) overmark @else undermark @endif\">@if ($resources['metal']['production_hour'] > 0)+@endif{!! $resources['metal']['production_hour_formatted'] !!}<\/span><\/td><\/tr><tr><th>{{ __('t_ingame.layout.res_den_capacity') }}:<\/th><td><span class=\"overmark\">{{ $protectedRes !== null ? AppUtil::formatNumberLong($protectedRes->metal->get()) : '0' }}<\/span><\/td><\/tr><\/table>",
                            "classesListItem": "",
                            "shopUrl": "{{ route('shop.index') }}"
                        },
                        "crystal": {
                            "amount": {!! $resources['crystal']['amount'] !!},
                            "storage": {!! $resources['crystal']['storage'] !!},
                            "baseProduction": {!! $resources['crystal']['base_production'] !!},
                            "production": {!! $resources['crystal']['production_second'] !!},
                            "tooltip": "{{ __('t_ingame.layout.res_crystal') }}|<table class=\"resourceTooltip\"><tr><th>{{ __('t_ingame.layout.res_available') }}:<\/th><td><span class=\"\">{!! $resources['crystal']['amount_formatted'] !!}<\/span><\/td><\/tr><tr><th>{{ __('t_ingame.layout.res_storage_capacity') }}<\/th><td><span class=\"\">{!! $resources['crystal']['storage_formatted'] !!}<\/span><\/td><\/tr><tr><th>{{ __('t_ingame.layout.res_current_production') }}:<\/th><td><span class=\"@if ($resources['crystal']['production_hour'] <= 0) overmark @else undermark @endif\">@if ($resources['crystal']['production_hour'] > 0)+@endif{!! $resources['crystal']['production_hour_formatted'] !!}<\/span><\/td><\/tr><tr><th>{{ __('t_ingame.layout.res_den_capacity') }}:<\/th><td><span class=\"overmark\">{{ $protectedRes !== null ? AppUtil::formatNumberLong($protectedRes->crystal->get()) : '0' }}<\/span><\/td><\/tr><\/table>",
                            "classesListItem": "",
                            "shopUrl": "{{ route('shop.index') }}"
                        },
                        "deuterium": {
                            "amount": {!! $resources['deuterium']['amount'] !!},
                            "storage": {!! $resources['deuterium']['storage'] !!},
                            "baseProduction": {!! $resources['deuterium']['base_production'] !!},
                            "production": {!! $resources['deuterium']['production_second'] !!},
                            "tooltip": "{{ __('t_ingame.layout.res_deuterium') }}|<table class=\"resourceTooltip\"><tr><th>{{ __('t_ingame.layout.res_available') }}:<\/th><td><span class=\"\">{!! $resources['deuterium']['amount_formatted'] !!}<\/span><\/td><\/tr><tr><th>{{ __('t_ingame.layout.res_storage_capacity') }}<\/th><td><span class=\"\">{!! $resources['deuterium']['storage_formatted'] !!}<\/span><\/td><\/tr><tr><th>{{ __('t_ingame.layout.res_current_production') }}:<\/th><td><span class=\"@if ($resources['deuterium']['production_hour'] <= 0) overmark @else undermark @endif\">@if ($resources['deuterium']['production_hour'] > 0)+@endif{!! $resources['deuterium']['production_hour_formatted'] !!}<\/span><\/td><\/tr><tr><th>{{ __('t_ingame.layout.res_den_capacity') }}:<\/th><td><span class=\"overmark\">{{ $protectedRes !== null ? AppUtil::formatNumberLong($protectedRes->deuterium->get()) : '0' }}<\/span><\/td><\/tr><\/table>",
                            "classesListItem": "",
                            "shopUrl": "{{ route('shop.index') }}"
                        },
                        "energy": {
                            "amount": {!! $resources['energy']['amount'] !!},
                            "tooltip": "{{ __('t_ingame.layout.res_energy') }}|<table class=\"resourceTooltip\"><tr><th>{{ __('t_ingame.layout.res_available') }}:<\/th><td><span class=\"\">{!! $resources['energy']['amount_formatted'] !!}<\/span><\/td><\/tr><tr><th>{{ __('t_ingame.layout.res_current_production') }}:<\/th><td><span class=\"{{ $resources['energy']['production'] > 0 ? 'undermark' : 'overmark' }}\">{{ $resources['energy']['production'] > 0 ? '+' : '' }}{!! $resources['energy']['production_formatted'] !!}<\/span><\/td><\/tr><tr><th>{{ __('t_ingame.layout.res_consumption') }}<\/th><td><span class=\"{{ $resources['energy']['consumption'] > 0 ? 'overmark' : '' }}\">{{ $resources['energy']['consumption'] > 0 ? '-' : '' }}{!! $resources['energy']['consumption_formatted'] !!}<\/span><\/td><\/tr><\/table>",
                            "classesListItem": ""
                        },
                        "darkmatter": {
                            "amount": {!! $resources['darkmatter']['amount'] !!},
                            "tooltip": "{{ __('t_ingame.layout.res_dark_matter') }}|<table class=\"resourceTooltip\"><tr><th>{{ __('t_ingame.layout.res_available') }}:<\/th><td><span class=\"\">{!! $resources['darkmatter']['amount_formatted'] !!}<\/span><\/td><\/tr><\/table>",
                            "classesListItem": "",
                            "classes": "overlay",
                            "link": "{{ route('payment.overlay') }}",
                            "img": "/img/icons/401d1a91ff40dc7c8acfa4377d3d65.gif"
                        }
                    },
                    "techs": {!! json_encode($currentPlayer->getResearchArray()) !!},
                    "honorScore": {{ (int) ($currentPlayer->getUser()->honor_points ?? 0) }},
                });

                function updateAjaxResourcebox(data) {
                    reloadResources(data);
                }

                function getAjaxResourcebox(callback) {
                    if (typeof callback === 'function' && typeof resourcesBar !== 'undefined' && resourcesBar.resources) {
                        callback(resourcesBar.resources);
                    }
                }

                var changeSettingsLink = "{{ route('options.ajax.change-setting') }}";
                var changeSettingsToken = "{{ csrf_token() }}";
                var eventlistLink = "{{ route('fleet.eventlist.fetch') }}";

                function openAnnouncement() {
                    openOverlay("{{ route('rules.ajax') }}", {
                        'class': 'announcement',
                        zIndex: 4000
                    });
                }

                var planetMoveLoca = {!! json_encode([
                    'askTitle' => __('t_ingame.layout.planet_move_ask_title'),
                    'askCancel'=> __('t_ingame.layout.planet_move_ask_cancel'),
                    'yes'      => __('t_ingame.shared.yes'),
                    'no'       => __('t_ingame.shared.no'),
                    'success'  => __('t_ingame.layout.planet_move_success'),
                    'error'    => __('t_ingame.shared.error'),
                ]) !!};

                function openPlanetRenameGiveupBox() {
                    openOverlay("{{ route('planetabandon.overlay') }}", {
                        title: "{{ __('t_ingame.overview.abandon_rename_modal', ['planet_name' => $currentPlanet->getPlanetName()]) }}",
                        'class': "planetRenameOverlay"
                    });
                }

                var locaPremium = {!! json_encode([
                    'buildingHalfOverlay' => __('t_ingame.layout.premium_building_half'),
                    'buildingFullOverlay' => __('t_ingame.layout.premium_building_full'),
                    'shipsHalfOverlay'    => __('t_ingame.layout.premium_ships_half'),
                    'shipsFullOverlay'    => __('t_ingame.layout.premium_ships_full'),
                    'researchHalfOverlay' => __('t_ingame.layout.premium_research_half'),
                    'researchFullOverlay' => __('t_ingame.layout.premium_research_full'),
                ]) !!};
                var priceBuilding = 750;
                var priceResearch = 750;
                var priceShips = 750;
                var loca = loca || {};
                loca = $.extend({}, loca, {!! json_encode([
                    'error'                => __('t_ingame.shared.error'),
                    'errorNotEnoughDM'     => __('t_ingame.layout.loca_error_not_enough_dm'),
                    'notice'               => __('t_ingame.layout.loca_notice'),
                    'planetGiveupQuestion' => __('t_ingame.layout.loca_planet_giveup'),
                    'moonGiveupQuestion'   => __('t_ingame.layout.loca_moon_giveup'),
                ]) !!});

                function type() {
                    var destination = document.getElementById(textDestination[currentIndex]);
                    if (destination) {
                        if (textContent[currentIndex].substr(currentChar, 1) == "<" && linetwo != 1) {
                            while (textContent[currentIndex].substr(currentChar, 1) != ">") {
                                currentChar++;
                            }
                        }
                        if (linetwo == 1) {
                            destination.innerHTML = textContent[currentIndex];
                            currentChar = destination.innerHTML = textContent[currentIndex].length + 1;
                        } else {
                            destination.innerHTML = textContent[currentIndex].substr(0, currentChar) + "_";
                            currentChar++;
                        }
                        if (currentChar > textContent[currentIndex].length) {
                            destination.innerHTML = textContent[currentIndex];
                            currentIndex++;
                            currentChar = 0;
                            if (currentIndex < textContent.length) {
                                type();
                            }
                        } else {
                            setTimeout("type()", 15);
                        }
                    }
                }

                function planetRenamed(data) {
                    if (data["status"]) {
                        $("#planetNameHeader").html(data["newName"]);
                        reloadPage();
                        $(".overlayDiv.planetRenameOverlay").dialog('close');
                    }
                    errorBoxAsArray(data["errorbox"]);
                }

                function reloadPage() {
                    location.href = "{{ url()->current() }}";
                }

                var demolish_id;
                var buildUrl;

                function loadDetails(type) {
                    url = "{{ route('overview.index', ['ajax' => 1]) }}";
                    if (typeof (detailUrl) != 'undefined') {
                        url = detailUrl;
                    }
                    $.get(url, {type: type}, function (data) {
                        $("#detail").html(data);
                        $("#techDetailLoading").hide();
                        $("input[type='text']:first", document.forms["form"]).focus();
                        $(document).trigger("ajaxShowElement", (typeof techID === 'undefined' ? 0 : techID));
                    });
                }

                function sendBuildRequest(url, ev, showSlotWarning) {
                    console.debug("sendBuildRequest");
                    if (ev != undefined) {
                        var keyCode;
                        if (window.event) {
                            keyCode = window.event.keyCode;
                        } else if (ev) {
                            keyCode = ev.which;
                        } else {
                            return true;
                        }
                        console.debug("KeyCode: " + keyCode);
                        if (keyCode != 13 || $('#premiumConfirmButton')) {
                            return true;
                        }
                    }

                    function build() {
                        if (url == null) {
                            sendForm();
                        } else {
                            fastBuild();
                        }
                    }

                    if (url == null) {
                        fallBackFunc = sendForm;
                    } else {
                        fallBackFunc = build;
                        buildUrl = url;
                    }
                    if (showSlotWarning) {
                        build();
                    } else {
                        build();
                    }
                    return false;
                }

                function fastBuild() {
                    location.href = buildUrl;
                    return false;
                }

                function sendForm() {
                    document.form.submit();
                    return false;
                }

                function demolishBuilding(id, question) {
                    demolish_id = id;
                    question += "<br/><br/>" + $("#demolish" + id).html();
                    errorBoxDecision("Caution", "" + question + "", "yes", "No", demolishStart);
                    errorBoxDecision(LocalizationStrings.attention, "" + question + "", LocalizationStrings.yes, LocalizationStrings.no, demolishStart);
                }

                function demolishStart() {
                    window.location.replace("{{ route('resources.index', ['modus' => 3]) }}&token=9c8a2a05984ebfd30e88ea2fd9da03df&type=" + demolish_id);
                }

                $('#planet').find('h2 a').hover(function () {
                    $('#planet').find('h2 a img').toggleClass('hinted');
                }, function () {
                    $('#planet').find('h2 a img').toggleClass('hinted');
                });
                var player = {hasCommander: false};
                var localizedBBCode = {!! json_encode([
                    'bold'               => __('t_ingame.messages.bbcode_bold'),
                    'italic'             => __('t_ingame.messages.bbcode_italic'),
                    'underline'          => __('t_ingame.messages.bbcode_underline'),
                    'stroke'             => __('t_ingame.messages.bbcode_stroke'),
                    'sub'                => __('t_ingame.messages.bbcode_sub'),
                    'sup'                => __('t_ingame.messages.bbcode_sup'),
                    'fontColor'          => __('t_ingame.messages.bbcode_font_color'),
                    'fontSize'           => __('t_ingame.messages.bbcode_font_size'),
                    'backgroundColor'    => __('t_ingame.messages.bbcode_bg_color'),
                    'backgroundImage'    => __('t_ingame.messages.bbcode_bg_image'),
                    'tooltip'            => __('t_ingame.messages.bbcode_tooltip'),
                    'alignLeft'          => __('t_ingame.messages.bbcode_align_left'),
                    'alignCenter'        => __('t_ingame.messages.bbcode_align_center'),
                    'alignRight'         => __('t_ingame.messages.bbcode_align_right'),
                    'alignJustify'       => __('t_ingame.messages.bbcode_align_justify'),
                    'block'              => __('t_ingame.messages.bbcode_block'),
                    'code'               => __('t_ingame.messages.bbcode_code'),
                    'spoiler'            => __('t_ingame.messages.bbcode_spoiler'),
                    'moreopts'           => __('t_ingame.messages.bbcode_moreopts'),
                    'list'               => __('t_ingame.messages.bbcode_list'),
                    'hr'                 => __('t_ingame.messages.bbcode_hr'),
                    'picture'            => __('t_ingame.messages.bbcode_picture'),
                    'link'               => __('t_ingame.messages.bbcode_link'),
                    'email'              => __('t_ingame.messages.bbcode_email'),
                    'player'             => __('t_ingame.messages.bbcode_player'),
                    'item'               => __('t_ingame.messages.bbcode_item'),
                    'coordinates'        => __('t_ingame.messages.bbcode_coordinates'),
                    'preview'            => __('t_ingame.messages.bbcode_preview'),
                    'textPlaceHolder'    => __('t_ingame.messages.bbcode_text_ph'),
                    'playerPlaceHolder'  => __('t_ingame.messages.bbcode_player_ph'),
                    'itemPlaceHolder'    => __('t_ingame.messages.bbcode_item_ph'),
                    'coordinatePlaceHolder' => __('t_ingame.messages.bbcode_coord_ph'),
                    'charsLeft'          => __('t_ingame.messages.bbcode_chars_left'),
                    'colorPicker'        => ['ok' => __('t_ingame.messages.bbcode_ok'), 'cancel' => __('t_ingame.messages.bbcode_cancel'), 'rgbR' => 'R', 'rgbG' => 'G', 'rgbB' => 'B'],
                    'backgroundImagePicker' => ['ok' => __('t_ingame.messages.bbcode_ok'), 'repeatX' => __('t_ingame.messages.bbcode_repeat_x'), 'repeatY' => __('t_ingame.messages.bbcode_repeat_y')],
                    'playerList'         => __('t_ingame.chat.player_list'),
                    'filterBy'           => __('t_ingame.chat.filter_by'),
                    'onlineChats'        => __('t_ingame.chat.online_chats'),
                    'activeChats'        => __('t_ingame.chat.active_chats'),
                    'buddies'            => __('t_ingame.chat.buddies'),
                    'noBuddies'          => __('t_ingame.chat.no_buddies'),
                    'alliance'           => __('t_ingame.chat.alliance'),
                    'allianceChat'       => __('t_ingame.chat.alliance_chat'),
                    'strangers'          => __('t_ingame.chat.strangers'),
                    'noStrangers'        => __('t_ingame.chat.no_strangers'),
                    'errorLoadingBuddies' => __('t_ingame.chat.error_loading_buddies'),
                ]) !!}, itemNames = {
                    "090a969b05d1b5dc458a6b1080da7ba08b84ec7f": "Bronze Crystal Booster",
                    "e254352ac599de4dd1f20f0719df0a070c623ca8": "Bronze Deuterium Booster",
                    "b956c46faa8e4e5d8775701c69dbfbf53309b279": "Bronze Metal Booster",
                    "3c9f85221807b8d593fa5276cdf7af9913c4a35d": "Bronze Crystal Booster",
                    "422db99aac4ec594d483d8ef7faadc5d40d6f7d3": "Silver Crystal Booster",
                    "118d34e685b5d1472267696d1010a393a59aed03": "Gold Crystal Booster",
                    "d3d541ecc23e4daa0c698e44c32f04afd2037d84": "DETROID Bronze",
                    "0968999df2fe956aa4a07aea74921f860af7d97f": "DETROID Gold",
                    "27cbcd52f16693023cb966e5026d8a1efbbfc0f9": "DETROID Silver",
                    "d9fa5f359e80ff4f4c97545d07c66dbadab1d1be": "Bronze Deuterium Booster",
                    "e4b78acddfa6fd0234bcb814b676271898b0dbb3": "Silver Deuterium Booster",
                    "5560a1580a0330e8aadf05cb5bfe6bc3200406e2": "Gold Deuterium Booster",
                    "40f6c78e11be01ad3389b7dccd6ab8efa9347f3c": "KRAKEN Bronze",
                    "929d5e15709cc51a4500de4499e19763c879f7f7": "KRAKEN Gold",
                    "4a58d4978bbe24e3efb3b0248e21b3b4b1bfbd8a": "KRAKEN Silver",
                    "de922af379061263a56d7204d1c395cefcfb7d75": "Bronze Metal Booster",
                    "ba85cc2b8a5d986bbfba6954e2164ef71af95d4a": "Silver Metal Booster",
                    "05294270032e5dc968672425ab5611998c409166": "Gold Metal Booster",
                    "be67e009a5894f19bbf3b0c9d9b072d49040a2cc": "Bronze Moon Fields",
                    "05ee9654bd11a261f1ff0e5d0e49121b5e7e4401": "Gold Moon Fields",
                    "c21ff33ba8f0a7eadb6b7d1135763366f0c4b8bf": "Silver Moon Fields",
                    "485a6d5624d9de836d3eb52b181b13423f795770": "Bronze M.O.O.N.S.",
                    "45d6660308689c65d97f3c27327b0b31f880ae75": "Gold M.O.O.N.S.",
                    "fd895a5c9fd978b9c5c7b65158099773ba0eccef": "Silver M.O.O.N.S.",
                    "da4a2a1bb9afd410be07bc9736d87f1c8059e66d": "NEWTRON Bronze",
                    "8a4f9e8309e1078f7f5ced47d558d30ae15b4a1b": "NEWTRON Gold",
                    "d26f4dab76fdc5296e3ebec11a1e1d2558c713ea": "NEWTRON Silver",
                    "16768164989dffd819a373613b5e1a52e226a5b0": "Bronze Planet Fields",
                    "04e58444d6d0beb57b3e998edc34c60f8318825a": "Gold Planet Fields",
                    "0e41524dc46225dca21c9119f2fb735fd7ea5cb3": "Silver Planet Fields"
                };
                $(document).ready(function () {
                    initIndex();
                    @if (request()->has('openDirectives'))
                        setTimeout(function() {
                            $('#ipiInnerMenuContentHolder').trigger('click');
                        }, 250);
                    @endif
                    initOverview();
                    initBuffBar();
                    tabletInitOverviewAdvice();

                    ogame.chat.showPlayerList('#chatBarPlayerList .cb_playerlist_box');
                    ogame.chat.showPlayerList('#sideBar');
                    var initChatAsyncInterval = window.setInterval(initChatAsync, 100);

                    function initChatAsync() {
                        if (ogame.chat.isLoadingPlayerList === false && ogame.chat.playerList !== null) {
                            clearInterval(initChatAsyncInterval);
                            ogame.chat.initChatBar(playerId);
                            ogame.chat.initChat(playerId, isMobile, {{ auth()->user()->alliance_id ?? 'null' }});
                            ogame.chat.updateCustomScrollbar($('.scrollContainer'));
                        }
                    }

                    $.ajaxSetup({
                        headers: {
                            'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content')
                        }
                    });

                    // Chat speech bubble icon now links to /chat page directly.
                });</script>            <!-- END JAVASCRIPT -->


            <script type="text/javascript">var visibleChats = {"players": [], "associations": []};
    var bigChatLink = "{{ route('overview.index') }}";
    var locaKeys = {!! json_encode([
        'bold'               => __('t_ingame.messages.bbcode_bold'),
        'italic'             => __('t_ingame.messages.bbcode_italic'),
        'underline'          => __('t_ingame.messages.bbcode_underline'),
        'stroke'             => __('t_ingame.messages.bbcode_stroke'),
        'sub'                => __('t_ingame.messages.bbcode_sub'),
        'sup'                => __('t_ingame.messages.bbcode_sup'),
        'fontColor'          => __('t_ingame.messages.bbcode_font_color'),
        'fontSize'           => __('t_ingame.messages.bbcode_font_size'),
        'backgroundColor'    => __('t_ingame.messages.bbcode_bg_color'),
        'backgroundImage'    => __('t_ingame.messages.bbcode_bg_image'),
        'tooltip'            => __('t_ingame.messages.bbcode_tooltip'),
        'alignLeft'          => __('t_ingame.messages.bbcode_align_left'),
        'alignCenter'        => __('t_ingame.messages.bbcode_align_center'),
        'alignRight'         => __('t_ingame.messages.bbcode_align_right'),
        'alignJustify'       => __('t_ingame.messages.bbcode_align_justify'),
        'block'              => __('t_ingame.messages.bbcode_block'),
        'code'               => __('t_ingame.messages.bbcode_code'),
        'spoiler'            => __('t_ingame.messages.bbcode_spoiler'),
        'moreopts'           => __('t_ingame.messages.bbcode_moreopts'),
        'list'               => __('t_ingame.messages.bbcode_list'),
        'hr'                 => __('t_ingame.messages.bbcode_hr'),
        'picture'            => __('t_ingame.messages.bbcode_picture'),
        'link'               => __('t_ingame.messages.bbcode_link'),
        'email'              => __('t_ingame.messages.bbcode_email'),
        'player'             => __('t_ingame.messages.bbcode_player'),
        'item'               => __('t_ingame.messages.bbcode_item'),
        'coordinates'        => __('t_ingame.messages.bbcode_coordinates'),
        'preview'            => __('t_ingame.messages.bbcode_preview'),
        'textPlaceHolder'    => __('t_ingame.messages.bbcode_text_ph'),
        'playerPlaceHolder'  => __('t_ingame.messages.bbcode_player_ph'),
        'itemPlaceHolder'    => __('t_ingame.messages.bbcode_item_ph'),
        'coordinatePlaceHolder' => __('t_ingame.messages.bbcode_coord_ph'),
        'charsLeft'          => __('t_ingame.messages.bbcode_chars_left'),
        'colorPicker'        => ['ok' => __('t_ingame.messages.bbcode_ok'), 'cancel' => __('t_ingame.messages.bbcode_cancel'), 'rgbR' => 'R', 'rgbG' => 'G', 'rgbB' => 'B'],
        'backgroundImagePicker' => ['ok' => __('t_ingame.messages.bbcode_ok'), 'repeatX' => __('t_ingame.messages.bbcode_repeat_x'), 'repeatY' => __('t_ingame.messages.bbcode_repeat_y')],
        'playerList'         => __('t_ingame.chat.player_list'),
        'filterBy'           => __('t_ingame.chat.filter_by'),
        'onlineChats'        => __('t_ingame.chat.online_chats'),
        'activeChats'        => __('t_ingame.chat.active_chats'),
        'buddies'            => __('t_ingame.chat.buddies'),
        'noBuddies'          => __('t_ingame.chat.no_buddies'),
        'alliance'           => __('t_ingame.chat.alliance'),
        'allianceChat'       => __('t_ingame.chat.alliance_chat'),
        'strangers'          => __('t_ingame.chat.strangers'),
        'noStrangers'        => __('t_ingame.chat.no_strangers'),
        'errorLoadingBuddies' => __('t_ingame.chat.error_loading_buddies'),
    ]) !!};</script>

            @yield('content')
        </div>
    </div>
    <div id="right">
        <div class="drawer-close-btn js-close-drawer">
            <span>{{ __('t_ingame.layout.planets') }}</span>
            <span>&times;</span>
        </div>
        <div id="planetbarcomponent" class="">
            <div id="rechts">
                @php
                    // Get all current query parameters
                    $currentQueryParams = request()->query();
                    $totalPlanets = $currentPlayer->planets->planetCount();
                    $useCompactLayout = $totalPlanets >= 6;
                @endphp
                <div id="{{ $useCompactLayout ? 'cutty' : 'norm' }}">
                    <div id="{{ $useCompactLayout ? 'myPlanets' : 'myWorlds' }}">
                        <div id="countColonies">
                            <p class="textCenter">
                                <span>{{ $currentPlayer->planets->planetCount() }}/{{ $currentPlayer->getMaxPlanetAmount() }}</span> {{ __('t_ingame.layout.planets') }}
                            </p>
                        </div>
                        <div id="planetList">
                            @foreach ($planets->allPlanets() as $key => $planet)
                                @php
                                    // Set or replace the 'cp' parameter
                                    $currentQueryParams['cp'] = $planet->getPlanetId();
                                    // Generate the URL to the current route with the updated query parameters
                                    $urlToPlanetWithUpdatedParam = request()->url() . '?' . http_build_query($currentQueryParams);
                                @endphp
                                <div class="smallplanet {{ $useCompactLayout ? 'smaller' : '' }} {{ ($planet->getPlanetId() === $currentPlanet->getPlanetId() && $currentPlayer->planets->allCount() > 1) ? 'hightlightPlanet' : '' }}"
                                     data-planet-id="{{ $planet->getPlanetId() }}" id="planet-{{ $key + 1 }}">
                                    <a href="{{ $urlToPlanetWithUpdatedParam }}"
                                       data-link="{{ $urlToPlanetWithUpdatedParam }}"
                                       title="<b>{{ $planet->getPlanetName() }} [{{ $planet->getPlanetCoordinates()->asString() }}]</b><br/>
                                        {{-- @lang('Lifeform'): Humans<br/> --}}
                                        {{ OGame\Facades\AppUtil::formatNumber($planet->getPlanetDiameter()) }}km ({{ $planet->getBuildingCount() }}/{{ $planet->getPlanetFieldMax() }})<br>
                                        {{ $planet->getPlanetTempMin() }} {{ __('t_ingame.overview.temp_to') }} {{ $planet->getPlanetTempMax() }}°C<br/>
                                        <a href=&quot;{{ $urlToPlanetWithUpdatedParam }}&quot; style=&quot;border-color: #ffcc00; color: #ffcc00;&quot;>&rarr; {{ $planet->getPlanetName() }}</a><br/>
                                        <a href=&quot;{{ route('overview.index') }}?cp={{ $planet->getPlanetId() }}&quot;>{{ __('t_ingame.layout.menu_overview') }}</a><br/>
                                        <a href=&quot;{{ route('resources.index') }}?cp={{ $planet->getPlanetId() }}&quot;>{{ __('t_ingame.layout.menu_resources') }}</a><br/>
                                        <a href=&quot;{{ route('research.index') }}?cp={{ $planet->getPlanetId() }}&quot;>{{ __('t_ingame.layout.menu_research') }}</a><br/>
                                        <a href=&quot;{{ route('facilities.index') }}?cp={{ $planet->getPlanetId() }}&quot;>{{ __('t_ingame.layout.menu_facilities') }}</a><br/>
                                        <a href=&quot;{{ route('shipyard.index') }}?cp={{ $planet->getPlanetId() }}&quot;>{{ __('t_ingame.layout.menu_shipyard') }}</a><br/>
                                        <a href=&quot;{{ route('defense.index') }}?cp={{ $planet->getPlanetId() }}&quot;>{{ __('t_ingame.layout.menu_defense') }}</a><br/>
                                        <a href=&quot;{{ route('fleet.index') }}?cp={{ $planet->getPlanetId() }}&quot;>{{ __('t_ingame.layout.menu_fleet') }}</a><br/>
                                        <a href=&quot;{{ route('galaxy.index') }}?cp={{ $planet->getPlanetId() }}&quot;>{{ __('t_ingame.layout.menu_galaxy') }}</a><br/>"
                                       class="planetlink {{ ($planet->getPlanetId() === $currentPlanet->getPlanetId() && $currentPlayer->planets->allCount() > 1) ? 'active' : '' }} tooltipRight tooltipClose js_hideTipOnMobile ipiHintable"
                                       data-ipi-hint="ipiPlanetHomeplanet">
                                        @if ($useCompactLayout)
                                            <div class="planetBarSpaceObjectContainer" style="height: 33px">
                                                <div class="planetBarSpaceObjectHighlightContainer" style="width: 25px; height: 25px;"></div>
                                                <img id="planetBarSpaceObjectImg_{{ $planet->getPlanetId() }}"
                                                     class="planetPic js_replace2x"
                                                     alt="{{ $planet->getPlanetName() }}"
                                                     src="{!! asset('img/planets/medium/' . $planet->getPlanetBiomeType() . '_' . $planet->getPlanetImageType() . '.png') !!}"
                                                     width="30" height="30">
                                            </div>
                                        @else
                                            <img class="planetPic js_replace2x"
                                                 alt="{{ $planet->getPlanetName() }}"
                                                 src="{!! asset('img/planets/medium/' . $planet->getPlanetBiomeType() . '_' . $planet->getPlanetImageType() . '.png') !!}"
                                                 width="48" height="48">
                                        @endif
                                        <span class="planet-name ">{!! $planet->getPlanetName() !!}</span>
                                        <span class="planet-koords ">[{!! $planet->getPlanetCoordinates()->asString() !!}]</span>
                                    </a>

                                    @if ($planet->isBuilding())
                                        <a class="constructionIcon tooltip js_hideTipOnMobile tpd-hideOnClickOutside"
                                           data-link="{{ $urlToPlanetWithUpdatedParam }}"
                                           href="{{ $urlToPlanetWithUpdatedParam }}"
                                           title="">
                                            @if ($planet->isDowngrading())
                                                <span class="icon12px icon_wrench_red"></span>
                                            @else
                                                <span class="icon12px icon_wrench"></span>
                                            @endif
                                        </a>
                                    @endif

                                    @if ($planet->hasMoon())
                                        @php
                                            $moon = $planet->moon();
                                            $currentQueryParams['cp'] = $moon->getPlanetId();
                                            $urlToMoonWithUpdatedParam = request()->url() . '?' . http_build_query($currentQueryParams);
                                        @endphp
                                        <a class="moonlink {{ ($moon->getPlanetId() === $currentPlanet->getPlanetId() && $currentPlayer->planets->allCount() > 1) ? 'active' : '' }} tooltipLeft tooltipClose js_hideTipOnMobile"
                                           title="<b>{{ $moon->getPlanetName() }} [{{ $moon->getPlanetCoordinates()->asString() }}]</b><br>
                                           {{ OGame\Facades\AppUtil::formatNumber($moon->getPlanetDiameter()) }}km ({{ $moon->getBuildingCount() }}/{{ $moon->getPlanetFieldMax() }})<br/>
                                           <a href=&quot;{{ $urlToMoonWithUpdatedParam }}&quot; style=&quot;border-color: #ffcc00; color: #ffcc00;&quot;>&rarr; {{ $moon->getPlanetName() }}</a><br/>
                                           <a href=&quot;{{ route('overview.index') }}?cp={{ $moon->getPlanetId() }}&quot;>{{ __('t_ingame.layout.menu_overview') }}</a><br/>
                                           <a href=&quot;{{ route('resources.index') }}?cp={{ $moon->getPlanetId() }}&quot;>{{ __('t_ingame.layout.menu_resources') }}</a><br/>
                                           <a href=&quot;{{ route('facilities.index') }}?cp={{ $moon->getPlanetId() }}&quot;>{{ __('t_ingame.layout.menu_facilities') }}</a><br/>
                                           <a href=&quot;{{ route('defense.index') }}?cp={{ $moon->getPlanetId() }}&quot;>{{ __('t_ingame.layout.menu_defense') }}</a><br/>
                                           <a href=&quot;{{ route('fleet.index') }}?cp={{ $moon->getPlanetId() }}&quot;>{{ __('t_ingame.layout.menu_fleet') }}</a><br/>
                                           <a href=&quot;{{ route('galaxy.index') }}?cp={{ $moon->getPlanetId() }}&quot;>{{ __('t_ingame.layout.menu_galaxy') }}</a><br/>"
                                           href="{{ $urlToMoonWithUpdatedParam }}"
                                           data-link="{{ $urlToMoonWithUpdatedParam }}"
                                           data-jumpgatelevel="0">
                                            @if ($useCompactLayout)
                                                <div class="planetBarSpaceObjectContainer" style="height: 20px">
                                                    <div class="planetBarSpaceObjectHighlightContainer" style="width: 16px; height: 16px;"></div>
                                                    <img id="planetBarSpaceObjectImg_{{ $moon->getPlanetId() }}"
                                                         src="/img/moons/small/{{ $moon->getPlanetImageType() }}.gif"
                                                         width="16" height="16"
                                                         alt="Moon"
                                                         class="icon-moon">
                                                </div>
                                            @else
                                                <img src="/img/moons/small/{{ $moon->getPlanetImageType() }}.gif"
                                                     width="16" height="16"
                                                     alt="Moon"
                                                     class="icon-moon">
                                            @endif
                                        </a>
                                    @endif

                                    @php
                                        // Check for wreck field at this planet's coordinates
                                        // Only show wreck field icon for planets, not moons
                                        // Load active or blocked wreck field (skip repairing ones)
                                        $wreckFieldService = new \OGame\Services\WreckFieldService($currentPlayer, app(\OGame\Services\SettingsService::class));
                                        $wreckFieldLoaded = $wreckFieldService->loadActiveOrBlockedForCoordinates($planet->getPlanetCoordinates());
                                        $wreckField = null;

                                        if ($wreckFieldLoaded) {
                                            $wreckFieldModel = $wreckFieldService->getWreckField();
                                            if ($wreckFieldModel && $wreckFieldModel->getTotalShips() > 0) {
                                                $wreckField = $wreckFieldModel;
                                            }
                                        }
                                    @endphp

                                    @if ($wreckField && in_array($wreckField->status, ['active', 'blocked']) && !$planet->isMoon())
                                        @php
                                            $hasSpaceDock = $planet->getObjectLevel('space_dock') > 0;
                                            $isOwner = $wreckField->owner_player_id === $currentPlayer->getId();
                                        @endphp
                                        @if ($isOwner && $hasSpaceDock)
                                        <a class="wreckFieldIcon tooltip js_hideTipOnMobile"
                                           title="{{ __('wreck_field.wreck_field') }}"
                                           href="javascript:void(0);" onclick="openFacilitiesSpaceDock();">
                                            <span class="icon icon_wreck_field"></span>
                                        </a>
                                        @endif
                                    @endif
                                </div>
                            @endforeach
                        </div>
                    </div>
                </div>
            </div>
        </div>

    </div>
</div>

<!-- Chat Bar -->
<div id="chatBar">
    <ul class="chat_bar_list">
        <li id="chatBarPlayerList" class="chat_bar_pl_list_item">
            <div class="cb_playerlist_box"
                 style="display:none;">
            </div>
            <span class="onlineCount">{{ __('t_ingame.layout.contacts_online', ['count' => $onlineBuddiesCount]) }}</span>
        </li>
    </ul><!-- END Chat Bar List -->
</div>
<!-- END Chat Bar -->

<button class="scroll_to_top">
    <span class="arrow"></span>{{ __('t_ingame.layout.back_to_top') }}
</button>

<div id="siteFooter">
    <div class="content" style="font-size:10px">
        <div class="fleft textLeft">
            <a href="https://github.com/lanedirt/ogamex/releases" target="_blank" class="tooltip js_hideTipOnMobile"
               title="{{ __('t_ingame.layout.patch_notes') }}">
                {{ \OGame\Facades\GitInfoUtil::getAppVersion() }}</a>
            <a class="homeLink" href="https://github.com/lanedirt/ogamex" target="_blank">©
                OGameX. {{ __('t_ingame.layout.all_rights_reserved') }}</a>
        </div>
        <div class="fright textRight">
            <a href="{{ route('serversettings.overlay') }}" class="overlay"
               data-overlay-title="{{ __('t_ingame.layout.server_settings') }}" data-overlay-class="serversettingsoverlay"
               data-overlay-popup-width="400" data-overlay-popup-height="510">{{ __('t_ingame.layout.server_settings') }}</a>|
            <a href="http://wiki.ogame.org/" target="_blank">{{ __('t_ingame.layout.help') }}</a>|
            @php $localeActive = $locale ?? app()->getLocale(); @endphp
            <a href="{{ route('language.switch', ['lang' => 'en']) }}" @if($localeActive === 'en') class="bold" @endif>EN</a>|
            <a href="{{ route('language.switch', ['lang' => 'it']) }}" @if($localeActive === 'it') class="bold" @endif>IT</a>|
            <a href="{{ route('language.switch', ['lang' => 'nl']) }}" @if($localeActive === 'nl') class="bold" @endif>NL</a>|
            <a href="{{ route('language.switch', ['lang' => 'fr']) }}" @if($localeActive === 'fr') class="bold" @endif>FR</a>|
            <a href="{{ route('language.switch', ['lang' => 'zh-TW']) }}" @if($localeActive === 'zh-TW') class="bold" @endif>繁體中文</a>|
            <a href="#">{{ __('t_ingame.layout.board') }}</a>|
            <a class="overlay" href="{{ route('rules.ajax') }}"
               data-overlay-title="{{ __('t_ingame.layout.rules') }}">{{ __('t_ingame.layout.rules') }}</a>|
            <a class="overlay" href="{{ route('legal.ajax') }}"
               data-overlay-title="{{ __('t_ingame.layout.legal') }}">{{ __('t_ingame.layout.legal') }}</a>
        </div>
    </div><!-- -->
</div>

<!-- #MMO:NETBAR# -->
<div id="pagefoldtarget"></div>

<!-- ogame/en ingame 16.12.2017 12:46 -->
<script type="text/javascript">
    //mmoInitSelect();
    //mmoTicker();    mmoToggleDisplay.init("mmoGamesOverviewPanel");

    @if (\Session::has('success'))
    $(document).ready(function () {
        fadeBox("{!! \Session::get('success') !!}", 0);
    });
    @endif
    @if (\Session::has('error'))
    $(document).ready(function () {
        fadeBox("{!! \Session::get('error') !!}", 1);
    });
    @endif
    @if (\Session::has('success_logout'))
    $(document).ready(function () {
        errorBoxNotify(LocalizationStrings.ok, "{!! \Session::get('success_logout') !!}", LocalizationStrings.ok, redirectLogout);
    });
    @endif
</script>


<!-- #/MMO:NETBAR# -->
<div id="decisionTB" style="display:none;">
    <div id="errorBoxDecision" class="errorBox TBfixedPosition">
        <div class="head"><h4 id="errorBoxDecisionHead">-</h4></div>
        <div class="middle">
            <span id="errorBoxDecisionContent">-</span>
            <div class="response">
                <div style="float:left; width:180px;">
                    <a href="javascript:void(0);" class="yes"><span id="errorBoxDecisionYes">.</span></a>
                </div>
                <div style="float:left; width:180px;">
                    <a href="javascript:void(0);" class="no"><span id="errorBoxDecisionNo">.</span></a>
                </div>
                <br class="clearfloat"/>
            </div>
        </div>
        <div class="foot"></div>
    </div>
</div>

<div id="fadeBox" class="fadeBox fixedPostion" style="display:none;">
    <span id="fadeBoxStyle" class="success"></span>
    <p id="fadeBoxContent"></p>
</div>

<div id="notifyTB" style="display:none;">
    <div id="errorBoxNotify" class="errorBox TBfixedPosition">
        <div class="head"><h4 id="errorBoxNotifyHead">-</h4></div>
        <div class="middle">
            <span id="errorBoxNotifyContent">-</span>
            <div class="response">
                <div>
                    <a href="javascript:void(0);" class="ok">
                        <span id="errorBoxNotifyOk">.</span>
                    </a>
                </div>
                <br class="clearfloat"/>
            </div>
        </div>
        <div class="foot"></div>
    </div>
</div>
    <nav id="mobileBottomNav" aria-label="Mobile Navigation">
        <a href="{{ route('overview.index') }}" class="mobile-bottom-tab {{ (Request::is('overview') || Request::is('productionqueue')) ? 'active' : '' }}">
            <span class="tab-icon"><span class="menuImage overview {{ Request::is('overview') ? 'highlighted' : '' }}" style="display: inline-block; transform: scale(0.75); vertical-align: middle;"></span></span>
            <span class="tab-label">{{ __('t_ingame.layout.menu_overview') }}</span>
        </a>
        <a href="{{ route('resources.index') }}" class="mobile-bottom-tab {{ Request::is('resources*') ? 'active' : '' }}">
            <span class="tab-icon"><span class="menuImage resources {{ Request::is('resources*') ? 'highlighted' : '' }}" style="display: inline-block; transform: scale(0.75); vertical-align: middle;"></span></span>
            <span class="tab-label">{{ __('t_ingame.layout.menu_resources') }}</span>
        </a>
        <a href="{{ route('fleet.index') }}" class="mobile-bottom-tab {{ Request::is('fleet*') ? 'active' : '' }}">
            <span class="tab-icon"><span class="menuImage fleet1 {{ Request::is('fleet*') ? 'highlighted' : '' }}" style="display: inline-block; transform: scale(0.75); vertical-align: middle;"></span></span>
            <span class="tab-label">{{ __('t_ingame.layout.menu_fleet') }}</span>
        </a>
        <a href="{{ route('galaxy.index') }}" class="mobile-bottom-tab {{ Request::is('galaxy*') ? 'active' : '' }}">
            <span class="tab-icon"><span class="menuImage galaxy {{ Request::is('galaxy*') ? 'highlighted' : '' }}" style="display: inline-block; transform: scale(0.75); vertical-align: middle;"></span></span>
            <span class="tab-label">{{ __('t_ingame.layout.menu_galaxy') }}</span>
        </a>
        <a href="{{ route('messages.index') }}" class="mobile-bottom-tab {{ Request::is('messages*') ? 'active' : '' }}">
            <span class="tab-icon" style="position: relative;">
                <span class="icon icon_mail" style="display: inline-block; vertical-align: middle;"></span>
                @if ($unreadMessagesCount > 0)
                    <span class="mobile-bottom-badge">{{ $unreadMessagesCount > 99 ? '99+' : $unreadMessagesCount }}</span>
                @endif
            </span>
            <span class="tab-label">{{ __('t_ingame.layout.menu_messages') }}</span>
        </a>
    </nav>
</body>
</html>
