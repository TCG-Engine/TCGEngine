<?php
// RUN VIA CLI:
//   docker exec -w /var/www/html/TCGEngine otmtcge-swusim-web-server-1 php -d xdebug.mode=off DevTools/tdd-regression/test_swudeck_metamatchup_api_streams.php
//
// APIs/MetaMatchupStatsAPI.php must answer in constant memory. It collected every row before encoding, so
// ?format=premier&groupByWeek=1 (documented, no week range) died on prod's 512M limit and returned a 500 (2026-12-27).
// The fix streams the rows; this pins that the body is still BYTE-IDENTICAL to json_encode() of the whole result.
//
// Runs in its OWN scratch database (created and dropped here), never the dev stats tables.
header('Content-Type: text/plain');
chdir(dirname(__DIR__, 2));
include_once './Database/ConnectionManager.php';

const ROWS = 120000;             // ~100 MB as PHP arrays, far over the limit below
const LIMIT = '24M';
$db  = 'zz_metamatchup_stream_test';
$checks = [];
$conn = GetLocalMySQLConnection();
$conn->query("DROP DATABASE IF EXISTS $db");
$conn->query("CREATE DATABASE $db");
try {
    $conn->query("CREATE TABLE $db.deckmetamatchupstats LIKE deckmetamatchupstats");
    $conn->select_db($db);
    $conn->query('SET SESSION cte_max_recursion_depth = ' . (ROWS + 1));
    // numPlays is unique, so ORDER BY has no ties and the expected order is exact. One in 40 rows is Eternal.
    $conn->query("INSERT INTO deckmetamatchupstats
        WITH RECURSIVE s(n) AS (SELECT 1 UNION ALL SELECT n + 1 FROM s WHERE n < " . ROWS . ")
        SELECT CONCAT('L', n % 60), CONCAT('B/\"', n % 7), CONCAT('O', n DIV 6), 'Bé', n % 6,
               IF(n % 40 = 0, 'eternal', 'premier'), n % 5, n, n % 3, n, n * 2, n, n * 3, n % 30, 1, 0 FROM s");

    $sums = '';
    foreach (['numWins', 'numPlays', 'playsGoingFirst', 'turnsInWins', 'totalTurns', 'cardsResourcedInWins', 'totalCardsResourced',
              'remainingHealthInWins', 'winsGoingFirst', 'winsGoingSecond'] as $c) $sums .= ", SUM($c) AS $c";
    $byWeek = fn(string $w) => "SELECT leaderID, baseID, opponentLeaderID, opponentBaseID, week, numWins, numPlays, playsGoingFirst,
        turnsInWins, totalTurns, cardsResourcedInWins, totalCardsResourced, remainingHealthInWins, winsGoingFirst, winsGoingSecond
        FROM deckmetamatchupstats WHERE $w ORDER BY week, numPlays DESC";
    $total = fn(string $w) => "SELECT leaderID, baseID, opponentLeaderID, opponentBaseID $sums FROM deckmetamatchupstats
        WHERE $w GROUP BY leaderID, baseID, opponentLeaderID, opponentBaseID ORDER BY numPlays DESC";
    $cases = [
        'groupByWeek, every week (the prod crash)' => [['format' => 'premier', 'groupByWeek' => '1'], $byWeek("format='premier'")],
        'default, all time'                        => [[], $total("format='premier'")],
        'week range'                               => [['startWeek' => '2', 'endWeek' => '3'], $total("week BETWEEN 2 AND 3 AND format='premier'")],
        'eternal'                                  => [['format' => 'eternal', 'groupByWeek' => '1'], $byWeek("format='eternal'")],
        'no rows'                                  => [['startWeek' => '999999'], $total('week >= 999999')],
    ];
    ini_set('memory_limit', '1G');
    foreach ($cases as $name => [$get, $sql]) {
        $expected = json_encode($conn->query($sql)->fetch_all(MYSQLI_ASSOC));
        $code = 'chdir("APIs"); $_GET = json_decode($argv[1], true); include "MetaMatchupStatsAPI.php";';
        $cmd = 'MYSQL_DATABASE_NAME=' . $db . ' php -d xdebug.mode=off -d display_errors=0 -d memory_limit=' . LIMIT
             . ' -r ' . escapeshellarg($code) . ' ' . escapeshellarg(json_encode($get, JSON_FORCE_OBJECT)) . ' 2>/dev/null';
        $body = (string)shell_exec($cmd);
        $checks["$name: identical body (" . strlen($expected) . ' bytes, got ' . strlen($body) . ')'] = $body === $expected;
    }
    $checks['CONTROL: the scratch rows were really served'] = strlen(json_encode($conn->query($byWeek("format='eternal'"))->fetch_all(MYSQLI_ASSOC))) > 100000;
} finally {
    $conn->query("DROP DATABASE IF EXISTS $db");
}
$bad = array_keys(array_filter($checks, fn($v) => $v !== true));
echo empty($bad) ? 'PASS (' . count($checks) . " checks)\n" : "FAIL:\n  " . implode("\n  ", $bad) . "\n";
exit(empty($bad) ? 0 : 1);
