{{-- القائمة الجانبية. على الجوال تُفتح فوق الصفحة من زر الشريط، وتُغلق بالضغط خارجها. --}}
@props(['user', 'groups', 'label'])
<aside class="side" id="side" popover>
    <div class="side-head">
        <a class="brand" href="{{ route('home') }}">
            <picture>
                <source srcset="{{ asset('images/logo-white.png') }}" media="(prefers-color-scheme: dark)">
                <img src="{{ asset('images/logo.png') }}" alt="{{ __('portal.company') }}" width="160" height="53">
            </picture>
        </a>
        <button class="tool side-close" type="button" popovertarget="side" popovertargetaction="hide" aria-label="{{ __('portal.side.close') }}"><x-icon name="close" /></button>
        <button class="side-fold" type="button" aria-expanded="true" aria-controls="side-nav" aria-label="{{ __('portal.side.fold') }}" data-unfold="{{ __('portal.side.unfold') }}" hidden><x-icon name="fold" /></button>
    </div>
    <span class="avatar side-me" aria-hidden="true">{{ mb_substr($user->displayName(), 0, 1) }}</span>
    <nav id="side-nav" aria-label="{{ $label }}">
        @foreach ($groups as $at => $group)
            <p class="side-title" id="side-{{ $at }}">{{ $group['title'] }}</p>
            <ul aria-labelledby="side-{{ $at }}">
                @foreach ($group['items'] as $item)
                    <li><a href="{{ $item['url'] }}" data-tip="{{ $item['label'] }}" @if ($item['current']) aria-current="page" @endif><x-icon :name="$item['icon']" /><span>{{ $item['label'] }}</span></a></li>
                @endforeach
            </ul>
        @endforeach
        <ul class="side-end">
            @if (! request()->routeIs('home', 'notices.*') && \App\Support\SideNav::hasHome($user))
                <li><a href="{{ route('home') }}" data-tip="{{ __('portal.home.title') }}"><x-icon name="home" /><span>{{ __('portal.home.title') }}</span></a></li>
            @endif
            <li><form method="post" action="{{ route('logout') }}">@csrf<button class="side-exit" data-tip="{{ __('portal.sign_out') }}"><x-icon name="exit" /><span>{{ __('portal.sign_out') }}</span></button></form></li>
        </ul>
    </nav>
</aside>
