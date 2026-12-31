{{-- مدعو واحد، مغلق حتى يضغط المفوّض «دعوة»، وفيه زر دعوة من بعده. بلا سكربت: كل صف داخل الذي قبله. --}}
@php($opened = filled(old("guests.$i.name")) || filled(old("guests.$i.email")) || $errors->has("guests.$i.name") || $errors->has("guests.$i.email"))
<details class="mt-guest-add" @if ($opened) open @endif>
    <summary class="button secondary"><x-icon name="plus" /><span>{{ __($i === 0 ? 'meetings.guests.add' : 'meetings.guests.add_more') }}</span></summary>
    <div class="mt-guest">
        @foreach (['name' => ['text', 'name'], 'email' => ['email', 'email']] as $field => [$type, $auto])
            @php($key = "guests.$i.$field")
            <div class="field">
                <label for="guest-{{ $i }}-{{ $field }}">{{ __('meetings.guests.'.$field) }}</label>
                <input class="input" id="guest-{{ $i }}-{{ $field }}" name="guests[{{ $i }}][{{ $field }}]" type="{{ $type }}" autocomplete="off" maxlength="{{ $field === 'email' ? 255 : 60 }}" value="{{ old($key) }}"
                    @if ($field === 'email') dir="ltr" @endif @error($key) aria-invalid="true" aria-describedby="guest-{{ $i }}-{{ $field }}-error" @enderror>
                <x-error :field="$key" :id="'guest-'.$i.'-'.$field.'-error'" />
            </div>
        @endforeach
    </div>
    @if ($i + 1 < App\Http\Controllers\Meetings\MeetController::GUESTS)
        @include('meetings.guest', ['i' => $i + 1])
    @endif
</details>
