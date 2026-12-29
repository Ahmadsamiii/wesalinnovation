<x-project :project="$project" :user="$user" :role="$role" tab="people">
    <section class="panel" aria-labelledby="members-title">
        <h2 id="members-title">{{ __($manages ? 'projects.people.members' : 'projects.people.invitees') }}</h2>
        <ul class="list">
            @forelse ($members as $member)
                <li>
                    <div>
                        {{-- العميل يرى الاسم الذي كتبه هو، لا اسم الحساب القائم. --}}
                        <strong><bdi>{{ $manages ? $member->user->displayName() : (app()->getLocale() === 'en' ? Str::headline(Str::before($member->user->email, '@')) : $member->invited_name) }}</bdi></strong>
                        <p class="muted"><bdi dir="ltr">{{ $member->user->email }}</bdi> {{ __('projects.role.'.$member->role->value) }}</p>
                    </div>
                    @if ($member->stopped_at)
                        <span class="tag">{{ __('projects.people.stopped') }}</span>
                        @if ($manages)
                            <form method="post" action="{{ route('projects.people.restore', [$project, $member->id]) }}">
                                @csrf
                                <button class="button secondary">{{ __('projects.people.restore') }}</button>
                            </form>
                        @endif
                    @else
                        <details class="confirm">
                            <summary class="button secondary">{{ __('projects.people.stop') }}</summary>
                            <form method="post" action="{{ route('projects.people.stop', [$project, $member->id]) }}">
                                @csrf
                                <p>{{ __('projects.people.stop_warning') }}</p>
                                <button class="button danger">{{ __('projects.people.stop_confirm') }}</button>
                            </form>
                        </details>
                    @endif
                </li>
            @empty
                <li class="muted">{{ __('projects.people.none') }}</li>
            @endforelse
        </ul>
    </section>
    @if ($role === 'owner')
        <section class="panel" aria-labelledby="invite-title">
            <h2 id="invite-title">{{ __('projects.people.invite') }}</h2>
            <p class="muted">{{ __('projects.people.invite_about') }}</p>
            <form class="inline-form" method="post" action="{{ route('projects.people.invite', $project) }}">
                @csrf
                <label class="field">{{ __('projects.people.name') }}
                    <input class="input" name="name" maxlength="100" required>
                </label>
                <label class="field">{{ __('portal.login.email') }}
                    <input class="input" type="email" name="email" dir="ltr" maxlength="255" required>
                </label>
                <button class="button primary">{{ __('projects.people.send_invite') }}</button>
            </form>
        </section>
    @endif
    @if ($manages)
        <section class="panel" aria-labelledby="owner-title">
            <h2 id="owner-title">{{ __('projects.people.add_owner') }}</h2>
            <p class="muted">{{ __('projects.people.add_owner_about') }}</p>
            <form class="inline-form" method="post" action="{{ route('projects.people.owner', $project) }}">
                @csrf
                <label class="field">{{ __('projects.people.name') }}
                    <input class="input" name="name" maxlength="100" required>
                </label>
                <label class="field">{{ __('portal.login.email') }}
                    <input class="input" type="email" name="email" dir="ltr" maxlength="255" required>
                </label>
                <button class="button primary">{{ __('projects.people.add_owner_button') }}</button>
            </form>
        </section>
    @endif
    @if ($approvals->isNotEmpty())
        <section class="panel" aria-labelledby="approvals-title">
            <h2 id="approvals-title">{{ __('projects.people.approvals') }}</h2>
            <ul class="list">
                @foreach ($approvals as $approval)
                    <li>
                        <div>
                            <strong><bdi>{{ app()->getLocale() === 'en' ? Str::headline(Str::before($approval->approver_email, '@')) : $approval->approver_name }}</bdi></strong>
                            <p class="muted"><bdi dir="ltr">{{ $approval->approver_email }}</bdi> <bdi dir="ltr">{{ $approval->approver_phone }}</bdi></p>
                        </div>
                        <span class="tag"><bdi>{{ $approval->ref }}</bdi></span>
                        @if ($approval->outcome !== 'approved')
                            <p class="muted">{{ __('projects.notice.why.'.$approval->outcome) }}</p>
                        @endif
                        @if ($approval->outcome !== 'approved' && ! $members->contains(fn ($member) => $member->user->email === $approval->approver_email && $member->role->value === 'owner' && $member->stopped_at === null))
                            <form method="post" action="{{ route('projects.people.admit', [$project, $approval->id]) }}">
                                @csrf
                                <button class="button secondary">{{ __('projects.people.admit') }}</button>
                            </form>
                        @endif
                    </li>
                @endforeach
            </ul>
        </section>
    @endif
</x-project>
