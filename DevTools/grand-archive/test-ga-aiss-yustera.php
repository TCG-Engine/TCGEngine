<?php
chdir(dirname(__DIR__,2));
require 'Core/EngineActionRunner.php';
EngineLoadRootRuntime('GrandArchiveSim');
$checks=0;
function aissCheck($ok,$label) { global $checks; if(!$ok) throw new RuntimeException($label); ++$checks; }
function aissReset($seat) {
    global $playerID;
    InitializeGamestate(); $playerID=$seat; SetTurnPlayer($seat); SetCurrentPhase('MAIN');
    foreach([1,2] as $p) {
        $champ=AddField($p,'H7UiwwSLS5',Owner:$p,Controller:$p);
        $champ->Subcards=['LMyKyVC2O9']; $champ->Counters=['aria'=>10];
        $q=&GetDecisionQueue($p); $q=[];
        SetShortcutPreferencesState($p,['holdPriority'=>true]);
    }
    $stack=&GetEffectStack(); $stack=[];
}
foreach([1,2] as $seat) {
    foreach([0,7,8] as $influence) foreach([0,6,7] as $allyPosition) {
        aissReset($seat);
        for($i=0;$i<$influence;++$i) { if($i%2) AddMemory($seat,'ddv1au7t9m'); else AddHand($seat,'ddv1au7t9m'); }
        for($i=0;$i<9;++$i) AddDeck($seat,$i===$allyPosition?'BoQUtdry1C':'ddv1au7t9m');
        $before=count(GetHand($seat));
        $cardActivatedAbilities['494zcdJQbw:0']($seat);
        $found=$influence<=7 && $allyPosition<7;
        aissCheck(count(GetHand($seat))===$before+intval($found),'Influence and seventh-card boundary');
        aissCheck(count(GetDeck($seat))===9-intval($found),'Scavenge preserves misses');
        aissCheck(count(GetMemory($seat))===intdiv($influence,2),'Scavenge puts ally in hand, not memory');
        aissCheck(count(GetHand(3-$seat))===0,'Opponent hand unaffected');
        if($found) aissCheck(GetHand($seat)[$before]->CardID==='BoQUtdry1C','Correct ally found');
    }
    aissReset($seat);
    $cardActivatedAbilities['494zcdJQbw:0']($seat);
    aissCheck(count(GetHand($seat))===0,'Empty deck safe');
    $ally=AddHand($seat,'BoQUtdry1C'); $action=AddHand($seat,'ddv1au7t9m');
    $base=CalculateActivationReserveCost($seat,$ally,true);
    $actionBase=CalculateActivationReserveCost($seat,$action,true);
    $premiereAbilities['494zcdJQbw:0']($seat);
    for($i=0;$i<3;++$i) aissCheck(CalculateActivationReserveCost($seat,$ally,true)===max(0,$base-2),'Cost previews receive discount');
    aissCheck(GlobalEffectCount($seat,'494zcdJQbw')===1,'Previews do not consume');
    aissCheck(CalculateActivationReserveCost($seat,$action,false)===$actionBase,'Non-ally unchanged');
    aissCheck(GlobalEffectCount($seat,'494zcdJQbw')===1,'Non-ally does not consume');
    $other=AddHand(3-$seat,'BoQUtdry1C');
    aissCheck(CalculateActivationReserveCost(3-$seat,$other,true)===$base,'Opponent does not receive discount');
    aissCheck(CalculateActivationReserveCost($seat,$ally,false)===max(0,$base-2),'Committed cost discounted');
    aissCheck(GlobalEffectCount($seat,'494zcdJQbw')===0,'Committed cost consumes discount');
    aissCheck(CalculateActivationReserveCost($seat,$ally,true)===$base,'Following ally pays ordinary cost');
    $premiereAbilities['494zcdJQbw:0']($seat); $premiereAbilities['494zcdJQbw:0']($seat);
    aissCheck(CalculateActivationReserveCost($seat,$ally,false)===max(0,$base-4),'Independent discounts stack on next ally');
    aissCheck(GlobalEffectCount($seat,'494zcdJQbw')===0,'All stacked discounts consumed');
    $premiereAbilities['494zcdJQbw:0']($seat); ExpireEffects(true);
    aissCheck(GlobalEffectCount($seat,'494zcdJQbw')===0,'Unused discount expires at end of turn');

    aissReset($seat);
    foreach([1,2] as $p) for($i=0;$i<5;++$i) AddHand($p,'ddv1au7t9m');
    foreach([1,2] as $p) AddHand($p,'KSPb0OSqiu');
    AddSong($seat,'494zcdJQbw',FaceUp:0);
    aissCheck(GASingSong($seat,'mySong-0'),'Actual singing begins');
    $customDQHandlers['EffectStackOpportunity']($seat,[],'-');
    aissCheck(count(GetEffectStack())===2 && GetEffectStack()[1]->TriggerType==='PREMIERE','First singing creates independent Premiere');
    foreach([1,2] as $p) { $q=&GetDecisionQueue($p); $q=[]; }
    ResolveTopOfEffectStack();
    aissCheck(GlobalEffectCount($seat,'494zcdJQbw')===1,'Actual Premiere creates discount');
    aissCheck(NegateCardActivation(3-$seat,'EffectStack-0'),'Song can be negated separately');
    aissCheck(GlobalEffectCount($seat,'494zcdJQbw')===1,'Negating Song does not undo Premiere');
}
echo "PASS: $checks Aiss Yustera checks\n";
