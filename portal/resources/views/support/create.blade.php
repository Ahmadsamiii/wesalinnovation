@use('App\Enums\TicketCategory')
@push('head')
    <link rel="stylesheet" href="{{ asset('css/admin.css') }}">
    <link rel="stylesheet" href="{{ asset('css/account.css') }}">
@endpush
@php
    $chosen = old('category', $category->value);
    $topicValue = old('topic', $topic);
@endphp
<x-shell :title="__('support.form.title')" :user="$user" :nav="App\Support\SideNav::home($user, 'account')">
    <div class="page acc">
        <a class="lk back" href="{{ route('support.index') }}"><x-icon name="back" /><span>{{ __('support.back') }}</span></a>
        <p class="about"><span>{{ __('support.form.about') }}</span></p>
        <form class="page-form" method="post" action="{{ route('support.store') }}" novalidate>
            @csrf
            <section class="panel" aria-labelledby="kind-title">
                <h2 id="kind-title">{{ __('support.form.kind') }}</h2>
                <div class="acc-kinds">
                    @foreach (TicketCategory::cases() as $case)
                        <label class="acc-kind">
                            <input type="radio" name="category" value="{{ $case->value }}" @checked($chosen === $case->value)>
                            <span class="acc-ico"><x-icon :name="$case->icon()" /></span>
                            <span class="acc-kind-text"><strong>{{ __('support.category.'.$case->value.'.name') }}</strong><small>{{ __('support.category.'.$case->value.'.about') }}</small></span>
                            <span class="acc-tick" aria-hidden="true"><x-icon name="check" /></span>
                        </label>
                    @endforeach
                </div>
                <x-error field="category" id="category-error" />
                <fieldset class="acc-topics">
                    <legend class="pick-label">{{ __('support.form.topic') }}</legend>
                    <div class="acc-pills">
                        @foreach (TicketCategory::topics() as $key)
                            <label class="acc-pill"><input type="radio" name="topic" value="{{ $key }}" @checked($topicValue === $key)><span>{{ __('support.topic.'.$key) }}</span></label>
                        @endforeach
                    </div>
                    <x-error field="topic" id="topic-error" />
                </fieldset>
            </section>
            <section class="panel" aria-labelledby="details-title">
                <h2 id="details-title">{{ __('support.form.body') }}</h2>
                <div class="field">
                    <label for="subject">{{ __('support.form.subject') }}</label>
                    <input class="input" id="subject" name="subject" maxlength="120" value="{{ old('subject') }}" @error('subject') aria-invalid="true" @enderror aria-describedby="subject-hint subject-error">
                    <small class="muted" id="subject-hint">{{ __('support.form.subject_hint') }}</small>
                    <x-error field="subject" id="subject-error" />
                </div>
                <div class="field">
                    <label for="body">{{ __('support.form.body') }}</label>
                    <textarea class="input area" id="body" name="body" rows="6" maxlength="3000" required @error('body') aria-invalid="true" @enderror aria-describedby="body-hint body-error">{{ old('body') }}</textarea>
                    <small class="muted" id="body-hint">{{ __('support.form.body_hint') }}</small>
                    <x-error field="body" id="body-error" />
                </div>
                <p class="alert alert-info" role="note"><x-icon name="lock" /><span>{{ __('support.form.privacy') }}</span></p>
            </section>
            <button class="button primary"><x-icon name="send" /><span>{{ __('support.form.send') }}</span></button>
        </form>
    </div>
</x-shell>
