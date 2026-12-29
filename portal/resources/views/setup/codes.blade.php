<x-layout :title="__('portal.setup.codes_title')" :look="auth()->user()->gender->look()">
    <div class="stack">
        <x-heading :title="__('portal.setup.codes_title')" step="5">
            <p class="muted">{{ __('portal.setup.codes_hint') }}</p>
        </x-heading>
        <ul class="codes" id="codes" dir="ltr">
            @foreach ($codes as $code)
                <li>{{ substr($code, 0, 4) }} {{ substr($code, 4) }}</li>
            @endforeach
        </ul>
        <div class="row">
            <button type="button" class="button secondary" hidden data-download="codes">{{ __('portal.setup.download') }}</button>
            <button type="button" class="button secondary" hidden data-copy="codes" data-done="{{ __('portal.setup.copied') }}" data-failed="{{ __('portal.setup.copy_failed') }}">{{ __('portal.setup.copy') }}</button>
        </div>
        <form class="stack" method="post" action="{{ route('setup.codes.confirm') }}">
            @csrf
            <label class="check"><input type="checkbox" name="saved" value="1" required @error('saved') aria-invalid="true" aria-describedby="saved-error" @enderror> {{ __('portal.setup.saved') }}</label>
            <x-error field="saved" id="saved-error" />
            <button class="button primary wide">{{ __('portal.setup.finish') }}</button>
        </form>
    </div>
</x-layout>
