<?php

namespace App\Support\Verification;

use App\Models\Contract;
use App\Models\DocumentVerification;
use App\Models\Engagement;
use App\Support\Pdf\Fit;
use App\Support\Pdf\TextStyle;
use App\Support\Pdf\Typesetter;
use Carbon\CarbonInterface;

/**
 * ما يحمله رأس كل وثيقة: رمز QR يفتح صفحة التحقق، وتحته رقم التحقق وتاريخ الوثيقة بالميلادي.
 * رقم التحقق منفصل عن رقم العقد: هذا يدخل به القارئ إلى صفحة التحقق، وذاك رقم العقد نفسه ويُعطى عند التوقيع.
 */
class Mark
{
    /** رقم العقد: للموقّع وحده. وهو غير رقم التحقق الذي تحمله الوثيقة تحت الرمز. */
    public static function numberOf(Contract|Engagement $subject): ?string
    {
        return $subject->isDone() ? $subject->number : null;
    }

    /**
     * @return array{url: string, number: string, date: string}
     */
    public static function of(Contract|Engagement $subject, string $locale, ?string $number = null): array
    {
        $code = DocumentVerification::codeFor($subject);
        // الملف قبل التوقيع (d) يقول عن نفسه إنه مسودة ولو وُقّع العقد بعدها. واللغة (l) لغة الوثيقة.
        $link = ['code' => $code, 'l' => $locale] + ($number === null ? ['d' => 1] : []);
        $at = $number !== null && $subject->effective_at !== null ? $subject->effective_at : now();

        return ['url' => route('verify', $link), 'number' => $code, 'date' => self::date($at, $locale)];
    }

    /**
     * حجم خط الرقم والتاريخ بالبكسل في الصفحة، ليكون كل منهما بعرض الرمز بالضبط (96 بكسل).
     * النص لا يتغير، وحجم الخط وحده هو الذي يتغير. وهذه نفس القاعدة في ملف PDF.
     *
     * @param  array{number: string, date: string}  $mark
     * @return array{number: float, date: float}
     */
    public static function sizes(array $mark, string $locale): array
    {
        $type = new Typesetter($locale === 'ar');
        $px = fn (string $text, int $weight): float => round(Fit::line($type, $text, new TextStyle($weight, 9, 1.5), 25.4)['style']->points * 96 / 72, 2);

        return ['number' => $px($mark['number'], 700), 'date' => $px($mark['date'], 500)];
    }

    /** «27 ديسمبر، 2026م» و«27 December, 2026». */
    public static function date(CarbonInterface $date, string $locale): string
    {
        $date = $date->copy()->timezone('Asia/Riyadh')->locale($locale);

        return $locale === 'ar' ? $date->isoFormat('D MMMM').'، '.$date->year.'م' : $date->isoFormat('D MMMM').', '.$date->year;
    }
}
