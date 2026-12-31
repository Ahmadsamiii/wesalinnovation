{{-- موعد في قائمة. $duty الموعد، و$today اليوم بتوقيت الرياض. --}}
@php($state = $duty->state($today))
@php($left = $duty->daysLeft($today))
<li @class(['item', 'duty', 'is-late' => $state === 'late'])>
    <span class="item-mark tone-{{ $duty->rule->kind->value }}"><x-icon :name="$duty->rule->kind->icon()" /></span>
    <div class="item-body">
        <strong><a href="{{ route('duties.show', $duty->id) }}"><bdi>{{ $duty->title() }}</bdi></a></strong>
        <p class="muted">{{ $duty->rule->text('authority') }}<span aria-hidden="true"> · </span>{{ $duty->rule->owner->label() }}</p>
        @if (! $duty->rule->isReviewed())
            <p class="muted small"><x-icon name="warn" />{{ __('duties.review.pending') }}</p>
        @endif
    </div>
    <div class="item-end">
        @if ($duty->due_on)
            <span class="when"><x-icon name="cal" /><time datetime="{{ $duty->due_on->toDateString() }}">{{ \App\Support\Contracts\ContractFacts::date($duty->due_on) }}</time></span>
        @endif
        @if ($left !== null && ! $duty->isDone())
            <span @class(['left', 'late' => $left < 0, 'soon' => $left >= 0 && $left <= (int) config('duties.soon_days')])>{{ \App\Support\Duties\DutyText::left($left) }}</span>
        @endif
        @include('duties._state', ['state' => $state])
    </div>
</li>
