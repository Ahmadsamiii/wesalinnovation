<?php
/* ==========================================================================
 *  وصال: فحص محرّك عروض أسعار محفل (mahfal/api/mahfal-quote.php)
 *
 *  الاستخدام:
 *      php tools/check-mahfal-quote.php
 *
 *  يتحقق من قواعد المال التي لا يجوز أن تنكسر، على مئات التركيبات العشوائية:
 *    - مجموع الدفعات يساوي الإجمالي بالهللة
 *    - الدفعة الأولى 50% فأكثر، وتغطي تكلفة الجهات الخارجية متى كانت التكلفة أقل من الإجمالي
 *    - المجموع بلا ضريبة مع الضريبة يساوي الإجمالي
 *    - سعر الباقة ثابت مهما أرسل العميل من معاملات
 *    - تكلفة الجهات الخارجية لا تظهر في عرض العميل
 *  لا يحتاج قاعدة بيانات ولا إعدادات.
 * ========================================================================== */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("هذا السكربت يُشغَّل من الطرفية فقط.\n");
}

define('MAHFAL_API', 1);
$dir = __DIR__ . '/../mahfal/api';
foreach (['strings', 'core', 'quote'] as $lib) { require_once "$dir/mahfal-$lib.php"; }

$failures = 0;
function expect(string $name, bool $ok, string $detail = ''): void
{
    global $failures;
    if ($ok) { return; }
    $failures++;
    echo "  ✗ $name $detail\n";
}

/** مبلغ بالهللات من ريال عشري */
function cents(float $v): int { return (int)round($v * 100); }

function checkQuote(string $label, ?array $q): void
{
    expect($label . ' وجود العرض', $q !== null);
    if (!$q) { return; }
    $total = cents($q['total']);
    $sumPay = array_sum(array_map(fn($p) => cents($p['amount']), $q['payments']));
    expect($label . ' مجموع الدفعات', $sumPay === $total, "($sumPay مقابل $total)");
    expect($label . ' الضريبة', cents($q['subtotal_ex_vat']) + cents($q['vat']) === $total);
    expect($label . ' الأولى 50% فأكثر', $q['payments'][0]['percent'] >= MAHFAL_MIN_FIRST_PCT);
    expect($label . ' نسب الدفعات 100', array_sum(array_column($q['payments'], 'percent')) === 100);
    expect($label . ' تغطية التكلفة', $q['external_cost_estimate'] >= $q['total'] || $q['first_payment_covers_external']);
    expect($label . ' المرحلة الأولى عند الاعتماد', $q['payments'][0]['due_key'] === 'on_approval');
    $view = mfQuoteView(['number' => 'x'] + $q, 'en');
    expect($label . ' إخفاء التكلفة الخارجية', !array_key_exists('external_cost_estimate', $view));
}

echo "فحص محرّك عروض محفل:\n";

/* الباقات: السعر ثابت ولو أُرسلت معاملات */
foreach (['basic' => 14000, 'adv' => 30150, 'full' => 54100] as $pack => $price) {
    $q = mfComputeQuote($pack, ['wms'], ['days' => 10, 'msgs' => 500000, 'paper' => 20000, 'pvc' => 20000]);
    checkQuote("باقة $pack", $q);
    expect("سعر باقة $pack", $q && cents($q['total']) === $price * 100);
    expect("وفر باقة $pack", $q && cents($q['package']['saving']) === cents($q['package']['list_total']) - $price * 100);
}

/* حالة المالك: 100 ألف رسالة، فالدفعة الأولى تغطي تكلفة الواتساب الخارجية */
$q = mfComputeQuote('custom', ['wms'], ['msgs' => 100000]);
checkQuote('مئة ألف رسالة', $q);
expect('مئة ألف رسالة: الإجمالي', $q && cents($q['total']) === 2980000);
expect('مئة ألف رسالة: التكلفة', $q && $q['external_cost_estimate'] === 21590.0);
expect('مئة ألف رسالة: الأولى تغطي التكلفة', $q && $q['payments'][0]['amount'] >= $q['external_cost_estimate']);
expect('مئة ألف رسالة: النسبة', $q && $q['payments'][0]['percent'] === 85);

/* بند يكلّف كله خارجياً تقريباً يصبح دفعة واحدة */
$q = mfComputeQuote('custom', ['rcp'], ['days' => 1]);
checkQuote('فريق الاستقبال يوماً', $q);

/* تركيبات عشوائية */
mt_srand(2026);
$ids = array_keys(mfPricing()['items']);
for ($i = 0; $i < 600; $i++) {
    shuffle($ids);
    $pick = mfNormalizeItems(array_slice($ids, 0, mt_rand(1, 8)));
    $params = ['days' => mt_rand(1, 10), 'msgs' => mt_rand(0, 500000), 'paper' => mt_rand(0, 20000), 'pvc' => mt_rand(500, 20000)];
    $q = mfComputeQuote('custom', $pick, $params);
    if ($q) { checkQuote('عشوائي ' . implode(',', $pick), $q); }
}

/* التحقق من المعرّفات */
expect('معرّف مجهول', mfNormalizeItems(['site', 'nope']) === null);
expect('تكرار البنود', mfNormalizeItems(['reg', 'site', 'reg']) === ['site', 'reg']);
expect('طلب مخصص بلا بنود لا يُسعَّر', !mfIsPriced('custom', []));
expect('عرض بمجموع صفر', mfComputeQuote('custom', ['wms'], ['msgs' => 0]) === null);
expect('بصمة التسعير تتجاهل غير المؤثر',
    mfPricingSignature('custom', ['site'], ['msgs' => 5]) === mfPricingSignature('custom', ['site'], ['msgs' => 9]));
expect('بصمة التسعير تتغير بالمؤثر',
    mfPricingSignature('custom', ['wms'], ['msgs' => 5]) !== mfPricingSignature('custom', ['wms'], ['msgs' => 9]));

echo $failures ? "\n✗ $failures فحصاً فشل\n" : "\n✓ كل فحوص التسعير نجحت\n";
exit($failures ? 1 : 0);
