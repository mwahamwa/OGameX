@extends('ingame.layouts.main')

@section('content')

    <div id="eventboxContent" style="display: none">
        <img height="16" width="16" src="/img/icons/3f9884806436537bdec305aa26fc60.gif">
    </div>
    <div id="traderOverviewcomponent" class="maincontent">
        <div id="traderOverview">
            <div id="inhalt">
                <div id="planet" style="background-position: -546px -220px; height: 250px;" class="detail">
                    <div id="header_text" style="display: block;">
                        <h2>{{ __('t_merchant.import_export') }}</h2>
                        <a class="back_to_overview js_backToOverview tooltip js_hideTipOnMobile right" href="{{ route('merchant.index') }}" data-tooltip-title="{{ __('t_merchant.back') }}" style="display: inline;"></a>
                        <a class="small_back_to_overview js_backToOverview tooltip js_hideTipOnMobile" href="{{ route('merchant.index') }}" data-tooltip-title="{{ __('t_merchant.back') }}"></a>
                    </div>
                </div>

                <div class="c-left c-small"></div>
                <div class="c-right c-small"></div>

                <div id="div_traderImportExport" class="div_trader">
                    <div id="boxHeader" class="header">
                        <h2>{{ __('t_merchant.daily_container_title') }}</h2>
                    </div>
                    <div class="content">
                        <div class="ogx-trader-pad">
                            <div class="ogx-subbar">
                                <span style="color: #c4cdd5; font-size: 11px;">{{ __('t_merchant.mystery_container_desc') }}</span>
                                <span class="ogx-pill">{{ $crate->is_bought ? __('t_merchant.container_unlocked') : __('t_merchant.container_ready') }}</span>
                            </div>
                            <div class="ogx-trader-grid">
                                <div class="ogx-card" style="text-align: center;">
                                    @if(!$crate->is_bought)
                                        <div style="width: 120px; height: 120px; margin: 0 auto 10px; background: url('/img/icons/7191f6cbf907558acffdb210b21656.jpg') center/cover; border: 1px solid #3c546d;"></div>
                                        <h3 style="color: #ffd700; font-size: 12px; font-weight: 700; margin: 0 0 4px;">{{ __('t_merchant.mystery_container') }}</h3>
                                    @elseif($item)
                                        @php
                                            $itemTitle = $item['title'] ?? ($item['name_key'] ?? '');
                                            $itemDesc = $item['description'] ?? ($item['effect'] ?? '');
                                            $imgUrl = $item['image_url'] ?? ('/img/icons/items/' . ($item['image_hash'] ?? '') . '.webp');
                                        @endphp
                                        <div style="width: 100px; height: 100px; margin: 0 auto 8px; background: #0b0f14; border: 1px solid #c89d28; display: flex; align-items: center; justify-content: center;">
                                            <img src="{{ $imgUrl }}" width="96" height="96" style="display: block; object-fit: contain;" alt="{{ $itemTitle }}">
                                        </div>
                                        <h3 style="color: #ffd700; font-size: 12px; font-weight: 700; margin: 0 0 4px;">{{ $itemTitle }}</h3>
                                        <span class="ogx-pill" style="margin-bottom: 6px; color: #ffd700; border-color: #7c6018;">
                                            {{ __('t_ingame.shop.tier_' . ($item['tier_key'] ?? 'bronze')) }} ({{ $item['duration'] ?? '-' }})
                                        </span>
                                        <p style="color: #8f99a8; font-size: 10px; line-height: 1.4; margin: 0 0 8px; text-align: left;">{!! $itemDesc !!}</p>
                                        <div class="ogx-alert-ok" style="margin-bottom: 0; padding: 4px 6px;">&#10003; {{ __('t_merchant.item_added_to_inventory') }}</div>
                                    @endif
                                </div>
                                <div class="ogx-card" style="display: flex; flex-direction: column; justify-content: space-between;">
                                    @if(!$crate->is_bought)
                                        @php
                                            $canAfford = ($planetResources->metal->get() >= $crate->cost_metal && $planetResources->crystal->get() >= $crate->cost_crystal && $planetResources->deuterium->get() >= $crate->cost_deuterium);
                                        @endphp
                                        <div>
                                            <h4 class="ogx-section-title" style="margin-top: 0;">{{ __('t_merchant.container_price') }}</h4>
                                            <div style="display: flex; flex-direction: column; gap: 6px; margin-bottom: 12px;">
                                                @foreach(['metal' => [$crate->cost_metal, $planetResources->metal->get()], 'crystal' => [$crate->cost_crystal, $planetResources->crystal->get()], 'deuterium' => [$crate->cost_deuterium, $planetResources->deuterium->get()]] as $rKey => [$rCost, $rHave])
                                                    <div style="display: flex; justify-content: space-between; align-items: center; background: #0d1014; padding: 6px 10px; border: 1px solid #26323e;">
                                                        <span style="color: #c4cdd5; font-weight: 700;">{{ __('t_merchant.' . $rKey) }}</span>
                                                        <span style="color: {{ $rHave >= $rCost ? '#9be27a' : '#f39a9a' }}; font-weight: 700;">{{ number_format($rCost, 0, ',', '.') }} / {{ number_format($rHave, 0, ',', '.') }}</span>
                                                    </div>
                                                @endforeach
                                            </div>
                                        </div>
                                        <form id="buyCrateForm" method="POST" action="{{ route('merchant.import-export.buy') }}">
                                            @csrf
                                            <button type="submit" {{ $canAfford ? '' : 'disabled' }} class="ogx-btn-confirm" style="width: 100%;">{{ __('t_merchant.btn_buy_container') }}</button>
                                        </form>
                                    @else
                                        <div>
                                            <h4 class="ogx-section-title" style="margin-top: 0;">{{ __('t_merchant.exchange_item_title') }}</h4>
                                            <p style="color: #8f99a8; font-size: 11px; line-height: 1.45; margin: 0 0 10px;">{{ __('t_merchant.exchange_item_desc') }}</p>
                                            <div style="background: #0d1014; border: 1px solid #26323e; padding: 8px 10px; margin-bottom: 12px;">
                                                <div style="display: flex; justify-content: space-between; margin-bottom: 4px; color: #8f99a8;">
                                                    <span>{{ __('t_merchant.exchanges_used') }} :</span>
                                                    <strong style="color: #c4cdd5;">{{ $crate->reroll_count }} / {{ $maxRerolls }}</strong>
                                                </div>
                                                <div style="display: flex; justify-content: space-between; color: #8f99a8;">
                                                    <span>{{ __('t_merchant.your_dark_matter') }} :</span>
                                                    <strong style="color: #ffd700;">{{ number_format($user->dark_matter, 0, ',', '.') }} DM</strong>
                                                </div>
                                            </div>
                                        </div>
                                        @if($crate->reroll_count < $maxRerolls)
                                            @php $canReroll = $user->dark_matter >= $nextRerollCost; @endphp
                                            <form id="rerollCrateForm" method="POST" action="{{ route('merchant.import-export.reroll') }}">
                                                @csrf
                                                <button type="submit" {{ $canReroll ? '' : 'disabled' }} class="ogx-btn-blue" style="width: 100%;">{{ __('t_merchant.btn_reroll_item', ['cost' => number_format($nextRerollCost, 0, ',', '.')]) }}</button>
                                            </form>
                                        @else
                                            <div class="ogx-alert-err" style="margin-bottom: 0; text-align: center;">{{ __('t_merchant.max_exchanges_reached_notice') }}</div>
                                        @endif
                                    @endif
                                </div>
                            </div>
                        </div>
                    </div>
                    <div class="footer"></div>
                </div>
            </div>
        </div>
    </div>
    <script type="text/javascript">
        $('#buyCrateForm').on('submit', function(e) {
            e.preventDefault();
            var form = $(this);
            $.ajax({
                url: form.attr('action'),
                type: 'POST',
                data: form.serialize(),
                success: function(response) {
                    fadeBox(response.message || @json(__('t_merchant.crate_bought_success')), false);
                    setTimeout(function() {
                        window.location.reload();
                    }, 1500);
                },
                error: function(xhr) {
                    var msg = (xhr.responseJSON && xhr.responseJSON.message) ? xhr.responseJSON.message : @json(__('t_merchant.error_retry'));
                    fadeBox(msg, true);
                }
            });
        });

        $('#rerollCrateForm').on('submit', function(e) {
            e.preventDefault();
            var form = $(this);
            $.ajax({
                url: form.attr('action'),
                type: 'POST',
                data: form.serialize(),
                success: function(response) {
                    fadeBox(response.message || @json(__('t_merchant.item_rerolled_success')), false);
                    setTimeout(function() {
                        window.location.reload();
                    }, 1500);
                },
                error: function(xhr) {
                    var msg = (xhr.responseJSON && xhr.responseJSON.message) ? xhr.responseJSON.message : @json(__('t_merchant.error_retry'));
                    fadeBox(msg, true);
                }
            });
        });
    </script>
@endsection
