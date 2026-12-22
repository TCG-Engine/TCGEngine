#!/usr/bin/env python3
"""Tests for ab_compare.py:  docker exec -w /var/www/html/TCGEngine otmtcge-swusim-web-server-1 python3 SWUSim/DevTools/rl/ab_compare_test.py"""
import json, os, sys, tempfile, shutil, math
sys.path.insert(0, os.path.dirname(os.path.abspath(__file__)))
import ab_compare
FAILS = 0
def check(ok, msg):
    global FAILS; print(('PASS' if ok else 'FAIL') + ': ' + msg); FAILS += 0 if ok else 1
def row(a, b, s, winner, fail=0):
    m = 'SWUBOT_METRICS ' + json.dumps({'winner': winner, 'rounds': 5})
    r = '[RESULT] ' + json.dumps({'fail': fail})
    return '\t'.join([a, b, s, m, r, '1']) + '\n'
tmp = tempfile.mkdtemp()
try:
    c, t = os.path.join(tmp, 'c.tsv'), os.path.join(tmp, 't.tsv')
    # seat 1 treated. games: g1 C lost/T won (c), g2 C won/T lost (b), g3 same, g4 C lost/T won (c), g5 only in control, g6 treated game FAILED
    open(c, 'w').write(row('A', 'B', 's1', 2) + row('A', 'B', 's2', 1) + row('A', 'B', 's3', 1) + row('A', 'B', 's4', 2) + row('A', 'B', 's5', 1) + row('A', 'B', 's6', 1))
    open(t, 'w').write(row('A', 'B', 's1', 1) + row('A', 'B', 's2', 2) + row('A', 'B', 's3', 1) + row('A', 'B', 's4', 1) + row('A', 'B', 's6', 2, fail=2))
    r = ab_compare.compare(c, t, 1)
    check(r['pairs'] == 4, 'a game missing from one side or failed on either side is dropped (4 pairs): %r' % r['pairs'])
    check((r['b'], r['c'], r['net']) == (1, 2, 1), 'discordant pairs: b=1 (control won), c=2 (treated won), net +1: %r' % ((r['b'], r['c'], r['net']),))
    check(r['controlWins'] == 2 and r['treatedWins'] == 3, 'win counts on matched pairs: %r' % ((r['controlWins'], r['treatedWins']),))
    # seat 2 treated: the treated seat's win is winner == 2
    r2 = ab_compare.compare(c, t, 2)
    check((r2['b'], r2['c']) == (2, 1), 'seat 2 reads the other side of the same games: %r' % ((r2['b'], r2['c']),))
    check(abs(ab_compare.binom_p(1, 2) - 1.0) < 1e-12 and abs(ab_compare.binom_p(0, 10) - 2 * 0.5 ** 10) < 1e-12 and ab_compare.binom_p(0, 0) == 1.0, 'exact two-sided McNemar p')
    check(abs(ab_compare.binom_p(5, 5) - 1.0) < 1e-12 and ab_compare.binom_p(0, 8) < 0.01, 'symmetric splits are not significant; 0 vs 8 is')
finally:
    shutil.rmtree(tmp)
print('\n' + ('ALL PASS' if FAILS == 0 else f'{FAILS} FAILED')); sys.exit(1 if FAILS else 0)
