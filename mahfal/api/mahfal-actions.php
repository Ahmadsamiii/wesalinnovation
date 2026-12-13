<?php
/* إجراءات محفل: create وget وupdate وfile وdecide. كل إجراء يتحقق ثم يكتب ثم يرسل البريد ثم يردّ. */
if (!defined('MAHFAL_API')) { http_response_code(404); exit; }

/** الحقل الفخ: يملؤه الآلي ولا يراه الإنسان. نردّ بنجاح شكلي بلا حفظ ولا بريد */
function mfHoneypot(array $in): void
{
    if (trim((string)($in['website'] ?? '')) === '') { return; }
    $token = bin2hex(random_bytes(16));
    out(['ok' => true, 'ref' => mfRef(random_int(10000, 99999)), 'token' => $token, 'status' => 'received', 'links' => mfLinks($token, mfLang())]);
}

/** كتابة الإنشاء كلها أو لا شيء: الصف والملفات والعرض في معاملة واحدة */
function mfPersistNew(array $rec, array $uploads): array
{
    $stored = [];
    $made = null;
    db()->beginTransaction();
    try {
        $made = mfInsertRow($rec);
        $stored = mfStoreUploads($made['token'], $uploads);
        mfInsertFiles($made['id'], $stored);
        [$quote, $status] = mfPlanQuote($rec, $made['ref'], null);
        mfSaveQuote($made['id'], $quote, $status);
        db()->commit();
    } catch (Throwable $e) {
        if (db()->inTransaction()) { db()->rollBack(); }
        if ($made) { mfDeleteStored($made['token'], array_column($stored, 'stored_name')); }
        error_log('MAHFAL_CREATE_FAIL: ' . get_class($e) . ' ' . $e->getMessage());
        mfFail('server', 500);
    }
    return $made + ['status' => $status];
}

function mfActionCreate(array $in): void
{
    mfHoneypot($in);
    if (!mfRate('mahfal_busy', MAHFAL_BUSY_PER_MINUTE, false)) { mfFail('rate_busy', 429); }
    $rec = mfValidateRequest($in, mfLang());
    $uploads = mfCollectUploads(MAHFAL_MAX_FILES);
    if (!mfRate('mahfal_create', MAHFAL_CREATE_PER_HOUR, true)) { mfFail('rate_create', 429); }
    $made = mfPersistNew($rec, $uploads);
    mfNotify('created', mfContext($made['id'], false));
    out(['ok' => true, 'ref' => $made['ref'], 'token' => $made['token'], 'status' => $made['status'], 'links' => mfLinks($made['token'], mfLang())]);
}

function mfActionGet(array $in): void
{
    $row = mfRequireRow($in);
    $given = $in['lang'] ?? '';
    $lang = in_array($given, ['ar', 'en'], true) ? $given : $row['lang'];
    out(['ok' => true] + mfPublicView($row, mfFilesOf((int)$row['id']), $lang));
}

/** معرّفات الملفات المراد حذفها: ما يخص هذا الطلب فقط، وغيره يُتجاهل بصمت */
function mfRemovalIds($in, array $files): array
{
    $mine = array_map(fn($f) => (int)$f['id'], $files);
    $want = array_map('intval', mfList($in['remove_files'] ?? []));
    return array_values(array_intersect($want, $mine));
}

/** تعديل الصف والملفات والعرض في معاملة، مع قفل الصف للتأكد أن الحالة ما زالت تسمح */
function mfPersistUpdate(array $row, array $rec, array $change): array
{
    $stored = [];
    $result = ['quote_changed' => false];
    db()->beginTransaction();
    try {
        if (!in_array(mfLockStatus((int)$row['id']), MAHFAL_EDITABLE, true)) {
            db()->rollBack();
            mfFail('locked', 409);
        }
        mfUpdateRow((int)$row['id'], $rec);
        $stored = mfStoreUploads($row['token'], $change['uploads']);
        mfInsertFiles((int)$row['id'], $stored);
        mfRemoveFileRows((int)$row['id'], $change['remove']);
        [$quote, $status, $result['quote_changed']] = mfPlanQuote($rec, $row['ref'], $row);
        mfSaveQuote((int)$row['id'], $quote, $status);
        db()->commit();
    } catch (Throwable $e) {
        if (db()->inTransaction()) { db()->rollBack(); }
        mfDeleteStored($row['token'], array_column($stored, 'stored_name'));
        error_log('MAHFAL_UPDATE_FAIL: ' . get_class($e) . ' ' . $e->getMessage());
        mfFail('server', 500);
    }
    return $result;
}

function mfRemoveFileRows(int $requestId, array $ids): void
{
    $del = db()->prepare('DELETE FROM mahfal_files WHERE id=? AND request_id=?');
    foreach ($ids as $id) { $del->execute([$id, $requestId]); }
}

function mfActionUpdate(array $in): void
{
    $row = mfRequireRow($in);
    if (!in_array($row['status'], MAHFAL_EDITABLE, true)) { mfFail('locked', 409); }
    if (!mfRate('mahfal_update', MAHFAL_CREATE_PER_HOUR * 3, true)) { mfFail('rate_create', 429); }
    $rec = mfValidateRequest($in, $row['lang']);
    $files = mfFilesOf((int)$row['id']);
    $remove = mfRemovalIds($in, $files);
    $uploads = mfCollectUploads(MAHFAL_MAX_FILES - (count($files) - count($remove)));
    $result = mfPersistUpdate($row, $rec, ['uploads' => $uploads, 'remove' => $remove]);
    $removed = array_values(array_filter($files, fn($f) => in_array((int)$f['id'], $remove, true)));
    mfDeleteStored($row['token'], array_column($removed, 'stored_name'));
    mfNotify('updated', mfContext((int)$row['id'], $result['quote_changed']));
    out(['ok' => true, 'ref' => $row['ref'], 'status' => mfRowById((int)$row['id'])['status'], 'links' => mfLinks($row['token'], mfLang())]);
}

function mfActionFile(array $in): void
{
    $row = mfRequireRow($in);
    $s = db()->prepare('SELECT orig_name, stored_name FROM mahfal_files WHERE id=? AND request_id=? LIMIT 1');
    $s->execute([(int)($in['file_id'] ?? $in['id'] ?? 0), $row['id']]);
    $file = $s->fetch();
    if (!$file) { mfFail('not_found', 404); }
    mfStreamFile($row['token'], $file);
}

/** يتحقق مدخلات القرار ويعيد [approve|decline، السبب أو null، الملاحظة] */
function mfValidDecision(array $in): array
{
    $decision = (string)($in['decision'] ?? '');
    if (!in_array($decision, ['approve', 'decline'], true)) { mfFail('decision', 400, 'decision'); }
    $rawNote = is_scalar($in['note'] ?? null) ? trim((string)$in['note']) : '';
    if (mb_strlen($rawNote) > 1000) { mfFail('note', 400, 'note'); }
    $reason = null;
    if ($decision === 'decline') {
        $reason = (string)($in['reason'] ?? '');
        if (!in_array($reason, MAHFAL_DECLINE_REASONS, true)) { mfFail('reason', 400, 'reason'); }
    }
    return [$decision, $reason, clean($rawNote, 1000)];
}

/** القرار نهائي: UPDATE مشروط بالحالة داخل معاملة بصف مقفول، فلا يمرّ قراران معاً */
function mfPersistDecision(array $row, array $decision): void
{
    [$verdict, $reason, $note] = $decision;
    db()->beginTransaction();
    $status = mfLockStatus((int)$row['id']);
    if ($status === 'received') { db()->rollBack(); mfFail('no_quote', 409); }
    if ($status !== 'quoted') { db()->rollBack(); mfFail('already_decided', 409); }
    db()->prepare('UPDATE mahfal_requests SET status=?, decision_reason=?, decision_note=?, decided_at=?, updated_at=? WHERE id=?')
        ->execute([$verdict === 'approve' ? 'approved' : 'declined', $reason, $note === '' ? null : $note, mfNow(), mfNow(), $row['id']]);
    db()->commit();
}

function mfActionDecide(array $in): void
{
    $row = mfRequireRow($in);
    $decision = mfValidDecision($in);
    if ($row['status'] === 'received' || !mfJsonDecode($row['quote'])) { mfFail('no_quote', 409); }
    if ($row['status'] !== 'quoted') { mfFail('already_decided', 409); }
    mfPersistDecision($row, $decision);
    $fresh = mfContext((int)$row['id'], false);
    mfNotify($decision[0] === 'approve' ? 'approved' : 'declined', $fresh);
    out(['ok' => true, 'ref' => $row['ref'], 'status' => $fresh['row']['status'], 'decision' => mfPublicDecision($fresh['row'], mfLang())]);
}
