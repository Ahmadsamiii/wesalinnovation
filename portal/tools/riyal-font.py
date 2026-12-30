#!/usr/bin/env python3
"""يبني خطًا من رسم واحد هو شعار الريال السعودي، على رمزه الموحد U+20C1، ليظهر حيث كُتب الرمز في البوابة.

أداة تطوير لا تعمل على الخادم. تحتاج fontTools وbrotli، وتُشغَّل عند تغيّر tools/riyal.svg وحده:

    python3 portal/tools/riyal-font.py
"""
import re
from pathlib import Path

from fontTools.fontBuilder import FontBuilder
from fontTools.misc.transform import Transform
from fontTools.pens.cu2quPen import Cu2QuPen
from fontTools.pens.transformPen import TransformPen
from fontTools.pens.ttGlyphPen import TTGlyphPen
from fontTools.svgLib.path import parse_path

PORTAL = Path(__file__).resolve().parent.parent
SIGN = 0x20C1
# بارتفاع الأرقام في خط ثمانية، وينزل قليلًا عن السطر كما في الشعار.
HEIGHT, BELOW, SIDE = 800, 60, 20


def main():
    svg = (PORTAL / 'tools/riyal.svg').read_text(encoding='utf-8')
    width, height = map(float, re.search(r'viewBox="0 0 ([\d.]+) ([\d.]+)"', svg).groups())
    scale = HEIGHT / height
    pen = TTGlyphPen(None)
    place = TransformPen(Cu2QuPen(pen, 0.5, reverse_direction=True), Transform(scale, 0, 0, -scale, SIDE, HEIGHT - BELOW))
    for path in re.findall(r'<path d="([^"]+)"', svg):
        parse_path(path, place)

    builder = FontBuilder(1000, isTTF=True)
    builder.setupGlyphOrder(['.notdef', 'riyal'])
    builder.setupCharacterMap({SIGN: 'riyal'})
    builder.setupGlyf({'.notdef': TTGlyphPen(None).glyph(), 'riyal': pen.glyph()})
    builder.setupHorizontalMetrics({'.notdef': (500, 0), 'riyal': (round(width * scale) + 2 * SIDE, SIDE)})
    builder.setupHorizontalHeader(ascent=1000, descent=-250)
    builder.setupNameTable({'familyName': 'Wesal Riyal', 'styleName': 'Regular'})
    builder.setupOS2(sTypoAscender=1000, sTypoDescender=-250, usWinAscent=1000, usWinDescent=250)
    builder.setupPost()
    builder.font['head'].created = builder.font['head'].modified = 0
    builder.font.recalcTimestamp = False
    builder.font.flavor = 'woff2'
    builder.font.save(PORTAL / 'public/fonts/riyal.woff2')


if __name__ == '__main__':
    main()
