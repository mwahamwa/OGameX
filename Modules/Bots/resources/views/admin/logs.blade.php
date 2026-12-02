@extends('ingame.layouts.main')

@section('content')

    <div id="resourcesettingscomponent" class="maincontent">
        <div id="planet" class="shortHeader">
            <h2>@lang('Bot Activity Logs')</h2>
        </div>

        <div id="buttonz">
            <div class="header">
                <h2>@lang('Bot Activity History')</h2>
            </div>
            <div class="content">
                <div class="buddylistContent" style="margin-bottom: 60px;">

                    <p class="box_highlight textCenter no_buddies">
                        @lang('Historical bot activities and events')
                    </p>

                    <div class="group bborder" style="display: block; padding: 10px; margin-bottom: 15px;">
                        <form action="{{ route('admin.bots.logs') }}" method="GET" style="display: flex; justify-content: center; align-items: center; gap: 10px; flex-wrap: wrap;">
                            <label class="styled textBeefy" for="bot">@lang('Bot (Name or ID)'):</label>
                            <input type="text" id="bot" name="bot" value="{{ $selectedBot }}" placeholder="ex: Nebula_Alpha_76" class="textInput w200 textBeefy">
                            <button type="submit" class="btn_blue">@lang('Filter')</button>
                            @if($selectedBot)
                                <a href="{{ route('admin.bots.logs') }}" class="btn_blue">@lang('Clear')</a>
                            @endif
                            <a href="{{ route('admin.bots.index') }}" class="btn_blue" style="margin-left: 15px;">⬅ @lang('Back to Bots')</a>
                        </form>
                    </div>

                    <div class="group bborder" style="display: block; overflow-x: auto;">
                        <table class="defaultTable" style="width: 100%;">
                            <thead>
                                <tr>
                                    <th style="width: 16%;">@lang('Timestamp')</th>
                                    <th style="width: 18%;">@lang('Event')</th>
                                    <th style="width: 18%;">@lang('Bot')</th>
                                    <th style="width: 15%;">@lang('Planet')</th>
                                    <th style="width: 33%;">@lang('Details')</th>
                                </tr>
                            </thead>
                            <tbody>
                                @forelse($logs as $log)
                                    <tr>
                                        <td>{{ $log['timestamp'] ?? '-' }}</td>
                                        <td>
                                            <span style="font-weight: bold; color: #8ec8f0;">{{ $log['event'] ?? 'UNKNOWN' }}</span>
                                        </td>
                                        <td><strong style="color: #fff;">{{ $log['bot'] ?? '-' }}</strong></td>
                                        <td>{{ $log['planet'] ?? '-' }}</td>
                                        <td style="font-family: monospace; font-size: 10px;">
                                            @php
                                                $details = array_diff_key($log, array_flip(['timestamp', 'event', 'bot', 'planet']));
                                            @endphp
                                            <code>{{ json_encode($details, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) }}</code>
                                        </td>
                                    </tr>
                                @empty
                                    <tr>
                                        <td colspan="5" style="text-align: center; color: #888;">@lang('No events recorded.')</td>
                                    </tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>

                </div>
            </div>
        </div>
    </div>

@endsection
