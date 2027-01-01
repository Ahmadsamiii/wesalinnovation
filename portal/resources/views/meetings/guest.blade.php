{{-- دعوة أشخاص من فريق صاحب الحجز: بطاقة مستقلة تحت التأكيد. «دعوة شخص» تفتح الخانات، و«إضافة» تضعه في القائمة، ثم يظهر «دعوة شخص آخر». بلا جافاسكربت تبقى الخانات تُرسل مع النموذج بسمة form. --}}
@php
    $max = App\Support\Meetings\Booking::GUESTS;
    $rows = collect((array) old('guests'))->filter(fn ($row, $i): bool => is_array($row) && is_int($i) && $i < $max && (filled($row['name'] ?? null) || filled($row['email'] ?? null)))->all();
    $free = collect(range(0, $max - 1))->first(fn (int $i): bool => ! isset($rows[$i]));
    $fail = fn (int $i): bool => $errors->has("guests.$i.name") || $errors->has("guests.$i.email");
@endphp
<section class="panel mt-guests" aria-labelledby="guests-title" data-guests data-max="{{ $max }}" data-incomplete="{{ __('meetings.guests.incomplete') }}" data-remove-label="{{ __('meetings.guests.remove', ['name' => ':name']) }}">
    <h2 id="guests-title">{{ __('meetings.guests.title') }} <small class="mt-optional">{{ __('meetings.guests.optional') }}</small></h2>
    <ul class="mt-guest-list" data-list>
        @foreach ($rows as $i => $row)
            @if ($fail($i))
                <li class="mt-guest-row mt-guest-fix">
                    <div class="mt-guest">
                        @foreach (['name' => 'text', 'email' => 'email'] as $field => $type)
                            @php($key = "guests.$i.$field")
                            <div class="field">
                                <label for="guest-{{ $i }}-{{ $field }}">{{ __('meetings.guests.'.$field) }}</label>
                                <input class="input" id="guest-{{ $i }}-{{ $field }}" form="booking-form" name="guests[{{ $i }}][{{ $field }}]" type="{{ $type }}" autocomplete="off" maxlength="{{ $field === 'email' ? 255 : 60 }}" value="{{ $row[$field] ?? '' }}"
                                    @if ($field === 'email') dir="ltr" @endif @error($key) aria-invalid="true" aria-describedby="guest-{{ $i }}-{{ $field }}-error" @enderror>
                                <x-error :field="$key" :id="'guest-'.$i.'-'.$field.'-error'" />
                            </div>
                        @endforeach
                    </div>
                </li>
            @else
                <li class="mt-guest-row" data-row="{{ $i }}">
                    <span class="mt-guest-icon"><x-icon name="user" /></span>
                    <span class="mt-guest-who"><strong>{{ $row['name'] }}</strong><span dir="ltr">{{ $row['email'] }}</span></span>
                    <input type="hidden" form="booking-form" name="guests[{{ $i }}][name]" value="{{ $row['name'] }}">
                    <input type="hidden" form="booking-form" name="guests[{{ $i }}][email]" value="{{ $row['email'] }}">
                    <button class="mt-guest-remove" type="button" data-remove hidden aria-label="{{ __('meetings.guests.remove', ['name' => $row['name']]) }}"><x-icon name="close" /></button>
                </li>
            @endif
        @endforeach
    </ul>
    @if ($free !== null)
        <details class="mt-guest-add" data-add>
            <summary class="button secondary"><x-icon name="plus" /><span data-label data-first="{{ __('meetings.guests.add') }}" data-more="{{ __('meetings.guests.more') }}">{{ $rows === [] ? __('meetings.guests.add') : __('meetings.guests.more') }}</span></summary>
            <div class="mt-guest">
                @foreach (['name' => 'text', 'email' => 'email'] as $field => $type)
                    <div class="field">
                        <label for="guest-{{ $field }}">{{ __('meetings.guests.'.$field) }}</label>
                        <input class="input" id="guest-{{ $field }}" form="booking-form" name="guests[{{ $free }}][{{ $field }}]" type="{{ $type }}" autocomplete="off" maxlength="{{ $field === 'email' ? 255 : 60 }}" data-field="{{ $field }}" @if ($field === 'email') dir="ltr" @endif>
                    </div>
                @endforeach
            </div>
            <p class="mt-guest-note alert alert-error" role="alert" data-note hidden></p>
            <button class="button primary mt-guest-confirm" type="button" data-confirm hidden><x-icon name="check" /><span>{{ __('meetings.guests.confirm') }}</span></button>
        </details>
    @endif
    <template data-template>
        <li class="mt-guest-row">
            <span class="mt-guest-icon"><x-icon name="user" /></span>
            <span class="mt-guest-who"><strong></strong><span dir="ltr"></span></span>
            <button class="mt-guest-remove" type="button" data-remove><x-icon name="close" /></button>
        </li>
    </template>
</section>
<script src="{{ asset('js/meeting-guests.js') }}" defer></script>
