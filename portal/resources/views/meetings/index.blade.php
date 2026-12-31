@use('App\Models\MeetingHours')
@use('App\Support\Meetings\MeetingTime')
@push('head')
    <link rel="stylesheet" href="{{ asset('css/meetings.css') }}">
    <script src="{{ asset('js/meetings.js') }}" defer></script>
@endpush
@php
    $usual = $day === MeetingHours::USUAL;
    $hours = $calendar->hours($day);
    $booked = $calendar->booked($day);
    $name = $usual ? __('meetings.usual') : MeetingTime::day(MeetingTime::at($day, 0));
@endphp
<x-shell :title="__('meetings.title')" :user="$user" :nav="\App\Support\SideNav::home($user, 'meetings')">
    <div class="page">
        <x-flash />
        @if ($hosts->count() > 1)
            <nav class="filter" aria-label="{{ __('meetings.hosts') }}">
                @foreach ($hosts as $one)
                    <a class="chip-button" href="{{ route('meetings.index', ['manager' => $one->id]) }}" @if ($one->is($host)) aria-current="true" @endif>{{ $one->displayName() }}</a>
                @endforeach
            </nav>
        @endif
        <section class="panel" aria-labelledby="next-title">
            <x-panel-head icon="cal" id="next-title" :title="__('meetings.next')" :count="$meetings->count() ?: null" />
            <ul class="cards two-up">
                @forelse ($meetings as $meeting)
                    <li class="item">
                        <span class="mt-date" aria-hidden="true"><strong>{{ MeetingTime::format($meeting->start(), 'D') }}</strong>{{ MeetingTime::format($meeting->start(), 'MMM') }}</span>
                        <div class="item-body">
                            <strong>{{ $meeting->text('organisation') }}</strong>
                            <p>{{ $meeting->day() }}<br><b>{{ $meeting->hours() }}</b></p>
                            <p class="muted">{{ $meeting->contact_name }}<br><a class="link" href="mailto:{{ $meeting->contact_email }}"><bdi dir="ltr">{{ $meeting->contact_email }}</bdi></a>
                                @if ($meeting->contact_phone)<br><a class="link" href="tel:{{ $meeting->contact_phone }}"><bdi dir="ltr">{{ $meeting->contact_phone }}</bdi></a>@endif</p>
                            @if ($meeting->isKickoff())
                                <details class="confirm">
                                    <summary class="button secondary"><x-icon name="plus" /><span>{{ __('meetings.invite.button') }}</span></summary>
                                    <form method="post" action="{{ route('meetings.invite', $meeting->id) }}">
                                        @csrf
                                        <p>{{ __('meetings.invite.about') }}</p>
                                        <div class="field"><label for="invite-name-{{ $meeting->id }}">{{ __('meetings.guests.name') }}</label><input class="input" id="invite-name-{{ $meeting->id }}" name="name" type="text" maxlength="60" required></div>
                                        <div class="field"><label for="invite-email-{{ $meeting->id }}">{{ __('meetings.guests.email') }}</label><input class="input" id="invite-email-{{ $meeting->id }}" name="email" type="email" dir="ltr" maxlength="255" required></div>
                                        <button class="button primary"><x-icon name="check" /><span>{{ __('meetings.invite.send') }}</span></button>
                                    </form>
                                </details>
                            @endif
                            <details class="confirm">
                                <summary class="button secondary"><x-icon name="close" /><span>{{ __('meetings.cancel') }}</span></summary>
                                <form method="post" action="{{ route('meetings.cancel', $meeting->id) }}">
                                    @csrf
                                    <p>{{ __('meetings.cancel_warning') }}</p>
                                    <button class="button danger"><x-icon name="close" /><span>{{ __('meetings.cancel_confirm') }}</span></button>
                                </form>
                            </details>
                        </div>
                    </li>
                @empty
                    <li class="muted">{{ __('meetings.next_none') }}</li>
                @endforelse
            </ul>
        </section>
        <section class="panel" id="hours" aria-labelledby="hours-title">
            <x-panel-head icon="clock" id="hours-title" :title="__('meetings.hours')" :about="__('meetings.hours_about')" />
            <nav class="mt-strip" aria-label="{{ __('meetings.days') }}">
                <a href="{{ route('meetings.index', ['manager' => $host->id]) }}#hours" @if ($usual) aria-current="true" @endif><strong>{{ __('meetings.usual') }}</strong><small>{{ __('meetings.day_open', ['count' => count($calendar->hours(MeetingHours::USUAL))]) }}</small></a>
                @foreach ($calendar->days() as $date)
                    @php([$key, $left] = [$date->toDateString(), count(array_diff($calendar->hours($date->toDateString()), array_keys($calendar->booked($date->toDateString()))))])
                    <a href="{{ route('meetings.index', ['manager' => $host->id, 'day' => $key]) }}#hours" @if ($key === $day) aria-current="true" @endif @class(['shut' => $left === 0])>
                        <span>{{ MeetingTime::format($date, 'dddd') }}</span><strong>{{ MeetingTime::format($date, 'D MMMM') }}</strong><small>{{ $left ? __('meetings.day_open', ['count' => $left]) : __('meetings.day_closed') }}</small>
                    </a>
                @endforeach
            </nav>
            <form class="mt-hours" method="post" action="{{ route('meetings.hours') }}" aria-labelledby="day-title">
                @csrf
                <input type="hidden" name="manager" value="{{ $host->id }}">
                <input type="hidden" name="day" value="{{ $day }}">
                <div>
                    <h3 id="day-title">{{ $name }}</h3>
                    <p class="muted">{{ __($usual ? 'meetings.usual_about' : ($calendar->isSpecial($day) ? 'meetings.day_special' : 'meetings.day_usual')) }} {{ __('meetings.press') }}</p>
                </div>
                <ul class="mt-slots">
                    @foreach (MeetingTime::starts() as $hour)
                        @php([$time, $meeting] = [MeetingTime::hour(MeetingTime::at(now()->toDateString(), $hour)), $booked[$hour] ?? null])
                        <li>
                            @if ($meeting)
                                @if (in_array($hour, $hours, true))<input type="hidden" name="hours[]" value="{{ $hour }}">@endif
                                <span class="mt-slot taken"><strong>{{ $time }}</strong><small><x-icon name="cal" />{{ __('meetings.state_booked') }}</small></span>
                            @else
                                <label class="mt-slot"><input type="checkbox" name="hours[]" value="{{ $hour }}" @checked(in_array($hour, $hours, true))>
                                    <strong>{{ $time }}</strong>
                                    <small class="on"><x-icon name="check" />{{ __('meetings.state_open') }}</small><small class="off"><x-icon name="stop" />{{ __('meetings.state_closed') }}</small></label>
                            @endif
                        </li>
                    @endforeach
                </ul>
                <div class="mt-acts">
                    <button class="button save" name="act" value="save"><x-icon name="save" /><span>{{ __('meetings.save') }}</span></button>
                    <button class="button secondary" name="act" value="open"><x-icon name="check" /><span>{{ __('meetings.open_all') }}</span></button>
                    <button class="button secondary" name="act" value="close"><x-icon name="stop" /><span>{{ __('meetings.close_all') }}</span></button>
                    @if (! $usual && $calendar->isChanged($day))
                        <button class="button secondary" name="act" value="reset"><x-icon name="undo" /><span>{{ __('meetings.reset') }}</span></button>
                    @endif
                </div>
            </form>
        </section>
    </div>
</x-shell>
