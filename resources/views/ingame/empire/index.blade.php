@extends('ingame.layouts.main')

@section('content')
<style>
    body#empire #pageContent {
        width: auto;
        max-width: 98vw;
        min-width: 990px;
    }
    body#empire #middle {
        width: 670px;
        max-width: calc(100% - 330px);
        overflow-x: hidden;
    }
    body#empire #empireComponent {
        width: 100%;
        padding-bottom: 20px;
    }
    body#empire #empireComponent #mainContent {
        width: 100%;
        max-width: 100%;
        margin: 0;
    }
    .top-scrollbar-container {
        position: sticky;
        top: 0;
        z-index: 40;
        overflow-x: auto;
        overflow-y: hidden;
        height: 16px;
        margin: 6px 0 10px 0;
        background: rgba(13, 16, 20, 0.95);
        border: 1px solid #1f2730;
        border-radius: 4px;
        display: none;
    }
    .empire-scroll-container {
        width: 100%;
        overflow-x: auto;
        overflow-y: visible;
        padding-bottom: 8px;
    }
    .top-scrollbar-container::-webkit-scrollbar,
    .empire-scroll-container::-webkit-scrollbar {
        height: 10px;
    }
    .top-scrollbar-container::-webkit-scrollbar-track,
    .empire-scroll-container::-webkit-scrollbar-track {
        background: #0d1014;
        border-radius: 4px;
    }
    .top-scrollbar-container::-webkit-scrollbar-thumb,
    .empire-scroll-container::-webkit-scrollbar-thumb {
        background: #28394a;
        border-radius: 4px;
        border: 1px solid #3c546d;
    }
    .top-scrollbar-container::-webkit-scrollbar-thumb:hover,
    .empire-scroll-container::-webkit-scrollbar-thumb:hover {
        background: #476685;
    }
    .top-scrollbar-inner {
        height: 16px;
    }
    #empireComponent #mainWrapper {
        display: flex;
        flex-wrap: nowrap;
        min-width: 0;
        margin: 0;
        padding: 10px 0 30px;
    }
    #empireComponent .header {
        width: 176px;
    }
    #empireComponent .planet {
        width: 160px;
    }
    #empireComponent .header {
        flex-shrink: 0;
        position: sticky;
        left: 0;
        z-index: 25;
        background: #000000;
        box-shadow: 4px 0 8px rgba(0, 0, 0, 0.85);
    }
    #empireComponent #wrapTL,
    #empireComponent .firstCat {
        background: #000000;
    }
    #empireComponent .planetWrapper {
        display: flex;
        flex-wrap: nowrap;
        flex-shrink: 0;
    }
    #empireComponent .values div a, #empireComponent .values div span {
        display: block;
        width: 100%;
        height: 100%;
        line-height: inherit;
        text-align: center;
    }
</style>

<div id="empireComponent">
    <div id="mainContent">
        <div id="empireTab">
            <div class="wrapTab">
                <div class="tab-part01"></div>
                <h2>{{ __('t_ingame.empire.page_title') }}</h2>
                <div class="wrapCorner"></div>
                <br class="clearfloat"/>
            </div>
        </div>

        <!-- Top Horizontal Scrollbar (Sticky & Synchronized) -->
        <div id="topScrollWrapper" class="top-scrollbar-container">
            <div id="topScrollInner" class="top-scrollbar-inner"></div>
        </div>

        <!-- Main Horizontal Scroll Container -->
        <div id="empireScrollContainer" class="empire-scroll-container">
            <div id="mainWrapper" style="width: {{ 176 + (count($colonies) + 1) * 160 }}px;">
                <!-- Left Header Column (Sticky on horizontal scroll) -->
                <div class="header">
                    <div id="wrapTL">
                        <div id="tab-left">
                            <a id="planetsTab" href="{{ route('empire.index', ['planetType' => 0]) }}" class="{{ $planetType === 0 ? 'active' : '' }}" title="{{ __('t_ingame.empire.planets_tab') }}">
                                <span>{{ __('t_ingame.empire.planets_tab') }}</span>
                            </a>
                            <a id="moonsTab" href="{{ count($moons) > 0 ? route('empire.index', ['planetType' => 1]) : 'javascript:void(0);' }}" class="{{ $planetType === 1 ? 'active' : '' }} {{ count($moons) === 0 ? 'nomoons' : '' }}" title="{{ __('t_ingame.empire.moons_tab') }}">
                                <span>{{ __('t_ingame.empire.moons_tab') }}</span>
                            </a>
                        </div>
                    </div>

                    @foreach ($groups as $groupKey => $group)
                        <div id="{{ $groupKey }}" class="firstCat headers {{ $groupKey }} headers{{ $groupKey }}" group="{{ $groupKey }}">
                            <h3 class="open">
                                <span>{{ $group['title'] }}</span>
                            </h3>
                            <ul class="secondCat {{ $groupKey }} group{{ $groupKey }}">
                                @foreach ($group['items'] as $itemKey => $itemTitle)
                                    <li class="{{ $itemKey }} {{ $loop->last ? 'catbox-end' : '' }}">
                                        <span>{{ $itemTitle }}</span>
                                    </li>
                                @endforeach
                            </ul>
                        </div>
                    @endforeach
                </div>

                <!-- Planets & Moons Columns Wrapper -->
                <div class="planetWrapper">
                    @foreach ($colonies as $colony)
                        @php
                            $data = $colonyData[$colony->getPlanetId()];
                            $statuses = $colonyStatuses[$colony->getPlanetId()];
                        @endphp
                        <div id="planet{{ $data['id'] }}" class="planet">
                            <div class="planetHead">
                                <div class="planetname tooltip" title="{{ $data['name'] }}">{{ $data['short_name'] }}</div>
                                <div class="planetImg"><img class="" src="{{ $data['image'] }}" alt="{{ $data['name'] }}" style="width: 156px; height: 156px; object-fit: cover;"/></div>
                            <div class="planetData">
                                <div class="planetDataTop odd">
                                    <ul>
                                        <li class="coords textLeft">
                                            <a href="{{ $data['coordinates_link'] }}">{{ $data['coordinates'] }}</a>
                                        </li>
                                        <li class="fields textRight">{{ $data['field_used'] }}/{{ $data['field_max'] }}</li>
                                    </ul>
                                </div>
                                <div class="planetDataTop">
                                    <ul>
                                        <li class="coords textLeft">{{ $isMoon ? __('t_ingame.overview.diameter') : __('Energy') }}</li>
                                        <li class="coords textRight">
                                            @if ($isMoon)
                                                {{ \OGame\Facades\AppUtil::formatNumber($data['diameter']) }} km
                                            @else
                                                <span class="{{ $data['energy'] < 0 ? 'overmark' : '' }}">{{ \OGame\Facades\AppUtil::formatNumber($data['energy']) }}</span>
                                            @endif
                                        </li>
                                    </ul>
                                </div>
                                <div class="planetDataBottom odd">
                                    <ul>
                                        <li class="fields textCenter">{{ $data['temperature'] }}</li>
                                    </ul>
                                </div>
                            </div>
                            <div class="clearfloat"></div>
                        </div>

                        @foreach ($groups as $groupKey => $group)
                            <div class="row group{{ $groupKey }}"></div>
                            <div class="values {{ $groupKey }} group{{ $groupKey }}">
                                @foreach ($group['items'] as $itemKey => $itemTitle)
                                    @php
                                        $val = $data['values'][$itemKey] ?? 0;
                                        $statusClass = $statuses[$itemKey] ?? '';
                                        $rowClass = ($loop->even ? 'even' : 'odd') . ($loop->last ? ' box-end' : '');
                                    @endphp
                                    <div class="{{ $itemKey }} {{ $rowClass }}">
                                        @if ($statusClass !== '')
                                            <span class="{{ $statusClass }} tooltip" title="{{ $statusClass === 'active' ? __('t_ingame.empire.in_construction') : __('t_ingame.empire.queued') }}">
                                                {{ \OGame\Facades\AppUtil::formatNumber($val) }}
                                            </span>
                                        @elseif ($groupKey === 'resources')
                                            {{ \OGame\Facades\AppUtil::formatNumber($val) }}
                                        @elseif ($groupKey === 'production')
                                            @if ($itemKey === 'energy_balance')
                                                <span class="{{ $val < 0 ? 'overmark' : ($val > 0 ? 'undermark' : '') }}">
                                                    {{ ($val > 0 ? '+' : '') . \OGame\Facades\AppUtil::formatNumber($val) }}
                                                </span>
                                            @else
                                                {{ \OGame\Facades\AppUtil::formatNumber($val) }}
                                            @endif
                                        @else
                                            {{ $val > 0 ? \OGame\Facades\AppUtil::formatNumber($val) : '-' }}
                                        @endif
                                    </div>
                                @endforeach
                            </div>
                        @endforeach
                    </div>
                @endforeach

                <!-- Summary Column (#planet0) -->
                <div id="planet0" class="planet summary">
                    <div class="planetHead">
                        <div class="planetname">{{ __('t_ingame.empire.summary') }}</div>
                        <div class="planetImg"><img src="/img/icons/7efb2e73ca11d2344bbed43668da10.jpg" alt="{{ __('t_ingame.empire.summary') }}" style="width: 156px; height: 156px;"/></div>
                        <div class="planetData">
                            <ul>
                                <li class="coords textLeft"></li>
                                <li class="fields textRight"></li>
                            </ul>
                        </div>
                        <div class="clearfloat"></div>
                    </div>

                    @foreach ($groups as $groupKey => $group)
                        <div class="row group{{ $groupKey }}"></div>
                        <div class="values {{ $groupKey }} group{{ $groupKey }}">
                            @foreach ($group['items'] as $itemKey => $itemTitle)
                                @php
                                    $itemSummary = $summaryData[$itemKey];
                                    $rowClass = ($loop->even ? 'even' : 'odd') . ($loop->last ? ' box-end' : '');
                                @endphp
                                <div class="{{ $itemKey }} {{ $rowClass }} {{ !empty($itemSummary['tooltip']) ? 'tooltipRight' : '' }}"
                                     {!! !empty($itemSummary['tooltip']) ? 'title="' . e($itemSummary['tooltip']) . '"' : '' !!}>
                                    {!! $itemSummary['display'] !!}
                                </div>
                            @endforeach
                        </div>
                    @endforeach
                </div>
            </div>

            <br class="clearfloat"/>
        </div>
    </div>
</div>
</div>

<script type="text/javascript">
$(document).ready(function() {
    $('.header h3').hover(function () {
        $(this).addClass($(this).attr('class') + 'hover');
    }, function () {
        $(this).removeClass('openhover').removeClass('closehover');
    });

    $('.header .firstCat').click(function () {
        var group = $(this).attr('group');
        var h3 = $(this).find('h3');
        var isOpen = h3.hasClass('open');
        h3.removeClass('open openhover close closehover');
        if (isOpen) {
            h3.addClass('close');
            $('.group' + group).hide();
        } else {
            h3.addClass('open');
            $('.group' + group).show();
        }
    });

    $('.planet').hover(function () {
        $(this).addClass("move");
    }, function () {
        $(this).removeClass("move");
    });

    // Top horizontal scrollbar synchronization
    var topScroll = document.getElementById('topScrollWrapper');
    var contentScroll = document.getElementById('empireScrollContainer');
    var mainWrapper = document.getElementById('mainWrapper');
    var topInner = document.getElementById('topScrollInner');

    if (topScroll && contentScroll && mainWrapper && topInner) {
        var isSyncingTop = false;
        var isSyncingContent = false;

        topScroll.addEventListener('scroll', function () {
            if (!isSyncingTop) {
                isSyncingContent = true;
                contentScroll.scrollLeft = topScroll.scrollLeft;
            }
            isSyncingTop = false;
        });

        contentScroll.addEventListener('scroll', function () {
            if (!isSyncingContent) {
                isSyncingTop = true;
                topScroll.scrollLeft = contentScroll.scrollLeft;
            }
            isSyncingContent = false;
        });

        function syncScrollbarWidth() {
            var scrollW = mainWrapper.scrollWidth;
            var clientW = contentScroll.clientWidth;

            if (scrollW > clientW) {
                topScroll.style.display = 'block';
                topInner.style.width = scrollW + 'px';
                topScroll.scrollLeft = contentScroll.scrollLeft;
            } else {
                topScroll.style.display = 'none';
            }
        }

        syncScrollbarWidth();
        window.addEventListener('resize', syncScrollbarWidth);
        window.addEventListener('load', syncScrollbarWidth);
    }
});
</script>
@endsection
