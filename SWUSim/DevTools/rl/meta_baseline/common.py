"""Shared loaders for the meta-baseline tools (skill `swusim-meta-bot-run`).

A META DIR (e.g. SWUSim/BotFixtures/meta-baselines/ash) holds one tournament set, frozen:
  fixtures.tar.gz   every player's real list as a fixture (main deck + Sideboard section), named <melee DecklistId>.txt
  matches.tsv.gz    one row per real match: srcA srcB gamesWonA gamesLostA draws archKeyA archKeyB styleA styleB
  labels.json       archetype key -> human label ("Director Krennic (LAW) · Blue 30HP")
  events.txt        the melee tournament ids (tournamentLink) the set was built from
  baseline/         the frozen bot run everything is compared against: bot_games.tsv.gz (deck1 deck2 winner rounds),
                    matrix.json, analysis.txt, meta.json
A RUN DIR is a sweep_fixtures.sh output dir (results.tsv) made by run.sh.
"""
import gzip, json, math, os, statistics, collections


def _open(path):
    return gzip.open(path, 'rt') if path.endswith('.gz') else open(path)


def on_ibh_base(key):
    """True for an archetype key (LEADER|BASE) on an Intro Battle: Hoth base (IBH_002 Echo Caverns, IBH_054 Forward Command Post).
    Those bases are double-sided: the real lists played the 30 HP side, the sims play the 20 HP intro side (owner 2026-10-12:
    keep 20 in the sims, ignore these matches in the analyses)."""
    return key.split('|', 1)[-1].startswith('IBH_')


def load_matches(meta, include_ibh=False):
    """The real matches; by default without any match where either deck is on an Intro Battle: Hoth base (see on_ibh_base)."""
    out = []
    for l in _open(os.path.join(meta, 'matches.tsv.gz')):
        p = l.rstrip('\n').split('\t')
        if len(p) < 9: continue
        a, b, w, lo, dr, ka, kb, sa, sb = p[:9]
        if not include_ibh and (on_ibh_base(ka) or on_ibh_base(kb)): continue
        out.append(dict(a=a, b=b, w=int(w), l=int(lo), d=int(dr), ka=ka, kb=kb, sa=sa, sb=sb))
    return out


def pool_from_matches(matches):
    """{archetype: [gamesWon, gamesLost, matches]} over a list of load_matches() rows — every real match both sides played in."""
    out = {}
    for m in matches:
        for k, w, l in ((m['ka'], m['w'], m['l']), (m['kb'], m['l'], m['w'])):
            x = out.setdefault(k, [0, 0, 0]); x[0] += w; x[1] += l; x[2] += 1
    return out


def load_pool(meta):
    """The FULL-FIELD real results of a SCREENED-SAMPLE set (<meta>/pool.json, written by pool.py), or None. A sample of a few hundred
    matches says little about a 30-match archetype (IC27, 2026-12-11: Mace Red's 33 sampled sides went 35% against 55% over all 212), so
    analyze.py prints the pool's game win rate beside the sample's."""
    path = os.path.join(meta, 'pool.json')
    return json.load(open(path)) if os.path.exists(path) else None


def pool_wr(pool, key):
    """(pool real game WR, pool matches) for an archetype, or None when the pool does not know it or has no decided games."""
    x = (pool or {}).get('archetypes', {}).get(key)
    return (x[0] / (x[0] + x[1]), x[2]) if x and x[0] + x[1] else None


def load_labels(meta):
    return json.load(open(os.path.join(meta, 'labels.json')))


DEFAULT_SEED = 'tb001'   # the one seed every pre-2026-12-11 run and baseline was played on


def load_run(run_dir):
    """(deck1, deck2, seed) -> (winner seat 1/2 or 0, rounds) from a sweep's results.tsv. Failed games are skipped.
    A run played on N seeds (run.sh SEEDS=N: tb001…tbNNN) holds N games per ordered pair; a one-seed run holds one."""
    bot, fails = {}, 0
    for l in open(os.path.join(run_dir, 'results.tsv')):
        p = l.rstrip('\n').split('\t')
        if len(p) < 5: continue
        d1, d2, s, m, r = p[:5]
        if not m.startswith('SWUBOT_METRICS ') or '"fail":0' not in r: fails += 1; continue
        met = json.loads(m.split(' ', 1)[1])
        bot[(d1, d2, s)] = (int(met.get('winner', 0) or 0), int(met.get('rounds', 0) or 0))
    return bot, fails


def load_baseline(meta):
    """The frozen baseline's games, keyed like load_run. bot_games.tsv.gz is 'deck1 deck2 winner rounds [seed]' — a baseline frozen before the
    multi-seed runs has no seed column and was played on DEFAULT_SEED."""
    path = os.path.join(meta, 'baseline', 'bot_games.tsv.gz')
    if not os.path.exists(path): return None
    bot = {}
    for l in _open(path):
        p = l.rstrip('\n').split('\t')
        bot[(p[0], p[1], p[4] if len(p) > 4 else DEFAULT_SEED)] = (int(p[2]), int(p[3]))
    return bot


def seeds_of(bot):
    return sorted({k[2] for k in bot})


def replay(matches, bot):
    """Attach the bot's games to each real match: botA / botB = games each side won PER SEED PAIR (0-2), averaged over the seeds on which BOTH
    seat orders of the pair finished — a one-seed run gives the plain 0-2 integers (as floats). m['seeds'] = how many seeds that was."""
    by = collections.defaultdict(dict)                      # (d1, d2) -> {seed: winner}
    for (d1, d2, s), v in bot.items(): by[(d1, d2)][s] = v[0]
    done = []
    for m in matches:
        g1 = by.get((m['a'], m['b'])); g2 = by.get((m['b'], m['a']))
        if not g1 or not g2: continue
        S = sorted(set(g1) & set(g2))
        if not S: continue
        m = dict(m); m['seeds'] = len(S)
        m['botA'] = sum((g1[s] == 1) + (g2[s] == 2) for s in S) / len(S)
        m['botB'] = sum((g1[s] == 2) + (g2[s] == 1) for s in S) / len(S)
        done.append(m)
    return done


def archetypes(done, min_matches=30):
    """[(key, realWR, botWR, matches, style)] for archetypes with min_matches+ replayed matches."""
    arch = collections.defaultdict(lambda: {'rw': 0, 'rl': 0, 'bw': 0, 'bl': 0, 'n': 0, 'style': collections.Counter()})
    for m in done:
        for k, s, rw, rl, bw, bl in ((m['ka'], m['sa'], m['w'], m['l'], m['botA'], m['botB']),
                                     (m['kb'], m['sb'], m['l'], m['w'], m['botB'], m['botA'])):
            x = arch[k]; x['rw'] += rw; x['rl'] += rl; x['bw'] += bw; x['bl'] += bl; x['n'] += 1; x['style'][s] += 1
    return [(k, x['rw'] / (x['rw'] + x['rl']), x['bw'] / (x['bw'] + x['bl']), x['n'], x['style'].most_common(1)[0][0])
            for k, x in arch.items() if x['n'] >= min_matches and x['rw'] + x['rl'] and x['bw'] + x['bl']]


def cells(done):
    """Ordered (deck, opp) archetype pairs -> [realWon, realLost, botWon, botLost, matches]."""
    c = collections.defaultdict(lambda: [0, 0, 0, 0, 0])
    for m in done:
        if m['ka'] in ('', 'None') or m['kb'] in ('', 'None') or m['ka'] == m['kb']: continue
        for d, o, rw, rl, bw, bl in ((m['ka'], m['kb'], m['w'], m['l'], m['botA'], m['botB']),
                                     (m['kb'], m['ka'], m['l'], m['w'], m['botB'], m['botA'])):
            x = c[(d, o)]; x[0] += rw; x[1] += rl; x[2] += bw; x[3] += bl; x[4] += 1
    return c


def styles(done):
    s = collections.defaultdict(collections.Counter)
    for m in done: s[m['ka']][m['sa']] += 1; s[m['kb']][m['sb']] += 1
    return {k: v.most_common(1)[0][0] for k, v in s.items()}


def pearson(x, y):
    if len(x) < 3: return float('nan')
    mx, my = statistics.mean(x), statistics.mean(y)
    sx = math.sqrt(sum((a - mx) ** 2 for a in x)); sy = math.sqrt(sum((b - my) ** 2 for b in y))
    return sum((a - mx) * (b - my) for a, b in zip(x, y)) / (sx * sy) if sx and sy else float('nan')


def _rank(v):
    o = sorted(range(len(v)), key=lambda i: v[i]); r = [0.0] * len(v); i = 0
    while i < len(o):
        j = i
        while j + 1 < len(o) and v[o[j + 1]] == v[o[i]]: j += 1
        for k in range(i, j + 1): r[o[k]] = (i + j) / 2
        i = j + 1
    return r


def spearman(x, y): return pearson(_rank(x), _rank(y))


def sign_p(a, b):
    n = a + b
    if n == 0: return 1.0
    return min(1.0, 2 * sum(math.comb(n, i) for i in range(0, min(a, b) + 1)) / 2 ** n)
