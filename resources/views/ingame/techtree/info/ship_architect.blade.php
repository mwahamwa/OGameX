<!-- Ship Architect Technical Points & Slots Table -->
<table class="general_details">
    <thead>
    <tr>
        <th>{{ __('t_ingame.techtree.col_level') }}</th>
        <th>{{ __('shiparchitect::t_ship_architect.blueprint_slots') }}</th>
        <th>{{ __('shiparchitect::t_ship_architect.engineering_budget') }}</th>
        <th>Coût Base Métal</th>
        <th>Coût Base Cristal</th>
        <th>Coût Base Deutérium</th>
    </tr>
    </thead>
    <tbody>
    @foreach ($architect_table as $record)
        <tr class="@if ($record['level'] === $current_level) current @endif">
            <td class="level" data-value="{{ $record['level'] }}">{{ $record['level'] }}</td>
            <td class="slots" data-value="{{ $record['max_blueprints'] }}">
                <strong style="color: #87e0b5;">{{ $record['max_blueprints'] }}</strong> slots
            </td>
            <td class="budget" data-value="{{ $record['engineering_budget'] }}">
                <strong style="color: #e5b955;">{{ $record['engineering_budget'] }}</strong> pts
            </td>
            <td class="cost_metal">
                {{ number_format($record['cost_metal']) }}
            </td>
            <td class="cost_crystal">
                {{ number_format($record['cost_crystal']) }}
            </td>
            <td class="cost_deut">
                {{ number_format($record['cost_deuterium']) }}
            </td>
        </tr>
    @endforeach
    </tbody>
</table>

<ul class="additional_information">
    <li>Chaque niveau d'Architecte Spatial débloque <strong>+1 slot de plan</strong> de vaisseau personnalisé et <strong>+20 points de budget d'ingénierie</strong>.</li>
    <li>Le budget d'ingénierie permet d'équiper des modules technologiques avancés (torches plasma, moteurs tachyons, blindages réfractaires) et d'assigner du <strong>Rapid Fire universel</strong>.</li>
    <li>La fabrication en série de vaisseaux personnalisés est accélérée par les niveaux de Chantier Spatial et d'Usine de Nanites de la planète.</li>
</ul>

