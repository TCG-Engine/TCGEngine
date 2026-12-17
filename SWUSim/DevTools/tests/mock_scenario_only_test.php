<?php
// MOB1 (Mobyus1's custom cards) is SCENARIO-ONLY: no format pool, no user-supplied deck, no SWUDeck. Spec:
// docs/superpowers/specs/2026-12-17-swusim-mock-builder-image-reader-design.md (MOB1 containment). Plan Task 1.
//   docker exec -w /var/www/html/TCGEngine otmtcge-swusim-web-server-1 php -d xdebug.mode=off SWUSim/DevTools/tests/mock_scenario_only_test.php
chdir(dirname(__DIR__, 3));
require_once './SWUSim/Custom/DeckImport.php';   // formats + validation + dictionary
require_once './AppCore/SWU/ScenarioOnlySets.php';
require_once './AppCore/SWU/MockCardMerge.php';
$fails = 0;
$check = function ($ok, $msg) use (&$fails) { echo ($ok ? 'PASS' : 'FAIL') . ": $msg\n"; if (!$ok) $fails++; };

// ── helpers ─────────────────────────────────────────────────────────────────────────────────────────
$check(SWUScenarioOnlySets() === ['MOB1'], 'the scenario-only set list is exactly MOB1');
$check(SWUIsScenarioOnlyCard('MOB1_001') === true, 'MOB1_001 is scenario-only');
$check(SWUIsScenarioOnlyCard('SOR_095') === false && SWUIsScenarioOnlyCard('MOB10_001') === false && SWUIsScenarioOnlyCard('XMOB1_001') === false, 'ordinary and look-alike ids are not');
$check(SWUScenarioOnlyCards(['SOR_095', 'MOB1_002', 'MOB1_001']) === ['MOB1_002', 'MOB1_001'], 'SWUScenarioOnlyCards returns the offenders, in order');
$check(SWUScenarioOnlyTrust() === false, 'trust is off by default');

// ── every user-supplied deck is refused — INCLUDING the unrestricted formats, which short-circuit SWUCheckFormat ──
$errsHas = fn($errs) => count(array_filter($errs, fn($e) => stripos($e, 'only available in Scenarios') !== false)) > 0;
foreach (['open', 'botpractice', 'premier', 'eternal', 'goldfish', 'hotseat'] as $fmt) {
    $leaderErrs = SWUCheckFormat($fmt, 'MOB1_001', 'SOR_024', ['SOR_095'], []);
    $check($errsHas($leaderErrs), "$fmt: a MOB1 leader is refused");
    $check($errsHas(SWUCheckFormat($fmt, 'SOR_010', 'MOB1_002', ['SOR_095'], [])), "$fmt: a MOB1 base is refused");
    $check($errsHas(SWUCheckFormat($fmt, 'SOR_010', 'SOR_024', ['SOR_095', 'MOB1_003'], [])), "$fmt: a MOB1 main-deck card is refused");
    $check($errsHas(SWUCheckFormat($fmt, 'SOR_010', 'SOR_024', ['SOR_095'], ['MOB1_004'])), "$fmt: a MOB1 sideboard card is refused");
}
$check(!$errsHas(SWUCheckFormat('open', 'SOR_010', 'SOR_024', ['SOR_095'], [])), 'control: an ordinary Open deck has no such error');
SWUScenarioOnlyTrust(true);
$check($SWUtrusted = !$errsHas(SWUCheckFormat('open', 'MOB1_001', 'SOR_024', ['MOB1_003'], ['MOB1_004'])), 'with trust on (scenario game), MOB1 passes');
SWUScenarioOnlyTrust(false);
$check($errsHas(SWUCheckFormat('open', 'MOB1_001', 'SOR_024', [], [])), 'trust switched off again → refused again');

// ── the QUEUE validator (JoinQueue's gate for pasted decks) refuses it too — it does not go through SWUCheckFormat ────────────────
$json = fn($main) => json_encode(['leader' => ['id' => 'SOR_010', 'count' => 1], 'base' => ['id' => 'SOR_024', 'count' => 1],
    'deck' => array_map(fn($id) => ['id' => $id, 'count' => 1], $main), 'sideboard' => []]);
foreach (['open', 'botpractice', 'premier', 'goldfish', 'hotseat'] as $fmt) {
    $r = SWUValidateDeckForQueue($json(['SOR_095', 'MOB1_001']), '', $fmt);
    $check(empty($r['success']) && stripos((string)($r['message'] ?? ''), 'only available in Scenarios') !== false, "queue validator ($fmt): a pasted deck with a MOB1 card is refused: " . json_encode($r['message'] ?? ''));
}
$r = SWUValidateDeckForQueue($json(['SOR_095']), '', 'open');
$check(!empty($r['success']), 'control: an ordinary pasted Open deck passes the queue validator');
SWUScenarioOnlyTrust(true);
$r = SWUValidateDeckForQueue($json(['MOB1_001']), '', 'open');
$check(!empty($r['success']), 'with trust on (scenario game) the queue validator accepts MOB1: ' . json_encode($r['message'] ?? ''));
SWUScenarioOnlyTrust(false);

// ── the wildcard pools never list it ─────────────────────────────────────────────────────────────────
foreach (['open', 'botpractice', 'goldfish', 'hotseat'] as $fmt) {
    $check(!in_array('MOB1', SWUFormatLegalSets($fmt), true), "SWUFormatLegalSets('$fmt') has no MOB1");
}
$check(!array_key_exists('MOB1', require './AppCore/SWU/AllSets.php'), 'AllSets.php has no MOB1');
$check(!in_array('MOB1', (array)require './AppCore/SWU/PreviewSets.php', true), 'PreviewSets.php has no MOB1 (MOB1 never releases)');

// ── the SWUDeck merge skips it; the SWUSim merge keeps it ────────────────────────────────────────────
$tmp = sys_get_temp_dir() . '/mockscen_' . getmypid() . '.php';
file_put_contents($tmp, "<?php return array('MOB1_001' => array('title' => 'Test Custom', 'type' => 'Unit', 'set' => 'MOB1'), 'SKY_900' => array('title' => 'Test Preview', 'type' => 'Unit', 'set' => 'SKY'));");
$a = []; $r = SWUMergeMockCards($a, true, $tmp, false, true);
$check($r['added'] === ['SKY_900'], 'SWUDeck merge (skipScenarioOnly) adds only the preview card: ' . json_encode($r['added']));
$b = []; $r2 = SWUMergeMockCards($b, true, $tmp, false, false);
$check($r2['added'] === ['MOB1_001', 'SKY_900'], 'SWUSim merge adds both: ' . json_encode($r2['added']));
@unlink($tmp);
// Wiring that a unit test cannot reach is pinned by a source check (weak by nature — the live proof is Plan Task 11's end-to-end card):
$gen = (string)file_get_contents('./zzCardCodeGenerator.php');
$check(strpos($gen, '$rootName == "SWUDeck")') !== false && strpos($gen, 'SWUMergeMockCards($cardArray, true') !== false, 'the generator passes the SWUDeck skip flag to SWUMergeMockCards');
$check(preg_match('/\$rootName == "SWUDeck" && SWUIsScenarioOnlyCard\(\(string\)\$mockID\)\) continue;/', $gen) === 1, 'the generator keeps scenario-only ids out of SWUDeck\'s MockCardImageIDs map (found by a LIVE regeneration — the id leaked into the generated JS)');
$jq = (string)file_get_contents('./APIs/Lobbies/JoinQueue.php');
$check(substr_count($jq, 'SWUScenarioOnlyTrust(true)') === 1, 'JoinQueue turns trust on in exactly one place (the scenario branch)');
$cb = (string)file_get_contents('./SharedUI/Sites/SWUDeck/CardBrowser.php');
$check(strpos($cb, 'SWUIsScenarioOnlyCard') !== false, 'the SWUDeck card browser filters scenario-only ids');

echo $fails === 0 ? "\nALL PASS\n" : "\n$fails FAILED\n";
exit($fails === 0 ? 0 : 1);
