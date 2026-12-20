<?php
// Lookahead tuning caps (Custom/BotLookahead.php): env SWU_BOT_LA_DEPTH_CAP / SWU_BOT_LA_BUDGET_PCT / SWU_BOT_LA_BRANCH_CAP (+ _P1 / _P2 per-seat overrides)
// make a cheaper lookahead for TRAINING / measurement runs. Unset, nothing changes (the shipped bot is byte-identical). SWUBotLookaheadEffective($seat,
// $depth,$budget) returns [depth, budget]; SWUBotLookaheadBranchCap($seat) the answers-per-prompt cap.
//   docker exec -w /var/www/html/TCGEngine otmtcge-swusim-web-server-1 php -d apc.enable_cli=1 -d xdebug.mode=off SWUSim/DevTools/tests/bot_lookahead_tuning_test.php
require __DIR__ . '/fixtures/bot_test_bootstrap.php';
include_once './SWUSim/BotHeuristic.php';
include_once './SWUSim/Custom/BotLookahead.php';

$envs = ['SWU_BOT_LA_DEPTH_CAP', 'SWU_BOT_LA_BUDGET_PCT', 'SWU_BOT_LA_BRANCH_CAP'];
$setEnv = function (array $kv) use ($envs) {
    foreach ($envs as $e) foreach (['', '_P1', '_P2'] as $sfx) putenv($e . $sfx);   // clear
    foreach ($kv as $k => $v) putenv("$k=$v");
    if (function_exists('SWUBotLookaheadTuningReset')) SWUBotLookaheadTuningReset();
};
$D = SWU_BOT_LOOKAHEAD_DEPTH; $B = SWU_BOT_LOOKAHEAD_BUDGET; $BR = SWU_BOT_LOOKAHEAD_BRANCH;

$setEnv([]);
$check(SWUBotLookaheadEffective(1, $D, $B) === [$D, $B] && SWUBotLookaheadEffective(2, 3, 12) === [3, 12], 'unset: depth and budget pass through untouched');
$check(SWUBotLookaheadBranchCap(1) === $BR, "unset: the branch cap is the constant ($BR)");

$setEnv(['SWU_BOT_LA_BUDGET_PCT' => '25']);
[$d, $b] = SWUBotLookaheadEffective(1, $D, $B);
$check($d === $D && $b === intdiv($B * 25, 100), "budget 25%: $B -> " . intdiv($B * 25, 100) . ", depth untouched (got $b, $d)");
$check(SWUBotLookaheadEffective(1, 3, 1)[1] === 1 && SWUBotLookaheadEffective(1, 3, 3)[1] === 1, 'budget scaling never drops below 1 (0 would switch the lookahead OFF, a different bot)');

$setEnv(['SWU_BOT_LA_DEPTH_CAP' => '1']);
$check(SWUBotLookaheadEffective(1, $D, $B)[0] === 1 && SWUBotLookaheadEffective(1, 0, $B)[0] === 0, 'depth cap 1: min(depth, 1); a depth of 0 stays 0');

$setEnv(['SWU_BOT_LA_BRANCH_CAP' => '3']);
$check(SWUBotLookaheadBranchCap(1) === 3, 'branch cap 3');
$setEnv(['SWU_BOT_LA_BRANCH_CAP' => '99']);
$check(SWUBotLookaheadBranchCap(1) === $BR, 'a branch cap above the constant never RAISES it');

$setEnv(['SWU_BOT_LA_BUDGET_PCT' => '50', 'SWU_BOT_LA_BUDGET_PCT_P2' => '10']);
$check(SWUBotLookaheadEffective(1, $D, $B)[1] === intdiv($B * 50, 100) && SWUBotLookaheadEffective(2, $D, $B)[1] === max(1, intdiv($B * 10, 100)), 'a per-seat _P2 value beats the global one for seat 2 only');
$setEnv(['SWU_BOT_LA_BUDGET_PCT_P1' => '40']);
$check(SWUBotLookaheadEffective(1, $D, $B)[1] === intdiv($B * 40, 100) && SWUBotLookaheadEffective(2, $D, $B)[1] === $B, 'a lone _P1 value leaves seat 2 at 100%');

foreach (['0', '-5', 'abc', '', '101', '1.5'] as $bad) {
    $setEnv(['SWU_BOT_LA_BUDGET_PCT' => $bad]);
    $check(SWUBotLookaheadEffective(1, $D, $B) === [$D, $B], "budget pct '$bad' is ignored (default kept)");
}
$setEnv([]);
bot_test_finish();
