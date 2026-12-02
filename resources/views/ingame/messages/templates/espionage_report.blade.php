<br>
<br>
<div class="compacting">
    <span class="ctn ctn4">{{ __('t_ingame.messages.spy_player') }}:</span>
    <span class="{{ $player_status_class ?? 'status_abbr_active' }}">&nbsp;&nbsp;{!! $playername !!}</span>
    @php
        $activityMins = $activity_minutes ?? 999;
        $activityText = match (true) {
            $activityMins < 15 => '&lt; 15 ' . __('t_ingame.messages.spy_minutes_ago'),
            $activityMins <= 60 => $activityMins . ' ' . __('t_ingame.messages.spy_minutes_ago'),
            default => '&gt; 60 ' . __('t_ingame.messages.spy_minutes_ago'),
        };
    @endphp
    &nbsp;<span class="ctn ctn4 fright">{{ __('t_ingame.messages.spy_activity') }}: {!! $activityText !!}.</span>
</div>

<div class="compacting">
    <span class="ctn ctn4">{{ __('t_ingame.messages.spy_class') }}:</span>
    &nbsp;
    @if (!empty($character_class_name))
        <span class="character_class {{ $character_class_machine }}">{{ $character_class_name }}</span>
    @else
        {{ __('t_ingame.messages.spy_unknown') }}
    @endif
</div>

<div class="compacting">
    <span class="ctn ctn4">{{ __('t_ingame.messages.spy_alliance_class') }}:</span>
    &nbsp;
    @if (!empty($alliance_class_name))
        <span class="alliance_class small {{ $alliance_class_css }}">{{ $alliance_class_name }}</span>
    @else
        <span class="alliance_class small none">{{ __('t_ingame.messages.spy_no_alliance_class') }}</span>
    @endif
</div>

<br>

<div class="compacting">
    <span class="ctn ctn4">
        <span class="resspan">{{ __('t_ingame.fleet.metal') }}: {{ $resources->metal->getFormattedLong() }}</span>
        <span class="resspan">{{ __('t_ingame.fleet.crystal') }}: {{ $resources->crystal->getFormattedLong() }}</span>
        <span class="resspan">{{ __('t_ingame.fleet.deuterium') }}: {{ $resources->deuterium->getFormattedLong() }}</span>
        <!--
        <br>
        <span class="resspan">Food: 190,005</span>
        <span class="resspan">Population: 27.893Mn</span>
        -->
    </span>
    @php
        $scLink = route('fleet.index', [
            'galaxy' => $galaxy,
            'system' => $system,
            'position' => $position,
            'type' => $planet_type,
            'mission' => 1,
            'am202' => $small_cargos_needed,
        ]);
        $lcLink = route('fleet.index', [
            'galaxy' => $galaxy,
            'system' => $system,
            'position' => $position,
            'type' => $planet_type,
            'mission' => 1,
            'am203' => $large_cargos_needed,
        ]);
        $lootTooltip = 'Loot: ' . \OGame\Facades\AppUtil::formatNumber($loot) . '<br/><a href="' . $scLink . '">S.Cargo: ' . $small_cargos_needed . '</a><br/><a href="' . $lcLink . '">L.Cargo: ' . $large_cargos_needed . '</a>';
    @endphp
    <span class="ctn ctn4 fright tooltipRight tooltipClose" title="{{ $lootTooltip }}">{{ __('t_ingame.messages.spy_resources') }}: {{ \OGame\Facades\AppUtil::formatNumber($resources->sum()) }}</span>
</div>

<div class="compacting">
    <span class="ctn ctn4">{{ __('t_ingame.messages.spy_loot') }}: {{ $loot_percentage ?? 50 }}%</span>
    <span class="fright">{{ __('t_ingame.messages.spy_counter_esp') }}: {{ $counter_espionage_chance }}%</span>
</div>

<div class="compacting">
    @php
        $fleetValueText = $fleet_value !== null ? \OGame\Facades\AppUtil::formatNumberShort($fleet_value) : '?';
        $fleetValueTooltip = $fleet_value !== null ? \OGame\Facades\AppUtil::formatNumber($fleet_value) : '?';
        $defenseValueText = $defense_value !== null ? \OGame\Facades\AppUtil::formatNumberShort($defense_value) : '?';
        $defenseValueTooltip = $defense_value !== null ? \OGame\Facades\AppUtil::formatNumber($defense_value) : '?';
    @endphp
    <span class="ctn ctn4 tooltipLeft" title="{{ __('t_ingame.messages.spy_fleets') }}: {{ $fleetValueTooltip }}">{{ __('t_ingame.messages.spy_fleets') }}: {{ $fleetValueText }}</span>
    <span class="ctn ctn4 fright tooltipRight" title="{{ __('t_ingame.messages.spy_defense') }}: {{ $defenseValueTooltip }}">{{ __('t_ingame.messages.spy_defense') }}: {{ $defenseValueText }}</span>
</div>

<br>
