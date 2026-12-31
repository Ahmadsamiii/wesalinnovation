@push('head')
    <link rel="stylesheet" href="{{ asset('css/contract.css') }}">
    <link rel="stylesheet" href="{{ asset('css/engagements.css') }}">
@endpush
@php($t = fn (string $key): string => __('engagements.ui.team.'.$key))
<x-project :project="$project" :user="$user" role="manager" tab="team">
    <section class="panel" aria-labelledby="deals-title">
        <x-panel-head icon="contract" id="deals-title" class="wraps" :title="$t('title')" :about="$t('about')" :count="count($cards) ?: null">
            @if ($cards !== [])
                <a class="button primary auto" href="{{ route('engagements.create', $project) }}"><x-icon name="plus" /><span>{{ $t('new') }}</span></a>
            @endif
        </x-panel-head>
        @if ($cards === [])
            <div class="nothing">
                <span class="ph-icon"><x-icon name="contract" /></span>
                <p><strong>{{ $t('none') }}</strong></p>
                <p class="muted">{{ $t('none_about') }}</p>
                <a class="button primary" href="{{ route('engagements.create', $project) }}"><x-icon name="plus" /><span>{{ $t('new') }}</span></a>
            </div>
        @else
            @include('engagements._cards', ['places' => false])
        @endif
    </section>
</x-project>
