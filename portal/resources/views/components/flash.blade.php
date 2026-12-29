@if (session('notice'))
    <p class="alert alert-success" role="status">{{ session('notice') }}</p>
@endif
@if (session('error'))
    <p class="alert alert-error" role="alert">{{ session('error') }}</p>
@endif
@if ($errors->any())
    <p class="alert alert-error" role="alert">{{ $errors->first() }}</p>
@endif
