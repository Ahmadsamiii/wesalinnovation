{{-- طريقتا التوقيع: رسمه في المساحة، أو رفع صورته. $t نصوص الصفحة. --}}
<fieldset class="seg">
    <legend class="vh">{{ $t('ways') }}</legend>
    <label><input type="radio" name="way" value="draw" checked><span><x-icon name="pen" />{{ $t('draw') }}</span></label>
    <label><input type="radio" name="way" value="upload"><span><x-icon name="up" />{{ $t('upload') }}</span></label>
</fieldset>
<div class="way" data-way="draw">
    <div class="pad">
        <svg viewBox="0 0 420 170" role="img" aria-label="{{ $t('pad') }}" data-pad><g class="ink"></g></svg>
        <span class="hint" aria-hidden="true">{{ $t('hint') }}</span>
    </div>
    <div class="sgn">
        <label>{{ $t('width') }} <input type="range" min="2" max="8" step="1" value="4" data-width></label>
        <button type="button" class="lk" data-undo><x-icon name="undo" /><span>{{ $t('undo') }}</span></button>
        <button type="button" class="lk" data-clear><x-icon name="trash" /><span>{{ $t('clear') }}</span></button>
    </div>
</div>
<div class="way" data-way="upload" hidden>
    <div class="photo" data-photo data-file="{{ $t('photo_file') }}" data-unclear="{{ $t('photo_unclear') }}" data-choose="{{ $t('choose') }}" data-replace="{{ $t('replace') }}" data-busy="{{ $t('photo_busy') }}">
        <div class="pad" data-photo-box hidden><img alt="{{ $t('photo_ready') }}" data-photo-image></div>
        <label class="drop">
            <x-icon name="up" />
            <span role="status" data-photo-name>{{ $t('choose') }}</span>
            <input type="file" accept="image/png,image/jpeg,image/webp" aria-label="{{ $t('choose') }}" aria-describedby="photo-hint" data-photo-file>
        </label>
        <button type="button" class="lk mid" data-photo-remove hidden><x-icon name="trash" /><span>{{ $t('photo_remove') }}</span></button>
    </div>
    <p class="muted small" id="photo-hint">{{ $t('photo_hint') }}</p>
</div>
