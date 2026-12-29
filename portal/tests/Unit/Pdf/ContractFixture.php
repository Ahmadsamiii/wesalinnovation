<?php

namespace Tests\Unit\Pdf;

/** وثيقة عقد ببيانات مخترعة، فيها كل أنواع الكتل والحالات التي قد تكسر التوزيع. */
class ContractFixture
{
    private const TEXTS = [
        'ar' => [
            'name' => 'عقد تطوير منصة رقمية', 'project' => 'منصة خدمات المستفيدين',
            'summary' => [['اسم العميل', 'جهة تجريبية للخدمات'], ['قيمة العقد', '48,000 ريال سعودي'], ['مدة التنفيذ', '60 يوم عمل'], ['البريد', 'client@example.sa'], ['ملاحظة', '']],
            'agreed' => 'أقر الطرفان بقراءة هذا العقد وملاحقه والموافقة على ما ورد فيها.',
            'parties' => ['أطراف العقد', 'أُبرم هذا العقد بين الطرف الأول و«جهة تجريبية للخدمات» (سجل رقم 1010000000)، وتُرسل الإشعارات إلى client@example.sa أو +966 55 000 0000.'],
            'preamble' => ['التمهيد', 'قدّم الطرف الأول عرضه لتنفيذ {{project}}، واعتمده الطرف الثاني بتاريخ ................................، واتفقا على المواد التالية.'],
            'article' => 'مادة تجريبية رقم',
            'clauses' => [
                'يلتزم الطرف الأول بتنفيذ الأعمال وفق الملحق (1) بنسبة إنجاز لا تقل عن 95%، ويُسلَّم كل مخرج في موعده.',
                'تُستعمل مكتبات مثل Laravel/PHP وVue.js مفتوحة المصدر، وتُذكر تراخيصها (MIT، Apache 2.0) في الوثائق.',
                'يتحمّل كل طرف الضرر المباشر الناتج عن إخلاله بالتزاماته، على ألا يتجاوز إجمالي ما يتحمله قيمة العقد، ولا يسري هذا الحد على الغش أو الخطأ الجسيم ولا على الإخلال بالسرية.',
            ],
            'scope' => 'نطاق العمل', 'schedule' => 'الجدول الزمني', 'data' => 'معالجة البيانات',
            'head' => ['الرقم', 'البند', 'الوصف', 'القيمة'], 'phase' => 'المرحلة', 'item' => 'بند تجريبي', 'about' => 'وصف قصير للبند وما يُسلَّم فيه للطرف الثاني',
            'heading' => 'خارج نطاق العمل', 'pair' => ['العنصر', 'التفاصيل'], 'unbroken' => 'https://example.sa/',
        ],
        'en' => [
            'name' => 'Digital platform development contract', 'project' => 'Beneficiary services platform',
            'summary' => [['Client name', 'جهة تجريبية'], ['Contract value', 'SAR 48,000'], ['Delivery time', '60 working days'], ['Email', 'client@example.sa'], ['Note', '']],
            'agreed' => 'Both parties confirm that they have read and agreed to this Contract and its annexes.',
            'parties' => ['Parties', 'This Contract is made between the First Party and Sample Organization (جهة تجريبية), registration number 1010000000. Notices go to client@example.sa or +966 55 000 0000.'],
            'preamble' => ['Preamble', 'The First Party submitted its offer for {{project}}, and the Second Party approved it on ................................, and they agree to the following articles.'],
            'article' => 'Sample article number',
            'clauses' => [
                'The First Party performs the work under Annex 1 with at least 95% completion, and delivers each item on time.',
                'Open source libraries such as Laravel/PHP and Vue.js are used, and their licenses (MIT, Apache 2.0) are listed in the documentation.',
                'Each party bears direct damage caused by its breach, provided that its total liability does not exceed the contract value. This limit does not apply to fraud, gross negligence or a breach of confidentiality.',
            ],
            'scope' => 'Scope of work', 'schedule' => 'Schedule', 'data' => 'Data processing',
            'head' => ['No.', 'Item', 'Description', 'Value'], 'phase' => 'Phase', 'item' => 'Sample item', 'about' => 'A short description of the item and what the Second Party receives',
            'heading' => 'Outside the scope', 'pair' => ['Element', 'Details'], 'unbroken' => 'https://example.sa/',
        ],
    ];

    /** @return array<string, mixed> */
    public static function document(string $locale, int $articles = 12): array
    {
        $text = self::TEXTS[$locale];
        $parts = [
            self::part('parties', null, $text['parties'][0], [['type' => 'text', 'text' => $text['parties'][1]]]),
            self::part('article', null, $text['preamble'][0], [['type' => 'text', 'text' => $text['preamble'][1]]]),
        ];

        for ($number = 1; $number <= $articles; $number++) {
            $parts[] = self::part('article', $number, "{$text['article']} {$number}", array_map(
                fn (string $clause, int $i) => ['type' => 'clause', 'number' => $number.'.'.($i + 1), 'text' => $clause],
                $text['clauses'], array_keys($text['clauses']),
            ));
        }

        return [
            'locale' => $locale, 'kind' => 'platform', 'name' => $text['name'], 'project' => $text['project'],
            'number' => null, 'date' => null, 'summary' => $text['summary'], 'agreed' => $text['agreed'],
            'parts' => [...$parts, ...self::annexes($text)],
        ];
    }

    /** @return array<string, mixed> توقيع مرسوم بنقاط مخترعة. */
    public static function strokes(): array
    {
        $wave = array_map(fn (int $i) => [40 + $i * 8, round(85 + 45 * sin($i / 2.4) * (1 - $i / 60), 1)], range(0, 40));

        return ['w' => 420, 'h' => 170, 'width' => 4, 'lines' => [$wave, [[70, 140], [200, 134], [360, 128]], [[380, 70]]]];
    }

    /** @return array<string, array<string, mixed>> */
    public static function signatures(string $locale): array
    {
        $arabic = $locale === 'ar';

        return [
            'company' => ['date' => $arabic ? '4 يناير 2027' : '4 January 2027', 'strokes' => self::strokes()],
            'client' => [
                'entity' => $arabic ? 'جهة تجريبية للخدمات' : 'Sample Services Organization',
                'name' => $arabic ? 'سالم المثال' : 'Salem Sample', 'title' => $arabic ? 'رئيس مجلس الإدارة' : 'Chairman of the Board',
                'date' => $arabic ? '3 يناير 2027' : '3 January 2027', 'strokes' => self::strokes(),
            ],
        ];
    }

    private static function part(string $kind, ?int $number, string $title, array $blocks): array
    {
        return ['key' => $kind.$number, 'kind' => $kind, 'number' => $number, 'title' => $title, 'blocks' => $blocks];
    }

    private static function annexes(array $text): array
    {
        $rows = $bands = [];

        for ($i = 1; $i <= 48; $i++) {
            if ($i % 12 === 1) {
                $bands[] = count($rows);
                $rows[] = ["{$text['phase']} ".(intdiv($i, 12) + 1), '12,000'];
            }

            $rows[] = [(string) $i, "{$text['item']} {$i}", str_repeat($text['about'].' ', $i % 5 + 1), number_format($i * 100)];
        }

        array_splice($rows, 5, 0, [['', '', '', '']]);
        $bands = array_map(fn (int $row) => $row > 4 ? $row + 1 : $row, $bands);
        $long = $text['unbroken'].str_repeat('very-long-path_', 14);

        return [
            self::part('annex', 1, $text['scope'], [
                ['type' => 'table', 'head' => $text['head'], 'rows' => $rows, 'bands' => $bands],
                ['type' => 'heading', 'text' => $text['heading']],
                ['type' => 'clause', 'number' => '1', 'text' => $long],
            ]),
            self::part('annex', 2, $text['schedule'], [
                ['type' => 'table', 'head' => $text['head'], 'widths' => [16, 34, null, 28], 'rows' => [['1', $text['item'], str_repeat($text['about'].' ', 70), '100'], ['2', $long, $text['about'], '']]],
            ]),
            self::part('annex', 3, $text['data'], [
                ['type' => 'table', 'head' => $text['pair'], 'widths' => [52], 'rows' => [[$text['item'], "{$text['about']}\n{$text['about']}"], [$text['item'], '']]],
                ['type' => 'text', 'text' => str_repeat($text['clauses'][2].' ', 12)],
            ]),
        ];
    }
}
