<div class="left-bar">
    @if(Auth::check())
        <chats :user_partner="{{ json_encode($user_partner) }}"></chats>
    @endif
</div>
