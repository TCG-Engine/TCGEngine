<?php
chdir(dirname(__DIR__, 2));
require 'Core/EngineActionRunner.php';
EngineLoadRootRuntime('GrandArchiveSim');
// This suite isolates activation infrastructure; test-ga-respark.php covers authored targets.
unset($activationTargetsAbilities['KSPb0OSqiu:0']);
$checks = 0;
function premiereCheck($ok, $label) {
    global $checks;
    if (!$ok) throw new RuntimeException($label);
    ++$checks;
}
function premiereReset($seat) {
    global $playerID;
    InitializeGamestate(); $playerID = $seat;
    SetTurnPlayer($seat); SetCurrentPhase('MAIN');
    foreach ([1,2] as $p) {
        $champ = AddField($p, 'H7UiwwSLS5', Owner:$p, Controller:$p);
        $champ->Counters['aria'] = 10; $champ->Subcards = ['LMyKyVC2O9'];
        $q = &GetDecisionQueue($p); $q = [];
        AddSong($p, 'KSPb0OSqiu', FaceUp:0);
        SetShortcutPreferencesState($p, ['holdPriority'=>true]);
        for ($i=0;$i<5;++$i) AddHand($p,'ddv1au7t9m');
        AddHand($p, 'KSPb0OSqiu');
    }
    $stack = &GetEffectStack(); $stack = [];
}
$premiereAbilities['KSPb0OSqiu:0'] = function($player) {
    $GLOBALS['premiereCalls'][] = [$player, DecisionQueueController::GetVariable('activationTargets')];
    DecisionQueueController::AddDecision($player, 'MZCHOOSE', 'myHand-0', 1, 'Premiere_test_choice');
};
foreach ([1,2] as $seat) {
    premiereReset($seat); $GLOBALS['premiereCalls'] = [];
    premiereCheck(GASingSong($seat,'mySong-0'), 'Sing begins');
    $song = GetEffectStack()[0];
    premiereCheck(count(GetEffectStack()) === 1, 'Premiere waits for completion of activation costs');
    $customDQHandlers['EffectStackOpportunity']($seat, [], '-');
    $stack = GetEffectStack();
    premiereCheck(count($stack) === 2 && $stack[1]->TriggerType === 'PREMIERE', 'Premiere stacked above Song');
    premiereCheck($stack[1]->Controller === $seat && $song->Counters['songPremiereQueued'] === 1, 'Trigger owned and recorded once');
    premiereCheck(!$GLOBALS['premiereCalls'], 'Response window precedes Premiere resolution');
    GAQueueSongPremiere($song);
    premiereCheck(count(GetEffectStack()) === 2, 'Repeated completion cannot duplicate Premiere');
    $gameName = 'ga_premiere_test_'.getmypid();
    $dir = 'GrandArchiveSim/Games/'.$gameName;
    if (!is_dir($dir)) mkdir($dir, 0777, true);
    try {
        WriteGamestate('GrandArchiveSim/');
        InitializeGamestate(); ParseGamestate('GrandArchiveSim/');
    } finally { @unlink($dir.'/Gamestate.txt'); @rmdir($dir); }
    premiereCheck(count(GetEffectStack()) === 2 && GetEffectStack()[1]->TriggerType === 'PREMIERE', 'Independent Premiere survives save/load');
    GAQueueSongPremiere(GetEffectStack()[0]);
    premiereCheck(count(GetEffectStack()) === 2, 'Reload cannot duplicate Premiere');
    foreach ([1,2] as $p) { $q = &GetDecisionQueue($p); $q = []; }
    DecisionQueueController::StoreVariable('activationTargets','{"stale":[]}');
    ResolveTopOfEffectStack();
    premiereCheck(count($GLOBALS['premiereCalls']) === 1 && $GLOBALS['premiereCalls'][0] === [$seat,null], 'Premiere resolves in controller context without Song targets');
    premiereCheck(count(GetEffectStack()) === 1 && GetEffectStack()[0]->CardID === 'KSPb0OSqiu', 'Song remains below interactive Premiere');
    premiereCheck(count(GetGraveyard($seat)) === 0, 'Resolved trigger does not create a physical Song');
    premiereCheck(count(array_filter(GetDecisionQueue($seat),fn($d)=>$d->Type === 'MZCHOOSE')) === 1, 'Premiere choice pauses before Song');

    premiereReset($seat);
    GASingSong($seat,'mySong-0');
    $customDQHandlers['EffectStackOpportunity']($seat, [], '-');
    premiereCheck(NegateCardActivation(3-$seat,'EffectStack-1'), 'Premiere independently negatable');
    premiereCheck(count(GetEffectStack()) === 1 && count(GetGraveyard($seat)) === 0, 'Negating Premiere leaves Song and creates no graveyard card');
    premiereCheck(GetSong($seat)[0]->FaceUp === 1, 'Negating Premiere does not reset first performance');

    premiereReset($seat);
    GASingSong($seat,'mySong-0');
    $customDQHandlers['EffectStackOpportunity']($seat, [], '-');
    NegateCardActivation(3-$seat,'EffectStack-0');
    premiereCheck(count(GetEffectStack()) === 1 && GetEffectStack()[0]->TriggerType === 'PREMIERE', 'Negating Song leaves its independent Premiere');

    premiereReset($seat);
    GetSong($seat)[0]->FaceUp = 1;
    GASingSong($seat,'mySong-0');
    $customDQHandlers['EffectStackOpportunity']($seat, [], '-');
    premiereCheck(count(GetEffectStack()) === 1, 'Repeat performance has no Premiere');
}
echo "PASS: $checks Premiere checks\n";
