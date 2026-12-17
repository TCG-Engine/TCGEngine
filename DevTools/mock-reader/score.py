#!/usr/bin/env python3
"""Accuracy harness: run the reader over the OFFICIAL card images and compare, field by field, with the known card data.

  python3 DevTools/mock-reader/score.py [--kind unit,unit_pilot,event,upgrade,token_unit] [--limit 40] [--refresh] [--write-baseline] [--check]

Vision output is cached under DevTools/mock-reader/.ocr-cache/ (gitignored) so re-scoring after a parser change is fast; --refresh re-reads.
Kinds that depend on the digit templates only score cards the templates were NOT trained on (crc32(id) % 5 == 0). A field is counted when the
card has a value OR the reader produced one (blank-vs-blank is not counted). `--check` fails if the overall score fell > 3 points below baseline.json.
macOS only (calls ocr.swift).
"""
import argparse, difflib, json, os, random, re, subprocess, sys, tempfile, zlib
from PIL import Image

HERE = os.path.dirname(os.path.abspath(__file__))
sys.path.insert(0, HERE)
import cardsdata, reader  # noqa: E402

CACHE_DIR = os.path.join(HERE, '.ocr-cache')
BASELINE = os.path.join(HERE, 'baseline.json')
SCORED = ['title', 'subtitle', 'type', 'arena', 'cost', 'power', 'hp', 'upgradePower', 'upgradeHp', 'trait', 'text', 'epicAction', 'unique', 'set', 'number']
DIGIT_KINDS = {'unit', 'unit_pilot', 'token_unit'}


def kind_of(a):
    t = cardsdata.card_type(a)
    if t == 'Unit':
        return 'unit_pilot' if a.get('upgradePower') is not None else 'unit'
    return {'Event': 'event', 'Upgrade': 'upgrade', 'Token Unit': 'token_unit', 'Base': 'base', 'Leader': 'leader'}.get(t)


def run_ocr(cid, path, refresh, crop=None, tag=''):
    os.makedirs(CACHE_DIR, exist_ok=True)
    cp = os.path.join(CACHE_DIR, cid + tag + '.json')
    if os.path.exists(cp) and not refresh:
        with open(cp) as f:
            return json.load(f)
    with tempfile.TemporaryDirectory() as td:
        png = os.path.join(td, cid + '.png')
        Image.open(path).convert('RGB').save(png)
        cmd = ['swift', os.path.join(HERE, 'ocr.swift'), png]
        if crop:
            cmd += ['--crop', ','.join('%.4f' % v for v in crop), '--scale', '4']
        out = subprocess.run(cmd, capture_output=True, text=True, timeout=180)
    d = json.loads(out.stdout)
    with open(cp, 'w') as f:
        json.dump(d, f)
    return d


def _norm(s):
    return re.sub(r'[^a-z0-9 ]', '', re.sub(r'\s+', ' ', (s or '').casefold())).strip()


def same(field, got, want):
    if field in ('title', 'subtitle'):
        return reader._key(got) == reader._key(want)
    if field in ('text', 'epicAction'):
        return difflib.SequenceMatcher(None, _norm(got), _norm(want)).ratio() >= 0.85
    if field == 'trait':
        return [t.casefold() for t in got] == [t.casefold() for t in want]
    return got == want


def counted(field, got, want):
    empty = (None, '', [], False)
    return not (got in empty and want in empty)


def main():
    ap = argparse.ArgumentParser()
    ap.add_argument('--kind', default='unit,unit_pilot,event,upgrade,token_unit')
    ap.add_argument('--limit', type=int, default=40)
    ap.add_argument('--refresh', action='store_true')
    ap.add_argument('--write-baseline', action='store_true')
    ap.add_argument('--check', action='store_true')
    args = ap.parse_args()
    kinds = args.kind.split(',')
    known = reader.load_known()
    cards = cardsdata.load_cards()
    pools = {k: [] for k in kinds}
    for a in cards:
        k = kind_of(a)
        if k not in pools or not cardsdata.image_path(a['id']):
            continue
        if a['id'].startswith('mock_') or (k == 'leader' and Image.open(cardsdata.image_path(a['id'])).size[0] < Image.open(cardsdata.image_path(a['id'])).size[1]):
            continue
        if k in DIGIT_KINDS and zlib.crc32(a['id'].encode()) % 5 != 0:
            continue
        pools[k].append(a)
    result = {}
    for k in kinds:
        rows = pools[k]
        random.Random(5).shuffle(rows)
        rows = rows[:args.limit]
        tally = {f: [0, 0] for f in SCORED}
        misses = []
        for a in rows:
            path = cardsdata.image_path(a['id'])
            try:
                ocr = run_ocr(a['id'], path, args.refresh)
            except Exception as e:      # Vision failed for this card: counts as unread, loudly
                print('  OCR failed for', a['id'], e, file=sys.stderr)
                continue
            zone_ocr = None
            if k == 'leader':     # the pre-SKY N/M pair is read from a 4x re-read of its small zone (the helper does the same live)
                z = reader.ZONES['leader_front_old']['zones']['powerHp']
                zone_ocr = {'powerHp': run_ocr(a['id'], path, args.refresh, crop=(z['x'], z['y'], z['w'], z['h']), tag='.powerHp')}
            got = reader.read_card(ocr, 'leader_front' if k == 'leader' else k, known, image=Image.open(path).convert('RGB'), zone_ocr=zone_ocr)['fields']
            exp = cardsdata.expected(a)
            for f in SCORED:
                g, w = got.get(f), exp.get(f)
                if f == 'type' and k == 'token_unit':
                    w = 'Token Unit'
                if k == 'leader' and f in ('arena', 'upgradePower', 'upgradeHp', 'deployText'):   # not on a front (arena = the back; pilot-leader bonuses are out of scope)
                    continue
                if f == 'trait' and k == 'base':       # the official card data carries no base traits (CardDataSupplement.php backfills them)
                    continue
                if not counted(f, g, w):
                    continue
                tally[f][1] += 1
                if same(f, g, w):
                    tally[f][0] += 1
                elif len(misses) < 400:
                    misses.append((a['id'], f, w if f not in ('text', 'epicAction') else (w or '')[:40], g if f not in ('text', 'epicAction') else (g or '')[:40]))
        result[k] = {'tally': tally, 'cards': len(rows), 'misses': misses}
    tot_c = sum(v[0] for r in result.values() for v in r['tally'].values())
    tot_n = sum(v[1] for r in result.values() for v in r['tally'].values())
    overall = tot_c / tot_n if tot_n else 0.0
    for k, r in result.items():
        print('\n== %s (%d cards)' % (k, r['cards']))
        for f in SCORED:
            c, n = r['tally'][f]
            if n:
                print('  %-13s %3d/%-3d  %5.1f%%' % (f, c, n, 100.0 * c / n))
        worst = {}
        for cid, f, w, g in r['misses']:
            worst.setdefault(f, []).append((cid, w, g))
        for f, lst in worst.items():
            print('  miss %s: %s' % (f, lst[:3]))
    print('\nOVERALL %.1f%% (%d/%d fields)' % (100 * overall, tot_c, tot_n))
    summary = {'overall': round(overall, 4), 'perKind': {k: {f: r['tally'][f] for f in SCORED if r['tally'][f][1]} for k, r in result.items()}}
    if args.write_baseline:
        old = {}
        if os.path.exists(BASELINE):
            with open(BASELINE) as f:
                old = json.load(f)
        old.setdefault('perKind', {}).update(summary['perKind'])
        allc = sum(v[0] for k in old['perKind'].values() for v in k.values())
        alln = sum(v[1] for k in old['perKind'].values() for v in k.values())
        old['overall'] = round(allc / alln, 4) if alln else 0.0
        with open(BASELINE, 'w') as f:
            json.dump(old, f, indent=1, sort_keys=True)
        print('baseline written: overall %.1f%%' % (100 * old['overall']))
    if args.check:
        with open(BASELINE) as f:
            base = json.load(f)
        if overall < base['overall'] - 0.03:
            print('REGRESSION: %.1f%% < baseline %.1f%% - 3 points' % (100 * overall, 100 * base['overall']))
            sys.exit(1)
        print('check ok (baseline %.1f%%)' % (100 * base['overall']))


if __name__ == '__main__':
    main()
