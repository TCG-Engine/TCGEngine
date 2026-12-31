<?php
require __DIR__.'/test-ga-cbl-automatons.php';
$before=$checks;
function spellSetup($seat,$level=3,$class='MAGE') {
    autoReset($seat);$champ=GetPlayerChampion($seat);$champ->Subcards=[];
    ApplyPersistentOverride($champ->GetMzID(),['classes'=>$class,'baseLevel'=>$level]);
}
function spellDeclare($key,$refs) {
    DecisionQueueController::StoreVariable('activationTargets',json_encode([$key=>array_map('GATargetIdentity',$refs)]));
}
function spellCast($seat,$id) {global $cardActivatedAbilities;$cardActivatedAbilities[$id.':0']($seat);}
foreach([1,2] as $seat) {
    foreach([false,true] as $bonus) foreach([1,3] as $level) foreach([false,true] as $pick) {
        spellSetup($seat,$level,$bonus?'MAGE':'NONE');
        $one=autoField($seat,'BoQUtdry1C');$two=autoField($seat,'BoQUtdry1C');$enemy=autoField(3-$seat,'BoQUtdry1C');
        AddTurnEffect($two->GetMzID(),'OMNISHROUD');
        $base=ObjectCurrentPower($one);$base2=ObjectCurrentPower($two);$enemyBase=ObjectCurrentPower($enemy);
        spellDeclare('ally',$pick?[$one->GetMzID()]:[]);spellCast($seat,'zEsd0APLjE');
        autoCheck(ObjectCurrentPower($one)===$base+($pick?2:($bonus&&$level>=3?1:0)),'Guiding Breeze optional primary bonus');
        autoCheck(ObjectCurrentPower($two)===$base2+($bonus&&$level>=3?1:0),'Guiding Breeze other allies are not targeted');
        autoCheck(ObjectCurrentPower($enemy)===$enemyBase,'Guiding Breeze does not buff opponents');
        ExpireEffects();autoCheck(ObjectCurrentPower($one)===$base && ObjectCurrentPower($two)===$base2,'Guiding Breeze expires');
    }
    foreach([1,3,4,5,8,9] as $level) foreach([0,2] as $empower) foreach([false,true] as $aura) {
        spellSetup($seat,$level);if($empower)AddTurnEffect(FindChampionMZ($seat),'EMPOWER_PLUS_'.$empower);
        if($aura)autoField($seat,'HZTUxaRJJA');
        $effective=$level+$empower+($aura?2:0);
        foreach(['xrlWgZbwos'=>($effective>=3?-2:0),'ZLVMsocbUs'=>-4*(intval($effective>=5)+intval($effective>=9))] as $id=>$expected) {
            $card=AddHand($seat,$id);$delta=EvaluateReserveCostModifier($id,$seat,$card,20,null);
            autoCheck($delta===$expected,'Aenean level cost threshold '.$id.' '.$effective);
        }
        $target=GetPlayerChampion(3-$seat);spellDeclare('unit',[$target->GetMzID()]);spellCast($seat,'jXjPzZguTO');
        OnDealDamage($seat,'PMJo2iOXhe',$target->GetMzID(),$effective+3);
        autoCheck($target->Damage===1,'Whirled Ward prevents 2 plus effective level');
    }
    spellSetup($seat,1);$elysian=autoField($seat,'3DCP7WmBpx');AddTurnEffect($elysian->GetMzID(),'NO_ABILITIES');
    $ward=AddHand($seat,'jXjPzZguTO');autoCheck(EvaluateReserveCostModifier($ward->CardID,$seat,$ward,3,null)===-1,'Suppressed Elysian still grants subtype cost condition');
    autoCheck(!PlayerControlsElysianAura($seat),'Suppression removes Elysian Aura ability');
    foreach([false,true] as $bonus) foreach([0,1] as $buff) foreach([false,true] as $champion) {
        spellSetup($seat,3,$bonus?CardClasses('Xqvx0tPbKn'):'NONE');
        $target=$champion?GetPlayerChampion(3-$seat):autoField(3-$seat,'BoQUtdry1C');
        $target->Counters['buff']=$buff;spellDeclare('unit',[$target->GetMzID()]);spellCast($seat,'Xqvx0tPbKn');
        autoCheck(IsDistant($target),'Aerodrift makes ally or champion distant');
        autoCheck(GetCounterCount($target,'buff')===$buff+intval($bonus&&!$champion&&$buff===0),'Aerodrift buffs only ally with no buffs');
    }
    spellSetup($seat);$deck=&GetDeck($seat);$deck=[];
    AddDeck($seat,'ddv1au7t9m');AddDeck($seat,'xrlWgZbwos');AddDeck($seat,'PMJo2iOXhe');
    $prodigy=AddField($seat,'HZTUxaRJJA',Owner:$seat,Controller:$seat);
    autoCheck(HasElysianAura($prodigy),'Curious Prodigy has Elysian Aura');
    autoCheck(array_map(fn($o)=>$o->CardID,array_filter(GetHand($seat),fn($o)=>!$o->removed))===['xrlWgZbwos'],'Curious Prodigy scavenges first Aenean Spell');
    foreach([false,true] as $all) {
        spellSetup($seat);if($all)autoField($seat,'9w0ejcyuvu');
        $target=GetPlayerChampion(3-$seat);spellDeclare('unit',[$target->GetMzID()]);spellCast($seat,'PMJo2iOXhe');
        autoCheck($target->Damage===($all?4:2),'Prismatic Bolt requires all basic elements '.json_encode([$all,$target->Damage,GetPlayerEnabledElements($seat)]));
    }
    spellSetup($seat);$advanced=autoField(3-$seat,'BoQUtdry1C');$basic=autoField(3-$seat,'BoQUtdry1C');
    ApplyPersistentOverride($advanced->GetMzID(),['element'=>'ARCANE']);ApplyPersistentOverride($basic->GetMzID(),['element'=>'FIRE']);
    autoCheck(in_array($advanced->GetMzID(),GACBLSpellTargets('cremate'),true)&&!in_array($basic->GetMzID(),GACBLSpellTargets('cremate'),true),'Cremate uses effective advanced elements');
    spellDeclare('target',[$advanced->GetMzID()]);spellCast($seat,'aLKqGP0Fjc');autoCheck($advanced->removed,'Cremate destroys legal target');
    autoCheck(HasFloatingMemory(AddGraveyard($seat,'aLKqGP0Fjc')),'Cremate retains Floating Memory');
    spellSetup($seat);$item=autoField(3-$seat,'qzzadf9q1v');$ally=autoField(3-$seat,'BoQUtdry1C');
    autoCheck(in_array($item->GetMzID(),GACBLSpellTargets('immolation'),true)&&!in_array($ally->GetMzID(),GACBLSpellTargets('immolation'),true),'Immolation filters object type and cost');
    spellDeclare('target',[$item->GetMzID()]);spellCast($seat,'xrlWgZbwos');autoCheck($item->removed,'Immolation destroys item');
    foreach([false,true] as $choose) {
        spellSetup($seat);$own=autoField($seat,'BoQUtdry1C');$enemy=autoField(3-$seat,'BoQUtdry1C');$own->Status=1;
        AddTurnEffect($enemy->GetMzID(),'OMNISHROUD');$champ=GetPlayerChampion(3-$seat);$champ->Status=1;
        autoCheck(!in_array($champ->GetMzID(),GACBLSpellTargets('rime'),true),'Rime cannot destroy champions');
        spellDeclare('objects',$choose?[$own->GetMzID()]:[]);spellCast($seat,'ZLVMsocbUs');
        autoCheck((bool)$own->removed===$choose,'Rime destroys any chosen rested non-champion');
        autoCheck($enemy->Status===1,'Rime rests opponent objects without targeting');
    }
    spellSetup($seat);$champ=GetPlayerChampion($seat);$champ->Damage=10;
    DecisionQueueController::StoreVariable('activationTargets',json_encode(['mode'=>['mode'=>'0']]));spellCast($seat,'gkrWG9Rf9W');
    autoCheck($champ->Damage===4,'Phlebotomize recover mode');
    $target=GetPlayerChampion(3-$seat);DecisionQueueController::StoreVariable('activationTargets',json_encode(['mode'=>['mode'=>'1'],'unit'=>[GATargetIdentity($target->GetMzID())]]));spellCast($seat,'gkrWG9Rf9W');
    autoCheck($target->Damage===6,'Phlebotomize damage mode');
}
foreach([1,2] as $seat) {
    spellSetup($seat,9);autoField($seat,'9w0ejcyuvu');$target=GetPlayerChampion(3-$seat);
    AddHand($seat,'gkrWG9Rf9W');DecisionQueueController::StoreVariable('peerDepthsIgnoreElement','YES');DoActivateCard($seat,'myHand-0',true);
    autoAnswer($seat,'MZMODAL','1');autoAnswer($seat,'MZCHOOSE',$target->GetMzID());
    autoCheck($target->Damage===6,'Phlebotomize actual activation declares mode then target');
    spellSetup($seat,9);autoField($seat,'9w0ejcyuvu');$one=autoField(3-$seat,'BoQUtdry1C');$two=autoField(3-$seat,'BoQUtdry1C');
    $one->Status=1;$two->Status=1;AddHand($seat,'ZLVMsocbUs');DoActivateCard($seat,'myHand-0',true);
    autoAnswer($seat,'MZMULTICHOOSE',$one->GetMzID().'&'.$two->GetMzID());
    autoCheck($one->removed && $two->removed,'Rime actual multi-target activation destroys both');
    spellSetup($seat);$own=autoField($seat,'BoQUtdry1C');$enemy=autoField(3-$seat,'BoQUtdry1C');$own->Status=1;
    $card=AddHand($seat,'ZLVMsocbUs');$card->Counters['activationTargets']=json_encode(['objects'=>[GATargetIdentity($own->GetMzID())]]);
    $own->Status=2;GASetTargetResolutionContext($seat,$card);spellDeclare('objects',[$own->GetMzID()]);spellCast($seat,'ZLVMsocbUs');
    autoCheck(!$own->removed && $enemy->Status===2,'All Rime targets becoming illegal fizzles the rest effect');
    spellSetup($seat);$card=AddHand($seat,'xrlWgZbwos');GetPlayerChampion($seat)->Counters['_overrides']['classes']='NONE';
    autoCheck(EvaluateReserveCostModifier($card->CardID,$seat,$card,4,null)===0,'Level alone does not grant class cost reduction');
    spellSetup($seat);$one=autoField($seat,'BoQUtdry1C');$base=ObjectCurrentPower($one);spellDeclare('ally',[$one->GetMzID()]);
    spellCast($seat,'zEsd0APLjE');spellCast($seat,'zEsd0APLjE');autoCheck(ObjectCurrentPower($one)===$base+4,'Separate Guiding Breeze buffs stack');
}
echo 'CBL spells: '.($checks-$before)." additional checks passed.\n";
