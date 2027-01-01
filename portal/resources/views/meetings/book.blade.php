@use('App\Support\Meetings\MeetingTime')
@php($kind = $offer->isKickoff() ? 'kickoff.' : '')
<x-open-page :title="__('meetings.'.$kind.'pick')">
    <div class="mt-head">
        <h1>{{ __('meetings.'.$kind.'pick') }}</h1>
        <p><strong>{{ $offer->organisation() }}</strong></p>
        <p class="muted">{{ str_replace(':manager', $offer->host->displayName(), App\Support\Roles\RoleTitles::fit(__('meetings.'.$kind.'pick_about'), $offer->host)) }}</p>
        @if ($offer->isKickoff())<p class="muted">{{ __('meetings.kickoff.hours') }}</p>@endif
    </div>
    @if ($current)
        <p class="alert alert-info"><x-icon name="cal" /><span>{{ __('meetings.changing', ['day' => $current->day(), 'hours' => $current->hours()]) }}
            <a class="mt-keep" href="{{ request()->fullUrlWithQuery(['day' => null, 'time' => null, 'page' => null, 'change' => null]) }}"><x-icon name="undo" /><span>{{ __('meetings.keep') }}</span></a></span></p>
    @endif
    @if ($days === [])
        <p class="alert alert-info"><x-icon name="cal" /><span>{{ __('meetings.none', ['email' => config('intake.reply_to')]) }}</span></p>
    @else
        <section class="panel" id="days" aria-labelledby="days-title">
            @include('meetings._step', ['number' => 1, 'done' => false, 'id' => 'days-title', 'title' => __('meetings.step_day'), 'about' => __('meetings.step_day_about')])
            <ul class="mt-days">
                @foreach ($days as $date)
                    @php($at = MeetingTime::at($date, 0))
                    <li><a href="{{ $to(['day' => $date]) }}#times" @if ($date === $day) aria-current="true" @endif>
                        <span>{{ MeetingTime::format($at, 'dddd') }}</span><strong>{{ MeetingTime::format($at, 'D') }}</strong><span>{{ MeetingTime::format($at, \App\Support\DayFormat::month()) }}</span>
                    </a></li>
                @endforeach
            </ul>
            @if ($pages > 1)
                <div class="mt-pages">
                    @if ($page > 0)<a class="button secondary" href="{{ $to(['page' => $page - 1]) }}#days"><x-icon name="previous" /><span>{{ __('meetings.earlier') }}</span></a>@endif
                    @if ($page < $pages - 1)<a class="button secondary" href="{{ $to(['page' => $page + 1]) }}#days"><span>{{ __('meetings.later') }}</span><x-icon name="next" /></a>@endif
                </div>
            @endif
        </section>
        <section class="panel" id="times" aria-labelledby="times-title">
            @include('meetings._step', ['number' => 2, 'done' => false, 'id' => 'times-title', 'title' => __('meetings.step_time'),
                'about' => $day === null ? __('meetings.choose_day') : __('meetings.step_time_about', ['day' => MeetingTime::format(MeetingTime::at($day, 0), \App\Support\DayFormat::full())])])
            @if (session('error'))
                <p class="alert alert-error" role="alert"><x-icon name="warn" /><span>{{ session('error') }}</span></p>
            @endif
            @foreach (['morning' => array_filter($hours, fn ($hour) => $hour < 12), 'evening' => array_filter($hours, fn ($hour) => $hour >= 12)] as $part => $list)
                @if ($list !== [])
                    <div class="mt-part" role="group" aria-labelledby="part-{{ $part }}">
                        <h3 id="part-{{ $part }}">{{ __('meetings.'.$part) }}</h3>
                        <ul class="mt-times">
                            @foreach ($list as $hour)
                                <li><a href="{{ $to(['day' => $day, 'time' => $hour]) }}#confirm" @if ($start?->hour === $hour) aria-current="true" @endif>{{ MeetingTime::hour(MeetingTime::at($day, $hour)) }}</a></li>
                            @endforeach
                        </ul>
                    </div>
                @endif
            @endforeach
        </section>
        @if ($start !== null)
            <section class="panel" id="confirm" aria-labelledby="confirm-title">
                @include('meetings._step', ['number' => 3, 'done' => false, 'id' => 'confirm-title', 'title' => __('meetings.step_confirm'), 'about' => $offer->contact() ? __('meetings.step_confirm_known') : __('meetings.step_confirm_about')])
                <div class="mt-when">
                    <small>{{ __('meetings.chosen') }}</small>
                    <strong>{{ MeetingTime::day($start) }}</strong>
                    <span>{{ MeetingTime::range($start) }}</span>
                    <small>{{ __('meetings.length') }}{{ __('meetings.comma') }}{{ __('meetings.zone') }}</small>
                </div>
                {{-- من يفتح الرابط لتغيير الموعد لا يرى بيانات من حجزه. --}}
                <form class="mt-form" id="booking-form" method="post" action="{{ $to([]) }}" novalidate>
                    <input type="hidden" name="day" value="{{ $day }}">
                    <input type="hidden" name="time" value="{{ $start->hour }}">
                    @php($contact = $offer->contact())
                    @if ($contact)
                        <p class="mt-who">{{ __('meetings.kickoff.for', ['name' => $contact['name']]) }}</p>
                    @endif
                    @foreach ($contact ? [] : ['name' => ['text', 'name'], 'email' => ['email', 'email'], 'phone' => ['tel', 'tel']] as $field => [$type, $auto])
                        <div class="field">
                            <label for="{{ $field }}">{{ __('meetings.'.$field) }}</label>
                            <input class="input" id="{{ $field }}" name="{{ $field }}" type="{{ $type }}" autocomplete="{{ $auto }}" maxlength="{{ $field === 'email' ? 255 : 100 }}" value="{{ old($field) }}"
                                @if ($field !== 'name') dir="ltr" @endif @if ($field !== 'phone') required @endif @error($field) aria-invalid="true" aria-describedby="{{ $field }}-error" @enderror>
                            <x-error :field="$field" :id="$field.'-error'" />
                        </div>
                    @endforeach
                </form>
            </section>
            @if ($offer->isKickoff())
                @include('meetings.guest')
            @endif
            {{-- آخر ما في الصفحة، ويرسل النموذج كله: بياناته ومن يدعوه. --}}
            <button class="button primary mt-submit" form="booking-form"><span>{{ __('meetings.confirm') }}</span><x-icon name="next" /></button>
        @endif
    @endif
</x-open-page>
