"""reader.py on BASES (landscape): name, type, HP, the Epic Action text, set/number. Official bases carry no traits in the card data, so the
reader's trait line is not scored — but it is still read."""
import json, os, sys, unittest

HERE = os.path.dirname(os.path.dirname(os.path.abspath(__file__)))
sys.path.insert(0, HERE)
from PIL import Image  # noqa: E402
import cardsdata  # noqa: E402
import reader  # noqa: E402

KNOWN = reader.load_known()


def read(cid):
    with open(os.path.join(HERE, 'fixtures', cid + '.ocr.json')) as f:
        o = json.load(f)
    return reader.read_card(o, 'base', KNOWN, image=Image.open(cardsdata.image_path(cid)).convert('RGB'))


class Base(unittest.TestCase):
    def test_energy_conversion_lab(self):
        r = read('SOR_022')
        f = r['fields']
        self.assertEqual((f['title'], f['type'], f['hp']), ('Energy Conversion Lab', 'Base', 25))
        self.assertTrue(f['text'].startswith('Epic Action: Play a unit that costs'), f['text'])
        self.assertEqual((f['set'], f['number']), ('SOR', '022'))
        self.assertIsNone(f['cost'])
        self.assertIsNone(f['power'])

    def test_a_base_with_no_rules_text(self):
        f = read('SOR_029')['fields']
        self.assertEqual((f['title'], f['hp'], f['text']), ("Administrator's Tower", 30, ''))

    def test_security_complex(self):
        f = read('SOR_019')['fields']
        self.assertEqual((f['title'], f['hp']), ('Security Complex', 25))
        self.assertTrue(f['text'].startswith('Epic Action: Give a Shield token'), f['text'])

    def test_unreadable_returns_blank(self):
        r = reader.read_card({'width': 628, 'height': 450, 'lines': []}, 'base', KNOWN)
        self.assertEqual((r['fields']['title'], r['fields']['hp']), ('', None))


if __name__ == '__main__':
    unittest.main()
