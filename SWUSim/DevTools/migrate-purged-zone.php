<?php
// MIGRATE SAVED SWUSim GAMESTATES TO THE PURGED-ZONE LAYOUT (SKY, 2026-12-05).
//
// WHY. The Purged zone (a per-seat, public pile beside the discard — Inherit's "purge a card") is POSITIONAL in the saved
// gamestate: Gamestate.txt is "count line + that many item lines" per zone, zones grouped BY TYPE in schema order
// (Deck x4, Hand x4, Discard x4, **Purged x4**, Resources x4, …). A game saved BEFORE the regen has no Purged group, so the new
// parser reads every later zone one group early and the board is garbage. The same positions are baked into:
//   • every UNDO snapshot (player 1's Versions entries): a base64(deflate()) payload of "<v0>"-separated fields whose order is the
//     schema's `Module: Versions=` list — pXPurged now sits right after pXDiscard;
//   • the replay's recorded INITIAL STATE (the MR1: line after the game log): a JSON string holding a whole gamestate text.
// This script rewrites all three, and nothing else.
//
// SAFETY. DRY RUN by default (changes nothing, prints a per-game decision). A game is classified STRUCTURALLY — the file is walked
// under both layouts and must consume EXACTLY to its tail under exactly one of them — so it never guesses: a game that already has
// the Purged group is "new" (left alone), one that fits neither layout is "unrecognized" (left alone, reported). --apply writes
// Gamestate.txt atomically (tmp file + rename), keeps the original next to it as Gamestate.txt.pre-purged (never overwritten), keeps
// the file's mtime, and re-classifies the result as "new" before it commits. Idempotent: a second run finds only "new" games.
//
// ⚠ It cannot repair a game that the NEW code has already loaded and re-saved while the file was still old — that file is
// structurally "new" but its zones were misread (garbage in, garbage saved); such a game is simply not recognisable as old. Run it
// as soon as possible after the deploy, and only on files the engine is not writing to (see PRODUCTION below).
//
// USAGE (inside the web container / on the box, as the web user — never as root, which would re-own the files):
//   php SWUSim/DevTools/migrate-purged-zone.php                       # dry run over SWUSim/Games
//   php SWUSim/DevTools/migrate-purged-zone.php --game=1234567        # one game
//   php SWUSim/DevTools/migrate-purged-zone.php --apply               # migrate every recognised old game
//   php SWUSim/DevTools/migrate-purged-zone.php --max-age-days=30    # only games whose Gamestate.txt changed in the last 30 days
//   flags: --games-dir=DIR (default <repo>/SWUSim/Games)  --quiet (summary + problems only)  --apply
//          --max-age-days=N  skip (without even reading) a game not modified in N days — an old finished game is an archive, and every
//                            migrated game keeps a full-size Gamestate.txt.pre-purged backup beside it (mind the disk: the dry run
//                            reports the total size of what it would migrate).
// Exit code: 0 = nothing wrong (dry run: nothing to do OR candidates listed), 1 = an unrecognized game or a write failure.
//
// PRODUCTION. The engine keeps each game's record in APCu for 1 hour (SIM_GAME_RECORD_CACHE_TTL) and rewrites the file on every
// action. A game idle for over an hour is read from the file; a game being played right now is not safe to touch. Run it, check
// the dry run's "old" list, then --apply; re-run the dry run to confirm only "new" remain.

const PURGED_MIG_PLAYERS      = 4;
const PURGED_MIG_OLD_GROUPS   = 12;   // Deck Hand Discard Resources Leader Base GroundArena SpaceArena GlobalEffects DecisionQueue TempZone Versions
const PURGED_MIG_NEW_GROUPS   = 13;   // the same with Purged after Discard
const PURGED_MIG_DISCARD_GRP  = 3;    // Discard is the 3rd group; the Purged group is inserted right after it
const PURGED_MIG_VERSIONS_GRP_OLD = 12;
const PURGED_MIG_SCALARS      = 15;   // TurnNumber … UniqueIDCounter, between the zone groups and the EffectStack
// Undo-snapshot payload: "<v0>" fields = the schema's Versions= list + 1 trailing field. Old layout = 4 fewer (one Purged per seat).
const PURGED_MIG_SNAP_FIELDS_NEW = 64;
const PURGED_MIG_SNAP_FIELDS_OLD = 60;
// 0-based positions, in the OLD field list, AFTER which an (empty) Purged field is inserted: pNDiscard = 18 + 11*(N-1).
const PURGED_MIG_SNAP_INSERT_AFTER = [18, 29, 40, 51];

// ── Layout walk ─────────────────────────────────────────────────────────────────────────────────────────────────────
function purgedMigIsCount(string $line): bool { return preg_match('/^\s*\d+\s*$/', $line) === 1; }

// Walk $groups groups of 4 seats starting at line 2; returns the start index of each group, the index after them, or null if a
// count line is not a number / runs past the end. $lines are the file split on "\n" (a "\r" stays on its line).
function purgedMigWalk(array $lines, int $effLen, int $groups): ?array {
    $idx = 2; $starts = [];
    for ($g = 0; $g < $groups; $g++) {
        $starts[$g] = $idx;
        for ($s = 0; $s < PURGED_MIG_PLAYERS; $s++) {
            if ($idx >= $effLen || !purgedMigIsCount($lines[$idx])) return null;
            $idx += 1 + intval($lines[$idx]);
            if ($idx > $effLen) return null;
        }
    }
    // tail: 15 scalars, the EffectStack zone, then GameLog / replay initial state / replay commands / random counter [/ telemetry]
    $a = $idx + PURGED_MIG_SCALARS;
    if ($a >= $effLen || !purgedMigIsCount($lines[$a])) return null;
    $end = $a + 1 + intval($lines[$a]);
    $rest = $effLen - $end;
    if ($rest < 4 || $rest > 5) return null;
    return ['starts' => $starts, 'after' => $idx, 'effectStack' => $a, 'tailStart' => $end];
}

function purgedMigSplit(string $text): array {
    $lines = explode("\n", $text);
    $eff = count($lines);
    if ($eff > 0 && $lines[$eff - 1] === '') $eff--;          // the trailing newline's empty element
    return [$lines, $eff];
}

// 'old' | 'new' | 'unrecognized' | 'ambiguous'
function purgedMigClassify(string $text): string {
    if (strpos($text, "\n") === false) return 'unrecognized';
    [$lines, $eff] = purgedMigSplit($text);
    $old = purgedMigWalk($lines, $eff, PURGED_MIG_OLD_GROUPS) !== null;
    $new = purgedMigWalk($lines, $eff, PURGED_MIG_NEW_GROUPS) !== null;
    if ($old && $new) return 'ambiguous';
    return $old ? 'old' : ($new ? 'new' : 'unrecognized');
}

// ── Undo snapshots ──────────────────────────────────────────────────────────────────────────────────────────────────
// payload field marker: '~' base64(gzdeflate) · '!' base64(raw) · otherwise legacy bare base64 (see UndoStack.php).
function purgedMigDecodePayload(string $field): ?string {
    if ($field === '') return null;
    $m = $field[0];
    if ($m === '~') { $raw = base64_decode(substr($field, 1), true); $out = $raw === false ? false : @gzinflate($raw); }
    elseif ($m === '!') { $out = base64_decode(substr($field, 1), true); }
    else { $out = base64_decode($field, true); }
    return ($out === false) ? null : $out;
}
function purgedMigEncodePayload(string $payload, string $marker): string {
    if ($marker === '~') return '~' . base64_encode(gzdeflate($payload, 6));
    if ($marker === '!') return '!' . base64_encode($payload);
    return base64_encode($payload);
}
// One Versions line ("0:<seat>\t<phase>\t<boundary>\t<revealed>\t<b64 name>\t<payload>"): returns [newLine, 'patched'|'already'|'skip'].
function purgedMigPatchVersionLine(string $line): array {
    $cr = (substr($line, -1) === "\r") ? "\r" : '';
    $body = $cr === '' ? $line : substr($line, 0, -1);
    $f = explode("\t", $body);
    if (count($f) < 6) return [$line, 'skip'];
    $payload = $f[5];
    $marker = ($payload !== '' && ($payload[0] === '~' || $payload[0] === '!')) ? $payload[0] : '';
    $plain = purgedMigDecodePayload($payload);
    if ($plain === null) return [$line, 'skip'];
    $fields = explode('<v0>', $plain);
    if (count($fields) === PURGED_MIG_SNAP_FIELDS_NEW) return [$line, 'already'];
    if (count($fields) !== PURGED_MIG_SNAP_FIELDS_OLD) return [$line, 'skip'];
    foreach (array_reverse(PURGED_MIG_SNAP_INSERT_AFTER) as $after) array_splice($fields, $after + 1, 0, ['']);
    $f[5] = purgedMigEncodePayload(implode('<v0>', $fields), $marker);
    return [implode("\t", $f) . $cr, 'patched'];
}

// ── The migration ───────────────────────────────────────────────────────────────────────────────────────────────────
// Returns ['text' => migrated text, 'stats' => [...]] or null when $text is not a recognised OLD gamestate.
function purgedMigMigrate(string $text): ?array {
    if (purgedMigClassify($text) !== 'old') return null;
    [$lines, $eff] = purgedMigSplit($text);
    $w = purgedMigWalk($lines, $eff, PURGED_MIG_OLD_GROUPS);
    $stats = ['snapshots' => 0, 'snapshotsSkipped' => 0, 'replayState' => 'none'];

    // (1) undo snapshots — the Versions group (12th); do this BEFORE inserting lines so the indices still match.
    $idx = $w['starts'][PURGED_MIG_VERSIONS_GRP_OLD - 1];
    for ($s = 0; $s < PURGED_MIG_PLAYERS; $s++) {
        $n = intval($lines[$idx]);
        for ($i = 1; $i <= $n; $i++) {
            if (!preg_match('/^0:\d+\t/', $lines[$idx + $i])) continue;
            [$nl, $how] = purgedMigPatchVersionLine($lines[$idx + $i]);
            if ($how === 'patched') { $lines[$idx + $i] = $nl; $stats['snapshots']++; }
            elseif ($how === 'skip') $stats['snapshotsSkipped']++;
        }
        $idx += 1 + $n;
    }

    // A snapshot we could not decode / recognise cannot be left in the old layout (Undo would restore a misaligned state): refuse the game.
    if ($stats['snapshotsSkipped'] > 0) return null;

    // (2) the replay's recorded initial state: tailStart = GameLog, +1 = initial state, +2 = commands.
    $ri = $w['tailStart'] + 1;
    $rl = rtrim($lines[$ri], "\r");
    if (strpos($rl, 'MR1:') === 0) {
        $cr = (substr($lines[$ri], -1) === "\r") ? "\r" : '';
        $gz = base64_decode(substr($rl, 4), true);
        $json = $gz === false ? false : (@gzdecode($gz) ?: $gz);
        $val = $json === false ? null : json_decode($json, true);
        if (is_string($val) && strpos($val, "\n") !== false) {
            $inner = purgedMigMigrate($val);
            if ($inner !== null) {
                $lines[$ri] = 'MR1:' . base64_encode(gzencode(json_encode($inner['text'], JSON_UNESCAPED_SLASHES), 6)) . $cr;
                $stats['replayState'] = 'patched';
            } else {
                $stats['replayState'] = (purgedMigClassify($val) === 'new') ? 'already' : 'skipped';
            }
        }
    }

    // (3) the four empty Purged zones, right after the Discard group.
    $eol = (strpos($lines[0], "\r") !== false) ? "\r" : '';
    $ins = array_fill(0, PURGED_MIG_PLAYERS, '0' . $eol);
    $discardEnd = $w['starts'][PURGED_MIG_DISCARD_GRP];   // the 0-based start of the 4th group = the index right after the Discard group
    array_splice($lines, $discardEnd, 0, $ins);
    $out = implode("\n", $lines);
    // The result must be recognised as NEW, or it is not written.
    if (purgedMigClassify($out) !== 'new') return null;
    return ['text' => $out, 'stats' => $stats];
}

// ── CLI ─────────────────────────────────────────────────────────────────────────────────────────────────────────────
function purgedMigMain(array $argv): int {
    $opts = ['apply' => false, 'quiet' => false, 'game' => '', 'dir' => dirname(__DIR__) . '/Games', 'maxAge' => 0];
    foreach (array_slice($argv, 1) as $a) {
        if ($a === '--apply') $opts['apply'] = true;
        elseif ($a === '--quiet') $opts['quiet'] = true;
        elseif (strpos($a, '--game=') === 0) $opts['game'] = substr($a, 7);
        elseif (strpos($a, '--games-dir=') === 0) $opts['dir'] = rtrim(substr($a, 12), '/');
        elseif (strpos($a, '--max-age-days=') === 0) $opts['maxAge'] = max(0, intval(substr($a, 15)));
        else { fwrite(STDERR, "unknown argument: $a\n"); return 1; }
    }
    $names = $opts['game'] !== '' ? [$opts['game']] : (is_dir($opts['dir']) ? array_values(array_diff(scandir($opts['dir']), ['.', '..'])) : []);
    $counts = ['old' => 0, 'new' => 0, 'unrecognized' => 0, 'ambiguous' => 0, 'migrated' => 0, 'failed' => 0, 'nofile' => 0, 'aged' => 0];
    $oldBytes = 0; $cutoff = $opts['maxAge'] > 0 ? time() - $opts['maxAge'] * 86400 : 0;
    $problems = [];
    foreach ($names as $name) {
        if (!preg_match('/^[A-Za-z0-9_-]+$/', $name)) continue;
        $path = $opts['dir'] . "/$name/Gamestate.txt";
        if (!is_file($path)) { $counts['nofile']++; continue; }
        if ($cutoff > 0 && ($mt = @filemtime($path)) !== false && $mt < $cutoff) { $counts['aged']++; continue; }   // not even read
        $text = (string)file_get_contents($path);
        $state = purgedMigClassify($text);
        $counts[$state]++;
        if ($state === 'old') $oldBytes += strlen($text);
        if ($state === 'unrecognized' || $state === 'ambiguous') { $problems[] = "$name: $state"; }
        if ($state !== 'old') { if (!$opts['quiet'] && $state === 'new' && $opts['game'] !== '') echo "$name: already new\n"; continue; }
        $res = purgedMigMigrate($text);
        if ($res === null) { $counts['failed']++; $problems[] = "$name: classified old but the migration did not produce a valid new layout — left untouched"; continue; }
        $st = $res['stats'];
        $desc = "$name: old → new (snapshots patched {$st['snapshots']}, skipped {$st['snapshotsSkipped']}; replay state {$st['replayState']})";
        if (!$opts['apply']) { if (!$opts['quiet']) echo "[dry] $desc\n"; continue; }
        $bak = $path . '.pre-purged';
        $tmp = $path . '.tmp-' . getmypid();
        $mtime = filemtime($path);
        $ok = true;
        if (!is_file($bak)) $ok = @copy($path, $bak);
        if ($ok) $ok = (@file_put_contents($tmp, $res['text']) === strlen($res['text']));
        if ($ok) $ok = @rename($tmp, $path);
        if ($ok && $mtime !== false) @touch($path, $mtime);
        if (!$ok) { @unlink($tmp); $counts['failed']++; $problems[] = "$name: write failed (original untouched)"; continue; }
        $counts['migrated']++;
        if (!$opts['quiet']) echo "[ok] $desc\n";
    }
    echo ($opts['apply'] ? 'APPLIED' : 'DRY RUN') . " — games: old={$counts['old']} new={$counts['new']} unrecognized={$counts['unrecognized']} ambiguous={$counts['ambiguous']}"
       . ($opts['apply'] ? " migrated={$counts['migrated']} failed={$counts['failed']}" : '') . " (no Gamestate.txt: {$counts['nofile']}"
       . ($opts['maxAge'] > 0 ? ", older than {$opts['maxAge']}d and skipped: {$counts['aged']}" : '') . ")\n"
       . "old games total " . round($oldBytes / 1048576, 1) . " MB" . ($opts['apply'] ? ' (each also kept as Gamestate.txt.pre-purged)' : " — a backup of the same size is written beside each on --apply") . "\n";
    foreach ($problems as $p) echo "  ! $p\n";
    if (!$opts['apply'] && $counts['old'] > 0) echo "Re-run with --apply to migrate the {$counts['old']} old game(s).\n";
    return ($counts['unrecognized'] + $counts['ambiguous'] + $counts['failed']) > 0 ? 1 : 0;
}

if (PHP_SAPI === 'cli' && isset($argv[0]) && realpath($argv[0]) === __FILE__) exit(purgedMigMain($argv));
