@extends('ingame.layouts.main')

@section('content')
    <div id="inhalt">
        <div id="daily-tasks-page" class="maincontent">
            <div id="planet" class="shortHeader">
                <h2>{{ __('t_dailytasks.title') }}</h2>
            </div>
            <div class="contentbox ogx-box">
                <div class="header">
                    <div class="c-left"></div>
                    <div class="c-right"></div>
                    <h3>{{ __('t_dailytasks.title') }}</h3>
                </div>

                <div class="content">
                    <div class="ogx-subbar">
                        <p class="ogx-intro" style="margin: 0; flex: 1 1 380px;">{{ __('t_dailytasks.subtitle') }}</p>
                        <div class="ogx-kpi" style="padding: 6px 14px; min-width: 140px;">
                            <div class="ogx-kpi-label">{{ __('t_dailytasks.points_today') }}</div>
                            <div class="ogx-kpi-value gold" id="current-daily-points" style="font-size: 16px; margin: 2px 0 0;">{{ $points }} pts</div>
                        </div>
                    </div>

                    @if(!empty($activeEvents))
                        <div class="ogx-section-title" style="border-left-color: #ffd700; color: #ffd700; margin-top: 4px;">
                            {{ __('t_dailytasks.ongoing_events') }}
                        </div>
                        <div class="ogx-grid-2" style="margin-bottom: 12px;">
                            @foreach($activeEvents as $event)
                                <div class="ogx-card is-highlight">
                                    <div style="display: flex; justify-content: space-between; align-items: center; gap: 8px; margin-bottom: 4px;">
                                        <strong style="color: #ffd700;">
                                            {{ !empty($event['key']) && \Illuminate\Support\Facades\Lang::has('t_galacticevents.events.' . $event['key'] . '.name') ? __('t_galacticevents.events.' . $event['key'] . '.name') : $event['name'] }}
                                        </strong>
                                        <span class="ogx-badge gold">{{ $event['bonus_text'] }}</span>
                                    </div>
                                    <div style="color: #b4c0cc;">
                                        {{ !empty($event['key']) && \Illuminate\Support\Facades\Lang::has('t_galacticevents.events.' . $event['key'] . '.description') ? __('t_galacticevents.events.' . $event['key'] . '.description') : $event['description'] }}
                                    </div>
                                </div>
                            @endforeach
                        </div>
                    @endif

                    <div class="ogx-section-title">{{ __('t_dailytasks.reward_tiers') }}</div>
                    <div class="ogx-grid-4" style="margin-bottom: 14px;">
                        @foreach($milestones as $id => $ms)
                            <div class="ogx-card {{ $ms['claimed'] ? 'is-complete' : ($ms['reached'] ? 'is-highlight' : '') }}" style="display: flex; flex-direction: column; justify-content: space-between; text-align: center;">
                                <div>
                                    <div style="font-weight: 700; color: #ffd700; font-size: 12px;">#{{ $id }}</div>
                                    <div style="font-weight: 700; color: #f8fafc; font-size: 12px; margin-top: 2px;">
                                        {{ \Illuminate\Support\Facades\Lang::has('t_dailytasks.rewards.tier_' . $id . '_title') ? __('t_dailytasks.rewards.tier_' . $id . '_title') : $ms['label'] }}
                                    </div>
                                    <div style="color: #8f99a8; font-size: 10px; margin-top: 2px;">
                                        {{ __('t_dailytasks.tier_points_req', ['points' => $ms['required_points']]) }}
                                    </div>

                                    <div style="margin: 8px 0; text-align: left; background: #0d1014; border: 1px solid #1d2630; padding: 6px 8px; font-size: 11px; line-height: 1.45;">
                                        @if($ms['metal'] > 0) <div>{{ number_format($ms['metal']) }} {{ __('t_ingame.resource_settings.metal') }}</div> @endif
                                        @if($ms['crystal'] > 0) <div>{{ number_format($ms['crystal']) }} {{ __('t_ingame.resource_settings.crystal') }}</div> @endif
                                        @if($ms['deuterium'] > 0) <div>{{ number_format($ms['deuterium']) }} {{ __('t_ingame.resource_settings.deuterium') }}</div> @endif
                                        @if($ms['dark_matter'] > 0) <div style="color: #6f9fc8;">{{ number_format($ms['dark_matter']) }} {{ __('t_ingame.layout.res_dark_matter') }}</div> @endif
                                        @if($ms['item_ref']) <div style="color: #ffd700;">Booster</div> @endif
                                    </div>
                                </div>

                                <div>
                                    @if($ms['claimed'])
                                        <button disabled class="btn_blue" style="width: 100%; opacity: 0.65; cursor: not-allowed;">
                                            &#10003; {{ __('t_dailytasks.claimed') }}
                                        </button>
                                    @elseif($ms['reached'])
                                        <button onclick="claimMilestone({{ $id }})" id="btn-claim-{{ $id }}" class="btn_blue" style="width: 100%; border-color: #ffd700; color: #ffd700;">
                                            {{ __('t_dailytasks.claim') }}
                                        </button>
                                    @else
                                        <button disabled class="btn_blue" style="width: 100%; opacity: 0.45; cursor: not-allowed;">
                                            {{ $points }} / {{ $ms['required_points'] }}
                                        </button>
                                    @endif
                                </div>
                            </div>
                        @endforeach
                    </div>

                    <div class="ogx-section-title">{{ __('t_dailytasks.available_tasks') }}</div>
                    <div class="ogx-grid-2">
                        @foreach($tasks as $task)
                            @php
                                $pct = $task['target'] > 0 ? min(100, round(($task['current'] / $task['target']) * 100)) : 100;
                                $taskTitle = !empty($task['key']) && \Illuminate\Support\Facades\Lang::has('t_dailytasks.tasks.' . $task['key'] . '.title') ? __('t_dailytasks.tasks.' . $task['key'] . '.title') : $task['title'];
                                $taskDesc = !empty($task['key']) && \Illuminate\Support\Facades\Lang::has('t_dailytasks.tasks.' . $task['key'] . '.description') ? __('t_dailytasks.tasks.' . $task['key'] . '.description') : $task['description'];
                            @endphp
                            <div class="ogx-card {{ $task['completed'] ? 'is-complete' : '' }}" style="display: flex; flex-direction: column; justify-content: space-between;">
                                <div>
                                    <div style="display: flex; justify-content: space-between; align-items: flex-start; gap: 8px; margin-bottom: 6px;">
                                        <div>
                                            <div style="font-weight: 700; font-size: 12px; color: #f8fafc;">{{ $taskTitle }}</div>
                                            <div style="color: #8f99a8; margin-top: 2px;">{{ $taskDesc }}</div>
                                        </div>
                                        <span class="ogx-badge" style="white-space: nowrap;">+{{ $task['points'] }} pts</span>
                                    </div>

                                    <div style="margin-top: 8px;">
                                        <div style="display: flex; justify-content: space-between; font-size: 10px; color: #8f99a8; margin-bottom: 3px;">
                                            <span>{{ __('t_ingame.empire.production') }}</span>
                                            <span style="font-weight: 700; color: {{ $task['completed'] ? '#9c0' : '#cbd5e1' }};">
                                                {{ number_format($task['current']) }} / {{ number_format($task['target']) }} ({{ $pct }}%)
                                            </span>
                                        </div>
                                        <div class="ogx-progress">
                                            <div class="ogx-progress-fill {{ $task['completed'] ? 'green' : '' }}" style="width: {{ $pct }}%;"></div>
                                        </div>
                                    </div>
                                </div>

                                <div style="margin-top: 8px; text-align: right; font-size: 11px;">
                                    @if($task['completed'])
                                        <span style="color: #9c0; font-weight: 700;">&#10003; {{ __('t_dailytasks.completed') }}</span>
                                    @else
                                        <span style="color: #8f99a8;">{{ __('t_dailytasks.in_progress') }}</span>
                                    @endif
                                </div>
                            </div>
                        @endforeach
                    </div>
                </div>

                <div class="footer">
                    <div class="c-left"></div>
                    <div class="c-right"></div>
                </div>
            </div>
        </div>
    </div>

    <script>
    function ogxTasksCsrf() {
        if (typeof token !== 'undefined' && token) return token;
        var meta = document.querySelector('meta[name="csrf-token"]');
        return meta ? meta.getAttribute('content') : @json(csrf_token());
    }
    function ogxTasksUpdateToken(next) {
        if (!next) return;
        if (typeof token !== 'undefined') { token = next; }
        window.token = next;
        var meta = document.querySelector('meta[name="csrf-token"]');
        if (meta) meta.setAttribute('content', next);
    }
    function claimMilestone(id) {
        var btn = document.getElementById('btn-claim-' + id);
        if (btn) {
            btn.disabled = true;
            btn.innerText = '...';
        }

        fetch(@json(route('dailytasks.claim')), {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'X-CSRF-TOKEN': ogxTasksCsrf()
            },
            body: JSON.stringify({ milestone_id: id })
        })
        .then(function(res) { return res.json(); })
        .then(function(data) {
            if (data.newAjaxToken) ogxTasksUpdateToken(data.newAjaxToken);
            if (data.success) {
                if (typeof fadeBox === 'function') {
                    fadeBox(data.message, false);
                } else {
                    alert(data.message);
                }
                setTimeout(function() { window.location.reload(); }, 1000);
            } else {
                if (typeof fadeBox === 'function') {
                    fadeBox(data.message, true);
                } else {
                    alert(data.message);
                }
                if (btn) {
                    btn.disabled = false;
                    btn.innerText = @json(__('t_dailytasks.claim'));
                }
            }
        })
        .catch(function() {
            alert(@json(__('t_dailytasks.connection_error')));
            if (btn) {
                btn.disabled = false;
                btn.innerText = @json(__('t_dailytasks.claim'));
            }
        });
    }
    </script>
@endsection
