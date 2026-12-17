#!/usr/bin/env python3
"""Draw zones.json over card images, to LOOK at the alignment (what the builder page's guides show).
  python3 DevTools/mock-reader/draw-zones.py out.png SOR_095:unit JTL_034:unit_pilot ...
"""
import json, os, sys
from PIL import Image, ImageDraw

HERE = os.path.dirname(os.path.abspath(__file__))
IMG = os.path.join(os.path.dirname(os.path.dirname(HERE)), 'AppCore', 'SWU', 'Images', 'WebpImages')
ZONES = json.load(open(os.path.join(HERE, 'zones.json')))['kinds']


def find(cid):
    for n in (cid + '.webp', 'mock_' + cid + '.webp'):
        if os.path.exists(os.path.join(IMG, n)):
            return os.path.join(IMG, n)
    raise SystemExit('no image ' + cid)


def main(out, specs):
    tiles = []
    for spec in specs:
        cid, kind = spec.split(':')
        im = Image.open(find(cid)).convert('RGB')
        d = ImageDraw.Draw(im, 'RGBA')
        for name, z in ZONES[kind]['zones'].items():
            x0, y0 = z['x'] * im.width, z['y'] * im.height
            x1, y1 = x0 + z['w'] * im.width, y0 + z['h'] * im.height
            d.rectangle([x0, y0, x1, y1], outline=(255, 0, 90, 255), width=2, fill=(255, 0, 90, 28))
            d.text((x0 + 3, y0 + 2), name, fill=(255, 255, 0, 255))
        tiles.append(im)
    W = sum(t.width for t in tiles) + 8 * (len(tiles) - 1)
    H = max(t.height for t in tiles)
    sheet = Image.new('RGB', (W, H), (255, 255, 255))
    x = 0
    for t in tiles:
        sheet.paste(t, (x, 0)); x += t.width + 8
    sheet.save(out)


if __name__ == '__main__':
    main(sys.argv[1], sys.argv[2:])
