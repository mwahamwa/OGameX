@if (!empty($space_dock_table))
    <!-- Space Dock -->
    <table class="general_details">
        <thead>
        <tr>
            <th>{{ __('t_ingame.techtree.col_level') }}</th>
            <th>{{ __('t_ingame.techtree.repair_dock_percent') }}</th>
            <th>{{ __('t_ingame.techtree.col_difference') }}</th>
        </tr>
        </thead>
        <tbody>
        @foreach ($space_dock_table as $record)
            @php
                $formattedPct = str_replace('.', ',', rtrim(rtrim(number_format($record['percent'], 1, '.', ''), '0'), '.'));
                $formattedDiff = str_replace('.', ',', rtrim(rtrim(number_format($record['difference'], 1, '.', ''), '0'), '.'));
            @endphp
            <tr class="@if ($record['level'] === $current_level) current @endif">
                <td class="level" data-value="{{ $record['level'] }}">{{ $record['level'] }}</td>
                <td class="repair_dock_capacity" data-value="{{ $formattedPct }}">
                    {{ $formattedPct }}
                </td>
                <td class="repair_dock_capacity_difference" data-value="{{ $formattedDiff }}">
                    {{ $formattedDiff }}
                </td>
            </tr>
        @endforeach
        </tbody>
    </table>
@endif
