<?php
chdir(dirname(__DIR__,2));
require 'Core/EngineActionRunner.php';
EngineLoadRootRuntime('GrandArchiveSim');
$checks=0;
function supportCheck($ok,$message) { global $checks; if(!$ok) throw new RuntimeException($message); ++$checks; }
function supportReset($seat,$casella=true) {
    global $playerID;
    InitializeGamestate(); $playerID=$seat; SetTurnPlayer($seat); SetCurrentPhase('MAIN');
    foreach([1,2] as $p) {
        $champ=AddField($p,$casella?'AilaEbfFA9':'LMyKyVC2O9',Owner:$p,Controller:$p);
        $champ->Subcards=$casella?['PGEOxsS9ns','LMyKyVC2O9']:[];
        $champ->Counters=['aria'=>0]; $champ->TurnEffects=[]; $champ->Damage=8;
        for($i=0;$i<10;++$i) AddDeck($p,'ddv1au7t9m');
    }
    AddSong($seat,'KSPb0OSqiu',FaceUp:0);
    supportClear(); $stack=&GetEffectStack(); $stack=[];
    DecisionQueueController::StoreVariable('mzID','myField-0');
}
function supportClear() { foreach([1,2] as $p) { $q=&GetDecisionQueue($p); $q=[]; } }
function supportAnswer($seat,$type,$answer) {
    $dq=new DecisionQueueController();
    supportCheck($dq->NextDecision($seat)->Type===$type,'Expected '.$type);
    $dq->PopDecision($seat); $dq->ExecuteStaticMethods($seat,$answer);
}
foreach([1,2] as $seat) {
    foreach([true,false] as $harmonize) {
        supportReset($seat);
        if($harmonize) SetMacroTurnIndex(json_encode(['CardActivated'=>[$seat=>['Q0WjUaH9Gs'=>1]]]));
        $cardActivatedAbilities['GsqkZRdoMA:0']($seat);
        if($harmonize) {
            supportCheck(GetCounterCount(GetPlayerChampion($seat),'aria')===0,'Aria waits for replacement');
            supportAnswer($seat,'YESNO','YES');
            supportCheck(GetCounterCount(GetPlayerChampion($seat),'aria')===2,'Harmonize gives two aria when replaced');
            supportAnswer($seat,'MZMAYCHOOSE','mySong-0');
            supportCheck(DecisionQueueController::GetVariable('pendingTargetDeclaration')!==null,'New aria can fund subsequent singing');
        } else supportCheck(count(GetDecisionQueue($seat))===0,'No Harmonize means no empower or unaffordable Song prompt');
    }
    supportReset($seat); GetPlayerChampion($seat)->Counters['aria']=2;
    $cardActivatedAbilities['GsqkZRdoMA:0']($seat);
    supportAnswer($seat,'MZMAYCHOOSE','-');
    supportCheck(GetSong($seat)[0]->FaceUp===0,'Singing remains optional without Harmonize');

    foreach([true,false] as $forese) {
        supportReset($seat);
        AddField($seat,$forese?'BoQUtdry1C':'3DCP7WmBpx',Owner:$seat,Controller:$seat);
        AddField(3-$seat,'BoQUtdry1C',Owner:3-$seat,Controller:3-$seat); supportClear();
        $cardActivatedAbilities['MVc3eVZ3TB:0']($seat);
        supportAnswer($seat,'YESNO','YES');
        supportCheck(GetCounterCount(GetPlayerChampion($seat),'aria')===2,'Confession empowers one plus own ally count');
        if($forese) {
            supportAnswer($seat,'MZMAYCHOOSE','-');
            supportCheck(GetSong($seat)[0]->FaceUp===0,'Confession singing can be declined');
        } else supportCheck(count(GetDecisionQueue($seat))===0,'Opponent Forese does not unlock singing');
    }
    supportReset($seat,false);
    $cardActivatedAbilities['MVc3eVZ3TB:0']($seat);
    (new DecisionQueueController())->ExecuteStaticMethods($seat,'-');
    supportCheck(in_array('EMPOWER_PLUS_1',GetPlayerChampion($seat)->TurnEffects),'Non-Casella still empowers');

    supportReset($seat);
    $enterAbilities['5PrFgfyg73:0']($seat);
    supportAnswer($seat,'YESNO','NO');
    supportCheck(in_array('EMPOWER_PLUS_2',GetPlayerChampion($seat)->TurnEffects),'Mentor empowers when replacement declined');
    supportReset($seat);
    $enterAbilities['5PrFgfyg73:0']($seat); supportAnswer($seat,'YESNO','YES');
    supportCheck(GetCounterCount(GetPlayerChampion($seat),'aria')===2,'Mentor can build aria');

    supportReset($seat);
    $sentiments=AddField($seat,'jQio03WVO4',Owner:$seat,Controller:$seat);
    supportClear(); $stack=&GetEffectStack(); $stack=[];
    GetPlayerChampion($seat)->Damage=8;
    $enterAbilities['jQio03WVO4:0']($seat);
    supportCheck(GetPlayerChampion($seat)->Damage===6,'Stirred Sentiments recovers two');
    supportCheck(HasActiveMemory($sentiments),'Stirred Sentiments retains Active Memory');
    AddTurnEffect('myField-1','NO_ABILITIES');
    supportCheck(!HasActiveMemory($sentiments),'Suppression disables Active Memory');
}
foreach([1,2] as $seat) {
    supportReset($seat);
    GetPlayerChampion($seat)->Counters['aria']=2;
    $cardActivatedAbilities['e98gIgkwfC:0']($seat);
    supportAnswer($seat,'MZMAYCHOOSE','mySong-0');
    supportCheck(DecisionQueueController::GetVariable('pendingTargetDeclaration')!==null,'Encore starts normal Song target declaration');
    supportReset($seat,false);
    $cardActivatedAbilities['e98gIgkwfC:0']($seat);
    supportCheck(count(GetDecisionQueue($seat))===0,'Encore requires Casella bonus');
    supportCheck(GetEphemerateCost($seat,'e98gIgkwfC')===3,'Encore Ephemerate costs three');
    supportCheck(!CanPayEphemerate($seat,'e98gIgkwfC'),'Encore cannot Ephemerate without reserve');
    for($i=0;$i<3;++$i) AddHand($seat,'ddv1au7t9m');
    supportCheck(CanPayEphemerate($seat,'e98gIgkwfC'),'Encore Ephemerate does not require Casella bonus');
    foreach([0,1,4,6] as $count) {
        supportReset($seat);
        for($i=0;$i<$count;++$i) AddGraveyard($seat,'uKSqanN2kS');
        AddGraveyard($seat,'e98gIgkwfC');
        AddGraveyard(3-$seat,'uKSqanN2kS');
        $removed=AddGraveyard($seat,'uKSqanN2kS'); $removed->removed=true;
        $cardActivatedAbilities['uKSqanN2kS:0']($seat);
        if($count>0) supportAnswer($seat,'YESNO','YES');
        else (new DecisionQueueController())->ExecuteStaticMethods($seat,'-');
        supportCheck(GetCounterCount(GetPlayerChampion($seat),'aria')===min(4,$count),'Clarity counts only live own water cards and caps at four');
        if($count===0) supportCheck(count(GetDecisionQueue($seat))===0,'Zero Empower does not prompt');
    }
    supportReset($seat);
    $water=AddGraveyard($seat,'uKSqanN2kS');
    supportCheck(HasFloatingMemory($water),'Clarity floats with matching Cleric class');
    $cardActivatedAbilities['uKSqanN2kS:0']($seat);
    supportAnswer($seat,'YESNO','NO');
    supportCheck(in_array('EMPOWER_PLUS_1',GetPlayerChampion($seat)->TurnEffects),'Clarity can keep normal Empower');
    supportReset($seat,false);
    $water=AddGraveyard($seat,'uKSqanN2kS');
    supportCheck(!HasFloatingMemory($water),'Clarity does not float without matching class');
    $cardActivatedAbilities['uKSqanN2kS:0']($seat);
    (new DecisionQueueController())->ExecuteStaticMethods($seat,'-');
    supportCheck(in_array('EMPOWER_PLUS_1',GetPlayerChampion($seat)->TurnEffects),'Clarity empowers non-Casella champions');
}
foreach([1,2] as $seat) {
    foreach([false,true] as $harmonize) {
        supportReset($seat);
        $fractal=AddField($seat,'Hy9TsA17y7',Owner:$seat,Controller:$seat);
        supportClear();
        if($harmonize) SetMacroTurnIndex(json_encode(['CardActivated'=>[$seat=>['Q0WjUaH9Gs'=>1]]]));
        $enterAbilities['Hy9TsA17y7:0']($seat);
        supportCheck(GetPlayerChampion($seat)->Damage===8,'Fractal does not recover before Glimpse');
        if($harmonize) {
            supportCheck(intval(DecisionQueueController::GetVariable('glimpseCount'))===3,'Fractal glimpses three');
            supportAnswer($seat,'MZREARRANGE','Top=ddv1au7t9m,ddv1au7t9m,ddv1au7t9m;Bottom=');
            supportCheck(GetPlayerChampion($seat)->Damage===5,'Fractal recovers three after Glimpse');
            supportCheck(GetPlayerChampion(3-$seat)->Damage===8,'Fractal only recovers its controller');
        } else supportCheck(count(GetDecisionQueue($seat))===0,'Fractal requires Harmonize');
        supportCheck(HasReservable($fractal),'Fractal has Reservable independently of Harmonize');
        $fractal->TurnEffects[]='NO_ABILITIES';
        supportCheck(!HasReservable($fractal),'Suppression disables Fractal Reservable');
    }
    supportReset($seat);
    SetMacroTurnIndex(json_encode(['CardActivated'=>[$seat=>['Q0WjUaH9Gs'=>1]]]));
    $deck=&GetDeck($seat); $deck=[];
    $enterAbilities['Hy9TsA17y7:0']($seat);
    (new DecisionQueueController())->ExecuteStaticMethods($seat,'-');
    supportCheck(GetPlayerChampion($seat)->Damage===5,'Empty deck does not prevent Fractal recovery');
}
foreach([1,2] as $seat) {
    foreach(['hidden','opponent','water','removed','suppressed','noncasella','ready','rested'] as $state) {
        supportReset($seat,$state!=='noncasella');
        $iem=AddField($seat,'Co4e64y6YJ',Owner:$seat,Controller:$seat);
        supportClear();
        $song=GetSong($seat)[0]; $song->FaceUp=1;
        if($state==='hidden') $song->FaceUp=0;
        if($state==='opponent') { $song->FaceUp=0; AddSong(3-$seat,'KSPb0OSqiu',FaceUp:1); }
        if($state==='water') $song->CardID='PeunLtKX0J';
        if($state==='removed') $song->removed=true;
        if($state==='suppressed') $iem->TurnEffects[]='NO_ABILITIES';
        if($state==='rested') $iem->Status=1;
        $allowed=in_array($state,['ready','rested']);
        supportCheck(CanActivateAbility($seat,'myField-1',0)===$allowed,'IEM activation gate: '.$state);
        GetPlayerChampion($seat)->Counters['aria']=2;
        DoActivatedAbility($seat,'myField-1',0);
        if(!$allowed) {
            supportCheck(count(GetBanish($seat))===0,'Invalid IEM activation cannot banish source');
            supportCheck(GetPlayerChampion($seat)->Damage===8,'Invalid IEM activation cannot damage champion');
            continue;
        }
        supportCheck(count(GetBanish($seat))===1 && GetBanish($seat)[0]->CardID==='Co4e64y6YJ','IEM banishes itself as cost');
        supportCheck(GetPlayerChampion($seat)->Damage===11,'IEM deals three damage before singing');
        supportCheck(GetPlayerChampion(3-$seat)->Damage===8,'IEM damage only affects its controller');
        supportAnswer($seat,'MZMAYCHOOSE',$state==='ready'?'mySong-0':'-');
        if($state==='ready') supportCheck(DecisionQueueController::GetVariable('pendingTargetDeclaration')!==null,'IEM can sing an already revealed Song');
        else supportCheck(count(GetBanish($seat))===1,'Declining singing does not refund IEM');
    }
}
foreach([1,2] as $seat) {
    foreach(['sing','decline','nonCasella','protected','fizzle'] as $scenario) {
        supportReset($seat,$scenario !== 'nonCasella');
        GetPlayerChampion($seat)->Counters['aria']=2;
        $source=AddHand($seat,'w6vhzerqIU');
        DecisionQueueController::StoreVariable('mzID','myHand-0');
        DecisionQueueController::StoreVariable('activationTargets',json_encode(['primary'=>[GATargetIdentity('theirField-0')]]));
        if($scenario==='protected') AddTurnEffect('theirField-0','SPELLSHROUD');
        if($scenario==='fizzle') DecisionQueueController::StoreVariable('activationTargetsFizzle','YES');
        $cardActivatedAbilities['w6vhzerqIU:0']($seat);
        $invalid=in_array($scenario,['protected','fizzle']);
        supportCheck(GetPlayerChampion(3-$seat)->Damage===($invalid?8:12),'Scherzo deals four only to a legal target');
        supportCheck(GetPlayerChampion($seat)->Damage===8,'Scherzo does not damage the other champion');
        if(in_array($scenario,['sing','decline'])) {
            supportAnswer($seat,'MZMAYCHOOSE',$scenario==='sing'?'mySong-0':'-');
            supportCheck((DecisionQueueController::GetVariable('pendingTargetDeclaration')!==null)===($scenario==='sing'),'Scherzo singing respects optional choice');
        } else supportCheck(count(GetDecisionQueue($seat))===0,'Invalid target or missing Casella prevents singing');
    }
    supportReset($seat,false);
    supportCheck(ActivationKindleAmount($seat,'w6vhzerqIU')===6,'Scherzo Kindle does not require Casella');
    for($i=0;$i<8;++$i) AddGraveyard($seat,'w6vhzerqIU');
    AddGraveyard($seat,'uKSqanN2kS');
    supportCheck(ActivationKindleReduction('w6vhzerqIU')===6,'Scherzo Kindle caps payment at six');
    $grave=&GetGraveyard($seat); $grave=[];
    AddGraveyard($seat,'w6vhzerqIU'); AddGraveyard($seat,'uKSqanN2kS');
    $gone=AddGraveyard($seat,'w6vhzerqIU'); $gone->removed=true;
    supportCheck(ActivationKindleReduction('w6vhzerqIU')===1,'Kindle excludes water and removed cards');
}
foreach([1,2] as $seat) {
    foreach(['aria','empower','noClass','invalid'] as $scenario) {
        supportReset($seat,$scenario !== 'noClass');
        AddTurnEffect('theirField-0','OMNISHROUD');
        $source=AddHand($seat,'uxCGSWtMfa');
        DecisionQueueController::StoreVariable('mzID','myHand-0');
        $specs=GAActivationTargetSpecs($seat,$source);
        supportCheck($specs[0]['targets']===['theirField-0'],'Haze targets the opponent through champion shroud');
        $target=$scenario==='invalid'?'myField-0':'theirField-0';
        DecisionQueueController::StoreVariable('activationTargets',json_encode(['opponent'=>[GADeclarationIdentity($target,'player')]]));
        $cardActivatedAbilities['uxCGSWtMfa:0']($seat);
        if(in_array($scenario,['aria','empower'])) {
            supportAnswer($seat,'YESNO',$scenario==='aria'?'YES':'NO');
            if($scenario==='aria') supportCheck(GetCounterCount(GetPlayerChampion($seat),'aria')===2,'Haze class bonus can become aria');
            else supportCheck(in_array('EMPOWER_PLUS_2',GetPlayerChampion($seat)->TurnEffects),'Haze class bonus empowers two');
        } else supportCheck(count(GetDecisionQueue($seat))===0,'No bonus or invalid opponent means no Empower prompt');
        RecoverChampion(3-$seat,3);
        supportCheck(GetPlayerChampion(3-$seat)->Damage===($scenario==='invalid'?5:8),'Haze blocks recovery only with a valid opponent');
        RecoverChampion($seat,3);
        supportCheck(GetPlayerChampion($seat)->Damage===5,'Haze controller can still recover');
        ExpireEffects(true); ExpireEffects(false);
        RecoverChampion(3-$seat,2);
        supportCheck(GetPlayerChampion(3-$seat)->Damage===($scenario==='invalid'?3:6),'Haze expires at the turn boundary');
    }
}
foreach([1,2] as $seat) {
    foreach(['own','opponent','stolen','protected'] as $scenario) {
        supportReset($seat);
        $controller=$scenario==='own'?$seat:3-$seat;
        $owner=$scenario==='stolen'?$seat:$controller;
        AddField($controller,'BoQUtdry1C',Owner:$owner,Controller:$controller); supportClear();
        $ref=$controller===$seat?'myField-1':'theirField-1';
        $source=AddHand($seat,'bbUAk25wyh');
        $data=['mode'=>['mode'=>'0'],'primary'=>[GATargetIdentity($ref)]];
        $source->Counters['activationTargets']=json_encode($data);
        DecisionQueueController::StoreVariable('mzID','myHand-0');
        DecisionQueueController::StoreVariable('activationTargets',json_encode($data));
        if($scenario==='protected') AddTurnEffect($ref,'SPELLSHROUD');
        $specs=GAActivationTargetSpecs($seat,$source);
        supportCheck(count($specs)===2,'Suppress mode requires an ally target');
        supportCheck(!in_array('myField-0',$specs[1]['targets']),'Suppress cannot target champions');
        $cardActivatedAbilities['bbUAk25wyh:0']($seat);
        $banished=array_values(array_filter(GetBanish($owner),fn($o)=>!$o->removed));
        supportCheck(count($banished)===($scenario==='protected'?0:1),'Only a legal ally is suppressed');
        if($scenario!=='protected') {
            supportCheck(in_array('SUPPRESSED',$banished[0]->TurnEffects),'Suppression schedules the return');
            DecisionQueueController::CleanupRemovedCards();
            BeforeEndPhase(); DecisionQueueController::CleanupRemovedCards();
            $returned=array_values(array_filter(GetField($owner),fn($o)=>!$o->removed && $o->CardID==='BoQUtdry1C'));
            supportCheck(count($returned)===1 && $returned[0]->Controller===$owner,'Suppressed ally returns under owner control');
        }
    }
    foreach(['aria','empower','nonCasella'] as $scenario) {
        supportReset($seat,$scenario!=='nonCasella');
        $source=AddHand($seat,'bbUAk25wyh');
        $source->Counters['activationTargets']=json_encode(['mode'=>['mode'=>'1']]);
        DecisionQueueController::StoreVariable('mzID','myHand-0');
        DecisionQueueController::StoreVariable('activationTargets',$source->Counters['activationTargets']);
        supportCheck(count(GAActivationTargetSpecs($seat,$source))===1,'Empower mode needs no ally target');
        $cardActivatedAbilities['bbUAk25wyh:0']($seat);
        if($scenario!=='nonCasella') supportAnswer($seat,'YESNO',$scenario==='aria'?'YES':'NO');
        else (new DecisionQueueController())->ExecuteStaticMethods($seat,'-');
        if($scenario==='aria') supportCheck(GetCounterCount(GetPlayerChampion($seat),'aria')===3,'Vortex can grant three aria');
        else supportCheck(in_array('EMPOWER_PLUS_3',GetPlayerChampion($seat)->TurnEffects),'Vortex empowers three without requiring Casella');
        supportCheck(count(GetBanish($seat))===0 && count(GetBanish(3-$seat))===0,'Empower does not suppress anything');
    }
}
foreach([1,2] as $seat) {
    foreach(['own','opponent','protected'] as $scenario) {
        supportReset($seat);
        AddField($seat,'xWVqUTczMK',Owner:$seat,Controller:$seat); supportClear();
        $stack=&GetEffectStack(); $stack=[];
        DecisionQueueController::StoreVariable('mzID','myField-1');
        if($scenario==='protected') AddTurnEffect('theirField-0','SPELLSHROUD');
        $enterAbilities['xWVqUTczMK:0']($seat);
        $choice=(new DecisionQueueController())->NextDecision($seat);
        supportCheck($choice!==null && $choice->Type==='MZCHOOSE','Vocal Warm Up chooses a champion');
        if($scenario==='protected') supportCheck(!in_array('theirField-0',explode('&',$choice->Param)),'Protected champion excluded');
        $target=$scenario==='opponent'?'theirField-0':'myField-0';
        supportAnswer($seat,'MZCHOOSE',$target);
        supportCheck(GetZoneObject($target)->Damage===10,'Vocal Warm Up deals two to chosen champion');
    }
    foreach(['aria','empower','poor','noClass','suppressed'] as $scenario) {
        supportReset($seat,$scenario!=='noClass');
        $source=AddField($seat,'xWVqUTczMK',Owner:$seat,Controller:$seat); supportClear();
        $stack=&GetEffectStack(); $stack=[];
        $source->Status=1;
        if($scenario==='suppressed') AddTurnEffect('myField-1','NO_ABILITIES');
        for($i=0;$i<($scenario==='poor'?3:4);++$i) AddHand($seat,'ddv1au7t9m');
        $valid=in_array($scenario,['aria','empower']);
        supportCheck(CanActivateAbility($seat,'myField-1',0)===$valid,'Vocal Warm Up checks class, suppression and reserve affordability: '.$scenario);
        DoActivatedAbility($seat,'myField-1',0);
        if(!$valid) {
            supportCheck(count(GetMemory($seat))===0 && !$source->removed,'Invalid activation pays no costs');
            supportCheck(count(GetDecisionQueue($seat))===0,'Invalid activation queues no effects');
            continue;
        }
        supportCheck(count(GetGraveyard($seat))===1,'Vocal Warm Up sacrificed as activation cost');
        for($i=0;$i<4;++$i) {
            $choices=ZoneSearch('myHand');
            supportAnswer($seat,'MZCHOOSE',$choices[0]);
            DecisionQueueController::CleanupRemovedCards();
        }
        supportCheck(count(GetMemory($seat))===4,'Four reserve paid before memory draw');
        supportAnswer($seat,'YESNO',$scenario==='aria'?'YES':'NO');
        supportCheck(count(GetMemory($seat))===5,'One card drawn into memory after Empower decision');
        if($scenario==='aria') supportCheck(GetCounterCount(GetPlayerChampion($seat),'aria')===2,'Vocal Warm Up grants two aria when replaced');
        else supportCheck(in_array('EMPOWER_PLUS_2',GetPlayerChampion($seat)->TurnEffects),'Vocal Warm Up empowers two');
    }
}
// Kizuna listens at activation, with a separate, respondable buff trigger.
foreach([1,2] as $seat) {
    foreach([true,false] as $casella) {
        supportReset($seat,$casella);
        GetPlayerChampion($seat)->Counters['aria']=2;
        $enterAbilities['8NlodaRGjB:0']($seat);
        if($casella) {
            supportAnswer($seat,'MZMAYCHOOSE','mySong-0');
            supportCheck(DecisionQueueController::GetVariable('pendingTargetDeclaration')!==null,'Kizuna entry starts Song activation');
            supportReset($seat);
            GetPlayerChampion($seat)->Counters['aria']=2;
            $enterAbilities['8NlodaRGjB:0']($seat);
            supportAnswer($seat,'MZMAYCHOOSE','-');
            supportCheck(GetSong($seat)[0]->FaceUp===0,'Kizuna singing may be declined');
        } else supportCheck(count(GetDecisionQueue($seat))===0,'Kizuna entry needs Casella bonus');
    }
    foreach(['valid','equal','above','opponent','melody','suppressed','removed','changed','departed'] as $case) {
        supportReset($seat,false);
        $source=AddField($seat,'8NlodaRGjB',Owner:$seat,Controller:$seat);
        supportClear(); $stack=&GetEffectStack(); $stack=[];
        $source->Counters['buff']=$case==='equal'?2:($case==='above'?3:0);
        if($case==='suppressed') AddTurnEffect('myField-1','NO_ABILITIES');
        if($case==='removed') $source->Remove();
        $id=$case==='melody'?'w6vhzerqIU':'KSPb0OSqiu';
        DecisionQueueController::StoreVariable('DispatchingActivation','YES');
        DispatchMacroListeners('CardActivationDeclared',$case==='opponent'?3-$seat:$seat,
            ['cardID'=>$id,'type'=>CardType($id),'element'=>CardElement($id),'targets'=>'{}'],['Field']);
        DecisionQueueController::ClearVariable('DispatchingActivation');
        $expected=in_array($case,['valid','changed','departed'],true);
        supportCheck(count(GetEffectStack())===($expected?1:0),'Kizuna trigger eligibility: '.$case);
        supportCheck(GetCounterCount($source,'buff')===($case==='equal'?2:($case==='above'?3:0)),'Buff waits for trigger resolution');
        if($expected) {
            if($case==='changed') $source->Counters['buff']=2;
            if($case==='departed') {
                $source->Remove();
                DecisionQueueController::CleanupRemovedCards();
                $replacement=AddField($seat,'8NlodaRGjB',Owner:$seat,Controller:$seat);
            }
            supportClear(); ResolveTopOfEffectStack();
            supportCheck(GetCounterCount($source,'buff')===($case==='valid'?1:($case==='changed'?2:0)),'Kizuna rechecks buff threshold on resolution');
            if($case==='departed') supportCheck(GetCounterCount($replacement,'buff')===0,'A replacement Kizuna does not inherit the old trigger');
        }
    }
    // Exercise real Song costs and the EffectStackOpportunity dispatch, not just the listener.
    supportReset($seat);
    GetPlayerChampion($seat)->Counters['aria']=8;
    $source=AddField($seat,'8NlodaRGjB',Owner:$seat,Controller:$seat);
    GetSong($seat)[0]->FaceUp=1; // Repeat singing avoids an unrelated Premiere ordering prompt.
    foreach([1,2] as $p) { SetShortcutPreferencesState($p,['holdPriority'=>true]); AddHand($p,'KSPb0OSqiu'); }
    supportClear(); $stack=&GetEffectStack(); $stack=[];
    supportCheck(GASingSong($seat,'mySong-0'),'Kizuna observes actual singing');
    $resume=array_values(array_filter(GetDecisionQueue($seat),fn($d)=>str_starts_with($d->Param,'GADeclareTarget|')))[0];
    $parts=explode('|',$resume->Param); array_shift($parts);
    $customDQHandlers['GADeclareTarget']($seat,$parts,'theirField-0');
    supportClear(); $customDQHandlers['EffectStackOpportunity']($seat,[],'-');
    supportCheck(GetPlayerChampion($seat)->Counters['aria']===6,'Song pays aria before Kizuna trigger');
    supportCheck(count(GetEffectStack())===2 && GetEffectStack()[1]->TriggerType==='DTR_EVENT','Kizuna trigger goes above activated Song');
    NegateCardActivation(3-$seat,'EffectStack-0');
    supportClear(); ResolveTopOfEffectStack();
    supportCheck(GetCounterCount($source,'buff')===1,'Negating Song does not undo Kizuna activation trigger');
}
echo "PASS: $checks CBL Song support checks\n";
