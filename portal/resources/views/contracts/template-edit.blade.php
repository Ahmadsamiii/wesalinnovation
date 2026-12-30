@push('head')
    <script src="{{ asset('js/contract-common.js') }}" defer></script>
    <script src="{{ asset('js/contract-draft.js') }}" defer></script>
@endpush
@php
    $t = fn (string $key): string => __('contracts.ui.templates.'.$key);
    $go = fn (string $key): string => route('contracts.templates.edit', [$template['id'], 'part' => $key]);
    $label = fn (array $item): string => $item['number'] === null ? $item['title'] : __('contracts.ui.review.'.$item['kind'], ['number' => $item['number']]).': '.$item['title'];
    // اسم الصيغة بلغة الواجهة، لا بلغة العقد.
    $shown = App\Support\Contracts\Templates::get($template['key'], app()->getLocale()) ?? $template;
@endphp
<x-legal :user="$user" :title="$shown['name']" :about="$t('about')" :tag="__('contracts.ui.template.locales.'.$template['locale'])" tab="templates">
    <div class="two">
        <section class="panel" aria-labelledby="part-title">
            <h2 id="part-title">{{ $label($part) }}</h2>
            <p class="alert alert-info">{{ $t('note') }}</p>
            <form class="col" id="part-form" method="post" autocomplete="off" action="{{ route('contracts.templates.update', $template['id']) }}"
                  data-key="draft.template.{{ $template['id'] }}.{{ $user->id }}.{{ $part['key'] }}" @if (session('notice')) data-fresh="1" @endif>
                @csrf
                @include('contracts._field', ['name' => 'name', 'label' => $t('name'), 'value' => $template['name'], 'max' => 120])
                @include('contracts._restored')
                @include('contracts._part-editor', ['locale' => $template['locale'], 'live' => false])
                <p class="muted small">{{ $t('slots') }}</p>
                @include('contracts._unsaved')
                <button class="button save auto"><x-icon name="save" /><span>{{ $t('save') }}</span></button>
            </form>
        </section>
        <div class="col stick">
            <section class="panel" aria-labelledby="parts-title">
                <h2 id="parts-title">{{ __('contracts.ui.draft.articles') }}</h2>
                <ul class="parts">
                    @foreach ($template['document']['parts'] as $item)
                        <li><a href="{{ $go($item['key']) }}" @if ($item['key'] === $part['key']) aria-current="page" @endif><span>{{ $label($item) }}</span></a></li>
                    @endforeach
                </ul>
                <a class="lk mid" href="{{ route('contracts.templates') }}"><x-icon name="back" /><span>{{ $t('all') }}</span></a>
            </section>
        </div>
    </div>
    @include('contracts._leave', ['live' => false])
</x-legal>
