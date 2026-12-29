{{-- إطار صفحات العقد: قائمة المشروع لمن له دور فيه، وقائمة الشؤون القانونية لغيره. --}}
@props(['project', 'contract', 'user', 'role', 'title', 'tag' => null])
@if ($role !== null)
    @push('head')
        <link rel="stylesheet" href="{{ asset('css/contract.css') }}">
    @endpush
    <x-project :project="$project" :user="$user" :role="$role" tab="contract" :title="$title" :tag="$tag">{{ $slot }}</x-project>
@else
    <x-legal :user="$user" :title="$title" :about="$project->displayName()" :tag="$tag"
             :tab="in_array($contract->step, ['details', 'request', 'drafting'], true) ? 'requests' : 'all'">{{ $slot }}</x-legal>
@endif
