<?php

namespace App\Support;

use Illuminate\Http\Request;

class CodeInput
{
    private const ARABIC_DIGITS = [
        '٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4',
        '٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9',
    ];

    /** يقرأ الرمز من الخانات المنفصلة أو من حقل واحد، ويقبل الأرقام العربية. */
    public static function read(Request $request, int $length): string
    {
        $digits = $request->input('digits');
        $raw = is_array($digits) ? implode('', array_filter($digits, 'is_string')) : $request->input('code');
        $code = is_string($raw) ? preg_replace('/\D+/', '', strtr($raw, self::ARABIC_DIGITS)) : '';
        $request->merge(['code' => $code]);

        return $request->validate(
            ['code' => ['required', 'string', 'size:'.$length]],
            ['code.*' => __('portal.two_factor.digits_'.$length)],
        )['code'];
    }
}
