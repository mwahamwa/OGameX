@if (!empty($missile_silo_table))
    <!-- Missile Silo -->
    <table class="general_details">
        <thead>
        <tr>
            <th>{{ __('t_ingame.techtree.col_level') }}</th>
            <th>{{ __('t_ingame.techtree.storage_capacity') }}</th>
            <th>{{ __('t_ingame.techtree.col_difference') }}</th>
            <th>{{ __('t_ingame.techtree.col_diff_per_level') }}</th>
        </tr>
        </thead>
        <tbody>
        @foreach ($missile_silo_table as $record)
            <tr class="@if ($record['level'] === $current_level) current @endif">
                <td class="level" data-value="{{ $record['level'] }}">{{ $record['level'] }}</td>
                <td class="capacity" data-value="{{ $record['capacity'] }}">
                    {{ \OGame\Facades\AppUtil::formatNumberLong($record['capacity']) }}
                </td>
                <td class="capacity_difference" data-value="{{ $record['difference'] }}">
                    {{ \OGame\Facades\AppUtil::formatNumberLong($record['difference']) }}
                </td>
                <td class="capacity_level_difference" data-value="{{ $record['difference_per_level'] }}">
                    {{ \OGame\Facades\AppUtil::formatNumberLong($record['difference_per_level']) }}
                </td>
            </tr>
        @endforeach
        </tbody>
    </table>
@endif
