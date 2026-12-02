@extends('ingame.layouts.main')

@section('content')

    @if (session('status'))
        <div class="alert alert-success">
            {{ session('status') }}
        </div>
    @endif

    @if (session('error'))
        <div class="alert alert-danger">
            {{ session('error') }}
        </div>
    @endif

    <div id="eventboxContent" style="display: none">
        <img height="16" width="16" src="/img/icons/3f9884806436537bdec305aa26fc60.gif">
    </div>

    <div id="inhalt" class="officers">
        <div id="planet">
            <div id="header_text">
                <h2>{{ __('t_ingame.premium.recruit_officers') }}</h2>
            </div>

            <div id="detail" class="detail_screen small">
                <div id="techDetailLoading"></div>
            </div>

        </div>	<div class="c-left"></div>
        <div class="c-right"></div>
        <div id="buttonz">
            <div class="header">
                <h2>{{ __('t_ingame.premium.your_officers') }}</h2>
            </div>
            <div class="content">
                <p class="stimulus">
                    {{ __('t_ingame.premium.intro_text') }}</p>

                <ul id="building">
                    <li class="on button" id="button1">
                        <div class="premium1">
                            <div class="officers100 darkMatter">
                                <a tabindex="1" href="{{ Route::has('darkmatter.index') ? route('darkmatter.index') : route('premium.index') }}" title="{{ __('t_ingame.premium.info_dark_matter') }}" class="detail_button tooltip js_hideTipOnMobile" ref="1">
                                    <span class="ecke">
                                        <span class="level">
                                            {{ number_format($darkMatter, 0, ',', '.') }}
                                        </span>
                                    </span>
                                </a>
                            </div>
                        </div>
                    </li>
                    <li class="{{ $hasCommander ? 'on ' : '' }}button" id="button2">
                        <div class="premium">
                            <div class="officers100 commander">
                                <a tabindex="2" href="javascript:void(0);" onclick="showOfficerDetail('2'); return false;" title="{{ __('t_ingame.premium.info_commander') }}" ref="2" class="detail_button tooltip js_hideTipOnMobile">
                                    <span class="ecke">
                                        <span class="level">
                                            @if($hasCommander)
                                                <span class="undermark" style="color: #9c0; font-weight: bold; padding: 0 4px;">&#10003;</span>
                                            @endif
                                        </span>
                                    </span>
                                </a>
                            </div>
                        </div>
                    </li>
                    <li class="{{ $hasAdmiral ? 'on ' : '' }}button" id="button3">
                        <div class="premium">
                            <div class="officers100 admiral">
                                <a tabindex="3" href="javascript:void(0);" onclick="showOfficerDetail('3'); return false;" title="{{ __('t_ingame.premium.info_admiral') }}" ref="3" class="detail_button tooltip js_hideTipOnMobile">
                                    <span class="ecke">
                                        <span class="level">
                                            @if($hasAdmiral)
                                                <span class="undermark" style="color: #9c0; font-weight: bold; padding: 0 4px;">&#10003;</span>
                                            @endif
                                        </span>
                                    </span>
                                </a>
                            </div>
                        </div>
                    </li>
                    <li class="{{ $hasEngineer ? 'on ' : '' }}button" id="button4">
                        <div class="premium">
                            <div class="officers100 engineer">
                                <a tabindex="4" href="javascript:void(0);" onclick="showOfficerDetail('4'); return false;" title="{{ __('t_ingame.premium.info_engineer') }}" ref="4" class="detail_button tooltip js_hideTipOnMobile">
                                    <span class="ecke">
                                        <span class="level">
                                            @if($hasEngineer)
                                                <span class="undermark" style="color: #9c0; font-weight: bold; padding: 0 4px;">&#10003;</span>
                                            @endif
                                        </span>
                                    </span>
                                </a>
                            </div>
                        </div>
                    </li>
                    <li class="{{ $hasGeologist ? 'on ' : '' }}button" id="button5">
                        <div class="premium">
                            <div class="officers100 geologist">
                                <a tabindex="5" href="javascript:void(0);" onclick="showOfficerDetail('5'); return false;" title="{{ __('t_ingame.premium.info_geologist') }}" ref="5" class="detail_button tooltip js_hideTipOnMobile">
                                    <span class="ecke">
                                        <span class="level">
                                            @if($hasGeologist)
                                                <span class="undermark" style="color: #9c0; font-weight: bold; padding: 0 4px;">&#10003;</span>
                                            @endif
                                        </span>
                                    </span>
                                </a>
                            </div>
                        </div>
                    </li>
                    <li class="{{ $hasTechnocrat ? 'on ' : '' }}button" id="button6">
                        <div class="premium">
                            <div class="officers100 technocrat">
                                <a tabindex="6" href="javascript:void(0);" onclick="showOfficerDetail('6'); return false;" title="{{ __('t_ingame.premium.info_technocrat') }}" ref="6" class="detail_button tooltip js_hideTipOnMobile">
                                    <span class="ecke">
                                        <span class="level">
                                            @if($hasTechnocrat)
                                                <span class="undermark" style="color: #9c0; font-weight: bold; padding: 0 4px;">&#10003;</span>
                                            @endif
                                        </span>
                                    </span>
                                </a>
                            </div>
                        </div>
                    </li>
                    <li class="{{ $hasStaff ? 'on ' : '' }}button" id="button12">
                        <div class="premium">
                            <div class="officers100 allOfficers">
                                <a tabindex="12" href="javascript:void(0);" onclick="showOfficerDetail('12'); return false;" title="{{ __('t_ingame.premium.info_commanding_staff') }}" ref="12" class="detail_button tooltip js_hideTipOnMobile">
                                    <span class="ecke">
                                        <span class="level">
                                            @if($hasStaff)
                                                <span class="undermark" style="color: #9c0; font-weight: bold; padding: 0 4px;">&#10003;</span>
                                            @endif
                                        </span>
                                    </span>
                                </a>
                            </div>
                            <div class="remaining tooltip" title="">
                                <span class="remDate">{{ __('t_ingame.premium.remaining_officers', ['current' => $activeCount, 'max' => 5]) }}</span>
                            </div>
                        </div>
                    </li>

                    <li class="allOfficers {{ $hasStaff ? 'on' : 'off' }}">
                        <span title="{{ __('t_ingame.premium.benefit_fleet_slots_title') }}" class="tooltipCustom tooltipTop">{{ __('t_ingame.premium.benefit_fleet_slots') }}</span><span title="{{ __('t_ingame.premium.benefit_energy_title') }}" class="tooltipCustom tooltipTop">{{ __('t_ingame.premium.benefit_energy') }}</span><span title="{{ __('t_ingame.premium.benefit_mines_title') }}" class="tooltipCustom tooltipTop">{{ __('t_ingame.premium.benefit_mines') }}</span><span title="{{ __('t_ingame.premium.benefit_espionage_title') }}" class="tooltipCustom tooltipTop">{{ __('t_ingame.premium.benefit_espionage') }}</span>            </li>
                </ul>
                <br class="clearfloat">
                <div class="footer"></div>
            </div>
        </div>
    </div>

    <script type="text/javascript">
        var detailUrl = "{{ route('premium.ajax') }}";

        function showOfficerDetail(refId) {
            var $detail = $('#detail');
            var $header = $('#header_text');

            $(".detail_button").removeClass("active");
            $("a.detail_button[ref='" + refId + "']").addClass("active");

            $header.hide();
            $detail.css({
                display: 'block',
                height: '250px',
                position: 'relative'
            }).html('<div id="techDetailLoading" style="display:block;"></div>');

            $('html, body').animate({ scrollTop: 0 }, 200);

            $.get(detailUrl, {type: refId}, function (data) {
                $detail.html(data);
                $("#techDetailLoading").hide();
            }).fail(function () {
                $detail.html('<div style="padding: 20px; color: #d43635;"><a href="javascript:void(0);" class="close_details" onclick="hideOfficerDetail();"></a>{{ __("Error loading details.") }}</div>');
            });
        }

        function hideOfficerDetail() {
            $('#detail').hide();
            $('#header_text').show();
            $(".detail_button").removeClass("active");
        }

        $(document).ready(function () {
            // Click handler on officer / dark matter buttons
            $(document).off('click', '.officers a.slideIn').on('click', '.officers a.slideIn', function (e) {
                e.preventDefault();
                e.stopPropagation();
                var ref = $(this).attr('ref');
                if (ref) {
                    showOfficerDetail(ref);
                }
            });

            // Close button handler
            $(document).off('click', '.officers .close_details').on('click', '.officers .close_details', function (e) {
                e.preventDefault();
                hideOfficerDetail();
            });

            @if(!empty($openDetail))
            showOfficerDetail('{{ $openDetail }}');
            @endif
        });
    </script>

@endsection
