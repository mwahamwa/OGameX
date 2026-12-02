@extends('ingame.layouts.main')

@section('content')
    <div id="inhalt">
        <div id="player-profile-page" class="maincontent">
            <div id="planet" class="shortHeader">
                <h2>{{ $targetUser->username }}</h2>
            </div>
            <div class="contentbox ogx-box">
                <div class="header">
                    <div class="c-left"></div>
                    <div class="c-right"></div>
                    <h3>{{ $targetUser->username }}</h3>
                </div>

                <div class="content">
                    @php
                        $badgeCodes = [
                            'commander' => 'CMD',
                            'admiral' => 'ADM',
                            'emperor' => 'EMP',
                            'scavenger' => 'SCV',
                            'warlord' => 'WAR',
                            'explorer' => 'EXP',
                            'scientist' => 'SCI',
                            'miner' => 'MIN',
                        ];
                        $avatarCode = $badgeCodes[$targetUser->avatar_badge ?? 'commander'] ?? 'CMD';
                        $activeTitleLabel = null;
                        if ($activeTitle) {
                            $activeTitleLabel = \Illuminate\Support\Facades\Lang::has('t_profile.titles.' . $activeTitle->title_key . '.name')
                                ? __('t_profile.titles.' . $activeTitle->title_key . '.name')
                                : $activeTitle->title_key;
                        }
                        $className = match($targetUser->character_class) {
                            1 => __('t_profile.class_collector'),
                            2 => __('t_profile.class_general'),
                            3 => __('t_profile.class_discoverer'),
                            default => __('t_profile.no_class')
                        };
                        $classColor = match($targetUser->character_class) {
                            1 => '#ffd700',
                            2 => '#ff6b6b',
                            3 => '#6f9fc8',
                            default => '#8f99a8'
                        };
                    @endphp

                    <div class="ogx-hero">
                        <div style="display: flex; align-items: center; gap: 12px;">
                            <div class="ogx-avatar">
                                <span>{{ $avatarCode }}</span>
                            </div>
                            <div>
                                <div style="display: flex; align-items: center; gap: 8px; flex-wrap: wrap;">
                                    <span style="font-size: 16px; font-weight: 700; color: #f8fafc;">{{ $targetUser->username }}</span>
                                    @if($targetUser->isOutlaw())
                                        <span class="ogx-badge red">{{ __('t_ingame.galaxy.rank_bandit') }}</span>
                                    @elseif($targetUser->getHonorPoints() >= 100)
                                        <span class="ogx-badge green">{{ __('t_ingame.galaxy.legend_honorable') }}</span>
                                    @endif
                                </div>
                                <div style="margin-top: 6px; display: flex; align-items: center; gap: 6px; flex-wrap: wrap;">
                                    @if($activeTitleLabel)
                                        <span class="ogx-badge gold">{{ $activeTitleLabel }}</span>
                                    @else
                                        <span style="color: #8f99a8; font-style: italic;">{{ __('t_profile.no_title') }}</span>
                                    @endif
                                    <span class="ogx-badge" style="color: {{ $classColor }}; border-color: {{ $classColor }};">
                                        {{ $className }}
                                    </span>
                                </div>
                            </div>
                        </div>

                        <div class="ogx-grid-3" style="min-width: 260px;">
                            <div class="ogx-kpi">
                                <div class="ogx-kpi-label">{{ __('t_profile.achievement_points') }}</div>
                                <div class="ogx-kpi-value gold">{{ $summary['total_points'] }} {{ __('t_tournament.points_unit') }}</div>
                            </div>
                            <div class="ogx-kpi">
                                <div class="ogx-kpi-label">{{ __('t_profile.general_rank') }}</div>
                                <div class="ogx-kpi-value">#{{ $highscore->general_rank ?? '-' }}</div>
                            </div>
                            <div class="ogx-kpi">
                                <div class="ogx-kpi-label">{{ __('t_profile.total_score') }}</div>
                                <div class="ogx-kpi-value" style="color: #f8fafc;">{{ number_format($highscore->general_points ?? 0) }}</div>
                            </div>
                        </div>
                    </div>

                    @if($isOwnProfile && $unlockedTitles->isNotEmpty())
                        <div class="ogx-subbar ogx-card" style="margin-bottom: 12px;">
                            <div style="display: flex; align-items: center; gap: 8px; flex: 1 1 260px;">
                                <label for="select-title" style="font-weight: 700; color: #dbeafe; white-space: nowrap;">{{ __('t_profile.choose_active_title') }}</label>
                                <select id="select-title" class="ogx-select" onchange="changeActiveTitle(this.value)">
                                    <option value="">-- {{ __('t_profile.no_title') }} --</option>
                                    @foreach($unlockedTitles as $t)
                                        @php
                                            $tLabel = \Illuminate\Support\Facades\Lang::has('t_profile.titles.' . $t->title_key . '.name')
                                                ? __('t_profile.titles.' . $t->title_key . '.name')
                                                : $t->title_key;
                                        @endphp
                                        <option value="{{ $t->title_key }}" {{ $activeTitle && $activeTitle->title_key === $t->title_key ? 'selected' : '' }}>
                                            {{ $tLabel }}
                                        </option>
                                    @endforeach
                                </select>
                            </div>
                            <div style="display: flex; align-items: center; gap: 8px; flex: 1 1 260px;">
                                <label for="select-badge" style="font-weight: 700; color: #dbeafe; white-space: nowrap;">{{ __('t_profile.profile_badge_label') }}</label>
                                <select id="select-badge" class="ogx-select" onchange="changeAvatarBadge(this.value)">
                                    @foreach($badgeCodes as $bKey => $bCode)
                                        <option value="{{ $bKey }}" {{ ($targetUser->avatar_badge ?? 'commander') === $bKey ? 'selected' : '' }}>
                                            [{{ $bCode }}] {{ \Illuminate\Support\Facades\Lang::has('t_profile.badges.' . $bKey) ? __('t_profile.badges.' . $bKey) : ucfirst($bKey) }}
                                        </option>
                                    @endforeach
                                </select>
                            </div>
                        </div>
                    @endif

                    <div class="ogx-grid-5" style="margin-bottom: 14px;">
                        <div class="ogx-kpi">
                            <div class="ogx-kpi-label">{{ __('t_profile.planets') }}</div>
                            <div class="ogx-kpi-value" style="color: #f8fafc;">{{ $planetCount }}</div>
                        </div>
                        <div class="ogx-kpi">
                            <div class="ogx-kpi-label">{{ __('t_profile.moons') }}</div>
                            <div class="ogx-kpi-value gold">{{ $moonCount }}</div>
                        </div>
                        <div class="ogx-kpi">
                            <div class="ogx-kpi-label">{{ __('t_profile.damage_dealt') }}</div>
                            <div class="ogx-kpi-value green">{{ number_format($targetUser->military_units_destroyed_points ?? 0) }}</div>
                        </div>
                        <div class="ogx-kpi">
                            <div class="ogx-kpi-label">{{ __('t_profile.losses_taken') }}</div>
                            <div class="ogx-kpi-value" style="color: #ff6b6b;">{{ number_format($targetUser->military_units_lost_points ?? 0) }}</div>
                        </div>
                        <div class="ogx-kpi">
                            <div class="ogx-kpi-label">{{ __('t_profile.honor_points') }}</div>
                            <div class="ogx-kpi-value">{{ number_format($targetUser->getHonorPoints()) }}</div>
                        </div>
                    </div>

                    <div class="ogx-subbar" style="margin-top: 4px;">
                        <h4 style="margin: 0; font-size: 13px; color: #dbeafe;">
                            {{ __('t_profile.achievements_heading') }} ({{ $summary['completed_count'] }} / {{ $summary['total_count'] }})
                        </h4>
                        <div style="color: #8f99a8;">
                            {{ __('t_profile.global_progress') }} <strong style="color: #ffd700;">{{ $summary['completion_percentage'] }}%</strong>
                        </div>
                    </div>

                    @foreach($categorizedAchievements as $catKey => $cat)
                        <div class="ogx-section-title">{{ $cat['name'] }}</div>
                        <div class="ogx-grid-2">
                            @foreach($cat['items'] as $ach)
                                <div class="ogx-card {{ $ach['is_completed'] ? 'is-complete' : ($ach['current_tier'] > 0 ? 'is-active' : '') }}" style="display: flex; flex-direction: column; justify-content: space-between;">
                                    <div>
                                        <div style="display: flex; justify-content: space-between; align-items: flex-start; gap: 8px; margin-bottom: 6px;">
                                            <div>
                                                <div style="font-weight: 700; font-size: 12px; color: #f8fafc;">{{ $ach['title'] }}</div>
                                                <div style="color: #8f99a8; margin-top: 2px;">{{ $ach['description'] }}</div>
                                            </div>
                                            <span class="ogx-badge gold" style="white-space: nowrap;">
                                                +{{ $ach['points_earned'] }} {{ __('t_tournament.points_unit') }}
                                            </span>
                                        </div>

                                        <div style="margin: 6px 0;">
                                            @for($t = 1; $t <= $ach['max_tier']; $t++)
                                                <span style="color: {{ $t <= $ach['current_tier'] ? '#ffd700' : '#475569' }}; font-size: 13px;">&#9733;</span>
                                            @endfor
                                            <span style="font-size: 10px; color: #8f99a8; margin-left: 4px;">
                                                {{ __('t_profile.tier_label') }} {{ $ach['current_tier'] }} / {{ $ach['max_tier'] }}
                                            </span>
                                        </div>

                                        <div>
                                            <div style="display: flex; justify-content: space-between; font-size: 10px; color: #8f99a8; margin-bottom: 3px;">
                                                <span>{{ __('t_profile.progress_label') }}</span>
                                                <span style="font-weight: 700; color: {{ $ach['is_completed'] ? '#9c0' : '#cbd5e1' }};">
                                                    {{ number_format($ach['current_value']) }} / {{ number_format($ach['next_target']) }} ({{ $ach['progress_pct'] }}%)
                                                </span>
                                            </div>
                                            <div class="ogx-progress">
                                                <div class="ogx-progress-fill {{ $ach['is_completed'] ? 'green' : '' }}" style="width: {{ $ach['progress_pct'] }}%;"></div>
                                            </div>
                                        </div>
                                    </div>

                                    @if($ach['reward_title'])
                                        @php
                                            $rewardTitleLabel = \Illuminate\Support\Facades\Lang::has('t_profile.titles.' . $ach['reward_title'] . '.name')
                                                ? __('t_profile.titles.' . $ach['reward_title'] . '.name')
                                                : $ach['reward_title'];
                                        @endphp
                                        <div style="margin-top: 8px;">
                                            <span class="ogx-badge gold">{{ __('t_profile.title_unlocked_at_max') }} <strong>{{ $rewardTitleLabel }}</strong></span>
                                        </div>
                                    @endif
                                </div>
                            @endforeach
                        </div>
                    @endforeach
                </div>

                <div class="footer">
                    <div class="c-left"></div>
                    <div class="c-right"></div>
                </div>
            </div>
        </div>
    </div>

    <script>
    function ogxProfileCsrf() {
        if (typeof token !== 'undefined' && token) return token;
        var meta = document.querySelector('meta[name="csrf-token"]');
        return meta ? meta.getAttribute('content') : @json(csrf_token());
    }
    function ogxProfileUpdateToken(next) {
        if (!next) return;
        if (typeof token !== 'undefined') { token = next; }
        window.token = next;
        var meta = document.querySelector('meta[name="csrf-token"]');
        if (meta) meta.setAttribute('content', next);
    }
    function postProfileSetting(url, payload) {
        fetch(url, {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'X-CSRF-TOKEN': ogxProfileCsrf()
            },
            body: JSON.stringify(payload)
        })
        .then(function(res) { return res.json(); })
        .then(function(data) {
            if (data.newAjaxToken) ogxProfileUpdateToken(data.newAjaxToken);
            if (typeof fadeBox === 'function') {
                fadeBox(data.message, !data.success);
            } else {
                alert(data.message);
            }
            if (data.success) {
                setTimeout(function() { window.location.reload(); }, 1000);
            }
        });
    }
    function changeActiveTitle(titleKey) {
        postProfileSetting(@json(route('profile.setTitle')), { title_key: titleKey });
    }
    function changeAvatarBadge(badge) {
        postProfileSetting(@json(route('profile.setBadge')), { badge: badge });
    }
    </script>
@endsection
