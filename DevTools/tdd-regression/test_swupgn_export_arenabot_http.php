<?php
// SWU-PGN export for an ARENABOT game, end to end through the real endpoints (owner 2026-12-10: bot games record, so the
// end-game "Export SWUPGN" works instead of answering 404 "Replay file unavailable."). claudebot1 plays Arenabot, concedes,
// and downloads their own view. A game whose deck holds a preview-set (SKY) card records nothing (SKY has no SWU-PGN
// representation yet), so it still answers 404. The Arenabot game is NOT queued for SWU Forge (meta.mode = botpractice).
// RUN VIA CLI (it calls Apache inside the container; logs in as claudebot1):
//   docker exec -w /var/www/html/TCGEngine otmtcge-swusim-web-server-1 php DevTools/tdd-regression/test_swupgn_export_arenabot_http.php
error_reporting(E_ALL & ~E_DEPRECATED);
chdir('/var/www/html/TCGEngine');
require_once __DIR__ . '/fixtures/swupgn_test_helpers.php';
$B = 'http://localhost/TCGEngine/';
function sab_req(string $url, string $jar, ?array $post = null, ?int &$status = null): string {
    $ch = curl_init($url);
    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => 1, CURLOPT_TIMEOUT => 60, CURLOPT_COOKIEJAR => $jar, CURLOPT_COOKIEFILE => $jar]);
    if ($post !== null) { curl_setopt($ch, CURLOPT_POST, 1); curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query($post)); }
    $r = curl_exec($ch); $status = intval(curl_getinfo($ch, CURLINFO_HTTP_CODE)); curl_close($ch); return (string)$r;
}
$jar = tempnam(sys_get_temp_dir(), 'sab');
sab_req($B . 'AccountFiles/AttemptPasswordLogin.php', $jar, ['submit' => '1', 'userID' => 'claudebot1', 'password' => 'pass']);
$deck = <<<'DECK'
Leader
1 JTL_006
Base
1 ASH_026
Deck
3 SEC_082
3 SEC_186
2 ASH_224
3 SEC_213
3 LAW_211
3 JTL_115
3 JTL_217
3 SEC_215
3 JTL_081
3 SEC_189
3 LAW_135
3 JTL_212
3 JTL_221
3 JTL_085
2 ASH_194
3 LAW_217
1 SEC_195
2 LOF_091
1 ASH_199
DECK;
$games = [];
$start = function (string $deckText, array $extra = []) use ($B, $jar, &$games) {
    $j = json_decode(sab_req($B . 'APIs/Lobbies/JoinQueue.php', $jar, ['rootName' => 'SWUSim', 'format' => 'botpractice', 'deckLink' => $deckText] + $extra), true);
    if (!empty($j['gameName'])) $games[] = (string)$j['gameName'];
    return $j;
};
$export = function (string $game, $playerID, string $authKey, ?int &$status = null) use ($B, $jar) {
    return json_decode(sab_req($B . 'SWUSim/SwuPgnExport.php?' . http_build_query(['gameName' => $game, 'playerID' => $playerID, 'authKey' => $authKey]), $jar, null, $status), true);
};

// ── A plain Arenabot game ────────────────────────────────────────────────────────────────────────
$j = $start($deck);
SwuPgnTestCheck(!empty($j['gameName']), 'an Arenabot game is created', json_encode($j));
if (empty($j['gameName'])) { @unlink($jar); SwuPgnTestFinish(); }
$g = (string)$j['gameName']; $seat = intval($j['playerID'] ?? 1); $key = (string)($j['authKey'] ?? '');
SwuPgnTestCheck(is_dir("./SWUSim/Games/$g/Pgn"), 'the Arenabot game is recording');
SwuPgnTestEq((json_decode((string)@file_get_contents("./SWUSim/Games/$g/Pgn/meta.json"), true) ?: [])['mode'] ?? null, 'botpractice', 'its meta says botpractice');
$r = $export($g, $seat, $key, $st);
SwuPgnTestCheck($st === 404 && ($r['success'] ?? null) === false, 'unfinished: still 404', "$st " . json_encode($r));

$c = json_decode(sab_req($B . 'ProcessInput.php?' . http_build_query(['gameName' => $g, 'playerID' => $seat, 'authKey' => $key,
    'folderPath' => 'SWUSim', 'mode' => 10006, 'responseFormat' => 'json']), $jar), true);
SwuPgnTestCheck(!empty($c['success']), 'the player concedes', json_encode($c));
$r = $export($g, $seat, $key, $st);
SwuPgnTestCheck($st === 200 && !empty($r['success']) && is_string($r['pgn'] ?? null), 'finished: the player downloads their file', "$st " . substr(json_encode($r), 0, 300));
if (!empty($r['pgn'])) {
    $doc = SwuPgnParse($r['pgn']);
    SwuPgnTestEq($doc['headers']['Perspective'] ?? null, "P$seat", 'the file is the player\'s own view');
    SwuPgnTestEq($r['summary']['result'] ?? null, 'P' . (3 - $seat), 'the bot won by the concession');
    SwuPgnTestCheck(preg_match('/^petranaki_[a-z0-9-]+_vs_[a-z0-9-]+_\d{4}-\d\d-\d\d\.swupgn$/', strval($r['filename'] ?? '')) === 1, 'filename', strval($r['filename'] ?? ''));
}
$r = $export($g, 'S', $key, $st);
SwuPgnTestCheck($st === 403 && empty($r['pgn']), 'a spectator still gets 403', "$st");
SwuPgnTestCheck(is_file("./SWUSim/Games/$g/Pgn/out/all.swupgn"), 'the all-seeing file is kept server-side');

// ── A deck with a preview-set card records nothing ──────────────────────────────────────────────
$sky = $start(str_replace("3 SEC_082", "3 SKY_212", $deck), ['cardPool' => 'open']);
if (empty($sky['gameName'])) {
    SwuPgnTestCheck(true, 'a SKY deck is refused by the lobby before any game exists (nothing to record)', strval($sky['message'] ?? ''));
} else {
    $sg = (string)$sky['gameName'];
    SwuPgnTestCheck(!is_dir("./SWUSim/Games/$sg/Pgn"), 'an Arenabot game whose deck holds a SKY card is not recorded');
    sab_req($B . 'ProcessInput.php?' . http_build_query(['gameName' => $sg, 'playerID' => intval($sky['playerID'] ?? 1), 'authKey' => (string)($sky['authKey'] ?? ''),
        'folderPath' => 'SWUSim', 'mode' => 10006, 'responseFormat' => 'json']), $jar);
    $r = $export($sg, intval($sky['playerID'] ?? 1), (string)($sky['authKey'] ?? ''), $st);
    SwuPgnTestCheck($st === 404 && empty($r['success']), 'and its export answers 404', "$st " . json_encode($r));
}

foreach ($games as $x) if ($x !== '') exec('rm -rf ' . escapeshellarg('./SWUSim/Games/' . $x));
@unlink($jar);
SwuPgnTestFinish();
