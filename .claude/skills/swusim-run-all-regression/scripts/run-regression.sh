#!/bin/bash
# SWUSim full regression runner. See ../SKILL.md for why each rule exists.
#
# Suites:
#   unit        SWUSim/Tests/Cases/**.md   — schema sections, via the CLI helper
#   integration DevTools/tdd-regression/*.php + SWUSim/DevTools/tests/*.php — PHP tests
#   render      SharedUI/Render/Tests/RunRenderTests.php
#
# Flags: --skip-unit --only-unit --only-integration --only-render --list --quiet --baseline <file>
#
# Verdicts per integration test: PASS · FAIL · ERROR (fatal / HTTP error / empty body) · UNKNOWN (unrecognised last line —
# NOT a pass) · SKIP (a REGRESSION-REQUIRES requirement is absent). UNKNOWN makes the run RED unless the test is listed in
# scripts/unknown-ok.txt. Header markers (first 10 lines of a test file): REGRESSION-SKIP / REGRESSION-ROUTE / REGRESSION-REQUIRES.
set -uo pipefail

REPO="${REPO:-/Users/mt/Documents/GitHub/Karabast-SWU/OTMTCGE}"
CONTAINER="${CONTAINER:-otmtcge-swusim-web-server-1}"
WEBROOT=/var/www/html/TCGEngine
SWUSIM_PORT="${SWUSIM_PORT:-3400}"
SWUDECK_PORT="${SWUDECK_PORT:-3100}"
OUT="${OUT:-${TMPDIR:-/tmp}/swusim-regression-$$}"

RUN_UNIT=1; RUN_INT=1; RUN_RENDER=1; QUIET=0; LIST=0
SCRIPTDIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
BASELINE="$SCRIPTDIR/known-red.txt"
UNKNOWN_OK="$SCRIPTDIR/unknown-ok.txt"
while [ $# -gt 0 ]; do
  case "$1" in
    --skip-unit)        RUN_UNIT=0 ;;
    --only-unit)        RUN_INT=0; RUN_RENDER=0 ;;
    --only-integration) RUN_UNIT=0; RUN_RENDER=0 ;;
    --only-render)      RUN_UNIT=0; RUN_INT=0 ;;
    --list)             LIST=1 ;;
    --quiet)            QUIET=1 ;;
    --baseline)         shift; BASELINE="$1" ;;
    -h|--help)          sed -n '2,14p' "$0"; exit 0 ;;
    *) echo "unknown flag: $1" >&2; exit 2 ;;
  esac
  shift
done

cd "$REPO" || { echo "repo not found: $REPO" >&2; exit 2; }
mkdir -p "$OUT"
say() { [ "$QUIET" = 1 ] || echo "$@"; }

# A file whose header carries "REGRESSION-SKIP: <reason>" is a manual/runbook gate, not a regression test — left out of every run
# (e.g. the SET_NNN migration gates AppCore/SWU/migrations/6-verify.sh calls directly).
# TESTS=name1,name2 (env) restricts the integration pass to those files — for checking a runner change or re-verifying a fix without a full run.
int_files() {
  for f in DevTools/tdd-regression/*.php SWUSim/DevTools/tests/*.php; do
    [ -f "$f" ] || continue
    head -5 "$f" | grep -q 'REGRESSION-SKIP:' && continue
    if [ -n "${TESTS:-}" ]; then case ",$TESTS," in *",$(basename "$f" .php),"*) ;; *) continue ;; esac; fi
    echo "$f"
  done
}

# ── header markers (first 10 lines) ────────────────────────────────────────────
# REGRESSION-ROUTE: cli|http      — which transport judges the test (overrides the localhost-URL-comment heuristic)
# REGRESSION-REQUIRES: <NAME|path> — NAME (UPPER_SNAKE) = an env var that must be set in the runner's environment; anything
#                                    else = a path relative to the repo that must exist. Unmet → SKIP (visible, not red).
route_marker() { head -10 "$1" 2>/dev/null | grep -oE 'REGRESSION-ROUTE:[[:space:]]*(cli|http)' | head -1 | sed 's/.*:[[:space:]]*//'; }
requires_of()  { head -10 "$1" 2>/dev/null | grep -E 'REGRESSION-REQUIRES:' | head -1 | sed 's/.*REGRESSION-REQUIRES:[[:space:]]*//; s/[[:space:]]*\*\/.*$//; s/[[:space:]]*$//'; }
# prints the unmet requirement (empty when satisfied / none declared)
unmet_requirement() {
  local r; r=$(requires_of "$1"); [ -z "$r" ] && return 0
  if echo "$r" | grep -qE '^[A-Z_][A-Z0-9_]*$'; then
    [ -n "${!r:-}" ] || echo "env $r not set"
  else
    [ -e "$r" ] || echo "missing $r"
  fi
}
declared_url() { grep -oE 'localhost:[0-9]+' "$1" 2>/dev/null | head -1; }

if [ "$LIST" = 1 ]; then
  echo "unit:        $(find SWUSim/Tests/Cases -name '*.md' | wc -l | tr -d ' ') .md files"
  echo "integration: $(int_files | wc -l | tr -d ' ') php files"
  echo "render:      1 runner"
  exit 0
fi

FAILED=(); NEWRED=(); KNOWN=(); UNKNOWNS=(); UNKNOWN_BAD=(); SKIPS=(); PASSN=0

# ── unit ───────────────────────────────────────────────────────────────────────
if [ "$RUN_UNIT" = 1 ]; then
  say "── unit (schema) ──"
  docker exec -w "$WEBROOT" "$CONTAINER" php -d xdebug.mode=off \
    .claude/skills/swusim-debug-game/scripts/run-schema-tests.php >"$OUT/unit.out" 2>"$OUT/unit.err"
  line=$(sed 's/<[^>]*>//g' "$OUT/unit.out" | grep -E '[0-9]+ passed' | tail -1)
  # Totals are printed even with --quiet.
  echo "unit: ${line:-NO SUMMARY LINE — the runner did not complete}"
  if [ -z "$line" ] || ! echo "$line" | grep -q ' 0 failed'; then
    FAILED+=("unit-suite")
    sed 's/<[^>]*>//g' "$OUT/unit.out" | grep '✗' | head -20
  fi
  n=$(grep -c 'ACTION-LEDGER' "$OUT/unit.err" 2>/dev/null || echo 0)
  # Closes the gate PREVENTED, not bugs remaining — see action-close-deferrals.md §4. A CHANGE in
  # this number is the signal; the number itself is not a countdown to zero.
  [ "$n" -gt 0 ] 2>/dev/null && echo "  action-close ledger: $n double-closes PREVENTED (baseline 109)"
fi

# ── integration ────────────────────────────────────────────────────────────────

# classify <output-file> → sets ST (PASS|FAIL|ERROR|UNKNOWN) and LAST (the anchored last non-empty line).
# Rule: the LAST non-empty line, ANCHORED — never a bare grep for PASS/FAIL anywhere in the output, because check *names* contain
# both words. A last line the classifier does not recognise is UNKNOWN, not PASS (the old fall-through reported failing tests green).
classify() {
  local f="$1"
  LAST=$(grep -v Xdebug "$f" 2>/dev/null | grep -v '^[[:space:]]*$' | tail -1)
  # A tally with a non-zero FAIL count is a failure even when the line starts with PASS ("PASS=251 FAIL=5").
  if   echo "$LAST" | grep -qE 'FAIL=[1-9]'; then ST=FAIL
  elif echo "$LAST" | grep -qE '^SUMMARY .*fail=[1-9]'; then ST=FAIL
  elif echo "$LAST" | grep -qE '^(PASS|OK|ALL PASS|ALL PASSED|ALL GREEN|GREEN|\[PASS\])'; then ST=PASS
  elif echo "$LAST" | grep -qiE '^[0-9]+ checks?, 0 failures|^all [0-9]+ checks passed|^[0-9]+ passed +0 failed|^SUMMARY .*fail=0( |$)'; then ST=PASS
  elif echo "$LAST" | grep -qE '^(FAIL|FAILED|RED)'; then ST=FAIL
  # "N FAILED" is the summary line of every bot_test_bootstrap test (and several tdd tests); over HTTP (exit code always 0) it
  # once fell through to PASS — a red bot test read GREEN (2026-09-15: bot_flavours_test printed "7 FAILED").
  elif echo "$LAST" | grep -qE '^[0-9]+ (FAILED|failed)'; then ST=FAIL
  # A test that prints its failures FIRST and details after ends on a detail line and used to fall through to PASS. When the last
  # line is unrecognised, a line STARTING with FAIL anywhere is a failure (anchored, so check names containing the word never match).
  elif grep -qE '^(FAIL|\[FAIL\])[: (]' "$f" 2>/dev/null; then ST=FAIL
  elif grep -qE 'Fatal error|Parse error|Uncaught' "$f" 2>/dev/null; then ST=ERROR
  else ST=UNKNOWN; fi
}

# A CLI failure is only "rescued" by an HTTP re-run when the CLI output carries an environment signature (APCu / site-bound DB /
# connection) — a real assertion or exception on the CLI is a verdict, not something a different SAPI should overrule.
cli_artefact() {
  grep -qE 'Unable to store game authentication|apcu_|APCu|Unknown column|mysqli_connect|mysqli_sql_exception|Access denied for user|Connection refused|Can.t connect to|SQLSTATE\[' "$1" 2>/dev/null
}

# A short class hint for a red, when it is cheap to tell.
hint_of() {
  local f="$1" via="$2"
  if   grep -q 'Undefined constant "STDERR"' "$f" 2>/dev/null; then echo "STDERR under the web SAPI → mis-routed (add REGRESSION-ROUTE: cli)"
  elif grep -qE 'Failed to open stream|failed to open stream' "$f" 2>/dev/null && grep -qE 'ZoneClasses|GamestateParser|GeneratedCode|GeneratedCardDictionaries' "$f"; then echo "generated code absent (REGRESSION-REQUIRES the generated file)"
  elif grep -q 'Invalid API key' "$f" 2>/dev/null; then echo "needs an API key (REGRESSION-REQUIRES)"
  elif grep -q 'argument_count\|flock(' "$f" 2>/dev/null && grep -q 'Match.php' "$f"; then echo "empty game name reached Match.php (setup failed upstream)"
  else echo ""; fi
}

if [ "$RUN_INT" = 1 ]; then
  say "── integration (php) ──"
  : > "$OUT/files.txt"; : > "$OUT/cli-files.txt"; : > "$OUT/skipped.txt"
  for f in $(int_files); do
    miss=$(unmet_requirement "$f")
    if [ -n "$miss" ]; then printf '%s\t%s\n' "$(basename "$f" .php)" "$miss" >> "$OUT/skipped.txt"; continue; fi
    echo "$f" >> "$OUT/files.txt"
    # Files judged over HTTP only (marker http, or a declared localhost URL without a cli marker) are kept out of the CLI batch:
    # running them under CLI is wasted load and risks exhausting MySQL's connection pool.
    rm_=$(route_marker "$f")
    if [ "$rm_" = http ] || { [ -z "$rm_" ] && [ -n "$(declared_url "$f")" ]; }; then :; else echo "$f" >> "$OUT/cli-files.txt"; fi
  done
  SKIPS=()
  while IFS=$'\t' read -r sn sr; do [ -n "$sn" ] && SKIPS+=("$sn ($sr)"); done < "$OUT/skipped.txt"

  # ONE docker exec for the whole CLI pass. Per-file `docker exec` costs 1-3s of container startup
  # each and pushed a 157-file run past ten minutes; batching brings it under two. The script is fed
  # on stdin rather than written into the repo (the repo is a bind mount — do not litter it).
  # ⚠ The script AND the file list must both reach the container. $OUT is a HOST path the container
  # cannot see, so `docker exec sh "$OUT/batch.sh"` silently runs nothing — it produced zero @@FILE
  # markers, every test fell through to the HTTP retry, and two CLI-only tests were reported red.
  # Embed the list in the script and feed the whole thing on stdin.
  {
    echo 'for f in \'
    sed 's/^/  /; s/$/ \\/' "$OUT/cli-files.txt"
    echo '  ; do'
    echo '  b=$(basename "$f" .php)'
    echo '  echo "@@FILE $b"'
    # ⚠ apc.enable_cli=1 IS REQUIRED. Tests that register a game's auth record go through APCu
    # (SWUSetupGame), and APCu is off in CLI by default — so without this flag public_games_test.php
    # reports 6 phantom failures on data that is perfectly fine. It sat "known-red" for exactly that
    # reason until 2026-09-26. Harmless for every other file.
    echo '  timeout 90 php -d xdebug.mode=off -d apc.enable_cli=1 "$f" 2>&1 | grep -v Xdebug'
    echo 'done'
  } > "$OUT/batch.sh"
  docker exec -i -w "$WEBROOT" "$CONTAINER" sh -s < "$OUT/batch.sh" > "$OUT/batch.out" 2>&1 || true
  markers=$(grep -c '^@@FILE ' "$OUT/batch.out")
  # An empty/short batch means the CLI pass did not happen — say so instead of silently HTTP-ing everything,
  # which looks like a slow-but-working run.
  if [ "$markers" -lt 1 ] && [ -s "$OUT/cli-files.txt" ]; then say "  ⚠ CLI batch produced no output — CLI-judged tests will be UNKNOWN/ERROR"; fi
  # Per-test CLI output is kept as <name>.cli.txt and NEVER overwritten by an HTTP re-run (<name>.http.txt); <name>.txt is the
  # output that decided the verdict.
  awk -v out="$OUT" '/^@@FILE /{cur=out"/"$2".cli.txt"; next} cur{print > cur}' "$OUT/batch.out"

  for f in $(cat "$OUT/files.txt"); do
    b=$(basename "$f" .php)
    rm_=$(route_marker "$f"); url=$(declared_url "$f")
    port=$(echo "$url" | cut -d: -f2)
    [ -z "$port" ] && case "$b" in test_swudeck*) port=$SWUDECK_PORT ;; *) port=$SWUSIM_PORT ;; esac

    # Route decision: explicit marker > a declared localhost URL (HTTP-native: needs APCu or a site-bound DB the CLI SAPI lacks, and
    # running them under CLI first exhausts MySQL's connection pool) > CLI first with an artefact-only HTTP fallback.
    if   [ "$rm_" = cli ];  then route=cli;  why="marker"
    elif [ "$rm_" = http ]; then route=http; why="marker"
    elif [ -n "$url" ];     then route=http; why="declared-url"
    else route=auto; why="cli-first"; fi

    via=CLI; ST=UNKNOWN; LAST=""; src="$OUT/$b.cli.txt"; PROBE=""
    http_run() {
      local attempt code
      for attempt in 1 2; do
        code=$(curl -s --max-time 90 -o "$OUT/$b.http.raw" -w '%{http_code}' "http://localhost:$port/TCGEngine/$f" 2>/dev/null) || code=000
        sed 's/<[^>]*>//g' "$OUT/$b.http.raw" 2>/dev/null > "$OUT/$b.http.txt"
        # A DB connect failure under load is transient, not a verdict — back off once and retry.
        grep -q 'mysqli_connect' "$OUT/$b.http.txt" || break
        [ "$attempt" = 1 ] && sleep 3
      done
      via="HTTP:$port"; src="$OUT/$b.http.txt"
      # An empty body or a non-200 status is an ERROR — never a pass (a 404 with no body used to fall through to PASS).
      if [ "$code" != 200 ]; then ST=ERROR; LAST="HTTP $code"; [ -s "$OUT/$b.http.txt" ] && LAST="HTTP $code: $(grep -v '^[[:space:]]*$' "$OUT/$b.http.txt" | tail -1)"; return; fi
      if ! grep -q '[^[:space:]]' "$OUT/$b.http.txt"; then ST=ERROR; LAST="HTTP 200 empty body"; return; fi
      classify "$OUT/$b.http.txt"
    }

    case "$route" in
      http) http_run ;;
      cli|auto)
        if [ ! -s "$OUT/$b.cli.txt" ]; then
          : > "$OUT/$b.cli.txt"; ST=ERROR; LAST="CLI produced no output"
        else
          classify "$OUT/$b.cli.txt"
        fi
        if [ "$route" = auto ] && [ "$ST" != PASS ] && cli_artefact "$OUT/$b.cli.txt"; then
          cp "$OUT/$b.cli.txt" "$OUT/$b.cli.kept.txt"
          cli_st="$ST"; cli_last="$LAST"
          http_run
          why="cli→http (CLI env artefact; CLI said $cli_st: ${cli_last:0:50})"
        elif [ "$route" = auto ] && [ "$ST" != PASS ]; then
          # No environment signature, so the CLI verdict stands and is NOT overruled. But a test that only passes under the web SAPI is
          # mis-routed, and the fix is a marker — so probe HTTP once (output kept as <name>.http.txt) and say what it would have said.
          cli_st="$ST"; cli_last="$LAST"
          pc=$(curl -s --max-time 90 -o "$OUT/$b.http.raw" -w '%{http_code}' "http://localhost:$port/TCGEngine/$f" 2>/dev/null) || pc=000
          sed 's/<[^>]*>//g' "$OUT/$b.http.raw" 2>/dev/null > "$OUT/$b.http.txt"
          if [ "$pc" != 200 ] || ! grep -q '[^[:space:]]' "$OUT/$b.http.txt"; then PROBE="HTTP probe: $pc/empty"
          else classify "$OUT/$b.http.txt"; PROBE="HTTP probe: $ST"; fi
          ST="$cli_st"; LAST="$cli_last"
          [ "$PROBE" = "HTTP probe: PASS" ] && PROBE="HTTP probe: PASS → likely mis-routed: add REGRESSION-ROUTE: http"
        fi ;;
    esac
    cp "$src" "$OUT/$b.txt" 2>/dev/null || true

    case "$ST" in
      PASS) PASSN=$((PASSN+1)) ;;
      UNKNOWN)
        if [ -f "$UNKNOWN_OK" ] && sed 's/#.*//; s/[[:space:]]//g' "$UNKNOWN_OK" | grep -qx "$b"; then PASSN=$((PASSN+1)); else
          UNKNOWNS+=("$b ($via; $why) last line: ${LAST:0:90}"); fi ;;
      *)
        h=$(hint_of "$src" "$via"); [ -n "$PROBE" ] && h="${h:+$h; }$PROBE"
        case "$LAST" in "HTTP 000"*) h="${h:+$h; }service on :$port not reachable (start its container, or REGRESSION-REQUIRES)" ;; esac
        [ -n "$h" ] && h=" — $h"
        # The baseline carries a REASON after each name, so strip comments before matching —
        # a whole-line grep would match nothing and report every known-red as new.
        if [ -f "$BASELINE" ] && sed 's/#.*//; s/[[:space:]]//g' "$BASELINE" | grep -qx "$b"; then KNOWN+=("$b")
        else NEWRED+=("$ST $b ($via; $why) ${LAST:0:70}$h"); fi ;;
    esac
  done
  # Totals are printed even with --quiet.
  echo "integration: $PASSN pass · ${#NEWRED[@]} red · ${#UNKNOWNS[@]} unknown · ${#SKIPS[@]} skipped · ${#KNOWN[@]} known-red"
  for r in "${NEWRED[@]:-}"; do [ -n "$r" ] && echo "  ✗ $r"; done
  for r in "${UNKNOWNS[@]:-}"; do [ -n "$r" ] && echo "  ? $r"; done
  for r in "${SKIPS[@]:-}"; do [ -n "$r" ] && echo "  ~ SKIP $r"; done
fi

# ── render ─────────────────────────────────────────────────────────────────────
if [ "$RUN_RENDER" = 1 ]; then
  say "── render ──"
  docker exec -w "$WEBROOT" "$CONTAINER" php -d xdebug.mode=off \
    SharedUI/Render/Tests/RunRenderTests.php >"$OUT/render.txt" 2>&1
  rc=$?
  tally=$(grep -oE 'PASS=[0-9]+ FAIL=[0-9]+' "$OUT/render.txt" | tail -1)
  echo "render: ${tally:-no PASS=/FAIL= tally} (exit=$rc)"
  # RunRenderTests.php ends "RED" with a FAIL=N tally but exits 0 (seen 2026-09-15: PASS=251 FAIL=5, exit 0), so the
  # exit code alone read a red render suite as green. Read its verdict line too.
  if [ $rc -ne 0 ] || grep -qE '^RED$|FAIL=[1-9]' "$OUT/render.txt"; then FAILED+=("render"); tail -7 "$OUT/render.txt"; fi
fi

echo
if [ ${#FAILED[@]} -eq 0 ] && [ ${#NEWRED[@]} -eq 0 ] && [ ${#UNKNOWNS[@]} -eq 0 ]; then
  echo "GREEN (output: $OUT)"; exit 0
fi
echo "RED: ${FAILED[*]:-} ${#NEWRED[@]} integration failure(s), ${#UNKNOWNS[@]} unknown (output: $OUT)"; exit 1
