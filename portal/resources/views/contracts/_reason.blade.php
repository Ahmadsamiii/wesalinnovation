{{-- يُستدعى داخل نموذج الإرسال حين لا يوجد مدير تنفيذي ولا بديل له. --}}
<p class="alert alert-info">{{ __('contracts.ui.reason_about') }}</p>
<label class="field">{{ __('contracts.ui.reason') }}
    <textarea class="input area" name="reason" rows="3" maxlength="1000" data-reason required>{{ old('reason') }}</textarea>
</label>
