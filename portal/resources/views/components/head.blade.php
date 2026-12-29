@props(['title'])
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="robots" content="noindex">
    <title>{{ $title }} | {{ __('portal.brand') }}</title>
    <link rel="icon" href="{{ asset('favicon-192.png') }}">
    <link rel="stylesheet" href="{{ asset('css/portal.css') }}">
    {{ $slot }}
    <script src="{{ asset('js/portal.js') }}" defer></script>
</head>
