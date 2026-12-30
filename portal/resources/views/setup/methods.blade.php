<x-layout :title="__('portal.setup.title')" :look="$user->look()">
    <form class="stack" method="post" action="{{ route('setup.methods.store') }}">
        @csrf
        <x-heading :title="__('portal.setup.title')" step="2"><p class="muted">{{ __('portal.setup.methods_hint') }}</p></x-heading>
        @php($chosen = (array) (session()->hasOldInput() ? old('methods') : session('setup.methods', ['app'])))
        @php($main = old('primary', session('setup.primary', 'app')))
        <fieldset class="choices">
            <legend>{{ __('portal.setup.methods_legend') }}</legend>
            @foreach (['mail', 'app'] as $method)
                <label class="choice">
                    <span class="choice-icon"><x-icon :name="$method" /></span>
                    <span class="choice-text">
                        <strong>{{ __('portal.method.'.$method) }}</strong>
                        <small>{{ __('portal.setup.'.$method.'_note') }}</small>
                    </span>
                    <input type="checkbox" id="use-{{ $method }}" name="methods[]" value="{{ $method }}" @checked(in_array($method, $chosen, true))
                           @error('methods') aria-describedby="methods-error" @enderror>
                </label>
            @endforeach
        </fieldset>
        <x-error field="methods" id="methods-error" />
        <fieldset class="primary-choice">
            <legend>{{ __('portal.setup.primary_legend') }}</legend>
            @foreach (['mail', 'app'] as $method)
                <label class="check">
                    <input type="radio" name="primary" value="{{ $method }}" @checked($main === $method)
                           @error('primary') aria-describedby="primary-error" @enderror>
                    {{ __('portal.method.'.$method) }}
                </label>
            @endforeach
        </fieldset>
        <x-error field="primary" id="primary-error" />
        <button class="button primary wide"><span>{{ __('portal.continue') }}</span><x-icon name="next" /></button>
    </form>
</x-layout>
