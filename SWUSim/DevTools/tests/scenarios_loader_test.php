<?php
// Scenario files (SWUSim/Scenarios/*.json) — loader, validator, objective text.
// Spec: docs/superpowers/specs/2026-12-15-swusim-scenarios-design.md
//   docker exec -w /var/www/html/TCGEngine otmtcge-swusim-web-server-1 php -d xdebug.mode=off SWUSim/DevTools/tests/scenarios_loader_test.php
chdir(dirname(__DIR__, 3));
require_once './SWUSim/Custom/DeckImport.php';
require_once './SWUSim/Scenarios/Scenario.php';
$fails = 0;
$check = function ($ok, $msg) use (&$fails) { echo ($ok ? 'PASS' : 'FAIL') . ": $msg\n"; if (!$ok) $fails++; };

// ── The shipped scenario ────────────────────────────────────────────────────────────────────────────
$list = SWUScenarioList();
$check(isset($list['ep3-anakin-vs-dooku']), 'ep3-anakin-vs-dooku is listed');
$s = SWUScenarioLoad('ep3-anakin-vs-dooku');
$check(is_array($s), 'ep3-anakin-vs-dooku loads');
if (is_array($s)) {
    $h = SWUResolveDeckInput(json_encode($s['human']['deck']));
    $b = SWUResolveDeckInput(json_encode($s['bot']['deck']));
    $check(!empty($h['success']) && $h['leader'] === 'TWI_012' && $h['base'] === 'TWI_021' && empty($h['unresolved']), 'human deck resolves: Anakin TWI_012 / TWI_021');
    $check(!empty($b['success']) && $b['leader'] === 'TWI_005' && $b['base'] === 'TWI_021' && empty($b['unresolved']), 'bot deck resolves: Dooku TWI_005 / TWI_021');
    $check(SWUScenarioValidate($s) === [], 'shipped scenario validates clean: ' . implode('; ', SWUScenarioValidate($s)));
    $check(SWUScenarioObjectiveLines($s) === ["Defeat your opponent's base."], 'a plain scenario states only the normal win');
}
$check(SWUScenarioLoad('../x') === null, 'a path-shaped id loads nothing');
$check(SWUScenarioLoad('nope') === null, 'an unknown id loads nothing');

// ── Validator rejections (each mutates ONE thing in a valid scenario) ───────────────────────────────
$valid = $s;
$bad = function (callable $mut, string $needle) use ($valid, $check) {
    $x = $valid; $mut($x);
    $errs = SWUScenarioValidate($x);
    $check(count(array_filter($errs, fn($e) => stripos($e, $needle) !== false)) > 0, "rejected: $needle (" . implode('; ', $errs) . ')');
};
if (is_array($valid)) {
    $bad(function (&$x) { $x['setupScenario'] = [['step' => 'teleport']]; }, 'unknown step');
    $bad(function (&$x) { $x['botStyle'] = 'chaos'; }, 'botStyle');
    $bad(function (&$x) { unset($x['human']['deck']); }, 'human');
    $bad(function (&$x) { $x['setupScenario'] = [['step' => 'placeUnit', 'seat' => 1, 'card' => 'SOR_001', 'arena' => 'ground']]; }, 'not in');
    $bad(function (&$x) { $x['setupScenario'] = [['step' => 'placeUnit', 'seat' => 1, 'card' => 'ZZZ_999', 'arena' => 'ground']]; }, 'unknown card');
    $bad(function (&$x) { $x['firstPlayer'] = 3; }, 'firstPlayer');
    $bad(function (&$x) { $x['regroupScenario'] = [['step' => 'addToken', 'seat' => 1, 'token' => 'TWI_T01']]; }, 'count');
    $bad(function (&$x) { $x['winScenario'] = [['win' => 1, 'when' => ['teleports' => ['seat' => 1]]]]; }, 'condition');
    // placeUnit against a real card in the seat's deck (Anakin's side holds TWI_141 ground units); the card's printed arena must match
    $bad(function (&$x) { $x['setupScenario'] = [['step' => 'placeUnit', 'seat' => 1, 'card' => 'TWI_141', 'arena' => 'space']]; }, 'arena');
    // lethal starting base damage would end the game before it begins
    $bad(function (&$x) { $x['setupScenario'] = [['step' => 'damageBase', 'seat' => 2, 'amount' => 30]]; }, 'lethal');
    // a UNIQUE unit may be placed once (uniqueness would defeat the copy at game start)
    $bad(function (&$x) { $x['setupScenario'] = [['step' => 'placeUnit', 'seat' => 1, 'card' => 'TWI_165', 'arena' => 'ground'], ['step' => 'placeUnit', 'seat' => 1, 'card' => 'TWI_165', 'arena' => 'ground']]; }, 'twice');
    // a valid placement is accepted
    $x = $valid; $x['setupScenario'] = [['step' => 'placeUnit', 'seat' => 1, 'card' => 'TWI_141', 'arena' => 'ground', 'damage' => 1]];
    $check(SWUScenarioValidate($x) === [], 'a valid placeUnit validates: ' . implode('; ', SWUScenarioValidate($x)));
}

// ── Objective lines for a rule-bending scenario ─────────────────────────────────────────────────────
if (is_array($valid)) {
    $x = $valid;
    $x['regroupScenario'] = [['step' => 'addToken', 'seat' => 1, 'token' => 'TWI_T02', 'count' => 1]];
    $x['winScenario'] = [['win' => 1, 'when' => ['baseDamageAtLeast' => ['seat' => 2, 'overHp' => 10]], 'suppressBaseDefeat' => [2]]];
    $lines = SWUScenarioObjectiveLines($x);
    $check(count($lines) >= 2, 'rule-bending scenario lists more than the normal win: ' . json_encode($lines));
    $check(count(array_filter($lines, fn($l) => strpos($l, '10') !== false)) > 0, 'the -10 condition is stated');
}

// ── the engine asks for the current scenario on HOT paths (every base-lethal check, every action) ─────────────────────────────────
// Loading + validating resolves both decks, so it must happen ONCE per request, not once per call.
SWUScenarioLoad('ep3-anakin-vs-dooku');   // warm
$t = microtime(true);
for ($i = 0; $i < 300; $i++) SWUScenarioLoad('ep3-anakin-vs-dooku');
$ms = (microtime(true) - $t) * 1000;
$check($ms < 100, sprintf('300 repeated loads of the same scenario take %.1f ms (< 100 ms: cached)', $ms));
$a = SWUScenarioLoad('ep3-anakin-vs-dooku');
$check($a === SWUScenarioLoad('ep3-anakin-vs-dooku') && $a['id'] === 'ep3-anakin-vs-dooku', 'the cached scenario is the same data');

echo $fails === 0 ? "\nALL PASS\n" : "\n$fails FAILED\n";
exit($fails === 0 ? 0 : 1);
