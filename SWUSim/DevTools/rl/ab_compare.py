#!/usr/bin/env python3
"""Paired A/B of a treated SEAT against the same games played by the untreated bot (jobs-mode results.tsv files).
    python3 SWUSim/DevTools/rl/ab_compare.py <control results.tsv> <treated results.tsv> --seat 1 [--fixtures SWUSim/BotFixtures/ic27-meta-2026-12]
Games are matched on (deck1, deck2, seed); the unit is "did the TREATED seat's deck win" (treated seat N = 1 or 2). Discordant pairs: b = control won / treated lost,
c = control lost / treated won. net = c - b; two-sided exact binomial (McNemar) p. Also per treated-deck style group. Failed games on either side are dropped and counted."""
import argparse, json, math, os, re, collections

def load(path):
    out = {}
    for l in open(path):
        p = l.rstrip('\n').split('\t')
        if len(p) < 6 or not p[3].startswith('SWUBOT_METRICS '):
            continue
        r = json.loads(p[4][9:]) if p[4].startswith('[RESULT] ') else {}
        if r.get('fail', 1) != 0:
            continue
        m = json.loads(p[3].split(' ', 1)[1]); out[(p[0], p[1], p[2])] = m['winner']
    return out

def binom_p(b, c):
    n = b + c
    if n == 0: return 1.0
    k = min(b, c)
    tail = sum(math.comb(n, i) for i in range(0, k + 1)) / 2 ** n
    return min(1.0, 2 * tail)

def style_of(fixtures):
    st = {}
    if fixtures:
        for f in os.listdir(fixtures):
            if f.endswith('.txt'):
                m = re.search(r'^# Style:\s*(\S+)', open(os.path.join(fixtures, f)).read(), re.M)
                st[f[:-4]] = m.group(1) if m else '?'
    return st

def compare(cpath, tpath, seat, fixtures=None):
    C, T = load(cpath), load(tpath); st = style_of(fixtures)
    keys = sorted(set(C) & set(T))
    b = c = 0; by = collections.defaultdict(lambda: [0, 0, 0])   # group -> [b, c, n]
    for k in keys:
        cw, tw = C[k] == seat, T[k] == seat
        g = st.get(k[0] if seat == 1 else k[1], '?')
        by[g][2] += 1
        if cw and not tw: b += 1; by[g][0] += 1
        elif tw and not cw: c += 1; by[g][1] += 1
    return {'pairs': len(keys), 'controlWins': sum(1 for k in keys if C[k] == seat), 'treatedWins': sum(1 for k in keys if T[k] == seat),
            'b': b, 'c': c, 'net': c - b, 'p': binom_p(b, c), 'groups': {g: {'b': v[0], 'c': v[1], 'net': v[1] - v[0], 'n': v[2], 'p': binom_p(v[0], v[1])} for g, v in sorted(by.items())}}

if __name__ == '__main__':
    ap = argparse.ArgumentParser(); ap.add_argument('control'); ap.add_argument('treated'); ap.add_argument('--seat', type=int, required=True)
    ap.add_argument('--fixtures'); a = ap.parse_args()
    r = compare(a.control, a.treated, a.seat, a.fixtures)
    print(f"pairs {r['pairs']}  treated-seat wins: control {r['controlWins']} -> treated {r['treatedWins']}  net {r['net']:+d} (b={r['b']}, c={r['c']})  p={r['p']:.4f}")
    for g, v in r['groups'].items():
        print(f"  {g:12} n={v['n']:4d} net {v['net']:+4d} (b={v['b']}, c={v['c']}) p={v['p']:.3f}")
