{{-- فعل ثانوي يحتاج ملاحظة: رابط هادئ يفتح نموذجًا صغيرًا. --}}
<details class="ask {{ $class ?? '' }}" @error('note') open @enderror>
    <summary class="{{ $look ?? 'lk' }}"><x-icon :name="$icon" /><span>{{ $label }}</span></summary>
    <form method="post" action="{{ $action }}">
        @csrf
        <input type="hidden" name="step" value="{{ $contract->step }}">
        @isset($about)<p class="muted small">{{ $about }}</p>@endisset
        <label class="field">{{ $noteLabel }}
            <textarea class="input area" name="note" rows="3" maxlength="2000" required>{{ old('note') }}</textarea>
        </label>
        <button class="button secondary"><x-icon name="send" /><span>{{ $send }}</span></button>
    </form>
</details>
