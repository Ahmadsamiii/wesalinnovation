{{-- نص كُتب ولم يُحفظ: يعود وحده، أو يُسأل عنه إن تغيرت المادة بعد كتابته. --}}
@php($t = fn (string $key): string => __('contracts.ui.unsaved.'.$key))
<p class="alert alert-info" role="status" data-restored hidden>{{ $t('restored') }}</p>
<div class="alert alert-info" role="status" data-older hidden>
    <div>
        <p>{{ $t('older') }}</p>
        <div class="row">
            <button type="button" class="lk" data-use><x-icon name="undo" /><span>{{ $t('use') }}</span></button>
            <button type="button" class="lk" data-forget><x-icon name="trash" /><span>{{ $t('forget') }}</span></button>
        </div>
    </div>
</div>
