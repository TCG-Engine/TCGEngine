#!/usr/bin/env python3
"""Build templates.json: mean 14x22 glyph masks per digit from the OFFICIAL corpus (units with known cost / power / HP).

  python3 DevTools/mock-reader/build-templates.py [--all]

Cards with crc32(id) % 5 == 0 are HELD OUT (never trained on) so test_digits.py can score generalisation honestly; --all trains on everything.
"""
import json, os, sys, zlib
from PIL import Image
sys.path.insert(0, os.path.dirname(os.path.abspath(__file__)))
import digits
import cardsdata

HERE = os.path.dirname(os.path.abspath(__file__))
ROOT = os.path.dirname(os.path.dirname(HERE))
IMG = os.path.join(ROOT, 'AppCore', 'SWU', 'Images', 'WebpImages')


def main():
    use_all = '--all' in sys.argv
    with open(os.path.join(HERE, 'zones.json')) as f:
        zones = json.load(f)['kinds']['unit']['zones']
    cards = cardsdata.load_cards()
    sums, counts, used = {}, {}, 0
    for a in cards:
        cid = a['id']
        if not cardsdata.is_plain_unit(a):
            continue
        if not use_all and zlib.crc32(cid.encode()) % 5 == 0:
            continue
        p = os.path.join(IMG, cid + '.webp')
        if not os.path.exists(p):
            continue
        im = Image.open(p).convert('RGB')
        used += 1
        for name in ('cost', 'power', 'hp'):
            want = str(a[name])
            crop, found = digits.digit_blobs(im, zones[name])
            if len(found) != len(want):
                continue
            for ch, b in zip(want, found):
                v = digits.glyph_vector(crop, b)
                acc = sums.setdefault(ch, [0] * (digits.GW * digits.GH))
                counts[ch] = counts.get(ch, 0) + 1
                for k, x in enumerate(v):
                    acc[k] += x
    tpl = {ch: [round(x / counts[ch], 3) for x in acc] for ch, acc in sums.items()}
    out = {'gw': digits.GW, 'gh': digits.GH, 'trainedOn': 'all' if use_all else 'crc32(id)%5 != 0', 'cards': used, 'counts': counts, 'digits': tpl}
    with open(os.path.join(HERE, 'templates.json'), 'w') as f:
        json.dump(out, f, sort_keys=True)
    print('cards', used, 'glyph counts', dict(sorted(counts.items())))


if __name__ == '__main__':
    main()
