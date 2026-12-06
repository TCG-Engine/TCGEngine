<?php
// SWUSim/DevTools/migrate-purged-zone.php — the saved-game migration for the Purged zone (SKY, 2026-12-05).
//   docker exec -w /var/www/html/TCGEngine otmtcge-swusim-web-server-1 php -d xdebug.mode=off DevTools/tdd-regression/test_swusim_purged_migration.php
//
// The migration is only trustworthy if it inverts a DOWNGRADE exactly, so this test builds a NEW-format gamestate (synthetic, and
// every real local game it can find), DOWNGRADES it with an independent test-side function (strip the 4 Purged lines, strip the 4
// Purged fields from every undo snapshot, recursively downgrade the replay's initial state), and requires migrate(old) === new
// byte-for-byte. Plus the classifier's refusals, idempotence, line endings, and the CLI (dry run writes nothing; --apply writes,
// backs up, preserves mtime; a second run is a no-op).
chdir(dirname(__DIR__, 2));
require_once './SWUSim/DevTools/migrate-purged-zone.php';

$checks = [];

// ── helpers: build a NEW-format gamestate ─────────────────────────────────────────────────────────────────────────
function mkZoneText(array $items, string $eol): string { return count($items) . $eol . implode('', array_map(fn($i) => $i . $eol, $items)); }
function mkSnapshotPayload(int $fields, string $marker): string {
    $f = [];
    // In the NEW layout the four Purged slots (after each seat's Discard) are empty — nothing has been purged in a fresh game.
    for ($i = 0; $i < $fields; $i++) $f[] = ($fields === PURGED_MIG_SNAP_FIELDS_NEW && in_array($i, [19, 31, 43, 55], true)) ? '' : "F$i";
    $plain = implode('<v0>', $f);
    return purgedMigEncodePayload($plain, $marker);
}
// $newLayout: 13 groups (with Purged) vs 12. $versions = list of version lines for seat 1; $initial = replay initial-state text or null.
function mkGamestate(bool $newLayout, string $eol, array $versions, ?string $initial, bool $telemetry = true): string {
    $t = "1$eol" . "7$eol";
    $groups = $newLayout
        ? ['Deck','Hand','Discard','Purged','Resources','Leader','Base','GroundArena','SpaceArena','GlobalEffects','DecisionQueue','TempZone','Versions']
        : ['Deck','Hand','Discard','Resources','Leader','Base','GroundArena','SpaceArena','GlobalEffects','DecisionQueue','TempZone','Versions'];
    foreach ($groups as $g) {
        for ($seat = 1; $seat <= 4; $seat++) {
            if ($g === 'Versions') { $t .= mkZoneText($seat === 1 ? $versions : [], $eol); continue; }
            $items = ($seat <= 2 && in_array($g, ['Deck','Hand','Discard','Leader','Base','GroundArena'], true))
                ? ["{$g}_{$seat}_a x 1 0", "{$g}_{$seat}_b x 0 2"] : [];
            if ($g === 'Purged') $items = [];
            $t .= mkZoneText($items, $eol);
        }
    }
    for ($i = 0; $i < PURGED_MIG_SCALARS; $i++) $t .= "scalar$i$eol";
    $t .= mkZoneText([], $eol);                                  // EffectStack
    $t .= "GAMELOGLINE$eol";
    $t .= ($initial === null ? '-' : 'MR1:' . base64_encode(gzencode(json_encode($initial, JSON_UNESCAPED_SLASHES), 6))) . $eol;
    $t .= "MR1:COMMANDS$eol";
    $t .= "42$eol";
    if ($telemetry) $t .= "-$eol";
    return $t;
}
// Independent DOWNGRADE (test-side inverse): new text -> old text, or null if it would lose data.
function downgrade(string $text): ?string {
    [$lines, $eff] = purgedMigSplit($text);
    $w = purgedMigWalk($lines, $eff, PURGED_MIG_NEW_GROUPS);
    if ($w === null) return null;
    // snapshots (the 13th group = Versions in the NEW layout)
    $idx = $w['starts'][12];
    for ($s = 0; $s < 4; $s++) {
        $n = intval($lines[$idx]);
        for ($i = 1; $i <= $n; $i++) {
            $line = $lines[$idx + $i];
            if (!preg_match('/^0:\d+\t/', $line)) continue;
            $cr = substr($line, -1) === "\r" ? "\r" : '';
            $f = explode("\t", $cr === '' ? $line : substr($line, 0, -1));
            $p = $f[5]; $mk = ($p !== '' && ($p[0] === '~' || $p[0] === '!')) ? $p[0] : '';
            $plain = purgedMigDecodePayload($p); if ($plain === null) return null;
            $fields = explode('<v0>', $plain);
            if (count($fields) !== PURGED_MIG_SNAP_FIELDS_NEW) return null;
            foreach ([55, 43, 31, 19] as $k) { if ($fields[$k] !== '') return null; array_splice($fields, $k, 1); }
            $f[5] = purgedMigEncodePayload(implode('<v0>', $fields), $mk);
            $lines[$idx + $i] = implode("\t", $f) . $cr;
        }
        $idx += 1 + $n;
    }
    // replay initial state
    $ri = $w['tailStart'] + 1; $rl = rtrim($lines[$ri], "\r");
    if (strpos($rl, 'MR1:') === 0) {
        $cr = substr($lines[$ri], -1) === "\r" ? "\r" : '';
        $gz = base64_decode(substr($rl, 4), true); $json = $gz === false ? false : (@gzdecode($gz) ?: $gz);
        $val = $json === false ? null : json_decode($json, true);
        if (is_string($val) && strpos($val, "\n") !== false) {
            $inner = downgrade($val); if ($inner === null) return null;
            $lines[$ri] = 'MR1:' . base64_encode(gzencode(json_encode($inner, JSON_UNESCAPED_SLASHES), 6)) . $cr;
        }
    }
    // the 4 Purged count lines (4th group), each must be "0"
    $ps = $w['starts'][3];
    for ($s = 0; $s < 4; $s++) if (intval($lines[$ps + $s]) !== 0) return null;
    array_splice($lines, $ps, 4);
    return implode("\n", $lines);
}

foreach (["\r\n" => 'CRLF', "\n" => 'LF'] as $eol => $label) {
    $snapNew = '0:1' . "\t" . 'MAIN' . "\t" . 'action' . "\t" . '0' . "\t" . base64_encode('Start of Game') . "\t" . mkSnapshotPayload(PURGED_MIG_SNAP_FIELDS_NEW, '~');
    $snapNew2 = '0:2' . "\t" . 'MAIN' . "\t" . 'action' . "\t" . '1' . "\t" . base64_encode('x') . "\t" . mkSnapshotPayload(PURGED_MIG_SNAP_FIELDS_NEW, '!');
    $snapNew3 = '0:1' . "\t" . 'MAIN' . "\t" . 'action' . "\t" . '0' . "\t" . base64_encode('legacy') . "\t" . mkSnapshotPayload(PURGED_MIG_SNAP_FIELDS_NEW, '');
    $inner = mkGamestate(true, $eol, [$snapNew], null);
    $new = mkGamestate(true, $eol, [$snapNew, $snapNew2, $snapNew3], $inner);
    $old = downgrade($new);
    $checks["$label: the fixture downgrades"] = $old !== null && $old !== $new;
    $checks["$label: new fixture is classified new"] = purgedMigClassify($new) === 'new';
    $checks["$label: downgraded fixture is classified old"] = $old !== null && purgedMigClassify($old) === 'old';
    $res = $old === null ? null : purgedMigMigrate($old);
    $checks["$label: migrate(old) is byte-identical to the original new text"] = $res !== null && $res['text'] === $new;
    $checks["$label: all 3 snapshots patched (marker ~ / ! / legacy)"] = $res !== null && $res['stats']['snapshots'] === 3;
    $checks["$label: the replay initial state was patched"] = $res !== null && $res['stats']['replayState'] === 'patched';
    $checks["$label: migrate(new) refuses (idempotent)"] = purgedMigMigrate($new) === null;
    $checks["$label: migrating twice changes nothing"] = $res !== null && purgedMigMigrate($res['text']) === null;
    // a file without the optional telemetry line is still recognised
    $oldNoTel = downgrade(mkGamestate(true, $eol, [$snapNew], null, false));
    $checks["$label: an old file without the telemetry line is recognised"] = $oldNoTel !== null && purgedMigClassify($oldNoTel) === 'old';
}

// ── refusals: never guess ─────────────────────────────────────────────────────────────────────────────────────────
$good = mkGamestate(true, "\r\n", [], null);
$checks['empty text is unrecognized']            = purgedMigClassify('') === 'unrecognized';
$checks['a truncated file is unrecognized']      = purgedMigClassify(substr($good, 0, intval(strlen($good) / 2))) === 'unrecognized';
$checks['a file with a non-numeric count is unrecognized'] = purgedMigClassify(str_replace("1\r\n7\r\n2\r\n", "1\r\n7\r\nX\r\n", $good)) === 'unrecognized';
$checks['extra trailing lines are unrecognized'] = purgedMigClassify($good . "junk\r\njunk\r\njunk\r\n") === 'unrecognized';
// a snapshot with an unexpected field count aborts the whole game (no half migration)
$badSnap = '0:1' . "\t" . 'MAIN' . "\t" . 'action' . "\t" . '0' . "\t" . base64_encode('n') . "\t" . mkSnapshotPayload(33, '~');
$oldBad = mkGamestate(false, "\r\n", [$badSnap], null);
$checks['an old game with an unreadable snapshot is not migrated'] = purgedMigClassify($oldBad) === 'old' && purgedMigMigrate($oldBad) === null;

// ── real local games: downgrade(real) -> migrate -> identical ─────────────────────────────────────────────────────
$realTried = 0; $realOk = 0;
foreach (glob('./SWUSim/Games/*/Gamestate.txt') ?: [] as $f) {
    if ($realTried >= 6) break;
    $t = (string)@file_get_contents($f);
    if (purgedMigClassify($t) !== 'new') continue;
    $o = downgrade($t);
    if ($o === null || purgedMigClassify($o) !== 'old') continue;
    $realTried++;
    $r = purgedMigMigrate($o);
    if ($r !== null && $r['text'] === $t) $realOk++;
}
$checks["real local games round-trip ($realOk/$realTried; 0 tried = none eligible here)"] = $realOk === $realTried;

// ── the CLI against a temp games dir ──────────────────────────────────────────────────────────────────────────────
$dir = sys_get_temp_dir() . '/purged_mig_' . getmypid();
@mkdir("$dir/G1", 0777, true); @mkdir("$dir/G2", 0777, true); @mkdir("$dir/G3", 0777, true);
$snap = '0:1' . "\t" . 'MAIN' . "\t" . 'action' . "\t" . '0' . "\t" . base64_encode('s') . "\t" . mkSnapshotPayload(PURGED_MIG_SNAP_FIELDS_NEW, '~');
$newText = mkGamestate(true, "\r\n", [$snap], null);
$oldText = downgrade($newText);
file_put_contents("$dir/G1/Gamestate.txt", $oldText);         // old
file_put_contents("$dir/G2/Gamestate.txt", $newText);         // already new
file_put_contents("$dir/G3/Gamestate.txt", "garbage\n");      // unrecognized
touch("$dir/G1/Gamestate.txt", 1700000000);
$run = function (array $args) { return [shell_exec('php ' . escapeshellarg(__DIR__ . '/../../SWUSim/DevTools/migrate-purged-zone.php') . ' ' . implode(' ', array_map('escapeshellarg', $args)) . ' 2>&1; echo "[exit $?]"')]; };
[$dry] = $run(["--games-dir=$dir"]);
$checks['dry run: reports 1 old, 1 new, 1 unrecognized'] = strpos($dry, 'old=1 new=1 unrecognized=1') !== false;
$checks['dry run: writes nothing'] = file_get_contents("$dir/G1/Gamestate.txt") === $oldText && !is_file("$dir/G1/Gamestate.txt.pre-purged");
$checks['dry run: exit 1 (an unrecognized game is a problem)'] = strpos($dry, '[exit 1]') !== false;
[$app] = $run(["--games-dir=$dir", '--apply']);
$checks['apply: the old game is migrated byte-exact'] = file_get_contents("$dir/G1/Gamestate.txt") === $newText;
$checks['apply: the original is kept as .pre-purged'] = is_file("$dir/G1/Gamestate.txt.pre-purged") && file_get_contents("$dir/G1/Gamestate.txt.pre-purged") === $oldText;
$checks['apply: mtime preserved'] = filemtime("$dir/G1/Gamestate.txt") === 1700000000;
$checks['apply: the new game and the garbage are untouched'] = file_get_contents("$dir/G2/Gamestate.txt") === $newText && file_get_contents("$dir/G3/Gamestate.txt") === "garbage\n";
$checks['apply: no tmp files left'] = glob("$dir/G1/*.tmp-*") === [];
[$again] = $run(["--games-dir=$dir", '--apply']);
$checks['second apply: finds nothing to migrate'] = strpos($again, 'old=0') !== false && strpos($again, 'migrated=0') !== false;
$checks['second apply: the backup is not overwritten'] = file_get_contents("$dir/G1/Gamestate.txt.pre-purged") === $oldText;
// A pre-existing backup is NEVER overwritten, even if the game is old again (e.g. restored): put an OLD game back with a different
// stale backup beside it and apply — the backup must survive byte-for-byte.
file_put_contents("$dir/G1/Gamestate.txt", $oldText);
file_put_contents("$dir/G1/Gamestate.txt.pre-purged", "ORIGINAL-BACKUP-MUST-SURVIVE");
$run(["--games-dir=$dir", '--game=G1', '--apply']);
$checks['a pre-existing backup is not overwritten when an old game is migrated again'] =
    file_get_contents("$dir/G1/Gamestate.txt.pre-purged") === "ORIGINAL-BACKUP-MUST-SURVIVE" && file_get_contents("$dir/G1/Gamestate.txt") === $newText;
// --max-age-days: an old game not modified for longer than the window is skipped UNREAD (left old, no backup), a recent one is migrated.
@mkdir("$dir/G4", 0777, true); @mkdir("$dir/G5", 0777, true);
file_put_contents("$dir/G4/Gamestate.txt", $oldText); touch("$dir/G4/Gamestate.txt", time() - 90 * 86400);   // ancient
file_put_contents("$dir/G5/Gamestate.txt", $oldText);                                                          // recent
[$aged] = $run(["--games-dir=$dir", '--max-age-days=30']);
$checks['max-age dry run: the ancient old game is skipped, the recent one counted'] = strpos($aged, 'old=1') !== false && strpos($aged, 'skipped: 1') !== false;
$checks['max-age dry run: reports the size of what it would migrate'] = preg_match('/old games total \d+(\.\d+)? MB/', $aged) === 1;
$run(["--games-dir=$dir", '--max-age-days=30', '--apply']);
$checks['max-age apply: the recent old game is migrated'] = file_get_contents("$dir/G5/Gamestate.txt") === $newText && is_file("$dir/G5/Gamestate.txt.pre-purged");
$checks['max-age apply: the ancient old game is untouched (no backup)'] = file_get_contents("$dir/G4/Gamestate.txt") === $oldText && !is_file("$dir/G4/Gamestate.txt.pre-purged");
$checks['max-age apply: the ancient game keeps its old mtime'] = filemtime("$dir/G4/Gamestate.txt") < time() - 80 * 86400;
[$one] = $run(["--games-dir=$dir", '--game=G2']);
$checks['--game=NAME limits the run'] = strpos($one, 'old=0 new=1') !== false;
array_map('unlink', array_merge(glob("$dir/*/*"), []));
foreach (['G1', 'G2', 'G3', 'G4', 'G5'] as $g) @rmdir("$dir/$g"); @rmdir($dir);

$bad = array_keys(array_filter($checks, fn($v) => $v !== true));
echo empty($bad) ? 'PASS (' . count($checks) . " checks)\n" : 'FAIL: ' . implode(' | ', $bad) . "\n";
exit(empty($bad) ? 0 : 1);
