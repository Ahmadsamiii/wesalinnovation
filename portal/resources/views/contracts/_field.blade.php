{{-- حقل واحد: $name و$label، ومعه $value و$hint عند الحاجة. $half: نصف السطر على الجوال. --}}
<label class="field{{ ($half ?? false) ? ' half' : '' }}">{{ $label }}
    <input class="input" name="{{ $name }}" value="{{ old($name, $value ?? null) }}" type="{{ $type ?? 'text' }}"
           maxlength="{{ $max ?? 255 }}" @if (! empty($ltr)) dir="ltr" @endif
           @isset($autocomplete) autocomplete="{{ $autocomplete }}" @endisset
           @isset($mode) inputmode="{{ $mode }}" @endisset
           @isset($placeholder) placeholder="{{ $placeholder }}" @endisset
           @if ($required ?? true) required @endif
           @error($name) aria-invalid="true" @enderror aria-describedby="{{ $name }}-help">
    <span id="{{ $name }}-help">
        @error($name)
            <small class="alert alert-error"><x-icon name="warn" /><span>{{ $message }}</span></small>
        @else
            @isset($hint)<small class="muted small">{{ $hint }}</small>@endisset
        @enderror
    </span>
</label>
