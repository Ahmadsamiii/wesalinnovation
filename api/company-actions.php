<?php
/* إجراءات صفحة الشركة: الإرسال (request وconsult وcontact) والمواعيد والتتبع والتنزيل وأوامر الفريق. */
if (!defined('COMPANY_API')) { http_response_code(404); exit; }

/* ---------- الكتابة ---------- */

/** معاملة مع إعادة محاولة عند تشابك الأقفال (SQLSTATE 40001) */
function companyTx(callable $fn)
{
    for ($try = 1; ; $try++) {
        db()->beginTransaction();
        try {
            $r = $fn();
            db()->commit();
            return $r;
        } catch (Throwable $e) {
            if (db()->inTransaction()) { db()->rollBack(); }
            if ($try < 3 && $e instanceof PDOException && ($e->errorInfo[0] ?? '') === '40001') { usleep(random_int(10000, 50000)); continue; }
            throw $e;
        }
    }
}

/** يحفظ الطلب والمرحلة الأولى والملفات في معاملة واحدة. للاستشارة يقفل اليوم ويتحقق من الموعد داخلها فلا يُحجز مرتين */
/** نتيجة سابقة لمفتاح إعادة الإرسال خلال مدة صلاحيته، أو null */
function companyIdemFind(string $hash): ?array
{
    $s = db()->prepare("SELECT ref, token FROM company_idem WHERE key_hash = ? AND ref <> '' AND created_at >= ?");
    $s->execute([$hash, gmdate('Y-m-d H:i:s', time() - COMPANY_IDEM_HOURS * 3600)]);
    return $s->fetch() ?: null;
}

/** حذف مفاتيح idem المنتهية (أقدم من 24 ساعة) بحد 200 صف. $force=false: بمعدل 1 من COMPANY_IDEM_PURGE_ODDS فقط */
function companyIdemPurge(bool $force = true): int
{
    try {
        if (!$force && random_int(1, max(1, (int)COMPANY_IDEM_PURGE_ODDS)) !== 1) { return 0; }
        $s = db()->prepare('DELETE FROM company_idem WHERE created_at < ? LIMIT 200');
        $s->execute([gmdate('Y-m-d H:i:s', time() - COMPANY_IDEM_HOURS * 3600)]);
        return $s->rowCount();
    } catch (Throwable $e) {
        companyLog('IDEM_PURGE', $e);
        return 0;
    }
}

function companyCreate(array $rec, array $uploads, string $lang, ?string $idem = null): array
{
    $kind = $rec['kind'];
    $year = companyYear();
    companySeqPrepare($kind, $year);
    companyIdemPurge(false);
    if ($rec['slot']) {
        db()->prepare('INSERT IGNORE INTO company_day_locks (day) VALUES (?)')->execute([$rec['slot']['date']]);
    }
    $token = companyNewToken();
    $stored = [];
    try {
        $made = companyTx(function () use ($rec, $uploads, $lang, $kind, $year, $token, $idem, &$stored) {
            if ($idem !== null) {
                /* المفتاح يُحجز أول المعاملة: طلب متزامن بالمفتاح نفسه ينتظر هنا حتى تنتهي الأولى ثم يأخذ نتيجتها بلا إنشاء ثانٍ */
                db()->prepare('DELETE FROM company_idem WHERE key_hash = ? AND created_at < ?')
                    ->execute([$idem, gmdate('Y-m-d H:i:s', time() - COMPANY_IDEM_HOURS * 3600)]);
                $ins = db()->prepare('INSERT IGNORE INTO company_idem (key_hash, kind, ref, token, created_at) VALUES (?,?,?,?,?)');
                $ins->execute([$idem, $kind, '', '', companyNow()]);
                if ($ins->rowCount() === 0) {
                    $s = db()->prepare('SELECT ref, token FROM company_idem WHERE key_hash = ? FOR UPDATE');
                    $s->execute([$idem]);
                    $prev = $s->fetch();
                    if ($prev && $prev['ref'] !== '') { return ['dup' => true, 'ref' => $prev['ref'], 'token' => $prev['token']]; }
                }
            }
            if ($rec['slot']) {
                db()->prepare('SELECT day FROM company_day_locks WHERE day = ? FOR UPDATE')->execute([$rec['slot']['date']]);
                companyAssertSlotOpen($rec['slot'], true);
            }
            $ref = companyFormatRef($kind, $year, companySeqNext($kind, $year));
            $now = companyNow();
            $status = COMPANY_STAGES[$kind][0];
            $slot = $rec['slot'];
            db()->prepare('INSERT INTO company_submissions
                (kind, ref, token, status, lang, name, phone, email, gender, data, body, consent, slot_date, slot_start, slot_dur, created_at, updated_at)
                VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)')
                ->execute([$kind, $ref, $token, $status, $lang, $rec['name'], $rec['phone'], $rec['email'], $rec['gender'],
                           json_encode($rec['data'], JSON_UNESCAPED_UNICODE), $rec['text'], $rec['consent'] ? 1 : 0,
                           $slot['date'] ?? null, $slot['start'] ?? null, $slot['dur'] ?? null, $now, $now]);
            $id = (int)db()->lastInsertId();
            db()->prepare('INSERT INTO company_stages (submission_id, stage, at) VALUES (?,?,?)')->execute([$id, $status, $now]);
            if (!$stored) { $stored = companyStoreUploads($token, $uploads); }   // عند إعادة المحاولة بعد 40001 يكون الملف نُقل أصلًا فلا يُنقل ثانية
            $ins = db()->prepare('INSERT INTO company_files (submission_id, orig_name, stored_name, mime, size, created_at) VALUES (?,?,?,?,?,?)');
            foreach ($stored as $f) { $ins->execute([$id, $f['orig_name'], $f['stored_name'], $f['mime'], $f['size'], $now]); }
            if ($idem !== null) { db()->prepare('UPDATE company_idem SET ref = ?, token = ? WHERE key_hash = ?')->execute([$ref, $token, $idem]); }
            return ['id' => $id, 'ref' => $ref, 'status' => $status];
        });
    } catch (Throwable $e) {
        if ($stored) { companyDeleteStored($token, array_column($stored, 'stored_name')); }
        throw $e;
    }
    if (!empty($made['dup']) && $stored) { companyDeleteStored($token, array_column($stored, 'stored_name')); }   // نُقلت ملفات ثم تبيّن أن الطلب مكرر
    return $made + ['token' => $token];
}

/** يرد على الزائر فوراً ثم يُكمل السكربت في الخلفية (البريد). على LiteSpeed وPHP-FPM يُغلق الاتصال فعلاً */
function companyRespondThenContinue(array $data): void
{
    discardStrayOutput();
    $json = json_encode($data, JSON_UNESCAPED_UNICODE);
    http_response_code(200);
    header('Content-Length: ' . strlen($json));
    header('Connection: close');
    ignore_user_abort(true);   // قبل أي إخراج: لا ينقطع إرسال البريد إن أغلق الزائر الاتصال
    if (session_status() === PHP_SESSION_ACTIVE) { session_write_close(); }   // لا يحجز قفل الجلسة طلب الزائر التالي أثناء إرسال البريد
    echo $json;
    while (ob_get_level() > 0) { @ob_end_flush(); }
    flush();
    if (function_exists('fastcgi_finish_request')) { fastcgi_finish_request(); }
    elseif (function_exists('litespeed_finish_request')) { litespeed_finish_request(); }
}

/** عدد استشارات البريد المعلّقة (booked) */
function companyOpenConsults(string $email): int
{
    $s = db()->prepare("SELECT COUNT(*) FROM company_submissions WHERE kind = 'consult' AND status = ? AND email = ?");
    $s->execute([COMPANY_STAGES['consult'][0], $email]);
    return (int)$s->fetchColumn();
}

function companySubmit(string $kind, array $in): void
{
    $lang = companyLang();
    $rec = match ($kind) {
        'request' => companyValidateRequest($in),
        'consult' => companyValidateConsult($in),
        default   => companyValidateContact($in),
    };
    /* idem اختياري: يمنع تكرار المعاملة إن ضاع الرد وأعاد الزائر الإرسال */
    $idem = null;
    $rawIdem = companyStr($in, 'idem');
    if ($rawIdem !== '') {
        if (!preg_match('/^[A-Za-z0-9-]{16,64}$/D', $rawIdem)) { throw new CompanyError('bad_idem', 400, 'idem'); }
        $idem = hash('sha256', $kind . ':' . $rawIdem);
        if ($prev = companyIdemFind($idem)) { out(['ok' => true, 'ref' => $prev['ref'], 'token' => $prev['token']]); }
    }
    $uploads = companyCollectUploads($kind);
    if ($rec['slot']) {
        try { companyAssertSlotOpen($rec['slot']); }
        catch (CompanyError $e) {   // الموعد قد يكون حجزه هذا الطلب نفسه قبل لحظة
            if ($idem !== null && ($prev = companyIdemFind($idem))) { out(['ok' => true, 'ref' => $prev['ref'], 'token' => $prev['token']]); }
            throw $e;
        }
    }
    if ($kind === 'consult' && companyOpenConsults($rec['email']) >= COMPANY_MAX_OPEN_CONSULTS) { throw new CompanyError('consult_limit', 429); }
    try {
        companyRateOrFail('company_submit', COMPANY_SUBMIT_PER_HOUR, true);
        companyDayRateOrFail('company_email', $rec['email'], COMPANY_PER_EMAIL_DAY);
        companyDayRateOrFail('company_phone', $rec['phone'], COMPANY_PER_PHONE_DAY);
    } catch (CompanyError $e) {
        /* ضغطات متزامنة بالمفتاح نفسه (نقر مكرر): الأولى تُنشئ والبقية قد تصطدم بالحد قبل أن تنتهي الأولى،
         * فنمهلها قليلًا ثم نعيد نتيجتها بدل رفض يظنه الزائر فشلًا وهو قد نجح */
        if ($idem !== null && $e->errCode === 'rate_limited') {
            for ($i = 0; $i < 25; $i++) {
                if ($prev = companyIdemFind($idem)) { out(['ok' => true, 'ref' => $prev['ref'], 'token' => $prev['token']]); }
                usleep(200000);
            }
        }
        throw $e;
    }
    if ($uploads) { companyUploadRoot(); }   // يرمي 503 storage بدل عطل مبهم إن تعذّر المجلد
    try {
        $made = companyCreate($rec, $uploads, $lang, $idem);
    } catch (CompanyError $e) {
        throw $e;
    } catch (Throwable $e) {
        companyLog('CREATE', $e);
        throw new CompanyError('server', 500);
    }
    if (!empty($made['dup'])) { out(['ok' => true, 'ref' => $made['ref'], 'token' => $made['token']]); }
    $row = ['id' => $made['id'], 'kind' => $kind, 'ref' => $made['ref'], 'token' => $made['token'], 'lang' => $lang, 'name' => $rec['name'],
            'phone' => $rec['phone'], 'email' => $rec['email'], 'gender' => $rec['gender'], 'body' => $rec['text']];
    companyNotifyStaff($made['id'], $made['ref'], $kind, $rec['name'], companyNotifyDetail($kind, $rec['data'], $rec['slot']));
    companyRespondThenContinue(['ok' => true, 'ref' => $made['ref'], 'token' => $made['token']]);
    companyNotify($row, $rec['data'], $rec['slot'], array_map(fn($u) => ['orig_name' => $u['name'], 'size' => $u['size']], $uploads));
    exit;
}

function companyActionRequest(array $in): void { companySubmit('request', $in); }
function companyActionConsult(array $in): void { companySubmit('consult', $in); }
function companyActionContact(array $in): void { companySubmit('contact', $in); }

/* ---------- المواعيد ---------- */

function companyActionSlots(array $in): void
{
    $dur = companyDurMinutes($in['dur'] ?? null);
    if ($dur === null) { throw new CompanyError('bad_dur', 400, 'dur'); }
    $month = trim(companyStr($in, 'month'));
    if (!preg_match('/^[0-9]{4}-(0[1-9]|1[0-2])$/D', $month)) { throw new CompanyError('bad_month', 400, 'month'); }
    $days = companySlotsForMonth($month, $dur);
    out(['ok' => true, 'tz' => COMPANY_TZ, 'days' => $days ?: (object)[]]);
}

/* ---------- القراءة والتتبع ---------- */

function companyFilesOf(int $id): array
{
    $s = db()->prepare('SELECT id, orig_name, stored_name, mime, size FROM company_files WHERE submission_id = ? ORDER BY id');
    $s->execute([$id]);
    return $s->fetchAll();
}

/** مراحل الطلب بحالاتها وأوقاتها. آخر مرحلة تُعدّ منجزة متى بلغها الطلب */
function companyStagesView(array $row): array
{
    $keys = COMPANY_STAGES[$row['kind']];
    $s = db()->prepare('SELECT stage, at FROM company_stages WHERE submission_id = ?');
    $s->execute([$row['id']]);
    $at = array_column($s->fetchAll(), 'at', 'stage');
    $out = [];
    if ($row['status'] === COMPANY_CANCELLED) {   // لا مرحلة حالية: ما بلغه الطلب منجز والباقي لم يتحقق
        foreach ($keys as $k) { $out[] = ['key' => $k, 'state' => isset($at[$k]) ? 'done' : 'todo', 'at' => companyIso($at[$k] ?? null)]; }
        return $out;
    }
    $cur = (int)array_search($row['status'], $keys, true);
    foreach ($keys as $i => $k) {
        $state = $i < $cur ? 'done' : ($i === $cur ? ($i === count($keys) - 1 ? 'done' : 'current') : 'todo');
        $out[] = ['key' => $k, 'state' => $state, 'at' => $i <= $cur ? companyIso($at[$k] ?? null) : null];
    }
    return $out;
}

function companyJson(?string $json): array
{
    $v = $json === null || $json === '' ? null : json_decode($json, true);
    return is_array($v) ? $v : [];
}

function companySlotOf(array $row): ?array
{
    return $row['slot_date'] === null ? null : ['date' => $row['slot_date'], 'start' => (int)$row['slot_start'], 'dur' => (int)$row['slot_dur']];
}

/** الجوال مقنّعًا: رمز الدولة، وأول 4 أرقام، وآخر رقمين، والباقي نقاط. مثال: +966 5• ••• ••67 */
function companyMaskPhone(string $e164): string
{
    $d = preg_replace('/\D+/', '', $e164) ?? '';
    if (strlen($d) < 8) { return ''; }
    $cc = '';
    foreach (['880', '966', '971', '965', '974', '973', '968', '962', '964', '967', '249', '963', '961', '970', '212', '213', '216', '218', '222', '252', '253', '269', '251', '254', '977', '20', '90', '92', '91', '63', '62', '94', '44', '33', '49', '86', '60', '98', '1'] as $c) {
        if (str_starts_with($d, $c)) { $cc = $c; break; }
    }
    if ($cc === '') { $cc = substr($d, 0, 3); }
    $nat = substr($d, strlen($cc));
    $lead = max(0, 4 - strlen($cc));
    $n = strlen($nat);
    $shown = [];
    for ($i = 0; $i < $n; $i++) { $shown[] = ($i < $lead || $i >= $n - 2) ? $nat[$i] : '•'; }
    $groups = $n >= 7 ? [implode('', array_slice($shown, 0, 2)), implode('', array_slice($shown, 2, 3)), implode('', array_slice($shown, 5))] : [implode('', $shown)];   // الحروف لا البايتات: النقطة متعددة البايتات
    return '+' . $cc . ' ' . implode(' ', $groups);
}

/** البريد مقنّعًا: أول حرف من الاسم المحلي ثم نقاط، والنطاق كاملًا. مثال: a•••@gmail.com */
function companyMaskEmail(string $email): string
{
    $at = strrpos($email, '@');
    if ($at === false || $at < 1) { return ''; }
    return mb_substr(substr($email, 0, $at), 0, 1) . '•••' . substr($email, $at);
}

/** حقول العرض للمتتبّع: لا جوال ولا بريد كاملان أبدًا، بل نسختان مقنّعتان */
function companySummary(array $row, array $data): array
{
    $sum = companySummaryCore($row, $data);
    $ph = companyMaskPhone((string)($row['phone'] ?? '')); $em = companyMaskEmail((string)($row['email'] ?? ''));
    if ($ph !== '') { $sum['phone'] = $ph; }
    if ($em !== '') { $sum['email'] = $em; }
    return $sum;
}

function companySummaryCore(array $row, array $data): array
{
    $en = $row['lang'] === 'en';
    if ($row['kind'] === 'request') {
        $company = $en ? ($data['company_en'] ?? null) : ($data['company_ar'] ?? $data['company_en'] ?? null);
        $sum = ['service' => $data['service'] ?? null, 'capacity' => $data['capacity'] ?? null];
        foreach (['company' => $company, 'country' => $data['country'] ?? null, 'city' => $data['city'] ?? null] as $k => $v) {
            if ($v !== null && $v !== '') { $sum[$k] = $v; }   // الفرد بلا شركة ولا دولة ولا مدينة: لا مفاتيح فارغة
        }
        return $sum;
    }
    if ($row['kind'] === 'consult') {
        $slot = companySlotOf($row);
        return ['topic' => $data['topic'] ?? null, 'dur' => $data['dur'] ?? null, 'minutes' => $slot['dur'] ?? null,
                'date' => $slot['date'] ?? null, 'time' => $slot['start'] ?? null, 'tz' => COMPANY_TZ];
    }
    return ['type' => $data['type'] ?? null];
}

/** صف بالمرجع والرمز، أو null. المقارنة بزمن ثابت، وعدد المحاولات الفاشلة محدود لكل عنوان */
function companyFindByToken(string $ref, string $token): ?array
{
    $ref = strtoupper(trim($ref));
    $token = strtolower(trim($token));
    $row = null;
    if (preg_match('/^WSL-[RKC]-[0-9]{4}-[0-9]{4,}$/D', $ref) && preg_match('/^[a-f0-9]{32}$/D', $token)) {
        $s = db()->prepare('SELECT * FROM company_submissions WHERE ref = ? LIMIT 1');
        $s->execute([$ref]);
        $row = $s->fetch() ?: null;
    }
    if ($row !== null && hash_equals($row['token'], $token)) { return $row; }
    if (hitCounter('h:company_bad', companyIpKey(), date('Y-m-d H:00:00')) > COMPANY_BAD_TOKEN_HOUR) { throw new CompanyError('rate_limited', 429); }
    return null;
}

function companyRequireToken(array $in): array
{
    $row = companyFindByToken(companyStr($in, 'ref'), companyStr($in, 't') ?: companyStr($in, 'token'));
    if ($row === null) { throw new CompanyError('not_found', 404); }
    return $row;
}

function companyFileList(array $files): array
{
    $out = [];
    foreach ($files as $i => $f) { $out[] = ['n' => $i + 1, 'name' => $f['orig_name'], 'size' => (int)$f['size']]; }
    return $out;
}

function companyActionTrack(array $in): void
{
    $row = companyRequireToken($in);
    $data = companyJson($row['data']);
    out(['ok' => true, 'kind' => $row['kind'], 'ref' => $row['ref'], 'status' => $row['status'],
         'stages' => companyStagesView($row), 'summary' => ['name' => $row['name']] + companySummary($row, $data),
         'text' => $row['body'], 'files' => companyFileList(companyFilesOf((int)$row['id'])),
         'created_at' => companyIso($row['created_at'])]);
}

/** المرفق رقم n (يبدأ من 1) من ملفات الطلب بترتيب رفعها */
function companyPickFile(array $row, $n): array
{
    $files = companyFilesOf((int)$row['id']);
    $i = is_scalar($n) && preg_match('/^[0-9]{1,3}$/D', (string)$n) ? (int)$n - 1 : -1;
    if (!isset($files[$i])) { throw new CompanyError('not_found', 404); }
    return $files[$i];
}

function companyActionDownload(array $in): void
{
    $row = companyRequireToken($in);
    companyStreamFile($row['token'], companyPickFile($row, $in['n'] ?? null));
}

/* ---------- أوامر الفريق ---------- */

/** يغلق الجلسة (يحفظها ويحرر قفلها). يُستدعى بعد قراءة ما يلزم منها وقبل أي عمل بطيء كإرسال البريد */
function companyReleaseSession(): void
{
    if (session_status() === PHP_SESSION_ACTIVE) { session_write_close(); }
}

function companyRequireStaff(): array
{
    $u = currentUser();
    if (!$u) { throw new CompanyError('unauthorized', 401); }
    if (!in_array($u['role'], COMPANY_STAFF_ROLES, true)) { throw new CompanyError('forbidden', 403); }
    return $u;
}

function companyCsrfToken(): string
{
    if (empty($_SESSION['company_csrf'])) { $_SESSION['company_csrf'] = bin2hex(random_bytes(16)); }
    return $_SESSION['company_csrf'];
}

/** رمز CSRF من الترويسة X-CSRF-Token أو حقل csrf. يصدره staff_list ويطلبه كل أمر يغيّر شيئاً */
function companyCheckCsrf(array $in): void
{
    $given = (string)($_SERVER['HTTP_X_CSRF_TOKEN'] ?? companyStr($in, 'csrf'));
    $want = (string)($_SESSION['company_csrf'] ?? '');
    if ($want === '' || !hash_equals($want, $given)) { throw new CompanyError('bad_csrf', 403); }
}

function companyStaffItem(array $row, array $files): array
{
    return ['id' => (int)$row['id'], 'kind' => $row['kind'], 'ref' => $row['ref'], 'status' => $row['status'], 'lang' => $row['lang'],
            'name' => $row['name'], 'phone' => $row['phone'], 'email' => $row['email'], 'gender' => $row['gender'],
            'consent' => (bool)$row['consent'], 'data' => (object)companyJson($row['data']), 'text' => $row['body'],
            'slot' => companySlotOf($row), 'files' => companyFileList($files), 'stages' => companyStagesView($row),
            'created_at' => companyIso($row['created_at']), 'updated_at' => companyIso($row['updated_at'])];
}

function companyActionStaffList(array $in): void
{
    $u = companyRequireStaff();
    $csrf = companyCsrfToken(); companyReleaseSession();
    $where = []; $args = [];
    $kind = strtolower(companyStr($in, 'kind'));
    if ($kind !== '') {
        if (!isset(COMPANY_STAGES[$kind])) { throw new CompanyError('bad_action', 400, 'kind'); }
        $where[] = 'kind = ?'; $args[] = $kind;
    }
    $status = strtolower(companyStr($in, 'status'));
    if ($status !== '') { $where[] = 'status = ?'; $args[] = $status; }
    if (preg_match('/^[0-9]{1,9}$/D', companyStr($in, 'id'))) { $where[] = 'id = ?'; $args[] = (int)$in['id']; }
    $q = companyLine(companyStr($in, 'q'));
    if ($q !== '') {
        $like = '%' . strtr($q, ['\\' => '\\\\', '%' => '\\%', '_' => '\\_']) . '%';
        $where[] = '(ref LIKE ? OR name LIKE ? OR email LIKE ? OR phone LIKE ?)';
        array_push($args, $like, $like, $like, $like);
    }
    $sqlWhere = $where ? ' WHERE ' . implode(' AND ', $where) : '';
    $limit = max(1, min(100, (int)(companyStr($in, 'limit') ?: COMPANY_PAGE_SIZE)));
    $offset = max(0, (int)companyStr($in, 'offset'));
    $c = db()->prepare('SELECT COUNT(*) FROM company_submissions' . $sqlWhere);
    $c->execute($args);
    $total = (int)$c->fetchColumn();
    $s = db()->prepare('SELECT * FROM company_submissions' . $sqlWhere . ' ORDER BY created_at DESC, id DESC LIMIT ' . $limit . ' OFFSET ' . $offset);
    $s->execute($args);
    $items = [];
    foreach ($s->fetchAll() as $row) { $items[] = companyStaffItem($row, companyFilesOf((int)$row['id'])); }
    $counts = ['request' => 0, 'consult' => 0, 'contact' => 0];
    foreach (db()->query('SELECT kind, COUNT(*) c FROM company_submissions GROUP BY kind')->fetchAll() as $r) { $counts[$r['kind']] = (int)$r['c']; }
    out(['ok' => true, 'items' => $items, 'total' => $total, 'counts' => $counts, 'stages' => COMPANY_STAGES, 'csrf' => $csrf,
         'me' => ['name' => $u['name'], 'role' => $u['role']]]);
}

function companyActionStaffUpdate(array $in): void
{
    $u = companyRequireStaff();
    companyCheckCsrf($in);
    companyReleaseSession();   // الرمز قُرئ، والبريد لاحقًا بطيء: لا نمسك قفل الجلسة
    $ref = strtoupper(trim(companyStr($in, 'ref')));
    $req = strtolower(trim(companyStr($in, 'status')));
    $move = null;
    if (companyStr($in, 'date') !== '' || companyStr($in, 'time') !== '') {
        $date = trim(companyStr($in, 'date')); $time = trim(companyStr($in, 'time'));
        if (companyParseDate($date) === null) { throw new CompanyError('bad_date', 400, 'date'); }
        if (!preg_match('/^[0-9]{1,4}$/D', $time)) { throw new CompanyError('bad_time', 400, 'time'); }
        $move = ['date' => $date, 'start' => (int)$time];
        db()->prepare('INSERT IGNORE INTO company_day_locks (day) VALUES (?)')->execute([$date]);
    }
    $now = companyNow();
    /* كل الفحوص داخل المعاملة وعلى صف مقفول: تحديثان متزامنان لا يعتمد أحدهما على قراءة قديمة */
    $res = companyTx(function () use ($ref, $req, $move, $now) {
        if ($move) { db()->prepare('SELECT day FROM company_day_locks WHERE day = ? FOR UPDATE')->execute([$move['date']]); }
        $s = db()->prepare('SELECT * FROM company_submissions WHERE ref = ? LIMIT 1 FOR UPDATE');
        $s->execute([$ref]);
        $row = $s->fetch();
        if (!$row) { throw new CompanyError('not_found', 404); }
        $isConsult = $row['kind'] === 'consult';
        $keys = COMPANY_STAGES[$row['kind']];
        $oldStatus = $row['status'];
        $new = $req === '' && $move ? $oldStatus : $req;
        $isCancel = $new === COMPANY_CANCELLED;
        $idx = array_search($new, $keys, true);
        if (!$isCancel && $idx === false) { throw new CompanyError('bad_status', 400, 'status'); }
        if ($isCancel && !$isConsult) { throw new CompanyError('bad_status', 400, 'status'); }
        if ($oldStatus === COMPANY_CANCELLED && ($move || !$isCancel)) { throw new CompanyError('bad_status', 400, 'status'); }
        $oldSlot = companySlotOf($row); $newSlot = null;
        if ($move) {
            if (!$isConsult || $isCancel) { throw new CompanyError('bad_status', 400, 'status'); }
            $newSlot = ['date' => $move['date'], 'start' => $move['start'], 'dur' => $oldSlot['dur']];
            companyAssertStaffSlot($newSlot, true, null, (int)$row['id']);
            db()->prepare('UPDATE company_submissions SET slot_date = ?, slot_start = ?, slot_dur = ? WHERE id = ?')
                ->execute([$newSlot['date'], $newSlot['start'], $newSlot['dur'], $row['id']]);
        }
        if (!$isCancel) {
            $later = array_slice($keys, $idx + 1);
            if ($later) {
                db()->prepare('DELETE FROM company_stages WHERE submission_id = ? AND stage IN (' . implode(',', array_fill(0, count($later), '?')) . ')')
                    ->execute(array_merge([$row['id']], $later));
            }
            db()->prepare('INSERT IGNORE INTO company_stages (submission_id, stage, at) VALUES (?,?,?)')->execute([$row['id'], $new, $now]);
        }
        db()->prepare('UPDATE company_submissions SET status = ?, updated_at = ? WHERE id = ?')->execute([$new, $now, $row['id']]);
        $row['status'] = $new; $row['updated_at'] = $now;
        if ($newSlot) { $row['slot_date'] = $newSlot['date']; $row['slot_start'] = $newSlot['start']; $row['slot_dur'] = $newSlot['dur']; }
        return [$row, $oldStatus, $oldSlot, $newSlot, $isCancel, $isConsult];
    });
    [$row, $oldStatus, $oldSlot, $newSlot, $isCancel, $isConsult] = $res;
    $new = $row['status'];
    audit($u, 'company_status', $row['ref'], 'من ' . $oldStatus . ' إلى ' . $new . ($newSlot ? ' مع تعديل الموعد' : ''));
    /* بريد واحد لمقدّم الطلب بلغته المحفوظة، يجمع تغيّر الموعد والحالة معاً. لا بريد إن لم يتغير شيء */
    $event = $newSlot ? 'rescheduled' : ($new === $oldStatus ? null : ($isCancel ? 'cancelled' : ($isConsult && $new === 'confirmed' ? 'confirmed' : 'update')));
    if ($event) { companySendEvent($row, $event, $isConsult && $event !== 'update' ? companySlotOf($row) : null, $oldSlot, $newSlot && $new !== $oldStatus); }
    out(['ok' => true, 'item' => companyStaffItem($row, companyFilesOf((int)$row['id']))]);
}

function companyActionStaffDownload(array $in): void
{
    $u = companyRequireStaff();
    companyReleaseSession();
    $s = db()->prepare('SELECT * FROM company_submissions WHERE ref = ? LIMIT 1');
    $s->execute([strtoupper(trim(companyStr($in, 'ref')))]);
    $row = $s->fetch();
    if (!$row) { throw new CompanyError('not_found', 404); }
    $file = companyPickFile($row, $in['n'] ?? null);
    audit($u, 'company_download', $row['ref'], 'ملف رقم ' . (int)$in['n']);
    companyStreamFile($row['token'], $file);
}
