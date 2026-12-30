<?php

namespace App\Support;

/**
 * رابط صورة من صور البوابة وفيه بصمة محتواها. شبكة التوزيع والمتصفحات تحفظ الصورة برابطها،
 * فلو تغيرت الصورة وبقي رابطها لاستمر ظهور القديمة.
 */
final class PublicImage
{
    public static function url(string $path): string
    {
        $file = public_path($path);

        return asset($path).(is_file($file) ? '?v='.substr((string) md5_file($file), 0, 8) : '');
    }
}
