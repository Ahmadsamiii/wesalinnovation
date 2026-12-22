<?php
/* ==========================================================================
 *  وصال: فحص الردود الجاهزة للتحيات (smallTalkReply في api/chat-shared.php
 *  وsmallTalk في index.html)
 *
 *  الاستخدام:
 *      php tools/check-smalltalk.php
 *
 *  التحية وحدها لها رد جاهز لا يستهلك رصيداً، والسؤال الذي يبدأ بتحية أو فيه كلمة
 *  مجاملة يصل النموذج ولا يُبتلع. ويتحقق أن الصفحة والخادم يحكمان بالحكم نفسه
 *  (يحتاج node، وبدونه يُفحص الخادم وحده). بلا قاعدة بيانات ولا مفتاح نموذج.
 * ========================================================================== */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("هذا السكربت يُشغَّل من الطرفية فقط.\n");
}
require_once __DIR__ . '/../api/chat-shared.php';

$fails = 0;
function check(string $name, bool $ok): void {
    global $fails;
    if (!$ok) $fails++;
    echo '  ' . ($ok ? '✓' : '✗') . " $name\n";
}

$greetings = ['السلام عليكم', 'السلام عليكم ورحمة الله وبركاته', 'السلام عليكم وصال، كيف الحال؟', 'سلام',
    'هلا', 'هلا والله', 'مرحبا', 'صباح الخير', 'مساء الخير يا وصال', 'كيف حالك؟', 'شلونك', 'شكرا', 'شكراً لك', 'شكراً 🌹',
    'الله يعطيك العافية', 'جزاك الله خير', 'مع السلامة', 'تصبح على خير', 'طيب', 'تمام', 'من أنت؟', 'مين انت', 'ساعدني',
    'أبغى مساعدة', 'كيف تساعدني؟', 'وش تقدر تسوي؟'];
$questions = ['السلام عليكم وصال، كيف الحال؟ ودي تساعدني في كيف أحصل على طلب إجازة من الاتش ار عندي في الدوام، لأن عندي عملية، أنا معاق وأبغى أسوي العملية.',
    'السلام عليكم، كيف أطلع بطاقة الإعاقة؟', 'مساء الخير أبغى موعد تأهيل', 'أبغى مساعدة مالية', 'ساعدني أطلع بطاقة الإعاقة',
    'شكرا وكيف أقدّم؟', 'متى تسلم الإعانة؟', 'بأي طريقة أقدّم؟', 'كم المدة بعد سنة من انتهاء البطاقة؟',
    'دحين كيف أقدر أقدّم على الإعانة، وفين أروح؟', 'وش حقوقي في العمل؟', 'السلام عليكم ' . str_repeat('هلا والله ', 200)];

echo "الخادم:\n";
foreach ($greetings as $g) check("تحية: $g", smallTalkReply($g) !== null);
foreach ($questions as $q) check('سؤال: ' . mb_substr($q, 0, 60), smallTalkReply($q) === null);

echo "\nالصفحة تطابق الخادم:\n";
$node = trim((string) shell_exec('command -v node 2>/dev/null'));
if ($node === '') {
    echo "  لم يُفحص: node غير مثبت\n";
} else {
    $html = file_get_contents(__DIR__ . '/../index.html');
    $a = strpos($html, 'function normAr(');
    $b = strpos($html, 'const KB=[', (int) $a);
    $all = array_merge($greetings, $questions);
    $js = substr($html, $a, $b - $a) . ';console.log(JSON.stringify(' . json_encode($all) . '.map(smallTalk)))';
    $tmp = tempnam(sys_get_temp_dir(), 'st');
    file_put_contents($tmp, $js);
    $got = json_decode((string) shell_exec(escapeshellarg($node) . ' ' . escapeshellarg($tmp)), true);
    unlink($tmp);
    check('الرد نفسه لكل الرسائل', $got === array_map('smallTalkReply', $all));
}

echo $fails ? "\n✗ فشل $fails\n" : "\n✓ كل الفحوص ناجحة\n";
exit($fails ? 1 : 0);
