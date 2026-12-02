<table class="general_details">
    <thead>
        <tr>
            <th class="level">Niveau</th>
            <th class="production">{{ $prodColTitle }}</th>
            <th class="production_difference">Différence</th>
            <th class="production_level_difference">Différence/niveau</th>
            <th class="protected">Protégé</th>
            <th class="capacity">{{ $capColTitle }}</th>
            <th class="capacity_difference">Différence</th>
            <th class="capacity_level_difference">Différence/niveau</th>
        </tr>
    </thead>
    <tbody>
        @foreach ($table_rows as $row)
            <tr class="{{ $row['is_current'] ? 'current' : '' }}">
                <td class="level" data-value="{{ $row['level'] }}">{{ $row['level'] }}</td>
                <td class="production" data-value="{{ $row['prod'] }}">{{ $row['prod_formatted'] }}</td>
                <td class="production_difference" data-value="{{ $row['prod_diff'] }}">{{ $row['prod_diff_formatted'] }}</td>
                <td class="production_level_difference" data-value="{{ $row['prod_level_diff'] }}">{{ $row['prod_level_diff_formatted'] }}</td>
                <td class="protected" data-value="{{ $row['protected'] }}">{{ $row['protected_formatted'] }}</td>
                <td class="capacity" data-value="{{ $row['cap'] }}">{{ $row['cap_formatted'] }}</td>
                <td class="capacity_difference" data-value="{{ $row['cap_diff'] }}">{{ $row['cap_diff_formatted'] }}</td>
                <td class="capacity_level_difference" data-value="{{ $row['cap_level_diff'] }}">{{ $row['cap_level_diff_formatted'] }}</td>
            </tr>
        @endforeach
    </tbody>
</table>
