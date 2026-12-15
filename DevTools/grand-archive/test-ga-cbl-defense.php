<?php
require __DIR__.'/test-ga-cbl-spells.php';
$defenseBefore=$checks;
foreach([1,2] as $seat) {
    foreach([true,false] as $bonus) foreach([1,3] as $level) foreach([false,true] as $unpreventable) {
        spellSetup($seat,$level,$bonus?'MAGE':'NONE');$target=GetPlayerChampion(3-$seat);
        spellDeclare('unit',[$target->GetMzID()]);spellCast($seat,'k7Lc23hZnf');
        autoCheck($target->Status===1 && in_array('SKIP_WAKEUP',$target->TurnEffects),'Frostbite rests and skips wakeup');
        OnDealDamage($seat,'BoQUtdry1C',$target->GetMzID(),1);
        autoCheck(in_array('CBL_FROSTBITE',$target->TurnEffects)===($bonus&&$level>=3),'Non-Spell damage does not consume Frostbite');
        if($unpreventable)DealUnpreventableDamage($seat,'PMJo2iOXhe',$target->GetMzID(),1);
        else OnDealDamage($seat,'PMJo2iOXhe',$target->GetMzID(),1);
        autoCheck($target->Damage===2+($bonus&&$level>=3?3:0),'First Spell damage receives Frostbite bonus');
        OnDealDamage($seat,'PMJo2iOXhe',$target->GetMzID(),1);autoCheck($target->Damage===3+($bonus&&$level>=3?3:0),'Frostbite consumed once');
        SetTurnPlayer(3-$seat);SetTurnNumber(2);WakeUpPhase();autoCheck($target->Status===1,'Frostbite prevents next wake phase');
        WakeUpPhase();autoCheck($target->Status===2,'Frostbite allows later wake phase');
    }
    spellSetup($seat);$target=GetPlayerChampion(3-$seat);spellDeclare('unit',[$target->GetMzID()]);
    spellCast($seat,'k7Lc23hZnf');spellCast($seat,'k7Lc23hZnf');OnDealDamage($seat,'PMJo2iOXhe',$target->GetMzID(),1);
    autoCheck($target->Damage===7,'Two Frostbites both apply to next Spell damage');
    foreach([false,true] as $distant) {
        spellSetup($seat);$source=autoField(3-$seat,'BoQUtdry1C');if($distant)BecomeDistant(3-$seat,$source->GetMzID());
        $target=GetPlayerChampion($seat);spellDeclare('unit',[$target->GetMzID()]);spellCast($seat,'DGkkQA7v5G');
        autoCheck(autoLive(GetMemory($seat))===intval($distant),'Deflect draws once only if opponent controls distant unit');
        OnDealDamage(3-$seat,$source->GetMzID(),$target->GetMzID(),3);
        autoCheck($target->Damage===($distant?0:3),'Deflect prevents only distant source');
        OnDealDamage(3-$seat,$source->GetMzID(),$target->GetMzID(),3);
        autoCheck($target->Damage===($distant?2:6),'Deflect consumes its four-point budget');
    }
    spellSetup($seat);$champ=GetPlayerChampion($seat);spellCast($seat,'4yPX2bVqKu');spellCast($seat,'4yPX2bVqKu');
    DealUnpreventableDamage(3-$seat,'PMJo2iOXhe',$champ->GetMzID(),1);autoCheck($champ->Damage===1,'Spellshield cannot prevent unpreventable damage');
    for($i=0;$i<4;++$i){OnDealDamage(3-$seat,'PMJo2iOXhe',$champ->GetMzID(),2);autoCheck($champ->Damage===1,'Spellshield copies cover four separate instances');}
    OnDealDamage(3-$seat,'PMJo2iOXhe',$champ->GetMzID(),2);autoCheck($champ->Damage===3,'Spellshield exhausted after its instances');
    spellSetup($seat);$champ=GetPlayerChampion($seat);AddTurnEffect($champ->GetMzID(),'OMNISHROUD');
    GAMarkResolvingAction($seat,AddGraveyard($seat,'1cFzG361bX'));spellCast($seat,'1cFzG361bX');
    autoCheck(HasSpellshroud($champ),'Preemptive Ward grants non-targeted Spellshroud');
    autoCheck(autoLive(GetBanish($seat))===1 && autoLive(GetGraveyard($seat))===0,'Preemptive Ward banishes itself');
    $ally=autoField($seat,'BoQUtdry1C');autoCheck(!HasSpellshroud($ally),'Preemptive Ward affects only champion');
    ExpireEffects(true);autoCheck(HasSpellshroud($champ),'Preemptive Ward survives own end of turn');
    $playerID=3-$seat;ExpireEffects(false);$playerID=$seat;autoCheck(!HasSpellshroud($champ),'Preemptive Ward expires before controller next turn');
    foreach([false,true] as $opponentExalted) {
        spellSetup($seat);GetPlayerChampion($seat)->CardID='LMyKyVC2O9';
        GetPlayerChampion(3-$seat)->CardID=$opponentExalted?'sPBk7xPbXw':'LMyKyVC2O9';GetPlayerChampion(3-$seat)->Subcards=[];
        foreach(['oswByX767o','rIJHvSHIjN'] as $id) autoCheck(CanPlayerUseCardElement($seat,$id,false,false,true)===$opponentExalted,'Exalted Resonance checks opponent enabled element');
        autoCheck(!CanPlayerUseCardElement($seat,'4yPX2bVqKu',false,false,true),'Resonance does not enable unrelated Exalted cards');
    }
    spellSetup($seat);$target=GetPlayerChampion($seat);spellDeclare('unit',[$target->GetMzID()]);spellCast($seat,'oswByX767o');
    autoCheck(autoLive(GetMemory($seat))===1,'Salvation draws into memory');OnDealDamage(3-$seat,'PMJo2iOXhe',$target->GetMzID(),5);autoCheck($target->Damage===1,'Salvation prevents next four damage');
    spellSetup($seat);spellCast($seat,'rIJHvSHIjN');spellCast($seat,'rIJHvSHIjN');
    foreach([1,2] as $payer) foreach(['gkrWG9Rf9W'=>4,'PMJo2iOXhe'=>0] as $id=>$tax) {
        $card=AddHand($payer,$id);autoCheck(ApplyGeneratedReserveLikeCostModifiers($payer,$card,10,'activate')===10+$tax,'Divergent Horizon taxes both players and stacks only advanced cards');
    }
    $abilitySource=autoField($seat,'YA9dJPu2vn');
    autoCheck(ApplyGeneratedReserveLikeCostModifiers($seat,$abilitySource,2,'activate')===2,'Divergent does not tax activated abilities of field objects');
    ExpireEffects(true);$card=AddHand($seat,'gkrWG9Rf9W');autoCheck(ApplyGeneratedReserveLikeCostModifiers($seat,$card,10,'activate')===10,'Divergent tax expires');
    spellSetup($seat);$striker=autoField($seat,'z0JjAXW206');$base=ObjectCurrentPower($striker);
    foreach(['PMJo2iOXhe','Q0WjUaH9Gs','Q0WjUaH9Gs'] as $id) DispatchMacroListeners('CardActivationDeclared',$seat,['cardID'=>$id,'element'=>CardElement($id),'type'=>CardType($id),'targets'=>'{}'],['Field','GlobalEffects']);
    autoCheck(count(array_filter($striker->TurnEffects,fn($x)=>$x==='DTR_NEXT_ATTACK_POWER_1'))===2,'Amped Striker triggers once for each qualifying activation');
    autoCheck(ObjectCurrentPower($striker)===$base,'Amped Striker bonus waits for attack');
    OnAttackTrigger($seat,$striker->GetMzID());autoCheck(GetTotalAttackPower($striker,$seat)===$base+2,'Amped Striker next-attack bonuses stack');
    autoCheck(!in_array('DTR_NEXT_ATTACK_POWER_1',$striker->TurnEffects),'Amped Striker consumes pending bonuses');
    ClearCombatAttackerState();autoCheck(GetTotalAttackPower($striker,$seat)===$base,'Amped Striker bonus ends after attack');
    DispatchMacroListeners('CardActivationDeclared',3-$seat,['cardID'=>'Q0WjUaH9Gs','element'=>'WATER','type'=>'ACTION','targets'=>'{}'],['Field','GlobalEffects']);
    autoCheck(!in_array('DTR_NEXT_ATTACK_POWER_1',$striker->TurnEffects),'Opponent activations do not trigger Striker');
}
echo 'CBL defense: '.($checks-$defenseBefore)." additional checks passed.\n";
