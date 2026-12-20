<?php
// Bot per-decision memo (SWUBotMemo, Custom/BotEvaluator.php): the VERIFY mode and the cheap-hit fast path.
// Verify mode (env SWU_BOT_MEMO_VERIFY=1 -> $GLOBALS['SWUBotMemoVerify']) recomputes every cache HIT and throws "memo stale: <key>" when the
// cached value differs, so a perf change to the memo can be proven value-for-value against fresh reads. Off, the memo behaves as before.
//   docker exec -w /var/www/html/TCGEngine otmtcge-swusim-web-server-1 php -d apc.enable_cli=1 -d xdebug.mode=off SWUSim/DevTools/tests/bot_memo_verify_test.php
require __DIR__ . '/fixtures/bot_test_bootstrap.php';
include_once './SWUSim/BotHeuristic.php';

$stale = function (callable $fn): string { try { $fn(); return ''; } catch (RuntimeException $e) { return $e->getMessage(); } };
$reset = function () { $GLOBALS['SWUBotMemoDepth'] = 0; $GLOBALS['SWUBotMemoSuspended'] = 0; $GLOBALS['SWUBotMemo'] = []; };

// (a) verify ON: unchanged underlying value -> a hit returns the cached value and does not throw.
$reset(); $GLOBALS['SWUBotMemoVerify'] = true;
SWUBotMemoBegin();
$v = 1;
$first = SWUBotMemo('t', fn() => $v);
$check($first === 1 && SWUBotMemo('t', fn() => $v) === 1, 'verify on: an unchanged value hits cleanly');
// (b) verify ON: the value changed behind the memo's back -> the next hit must be reported stale.
$v = 2;
$msg = $stale(fn() => SWUBotMemo('t', fn() => $v));
$check(str_starts_with($msg, 'memo stale: t'), "verify on: a stale hit throws 'memo stale: t' (got '$msg')");
SWUBotMemoEnd();
// (c) verify OFF: the same staleness is silent (so the throw above is the mode's doing, not the memo's).
$reset(); $GLOBALS['SWUBotMemoVerify'] = false;
SWUBotMemoBegin(); $v = 1; SWUBotMemo('t', fn() => $v); $v = 2;
$check($stale(fn() => SWUBotMemo('t', fn() => $v)) === '' && SWUBotMemo('t', fn() => $v) === 1, 'verify off: a stale hit is served silently (legacy behaviour)');
SWUBotMemoEnd();
// (d) depth balance and wipe.
$check(intval($GLOBALS['SWUBotMemoDepth']) === 0 && $GLOBALS['SWUBotMemo'] === [], 'End leaves depth 0 and an empty memo');
// ── Fast path (Approach A): $GLOBALS['SWUBotMemoFast'] = memo active AND not suspended AND verify off; kept in sync by Begin/End/Suspend/Resume ──
$reset(); $GLOBALS['SWUBotMemoVerify'] = false; $GLOBALS['SWUBotMemoFast'] = false;
$fast = fn() => !empty($GLOBALS['SWUBotMemoFast']);
$check(!$fast(), 'fast: off before any decision');
SWUBotMemoBegin();   $check($fast(), 'fast: on inside a decision');
SWUBotMemoSuspend(); $check(!$fast(), 'fast: off while the lookahead has the memo suspended');
SWUBotMemoResume();  $check($fast(), 'fast: on again after Resume');
$GLOBALS['SWUBotMemoVerify'] = true; SWUBotMemoReset(); SWUBotMemoEnd(); SWUBotMemoBegin();
$check(!$fast(), 'fast: off when verify is on (verify needs the legacy path)');
SWUBotMemoEnd(); $check(!$fast(), 'fast: off after End');

// Cheap-hit sites share the legacy key space and keep outside-a-decision behaviour: a real board, a real global effect.
$reset(); $GLOBALS['SWUBotMemoVerify'] = false;
$build(function ($b) {});
AddGlobalEffects(1, 'ZZ_MEMO_T');
$check(GlobalEffectCount(1, 'ZZ_MEMO_T') === 1, 'GlobalEffectCount outside a decision reads fresh (1)');
SWUBotMemoBegin();
$check(GlobalEffectCount(1, 'ZZ_MEMO_T') === 1, 'GlobalEffectCount in a decision: 1');
AddGlobalEffects(1, 'ZZ_MEMO_T');
$check(GlobalEffectCount(1, 'ZZ_MEMO_T') === 1, 'in a decision the fixed board is cached (still 1 after a second effect is added behind it)');
SWUBotMemoSuspend();
$check(GlobalEffectCount(1, 'ZZ_MEMO_T') === 2, 'suspended (a lookahead action running) reads fresh (2)');
SWUBotMemoResume();
SWUBotMemoReset();
$check(GlobalEffectCount(1, 'ZZ_MEMO_T') === 2, 'after a wipe the new board is read (2)');
$GLOBALS['SWUBotMemo']['gec|1|ZZ_MEMO_T'] = 7;   // a legacy-path entry under the SAME key must be what the fast site returns
$check(GlobalEffectCount(1, 'ZZ_MEMO_T') === 7, 'fast site and legacy path share one key space (gec|player|effect)');
SWUBotMemoEnd();
$check(GlobalEffectCount(1, 'ZZ_MEMO_T') === 2, 'after End: fresh again (2)');
// Verify on must reach the legacy check even at a fast site: a poisoned entry is reported, not served.
$GLOBALS['SWUBotMemoVerify'] = true; SWUBotMemoBegin();
$GLOBALS['SWUBotMemo']['gec|1|ZZ_MEMO_T'] = 99;
$msg = $stale(fn() => GlobalEffectCount(1, 'ZZ_MEMO_T'));
$check(str_starts_with($msg, 'memo stale: gec|1|ZZ_MEMO_T'), "verify on at a fast site: a poisoned entry throws (got '$msg')");
SWUBotMemoEnd(); $GLOBALS['SWUBotMemoVerify'] = null;
// ── Per-unit / per-decision reads memoized at cheap-hit sites (B2): stat identities, leader-unit flag, team flag, opponents ──
// Each site: fresh outside a decision; in a decision it reads $GLOBALS['SWUBotMemo'][key] (a planted entry proves the key); suspended and
// wiped it reads fresh; verify on reports a poisoned entry. Keys are the contract the verify mode and the fast path share.
$reset(); $GLOBALS['SWUBotMemoVerify'] = false;
$build(function ($b) { $b->WithGroundUnitForPlayer(1, 'SOR_095'); });
$u = GetGroundArena(1)[0]; $uid = intval($u->UniqueID); $cid = strval($u->CardID); $loc = strval($u->Location ?? '');
$check($uid > 0, "memo sites: the fixture unit has a UniqueID ($uid)");
$sites = [
  'sid'  => ["sid|$uid|$cid",        fn() => _SWUStatIdentities($u),   ['ZZ_POISON']],
  'ldr'  => ["ldr|$uid|$cid|$loc",   fn() => IsLeaderUnit($u),         null],
  'team' => ['team',                 fn() => SWUIsTeamGame(),          null],
  'opp'  => ['opp|1',                fn() => OpponentsOf(1),           [9]],
];
foreach ($sites as $name => [$key, $call, $poison]) {
    $fresh = $call();
    $poison ??= !$fresh;   // a bool site: the opposite answer
    SWUBotMemoBegin();
    $same = $call();
    $check($same === $fresh && array_key_exists($key, $GLOBALS['SWUBotMemo']), "$name: in a decision the value equals the fresh read and is stored under '$key'");
    $GLOBALS['SWUBotMemo'][$key] = $poison;
    $check($call() === $poison, "$name: a planted entry under '$key' is what a decision read returns (the site reads the memo)");
    SWUBotMemoSuspend();
    $check($call() === $fresh, "$name: suspended -> fresh");
    SWUBotMemoResume(); SWUBotMemoReset();
    $check($call() === $fresh, "$name: after a wipe -> fresh");
    SWUBotMemoEnd();
    $check($call() === $fresh, "$name: outside a decision -> fresh");
    $GLOBALS['SWUBotMemoVerify'] = true; SWUBotMemoBegin();
    $GLOBALS['SWUBotMemo'][$key] = $poison;
    $msg = $stale($call);
    $check(str_starts_with($msg, "memo stale: $key"), "$name: verify on reports a poisoned entry (got '$msg')");
    SWUBotMemoEnd(); $GLOBALS['SWUBotMemoVerify'] = false;
}
$GLOBALS['SWUBotMemoVerify'] = null;
bot_test_finish();
