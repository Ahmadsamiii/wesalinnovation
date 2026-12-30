<x-layout :title="__('portal.two_factor.title')" :look="$user->look()">
    <form class="stack tall" method="post" action="{{ route('two-factor.method') }}">
        @csrf
        <x-heading :title="__('portal.two_factor.title')" />
        @foreach ($methods as $method)
            @if ($method->value !== 'backup')
                <button class="choice" name="method" value="{{ $method->value }}">
                    <span class="choice-icon"><x-icon :name="$method->value" /></span>
                    <strong>{{ __('portal.method.'.$method->value) }}</strong>
                </button>
            @endif
        @endforeach
        <div class="row between">
            <a class="link" href="{{ route('two-factor') }}"><x-icon name="previous" /><span>{{ __('portal.back') }}</span></a>
            @if (count($methods) > 1)
                <button class="link" name="method" value="backup"><x-icon name="key" /><span>{{ __('portal.method.backup') }}</span></button>
            @endif
        </div>
    </form>
</x-layout>
