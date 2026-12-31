@php($one = 'admin.templates.show._field')
<section class="panel">
    <x-panel-head icon="pen" :title="__('template_editor.text.message')" :about="__('template_editor.text.about')" />
    @include($one, ['name' => 'subject'])
    @include($one, ['name' => 'lines', 'rows' => 4, 'hint' => __('template_editor.lines')])
    @include('admin.templates.show._vars', ['list' => $variables, 'bold' => true])
    @include($one, ['name' => 'after', 'rows' => 3])
</section>
@includeWhen(isset($fields['facts']), 'admin.templates.show._facts')
<section class="panel">
    <x-panel-head icon="enter" :title="__('template_editor.'.(isset($fields['action']) ? 'button_note' : 'note_only'))" />
    @isset($fields['action'])
        <div @class(['crew-grid', 'one-col' => ! isset($fields['hint'])])>
            @include($one, ['name' => 'action'])
            @include($one, ['name' => 'hint'])
        </div>
    @endisset
    @include($one, ['name' => 'note', 'hint' => __('template_editor.optional')])
</section>
<section class="panel">
    <x-panel-head icon="mail" :title="__('template_editor.options.title')" />
    <div class="crew-grid">
        <div class="fr"><div class="fr-top"><span>{{ __('template_editor.options.when') }}</span></div><p class="told">{{ $about['when'] }}</p></div>
        <div class="fr"><div class="fr-top"><span>{{ __('template_editor.options.to') }}</span></div><p class="told">{{ $about['recipient'] }}</p></div>
    </div>
    @if (isset($fields['cc']))
        <div class="crew-grid">
            @include($one, ['name' => 'cc', 'hint' => $copies === '' ? null : __('template_editor.options.copies', ['emails' => $copies])])
            @include($one, ['name' => 'bcc'])
        </div>
    @else
        <p class="was">{{ __('template_editor.options.alone') }}</p>
    @endif
    <p class="was">{{ __('template_editor.options.general') }} <a class="link-in" href="{{ route('templates.general', $ref->variant) }}">{{ __('template_editor.options.open_general') }}</a></p>
</section>
