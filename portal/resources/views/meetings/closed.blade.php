<x-open-page :title="__('meetings.closed')">
    <section class="panel mt-end">
        <span class="mt-mark"><x-icon name="cal" /></span>
        <h1>{{ __('meetings.closed') }}</h1>
        <p class="muted">{{ __('meetings.closed_about', ['email' => config('intake.reply_to')]) }}</p>
    </section>
</x-open-page>
