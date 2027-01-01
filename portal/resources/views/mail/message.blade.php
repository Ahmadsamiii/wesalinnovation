@php
    $lang = app()->getLocale() === 'en' ? 'en' : 'ar';
    $dir = $lang === 'en' ? 'ltr' : 'rtl';
    $side = $lang === 'en' ? 'left' : 'right';
    // تبقى العناوين بالعربية بخط ثمانية حيث يقبله برنامج البريد، وإلا بخط النظام.
    $sans = "font-family:'Thmanyah Sans',Tahoma,'Segoe UI',Arial,sans-serif";
    $serif = "font-family:'Thmanyah Serif Display','Thmanyah Sans',Tahoma,'Segoe UI',Arial,sans-serif";
    $text = $sans.';font-size:15px;line-height:1.9;color:#20134f;text-align:'.$side;
    $darkRules = [
        '.bg' => 'background:#191919!important',
        '.card' => 'background:#212121!important',
        '.ink' => 'color:#f3f3f3!important',
        '.muted' => 'color:#b8b8b8!important',
        '.accent' => 'color:#c6acf2!important',
        '.panel' => 'background:#2c2c2c!important',
        '.button-cell' => 'background:#6a4fc4!important',
        '.count' => 'background:#4a35a0!important;background-image:linear-gradient(90deg,#6b41a8,#4a35a0,#282692)!important',
        '.count-last' => 'background:#2c2c2c!important',
        '.count-tile' => 'background:#3d3d3d!important',
        '.light-only' => 'display:none!important',
        '.dark-only' => 'display:block!important;max-height:none!important;overflow:visible!important',
    ];
    // المقاس صريح لأن Outlook لا يحسبه من الصورة.
    $signFile = $lang === 'en' ? 'signoff-en' : 'signoff-ar'.($look === 'f' ? '-f' : '');
    [$signWidth, $signHeight] = ['signoff-en' => [129, 42], 'signoff-ar' => [122, 44], 'signoff-ar-f' => [122, 44]][$signFile];
    [$salamWidth, $salamHeight] = $lang === 'en' ? [232, 48] : [328, 42];
@endphp
<!doctype html>
<html lang="{{ $lang }}" dir="{{ $dir }}" xmlns="http://www.w3.org/1999/xhtml" xmlns:o="urn:schemas-microsoft-com:office:office">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta http-equiv="X-UA-Compatible" content="IE=edge">
<meta name="x-apple-disable-message-reformatting">
<meta name="format-detection" content="telephone=no,address=no,email=no,date=no">
{{-- تطبيق Gmail يقلب الألوان في الوضع الداكن ما لم يجد هذه القيمة بنصها. بقية البرامج تتبع القواعد أدناه.
     https://developers.google.com/workspace/gmail/design/css --}}
<meta name="color-scheme" content="light only">
<meta name="supported-color-schemes" content="light only">
<title>{{ $title }}</title>
<!--[if mso]><xml><o:OfficeDocumentSettings><o:PixelsPerInch>96</o:PixelsPerInch></o:OfficeDocumentSettings></xml><![endif]-->
<style>
@foreach (['Regular' => 400, 'Medium' => 500, 'Bold' => 700] as $file => $weight)
@@font-face{font-family:'Thmanyah Sans';font-weight:{{ $weight }};src:url('{{ asset('fonts/thmanyahsans-'.$file.'.woff2') }}') format('woff2')}
@endforeach
</style>
<style>
:root{color-scheme:light dark}
body{margin:0;padding:0;width:100%;-webkit-text-size-adjust:100%;-ms-text-size-adjust:100%}
table{border-collapse:collapse;mso-table-lspace:0;mso-table-rspace:0}
img{-ms-interpolation-mode:bicubic;border:0;outline:none}
a[x-apple-data-detectors]{color:inherit!important;text-decoration:none!important}
@@media only screen and (max-width:620px){
.wrap{padding:0!important}
.card{border-radius:0!important}
.pad{padding-left:20px!important;padding-right:20px!important}
.button{width:100%!important}
.button a{display:block!important}
.label,.value{display:block!important;width:auto!important}
.label{padding-bottom:0!important}
.value{padding-top:0!important}
.count-pad{padding-left:16px!important;padding-right:16px!important}
}
.dark-only{display:none;max-height:0;overflow:hidden;mso-hide:all}
{{-- يتبع وضع الجهاز: درجات المنصة الفحمية، وصور بيضاء بدل الملونة. --}}
@@media (prefers-color-scheme:dark){
@foreach ($darkRules as $selector => $rule)
{{ $selector }}{{ '{'.$rule.'}' }}
@endforeach
}
{{-- Outlook على الويب والجوال لا يقرأ الاستعلام، ويضع هذه العلامة بدلًا منه. --}}
@foreach ($darkRules as $selector => $rule)
[data-ogsc] {{ $selector }}{{ '{'.$rule.'}' }}
@endforeach
</style>
<!--[if mso]><style>body,table,td,p,a,h1,span{font-family:Tahoma,Arial,sans-serif!important}</style><![endif]-->
</head>
<body class="bg" style="margin:0;padding:0;background:#f6f4fc">
<div style="display:none;max-height:0;overflow:hidden;mso-hide:all">{{ \App\Support\MailText::plain($lines[0] ?? $after[0] ?? $title) }}{!! str_repeat('&#847;&zwnj;&nbsp;', 60) !!}</div>
<div role="article" aria-label="{{ $title }}" lang="{{ $lang }}" dir="{{ $dir }}">
<table role="presentation" class="bg" width="100%" cellpadding="0" cellspacing="0" dir="{{ $dir }}" style="background:#f6f4fc">
<tr><td class="wrap" align="center" style="padding:28px 12px">
<!--[if mso]><table role="presentation" width="600" cellpadding="0" cellspacing="0" align="center"><tr><td><![endif]-->
<table role="presentation" class="card" width="100%" cellpadding="0" cellspacing="0" dir="{{ $dir }}" style="max-width:600px;margin:0 auto;background:#ffffff;border-radius:18px;overflow:hidden">
<tr><td height="6" bgcolor="#5039a8" style="height:6px;line-height:6px;font-size:6px;background:#5039a8;background-image:linear-gradient(90deg,#814fc3,#5039a8,#282692)">&nbsp;</td></tr>
{{-- الشعار في المنتصف دائمًا، في اللغتين ولكل مستلم. --}}
<tr><td class="pad" dir="{{ $dir }}" align="center" style="padding:28px 40px 0;text-align:center">
<img class="light-only" src="{{ asset('images/mail/logo.png') }}" width="200" height="73" alt="{{ __('portal.company') }}" style="display:inline-block;width:200px;max-width:100%;height:auto;{{ $sans }};font-size:14px;color:#20134f">
<!--[if !mso]><!-->
<div class="dark-only" style="display:none;max-height:0;overflow:hidden;mso-hide:all"><img src="{{ asset('images/mail/logo-dark.png') }}" width="200" height="73" alt="{{ __('portal.company') }}" style="display:inline-block;width:200px;max-width:100%;height:auto;{{ $sans }};font-size:14px;color:#f3f3f3"></div>
<!--<![endif]-->
</td></tr>
<tr><td class="pad" dir="{{ $dir }}" align="{{ $side }}" style="padding:28px 40px 0;text-align:{{ $side }}">
@if ($salam !== '')
<img class="light-only" src="{{ asset('images/mail/salam-'.$lang.'.png') }}" width="{{ $salamWidth }}" height="{{ $salamHeight }}" alt="{{ $salam }}" style="display:inline-block;width:{{ $salamWidth }}px;max-width:100%;height:auto;{{ $serif }};font-size:19px;color:#814fc3">
<!--[if !mso]><!-->
<div class="dark-only" style="display:none;max-height:0;overflow:hidden;mso-hide:all"><img src="{{ asset('images/mail/salam-'.$lang.'-dark.png') }}" width="{{ $salamWidth }}" height="{{ $salamHeight }}" alt="{{ $salam }}" style="display:inline-block;width:{{ $salamWidth }}px;max-width:100%;height:auto;{{ $sans }};font-size:14px;color:#f3f3f3"></div>
<!--<![endif]-->
@endif
@if ($greeting)
<p class="ink" style="margin:6px 0 0;{{ $serif }};font-size:21px;font-weight:700;line-height:1.7;color:#20134f;text-align:{{ $side }}">{{ $greeting }}</p>
@endif
</td></tr>
<tr><td class="pad ink" dir="{{ $dir }}" align="{{ $side }}" style="padding:22px 40px 0;{{ $text }}">
@foreach ($lines as $line)
{{-- العنوان في موضوع الرسالة وحده، فلا يُعاد بعد التحية. --}}
<p class="ink" style="margin:0 0 12px;{{ $text }}">{{ \App\Support\MailText::html($line) }}</p>
@endforeach
@includeWhen($window !== null, 'mail._window')
@if ($points)
<table role="presentation" class="panel" width="100%" cellpadding="0" cellspacing="0" dir="{{ $dir }}" style="margin:6px 0 16px;background:#f7f5fd;border-radius:12px">
<tr><td colspan="2" class="ink" style="padding:14px 16px 6px;{{ $sans }};font-size:15px;font-weight:700;line-height:1.8;color:#20134f;text-align:{{ $side }}">{{ $points['title'] }}</td></tr>
@foreach ($points['items'] as $number => $item)
<tr>
<td width="44" valign="top" align="center" style="padding:5px 0 5px 16px;width:44px"><table role="presentation" cellpadding="0" cellspacing="0"><tr><td class="count" align="center" width="26" height="26" style="width:26px;height:26px;border-radius:13px;background:#5039a8;{{ $sans }};font-size:13px;font-weight:700;line-height:26px;color:#ffffff;text-align:center">{{ $number + 1 }}</td></tr></table></td>
<td class="ink" valign="top" align="{{ $side }}" style="padding:5px 16px 5px 0;{{ $sans }};font-size:14px;line-height:1.9;color:#20134f;text-align:{{ $side }}">{{ $item }}</td>
</tr>
@endforeach
<tr><td colspan="2" height="8" style="height:8px;font-size:8px;line-height:8px">&nbsp;</td></tr>
</table>
@endif
@if ($facts)
<table role="presentation" class="panel" width="100%" cellpadding="0" cellspacing="0" dir="{{ $dir }}" style="margin:6px 0 16px;background:#f7f5fd;border-radius:12px">
<tr><td colspan="2" height="8" style="height:8px;font-size:8px;line-height:8px">&nbsp;</td></tr>
@foreach ($facts as [$label, $value])
<tr>
<td class="label muted" width="36%" valign="top" align="{{ $side }}" style="padding:5px 16px;{{ $sans }};font-size:13px;line-height:1.8;color:#5b5680;text-align:{{ $side }}">{{ $label }}</td>
<td class="value ink" valign="top" align="{{ $side }}" style="padding:5px 16px;{{ $sans }};font-size:14px;font-weight:700;line-height:1.8;color:#20134f;text-align:{{ $side }};word-break:break-word">@if (preg_match('/^[\x20-\x7E]+$/', (string) $value) === 1)<span dir="ltr" style="unicode-bidi:embed">{{ $value }}</span>@else{{ \App\Support\Riyal::mail($value) }}@endif</td>
</tr>
@endforeach
<tr><td colspan="2" height="8" style="height:8px;font-size:8px;line-height:8px">&nbsp;</td></tr>
</table>
@endif
@foreach ($after as $line)
<p class="ink" style="margin:0 0 12px;{{ $text }}">{{ \App\Support\MailText::html($line) }}</p>
@endforeach
@if ($code)
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="margin:8px 0 18px">
<tr><td class="panel ink" align="center" dir="ltr" style="padding:18px 0 18px 10px;background:#f1ecfb;border-radius:14px;{{ $sans }};font-size:34px;font-weight:700;letter-spacing:10px;line-height:1.3;color:#20134f;text-align:center">{{ $code }}</td></tr>
</table>
@endif
@if ($actionUrl)
<p class="ink" style="margin:18px 0 0;{{ $sans }};font-size:15px;font-weight:700;line-height:1.8;color:#20134f;text-align:center">{{ $press }}</p>
<p class="accent" style="margin:0 0 6px;font-size:14px;line-height:1.4;color:#5039a8;text-align:center">&#9660;</p>
<table role="presentation" class="button" cellpadding="0" cellspacing="0" align="center" style="margin:0 auto 14px">
<tr><td class="button-cell" align="center" bgcolor="#5039a8" style="background:#5039a8;border-radius:40px;box-shadow:0 6px 16px rgba(80,57,168,.35);mso-padding-alt:16px 56px"><a href="{{ $actionUrl }}" style="display:inline-block;padding:16px 56px;{{ $sans }};font-size:17px;font-weight:700;line-height:1.6;color:#ffffff;text-decoration:none;text-align:center">{{ $actionLabel }}</a></td></tr>
</table>
@endif
@if (! empty($note))
<p class="muted" style="margin:0 0 10px;{{ $sans }};font-size:13px;line-height:1.8;color:#5b5680;text-align:center">{{ $note }}</p>
@endif
@if ($actionUrl)
<p class="muted" style="margin:14px 0 4px;{{ $sans }};font-size:12px;line-height:1.8;color:#5b5680;text-align:{{ $side }}">{{ $linkHint }}</p>
<p dir="ltr" style="margin:0 0 12px;{{ $sans }};font-size:12px;line-height:1.7;word-break:break-all;text-align:left"><a class="accent" href="{{ $actionUrl }}" style="color:#5039a8">{{ $actionUrl }}</a></p>
@endif
@if (! empty($secondUrl))
<p style="margin:16px 0;{{ $sans }};font-size:14px;text-align:center"><a class="accent" href="{{ $secondUrl }}" style="color:#5039a8;font-weight:700">{{ $secondLabel }}</a></p>
@endif
@if (! empty($footer))
<p class="muted" style="margin:16px 0 0;{{ $sans }};font-size:13px;line-height:1.8;color:#5b5680;text-align:{{ $side }}">{{ $footer }}</p>
@endif
</td></tr>
<tr><td class="pad" dir="{{ $dir }}" align="{{ $side }}" style="padding:22px 40px 0;text-align:{{ $side }}">
@if ($signImage)
<img class="light-only" src="{{ asset('images/mail/'.$signFile.'.png') }}" width="{{ $signWidth }}" height="{{ $signHeight }}" alt="{{ $signoff }}" style="display:inline-block;width:{{ $signWidth }}px;max-width:100%;height:auto;{{ $serif }};font-size:16px;color:#814fc3">
<!--[if !mso]><!-->
<div class="dark-only" style="display:none;max-height:0;overflow:hidden;mso-hide:all"><img src="{{ asset('images/mail/'.$signFile.'-dark.png') }}" width="{{ $signWidth }}" height="{{ $signHeight }}" alt="{{ $signoff }}" style="display:inline-block;width:{{ $signWidth }}px;max-width:100%;height:auto;{{ $sans }};font-size:14px;color:#f3f3f3"></div>
<!--<![endif]-->
@else
<p class="accent" style="margin:0 0 4px;{{ $serif }};font-size:18px;font-weight:700;line-height:1.8;color:#814fc3;text-align:{{ $side }}">{{ $signoff }}</p>
@endif
<p class="ink" style="margin:0;{{ $sans }};font-size:14px;font-weight:700;line-height:1.8;color:#20134f;text-align:{{ $side }}">{{ $signer }}</p>
</td></tr>
<tr><td style="padding:6px 0 0;line-height:0;font-size:0"><img src="{{ \App\Support\PublicImage::url('images/mail/wave.png') }}" width="600" height="90" alt="" style="display:block;width:100%;height:auto"></td></tr>
</table>
<!--[if mso]></td></tr></table><![endif]-->
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="max-width:600px;margin:0 auto">
<tr><td class="muted" align="center" style="padding:16px 20px 0;{{ $sans }};font-size:12px;line-height:2;color:#5b5680;text-align:center">
{{ $rights }}
</td></tr>
<tr><td align="center" style="padding:10px 12px 0">
<table role="presentation" cellpadding="0" cellspacing="0" align="center" dir="ltr" style="margin:0 auto">
<tr>
@foreach ($links as $name => $url)
<td style="padding:0 5px"><a href="{{ $url }}" style="text-decoration:none"><img src="{{ asset('images/mail/icon-'.$name.'.png') }}" width="32" height="32" alt="{{ __('portal.mail.links.'.$name) }}" style="display:block;width:32px;height:32px;{{ $sans }};font-size:9px;color:#5039a8"></a></td>
@endforeach
</tr>
</table>
</td></tr>
</table>
</td></tr>
</table>
</div>
</body>
</html>
