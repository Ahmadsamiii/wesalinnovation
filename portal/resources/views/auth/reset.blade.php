<x-layout :title="__('portal.reset.title')" :look="$user->look()">
    <form class="stack tall" method="post" action="{{ route('password.update', $token) }}" novalidate>
        @csrf
        <x-heading :title="__('portal.reset.title')" />
        <x-password-fields reset />
        <button class="button primary wide"><x-icon name="save" /><span>{{ __('portal.password.save') }}</span></button>
    </form>
</x-layout>
