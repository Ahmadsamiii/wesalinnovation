{{-- عقود الخدمات في قائمة واحدة: لمدير المشروع في مشروعه، وللشؤون القانونية والمدير التنفيذي في كل المشاريع. --}}
<ul class="cards deals-list">
    @foreach ($cards as $card)
        <li class="item">
            <span class="item-mark"><x-icon :name="$card['icon']" /></span>
            <div class="item-body">
                <strong><a href="{{ $card['url'] }}"><bdi>{{ $card['name'] }}</bdi></a></strong>
                <p>{{ implode(__('contracts.server.place.separator'), array_filter([$card['service'], $places ? $card['project'] : null])) }}</p>
                <p class="muted when"><x-icon name="cal" /><span>{{ $card['period'] }}</span></p>
            </div>
            <div class="item-end">
                @if ($card['mine'])<span class="tag soft">{{ __('contracts.ui.index.waiting') }}</span>@endif
                <x-state :of="$card['look']" :text="$card['status']" />
                @if ($card['waiting'])
                    <p class="muted small">{{ $card['waiting'] }}</p>
                @elseif ($card['number'])
                    <p class="muted small"><bdi>{{ $card['number'] }}</bdi></p>
                @endif
            </div>
        </li>
    @endforeach
</ul>
