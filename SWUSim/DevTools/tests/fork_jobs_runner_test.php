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
foreach (glob("$tmp/out/*/*") ?: [] as $f) @unlink($f);
foreach (glob("$tmp/out/*") ?: [] as $f) @rmdir($f);
@rmdir("$tmp/out"); @unlink("$tmp/jobs.txt"); @rmdir($tmp);
echo $fails ? "\n$fails FAILED\n" : "\nALL PASS\n";
exit($fails ? 1 : 0);
