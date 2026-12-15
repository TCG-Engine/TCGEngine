# SWUSim/DevTools/rl/meta_baseline_seeds_test.py — a meta run can be played on N SEEDS (run.sh SEEDS=N, owner 2026-12-11: "run the mini tournament
# 10 times"): each match's bot result is the MEAN over its seeds, arms pair with the baseline seed by seed, a 4-column (pre-seed) baseline counts as
# seed tb001, and the speed set ranks a game by its mean length.
#   python3 SWUSim/DevTools/rl/meta_baseline_seeds_test.py
import gzip, json, os, subprocess, sys, tempfile
HERE = os.path.dirname(os.path.abspath(__file__))
sys.path.insert(0, os.path.join(HERE, 'meta_baseline'))
import speed_set

meta = tempfile.mkdtemp()
with gzip.open(os.path.join(meta, 'matches.tsv.gz'), 'wt') as f:
    f.write('p\tq\t2\t0\t0\tX\tY\tmidrange\tsoftcontrol\n')          # the one real match: X beat Y 2-0
with open(os.path.join(meta, 'labels.json'), 'w') as f: f.write('{"X":"Xray Deck","Y":"Yankee Deck"}')


def results(path, per_seed):
    """per_seed = {seed: (winner of (p,q), winner of (q,p))}"""
    with open(path, 'w') as f:
        for sd, (w1, w2) in per_seed.items():
            for (d1, d2), w in ((('p', 'q'), w1), (('q', 'p'), w2)):
                f.write(f'{d1}\t{d2}\t{sd}\tSWUBOT_METRICS {{"winner":{w},"rounds":6}}\t{{"fail":0}}\n')


# seeds 1 and 2: p wins BOTH games ((p,q) seat 1, (q,p) seat 2); seed 3: p loses both  => X's bot result is (2 + 2 + 0) / 3 games per pair
run = tempfile.mkdtemp()
results(os.path.join(run, 'results.tsv'), {'tb001': (1, 2), 'tb002': (1, 2), 'tb003': (2, 1)})
args = ['python3', os.path.join(HERE, 'meta_baseline', 'analyze.py'), meta, run, '--min', '1']
out = subprocess.run(args + ['--no-baseline'], capture_output=True, text=True).stdout
assert '1/1 real matches replayed, 6 games' in out, out
assert '3 seeds tb001…tb003' in out, out
xl = [l for l in out.splitlines() if 'Xray Deck' in l][0]
yl = [l for l in out.splitlines() if 'Yankee Deck' in l][0]
assert 'bot 67%' in xl and 'bot 33%' in yl, out                      # the mean over the 3 seeds, not the first seed's 100% / 0%

# a seed on which only ONE seat order finished is left out of that match's mean (never half a pair)
with open(os.path.join(run, 'results.tsv'), 'a') as f:
    f.write('p\tq\ttb004\tSWUBOT_METRICS {"winner":2,"rounds":6}\t{"fail":0}\n')
out = subprocess.run(args + ['--no-baseline'], capture_output=True, text=True).stdout
assert 'bot 67%' in [l for l in out.splitlines() if 'Xray Deck' in l][0], out

# paired with a 5-column baseline: p wins every game on every seed -> only seed 3's two games change winner
os.makedirs(os.path.join(meta, 'baseline'))
with gzip.open(os.path.join(meta, 'baseline', 'bot_games.tsv.gz'), 'wt') as f:
    for sd in ('tb001', 'tb002', 'tb003'):
        f.write(f'p\tq\t1\t6\t{sd}\nq\tp\t2\t6\t{sd}\n')
out = subprocess.run(args, capture_output=True, text=True).stdout
assert 'games compared 6   winner changed in 2 ' in out, out
# the per-style tally covers EVERY shared seed: on seed 3 Y's deck (softcontrol) newly won both games and X's (midrange) newly lost them
tally = {l.split()[0]: l.split() for l in out.splitlines() if l.strip().split(' ')[0] in ('midrange', 'softcontrol')}
assert tally['softcontrol'][1:4] == ['2', ':', '0'] and tally['midrange'][1:4] == ['0', ':', '2'], out
# a 4-column (pre-seed) baseline was played on tb001: only that seed pairs, and p won both games in both
with gzip.open(os.path.join(meta, 'baseline', 'bot_games.tsv.gz'), 'wt') as f:
    f.write('p\tq\t1\t6\nq\tp\t2\t6\n')
out = subprocess.run(args, capture_output=True, text=True).stdout
assert 'games compared 2   winner changed in 0 ' in out, out

# speed set: a pair's length is its MEAN rounds over the seeds. A is 2 rounds then 8 (mean 5, max 8); B is 6 and 6 (mean 6, max 6); pct 50 keeps
# the longer by MEAN = B (a max would pick A)
run2 = tempfile.mkdtemp(); os.makedirs(os.path.join(run2, 'sweep'))
with open(os.path.join(run2, 'sweep', 'results.tsv'), 'w') as f:
    for d1, d2, sd, rounds in (('a1', 'a2', 'tb001', 2), ('a1', 'a2', 'tb002', 8), ('b1', 'b2', 'tb001', 6), ('b1', 'b2', 'tb002', 6)):
        f.write(f'{d1}\t{d2}\t{sd}\tSWUBOT_METRICS {{"winner":1,"rounds":{rounds}}}\t[RESULT] {{"fail":0,"steps":{rounds * 10}}}\n')
info = speed_set.build(meta, run2, pct=50)
assert info['games'] == 1 and open(os.path.join(meta, 'baseline', 'speed.games')).read() == 'b1 b2\n', info
print('ALL PASS')
