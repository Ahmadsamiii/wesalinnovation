#!/usr/bin/env python3
"""يبني بيانات خط ثمانية التي يقرؤها كاتب ملفات PDF في البوابة (app/Support/Pdf).

أداة تطوير لا تعمل على الخادم. تحتاج fontTools وbrotli وPillow، وتُشغَّل عند تغيّر ملفات الخط وحدها:

    python3 portal/tools/pdf-fonts.py

المخرجات في resources/pdf:
  thmanyah-<الوزن>.cff   رسوم الحروف بعد القص، تُضمَّن في ملف PDF كما هي
  thmanyah-<الوزن>.php   العروض ومواضع التشكيل وضبط المسافات لكل وزن
  shaping.php            ما تشترك فيه الأوزان: رقم الرسم لكل حرف، والأشكال، والحروف المدمجة
  logo.bin               الشعار جاهزًا للتضمين، فلا يُفك ضغطه في كل ملف
"""
import argparse
import re
import struct
import sys
import zlib
from pathlib import Path

from fontTools import subset
from fontTools.ttLib import TTFont

import pdf_glyphs

PORTAL = Path(__file__).resolve().parent.parent
FONTS = PORTAL / 'public/fonts'
OUT = PORTAL / 'resources/pdf'
WEIGHTS = {400: 'Regular', 500: 'Medium', 700: 'Bold', 900: 'Black'}
# الوزن الذي تُصغَّر منه الأرقام المرفوعة لكل وزن.
HEAVIER = {400: 'Medium', 500: 'Bold', 700: 'Black', 900: 'Black'}
FEATURES = ['ccmp', 'locl', 'init', 'medi', 'fina', 'rlig', 'liga', 'curs', 'kern', 'mark', 'mkmk']
FORMS = ['init', 'medi', 'fina']
EMPTY_GLYPH = b'\x0e'
# أشكال العرض العربية تأتي من جداول الخط نفسه، فلا تُطلب بأرقامها.
SKIPPED = [(0x0000, 0x001F), (0xFB00, 0xFFFF)]


def subset_font(path):
    font = TTFont(path)
    options = subset.Options()
    options.layout_features = FEATURES
    options.notdef_outline = True
    options.hinting = False
    options.glyph_names = True
    options.desubroutinize = True
    worker = subset.Subsetter(options)
    wanted = [c for c in font.getBestCmap() if not any(a <= c <= b for a, b in SKIPPED)]
    worker.populate(unicodes=wanted)
    worker.subset(font)
    return font


class Exporter:
    """يحوّل جداول GSUB وGPOS إلى مصفوفات قصيرة. رقم الرسم يحل محل اسمه."""

    def __init__(self, font):
        self.font = font
        self.gid = font.getReverseGlyphMap()
        self.sets = {}

    def set_id(self, coverage):
        key = tuple(sorted(self.gid[g] for g in coverage.glyphs))
        return self.sets.setdefault(key, len(self.sets))

    def feature_lookups(self, table, tags):
        table = self.font[table].table
        found = {}
        for record in table.FeatureList.FeatureRecord:
            if record.FeatureTag in tags:
                found.setdefault(record.FeatureTag, set()).update(record.Feature.LookupListIndex)
        return {tag: sorted(ids) for tag, ids in found.items()}

    def lookup(self, lookup):
        assert not lookup.LookupFlag & ~0x9, 'علم غير مدعوم'
        rows = [getattr(s, 'ExtSubTable', s) for s in lookup.SubTable]
        kind = type(rows[0]).__name__
        return [kind, bool(lookup.LookupFlag & 8), getattr(self, kind)(rows)]

    def SingleSubst(self, rows):
        return {self.gid[a]: self.gid[b] for row in rows for a, b in row.mapping.items()}

    def LigatureSubst(self, rows):
        out = {}
        for row in rows:
            for first, items in row.ligatures.items():
                out.setdefault(self.gid[first], []).extend(
                    [[self.gid[c] for c in item.Component], self.gid[item.LigGlyph]] for item in items)
        return out

    def chain(self, rows, records):
        """القواعد مفهرسة بأول رسم، فلا تُجرَّب كلها على كل حرف."""
        out = {}
        for row in rows:
            assert row.Format == 3
            rule = [[self.set_id(c) for c in row.BacktrackCoverage],
                    [self.set_id(c) for c in row.InputCoverage[1:]],
                    [self.set_id(c) for c in row.LookAheadCoverage],
                    [[r.SequenceIndex, r.LookupListIndex] for r in getattr(row, records)]]
            for glyph in row.InputCoverage[0].glyphs:
                out.setdefault(self.gid[glyph], []).append(rule)
        return out

    def ChainContextSubst(self, rows):
        return self.chain(rows, 'SubstLookupRecord')

    def ChainContextPos(self, rows):
        return self.chain(rows, 'PosLookupRecord')

    @staticmethod
    def value(value):
        if value is None:
            return [0, 0]
        assert not (getattr(value, 'YPlacement', 0) or getattr(value, 'YAdvance', 0))
        return [getattr(value, 'XAdvance', 0) or 0, getattr(value, 'XPlacement', 0) or 0]

    def SinglePos(self, rows):
        out = {}
        for row in rows:
            for i, glyph in enumerate(row.Coverage.glyphs):
                value = row.Value if row.Format == 1 else row.Value[i]
                placed = [getattr(value, n, 0) or 0 for n in ('XAdvance', 'XPlacement', 'YPlacement')]
                out.setdefault(self.gid[glyph], placed)
        return out

    def PairPos(self, rows):
        return [self.pair_glyphs(r) if r.Format == 1 else self.pair_classes(r) for r in rows]

    def pair_glyphs(self, row):
        assert not row.ValueFormat2
        table = {}
        for glyph, pairs in zip(row.Coverage.glyphs, row.PairSet):
            table[self.gid[glyph]] = {self.gid[p.SecondGlyph]: self.value(p.Value1) for p in pairs.PairValueRecord}
        return ['glyphs', table]

    def pair_classes(self, row):
        assert not row.ValueFormat2
        first = {self.gid[g]: row.ClassDef1.classDefs.get(g, 0) for g in row.Coverage.glyphs}
        second = {self.gid[g]: c for g, c in row.ClassDef2.classDefs.items()}
        matrix = {}
        for i, record in enumerate(row.Class1Record):
            cells = {j: self.value(c.Value1) for j, c in enumerate(record.Class2Record)}
            matrix[i] = {j: v for j, v in cells.items() if v != [0, 0]}
        return ['classes', first, second, matrix]

    def marks(self, coverage, array):
        return {self.gid[g]: [r.Class, r.MarkAnchor.XCoordinate, r.MarkAnchor.YCoordinate]
                for g, r in zip(coverage.glyphs, array.MarkRecord)}

    def bases(self, coverage, records, field):
        out = {}
        for glyph, record in zip(coverage.glyphs, records):
            anchors = enumerate(getattr(record, field))
            out[self.gid[glyph]] = {i: [a.XCoordinate, a.YCoordinate] for i, a in anchors if a}
        return out

    def MarkBasePos(self, rows):
        return [[self.marks(r.MarkCoverage, r.MarkArray),
                 self.bases(r.BaseCoverage, r.BaseArray.BaseRecord, 'BaseAnchor')] for r in rows]

    def MarkMarkPos(self, rows):
        return [[self.marks(r.Mark1Coverage, r.Mark1Array),
                 self.bases(r.Mark2Coverage, r.Mark2Array.Mark2Record, 'Mark2Anchor')] for r in rows]

    def table(self, tag):
        return {i: self.lookup(l) for i, l in enumerate(self.font[tag].table.LookupList.Lookup)}


def readable(cmap, gsub):
    """نص كل رسم كما يُنسخ من الملف: يُتتبَّع من الحرف إلى أشكاله ودمجه وبدائله."""
    text = {}
    for char, glyph in sorted(cmap.items()):
        text.setdefault(glyph, chr(char))
    known = 0
    while known != len(text):
        known = len(text)
        for kind, _, body in gsub.values():
            if kind == 'SingleSubst':
                for source, target in body.items():
                    if source in text:
                        text.setdefault(target, text[source])
            elif kind == 'LigatureSubst':
                for first, items in body.items():
                    for rest, target in items:
                        if all(part in text for part in (first, *rest)):
                            text.setdefault(target, ''.join(text[part] for part in (first, *rest)))
    return text


def ghost_marks(marks, text, first):
    """رسم فارغ لكل علامة تشكيل يحمل نصها داخل الكلمة، والعلامة المرئية تُرسم بعدها بلا نص.

    برامج القراءة تقتطع العلامة المرفوعة عن السطر من كلمتها، فتخرج الكلمة مقطوعة عند النسخ والبحث.
    """
    ghosts, slots = {}, {}
    for glyph in sorted(marks):
        if glyph in text:
            ghosts[glyph] = slots.setdefault(text.pop(glyph), first + len(slots))
    text.update({slot: value for value, slot in slots.items()})
    return ghosts


def php(value):
    if isinstance(value, bool):
        return 'true' if value else 'false'
    if isinstance(value, int):
        return str(value)
    if isinstance(value, str):
        return "'" + value.replace('\\', '\\\\').replace("'", "\\'") + "'"
    if isinstance(value, (list, tuple)):
        return '[' + ','.join(php(v) for v in value) + ']'
    keys = list(value)
    if keys == list(range(len(keys))):
        return php([value[k] for k in keys])
    return '[' + ','.join(f'{php(k)}=>{php(v)}' for k, v in value.items()) + ']'


def write_php(name, data):
    body = ',\n'.join(f'{php(k)}=>{php(v)}' for k, v in data.items())
    head = '<?php\n\n// ملف مولَّد من tools/pdf-fonts.py، فلا يُعدَّل يدويًا.\n'
    (OUT / name).write_text(f'{head}return [\n{body},\n];\n', encoding='utf-8')


def shared_data(font):
    export = Exporter(font)
    gsub = export.table('GSUB')
    ids = export.feature_lookups('GSUB', FEATURES)
    cmap = {c: export.gid[g] for c, g in font.getBestCmap().items()}
    marks = [export.gid[g] for g, c in font['GDEF'].table.GlyphClassDef.classDefs.items() if c == 3]
    text = readable(cmap, gsub)
    ghosts = ghost_marks(marks, text, len(font.getGlyphOrder()))
    order = lambda tags: sorted({i for t in tags for i in ids.get(t, [])})
    data = {
        'cmap': cmap,
        'marks': {g: 1 for g in sorted(marks)},
        'text': text,
        'ghosts': ghosts,
        'compose': order(['ccmp']),
        'local': order(['locl']),
        'forms': {tag: ids[tag][0] for tag in FORMS},
        'ligate': order(['rlig']) + order(['liga']),
        'lookups': gsub,
    }
    return export, data


def weight_data(font, export):
    used = export.feature_lookups('GPOS', ['curs', 'kern', 'mark', 'mkmk'])
    top = font['CFF '].cff.topDictIndex[0]
    widths = font['hmtx'].metrics
    return {
        'name': font['CFF '].cff.fontNames[0],
        'bbox': [int(n) for n in top.FontBBox],
        'capHeight': font['OS/2'].sCapHeight or 700,
        'widths': [widths[g][0] for g in font.getGlyphOrder()],
        'adjust': sorted({i for t in ('curs', 'kern') for i in used.get(t, [])}),
        'attach': sorted({i for t in ('mark', 'mkmk') for i in used.get(t, [])}),
        'lookups': export.table('GPOS'),
    }


def cff_index(items):
    offsets, position = [1], 1
    for item in items:
        position += len(item)
        offsets.append(position)
    return struct.pack('>HB', len(items), 4) + struct.pack(f'>{len(offsets)}I', *offsets) + b''.join(items)


def cff_int(value):
    return b'\x1d' + struct.pack('>i', value)


def private_dict(font):
    """قيم المحاذاة الرأسية وحدها، فالتلميحات حُذفت عند القص."""
    private = font['CFF '].cff.topDictIndex[0].Private
    out = b''
    for name, code in (('BlueValues', b'\x06'), ('OtherBlues', b'\x07')):
        values = [int(v) for v in getattr(private, name, None) or []]
        if values:
            out += b''.join(cff_int(v - w) for v, w in zip(values, [0, *values])) + code
    return out + cff_int(int(private.defaultWidthX)) + b'\x14' + cff_int(int(private.nominalWidthX)) + b'\x15'


def build_cff(font, ghosts):
    """ملف CFF مرقّم بـCID كما يطلبه PDF. رسوم الحروف آخر الملف، ليُقصّ غير المستعمل منها وقت الإنشاء."""
    top = font['CFF '].cff.topDictIndex[0]
    glyphs = [top.CharStrings[name] for name in font.getGlyphOrder()]
    for glyph in glyphs:
        glyph.compile()
    programs = [glyph.bytecode for glyph in glyphs] + [EMPTY_GLYPH] * ghosts
    count = len(programs)
    bbox = b''.join(cff_int(int(n)) for n in top.FontBBox) + b'\x05'
    charset = b'\x02' + struct.pack('>HH', 1, count - 2)
    select = b'\x03' + struct.pack('>HHBH', 1, 0, 0, count)
    private = private_dict(font)

    def assemble(at):
        ros = cff_int(391) + cff_int(392) + cff_int(0) + b'\x0c\x1e'
        links = ((at[0], b'\x0f'), (at[1], b'\x0c\x25'), (at[2], b'\x0c\x24'), (at[4], b'\x11'))
        head = (ros + cff_int(count) + b'\x0c\x22' + bbox + b''.join(cff_int(o) + code for o, code in links))
        fonts = cff_index([cff_int(len(private)) + cff_int(at[3]) + b'\x12'])
        parts = [b'\x01\x00\x04\x04' + cff_index([font['CFF '].cff.fontNames[0].encode()]) + cff_index([head])
                 + cff_index([b'Adobe', b'Identity']) + b'\x00\x00', charset, select, fonts, private]
        return parts, [sum(map(len, parts[:i + 1])) for i in range(5)]

    _, offsets = assemble([0] * 5)
    parts, final = assemble(offsets)
    assert final == offsets
    return b''.join(parts) + cff_index(programs), final[4]


def build_logo():
    """الشعار بعرض يكفي 400 نقطة في البوصة، مفصولًا إلى ألوان وشفافية كما يطلبها PDF."""
    from PIL import Image

    image = Image.open(PORTAL / 'public/images/logo.png').convert('RGBA')
    width = 720
    image = image.resize((width, round(image.height * width / image.width)), Image.LANCZOS)
    pixels = image.tobytes()
    alpha = pixels[3::4]
    colors = b''.join(pixels[i:i + 3] if pixels[i + 3] else b'\xff\xff\xff' for i in range(0, len(pixels), 4))
    (OUT / 'logo.bin').write_bytes(b''.join(
        struct.pack('>I', len(part)) + part for part in (
            struct.pack('>II', *image.size), zlib.compress(colors, 9), zlib.compress(alpha, 9))))


def main():
    options = argparse.ArgumentParser()
    options.add_argument('--otf', type=Path, help='مجلد تُحفظ فيه الخطوط المقصوصة للمقارنة مع harfbuzz')
    otf = options.parse_args().otf
    OUT.mkdir(parents=True, exist_ok=True)
    shared = None
    for weight, name in WEIGHTS.items():
        source = FONTS / f'thmanyahsans-{name}.woff2'
        font = subset_font(source)
        blank = pdf_glyphs.extend(font, TTFont(source), TTFont(FONTS / f'thmanyahsans-{HEAVIER[weight]}.woff2'))
        print(weight, 'بلا رسم في الخط:', ' '.join(blank))
        export, data = shared_data(font)
        assert shared is None or shared[1] == data, 'الأوزان لا تشترك في ترتيب الرسوم'
        cff, start = build_cff(font, len(data['ghosts']))
        extra = {**weight_data(font, export), 'charstrings': start}
        extra['widths'] += [0] * len(data['ghosts'])
        assert shared is None or shared[0] == export.sets
        shared = (export.sets, data)
        (OUT / f'thmanyah-{weight}.cff').write_bytes(cff)
        write_php(f'thmanyah-{weight}.php', extra)
        if otf:
            otf.mkdir(parents=True, exist_ok=True)
            font.flavor = None
            font.save(otf / f'{weight}.otf')
    sets = [{g: 1 for g in key} for key in shared[0]]
    write_php('shaping.php', {**shared[1], 'sets': sets})
    build_logo()
    for path in sorted(OUT.iterdir()):
        print(path.name, path.stat().st_size)


if __name__ == '__main__':
    sys.exit(main())
