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
        $firstItem = $shopItems[0] ?? null;
        $firstTitle = $firstItem['title'] ?? __('t_ingame.shop.select_item');
        $firstDesc = $firstItem['description'] ?? __('t_ingame.shop.special_item_desc');
        $firstDuration = $firstItem['duration'] ?? '-';
        $firstPrice = $firstItem['price_label'] ?? ($firstItem['price'] ?? 0);
        $firstEffect = $firstItem['effect'] ?? $firstDesc;
        $firstRef = $firstItem['ref'] ?? '';
        $firstImgHash = $firstItem['image_hash'] ?? '04a81c90bef54ef77807be06f8dedf8d';
        $firstImgUrl = $firstItem['image_url'] ?? "/img/icons/items/{$firstImgHash}.webp";
    @endphp

    <div id="inhalt">
        <div id="planet">
            <div id="header_text" style="display: none;">
                <h2>{{ __('t_ingame.shop.page_title') }}</h2>
            </div>

            {{-- Top Detail Screen for selected Item --}}
            <div id="detail" class="detail_screen small" style="height: 250px; display: block; overflow: hidden; margin-top: 0px;">
                <div id="shopcomponent_detail" class="">
                    <div id="itemDetails" data-uuid="{{ $firstRef }}">
                        <div class="detailsHolder">
                            <div id="pic">
                                <img id="detail_img" src="{{ $firstImgUrl }}" width="200" height="200" alt="{{ $firstTitle }}">
                            </div>
                            <div id="content">
                                <a id="close" class="close_details" href="javascript:void(0);" onclick="closeShopDetail()"></a>
                                <h2 id="detail_title">{{ $firstTitle }}</h2>
                                <span class="inventoryAmount">{{ __('t_ingame.shop.inventory_colon') }} <span class="amount" id="detail_inv_amount">0</span></span>
                                <br class="clearfloat">

                                <div id="wrapper">
                                    <div id="features">
                                        <p class="extended_description" id="detail_extended_desc">
                                            {{ $firstDesc }}<br>
                                            <span class="more_info blue_txt bold" id="detail_duration">
                                                {{ __('t_ingame.shop.duration_colon') }} {{ $firstDuration }}
                                            </span>
                                        </p>

                                        <a class="build-it tooltip item dm js_hideTipOnMobile" id="detail_btn_buy" href="javascript:void(0);" onclick="buyCurrentDetailItem()">
                                            <span class="textlabel specialPrice">
                                                {{ __('t_ingame.shop.buy_for') }}<br>
                                                <span id="detail_price_label">{{ $firstPrice }} {{ __('t_ingame.shop.dm_short') }}</span>
                                            </span>
                                        </a>

                                        <a class="build-it activateItem tooltip js_hideTipOnMobile" id="detail_btn_activate" style="display:none;" href="javascript:void(0);" onclick="activateCurrentDetailItem()">
                                            <span class="textlabel">
                                                {{ __('t_ingame.shop.btn_activate') }}
                                            </span>
                                        </a>

                                        <a class="build-it buyAndActivate tooltip js_hideTipOnMobile dm" id="detail_btn_buy_activate" href="javascript:void(0);" onclick="buyAndActivateCurrentDetailItem()">
                                            <span class="textlabel">
                                                {!! __('t_ingame.shop.buy_and_activate_line1') !!}<br>
                                                {{ __('t_ingame.shop.buy_and_activate_line2') }}
                                            </span>
                                        </a>
                                    </div>
                                </div>
                            </div>
                        </div>
                        <div id="description">
                            <a href="javascript:void(0);" class="tooltipHTML help" id="detail_help_tooltip" data-tooltip-title="{{ $firstTitle }}|{{ $firstDesc }}"></a>
                            <p id="detail_desc_text">
                                {{ $firstEffect }}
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
                <h2>{{ __('t_ingame.shop.page_title') }}</h2>
            </div>
            <div class="shopContent">
                <div id="shopcomponent" class="">

                    {{-- Tab Selection (Shop / Inventory) --}}
                    <div class="tabSelection" style="display: flex; height: 35px; margin: 0 0 10px 0;">
                        <div class="tabSelectionTab shopTab tooltip active" onclick="switchShopTab('shop')" data-tooltip-title="{{ __('t_ingame.shop.tooltip_shop') }}" style="flex: 1; height: 35px; line-height: 35px; text-align: center; font-size: 13px; font-weight: bold; color: #ffd700; cursor: pointer; display: flex; align-items: center; justify-content: center; gap: 8px; background: #1f2b38; border: 1px solid #3b5066; border-bottom: 2px solid #ff9600; border-radius: 4px 4px 0 0; margin: 0 2px;">
                            <span>{{ __('t_ingame.shop.btn_shop') }}</span>
                            <span class="shopIcon" style="display: inline-block; width: 60px; height: 35px; background: url(/img/icons/aea029ec41eebf71b804ac46df7a8f.png) no-repeat center 2px;"></span>
                        </div>
                        <div class="tabSelectionTab inventoryTab tooltip" onclick="switchShopTab('inventory')" data-tooltip-title="{{ __('t_ingame.shop.tooltip_inventory') }}" style="flex: 1; height: 35px; line-height: 35px; text-align: center; font-size: 13px; font-weight: bold; color: #848484; cursor: pointer; display: flex; align-items: center; justify-content: center; gap: 8px; background: #131b24; border: 1px solid #233240; border-bottom: none; border-radius: 4px 4px 0 0; margin: 0 2px;">
                            <span>{{ __('t_ingame.shop.btn_inventory') }}</span>
                            <span class="inventoryIcon" style="display: inline-block; width: 60px; height: 35px; background: url(/img/icons/aea029ec41eebf71b804ac46df7a8f.png) no-repeat center -135px;"></span>
                        </div>
                    </div>

                    <div class="itemsHolder" style="display: flex; flex-direction: row; justify-content: space-between; align-items: flex-start; width: 100%; max-width: 610px; margin: 0 auto; min-height: 380px; padding: 4px 0; box-sizing: border-box; position: relative;">

                        {{-- Left Category Sidebar & Buy AM/Resources Buttons --}}
                        <div id="itemBox" style="width: 190px; flex-shrink: 0; margin-right: 14px; background: transparent; box-sizing: border-box;">
                            <div class="categoryHolder shopScrollBox" style="max-height: 290px; overflow-y: auto; overflow-x: hidden; scroll-behavior: smooth; background: rgba(9, 13, 18, 0.9); border: 1px solid #1e293b; border-radius: 4px; padding: 4px 0; margin: 0;">
                                @php
                                    $categories = [
                                        'construction' => __('t_ingame.shop.category_construction'),
                                        'fields_planet' => __('t_ingame.shop.category_fields_planet'),
                                        'fields_moon' => __('t_ingame.shop.category_fields_moon'),
                                        'resources_metal' => __('t_ingame.shop.category_resources_metal'),
                                        'resources_crystal' => __('t_ingame.shop.category_resources_crystal'),
                                        'resources_deuterium' => __('t_ingame.shop.category_resources_deuterium'),
                                        'resources_full' => __('t_ingame.shop.category_resources_full'),
                                        'boosters_1d' => __('t_ingame.shop.category_boosters_1d'),
                                        'boosters_3d' => __('t_ingame.shop.category_boosters_3d'),
                                        'boosters_7d' => __('t_ingame.shop.category_boosters_7d'),
                                        'boosters_30d' => __('t_ingame.shop.category_boosters_30d'),
                                        'boosters_90d' => __('t_ingame.shop.category_boosters_90d'),
                                        'fleets' => __('t_ingame.shop.category_fleets'),
                                        'scrap' => __('t_ingame.shop.category_scrap'),
                                        'classes' => __('t_ingame.shop.category_classes'),
                                        'moons' => __('t_ingame.shop.category_moons'),
                                        'all' => __('t_ingame.shop.category_all'),
                                    ];
                                @endphp
                                @foreach ($categories as $catKey => $catLabel)
                                    <div class="categoryItem {{ $catKey === 'all' ? 'active' : '' }}" data-category="{{ $catKey }}" style="line-height: 26px; margin: 2px 4px; border: 1px solid {{ $catKey === 'all' ? '#ff9600' : 'transparent' }}; border-radius: 3px; cursor: pointer; {{ $catKey === 'all' ? 'background: #3d4b5b linear-gradient(top, #3d4b5b 0%, #2b343f 49%, #1f262d 50%, #1f2934 100%);' : '' }}">
                                        <a href="javascript:void(0);" onclick="loadShopCategory('{{ $catKey }}')" class="{{ $catKey === 'all' ? 'active' : '' }}" style="color: {{ $catKey === 'all' ? '#fff' : '#848484' }}; display: block; text-decoration: none; padding: 0 8px; font-size: 11px; font-weight: bold;">
                                            <span>
                                                {{ $catLabel }} (<span class="amount" id="cnt_{{ $catKey }}">{{ $catKey === 'all' ? count($shopItems) : count(array_filter($shopItems, fn($i) => ($i['category'] ?? '') === $catKey)) }}</span>)
                                            </span>
                                        </a>
                                    </div>
                                @endforeach
                            </div>

                            <div class="btn_wrap" style="margin-top: 10px;">
                                <a href="{{ route('merchant.index') }}" tabindex="1" class="btn btn_confirm buyResourcesLink" style="display: flex; align-items: center; justify-content: center; width: 100%; min-height: 28px; line-height: 14px; padding: 4px 6px; font-size: 11px; font-weight: bold; text-align: center; box-sizing: border-box; text-decoration: none;">
                                    {{ __('t_ingame.shop.btn_get_more_resources') }}
                                </a>
                            </div>
                            <div class="btn_wrap" style="margin-top: 6px;">
                                <a href="{{ Route::has('darkmatter.index') ? route('darkmatter.index') : route('premium.index') }}" tabindex="2" class="btn btn_confirm" style="display: flex; align-items: center; justify-content: center; width: 100%; min-height: 28px; line-height: 14px; padding: 4px 6px; font-size: 11px; font-weight: bold; text-align: center; box-sizing: border-box; text-decoration: none;">
                                    {{ __('t_ingame.shop.btn_purchase_dark_matter') }}
                                </a>
                            </div>
                        </div>

                        {{-- Right Smooth Scrollable Box for Shop --}}
                        <div id="js_shopScrollBox" class="shopScrollBox" style="width: 380px; height: 350px; overflow-y: auto; overflow-x: hidden; scroll-behavior: smooth; border-radius: 4px; border: 1px solid #1e293b; background: rgba(8, 12, 16, 0.75); padding: 4px 2px; box-sizing: border-box;">
                            <div id="js_shopItemsGrid" class="shop-items-grid" style="display: flex; flex-wrap: wrap; align-content: flex-start; justify-content: flex-start; gap: 4px; padding: 0; margin: 0;">
                                @foreach ($shopItems as $idx => $item)
                                    @php
                                        $itemTitle = $item['title'] ?? (strtoupper($item['name_key'] ?? '') . ' ' . ($item['tier_key'] ?? ''));
                                        $tooltip = $itemTitle . '|' . __('t_ingame.shop.duration_colon') . ' ' . ($item['duration'] ?? '-') . '<br /><br />' . __('t_ingame.shop.item_price') . ' : ' . ($item['price_label'] ?? $item['price']) . ' ' . __('t_ingame.shop.dm_unit_full') . '<br />' . __('t_ingame.shop.inventory_colon') . ' 0';
                                        $rarityClass = 'r_' . ($item['rarity'] ?? 'common');
                                        $imgHash = $item['image_hash'] ?? '04a81c90bef54ef77807be06f8dedf8d';
                                        $bgUrl = $item['image_url'] ?? "/img/icons/items/{$imgHash}.webp";
                                    @endphp
                                    <div class="shop-item-tile item_img {{ $rarityClass }}" data-category="{{ $item['category'] }}" data-ref="{{ $item['ref'] }}" style="background-image: url('{{ $bgUrl }}'); width: 105px; height: 105px; margin: 2px; position: relative; background-size: 96px 96px; background-repeat: no-repeat; background-position: center; display: inline-block;">
                                        <div class="item_img_box" style="width: 105px; height: 105px; position: relative;">
                                            <div class="activation disabled"></div>
                                            <a href="javascript:void(0);" tabindex="1" class="shop_tile_btn tooltipHTML js_hideTipOnMobile {{ $idx === 0 ? 'focusedLink active' : '' }}" ref="{{ $item['ref'] }}" data-tooltip-title="{{ $tooltip }}" style="display: block; width: 105px; height: 105px; position: relative; text-decoration: none; cursor: pointer; text-indent: 0 !important; {{ $idx === 0 ? 'outline: 2px solid #ffd700; box-shadow: 0 0 8px rgba(255,215,0,0.6);' : '' }}" onclick="showItemDetails('{{ $item['ref'] }}', event)">
                                                <div class="sale_badge disabled"></div>
                                                <span class="ecke" style="position: absolute; bottom: 3px; right: 3px; text-align: right; pointer-events: none; text-indent: 0 !important;">
                                                    <span class="level price" style="background: rgba(0,0,0,0.88); color: #ffd700; font-size: 10px; font-weight: bold; padding: 2px 4px; border-radius: 3px; border: 1px solid rgba(255,215,0,0.4); text-shadow: 1px 1px 2px #000; display: inline-block; white-space: nowrap; text-indent: 0 !important;">{{ $item['price_label'] ?? $item['price'] }} {{ __('t_ingame.shop.dm_short') }}</span>
                                                </span>
                                            </a>
                                        </div>
                                    </div>
                                @endforeach
                            </div>
                        </div>

                        {{-- Right Smooth Scrollable Box for Inventory --}}
                        <div id="js_inventoryScrollBox" class="shopScrollBox" style="display: none; width: 380px; height: 350px; overflow-y: auto; overflow-x: hidden; scroll-behavior: smooth; border-radius: 4px; border: 1px solid #1e293b; background: rgba(8, 12, 16, 0.75); padding: 4px 2px; box-sizing: border-box;">
                            <div id="js_inventoryItemsGrid" class="shop-items-grid" style="display: flex; flex-wrap: wrap; align-content: flex-start; justify-content: flex-start; gap: 4px; padding: 0; margin: 0;">
                                @forelse ($inventoryItems as $invItem)
                                    @php
                                        $itemTitle = $invItem['title'] ?? (strtoupper($invItem['name_key'] ?? '') . ' ' . ($invItem['tier_key'] ?? ''));
                                        $tooltip = $itemTitle . '|' . __('t_ingame.shop.duration_colon') . ' ' . ($invItem['duration'] ?? '-') . '<br /><br />' . __('t_ingame.shop.inventory_colon') . ' ' . $invItem['amount'] . '<br /><br />' . __('t_ingame.shop.click_details');
                                        $rarityClass = 'r_' . ($invItem['rarity'] ?? 'common');
                                        $imgHash = $invItem['image_hash'] ?? '04a81c90bef54ef77807be06f8dedf8d';
                                        $bgUrl = $invItem['image_url'] ?? "/img/icons/items/{$imgHash}.webp";
                                    @endphp
                                    <div class="inventory-item-tile item_img {{ $rarityClass }}" data-ref="{{ $invItem['ref'] }}" style="background-image: url('{{ $bgUrl }}'); width: 105px; height: 105px; margin: 2px; position: relative; background-size: 96px 96px; background-repeat: no-repeat; background-position: center; display: inline-block;">
                                        <div class="item_img_box" style="width: 105px; height: 105px; position: relative;">
                                            <a href="javascript:void(0);" tabindex="1" class="shop_tile_btn tooltipHTML js_hideTipOnMobile" ref="{{ $invItem['ref'] }}" data-tooltip-title="{{ $tooltip }}" style="display: block; width: 105px; height: 105px; position: relative; text-decoration: none; cursor: pointer; text-indent: 0 !important;" onclick="showItemDetails('{{ $invItem['ref'] }}', event)">
                                                <span class="ecke" style="position: absolute; bottom: 3px; right: 3px; text-align: right; pointer-events: none; text-indent: 0 !important;">
                                                    <span class="level inventory-amount" style="background: rgba(14, 116, 144, 0.95); color: #fff; font-size: 10px; font-weight: bold; padding: 2px 5px; border-radius: 3px; border: 1px solid rgba(56, 189, 248, 0.6); text-shadow: 1px 1px 2px #000; display: inline-block; text-indent: 0 !important;">x{{ $invItem['amount'] }}</span>
                                                </span>
                                            </a>
                                        </div>
                                    </div>
                                @empty
                                    <div style="width: 100%; height: 260px; display: flex; align-items: center; justify-content: center; text-align: center; color: #94a3b8; font-size: 12px; line-height: 22px;">
                                        <div><strong>{{ __('t_ingame.shop.inventory_empty_title') }}</strong><br>{{ __('t_ingame.shop.inventory_empty_desc') }}</div>
                                    </div>
                                @endforelse
                            </div>
                        </div>

                    </div>
                </div>
                <div class="footer"></div>
            </div>
        </div>
    </div>

    <style>
        #shop #inhalt .item_img {
            float: left;
            margin: 2px;
        }
        #shop #inhalt .item_img a {
            text-indent: 0 !important;
        }
        #shop #inhalt .item_img .ecke {
            text-indent: 0 !important;
        }
        #shop #detail #content h2#detail_title {
            max-width: 225px !important;
            overflow: hidden !important;
            text-overflow: ellipsis !important;
            white-space: nowrap !important;
            display: inline-block !important;
        }
        #shop #detail #content .inventoryAmount {
            float: right !important;
            margin-right: 34px !important;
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
        // Safe global mocks
        if (typeof window.gfSlider === 'undefined') {
            window.gfSlider = {
                slideIn: function(elem, id) {
                    if (window.showItemDetails && id) {
                        window.showItemDetails(id);
                    }
                },
                hide: function(elem) {
                    if (window.closeShopDetail) {
                        window.closeShopDetail();
                    }
                }
            };
        }

        // Shop & Inventory Data
        var allShopItems = @json($shopItems);
        var allInventoryItems = @json($inventoryItems);

        var currentSelectedRef = '{{ $firstRef }}';
        var currentSelectedCategory = 'all';

        function getItemImgUrl(item) {
            if (item && item.image_url) {
                return item.image_url;
            }
            if (!item || !item.image_hash) {
                return '/img/icons/items/04a81c90bef54ef77807be06f8dedf8d.webp';
            }
            return '/img/icons/items/' + item.image_hash + '.webp';
        }

        function loadShopCategory(cat) {
            currentSelectedCategory = cat;

            $('.categoryItem').removeClass('active').css({
                'background': 'transparent',
                'border-color': 'transparent'
            });
            $('.categoryItem a').css('color', '#848484');

            var $activeCat = $('.categoryItem[data-category="' + cat + '"]');
            $activeCat.addClass('active').css({
                'background': '#3d4b5b linear-gradient(top, #3d4b5b 0%, #2b343f 49%, #1f262d 50%, #1f2934 100%)',
                'border-color': '#ff9600'
            });
            $activeCat.find('a').css('color', '#fff');

            if (cat === 'all') {
                $('.shop-item-tile').show();
            } else {
                $('.shop-item-tile').hide();
                $('.shop-item-tile[data-category="' + cat + '"]').show();
            }

            $('#js_shopScrollBox').scrollTop(0);
            var $visibleFirst = $('.shop-item-tile:visible').first();
            if ($visibleFirst.length > 0) {
                showItemDetails($visibleFirst.attr('data-ref'));
            }
        }

        var shopDurationLabel = @json(__('t_ingame.shop.duration_colon'));
        var shopDefaultDesc = @json(__('t_ingame.shop.special_item_desc'));
        var shopDefaultEffect = @json(__('t_ingame.shop.special_item_effect'));
        var shopDmShort = @json(__('t_ingame.shop.dm_short'));

        function showItemDetails(ref, event) {
            if (event) {
                if (event.preventDefault) event.preventDefault();
                if (event.stopPropagation) event.stopPropagation();
                if (event.stopImmediatePropagation) event.stopImmediatePropagation();
            }

            currentSelectedRef = ref;
            var isInventoryTab = $('.tabSelectionTab.inventoryTab').hasClass('active');

            var invItem = allInventoryItems.find(function(i) { return i.ref === ref; });
            var shopItem = allShopItems.find(function(i) { return i.ref === ref; });
            var item = isInventoryTab ? (invItem || shopItem) : (shopItem || invItem);
            if (!item) return;

            var invAmount = invItem ? (invItem.amount || 0) : (item.inventory_amount || 0);
            var itemName = item.title || (item.name_key ? (item.name_key.toUpperCase() + ' ' + (item.tier_key || '')) : 'Item');
            var bgUrl = getItemImgUrl(item);

            $('#detail_img').attr('src', bgUrl);
            $('#detail_title').text(itemName);
            $('#detail_inv_amount').text(invAmount);
            $('#detail_extended_desc').html((item.description || shopDefaultDesc) + '<br><span class="more_info blue_txt bold" id="detail_duration">' + shopDurationLabel + ' ' + (item.duration || '-') + '</span>');
            $('#detail_price_label').text((item.price_label || item.price || '0') + ' ' + shopDmShort);
            $('#detail_desc_text').text(item.effect || item.description || shopDefaultEffect);
            $('#detail_help_tooltip').attr('data-tooltip-title', itemName + '|' + (item.description || ''));

            $('#itemDetails').attr('data-uuid', item.ref);

            // Button visibility based on active tab and inventory
            if (isInventoryTab) {
                $('#detail_btn_buy').hide();
                $('#detail_btn_buy_activate').hide();
                if (invAmount > 0) {
                    $('#detail_btn_activate').show();
                } else {
                    $('#detail_btn_activate').hide();
                }
            } else {
                $('#detail_btn_buy').show();
                $('#detail_btn_buy_activate').show();
                if (invAmount > 0) {
                    $('#detail_btn_activate').show();
                } else {
                    $('#detail_btn_activate').hide();
                }
            }

            $('#detail').slideDown(200);

            // Highlight focused link
            $('.item_img a').removeClass('focusedLink active').css({
                'outline': 'none',
                'box-shadow': 'none'
            });
            var $activeLink = $('.item_img a[ref="' + ref + '"]');
            $activeLink.addClass('focusedLink active').css({
                'outline': '2px solid #ffd700',
                'box-shadow': '0 0 8px rgba(255,215,0,0.6)'
            });
        }

        function closeShopDetail() {
            $('#detail').slideUp(200);
            $('.item_img a').removeClass('focusedLink active').css({
                'outline': 'none',
                'box-shadow': 'none'
            });
        }

        // Tab Switching (Shop <-> Inventory)
        function switchShopTab(tab) {
            if (tab === 'shop') {
                $('.shopTab').addClass('active').css({
                    'color': '#ffd700',
                    'background': '#1f2b38',
                    'border-color': '#3b5066',
                    'border-bottom': '2px solid #ff9600'
                });
                $('.shopTab .shopIcon').css('background-position', 'center 2px');

                $('.inventoryTab').removeClass('active').css({
                    'color': '#848484',
                    'background': '#131b24',
                    'border-color': '#233240',
                    'border-bottom': 'none'
                });
                $('.inventoryTab .inventoryIcon').css('background-position', 'center -135px');

                $('#js_shopScrollBox').show();
                $('#js_inventoryScrollBox').hide();
                $('#itemBox').show();

                var $visibleFirst = $('.shop-item-tile:visible').first();
                if ($visibleFirst.length > 0) {
                    showItemDetails($visibleFirst.attr('data-ref'));
                }
            } else {
                $('.inventoryTab').addClass('active').css({
                    'color': '#ffd700',
                    'background': '#1f2b38',
                    'border-color': '#3b5066',
                    'border-bottom': '2px solid #ff9600'
                });
                $('.inventoryTab .inventoryIcon').css('background-position', 'center -45px');

                $('.shopTab').removeClass('active').css({
                    'color': '#848484',
                    'background': '#131b24',
                    'border-color': '#233240',
                    'border-bottom': 'none'
                });
                $('.shopTab .shopIcon').css('background-position', 'center -90px');

                $('#js_shopScrollBox').hide();
                $('#js_inventoryScrollBox').show();

                if (allInventoryItems && allInventoryItems.length > 0) {
                    showItemDetails(allInventoryItems[0].ref);
                } else {
                    closeShopDetail();
                }
            }
        }

        // Action Handlers for Top Detail Panel
        function buyCurrentDetailItem() {
            if (!currentSelectedRef) return;
            var item = allShopItems.find(function(i) { return i.ref === currentSelectedRef; });
            if (!item) return;

            var itemName = item.title || (item.name_key ? (item.name_key.toUpperCase() + ' ' + (item.tier_key || '')) : 'Item');
            buyShopItem(item.ref, itemName, item.price);
        }

        function activateCurrentDetailItem() {
            if (!currentSelectedRef) return;
            var item = allInventoryItems.find(function(i) { return i.ref === currentSelectedRef; }) ||
                       allShopItems.find(function(i) { return i.ref === currentSelectedRef; });
            if (!item) return;

            var itemName = item.title || (item.name_key ? (item.name_key.toUpperCase() + ' ' + (item.tier_key || '')) : 'Item');
            activateInventoryItem(item.ref, itemName);
        }

        function buyAndActivateCurrentDetailItem() {
            if (!currentSelectedRef) return;
            var item = allShopItems.find(function(i) { return i.ref === currentSelectedRef; });
            if (!item) return;

            var itemName = item.title || (item.name_key ? (item.name_key.toUpperCase() + ' ' + (item.tier_key || '')) : 'Item');
            var price = item.price_label || item.price;
            var question = {!! json_encode(__('t_ingame.shop.confirm_buy_and_activate')) !!}
                .replace(':name', itemName)
                .replace(':price', price);

            errorBoxDecision(
                {!! json_encode(__('t_ingame.shop.buy_and_activate_title')) !!},
                question,
                {!! json_encode(__('t_ingame.shared.yes')) !!},
                {!! json_encode(__('t_ingame.shared.no')) !!},
                function() {
                    $.ajax({
                        url: '{{ route("shop.buy") }}',
                        type: 'POST',
                        data: {
                            _token: '{{ csrf_token() }}',
                            item_ref: item.ref
                        },
                        success: function(buyRes) {
                            $.ajax({
                                url: '{{ route("shop.activate") }}',
                                type: 'POST',
                                data: {
                                    _token: '{{ csrf_token() }}',
                                    item_ref: item.ref
                                },
                                success: function(actRes) {
                                    fadeBox(actRes.message || {!! json_encode(__('t_ingame.shop.item_activated_success')) !!}, false);
                                    setTimeout(function() { window.location.reload(); }, 1000);
                                },
                                error: function(xhr) {
                                    var msg = (xhr.responseJSON && xhr.responseJSON.message) ? xhr.responseJSON.message : {!! json_encode(__('t_ingame.shop.activate_error')) !!};
                                    fadeBox(msg, true);
                                    setTimeout(function() { window.location.reload(); }, 1500);
                                }
                            });
                        },
                        error: function(xhr) {
                            var msg = (xhr.responseJSON && xhr.responseJSON.message) ? xhr.responseJSON.message : {!! json_encode(__('t_ingame.shop.buy_error')) !!};
                            fadeBox(msg, true);
                        }
                    });
                }
            );
        }

        function buyShopItem(ref, name, price) {
            var question = {!! json_encode(__('t_ingame.shop.confirm_buy')) !!}
                .replace(':name', name)
                .replace(':price', Number(price).toLocaleString());

            errorBoxDecision(
                {!! json_encode(__('t_ingame.shop.buy_title')) !!},
                question,
                {!! json_encode(__('t_ingame.shared.yes')) !!},
                {!! json_encode(__('t_ingame.shared.no')) !!},
                function() {
                    $.ajax({
                        url: '{{ route("shop.buy") }}',
                        type: 'POST',
                        data: {
                            _token: '{{ csrf_token() }}',
                            item_ref: ref
                        },
                        success: function(response) {
                            fadeBox(response.message || {!! json_encode(__('t_ingame.shop.item_bought_success')) !!}, false);
                            setTimeout(function() { window.location.reload(); }, 1000);
                        },
                        error: function(xhr) {
                            var msg = (xhr.responseJSON && xhr.responseJSON.message) ? xhr.responseJSON.message : {!! json_encode(__('t_ingame.shop.buy_error')) !!};
                            fadeBox(msg, true);
                        }
                    });
                }
            );
        }

        function activateInventoryItem(ref, name) {
            var question = {!! json_encode(__('t_ingame.shop.confirm_activate')) !!}
                .replace(':name', name);

            errorBoxDecision(
                {!! json_encode(__('t_ingame.shop.activate_title')) !!},
                question,
                {!! json_encode(__('t_ingame.shared.yes')) !!},
                {!! json_encode(__('t_ingame.shared.no')) !!},
                function() {
                    $.ajax({
                        url: '{{ route("shop.activate") }}',
                        type: 'POST',
                        data: {
                            _token: '{{ csrf_token() }}',
                            item_ref: ref
                        },
                        success: function(response) {
                            fadeBox(response.message || {!! json_encode(__('t_ingame.shop.item_activated_success')) !!}, false);
                            setTimeout(function() { window.location.reload(); }, 1000);
                        },
                        error: function(xhr) {
                            var msg = (xhr.responseJSON && xhr.responseJSON.message) ? xhr.responseJSON.message : {!! json_encode(__('t_ingame.shop.activate_error')) !!};
                            fadeBox(msg, true);
                        }
                    });
                }
            );
        }
    </script>

@endsection
