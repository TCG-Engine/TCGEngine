#!/usr/bin/env python3
"""STABILITY of a multi-seed meta run's picture (skill `swusim-meta-bot-run`; owner 2026-12-11: canary 3 seeds, then 5, then 10 — "if 3 is
enough with 92% confidence, we don't need more").  Would more seeds change what the run says about the bots?

usage: stability.py <meta dir> <run dir> [--seeds N] [--min N=15] [--gap PP=8] [--boot B=2000] [--compare N2] [--project K1,K2]
  --seeds N     use only the run's first N seeds (tb001…tbN) — judge the 3- and 5-seed pictures from a later 10-seed run (seeds are nested)
  --min N       an archetype needs N+ replayed matches (analyzeArgs --min); --gap PP: the pool gap (bot − real, in points) beyond which an
                archetype is OVER / UNDER-performing (else IN-LINE)
  --compare N2  also compare the N-seed picture with the N2-seed one from the SAME run: how many archetype verdicts agree, and the
                correlation of their bot win rates

THE QUESTION, made concrete.  The picture = for each archetype (min matches) the VERDICT of its bot win rate against the real POOL win rate
(OVER > +gap, UNDER < −gap, else IN-LINE; against the sample's own real rate when the set has no pool.json), plus the style-bias line.
The bot-side noise is the seeds: every match's bot result is the mean over its k seeds. A BOOTSTRAP redraws, for every match, k of its seeds with
replacement, recomputes the picture, and counts how often each archetype keeps its verdict:
  verdict stability  = share of resamples in which that archetype keeps the verdict it has in the real run
  HEADLINE           = the MEAN verdict stability (the figure to hold against 92%), and the share of resamples where ALL verdicts hold at once
⚠ It measures noise from the seeds ONLY (the bots' shuffles) — not whether the real tournament data is representative. An archetype whose gap
sits near ±gap is unstable at any seed count: the list names them.
  --project K1,K2  PROJECTS the headline to K1/K2 seeds: the seed noise shrinks with 1/sqrt(seeds), so each resample's deviation from the run's
                   own win rate is scaled by sqrt(K/K1) and the verdicts are re-counted (the archetypes' TRUE rates are assumed = the observed ones)"""
import collections, os, random, sys
sys.path.insert(0, os.path.dirname(os.path.abspath(__file__)))
from common import load_matches, load_labels, load_run, load_pool, pool_wr, pearson

arg = lambda name, default: type(default)(sys.argv[sys.argv.index(name) + 1]) if name in sys.argv else default
if len(sys.argv) < 3: sys.exit(__doc__)
meta, run = sys.argv[1], sys.argv[2]
MIN, GAP, BOOT = arg('--min', 15), arg('--gap', 8.0), arg('--boot', 2000)
NSEEDS = arg('--seeds', 0); COMPARE = arg('--compare', 0)
rng = random.Random(7)

matches, label, POOL = load_matches(meta), load_labels(meta), load_pool(meta)
bot, fails = load_run(run)
all_seeds = sorted({k[2] for k in bot})
if NSEEDS: all_seeds = all_seeds[:NSEEDS]
by = collections.defaultdict(dict)
for (d1, d2, s), v in bot.items():
    if s in all_seeds: by[(d1, d2)][s] = v[0]


def per_match(seeds):
    """[(match, [(botA, botB) per seed on which both seat orders finished])] for the given seed list."""
    out = []
    for m in matches:
        g1, g2 = by.get((m['a'], m['b'])), by.get((m['b'], m['a']))
        if not g1 or not g2: continue
        S = [s for s in seeds if s in g1 and s in g2]
        if S: out.append((m, [((g1[s] == 1) + (g2[s] == 2), (g1[s] == 2) + (g2[s] == 1)) for s in S]))
    return out


def picture(pm, draws=None):
    """{archetype: (bot WR, matches)} — each match contributes the mean of its seeds' results, or of the seeds in draws[i]."""
    acc = collections.defaultdict(lambda: [0.0, 0.0, 0])
    for i, (m, sv) in enumerate(pm):
        use = [sv[j] for j in draws[i]] if draws else sv
        a = sum(x[0] for x in use) / len(use); b = sum(x[1] for x in use) / len(use)
        for k, bw, bl in ((m['ka'], a, b), (m['kb'], b, a)):
            x = acc[k]; x[0] += bw; x[1] += bl; x[2] += 1
    return {k: (x[0] / (x[0] + x[1]), x[2]) for k, x in acc.items() if x[2] >= MIN and x[0] + x[1]}


real_of = {}
for m in matches:   # the sample's own real WR, the fallback when the set holds no pool
    for k, w, l in ((m['ka'], m['w'], m['l']), (m['kb'], m['l'], m['w'])):
        x = real_of.setdefault(k, [0, 0]); x[0] += w; x[1] += l


def ref(k):
    p = pool_wr(POOL, k) if POOL else None
    return p[0] if p else (real_of[k][0] / max(1, sum(real_of[k])))


def verdict(wr, k):
    g = 100 * (wr - ref(k))
    return 'OVER' if g > GAP else 'UNDER' if g < -GAP else 'IN-LINE'


def stylebias(pic, style):
    w = collections.defaultdict(lambda: [0.0, 0])
    for k, (wr, n) in pic.items(): w[style[k]][0] += (wr - ref(k)) * n; w[style[k]][1] += n
    return {s: 100 * v[0] / v[1] for s, v in w.items() if v[1]}


style = {}
for m in matches: style.setdefault(m['ka'], m['sa']); style.setdefault(m['kb'], m['sb'])

pm = per_match(all_seeds)
K = len(all_seeds)
print(f'RUN {run}: {len(pm)}/{len(matches)} matches replayed on {K} seed(s) {all_seeds[0]}…{all_seeds[-1]} ({fails} failed games); reference = ' +
      (f"the POOL real win rate ({POOL['matches']} matches)" if POOL else "the sample's own real win rate (no pool.json)") + f'; OVER/UNDER beyond ±{GAP:g}pp; {BOOT} resamples')
base = picture(pm)
if K < 2: sys.exit('one seed: the seeds give no variance to resample — run with SEEDS>=2')
obs = {k: verdict(v[0], k) for k, v in base.items()}
keep = collections.Counter(); allhold = 0
wrs = collections.defaultdict(list); sb = collections.defaultdict(list); pear = []
PROJECT = [int(x) for x in sys.argv[sys.argv.index('--project') + 1].split(',')] if '--project' in sys.argv else []
proj_keep = {k2: collections.Counter() for k2 in PROJECT}; proj_all = collections.Counter()
for _ in range(BOOT):
    draws = [[rng.randrange(len(sv)) for _ in range(len(sv))] for m, sv in pm]
    pic = picture(pm, draws)
    ok = True
    for k, v in obs.items():
        wr = pic[k][0] if k in pic else None
        if wr is not None: wrs[k].append(wr)
        if wr is not None and verdict(wr, k) == v: keep[k] += 1
        else: ok = False
    allhold += ok
    for k2 in PROJECT:
        okp = True
        for k, v in obs.items():
            wr = pic.get(k, (None,))[0]
            w2 = None if wr is None else base[k][0] + (wr - base[k][0]) * (K / k2) ** 0.5
            if w2 is not None and verdict(w2, k) == v: proj_keep[k2][k] += 1
            else: okp = False
        proj_all[k2] += okp
    for s, v in stylebias(pic, style).items(): sb[s].append(v)
    ks = [k for k in pic if k in base]
    pear.append(pearson([ref(k) for k in ks], [pic[k][0] for k in ks]))
pct = lambda v, q: sorted(v)[min(len(v) - 1, int(q * len(v)))]
print(f"\n{'archetype':44s} n   bot WR [90% range]   ref   gap   verdict   stable")
for k in sorted(base, key=lambda k: -(base[k][0] - ref(k))):
    wr, n = base[k]; w = wrs[k]
    print(f"{label.get(k, k)[:44]:44s} {n:3d}  {wr:5.1%} [{pct(w, .05):5.1%}-{pct(w, .95):5.1%}]  {ref(k):5.1%} {100 * (wr - ref(k)):+5.1f}  {obs[k]:8s}  {keep[k] / BOOT:5.0%}")
bias = stylebias(base, style)
print('\nSTYLE BIAS (bot − reference, match-weighted) [90% range]: ' + '   '.join(
    f'{s} {bias[s]:+.1f} [{pct(sb[s], .05):+.1f},{pct(sb[s], .95):+.1f}]' for s in ['hyperaggro', 'softaggro', 'midrange', 'softcontrol', 'hardcontrol'] if s in bias))
ks = [k for k in base]; p0 = pearson([ref(k) for k in ks], [base[k][0] for k in ks])
print(f'PEARSON bot vs reference: {p0:+.2f} [{pct(pear, .05):+.2f}, {pct(pear, .95):+.2f}]')
mean_stab = sum(keep[k] for k in obs) / (BOOT * len(obs))
print(f'\nHEADLINE ({K} seeds): mean verdict stability {mean_stab:.1%} over {len(obs)} archetypes; all verdicts hold at once in {allhold / BOOT:.1%} of resamples;'
      f' {sum(1 for k in obs if keep[k] / BOOT < .92)} archetype(s) below 92% stable')
for k2 in PROJECT:
    ms = sum(proj_keep[k2][k] for k in obs) / (BOOT * len(obs))
    print(f'PROJECTED to {k2} seeds (noise x {(K / k2) ** 0.5:.2f}): mean verdict stability {ms:.1%}; all hold at once {proj_all[k2] / BOOT:.1%}; '
          f'{sum(1 for k in obs if proj_keep[k2][k] / BOOT < .92)} archetype(s) below 92%')
if COMPARE:
    seeds2 = sorted({k[2] for k in bot})[:COMPARE]
    by2 = collections.defaultdict(dict)
    for (d1, d2, s), v in bot.items():
        if s in seeds2: by2[(d1, d2)][s] = v[0]
    by_keep, by = by, by2
    pic2 = picture(per_match(seeds2)); by = by_keep
    common = [k for k in base if k in pic2]
    agree = sum(1 for k in common if verdict(pic2[k][0], k) == obs[k])
    print(f'COMPARE {K} vs {COMPARE} seeds: {agree}/{len(common)} archetype verdicts agree ({agree / max(1, len(common)):.0%}); '
          f'bot-WR correlation {pearson([base[k][0] for k in common], [pic2[k][0] for k in common]):+.3f}; '
          f'mean |ΔWR| {100 * sum(abs(base[k][0] - pic2[k][0]) for k in common) / max(1, len(common)):.1f}pp')
    for k in common:
        if verdict(pic2[k][0], k) != obs[k]: print(f'   differs: {label.get(k, k)[:44]:44s} {K}-seed {obs[k]} ({base[k][0]:.1%}) -> {COMPARE}-seed {verdict(pic2[k][0], k)} ({pic2[k][0]:.1%})')
