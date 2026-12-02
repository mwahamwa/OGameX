@extends('ingame.layouts.main')

@section('content')
    <div id="inhalt">
        <div id="tournamentWrapper" class="maincontent">
            <div class="contentbox ogx-box">
                <div class="header">
                    <div class="c-left"></div>
                    <div class="c-right"></div>
                    <h3>{{ $season->name }}</h3>
                </div>

                <div class="content">
                    <div class="ogx-subbar">
                        <div style="color: #8f99a8;">
                            {{ __('t_tournament.closes_in') }} <strong style="color: #6f9fc8;">{{ $season->ends_at->diffForHumans() }}</strong> ({{ $season->ends_at->format('d/m/Y H:i') }})
                        </div>
                        @if ($activeTitle)
                            @php
                                $activeTitleName = \Illuminate\Support\Facades\Lang::has('t_profile.titles.' . $activeTitle->title_key . '.name')
                                    ? __('t_profile.titles.' . $activeTitle->title_key . '.name')
                                    : ($availableTitles[$activeTitle->title_key]['name'] ?? $activeTitle->title_key);
                            @endphp
                            <span class="ogx-badge gold">{{ $activeTitleName }}</span>
                        @endif
                    </div>

                    <div class="ogx-grid-5" style="margin-bottom: 12px;">
                        <div class="ogx-kpi">
                            <div class="ogx-kpi-label">{{ __('t_tournament.total_score') }}</div>
                            <div class="ogx-kpi-value gold" style="font-size: 15px;">{{ number_format($userScore->total_score) }}</div>
                        </div>
                        <div class="ogx-kpi">
                            <div class="ogx-kpi-label">{{ __('t_tournament.raids_pillage') }}</div>
                            <div class="ogx-kpi-value" style="color: #ff8e42; font-size: 15px;">{{ number_format($userScore->raid_points) }}</div>
                        </div>
                        <div class="ogx-kpi">
                            <div class="ogx-kpi-label">{{ __('t_tournament.fleet_destruction') }}</div>
                            <div class="ogx-kpi-value" style="color: #ff6b6b; font-size: 15px;">{{ number_format($userScore->destruction_points) }}</div>
                        </div>
                        <div class="ogx-kpi">
                            <div class="ogx-kpi-label">{{ __('t_tournament.debris_harvested') }}</div>
                            <div class="ogx-kpi-value" style="font-size: 15px;">{{ number_format($userScore->debris_points) }}</div>
                        </div>
                        <div class="ogx-kpi">
                            <div class="ogx-kpi-label">{{ __('t_tournament.expeditions_anomalies') }}</div>
                            <div class="ogx-kpi-value green" style="font-size: 15px;">{{ number_format($userScore->expedition_points) }}</div>
                        </div>
                    </div>

                    <div class="ogx-subbar">
                        <div class="ogx-tabs">
                            <span style="font-weight: 700; color: #8f99a8; margin-right: 4px;">{{ __('t_tournament.category_label') }}</span>
                            @foreach (['total' => 'cat_total', 'raids' => 'cat_raids', 'destruction' => 'cat_destruction', 'debris' => 'cat_debris', 'expeditions' => 'cat_expeditions'] as $catSlug => $catLangKey)
                                <a href="{{ route('tournament.index', ['category' => $catSlug]) }}"
                                   class="ogx-tab {{ $catSlug === 'total' ? 'accent' : '' }} {{ $currentCategory === $catSlug ? 'active' : '' }}">
                                    {{ __('t_tournament.' . $catLangKey) }}
                                </a>
                            @endforeach
                        </div>
                    </div>

                    <table class="ogx-table" style="margin-bottom: 14px;">
                        <thead>
                            <tr>
                                <th style="width: 60px;">{{ __('t_tournament.rank') }}</th>
                                <th>{{ __('t_tournament.commander') }}</th>
                                <th style="text-align: right;">{{ __('t_tournament.category_score') }}</th>
                                <th style="text-align: right;">{{ __('t_tournament.total_score') }}</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse ($leaderboard as $index => $score)
                                @php
                                    $rank = $index + 1;
                                    $scoreValue = match($currentCategory) {
                                        'raids' => $score->raid_points,
                                        'destruction' => $score->destruction_points,
                                        'debris' => $score->debris_points,
                                        'expeditions' => $score->expedition_points,
                                        default => $score->total_score,
                                    };
                                    $rankColor = match($rank) {
                                        1 => '#ffd700',
                                        2 => '#c0c0c0',
                                        3 => '#cd7f32',
                                        default => '#8f99a8',
                                    };
                                @endphp
                                <tr>
                                    <td style="font-weight: 700; color: {{ $rankColor }};">#{{ $rank }}</td>
                                    <td style="font-weight: 700; color: #f8fafc;">
                                        {{ $score->user->username ?? 'Unknown' }}
                                        @if ($score->user && $score->user->alliance_id)
                                            <span style="color: #6f9fc8; font-weight: 400; margin-left: 4px;">[{{ $score->user->alliance->alliance_tag ?? '' }}]</span>
                                        @endif
                                    </td>
                                    <td style="text-align: right; color: #6f9fc8; font-weight: 700;">{{ number_format($scoreValue) }}</td>
                                    <td style="text-align: right; color: #ffd700; font-weight: 700;">{{ number_format($score->total_score) }}</td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="4" style="padding: 24px; text-align: center; color: #7d8996;">
                                        {{ __('t_tournament.no_records') }}
                                    </td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>

                    @if ($unlockedTitles->isNotEmpty())
                        <div class="ogx-section-title" style="border-left-color: #ffd700; color: #ffd700;">
                            {{ __('t_tournament.unlocked_titles') }}
                        </div>
                        <div class="ogx-grid-2">
                            @foreach ($unlockedTitles as $title)
                                @php
                                    $tName = \Illuminate\Support\Facades\Lang::has('t_profile.titles.' . $title->title_key . '.name')
                                        ? __('t_profile.titles.' . $title->title_key . '.name')
                                        : ($availableTitles[$title->title_key]['name'] ?? $title->title_key);
                                    $tDesc = \Illuminate\Support\Facades\Lang::has('t_profile.titles.' . $title->title_key . '.desc')
                                        ? __('t_profile.titles.' . $title->title_key . '.desc')
                                        : ($availableTitles[$title->title_key]['desc'] ?? '');
                                @endphp
                                <form action="{{ route('tournament.title.select') }}" method="POST" style="margin: 0;">
                                    @csrf
                                    <input type="hidden" name="title_key" value="{{ $title->title_key }}">
                                    <button type="submit" class="ogx-card {{ $title->is_active ? 'is-highlight' : '' }}" style="width: 100%; text-align: left; cursor: pointer; color: #b4c0cc;">
                                        <div style="display: flex; justify-content: space-between; align-items: center; gap: 6px;">
                                            <span style="font-weight: 700; color: {{ $title->is_active ? '#ffd700' : '#f8fafc' }}; font-size: 12px;">
                                                {{ $tName }}
                                            </span>
                                            @if ($title->is_active)
                                                <span class="ogx-badge gold">{{ __('t_tournament.active_badge') }}</span>
                                            @endif
                                        </div>
                                        <div style="font-size: 10px; color: #8f99a8; margin-top: 4px;">
                                            {{ $tDesc }}
                                        </div>
                                    </button>
                                </form>
                            @endforeach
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
