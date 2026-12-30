<x-open-page :title="__('meetings.booked')">
    <section class="panel mt-end" role="status">
        <span class="mt-mark ok"><x-icon name="check" /></span>
        <h1>{{ __('meetings.booked') }}</h1>
        <div class="mt-when">
            <strong>{{ $meeting->day() }}</strong>
            <span>{{ $meeting->hours() }}</span>
            <small>{{ __('meetings.length') }}{{ __('meetings.comma') }}{{ __('meetings.zone') }}</small>
        </div>
        <dl class="mt-facts">
            <div><dt>{{ __('meetings.fact.organisation') }}</dt><dd>{{ $meeting->text('organisation') }}</dd></div>
            <div><dt>{{ App\Support\Roles\RoleTitles::fit(__('meetings.fact.manager'), $meeting->manager) }}</dt><dd>{{ $meeting->manager->displayName() }}</dd></div>
        </dl>
        <p class="muted">{{ App\Support\Roles\RoleTitles::fit(__('meetings.booked_about'), $meeting->manager) }}</p>
        <a class="button secondary" href="{{ request()->fullUrlWithQuery(['change' => 1]) }}"><x-icon name="cal" /><span>{{ __('meetings.change') }}</span></a>
    </section>
</x-open-page>
