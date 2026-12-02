@extends('ingame.layouts.main')

@section('content')

    @if (session('status'))
        <div class="alert alert-success">
            {{ session('status') }}
        </div>
    @endif

    <div id="eventboxContent" style="display: none">
        <img height="16" width="16" src="/img/icons/3f9884806436537bdec305aa26fc60.gif">
    </div>

    @php
        $firstTier = $tiers[1] ?? [];
        $firstStandard = $firstTier['standard'][0] ?? null;
        $firstTitle = $firstStandard['name'] ?? __('t_lifeforms.artifact_shop.select_item');
        $firstDesc = $firstStandard['desc'] ?? '';
        $firstPrice = $firstStandard['price'] ?? 0;
        $firstAmount = $firstStandard['amount'] ?? 1;
        $firstImg = $firstStandard['img'] ?? '/img/icons/items/04a81c90bef54ef77807be06f8dedf8d.webp';
        $firstTierId = 1;
        $firstItemId = $firstStandard['id'] ?? '';
    @endphp

    <div id="inhalt">
        <div id="planet" style="background-image: url('/img/headers/artifactshop.jpg');">
            <div id="header_text">
                <h2>{{ __('t_lifeforms.artifact_shop_title') }}</h2>
            </div>

            {{-- Top Detail Screen for selected Item --}}
            <div id="detail" class="detail_screen small" style="height: 250px; display: none; overflow: hidden; margin-top: 0px;">
                <div id="shopcomponent_detail">
                    <div id="itemDetails" data-tier="{{ $firstTierId }}" data-item-id="{{ $firstItemId }}">
                        <div class="detailsHolder">
                            <div id="pic">
                                <img id="detail_img" src="{{ $firstImg }}" width="200" height="200" alt="{{ $firstTitle }}">
                            </div>
                            <div id="content">
                                <a id="close" class="close_details" href="javascript:void(0);" onclick="$('#detail').hide(); $('#header_text').show();" title="Close"></a>
                                <h2 id="detail_title">{{ $firstTitle }}</h2>
                                <span class="inventoryAmount">{{ __('t_lifeforms.artifact_shop.available_artifacts') }} <span class="amount" id="detail_inv_amount">{{ number_format($artifacts) }}</span> / 3,600</span>
                                <br class="clearfloat">

                                <div id="wrapper">
                                    <div id="features">
                                        <p class="extended_description" id="detail_extended_desc">
                                            {{ $firstDesc }}<br>
                                            <span class="more_info blue_txt bold" id="detail_amount_info">
                                                {{ __('t_lifeforms.artifact_shop.quantity') }} x<span id="detail_amount_val">{{ $firstAmount }}</span>
                                            </span>
                                        </p>

                                        <a class="build-it tooltip item dm js_hideTipOnMobile" id="detail_btn_buy" href="javascript:void(0);" onclick="buyCurrentArtifactItem()">
                                            <span class="textlabel specialPrice">
                                                {{ __('t_lifeforms.artifact_shop.buy_for') }}<br>
                                                <span id="detail_price_label">{{ $firstPrice }} {{ __('t_lifeforms.artifact_shop.artifacts_unit') }}</span>
                                            </span>
                                        </a>

                                        <a class="build-it activateItem tooltip js_hideTipOnMobile" id="detail_btn_bonus_claim" style="display:none;" href="javascript:void(0);" onclick="claimBonusItem()">
                                            <span class="textlabel">
                                                {{ __('t_lifeforms.artifact_shop.claim_free') }}
                                            </span>
                                        </a>

                                        <a href="{{ route('premium.index') }}" class="build-it buyAndActivate tooltip js_hideTipOnMobile dm" id="detail_btn_recruit_officer" style="display:none;">
                                            <span class="textlabel">
                                                {{ __('t_lifeforms.artifact_shop.council_required') }}
                                            </span>
                                        </a>
                                    </div>
                                </div>
                            </div>
                        </div>
                        <div id="description">
                            <a href="javascript:void(0);" class="tooltipHTML help" id="detail_help_tooltip" data-tooltip-title="{{ $firstTitle }}|{{ $firstDesc }}"></a>
                            <p id="detail_desc_text">
                                {{ $firstDesc }}
                            </p>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <div class="c-left"></div>
        <div class="c-right"></div>

        <div id="buttonz" style="position:relative;">
            <div class="header">
                <h2>{{ __('t_lifeforms.artifact_shop_title') }}</h2>
            </div>
            <div class="shopContent">
                <div id="shopcomponent">

                    {{-- Navigation Tabs: Lifeforms Hub links --}}
                    <div class="tabSelection" style="display: flex; height: 35px; margin: 0 0 10px 0;">
                        <a href="{{ route('lifeforms.index') }}" class="tabSelectionTab tooltip" style="flex: 1; height: 35px; line-height: 35px; text-align: center; font-size: 12px; font-weight: bold; color: #848484; text-decoration: none; display: flex; align-items: center; justify-content: center; background: #131b24; border: 1px solid #233240; border-radius: 4px 4px 0 0; margin: 0 2px;">
                            <span>{{ __('t_lifeforms.tab_overview') }}</span>
                        </a>
                        <a href="{{ route('lifeforms.buildings') }}" class="tabSelectionTab tooltip" style="flex: 1; height: 35px; line-height: 35px; text-align: center; font-size: 12px; font-weight: bold; color: #848484; text-decoration: none; display: flex; align-items: center; justify-content: center; background: #131b24; border: 1px solid #233240; border-radius: 4px 4px 0 0; margin: 0 2px;">
                            <span>{{ __('t_lifeforms.tab_buildings') }}</span>
                        </a>
                        <a href="{{ route('lifeforms.research') }}" class="tabSelectionTab tooltip" style="flex: 1; height: 35px; line-height: 35px; text-align: center; font-size: 12px; font-weight: bold; color: #848484; text-decoration: none; display: flex; align-items: center; justify-content: center; background: #131b24; border: 1px solid #233240; border-radius: 4px 4px 0 0; margin: 0 2px;">
                            <span>{{ __('t_lifeforms.tab_research') }}</span>
                        </a>
                        <div class="tabSelectionTab active" style="flex: 1; height: 35px; line-height: 35px; text-align: center; font-size: 12px; font-weight: bold; color: #ffd700; display: flex; align-items: center; justify-content: center; background: #1f2b38; border: 1px solid #3b5066; border-bottom: 2px solid #ff9600; border-radius: 4px 4px 0 0; margin: 0 2px;">
                            <span>{{ __('t_lifeforms.tab_artifact_shop') }}</span>
                        </div>
                    </div>

                    <div class="itemsHolder" style="display: flex; flex-direction: row; justify-content: space-between; align-items: flex-start; width: 100%; max-width: 610px; margin: 0 auto; min-height: 380px; padding: 4px 0; box-sizing: border-box; position: relative;">

                        {{-- Left Tier Selector Sidebar --}}
                        <div id="itemBox" style="width: 190px; flex-shrink: 0; margin-right: 14px; background: transparent; box-sizing: border-box;">
                            <div class="categoryHolder shopScrollBox" style="max-height: 290px; overflow-y: auto; overflow-x: hidden; scroll-behavior: smooth; background: rgba(9, 13, 18, 0.9); border: 1px solid #1e293b; border-radius: 4px; padding: 4px 0; margin: 0;">
                                @foreach ($tiers as $tierId => $tierData)
                                    <div class="categoryItem {{ $tierId === 1 ? 'active' : '' }}" id="tier_cat_{{ $tierId }}" data-tier="{{ $tierId }}" style="line-height: 26px; margin: 2px 4px; border: 1px solid {{ $tierId === 1 ? '#ff9600' : 'transparent' }}; border-radius: 3px; cursor: pointer; {{ $tierId === 1 ? 'background: #3d4b5b linear-gradient(top, #3d4b5b 0%, #2b343f 49%, #1f262d 50%, #1f2934 100%);' : '' }}">
                                        <a href="javascript:void(0);" onclick="selectTier({{ $tierId }})" style="color: {{ $tierId === 1 ? '#fff' : '#848484' }}; display: flex; justify-content: space-between; align-items: center; text-decoration: none; padding: 0 8px; font-size: 11px; font-weight: bold;">
                                            <span>{{ $tierData['name'] }}</span>
                                            <span style="color: #ffd700; font-size: 10px;">{{ $tierData['cost'] }}</span>
                                        </a>
                                    </div>
                                @endforeach
                            </div>

                            <div style="margin-top: 10px; background: rgba(10, 18, 28, 0.9); border: 1px solid #1e293b; border-radius: 4px; padding: 8px 10px; font-size: 11px; line-height: 16px;">
                                <div style="color: #8faec9; margin-bottom: 4px;">{{ __('t_lifeforms.artifact_shop.daily_explorations') }}</div>
                                <div style="color: #f1c40f; font-weight: bold; font-size: 13px;">{{ $discoveryCount }} / 50</div>
                                <div style="margin-top: 6px; color: #8faec9;">{{ __('t_lifeforms.artifact_shop.officer_status') }}</div>
                                @if ($hasCommandingStaff)
                                    <div style="color: #2ecc71; font-weight: bold; font-size: 10px;">&#10003; {{ __('t_lifeforms.artifact_shop.council_active') }}</div>
                                @else
                                    <div style="color: #e67e22; font-size: 10px;">{{ __('t_lifeforms.artifact_shop.council_inactive') }}</div>
                                @endif
                            </div>
                        </div>

                        {{-- Right Smooth Scrollable Box for Tier Items --}}
                        <div id="js_shopScrollBox" class="shopScrollBox" style="width: 380px; height: 350px; overflow-y: auto; overflow-x: hidden; scroll-behavior: smooth; border-radius: 4px; border: 1px solid #1e293b; background: rgba(8, 12, 16, 0.75); padding: 6px; box-sizing: border-box;">
                            @foreach ($tiers as $tierId => $tierData)
                                <div class="tier-items-container" id="tier_container_{{ $tierId }}" style="display: {{ $tierId === 1 ? 'block' : 'none' }};">
                                    <div style="font-size: 12px; font-weight: bold; color: #69a2d8; margin-bottom: 8px; padding-bottom: 4px; border-bottom: 1px solid #1e293b;">
                                        {{ $tierData['name'] }} &mdash; {{ __('t_lifeforms.artifact_shop.cost_label') }} {{ $tierData['cost'] }} {{ __('t_lifeforms.artifact_shop.artifacts_unit') }}
                                    </div>

                                    <div class="shop-items-grid" style="display: flex; flex-wrap: wrap; align-content: flex-start; justify-content: flex-start; gap: 6px; padding: 0; margin: 0 0 12px 0;">
                                        @foreach ($tierData['standard'] as $sIdx => $item)
                                            @php
                                                $tooltip = $item['name'] . '|' . $item['desc'] . '<br /><br />' . __('t_lifeforms.artifact_shop.cost_label') . ' ' . $item['price'] . ' ' . __('t_lifeforms.artifact_shop.artifacts_unit') . '<br />' . __('t_lifeforms.artifact_shop.quantity') . ' x' . $item['amount'];
                                                $isFirst = ($tierId === 1 && $sIdx === 0);
                                            @endphp
                                            <div class="shop-item-tile item_img" style="background-image: url('{{ $item['img'] }}'); width: 105px; height: 105px; margin: 2px; position: relative; background-size: 96px 96px; background-repeat: no-repeat; background-position: center; display: inline-block;">
                                                <div class="item_img_box" style="width: 105px; height: 105px; position: relative;">
                                                    <a href="javascript:void(0);" tabindex="1" class="shop_tile_btn tooltipHTML js_hideTipOnMobile {{ $isFirst ? 'focusedLink active' : '' }}" data-tier="{{ $tierId }}" data-item-id="{{ $item['id'] }}" data-is-bonus="0" data-tooltip-title="{{ $tooltip }}" style="display: block; width: 105px; height: 105px; position: relative; text-decoration: none; cursor: pointer; {{ $isFirst ? 'outline: 2px solid #ffd700; box-shadow: 0 0 8px rgba(255,215,0,0.6);' : '' }}" onclick="selectArtifactItem({{ $tierId }}, '{{ $item['id'] }}', 0, this)">
                                                        <span class="ecke" style="position: absolute; top: 3px; left: 3px; pointer-events: none;">
                                                            <span style="background: rgba(14, 116, 144, 0.95); color: #fff; font-size: 10px; font-weight: bold; padding: 1px 4px; border-radius: 3px; border: 1px solid rgba(56, 189, 248, 0.6);">x{{ $item['amount'] }}</span>
                                                        </span>
                                                        <span class="ecke" style="position: absolute; bottom: 3px; right: 3px; text-align: right; pointer-events: none;">
                                                            <span class="level price" style="background: rgba(0,0,0,0.88); color: #ffd700; font-size: 10px; font-weight: bold; padding: 2px 4px; border-radius: 3px; border: 1px solid rgba(255,215,0,0.4); text-shadow: 1px 1px 2px #000; display: inline-block;">{{ $item['price'] }}</span>
                                                        </span>
                                                    </a>
                                                </div>
                                            </div>
                                        @endforeach
                                    </div>

                                    {{-- Bonus Item --}}
                                    <div style="font-size: 11px; font-weight: bold; color: #d7bde2; margin-bottom: 6px;">
                                        {{ __('t_lifeforms.artifact_shop.officer_bonus_item') }}
                                    </div>
                                    @php
                                        $bonus = $tierData['bonus'];
                                        $bonusTooltip = $bonus['name'] . '|' . $bonus['desc'] . '<br /><br />' . __('t_lifeforms.artifact_shop.free_bonus_tooltip') . '<br />' . __('t_lifeforms.artifact_shop.quantity') . ' x' . $bonus['amount'];
                                    @endphp
                                    <div class="shop-item-tile item_img" style="background-image: url('{{ $bonus['img'] }}'); width: 105px; height: 105px; margin: 2px; position: relative; background-size: 96px 96px; background-repeat: no-repeat; background-position: center; display: inline-block; border: 1px dashed #8e44ad; border-radius: 4px;">
                                        <div class="item_img_box" style="width: 105px; height: 105px; position: relative;">
                                            <a href="javascript:void(0);" tabindex="1" class="shop_tile_btn tooltipHTML js_hideTipOnMobile" data-tier="{{ $tierId }}" data-item-id="bonus_item" data-is-bonus="1" data-tooltip-title="{{ $bonusTooltip }}" style="display: block; width: 105px; height: 105px; position: relative; text-decoration: none; cursor: pointer;" onclick="selectArtifactItem({{ $tierId }}, 'bonus_item', 1, this)">
                                                <span class="ecke" style="position: absolute; top: 3px; left: 3px; pointer-events: none;">
                                                    <span style="background: rgba(142, 68, 173, 0.95); color: #fff; font-size: 10px; font-weight: bold; padding: 1px 4px; border-radius: 3px; border: 1px solid #bb86fc;">x{{ $bonus['amount'] }}</span>
                                                </span>
                                                <span class="ecke" style="position: absolute; bottom: 3px; right: 3px; text-align: right; pointer-events: none;">
                                                    <span class="level price" style="background: rgba(46, 204, 113, 0.9); color: #fff; font-size: 10px; font-weight: bold; padding: 2px 4px; border-radius: 3px;">{{ __('t_lifeforms.artifact_shop.free_badge') }}</span>
                                                </span>
                                            </a>
                                        </div>
                                    </div>
                                </div>
                            @endforeach
                        </div>

                    </div>
                </div>
                <div class="footer"></div>
            </div>
        </div>
    </div>

    <style>
        #shop #inhalt .item_img,
        #artifactshop #inhalt .item_img {
            float: left;
            margin: 2px;
        }
        #shop #inhalt .item_img a,
        #artifactshop #inhalt .item_img a {
            text-indent: 0 !important;
        }
        #shop #inhalt .item_img .ecke,
        #artifactshop #inhalt .item_img .ecke {
            text-indent: 0 !important;
        }

        /* Detail screen layout */
        #detail.detail_screen {
            position: relative !important;
            height: 250px !important;
            overflow: hidden !important;
        }
        #detail #pic {
            float: left !important;
            width: 200px !important;
            height: 200px !important;
            margin-left: 2px !important;
            position: relative !important;
        }
        #detail #pic img#detail_img {
            width: 200px !important;
            height: 200px !important;
            object-fit: contain !important;
            display: block !important;
        }
        #detail #content {
            float: left !important;
            width: 445px !important;
            height: 200px !important;
            overflow: hidden !important;
            position: relative !important;
        }
        #detail #content h2 {
            float: left !important;
            margin: 0 0 0 15px !important;
            color: #d29d00 !important;
            font-size: 13px !important;
            font-weight: bold !important;
            line-height: 22px !important;
            height: 22px !important;
            max-width: 230px !important;
            overflow: hidden !important;
            text-overflow: ellipsis !important;
            white-space: nowrap !important;
        }
        #detail #content .inventoryAmount {
            float: right !important;
            margin-right: 15px !important;
            line-height: 22px !important;
            height: 22px !important;
            font-size: 11px !important;
            color: #848484 !important;
        }
        #detail #content .inventoryAmount .amount {
            color: #ffd700 !important;
            font-weight: bold !important;
        }
        #detail br.clearfloat {
            clear: both !important;
            display: block !important;
            height: 0 !important;
            line-height: 0 !important;
            font-size: 0 !important;
        }
        #detail #wrapper {
            clear: both !important;
            margin-top: 15px !important;
            padding-left: 15px !important;
            width: 430px !important;
            box-sizing: border-box !important;
        }
        #detail #features {
            display: block !important;
            position: relative !important;
            margin-right: 10px !important;
        }
        #detail #features p.extended_description {
            float: left !important;
            width: 250px !important;
            height: 130px !important;
            overflow-y: auto !important;
            font-size: 11px !important;
            line-height: 16px !important;
            color: #848484 !important;
            margin: 0 !important;
        }
        #detail #features a.build-it {
            float: right !important;
            margin-top: 25px !important;
            margin-right: 10px !important;
            position: relative !important;
        }
        #detail #description {
            clear: both !important;
            width: 647px !important;
            height: 40px !important;
            line-height: 20px !important;
            margin: 3px 0 0 4px !important;
            padding: 0 10px !important;
            box-sizing: border-box !important;
            border-top: 1px solid rgba(255,255,255,0.05) !important;
        }
        #detail #description a.help {
            float: left !important;
            margin: 2px 8px 0 0 !important;
        }
        #detail #description p {
            color: #848484 !important;
            font-size: 11px !important;
            line-height: 20px !important;
            margin: 0 !important;
            white-space: nowrap !important;
            overflow: hidden !important;
            text-overflow: ellipsis !important;
        }

        .shopScrollBox::-webkit-scrollbar {
            width: 8px;
        }
        .shopScrollBox::-webkit-scrollbar-track {
            background: rgba(10, 15, 20, 0.85);
            border-radius: 4px;
            border: 1px solid #1e293b;
        }
        .shopScrollBox::-webkit-scrollbar-thumb {
            background: #334155;
            border-radius: 4px;
            border: 1px solid #475569;
        }
        .shopScrollBox::-webkit-scrollbar-thumb:hover {
            background: #ff9600;
            border-color: #ffd700;
        }
    </style>

    <script type="text/javascript">
        @php
            $artifactLocaData = [
                'quantity' => __('t_lifeforms.artifact_shop.quantity'),
                'artifactsUnit' => __('t_lifeforms.artifact_shop.artifacts_unit'),
                'insufficientArtifacts' => __('t_lifeforms.artifact_shop.insufficient_artifacts'),
                'insufficientMsgTemplate' => __('t_lifeforms.artifact_shop.insufficient_artifacts_msg', ['owned' => '__OWNED__', 'required' => '__REQUIRED__']),
                'exploreForMore' => __('t_lifeforms.artifact_shop.explore_for_more'),
                'costLabel' => __('t_lifeforms.artifact_shop.cost_label'),
                'confirmPurchase' => __('t_lifeforms.artifact_shop.confirm_purchase'),
                'buyBtn' => __('t_lifeforms.artifact_shop.buy_btn'),
                'cancelBtn' => __('t_lifeforms.artifact_shop.cancel_btn'),
                'councilRequired' => __('t_lifeforms.artifact_shop.council_required'),
                'councilRequiredMsg' => __('t_lifeforms.artifact_shop.council_required_msg'),
                'goToOfficersQuestion' => __('t_lifeforms.artifact_shop.go_to_officers_question'),
                'viewOfficers' => __('t_lifeforms.artifact_shop.view_officers'),
                'freeOfficerReward' => __('t_lifeforms.artifact_shop.free_officer_reward'),
                'claimBonusTitle' => __('t_lifeforms.artifact_shop.claim_bonus_title'),
                'claimBtn' => __('t_lifeforms.artifact_shop.claim_btn'),
                'successTitle' => __('t_lifeforms.artifact_shop.success_title'),
                'errorTitle' => __('t_lifeforms.artifact_shop.error_title'),
                'purchaseError' => __('t_lifeforms.artifact_shop.purchase_error'),
            ];
        @endphp
        var artifactLoca = @json($artifactLocaData);
        var artifactShopTiers = @json($tiers);
        var hasCommandingStaff = {{ $hasCommandingStaff ? 'true' : 'false' }};
        var userArtifacts = {{ (int) $artifacts }};
        var currentSelectedTier = 1;
        var currentSelectedItemId = '{{ $firstItemId }}';
        var currentSelectedIsBonus = 0;

        function showDecisionModal(title, content, yesText, noText, onConfirm) {
            if (typeof errorBoxDecision === 'function') {
                errorBoxDecision(title, content, yesText, noText, onConfirm);
            } else if (confirm(title + "\n\n" + $('<div>').html(content).text())) {
                onConfirm();
            }
        }

        function showNotificationModal(title, content, okText) {
            if (typeof errorBoxDecision === 'function') {
                errorBoxDecision(title, content, okText || 'OK', null, null);
            } else {
                alert(title + "\n\n" + $('<div>').html(content).text());
            }
        }

        function selectTier(tierId) {
            currentSelectedTier = tierId;
            $('.tier-items-container').hide();
            $('#tier_container_' + tierId).show();

            $('.categoryItem').css({
                'border-color': 'transparent',
                'background': 'transparent'
            }).find('a').css('color', '#848484');

            $('#tier_cat_' + tierId).css({
                'border-color': '#ff9600',
                'background': '#3d4b5b linear-gradient(top, #3d4b5b 0%, #2b343f 49%, #1f262d 50%, #1f2934 100%)'
            }).find('a').css('color', '#fff');

            // Select first standard item of this tier
            var tierData = artifactShopTiers[tierId];
            if (tierData && tierData.standard && tierData.standard.length > 0) {
                var firstEl = $('#tier_container_' + tierId + ' .shop_tile_btn').first();
                selectArtifactItem(tierId, tierData.standard[0].id, 0, firstEl[0]);
            }
        }

        function selectArtifactItem(tierId, itemId, isBonus, clickedElement) {
            var isAlreadySelected = (currentSelectedTier === tierId && currentSelectedItemId === itemId && currentSelectedIsBonus === isBonus);

            currentSelectedTier = tierId;
            currentSelectedItemId = itemId;
            currentSelectedIsBonus = isBonus;

            $('.shop_tile_btn').removeClass('active focusedLink').css({
                'outline': 'none',
                'box-shadow': 'none'
            });

            if (clickedElement) {
                $(clickedElement).addClass('active focusedLink').css({
                    'outline': '2px solid #ffd700',
                    'box-shadow': '0 0 8px rgba(255,215,0,0.6)'
                });
            }

            var tierData = artifactShopTiers[tierId];
            if (!tierData) return;

            var item = null;
            if (isBonus) {
                item = tierData.bonus;
            } else {
                for (var i = 0; i < tierData.standard.length; i++) {
                    if (tierData.standard[i].id === itemId) {
                        item = tierData.standard[i];
                        break;
                    }
                }
            }

            if (!item) return;

            // Open detail overlay inside #planet banner
            $('#header_text').hide();
            $('#detail').show();

            // Update top details panel
            $('#detail_img').attr('src', item.img).attr('alt', item.name);
            $('#detail_title').text(item.name);
            $('#detail_extended_desc').html(item.desc + '<br><span class="more_info blue_txt bold">' + artifactLoca.quantity + ' x' + item.amount + '</span>');
            $('#detail_desc_text').text(item.desc);
            $('#detail_help_tooltip').attr('data-tooltip-title', item.name + '|' + item.desc);

            if (isBonus) {
                $('#detail_btn_buy').hide();
                if (hasCommandingStaff) {
                    $('#detail_btn_bonus_claim').show();
                    $('#detail_btn_recruit_officer').hide();
                } else {
                    $('#detail_btn_bonus_claim').hide();
                    $('#detail_btn_recruit_officer').show();
                }
            } else {
                $('#detail_btn_bonus_claim').hide();
                $('#detail_btn_recruit_officer').hide();
                $('#detail_btn_buy').show();
                $('#detail_price_label').text(item.price + ' ' + artifactLoca.artifactsUnit);
            }

            // If user clicked again on an already active item, open confirmation dialog directly
            if (isAlreadySelected) {
                if (isBonus) {
                    claimBonusItem();
                } else {
                    buyCurrentArtifactItem();
                }
            }
        }

        function buyCurrentArtifactItem() {
            var tierData = artifactShopTiers[currentSelectedTier];
            if (!tierData) return;

            if (currentSelectedIsBonus) {
                claimBonusItem();
                return;
            }

            var item = null;
            for (var i = 0; i < tierData.standard.length; i++) {
                if (tierData.standard[i].id === currentSelectedItemId) {
                    item = tierData.standard[i];
                    break;
                }
            }
            if (!item) return;

            var price = tierData.cost;
            if (userArtifacts < price) {
                var ownedRequiredHtml = artifactLoca.insufficientMsgTemplate
                    .replace('__OWNED__', userArtifacts.toLocaleString())
                    .replace('__REQUIRED__', price.toLocaleString());
                showNotificationModal(
                    artifactLoca.insufficientArtifacts,
                    '<div style="text-align:center; padding: 8px 0;"><span style="color:#e74c3c; font-weight:bold;">' + artifactLoca.insufficientArtifacts + ' !</span><br><br>' +
                    ownedRequiredHtml + '<br><br>' +
                    artifactLoca.exploreForMore + '</div>',
                    'OK'
                );
                return;
            }

            var itemAmount = item.amount > 1 ? ' (x' + item.amount + ')' : '';
            var question = '<div class="decision-artifact-modal" style="text-align: center; padding: 8px 0;">' +
                '<div style="margin-bottom: 12px; display: inline-block; padding: 4px; background: rgba(0,0,0,0.5); border: 1px solid #ff9600; border-radius: 6px; box-shadow: 0 0 10px rgba(255,150,0,0.3);">' +
                '<img src="' + item.img + '" style="width: 72px; height: 72px; border-radius: 4px; display: block; object-fit: contain;">' +
                '</div>' +
                '<div style="font-size: 13px; font-weight: bold; color: #ffd700; margin-bottom: 6px;">' +
                item.name + '<span style="color: #38bdf8;">' + itemAmount + '</span>' +
                '</div>' +
                '<div style="font-size: 11px; color: #cbd5e1; margin-bottom: 12px; line-height: 16px;">' +
                item.desc +
                '</div>' +
                '<div style="background: rgba(15, 23, 42, 0.85); border: 1px solid #334155; border-radius: 4px; padding: 6px 14px; display: inline-block;">' +
                '<span style="color: #94a3b8; font-size: 11px;">' + artifactLoca.costLabel + ' </span>' +
                '<strong style="color: #ffd700; font-size: 12px;">' + price.toLocaleString() + ' ' + artifactLoca.artifactsUnit + '</strong>' +
                '</div>' +
                '</div>';

            showDecisionModal(
                artifactLoca.confirmPurchase,
                question,
                artifactLoca.buyBtn,
                artifactLoca.cancelBtn,
                function() {
                    executeArtifactPurchase(currentSelectedTier, currentSelectedItemId);
                }
            );
        }

        function claimBonusItem() {
            var tierData = artifactShopTiers[currentSelectedTier];
            if (!tierData || !tierData.bonus) return;
            var bonus = tierData.bonus;

            if (!hasCommandingStaff) {
                showDecisionModal(
                    artifactLoca.councilRequired,
                    '<div style="text-align:center; padding: 8px 0;"><span style="color:#e67e22; font-weight:bold;">' + artifactLoca.councilRequiredMsg + '</span><br><br>' +
                    artifactLoca.goToOfficersQuestion + '</div>',
                    artifactLoca.viewOfficers,
                    artifactLoca.cancelBtn,
                    function() {
                        window.location.href = '{{ route('premium.index') }}';
                    }
                );
                return;
            }

            var itemAmount = bonus.amount > 1 ? ' (x' + bonus.amount + ')' : '';
            var question = '<div class="decision-artifact-modal" style="text-align: center; padding: 8px 0;">' +
                '<div style="margin-bottom: 12px; display: inline-block; padding: 4px; background: rgba(0,0,0,0.5); border: 1px dashed #8e44ad; border-radius: 6px; box-shadow: 0 0 10px rgba(142,68,173,0.3);">' +
                '<img src="' + bonus.img + '" style="width: 72px; height: 72px; border-radius: 4px; display: block; object-fit: contain;">' +
                '</div>' +
                '<div style="font-size: 13px; font-weight: bold; color: #d7bde2; margin-bottom: 6px;">' +
                bonus.name + '<span style="color: #2ecc71;">' + itemAmount + '</span>' +
                '</div>' +
                '<div style="font-size: 11px; color: #cbd5e1; margin-bottom: 12px; line-height: 16px;">' +
                bonus.desc +
                '</div>' +
                '<div style="background: rgba(46, 204, 113, 0.15); border: 1px solid #2ecc71; border-radius: 4px; padding: 6px 14px; display: inline-block;">' +
                '<strong style="color: #2ecc71; font-size: 12px;">' + artifactLoca.freeOfficerReward + '</strong>' +
                '</div>' +
                '</div>';

            showDecisionModal(
                artifactLoca.claimBonusTitle,
                question,
                artifactLoca.claimBtn,
                artifactLoca.cancelBtn,
                function() {
                    executeArtifactPurchase(currentSelectedTier, 'bonus_item');
                }
            );
        }

        function executeArtifactPurchase(tierId, itemId) {
            $.ajax({
                url: '{{ route('artifactshop.buy') }}',
                type: 'POST',
                data: {
                    _token: '{{ csrf_token() }}',
                    tier_id: tierId,
                    item_id: itemId
                },
                success: function(res) {
                    if (res.success) {
                        userArtifacts = res.artifacts;
                        $('#detail_inv_amount').text(userArtifacts.toLocaleString());
                        if (typeof fadeBox === 'function') {
                            fadeBox(res.message, false);
                        } else {
                            showNotificationModal(artifactLoca.successTitle, res.message, 'OK');
                        }
                        if (res.next_tier) {
                            selectTier(res.next_tier);
                        } else {
                            setTimeout(function() { window.location.reload(); }, 1200);
                        }
                    }
                },
                error: function(xhr) {
                    var msg = xhr.responseJSON && xhr.responseJSON.error ? xhr.responseJSON.error : artifactLoca.purchaseError;
                    if (typeof fadeBox === 'function') {
                        fadeBox(msg, true);
                    } else {
                        showNotificationModal(artifactLoca.errorTitle, msg, 'OK');
                    }
                }
            });
        }
    </script>
@endsection
