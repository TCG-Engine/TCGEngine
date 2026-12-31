<?php
chdir(dirname(__DIR__, 2));
require 'Core/EngineActionRunner.php';
EngineLoadRootRuntime('GrandArchiveSim');
require_once 'GrandArchiveSim/BotLegalActions.php';
$checks = 0;
function compiledCheck($ok, $label) { global $checks; if(!$ok) throw new RuntimeException($label); ++$checks; }
function compiledClear() { foreach([1,2] as $seat) { $q =& GetDecisionQueue($seat); $q = []; } $s =& GetEffectStack(); $s = []; }
function compiledReset($seat, $champion = 'pLR4sC9lLq') {
    global $playerID;
    InitializeGamestate(); $playerID = $seat; SetTurnPlayer($seat); SetCurrentPhase('MAIN');
    foreach([1,2] as $p) { AddField($p, $champion, Owner:$p, Controller:$p); for($i=0;$i<8;++$i) AddDeck($p, 'ddv1au7t9m'); }
    compiledClear();
}
function compiledAnswer($seat, $type, $choice) {
    $dq = new DecisionQueueController();
    compiledCheck($dq->NextDecision($seat)->Type === $type, 'Expected '.$type);
    $dq->PopDecision($seat); $dq->ExecuteStaticMethods($seat, $choice);
}
function compiledLive($cards) { return count(array_filter($cards, fn($c)=>!$c->removed)); }
foreach([1,2] as $seat) {
    compiledReset($seat);
    $cardActivatedAbilities['pjCEZzADvx:0']($seat);
    compiledAnswer($seat, 'MZMODAL', '0');
    $field = GetField($seat); $token = end($field);
    compiledCheck($token->CardID === 'qzzadf9q1v' && $token->Status === 1, 'Powercell summoned rested');
    compiledCheck(compiledLive(GetBanish($seat)) === 0 && compiledLive(GetMemory($seat)) === 0, 'Token mode does not compile or draw');
    foreach(['Hand','Memory'] as $zone) {
        compiledReset($seat);
        MZAddZone($seat, 'my'.$zone, '8NlodaRGjB');
        AddHand($seat, 'ddv1au7t9m'); AddHand(3-$seat, '8NlodaRGjB');
        compiledCheck(GACompileChoices($seat) === ['my'.$zone.'-0'], 'Only own live Programs offered');
        $cardActivatedAbilities['pjCEZzADvx:0']($seat);
        compiledAnswer($seat, 'MZMODAL', '1');
        compiledAnswer($seat, 'MZCHOOSE', 'my'.$zone.'-0');
        $compiled = GetBanish($seat)[0];
        compiledCheck(GAIsCompiled($compiled), 'Program banished compiled');
        compiledCheck(compiledLive(GetMemory($seat)) === 1, 'Successful compile draws one into memory');
        compiledCheck(compiledLive(GetHand(3-$seat)) === 1, 'Opponent hand unchanged');
        ExpireEffects(); compiledCheck(GAIsCompiled($compiled), 'Compiled status persists across turns');
        compiledCheck(!GACanActivateCompiled($seat, $compiled), 'Cannot afford compiled activation');
        for($i=0;$i<4;++$i) AddHand($seat, 'ddv1au7t9m');
        compiledCheck(GACanActivateCompiled($seat, $compiled), 'Affordable compiled card playable');
        compiledCheck(!GACanActivateCompiled(3-$seat, $compiled), 'Opponent cannot use compiled card');
        compiledCheck(!GACanActivateCompiled($seat, $compiled, true), 'Compiling does not grant fast activation');
        compiledCheck(!CanUseFastOpportunityBanishCard($seat, 'myBanish-0', $compiled), 'Slow compiled card excluded from response window');
        $compiled->Counters['_sealFaceDown'] = 1;
        compiledCheck(!GACanActivateCompiled($seat, $compiled), 'Face-down compiled card cannot activate');
        unset($compiled->Counters['_sealFaceDown']);
        compiledCheck(isset(json_decode(BanishSelectionMetadata($compiled), true)['color']), 'Playable compiled card highlighted');
        $moved = MZMove($seat, 'myBanish-0', 'myHand');
        compiledCheck(empty($moved->Counters['_compiled']), 'Leaving banishment clears status');
        $again = MZMove($seat, 'myHand-'.$moved->mzIndex, 'myBanish');
        compiledCheck(!GAIsCompiled($again), 'Rebanishing does not restore compiled status');
    }
    compiledReset($seat);
    AddHand($seat, 'ddv1au7t9m'); AddHand(3-$seat, '8NlodaRGjB');
    compiledCheck(!GACompileProgram($seat, 'myHand-0') && !GACompileProgram($seat, 'theirHand-0'), 'Reject non-Program and opponent choices');
    $cardActivatedAbilities['pjCEZzADvx:0']($seat);
    compiledAnswer($seat, 'MZMODAL', '1');
    compiledCheck(count(GetDecisionQueue($seat)) === 0 && count(GetMemory($seat)) === 0, 'No Program skips choice and draw');
    AddHand($seat, '8NlodaRGjB');
    $cardActivatedAbilities['pjCEZzADvx:0']($seat);
    compiledAnswer($seat, 'MZMODAL', '1'); GetHand($seat)[1]->Remove();
    compiledAnswer($seat, 'MZCHOOSE', 'myHand-1');
    compiledCheck(count(GetMemory($seat)) === 0 && count(GetBanish($seat)) === 0, 'Departed selection does not draw');
    foreach(['pLR4sC9lLq','38oEAzdP20','sPBk7xPbXw','H7UiwwSLS5'] as $champ) {
        compiledReset($seat, $champ); $gy = AddGraveyard($seat, 'pjCEZzADvx');
        compiledCheck(HasFloatingMemory($gy) === ($champ !== 'H7UiwwSLS5'), 'Floating Memory requires Beatrice');
    }
    compiledReset($seat);
    $fast = AddBanish($seat, 'pjCEZzADvx', Counters:['_compiled'=>1]);
    for($i=0;$i<4;++$i) AddHand($seat, 'ddv1au7t9m');
    compiledCheck(CanUseFastOpportunityBanishCard($seat, 'myBanish-0', $fast), 'Printed fast compiled card offered');
    compiledCheck(in_array('myBanish-0', GetPlayableFastCards($seat), true), 'Response list contains compiled fast card');
    unset($fast->Counters['_compiled']);
    compiledCheck(!CanUseFastOpportunityBanishCard($seat, 'myBanish-0', $fast), 'Ordinary banishment does not grant permission');
    compiledReset($seat);
    AddHand($seat, '8NlodaRGjB'); GACompileProgram($seat, 'myHand-0');
    compiledCheck(ActionMap('myBanish-0') !== 'PLAY' && GAIsCompiled(GetBanish($seat)[0]), 'Unaffordable click preserves compiled card');
    for($i=0;$i<5;++$i) AddHand($seat, 'ddv1au7t9m');
    $legal = GABotLegalActions('compiled-test', $seat);
    compiledCheck(in_array('myBanish-0!FSM!', array_column($legal['actions'], 'cardID'), true), 'Bot can select compiled activation');
    compiledCheck(ActionMap('myBanish-0') === 'PLAY', 'Actual compiled activation starts');
    compiledCheck(GetBanish($seat)[0]->removed && empty(GetBanish($seat)[0]->Counters['_compiled']), 'Actual activation consumes compiled status');
    compiledCheck(count(GetDecisionQueue($seat)) > 0 || count(GetEffectStack()) > 0, 'Actual activation enters normal payment/stack flow');
    for($i=0;$i<3;++$i) {
        $choices = array_values(array_filter(ZoneSearch('myHand'), fn($ref)=>!GetZoneObject($ref)->removed));
        compiledAnswer($seat, 'MZCHOOSE', $choices[0]);
    }
    compiledCheck(compiledLive(GetMemory($seat)) === 3, 'Compiled activation pays full reserve cost');
    foreach([1,2] as $p) { $q =& GetDecisionQueue($p); $q = []; }
    if(count(GetEffectStack())) ResolveTopOfEffectStack();
    compiledCheck(count(array_filter(GetField($seat), fn($c)=>!$c->removed && $c->CardID === '8NlodaRGjB')) === 1, 'Compiled ally resolves onto field');

}
echo "Compiled cards: $checks checks passed\n";
