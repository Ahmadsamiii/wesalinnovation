<?php

namespace App\Support\Engagements;

/** يوزّع قيمة عقد التنفيذ وحده على دفعاته بالنسب المقترحة. المبالغ بالهللات. */
class PaymentShares
{
    /**
     * كسر التقريب يبقى في الدفعة الأخيرة، فيساوي المجموع القيمة تمامًا.
     *
     * @return list<int>
     */
    public static function split(int $total): array
    {
        $shares = config('engagements.shares');
        $amounts = array_map(fn (int $share): int => (int) round($total * $share / 100), array_slice($shares, 0, -1));

        return [...$amounts, $total - array_sum($amounts)];
    }

    /**
     * تُعبأ المبالغ من القيمة ما دامت فارغة أو على توزيعها السابق. وما عدّله المستخدم بيده لا يتغير،
     * فيُعاد null لأن القيمة عندها هي مجموع الدفعات.
     *
     * @param  list<?int>  $amounts
     * @return list<int>|null
     */
    public static function fill(array $amounts, int $total): ?array
    {
        $typed = array_filter($amounts, fn (?int $amount): bool => $amount !== null);
        $free = $typed === [] || $amounts === self::split((int) array_sum($typed));

        return $free && count($amounts) === count(config('engagements.shares')) ? self::split($total) : null;
    }
}
