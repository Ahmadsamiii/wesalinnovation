<!doctype html>
<html lang="{{ app()->getLocale() }}" dir="{{ app()->getLocale() === 'ar' ? 'rtl' : 'ltr' }}">
<body style="margin:0;background:#f6f4fc;font-family:Tahoma,Arial,sans-serif;color:#20134f;line-height:1.8">
<div style="max-width:480px;margin:24px auto;background:#ffffff;border-radius:16px;padding:32px 28px">
<h1 style="font-size:20px;margin:0 0 16px">{{ $title }}</h1>
@foreach ($lines as $line)
<p style="margin:0 0 10px">{{ $line }}</p>
@endforeach
@if ($code)
<p dir="ltr" style="font-size:30px;font-weight:700;letter-spacing:8px;text-align:center;margin:20px 0">{{ $code }}</p>
@endif
@if ($actionUrl)
<p style="margin:24px 0;text-align:center"><a href="{{ $actionUrl }}" style="display:inline-block;background:#5039a8;color:#ffffff;text-decoration:none;padding:12px 28px;border-radius:12px;font-weight:700">{{ $actionLabel }}</a></p>
<p dir="ltr" style="font-size:12px;color:#5b5680;word-break:break-all;text-align:left">{{ $actionUrl }}</p>
@endif
<p style="font-size:13px;color:#5b5680;margin:20px 0 0">{{ $footer }}</p>
</div>
</body>
</html>
