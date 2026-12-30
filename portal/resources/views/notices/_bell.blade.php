@php
    $unread = \App\Support\Notices\Notices::unread($user);
    $latest = \App\Support\Notices\Notices::latest($user);
@endphp
<summary class="tool" aria-label="{{ $unread ? __('notices.bell', ['count' => $unread]) : __('notices.bell_none') }}">
    <x-icon name="bell" />
    @if ($unread)
        <span class="count" aria-hidden="true">{{ $unread > 99 ? '99+' : $unread }}</span>
    @endif
</summary>
<div class="bell-menu" data-unread="{{ $unread }}">
    <div class="bell-head">
        <strong>{{ __('notices.title') }}</strong>
        @includeWhen($unread, 'notices._read-all', ['until' => $latest->first()?->id, 'back' => $back])
    </div>
    @if ($latest->isEmpty())
        <p class="muted">{{ __('notices.empty') }}</p>
    @else
        <ul class="nts">
            @foreach ($latest as $notice)
                <li @class(['nt', 'new' => $notice->isUnread()])>@include('notices._item', ['grouped' => false])</li>
            @endforeach
        </ul>
    @endif
    <a class="bell-all" href="{{ route('notices.index') }}"><x-icon name="list" /><span>{{ __('notices.see_all') }}</span></a>
</div>
