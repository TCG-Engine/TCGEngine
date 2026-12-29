<?php
chdir(dirname(__DIR__, 2));
require 'Core/EngineActionRunner.php';
require_once 'Core/UILibraries.php';
EngineLoadRootRuntime('GrandArchiveSim');
require_once 'GrandArchiveSim/Custom/DeckImport.php';
$checks = 0;
function songCheck($condition, $message) {
    global $checks;
    if (!$condition) throw new RuntimeException($message);
    ++$checks;
}
$parsed = GrandArchiveResolveDeckInput("# Material Deck\n1 Casella, Volant Songstress\n# Main Deck\n1 Gentle Respite\n# Song Deck\n1 Sweet Pink Parfait\n1 Re:Spark\n# Sideboard\n1 Angel in Disguise");
songCheck($parsed['success'] && count($parsed['song']) === 2 && count($parsed['mainDeck']) === 1, 'Song section must not become main-deck cards');
songCheck(GAValidateSongDeck($parsed) === '', 'Valid Casella song deck');
foreach (['duplicate' => ['PeunLtKX0J','PeunLtKX0J'], 'non-song' => ['PGEOxsS9ns'], 'too-many' => array_fill(0,5,'PeunLtKX0J')] as $case => $songs) {
    songCheck(GAValidateSongDeck(array_replace($parsed, ['song'=>$songs])) !== '', $case . ' rejected');
}
songCheck(GAValidateSongDeck(array_replace($parsed,['material'=>[]])) !== '', 'Song deck requires Casella level one');
songCheck(GAValidateSongDeck(array_replace($parsed,['mainDeck'=>['PeunLtKX0J']])) !== '', 'Song in main deck rejected');
songCheck(GAValidateSongDeck(array_replace($parsed,['sideboard'=>['PeunLtKX0J']])) !== '', 'Duplicate across sideboard rejected');
InitializeGamestate();
foreach ([1,2] as $seat) {
    GALoadSongDeck($seat,$parsed);
    $songs = GetSong($seat);
    songCheck(count($songs) === 2 && $songs[0]->FaceUp === 0, 'Songs start face down');
    songCheck($songs[0]->CardVisibleToViewer($seat, ['viewerSeat'=>$seat]), 'Owner can inspect Songs');
    songCheck(!$songs[0]->CardVisibleToViewer($seat, ['viewerSeat'=>3-$seat]) && !$songs[0]->CardVisibleToViewer($seat, ['viewerSeat'=>0]), 'Opponent and spectator cannot inspect face-down Songs');
    songCheck(!$songs[0]->CardVisibleToViewer($seat, ['viewerSeat'=>$seat, 'isSpectator'=>true]), 'Spectator perspective never grants ownership');
    $songs[0]->FaceUp = 1;
    songCheck($songs[0]->CardVisibleToViewer($seat, ['viewerSeat'=>3-$seat]) && $songs[0]->CardVisibleToViewer($seat, ['viewerSeat'=>0]), 'Face-up Songs are public');
}
// Execute the generated poll's Song renderer itself; hidden identities must never be serialized.
$poll = file_get_contents('GrandArchiveSim/GetNextTurn.php');
foreach ([1, 2] as $owner) {
    $start = strpos($poll, '  $arr = &GetSong(' . $owner . ');');
    $end = strpos($poll, "\n  }", $start) + 4;
    $renderer = substr($poll, $start, $end - $start);
    foreach ([0, 1, 2] as $viewer) {
        $viewerInfo = ['viewerSeat' => $viewer];
        ob_start(); eval($renderer); $payload = ob_get_clean();
        songCheck(str_contains($payload, 'PeunLtKX0J'), 'Face-up Song appears in poll');
        songCheck(str_contains($payload, 'KSPb0OSqiu') === ($viewer === $owner), 'Poll masks face-down Song identity');
    }
}
// Restoring a version must restore both identities and first-performance visibility.
$playerID = 1;
AddVersions(1, Versions::GetSerializedZones());
GetSong(1)[1]->FaceUp = 1;
$otherSongs = &GetSong(2); $otherSongs = [];
LoadVersion(1);
songCheck(count(GetSong(2)) === 2 && GetSong(1)[1]->FaceUp === 0, 'Versions restore both Song decks and face-up state');
$gameName = 'ga_song_test_' . getmypid();
$dir = 'GrandArchiveSim/Games/' . $gameName;
RegressionEnsureDir($dir);
try {
    WriteGamestate('GrandArchiveSim/');
    InitializeGamestate();
    ParseGamestate('GrandArchiveSim/');
    songCheck(count(GetSong(1))===2 && GetSong(1)[0]->FaceUp===1 && GetSong(2)[1]->FaceUp===0, 'Song cards and visibility survive save/load');
    copy('DevTools/ga-fixtures/base-states/slipstream-target-cost-ordinary.txt', $dir.'/Gamestate.txt');
    InitializeGamestate();
    ParseGamestate('GrandArchiveSim/');
    songCheck(count(GetSong(1))===0 && count(GetSong(2))===0, 'Old saves load without Song decks');
} finally { @unlink($dir.'/Gamestate.txt'); @rmdir($dir); }
echo "OK $checks Song deck checks\n";
