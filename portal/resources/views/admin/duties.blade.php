@use('App\Support\Duties\DutyFacts')
@push('head')
    <link rel="stylesheet" href="{{ asset('css/duties.css') }}">
@endpush
<x-admin tab="duties" :user="$user" :heading="__('duties.settings.title')" :about="__('duties.settings.about')">
    <form class="panel" method="post" action="{{ route('admin.duties.facts') }}" aria-labelledby="facts-title" novalidate>
        @csrf
        <x-panel-head icon="key" id="facts-title" :title="__('duties.settings.facts')" :about="__('duties.settings.facts_about')" />
        <h3 class="sub">{{ __('duties.settings.facts_dates') }}</h3>
        <div class="pair">
            @foreach (config('duties.facts') as $key => $type)
                @continue($type === 'yes_no')
                <div class="field">
                    <label for="fact-{{ $key }}">{{ __('duties.fact.'.$key) }}</label>
                    @if ($type === 'date')
                        <input class="input" id="fact-{{ $key }}" name="{{ $key }}" type="date" dir="ltr" value="{{ old($key, $facts[$key] ?? '') }}" aria-describedby="hint-{{ $key }}">
                    @else
                        <input class="input" id="fact-{{ $key }}" name="{{ $key }}" type="number" min="1" max="31" inputmode="numeric" dir="ltr" value="{{ old($key, $facts[$key] ?? '') }}" aria-describedby="hint-{{ $key }}">
                    @endif
                    <small class="muted" id="hint-{{ $key }}">{{ __('duties.fact_hint.'.$key) }}</small>
                </div>
            @endforeach
        </div>
        <h3 class="sub">{{ __('duties.settings.facts_questions') }}</h3>
        <div class="pair">
            @foreach (config('duties.facts') as $key => $type)
                @continue($type !== 'yes_no')
                <div class="field">
                    <label for="fact-{{ $key }}">{{ __('duties.fact.'.$key) }}</label>
                    <select class="input" id="fact-{{ $key }}" name="{{ $key }}">
                        @foreach (['' , 'yes', 'no'] as $value)
                            <option value="{{ $value }}" @selected((string) old($key, $facts[$key] ?? '') === $value)>{{ __('duties.yes_no.'.$value) }}</option>
                        @endforeach
                    </select>
                </div>
            @endforeach
        </div>
        <button class="button save"><x-icon name="save" /><span>{{ __('duties.settings.facts_save') }}</span></button>
    </form>

    <section class="panel" aria-labelledby="rules-title">
        <x-panel-head icon="list" id="rules-title" :title="__('duties.settings.rules')" :about="__('duties.settings.rules_about')" :count="$rules->count()">
            <a class="button secondary" href="{{ route('admin.duties.new') }}"><x-icon name="plus" /><span>{{ __('duties.settings.add') }}</span></a>
        </x-panel-head>
        <ul class="cards duty-list">
            @foreach ($rules as $rule)
                <li class="item duty">
                    <span class="item-mark tone-{{ $rule->kind->value }}"><x-icon :name="$rule->kind->icon()" /></span>
                    <div class="item-body">
                        <strong><a href="{{ route('admin.duties.rule', $rule->id) }}"><bdi>{{ $rule->text('name') }}</bdi></a></strong>
                        <p class="muted">{{ $rule->text('authority') }}<span aria-hidden="true"> · </span>{{ $rule->owner->label() }}<span aria-hidden="true"> · </span>{{ $rule->frequency->label() }}</p>
                        <p class="muted small">{{ \App\Support\Duties\DutyRuleText::due($rule) }}</p>
                    </div>
                    <div class="item-end">
                        @unless ($rule->active)<span class="tag">{{ __('duties.settings.inactive') }}</span>@endunless
                        <span @class(['tag', 'soft' => $rule->isReviewed(), 'warn' => ! $rule->isReviewed()])>{{ __($rule->isReviewed() ? 'duties.settings.reviewed' : 'duties.settings.unreviewed') }}</span>
                    </div>
                </li>
            @endforeach
        </ul>
    </section>
</x-admin>
