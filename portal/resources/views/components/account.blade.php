{{-- زر الحساب: الصورة والاسم والصفة، وفي قائمته الإعدادات والدعم واللغة والخروج. --}}
@props(['user'])
@php($title = $user->displayTitle())
<details class="me" data-tour="account">
    <summary title="{{ __('portal.side.account') }}">
        <span class="avatar" aria-hidden="true">@if ($user->photo)<img src="{{ route('account.photo.show', $user->photo) }}" alt="" width="40" height="40">@else{{ mb_substr($user->displayName(), 0, 1) }}@endif</span>
        <span class="me-text">
            <strong>{{ $user->displayName() }}</strong>
            @if ($title)<span class="role">{{ $title }}</span>@endif
        </span>
        <x-icon name="chevron" />
    </summary>
    <div class="menu">
        <div class="menu-me">
            <strong>{{ $user->displayName() }}</strong>
            <bdi dir="ltr">{{ $user->email }}</bdi>
            @if ($title)<span class="role">{{ $title }}</span>@endif
        </div>
        <nav class="menu-links" aria-label="{{ __('account.title') }}">
            <a href="{{ route('account') }}" @if (request()->routeIs('account')) aria-current="page" @endif><x-icon name="user" /><span>{{ __('account.menu.settings') }}</span></a>
            <a href="{{ route('support.index') }}" @if (request()->routeIs('support.*')) aria-current="page" @endif><x-icon name="chat" /><span>{{ __('account.menu.support') }}</span></a>
        </nav>
        <p class="menu-title" id="menu-language"><x-icon name="language" />{{ __('portal.side.language') }}</p>
        <ul aria-labelledby="menu-language">
            @foreach (__('portal.side.languages') as $code => $name)
                <li><a href="{{ route('language', $code) }}" @if ($code === app()->getLocale()) aria-current="true" @endif><x-icon name="check" /><span>{{ $name }}</span></a></li>
            @endforeach
        </ul>
        @if (App\Support\Tour::offered($user))
            <a class="menu-tour" href="{{ App\Support\Tour::url($user) }}" data-tour-replay><x-icon name="route" /><span>{{ __('guide.tour.replay') }}</span></a>
        @endif
        <form method="post" action="{{ route('logout') }}">@csrf<button><x-icon name="exit" /><span>{{ __('portal.sign_out') }}</span></button></form>
    </div>
</details>
