<?php
require __DIR__.'/test-ga-cbl-activated.php';
$veltechBefore=$checks;
foreach([1,2] as $seat) {
    foreach([0,1,2] as $reveals) {
        spellSetup($seat);$sales=autoField($seat,'oDqijJDYt1');
        AddHand($seat,'sCTRBfADXs');AddMemory($seat,'sCTRBfADXs');AddHand($seat,'oDqijJDYt1');
        $deck=&GetDeck($seat);$deck=[];for($i=0;$i<3;++$i)AddDeck($seat,'ddv1au7t9m');AddDeck($seat,'sCTRBfADXs');
        autoCheck(count(GACBLVelTechItems($seat,['Hand','Memory']))===2,'Salesperson reveal excludes VelTech allies');
        DoAllyDestroyed($seat,$sales->GetMzID());
        autoAnswer($seat,'MZMULTICHOOSE',$reveals===0?'-':($reveals===1?'myHand-0':'myHand-0&myMemory-0'));
        autoCheck(autoLive(GetHand($seat))===2+intval($reveals>0),'Salesperson scavenge limit grows by two per reveal');
        autoCheck(autoLive(GetMemory($seat))===1,'Salesperson reveals without moving memory card');
    }
    foreach([false,true] as $pay) foreach([false,true] as $choose) {
        spellSetup($seat);AddHand($seat,'ddv1au7t9m');AddHand($seat,'ddv1au7t9m');AddGraveyard($seat,'sCTRBfADXs');
        AddField($seat,'cE6ObMA56D',Owner:$seat,Controller:$seat);
        autoAnswer($seat,'YESNO',$pay?'YES':'NO');
        if($pay) {
            for($i=0;$i<2;++$i)autoAnswer($seat,'MZCHOOSE',pairLiveHand()[0]);
            autoAnswer($seat,'MZMAYCHOOSE',$choose?'myGraveyard-0':'-');
        }
        autoCheck(autoLive(GetMemory($seat))===($pay?2+intval($choose):0),'Technician pays reserve before return; returned Pistol enters normally');
        autoCheck(autoLive(GetGraveyard($seat))===intval(!$pay||!$choose),'Technician optional return moves only chosen card');
    }
    spellSetup($seat);AddGraveyard($seat,'sCTRBfADXs');AddField($seat,'cE6ObMA56D',Owner:$seat,Controller:$seat);
    autoCheck(empty(GetDecisionQueue($seat)),'Unaffordable Technician does not offer payment');
    spellSetup($seat);AddGraveyard($seat,'oDqijJDYt1');autoCheck(GACBLVelTechItems($seat,['Graveyard'],2)===[],'Technician excludes non-items');
}
echo 'CBL VelTech recovery: '.($checks-$veltechBefore)." additional checks passed.\n";
