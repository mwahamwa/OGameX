@extends('ingame.layouts.main')

@section('content')

    @if (session('success'))
        <script>fadeBox(@json(session('success')), false);</script>
    @endif
    @if (session('error'))
        <script>fadeBox(@json(session('error')), true);</script>
    @endif

    <style>
        .edit-grid-4 {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(220px, 1fr));
            gap: 8px 12px;
            padding: 10px;
        }
        .edit-grid-item {
            display: flex;
            justify-content: space-between;
            align-items: center;
            background: #131c26;
            padding: 4px 8px;
            border-radius: 3px;
            border: 1px solid #1f2e3d;
        }
        .edit-grid-item label {
            font-size: 11px;
            color: #cad1d8;
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
            margin-right: 8px;
        }
        .edit-grid-item input {
            width: 70px;
            text-align: right;
            background-color: #192430;
            border: 1px solid #2f4458;
            color: #fff;
            padding: 2px 5px;
            border-radius: 2px;
            font-size: 11px;
        }
        .sub-section-title {
            background: #172433;
            color: #8ec8f0;
            padding: 4px 10px;
            font-size: 11px;
            font-weight: bold;
            border-left: 3px solid #3498db;
            margin: 10px 0 6px 0;
        }
    </style>

    <div id="resourcesettingscomponent" class="maincontent">
        <div id="planet" class="shortHeader">
            <h2>@lang('Edit Bot') - {{ $bot->username }}</h2>
        </div>

        <div id="buttonz">
            <div class="header">
                <h2>@lang('Edit Bot Account & Assets')</h2>
            </div>
            <div class="content">
                <div class="buddylistContent" style="margin-bottom: 60px;">

                    <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 12px;">
                        <span style="color: #cad1d8; font-size: 11px;">
                            @lang('Modify bot account, technologies, planetary facilities, fleets and defenses.')
                        </span>
                        <a href="{{ route('admin.bots.index') }}" class="btn_blue" style="padding: 2px 10px; font-size: 11px;">
                            ⬅ @lang('Back to Bots')
                        </a>
                    </div>

                    <form action="{{ route('admin.bots.update', $bot->id) }}" method="POST">
                        @csrf
                        @method('PUT')

                        {{-- 1. PROFIL ET MATIÈRE NOIRE --}}
                        <p class="box_highlight textCenter no_buddies">
                            👤 @lang('Account Information')
                        </p>
                        <div class="group bborder" style="display: block; padding: 10px;">
                            <div class="fieldwrapper">
                                <label class="styled textBeefy">@lang('Username'):</label>
                                <div class="thefield">
                                    <input type="text" name="username" value="{{ $bot->username }}" required
                                           class="textInput w200 textBeefy">
                                </div>
                            </div>
                            <div class="fieldwrapper">
                                <label class="styled textBeefy">@lang('Profile'):</label>
                                <div class="thefield">
                                    <select name="bot_profile" class="textInput w200 textBeefy">
                                        <option value="MINEUR" {{ ($bot->bot_profile ?? 'MINEUR') === 'MINEUR' ? 'selected' : '' }}>⛏️ MINEUR</option>
                                        <option value="RAIDEUR" {{ ($bot->bot_profile ?? 'MINEUR') === 'RAIDEUR' ? 'selected' : '' }}>🚀 RAIDEUR</option>
                                        <option value="SCIENTIFIQUE" {{ ($bot->bot_profile ?? 'MINEUR') === 'SCIENTIFIQUE' ? 'selected' : '' }}>🔬 SCIENTIFIQUE</option>
                                    </select>
                                </div>
                            </div>
                            <div class="fieldwrapper">
                                <label class="styled textBeefy">@lang('Posture / Sub-type'):</label>
                                <div class="thefield">
                                    <select name="bot_sub_type" class="textInput w200 textBeefy">
                                        <option value="DEFENSIF" {{ ($bot->bot_sub_type ?? 'EQUILIBRE') === 'DEFENSIF' ? 'selected' : '' }}>🛡️ DÉFENSIF</option>
                                        <option value="EQUILIBRE" {{ ($bot->bot_sub_type ?? 'EQUILIBRE') === 'EQUILIBRE' ? 'selected' : '' }}>⚖️ ÉQUILIBRÉ</option>
                                        <option value="OFFENSIF" {{ ($bot->bot_sub_type ?? 'EQUILIBRE') === 'OFFENSIF' ? 'selected' : '' }}>⚔️ OFFENSIF</option>
                                    </select>
                                </div>
                            </div>
                            <div class="fieldwrapper">
                                <label class="styled textBeefy">@lang('Dark Matter'):</label>
                                <div class="thefield">
                                    <input type="number" name="dark_matter" value="{{ $bot->dark_matter }}"
                                           class="textInput w150 textBeefy">
                                </div>
                            </div>
                        </div>

                        {{-- 2. RECHERCHES --}}
                        <p class="box_highlight textCenter no_buddies" style="margin-top: 20px;">
                            🔬 @lang('Research Technologies')
                        </p>
                        @php
                            $researches = [
                                'espionage_technology' => 'Tech. Espionnage',
                                'computer_technology' => 'Tech. Ordinateur',
                                'weapon_technology' => 'Tech. Armes',
                                'shielding_technology' => 'Tech. Bouclier',
                                'armor_technology' => 'Tech. Protection',
                                'energy_technology' => 'Tech. Énergie',
                                'laser_technology' => 'Tech. Laser',
                                'ion_technology' => 'Tech. Ions',
                                'hyperspace_technology' => 'Tech. Hyperespace',
                                'plasma_technology' => 'Tech. Plasma',
                                'combustion_drive' => 'Réacteur à combustion',
                                'impulse_drive' => 'Moteur à impulsion',
                                'hyperspace_drive' => 'Propulsion hyperespace',
                                'astrophysics' => 'Astrophysique',
                                'intergalactic_research_network' => 'Réseau de recherche',
                                'graviton_technology' => 'Tech. Graviton',
                            ];
                        @endphp
                        <div class="group bborder" style="display: block;">
                            <div class="edit-grid-4">
                                @foreach($researches as $field => $label)
                                    <div class="edit-grid-item">
                                        <label for="research_{{ $field }}">{{ $label }}</label>
                                        <input type="number" id="research_{{ $field }}" name="research[{{ $field }}]"
                                               value="{{ $botResearches[$field] ?? 0 }}" min="0">
                                    </div>
                                @endforeach
                            </div>
                        </div>

                        {{-- 3. PLANÈTES --}}
                        @foreach($planets as $planet)
                            <p class="box_highlight textCenter no_buddies" style="margin-top: 25px;">
                                🪐 @lang('Planet'): {{ $planet->name }} [{{ $planet->galaxy }}:{{ $planet->system }}:{{ $planet->planet }}]
                            </p>
                            <div class="group bborder" style="display: block; padding: 10px;">

                                {{-- Ressources --}}
                                <div class="sub-section-title">💰 @lang('Resources')</div>
                                <div class="edit-grid-4">
                                    <div class="edit-grid-item">
                                        <label>@lang('Metal'):</label>
                                        <input type="number" step="any" name="planets[{{ $planet->id }}][metal]"
                                               value="{{ round($planet->metal) }}" style="width: 100px;">
                                    </div>
                                    <div class="edit-grid-item">
                                        <label>@lang('Crystal'):</label>
                                        <input type="number" step="any" name="planets[{{ $planet->id }}][crystal]"
                                               value="{{ round($planet->crystal) }}" style="width: 100px;">
                                    </div>
                                    <div class="edit-grid-item">
                                        <label>@lang('Deuterium'):</label>
                                        <input type="number" step="any" name="planets[{{ $planet->id }}][deuterium]"
                                               value="{{ round($planet->deuterium) }}" style="width: 100px;">
                                    </div>
                                </div>

                                {{-- Bâtiments --}}
                                <div class="sub-section-title">🏗 @lang('Buildings')</div>
                                @php
                                    $buildings = [
                                        'metal_mine' => 'Mine de métal',
                                        'crystal_mine' => 'Mine de cristal',
                                        'deuterium_synthesizer' => 'Synth. deutérium',
                                        'solar_plant' => 'Centrale solaire',
                                        'fusion_plant' => 'Centrale à fusion',
                                        'metal_store' => 'Hangar de métal',
                                        'crystal_store' => 'Hangar de cristal',
                                        'deuterium_store' => 'Réservoir deutérium',
                                        'robot_factory' => 'Usine de robots',
                                        'shipyard' => 'Chantier spatial',
                                        'research_lab' => 'Laboratoire',
                                        'alliance_depot' => "Dépôt d'alliance",
                                        'missile_silo' => 'Silo à missiles',
                                        'nano_factory' => 'Usine de nanites',
                                        'terraformer' => 'Terraformeur',
                                        'space_dock' => 'Dock spatial',
                                    ];
                                @endphp
                                <div class="edit-grid-4">
                                    @foreach($buildings as $field => $label)
                                        <div class="edit-grid-item">
                                            <label>{{ $label }}</label>
                                            <input type="number" name="planets[{{ $planet->id }}][{{ $field }}]"
                                                   value="{{ $planet->$field ?? 0 }}" min="0">
                                        </div>
                                    @endforeach
                                </div>

                                {{-- Vaisseaux --}}
                                <div class="sub-section-title">🚀 @lang('Ships')</div>
                                @php
                                    $ships = [
                                        'small_cargo' => 'Petit transporteur',
                                        'large_cargo' => 'Grand transporteur',
                                        'light_fighter' => 'Chasseur léger',
                                        'heavy_fighter' => 'Chasseur lourd',
                                        'cruiser' => 'Croiseur',
                                        'battle_ship' => 'Vaisseau de bataille',
                                        'battlecruiser' => 'Traqueur',
                                        'bomber' => 'Bombardier',
                                        'destroyer' => 'Destructeur',
                                        'deathstar' => 'Étoile de la mort',
                                        'reaper' => 'Faucheur',
                                        'colony_ship' => 'Vaisseau de colonisation',
                                        'recycler' => 'Recycleur',
                                        'espionage_probe' => "Sonde d'espionnage",
                                        'solar_satellite' => 'Satellite solaire',
                                        'crawler' => 'Foreuse',
                                        'pathfinder' => 'Éclaireur',
                                    ];
                                @endphp
                                <div class="edit-grid-4">
                                    @foreach($ships as $field => $label)
                                        <div class="edit-grid-item">
                                            <label>{{ $label }}</label>
                                            <input type="number" name="planets[{{ $planet->id }}][{{ $field }}]"
                                                   value="{{ $planet->$field ?? 0 }}" min="0">
                                        </div>
                                    @endforeach
                                </div>

                                {{-- Défenses --}}
                                <div class="sub-section-title">🛡 @lang('Defenses')</div>
                                @php
                                    $defenses = [
                                        'rocket_launcher' => 'Lanceur de missiles',
                                        'light_laser' => 'Artillerie laser légère',
                                        'heavy_laser' => 'Artillerie laser lourde',
                                        'gauss_cannon' => 'Canon de Gauss',
                                        'ion_cannon' => 'Artillerie à ions',
                                        'plasma_turret' => 'Lanceur de plasma',
                                        'small_shield_dome' => 'Petit bouclier',
                                        'large_shield_dome' => 'Grand bouclier',
                                        'anti_ballistic_missile' => "Missile d'interception",
                                        'interplanetary_missile' => "Missile interplanétaire",
                                    ];
                                @endphp
                                <div class="edit-grid-4">
                                    @foreach($defenses as $field => $label)
                                        <div class="edit-grid-item">
                                            <label>{{ $label }}</label>
                                            <input type="number" name="planets[{{ $planet->id }}][{{ $field }}]"
                                                   value="{{ $planet->$field ?? 0 }}" min="0">
                                        </div>
                                    @endforeach
                                </div>

                            </div>
                        @endforeach

                        {{-- BOUTONS DE SAUVEGARDE --}}
                        <div style="display: flex; justify-content: center; gap: 15px; margin-top: 25px;">
                            <a href="{{ route('admin.bots.index') }}" class="btn_blue" style="padding: 4px 18px; font-size: 12px;">
                                @lang('Cancel')
                            </a>
                            <button type="submit" class="btn_blue" style="font-weight: bold; padding: 4px 22px; font-size: 12px;">
                                💾 @lang('Save All Changes')
                            </button>
                        </div>

                    </form>

                </div>
            </div>
        </div>
    </div>

@endsection
