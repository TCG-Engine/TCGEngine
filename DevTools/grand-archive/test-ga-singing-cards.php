<?php
chdir(dirname(__DIR__, 2));
require 'Core/EngineActionRunner.php';
EngineLoadRootRuntime('GrandArchiveSim');
$checks = 0;
function singerCheck($ok, $message) {
    global $checks;
    if (!$ok) throw new RuntimeException($message);
    ++$checks;
}
function singerReset($seat) {
    global $playerID;
    InitializeGamestate(); $playerID = $seat;
    SetTurnPlayer($seat); SetCurrentPhase('MAIN');
    foreach ([1,2] as $p) {
        $champ = AddField($p, 'H7UiwwSLS5', Owner:$p, Controller:$p);
        $champ->Subcards = ['LMyKyVC2O9']; $champ->Counters['aria'] = 10;
        AddSong($p, 'KSPb0OSqiu', FaceUp:0);
        $q = &GetDecisionQueue($p); $q = [];
    }
    $stack = &GetEffectStack(); $stack = [];
}
function singerChoose($seat, $ability, $answer) {
    $ability($seat);
    $dq = new DecisionQueueController();
    $choice = $dq->NextDecision($seat);
    singerCheck($choice !== null && $choice->Type === 'MZMAYCHOOSE', 'Singing is optional');
    singerCheck($choice->Param === 'mySong-0', 'Only owned Song offered');
    $dq->PopDecision($seat); $dq->ExecuteStaticMethods($seat, $answer);
}
foreach ([1,2] as $seat) {
    foreach ([$cardActivatedAbilities['Q0WjUaH9Gs:0'], $enterAbilities['oBkxedexOT:0']] as $ability) {
        singerReset($seat);
        SetFlashMessage('preserve');
        singerCheck(GASingSongChoices($seat) === 'mySong-0', 'Affordable Song offered');
        singerCheck(GetFlashMessage() === 'preserve', 'Preview preserves flash');
        singerChoose($seat, $ability, '-');
        singerCheck(GetSong($seat)[0]->FaceUp === 0 && count(GetEffectStack()) === 0, 'Declining does not activate or reveal');
        singerCheck(GetCounterCount(GetPlayerChampion($seat), 'aria') === 10, 'Declining does not pay');

        singerReset($seat);
        singerChoose($seat, $ability, 'mySong-0');
        singerCheck(DecisionQueueController::GetVariable('pendingTargetDeclaration') !== null, 'Chosen Song reaches actual target declaration');
        singerCheck(GetSong($seat)[0]->FaceUp === 0, 'Song stays hidden until declaration completes');
        $resume = array_values(array_filter(GetDecisionQueue($seat),fn($d)=>str_starts_with($d->Param,'GADeclareTarget|')))[0];
        $parts = explode('|', $resume->Param); array_shift($parts);
        $customDQHandlers['GADeclareTarget']($seat, $parts, 'theirField-0');
        singerCheck(count(GetEffectStack()) === 1 && GetEffectStack()[0]->CardID === 'KSPb0OSqiu', 'Singing creates paid Song activation');
        singerCheck(GetSong($seat)[0]->FaceUp === 1, 'Completed activation reveals original');
        singerCheck(GetCounterCount(GetPlayerChampion($seat), 'aria') === 10 - CardCost_aria('KSPb0OSqiu'), 'Singing pays printed aria cost');

        singerReset($seat); GetPlayerChampion($seat)->Counters['aria'] = 0;
        $ability($seat);
        singerCheck(count(GetDecisionQueue($seat)) === 0, 'No prompt when unable to pay');
        singerReset($seat); GetPlayerChampion($seat)->Subcards = [];
        $ability($seat);
        singerCheck(count(GetDecisionQueue($seat)) === 0, 'No prompt without Song element');
        singerReset($seat); GetPlayerChampion($seat)->CardID = 'LMyKyVC2O9';
        $ability($seat);
        singerCheck(count(GetDecisionQueue($seat)) === 0, 'No singing without Casella bonus');
        GetPlayerChampion($seat)->Subcards[] = 'PGEOxsS9ns';
        singerCheck(IsCasellaBonusActive($seat), 'Casella in lineage enables bonus');
    }
    singerReset($seat);
    singerCheck(HasFloatingMemory(AddGraveyard($seat,'Q0WjUaH9Gs')), 'Prelude retains Floating Memory');
    singerCheck(HasActiveMemory(AddField($seat,'oBkxedexOT',Owner:$seat,Controller:$seat)), 'Poise retains Active Memory');
}
echo "PASS: $checks singing card checks\n";
