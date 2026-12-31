{{-- المتغيرات وزر الخط الغامق تُدرج في مكان المؤشر. بلا سكربت تُكتب باليد كما في النص. --}}
<div class="vars" data-vars hidden>
    <span class="muted">{{ __('template_editor.add_variable') }}</span>
    @foreach (array_unique($list) as $word)
        <button type="button" data-word="{{ $word }}" lang="{{ $ref->variant->locale() }}">{{ $word }}</button>
    @endforeach
    @if ($bold ?? false)<button type="button" data-bold title="{{ __('template_editor.bold_about') }}"><b>{{ __('template_editor.bold') }}</b></button>@endif
</div>
