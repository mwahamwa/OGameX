@extends('ingame.layouts.main')

@section('content')

    <div id="eventboxContent" style="display: none">
        <img height="16" width="16" src="/img/icons/3f9884806436537bdec305aa26fc60.gif">
    </div>
    <div id="traderOverviewcomponent" class="maincontent">
        <div id="traderOverview">
            <div id="inhalt">
                <div id="planet" style="background-position: -546px 0px; height: 220px; overflow: hidden;" class="detail">
                    <div id="header_text" style="display: block;">
                        <h2>{{ __('t_merchant.auctioneer') }}</h2>
                        <a class="back_to_overview js_backToOverview tooltip js_hideTipOnMobile right" href="{{ route('merchant.index') }}" data-tooltip-title="{{ __('t_merchant.back') }}" style="display: inline;"></a>
                        <a class="small_back_to_overview js_backToOverview tooltip js_hideTipOnMobile" href="{{ route('merchant.index') }}" data-tooltip-title="{{ __('t_merchant.back') }}"></a>
                    </div>
                </div>

                <div class="c-left c-small"></div>
                <div class="c-right c-small"></div>

                <div id="div_traderAuctioneer" class="div_trader">
                    <div id="boxHeader" class="header">
                        <h2>{{ __('t_merchant.auction_in_progress') }}</h2>
                    </div>
                    <div class="content">
                        <div class="ogx-trader-pad">
                            <div class="ogx-subbar">
                                <span style="color: #c4cdd5; font-size: 11px;">{{ __('t_merchant.auction_notice_desc') }}</span>
                                <span class="ogx-pill">{{ $timeRemainingDesc }}</span>
                            </div>
                            <div class="ogx-trader-grid">
                                <div class="ogx-card" style="text-align: center;">
                                    @if($item)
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
                                        <p style="color: #8f99a8; font-size: 10px; line-height: 1.4; margin: 0 0 10px; text-align: left;">{!! $itemDesc !!}</p>
                                    @endif
                                    <div style="background: #0d1014; border: 1px solid #26323e; padding: 6px 8px;">
                                        <div style="color: #8f99a8; font-size: 10px; text-transform: uppercase;">{{ __('t_merchant.current_highest_bid') }}</div>
                                        <div style="color: #ffd700; font-size: 15px; font-weight: 700;">{{ number_format($auction->current_bid, 0, ',', '.') }}</div>
                                        <div style="color: #8f99a8; font-size: 10px;">
                                            @if($auction->highest_bidder_name)
                                                {{ __('t_merchant.by_player', ['player' => $auction->highest_bidder_name]) }}
                                            @else
                                                <em>{{ __('t_merchant.no_bids_yet') }}</em>
                                            @endif
                                        </div>
                                    </div>
                                </div>
                                <div class="ogx-card" style="display: flex; flex-direction: column; justify-content: space-between;">
                                    <form id="auctionBidForm" method="POST" action="{{ route('merchant.auctioneer.bid') }}">
                                        @csrf
                                        <div style="display: flex; flex-direction: column; gap: 7px; margin-bottom: 10px;">
                                            @foreach(['metal' => [$planetResources->metal->get(), 'x1.0 pt'], 'crystal' => [$planetResources->crystal->get(), 'x1.5 pt'], 'deuterium' => [$planetResources->deuterium->get(), 'x3.0 pt']] as $resKey => [$resVal, $resMult])
                                                <div class="ogx-trader-row">
                                                    <div>
                                                        <span style="color: #c4cdd5; font-weight: 700;">{{ __('t_merchant.' . $resKey) }}</span>
                                                        <div style="color: #6e7987; font-size: 10px;">{{ $resMult }}</div>
                                                    </div>
                                                    <input type="number" id="bid_{{ $resKey }}" name="{{ $resKey }}" min="0" max="{{ (int) $resVal }}" value="0" oninput="calcAuctionBidLive()" class="ogx-input" style="text-align: right;">
                                                    <div style="display: flex; gap: 3px;">
                                                        <button type="button" onclick="addBidAmount('{{ $resKey }}', 1000, {{ (int) $resVal }})" class="ogx-btn-sm" style="flex:1;">+1k</button>
                                                        <button type="button" onclick="addBidAmount('{{ $resKey }}', 10000, {{ (int) $resVal }})" class="ogx-btn-sm" style="flex:1;">+10k</button>
                                                        <button type="button" onclick="setBidAmount('{{ $resKey }}', {{ (int) $resVal }})" class="ogx-btn-sm is-accent" style="flex:1;">Max</button>
                                                    </div>
                                                </div>
                                            @endforeach
                                        </div>
                                        <div style="display: flex; justify-content: space-between; align-items: center; background: #0d1014; border: 1px solid #26323e; padding: 8px 12px;">
                                            <div>
                                                <div style="color: #8f99a8; font-size: 10px;">{{ __('t_merchant.min_bid_required') }} : <strong style="color: #c4cdd5;">{{ number_format($minBid, 0, ',', '.') }}</strong></div>
                                                <div style="color: #ffd700; font-size: 14px; font-weight: 700;">{{ __('t_merchant.your_bid') }} : <span id="live_auction_total">0</span> pts</div>
                                            </div>
                                            <button type="submit" class="ogx-btn-confirm">{{ __('t_merchant.btn_place_bid') }}</button>
                                        </div>
                                    </form>
                                </div>
                            </div>
                            <div class="ogx-card">
                                <h4 class="ogx-section-title" style="margin-top: 0;">{{ __('t_merchant.bid_history') }}</h4>
                                @if($bidHistory->isNotEmpty())
                                    <table class="ogx-table">
                                        <thead><tr><th>{{ __('t_merchant.player') }}</th><th>{{ __('t_merchant.bid_amount') }}</th><th style="text-align: right;">{{ __('t_merchant.date_time') }}</th></tr></thead>
                                        <tbody>
                                            @foreach($bidHistory as $bid)
                                                <tr>
                                                    <td style="font-weight: 700; color: #ffd700;">{{ $bid->user->username ?? __('t_merchant.player') }}</td>
                                                    <td>{{ number_format($bid->total_bid_value, 0, ',', '.') }} pts</td>
                                                    <td style="text-align: right; color: #8f99a8;">{{ $bid->bid_time->format('d/m/Y H:i:s') }}</td>
                                                </tr>
                                            @endforeach
                                        </tbody>
                                    </table>
                                @else
                                    <div style="color: #6e7987; font-size: 11px; font-style: italic;">{{ __('t_merchant.no_bids_in_history') }}</div>
                                @endif
                            </div>
                        </div>
                    </div>
                    <div class="footer"></div>
                </div>
            </div>
        </div>
    </div>
    <script type="text/javascript">
        function addBidAmount(resource, addVal, maxVal) {
            var input = $('#bid_' + resource);
            var currentVal = parseInt(input.val()) || 0;
            var newVal = Math.min(maxVal, currentVal + addVal);
            input.val(newVal);
            calcAuctionBidLive();
        }

        function setBidAmount(resource, val) {
            $('#bid_' + resource).val(val);
            calcAuctionBidLive();
        }

        function calcAuctionBidLive() {
            var m = parseInt($('#bid_metal').val()) || 0;
            var c = parseInt($('#bid_crystal').val()) || 0;
            var d = parseInt($('#bid_deuterium').val()) || 0;

            var total = Math.floor(m * 1.0 + c * 1.5 + d * 3.0);
            $('#live_auction_total').text(total.toLocaleString('fr-FR'));
        }

        $('#auctionBidForm').on('submit', function(e) {
            e.preventDefault();
            var form = $(this);
            $.ajax({
                url: form.attr('action'),
                type: 'POST',
                data: form.serialize(),
                success: function(response) {
                    fadeBox(response.message || 'Mise enregistrée !', false);
                    setTimeout(function() {
                        window.location.reload();
                    }, 1500);
                },
                error: function(xhr) {
                    var msg = (xhr.responseJSON && xhr.responseJSON.message) ? xhr.responseJSON.message : 'Erreur lors de la mise.';
                    fadeBox(msg, true);
                }
            });
        });
    </script>
@endsection
