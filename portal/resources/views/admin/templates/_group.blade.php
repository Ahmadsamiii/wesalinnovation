@php($icon = ['notice' => 'bell', 'mail' => 'mail', 'sms' => 'chat', 'whatsapp' => 'whatsapp'][$channel->value])
<details class="panel sys" id="s-{{ $group['system'] }}" open>
    <summary><span class="ph-icon"><x-icon :name="$group['icon']" /></span><span>{{ $group['title'] }} <span class="ph-count">{{ $group['count'] }}</span></span><x-icon name="chevron" /></summary>
    <ul class="cards">
        @foreach ($group['rows'] as $row)
            <li class="item" id="m-{{ strtr($row['key'], '._', '--') }}">
                <span class="item-mark"><x-icon :name="$icon" /></span>
                <div class="item-body">
                    <div class="named"><strong>{{ $row['name'] }}</strong>@if ($row['state'])<x-templates.badge :of="$row['state']" :kind="$kind" />@endif</div>
                    <p class="muted">{{ $row['when'] }} <span class="to">{{ __('templates.to', ['name' => $row['recipient']]) }}</span></p>
                </div>
                <div class="tpl-end">
                    @if (! $channel->isConnected())
                        <span class="fixed"><x-icon name="plug" />{{ __('templates.unconnected') }}</span>
                    @elseif ($row['locked'])
                        <span class="fixed"><x-icon name="lock" />{{ __('templates.locked.'.$kind) }}</span>
                    @else
                        @php($sends = $row['on'] && $isOn)
                        <x-templates.switch :action="route('templates.toggle', ['channel' => $channel, 'template' => $row['key']] + $filter->query())" :on="$sends" :disabled="! $isOn" :label="__('templates.send').': '.$row['name']" data-toggle>
                            <x-slot:text><span aria-hidden="true">{{ __('templates.'.($sends ? 'on.' : 'off.').$kind) }}</span></x-slot:text>
                        </x-templates.switch>
                    @endif
                    <a class="lk" href="{{ route('templates.show', [$channel, $row['key']]) }}" aria-label="{{ __('templates.edit') }}: {{ $row['name'] }}"><x-icon name="pen" /><span>{{ __('templates.edit') }}</span></a>
                </div>
            </li>
        @endforeach
    </ul>
    @if ($group['count'] > count($group['rows']))
        <a class="lk more" href="{{ $to(['system' => $group['system']]) }}#s-{{ $group['system'] }}" data-more><x-icon name="list" /><span>{{ __('templates.more.'.$kind, ['count' => $group['count']]) }}</span></a>
    @endif
</details>
