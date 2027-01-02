{{-- تتبع تذكرة برقمها. ما ليس لصاحبه يُجاب كغير الموجود. --}}
<form class="acc-track" method="get" action="{{ route('support.track') }}" role="search">
    <label class="vh" for="track-ref">{{ __('support.track.label') }}</label>
    <span class="acc-track-field">
        <x-icon name="list" />
        <input id="track-ref" class="input" type="text" name="ref" value="{{ old('ref') }}" placeholder="WS-00001" maxlength="20" autocomplete="off" inputmode="text" aria-describedby="track-hint @error('ref') track-error @enderror">
    </span>
    <button class="button secondary" type="submit"><x-icon name="next" /><span>{{ __('support.track.button') }}</span></button>
    <p class="muted" id="track-hint">{{ __('support.track.hint') }}</p>
    <x-error field="ref" id="track-error" />
</form>
