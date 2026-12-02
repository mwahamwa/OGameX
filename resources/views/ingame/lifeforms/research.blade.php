@extends('ingame.layouts.main')

@section('content')
@if (session('status'))
    <div class="alert alert-success">
        {{ session('status') }}
    </div>
@endif

<div id="lfresearchcomponent" class="maincontent">
    <div id="lfresearch">
        <div class="c-left"></div>
        <div class="c-right"></div>
        <header data-anchor="technologyDetails" data-technologydetails-size="large" style="background-image: url('{{ asset('img/headers/facilities/normal.jpg') }}');">
            <h2>{{ __('t_lifeforms.research_page.title') }} - {{ $planet->getPlanetName() }}</h2>
            <div id="slot01" class="slot ">
                {{ __('t_lifeforms.research_page.artifacts_collected') }}&nbsp;: {{ $artifacts }}/3600
            </div>
        </header>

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
            @php
                $anySlotUnlocked = collect($slotsData)->contains(fn (array $slotItem): bool => (bool) ($slotItem['isUnlocked'] ?? false));
            @endphp
            @if (!$anySlotUnlocked)
                <div id="additionalinformation" class="tech-tree-locked-message">
                    <span class="icon icon_warning"></span>
                    <p>{{ __('t_lifeforms.research_page.research_disabled') }}</p>
                    <span class="icon icon_warning"></span>
                </div>
            @endif

            <div id="technologies">
                @php
                    $tierMap = [
                        1 => ['title' => __('t_lifeforms.research_page.tier_research_header', ['tier' => 1]), 'pop' => $demographics['pop_t1'] ?? 0, 'slots' => range(1, 6)],
                        2 => ['title' => __('t_lifeforms.research_page.tier_research_header', ['tier' => 2]), 'pop' => $demographics['pop_t2'] ?? 0, 'slots' => range(7, 12)],
                        3 => ['title' => __('t_lifeforms.research_page.tier_research_header', ['tier' => 3]), 'pop' => $demographics['pop_t3'] ?? 0, 'slots' => range(13, 18)],
                    ];
                @endphp

                @foreach ($tierMap as $tierNum => $tierInfo)
                    <div class="tier{{ $tierNum }}Container">
                        <h3>
                            {{ $tierInfo['title'] }}
                        </h3>

                        <div class="populationSubHeading">
                            <span>{{ __('t_lifeforms.population') }}: {{ number_format($tierInfo['pop']) }}</span>
                        </div>

                        <ul class="icons">
                            @foreach ($tierInfo['slots'] as $slot)
                                @php
                                    $item = $slotsData[$slot] ?? null;
                                    $isUnlocked = $item['isUnlocked'] ?? false;
                                    $tech = $item['tech'] ?? null;
                                    $level = $item['level'] ?? 0;
                                    $canAfford = $item['canAfford'] ?? false;
                                @endphp

                                @if ($tech)
                                    @php
                                        $status = 'off';
                                        $titleWithStatus = $tech->title;
                                        if ($isUnlocked) {
                                            $status = $canAfford ? 'on' : 'disabled';
                                            if (!$canAfford) {
                                                $titleWithStatus .= '<br/>' . __('t_lifeforms.research_page.not_enough_resources');
                                            }
                                        } else {
                                            $titleWithStatus .= '<br/>' . __('t_lifeforms.research_page.requirements_not_met');
                                        }
                                    @endphp
                                    <li class="technology lifeformTech{{ $tech->id }} hasDetails tooltip hideTooltipOnMouseenter js_hideTipOnMobile ipiHintable"
                                        data-technology="{{ $tech->id }}"
                                        data-slot="{{ $slot }}"
                                        data-status="{{ $status }}"
                                        aria-label="{{ $tech->title }}"
                                        data-is-spaceprovider="1"
                                        data-ipi-hint="ipiTechnologylifeformTech{{ $tech->id }}"
                                        data-tooltip-title="{{ $titleWithStatus }}">
                                        <span class="icon lifeformsprite sprite_medium medium lifeformTech{{ $tech->id }}">
                                            @if ($isUnlocked && $canAfford)
                                                <button class="upgrade tooltip hideOthers js_hideTipOnMobile"
                                                        type="button"
                                                        aria-label="{{ $tech->title }} : {{ __('t_lifeforms.buildings_page.upgrade_to_level', ['level' => $level + 1]) }}"
                                                        title="{{ $tech->title }} : {{ __('t_lifeforms.buildings_page.upgrade_to_level', ['level' => $level + 1]) }}"
                                                        data-technology="{{ $tech->id }}"
                                                        data-is-spaceprovider="1"
                                                        data-tooltip-title="{{ $tech->title }} : {{ __('t_lifeforms.buildings_page.upgrade_to_level', ['level' => $level + 1]) }}">
                                                </button>
                                                <button class="buildmulti tooltip js_hideTipOnMobile"
                                                        type="button"
                                                        title="+5 ({{ $tech->title }})"
                                                        data-technology="{{ $tech->id }}"
                                                        data-is-spaceprovider="1">+5
                                                </button>
                                            @endif
                                            <span class="level" data-value="{{ $level }}" data-bonus="0">
                                                <span class="stockAmount">{{ $level }}</span>
                                                <span class="bonus"></span>
                                            </span>
                                        </span>
                                    </li>
                                @else
                                    <li class="technology tooltip hideTooltipOnMouseenter js_hideTipOnMobile"
                                        data-technology=""
                                        data-slot="{{ $slot }}"
                                        data-status=""
                                        data-is-spaceprovider=""
                                        aria-label="{{ __('t_lifeforms.research_page.tech_tree_locked') }}"
                                        data-tooltip-title="{{ __('t_lifeforms.research_page.tech_tree_locked') }}">
                                        <span class="icon medium research-disallowed"></span>
                                    </li>
                                @endif
                            @endforeach
                        </ul>

                        <div class="buttons">
                            @php
                                $tierTotalLevels = 0;
                                foreach ($tierInfo['slots'] as $slotIdx) {
                                    $tierTotalLevels += (int) ($slotsData[$slotIdx]['level'] ?? 0);
                                }
                            @endphp
                            @if ($tierTotalLevels > 0)
                                <a id="resetTier{{ $tierNum }}" class="build-it btn-reset-tier tooltip hideTooltipOnMouseenter js_hideTipOnMobile"
                                   href="javascript:void(0);"
                                   style="cursor: pointer;"
                                   data-tier="{{ $tierNum }}"
                                   data-tooltip-title="{{ __('t_lifeforms.research_page.reset_confirm', ['tier' => $tierNum]) }}">
                                    <span>{{ __('t_lifeforms.research_page.reset_tier') }}&nbsp;{{ $tierNum }}</span>
                                </a>
                            @else
                                <a id="resetTier{{ $tierNum }}" class="build-it_disabled tooltip hideTooltipOnMouseenter js_hideTipOnMobile"
                                   href="javascript:void(0);"
                                   style="cursor: not-allowed;"
                                   data-tier="{{ $tierNum }}"
                                   data-enabled="false"
                                   data-tooltip-title="{{ __('t_lifeforms.research_page.tech_tree_locked') }}">
                                    <span>{{ __('t_lifeforms.research_page.reset_tier') }}&nbsp;{{ $tierNum }}</span>
                                </a>
                            @endif
                        </div>
                    </div>
                @endforeach
            </div>
        @endif
    </div>

    <div id="productionboxBottom">
        <div class="productionBoxBuildings boxColumn building">
            <div id="productionboxlfbuildingcomponent" class="productionboxlfbuilding injectedComponent parent lfresearch">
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
            <div id="productionboxlfresearchcomponent" class="productionboxlfresearch injectedComponent parent lfresearch">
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

    <div id="technologydetailscomponent" class="technologydetails injectedComponent parent lfresearch">
        <script type="text/javascript">
            var planetMoveInProgress = {{ !empty($planet_move_in_progress) ? 'true' : 'false' }};
            var scheduleBuildListEntryUrl = '{{ route('lifeforms.research.upgrade') }}';
            var loca = {!! json_encode([
                'LOCA_ALL_NOTICE' => __('t_ingame.buildings.loca_notice'),
                'LOCA_ALL_NETWORK_ATTENTION' => __('t_ingame.shared.caution'),
                'locaDemolishStructureQuestion' => __('t_ingame.buildings.loca_demolish'),
                'LOCA_ALL_YES' => __('t_ingame.shared.yes'),
                'LOCA_ALL_NO' => __('t_ingame.shared.no'),
                'LOCA_LIFEFORM_BONUS_CAP_REACHED_WARNING' => __('t_ingame.buildings.loca_lifeform_cap'),
            ]) !!};

            var technologyDetailsEndpoint = "{{ route('lifeforms.research.ajax') }}";
            var selectCharacterClassEndpoint = "";
            var deselectCharacterClassEndpoint = "";

            var technologyDetails = new TechnologyDetails({
                technologyDetailsEndpoint: technologyDetailsEndpoint,
                selectCharacterClassEndpoint: selectCharacterClassEndpoint,
                deselectCharacterClassEndpoint: deselectCharacterClassEndpoint,
                loca: loca
            });
            technologyDetails.init();

            var resetConfirmTemplate = @json(__('t_lifeforms.research_page.reset_confirm', ['tier' => '__TIER__']));
            var researchResetSuccessMsg = @json(__('t_lifeforms.research_page.research_reset_success'));
            var researchResetErrorMsg = @json(__('t_lifeforms.research_page.reset_error'));

            $(document).on('click', '.btn-reset-tier', function(e) {
                e.preventDefault();
                var tier = $(this).data('tier');
                if (!tier) return;

                var confirmMsg = resetConfirmTemplate.replace('__TIER__', tier);
                if (!confirm(confirmMsg)) {
                    return;
                }

                var csrfToken = (typeof token !== 'undefined' ? token : $('meta[name="csrf-token"]').attr('content'));
                $.ajax({
                    url: "{{ route('lifeforms.research.reset-tier') }}",
                    type: 'POST',
                    data: {
                        _token: csrfToken,
                        tier: tier
                    },
                    success: function(response) {
                        if (response.newAjaxToken) {
                            token = response.newAjaxToken;
                            window.token = response.newAjaxToken;
                            $('meta[name="csrf-token"]').attr('content', response.newAjaxToken);
                        }
                        if (typeof fadeBox === 'function') {
                            fadeBox(response.message || researchResetSuccessMsg, false);
                        } else {
                            alert(response.message || researchResetSuccessMsg);
                        }
                        setTimeout(function() {
                            window.location.reload();
                        }, 600);
                    },
                    error: function(xhr) {
                        var err = (xhr.responseJSON && xhr.responseJSON.error) ? xhr.responseJSON.error : researchResetErrorMsg;
                        if (typeof fadeBox === 'function') {
                            fadeBox(err, true);
                        } else {
                            alert(err);
                        }
                    }
                });
            });
        </script>
    </div>
@endsection
