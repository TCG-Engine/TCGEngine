#!/bin/bash
# Run the SWUSim board harness chain, ONE suite at a time (they share the local web server and a seeded fixture game each —
# never run two at once), and classify each suite from its exit code and its final `SUMMARY pass=N fail=M` line
# (the contract in lib/result.mjs).
#
#   DevTools/ui-harness/run-chain.sh                      # the 13 board suites, all three engines
#   SUITES=gameboard-redesign,hand-no-collapse DevTools/ui-harness/run-chain.sh
#   ENGINES=chromium DevTools/ui-harness/run-chain.sh     # passed on as ENGINES and ONLY (the suites read one or the other;
#                                                          a suite with no engine filter simply ignores it)
#   OUT=/tmp/my-chain TIMEOUT=900 DevTools/ui-harness/run-chain.sh
#
# SUITES   comma list of suite names (the part between `swusim-` and `-xbrowser.mjs`). Default: the 13 board suites below.
# ENGINES  chromium|firefox|webkit (comma list) — exported as ENGINES and ONLY.
# OUT      output dir (default /tmp/ui-chain-<timestamp>): <suite>.log per suite and progress.log (one line per finished suite).
# TIMEOUT  seconds per suite before it is killed (default 1500; perl alarm — macOS has no `timeout`).
#
# Verdicts:  PASS    exit 0 and (SUMMARY fail=0, or no SUMMARY line at all: older suites — shown as "no SUMMARY")
#            FAIL    SUMMARY fail>0 (exit 1)
#            CRASH   non-zero exit with NO SUMMARY line (uncaught exception, missing file, or the TIMEOUT)
# Exit code 0 only when every suite PASSes; 1 otherwise.
set -uo pipefail

HERE="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
REPO="$(cd "$HERE/../.." && pwd)"
OUT="${OUT:-/tmp/ui-chain-$(date +%Y%m%d-%H%M%S)}"
TIMEOUT="${TIMEOUT:-1500}"
DEFAULT_SUITES="gameboard-redesign,gameboard-multiseat,gameboard-mobile,table,table3,table-bases-arenas,chat-sidebar-fit,pass-cluster-fit,discard-pile-pick,hand-no-collapse,center-lane,base-health-bar,hand-fan"
SUITES="${SUITES:-$DEFAULT_SUITES}"
if [ -n "${ENGINES:-}" ]; then export ENGINES ONLY="$ENGINES"; fi

mkdir -p "$OUT"; P="$OUT/progress.log"; : > "$P"
cd "$REPO" || exit 2
RESULTS=(); BAD=0
IFS=',' read -r -a LIST <<< "$SUITES"
for s in "${LIST[@]}"; do
  f="DevTools/ui-harness/swusim-$s-xbrowser.mjs"
  if [ ! -f "$f" ]; then RESULTS+=("$s|CRASH|0|missing $f"); BAD=1; echo "$s CRASH missing-file" >> "$P"; continue; fi
  st=$(date +%s)
  perl -e 'alarm shift; exec @ARGV' "$TIMEOUT" node "$f" > "$OUT/$s.log" 2>&1
  rc=$?
  secs=$(( $(date +%s) - st ))
  sum=$(grep -E '^SUMMARY pass=[0-9]+ fail=[0-9]+' "$OUT/$s.log" | tail -1)
  if [ -n "$sum" ]; then
    fail=$(echo "$sum" | sed -E 's/.*fail=([0-9]+).*/\1/')
    if [ "$fail" -gt 0 ] || [ "$rc" -ne 0 ]; then v=FAIL; else v=PASS; fi
    note="$sum"
  elif [ "$rc" -eq 0 ]; then v=PASS; note="no SUMMARY (exit 0): $(tail -1 "$OUT/$s.log" | cut -c1-80)"
  else
    v=CRASH; note="exit $rc, no SUMMARY: $(grep -vE '^\s*$' "$OUT/$s.log" | tail -1 | cut -c1-100)"
    [ "$rc" -eq 142 ] && note="TIMEOUT after ${TIMEOUT}s"
  fi
  [ "$v" = PASS ] || BAD=1
  RESULTS+=("$s|$v|$secs|$note")
  echo "$s $v exit=$rc secs=$secs $note" >> "$P"
done

echo; printf '%-24s %-6s %6s  %s\n' SUITE VERDICT SECS DETAIL
for r in "${RESULTS[@]}"; do IFS='|' read -r a b c d <<< "$r"; printf '%-24s %-6s %6s  %s\n' "$a" "$b" "$c" "$d"; done
echo; if [ "$BAD" = 0 ]; then echo "CHAIN GREEN (logs: $OUT)"; else echo "CHAIN RED (logs: $OUT)"; fi
exit "$BAD"
