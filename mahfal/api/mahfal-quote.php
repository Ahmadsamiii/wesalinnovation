<?php
/* محرّك عرض السعر: تسعير البنود والباقات والضريبة وتقسيم الدفعات. دوال نقية بلا قاعدة بيانات.
   الحساب كله بالهللات (أعداد صحيحة) حتى يتطابق مجموع الدفعات مع الإجمالي بلا كسور عائمة.
   الأسعار بالريال شاملة ضريبة القيمة المضافة. الخادم يعيد الحساب دائماً ولا يثق بأرقام العميل. */
if (!defined('MAHFAL_API')) { http_response_code(404); exit; }

const MAHFAL_PARAM_LIMITS   = ['days' => [1, 10], 'msgs' => [0, 500000], 'paper' => [0, 20000], 'pvc' => [500, 20000]];
const MAHFAL_PARAM_OF_KIND  = ['day' => ['days'], 'msg' => ['msgs'], 'paper' => ['days', 'paper'], 'pvc' => ['pvc']];
const MAHFAL_VAT_DIVISOR    = 1.15;
const MAHFAL_MIN_FIRST_PCT  = 50;
const MAHFAL_FIRST_MARGIN   = 10;
const MAHFAL_PCT_STEP       = 5;

function mfPricing(): array
{
    static $pricing = null;
    if ($pricing === null) {
        $pricing = json_decode((string)file_get_contents(__DIR__ . '/../assets/data/pricing.json'), true);
        if (!is_array($pricing) || empty($pricing['items'])) { throw new RuntimeException('MAHFAL_PRICING_MISSING'); }
    }
    return $pricing;
}

/** يعيد البنود المرتبة بترتيب pricing.json ويحذف المكرر. null إن وُجد معرّف غير معروف */
function mfNormalizeItems(array $ids): ?array
{
    $known = mfPricing()['items'];
    $want = [];
    foreach ($ids as $id) {
        if (!is_string($id) || !isset($known[$id])) { return null; }
        $want[$id] = true;
    }
    return array_values(array_filter(array_keys($known), fn($k) => isset($want[$k])));
}

/** المعاملات المؤثرة فقط تبقى بقيمها، وغيرها يعود للافتراضي فلا يُعاد التسعير بلا داع */
function mfEffectiveParams(array $itemIds, array $params): array
{
    $pricing = mfPricing();
    $eff = $pricing['defaults'];
    foreach ($itemIds as $id) {
        foreach (MAHFAL_PARAM_OF_KIND[$pricing['items'][$id]['kind']] ?? [] as $p) {
            if (isset($params[$p])) { $eff[$p] = (int)$params[$p]; }
        }
    }
    return $eff;
}

function mfLineCents(array $item, array $p): int
{
    $rates = mfPricing()['rates'];
    $value = match ($item['kind']) {
        'fix'   => $item['price'],
        'day'   => $item['price_per_day'] * $p['days'],
        'msg'   => $p['msgs'] / 1000 * $rates['msgs_per_1000'],
        'paper' => $rates['paper_per_day'] * $p['days'] + $rates['paper_each'] * $p['paper'],
        'pvc'   => max($rates['pvc_min'], $p['pvc']) * $rates['pvc_each'],
        default => 0,
    };
    return (int)round($value * 100);
}

/** ما ندفعه لجهات خارجية لهذا البند بالريال بلا ضريبة. للبريد الداخلي وتقسيم الدفعات فقط */
function mfExternalCost(string $id, array $item, array $p): float
{
    $costs = mfPricing()['external_costs'];
    $perDay = $costs['per_day'][$id] ?? 0;
    return (float)match ($item['kind']) {
        'fix'   => $costs['fixed'][$id] ?? 0,
        'day'   => $perDay * $p['days'],
        'msg'   => $p['msgs'] / 1000 * $costs['per_1000_msgs'],
        'paper' => $perDay * $p['days'] + $p['paper'] * $costs['per_paper_badge'],
        'pvc'   => max(mfPricing()['rates']['pvc_min'], $p['pvc']) * $costs['per_pvc_card'],
        default => 0,
    };
}

function mfMoneyText(float $v): string
{
    return number_format($v, fmod($v, 1.0) == 0.0 ? 0 : 2, '.', ',');
}

function mfDaysText(int $days, string $lang): string
{
    $key = $days === 1 ? 'days.one' : ($days === 2 ? 'days.two' : 'days.many');
    return mfText($key, ['n' => $days], $lang);
}

/** نص الكمية والسعر الأحادي للبند بكل لغة، يُخزَّن مع العرض فلا يتغير بتغير الأسعار لاحقاً */
function mfLineTexts(array $item, array $p, string $lang): array
{
    $rates = mfPricing()['rates'];
    return match ($item['kind']) {
        'day'   => [mfDaysText($p['days'], $lang),
                    mfText('unit.per_day', ['price' => mfMoneyText($item['price_per_day'])], $lang)],
        'msg'   => [mfText('qty.msgs', ['n' => number_format($p['msgs'])], $lang),
                    mfText('unit.per_1000', ['price' => mfMoneyText($rates['msgs_per_1000'])], $lang)],
        'paper' => [mfText('qty.paper', ['n' => number_format($p['paper']), 'days' => mfDaysText($p['days'], $lang)], $lang),
                    mfText('unit.paper', ['day' => mfMoneyText($rates['paper_per_day']), 'each' => mfMoneyText($rates['paper_each'])], $lang)],
        'pvc'   => [mfText('qty.pvc', ['n' => number_format(max($rates['pvc_min'], $p['pvc']))], $lang),
                    mfText('unit.pvc', ['price' => mfMoneyText($rates['pvc_each'])], $lang)],
        default => ['1', mfText('unit.fixed', [], $lang)],
    };
}

function mfBuildLine(string $id, array $p): array
{
    $item = mfPricing()['items'][$id];
    $ar = mfLineTexts($item, $p, 'ar');
    $en = mfLineTexts($item, $p, 'en');
    return [
        'id' => $id, 'kind' => $item['kind'],
        'name' => ['ar' => $item['ar'], 'en' => $item['en']],
        'qty_text' => ['ar' => $ar[0], 'en' => $en[0]],
        'unit_text' => ['ar' => $ar[1], 'en' => $en[1]],
        'price' => mfLineCents($item, $p) / 100,
    ];
}

/** الدفعة الأولى: الأكبر من 50% ومن (تكلفة الجهات الخارجية + 10%) مقرّبةً لأعلى إلى مضاعف 5، بسقف 100% */
function mfFirstPercent(float $external, int $totalCents): int
{
    $needed = round($external * 100 / $totalCents * 100 + MAHFAL_FIRST_MARGIN, 6);
    $stepped = (int)(ceil($needed / MAHFAL_PCT_STEP) * MAHFAL_PCT_STEP);
    return min(100, max(MAHFAL_MIN_FIRST_PCT, $stepped));
}

/** دفعتان تساويان الإجمالي بالهللة بالضبط، أو دفعة واحدة إن بلغت الأولى 100% */
function mfPaymentPlan(int $totalCents, float $external): array
{
    $pct = mfFirstPercent($external, $totalCents);
    if ($pct >= 100) {
        return [['label_key' => 'single', 'percent' => 100, 'amount' => $totalCents / 100, 'due_key' => 'on_approval']];
    }
    $first = (int)round($totalCents * $pct / 100);
    return [
        ['label_key' => 'first', 'percent' => $pct, 'amount' => $first / 100, 'due_key' => 'on_approval'],
        ['label_key' => 'second', 'percent' => 100 - $pct, 'amount' => ($totalCents - $first) / 100, 'due_key' => 'seven_days_before'],
    ];
}

/** يحسب العرض بلا رقم وتواريخ. null إن لم يوجد بند يُسعَّر أو كان المجموع صفراً */
function mfComputeQuote(string $pack, array $itemIds, array $params): ?array
{
    $pricing = mfPricing();
    $package = $pricing['packages'][$pack] ?? null;
    $ids = $package ? $package['items'] : $itemIds;
    $p = $package ? $pricing['defaults'] : mfEffectiveParams($ids, $params);
    if (!$ids) { return null; }

    $lines = array_map(fn($id) => mfBuildLine($id, $p), $ids);
    $listCents = (int)round(array_sum(array_column($lines, 'price')) * 100);
    $totalCents = $package ? (int)round($package['price'] * 100) : $listCents;
    if ($totalCents <= 0) { return null; }

    $external = 0.0;
    foreach ($ids as $id) { $external += mfExternalCost($id, $pricing['items'][$id], $p); }
    $payments = mfPaymentPlan($totalCents, $external);
    $subCents = (int)round($totalCents / MAHFAL_VAT_DIVISOR);

    return [
        'lines' => $lines,
        'package' => $package ? mfPackageSummary($pack, $totalCents, $listCents) : null,
        'subtotal_ex_vat' => $subCents / 100,
        'vat' => ($totalCents - $subCents) / 100,
        'total' => $totalCents / 100,
        'currency' => 'SAR',
        'payments' => $payments,
        'first_payment_covers_external' => $payments[0]['amount'] >= round($external, 2),
        'external_cost_estimate' => round($external, 2),
    ];
}

function mfPackageSummary(string $key, int $totalCents, int $listCents): array
{
    $saving = max(0, $listCents - $totalCents);
    return [
        'key' => $key, 'price' => $totalCents / 100, 'list_total' => $listCents / 100, 'saving' => $saving / 100,
        'saving_pct' => $listCents > 0 ? round($saving / $listCents * 100, 1) : 0,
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

/** العرض كما يراه العميل بلغة محددة. تكلفة الجهات الخارجية لا تخرج من هنا أبداً */
function mfQuoteView(array $quote, string $lang): array
{
    unset($quote['external_cost_estimate']);
    $quote['lines'] = array_map(fn($l) => [
        'id' => $l['id'], 'name' => $l['name'][$lang], 'kind' => $l['kind'],
        'qty_text' => $l['qty_text'][$lang], 'unit_text' => $l['unit_text'][$lang], 'price' => $l['price'],
    ], $quote['lines'] ?? []);
    $quote['payments'] = array_map(fn($p) => $p + [
        'label' => mfText('pay.' . $p['label_key'], [], $lang), 'due' => mfText('due.' . $p['due_key'], [], $lang),
    ], $quote['payments'] ?? []);
    return $quote;
}

/** بصمة المدخلات المؤثرة في السعر، لمعرفة هل يلزم إعادة التسعير بعد التعديل */
function mfPricingSignature(string $pack, array $itemIds, array $params): string
{
    $ids = isset(mfPricing()['packages'][$pack]) ? [] : $itemIds;
    return sha1($pack . '|' . implode(',', $ids) . '|' . mfJsonEncode(mfEffectiveParams($ids, $params)));
}

/** هل يُسعَّر هذا الاختيار آلياً؟ الطلب المخصص بلا بنود يبقى بلا عرض حتى يعدّه الفريق */
function mfIsPriced(string $pack, array $itemIds): bool
{
    return isset(mfPricing()['packages'][$pack]) || ($pack === 'custom' && $itemIds !== []);
}
