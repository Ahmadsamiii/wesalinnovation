@php($t = fn (string $key, array $with = []): string => __('contracts.ui.index.'.$key, $with))
<x-legal :user="$user" :title="__('contracts.ui.nav_'.$tab)" :about="$t($tab.'_about')" :tag="$t('count', ['count' => count($rows)])" :tab="$tab">
    <section class="panel" aria-label="{{ __('contracts.ui.nav_'.$tab) }}">
        <ul class="list deals">
            @forelse ($rows as $row)
                <li>
                    <div>
                        <strong>{{ $row['project'] }}</strong>
                        <p class="muted">{{ $row['client'] }}</p>
                    </div>
                    <div>
                        <span class="tag">{{ $row['step'] }}</span> @if ($row['waiting'])<span class="tag soft">{{ $t('waiting') }}</span>@endif
                        <p class="muted small">{{ $t('since', ['date' => $row['since']]) }}</p>
                    </div>
                    <a class="lk" href="{{ $row['url'] }}" aria-label="{{ $t('open') }}: {{ $row['project'] }}"><x-icon name="eye" /><span>{{ $t('open') }}</span></a>
                </li>
            @empty
                <li class="muted">{{ $t('none_'.$tab) }}</li>
            @endforelse
        </ul>
    </section>
</x-legal>
