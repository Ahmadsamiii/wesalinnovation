@php($kind = $isGeneral ? 'general' : ($ref->channel->isConnected() ? $ref->channel->value : 'short'))
@push('head')
    <link rel="stylesheet" href="{{ asset('css/templates-editor.css') }}">
    <script src="{{ asset('js/templates-editor.js') }}" defer></script>
@endpush
<x-templates.frame :user="$user">
    @include('admin.templates.show._head')
    <nav class="swap" aria-label="{{ __('template_editor.view') }}">
        <button type="button" data-swap="edit" aria-pressed="true"><x-icon name="pen" />{{ __('template_editor.edit') }}</button>
        <button type="button" data-swap="see" aria-pressed="false"><x-icon name="eye" />{{ __('template_editor.preview.title') }}</button>
    </nav>
    @include('admin.templates.show._stale')
    <div class="tedit">
        <form class="stack" id="editor" method="post" action="{{ route('templates.draft', $ref->toArray()) }}" autocomplete="off" data-editor data-saving="{{ __('template_editor.saving') }}" data-unsaved="{{ __('template_editor.unsaved') }}" data-failed="{{ __('template_editor.failed') }}" data-back="{{ __('template_editor.back_again') }}">
            @csrf
            <input type="hidden" name="seen[fields]" value="{{ $seen['fields'] }}">
            <input type="hidden" name="seen[options]" value="{{ $seen['options'] }}">
            @include('admin.templates.show._versions')
            @include('admin.templates.show._'.$kind)
            <noscript><button class="button primary"><x-icon name="save" /><span>{{ __('template_editor.save') }}</span></button></noscript>
        </form>
        @include('admin.templates.show._see')
    </div>
    <x-templates.publish :channel="$ref->channel" :pending="$pending" :template="$ref->template" />
    <x-templates.dialog id="ask-restore" :title="__('template_editor.restore.ask')">
        <p>{{ __('template_editor.restore.about') }}</p>
        @if ($ref->channel === \App\Enums\MessageChannel::Mail && ! $about['locked'])<p>{{ __('template_editor.restore.rest') }}</p>@endif
        <x-slot:go><form method="post" action="{{ route('templates.restore', [$ref->channel, $ref->template]) }}">@csrf<button class="button danger"><x-icon name="undo" /><span>{{ __('templates.restore.confirm') }}</span></button></form></x-slot:go>
    </x-templates.dialog>
    <span class="vh" role="status" data-live-status></span>
</x-templates.frame>
