<?php
// Fork + --memory-only sweeps (DevTools/SWUSimBotSelfPlayTest.php): the CLI APCu cache is one shared-memory segment created BEFORE the fork, so every
// forked child shares it, and in memory-only mode it is the ONLY copy of a live game's state (no Gamestate.txt). Each game's record carries a
// 3600 s TTL, so finished games piled up until the 32 MB default filled, the cache expunged, and a LIVE game lost its state: 1-3 of 240 games failed
// ("stalled after 20 no-op steps", empty StallDiagnostic), found 2026-12-20. A finished game must release its own entries.
// The cache is shrunk to 6 MB so the leak shows within 100 games (1 GB hid it for 720).
//   docker exec -w /var/www/html/TCGEngine otmtcge-swusim-web-server-1 php -d apc.enable_cli=1 -d xdebug.mode=off SWUSim/DevTools/tests/fork_memory_apcu_release_test.php
chdir('/var/www/html/TCGEngine');
$fails = 0;
$check = function ($ok, $msg) use (&$fails) { echo ($ok ? 'PASS' : 'FAIL') . ": $msg\n"; if (!$ok) $fails++; };
$fx = '.superpowers/fixtures/perf-parity';
$deckA = 'SWUSim/BotFixtures/ash-meta-2026-09/ahsoka-tano_ash_yellow.txt';
$deckB = 'SWUSim/BotFixtures/ash-meta-2026-09/director-krennic_law_blue.txt';
$games = 100;
$cmd = 'php -d apc.enable_cli=1 -d apc.shm_size=6M -d xdebug.mode=off -d memory_limit=1G -d opcache.file_cache=/tmp/swusim-opcache '
  . 'DevTools/SWUSimBotSelfPlayTest.php --games=' . $games . ' --workers=10 --chooser=heuristic-hyperaggro --chooser2=heuristic-softcontrol '
  . '--deck=' . escapeshellarg($deckA) . ' --deck2=' . escapeshellarg($deckB) . ' --fork --memory-only 2>&1';
$out = shell_exec($cmd) ?? '';
preg_match('/\[SWEEP SUMMARY\] (\d+)\/(\d+) games passed/', $out, $m);
$check(isset($m[1]) && intval($m[1]) === $games && intval($m[2]) === $games, "6 MB APCu, fork + memory-only, $games games: every game passes (got " . ($m[1] ?? '?') . '/' . ($m[2] ?? '?') . ')');
preg_match('/\[SWEEP APCU\] used=([\d.]+) MB of ([\d.]+) MB/', $out, $a);
$check(isset($a[1]) && floatval($a[1]) < 1.5, 'finished games release their APCu entries: the cache holds < 1.5 MB after the sweep (got ' . ($a[1] ?? 'no [SWEEP APCU] line') . ' MB)');
echo $fails ? "\n$fails FAILED\n" : "\nALL PASS\n";
exit($fails ? 1 : 0);
