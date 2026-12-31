@php
    $one = 'admin.templates.show._field';
    $isWhatsapp = $ref->channel === \App\Enums\MessageChannel::Whatsapp;
@endphp
<section class="panel">
    <x-panel-head icon="pen" :title="__('template_editor.text.message')" :about="__('template_editor.text.about')" />
    @include($one, ['name' => 'heading'])
    @include($one, ['name' => 'text', 'rows' => 4, 'hint' => $isWhatsapp ? __('template_editor.bold_about') : null])
    @include('admin.templates.show._vars', ['list' => $variables, 'bold' => $isWhatsapp])
    @if ($isWhatsapp)
        <div class="crew-grid">
            @include($one, ['name' => 'foot'])
            @include($one, ['name' => 'action'])
        </div>
    @endif
</section>
