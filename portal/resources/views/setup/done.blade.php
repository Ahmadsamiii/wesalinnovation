<x-layout :title="__('portal.setup.done')" :look="$user->look()">
    <div class="stack">
        <p class="alert alert-success" role="status"><x-icon name="check" /><span>{{ __('portal.setup.done') }}</span></p>
        <x-who :user="$user" />
        <dl class="facts">
            <div><dt>{{ __('portal.login.email') }}</dt><dd dir="ltr">{{ $user->email }}</dd></div>
            <div><dt>{{ __('portal.setup.primary_is') }}</dt><dd>{{ __('portal.method.'.$user->two_factor_primary->value) }}</dd></div>
        </dl>
        <a class="button primary wide" href="{{ route('home') }}"><span>{{ __('portal.setup.open') }}</span><x-icon name="enter" /></a>
    </div>
</x-layout>
