@extends('ingame.layouts.main')

@section('content')
    <div id="inhalt">
        <div id="planet" class="shortHeader">
            <h2>{{ __('shiparchitect::t_ship_architect.designer_title') }}</h2>
        </div>
        <div id="shipdesignerpage" class="contentbox ogx-box">
            <div class="header">
                <div class="c-left"></div>
                <div class="c-right"></div>
                <h3>{{ __('shiparchitect::t_ship_architect.designer_title') }}</h3>
            </div>
            <div class="content">
                <div class="ogx-subbar">
                    <span>Budget: <strong style="color: #ffd700;">{{ $budget }} pts</strong> (Nv. {{ $architectLevel }})</span>
                    <div class="ogx-tabs">
                        <a href="{{ route('shiparchitect.index') }}" class="ogx-tab">&larr; {{ __('shiparchitect::t_ship_architect.title') }}</a>
                    </div>
                </div>

            @if(session('error'))
                <div style="background: rgba(160, 48, 48, 0.3); border: 1px solid #ad3d3d; color: #f28b8b; padding: 10px; border-radius: 3px; margin-bottom: 15px;">
                    {{ session('error') }}
                </div>
            @endif

            <form id="shipDesignerForm" action="{{ route('shiparchitect.save') }}" method="POST">
                @csrf
                @if($blueprint)
                    <input type="hidden" name="blueprint_id" value="{{ $blueprint->id }}">
                @endif

                <div style="display: grid; grid-template-columns: minmax(0, 1.4fr) minmax(195px, 1fr); gap: 12px;">
                    <!-- Left: Configuration Columns -->
                    <div>
                        <!-- 0. Prototype Name -->
                        <div style="margin-bottom: 20px;">
                            <label style="display: block; font-size: 13px; font-weight: bold; color: #9bb7d4; margin-bottom: 6px;">
                                {{ __('shiparchitect::t_ship_architect.blueprint_name') }}
                            </label>
                            <input type="text" name="name" value="{{ old('name', $blueprint->name ?? 'Prototype Nemesis-X') }}" required maxlength="100" style="width: 100%; background: #0a131e; border: 1px solid #233e56; color: #e5b955; padding: 8px 12px; border-radius: 3px; font-size: 14px; font-weight: bold;">
                        </div>

                        <!-- 1. Chassis Selection -->
                        <div style="margin-bottom: 25px;">
                            <h3 style="color: #6f9fc8; font-size: 14px; border-bottom: 1px solid #1f3448; padding-bottom: 4px; margin-bottom: 10px;">
                                {{ __('shiparchitect::t_ship_architect.chassis_selection') }}
                            </h3>
                            <div style="display: grid; grid-template-columns: repeat(auto-fill, minmax(180px, 1fr)); gap: 10px;">
                                @foreach($chassisList as $cKey => $cVal)
                                    <label style="display: block; background: rgba(8, 16, 26, 0.8); border: 1px solid #1c334a; border-radius: 4px; padding: 10px; cursor: pointer; position: relative;">
                                        <input type="radio" name="base_chassis" value="{{ $cKey }}" {{ old('base_chassis', $blueprint->base_chassis ?? 'light') === $cKey ? 'checked' : '' }} onchange="calculateLiveStats()" style="margin-right: 6px;">
                                        <strong style="color: #a4c7e8; font-size: 12px;">{{ $cVal['name'] }}</strong>
                                        <p style="font-size: 11px; color: #61798f; margin: 4px 0 6px 0; line-height: 1.3;">{{ $cVal['description'] }}</p>
                                        <div style="font-size: 10px; color: #e5b955;">Coût base: M:{{ number_format($cVal['base_cost']['metal']) }} | C:{{ number_format($cVal['base_cost']['crystal']) }} | D:{{ number_format($cVal['base_cost']['deuterium']) }}</div>
                                    </label>
                                @endforeach
                            </div>
                        </div>

                        <!-- 2. Modular Technologies -->
                        <div style="margin-bottom: 25px;">
                            <h3 style="color: #6f9fc8; font-size: 14px; border-bottom: 1px solid #1f3448; padding-bottom: 4px; margin-bottom: 10px;">
                                {{ __('shiparchitect::t_ship_architect.modules_configuration') }}
                            </h3>
                            <div style="display: grid; grid-template-columns: repeat(2, 1fr); gap: 15px;">
                                <!-- Hull Module -->
                                <div style="background: rgba(8, 16, 26, 0.6); padding: 10px; border-radius: 4px; border: 1px solid #1a2c3d;">
                                    <label style="display: block; font-size: 12px; font-weight: bold; color: #9bb7d4; margin-bottom: 6px;">
                                        {{ __('shiparchitect::t_ship_architect.hull_module') }}
                                    </label>
                                    <select name="hull_module" onchange="calculateLiveStats()" style="width: 100%; background: #0a131e; border: 1px solid #233e56; color: #a4c7e8; padding: 6px; border-radius: 3px; font-size: 12px;">
                                        @foreach($modulesList['hull'] as $mKey => $mVal)
                                            <option value="{{ $mKey }}" {{ old('hull_module', $blueprint->hull_module ?? 'standard') === $mKey ? 'selected' : '' }}>
                                                {{ $mVal['name'] }} ({{ $mVal['engineering_cost'] }} pts)
                                            </option>
                                        @endforeach
                                    </select>
                                </div>

                                <!-- Weapon Module -->
                                <div style="background: rgba(8, 16, 26, 0.6); padding: 10px; border-radius: 4px; border: 1px solid #1a2c3d;">
                                    <label style="display: block; font-size: 12px; font-weight: bold; color: #9bb7d4; margin-bottom: 6px;">
                                        {{ __('shiparchitect::t_ship_architect.weapon_module') }}
                                    </label>
                                    <select name="weapon_module" onchange="calculateLiveStats()" style="width: 100%; background: #0a131e; border: 1px solid #233e56; color: #a4c7e8; padding: 6px; border-radius: 3px; font-size: 12px;">
                                        @foreach($modulesList['weapon'] as $mKey => $mVal)
                                            <option value="{{ $mKey }}" {{ old('weapon_module', $blueprint->weapon_module ?? 'laser') === $mKey ? 'selected' : '' }}>
                                                {{ $mVal['name'] }} ({{ $mVal['engineering_cost'] }} pts)
                                            </option>
                                        @endforeach
                                    </select>
                                </div>

                                <!-- Engine Module -->
                                <div style="background: rgba(8, 16, 26, 0.6); padding: 10px; border-radius: 4px; border: 1px solid #1a2c3d;">
                                    <label style="display: block; font-size: 12px; font-weight: bold; color: #9bb7d4; margin-bottom: 6px;">
                                        {{ __('shiparchitect::t_ship_architect.engine_module') }}
                                    </label>
                                    <select name="engine_module" onchange="calculateLiveStats()" style="width: 100%; background: #0a131e; border: 1px solid #233e56; color: #a4c7e8; padding: 6px; border-radius: 3px; font-size: 12px;">
                                        @foreach($modulesList['engine'] as $mKey => $mVal)
                                            <option value="{{ $mKey }}" {{ old('engine_module', $blueprint->engine_module ?? 'combustion') === $mKey ? 'selected' : '' }}>
                                                {{ $mVal['name'] }} ({{ $mVal['engineering_cost'] }} pts)
                                            </option>
                                        @endforeach
                                    </select>
                                </div>

                                <!-- Special Module -->
                                <div style="background: rgba(8, 16, 26, 0.6); padding: 10px; border-radius: 4px; border: 1px solid #1a2c3d;">
                                    <label style="display: block; font-size: 12px; font-weight: bold; color: #9bb7d4; margin-bottom: 6px;">
                                        {{ __('shiparchitect::t_ship_architect.special_module') }}
                                    </label>
                                    <select name="special_module" onchange="calculateLiveStats()" style="width: 100%; background: #0a131e; border: 1px solid #233e56; color: #a4c7e8; padding: 6px; border-radius: 3px; font-size: 12px;">
                                        @foreach($modulesList['special'] as $mKey => $mVal)
                                            <option value="{{ $mKey }}" {{ old('special_module', $blueprint->special_module ?? 'none') === $mKey ? 'selected' : '' }}>
                                                {{ $mVal['name'] }} ({{ $mVal['engineering_cost'] }} pts)
                                            </option>
                                        @endforeach
                                    </select>
                                </div>
                            </div>
                        </div>

                        <!-- 3. Universal Rapid Fire Matrix -->
                        <div style="margin-bottom: 20px;">
                            <div style="display: flex; justify-content: space-between; align-items: center; border-bottom: 1px solid #1f3448; padding-bottom: 4px; margin-bottom: 8px;">
                                <h3 style="color: #6f9fc8; font-size: 14px; margin: 0;">
                                    {{ __('shiparchitect::t_ship_architect.rapidfire_matrix') }}
                                </h3>
                                <span style="font-size: 11px; color: #5a738c;">Tous vaisseaux & toutes défenses configurables</span>
                            </div>
                            <p style="font-size: 11px; color: #61798f; margin-bottom: 12px;">
                                {{ __('shiparchitect::t_ship_architect.rapidfire_description') }}
                            </p>

                            <!-- Ships Rapid Fire Section -->
                            <div style="margin-bottom: 15px;">
                                <h4 style="color: #9bb7d4; font-size: 12px; margin: 0 0 6px 0; text-transform: uppercase;">Cibles de Vaisseaux (17)</h4>
                                <div style="display: grid; grid-template-columns: repeat(auto-fill, minmax(210px, 1fr)); gap: 8px;">
                                    @foreach($rfTargets as $rfKey => $rfVal)
                                        @if($rfVal['type'] === 'ship')
                                            @php $currentRf = $blueprint->rapidfire_settings[$rfKey] ?? 0; @endphp
                                            <div style="display: flex; justify-content: space-between; align-items: center; background: rgba(8, 14, 23, 0.7); padding: 5px 8px; border-radius: 3px; border: 1px solid #162637;">
                                                <span style="font-size: 11px; color: #a4c7e8;">{{ $rfVal['name'] }}</span>
                                                <select name="rapidfire_settings[{{ $rfKey }}]" onchange="calculateLiveStats()" style="background: #09121c; border: 1px solid #233e56; color: #e5b955; font-size: 11px; padding: 2px 4px; border-radius: 2px;">
                                                    <option value="0" {{ $currentRf == 0 ? 'selected' : '' }}>0 (x1 - Aucun)</option>
                                                    <option value="2" {{ $currentRf == 2 ? 'selected' : '' }}>x2</option>
                                                    <option value="3" {{ $currentRf == 3 ? 'selected' : '' }}>x3</option>
                                                    <option value="5" {{ $currentRf == 5 ? 'selected' : '' }}>x5</option>
                                                    <option value="7" {{ $currentRf == 7 ? 'selected' : '' }}>x7</option>
                                                    <option value="10" {{ $currentRf == 10 ? 'selected' : '' }}>x10</option>
                                                    <option value="15" {{ $currentRf == 15 ? 'selected' : '' }}>x15</option>
                                                    <option value="20" {{ $currentRf == 20 ? 'selected' : '' }}>x20</option>
                                                </select>
                                            </div>
                                        @endif
                                    @endforeach
                                </div>
                            </div>

                            <!-- Defenses Rapid Fire Section -->
                            <div>
                                <h4 style="color: #9bb7d4; font-size: 12px; margin: 0 0 6px 0; text-transform: uppercase;">Cibles de Défenses (8)</h4>
                                <div style="display: grid; grid-template-columns: repeat(auto-fill, minmax(210px, 1fr)); gap: 8px;">
                                    @foreach($rfTargets as $rfKey => $rfVal)
                                        @if($rfVal['type'] === 'defense')
                                            @php $currentRf = $blueprint->rapidfire_settings[$rfKey] ?? 0; @endphp
                                            <div style="display: flex; justify-content: space-between; align-items: center; background: rgba(8, 14, 23, 0.7); padding: 5px 8px; border-radius: 3px; border: 1px solid #162637;">
                                                <span style="font-size: 11px; color: #a4c7e8;">{{ $rfVal['name'] }}</span>
                                                <select name="rapidfire_settings[{{ $rfKey }}]" onchange="calculateLiveStats()" style="background: #09121c; border: 1px solid #233e56; color: #e5b955; font-size: 11px; padding: 2px 4px; border-radius: 2px;">
                                                    <option value="0" {{ $currentRf == 0 ? 'selected' : '' }}>0 (x1 - Aucun)</option>
                                                    <option value="2" {{ $currentRf == 2 ? 'selected' : '' }}>x2</option>
                                                    <option value="3" {{ $currentRf == 3 ? 'selected' : '' }}>x3</option>
                                                    <option value="5" {{ $currentRf == 5 ? 'selected' : '' }}>x5</option>
                                                    <option value="7" {{ $currentRf == 7 ? 'selected' : '' }}>x7</option>
                                                    <option value="10" {{ $currentRf == 10 ? 'selected' : '' }}>x10</option>
                                                    <option value="15" {{ $currentRf == 15 ? 'selected' : '' }}>x15</option>
                                                    <option value="20" {{ $currentRf == 20 ? 'selected' : '' }}>x20</option>
                                                </select>
                                            </div>
                                        @endif
                                    @endforeach
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Right: Live Prototype Specs & Cost Overview -->
                    <div>
                        <div style="position: sticky; top: 15px; background: rgba(9, 17, 28, 0.95); border: 1px solid #233e56; border-radius: 4px; padding: 15px;">
                            <h3 style="color: #e5b955; font-size: 15px; border-bottom: 1px solid #1f3448; padding-bottom: 8px; margin: 0 0 12px 0;">
                                {{ __('shiparchitect::t_ship_architect.prototype_calibration') }}
                            </h3>

                            <!-- Budget progress -->
                            <div style="margin-bottom: 15px;">
                                <div style="display: flex; justify-content: space-between; font-size: 12px; margin-bottom: 4px;">
                                    <span>{{ __('shiparchitect::t_ship_architect.engineering_budget') }}:</span>
                                    <strong id="statBudgetDisplay">0 / {{ $budget }} pts</strong>
                                </div>
                                <div style="background: #09121c; height: 8px; border-radius: 4px; overflow: hidden; border: 1px solid #1c2d3d;">
                                    <div id="statBudgetBar" style="background: #3c70a4; width: 0%; height: 100%;"></div>
                                </div>
                            </div>

                            <!-- Cost Box -->
                            <div style="background: rgba(5, 10, 16, 0.8); border: 1px solid #1a2f42; border-radius: 4px; padding: 10px; margin-bottom: 15px;">
                                <div style="font-size: 11px; text-transform: uppercase; color: #5a738c; margin-bottom: 6px;">{{ __('shiparchitect::t_ship_architect.estimated_cost') }}</div>
                                <div style="display: flex; flex-direction: column; gap: 4px; font-size: 13px;">
                                    <div style="display: flex; justify-content: space-between;">
                                        <span style="color: #9bb0c4;">{{ __('shiparchitect::t_ship_architect.metal') }}:</span>
                                        <strong id="statCostMetal" style="color: #cfdbe6;">-</strong>
                                    </div>
                                    <div style="display: flex; justify-content: space-between;">
                                        <span style="color: #9bb0c4;">{{ __('shiparchitect::t_ship_architect.crystal') }}:</span>
                                        <strong id="statCostCrystal" style="color: #87c3e0;">-</strong>
                                    </div>
                                    <div style="display: flex; justify-content: space-between;">
                                        <span style="color: #9bb0c4;">{{ __('shiparchitect::t_ship_architect.deuterium') }}:</span>
                                        <strong id="statCostDeut" style="color: #4da6ff;">-</strong>
                                    </div>
                                    <div style="display: flex; justify-content: space-between; border-top: 1px solid #162637; padding-top: 4px; font-size: 11px; color: #e5b955;">
                                        <span>{{ __('shiparchitect::t_ship_architect.surcharge_factor') }}:</span>
                                        <strong id="statSurcharge">x1.0</strong>
                                    </div>
                                </div>
                            </div>

                            <!-- Combat Stats -->
                            <div style="font-size: 12px; display: flex; flex-direction: column; gap: 6px; margin-bottom: 20px;">
                                <div style="display: flex; justify-content: space-between;">
                                    <span>{{ __('shiparchitect::t_ship_architect.attack') }}:</span>
                                    <strong id="statAttack" style="color: #f28b8b;">-</strong>
                                </div>
                                <div style="display: flex; justify-content: space-between;">
                                    <span>{{ __('shiparchitect::t_ship_architect.shield') }}:</span>
                                    <strong id="statShield" style="color: #87c3e0;">-</strong>
                                </div>
                                <div style="display: flex; justify-content: space-between;">
                                    <span>{{ __('shiparchitect::t_ship_architect.structural_integrity') }}:</span>
                                    <strong id="statStructural" style="color: #a4c7e8;">-</strong>
                                </div>
                                <div style="display: flex; justify-content: space-between;">
                                    <span>{{ __('shiparchitect::t_ship_architect.speed') }}:</span>
                                    <strong id="statSpeed" style="color: #f2df8b;">-</strong>
                                </div>
                                <div style="display: flex; justify-content: space-between;">
                                    <span>{{ __('shiparchitect::t_ship_architect.cargo') }}:</span>
                                    <strong id="statCapacity" style="color: #87e0b5;">-</strong>
                                </div>
                                <div style="display: flex; justify-content: space-between;">
                                    <span>{{ __('shiparchitect::t_ship_architect.fuel_consumption') }}:</span>
                                    <strong id="statFuel" style="color: #cca4e8;">-</strong>
                                </div>
                            </div>

                            <button type="submit" id="submitBtn" class="ogx-btn-blue" style="width: 100%; padding: 8px 10px;">
                                {{ __('shiparchitect::t_ship_architect.save_blueprint') }}
                            </button>
                        </div>
                    </div>
                </div>
            </form>
            </div>
            <div class="footer"></div>
        </div>
    </div>

    <script>
        function calculateLiveStats() {
            var formData = new FormData(document.getElementById('shipDesignerForm'));
            fetch("{{ route('shiparchitect.calculate-ajax') }}", {
                method: "POST",
                headers: {
                    "X-CSRF-TOKEN": "{{ csrf_token() }}",
                    "Accept": "application/json"
                },
                body: formData
            })
            .then(response => response.json())
            .then(data => {
                if (data.success && data.stats) {
                    var s = data.stats;
                    document.getElementById('statCostMetal').innerText = Number(s.cost_metal).toLocaleString();
                    document.getElementById('statCostCrystal').innerText = Number(s.cost_crystal).toLocaleString();
                    document.getElementById('statCostDeut').innerText = Number(s.cost_deuterium).toLocaleString();
                    document.getElementById('statSurcharge').innerText = 'x' + s.surcharge_multiplier;
                    document.getElementById('statAttack').innerText = Number(s.attack).toLocaleString();
                    document.getElementById('statShield').innerText = Number(s.shield).toLocaleString();
                    document.getElementById('statStructural').innerText = Number(s.structural_integrity).toLocaleString();
                    document.getElementById('statSpeed').innerText = Number(s.speed).toLocaleString();
                    document.getElementById('statCapacity').innerText = Number(s.capacity).toLocaleString();
                    document.getElementById('statFuel').innerText = Number(s.fuel_consumption).toLocaleString();

                    var budgetMax = {{ $budget }};
                    var cost = s.engineering_cost;
                    var pct = Math.min(100, Math.round((cost / budgetMax) * 100));
                    document.getElementById('statBudgetDisplay').innerText = cost + ' / ' + budgetMax + ' pts';
                    var bar = document.getElementById('statBudgetBar');
                    bar.style.width = pct + '%';
                    if (cost > budgetMax) {
                        bar.style.background = '#d9534f';
                        document.getElementById('submitBtn').disabled = true;
                        document.getElementById('submitBtn').style.opacity = '0.5';
                    } else {
                        bar.style.background = '#3c70a4';
                        document.getElementById('submitBtn').disabled = false;
                        document.getElementById('submitBtn').style.opacity = '1.0';
                    }
                }
            })
            .catch(err => console.error("Error calculating stats:", err));
        }

        // Run live calculation on initial page load
        document.addEventListener('DOMContentLoaded', function() {
            calculateLiveStats();
        });
    </script>
@endsection

