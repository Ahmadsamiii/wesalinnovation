<li>
    <input type="hidden" name="fields[facts][{{ $row }}][key]" value="{{ $fact['key'] }}" data-fact-key>
    <input class="input" name="fields[facts][{{ $row }}][label]" value="{{ $fact['label'] }}" maxlength="200" lang="{{ $ref->variant->locale() }}" dir="{{ $ref->variant->locale() === 'ar' ? 'rtl' : 'ltr' }}" aria-label="{{ __('template_editor.facts.name') }}" aria-describedby="foot-facts">
    <span class="val"><bdi>{{ '{'.$word.'}' }}</bdi></span>
    <button class="tool" type="button" data-drop hidden aria-label="{{ __('template_editor.facts.drop') }}: {{ $fact['label'] }}"><x-icon name="trash" /></button>
</li>
