{{-- $action مسار الرفع، و$label وصفه للقارئ. --}}
<form class="inline-form" method="post" action="{{ $action }}" enctype="multipart/form-data">
    @csrf
    <label class="field">{{ $label }}
        <input class="input file" type="file" name="file" required accept=".pdf,.doc,.docx,.xls,.xlsx,.ppt,.pptx,.png,.jpg,.jpeg,.zip">
    </label>
    <button class="button secondary">{{ __('projects.upload.submit') }}</button>
</form>
