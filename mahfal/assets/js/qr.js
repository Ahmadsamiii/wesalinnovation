/* مولّد رمز QR صغير بلا اعتماديات (ES5، سكربت كلاسيكي). يُصدّر window.MahfalQR. */
(function (root) {
  'use strict';

  var MAX_VERSION = 40;
  var N1_BASE = 3, N2_BLOCK = 3, N3_PATTERN = 40, N4_STEP = 10;

  // مستوى التصحيح: الفهرس هو رقم الإصدار (الصفر محجوز)
  var ECC_PER_BLOCK = {
    L: [0, 7, 10, 15, 20, 26, 18, 20, 24, 30, 18, 20, 24, 26, 30, 22, 24, 28, 30, 28, 28, 28, 28, 30, 30, 26, 28, 30, 30, 30, 30, 30, 30, 30, 30, 30, 30, 30, 30, 30, 30],
    M: [0, 10, 16, 26, 18, 24, 16, 18, 22, 22, 26, 30, 22, 22, 24, 24, 28, 28, 26, 26, 26, 26, 28, 28, 28, 28, 28, 28, 28, 28, 28, 28, 28, 28, 28, 28, 28, 28, 28, 28, 28],
    Q: [0, 13, 22, 18, 26, 18, 24, 18, 22, 20, 24, 28, 26, 24, 20, 30, 24, 28, 28, 26, 30, 28, 30, 30, 30, 30, 28, 30, 30, 30, 30, 30, 30, 30, 30, 30, 30, 30, 30, 30, 30],
    H: [0, 17, 28, 22, 16, 22, 28, 26, 26, 24, 28, 24, 28, 22, 24, 24, 30, 28, 28, 26, 28, 30, 24, 30, 30, 30, 30, 30, 30, 30, 30, 30, 30, 30, 30, 30, 30, 30, 30, 30, 30]
  };
  var BLOCKS = {
    L: [0, 1, 1, 1, 1, 1, 2, 2, 2, 2, 4, 4, 4, 4, 4, 6, 6, 6, 6, 7, 8, 8, 9, 9, 10, 12, 12, 12, 13, 14, 15, 16, 17, 18, 19, 19, 20, 21, 22, 24, 25],
    M: [0, 1, 1, 1, 2, 2, 4, 4, 4, 5, 5, 5, 8, 9, 9, 10, 10, 11, 13, 14, 16, 17, 17, 18, 20, 21, 23, 25, 26, 28, 29, 31, 33, 35, 37, 38, 40, 43, 45, 47, 49],
    Q: [0, 1, 1, 2, 2, 4, 4, 6, 6, 8, 8, 8, 10, 12, 16, 12, 17, 16, 18, 21, 20, 23, 23, 25, 27, 29, 34, 34, 35, 38, 40, 43, 45, 48, 51, 53, 56, 59, 62, 65, 68],
    H: [0, 1, 1, 2, 4, 4, 4, 5, 6, 8, 8, 11, 11, 16, 16, 18, 16, 19, 21, 25, 25, 25, 34, 30, 32, 35, 37, 40, 42, 45, 48, 51, 54, 57, 60, 63, 66, 70, 74, 77, 81]
  };
  var ECC_BITS = { L: 1, M: 0, Q: 3, H: 2 };

  /* ---------- UTF-8 يدويًا: TextEncoder غير متاح في المتصفحات القديمة ---------- */

  function pushCode(out, c) {
    if (c < 0x80) { out.push(c); }
    else if (c < 0x800) { out.push(0xc0 | c >> 6, 0x80 | c & 63); }
    else if (c < 0x10000) { out.push(0xe0 | c >> 12, 0x80 | c >> 6 & 63, 0x80 | c & 63); }
    else { out.push(0xf0 | c >> 18, 0x80 | c >> 12 & 63, 0x80 | c >> 6 & 63, 0x80 | c & 63); }
  }

  function utf8(s) {
    var out = [], i, c, d;
    for (i = 0; i < s.length; i++) {
      c = s.charCodeAt(i);
      if (c >= 0xd800 && c < 0xdc00 && i + 1 < s.length) {
        d = s.charCodeAt(i + 1);
        if (d >= 0xdc00 && d < 0xe000) { c = 0x10000 + ((c - 0xd800) << 10) + (d - 0xdc00); i++; }
      }
      if (c >= 0xd800 && c < 0xe000) { c = 0xfffd; } // نصف زوج بديل لا يُرمَّز
      pushCode(out, c);
    }
    return out;
  }

  /* ---------- سعة الإصدارات واختيار الأصغر ---------- */

  function rawModules(v) {
    var r = (16 * v + 128) * v + 64, a;
    if (v >= 2) {
      a = Math.floor(v / 7) + 2;
      r -= (25 * a - 10) * a - 55;
      if (v >= 7) { r -= 36; }
    }
    return r;
  }

  function dataCodewords(v, ecc) {
    return Math.floor(rawModules(v) / 8) - ECC_PER_BLOCK[ecc][v] * BLOCKS[ecc][v];
  }

  function countBits(v) { return v < 10 ? 8 : 16; }

  function pickVersion(len, ecc) {
    var v;
    for (v = 1; v <= MAX_VERSION; v++) {
      if (4 + countBits(v) + 8 * len <= 8 * dataCodewords(v, ecc)) { return v; }
    }
    throw new Error('QR: text too long');
  }

  /* ---------- تجميع البيانات (نمط البايت) ---------- */

  function putBits(bits, val, n) {
    var i;
    for (i = n - 1; i >= 0; i--) { bits.push((val >>> i) & 1); }
  }

  function bitsToBytes(bits) {
    var out = [], i, j, b;
    for (i = 0; i < bits.length; i += 8) {
      b = 0;
      for (j = 0; j < 8; j++) { b = (b << 1) | bits[i + j]; }
      out.push(b);
    }
    return out;
  }

  function buildData(bytes, v, ecc) {
    var bits = [], cap = dataCodewords(v, ecc) * 8, i, pad = 0xec;
    putBits(bits, 4, 4);
    putBits(bits, bytes.length, countBits(v));
    for (i = 0; i < bytes.length; i++) { putBits(bits, bytes[i], 8); }
    putBits(bits, 0, Math.min(4, cap - bits.length));
    putBits(bits, 0, (8 - bits.length % 8) % 8);
    while (bits.length < cap) { putBits(bits, pad, 8); pad ^= 0xec ^ 0x11; }
    return bitsToBytes(bits);
  }

  /* ---------- Reed-Solomon على GF(256) بكثير الحدود 0x11d ---------- */

  var EXP = [], LOG = [];
  (function () {
    var x = 1, i;
    for (i = 0; i < 255; i++) { EXP[i] = x; LOG[x] = i; x <<= 1; if (x & 256) { x ^= 0x11d; } }
    for (i = 255; i < 512; i++) { EXP[i] = EXP[i - 255]; }
  })();

  function gmul(a, b) { return a && b ? EXP[LOG[a] + LOG[b]] : 0; }

  function rsGenerator(deg) {
    var g = [], i, j, root = 1;
    for (i = 0; i < deg - 1; i++) { g.push(0); }
    g.push(1);
    for (i = 0; i < deg; i++) {
      for (j = 0; j < deg; j++) {
        g[j] = gmul(g[j], root);
        if (j + 1 < deg) { g[j] ^= g[j + 1]; }
      }
      root = gmul(root, 2);
    }
    return g;
  }

  function rsRemainder(data, gen) {
    var rem = [], i, k, f;
    for (i = 0; i < gen.length; i++) { rem.push(0); }
    for (i = 0; i < data.length; i++) {
      f = data[i] ^ rem.shift();
      rem.push(0);
      for (k = 0; k < gen.length; k++) { rem[k] ^= gmul(gen[k], f); }
    }
    return rem;
  }

  // تشابك الكتل: البيانات أولًا ثم التصحيح، بايتًا بايتًا عبر الكتل
  function interleave(blocks, eccLen) {
    var out = [], i, j, max = blocks[blocks.length - 1].d.length;
    for (i = 0; i < max; i++) {
      for (j = 0; j < blocks.length; j++) {
        if (i < blocks[j].d.length) { out.push(blocks[j].d[i]); }
      }
    }
    for (i = 0; i < eccLen; i++) {
      for (j = 0; j < blocks.length; j++) { out.push(blocks[j].e[i]); }
    }
    return out;
  }

  function addEcc(data, v, ecc) {
    var nb = BLOCKS[ecc][v], eb = ECC_PER_BLOCK[ecc][v];
    var raw = Math.floor(rawModules(v) / 8), nShort = nb - raw % nb;
    var shortLen = Math.floor(raw / nb), gen = rsGenerator(eb);
    var blocks = [], k = 0, i, len, dat;
    for (i = 0; i < nb; i++) {
      len = shortLen - eb + (i < nShort ? 0 : 1);
      dat = data.slice(k, k + len);
      k += len;
      blocks.push({ d: dat, e: rsRemainder(dat, gen) });
    }
    return interleave(blocks, eb);
  }

  /* ---------- المصفوفة: m = القيمة، f = وحدة وظيفية (لا تُقنَّع) ---------- */

  function newGrid(n) {
    var g = { n: n, m: [], f: [] }, y, x, rm, rf;
    for (y = 0; y < n; y++) {
      rm = []; rf = [];
      for (x = 0; x < n; x++) { rm.push(0); rf.push(0); }
      g.m.push(rm); g.f.push(rf);
    }
    return g;
  }

  function setFn(g, x, y, dark) {
    g.m[y][x] = dark ? 1 : 0;
    g.f[y][x] = 1;
  }

  function drawFinder(g, cx, cy) {
    var dx, dy, x, y, d;
    for (dy = -4; dy <= 4; dy++) {
      for (dx = -4; dx <= 4; dx++) {
        x = cx + dx; y = cy + dy;
        if (x >= 0 && x < g.n && y >= 0 && y < g.n) {
          d = Math.max(Math.abs(dx), Math.abs(dy));
          setFn(g, x, y, d !== 2 && d !== 4);
        }
      }
    }
  }

  function drawAlignment(g, cx, cy) {
    var dx, dy;
    for (dy = -2; dy <= 2; dy++) {
      for (dx = -2; dx <= 2; dx++) {
        setFn(g, cx + dx, cy + dy, Math.max(Math.abs(dx), Math.abs(dy)) !== 1);
      }
    }
  }

  function alignPositions(v) {
    var n = v * 4 + 17, count, step, res, pos;
    if (v === 1) { return []; }
    count = Math.floor(v / 7) + 2;
    step = v === 32 ? 26 : Math.ceil((v * 4 + 4) / (count * 2 - 2)) * 2;
    res = [6];
    for (pos = n - 7; res.length < count; pos -= step) { res.splice(1, 0, pos); }
    return res;
  }

  function drawAlignments(g, v) {
    var p = alignPositions(v), last = p.length - 1, i, j;
    for (i = 0; i <= last; i++) {
      for (j = 0; j <= last; j++) {
        // تُستثنى الزوايا الثلاث التي تقع عليها علامات الإيجاد
        if (!((i === 0 && j === 0) || (i === 0 && j === last) || (i === last && j === 0))) {
          drawAlignment(g, p[i], p[j]);
        }
      }
    }
  }

  function drawVersion(g, v) {
    var rem = v, i, bits, a, b, bit;
    if (v < 7) { return; }
    for (i = 0; i < 12; i++) { rem = (rem << 1) ^ ((rem >>> 11) * 0x1f25); }
    bits = (v << 12) | rem;
    for (i = 0; i < 18; i++) {
      bit = (bits >>> i) & 1;
      a = g.n - 11 + i % 3; b = Math.floor(i / 3);
      setFn(g, a, b, bit); setFn(g, b, a, bit);
    }
  }

  // معلومات الصيغة: BCH(15,5) ثم XOR بالقناع 0x5412
  function drawFormat(g, ecc, mask) {
    var data = (ECC_BITS[ecc] << 3) | mask, rem = data, n = g.n, i, bits;
    for (i = 0; i < 10; i++) { rem = (rem << 1) ^ ((rem >>> 9) * 0x537); }
    bits = ((data << 10) | rem) ^ 0x5412;
    function bit(k) { return (bits >>> k) & 1; }
    for (i = 0; i <= 5; i++) { setFn(g, 8, i, bit(i)); }
    setFn(g, 8, 7, bit(6)); setFn(g, 8, 8, bit(7)); setFn(g, 7, 8, bit(8));
    for (i = 9; i < 15; i++) { setFn(g, 14 - i, 8, bit(i)); }
    for (i = 0; i < 8; i++) { setFn(g, n - 1 - i, 8, bit(i)); }
    for (i = 8; i < 15; i++) { setFn(g, 8, n - 15 + i, bit(i)); }
    setFn(g, 8, n - 8, 1); // الوحدة الداكنة الثابتة
  }

  function drawFunctionPatterns(g, v, ecc) {
    var i, n = g.n;
    for (i = 0; i < n; i++) { setFn(g, 6, i, i % 2 === 0); setFn(g, i, 6, i % 2 === 0); }
    drawFinder(g, 3, 3); drawFinder(g, n - 4, 3); drawFinder(g, 3, n - 4);
    drawAlignments(g, v);
    drawFormat(g, ecc, 0);
    drawVersion(g, v);
  }

  /* ---------- وضع الكلمات بمسار الأعمدة المزدوجة المتعرج ---------- */

  function placePair(g, codes, right, pos) {
    var vert, j, x, y, up = ((right + 1) & 2) === 0;
    for (vert = 0; vert < g.n; vert++) {
      for (j = 0; j < 2; j++) {
        x = right - j;
        y = up ? g.n - 1 - vert : vert;
        if (!g.f[y][x] && pos < codes.length * 8) {
          g.m[y][x] = (codes[pos >>> 3] >>> (7 - (pos & 7))) & 1;
          pos++;
        }
      }
    }
    return pos;
  }

  function placeCodewords(g, codes) {
    var right, pos = 0;
    for (right = g.n - 1; right >= 1; right -= 2) {
      if (right === 6) { right = 5; } // عمود التوقيت يُتخطى
      pos = placePair(g, codes, right, pos);
    }
  }

  /* ---------- الأقنعة الثمانية والعقوبات ---------- */

  function maskHit(mask, x, y) {
    switch (mask) {
      case 0: return (x + y) % 2 === 0;
      case 1: return y % 2 === 0;
      case 2: return x % 3 === 0;
      case 3: return (x + y) % 3 === 0;
      case 4: return (Math.floor(x / 3) + Math.floor(y / 2)) % 2 === 0;
      case 5: return x * y % 2 + x * y % 3 === 0;
      case 6: return (x * y % 2 + x * y % 3) % 2 === 0;
      default: return ((x + y) % 2 + x * y % 3) % 2 === 0;
    }
  }

  // XOR: تطبيقه مرتين يُلغي أثره، فنجرّب كل قناع ثم نتراجع
  function applyMask(g, mask) {
    var x, y;
    for (y = 0; y < g.n; y++) {
      for (x = 0; x < g.n; x++) {
        if (!g.f[y][x] && maskHit(mask, x, y)) { g.m[y][x] ^= 1; }
      }
    }
  }

  var FINDER_A = [1, 0, 1, 1, 1, 0, 1, 0, 0, 0, 0];
  var FINDER_B = [0, 0, 0, 0, 1, 0, 1, 1, 1, 0, 1];

  function matchAt(line, i, pat) {
    var k;
    for (k = 0; k < pat.length; k++) { if (line[i + k] !== pat[k]) { return false; } }
    return true;
  }

  function runScore(len) { return len >= 5 ? N1_BASE + len - 5 : 0; }

  // N1 (تتابعات متماثلة) + N3 (نمط يشبه علامة الإيجاد) على سطر واحد
  function lineScore(line) {
    var s = 0, run = 1, i;
    for (i = 1; i < line.length; i++) {
      if (line[i] === line[i - 1]) { run++; } else { s += runScore(run); run = 1; }
    }
    s += runScore(run);
    for (i = 0; i + FINDER_A.length <= line.length; i++) {
      if (matchAt(line, i, FINDER_A) || matchAt(line, i, FINDER_B)) { s += N3_PATTERN; }
    }
    return s;
  }

  function column(g, x) {
    var col = [], y;
    for (y = 0; y < g.n; y++) { col.push(g.m[y][x]); }
    return col;
  }

  function blockScore(g) {
    var s = 0, x, y, m = g.m;
    for (y = 0; y < g.n - 1; y++) {
      for (x = 0; x < g.n - 1; x++) {
        if (m[y][x] === m[y][x + 1] && m[y][x] === m[y + 1][x] && m[y][x] === m[y + 1][x + 1]) {
          s += N2_BLOCK;
        }
      }
    }
    return s;
  }

  function balanceScore(g) {
    var dark = 0, total = g.n * g.n, x, y;
    for (y = 0; y < g.n; y++) { for (x = 0; x < g.n; x++) { dark += g.m[y][x]; } }
    return (Math.ceil(Math.abs(dark * 20 - total * 10) / total) - 1) * N4_STEP;
  }

  function penalty(g) {
    var s = 0, i;
    for (i = 0; i < g.n; i++) { s += lineScore(g.m[i]) + lineScore(column(g, i)); }
    return s + blockScore(g) + balanceScore(g);
  }

  function chooseMask(g, ecc) {
    var best = 0, bestScore = Infinity, mask, score;
    for (mask = 0; mask < 8; mask++) {
      applyMask(g, mask);
      drawFormat(g, ecc, mask);
      score = penalty(g);
      if (score < bestScore) { bestScore = score; best = mask; }
      applyMask(g, mask);
    }
    return best;
  }

  /* ---------- الواجهة ---------- */

  function normEcc(e) {
    e = String(e || 'M').toUpperCase();
    return ECC_BITS.hasOwnProperty(e) ? e : 'M';
  }

  function encode(text, ecc) {
    var bytes = utf8(String(text == null ? '' : text));
    var v = pickVersion(bytes.length, ecc);
    var g = newGrid(v * 4 + 17), mask;
    drawFunctionPatterns(g, v, ecc);
    placeCodewords(g, addEcc(buildData(bytes, v, ecc), v, ecc));
    mask = chooseMask(g, ecc);
    applyMask(g, mask);
    drawFormat(g, ecc, mask);
    return g;
  }

  function matrix(text, opts) {
    var g = encode(text, normEcc(opts && opts.ecc)), out = [], y, x, row;
    for (y = 0; y < g.n; y++) {
      row = [];
      for (x = 0; x < g.n; x++) { row.push(g.m[y][x] === 1); }
      out.push(row);
    }
    return out;
  }

  // اللون يدخل في سمة SVG، فنُبقي المحارف الآمنة فقط
  function safeColor(c, fallback) {
    c = typeof c === 'string' ? c.replace(/[^#\w(),.% -]/g, '') : '';
    return c || fallback;
  }

  // كل تتابع أفقي من الوحدات الداكنة مستطيل واحد في المسار
  function rowPath(row, y, margin) {
    var d = '', x = 0, start;
    while (x < row.length) {
      if (!row[x]) { x++; continue; }
      start = x;
      while (x < row.length && row[x]) { x++; }
      d += 'M' + (start + margin) + ' ' + (y + margin) + 'h' + (x - start) + 'v1h-' + (x - start) + 'z';
    }
    return d;
  }

  function svg(text, opts) {
    var o = opts || {}, m = matrix(text, o), y, d = '', size;
    var margin = Math.max(0, Math.floor(Number(o.margin == null ? 4 : o.margin)) || 0);
    for (y = 0; y < m.length; y++) { d += rowPath(m[y], y, margin); }
    size = m.length + margin * 2;
    return '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 ' + size + ' ' + size +
      '" shape-rendering="crispEdges"><rect width="' + size + '" height="' + size +
      '" fill="' + safeColor(o.light, '#ffffff') + '"/><path fill="' +
      safeColor(o.dark, '#20134f') + '" d="' + d + '"/></svg>';
  }

  root.MahfalQR = { svg: svg, matrix: matrix };
})(typeof window !== 'undefined' ? window : this);
