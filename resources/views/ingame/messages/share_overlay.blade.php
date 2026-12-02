<div id="shareReportOverlay">
    <div class="shared_ctn clearfix">
        <span class="msg_title blue_txt">{!! $subject !!}</span>
    </div>

    <form id="newSharedReportForm" action="{{ route('messages.post') }}" method="post" onsubmit="return false;">
        @csrf
        <input type="hidden" name="messageId" value="{{ $messageId }}">

        <div style="margin-bottom: 12px;">
            <label for="shareRecipients" style="display: inline-block; width: 150px; vertical-align: top; padding-top: 6px;">
                {{ __('t_ingame.messages.to') }}:
            </label>
            <div style="display: inline-block; width: 436px;">
                <select id="shareRecipients" name="empfaenger[]" multiple="multiple" style="width: 100%;" data-placeholder="{{ __('t_ingame.messages.share_recipients_placeholder') }}">
                    @foreach ($recipients as $recipientName)
                        <option value="{{ $recipientName }}">{{ $recipientName }}</option>
                    @endforeach
                </select>
            </div>
        </div>

        <div class="clearfix" style="margin-bottom: 12px;">
            <label for="shareCommentText" style="display: inline-block; width: 150px; vertical-align: top; padding-top: 6px;">
                {{ __('t_ingame.messages.share_message_label') }}:
            </label>
            <div style="float: right; width: 436px;">
                <textarea id="shareCommentText" name="text" class="new_msg_textarea" maxlength="2000" style="width: 100%; height: 110px;"></textarea>
            </div>
        </div>

        <div class="new_msg_actions clearfix">
            <input type="button" class="btn_blue fright js_send_msg_share" value="{{ __('t_ingame.messages.send') }}">
        </div>
    </form>

    <script type="text/javascript">
        (function ($) {
            if (typeof $.fn.select2 === 'function') {
                $('#shareRecipients').select2({
                    tags: true,
                    width: '100%',
                    dropdownParent: $('#shareReportOverlay')
                });
            }
            ogame.messages.initShareReportOverlay();
        })(jQuery);
    </script>
</div>
