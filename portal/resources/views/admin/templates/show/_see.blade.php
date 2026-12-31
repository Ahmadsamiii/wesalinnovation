@php($channel = $ref->channel)
<section class="panel see">
    @if ($channel === \App\Enums\MessageChannel::Mail)
        <x-panel-head icon="eye" :title="__('template_editor.preview.title')" :about="__('template_editor.preview.about')">
            <div class="sizes" role="group" aria-label="{{ __('template_editor.preview.size') }}" data-sizes hidden>
                <button type="button" data-size="phone" aria-pressed="true">{{ __('template_editor.preview.phone') }}</button>
                <button type="button" data-size="desk" aria-pressed="false">{{ __('template_editor.preview.desk') }}</button>
            </div>
        </x-panel-head>
        <div class="mailbox">
            @include('admin.templates.show._mailhead')
            <div class="mailview"><iframe title="{{ __('template_editor.preview.frame') }}" src="{{ route('templates.preview', $ref->toArray()) }}" sandbox="allow-same-origin" data-mail></iframe></div>
        </div>
    @else
        <x-panel-head icon="eye" :title="__('template_editor.preview.title')" :about="__('template_editor.preview.'.($channel === \App\Enums\MessageChannel::Notice ? 'notice' : 'about'))" />
        @include('admin.templates.show.'.($channel === \App\Enums\MessageChannel::Notice ? '_bell' : '_screen'))
    @endif
</section>
