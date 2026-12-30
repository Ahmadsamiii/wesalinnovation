<x-shell :title="__('portal.home.title')" :user="$user">
    @php($locale = app()->getLocale())
    <section class="hero">
        <h1>{{ __('portal.home.welcome', ['name' => \Illuminate\Support\Str::before($user->displayName(), ' ')]) }}</h1>
        <p data-day="{{ $now->format('Y-m-d') }}">{{ $now->locale($locale)->isoFormat('dddd D MMMM YYYY') }}</p>
        <p class="clock">{{ __('portal.home.riyadh') }} <bdi data-clock="{{ $locale }}">{{ $now->locale($locale)->isoFormat($locale === 'ar' ? 'h:mm:ss a' : 'h:mm:ss A') }}</bdi></p>
    </section>
    @if (session('notice'))
        <div class="page"><p class="alert alert-success" role="status"><x-icon name="check" /><span>{{ session('notice') }}</span></p></div>
    @endif
    @includeIf('contracts._tasks')
    @if ($projects->isNotEmpty())
        <section class="page" aria-labelledby="projects-title">
            <h2 id="projects-title">{{ __('projects.mine') }}</h2>
            <ul class="systems">
                @foreach ($projects as $project)
                    <li>
                        <span class="system-icon"><x-icon name="system-projects" /></span>
                        <h3><a href="{{ route('projects.show', $project) }}">{{ $project->displayName() }}</a></h3>
                        <div class="tags"><span class="tag">{{ __('projects.status.'.$project->status) }}</span></div>
                    </li>
                @endforeach
            </ul>
        </section>
    @endif
    @if ($systems !== [])
    <section class="page" aria-labelledby="systems-title">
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
                            <a class="open" href="{{ $link['url'] }}">{{ __('portal.home.open.'.$link['label']) }}</a>
                        @else
                            <span class="tag soft">{{ __('portal.home.not_open') }}</span>
                        @endif
                    </div>
                </li>
            @endforeach
        </ul>
    </section>
    @endif
</x-shell>
