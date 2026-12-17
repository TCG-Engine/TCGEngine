"""reader.py on LEADERS: the pre-SKY front (power/HP printed as N/M in the Epic Action box, no cost shown), the SKY front (gold cost badge,
power/HP only on the back), and the back (the deployed unit). From saved Vision output + the images. No Vision at test time."""
import json, os, sys, unittest

HERE = os.path.dirname(os.path.dirname(os.path.abspath(__file__)))
sys.path.insert(0, HERE)
from PIL import Image  # noqa: E402
import cardsdata  # noqa: E402
import reader  # noqa: E402

KNOWN = reader.load_known()


def ocr(name):
    with open(os.path.join(HERE, 'fixtures', name + '.ocr.json')) as f:
        return json.load(f)


def image(cid):
    return Image.open(cardsdata.image_path(cid)).convert('RGB')


class Layout(unittest.TestCase):
    def test_the_pre_sky_front_is_old(self):
        self.assertEqual(reader.detect_leader_layout(image('SOR_009'), ocr('SOR_009')), 'old')

    def test_both_sky_fronts_are_sky(self):
        self.assertEqual(reader.detect_leader_layout(image('SKY_003'), ocr('SKY_003')), 'sky')
        self.assertEqual(reader.detect_leader_layout(image('SKY_014')), 'sky')

    def test_no_badge_and_no_pair_defaults_to_old(self):
        blank = Image.new('RGB', (628, 450), (20, 20, 20))
        self.assertEqual(reader.detect_leader_layout(blank, {'lines': []}), 'old')

    def test_a_gold_badge_alone_is_enough_for_sky(self):
        im = Image.new('RGB', (628, 450), (20, 20, 20))
        z = reader.ZONES['leader_front_sky']['zones']['costBadge']
        for x in range(int(z['x'] * 628), int((z['x'] + z['w']) * 628)):
            for y in range(int(z['y'] * 450), int((z['y'] + z['h']) * 450)):
                im.putpixel((x, y), (230, 150, 20))
        self.assertEqual(reader.detect_leader_layout(im, {'lines': []}), 'sky')


class PreSkyFront(unittest.TestCase):
    def read(self, **kw):
        return reader.read_card(ocr('SOR_009'), 'leader_front', KNOWN, image=image('SOR_009'), zone_ocr={'powerHp': ocr('SOR_009.powerHp')}, **kw)

    def test_leia_organa(self):
        r = self.read()
        f = r['fields']
        self.assertEqual(r['layout'], 'leader_front_old')
        self.assertEqual((f['title'], f['subtitle'], f['type']), ('Leia Organa', 'Alliance General', 'Leader'))
        self.assertEqual((f['power'], f['hp']), (3, 6))
        self.assertEqual(f['cost'], 5, 'cost is not printed; it is the number in the Epic Action text')
        self.assertEqual(f['trait'], ['Rebel', 'Official'])
        self.assertTrue(f['unique'])
        self.assertTrue(f['text'].startswith('Action'), f['text'])
        self.assertEqual(f['epicAction'], 'Epic Action: If you control 5 or more resources, deploy this leader.')
        self.assertEqual((f['set'], f['number']), ('SOR', '009'))

    def test_the_back_adds_arena_and_deploy_text(self):
        r = self.read(back_ocr=ocr('SOR_009_back'), back_image=image('SOR_009_back'))
        f = r['fields']
        self.assertEqual(f['arena'], 'Ground')
        self.assertTrue(f['deployText'].startswith('Raid 1'), f['deployText'])
        self.assertIn('attack with another', f['deployText'])
        self.assertEqual((f['power'], f['hp']), (3, 6), 'the front N/M stays the answer')


class SkyFront(unittest.TestCase):
    def test_kylo_ren_front_only(self):
        r = reader.read_card(ocr('SKY_003'), 'leader_front', KNOWN, image=image('SKY_003'))
        f = r['fields']
        self.assertEqual(r['layout'], 'leader_front_sky')
        self.assertEqual((f['title'], f['subtitle'], f['type']), ('Kylo Ren', 'Force Majeure', 'Leader'))
        self.assertEqual(f['cost'], 6, 'the gold badge')
        self.assertEqual((f['power'], f['hp']), (None, None))
        self.assertTrue(any('back' in n.lower() for n in r['notes']), r['notes'])
        self.assertEqual(f['epicAction'], 'Epic Action: If you control 6 or more resources, deploy this leader.')
        self.assertEqual(f['trait'], ['Force', 'First Order', 'Official'])

    def test_kylo_ren_with_the_back_gets_power_hp_arena_and_deploy_text(self):
        r = reader.read_card(ocr('SKY_003'), 'leader_front', KNOWN, image=image('SKY_003'), back_ocr=ocr('SKY_003_back'), back_image=image('SKY_003_back'))
        f = r['fields']
        self.assertEqual((f['power'], f['hp'], f['arena']), (3, 7, 'Ground'))
        self.assertTrue(f['deployText'].startswith('While a friendly unit is attacking'), f['deployText'])
        self.assertFalse(any('upload the back' in n.lower() for n in r['notes']), 'no "upload the back" note once it was given')
        self.assertEqual((f['set'], f['number']), ('SKY', '003'), 'the footer (3/267) sits under the gold badge')


class LongActionText(unittest.TestCase):
    def test_rey_long_action_text_spills_into_the_epic_box_zone_but_stays_in_text(self):
        r = reader.read_card(ocr('SKY_014'), 'leader_front', KNOWN, image=image('SKY_014'))
        f = r['fields']
        self.assertEqual((f['title'], f['cost']), ('Rey', 7))
        self.assertTrue(f['text'].startswith('Action'), f['text'])
        self.assertTrue(f['text'].rstrip().endswith('random order.)'), f['text'][-60:])
        self.assertTrue(f['epicAction'].startswith('Epic Action:'), f['epicAction'])
        self.assertNotIn('random order', f['epicAction'])


    def test_action_text_running_into_the_epic_zone_follows_the_epic_action_row(self):
        L = lambda text, y: {'text': text, 'conf': 1, 'x': 0.48, 'y': y, 'w': 0.40, 'h': 0.05}
        syn = {'width': 628, 'height': 450, 'lines': [
            L('Action [x]: Do a long thing that', 0.40), L('keeps going and going until', 0.46), L('the very last line.', 0.68),      # 0.68 is INSIDE the epic zone
            L('Epic Action: If you control 5 or', 0.74), L('more resources, deploy this leader.', 0.79)]}
        f = reader.read_card(syn, 'leader_front_old', KNOWN)['fields']
        self.assertTrue(f['text'].endswith('the very last line.'), f['text'])
        self.assertEqual(f['epicAction'], 'Epic Action: If you control 5 or more resources, deploy this leader.')
        self.assertEqual(f['cost'], 5)


    def test_a_tall_epic_box_starts_above_its_zone_so_the_split_is_the_epic_action_row(self):
        r = reader.read_card(ocr('TWI_011'), 'leader_front', KNOWN, image=image('TWI_011'), zone_ocr={'powerHp': ocr('TWI_011.powerHp')})
        f = r['fields']                                   # Ahsoka's epic text is 4 lines: its first line sits in the rules zone
        self.assertTrue(f['epicAction'].startswith('Epic Action:'), f['epicAction'])
        self.assertEqual(f['cost'], 5)
        self.assertNotIn('Epic Action', f['text'])
        self.assertEqual((f['power'], f['hp']), (3, 6))


class Robustness(unittest.TestCase):
    def test_unreadable_returns_blank(self):
        r = reader.read_card({'width': 628, 'height': 450, 'lines': []}, 'leader_front', KNOWN)
        self.assertEqual((r['fields']['title'], r['fields']['cost']), ('', None))

    def test_a_front_without_an_image_still_reads_text(self):
        r = reader.read_card(ocr('SOR_009'), 'leader_front', KNOWN)        # no image: layout from the text pair / default
        self.assertEqual(r['fields']['title'], 'Leia Organa')


if __name__ == '__main__':
    unittest.main()
