@props(['value' => ''])
<form class="vf-form" method="get" action="{{ route('verify.lookup') }}">
    <input type="hidden" name="l" value="{{ app()->getLocale() }}">
    <div class="field">
        <label for="vf-code">{{ __('verify.form.label') }}</label>
        <span class="vf-search">
            <input class="input" id="vf-code" name="code" dir="ltr" value="{{ $value }}" placeholder="{{ __('verify.form.placeholder') }}" maxlength="64" autocomplete="off" autocapitalize="characters" spellcheck="false" aria-describedby="vf-hint" required>
            <button class="button primary" type="submit"><x-icon name="search" /><span>{{ __('verify.form.button') }}</span></button>
        </span>
        <small class="muted" id="vf-hint">{{ __('verify.form.hint') }}</small>
    </div>
</form>
