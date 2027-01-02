<?php

namespace App\Support\Photos;

/**
 * ينظّف ملف الصورة من بياناتها الخفية (الموقع ونوع الجهاز والتاريخ) قبل حفظها، ولا يقبل إلا ملفًا سليم البنية.
 * لا يحتاج مكتبة صور: يقرأ مقاطع JPEG وأجزاء PNG ويُبقي ما يلزم لرسم الصورة.
 */
class PhotoFile
{
    /** أجزاء PNG التي تحمل بيانات خفية. */
    private const PNG_DROP = ['eXIf', 'tEXt', 'zTXt', 'iTXt', 'tIME'];

    public static function clean(string $bytes, string $mime): ?string
    {
        return match ($mime) {
            'image/jpeg' => self::jpeg($bytes),
            'image/png' => self::png($bytes),
            default => null,
        };
    }

    private static function jpeg(string $bytes): ?string
    {
        if (! str_starts_with($bytes, "\xFF\xD8")) {
            return null;
        }

        $out = "\xFF\xD8";
        $at = 2;
        $size = strlen($bytes);

        while ($at + 4 <= $size) {
            if ($bytes[$at] !== "\xFF") {
                return null;
            }

            $marker = ord($bytes[$at + 1]);

            if ($marker === 0xDA) {
                return $out.substr($bytes, $at);
            }

            $length = (ord($bytes[$at + 2]) << 8) | ord($bytes[$at + 3]);
            $segment = substr($bytes, $at, $length + 2);
            // APP1 إلى APP15 والتعليقات فيها البيانات الخفية. APP0 وجداول الرسم تبقى.
            ($marker >= 0xE1 && $marker <= 0xEF) || $marker === 0xFE || $out .= $segment;
            $at += $length + 2;
        }

        return null;
    }

    private static function png(string $bytes): ?string
    {
        $signature = "\x89PNG\r\n\x1a\n";

        if (! str_starts_with($bytes, $signature)) {
            return null;
        }

        $out = $signature;
        $at = 8;
        $size = strlen($bytes);
        $ended = false;

        while ($at + 12 <= $size) {
            $length = unpack('N', substr($bytes, $at, 4))[1];
            $type = substr($bytes, $at + 4, 4);
            $chunk = substr($bytes, $at, $length + 12);
            in_array($type, self::PNG_DROP, true) || $out .= $chunk;
            $at += $length + 12;

            if ($type === 'IEND') {
                $ended = true;
                break;
            }
        }

        return $ended ? $out : null;
    }
}
