@php($t = fn (string $key): string => __('contracts.ui.code.'.$key))
<x-contract :project="$project" :contract="$contract" :user="$user" :role="$role" :title="$title" :tag="$tag">
    @include('contracts._track')
    <section class="panel code-panel" aria-labelledby="code-title">
        <x-panel-head icon="mail" id="code-title" :title="$t('title')" />
        <div class="code-parts">
            <div class="code-enter">
                <p>{{ $t('about') }} <bdi dir="ltr"><strong>{{ $inbox }}</strong></bdi></p>
                <form method="post" action="{{ route('contract.code.confirm', $project) }}">
                    @csrf
                    <x-code-boxes />
                    <button class="button primary"><span>{{ $t('confirm') }}</span><x-icon name="next" /></button>
                </form>
                <div class="row between">
                    <a class="lk" href="{{ route('contract.sign', $project) }}"><x-icon name="back" /><span>{{ $t('back') }}</span></a>
                    <form method="post" action="{{ route('contract.code.resend', $project) }}">@csrf<button class="lk"><x-icon name="send" /><span>{{ $t('resend') }}</span></button></form>
                </div>
            </div>
            <div class="code-seen">
                <p class="muted small">{{ $t('seen') }}</p>
                @include('contracts._strokes', ['strokes' => $strokes, 'name' => $signer['name']])
                <p><strong>{{ $signer['name'] }}</strong></p>
                <p class="muted small">{{ $signer['title'] }}{{ __('contracts.ui.details.comma') }}{{ $signer['entity'] }}</p>
            </div>
        </div>
    </section>
</x-contract>
