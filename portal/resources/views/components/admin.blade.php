@props(['tab', 'user', 'heading' => null, 'about' => null])
@php($tabs = \App\Support\Access::isAdmin($user) ? ['users', 'roles', 'log'] : ['invite'])
@php($heading ??= __('admin.tabs.'.$tab))
<x-shell :title="$heading" :user="$user">
    <link rel="stylesheet" href="{{ asset('css/admin.css') }}">
    <div class="with-side">
        <nav class="side" aria-label="{{ __('admin.nav') }}">
            <p>{{ __('admin.title') }}</p>
            <ul>
                @foreach ($tabs as $name)
                    <li><a href="{{ route('admin.'.$name) }}" @if ($name === $tab) aria-current="page" @endif>{{ __('admin.tabs.'.$name) }}</a></li>
                @endforeach
            </ul>
        </nav>
        <div class="content">
            <section class="hero">
                <h1><bdi>{{ $heading }}</bdi></h1>
                @if ($about)
                    <p>{{ $about }}</p>
                @endif
            </section>
            <div class="page">
                @if (session('notice'))
                    <p class="alert alert-success" role="status"><x-icon name="check" /><span>{{ session('notice') }}</span></p>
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
        </div>
    </div>
</x-shell>
