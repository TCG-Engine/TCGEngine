#!/usr/bin/env python3
"""Tests for failure_report.py:  docker exec -w /var/www/html/TCGEngine otmtcge-swusim-web-server-1 python3 SWUSim/DevTools/rl/failure_report_test.py"""
import os, sys
sys.path.insert(0, os.path.dirname(os.path.abspath(__file__)))
import failure_report as fr
FAILS = 0
def check(ok, msg):
    global FAILS; print(('PASS' if ok else 'FAIL') + ': ' + msg); FAILS += 0 if ok else 1

# parse_failed_line: "<deckA>.<deckB>.<seed>\t<signal>\t<game id>" (failed_final.tsv); deck names contain dots? no, but seeds never do, so split from the right.
k = fr.parse_failed_line('boba-fett_jtl_lake-country.jabba-the-hutt_sec_red.p0202\tall-candidates-no-op\t11674848', 'c02/shard_0001')
check(k == {'deckA': 'boba-fett_jtl_lake-country', 'deckB': 'jabba-the-hutt_sec_red', 'seed': 'p0202', 'signal': 'all-candidates-no-op', 'game': '11674848', 'where': 'c02/shard_0001'}, 'a failed_final line parses into decks, seed, signal, game id and where it came from: %r' % k)
check(fr.parse_failed_line('', 'x') is None and fr.parse_failed_line('garbage', 'x') is None, 'blank or malformed lines are ignored')

# variant_for_seed: the run names seeds p<chunk><round> (plain) and v<chunk><round> (valuenet on both seats)
check(fr.variant_for_seed('v0102', {'v': 'valuenet', 'p': ''}) == 'valuenet' and fr.variant_for_seed('p0202', {'v': 'valuenet', 'p': ''}) == '' and fr.variant_for_seed('c0001', {'v': 'valuenet'}) == '', 'the seed prefix picks the variant (unknown prefix = plain)')

# classify: the families found by the 500k run, from the harness output of a solo replay
loop_out = '[INFO] step 3000\nNot enough ready resources (need 5).\n[FAIL] game completed — hit --max-steps=3000 without a winner\n[SUMMARY] Total: 11 | Pass: 9 | Fail: 2\n'
stuck_out = 'SWUBot: all 2 candidate action(s) were no-ops for seat 1, including what should have been an always-legal Pass\n[ERROR] {"flash":"Cannot pass while effects are pending.","pendingSeat":0}\n[FAIL] bot step succeeds — step 69 [all-candidates-no-op]: Bot enumerator offered only no-op actions\n[SUMMARY] Total: 12 | Pass: 10 | Fail: 2\n'
ok_out = '[SUMMARY] Total: 11 | Pass: 11 | Fail: 0\n'
c1 = fr.classify(fr.parse_output(loop_out)); c2 = fr.classify(fr.parse_output(stuck_out)); c3 = fr.classify(fr.parse_output(ok_out)); c4 = fr.classify(fr.parse_output('[FAIL] something new\n[SUMMARY] Total: 3 | Pass: 2 | Fail: 1\n'))
check(c1 == 'rejected-play-loop', 'max-steps with a "Not enough ready resources" rejection = rejected-play-loop: %s' % c1)
check(c2 == 'stuck-effect-no-prompt', 'all-candidates-no-op with "Cannot pass while effects are pending" = stuck-effect-no-prompt: %s' % c2)
check(c3 == 'does-not-reproduce', 'a clean replay = does-not-reproduce: %s' % c3)
check(c4 == 'unclassified', 'anything else is unclassified (never silently folded into a known family): %s' % c4)
other_noop = 'SWUBot: all 2 candidate action(s) were no-ops\n[ERROR] {"flash":"Some other message."}\n[FAIL] bot step succeeds — step 12 [all-candidates-no-op]: x\n[SUMMARY] Total: 12 | Pass: 10 | Fail: 2\n'
other_loop = '[FAIL] game completed — hit --max-steps=3000 without a winner\n[SUMMARY] Total: 11 | Pass: 9 | Fail: 2\n'
check(fr.classify(fr.parse_output(other_noop)) == 'unclassified', 'a no-op stall with a DIFFERENT engine message is not folded into the stuck-effect family')
check(fr.classify(fr.parse_output(other_loop)) == 'unclassified', 'a max-steps loop with no rejection message is not folded into the rejected-play family')
p = fr.parse_output(stuck_out)
check(p['fail'] == 2 and p['flash'] == 'Cannot pass while effects are pending.' and p['step'] == 69 and p['reproduced'], 'parse_output reads the failure count, the engine flash, the step and whether it reproduced: %r' % {k: p[k] for k in ('fail', 'flash', 'step', 'reproduced')})
check(fr.parse_output(loop_out)['step'] == 3000 and fr.parse_output(loop_out)['flash'] == 'Not enough ready resources (need 5).', 'a rejection message is captured as the flash when there is no [ERROR] line')

# group: families sorted by size, each with its keys
rows = [{'key': 'a', 'family': 'stuck-effect-no-prompt'}, {'key': 'b', 'family': 'rejected-play-loop'}, {'key': 'c', 'family': 'stuck-effect-no-prompt'}]
g = fr.group_by_family(rows)
check([f for f, _ in g] == ['stuck-effect-no-prompt', 'rejected-play-loop'] and [r['key'] for r in g[0][1]] == ['a', 'c'], 'families are grouped, biggest first, keeping their keys in order')
print('\n' + ('ALL PASS' if FAILS == 0 else f'{FAILS} FAILED')); sys.exit(1 if FAILS else 0)
