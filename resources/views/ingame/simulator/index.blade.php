@extends('ingame.layouts.main')

@section('content')

    @if (session('status'))
        <div class="alert alert-success">
            {{ session('status') }}
        </div>
    @endif

    <div id="inhalt">
        <div class="contentbox ogx-box">
            <div class="header">
                <h2>{{ __('t_ingame.simulator.title') }}</h2>
            </div>
            <div class="content">
                <div id="simulatorWrapper">
                    @if ($targetCoordinates)
                        <div class="ogx-subbar">
                            <div class="simulator-target-info">
                                {{ __('t_ingame.simulator.target_planet') }}: <strong>[{{ $targetCoordinates }}]</strong>
                                @if ($targetPlayerName)
                                    ({{ $targetPlayerName }})
                                @endif
                            </div>
                        </div>
                    @endif

        <!-- GLOBAL ACTIONS TOOLBAR -->
        <div class="sim-global-actions">
            <button type="button" class="sim-btn-action sim-btn-swap" id="btnSwapSides" title="{{ __('t_ingame.simulator.swap') }}">
                <span>⇄</span> {{ __('t_ingame.simulator.swap') }}
            </button>
            <button type="button" class="sim-btn-action" id="btnDoubleAttacker" title="{{ __('t_ingame.simulator.double_attacker') }}">
                <span>2×</span> {{ __('t_ingame.simulator.double_attacker') }}
            </button>
            <button type="button" class="sim-btn-action" id="btnDoubleDefender" title="{{ __('t_ingame.simulator.double_defender') }}">
                <span>2×</span> {{ __('t_ingame.simulator.double_defender') }}
            </button>
            <button type="button" class="sim-btn-action sim-btn-danger" id="btnClearAll" title="{{ __('t_ingame.simulator.clear_all') }}">
                <span>&times;</span> {{ __('t_ingame.simulator.clear_all') }}
            </button>
        </div>

        <form id="simulatorForm">
            @csrf
            <div class="simulator-grid">
                <!-- ATTACKER COLUMN -->
                <div class="simulator-col simulator-col-attacker">
                    <div class="simulator-col-title">
                        <span>{{ __('t_ingame.simulator.attacker') }}</span>
                        <div style="display:flex; gap: 4px;">
                            <button type="button" class="sim-btn-xs" id="btnSelectAllAttacker">{{ __('t_ingame.simulator.all_ships') }}</button>
                            <button type="button" class="sim-btn-xs js-col-double" data-col="attacker">2×</button>
                            <button type="button" class="sim-btn-xs" id="btnResetAttacker">{{ __('t_ingame.simulator.reset') }}</button>
                        </div>
                    </div>

                    <div class="sim-section-header">
                        <span>{{ __('t_ingame.simulator.research') }}</span>
                    </div>
                    <div class="sim-tech-row">
                        <div class="sim-tech-item">
                            <label title="{{ __('t_ingame.simulator.weapon_tech') }}">{{ __('t_ingame.simulator.weapon_tech') }}</label>
                            <div class="sim-tech-input-wrap">
                                <input type="number" min="0" max="30" class="js-att-tech" data-tech="weapon_technology" name="attacker_tech[weapon_technology]" value="{{ $attackerTech['weapon_technology'] ?? 0 }}">
                            </div>
                            <div class="sim-tech-presets">
                                <button type="button" class="sim-tech-preset-btn js-set-tech" data-val="0">0</button>
                                <button type="button" class="sim-tech-preset-btn js-set-tech" data-val="10">10</button>
                                <button type="button" class="sim-tech-preset-btn js-set-tech" data-val="15">15</button>
                                <button type="button" class="sim-tech-preset-btn js-set-tech" data-val="20">20</button>
                            </div>
                        </div>
                        <div class="sim-tech-item">
                            <label title="{{ __('t_ingame.simulator.shield_tech') }}">{{ __('t_ingame.simulator.shield_tech') }}</label>
                            <div class="sim-tech-input-wrap">
                                <input type="number" min="0" max="30" class="js-att-tech" data-tech="shielding_technology" name="attacker_tech[shielding_technology]" value="{{ $attackerTech['shielding_technology'] ?? 0 }}">
                            </div>
                            <div class="sim-tech-presets">
                                <button type="button" class="sim-tech-preset-btn js-set-tech" data-val="0">0</button>
                                <button type="button" class="sim-tech-preset-btn js-set-tech" data-val="10">10</button>
                                <button type="button" class="sim-tech-preset-btn js-set-tech" data-val="15">15</button>
                                <button type="button" class="sim-tech-preset-btn js-set-tech" data-val="20">20</button>
                            </div>
                        </div>
                        <div class="sim-tech-item">
                            <label title="{{ __('t_ingame.simulator.armor_tech') }}">{{ __('t_ingame.simulator.armor_tech') }}</label>
                            <div class="sim-tech-input-wrap">
                                <input type="number" min="0" max="30" class="js-att-tech" data-tech="armor_technology" name="attacker_tech[armor_technology]" value="{{ $attackerTech['armor_technology'] ?? 0 }}">
                            </div>
                            <div class="sim-tech-presets">
                                <button type="button" class="sim-tech-preset-btn js-set-tech" data-val="0">0</button>
                                <button type="button" class="sim-tech-preset-btn js-set-tech" data-val="10">10</button>
                                <button type="button" class="sim-tech-preset-btn js-set-tech" data-val="15">15</button>
                                <button type="button" class="sim-tech-preset-btn js-set-tech" data-val="20">20</button>
                            </div>
                        </div>
                    </div>

                    <div class="sim-section-header">
                        <span>{{ __('t_ingame.simulator.ships') }}</span>
                    </div>
                    <div class="sim-unit-list">
                        @foreach ($shipObjects as $ship)
                            @php
                                $avail = $attackerShips[$ship->machine_name] ?? 0;
                            @endphp
                            <div class="sim-unit-item">
                                <div class="sim-unit-left">
                                    <div class="shipImage sim-unit-icon"><img class="tech{{ $ship->id }}" src="/img/icons/3e567d6f16d040326c7a0ea29a4f41.gif" width="28" height="28"></div>
                                    <span class="sim-unit-name js-set-avail" data-target="att_{{ $ship->machine_name }}" data-amount="{{ $avail }}">{{ $ship->title }}</span>
                                    <span class="sim-unit-available js-set-avail" data-target="att_{{ $ship->machine_name }}" data-amount="{{ $avail }}">({{ \OGame\Facades\AppUtil::formatNumber($avail) }})</span>
                                </div>
                                <div class="sim-unit-right">
                                    <div class="sim-quick-btns">
                                        @if ($avail > 0)
                                            <button type="button" class="sim-quick-btn btn-max js-quick-add" data-op="max" data-max="{{ $avail }}" title="{{ __('t_ingame.simulator.max') }}">M</button>
                                        @endif
                                        <button type="button" class="sim-quick-btn js-quick-add" data-op="add" data-amount="10">+10</button>
                                        <button type="button" class="sim-quick-btn js-quick-add" data-op="add" data-amount="100">+100</button>
                                        <button type="button" class="sim-quick-btn js-quick-add" data-op="add" data-amount="1000">+1k</button>
                                        <button type="button" class="sim-quick-btn js-quick-add" data-op="mul" data-amount="10">×10</button>
                                        <button type="button" class="sim-quick-btn btn-clear js-quick-add" data-op="set" data-amount="0" title="{{ __('t_ingame.simulator.empty') }}">0</button>
                                    </div>
                                    <input type="number" min="0" class="sim-unit-input js-attacker-ship" id="att_{{ $ship->machine_name }}" data-machine="{{ $ship->machine_name }}" name="attacker_ships[{{ $ship->machine_name }}]" value="0" data-available="{{ $avail }}">
                                </div>
                            </div>
                        @endforeach
                    </div>
                </div>

                <!-- DEFENDER COLUMN -->
                <div class="simulator-col simulator-col-defender">
                    <div class="simulator-col-title">
                        <span>{{ __('t_ingame.simulator.defender') }}</span>
                        <div style="display:flex; gap: 4px;">
                            <button type="button" class="sim-btn-xs js-col-double" data-col="defender">2×</button>
                            <button type="button" class="sim-btn-xs" id="btnResetDefender">{{ __('t_ingame.simulator.reset') }}</button>
                        </div>
                    </div>

                    <div class="sim-section-header">
                        <span>{{ __('t_ingame.simulator.resources') }} ({{ __('t_ingame.simulator.plunder') }})</span>
                    </div>
                    <div class="sim-resource-row">
                        <div class="sim-resource-item">
                            <label>{{ __('t_ingame.resource_settings.metal') }}</label>
                            <input type="number" min="0" id="res_metal" name="target_resources[metal]" value="{{ $targetResources['metal'] ?? 0 }}">
                        </div>
                        <div class="sim-resource-item">
                            <label>{{ __('t_ingame.resource_settings.crystal') }}</label>
                            <input type="number" min="0" id="res_crystal" name="target_resources[crystal]" value="{{ $targetResources['crystal'] ?? 0 }}">
                        </div>
                        <div class="sim-resource-item">
                            <label>{{ __('t_ingame.resource_settings.deuterium') }}</label>
                            <input type="number" min="0" id="res_deuterium" name="target_resources[deuterium]" value="{{ $targetResources['deuterium'] ?? 0 }}">
                        </div>
                    </div>

                    <div class="sim-section-header">
                        <span>{{ __('t_ingame.simulator.research') }}</span>
                    </div>
                    <div class="sim-tech-row">
                        <div class="sim-tech-item">
                            <label title="{{ __('t_ingame.simulator.weapon_tech') }}">{{ __('t_ingame.simulator.weapon_tech') }}</label>
                            <div class="sim-tech-input-wrap">
                                <input type="number" min="0" max="30" class="js-def-tech" data-tech="weapon_technology" name="defender_tech[weapon_technology]" value="{{ $defenderTech['weapon_technology'] ?? 0 }}">
                            </div>
                            <div class="sim-tech-presets">
                                <button type="button" class="sim-tech-preset-btn js-set-tech" data-val="0">0</button>
                                <button type="button" class="sim-tech-preset-btn js-set-tech" data-val="10">10</button>
                                <button type="button" class="sim-tech-preset-btn js-set-tech" data-val="15">15</button>
                                <button type="button" class="sim-tech-preset-btn js-set-tech" data-val="20">20</button>
                            </div>
                        </div>
                        <div class="sim-tech-item">
                            <label title="{{ __('t_ingame.simulator.shield_tech') }}">{{ __('t_ingame.simulator.shield_tech') }}</label>
                            <div class="sim-tech-input-wrap">
                                <input type="number" min="0" max="30" class="js-def-tech" data-tech="shielding_technology" name="defender_tech[shielding_technology]" value="{{ $defenderTech['shielding_technology'] ?? 0 }}">
                            </div>
                            <div class="sim-tech-presets">
                                <button type="button" class="sim-tech-preset-btn js-set-tech" data-val="0">0</button>
                                <button type="button" class="sim-tech-preset-btn js-set-tech" data-val="10">10</button>
                                <button type="button" class="sim-tech-preset-btn js-set-tech" data-val="15">15</button>
                                <button type="button" class="sim-tech-preset-btn js-set-tech" data-val="20">20</button>
                            </div>
                        </div>
                        <div class="sim-tech-item">
                            <label title="{{ __('t_ingame.simulator.armor_tech') }}">{{ __('t_ingame.simulator.armor_tech') }}</label>
                            <div class="sim-tech-input-wrap">
                                <input type="number" min="0" max="30" class="js-def-tech" data-tech="armor_technology" name="defender_tech[armor_technology]" value="{{ $defenderTech['armor_technology'] ?? 0 }}">
                            </div>
                            <div class="sim-tech-presets">
                                <button type="button" class="sim-tech-preset-btn js-set-tech" data-val="0">0</button>
                                <button type="button" class="sim-tech-preset-btn js-set-tech" data-val="10">10</button>
                                <button type="button" class="sim-tech-preset-btn js-set-tech" data-val="15">15</button>
                                <button type="button" class="sim-tech-preset-btn js-set-tech" data-val="20">20</button>
                            </div>
                        </div>
                    </div>

                    <div class="sim-section-header">
                        <span>{{ __('t_ingame.simulator.ships') }}</span>
                    </div>
                    <div class="sim-unit-list">
                        @foreach ($shipObjects as $ship)
                            @php
                                $defCount = $defenderShips[$ship->machine_name] ?? 0;
                            @endphp
                            <div class="sim-unit-item">
                                <div class="sim-unit-left">
                                    <div class="shipImage sim-unit-icon"><img class="tech{{ $ship->id }}" src="/img/icons/3e567d6f16d040326c7a0ea29a4f41.gif" width="28" height="28"></div>
                                    <span class="sim-unit-name">{{ $ship->title }}</span>
                                </div>
                                <div class="sim-unit-right">
                                    <div class="sim-quick-btns">
                                        <button type="button" class="sim-quick-btn js-quick-add" data-op="add" data-amount="10">+10</button>
                                        <button type="button" class="sim-quick-btn js-quick-add" data-op="add" data-amount="100">+100</button>
                                        <button type="button" class="sim-quick-btn js-quick-add" data-op="add" data-amount="1000">+1k</button>
                                        <button type="button" class="sim-quick-btn js-quick-add" data-op="mul" data-amount="10">×10</button>
                                        <button type="button" class="sim-quick-btn btn-clear js-quick-add" data-op="set" data-amount="0" title="{{ __('t_ingame.simulator.empty') }}">0</button>
                                    </div>
                                    <input type="number" min="0" class="sim-unit-input js-defender-ship" id="def_{{ $ship->machine_name }}" data-machine="{{ $ship->machine_name }}" name="defender_ships[{{ $ship->machine_name }}]" value="{{ $defCount }}">
                                </div>
                            </div>
                        @endforeach
                    </div>

                    <div class="sim-section-header">
                        <span>{{ __('t_ingame.simulator.defense') }}</span>
                    </div>
                    <div class="sim-unit-list">
                        @foreach ($defenseObjects as $defense)
                            @if (in_array($defense->machine_name, ['interplanetary_missile', 'anti_ballistic_missile']))
                                @continue
                            @endif
                            @php
                                $isShieldDome = in_array($defense->machine_name, ['small_shield_dome', 'large_shield_dome']);
                                $defAmount = $defenderDefense[$defense->machine_name] ?? 0;
                                if ($isShieldDome) {
                                    $defAmount = min(1, max(0, (int)$defAmount));
                                }
                            @endphp
                            <div class="sim-unit-item">
                                <div class="sim-unit-left">
                                    <div class="defense_image sim-unit-icon"><img class="defense{{ $defense->id }}" src="/img/icons/3e567d6f16d040326c7a0ea29a4f41.gif" width="28" height="28"></div>
                                    <span class="sim-unit-name">{{ $defense->title }}</span>
                                </div>
                                <div class="sim-unit-right">
                                    <div class="sim-quick-btns">
                                        @if ($isShieldDome)
                                            <button type="button" class="sim-quick-btn js-quick-add" data-op="set" data-amount="1">1</button>
                                            <button type="button" class="sim-quick-btn btn-clear js-quick-add" data-op="set" data-amount="0" title="{{ __('t_ingame.simulator.empty') }}">0</button>
                                        @else
                                            <button type="button" class="sim-quick-btn js-quick-add" data-op="add" data-amount="10">+10</button>
                                            <button type="button" class="sim-quick-btn js-quick-add" data-op="add" data-amount="100">+100</button>
                                            <button type="button" class="sim-quick-btn js-quick-add" data-op="add" data-amount="1000">+1k</button>
                                            <button type="button" class="sim-quick-btn js-quick-add" data-op="mul" data-amount="10">×10</button>
                                            <button type="button" class="sim-quick-btn btn-clear js-quick-add" data-op="set" data-amount="0" title="{{ __('t_ingame.simulator.empty') }}">0</button>
                                        @endif
                                    </div>
                                    <input type="number" min="0" @if($isShieldDome) max="1" @endif class="sim-unit-input js-defender-defense" id="def_{{ $defense->machine_name }}" data-machine="{{ $defense->machine_name }}" name="defender_defense[{{ $defense->machine_name }}]" value="{{ $defAmount }}">
                                </div>
                            </div>
                        @endforeach
                    </div>
                </div>
            </div>

            <!-- CONTROLS -->
            <div class="simulator-controls">
                <label style="color:#a0a0a0;">
                    {{ __('t_ingame.simulator.iterations') }}:
                    <select name="iterations" style="background:#0d1013; color:#fff; border:1px solid #333d47; padding:3px 6px;">
                        <option value="1">1</option>
                        <option value="5">5</option>
                        <option value="10" selected>10</option>
                        <option value="25">25</option>
                        <option value="50">50</option>
                    </select>
                </label>
                <button type="submit" class="sim-btn-run" id="btnRunSimulation">
                    <span class="btn-text">{{ __('t_ingame.simulator.run_simulation') }}</span>
                </button>
            </div>
        </form>

        <!-- RESULTS PANEL -->
        <div id="simResultsPanel" style="display: none;">
            <div class="sim-outcome-bar">
                <div class="sim-bar-win" id="barWin" style="width: 0%;">0%</div>
                <div class="sim-bar-draw" id="barDraw" style="width: 0%;">0%</div>
                <div class="sim-bar-loss" id="barLoss" style="width: 0%;">0%</div>
            </div>

            <div class="sim-results-grid">
                <!-- Card: Outcome & Rounds -->
                <div class="sim-result-card">
                    <div class="sim-card-title">{{ __('t_ingame.simulator.results') }}</div>
                    <div class="sim-stat-row">
                        <span>{{ __('t_ingame.simulator.win_rate') }}:</span>
                        <span class="val" id="resWinRate">0%</span>
                    </div>
                    <div class="sim-stat-row">
                        <span>{{ __('t_ingame.simulator.draw_rate') }}:</span>
                        <span class="val" id="resDrawRate">0%</span>
                    </div>
                    <div class="sim-stat-row">
                        <span>{{ __('t_ingame.simulator.loss_rate') }}:</span>
                        <span class="val" id="resLossRate">0%</span>
                    </div>
                    <div class="sim-stat-row">
                        <span>{{ __('t_ingame.simulator.avg_rounds') }}:</span>
                        <span class="val" id="resAvgRounds">0</span>
                    </div>
                </div>

                <!-- Card: Attacker Losses -->
                <div class="sim-result-card">
                    <div class="sim-card-title">{{ __('t_ingame.simulator.attacker') }} {{ __('t_ingame.simulator.losses') }}</div>
                    <div class="sim-stat-row">
                        <span>{{ __('t_ingame.resource_settings.metal') }}:</span>
                        <span class="val" id="resAttMetal">0</span>
                    </div>
                    <div class="sim-stat-row">
                        <span>{{ __('t_ingame.resource_settings.crystal') }}:</span>
                        <span class="val" id="resAttCrystal">0</span>
                    </div>
                    <div class="sim-stat-row">
                        <span>{{ __('t_ingame.resource_settings.deuterium') }}:</span>
                        <span class="val" id="resAttDeut">0</span>
                    </div>
                    <div class="sim-stat-row" style="border-top: 1px solid #242a31; padding-top: 2px;">
                        <span>Total:</span>
                        <span class="val" id="resAttTotal">0</span>
                    </div>
                </div>

                <!-- Card: Defender Losses -->
                <div class="sim-result-card">
                    <div class="sim-card-title">{{ __('t_ingame.simulator.defender') }} {{ __('t_ingame.simulator.losses') }}</div>
                    <div class="sim-stat-row">
                        <span>{{ __('t_ingame.resource_settings.metal') }}:</span>
                        <span class="val" id="resDefMetal">0</span>
                    </div>
                    <div class="sim-stat-row">
                        <span>{{ __('t_ingame.resource_settings.crystal') }}:</span>
                        <span class="val" id="resDefCrystal">0</span>
                    </div>
                    <div class="sim-stat-row">
                        <span>{{ __('t_ingame.resource_settings.deuterium') }}:</span>
                        <span class="val" id="resDefDeut">0</span>
                    </div>
                    <div class="sim-stat-row" style="border-top: 1px solid #242a31; padding-top: 2px;">
                        <span>Total:</span>
                        <span class="val" id="resDefTotal">0</span>
                    </div>
                </div>

                <!-- Card: Debris Field -->
                <div class="sim-result-card">
                    <div class="sim-card-title">{{ __('t_ingame.simulator.debris') }}</div>
                    <div class="sim-stat-row">
                        <span>{{ __('t_ingame.resource_settings.metal') }}:</span>
                        <span class="val" id="resDebrisMetal">0</span>
                    </div>
                    <div class="sim-stat-row">
                        <span>{{ __('t_ingame.resource_settings.crystal') }}:</span>
                        <span class="val" id="resDebrisCrystal">0</span>
                    </div>
                    <div class="sim-stat-row">
                        <span>Total:</span>
                        <span class="val" id="resDebrisTotal">0</span>
                    </div>
                    <div class="sim-stat-row" style="border-top: 1px solid #242a31; padding-top: 2px;">
                        <span>{{ __('t_ingame.simulator.recyclers_needed') }}:</span>
                        <span class="val" id="resRecyclers">0</span>
                    </div>
                    <div class="sim-stat-row">
                        <span>{{ __('t_ingame.simulator.reapers_needed') }}:</span>
                        <span class="val" id="resReapers">0</span>
                    </div>
                </div>

                <!-- Card: Plunder -->
                <div class="sim-result-card">
                    <div class="sim-card-title">{{ __('t_ingame.simulator.plunder') }}</div>
                    <div class="sim-stat-row">
                        <span>{{ __('t_ingame.resource_settings.metal') }}:</span>
                        <span class="val" id="resPlunderMetal">0</span>
                    </div>
                    <div class="sim-stat-row">
                        <span>{{ __('t_ingame.resource_settings.crystal') }}:</span>
                        <span class="val" id="resPlunderCrystal">0</span>
                    </div>
                    <div class="sim-stat-row">
                        <span>{{ __('t_ingame.resource_settings.deuterium') }}:</span>
                        <span class="val" id="resPlunderDeut">0</span>
                    </div>
                    <div class="sim-stat-row" style="border-top: 1px solid #242a31; padding-top: 2px;">
                        <span>Total:</span>
                        <span class="val" id="resPlunderTotal">0</span>
                    </div>
                </div>

                <!-- Card: Net Profit -->
                <div class="sim-result-card">
                    <div class="sim-card-title">{{ __('t_ingame.simulator.net_profit') }}</div>
                    <div class="sim-stat-row">
                        <span>{{ __('t_ingame.resource_settings.metal') }}:</span>
                        <span class="val" id="resProfitMetal">0</span>
                    </div>
                    <div class="sim-stat-row">
                        <span>{{ __('t_ingame.resource_settings.crystal') }}:</span>
                        <span class="val" id="resProfitCrystal">0</span>
                    </div>
                    <div class="sim-stat-row">
                        <span>{{ __('t_ingame.resource_settings.deuterium') }}:</span>
                        <span class="val" id="resProfitDeut">0</span>
                    </div>
                    <div class="sim-stat-row" style="border-top: 1px solid #242a31; padding-top: 2px;">
                        <span>Total:</span>
                        <span class="val" id="resProfitTotal">0</span>
                    </div>
                </div>
            </div>
        </div>
                </div>
            </div>
            <div class="footer"></div>
        </div>
    </div>

    <script type="text/javascript">
        $(document).ready(function() {
            var simulateUrl = "{{ route('simulator.simulate') }}";

            function formatNumber(num) {
                return num.toString().replace(/\B(?=(\d{3})+(?!\d))/g, ".");
            }

            // Click available amount or name to set input
            $(document).on('click', '.js-set-avail', function() {
                var targetId = $(this).data('target');
                var amount = $(this).data('amount');
                $('#' + targetId).val(amount);
            });

            // Quick add / multiply / set operations
            $(document).on('click', '.js-quick-add', function() {
                var $btn = $(this);
                var $wrap = $btn.closest('.sim-unit-right');
                var $input = $wrap.find('.sim-unit-input');
                var op = $btn.data('op');
                var curVal = parseInt($input.val(), 10) || 0;

                if (op === 'max') {
                    var maxVal = parseInt($btn.data('max'), 10) || 0;
                    $input.val(maxVal);
                } else if (op === 'add') {
                    var addVal = parseInt($btn.data('amount'), 10) || 0;
                    var newVal = curVal + addVal;
                    var maxAttr = $input.attr('max');
                    if (maxAttr !== undefined && maxAttr !== false) {
                        newVal = Math.min(newVal, parseInt(maxAttr, 10));
                    }
                    $input.val(newVal);
                } else if (op === 'mul') {
                    var mulVal = parseInt($btn.data('amount'), 10) || 1;
                    var newVal = curVal > 0 ? curVal * mulVal : mulVal;
                    var maxAttr = $input.attr('max');
                    if (maxAttr !== undefined && maxAttr !== false) {
                        newVal = Math.min(newVal, parseInt(maxAttr, 10));
                    }
                    $input.val(newVal);
                } else if (op === 'set') {
                    var setVal = parseInt($btn.data('amount'), 10) || 0;
                    var maxAttr = $input.attr('max');
                    if (maxAttr !== undefined && maxAttr !== false) {
                        setVal = Math.min(setVal, parseInt(maxAttr, 10));
                    }
                    $input.val(setVal);
                }
            });

            // Restrict input values respecting max and min
            $(document).on('input change', '.sim-unit-input', function() {
                var maxAttr = $(this).attr('max');
                var val = parseInt($(this).val(), 10) || 0;
                if (maxAttr !== undefined && maxAttr !== false) {
                    var max = parseInt(maxAttr, 10);
                    if (val > max) $(this).val(max);
                }
                if (val < 0) $(this).val(0);
            });

            // Technology presets
            $(document).on('click', '.js-set-tech', function() {
                var val = $(this).data('val');
                $(this).closest('.sim-tech-item').find('input').val(val);
            });

            // Select all attacker ships
            $('#btnSelectAllAttacker').on('click', function() {
                $('.js-attacker-ship').each(function() {
                    var avail = $(this).data('available') || 0;
                    $(this).val(avail);
                });
            });

            // Reset attacker ships
            $('#btnResetAttacker').on('click', function() {
                $('.js-attacker-ship').val(0);
            });

            // Reset defender ships and defenses
            $('#btnResetDefender').on('click', function() {
                $('.js-defender-ship').val(0);
                $('.js-defender-defense').val(0);
            });

            function doubleInput($el) {
                var v = parseInt($el.val(), 10) || 0;
                if (v > 0) {
                    var newV = v * 2;
                    var maxAttr = $el.attr('max');
                    if (maxAttr !== undefined && maxAttr !== false) {
                        newV = Math.min(newV, parseInt(maxAttr, 10));
                    }
                    $el.val(newV);
                }
            }

            // Double column fleet (x2)
            $('.js-col-double').on('click', function() {
                var col = $(this).data('col');
                if (col === 'attacker') {
                    $('.js-attacker-ship').each(function() {
                        doubleInput($(this));
                    });
                } else if (col === 'defender') {
                    $('.js-defender-ship, .js-defender-defense').each(function() {
                        doubleInput($(this));
                    });
                }
            });

            // Double attacker fleet from global toolbar
            $('#btnDoubleAttacker').on('click', function() {
                $('.js-attacker-ship').each(function() {
                    doubleInput($(this));
                });
            });

            // Double defender fleet from global toolbar
            $('#btnDoubleDefender').on('click', function() {
                $('.js-defender-ship, .js-defender-defense').each(function() {
                    doubleInput($(this));
                });
            });

            // Clear all inputs
            $('#btnClearAll').on('click', function() {
                $('.js-attacker-ship, .js-defender-ship, .js-defender-defense').val(0);
                $('#res_metal, #res_crystal, #res_deuterium').val(0);
            });

            // Swap Attacker & Defender (techs and matching ships)
            $('#btnSwapSides').on('click', function() {
                // Swap research techs
                ['weapon_technology', 'shielding_technology', 'armor_technology'].forEach(function(techKey) {
                    var $attInput = $('.js-att-tech[data-tech="' + techKey + '"]');
                    var $defInput = $('.js-def-tech[data-tech="' + techKey + '"]');
                    var tmp = $attInput.val();
                    $attInput.val($defInput.val());
                    $defInput.val(tmp);
                });

                // Swap ships
                $('.js-attacker-ship').each(function() {
                    var machine = $(this).data('machine');
                    var $defInput = $('#def_' + machine);
                    if ($defInput.length) {
                        var tmp = $(this).val();
                        $(this).val($defInput.val());
                        $defInput.val(tmp);
                    }
                });
            });

            // Form Submit AJAX
            $('#simulatorForm').on('submit', function(e) {
                e.preventDefault();

                var $btn = $('#btnRunSimulation');
                var $btnText = $btn.find('.btn-text');
                var originalText = $btnText.text();

                $btn.prop('disabled', true);
                $btnText.html('<span class="sim-spinner"></span> {{ __('t_ingame.simulator.simulating') }}');

                var formData = $(this).serialize();

                $.ajax({
                    url: simulateUrl,
                    type: 'POST',
                    data: formData,
                    dataType: 'json',
                    success: function(response) {
                        $btn.prop('disabled', false);
                        $btnText.text(originalText);

                        if (response.success && response.data) {
                            renderResults(response.data);
                        } else {
                            alert(response.message || '{{ __('t_ingame.simulator.error') }}');
                        }
                    },
                    error: function(xhr) {
                        $btn.prop('disabled', false);
                        $btnText.text(originalText);
                        var msg = '{{ __('t_ingame.simulator.error') }}';
                        if (xhr.responseJSON && xhr.responseJSON.message) {
                            msg = xhr.responseJSON.message;
                        }
                        alert(msg);
                    }
                });
            });

            function renderResults(data) {
                $('#simResultsPanel').fadeIn();

                // Outcome bar
                $('#barWin').css('width', data.win_rate + '%').text(data.win_rate + '% ' + '{{ __('t_ingame.simulator.win_rate') }}');
                $('#barDraw').css('width', data.draw_rate + '%').text(data.draw_rate + '% ' + '{{ __('t_ingame.simulator.draw_rate') }}');
                $('#barLoss').css('width', data.loss_rate + '%').text(data.loss_rate + '% ' + '{{ __('t_ingame.simulator.loss_rate') }}');

                $('#resWinRate').text(data.win_rate + '%');
                $('#resDrawRate').text(data.draw_rate + '%');
                $('#resLossRate').text(data.loss_rate + '%');
                $('#resAvgRounds').text(data.avg_rounds);

                // Attacker losses
                $('#resAttMetal').text(formatNumber(data.attacker_losses.metal));
                $('#resAttCrystal').text(formatNumber(data.attacker_losses.crystal));
                $('#resAttDeut').text(formatNumber(data.attacker_losses.deuterium));
                $('#resAttTotal').text(formatNumber(data.attacker_losses.total));

                // Defender losses
                $('#resDefMetal').text(formatNumber(data.defender_losses.metal));
                $('#resDefCrystal').text(formatNumber(data.defender_losses.crystal));
                $('#resDefDeut').text(formatNumber(data.defender_losses.deuterium));
                $('#resDefTotal').text(formatNumber(data.defender_losses.total));

                // Debris
                $('#resDebrisMetal').text(formatNumber(data.debris.metal));
                $('#resDebrisCrystal').text(formatNumber(data.debris.crystal));
                $('#resDebrisTotal').text(formatNumber(data.debris.total));
                $('#resRecyclers').text(formatNumber(data.debris.recyclers_needed));
                $('#resReapers').text(formatNumber(data.debris.reapers_needed));

                // Plunder
                $('#resPlunderMetal').text(formatNumber(data.plunder.metal));
                $('#resPlunderCrystal').text(formatNumber(data.plunder.crystal));
                $('#resPlunderDeut').text(formatNumber(data.plunder.deuterium));
                $('#resPlunderTotal').text(formatNumber(data.plunder.total));

                // Net Profit
                renderProfitValue('#resProfitMetal', data.net_profit.metal);
                renderProfitValue('#resProfitCrystal', data.net_profit.crystal);
                renderProfitValue('#resProfitDeut', data.net_profit.deuterium);
                renderProfitValue('#resProfitTotal', data.net_profit.total);
            }

            function renderProfitValue(selector, val) {
                var $el = $(selector);
                $el.removeClass('val-positive val-negative');
                if (val > 0) {
                    $el.addClass('val-positive').text('+' + formatNumber(val));
                } else if (val < 0) {
                    $el.addClass('val-negative').text(formatNumber(val));
                } else {
                    $el.text('0');
                }
            }
        });
    </script>

@endsection
