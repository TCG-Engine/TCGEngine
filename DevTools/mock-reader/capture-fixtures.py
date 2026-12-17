#!/usr/bin/env python3
"""Capture OCR fixtures from official (or mock_) card images so the parser can be tested without Vision.

  python3 DevTools/mock-reader/capture-fixtures.py SOR_095 JTL_034 ...        # full-image reads (+ the zone re-reads that card needs)
  python3 DevTools/mock-reader/capture-fixtures.py --front-only SKY_003

An id resolves to AppCore/SWU/Images/WebpImages/<id>.webp, else mock_<id>.webp. Writes fixtures/<id>.ocr.json and, for the numeric
zones of the card's kind, fixtures/<id>.<zone>.ocr.json (a --crop/--scale 4 re-read). macOS only (calls ocr.swift).
"""
import json, os, subprocess, sys, tempfile
from PIL import Image

HERE = os.path.dirname(os.path.abspath(__file__))
ROOT = os.path.dirname(os.path.dirname(HERE))
IMG = os.path.join(ROOT, 'AppCore', 'SWU', 'Images', 'WebpImages')
FIX = os.path.join(HERE, 'fixtures')
OCR = os.path.join(HERE, 'ocr.swift')


def find_image(cid):
    for name in (cid + '.webp', 'mock_' + cid + '.webp'):
        p = os.path.join(IMG, name)
        if os.path.exists(p):
            return p
    raise SystemExit('no image for ' + cid)


def run_ocr(png, crop=None, scale=None):
    cmd = ['swift', OCR, png]
    if crop:
        cmd += ['--crop', ','.join('%.4f' % v for v in crop)]
    if scale:
        cmd += ['--scale', str(scale)]
    out = subprocess.run(cmd, capture_output=True, text=True, timeout=120)
    try:
        return json.loads(out.stdout)
    except Exception:
        raise SystemExit('ocr failed for %s: %s %s' % (png, out.stdout[:200], out.stderr[:200]))


def zones_for(kind):
    z = json.load(open(os.path.join(HERE, 'zones.json')))['kinds'].get(kind)
    return z['zones'] if z else {}


def main(argv):
    ids = [a for a in argv if not a.startswith('--')]
    kinds = {}
    for a in argv:
        if a.startswith('--kind='):
            kinds['*'] = a.split('=', 1)[1]
    os.makedirs(FIX, exist_ok=True)
    for cid in ids:
        src = find_image(cid)
        with tempfile.TemporaryDirectory() as td:
            png = os.path.join(td, cid + '.png')
            Image.open(src).convert('RGB').save(png)
            full = run_ocr(png)
            json.dump(full, open(os.path.join(FIX, cid + '.ocr.json'), 'w'), indent=1, sort_keys=True)
            kind = kinds.get('*')
            if kind:
                for zone in ('cost', 'power', 'hp', 'powerHp', 'costBadge', 'upgradePower', 'upgradeHp'):
                    z = zones_for(kind).get(zone)
                    if not z:
                        continue
                    r = run_ocr(png, crop=(z['x'], z['y'], z['w'], z['h']), scale=4)
                    json.dump(r, open(os.path.join(FIX, '%s.%s.ocr.json' % (cid, zone)), 'w'), indent=1, sort_keys=True)
        print('captured', cid, kind or '')


if __name__ == '__main__':
    main(sys.argv[1:])
