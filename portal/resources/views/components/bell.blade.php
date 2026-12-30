@props(['user'])
@php($back = request()->isMethod('GET') ? request()->getRequestUri() : null)
<details class="bell" data-tour="bell" data-url="{{ route('notices.bell', ['from' => $back]) }}">@include('notices._bell')</details>
<span class="vh" role="status" data-bell-status></span>
