<?php
/* ==========================================================================
 *  وصال: فحص محرّك عروض أسعار محفل (mahfal/api/mahfal-pricing.php و mahfal-quote.php و mahfal-order.php)
 *
 *  الاستخدام:
 *      php tools/check-mahfal-quote.php
 *
 *  يتحقق من قواعد المال التي لا يجوز أن تنكسر:
 *    - المحرّك يقرأ mahfal/assets/data/pricing.json وأرقام الباقات تطابقه
 *    - مجموع الدفعات يساوي الإجمالي بالهللة، والأولى 50% فأكثر
 *    - الإجمالي هو مجموع الأسعار المعروضة فقط، بلا أي حقل أو نص ضريبي
 *    - حدود الكميات والأيام وأدنى الضيافة، والإضافات فوق الباقات
 *    - تكلفة الجهات الخارجية لا تظهر في عرض العميل
 *    - النسخة الثابتة في الصفحة الرئيسية تطابق القالب، وأرقام نسخ الملفات المشتركة صحيحة
 *  لا يحتاج قاعدة بيانات ولا إعدادات.
 * ========================================================================== */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("هذا السكربت يُشغَّل من الطرفية فقط.\n");
}

define('MAHFAL_API', 1);
/* تكاليف الجهات الخارجية الحقيقية سرّية وتأتي من config.php على الخادم. الفحص يستعمل أرقامًا تجريبية للتحقق من المنطق فقط. */
define('MAHFAL_EXTERNAL_COSTS', ['fixed' => ['site' => 100, 'tix' => 10, 'expo' => 50, 'eml' => 70, 'awd' => 40, 'str' => 150], 'per_1000_wms' => 240.0, 'per_1000_sms' => 50.0, 'per_pvc_card' => 5.0, 'external_ratio' => ['org' => 0.5, 'rcp' => 0.5, 'hos' => 0.6, 'hov' => 0.6, 'mel' => 0.6, 'mev' => 0.6]]);
$dir = __DIR__ . '/../mahfal/api';
foreach (['strings', 'core', 'pricing', 'quote', 'input', 'order', 'mail'] as $lib) { require_once "$dir/mahfal-$lib.php"; }

$failures = 0;
function expect(string $name, bool $ok, string $detail = ''): void
{
    global $failures;
    if ($ok) { return; }
    $failures++;
    echo "  ✗ $name $detail\n";
}

/** مبلغ بالهللات من ريال عشري */
function cents($v): int { return (int)round($v * 100); }

/** رمز الخطأ الذي يرفض به mfParseOrder هذا الإدخال، أو null إن قُبل */
function rejection(array $in): ?string
{
    try { mfParseOrder($in + ['pack' => 'custom']); return null; }
    catch (MfOrderError $e) { return $e->errCode . '@' . $e->field; }
}

/** السعر المتوقع لسطر من pricing.json مباشرة، بصيغة مستقلة عن المحرّك */
function expectedLine(string $id, int $qty, int $days): int
{
    $it = mfPricing()['items'][$id];
    $p = (int)round($it['price'] * 100);
    return match ($it['kind']) {
        'fix' => $p, 'msg', 'sms' => $p * ($qty / 1000), 'pvc', 'lan', 'guest' => $p * $qty,
        'team_day' => $p * $days, 'person_day' => $p * $qty * $days,
    };
}

function expectedExternal(string $id, int $qty, int $line): int
{
    $c = mfExternalCosts();
    $kind = mfPricing()['items'][$id]['kind'];
    if ($kind === 'msg') { return (int)round($c['per_1000_wms'] * 100 * $qty / 1000); }
    if ($kind === 'sms') { return (int)round($c['per_1000_sms'] * 100 * $qty / 1000); }
    if ($kind === 'pvc') { return (int)round($c['per_pvc_card'] * 100 * $qty); }
    return (int)round(isset($c['external_ratio'][$id]) ? $line * $c['external_ratio'][$id] : ($c['fixed'][$id] ?? 0) * 100);
}

function checkQuote(string $label, ?array $q): void
{
    expect($label . ' وجود العرض', $q !== null);
    if (!$q) { return; }
    $total = cents($q['total']);
    $sumPay = array_sum(array_map(fn($p) => cents($p['amount']), $q['payments']));
    expect($label . ' مجموع الدفعات', $sumPay === $total, "($sumPay مقابل $total)");
    $extra = array_sum(array_map(fn($l) => $l['extra'] ? cents($l['price']) : 0, $q['lines']));
    $base = array_sum(array_map(fn($l) => $l['extra'] ? 0 : cents($l['price']), $q['lines']));
    expect($label . ' مجموع الأسطر', $q['package'] ? $base === cents($q['package']['list_total']) && cents($q['package']['price']) + $extra === $total : $base + $extra === $total);
    expect($label . ' الأولى 50% فأكثر', $q['payments'][0]['percent'] >= MAHFAL_MIN_FIRST_PCT);
    expect($label . ' نسب الدفعات 100', array_sum(array_column($q['payments'], 'percent')) === 100);
    expect($label . ' تغطية التكلفة', cents($q['external_cost_estimate']) >= $total || $q['first_payment_covers_external']);
    expect($label . ' الدفعة الأولى عند الاعتماد', $q['payments'][0]['due_key'] === 'on_approval');
    $view = mfQuoteView(['number' => 'x'] + $q, 'en');
    expect($label . ' إخفاء التكلفة الخارجية', !array_key_exists('external_cost_estimate', $view) && !str_contains(json_encode($view), 'external_cost'));
    $keys = ['number', 'revision', 'issued_at', 'valid_until', 'lines', 'package', 'total', 'currency', 'payments', 'first_payment_covers_external'];
    expect($label . ' مفاتيح العرض', array_keys($view) === $keys, implode(',', array_keys($view)));
}

function checkPricingFile(): void
{
    $p = mfPricing();
    expect('لا حقول ضريبة في JSON', !isset($p['vat_rate']) && !isset($p['note_ar']));
    foreach (['basic' => 14950, 'adv' => 27900, 'full' => 58500] as $key => $price) {
        $pk = $p['packages'][$key];
        $q = mfComputeQuote($key, [], []);
        checkQuote("باقة $key", $q);
        expect("سعر باقة $key في JSON", $pk['price'] === $price);
        expect("إجمالي باقة $key", $q && cents($q['total']) === $price * 100);
        expect("قائمة باقة $key تطابق JSON", $q && $q['package']['list_total'] === $pk['list_total']);
        expect("وفر باقة $key يطابق JSON", $q && $q['package']['saving'] === $pk['saving'] && $q['package']['saving_pct'] === (float)$pk['saving_pct']);
        foreach ($pk['items'] as $id) { expect("بند باقة $key معروف: $id", isset($p['items'][$id]) && $p['items'][$id]['kind'] === 'fix'); }
        foreach ($pk['qty'] as $id => $n) { expect("كمية باقة $key صالحة: $id", mfIsQtyItem($id) && $n >= mfQtyRule($id)[0] && $n <= mfQtyRule($id)[1]); }
    }
    foreach ($p['items'] as $id => $it) {
        expect("بند $id: الاسمان", ($it['ar'] ?? '') !== '' && ($it['en'] ?? '') !== '');
        expect("بند $id: النوع معروف", in_array($it['kind'], ['fix', 'msg', 'sms', 'pvc', 'lan', 'team_day', 'person_day', 'guest'], true));
        expect("بند $id: الوحدة", $it['kind'] === 'fix' || (($it['unit_ar'] ?? '') !== '' && ($it['unit_en'] ?? '') !== ''));
        expect("بند $id: لا حرف عربي في الإنجليزية", !preg_match('/\p{Arabic}/u', $it['en'] . ($it['unit_en'] ?? '')));
    }
    expect('pricing.json العام لا يحمل تكاليف الجهات الخارجية', !array_key_exists('external_costs', json_decode((string)file_get_contents(__DIR__ . '/../mahfal/assets/data/pricing.json'), true)) && !array_key_exists('payments', json_decode((string)file_get_contents(__DIR__ . '/../mahfal/assets/data/pricing.json'), true)));
    $ec = mfExternalCosts();
    foreach (array_keys($ec['fixed']) + array_keys($ec['external_ratio']) as $id) {
        expect("تكلفة خارجية لبند معروف: $id", isset($p['items'][$id]));
    }
    foreach (['msgs' => 'wms', 'sms' => 'sms', 'pvc' => 'pvc', 'lan' => 'lan', 'guests' => 'hos', 'persons' => 'rcp'] as $d => $id) {
        $n = mfDefaultQty($id);
        expect("الافتراضي $d ضمن الحدود", $n === max((int)$p['defaults'][$d], mfQtyRule($id)[0]) && $n <= mfQtyRule($id)[1]);
    }
}

function checkKnownLines(): void
{
    $cases = [['wms', 10000, 2, 3000], ['sms', 10000, 2, 1300], ['pvc', 500, 2, 7500], ['lan', 500, 2, 6000], ['mev', 50, 1, 15000], ['org', 4, 2, 3200],
              ['rcp', 4, 2, 3600], ['hos', 200, 2, 32000], ['hov', 10, 2, 2000], ['mel', 200, 2, 50000], ['mev', 10, 1, 3000], ['site', 1, 2, 3250]];
    foreach ($cases as [$id, $qty, $days, $riyal]) {
        expect("سطر $id", mfLineCents($id, $qty, $days) === $riyal * 100, '(' . mfLineCents($id, $qty, $days) . ')');
    }
    $q = mfComputeQuote('custom', ['wms'], ['qty' => ['wms' => 100000]]);
    checkQuote('مئة ألف رسالة', $q);
    expect('مئة ألف رسالة: الإجمالي', $q && cents($q['total']) === 3000000);
    expect('مئة ألف رسالة: التكلفة', $q && cents($q['external_cost_estimate']) === 2400000);
    expect('مئة ألف رسالة: النسبة', $q && $q['payments'][0]['percent'] === 90);
    $q = mfComputeQuote('custom', ['org', 'rcp'], ['days' => 3, 'qty' => ['rcp' => 6]]);
    expect('فريق وأيام: الإجمالي', $q && cents($q['total']) === (1600 * 3 + 450 * 6 * 3) * 100);
    expect('بند الأيام فقط يتأثر بالأيام', cents(mfComputeQuote('custom', ['site'], ['days' => 9])['total']) === 325000);
}

function checkPackageExtras(): void
{
    $q = mfComputeQuote('basic', ['api', 'site', 'wms'], ['qty' => ['wms' => 5000]]);
    checkQuote('باقة وإضافات', $q);
    expect('إجمالي الباقة والإضافات', $q && cents($q['total']) === (14950 + 9400 + 1500) * 100);
    $extra = $q ? array_values(array_filter($q['lines'], fn($l) => $l['extra'])) : [];
    expect('الإضافات سطران منفصلان', count($extra) === 2 && array_column($extra, 'id') === ['api', 'wms']);
    expect('الوفر من قائمة الباقة وحدها', $q && $q['package']['price'] === 14950 && $q['package']['list_total'] === 16950 && $q['package']['saving'] === 2000);
    expect('البند الثابت المضمّن لا يتكرر', $q && count(array_filter($q['lines'], fn($l) => $l['id'] === 'site')) === 1);
    $q = mfComputeQuote('adv', ['pvc'], ['qty' => ['pvc' => 100]]);
    expect('كمية إضافية فوق كمية الباقة', $q && cents($q['total']) === (27900 + 1500) * 100 && count(array_filter($q['lines'], fn($l) => $l['id'] === 'pvc')) === 2);
    $q = mfComputeQuote('full', [], []);
    expect('الباقة الشاملة تحمل كمياتها من JSON', $q && cents($q['total']) === 5850000);
}

function checkValidation(): void
{
    $ok = [['items' => ['hos'], 'qty' => ['hos' => 200]], ['items' => ['hov'], 'qty' => ['hov' => 100]], ['items' => ['wms'], 'qty' => ['wms' => 200000]],
           ['items' => ['wms'], 'qty' => ['wms' => '5000']], ['items' => ['rcp'], 'qty' => ['rcp' => 50], 'days' => 14], ['items' => ['pvc'], 'qty' => ['pvc' => 5000]], ['items' => ['lan'], 'qty' => ['lan' => 5000]], ['items' => ['mev'], 'qty' => ['mev' => 50]],
           ['items' => ['org'], 'days' => '٣'], ['items' => '["site","tix"]']];
    foreach ($ok as $i => $in) { expect("مقبول رقم $i", rejection($in) === null, (string)rejection($in)); }
    $bad = [
        'qty_guests@qty.hos' => [['items' => ['hos'], 'qty' => ['hos' => 199]], ['items' => ['hos'], 'qty' => ['hos' => 0]]],
        'qty_guests@qty.mel' => [['items' => ['mel'], 'qty' => ['mel' => 100]]],
        'qty_guests@qty.hov' => [['items' => ['hov'], 'qty' => ['hov' => 0]], ['items' => ['hov'], 'qty' => ['hov' => 99]], ['items' => ['hov'], 'qty' => ['hov' => 5001]]],
        'qty_msgs@qty.wms' => [['items' => ['wms'], 'qty' => ['wms' => 500]], ['items' => ['wms'], 'qty' => ['wms' => 1500]], ['items' => ['wms'], 'qty' => ['wms' => 201000]], ['items' => ['wms'], 'qty' => ['wms' => 'x']]],
        'qty_pvc@qty.pvc' => [['items' => ['pvc'], 'qty' => ['pvc' => 0]], ['items' => ['pvc'], 'qty' => ['pvc' => 5001]], ['items' => ['pvc'], 'qty' => ['pvc' => 1.5]]],
        'qty_lan@qty.lan' => [['items' => ['lan'], 'qty' => ['lan' => 0]], ['items' => ['lan'], 'qty' => ['lan' => 5001]]],
        'qty_guests@qty.mev' => [['items' => ['mev'], 'qty' => ['mev' => 49]]],
        'qty_persons@qty.rcp' => [['items' => ['rcp'], 'qty' => ['rcp' => 0]], ['items' => ['rcp'], 'qty' => ['rcp' => 51]]],
        'qty_persons@qty.org' => [['items' => ['org'], 'qty' => ['org' => 3]], ['items' => ['org'], 'qty' => ['org' => 0]], ['items' => ['org'], 'qty' => ['org' => 51]]],
        'days@days' => [['items' => ['org'], 'days' => 0], ['items' => ['org'], 'days' => 15], ['items' => ['org'], 'days' => 'a']],
        'items@items' => [['items' => ['nope']], ['items' => ['site', 5]]],
        'qty@qty.nope' => [['items' => ['site'], 'qty' => ['nope' => 1]]], 'qty@qty.site' => [['items' => ['site'], 'qty' => ['site' => 1]]],
        'qty@qty' => [['items' => ['wms'], 'qty' => [1000, 2000]]],
        'pack@pack' => [['pack' => 'gold', 'items' => ['site']]],
    ];
    foreach ($bad as $expected => $cases) {
        foreach ($cases as $i => $in) { expect("مرفوض $expected رقم $i", rejection($in) === $expected, '(' . (rejection($in) ?? 'مقبول') . ')'); }
    }
    expect('كمية بند غير مختار تُهمل', rejection(['items' => ['site'], 'qty' => ['hos' => 1]]) === null);
    $o = mfParseOrder(['pack' => 'custom', 'items' => ['hos', 'site']]);
    expect('الكمية الناقصة بالافتراضي', $o['params']['qty'] === ['hos' => 200] && $o['params']['days'] === 2);
    $o = mfParseOrder(['pack' => 'basic', 'items' => ['site', 'reg', 'api']]);
    expect('بنود الباقة الثابتة تُهمل من الإضافات', $o['items'] === ['api'] && $o['mode'] === 'package');
    $o = mfParseOrder(['pack' => 'custom', 'items' => []]);
    expect('مخصص بلا بنود لا يُسعَّر', $o['items'] === [] && !mfIsPriced('custom', []));
}

function checkRandom(): void
{
    mt_srand(2026);
    $ids = array_keys(mfPricing()['items']);
    for ($i = 0; $i < 800; $i++) {
        shuffle($ids);
        $pick = mfNormalizeItems(array_slice($ids, 0, mt_rand(1, 10)));
        $days = mt_rand(1, 14);
        $qty = [];
        foreach ($pick as $id) {
            if (!mfIsQtyItem($id)) { continue; }
            [$min, $max, $step] = mfQtyRule($id);
            $qty[$id] = $min + mt_rand(0, intdiv(min($max, $min + 50 * $step) - $min, $step)) * $step;
        }
        $pack = ['custom', 'custom', 'basic', 'adv', 'full'][mt_rand(0, 4)];
        $o = mfParseOrder(['pack' => $pack, 'items' => $pick, 'qty' => $qty, 'days' => $days]);
        $q = mfComputeQuote($pack, $o['items'], $o['params']);
        $label = "عشوائي $pack " . implode(',', $o['items']);
        checkQuote($label, $q);
        if (!$q) { continue; }
        $sum = 0; $ext = 0;
        foreach ($o['items'] as $id) {
            $n = $o['params']['qty'][$id] ?? 1;
            $line = expectedLine($id, $n, $days);
            $sum += $line; $ext += expectedExternal($id, $n, $line);
        }
        $pk = mfPricing()['packages'][$pack] ?? null;
        if ($pk) { $sum += cents($pk['price']); foreach ($pk['qty'] as $id => $n) { $ext += expectedExternal($id, $n, expectedLine($id, $n, $days)); } }
        if ($pk) { foreach ($pk['items'] as $id) { $ext += expectedExternal($id, 1, expectedLine($id, 1, $days)); } }
        expect("$label المجموع", cents($q['total']) === $sum, '(' . cents($q['total']) . " مقابل $sum)");
        expect("$label التكلفة الخارجية", cents($q['external_cost_estimate']) === $ext, '(' . cents($q['external_cost_estimate']) . " مقابل $ext)");
    }
}

function checkNoTax(): void
{
    $text = json_encode(MAHFAL_STRINGS, JSON_UNESCAPED_UNICODE);
    expect('لا ضريبة في النصوص', !preg_match('/\bvat\b|\btax(es)?\b|ضريب/iu', $text));
    expect('لا ضريبة في ملفات الواجهة', !preg_match('/\bvat\b|\btax(es)?\b|ضريب/iu', implode('', array_map('file_get_contents', glob(__DIR__ . '/../mahfal/api/*.php')))));
    expect('لا شرطة طويلة أو قصيرة', !preg_match('/[—–]/u', $text));
    expect('مفاتيح النصوص متطابقة', !array_diff_key(MAHFAL_STRINGS['ar'], MAHFAL_STRINGS['en']) && !array_diff_key(MAHFAL_STRINGS['en'], MAHFAL_STRINGS['ar']));
    expect('لا حرف عربي في الإنجليزية', !preg_match('/\p{Arabic}/u', json_encode(MAHFAL_STRINGS['en'], JSON_UNESCAPED_UNICODE)));
    $q = mfComputeQuote('adv', ['api'], []);
    expect('لا حقل ضريبي في العرض', !preg_match('/\bvat\b|\btax\b|subtotal|_vat/i', json_encode($q)) && !preg_match('/\bvat\b|\btax\b|subtotal|_vat/i', json_encode(mfQuoteView($q, 'ar'))));
    $legacy = ['number' => 'x', 'lines' => [], 'payments' => [], 'total' => 1, 'vat' => 5, 'subtotal_ex_vat' => 4, 'external_cost_estimate' => 9];
    expect('العرض القديم لا يسرّب حقوله', !preg_match('/\bvat\b|_vat|subtotal|external_cost/i', json_encode(mfQuoteView($legacy, 'en'))));
    $en = json_encode(mfQuoteView(mfComputeQuote('full', ['hos', 'rcp'], []), 'en'), JSON_UNESCAPED_UNICODE);
    expect('عرض إنجليزي بلا حرف عربي', !preg_match('/\p{Arabic}/u', $en));
    $ar = json_encode(mfQuoteView(mfComputeQuote('full', ['hos', 'rcp'], []), 'ar'), JSON_UNESCAPED_UNICODE);
    expect('عرض عربي فيه نص عربي', (bool)preg_match('/\p{Arabic}/u', $ar));
}

function checkSignature(): void
{
    $sig = fn($pack, $items, $params) => mfPricingSignature($pack, $items, $params);
    expect('بصمة تتجاهل الأيام بلا بند أيام', $sig('custom', ['site'], ['days' => 3]) === $sig('custom', ['site'], ['days' => 9]));
    expect('بصمة تتغير بالأيام مع الفريق', $sig('custom', ['org'], ['days' => 3]) !== $sig('custom', ['org'], ['days' => 9]));
    expect('بصمة تتغير بالكمية', $sig('custom', ['wms'], ['qty' => ['wms' => 5000]]) !== $sig('custom', ['wms'], ['qty' => ['wms' => 9000]]));
    expect('بصمة تتجاهل كمية غير مختارة', $sig('custom', ['wms'], ['qty' => ['wms' => 5000, 'pvc' => 9]]) === $sig('custom', ['wms'], ['qty' => ['wms' => 5000]]));
    expect('بصمة الباقة تتجاهل بنودها المضمّنة', $sig('basic', ['site'], []) === $sig('basic', [], []));
    expect('بصمة الإضافة تغيّر الباقة', $sig('basic', ['api'], []) !== $sig('basic', [], []));
    expect('عرض بلا بنود', mfComputeQuote('custom', [], []) === null);
}

function checkWording(): void
{
    foreach (['ar' => ['منظمين', 'أشخاص'], 'en' => ['organizers', 'people']] as $lang => [$orgWord, $recWord]) {
        $q = mfComputeQuote('custom', ['org', 'rcp'], ['days' => 3, 'qty' => ['org' => 4, 'rcp' => 6]]);
        $v = mfQuoteView($q, $lang);
        $by = array_column($v['lines'], 'qty_text', 'id');
        expect("org qty_text ($lang)", str_contains($by['org'], $orgWord) && !str_contains($by['org'], $recWord), $by['org']);
        expect("rcp qty_text ($lang)", str_contains($by['rcp'], $recWord) && !str_contains($by['rcp'], $orgWord), $by['rcp']);
    }
    $q = mfComputeQuote('custom', ['org'], ['days' => 3, 'qty' => ['org' => 4]]);
    expect('org qty_text كامل', mfQuoteView($q, 'ar')['lines'][0]['qty_text'] === '4 منظمين لمدة 3 أيام');
    expect('org qty_text إنجليزي كامل', mfQuoteView($q, 'en')['lines'][0]['qty_text'] === '4 organizers for 3 days');
}

function checkMailWording(): void
{
    $sizes = [
        'ar' => ['basic' => 'فعالية صغيرة، من 200 إلى 1,000 زائر', 'adv' => 'فعالية متوسطة، من 1,000 إلى 10,000 زائر', 'full' => 'فعالية كبيرة، من 10,000 إلى 50,000 زائر'],
        'en' => ['basic' => 'Small event, 200 to 1,000 visitors', 'adv' => 'Medium event, 1,000 to 10,000 visitors', 'full' => 'Large event, 10,000 to 50,000 visitors'],
    ];
    $title = ['ar' => 'مشمول مع كل باقة', 'en' => 'Included with every package'];
    $text = fn(string $html) => html_entity_decode(strip_tags($html), ENT_QUOTES, 'UTF-8');
    foreach (['ar', 'en'] as $lang) {
        foreach (['basic', 'adv', 'full', 'custom'] as $pack) {
            $row = ['ref' => 'MF-TEST', 'name' => 'Test', 'lang' => $lang, 'pack' => $pack, 'event_ar' => 'فعالية', 'event_en' => 'Event',
                    'event_city' => 'الرياض', 'token' => str_repeat('a', 32), 'email' => 'a@example.com', 'decision_reason' => null, 'decision_note' => ''];
            $quote = mfIsPriced($pack, ['org']) ? mfIssueQuote(mfComputeQuote($pack, $pack === 'custom' ? ['org'] : [], []), 'MF-TEST', 1) : null;
            [, $html] = mfCustomerMail('created', ['row' => $row, 'quote' => $quote, 'quote_changed' => false, 'files' => []]);
            $t = $text($html);
            $label = "بريد $lang $pack";
            if ($pack === 'custom') {
                expect("$label بلا حجم", !str_contains($t, $sizes[$lang]['basic']) && !str_contains($t, mfText('mail.l.size', [], $lang)));
                expect("$label بلا قائمة المشمول", !str_contains($t, $title[$lang]));
                continue;
            }
            expect("$label سطر الحجم", str_contains($t, $sizes[$lang][$pack]));
            expect("$label عنوان المشمول", str_contains($t, $title[$lang]));
            foreach (mfPricing()['included_in_all'] as $it) { expect("$label مشمول {$it['id']}", str_contains($t, $it[$lang])); }
            expect("$label المجموع كما هو", str_contains($t, number_format((float)$quote['total'], 2)));
            if ($lang === 'en') { expect("$label بلا حرف عربي", !preg_match('/\p{Arabic}/u', preg_replace('/محفل|وصال/u', '', $t))); }
        }
    }
}

/**
 * النسخة الثابتة داخل #app في الصفحة الرئيسية (تظهر قبل السكربت ومن دونه) تطابق نصوص القالب وأسعاره،
 * وأرقام نسخ الملفات المشتركة (?v=) تطابق محتواها، فلا يبقى في المتصفح ملف قديم.
 */
function checkStaticPages(): void
{
    $dir = __DIR__ . '/../mahfal';
    $flat = fn(string $h): string => trim(preg_replace('/\s+/u', ' ', html_entity_decode($h, ENT_QUOTES | ENT_HTML5)));
    foreach (['index.html', 'en/index.html'] as $f) {
        $html = (string)file_get_contents("$dir/$f");
        $ok = preg_match('~<div id="app">(.*?)<noscript>~s', $html, $app) && preg_match('~id="dc-tpl">(.*?)</script>~s', $html, $tpl);
        expect("$f فيها نسخة ثابتة", (bool)$ok);
        if (!$ok) { continue; }
        $live = $flat(preg_replace('/<[^>]*>/', "\n", $app[1]));
        /* ما يخفيه القالب أول فتح الصفحة لا يدخل في النسخة الثابتة */
        $src = strstr($tpl[1], '<sc-if value="{{ pkOpen }}"', true) ?: $tpl[1];
        $src = preg_replace(['/<!--.*?-->/s', '~<sc-if [^>]*hint-placeholder-val="\{\{ false \}\}"[^>]*>.*?</sc-if>~s'], '', $src);
        foreach (preg_split('/<[^>]*>/', $src) as $t) {
            $t = $flat($t);
            if ($t === '' || str_contains($t, '{{')) { continue; }
            expect("$f النسخة الثابتة تنقصها عبارة من القالب:", str_contains($live, $t), $t);
        }
    }
    foreach (['', 'request/', 'customize/', 'q/', 'r/'] as $page) {
        foreach (['', 'en/'] as $l) {
            $html = (string)file_get_contents("$dir/$l{$page}index.html");
            foreach (['js/dc-runtime.js', 'js/motion.js', 'css/motion.css'] as $a) {
                expect("$l$page نسخة $a", str_contains($html, "/assets/$a?v=" . substr((string)md5_file("$dir/assets/$a"), 0, 10)));
            }
        }
    }
}

echo "فحص محرّك عروض محفل:\n";
checkPricingFile();
checkKnownLines();
checkPackageExtras();
checkValidation();
checkRandom();
checkNoTax();
checkSignature();
checkWording();
checkMailWording();
checkStaticPages();
echo $failures ? "\n✗ $failures فحصاً فشل\n" : "\n✓ كل فحوص التسعير نجحت\n";
exit($failures ? 1 : 0);
