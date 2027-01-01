{{-- الموعد المختار: اليوم والتاريخ والوقت، لكل منها أيقونته. --}}
<div class="mt-chosen">
    <p class="mt-chosen-title">{{ __('meetings.chosen') }}</p>
    <dl>
        @foreach ([
            ['sun', 'day', App\Support\Meetings\MeetingTime::format($moment, 'dddd')],
            ['cal', 'date', App\Support\Meetings\MeetingTime::format($moment, App\Support\DayFormat::date())],
            ['clock', 'time', App\Support\Meetings\MeetingTime::range($moment)],
        ] as [$icon, $label, $value])
            <div>
                <span class="mt-chosen-icon"><x-icon :name="$icon" /></span>
                <dt>{{ __('meetings.when.'.$label) }}</dt>
                <dd>{{ $value }}</dd>
            </div>
        @endforeach
    </dl>
    <p class="mt-chosen-note">{{ __('meetings.length') }}{{ __('meetings.comma') }}{{ __('meetings.zone') }}</p>
</div>
