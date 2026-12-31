<?php
require __DIR__.'/test-ga-cbl-attack.php';
$charonBefore=$checks;
function charonDeck($seat) {
    $deck=&GetDeck($seat);$deck=[];
    AddDeck($seat,'ddv1au7t9m');AddDeck($seat,'3xJ0Nfvr5s');AddDeck($seat,'ddv1au7t9m');
}
foreach([1,2] as $seat) {
    spellSetup($seat);$source=AddField($seat,'atE924DCnV',Owner:$seat,Controller:$seat);
    autoAnswer($seat,'MZREARRANGE','Top=ddv1au7t9m,ddv1au7t9m;Bottom=');
    $state=json_decode(GetMacroGameIndex(),true);
    autoCheck($state['cblCascade'][strval($source->UniqueID)]===1,'Charon initial entry advances cascade');
    for($step=2;$step<=5;++$step) {
        charonDeck($seat);$hand=autoLive(GetHand($seat));
        QueueEnterTriggeredAbility($seat,$source->GetMzID());
        if($step===3) autoAnswer($seat,'MZREARRANGE','Top=ddv1au7t9m,3xJ0Nfvr5s;Bottom=');
        autoCheck(autoLive(GetHand($seat))===$hand+intval(in_array($step,[2,4],true)),'Charon cascade step '.$step);
        autoCheck(empty(GetDecisionQueue($seat)),'Charon finishes step '.$step);
    }
    // A Fractal with no Enter ability must trigger Charon. Remove its generated
    // Enter temporarily to exercise precisely that engine boundary.
    spellSetup($seat);$source=autoField($seat,'atE924DCnV');charonDeck($seat);
    $saved=$GLOBALS['enterAbilities']['3xJ0Nfvr5s:0'];unset($GLOBALS['enterAbilities']['3xJ0Nfvr5s:0']);
    try {
        AddField(3-$seat,'3xJ0Nfvr5s',Owner:3-$seat,Controller:3-$seat);
        autoCheck(autoLive(GetHand($seat))===0,'Opponent Fractal does not retrigger Charon');
        AddField($seat,'3xJ0Nfvr5s',Owner:$seat,Controller:$seat);
        autoCheck(autoLive(GetHand($seat))===1,'Own Fractal without Enter retriggers Charon');
        AddTurnEffect($source->GetMzID(),'NO_ABILITIES');
        AddField($seat,'3xJ0Nfvr5s',Owner:$seat,Controller:$seat);
        autoCheck(empty(GetDecisionQueue($seat)),'Suppressed Charon does not retrigger');
        autoCheck(json_decode(GetMacroGameIndex(),true)['cblCascade'][strval($source->UniqueID)]===2,'Suppression does not advance cascade');
    } finally {$GLOBALS['enterAbilities']['3xJ0Nfvr5s:0']=$saved;}
    // The Fractal listener itself can be negated before it creates an Enter trigger.
    spellSetup($seat);$source=autoField($seat,'atE924DCnV');
    $fractal=autoField($seat,'3xJ0Nfvr5s');
    $state=json_decode(GetMacroGameIndex(),true);$prior=$state['cblCascade'][strval($source->UniqueID)];
    DecisionQueueController::StoreVariable('ResolvingEffectStack','YES');
    GACBLFractalEntered($fractal);
    $event=GetLiveEffectStackEntries()[0];
    autoCheck($event->TriggerType==='DTR_EVENT','Fractal retrigger has its own response window');
    autoCheck(json_decode(GetMacroGameIndex(),true)['cblCascade'][strval($source->UniqueID)]===$prior,'Fractal listener does not advance cascade until resolved');
    $event->Remove();autoClear();DecisionQueueController::StoreVariable('ResolvingEffectStack','NO');
    autoCheck(json_decode(GetMacroGameIndex(),true)['cblCascade'][strval($source->UniqueID)]===$prior,'Negated Fractal listener leaves cascade unchanged');
    // Hold the trigger before its response window, then negate it.
    spellSetup($seat);DecisionQueueController::StoreVariable('ResolvingEffectStack','YES');
    $source=AddField($seat,'atE924DCnV',Owner:$seat,Controller:$seat);
    $entry=GetLiveEffectStackEntries()[0];
    autoCheck(intval($entry->Counters['cblCascadeStep'])===1,'Cascade is captured before response');
    $entry->Remove();autoClear();DecisionQueueController::StoreVariable('ResolvingEffectStack','NO');charonDeck($seat);
    QueueEnterTriggeredAbility($seat,$source->GetMzID());
    autoCheck(autoLive(GetHand($seat))===1,'Negating first trigger does not repeat first cascade');
    // Trigger survives source departure with its snapshotted cascade number.
    spellSetup($seat);DecisionQueueController::StoreVariable('ResolvingEffectStack','YES');
    $source=AddField($seat,'atE924DCnV',Owner:$seat,Controller:$seat);$source->Remove();
    DecisionQueueController::StoreVariable('ResolvingEffectStack','NO');ResolveTopOfEffectStack();
    autoAnswer($seat,'MZREARRANGE','Top=ddv1au7t9m,ddv1au7t9m;Bottom=');
    autoCheck(empty(GetDecisionQueue($seat)),'Departed Charon still resolves Glimpse');
}
echo 'CBL Charon: '.($checks-$charonBefore)." additional checks passed.\n";
