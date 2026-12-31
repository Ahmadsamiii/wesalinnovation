<?php

namespace App\Support\Verification;

use App\Models\Contract;
use App\Models\DocumentVerification;
use App\Models\Engagement;
use Carbon\CarbonInterface;

/** ما يحمله رأس كل وثيقة: رمز QR يفتح صفحة التحقق، ورقم الوثيقة، وتاريخها بالميلادي. */
class Mark
{
    /** رقم الوثيقة الموقّعة وحدها. قبل التوقيع تحمل رقم المسودة. */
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

        return ['url' => route('verify', $link), 'number' => $number ?: self::reference($code), 'date' => self::date($at, $locale)];
    }

    /** رقم المسودة: يُشتق من رمز التحقق. أما رقم العقد فلا يُعطى إلا عند التوقيع، فلا تضيع أرقام لمسودات لم تُوقَّع. */
    public static function reference(string $code): string
    {
        return 'WI-D-'.$code;
    }

    /** «27 ديسمبر، 2026م» و«27 December, 2026». */
    public static function date(CarbonInterface $date, string $locale): string
    {
        $date = $date->copy()->timezone('Asia/Riyadh')->locale($locale);

        return $locale === 'ar' ? $date->isoFormat('D MMMM').'، '.$date->year.'م' : $date->isoFormat('D MMMM').', '.$date->year;
    }
}
