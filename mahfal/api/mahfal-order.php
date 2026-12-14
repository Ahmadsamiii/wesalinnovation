<?php
/* تحقق اختيار العميل في محفل: الباقة والبنود والكميات والأيام. mfParseOrder() نقية وترمي MfOrderError،
   و mfValidOrder() تحوّل الخطأ إلى رد JSON. الكميات خريطة معرّف إلى رقم، والأيام حقل مستقل. */
if (!defined('MAHFAL_API')) { http_response_code(404); exit; }

const MAHFAL_PACKS = ['basic', 'adv', 'full', 'custom'];
const MAHFAL_QTY_CODE_OF_KIND = ['msg' => 'qty_msgs', 'sms' => 'qty_msgs', 'pvc' => 'qty_pvc', 'lan' => 'qty_lan', 'guest' => 'qty_guests', 'person_day' => 'qty_persons'];

class MfOrderError extends RuntimeException
{
    public function __construct(public string $errCode, public ?string $field = null, public array $vars = [])
    {
        parent::__construct($errCode);
    }
}

/** عدد صحيح من رقم أو نص بأرقام لاتينية أو هندية. غير ذلك null */
function mfWholeNumber($v): ?int
{
    if (is_int($v)) { return $v; }
    if (is_float($v)) { return $v === floor($v) && abs($v) < 1e9 ? (int)$v : null; }
    $s = is_string($v) ? mfLatinDigits(trim($v)) : '';
    return preg_match('/^\d{1,9}$/', $s) ? (int)$s : null;
}

function mfParsePack(array $in): string
{
    $pack = is_string($in['pack'] ?? null) ? $in['pack'] : '';
    if (!in_array($pack, MAHFAL_PACKS, true)) { throw new MfOrderError('pack', 'pack'); }
    return $pack;
}

/** البنود المختارة: معرّفات معروفة فقط. بنود الباقة الثابتة تُهمل بصمت لأنها مضمّنة */
function mfParseItems(array $in, string $pack): array
{
    $ids = mfNormalizeItems(mfList($in['items'] ?? []));
    if ($ids === null) { throw new MfOrderError('items', 'items'); }
    return isset(mfPricing()['packages'][$pack]) ? mfExtraIds($pack, $ids) : $ids;
}

/** خريطة الكميات كما أرسلها العميل: معرّف إلى قيمة. معرّف مجهول أو بند لا كمية له يُرفض */
function mfParseQtyMap($raw): array
{
    if (is_string($raw)) {
        $decoded = json_decode($raw, true);
        $raw = is_array($decoded) ? $decoded : ($raw === '' ? [] : null);
    }
    if ($raw === null || $raw === '') { return []; }
    if (!is_array($raw) || ($raw && array_is_list($raw))) { throw new MfOrderError('qty', 'qty'); }
    foreach (array_keys($raw) as $id) {
        if (!is_string($id) || !isset(mfPricing()['items'][$id]) || !mfIsQtyItem($id)) {
            throw new MfOrderError('qty', 'qty.' . $id);
        }
    }
    return $raw;
}

/** كمية بند واحد: عدد صحيح ضمن حدّه وخطوته، وأدنى البند (min) مُطبَّق */
function mfParseQty(string $id, $raw): int
{
    [$min, $max, $step] = mfQtyRule($id);
    $n = mfWholeNumber($raw);
    $code = MAHFAL_QTY_CODE_OF_KIND[mfPricing()['items'][$id]['kind']];
    if ($n === null || $n < $min || $n > $max || $n % $step !== 0) {
        throw new MfOrderError($code, 'qty.' . $id, ['min' => number_format($min), 'max' => number_format($max), 'step' => number_format($step)]);
    }
    return $n;
}

function mfParseDays(array $in): int
{
    $raw = $in['days'] ?? null;
    if ($raw === null || $raw === '') { return (int)mfPricing()['defaults']['days']; }
    $n = mfWholeNumber($raw);
    if ($n === null || $n < MAHFAL_DAYS_LIMITS[0] || $n > MAHFAL_DAYS_LIMITS[1]) { throw new MfOrderError('days', 'days'); }
    return $n;
}

/** pack وmode وitems وparams. params هنا فعلية: الأيام وكميات البنود الكمّية المختارة فقط، والناقص بالافتراضي */
function mfParseOrder(array $in): array
{
    $pack = mfParsePack($in);
    $items = mfParseItems($in, $pack);
    $given = mfParseQtyMap($in['qty'] ?? null);
    $qty = [];
    foreach ($items as $id) {
        if (mfIsQtyItem($id) && array_key_exists($id, $given)) { $qty[$id] = mfParseQty($id, $given[$id]); }
    }
    $params = mfNormalizeParams($items, ['days' => mfParseDays($in), 'qty' => $qty]);
    if (mfIsPriced($pack, $items) && !mfComputeQuote($pack, $items, $params)) { throw new MfOrderError('items', 'items'); }
    return ['pack' => $pack, 'mode' => $pack === 'custom' ? 'custom' : 'package', 'items' => $items, 'params' => $params];
}

/** الباقة أو الطلب المخصص: يعيد pack وmode وitems وparams بعد التحقق والتطبيع */
function mfValidOrder($in): array
{
    try {
        return mfParseOrder($in);
    } catch (MfOrderError $e) {
        mfFail($e->errCode, 400, $e->field, $e->vars);
    }
}
