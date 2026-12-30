{{-- $action مسار الرفع، و$label وصفه للقارئ. --}}
<form class="upload" method="post" action="{{ $action }}" enctype="multipart/form-data">
    @csrf
    @include('projects._drop', ['label' => $label])
    <button class="button upload-go"><x-icon name="up" /><span>{{ __('projects.upload.submit') }}</span></button>
</form>
