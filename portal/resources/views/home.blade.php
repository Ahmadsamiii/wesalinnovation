<x-shell :title="__('portal.home.title')" :user="$user" :nav="\App\Support\SideNav::home($user)">
    <x-welcome :user="$user" :now="$now" />
    @includeIf('contracts._tasks')
    @includeWhen($user->isProvider(), 'engagements._mine')
    @foreach ($projects as $project)
        @include('meetings._upcoming', ['role' => App\Support\ProjectAccess::role($user, $project)])
    @endforeach
    @if ($projects->isNotEmpty())
        <section class="page" data-tour="projects" aria-labelledby="projects-title">
            <h2 id="projects-title">{{ __('projects.mine') }}</h2>
            <ul class="systems">
                @foreach ($projects as $project)
                    @php($role = App\Support\ProjectAccess::role($user, $project))
                    @php($step = App\Support\Projects\NextStep::of($project, $user, $role))
                    <li>
                        <span class="system-icon"><x-icon name="system-projects" /></span>
                        <h3><a href="{{ route('projects.show', $project) }}">{{ $project->displayName() }}</a></h3>
                        @if ($step)<p>{{ __($step['mine'] ? 'guide.now' : 'guide.waiting') }}: {{ $step['title'] }}</p>@endif
                        <div class="tags"><span class="tag">{{ $project->statusFor($role) }}</span></div>
                    </li>
                @endforeach
            </ul>
        </section>
    @endif
    @if ($systems !== [])
    <section class="page" data-tour="systems" aria-labelledby="systems-title">
        <h2 id="systems-title">{{ __('portal.home.systems') }}</h2>
        <ul class="systems">
            @foreach ($systems as $system => $role)
                @php($link = $links[$system] ?? null)
                <li>
                    <span class="system-icon"><x-icon :name="'system-'.$system" /></span>
                    <h3>{{ __('portal.system.'.$system.'.name') }}</h3>
                    <p>{{ \Illuminate\Support\Facades\Lang::has('portal.role_about.'.$role) ? __('portal.role_about.'.$role) : __('portal.system.'.$system.'.about') }}</p>
                    <div class="tags">
                        <span class="tag">{{ __('portal.role.'.$role.'.'.$user->look()) }}</span>
                        @if ($link)
                            <a class="open" href="{{ $link['url'] }}"><span>{{ __('portal.home.open.'.$link['label']) }}</span><x-icon name="next" /></a>
                        @else
                            <span class="tag soft">{{ __('portal.home.not_open') }}</span>
                        @endif
                    </div>
                </li>
            @endforeach
        </ul>
    </section>
    @endif
    <x-tour :user="$user" name="home" />
</x-shell>
