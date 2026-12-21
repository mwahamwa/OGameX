@extends('ingame.layouts.main')

@section('content')

    @if (session('success'))
        <script>fadeBox(@json(session('success')), false);</script>
    @endif
    @if (session('error'))
        <script>fadeBox(@json(session('error')), true);</script>
    @endif

    <style>
        .bot-profile-badge {
            display: inline-block;
            padding: 2px 8px;
            border-radius: 3px;
            font-size: 10px;
            font-weight: bold;
            text-transform: uppercase;
        }
        .bot-profile-miner {
            background-color: #3b2a0c;
            color: #f1c40f;
            border: 1px solid #7d5a15;
        }
        .bot-profile-raider {
            background-color: #3b1111;
            color: #e74c3c;
            border: 1px solid #782626;
        }
        .bot-profile-researcher {
            background-color: #24143a;
            color: #9b59b6;
            border: 1px solid #5a2e8c;
        }
        .bot-subtype-badge {
            display: inline-block;
            padding: 2px 7px;
            border-radius: 3px;
            font-size: 10px;
            font-weight: bold;
            text-transform: uppercase;
        }
        .bot-subtype-defensive {
            background-color: #0d2818;
            color: #2ecc71;
            border: 1px solid #1e5e3a;
        }
        .bot-subtype-balanced {
            background-color: #0e2a38;
            color: #3498db;
            border: 1px solid #1c5270;
        }
        .bot-subtype-offensive {
            background-color: #3a1506;
            color: #e67e22;
            border: 1px solid #7d3311;
        }
        .bot-console {
            background-color: #0c1015;
            border: 1px solid #1c2b3a;
            border-radius: 4px;
            padding: 10px;
            font-family: 'Consolas', 'Courier New', monospace;
            font-size: 11px;
            max-height: 500px;
            overflow-y: auto;
            color: #cad1d8;
            box-shadow: inset 0 2px 6px rgba(0, 0, 0, 0.6);
        }
        .bot-console-entry {
            padding: 4px 6px;
            border-bottom: 1px solid #141e28;
            line-height: 1.4;
            word-break: break-word;
        }
        .bot-console-entry:hover {
            background-color: #121922;
        }
        .bot-console-ts {
            color: #627282;
            margin-right: 6px;
        }
        .bot-console-event {
            font-weight: bold;
            margin-right: 6px;
            display: inline-block;
            min-width: 170px;
        }
        .event-decision { color: #f39c12; }
        .event-success { color: #2ecc71; }
        .event-wait { color: #e67e22; }
        .event-error { color: #e74c3c; }
        .event-cycle { color: #3498db; }
        .event-fleet { color: #9b59b6; }
        .event-state { color: #7f8c8d; }
        .live-dot {
            display: inline-block;
            width: 8px;
            height: 8px;
            border-radius: 50%;
            background-color: #2ecc71;
            box-shadow: 0 0 6px #2ecc71;
            animation: pulse-dot 1.5s infinite;
        }
        @keyframes pulse-dot {
            0% { opacity: 1; transform: scale(1); }
            50% { opacity: 0.4; transform: scale(0.8); }
            100% { opacity: 1; transform: scale(1); }
        }
        .action-button-group {
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 12px;
            flex-wrap: wrap;
        }
        .controls-toolbar {
            display: flex;
            justify-content: space-between;
            align-items: center;
            flex-wrap: wrap;
            gap: 10px;
            background: #111a24;
            padding: 8px 12px;
            border: 1px solid #1c2b3a;
            border-radius: 4px 4px 0 0;
        }
        .table-responsive {
            width: 100%;
            overflow-x: auto;
        }
    </style>

    <div id="resourcesettingscomponent" class="maincontent">
        <div id="planet" class="shortHeader">
            <h2>{{ __('t_admin.bots.title') }}</h2>
        </div>

        <div id="buttonz">
            <div class="header">
                <h2>{{ __('t_admin.bots.control_center') }}</h2>
            </div>
            <div class="content">
                <div class="buddylistContent" style="margin-bottom: 60px;">

                    {{-- ACTIONS RAPIDES --}}
                    <p class="box_highlight textCenter no_buddies">
                        {{ __('t_admin.bots.quick_actions') }}
                    </p>
                    <div class="group bborder" style="display: block; padding: 12px;">
                        <div class="action-button-group">
                            <form action="{{ route('admin.bots.run') }}" method="POST" style="margin: 0;">
                                @csrf
                                <button type="submit" class="btn_blue" style="font-weight: bold; padding: 4px 14px;">
                                    ⚡ {{ __('t_admin.bots.run_cycle_now') }}
                                </button>
                            </form>

                            <form action="{{ route('admin.bots.store') }}" method="POST" style="margin: 0;">
                                @csrf
                                <button type="submit" class="btn_blue" style="padding: 4px 14px;">
                                    ✨ {{ __('t_admin.bots.generate_random_bot') }}
                                </button>
                            </form>

                            <form action="{{ route('admin.bots.clear-logs') }}" method="POST" style="margin: 0;"
                                  onsubmit="return confirm(@json(__('t_admin.bots.purge_logs_confirm')))">
                                @csrf
                                <button type="submit" class="btn_blue" style="color: #ff8888; padding: 4px 14px;">
                                    🗑 {{ __('t_admin.bots.clear_bot_logs') }}
                                </button>
                            </form>
                        </div>
                    </div>

                    {{-- AUTOPILOTE ADMIN (ECO + BUNKER, SANS ATTAQUE NI AM) --}}
                    <div style="margin-top: 16px; padding: 10px 14px; border: 1px solid {{ ($autopilotEnabled ?? false) ? '#1e5e3a' : '#2d3f50' }}; background: {{ ($autopilotEnabled ?? false) ? '#0d2216' : '#121820' }}; border-radius: 4px; display: flex; justify-content: space-between; align-items: center; gap: 12px; flex-wrap: wrap;">
                        <div style="font-size: 11px; color: #c7d5e0;">
                            <strong style="color: {{ ($autopilotEnabled ?? false) ? '#2ecc71' : '#e67e22' }};">
                                {{ ($autopilotEnabled ?? false) ? '● AUTOPILOTE ADMIN ACTIF' : '○ AUTOPILOTE ADMIN INACTIF' }}
                            </strong>
                            <span style="margin-left: 8px; color: #8ea4b5;">
                                Comptes ID: {{ implode(', ', $autopilotUserIds ?? [2]) }} — Éco, Bunker (surplus), Tech, FV, Orion, Expés/Recyclage/Fleetsave (jamais d'attaque, AM, Marchand ni Alliance)
                            </span>
                        </div>
                        <form action="{{ route('admin.bots.autopilot.toggle') }}" method="POST" style="margin: 0;">
                            @csrf
                            <button type="submit" class="btn_blue" style="padding: 4px 14px; color: {{ ($autopilotEnabled ?? false) ? '#ffaa88' : '#7ef5a8' }};">
                                {{ ($autopilotEnabled ?? false) ? 'Désactiver Autopilote' : 'Activer Autopilote' }}
                            </button>
                        </form>
                    </div>

                    {{-- LISTE DES BOTS ACTIFS --}}
                    <p class="box_highlight textCenter no_buddies" style="margin-top: 20px;">
                        {{ __('t_admin.bots.active_fleet') }} ({{ count($bots) }})
                    </p>
                    <div class="group bborder table-responsive" style="display: block;">
                        @if($bots->isEmpty())
                            <p class="textCenter" style="padding: 16px; color: #888;">{{ __('t_admin.bots.no_active_bots') }}</p>
                        @else
                            <table class="defaultTable" style="width: 100%;">
                                <thead>
                                    <tr>
                                        <th style="width: 6%; text-align: center;">ID</th>
                                        <th style="width: 22%; text-align: left;">{{ __('t_admin.bots.bot_name') }}</th>
                                        <th style="width: 14%; text-align: center;">{{ __('t_admin.bots.profile') }}</th>
                                        <th style="width: 14%; text-align: center;">{{ __('t_admin.bots.posture') }}</th>
                                        <th style="width: 10%; text-align: center;">{{ __('t_admin.bots.planets') }}</th>
                                        <th style="width: 34%; text-align: center;">{{ __('t_admin.bots.actions') }}</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @foreach($bots as $bot)
                                        <tr>
                                            <td style="text-align: center; font-weight: bold; color: #8ec8f0;">#{{ $bot->id }}</td>
                                            <td style="text-align: left;">
                                                <strong style="color: #fff;">{{ $bot->username }}</strong>
                                            </td>
                                            <td style="text-align: center;">
                                                @php
                                                    $profileClass = match($bot->profile) {
                                                        'MINEUR' => 'bot-profile-miner',
                                                        'RAIDEUR' => 'bot-profile-raider',
                                                        default => 'bot-profile-researcher',
                                                    };
                                                    $subTypeClass = match($bot->sub_type) {
                                                        'DEFENSIF' => 'bot-subtype-defensive',
                                                        'OFFENSIF' => 'bot-subtype-offensive',
                                                        default => 'bot-subtype-balanced',
                                                    };
                                                    $subTypeIcon = match($bot->sub_type) {
                                                        'DEFENSIF' => '🛡️',
                                                        'OFFENSIF' => '⚔️',
                                                        default => '⚖️',
                                                    };
                                                @endphp
                                                <span class="bot-profile-badge {{ $profileClass }}">
                                                    {{ $bot->profile }}
                                                </span>
                                            </td>
                                            <td style="text-align: center;">
                                                <span class="bot-subtype-badge {{ $subTypeClass }}">
                                                    {{ $subTypeIcon }} {{ $bot->sub_type }}
                                                </span>
                                            </td>
                                            <td style="text-align: center; color: #a4b8c6;">
                                                <span title="{{ $bot->planets_count }} {{ __('t_admin.bots.planets') }}">{{ $bot->planets_count }} 🪐</span>
                                                @if($bot->moons_count > 0)
                                                    <span style="font-size: 11px; color: #8899aa; margin-left: 4px;" title="{{ $bot->moons_count }} {{ __('t_admin.bots.moons') }}">(+{{ $bot->moons_count }} 🌕)</span>
                                                @endif
                                            </td>
                                            <td style="text-align: center;">
                                                <div style="display: inline-flex; gap: 6px; align-items: center; justify-content: center;">
                                                    <button type="button" class="btn_blue" style="font-size: 10px; padding: 2px 7px;"
                                                            onclick="filterByBot(@json($bot->username))">
                                                        👁 {{ __('t_admin.bots.filter_logs') }}
                                                    </button>
                                                    <a href="{{ route('admin.bots.edit', $bot->id) }}" class="btn_blue" style="font-size: 10px; padding: 2px 7px;">
                                                        ✏️ {{ __('t_admin.bots.edit') }}
                                                    </a>
                                                    <form action="{{ route('admin.bots.destroy', $bot->id) }}" method="POST" style="display: inline; margin: 0;"
                                                          onsubmit="return confirm(@json(__('t_admin.bots.delete_bot_confirm')))">
                                                        @csrf
                                                        @method('DELETE')
                                                        <button type="submit" class="btn_blue" style="color: #ff9999; font-size: 10px; padding: 2px 7px;">
                                                            ❌ {{ __('t_admin.bots.delete') }}
                                                        </button>
                                                    </form>
                                                </div>
                                            </td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        @endif
                    </div>

                    {{-- CONSOLE DE LOGS EN DIRECT --}}
                    <p class="box_highlight textCenter no_buddies" style="margin-top: 25px;">
                        {{ __('t_admin.bots.live_terminal') }}
                    </p>

                    <div class="controls-toolbar">
                        <div style="display: flex; align-items: center; gap: 10px; flex-wrap: wrap;">
                            <label style="color: #8ec8f0; font-size: 11px; font-weight: bold;">{{ __('t_admin.bots.filter_bot') }}:</label>
                            <input type="search" id="bot-filter-search" oninput="filterBotSelectOptions()" onkeydown="if (event.key === 'Escape') { this.value = ''; filterBotSelectOptions(); }" placeholder="{{ __('t_admin.bots.search_bot_placeholder') }}" style="background: #19232e; color: #fff; border: 1px solid #2f4357; border-radius: 3px; padding: 2px 6px; font-size: 11px; width: 150px;" autocomplete="off">
                            <select id="bot-filter" onchange="renderLogs()" style="background: #19232e; color: #fff; border: 1px solid #2f4357; border-radius: 3px; padding: 2px 6px; font-size: 11px;">
                                <option value="">{{ __('t_admin.bots.all_bots') }}</option>
                                @foreach($bots as $bot)
                                    <option value="{{ $bot->username }}">{{ $bot->username }}</option>
                                @endforeach
                            </select>

                            <label style="color: #8ec8f0; font-size: 11px; font-weight: bold; margin-left: 10px;">{{ __('t_admin.bots.category') }}:</label>
                            <select id="event-filter" onchange="renderLogs()" style="background: #19232e; color: #fff; border: 1px solid #2f4357; border-radius: 3px; padding: 2px 6px; font-size: 11px;">
                                <option value="">{{ __('t_admin.bots.all_events') }}</option>
                                <option value="DECISION">{{ __('t_admin.bot_log_categories.decision') }}</option>
                                <option value="CYCLE">{{ __('t_admin.bot_log_categories.cycle') }}</option>
                                <option value="BUILD">{{ __('t_admin.bot_log_categories.build') }}</option>
                                <option value="SHIP">{{ __('t_admin.bot_log_categories.ship') }}</option>
                                <option value="DEFENSE">{{ __('t_admin.bot_log_categories.defense') }}</option>
                                <option value="RESEARCH">{{ __('t_admin.bot_log_categories.research') }}</option>
                                <option value="COLONIZATION">{{ __('t_admin.bot_log_categories.colonization') }}</option>
                                <option value="MERCHANT">{{ __('t_admin.bot_log_categories.merchant') }}</option>
                                <option value="WAIT">{{ __('t_admin.bot_log_categories.wait') }}</option>
                                <option value="ERROR">{{ __('t_admin.bot_log_categories.error') }}</option>
                            </select>

                            <button type="button" class="btn_blue" style="font-size: 10px; padding: 2px 8px;" onclick="clearClientConsole()">
                                {{ __('t_admin.bots.clear_view') }}
                            </button>
                        </div>

                        <div style="display: flex; align-items: center; gap: 8px; font-size: 11px; color: #8ec8f0;">
                            <span class="live-dot"></span>
                            <span style="font-family: monospace; font-weight: bold;">{{ __('t_admin.bots.live') }}</span>
                        </div>
                    </div>

                    <div id="logs-container" class="bot-console">
                        <div style="color: #64748b; font-style: italic; text-align: center; padding: 20px;">
                            {{ __('t_admin.bots.loading_logs') }}
                        </div>
                    </div>

                </div>
            </div>
        </div>
    </div>

    <script>
        let rawLogsData = [];

        function getEventClass(event) {
            if (!event) return '';
            if (event === 'DECISION_MADE' || event === 'BOT_AI_SHADOW' || event === 'BOT_AI_RAID_SHADOW' || event === 'BOT_AI_DECISION' || event === 'BOT_AI_RAID_DECISION') return 'event-decision';
            if (event.includes('SUCCESS')) return 'event-success';
            if (event.includes('WAIT')) return 'event-wait';
            if (event.includes('ERROR') || event.includes('ABORTED') || event.includes('EMERGENCY')) return 'event-error';
            if (event.startsWith('CYCLE_') || event === 'BOT_CYCLE_START') return 'event-cycle';
            if (event.startsWith('FLEET_') || event.includes('COLONIZATION') || event.includes('RAID') || event.includes('EXPEDITION')) return 'event-fleet';
            if (event.includes('PLANET_STATE')) return 'event-state';
            return '';
        }

        function formatLogDetails(log) {
            let details = [];

            if (log.bot) {
                details.push('<strong style="color: #f1f5f9;">[' + escapeHtml(log.bot) + ']</strong>');
            }
            if (log.planet) {
                details.push('<span style="color: #94a3b8;">' + escapeHtml(log.planet) + '</span>');
            }

            // Utility Engine DECISION_MADE event
            if (log.event === 'DECISION_MADE') {
                details.push('<span style="color: #f39c12; font-weight: bold;">Action : ' + escapeHtml(log.selected_action || '') + '</span>');
                if (log.target) {
                    const lvlStr = (log.target_level !== undefined && log.target_level !== null) ? ' (niv. ' + log.target_level + ')' : '';
                    details.push('<span style="color: #38bdf8;">Cible : ' + escapeHtml(log.target) + lvlStr + '</span>');
                }
                if (log.score !== undefined) {
                    details.push('<span style="color: #2ecc71;">Score : ' + log.score + '</span>');
                }
                if (log.profile) {
                    details.push('<span style="color: #a855f7;">[' + escapeHtml(log.profile) + ']</span>');
                }
                if (log.payload && typeof log.payload === 'object' && Object.keys(log.payload).length > 0) {
                    details.push('<span style="color: #64748b;">' + escapeHtml(JSON.stringify(log.payload)) + '</span>');
                }
                return details.join(' — ');
            }

            const defaultAiVersion = @json(\Modules\Bots\Services\BotAiFfiService::getModelBuildVersion());
            const resolveAiVersion = (logObj) => {
                if (logObj && typeof logObj.ai_version === 'string' && logObj.ai_version.length > 0) {
                    return logObj.ai_version;
                }
                if (logObj && typeof logObj.mode === 'string') {
                    const m = logObj.mode.match(/autonomous_(v[\w.]+)/i);
                    if (m) return m[1];
                }
                return defaultAiVersion;
            };

            // Autonomous AI & Shadow AI events (Macro & Raid)
            if (log.event === 'BOT_AI_DECISION') {
                const aiVer = resolveAiVersion(log).toUpperCase();
                const pct = log.ai_prob !== undefined ? Math.round(log.ai_prob * 100) + '%' : '?';
                const lvlStr = (log.target_level !== undefined && log.target_level !== null && log.target_level > 0) ? ' (niv./qté ' + log.target_level + ')' : '';
                details.push('<span style="background: rgba(56, 189, 248, 0.18); color: #38bdf8; padding: 1px 6px; border-radius: 3px; font-weight: bold;">IA ' + escapeHtml(aiVer) + ' AUTONOME</span>');
                details.push('<strong style="color: #4ade80;">' + escapeHtml(log.action || '-') + lvlStr + '</strong>');
                details.push('<span style="color: #38bdf8;">Confiance : ' + pct + '</span>');
                if (log.batch_scale !== undefined) {
                    details.push('<span style="color: #facc15;">Batch : ' + Math.round(log.batch_scale * 100) + '%</span>');
                }
                if (log.strategy && log.strategy.fleet_aggression !== undefined) {
                    details.push('<span style="color: #fb7185;">Aggr : ' + Math.round(log.strategy.fleet_aggression * 100) + '%</span>');
                }
                if (log.profile) {
                    details.push('<span style="color: #a855f7;">[' + escapeHtml(log.profile) + ']</span>');
                }
                if (log.latency_us !== undefined) {
                    details.push('<span style="color: #64748b;">' + log.latency_us + ' µs</span>');
                }
                return details.join(' — ');
            }

            if (log.event === 'BOT_AI_RAID_DECISION') {
                const raidAiVer = resolveAiVersion(log).toUpperCase();
                details.push('<span style="background: rgba(168, 85, 247, 0.22); color: #c084fc; padding: 1px 6px; border-radius: 3px; font-weight: bold;">IA ' + escapeHtml(raidAiVer) + ' RAID</span>');
                if (log.target) {
                    details.push('<span style="color: #38bdf8;">Cible : ' + escapeHtml(log.target) + '</span>');
                }
                if (log.ai_raid_score !== undefined) {
                    details.push('<span style="color: #4ade80; font-weight: bold;">Score IA : ' + log.ai_raid_score + '</span>');
                }
                if (log.expected_loot !== undefined) {
                    details.push('<span style="color: #f39c12;">Butin : ' + Math.round(log.expected_loot).toLocaleString() + '</span>');
                }
                if (log.latency_us !== undefined) {
                    details.push('<span style="color: #64748b;">' + log.latency_us + ' µs</span>');
                }
                return details.join(' — ');
            }

            if (log.event === 'BOT_AI_SHADOW') {
                const pct = log.ai_top_prob !== undefined ? Math.round(log.ai_top_prob * 100) + '%' : '?';
                const agreedStr = log.ai_agreed
                    ? '<span style="color: #2ecc71; font-weight: bold;">Accord : OUI</span>'
                    : '<span style="color: #e67e22; font-weight: bold;">Accord : NON</span>';
                details.push('<span style="color: #f39c12;">PHP : ' + escapeHtml(log.php_action || log.php_bucket || '-') + '</span>');
                details.push('<span style="color: #38bdf8; font-weight: bold;">IA : ' + escapeHtml(log.ai_top_bucket || '-') + ' (' + pct + ')</span>');
                if (log.ai_overrode && log.final_action) {
                    details.push('<span style="background: rgba(34, 197, 94, 0.2); color: #4ade80; padding: 1px 6px; border-radius: 3px; font-weight: bold;">IA DÉCIDE -> ' + escapeHtml(log.final_action) + '</span>');
                } else if (log.safety_locked) {
                    details.push('<span style="background: rgba(239, 68, 68, 0.2); color: #f87171; padding: 1px 6px; border-radius: 3px; font-weight: bold;">Sécurité PHP</span>');
                }
                details.push(agreedStr);
                if (log.profile) {
                    details.push('<span style="color: #a855f7;">[' + escapeHtml(log.profile) + ']</span>');
                }
                if (log.latency_us !== undefined) {
                    details.push('<span style="color: #64748b;">' + log.latency_us + ' µs</span>');
                }
                return details.join(' — ');
            }

            if (log.event === 'BOT_AI_RAID_SHADOW') {
                if (log.target) {
                    details.push('<span style="color: #38bdf8;">Cible : ' + escapeHtml(log.target) + '</span>');
                }
                if (log.php_score !== undefined) {
                    details.push('<span style="color: #f39c12;">Score PHP : ' + log.php_score + '</span>');
                }
                if (log.ai_raid_score !== undefined) {
                    const factorStr = log.ai_factor !== undefined ? ' (x' + log.ai_factor + ')' : '';
                    details.push('<span style="color: #2ecc71; font-weight: bold;">Score IA : ' + log.ai_raid_score + factorStr + '</span>');
                }
                if (log.mode === 'active' && log.final_score !== undefined) {
                    details.push('<span style="color: #4ade80; font-weight: bold;">IA DÉCIDE : ' + log.final_score + '</span>');
                }
                if (log.latency_us !== undefined) {
                    details.push('<span style="color: #64748b;">' + log.latency_us + ' µs</span>');
                }
                return details.join(' — ');
            }

            // Wait events
            if (log.event && log.event.includes('WAIT')) {
                if (log.building) details.push('Bâtiment : <strong style="color: #e67e22;">' + escapeHtml(log.building) + '</strong> (niv. ' + (log.target_level || '?') + ')');
                if (log.technology) details.push('Technologie : <strong style="color: #e67e22;">' + escapeHtml(log.technology) + '</strong>');
                if (log.reason) details.push('<span style="color: #cbd5e1;">Raison : ' + escapeHtml(log.reason) + '</span>');
                if (log.missing_metal || log.missing_crystal || log.missing_deuterium) {
                    details.push('<span style="color: #e74c3c;">Manque : M:' + Math.round(log.missing_metal || 0) + ' C:' + Math.round(log.missing_crystal || 0) + ' D:' + Math.round(log.missing_deuterium || 0) + '</span>');
                }
                return details.join(' — ');
            }

            // Buildings / Ships / Defenses / Research
            if (log.building) details.push('Bâtiment : <strong style="color: #2ecc71;">' + escapeHtml(log.building) + '</strong> (niv. ' + (log.target_level || '?') + ')');
            if (log.technology) details.push('Recherche : <strong style="color: #2ecc71;">' + escapeHtml(log.technology) + '</strong>');
            if (log.unit) details.push('Unité : <strong style="color: #2ecc71;">' + escapeHtml(log.unit) + '</strong> x' + (log.amount || 1));
            if (log.target && log.event !== 'DECISION_MADE') details.push('Cible : <span style="color: #38bdf8;">' + escapeHtml(log.target) + '</span>');

            // Fleets & Missions
            if (log.destination) details.push('Destination : <span style="color: #9b59b6;">' + escapeHtml(log.destination) + '</span>');
            if (log.mission) details.push('Mission : <span style="color: #9b59b6;">' + escapeHtml(log.mission) + '</span>');

            // Queue purges
            if (log.cancelled_target) details.push('Purge <span style="color: #e74c3c;">' + escapeHtml(log.cancelled_target) + '</span> ➔ Priorité <span style="color: #2ecc71;">' + escapeHtml(log.new_priority || '') + '</span>');

            // Error events
            if (log.exception && log.exception.message) {
                details.push('<span style="color: #e74c3c; font-weight: bold;">Erreur : ' + escapeHtml(log.exception.message) + '</span>');
            } else if (log.reason) {
                details.push('<span style="color: #94a3b8;">(' + escapeHtml(log.reason) + ')</span>');
            }

            // Planet state
            if (log.event === 'PLANET_STATE') {
                details.push('<span style="color: #64748b;">Métal: ' + Math.round(log.metal || 0) + ' | Cristal: ' + Math.round(log.crystal || 0) + ' | Deut: ' + Math.round(log.deuterium || 0) + ' | Énergie: ' + (log.energy_free || 0) + '</span>');
            }

            // General cycle summary
            if (log.total_bots !== undefined) {
                details.push('Total bots : <strong>' + log.total_bots + '</strong>');
            }

            return details.length > 0 ? details.join(' — ') : '<span style="color: #64748b;">' + escapeHtml(JSON.stringify(log)) + '</span>';
        }

        function escapeHtml(str) {
            if (typeof str !== 'string') return str;
            return str.replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;');
        }

        const botFilterEl = document.getElementById('bot-filter');
        const botAllOptions = botFilterEl
            ? Array.from(botFilterEl.options).slice(1).map(opt => ({ value: opt.value, text: opt.text }))
            : [];
        const botDefaultLabel = botFilterEl && botFilterEl.options.length > 0 ? botFilterEl.options[0].text : '';

        function filterBotSelectOptions() {
            const searchEl = document.getElementById('bot-filter-search');
            if (!botFilterEl || !searchEl) return;
            const query = searchEl.value.trim().toLowerCase();
            const prevValue = botFilterEl.value;
            const matched = query === ''
                ? botAllOptions
                : botAllOptions.filter(opt => opt.text.toLowerCase().includes(query) || opt.value.toLowerCase().includes(query));

            botFilterEl.innerHTML = '';
            const allOpt = document.createElement('option');
            allOpt.value = '';
            allOpt.textContent = query === '' ? botDefaultLabel : (botDefaultLabel + ' (' + matched.length + ')');
            botFilterEl.appendChild(allOpt);

            for (const item of matched) {
                const opt = document.createElement('option');
                opt.value = item.value;
                opt.textContent = item.text;
                botFilterEl.appendChild(opt);
            }

            if (matched.some(item => item.value === prevValue)) {
                botFilterEl.value = prevValue;
            } else if (query !== '' && matched.length === 1) {
                botFilterEl.value = matched[0].value;
            } else {
                botFilterEl.value = '';
            }
            renderLogs();
        }

        function filterByBot(username) {
            const searchEl = document.getElementById('bot-filter-search');
            if (searchEl && searchEl.value !== '') {
                searchEl.value = '';
                filterBotSelectOptions();
            }
            const botFilter = document.getElementById('bot-filter');
            if (botFilter) {
                botFilter.value = username;
                renderLogs();
            }
        }

        function clearClientConsole() {
            rawLogsData = [];
            renderLogs();
        }

        function renderLogs() {
            const selectedBot = document.getElementById('bot-filter').value;
            const selectedCategory = document.getElementById('event-filter').value;
            const container = document.getElementById('logs-container');

            const filtered = rawLogsData.filter(log => {
                const matchBot = !selectedBot || log.bot === selectedBot;

                let matchEvent = true;
                const ev = log.event || '';

                if (selectedCategory === 'DECISION') {
                    matchEvent = ev === 'DECISION_MADE' || ev === 'BOT_AI_SHADOW' || ev === 'BOT_AI_RAID_SHADOW' || ev === 'BOT_AI_DECISION' || ev === 'BOT_AI_RAID_DECISION';
                } else if (selectedCategory === 'CYCLE') {
                    matchEvent = ev.startsWith('CYCLE_') || ev === 'BOT_CYCLE_START' || ev.includes('PLANET_STATE');
                } else if (selectedCategory === 'BUILD') {
                    matchEvent = ev.startsWith('BUILD') || ev.includes('DEMOLITION');
                } else if (selectedCategory === 'SHIP') {
                    matchEvent = ev.includes('SHIP') || ev.includes('FLEET');
                } else if (selectedCategory === 'DEFENSE') {
                    matchEvent = ev.includes('DEFENSE');
                } else if (selectedCategory === 'RESEARCH') {
                    matchEvent = ev.startsWith('RESEARCH');
                } else if (selectedCategory === 'COLONIZATION') {
                    matchEvent = ev.includes('COLONIZATION');
                } else if (selectedCategory === 'MERCHANT') {
                    matchEvent = ev.includes('MERCHANT');
                } else if (selectedCategory === 'WAIT') {
                    matchEvent = ev.includes('WAIT');
                } else if (selectedCategory === 'ERROR') {
                    matchEvent = ev.includes('ERROR') || ev.includes('ABORTED') || ev.includes('EMERGENCY');
                }

                return matchBot && matchEvent;
            });

            if (filtered.length === 0) {
                container.innerHTML = '<div style="color: #64748b; font-style: italic; text-align: center; padding: 20px;">@lang("No log events match current filters.")</div>';
                return;
            }

            container.innerHTML = filtered.map(log => `
                <div class="bot-console-entry">
                    <span class="bot-console-ts">[${log.timestamp ?? ''}]</span>
                    <span class="bot-console-event ${getEventClass(log.event)}">${log.event ?? 'INFO'}</span>
                    <span class="bot-console-details">${formatLogDetails(log)}</span>
                </div>
            `).join('');
        }

        async function fetchLogs() {
            try {
                const response = await fetch("{{ route('admin.bots.fetch-logs') }}");
                if (response.ok) {
                    rawLogsData = await response.json();
                    renderLogs();
                }
            } catch (error) {
                console.error('Erreur de synchronisation des logs des bots :', error);
            }
        }

        fetchLogs();
        setInterval(fetchLogs, 3000);
    </script>

@endsection
