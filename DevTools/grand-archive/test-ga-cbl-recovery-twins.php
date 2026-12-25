<?php
require __DIR__.'/test-ga-cbl-recollect-trials.php';
$recoveryBefore=$checks;
foreach([1,2] as $seat) {
    foreach([0,2,10] as $damage) {
        spellSetup($seat);$champ=GetPlayerChampion($seat);$champ->Damage=$damage;$enemy=GetPlayerChampion(3-$seat);
        spellCast($seat,'NU1GXWOCxI');RecoverChampion($seat,10);
        if($damage>0)autoAnswer($seat,'MZCHOOSE',$enemy->GetMzID());
        autoCheck($enemy->Damage===min(8,$damage),'Transfusion uses recovered amount with cap eight');
        autoCheck(GlobalEffectCount($seat,'NU1GXWOCxI')===intval($damage===0),'Transfusion consumes only a positive recovery');
        $champ->Damage=2;RecoverChampion($seat,1);
        if($damage===0)autoAnswer($seat,'MZCHOOSE',$enemy->GetMzID());
        autoCheck($enemy->Damage===($damage===0?1:min(8,$damage)),'Transfusion fires once');
    }
    spellSetup($seat);$champ=GetPlayerChampion($seat);$champ->Damage=4;spellCast($seat,'NU1GXWOCxI');AddGlobalEffects($seat,'CANT_RECOVER');RecoverChampion($seat,4);
    autoCheck(GlobalEffectCount($seat,'NU1GXWOCxI')===1,'Blocked recovery does not consume Transfusion');
    ExpireEffects();autoCheck(GlobalEffectCount($seat,'NU1GXWOCxI')===0,'Unused Transfusion expires');
    spellSetup($seat);$twin=autoField($seat,'uPXj1y5aas');$twin->Status=1;WakeupCard($seat,$twin->GetMzID());autoCheck($twin->Status===1,'Twinsicle cannot wake from effects');
    WakeUpPhase();autoCheck($twin->Status===1,'Twinsicle cannot wake in wake phase');
    AddTurnEffect($twin->GetMzID(),'NO_ABILITIES');WakeupCard($seat,$twin->GetMzID());autoCheck($twin->Status===2,'Suppression permits Twinsicle to wake');
    spellSetup($seat);$twin=autoField($seat,'uPXj1y5aas');
    ActivateAbility($seat,$twin->GetMzID(),1);autoAnswer($seat,'MZCHOOSE',FindChampionMZ(3-$seat));
    autoCheck(in_array('uPXj1y5aas',utilityIDs(GetGraveyard($seat)),true),'Original Twinsicle sacrificed');
    foreach([$seat,3-$seat] as $owner) {
        $copies=array_values(array_filter(GetField($owner),fn($o)=>!$o->removed && $o->CardID==='uPXj1y5aas'));
        autoCheck(count($copies)===1 && IsTokenObject($copies[0]) && $copies[0]->Status===1,'Both players summon a rested token copy');
    }
    $copy=array_values(array_filter(GetField($seat),fn($o)=>!$o->removed && $o->CardID==='uPXj1y5aas'))[0];
    for($i=0;$i<4;++$i)AddHand($seat,'ddv1au7t9m');ActivateAbility($seat,$copy->GetMzID(),0);
    for($i=0;$i<4;++$i)autoAnswer($seat,'MZCHOOSE',pairLiveHand()[0]);
    autoCheck(autoLive(GetMemory($seat))===5,'Twinsicle pays four reserve and draws memory');
    autoCheck(count(array_filter(GetGraveyard($seat),fn($o)=>!$o->removed && $o->CardID==='uPXj1y5aas'))===1,'Sacrificed token does not create graveyard card');
    foreach(['Hand','Memory'] as $zone) {
        spellSetup($seat);GetPlayerChampion($seat)->Damage=3;
        ApplyPersistentOverride(FindChampionMZ($seat),['element'=>'NORM']);
        if($zone==='Hand')AddHand($seat,'eME9D7NQsv');else AddMemory($seat,'eME9D7NQsv');
        for($i=0;$i<3;++$i)AddHand($seat,'ddv1au7t9m');
        spellCast($seat,'psCHR2CZ82');autoAnswer($seat,'MZMAYCHOOSE','my'.$zone.'-0');
        for($i=0;$i<3;++$i)autoAnswer($seat,'MZCHOOSE',pairLiveHand()[0]);
        autoCheck(count(array_filter(GetField($seat),fn($o)=>!$o->removed && $o->CardID==='eME9D7NQsv'))===1,'Unfettered activates paid Elysian ally ignoring element from '.$zone);
        autoCheck(autoLive(GetMemory($seat))===3,'Unfettered pays three reserve from '.$zone);
    }
    spellSetup($seat);GetPlayerChampion($seat)->Damage=3;AddMemory($seat,'3DCP7WmBpx');
    // Token definition has a printed reserve cost; ordinary non-token Elysian allies
    // are filtered by the same legality and affordability path.
    $choices=GACBLUnfetteredChoices($seat);spellCast($seat,'psCHR2CZ82');
    if($choices)autoAnswer($seat,'MZMAYCHOOSE','-');
    autoCheck(GetPlayerChampion($seat)->Damage===2,'Unfettered recovers even when optional activation declined');
}
echo 'CBL recovery and Twinsicle: '.($checks-$recoveryBefore)." additional checks passed.\n";
