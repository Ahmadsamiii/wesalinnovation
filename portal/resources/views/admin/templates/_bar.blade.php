<div class="filter" id="who" data-live role="group" aria-label="{{ __('templates.who.label') }}">
    @foreach (['', ...$audiences] as $name)
        <a class="chip-button" id="who-{{ $name }}" href="{{ $to(['who' => $name]) }}" @if ($filter->who === $name) aria-current="true" @endif>{{ __('templates.who.'.($name ?: 'all')) }}</a>
    @endforeach
</div>
<div class="tbar">
    <form class="tseek" action="{{ route('templates.index', $channel) }}" id="seek" data-live>
        @foreach (['who', 'system'] as $name)
            @if ($filter->$name !== '')<input type="hidden" name="{{ $name }}" value="{{ $filter->$name }}">@endif
        @endforeach
        <label class="tfind"><span class="vh">{{ __('templates.search') }}</span><x-icon name="search" /><input class="input" id="seek-q" type="search" name="q" value="{{ $filter->q }}" maxlength="100" autocomplete="off" placeholder="{{ __('templates.find.'.$kind) }}"></label>
        <label class="tstate"><span class="vh">{{ __('templates.status') }}</span>
            <select class="input" id="seek-state" name="state">
                <option value="">{{ __('templates.any_status') }}</option>
                @foreach ($states + ($filter->state === '' ? [] : [$filter->state => 0]) as $name => $count)
                    <option value="{{ $name }}" @selected($filter->state === $name)>{{ __('templates.state.with_count', ['state' => __('templates.state.'.$kind.'.'.$name), 'count' => $count]) }}</option>
                @endforeach
            </select>
        </label>
        <noscript><button class="button secondary">{{ __('templates.show') }}</button></noscript>
    </form>
    <div class="bar-end">
        @if ($channel->isConnected())
            <x-templates.switch :action="route('templates.channel', $channel)" :on="$isOn" :text="__('templates.master.'.$channel->value.'.label')" ask="ask-stop" />
        @endif
        @if ($channel === \App\Enums\MessageChannel::Mail)
            <span class="with-state"><a class="lk" href="{{ route('templates.general') }}"><x-icon name="tune" /><span>{{ __('templates.general') }}</span></a>@if ($general)<x-templates.badge :of="$general" />@endif</span>
        @endif
        <a class="lk" href="{{ route('templates.history', $channel) }}"><x-icon name="history" /><span>{{ __('templates.history') }}</span></a>
        <button type="button" class="lk" popovertarget="ask-restore"><x-icon name="undo" /><span>{{ __('templates.restore.button') }}</span></button>
    </div>
</div>
