@props(['project', 'user', 'role', 'tab', 'title' => null, 'tag' => null])
<x-shell :title="$title ?? __('projects.tabs.'.$tab)" :user="$user" :nav="\App\Support\SideNav::project($project, $role, $tab)" :label="__('projects.nav')">
    <div class="page">
        <p class="about"><span>{{ $project->displayName() }}</span> <span class="tag">{{ $tag ?? __('projects.status.'.$project->status) }}</span></p>
        <x-flash />
        {{ $slot }}
    </div>
</x-shell>
