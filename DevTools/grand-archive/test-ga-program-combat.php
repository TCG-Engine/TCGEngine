<?php
require __DIR__.'/test-ga-program-links.php';
$before=$checks;
function combatProgram($seat,$id,$host) {
    $p=AddField($seat,$id,Owner:$seat,Controller:$seat); programClear();
    CreateAllyLink($seat,$p->GetMzID(),$host->GetMzID()); return $p;
}
function programAttack($host) { BeginTriggeredAbilityBatch(); GAProgramAttackEvents($host); EndTriggeredAbilityBatch(); }
foreach([1,2] as $seat) foreach([$seat,3-$seat] as $owner) {
    foreach(['zoDaUUR3HC'=>[1,0],'2wvg8TAwkz'=>[3,0],'yj9Aynrrzm'=>[3,3]] as $id=>$stats) {
        programReset($seat);$host=programAlly($owner);$base=[ObjectCurrentPower($host),ObjectCurrentHP($host)];
        $p=combatProgram($seat,$id,$host);
        programCheck(ObjectCurrentPower($host)===$base[0]+$stats[0] && ObjectCurrentHP($host)===$base[1]+$stats[1],'Program stats both controllers');
        AddTurnEffect($p->GetMzID(),'NO_ABILITIES');
        programCheck(ObjectCurrentPower($host)===$base[0] && ObjectCurrentHP($host)===$base[1],'Suppression removes stats');
    }
    foreach([true,false] as $pay) {
        programReset($seat);$host=programAlly($owner);$p=combatProgram($seat,'zoDaUUR3HC',$host);
        $cell=AddField($seat,'qzzadf9q1v',Owner:$seat,Controller:$seat);programClear();$host->Status=1;
        programAttack($host);
        programAnswer($seat,'MZMAYCHOOSE',$pay?$cell->GetMzID():'PASS');
        $ref=FindFieldMzByUniqueID($host->UniqueID);$host=GetZoneObject($ref);
        programCheck($host->Status===($pay?2:1),'Awaken wakes only after payment');
        programClear();$host->Status=1;programAttack($host);
        programCheck(empty(GetDecisionQueue($seat)),'Awaken only on first attack even when declined');
    }
    programReset($seat);$host=programAlly($owner);programAttack($host);programClear();
    $p=combatProgram($seat,'zoDaUUR3HC',$host);AddField($seat,'qzzadf9q1v',Owner:$seat,Controller:$seat);programClear();programAttack($host);
    programCheck(empty(GetDecisionQueue($seat)),'Link after first attack does not trigger Awaken');
    $host->TurnEffects=[];programAttack($host);
    programAnswer($seat,'MZMAYCHOOSE','PASS');

    programReset($seat);$host=programAlly($owner);$p=combatProgram($seat,'ZJAzPDXr3F',$host);
    $p2=combatProgram(3-$seat,'Y0RA2t3NCh',$host);$p3=combatProgram($seat,'Y0RA2t3NCh',$host);
    $base=ObjectCurrentPower($host);DecisionQueueController::StoreVariable('mzID',$p->GetMzID());$enterAbilities['ZJAzPDXr3F:0']($seat);
    programCheck(ObjectCurrentPower($host)===$base+3,'Blitz counts individual links including identical Programs');
    $uid=$host->UniqueID;DoSacrificeFighter($seat,$p->GetMzID());programClear();
    GAProgramEndEvents(3-$seat);programCheck(FindFieldMzByUniqueID($uid)!=='','Blitz waits for controller end');
    GAProgramEndEvents($seat);programCheck((FindFieldMzByUniqueID($uid)==='')===($seat===$owner),'Blitz delayed sacrifice persists without Program, only own host');

    programReset($seat);$host=programAlly($owner);$host->Counters['_overrides']['life']=20;
    $p=combatProgram($seat,'2wvg8TAwkz',$host);$other=programAlly(3-$owner);$other->Counters['_overrides']['life']=20;
    $champ1=GetPlayerChampion(1);$champ2=GetPlayerChampion(2);$hostUID=$host->UniqueID;
    programAttack($host);
    programCheck($champ1->Damage===2 && $champ2->Damage===2,'Overheat damages both champions');
    programCheck($host->Damage===2 && $other->Damage===2,'Overheat damages attacker and other ally');
    programClear();AddTurnEffect($host->GetMzID(),'NO_ABILITIES');programAttack($host);
    programCheck($champ1->Damage===2,'Suppressed host loses granted On Attack');

    programReset($seat);$host=programAlly($owner);$p=combatProgram($seat,'C6uWRWrnHL',$host);
    $c1=GetPlayerChampion(1);$c2=GetPlayerChampion(2);DoAllyDestroyed($seat,$host->GetMzID());
    programCheck($c1->Damage===4 && $c2->Damage===4,'Granted On Death survives link removal and damages both champions');
    programReset($seat);$host=programAlly($owner);$p=combatProgram($seat,'C6uWRWrnHL',$host);AddTurnEffect($host->GetMzID(),'NO_ABILITIES');
    $c1=GetPlayerChampion(1);DoAllyDestroyed($seat,$host->GetMzID());programCheck($c1->Damage===0,'Suppressed host loses granted death ability');

    programReset($seat);$host=programAlly($owner);$p=combatProgram($seat,'Z3ivKhePTu',$host);$target=programAlly(3-$owner);
    $target->Counters['bulwark']=1;DecisionQueueController::StoreVariable('CombatAttacker','myField-1');
    DecisionQueueController::StoreVariable('CombatAttackerUniqueID',strval($host->UniqueID));
    DecisionQueueController::StoreVariable('CombatTargetUniqueID',strval($target->UniqueID));
    OnDealDamage($owner,$host->GetMzID(),$target->GetMzID(),1);
    programCheck($target->Damage===1 && GetCounterCount($target,'bulwark')===1,'Force combat damage bypasses prevention without spending it');
    AddTurnEffect($p->GetMzID(),'NO_ABILITIES');OnDealDamage($owner,$host->GetMzID(),$target->GetMzID(),1);
    programCheck($target->Damage===1 && GetCounterCount($target,'bulwark')===0,'Suppressed Force permits prevention');
}
foreach([1,2] as $seat) {
    foreach(['Z3ivKhePTu','C6uWRWrnHL'] as $id) {
        programReset($seat);$c=AddHand($seat,$id);
        programCheck(PreviewActivateReserveCost($seat,$c)===CardCost_reserve($id)-1,'Class bonus reduces reserve by one');
        GetPlayerChampion($seat)->CardID='H7UiwwSLS5';
        programCheck(PreviewActivateReserveCost($seat,$c)===CardCost_reserve($id),'No class bonus no discount');
    }
    foreach([true,false] as $pay) {
        programReset($seat);$host=programAlly($seat);$essence=AddField($seat,'9WQZUGyMDr',Owner:$seat,Controller:$seat);programClear();
        AddHand($seat,'yj9Aynrrzm');for($i=0;$i<5;++$i)AddHand($seat,'ddv1au7t9m');
        programCheck(ActionMap('myHand-0')==='PLAY','Scale starts activation');
        programAnswer($seat,'MZCHOOSE',$host->GetMzID());
        programAnswer($seat,'MZMODAL',$pay?'0':'1');
        if($pay) programAnswer($seat,'MZCHOOSE',$essence->GetMzID());
        if(!$pay) for($i=0;$i<CardCost_reserve('yj9Aynrrzm');++$i) {
            $choices=array_values(array_filter(ZoneSearch('myHand'),fn($r)=>!GetZoneObject($r)->removed));
            programAnswer($seat,'MZCHOOSE',$choices[0]);
        }
        programCheck(count(array_filter(GetMemory($seat),fn($o)=>!$o->removed))===($pay?0:CardCost_reserve('yj9Aynrrzm')),'Scale alternate versus normal reserve');
        programCheck((FindFieldMzByUniqueID($essence->UniqueID)==='')===$pay,'Scale sacrifices only when chosen');
    }
    programReset($seat);$host=programAlly($seat);$p=combatProgram($seat,'C6uWRWrnHL',$host);
    programCheck(!CanActivateAbility($seat,$p->GetMzID(),0),'Selfdestruct needs two reserve');
    AddHand($seat,'ddv1au7t9m');AddHand($seat,'ddv1au7t9m');
    programCheck(CanActivateAbility($seat,$p->GetMzID(),0),'Selfdestruct payable when awake');
    $uid=$host->UniqueID;ActivateAbility($seat,$p->GetMzID(),0);
    programCheck($p->Status===1,'Selfdestruct rests as cost');
    for($i=0;$i<2;++$i) {
        $choices=array_values(array_filter(ZoneSearch('myHand'),fn($r)=>!GetZoneObject($r)->removed));
        programAnswer($seat,'MZCHOOSE',$choices[0]);
    }
    programCheck(FindFieldMzByUniqueID($uid)==='','Selfdestruct activation destroys host');
    programCheck(GetPlayerChampion(1)->Damage===4 && GetPlayerChampion(2)->Damage===4,'Selfdestruct activation fires granted death damage');
}
// Exercise declaration, reserve payment, stack resolution and loss of the chosen host.
foreach([1,2] as $seat) foreach(['zoDaUUR3HC','ZJAzPDXr3F','Z3ivKhePTu','2wvg8TAwkz','yj9Aynrrzm','C6uWRWrnHL'] as $id) foreach([false,true] as $depart) {
    programReset($seat);$host=programAlly(3-$seat);$twin=programAlly(3-$seat);programClear();
    $card=AddHand($seat,$id);$cost=PreviewActivateReserveCost($seat,$card);
    for($i=0;$i<7;++$i)AddHand($seat,'ddv1au7t9m');
    AddHand(3-$seat,'KSPb0OSqiu');for($i=0;$i<3;++$i)AddHand(3-$seat,'ddv1au7t9m');
    programCheck(ActionMap('myHand-0')==='PLAY','Combat Program starts real activation');
    programAnswer($seat,'MZCHOOSE',$host->GetMzID());
    for($i=0;$i<$cost;++$i) {
        $refs=array_values(array_filter(ZoneSearch('myHand'),fn($r)=>!GetZoneObject($r)->removed));
        programAnswer($seat,'MZCHOOSE',$refs[0]);
    }
    programCheck(count(array_filter(GetMemory($seat),fn($o)=>!$o->removed))===$cost,'Actual Program cost paid');
    if($depart)$host->Remove();
    foreach([1,2] as $p){$q=&GetDecisionQueue($p);$q=[];}
    ResolveTopOfEffectStack();
    $live=array_values(array_filter(GetField($seat),fn($o)=>!$o->removed && $o->CardID===$id));
    programCheck(count($live)===($depart?0:1),'Combat Program needs its original target');
    if(!$depart)programCheck(GAProgramLinkedAlly($live[0])===$host,'Actual resolution retains host identity');
    programCheck(empty($twin->Subcards),'Same-name twin never substitutes');
}
foreach([1,2] as $seat) {
    programReset($seat);$host=programAlly($seat);$p=combatProgram($seat,'2wvg8TAwkz',$host);
    OnAttackTrigger($seat,$host->GetMzID());
    programCheck(GetPlayerChampion(1)->Damage===2 && GetPlayerChampion(2)->Damage===2,'Real combat hook dispatches granted On Attack');
    programReset($seat);$host=programAlly($seat);$p=combatProgram($seat,'zoDaUUR3HC',$host);
    $freeze=combatProgram($seat,'cwoVi9Ux6I',$host);$cell=AddField($seat,'qzzadf9q1v',Owner:$seat,Controller:$seat);programClear();$host->Status=1;
    programAttack($host);programAnswer($seat,'MZMAYCHOOSE',$cell->GetMzID());
    programCheck($host->Status===1,'Awaken respects Freeze wake restriction');
    programReset($seat);$host=programAlly($seat);$p=combatProgram($seat,'C6uWRWrnHL',$host);
    $p2=combatProgram(3-$seat,'C6uWRWrnHL',$host);DoAllyDestroyed($seat,$host->GetMzID());
    // Simultaneous granted abilities can require an order choice.
    $dq=new DecisionQueueController();
    if(($dq->NextDecision($seat)->Type ?? '')==='MZMODAL')programAnswer($seat,'MZMODAL','0');
    while(count(GetEffectStack())) { foreach([1,2] as $p){$q=&GetDecisionQueue($p);$q=[];} ResolveTopOfEffectStack(); }
    programCheck(GetPlayerChampion(1)->Damage===8 && GetPlayerChampion(2)->Damage===8,'Two linked grants each trigger once');
}
foreach([1,2] as $seat) {
    foreach(['2wvg8TAwkz','C6uWRWrnHL'] as $id) {
        programReset($seat);$host=programAlly($seat);$p=combatProgram($seat,$id,$host);AddTurnEffect($p->GetMzID(),'NO_ABILITIES');
        if($id==='2wvg8TAwkz')programAttack($host);else DoAllyDestroyed($seat,$host->GetMzID());
        programCheck(GetPlayerChampion(1)->Damage===0 && GetPlayerChampion(2)->Damage===0,'Suppressed Program grants no damage trigger');
    }
    programReset($seat);$host=programAlly($seat);$p=combatProgram($seat,'zoDaUUR3HC',$host);
    $cell=AddField($seat,'qzzadf9q1v',Owner:$seat,Controller:$seat);programClear();$host->Status=1;
    DecisionQueueController::StoreVariable('ResolvingEffectStack','YES');programAttack($host);
    DoSacrificeFighter($seat,$p->GetMzID());DecisionQueueController::ClearVariable('ResolvingEffectStack');
    ResolveTopOfEffectStack();programAnswer($seat,'MZMAYCHOOSE',$cell->GetMzID());
    programCheck($host->Status===2,'Already-triggered Awaken survives loss of Program');
    programReset($seat);$host=programAlly($seat);$p=combatProgram($seat,'ZJAzPDXr3F',$host);
    DecisionQueueController::StoreVariable('mzID',$p->GetMzID());$enterAbilities['ZJAzPDXr3F:0']($seat);
    $uid=$host->UniqueID;$host->Remove();$twin=programAlly($seat);programClear();GAProgramEndEvents($seat);
    programCheck(!$twin->removed,'Blitz delayed sacrifice cannot destroy a replacement ally');
    programReset($seat);$host=programAlly($seat);$essence=AddField($seat,'9WQZUGyMDr',Owner:$seat,Controller:$seat);programClear();
    $scale=AddHand($seat,'yj9Aynrrzm');
    programCheck(!ActivationAffordabilityRefused($seat,$scale,false),'Scale payable with Essence and no reserve cards');
    GetPlayerChampion($seat)->CardID='H7UiwwSLS5';
    programCheck(ActivationAffordabilityRefused($seat,$scale,false),'Scale alternative requires Beatrice Bonus');
}
echo 'Program combat: '.($checks-$before)." additional checks passed\n";
