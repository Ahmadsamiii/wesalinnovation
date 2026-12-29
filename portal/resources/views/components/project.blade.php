@props(['project', 'user', 'role', 'tab'])
@php($tabs = ['show', 'roadmap', 'deliverables', 'approvals', 'needs', 'files'])
@php($tabs = $role === 'viewer' ? $tabs : [...$tabs, 'people'])
<x-shell :title="__('projects.tabs.'.$tab)" :user="$user">
    <div class="with-side">
        <nav class="side" aria-label="{{ __('projects.nav') }}">
            <p>{{ $project->displayName() }}</p>
            <ul>
                @foreach ($tabs as $name)
                    <li><a href="{{ route('projects.'.$name, $project) }}" @if ($name === $tab) aria-current="page" @endif>{{ __('projects.tabs.'.$name) }}</a></li>
                @endforeach
            </ul>
        </nav>
        <div class="content">
            <section class="hero">
                <h1>{{ __('projects.tabs.'.$tab) }}</h1>
                <p>{{ $project->displayName() }} <span class="tag">{{ __('projects.status.'.$project->status) }}</span></p>
            </section>
            <div class="page">
                @if (session('notice'))
                    <p class="alert alert-success" role="status">{{ session('notice') }}</p>
                @endif
                @if (session('error'))
                    <p class="alert alert-error" role="alert">{{ session('error') }}</p>
                @endif
                @if ($errors->any())
                    <p class="alert alert-error" role="alert">{{ $errors->first() }}</p>
                @endif
                {{ $slot }}
            </div>
        </div>
    </div>
</x-shell>
