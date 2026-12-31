{{-- موعد اجتماع الانطلاق القادم، لصاحب المشروع ومديره: الوقت بتوقيت الرياض وزر يفتح الموعد. --}}
@foreach (App\Support\Meetings\Upcoming::for($user, $project, $role) as $next)
    <section class="panel mt-next" aria-labelledby="mt-next-{{ $project->id }}">
        <span class="ph-icon"><x-icon name="cal" /></span>
        <div class="mt-next-text">
            <p class="next-eye">{{ __('meetings.upcoming.eye') }}</p>
            <h2 id="mt-next-{{ $project->id }}">{{ $next['meeting']->day() }}</h2>
            <p class="mt-next-time">{{ $next['meeting']->hours() }}{{ __('meetings.comma') }}{{ __('meetings.zone') }}</p>
            <p class="muted">{{ $project->displayName() }}</p>
        </div>
        @if ($next['url'])
            <a class="button primary" href="{{ $next['url'] }}"><x-icon name="cal" /><span>{{ __($role === 'owner' ? 'meetings.upcoming.owner' : 'meetings.upcoming.manager') }}</span></a>
        @endif
    </section>
@endforeach
