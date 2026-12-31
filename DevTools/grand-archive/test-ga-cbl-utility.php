<?php
require __DIR__.'/test-ga-cbl-defense.php';
$utilityBefore=$checks;
function utilityIDs($zone){return array_values(array_map(fn($o)=>$o->CardID,array_filter($zone,fn($o)=>!$o->removed)));}
foreach([1,2] as $seat) {
    spellSetup($seat);$synth=autoField($seat,'mgeEMYGbOW');$synth2=autoField($seat,'mgeEMYGbOW');
    autoCheck(GlobalEffectCount($seat,'mgeEMYGbOW')===2,'Each Synthesizer Enter creates a discount');
    $card=AddHand($seat,'Q0WjUaH9Gs');
    autoCheck(ApplyGeneratedReserveLikeCostModifiers($seat,$card,10,'activate')===6,'Synthesizer discounts stack');
    autoCheck(ApplyGeneratedReserveLikeCostModifiers($seat,$card,10,'activate')===6,'Cost preview does not consume discounts');
    autoCheck(ApplyGeneratedReserveLikeCostModifiers(3-$seat,$card,10,'activate')===10,'Synthesizer does not discount opponent cards');
    DispatchMacroListeners('CardActivationDeclared',$seat,['cardID'=>'PMJo2iOXhe','element'=>'NORM','type'=>'ACTION','targets'=>'{}'],['Field','GlobalEffects']);
    autoCheck(GlobalEffectCount($seat,'mgeEMYGbOW')===2,'Non-Harmony activation does not consume Synthesizer');
    DispatchMacroListeners('CardActivationDeclared',$seat,['cardID'=>'Q0WjUaH9Gs','element'=>'WATER','type'=>'ACTION','targets'=>'{}'],['Field','GlobalEffects']);
    autoCheck(autoLive(GetGlobalEffects($seat))===0,'First qualifying activation consumes all Synthesizer effects '.json_encode(GetGlobalEffects($seat)));
    autoCheck(ApplyGeneratedReserveLikeCostModifiers($seat,$card,10,'activate')===10,'Later activations receive no spent discount');

    spellSetup($seat);$old=AddGraveyard($seat,'6xrqJvMjHX');AddGraveyard($seat,'ddv1au7t9m');AddGraveyard($seat,'PMJo2iOXhe');AddGraveyard(3-$seat,'ddv1au7t9m');
    $source=AddGraveyard($seat,'6xrqJvMjHX');GAMarkResolvingAction($seat,$source);$top=utilityIDs(GetDeck($seat));spellCast($seat,'6xrqJvMjHX');
    $deck=utilityIDs(GetDeck($seat));autoCheck(array_slice($deck,0,count($top))===$top,'Nostalgia preserves existing deck order');
    $bottom=array_slice($deck,count($top));sort($bottom);$expected=['6xrqJvMjHX','ddv1au7t9m','PMJo2iOXhe'];sort($expected);
    autoCheck($bottom===$expected,'Nostalgia returns all actual graveyard cards including older copy');
    autoCheck(utilityIDs(GetBanish($seat))===['6xrqJvMjHX'] && autoLive(GetGraveyard($seat))===0,'Nostalgia banishes resolving copy only');
    autoCheck(autoLive(GetGraveyard(3-$seat))===1,'Nostalgia does not affect opponent graveyard');
    autoCheck(GetEphemerateCost($seat,'6xrqJvMjHX')===6,'Nostalgia Ephemerate costs six');
    spellSetup($seat);AddGraveyard($seat,'1cFzG361bX');spellCast($seat,'1cFzG361bX');
    autoCheck(autoLive(GetBanish($seat))===0 && autoLive(GetGraveyard($seat))===1,'Ward without a resolving graveyard copy never banishes an older copy');
    spellSetup($seat);autoField($seat,'9w0ejcyuvu');AddGraveyard($seat,'6xrqJvMjHX');AddHand($seat,'6xrqJvMjHX');
    DecisionQueueController::StoreVariable('peerDepthsIgnoreElement','YES');DoActivateCard($seat,'myHand-0',true);(new DecisionQueueController())->ExecuteStaticMethods($seat,'-');
    autoCheck(autoLive(GetBanish($seat))===1 && autoLive(GetGraveyard($seat))===0,'Nostalgia actual activation banishes itself');
    autoCheck(in_array('6xrqJvMjHX',utilityIDs(GetDeck($seat)),true),'Nostalgia actual activation recycles older copy');

    foreach([false,true] as $stolen) {
        spellSetup($seat);$item=autoField($seat,'qCz3qp0VOw');$item->Owner=$stolen?3-$seat:$seat;
        autoCheck(in_array($item->GetMzID(),GACBLRefundTargets(),true),'Refund can target controlled VelTech item');
        spellDeclare('object',[$item->GetMzID()]);spellCast($seat,'MIcxwGaBte');
        autoCheck($item->removed,'Refund removes object from field');
        autoCheck(autoLive(GetMemory($seat))===($stolen?1:2) && autoLive(GetMemory(3-$seat))===($stolen?1:0),'Refund returns to owner and draws for caster '.json_encode([$stolen,utilityIDs(GetMemory($seat)),utilityIDs(GetMemory(3-$seat))]));
    }
    foreach([false,true] as $banish) {
        spellSetup($seat);$ally=autoField(3-$seat,'dmODHttWk6');$human=autoField($seat,'BoQUtdry1C');
        autoCheck(!in_array($human->GetMzID(),GACBLNonHumanTargets(),true),'Bubble excludes Humans');
        AddGraveyard($seat,'aLKqGP0Fjc');spellDeclare('ally',[$ally->GetMzID()]);spellCast($seat,'kGaxiRLwUA');
        autoCheck(GetCounterCount($ally,'buff')===1,'Bubble gives first buff before optional choice');
        autoAnswer($seat,'MZMAYCHOOSE',$banish?'myGraveyard-0':'-');
        autoCheck(GetCounterCount($ally,'buff')===($banish?2:1) && autoLive(GetMemory($seat))===intval($banish),'Bubble optional payment gives second buff and draw');
    }
    foreach([0,1,2] as $count) {
        spellSetup($seat);$allies=[];for($i=0;$i<$count;++$i){$a=autoField(3-$seat,'BoQUtdry1C');AddTurnEffect($a->GetMzID(),'OMNISHROUD');$allies[]=$a;}
        spellCast($seat,'8ItoFYQW4T');
        if($count)autoAnswer(3-$seat,'MZCHOOSE','myField-1');
        autoCheck(autoLive(GetMemory($seat))===intval($count===0),'Blood Offering only draws if no sacrifice');
        autoCheck(count(array_filter($allies,fn($a)=>$a->removed))===min(1,$count),'Opponent chooses one sacrifice regardless of Omnishroud');
    }
    foreach([false,true] as $bonus) foreach([false,true] as $basic) {
        spellSetup($seat,3,$bonus?CardClasses('5780RvRwiz'):'NONE');if($basic)GetPlayerChampion($seat)->Subcards=['tafqldAGRF'];
        $ciacco=AddField($seat,'5780RvRwiz',Owner:$seat,Controller:$seat);
        autoCheck(GetCounterCount($ciacco,'buff')===intval($bonus&&!$basic),'Ciacco needs class bonus and no basic lineage');
        autoCheck(HasVigor($ciacco),'Ciacco always has Vigor');
        autoCheck(HasAmbush($ciacco,GetField($seat))===$bonus,'Ciacco Ambush requires class bonus');
    }
    foreach([false,true] as $stealth) {
        spellSetup($seat);$attacker=autoField($seat,'D2Wl4SJnPZ');$other=autoField($seat,'D2Wl4SJnPZ');$defender=autoField(3-$seat,'BoQUtdry1C');
        if($stealth)AddTurnEffect($defender->GetMzID(),'STEALTH');$base=ObjectCurrentPower($attacker);StoreCombatAttackerState($attacker->GetMzID(),$seat);StoreCombatTargetState($defender->GetMzID(),$seat);
        autoCheck(ObjectCurrentPower($attacker)===$base+intval($stealth),'Limpid gets power while attacking stealth');
        autoCheck(ObjectCurrentPower($other)===$base,'Other Limpid copy receives no combat bonus');
        autoCheck(HasTrueSight($attacker),'Limpid has True Sight');ClearCombatAttackerState();
        autoCheck(ObjectCurrentPower($attacker)===$base,'Limpid combat bonus ends');
    }
}
echo 'CBL utility: '.($checks-$utilityBefore)." additional checks passed.\n";
