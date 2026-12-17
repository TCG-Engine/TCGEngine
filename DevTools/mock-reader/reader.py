"""The mock-card reader: turn one Vision pass over a FRAMED card render (ocr.swift output) into the fields of a CardMocks.php entry.

Design (docs/superpowers/specs/2026-12-17-swusim-mock-builder-image-reader-design.md): read the whole image once, then sort the text lines
into zones by position (zones.json — one table, shared with the builder page's guides), then extract each field. Text comes from Vision;
the cost / power / HP digits come from digits.py (Vision cannot read a lone stylised digit — measured). Everything the reader is unsure of
carries a low confidence so the form can mark it. It never raises on garbage: unreadable input yields blank fields and confidence 0.

  read_card(ocr, kind, known, back_ocr=None, image=None) -> {"fields", "conf", "layout", "suggestedKind", "notes"}
"""
import difflib, json, os, re, unicodedata

import cardsdata
import digits

HERE = os.path.dirname(os.path.abspath(__file__))
with open(os.path.join(HERE, 'zones.json')) as _f:
    _ZJ = json.load(_f)
ZONES = _ZJ['kinds']
DETECT = _ZJ.get('detect', {})

TYPE_BY_KIND = {'unit': 'Unit', 'unit_pilot': 'Unit', 'event': 'Event', 'upgrade': 'Upgrade', 'token_unit': 'Token Unit', 'base': 'Base',
                'leader_front_old': 'Leader', 'leader_front_sky': 'Leader', 'leader_back': 'Leader'}
HEADER_WORDS = {'UNIT': 'Unit', 'EVENT': 'Event', 'UPGRADE': 'Upgrade', 'TOKEN UNIT': 'Token Unit', 'TOKEN UPGRADE': 'Token Upgrade',
                'BASE': 'Base', 'LEADER': 'Leader', 'LEADER UNIT': 'Leader'}
SMALL_WORDS = {'a', 'an', 'and', 'as', 'at', 'for', 'from', 'in', 'of', 'on', 'or', 'the', 'to', 'with'}
FIELDS = ['title', 'subtitle', 'type', 'arena', 'cost', 'power', 'hp', 'upgradePower', 'upgradeHp', 'aspect', 'trait', 'text', 'epicAction',
          'deployText', 'unique', 'rarity', 'set', 'number']


# ── ground truth the reader fuzzy-matches against ─────────────────────────────────────────────────────────────────────
def _key(s):
    return re.sub(r'[^a-z0-9]', '', _ascii(s).casefold())


def _ascii(s):
    return ''.join(c for c in unicodedata.normalize('NFKD', s or '') if not unicodedata.combining(c))


class Known:
    def __init__(self, traits, keywords, titles, subtitles, sets):
        self.traits = {t.casefold(): t for t in traits}
        self.keywords = {k.casefold(): k for k in keywords}
        self.titles = titles            # key -> [(title, card id, type), …] — EVERY printing (reprints, same-name leader/unit, a token per set)
        self.subtitles = subtitles      # key -> subtitle
        self.sets = set(sets)


def load_known():
    traits, keywords, titles, subtitles = set(), set(), {}, {}
    for a in cardsdata.load_cards():
        traits.update(cardsdata.nested_names(a.get('traits')))
        keywords.update(cardsdata.nested_names(a.get('keywords')))
        t = a.get('title') or ''
        if t:
            titles.setdefault(_key(t), []).append((t, a['id'], cardsdata.card_type(a) or ''))
        if a.get('subtitle'):
            subtitles[_key(a['subtitle'])] = a['subtitle']
    sets = {'MOB1'}
    try:
        with open(os.path.join(cardsdata.ROOT, 'AppCore', 'SWU', 'AllSets.php')) as f:
            sets.update(re.findall(r"'([A-Z0-9]{2,5})'\s*=>", f.read()))
    except OSError:
        pass
    return Known(traits, keywords, titles, subtitles, sets)


# ── zones ─────────────────────────────────────────────────────────────────────────────────────────────────────────────
def _center(l):
    return l['x'] + l['w'] / 2.0, l['y'] + l['h'] / 2.0


def sort_into_zones(ocr, kind):
    """{zoneName: [line, …]} — each line belongs to the SMALLEST zone containing its centre; lines in a zone are ordered top to bottom."""
    zones = ZONES[kind]['zones']
    order = sorted(zones.items(), key=lambda kv: kv[1]['w'] * kv[1]['h'])
    out = {name: [] for name in zones}
    for l in (ocr.get('lines') or []):
        cx, cy = _center(l)
        for name, z in order:
            if z['x'] <= cx <= z['x'] + z['w'] and z['y'] <= cy <= z['y'] + z['h']:
                out[name].append(l)
                break
    for name in out:
        out[name].sort(key=lambda l: (round(l['y'], 3), l['x']))
    return out


def _rows(lines):
    """Lines on the same visual row (Vision splits a line at every icon) merged left to right."""
    rows = []
    for l in sorted(lines, key=lambda l: _center(l)[1]):
        if rows and abs(_center(l)[1] - rows[-1]['cy']) < 0.5 * max(l['h'], rows[-1]['h']):
            r = rows[-1]
            r['parts'].append(l)
            r['y1'] = max(r['y1'], l['y'] + l['h'])
            r['h'] = max(r['h'], l['h'])
        else:
            rows.append({'parts': [l], 'cy': _center(l)[1], 'y0': l['y'], 'y1': l['y'] + l['h'], 'h': l['h']})
    for r in rows:
        r['text'] = ' '.join(p['text'].strip() for p in sorted(r['parts'], key=lambda p: p['x']))
        r['conf'] = min(p.get('conf', 1) for p in r['parts'])
    return rows


def _paragraphs(lines):
    """Rules text as paragraphs: rows are joined with a space, and a paragraph break falls where the vertical gap exceeds a fraction of the line height."""
    rows = _rows(lines)
    paras, cur = [], []
    for i, r in enumerate(rows):
        if cur and (r['y0'] - rows[i - 1]['y1']) > 0.18 * r['h']:
            paras.append(' '.join(cur))
            cur = []
        cur.append(r['text'])
    if cur:
        paras.append(' '.join(cur))
    return paras


# ── text helpers ──────────────────────────────────────────────────────────────────────────────────────────────────────
def smart_title(s):
    """'LUKE'S LIGHTSABER' → "Luke's Lightsaber"; keeps designations (AT-ST, BB-8) and roman numerals; small words lower except the first."""
    out = []
    for i, w in enumerate(s.split()):
        lw = w.lower()
        if i and lw in SMALL_WORDS:
            out.append(lw)
        elif re.fullmatch(r'[IVX]{2,4}', w):
            out.append(w)
        elif re.search(r'\d', w) or re.fullmatch(r'[A-Z]{1,3}-[A-Z0-9]{1,3}', w):
            out.append(w)
        else:
            out.append('-'.join(p[:1].upper() + p[1:].lower() for p in w.split('-')) if "'" not in w else
                       "'".join([w.split("'")[0][:1].upper() + w.split("'")[0][1:].lower()] + [p.lower() for p in w.split("'")[1:]]))
    return ' '.join(out)


def _clean(s):
    return re.sub(r'\s+', ' ', _ascii(s)).strip()


def _best_set(tok, sets, cutoff=0.6):
    """The known set a slipped set code (SHO, TMI) most likely was: the most letters in the same POSITION first, then difflib similarity."""
    best = None
    for st in sorted(sets):
        r = difflib.SequenceMatcher(None, tok, st).ratio()
        if r < cutoff:
            continue
        key = (sum(1 for a, b in zip(tok, st) if a == b), r)
        if best is None or key > best[0]:
            best = (key, st)
    return best[1] if best else None


def _fuzzy(token, choices, cutoff):
    m = difflib.get_close_matches(token, choices, n=1, cutoff=cutoff)
    return m[0] if m else None


def _normalize_keywords(text, known):
    """Small-caps rules words OCR as ALL CAPS: restore the known keyword / trait spelling (GRIT → Grit, non-VEHICLE → non-Vehicle)."""
    def fix(m):
        w = m.group(0)
        k = w.casefold()
        return known.keywords.get(k) or known.traits.get(k) or w
    return re.sub(r'\b[A-Z]{3,}\b', fix, text)


known_for_norm = [None]      # the Known in use by the current read_card call (keyword normalisation inside helpers)


# ── the reader ────────────────────────────────────────────────────────────────────────────────────────────────────────
def _blank():
    return ({'title': '', 'subtitle': '', 'type': '', 'arena': '', 'cost': None, 'power': None, 'hp': None, 'upgradePower': None,
             'upgradeHp': None, 'aspect': [], 'trait': [], 'text': '', 'epicAction': '', 'deployText': '', 'unique': False, 'rarity': '',
             'set': '', 'number': ''}, {f: 0.0 for f in FIELDS})


def _zone_text(zones, name):
    return ' '.join(l['text'] for l in zones.get(name, []))


def _title_fields(zones, known, f, c, notes):
    tl = zones.get('title', [])
    if not tl:
        return
    tall = max(l['h'] for l in tl)
    raw = ' '.join(l['text'] for l in tl if l['h'] >= 0.6 * tall)
    m = re.match(r'^([^A-Za-z0-9]*)(.*)$', raw.strip())
    prefix, body = m.group(1), _clean(m.group(2))
    if not body:
        return
    f['unique'] = bool(prefix.strip())
    c['unique'] = 0.7
    key = _key(body)
    if key in known.titles:
        f['title'], c['title'] = known.titles[key][0][0], 0.95
    else:
        f['title'], c['title'] = smart_title(body), 0.6
        near = _fuzzy(key, list(known.titles), 0.86)
        if near:
            f['title'], c['title'] = known.titles[near][0][0], 0.7
            notes.append("title read as '%s' and matched the known card '%s'" % (body, f['title']))


def _subtitle(zones, known, f, c, notes):
    sl = zones.get('subtitle', [])
    if not sl:
        return
    body = _clean(' '.join(l['text'] for l in sl))
    if len(body) < 3:
        return
    key = _key(body)
    if key in known.subtitles:
        f['subtitle'], c['subtitle'] = known.subtitles[key], 0.9
        return
    near = _fuzzy(key, list(known.subtitles), 0.9)
    if near:
        f['subtitle'], c['subtitle'] = known.subtitles[near], 0.7
        notes.append("subtitle read as '%s' and matched the known '%s'" % (body, f['subtitle']))
    else:
        f['subtitle'], c['subtitle'] = smart_title(body), 0.55


def _traits(zones, known, f, c, notes):
    out, confs = [], []
    for l in zones.get('traits', []):
        for tok in re.split(r'\s*[•·\*\|]\s*|\s+[-–]\s*|(?<=[A-Za-z])[-–]\s+', l['text']):
            tok = _clean(tok)
            if len(tok) < 3 or tok.isdigit():
                continue
            k = tok.casefold()
            if k in known.traits:
                out.append(known.traits[k]); confs.append(0.95)
                continue
            near = _fuzzy(k, list(known.traits), 0.75)
            if near:
                out.append(known.traits[near]); confs.append(0.75)
                notes.append("trait '%s' matched the known trait '%s'" % (tok, known.traits[near]))
            else:
                out.append(smart_title(tok)); confs.append(0.4)
                notes.append("trait '%s' is not a known trait — check it" % tok)
    if out:
        f['trait'], c['trait'] = out, min(confs)


def _header_fields(zones, kind, f, c):
    text = _clean(_zone_text(zones, 'typeHeader')).upper()
    best = _fuzzy(text, list(HEADER_WORDS), 0.6) if text else None
    if best:
        f['type'], c['type'] = HEADER_WORDS[best], 0.9
    else:
        f['type'], c['type'] = TYPE_BY_KIND[kind], 0.5
    atext = _clean(_zone_text(zones, 'arenaHeader')).upper()
    if atext:
        a = _fuzzy(atext, ['GROUND', 'SPACE'], 0.6)
        if a:
            f['arena'], c['arena'] = a.title(), 0.9


def _footer_fields(zones, known, f, c, notes):
    lines = zones.get('footer', [])
    joined = ' '.join(l['text'] for l in sorted(lines, key=lambda l: l['x']) if l['x'] > 0.45)
    sm = re.search(r'\b([A-Z][A-Z0-9]{1,4})\s*[•·\-\.\[]\s*[A-Z\[]{1,2}\b', joined) or re.search(r'\b([A-Z][A-Z0-9]{1,4})\s*[•·\-\.]', joined)
    if sm:
        tok = sm.group(1)
        if tok in known.sets:
            f['set'], c['set'] = tok, 0.8
        else:   # the OCR slips set letters (SHD→SHO, TWI→TMI): match a known set, but say so
            near = _best_set(tok, known.sets)
            if near:
                f['set'], c['set'] = near, 0.5
                notes.append("footer set read as '%s' and matched the known set %s" % (tok, near))
    nm = re.search(r'(\d{1,3})\s*/\s*\d{2,3}', joined)
    if nm:
        f['number'], c['number'] = nm.group(1).zfill(2 if f['set'] == 'TS26' else 3), 0.55


def _cross_check_number(f, c, known, notes):
    """The footer's digits slip (095 → 085). If the title is a KNOWN card, the printing in THIS footer's set (and of this type) gives the
    number. A title in several sets with no readable set is ambiguous: nothing is guessed. A set the title was never printed in is a
    new printing — the OCR number stands."""
    cands = known.titles.get(_key(f['title']))
    if not cands:
        return
    if f['set']:
        cands = [x for x in cands if x[1].split('_')[0] == f['set']]
    if f['type']:
        typed = [x for x in cands if x[2] == f['type'] or (f['type'] == 'Leader' and x[2] == 'Leader')]
        cands = typed or cands
    if f['set'] == '' and len({x[1] for x in cands}) > 1:
        notes.append("the title matches several printings (%s) — pick the set" % ', '.join(sorted({x[1] for x in cands})[:4]))
        return
    if len(cands) != 1:
        return
    kset, _, knum = cands[0][1].partition('_')
    if f['number'] and f['number'] != knum:
        notes.append("footer number read as %s; corrected to %s from the known card %s" % (f['number'], knum, cands[0][1]))
    f['set'], f['number'] = kset, knum
    c['set'], c['number'] = (0.7 if c['set'] < 0.8 else 0.8), 0.9   # a slipped set code the title confirms stays below full confidence


def _numbers(zones, kind, ocr_unused, image, f, c, notes):
    zs = ZONES[kind]['zones']
    for name in ('cost', 'power', 'hp'):
        if name not in zs:
            continue
        val, conf = ('', 0.0)
        if image is not None:
            val, conf = digits.read_number(image, zs[name])
        if not val:   # no image, or no glyph found: a digit-only Vision line inside the zone (less reliable)
            for l in zones.get(name, []):
                m = re.fullmatch(r'\s*(\d{1,2})\s*', l['text'])
                if m:
                    val, conf = m.group(1), 0.5
        if val:
            f[name], c[name] = int(val), round(conf, 3)
    for name in ('upgradePower', 'upgradeHp'):
        if name not in zs:
            continue
        for l in zones.get(name, []):
            m = re.search(r'\+\s*(\d{1,2})', l['text'])
            if m:
                f[name], c[name] = int(m.group(1)), 0.9
                break
        if f[name] is None and image is not None:       # Vision skips some +N boxes; the glyph classifier reads the digit after the plus
            val, conf = digits.read_number(image, zs[name])
            if val:
                f[name], c[name] = int(val), round(min(conf, 0.85), 3)


# ── leaders ───────────────────────────────────────────────────────────────────────────────────────────────────────────
_PAIR = re.compile(r'(\d{1,2})\s*/\s*(\d{1,2})')


def _gold_fraction(image, zone):
    import colorsys
    d = DETECT['leaderLayout']
    crop = digits.zone_crop(image, zone)
    px = crop.load()
    gold = 0
    for j in range(crop.height):
        for i in range(crop.width):
            r, g, b = px[i, j]
            h, sat, v = colorsys.rgb_to_hsv(r / 255.0, g / 255.0, b / 255.0)
            if d['hueMin'] <= h <= d['hueMax'] and sat > d['satMin'] and v > d['valMin']:
                gold += 1
    return gold / float(max(1, crop.width * crop.height))


def detect_leader_layout(image, ocr=None):
    """'sky' (a gold cost badge bottom-right; power/HP only on the back) or 'old' (power/HP printed N/M in the Epic Action box).
    The N/M text pair wins when present; otherwise the badge; with neither it is 'old'."""
    pair = False
    if ocr:
        z = ZONES['leader_front_old']['zones']['powerHp']
        for l in ocr.get('lines') or []:
            cx, cy = _center(l)
            if z['x'] <= cx <= z['x'] + z['w'] and z['y'] <= cy <= z['y'] + z['h'] and _PAIR.search(l['text']):
                pair = True
    if pair:
        return 'old'
    if image is not None and _gold_fraction(image, ZONES['leader_front_sky']['zones']['costBadge']) >= DETECT['leaderLayout']['goldMin']:
        return 'sky'
    return 'old'


def _leader_front(zones, kind, image, f, c, notes, back):
    f['unique'], c['unique'] = True, 0.9           # every leader is unique
    # The Action text and the Epic Action box are separated by the row that STARTS "Epic Action:", not by a fixed line: a long action runs
    # down into the epic zone, and a long epic text makes its box grow UP into the rules zone. Everything from that row down is the epic text.
    both = sorted(zones.get('rules', []) + zones.get('epicBox', []), key=lambda l: (round(l['y'], 3), l['x']))
    first = next((l for l in both if re.match(r'\s*Epic\s*Action', l['text'], re.I)), None)
    if first is not None:
        zones['rules'] = [l for l in both if l['y'] < first['y'] - 0.005]
        box = [l for l in both if l['y'] >= first['y'] - 0.005]
        zones['epicBox'] = box
    else:
        box = zones.get('epicBox', [])
    epic = _paragraphs(box)
    if epic:
        f['epicAction'] = _normalize_keywords('\n'.join(epic), known_for_norm[0])
        c['epicAction'] = 0.65
    if kind == 'leader_front_old':
        for l in zones.get('powerHp', []):
            m = _PAIR.search(l['text'])
            if m:
                f['power'], f['hp'], c['power'], c['hp'] = int(m.group(1)), int(m.group(2)), 0.9, 0.9
                break
        m = re.search(r'control\s+(\d+)\s+or\s+more\s+resources', f['epicAction'], re.I)
        if m:
            f['cost'], c['cost'] = int(m.group(1)), 0.7
            notes.append("the cost is not printed on this layout; it was taken from the Epic Action text")
    else:
        zs = ZONES[kind]['zones']
        if image is not None:
            val, conf = digits.read_number(image, zs['costBadge'])
            if val:
                f['cost'], c['cost'] = int(val), round(conf, 3)
        if not back:
            notes.append('power / HP are printed on the back of this layout - upload the back to read them')


def read_card(ocr, kind, known, back_ocr=None, image=None, back_image=None, zone_ocr=None):
    """See the module docstring. `kind` is a key of zones.json; `image` (PIL, the framed canvas) enables the digit reader."""
    ocr = ocr or {}
    f, c = _blank()
    notes, suggested = [], None
    lines = list(ocr.get('lines') or [])
    for extra in (zone_ocr or {}).values():             # re-reads of small zones (e.g. the pre-SKY N/M) merge into the same line list
        lines += list((extra or {}).get('lines') or [])
    ocr = dict(ocr, lines=lines)
    known_for_norm[0] = known
    if kind == 'leader_front':
        kind = 'leader_front_sky' if detect_leader_layout(image, ocr) == 'sky' else 'leader_front_old'
    if kind == 'unit' and any(re.match(r'\s*PILOTING\b', l['text'], re.I) for l in lines):
        suggested, kind = 'unit_pilot', 'unit_pilot'
        notes.append('this is a pilot unit (the word PILOTING) — read with the pilot layout')
    if kind not in ZONES:
        raise ValueError('unknown kind %r' % kind)
    if not lines:
        return {'fields': f, 'conf': c, 'layout': kind, 'suggestedKind': suggested, 'notes': ['nothing was read from the image']}
    zones = sort_into_zones(ocr, kind)

    _header_fields(zones, kind, f, c)
    _title_fields(zones, known, f, c, notes)
    _subtitle(zones, known, f, c, notes)
    _traits(zones, known, f, c, notes)
    _footer_fields(zones, known, f, c, notes)
    _cross_check_number(f, c, known, notes)
    _numbers(zones, kind, ocr, image, f, c, notes)
    if kind.startswith('leader_front'):
        _leader_front(zones, kind, image, f, c, notes, back_ocr is not None)

    if kind == 'unit_pilot':
        both = sorted(zones.get('rules', []) + zones.get('pilotBox', []), key=lambda l: (round(l['y'], 3), l['x']))
        start = next((i for i, l in enumerate(both) if re.match(r'\s*PILOTING\b', l['text'], re.I)), None)
        if start is not None:
            first = both[start]['y']
            zones['rules'] = [l for l in both if l['y'] < first - 0.005]
            zones['pilotBox'] = [l for l in both if l['y'] >= first - 0.005]
    rules = _paragraphs(zones.get('rules', []))
    if rules:
        f['text'] = _normalize_keywords('\n'.join(rules), known)
        # Rules text always needs a human look (icons drop out silently), so it is never reported above 0.7.
        c['text'] = round(min(0.7, min(r['conf'] for r in _rows(zones['rules']))), 3)
        if re.search(r'(?<![A-Za-z0-9])non-[a-z](?![A-Za-z])|(?<=\s)[b-hj-zB-HJ-Z](?=\s)', f['text']):
            c['text'] = min(c['text'], 0.5)
            notes.append('the rules text has a stray single letter — an aspect / trait icon was probably misread; check it')
        if re.search(r'\[\s*[^A-Za-z0-9\s]*\s*\]|\[\s*\]', f['text']):
            c['text'] = min(c['text'], 0.5)
            notes.append('the rules text has icons (cost / exhaust) that cannot be read — check the [ ] parts')
    if kind == 'unit_pilot':
        pil = _paragraphs(zones.get('pilotBox', []))
        if pil:
            cost = f['cost']
            fix = 'Piloting [%s resources ?]' % (cost if cost is not None else '?')
            pil[0] = re.sub(r'(?i)^\s*PILOTING\b[^(]*', fix + ' ', pil[0], count=1)   # whatever the OCR made of the icons between PILOTING and the '(' is replaced
            f['epicAction'] = _normalize_keywords('\n'.join(pil), known)
            c['epicAction'] = 0.4
            notes.append('the Piloting cost / aspect icons cannot be read — check the part inside Piloting [ ]')
    if kind.startswith('leader_front') and back_ocr is not None:
        br = read_card(back_ocr, 'leader_back', known, image=back_image)
        bf, bc = br['fields'], br['conf']
        f['arena'], c['arena'] = bf['arena'], bc['arena']
        f['deployText'], c['deployText'] = bf['text'], bc['text']
        for k in ('power', 'hp'):
            if f[k] is None and bf[k] is not None:
                f[k], c[k] = bf[k], bc[k]
        notes += ['back: ' + n for n in br['notes'] if 'printings' not in n]   # the back has no footer: its printing note is noise
    return {'fields': f, 'conf': c, 'layout': kind, 'suggestedKind': suggested, 'notes': notes}
