@php($t = fn (string $key): string => __('contracts.ui.unsaved.'.$key))
<dialog class="leave" aria-labelledby="leave-title" data-leave>
    <h2 id="leave-title">{{ $t('title') }}</h2>
    <p>{{ $about ?? $t('about') }}</p>
    @if ($live)
        <button type="button" class="button secondary" data-keep><x-icon name="save" /><span>{{ $t('keep') }}</span></button>
    @endif
    <button type="button" class="lk mid" data-drop><x-icon name="trash" /><span>{{ $t('drop') }}</span></button>
    <button type="button" class="lk mid" data-stay-here><x-icon name="check" /><span>{{ $t('stay') }}</span></button>
</dialog>
