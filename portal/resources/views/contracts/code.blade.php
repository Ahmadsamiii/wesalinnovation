@php($t = fn (string $key): string => __('contracts.ui.code.'.$key))
<x-contract :project="$project" :contract="$contract" :user="$user" :role="$role" :title="$title" :tag="$tag">
    @include('contracts._track')
    <section class="panel code-panel" aria-labelledby="code-title">
        <h2 id="code-title">{{ $t('title') }}</h2>
        <p>{{ $t('about') }} <bdi dir="ltr"><strong>{{ $inbox }}</strong></bdi></p>
        <form method="post" action="{{ route('contract.code.confirm', $project) }}">
            @csrf
            <x-code-boxes />
            <button class="button primary"><x-icon name="check" /><span>{{ $t('confirm') }}</span></button>
        </form>
        <div class="row between">
            <a class="lk" href="{{ route('contract.sign', $project) }}"><x-icon name="back" /><span>{{ $t('back') }}</span></a>
            <form method="post" action="{{ route('contract.code.resend', $project) }}">@csrf<button class="lk"><x-icon name="send" /><span>{{ $t('resend') }}</span></button></form>
        </div>
    </section>
</x-contract>
