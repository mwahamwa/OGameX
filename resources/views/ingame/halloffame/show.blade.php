@extends('ingame.layouts.main')

@section('content')
    <div id="inhalt">
        <div id="hofShowWrapper" class="maincontent">
            <div class="contentbox ogx-box">
                <div class="header">
                    <div class="c-left"></div>
                    <div class="c-right"></div>
                    <h3>{{ __('t_ingame.hof.title') }} &mdash; Tier {{ $entry->tier }}</h3>
                </div>

                <div class="content">
                    <div class="ogx-subbar">
                        <div style="color: #8f99a8;">
                            [{{ $entry->coordinates_galaxy }}:{{ $entry->coordinates_system }}:{{ $entry->coordinates_position }}] ({{ $entry->planet_type === 3 ? __('t_ingame.production_queue.moon') : __('t_ingame.production_queue.planet') }}) &bull; {{ $entry->battle_date->format('d/m/Y H:i') }}
                        </div>
                        <a href="{{ route('halloffame.index') }}" class="btn_blue">
                            &larr; {{ __('t_ingame.hof.back_to_hof') }}
                        </a>
                    </div>

                    <div class="ogx-grid-3" style="margin-bottom: 12px;">
                        <div class="ogx-kpi">
                            <div class="ogx-kpi-label" style="color: #6f9fc8;">{{ __('t_ingame.hof.attackers') }}</div>
                            <div style="font-weight: 700; color: #dbeafe; margin: 4px 0;">{{ implode(', ', $entry->attacker_names) }}</div>
                            <div class="ogx-kpi-sub" style="color: #ff6b6b;" title="{{ \OGame\Facades\AppUtil::formatNumber($entry->units_destroyed_attacker) }}">{{ __('t_ingame.hof.losses') }}: {{ \OGame\Facades\AppUtil::formatNumberLong($entry->units_destroyed_attacker) }}</div>
                        </div>
                        <div class="ogx-kpi" style="border-color: #8a6b22;">
                            <div class="ogx-kpi-label" style="color: #ffd700;">{{ __('t_ingame.hof.total_carnage') }}</div>
                            <div class="ogx-kpi-value" style="color: #ff6b6b;" title="{{ \OGame\Facades\AppUtil::formatNumber($entry->units_destroyed_total) }}">{{ \OGame\Facades\AppUtil::formatNumberLong($entry->units_destroyed_total) }}</div>
                            <div class="ogx-kpi-sub" style="color: #9c0;" title="{{ \OGame\Facades\AppUtil::formatNumber($entry->debris_total) }}">CDR: {{ \OGame\Facades\AppUtil::formatNumberLong($entry->debris_total) }}</div>
                        </div>
                        <div class="ogx-kpi">
                            <div class="ogx-kpi-label" style="color: #ff6b6b;">{{ __('t_ingame.hof.defenders') }}</div>
                            <div style="font-weight: 700; color: #fee2e2; margin: 4px 0;">{{ implode(', ', $entry->defender_names) }}</div>
                            <div class="ogx-kpi-sub" style="color: #ff6b6b;" title="{{ \OGame\Facades\AppUtil::formatNumber($entry->units_destroyed_defender) }}">{{ __('t_ingame.hof.losses') }}: {{ \OGame\Facades\AppUtil::formatNumberLong($entry->units_destroyed_defender) }}</div>
                        </div>
                    </div>

                    @if ($battleReportHtml)
                        {!! $battleReportHtml !!}
                    @elseif ($report)
                        @php
                            $resultLabel = match ($report->result ?? 'draw') {
                                'attacker_won' => __('t_ingame.hof.result_attacker_won'),
                                'defender_won' => __('t_ingame.hof.result_defender_won'),
                                'draw' => __('t_ingame.hof.result_draw'),
                                default => $report->result,
                            };
                        @endphp
                        <div class="ogx-card">
                            <div class="ogx-section-title" style="margin-top: 0;">{{ __('t_ingame.hof.battle_details') }}</div>
                            @php
                                $loot = $report->loot ?? [];
                                $debris = $report->debris ?? [];
                            @endphp
                            <div class="ogx-grid-3">
                                <div>{{ __('t_ingame.hof.result') }}: <strong style="color: #fff;">{{ $resultLabel }}</strong></div>
                                <div>{{ __('t_ingame.hof.debris_metal') }}: <strong style="color: #d1d5db;" title="{{ \OGame\Facades\AppUtil::formatNumber($debris['metal'] ?? 0) }}">{{ \OGame\Facades\AppUtil::formatNumberLong($debris['metal'] ?? 0) }}</strong></div>
                                <div>{{ __('t_ingame.hof.debris_crystal') }}: <strong style="color: #6f9fc8;" title="{{ \OGame\Facades\AppUtil::formatNumber($debris['crystal'] ?? 0) }}">{{ \OGame\Facades\AppUtil::formatNumberLong($debris['crystal'] ?? 0) }}</strong></div>
                                <div>{{ __('t_ingame.hof.loot_metal') }}: <strong style="color: #ffd700;" title="{{ \OGame\Facades\AppUtil::formatNumber($loot['metal'] ?? 0) }}">{{ \OGame\Facades\AppUtil::formatNumberLong($loot['metal'] ?? 0) }}</strong></div>
                                <div>{{ __('t_ingame.hof.loot_crystal') }}: <strong style="color: #ffd700;" title="{{ \OGame\Facades\AppUtil::formatNumber($loot['crystal'] ?? 0) }}">{{ \OGame\Facades\AppUtil::formatNumberLong($loot['crystal'] ?? 0) }}</strong></div>
                                <div>{{ __('t_ingame.hof.loot_deuterium') }}: <strong style="color: #ffd700;" title="{{ \OGame\Facades\AppUtil::formatNumber($loot['deuterium'] ?? 0) }}">{{ \OGame\Facades\AppUtil::formatNumberLong($loot['deuterium'] ?? 0) }}</strong></div>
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
