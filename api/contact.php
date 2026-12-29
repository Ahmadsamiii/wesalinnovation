<?php
require_once __DIR__ . '/db.php';
rateLimit('contact', 6);

$in      = body();
$name    = clean($in['name'] ?? '', 80);
$email   = mb_strtolower(clean($in['email'] ?? '', 120));
$subject = clean($in['subject'] ?? '', 120);
$message = clean($in['message'] ?? '', 4000);

if (mb_strlen($name) < 3)                       fail('اكتب اسمك كاملاً.');
if (!filter_var($email, FILTER_VALIDATE_EMAIL)) fail('اكتب بريداً إلكترونياً صحيحاً لنتمكن من الرد عليك.');
if ($subject === '')                            fail('اختر موضوع الرسالة.');
if (mb_strlen($message) < 10)                   fail('اكتب رسالتك بتفصيل أكثر.');

try {
    db()->prepare('INSERT INTO messages (name,email,subject,message,ip,created_at) VALUES (?,?,?,?,?,NOW())')
        ->execute([$name, $email, $subject, $message, $_SERVER['REMOTE_ADDR'] ?? '']);
} catch (Throwable $e) {
    fail(APP_DEBUG ? $e->getMessage() : 'تعذّر حفظ رسالتك. حاول مرة أخرى.', 500);
}

// يُرد على الزائر أولًا، ثم يُرسل الإشعار. الرد على الإشعار يصل إلى صاحب الرسالة
respondThenContinue(['ok' => true, 'message' => 'وصلتنا رسالتك. نرد عليك خلال يوم عمل واحد.']);
$e = fn(string $v): string => nl2br(htmlspecialchars($v, ENT_QUOTES, 'UTF-8'));
$html = '<div dir="rtl" style="font-family:Tahoma,Arial,sans-serif;line-height:1.8;color:#20134f">'
      . "<p>الاسم: {$e($name)}<br>البريد: {$e($email)}<br>الموضوع: {$e($subject)}</p><p>{$e($message)}</p></div>";
sendMail(CONTACT_TO, 'رسالة جديدة من ' . SITE_NAME . ': ' . $subject, $html, ['copy' => true, 'reply_to' => $email]);
