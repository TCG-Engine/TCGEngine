<?php
// DevTools/SWUSimBotSelfPlayTest.php --jobs-file=<jobs> --jobs-dir=<decks> --out=<dir> [--workers=N]: one engine boot, a pcntl_fork per JOB (a line
// "<deck1> <deck2> <seed>"; first player 1; each seat on heuristic-<its deck's "# Style:">), written exactly as sweep_fixtures.sh's run_one writes a game:
// <out>/games/<d1>.<d2>.<seed>.tsv (deck1, deck2, seed, SWUBOT_METRICS, [RESULT] sans coverage, game id), <out>/logs/<key>.log, and a passing game's
// SWUSim/Games/<id> folder removed. A job must play the SAME game as a one-process-per-game run: metrics identical.
//   docker exec -w /var/www/html/TCGEngine otmtcge-swusim-web-server-1 php -d apc.enable_cli=1 -d xdebug.mode=off SWUSim/DevTools/tests/fork_jobs_runner_test.php
chdir('/var/www/html/TCGEngine');
$fails = 0;
$check = function ($ok, $msg) use (&$fails) { echo ($ok ? 'PASS' : 'FAIL') . ": $msg\n"; if (!$ok) $fails++; };
$dir = 'SWUSim/BotFixtures/ash-meta-2026-09';
$decks = ['ahsoka-tano_ash_yellow', 'director-krennic_law_blue'];   // DIFFERENT styles (hyperaggro / softcontrol): a seat on the wrong profile changes the game
$style = function (string $d) use ($dir) { preg_match('/^# Style:\s*(\S+)/m', file_get_contents("$dir/$d.txt"), $m); return $m[1]; };
$jobs = [];
foreach (['s001', 's002', 's003'] as $seed) { $jobs[] = [$decks[0], $decks[1], $seed]; $jobs[] = [$decks[1], $decks[0], $seed]; }
$tmp = sys_get_temp_dir() . '/swu_jobs_test_' . getmypid(); @mkdir($tmp, 0777, true);
file_put_contents("$tmp/jobs.txt", implode("\n", array_map(fn($j) => implode(' ', $j), $jobs)) . "\n");
$php = 'php -d apc.enable_cli=1 -d xdebug.mode=off -d memory_limit=1G -d opcache.file_cache=/tmp/swusim-opcache DevTools/SWUSimBotSelfPlayTest.php';
$out = shell_exec("SWUBOT_TRACE=/dev/null $php --jobs-file=" . escapeshellarg("$tmp/jobs.txt") . ' --jobs-dir=' . escapeshellarg($dir) . ' --out=' . escapeshellarg("$tmp/out") . ' --workers=6 2>&1') ?? '';
$rows = [];
foreach ($jobs as $j) {
    $key = implode('.', $j); $f = "$tmp/out/games/$key.tsv";
    if (is_file($f)) $rows[$key] = explode("\t", rtrim(file_get_contents($f), "\n"));
}
$check(count($rows) === count($jobs), 'jobs mode writes one games/<d1>.<d2>.<seed>.tsv per job (' . count($rows) . '/' . count($jobs) . ')');
$check($style($decks[0]) !== $style($decks[1]), 'the two test decks have different styles');
foreach ($jobs as [$a, $b, $seed]) {
    $key = "$a.$b.$seed"; $r = $rows[$key] ?? null;
    $ref = shell_exec("SWUBOT_TRACE=/dev/null $php --games=1 --seed=$seed --first-player=1 --verbose --chooser=heuristic-" . $style($a) . ' --chooser2=heuristic-' . $style($b)
        . ' --deck=' . escapeshellarg("$dir/$a.txt") . ' --deck2=' . escapeshellarg("$dir/$b.txt") . ' 2>/dev/null') ?? '';
    preg_match('/^SWUBOT_METRICS .*$/m', $ref, $rm);
    $check($r !== null && count($r) >= 6 && ($rm[0] ?? 'none') === $r[3], "$key: SWUBOT_METRICS identical to a one-process run");
    $check($r !== null && str_contains($r[4] ?? '', '"fail":0') && !str_contains($r[4], '"coverage"'), "$key: [RESULT] has fail 0 and the coverage dropped");
    $check(is_file("$tmp/out/logs/$key.log") && filesize("$tmp/out/logs/$key.log") > 100, "$key: the game log was kept");
    $check($r !== null && ctype_digit($r[5] ?? '') && !is_dir('SWUSim/Games/' . ($r[5] ?? 'x')), "$key: the passing game's folder is gone");
}
// A job that outlives --game-timeout is killed and recorded as a timeout (fail 99), like run_one's `timeout`; the sweep goes on.
// 0.2 s is shorter than any game (the engine boot alone is longer), so every job in this run times out, deterministically.
$longA = 'luke-skywalker_ash_data-vault'; $longB = 'the-mandalorian_ash_colossus';
file_put_contents("$tmp/jobs2.txt", "$longA $longB s001\n$decks[0] $decks[1] s001\n");
$t0 = microtime(true);
shell_exec("SWUBOT_TRACE=/dev/null $php --jobs-file=" . escapeshellarg("$tmp/jobs2.txt") . ' --jobs-dir=' . escapeshellarg($dir) . ' --out=' . escapeshellarg("$tmp/out2") . ' --workers=2 --game-timeout=0.2 2>&1');
$long = @file_get_contents("$tmp/out2/games/$longA.$longB.s001.tsv") ?: '';
$check(str_contains($long, '"failureSignal":"timeout"') && str_contains($long, '"fail":99'), 'a job past --game-timeout is recorded as a timeout, fail 99');
$check(microtime(true) - $t0 < 20, 'the timed-out job did not hold the sweep up');
$quick = @file_get_contents("$tmp/out2/games/{$decks[0]}.{$decks[1]}.s001.tsv") ?: '';
$check(str_contains($quick, '"failureSignal":"timeout"'), 'the sweep went on: the second job also has its row (timeout)');
foreach (glob("$tmp/out2/*/*") ?: [] as $f) @unlink($f);
foreach (glob("$tmp/out2/*") ?: [] as $f) @rmdir($f);
@rmdir("$tmp/out2"); @unlink("$tmp/jobs2.txt");
// --memory-only jobs: no Gamestate.txt exists, so the child writes the game log from its in-memory end state. Same games, same logs.
$out3 = shell_exec("SWUBOT_TRACE=/dev/null $php --jobs-file=" . escapeshellarg("$tmp/jobs.txt") . ' --jobs-dir=' . escapeshellarg($dir) . ' --out=' . escapeshellarg("$tmp/outm") . ' --workers=6 --memory-only 2>&1') ?? '';
$norm = fn(string $t) => preg_replace('/@\d{9,}\.\d+/', '@T', $t);
foreach ($jobs as [$a, $b, $seed]) {
    $key = "$a.$b.$seed";
    $rf = is_file("$tmp/out/games/$key.tsv") ? explode("\t", rtrim(file_get_contents("$tmp/out/games/$key.tsv"), "\n")) : [];
    $rm = is_file("$tmp/outm/games/$key.tsv") ? explode("\t", rtrim(file_get_contents("$tmp/outm/games/$key.tsv"), "\n")) : [];
    $check(count($rm) >= 6 && ($rm[3] ?? 'm') === ($rf[3] ?? 'f') && str_contains($rm[4] ?? '', '"fail":0'), "$key (memory-only): same metrics as the file-backed job, fail 0");
    $lm = @file_get_contents("$tmp/outm/logs/$key.log"); $lf = @file_get_contents("$tmp/out/logs/$key.log");
    $check($lm !== false && $lf !== false && strlen($lm) > 100 && $norm($lm) === $norm($lf), "$key (memory-only): the game log equals the file-backed log");
}
foreach (glob("$tmp/outm/*/*") ?: [] as $f) @unlink($f);
foreach (glob("$tmp/outm/*") ?: [] as $f) @rmdir($f);
@rmdir("$tmp/outm");
// --value-log-rate=<0..1>: each child logs positions to <out>/pos/<key>.jsonl (SWU_VALUE_LOG, SwuValueFeatures.php) and the parent appends the result line
// value_pack.py expects: {"result":<SWUBOT_METRICS>,"deckA","deckB","styleA","styleB","seed"} — the format value_collect.sh wrote.
shell_exec("SWUBOT_TRACE=/dev/null $php --jobs-file=" . escapeshellarg("$tmp/jobs.txt") . ' --jobs-dir=' . escapeshellarg($dir) . ' --out=' . escapeshellarg("$tmp/outv") . ' --workers=6 --memory-only --value-log-rate=1 2>&1');
foreach (array_slice($jobs, 0, 2) as [$a, $b, $seed]) {
    $key = "$a.$b.$seed"; $f = "$tmp/outv/pos/$key.jsonl";
    $ls = is_file($f) ? file($f, FILE_IGNORE_NEW_LINES) : [];
    $head = json_decode($ls[0] ?? 'null', true); $last = json_decode($ls[count($ls) - 1] ?? 'null', true);
    $tsv = is_file("$tmp/outv/games/$key.tsv") ? explode("\t", rtrim(file_get_contents("$tmp/outv/games/$key.tsv"), "\n")) : [];
    $metrics = json_decode(substr($tsv[3] ?? 'SWUBOT_METRICS null', 15), true);
    $check(count($ls) > 3 && ($head['h'] ?? 0) === 1 && !empty($head['featureVersion']), "$key: position log has a header line and rows (" . count($ls) . ' lines)');
    $check(isset($last['result']) && ($last['result']['winner'] ?? -1) === ($metrics['winner'] ?? -2) && ($last['deckA'] ?? '') === $a && ($last['deckB'] ?? '') === $b
        && ($last['styleA'] ?? '') === $style($a) && ($last['styleB'] ?? '') === $style($b) && ($last['seed'] ?? '') === $seed, "$key: the last line is the result record (winner, decks, styles, seed)");
    $row = json_decode($ls[1] ?? 'null', true);
    $check(is_array($row) && in_array($row[0] ?? 0, [1, 2], true) && count($row) === count($head['names'] ?? []) + 1, "$key: a position row is [seat, one value per feature name]");
}
foreach (glob("$tmp/outv/*/*") ?: [] as $f) @unlink($f);
foreach (glob("$tmp/outv/*") ?: [] as $f) @rmdir($f);
@rmdir("$tmp/outv");
// --retries=N: a failed job (fail != 0 or timeout) is replayed up to N more times, each with a doubled timeout; only the FINAL outcome is written to
// games/<key>.tsv. <out>/retries.log records every failed attempt ("<key> attempt <k> failed: <signal>") and every recovery ("<key> recovered on attempt <k>");
// a job that still fails after the last retry is listed in <out>/failed_final.tsv (key, signal, game id) so a real engine bug is visible, never hidden.
// SWU_JOBS_FAIL_FIRST_ATTEMPT=1 is a TEST HOOK: the child of attempt 1 dies at once, a transient failure that attempt 2 does not repeat.
file_put_contents("$tmp/jobs3.txt", "{$decks[0]} {$decks[1]} s001\n");
shell_exec("SWUBOT_TRACE=/dev/null SWU_JOBS_FAIL_FIRST_ATTEMPT=1 $php --jobs-file=" . escapeshellarg("$tmp/jobs3.txt") . ' --jobs-dir=' . escapeshellarg($dir) . ' --out=' . escapeshellarg("$tmp/out3") . ' --workers=2 --memory-only --retries=2 2>&1');
$k3 = "{$decks[0]}.{$decks[1]}.s001";
$t3 = @file_get_contents("$tmp/out3/games/$k3.tsv") ?: ''; $rl3 = @file_get_contents("$tmp/out3/retries.log") ?: '';
$check(str_contains($t3, '"fail":0'), 'retry: a transient failure is replayed and the job ends as a pass');
$check(str_contains($rl3, "$k3 attempt 1 failed") && str_contains($rl3, "$k3 recovered on attempt 2"), 'retry: retries.log has the failed attempt and the recovery');
$check(!is_file("$tmp/out3/failed_final.tsv") || trim(file_get_contents("$tmp/out3/failed_final.tsv")) === '', 'retry: a recovered job is not in failed_final.tsv');
file_put_contents("$tmp/jobs4.txt", "{$decks[0]} {$decks[1]} s001\n");
shell_exec("SWUBOT_TRACE=/dev/null $php --jobs-file=" . escapeshellarg("$tmp/jobs4.txt") . ' --jobs-dir=' . escapeshellarg($dir) . ' --out=' . escapeshellarg("$tmp/out4") . ' --workers=2 --memory-only --game-timeout=0.2 --retries=1 2>&1');
$t4 = @file_get_contents("$tmp/out4/games/$k3.tsv") ?: ''; $ff4 = @file_get_contents("$tmp/out4/failed_final.tsv") ?: '';
$check(str_contains($t4, '"failureSignal":"timeout"'), 'retry: a job that fails every attempt keeps its failure row');
$check(str_contains($ff4, $k3) && str_contains($ff4, 'timeout'), 'retry: a persistent failure is listed in failed_final.tsv with its signal');
$check(substr_count(@file_get_contents("$tmp/out4/retries.log") ?: '', 'failed') === 2, 'retry: --retries=1 means two attempts in all (two failed lines)');
foreach (['out3', 'out4'] as $o) { foreach (glob("$tmp/$o/*/*") ?: [] as $f) @unlink($f); foreach (glob("$tmp/$o/*") ?: [] as $f) { if (is_file($f)) @unlink($f); else @rmdir($f); } @rmdir("$tmp/$o"); }
@unlink("$tmp/jobs3.txt"); @unlink("$tmp/jobs4.txt");
// --slice=<i>/<W>: this process takes jobs whose 0-based index mod W == i (and, with --no-results-file, leaves results.tsv to the caller). W independent slice processes,
// each with --workers=1, each have a PRIVATE APCu segment and one live game at a time: the shared-cache failures of one forked parent (10 live games in one segment)
// cannot happen. Together the slices play every job exactly once.
$keysAll = array_map(fn($j) => implode('.', $j), $jobs);
foreach ([0, 1, 2] as $i) {
    shell_exec("SWUBOT_TRACE=/dev/null $php --jobs-file=" . escapeshellarg("$tmp/jobs.txt") . ' --jobs-dir=' . escapeshellarg($dir) . ' --out=' . escapeshellarg("$tmp/outs") . " --workers=1 --memory-only --slice=$i/3 --no-results-file 2>&1");
}
$got = array_map(fn($f) => basename($f, '.tsv'), glob("$tmp/outs/games/*.tsv") ?: []); sort($got); $want = $keysAll; sort($want);
$check($got === $want, 'three slices together play every job exactly once (' . count($got) . '/' . count($want) . ')');
$check(!is_file("$tmp/outs/results.tsv"), '--no-results-file: a slice leaves results.tsv to the caller');
$expect0 = [$keysAll[0], $keysAll[3]];   // indexes 0 and 3 of 6: slice 0/3
shell_exec("SWUBOT_TRACE=/dev/null $php --jobs-file=" . escapeshellarg("$tmp/jobs.txt") . ' --jobs-dir=' . escapeshellarg($dir) . ' --out=' . escapeshellarg("$tmp/outs0") . ' --workers=1 --memory-only --slice=0/3 --no-results-file 2>&1');
$got0 = array_map(fn($f) => basename($f, '.tsv'), glob("$tmp/outs0/games/*.tsv") ?: []); sort($got0); sort($expect0);
$check($got0 === $expect0, 'slice 0/3 takes exactly job indexes 0 and 3');
foreach (['outs', 'outs0'] as $o) { foreach (glob("$tmp/$o/*/*") ?: [] as $f) @unlink($f); foreach (glob("$tmp/$o/*") ?: [] as $f) { if (is_file($f)) @unlink($f); else @rmdir($f); } @rmdir("$tmp/$o"); }
// --variant=<v> --variant-seat=<N>: the variant profile ("heuristic-<style>@<v>") goes on seat N ONLY (the other seat plays the plain profile) — the paired A/B design:
// one treated seat against an untreated one. @valuenet with SWU_VALUE_MODEL=off (no model; unset or empty would load the shipped one) records the coverage key valuenet:off, so it shows which seat ran the variant.
file_put_contents("$tmp/jobs5.txt", "{$decks[0]} {$decks[1]} s001\n");
foreach ([1, 2] as $seatN) {
    shell_exec("SWUBOT_TRACE=/dev/null SWU_VALUE_MODEL=off $php --jobs-file=" . escapeshellarg("$tmp/jobs5.txt") . ' --jobs-dir=' . escapeshellarg($dir) . ' --out=' . escapeshellarg("$tmp/outv$seatN") . " --workers=1 --memory-only --variant=valuenet --variant-seat=$seatN 2>&1");
    $row5 = @file_get_contents("$tmp/outv$seatN/games/{$decks[0]}.{$decks[1]}.s001.tsv") ?: '';
    $metrics5 = json_decode(substr(explode("\t", $row5)[3] ?? 'SWUBOT_METRICS null', 15), true);
    $cov = $metrics5['coverage'] ?? [];
    $other = $seatN === 1 ? 2 : 1;
    $check(!empty($cov[$seatN]['valuenet:off']) && empty($cov[$other]['valuenet:off']), "--variant-seat=$seatN: only seat $seatN runs the variant");
}
foreach ([1, 2] as $seatN) { $o = "outv$seatN"; foreach (glob("$tmp/$o/*/*") ?: [] as $f) @unlink($f); foreach (glob("$tmp/$o/*") ?: [] as $f) { if (is_file($f)) @unlink($f); else @rmdir($f); } @rmdir("$tmp/$o"); }
@unlink("$tmp/jobs5.txt");
// --value-log-cards (with --value-log-rate): the position log is card-aware — header names the groups, rows are {"s","f","c"} (SwuValueFeatures.php SWUValueCards).
file_put_contents("$tmp/jobs6.txt", "{$decks[0]} {$decks[1]} s001\n");
shell_exec("SWUBOT_TRACE=/dev/null $php --jobs-file=" . escapeshellarg("$tmp/jobs6.txt") . ' --jobs-dir=' . escapeshellarg($dir) . ' --out=' . escapeshellarg("$tmp/outc") . ' --workers=1 --memory-only --value-log-rate=1 --value-log-cards 2>&1');
$lc = @file("$tmp/outc/pos/{$decks[0]}.{$decks[1]}.s001.jsonl", FILE_IGNORE_NEW_LINES) ?: [];
$hc = json_decode($lc[0] ?? 'null', true); $rc = json_decode($lc[1] ?? 'null', true); $lastc = json_decode($lc[count($lc) - 1] ?? 'null', true);
$check(!empty($hc['groups']) && is_array($rc) && isset($rc['s'], $rc['f'], $rc['c']) && count($rc['f']) === count($hc['names'] ?? []), 'card-aware log: a header with groups and rows {s, f, c}');
$check(isset($lastc['result']['winner']) && ($lastc['deckA'] ?? '') === $decks[0], 'card-aware log: the result record is still the last line');
foreach (glob("$tmp/outc/*/*") ?: [] as $f) @unlink($f); foreach (glob("$tmp/outc/*") ?: [] as $f) { if (is_file($f)) @unlink($f); else @rmdir($f); } @rmdir("$tmp/outc"); @unlink("$tmp/jobs6.txt");
foreach (glob("$tmp/out/*/*") ?: [] as $f) @unlink($f);
foreach (glob("$tmp/out/*") ?: [] as $f) @rmdir($f);
@rmdir("$tmp/out"); @unlink("$tmp/jobs.txt"); @rmdir($tmp);
echo $fails ? "\n$fails FAILED\n" : "\nALL PASS\n";
exit($fails ? 1 : 0);
