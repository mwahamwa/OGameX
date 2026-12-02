@extends('ingame.layouts.main')

@use('OGame\Services\LifeformService')

@inject('lifeformService', LifeformService::class)

@section('content')
@php
    $overview = $lifeformService->getDetailedBonusesOverview($planet->getPlayer()->getUser(), $planet->getPlanet());
    $circumference = 238.76104167282;

    $pb = $overview['planet_bonuses'];
    $eb = $overview['empire_bonuses'];

    $allMines = ($pb['all_mine_production'] ?? 0.0) + ($pb['all_production'] ?? 0.0)
        + ($eb['all_mine_production'] ?? 0.0) + ($eb['all_production'] ?? 0.0);

    $resourceCategories = [
        'metal' => [
            'title' => __('t_lifeforms.bonuses_page.metal'),
            'total' => (($pb['metal_production'] ?? 0.0) + ($eb['metal_production'] ?? 0.0) + $allMines) * 100.0,
        ],
        'crystal' => [
            'title' => __('t_lifeforms.bonuses_page.crystal'),
            'total' => (($pb['crystal_production'] ?? 0.0) + ($eb['crystal_production'] ?? 0.0) + $allMines) * 100.0,
        ],
        'deuterium' => [
            'title' => __('t_lifeforms.bonuses_page.deuterium'),
            'total' => (($pb['deuterium_production'] ?? 0.0) + ($eb['deuterium_production'] ?? 0.0) + $allMines) * 100.0,
        ],
        'energy' => [
            'title' => __('t_lifeforms.bonuses_page.energy'),
            'total' => (($pb['energy_production'] ?? 0.0) + ($pb['all_production'] ?? 0.0) + ($eb['energy_production'] ?? 0.0)) * 100.0,
        ],
        'storage' => [
            'title' => __('t_lifeforms.bonuses_page.storage_capacity'),
            'total' => ($pb['storage_capacity'] ?? 0.0) * 100.0,
        ],
    ];
@endphp

<div id="lfbonusescomponent" class="maincontent">
    <div id="lfbonuses">
        <div id="planet" class="shortHeader">
            <h2>{{ __('t_lifeforms.bonuses_page.title') }} - {{ $planet->getPlanetName() }}</h2>
            <div class="bonusesButtonHolder">
                <div class="bonusesButton">
                    <a href="{{ route('resources.settings') }}">
                        {{ __('t_lifeforms.bonuses_page.production_settings') }}
                    </a>
                </div>
                <div class="bonusesButton">
                    <a href="{{ route('lifeforms.index') }}">
                        {{ __('t_lifeforms.bonuses_page.lifeform_manager') }}
                    </a>
                </div>
            </div>
        </div>

        <div class="headerRS"></div>
        <div class="mainRS">
            <div class="lfBonusReportWrapper">
                <div class="lfsettingsContentWrapper">
                    <bonus-items-holder>
                        <lifeform-level-bonuses>
                            <bonus-item-heading>
                                <div></div>
                                <div>{{ __('t_lifeforms.bonuses_page.lifeform_xp_title') }}</div>
                                <div class="info tooltip js_hideTipOnMobile" title="{{ __('t_lifeforms.bonuses_page.lifeform_xp_desc') }}">
                                    <span class="icon icon_info"></span>
                                </div>
                            </bonus-item-heading>
                            <bonus-item-content style="display: block;">
                                <lifeform-items>
                                    @foreach ($overview['races'] as $race)
                                        @php
                                            $pct = max(0.0, min(100.0, (float) $race['progress_pct']));
                                            $offset = $circumference - ($pct / 100.0) * $circumference;
                                        @endphp
                                        <lifeform-item>
                                            <lifeform-avatar>
                                                <div class="currentlevel">{{ __('t_lifeforms.bonuses_page.level') }} <strong>{{ $race['level'] }}</strong></div>
                                                <lifeform-avatar-xp-holder>
                                                    <div class="lifeform-item-icon lifeform{{ $race['id'] }}"></div>
                                                    <div class="xpHolder">
                                                        <div class="xpbar tooltip js_hideTipOnMobile" title="{{ $race['name'] }} — {{ __('t_lifeforms.bonuses_page.level') }} {{ $race['level'] }}: {{ number_format($race['xp'], 0, '', ' ') }} / {{ number_format($race['threshold'], 0, '', ' ') }} XP">
                                                            <svg class="progress-ring" height="88" width="88">
                                                                <circle class="progress-ring__back" stroke-width="5" fill="transparent" stroke="#333" stroke-dasharray="{{ $circumference }}" stroke-dashoffset="0" r="38" cx="44" cy="44" />
                                                                <circle class="progress-ring__circle" stroke-width="5" fill="transparent" stroke="#99cc00" stroke-dasharray="{{ $circumference }} {{ $circumference }}" stroke-dashoffset="{{ $offset }}" r="38" cx="44" cy="44" />
                                                            </svg>
                                                        </div>
                                                    </div>
                                                </lifeform-avatar-xp-holder>
                                                <div class="bonusValue">{{ __('t_lifeforms.bonuses_page.bonus') }}: {{ number_format($race['bonus_pct'], 1) }}%</div>
                                            </lifeform-avatar>
                                        </lifeform-item>
                                    @endforeach
                                </lifeform-items>
                            </bonus-item-content>
                        </lifeform-level-bonuses>
                    </bonus-items-holder>
                </div>

                <div class="lfsettingsContentWrapper">
                    <bonus-item-heading data-toggable="globalLifeformBonuses">
                        <arrow-icon></arrow-icon>
                        <div>{{ __('t_lifeforms.bonuses_page.global_info_title') }}</div>
                        <div class="info tooltip js_hideTipOnMobile" title="{{ __('t_lifeforms.bonuses_page.global_info_desc') }}">
                            <span class="icon icon_info"></span>
                        </div>
                    </bonus-item-heading>
                    <bonus-item-content data-toggable-target="globalLifeformBonuses" style="width: 100%;">
                        <bonus-item-content-holder>
                            <div style="text-align: left; color: #bdc3c7; line-height: 1.5; font-size: 11px;">
                                {{ __('t_lifeforms.bonuses_page.global_info_desc') }}
                            </div>
                        </bonus-item-content-holder>
                    </bonus-item-content>
                </div>

                <div class="lfsettingsContentWrapper">
                    <bonus-items-holder>
                        <lifeform-technology-bonuses>
                            <technology-bonus-category>
                                <bonus-item-heading class="toggable active" data-toggable="categoryResources">
                                    <arrow-icon></arrow-icon>
                                    <div>{{ __('t_lifeforms.bonuses_page.resource_bonuses') }}</div>
                                    <div class="info"></div>
                                </bonus-item-heading>
                                <bonus-item-content class="toggableTarget" data-toggable-target="categoryResources" style="display: flex;">
                                    <bonus-item-content-holder>
                                        <bonus-items style="margin-bottom: 4px;">
                                            <bonus-item w68>
                                                <div style="padding: 4px; color: #6f9fc8;">{{ __('t_lifeforms.bonuses_page.total') }}</div>
                                            </bonus-item>
                                        </bonus-items>
                                        @foreach ($resourceCategories as $bucketKey => $cat)
                                            @php
                                                $pBuildings = $overview['planet_resource_items'][$bucketKey] ?? [];
                                                $tPlanets = $overview['tech_resource_items'][$bucketKey] ?? [];
                                            @endphp
                                            <inner-bonus-item-heading data-toggable="subcategoryResources{{ $bucketKey }}">
                                                <arrow-icon></arrow-icon>
                                                <div class="subCategoryTitle">{{ $cat['title'] }}</div>
                                                <div class="subCategoryBonus {{ $cat['total'] > 0 ? 'ogx-bonus-val' : '' }}">{{ number_format($cat['total'], 2) }}%</div>
                                            </inner-bonus-item-heading>
                                            <bonus-item-content data-toggable-target="subcategoryResources{{ $bucketKey }}">
                                                <bonus-item-content-holder>
                                                    @if (count($pBuildings) > 0)
                                                        <bonus-category>
                                                            <inner-bonus-item-heading data-toggable="subBuildings{{ $bucketKey }}">
                                                                <arrow-icon></arrow-icon>
                                                                <div class="subCategoryTitle" style="font-size: 11px;">{{ __('t_lifeforms.bonuses_page.planet_buildings') }} ({{ $planet->getPlanetCoordinates()->asString() }})</div>
                                                                <div class="subCategoryBonus" style="font-size: 11px;">{{ number_format(collect($pBuildings)->sum('pct'), 2) }}%</div>
                                                            </inner-bonus-item-heading>
                                                            <bonus-item-content data-toggable-target="subBuildings{{ $bucketKey }}">
                                                                <bonus-item-content-holder blue-bordered-container>
                                                                    <space-object-technology>
                                                                        <space-object-technology-item w50 text-center style="padding: 4px; font-size: 11px;" text-blue>{{ __('t_lifeforms.bonuses_page.level') }}</space-object-technology-item>
                                                                        <space-object-technology-item w420 style="padding: 4px; font-size: 11px;" text-blue>{{ __('t_lifeforms.bonuses_page.technology') }}</space-object-technology-item>
                                                                        <space-object-technology-item w100 text-center style="padding: 4px; font-size: 11px;" text-blue>{{ __('t_lifeforms.bonuses_page.total') }}</space-object-technology-item>
                                                                    </space-object-technology>
                                                                    @foreach ($pBuildings as $bRow)
                                                                        <space-object-technology>
                                                                            <space-object-technology-item w50 text-center light-background style="padding: 4px; font-size: 11px; display: flex; align-items: center; justify-content: center;">{{ $bRow['level'] }}</space-object-technology-item>
                                                                            <space-object-technology-item w420 light-background style="padding: 4px; font-size: 11px; display: flex; align-items: center; gap: 4px;">
                                                                                <span>{{ $bRow['title'] }}</span>
                                                                            </space-object-technology-item>
                                                                            <space-object-technology-item w100 text-center light-background style="padding: 4px; font-size: 11px; display: flex; align-items: center; justify-content: center;">{{ number_format($bRow['pct'], 2) }}%</space-object-technology-item>
                                                                        </space-object-technology>
                                                                    @endforeach
                                                                </bonus-item-content-holder>
                                                            </bonus-item-content>
                                                        </bonus-category>
                                                    @endif
                                                    @foreach ($tPlanets as $pid => $pData)
                                                        <bonus-category>
                                                            <inner-bonus-item-heading data-toggable="subTechPlanet{{ $bucketKey }}{{ $pid }}">
                                                                <arrow-icon></arrow-icon>
                                                                <div class="subCategoryTitle" style="font-size: 11px;">{{ $pData['label'] }}</div>
                                                                <div class="subCategoryBonus" style="font-size: 11px;">{{ number_format(collect($pData['rows'])->sum('pct'), 2) }}%</div>
                                                            </inner-bonus-item-heading>
                                                            <bonus-item-content data-toggable-target="subTechPlanet{{ $bucketKey }}{{ $pid }}">
                                                                <bonus-item-content-holder blue-bordered-container>
                                                                    <space-object-technology>
                                                                        <space-object-technology-item w50 text-center style="padding: 4px; font-size: 11px;" text-blue>{{ __('t_lifeforms.bonuses_page.slot') }}</space-object-technology-item>
                                                                        <space-object-technology-item w50 text-center style="padding: 4px; font-size: 11px;" text-blue>{{ __('t_lifeforms.bonuses_page.level') }}</space-object-technology-item>
                                                                        <space-object-technology-item w420 style="padding: 4px; font-size: 11px;" text-blue>{{ __('t_lifeforms.bonuses_page.technology') }}</space-object-technology-item>
                                                                        <space-object-technology-item w100 text-center style="padding: 4px; font-size: 11px;" text-blue>{{ __('t_lifeforms.bonuses_page.total') }}</space-object-technology-item>
                                                                    </space-object-technology>
                                                                    @foreach ($pData['rows'] as $tRow)
                                                                        <space-object-technology>
                                                                            <space-object-technology-item w50 text-center light-background style="padding: 4px; font-size: 11px; display: flex; align-items: center; justify-content: center;">{{ $tRow['slot'] }}</space-object-technology-item>
                                                                            <space-object-technology-item w50 text-center light-background style="padding: 4px; font-size: 11px; display: flex; align-items: center; justify-content: center;">{{ $tRow['level'] }}</space-object-technology-item>
                                                                            <space-object-technology-item w420 light-background style="padding: 4px; font-size: 11px; display: flex; align-items: center; gap: 4px;">
                                                                                <technology-icon lifeform lifeformTech{{ $tRow['id'] }} sq20 bordered class="tooltip" title="{{ $tRow['title'] }}"></technology-icon>
                                                                                <span>{{ $tRow['title'] }}</span>
                                                                            </space-object-technology-item>
                                                                            <space-object-technology-item w100 text-center light-background style="padding: 4px; font-size: 11px; display: flex; align-items: center; justify-content: center;">{{ number_format($tRow['pct'], 2) }}%</space-object-technology-item>
                                                                        </space-object-technology>
                                                                    @endforeach
                                                                </bonus-item-content-holder>
                                                            </bonus-item-content>
                                                        </bonus-category>
                                                    @endforeach
                                                </bonus-item-content-holder>
                                            </bonus-item-content>
                                        @endforeach
                                    </bonus-item-content-holder>
                                </bonus-item-content>
                            </technology-bonus-category>
                        </lifeform-technology-bonuses>
                    </bonus-items-holder>
                </div>

                <div class="lfsettingsContentWrapper">
                    <bonus-items-holder>
                        <lifeform-technology-bonuses>
                            <technology-bonus-category>
                                <bonus-item-heading class="toggable active" data-toggable="categoryShips">
                                    <arrow-icon></arrow-icon>
                                    <div>{{ __('t_lifeforms.bonuses_page.ship_bonuses') }}</div>
                                    <div class="info"></div>
                                </bonus-item-heading>
                                <bonus-item-content class="toggableTarget" data-toggable-target="categoryShips" style="display: flex;">
                                    <bonus-item-content-holder>
                                        <bonus-items style="margin-bottom: 4px; margin-right: 4px;">
                                            <bonus-item w68>
                                                <armor-icon icon-blue sq16 class="tooltip js_hideTipOnMobile" title="{{ __('t_lifeforms.bonuses_page.armor') }}"></armor-icon>
                                            </bonus-item>
                                            <bonus-item w68>
                                                <shield-icon icon-blue sq16 class="tooltip js_hideTipOnMobile" title="{{ __('t_lifeforms.bonuses_page.shield') }}"></shield-icon>
                                            </bonus-item>
                                            <bonus-item w68>
                                                <weapon-icon icon-blue sq16 class="tooltip js_hideTipOnMobile" title="{{ __('t_lifeforms.bonuses_page.weapon') }}"></weapon-icon>
                                            </bonus-item>
                                            <bonus-item w68>
                                                <speed-icon icon-blue sq16 class="tooltip js_hideTipOnMobile" title="{{ __('t_lifeforms.bonuses_page.speed') }}"></speed-icon>
                                            </bonus-item>
                                            <bonus-item w68>
                                                <cargo-icon icon-blue sq16 class="tooltip js_hideTipOnMobile" title="{{ __('t_lifeforms.bonuses_page.cargo') }}"></cargo-icon>
                                            </bonus-item>
                                            <bonus-item w68>
                                                <fuel-icon icon-blue sq16 class="tooltip js_hideTipOnMobile" title="{{ __('t_lifeforms.bonuses_page.fuel_tooltip') }}"></fuel-icon>
                                            </bonus-item>
                                        </bonus-items>
                                        @foreach ($overview['ship_rows'] as $ship)
                                            <inner-bonus-item-heading style="height: 30px; cursor: default;">
                                                <technology-icon regular {{ $ship['sprite'] }} sq20 bordered></technology-icon>
                                                <div class="subCategoryTitle" style="margin-left: 6px;">{{ $ship['title'] }}</div>
                                                <bonus-items>
                                                    <bonus-item w68 class="{{ $ship['armor'] > 0 ? 'ogx-bonus-val' : '' }}">{{ $ship['armor'] > 0 ? number_format($ship['armor'], 2) . '%' : '-' }}</bonus-item>
                                                    <bonus-item w68 class="{{ $ship['shield'] > 0 ? 'ogx-bonus-val' : '' }}">{{ $ship['shield'] > 0 ? number_format($ship['shield'], 2) . '%' : '-' }}</bonus-item>
                                                    <bonus-item w68 class="{{ $ship['weapon'] > 0 ? 'ogx-bonus-val' : '' }}">{{ $ship['weapon'] > 0 ? number_format($ship['weapon'], 2) . '%' : '-' }}</bonus-item>
                                                    <bonus-item w68 class="{{ $ship['speed'] > 0 ? 'ogx-bonus-val' : '' }}">{{ $ship['speed'] > 0 ? number_format($ship['speed'], 2) . '%' : '-' }}</bonus-item>
                                                    <bonus-item w68 class="{{ $ship['cargo'] > 0 ? 'ogx-bonus-val' : '' }}">{{ $ship['cargo'] > 0 ? number_format($ship['cargo'], 2) . '%' : '-' }}</bonus-item>
                                                    <bonus-item w68 class="{{ $ship['fuel'] > 0 ? 'ogx-bonus-val' : '' }}">{{ $ship['fuel'] > 0 ? '-' . number_format($ship['fuel'], 2) . '%' : '-' }}</bonus-item>
                                                </bonus-items>
                                            </inner-bonus-item-heading>
                                        @endforeach
                                    </bonus-item-content-holder>
                                </bonus-item-content>
                            </technology-bonus-category>
                        </lifeform-technology-bonuses>
                    </bonus-items-holder>
                </div>

                <div class="lfsettingsContentWrapper">
                    <bonus-items-holder>
                        <lifeform-technology-bonuses>
                            <technology-bonus-category>
                                <bonus-item-heading class="toggable active" data-toggable="categoryDefenses">
                                    <arrow-icon></arrow-icon>
                                    <div>{{ __('t_lifeforms.bonuses_page.defense_bonuses') }}</div>
                                    <div class="info"></div>
                                </bonus-item-heading>
                                <bonus-item-content class="toggableTarget" data-toggable-target="categoryDefenses" style="display: flex;">
                                    <bonus-item-content-holder>
                                        <bonus-items style="margin-bottom: 4px; margin-right: 4px;">
                                            <bonus-item w68>
                                                <armor-icon icon-blue sq16 class="tooltip js_hideTipOnMobile" title="{{ __('t_lifeforms.bonuses_page.armor') }}"></armor-icon>
                                            </bonus-item>
                                            <bonus-item w68>
                                                <shield-icon icon-blue sq16 class="tooltip js_hideTipOnMobile" title="{{ __('t_lifeforms.bonuses_page.shield') }}"></shield-icon>
                                            </bonus-item>
                                            <bonus-item w68>
                                                <weapon-icon icon-blue sq16 class="tooltip js_hideTipOnMobile" title="{{ __('t_lifeforms.bonuses_page.weapon') }}"></weapon-icon>
                                            </bonus-item>
                                        </bonus-items>
                                        @foreach ($overview['defense_rows'] as $def)
                                            <inner-bonus-item-heading style="height: 30px; cursor: default;">
                                                <technology-icon regular {{ $def['sprite'] }} sq20 bordered></technology-icon>
                                                <div class="subCategoryTitle" style="margin-left: 6px;">{{ $def['title'] }}</div>
                                                <bonus-items>
                                                    <bonus-item w68 class="{{ $def['armor'] > 0 ? 'ogx-bonus-val' : '' }}">{{ $def['armor'] > 0 ? number_format($def['armor'], 2) . '%' : '-' }}</bonus-item>
                                                    <bonus-item w68 class="{{ $def['shield'] > 0 ? 'ogx-bonus-val' : '' }}">{{ $def['shield'] > 0 ? number_format($def['shield'], 2) . '%' : '-' }}</bonus-item>
                                                    <bonus-item w68 class="{{ $def['weapon'] > 0 ? 'ogx-bonus-val' : '' }}">{{ $def['weapon'] > 0 ? number_format($def['weapon'], 2) . '%' : '-' }}</bonus-item>
                                                </bonus-items>
                                            </inner-bonus-item-heading>
                                        @endforeach
                                    </bonus-item-content-holder>
                                </bonus-item-content>
                            </technology-bonus-category>
                        </lifeform-technology-bonuses>
                    </bonus-items-holder>
                </div>

                @php
                    $classBonusPct = ($eb['class_bonus'] ?? 0.0) * 100.0;
                @endphp
                <div class="lfsettingsContentWrapper">
                    <bonus-items-holder>
                        <lifeform-technology-bonuses>
                            <technology-bonus-category>
                                <bonus-item-heading class="toggable active" data-toggable="categoryClasses">
                                    <arrow-icon></arrow-icon>
                                    <div>{{ __('t_lifeforms.bonuses_page.class_bonuses') }}</div>
                                    <div class="info"></div>
                                </bonus-item-heading>
                                <bonus-item-content class="toggableTarget" data-toggable-target="categoryClasses" style="display: flex;">
                                    <bonus-item-content-holder>
                                        @foreach (['class_collector', 'class_general', 'class_discoverer'] as $classKey)
                                            <inner-bonus-item-heading style="height: 26px; cursor: default;">
                                                <div class="subCategoryTitle">{{ __('t_lifeforms.bonuses_page.' . $classKey) }}</div>
                                                <bonus-items>
                                                    <bonus-item style="width: auto; white-space: nowrap;" class="{{ $classBonusPct > 0 ? 'ogx-bonus-val' : '' }}">
                                                        {{ __('t_lifeforms.bonuses_page.total') }} : {{ number_format($classBonusPct, 0) }} %
                                                    </bonus-item>
                                                </bonus-items>
                                            </inner-bonus-item-heading>
                                        @endforeach
                                    </bonus-item-content-holder>
                                </bonus-item-content>
                            </technology-bonus-category>
                        </lifeform-technology-bonuses>
                    </bonus-items-holder>
                </div>

                <div class="lfsettingsContentWrapper">
                    <bonus-items-holder>
                        <lifeform-technology-bonuses>
                            <technology-bonus-category>
                                <bonus-item-heading class="toggable active" data-toggable="categoryMisc">
                                    <arrow-icon></arrow-icon>
                                    <div>{{ __('t_lifeforms.bonuses_page.misc_bonuses') }}</div>
                                    <div class="info"></div>
                                </bonus-item-heading>
                                <bonus-item-content class="toggableTarget" data-toggable-target="categoryMisc" style="display: flex;">
                                    <bonus-item-content-holder>
                                        <bonus-items style="margin-bottom: 4px; margin-right: 4px;">
                                            <bonus-item w68>
                                                <div style="padding: 4px; color: #6f9fc8;">{{ __('t_lifeforms.bonuses_page.total') }}</div>
                                            </bonus-item>
                                        </bonus-items>
                                        @foreach ($overview['misc_rows'] as $mRow)
                                            <inner-bonus-item-heading style="height: 26px; cursor: default;">
                                                <div class="subCategoryTitle">{{ __('t_lifeforms.bonuses_page.' . $mRow['key']) }}</div>
                                                <bonus-items>
                                                    <bonus-item w68 class="{{ $mRow['val'] > 0 ? 'ogx-bonus-val' : '' }}">
                                                        {{ $mRow['unit'] === '%' ? number_format($mRow['val'], 2) . '%' : '+' . number_format($mRow['val'], 0) }}
                                                    </bonus-item>
                                                </bonus-items>
                                            </inner-bonus-item-heading>
                                        @endforeach
                                    </bonus-item-content-holder>
                                </bonus-item-content>
                            </technology-bonus-category>
                        </lifeform-technology-bonuses>
                    </bonus-items-holder>
                </div>
            </div>
        </div>
        <div class="footerRS"></div>
    </div>
</div>
@endsection
