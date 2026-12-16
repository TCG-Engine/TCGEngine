<?php
require __DIR__.'/test-ga-cbl-veltech.php';
$endBefore=$checks;
foreach([1,2] as $seat) {
    foreach(['BeginEnd','GrantedAbility'] as $macro) foreach([false,true] as $accept) {
        spellSetup($seat);$source=autoField($seat,'EBPHLwrK4c');autoCheck(HasStealth($source),'Vaporwave has printed stealth');
        GADTRQueueEvent($source,$macro);autoAnswer($seat,'YESNO',$accept?'YES':'NO');
        autoCheck(autoLive(GetGraveyard($seat))===intval($accept),'Vaporwave optional mill '.$macro);
    }
    spellSetup($seat);$source=autoField($seat,'EBPHLwrK4c');
    DispatchMacroListeners('CardActivationDeclared',$seat,['cardID'=>'Q0WjUaH9Gs','element'=>'WATER','type'=>'ACTION','targets'=>'{}'],['Field','GlobalEffects']);
    autoAnswer($seat,'YESNO','YES');autoCheck(autoLive(GetGraveyard($seat))===1,'Own Harmony triggers Vaporwave');
    DispatchMacroListeners('CardActivationDeclared',3-$seat,['cardID'=>'Q0WjUaH9Gs','element'=>'WATER','type'=>'ACTION','targets'=>'{}'],['Field','GlobalEffects']);
    autoCheck(empty(GetDecisionQueue($seat)),'Opponent Harmony does not trigger Vaporwave');
    AddTurnEffect($source->GetMzID(),'NO_ABILITIES');GADTRPhaseEvents($seat,'BeginEnd');autoCheck(empty(GetDecisionQueue($seat)),'Suppressed Vaporwave does not trigger');
    foreach([2,3] as $misses) {
        spellSetup($seat);$source=autoField($seat,'DralH0fRQe');$deck=&GetDeck($seat);$deck=[];
        for($i=0;$i<$misses;++$i)AddDeck($seat,'ddv1au7t9m');AddDeck($seat,'DralH0fRQe');
        GADTRPhaseEvents($seat,'BeginEnd');
        autoCheck(autoLive(GetHand($seat))===intval($misses<3),'Idyll scavenges at most three');
        autoCheck(!empty($source->Counters['cblIdyllUsed'])===($misses<3),'Idyll loses ability only on success');
        autoCheck(IsSiegeable($source),'Idyll keeps siegeable after using scavenge');
        if($misses<3)autoCheck(!GADTRQueueEvent($source,'BeginEnd'),'Successful Idyll no longer triggers');
        else {GADTRPhaseEvents($seat,'BeginEnd');autoCheck(autoLive(GetHand($seat))===1,'Failed Idyll can scavenge next end phase');}
    }
}
echo 'CBL end-phase utility: '.($checks-$endBefore)." additional checks passed.\n";
