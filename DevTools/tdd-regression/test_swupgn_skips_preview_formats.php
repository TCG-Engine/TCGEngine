<?php
// SWU-PGN is NOT written for games that can contain a preview-set card (owner, 2026-12-05): the SKY mechanics (Purged)
// have no SWU-PGN representation yet — the spec's zone list is closed — so those games record nothing until the spec
// owner settles it. Every other game records exactly as before.
//   docker exec -w /var/www/html/TCGEngine -e XDEBUG_MODE=off otmtcge-swusim-web-server-1 php -d apc.enable_cli=1 DevTools/tdd-regression/test_swupgn_skips_preview_formats.php
require __DIR__ . '/../../SWUSim/DevTools/tests/fixtures/bot_test_bootstrap.php';
require_once './SWUSim/Custom/SwuPgnWriter/_include.php';

$game = function (string $pool, array $p1Deck = [], array $p2Deck = [], string $mode = '') use ($build) {
    $build(function ($b) use ($p1Deck, $p2Deck) {
        foreach ($p1Deck as $c) $b->WithCardInDeckForPlayer(1, $c);
        foreach ($p2Deck as $c) $b->WithCardInDeckForPlayer(2, $c);
    });
    DecisionQueueController::StoreVariable('SWUCardPool', $pool);
    if ($mode !== '') AddGlobalEffects(1, 'SWU_MODE_' . strtoupper($mode));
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

// Arenabot (botpractice) records like PvP — except where a deck can hold a preview-set card (either seat's).
$game('premier', [], [], 'botpractice');
$check(SwuPgnRecShouldRecord() === true, 'an Arenabot Premier game records');
$game('open', ['SOR_095'], ['SOR_095'], 'botpractice');
$check(SwuPgnRecShouldRecord() === true, 'an Arenabot Open game with no preview-set card records');
$game('premier', [], [], 'botpractice'); SetSWUBotPlayers([1, 2]);
$check(SwuPgnRecShouldRecord() === false, 'bot vs bot (self-play, both seats bots) records nothing by default');
$game('premier', [], [], 'botpractice'); SetSWUBotPlayers([2]);
$check(SwuPgnRecShouldRecord() === true, 'one bot seat and one human records');
$game('premier', ['SKY_212'], [], 'botpractice');
$check(SwuPgnRecShouldRecord() === false, 'an Arenabot game whose human deck holds a SKY card records nothing');
$game('open', [], ['SKY_212'], 'botpractice');
$check(SwuPgnRecShouldRecord() === false, 'an Arenabot game whose bot deck holds a SKY card records nothing');
$game('preview', [], [], 'botpractice');
$check(SwuPgnRecShouldRecord() === false, 'an Arenabot Premier Preview game records nothing');
$game('open', [], [], 'goldfish');
$check(SwuPgnRecShouldRecord() === false, 'goldfish still records nothing');
$game('open', [], [], 'hotseat');
$check(SwuPgnRecShouldRecord() === false, 'hotseat still records nothing');

bot_test_finish();
