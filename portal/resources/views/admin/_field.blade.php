{{-- حقل نص: $name و$label و$value، ومعها $type و$ltr و$required و$hint عند الحاجة. --}}
<div class="field">
    <label for="{{ $name }}">{{ $label }}</label>
    <input class="input" id="{{ $name }}" name="{{ $name }}" type="{{ $type ?? 'text' }}" maxlength="{{ $max ?? 100 }}" value="{{ is_string(old($name, $value)) ? old($name, $value) : '' }}"
        @if ($ltr ?? false) dir="ltr" @endif @required($required ?? false)
        @error($name) aria-invalid="true" @enderror aria-describedby="{{ $name }}-hint {{ $name }}-error">
    @isset($hint)
        <small class="muted" id="{{ $name }}-hint">{{ $hint }}</small>
    @endisset
    <x-error :field="$name" :id="$name.'-error'" />
</div>
