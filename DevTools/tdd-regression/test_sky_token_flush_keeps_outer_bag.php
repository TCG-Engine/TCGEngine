<?php
// FINAL REVIEW #2 — _SWUFlushEntryTriggersFrom (token creation / rescue, SKY Bolster) must flush ONLY the triggers it added when one of
// them is a Bolster. The trigger bag may already hold an OUTER batch (CollectWhenDefeatedTriggers bags When Defeated triggers, then its
// leave-play reactions create a token inline — TS26_13 Darth Sidious); sweeping those out here resolves them early and out of the
// active player's order. An Ambush-only slice keeps the historical flush-everything behaviour.
//   docker exec -w /var/www/html/TCGEngine -e XDEBUG_MODE=off otmtcge-swusim-web-server-1 php -d apc.enable_cli=1 DevTools/tdd-regression/test_sky_token_flush_keeps_outer_bag.php
require __DIR__ . '/../../SWUSim/DevTools/tests/fixtures/bot_test_bootstrap.php';

$build(function ($b) { $b->WithGroundUnitForPlayer(1, 'SOR_095'); });
global $gPendingTriggers;
$outer = ['player' => 2, 'triggerType' => 'WhenDefeated', 'cardID' => 'SOR_095', 'mzID' => 'myGroundArena-0', 'extraParams' => ''];
$mine  = ['player' => 1, 'triggerType' => 'Bolster',      'cardID' => 'SKY_212', 'mzID' => 'myGroundArena-0', 'extraParams' => '1|2'];

$gPendingTriggers = [$outer, $mine];
_SWUFlushEntryTriggersFrom(1, 1);
$check(count($gPendingTriggers) === 1 && $gPendingTriggers[0]['triggerType'] === 'WhenDefeated', 'a Bolster slice flushes ONLY itself — the outer batch stays in the bag');

$gPendingTriggers = [$outer, ['player' => 1, 'triggerType' => 'Ambush', 'cardID' => 'JTL_T02', 'mzID' => 'mySpaceArena-0', 'extraParams' => '3']];
_SWUFlushEntryTriggersFrom(1, 1);
$check($gPendingTriggers === [], 'an Ambush-only slice keeps the old behaviour (everything flushed)');

bot_test_finish();
