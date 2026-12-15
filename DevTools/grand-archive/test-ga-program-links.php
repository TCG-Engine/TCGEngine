<?php
chdir(dirname(__DIR__,2));
require 'Core/EngineActionRunner.php';
EngineLoadRootRuntime('GrandArchiveSim');
$checks=0;
function programCheck($ok,$label) { global $checks; if(!$ok) throw new RuntimeException($label); ++$checks; }
function programClear() { foreach([1,2] as $p) { $q=&GetDecisionQueue($p); $q=[]; } $s=&GetEffectStack(); $s=[]; }
function programReset($seat) {
    global $playerID;
    InitializeGamestate(); $playerID=$seat; SetTurnPlayer($seat); SetCurrentPhase('MAIN');
    foreach([1,2] as $p) AddField($p,'sPBk7xPbXw',Owner:$p,Controller:$p,Subcards:['LMyKyVC2O9','tafqldAGRF','pNiyaGlIe7']);
    programClear();
}
function programAlly($owner) {
    $obj=AddField($owner,'BoQUtdry1C',Owner:$owner,Controller:$owner);
    $obj->Counters['_overrides']['subtypes']='AUTOMATON';
    return $obj;
}
function programAnswer($seat,$type,$answer) {
    $dq=new DecisionQueueController(); $next=$dq->NextDecision($seat);
    programCheck($next !== null && $next->Type===$type,'Expected '.$type.' got '.($next->Type ?? 'none'));
    $dq->PopDecision($seat); $dq->ExecuteStaticMethods($seat,$answer);
}
foreach([1,2] as $seat) foreach([$seat,3-$seat] as $owner) {
    foreach(['cwoVi9Ux6I'=>4,'Y0RA2t3NCh'=>2,'uYtifa65aO'=>1,'97tIIqzblM'=>0,'L3BdN3gCiF'=>0] as $id=>$life) {
        programReset($seat); $host=programAlly($owner); $twin=programAlly($owner);
        AddField($seat,'BoQUtdry1C',Owner:$seat,Controller:$seat); // Non-Automaton.
        $source=AddField($seat,$id,Owner:$seat,Controller:$seat); programClear();
        $base=ObjectCurrentHP($host);
        $choices=GAActivationTargetSpecs($seat,$source);
        programCheck(in_array($host->GetMzID(),$choices[0]['targets'],true),'Own and opposing Automatons selectable');
        programCheck(count($choices[0]['targets'])===2,'Only Automaton allies selectable');
        programCheck(!HasActiveMemory($source),'Unlinked Program has no active memory');
        CreateAllyLink($seat,$source->GetMzID(),$host->GetMzID());
        programCheck(GAProgramLinkedAlly($source)===$host,'Link resolves original object');
        programCheck(ObjectCurrentHP($host)===$base+$life,'Linked life modifier applies across controllers');
        programCheck(ObjectCurrentHP($twin)===$base,'Same-name twin is unaffected');
        programCheck(HasVigor($host)===($id==='97tIIqzblM'),'Vigor grant');
        programCheck(HasIntercept($host)===($id==='Y0RA2t3NCh'),'Intercept grant');
        programCheck(HasSpellshroud($host)===($id==='Y0RA2t3NCh'),'Spellshroud grant');
        programCheck(GAWakeUpLocked($host)===($id==='cwoVi9Ux6I'),'Wake-up restriction');
        programCheck(HasActiveMemory($source)===($id==='uYtifa65aO'),'Memory conditional active memory');
        if($id==='cwoVi9Ux6I') {
            DecisionQueueController::StoreVariable('mzID',$source->GetMzID());
            $enterAbilities[$id.':0']($seat);
            programCheck($host->Status===1,'Freeze Enter rests linked ally');
            WakeupCard($owner,$host->GetMzID());
            programCheck($host->Status===1,'Freeze prevents explicit wake-up');
        }
        if($id==='uYtifa65aO') {
            programCheck(in_array($source->GetMzID(),explode('&',GetMaterializeFloatingChoices($seat)),true),'Linked Memory offered as materialization payment');
            $host->Counters['_overrides']['subtypes']='HUMAN';
            programCheck(!HasActiveMemory($source),'Memory loses payment ability when host stops being Automaton');
            $host->Counters['_overrides']['subtypes']='AUTOMATON';
        }
        if($id==='L3BdN3gCiF') {
            GADTRPhaseEvents($seat,'BeginRecollection');
            programCheck(GetCounterCount($host,'buff')===1,'Upgrade buffs linked ally on controller recollection');
        }
        AddTurnEffect($source->GetMzID(),'NO_ABILITIES');
        programCheck(!HasVigor($host) && !HasIntercept($host) && !HasSpellshroud($host) && !GAWakeUpLocked($host),'Suppressed Program grants no keywords or wake lock');
        programCheck(ObjectCurrentHP($host)===$base+GetCounterCount($host,'buff'),'Suppressed Program grants no life');
        programCheck(!HasActiveMemory($source),'Suppressed Memory cannot pay');
        $source->TurnEffects=[];
        $host->Remove();
        programCheck(GAProgramLinkedAlly($source)===null && GetLinkedAllyMZ($seat,$source)===null,'Dead host cannot redirect link to same-name twin');
        programCheck(ObjectCurrentHP($twin)===$base,'Twin stays unaffected after host leaves');
    }
}
foreach([1,2] as $seat) {
    foreach(['cwoVi9Ux6I','Y0RA2t3NCh','uYtifa65aO','97tIIqzblM','L3BdN3gCiF'] as $id) foreach([false,true] as $depart) {
        programReset($seat); $host=programAlly(3-$seat); $twin=programAlly(3-$seat); programClear();
        AddHand($seat,$id); for($i=0;$i<6;++$i) AddHand($seat,'ddv1au7t9m');
        AddHand(3-$seat,'KSPb0OSqiu'); for($i=0;$i<3;++$i) AddHand(3-$seat,'ddv1au7t9m');
        programCheck(ActionMap('myHand-0')==='PLAY','Actual Program activation starts');
        programAnswer($seat,'MZCHOOSE',$host->GetMzID());
        for($i=0;$i<CardCost_reserve($id);++$i) {
            $refs=array_values(array_filter(ZoneSearch('myHand'),fn($r)=>!GetZoneObject($r)->removed));
            programAnswer($seat,'MZCHOOSE',$refs[0]);
        }
        programCheck(count(array_filter(GetMemory($seat),fn($c)=>!$c->removed))===CardCost_reserve($id),'Program pays printed reserve cost');
        if($depart) $host->Remove();
        foreach([1,2] as $p) { $q=&GetDecisionQueue($p); $q=[]; }
        ResolveTopOfEffectStack();
        $sources=array_values(array_filter(GetField($seat),fn($c)=>!$c->removed && $c->CardID===$id));
        programCheck(count($sources)===($depart?0:1),'Program resolves only when original host remains legal');
        if(!$depart) programCheck(GAProgramLinkedAlly($sources[0])===$host,'Actual activation attaches to declared host');
        else programCheck(count(array_filter(GetGraveyard($seat),fn($c)=>!$c->removed && $c->CardID===$id))===1,'Lost-target Program goes to graveyard');
        programCheck(empty($twin->Subcards),'No replacement link to same-name twin');
    }
    programReset($seat); AddHand($seat,'uYtifa65aO');
    for($i=0;$i<3;++$i) AddHand($seat,'ddv1au7t9m');
    ActionMap('myHand-0');
    programCheck(!GetHand($seat)[0]->removed && count(GetEffectStack())===0,'No Automaton means activation cannot begin');
    programReset($seat); $host=programAlly($seat);
    $source=AddField($seat,'uYtifa65aO',Owner:$seat,Controller:$seat); programClear();
    CreateAllyLink($seat,$source->GetMzID(),$host->GetMzID());
    $before=ObjectCurrentHP($host);
    $customDQHandlers['PAYFLOATING']($seat,[1],$source->GetMzID());
    programCheck($source->removed,'Memory sacrificed for a memory payment');
    programCheck(ObjectCurrentHP($host)===$before-1,'Paying active memory removes linked life bonus');
    programReset($seat); $host=programAlly($seat);
    $source=AddField($seat,'cwoVi9Ux6I',Owner:$seat,Controller:$seat); programClear();
    CreateAllyLink($seat,$source->GetMzID(),$host->GetMzID()); $host->Status=1;
    SetTurnNumber(3); WakeUpPhase();
    programCheck($host->Status===1,'Freeze blocks normal wake-up phase');
    $source->Remove(); WakeupCard($seat,$host->GetMzID());
    programCheck($host->Status===2,'Wake-up works after Freeze leaves');
}
foreach([1,2] as $seat) {
    programReset($seat); $host=programAlly(3-$seat); programClear();
    $source=AddField($seat,'uYtifa65aO',Owner:$seat,Controller:$seat);
    programAnswer($seat,'MZCHOOSE',$host->GetMzID());
    programCheck(GAProgramLinkedAlly($source)===$host,'Direct entry chooses and links opposing Automaton');
    $host->Counters['_overrides']['subtypes']='HUMAN';
    GACheckProgramLinks();
    programCheck($source->removed,'Losing Automaton subtype sacrifices linked Program');
    programReset($seat);
    $source=AddField($seat,'uYtifa65aO',Owner:$seat,Controller:$seat);
    programCheck($source->removed,'Direct entry without valid host sacrifices Program');
    programReset($seat); $host=programAlly($seat); programClear();
    $first=AddField($seat,'Y0RA2t3NCh',Owner:$seat,Controller:$seat);
    programAnswer($seat,'MZCHOOSE',$host->GetMzID());
    $second=AddField($seat,'Y0RA2t3NCh',Owner:$seat,Controller:$seat);
    programAnswer($seat,'MZCHOOSE',$host->GetMzID());
    $before=ObjectCurrentHP($host);
    programCheck(count(GetLinkedCards($host))===2,'Identical Programs remain independent links');
    DoSacrificeFighter($seat,$first->GetMzID());
    programCheck(ObjectCurrentHP($host)===$before-2 && HasSpellshroud($host),'Removing one identical link preserves the other');
    DoSacrificeFighter($seat,$host->GetMzID());
    programCheck(count(array_filter(GetField($seat),fn($c)=>!$c->removed && $c->CardID==='Y0RA2t3NCh'))===0,'Host death sacrifices remaining linked Program');
}
echo "Program links: $checks checks passed\n";
