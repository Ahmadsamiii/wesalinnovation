<?php

namespace App\Support\Contracts;

/** قيمة العقد كتابةً، حتى 999 مليونًا. */
class AmountWords
{
    private const AR_ONES = ['', 'واحد', 'اثنان', 'ثلاثة', 'أربعة', 'خمسة', 'ستة', 'سبعة', 'ثمانية', 'تسعة', 'عشرة',
        'أحد عشر', 'اثنا عشر', 'ثلاثة عشر', 'أربعة عشر', 'خمسة عشر', 'ستة عشر', 'سبعة عشر', 'ثمانية عشر', 'تسعة عشر'];

    private const AR_TENS = ['', '', 'عشرون', 'ثلاثون', 'أربعون', 'خمسون', 'ستون', 'سبعون', 'ثمانون', 'تسعون'];

    private const AR_HUNDREDS = ['', 'مئة', 'مئتان', 'ثلاثمئة', 'أربعمئة', 'خمسمئة', 'ستمئة', 'سبعمئة', 'ثمانمئة', 'تسعمئة'];

    /** المفرد، والمثنى، والجمع لما بين 3 و10، والمنصوب لما بين 11 و99. */
    private const AR_SCALES = [1_000_000 => ['مليون', 'مليونان', 'ملايين', 'مليونًا'], 1000 => ['ألف', 'ألفان', 'آلاف', 'ألفًا']];

    private const EN_ONES = ['', 'one', 'two', 'three', 'four', 'five', 'six', 'seven', 'eight', 'nine', 'ten', 'eleven',
        'twelve', 'thirteen', 'fourteen', 'fifteen', 'sixteen', 'seventeen', 'eighteen', 'nineteen'];

    private const EN_TENS = ['', '', 'twenty', 'thirty', 'forty', 'fifty', 'sixty', 'seventy', 'eighty', 'ninety'];

    public static function of(int $halalas, string $locale): string
    {
        $riyals = intdiv($halalas, 100);
        $rest = $halalas % 100;

        if ($locale === 'en') {
            return self::english($riyals).' Saudi riyal'.($riyals === 1 ? '' : 's').($rest === 0 ? '' : " and $rest halalas");
        }

        return self::arabic($riyals).($rest === 0 ? '' : " و$rest هللة");
    }

    private static function arabic(int $number): string
    {
        if ($number <= 2) {
            return ['صفر ريال سعودي', 'ريال سعودي واحد', 'ريالان سعوديان'][$number];
        }

        $parts = [];
        $left = $number;

        foreach (self::AR_SCALES as $scale => $names) {
            $count = intdiv($left, $scale);
            $left %= $scale;

            if ($count > 0) {
                $parts[] = self::arabicScale($count, $names, $left === 0);
            }
        }

        if ($left > 0) {
            $parts[] = self::arabicBelowThousand($left);
        }

        // المضاف إلى المعدود تسقط نونه: «ألفا ريال».
        $words = preg_replace('/(مئت|ألف|مليون)ان$/u', '$1ا', implode(' و', $parts));

        return $words.' '.match (true) {
            $number % 100 >= 3 && $number % 100 <= 10 => 'ريالات سعودية',
            $number % 100 >= 11 => 'ريالًا سعوديًا',
            default => 'ريال سعودي',
        };
    }

    /**
     * @param  array{string, string, string, string}  $names
     */
    private static function arabicScale(int $count, array $names, bool $last): string
    {
        return match (true) {
            $count === 1 => $names[0],
            $count === 2 => $names[1],
            default => self::arabicBelowThousand($count).' '.match (true) {
                $count % 100 >= 3 && $count % 100 <= 10 => $names[2],
                $count % 100 >= 11 && ! $last => $names[3],
                default => $names[0],
            },
        };
    }

    private static function arabicBelowThousand(int $number): string
    {
        $parts = [self::AR_HUNDREDS[intdiv($number, 100)]];
        $rest = $number % 100;
        $parts = $rest < 20
            ? [...$parts, self::AR_ONES[$rest]]
            : [...$parts, self::AR_ONES[$rest % 10], self::AR_TENS[intdiv($rest, 10)]];

        return implode(' و', array_filter($parts));
    }

    private static function english(int $number): string
    {
        $parts = [];

        foreach ([1_000_000 => ' million', 1000 => ' thousand', 1 => ''] as $scale => $name) {
            $count = intdiv($number, $scale) % 1000;

            if ($count > 0) {
                $parts[] = self::englishBelowThousand($count).$name;
            }
        }

        return $parts === [] ? 'zero' : implode(' ', $parts);
    }

    private static function englishBelowThousand(int $number): string
    {
        $rest = $number % 100;
        $words = $rest < 20 ? self::EN_ONES[$rest]
            : self::EN_TENS[intdiv($rest, 10)].($rest % 10 === 0 ? '' : '-'.self::EN_ONES[$rest % 10]);
        $hundreds = intdiv($number, 100);

        return implode(' and ', array_filter([$hundreds === 0 ? '' : self::EN_ONES[$hundreds].' hundred', $words]));
    }
}
