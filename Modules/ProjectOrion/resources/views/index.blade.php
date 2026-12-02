@extends('ingame.layouts.main')

@section('content')
    @php
        use Modules\ProjectOrion\Models\OrionAnomaly;
        use OGame\Facades\AppUtil;

        $lithiumInt = (int) floor($conversionSummary['balance'] ?? 0);
        $weeklyCap = (int) ($conversionSummary['weekly_cap'] ?? 0);
        $lithiumBarLabel = number_format($lithiumInt, 0, ',', '.') . ' / ' . ($weeklyCap > 0 ? number_format($weeklyCap, 0, ',', '.') : '∞');

        $ccBuildingsOnly = array_values(array_filter($controlBuildings, static fn (array $item): bool => ($item['category'] ?? 'building') === 'building'));
        $ccResearchesOnly = array_values(array_filter($controlBuildings, static fn (array $item): bool => ($item['category'] ?? 'building') === 'research'));
        $researchResultsItem = collect($ccResearchesOnly)->firstWhere('key', 'scanner_range_enhancer');
        $researchLimitItem = collect($ccResearchesOnly)->firstWhere('key', 'tactical_coordination_hub');

        $missionsList = $activeMissions ?? $playerAnomalies->whereIn('status', [OrionAnomaly::STATUS_IN_PROGRESS, OrionAnomaly::STATUS_COMPLETED])->values();
        $candidatesList = $candidateAnomalies ?? $playerAnomalies->where('status', OrionAnomaly::STATUS_DISCOVERED)->values();
        $activeCount = $missionsList->count();
        $flightsList = $inFlightMissions ?? collect();

        $currentCoords = $currentPlanet->getPlanetCoordinates();
        $currentPlanetId = $currentPlanet->getPlanetId();
        $currentPlanetRate = $conversionSummary['planet_rates'][$currentPlanetId] ?? null;
        $currentResource = $currentPlanetRate['conversion_resource'] ?? 'deuterium';
        $currentPct = (int) ($currentPlanetRate['conversion_rate_percent'] ?? 100);
        $currentIsActive = (bool) ($currentPlanetRate['is_active'] ?? false);
        $currentMaxHourly = (int) ($currentPlanetRate['max_hourly_lithium'] ?? 0);
        $conversionDiscount = (float) ($conversionSummary['conversion_discount'] ?? 0.0);

        $upgradingBuilding = null;
        foreach ($controlBuildings as $bItem) {
            if (!empty($bItem['is_upgrading'])) {
                $upgradingBuilding = $bItem;
                break;
            }
        }

        $formatShortCost = static function (int $amount): string {
            if ($amount >= 1000000) {
                return rtrim(rtrim(number_format($amount / 1000000, 3, ',', ''), '0'), ',') . 'M';
            }
            if ($amount >= 1000) {
                return rtrim(rtrim(number_format($amount / 1000, 1, ',', ''), '0'), ',') . 'K';
            }

            return number_format($amount, 0, ',', '.');
        };

        $formatDurationText = static function (int $seconds): string {
            if ($seconds <= 0) {
                return '0s';
            }
            $h = (int) floor($seconds / 3600);
            $m = (int) floor(($seconds % 3600) / 60);
            $s = $seconds % 60;
            if ($h > 0) {
                return $h . 'h ' . $m . 'm' . ($s > 0 ? ' ' . $s . 's' : '');
            }
            if ($m > 0) {
                return $m . 'm ' . $s . 's';
            }

            return $s . 's';
        };

        $nowEpoch = now()->timestamp;
    @endphp

    <div id="inhalt">
        <div id="planet" class="shortHeader" style="background-image: url('/img/orion/cc_header_banner.jpg');">
            <h2>{{ __('projectorion::t_orion.menu_title') }}</h2>
        </div>
        <div id="orioncomponent" class="maincontent">
        <div id="orionWorkspace" class="orion-official-wrap"
             data-max-ias="{{ max(1, $maxIasLevel) }}"
             data-home-galaxy="{{ $currentCoords->galaxy }}"
             data-home-system="{{ $currentCoords->system }}"
             data-scan-base="{{ (int) config('projectorion.anomalies.scan_base_lithium', 50) }}"
             data-scan-per-lvl="{{ (int) config('projectorion.anomalies.scan_per_level_lithium', 25) }}"
             data-max-hourly="{{ $currentMaxHourly }}"
             data-conv-discount="{{ $conversionDiscount }}">

            {{-- Top Alert Banner if needed --}}
            @if (session('success'))
                <div class="ogx-alert-ok">{{ session('success') }}</div>
            @endif
            @if (session('error'))
                <div class="ogx-alert-err">{{ session('error') }}</div>
            @endif
            <div id="orionFlashMessage" style="display: none;"></div>

            {{-- 4 Official OGame v13.1.0 Tabs in Exact Order --}}
            <ul id="tab-orion" class="orion-v13-tabs">
                <li class="{{ $tab === 'missions' ? 'active' : '' }}">
                    <a href="{{ route('projectorion.index', ['tab' => 'missions']) }}" data-orion-tab="missions">
                        {{ __('projectorion::t_orion.tabs.missions') }}@if ($activeCount > 0) ({{ $activeCount }})@endif
                    </a>
                </li>
                <li class="{{ $tab === 'lithium' ? 'active' : '' }}">
                    <a href="{{ route('projectorion.index', ['tab' => 'lithium']) }}" data-orion-tab="lithium">
                        {{ __('projectorion::t_orion.tabs.lithium') }}
                    </a>
                </li>
                <li class="{{ $tab === 'scanner' ? 'active' : '' }}">
                    <a href="{{ route('projectorion.index', ['tab' => 'scanner']) }}" data-orion-tab="scanner">
                        {{ __('projectorion::t_orion.tabs.scanner') }}
                    </a>
                </li>
                <li class="{{ $tab === 'controlcenter' ? 'active' : '' }}">
                    <a href="{{ route('projectorion.index', ['tab' => 'controlcenter']) }}" data-orion-tab="controlcenter">
                        {{ __('projectorion::t_orion.tabs.controlcenter') }}
                    </a>
                </li>
            </ul>

            @if (!$hasUnlocked)
                <div class="orionTabContentWrapper informationalContent">
                    <p>
                        <span class="icon icon_warning"></span>
                        <strong>{{ __('projectorion::t_orion.lock_notice_title') }}</strong> &mdash;
                        {{ __('projectorion::t_orion.lock_notice_body') }}
                    </p>
                    <a href="{{ route('facilities.index') }}" class="btn_blue goToScannerBtn">
                        <span>{{ __('projectorion::t_orion.go_to_facilities') }}</span>
                    </a>
                </div>
            @endif

            {{-- =====================================================================
                 TAB 1: APERCU DES MISSIONS (05:15, 11:53, 12:14, 13:24, 17:15)
                 ===================================================================== --}}
            <div id="orionTabMissions" class="orion-tab-panel" data-panel="missions" style="{{ $tab === 'missions' ? '' : 'display:none;' }}">
                <div id="orionActiveAnomalies" class="orion-v13-panel">
                    <div class="orion-v13-subheader">
                        <span class="orion-v13-subheader-spacer"></span>
                        <span class="orion-v13-subheader-title">{{ __('projectorion::t_orion.anomalies.title') }}</span>
                        <span class="orion-v13-subheader-right">
                            <span class="orion-info-i tooltip" title="{{ __('projectorion::t_orion.summary.sai_sum_hint', ['planets' => $planetCount]) }}">i</span>
                            {{ __('projectorion::t_orion.anomalies.mission_anomaly_counter', ['active' => $activeCount, 'limit' => $discoveryLimit]) }}
                        </span>
                    </div>

                    <div class="orion-v13-lithium-strip">
                        <span class="orion-li-mini-icon"></span>
                        <span id="orionAccountLithium" data-raw="{{ $lithiumInt }}">{{ $lithiumBarLabel }}</span>
                    </div>

                    @if ($missionsList->isEmpty())
                        <div class="orion-v13-empty-state">
                            <p>{{ __('projectorion::t_orion.anomalies.none_active') }}</p>
                            <button type="button" class="orion-btn-green orion-switch-tab-btn" data-target-tab="scanner">
                                {{ __('projectorion::t_orion.tabs.scanner') }}
                            </button>
                        </div>
                    @else
                        <div class="orion-v13-mission-stack">
                            @foreach ($missionsList as $anomaly)
                                @php
                                    $isPvp = $anomaly->mode === OrionAnomaly::MODE_PVP;
                                    $waves = $anomaly->waves_payload ?? [];
                                    $currentWaveIdx = max(0, $anomaly->current_wave - 1);
                                    $currentWaveData = $waves[$currentWaveIdx] ?? [];
                                    $rewards = $anomaly->rewards_payload ?? [];
                                    $missionType = (string) ($rewards['mission_type'] ?? (($currentWaveData['delivery_only'] ?? false) ? 'delivery' : 'combat'));
                                    $stars = (int) ($rewards['stars'] ?? min(5, max(1, (int) ceil($anomaly->level / 2))));
                                    $isCompleted = $anomaly->status === OrionAnomaly::STATUS_COMPLETED;
                                    $inFlight = $anomaly->wave_resolves_at !== null && $anomaly->wave_resolves_at->isFuture();

                                    // Check standard fleet mission in flight (type 19) targeting this anomaly
                                    $matchingFlight = $flightsList->first(static function ($fm) use ($anomaly): bool {
                                        return (int) $fm->galaxy_to === (int) $anomaly->galaxy
                                            && (int) $fm->system_to === (int) $anomaly->system
                                            && (int) $fm->position_to === (int) $anomaly->position;
                                    });
                                    $hasFleetSent = $inFlight || $matchingFlight !== null;
                                    $flightEtaTs = $matchingFlight !== null ? (int) $matchingFlight->time_arrival : ($anomaly->wave_resolves_at?->timestamp ?? 0);
                                    $flightRem = max(0, $flightEtaTs - $nowEpoch);
                                    $anomalyExpiresRem = max(0, $anomaly->expires_at->timestamp - $nowEpoch);
                                    $waveRem = $inFlight ? max(0, $anomaly->wave_resolves_at->timestamp - $nowEpoch) : $anomalyExpiresRem;
                                    $claimExpiresTs = isset($rewards['claim_expires_at']) ? (int) $rewards['claim_expires_at'] : $anomaly->expires_at->timestamp;
                                    $claimRem = max(0, $claimExpiresTs - $nowEpoch);

                                    $fleetUrl = route('fleet.index', [
                                        'galaxy' => $anomaly->galaxy,
                                        'system' => $anomaly->system,
                                        'position' => $anomaly->position,
                                        'type' => 1,
                                        'mission' => 19,
                                    ]);
                                    $galaxyUrl = route('galaxy.index', [
                                        'galaxy' => $anomaly->galaxy,
                                        'system' => $anomaly->system,
                                    ]);
                                    $archetypeTitle = __('projectorion::t_orion.anomalies.archetypes.' . $anomaly->mission_archetype);
                                    $npcTotalShips = array_sum(array_map('intval', $currentWaveData['npc_ships'] ?? []));
                                @endphp

                                <div id="orionMission-{{ $anomaly->id }}"
                                     class="orion-v13-mission-card {{ $isPvp ? 'is-pvp' : 'is-pve' }}"
                                     data-anomaly-id="{{ $anomaly->id }}">
                                    {{-- Centered Header Row with Green Dropdown Toggle on Right --}}
                                    <div class="orion-v13-card-top">
                                        <span class="orion-v13-card-spacer"></span>
                                        <div class="orion-v13-card-headline">
                                            <span class="orion-v13-card-title">{{ $archetypeTitle }}</span>
                                            <span class="orion-v13-card-lvl">{{ __('projectorion::t_orion.control_center.level') }} {{ $anomaly->level }} -</span>
                                            <span class="orion-v13-badge {{ $isPvp ? 'badge-pvp' : 'badge-pve' }}">{{ $isPvp ? 'PvP' : 'PvE' }}</span>
                                            <span class="orion-v13-badge {{ $missionType === 'delivery' ? 'badge-delivery' : 'badge-combat' }}">
                                                {{ $missionType === 'delivery' ? __('projectorion::t_orion.anomalies.mission_type_delivery') : __('projectorion::t_orion.anomalies.mission_type_combat') }}
                                            </span>
                                            <span class="orion-v13-stars">
                                                @for ($s = 1; $s <= 3; $s++)
                                                    <span class="{{ $s <= min(3, $stars) ? 'on' : 'off' }}">★</span>
                                                @endfor
                                            </span>
                                        </div>
                                        <button type="button"
                                                class="orion-v13-caret-btn orion-toggle-details-btn"
                                                data-target="#orionWaveDetails-{{ $anomaly->id }}"
                                                aria-expanded="false">&#9660;</button>
                                    </div>

                                    {{-- 3-Column Visual Track: Left Origin / Center Swirl / Right Wave ? --}}
                                    <div class="orion-v13-track-grid">
                                        {{-- Left Origin Planet & Flight Beam --}}
                                        <div class="orion-v13-track-origin">
                                            @if ($hasFleetSent)
                                                <div class="orion-v13-timer"
                                                     data-remaining="{{ $flightRem }}"
                                                     data-initial-remaining="{{ $flightRem }}"
                                                     data-reload-on-zero="1">{{ $formatDurationText($flightRem) }}</div>
                                                <div class="orion-v13-origin-visual">
                                                    <span class="orion-v13-planet-orb"></span>
                                                    <span class="orion-v13-beam orion-v13-beam-right"></span>
                                                </div>
                                                <div class="orion-v13-origin-name">{{ $currentPlanet->getPlanetName() }}</div>
                                                <div class="orion-v13-coord-txt">{{ $currentCoords->asString() }}</div>
                                            @else
                                                <div class="orion-v13-origin-empty"></div>
                                            @endif
                                        </div>

                                        {{-- Center Anomaly Vortex & Reward Claim Button --}}
                                        <div class="orion-v13-track-center">
                                            <div class="orion-v13-timer"
                                                 data-remaining="{{ $isCompleted ? $claimRem : $anomalyExpiresRem }}"
                                                 data-initial-remaining="{{ $isCompleted ? $claimRem : $anomalyExpiresRem }}"
                                                 data-reload-on-zero="0">{{ $formatDurationText($isCompleted ? $claimRem : $anomalyExpiresRem) }}</div>
                                            <a href="{{ $galaxyUrl }}" class="orion-v13-swirl-link">
                                                <img src="{{ asset($isPvp ? 'img/orion/anomaly_pvp_swirl.png' : 'img/orion/anomaly_pve_swirl.png') }}"
                                                     alt="Anomaly"
                                                     class="orion-v13-swirl-img">
                                            </a>
                                            <div class="orion-v13-center-name">{{ $archetypeTitle }}</div>
                                            <a href="{{ $galaxyUrl }}" class="orion-v13-coord-link">{{ $anomaly->galaxy }}:{{ $anomaly->system }}:{{ $anomaly->position }}</a>

                                            <div class="orion-v13-reward-btn-slot">
                                                @if ($isCompleted)
                                                    <form method="POST" action="{{ route('projectorion.anomalies.claim') }}">
                                                        @csrf
                                                        <input type="hidden" name="anomaly_id" value="{{ $anomaly->id }}">
                                                        <button type="submit" class="orion-btn-green">
                                                            {{ __('projectorion::t_orion.anomalies.claim_reward_btn') }}
                                                        </button>
                                                    </form>
                                                @else
                                                    <span class="orion-btn-grey-disabled">{{ __('projectorion::t_orion.anomalies.no_reward_available') }}</span>
                                                @endif
                                            </div>
                                        </div>

                                        {{-- Right Wave Target & Dispatch Fleet Button --}}
                                        <div class="orion-v13-track-wave">
                                            <div class="orion-v13-timer"
                                                 data-remaining="{{ $waveRem }}"
                                                 data-initial-remaining="{{ $waveRem }}"
                                                 data-reload-on-zero="{{ $inFlight ? '1' : '0' }}">{{ $formatDurationText($waveRem) }}</div>
                                            <div class="orion-v13-wave-visual">
                                                <span class="orion-v13-beam orion-v13-beam-left"></span>
                                                <img src="{{ asset('img/orion/wave_unknown_icon.png') }}"
                                                     alt="Wave"
                                                     class="orion-v13-wave-img">
                                            </div>
                                            <div class="orion-v13-wave-label">{{ __('projectorion::t_orion.anomalies.waves_col') }} {{ $anomaly->current_wave }}</div>
                                            <div class="orion-v13-wave-sub">({{ __('projectorion::t_orion.anomalies.waves_col') }}: {{ $anomaly->current_wave }} / {{ $anomaly->total_waves }})</div>

                                            <div class="orion-v13-wave-btn-slot">
                                                <a href="{{ $fleetUrl }}" class="orion-btn-green orion-btn-send-fleet">
                                                    {{ $hasFleetSent ? __('projectorion::t_orion.anomalies.reinforce_mission_btn') : __('projectorion::t_orion.anomalies.send_fleet_btn') }}
                                                </a>
                                            </div>
                                        </div>
                                    </div>

                                    {{-- Collapsible Drawer (17:15): Apercu des missions, Recompenses possibles, Briefing, Flottes, Vagues --}}
                                    <div id="orionWaveDetails-{{ $anomaly->id }}" class="orion-v13-drawer" style="display:none;">
                                        <div class="orion-v13-drawer-bar">{{ __('projectorion::t_orion.anomalies.title') }}</div>
                                        <table class="orion-v13-drawer-table">
                                            <thead>
                                                <tr>
                                                    <th>{{ __('projectorion::t_orion.anomalies.next_wave_col') }}</th>
                                                    <th>{{ __('projectorion::t_orion.anomalies.remove_col') }}</th>
                                                    <th>{{ __('projectorion::t_orion.anomalies.reward_costs_col') }}</th>
                                                    <th>{{ __('projectorion::t_orion.anomalies.appeared_col') }}</th>
                                                </tr>
                                            </thead>
                                            <tbody>
                                                <tr>
                                                    <td>
                                                        <span class="orion-v13-timer-inline"
                                                              data-remaining="{{ $waveRem }}"
                                                              data-initial-remaining="{{ $waveRem }}">{{ $formatDurationText($waveRem) }}</span>
                                                    </td>
                                                    <td>
                                                        <span class="orion-v13-timer-inline"
                                                              data-remaining="{{ $anomalyExpiresRem }}"
                                                              data-initial-remaining="{{ $anomalyExpiresRem }}">{{ $formatDurationText($anomalyExpiresRem) }}</span>
                                                        @if (!$inFlight)
                                                            <form method="POST" action="{{ route('projectorion.anomalies.abandon') }}" style="display:inline-block;margin-left:6px;">
                                                                @csrf
                                                                <input type="hidden" name="anomaly_id" value="{{ $anomaly->id }}">
                                                                <button type="submit" class="orion-v13-x-btn" title="Supprimer">&#10005;</button>
                                                            </form>
                                                        @endif
                                                    </td>
                                                    <td>
                                                        {{ number_format((int) $anomaly->claim_lithium_cost, 0, ',', '.') }}
                                                        <span class="orion-li-mini-icon"></span>
                                                    </td>
                                                    <td>{{ $anomaly->created_at?->format('d.m.Y H:i:s') }}</td>
                                                </tr>
                                            </tbody>
                                        </table>

                                        <div class="orion-v13-drawer-bar">{{ __('projectorion::t_orion.anomalies.possible_rewards_label') }}</div>
                                        <div class="orion-v13-rewards-strip">
                                            <span>&#8776;{{ number_format((int) ($rewards['metal'] ?? 0), 0, ',', '.') }} Métal</span>
                                            <span>&#8776;{{ number_format((int) ($rewards['crystal'] ?? 0), 0, ',', '.') }} Cristal</span>
                                            <span>&#8776;{{ number_format((int) ($rewards['deuterium'] ?? 0), 0, ',', '.') }} Deutérium</span>
                                            <span>&#9658; {{ $rewards['ships_range']['min'] ?? 1 }} – {{ $rewards['ships_range']['max'] ?? 5 }} Vaisseaux</span>
                                        </div>

                                        <div class="orion-v13-drawer-bar">{{ __('projectorion::t_orion.anomalies.mission_briefing_label') }}</div>
                                        <div class="orion-v13-briefing-box">
                                            {{ $archetypeTitle }} [{{ $anomaly->galaxy }}:{{ $anomaly->system }}:{{ $anomaly->position }}] —
                                            {{ $missionType === 'delivery'
                                                ? __('projectorion::t_orion.anomalies.delivery_cargo_hint')
                                                : __('projectorion::t_orion.mission_visit_anomaly_desc') }}
                                        </div>

                                        <div class="orion-v13-drawer-bar">{{ __('projectorion::t_orion.anomalies.mission_rewards_label') }}</div>
                                        <div class="orion-v13-empty-line">{{ __('projectorion::t_orion.anomalies.no_reward') }}</div>

                                        <div class="orion-v13-drawer-bar">{{ __('projectorion::t_orion.anomalies.fleets_label') }}</div>
                                        <div class="orion-v13-fleet-line">
                                            <span class="orion-v13-timer-inline" data-remaining="{{ $waveRem }}" data-initial-remaining="{{ $waveRem }}">{{ $formatDurationText($waveRem) }}</span>
                                            <span>Wave {{ $anomaly->current_wave }}</span>
                                            <span>{{ $npcTotalShips }} {{ __('projectorion::t_orion.anomalies.ships_col') }} &#9658; [{{ $anomaly->galaxy }}:{{ $anomaly->system }}:{{ $anomaly->position }}]</span>
                                            <button type="button" class="orion-btn-spy-small orion-spy-anomaly-btn" data-anomaly-id="{{ $anomaly->id }}">
                                                {{ __('projectorion::t_orion.anomalies.spy_anomaly_btn') }}
                                            </button>
                                        </div>
                                        <div id="orionSpyResult-{{ $anomaly->id }}" class="orion-spy-result" style="display: none;"></div>

                                        <div class="orion-v13-drawer-bar">{{ __('projectorion::t_orion.anomalies.incoming_wave_label') }}</div>
                                        <table class="orion-v13-drawer-table">
                                            <thead>
                                                <tr>
                                                    <th>{{ __('projectorion::t_orion.anomalies.arrival_col') }}</th>
                                                    <th>{{ __('projectorion::t_orion.anomalies.npc_col') }}</th>
                                                    <th>{{ __('projectorion::t_orion.anomalies.coords_col') }}</th>
                                                    <th>{{ __('projectorion::t_orion.anomalies.ships_col') }}</th>
                                                </tr>
                                            </thead>
                                            <tbody>
                                                <tr>
                                                    <td><span class="orion-v13-timer-inline" data-remaining="{{ $waveRem }}" data-initial-remaining="{{ $waveRem }}">{{ $formatDurationText($waveRem) }}</span></td>
                                                    <td>Wave {{ $anomaly->current_wave }}</td>
                                                    <td>[{{ $anomaly->galaxy }}:{{ $anomaly->system }}:{{ $anomaly->position }}]</td>
                                                    <td>{{ $npcTotalShips }}</td>
                                                </tr>
                                            </tbody>
                                        </table>

                                        @if (count($waves) > $anomaly->current_wave)
                                            <div class="orion-v13-drawer-bar">{{ __('projectorion::t_orion.anomalies.upcoming_waves_label') }}</div>
                                            <table class="orion-v13-drawer-table">
                                                <tbody>
                                                    @for ($wi = $anomaly->current_wave; $wi < count($waves); $wi++)
                                                        @php $upWave = $waves[$wi]; @endphp
                                                        <tr>
                                                            <td>Wave {{ $wi + 1 }}</td>
                                                            <td>[{{ $anomaly->galaxy }}:{{ $anomaly->system }}:{{ $anomaly->position }}]</td>
                                                            <td>{{ array_sum(array_map('intval', $upWave['npc_ships'] ?? [])) }} {{ __('projectorion::t_orion.anomalies.ships_col') }}</td>
                                                        </tr>
                                                    @endfor
                                                </tbody>
                                            </table>
                                        @endif
                                    </div>
                                </div>
                            @endforeach
                        </div>
                    @endif
                </div>
            </div>

            {{-- =====================================================================
                 TAB 2: PRODUCTION DE LITHIUM (08:57)
                 ===================================================================== --}}
            <div id="orionTabLithium" class="orion-tab-panel" data-panel="lithium" style="{{ $tab === 'lithium' ? '' : 'display:none;' }}">
                <div class="orion-v13-panel">
                    <div class="orion-v13-subheader">
                        <span class="orion-v13-subheader-spacer"></span>
                        <span class="orion-v13-subheader-title">{{ __('projectorion::t_orion.converter.title') }}</span>
                        <span class="orion-v13-subheader-spacer"></span>
                    </div>

                    <div class="orion-v13-lithium-strip">
                        <span class="orion-li-mini-icon"></span>
                        <span>{{ $lithiumBarLabel }}</span>
                    </div>

                    <p class="orion-v13-center-desc">
                        {{ __('projectorion::t_orion.converter.official_desc') }}
                    </p>

                    {{-- Current Planet Conversion Control Bar (6 columns matching 08:57) --}}
                    <form method="POST" action="{{ route('projectorion.converter.update') }}" class="orion-v13-conv-top-form">
                        @csrf
                        <input type="hidden" name="planet_id" value="{{ $currentPlanetId }}">
                        <table class="orion-v13-conv-controls-table">
                            <thead>
                                <tr>
                                    <th>{{ __('projectorion::t_orion.converter.select_resource') }}</th>
                                    <th>{{ __('projectorion::t_orion.converter.throttle') }}</th>
                                    <th>{{ __('projectorion::t_orion.converter.cost_per_hour') }}</th>
                                    <th>{{ __('projectorion::t_orion.converter.lithium_per_hour') }}</th>
                                    <th>{{ __('projectorion::t_orion.converter.duration_col') }}</th>
                                    <th>{{ __('projectorion::t_orion.converter.action') }}</th>
                                </tr>
                            </thead>
                            <tbody>
                                <tr>
                                    <td>
                                        <select name="conversion_resource" id="orionCurrentConvResource" class="orion-v13-select">
                                            @foreach ($supportedResources as $resKey => $ratio)
                                                @continue($resKey === 'food')
                                                <option value="{{ $resKey }}" data-ratio="{{ $ratio }}" {{ ($currentResource ?: 'deuterium') === $resKey ? 'selected' : '' }}>
                                                    {{ ucfirst($resKey === 'deuterium' ? 'Deutérium' : ($resKey === 'crystal' ? 'Cristal' : 'Métal')) }} ({{ $ratio }}:1)
                                                </option>
                                            @endforeach
                                        </select>
                                    </td>
                                    <td>
                                        <select name="conversion_rate_percent" id="orionCurrentConvWorkload" class="orion-v13-select-sm">
                                            @for ($pct = 100; $pct >= 10; $pct -= 10)
                                                <option value="{{ $pct }}" {{ ($currentPct ?: 100) === $pct ? 'selected' : '' }}>{{ $pct }}%</option>
                                            @endfor
                                        </select>
                                    </td>
                                    <td id="orionConvCostPerHour">
                                        @php
                                            $previewRatio = $supportedResources[$currentResource ?: 'deuterium'] ?? 1;
                                            $previewLi = (int) floor($currentMaxHourly * (($currentPct ?: 100) / 100));
                                            $previewCost = (int) ceil($previewLi * $previewRatio * max(0.5, 1.0 - $conversionDiscount));
                                        @endphp
                                        {{ number_format($previewCost, 0, ',', '.') }}
                                    </td>
                                    <td id="orionConvLiPerHour">{{ number_format($previewLi, 0, ',', '.') }}</td>
                                    <td class="orion-v13-green-txt">{{ __('projectorion::t_orion.converter.duration_infinite') }}</td>
                                    <td>
                                        @if ($currentIsActive)
                                            <button type="submit" name="conversion_resource" value="none" class="orion-btn-orange">
                                                {{ __('projectorion::t_orion.converter.stop_btn') }}
                                            </button>
                                        @else
                                            <button type="submit" class="orion-btn-green">
                                                {{ __('projectorion::t_orion.converter.start_btn') }}
                                            </button>
                                        @endif
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </form>

                    {{-- Collapsible Conversion Overview across all colonies (08:57) --}}
                    <div class="orion-v13-drawer-bar orion-v13-bar-collapsible">
                        <span>{{ __('projectorion::t_orion.converter.conversion_overview') }}</span>
                        <button type="button" class="orion-v13-caret-btn orion-toggle-details-btn" data-target="#orionConversionOverviewTable">&#9660;</button>
                    </div>

                    <div id="orionConversionOverviewTable">
                        <table class="orion-v13-overview-table">
                            <thead>
                                <tr>
                                    <th>{{ __('projectorion::t_orion.converter.planet') }}</th>
                                    <th>{{ __('projectorion::t_orion.converter.resource_col') }}</th>
                                    <th class="text-right">{{ __('projectorion::t_orion.converter.lithium_per_hour') }}</th>
                                    <th class="text-center">{{ __('projectorion::t_orion.converter.duration_col') }}</th>
                                    <th class="text-center">{{ __('projectorion::t_orion.converter.action') }}</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($conversionSummary['planet_rates'] as $pid => $row)
                                    @php
                                        /** @var \OGame\Services\PlanetService $p */
                                        $p = $row['planet'];
                                        $resLabel = $row['conversion_resource'] === 'deuterium' ? 'Deutérium' : ($row['conversion_resource'] === 'crystal' ? 'Cristal' : ($row['conversion_resource'] === 'metal' ? 'Métal' : '—'));
                                    @endphp
                                    <tr>
                                        <td>
                                            <span class="orion-v13-planet-dot"></span>
                                            {{ $p->getPlanetName() }}
                                            <span class="orion-v13-coord-txt">[{{ $p->getPlanetCoordinates()->asString() }}]</span>
                                        </td>
                                        <td class="orion-v13-green-txt">
                                            @if ($row['is_active'])
                                                {{ $resLabel }} - {{ $row['conversion_rate_percent'] }}%
                                            @else
                                                <span style="color:#64748b;">{{ __('projectorion::t_orion.converter.paused') }}</span>
                                            @endif
                                        </td>
                                        <td class="text-right">{{ number_format((int) $row['effective_hourly_lithium'], 0, ',', '.') }}</td>
                                        <td class="text-center orion-v13-green-txt">
                                            {{ $row['is_active'] ? __('projectorion::t_orion.converter.duration_infinite') : '—' }}
                                        </td>
                                        <td class="text-center">
                                            @if ($row['ias_level'] > 0)
                                                <form method="POST" action="{{ route('projectorion.converter.update') }}">
                                                    @csrf
                                                    <input type="hidden" name="planet_id" value="{{ $pid }}">
                                                    @if ($row['is_active'])
                                                        <input type="hidden" name="conversion_resource" value="none">
                                                        <input type="hidden" name="conversion_rate_percent" value="0">
                                                        <button type="submit" class="orion-btn-grey-sm">
                                                            {{ __('projectorion::t_orion.converter.stop_btn') }}
                                                        </button>
                                                    @else
                                                        <input type="hidden" name="conversion_resource" value="deuterium">
                                                        <input type="hidden" name="conversion_rate_percent" value="100">
                                                        <button type="submit" class="orion-btn-green-sm">
                                                            {{ __('projectorion::t_orion.converter.start_btn') }}
                                                        </button>
                                                    @endif
                                                </form>
                                            @else
                                                <span style="color:#64748b;font-size:10px;">SAI Lv.0</span>
                                            @endif
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                            <tfoot>
                                <tr>
                                    <td colspan="2" class="text-right"><strong>&#931; :</strong></td>
                                    <td class="text-right"><strong>{{ number_format((int) ($conversionSummary['hourly_lithium'] ?? 0), 0, ',', '.') }}</strong></td>
                                    <td colspan="2"></td>
                                </tr>
                            </tfoot>
                        </table>
                    </div>
                </div>
            </div>

            {{-- =====================================================================
                 TAB 3: SCANNER (06:22)
                 ===================================================================== --}}
            <div id="orionTabScanner" class="orion-tab-panel" data-panel="scanner" style="{{ $tab === 'scanner' ? '' : 'display:none;' }}">
                <div class="orion-v13-panel">
                    <div class="orion-v13-subheader">
                        <span class="orion-v13-info-i tooltip" title="{{ __('projectorion::t_orion.anomalies.scanner_subtitle') }}">i</span>
                        <span class="orion-v13-subheader-title">{{ __('projectorion::t_orion.anomalies.scan_title') }}</span>
                        <span class="orion-v13-subheader-spacer"></span>
                    </div>

                    <div class="orion-v13-lithium-strip">
                        <span class="orion-li-mini-icon"></span>
                        <span>{{ $lithiumBarLabel }}</span>
                    </div>

                    {{-- 6-Column Official Scanner Control Bar (06:22) --}}
                    <form method="POST" action="{{ route('projectorion.anomalies.scan') }}" class="orion-v13-scan-form">
                        @csrf
                        <input type="hidden" name="batch" value="1">
                        <input type="hidden" name="mode" value="random">
                        <input type="hidden" name="mission_type" value="any">

                        <div class="orion-v13-scan-bar-6">
                            <div class="scan-col">
                                <label for="orionScanLevelInput">
                                    {{ __('projectorion::t_orion.anomalies.scan_level') }}<br>
                                    <small>{{ __('projectorion::t_orion.anomalies.max_hint', ['max' => max(1, $maxIasLevel)]) }}</small>
                                </label>
                                <div class="orion-v13-stepper">
                                    <button type="button" id="orionScanLvlMinus" class="stepper-btn">&#9664;</button>
                                    <input type="number"
                                           id="orionScanLevelInput"
                                           name="level"
                                           min="1"
                                           max="{{ max(1, $maxIasLevel) }}"
                                           value="{{ max(1, $maxIasLevel) }}">
                                    <button type="button" id="orionScanLvlPlus" class="stepper-btn">&#9654;</button>
                                </div>
                            </div>

                            <div class="scan-col">
                                <label for="orionScanRangeSelect">{{ __('projectorion::t_orion.anomalies.range_label') }}</label>
                                <select id="orionScanRangeSelect" name="range_systems" class="orion-v13-select">
                                    @foreach ($scanRangeTiers as $tier)
                                        <option value="{{ $tier }}" {{ (int) $tier === 10 ? 'selected' : '' }}>
                                            {{ __('projectorion::t_orion.anomalies.range_' . $tier . '_sys') }}
                                        </option>
                                    @endforeach
                                </select>
                            </div>

                            <div class="scan-col">
                                <label>{{ __('projectorion::t_orion.anomalies.from_label') }}</label>
                                <div id="orionScanFromCoord" class="scan-coord-val">{{ $currentCoords->galaxy }}:{{ max(1, $currentCoords->system - 10) }}</div>
                            </div>

                            <div class="scan-col">
                                <label>{{ __('projectorion::t_orion.anomalies.to_label') }}</label>
                                <div id="orionScanToCoord" class="scan-coord-val">{{ $currentCoords->galaxy }}:{{ min(499, $currentCoords->system + 10) }}</div>
                            </div>

                            <div class="scan-col">
                                <label>{{ __('projectorion::t_orion.anomalies.scan_cost') }}</label>
                                <div class="scan-cost-val">
                                    <span id="orionScanCostVal">{{ number_format($scanCost, 0, ',', '.') }}</span>
                                    <span class="orion-li-mini-icon"></span>
                                </div>
                            </div>

                            <div class="scan-col scan-col-btn">
                                <button type="submit" class="orion-btn-scan-big" {{ !$hasUnlocked ? 'disabled' : '' }}>
                                    {{ __('projectorion::t_orion.anomalies.scan_button') }}
                                </button>
                            </div>
                        </div>
                    </form>

                    {{-- 2 Scanner Researches Row with green [+] Buttons (06:22) --}}
                    <div class="orion-v13-scanner-researches">
                        <div class="research-pill-box">
                            <form method="POST" action="{{ route('projectorion.controlcenter.upgrade') }}" style="display:inline-flex;">
                                @csrf
                                <input type="hidden" name="building_key" value="scanner_range_enhancer">
                                <button type="submit"
                                        class="orion-btn-plus-green tooltip"
                                        title="{{ $researchResultsItem ? ('Lv.' . $researchResultsItem['level'] . ' — M: ' . number_format((int) $researchResultsItem['cost']->metal->get(), 0, ',', '.') . ' C: ' . number_format((int) $researchResultsItem['cost']->crystal->get(), 0, ',', '.') . ' D: ' . number_format((int) $researchResultsItem['cost']->deuterium->get(), 0, ',', '.')) : '' }}"
                                        {{ ($researchResultsItem && (!$researchResultsItem['can_afford'] || $researchResultsItem['is_upgrading'] || $researchResultsItem['another_upgrading'])) ? 'disabled' : '' }}>+</button>
                            </form>
                            <span class="research-pill-label">{{ __('projectorion::t_orion.anomalies.max_results_label', ['count' => $maxScanResults]) }}</span>
                            <span class="orion-v13-info-i tooltip" title="{{ __('projectorion::t_orion.control_center.buildings.scanner_range_enhancer.description') }}">i</span>
                        </div>

                        <div class="research-pill-box">
                            <form method="POST" action="{{ route('projectorion.controlcenter.upgrade') }}" style="display:inline-flex;">
                                @csrf
                                <input type="hidden" name="building_key" value="tactical_coordination_hub">
                                <button type="submit"
                                        class="orion-btn-plus-green tooltip"
                                        title="{{ $researchLimitItem ? ('Lv.' . $researchLimitItem['level'] . ' — M: ' . number_format((int) $researchLimitItem['cost']->metal->get(), 0, ',', '.') . ' C: ' . number_format((int) $researchLimitItem['cost']->crystal->get(), 0, ',', '.') . ' D: ' . number_format((int) $researchLimitItem['cost']->deuterium->get(), 0, ',', '.')) : '' }}"
                                        {{ ($researchLimitItem && (!$researchLimitItem['can_afford'] || $researchLimitItem['is_upgrading'] || $researchLimitItem['another_upgrading'])) ? 'disabled' : '' }}>+</button>
                            </form>
                            <span class="research-pill-label">{{ __('projectorion::t_orion.anomalies.discovery_limit_label', ['active' => $activeCount, 'limit' => $discoveryLimit]) }}</span>
                            <span class="orion-v13-info-i tooltip" title="{{ __('projectorion::t_orion.control_center.buildings.tactical_coordination_hub.description') }}">i</span>
                        </div>
                    </div>

                    {{-- Scanned Anomalies List (06:22) --}}
                    <div class="orion-v13-drawer-bar orion-v13-bar-centered">
                        {{ __('projectorion::t_orion.anomalies.scanned_anomalies_title') }}
                    </div>

                    @if ($candidatesList->isEmpty())
                        <p class="orion-v13-center-desc">{{ __('projectorion::t_orion.anomalies.scanner_subtitle') }}</p>
                    @else
                        <div class="orion-v13-candidates-list">
                            @foreach ($candidatesList as $cand)
                                @php
                                    $isPvp = $cand->mode === OrionAnomaly::MODE_PVP;
                                    $rewards = $cand->rewards_payload ?? [];
                                    $missionType = (string) ($rewards['mission_type'] ?? 'combat');
                                    $stars = (int) ($rewards['stars'] ?? 2);
                                    $ttlSec = max(0, $cand->expires_at->timestamp - $nowEpoch);
                                    $distSystems = abs($cand->system - $currentCoords->system);
                                    $candTitle = __('projectorion::t_orion.anomalies.archetypes.' . $cand->mission_archetype);
                                @endphp
                                <div class="orion-v13-candidate-card {{ $isPvp ? 'is-pvp' : 'is-pve' }}">
                                    <div class="cand-card-header">
                                        <span class="cand-card-title">{{ $candTitle }}</span>
                                        <span class="orion-v13-stars">
                                            @for ($s = 1; $s <= min(5, $stars); $s++)
                                                <span class="on">★</span>
                                            @endfor
                                        </span>
                                        <span class="orion-v13-badge {{ $isPvp ? 'badge-pvp' : 'badge-pve' }}">{{ $isPvp ? 'PvP' : 'PvE' }}</span>
                                        <button type="button" class="orion-v13-caret-btn orion-toggle-details-btn" data-target="#orionCandBody-{{ $cand->id }}">&#9660;</button>
                                    </div>
                                    <div id="orionCandBody-{{ $cand->id }}" class="cand-card-body">
                                        <table class="orion-v13-cand-table">
                                            <thead>
                                                <tr>
                                                    <th>{{ __('projectorion::t_orion.control_center.level') }}</th>
                                                    <th>{{ __('projectorion::t_orion.anomalies.objective_col') }}</th>
                                                    <th>{{ __('projectorion::t_orion.anomalies.duration_col') }}</th>
                                                    <th>{{ __('projectorion::t_orion.anomalies.waves_col') }}</th>
                                                    <th>{{ __('projectorion::t_orion.anomalies.distance_col') }}</th>
                                                    <th>{{ __('projectorion::t_orion.anomalies.type_col') }}</th>
                                                    <th>{{ __('projectorion::t_orion.anomalies.reward_costs_col') }}</th>
                                                </tr>
                                            </thead>
                                            <tbody>
                                                <tr>
                                                    <td><strong>{{ $cand->level }}</strong></td>
                                                    <td><a href="{{ route('galaxy.index', ['galaxy' => $cand->galaxy, 'system' => $cand->system]) }}">[{{ $cand->galaxy }}:{{ $cand->system }}:{{ $cand->position }}]</a></td>
                                                    <td>{{ $formatDurationText($ttlSec) }}</td>
                                                    <td>{{ $cand->total_waves }}</td>
                                                    <td>{{ $distSystems }} Sys</td>
                                                    <td>
                                                        <span class="orion-v13-badge {{ $missionType === 'delivery' ? 'badge-delivery' : 'badge-combat' }}">
                                                            {{ $missionType === 'delivery' ? __('projectorion::t_orion.anomalies.mission_type_delivery') : __('projectorion::t_orion.anomalies.mission_type_combat') }}
                                                        </span>
                                                    </td>
                                                    <td>{{ number_format((int) $cand->claim_lithium_cost, 0, ',', '.') }} <span class="orion-li-mini-icon"></span></td>
                                                </tr>
                                            </tbody>
                                        </table>

                                        <div class="orion-v13-rewards-strip">
                                            <strong>{{ __('projectorion::t_orion.anomalies.possible_rewards_label') }}</strong>
                                            <span>&#8776;{{ number_format((int) ($rewards['metal'] ?? 0), 0, ',', '.') }} Métal</span>
                                            <span>&#8776;{{ number_format((int) ($rewards['crystal'] ?? 0), 0, ',', '.') }} Cristal</span>
                                            <span>&#8776;{{ number_format((int) ($rewards['deuterium'] ?? 0), 0, ',', '.') }} Deutérium</span>
                                            <span>{{ $rewards['ships_range']['min'] ?? 1 }} – {{ $rewards['ships_range']['max'] ?? 5 }} Vaisseaux</span>
                                        </div>

                                        <div class="cand-card-footer">
                                            <div class="cand-briefing">
                                                <div class="cand-briefing-title">{{ __('projectorion::t_orion.anomalies.mission_briefing_label') }}</div>
                                                <p>{{ $missionType === 'delivery' ? __('projectorion::t_orion.anomalies.delivery_cargo_hint') : __('projectorion::t_orion.mission_visit_anomaly_desc') }}</p>
                                            </div>
                                            <form method="POST" action="{{ route('projectorion.anomalies.research') }}">
                                                @csrf
                                                <input type="hidden" name="anomaly_id" value="{{ $cand->id }}">
                                                <button type="submit" class="orion-btn-green-wide">
                                                    {{ __('projectorion::t_orion.anomalies.research_btn') }}
                                                </button>
                                            </form>
                                        </div>
                                    </div>
                                </div>
                            @endforeach
                        </div>
                    @endif
                </div>
            </div>

            {{-- =====================================================================
                 TAB 4: CENTRE DE CONTROLE (13:44, 13:56..15:35)
                 ===================================================================== --}}
            <div id="orionTabControlCenter" class="orion-tab-panel" data-panel="controlcenter" style="{{ $tab === 'controlcenter' ? '' : 'display:none;' }}">
                <div id="controlcenter" class="orion-v13-panel">

                    {{-- Top Area (#orionCcDetailBanner): Sunset Banner (default) OR #technologydetails panel on tile click --}}
                    <div id="orionCcDetailBanner" class="orion-v13-cc-banner-wrap">
                        {{-- Default Sunset Radar Banner (13:44) --}}
                        <div id="orionCcDefaultHeader" class="orion-v13-cc-default-banner">
                            <div class="cc-banner-top">
                                <h2>{{ __('projectorion::t_orion.control_center.title') }} - {{ $currentPlanet->getPlanetName() }} -</h2>
                            </div>
                            <div class="cc-banner-desc">
                                <span>{{ __('projectorion::t_orion.control_center.banner_desc') }}</span>
                                <span class="orion-v13-info-i tooltip" title="{{ __('projectorion::t_orion.summary.sai_sum_hint', ['planets' => $planetCount]) }}">i</span>
                            </div>
                        </div>

                        {{-- Dynamic Building Detail View (#technologydetails match at 13:56..15:04) --}}
                        <div id="orionCcSelectedDetail" class="orion-v13-techdetails" style="display:none;">
                            <div class="td-left">
                                <div id="orionCcLargeSprite" class="orion-cc-sprite-large" data-col="0"></div>
                                <button type="button" id="orionCcTechtreeBtn" class="td-techtree-btn">
                                    {{ __('projectorion::t_orion.control_center.techtree_btn') }}
                                </button>
                            </div>
                            <div class="td-right">
                                <div class="td-title-row">
                                    <h3 id="orionCcDetailTitle"></h3>
                                    <span id="orionCcDetailLevel"></span>
                                    <button type="button" id="orionCcCloseDetail" class="td-close-btn">&#10005;</button>
                                </div>
                                <div class="td-meta-row">
                                    <span>{{ __('projectorion::t_orion.control_center.build_time_label') }}: <strong id="orionCcDetailDuration"></strong></span>
                                    <span id="orionCcDetailBonus"></span>
                                </div>
                                <div id="orionCcDetailLockWarning" class="td-lock-warning" style="display:none;"></div>
                                <div class="td-req-row">
                                    <div class="td-req-costs">
                                        <div class="td-req-heading" id="orionCcNextLvlHeading"></div>
                                        <div class="td-cost-icons">
                                            <span class="td-cost-item" id="orionCcCostMetalWrap"><span class="res-icon res-metal"></span><span id="orionCcCostMetal"></span></span>
                                            <span class="td-cost-item" id="orionCcCostCrystalWrap"><span class="res-icon res-crystal"></span><span id="orionCcCostCrystal"></span></span>
                                            <span class="td-cost-item" id="orionCcCostDeutWrap"><span class="res-icon res-deut"></span><span id="orionCcCostDeut"></span></span>
                                        </div>
                                    </div>
                                    <div class="td-action-wrap">
                                        <form method="POST" action="{{ route('projectorion.controlcenter.upgrade') }}" id="orionCcDetailForm">
                                            @csrf
                                            <input type="hidden" name="building_key" id="orionCcDetailKeyInput" value="">
                                            <button type="submit" id="orionCcDetailUpgradeBtn" class="td-upgrade-btn">
                                                {{ __('projectorion::t_orion.control_center.upgrade') }}
                                            </button>
                                        </form>
                                    </div>
                                </div>
                            </div>
                            <div class="td-bottom-desc">
                                <span class="td-q-badge">?</span>
                                <span id="orionCcDetailDesc"></span>
                            </div>
                        </div>
                    </div>

                    {{-- Collapsible Vue d'ensemble Table (15:35) --}}
                    <div class="orion-v13-drawer-bar orion-v13-bar-collapsible">
                        <span>{{ __('projectorion::t_orion.control_center.overview_title') }}</span>
                        <button type="button" class="orion-v13-caret-btn orion-toggle-details-btn" data-target="#orionCcOverviewDrawer">&#9660;</button>
                    </div>
                    <div id="orionCcOverviewDrawer" class="orion-v13-cc-overview-wrap">
                        <table class="orion-v13-overview-table">
                            <thead>
                                <tr>
                                    <th>{{ __('projectorion::t_orion.control_center.overview_title') }}</th>
                                    <th class="text-right">Total</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($ccBuildingsOnly as $ov)
                                    @php
                                        $pctStr = ($ov['bonus_type'] === 'cost_reduction' ? '-' : '+') . $ov['current_bonus_percent'] . '%';
                                        $rowLabel = match ($ov['key']) {
                                            'ship_reward_enhancer' => __('projectorion::t_orion.control_center.overview_rows.ships'),
                                            'lithium_efficiency_matrix' => __('projectorion::t_orion.control_center.overview_rows.lithium'),
                                            'metal_yield_booster' => __('projectorion::t_orion.control_center.overview_rows.metal'),
                                            'crystal_yield_booster' => __('projectorion::t_orion.control_center.overview_rows.crystal'),
                                            'lifeform_xp_amplifier' => __('projectorion::t_orion.control_center.overview_rows.lifeform_xp_artifacts'),
                                            'deuterium_yield_booster' => __('projectorion::t_orion.control_center.overview_rows.deuterium'),
                                            default => __('projectorion::t_orion.control_center.overview_rows.conversion_costs'),
                                        };
                                    @endphp
                                    <tr>
                                        <td>{{ $rowLabel }}</td>
                                        <td class="text-right"><strong>{{ $pctStr }}</strong></td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>

                    {{-- Hidden Techtree Drawer (toggled by "Arbre tech" inside detail panel) --}}
                    <div id="orionCcTechtreeDrawer" class="orion-cc-techtree-drawer" style="display:none;">
                        <table class="orion-v13-overview-table">
                            <thead>
                                <tr>
                                    <th>{{ __('projectorion::t_orion.control_center.level') }}</th>
                                    <th>Bonus</th>
                                    <th>Métal</th>
                                    <th>Cristal</th>
                                    <th>Deutérium</th>
                                </tr>
                            </thead>
                            <tbody id="orionCcTechtreeRows"></tbody>
                        </table>
                    </div>

                    {{-- 6 + 1 Square 100x100 Building Grid (13:44) --}}
                    <div class="orion-v13-drawer-bar orion-v13-bar-centered">
                        {{ __('projectorion::t_orion.control_center.buildings_section_title') }}
                    </div>

                    <div class="orion-v13-cc-grid-7">
                        @foreach ($ccBuildingsOnly as $b)
                            @php
                                $bTitle = __('projectorion::t_orion.control_center.buildings.' . $b['key'] . '.title');
                                $bDesc = __('projectorion::t_orion.control_center.buildings.' . $b['key'] . '.description');
                                $isUnlocked = (bool) $b['is_unlocked_by_level'];
                                $canUpgrade = $isUnlocked && $b['can_afford'] && !$b['is_max'] && !$b['is_upgrading'] && !$b['another_upgrading'];
                                $tileClass = $b['is_upgrading'] ? 'underConstruction' : ((!$isUnlocked || !$b['can_afford']) ? 'disabled' : 'on');
                                $metalInt = (int) $b['cost']->metal->get();
                                $crystalInt = (int) $b['cost']->crystal->get();
                                $deutInt = (int) $b['cost']->deuterium->get();
                            @endphp
                            <div class="orion-v13-cc-tile {{ $tileClass }} tooltip"
                                 title="{{ $bTitle }} ({{ __('projectorion::t_orion.control_center.unlocks_at_anomaly_level', ['level' => $b['unlock_anomaly_level']]) }})"
                                 data-key="{{ $b['key'] }}"
                                 data-col="{{ $b['sprite_col'] }}"
                                 data-title="{{ $bTitle }}"
                                 data-desc="{{ $bDesc }}"
                                 data-level="{{ $b['level'] }}"
                                 data-next-level="{{ $b['level'] + 1 }}"
                                 data-unlocked="{{ $isUnlocked ? '1' : '0' }}"
                                 data-unlock-msg="{{ __('projectorion::t_orion.control_center.unlocks_at_anomaly_level', ['level' => $b['unlock_anomaly_level']]) }}"
                                 data-can-afford="{{ $b['can_afford'] ? '1' : '0' }}"
                                 data-can-upgrade="{{ $canUpgrade ? '1' : '0' }}"
                                 data-duration="{{ $formatDurationText((int) $b['duration']) }}"
                                 data-bonus="{{ ($b['bonus_type'] === 'cost_reduction' ? '-' : '+') . $b['current_bonus_percent'] . '% -> ' . ($b['bonus_type'] === 'cost_reduction' ? '-' : '+') . $b['next_bonus_percent'] . '%' }}"
                                 data-metal-short="{{ $formatShortCost($metalInt) }}"
                                 data-crystal-short="{{ $formatShortCost($crystalInt) }}"
                                 data-deut-short="{{ $formatShortCost($deutInt) }}"
                                 data-techtree='@json($b['techtree_rows'])'>
                                <div class="orion-cc-sprite-medium {{ $tileClass }}" data-col="{{ $b['sprite_col'] }}"></div>
                                @if ($canUpgrade)
                                    <form method="POST" action="{{ route('projectorion.controlcenter.upgrade') }}" class="tile-quick-form" onclick="event.stopPropagation();">
                                        @csrf
                                        <input type="hidden" name="building_key" value="{{ $b['key'] }}">
                                        <button type="submit" class="tile-upgrade-arrow" title="{{ __('projectorion::t_orion.control_center.upgrade') }}">&#9650;</button>
                                    </form>
                                @elseif (!$isUnlocked)
                                    <span class="tile-lock-badge">&#128274; {{ $b['unlock_anomaly_level'] }}</span>
                                @endif
                                <span class="tile-level-badge">{{ $b['level'] }}</span>
                            </div>
                        @endforeach
                    </div>

                    {{-- Bottom Construction Queue Box (13:44) --}}
                    <div class="orion-v13-queue-box">
                        <div class="queue-box-head">{{ __('t_ingame.overview.buildings') }}</div>
                        <div class="queue-box-body">
                            @if ($upgradingBuilding !== null)
                                @php $ccRem = max(0, (int) $upgradingBuilding['upgrade_ends_at'] - $nowEpoch); @endphp
                                <div class="queue-active-row">
                                    <strong>{{ __('projectorion::t_orion.control_center.buildings.' . $upgradingBuilding['key'] . '.title') }} (Lv.{{ $upgradingBuilding['level'] + 1 }})</strong>
                                    <span class="orion-v13-timer-inline" data-remaining="{{ $ccRem }}" data-initial-remaining="{{ $ccRem }}" data-reload-on-zero="1">{{ $formatDurationText($ccRem) }}</span>
                                    <form method="POST" action="{{ route('projectorion.controlcenter.cancel') }}" style="display:inline-flex;">
                                        @csrf
                                        <input type="hidden" name="building_key" value="{{ $upgradingBuilding['key'] }}">
                                        <button type="submit" class="orion-btn-orange">{{ __('projectorion::t_orion.control_center.cancel') }}</button>
                                    </form>
                                </div>
                            @else
                                <span>{{ __('projectorion::t_orion.control_center.no_building_running') }}</span>
                            @endif
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
    </div>

    <script>
        (function ($) {
            function formatTime(sec) {
                if (sec <= 0) {
                    return '0s';
                }
                const d = Math.floor(sec / 86400);
                const h = Math.floor((sec % 86400) / 3600);
                const m = Math.floor((sec % 3600) / 60);
                const s = sec % 60;
                if (d > 0) {
                    return d + 'j ' + h + 'h ' + m + 'm';
                }
                if (h > 0) {
                    return h + 'h ' + m + 'm ' + s + 's';
                }
                if (m > 0) {
                    return m + 'm ' + s + 's';
                }
                return s + 's';
            }

            // Server-relative countdowns: NEVER trigger infinite reload loops when remaining == 0 on initial load!
            let reloadScheduled = false;
            setInterval(function () {
                document.querySelectorAll('[data-remaining]').forEach(function (el) {
                    const initial = parseInt(el.getAttribute('data-initial-remaining') || '0', 10);
                    let rem = parseInt(el.getAttribute('data-remaining') || '0', 10);
                    if (rem <= 0) {
                        el.textContent = '0s';
                        return;
                    }
                    rem = rem - 1;
                    el.setAttribute('data-remaining', String(rem));
                    el.textContent = formatTime(rem);

                    if (rem === 0 && initial > 0 && el.getAttribute('data-reload-on-zero') === '1' && !reloadScheduled) {
                        reloadScheduled = true;
                        setTimeout(function () {
                            window.location.reload();
                        }, 1200);
                    }
                });
            }, 1000);

            function switchOrionTab(target) {
                $('#tab-orion li').removeClass('active');
                $('#tab-orion a[data-orion-tab="' + target + '"]').parent('li').addClass('active');
                $('.orion-tab-panel').hide();
                $('.orion-tab-panel[data-panel="' + target + '"]').show();
            }

            $('#tab-orion a[data-orion-tab]').on('click', function (e) {
                e.preventDefault();
                const target = $(this).data('orion-tab');
                switchOrionTab(target);
                if (window.history && window.history.replaceState) {
                    window.history.replaceState(null, '', $(this).attr('href'));
                }
            });

            $('.orion-switch-tab-btn').on('click', function () {
                switchOrionTab($(this).data('target-tab'));
            });

            // Collapsible sections (Mission Wave Drawer, Conversion Overview, CC Overview)
            $('.orion-toggle-details-btn').on('click', function () {
                const targetSel = $(this).data('target');
                const $target = $(targetSel);
                if ($target.length) {
                    $target.toggle();
                    const open = $target.is(':visible');
                    $(this).html(open ? '&#9650;' : '&#9660;');
                }
            });

            // Scanner tab: level stepper, range bounds & live scan cost
            const $wrap = $('#orionWorkspace');
            const homeGal = parseInt($wrap.data('home-galaxy') || '1', 10);
            const homeSys = parseInt($wrap.data('home-system') || '1', 10);
            const maxIas = parseInt($wrap.data('max-ias') || '1', 10);
            const scanBase = parseInt($wrap.data('scan-base') || '50', 10);
            const scanPerLvl = parseInt($wrap.data('scan-per-lvl') || '25', 10);

            function refreshScannerEstimates() {
                const lvl = Math.max(1, Math.min(maxIas, parseInt($('#orionScanLevelInput').val() || '1', 10)));
                const rng = parseInt($('#orionScanRangeSelect').val() || '10', 10);
                $('#orionScanFromCoord').text(homeGal + ':' + Math.max(1, homeSys - rng));
                $('#orionScanToCoord').text(homeGal + ':' + Math.min(499, homeSys + rng));
                const estCost = scanBase + (scanPerLvl * lvl);
                $('#orionScanCostVal').text(estCost.toLocaleString('fr-FR'));
            }

            $('#orionScanLvlMinus').on('click', function () {
                const cur = parseInt($('#orionScanLevelInput').val() || '1', 10);
                $('#orionScanLevelInput').val(Math.max(1, cur - 1));
                refreshScannerEstimates();
            });
            $('#orionScanLvlPlus').on('click', function () {
                const cur = parseInt($('#orionScanLevelInput').val() || '1', 10);
                $('#orionScanLevelInput').val(Math.min(maxIas, cur + 1));
                refreshScannerEstimates();
            });
            $('#orionScanLevelInput, #orionScanRangeSelect').on('change input', refreshScannerEstimates);

            // Lithium Converter live preview
            function refreshLithiumPreview() {
                const maxH = parseFloat($wrap.data('max-hourly') || '0');
                const disc = Math.min(0.5, parseFloat($wrap.data('conv-discount') || '0'));
                const ratio = parseFloat($('#orionCurrentConvResource option:selected').data('ratio') || '1');
                const pct = parseFloat($('#orionCurrentConvWorkload').val() || '100');
                const outLi = Math.floor(maxH * (pct / 100.0));
                const costSrc = Math.ceil(outLi * ratio * Math.max(0.5, 1.0 - disc));
                $('#orionConvLiPerHour').text(outLi.toLocaleString('fr-FR'));
                $('#orionConvCostPerHour').text(costSrc.toLocaleString('fr-FR'));
            }
            $('#orionCurrentConvResource, #orionCurrentConvWorkload').on('change', refreshLithiumPreview);

            // Control Center tile selection -> official #technologydetails header panel
            $('.orion-v13-cc-tile').on('click', function () {
                const $t = $(this);
                $('#orionCcDefaultHeader').hide();
                $('#orionCcSelectedDetail').show();
                $('#orionCcLargeSprite').attr('data-col', $t.data('col'));
                $('#orionCcDetailTitle').text($t.data('title'));
                $('#orionCcDetailLevel').text('Niveau ' + $t.data('level'));
                $('#orionCcDetailDuration').text($t.data('duration'));
                $('#orionCcDetailBonus').text($t.data('bonus'));
                $('#orionCcNextLvlHeading').text('Nécessaire pour le niveau ' + $t.data('next-level') + ' :');
                $('#orionCcCostMetal').text($t.data('metal-short'));
                $('#orionCcCostCrystal').text($t.data('crystal-short'));
                $('#orionCcCostDeut').text($t.data('deut-short'));
                $('#orionCcDetailDesc').text($t.data('desc'));
                $('#orionCcDetailKeyInput').val($t.data('key'));

                const unlocked = String($t.data('unlocked')) === '1';
                const canUpgrade = String($t.data('can-upgrade')) === '1';
                if (!unlocked) {
                    $('#orionCcDetailLockWarning').text($t.data('unlock-msg')).show();
                } else {
                    $('#orionCcDetailLockWarning').hide();
                }
                $('#orionCcDetailUpgradeBtn').prop('disabled', !canUpgrade);

                const techRows = $t.data('techtree') || [];
                const $tbody = $('#orionCcTechtreeRows').empty();
                techRows.forEach(function (r) {
                    const tr = $('<tr></tr>');
                    tr.append($('<td></td>').text(r.level));
                    tr.append($('<td></td>').text(r.value_display));
                    tr.append($('<td></td>').text(Number(r.metal).toLocaleString()));
                    tr.append($('<td></td>').text(Number(r.crystal).toLocaleString()));
                    tr.append($('<td></td>').text(Number(r.deuterium).toLocaleString()));
                    $tbody.append(tr);
                });
            });

            $('#orionCcCloseDetail').on('click', function () {
                $('#orionCcSelectedDetail').hide();
                $('#orionCcTechtreeDrawer').hide();
                $('#orionCcDefaultHeader').show();
            });

            $('#orionCcTechtreeBtn').on('click', function () {
                $('#orionCcTechtreeDrawer').toggle();
            });

            // Spy button inside Mission Overview drawer
            const csrfTok = (typeof token !== 'undefined' ? token : $('meta[name="csrf-token"]').attr('content'));
            $('.orion-spy-anomaly-btn').on('click', function () {
                const anomalyId = $(this).data('anomaly-id');
                const $box = $('#orionSpyResult-' + anomalyId);
                $.post('{{ route('projectorion.anomalies.spy') }}', {
                    _token: csrfTok,
                    anomaly_id: anomalyId
                }).done(function (res) {
                    if (res.report) {
                        const r = res.report;
                        const unitsText = Object.entries(r.npc_ships || {}).map(function (kv) {
                            return kv[0].replace(/_/g, ' ') + ': ' + kv[1];
                        }).join(', ');
                        $box.text('Wave ' + r.current_wave + '/' + r.total_waves + ' (' + (r.mode || '').toUpperCase() + ') — ' + unitsText).show();
                    }
                }).fail(function (xhr) {
                    $box.text((xhr.responseJSON && xhr.responseJSON.message) ? xhr.responseJSON.message : 'Erreur').show();
                });
            });
        })(jQuery);
    </script>
@endsection
