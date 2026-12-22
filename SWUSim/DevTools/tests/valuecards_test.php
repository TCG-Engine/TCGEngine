<?php
// Card-aware value features (2026-12-21): SWUValueCards($seat, $hand) lists WHICH cards are in play, from $seat's view — my units, their units, upgrades on each, my hand,
// and each side's leader + base. The aggregate features (power/HP sums, counts) cannot tell a removal spell from a vanilla body; these lists can. Same hidden-information
// rule as SWUValueFeatures: my hand comes from the $hand argument (the hand BEFORE the move, minus the card played), the opponent's hand is never listed.
// SWU_VALUE_LOG_CARDS=1 switches the position logger to rows {"s":seat,"f":[features],"c":{group:[ids]}} with a header naming the groups; unset, rows are unchanged.
//   docker exec -w /var/www/html/TCGEngine otmtcge-swusim-web-server-1 php -d apc.enable_cli=1 -d xdebug.mode=off SWUSim/DevTools/tests/valuecards_test.php
require __DIR__ . '/fixtures/bot_test_bootstrap.php';
include_once './SWUSim/BotHeuristic.php';
global $playerID; $playerID = 1;

$build(function ($b) {
    $b->WithGroundUnitForPlayer(1, 'SOR_095');
    $b->WithSpaceUnitForPlayer(1, 'SOR_095');
    $b->WithGroundUnitForPlayer(2, 'SOR_103');
    $b->WithCardInHandForPlayer(1, 'SOR_095');
    $b->WithCardInHandForPlayer(1, 'SOR_103');
    $b->WithCardInHandForPlayer(2, 'SOR_104');   // the opponent's hand: must never be listed
});
$hand = SWUValueHandSnapshot(1);
$c = SWUValueCards(1, $hand);
$check(array_keys($c) === SWU_VALUE_CARD_GROUPS, 'the result has exactly the declared groups, in order: ' . implode(',', array_keys($c)));
$check($c['mb'] === ['SOR_095', 'SOR_095'], 'my units: both of mine, sorted: ' . json_encode($c['mb']));
$check($c['tb'] === ['SOR_103'], 'their units: ' . json_encode($c['tb']));
$check($c['mh'] === ['SOR_095', 'SOR_103'], 'my hand comes from the hand argument: ' . json_encode($c['mh']));
$check(!in_array('SOR_104', array_merge(...array_values($c)), true), "the opponent's hand card is never listed");
$check(in_array(strval(GetLeader(1)[0]->CardID), $c['mlb'], true) && in_array(strval(GetBase(1)[0]->CardID), $c['mlb'], true), 'my leader and base are listed together: ' . json_encode($c['mlb']));
$check(in_array(strval(GetLeader(2)[0]->CardID), $c['tlb'], true) && in_array(strval(GetBase(2)[0]->CardID), $c['tlb'], true), "their leader and base are listed together: " . json_encode($c['tlb']));
$c2 = SWUValueCards(1, array_slice($hand, 1));
$check($c2['mh'] === ['SOR_103'], 'a hand that excludes the card just played lists the rest only (the hand guard): ' . json_encode($c2['mh']));
$cOpp = SWUValueCards(2, SWUValueHandSnapshot(2));
$check($cOpp['mb'] === ['SOR_103'] && $cOpp['tb'] === ['SOR_095', 'SOR_095'] && $cOpp['mh'] === ['SOR_104'], 'from seat 2 the views swap: ' . json_encode([$cOpp['mb'], $cOpp['tb'], $cOpp['mh']]));

// Upgrades on units.
$build(function ($b) { $b->WithGroundUnitForPlayer(1, 'SOR_095'); $b->WithUpgradesOnGroundUnitForPlayer(1, 0, [GameStateBuilder::Upgrade('SOR_T02', 1)]); $b->WithGroundUnitForPlayer(2, 'SOR_103'); });
$cu = SWUValueCards(1, SWUValueHandSnapshot(1));
$check($cu['mu'] === ['SOR_T02'] && $cu['tu'] === [], 'upgrades on my units are listed under mu, none under tu: ' . json_encode([$cu['mu'], $cu['tu']]));

// The logger.
$path = sys_get_temp_dir() . '/valuecards_log_' . getmypid() . '.jsonl'; @unlink($path);
putenv("SWU_VALUE_LOG=$path"); putenv('SWU_VALUE_LOG_RATE=1'); putenv('SWU_VALUE_LOG_CARDS=1');
$GLOBALS['SWUValueLogN'] = 0; $GLOBALS['SWUValueLogStyles'] = [1 => 'midrange', 2 => 'midrange'];
SWUValueLogPosition(['kind' => 'free-play', 'seat' => 1, 'style' => 'midrange']);
$lines = is_file($path) ? file($path, FILE_IGNORE_NEW_LINES) : [];
$head = json_decode($lines[0] ?? 'null', true); $r1 = json_decode($lines[1] ?? 'null', true); $r2 = json_decode($lines[2] ?? 'null', true);
$check(count($lines) === 3 && ($head['h'] ?? 0) === 1 && ($head['groups'] ?? null) === SWU_VALUE_CARD_GROUPS && !empty($head['featureVersion']), 'cards logging: a header naming the groups, then one row per seat (' . count($lines) . ' lines)');
$check(($r1['s'] ?? 0) === 1 && ($r2['s'] ?? 0) === 2 && count($r1['f'] ?? []) === count($head['names'] ?? []) && array_keys($r1['c'] ?? []) === SWU_VALUE_CARD_GROUPS, 'a row is {s, f: one value per feature name, c: every group}');
$check(($r1['c']['mb'] ?? null) === ['SOR_095'] && ($r2['c']['tb'] ?? null) === ['SOR_095'], "each row carries its own seat's view: " . json_encode([$r1['c']['mb'] ?? null, $r2['c']['tb'] ?? null]));
@unlink($path);
putenv('SWU_VALUE_LOG_CARDS'); $GLOBALS['SWUValueLogN'] = 0;
SWUValueLogPosition(['kind' => 'free-play', 'seat' => 1, 'style' => 'midrange']);
$old = is_file($path) ? file($path, FILE_IGNORE_NEW_LINES) : [];
$row = json_decode($old[1] ?? 'null', true);
$check(count($old) === 3 && is_array($row) && array_is_list($row) && $row[0] === 1, 'without SWU_VALUE_LOG_CARDS the rows keep the old [seat, features…] format');
@unlink($path); putenv('SWU_VALUE_LOG'); putenv('SWU_VALUE_LOG_RATE');
bot_test_finish();
