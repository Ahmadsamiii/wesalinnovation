<x-layout :title="__('portal.setup.title')" :look="$user->gender->look()">
    <form class="stack" method="post" action="{{ route('setup.methods.store') }}">
        @csrf
        <x-heading :title="__('portal.setup.title')" step="2"><p class="muted">{{ __('portal.setup.methods_hint') }}</p></x-heading>
        <fieldset class="choices">
            <legend>{{ __('portal.setup.methods_legend') }}</legend>
            @foreach (['mail', 'app'] as $method)
                <label class="choice">
                    <span class="choice-icon"><x-icon :name="$method" /></span>
                    <span class="choice-text">
                        <strong>{{ __('portal.method.'.$method) }}</strong>
                        <small>{{ __('portal.setup.'.$method.'_note') }}</small>
                    </span>
                    <input type="radio" name="primary" value="{{ $method }}" @checked($method === 'app') required
                           @error('primary') aria-describedby="primary-error" @enderror>
                </label>
            @endforeach
        </fieldset>
        <x-error field="primary" id="primary-error" />
        <button class="button primary wide">{{ __('portal.continue') }}</button>
    </form>
</x-layout>
