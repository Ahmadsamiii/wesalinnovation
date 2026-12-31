<?php

namespace App\Support;

use Illuminate\Support\HtmlString;

/** الكلمات المهمة في متن الرسائل: تُكتب في ملفات اللغة بين <b> و</b>، وتظهر بخط عريض. */
final class MailText
{
    private const PAIR = '/&lt;b&gt;(.*?)&lt;\/b&gt;/su';

    /** النص كله يُهرَّب أولًا، فلا يمر من بيانات المستخدمين أي وسم آخر. */
    public static function html(string $line): HtmlString
    {
        $html = (string) preg_replace(self::PAIR, '<strong style="font-weight:700">$1</strong>', e($line));

        return new HtmlString(str_replace(Riyal::SIGN, (string) Riyal::mail(Riyal::SIGN), $html));
    }

    /** للنسخة النصية، ولكل موضع لا يقبل التنسيق. */
    public static function plain(string $line): string
    {
        return Riyal::words(str_replace(['<b>', '</b>'], '', $line));
    }
}
