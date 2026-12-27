<?php
// APIs/MetaMatchupStatsAPI.php
// Whole-meta matchup grid (every leader/base vs every opponent leader/base).
header('Content-Type: application/json');
include_once '../Database/ConnectionManager.php';
include_once '../AppCore/SWU/Formats.php';   // SWUStatsFormats()

// Week filter (uniform across the meta-stats family). intval()'d, so safe to inline:
//   none           -> all weeks
//   startWeek only -> week >= startWeek  (that week to the end)
//   endWeek only   -> week <= endWeek    (from 0 to that week)
//   both           -> week BETWEEN start AND end (auto-swapped)
$startWeek = isset($_GET['startWeek']) ? intval($_GET['startWeek']) : null;
$endWeek   = isset($_GET['endWeek'])   ? intval($_GET['endWeek'])   : null;

if ($startWeek === null && $endWeek === null) {
    $weekWhere = '1';                                  // all weeks
} elseif ($startWeek !== null && $endWeek === null) {
    $weekWhere = 'week >= ' . $startWeek;
} elseif ($startWeek === null && $endWeek !== null) {
    $weekWhere = 'week <= ' . $endWeek;
} else {
    if ($startWeek > $endWeek) { $tmp = $startWeek; $startWeek = $endWeek; $endWeek = $tmp; }
    $weekWhere = 'week BETWEEN ' . $startWeek . ' AND ' . $endWeek;
}

// Opt-in format filter (default premier keeps existing responses byte-identical). Whitelisted, so
// safe to inline like the intval'd week clause.
$format = isset($_GET['format']) ? strtolower($_GET['format']) : 'premier';
// Derived from the format registry (AppCore/SWU/Formats.php). FALSE = include disabled formats: a
// preview format is disabled once its window closes and its historical rows must stay readable.
// Default and fallback remain 'premier', so every existing response is byte-identical.
if (!in_array($format, SWUStatsFormats(false), true)) { $format = 'premier'; }
$weekWhere = '(' . $weekWhere . ") AND format = '$format'";

// Default: aggregate the selected weeks into one row per matchup (all-time / range
// total). groupByWeek=1 returns one row per matchup PER WEEK (time series).
$groupByWeek = isset($_GET['groupByWeek']) && $_GET['groupByWeek'] == '1';

$conn = GetLocalMySQLConnection();

if ($groupByWeek) {
    $sql = "SELECT leaderID, baseID, opponentLeaderID, opponentBaseID, week,
                   numWins, numPlays, playsGoingFirst, turnsInWins, totalTurns,
                   cardsResourcedInWins, totalCardsResourced, remainingHealthInWins,
                   winsGoingFirst, winsGoingSecond
            FROM deckmetamatchupstats
            WHERE $weekWhere
            ORDER BY week, numPlays DESC";
} else {
    // Every metric is additive, so SUM() across weeks keeps ratio math correct.
    $sql = "SELECT leaderID, baseID, opponentLeaderID, opponentBaseID,
                   SUM(numWins) AS numWins, SUM(numPlays) AS numPlays,
                   SUM(playsGoingFirst) AS playsGoingFirst,
                   SUM(turnsInWins) AS turnsInWins, SUM(totalTurns) AS totalTurns,
                   SUM(cardsResourcedInWins) AS cardsResourcedInWins,
                   SUM(totalCardsResourced) AS totalCardsResourced,
                   SUM(remainingHealthInWins) AS remainingHealthInWins,
                   SUM(winsGoingFirst) AS winsGoingFirst,
                   SUM(winsGoingSecond) AS winsGoingSecond
            FROM deckmetamatchupstats
            WHERE $weekWhere
            GROUP BY leaderID, baseID, opponentLeaderID, opponentBaseID
            ORDER BY numPlays DESC";
}

// STREAMED, never collected: the whole table is tens of MB as JSON and several times that as PHP arrays, which ran
// ?groupByWeek=1 out of memory (2026-12-27). MYSQLI_USE_RESULT keeps the rows on the MySQL side until they are fetched. The body
// is byte-identical to json_encode() of the full list (pinned in DevTools/tdd-regression/test_swudeck_metamatchup_api_streams.php).
$conn->query('SET SESSION net_write_timeout = 600');   // a slow client must not make MySQL drop the unread rows (default 60 s)
$result = $conn->query($sql, MYSQLI_USE_RESULT);
$buf = '[';
$sep = '';
if ($result) {
    while ($row = $result->fetch_assoc()) {
        $buf .= $sep . json_encode($row);
        $sep = ',';
        if (strlen($buf) >= 65536) { echo $buf; $buf = ''; }
    }
    // Rows lost mid-read: leave the JSON unclosed so the client sees a broken response, never a short but valid list.
    if ($conn->errno) {
        error_log('MetaMatchupStatsAPI: read failed mid-stream: ' . $conn->error);
        exit;
    }
    $result->free();
}
$conn->close();
echo $buf . ']';
