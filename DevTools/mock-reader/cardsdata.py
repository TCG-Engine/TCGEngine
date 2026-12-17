"""The official card data (SWUSim/GeneratedCode/cardArrayCache.json) as the reader's ground truth, and the helpers to read it."""
import json, os

HERE = os.path.dirname(os.path.abspath(__file__))
ROOT = os.path.dirname(os.path.dirname(HERE))
CACHE = os.path.join(ROOT, 'SWUSim', 'GeneratedCode', 'cardArrayCache.json')
IMG = os.path.join(ROOT, 'AppCore', 'SWU', 'Images', 'WebpImages')


def card_type(a):
    """'Unit' / 'Event' / 'Upgrade' / 'Base' / 'Leader' / 'Token Unit' … — the cache nests it two ways."""
    t = a.get('type')
    if isinstance(t, dict):
        return t.get('name') or (((t.get('data') or {}).get('attributes') or {}).get('name'))
    return t


def load_cards():
    """[row, …] of the official cache (a list of dicts with id/title/cost/power/hp/…)."""
    with open(CACHE) as f:
        return [a for a in json.load(f)['cardArray'] if a.get('id')]


def image_path(cid):
    for n in (cid + '.webp', 'mock_' + cid + '.webp'):
        p = os.path.join(IMG, n)
        if os.path.exists(p):
            return p
    return None


def is_plain_unit(a):
    """A unit with printed cost/power/HP and no pilot bonus (pilot units use a different layout)."""
    return (card_type(a) == 'Unit' and a.get('upgradePower') is None
            and None not in (a.get('cost'), a.get('power'), a.get('hp')))


def nested_names(x):
    """['Rebel', 'Trooper'] from the cache's {'data': [{'attributes': {'name': …}}]} relation (or a single {'data': {...}})."""
    if not isinstance(x, dict):
        return []
    d = x.get('data')
    if isinstance(d, list):
        return [((i.get('attributes') or {}).get('name')) for i in d if (i.get('attributes') or {}).get('name')]
    if isinstance(d, dict):
        n = (d.get('attributes') or {}).get('name')
        return [n] if n else []
    if x.get('name'):
        return [x['name']]
    return []


def number_of(a):
    """The printed card number as the CardID suffix: '095' (3 digits), '09' for the two-digit sets."""
    suffix = str(a['id']).partition('_')[2]
    if suffix.startswith('T'):          # tokens are numbered T01, T02 … (their cardNumber is the bare integer)
        return suffix
    n = a.get('cardNumber')
    if n is None:
        return ''
    width = 2 if str(a['id']).startswith('TS26_') else 3
    return str(int(n)).zfill(width)


def expected(a):
    """The cache row as the reader's output fields — what score.py compares the reader against."""
    exp = (nested_names(a.get('expansion')) or [''])
    code = ((a.get('expansion') or {}).get('data') or {}).get('attributes', {}).get('code') if isinstance(a.get('expansion'), dict) else ''
    return {
        'title': a.get('title') or '', 'subtitle': a.get('subtitle') or '', 'type': card_type(a) or '',
        'arena': (nested_names(a.get('arenas')) or [''])[0],
        'cost': a.get('cost'), 'power': a.get('power'), 'hp': a.get('hp'),
        'upgradePower': a.get('upgradePower'), 'upgradeHp': a.get('upgradeHp'),
        'trait': nested_names(a.get('traits')), 'aspect': nested_names(a.get('aspects')),
        'text': (a.get('text') or '').strip(), 'epicAction': (a.get('epicAction') or '').strip(),
        'unique': bool(a.get('unique')), 'set': code or str(a['id']).split('_')[0], 'number': number_of(a),
        'rarity': (nested_names(a.get('rarity')) or [''])[0],
    }
