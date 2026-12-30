{{-- البريد من اليسار إلى اليمين، وينكسر عند الضيق قبل علامته لا في وسط كلمة. --}}
@props(['value'])
@php([$name, $domain] = explode('@', (string) $value, 2) + ['', ''])
<bdi dir="ltr" title="{{ $value }}">{{ $name }}@if ($domain !== '')<wbr>&#64;{{ $domain }}@endif</bdi>
