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
preg_match('/\[SWEEP APCU\] used=([\d.]+) MB of ([\d.]+) MB entries=(\d+)/', $out, $a);
// ENTRIES, not megabytes: a leak of 2 keys a game is ~1 KB, invisible in MB at 100 games but fatal at 28,000 (2026-12-20: a 100k-game pilot lost 29% of its games
// to it). After the sweep only shared, non-game entries (the active-games index) may remain.
$check(isset($a[3]) && intval($a[3]) <= 5, 'finished games leave no APCu entries behind: <= 5 entries after the sweep (got ' . ($a[3] ?? 'no [SWEEP APCU] line') . ')');
// Fragmentation is what decides whether a big store fits, so the report carries it: the largest free block and the number of free blocks.
preg_match('/\[SWEEP APCU\] .*largest_free=([\d.]+) MB free_blocks=(\d+)/', $out, $fb);
$check(isset($fb[1]) && floatval($fb[1]) > 4 && intval($fb[2]) >= 1, 'the APCu report carries the largest free block and the free-block count (got ' . ($fb[1] ?? 'none') . ' MB, ' . ($fb[2] ?? 'none') . ' blocks)');
echo $fails ? "\n$fails FAILED\n" : "\nALL PASS\n";
exit($fails ? 1 : 0);
