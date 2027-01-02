@php($title = __($meeting->isKickoff() ? 'meetings.kickoff.booked' : 'meetings.booked'))
<x-open-page :title="$title">
    <section class="panel mt-end" role="status">
        <span class="mt-mark ok"><x-icon name="check" /></span>
        <h1>{{ $title }}</h1>
        <div class="mt-when">
            <strong><x-icon name="cal" /><span>{{ $meeting->day() }}</span></strong>
            <span><x-icon name="clock" /><span>{{ $meeting->hours() }}</span></span>
            <small>{{ __('meetings.length') }}{{ __('meetings.comma') }}{{ __('meetings.zone') }}</small>
        </div>
        <dl class="mt-facts">
            <div><dt><x-icon name="people" /><span>{{ __('meetings.fact.organisation') }}</span></dt><dd>{{ $meeting->text('organisation') }}</dd></div>
            <div><dt><x-icon name="user" /><span>{{ App\Support\Roles\RoleTitles::fit(__('meetings.fact.manager'), $meeting->manager) }}</span></dt><dd>{{ $meeting->manager->displayName() }}</dd></div>
        </dl>
        @if ($meeting->guests)
            <p class="muted">{{ __('meetings.guests.invited', ['count' => count($meeting->guests)]) }}</p>
        @endif
        @foreach (['notice' => 'alert-success', 'error' => 'alert-error'] as $flash => $style)
            @if (session($flash))<p class="alert {{ $style }}" role="{{ $flash === 'error' ? 'alert' : 'status' }}">{{ session($flash) }}</p>@endif
        @endforeach
        <p class="muted">{{ App\Support\Roles\RoleTitles::fit(__('meetings.booked_about'), $meeting->manager) }}</p>
        <div class="mt-actions">
            <a class="button secondary" href="{{ App\Support\Meetings\CalendarFile::google($meeting, App\Support\Meetings\CalendarFile::title($meeting)) }}" target="_blank" rel="noopener noreferrer"><x-icon name="cal" /><span>{{ __('meetings.google') }}</span></a>
            <a class="button secondary" href="{{ request()->fullUrlWithQuery(['change' => 1]) }}"><x-icon name="cal" /><span>{{ __('meetings.change') }}</span></a>
        </div>
        @if ($meeting->isKickoff())
            <details class="mt-guest-add" @if ($errors->any()) open @endif>
                <summary class="button secondary"><x-icon name="plus" /><span>{{ __('meetings.invite.button') }}</span></summary>
                <form class="mt-guest-form" method="post" action="{{ request()->fullUrl() }}" novalidate>
                    <input type="hidden" name="invite" value="1">
                    <p class="muted">{{ __('meetings.invite.about') }}</p>
                    <div class="mt-guest">
                        @foreach (['name' => 'text', 'email' => 'email'] as $field => $type)
                            <div class="field">
                                <label for="invite-{{ $field }}">{{ __('meetings.guests.'.$field) }}</label>
                                <input class="input" id="invite-{{ $field }}" name="{{ $field }}" type="{{ $type }}" autocomplete="off" maxlength="{{ $field === 'email' ? 255 : 60 }}" value="{{ old($field) }}"
                                    @if ($field === 'email') dir="ltr" @endif @error($field) aria-invalid="true" aria-describedby="invite-{{ $field }}-error" @enderror>
                                <x-error :field="$field" :id="'invite-'.$field.'-error'" />
                            </div>
                        @endforeach
                    </div>
                    <button class="button primary"><x-icon name="check" /><span>{{ __('meetings.invite.send') }}</span></button>
                </form>
            </details>
        @endif
    </section>
</x-open-page>
