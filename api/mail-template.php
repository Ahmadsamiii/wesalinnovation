<?php
/* القالب الموحد لبريد الموقع ومحفل، مطابق لقالب البوابة (portal/resources/views/mail/message.blade.php):
   الشعار، ثم السلام والمخاطبة، ثم المتن، ثم الختام والموجة وروابط التواصل، بوضعين فاتح وداكن.
   دوال فقط بلا اعتماد على غيرها. القيم التي تنتهي أسماؤها بـ Html تصل مرمَّزة، وما عداها يُرمَّز هنا. */

/* الصور والخطوط من البوابة، فتبقى النسخة واحدة */
const MAIL_ASSETS = 'https://portal.wesalinnovation.sa';
const MAIL_SANS   = "font-family:'Thmanyah Sans',Tahoma,'Segoe UI',Arial,sans-serif";
const MAIL_SERIF  = "font-family:'Thmanyah Serif Display','Thmanyah Sans',Tahoma,'Segoe UI',Arial,sans-serif";

const MAIL_TEXT = [
    'ar' => [
        'dir' => 'rtl', 'side' => 'right', 'company' => 'شركة وصال الابتكار لتقنية المعلومات',
        'salam' => 'السلام عليكم ورحمة الله وبركاته', 'salam_size' => [328, 42], 'signoff' => 'شكرًا لك،', 'signoff_size' => [122, 44],
        'morning' => 'صباح الخير،', 'evening' => 'مساء الخير،', 'press' => 'اضغط على الزر بالأسفل',
        'hint' => 'إن لم يعمل الزر، يُنسخ هذا الرابط في المتصفح:', 'riyal' => 'ريال سعودي',
        'rights' => 'جميع الحقوق محفوظة لشركة وصال الابتكار لتقنية المعلومات © ',
    ],
    'en' => [
        'dir' => 'ltr', 'side' => 'left', 'company' => 'Wesal Innovation for Information Technology',
        'salam' => 'Peace be upon you,', 'salam_size' => [232, 48], 'signoff' => 'Thank you,', 'signoff_size' => [129, 42],
        'morning' => 'Good morning,', 'evening' => 'Good evening,', 'press' => 'Press the button below',
        'hint' => 'If the button does not work, copy this link into your browser:', 'riyal' => 'Saudi Riyal',
        'rights' => 'All rights reserved to Wesal Innovation for Information Technology © ',
    ],
];

const MAIL_LINKS = [
    'web'       => ['https://wesalinnovation.sa', 'الموقع', 'Website'],
    'phone'     => ['tel:+966500039204', 'الهاتف', 'Phone'],
    'whatsapp'  => ['https://wa.me/966500039204', 'واتساب', 'WhatsApp'],
    'mail'      => ['mailto:info@wesalinnovation.sa', 'البريد', 'Email'],
    'x'         => ['https://x.com/wesalInnovation', 'إكس', 'X'],
    'instagram' => ['https://www.instagram.com/wesalInnovation', 'إنستقرام', 'Instagram'],
    'linkedin'  => ['https://www.linkedin.com/company/wesalksa0', 'لينكدإن', 'LinkedIn'],
];

const MAIL_DARK = [
    '.bg' => 'background:#191919!important', '.card' => 'background:#212121!important', '.ink' => 'color:#f3f3f3!important',
    '.muted' => 'color:#b8b8b8!important', '.accent' => 'color:#c6acf2!important', '.panel' => 'background:#2c2c2c!important',
    '.button-cell' => 'background:#6a4fc4!important', '.light-only' => 'display:none!important',
    '.dark-only' => 'display:block!important;max-height:none!important;overflow:visible!important',
];

function mailEsc(string $text): string { return htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }

function mailLang(string $lang): string { return $lang === 'en' ? 'en' : 'ar'; }

/** تحية بلا اسم حسب وقت الرياض، لما يصل إلى الفريق */
function mailDaypart(string $lang = 'ar'): string
{
    $hour = (int)(new DateTimeImmutable('now', new DateTimeZone('Asia/Riyadh')))->format('G');
    return MAIL_TEXT[mailLang($lang)][$hour >= 4 && $hour < 12 ? 'morning' : 'evening'];
}

/** فقرة من المتن */
function mailLine(string $innerHtml, string $lang = 'ar'): string
{
    return '<p class="ink" style="margin:0 0 12px;' . MAIL_SANS . ';font-size:15px;line-height:1.9;color:#20134f;text-align:'
         . MAIL_TEXT[mailLang($lang)]['side'] . '">' . $innerHtml . "</p>\r\n";
}

/** عنوان جزء من المتن */
function mailHeading(string $text, string $lang = 'ar'): string
{
    return '<p class="accent" style="margin:14px 0 4px;' . MAIL_SANS . ';font-size:14px;font-weight:700;line-height:1.8;color:#5039a8;text-align:'
         . MAIL_TEXT[mailLang($lang)]['side'] . '">' . mailEsc($text) . "</p>\r\n";
}

/** ملاحظة صغيرة بعد المتن */
function mailNote(string $innerHtml, string $lang = 'ar'): string
{
    return '<p class="muted" style="margin:14px 0 0;' . MAIL_SANS . ';font-size:13px;line-height:1.8;color:#5b5680;text-align:'
         . MAIL_TEXT[mailLang($lang)]['side'] . '">' . $innerHtml . "</p>\r\n";
}

/** لوحة البيانات: أزواج [التسمية، القيمة مرمَّزة]. القيمة اللاتينية وحدها تُكتب من اليسار */
function mailFacts(array $pairs, string $lang = 'ar'): string
{
    $t = MAIL_TEXT[mailLang($lang)];
    $gap = '<tr><td colspan="2" height="8" style="height:8px;font-size:8px;line-height:8px">&nbsp;</td></tr>';
    $rows = '';
    foreach ($pairs as [$label, $valueHtml]) {
        $latin = preg_match('/^[\x20-\x7E]+$/', strip_tags($valueHtml)) === 1;
        $value = $latin ? '<span dir="ltr" style="unicode-bidi:embed">' . $valueHtml . '</span>' : $valueHtml;
        $rows .= '<tr><td class="label muted" width="36%" valign="top" align="' . $t['side'] . '" style="padding:5px 16px;' . MAIL_SANS
              . ';font-size:13px;line-height:1.8;color:#5b5680;text-align:' . $t['side'] . '">' . mailEsc($label) . "</td>\r\n"
              . '<td class="value ink" valign="top" align="' . $t['side'] . '" style="padding:5px 16px;' . MAIL_SANS
              . ';font-size:14px;font-weight:700;line-height:1.8;color:#20134f;text-align:' . $t['side'] . ';word-break:break-word">' . $value . "</td></tr>\r\n";
    }
    return '<table role="presentation" class="panel" width="100%" cellpadding="0" cellspacing="0" dir="' . $t['dir']
         . '" style="margin:6px 0 16px;background:#f7f5fd;border-radius:12px">' . $gap . "\r\n" . $rows . $gap . "</table>\r\n";
}

/** تاريخ أو رقم داخل سطر عربي: يبقى ترتيب أجزائه كما كُتب */
function mailLtr(string $text): string { return '<span dir="ltr" style="unicode-bidi:embed">' . mailEsc($text) . '</span>'; }

/** مبلغ بشعار الريال يسار الرقم. برامج البريد لا تحمّل الخطوط، فالشعار صورة */
function mailMoney(string $number, string $lang = 'ar'): string
{
    return '<span dir="ltr" style="unicode-bidi:embed"><img src="' . MAIL_ASSETS . '/images/mail/riyal.png" width="13" height="14" alt="'
         . MAIL_TEXT[mailLang($lang)]['riyal'] . '" style="display:inline-block;width:13px;height:14px;vertical-align:-2px">&nbsp;' . mailEsc($number) . '</span>';
}

/** الزر الرئيسي ومعه الرابط مكتوبًا لمن لا يعمل عنده */
function mailButton(string $url, string $label, string $lang = 'ar'): string
{
    $t = MAIL_TEXT[mailLang($lang)];
    $u = mailEsc($url);
    return '<p class="ink" style="margin:18px 0 0;' . MAIL_SANS . ';font-size:15px;font-weight:700;line-height:1.8;color:#20134f;text-align:center">' . $t['press'] . "</p>\r\n"
         . '<p class="accent" style="margin:0 0 6px;font-size:14px;line-height:1.4;color:#5039a8;text-align:center">&#9660;</p>' . "\r\n"
         . '<table role="presentation" class="button" cellpadding="0" cellspacing="0" align="center" style="margin:0 auto 14px"><tr>'
         . '<td class="button-cell" align="center" bgcolor="#5039a8" style="background:#5039a8;border-radius:40px;box-shadow:0 6px 16px rgba(80,57,168,.35);mso-padding-alt:16px 56px">'
         . "\r\n" . '<a href="' . $u . '" style="display:inline-block;padding:16px 56px;' . MAIL_SANS
         . ';font-size:17px;font-weight:700;line-height:1.6;color:#ffffff;text-decoration:none;text-align:center">' . mailEsc($label) . "</a></td></tr></table>\r\n"
         . '<p class="muted" style="margin:14px 0 4px;' . MAIL_SANS . ';font-size:12px;line-height:1.8;color:#5b5680;text-align:' . $t['side'] . '">' . $t['hint'] . "</p>\r\n"
         . '<p dir="ltr" style="margin:0 0 12px;' . MAIL_SANS . ';font-size:12px;line-height:1.7;word-break:break-all;text-align:left"><a class="accent" href="' . $u
         . '" style="color:#5039a8">' . $u . "</a></p>\r\n";
}

/** رابط ثانٍ بعد الزر */
function mailSecond(string $url, string $label): string
{
    return '<p style="margin:16px 0;' . MAIL_SANS . ';font-size:14px;text-align:center">' . mailLink($url, $label) . "</p>\r\n";
}

function mailLink(string $url, string $label): string
{
    return '<a class="accent" href="' . mailEsc($url) . '" style="color:#5039a8;font-weight:700">' . mailEsc($label) . '</a>';
}

/** صورة بنسختين: فاتحة، وبيضاء للوضع الداكن. المقاس صريح لأن Outlook لا يحسبه من الصورة */
function mailImage(string $name, array $size, string $alt): string
{
    $img = fn(string $file, string $class, string $color): string => '<img' . $class . ' src="' . MAIL_ASSETS . '/images/mail/' . $file . '.png" width="' . $size[0]
        . '" height="' . $size[1] . '" alt="' . mailEsc($alt) . '" style="display:inline-block;width:' . $size[0] . 'px;max-width:100%;height:auto;' . MAIL_SANS . ';font-size:15px;color:' . $color . '">';
    return $img($name, ' class="light-only"', '#814fc3') . "\r\n<!--[if !mso]><!-->\r\n"
         . '<div class="dark-only" style="display:none;max-height:0;overflow:hidden;mso-hide:all">' . $img($name . '-dark', '', '#f3f3f3') . "</div>\r\n<!--<![endif]-->\r\n";
}

/** رأس الصفحة. تطبيق Gmail يقلب الألوان ما لم يجد light only بنصها، وبقية البرامج تتبع قواعد الوضع الداكن */
function mailHead(string $title): string
{
    $fonts = $dark = $outlook = '';
    foreach (['Regular' => 400, 'Medium' => 500, 'Bold' => 700] as $file => $weight) {
        $fonts .= "@font-face{font-family:'Thmanyah Sans';font-weight:$weight;src:url('" . MAIL_ASSETS . "/fonts/thmanyahsans-$file.woff2') format('woff2')}\r\n";
    }
    foreach (MAIL_DARK as $selector => $rule) {
        $dark .= $selector . '{' . $rule . "}\r\n";
        $outlook .= '[data-ogsc] ' . $selector . '{' . $rule . "}\r\n";
    }
    return "<head>\r\n<meta charset=\"utf-8\">\r\n<meta name=\"viewport\" content=\"width=device-width, initial-scale=1\">\r\n"
         . "<meta name=\"x-apple-disable-message-reformatting\">\r\n<meta name=\"format-detection\" content=\"telephone=no,address=no,email=no,date=no\">\r\n"
         . "<meta name=\"color-scheme\" content=\"light only\">\r\n<meta name=\"supported-color-schemes\" content=\"light only\">\r\n"
         . '<title>' . mailEsc($title) . "</title>\r\n"
         . "<!--[if mso]><xml><o:OfficeDocumentSettings><o:PixelsPerInch>96</o:PixelsPerInch></o:OfficeDocumentSettings></xml><![endif]-->\r\n"
         . "<style>\r\n$fonts</style>\r\n<style>\r\n:root{color-scheme:light dark}\r\n"
         . "body{margin:0;padding:0;width:100%;-webkit-text-size-adjust:100%;-ms-text-size-adjust:100%}\r\n"
         . "table{border-collapse:collapse;mso-table-lspace:0;mso-table-rspace:0}\r\nimg{-ms-interpolation-mode:bicubic;border:0;outline:none}\r\n"
         . "a[x-apple-data-detectors]{color:inherit!important;text-decoration:none!important}\r\n"
         . "@media only screen and (max-width:620px){\r\n.wrap{padding:0!important}\r\n.card{border-radius:0!important}\r\n"
         . ".pad{padding-left:20px!important;padding-right:20px!important}\r\n.button{width:100%!important}\r\n.button a{display:block!important}\r\n"
         . ".label,.value{display:block!important;width:auto!important}\r\n.label{padding-bottom:0!important}\r\n.value{padding-top:0!important}\r\n}\r\n"
         . ".dark-only{display:none;max-height:0;overflow:hidden;mso-hide:all}\r\n@media (prefers-color-scheme:dark){\r\n$dark}\r\n$outlook</style>\r\n"
         . "<!--[if mso]><style>body,table,td,p,a,span{font-family:Tahoma,Arial,sans-serif!important}</style><![endif]-->\r\n</head>\r\n";
}

/** الحقوق وروابط التواصل أسفل البطاقة */
function mailFooter(string $lang): string
{
    $year = (new DateTimeImmutable('now', new DateTimeZone('Asia/Riyadh')))->format('Y');
    $icons = '';
    foreach (MAIL_LINKS as $name => [$url, $ar, $en]) {
        $icons .= '<td style="padding:0 5px"><a href="' . $url . '" style="text-decoration:none"><img src="' . MAIL_ASSETS . '/images/mail/icon-' . $name
               . '.png" width="32" height="32" alt="' . ($lang === 'en' ? $en : $ar) . '" style="display:block;width:32px;height:32px;' . MAIL_SANS . ";font-size:9px;color:#5039a8\"></a></td>\r\n";
    }
    return '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="max-width:600px;margin:0 auto">' . "\r\n"
         . '<tr><td class="muted" align="center" style="padding:16px 20px 0;' . MAIL_SANS . ';font-size:12px;line-height:2;color:#5b5680;text-align:center">'
         . MAIL_TEXT[$lang]['rights'] . $year . "</td></tr>\r\n"
         . '<tr><td align="center" style="padding:10px 12px 0"><table role="presentation" cellpadding="0" cellspacing="0" align="center" dir="ltr" style="margin:0 auto"><tr>'
         . "\r\n" . $icons . "</tr></table></td></tr>\r\n</table>\r\n";
}

/** الرسالة كاملة. $greeting سطر المخاطبة، ويُترك فارغًا إن لم يكن لها مخاطَب */
function mailPage(string $lang, string $title, string $greeting, string $innerHtml): string
{
    $lang = mailLang($lang);
    $t = MAIL_TEXT[$lang];
    $cell = '<tr><td class="pad" dir="' . $t['dir'] . '" align="' . $t['side'] . '" style="padding:%dpx 40px 0;text-align:' . $t['side'] . '">';
    $name = $greeting === '' ? '' : '<p class="ink" style="margin:6px 0 0;' . MAIL_SERIF . ';font-size:21px;font-weight:700;line-height:1.7;color:#20134f;text-align:'
          . $t['side'] . '">' . mailEsc($greeting) . "</p>\r\n";
    return "<!doctype html>\r\n<html lang=\"$lang\" dir=\"{$t['dir']}\" xmlns=\"http://www.w3.org/1999/xhtml\" xmlns:o=\"urn:schemas-microsoft-com:office:office\">\r\n"
         . mailHead($title) . "<body class=\"bg\" style=\"margin:0;padding:0;background:#f6f4fc\">\r\n"
         . '<div style="display:none;max-height:0;overflow:hidden;mso-hide:all">' . mailPreview($innerHtml) . str_repeat('&#847;&zwnj;&nbsp;', 60) . "</div>\r\n"
         . '<table role="presentation" class="bg" width="100%" cellpadding="0" cellspacing="0" dir="' . $t['dir'] . "\" style=\"background:#f6f4fc\">\r\n"
         . "<tr><td class=\"wrap\" align=\"center\" style=\"padding:28px 12px\">\r\n"
         . "<!--[if mso]><table role=\"presentation\" width=\"600\" cellpadding=\"0\" cellspacing=\"0\" align=\"center\"><tr><td><![endif]-->\r\n"
         . '<table role="presentation" class="card" width="100%" cellpadding="0" cellspacing="0" dir="' . $t['dir'] . "\" style=\"max-width:600px;margin:0 auto;background:#ffffff;border-radius:18px;overflow:hidden\">\r\n"
         . "<tr><td height=\"6\" bgcolor=\"#5039a8\" style=\"height:6px;line-height:6px;font-size:6px;background:#5039a8;background-image:linear-gradient(90deg,#814fc3,#5039a8,#282692)\">&nbsp;</td></tr>\r\n"
         . sprintf($cell, 28) . mailImage('logo', [200, 73], $t['company']) . "</td></tr>\r\n"
         . sprintf($cell, 28) . mailImage('salam-' . $lang, $t['salam_size'], $t['salam']) . $name . "</td></tr>\r\n"
         . sprintf($cell, 22) . "\r\n" . $innerHtml . "</td></tr>\r\n"
         . sprintf($cell, 22) . mailImage('signoff-' . $lang, $t['signoff_size'], $t['signoff'])
         . '<p class="ink" style="margin:0;' . MAIL_SANS . ';font-size:14px;font-weight:700;line-height:1.8;color:#20134f;text-align:' . $t['side'] . '">' . $t['company'] . "</p></td></tr>\r\n"
         . '<tr><td style="padding:6px 0 0;line-height:0;font-size:0"><img src="' . MAIL_ASSETS . "/images/mail/wave.png?v=98981ff8\" width=\"600\" height=\"90\" alt=\"\" style=\"display:block;width:100%;height:auto\"></td></tr>\r\n"
         . "</table>\r\n<!--[if mso]></td></tr></table><![endif]-->\r\n" . mailFooter($lang) . "</td></tr>\r\n</table>\r\n</body></html>";
}

/** أول فقرة من المتن: تظهر بجانب العنوان في قائمة الرسائل */
function mailPreview(string $innerHtml): string
{
    return preg_match('#<p\b[^>]*>(.*?)</p>#su', $innerHtml, $m) ? trim(strip_tags(str_replace('<br>', ' ', $m[1]))) : '';
}
