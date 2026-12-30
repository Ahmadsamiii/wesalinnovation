{{-- كتابة الملاحظة: لوحة جانبية على الشاشة، ونافذة سفلية على الجوال. --}}
<section class="panel editor" role="dialog" aria-labelledby="editor-title" data-editor hidden>
    <h2 id="editor-title" data-editor-title>{{ $t('new') }}</h2>
    <p class="muted" data-place-of></p>
    <blockquote class="q" data-quote></blockquote>
    <form data-editor-form>
        <fieldset class="seg">
            <legend class="vh">{{ $t('kind') }}</legend>
            <label><input type="radio" name="kind" value="note" checked>{{ $t('note') }}</label>
            <label><input type="radio" name="kind" value="edit">{{ $t('edit') }}</label>
        </fieldset>
        <label class="field"><span data-body-label>{{ $t('write') }}</span>
            <textarea class="input area" name="body" rows="4" maxlength="2000" aria-describedby="editor-error"></textarea>
        </label>
        <p class="alert alert-error" id="editor-error" role="alert" data-editor-error hidden></p>
        <button class="button primary"><x-icon name="check" /><span>{{ $t('save') }}</span></button>
        <button type="button" class="lk mid" data-cancel><x-icon name="close" /><span>{{ __('contracts.ui.cancel') }}</span></button>
    </form>
</section>
