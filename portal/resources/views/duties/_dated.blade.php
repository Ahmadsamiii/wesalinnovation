@if ($dated->isEmpty())
    <section class="panel"><p class="muted">{{ __('duties.none.filtered') }}</p></section>
@else
    @php($first = $dated->first(fn ($duty) => ! $duty->isDone()))
    @if ($first && $filter->state === 'all')
        @php($left = $first->daysLeft($today))
        <section class="panel next-card duty-next" aria-labelledby="next-title">
            <div class="next-now">
                <span class="left-big {{ $left < 0 ? 'late' : '' }}">@if ($left === 0)<b>{{ __('duties.left.today') }}</b>@else<b>{{ abs($left) }}</b><small>{{ trans_choice('duties.days_word', abs($left)) }}</small>@endif</span>
                <div class="next-text">
                    <p class="next-eye">{{ __($left < 0 ? 'duties.next.late' : 'duties.next.eyebrow') }}</p>
                    <h2 id="next-title"><a href="{{ route('duties.show', $first->id) }}"><bdi>{{ $first->title() }}</bdi></a></h2>
                    <p class="muted">{{ $first->rule->text('authority') }}<span aria-hidden="true"> · </span>{{ \App\Support\Duties\DutyText::left($left) }}<span aria-hidden="true"> · </span><time datetime="{{ $first->due_on->toDateString() }}">{{ \App\Support\Contracts\ContractFacts::date($first->due_on) }}</time></p>
                </div>
            </div>
        </section>
    @endif
    @php($groups = $filter->state === 'all'
        ? ['late' => $dated->filter(fn ($duty) => $duty->state($today) === 'late'),
           'month' => $dated->filter(fn ($duty) => $duty->state($today) !== 'late' && $duty->due_on?->format('Y-m') === $today->format('Y-m')),
           'later' => $dated->filter(fn ($duty) => $duty->state($today) !== 'late' && $duty->due_on?->format('Y-m') !== $today->format('Y-m'))]
        : ['all' => $dated])
    @foreach ($groups as $name => $group)
        @continue($group->isEmpty())
        <section class="panel" aria-labelledby="group-{{ $name }}">
            <x-panel-head :icon="$name === 'late' ? 'warn' : 'cal'" id="group-{{ $name }}" :title="$name === 'all' ? __('duties.state.'.$filter->state) : __('duties.group.'.$name)" :count="$group->count()" />
            <ul class="cards duty-list">
                @foreach ($group as $duty)
                    @include('duties._row', ['duty' => $duty])
                @endforeach
            </ul>
        </section>
    @endforeach
@endif
