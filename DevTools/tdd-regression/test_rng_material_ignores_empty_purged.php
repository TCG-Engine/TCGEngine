<?php
// The deterministic-RNG hash material (Core/DeterministicRNG.php EngineSnapshotState) hashes every zone — an EMPTY zone
// included. Adding SWUSim's Purged zone (SKY, 2026-12-05) therefore moved EVERY game's shuffle stream, which would have
// broken the replay of every game recorded before the deploy and every literal-pinned undo test. An EMPTY Purged zone must
// not enter the material, so a game that never purges keeps its exact historical stream; a game that has purged does hash it.
//   docker exec -w /var/www/html/TCGEngine -e XDEBUG_MODE=off otmtcge-swusim-web-server-1 php -d apc.enable_cli=1 DevTools/tdd-regression/test_rng_material_ignores_empty_purged.php
require __DIR__ . '/../../SWUSim/DevTools/tests/fixtures/bot_test_bootstrap.php';
include_once './Core/DeterministicRNG.php';

$build(function ($b) {});
$names = fn() => array_keys(EngineSnapshotState()['zones']);
$purgedKeys = fn() => array_values(array_filter($names(), fn($n) => str_ends_with($n, 'Purged')));

$check($purgedKeys() === [], 'empty Purged zones are NOT in the RNG material (a never-purging game keeps its historical stream)');
$check(count(array_filter($names(), fn($n) => str_ends_with($n, 'Discard'))) > 0, 'control: the other zones (Discard) still are');

AddPurged(1, 'SOR_095', 1);
$check($purgedKeys() !== [], 'once a card is purged, that Purged zone IS in the material (the state differs, so the stream may)');
$check(count($purgedKeys()) === 1, 'only the seat that purged: ' . json_encode($purgedKeys()));

bot_test_finish();
