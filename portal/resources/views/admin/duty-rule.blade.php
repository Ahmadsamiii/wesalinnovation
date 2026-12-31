@use('App\Enums\DutyKind')
@use('App\Enums\DutyOwner')
@use('App\Enums\DutyFrequency')
@use('App\Support\Duties\DutyRuleForm')
@php($ar = fn (string $name, mixed $default = null) => old($name, $default))
@push('head')
    <link rel="stylesheet" href="{{ asset('css/duties.css') }}">
@endpush
<x-admin tab="duties" :user="$user" :heading="$rule ? $rule->text('name') : __('duties.rule.new')" :about="$rule ? $rule->text('authority') : __('duties.rule.about_new')">
    <a class="lk back" href="{{ route('admin.duties') }}"><x-icon name="back" /><span>{{ __('duties.rule.back') }}</span></a>
    <form class="page-form" method="post" action="{{ $rule ? route('admin.duties.update', $rule->id) : route('admin.duties.store') }}" novalidate>
        @csrf
        <section class="panel" aria-labelledby="who-title">
            <h2 id="who-title">{{ $rule ? $rule->text('name') : __('duties.rule.new') }}</h2>
            <div class="pair">
                @unless ($rule)
                    @include('admin._field', ['name' => 'code', 'label' => __('duties.rule.code'), 'value' => null, 'ltr' => true, 'required' => true, 'max' => 40, 'hint' => __('duties.rule.code_hint')])
                @endunless
                @include('admin._field', ['name' => 'name', 'label' => __('duties.rule.name'), 'value' => $rule?->name, 'required' => true, 'max' => 255])
                @include('admin._field', ['name' => 'name_en', 'label' => __('duties.rule.name_en'), 'value' => $rule?->name_en, 'ltr' => true, 'required' => true, 'max' => 255])
                @include('admin._field', ['name' => 'authority', 'label' => __('duties.rule.authority'), 'value' => $rule?->authority, 'required' => true, 'max' => 255])
                @include('admin._field', ['name' => 'authority_en', 'label' => __('duties.rule.authority_en'), 'value' => $rule?->authority_en, 'ltr' => true, 'required' => true, 'max' => 255])
                <div class="field">
                    <label for="kind">{{ __('duties.rule.kind') }}</label>
                    <select class="input" id="kind" name="kind">
                        @foreach (DutyKind::cases() as $case)
                            <option value="{{ $case->value }}" @selected($ar('kind', $rule?->kind->value) === $case->value)>{{ $case->label() }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="field">
                    <label for="owner">{{ __('duties.rule.owner') }}</label>
                    <select class="input" id="owner" name="owner">
                        @foreach (DutyOwner::cases() as $case)
                            <option value="{{ $case->value }}" @selected($ar('owner', $rule?->owner->value) === $case->value)>{{ $case->label() }}</option>
                        @endforeach
                    </select>
                </div>
            </div>
        </section>

        <section class="panel" aria-labelledby="due-title">
            <h2 id="due-title">{{ __('duties.rule.due_kind') }}</h2>
            <div class="pair">
                <div class="field">
                    <label for="frequency">{{ __('duties.rule.frequency') }}</label>
                    <select class="input" id="frequency" name="frequency">
                        @foreach (DutyFrequency::cases() as $case)
                            <option value="{{ $case->value }}" @selected($ar('frequency', $rule?->frequency->value) === $case->value)>{{ $case->label() }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="field">
                    <label for="due_kind">{{ __('duties.rule.due_kind') }}</label>
                    <select class="input" id="due_kind" name="due_kind">
                        @foreach (['', 'month_day', 'year_anchor', 'event_days'] as $value)
                            <option value="{{ $value }}" @selected((string) $ar('due_kind', $rule?->due_kind) === $value)>{{ __('duties.due_kind.'.$value) }}</option>
                        @endforeach
                    </select>
                    <x-error field="due_kind" id="due-kind-error" />
                </div>
                <div class="field">
                    <label for="anchor">{{ __('duties.rule.anchor') }}</label>
                    <select class="input" id="anchor" name="anchor">
                        <option value="">-</option>
                        @foreach (config('duties.facts') as $key => $type)
                            @continue($type === 'yes_no')
                            <option value="{{ $key }}" @selected((string) $ar('anchor', $rule?->anchor) === $key)>{{ __('duties.fact.'.$key) }}</option>
                        @endforeach
                    </select>
                    <x-error field="anchor" id="anchor-error" />
                </div>
                @include('admin._field', ['name' => 'due_day', 'label' => __('duties.rule.due_day'), 'value' => $rule?->due_day === null ? null : (string) $rule->due_day, 'type' => 'number', 'ltr' => true, 'max' => 2, 'hint' => __('duties.rule.due_day_hint')])
                @include('admin._field', ['name' => 'offset_months', 'label' => __('duties.rule.offset_months'), 'value' => (string) ($rule?->offset_months ?? 0), 'type' => 'number', 'ltr' => true, 'max' => 3, 'hint' => __('duties.rule.offset_hint')])
                @include('admin._field', ['name' => 'offset_days', 'label' => __('duties.rule.offset_days'), 'value' => (string) ($rule?->offset_days ?? 0), 'type' => 'number', 'ltr' => true, 'max' => 4])
                <div class="field">
                    <label for="needs">{{ __('duties.rule.needs') }}</label>
                    <select class="input" id="needs" name="needs">
                        <option value="">{{ __('duties.rule.needs_none') }}</option>
                        @foreach (config('duties.facts') as $key => $type)
                            @continue($type !== 'yes_no')
                            <option value="{{ $key }}" @selected((string) $ar('needs', $rule?->needs) === $key)>{{ __('duties.fact.'.$key) }}</option>
                        @endforeach
                    </select>
                </div>
            </div>
        </section>

        <section class="panel" aria-labelledby="steps-title">
            <h2 id="steps-title">{{ __('duties.show.steps') }}</h2>
            <p class="muted">{{ __('duties.rule.steps_hint') }}</p>
            <div class="pair">
                <div class="field">
                    <label for="steps">{{ __('duties.rule.steps') }}</label>
                    <textarea class="input area" id="steps" name="steps" rows="5" maxlength="2000" required>{{ $ar('steps', $rule ? DutyRuleForm::text($rule, 'ar') : '') }}</textarea>
                    <x-error field="steps" id="steps-error" />
                </div>
                <div class="field">
                    <label for="steps_en">{{ __('duties.rule.steps_en') }}</label>
                    <textarea class="input area" id="steps_en" name="steps_en" rows="5" maxlength="2000" dir="ltr" required>{{ $ar('steps_en', $rule ? DutyRuleForm::text($rule, 'en') : '') }}</textarea>
                    <x-error field="steps_en" id="steps-en-error" />
                </div>
            </div>
            <label class="check">
                <input type="checkbox" name="active" value="1" @checked((bool) $ar('active', $rule?->active ?? true))>
                <span><b>{{ __('duties.rule.active') }}</b></span>
            </label>
        </section>
        <button class="button save"><x-icon name="save" /><span>{{ __('duties.rule.save') }}</span></button>
    </form>

    @if ($rule)
        <form class="panel" method="post" action="{{ route('admin.duties.review', $rule->id) }}" aria-labelledby="review-title">
            @csrf
            <x-panel-head icon="eye" id="review-title" :title="__('duties.rule.review_title')" :about="__('duties.rule.review_about')" />
            <p>{{ $rule->isReviewed() ? __('duties.review.done', ['date' => \App\Support\Contracts\ContractFacts::date($rule->reviewed_on)]) : __('duties.review.pending') }}</p>
            @if ($rule->isReviewed())
                <button class="button secondary"><x-icon name="undo" /><span>{{ __('duties.rule.review_undo') }}</span></button>
            @else
                <input type="hidden" name="confirm" value="1">
                <button class="button primary"><x-icon name="check" /><span>{{ __('duties.rule.review_confirm') }}</span></button>
            @endif
        </form>
    @endif
</x-admin>
