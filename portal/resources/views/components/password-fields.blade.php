@props(['reset' => false])
@foreach (['password' => 'new', 'password_confirmation' => 'again'] as $name => $label)
    <div class="field">
        <label for="{{ $name }}">{{ __('portal.password.'.$label) }}</label>
        <span class="reveal" dir="ltr">
            <input class="input" id="{{ $name }}" name="{{ $name }}" type="password" autocomplete="new-password" required
                   aria-describedby="rules password-error" @error('password') aria-invalid="true" @enderror>
            <button type="button" hidden data-reveal="{{ $name }}" aria-pressed="false" aria-label="{{ __('portal.password.show') }}"><x-icon name="eye" /></button>
        </span>
    </div>
@endforeach
<x-error field="password" id="password-error" />
<ul class="rules" id="rules" aria-label="{{ __('portal.password.rules') }}">
    <li data-rule="length" data-min="{{ config('portal.password_min') }}"><x-icon name="check" />{{ __('portal.password.rule_length', ['min' => config('portal.password_min')]) }}<span class="vh" hidden>{{ __('portal.password.met') }}</span></li>
    @if ($reset)
        <li><x-icon name="check" />{{ __('portal.password.rule_different') }}</li>
    @endif
    <li data-rule="match"><x-icon name="check" />{{ __('portal.password.rule_match') }}<span class="vh" hidden>{{ __('portal.password.met') }}</span></li>
</ul>
