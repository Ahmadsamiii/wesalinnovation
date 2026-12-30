@if (session('notice'))
    <p class="alert alert-success" role="status"><x-icon name="check" /><span>{{ session('notice') }}</span></p>
@endif
@if (session('error'))
    <p class="alert alert-error" role="alert"><x-icon name="warn" /><span>{{ session('error') }}</span></p>
@endif
@if ($errors->any())
    <p class="alert alert-error" role="alert"><x-icon name="warn" /><span>{{ $errors->first() }}</span></p>
@endif
