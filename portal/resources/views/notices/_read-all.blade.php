{{-- يُعلَّم ما ظهر في الصفحة فقط، فلا يُحسب مقروءًا ما وصل بعد فتحها. --}}
<form method="post" action="{{ route('notices.read-all') }}">@csrf<input type="hidden" name="until" value="{{ $until }}"><input type="hidden" name="back" value="{{ $back }}"><button class="nt-link"><x-icon name="check" /><span>{{ __('notices.read_all') }}</span></button></form>
