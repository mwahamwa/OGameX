@php
    $lithiumInt = (int) floor($lithiumBalance);
    $lithiumFormatted = \OGame\Facades\AppUtil::formatNumberShort($lithiumInt);
    $hourlyFormatted = \OGame\Facades\AppUtil::formatNumber($hourlyLithium);
@endphp
<div class="resource_tile lithium">
    <div id="lithium_box"
         class="lithium tooltipHTML resource ipiHintable tpd-hideOnClickOutside"
         title="{{ __('projectorion::t_orion.lithium') }}|<table class=&quot;resourceTooltip&quot;><tr><th>{{ __('projectorion::t_orion.lithium_tooltip_available') }}:</th><td><span>{{ \OGame\Facades\AppUtil::formatNumber($lithiumInt) }}</span></td></tr><tr><th>{{ __('projectorion::t_orion.lithium_tooltip_rate') }}:</th><td><span class=&quot;undermark&quot;>+{{ $hourlyFormatted }}/h</span></td></tr><tr><th>{{ __('projectorion::t_orion.lithium_tooltip_active_planets') }}:</th><td><span>{{ $activePlanets }}</span></td></tr><tr><td colspan=&quot;2&quot; style=&quot;font-size:10px;color:#8eb8e0;padding-top:4px;&quot;>{{ __('projectorion::t_orion.lithium_tooltip_hint') }}</td></tr></table>"
         data-ipi-hint="ipiResourcelithium"
         onclick="window.location.href='{{ route('projectorion.index') }}';"
         style="cursor: pointer;">
        <div class="resourceIcon lithium"></div>
        <span class="value">
            <span id="lithiumQuantity" data-raw="{{ $lithiumInt }}">{{ $lithiumFormatted }}</span>
        </span>
    </div>
</div>
