#!/bin/bash
# Long self-play data run in SHARDS (2026-12-20). Runs INSIDE the SWUSim container:
#   docker exec -d -w /var/www/html/TCGEngine otmtcge-swusim-web-server-1 bash -c \
#     'SWU_BOT_LA_BUDGET_PCT=12 VALUE_LOG_RATE=0.2 bash SWUSim/DevTools/rl/selfplay_run.sh <jobs-file> <decks-dir> <out-root> [shard=20000] [workers=10] > <out-root>.log 2>&1'
# jobs-file lines: "<deck1> <deck2> <seed>" (decks are <decks-dir>/<name>.txt). Each shard runs W independent harness SLICE processes (jobs mode, --memory-only, --retries=2,
# --workers=1): each boots the engine once and plays ONE game at a time in its own private APCu segment. Resumable: a shard with <out-root>/shard_NNNN/DONE is skipped; a half-done shard
# resumes (the harness skips games already written). After every shard it prints the games, persistent failures (failed_final.tsv), retries and the APCu entry
# count (must stay ~1). Env: VARIANT (e.g. valuenet: BOTH seats play that variant profile), VALUE_LOG_RATE (0-1, positions logged for the value model; unset = none), SWUBOT_TRACE_OVERRIDE (default /dev/null: no traces).
# Exit 1 if any shard ended with a persistent failure: those are real engine/bot bugs (deterministic per seed) — read <out-root>/failed_all.tsv and fix them.
set -u
cd /var/www/html/TCGEngine
JOBS=${1:?jobs file}; DIR=${2:?decks dir}; OUT=${3:?out root}; SHARD=${4:-20000}; WORKERS=${5:-10}
mkdir -p "$OUT/shards"
split -l "$SHARD" -d -a 4 "$JOBS" "$OUT/shards/jobs_"
export SWUBOT_TRACE_OVERRIDE=${SWUBOT_TRACE_OVERRIDE:-/dev/null}
echo "[selfplay] $(wc -l < "$JOBS") jobs, shard $SHARD, $(ls "$OUT/shards" | wc -l) shards, workers $WORKERS, out $OUT — $(date -u +%FT%TZ)"
bad=0
for f in "$OUT"/shards/jobs_*; do
  n=${f##*_}; S="$OUT/shard_$n"
  [ -f "$S/DONE" ] && { echo "[selfplay] shard $n already done"; continue; }
  mkdir -p "$S"
  t0=$(date +%s)
  # W independent SLICE processes per shard (--workers=1 each): every process has its OWN APCu segment and ONE live game at a time. One forked parent running 10 games
  # in a single shared segment lost games' state after tens of thousands of games (2026-12-20 pilot: 29% then 10% of games failed, non-deterministically).
  pids=()
  for i in $(seq 0 $((WORKERS - 1))); do
    php -d apc.enable_cli=1 -d xdebug.mode=off -d memory_limit=1G -d opcache.file_cache=/tmp/swusim-opcache DevTools/SWUSimBotSelfPlayTest.php \
      --jobs-file="$f" --jobs-dir="$DIR" --out="$S" --workers=1 --slice=$i/$WORKERS --no-results-file --memory-only --retries=2 --game-timeout=90 ${VALUE_LOG_CARDS:+--value-log-cards} ${VARIANT:+--variant=$VARIANT} \
      ${VALUE_LOG_RATE:+--value-log-rate=$VALUE_LOG_RATE} > "$S/run_$i.log" 2>&1 &
    pids+=($!)
  done
  rc=0; for p in "${pids[@]}"; do wait "$p" || rc=1; done
  find "$S/games" -maxdepth 1 -name '*.tsv' -print0 | sort -z | xargs -0 cat > "$S/results.tsv"   # the slices leave results.tsv to this script
  ff=0; [ -s "$S/failed_final.tsv" ] && ff=$(wc -l < "$S/failed_final.tsv")
  rt=0; [ -s "$S/retries.log" ] && rt=$(grep -c ' failed' "$S/retries.log")
  echo "[selfplay] shard $n rc=$rc games=$(ls "$S/games" | wc -l) persistent_failures=$ff failed_attempts=$rt  $(( $(date +%s) - t0 ))s"
  [ "$ff" -gt 0 ] && bad=1
  touch "$S/DONE"
done
cat "$OUT"/shard_*/failed_final.tsv > "$OUT/failed_all.tsv" 2>/dev/null
echo "[selfplay] finished — persistent failures: $(wc -l < "$OUT/failed_all.tsv" 2>/dev/null || echo 0) — $(date -u +%FT%TZ)"
exit $bad
