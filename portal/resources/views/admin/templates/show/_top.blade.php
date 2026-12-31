@php($facts = $field['type'] === 'facts')
<div class="fr-top" id="top-{{ $name }}" data-part="top-{{ $name }}" @if ($facts && ! $field['isDraft'] && ! $field['isEdited']) hidden @endif>
    @if ($facts)<span class="vh">{{ $field['label'] }}</span>@else<label for="f-{{ $name }}">{{ $field['label'] }}</label>@endif
    @if ($field['isDraft'] || $field['isEdited'])
        <x-templates.badge :of="$field['isDraft'] ? 'draft' : 'edited'" kind="notice" />
        <button class="lk" name="reset" value="{{ $name }}" aria-label="{{ __('template_editor.reset') }}: {{ $field['label'] }}"><x-icon name="undo" /><span>{{ __('template_editor.reset') }}</span></button>
    @endif
</div>
