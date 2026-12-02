@extends('ingame.layouts.main')

@section('content')

    @if (session('status'))
        <div class="alert alert-success" style="margin: 10px 0; padding: 10px 15px; background: rgba(34, 197, 94, 0.2); border: 1px solid #22c55e; color: #86efac; border-radius: 4px;">
            {{ session('status') }}
        </div>
    @endif

    @if (session('error'))
        <div class="alert alert-danger" style="margin: 10px 0; padding: 10px 15px; background: rgba(239, 68, 68, 0.2); border: 1px solid #ef4444; color: #fca5a5; border-radius: 4px;">
            {{ session('error') }}
        </div>
    @endif

    <div id="eventboxContent" style="display: none">
        <img height="16" width="16" src="/img/icons/3f9884806436537bdec305aa26fc60.gif">
    </div>

    <div id="inhalt" class="officers" style="position: relative;">
        {{-- Top Planet & Detail Banner Area (250px) --}}
        <div id="planet" style="background: url('/img/icons/7191f6cbf907558acffdb210b21656.jpg') no-repeat; height: 250px; position: relative;">
            <div id="header_text">
                <h2>{{ __('t_ingame.premium.info_dark_matter') }}</h2>
            </div>

            <div class="detail_screen small" style="position: absolute; top: 0; left: 0; width: 654px; height: 250px; background: url('/img/icons/5368907a3fd41c0a3a5bbf077fb24b.gif') no-repeat; display: block;">
                {{-- Big 200px Dark Matter orb graphic --}}
                <div class="image" style="position: absolute; top: 0; left: 0; width: 200px; height: 200px; margin: 0;">
                    <div class="officers200 darkMatter"></div>
                </div>

                {{-- Right column details --}}
                <div id="description" style="position: absolute; top: 0; left: 215px; width: 425px; height: 240px; padding-top: 12px; margin: 0; box-sizing: border-box;">
                    <h2 style="color: #d29d00; font-size: 14px; font-weight: bold; margin: 0 0 4px 0;">{{ __('t_ingame.premium.info_dark_matter') }}</h2>
                    <div style="margin: 0 0 6px 0;">
                        <span class="undermark" style="background: none; color: #ffd700; padding: 0; font-size: 15px; font-weight: bold; text-shadow: 0 0 8px rgba(255, 215, 0, 0.4);">
                            {{ number_format($darkMatter, 0, ',', '.') }} DM
                        </span>
                    </div>

                    <div style="color: #848484; font-size: 11px; line-height: 15px; margin-bottom: 10px;">
                        <p style="margin: 0;">{{ __('t_ingame.premium.dark_matter_description') }}</p>
                    </div>

                    <div style="background: rgba(13, 16, 20, 0.85); border: 1px solid #26323e; padding: 7px 10px; display: flex; flex-direction: column; align-items: center; text-align: center; gap: 4px;">
                        <div class="ogx-pill">{{ __('t_ingame.premium.economy_speed_info', ['speed' => $economySpeed]) }}</div>
                        <div style="color: #8f99a8; font-size: 10px;">{{ __('t_ingame.premium.current_planet_stock') }}</div>
                        <div style="color: #c4cdd5; font-size: 11px; display: flex; flex-wrap: wrap; justify-content: center; gap: 10px;">
                            <span><strong>M:</strong> {{ number_format($planetResources->metal->get(), 0, ',', '.') }}</span>
                            <span><strong>C:</strong> {{ number_format($planetResources->crystal->get(), 0, ',', '.') }}</span>
                            <span><strong>D:</strong> {{ number_format($planetResources->deuterium->get(), 0, ',', '.') }}</span>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <div class="c-left"></div>
        <div class="c-right"></div>

        <div class="contentbox ogx-box" style="margin-top: 6px;">
            <div class="header">
                <div class="c-left"></div>
                <div class="c-right"></div>
                <h2>{{ __('t_ingame.premium.info_dark_matter') }}</h2>
            </div>
            <div class="content">
                <div class="ogx-subbar">
                    <div class="ogx-tabs">
                        <button type="button" id="tabNavPacks" onclick="showDmPageTab('packs')" class="ogx-tab accent active" style="cursor:pointer;">{{ __('t_ingame.premium.tab_packs') }}</button>
                        <button type="button" id="tabNavConverter" onclick="showDmPageTab('converter')" class="ogx-tab" style="cursor:pointer;">{{ __('t_ingame.premium.tab_converter') }}</button>
                    </div>
                </div>
                <div id="dmPagePacksSection" style="display: block;">
                    <div class="ogx-grid-2">
                        @foreach($packs as $pack)
                            @php
                                $metalCost = $pack['costs']['metal']['metal'];
                                $crystalCost = $pack['costs']['crystal']['crystal'];
                                $deutCost = $pack['costs']['deuterium']['deuterium'];
                                $mixMetal = $pack['costs']['mix']['metal'];
                                $mixCrystal = $pack['costs']['mix']['crystal'];
                                $mixDeut = $pack['costs']['mix']['deuterium'];
                                $canMetal = $planetResources->metal->get() >= $metalCost;
                                $canCrystal = $planetResources->crystal->get() >= $crystalCost;
                                $canDeut = $planetResources->deuterium->get() >= $deutCost;
                                $canMix = ($planetResources->metal->get() >= $mixMetal && $planetResources->crystal->get() >= $mixCrystal && $planetResources->deuterium->get() >= $mixDeut);
                            @endphp
                            <div class="ogx-card" style="display: flex; flex-direction: column; justify-content: space-between; gap: 8px;">
                                <div style="display: flex; justify-content: space-between; align-items: flex-start;">
                                    <div>
                                        <h3 style="color: #ffd700; font-size: 13px; font-weight: 700; margin: 0 0 2px;">+{{ number_format($pack['dark_matter'], 0, ',', '.') }} DM</h3>
                                        <span style="color: #8f99a8; font-size: 11px;">{{ __($pack['name_key']) }}</span>
                                    </div>
                                    <span class="ogx-pill" style="color: #ffd700; border-color: #7c6018;">Pack</span>
                                </div>
                                <form method="POST" action="{{ route('premium.buyDarkMatterPack') }}">
                                    @csrf
                                    <input type="hidden" name="pack" value="{{ $pack['id'] }}">
                                    <div style="margin-bottom: 8px;">
                                        <label style="display: block; color: #8f99a8; font-size: 10px; margin-bottom: 3px;">{{ __('t_ingame.premium.pay_with') }}</label>
                                        <select name="resource_type" class="ogx-input">
                                            <option value="metal" {{ $canMetal ? '' : 'style=color:#f39a9a;' }}>{{ __('t_ingame.premium.resource_metal') }}: {{ number_format($metalCost, 0, ',', '.') }} {!! $canMetal ? '&#10003;' : e(__('t_ingame.premium.insufficient_short')) !!}</option>
                                            <option value="crystal" {{ $canCrystal ? '' : 'style=color:#f39a9a;' }}>{{ __('t_ingame.premium.resource_crystal') }}: {{ number_format($crystalCost, 0, ',', '.') }} {!! $canCrystal ? '&#10003;' : e(__('t_ingame.premium.insufficient_short')) !!}</option>
                                            <option value="deuterium" {{ $canDeut ? '' : 'style=color:#f39a9a;' }}>{{ __('t_ingame.premium.resource_deuterium') }}: {{ number_format($deutCost, 0, ',', '.') }} {!! $canDeut ? '&#10003;' : e(__('t_ingame.premium.insufficient_short')) !!}</option>
                                            <option value="mix" {{ $canMix ? '' : 'style=color:#f39a9a;' }}>{{ __('t_ingame.premium.resource_mix') }}: {{ number_format($mixMetal, 0, ',', '.') }} M / {{ number_format($mixCrystal, 0, ',', '.') }} C / {{ number_format($mixDeut, 0, ',', '.') }} D {!! $canMix ? '&#10003;' : e(__('t_ingame.premium.insufficient_short')) !!}</option>
                                        </select>
                                    </div>
                                    <button type="submit" class="ogx-btn-blue" style="width: 100%;">{{ __('t_ingame.premium.btn_buy_pack') }}</button>
                                </form>
                            </div>
                        @endforeach
                    </div>
                </div>
                <div id="dmPageConverterSection" style="display: none;">
                    <form method="POST" action="{{ route('premium.convertDarkMatter') }}" id="fullConverterForm" class="ogx-card">
                        @csrf
                        <div style="background: #0d1014; border: 1px solid #26323e; padding: 7px 10px; margin-bottom: 10px; color: #8f99a8; font-size: 11px;">
                            <strong>{{ __('t_ingame.premium.conversion_rate_full') }}</strong> {{ __('t_ingame.premium.conversion_rate_details', ['speed' => $economySpeed]) }}
                        </div>
                        <div class="ogx-grid-3" style="margin-bottom: 10px;">
                            @foreach(['metal' => ['full_conv_metal', $planetResources->metal->get()], 'crystal' => ['full_conv_crystal', $planetResources->crystal->get()], 'deut' => ['full_conv_deut', $planetResources->deuterium->get()]] as $cKey => [$inpId, $maxV])
                                @php $resName = $cKey === 'deut' ? 'deuterium' : $cKey; @endphp
                                <div style="background: #0d1014; border: 1px solid #26323e; padding: 8px;">
                                    <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 5px;">
                                        <span style="color: #c4cdd5; font-weight: 700;">{{ __('t_ingame.premium.resource_' . $resName) }}</span>
                                        <span style="color: #6e7987; font-size: 10px;">Max: {{ number_format($maxV, 0, ',', '.') }}</span>
                                    </div>
                                    <input type="number" id="{{ $inpId }}" name="{{ $resName }}" min="0" max="{{ (int) $maxV }}" value="0" oninput="calcFullLiveDM()" class="ogx-input" style="margin-bottom: 6px;">
                                    <div style="display: flex; gap: 3px;">
                                        <button type="button" onclick="setFullConvRatio('{{ $cKey }}', 0.25, {{ (int) $maxV }})" class="ogx-btn-sm" style="flex:1;">25%</button>
                                        <button type="button" onclick="setFullConvRatio('{{ $cKey }}', 0.5, {{ (int) $maxV }})" class="ogx-btn-sm" style="flex:1;">50%</button>
                                        <button type="button" onclick="setFullConvRatio('{{ $cKey }}', 1.0, {{ (int) $maxV }})" class="ogx-btn-sm is-accent" style="flex:1;">Max</button>
                                    </div>
                                </div>
                            @endforeach
                        </div>
                        <div style="display: flex; justify-content: space-between; align-items: center; background: #0d1014; border: 1px solid #26323e; padding: 8px 12px;">
                            <div>
                                <div style="color: #8f99a8; font-size: 10px;">{{ __('t_ingame.premium.estimated_dm') }}</div>
                                <div style="color: #ffd700; font-size: 16px; font-weight: 700;"><span id="full_live_dm_result">0</span> DM</div>
                            </div>
                            <button type="submit" class="ogx-btn-confirm">{{ __('t_ingame.premium.btn_convert') }}</button>
                        </div>
                    </form>
                </div>
            </div>
            <div class="footer">
                <div class="c-left"></div>
                <div class="c-right"></div>
            </div>
        </div>
    </div>
    <script type="text/javascript">
        var dmEconomySpeed = {{ max(1, $economySpeed) }};

        function showDmPageTab(tab) {
            if (tab === 'packs') {
                $('#dmPagePacksSection').show();
                $('#dmPageConverterSection').hide();
                $('#tabNavPacks').addClass('active accent');
                $('#tabNavConverter').removeClass('active accent');
            } else {
                $('#dmPagePacksSection').hide();
                $('#dmPageConverterSection').show();
                $('#tabNavConverter').addClass('active accent');
                $('#tabNavPacks').removeClass('active accent');
                calcFullLiveDM();
            }
        }

        function setFullConvRatio(type, ratio, maxVal) {
            var val = Math.floor(maxVal * ratio);
            if (type === 'metal') $('#full_conv_metal').val(val);
            if (type === 'crystal') $('#full_conv_crystal').val(val);
            if (type === 'deut') $('#full_conv_deut').val(val);
            calcFullLiveDM();
        }

        function calcFullLiveDM() {
            var m = parseInt($('#full_conv_metal').val()) || 0;
            var c = parseInt($('#full_conv_crystal').val()) || 0;
            var d = parseInt($('#full_conv_deut').val()) || 0;

            var dm = Math.floor((m / 100 + c / 50 + d / 25) / dmEconomySpeed);
            $('#full_live_dm_result').text(dm.toLocaleString('fr-FR'));
        }
    </script>
@endsection
