<x-shell :title="__('notices.title')" :user="$user">
    <section class="hero">
        <h1>{{ __('notices.title') }}</h1>
        <p>{{ $count ? __('notices.unread', ['count' => $count]) : __($notices->isEmpty() ? 'notices.about' : 'notices.none_unread') }}</p>
    </section>
    <div class="page">
        <div class="nt-bar">
            <nav class="nt-tabs" aria-label="{{ __('notices.show') }}">
                <a href="{{ route('notices.index') }}" @if (! $only) aria-current="page" @endif>{{ __('notices.show_all') }}</a>
                <a href="{{ route('notices.index', ['show' => 'unread']) }}" @if ($only) aria-current="page" @endif>{{ __('notices.show_unread') }}@if ($count) <span class="nt-count">{{ $count }}</span>@endif</a>
            </nav>
            @includeWhen($count, 'notices._read-all', ['until' => $latest, 'back' => request()->getRequestUri()])
        </div>
        @forelse ($notices->getCollection()->groupBy(fn ($notice) => $notice->period()) as $period => $group)
            <section class="panel" aria-labelledby="period-{{ $period }}">
                <h2 id="period-{{ $period }}">{{ __('notices.period.'.$period) }}</h2>
                <ul class="nts">
                    @foreach ($group as $notice)
                        <li @class(['nt', 'new' => $notice->isUnread()])>
                            @include('notices._item', ['grouped' => true])
                            @if ($notice->isUnread())
                                <form method="post" action="{{ route('notices.read', $notice->id) }}">@csrf<input type="hidden" name="back" value="{{ request()->getRequestUri() }}"><button class="nt-link" title="{{ __('notices.read') }}"><x-icon name="check" /><span class="nt-label">{{ __('notices.read') }}</span><span class="vh">: {{ $notice->text('title') }}</span></button></form>
                            @endif
                        </li>
                    @endforeach
                </ul>
            </section>
        @empty
            <section class="panel nt-none">
                <span class="system-icon"><x-icon name="bell" /></span>
                <p>{{ __($only ? 'notices.empty_unread' : 'notices.empty') }}</p>
            </section>
        @endforelse
        @include('admin._pages', ['pages' => $notices])
        @if ($notices->isNotEmpty())
            <p class="muted nt-kept">{{ __('notices.kept', ['days' => config('portal.notice_days')]) }}</p>
        @endif
    </div>
</x-shell>
