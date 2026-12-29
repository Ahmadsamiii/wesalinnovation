<x-layout :title="__('portal.setup.title')" :look="$user->gender->look()">
    <form class="stack" method="post" action="{{ route('activate.store', $token) }}" novalidate>
        @csrf
        <x-heading :title="__('portal.setup.title')" step="1"><p class="muted">{{ __('portal.login.password') }}</p></x-heading>
        <x-who :user="$user" />
        <x-password-fields />
        <button class="button primary wide">{{ __('portal.continue') }}</button>
    </form>
</x-layout>
