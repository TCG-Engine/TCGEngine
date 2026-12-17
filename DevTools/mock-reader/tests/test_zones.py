"""zones.json: structure, and that REAL OCR lines from the fixtures fall inside the zones they belong to (the table is the single
source of truth for the parser AND the page's guide overlay, so it is checked against measured text positions).

  python3 -m unittest discover -s DevTools/mock-reader/tests -p 'test_zones.py'
"""
import json, os, unittest

HERE = os.path.dirname(os.path.dirname(os.path.abspath(__file__)))
with open(os.path.join(HERE, 'zones.json')) as _f:
    ZONES = json.load(_f)['kinds']
FIX = os.path.join(HERE, 'fixtures')

KINDS = {'unit', 'unit_pilot', 'event', 'upgrade', 'token_unit', 'base', 'leader_front_old', 'leader_front_sky', 'leader_back'}
LANDSCAPE = {'base', 'leader_front_old', 'leader_front_sky'}
REQUIRED = {
    'unit': {'subtitle', 'typeHeader', 'arenaHeader', 'title', 'cost', 'aspects', 'power', 'hp', 'traits', 'rules', 'footer'},
    'unit_pilot': {'subtitle', 'typeHeader', 'arenaHeader', 'title', 'cost', 'aspects', 'power', 'hp', 'rules', 'pilotBox', 'pilotBanner', 'upgradePower', 'upgradeHp', 'traits', 'footer'},
    'event': {'typeHeader', 'title', 'cost', 'aspects', 'traits', 'rules', 'footer'},
    'upgrade': {'subtitle', 'typeHeader', 'title', 'cost', 'aspects', 'rules', 'upgradePower', 'upgradeHp', 'traits', 'footer'},
    'token_unit': {'typeHeader', 'arenaHeader', 'title', 'cost', 'power', 'hp', 'traits', 'footer'},
    'base': {'typeHeader', 'title', 'hp', 'rules', 'traits', 'footer'},
    'leader_front_old': {'typeHeader', 'title', 'subtitle', 'aspects', 'rules', 'epicBox', 'powerHp', 'traits', 'footer'},
    'leader_front_sky': {'typeHeader', 'title', 'subtitle', 'aspects', 'rules', 'epicBox', 'costBadge', 'traits', 'footer'},
    'leader_back': {'typeHeader', 'arenaHeader', 'title', 'subtitle', 'cost', 'power', 'hp', 'traits', 'rules', 'footer'},
}


def center(l):
    return l['x'] + l['w'] / 2.0, l['y'] + l['h'] / 2.0


def inside(z, l):
    cx, cy = center(l)
    return z['x'] <= cx <= z['x'] + z['w'] and z['y'] <= cy <= z['y'] + z['h']


def load(name):
    with open(os.path.join(FIX, name + '.ocr.json')) as f:
        return json.load(f)


def find(ocr, needle):
    hits = [l for l in ocr['lines'] if needle.lower() in l['text'].lower()]
    if not hits:
        raise AssertionError('fixture has no line containing %r: %s' % (needle, [l['text'] for l in ocr['lines']]))
    return hits[0]


class Structure(unittest.TestCase):
    def test_every_kind_present_with_its_canvas(self):
        self.assertEqual(set(ZONES), KINDS)
        for k, v in ZONES.items():
            want = (628, 450) if k in LANDSCAPE else (450, 628)
            self.assertEqual((v['w'], v['h']), want, k)

    def test_required_zones_exist(self):
        for k, need in REQUIRED.items():
            self.assertTrue(need <= set(ZONES[k]['zones']), '%s is missing %s' % (k, sorted(need - set(ZONES[k]['zones']))))

    def test_rectangles_are_inside_the_canvas_and_labelled(self):
        for k, v in ZONES.items():
            for name, z in v['zones'].items():
                for f in 'xywh':
                    self.assertIn(f, z, '%s.%s' % (k, name))
                self.assertTrue(0 <= z['x'] and 0 <= z['y'] and z['w'] > 0 and z['h'] > 0, '%s.%s' % (k, name))
                self.assertTrue(z['x'] + z['w'] <= 1.0001 and z['y'] + z['h'] <= 1.0001, '%s.%s leaves the canvas' % (k, name))
                self.assertTrue(z.get('label'), '%s.%s has no label' % (k, name))

    def test_leader_layouts_differ_where_they_should(self):
        self.assertIn('costBadge', ZONES['leader_front_sky']['zones'])
        self.assertNotIn('powerHp', ZONES['leader_front_sky']['zones'])
        self.assertIn('powerHp', ZONES['leader_front_old']['zones'])
        self.assertNotIn('costBadge', ZONES['leader_front_old']['zones'])

    def test_pilot_stats_sit_higher_than_a_units(self):
        self.assertLess(ZONES['unit_pilot']['zones']['power']['y'], ZONES['unit']['zones']['power']['y'])
        self.assertGreater(ZONES['unit_pilot']['zones']['traits']['y'], ZONES['unit']['zones']['traits']['y'])


class RealTextLandsInsideItsZone(unittest.TestCase):
    """Each expectation is (fixture, kind, zone, a substring of the OCR line that must lie in it)."""
    CASES = [
        ('SOR_095', 'unit', 'typeHeader', 'UNIT'), ('SOR_095', 'unit', 'arenaHeader', 'GROUND'), ('SOR_095', 'unit', 'title', 'BATTLEFIELD'),
        ('SOR_095', 'unit', 'cost', '2'), ('SOR_095', 'unit', 'traits', 'REBEL'), ('SOR_095', 'unit', 'footer', '252'),
        ('JTL_034', 'unit_pilot', 'title', 'INTERCEPTOR ACE'), ('JTL_034', 'unit_pilot', 'rules', 'GRIT'), ('JTL_034', 'unit_pilot', 'pilotBox', 'PILOTING'),
        ('JTL_034', 'unit_pilot', 'upgradePower', '+2'), ('JTL_034', 'unit_pilot', 'upgradeHp', '+3'), ('JTL_034', 'unit_pilot', 'traits', 'IMPERIAL'),
        ('JTL_034', 'unit_pilot', 'footer', '202'),
        ('SOR_235', 'event', 'typeHeader', 'EVENT'), ('SOR_235', 'event', 'title', 'GALACTIC'), ('SOR_235', 'event', 'traits', 'INNATE'),
        ('SOR_235', 'event', 'rules', 'for free'), ('SOR_235', 'event', 'footer', '235'),
        ('SOR_053', 'upgrade', 'typeHeader', 'UP'),   # the OCR reads UPGRADE as 'UPORADE'; the reader must tolerate it
        ('SOR_053', 'upgrade', 'title', "LUKE'S LIGHTSABER"), ('SOR_053', 'upgrade', 'rules', 'Attach to'),
        ('SOR_053', 'upgrade', 'upgradePower', '+3'), ('SOR_053', 'upgrade', 'upgradeHp', '+1'), ('SOR_053', 'upgrade', 'traits', 'ITEM'),
        ('TWI_T01', 'token_unit', 'typeHeader', 'TOKEN'), ('TWI_T01', 'token_unit', 'title', 'BATTLE DROID'), ('TWI_T01', 'token_unit', 'traits', 'SEPARATIST'),
        ('SOR_022', 'base', 'typeHeader', 'BASE'), ('SOR_022', 'base', 'title', 'ENERGY CONVERSION'), ('SOR_022', 'base', 'hp', '25'),
        ('SOR_022', 'base', 'rules', 'Epic Action'), ('SOR_022', 'base', 'footer', '022'),
        ('SOR_009', 'leader_front_old', 'typeHeader', 'LEADER'), ('SOR_009', 'leader_front_old', 'title', 'LEIA'), ('SOR_009', 'leader_front_old', 'subtitle', 'ALLIAN'),
        ('SOR_009', 'leader_front_old', 'rules', 'Action ['), ('SOR_009', 'leader_front_old', 'epicBox', 'Epic Action'), ('SOR_009', 'leader_front_old', 'traits', 'REBEL •'),
        ('SOR_009', 'leader_front_old', 'footer', '009'),
        ('SKY_003', 'leader_front_sky', 'title', 'KYLO'), ('SKY_003', 'leader_front_sky', 'subtitle', 'FORCE MAJEURE'), ('SKY_003', 'leader_front_sky', 'epicBox', 'Epic Action'),
        ('SKY_003', 'leader_front_sky', 'traits', 'FIRST ORDER'), ('SKY_003', 'leader_front_sky', 'footer', 'SKY'),
        ('SOR_009_back', 'leader_back', 'typeHeader', 'LEADER UNIT'), ('SOR_009_back', 'leader_back', 'arenaHeader', 'GROUND'), ('SOR_009_back', 'leader_back', 'title', 'LEIA'),
        ('SOR_009_back', 'leader_back', 'subtitle', 'ALLIANCE'), ('SOR_009_back', 'leader_back', 'cost', '5'), ('SOR_009_back', 'leader_back', 'traits', 'OFFICIAL'),
        ('SOR_009_back', 'leader_back', 'rules', 'RAID'),
        ('SKY_003_back', 'leader_back', 'hp', '7'), ('SKY_003_back', 'leader_back', 'traits', 'FIRST ORDER'), ('SKY_003_back', 'leader_back', 'rules', 'While a friendly'),
    ]

    def test_cases(self):
        bad = []
        for fx, kind, zone, needle in self.CASES:
            ocr = load(fx)
            line = find(ocr, needle)
            z = ZONES[kind]['zones'][zone]
            if not inside(z, line):
                bad.append('%s %s.%s: %r centre %.2f,%.2f not in %s' % (fx, kind, zone, line['text'], *center(line), (z['x'], z['y'], z['w'], z['h'])))
        self.assertEqual(bad, [], '\n' + '\n'.join(bad))


if __name__ == '__main__':
    unittest.main()
