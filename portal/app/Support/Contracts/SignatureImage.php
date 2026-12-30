<?php

namespace App\Support\Contracts;

use App\Support\Pdf\Picture;
use InvalidArgumentException;

/**
 * صورة توقيع جهّزها المتصفح: PNG فيها الحبر وحده على خلفية شفافة. تُحفظ مشفّرة مكان الرسم،
 * ولا تصل الصورة الأصلية إلى الخادم.
 */
class SignatureImage
{
    private const MAX_BYTES = 400_000;

    /** أقل العرض والارتفاع وأكبرهما. المتصفح يصغّر الصورة إلى ما دونهما. */
    private const SIZES = ['width' => [40, 1000], 'height' => [10, 600]];

    /** أقل حصة للحبر من الصورة وأكبرها: لا تُقبل صورة فارغة ولا لون يملأ المساحة. */
    private const INK = [0.002, 0.6];

    /** شفافية البكسل التي يُعد عندها حبرًا. */
    private const VISIBLE = 128;

    /** إضاءة الحبر التي لا يُقرأ بعدها على ورق أبيض. ومثلها في signature-ink.js. */
    private const LIGHT = 150;

    /**
     * @return array{w: int, h: int, image: string}|null
     */
    public static function read(mixed $base64): ?array
    {
        $data = is_string($base64) && strlen($base64) <= self::MAX_BYTES ? base64_decode($base64, true) : false;

        if ($data === false) {
            return null;
        }

        try {
            [$width, $height] = Picture::size($data);
            $isReadable = self::fits($width, $height) && self::isInked(Picture::planes($data));
            $image = $isReadable ? Picture::bare($data) : null;
        } catch (InvalidArgumentException) {
            return null;
        }

        return $image === null ? null : ['w' => $width, 'h' => $height, 'image' => base64_encode($image)];
    }

    private static function fits(int $width, int $height): bool
    {
        [$narrow, $wide] = self::SIZES['width'];
        [$low, $high] = self::SIZES['height'];

        return $width >= $narrow && $width <= $wide && $height >= $low && $height <= $high;
    }

    /**
     * فيها حبر يكفي توقيعًا، ويُقرأ: الحبر الفاتح لا يُرى في العقد المطبوع.
     *
     * @param  list<string>  $planes  الأحمر والأخضر والأزرق والشفافية
     */
    private static function isInked(array $planes): bool
    {
        [$red, $green, $blue, $opacity] = $planes;
        $size = strlen($opacity);
        $ink = $dark = 0;

        for ($i = 0; $i < $size; $i++) {
            if (ord($opacity[$i]) >= self::VISIBLE) {
                $ink++;
                $dark += ord($red[$i]) * 0.3 + ord($green[$i]) * 0.59 + ord($blue[$i]) * 0.11 < self::LIGHT ? 1 : 0;
            }
        }

        return $dark / $size >= self::INK[0] && $ink / $size <= self::INK[1];
    }
}
