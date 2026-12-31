<?php

namespace App\Support\Duties;

use Illuminate\Support\Facades\DB;

/**
 * يزرع قواعد الالتزامات الأولى من config/duty_rules.php. يُضيف ما غاب برمزه ولا يمس ما عدّله مدير النظام.
 * لا يتصل بنماذج التطبيق، فيبقى الترحيل صالحًا مهما تغيّرت النماذج بعده.
 */
final class DutySeed
{
    /** @return int عدد القواعد المضافة */
    public static function run(): int
    {
        $rules = config('duty_rules');
        $now = now();
        $added = 0;

        foreach ($rules['rules'] as $position => $row) {
            $added += DB::table('duty_rules')->insertOrIgnore(self::row($row, $rules, $position + 1) + ['created_at' => $now, 'updated_at' => $now]);
        }

        return $added;
    }

    /**
     * @param  array<int, mixed>  $row
     * @param  array<string, array<string, mixed>>  $rules
     * @return array<string, mixed>
     */
    private static function row(array $row, array $rules, int $position): array
    {
        [$code, $kind, $owner, $frequency, $name, $authority, $due, $needs, $steps] = $row;
        [$dueKind, $anchor, $day, $months, $days] = $due ?? [null, null, null, 0, 0];

        return [
            'code' => $code, 'kind' => $kind, 'owner' => $owner, 'frequency' => $frequency,
            'name' => $name[0], 'name_en' => $name[1], 'authority' => $rules['authorities'][$authority][0], 'authority_en' => $rules['authorities'][$authority][1],
            'steps' => json_encode(array_map(fn (array $step): array => ['ar' => $step[0], 'en' => $step[1]], $rules['steps'][$steps]), JSON_UNESCAPED_UNICODE),
            'due_kind' => $dueKind, 'anchor' => $anchor, 'due_day' => $day, 'offset_months' => $months, 'offset_days' => $days,
            'needs' => $needs, 'active' => true, 'position' => $position,
        ];
    }
}
