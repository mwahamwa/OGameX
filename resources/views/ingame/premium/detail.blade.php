<a href="javascript:void(0);" class="close_details" onclick="if (typeof hideOfficerDetail === 'function') { hideOfficerDetail(); } else if (window.gfSlider !== undefined) { gfSlider.hide(getElementByIdWithCache('detail')); }"></a>

@php
    $cost7 = $officer['costs'][7];
    $cost90 = $officer['costs'][90];
    $hireRoute = $isStaff ? route('premium.hirePack') : route('premium.hire');

    $cleanedBenefits = [];
    foreach($officer['benefits'] as $bKey) {
        $raw = __($bKey);
        if (str_contains($raw, '|')) {
            $parts = explode('|', $raw, 2);
            $raw = $parts[1];
        }
        $lines = preg_split('/[\r\n]+/', $raw);
        foreach ($lines as $line) {
            $line = trim($line, " \t\n\r\0\x0B,");
            if (!empty($line)) {
                $cleanedBenefits[] = $line;
            }
        }
    }
@endphp

{{-- Image on Left (200px) --}}
<div class="image" style="position: absolute; top: 0; left: 0; width: 200px; height: 200px; margin: 0;">
    <div class="officers200 {{ $officer['machine_name'] }}"></div>
</div>

{{-- Blue Zone: Title + Status + Clean Benefit List on Right --}}
<div id="description" style="position: absolute; top: 0; left: 215px; width: 425px; height: 190px; padding-top: 10px; margin: 0; box-sizing: border-box; overflow-y: auto;">
    <h2 style="color: #d29d00; font-size: 13px; font-weight: bold; margin: 0 0 6px 0;">{{ __($officer['title_key']) }}</h2>
    <div style="margin: 0 0 10px 0; font-size: 11px;">
        @if($isActive)
            <span class="undermark" style="background: none; color: #9c0; padding: 0; float: none; font-size: 11px;">
                {{ __('t_ingame.premium.status_active') }}
                @if($expireDate)
                    ({{ __('t_ingame.premium.active_until', ['date' => $expireDate->format('d.m.Y H:i')]) }})
                @endif
            </span>
        @else
            <span class="overmark" style="background: none; color: #d43635; padding: 0; float: none; font-size: 11px;">
                {{ __('t_ingame.premium.status_inactive') }}
            </span>
        @endif
    </div>

    <div style="display: flex; flex-direction: column; gap: 5px; font-size: 11px; color: #6f9fc8;">
        @foreach($cleanedBenefits as $benefitText)
            <div style="display: flex; align-items: flex-start; gap: 6px; line-height: 16px;">
                <span style="color: #9c0; font-weight: bold; font-size: 11px; line-height: 16px; background: none; padding: 0; margin: 0; float: none;">&#10003;</span>
                <span style="background: none; padding: 0; margin: 0; float: none; color: #6f9fc8; line-height: 16px; width: auto; font-size: 11px;">{{ $benefitText }}</span>
            </div>
        @endforeach
    </div>
</div>

{{-- Bottom bar with Buttons PERFECTLY CENTERED horizontally and vertically --}}
<div id="features" style="clear: both; position: absolute; bottom: 0; left: 0; width: 100%; height: 54px; display: flex; justify-content: center; align-items: center; gap: 15px; margin: 0; padding: 0;">
    {{-- 7 Days option --}}
    @if($darkMatter >= $cost7)
        <form method="POST" action="{{ $hireRoute }}" style="display: inline-flex; margin: 0;">
            @csrf
            @if(!$isStaff)
                <input type="hidden" name="officer" value="{{ $officerKey }}">
            @endif
            <input type="hidden" name="days" value="7">
            <a class="build-it" href="javascript:void(0);" onclick="$(this).closest('form').submit();" style="float: none; margin: 0;">
                <span>
                    {{ $isActive ? __('t_ingame.premium.btn_extend_7_days') : __('t_ingame.premium.btn_recruit_7_days') }}<br>
                    <span class="cost" style="color: #ffd700; font-size: 11px;">{{ number_format($cost7, 0, ',', '.') }} DM</span>
                </span>
            </a>
        </form>
    @else
        <a class="build-it_disabled" href="{{ route('payment.overlay') }}" style="float: none; margin: 0;">
            <span>
                {{ __('t_ingame.premium.btn_recruit_7_days') }}<br>
                <span class="cost" style="color: #888; font-size: 11px;">{{ number_format($cost7, 0, ',', '.') }} DM</span>
            </span>
        </a>
    @endif

    {{-- 90 Days option --}}
    @if($darkMatter >= $cost90)
        <form method="POST" action="{{ $hireRoute }}" style="display: inline-flex; margin: 0;">
            @csrf
            @if(!$isStaff)
                <input type="hidden" name="officer" value="{{ $officerKey }}">
            @endif
            <input type="hidden" name="days" value="90">
            <a class="build-it" href="javascript:void(0);" onclick="$(this).closest('form').submit();" style="float: none; margin: 0;">
                <span>
                    {{ $isActive ? __('t_ingame.premium.btn_extend_90_days') : __('t_ingame.premium.btn_recruit_90_days') }}<br>
                    <span class="cost" style="color: #ffd700; font-size: 11px;">{{ number_format($cost90, 0, ',', '.') }} DM</span>
                </span>
            </a>
        </form>
    @else
        <a class="build-it_disabled" href="{{ route('payment.overlay') }}" style="float: none; margin: 0;">
            <span>
                {{ __('t_ingame.premium.btn_recruit_90_days') }}<br>
                <span class="cost" style="color: #888; font-size: 11px;">{{ number_format($cost90, 0, ',', '.') }} DM</span>
            </span>
        </a>
    @endif
</div>

