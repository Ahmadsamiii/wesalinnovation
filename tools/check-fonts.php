<?php
/* ==========================================================================
 *  وصال — فحص تحميل الخطوط
 *
 *  الاستخدام:
 *      php tools/check-fonts.php
 *
 *  المتصفح لا يطلب وزن الخط إلا حين يظهر نص يستخدمه، فيظهر العنوان بخط الجهاز
 *  ثم يتبدّل أمام الزائر (كما حدث في «تسجيل الدخول»). لذلك القاعدة: كل خط معرَّف
 *  في صفحة (@font-face) يُحمَّل مسبقاً في رأسها:
 *      <link rel="preload" href="/fonts/…woff2" as="font" type="font/woff2" crossorigin>
 *  والوزن الذي لا تستخدمه الصفحة يُحذف تعريفه بدل تحميله.
 *
 *  يفحص كل صفحات الموقع تلقائياً، ومنها ما يُضاف لاحقاً، ويشغّله سير النشر قبل
 *  النشر فيوقفه عند المخالفة. لا يحتاج متصفحاً ولا قاعدة بيانات.
 * ========================================================================== */

if (PHP_SAPI !== 'cli') { http_response_code(403); exit("هذا السكربت يُشغَّل من الطرفية فقط.\n"); }

$root  = dirname(__DIR__);
$pages = array_merge(glob("$root/*.html"), glob("$root/homepage/*.html"), glob("$root/homepage/*/index.html"), glob("$root/homepage/en/index.html"), glob("$root/homepage/en/*/index.html"), glob("$root/mahfal/*.html"));
$fails = 0; $faces = 0;

foreach ($pages as $page) {
    $name = substr($page, strlen($root) + 1);
    // نطاق محفل جذره المجلد mahfal/
    $base = strpos($name, 'mahfal/') === 0 ? "$root/mahfal" : $root;
    $path = function (string $url, string $dir) use ($base): string {
        $url = preg_replace('/[?#].*$/', '', trim($url, " \"'"));
        $p = $url !== '' && $url[0] === '/' ? $base . $url : "$dir/$url";
        return realpath($p) ?: "غير موجود: $url";
    };
    $html = file_get_contents($page);
    $css  = [[$html, dirname($page)]];
    $pre  = [];
    preg_match_all('/<link\b[^>]*>/i', $html, $links);
    foreach ($links[0] as $l) {
        if (!preg_match('/\bhref=["\']([^"\']+)["\']/i', $l, $h)) continue;
        if (preg_match('/rel=["\']stylesheet["\']/i', $l) && !preg_match('#^(https?:)?//#', $h[1])) {
            $f = $path($h[1], dirname($page));
            if (is_file($f)) $css[] = [file_get_contents($f), dirname($f)];
        }
        if (preg_match('/rel=["\']preload["\']/i', $l) && preg_match('/as=["\']font["\']/i', $l)) {
            $f = $path($h[1], dirname($page));
            $pre[$f] = true;
            // بلا crossorigin يحمّل المتصفح الملف مرتين ولا يستفيد من الأولى
            if (stripos($l, 'crossorigin') === false) { $fails++; echo "  ✗ $name: تحميل مسبق بلا crossorigin: {$h[1]}\n"; }
            if (!is_file($f)) { $fails++; echo "  ✗ $name: $f\n"; }
        }
    }
    $used = [];
    foreach ($css as [$text, $dir]) {
        preg_match_all('/@font-face\s*\{([^}]*)\}/i', $text, $m);
        foreach ($m[1] as $body) {
            if (!preg_match('/url\(([^)]+\.woff2[^)]*)\)/i', $body, $u)) continue;
            $f = $path($u[1], $dir); $used[$f] = true; $faces++;
            if (!is_file($f)) { $fails++; echo "  ✗ $name: $f\n"; }
            elseif (!isset($pre[$f])) { $fails++; echo "  ✗ $name: خط معرَّف بلا تحميل مسبق، فيتأخر ظهوره: " . basename($f) . "\n"; }
        }
    }
    foreach (array_diff_key($pre, $used) as $f => $_) { $fails++; echo "  ✗ $name: تحميل مسبق لخط لا تعرّفه الصفحة: " . basename($f) . "\n"; }
}

if ($fails) { echo "✗ $fails مخالفة\n"; exit(1); }
echo "✓ كل الخطوط تُحمَّل مع بداية الصفحة ($faces خطاً في " . count($pages) . " صفحة)\n";
