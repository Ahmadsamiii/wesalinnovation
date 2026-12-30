<x-project :project="$project" :user="$user" :role="$role" tab="people">
    <section class="panel" aria-labelledby="members-title">
        <x-panel-head icon="people" id="members-title" :title="__($manages ? 'projects.people.members' : 'projects.people.invitees')" :count="$members->count() ?: null" />
        <ul class="cards two-up">
            @forelse ($members as $member)
                {{-- العميل يرى الاسم الذي كتبه هو، لا اسم الحساب القائم. --}}
                @php($name = $manages ? $member->user->displayName() : (app()->getLocale() === 'en' ? Str::headline(Str::before($member->user->email, '@')) : $member->invited_name))
                <li class="item">
                    <span class="avatar" aria-hidden="true">{{ mb_substr($name, 0, 1) }}</span>
                    <div class="item-body">
                        <strong><bdi>{{ $name }}</bdi></strong>
                        <p class="muted"><bdi dir="ltr">{{ $member->user->email }}</bdi></p>
                        <span class="tag">{{ __('projects.role.'.$member->role->value) }}</span>
                    </div>
                    <div class="item-end">
                    @if ($member->stopped_at)
                        <span class="tag">{{ __('projects.people.stopped') }}</span>
                        @if ($manages)
                            <form method="post" action="{{ route('projects.people.restore', [$project, $member->id]) }}">
                                @csrf
                                <button class="button secondary"><x-icon name="undo" /><span>{{ __('projects.people.restore') }}</span></button>
                            </form>
                        @endif
                    @else
                        <details class="confirm">
                            <summary class="button secondary"><x-icon name="stop" /><span>{{ __('projects.people.stop') }}</span></summary>
                            <form method="post" action="{{ route('projects.people.stop', [$project, $member->id]) }}">
                                @csrf
                                <p>{{ __('projects.people.stop_warning') }}</p>
                                <button class="button danger"><x-icon name="stop" /><span>{{ __('projects.people.stop_confirm') }}</span></button>
                            </form>
                        </details>
                    @endif
                    </div>
                </li>
            @empty
                <li class="muted">{{ __('projects.people.none') }}</li>
            @endforelse
        </ul>
    </section>
    @if ($role === 'owner')
        <section class="panel" aria-labelledby="invite-title">
            <x-panel-head icon="invite" id="invite-title" :title="__('projects.people.invite')" :about="__('projects.people.invite_about')" />
            <form class="inline-form" method="post" action="{{ route('projects.people.invite', $project) }}">
                @csrf
                <label class="field">{{ __('projects.people.name') }}
                    <input class="input" name="name" maxlength="100" required>
                </label>
                <label class="field">{{ __('portal.login.email') }}
                    <input class="input" type="email" name="email" dir="ltr" maxlength="255" required>
                </label>
                <button class="button primary"><x-icon name="send" /><span>{{ __('projects.people.send_invite') }}</span></button>
            </form>
        </section>
    @endif
    @if ($manages)
        <section class="panel" aria-labelledby="owner-title">
            <x-panel-head icon="invite" id="owner-title" :title="__('projects.people.add_owner')" :about="__('projects.people.add_owner_about')" />
            <form class="inline-form" method="post" action="{{ route('projects.people.owner', $project) }}">
                @csrf
                <label class="field">{{ __('projects.people.name') }}
                    <input class="input" name="name" maxlength="100" required>
                </label>
                <label class="field">{{ __('portal.login.email') }}
                    <input class="input" type="email" name="email" dir="ltr" maxlength="255" required>
                </label>
                <button class="button primary"><x-icon name="plus" /><span>{{ __('projects.people.add_owner_button') }}</span></button>
            </form>
        </section>
    @endif
    @if ($approvals->isNotEmpty())
        <section class="panel" aria-labelledby="approvals-title">
            <x-panel-head icon="inbox" id="approvals-title" :title="__('projects.people.approvals')" />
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
                                <button class="button secondary"><x-icon name="plus" /><span>{{ __('projects.people.admit') }}</span></button>
                            </form>
                        @endif
                    </li>
                @endforeach
            </ul>
        </section>
    @endif
</x-project>
