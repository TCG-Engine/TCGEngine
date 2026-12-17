"""reader.py on PORTRAIT faces (unit, pilot unit, event, upgrade, token unit), from saved Vision output (fixtures/) + the official image
for the digit reader. No Vision at test time.

  python3 -m unittest discover -s DevTools/mock-reader/tests -p 'test_reader_portrait.py'
"""
import json, os, sys, unittest

HERE = os.path.dirname(os.path.dirname(os.path.abspath(__file__)))
sys.path.insert(0, HERE)
from PIL import Image  # noqa: E402
import cardsdata  # noqa: E402
import reader  # noqa: E402

FIX = os.path.join(HERE, 'fixtures')
KNOWN = reader.load_known()


def ocr(name):
    with open(os.path.join(FIX, name + '.ocr.json')) as f:
        return json.load(f)


def image(cid):
    return Image.open(cardsdata.image_path(cid)).convert('RGB')


def read(cid, kind):
    return reader.read_card(ocr(cid), kind, KNOWN, image=image(cid))


class Unit(unittest.TestCase):
    def test_battlefield_marine(self):
        r = read('SOR_095', 'unit')
        f = r['fields']
        self.assertEqual((f['title'], f['type'], f['arena']), ('Battlefield Marine', 'Unit', 'Ground'))
        self.assertEqual(f['trait'], ['Rebel', 'Trooper'])
        self.assertEqual((f['cost'], f['power'], f['hp']), (2, 3, 3))
        self.assertFalse(f['unique'])
        self.assertEqual(f['set'], 'SOR')
        self.assertEqual(f['number'], '095', 'the footer OCR slipped (085); the known title corrects it')
        self.assertTrue(any('085' in n or 'corrected' in n for n in r['notes']))
        self.assertGreater(r['conf']['title'], 0.8)

    def test_unique_unit_with_a_subtitle_and_ocr_noise(self):
        f = read('SHD_202', 'unit')['fields']   # the OCR read "+QÍ'RA" / "PLAYING RER PART"
        self.assertEqual((f['title'], f['subtitle']), ("Qi'ra", 'Playing Her Part'))
        self.assertTrue(f['unique'])
        self.assertEqual((f['cost'], f['power'], f['hp']), (4, 3, 5))


class Printings(unittest.TestCase):
    """A title can exist in several sets (reprints, a leader and a unit with one name, a token per set): the footer's SET picks the printing."""

    def test_a_reprinted_card_keeps_the_printing_in_its_own_footer(self):
        r = read('SHD_202', 'unit')               # footer 'SHO•[N 202/262' — Qi'ra is ALSO ASH_226 and IC27_045
        self.assertEqual((r['fields']['set'], r['fields']['number']), ('SHD', '202'))

    def test_ocr_set_code_slips_are_matched_to_a_known_set(self):
        r = read('TWI_T01', 'token_unit')         # footer 'TMI•EN C TOWTO2'
        self.assertEqual(r['fields']['set'], 'TWI')
        self.assertEqual(r['fields']['number'], 'T01')
        self.assertLess(r['conf']['set'], 0.8)

    def test_an_ambiguous_title_with_no_readable_set_does_not_guess_a_printing(self):
        syn = {'width': 450, 'height': 628, 'lines': [
            {'text': "QI'RA", 'conf': 1, 'x': 0.40, 'y': 0.06, 'w': 0.2, 'h': 0.04}]}
        f = reader.read_card(syn, 'unit', KNOWN)['fields']
        self.assertEqual((f['set'], f['number']), ('', ''))


class FromTheScoreRun(unittest.TestCase):
    """Real misses found by score.py over the official corpus (fixtures copied from the OCR cache), fixed test-first."""

    def test_upgrade_plus_boxes_vision_skipped_are_read_by_the_digit_reader(self):
        f = read('IC27_133', 'upgrade')['fields']
        self.assertEqual((f['upgradePower'], f['upgradeHp']), (1, 1), 'Vision returned nothing for the +1 boxes')

    def test_a_pilot_with_no_unit_rules_text_keeps_its_piloting_box_out_of_text(self):
        f = read('JTL_048', 'unit')['fields']       # the Piloting box slides UP when there is no unit text
        self.assertEqual(f['text'], '')
        self.assertTrue(f['epicAction'].startswith('Piloting ['), f['epicAction'])
        self.assertIn('upgrade on a friendly Vehicle', f['epicAction'])

    def test_a_dash_for_the_bullet_still_splits_the_traits(self):
        f = read('ASH_180', 'upgrade')['fields']    # 'ITEM- WEAPON': the OCR turned the bullet into a hyphen
        self.assertEqual(f['trait'], ['Item', 'Weapon'])

    def test_token_numbers_are_T_numbers(self):
        a = {a['id']: a for a in cardsdata.load_cards()}['TWI_T02']
        self.assertEqual(cardsdata.expected(a)['number'], 'T02')


class TextConfidence(unittest.TestCase):
    def test_rules_text_is_never_trusted_above_0_7(self):
        self.assertLessEqual(read('SOR_053', 'upgrade')['conf']['text'], 0.7)

    def test_a_stray_icon_letter_in_the_rules_lowers_confidence_and_says_why(self):
        r = read('SOR_235', 'event')                # the aspect icon came out as "non-i"
        self.assertLessEqual(r['conf']['text'], 0.5)
        self.assertTrue(any('icon' in n.lower() for n in r['notes']), r['notes'])


class PilotUnit(unittest.TestCase):
    def test_interceptor_ace(self):
        r = read('JTL_034', 'unit')            # the owner picked "Unit"; the word PILOTING gives it away
        self.assertEqual(r['suggestedKind'], 'unit_pilot')
        f = r['fields']
        self.assertEqual((f['title'], f['type'], f['arena']), ('Interceptor Ace', 'Unit', 'Ground'))
        self.assertEqual((f['cost'], f['power'], f['hp']), (3, 2, 3))
        self.assertEqual((f['upgradePower'], f['upgradeHp']), (2, 3))
        self.assertEqual(f['trait'], ['Imperial', 'Pilot'])
        self.assertTrue(f['text'].startswith('Grit'))
        self.assertTrue(f['epicAction'].startswith('Piloting ['), f['epicAction'])
        self.assertTrue(f['epicAction'].endswith('Attached unit gains Grit.'), f['epicAction'])
        self.assertLess(r['conf']['epicAction'], 0.6)
        self.assertTrue(any('icon' in n.lower() for n in r['notes']))


class Event(unittest.TestCase):
    def test_galactic_ambition(self):
        f = read('SOR_235', 'event')['fields']
        self.assertEqual((f['title'], f['type'], f['cost']), ('Galactic Ambition', 'Event', 7))
        self.assertEqual(f['trait'], ['Innate'])
        self.assertTrue(f['text'].startswith('Play a non'), f['text'])
        self.assertEqual((f['set'], f['number']), ('SOR', '235'))


class Upgrade(unittest.TestCase):
    def test_lukes_lightsaber(self):
        r = read('SOR_053', 'upgrade')
        f = r['fields']
        self.assertEqual((f['title'], f['type'], f['cost']), ("Luke's Lightsaber", 'Upgrade', 2), 'the OCR read the type as UPORADE')
        self.assertTrue(f['unique'])
        self.assertEqual((f['upgradePower'], f['upgradeHp']), (3, 1))
        self.assertEqual(f['trait'], ['Item', 'Weapon', 'Lightsaber'])
        self.assertTrue(f['text'].startswith('Attach to a non-'), f['text'])
        self.assertIn('\n', f['text'], 'two rules paragraphs')


class TokenUnit(unittest.TestCase):
    def test_battle_droid(self):
        f = read('TWI_T01', 'token_unit')['fields']
        self.assertEqual((f['title'], f['type'], f['arena']), ('Battle Droid', 'Token Unit', 'Ground'))
        self.assertEqual((f['cost'], f['power'], f['hp']), (0, 1, 1))
        self.assertEqual(f['trait'], ['Separatist', 'Droid', 'Trooper'])


class Mechanics(unittest.TestCase):
    def test_sort_into_zones_puts_the_footer_in_the_footer(self):
        z = reader.sort_into_zones(ocr('SOR_095'), 'unit')
        self.assertTrue(any('252' in l['text'] for l in z['footer']))
        self.assertTrue(any('BATTLEFIELD' in l['text'] for l in z['title']))

    def test_known_trait_correction(self):
        syn = {'width': 450, 'height': 628, 'lines': [{'text': 'REBEL • TROOPEA', 'conf': 1, 'x': 0.36, 'y': 0.64, 'w': 0.28, 'h': 0.03}]}
        f = reader.read_card(syn, 'unit', KNOWN)['fields']
        self.assertEqual(f['trait'], ['Rebel', 'Trooper'])

    def test_unreadable_returns_blank_not_a_crash(self):
        r = reader.read_card({'width': 450, 'height': 628, 'lines': []}, 'unit', KNOWN)
        self.assertEqual(r['fields']['title'], '')
        self.assertEqual(r['fields']['trait'], [])
        self.assertIsNone(r['fields']['cost'])
        self.assertEqual(r['conf']['title'], 0.0)

    def test_a_footer_set_that_is_not_a_known_set_is_left_blank(self):
        syn = {'width': 450, 'height': 628, 'lines': [{'text': 'XQZ•EN 12/200', 'conf': 1, 'x': 0.74, 'y': 0.95, 'w': 0.2, 'h': 0.02}]}
        f = reader.read_card(syn, 'unit', KNOWN)['fields']
        self.assertEqual(f['set'], '')


if __name__ == '__main__':
    unittest.main()
