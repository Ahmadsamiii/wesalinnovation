{{-- موعد اجتماع الانطلاق القادم، لصاحب المشروع ومديره: الوقت بتوقيت الرياض وزر يفتح الموعد. --}}
@foreach (App\Support\Meetings\Upcoming::for($user, $project, $role) as $next)
    <section class="panel next-card mt-next" aria-labelledby="mt-next-{{ $project->id }}">
        <div class="next-now">
            <span class="ph-icon"><x-icon name="cal" /></span>
            <div class="next-text">
                <p class="next-eye">{{ __('meetings.upcoming.eye') }}</p>
                <h2 id="mt-next-{{ $project->id }}">{{ $next['meeting']->day() }}</h2>
                <p class="mt-next-time">{{ $next['meeting']->hours() }}{{ __('meetings.comma') }}{{ __('meetings.zone') }}</p>
                <p class="muted">{{ $project->displayName() }}</p>
            </div>
            @if ($next['url'])
                <a class="button primary" href="{{ $next['url'] }}"><span>{{ __($role === 'owner' ? 'meetings.upcoming.owner' : 'meetings.upcoming.manager') }}</span><x-icon name="next" /></a>
            @endif
        </div>
    </section>
@endforeach
