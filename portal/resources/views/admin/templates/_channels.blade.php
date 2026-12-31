<nav class="chan" aria-label="{{ __('templates.channels') }}">
    @foreach (['notice' => 'bell', 'mail' => 'mail', 'sms' => 'chat', 'whatsapp' => 'whatsapp'] as $name => $icon)
        <a href="{{ route('templates.index', $name) }}" @if ($channel->value === $name) aria-current="page" @endif><x-icon :name="$icon" /><span>{{ __('templates.channel.'.$name) }}</span><b>{{ $counts[$name] }}</b></a>
    @endforeach
</nav>
