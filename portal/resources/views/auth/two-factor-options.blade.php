<x-layout :title="__('portal.two_factor.title')" :look="$user->gender->look()">
    <form class="stack" method="post" action="{{ route('two-factor.method') }}">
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
            <a class="link" href="{{ route('two-factor') }}">{{ __('portal.back') }}</a>
            @if (count($methods) > 1)
                <button class="link" name="method" value="backup">{{ __('portal.method.backup') }}</button>
            @endif
        </div>
    </form>
</x-layout>
