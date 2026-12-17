"""Digit reader for the stat circles and cost badge (stdlib + Pillow only).

Apple Vision cannot read a lone stylised digit in a coloured circle (measured — see fixtures/README.md), so cost / power / HP are read here:
find the cream/white glyph blobs in the zone, normalise each to 14x22 and nearest-match against templates built from the OFFICIAL corpus
(build-templates.py). The glyph is cream (≈235,225,187), not pure white, so the mask is "bright and low-saturation".
"""
import json, os

HERE = os.path.dirname(os.path.abspath(__file__))
GW, GH = 14, 22
_TEMPLATES = None


def is_glyph_pixel(p):
    mn = min(p)
    return mn > 150 and (max(p) - mn) < 100


def blobs(crop):
    """Connected components of glyph pixels: [(x0, y0, x1, y1, area)] in crop pixels."""
    w, h = crop.size
    px = crop.load()
    mask = [[1 if is_glyph_pixel(px[i, j]) else 0 for i in range(w)] for j in range(h)]
    seen = [[0] * w for _ in range(h)]
    out = []
    for j in range(h):
        for i in range(w):
            if mask[j][i] and not seen[j][i]:
                stack = [(i, j)]
                seen[j][i] = 1
                n, x0, x1, y0, y1 = 0, i, i, j, j
                while stack:
                    a, b = stack.pop()
                    n += 1
                    if a < x0: x0 = a
                    if a > x1: x1 = a
                    if b < y0: y0 = b
                    if b > y1: y1 = b
                    for da, db in ((1, 0), (-1, 0), (0, 1), (0, -1)):
                        na, nb = a + da, b + db
                        if 0 <= na < w and 0 <= nb < h and mask[nb][na] and not seen[nb][na]:
                            seen[nb][na] = 1
                            stack.append((na, nb))
                out.append((x0, y0, x1, y1, n))
    return out


def glyph_vector(crop, box):
    """The glyph inside bbox, normalised to GW x GH, as a flat 0/1 list."""
    from PIL import Image
    x0, y0, x1, y1 = box[:4]
    px = crop.load()
    g = Image.new('L', (x1 - x0 + 1, y1 - y0 + 1), 0)
    gp = g.load()
    for j in range(g.height):
        for i in range(g.width):
            if is_glyph_pixel(px[x0 + i, y0 + j]):
                gp[i, j] = 255
    g = g.resize((GW, GH), Image.BILINEAR)
    gp = g.load()
    return [1 if gp[i, j] > 110 else 0 for j in range(GH) for i in range(GW)]


def zone_crop(image, zone):
    W, H = image.size
    return image.crop((int(zone['x'] * W), int(zone['y'] * H), int((zone['x'] + zone['w']) * W), int((zone['y'] + zone['h']) * H)))


def digit_blobs(image, zone):
    """The glyph-sized blobs of a zone, left to right: the digits. Rejects stray bright regions (the white card-edge strips beside the
    power/HP circles are the same size as a digit) by requiring the blob centre to lie in the central part of the zone and on one baseline."""
    crop = zone_crop(image, zone)
    f = max(image.size) / 628.0          # the canvases are 450x628 or 628x450: one scale for both
    cw, ch = crop.size
    cand = []
    for b in blobs(crop):
        bw, bh = b[2] - b[0] + 1, b[3] - b[1] + 1
        cx, cy = (b[0] + b[2]) / 2.0, (b[1] + b[3]) / 2.0
        if (22.6 * f <= bh <= 38.9 * f and 7 * f <= bw <= 26 * f and 120 * f * f <= b[4] <= 700 * f * f
                and 0.15 * cw <= cx <= 0.80 * cw and 0.2 * ch <= cy <= 0.8 * ch):
            cand.append(b)
    if not cand:
        return crop, []
    anchor = max(cand, key=lambda k: k[4])
    ay = (anchor[1] + anchor[3]) / 2.0
    cand = [k for k in cand if abs((k[1] + k[3]) / 2.0 - ay) < 6 * f]
    return crop, sorted(cand, key=lambda k: k[0])


def load_templates(path=None):
    global _TEMPLATES
    if path is None:
        if _TEMPLATES is None:
            with open(os.path.join(HERE, 'templates.json')) as f:
                _TEMPLATES = json.load(f)
        return _TEMPLATES
    with open(path) as f:
        return json.load(f)


def classify(vec, templates):
    """(digit, confidence): nearest template by L1 distance; confidence = how clearly it beat the runner-up."""
    scored = sorted((sum(abs(a - b) for a, b in zip(vec, t)), ch) for ch, t in templates['digits'].items())
    best, second = scored[0], scored[1]
    conf = 0.0 if second[0] <= 0 else max(0.0, min(1.0, (second[0] - best[0]) / second[0] * 2.5))
    return best[1], conf


def read_number(image, zone, templates=None):
    """The number printed in `zone` of a card image, as (digit string, confidence 0..1). ('', 0.0) when no glyph is found."""
    templates = templates or load_templates()
    crop, found = digit_blobs(image, zone)
    if not found:
        return '', 0.0
    out, confs = '', []
    for b in found:
        ch, c = classify(glyph_vector(crop, b), templates)
        out += ch
        confs.append(c)
    return out, min(confs)
