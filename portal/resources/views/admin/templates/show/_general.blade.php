@php
    $one = 'admin.templates.show._field';
    $grid = ['crew-grid', 'one-col' => app()->getLocale() === 'en'];
@endphp
<section class="panel">
    <x-panel-head icon="user" :title="__('template_editor.general.greeting')" />
    @include($one, ['name' => 'salam', 'hint' => __('template_editor.salam.about')])
    <div @class($grid)>
        @foreach (['morning', 'afternoon', 'evening', 'formal'] as $name)
            @include($one, ['name' => $name])
        @endforeach
    </div>
    @include('admin.templates.show._vars', ['list' => [$variables['name']]])
    @php($field = $fields['honorific'])
    <div class="fr" id="field-honorific" data-field>
        <input type="hidden" name="fields[honorific]" value="0">
        <label class="tick"><input type="checkbox" role="switch" id="f-honorific" name="fields[honorific]" value="1" @checked($field['value'])><i></i>{{ $field['label'] }}</label>
        @include('admin.templates.show._foot', ['name' => 'honorific'])
    </div>
</section>
<section class="panel">
    <x-panel-head icon="enter" :title="__('template_editor.general.around')" />
    <div @class(array_merge($grid, ['one-col' => app()->getLocale() === 'en' || ! isset($fields['press_x'])]))>
        @include($one, ['name' => 'press'])
        @include($one, ['name' => 'press_x'])
    </div>
    @include($one, ['name' => 'link_hint'])
</section>
<section class="panel">
    <x-panel-head icon="note" :title="__('template_editor.general.closing')" />
    @include($one, ['name' => 'signoff'])
    @include($one, ['name' => 'signer'])
    @include($one, ['name' => 'rights'])
    @include('admin.templates.show._vars', ['list' => [$variables['year']]])
</section>
<section class="panel">
    <x-panel-head icon="phone" :title="__('template_editor.general.contacts')" :about="__('template_editor.general.every')" />
    <div class="crew-grid links">
        @foreach (array_keys($fields) as $name)
            @includeWhen(str_starts_with($name, 'link_') && $name !== 'link_hint', $one, ['name' => $name])
        @endforeach
    </div>
</section>
<section class="panel">
    <x-panel-head icon="mail" :title="__('template_editor.general.sender')" />
    @include($one, ['name' => 'sender'])
    @include($one, ['name' => 'copy', 'hint' => __('template_editor.general.no_copy')])
</section>
