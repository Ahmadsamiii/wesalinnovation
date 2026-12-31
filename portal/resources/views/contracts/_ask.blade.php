{{-- فعل ثانوي يحتاج ملاحظة: رابط هادئ يفتح نموذجًا صغيرًا. $field اسم الملاحظة، و$seen ما رآه المستخدم. --}}
@php($field ??= 'note')
<details class="ask {{ $class ?? '' }}" @error($field) open @enderror>
    <summary class="{{ $look ?? 'lk' }}"><x-icon :name="$icon" /><span>{{ $label }}</span></summary>
    <form method="post" action="{{ $action }}">
        @csrf
        @foreach ($seen ?? ['step' => $contract->step] as $name => $value)
            <input type="hidden" name="{{ $name }}" value="{{ $value }}">
        @endforeach
        @isset($about)<p class="muted small">{{ $about }}</p>@endisset
        <label class="field">{{ $noteLabel }}
            <textarea class="input area" name="{{ $field }}" rows="3" maxlength="2000" required>{{ old($field) }}</textarea>
        </label>
        <button class="button secondary"><x-icon name="send" /><span>{{ $send }}</span></button>
    </form>
</details>
