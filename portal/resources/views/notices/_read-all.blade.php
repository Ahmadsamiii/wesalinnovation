{{-- يُعلَّم ما ظهر في الصفحة فقط، فلا يُحسب مقروءًا ما وصل بعد فتحها. --}}
<form method="post" action="{{ route('notices.read-all') }}">@csrf<input type="hidden" name="until" value="{{ $until }}"><input type="hidden" name="back" value="{{ $back }}"><button class="nt-link">{{ __('notices.read_all') }}</button></form>
