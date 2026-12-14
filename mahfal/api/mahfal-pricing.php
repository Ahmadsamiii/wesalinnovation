<?php
/* تسعير بنود محفل: قراءة pricing.json (المصدر الوحيد للأسعار) وحساب سطر البند وتكلفته الخارجية ونصوصه.
   كل المبالغ بالهللات (أعداد صحيحة). الأسعار نهائية، والإجمالي مجموع الأسعار المعروضة فقط.
   الكمية: عدد الرسائل أو البطاقات أو الأفراد أو الأشخاص، حسب نوع البند. الأيام مستقلة عنها. */
if (!defined('MAHFAL_API')) { http_response_code(404); exit; }

/* حدود الكمية لكل نوع بند: [الأدنى، الأعلى]. الخطوة والأدنى الخاص بالبند يأتيان من pricing.json */
const MAHFAL_QTY_LIMITS = ['msg' => [1000, 200000], 'sms' => [1000, 200000], 'pvc' => [1, 5000], 'lan' => [1, 5000], 'guest' => [1, 5000], 'person_day' => [1, 50]];
const MAHFAL_DAYS_LIMITS = [1, 14];
const MAHFAL_DAYS_KINDS = ['team_day', 'person_day'];

/** مواضع pricing.json المحتملة، ليعمل الملف سواء كان جذر الموقع public_html أو public_html/mahfal */
function mfPricingPaths(): array
{
    $root = rtrim((string)($_SERVER['DOCUMENT_ROOT'] ?? ''), '/');
    $paths = [__DIR__ . '/../assets/data/pricing.json', __DIR__ . '/../../mahfal/assets/data/pricing.json'];
    return $root === '' ? $paths : array_merge($paths, [$root . '/assets/data/pricing.json', $root . '/mahfal/assets/data/pricing.json']);
}

/**
 * تكاليف الجهات الخارجية: سرّية، لا تُحفظ في المستودع ولا في pricing.json العام. تأتي من ثابت
 * MAHFAL_EXTERNAL_COSTS في api/config.php على الخادم (مصفوفة fixed وper_1000_wms وper_1000_sms
 * وper_pvc_card وexternal_ratio، أو نص JSON بها). إن غاب الثابت تُعامَل التكلفة صفرًا فتكون الدفعة الأولى الحد الأدنى.
 */
function mfExternalCosts(): ?array
{
    if (!defined('MAHFAL_EXTERNAL_COSTS')) { return null; }
    $costs = MAHFAL_EXTERNAL_COSTS;
    if (is_string($costs)) { $costs = json_decode($costs, true); }
    return is_array($costs) && isset($costs['fixed'], $costs['external_ratio'], $costs['per_1000_wms'], $costs['per_1000_sms'], $costs['per_pvc_card']) ? $costs : null;
}

function mfPricing(): array
{
    static $pricing = null;
    if ($pricing !== null) { return $pricing; }
    foreach (mfPricingPaths() as $path) {
        $data = is_file($path) ? json_decode((string)file_get_contents($path), true) : null;
        if (is_array($data) && !empty($data['items']) && !empty($data['packages']) && isset($data['defaults'])) {
            unset($data['external_costs'], $data['payments']);
            return $pricing = $data;
        }
    }
    throw new RuntimeException('MAHFAL_PRICING_MISSING');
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

function mfIsQtyItem(string $id): bool
{
    return isset(MAHFAL_QTY_LIMITS[mfPricing()['items'][$id]['kind'] ?? '']);
}

function mfUsesDays(string $id): bool
{
    return in_array(mfPricing()['items'][$id]['kind'] ?? '', MAHFAL_DAYS_KINDS, true);
}

/** [الأدنى، الأعلى، الخطوة] لبند كمّي. الأدنى الخاص بالبند (min) يعلو الأدنى العام للنوع */
function mfQtyRule(string $id): array
{
    $item = mfPricing()['items'][$id];
    [$min, $max] = MAHFAL_QTY_LIMITS[$item['kind']];
    return [max($min, (int)($item['min'] ?? 0)), $max, (int)($item['step'] ?? 1)];
}

function mfDefaultQty(string $id): int
{
    if (!mfIsQtyItem($id)) { return 1; }
    $d = mfPricing()['defaults'];
    $value = match (mfPricing()['items'][$id]['kind']) {
        'msg' => $d['msgs'], 'sms' => $d['sms'], 'pvc' => $d['pvc'], 'lan' => $d['lan'], 'guest' => $d['guests'], default => $d['persons'],
    };
    return max((int)$value, mfQtyRule($id)[0]);
}

/** يكمل الكميات الناقصة بالافتراضي ويُسقط ما ليس كمّياً أو غير مختار، فيبقى المخزَّن مطابقاً لما يُسعَّر */
function mfNormalizeParams(array $itemIds, array $params): array
{
    $qty = [];
    foreach ($itemIds as $id) {
        if (!mfIsQtyItem($id)) { continue; }
        $given = $params['qty'][$id] ?? null;
        $qty[$id] = is_int($given) ? $given : mfDefaultQty($id);
    }
    $days = $params['days'] ?? null;
    return ['days' => is_int($days) ? $days : (int)mfPricing()['defaults']['days'], 'qty' => $qty];
}

function mfCents(float $riyal): int { return (int)round($riyal * 100); }

/** سعر السطر بالهللات: $qty الكمية الكمّية (رسائل أو بطاقات أو أفراد أو أشخاص) و$days أيام الفعالية */
function mfLineCents(string $id, int $qty, int $days): int
{
    $item = mfPricing()['items'][$id];
    $unit = mfCents($item['price']);
    return match ($item['kind']) {
        'msg', 'sms' => $unit * intdiv($qty, 1000),
        'pvc', 'lan', 'guest' => $unit * $qty,
        'team_day' => $unit * $days,
        'person_day' => $unit * $qty * $days,
        default => $unit,
    };
}

/** ما ندفعه لجهات خارجية لهذا السطر بالهللات. للبريد الداخلي وتقسيم الدفعات فقط */
function mfExternalCents(string $id, int $qty, int $lineCents): int
{
    $costs = mfExternalCosts();
    if ($costs === null) { return 0; }
    $kind = mfPricing()['items'][$id]['kind'];
    $value = match ($kind) {
        'msg' => $costs['per_1000_wms'] * 100 * intdiv($qty, 1000),
        'sms' => $costs['per_1000_sms'] * 100 * intdiv($qty, 1000),
        'pvc' => $costs['per_pvc_card'] * 100 * $qty,
        default => isset($costs['external_ratio'][$id]) ? $lineCents * $costs['external_ratio'][$id] : mfCents($costs['fixed'][$id] ?? 0),
    };
    return (int)round($value);
}

function mfMoneyText(int $cents): string
{
    return number_format($cents / 100, $cents % 100 === 0 ? 0 : 2, '.', ',');
}

/** كل مبلغ يخرج من الواجهة: عدد صحيح للريال التام وإلا عشري بمنزلتين */
function mfMoney(int $cents): int|float
{
    return $cents % 100 === 0 ? intdiv($cents, 100) : $cents / 100;
}

/** صيغة العدد والمعدود: مفرد ومثنى وقلة (3 إلى 10) وكثرة بالعربية، ومفرد وجمع بالإنجليزية */
function mfPlural(string $base, int $n, string $lang): string
{
    $form = match (true) {
        $n === 1 => 'one',
        $lang === 'ar' && $n === 2 => 'two',
        $lang === 'ar' && $n >= 3 && $n <= 10 => 'few',
        default => 'many',
    };
    return mfText($base . '.' . $form, ['n' => number_format($n)], $lang);
}

/** [نص الكمية، نص السعر الأحادي] للبند بلغة محددة */
function mfLineTexts(string $id, int $qty, int $days, string $lang): array
{
    $item = mfPricing()['items'][$id];
    $unit = mfText('unit.priced', ['price' => mfMoneyText(mfCents($item['price'])), 'unit' => $item['unit_' . $lang] ?? ''], $lang);
    $qtyText = match ($item['kind']) {
        'msg', 'sms' => mfPlural('qty.messages', $qty, $lang),
        'pvc' => mfPlural('qty.cards', $qty, $lang),
        'lan' => mfPlural('qty.lanyards', $qty, $lang),
        'guest' => mfPlural('qty.guests', $qty, $lang),
        'team_day' => mfPlural('qty.days', $days, $lang),
        'person_day' => mfText('qty.persons_days', ['persons' => mfPlural($id === 'org' ? 'qty.organizers' : 'qty.persons', $qty, $lang), 'days' => mfPlural('qty.days', $days, $lang)], $lang),
        default => '1',
    };
    return [$qtyText, $item['kind'] === 'fix' ? mfText('unit.fixed', [], $lang) : $unit];
}

/** سطر عرض السعر المخزَّن بالعربية والإنجليزية معًا، فلا يتغير بتغير الأسعار لاحقًا */
function mfBuildLine(string $id, int $qty, int $days, bool $extra): array
{
    $item = mfPricing()['items'][$id];
    $ar = mfLineTexts($id, $qty, $days, 'ar');
    $en = mfLineTexts($id, $qty, $days, 'en');
    $cents = mfLineCents($id, $qty, $days);
    return [
        'id' => $id, 'kind' => $item['kind'], 'extra' => $extra,
        'name' => ['ar' => $item['ar'], 'en' => $item['en']],
        'qty_text' => ['ar' => $ar[0], 'en' => $en[0]],
        'unit_text' => ['ar' => $ar[1], 'en' => $en[1]],
        'cents' => $cents, 'external_cents' => mfExternalCents($id, $qty, $cents),
        'price' => mfMoney($cents),
    ];
}
