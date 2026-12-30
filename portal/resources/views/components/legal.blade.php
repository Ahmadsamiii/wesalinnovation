@props(['user', 'title', 'tab', 'about' => null, 'tag' => null])
@push('head')
    <link rel="stylesheet" href="{{ asset('css/contract.css') }}">
@endpush
<x-shell :title="$title" :user="$user" :nav="\App\Support\SideNav::legal($tab)" :label="__('contracts.ui.nav')">
    <div class="page">
        @if ($about || $tag)
            <p class="about"><span>{{ $about }}</span> @if ($tag)<span class="tag">{{ $tag }}</span>@endif</p>
        @endif
        <x-flash />
        {{ $slot }}
    </div>
</x-shell>
