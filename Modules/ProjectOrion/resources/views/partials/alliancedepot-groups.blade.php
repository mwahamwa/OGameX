<div id="allianceDepotOrionGroups" style="margin-top: 12px; padding: 10px; background: #10161d; border: 1px solid #24364a; border-radius: 3px;">
    <div style="display:flex;justify-content:space-between;align-items:center;gap:8px;margin-bottom:6px;">
        <strong style="color:#8eb8e0;">{{ __('projectorion::t_orion.groups.title') }}</strong>
        <span class="ogx-pill">{{ __('projectorion::t_orion.groups.capacity_label', ['max' => $orionMaxMembers]) }}</span>
    </div>
    @if ($orionGroup !== null)
        <p style="margin:0 0 6px 0;font-size:11px;color:#cfe3f7;">
            <strong>{{ $orionGroup['name'] }}</strong>
            ({{ $orionGroup['member_count'] }}/{{ $orionGroup['max_members'] }}) —
            {{ __('projectorion::t_orion.groups.invite_code') }}: <code>{{ $orionGroup['invite_code'] }}</code>
        </p>
    @else
        <p style="margin:0 0 6px 0;font-size:11px;color:#889cb0;">
            {{ __('projectorion::t_orion.groups.depot_hint') }}
        </p>
    @endif
    <a href="{{ route('projectorion.index', ['tab' => 'anomalies']) }}" class="btn_blue">
        {{ __('projectorion::t_orion.groups.manage_in_orion') }}
    </a>
</div>
