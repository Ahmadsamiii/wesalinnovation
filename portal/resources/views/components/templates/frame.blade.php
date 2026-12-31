{{-- إطار صفحات «قوالب الرسائل» كلها: القائمة الجانبية، والأنماط، ورسائل الخطأ. --}}
@props(['user', 'title' => null])
@push('head')
    <link rel="stylesheet" href="{{ asset('css/contract.css') }}">
    <link rel="stylesheet" href="{{ asset('css/templates.css') }}">
    <script src="{{ asset('js/templates.js') }}" defer></script>
@endpush
<x-shell :title="$title ?? __('admin.tabs.templates')" :user="$user" :nav="\App\Support\SideNav::admin($user, 'templates')" :label="__('admin.nav')">
    <div class="page">
        <x-flash />
        {{ $slot }}
    </div>
</x-shell>
