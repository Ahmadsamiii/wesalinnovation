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
        return new HtmlString((string) preg_replace(self::PAIR, '<strong style="font-weight:700">$1</strong>', e($line)));
    }

    /** للنسخة النصية، ولكل موضع لا يقبل التنسيق. */
    public static function plain(string $line): string
    {
        return str_replace(['<b>', '</b>'], '', $line);
    }
}
