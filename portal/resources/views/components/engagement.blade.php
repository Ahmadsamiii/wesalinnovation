{{-- إطار صفحات عقد الخدمات: لمدير المشروع قائمة مشروعه، ولمقدم الخدمة قائمته، ولغيرهما قائمة الشؤون القانونية. --}}
@props(['engagement', 'project', 'user', 'internal', 'role', 'title', 'tag'])
@if (! $internal)
    @push('head')
        <link rel="stylesheet" href="{{ asset('css/contract.css') }}">
    @endpush
    <x-shell :title="$title" :user="$user" :nav="\App\Support\SideNav::home($user, 'engagement-'.$engagement->id)">
        <div class="page">
            <p class="about"><span>{{ $project->displayName() }}</span> <span class="tag">{{ $tag }}</span></p>
            <x-flash />
            {{ $slot }}
        </div>
    </x-shell>
@elseif ($role !== null)
    @push('head')
        <link rel="stylesheet" href="{{ asset('css/contract.css') }}">
    @endpush
    <x-project :project="$project" :user="$user" :role="$role" tab="team" :title="$title" :tag="$tag">{{ $slot }}</x-project>
@else
    <x-legal :user="$user" :title="$title" :about="$project->displayName()" :tag="$tag" tab="engagements">{{ $slot }}</x-legal>
@endif
