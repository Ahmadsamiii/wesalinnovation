@use('App\Support\Roles\RoleName')
<x-admin tab="users" :user="$user" :about="__('admin.users.about')">
    <div class="bar">
        <form class="find" method="get" action="{{ route('admin.users') }}" role="search">
            <label class="field">{{ __('admin.users.search') }}
                <input class="input" type="search" name="q" value="{{ $search }}" maxlength="100">
            </label>
            <button class="lk"><x-icon name="search" /><span>{{ __('admin.users.find') }}</span></button>
        </form>
        <a class="button primary" href="{{ route('admin.invite') }}"><x-icon name="plus" /><span>{{ __('admin.users.invite') }}</span></a>
    </div>
    <section class="panel" aria-label="{{ __('admin.tabs.users') }}">
        <ul class="people">
            @forelse ($people as $person)
                <li>
                    <a href="{{ route('admin.user', $person) }}">
                        <span class="avatar" aria-hidden="true">{{ mb_substr($person->displayName(), 0, 1) }}</span>
                        <span class="name">
                            <strong><bdi>{{ $person->displayName() }}</bdi></strong>
                            <span class="muted"><bdi dir="ltr">{{ $person->email }}</bdi></span>
                        </span>
                        <span class="held">
                            @forelse ($roles->get($person->id) ?? [] as $row)
                                <span class="tag{{ $row->role === 'system_admin' ? ' strong' : '' }}">{{ RoleName::of($row->role, $person) }}</span>
                            @empty
                                <span class="muted">{{ __('admin.users.no_roles') }}</span>
                            @endforelse
                        </span>
                        @include('admin._status')
                    </a>
                </li>
            @empty
                <li class="muted">{{ __('admin.users.none') }}</li>
            @endforelse
        </ul>
        @if ($search !== '')
            <a class="lk back" href="{{ route('admin.users') }}"><x-icon name="back" /><span>{{ __('admin.users.all') }}</span></a>
        @endif
        @include('admin._pages', ['pages' => $people])
    </section>
</x-admin>
