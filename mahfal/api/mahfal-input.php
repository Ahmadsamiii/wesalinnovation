<?php
/* تحقق مدخلات طلب محفل وتطبيعها. أي خطأ يوقف الطلب برد JSON عبر mfFail().
   الإقليم لا يؤخذ من العميل أبداً: يُشتق من المدينة في cities.json. */
if (!defined('MAHFAL_API')) { http_response_code(404); exit; }

const MAHFAL_ARABIC_RE = '/^[\p{Arabic}0-9\x{0660}-\x{0669}\x{06F0}-\x{06F9}\x{0640}\s.,،؛:\'"()&\/\-_«»!؟?+]+$/u';
const MAHFAL_LATIN_RE  = '/^[\p{Latin}0-9\s.,:;\'"()&\/\-_!?+]+$/u';
const MAHFAL_PACKS     = ['basic', 'adv', 'full', 'custom'];
const MAHFAL_DESC_MIN  = 10;
const MAHFAL_DESC_MAX  = 4000;

function mfLatinDigits(string $s): string
{
    return strtr($s, ['٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4', '٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9',
                      '۰' => '0', '۱' => '1', '۲' => '2', '۳' => '3', '۴' => '4', '۵' => '5', '۶' => '6', '۷' => '7', '۸' => '8', '۹' => '9']);
}

/** سطر واحد بلا وسوم ولا حروف تحكم ولا مسافات مكررة */
function mfLine($v, int $max): string
{
    $s = preg_replace('/[\x00-\x1F\x7F]+/u', ' ', is_scalar($v) ? (string)$v : '');
    return clean(preg_replace('/\s+/u', ' ', (string)$s), $max);
}

function mfCities(): array
{
    static $index = null;
    if ($index === null) {
        $index = [];
        $list = json_decode((string)file_get_contents(__DIR__ . '/../assets/data/cities.json'), true);
        foreach (is_array($list) ? $list : [] as $c) {
            $index[$c['ar']] = $c;
            $index[mb_strtolower($c['en'])] = $c;
        }
    }
    return $index;
}

function mfFindCity($name): ?array
{
    $name = mfLine($name, 60);
    return $name === '' ? null : (mfCities()[$name] ?? mfCities()[mb_strtolower($name)] ?? null);
}

function mfValidName($in): string
{
    $name = mfLine($in['name'] ?? '', 100);
    if (mb_strlen($name) < 2) { mfFail('name', 400, 'name'); }
    return $name;
}

function mfValidPhone($in): string
{
    $raw = mfLatinDigits(is_scalar($in['phone'] ?? null) ? trim((string)$in['phone']) : '');
    $phone = preg_replace('/[\s().\-]/', '', $raw);
    if (!preg_match('/^\+?[0-9]{9,15}$/', $phone)) { mfFail('phone', 400, 'phone'); }
    return $phone;
}

function mfValidEmail($in): string
{
    $email = mb_strtolower(mfLine($in['email'] ?? '', 120));
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) { mfFail('email', 400, 'email'); }
    return $email;
}

/** نص عربي أو لاتيني: مطلوب أو اختياري. يعيد null للفارغ الاختياري */
function mfValidText($in, string $key, array $rule): ?string
{
    [$script, $required, $max] = $rule;
    $v = mfLine($in[$key] ?? '', $max);
    if ($script === 'ar') { $v = mfLatinDigits($v); }
    if ($v === '') {
        if ($required) { mfFail($key, 400, $key); }
        return null;
    }
    $ok = $script === 'ar'
        ? preg_match(MAHFAL_ARABIC_RE, $v) && preg_match('/\p{Arabic}/u', $v)
        : preg_match(MAHFAL_LATIN_RE, $v) && preg_match('/\p{Latin}/u', $v);
    if (!$ok || mb_strlen($v) < 2) { mfFail($key, 400, $key); }
    return $v;
}

/** المدينة من القائمة فقط، ويعيد [الاسم العربي، الإقليم العربي] مشتقَّين من cities.json */
function mfValidCity($in, string $key): array
{
    $city = mfFindCity($in[$key] ?? '');
    if (!$city) { mfFail($key, 400, $key); }
    return [$city['ar'], $city['region_ar']];
}

function mfValidRequester($in): array
{
    $type = (string)($in['requester_type'] ?? '');
    if (!in_array($type, ['self', 'entity'], true)) { mfFail('requester_type', 400, 'requester_type'); }
    $rec = ['requester_type' => $type, 'entity_ar' => null, 'entity_en' => null, 'entity_city' => null, 'entity_region' => null];
    if ($type === 'entity') {
        $rec['entity_ar'] = mfValidText($in, 'entity_ar', ['ar', true, 120]);
        $rec['entity_en'] = mfValidText($in, 'entity_en', ['en', false, 120]);
        [$rec['entity_city'], $rec['entity_region']] = mfValidCity($in, 'entity_city');
    }
    return $rec;
}

function mfValidEvent($in): array
{
    [$city, $region] = mfValidCity($in, 'event_city');
    return [
        'event_ar' => mfValidText($in, 'event_ar', ['ar', true, 150]),
        'event_en' => mfValidText($in, 'event_en', ['en', false, 150]),
        'event_city' => $city, 'event_region' => $region,
    ];
}

/** مصفوفة من حقل متعدد: مصفوفة، أو نص JSON، أو نص مفصول بفواصل */
function mfList($v): array
{
    if (is_string($v)) {
        $decoded = json_decode($v, true);
        $v = is_array($decoded) ? $decoded : array_filter(array_map('trim', explode(',', $v)), 'strlen');
    }
    return is_array($v) ? array_values($v) : [];
}

function mfValidParams($in, array $itemIds): array
{
    $given = [];
    foreach (MAHFAL_PARAM_LIMITS as $key => [$min, $max]) {
        if (!isset($in[$key]) || $in[$key] === '') { continue; }
        $n = mfLatinDigits(trim((string)$in[$key]));
        if (!preg_match('/^\d{1,7}$/', $n) || (int)$n < $min || (int)$n > $max) { mfFail($key, 400, $key); }
        $given[$key] = (int)$n;
    }
    return mfEffectiveParams($itemIds, $given);
}

/** الباقة أو الطلب المخصص: يعيد pack وmode وitems وparams بعد التحقق والتطبيع */
function mfValidOrder($in): array
{
    $pack = (string)($in['pack'] ?? '');
    if (!in_array($pack, MAHFAL_PACKS, true)) { mfFail('pack', 400, 'pack'); }
    $isPackage = $pack !== 'custom';
    $items = $isPackage ? [] : mfNormalizeItems(mfList($in['items'] ?? []));
    if ($items === null) { mfFail('items', 400, 'items'); }
    $params = $isPackage ? mfPricing()['defaults'] : mfValidParams($in, $items);
    if (mfIsPriced($pack, $items) && !mfComputeQuote($pack, $items, $params)) { mfFail('items', 400, 'items'); }
    return ['pack' => $pack, 'mode' => $isPackage ? 'package' : 'custom', 'items' => $items, 'params' => $params];
}

/** الوصف مطلوب في الطلب المخصص (10 أحرف فأكثر) واختياري في الباقات، والحد الأعلى 4000 */
function mfValidDescription($in, bool $required): ?string
{
    $raw = is_scalar($in['description'] ?? null) ? trim((string)$in['description']) : '';
    if (mb_strlen($raw) > MAHFAL_DESC_MAX) { mfFail('description', 400, 'description'); }
    $text = clean($raw, MAHFAL_DESC_MAX);
    if ($required && mb_strlen($text) < MAHFAL_DESC_MIN) { mfFail('description', 400, 'description'); }
    return $text === '' ? null : $text;
}

/** كل حقول الطلب المطبَّعة للإنشاء والتعديل. $currentLang لغة الطلب الحالي عند التعديل */
function mfValidateRequest(array $in, string $currentLang): array
{
    $given = $in['lang'] ?? '';
    $lang = in_array($given, ['ar', 'en'], true) ? $given : $currentLang;
    mfLang($lang);
    $rec = ['name' => mfValidName($in), 'phone' => mfValidPhone($in), 'email' => mfValidEmail($in), 'lang' => $lang];
    $rec += mfValidRequester($in) + mfValidEvent($in);
    $order = mfValidOrder($in);
    $rec['description'] = mfValidDescription($in, $order['pack'] === 'custom');
    return $rec + $order;
}
