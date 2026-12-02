<div id="content">
    <div>
        <script type="text/javascript">
            var currentCategory = 2;
            var currentType = {{ $highscoreCurrentType }};
            var searchPosition = {{ $currentUserAllianceId ?? 0 }};
            var site = {{ $highscoreCurrentPage }};
            var searchSite = {{ $highscoreCurrentPage }};
            var resultsPerPage = 100;
            var searchRelId = {{ $currentUserAllianceId ?? 'null' }};
        </script>

        <div class="pagebar">
            @if ($highscoreCurrentPage > 1)
                <a href="javascript:void(0);" class="" onclick="ajaxCall('{{ route('highscore.ajax', ['page' => 1, 'type' => $highscoreCurrentType, 'category' => 2]) }}', '#stat_list_content', initHighscoreContent); return false;">«</a>&nbsp;
            @endif
            @for ($i = 1; $i <= ceil($highscoreAllianceAmount / 100); $i++)
                @if ($highscoreCurrentPage == $i)
                    <span class=" activePager">{{ $i }}</span>
                @else
                    <a href="javascript:void(0);" class="" onclick="ajaxCall('{{ route('highscore.ajax', ['page' => $i, 'type' => $highscoreCurrentType, 'category' => 2]) }}', '#stat_list_content', initHighscoreContent); return false;">
                        {{ $i }}
                    </a>
                @endif
                &nbsp;
            @endfor
            @if ($highscoreCurrentPage < ceil($highscoreAllianceAmount / 100))
                <a href="javascript:void(0);" class="" onclick="ajaxCall('{{ route('highscore.ajax', ['page' => ceil($highscoreAllianceAmount / 100), 'type' => $highscoreCurrentType, 'category' => 2]) }}', '#stat_list_content', initHighscoreContent); return false;">»</a>
            @endif
        </div>
        <div class="highscoreHeaderBar">
            <div id="highscoreHeadline">
                @if(in_array($highscoreCurrentType, [3, 5, 6, 4]))
                    {{ __('t_ingame.highscore.show_military_points') }}
                @elseif($highscoreCurrentType == 1)
                    {{ __('t_ingame.highscore.show_economy_points') }}
                @elseif($highscoreCurrentType == 2)
                    {{ __('t_ingame.highscore.show_research_points') }}
                @elseif($highscoreCurrentType == 8)
                    {{ __('t_ingame.highscore.show_lifeform_points') }}
                @else
                    {{ __('t_ingame.highscore.points') }}
                @endif
            </div>
            <select class="changeSite fright">
                @if($currentUserAllianceId)
                    <option value="{{ $highscoreCurrentAlliancePage }}">{{ __('t_ingame.highscore.own_position') }}</option>
                @endif
                @for ($i = 1; $i <= ceil($highscoreAllianceAmount / 100); $i++)
                    <option {{ $i == $highscoreCurrentPage ? 'selected="selected"' : '' }} value="{{ $i }}"> {{ ((($i-1) * 100) + 1)  }} - {{ $i * 100 }}</option>
                @endfor
            </select>
        </div>

        <table id="ranks" class="allyHighscore">
            <thead>
            <tr>
                <td class="position">
                    {{ __('t_ingame.highscore.position') }}
                </td>
                <td class="movement"></td>
                <td class="name">
                    {{ __('t_ingame.highscore.alliance') }}
                </td>
                <td class="member_count" align="center">
                    {{ __('t_ingame.highscore.member') }}
                </td>
                <td align="center" class="score tooltip js_hideTipOnMobile" title="{{ __('t_ingame.highscore.average_points') }}">
                    @if($highscoreCurrentType == 0)
                        {{ __('t_ingame.highscore.points') }}
                    @elseif($highscoreCurrentType == 1)
                        {{ __('t_ingame.highscore.economy') }}
                    @elseif($highscoreCurrentType == 2)
                        {{ __('t_ingame.highscore.research') }}
                    @elseif($highscoreCurrentType == 3)
                        {{ __('t_ingame.highscore.military') }}
                    @elseif($highscoreCurrentType == 8)
                        {{ __('t_ingame.highscore.lifeform') }}
                    @elseif($highscoreCurrentType == 7)
                        {{ __('t_ingame.highscore.honour_points') }}
                    @else
                        {{ __('t_ingame.highscore.points') }}
                    @endif
                </td>
            </tr>
            </thead>
            <tbody>
            @forelse ($highscoreAlliances as $highscoreAlliance)
                <tr class="{{ $highscoreAlliance['id'] == $currentUserAllianceId ? 'myrank' : '' }} {{ $highscoreAlliance['rank'] % 2 == 0 ? 'alt' : '' }}" id="position{{ $highscoreAlliance['id'] }}">
                    <td class="position">
                        @if ($highscoreAlliance['rank'] >= 1 && $highscoreAlliance['rank'] <= 3)
                            <div class="highscorePositionIcon position{{ $highscoreAlliance['rank'] }}"></div>
                        @else
                            {{ $highscoreAlliance['rank'] }}
                        @endif
                    </td>

                    <td class="movement">
                        <img src="/img/icons/ea5bf2cc93e52e22e3c1b80c7f7563.gif" alt="stay">
                    </td>

                    <td class="name">
                        @if (!empty($highscoreAlliance['alliance_class_css']) && $highscoreAlliance['alliance_class_id'] > 0)
                            <allianceclass-icon {{ $highscoreAlliance['alliance_class_css'] }} sq20 class="tooltip fleft js_hideTipOnMobile" style="margin: 2px 6px 0 0;" title="{{ $highscoreAlliance['alliance_class_name'] }}"></allianceclass-icon>
                        @endif
                        <div class="ally-name">
                            <span>{{ $highscoreAlliance['name'] }}</span>
                        </div>
                        <div class="ally-tag">
                            <a href="{{ route('alliance.info', ['alliance_id' => $highscoreAlliance['id']]) }}" target="_blank" class="txt_link">[{{ $highscoreAlliance['tag'] }}]</a>
                        </div>
                    </td>

                    <td class="member_count" align="center">
                        <a href="javascript:void(0);" class="tooltipRel js_hideTipOnMobile txt_link" rel="allianceMembers{{ $highscoreAlliance['id'] }}">
                            {{ $highscoreAlliance['member_count'] }}
                        </a>
                        <div id="allianceMembers{{ $highscoreAlliance['id'] }}" style="display: none;" class="htmlTooltip">
                            <h1>{{ $highscoreAlliance['name'] }} [{{ $highscoreAlliance['tag'] }}]</h1>
                            <div class="splitLine"></div>
                            <div style="padding: 6px 0; display: flex; align-items: center; gap: 8px;">
                                <span style="color: #848484;">{{ __('t_ingame.alliance.class_label') }}:</span>
                                @if (!empty($highscoreAlliance['alliance_class_css']) && $highscoreAlliance['alliance_class_id'] > 0)
                                    <allianceclass-icon {{ $highscoreAlliance['alliance_class_css'] }} sq20 style="display: inline-block; vertical-align: middle;"></allianceclass-icon>
                                    <span style="font-weight: bold; color: #fff;">{{ $highscoreAlliance['alliance_class_name'] }}</span>
                                @else
                                    <span style="color: #6f9fc8;">{{ __('t_ingame.alliance.no_class') }}</span>
                                @endif
                            </div>
                            <div class="splitLine"></div>
                            <div style="font-weight: bold; margin-bottom: 5px; color: #fff;">
                                {{ __('t_ingame.highscore.member') }} ({{ $highscoreAlliance['member_count'] }}):
                            </div>
                            <ul style="max-height: 220px; overflow-y: auto; margin: 0; padding-left: 18px; text-align: left; list-style: square;">
                                @forelse ($highscoreAlliance['members'] as $member)
                                    <li style="padding: 2px 0;">
                                        <span style="color: #fff;">{{ $member['name'] }}</span>
                                        @if (!empty($member['rank_name']))
                                            <span style="color: #6f9fc8; font-size: 10px;">({{ $member['rank_name'] }})</span>
                                        @endif
                                    </li>
                                @empty
                                    <li style="color: #848484;">-</li>
                                @endforelse
                            </ul>
                        </div>
                    </td>

                    <td class="score">
                        {{ $highscoreAlliance['points_formatted'] }}
                        <div class="small">ø{{ $highscoreAlliance['average_points_formatted'] }}</div>
                    </td>
                </tr>
            @empty
                <tr>
                    <td colspan="5" style="text-align: center;">{{ __('t_ingame.highscore.no_alliances_found') }}</td>
                </tr>
            @endforelse
            </tbody>
        </table>

        <script type="text/javascript">
            $(document).ready(function(){
                initHighscoreContent();
                initHighscore();
                initTooltips();
            });
        </script>
        <div class="pagebar">
            <a href="javascript:void(0);" class="scrollToTop">{{ __('t_ingame.layout.back_to_top') }}</a>
            &nbsp;
            @if ($highscoreCurrentPage > 1)
                <a href="javascript:void(0);" class="" onclick="ajaxCall('{{ route('highscore.ajax', ['page' => 1, 'type' => $highscoreCurrentType, 'category' => 2]) }}', '#stat_list_content'); return false;">«</a>&nbsp;
            @endif
            @for ($i = 1; $i <= ceil($highscoreAllianceAmount / 100); $i++)
                @if ($highscoreCurrentPage == $i)
                    <span class=" activePager">{{ $i }}</span>
                @else
                    <a href="javascript:void(0);" class="" onclick="ajaxCall('{{ route('highscore.ajax', ['page' => $i, 'type' => $highscoreCurrentType, 'category' => 2]) }}', '#stat_list_content'); return false;">
                        {{ $i }}
                    </a>
                @endif
                &nbsp;
            @endfor
            @if ($highscoreCurrentPage < ceil($highscoreAllianceAmount / 100))
                <a href="javascript:void(0);" class="" onclick="ajaxCall('{{ route('highscore.ajax', ['page' => ceil($highscoreAllianceAmount / 100), 'type' => $highscoreCurrentType, 'category' => 2]) }}', '#stat_list_content'); return false;">»</a>
            @endif
        </div>
    </div>
</div>
