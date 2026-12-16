<?php
require __DIR__.'/test-ga-cbl-automatons.php';
$before=$checks;
function supportResolve(){autoClearQueues();if(count(GetEffectStack()))ResolveTopOfEffectStack();}
function autoClearQueues(){foreach([1,2] as $p){$q=&GetDecisionQueue($p);$q=[];}}
function supportMacro($table,$id,$seat,$ref){DecisionQueueController::StoreVariable('mzID',$ref);$GLOBALS[$table][$id.':0']($seat);}
foreach([1,2] as $seat){
    foreach([$seat,3-$seat] as $owner){
        autoReset($seat);$host=autoField($owner,'BoQUtdry1C');$p=autoLink($seat,'30bJo25MTk',$host);
        autoCheck(PropertyContains(EffectiveCardSubtypes($host),'AUTOMATON'),'Processor grants Automaton across controllers');
        autoCheck(in_array($host->GetMzID(),GAProgramLinkTargets(),true),'Processor host qualifies for Programs');
        $prog=autoLink($seat,'L3BdN3gCiF',$host);$progUID=$prog->UniqueID;
        DoSacrificeFighter($seat,$p->GetMzID());GACheckProgramLinks();autoCheck(!PropertyContains(EffectiveCardSubtypes($host),'AUTOMATON'),'Processor subtype ends on departure');
        autoCheck(FindFieldMzByUniqueID($progUID)==='','Automaton-only link breaks when Processor leaves');
    }
    autoReset($seat);$core=autoField($seat,'BWuKDfyzNH');DoSacrificeFighter($seat,$core->GetMzID());autoCheck(GlobalEffectCount($seat,'CBL_CAPACITOR')===1,'Capacitor sacrifice queues entry replacement');
    autoField($seat,'BoQUtdry1C');autoCheck(GlobalEffectCount($seat,'CBL_CAPACITOR')===1,'Non-Automaton does not consume Capacitor');
    GACBLSummonGroup($seat,'dmODHttWk6',2);$bots=array_values(array_filter(GetField($seat),fn($o)=>!$o->removed && $o->CardID==='dmODHttWk6'));
    autoCheck(count($bots)===2 && GetCounterCount($bots[0],'buff')===1 && GetCounterCount($bots[1],'buff')===1,'Both simultaneous entrants receive Capacitor buff');
    $later=autoField($seat,'dmODHttWk6');autoCheck(GetCounterCount($later,'buff')===0,'Later entry does not receive spent Capacitor');
    autoReset($seat);$core=autoField($seat,'BWuKDfyzNH');DoAllyDestroyed($seat,$core->GetMzID());autoCheck(GlobalEffectCount($seat,'CBL_CAPACITOR')===0,'Destruction is not sacrifice');

    foreach(['caLUApuvNt','ddv1au7t9m'] as $id){
        autoReset($seat);$slime=autoField($seat,'S1b09628tK');AddMemory($seat,$id);supportMacro('enterAbilities','S1b09628tK',$seat,$slime->GetMzID());autoAnswer($seat,'YESNO','YES');
        autoCheck(autoLive(GetMemory($seat))===0 && autoLive(GetHand($seat))===1,'ElecTech banishes random memory and draws');
        $brought=array_values(array_filter(GetField($seat),fn($o)=>!$o->removed && $o->CardID===$id));
        autoCheck(count($brought)===($id==='caLUApuvNt'?1:0),'ElecTech brings only eligible objects');
        if($brought)autoCheck(GAProgramLinkedAlly($brought[0])===$slime,'ElecTech creates granted link before entry completes');
    }
    autoReset($seat);$geryon=autoField($seat,'YA9dJPu2vn');ActivateAbility($seat,$geryon->GetMzID(),0);
    autoCheck($geryon->Status===1,'Geryon pays rest');autoCheck(count(GACBLNamedEssences($seat))===2,'Geryon first cascade summons two Essences');
    $geryon->Status=2;ActivateAbility($seat,$geryon->GetMzID(),0);$essences=GACBLNamedEssences($seat);autoAnswer($seat,'MZMAYCHOOSE',$essences[0]);autoCheck(autoLive(GetHand($seat))===2,'Geryon second cascade draws after sacrifice');
    $geryon->Status=2;ActivateAbility($seat,$geryon->GetMzID(),0);$essences=GACBLNamedEssences($seat);$ess=GetZoneObject($essences[0]);autoAnswer($seat,'MZCHOOSE',$essences[0]);
    autoCheck(PropertyContains(EffectiveCardType($ess),'ALLY') && PropertyContains(EffectiveCardType($ess),'PHANTASIA'),'Geryon third cascade adds Ally while retaining Phantasia');
    autoCheck(ObjectCurrentPower($ess)===9 && ObjectCurrentHP($ess)===9,'Geryon sets base power and life to nine');

    autoReset($seat);$rocket=autoField($seat,'SdmHej1Kah');autoLink($seat,'L3BdN3gCiF',$rocket);autoLink($seat,'L3BdN3gCiF',$rocket);
    autoCheck(GACBLRocketCost($seat,$rocket->GetMzID())===0,'Rocket cost reduced per Program');
    ActivateAbility($seat,$rocket->GetMzID(),0);autoAnswer($seat,'MZCHOOSE',FindChampionMZ(3-$seat));
    autoCheck(GetPlayerChampion(3-$seat)->Damage===1,'Rocket target takes one damage');autoCheck($rocket->Status===2,'Rocket ability has no rest cost');
    autoCheck(!CanActivateAbility($seat,$rocket->GetMzID(),0),'Rocket limited to once each turn');

    autoReset($seat);$pyro=autoField($seat,'TMbevPuBXY');autoLink($seat,'L3BdN3gCiF',$pyro);autoAnswer($seat,'MZCHOOSE',FindChampionMZ(3-$seat));autoCheck(GetPlayerChampion(3-$seat)->Damage===2,'Pyro link triggers two damage');
    autoReset($seat);SetTurnPlayer(3-$seat);$bird=autoField($seat,'Jwhmu7EKcD');supportMacro('enterAbilities','Jwhmu7EKcD',$seat,$bird->GetMzID());autoAnswer($seat,'YESNO','YES');autoAnswer($seat,'MZCHOOSE',FindChampionMZ(3-$seat));autoCheck($bird->Status===1 && GetPlayerChampion(3-$seat)->Damage===2,'Gustfront rests on opponent turn for damage');

    autoReset($seat);$cell=autoField($seat,'qzzadf9q1v');AddHand($seat,'ddv1au7t9m');$opt=autoField($seat,'UeRlRqjjXB');
    autoCheck(GACBLActivatedBlocked($cell) && !CanActivateAbility($seat,$cell->GetMzID(),0),'Optimization disables Powercell activated ability');
    autoCheck(count(array_filter(GetField($seat),fn($o)=>!$o->removed && $o->CardID==='qzzadf9q1v'))===3,'Optimization summons two Powercells');
    AddTurnEffect($opt->GetMzID(),'NO_ABILITIES');autoCheck(!GACBLActivatedBlocked($cell),'Suppressed Optimization restores activated abilities');

    autoReset($seat);$torch=autoField($seat,'BweqnSqrVP');GADTRPhaseEvents(3-$seat,'BeginRecollection');autoCheck(GetCounterCount($torch,'buff')===1 && HasStealth($torch),'Torch first opposing recollection buffs and grants stealth');
    GADTRPhaseEvents(3-$seat,'BeginRecollection');autoCheck(GetCounterCount($torch,'buff')===2 && GetPlayerChampion(1)->Damage===2 && GetPlayerChampion(2)->Damage===2,'Torch second cascade buffs and damages each champion');
    GADTRPhaseEvents($seat,'BeginRecollection');autoCheck(GetCounterCount($torch,'buff')===2,'Torch ignores own recollection');
    autoReset($seat);$torch=autoField($seat,'BweqnSqrVP');GetPlayerChampion(3-$seat)->Counters['dtrLevelsThisTurn']=1;GADTRPhaseEvents(3-$seat,'BeginRecollection');autoCheck(GetCounterCount($torch,'buff')===0,'Torch does not trigger after opponent levels');

    foreach([2=>0,5=>0,6=>1,8=>1,9=>2,11=>2,12=>2] as $roll=>$buff){
        autoReset($seat);$bot=autoField($seat,'ojMv7Ge00r');$bot->Counters=[];$bot->TurnEffects=[];GACBLUnstable($seat,$bot->GetMzID(),$roll);
        autoCheck(GetCounterCount($bot,'buff')===$buff,'Unstable buff boundary '.$roll);autoCheck(in_array('DTR_NEXT_ATTACK_POWER_2',$bot->TurnEffects,true)===($roll>=12),'Unstable next attack boundary '.$roll);
    }
}
foreach([1,2] as $seat){
    autoReset($seat);$human=autoField(3-$seat,'BoQUtdry1C');AddHand($seat,'30bJo25MTk');for($i=0;$i<2;++$i)AddHand($seat,'ddv1au7t9m');
    autoCheck(ActionMap('myHand-0')==='PLAY','Processor starts real activation');autoAnswer($seat,'MZCHOOSE',$human->GetMzID());
    for($i=0;$i<2;++$i){$refs=array_values(array_filter(ZoneSearch('myHand'),fn($r)=>!GetZoneObject($r)->removed));autoAnswer($seat,'MZCHOOSE',$refs[0]);}
    autoCheck(PropertyContains(EffectiveCardSubtypes($human),'AUTOMATON') && autoLive(GetHand($seat))===1,'Processor attaches to any ally and Beatrice Enter draws');
    autoReset($seat);$host=autoField($seat,'dmODHttWk6');$cell=autoField($seat,'qzzadf9q1v');AddHand($seat,'Iil0B90S7b');for($i=0;$i<2;++$i)AddHand($seat,'ddv1au7t9m');
    autoCheck(ActionMap('myHand-0')==='PLAY','Auxiliary starts');autoAnswer($seat,'MZCHOOSE',$host->GetMzID());autoAnswer($seat,'MZCHOOSE',$cell->GetMzID());
    for($i=0;$i<2;++$i){$refs=array_values(array_filter(ZoneSearch('myHand'),fn($r)=>!GetZoneObject($r)->removed));autoAnswer($seat,'MZCHOOSE',$refs[0]);}
    autoCheck(GetCounterCount($host,'buff')===2 && FindFieldMzByUniqueID($cell->UniqueID)==='','Auxiliary pays sacrifice before two buffs');
    autoReset($seat);$harv=AddHand($seat,'Lvuf0KmHIW');AddHand($seat,'ddv1au7t9m');AddHand($seat,'ddv1au7t9m');
    autoCheck(!empty(MandatoryActivationCostBlocker($seat,$harv)),'Harvester play needs Essence');
    autoCheck(CanHandActivateAbility($seat,'myHand-0',0),'Harvester hand ability has two reserve available');HandActivatedAbility($seat,'myHand-0',0);
    for($i=0;$i<2;++$i){$refs=array_values(array_filter(ZoneSearch('myHand'),fn($r)=>!GetZoneObject($r)->removed));autoAnswer($seat,'MZCHOOSE',$refs[0]);}
    autoCheck(count(GACBLNamedEssences($seat))===1 && autoLive(GetGraveyard($seat))===1,'Harvester discard ability pays costs and summons');
    autoReset($seat);$champ=GetPlayerChampion($seat);$champ->CardID='LMyKyVC2O9';$champ->Subcards=[];
    $spell=AddHand($seat,'pvWCL7XNkN');AddHand($seat,'yj9Aynrrzm');AddHand($seat,'ddv1au7t9m');AddHand($seat,'ddv1au7t9m');
    autoCheck(GACBLCultivationBypass($seat,$spell),'Cultivation has Neos fuel for element bypass');autoCheck(ActionMap('myHand-0')==='PLAY','Cultivation starts without Neos enabled');
    autoAnswer($seat,'MZCHOOSE','myHand-1');for($i=0;$i<2;++$i){$refs=array_values(array_filter(ZoneSearch('myHand'),fn($r)=>!GetZoneObject($r)->removed));autoAnswer($seat,'MZCHOOSE',$refs[0]);}
    autoCheck(count(GACBLNamedEssences($seat))===2 && autoLive(GetBanish($seat))===1,'Cultivation pays bypass fuel and reserve');
    foreach([true,false] as $automaton){
        autoReset($seat);$host=autoField($seat,$automaton?'dmODHttWk6':'BoQUtdry1C');AddHand($seat,'kDq1FrhWy9');for($i=0;$i<4;++$i)AddHand($seat,'ddv1au7t9m');
        autoCheck(ActionMap('myHand-0')==='PLAY','Ward starts');autoAnswer($seat,'MZCHOOSE',$host->GetMzID());
        for($i=0;$i<($automaton?2:4);++$i){$refs=array_values(array_filter(ZoneSearch('myHand'),fn($r)=>!GetZoneObject($r)->removed));autoAnswer($seat,'MZCHOOSE',$refs[0]);}
        autoCheck(in_array('OMNISHROUD',$host->TurnEffects,true) && autoLive(GetMemory($seat))===($automaton?2:4),'Ward pays discount only for Automaton target');
    }
    autoReset($seat);$host=autoField($seat,'dmODHttWk6');$other=autoField(3-$seat,'dmODHttWk6');$base1=ObjectCurrentPower($host);$base2=ObjectCurrentPower($other);$cell1=autoField($seat,'qzzadf9q1v');$cell2=autoField(3-$seat,'qzzadf9q1v');$limbus=autoField($seat,'WRgClnHgQK');
    autoCheck(ObjectCurrentPower($host)===$base1-1 && ObjectCurrentPower($other)===$base2-1,'Limbus reduces both boards Automaton power');
    supportMacro('enterAbilities','WRgClnHgQK',$seat,$limbus->GetMzID());
    // Each player's mandatory sacrifice is a separate trigger choice in that seat.
    foreach([$seat,3-$seat] as $owner){$refs=ZoneSearch('myField',['ITEM'],cardSubtypes:['POWERCELL'],forPlayer:$owner);autoAnswer($owner,'MZCHOOSE',$refs[0]);}
    autoCheck(FindFieldMzByUniqueID($cell1->UniqueID)==='' && FindFieldMzByUniqueID($cell2->UniqueID)==='','Limbus makes both players sacrifice their Powercell');
    autoReset($seat);$calc=autoField($seat,'7O1R8PHJfR');supportMacro('enterAbilities','7O1R8PHJfR',$seat,$calc->GetMzID());autoAnswer($seat,'MZMODAL','0');autoCheck(count(GACBLNamedEssences($seat))===1,'Calcabrina summon mode');
    for($i=0;$i<8;++$i)AddMemory(3-$seat,'ddv1au7t9m');autoClear();supportMacro('enterAbilities','7O1R8PHJfR',$seat,$calc->GetMzID());autoAnswer($seat,'MZMODAL','1');$refs=GACBLNamedEssences($seat);autoAnswer($seat,'MZMAYCHOOSE',$refs[0]);autoAnswer($seat,'MZCHOOSE',FindChampionMZ(3-$seat));autoCheck(autoLive(GetMemory(3-$seat))===6,'Calcabrina reflexive trigger banishes two at eight influence');
}
foreach([1,2] as $seat){
    autoReset($seat);$host=autoField($seat,'BoQUtdry1C');ApplyPersistentOverride($host->GetMzID(),['subtypes'=>'SLIME']);autoLink($seat,'30bJo25MTk',$host);
    autoCheck(PropertyContains(EffectiveCardSubtypes($host),'AUTOMATON') && PropertyContains(EffectiveCardSubtypes($host),'SLIME'),'Processor grant composes with persistent subtype override');
    autoReset($seat);AddGlobalEffects($seat,'CBL_CAPACITOR');AddGlobalEffects($seat,'CBL_CAPACITOR');GACBLSummonGroup($seat,'dmODHttWk6',2);
    foreach(GetField($seat) as $obj)if($obj->CardID==='dmODHttWk6')autoCheck(GetCounterCount($obj,'buff')===2,'Stacked Capacitors affect each simultaneous entrant');
    AddGlobalEffects($seat,'CBL_CAPACITOR');ExpireEffects();autoCheck(GlobalEffectCount($seat,'CBL_CAPACITOR')===0,'Unused Capacitor expires with turn');
    autoReset($seat);$core=autoField($seat,'BWuKDfyzNH');AddTurnEffect($core->GetMzID(),'NO_ABILITIES');DoSacrificeFighter($seat,$core->GetMzID());autoCheck(GlobalEffectCount($seat,'CBL_CAPACITOR')===0,'Suppressed Capacitor does not trigger');
    autoReset($seat);autoField($seat,'ROjhG3L1iy');$memory=autoLive(GetMemory($seat));autoField($seat,'UeRlRqjjXB');autoCheck(autoLive(GetMemory($seat))===$memory+1,'Optimization draws memory with Sordelle');
    foreach(['0','1'] as $mode){
        autoReset($seat);AddHand($seat,'pvWCL7XNkN');AddHand($seat,'yj9Aynrrzm');for($i=0;$i<2;++$i)AddHand($seat,'ddv1au7t9m');
        autoCheck(ActionMap('myHand-0')==='PLAY','Cultivation starts with Neos enabled');autoAnswer($seat,'MZMODAL',$mode);
        if($mode==='1')autoAnswer($seat,'MZCHOOSE','myHand-1');
        for($i=0;$i<2;++$i){$refs=array_values(array_filter(ZoneSearch('myHand'),fn($r)=>!GetZoneObject($r)->removed));autoAnswer($seat,'MZCHOOSE',$refs[0]);}
        autoCheck(count(GACBLNamedEssences($seat))===2 && autoLive(GetBanish($seat))===intval($mode),'Cultivation offers optional banish even with element enabled');
    }
    autoReset($seat);$champ=GetPlayerChampion($seat);$champ->CardID='LMyKyVC2O9';$champ->Subcards=[];$spell=AddHand($seat,'pvWCL7XNkN');
    autoCheck(!GACBLCultivationBypass($seat,$spell) && ActionMap('myHand-0')!=='PLAY','Cultivation cannot bypass without Neos fuel');
    autoReset($seat);AddHand($seat,'Lvuf0KmHIW');AddHand($seat,'ddv1au7t9m');autoCheck(!CanHandActivateAbility($seat,'myHand-0',0),'Harvester cannot count discarded self as reserve');
    autoReset($seat);$geryon=autoField($seat,'YA9dJPu2vn');SetShortcutPreferencesState(3-$seat,['holdPriority'=>true]);AddHand(3-$seat,'KSPb0OSqiu');for($i=0;$i<4;++$i)AddHand(3-$seat,'ddv1au7t9m');ActivateAbility($seat,$geryon->GetMzID(),0);
    autoCheck(count(GetLiveEffectStackEntries())===1 && count(GACBLNamedEssences($seat))===0,'Geryon opens response window before resolution');
    GetLiveEffectStackEntries()[0]->Remove();autoClear();$geryon->Status=2;ActivateAbility($seat,$geryon->GetMzID(),0);
    autoCheck((GetLiveEffectStackEntries()[0]->Counters['cblStep']??'')==='2','Negating Geryon still advances cascade');
    autoReset($seat);$rocket=autoField($seat,'SdmHej1Kah');autoLink($seat,'L3BdN3gCiF',$rocket);autoLink($seat,'L3BdN3gCiF',$rocket);$target=autoField(3-$seat,'BoQUtdry1C');
    SetShortcutPreferencesState(3-$seat,['holdPriority'=>true]);AddHand(3-$seat,'KSPb0OSqiu');for($i=0;$i<4;++$i)AddHand(3-$seat,'ddv1au7t9m');ActivateAbility($seat,$rocket->GetMzID(),0);
    autoCheck($target->Damage===0,'Rocket declares target before damage');autoAnswer($seat,'MZCHOOSE',$target->GetMzID());
    autoCheck($target->Damage===0 && count(GetLiveEffectStackEntries())===1,'Rocket allows response after targets and costs');
    AddTurnEffect($target->GetMzID(),'OMNISHROUD');supportResolve();autoCheck($target->Damage===0,'Rocket revalidates target protection on resolution');
    autoReset($seat);$pyro=autoField($seat,'TMbevPuBXY');$target=autoField(3-$seat,'BoQUtdry1C');AddTurnEffect($target->GetMzID(),'OMNISHROUD');
    autoLink($seat,'L3BdN3gCiF',$pyro);$next=(new DecisionQueueController())->NextDecision($seat);autoCheck(!in_array($target->GetMzID(),explode('&',$next->Param??''),true),'Pyro declaration excludes protected target');
}
foreach([1,2] as $seat){
    autoReset($seat);$pyro=autoField($seat,'TMbevPuBXY');$target=GetPlayerChampion(3-$seat);AddTurnEffect($target->GetMzID(),'SPELLSHROUD');
    DecisionQueueController::StoreVariable('ResolvingEffectStack','YES');GACBLQueueEvent($pyro);DecisionQueueController::ClearVariable('ResolvingEffectStack');
    $customDQHandlers['PostResolutionCheck']($seat,[],'-');
    autoAnswer($seat,'MZCHOOSE',$target->GetMzID());
    autoCheck($target->Damage===2,'Deferred Pyro declares after prior resolution and ignores Spellshroud');
    autoReset($seat);$pyro=autoField($seat,'TMbevPuBXY');$target=GetPlayerChampion(3-$seat);SetShortcutPreferencesState(3-$seat,['holdPriority'=>true]);AddHand(3-$seat,'KSPb0OSqiu');for($i=0;$i<4;++$i)AddHand(3-$seat,'ddv1au7t9m');
    GACBLQueueEvent($pyro);autoAnswer($seat,'MZCHOOSE',$target->GetMzID());$pyro->Remove();supportResolve();autoCheck($target->Damage===2,'Declared Pyro trigger survives source departure');
}
echo 'CBL support: '.($checks-$before)." additional checks passed\n";
