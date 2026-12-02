<li>
    <span class="menu_icon">
        <div class="menuImage shipArchitect {{(Request::is('ship-architect*') ? 'highlighted active' : '') }}"></div>
    </span>
    <a class="menubutton {{(Request::is('ship-architect*') ? 'selected' : '') }}"
       href="{{ route('shiparchitect.index') }}"
       accesskey=""
       target="_self"
    >
        <span class="textlabel">{{ __('shiparchitect::t_ship_architect.menu_title') }}</span>
    </a>
</li>
