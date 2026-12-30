@props(['user'])
<details class="bell" data-url="{{ route('notices.bell') }}">@include('notices._bell')</details>
<span class="vh" role="status" data-bell-status></span>
