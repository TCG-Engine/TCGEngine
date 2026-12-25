<?php
// Delayed triggers are game state, independent of the card that created them.
function GACBLScheduleEnd($player,$cardID,$ownEnd=false,$uid=0) {
    $state=json_decode(GetMacroGameIndex() ?: '{}',true) ?: [];
    $state['cblDelayedEnd'][]=['player'=>intval($player),'cardID'=>$cardID,'own'=>boolval($ownEnd),'uid'=>intval($uid)];
    SetMacroGameIndex(json_encode($state));
}
function GACBLDelayedEnd($turnPlayer) {
    $state=json_decode(GetMacroGameIndex() ?: '{}',true) ?: [];$ready=[];$pending=[];
    foreach($state['cblDelayedEnd'] ?? [] as $entry) {
        if(!$entry['own'] || $entry['player']===intval($turnPlayer)) $ready[]=$entry;
        else $pending[]=$entry;
    }
    $state['cblDelayedEnd']=$pending;SetMacroGameIndex(json_encode($state));
    BeginTriggeredAbilityBatch();
    foreach($ready as $entry) QueueTriggeredAbility($entry['player'],$entry['cardID'],'DTR_EVENT',[
        'dtrEventMacro'=>'GrantedAbility','dtrEventUID'=>strval($entry['uid'])]);
    EndTriggeredAbilityBatch();
}
function GACBLCindersEnd($player) {
    $ref=FindChampionMZ($player);$obj=$ref===null?null:GetZoneObject($ref);if($obj===null)return;
    $amount=min(3,max(0,GetCounterCount($obj,'preparation')));
    RemoveCounters($player,$ref,'preparation',$amount);
    for($i=0;$i<$amount;++$i) DealDamage($player,'NDdFzKqwsu',$ref,2);
}
function GACBLFireDiscardChoices($player) {
    return array_values(array_filter(array_merge(ZoneSearch('myHand',forPlayer:$player),ZoneSearch('myMemory',forPlayer:$player)),fn($ref)=>PropertyContains(EffectiveCardElement(GetZoneObject($ref)),'FIRE')));
}
function GACBLStokeDiscard($player,$selected) {
    $memory=0;$hand=0;$legal=GACBLFireDiscardChoices($player);
    $refs=array_unique(explode('&',strval($selected)));rsort($refs,SORT_NATURAL);
    foreach($refs as $ref) {
        if(!in_array($ref,$legal,true))continue;
        $obj=GetZoneObject($ref);if($obj===null || $obj->removed)continue;
        $zone=$obj->Location;DoDiscardCard($player,$ref);
        if($obj->removed) {if($zone==='Memory')++$memory;else ++$hand;}
    }
    DrawIntoMemory($player,$memory);Draw($player,$hand);
}
function GACBLStokeEnd($player) {
    $refs=ZoneSearch('myGraveyard',forPlayer:$player);
    foreach(array_reverse($refs) as $ref) {
        $obj=GetZoneObject($ref);
        if($obj!==null && !$obj->removed && PropertyContains(EffectiveCardElement($obj),'FIRE')) MZMove($player,$ref,'myBanish');
    }
}
function GACBLDeadeyeChoices($player) {
    return array_values(array_filter(GACBLVelTechItems($player,['Memory'],3),fn($ref)=>PropertyContains(EffectiveCardSubtypes(GetZoneObject($ref)),'GUN')));
}
function GACBLReturnDelayedItem($player) {
    $ref=FindFieldMzByUniqueID(intval(DecisionQueueController::GetVariable('dtrEventUID')));
    $obj=$ref===''?null:GetZoneObject($ref);
    if($obj!==null && !$obj->removed) MZMove($player,$ref,intval($obj->Owner)===$player?'myMemory':'theirMemory');
}
function GACBLSongwardenLevel($player) {
    foreach(GetField($player) as $obj) {
        if($obj->removed || $obj->CardID!=='OT7Dx6Kp4i' || HasNoAbilities($obj) || !empty($obj->Counters['cblSongwardenUsed']))continue;
        $obj->Counters['cblSongwardenUsed']=1;GADTRQueueEvent($obj,'GrantedAbility');
    }
}
function GACBLHasActivatedAction($player) {
    foreach(CardActivatedTurnCards($player) as $id=>$count) if($count>0 && PropertyContains(CardType($id),'ACTION'))return true;
    return false;
}
function GACBLActionLocked($player) {
    $champ=GetPlayerChampion($player);return $champ!==null && in_array('CBL_RISING_AMPLITUDE',$champ->TurnEffects ?? [],true);
}
function GACBLIgnitiveHit($player) {
    $ref=FindFieldMzByUniqueID(intval(DecisionQueueController::GetVariable('HitCombatTargetUniqueID')));
    $target=$ref===''?null:GetZoneObject($ref);
    if($target!==null && PropertyContains(EffectiveCardType($target),'CHAMPION')) AddGlobalEffects($player,'CBL_UNPREVENTABLE_MUSIC');
}
function GACBLMusicUnpreventable($player,$source) {
    $info=ResolveDamageSourceCardInfo($source,$player);$owner=intval($info['controller'] ?? $info['obj']->Controller ?? $player);
    if(GlobalEffectCount($owner,'CBL_UNPREVENTABLE_MUSIC')<=0)return false;
    $types=$info['obj']!==null?EffectiveCardSubtypes($info['obj']):CardSubtypes($info['cardID'] ?? '');
    return PropertyContains($types,'HARMONY') || PropertyContains($types,'MELODY');
}
function GACBLDissonanceMain() {
    $state=json_decode(GetMacroGameIndex() ?: '{}',true) ?: [];
    if(!empty($state['cblFirstMainSeen']))return;
    $state['cblFirstMainSeen']=true;SetMacroGameIndex(json_encode($state));
    foreach([GetTurnPlayer(),3-GetTurnPlayer()] as $seat) foreach(GetField($seat) as $obj) {
        if($obj->removed || HasNoAbilities($obj) || GADTRObjectProperty($obj,'spiritDissonance')<=0)continue;
        QueueTriggeredAbility($seat,$obj->CardID,'DTR_EVENT',['dtrEventMacro'=>'GrantedAbility','dtrEventUID'=>strval($obj->UniqueID)]);
        return;
    }
}
function GACBLDissonanceChoices($player) {
    $refs=[];
    foreach(['Hand'=>GetHand($player),'Memory'=>GetMemory($player)] as $zone=>$cards) {
        foreach($cards as $i=>$obj) if(!$obj->removed)$refs[]='my'.$zone.'-'.$i;
    }
    return $refs;
}
function GACBLMireEnd($turnPlayer) {
    BeginTriggeredAbilityBatch();
    foreach([1,2] as $seat) foreach(GetField($seat) as $obj) {
        if($obj->removed || $obj->CardID!=='mQXhzhZkz5' || HasNoAbilities($obj))continue;
        GADTRQueueEvent($obj,'GrantedAbility',['cblEndPlayer'=>strval($turnPlayer),'cblMireController'=>strval($seat)]);
    }
    EndTriggeredAbilityBatch();
}
function GACBLMireRoll($player,$owner,$total) {
    if($total>=2 && $total<=5)Draw($owner,1);
    elseif($total>=9 && $total<=11)Draw($player,1);
    elseif($total===12)Draw($player,2);
}
function GACBLNonChampionEnterTargets() {
    $refs=[];
    foreach(GetEffectStack() as $i=>$entry) {
        if($entry->removed || ($entry->TriggerType ?? '')!=='ENTER')continue;
        $ref=FindFieldMzByUniqueID(intval($entry->TriggerSourceUniqueID));$source=$ref===''?null:GetZoneObject($ref);
        $type=$source!==null?EffectiveCardType($source):CardType($entry->CardID);
        if(!PropertyContains($type,'CHAMPION'))$refs[]='EffectStack-'.$i;
    }
    return $refs;
}
function GACBLLapithGrants($obj) {
    if($obj===null || empty($obj->Counters['dtrMarked']))return 0;
    return GAStaticProperty(1,'lapithMarkedGrant',$obj)+GAStaticProperty(2,'lapithMarkedGrant',$obj);
}
function GACBLLapithDeath($controller,$count) {
    if(intval($controller)===intval(GetTurnPlayer()))return;
    for($i=0;$i<$count;++$i)QueueTriggeredAbility($controller,'1IYQ1QA1yB','DTR_EVENT',[
        'dtrEventMacro'=>'GrantedAbility','cblDeathTurnPlayer'=>strval(GetTurnPlayer())]);
}
function GACBLMoleMark($player,$target) {
    GADTRMark($target);
    $ref=FindFieldMzByUniqueID(intval(DecisionQueueController::GetVariable('enterSourceUniqueID')));
    $source=$ref===''?null:GetZoneObject($ref);$obj=GetZoneObject($target);
    if($source!==null && $obj!==null)$source->Counters['cblMarkedUID']=intval($obj->UniqueID);
}
function GACBLMarkedDamage($player,$source,$target,$amount) {
    if($amount<=0 || $target===null)return;
    $info=ResolveDamageSourceCardInfo($source,$player);$owner=intval($info['controller']);$obj=$info['obj'];
    $identity=$obj!==null && intval($obj->UniqueID ?? 0)>0?'field:'.$obj->UniqueID:
        'activation:'.$owner.':'.strval($info['cardID']).':'.intval(CardActivatedTurnCards($owner)[$info['cardID']] ?? 0);
    $index=json_decode(GetMacroTurnIndex() ?: '{}',true) ?: [];
    $key=intval($target->UniqueID).':'.$identity;
    if(!empty($index['cblMoleDamage'][$key]))return;
    $index['cblMoleDamage'][$key]=true;SetMacroTurnIndex(json_encode($index));
    if(empty($target->Counters['dtrMarked']))return;
    foreach([1,2] as $seat) foreach(GetField($seat) as $mark) {
        if($mark->removed || $mark->CardID!=='VYoRPY5LMm' || HasNoAbilities($mark) || !IsClassBonusActive($seat,CardClasses($mark->CardID)))continue;
        if(intval($mark->Counters['cblMarkedUID'] ?? 0)!==intval($target->UniqueID))continue;
        GADTRQueueEvent($mark,'GrantedAbility',['cblDamageController'=>strval($owner)]);
    }
}
function GACBLRemovableCounters($obj) {
    $types=['age','aria','battle','blood','bond','brewed','buff','bulwark','charge','debt','debuff','divination','durability','enlighten','frenzy','frost','gem','glimmer','haunt','lash','level','music','omen','preparation','prize','quest','refinement','root','seal','sheen','static','tactic','time','training','wither'];
    return array_values(array_filter($types,fn($type)=>GetCounterCount($obj,$type)>0));
}
function GACBLBasicNamePreview() {
    global $nameData;
    $ids=[];foreach($nameData as $id=>$name) if(!IsAdvancedElementCard($id))$ids[]=$id;
    return 'Non_advanced_element_cards||'.implode('&',$ids);
}
function GACBLBasicNameValid($name) {
    global $nameData;
    foreach($nameData as $id=>$candidate) if($candidate===$name && !IsAdvancedElementCard($id))return true;
    return false;
}
function GACBLRevealMemoryNames($viewer,$opponent,$name) {
    global $playerID;$old=$playerID;$playerID=$viewer;
    try {
        foreach(GetMemory($opponent) as $i=>$obj) if(!$obj->removed) Reveal($viewer,($viewer===$opponent?'my':'their').'Memory-'.$i);
    } finally {$playerID=$old;}
    $refs=[];foreach(GetMemory($opponent) as $i=>$obj) if(!$obj->removed && CardName($obj->CardID)===$name)$refs[]='myMemory-'.$i;
    return $refs;
}
function GACBLLeviathan($player,$selected,$uid) {
    $choices=ZoneSearch('myGraveyard',floatingMemoryOnly:true);$refs=array_values(array_unique(explode('&',strval($selected))));
    if(count($refs)>3 || array_diff($refs,$choices))return;
    usort($refs,fn($a,$b)=>intval(substr($b,strrpos($b,'-')+1))<=>intval(substr($a,strrpos($a,'-')+1)));
    $count=0;foreach($refs as $ref) {if(MZMove($player,$ref,'myBanish')!==null)++$count;}
    $attacker=FindFieldMzByUniqueID($uid);
    if($count>=1 && $attacker!=='')WakeupCard($player,$attacker);
    if($count>=2)Draw($player,2);
    $attacker=FindFieldMzByUniqueID($uid);
    if($count>=3 && $attacker!=='')AddTurnEffect($attacker,'DTR_NEXT_ATTACK_POWER_6');
}
function GACBLMaterialChoices($player,$mode) {
    $refs=[];
    foreach(GetLegalMaterializeChoices($player) as $ref) {
        $obj=GetZoneObject($ref);
        if($mode==='nonChampion' && PropertyContains(EffectiveCardType($obj),'CHAMPION'))continue;
        if($mode==='veltech' && !PropertyContains(EffectiveCardSubtypes($obj),'VELTECH'))continue;
        if(CountAvailableMaterializeMemoryPayments($player,$ref)<CardMemoryCost($obj))continue;
        $refs[]=$ref;
    }
    return $refs;
}
function GACBLHasMaterializedVelTech($player) {
    foreach(MaterializeGameCards($player) as $id=>$count) if($count>0 && PropertyContains(CardSubtypes($id),'VELTECH'))return true;
    return false;
}
function GACBLMaterializeChosen($player,$ref,$mode) {
    if(!in_array($ref,GACBLMaterialChoices($player,$mode),true))return;
    DecisionQueueController::AddDecision($player,'PASSPARAMETER',$ref,1);
    DecisionQueueController::AddDecision($player,'CUSTOM','MATERIALIZE',1);
}
function GACBLMindfrost($player) {
    $state=json_decode(GetMacroGameIndex() ?: '{}',true) ?: [];
    $state['cblMindfrost'][$player]=intval($state['cblMindfrost'][$player] ?? 0)+2;
    SetMacroGameIndex(json_encode($state));
}
function GACBLMindfrostAmount($player) {
    $state=json_decode(GetMacroGameIndex() ?: '{}',true) ?: [];
    return max(0,intval($state['cblMindfrost'][$player] ?? 0));
}
function GACBLRecollectChoice($player,$otherReduction) {
    $reduction=GACBLMindfrostAmount($player);if($reduction<=0)return false;
    $state=json_decode(GetMacroGameIndex() ?: '{}',true) ?: [];unset($state['cblMindfrost'][$player]);SetMacroGameIndex(json_encode($state));
    $refs=[];foreach(GetMemory($player) as $i=>$obj)if(!$obj->removed)$refs[]='myMemory-'.$i;
    $count=max(0,count($refs)-$reduction-$otherReduction);
    if($count>0) {
        DecisionQueueController::AddDecision($player,'MZMULTICHOOSE',$count.'|'.$count.'|'.implode('&',$refs),1,'Choose_cards_to_recollect');
        DecisionQueueController::AddDecision($player,'CUSTOM','CBLRecollectSelected|'.$count,1);
    }
    return true;
}
$customDQHandlers['CBLRecollectSelected']=function($player,$parts,$answer) {
    $count=max(0,intval($parts[0] ?? 0));$refs=array_values(array_unique(explode('&',strval($answer))));
    $valid=[];foreach(GetMemory($player) as $i=>$obj)if(!$obj->removed)$valid[]='myMemory-'.$i;
    if(count($refs)!==$count || array_diff($refs,$valid))return;
    usort($refs,fn($a,$b)=>intval(substr($b,9))<=>intval(substr($a,9)));
    foreach($refs as $ref)MZMove($player,$ref,'myHand');
};
function GACBLRecollectableCount($player) {
    $count=count(array_filter(GetMemory($player),fn($obj)=>!$obj->removed));
    $reduction=GACBLMindfrostAmount($player);
    foreach(GetField(3-$player) as $obj)if(!$obj->removed && $obj->CardID==='DNe5dvCNA1' && !HasNoAbilities($obj))$reduction+=GetCounterCount($obj,'frost');
    return max(0,$count-$reduction);
}
function GACBLTrialStartEligible($player,$obj) {
    if($obj===null || $obj->CardID!=='bYiOYA9lNN')return false;
    $spirits=0;foreach(GetMaterial($player) as $card)if(!$card->removed && PropertyContains(EffectiveCardSubtypes($card),'SPIRIT'))++$spirits;
    return $spirits===1;
}
function GACBLStartingTrials($player) {
    return ZoneSearch('myDeck',['PHANTASIA'],cardElements:['NORM'],cardSubtypes:['TRIAL'],forPlayer:$player);
}
function GACBLPlaceStartingTrial($player,$ref) {
    if(!in_array($ref,GACBLStartingTrials($player),true))return;
    DecisionQueueController::StoreVariable('SuppressNextEnter','YES');
    try {$obj=MZMove($player,$ref,'myField');}
    finally {DecisionQueueController::ClearVariable('SuppressNextEnter');}
    if($obj!==null)$obj->TurnEffects=array_values(array_diff($obj->TurnEffects,['ENTERED_THIS_TURN']));
}
function GACBLUnfetteredChoices($player) {
    $refs=[];$flash=GetFlashMessage();
    foreach(array_merge(ZoneSearch('myHand',['ALLY'],cardSubtypes:['ELYSIAN']),ZoneSearch('myMemory',['ALLY'],cardSubtypes:['ELYSIAN'])) as $ref) {
        $obj=GetZoneObject($ref);
        if($obj===null || $obj->removed || ActivationBlockedBeforeAnnounce($player,$obj,false,true,false) || !CanActivateCard($player,$ref,false))continue;
        if(!ActivationAffordabilityRefused($player,$obj,false,$obj->Location))$refs[]=$ref;
    }
    SetFlashMessage($flash);return $refs;
}
function GACBLUnfetteredActivate($player,$ref) {
    if(!in_array($ref,GACBLUnfetteredChoices($player),true))return;
    DecisionQueueController::StoreVariable('shadowreaverIgnoreElement','YES');
    try {ActivateCard($player,$ref,false);}
    finally {DecisionQueueController::ClearVariable('shadowreaverIgnoreElement');}
}
function GACBLRecovered($player,$amount) {
    if($amount<=0)return;
    $count=GlobalEffectCount($player,'NU1GXWOCxI');
    if($count<=0)return;
    while(RemoveGlobalEffect($player,'NU1GXWOCxI')){}
    BeginTriggeredAbilityBatch();
    for($i=0;$i<$count;++$i)QueueTriggeredAbility($player,'NU1GXWOCxI','AUTOMATON_EVENT',['cblRecoveryDamage'=>strval(min(8,$amount))]);
    EndTriggeredAbilityBatch();
}
function GACBLTwinCopies($player,$opponent) {
    global $playerID;$old=$playerID;BeginTriggeredAbilityBatch();
    try {foreach([$player,$opponent] as $seat) {
        $playerID=$seat;$copy=GASummonTokenCopy($seat,['cardID'=>'uPXj1y5aas']);
        if($copy!==null)$copy->Status=1;
    }} finally {$playerID=$old;EndTriggeredAbilityBatch();}
}
function GACBLFoodChoices($player) {
    $refs=[];foreach(GetField($player) as $i=>$obj) {
        if(!$obj->removed && PropertyContains(EffectiveCardType($obj),'ITEM') && PropertyContains(EffectiveCardSubtypes($obj),'FOOD') && !HasImmortality($obj))$refs[]='myField-'.$i;
    }
    return $refs;
}
function GACBLSacrificeFood($player,$ref) {
    if(!in_array($ref,GACBLFoodChoices($player),true))return false;
    $obj=GetZoneObject($ref);$uid=intval($obj->UniqueID);
    DoSacrificeFighter($player,$ref);
    return FindFieldMzByUniqueID($uid)==='';
}
function GACBLDeclaredPlayers($key) {
    $data=json_decode(DecisionQueueController::GetVariable('activationTargets') ?? '{}',true) ?: [];
    $seats=[];foreach($data[$key] ?? [] as $identity)if(($identity['zone'] ?? '')==='Player' && in_array(intval($identity['seat'] ?? 0),[1,2],true))$seats[]=intval($identity['seat']);
    return array_values(array_unique($seats));
}
function GACBLProgressionCost($player,$id) {
    static $has=[];
    $has[$id] ??= str_contains(strval(CardEffect($id)),'Aenean Progression');
    if(!$has[$id])return 0;
    $count=0;foreach(CardActivatedGameCards($player) as $card=>$amount) {
        $has[$card] ??= str_contains(strval(CardEffect($card)),'Aenean Progression');
        if($has[$card])$count+=intval($amount);
    }
    return 2*$count;
}
function GACBLPurgingLook($player,$opponent) {
    $limit=PlayerControlsElysianObject($player)?PHP_INT_MAX:4;$refs=[];$seen=0;
    foreach(GetDeck($opponent) as $i=>$obj) {
        if($obj->removed)continue;if($seen++ >= $limit)break;
        $moved=MZMove($player,($player===$opponent?'my':'their').'Deck-'.$i,'myTempZone');
        if($moved!==null)$refs[]='myTempZone-'.$moved->mzIndex;
    }
    return $refs;
}
function GACBLPurgingFinish($player,$opponent,$uid,$selected,$refs) {
    if(!in_array($selected,$refs,true))return;
    $obj=GetZoneObject($selected);if($obj===null || $obj->removed)return;
    $name=CardName($obj->CardID);
    if(MZMove($player,$selected,$player===$opponent?'myBanish':'theirBanish')!==null) {
        $ref=FindFieldMzByUniqueID($uid);$source=$ref===''?null:GetZoneObject($ref);
        if($source!==null)$source->Counters['cblPurgedNames']=array_values(array_unique(array_merge($source->Counters['cblPurgedNames'] ?? [],[$name])));
    }
    EngineShuffle($refs);
    foreach($refs as $ref) {$obj=GetZoneObject($ref);if($obj!==null && !$obj->removed)MZMove($player,$ref,$player===$opponent?'myDeck':'theirDeck');}
}
function GACBLCanRestForEvacuation($player) {
    $champ=GetPlayerChampion($player);
    return $champ!==null && $champ->Status===2 && IsClassBonusActive($player,CardClasses('kjwP9zezbf'));
}
function GACBLSalvationPrevent($target,$amount) {
    if($amount<=0)return $amount;
    foreach([GetTurnPlayer(),3-GetTurnPlayer()] as $seat) foreach(GetField($seat) as $obj) {
        if($obj->removed || $obj===$target || HasNoAbilities($obj) || EvaluateStaticPropertyModifier($obj->CardID,$seat,'salvationPrevention',$target,$obj)<=0)continue;
        GADTRQueueEvent($obj,'GrantedAbility',['cblPrevented'=>strval($amount)]);
        return 0;
    }
    return $amount;
}
function GACBLFloatingOnly($obj) {
    return $obj!==null && DecisionQueueController::GetVariable('cblFloatingOnly')===$obj->CardID;
}
function GACBLFloatingRefs($player) {
    $refs=ZoneSearch('myGraveyard',floatingMemoryOnly:true,forPlayer:$player);
    if(GlobalEffectCount($player,'pwscn0esog_ACTIVE')>0)$refs=array_merge($refs,ZoneSearch('theirGraveyard',floatingMemoryOnly:true,forPlayer:$player));
    return $refs;
}
function GACBLCondenseChoices($player) {
    $refs=[];
    foreach(GetLegalMaterializeChoices($player) as $ref) {
        $obj=GetZoneObject($ref);
        if(!PropertyContains(EffectiveCardType($obj),'CHAMPION'))continue;
        if(CardMemoryCost($obj)<=count(GACBLFloatingRefs($player)))$refs[]=$ref;
    }
    return $refs;
}
function GACBLCondenseMaterialize($player,$ref) {
    if(in_array($ref,GACBLCondenseChoices($player),true)) {
        DecisionQueueController::StoreVariable('cblFloatingOnly',GetZoneObject($ref)->CardID);
        DecisionQueueController::AddDecision($player,'PASSPARAMETER',$ref,1);
        DecisionQueueController::AddDecision($player,'CUSTOM','MATERIALIZE',1);
    }
    // Printed instructions resolve in order: arm the delayed ability after this
    // materialization, for the next level-up later in the turn.
    DecisionQueueController::AddDecision($player,'CUSTOM','CBLCondenseArm',3,dontSkipOnPass:1);
}
$customDQHandlers['CBLCondenseArm']=function($player,$parts,$answer) {
    DecisionQueueController::ClearVariable('cblFloatingOnly');AddGlobalEffects($player,'CBL_CONDENSE_WAKE');
};
function GACBLCondenseLevel($player) {
    if(GlobalEffectCount($player,'CBL_CONDENSE_WAKE')<=0)return;
    while(RemoveGlobalEffect($player,'CBL_CONDENSE_WAKE'))QueueTriggeredAbility($player,'K0zdiIzQ4L','DTR_EVENT',['dtrEventMacro'=>'GrantedAbility']);
}
function GACBLClashSwords($player) {
    return array_values(array_filter(ZoneSearch('myField',['WEAPON'],cardSubtypes:['SWORD'],forPlayer:$player),fn($r)=>GetZoneObject($r)->Status===2));
}
function GACBLClashTargets($player) {
    $refs=[];
    foreach(GetEffectStack() as $i=>$entry) {
        if($entry->removed || !PropertyContains(CardSubtypes($entry->CardID),'SPELL'))continue;
        foreach(GADeclarationData($entry) as $targets) foreach($targets as $identity) {
            if(!is_array($identity) || ($identity['zone'] ?? '')!=='Field' || ($identity['isTarget'] ?? true)===false)continue;
            $ref=GATargetReference($identity);$obj=$ref===null?null:GetZoneObject($ref);
            if($obj!==null && intval($obj->Controller)===intval($player) && (PropertyContains(EffectiveCardType($obj),'ALLY') || PropertyContains(EffectiveCardType($obj),'CHAMPION'))) {$refs[]='EffectStack-'.$i;break 2;}
        }
    }
    return $refs;
}
function GACBLClashRest($player,$entry) {
    $identity=GADeclarationData($entry)['sword'][0] ?? null;
    $ref=GATargetReference($identity);
    if($ref===null || !in_array($ref,GACBLClashSwords($player),true))return false;
    RestCard($player,$ref);return true;
}
function GACBLDeclaredIdentity($key) {
    $data=json_decode(DecisionQueueController::GetVariable('activationTargets') ?? '{}',true) ?: [];
    return $data[$key][0] ?? null;
}
function GACBLClashNegate($player,$identity,$swordUID) {
    $ref=GATargetReference($identity);
    if($ref===null || !NegateCardActivation($player,$ref))return;
    $sword=FindFieldMzByUniqueID($swordUID);
    if($sword!=='')AddCounters($player,$sword,'buff',3);
}
function GACBLTrialCards($player) {
    return ZoneSearch('myHand',cardSubtypes:['TRIAL'],forPlayer:$player);
}
function GACBLTrialPhantasias($player,$name=null) {
    return array_values(array_filter(($name===null?ZoneSearch('myField',['PHANTASIA'],cardSubtypes:['TRIAL'],forPlayer:$player):ZoneSearch('myField',['PHANTASIA'],forPlayer:$player)),fn($r)=>$name===null || CardName(GetZoneObject($r)->CardID)===$name));
}
function GACBLTrialDiscard($player,$ref) {
    if(!in_array($ref,GACBLTrialCards($player),true))return '';
    $obj=GetZoneObject($ref);$name=CardName($obj->CardID);DoDiscardCard($player,$ref);
    return $obj->removed?$name:'';
}
function GACBLTrialMaterialPermission($player,$obj) {
    return $obj!==null && !$obj->removed && $obj->CardID==='gzJ0m8vc3v' && ($obj->Location ?? '')==='Material'
        && !empty(GACBLTrialPhantasias($player)) && GAMaterialCanLeave($obj)
        && CanPlayerUseCardElement($player,$obj->CardID,false,false) && CountAvailableReservePayments($player)>=3;
}
function GACBLActivateTrialMaterial($player,$ref) {
    if(!GACBLTrialMaterialPermission($player,GetZoneObject($ref)))return;
    for($i=0;$i<3;++$i)DecisionQueueController::AddDecision($player,'CUSTOM','ReserveCard',100);
    DecisionQueueController::AddDecision($player,'CUSTOM','CBLTrialActivate|'.$ref,101);
    (new DecisionQueueController())->ExecuteStaticMethods($player,'-');
}
$customDQHandlers['CBLTrialActivate']=function($player,$parts,$answer) {
    $ref=$parts[0] ?? '';$obj=GetZoneObject($ref);
    if($obj===null || $obj->removed || $obj->CardID!=='gzJ0m8vc3v')return;
    ActivateCard($player,$ref,true);
};
function GACBLRelicTax($obj) {
    if($obj===null || ($obj->Location ?? '')!=='Field' || !PropertyContains(EffectiveCardType($obj),'REGALIA') || (!HasNoAbilities($obj) && (HasGrantedKeyword($obj,'Divine Relic') || preg_match('/(?:^|<br>|\n)\s*\*\*Divine Relic\*\*/i',CardEffect($obj->CardID)))))return 0;
    $tax=0;
    foreach([1,2] as $seat)foreach(GetField($seat) as $source) {
        if($source->removed || $source===$obj || HasNoAbilities($source))continue;
        $tax+=EvaluateStaticPropertyModifier($source->CardID,$seat,'activatedReserveTax',$obj,$source);
    }
    return max(0,$tax);
}
function GACBLLucanRefs($player,$subject=null) {
    $id=$subject->CardID ?? DecisionQueueController::GetVariable('cblArcaneReserveCard') ?? '';
    if($id==='' || !PropertyContains($subject===null?CardElement($id):EffectiveCardElement($subject),'ARCANE'))return [];
    $active=false;foreach(GetField($player) as $obj)if(!$obj->removed && !HasNoAbilities($obj) && GADTRObjectProperty($obj,'lucanPayment')>0){$active=true;break;}
    if(!$active)return [];
    $refs=[];foreach(GetField($player) as $i=>$obj)if(!$obj->removed && GetCounterCount($obj,'static')>0)$refs[]='myField-'.$i;
    return $refs;
}
function GACBLLucanCount($player,$subject=null) {
    $count=0;foreach(GACBLLucanRefs($player,$subject) as $ref)$count+=GetCounterCount(GetField($player)[intval(substr($ref,strrpos($ref,'-')+1))],'static');return $count;
}
function GACBLLucanPay($player,$ref) {
    if(!in_array($ref,GACBLLucanRefs($player),true))return false;
    RemoveCounters($player,$ref,'static',1);return true;
}
