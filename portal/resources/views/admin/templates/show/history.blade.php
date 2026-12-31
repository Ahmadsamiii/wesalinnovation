@php
    $say = fn (mixed $value): string => match (true) {
        is_bool($value) => __('template_editor.'.($value ? 'shown' : 'hidden')),
        is_array($value) => implode(__('template_editor.comma'), array_column($value, 'label')),
        default => (string) $value,
    } ?: __('template_editor.empty');
@endphp
@push('head')
    <link rel="stylesheet" href="{{ asset('css/templates-editor.css') }}">
    <script src="{{ asset('js/templates-editor.js') }}" defer></script>
@endpush
<x-templates.frame :user="$user">
    <section class="panel">
        <a class="lk back-lk" href="{{ route('templates.index', $channel) }}"><x-icon name="back" /><span>{{ __('template_editor.all.'.$channel->value) }}</span></a>
        <x-panel-head icon="history" :title="__('templates.history')" :about="__('template_editor.history.about')" />
        <form class="crew-grid" action="{{ route('templates.history', $channel) }}" data-filters>
            <div class="fr">
                <div class="fr-top"><label for="h-template">{{ __('template_editor.history.template') }}</label></div>
                <select class="input" id="h-template" name="template">
                    <option value="">{{ __('template_editor.history.every') }}</option>
                    @foreach ($names as $key => $name)<option value="{{ $key }}" @selected($key === $template)>{{ $name }}</option>@endforeach
                </select>
            </div>
            <div class="fr">
                <div class="fr-top"><label for="h-by">{{ __('template_editor.history.by') }}</label></div>
                <select class="input" id="h-by" name="by">
                    <option value="">{{ __('template_editor.history.anyone') }}</option>
                    @foreach ($people as $id => $name)<option value="{{ $id }}" @selected($id === $by)>{{ $name }}</option>@endforeach
                </select>
            </div>
            <noscript><button class="button secondary">{{ __('template_editor.history.show') }}</button></noscript>
        </form>
        <ol class="log2">
            @forelse ($changes as $row)
                @php
                    $id = $row['change']->id;
                    $isOne = $row['change']->action === 'publish' && count($row['fields']) === 1;
                    $about = [$isOne ? $row['fields'][0]['label'] : $row['action'], ...($row['change']->hasText() ? [str_replace(['،', ','], '', $row['variant'])] : [])];
                @endphp
                <li>
                    <div>
                        <strong>{{ $row['name'] }}</strong>
                        <span class="muted">{{ implode(__('template_editor.comma'), $about) }}</span>
                        <span class="muted"><bdi>{{ $row['change']->user?->displayName() }}</bdi>{{ __('template_editor.comma') }}@include('admin._time', ['date' => $row['change']->created_at->timezone('Asia/Riyadh')])</span>
                        @foreach ($row['fields'] as $field)
                            <div class="chgs">
                                @unless ($isOne)<span class="chg-name">{{ $field['label'] }}</span>@endunless
                                <p class="chg"><b>{{ __('template_editor.history.before') }}</b> <bdi>{{ $say($field['before']) }}</bdi></p>
                                <p class="chg"><b>{{ __('template_editor.history.after') }}</b> <bdi>{{ $say($field['after']) }}</bdi></p>
                            </div>
                        @endforeach
                    </div>
                    @if ($row['canRevert'] && $row['fields'])
                        <button type="button" class="lk" popovertarget="ask-{{ $id }}" aria-label="{{ __('template_editor.history.revert') }}: {{ $row['name'] }}"><x-icon name="undo" /><span>{{ __('template_editor.history.revert') }}</span></button>
                    @endif
                </li>
            @empty
                <li class="muted">{{ __('template_editor.history.none') }}</li>
            @endforelse
        </ol>
        @include('admin._pages', ['pages' => $changes])
    </section>
    @foreach ($changes as $row)
        @if ($row['canRevert'] && $row['fields'])
            <x-templates.dialog id="ask-{{ $row['change']->id }}" :title="__('template_editor.history.ask')">
                <ul>
                    @foreach ($row['fields'] as $field)<li><strong>{{ $row['name'] }}</strong><span>{{ __('templates.publish.item', ['field' => $field['label'], 'variant' => str_replace(['،', ','], '', $row['variant'])]) }}</span></li>@endforeach
                </ul>
                <p>{{ __('template_editor.history.ask_about') }}</p>
                <x-slot:go><form method="post" action="{{ route('templates.version.restore', $row['change']) }}">@csrf @if ($template)<input type="hidden" name="only" value="1">@endif<button class="button primary"><x-icon name="undo" /><span>{{ __('template_editor.history.revert') }}</span></button></form></x-slot:go>
            </x-templates.dialog>
        @endif
    @endforeach
</x-templates.frame>
