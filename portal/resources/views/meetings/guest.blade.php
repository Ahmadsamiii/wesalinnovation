{{-- من يحضر مع صاحب الحجز: شخص واحد، في بطاقة مستقلة تحت التأكيد، مغلقة حتى يضغط «دعوة شخص». حقولها تتبع نموذج التأكيد بسمة form فتُرسل معه. --}}
@php($opened = filled(old('guests.0.name')) || filled(old('guests.0.email')) || $errors->has('guests.0.name') || $errors->has('guests.0.email'))
<section class="panel mt-guests" aria-labelledby="guests-title">
    <h2 id="guests-title">{{ __('meetings.guests.title') }}</h2>
    <p class="muted">{{ __('meetings.guests.about') }}</p>
    <details class="mt-guest-add" @if ($opened) open @endif>
        <summary class="button secondary"><x-icon name="plus" /><span>{{ __('meetings.guests.add') }}</span></summary>
        <div class="mt-guest">
            @foreach (['name' => 'text', 'email' => 'email'] as $field => $type)
                @php($key = 'guests.0.'.$field)
                <div class="field">
                    <label for="guest-{{ $field }}">{{ __('meetings.guests.'.$field) }}</label>
                    <input class="input" id="guest-{{ $field }}" form="booking-form" name="guests[0][{{ $field }}]" type="{{ $type }}" autocomplete="off" maxlength="{{ $field === 'email' ? 255 : 60 }}" value="{{ old($key) }}"
                        @if ($field === 'email') dir="ltr" @endif @error($key) aria-invalid="true" aria-describedby="guest-{{ $field }}-error" @enderror>
                    <x-error :field="$key" :id="'guest-'.$field.'-error'" />
                </div>
            @endforeach
        </div>
        <p class="muted">{{ __('meetings.guests.after') }}</p>
    </details>
</section>
