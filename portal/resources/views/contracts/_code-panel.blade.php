{{-- رمز البريد الذي يؤكد التوقيع، وبجانبه التوقيع نفسه. $confirm و$resend و$back روابط العقد. --}}
@php($t = fn (string $key): string => __('contracts.ui.code.'.$key))
<section class="panel code-panel" aria-labelledby="code-title">
    <x-panel-head icon="mail" id="code-title" :title="$t('title')" />
    <div class="code-parts">
        <div class="code-enter">
            <p>{{ $t('about') }} <bdi dir="ltr"><strong>{{ $inbox }}</strong></bdi></p>
            <form method="post" action="{{ $confirm }}">
                @csrf
                <x-code-boxes />
                <button class="button primary"><span>{{ $t('confirm') }}</span><x-icon name="next" /></button>
            </form>
            <div class="row between">
                <a class="lk" href="{{ $back }}"><x-icon name="back" /><span>{{ $t('back') }}</span></a>
                <form method="post" action="{{ $resend }}">@csrf<button class="lk"><x-icon name="send" /><span>{{ $t('resend') }}</span></button></form>
            </div>
        </div>
        <div class="code-seen">
            <p class="muted small">{{ $t('seen') }}</p>
            @include('contracts._strokes', ['strokes' => $strokes, 'name' => $signer['name']])
            <p><strong>{{ $signer['name'] }}</strong></p>
            <p class="muted small">{{ implode(__('contracts.ui.details.comma'), array_unique([$signer['title'], ...($signer['entity'] === $signer['name'] ? [] : [$signer['entity']])])) }}</p>
        </div>
    </div>
</section>
