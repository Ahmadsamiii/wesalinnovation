@php
    // القائمة والمفتاح يُقرآن كلمات، وما أُخلي يُكتب أنه فارغ.
    $say = fn (mixed $value): string => match (true) {
        is_bool($value) => __('template_editor.'.($value ? 'shown' : 'hidden')),
        is_array($value) => implode(__('template_editor.comma'), array_column($value, 'label')),
        default => (string) $value,
    } ?: __('template_editor.empty');
    $isChanged = $field['value'] !== $field['original'];
    $isPublished = $field['published'] !== $field['original'] && $field['isDraft'];
@endphp
<div class="fr-foot" id="foot-{{ $name }}" data-part="foot-{{ $name }}" data-look="{{ $field['error'] ? 'wrong' : ($field['isDraft'] ? 'changed' : '') }}">
    @if ($field['error'])<span class="zone-error" role="alert"><x-icon name="warn" /><span>{{ $field['error'] }}</span></span>@endif
    @if ($isPublished)<p class="was"><b>{{ __('template_editor.published_text') }}</b> <bdi>{{ $say($field['published']) }}</bdi></p>@endif
    @if ($isChanged)<p class="was"><b>{{ __('template_editor.original_text') }}</b> <bdi>{{ $say($field['original']) }}</bdi></p>@endif
</div>
