@php
    $field = $fields['facts'];
    $name = 'facts';
    $shown = array_column($field['value'], 'key');
@endphp
<section class="panel">
    <x-panel-head icon="list" :title="$field['label']" />
    <div class="fr" id="field-facts" data-field>
        @include('admin.templates.show._top')
        {{-- يصل ولو حُذفت البيانات كلها. --}}
        <input type="hidden" name="fields[facts][none]" value="1">
        <ul class="rowsf" data-facts>
            @foreach ($field['value'] as $row => $fact)
                @include('admin.templates.show._fact', ['row' => $row, 'fact' => $fact, 'word' => $variables[$fact['key']] ?? $fact['key']])
            @endforeach
        </ul>
        @include('admin.templates.show._foot')
    </div>
    <button type="button" class="lk back-lk" data-more-facts aria-expanded="false" aria-controls="more-facts" hidden><x-icon name="plus" /><span>{{ __('template_editor.facts.add') }}</span></button>
    <div class="vars" id="more-facts" hidden>
        @foreach ($variables as $key => $word)
            <button type="button" data-fact="{{ $key }}" data-word="{{ $word }}" lang="{{ $ref->variant->locale() }}" @if (in_array($key, $shown, true)) hidden @endif>{{ $word }}</button>
        @endforeach
    </div>
    <template data-fact-row>@include('admin.templates.show._fact', ['row' => 'ROW', 'fact' => ['key' => '', 'label' => ''], 'word' => ''])</template>
</section>
