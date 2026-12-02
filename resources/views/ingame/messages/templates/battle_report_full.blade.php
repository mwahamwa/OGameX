@php /** @var array<OGame\GameObjects\Models\ShipObject> $military_objects */ @endphp
@php /** @var array<OGame\GameObjects\Models\ShipObject> $civil_objects */ @endphp
@php /** @var array<OGame\GameObjects\Models\DefenseObject> $defense_objects */ @endphp
@php /** @var array<OGame\GameObjects\Models\Units\UnitCollection> $attacker_units_start */ @endphp
@php /** @var array<OGame\GameObjects\Models\Units\UnitCollection> $defender_units_start */ @endphp
@php /** @var array<OGame\GameMissions\BattleEngine\Models\BattleResultRound> $rounds */ @endphp

<div id="messagedetails">
<div class="detail_msg_head">
    <span class="msg_title new blue_txt"><span class="middlemark">{{ __('t_ingame.messages.battle_report') }} {{ $defender_planet_name }} <figure
                    class="planetIcon {{ ($defender_planet_type_id ?? 1) === 3 ? 'moon' : 'planet' }} tooltip js_hideTipOnMobile" data-tooltip-title="{{ ($defender_planet_type_id ?? 1) === 3 ? __('t_ingame.fleet.moon') : __('t_ingame.messages.battle_planet') }}"></figure> <a
                    href="{{ $defender_planet_link }}"
                    class="txt_link">[{{ $defender_planet_coords }}]</a></span></span>
    <span class="msg_date fright">{{ $report_datetime }}</span>
    <br>
    <span class="msg_sender_label">{{ __('t_ingame.messages.battle_from') }}:</span>
    <span class="msg_sender">{{ __('t_ingame.messages.battle_fleet_command') }}</span>
    @if (!empty($message_id))
    <div class="msg_actions clearfix">
        <a href="{{ route('messages.share.overlay', ['messageId' => $message_id]) }}"
           data-overlay-title="{{ __('t_ingame.messages.battle_share') }}" title="{{ __('t_ingame.messages.battle_share') }}"
           class="icon_nf_link fleft overlay tooltip js_hideTipOnMobile"
        >
            <span class="icon_nf icon_share tooltip js_hideTipOnMobile"
                  title="{{ __('t_ingame.messages.battle_share') }}"></span>
        </a>
        <a href="{{ route('fleet.index', ['galaxy' => $defender_galaxy ?? 1, 'system' => $defender_system ?? 1, 'position' => $defender_position ?? 1, 'type' => $defender_planet_type_id ?? 1, 'mission' => 1]) }}" class="icon_nf_link fleft">
            <span class="icon_nf icon_attack tooltip js_hideTipOnMobile" title="{{ __('t_ingame.messages.battle_attack') }}"></span>
        </a>
        <a href="#" onClick="sendShipsWithPopup(6,{{ (int) ($defender_galaxy ?? 1) }},{{ (int) ($defender_system ?? 1) }},{{ (int) ($defender_position ?? 1) }},{{ (int) ($defender_planet_type_id ?? 1) }},0); return false;" class="icon_nf_link fleft">
            <span class="icon_nf icon_espionage tooltip js_hideTipOnMobile" title="{{ __('t_ingame.messages.battle_espionage') }}"></span>
        </a>
        <a href="javascript:void(0);" class="icon_nf_link fright">
            <span class="icon_nf icon_refuse js_actionKillDetail tooltip js_hideTipOnMobile"
                  title="{{ __('t_ingame.messages.battle_delete') }}"></span>
        </a>
    </div>
    @endif
</div>

<div class="rawMessageData" data-raw-messagetype="25" data-raw-timestamp="1723394617"
     data-raw-date="2024-08-11T16:43:37.000Z" data-raw-hashcode="cr-en-255-5b67379a1bc25465e7e7692d01afc560e85eda30"
     data-raw-coords="2:3:11"
     data-raw-defenderspaceobject="{&quot;id&quot;:33643427,&quot;type&quot;:&quot;planet&quot;,&quot;name&quot;:&quot;Destroyed Planet&quot;,&quot;coordinates&quot;:{&quot;galaxy&quot;:2,&quot;system&quot;:3,&quot;position&quot;:11},&quot;owner&quot;:{&quot;type&quot;:&quot;player&quot;,&quot;id&quot;:102489,&quot;name&quot;:&quot;Lieutenant Cupid&quot;,&quot;alliance&quot;:null,&quot;rankId&quot;:&quot;rank_starlord3&quot;,&quot;status&quot;:[],&quot;classId&quot;:1}}"
     data-raw-fleets="[{&quot;side&quot;:&quot;defender&quot;,&quot;fleetId&quot;:0,&quot;player&quot;:{&quot;type&quot;:&quot;player&quot;,&quot;id&quot;:102489,&quot;name&quot;:&quot;Lieutenant Cupid&quot;,&quot;alliance&quot;:null,&quot;rankId&quot;:&quot;rank_starlord3&quot;,&quot;status&quot;:[],&quot;classId&quot;:1},&quot;spaceObject&quot;:{&quot;id&quot;:33643427,&quot;name&quot;:&quot;Destroyed Planet&quot;,&quot;type&quot;:&quot;planet&quot;,&quot;coordinates&quot;:{&quot;galaxy&quot;:2,&quot;system&quot;:3,&quot;position&quot;:11}},&quot;combatResearchPercentage&quot;:[{&quot;id&quot;:109,&quot;percentage&quot;:130},{&quot;id&quot;:110,&quot;percentage&quot;:120},{&quot;id&quot;:111,&quot;percentage&quot;:140}],&quot;combatTechnologies&quot;:[{&quot;technologyId&quot;:401,&quot;amount&quot;:1},{&quot;technologyId&quot;:402,&quot;amount&quot;:1},{&quot;technologyId&quot;:404,&quot;amount&quot;:1}]},{&quot;side&quot;:&quot;attacker&quot;,&quot;fleetId&quot;:4492924,&quot;player&quot;:{&quot;type&quot;:&quot;player&quot;,&quot;id&quot;:115473,&quot;name&quot;:&quot;Commodore Taurus&quot;,&quot;alliance&quot;:{&quot;id&quot;:501061,&quot;name&quot;:&quot;PTL&quot;,&quot;tag&quot;:&quot;PTL&quot;,&quot;classId&quot;:0},&quot;rankId&quot;:&quot;rank_starlord3&quot;,&quot;status&quot;:[&quot;honorable-target&quot;],&quot;classId&quot;:1},&quot;spaceObject&quot;:{&quot;id&quot;:33699068,&quot;name&quot;:&quot;Moon&quot;,&quot;type&quot;:&quot;moon&quot;,&quot;coordinates&quot;:{&quot;galaxy&quot;:2,&quot;system&quot;:488,&quot;position&quot;:1}},&quot;combatResearchPercentage&quot;:[{&quot;id&quot;:109,&quot;percentage&quot;:180},{&quot;id&quot;:110,&quot;percentage&quot;:180},{&quot;id&quot;:111,&quot;percentage&quot;:190}],&quot;combatTechnologies&quot;:[{&quot;technologyId&quot;:204,&quot;amount&quot;:1},{&quot;technologyId&quot;:205,&quot;amount&quot;:1},{&quot;technologyId&quot;:207,&quot;amount&quot;:1},{&quot;technologyId&quot;:215,&quot;amount&quot;:1},{&quot;technologyId&quot;:211,&quot;amount&quot;:1},{&quot;technologyId&quot;:203,&quot;amount&quot;:1}]}]"
     data-raw-combatrounds="[{&quot;statistics&quot;:[{&quot;side&quot;:&quot;defender&quot;,&quot;strength&quot;:16740,&quot;hits&quot;:66,&quot;absorbedDamage&quot;:3772},{&quot;side&quot;:&quot;attacker&quot;,&quot;strength&quot;:590656,&quot;hits&quot;:361,&quot;absorbedDamage&quot;:4448}],&quot;fleets&quot;:[{&quot;side&quot;:&quot;defender&quot;,&quot;fleetId&quot;:0,&quot;technologies&quot;:[{&quot;technologyId&quot;:401,&quot;destroyed&quot;:15,&quot;destroyedTotal&quot;:15,&quot;remaining&quot;:0},{&quot;technologyId&quot;:402,&quot;destroyed&quot;:45,&quot;destroyedTotal&quot;:45,&quot;remaining&quot;:5},{&quot;technologyId&quot;:404,&quot;destroyed&quot;:1,&quot;destroyedTotal&quot;:1,&quot;remaining&quot;:0}]},{&quot;side&quot;:&quot;attacker&quot;,&quot;fleetId&quot;:4492924,&quot;technologies&quot;:[{&quot;technologyId&quot;:204,&quot;destroyed&quot;:0,&quot;destroyedTotal&quot;:0,&quot;remaining&quot;:26},{&quot;technologyId&quot;:205,&quot;destroyed&quot;:0,&quot;destroyedTotal&quot;:0,&quot;remaining&quot;:29},{&quot;technologyId&quot;:207,&quot;destroyed&quot;:0,&quot;destroyedTotal&quot;:0,&quot;remaining&quot;:9},{&quot;technologyId&quot;:215,&quot;destroyed&quot;:0,&quot;destroyedTotal&quot;:0,&quot;remaining&quot;:4},{&quot;technologyId&quot;:211,&quot;destroyed&quot;:0,&quot;destroyedTotal&quot;:0,&quot;remaining&quot;:6},{&quot;technologyId&quot;:203,&quot;destroyed&quot;:1,&quot;destroyedTotal&quot;:1,&quot;remaining&quot;:99}]}]},{&quot;statistics&quot;:[{&quot;side&quot;:&quot;defender&quot;,&quot;strength&quot;:1145,&quot;hits&quot;:5,&quot;absorbedDamage&quot;:275},{&quot;side&quot;:&quot;attacker&quot;,&quot;strength&quot;:67042,&quot;hits&quot;:173,&quot;absorbedDamage&quot;:308}],&quot;fleets&quot;:[{&quot;side&quot;:&quot;defender&quot;,&quot;fleetId&quot;:0,&quot;technologies&quot;:[{&quot;technologyId&quot;:401,&quot;destroyed&quot;:0,&quot;destroyedTotal&quot;:15,&quot;remaining&quot;:0},{&quot;technologyId&quot;:402,&quot;destroyed&quot;:5,&quot;destroyedTotal&quot;:50,&quot;remaining&quot;:0},{&quot;technologyId&quot;:404,&quot;destroyed&quot;:0,&quot;destroyedTotal&quot;:1,&quot;remaining&quot;:0}]},{&quot;side&quot;:&quot;attacker&quot;,&quot;fleetId&quot;:4492924,&quot;technologies&quot;:[{&quot;technologyId&quot;:204,&quot;destroyed&quot;:0,&quot;destroyedTotal&quot;:0,&quot;remaining&quot;:26},{&quot;technologyId&quot;:205,&quot;destroyed&quot;:0,&quot;destroyedTotal&quot;:0,&quot;remaining&quot;:29},{&quot;technologyId&quot;:207,&quot;destroyed&quot;:0,&quot;destroyedTotal&quot;:0,&quot;remaining&quot;:9},{&quot;technologyId&quot;:215,&quot;destroyed&quot;:0,&quot;destroyedTotal&quot;:0,&quot;remaining&quot;:4},{&quot;technologyId&quot;:211,&quot;destroyed&quot;:0,&quot;destroyedTotal&quot;:0,&quot;remaining&quot;:6},{&quot;technologyId&quot;:203,&quot;destroyed&quot;:0,&quot;destroyedTotal&quot;:1,&quot;remaining&quot;:99}]}]}]"
     data-raw-result="{&quot;winner&quot;:&quot;attacker&quot;,&quot;loot&quot;:{&quot;percentage&quot;:50,&quot;resources&quot;:[{&quot;resource&quot;:&quot;metal&quot;,&quot;amount&quot;:1468279},{&quot;resource&quot;:&quot;crystal&quot;,&quot;amount&quot;:500451},{&quot;resource&quot;:&quot;deuterium&quot;,&quot;amount&quot;:65266},{&quot;resource&quot;:&quot;food&quot;,&quot;amount&quot;:0}]},&quot;debris&quot;:{&quot;resources&quot;:[{&quot;resource&quot;:&quot;metal&quot;,&quot;total&quot;:3000,&quot;recycled&quot;:0,&quot;remaining&quot;:3000},{&quot;resource&quot;:&quot;crystal&quot;,&quot;total&quot;:3000,&quot;recycled&quot;:0,&quot;remaining&quot;:3000}],&quot;requiredShips&quot;:[{&quot;technologyId&quot;:209,&quot;amount&quot;:1}],&quot;shipsUsedForRecycling&quot;:[],&quot;totalRequiredShips&quot;:[{&quot;technologyId&quot;:209,&quot;amount&quot;:1}]},&quot;totalValueOfUnitsLost&quot;:[{&quot;side&quot;:&quot;defender&quot;,&quot;value&quot;:167000},{&quot;side&quot;:&quot;attacker&quot;,&quot;value&quot;:12000}],&quot;deathStarDestroyed&quot;:false,&quot;repairedTechnologies&quot;:[{&quot;technologyId&quot;:401,&quot;amount&quot;:11},{&quot;technologyId&quot;:402,&quot;amount&quot;:37},{&quot;technologyId&quot;:404,&quot;amount&quot;:1}],&quot;moonCreation&quot;:null,&quot;honor&quot;:[{&quot;side&quot;:&quot;defender&quot;,&quot;points&quot;:0},{&quot;side&quot;:&quot;attacker&quot;,&quot;points&quot;:-11}],&quot;tacticalRetreat&quot;:{&quot;by&quot;:&quot;none&quot;,&quot;supremacy&quot;:2114000}}"></div>

<div class="messageDetails">
    <div class="detailReport" data-combatreportid="{{ $battle_report_id ?? 0 }}">
        <p class="detail_txt fleft">
            {{ __('t_ingame.messages.battle_tactical_retreat') }}:<span class="middlemark"> 1:{{ $tactical_retreat_ratio ?? 1 }}</span>
        </p>
        <p class="fleft">
            <span class="icon_info tooltip" style="margin: 5px" data-tooltip-title="{{ __('t_ingame.messages.battle_retreat_tooltip') }}"> {{ ($tactical_retreat_defender_fled ?? false) ? __('t_ingame.messages.battle_fled') : __('t_ingame.messages.battle_no_flee') }}@if (($tactical_retreat_defender_fled ?? false) && ($tactical_retreat_deuterium_cost ?? 0) > 0) {{ __('t_ingame.messages.battle_flee_deuterium', ['amount' => $tactical_retreat_deuterium_cost_formatted]) }}@endif</span>
        </p>
        <!-- Rundenpagenator -->
        <ul class="combat_round_list">
            <li>{{ __('t_ingame.messages.battle_rounds') }}: </li>
            <li class="round_id" data-round="0">
                <span class="list_placeholder"></span>
                <a href="#">{{ __('t_ingame.messages.battle_start') }}</a>
                <span class="list_placeholder"></span>
            </li>
@foreach ($rounds as $round)
            <li class="round_id" data-round="{{ $loop->iteration }}">
                <span class="list_placeholder"></span>
                <a href="#">{{ $loop->iteration }}</a>
                <span class="list_placeholder"></span>
            </li>
@endforeach
        </ul>
        <br class="clearfloat">
        <!-- Loot -->
        <div class="resourcedisplay loot">
            <div class="section_title">
                <div class="c-left"></div>
                <div class="c-right"></div>
                <span class="title_txt">{{ __('t_ingame.messages.battle_total_loot') }}:</span>
            </div>
            <ul class="detail_list clearfix">
                <li class="resource_list_el_small">
                    <div class="resourceIconSmall metal"></div>
                    <span class="res_value tooltipCustom" data-tooltip-title="{{ $loot_resources->metal->getFormattedLong() }}">{{ $loot_resources->metal->getFormatted() }}</span>
                </li>
                <li class="resource_list_el_small">
                    <div class="resourceIconSmall crystal"></div>
                    <span class="res_value tooltipCustom" data-tooltip-title="{{ $loot_resources->crystal->getFormattedLong() }}">{{ $loot_resources->crystal->getFormatted() }}</span>
                </li>
                <li class="resource_list_el_small">
                    <div class="resourceIconSmall deuterium"></div>
                    <span class="res_value tooltipCustom" data-tooltip-title="{{ $loot_resources->deuterium->getFormattedLong() }}">{{ $loot_resources->deuterium->getFormatted() }}</span>
                </li>
                @if (($loot_food ?? 0) > 0)
                    <li class="resource_list_el_small">
                        <div class="resourceIconSmall food"></div>
                        <span class="res_value tooltipCustom" data-tooltip-title="{{ $loot_food_formatted_long ?? '0' }}">{{ $loot_food_formatted ?? '0' }}</span>
                    </li>
                @endif
            </ul>
        </div>

        <!-- Trümmerfeld -->
        <div class="resourcedisplay tf">
            <!-- Trümmerfeld gesamt -->
            <div class="section_title">
                <div class="c-left"></div>
                <div class="c-right"></div>
                <span class="title_txt">{{ __('t_ingame.messages.battle_debris') }}:</span>
                <span class="title_txt tooltipCustom" data-tooltip-title="{{ $debris_sum_formatted }}">{{ $debris_sum_formatted }}</span>
                <span class="title_txt">=&gt; {{ $debris_recyclers_needed }} {{ ($is_expedition_battle ?? false) ? __('t_resources.pathfinder.title') : __('t_ingame.messages.battle_recycler') }}</span>
            </div>
            <ul class="detail_list clearfix">
                <li class="resource_list_el_small">
                    <div class="resourceIconSmall metal"></div>
                    <span class="res_value tooltipCustom" data-tooltip-title="{{ $debris_resources->metal->getFormattedLong() }}">{{ $debris_resources->metal->getFormattedLong() }}</span>
                </li>
                <li class="resource_list_el_small">
                    <div class="resourceIconSmall crystal"></div>
                    <span class="res_value tooltipCustom" data-tooltip-title="{{ $debris_resources->crystal->getFormattedLong() }}">{{ $debris_resources->crystal->getFormattedLong() }}</span>
                </li>
                <li class="resource_list_el_small">
                    <div class="resourceIconSmall deuterium"></div>
                    <span class="res_value tooltipCustom" data-tooltip-title="{{ $debris_resources->deuterium->getFormattedLong() }}">{{ $debris_resources->deuterium->getFormattedLong() }}</span>
                </li>
            </ul>
@if ($collected_debris_resources->sum() > 0)
            <!-- Trümmerfeld von reaper abgebaut -->
            <div class="section_title">
                <div class="c-left"></div>
                <div class="c-right"></div>
                <span class="title_txt">{{ __('t_ingame.messages.battle_mined_after') }}:</span>
                <span class="title_txt tooltipCustom" data-tooltip-title="{{ number_format($collected_debris_resources->sum(), 0, ',', '.') }}">{{ number_format($collected_debris_resources->sum(), 0, ',', '.') }}</span>
                <span class="title_txt">=&gt; {{ $total_reapers_used }} {{ __('t_ingame.messages.battle_reaper') }}</span>
            </div>
            <ul class="detail_list clearfix">
                <li class="resource_list_el_small">
                    <div class="resourceIconSmall metal"></div>
                    <span class="res_value tooltipCustom" data-tooltip-title="{{ $attacker_collected_debris_resources->metal->getFormattedLong() }}">{{ $attacker_collected_debris_resources->metal->getFormattedLong() }}</span>
                </li>
                <li class="resource_list_el_small">
                    <div class="resourceIconSmall crystal"></div>
                    <span class="res_value tooltipCustom" data-tooltip-title="{{ $attacker_collected_debris_resources->crystal->getFormattedLong() }}">{{ $attacker_collected_debris_resources->crystal->getFormattedLong() }}</span>
                </li>
                <li class="resource_list_el_small">
                    <div class="resourceIconSmall deuterium"></div>
                    <span class="res_value tooltipCustom" data-tooltip-title="{{ $attacker_collected_debris_resources->deuterium->getFormattedLong() }}">{{ $attacker_collected_debris_resources->deuterium->getFormattedLong() }}</span>
                </li>
            </ul>
            <ul class="detail_list clearfix">
                <li class="resource_list_el_small">
                    <div class="resourceIconSmall metal"></div>
                    <span class="res_value tooltipCustom" data-tooltip-title="{{ $defender_collected_debris_resources->metal->getFormattedLong() }}">{{ $defender_collected_debris_resources->metal->getFormattedLong() }}</span>
                </li>
                <li class="resource_list_el_small">
                    <div class="resourceIconSmall crystal"></div>
                    <span class="res_value tooltipCustom" data-tooltip-title="{{ $defender_collected_debris_resources->crystal->getFormattedLong() }}">{{ $defender_collected_debris_resources->crystal->getFormattedLong() }}</span>
                </li>
                <li class="resource_list_el_small">
                    <div class="resourceIconSmall deuterium"></div>
                    <span class="res_value tooltipCustom" data-tooltip-title="{{ $defender_collected_debris_resources->deuterium->getFormattedLong() }}">{{ $defender_collected_debris_resources->deuterium->getFormattedLong() }}</span>
                </li>
            </ul>
            <!-- Trümmerfeld übrig -->
            <div class="section_title">
                <div class="c-left"></div>
                <div class="c-right"></div>
                <span class="title_txt">{{ __('t_ingame.messages.battle_debris_left') }}:</span>
                <span class="title_txt tooltipCustom" data-tooltip-title="{{ number_format($remaining_debris_resources->sum(), 0, ',', '.') }}">{{ number_format($remaining_debris_resources->sum(), 0, ',', '.') }}</span>
                <span class="title_txt">=&gt; {{ $remaining_debris_recyclers_needed }} {{ ($is_expedition_battle ?? false) ? __('t_resources.pathfinder.title') : __('t_ingame.messages.battle_recycler') }}</span>
            </div>
            <ul class="detail_list clearfix">
                <li class="resource_list_el_small">
                    <div class="resourceIconSmall metal"></div>
                    <span class="res_value tooltipCustom" data-tooltip-title="{{ $remaining_debris_resources->metal->getFormattedLong() }}">{{ $remaining_debris_resources->metal->getFormattedLong() }}</span>
                </li>
                <li class="resource_list_el_small">
                    <div class="resourceIconSmall crystal"></div>
                    <span class="res_value tooltipCustom" data-tooltip-title="{{ $remaining_debris_resources->crystal->getFormattedLong() }}">{{ $remaining_debris_resources->crystal->getFormattedLong() }}</span>
                </li>
                <li class="resource_list_el_small">
                    <div class="resourceIconSmall deuterium"></div>
                    <span class="res_value tooltipCustom" data-tooltip-title="{{ $remaining_debris_resources->deuterium->getFormattedLong() }}">{{ $remaining_debris_resources->deuterium->getFormattedLong() }}</span>
                </li>
            </ul>
@endif
        </div>

        <br class="clearfloat">
        <div class="fightdetails">
           {{ __('t_ingame.messages.battle_honour_points') }}:<br> (<span class="{{ $attacker_honor_points < 0 ? 'overmark' : ($attacker_honor_points > 0 ? 'undermark' : '') }}">{{ $attacker_honor_points < 0 ? __('t_ingame.messages.battle_dishonourable') : __('t_ingame.messages.battle_honourable') }}: {{ $attacker_honor_points_formatted }}</span>)
            {{ __('t_ingame.messages.battle_vs') }}. (<span class="{{ $defender_honor_points < 0 ? 'overmark' : ($defender_honor_points > 0 ? 'undermark' : '') }}">{{ $defender_honor_points < 0 ? __('t_ingame.messages.battle_dishonourable') : __('t_ingame.messages.battle_honourable') }}: {{ $defender_honor_points_formatted }}</span>)
        </div>
@if ($moon_created)
        <div class="og_video">
            <video src="{{ asset('video/messages/moon-created.mp4') }}" width="655" height="380" autoplay preload="auto" controls>
                <source src="{{ asset('video/messages/moon-created.mp4') }}" type="video/mp4">
            </video>
        </div>
@endif
@if ($hamill_manoeuvre_triggered)
        <div class="fightdetails" style="margin-top: 10px; padding: 10px; background-color: rgba(255, 215, 0, 0.1); border: 2px solid #FFD700; border-radius: 5px;">
            <span class="overmark" style="font-size: 14px; font-weight: bold;">
                {{ __('t_ingame.messages.battle_hamill_title') }}
            </span>
            <br>
            <span style="color: #FFD700;">
                {{ __('t_ingame.messages.battle_hamill') }}
            </span>
        </div>
@endif
        <!-- Attacker -->
        <!-- possible classes: winner, draw, defeated -->
        @php
            $attackerOutcomeClass = $attacker_class === 'undermark' ? 'winner' : ($attacker_class === 'middlemark' ? 'draw' : 'defeated');
            $defenderOutcomeClass = $defender_class === 'undermark' ? 'winner' : ($defender_class === 'middlemark' ? 'draw' : 'defeated');
            $hasMultipleAttackers = count($attacker_fleets ?? []) > 1;
            $hasMultipleDefenders = count($defender_fleets ?? []) > 1;
        @endphp
        <div class="combat_participant attacker {{ $attackerOutcomeClass }}">
            <div class="common_info">
                @if ($hasMultipleAttackers)
                    <select id="attacker_select_combatreport" class="participant_select">
                        <option value="all" selected="selected">{{ __('t_ingame.messages.battle_all_attackers') }}</option>
                        @foreach ($attacker_fleets as $fleet)
                            <option value="{{ $fleet['player_name'] }}|{{ $fleet['fleet_key'] }}"
                                    data-coords="{{ $fleet['planet_coords'] }}"
                                    data-planettype="{{ $fleet['planet_type_id'] }}">
                                {{ $fleet['player_name'] }} ({{ $fleet['planet_name'] }} [{{ $fleet['planet_coords'] }}])
                            </option>
                        @endforeach
                    </select>
                @else
                    <span id="attacker_select_combatreport" data-member-name="{{ $attacker_name }}">
                        <span>{{ $attacker_name }} {{ __('t_ingame.messages.battle_player_from') }} {{ $attacker_planet_type }} {{ $attacker_planet_name }} [{{ $attacker_planet_coords }}]</span>
                    </span>
                @endif
                <span class="participant_label {{ $attacker_class }}">{{ __('t_ingame.messages.battle_attacker') }}:</span>
            </div>
            <br class="clearfloat">

            <ul class="common_info fleft">
                <li class="attackerCharacterClass">{{ __('t_ingame.messages.battle_class') }}: {{ $attacker_character_class ?? '-' }}</li>
            </ul>
            <br class="clearfloat">

            <ul class="common_info fleft">
                <li class="attackerWeapon">{{ __('t_ingame.messages.battle_weapons') }}: {{ $attacker_weapons }}%</li>
                <li class="attackerShield">{{ __('t_ingame.messages.battle_shields') }}: {{ $attacker_shields }}%</li>
                <li class="attackerCover">{{ __('t_ingame.messages.battle_armour') }}: {{ $attacker_armor }}%</li>
            </ul>
            <br class="clearfloat">

            <div class="section_title">
                <div class="c-left"></div>
                <div class="c-right"></div>
                <span class="title_txt textCenter">
            <span class="h_battleships">{{ __('t_ingame.messages.battle_combat_ships') }}</span>
        </span>
            </div>

            <ul class="ship_list_28 military_ships fleft">
                @foreach ($military_objects as $object)
                    @php
                        $unitStart = $attacker_units_start->getAmountByMachineName($object->machine_name);
                        $unitLost = isset($attacker_units_lost) ? $attacker_units_lost->getAmountByMachineName($object->machine_name) : 0;
                    @endphp
                    <li class="{{ $loop->even ? 'odd' : '' }}">
                        <div class="buildingimg military{{ $object->id }} {{ $unitStart > 0 ? 'on' : 'off' }}">
                            <span class="detail_shipname">{{ $object->title }}</span>
                            <span class="detail_shipsleft ecke">{{ max(0, $unitStart - $unitLost) }}</span>
                            <span class="detail_shipslost lost_ships">{{ $unitLost > 0 ? '-' . $unitLost : '-' }}</span>
                        </div>
                    </li>
                @endforeach
            </ul>

            <br class="clearfloat">
            <div class="section_title">
                <div class="c-left"></div>
                <div class="c-right"></div>
                <span class="title_txt textCenter">
                    <span class="h_civilships">{{ __('t_ingame.messages.battle_civil_ships') }}</span>
                </span>
            </div>

            <ul class="ship_list_28 military_ships fleft">
                @foreach ($civil_objects as $object)
                    @php
                        $unitStart = $attacker_units_start->getAmountByMachineName($object->machine_name);
                        $unitLost = isset($attacker_units_lost) ? $attacker_units_lost->getAmountByMachineName($object->machine_name) : 0;
                    @endphp
                    <li class="{{ $loop->even ? 'odd' : '' }}">
                        <div class="buildingimg civil{{ $object->id }} {{ $unitStart > 0 ? 'on' : 'off' }}">
                            <span class="detail_shipname">{{ $object->title }}</span>
                            <span class="detail_shipsleft ecke">{{ max(0, $unitStart - $unitLost) }}</span>
                            <span class="detail_shipslost lost_ships">{{ $unitLost > 0 ? '-' . $unitLost : '-' }}</span>
                        </div>
                    </li>
                @endforeach
            </ul>
            <br class="clearfloat">
        </div>
        <!-- END Attacker -->


        <!-- START Defender -->
        <div class="combat_participant defender {{ $defenderOutcomeClass }}">
            <div class="common_info">
                @if ($hasMultipleDefenders)
                    <select id="defender_select_combatreport" class="participant_select">
                        <option value="all" selected="selected">{{ __('t_ingame.messages.battle_all_defenders') }}</option>
                        @foreach ($defender_fleets as $fleet)
                            <option value="{{ $fleet['player_name'] }}|{{ $fleet['fleet_key'] }}"
                                    data-coords="{{ $fleet['planet_coords'] }}"
                                    data-planettype="{{ $fleet['planet_type_id'] }}">
                                {{ $fleet['player_name'] }} ({{ $fleet['planet_name'] }} [{{ $fleet['planet_coords'] }}])
                            </option>
                        @endforeach
                    </select>
                @else
                    <span id="defender_select_combatreport" data-member-name="{{ $defender_name }}">
                        <span class="tooltip js_hideTipOnMobile" data-tooltip-title="{{ $defender_name }} {{ __('t_ingame.messages.battle_player_from') }} {{ $defender_planet_name }} [{{ $defender_planet_coords }}]">{{ $defender_name }}</span>
                    </span>
                @endif
                <span class="participant_label {{ $defender_class }}">{{ __('t_ingame.messages.battle_defender') }}:</span>
            </div>
            <br class="clearfloat">

            <ul class="common_info fleft">
                <li class="defenderCharacterClass">{{ __('t_ingame.messages.battle_class') }}: {{ $defender_character_class ?? '-' }}</li>
            </ul>

            <br class="clearfloat">

            <ul class="common_info fleft">
                <li class="defenderWeapon">{{ __('t_ingame.messages.battle_weapons') }}: {{ $defender_weapons }}%</li>
                <li class="defenderShield">{{ __('t_ingame.messages.battle_shields') }}: {{ $defender_shields }}%</li>
                <li class="defenderCover">{{ __('t_ingame.messages.battle_armour') }}: {{ $defender_armor }}%</li>
            </ul>
            <br class="clearfloat">

            <div class="section_title">
                <div class="c-left"></div>
                <div class="c-right"></div>
                <span class="title_txt textCenter">
                <span class="h_battleships">{{ __('t_ingame.messages.battle_combat_ships') }}</span>
            </span>
            </div>

            <ul class="ship_list_28 military_ships fleft">
                @foreach ($military_objects as $object)
                    @php
                        $unitStart = $defender_units_start->getAmountByMachineName($object->machine_name);
                        $unitLost = isset($defender_units_lost) ? $defender_units_lost->getAmountByMachineName($object->machine_name) : 0;
                    @endphp
                    <li class="{{ $loop->even ? 'odd' : '' }}">
                        <div class="buildingimg military{{ $object->id }} {{ $unitStart > 0 ? 'on' : 'off' }}">
                            <span class="detail_shipname">{{ $object->title }}</span>
                            <span class="detail_shipsleft ecke">{{ max(0, $unitStart - $unitLost) }}</span>
                            <span class="detail_shipslost lost_ships">{{ $unitLost > 0 ? '-' . $unitLost : '-' }}</span>
                        </div>
                    </li>
                @endforeach
            </ul>

            <br class="clearfloat">

            <div class="section_title">
                <div class="c-left"></div>
                <div class="c-right"></div>
                <span class="title_txt textCenter">
                <span class="h_civilships">{{ __('t_ingame.messages.battle_civil_ships') }}</span>
            </span>
            </div>

            <ul class="ship_list_28 military_ships fleft">
                @foreach ($civil_objects as $object)
                    @php
                        $unitStart = $defender_units_start->getAmountByMachineName($object->machine_name);
                        $unitLost = isset($defender_units_lost) ? $defender_units_lost->getAmountByMachineName($object->machine_name) : 0;
                    @endphp
                    <li class="{{ $loop->even ? 'odd' : '' }}">
                        <div class="buildingimg civil{{ $object->id }} {{ $unitStart > 0 ? 'on' : 'off' }}">
                            <span class="detail_shipname">{{ $object->title }}</span>
                            <span class="detail_shipsleft ecke">{{ max(0, $unitStart - $unitLost) }}</span>
                            <span class="detail_shipslost lost_ships">{{ $unitLost > 0 ? '-' . $unitLost : '-' }}</span>
                        </div>
                    </li>
                @endforeach
            </ul>
            <br class="clearfloat">

            <div class="section_title">
                <div class="c-left"></div>
                <div class="c-right"></div>
                <span class="title_txt textCenter">
                <span class="h_civilships">{{ __('t_ingame.messages.battle_defences') }}:</span>
            </span>
            </div>

            <ul class="ship_list_28 military_ships fleft">
                @foreach ($defense_objects as $object)
                    @php
                        $unitStart = $defender_units_start->getAmountByMachineName($object->machine_name);
                        $unitLost = isset($defender_units_lost) ? $defender_units_lost->getAmountByMachineName($object->machine_name) : 0;
                    @endphp
                    <li class="{{ $loop->even ? 'odd' : '' }}">
                        <div class="defenseimg defense{{ $object->id }} {{ $unitStart > 0 ? 'on' : 'off' }}">
                            <span class="detail_shipname">{{ $object->title }}</span>
                            <span class="detail_shipsleft ecke">{{ max(0, $unitStart - $unitLost) }}</span>
                            <span class="detail_shipslost lost_ships">{{ $unitLost > 0 ? '-' . $unitLost : '-' }}</span>
                        </div>
                    </li>
                @endforeach
            </ul>
        </div>
        <!-- END Defender -->
        <br class="clearfloat">

        <br class="clearfloat">
@if ($repaired_defenses_count > 0)
        <div class="section_title">
            <div class="c-left"></div>
            <div class="c-right"></div>
            <span class="title_txt">{{ __('t_ingame.messages.battle_repaired_def') }}: {{ $repaired_defenses_count }}</span>
        </div>
        <ul class="detail_list clearfix repairedDefensesContainer">
            @foreach ($repaired_defenses->units as $unit)
            <li class="detail_list_el">
                <div class="repaired_defense_icon float_left">
                    <img width="28" height="28" alt="{{ $unit->unitObject->title }}" src="{{ asset('img/objects/units/' . $unit->unitObject->assets->imgMicro) }}">
                </div>
                <span class="detail_list_txt">{{ $unit->unitObject->title }}</span>
                <span class="fright" style="margin-right: 10px">{{ $unit->amount }}</span>
            </li>
            @endforeach
        </ul>
@endif

@if ($wreckage_count > 0 && !$viewer_is_attacker)
        <div class="section_title">
            <div class="c-left"></div>
            <div class="c-right"></div>
            <span class="title_txt">{{ __('t_ingame.messages.battle_wreckage_created') }}: {{ $wreckage_count }}</span>
        </div>
        <ul class="detail_list clearfix wreckageContainer">
            @foreach ($wreckage_units->units as $unit)
            <li class="detail_list_el">
                <div class="wreckage_icon float_left">
                    <img width="28" height="28" alt="{{ $unit->unitObject->title }}" src="{{ asset('img/objects/units/' . $unit->unitObject->assets->imgMicro) }}">
                </div>
                <span class="detail_list_txt">{{ $unit->unitObject->title }}</span>
                <span class="fright" style="margin-right: 10px">{{ $unit->amount }}</span>
            </li>
            @endforeach
        </ul>
@endif

@if ($attacker_wreckage_count > 0 && $viewer_is_attacker)
        <div class="section_title">
            <div class="c-left"></div>
            <div class="c-right"></div>
            <span class="title_txt">{{ __('t_ingame.messages.battle_attacker_wreckage') }}: {{ $attacker_wreckage_count }}</span>
        </div>
        <ul class="detail_list clearfix attackerWreckageContainer">
            @foreach ($attacker_wreckage_units->units as $unit)
            <li class="detail_list_el">
                <div class="wreckage_icon float_left">
                    <img width="28" height="28" alt="{{ $unit->unitObject->title }}" src="{{ asset('img/objects/units/' . $unit->unitObject->assets->imgMicro) }}">
                </div>
                <span class="detail_list_txt">{{ $unit->unitObject->title }}</span>
                <span class="fright" style="margin-right: 10px">{{ $unit->amount }}</span>
            </li>
            @endforeach
        </ul>
@endif

        <!-- WF information -->
        <!-- attacker WF information -->
        <p class="detail_txt">
            {!! __('t_ingame.messages.battle_attacker_fires', [
                'attacker' => '<span class="' . $attacker_class . '">' . __('t_ingame.messages.battle_attacker') . '</span>',
                'hits' => '<span class="statistic_attacker hits">' . ($last_round_stats['hits_attacker'] ?? 0) . '</span>',
                'defender' => '<span class="' . $defender_class . '">' . __('t_ingame.messages.battle_defender') . '</span>',
                'strength' => '<span class="statistic_attacker strength">' . number_format($last_round_stats['strength_attacker'] ?? 0, 0, ',', '.') . '</span>',
                'defender2' => '<span class="' . $defender_class . '">' . lcfirst(__('t_ingame.messages.battle_defender')) . '</span>',
                'absorbed' => '<span class="statistic_defender absorbed">' . number_format($last_round_stats['absorbed_defender'] ?? 0, 0, ',', '.') . '</span>',
            ]) !!}
        </p>
        <p class="detail_txt">
            {!! __('t_ingame.messages.battle_defender_fires', [
                'defender' => '<span class="' . $defender_class . '">' . __('t_ingame.messages.battle_defender') . '</span>',
                'hits' => '<span class="statistic_defender hits">' . ($last_round_stats['hits_defender'] ?? 0) . '</span>',
                'attacker' => '<span class="' . $attacker_class . '">' . __('t_ingame.messages.battle_attacker') . '</span>',
                'strength' => '<span class="statistic_defender strength">' . number_format($last_round_stats['strength_defender'] ?? 0, 0, ',', '.') . '</span>',
                'attacker2' => '<span class="' . $attacker_class . '">' . lcfirst(__('t_ingame.messages.battle_attacker')) . '</span>',
                'absorbed' => '<span class="statistic_attacker absorbed">' . number_format($last_round_stats['absorbed_attacker'] ?? 0, 0, ',', '.') . '</span>',
            ]) !!}
        </p>
        <!-- WF information END -->

    </div>

    <script type="application/javascript">
        var combatData = @json($combat_data);

        var attackerJson = combatData.attackerJSON;
        var defenderJson = combatData.defenderJSON;

        ogame.messages.initCombatReportDetails();
        ogame.messages.combatreport.setCombatLoca(
            @json(__('t_ingame.messages.battle_weapons') . ':'),
            @json(__('t_ingame.messages.battle_shields') . ':'),
            @json(__('t_ingame.messages.battle_armour') . ':'),
            @json(__('t_ingame.messages.battle_class') . ':')
        );

        ogame.messages.combatreport.initCombatText(combatData);
        ogame.messages.combatreport.loadDataBySelectedCombatMember(attackerJson, 'attacker');
        ogame.messages.combatreport.loadDataBySelectedCombatMember(defenderJson, 'defender');

        //------------------------------Attacker - Data-------------------------------
        $('.attacker .participant_select').on('change.combatreport', function () {
            var coords = $('.attacker .participant_select option:selected').data('coords') || 0;
            var type = $('.attacker .participant_select option:selected').data('planettype') || 1;
            $('.combat_round_list .round_id').find('a').removeClass("active");
            $('.combat_round_list .round_id').last().find('a').addClass("active");
            ogame.messages.combatreport.loadDataBySelectedCombatMember(attackerJson, 'attacker', coords, type);
        });

        //------------------------------Defender - Data-------------------------------
        $('.defender .participant_select').on('change.combatreport', function () {
            var coords = $('.defender .participant_select option:selected').data('coords') || 0;
            var type = $('.defender .participant_select option:selected').data('planettype') || 1;
            $('.combat_round_list .round_id').find('a').removeClass("active");
            $('.combat_round_list .round_id').last().find('a').addClass("active");
            ogame.messages.combatreport.loadDataBySelectedCombatMember(defenderJson, 'defender', coords, type);
        });

        //------------------------------Data by Round---------------------------------
        $('.combat_round_list .round_id').on('click.combatreport', function (event) {
            event.preventDefault();
            $('.combat_round_list .round_id').find('a').removeClass("active");
            $(this).find('a').addClass("active");
            ogame.messages.combatreport.loadDataBySelectedRound(attackerJson, defenderJson, $(this).data('round'));
        });

    </script>
</div>
@if (!empty($message_id))
    @include('ingame.messages.partials.comments', ['messageId' => $message_id, 'comments' => $comments ?? []])
@endif
</div>