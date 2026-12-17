<?php
// Scenario → Arenabot join plumbing, the pure parts: refusal rules, server-side deck injection, rematch round-trip.
// Spec: docs/superpowers/specs/2026-12-15-swusim-scenarios-design.md
//   docker exec -w /var/www/html/TCGEngine otmtcge-swusim-web-server-1 php -d xdebug.mode=off SWUSim/DevTools/tests/scenarios_joinqueue_test.php
chdir(dirname(__DIR__, 3));
require_once './SWUSim/Custom/DeckImport.php';
require_once './SWUSim/Scenarios/Scenario.php';
require_once './SWUSim/BotDataRematch.php';
$fails = 0;
$check = function ($ok, $msg) use (&$fails) { echo ($ok ? 'PASS' : 'FAIL') . ": $msg\n"; if (!$ok) $fails++; };

$id = 'ep3-anakin-vs-dooku';
// ── refusal: a scenario only ever rides the Arenabot format ─────────────────────────────────────────
$check(SWUScenarioJoinRefusal('', 'premier') === null, 'no scenarioId → nothing to refuse (every other format unchanged)');
$check(SWUScenarioJoinRefusal($id, 'botpractice') === null, 'a known scenario on botpractice is accepted');
$check(SWUScenarioJoinRefusal($id, 'premier') !== null, 'a scenario on any other format is refused');
$check(SWUScenarioJoinRefusal('nope', 'botpractice') !== null, 'an unknown scenario id is refused, never ignored');
$check(SWUScenarioJoinRefusal('../etc', 'botpractice') !== null, 'a path-shaped id is refused');

// ── inputs: the SERVER supplies the decks, the bot style and the pool ───────────────────────────────
$in = SWUScenarioJoinInputs($id);
$check(is_array($in), 'inputs exist for a known scenario');
$check(SWUScenarioJoinInputs('nope') === null, 'no inputs for an unknown scenario');
if (is_array($in)) {
    $h = SWUResolveDeckInput($in['deckLink']);
    $b = SWUResolveDeckInput($in['deckLink2']);
    $check(!empty($h['success']) && $h['leader'] === 'TWI_012', 'deckLink is the human side (Anakin)');
    $check(!empty($b['success']) && $b['leader'] === 'TWI_005', 'deckLink2 is the bot side (Dooku)');
    $check($in['botStyle'] === 'midrange', "botStyle comes from the scenario");
    $check($in['firstPlayer'] === 'random', 'firstPlayer defaults to random');
}

// ── two leaders on one seat ride through unchanged (the 2v1 case) ───────────────────────────────────
$s = SWUScenarioLoad($id);
$two = $s;
$two['human']['deck']['secondleader'] = ['id' => 'SOR_010', 'count' => 1];
$check(SWUScenarioValidate($two) === [], 'a scenario whose human seat has a secondleader validates');
$r = SWUResolveDeckInput(json_encode($two['human']['deck']));
$check(is_array($r['leader']) && $r['leader'] === ['TWI_012', 'SOR_010'], 'and resolves to two leaders on that seat');

// ── rematch carries the scenario id ─────────────────────────────────────────────────────────────────
$tmp = sys_get_temp_dir() . '/scen_rematch_' . getmypid();
@mkdir($tmp);
SWUBotDataWriteRematch($tmp, ['deckLink' => "scenario:$id", 'deckLink2' => "scenario:$id", 'botStyle' => 'midrange', 'cardPool' => 'open', 'scenarioId' => $id]);
$rm = SWUBotDataReadRematch($tmp);
$check(is_array($rm) && ($rm['scenarioId'] ?? null) === $id, 'Rematch.json round-trips scenarioId');
SWUBotDataWriteRematch($tmp, ['deckLink' => 'a', 'deckLink2' => 'b']);
$rm2 = SWUBotDataReadRematch($tmp);
$check(is_array($rm2) && ($rm2['scenarioId'] ?? null) === '', 'an ordinary Arenabot rematch reads back an empty scenarioId');
@unlink("$tmp/Rematch.json"); @rmdir($tmp);

echo $fails === 0 ? "\nALL PASS\n" : "\n$fails FAILED\n";
exit($fails === 0 ? 0 : 1);
