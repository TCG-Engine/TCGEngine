<?php
require __DIR__.'/test-ga-cbl-utility.php';
$performersBefore=$checks;
foreach([1,2] as $seat) {
    foreach([false,true] as $free) {
        spellSetup($seat);autoField($seat,'9w0ejcyuvu');$champ=GetPlayerChampion($seat);AddTurnEffect($champ->GetMzID(),'PREVENT_ALL_10');
        AddHand($seat,'cwpAUBSxIr');for($i=0;$i<4;++$i)AddHand($seat,'ddv1au7t9m');
        ActivateCard($seat,'myHand-0',$free);autoCheck($champ->Damage===4,'Insight pays unpreventable damage before resolution even for free activation');
        autoCheck(in_array('PREVENT_ALL_10',$champ->TurnEffects),'Insight cost leaves prevention unused');
        $cost=$free?0:CardCost_reserve('cwpAUBSxIr');
        (new DecisionQueueController())->ExecuteStaticMethods($seat,'-');
        for($i=0;$i<$cost;++$i)autoAnswer($seat,'MZCHOOSE',array_values(array_filter(ZoneSearch('myHand'),fn($r)=>!GetZoneObject($r)->removed))[0]);
        autoCheck(autoLive(GetHand($seat))===6-$cost,'Insight draws two only after paying costs '.json_encode([$free,$cost,utilityIDs(GetHand($seat)),utilityIDs(GetMemory($seat)),count(GetDeck($seat)),GetDecisionQueue($seat),GetEffectStack()]));
    }
    spellSetup($seat);autoField($seat,'9w0ejcyuvu');$champ=GetPlayerChampion($seat);$champ->Damage=ObjectCurrentHP($champ)-3;
    AddHand($seat,'cwpAUBSxIr');DoActivateCard($seat,'myHand-0',true);
    autoCheck(intval(DecisionQueueController::GetVariable('GAMEOVER_WINNER'))===3-$seat,'Lethal Insight additional cost ends game');
    foreach([0,1,4] as $songs) foreach([false,true] as $harmonize) {
        spellSetup($seat);for($i=0;$i<$songs;++$i)AddSong($seat,'REWb9iR49h',FaceUp:1);AddSong($seat,'REWb9iR49h',FaceUp:0);
        $deck=&GetDeck($seat);$deck=[];for($i=0;$i<8;++$i)AddDeck($seat,'cwpAUBSxIr');
        AddHand($seat,'ddv1au7t9m');AddGraveyard($seat,'cwpAUBSxIr');
        if($harmonize)SetMacroTurnIndex(json_encode(['CardActivated'=>[$seat=>['Q0WjUaH9Gs'=>1]]]));
        $target=GetPlayerChampion(3-$seat);AddTurnEffect($target->GetMzID(),'OMNISHROUD');
        spellCast($seat,'hfIIFxwfct');
        autoCheck(autoLive(GetHand($seat))===1+$songs,'Ballad draws Song count before discard');
        if($songs)autoAnswer($seat,'MZMULTICHOOSE',implode('&',array_slice(ZoneSearch('myHand'),1,$songs)));
        autoCheck(autoLive(GetHand($seat))===1,'Ballad discards exact Song count');
        autoCheck($target->Damage===($harmonize?3+$songs:0),'Ballad Harmonize counts newly discarded fire cards and does not target');
    }
    foreach([0,3,4,6] as $songs) {
        spellSetup($seat);for($i=0;$i<$songs;++$i)AddSong($seat,'REWb9iR49h',FaceUp:1);AddSong(3-$seat,'REWb9iR49h',FaceUp:1);
        $escort=autoField($seat,'ViDRrVWcVQ');$base=CardPower($escort->CardID);
        autoCheck(ObjectCurrentPower($escort)===$base+($songs>=4?3:0),'Escort power threshold');
        autoCheck(HasVigor($escort)===($songs>=4),'Escort Vigor threshold');
        autoCheck(HasIntercept($escort)&&HasSteadfast($escort)&&GetRetortValue($escort)===7,'Escort retains Intercept Steadfast Retort 7');
        AddTurnEffect($escort->GetMzID(),'NO_ABILITIES');autoCheck(!HasVigor($escort)&&ObjectCurrentPower($escort)===$base,'Suppression removes Escort bonuses');
    }
    foreach([false,true] as $accept) {
        spellSetup($seat);AddMemory($seat,'ddv1au7t9m');AddMemory($seat,'PMJo2iOXhe');$escort=autoField($seat,'ViDRrVWcVQ');
        DoAllyDestroyed($seat,$escort->GetMzID());autoAnswer($seat,'YESNO',$accept?'YES':'NO');
        autoCheck(autoLive(GetMemory($seat))===($accept?1:2) && autoLive(GetHand($seat))===intval($accept),'Escort death optionally banishes random memory then draws');
        autoCheck(autoLive(GetBanish($seat))===intval($accept),'Escort banishes exactly one on acceptance');
    }
    foreach([false,true] as $casella) {
        spellSetup($seat);if($casella)GetPlayerChampion($seat)->CardID='H7UiwwSLS5';
        $source=AddField($seat,'ZYkNhg6xoU',Owner:$seat,Controller:$seat);
        $copies=array_values(array_filter(GetField($seat),fn($o)=>!$o->removed && $o->CardID==='ZYkNhg6xoU'));
        autoCheck(count($copies)===($casella?3:1),'Concertgoers summons exactly two copies with Casella bonus');
        autoCheck(count(array_filter($copies,'IsTokenObject'))===($casella?2:0),'Concertgoers copies are tokens and do not recurse');
        if($casella){DoAllyDestroyed($seat,$copies[1]->GetMzID());autoCheck(!in_array('ZYkNhg6xoU',utilityIDs(GetGraveyard($seat)),true),'Concertgoers token ceases on leaving field');}
    }
    spellSetup($seat);GetPlayerChampion($seat)->CardID='H7UiwwSLS5';DecisionQueueController::StoreVariable('ResolvingEffectStack','YES');
    $source=AddField($seat,'ZYkNhg6xoU',Owner:$seat,Controller:$seat);DoAllyDestroyed($seat,$source->GetMzID());
    DecisionQueueController::ClearVariable('ResolvingEffectStack');ResolveTopOfEffectStack();
    autoCheck(count(array_filter(GetField($seat),fn($o)=>!$o->removed&&$o->CardID==='ZYkNhg6xoU'))===2,'Concertgoers trigger uses last known non-token status after source leaves');
}
foreach([1,2] as $seat) {
    spellSetup($seat);autoField($seat,'9w0ejcyuvu');
    $oldDamageAbility=$dealDamageAbilities['sPBk7xPbXw:0'] ?? null;
    $dealDamageAbilities['sPBk7xPbXw:0']=function($player){AddGlobalEffects($player,'CBL_TEST_DAMAGE_TRIGGER');};
    AddHand($seat,'cwpAUBSxIr');for($i=0;$i<4;++$i)AddHand($seat,'ddv1au7t9m');ActivateCard($seat,'myHand-0',false);
    autoCheck(GlobalEffectCount($seat,'CBL_TEST_DAMAGE_TRIGGER')===0,'Damage-cost triggers wait for reserve payment');
    for($i=0;$i<4;++$i)autoAnswer($seat,'MZCHOOSE',array_values(array_filter(ZoneSearch('myHand'),fn($r)=>!GetZoneObject($r)->removed))[0]);
    autoCheck(GlobalEffectCount($seat,'CBL_TEST_DAMAGE_TRIGGER')===1,'Damage-cost trigger resolves after complete activation');
    if($oldDamageAbility===null)unset($dealDamageAbilities['sPBk7xPbXw:0']);else $dealDamageAbilities['sPBk7xPbXw:0']=$oldDamageAbility;
}
echo 'CBL performers: '.($checks-$performersBefore)." additional checks passed.\n";
