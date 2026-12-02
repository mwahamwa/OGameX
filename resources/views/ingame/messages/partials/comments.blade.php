<br class="clearfloat">
<div class="section_title">
    <div class="c-left"></div>
    <div class="c-right"></div>
    <span class="title_txt">{{ __('t_ingame.messages.comments') }} (<span id="scrollToComments">{{ count($comments) }}</span>)</span>
</div>

<ul class="tab_inner ctn_with_new_msg clearfix">
    <li class="msg">
        <form id="newCommentForm" class="clearfix" action="{{ route('messages.post') }}" method="POST">
            @csrf
            <input type="hidden" name="action" value="108">
            <input type="hidden" name="messageId" value="{{ $messageId }}">
            <div>
                <button type="button" class="btn_blue js_send_comment fright ally_send_button">{{ __('t_ingame.messages.send') }}</button>
                <div class="editor_wrap">
                    <textarea name="text" class="new_msg_textarea" maxlength="2000"></textarea>
                </div>
            </div>
        </form>
    </li>
    @foreach (array_reverse($comments) as $comment)
        <li class="msg">
            <div class="msg_status"></div>
            <div class="msg_head">
                <span class="msg_sender">{{ $comment['author'] ?? '' }}</span>
                <span class="msg_date">{{ $comment['date'] ?? '' }}</span>
            </div>
            <div class="msg_content">{!! nl2br(e((string) ($comment['text'] ?? ''))) !!}</div>
        </li>
    @endforeach
</ul>
<script language="javascript">
    if (typeof ogame !== 'undefined' && ogame.messages && typeof ogame.messages.initCommentForm === 'function') {
        ogame.messages.initCommentForm();
    }
</script>
