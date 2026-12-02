@extends('ingame.layouts.main')

@section('content')

    @if (session('success'))
        <script>fadeBox(@json(session('success')), false);</script>
    @endif
    @if (session('error'))
        <script>fadeBox(@json(session('error')), true);</script>
    @endif
    <style>
        .cron-status-badge {
            display: inline-block;
            padding: 2px 8px;
            border-radius: 3px;
            font-size: 10px;
            font-weight: bold;
            text-transform: uppercase;
        }
        .cron-status-active {
            background-color: #0d2818;
            color: #2ecc71;
            border: 1px solid #1e5e3a;
        }
        .cron-status-inactive {
            background-color: #3b1111;
            color: #e74c3c;
            border: 1px solid #782626;
        }
    </style>

    <div id="resourcesettingscomponent" class="maincontent">
        <div id="planet" class="shortHeader">
            <h2>@lang('Cron tasks')</h2>
        </div>

        <div id="buttonz">
            <div class="header">
                <h2>@lang('Cron tasks')</h2>
            </div>
            <div class="content">
                <div class="buddylistContent" style="margin-bottom: 60px;">
                    <p class="box_highlight textCenter no_buddies">
                        @lang('Scheduled server tasks. Enable, disable or run tasks manually.')
                    </p>

                    @if (empty($tasks))
                        <p class="box_highlight textCenter no_buddies">@lang('No scheduled tasks found.')</p>
                    @else
                        <div class="group bborder" style="display: block; overflow-x: auto;">
                            <table class="defaultTable" style="width: 100%;">
                                <thead>
                                <tr>
                                    <th>@lang('Description')</th>
                                    <th>@lang('Command')</th>
                                    <th>@lang('Schedule')</th>
                                    <th>@lang('Next Run')</th>
                                    <th style="text-align: center;">@lang('Status')</th>
                                    <th style="text-align: center;">@lang('Actions')</th>
                                </tr>
                                </thead>
                                <tbody>
                                @foreach ($tasks as $task)
                                    <tr>
                                        <td><strong>{{ $task['description'] }}</strong></td>
                                        <td style="font-family: monospace; color: #8ec8f0; font-size: 11px;">{{ $task['command'] }}</td>
                                        <td>{{ $task['expression'] }}</td>
                                        <td>{{ $task['next_due'] }}</td>
                                        <td style="text-align: center;">
                                            @if ($task['enabled'])
                                                <span class="cron-status-badge cron-status-active">
                                                    🟢 @lang('Active')
                                                </span>
                                            @else
                                                <span class="cron-status-badge cron-status-inactive">
                                                    🔴 @lang('Disabled')
                                                </span>
                                            @endif
                                        </td>
                                        <td style="text-align: center;">
                                            <div style="display: inline-flex; gap: 6px; align-items: center; justify-content: center;">
                                                @if ($task['runnable'] && !empty($task['command']))
                                                    <form method="post" action="{{ route('admin.crontasks.toggle') }}" style="margin: 0;">
                                                        @csrf
                                                        <input type="hidden" name="command" value="{{ $task['command'] }}">
                                                        @if ($task['enabled'])
                                                            <button type="submit" class="btn_blue" style="color: #ff9999; font-size: 10px; padding: 2px 7px;"
                                                                    onclick="return confirm(@json(__('Deactivate this scheduled cron task?')));">
                                                                ⏸️ @lang('Disable')
                                                            </button>
                                                        @else
                                                            <button type="submit" class="btn_blue" style="color: #99ff99; font-size: 10px; padding: 2px 7px;"
                                                                    onclick="return confirm(@json(__('Reactivate this scheduled cron task?')));">
                                                                ▶️ @lang('Enable')
                                                            </button>
                                                        @endif
                                                    </form>

                                                    <form method="post" action="{{ route('admin.crontasks.run') }}" style="margin: 0;">
                                                        @csrf
                                                        <input type="hidden" name="command" value="{{ $task['command'] }}">
                                                        <button type="submit" class="btn_blue" style="font-size: 10px; padding: 2px 7px;"
                                                               onclick="return confirm(@json(__('Run this scheduled task now?')));">
                                                            ⚡ @lang('Run now')
                                                        </button>
                                                    </form>
                                                @else
                                                    —
                                                @endif
                                            </div>
                                        </td>
                                    </tr>
                                @endforeach
                                </tbody>
                            </table>
                        </div>
                    @endif
                </div>
            </div>
        </div>
    </div>

@endsection
