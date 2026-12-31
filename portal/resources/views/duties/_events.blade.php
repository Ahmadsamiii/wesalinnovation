<section class="panel" aria-labelledby="events-title">
    <x-panel-head icon="warn" id="events-title" :title="__('duties.tabs.events')" :about="__('duties.events.about')" :count="$rules->count()" />
    @if ($rules->isEmpty())
        <p class="muted">{{ __('duties.events.empty') }}</p>
    @else
        <ul class="cards duty-list">
            @foreach ($rules as $rule)
                <li class="item duty">
                    <span class="item-mark tone-{{ $rule->kind->value }}"><x-icon :name="$rule->kind->icon()" /></span>
                    <div class="item-body">
                        <strong><bdi>{{ $rule->text('name') }}</bdi></strong>
                        <p class="muted">{{ $rule->text('authority') }}<span aria-hidden="true"> · </span>{{ $rule->owner->label() }}<span aria-hidden="true"> · </span>{{ \App\Support\Duties\DutyRuleText::term($rule) }}</p>
                        @if (! $rule->isReviewed())
                            <p class="muted small"><x-icon name="warn" />{{ __('duties.review.pending') }}</p>
                        @endif
                        <form class="inline-form event-form" method="post" action="{{ route('duties.event', $rule->id) }}">
                            @csrf
                            <div class="field">
                                <label for="day-{{ $rule->id }}">{{ __('duties.events.date') }}</label>
                                <input class="input" id="day-{{ $rule->id }}" name="day" type="date" dir="ltr" max="{{ $today->toDateString() }}" required>
                            </div>
                            <button class="button secondary"><x-icon name="plus" /><span>{{ __('duties.events.record') }}</span></button>
                        </form>
                        @if ($rule->occurrences->isNotEmpty())
                            <p class="muted small">{{ __('duties.events.recorded') }}</p>
                            <ul class="cards duty-sub">
                                @foreach ($rule->occurrences as $duty)
                                    @php($duty->setRelation('rule', $rule))
                                    @include('duties._row', ['duty' => $duty])
                                @endforeach
                            </ul>
                        @endif
                    </div>
                </li>
            @endforeach
        </ul>
    @endif
</section>
