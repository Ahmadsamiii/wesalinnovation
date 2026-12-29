@props(['field', 'id'])
@error($field)
    <p class="alert alert-error" id="{{ $id }}" role="alert"><x-icon name="warn" /><span>{{ $message }}</span></p>
@enderror
