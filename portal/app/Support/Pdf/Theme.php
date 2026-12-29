<?php

namespace App\Support\Pdf;

/** ألوان الهوية في الوثائق، وأشكال النص المشتركة. */
class Theme
{
    public const PAPER = '#ffffff';

    public const INK = '#20134f';

    public const PRIMARY = '#282692';

    public const VIOLET = '#5039a8';

    public const LILAC = '#814fc3';

    public const MUTED = '#5b5680';

    public const DOTS = '#8d86ad';

    public const RULE = '#ddd5f1';

    public const TABLE_RULE = '#d5cbee';

    public const TINT = '#f3effc';

    public const TINT_LIGHT = '#faf8fe';

    /** حبر التوقيع اليدوي. */
    public const PEN = '#1a3abf';

    /** البنفسجي الثالث بنسبة 7.5% على أبيض. لون مصمت، فلا يغمق حيث تتراكب الحروف المتصلة. */
    public const WATERMARK = '#f2f0f8';

    public static function body(): TextStyle
    {
        return new TextStyle(400, 10.2, 1.8);
    }

    public static function cell(int $weight = 400): TextStyle
    {
        return new TextStyle($weight, 9.1, 1.6);
    }
}
