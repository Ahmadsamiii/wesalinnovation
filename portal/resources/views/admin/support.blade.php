@push('head')
    <link rel="stylesheet" href="{{ asset('css/account.css') }}">
@endpush
@php
    $filters = ['open' => $counts['open'] ?? 0, 'answered' => $counts['answered'] ?? 0, 'closed' => $counts['closed'] ?? 0, 'all' => null];
    $current = $status?->value ?? 'all';
@endphp
<x-admin tab="support" :user="$user" :about="__('admin.support.about')">
    <nav class="nt-tabs acc-filter" aria-label="{{ __('admin.support.filter') }}">
        @foreach ($filters as $key => $total)
            <a href="{{ route('admin.support', ['status' => $key]) }}" @if ($current === $key) aria-current="page" @endif>{{ __('admin.support.'.$key) }}@if ($total) <span class="nt-count">{{ $total }}</span>@endif</a>
        @endforeach
    </nav>
    @include('support._track')
    <section class="panel" aria-label="{{ __('admin.tabs.support') }}">
        @forelse ($tickets as $ticket)
            @if ($loop->first)<ul class="acc-tickets wide">@endif
            <li><a href="{{ route('support.show', $ticket) }}">
                <span class="acc-ico small"><x-icon :name="$ticket->category->icon()" /></span>
                <span class="acc-t"><strong><bdi>{{ $ticket->title() }}</bdi></strong><small><bdi>{{ $ticket->user->displayName() }}</bdi> · {{ $ticket->reference() }} · {{ __('support.category.'.$ticket->category->value.'.name') }} · @include('admin._time', ['date' => $ticket->updated_at->timezone('Asia/Riyadh')])</small></span>
                @include('support._status')
            </a></li>
            @if ($loop->last)</ul>@endif
        @empty
            <p class="muted">{{ __('admin.support.empty') }}</p>
        @endforelse
        @include('admin._pages', ['pages' => $tickets])
    </section>
</x-admin>
