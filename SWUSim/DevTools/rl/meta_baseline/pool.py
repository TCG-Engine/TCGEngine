#!/usr/bin/env python3
"""Meta-baseline POOL (skill `swusim-meta-bot-run`, Mode C): the full-field real results behind a SCREENED-SAMPLE set.
usage: pool.py <full matches.tsv | .tsv.gz (convert.php output)> <out pool.json>
  e.g. pool.py .claude/tmp/ic27-meta-rebuild/work/matches.tsv SWUSim/BotFixtures/meta-baselines/ic27/pool.json
Same filter as load_matches (matches on an Intro Battle: Hoth base are dropped). analyze.py prints each archetype's pool game win rate
next to the sample's when <meta>/pool.json exists; sets built from every real match (HMW, ASH) need none."""
import gzip, json, os, sys, tempfile
sys.path.insert(0, os.path.dirname(os.path.abspath(__file__)))
from common import load_matches, pool_from_matches

src, out = sys.argv[1], sys.argv[2]
meta = tempfile.mkdtemp()                      # load_matches reads <meta>/matches.tsv.gz
with open(src, 'rb') as f, gzip.open(os.path.join(meta, 'matches.tsv.gz'), 'wb') as g:
    g.write(f.read() if not src.endswith('.gz') else gzip.decompress(f.read()))
matches = load_matches(meta)
pool = {'matches': len(matches), 'archetypes': pool_from_matches(matches)}
json.dump(pool, open(out, 'w'), separators=(',', ':'), sort_keys=True)
print(f"{len(matches)} matches, {len(pool['archetypes'])} archetypes -> {out}")
