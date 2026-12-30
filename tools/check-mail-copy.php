<?php
/* يفحص sendMail() أمام خادم بريد وهمي على هذا الجهاز: النسخة (CC)، ورفضها، والرسالة الخاصة، ورأس الصفحة.
   لا قاعدة بيانات ولا config.php ولا بريد حقيقي.   php tools/check-mail-copy.php */
if (($argv[1] ?? '') === 'server') { mailStub(); exit; }

function mailStub(): void
{
    $server = stream_socket_server('tcp://127.0.0.1:0');
    echo stream_socket_get_name($server, false), "\n";
    for ($n = 0; $n < 5; $n++) {
        $c = stream_socket_accept($server, 15);
        $data = false; $auth = 0; $rcpt = 0; $seen = '';
        fwrite($c, "220 stub\r\n");
        while (($line = fgets($c)) !== false) {
            $seen .= $line; $line = rtrim($line, "\r\n");
            if ($data) { if ($line === '.') { fwrite($c, "250 ok\r\n"); break; } continue; }
            if ($auth > 0) { fwrite($c, --$auth > 0 ? "334 next\r\n" : "235 ok\r\n"); continue; }
            if ($line === 'AUTH LOGIN') { $auth = 2; fwrite($c, "334 user\r\n"); continue; }
            $data = $line === 'DATA';
            $rcpt += (int)str_starts_with($line, 'RCPT');
            // الاتصال الثالث يرفض المستلم الثاني، وهو عنوان النسخة
            $refuse = $n === 2 && $rcpt === 2 && str_starts_with($line, 'RCPT');
            fwrite($c, $refuse ? "550 no\r\n" : ($data ? "354 go\r\n" : "250 ok\r\n"));
        }
        fclose($c);
        echo base64_encode($seen), "\n";
    }
}

$proc = proc_open([PHP_BINARY, __FILE__, 'server'], [1 => ['pipe', 'w']], $pipes);
$port = (int)substr(strrchr(trim(fgets($pipes[1])), ':'), 1);
foreach (['SMTP_HOST' => '127.0.0.1', 'SMTP_PORT' => $port, 'SMTP_ENCRYPTION' => 'none', 'SMTP_USER' => 'u', 'SMTP_PASS' => 'p', 'SITE_URL' => 'https://example.sa',
          'MAIL_FROM' => 'no-reply@example.sa', 'MAIL_FROM_NAME' => 'x', 'MAIL_COPY_TO' => 'copy@example.sa'] as $k => $v) { define($k, $v); }
ini_set('error_log', '/dev/null');

require __DIR__ . '/../api/mail-template.php';
$source = file_get_contents(__DIR__ . '/../api/db.php');
$from = strpos($source, '/** إرسال بريد HTML');
eval(substr($source, $from, strpos($source, '/** «20 أكتوبر 2026»') - $from));

// تُقرأ كل رسالة بعد إرسالها، فلا يمتلئ أنبوب الخادم الوهمي وينتظر كلٌّ منهما الآخر
$sent = $mail = [];
foreach ([['a@example.sa', '<p>one</p>', []], ['a@example.sa', '<p>two</p>', ['copy' => true, 'reply_to' => 'visitor@example.sa']],
          ['a@example.sa', '<p>three</p>', ['copy' => true, 'reply_to' => "x@example.sa\r\nBcc: y@example.sa"]], ['Copy@example.sa', '<p>four</p>', ['copy' => true]],
          ['a@example.sa', str_repeat('ن', 4000), ['reply_to' => "\"a\\\nbcc:v@evil.sa,b\"@x.sa"]]] as [$to, $html, $options]) {
    $sent[] = sendMail($to, 's', $html, $options);
    $mail[] = base64_decode((string)fgets($pipes[1]));
}
$body = fn(string $m): string => base64_decode(substr($m, strpos($m, "\r\n\r\n") + 4));
proc_close($proc);

$rcpt = fn(string $m): int => substr_count($m, 'RCPT TO:');
$checks = [
    'الرسائل الخمس خرجت' => $sent === [true, true, true, true, true],
    'الرسالة الخاصة بلا نسخة' => $rcpt($mail[0]) === 1 && !str_contains($mail[0], 'copy@example.sa'),
    'النسخة تصل وتظهر في الترويسة' => $rcpt($mail[1]) === 2 && str_contains($mail[1], "\r\nCc: <copy@example.sa>\r\n"),
    'رفض النسخة لا يوقف الرسالة' => str_contains($body($mail[2]), '<p>three</p>') && !str_contains($mail[2], 'Cc:'),
    'الرد يصل إلى صاحب الرسالة' => str_contains($mail[1], "\r\nReply-To: visitor@example.sa\r\n"),
    'بريد رد غير صالح لا يدخل الترويسة' => !str_contains($mail[2], 'Bcc') && str_contains($mail[2], "\r\nReply-To: no-reply@example.sa\r\n"),
    'سطر جديد داخل بريد مقتبس لا يدخل الترويسة' => !str_contains($mail[4], 'evil.sa') && !sendMail("\"a\\\nb\"@x.sa", 's', 'x'),
    'النص الطويل بلا مسافات يصل كاملًا في أسطر قصيرة' => str_contains($body($mail[4]), str_repeat('ن', 4000)) && max(array_map('strlen', explode("\r\n", $mail[4]))) < 200,
    'رسالة المتابع نفسه بلا نسخة ثانية' => $rcpt($mail[3]) === 1,
    'رأس الصفحة يمنع قلب الألوان' => str_contains($body($mail[0]), '<meta name="color-scheme" content="light only">'),
    'كل رسالة تخرج بالقالب الموحد' => str_contains($body($mail[0]), '/images/mail/logo.png') && str_contains($body($mail[0]), '/images/mail/wave.png'),
    // الشبكة تحفظ الصورة برابطها، فتتغير بصمتها في الرابط متى تغيرت الصورة
    'رابط الموجة ببصمة صورتها' => str_contains($body($mail[0]), '/images/mail/wave.png?v=' . substr(md5_file(__DIR__ . '/../portal/public/images/mail/wave.png'), 0, 8) . '"'),
    'اسم المخاطَب يُرمَّز' => str_contains(mailPage('ar', 't', '<b>س</b>', ''), '&lt;b&gt;س&lt;/b&gt;'),
    'النسخة الإنجليزية بلا حرف عربي' => !preg_match('/\p{Arabic}/u', mailPage('en', 'Title', 'Hello Sara,',
        mailLine('Text', 'en') . mailFacts([['Total', mailMoney('10', 'en')]], 'en') . mailButton('https://example.sa', 'Open', 'en') . mailNote('Note', 'en'))),
    'الصفحة الكاملة لا تُغلَّف مرتين' => mailDocument('<!DOCTYPE html><html></html>') === '<!DOCTYPE html><html></html>',
];
foreach ($checks as $name => $ok) { echo $ok ? '✓ ' : '✗ ', $name, "\n"; }
exit(in_array(false, $checks, true) ? 1 : 0);
