@props(['user'])
<div class="who">
    <span class="avatar" aria-hidden="true">{{ mb_substr($user->displayName(), 0, 1) }}</span>
    <div>
        <strong>{{ $user->displayName() }}</strong>
        @if ($user->displayTitle())
            <span class="muted">{{ $user->displayTitle() }}</span>
        @endif
    </div>
</div>
