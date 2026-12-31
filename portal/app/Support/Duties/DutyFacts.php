<?php

namespace App\Support\Duties;

use App\Enums\AuditAction;
use App\Models\DutyFact;
use App\Models\User;
use App\Support\Audit;
use Carbon\CarbonImmutable;

/**
 * بيانات الشركة التي تُبنى عليها المواعيد. يدخلها مدير النظام، وتبدأ فارغة، ولا يُخترع منها شيء.
 * نوع كل بيان في config/duties.php: date أو day أو yes_no.
 */
final class DutyFacts
{
    public const DATE_FORMAT = 'Y-m-d';

    /** @return list<string> */
    public static function keys(): array
    {
        return array_keys(config('duties.facts'));
    }

    /** @return 'date'|'day'|'yes_no'|null */
    public static function type(string $key): ?string
    {
        return config('duties.facts')[$key] ?? null;
    }

    /**
     * ما أُدخل منها فعلًا. البيان الفارغ غير موجود.
     *
     * @return array<string, string>
     */
    public static function all(): array
    {
        return array_filter(DutyFact::query()->whereNotNull('value')->pluck('value', 'key')->all(), fn (string $value, string $key): bool => self::type($key) !== null && $value !== '', ARRAY_FILTER_USE_BOTH);
    }

    public static function any(): bool
    {
        return self::all() !== [];
    }

    public static function date(?string $value): ?CarbonImmutable
    {
        $date = $value === null ? false : CarbonImmutable::createFromFormat('!'.self::DATE_FORMAT, $value);

        return $date === false || $date->format(self::DATE_FORMAT) !== $value ? null : $date;
    }

    /**
     * يحفظ ما أُدخل، والفارغ يمحو البيان. لا يقبل إلا بيانات معرَّفة في الإعدادات.
     *
     * @param  array<string, mixed>  $input
     * @return list<string> ما تغيّر منها
     */
    public static function save(array $input, User $by): array
    {
        $before = self::all();
        $changed = [];

        foreach (self::keys() as $key) {
            $value = self::clean($input[$key] ?? null);

            if (($before[$key] ?? null) === $value) {
                continue;
            }

            DutyFact::updateOrCreate(['key' => $key], ['value' => $value, 'updated_by' => $by->id]);
            $changed[] = $key;
        }

        // أسماء البيانات وحدها في السجل، لا قيمها.
        $changed === [] || Audit::record(AuditAction::DutyFactsSaved, $by, meta: ['facts' => $changed]);

        return $changed;
    }

    private static function clean(mixed $value): ?string
    {
        $text = is_string($value) ? trim($value) : '';

        return $text === '' ? null : $text;
    }
}
