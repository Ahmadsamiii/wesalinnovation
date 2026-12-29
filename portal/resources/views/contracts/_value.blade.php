{{-- قيمة من بيانات الجهة يكتبها من يصوغ العقد بلغته: $key و$label و$value و$written. --}}
<label class="field">{{ $label }}
    <input class="input" name="values[{{ $key }}]" value="{{ old('values.'.$key, $value) }}" maxlength="500" required lang="{{ $written['lang'] }}" dir="{{ $written['dir'] }}"
           @error('values.'.$key) aria-invalid="true" aria-describedby="value-{{ $key }}-help" @enderror>
    @error('values.'.$key)
        <small class="alert alert-error" id="value-{{ $key }}-help"><x-icon name="warn" /><span>{{ $message }}</span></small>
    @enderror
</label>
