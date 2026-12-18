<?php
// SWUSim card-info panel — the server half (SWUSim/Custom/CardInfo.php + SWUSim/CardInfo.php).
// Plan: docs/superpowers/plans/2026-12-18-swusim-card-info-preview.md (Tasks 1-2).
//   docker exec -w /var/www/html/TCGEngine otmtcge-swusim-web-server-1 php -d xdebug.mode=off DevTools/tdd-regression/test_swusim_card_info.php
//
// Two halves. (1) PURE: the keyword glossary + effect labels need no game. (2) LIVE: a real board made the
// sanctioned way (TestSchemaSetup) and read back OVER HTTP — the engine's keyword/suppression reads need the
// web SAPI's gamestate (APCu does not exist in the CLI SAPI), so the builder is exercised through its endpoint.
//
// ⚠ THE SECURITY ASSERTIONS ARE THE POINT: the panel must never show text for a card the viewer cannot see
// (the opponent's hand, a deck, a face-down resource) — and a wrong authKey must look identical to "hidden".
error_reporting(E_ALL & ~E_DEPRECATED); ini_set('display_errors', 1);
set_time_limit(0);
header('Content-Type: text/plain');
chdir(dirname(__DIR__, 2));
$B = 'http://localhost/TCGEngine/';
$FAILS = 0;
function check($cond, $msg, $extra = null) {
    global $FAILS;
    echo ($cond ? '  ok: ' : '  BAD: ') . $msg . (($cond || $extra === null) ? '' : '  ' . json_encode($extra)) . "\n";
    if (!$cond) $FAILS++;
}
function http($url, $fields = null) {
    $c = curl_init($url);
    $o = [CURLOPT_RETURNTRANSFER => 1, CURLOPT_TIMEOUT => 60];
    if ($fields !== null) { $o[CURLOPT_POST] = 1; $o[CURLOPT_POSTFIELDS] = http_build_query($fields); }
    curl_setopt_array($c, $o); $r = curl_exec($c); curl_close($c); return (string)$r;
}

// ── 1. PURE: the glossary covers every keyword the engine can badge ────────────────────────────────────────
echo "glossary\n";
$cardInfo = __DIR__ . '/../../SWUSim/Custom/CardInfo.php';
check(is_file($cardInfo), 'SWUSim/Custom/CardInfo.php exists');
if (is_file($cardInfo)) require_once $cardInfo;
if (function_exists('SWUKeywordGlossary')) {
    $glossary = SWUKeywordGlossary();
    // Derived from KeywordEffects.php, not a literal count: every `function ObjectHas<Keyword>(` is a badge.
    preg_match_all('/^function ObjectHas([A-Z][A-Za-z]+)\(/m', file_get_contents(__DIR__ . '/../../SWUSim/Custom/KeywordEffects.php'), $m);
    $badged = array_values(array_unique(array_map('strtoupper', $m[1])));
    check(count($badged) > 0, 'found the ObjectHas* keyword functions', $badged);
    foreach ($badged as $kw) {
        check(isset($glossary[$kw]) && trim((string)($glossary[$kw]['meaning'] ?? '')) !== '' && trim((string)($glossary[$kw]['name'] ?? '')) !== '',
              "glossary has a name + meaning for $kw");
    }
} else {
    check(false, 'SWUKeywordGlossary() is defined');
}
if (function_exists('SWUEffectLabel')) {
    $unk = SWUEffectLabel('NAIA_BANISHED');
    check(($unk['label'] ?? '') === 'Naia banished', 'an unknown effect id is humanised, not hidden', $unk);
    check(array_key_exists('duration', $unk) && $unk['duration'] === null, 'an unknown effect id has no invented duration', $unk);
} else {
    check(false, 'SWUEffectLabel() is defined');
}

// ── 2. LIVE: a real board ─────────────────────────────────────────────────────────────────────────────────
// P1 ground: 0 SOR_003 (printed Sentinel + Grit)   1 SOR_009 (Raid 1)
//            2 SOR_095 + SENTINEL granted by LOF_003 (turn effect, with provenance)
//            3 SOR_003 + SOR_140 (suppresses Sentinel) -> Grit only
//            4 SOR_095 + an effect id the registry has never heard of
//            5 SOR_095 + a Shield UPGRADE (nothing else — an attached card is visible on the board, so NOT an "effect")
//            6 SOR_095 + SOR_092-2-2 (Overwhelming Barrage's +2/+2 this phase — a real lasting effect)
// P2 ground: 0 SOR_095.   P2 hand: SOR_095 (hidden from seat 1).
echo "live board\n";
$schema = "## GIVEN\nCommonSetup: bbw/rrk/{myResources:5; theirResources:5}\nWithGamePhase: ActionPhase\nWithActivePlayer: 1\n"
        . "WithP1GroundArena: [SOR_003:1:0 SOR_009:1:0 SOR_095:1:0:SENTINEL^LOF_003 SOR_003:1:0:SOR_140 SOR_095:1:0:NOT_A_REAL_EFFECT SOR_095:1:0 SOR_095:1:0:SOR_092-2-2]\nWithP1GroundArenaUpgrade: [5:SOR_T02]\n"
        . "WithP2GroundArena: [SOR_095:1:0]\nWithP1Hand: [SOR_095]\nWithP2Hand: [SOR_095]\nWithP1Deck: [SOR_095 SOR_095]\nWithP2Deck: [SOR_095 SOR_095]\n\n## WHEN\n\n## EXPECT\nTURNPLAYER:1\n";
$setup = json_decode(http($B . 'SWUSim/TestSchemaSetup.php', ['schema' => $schema]), true);
$gameName = strval($setup['gameName'] ?? '');
check($gameName !== '', 'created a real game', $setup);
if ($gameName === '') { echo "\nCANNOT CONTINUE\n"; exit(1); }

function info($mz, $player = 1, $auth = 'testschema', $game = null) {
    global $B, $gameName;
    $q = http_build_query(['gameName' => $game ?? $gameName, 'playerID' => $player, 'authKey' => $auth, 'mzID' => $mz]);
    return json_decode(http($B . 'SWUSim/CardInfo.php?' . $q), true);
}
$keys = fn($i) => array_map(fn($k) => $k['key'], (array)($i['keywords'] ?? []));
$byKey = function ($i, $k) { foreach ((array)($i['keywords'] ?? []) as $r) if ($r['key'] === $k) return $r; return null; };

$sent = info('p1GroundArena-0');
check(($sent['cardID'] ?? '') === 'SOR_003', 'cardID is echoed', $sent);
check(in_array('SENTINEL', $keys($sent), true), 'printed Sentinel is listed', $sent);
check(in_array('GRIT', $keys($sent), true), 'printed Grit is listed', $sent);
check(($sent['text'] ?? null) !== null && $sent['text'] !== '' && str_contains($sent['text'], 'Sentinel'), 'text is the printed rules text', $sent);
check(trim((string)($byKey($sent, 'SENTINEL')['meaning'] ?? '')) !== '', 'each keyword row carries its meaning', $sent);

$raid = info('p1GroundArena-1');
check(($byKey($raid, 'RAID')['value'] ?? null) === 1, 'Raid carries its value', $raid);
$sRow = $byKey($sent, 'SENTINEL');
check($sRow !== null && array_key_exists('value', $sRow) && $sRow['value'] === null, 'a non-valued keyword has a null value', $sent);

$granted = info('p1GroundArena-2');
check(($byKey($granted, 'SENTINEL')['duration'] ?? null) === 'Until end of phase', 'a granted keyword says how long it lasts', $granted);
check(($granted['effects'] ?? null) === [], 'a granted keyword is NOT repeated under effects (it is in the keywords list)', $granted);
check(in_array('SENTINEL', $keys($granted), true), 'a keyword granted by a turn effect is listed', $granted);
check(($byKey($granted, 'SENTINEL')['source'] ?? null) === 'LOF_003', 'the granted keyword names its source card', $granted);

$supp = info('p1GroundArena-3');
check(!in_array('SENTINEL', $keys($supp), true), 'a SUPPRESSED keyword is NOT listed', $supp);
check(in_array('GRIT', $keys($supp), true), 'an unsuppressed keyword on the same unit still is', $supp);
check(($supp['effects'][0]['label'] ?? '') === 'Loses Sentinel' && ($supp['effects'][0]['source'] ?? '') === 'SOR_140', 'the effect that removed it is explained, with its source', $supp);

$unk = info('p1GroundArena-4');
$ids = array_map(fn($e) => $e['id'], (array)($unk['effects'] ?? []));
check(in_array('NOT_A_REAL_EFFECT', $ids, true), 'an unknown effect id still gets a row', $unk);
check(($unk['effects'][0]['label'] ?? '') === 'Not a real effect', 'its label is humanised', $unk);

$plain = info('p1GroundArena-5');
check(($plain['keywords'] ?? null) === [], 'a vanilla unit has no keywords', $plain);
check(($plain['effects'] ?? null) === [], 'an UPGRADE on a unit is not a lasting effect (it is already on the board)', $plain);
$buff = info('p1GroundArena-6');
check(count($buff['effects'] ?? []) === 1 && ($buff['effects'][0]['label'] ?? '') === '+2/+2', 'a stat buff reads as its amount', $buff);
check(($buff['effects'][0]['source'] ?? '') === 'SOR_092' && ($buff['effects'][0]['duration'] ?? '') === 'Until end of phase', 'a stat buff names its source and duration', $buff);

// ── 3. VISIBILITY — what the viewer may NOT see ───────────────────────────────────────────────────────────
echo "visibility\n";
$opp = info('p2GroundArena-0');
check(($opp['cardID'] ?? '') === 'SOR_095', "the opponent's arena unit is public", $opp);
// POSITIVE CONTROL: the very same lookup on the viewer's OWN hand answers — so the refusals below are the
// visibility rule talking, not a zone name that never resolves.
$ownHand = info('p1Hand-0');
check(($ownHand['cardID'] ?? '') === 'SOR_095', 'your own hand card is answered (the lookup works)', $ownHand);
$theirRel = info('theirHand-0');
check(($theirRel['hidden'] ?? false) === true, "the opponent's hand by its RELATIVE name (theirHand) is hidden too", $theirRel);
$hand = info('p2Hand-0');
check(($hand['hidden'] ?? false) === true, "the opponent's HAND card is hidden", $hand);
check(!isset($hand['title']) && !isset($hand['text']) && !isset($hand['cardID']), 'a hidden answer carries NO card data', $hand);
check(stripos(json_encode($hand), 'Battlefield') === false, 'a hidden answer does not leak the title anywhere', $hand);
$deck = info('p2Deck-0');
check(($deck['hidden'] ?? false) === true, "the opponent's DECK is hidden", $deck);
$ownDeck = info('p1Deck-0');
check(($ownDeck['hidden'] ?? false) === true, 'your own DECK is hidden too (its order is never public)', $ownDeck);
// A wrong authKey can NOT be exercised over HTTP here: SimGameValidateSeatAuth returns true for every request in a
// development environment (DEVENV / loopback), for every endpoint. So pin the ORDER instead — the endpoint must
// authenticate the seat BEFORE it opens the gamestate or reads a card, and must answer a refusal with the same
// {"hidden":true} every other refusal uses.
$ep = file_get_contents(__DIR__ . '/../../SWUSim/CardInfo.php');
$posAuth = strpos($ep, 'SimGameValidateViewerAuth('); $posLoad = strpos($ep, 'ParseGamestate(');
check($posAuth !== false && $posLoad !== false && $posAuth < $posLoad, 'the endpoint validates the seat BEFORE it parses the gamestate');
check(preg_match('/SimGameValidateViewerAuth\([^;]*\)\)\s*_swuCardInfoHidden\(\);/', $ep) === 1, 'a failed auth is answered with the shared hidden() refusal');
$nobody = info('p1GroundArena-0', 'x9');
check(($nobody['hidden'] ?? false) === true && !isset($nobody['cardID']), 'an invalid seat is answered like "hidden"', $nobody);
$traverse = info('../../etc/passwd');
check(($traverse['hidden'] ?? false) === true, 'a path-like mzID is answered like "hidden"', $traverse);
$nowhere = info('p1GroundArena-99');
check(($nowhere['hidden'] ?? false) === true, 'an out-of-range mzID is answered like "hidden"', $nowhere);
$noGame = info('p1GroundArena-0', 1, 'testschema', 'no_such_game_zz');
check(($noGame['hidden'] ?? false) === true, 'an unknown game is answered like "hidden"', $noGame);

echo "\n" . ($FAILS === 0 ? 'ALL PASS' : "$FAILS FAILED") . "\n";
exit($FAILS === 0 ? 0 : 1);
