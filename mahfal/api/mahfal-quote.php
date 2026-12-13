<?php
/* محرّك عرض السعر: تركيب الأسطر والباقة والإضافات وتقسيم الدفعات. دوال نقية بلا قاعدة بيانات.
   الحساب كله بالهللات (أعداد صحيحة) حتى يتطابق مجموع الدفعات مع الإجمالي بلا كسور عائمة.
   الإجمالي هو مجموع الأسعار المعروضة فقط. الخادم يعيد الحساب دائمًا ولا يثق بأرقام العميل. */
if (!defined('MAHFAL_API')) { http_response_code(404); exit; }

const MAHFAL_MIN_FIRST_PCT = 50;
const MAHFAL_FIRST_MARGIN  = 10;
const MAHFAL_PCT_STEP      = 5;

/** بنود الإضافات فوق الباقة: كل ما اختير عدا البنود الثابتة التي تضمها الباقة أصلًا */
function mfExtraIds(string $pack, array $itemIds): array
{
    $ids = mfNormalizeItems($itemIds) ?? [];
    $included = mfPricing()['packages'][$pack]['items'] ?? [];
    return array_values(array_diff($ids, $included));
}

/** مواصفات الأسطر [المعرّف، الكمية، الأيام، إضافة؟] بترتيب العرض: بنود الباقة ثم كمياتها ثم الإضافات */
function mfQuoteSpecs(string $pack, array $itemIds, array $params): array
{
    $package = mfPricing()['packages'][$pack] ?? null;
    $extras = $package ? mfExtraIds($pack, $itemIds) : (mfNormalizeItems($itemIds) ?? []);
    $p = mfNormalizeParams($extras, $params);
    $specs = [];
    foreach ($package['items'] ?? [] as $id) { $specs[] = [$id, 1, $p['days'], false]; }
    foreach ($package['qty'] ?? [] as $id => $qty) { $specs[] = [$id, (int)$qty, $p['days'], false]; }
    foreach ($extras as $id) { $specs[] = [$id, $p['qty'][$id] ?? 1, $p['days'], $package !== null]; }
    return $specs;
}

/** الدفعة الأولى: الأكبر من 50% ومن (التكلفة الخارجية ÷ الإجمالي + 10%) مقرّبةً لأعلى إلى مضاعف 5، بسقف 100% */
function mfFirstPercent(int $externalCents, int $totalCents): int
{
    $needed = round($externalCents / $totalCents * 100 + MAHFAL_FIRST_MARGIN, 6);
    $stepped = (int)(ceil($needed / MAHFAL_PCT_STEP) * MAHFAL_PCT_STEP);
    return min(100, max(MAHFAL_MIN_FIRST_PCT, $stepped));
}

/** دفعتان تساويان الإجمالي بالهللة بالضبط، أو دفعة واحدة إن بلغت الأولى 100% */
function mfPaymentPlan(int $totalCents, int $externalCents): array
{
    $pct = mfFirstPercent($externalCents, $totalCents);
    if ($pct >= 100) {
        return [['label_key' => 'single', 'percent' => 100, 'amount' => mfMoney($totalCents), 'due_key' => 'on_approval']];
    }
    $first = (int)round($totalCents * $pct / 100);
    return [
        ['label_key' => 'first', 'percent' => $pct, 'amount' => mfMoney($first), 'due_key' => 'on_approval'],
        ['label_key' => 'second', 'percent' => 100 - $pct, 'amount' => mfMoney($totalCents - $first), 'due_key' => 'seven_days_before'],
    ];
}

function mfPackageSummary(string $key, int $priceCents, int $listCents): array
{
    $saving = max(0, $listCents - $priceCents);
    return [
        'key' => $key, 'price' => mfMoney($priceCents), 'list_total' => mfMoney($listCents), 'saving' => mfMoney($saving),
        'saving_pct' => $listCents > 0 ? round($saving / $listCents * 100, 1) : 0,
    ];
}

/** يحذف حقول الحساب الداخلية من السطر قبل تخزينه */
function mfStoredLine(array $line): array
{
    unset($line['cents'], $line['external_cents']);
    return $line;
}

/** يحسب العرض بلا رقم وتواريخ. null إن لم يوجد بند يُسعَّر أو كان المجموع صفرًا */
function mfComputeQuote(string $pack, array $itemIds, array $params): ?array
{
    $specs = mfQuoteSpecs($pack, $itemIds, $params);
    if (!$specs) { return null; }
    $lines = array_map(fn($s) => mfBuildLine($s[0], $s[1], $s[2], $s[3]), $specs);
    $package = mfPricing()['packages'][$pack] ?? null;
    $extraCents = array_sum(array_map(fn($l) => $l['extra'] ? $l['cents'] : 0, $lines));
    $listCents = array_sum(array_map(fn($l) => $l['extra'] ? 0 : $l['cents'], $lines));
    $packageCents = $package ? mfCents($package['price']) : 0;
    $totalCents = $package ? $packageCents + $extraCents : $listCents + $extraCents;
    if ($totalCents <= 0) { return null; }

    $externalCents = array_sum(array_column($lines, 'external_cents'));
    $payments = mfPaymentPlan($totalCents, $externalCents);
    return [
        'lines' => array_map('mfStoredLine', $lines),
        'package' => $package ? mfPackageSummary($pack, $packageCents, $listCents) : null,
        'total' => mfMoney($totalCents),
        'currency' => 'SAR',
        'payments' => $payments,
        'first_payment_covers_external' => mfCents($payments[0]['amount']) >= $externalCents,
        'external_cost_estimate' => mfMoney($externalCents),
    ];
}

/** يضيف رقم العرض وتواريخه. الرقم مبني على الرقم المرجعي ويلحقه R2 وما بعده عند إعادة التسعير */
function mfIssueQuote(array $calc, string $ref, int $revision): array
{
    $now = new DateTimeImmutable('now', new DateTimeZone('Asia/Riyadh'));
    $number = 'MF-Q-' . substr($ref, 3) . ($revision > 1 ? '-R' . $revision : '');
    return ['number' => $number, 'revision' => $revision, 'issued_at' => $now->format('Y-m-d'),
            'valid_until' => $now->modify('+' . MAHFAL_QUOTE_DAYS . ' days')->format('Y-m-d')] + $calc;
}

/** العرض كما يراه العميل بلغة محددة. قائمة بيضاء: تكلفة الجهات الخارجية وأي حقل قديم لا يخرجان أبدًا */
function mfQuoteView(array $quote, string $lang): array
{
    $lines = array_map(fn($l) => [
        'id' => $l['id'], 'name' => $l['name'][$lang], 'kind' => $l['kind'], 'extra' => (bool)($l['extra'] ?? false),
        'qty_text' => $l['qty_text'][$lang], 'unit_text' => $l['unit_text'][$lang], 'price' => $l['price'],
    ], $quote['lines'] ?? []);
    $payments = array_map(fn($p) => $p + [
        'label' => mfText('pay.' . $p['label_key'], [], $lang), 'due' => mfText('due.' . $p['due_key'], [], $lang),
    ], $quote['payments'] ?? []);
    return [
        'number' => $quote['number'] ?? null, 'revision' => $quote['revision'] ?? 1,
        'issued_at' => $quote['issued_at'] ?? null, 'valid_until' => $quote['valid_until'] ?? null,
        'lines' => $lines, 'package' => $quote['package'] ?? null, 'total' => $quote['total'] ?? 0,
        'currency' => 'SAR', 'payments' => $payments,
        'first_payment_covers_external' => (bool)($quote['first_payment_covers_external'] ?? false),
    ];
}

/** بصمة المدخلات المؤثرة في السعر، لمعرفة هل يلزم إعادة التسعير بعد التعديل */
function mfPricingSignature(string $pack, array $itemIds, array $params): string
{
    $extras = isset(mfPricing()['packages'][$pack]) ? mfExtraIds($pack, $itemIds) : (mfNormalizeItems($itemIds) ?? []);
    $p = mfNormalizeParams($extras, $params);
    $usesDays = (bool)array_filter($extras, 'mfUsesDays');
    return sha1($pack . '|' . implode(',', $extras) . '|' . mfJsonEncode($p['qty']) . '|' . ($usesDays ? $p['days'] : ''));
}

/** هل يُسعَّر هذا الاختيار آليًا؟ الطلب المخصص بلا بنود يبقى بلا عرض حتى يعدّه الفريق */
function mfIsPriced(string $pack, array $itemIds): bool
{
    return isset(mfPricing()['packages'][$pack]) || ($pack === 'custom' && $itemIds !== []);
}
