{{-- مهلة الرد على نقطة الاعتماد: عد تنازلي، وأيام العمل، وآخر يوم. القيم كاملة من الخادم، ويكمل العد countdown.js. --}}
@props(['window', 'name' => null, 'small' => false])
@php
    /** @var \App\Support\Projects\ReplyWindow $window */
    $t = fn (string $key): string => __('projects.window.'.$key);
    $runs = in_array($window->state, ['open', 'last'], true);
    // في آخر يوم لا أيام باقية، فتكفي الساعات.
    $clock = array_filter($window->clock(), fn (string $unit): bool => $unit !== 'days' || $window->state === 'open', ARRAY_FILTER_USE_KEY);
@endphp
<div {{ $attributes->class(['countdown', 'small' => $small, $window->state]) }}
     @if ($runs) data-ends="{{ $window->endsAt()->getTimestampMs() }}" data-now="{{ now()->getTimestampMs() }}" @endif>
    <div class="cd">
        <div class="cd-head">
            <span class="cd-mark"><x-icon :name="match ($window->state) { 'last' => 'warn', 'passed' => 'cal', default => 'system-attendance' }" /></span>
            <div>
                <p class="cd-eye">{{ $name ?? $t('title') }}</p>
                <p class="cd-title">{{ $window->headline() }}</p>
                @if ($window->state !== 'unsent')
                    <p class="cd-date">{{ $t('until') }}: <time datetime="{{ $window->due->toDateString() }}">{{ $window->date() }}</time>@if ($runs)<span class="cd-end">{{ $t('until_end') }}</span>@endif</p>
                @endif
            </div>
        </div>
        @if ($runs)
            <div class="cd-timer" role="timer" aria-live="off" aria-label="{{ $t('timer') }}">
                @foreach ($clock as $unit => $value)
                    <span class="cd-cell" data-unit="{{ $unit }}"><b>{{ $unit === 'days' ? $value : sprintf('%02d', $value) }}</b><small>{{ $t('units.'.$unit) }}</small></span>
                @endforeach
            </div>
        @endif
        @if ($window->state !== 'unsent')
            <ol class="cd-days" aria-label="{{ $t('days') }}">
                @foreach ($window->days() as $day)
                    <li class="{{ $day['state'] }}">
                        <progress max="100" value="{{ $day['passed'] }}" aria-hidden="true" @if ($day['state'] === 'now') data-today @endif></progress>
                        <span class="cd-day"><strong>{{ $window->date('dddd', $day['date']) }}</strong> <span>{{ $window->date('D MMMM', $day['date']) }}</span></span>
                        <span class="cd-state">@if ($day['state'] === 'done')<x-icon name="check" />@endif{{ $t('day.'.$day['state']) }}</span>
                    </li>
                @endforeach
            </ol>
        @endif
        <div class="cd-foot">
            <div class="cd-rule">
                @if ($runs && $window->off > 0)
                    <p>{{ trans_choice('projects.window.off', $window->off, ['days' => $window->off]) }}</p>
                @endif
                <p>{{ $t($runs ? 'rule' : 'rule_'.$window->state) }}</p>
                @if ($runs)<noscript><p>{{ $t('as_opened') }}</p></noscript>@endif
            </div>
            {{ $slot }}
        </div>
    </div>
</div>
