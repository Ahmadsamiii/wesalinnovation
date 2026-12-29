<x-admin tab="log" :user="$user" :about="__('admin.log.about', ['days' => config('portal.audit_days')])">
    <section class="panel" aria-label="{{ __('admin.tabs.log') }}">
        <ul class="list">
            @forelse ($entries as $entry)
                <li>
                    <div>
                        <strong>{{ $entry['title'] }}@if ($entry['person']): <bdi>{{ $entry['person'] }}</bdi>@endif</strong>
                        @if ($entry['detail'])
                            <p><bdi>{{ $entry['detail'] }}</bdi></p>
                        @endif
                        @if ($entry['by'])
                            <p class="muted">{{ __('admin.log.by', ['name' => $entry['by']]) }}</p>
                        @endif
                    </div>
                    <span class="muted">@include('admin._time', ['date' => $entry['date']])</span>
                </li>
            @empty
                <li class="muted">{{ __('admin.log.empty') }}</li>
            @endforelse
        </ul>
        @include('admin._pages', ['pages' => $entries])
    </section>
</x-admin>
