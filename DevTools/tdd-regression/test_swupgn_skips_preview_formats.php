<?php
// SWU-PGN is NOT written for games that can contain a preview-set card (owner, 2026-12-05): the SKY mechanics (Purged)
// have no SWU-PGN representation yet — the spec's zone list is closed — so those games record nothing until the spec
// owner settles it. Every other game records exactly as before.
//   docker exec -w /var/www/html/TCGEngine -e XDEBUG_MODE=off otmtcge-swusim-web-server-1 php -d apc.enable_cli=1 DevTools/tdd-regression/test_swupgn_skips_preview_formats.php
require __DIR__ . '/../../SWUSim/DevTools/tests/fixtures/bot_test_bootstrap.php';
require_once './SWUSim/Custom/SwuPgnWriter/_include.php';

$game = function (string $pool, array $p1Deck = []) use ($build) {
    $build(function ($b) use ($p1Deck) {
        foreach ($p1Deck as $c) $b->WithCardInDeckForPlayer(1, $c);
    });
    DecisionQueueController::StoreVariable('SWUCardPool', $pool);
};

$game('premier');
$check(SwuPgnRecShouldRecord() === true, 'baseline: a plain Premier PvP game records');
$game('open', ['SOR_095']);
$check(SwuPgnRecShouldRecord() === true, 'Open with no preview-set card records exactly as before');
$game('preview');
$check(SwuPgnRecShouldRecord() === false, 'a Premier Preview game records nothing');
$game('twinsuns-preview');
$check(SwuPgnRecShouldRecord() === false, 'a Twin Suns Preview game records nothing');
$game('eternal-preview');
$check(SwuPgnRecShouldRecord() === false, 'an Eternal Preview game records nothing');
$game('open', ['SKY_212']);
$check(SwuPgnRecShouldRecord() === false, 'an Open game whose deck holds a SKY card records nothing');
$game('premier', ['SKY_212']);
$check(SwuPgnRecShouldRecord() === false, 'any game whose deck holds a preview-set card records nothing');

bot_test_finish();
