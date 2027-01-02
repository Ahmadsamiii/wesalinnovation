@use('App\Enums\UserStatus')
@push('head')
    <link rel="stylesheet" href="{{ asset('css/admin.css') }}">
    <link rel="stylesheet" href="{{ asset('css/account.css') }}">
@endpush
@php
    $none = __('account.data.none');
    $english = app()->getLocale() === 'en';
    $sections = [
        'personal' => ['user', [
            ['user', 'name', $user->displayName(), false],
            ['language', 'name_en', $user->name_en ?: $none, true],
            ['mail', 'email', $user->email, true],
            ['phone', 'phone', $user->phone ?: $none, true],
            ['cal', 'birth_date', $user->birth_date?->locale(app()->getLocale())->translatedFormat('j F Y') ?: $none, false],
            ['lock', 'national_id', $user->maskedNationalId() ?: $none, true],
        ]],
        'work' => ['doc', [
            ['people', 'department', $department ? ($english ? $department->name_en : $department->name) : $none, false],
            ['doc', 'job_title', $user->displayTitle() ?: $none, false],
            ['app', 'kind', __('account.kind.'.$user->kind->value), false],
            ['cal', 'joined', ($user->activated_at ?? $user->created_at)?->timezone('Asia/Riyadh')->locale(app()->getLocale())->translatedFormat('j F Y') ?: $none, false],
        ]],
    ];
@endphp
<x-shell :title="__('account.title')" :user="$user" :nav="App\Support\SideNav::home($user, 'account')">
    <div class="page acc">
        <section class="acc-hero" aria-labelledby="me-title">
            <span class="acc-avatar" aria-hidden="true">{{ mb_substr($user->displayName(), 0, 1) }}</span>
            <div class="acc-id">
                <h2 id="me-title"><bdi>{{ $user->displayName() }}</bdi></h2>
                @if ($user->displayTitle())<p>{{ $user->displayTitle() }}</p>@endif
                <p class="acc-mail"><x-icon name="mail" /><bdi dir="ltr">{{ $user->email }}</bdi></p>
            </div>
            <dl class="acc-stats">
                <div><dt>{{ __('account.hero.status') }}</dt><dd><x-icon name="check" />{{ __('admin.status.'.$user->status->value) }}</dd></div>
                <div><dt>{{ __('account.hero.last_login') }}</dt><dd>@if ($user->last_login_at) @include('admin._time', ['date' => $user->last_login_at->timezone('Asia/Riyadh')]) @else {{ __('account.hero.first') }} @endif</dd></div>
                <div><dt>{{ __('account.hero.open') }}</dt><dd class="num">{{ $counts['open'] + $counts['answered'] }}</dd></div>
            </dl>
        </section>
        <div class="acc-grid">
            <div class="acc-main">
                @foreach ($sections as $section => [$sectionIcon, $facts])
                    <section class="panel" aria-labelledby="{{ $section }}-title">
                        <x-panel-head :icon="$sectionIcon" id="{{ $section }}-title" :title="__('account.'.$section.'.title')" :about="__('account.'.$section.'.about')">
                            <span class="tag"><x-icon name="lock" />{{ __('account.data.locked') }}</span>
                        </x-panel-head>
                        <dl class="acc-facts">
                            @foreach ($facts as [$icon, $key, $value, $ltr])
                                <div><span class="acc-ico"><x-icon :name="$icon" /></span><dt>{{ __('account.data.'.$key) }}</dt><dd>@if ($ltr && $value !== $none)<bdi dir="ltr">{{ $value }}</bdi>@else{{ $value }}@endif</dd></div>
                            @endforeach
                            @if ($section === 'work' && $roles !== [])
                                <div class="wide"><span class="acc-ico"><x-icon name="key" /></span><dt>{{ __('account.data.roles') }}</dt><dd class="held">@foreach ($roles as $role)<span class="tag soft">{{ $role }}</span>@endforeach</dd></div>
                            @endif
                        </dl>
                    </section>
                @endforeach
                <section class="acc-cta" aria-labelledby="edit-title">
                    <span class="acc-ico big"><x-icon name="pen" /></span>
                    <div>
                        <h2 id="edit-title">{{ __('account.edit.title') }}</h2>
                        <p>{{ __('account.edit.about') }}</p>
                    </div>
                    <a class="button primary" href="{{ route('support.create', ['category' => 'data']) }}"><x-icon name="pen" /><span>{{ __('account.edit.button') }}</span></a>
                </section>
            </div>
            <aside class="acc-side">
                <section class="panel" aria-labelledby="sec-title">
                    <x-panel-head icon="app" id="sec-title" :title="__('account.security.title')" :about="__('account.security.about')" />
                    <dl class="acc-lines">
                        <div><dt>{{ __('account.security.mail') }}</dt><dd><span class="state state-{{ in_array('mail', $methods, true) ? 'ok' : 'wait' }}">{{ __('account.security.'.(in_array('mail', $methods, true) ? 'on' : 'off')) }}</span></dd></div>
                        @if ($user->isStaff())
                            <div><dt>{{ __('account.security.app') }}</dt><dd><span class="state state-{{ in_array('app', $methods, true) ? 'ok' : 'wait' }}">{{ __('account.security.'.(in_array('app', $methods, true) ? 'on' : 'off')) }}</span></dd></div>
                            <div><dt>{{ __('account.security.codes') }}</dt><dd class="num">{{ $codes }}</dd></div>
                        @endif
                    </dl>
                    <p class="muted">{{ __('account.security.help') }}</p>
                    <a class="lk" href="{{ route('support.create', ['category' => 'access']) }}"><x-icon name="lock" /><span>{{ __('account.security.help_button') }}</span></a>
                </section>
                <section class="panel" aria-labelledby="prefs-title">
                    <x-panel-head icon="language" id="prefs-title" :title="__('account.prefs.title')" :about="__('account.prefs.about')" />
                    <div class="acc-langs">
                        @foreach (__('portal.side.languages') as $code => $name)
                            <a href="{{ route('language', $code) }}" @if ($code === app()->getLocale()) aria-current="true" @endif><x-icon name="check" /><span>{{ $name }}</span></a>
                        @endforeach
                    </div>
                </section>
                <section class="panel" aria-labelledby="tickets-title">
                    <x-panel-head icon="chat" id="tickets-title" :title="__('account.tickets.title')" :about="__('account.tickets.about')" />
                    @forelse ($recent as $ticket)
                        @if ($loop->first)<ul class="acc-tickets">@endif
                        <li><a href="{{ route('support.show', $ticket) }}">
                            <span class="acc-ico small"><x-icon :name="$ticket->category->icon()" /></span>
                            <span class="acc-t"><strong><bdi>{{ $ticket->title() }}</bdi></strong><small>{{ $ticket->reference() }}</small></span>
                            @include('support._status')
                        </a></li>
                        @if ($loop->last)</ul>@endif
                    @empty
                        <p class="muted">{{ __('account.tickets.none') }}</p>
                    @endforelse
                    <div class="acc-links">
                        <a class="lk" href="{{ route('support.index') }}"><x-icon name="inbox" /><span>{{ __('account.tickets.all') }}</span></a>
                        <a class="lk" href="{{ route('support.create') }}"><x-icon name="plus" /><span>{{ __('account.tickets.new') }}</span></a>
                    </div>
                </section>
            </aside>
        </div>
    </div>
</x-shell>
