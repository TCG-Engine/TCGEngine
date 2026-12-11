#!/bin/bash
# Meta-baseline bot run (skill `swusim-meta-bot-run`): replay EVERY real match of a frozen tournament set with both players' actual
# lists, sideboards folded in (SUPERSET=1 — a general test, not a realistic game 1), once from each seat (sweep_fixtures plays both orders),
# on the seed block the baseline used, so each game pairs with the baseline's.  Runs INSIDE the SWUSim container:
#   docker exec -d -w /var/www/html/TCGEngine -e PHP_INI_SCAN_DIR=":/tmp/swusim-ini" otmtcge-swusim-web-server-1 \
#     bash SWUSim/DevTools/rl/meta_baseline/run.sh <meta dir> <out dir> [variant]
# variant = a stack variant for BOTH seats ('' = the full stack; try-<proposal>, no-<feature>, …). LIMIT=<n> (env) plays only the first n
# matches — a smoke test. SPEED=1 (env) plays only the baseline's speed set (<meta>/baseline/speed.games, speed_set.py): its longest games,
# one seat order each. Resumable (sweep_fixtures skips finished games). Writes <out>/DONE when finished.
set -u
cd /var/www/html/TCGEngine
META=$1; OUT=$2; VARIANT=${3:-}
# SEEDS (env) = how many seeds each pair is played on (tb001…tbNNN). Default: the frozen baseline's own count (meta.json 'seeds'), else 1 —
# so an arm pairs with the baseline game for game. A SEED is a different shuffle/opening hand; with deterministic bots a replay on the same seed is the same game.
if [ -z "${SEEDS:-}" ]; then SEEDS=$(grep -o '"seeds": *[0-9]*' "$META/baseline/meta.json" 2>/dev/null | grep -o '[0-9]*$'); SEEDS=${SEEDS:-1}; fi
mkdir -p "$OUT" /tmp/swusim-ini /tmp/swusim-opcache
[ -f /tmp/swusim-ini/zz-filecache.ini ] || echo "opcache.file_cache=/tmp/swusim-opcache" > /tmp/swusim-ini/zz-filecache.ini
[ -d "$OUT/fx" ] || tar -xzf "$META/fixtures.tar.gz" -C "$OUT"
if [ -n "${SPEED:-}" ]; then
  [ -s "$META/baseline/speed.games" ] || { echo "[meta-run] no $META/baseline/speed.games — run speed_set.py" > "$OUT/run.log"; exit 1; }
  cp "$META/baseline/speed.games" "$OUT/speed.games"
  echo "[meta-run] SPEED: $(wc -l < "$OUT/speed.games") games (one seat each) x $SEEDS seeds, variant='${VARIANT}', meta=$META — $(date -u +%FT%TZ)" > "$OUT/run.log"
  SUPERSET=1 GAMES_FILE="$OUT/speed.games" SEED_PREFIX=tb VARIANT="$VARIANT" \
    bash SWUSim/DevTools/rl/sweep_fixtures.sh $SEEDS 10 "$OUT/sweep" "$OUT/fx" >> "$OUT/run.log" 2>&1
else
# Pairs = the real matches (rematches repeat a pair; with deterministic bots that replays one game, so they are deduplicated).
gzip -dc "$META/matches.tsv.gz" | awk -F'\t' '{print $1" "$2}' | awk '!seen[$0]++' > "$OUT/pairs.all"
if [ -n "${LIMIT:-}" ]; then head -n "$LIMIT" "$OUT/pairs.all" > "$OUT/pairs.txt"; else cp "$OUT/pairs.all" "$OUT/pairs.txt"; fi
echo "[meta-run] $(wc -l < "$OUT/pairs.txt") pairs x 2 seats x $SEEDS seeds, variant='${VARIANT}', meta=$META — $(date -u +%FT%TZ)" > "$OUT/run.log"
SUPERSET=1 PAIRS_FILE="$OUT/pairs.txt" SEED_PREFIX=tb VARIANT="$VARIANT" \
  bash SWUSim/DevTools/rl/sweep_fixtures.sh $SEEDS 10 "$OUT/sweep" "$OUT/fx" >> "$OUT/run.log" 2>&1
fi
ln -sfn sweep/results.tsv "$OUT/results.tsv"
echo "[meta-run] done — $(wc -l < "$OUT/sweep/results.tsv") games — $(date -u +%FT%TZ)" >> "$OUT/run.log"
echo DONE > "$OUT/DONE"
