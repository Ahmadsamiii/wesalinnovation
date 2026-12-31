{{-- حقل واحد: اسمه وحاله فوقه، وخطؤه وأصله تحته، وهما ما يتغير بعد كل حفظ. ما ليس في هذا القالب لا يظهر. --}}
@isset($fields[$name])
    @php
        $field = $fields[$name];
        $input = $field['scope'].'['.$name.']';
        // في القالب العام لكل متغير حقوله.
        $takes = $isGeneral ? \App\Support\Templates\GeneralTemplate::takes($name) : null;
        $words = in_array($field['type'], ['line', 'text'], true) && (! $isGeneral || $takes !== null);
        $toLatin = in_array($field['type'], ['emails', 'email', 'url', 'phone'], true);
        $way = $toLatin ? 'ltr' : ($ref->variant->locale() === 'ar' ? 'rtl' : 'ltr');
        $rows ??= 0;
        $hint ??= null;
        $by = 'foot-'.$name.($hint ? ' hint-'.$name : '');
        $rich = in_array($name, $ref->channel === \App\Enums\MessageChannel::Whatsapp ? ['text'] : ['lines', 'after'], true);
    @endphp
    <div class="fr" id="field-{{ $name }}" data-field>
        @include('admin.templates.show._top')
        @if ($field['type'] === 'switch')
            <select class="input" id="f-{{ $name }}" name="{{ $input }}" aria-describedby="{{ $by }}">
                <option value="1" @selected($field['value'])>{{ __('template_editor.salam.'.$ref->variant->locale()) }}</option>
                <option value="0" @selected(! $field['value'])>{{ __('template_editor.salam.none') }}</option>
            </select>
        @elseif ($rows)
            <textarea class="input" id="f-{{ $name }}" name="{{ $input }}" rows="{{ $rows }}" dir="{{ $way }}" lang="{{ $ref->variant->locale() }}" aria-describedby="{{ $by }}" @if ($field['error']) aria-invalid="true" @endif data-words @if ($rich) data-rich @endif>{{ $field['value'] }}</textarea>
        @else
            <input class="input" id="f-{{ $name }}" name="{{ $input }}" value="{{ $field['value'] }}" dir="{{ $way }}" @unless ($toLatin) lang="{{ $ref->variant->locale() }}" @endunless aria-describedby="{{ $by }}" @if ($field['error']) aria-invalid="true" @endif @if ($words) data-words="{{ $takes === null ? '' : $variables[$takes] }}" @endif>
        @endif
        @include('admin.templates.show._foot')
        @if ($hint)<p class="was" id="hint-{{ $name }}">{{ $hint }}</p>@endif
    </div>
@endisset
