"""رسوم لا يحويها خط ثمانية وترد في العقود: ≥ ≤ → ² ✓ وحروف لاتينية بعلاماتها. تُبنى من رسوم الخط نفسه.

سُمك الخطوط من علامة الطرح في الوزن نفسه، والأرقام المرفوعة من وزن أثقل لتبقى بسُمك ما حولها بعد تصغيرها.
"""
import math
import unicodedata

from fontTools.misc.transform import Identity, Transform
from fontTools.pens.boundsPen import BoundsPen
from fontTools.pens.t2CharStringPen import T2CharStringPen
from fontTools.pens.transformPen import TransformPen

RAISED = 0.6
AXIS = 350
ARC = 0.5523
SUPERIOR = {**dict(zip('0123456789', '⁰¹²³⁴⁵⁶⁷⁸⁹')), 'n': 'ⁿ', 'a': 'ª', 'o': 'º'}
INFERIOR = dict(zip('0123456789', '₀₁₂₃₄₅₆₇₈₉'))
FRACTIONS = {'⅓': '13', '⅔': '23', '⅕': '15', '⅖': '25', '⅗': '35', '⅘': '45', '⅙': '16', '⅚': '56', '⅛': '18', '⅜': '38', '⅝': '58', '⅞': '78'}
# في الخط الأصل، وخارج نطاق الحروف التي يبقيها القص.
COPIED = '﴾﴿'
# شعار الريال: رسمه في الخط على الرمز القديم للعملة، ورمزه الموحد اليوم U+20C1.
MOVED = {'\u20c1': '\ufdfc'}
ACCENTS = {0x301: '´', 0x302: 'ˆ', 0x303: '˜', 0x304: '¯', 0x306: '˘', 0x307: '˙', 0x308: '¨', 0x30A: '˚', 0x30B: '˝',
           0x30C: 'ˇ', 0x327: '¸', 0x328: '˛'}
ACCENTED = [*range(0x100, 0x180), *range(0x1E00, 0x1F00)]
# علامتها في الطباعة فاصلة لا ما في اسمها، والخط لا يحوي هذه الفاصلة في موضعها.
COMMA_SHAPED = 'ĎďŤťĽľĢģĶķĻļŅņŖŗ'


class Sketch:
    """لوح يُرسم عليه رسم واحد من أجزاء الخط ومن أشكال بسيطة."""

    def __init__(self, font, heavy):
        self.font, self.heavy = font, heavy
        self.pen = T2CharStringPen(0, None)
        low, high = self.bounds('−')[1::2]
        self.weight = high - low

    def bounds(self, char, font=None):
        font = font or self.font
        pen = BoundsPen(font.getGlyphSet())
        font.getGlyphSet()[font.getBestCmap()[ord(char)]].draw(pen)
        return pen.bounds

    def width(self, char, font=None):
        font = font or self.font
        return font['hmtx'][font.getBestCmap()[ord(char)]][0]

    def char(self, char, transform=Identity, font=None):
        font = font or self.font
        font.getGlyphSet()[font.getBestCmap()[ord(char)]].draw(TransformPen(self.pen, transform))

    def polygon(self, points, hole=False):
        area = sum(a[0] * b[1] - b[0] * a[1] for a, b in zip(points, [*points[1:], points[0]]))
        points = points if (area > 0) != hole else points[::-1]
        self.pen.moveTo(points[0])
        for point in points[1:]:
            self.pen.lineTo(point)
        self.pen.closePath()

    def box(self, x, y, right, top, hole=False):
        self.polygon([(x, y), (right, y), (right, top), (x, top)], hole)

    def line(self, points, weight=None):
        """خط منكسر بسُمك واحد وزوايا حادة."""
        half = (weight or self.weight) / 2
        sides = [[], []]
        for i, (x, y) in enumerate(points):
            near = [points[max(i - 1, 0):i + 1], points[i:i + 2]]
            units = [((b[0] - a[0]) / math.dist(a, b), (b[1] - a[1]) / math.dist(a, b)) for a, b in (n for n in near if len(n) == 2)]
            normal = [sum(-u[1] for u in units), sum(u[0] for u in units)]
            length = normal[0] * -units[0][1] + normal[1] * units[0][0]
            dx, dy = normal[0] * half / length, normal[1] * half / length
            sides[0].append((x + dx, y + dy))
            sides[1].append((x - dx, y - dy))
        self.polygon(sides[0] + sides[1][::-1])

    def circle(self, x, y, radius, hole=False):
        """أربعة أرباع بالترتيب، والدائرة المفرغة تُرسم بعكس الاتجاه."""
        turn = -1 if hole else 1
        ends = [(1, 0), (0, turn), (-1, 0), (0, -turn), (1, 0)]
        self.pen.moveTo((x + radius, y))
        for (px, py), (dx, dy) in zip(ends, ends[1:]):
            self.pen.curveTo((x + radius * (px + dx * ARC), y + radius * (py + dy * ARC)),
                             (x + radius * (dx + px * ARC), y + radius * (dy + py * ARC)),
                             (x + radius * dx, y + radius * dy))
        self.pen.closePath()


def comparison(sketch, sign):
    left, low, right, high = sketch.bounds(sign)
    top = sketch.bounds('±')[3]
    sketch.char(sign, Transform(1, 0, 0, 1, 0, top - high))
    sketch.box(left, -2, right, -2 + sketch.weight)
    return sketch.width(sign)


def not_equal(sketch):
    left, low, right, high = sketch.bounds('=')
    middle = (left + right) / 2
    sketch.char('=')
    sketch.line([(middle - 120, low - 95), (middle + 120, high + 95)])
    return sketch.width('=')


def nearly(sketch):
    _, low, _, high = sketch.bounds('~')
    shift = (high - low) / 2 + sketch.weight * 0.4
    for way in (1, -1):
        sketch.char('~', Transform(1, 0, 0, 1, 0, way * shift))
    return sketch.width('~')


def arrow(sketch, turns=0, double=False):
    """سهم إلى اليمين يُدار ربع دورة لكل $turns."""
    turn = Transform().translate(400, AXIS).rotate(math.pi / 2 * turns).translate(-400, -AXIS)
    place = lambda *points: [turn.transformPoint(point) for point in points]
    tip, head = 700, 200
    sketch.line(place((100, AXIS), (tip, AXIS)))
    sketch.line(place((tip - head, AXIS + head), (tip, AXIS), (tip - head, AXIS - head)))
    if double:
        sketch.line(place((100 + head, AXIS + head), (100, AXIS), (100 + head, AXIS - head)))
    return 800


def check(sketch, transform=Identity):
    sketch.line([transform.transformPoint(point) for point in ((70, 330), (240, 160), (560, 560))])
    return 630


def cross(sketch, low=140, high=560, x=70):
    side = high - low
    sketch.line([(x, low), (x + side, high)])
    sketch.line([(x, high), (x + side, low)])
    return side + 2 * x


def square(sketch, inside=None):
    sketch.box(60, 20, 720, 680)
    if inside != 'full':
        edge = sketch.weight * 0.8
        sketch.box(60 + edge, 20 + edge, 720 - edge, 680 - edge, hole=True)
    if inside == 'check':
        check(sketch, Transform(0.78, 0, 0, 0.78, 144, 68))
    if inside == 'cross':
        cross(sketch, 190, 510, 230)
    return 780


def disc(sketch, hollow=False):
    sketch.circle(330, AXIS, 260)
    if hollow:
        sketch.circle(330, AXIS, 260 - sketch.weight * 0.8, hole=True)
    return 660


def raised(sketch, char, y):
    sketch.char(char, Transform(RAISED, 0, 0, RAISED, 0, y), sketch.heavy)
    return round(sketch.width(char, sketch.heavy) * RAISED)


def fraction(sketch, digits):
    top, bottom = digits
    first = raised(sketch, top, 712 * (1 - RAISED))
    sketch.line([(first - 65, 0), (first + 185, 712)], sketch.weight * 0.85)
    start = first + 130
    sketch.char(bottom, Transform(RAISED, 0, 0, RAISED, start, 0), sketch.heavy)
    return start + round(sketch.width(bottom, sketch.heavy) * RAISED)


def numero(sketch):
    sketch.char('N')
    start, low = sketch.width('N'), 712 - 533 * RAISED
    sketch.char('o', Transform(RAISED, 0, 0, RAISED, start - 20, low), sketch.heavy)
    left, _, right, _ = sketch.bounds('o', sketch.heavy)
    sketch.box(start - 20 + left * RAISED, low - 90 - sketch.weight, start - 20 + right * RAISED, low - 90)
    return start - 20 + round(sketch.width('o', sketch.heavy) * RAISED) + 20


def degrees(sketch, unit):
    """رمز واحد كما كُتب. لو فُصل إلى حرفين لتغيّر ترتيبهما بعد الرقم في السطر العربي."""
    start = sketch.width('°')
    sketch.char('°')
    sketch.char(unit, Transform(1, 0, 0, 1, start, 0))
    return start + sketch.width(unit)


def micro(sketch):
    left, _, _, high = sketch.bounds('u')
    stem = sketch.bounds('l')
    sketch.char('u')
    sketch.box(left, -190, left + stem[2] - stem[0], high)
    return sketch.width('u')


def accented(sketch, base, mark):
    """العلامات في الخط مرسومة على ارتفاع الحرف الصغير، فتُرفع بقدر زيادة الحرف عنه."""
    base = 'ı' if base == 'i' and mark not in '¸˛' else base
    box, sign = sketch.bounds(base), sketch.bounds(mark)
    small = sketch.font['OS/2'].sxHeight
    x = box[2] - sign[2] if mark == '˛' else (box[0] + box[2] - sign[0] - sign[2]) / 2
    y = 0 if mark in '¸˛' or box[3] < small + 60 else min(box[3], sketch.font['OS/2'].sCapHeight) - small
    sketch.char(base)
    sketch.char(mark, Transform(1, 0, 0, 1, round(x), round(y)))
    return sketch.width(base)


def recipes(font):
    """لكل حرف دالة ترسمه وتعيد عرضه."""
    signs = {
        '≥': lambda s: comparison(s, '>'), '≤': lambda s: comparison(s, '<'), '≠': not_equal, '≈': nearly,
        '→': arrow, '↑': lambda s: arrow(s, 1), '←': lambda s: arrow(s, 2), '↓': lambda s: arrow(s, 3),
        '↔': lambda s: arrow(s, 0, True), '✓': check, '✗': cross, '☐': square, '☑': lambda s: square(s, 'check'),
        '☒': lambda s: square(s, 'cross'), '■': lambda s: square(s, 'full'), '●': disc, '○': lambda s: disc(s, True),
        '№': numero, 'μ': micro, '℃': lambda s: degrees(s, 'C'), '℉': lambda s: degrees(s, 'F'),
    }
    signs |= {sign: lambda s, c=char: raised(s, c, 712 * (1 - RAISED)) for char, sign in SUPERIOR.items()}
    signs |= {sign: lambda s, c=char: raised(s, c, -130) for char, sign in INFERIOR.items()}
    signs |= {sign: lambda s, d=digits: fraction(s, d) for sign, digits in FRACTIONS.items()}
    cmap = font.getBestCmap()
    for char in map(chr, ACCENTED):
        parts = unicodedata.normalize('NFD', char)
        if ord(char) not in cmap and char not in COMMA_SHAPED and len(parts) == 2 and ord(parts[1]) in ACCENTS and parts[0].isascii():
            signs[char] = lambda s, p=parts: accented(s, p[0], ACCENTS[ord(p[1])])
    return signs


def is_blank(font, name):
    pen = BoundsPen(font.getGlyphSet())
    font.getGlyphSet()[name].draw(pen)
    return pen.bounds is None


def add(font, char, pen, width):
    name = f'drawn{ord(char):04X}'
    top = font['CFF '].cff.topDictIndex[0]
    drawn = pen.getCharString(private=top.Private, globalSubrs=font['CFF '].cff.GlobalSubrs)
    # العرض في برنامج الرسم فرق عن العرض المعتاد في الخط.
    drawn.program = ([width - top.Private.nominalWidthX] if width != top.Private.defaultWidthX else []) + drawn.program[1:]
    top.CharStrings.charStringsIndex.append(drawn)
    top.CharStrings.charStrings[name] = len(top.CharStrings.charStringsIndex) - 1
    font.setGlyphOrder([*font.getGlyphOrder(), name])
    top.charset = font.getGlyphOrder()
    font['hmtx'].metrics[name] = (width, 0)
    for table in font['cmap'].tables:
        if table.isUnicode():
            table.cmap[ord(char)] = name


def extend(font, source, heavy):
    """يضيف الرسوم آخر الخط فلا تتغيّر أرقام ما قبلها، ويحذف من جدول الحروف ما رسمه في الخط فارغ."""
    blank = [c for c, name in font.getBestCmap().items() if not chr(c).isspace() and c > 0x20 and is_blank(font, name)]
    for table in font['cmap'].tables:
        for code in blank:
            table.cmap.pop(code, None)
    for char, draw in recipes(font).items():
        sketch = Sketch(font, heavy)
        width = round(draw(sketch))
        add(font, char, sketch.pen, width)
    for char, drawn in ({char: char for char in COPIED} | MOVED).items():
        sketch = Sketch(font, heavy)
        sketch.char(drawn, font=source)
        add(font, char, sketch.pen, sketch.width(drawn, source))
    return [chr(c) for c in blank if c not in font.getBestCmap()]
