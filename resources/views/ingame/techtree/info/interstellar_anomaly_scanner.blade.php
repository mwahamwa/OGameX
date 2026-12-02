<table class="general_details">
    <thead>
    <tr>
        <th>{{ __('t_ingame.techtree.col_level') }}</th>
        <th>{{ __('projectorion::t_orion.techtree.lithium_per_hour') }}</th>
        <th>{{ __('t_ingame.techtree.col_difference') }}</th>
        <th>{{ __('t_ingame.techtree.col_diff_per_level') }}</th>
        <th>{{ __('projectorion::t_orion.techtree.max_anomaly_level') }}</th>
    </tr>
    </thead>
    <tbody>
    @foreach ($ias_table as $row)
        <tr class="{{ $row['level'] === $current_level ? 'current' : '' }}">
            <td class="level" data-value="{{ $row['level'] }}">{{ $row['level'] }}</td>
            <td class="lithium_production" data-value="{{ \OGame\Facades\AppUtil::formatNumberLong($row['lithium_per_hour']) }}">
                {{ \OGame\Facades\AppUtil::formatNumberLong($row['lithium_per_hour']) }}
            </td>
            <td class="lithium_production_difference" data-value="{{ \OGame\Facades\AppUtil::formatNumberLong($row['difference']) }}">
                {{ \OGame\Facades\AppUtil::formatNumberLong($row['difference']) }}
            </td>
            <td class="lithium_production_level_difference" data-value="{{ \OGame\Facades\AppUtil::formatNumberLong($row['difference_per_level']) }}">
                {{ \OGame\Facades\AppUtil::formatNumberLong($row['difference_per_level']) }}
            </td>
            <td class="anomaly_mission_level" data-value="{{ $row['max_anomaly_level'] }}">
                {{ $row['max_anomaly_level'] }}
            </td>
        </tr>
    @endforeach
    </tbody>
</table>
