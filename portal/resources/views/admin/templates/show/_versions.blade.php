@php
    $changed = array_filter($variants);
    $url = fn (string $name): string => \App\Support\Templates\EditorPage::url($ref->with(\App\Enums\MessageVariant::from($name)));
@endphp
<div class="ver-box" data-part="versions">
    <nav class="ver" aria-label="{{ __('template_editor.versions.label') }}">
        @foreach ($variants as $name => $state)
            <a href="{{ $url($name) }}" @if ($name === $ref->variant->value) aria-current="page" @endif>{{ __('message_templates.variants.'.$name) }}@if ($state)<i aria-hidden="true"></i><span class="vh">{{ __('template_editor.versions.'.$state) }}</span>@endif</a>
        @endforeach
    </nav>
    @if ($changed)
        <p class="ver-note">
            <span>{{ trans_choice('template_editor.versions.changed', count($changed)) }}</span>
            @if (isset($changed[$ref->variant->value]))
                <button class="lk" name="copy" value="1"><x-icon name="copy" /><span>{{ __('template_editor.versions.copy', ['variant' => __('message_templates.variants.'.$ref->variant->other()->value)]) }}</span></button>
            @endif
        </p>
    @endif
</div>
