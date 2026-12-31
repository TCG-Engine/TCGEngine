<?php
chdir(dirname(__DIR__, 2));
require 'Core/EngineActionRunner.php';
EngineLoadRootRuntime('GrandArchiveSim');
// This suite isolates activation infrastructure; test-ga-respark.php covers authored targets.
unset($activationTargetsAbilities['KSPb0OSqiu:0']);
$checks = 0;
function songCheck($ok, $message) {
    global $checks;
    if (!$ok) throw new RuntimeException($message);
    ++$checks;
}
function singingReset($seat, $aria = 4) {
    global $playerID;
    InitializeGamestate(); $playerID = $seat;
    SetTurnPlayer($seat); SetCurrentPhase('MAIN');
    foreach ([1,2] as $p) {
        $champ = AddField($p, 'H7UiwwSLS5', Owner: $p, Controller: $p);
        $champ->Counters['aria'] = $aria;
        $champ->Subcards = ['LMyKyVC2O9'];
        $q = &GetDecisionQueue($p); $q = [];
        AddSong($p, 'KSPb0OSqiu', FaceUp: 0);
    }
    $stack = &GetEffectStack(); $stack = [];
}
foreach ([1,2] as $seat) {
    singingReset($seat);
    songCheck(!GASingSong($seat, 'theirSong-0'), 'Cannot sing opponent Song');
    songCheck(!GASingSong($seat, '-'), 'Declining singing has no effect');
    songCheck(GASingSong($seat, 'mySong-0'), 'Own Song activates');
    $copy = GetEffectStack()[0];
    songCheck(GetSong($seat)[0]->FaceUp === 1 && !GetSong($seat)[0]->removed, 'Original stays in Song and becomes public');
    songCheck(GetSong(3-$seat)[0]->FaceUp === 0, 'Opponent Song remains private');
    songCheck(GetCounterCount(GetPlayerChampion($seat), 'aria') === 2, 'Copy pays aria');
    songCheck(($copy->Counters['songPremiere'] ?? 0) === 1, 'First singing recorded');
    songCheck(in_array('TEMPORARY_ACTIVATION_COPY', $copy->TurnEffects), 'Copy disappears on resolution');
    songCheck($copy->_sourceZone === 'mySong', 'Source preserved for listeners');
    songCheck(GASingSong($seat, 'mySong-0'), 'Face-up Song can be sung again');
    songCheck(GetEffectStack()[1]->Counters['songPremiere'] === 0, 'Repeated singing is not a Premiere');
    songCheck(!GASingSong($seat, 'mySong-0'), 'Third singing refused without aria');
    songCheck(NegateCardActivation(3-$seat, 'EffectStack-1', 'memory'), 'Sung copy can be negated');
    songCheck(count(GetMemory($seat)) === 0 && count(GetGraveyard($seat)) === 0, 'Negated copy does not become a physical card');
    songCheck(GetSong($seat)[0]->FaceUp === 1, 'Negation does not undo original reveal');

    singingReset($seat, 1);
    songCheck(!GASingSong($seat, 'mySong-0'), 'Unaffordable Song refused');
    songCheck(GetSong($seat)[0]->FaceUp === 0 && !count(GetEffectStack()), 'Refusal does not reveal or create stack card');

    singingReset($seat);
    // Simulate an authored Song target declaration to exercise the real async path.
    $activationTargetsAbilities['KSPb0OSqiu:0'] = fn($p) => [GATargetSpec('primary', 'theirField-0')];
    songCheck(GASingSong($seat, 'mySong-0'), 'Targeted singing starts');
    songCheck(!GetTempZone($seat)[0]->removed && !count(GetEffectStack()), 'Temporary copy survives pending target choice');
    songCheck(GetSong($seat)[0]->FaceUp === 0 && GetCounterCount(GetPlayerChampion($seat),'aria') === 4, 'Choice has not committed reveal or payment');
    songCheck(DecisionQueueController::GetVariable('singingOriginal') === null, 'No leaked activation context while suspended');
    $gameName = 'ga_singing_test_'.getmypid();
    $dir = 'GrandArchiveSim/Games/'.$gameName;
    if (!is_dir($dir)) mkdir($dir, 0777, true);
    try {
        WriteGamestate('GrandArchiveSim/');
        InitializeGamestate();
        ParseGamestate('GrandArchiveSim/');
    } finally { @unlink($dir.'/Gamestate.txt'); @rmdir($dir); }
    songCheck(count(GetTempZone($seat)) === 1 && GetSong($seat)[0]->FaceUp === 0, 'Pending copy and hidden original survive save/load');
    $queue = GetDecisionQueue($seat);
    $resume = array_values(array_filter($queue, fn($d)=>str_starts_with($d->Param, 'GADeclareTarget|')))[0];
    $parts = explode('|', $resume->Param); array_shift($parts);
    $customDQHandlers['GADeclareTarget']($seat, $parts, 'theirField-0');
    songCheck(count(GetEffectStack()) === 1 && GetTempZone($seat)[0]->removed, 'Target answer resumes activation');
    songCheck(GetSong($seat)[0]->FaceUp === 1 && GetCounterCount(GetPlayerChampion($seat),'aria') === 2, 'Resumed activation reveals and pays once');
    songCheck(GetEffectStack()[0]->Counters['songPremiere'] === 1, 'Premiere state survives target prompt');
    songCheck(!empty(GADeclarationData(GetEffectStack()[0])['primary']), 'Declared target reaches copy');
    unset($activationTargetsAbilities['KSPb0OSqiu:0']);

    singingReset($seat);
    $activationTargetsAbilities['KSPb0OSqiu:0'] = fn($p) => [GATargetSpec('primary', [])];
    songCheck(!GASingSong($seat, 'mySong-0'), 'No legal targets refuses singing');
    songCheck(GetTempZone($seat)[0]->removed && GetSong($seat)[0]->FaceUp === 0, 'Failed copy cleaned without reveal');
    unset($activationTargetsAbilities['KSPb0OSqiu:0']);
}
echo "PASS: $checks singing checks\n";
