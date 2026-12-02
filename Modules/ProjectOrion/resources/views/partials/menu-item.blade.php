<li>
    <span class="menu_icon">
        <a href="{{ route('projectorion.index', ['tab' => 'controlcenter']) }}"
           class="tooltipRight js_hideTipOnMobile"
           target="_self"
           title="{{ __('projectorion::t_orion.tabs.controlcenter') }}">
            <div class="menuImage iascanner {{ (Request::is('orion*') ? 'highlighted active' : '') }}"></div>
        </a>
    </span>
    <a class="menubutton {{ (Request::is('orion*') ? 'selected' : '') }}"
       href="{{ route('projectorion.index') }}"
       accesskey=""
       target="_self"
    >
        <span class="textlabel">{{ __('projectorion::t_orion.menu_title') }}</span>
    </a>
</li>
