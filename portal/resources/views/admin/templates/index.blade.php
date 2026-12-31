@php
    $kind = $channel === \App\Enums\MessageChannel::Notice ? 'notice' : 'message';
    $to = fn (array $change = []): string => route('templates.index', ['channel' => $channel] + $filter->query($change));
@endphp
<x-templates.frame :user="$user">
    @include('admin.templates._channels')
    @if (! $channel->isConnected())
        <section class="panel note-card">
            <span class="ph-icon"><x-icon :name="$channel === \App\Enums\MessageChannel::Sms ? 'plug' : 'whatsapp'" /></span>
            <div><h2>{{ __('templates.connect.'.$channel->value) }}</h2><p>{{ __('templates.connect.about') }}</p></div>
        </section>
    @elseif (! $isOn)
        <section class="panel note-card">
            <span class="ph-icon"><x-icon name="stop" /></span>
            <div><h2>{{ __('templates.master.'.$channel->value.'.off') }}</h2><p>{{ __('templates.master.'.$channel->value.'.off_about') }}</p></div>
            <form class="note-go" method="post" action="{{ route('templates.channel', $channel) }}">
                @csrf
                <input type="hidden" name="on" value="1">
                <button class="button primary"><x-icon name="send" /><span>{{ __('templates.master.start') }}</span></button>
            </form>
        </section>
    @endif
    @include('admin.templates._bar')
    <p @class(['hits', 'vh' => ! $filter->isActive() || $groups === []]) id="hits" role="status" data-live>{{ match (true) { ! $filter->isActive() => '', $groups === [] => __('templates.none.title.'.$kind), default => trans_choice('templates.found.'.$kind, $found) } }}</p>
    <div class="stack" id="list" data-live>
        @if ($groups === [])
            <section class="panel none">
                <span class="ph-icon"><x-icon name="search" /></span>
                <h2>{{ __('templates.none.title.'.$kind) }}</h2>
                <p class="muted">{{ $elsewhere ? trans_choice('templates.none.elsewhere.'.$kind, $elsewhere) : __('templates.none.about') }}</p>
                <a class="button secondary" href="{{ $to($elsewhere ? ['who' => '', 'state' => ''] : ['q' => '', 'who' => '', 'state' => '']) }}"><x-icon :name="$elsewhere ? 'search' : 'list'" /><span>{{ __('templates.none.'.($elsewhere ? 'widen.' : 'reset.').$kind) }}</span></a>
            </section>
        @endif
        @foreach ($groups as $group)
            @include('admin.templates._group')
        @endforeach
    </div>
    <x-templates.publish :channel="$channel" :pending="$pending" />
    @include('admin.templates._asks')
</x-templates.frame>
