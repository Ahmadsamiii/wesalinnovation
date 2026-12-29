<?php

namespace App\Support\Contracts;

use App\Models\Contract;
use App\Models\ContractVersion;

/**
 * بيانات الجهة داخل المسودة. يعدّلها العميل بعد إنشاء المسودة، أو يتغير نصها في المتن وحده،
 * فلا تُرسل المسودة حتى يتفق نصها وبيانات الجهة، ومنها يُؤخذ اسم الموقّع وصفته.
 */
class PartyData
{
    public const KEYS = ['client', 'creg', 'caddr', 'csign', 'ctitle', 'cauth', 'cmail', 'cphone', 'crep'];

    /**
     * خانات بيانات الجهة في نص من الصيغة.
     *
     * @return list<string>
     */
    public static function keys(string $text): array
    {
        preg_match_all('/\{\{(\w+)\}\}/', $text, $found);

        return array_values(array_unique(array_intersect($found[1], self::KEYS)));
    }

    /**
     * بيانات تختلف عما في المسودة. new فارغة: لا قيمة لها بلغة العقد، فيكتبها من يصوغه.
     *
     * @return list<array{key: string, label: string, old: ?string, new: ?string}>
     */
    public static function changes(Contract $contract, ContractVersion $version): array
    {
        $used = self::keys(implode(self::units($version)));
        $changes = [];

        foreach (self::current($contract, $version) as $key => $now) {
            $old = $version->values[$key]['value'] ?? null;

            if (in_array($key, $used, true) && ($now['value'] === null || $now['value'] !== $old)) {
                $changes[] = ['key' => $key, 'label' => __('contracts.server.fields.'.$key), 'old' => $old, 'new' => $now['value']];
            }
        }

        return $changes;
    }

    /**
     * قيم كتبها من يصوغ العقد لأن المسجل بلغة أخرى، فله أن يصححها.
     *
     * @return list<array{key: string, label: string, value: ?string}>
     */
    public static function written(Contract $contract, ContractVersion $version): array
    {
        $used = self::keys(implode(self::units($version)));
        $changed = array_column(self::changes($contract, $version), 'key');
        $written = [];

        foreach (Values::resolve($contract, $version->document['locale'], []) as $key => $now) {
            if ($now['value'] === null && in_array($key, $used, true) && ! in_array($key, $changed, true)) {
                $written[] = ['key' => $key, 'label' => __('contracts.server.fields.'.$key), 'value' => $version->values[$key]['value'] ?? null];
            }
        }

        return $written;
    }

    /**
     * أجزاء تغيّر في متنها نص بيانات الجهة عما في المسودة.
     *
     * @return list<string>
     */
    public static function mismatched(ContractVersion $version): array
    {
        $units = [];

        foreach (self::units($version) as $unit => $source) {
            $text = Document::unit($version->document, $unit);

            // البند المحذوف ليس اختلافًا.
            if ($text !== null && ! PartyText::holds($source, $text, $version->values)) {
                $units[] = $unit;
            }
        }

        return Document::labels($version->document, $units);
    }

    /**
     * ينقل بيانات الجهة الحالية إلى المسودة. ما عدّله من يصوغ العقد حول القيمة يبقى، وما ضاع
     * منه موضع القيمة يعود إلى نص الصيغة.
     *
     * @param  array<string, ?string>  $written  قيم بلغة العقد لما كُتب بلغة أخرى
     * @return list<string> أجزاء عاد فيها نص الصيغة مكان تعديل سابق
     */
    public static function refresh(Contract $contract, ContractVersion $version, array $written): array
    {
        [$before, $old] = [$version->document, $version->values];
        $new = array_replace($old, self::current($contract, $version, $written));
        $document = $before;
        $restored = [];

        foreach (self::units($version) as $unit => $source) {
            $text = Document::unit($document, $unit);

            if ($text === null) {
                continue;
            }

            [$text, $kept] = self::rewrite($source, $text, $old, $new);
            $document = Document::write($document, $unit, $text);
            $kept || $restored[] = $unit;
        }

        foreach ($version->slots['summary'] ?? [] as $row => $source) {
            $document['summary'][$row][1] = Values::fill($source, $new);
        }

        $version->update(['document' => $document, 'values' => $new]);
        Notes::anchor($version, $before);

        return Document::labels($document, $restored);
    }

    /**
     * الموقّع عن العميل من بيانات الجهة، وبلغة العقد كما كُتبت فيه.
     *
     * @return array{name: string, title: string, entity: string}
     */
    public static function signatory(Contract $contract, ContractVersion $version): array
    {
        $now = self::current($contract, $version);

        return array_map(fn (string $key): string => (string) $now[$key]['value'], ['name' => 'csign', 'title' => 'ctitle', 'entity' => 'client']);
    }

    /**
     * القيم كما هي الآن: من بيانات الجهة، أو ما كُتب بلغة العقد ما دام أصله لم يتغير.
     *
     * @param  array<string, ?string>  $written
     * @return array<string, array{value: ?string, source: ?string, raw: ?string}>
     */
    private static function current(Contract $contract, ContractVersion $version, array $written = []): array
    {
        $now = array_intersect_key(Values::resolve($contract, $version->document['locale'], $written), array_flip(self::KEYS));

        foreach ($now as $key => $value) {
            $kept = $version->values[$key] ?? null;

            if ($value['value'] === null && $kept !== null && $value['raw'] === ($kept['raw'] ?? null)) {
                $now[$key] = $kept;
            }
        }

        return $now;
    }

    /**
     * @return array<string, string>
     */
    private static function units(ContractVersion $version): array
    {
        return $version->slots['units'] ?? [];
    }

    /**
     * @param  array<string, array<string, ?string>>  $old
     * @param  array<string, array<string, ?string>>  $new
     * @return array{string, bool} النص، وهل بقي فيه تعديل من يصوغ العقد
     */
    private static function rewrite(string $source, string $text, array $old, array $new): array
    {
        $clean = Values::fill($source, $new);

        if ($text === Values::fill($source, $old)) {
            return [$clean, true];
        }

        $edited = PartyText::swap($source, $text, $old, $new);

        return PartyText::holds($source, $edited, $new) ? [$edited, true] : [$clean, false];
    }
}
