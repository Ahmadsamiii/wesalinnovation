<a href="{{ route('notices.open', $notice->id) }}">
    <span class="nt-icon"><x-icon :name="['contract' => 'system-legal', 'meeting' => 'cal', 'duty' => 'list', 'support' => 'chat', 'photo' => 'user'][$notice->kind] ?? 'system-projects'" /></span>
    <span class="nt-text">
        <strong>@if ($notice->isUnread())<span class="vh">{{ __('notices.mark') }} </span>@endif{{ $notice->text('title') }}</strong>
        <span class="muted"><bdi>{{ $notice->place ? $notice->text('place') : __('notices.kind.'.$notice->kind) }}</bdi><span class="nt-time"><time datetime="{{ $notice->day()->toIso8601String() }}">{{ $notice->stamp($grouped) }}</time></span></span>
        @if ($grouped)<span class="nt-go">{{ $notice->text('action') }}</span>@endif
    </span>
</a>
