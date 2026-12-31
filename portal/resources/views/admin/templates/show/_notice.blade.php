@php($one = 'admin.templates.show._field')
<section class="panel">
    <x-panel-head icon="pen" :title="__('template_editor.text.notice')" :about="__('template_editor.text.about')" />
    @include($one, ['name' => 'title', 'rows' => 2])
    @include('admin.templates.show._vars', ['list' => $variables])
    <div class="crew-grid">
        @include($one, ['name' => 'place'])
        @include($one, ['name' => 'action'])
    </div>
</section>
