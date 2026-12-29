<?php
/* يفحص sendMail() أمام خادم بريد وهمي على هذا الجهاز: النسخة (CC)، ورفضها، والرسالة الخاصة، ورأس الصفحة.
   لا قاعدة بيانات ولا config.php ولا بريد حقيقي.   php tools/check-mail-copy.php */
if (($argv[1] ?? '') === 'server') { mailStub(); exit; }

function mailStub(): void
{
    $server = stream_socket_server('tcp://127.0.0.1:0');
    echo stream_socket_get_name($server, false), "\n";
    for ($n = 0; $n < 4; $n++) {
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

$source = file_get_contents(__DIR__ . '/../api/db.php');
$from = strpos($source, '/** إرسال بريد HTML');
eval(substr($source, $from, strpos($source, '/** «20 أكتوبر 2026»') - $from));

$sent = [sendMail('a@example.sa', 's', '<p>one</p>'), sendMail('a@example.sa', 's', '<p>two</p>', true),
         sendMail('a@example.sa', 's', '<p>three</p>', true), sendMail('Copy@example.sa', 's', '<p>four</p>', true)];
$mail = array_map(fn() => base64_decode((string)fgets($pipes[1])), $sent);
proc_close($proc);

$rcpt = fn(string $m): int => substr_count($m, 'RCPT TO:');
$checks = [
    'الرسائل الأربع خرجت' => $sent === [true, true, true, true],
    'الرسالة الخاصة بلا نسخة' => $rcpt($mail[0]) === 1 && !str_contains($mail[0], 'copy@example.sa'),
    'النسخة تصل وتظهر في الترويسة' => $rcpt($mail[1]) === 2 && str_contains($mail[1], "\r\nCc: <copy@example.sa>\r\n"),
    'رفض النسخة لا يوقف الرسالة' => str_contains($mail[2], '<p>three</p>') && !str_contains($mail[2], 'Cc:'),
    'رسالة المتابع نفسه بلا نسخة ثانية' => $rcpt($mail[3]) === 1,
    'رأس الصفحة يمنع قلب الألوان' => str_contains($mail[0], '<meta name="color-scheme" content="light only">'),
    'الصفحة الكاملة لا تُغلَّف مرتين' => mailDocument('<!DOCTYPE html><html></html>') === '<!DOCTYPE html><html></html>',
];
foreach ($checks as $name => $ok) { echo $ok ? '✓ ' : '✗ ', $name, "\n"; }
exit(in_array(false, $checks, true) ? 1 : 0);
