<?php
/* طبقة بيانات محفل: قراءة الطلبات والملفات وكتابتها، وتخطيط العرض، وشكل الرد العام.
   كل الاستعلامات معدّة مسبقاً. الحقول القابلة للتعديل من العميل تُحدَّد في MAHFAL_COLUMNS وحدها. */
if (!defined('MAHFAL_API')) { http_response_code(404); exit; }

const MAHFAL_COLUMNS = [
    'mode', 'pack', 'items', 'params', 'requester_type', 'name', 'phone', 'email',
    'entity_ar', 'entity_en', 'entity_city', 'entity_region', 'event_ar', 'event_en', 'event_city', 'event_region',
    'description', 'lang',
];
const MAHFAL_JSON_COLUMNS = ['items', 'params'];

/** يبحث بالرمز السرّي. الرمز المشوّه أو غير الموجود يعطي النتيجة نفسها، والمحاولات الفاشلة محدودة بالساعة */
function mfFindByToken($token): ?array
{
    $token = is_string($token) ? strtolower(trim($token)) : '';
    $row = null;
    if (preg_match('/^[a-f0-9]{32}$/', $token)) {
        $s = db()->prepare('SELECT * FROM mahfal_requests WHERE token=? LIMIT 1');
        $s->execute([$token]);
        $found = $s->fetch();
        $row = $found && hash_equals((string)$found['token'], $token) ? $found : null;
    }
    if (!$row && !mfRate('mahfal_badtoken', MAHFAL_BAD_TOKEN_HOUR, true)) { mfFail('rate_busy', 429); }
    return $row;
}

/** صف الطلب من الرمز أو خطأ 404 موحّد */
function mfRequireRow(array $in): array
{
    if (!mfRate('mahfal_busy', MAHFAL_BUSY_PER_MINUTE, false)) { mfFail('rate_busy', 429); }
    $row = mfFindByToken($in['token'] ?? '');
    if (!$row) { mfFail('invalid_link', 404); }
    return $row;
}

function mfFilesOf(int $requestId): array
{
    $s = db()->prepare('SELECT id, orig_name, stored_name, mime, size FROM mahfal_files WHERE request_id=? ORDER BY id');
    $s->execute([$requestId]);
    return $s->fetchAll();
}

function mfRowById(int $id): array
{
    $s = db()->prepare('SELECT * FROM mahfal_requests WHERE id=? LIMIT 1');
    $s->execute([$id]);
    return $s->fetch();
}

/** يقفل الصف داخل معاملة ويعيد حالته، فلا يتسابق قراران أو تعديلان */
function mfLockStatus(int $id): string
{
    $s = db()->prepare('SELECT status FROM mahfal_requests WHERE id=? FOR UPDATE');
    $s->execute([$id]);
    return (string)$s->fetchColumn();
}

function mfColumnValues(array $rec): array
{
    $values = [];
    foreach (MAHFAL_COLUMNS as $col) {
        $v = $rec[$col] ?? null;
        $values[$col] = in_array($col, MAHFAL_JSON_COLUMNS, true) ? mfJsonEncode((array)$v) : $v;
    }
    return $values;
}

/** يدرج الطلب برقم مرجعي مؤقت ثم يضع الرقم الحقيقي المبني على المعرّف، كما تفعل التذاكر */
function mfInsertRow(array $rec): array
{
    $token = bin2hex(random_bytes(16));
    $now = mfNow();
    $values = mfColumnValues($rec);
    $cols = array_merge(['ref', 'token', 'status', 'ip', 'created_at', 'updated_at'], array_keys($values));
    $args = array_merge(['TMP-' . bin2hex(random_bytes(6)), $token, 'received', clientIp(), $now, $now], array_values($values));
    db()->prepare('INSERT INTO mahfal_requests (' . implode(',', $cols) . ') VALUES (' . implode(',', array_fill(0, count($cols), '?')) . ')')
        ->execute($args);
    $id = (int)db()->lastInsertId();
    $ref = mfRef($id);
    db()->prepare('UPDATE mahfal_requests SET ref=? WHERE id=?')->execute([$ref, $id]);
    return ['id' => $id, 'ref' => $ref, 'token' => $token];
}

function mfUpdateRow(int $id, array $rec): void
{
    $values = mfColumnValues($rec);
    $set = implode(',', array_map(fn($c) => "$c=?", array_keys($values)));
    db()->prepare("UPDATE mahfal_requests SET $set, updated_at=? WHERE id=?")
        ->execute(array_merge(array_values($values), [mfNow(), $id]));
}

function mfInsertFiles(int $requestId, array $stored): void
{
    $ins = db()->prepare('INSERT INTO mahfal_files (request_id, orig_name, stored_name, mime, size, created_at) VALUES (?,?,?,?,?,?)');
    foreach ($stored as $f) {
        $ins->execute([$requestId, $f['orig_name'], $f['stored_name'], $f['mime'], $f['size'], mfNow()]);
    }
}

function mfSaveQuote(int $id, ?array $quote, string $status): void
{
    db()->prepare('UPDATE mahfal_requests SET quote=?, status=?, updated_at=? WHERE id=?')
        ->execute([$quote ? mfJsonEncode($quote) : null, $status, mfNow(), $id]);
}

/**
 * يقرّر العرض والحالة بعد إنشاء أو تعديل. يعيد [العرض أو null، الحالة، هل صُدر عرض جديد].
 * بلا بصمة سابقة (إنشاء) يصدر العرض في النسخة 1. عند التعديل يبقى القائم ما دام التسعير لم يتغير.
 */
function mfPlanQuote(array $rec, string $ref, ?array $old): array
{
    $priced = mfIsPriced($rec['pack'], $rec['items']);
    $oldQuote = $old ? (mfJsonDecode($old['quote']) ?: null) : null;
    if ($oldQuote && mfSignatureOfRow($old) === mfPricingSignature($rec['pack'], $rec['items'], $rec['params'])) {
        return [$oldQuote, $old['status'], false];
    }
    $calc = $priced ? mfComputeQuote($rec['pack'], $rec['items'], $rec['params']) : null;
    if (!$calc) { return [null, 'received', false]; }
    $revision = (int)($oldQuote['revision'] ?? 0) + 1;
    return [mfIssueQuote($calc, $ref, $revision), 'quoted', true];
}

function mfSignatureOfRow(array $row): string
{
    return mfPricingSignature($row['pack'], mfJsonDecode($row['items']), mfJsonDecode($row['params']));
}

/** سياق الإشعارات: الصف والملفات والعرض المخزّن كاملاً */
function mfContext(int $id, bool $quoteChanged): array
{
    $row = mfRowById($id);
    return ['row' => $row, 'files' => mfFilesOf($id), 'quote' => mfJsonDecode($row['quote']) ?: null, 'quote_changed' => $quoteChanged];
}

/* ---------- الشكل العام للرد ---------- */

function mfBankDetails(): array
{
    $map = ['bank_name' => 'MAHFAL_BANK_NAME', 'account_name' => 'MAHFAL_BANK_ACCOUNT_NAME', 'iban' => 'MAHFAL_BANK_IBAN'];
    $bank = [];
    foreach ($map as $key => $const) {
        if (defined($const) && constant($const) !== '') { $bank[$key] = constant($const); }
    }
    return $bank;
}

function mfPublicQuote(array $row, string $lang): ?array
{
    $quote = mfJsonDecode($row['quote']);
    if (!$quote) { return null; }
    $view = mfQuoteView($quote, $lang);
    $bank = in_array($row['status'], ['quoted', 'approved'], true) ? mfBankDetails() : [];
    return $bank ? $view + ['bank' => $bank] : $view;
}

function mfPublicDecision(array $row, string $lang): ?array
{
    if (!in_array($row['status'], ['approved', 'declined'], true)) { return null; }
    $reason = $row['decision_reason'];
    return [
        'status' => $row['status'], 'reason' => $reason,
        'reason_label' => $reason ? mfText('reason.' . $reason, [], $lang) : null,
        'note' => $row['decision_note'], 'decided_at' => mfIso($row['decided_at']),
    ];
}

/** مكان واحد بالعربية والإنجليزية للمدينة والإقليم، والإقليم يُشتق دائماً من المدينة */
function mfPublicPlace(array $row, string $prefix): array
{
    $city = mfCities()[$row[$prefix . '_city']] ?? null;
    return [
        $prefix . '_city' => $row[$prefix . '_city'], $prefix . '_city_en' => $city['en'] ?? null,
        $prefix . '_region' => $row[$prefix . '_region'], $prefix . '_region_en' => $city['region_en'] ?? null,
    ];
}

function mfPublicView(array $row, array $files, string $lang): array
{
    $params = mfJsonDecode($row['params']);
    return [
        'ref' => $row['ref'], 'status' => $row['status'], 'lang' => $row['lang'], 'mode' => $row['mode'], 'pack' => $row['pack'],
        'requester_type' => $row['requester_type'], 'name' => $row['name'], 'phone' => $row['phone'], 'email' => $row['email'],
        'entity_ar' => $row['entity_ar'], 'entity_en' => $row['entity_en'],
        'event_ar' => $row['event_ar'], 'event_en' => $row['event_en'],
    ] + mfPublicPlace($row, 'entity') + mfPublicPlace($row, 'event') + [
        'description' => $row['description'], 'items' => array_values(mfJsonDecode($row['items'])),
        'qty' => (object)($params['qty'] ?? []), 'days' => (int)($params['days'] ?? mfPricing()['defaults']['days']),
        'files' => array_map(fn($f) => ['id' => (int)$f['id'], 'name' => $f['orig_name'], 'size' => (int)$f['size']], $files),
        'quote' => mfPublicQuote($row, $lang),
        'created_at' => mfIso($row['created_at']), 'updated_at' => mfIso($row['updated_at']),
        'decision' => mfPublicDecision($row, $lang),
        'can_edit' => in_array($row['status'], MAHFAL_EDITABLE, true),
    ];
}
