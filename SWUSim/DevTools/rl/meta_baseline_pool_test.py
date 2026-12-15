# SWUSim/DevTools/rl/meta_baseline_pool_test.py — a SCREENED-SAMPLE meta set (IC27, 2026-12-11) keeps the full field's real results in
# <meta>/pool.json (pool.py), and analyze.py prints each archetype's POOL game win rate next to the sample's, ranking by the gap to it.
# A set without pool.json prints exactly what it always did.
#   python3 SWUSim/DevTools/rl/meta_baseline_pool_test.py
import gzip, json, os, subprocess, sys, tempfile
HERE = os.path.dirname(os.path.abspath(__file__))
sys.path.insert(0, os.path.join(HERE, 'meta_baseline'))
from common import pool_wr

# ---- pool.py: every real match counts for BOTH sides; games won/lost per archetype; Intro Battle: Hoth bases are dropped like load_matches
full = tempfile.mkdtemp()
rows = [
    ('a1', 'b1', 2, 0, 'X', 'Y'),                 # X +2-0, Y +0-2
    ('a2', 'b2', 1, 2, 'X', 'Y'),                 # X +1-2, Y +2-1
    ('a3', 'a4', 2, 1, 'X', 'X'),                 # mirror: X is both sides: +2-1 and +1-2
    ('c1', 'd1', 2, 0, 'LAW_008|IBH_054', 'Y'),   # IBH base: dropped
]
src = os.path.join(full, 'matches.tsv')
with open(src, 'w') as f:
    for a, b, w, l, ka, kb in rows: f.write(f'{a}\t{b}\t{w}\t{l}\t0\t{ka}\t{kb}\tmidrange\tmidrange\n')
out = os.path.join(full, 'pool.json')
r = subprocess.run(['python3', os.path.join(HERE, 'meta_baseline', 'pool.py'), src, out], capture_output=True, text=True)
assert r.returncode == 0, r.stdout + r.stderr
pool = json.load(open(out))
assert pool['matches'] == 3, pool
assert pool['archetypes']['X'] == [6, 5, 4], pool            # games won 2+1+2+1, lost 0+2+1+2, matches 1+1+2
assert pool['archetypes']['Y'] == [2, 3, 2], pool
assert 'LAW_008|IBH_054' not in pool['archetypes'], pool
assert pool_wr(pool, 'X') == (6 / 11, 4) and pool_wr(pool, 'nobody') is None and pool_wr(None, 'X') is None

# ---- analyze.py on a one-match sample whose pool win rates differ from the sample's
meta = tempfile.mkdtemp()
with gzip.open(os.path.join(meta, 'matches.tsv.gz'), 'wt') as f:
    f.write('p\tq\t0\t2\t0\tX\tY\tmidrange\tsoftcontrol\n')            # the sample's X lost 0-2; Y won 2-0
with open(os.path.join(meta, 'labels.json'), 'w') as f: f.write('{"X":"Xray Deck","Y":"Yankee Deck"}')
run = tempfile.mkdtemp()
with open(os.path.join(run, 'results.tsv'), 'w') as f:
    for d1, d2 in (('p', 'q'), ('q', 'p')):
        f.write(f'{d1}\t{d2}\ttb001\tSWUBOT_METRICS {{"winner":1,"rounds":7}}\t{{"fail":0}}\n')   # seat 1 wins both: every deck 1-1 = 50%
args = ['python3', os.path.join(HERE, 'meta_baseline', 'analyze.py'), meta, run, '--no-baseline', '--min', '1']
plain = subprocess.run(args, capture_output=True, text=True).stdout
assert 'POOL' not in plain, plain                                    # no pool.json: nothing new is printed
assert 'most under-performing:' in plain and 'most over-performing:' in plain, plain

with open(os.path.join(meta, 'pool.json'), 'w') as f:
    json.dump({'matches': 50, 'archetypes': {'X': [60, 40, 25], 'Y': [30, 70, 25]}}, f)
withpool = subprocess.run(args, capture_output=True, text=True).stdout
assert 'ARCHETYPES vs POOL real (full field, 50 real matches): 2' in withpool, withpool
assert 'STYLE BIAS vs POOL' in withpool, withpool
assert 'most under-performing (ranked by the gap to the POOL):' in withpool, withpool
# X: sample real 0%, pool 60%, bot 50%  -> gap vs sample +50.0, vs POOL -10.0 (the pool says the bot UNDER-plays it)
# Y: sample real 100%, pool 30%, bot 50% -> gap vs sample -50.0, vs POOL +20.0 (the pool says it OVER-plays)
xl = [l for l in withpool.splitlines() if 'Xray Deck' in l][0]
yl = [l for l in withpool.splitlines() if 'Yankee Deck' in l][0]
assert 'POOL real 60% (n=25)' in xl and 'gap vs POOL -10.0' in xl and 'gap +50.0' in xl, xl
assert 'POOL real 30% (n=25)' in yl and 'gap vs POOL +20.0' in yl and 'gap -50.0' in yl, yl
# the lists rank by the POOL gap: X (-10.0) is the most under-performing line, Y (+20.0) the most over-performing line
lines = withpool.splitlines()
under = lines.index('most under-performing (ranked by the gap to the POOL):')
over = lines.index('most over-performing (ranked by the gap to the POOL):')
assert 'Xray Deck' in lines[under + 1] and 'Yankee Deck' in lines[over + 1], withpool
print('ALL PASS')
