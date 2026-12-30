@use('App\Support\Roles\RoleName')
<x-admin tab="roles" :user="$user" :about="__('admin.backups.about')">
    <form class="page-form" method="post" action="{{ route('admin.roles.save') }}">
        @csrf
        <input type="hidden" name="seen" value="{{ $seen }}">
        <div class="role-board">
        @foreach ($systems as $system => $rows)
            <section class="panel" aria-labelledby="system-{{ $system }}">
                <h2 id="system-{{ $system }}">{{ __('portal.system.'.$system.'.name') }}</h2>
                <ul class="list roles">
                    @foreach ($rows as $row)
                        @php($names = fn (array $people): string => implode(__('admin.backups.separator'), array_map(fn ($person) => $person->displayName(), $people)))
                        <li>
                            <div>
                                <strong>{{ RoleName::of($row['role']) }}</strong>
                                <p>
                                    @if ($row['holders'] === [])
                                        <span class="tag vacant">{{ __('admin.backups.vacant') }}</span>
                                    @else
                                        <bdi>{{ $names($row['holders']) }}</bdi>
                                    @endif
                                </p>
                                @if ($row['waiting'] !== [])
                                    <p class="muted">{{ __('admin.backups.waiting', ['names' => $names($row['waiting'])]) }}</p>
                                @endif
                                @if (in_array($row['role'], ['ceo', 'system_admin'], true))
                                    <p class="muted">{{ __('admin.backups.about_'.$row['role']) }}</p>
                                @endif
                            </div>
                            @if ($row['takesBackup'])
                                <label class="field">{{ __('admin.backups.label') }}
                                    <select class="input" name="backup[{{ $system }}][{{ $row['role'] }}]" aria-label="{{ __('admin.backups.label') }}: {{ RoleName::of($row['role']) }}">
                                        <option value="">{{ __('admin.backups.none') }}</option>
                                        @if ($row['backup'] && ! $row['backup']->isActive())
                                            <option value="{{ $row['backup']->id }}" selected>{{ __('admin.backups.inactive', ['name' => $row['backup']->displayName()]) }}</option>
                                        @endif
                                        @foreach ($staff as $person)
                                            <option value="{{ $person->id }}" @selected($row['backup']?->id === $person->id)>{{ $person->displayName() }}</option>
                                        @endforeach
                                    </select>
                                </label>
                            @endif
                        </li>
                    @endforeach
                </ul>
            </section>
        @endforeach
        </div>
        <button class="button primary"><x-icon name="save" /><span>{{ __('admin.backups.save') }}</span></button>
    </form>
</x-admin>
