@extends('ingame.layouts.main')

@section('content')
    <div id="inhalt">
        <div id="planet" class="shortHeader">
            <h2>{{ __('shiparchitect::t_ship_architect.title') }}</h2>
        </div>
        <div id="shiparchitectpage" class="contentbox ogx-box">
            <div class="header">
                <div class="c-left"></div>
                <div class="c-right"></div>
                <h3>{{ __('shiparchitect::t_ship_architect.title') }}</h3>
            </div>
            <div class="content">
                <div class="ogx-subbar">
                    <span class="ogx-intro" style="margin: 0;">{{ __('shiparchitect::t_ship_architect.subtitle') }}</span>
                    <div class="ogx-tabs">
                        <a href="{{ route('shiparchitect.designer') }}" class="ogx-tab accent active">+ {{ __('shiparchitect::t_ship_architect.new_design') }}</a>
                        <a href="{{ route('shiparchitect.production') }}" class="ogx-tab">{{ __('shiparchitect::t_ship_architect.production_title') }}</a>
                    </div>
                </div>
                @if(session('success'))<div class="ogx-alert-ok">&#10003; {{ session('success') }}</div>@endif
                @if(session('error'))<div class="ogx-alert-err">! {{ session('error') }}</div>@endif
                <div class="ogx-grid-3" style="margin-bottom: 12px;">
                    <div class="ogx-kpi"><div class="ogx-kpi-label">{{ __('shiparchitect::t_ship_architect.architect_level') }}</div><div class="ogx-kpi-value" style="color: #8eb8e0;">{{ $architectLevel }}</div></div>
                    <div class="ogx-kpi"><div class="ogx-kpi-label">{{ __('shiparchitect::t_ship_architect.blueprint_slots') }}</div><div class="ogx-kpi-value" style="color: {{ count($blueprints) >= $maxBlueprints ? '#f39a9a' : '#9be27a' }};">{{ count($blueprints) }} / {{ $maxBlueprints }}</div></div>
                    <div class="ogx-kpi"><div class="ogx-kpi-label">{{ __('shiparchitect::t_ship_architect.engineering_budget') }}</div><div class="ogx-kpi-value" style="color: #ffd700;">{{ $budget }} pts</div></div>
                </div>
                <h3 class="ogx-section-title">{{ __('shiparchitect::t_ship_architect.blueprint_slots') }} ({{ count($blueprints) }})</h3>
                @if($blueprints->isEmpty())
                    <div class="ogx-card" style="text-align: center; padding: 20px;">
                        <p style="color: #8f99a8; margin: 0 0 10px;">{{ __('shiparchitect::t_ship_architect.no_blueprints') }}</p>
                        <a href="{{ route('shiparchitect.designer') }}" class="ogx-btn-blue">+ {{ __('shiparchitect::t_ship_architect.new_design') }}</a>
                    </div>
                @else
                    <div class="ogx-grid-2">
                        @foreach($blueprints as $bp)
                            <div class="ogx-card" style="display: flex; flex-direction: column; justify-content: space-between;">
                                <div>
                                    <div style="display: flex; justify-content: space-between; align-items: center; border-bottom: 1px solid #26323e; padding-bottom: 6px; margin-bottom: 8px;">
                                        <h4 style="color: #ffd700; margin: 0; font-size: 12px; font-weight: 700;">{{ $bp->name }}</h4>
                                        <span class="ogx-pill">{{ strtoupper($bp->base_chassis) }}</span>
                                    </div>
                                    <div class="ogx-grid-2" style="gap: 4px 8px; margin-bottom: 8px; font-size: 11px;">
                                        <div>{{ __('shiparchitect::t_ship_architect.attack') }}: <strong style="color: #f39a9a;">{{ number_format($bp->attack) }}</strong></div>
                                        <div>{{ __('shiparchitect::t_ship_architect.shield') }}: <strong style="color: #87c3e0;">{{ number_format($bp->shield) }}</strong></div>
                                        <div>{{ __('shiparchitect::t_ship_architect.structural_integrity') }}: <strong style="color: #a4c7e8;">{{ number_format($bp->structural_integrity) }}</strong></div>
                                        <div>{{ __('shiparchitect::t_ship_architect.speed') }}: <strong style="color: #f2df8b;">{{ number_format($bp->speed) }}</strong></div>
                                        <div>{{ __('shiparchitect::t_ship_architect.cargo') }}: <strong style="color: #9be27a;">{{ number_format($bp->capacity) }}</strong></div>
                                        <div>{{ __('shiparchitect::t_ship_architect.fuel_consumption') }}: <strong style="color: #cca4e8;">{{ number_format($bp->fuel_consumption) }}</strong></div>
                                    </div>
                                    <div style="background: #0d1014; border: 1px solid #26323e; padding: 6px 8px; font-size: 10px; margin-bottom: 8px;">
                                        M: <strong>{{ number_format($bp->cost_metal) }}</strong> | C: <strong>{{ number_format($bp->cost_crystal) }}</strong> | D: <strong>{{ number_format($bp->cost_deuterium) }}</strong>
                                    </div>
                                    @if(!empty($bp->rapidfire_settings))
                                        <div style="font-size: 10px; color: #8f99a8; margin-bottom: 8px;">
                                            Rapid Fire:
                                            @foreach($bp->rapidfire_settings as $target => $rf)
                                                @php
                                                    try {
                                                        $rfLabel = \OGame\Services\ObjectService::getObjectByMachineName((string) $target)->title;
                                                    } catch (\Throwable) {
                                                        $rfLabel = ucwords(str_replace('_', ' ', (string) $target));
                                                    }
                                                @endphp
                                                <span class="ogx-pill" style="margin: 1px;">{{ $rfLabel }} (x{{ $rf }})</span>
                                            @endforeach
                                        </div>
                                    @endif
                                </div>
                                <div style="display: flex; justify-content: space-between; align-items: center; border-top: 1px solid #26323e; padding-top: 6px; margin-top: 4px;">
                                    <a href="{{ route('shiparchitect.designer', ['id' => $bp->id]) }}" style="color: #6f9fc8; text-decoration: none; font-size: 11px;">{{ __('shiparchitect::t_ship_architect.edit_design') }}</a>
                                    <form action="{{ route('shiparchitect.delete', ['id' => $bp->id]) }}" method="POST" onsubmit="return confirm('{{ __('shiparchitect::t_ship_architect.confirm_delete') }}');" style="margin: 0;">
                                        @csrf
                                        <button type="submit" style="background: none; border: none; color: #d96868; font-size: 11px; cursor: pointer;">{{ __('shiparchitect::t_ship_architect.delete_blueprint') }}</button>
                                    </form>
                                </div>
                            </div>
                        @endforeach
                    </div>
                @endif
                <h3 class="ogx-section-title">{{ __('shiparchitect::t_ship_architect.stationed_ships') }} ({{ $currentPlanet->getPlanetName() }})</h3>
                @if($planetShips->isEmpty())
                    <p style="color: #6e7987; font-style: italic;">{{ __('shiparchitect::t_ship_architect.no_stationed_ships') }}</p>
                @else
                    <div class="ogx-grid-3">
                        @foreach($planetShips as $ps)
                            <div class="ogx-card">
                                <div style="font-weight: 700; color: #a4c7e8; font-size: 12px;">{{ $ps->blueprint->name ?? 'Vaisseau Custom' }}</div>
                                <div style="font-size: 14px; color: #9be27a; font-weight: 700; margin-top: 4px;">{{ number_format($ps->amount) }}</div>
                            </div>
                        @endforeach
                    </div>
                @endif
            </div>
            <div class="footer"></div>
        </div>
    </div>
@endsection
