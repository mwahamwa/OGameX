@extends('ingame.layouts.main')

@section('content')
    <div id="inhalt">
        <div id="planet" class="shortHeader">
            <h2>{{ __('shiparchitect::t_ship_architect.production_title') }}</h2>
        </div>
        <div id="shipproductionpage" class="contentbox ogx-box">
            <div class="header">
                <div class="c-left"></div>
                <div class="c-right"></div>
                <h3>{{ __('shiparchitect::t_ship_architect.production_title') }}</h3>
            </div>
            <div class="content">
                <div class="ogx-subbar">
                    <span class="ogx-intro" style="margin: 0;">{{ $currentPlanet->getPlanetName() }} [{{ $currentPlanet->getPlanetCoordinates()->asString() }}]</span>
                    <div class="ogx-tabs">
                        <a href="{{ route('shiparchitect.index') }}" class="ogx-tab">&larr; {{ __('shiparchitect::t_ship_architect.title') }}</a>
                        <a href="{{ route('shiparchitect.designer') }}" class="ogx-tab accent active">+ {{ __('shiparchitect::t_ship_architect.new_design') }}</a>
                    </div>
                </div>
                @if(session('success'))<div class="ogx-alert-ok">&#10003; {{ session('success') }}</div>@endif
                @if(session('error'))<div class="ogx-alert-err">! {{ session('error') }}</div>@endif
                @if($activeQueues->isNotEmpty())
                    <div class="ogx-card" style="margin-bottom: 12px;">
                        <h3 class="ogx-section-title" style="margin-top: 0;">{{ __('shiparchitect::t_ship_architect.active_production') }}</h3>
                        <div style="display: flex; flex-direction: column; gap: 6px;">
                            @foreach($activeQueues as $q)
                                <div style="display: flex; justify-content: space-between; align-items: center; background: #0d1014; padding: 6px 10px; border: 1px solid #26323e;">
                                    <div><strong style="color: #a4c7e8;">{{ $q->blueprint->name ?? 'Vaisseau Custom' }}</strong> <span style="color: #9be27a;">({{ number_format($q->amount) }})</span></div>
                                    <strong style="color: #ffd700;">{{ \Illuminate\Support\Carbon::createFromTimestamp($q->time_end)->diffForHumans() }}</strong>
                                </div>
                            @endforeach
                        </div>
                    </div>
                @endif
                <h3 class="ogx-section-title">{{ __('shiparchitect::t_ship_architect.blueprint_slots') }}</h3>
                @if($blueprints->isEmpty())
                    <div class="ogx-card" style="text-align: center; padding: 20px;">
                        <p style="color: #8f99a8; margin: 0 0 10px;">{{ __('shiparchitect::t_ship_architect.no_blueprints') }}</p>
                        <a href="{{ route('shiparchitect.designer') }}" class="ogx-btn-blue">+ {{ __('shiparchitect::t_ship_architect.new_design') }}</a>
                    </div>
                @else
                    <div class="ogx-grid-2">
                        @foreach($blueprints as $bp)
                            <div class="ogx-card">
                                <div style="display: flex; justify-content: space-between; align-items: center; border-bottom: 1px solid #26323e; padding-bottom: 6px; margin-bottom: 8px;">
                                    <h4 style="color: #ffd700; margin: 0; font-size: 12px; font-weight: 700;">{{ $bp->name }}</h4>
                                    <span class="ogx-pill">{{ strtoupper($bp->base_chassis) }}</span>
                                </div>
                                <div style="background: #0d1014; border: 1px solid #26323e; padding: 6px 8px; font-size: 10px; margin-bottom: 8px;">
                                    <div>M: <strong>{{ number_format($bp->cost_metal) }}</strong> | C: <strong>{{ number_format($bp->cost_crystal) }}</strong> | D: <strong>{{ number_format($bp->cost_deuterium) }}</strong></div>
                                    <div style="margin-top: 3px; color: #8eb8e0;">{{ $blueprintBuildTimes[$bp->id] ?? 1 }}s / unit</div>
                                </div>
                                <form action="{{ route('shiparchitect.order') }}" method="POST" style="margin: 0;">
                                    @csrf
                                    <input type="hidden" name="blueprint_id" value="{{ $bp->id }}">
                                    <div style="display: flex; gap: 6px; align-items: center;">
                                        <input type="number" name="amount" value="1" min="1" max="100000" class="ogx-input" style="width: 75px; text-align: center; color: #ffd700; font-weight: 700;">
                                        <button type="submit" class="ogx-btn-blue" style="flex: 1;">{{ __('shiparchitect::t_ship_architect.build_button') }}</button>
                                    </div>
                                </form>
                            </div>
                        @endforeach
                    </div>
                @endif
            </div>
            <div class="footer"></div>
        </div>
    </div>
@endsection
