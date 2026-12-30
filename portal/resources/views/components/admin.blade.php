@props(['tab', 'user', 'heading' => null, 'about' => null])
@push('head')
    <link rel="stylesheet" href="{{ asset('css/admin.css') }}">
@endpush
<x-shell :title="$heading ?? __('admin.tabs.'.$tab)" :user="$user" :nav="\App\Support\SideNav::admin($user, $tab)" :label="__('admin.nav')">
    <div class="page">
        @if ($about)
            <p class="about"><span>{{ $about }}</span></p>
        @endif
        @if (session('error'))
            <p class="alert alert-error" role="alert"><x-icon name="warn" /><span>{{ session('error') }}</span></p>
        @endif
        {{-- صفحة الدعوة تعرض الخطأ تحت حقله. --}}
        @if ($errors->any() && ! request()->routeIs('admin.invite'))
            <p class="alert alert-error" role="alert"><x-icon name="warn" /><span>{{ $errors->first() }}</span></p>
        @endif
        {{ $slot }}
    </div>
</x-shell>
