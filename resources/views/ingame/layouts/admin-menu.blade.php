@php /** @var OGame\Services\PlayerService $currentPlayer */ @endphp
<div id="adminbar">
    <style>
        #adminbar {
            background: #111 url('/img/admin/admin-menu-bg.jpg') repeat-x;
            font: normal 11px Tahoma, Arial, Helvetica, sans-serif;
            min-height: 32px;
            left: 0;
            padding: 0;
            top: 0;
            width: 100%;
            z-index: 3000;
            box-sizing: border-box;
        }

        #adminbar #mmoContent {
            min-height: 32px;
            margin: 0 auto;
            width: 100%;
            max-width: 100%;
            padding: 0 15px;
            box-sizing: border-box;
            display: flex;
            justify-content: space-between;
            align-items: center;
        }

        #adminbar #adminLogo {
            display: flex;
            align-items: center;
            height: 32px;
            padding: 0 15px 0 0;
            font-size: 13px;
            color: #f48406 !important;
            font-weight: bold;
            white-space: nowrap;
            flex-shrink: 0;
        }

        #adminbar #adminLogo span {
            font-size: 18px;
            vertical-align: middle;
        }

        #adminbar ul {
            list-style: none;
            margin: 0;
            padding: 0;
            display: flex;
            align-items: center;
            justify-content: flex-end;
            gap: 6px;
            flex-wrap: wrap;
        }

        #adminbar ul li {
            display: inline-flex;
            margin: 0;
        }

        #adminbar ul li a {
            color: #fff;
            background-color: #333;
            padding: 3px 8px;
            text-decoration: none;
            border-radius: 3px;
            font-size: 11px;
            white-space: nowrap;
        }

        #adminbar ul li a:hover, #adminbar ul li a.active  {
            background-color: #555;
        }
    </style>
    <div id="mmoContent">
        <div id="adminLogo">
            @if(!empty($isImpersonating))
                {{ __('t_ingame.admin.masquerading_as_user') }}
            @else
                {{ __('t_ingame.admin.server_admin') }}
            @endif
        </div>
        @if(!empty($isImpersonating) && !empty($impersonateLeaveUrl))
            <ul>
                <li>
                    <a href="{{ $impersonateLeaveUrl }}" class="active">
                        {{ __('t_ingame.admin.exit_masquerade') }}
                    </a>
                </li>
            </ul>
        @else
            <ul>
                <li><a class="{{(Request::is('admin/developer-shortcuts') ? 'active' : '') }}" href="{{ route('admin.developershortcuts.index') }}">{{ __('t_ingame.admin.dev_shortcuts') }}</a></li>
                <li><a class="{{(Request::is('admin/server-settings') ? 'active' : '') }}" href="{{ route('admin.serversettings.index') }}">{{ __('t_ingame.admin.server_settings') }}</a></li>
                <li><a class="{{(Request::is('admin/fleet-timing*') ? 'active' : '') }}" href="{{ route('admin.fleettiming.index') }}">{{ __('t_ingame.admin.fleet_timing') }}</a></li>
                <li><a class="{{(Request::is('admin/activity-logs*') ? 'active' : '') }}" href="{{ route('admin.activitylogs.index') }}">{{ __('t_ingame.admin.activity_logs') }}</a></li>
                <li><a class="{{(Request::is('admin/cron-tasks*') ? 'active' : '') }}" href="{{ route('admin.crontasks.index') }}">{{ __('t_ingame.admin.cron_tasks') }}</a></li>
                <li><a class="{{(Request::is('admin/rules') ? 'active' : '') }}" href="{{ route('admin.rules.index') }}">{{ __('t_ingame.admin.rules_legal') }}</a></li>
                <li><a class="{{(Request::is('admin/server-administration*') ? 'active' : '') }}" href="{{ route('admin.server-administration.index') }}">{{ __('t_ingame.admin.server_administration') }}</a></li>
                <li><a class="{{(Request::is('admin/modules*') ? 'active' : '') }}" href="{{ route('admin.modules.index') }}">{{ __('t_ingame.admin.modules') }}</a></li>
                <li><a class="{{(Request::is('admin/reset-universe*') ? 'active' : '') }}" href="{{ route('admin.reset-universe.index') }}" style="color: #ff6b6b; font-weight: bold;">⚠️ {{ __('Reset Univers') }}</a></li>
                @moduleSlot('admin.nav')
            </ul>
        @endif
    </div>
</div>
