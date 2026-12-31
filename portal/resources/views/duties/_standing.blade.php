<section class="panel" aria-labelledby="standing-title">
    <x-panel-head icon="check" id="standing-title" :title="__('duties.tabs.standing')" :about="__('duties.standing.about')" :count="$rules->count()" />
    @if ($rules->isEmpty())
        <p class="muted">{{ __('duties.standing.empty') }}</p>
    @else
        <ul class="cards duty-list">
            @foreach ($rules as $rule)
                @php($stale = \App\Support\Duties\DutyWork::stale($rule))
                <li class="item duty">
                    <span class="item-mark tone-{{ $rule->kind->value }}"><x-icon :name="$rule->kind->icon()" /></span>
                    <div class="item-body">
                        <strong><bdi>{{ $rule->text('name') }}</bdi></strong>
                        <p class="muted">{{ $rule->text('authority') }}<span aria-hidden="true"> · </span>{{ $rule->owner->label() }}</p>
                        <p class="muted small">
                            {{ $rule->checked_on ? __('duties.standing.checked', ['date' => \App\Support\Contracts\ContractFacts::date($rule->checked_on)]) : __('duties.standing.never') }}
                            @if ($stale)<span class="tag warn">{{ __('duties.standing.stale') }}</span>@endif
                        </p>
                        @if (! $rule->isReviewed())
                            <p class="muted small"><x-icon name="warn" />{{ __('duties.review.pending') }}</p>
                        @endif
                    </div>
                    <div class="item-end">
                        <form method="post" action="{{ route('duties.check', $rule->id) }}">
                            @csrf
                            <button class="button secondary"><x-icon name="check" /><span>{{ __('duties.standing.check') }}</span></button>
                        </form>
                    </div>
                </li>
            @endforeach
        </ul>
    @endif
</section>
