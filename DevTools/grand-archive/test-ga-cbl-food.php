<?php
require __DIR__.'/test-ga-cbl-recovery-twins.php';
$foodBefore=$checks;
foreach([1,2] as $seat) {
    foreach([0,1,2] as $players) {
        spellSetup($seat);$ours=autoField($seat,'tCTH0Bpfr5');$theirs=autoField(3-$seat,'tCTH0Bpfr5');
        AddTurnEffect(FindChampionMZ(3-$seat),'OMNISHROUD');
        $trainee=AddField($seat,'QVVDzh4NSO',Owner:$seat,Controller:$seat);
        $targets=$players===0?'-':FindChampionMZ($seat).($players===2?'&'.FindChampionMZ(3-$seat):'');
        autoAnswer($seat,'MZMULTICHOOSE',$targets);
        if($players>0)autoAnswer($seat,'MZCHOOSE','myField-1');
        if($players===2)autoAnswer(3-$seat,'MZCHOOSE','myField-1');
        autoCheck(GetCounterCount($trainee,'buff')===2*$players,'Trainee buffs per actual Food sacrifice');
        autoCheck(HasElysianAura($trainee),'Trainee has Elysian Aura');
    }
    $even=0;$odd=0;
    for($seed=0;$seed<12;++$seed) {
        spellSetup($seat);SetRandomCounter($seed);
        $waiter=AddField($seat,'wnVuTDqLsO',Owner:$seat,Controller:$seat);
        if($waiter->Status===1) {
            ++$even;$food=GACBLFoodChoices($seat);autoCheck(count($food)===1,'Waiter summons Pastry before sacrifice');
            autoAnswer($seat,'MZCHOOSE',$food[0]);
            autoCheck(GetPlayerChampion(3-$seat)->Damage===0,'Waiter declares damage target after sacrifice');
            autoAnswer($seat,'MZCHOOSE',FindChampionMZ(3-$seat));
            autoCheck(GetPlayerChampion(3-$seat)->Damage===4,'Waiter even roll resolves four damage');
        } else {++$odd;autoCheck(count(GACBLFoodChoices($seat))===1,'Waiter odd roll keeps Pastry');}
    }
    autoCheck($even>0 && $odd>0,'Waiter exercises both die parities');
}
echo 'CBL Food cards: '.($checks-$foodBefore)." additional checks passed.\n";
