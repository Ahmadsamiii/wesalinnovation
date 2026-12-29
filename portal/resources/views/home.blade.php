<x-layout :title="__('portal.home.title')" :look="$user->gender->look()">
    @php($period = now('Asia/Riyadh')->hour < 12 ? 'morning' : 'evening')
    <div class="stack">
        <x-heading :title="__('portal.home.'.$period, ['name' => \Illuminate\Support\Str::before($user->displayName(), ' ')])">
            <p class="muted">{{ __('portal.home.signed_in') }}</p>
        </x-heading>
        <h3>{{ __('portal.home.security') }}</h3>
        <dl class="facts">
            <div><dt>{{ __('portal.home.primary') }}</dt><dd>{{ __('portal.method.'.$user->two_factor_primary->value) }}</dd></div>
            <div><dt>{{ __('portal.home.codes_left') }}</dt><dd>{{ $codesLeft }}</dd></div>
        </dl>
        <form method="post" action="{{ route('logout') }}">@csrf<button class="button secondary wide">{{ __('portal.sign_out') }}</button></form>
    </div>
</x-layout>
