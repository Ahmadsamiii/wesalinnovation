@props(['user', 'title', 'tab', 'about' => null, 'tag' => null])
@php
    $tabs = [
        'requests' => route('contracts.index', ['tab' => 'requests']),
        'all' => route('contracts.index', ['tab' => 'all']),
        'templates' => route('contracts.templates'),
    ];
@endphp
@push('head')
    <link rel="stylesheet" href="{{ asset('css/contract.css') }}">
@endpush
<x-shell :title="$title" :user="$user">
    <div class="with-side">
        <nav class="side" aria-label="{{ __('contracts.ui.nav') }}">
            <p>{{ __('contracts.ui.system') }}</p>
            <ul>
                @foreach ($tabs as $name => $url)
                    <li><a href="{{ $url }}" @if ($name === $tab) aria-current="page" @endif>{{ __('contracts.ui.nav_'.$name) }}</a></li>
                @endforeach
            </ul>
        </nav>
        <div class="content">
            <section class="hero">
                <h1>{{ $title }}</h1>
                <p>{{ $about }} @if ($tag)<span class="tag">{{ $tag }}</span>@endif</p>
            </section>
            <div class="page">
                <x-flash />
                {{ $slot }}
            </div>
        </div>
    </div>
</x-shell>
