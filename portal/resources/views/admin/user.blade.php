@use('App\Enums\PortalSystem')
@use('App\Enums\UserStatus')
@use('App\Support\Roles\RoleName')
<x-admin tab="users" :user="$user" :heading="$person->displayName()" :about="$person->displayTitle()">
    <a class="lk back" href="{{ route('admin.users') }}"><x-icon name="back" /><span>{{ __('admin.user.back') }}</span></a>
    <section class="panel" aria-labelledby="details-title">
        <h2 id="details-title">{{ __('admin.user.details') }}</h2>
        <dl class="rows">
            <div><dt>{{ __('admin.user.email') }}</dt><dd><bdi dir="ltr">{{ $person->email }}</bdi></dd></div>
            @if ($person->status === UserStatus::Invited)
                <div><dt>{{ __('admin.invite.personal') }}</dt><dd><bdi dir="ltr">{{ $person->personal_email }}</bdi></dd></div>
            @endif
            <div><dt>{{ __('admin.user.status') }}</dt><dd>@include('admin._status')</dd></div>
            @if ($department)
                <div><dt>{{ __('admin.user.department') }}</dt><dd>{{ app()->getLocale() === 'en' ? $department->name_en : $department->name }}</dd></div>
            @endif
            <div><dt>{{ __('admin.user.last_login') }}</dt><dd>@if ($person->last_login_at) @include('admin._time', ['date' => $person->last_login_at->timezone('Asia/Riyadh')]) @else {{ __('admin.user.never') }} @endif</dd></div>
        </dl>
        @if ($person->status === UserStatus::Invited)
            <a class="lk" href="{{ route('admin.invite', ['user' => $person->id]) }}"><x-icon name="send" /><span>{{ __('admin.user.again') }}</span></a>
        @endif
    </section>
    <form class="panel" method="post" action="{{ route('admin.user.roles', $person) }}" aria-labelledby="roles-title">
        @csrf
        <input type="hidden" name="seen" value="{{ implode(',', $held) }}">
        <h2 id="roles-title">{{ __('admin.roles.title') }}</h2>
        <p class="muted">{{ __('admin.roles.about') }}</p>
        <div class="role-groups">
            @foreach (PortalSystem::forAdmin() as $system)
                <fieldset>
                    <legend>{{ __('portal.system.'.$system->value.'.name') }}</legend>
                    @foreach ($system->assignableRoles() as $role)
                        @php($pair = $system->value.'.'.$role)
                        <label class="check">
                            <input type="checkbox" name="roles[{{ $system->value }}][]" value="{{ $role }}" @checked(in_array($pair, $held, true))>
                            <span>
                                <b>{{ RoleName::of($role, $person) }}</b>
                                @if (Lang::has('admin.roles.note.'.$role))
                                    <small>{{ __('admin.roles.note.'.$role) }}</small>
                                @endif
                                @if (in_array($pair, $only, true))
                                    <small class="warned">{{ __('admin.roles.only') }}</small>
                                @endif
                            </span>
                        </label>
                    @endforeach
                </fieldset>
            @endforeach
        </div>
        <button class="button primary"><x-icon name="save" /><span>{{ __('admin.roles.save') }}</span></button>
    </form>
    <section class="panel" aria-labelledby="account-title">
        @if ($person->status === UserStatus::Suspended)
            <h2 id="account-title">{{ __('admin.user.account_restore') }}</h2>
            <p>{{ __($person->activated_at === null ? 'admin.user.about_restore_invited' : 'admin.user.about_restore') }}</p>
            <form method="post" action="{{ route('admin.user.restore', $person) }}">
                @csrf
                <button class="lk"><x-icon name="undo" /><span>{{ __('admin.user.restore') }}</span></button>
            </form>
        @else
            <h2 id="account-title">{{ __('admin.user.account') }}</h2>
            @if ($person->is($user))
                <p>{{ __('admin.user.self') }}</p>
            @else
                <p>{{ __('admin.user.about_suspend') }}</p>
                @if ($vacated !== '')
                    <p>{{ __('admin.user.vacates', ['roles' => $vacated]) }}</p>
                @endif
                @if ($openProjects)
                    <p>{{ __('admin.user.open_projects') }}</p>
                @endif
                <details class="confirm">
                    <summary class="lk"><x-icon name="stop" /><span>{{ __('admin.user.suspend') }}</span></summary>
                    <form method="post" action="{{ route('admin.user.suspend', $person) }}">
                        @csrf
                        <p>{{ __('admin.user.suspend_warning') }}</p>
                        <button class="button danger"><x-icon name="stop" /><span>{{ __('admin.user.suspend_confirm') }}</span></button>
                    </form>
                </details>
            @endif
        @endif
    </section>
</x-admin>
