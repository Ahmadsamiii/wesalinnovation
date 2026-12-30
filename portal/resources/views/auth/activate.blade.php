@php($gender = old('gender', $user->gender?->value))
@php($honorific = old('honorific', $user->honorific?->value))
<x-layout :title="__('portal.setup.title')" :look="$user->look()">
    <form class="stack" method="post" action="{{ route('activate.store', $token) }}" novalidate>
        @csrf
        <x-heading :title="__('portal.setup.title')" step="1" />
        <x-who :user="$user" />
        <div class="pick" role="group" aria-labelledby="pick-language">
            <span class="pick-label" id="pick-language">{{ __('portal.setup.language') }}</span>
            <div class="chips">
                @foreach (['ar' => 'arabic', 'en' => 'english'] as $code => $name)
                    <a class="chip" href="{{ route('language', $code) }}" @if (app()->getLocale() === $code) aria-current="true" @endif><span>{{ __('portal.setup.'.$name) }}</span></a>
                @endforeach
            </div>
        </div>
        <fieldset class="pick">
            <legend class="pick-label">{{ __('portal.setup.gender') }}</legend>
            <div class="chips">
                @foreach (['male', 'female'] as $value)
                    <label class="chip"><input type="radio" name="gender" value="{{ $value }}" @checked($gender === $value)><span>{{ __('portal.setup.'.$value) }}</span></label>
                @endforeach
            </div>
            <x-error field="gender" id="gender-error" />
        </fieldset>
        <fieldset class="pick">
            <legend class="pick-label">{{ __('portal.setup.honorific') }}</legend>
            <div class="chips">
                @foreach (\App\Enums\Honorific::cases() as $case)
                    <label class="chip{{ $case->isForMenOnly() ? ' men' : '' }}">
                        <input type="radio" name="honorific" value="{{ $case->value }}" @checked($honorific === $case->value)>
                        <span><b class="g-m">{{ __('portal.honorific.'.$case->value.'.m') }}</b><b class="g-f">{{ __('portal.honorific.'.$case->value.'.f') }}</b></span>
                    </label>
                @endforeach
            </div>
            <x-error field="honorific" id="honorific-error" />
        </fieldset>
        <fieldset class="pick">
            <legend class="pick-label">{{ __('portal.setup.theme') }}</legend>
            <div class="chips">
                @foreach (['light' => 'sun', 'dark' => 'moon'] as $value => $icon)
                    <label class="chip"><input type="radio" name="theme" value="{{ $value }}" data-theme-pick @checked(old('theme', \App\Support\Theme::current()) === $value)><span><x-icon :name="$icon" />{{ __('portal.setup.theme_'.$value) }}</span></label>
                @endforeach
            </div>
        </fieldset>
        @if ($askName)
            <div class="field">
                <label for="name_en">{{ __('portal.setup.name_en') }}</label>
                <input class="input" id="name_en" name="name_en" type="text" dir="ltr" autocomplete="name" maxlength="100" value="{{ old('name_en') }}" required>
            </div>
            <x-error field="name_en" id="name-en-error" />
        @endif
        <x-password-fields />
        <button class="button primary wide"><span>{{ __('portal.continue') }}</span><x-icon name="next" /></button>
    </form>
</x-layout>
