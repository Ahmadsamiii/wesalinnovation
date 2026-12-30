# يرسم خطوط الهالة حول الشخص في كل صورة، ويكتبها في public/js/scene-halo-data.js.
# يُعاد كلما تغيرت صورة: python3 tools/halo.py. ولصورة من مكان آخر: python3 tools/halo.py login-f=مسار. وcheck=مجلد يحفظ صورًا للمراجعة.
# يحتاج إلى opencv-python-headless وnumpy على جهاز المطوّر وحده.
import json
import re
import sys
from pathlib import Path

import cv2
import numpy as np

ROOT = Path(__file__).resolve().parent.parent
IMAGES = ROOT / 'public/images'
OUT = ROOT / 'public/js/scene-halo-data.js'
# لكل صورة: مستطيل حول الشخص، ومستطيل حول رأسه، ونقاط داخل جسمه، وما ليس منه كالحاسب والشاشة. وكلها نسبة إلى العرض والارتفاع.
PHOTOS = {
    'login-f': {
        'person': (0.38, 0.08, 1, 1), 'head': (0.63, 0.095, 0.925, 0.52),
        'inside': [(0.8, 0.2), (0.69, 0.35), (0.85, 0.4), (0.8, 0.65), (0.8, 0.9), (0.9, 0.75), (0.63, 0.87), (0.48, 0.855), (0.53, 0.86)],
        'outside': [(0, 0.5, 0.4, 1), (0, 0.925, 0.55, 1), (0.38, 0.08, 0.6, 0.75), (0.97, 0.05, 1, 0.6)],
    },
    'login-m': {
        'person': (0.47, 0.07, 1, 1), 'head': (0.675, 0.075, 0.875, 0.5),
        'inside': [(0.79, 0.12), (0.73, 0.17), (0.73, 0.29), (0.78, 0.35), (0.86, 0.3), (0.91, 0.45), (0.8, 0.55), (0.9, 0.62), (0.85, 0.8), (0.7, 0.86), (0.55, 0.84), (0.65, 0.8)],
        'outside': [(0, 0.5, 0.48, 1), (0, 0.935, 0.62, 1), (0.6, 0.965, 0.68, 1), (0.47, 0.07, 0.665, 0.73),
                    (0.86, 0, 1, 0.11), (0.885, 0, 1, 0.2), (0.915, 0, 1, 0.29), (0.955, 0, 1, 0.4), (0.985, 0, 1, 0.5)],
    },
}


def placed(name, left, top, scale, size=(2016, 464)):
    """مواضع صورة الدخول نفسها بعد وضعها في صورة البطاقة العريضة. left وtop بالبكسل من ركن الصورة العريضة بعد قصها."""
    wide, tall = scale
    move = lambda u, v: (min(1, max(0, (left + u * wide) / size[0])), min(1, max(0, (top + v * tall) / size[1])))
    rect = lambda r: move(r[0], r[1]) + move(r[2], r[3])
    old = PHOTOS[name]
    return {'person': rect(old['person']), 'head': rect(old['head']), 'inside': [move(*p) for p in old['inside']], 'outside': [rect(r) for r in old['outside']]}


# صورة البطاقة 2016 في 864 تُقص إلى 464 من أعلاها: من 196 للمرأة ومن 204 للرجل.
PHOTOS['welcome-f'] = placed('login-f', 1296, 192 - 196, (720, 480))
PHOTOS['welcome-m'] = placed('login-m', 1184, 208 - 204, (832, 468))
WIDTH = 1100      # عرض العمل في الصورة العادية
POINTS = 84       # نقاط كل خط
STEPS = (0.045, 0.1, 0.17, 0.26)  # بُعد الخطوط عن الجسم نسبة إلى ارتفاع الرأس


def person_mask(image, spots):
    """قناع الشخص وحده بلا خلفية."""
    tall, wide = image.shape[:2]
    box = lambda r: (slice(int(r[1] * tall), int(r[3] * tall)), slice(int(r[0] * wide), int(r[2] * wide)))
    mask = np.full((tall, wide), cv2.GC_BGD, np.uint8)
    mask[box(spots['person'])] = cv2.GC_PR_FGD
    for part in spots['outside']:
        mask[box(part)] = cv2.GC_BGD
    for u, v in spots['inside']:
        cv2.circle(mask, (int(u * wide), int(v * tall)), int(tall * 0.03), cv2.GC_FGD, -1)
    cv2.grabCut(image, mask, None, np.zeros((1, 65)), np.zeros((1, 65)), 8, cv2.GC_INIT_WITH_MASK)
    found = np.isin(mask, (cv2.GC_FGD, cv2.GC_PR_FGD)).astype(np.uint8)
    count, labels, stats, _ = cv2.connectedComponentsWithStats(found)
    found = (labels == 1 + stats[1:, cv2.CC_STAT_AREA].argmax()).astype(np.uint8)
    outside = cv2.connectedComponentsWithStats(1 - found)
    small = [i for i in range(1, outside[0]) if outside[2][i, cv2.CC_STAT_AREA] < found.sum() * 0.02]
    found[np.isin(outside[1], small)] = 1
    return cv2.morphologyEx(found, cv2.MORPH_OPEN, cv2.getStructuringElement(cv2.MORPH_ELLIPSE, (5, 5)))


def resample(line, count, soft):
    """يباعد النقاط بالتساوي بعد تنعيم الخط."""
    kernel = cv2.getGaussianKernel(int(soft * 6) | 1, soft).ravel()
    pad = len(kernel) // 2
    line = np.stack([np.convolve(np.pad(line[:, i], pad, 'edge'), kernel, 'valid') for i in (0, 1)], 1)
    along = np.concatenate([[0], np.cumsum(np.hypot(*np.diff(line, axis=0).T))])
    at = np.linspace(0, along[-1], count)
    return np.stack([np.interp(at, along, line[:, i]) for i in (0, 1)], 1)


def open_line(shape, margin):
    """محيط الشكل من أمام الشخص إلى خلفه، بلا ما يقع على حد اللوحة."""
    contour = max(cv2.findContours(shape, cv2.RETR_EXTERNAL, cv2.CHAIN_APPROX_NONE)[0], key=cv2.contourArea)[:, 0].astype(float)
    tall, wide = shape.shape
    edge = (contour[:, 1] > tall - margin // 2) | (contour[:, 0] > wide - 3) | (contour[:, 0] < 3) | (contour[:, 1] < 3)
    first = int(np.argmax(edge))
    contour, edge = np.roll(contour, -first, 0), np.roll(edge, -first)
    runs = np.split(np.arange(len(edge)), np.flatnonzero(np.diff(edge.astype(int))) + 1)
    line = contour[max((r for r in runs if not edge[r[0]]), key=len)]
    return line if line[0, 0] < line[-1, 0] else line[::-1]


def halo(path, spots):
    photo = cv2.imread(str(path))
    if photo is None:
        raise SystemExit(f'لا توجد صورة في {path}')
    wide = WIDTH if photo.shape[1] < photo.shape[0] * 2 else WIDTH * 2
    image = cv2.resize(photo, (wide, round(photo.shape[0] * wide / photo.shape[1])), interpolation=cv2.INTER_AREA)
    tall = image.shape[0]
    mask = person_mask(image, spots)
    u0, v0, u1, v1 = spots['head']
    head = (v1 - v0) * tall
    margin = int(head)
    # الشخص يكمل خارج حد الصورة حيث يقطعه الحد، فلا تلتف الخطوط حوله هناك.
    wide_mask = cv2.copyMakeBorder(mask, margin, margin, margin, margin, cv2.BORDER_REPLICATE)
    round_shape = cv2.getStructuringElement(cv2.MORPH_ELLIPSE, (int(head * 0.5) | 1,) * 2)
    calm = cv2.GaussianBlur(cv2.morphologyEx(wide_mask, cv2.MORPH_CLOSE, round_shape) * 255, (0, 0), head * 0.04) > 127
    away = cv2.distanceTransform((~(calm | (wide_mask > 0))).astype(np.uint8), cv2.DIST_L2, 5)
    pack = lambda line: [round(float(v), 4) for p in (line - margin) / (wide, tall) for v in p]
    lines = [pack(resample(open_line((away <= head * step).astype(np.uint8), margin), POINTS, head * 0.05 + 4)) for step in STEPS]
    body = cv2.approxPolyDP(open_line(wide_mask, margin).astype(np.int32), 0.8, False)[:, 0]
    # ركن خارج الصورة يغلق الشكل، فلا يبقى ركنها السفلي مكشوفًا.
    body = np.vstack([body, [wide + margin * 2, tall + margin * 2]])
    return {'head': [round((u0 + u1) / 2, 4), round((v0 + v1) / 2, 4), round(v1 - v0, 4)], 'body': pack(body), 'lines': lines}, image


def preview(folder, name, image, data):
    """الخطوط فوق الصورة، ليراجعها المطوّر بعينه."""
    size = (image.shape[1], image.shape[0])
    for line, colour in [(data['body'], (0, 0, 255)), *[(line, (255, 255, 0)) for line in data['lines']]]:
        points = (np.array(line).reshape(-1, 2) * size).astype(np.int32)
        cv2.polylines(image, [points], False, colour, 2, cv2.LINE_AA)
    cv2.imwrite(f'{folder}/{name}.png', image)


def main():
    paths = dict(part.split('=', 1) for part in sys.argv[1:])
    folder = paths.pop('check', None)
    kept = json.loads(re.search(r'window\.SceneHalo = (.*);', OUT.read_text(), re.S).group(1)) if OUT.exists() else {}
    for name, spots in PHOTOS.items():
        path = Path(paths.get(name, IMAGES / f'{name}.jpg'))
        if name not in paths and (paths or not path.exists()):
            continue
        kept[name], image = halo(path, spots)
        print(name, path, len(kept[name]['body']) // 2, 'نقطة للجسم')
        if folder:
            preview(folder, name, image, kept[name])
    rows = ',\n'.join(f'    {json.dumps(name)}: {json.dumps(data, separators=(",", ":"))}' for name, data in kept.items())
    OUT.write_text(f'/* خطوط الهالة حول الشخص في كل صورة، يكتبها tools/halo.py ولا تُعدَّل باليد. */\nwindow.SceneHalo = {{\n{rows}\n}};\n')


main()
