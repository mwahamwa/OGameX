@include('ingame.shared.buddy.bbcode-parser')
@php
    $activeWars = $activeWars ?? collect();
    $jumpBeacons = $jumpBeacons ?? collect();
@endphp

<div class="section">
    <h3>
        <a id="link11" class="opened" onclick="manageTabs('link11');" href="javascript:void(0);" rel="allyData">
            <span>{{ __('t_ingame.alliance.your_alliance') }}</span>
        </a>
    </h3>
</div>
<div class="sectioncontent" id="allyData" style="display:block;">
    <div class="contentz">
        @php
            $allyClass = $alliance->alliance_class instanceof \OGame\Enums\AllianceClass
                ? $alliance->alliance_class
                : (\OGame\Enums\AllianceClass::tryFrom((int)$alliance->alliance_class) ?? \OGame\Enums\AllianceClass::NONE);
        @endphp
        <div class="sprite allianceclass large {{ $allyClass->getCssClass() }} tooltipHTML js_hideTipOnMobile" style="margin: 5px auto;" data-tooltip-title="{{ __('t_ingame.alliance.class_label') }} : {{ $allyClass !== \OGame\Enums\AllianceClass::NONE ? $allyClass->getName() : __('t_ingame.alliance.no_class') }}"></div>
        <table class="members bborder">
            <tbody>
            <tr class="alt">
                <td class="desc">{{ __('t_ingame.alliance.name') }}:</td>
                <td class="value"><span>{{ $alliance->alliance_name }}</span></td>
            </tr>
            <tr>
                <td class="desc">{{ __('t_ingame.alliance.tag') }}:</td>
                <td class="value"><span>{{ $alliance->alliance_tag }}</span></td>
            </tr>
            <tr class="alt">
                <td class="desc">{{ __('t_ingame.alliance.created') }}:</td>
                <td class="value"><span>{{ $alliance->created_at->format('d.m.Y') }}</span></td>
            </tr>
            <tr>
                <td class="desc">{{ __('t_ingame.alliance.member') }}:</td>
                <td class="value"><span>{{ $members->count() }}</span></td>
            </tr>
            <tr class="alt">
                <td class="desc">{{ __('t_ingame.alliance.class_label') }}:</td>
                <td class="value alliance_class small {{ $allyClass->getCssClass() }}">
                    @if($allyClass !== \OGame\Enums\AllianceClass::NONE)
                        <span>{{ $allyClass->getName() }}</span>
                    @else
                        <span>{{ __('t_ingame.alliance.no_class') }}</span>
                    @endif
                    @if($member && ($member->isFounder() || $member->hasPermission(\OGame\Models\AllianceRank::PERMISSION_MANAGE_CLASSES)))
                        <a href="javascript:void(0);" onclick="$('#tab-ally .classselection').trigger('click');" class="btn_blue" style="margin-left: 10px; padding: 2px 8px; font-size: 11px;">
                            {{ $allyClass === \OGame\Enums\AllianceClass::NONE ? __('t_ingame.alliance.choose_class_free') : __('t_ingame.alliance.change_class') }}
                        </a>
                    @endif
                </td>
            </tr>
            <tr>
                <td class="desc">{{ __('t_ingame.alliance.your_rank') }}:</td>
                <td class="value">
                    <span>
                        @if($member->rank)
                            {{ $member->rank->name }}
                        @elseif($alliance->founder_user_id === auth()->id())
                            {{ $alliance->founder_rank_name }}
                        @else
                            {{ $alliance->newcomer_rank_name }}
                        @endif
                    </span>
                </td>
            </tr>
            @if($alliance->homepage_url)
            <tr class="alt">
                <td class="desc">{{ __('t_ingame.alliance.homepage') }}:</td>
                <td class="value">
                    <span>
                        <a href="{{ $alliance->homepage_url }}" target="_blank" rel="noopener noreferrer">{{ $alliance->homepage_url }}</a>
                    </span>
                </td>
            </tr>
            @endif
            </tbody>
        </table>

        @if($member && !$member->isFounder())
            <div class="h10"></div>
            <p style="padding: 0 10px; font-size: 11px; color: #999;">{{ __('t_ingame.alliance.leave_wait_warning') }}</p>
            <a class="leaveAllianceOverview action btn_blue" style="margin: 10px;" href="javascript:void(0);">{{ __('t_ingame.alliance.leave_btn') }}</a>
        @endif
        <div class="h10"></div>
    </div>
    <div class="footer"></div>
</div>

<div class="section">
    <h3>
        <a id="link12" class="closed" onclick="manageTabs('link12');" rel="allyMemberlist" href="javascript:void(0);"><span>{{ __('t_ingame.alliance.member_list') }}</span></a>
    </h3>
</div>
<div class="sectioncontent" id="allyMemberlist" style="display:none;">
    <div class="contentz">
        <table class="members zebra bborder" cellpadding="0" cellspacing="0" id="member-list">
            <thead>
                <tr>
                    <th class="header">
                        <a href="javascript:void(0);">{{ __('t_ingame.alliance.col_name') }}</a>
                    </th>
                    <th style="width: 24px;"></th>
                    <th class="header">
                        <a href="javascript:void(0);">{{ __('t_ingame.alliance.col_rank') }}</a>
                    </th>
                    <th class="header">
                        <a href="javascript:void(0);">{{ __('t_ingame.alliance.highscore') }}</a>
                    </th>
                    <th class="header">
                        <a href="javascript:void(0);">{{ __('t_ingame.alliance.col_coords') }}</a>
                    </th>
                    <th class="header">
                        <a href="javascript:void(0);">{{ __('t_ingame.alliance.col_joined') }}</a>
                    </th>
                    @if($member->hasPermission(\OGame\Models\AllianceRank::PERMISSION_SEE_MEMBER_ONLINE_STATUS))
                    <th class="header">
                        <a href="javascript:void(0);">{{ __('t_ingame.alliance.col_online') }}</a>
                    </th>
                    @endif
                    <th>{{ __('t_ingame.alliance.col_function') }}</th>
                </tr>
            </thead>
            <tbody>
            @forelse($members as $allianceMember)
                <tr class="{{ $loop->iteration % 2 == 0 ? 'alt' : '' }}" data-user-id="{{ $allianceMember->user_id }}">
                    <td>
                        <span>{{ $allianceMember->user->username }}</span>
                    </td>
                    <td style="text-align: center;">
                        @if($allianceMember->user->character_class)
                            @php
                                $charClass = $allianceMember->user->character_class instanceof \OGame\Enums\CharacterClass
                                    ? $allianceMember->user->character_class
                                    : \OGame\Enums\CharacterClass::tryFrom((int)$allianceMember->user->character_class);
                            @endphp
                            @if($charClass)
                                <span class="sprite characterclass small {{ $charClass->getMachineName() }}" title="{{ $charClass->getName() }}"></span>
                            @endif
                        @endif
                    </td>
                    <td>
                        @if($alliance->founder_user_id === $allianceMember->user_id)
                            {{ $alliance->founder_rank_name }}
                        @elseif($member->hasPermission(\OGame\Models\AllianceRank::PERMISSION_MANAGE_ALLY))
                            <select class="w100" id="{{ $allianceMember->user_id }}" name="memberRanks[{{ $allianceMember->user_id }}]" data-user-id="{{ $allianceMember->user_id }}">
                                <option value="">{{ $alliance->newcomer_rank_name }}</option>
                                @foreach($ranks as $rank)
                                    <option value="{{ $rank->id }}" {{ $allianceMember->rank_id == $rank->id ? 'selected="selected"' : '' }}>
                                        {{ $rank->name }}
                                    </option>
                                @endforeach
                            </select>
                        @else
                            {{ $allianceMember->rank ? $allianceMember->rank->name : $alliance->newcomer_rank_name }}
                        @endif
                    </td>
                    <td class="member_score">
                        @if($allianceMember->user->highscore && $allianceMember->user->highscore->general_rank)
                            <a href="{{ route('highscore.index', ['category' => 1, 'type' => 0]) }}">{{ $allianceMember->user->highscore->general_rank }}</a>
                        @else
                            -
                        @endif
                    </td>
                    <td>
                        @php
                            $planet = \OGame\Models\Planet::where('user_id', $allianceMember->user_id)->first();
                        @endphp
                        @if($planet)
                            <span class="dark_highlight_tablet"><a href="{{ route('galaxy.index', ['galaxy' => $planet->galaxy, 'system' => $planet->system]) }}">[{{ $planet->galaxy }}:{{ $planet->system }}:{{ $planet->planet }}]</a></span>
                        @else
                            -
                        @endif
                    </td>
                    <td>{{ $allianceMember->joined_at->format('d.m.Y H:i:s') }}</td>
                    @if($member->hasPermission(\OGame\Models\AllianceRank::PERMISSION_SEE_MEMBER_ONLINE_STATUS))
                    <td>
                        @if($allianceMember->user->isOnline())
                            <span class="undermark">On</span>
                        @elseif($allianceMember->user->last_login)
                            <span class="overmark">{{ $allianceMember->user->last_login->diffForHumans(null, true, true) }}</span>
                        @else
                            <span class="overmark">Off</span>
                        @endif
                    </td>
                    @endif
                    <td>
                        @if($alliance->founder_user_id !== $allianceMember->user_id)
                            @if($member->hasPermission(\OGame\Models\AllianceRank::PERMISSION_KICK_USER))
                                <a href="#" class="kick-member icon_link tooltip" data-user-id="{{ $allianceMember->user_id }}" data-username="{{ $allianceMember->user->username }}" title="{{ __('t_ingame.alliance.kick_tooltip') }}">
                                    <span class="icon icon_against"></span>
                                </a>
                            @endif
                            <a href="{{ route('messages.index', ['category' => 1, 'user_id' => $allianceMember->user_id]) }}" class="sendMail tooltip" title="{{ __('t_ingame.alliance.write_msg_tooltip') }}">
                                <span class="icon icon_chat"></span>
                            </a>
                        @endif
                    </td>
                </tr>
            @empty
                <tr>
                    <td colspan="8" style="text-align: center;">{{ __('t_ingame.alliance.no_members') }}</td>
                </tr>
            @endforelse
            </tbody>
            @if($member->hasPermission(\OGame\Models\AllianceRank::PERMISSION_MANAGE_ALLY))
            <tfoot>
                <tr>
                    <td colspan="8" align="right">
                        <a class="assignRank action btn_blue float_right">{{ __('t_ingame.alliance.assign_rank_btn') }}</a>
                    </td>
                </tr>
            </tfoot>
            @endif
        </table>
        <div class="h10"></div>
    </div>
    <div class="footer"></div>
</div>

<div class="section">
    <h3>
        <a id="link13" class="closed" onclick="manageTabs('link13');" rel="allyInternText" href="javascript:void(0);">
            <span>{{ __('t_ingame.alliance.internal_area') }}</span>
        </a>
    </h3>
</div>
<div class="sectioncontent" id="allyInternText" style="display:none;">
    <div class="contentz">
        <div id="allyInternTextBB" class="bborder">
            {{ $alliance->internal_text ?? '' }}
        </div>
        <div class="h10"></div>
    </div>
    <div class="footer"></div>
</div>

<div class="section">
    <h3>
        <a id="link14" class="closed" onclick="manageTabs('link14');" rel="allyExternText" href="javascript:void(0);">
            <span>{{ __('t_ingame.alliance.external_area') }}</span>
        </a>
    </h3>
</div>
<div class="sectioncontent" id="allyExternText" style="display:none;">
    <div class="contentz">
        <div id="allyExternTextBB" class="bborder">
            {{ $alliance->external_text ?? '' }}
        </div>
        <div class="h10"></div>
    </div>
    <div class="footer"></div>
</div>

<div class="section">
    <h3>
        <a id="link15" class="closed" onclick="manageTabs('link15');" rel="allyWars" href="javascript:void(0);">
            <span>{{ __('t_ingame.alliance.wars_diplomacy') }} ({{ $activeWars->count() }})</span>
        </a>
    </h3>
</div>
<div class="sectioncontent" id="allyWars" style="display:none;">
    <div class="contentz">
        <div class="bborder" style="padding: 10px;">
            <h4 style="color: #ffd700; margin-top: 0;">{{ __('t_ingame.alliance.active_wars') }}</h4>
            @if ($activeWars->isEmpty())
                <p style="color: #8f99a8;">{{ __('t_ingame.alliance.no_active_wars') }}</p>
            @else
                <table class="members bborder" style="width: 100%; margin-bottom: 15px;">
                    <thead>
                        <tr class="alt">
                            <th>{{ __('t_ingame.alliance.war_enemy') }}</th>
                            <th>{{ __('t_ingame.alliance.war_status') }}</th>
                            <th>{{ __('t_ingame.alliance.war_damage_dealt') }}</th>
                            <th>{{ __('t_ingame.alliance.war_losses_taken') }}</th>
                            <th>{{ __('t_ingame.alliance.war_loot') }}</th>
                            <th>{{ __('t_ingame.alliance.war_actions') }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($activeWars as $war)
                            @php
                                $isAttacker = $war->attacker_alliance_id === $alliance->id;
                                $enemyAlliance = $isAttacker ? $war->defenderAlliance : $war->attackerAlliance;
                                $myDamage = $isAttacker ? $war->attacker_damage_points : $war->defender_damage_points;
                                $enemyDamage = $isAttacker ? $war->defender_damage_points : $war->attacker_damage_points;
                                $myLoot = $isAttacker ? ($war->attacker_raided_metal + $war->attacker_raided_crystal + $war->attacker_raided_deuterium) : ($war->defender_raided_metal + $war->defender_raided_crystal + $war->defender_raided_deuterium);
                            @endphp
                            <tr>
                                <td style="font-weight: bold; color: #ff5555;">[{{ $enemyAlliance->alliance_tag ?? '???' }}] {{ $enemyAlliance->alliance_name ?? '' }}</td>
                                <td><span style="color: #62d6ff;">{{ $war->status }}</span></td>
                                <td style="color: #38e892; font-weight: bold;">{{ number_format($myDamage) }} pts</td>
                                <td style="color: #ff4d4d;">{{ number_format($enemyDamage) }} pts</td>
                                <td style="color: #ffd700;">{{ number_format($myLoot) }}</td>
                                <td>
                                    <form action="{{ route('alliance.war.ceasefire') }}" method="POST" style="margin: 0; display: inline;">
                                        @csrf
                                        <input type="hidden" name="war_id" value="{{ $war->id }}">
                                        <button type="submit" class="btn_blue" style="padding: 3px 8px; font-size: 10px; cursor: pointer;">{{ __('t_ingame.alliance.war_ceasefire_btn') }}</button>
                                    </form>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            @endif

            <hr style="border: 0; border-top: 1px solid #232b35; margin: 15px 0;">

            <h4 style="color: #ff8e42; margin-top: 0;">{{ __('t_ingame.alliance.war_declare_heading') }}</h4>
            <form action="{{ route('alliance.war.declare') }}" method="POST" style="display: flex; gap: 8px; align-items: center; flex-wrap: wrap;">
                @csrf
                <select name="target_alliance_id" style="padding: 4px; background: #161d26; color: #fff; border: 1px solid #283342; border-radius: 3px;">
                    @foreach (\OGame\Models\Alliance::where('id', '!=', $alliance->id)->orderBy('alliance_name')->get() as $otherAlly)
                        <option value="{{ $otherAlly->id }}">[{{ $otherAlly->alliance_tag }}] {{ $otherAlly->alliance_name }}</option>
                    @endforeach
                </select>
                <input type="text" name="reason" placeholder="{{ __('t_ingame.alliance.war_reason_placeholder') }}" style="padding: 4px 8px; background: #161d26; color: #fff; border: 1px solid #283342; border-radius: 3px; flex-grow: 1; min-width: 200px;">
                <button type="submit" class="btn_blue" style="padding: 5px 12px; cursor: pointer;">{{ __('t_ingame.alliance.war_declare_btn') }}</button>
            </form>
        </div>
        <div class="h10"></div>
    </div>
    <div class="footer"></div>
</div>

<div class="section">
    <h3>
        <a id="link16" class="closed" onclick="manageTabs('link16');" rel="allyBeacons" href="javascript:void(0);">
            <span>{{ __('t_ingame.alliance.jump_beacon_network') }} ({{ $jumpBeacons->count() }})</span>
        </a>
    </h3>
</div>
<div class="sectioncontent" id="allyBeacons" style="display:none;">
    <div class="contentz">
        <div class="bborder" style="padding: 10px;">
            <p style="color: #8f99a8; font-size: 11px;">
                {{ __('t_ingame.alliance.jump_beacon_desc') }}
            </p>
            @if ($jumpBeacons->isEmpty())
                <p style="color: #ff8e42;">{{ __('t_ingame.alliance.jump_beacon_empty') }}</p>
            @else
                <table class="members bborder" style="width: 100%; margin-bottom: 12px;">
                    <thead>
                        <tr class="alt">
                            <th>{{ __('t_ingame.alliance.jump_beacon_planet') }}</th>
                            <th>{{ __('t_ingame.alliance.jump_beacon_coords') }}</th>
                            <th>{{ __('t_ingame.alliance.jump_beacon_level') }}</th>
                            <th>{{ __('t_ingame.alliance.jump_beacon_range') }}</th>
                            <th>{{ __('t_ingame.alliance.jump_beacon_bonus') }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($jumpBeacons as $beacon)
                            <tr>
                                <td style="font-weight: bold; color: #fff;">{{ $beacon->planet->name ?? __('t_ingame.alliance.planet_fallback') }}</td>
                                <td style="color: #62d6ff;">[{{ $beacon->planet->galaxy ?? 1 }}:{{ $beacon->planet->system ?? 1 }}:{{ $beacon->planet->planet ?? 1 }}]</td>
                                <td>{{ __('t_ingame.alliance.level_prefix') }} {{ $beacon->level }}</td>
                                <td>&plusmn;{{ __('t_ingame.alliance.jump_beacon_systems', ['range' => $beacon->range_systems]) }}</td>
                                <td style="color: #38e892; font-weight: bold;">{{ __('t_ingame.alliance.jump_beacon_speed_bonus', ['pct' => $beacon->speed_bonus_percent]) }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            @endif

            <form action="{{ route('alliance.beacon.deploy') }}" method="POST" style="margin-top: 10px;">
                @csrf
                <button type="submit" class="btn_blue" style="padding: 6px 14px; cursor: pointer;">
                    {{ __('t_ingame.alliance.jump_beacon_deploy_btn') }}
                </button>
            </form>
        </div>
        <div class="h10"></div>
    </div>
    <div class="footer"></div>
</div>


<script type="text/javascript">
    var kickConfirmTemplate = @json(__('t_ingame.alliance.confirm_kick'));

    $(document).ready(function() {
        // Initialize dropdowns for rank selection
        $('select').ogameDropDown(undefined, true);

        // Bind assignRank button
        $('.assignRank').on('click', function(e) {
            e.preventDefault();
            var memberRanks = {};
            $('select[name^="memberRanks"]').each(function() {
                memberRanks[$(this).attr('id')] = $(this).val();
            });

            $.post('{{ route('alliance.members.assign-rank') }}', {
                memberRanks: memberRanks,
                _token: alliance.token
            })
            .done(function(response) {
                if (response.status === 'success') {
                    fadeBox(response.message || @json(__('t_ingame.alliance.msg_ranks_assigned')), false);
                } else {
                    fadeBox(response.message || @json(__('t_ingame.alliance.msg_assign_error')), true);
                }
            })
            .fail(function(xhr) {
                var response = xhr.responseJSON || {};
                fadeBox(response.message || @json(__('t_ingame.alliance.msg_error')), true);
            });
        });

        // Handle kick member
        $('.kick-member').on('click', function(e) {
            e.preventDefault();
            var userId = $(this).data('user-id');
            var username = $(this).data('username');

            if (confirm(kickConfirmTemplate.replace(':username', username))) {
                $.post('{{ route('alliance.members.kick') }}', {
                    user_id: userId,
                    _token: alliance.token
                })
                .done(function(response) {
                    if (response.status === 'success') {
                        fadeBox(response.message, false);
                        $('tr[data-user-id="' + userId + '"]').fadeOut(400, function() {
                            $(this).remove();
                        });
                    } else {
                        fadeBox(response.message || @json(__('t_ingame.alliance.msg_kick_error')), true);
                    }
                })
                .fail(function(xhr) {
                    var response = xhr.responseJSON || {};
                    fadeBox(response.message || @json(__('t_ingame.alliance.msg_error')), true);
                });
            }
        });

        // Prevent default on header links
        $('table#member-list th a').bind('click', function (e) {
            e.preventDefault();
        });

        // Parse BBCode when Internal/External text sections are opened
        $('a[rel="allyInternText"]').on('click', function() {
            setTimeout(function() {
                var $element = $('#allyInternTextBB');
                if ($element.length && !$element.data('bbcode-parsed')) {
                    var bbcodeText = $element.text().trim();
                    if (bbcodeText && typeof window.buddyBBCodeParser === 'function') {
                        $element.html(window.buddyBBCodeParser(bbcodeText));
                        $element.data('bbcode-parsed', true);
                    }
                }
            }, 10);
        });

        $('a[rel="allyExternText"]').on('click', function() {
            setTimeout(function() {
                var $element = $('#allyExternTextBB');
                if ($element.length && !$element.data('bbcode-parsed')) {
                    var bbcodeText = $element.text().trim();
                    if (bbcodeText && typeof window.buddyBBCodeParser === 'function') {
                        $element.html(window.buddyBBCodeParser(bbcodeText));
                        $element.data('bbcode-parsed', true);
                    }
                }
            }, 10);
        });

        // Leave alliance handler
        $('.leaveAllianceOverview').on('click', function(e) {
            e.preventDefault();

            errorBoxDecision(
                "{{ __('t_ingame.shared.caution') }}",
                "{{ __('t_ingame.alliance.confirm_leave') }}",
                "{{ __('t_ingame.shared.yes') }}",
                "{{ __('t_ingame.shared.no') }}",
                function() {
                    alliance.loadingIndicator.show();
                    $.ajax({
                        url: '{{ route('alliance.action') }}',
                        type: 'POST',
                        data: {
                            action: 'leave_alliance',
                            _token: alliance.token
                        },
                        success: function(response) {
                            alliance.loadingIndicator.hide();
                            if (response.status === 'success') {
                                fadeBox(response.message, false);
                                // Reload the page after leaving
                                setTimeout(function() {
                                    window.location.reload();
                                }, 1500);
                            } else {
                                fadeBox(response.message || @json(__('t_ingame.alliance.msg_leave_error')), true);
                            }
                            if (response.newAjaxToken) {
                                alliance.updateToken(response.newAjaxToken);
                            }
                        },
                        error: function(xhr) {
                            alliance.loadingIndicator.hide();
                            var errorMessage = @json(__('t_ingame.alliance.msg_leave_error'));
                            if (xhr.responseJSON && xhr.responseJSON.message) {
                                errorMessage = xhr.responseJSON.message;
                            }
                            fadeBox(errorMessage, true);
                        }
                    });
                }
            );
        });
    });
</script>
