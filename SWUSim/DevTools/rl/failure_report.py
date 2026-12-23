#!/usr/bin/env python3
"""Document the persistent failures of a self-play run so each can be judged: real engine/bot bug, or noise?
    docker exec -w /var/www/html/TCGEngine otmtcge-swusim-web-server-1 python3 SWUSim/DevTools/rl/failure_report.py \
        --run .superpowers/runs/cards_500k --pool .superpowers/fixtures/deckpool --out .superpowers/docs/<report>.md [--json <out.json>] \
        [--variants v=valuenet,p=] [--budget-pct 12]
Reads every <run>/**/failed_final.tsv (written by selfplay_run.sh / jobs mode), REPLAYS each failed game alone (same decks, seats, seed, lookahead budget, variant), and records whether it
reproduces, the engine's own message (flash), the step it stopped at, and — for a variant run — whether the PLAIN bot fails on the same seed (a latent bug the variant merely reaches
more often vs one the variant causes). Failures are grouped into families by their signature; an unknown signature is 'unclassified', never folded into a known family.
The report ends with the run's failure RATE against the 0.5% tolerance the owner set (2026-12-22)."""
import argparse, glob, json, os, re, subprocess, sys, collections

FAMILIES = {
    'rejected-play-loop': 'the bot repeats a play the engine rejects (flash "Not enough ready resources"); the rejection still changes the game state, so the no-op check never excludes it',
    'stuck-effect-no-prompt': 'the engine refuses Pass ("effects are pending") while no prompt exists for anyone, so the bot has no legal move',
    'does-not-reproduce': 'the replay alone finished cleanly: the failure depends on the sweep environment (investigate before trusting it as a bug)',
    'unclassified': 'a failure signature this tool does not know: read the replay output',
}


def parse_failed_line(line, where):
    line = line.strip()
    if not line:
        return None
    p = line.split('\t')
    if len(p) < 3:
        return None
    m = re.match(r'^(.+)\.(.+)\.([^.]+)$', p[0])
    if not m:
        return None
    return {'deckA': m.group(1), 'deckB': m.group(2), 'seed': m.group(3), 'signal': p[1], 'game': p[2], 'where': where}


def variant_for_seed(seed, mapping):
    return mapping.get(seed[:1], '')


def parse_output(text):
    m = re.search(r'\[SUMMARY\] Total: (\d+) \| Pass: (\d+) \| Fail: (\d+)', text)
    fail = int(m.group(3)) if m else -1
    flash = ''
    e = re.search(r'\[ERROR\] .*?"flash":"((?:[^"\\]|\\.)*)"', text)
    if e and e.group(1) not in ('', '-'):
        flash = e.group(1)
    if not flash:
        f = re.search(r'((?:Cannot|Not enough|Unable|Can\'t)[^\n"\[]{0,100})', text)
        flash = f.group(1).strip() if f else ''
    step = 0
    s = re.search(r'step (\d+) \[', text) or re.search(r'hit --max-steps=(\d+)', text) or re.search(r'steps=(\d+)', text)
    if s:
        step = int(s.group(1))
    return {'fail': fail, 'reproduced': fail > 0, 'flash': flash, 'step': step, 'maxsteps': 'hit --max-steps' in text,
            'noop': 'all-candidates-no-op' in text, 'fails': re.findall(r'^\[FAIL\] (.{0,200})', text, re.M)}


def classify(p):
    if not p['reproduced']:
        return 'does-not-reproduce'
    if p['maxsteps'] and p['flash'].startswith('Not enough ready resources'):
        return 'rejected-play-loop'
    if p['noop'] and 'effects are pending' in p['flash']:
        return 'stuck-effect-no-prompt'
    return 'unclassified'


def group_by_family(rows):
    g = collections.OrderedDict()
    for r in rows:
        g.setdefault(r['family'], []).append(r)
    return sorted(g.items(), key=lambda kv: -len(kv[1]))


def style_of(pool, deck):
    m = re.search(r'^# Style:\s*(\S+)', open(os.path.join(pool, deck + '.txt')).read(), re.M)
    return m.group(1) if m else 'midrange'


def replay(f, pool, variant, budget_pct):
    sa, sb = style_of(pool, f['deckA']), style_of(pool, f['deckB'])
    v = ('@' + variant) if variant else ''
    cmd = ['php', '-d', 'apc.enable_cli=1', '-d', 'xdebug.mode=off', '-d', 'memory_limit=1G', '-d', 'opcache.file_cache=/tmp/swusim-opcache', 'DevTools/SWUSimBotSelfPlayTest.php',
           '--games=1', f'--seed={f["seed"]}', '--first-player=1', '--verbose', f'--chooser=heuristic-{sa}{v}', f'--chooser2=heuristic-{sb}{v}',
           f'--deck={pool}/{f["deckA"]}.txt', f'--deck2={pool}/{f["deckB"]}.txt', '--memory-only']
    env = dict(os.environ, SWU_BOT_LA_BUDGET_PCT=str(budget_pct), SWUBOT_TRACE='/dev/null')
    out = subprocess.run(cmd, env=env, capture_output=True, text=True, timeout=300)
    return parse_output(out.stdout + out.stderr), 'SWU_BOT_LA_BUDGET_PCT=%s SWUBOT_TRACE=/dev/null %s' % (budget_pct, ' '.join(cmd))


def main():
    ap = argparse.ArgumentParser()
    ap.add_argument('--run', required=True); ap.add_argument('--pool', required=True); ap.add_argument('--out', required=True); ap.add_argument('--json')
    ap.add_argument('--variants', default='v=valuenet,p='); ap.add_argument('--budget-pct', type=int, default=12)
    a = ap.parse_args()
    mapping = dict(kv.split('=', 1) for kv in a.variants.split(',') if '=' in kv)
    fails = []
    for path in sorted(glob.glob(os.path.join(a.run, '**', 'failed_final.tsv'), recursive=True)):
        where = os.path.relpath(os.path.dirname(path), a.run)
        for line in open(path):
            f = parse_failed_line(line, where)
            if f:
                fails.append(f)
    games = sum(1 for _ in glob.iglob(os.path.join(a.run, '**', 'games', '*.tsv'), recursive=True))
    rows = []
    for f in fails:
        variant = variant_for_seed(f['seed'], mapping)
        p, cmd = replay(f, a.pool, variant, a.budget_pct)
        row = dict(f, key=f"{f['deckA']}.{f['deckB']}.{f['seed']}", variant=variant or 'plain', reproduced=p['reproduced'], flash=p['flash'], step=p['step'], repro=cmd, family=classify(p), fails=p['fails'][:3])
        if variant and p['reproduced']:
            pp, _ = replay(f, a.pool, '', a.budget_pct)
            row['plainAlsoFails'] = pp['reproduced']
        rows.append(row)
    rate = 100.0 * len(fails) / max(1, games)
    L = [f'# Persistent failures — {a.run}', '', f'- games recorded: **{games:,}**; persistent failures: **{len(fails)}** = **{rate:.4f}%** (tolerance 0.5%: {"within" if rate <= 0.5 else "EXCEEDED"})', '']
    L += ['## Families', '', '| family | count | meaning |', '|---|---|---|']
    groups = group_by_family(rows)
    for fam, rs in groups:
        L.append(f'| {fam} | {len(rs)} | {FAMILIES.get(fam, "")} |')
    decks = collections.Counter(d for r in rows for d in (r['deckA'], r['deckB']))
    L += ['', '## Decks involved (a deck in many failures points at a card or engine path)', '', ', '.join(f'`{d}` ×{n}' for d, n in decks.most_common(8)), '']
    for fam, rs in groups:
        L += [f'## {fam} ({len(rs)})', '', FAMILIES.get(fam, ''), '']
        for r in rs:
            plain = '' if 'plainAlsoFails' not in r else (' — the PLAIN bot fails on this seed too (latent bug)' if r['plainAlsoFails'] else ' — the plain bot finishes it (variant-specific path)')
            L += [f"- `{r['key']}` — {r['variant']} chunk `{r['where']}`, signal `{r['signal']}`, game {r['game']}, step {r['step']}, reproduces alone: {'yes' if r['reproduced'] else 'NO'}{plain}",
                  f"  - engine message: `{r['flash'] or '(none captured)'}`", f"  - repro: `{r['repro']}`"]
        L.append('')
    open(a.out, 'w').write('\n'.join(L) + '\n')
    if a.json:
        json.dump({'games': games, 'failures': len(fails), 'ratePct': rate, 'rows': rows}, open(a.json, 'w'), indent=1)
    print(f'{len(fails)} failures / {games} games = {rate:.4f}% -> {a.out}')
    for fam, rs in groups:
        print(f'  {fam}: {len(rs)}')


if __name__ == '__main__':
    main()
