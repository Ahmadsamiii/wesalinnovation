<x-layout :title="__('portal.reset.title')" :look="$user->gender->look()">
    <form class="stack" method="post" action="{{ route('password.update', $token) }}" novalidate>
        @csrf
        <x-heading :title="__('portal.reset.title')" />
        <x-password-fields reset />
        <button class="button primary wide">{{ __('portal.password.save') }}</button>
    </form>
</x-layout>
