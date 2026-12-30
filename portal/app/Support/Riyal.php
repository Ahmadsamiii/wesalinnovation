<?php

namespace App\Support;

use Illuminate\Support\HtmlString;

/**
 * شعار الريال السعودي. يُكتب في النص برمزه الموحد U+20C1 يسار الرقم في اللغتين، وترسمه
 * الشاشات من public/fonts/riyal.woff2، والعقود من خط ثمانية. وقارئ الشاشة يسمع اسم العملة.
 */
class Riyal
{
    public const SIGN = "\u{20C1}";

    /** $locale لغة النص إن خالفت لغة الواجهة، كعقد بالإنجليزية في واجهة عربية. */
    public static function html(?string $text, ?string $locale = null): HtmlString
    {
        return self::replace($text, '<span role="img" aria-label="'.e(__('portal.riyal', [], $locale)).'">'.self::SIGN.'</span>');
    }

    /** برامج البريد لا تحمّل الخطوط، فالشعار فيها صورة بلون يظهر على الفاتح والداكن. */
    public static function mail(?string $text): HtmlString
    {
        return self::replace($text, '<img src="'.e(asset('images/mail/riyal.png')).'" width="13" height="14" alt="'.e(__('portal.riyal'))
            .'" style="display:inline-block;width:13px;height:14px;vertical-align:-2px">');
    }

    /** الرسالة النصية بلا صور ولا خطوط، فتُكتب العملة فيها بالحروف. */
    public static function words(?string $text): string
    {
        return str_replace(self::SIGN, __('portal.riyal'), (string) $text);
    }

    /**
     * ما كتبه المستخدم أو حدده قد يفقد علامة الاتجاه بعد الشعار، فينتقل الشعار إلى يمين الرقم.
     * ولا يُستعمل في نص العقد، فمواضع الملاحظات فيه بعدد الأحرف.
     */
    public static function typed(?string $text): HtmlString
    {
        return self::html(preg_replace('/(\d\s)'.self::SIGN.'(?!\x{200F})/u', '$1'.self::SIGN."\u{200F}", (string) $text));
    }

    private static function replace(?string $text, string $sign): HtmlString
    {
        return new HtmlString(str_replace(self::SIGN, $sign, e($text)));
    }
}
