<div id="communicationTab">
    <div class="tab_ctn">
        <div class="js_subtabs_communication ui-tabs ui-corner-all ui-widget ui-widget-content">
            <ul class="subtabs ui-tabs-nav ui-corner-all ui-helper-reset ui-helper-clearfix ui-widget-header"
                role="tablist">
                <li id="subtabs-nfCommunication10"
                    class="list_item first ui-tabs-tab ui-corner-top ui-state-default ui-tab ui-tabs-active ui-state-active"
                    data-subtabname="{{ __('t_ingame.messages.subtab_messages') }}" data-tabid="10" role="tab" tabindex="0" aria-controls="ui-id-32"
                    aria-labelledby="ui-id-31" aria-selected="true" aria-expanded="true">
                    <a href="{{ route('messages.ajax.gettabcontents', ['tab' => 'communication', 'subtab' => 'messages']) }}"
                       class="txt_link ui-tabs-anchor"
                       role="presentation" tabindex="-1" id="ui-id-31">
                        {{ __('t_ingame.messages.subtab_messages') }}
                        @if (!empty($unread_messages_count['messages']))
                            <span>({{ $unread_messages_count['messages'] }})</span>
                        @endif
                    </a>
                </li>
                <li id="subtabs-nfCommunication14" class="list_item ui-tabs-tab ui-corner-top ui-state-default ui-tab"
                    data-subtabname="{{ __('t_ingame.messages.subtab_information') }}" data-tabid="14" role="tab" tabindex="-1" aria-controls="ui-id-34"
                    aria-labelledby="ui-id-33" aria-selected="false" aria-expanded="false">
                    <a href="{{ route('messages.ajax.gettabcontents', ['tab' => 'communication', 'subtab' => 'information']) }}"
                       class="txt_link ui-tabs-anchor"
                       role="presentation" tabindex="-1" id="ui-id-33">
                        {{ __('t_ingame.messages.subtab_information') }}
                        @if (!empty($unread_messages_count['information']))
                            <span>({{ $unread_messages_count['information'] }})</span>
                        @endif
                    </a>
                </li>
                <li id="subtabs-nfCommunicationTrash"
                    class="trash_tab ui-tabs-tab ui-corner-top ui-state-default ui-tab"
                    data-subtabname="{{ __('t_ingame.messages.subtab_trash') }}" data-tabid="15" role="tab" tabindex="-1"
                    aria-controls="ui-id-42" aria-labelledby="ui-id-41" aria-selected="false"
                    aria-expanded="false">
                    <div class="trash_box">
                        <span class="not_in_trash"><span class="trash_action js_actionKillAll">{{ __('t_ingame.messages.delete_action') }}</span></span>
                        {{ __('t_ingame.messages.all_in_tab') }} <span class="js_active_tab">{{ __('t_ingame.messages.subtab_messages') }}</span>.
                    </div>
                </li>
            </ul>
            <div id="ui-id-32" aria-live="polite" aria-labelledby="ui-id-31" role="tabpanel"
                 class="ui-tabs-panel ui-corner-bottom ui-widget-content" aria-hidden="false"
                 style="">
                {!! $subtab_content ?? '' !!}
            </div>
            <div id="ui-id-34" aria-live="polite" aria-labelledby="ui-id-33" role="tabpanel"
                 class="ui-tabs-panel ui-corner-bottom ui-widget-content" aria-hidden="true"
                 style="display: none;">
            </div>
            <div id="ui-id-42" aria-live="polite" aria-labelledby="ui-id-41" role="tabpanel"
                 class="ui-tabs-panel ui-corner-bottom ui-widget-content" aria-hidden="true"
                 style="display: none;">
            </div>
        </div>
    </div>
</div>
