@props(['project', 'user', 'role', 'tab', 'title' => null, 'tag' => null])
@php
    $tabs = $project->contract === null ? ['show'] : ['show', 'contract'];
    $tabs = [...$tabs, 'roadmap', 'deliverables', 'approvals', 'needs', 'files', ...($role === 'viewer' ? [] : ['people'])];
    $title ??= __('projects.tabs.'.$tab);
@endphp
<x-shell :title="$title" :user="$user">
    <div class="with-side">
        <nav class="side" aria-label="{{ __('projects.nav') }}">
            <p>{{ $project->displayName() }}</p>
            <ul>
                @foreach ($tabs as $name)
                    <li><a href="{{ route($name === 'contract' ? 'contract.show' : 'projects.'.$name, $project) }}" @if ($name === $tab) aria-current="page" @endif>{{ __($name === 'contract' ? 'contracts.ui.tab' : 'projects.tabs.'.$name) }}</a></li>
                @endforeach
            </ul>
        </nav>
        <div class="content">
            <section class="hero">
                <h1>{{ $title }}</h1>
                <p>{{ $project->displayName() }} <span class="tag">{{ $tag ?? __('projects.status.'.$project->status) }}</span></p>
            </section>
            <div class="page">
                <x-flash />
                {{ $slot }}
            </div>
        </div>
    </div>
</x-shell>
