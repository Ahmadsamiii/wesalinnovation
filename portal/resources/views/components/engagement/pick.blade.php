{{-- اختيار من بديلين أو أكثر: زر مقسوم. $options المفتاح ونصه. --}}
@props(['field', 'label', 'options', 'value', 'hint' => null])
<fieldset {{ $attributes->class(['pick']) }} id="f-{{ $field }}">
    <legend>{{ $label }}</legend>
    <div class="seg">
        @foreach ($options as $key => $text)
            <label><input type="radio" name="{{ $field }}" value="{{ $key }}" @checked($value === $key)>{{ $text }}</label>
        @endforeach
    </div>
    @error($field)
        <small class="alert alert-error"><x-icon name="warn" /><span>{{ $message }}</span></small>
    @else
        @if ($hint)<small class="muted small">{{ $hint }}</small>@endif
    @enderror
</fieldset>
