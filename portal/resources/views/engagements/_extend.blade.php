{{-- تأجيل نهاية عقد التنفيذ بسبب مكتوب. --}}
<details class="ask" @error('ends_on') open @enderror>
    <summary class="lk"><x-icon name="cal" /><span>{{ __('engagements.show.extend') }}</span></summary>
    <form method="post" action="{{ route('engagements.extend', $engagement) }}">
        @csrf
        <p class="muted small">{{ __('engagements.show.extend_about') }}</p>
        <label class="field">{{ __('engagements.show.extend_date') }}
            <input class="input" type="date" name="ends_on" required min="{{ $engagement->ends_on->addDay()->toDateString() }}" value="{{ old('ends_on') }}">
        </label>
        <label class="field">{{ __('engagements.show.extend_reason') }}
            <textarea class="input area" name="reason" rows="3" maxlength="2000" required>{{ old('reason') }}</textarea>
        </label>
        <button class="button secondary"><x-icon name="save" /><span>{{ __('engagements.show.extend_send') }}</span></button>
    </form>
</details>
