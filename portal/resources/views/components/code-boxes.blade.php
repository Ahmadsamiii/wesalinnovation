<fieldset class="six" dir="ltr">
    <legend class="vh">{{ __('portal.two_factor.code_label') }}. {{ __('portal.two_factor.auto') }}</legend>
    @for ($i = 0; $i < 6; $i++)
        <input class="input" name="digits[]" type="text" inputmode="numeric" maxlength="14"
               autocomplete="{{ $i === 0 ? 'one-time-code' : 'off' }}"
               aria-label="{{ __('portal.two_factor.digit', ['number' => $i + 1]) }}"
               @error('code') aria-invalid="true" aria-describedby="code-error" @enderror
               @if ($i === 0) autofocus @endif>
    @endfor
</fieldset>
<x-error field="code" id="code-error" />
