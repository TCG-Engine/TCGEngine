<?php
// CBL counters that describe history live in the serialized game index, not as
// removable card counters. Each new field identity starts a new cascade history.
function GACBLCascadeStep($obj) {
    $state=json_decode(GetMacroGameIndex() ?: '{}',true) ?: [];
    $key=strval(GAEnsureStableFieldIdentity($obj));
    $step=intval($state['cblCascade'][$key] ?? 0)+1;
    $state['cblCascade'][$key]=$step;
    SetMacroGameIndex(json_encode($state));
    return $step;
}
function GACBLQueueContrapasso($obj) {
    if($obj->removed || HasNoAbilities($obj) || !IsBeatriceBonusActive($obj->Controller)) return false;
    $count=0;
    foreach(GetField($obj->Controller) as $card) if(!$card->removed &&
        (PropertyContains(EffectiveCardSubtypes($card),'AUTOMATON') || PropertyContains(EffectiveCardSubtypes($card),'PROGRAM'))) ++$count;
    for($i=0;$i<$count;++$i) {
        $step=GACBLCascadeStep($obj);
        QueueTriggeredAbility($obj->Controller,$obj->CardID,'PROGRAM_EVENT',[
            'programMacro'=>'GrantedAbility','programHostUID'=>strval($obj->UniqueID),
            'cblCascadeStep'=>strval($step),'mzID'=>NormalizeMzIDForController($obj->GetMzID(),$obj->Controller)
        ]);
    }
    return true;
}
function GACBLContrapasso($player, $uid, $step) {
    if(intval($step)!==100) return;
    $source=FindFieldMzByUniqueID(intval($uid));
    if($source!=='') DoSacrificeFighter($player,$source);
    $victims=[];
    foreach([1,2] as $seat) foreach(GetField($seat) as $obj) {
        if(!$obj->removed && PropertyContains(EffectiveCardType($obj),'ALLY')
            && !PropertyContains(EffectiveCardSubtypes($obj),'AUTOMATON')) $victims[]=intval($obj->UniqueID);
    }
    BeginTriggeredAbilityBatch();
    foreach($victims as $victim) {
        $ref=FindFieldMzByUniqueID($victim);
        if($ref!=='') DoAllyDestroyed($player,$ref);
    }
    $state=json_decode(GetMacroGameIndex() ?: '{}',true) ?: [];
    $state['contrapassoDebuffs']=intval($state['contrapassoDebuffs'] ?? 0)+2;
    SetMacroGameIndex(json_encode($state));
    EndTriggeredAbilityBatch();
}
function GACBLFieldEntry($obj) {
    if(!PropertyContains(EffectiveCardType($obj),'ALLY')) return;
    $state=json_decode(GetMacroGameIndex() ?: '{}',true) ?: [];
    if(!PropertyContains(EffectiveCardSubtypes($obj),'AUTOMATON')) {
        $debuffs=intval($state['contrapassoDebuffs'] ?? 0);
        if($debuffs>0) $obj->Counters['debuff']=intval($obj->Counters['debuff'] ?? 0)+$debuffs;
    }
}
function GACBLLinkedPrograms($obj) {
    if($obj===null) return 0;
    return count(array_filter(GetLinkedCards($obj),fn($c)=>PropertyContains(EffectiveCardSubtypes($c),'PROGRAM')));
}
function GACBLOnLink($source,$host) {
    if(!PropertyContains(EffectiveCardSubtypes($source),'PROGRAM')) return;
    if($host->CardID==='TMbevPuBXY' && IsClassBonusActive($host->Controller,CardClasses($host->CardID))) GACBLQueueEvent($host);
    if(in_array($host->CardID,['dfC7hMaT9n','ECuPTFSS1X'],true)) GADTRQueueEvent($host,'GrantedAbility');
}
function GACBLScavengeFloating($player,$amount) {
    $deck=GetDeck($player);$misses=[];$revealed=[];
    foreach($deck as $i=>$card) {
        if($card->removed) continue;
        $revealed[]=$card->CardID;
        if(HasFloatingMemory($card)) { MZMove($player,'myDeck-'.$i,'myGraveyard'); break; }
        $misses[]=$i;
        if(count($revealed)>=$amount) break;
    }
    if($revealed) SetFlashMessage('REVEAL:'.implode('|',$revealed));
    EngineShuffle($misses);
    foreach($misses as $i) MZMove($player,'myDeck-'.$i,'myDeck');
    DecisionQueueController::CleanupRemovedCards();
}
function GACBLActiveOnly($obj) {
    return $obj!==null && in_array($obj->CardID,['N06C45Dgbp','OOVu373gch','on7hyo6K1I'],true);
}
function GACBLActivePaymentRefs($player) {
    $refs=[];
    foreach(GetField($player) as $i=>$obj) if(!$obj->removed && HasActiveMemory($obj) && !HasImmortality($obj)) $refs[]='myField-'.$i;
    return $refs;
}
function GACBLFireGraveyard($player,$exclude='') {
    return array_values(array_filter(ZoneSearch('myGraveyard',cardElements:['FIRE'],forPlayer:$player),fn($r)=>$r!==$exclude));
}
function GACBLBanishChoices($player,$selected,$legal,$count) {
    $refs=array_values(array_unique(explode('&',$selected)));
    if(count($refs)!==$count || array_diff($refs,$legal)) return false;
    rsort($refs,SORT_NATURAL);
    foreach($refs as $ref) MZMove($player,$ref,'myBanish');
    return true;
}
function GACBLDeployChoices($player) {
    return array_values(array_filter(ZoneSearch('myHand',forPlayer:$player),function($r) {
        $obj=GetZoneObject($r);
        return PropertyContains(EffectiveCardType($obj),'ALLY') && PropertyContains(EffectiveCardSubtypes($obj),'AUTOMATON');
    }));
}
function GACBLDeploy($player,$ref) {
    if(!in_array($ref,GACBLDeployChoices($player),true)) return;
    DecisionQueueController::StoreVariable('SuppressNextEnter','YES');
    try { MZMove($player,$ref,'myField'); }
    finally { DecisionQueueController::ClearVariable('SuppressNextEnter'); }
}

function GACBLNamedEssences($player=null) {
    $refs=[];
    foreach([1,2] as $seat) {
        if($player!==null && intval($player)!==$seat) continue;
        foreach(GetField($seat) as $obj) if(!$obj->removed && CardName($obj->CardID)==='Neos Essence') $refs[]=$obj->GetMzID();
    }
    return $refs;
}
function GACBLActivatedBlocked($obj) {
    if($obj===null || ($obj->Location ?? '')!=='Field' || !PropertyContains(EffectiveCardSubtypes($obj),'POWERCELL')) return false;
    foreach(GetField($obj->Controller) as $source) if(!$source->removed && $source->CardID==='UeRlRqjjXB' && !HasNoAbilities($source)) return true;
    return false;
}
function GACBLQueueEvent($source,$context=[]) {
    if($source===null || $source->removed || HasNoAbilities($source)) return false;
    $context['cblSourceUID']=strval($source->UniqueID);
    $context['mzID']=NormalizeMzIDForController($source->GetMzID(),$source->Controller);
    return QueueTriggeredAbility($source->Controller,$source->CardID,'AUTOMATON_EVENT',$context);
}
function GACBLDeclarePendingTargets() {
    foreach(array_reverse(GetLiveEffectStackEntries()) as $entry) {
        if(!empty($entry->Counters['cblDeclared'])) continue;
        $type=$entry->TriggerType ?? '';
        if($type !== 'AUTOMATON_EVENT' && !($type === 'ENTER' && isset($GLOBALS['enterTargetsAbilities'][$entry->CardID.':0'])) && !($type === 'ON_KILL' && isset($GLOBALS['killTargetsAbilities'][$entry->CardID.':0']))) continue;
        GACBLDeclareEvent($entry);
        if(!$entry->removed) return true;
    }
    return false;
}
function GACBLDeclareEvent($obj,$finish='opportunity') {
    $obj->Counters['cblDeclared']=1;
    $player=$obj->Controller;
    global $playerID;
    $old=$playerID; $playerID=$player;
    try {
        $specs=GAActivationTargetSpecs($player,$obj);
        foreach($specs as $spec) if(count($spec['targets'])<$spec['min']) { $obj->Remove(); return; }
        GABeginTargetDeclaration($player,$obj,[$player,'EffectStack-'.$obj->mzIndex],$finish);
    } finally { $playerID=$old; }
}
function GACBLRocketCost($player,$ref) { return max(0,2-GACBLLinkedPrograms(GetZoneObject($ref))); }
function GACBLCanActivate($player,$ref,$abilityIndex=0) {
    $obj=GetZoneObject($ref);
    if($obj===null || $obj->removed || HasNoAbilities($obj) || GACBLActivatedBlocked($obj)) return false;
    if($obj->CardID==='uPXj1y5aas') return intval($abilityIndex)===1 && $obj->Status===2 && !HasImmortality($obj);
    if(in_array($obj->CardID,['bF6ZlKj0Hn','qCz3qp0VOw'],true)) return ($obj->CardID==='bF6ZlKj0Hn' || $obj->Status===2) && !empty(GAAllFieldTargets());
    if($obj->CardID==='YA9dJPu2vn') return $obj->Status===2;
    if($obj->CardID==='SdmHej1Kah') return !in_array('CBL_ROCKET_USED',$obj->TurnEffects,true) && CountAvailableReservePayments($player)>=GACBLRocketCost($player,$ref);
    return false;
}
function GACBLActivate($player,$ref,$abilityIndex=0) {
    if(!GACBLCanActivate($player,$ref,$abilityIndex)) return;
    $obj=GetZoneObject($ref);
    $state=json_decode(GetMacroGameIndex() ?: '{}',true) ?: [];
    $step=intval($state['cblCascade'][strval($obj->UniqueID)] ?? 0)+1;
    $event=AddEffectStack(CardID:$obj->CardID,Controller:$player,TriggerType:'AUTOMATON_EVENT',Counters:[
        'cblSourceUID'=>strval($obj->UniqueID),'cblStep'=>strval($step),'mzID'=>$ref,'cblAbilityIndex'=>strval($abilityIndex),
        'cblReserve'=>strval($obj->CardID==='SdmHej1Kah'?GACBLRocketCost($player,$ref):0)
    ]);
    GACBLDeclareEvent($event,'cblCost');
    $dq=new DecisionQueueController();$dq->ExecuteStaticMethods($player,'-');
}
function GACBLPayDeclaredAbility($player,$event) {
    $ref=FindFieldMzByUniqueID(intval($event->Counters['cblSourceUID'] ?? 0));
    if($ref==='' || !GACBLCanActivate($player,$ref,intval($event->Counters['cblAbilityIndex'] ?? 0))) { $event->Remove();return; }
    $obj=GetZoneObject($ref);
    $tax=GACBLRelicTax($obj);
    if(CountAvailableReservePayments($player)<$tax+intval($event->Counters['cblReserve'] ?? 0)) {$event->Remove();return;}
    for($i=0;$i<$tax;++$i)DecisionQueueController::AddDecision($player,'CUSTOM','ReserveCard',100);
    if($obj->CardID==='uPXj1y5aas') {
        ExhaustCard($player,$ref);DoSacrificeFighter($player,$ref);
        if(FindFieldMzByUniqueID(intval($event->Counters['cblSourceUID']))!=='') {$event->Remove();return;}
        GADTRFinishReserveCost($player,0);return;
    }
    if($obj->CardID==='bF6ZlKj0Hn') {
        MZMove($player,$ref,'myBanish');
        GADTRFinishReserveCost($player,0);return;
    }
    if($obj->CardID==='qCz3qp0VOw') {
        ExhaustCard($player,$ref);
        GADTRFinishReserveCost($player,0);return;
    }
    if($obj->CardID==='YA9dJPu2vn') { $obj->Status=1;$event->Counters['cblStep']=strval(GACBLCascadeStep($obj)); }
    else AddTurnEffect($ref,'CBL_ROCKET_USED');
    GADTRFinishReserveCost($player,intval($event->Counters['cblReserve'] ?? 0));
}
function GACBLFireEvent($player,$obj) {
    global $automatonResolutionAbilities;
    GASetTargetResolutionContext($player,$obj);
    if(GADeclaredTargetsFizzle()) return;
    $fn=$automatonResolutionAbilities[$obj->CardID.':0'] ?? null;
    $oldSource=$GLOBALS['gaDeclaredSourceCard'] ?? null;
    $GLOBALS['gaDeclaredSourceCard']=$obj->CardID;
    try { if($fn!==null) $fn($player); }
    finally { $GLOBALS['gaDeclaredSourceCard']=$oldSource; }
}
function GACBLTorchEvents($turnPlayer) {
    $champ=GetPlayerChampion($turnPlayer);
    if($champ===null || intval($champ->Counters['dtrLevelsThisTurn'] ?? 0)>0) return;
    foreach(GetField(3-$turnPlayer) as $obj) {
        if($obj->removed || $obj->CardID!=='BweqnSqrVP' || HasNoAbilities($obj)) continue;
        GACBLQueueEvent($obj,['cblStep'=>strval(GACBLCascadeStep($obj))]);
    }
}
function GACBLBuffSource($player,$amount=1) {
    $ref=FindFieldMzByUniqueID(intval(DecisionQueueController::GetVariable('cblSourceUID')));
    if($ref!=='') AddCounters($player,$ref,'buff',$amount);
    return $ref;
}
function GACBLAnimateEssence($ref) {
    $obj=GetZoneObject($ref);
    if($obj===null || $obj->removed || CardName($obj->CardID)!=='Neos Essence') return;
    $type=EffectiveCardType($obj);
    if(!PropertyContains($type,'ALLY')) $type.=',ALLY';
    ApplyPersistentOverride($ref,['type'=>$type,'power'=>9,'life'=>9]);
}
function GACBLRandomMemory($player) {
    $refs=ZoneSearch('myMemory',forPlayer:$player);
    if(!$refs) return null;
    $ref=$refs[EngineRandomInt(0,count($refs)-1)];
    return MZMove($player,$ref,'myBanish');
}
function GACBLElecTech($player,$sourceUID) {
    $banished=GACBLRandomMemory($player);
    if($banished===null) return;
    $id=$banished->CardID; $index=$banished->mzIndex;
    Draw($player,1);
    $types=CardType($id);$subs=CardSubtypes($id);
    if(!(PropertyContains($subs,'SLIME') || PropertyContains($subs,'VELTECH')) || CardCost_reserve($id)===null || intval(CardCost_reserve($id))>3) return;
    $isObject=false;
    foreach(['ALLY','ITEM','WEAPON','PHANTASIA','DOMAIN','CHAMPION'] as $type) if(PropertyContains($types,$type)) $isObject=true;
    if(!$isObject) return;
    // Establish the granted link before the new object's Enter abilities are queued.
    $GLOBALS['gaCBLIncomingLink']=['id'=>$id,'host'=>intval($sourceUID)];
    try { MZMove($player,'myBanish-'.$index,'myField'); }
    finally { unset($GLOBALS['gaCBLIncomingLink']); }
}
function GACBLInitializeIncomingLink($obj) {
    $incoming=$GLOBALS['gaCBLIncomingLink'] ?? null;
    if($incoming===null || $incoming['id']!==$obj->CardID) return;
    unset($GLOBALS['gaCBLIncomingLink']);
    $obj->Counters['cblGrantedAllyLink']=1;
    $obj->Counters['linkedHostUID']=$incoming['host'];
    $ref=FindFieldMzByUniqueID($incoming['host']);
    if($ref!=='') CreateAllyLink($obj->Controller,$obj->GetMzID(),$ref);
}
// A replacement affecting the next simultaneous entry is consumed once per group.
// All CBL multi-Servitor effects use this helper instead of independent additions.
function GACBLSummonGroup($player,$cardID,$count,$rested=false) {
    $prior=$GLOBALS['gaCBLEntryGroup'] ?? null;
    $GLOBALS['gaCBLEntryGroup']=['player'=>$player,'bonus'=>null];
    BeginTriggeredAbilityBatch();
    try {
        for($i=0;$i<$count;++$i) {
            $obj=MZAddZone($player,'myField',$cardID);
            if($obj!==null && $rested) $obj->Status=1;
        }
    } finally { $GLOBALS['gaCBLEntryGroup']=$prior;EndTriggeredAbilityBatch(); }
}
function GACBLCapacitorEntry($obj) {
    if(!PropertyContains(EffectiveCardType($obj),'ALLY') || !PropertyContains(EffectiveCardSubtypes($obj),'AUTOMATON')) return;
    $group=$GLOBALS['gaCBLEntryGroup'] ?? null;
    $bonus=$group!==null && intval($group['player'])===intval($obj->Controller) ? $group['bonus'] : null;
    if($bonus===null) {
        $bonus=GlobalEffectCount($obj->Controller,'CBL_CAPACITOR');
        for($i=0;$i<$bonus;++$i) RemoveGlobalEffect($obj->Controller,'CBL_CAPACITOR');
        if($group!==null && intval($group['player'])===intval($obj->Controller)) $GLOBALS['gaCBLEntryGroup']['bonus']=$bonus;
    }
    if($bonus>0) $obj->Counters['buff']=intval($obj->Counters['buff'] ?? 0)+$bonus;
}
function GACBLUnstable($player,$ref,$roll) {
    if($roll<6) return;
    AddCounters($player,$ref,'buff',$roll<9?1:2);
    if($roll>=12) AddTurnEffect($ref,'DTR_NEXT_ATTACK_POWER_2');
}
function GACBLCultivationFuel($player,$exclude='') {
    return array_values(array_filter(ZoneSearch('myHand',cardElements:['NEOS'],forPlayer:$player),fn($r)=>$r!==$exclude));
}
function GACBLCultivationBypass($player,$obj) {
    return $obj!==null && $obj->CardID==='pvWCL7XNkN' && !CanPlayerUseCardElement($player,$obj->CardID,false,false)
        && !empty(GACBLCultivationFuel($player,$obj->GetMzID()));
}

function GACBLCultivationCost($player,$parts,$answer) {
    $choices=GACBLCultivationFuel($player);
    if(!in_array($answer,$choices,true)) {
        if($choices) {
            DecisionQueueController::AddDecision($player,'MZCHOOSE',implode('&',$choices),100);
            DecisionQueueController::AddDecision($player,'CUSTOM','CBLCultivationCost|'.intval($parts[0] ?? 0),100,dontSkipOnPass:1);
        }
        return;
    }
    MZMove($player,$answer,'myBanish');
    GADTRFinishReserveCost($player,intval($parts[0] ?? 0));
}
function GACBLQueueCalcabrina($player,$ref) {
    // The reflexive trigger exists even if its source left during the sacrifice.
    QueueTriggeredAbility($player,'7O1R8PHJfR','AUTOMATON_EVENT',['mzID'=>$ref]);
}

function GACBLPowercells($player) {
    $refs=[];
    foreach(GetField($player) as $i=>$obj) if(!$obj->removed && PropertyContains(EffectiveCardType($obj),'ITEM') && PropertyContains(EffectiveCardSubtypes($obj),'POWERCELL')) $refs[]='myField-'.$i;
    return $refs;
}


// Fractals without their own Enter macro still trigger Charon.
function GACBLFractalEntered($entered) {
    if($entered === null || $entered->removed || !PropertyContains(EffectiveCardSubtypes($entered), 'FRACTAL')) return;
    $sources=[];
    foreach(GetField($entered->Controller) as $obj) {
        if(!$obj->removed && !HasNoAbilities($obj) && GADTRObjectProperty($obj, 'fractalRetrigger') > 0) $sources[]=$obj;
    }
    foreach($sources as $obj) GADTRQueueEvent($obj, 'GrantedAbility');
}
