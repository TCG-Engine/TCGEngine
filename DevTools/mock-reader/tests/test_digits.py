"""digits.py: cost / power / HP digits from the stat circles, classified against glyph templates built from the official corpus.

  python3 -m unittest discover -s DevTools/mock-reader/tests -p 'test_digits.py'

Uses official images read-only from AppCore/SWU/Images/WebpImages/. The held-out test only scores cards the templates were NOT trained on.
"""
import json, os, random, sys, unittest, zlib

HERE = os.path.dirname(os.path.dirname(os.path.abspath(__file__)))
sys.path.insert(0, HERE)
from PIL import Image  # noqa: E402
import digits  # noqa: E402
import cardsdata  # noqa: E402

ROOT = os.path.dirname(os.path.dirname(HERE))
IMG = os.path.join(ROOT, 'AppCore', 'SWU', 'Images', 'WebpImages')
with open(os.path.join(HERE, 'zones.json')) as _f:
    ZONES = json.load(_f)['kinds']


def img(cid):
    for n in (cid + '.webp', 'mock_' + cid + '.webp'):
        p = os.path.join(IMG, n)
        if os.path.exists(p):
            return Image.open(p).convert('RGB')
    raise AssertionError('no image ' + cid)


def cache():
    return {a['id']: a for a in cardsdata.load_cards()}


class ReadNumber(unittest.TestCase):
    def test_battlefield_marine_cost_power_hp(self):
        im, z = img('SOR_095'), ZONES['unit']['zones']
        self.assertEqual(digits.read_number(im, z['cost'])[0], '2')
        self.assertEqual(digits.read_number(im, z['power'])[0], '3')
        self.assertEqual(digits.read_number(im, z['hp'])[0], '3')

    def test_confidence_is_high_for_a_clean_read(self):
        value, conf = digits.read_number(img('SOR_095'), ZONES['unit']['zones']['power'])
        self.assertEqual(value, '3')
        self.assertGreater(conf, 0.5)

    def test_pilot_unit_has_its_stats_mid_card(self):
        im, z = img('JTL_034'), ZONES['unit_pilot']['zones']
        self.assertEqual(digits.read_number(im, z['cost'])[0], '3')
        self.assertEqual(digits.read_number(im, z['power'])[0], '2')
        self.assertEqual(digits.read_number(im, z['hp'])[0], '3')

    def test_two_digit_numbers(self):
        c = cache()
        found = [(cid, a) for cid, a in c.items() if a.get('cost') and a['cost'] >= 10 and os.path.exists(os.path.join(IMG, cid + '.webp'))
                 and cardsdata.card_type(a) == 'Unit' and a.get('upgradePower') is None]
        self.assertTrue(found, 'the corpus has a 10+ cost unit')
        cid, a = found[0]
        self.assertEqual(digits.read_number(img(cid), ZONES['unit']['zones']['cost'])[0], str(a['cost']))

    def test_a_zone_with_no_glyph_reads_blank_with_zero_confidence(self):
        # a leader front has no stat circle where a unit's power circle would be
        self.assertEqual(digits.read_number(img('SOR_009'), ZONES['unit']['zones']['power']), ('', 0.0))

    def test_card_edge_strip_beside_the_circle_is_not_a_digit(self):
        # SHD_202's power circle sits next to a bright card-edge strip of similar size; picking the biggest blob read it as '0'
        self.assertEqual(digits.read_number(img('SHD_202'), ZONES['unit']['zones']['power'])[0], '3')
        self.assertEqual(digits.read_number(img('SHD_202'), ZONES['unit']['zones']['hp'])[0], '5')


class HeldOutAccuracy(unittest.TestCase):
    """The templates are built from cards with crc32(id) % 5 != 0; this scores only the others."""

    def test_units_cost_power_hp_on_unseen_cards(self):
        rows = []
        for cid, a in cache().items():
            if not cardsdata.is_plain_unit(a):
                continue
            if zlib.crc32(cid.encode()) % 5 != 0 or not os.path.exists(os.path.join(IMG, cid + '.webp')):
                continue
            rows.append((cid, a['cost'], a['power'], a['hp']))
        random.Random(11).shuffle(rows)
        rows = rows[:120]
        self.assertGreaterEqual(len(rows), 100, 'enough held-out units')
        z = ZONES['unit']['zones']
        wrong = []
        for cid, cost, power, hp in rows:
            im = Image.open(os.path.join(IMG, cid + '.webp')).convert('RGB')
            for name, want in (('cost', cost), ('power', power), ('hp', hp)):
                got = digits.read_number(im, z[name])[0]
                if got != str(want):
                    wrong.append((cid, name, want, got))
        total = len(rows) * 3
        self.assertLessEqual(len(wrong), total * 0.03, '%d/%d wrong, first: %s' % (len(wrong), total, wrong[:6]))


if __name__ == '__main__':
    unittest.main()
