@push('head')
    <link rel="stylesheet" href="{{ asset('css/admin.css') }}">
    <link rel="stylesheet" href="{{ asset('css/account.css') }}">
@endpush
<x-shell :title="__('support.title')" :user="$user" :nav="App\Support\SideNav::home($user, 'account')">
    <div class="page acc">
        <div class="bar">
            <p class="about"><span>{{ __('support.about') }}</span></p>
            <a class="button primary" href="{{ route('support.create') }}"><x-icon name="plus" /><span>{{ __('support.new') }}</span></a>
        </div>
        @include('support._track')
        <ul class="acc-tiles">
            @foreach (['open', 'answered', 'closed'] as $key)
                <li class="tile-{{ $key }}"><strong class="num">{{ $counts[$key] }}</strong><span>{{ __('support.summary.'.$key) }}</span></li>
            @endforeach
        </ul>
        <section class="panel" aria-label="{{ __('account.tickets.title') }}">
            @forelse ($tickets as $ticket)
                @if ($loop->first)<ul class="acc-tickets wide">@endif
                <li><a href="{{ route('support.show', $ticket) }}">
                    <span class="acc-ico small"><x-icon :name="$ticket->category->icon()" /></span>
                    <span class="acc-t"><strong><bdi>{{ $ticket->title() }}</bdi></strong><small>{{ $ticket->reference() }} · {{ __('support.category.'.$ticket->category->value.'.name') }} · @include('admin._time', ['date' => $ticket->updated_at->timezone('Asia/Riyadh')])</small></span>
                    @include('support._status')
                </a></li>
                @if ($loop->last)</ul>@endif
            @empty
                <div class="acc-empty">
                    <span class="acc-ico big"><x-icon name="chat" /></span>
                    <h2>{{ __('support.none') }}</h2>
                    <p class="muted">{{ __('support.none_about') }}</p>
                </div>
            @endforelse
            @include('admin._pages', ['pages' => $tickets])
        </section>
    </div>
</x-shell>
