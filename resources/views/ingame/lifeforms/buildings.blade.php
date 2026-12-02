@extends('ingame.layouts.main')

@section('content')
@if (session('status'))
    <div class="alert alert-success">
        {{ session('status') }}
    </div>
@endif

<div id="lfbuildingscomponent" class="maincontent">
    <div id="lfbuildings">
        <div class="c-left"></div>
        <div class="c-right"></div>
        @php
            $speciesName = match($lifeform->lifeform_type) {
                \OGame\Enums\LifeformType::HUMANS => 'humans',
                \OGame\Enums\LifeformType::ROCKTAL => 'rocktal',
                \OGame\Enums\LifeformType::MECHAS => 'mechas',
                \OGame\Enums\LifeformType::KAELESH => 'kaelesh',
                default => 'humans',
            };
            $headerBg = "/img/headers/lfbuildings/{$speciesName}.jpg";
        @endphp
        <header data-anchor="technologyDetails" data-technologydetails-size="large" style="background: url('{{ $headerBg }}') no-repeat center; position: relative;">
            <h2>{{ __('t_lifeforms.buildings_page.title') }} - {{ $planet->getPlanetName() }}</h2>
            
            {{-- Upper Slot: Lifeform Development --}}
            <div id="slot02" class="slot lfSlot ipiHintable" data-ipi-hint="ipiToolbarLifeformresearch">
                <a href="{{ route('lifeforms.research') }}">
                    {{ __('t_lifeforms.buildings_page.hub_title') }}
                </a>
            </div>

            {{-- Lower Slot: Lifeform Manager --}}
            <div id="slot01" class="slot">
                <a href="{{ route('lifeforms.index') }}">
                    {{ __('t_lifeforms.buildings_page.manager_title') }}
                </a>
            </div>
        </header>

        <style>
            header div#slot02.lfSlot a::before {
                left: 8px;
            }
        </style>

        <div id="technologydetails_wrapper"><div id="technologydetails_content"></div></div>

        @if ($lifeform->lifeform_type === \OGame\Enums\LifeformType::NONE)
            <div class="tech-tree-locked-message" style="margin: 20px auto; max-width: 600px; text-align: center; padding: 20px; background: rgba(0,0,0,0.6); border: 1px solid #333;">
                <span class="icon icon_warning"></span>
                <p>{{ __('t_lifeforms.buildings_page.must_choose_species') }}</p>
                <a href="{{ route('lifeforms.index') }}" class="btn_blue" style="margin-top: 10px; display: inline-block; padding: 6px 15px;">
                    {{ __('t_lifeforms.buildings_page.choose_species_btn') }}
                </a>
            </div>
        @else
            <div id="technologies">
                <h3>
                    {{ __('t_lifeforms.buildings_page.title') }}
                </h3>
                <ul class="icons">
                    @foreach ($buildingsData as $item)
                        @php
                            /** @var \OGame\GameObjects\Models\LifeformBuildingObject $b */
                            $b = $item['object'];
                            $level = $item['level'];
                            $canAfford = $item['canAfford'];
                            $requirementsMet = $item['requirementsMet'] ?? true;
                            if (!$requirementsMet) {
                                $status = 'off';
                                $titleWithStatus = $b->title . '<br/>' . __('t_ingame.buildings.requirements_not_met');
                            } elseif (!$canAfford) {
                                $status = 'disabled';
                                $titleWithStatus = $b->title . '<br/>' . __('t_ingame.buildings.not_enough_resources');
                            } else {
                                $status = 'on';
                                $titleWithStatus = $b->title;
                            }
                        @endphp
                        <li class="technology lifeformTech{{ $b->id }} hasDetails tooltip hideTooltipOnMouseenter js_hideTipOnMobile ipiHintable"
                            data-technology="{{ $b->id }}"
                            data-status="{{ $status }}"
                            data-is-spaceprovider="1"
                            aria-label="{{ $b->title }}"
                            data-ipi-hint="ipiTechnologylifeformTech{{ $b->id }}"
                            data-tooltip-title="{{ $titleWithStatus }}">
                            <span class="icon lifeformsprite sprite_medium medium lifeformTech{{ $b->id }}">
                                @if ($requirementsMet && $canAfford)
                                    <button class="upgrade tooltip hideOthers js_hideTipOnMobile"
                                            type="button"
                                            aria-label="{{ $b->title }} : {{ __('t_lifeforms.buildings_page.upgrade_to_level', ['level' => $level + 1]) }}"
                                            title="{{ $b->title }} : {{ __('t_lifeforms.buildings_page.upgrade_to_level', ['level' => $level + 1]) }}"
                                            data-technology="{{ $b->id }}"
                                            data-is-spaceprovider="1"
                                            data-tooltip-title="{{ $b->title }} : {{ __('t_lifeforms.buildings_page.upgrade_to_level', ['level' => $level + 1]) }}">
                                    </button>
                                    <button class="buildmulti tooltip js_hideTipOnMobile"
                                            type="button"
                                            title="+5 ({{ $b->title }})"
                                            data-technology="{{ $b->id }}"
                                            data-is-spaceprovider="1">+5
                                    </button>
                                @endif
                                <span class="level" data-value="{{ $level }}" data-bonus="0">
                                    <span class="stockAmount">{{ $level }}</span>
                                    <span class="bonus"></span>
                                </span>
                            </span>
                        </li>
                    @endforeach
                </ul>
            </div>
        @endif
    </div>

    <div id="productionboxBottom">
        <div class="productionBoxBuildings boxColumn building">
            <div id="productionboxlfbuildingcomponent" class="productionboxlfbuilding injectedComponent parent lfbuildings">
                <div class="content-box-s">
                    <div class="header">
                        <h3>{{ __('t_lifeforms.buildings_page.title') }}</h3>
                    </div>
                    <div class="content">
                        <table cellspacing="0" cellpadding="0" class="construction active">
                            <tbody>
                                <tr>
                                    <td colspan="2" class="idle">
                                        <a class="tooltip js_hideTipOnMobile" href="{{ route('lifeforms.buildings') }}" data-tooltip-title="{{ __('t_ingame.buildqueue.no_buildings_idle_tooltip') }}">
                                            {{ __('t_lifeforms.buildings_page.no_building_in_progress') }}
                                            <br>
                                            ({{ __('t_lifeforms.buildings_page.to_buildings') }})
                                        </a>
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                    <div class="footer"></div>
                </div>
            </div>
        </div>

        <div class="productionBoxResearch boxColumn research">
            <div id="productionboxlfresearchcomponent" class="productionboxlfresearch injectedComponent parent lfbuildings">
                <div class="content-box-s">
                    <div class="header">
                        <h3>{{ __('t_lifeforms.research_page.title') }}</h3>
                    </div>
                    <div class="content">
                        <table cellspacing="0" cellpadding="0" class="construction active">
                            <tbody>
                                <tr>
                                    <td colspan="2" class="idle">
                                        <a class="tooltip js_hideTipOnMobile" href="{{ route('lifeforms.research') }}" data-tooltip-title="{{ __('t_ingame.buildqueue.no_research_idle_tooltip') }}">
                                            {{ __('t_lifeforms.buildings_page.no_research_in_progress') }}
                                            <br>
                                            ({{ __('t_lifeforms.buildings_page.to_lifeform_dev') }})
                                        </a>
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                    <div class="footer"></div>
                </div>
            </div>
        </div>

        <div class="productionBoxShips boxColumn ship"></div>
    </div>
    {{-- Last building slot warning --}}
    @include ('ingame.shared.buildings.last-building-slot-warning', ['planet' => $planet])
</div>

    <div id="technologydetailscomponent" class="technologydetails injectedComponent parent lfbuildings">
        <script type="text/javascript">
            var planetMoveInProgress = {{ !empty($planet_move_in_progress) ? 'true' : 'false' }};
            var scheduleBuildListEntryUrl = '{{ route('lifeforms.buildings.build') }}';
            var loca = {!! json_encode([
                'LOCA_ALL_NOTICE' => __('t_ingame.buildings.loca_notice'),
                'LOCA_ALL_NETWORK_ATTENTION' => __('t_ingame.shared.caution'),
                'locaDemolishStructureQuestion' => __('t_ingame.buildings.loca_demolish'),
                'LOCA_ALL_YES' => __('t_ingame.shared.yes'),
                'LOCA_ALL_NO' => __('t_ingame.shared.no'),
                'LOCA_LIFEFORM_BONUS_CAP_REACHED_WARNING' => __('t_ingame.buildings.loca_lifeform_cap'),
            ]) !!};

            var technologyDetailsEndpoint = "{{ route('lifeforms.buildings.ajax') }}";
            var selectCharacterClassEndpoint = "";
            var deselectCharacterClassEndpoint = "";

            var technologyDetails = new TechnologyDetails({
                technologyDetailsEndpoint: technologyDetailsEndpoint,
                selectCharacterClassEndpoint: selectCharacterClassEndpoint,
                deselectCharacterClassEndpoint: deselectCharacterClassEndpoint,
                loca: loca
            });
            technologyDetails.init();
        </script>
    </div>
@endsection
