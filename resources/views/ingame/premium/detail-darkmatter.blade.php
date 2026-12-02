<a href="javascript:void(0);" class="close_details" onclick="if (typeof hideOfficerDetail === 'function') { hideOfficerDetail(); } else if (window.gfSlider !== undefined) { gfSlider.hide(getElementByIdWithCache('detail')); }"></a>

{{-- Image on Left (200px) --}}
<div class="image" style="position: absolute; top: 0; left: 0; width: 200px; height: 200px; margin: 0;">
    <div class="officers200 darkMatter"></div>
</div>

{{-- Content on Right (425px) --}}
<div id="description" style="position: absolute; top: 0; left: 215px; width: 425px; height: 245px; padding-top: 6px; margin: 0; box-sizing: border-box; overflow-y: auto; overflow-x: hidden;">
    <div style="display: flex; justify-content: space-between; align-items: baseline; margin-bottom: 4px;">
        <h2 style="color: #d29d00; font-size: 13px; font-weight: bold; margin: 0;">{{ __('t_ingame.premium.info_dark_matter') }}</h2>
        <span style="color: #6f9fc8; font-size: 10px;">{{ __('t_ingame.premium.economy_speed_info', ['speed' => $economySpeed]) }}</span>
    </div>

    <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 8px; font-size: 11px;">
        <span class="undermark" style="background: none; color: #9c0; padding: 0; font-size: 11px;">
            {{ number_format($darkMatter, 0, ',', '.') }} DM
        </span>
        <span style="color: #848484; font-size: 10px;">
            {{ __('t_ingame.premium.current_planet_stock') }}
            <span style="color: #aaa;">M: {{ number_format($planetResources->metal->get(), 0, ',', '.') }}</span> |
            <span style="color: #aaa;">C: {{ number_format($planetResources->crystal->get(), 0, ',', '.') }}</span> |
            <span style="color: #aaa;">D: {{ number_format($planetResources->deuterium->get(), 0, ',', '.') }}</span>
        </span>
    </div>

    {{-- Tabs Navigation --}}
    <div style="display: flex; gap: 4px; margin-bottom: 8px; border-bottom: 1px solid #344556; padding-bottom: 4px;">
        <a href="javascript:void(0);" id="tabBtnPacks" onclick="switchDmTab('packs');" style="color: #ffd700; font-weight: bold; font-size: 11px; padding: 2px 8px; text-decoration: none; border-bottom: 2px solid #ffd700;">
            {{ __('t_ingame.premium.tab_packs') }}
        </a>
        <a href="javascript:void(0);" id="tabBtnConverter" onclick="switchDmTab('converter');" style="color: #6f9fc8; font-size: 11px; padding: 2px 8px; text-decoration: none;">
            {{ __('t_ingame.premium.tab_converter') }}
        </a>
    </div>

    {{-- Tab 1: Predefined Packs --}}
    <div id="dmTabPacks" style="display: block;">
        <div style="display: flex; flex-direction: column; gap: 6px;">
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

                <form method="POST" action="{{ route('premium.buyDarkMatterPack') }}" style="background: rgba(0, 0, 0, 0.4); border: 1px solid #233445; border-radius: 3px; padding: 5px 8px; display: flex; align-items: center; justify-content: space-between; gap: 6px;">
                    @csrf
                    <input type="hidden" name="pack" value="{{ $pack['id'] }}">

                    <div style="min-width: 115px;">
                        <div style="color: #ffd700; font-weight: bold; font-size: 11px;">+{{ number_format($pack['dark_matter'], 0, ',', '.') }} DM</div>
                        <div style="color: #848484; font-size: 10px;">{{ __($pack['name_key']) }}</div>
                    </div>

                    <div style="flex: 1;">
                        <select name="resource_type" style="background: #111a24; color: #6f9fc8; border: 1px solid #334455; font-size: 10px; padding: 2px 4px; width: 100%; border-radius: 2px;">
                            <option value="metal" {{ $canMetal ? '' : 'style=color:#d43635;' }}>
                                {{ __('t_ingame.premium.resource_metal') }}: {{ number_format($metalCost, 0, ',', '.') }} {!! $canMetal ? '&#10003;' : e(__('t_ingame.premium.insufficient_short')) !!}
                            </option>
                            <option value="crystal" {{ $canCrystal ? '' : 'style=color:#d43635;' }}>
                                {{ __('t_ingame.premium.resource_crystal') }}: {{ number_format($crystalCost, 0, ',', '.') }} {!! $canCrystal ? '&#10003;' : e(__('t_ingame.premium.insufficient_short')) !!}
                            </option>
                            <option value="deuterium" {{ $canDeut ? '' : 'style=color:#d43635;' }}>
                                {{ __('t_ingame.premium.resource_deuterium') }}: {{ number_format($deutCost, 0, ',', '.') }} {!! $canDeut ? '&#10003;' : e(__('t_ingame.premium.insufficient_short')) !!}
                            </option>
                            <option value="mix" {{ $canMix ? '' : 'style=color:#d43635;' }}>
                                {{ __('t_ingame.premium.resource_mix') }}: {{ number_format($mixMetal, 0, ',', '.') }} M / {{ number_format($mixCrystal, 0, ',', '.') }} C / {{ number_format($mixDeut, 0, ',', '.') }} D {!! $canMix ? '&#10003;' : e(__('t_ingame.premium.insufficient_short')) !!}
                            </option>
                        </select>
                    </div>

                    <div>
                        <button type="submit" style="background: #2563eb; color: #fff; border: 1px solid #3b82f6; border-radius: 3px; font-size: 10px; font-weight: bold; padding: 3px 8px; cursor: pointer;">
                            {{ __('t_ingame.premium.btn_buy_pack') }}
                        </button>
                    </div>
                </form>
            @endforeach
        </div>
    </div>

    {{-- Tab 2: Custom Converter --}}
    <div id="dmTabConverter" style="display: none;">
        <form method="POST" action="{{ route('premium.convertDarkMatter') }}" id="converterForm" style="background: rgba(0, 0, 0, 0.4); border: 1px solid #233445; border-radius: 3px; padding: 8px;">
            @csrf

            <div style="font-size: 10px; color: #848484; margin-bottom: 8px;">
                {{ __('t_ingame.premium.ratio_summary', ['speed' => $economySpeed]) }}
            </div>

            {{-- Metal Input --}}
            <div style="display: flex; align-items: center; justify-content: space-between; margin-bottom: 5px;">
                <label style="color: #6f9fc8; font-size: 11px; width: 70px;">{{ __('t_ingame.premium.resource_metal') }}:</label>
                <input type="number" id="dm_conv_metal" name="metal" min="0" max="{{ (int)$planetResources->metal->get() }}" value="0" oninput="calcLiveDM()" style="background: #111a24; color: #fff; border: 1px solid #334455; font-size: 11px; padding: 2px 5px; width: 170px; border-radius: 2px;">
                <button type="button" onclick="setConvMax('metal', {{ (int)$planetResources->metal->get() }})" style="background: #1e293b; color: #6f9fc8; border: 1px solid #334455; font-size: 10px; padding: 2px 6px; border-radius: 2px; cursor: pointer;">
                    {{ __('t_ingame.premium.max_btn') }}
                </button>
            </div>

            {{-- Crystal Input --}}
            <div style="display: flex; align-items: center; justify-content: space-between; margin-bottom: 5px;">
                <label style="color: #6f9fc8; font-size: 11px; width: 70px;">{{ __('t_ingame.premium.resource_crystal') }}:</label>
                <input type="number" id="dm_conv_crystal" name="crystal" min="0" max="{{ (int)$planetResources->crystal->get() }}" value="0" oninput="calcLiveDM()" style="background: #111a24; color: #fff; border: 1px solid #334455; font-size: 11px; padding: 2px 5px; width: 170px; border-radius: 2px;">
                <button type="button" onclick="setConvMax('crystal', {{ (int)$planetResources->crystal->get() }})" style="background: #1e293b; color: #6f9fc8; border: 1px solid #334455; font-size: 10px; padding: 2px 6px; border-radius: 2px; cursor: pointer;">
                    {{ __('t_ingame.premium.max_btn') }}
                </button>
            </div>

            {{-- Deuterium Input --}}
            <div style="display: flex; align-items: center; justify-content: space-between; margin-bottom: 8px;">
                <label style="color: #6f9fc8; font-size: 11px; width: 70px;">{{ __('t_ingame.premium.resource_deuterium') }}:</label>
                <input type="number" id="dm_conv_deut" name="deuterium" min="0" max="{{ (int)$planetResources->deuterium->get() }}" value="0" oninput="calcLiveDM()" style="background: #111a24; color: #fff; border: 1px solid #334455; font-size: 11px; padding: 2px 5px; width: 170px; border-radius: 2px;">
                <button type="button" onclick="setConvMax('deut', {{ (int)$planetResources->deuterium->get() }})" style="background: #1e293b; color: #6f9fc8; border: 1px solid #334455; font-size: 10px; padding: 2px 6px; border-radius: 2px; cursor: pointer;">
                    {{ __('t_ingame.premium.max_btn') }}
                </button>
            </div>

            <div style="display: flex; justify-content: space-between; align-items: center; padding-top: 4px; border-top: 1px solid #233445;">
                <div style="font-size: 11px; color: #6f9fc8;">
                    {{ __('t_ingame.premium.estimated_dm') }}
                    <span id="live_dm_result" style="color: #ffd700; font-weight: bold; font-size: 13px;">0</span> DM
                </div>
                <button type="submit" style="background: #2563eb; color: #fff; border: 1px solid #3b82f6; border-radius: 3px; font-size: 11px; font-weight: bold; padding: 4px 12px; cursor: pointer;">
                    {{ __('t_ingame.premium.btn_convert') }}
                </button>
            </div>
        </form>
    </div>
</div>

<script type="text/javascript">
    var dmEconomySpeed = {{ max(1, $economySpeed) }};

    function switchDmTab(tab) {
        if (tab === 'packs') {
            $('#dmTabPacks').show();
            $('#dmTabConverter').hide();
            $('#tabBtnPacks').css({'color': '#ffd700', 'font-weight': 'bold', 'border-bottom': '2px solid #ffd700'});
            $('#tabBtnConverter').css({'color': '#6f9fc8', 'font-weight': 'normal', 'border-bottom': 'none'});
        } else {
            $('#dmTabPacks').hide();
            $('#dmTabConverter').show();
            $('#tabBtnConverter').css({'color': '#ffd700', 'font-weight': 'bold', 'border-bottom': '2px solid #ffd700'});
            $('#tabBtnPacks').css({'color': '#6f9fc8', 'font-weight': 'normal', 'border-bottom': 'none'});
            calcLiveDM();
        }
    }

    function setConvMax(type, maxVal) {
        if (type === 'metal') $('#dm_conv_metal').val(maxVal);
        if (type === 'crystal') $('#dm_conv_crystal').val(maxVal);
        if (type === 'deut') $('#dm_conv_deut').val(maxVal);
        calcLiveDM();
    }

    function calcLiveDM() {
        var m = parseInt($('#dm_conv_metal').val()) || 0;
        var c = parseInt($('#dm_conv_crystal').val()) || 0;
        var d = parseInt($('#dm_conv_deut').val()) || 0;

        var dm = Math.floor((m / 100 + c / 50 + d / 25) / dmEconomySpeed);
        $('#live_dm_result').text(dm.toLocaleString('fr-FR'));
    }
</script>

