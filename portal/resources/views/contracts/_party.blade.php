{{-- بيانات الجهة تغيرت بعد إنشاء المسودة: ما تغير، وزر ينقله إلى نصها. --}}
@php
    $t = fn (string $key, array $with = []): string => __('contracts.ui.party.'.$key, $with);
    $written = ['lang' => $locale, 'dir' => $locale === 'ar' ? 'rtl' : 'ltr'];
@endphp
<section class="panel" aria-labelledby="party-title">
    <x-panel-head icon="system-management" id="party-title" :title="$t('title')" />
    <form class="col" method="post" action="{{ route('contract.draft.party', $project) }}" data-party>
        @csrf
        <input type="hidden" name="step" value="{{ $contract->step }}">
        @if ($party['changes'] !== [])
            <p>{{ $t('about') }}</p>
            <dl class="grid2 changes">
                @foreach ($party['changes'] as $change)
                    <div>
                        <dt>{{ $change['label'] }}</dt>
                        <dd class="muted">{{ $t('old') }} <bdi lang="{{ $written['lang'] }}">{{ $change['old'] ?? $t('nothing') }}</bdi></dd>
                        @if ($change['new'] !== null)
                            <dd>{{ $t('new') }} <bdi lang="{{ $written['lang'] }}">{{ $change['new'] }}</bdi></dd>
                        @else
                            <dd>@include('contracts._value', ['key' => $change['key'], 'value' => null, 'label' => $t('write', ['locale' => __('contracts.ui.template.locales.'.$locale)])])</dd>
                        @endif
                    </div>
                @endforeach
            </dl>
        @endif
        @if ($party['parts'] !== [])
            <p>{{ $t('parts', ['parts' => implode(__('contracts.server.place.separator'), $party['parts'])]) }}</p>
        @endif
        @if ($party['written'] !== [])
            <p>{{ $t('written') }}</p>
            <div class="grid2">
                @foreach ($party['written'] as $item)
                    @include('contracts._value', $item)
                @endforeach
            </div>
        @endif
        <button class="button secondary auto"><x-icon name="undo" /><span>{{ $t('refresh') }}</span></button>
    </form>
</section>
