<?php

namespace App\Support\Intake;

use Illuminate\Support\Facades\Validator;

/** خطة مشروع عرضٍ بعينه، من ملف على الخادم باسم رمز العرض. */
class OfferTemplate
{
    /**
     * @return array<string, mixed>
     */
    public static function load(string $offer): array
    {
        $path = config('intake.offers_path').'/'.$offer.'.json';
        $data = is_file($path) ? json_decode((string) file_get_contents($path), true) : null;

        if (! is_array($data)) {
            throw new IntakeRefused('unknown_offer');
        }

        $validator = Validator::make($data, self::rules());

        if ($validator->fails()) {
            throw new IntakeRefused('offer_template:'.$validator->errors()->keys()[0]);
        }

        self::checkSums($data);
        self::checkLinks($data);

        return $data;
    }

    /**
     * مجموع قيم المهام يساوي قيمة المرحلة، ومجموع المراحل والدفعات يساوي الإجمالي.
     *
     * @param  array<string, mixed>  $data
     */
    private static function checkSums(array $data): void
    {
        foreach ($data['phases'] as $index => $phase) {
            if (self::halalas(array_sum(array_column($phase['tasks'], 'amount_sar'))) !== self::halalas($phase['amount_sar'])) {
                throw new IntakeRefused('offer_template:phases.'.$index.'.amount_sar');
            }
        }

        $total = self::halalas($data['total_sar']);

        foreach (['phases', 'payments'] as $list) {
            if (self::halalas(array_sum(array_column($data[$list], 'amount_sar'))) !== $total) {
                throw new IntakeRefused('offer_template:'.$list);
            }
        }
    }

    /**
     * كل نقطة تشير إلى مرحلة موجودة أو لا تخص مرحلة، وكل دفعة تشير إلى نقطة موجودة.
     * وإلا فلا تُراجَع المخرجات ولا تستحق الدفعة.
     *
     * @param  array<string, mixed>  $data
     */
    private static function checkLinks(array $data): void
    {
        foreach ($data['gates'] as $index => $gate) {
            if ($gate['phase'] !== null && $gate['phase'] > count($data['phases'])) {
                throw new IntakeRefused('offer_template:gates.'.$index.'.phase');
            }
        }

        foreach ($data['payments'] as $index => $payment) {
            if (! in_array($payment['gate'], array_column($data['gates'], 'code'), true)) {
                throw new IntakeRefused('offer_template:payments.'.$index.'.gate');
            }
        }
    }

    public static function halalas(int|float $sar): int
    {
        return (int) round($sar * 100);
    }

    /**
     * الحقول التي ينقصها المقابل الإنجليزي، فتظهر بالعربية في النسخة الإنجليزية.
     *
     * @param  array<string, mixed>  $data
     */
    public static function missingEnglish(array $data): int
    {
        $missing = 0;
        $walk = function (array $node) use (&$walk, &$missing): void {
            foreach ($node as $key => $value) {
                if (is_array($value)) {
                    $walk($value);
                } elseif (in_array($key, ['name', 'schedule', 'description', 'criteria', 'condition'], true)) {
                    $missing += empty($node[$key.'_en']) ? 1 : 0;
                }
            }
        };
        $walk($data);

        return $missing;
    }

    /**
     * @return array<string, list<mixed>>
     */
    private static function rules(): array
    {
        $text = ['required', 'string', 'max:255'];
        $money = ['required', 'numeric', 'min:0'];

        return [
            'client.name' => $text, 'project.name' => $text,
            'manager.email' => ['required', 'email'], 'manager.name' => $text, 'manager.phone' => ['required', 'string', 'max:20'],
            'total_sar' => $money, 'duration_days' => ['required', 'integer', 'min:1', 'max:3650'],
            'phases' => ['required', 'array', 'min:1'], 'phases.*.name' => $text, 'phases.*.schedule' => ['required', 'string', 'max:100'],
            'phases.*.amount_sar' => $money, 'phases.*.tasks' => ['required', 'array', 'min:1'],
            'phases.*.tasks.*.code' => ['required', 'string', 'max:8', 'distinct'], 'phases.*.tasks.*.name' => $text,
            'phases.*.tasks.*.description' => ['required', 'string', 'max:2000'], 'phases.*.tasks.*.amount_sar' => $money,
            'phases.*.deliverables' => ['present', 'array'], 'phases.*.deliverables.*.name' => $text,
            'gates' => ['required', 'array', 'min:1'], 'gates.*.code' => ['required', 'string', 'max:8', 'distinct'], 'gates.*.name' => $text,
            'gates.*.day' => ['required', 'integer', 'min:1'], 'gates.*.phase' => ['present', 'nullable', 'integer', 'min:1'], 'gates.*.criteria' => ['required', 'string', 'max:500'],
            'payments' => ['required', 'array', 'min:1'], 'payments.*.amount_sar' => $money,
            'payments.*.condition' => ['required', 'string', 'max:500'], 'payments.*.gate' => ['required', 'string', 'max:8'],
            'needs' => ['present', 'array'], 'needs.*.name' => $text,
        ];
    }
}
