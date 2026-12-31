@use('App\Enums\DutyKind')
<x-duties :user="$user" :title="__('duties.title')" :about="__('duties.about')" tab="list">
    @if (! $ready)
        @include('duties._empty')
    @else
        <p class="review-note"><x-icon name="eye" /><span>{{ __('duties.review.note') }}</span></p>
        <nav class="d-tabs" aria-label="{{ __('duties.title') }}">
            @foreach (\App\Support\Duties\DutyFilter::TABS as $tab)
                <a class="chip-button" href="{{ $filter->url(['tab' => $tab === 'dated' ? null : $tab, 'state' => null]) }}" @if ($filter->tab === $tab) aria-current="page" @endif>{{ __('duties.tabs.'.$tab) }}</a>
            @endforeach
        </nav>
        <div class="d-filters">
            <div class="filter" role="group" aria-label="{{ __('duties.kind_label') }}">
                <a class="chip-button" href="{{ $filter->url(['kind' => null]) }}" @if ($filter->kind === null) aria-current="true" @endif>{{ __('duties.all') }}</a>
                @foreach (DutyKind::cases() as $kind)
                    <a class="chip-button" href="{{ $filter->url(['kind' => $kind->value]) }}" @if ($filter->kind === $kind) aria-current="true" @endif><x-icon :name="$kind->icon()" />{{ $kind->label() }}</a>
                @endforeach
            </div>
            @if ($filter->tab === 'dated')
                <div class="filter" role="group" aria-label="{{ __('duties.state_label') }}">
                    @foreach (\App\Support\Duties\DutyFilter::STATES as $state)
                        <a class="chip-button" href="{{ $filter->url(['state' => $state]) }}" @if ($filter->state === $state) aria-current="true" @endif>{{ __($state === 'all' ? 'duties.all' : 'duties.state.'.$state) }} <span>{{ $counts[$state] ?? 0 }}</span></a>
                    @endforeach
                </div>
            @endif
        </div>

        @if ($filter->tab === 'dated')
            @include('duties._dated')
        @elseif ($filter->tab === 'events')
            @include('duties._events')
        @else
            @include('duties._standing')
        @endif
    @endif
</x-duties>
