@extends('ingame.layouts.main')

@section('content')

    @if (session('success'))
        <script>fadeBox(@json(session('success')), false);</script>
    @endif
    @if (session('error'))
        <script>fadeBox(@json(session('error')), true);</script>
    @endif

    <div id="resourcesettingscomponent" class="maincontent">
        <div id="planet" class="shortHeader">
            <h2>🌌 {{ __('t_galacticevents.title') }}</h2>
        </div>

        <div id="buttonz">
            <div class="header">
                <h2>{{ __('t_galacticevents.manage_events') }}</h2>
            </div>
            <div class="content">
                <div class="buddylistContent" style="margin-bottom: 60px;">

                    <p class="box_highlight textCenter no_buddies">
                        {{ __('t_galacticevents.lead_desc') }}
                    </p>

                    <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(320px, 1fr)); gap: 15px; padding: 10px;">
                        @foreach($events as $event)
                        <div style="background: {{ $event['is_active'] ? 'rgba(234, 179, 8, 0.15)' : 'rgba(15, 23, 42, 0.8)' }}; border: 1px solid {{ $event['is_active'] ? '#eab308' : '#1e3d59' }}; border-radius: 6px; padding: 15px; display: flex; flex-direction: column; justify-content: space-between;">
                            <div>
                                <div style="display: flex; justify-content: space-between; align-items: flex-start; margin-bottom: 8px;">
                                    <h3 style="margin: 0; font-size: 16px; color: #fff; display: flex; align-items: center; gap: 8px;">
                                        <span style="font-size: 22px;">{{ $event['icon'] }}</span>
                                        {{ $event['name'] }}
                                    </h3>
                                    @if($event['is_active'])
                                        <span style="background: #16a34a; color: #fff; font-size: 10px; font-weight: bold; padding: 2px 8px; border-radius: 4px;">🟢 {{ __('t_galacticevents.active') }}</span>
                                    @else
                                        <span style="background: #475569; color: #cbd5e1; font-size: 10px; font-weight: bold; padding: 2px 8px; border-radius: 4px;">⚪ {{ __('t_galacticevents.inactive') }}</span>
                                    @endif
                                </div>
                                <p style="color: #94a3b8; font-size: 12px; margin: 0 0 10px 0; line-height: 1.4;">{{ $event['description'] }}</p>
                                <div style="margin-bottom: 12px;">
                                    <span style="background: rgba(56, 189, 248, 0.15); border: 1px solid #38bdf8; color: #38bdf8; font-size: 11px; font-weight: bold; padding: 3px 8px; border-radius: 4px; font-family: monospace;">
                                        {{ $event['bonus_text'] }}
                                    </span>
                                </div>
                            </div>

                            <form action="{{ route('admin.galactic-events.toggle') }}" method="POST" style="margin-top: 10px;">
                                @csrf
                                <input type="hidden" name="event_key" value="{{ $event['key'] }}">
                                <div style="display: flex; align-items: center; gap: 8px;">
                                    @if(!$event['is_active'])
                                        <select name="duration_hours" class="textInput" style="height: 28px; font-size: 11px; width: 110px;">
                                            <option value="24">24 {{ __('t_galacticevents.hours') }}</option>
                                            <option value="48" selected>48 {{ __('t_galacticevents.hours') }}</option>
                                            <option value="72">72 {{ __('t_galacticevents.hours') }}</option>
                                            <option value="168">7 {{ __('t_galacticevents.days') }}</option>
                                        </select>
                                        <button type="submit" class="btn_blue" style="font-size: 11px; padding: 4px 10px;">
                                            ▶️ {{ __('t_galacticevents.activate') }}
                                        </button>
                                    @else
                                        <button type="submit" class="btn_blue" style="font-size: 11px; padding: 4px 10px; background: #dc2626; border-color: #991b1b; width: 100%;">
                                            ⏹️ {{ __('t_galacticevents.deactivate') }}
                                        </button>
                                    @endif
                                </div>
                            </form>
                        </div>
                        @endforeach
                    </div>

                </div>
            </div>
        </div>
    </div>

@endsection
