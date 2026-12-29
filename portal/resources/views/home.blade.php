<x-shell :title="__('portal.home.title')" :user="$user">
    @php($locale = app()->getLocale())
    <section class="hero">
        <h1>{{ __('portal.home.welcome', ['name' => \Illuminate\Support\Str::before($user->displayName(), ' ')]) }}</h1>
        <p data-day="{{ $now->format('Y-m-d') }}">{{ $now->locale($locale)->isoFormat('dddd D MMMM YYYY') }}</p>
        <p class="clock">{{ __('portal.home.riyadh') }} <bdi data-clock="{{ $locale }}">{{ $now->locale($locale)->isoFormat($locale === 'ar' ? 'h:mm:ss a' : 'h:mm:ss A') }}</bdi></p>
    </section>
    <section class="page" aria-labelledby="systems-title">
        <h2 id="systems-title">{{ __('portal.home.systems') }}</h2>
        <ul class="systems">
            @foreach ($systems as $system => $role)
                <li>
                    <span class="system-icon"><x-icon :name="'system-'.$system" /></span>
                    <h3>{{ __('portal.system.'.$system.'.name') }}</h3>
                    <p>{{ \Illuminate\Support\Facades\Lang::has('portal.role_about.'.$role) ? __('portal.role_about.'.$role) : __('portal.system.'.$system.'.about') }}</p>
                    <div class="tags">
                        <span class="tag">{{ __('portal.role.'.$role.'.'.$user->gender->look()) }}</span>
                        <span class="tag soft">{{ __('portal.home.not_open') }}</span>
                    </div>
                </li>
            @endforeach
        </ul>
    </section>
</x-shell>
