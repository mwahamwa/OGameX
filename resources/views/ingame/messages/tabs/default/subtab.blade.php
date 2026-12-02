<div id="defaultmessagespage">
    <div class="tab_ctn">
        <ul class="tab_inner clearfix">
            @php
                /** @var array{currentPage: int, totalPages: int, totalCount: int, perPage: int} $pagination */
                $currentPage = $pagination['currentPage'];
                $totalPages = max(1, $pagination['totalPages']);
                $firstPage = 1;
                $prevPage = max(1, $currentPage - 1);
                $nextPage = min($totalPages, $currentPage + 1);
                $lastPage = $totalPages;
                $activeTabKey = $tab ?? 'economy';
                $tabMeta = match ($activeTabKey) {
                    'universe' => ['tabid' => 5, 'label' => __('t_ingame.messages.tab_universe')],
                    'system' => ['tabid' => 4, 'label' => __('t_ingame.messages.tab_system')],
                    'favorites' => ['tabid' => 6, 'label' => __('t_ingame.messages.tab_favourites')],
                    'communication' => ['tabid' => ($subtab ?? '') === 'information' ? 14 : 10, 'label' => ($subtab ?? '') === 'information' ? __('t_ingame.messages.subtab_information') : __('t_ingame.messages.subtab_messages')],
                    default => ['tabid' => 3, 'label' => __('t_ingame.messages.tab_economy')],
                };
            @endphp
            @if ($activeTabKey !== 'communication')
                <div class="trash_box default_trash_box">
                    <span class="not_in_trash"><span class="trash_action js_actionKillAll" data-tabid="{{ $tabMeta['tabid'] }}">{{ __('t_ingame.messages.delete_action') }}</span></span>
                    {{ __('t_ingame.messages.all_in_tab') }} <span class="js_active_tab">{{ $tabMeta['label'] }}</span>.
                </div>
            @endif
            <ul class="pagination">
                <li class="paginator @if($currentPage <= 1) disabled @endif" data-tab="{{ $tabMeta['tabid'] }}" data-page="{{ $firstPage }}">|&lt;&lt;</li>
                <li class="paginator @if($currentPage <= 1) disabled @endif" data-tab="{{ $tabMeta['tabid'] }}" data-page="{{ $prevPage }}">&lt;</li>
                <li class="curPage" data-tab="{{ $tabMeta['tabid'] }}">{{ $currentPage }}/{{ $totalPages }}</li>
                <li class="paginator @if($currentPage >= $totalPages) disabled @endif" data-tab="{{ $tabMeta['tabid'] }}" data-page="{{ $nextPage }}">&gt;</li>
                <li class="paginator @if($currentPage >= $totalPages) disabled @endif" data-tab="{{ $tabMeta['tabid'] }}" data-page="{{ $lastPage }}">&gt;&gt;|</li>
            </ul>
            <input type="hidden" name="token" value="b5e7750a20009bf4c875f592bcc7a432">
            @php
                /** @var OGame\GameMessages\Abstracts\GameMessage[] $messages */
            @endphp
            @if (count($messages) === 0)
                <li class="no_msg">
                    {{ __('t_ingame.messages.no_messages') }}
                </li>
                <br>
            @endif
            @foreach ($messages as $message)
                <li class="msg @if ($message->isUnread()) msg_new @endif" data-msg-id="{{ $message->getId() }}">
                    <div class="msg_status"></div>
                    <div class="msg_head">
                        <span class="msg_title blue_txt">{{ $message->getSubject() }}</span>
                        <span class="fright">
                            <a href="javascript: void(0);" class="fright">
                                <span class="icon_nf icon_refuse js_actionKill tooltip js_hideTipOnMobile" title="{{ __('t_ingame.messages.battle_delete') }}"></span>
                            </a>
                            <span class="msg_date fright">{{ $message->getDateFormatted() }}</span>
                        </span>
                        <br>
                        <span class="msg_sender_label">{{ __('t_ingame.messages.from') }}:</span>
                        <span class="msg_sender">{{ $message->getFrom() }}</span>
                    </div>
                    <span class="msg_content">
                        {!! $message->getBody() !!}
                    </span>
                    <message-footer class="msg_actions">
                        <message-footer-actions>
                            {!! $message->getFooterActions() !!}
                        </message-footer-actions>
                        <message-footer-details>
                            {!! $message->getFooterDetails() !!}
                        </message-footer-details>
                    </message-footer>
                    <script type="text/javascript">
                        initOverlays();
                    </script>
                </li>
            @endforeach
            <ul class="pagination">
                <li class="paginator @if($currentPage <= 1) disabled @endif" data-tab="{{ $tabMeta['tabid'] }}" data-page="{{ $firstPage }}">|&lt;&lt;</li>
                <li class="paginator @if($currentPage <= 1) disabled @endif" data-tab="{{ $tabMeta['tabid'] }}" data-page="{{ $prevPage }}">&lt;</li>
                <li class="curPage" data-tab="{{ $tabMeta['tabid'] }}">{{ $currentPage }}/{{ $totalPages }}</li>
                <li class="paginator @if($currentPage >= $totalPages) disabled @endif" data-tab="{{ $tabMeta['tabid'] }}" data-page="{{ $nextPage }}">&gt;</li>
                <li class="paginator @if($currentPage >= $totalPages) disabled @endif" data-tab="{{ $tabMeta['tabid'] }}" data-page="{{ $lastPage }}">&gt;&gt;|</li>
            </ul>
        </ul>
        @include('ingame.messages.tabs.subtab-init-js')
    </div>
</div>