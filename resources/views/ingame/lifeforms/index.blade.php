@extends('ingame.layouts.main')

@section('content')
<div id="lfsettingscomponent" class="maincontent" aria-label="{{ __('t_lifeforms.title') }}">
    <div id="netz">
        <div id="lfsettings">
            <div id="inhalt">
                <div id="planet" class="planet-header shortHeader">
                    <h2>{{ __('t_lifeforms.buildings_page.manager_title') }}</h2>
                    <a class="toggleHeader" href="javascript:void(0);" data-name="lfsettings">
                        <img alt="" src="/img/icons/3e567d6f16d040326c7a0ea29a4f41.gif" height="22" width="22">
                    </a>
                </div>
                <div class="c-left shortCorner"></div>
                <div class="c-right shortCorner"></div>
                <div class="clearfloat"></div>
                <div id="technologies">
                    <div class="lfsettingsContentWrapper informationalContent">
                        <p>
                            <span class="icon icon_warning"></span>{{ __('t_lifeforms.change_disclaimer.warning') }}
                        </p>
                        <ul>
                            <li>{{ __('t_lifeforms.change_disclaimer.pop_reset') }}</li>
                            <li>{{ __('t_lifeforms.change_disclaimer.food_reset') }}</li>
                            <li>{{ __('t_lifeforms.change_disclaimer.queues_cancelled') }}</li>
                            <li>{{ __('t_lifeforms.change_disclaimer.expeditions_cancelled') }}</li>
                            <li>{{ __('t_lifeforms.change_disclaimer.research_abort') }}</li>
                            <li>{{ __('t_lifeforms.change_disclaimer.levels_restored') }}</li>
                        </ul>
                    </div>

                    @foreach ($speciesList as $s)
                        <div class="lfsettingsContentWrapper">
                            <div class="lfsettingsContent">
                                <h3>{{ $s['title'] }}</h3>
                                <div class="lifeform-item {{ $s['isClaimed'] ? 'lifeformclaimed' : ($s['isDiscovered'] ? 'lifeformcanclaim' : 'lifeformnotclaim') }}">
                                    <div class="lifeformimage">
                                        <lifeformicon class="lifeform-item-icon lifeform{{ $s['id'] }}">
                                            @if ($s['isClaimed'])
                                                <img class="lifeformSelectedIcon" src="/img/icons/04be50e8afc747846a55a646381a16.png">
                                            @endif
                                        </lifeformicon>
                                        <div class="levelinformation">
                                            <circularprogressbar class="xpbar tooltip js_hideTipOnMobile" data-tooltip-title="{{ __('t_lifeforms.level') }}&nbsp;{{ $s['level'] }}&nbsp;: {{ number_format($s['xp']) }}/{{ number_format($s['xpNext']) }}&nbsp;{{ __('t_lifeforms.experience') }}">
                                                <div class="outer">
                                                    <div class="inner">
                                                        <div>{{ __('t_lifeforms.level') }}</div>
                                                        <div class="currentlevel"><strong>{{ $s['level'] }}</strong></div>
                                                    </div>
                                                </div>
                                                <svg class="progress-ring" id="progress{{ $s['id'] }}" height="88" width="88">
                                                    <circle class="progress-ring__back" stroke-width="5" fill="transparent" stroke="#333" stroke-dasharray="213.62830044411" stroke-dashoffset="0" r="34" cx="44" cy="44"></circle>
                                                    <circle class="progress-ring__circle" id="progressBar{{ $s['id'] }}" stroke-width="5" fill="transparent" stroke="#99cc00" r="34" cx="44" cy="44" style="stroke-dasharray: 213.628, 213.628; stroke-dashoffset: {{ (1 - ($s['xpPct'] / 100)) * 213.628 }};"></circle>
                                                </svg>
                                            </circularprogressbar>
                                        </div>

                                        <div class="lifeform-item-text">
                                            <div class="lifeformDetailsTitleWrapper">
                                                <div class="lifeformDetailsTitle">{{ __('t_lifeforms.description') }}</div>
                                            </div>
                                            <div class="lifeform-item-wrapper">
                                                <p>{{ $s['description'] }}</p><br>
                                                <p>{{ __('t_lifeforms.function') }}&nbsp;:</p>
                                                <p>{{ $s['function'] }}</p><br>
                                                <p>{{ __('t_lifeforms.level') }}&nbsp;{{ $s['level'] }}&nbsp;: {{ number_format($s['xp']) }}/{{ number_format($s['xpNext']) }}&nbsp;{{ __('t_lifeforms.experience') }}</p>
                                                <p>{{ __('t_lifeforms.tech_bonus') }}&nbsp;: {{ number_format($s['level'] * 0.1, 1) }}&nbsp;%</p>

                                                @if ($s['isClaimed'])
                                                    <a class="select-button" id="removeLifeform" href="javascript:void(0);" onclick="document.getElementById('form-deactivate-lifeform').submit();" style="filter: hue-rotate(-90deg);">{{ __('t_lifeforms.deactivate') }}</a>
                                                @elseif ($s['isDiscovered'])
                                                    <a class="select-button" href="javascript:void(0);" onclick="document.getElementById('form-select-lifeform-{{ $s['id'] }}').submit();">{{ __('t_lifeforms.select') }}</a>
                                                @else
                                                    <a class="select-button disabled" href="javascript:void(0);">{{ __('t_lifeforms.not_discovered') }}</a>
                                                @endif

                                                @if ($s['isDiscovered'] && !$s['isClaimed'])
                                                    <form id="form-select-lifeform-{{ $s['id'] }}" action="{{ route('lifeforms.choose-race') }}" method="POST" style="display: none;">
                                                        @csrf
                                                        <input type="hidden" name="species" value="{{ $s['id'] }}">
                                                    </form>
                                                @endif
                                            </div>
                                            <div class="lifeform-item-bottom"></div>
                                        </div>
                                    </div>
                                </div>

                                <div class="lifeformTechnology lifeform{{ $s['id'] }}">
                                    <h1 data-category="buildingLifeform{{ $s['id'] }}"><span>{{ __('t_lifeforms.buildings_title') }}</span></h1>
                                    <div data-category="buildingLifeform{{ $s['id'] }}" style="display: none;">
                                        @foreach ($s['buildings'] as $b)
                                            <div class="technologyRow">
                                                <div class="technologyInfo">
                                                    <div class="icon lifeformsprite queuePic lifeformqueuetiny lifeformTech{{ $b['id'] }}"></div>
                                                    <div class="technologyName">{{ $b['name'] }}</div>
                                                    <a class="details tooltip js_hideTipOnMobile overlay" href="{{ route('techtree.ajax', ['tab' => 2, 'object_id' => $b['id']]) }}" aria-label="{{ __('t_lifeforms.more_details') }}" data-overlay-title="{{ $b['name'] }}" data-tooltip-title="{{ __('t_lifeforms.more_details') }}">?</a>
                                                </div>
                                                <div class="technologyShort">{{ $b['description'] }}</div>
                                            </div>
                                        @endforeach
                                    </div>

                                    <h1 data-category="researchLifeform{{ $s['id'] }}"><span>{{ __('t_lifeforms.research_title') }}</span></h1>
                                    <div data-category="researchLifeform{{ $s['id'] }}" style="display: none;">
                                        @foreach ($s['techs'] as $t)
                                            <div class="technologyRow">
                                                <div class="technologyInfo">
                                                    <div class="icon lifeformsprite queuePic lifeformqueuetiny lifeformTech{{ $t['id'] }}"></div>
                                                    <div class="technologyName">{{ $t['name'] }}</div>
                                                    <a class="details tooltip js_hideTipOnMobile overlay" href="{{ route('techtree.ajax', ['tab' => 2, 'object_id' => $t['id']]) }}" aria-label="{{ __('t_lifeforms.more_details') }}" data-overlay-title="{{ $t['name'] }}" data-tooltip-title="{{ __('t_lifeforms.more_details') }}">?</a>
                                                </div>
                                                <div class="technologyShort">{{ $t['description'] }}</div>
                                            </div>
                                        @endforeach
                                    </div>
                                </div>
                            </div>
                        </div>
                    @endforeach

                    <form id="form-deactivate-lifeform" action="{{ route('lifeforms.choose-race') }}" method="POST" style="display: none;" onsubmit="return confirm('{{ __('t_lifeforms.reset_confirm') }}');">
                        @csrf
                        <input type="hidden" name="species" value="0">
                    </form>
                </div>
            </div>
        </div>
    </div>
</div>

<script type="text/javascript">
    $(function() {
        $(".lifeformTechnology h1").on('click', function() {
            var category = $(this).data("category");
            $('.lifeformTechnology div[data-category="' + category + '"]').slideToggle();
        });
    });
</script>
@endsection
