@extends('ingame.layouts.main')

@section('content')
    <div id="inhalt">
        <div id="hofWrapper" class="maincontent">
            <div class="contentbox ogx-box">
                <div class="header">
                    <div class="c-left"></div>
                    <div class="c-right"></div>
                    <h3>{{ __('t_ingame.hof.title') }}</h3>
                </div>

                <div class="content">
                    <div class="ogx-subbar">
                        <div style="color: #8f99a8;">
                            {{ __('t_ingame.hof.subtitle', ['threshold' => \OGame\Facades\AppUtil::formatNumberLong($minThreshold)]) }}
                        </div>
                        <div class="ogx-tabs">
                            <a href="{{ route('halloffame.index', ['tab' => 'hof', 'filter' => $currentFilter]) }}"
                               class="ogx-tab accent {{ $activeTab === 'hof' ? 'active' : '' }}">
                                {{ __('t_ingame.hof.tab_hof') }}
                            </a>
                            <a href="{{ route('halloffame.index', ['tab' => 'stats', 'filter' => $currentFilter]) }}"
                               class="ogx-tab {{ $activeTab === 'stats' ? 'active' : '' }}">
                                {{ __('t_ingame.hof.tab_stats') }}
                            </a>
                        </div>
                    </div>

                    @if ($activeTab === 'hof')
                        <div class="ogx-subbar">
                            <div class="ogx-tabs" style="width: 100%;">
                                <span style="font-weight: 700; color: #8f99a8; margin-right: 4px;">{{ __('t_ingame.hof.filter_by') }}:</span>
                                @foreach (['all' => 'filter_all', 'month' => 'filter_month', 'solo' => 'filter_solo', 'acs' => 'filter_acs', 'moon' => 'filter_moon'] as $filterSlug => $filterKey)
                                    <a href="{{ route('halloffame.index', ['tab' => 'hof', 'filter' => $filterSlug]) }}"
                                       class="ogx-tab accent {{ $currentFilter === $filterSlug ? 'active' : '' }}">
                                        {{ __('t_ingame.hof.' . $filterKey) }}
                                    </a>
                                @endforeach
                                <a href="{{ route('halloffame.index', ['tab' => 'hof', 'filter' => 'mine']) }}"
                                   class="ogx-tab {{ $currentFilter === 'mine' ? 'active' : '' }}"
                                   style="margin-left: auto;">
                                    {{ __('t_ingame.hof.filter_mine') }}
                                </a>
                            </div>
                        </div>

                        @if ($entries->isEmpty())
                            <div class="ogx-empty">
                                <div style="font-size: 12px; font-weight: 700; color: #8f99a8;">{{ __('t_ingame.hof.no_battles_found') }}</div>
                                <div style="margin-top: 4px;">{{ __('t_ingame.hof.no_battles_desc') }}</div>
                            </div>
                        @else
                            <div style="display: flex; flex-direction: column; gap: 10px;">
                                @foreach ($entries as $index => $entry)
                                    @php
                                        $rank = $index + 1;
                                        $tierInfo = match ((int) $entry->tier) {
                                            2 => ['color' => '#6f9fc8', 'title' => __('t_ingame.hof.tier_2')],
                                            3 => ['color' => '#c084fc', 'title' => __('t_ingame.hof.tier_3')],
                                            4 => ['color' => '#ff6b6b', 'title' => __('t_ingame.hof.tier_4')],
                                            5 => ['color' => '#ffd700', 'title' => __('t_ingame.hof.tier_5')],
                                            default => ['color' => '#8f99a8', 'title' => __('t_ingame.hof.tier_1')],
                                        };
                                    @endphp
                                    <div class="ogx-card {{ $rank <= 3 ? 'is-highlight' : '' }}">
                                        <div style="display: flex; justify-content: space-between; align-items: center; gap: 8px; flex-wrap: wrap; border-bottom: 1px solid #26323e; padding-bottom: 6px; margin-bottom: 8px;">
                                            <div style="display: flex; align-items: center; gap: 6px; flex-wrap: wrap;">
                                                <span class="ogx-badge {{ $rank <= 3 ? 'gold' : '' }}">#{{ $rank }}</span>
                                                <span class="ogx-badge" style="color: {{ $tierInfo['color'] }}; border-color: {{ $tierInfo['color'] }};">{{ $tierInfo['title'] }}</span>
                                                @if ($entry->combat_type === 'moon_destruction')
                                                    <span class="ogx-badge">{{ __('t_ingame.hof.type_moon') }}</span>
                                                @endif
                                                <span style="font-size: 10px; color: #8f99a8;">
                                                    [{{ $entry->coordinates_galaxy }}:{{ $entry->coordinates_system }}:{{ $entry->coordinates_position }}] ({{ $entry->planet_type === 3 ? __('t_ingame.production_queue.moon') : __('t_ingame.production_queue.planet') }}) &bull; {{ $entry->battle_date->format('d/m/Y H:i') }}
                                                </span>
                                            </div>
                                            <span style="font-weight: 700; color: #ff6b6b;" title="{{ \OGame\Facades\AppUtil::formatNumber($entry->units_destroyed_total) }}">
                                                {{ \OGame\Facades\AppUtil::formatNumberLong($entry->units_destroyed_total) }} {{ __('t_ingame.hof.units_destroyed') }}
                                            </span>
                                        </div>

                                        <div style="display: grid; grid-template-columns: 1fr 96px 1fr; gap: 8px; align-items: center;">
                                            <div style="background: #0d1014; border: 1px solid #26323e; padding: 7px 9px; border-radius: 2px;">
                                                <div style="font-size: 10px; font-weight: 700; color: #6f9fc8; text-transform: uppercase; margin-bottom: 3px;">
                                                    {{ __('t_ingame.hof.attackers') }}
                                                </div>
                                                <div style="font-weight: 700; color: #dbeafe;">
                                                    @foreach ($entry->attacker_names as $i => $attName)
                                                        <span>
                                                            @if (!empty($entry->attacker_alliances[$i]))
                                                                <span style="color: #6f9fc8;">[{{ $entry->attacker_alliances[$i] }}]</span>
                                                            @endif
                                                            {{ $attName }}
                                                        </span>@if(!$loop->last), @endif
                                                    @endforeach
                                                </div>
                                                <div style="font-size: 10px; color: #ff6b6b; margin-top: 3px;" title="{{ \OGame\Facades\AppUtil::formatNumber($entry->units_destroyed_attacker) }}">
                                                    {{ __('t_ingame.hof.losses') }}: {{ \OGame\Facades\AppUtil::formatNumberLong($entry->units_destroyed_attacker) }}
                                                </div>
                                            </div>

                                            <div style="text-align: center;">
                                                <span class="ogx-badge">VS</span>
                                                <div style="margin-top: 5px; font-size: 10px; color: #9c0;" title="{{ \OGame\Facades\AppUtil::formatNumber($entry->debris_total) }}">
                                                    CDR: {{ \OGame\Facades\AppUtil::formatNumberLong($entry->debris_total) }}
                                                </div>
                                            </div>

                                            <div style="background: #0d1014; border: 1px solid #26323e; padding: 7px 9px; border-radius: 2px; text-align: right;">
                                                <div style="font-size: 10px; font-weight: 700; color: #ff6b6b; text-transform: uppercase; margin-bottom: 3px;">
                                                    {{ __('t_ingame.hof.defenders') }}
                                                </div>
                                                <div style="font-weight: 700; color: #fee2e2;">
                                                    @foreach ($entry->defender_names as $i => $defName)
                                                        <span>
                                                            @if (!empty($entry->defender_alliances[$i]))
                                                                <span style="color: #ff9c9c;">[{{ $entry->defender_alliances[$i] }}]</span>
                                                            @endif
                                                            {{ $defName }}
                                                        </span>@if(!$loop->last), @endif
                                                    @endforeach
                                                </div>
                                                <div style="font-size: 10px; color: #ff6b6b; margin-top: 3px;" title="{{ \OGame\Facades\AppUtil::formatNumber($entry->units_destroyed_defender) }}">
                                                    {{ __('t_ingame.hof.losses') }}: {{ \OGame\Facades\AppUtil::formatNumberLong($entry->units_destroyed_defender) }}
                                                </div>
                                            </div>
                                        </div>

                                        <div style="display: flex; justify-content: space-between; align-items: center; border-top: 1px solid #26323e; padding-top: 6px; margin-top: 8px; font-size: 10px;">
                                            <div style="display: flex; gap: 10px; color: #8f99a8;">
                                                <span>{{ __('t_ingame.hof.debris') }}: <strong style="color: #d1d5db;" title="{{ \OGame\Facades\AppUtil::formatNumber($entry->debris_metal) }} M / {{ \OGame\Facades\AppUtil::formatNumber($entry->debris_crystal) }} C">{{ \OGame\Facades\AppUtil::formatNumberLong($entry->debris_metal) }} M / {{ \OGame\Facades\AppUtil::formatNumberLong($entry->debris_crystal) }} C</strong></span>
                                                @if ($entry->loot_total > 0)
                                                    <span>{{ __('t_ingame.hof.loot') }}: <strong style="color: #ffd700;" title="{{ \OGame\Facades\AppUtil::formatNumber($entry->loot_total) }}">{{ \OGame\Facades\AppUtil::formatNumberLong($entry->loot_total) }}</strong></span>
                                                @endif
                                            </div>
                                            <a href="{{ route('halloffame.show', ['id' => $entry->id]) }}" class="btn_blue">
                                                {{ __('t_ingame.hof.view_report') }}
                                            </a>
                                        </div>
                                    </div>
                                @endforeach
                            </div>
                        @endif
                    @else
                        <div class="ogx-grid-4" style="margin-bottom: 12px;">
                            <div class="ogx-kpi">
                                <div class="ogx-kpi-label">{{ __('t_ingame.hof.stats_total_battles') }}</div>
                                <div class="ogx-kpi-value" title="{{ \OGame\Facades\AppUtil::formatNumber($userStats['total_battles']) }}">{{ \OGame\Facades\AppUtil::formatNumberLong($userStats['total_battles']) }}</div>
                                <div class="ogx-kpi-sub" style="color: #9c0;">{{ $userStats['win_rate'] }}% {{ __('t_ingame.hof.win_rate') }}</div>
                            </div>
                            <div class="ogx-kpi">
                                <div class="ogx-kpi-label">{{ __('t_ingame.hof.stats_total_loot') }}</div>
                                <div class="ogx-kpi-value gold" title="{{ \OGame\Facades\AppUtil::formatNumber($userStats['loot_total']) }}">{{ \OGame\Facades\AppUtil::formatNumberLong($userStats['loot_total']) }}</div>
                                <div class="ogx-kpi-sub">
                                    M: <span title="{{ \OGame\Facades\AppUtil::formatNumber($userStats['loot_metal']) }}">{{ \OGame\Facades\AppUtil::formatNumberLong($userStats['loot_metal']) }}</span> |
                                    C: <span title="{{ \OGame\Facades\AppUtil::formatNumber($userStats['loot_crystal']) }}">{{ \OGame\Facades\AppUtil::formatNumberLong($userStats['loot_crystal']) }}</span> |
                                    D: <span title="{{ \OGame\Facades\AppUtil::formatNumber($userStats['loot_deuterium']) }}">{{ \OGame\Facades\AppUtil::formatNumberLong($userStats['loot_deuterium']) }}</span>
                                </div>
                            </div>
                            <div class="ogx-kpi">
                                <div class="ogx-kpi-label">{{ __('t_ingame.hof.stats_destroyed_vs_lost') }}</div>
                                <div class="ogx-kpi-value green" title="{{ \OGame\Facades\AppUtil::formatNumber($userStats['units_destroyed_points']) }}">{{ \OGame\Facades\AppUtil::formatNumberLong($userStats['units_destroyed_points']) }}</div>
                                <div class="ogx-kpi-sub" style="color: #ff6b6b;" title="{{ \OGame\Facades\AppUtil::formatNumber($userStats['units_lost_points']) }}">{{ __('t_ingame.hof.lost') }}: {{ \OGame\Facades\AppUtil::formatNumberLong($userStats['units_lost_points']) }} pts</div>
                            </div>
                            <div class="ogx-kpi">
                                <div class="ogx-kpi-label">{{ __('t_ingame.hof.stats_hof_count') }}</div>
                                <div class="ogx-kpi-value gold" title="{{ \OGame\Facades\AppUtil::formatNumber($userStats['hof_battles_count']) }}">{{ \OGame\Facades\AppUtil::formatNumberLong($userStats['hof_battles_count']) }}</div>
                                <div class="ogx-kpi-sub" style="color: {{ $userStats['honor_points'] >= 0 ? '#ffd700' : '#ff6b6b' }};" title="{{ \OGame\Facades\AppUtil::formatNumber($userStats['honor_points']) }}">
                                    {{ \OGame\Facades\AppUtil::formatNumberLong($userStats['honor_points']) }} {{ __('t_ingame.hof.honor_points') }}
                                </div>
                            </div>
                        </div>

                        <div class="ogx-grid-2">
                            <div class="ogx-card">
                                <div class="ogx-section-title" style="margin-top: 0;">{{ __('t_ingame.hof.battle_breakdown') }}</div>
                                <div style="display: flex; flex-direction: column; gap: 10px;">
                                    @php
                                        $attTotal = max(1, $userStats['attacker_battles']);
                                        $defTotal = max(1, $userStats['defender_battles']);
                                    @endphp
                                    <div>
                                        <div style="display: flex; justify-content: space-between; font-weight: 700; margin-bottom: 4px;">
                                            <span>{{ __('t_ingame.hof.offensive_missions') }}: {{ $userStats['attacker_battles'] }}</span>
                                            <span>
                                                <span style="color: #9c0;">{{ $userStats['attacker_wins'] }}V</span> /
                                                <span style="color: #ffd700;">{{ $userStats['attacker_draws'] }}N</span> /
                                                <span style="color: #ff6b6b;">{{ $userStats['attacker_losses'] }}D</span>
                                            </span>
                                        </div>
                                        <div class="ogx-progress">
                                            <div class="ogx-progress-fill green" style="width: {{ ($userStats['attacker_wins'] / $attTotal) * 100 }}%;"></div>
                                            <div class="ogx-progress-fill yellow" style="width: {{ ($userStats['attacker_draws'] / $attTotal) * 100 }}%;"></div>
                                            <div class="ogx-progress-fill red" style="width: {{ ($userStats['attacker_losses'] / $attTotal) * 100 }}%;"></div>
                                        </div>
                                    </div>
                                    <div>
                                        <div style="display: flex; justify-content: space-between; font-weight: 700; margin-bottom: 4px;">
                                            <span>{{ __('t_ingame.hof.defensive_battles') }}: {{ $userStats['defender_battles'] }}</span>
                                            <span>
                                                <span style="color: #9c0;">{{ $userStats['defender_wins'] }}V</span> /
                                                <span style="color: #ffd700;">{{ $userStats['defender_draws'] }}N</span> /
                                                <span style="color: #ff6b6b;">{{ $userStats['defender_losses'] }}D</span>
                                            </span>
                                        </div>
                                        <div class="ogx-progress">
                                            <div class="ogx-progress-fill green" style="width: {{ ($userStats['defender_wins'] / $defTotal) * 100 }}%;"></div>
                                            <div class="ogx-progress-fill yellow" style="width: {{ ($userStats['defender_draws'] / $defTotal) * 100 }}%;"></div>
                                            <div class="ogx-progress-fill red" style="width: {{ ($userStats['defender_losses'] / $defTotal) * 100 }}%;"></div>
                                        </div>
                                    </div>
                                </div>
                            </div>

                            <div class="ogx-card">
                                <div class="ogx-section-title" style="margin-top: 0; border-left-color: #ffd700; color: #ffd700;">
                                    {{ __('t_ingame.hof.personal_record') }}
                                </div>
                                @if ($userStats['biggest_battle'])
                                    <div class="ogx-card is-highlight">
                                        <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 6px;">
                                            <span class="ogx-badge gold">Tier {{ $userStats['biggest_battle']->tier }}</span>
                                            <span style="font-size: 10px; color: #8f99a8;">
                                                {{ $userStats['biggest_battle']->battle_date->format('d/m/Y H:i') }}
                                            </span>
                                        </div>
                                        <div style="font-size: 12px; font-weight: 700; color: #ff6b6b; margin-bottom: 6px;" title="{{ \OGame\Facades\AppUtil::formatNumber($userStats['biggest_battle']->units_destroyed_total) }}">
                                            {{ \OGame\Facades\AppUtil::formatNumberLong($userStats['biggest_battle']->units_destroyed_total) }} {{ __('t_ingame.hof.units_destroyed') }}
                                        </div>
                                        <div style="color: #d1d5db; margin-bottom: 8px;">
                                            {{ implode(', ', $userStats['biggest_battle']->attacker_names) }} VS {{ implode(', ', $userStats['biggest_battle']->defender_names) }}
                                        </div>
                                        <a href="{{ route('halloffame.show', ['id' => $userStats['biggest_battle']->id]) }}" class="btn_blue">
                                            {{ __('t_ingame.hof.view_record_report') }}
                                        </a>
                                    </div>
                                @else
                                    <div class="ogx-empty">
                                        {{ __('t_ingame.hof.no_personal_record') }}
                                    </div>
                                @endif
                            </div>
                        </div>
                    @endif
                </div>

                <div class="footer">
                    <div class="c-left"></div>
                    <div class="c-right"></div>
                </div>
            </div>
        </div>
    </div>
@endsection
