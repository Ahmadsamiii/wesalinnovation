<x-duties :user="$user" :title="__('duties.calendar.title')" :about="__('duties.calendar.about')" tab="calendar">
    @if ($months === null)
        @include('duties._empty')
    @else
        <p class="review-note"><x-icon name="eye" /><span>{{ __('duties.review.note') }}</span></p>
        <div class="months">
            @foreach ($months as $key => $duties)
                @php($month = \Carbon\CarbonImmutable::createFromFormat('!Y-m', $key)->locale(app()->getLocale()))
                <section @class(['panel', 'month', 'is-now' => $key === $today->format('Y-m')]) aria-labelledby="month-{{ $key }}">
                    <h2 id="month-{{ $key }}">{{ $month->isoFormat(app()->getLocale() === 'ar' ? 'MMMM YYYY[م]' : 'MMMM YYYY') }}</h2>
                    @forelse ($duties as $duty)
                        @php($state = $duty->state($today))
                        <a @class(['entry', 'tone-'.$duty->rule->kind->value, 'is-late' => $state === 'late', 'is-done' => $state === 'done']) href="{{ route('duties.show', $duty->id) }}">
                            <b class="day">{{ $duty->due_on->day }}</b>
                            <span class="entry-text"><bdi>{{ $duty->title() }}</bdi><small>{{ $duty->rule->owner->label() }}</small></span>
                            @include('duties._state', ['state' => $state])
                        </a>
                    @empty
                        <p class="muted">{{ __('duties.calendar.empty') }}</p>
                    @endforelse
                </section>
            @endforeach
        </div>
    @endif
</x-duties>
