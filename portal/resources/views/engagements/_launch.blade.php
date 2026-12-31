{{-- تاريخ الإطلاق الفعلي لعقد يشمل التشغيل والدعم. --}}
<details class="ask" @error('launched_on') open @enderror>
    <summary class="lk"><x-icon name="flag" /><span>{{ __('engagements.show.launch') }}</span></summary>
    <form method="post" action="{{ route('engagements.launch', $engagement) }}">
        @csrf
        <p class="muted small">{{ __('engagements.show.launch_about') }}</p>
        <label class="field">{{ __('engagements.show.launch_date') }}
            <input class="input" type="date" name="launched_on" required min="{{ $engagement->starts_on->toDateString() }}" max="{{ now('Asia/Riyadh')->toDateString() }}"
                   value="{{ old('launched_on', $engagement->launched_on?->toDateString()) }}">
        </label>
        <button class="button secondary"><x-icon name="save" /><span>{{ __('engagements.show.launch_send') }}</span></button>
    </form>
</details>
