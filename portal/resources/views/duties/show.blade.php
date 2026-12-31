@php($rule = $duty->rule)
@php($state = $duty->state($today))
@php($left = $duty->daysLeft($today))
@php($done = $duty->isDone())
@push('head')
    <link rel="stylesheet" href="{{ asset('css/admin.css') }}">
@endpush
<x-duties :user="$user" :title="$duty->title()" :about="$rule->text('authority').' · '.$rule->owner->label()" tab="list">
    <a class="lk back" href="{{ route('duties.index') }}"><x-icon name="back" /><span>{{ __('duties.show.back') }}</span></a>

    <section class="panel next-card duty-next" aria-labelledby="due-title">
        <div class="next-now">
            <span class="item-mark tone-{{ $rule->kind->value }}"><x-icon :name="$rule->kind->icon()" /></span>
            <div class="next-text">
                <h2 id="due-title">
                    @if ($duty->due_on)
                        {{ __('duties.show.due', ['date' => \App\Support\Contracts\ContractFacts::date($duty->due_on)]) }}
                    @else
                        {{ __('duties.show.event', ['date' => \App\Support\Contracts\ContractFacts::date($duty->event_on)]) }}
                    @endif
                </h2>
                <p class="muted">{{ $rule->kind->label() }}<span aria-hidden="true"> · </span>{{ $rule->frequency->label() }}@if ($left !== null && ! $done)<span aria-hidden="true"> · </span>{{ \App\Support\Duties\DutyText::left($left) }}@endif</p>
            </div>
            @include('duties._state', ['state' => $state])
        </div>
        <p @class(['review-note', 'pending' => ! $rule->isReviewed()])><x-icon name="eye" /><span>{{ __('duties.review.note') }}
            {{ $rule->isReviewed() ? __('duties.review.done', ['date' => \App\Support\Contracts\ContractFacts::date($rule->reviewed_on)]) : __('duties.review.pending') }}</span></p>
    </section>

    <div class="board duty-board">
        <form class="panel" method="post" action="{{ route('duties.save', $duty->id) }}" aria-labelledby="steps-title">
            @csrf
            <x-panel-head icon="list" id="steps-title" :title="__('duties.show.steps')" :about="$done ? null : __('duties.show.steps_about')" />
            <ul class="d-steps">
                @foreach ($rule->stepTexts() as $index => $step)
                    <li>
                        <label class="check">
                            <input type="checkbox" name="steps[]" value="{{ $index }}" @checked(in_array($index, $duty->steps_done ?? [], true)) @disabled($done)>
                            <span><b>{{ $step }}</b></span>
                        </label>
                    </li>
                @endforeach
            </ul>
            <div class="field">
                <label for="note">{{ __('duties.show.note') }}</label>
                <textarea class="input area" id="note" name="note" maxlength="2000" rows="3" @disabled($done)>{{ old('note', $duty->note) }}</textarea>
                <small class="muted">{{ __('duties.show.note_hint') }}</small>
            </div>
            @unless ($done)
                <button class="button secondary"><x-icon name="save" /><span>{{ __('duties.show.save') }}</span></button>
            @endunless
        </form>

        <section class="panel" aria-labelledby="proof-title">
            <x-panel-head icon="folder" id="proof-title" :title="__('duties.show.proof')" :about="__('duties.show.proof_about')" :count="$duty->proofs->count() > 1 ? $duty->proofs->count() : null" />
            @forelse ($duty->proofs as $proof)
                <a class="file" href="{{ route('duties.download', [$duty->id, $proof->id]) }}">
                    <span class="file-kind" aria-hidden="true">{{ $proof->kind() }}</span>
                    <span class="file-text">
                        <bdi>{{ $proof->original_name }}</bdi>
                        <span class="muted">@include('projects._date', ['date' => $proof->created_at->timezone('Asia/Riyadh')]) <i aria-hidden="true">·</i> <bdi>{{ $proof->sizeText() }}</bdi></span>
                    </span>
                    <x-icon name="down" />
                </a>
            @empty
                <p class="muted">{{ __('duties.show.proof_none') }}</p>
            @endforelse
            @if (! $done && ! \App\Support\Duties\DutyProofs::full($duty))
                <form class="upload" method="post" action="{{ route('duties.proof', $duty->id) }}" enctype="multipart/form-data">
                    @csrf
                    <label class="zone" data-zone data-max="20971520" data-big="{{ __('projects.upload.too_big') }}" data-one="{{ __('projects.upload.one') }}" data-type="{{ __('projects.upload.bad_type') }}">
                        <span class="zone-icon"><x-icon name="up" /></span>
                        <span class="zone-text"><strong data-zone-name>{{ __('duties.show.proof_pick') }}</strong><span class="muted" data-zone-hint>{{ __('projects.upload.hint') }}</span></span>
                        <input type="file" name="file" required accept=".pdf,.doc,.docx,.xls,.xlsx,.png,.jpg,.jpeg,.zip">
                        <span class="zone-error" role="alert" data-zone-error hidden></span>
                    </label>
                    <button class="button upload-go"><x-icon name="up" /><span>{{ __('duties.show.proof_add') }}</span></button>
                </form>
            @endif
        </section>

        <section class="panel" aria-labelledby="finish-title">
            <x-panel-head :icon="$done ? 'check' : 'approve'" id="finish-title" :title="__('duties.show.finish')" />
            @if ($done)
                <p>{{ __('duties.show.finished_by', ['name' => $duty->doneBy?->displayName() ?? '-', 'date' => \App\Support\Contracts\ContractFacts::date($duty->done_at->timezone('Asia/Riyadh'))]) }}</p>
                <form method="post" action="{{ route('duties.reopen', $duty->id) }}">
                    @csrf
                    <button class="button secondary"><x-icon name="undo" /><span>{{ __('duties.show.reopen') }}</span></button>
                </form>
            @else
                @if ($duty->proofs->isEmpty())
                    <p class="muted">{{ __('duties.show.finish_need') }}</p>
                @endif
                <form method="post" action="{{ route('duties.done', $duty->id) }}">
                    @csrf
                    <button class="button primary" @disabled($duty->proofs->isEmpty())><x-icon name="check" /><span>{{ __('duties.show.finish_action') }}</span></button>
                </form>
            @endif
        </section>
    </div>
</x-duties>
