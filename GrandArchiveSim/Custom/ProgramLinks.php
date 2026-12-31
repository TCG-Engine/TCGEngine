<?php

function GACBLProgramLink($cardID) {
    return in_array($cardID, ['cwoVi9Ux6I','Y0RA2t3NCh','uYtifa65aO','97tIIqzblM','L3BdN3gCiF','zoDaUUR3HC','ZJAzPDXr3F','Z3ivKhePTu','2wvg8TAwkz','yj9Aynrrzm','C6uWRWrnHL','30bJo25MTk'], true);
}

function GAProgramLinkTargets($cardID="") {
    $refs = [];
    foreach(['myField','theirField'] as $zone) foreach(GetZone($zone) as $i=>$obj) {
        if(!$obj->removed && PropertyContains(EffectiveCardType($obj),'ALLY')
            && ($cardID==='30bJo25MTk' || PropertyContains(EffectiveCardSubtypes($obj),'AUTOMATON'))) $refs[]=$zone.'-'.$i;
    }
    return $refs;
}

function GAProgramLinkedAlly($source) {
    if($source === null || $source->removed) return null;
    $ref = FindFieldMzByUniqueID(intval($source->Counters['linkedHostUID'] ?? 0));
    $host = $ref === '' ? null : GetZoneObject($ref);
    return $host !== null && !$host->removed && PropertyContains(EffectiveCardType($host),'ALLY') ? $host : null;
}

function GAProgramLinkedTo($source, $subject) {
    return $subject !== null && GAProgramLinkedAlly($source) === $subject;
}

function GAProgramDeclarationHost($source) {
    $data = GADeclarationData($source);
    $ref = GATargetReference($data['link'][0] ?? null);
    return $ref !== null && in_array($ref, GAProgramLinkTargets($source->CardID), true) ? $ref : null;
}

function GAProgramEstablishLink($player, $source) {
    $ref = GAProgramDeclarationHost($source);
    if($ref === null) return;
    CreateAllyLink($player, $source->GetMzID(), $ref);
    unset($source->Counters['activationTargets']);
}

// Most static-property sources affect their own board. Programs can be linked to
// opposing allies; include those sources for the linked ally's properties as well.
function GAEnemyProgramProperty($player, $property, $subject) {
    if(!in_array($property,['power','life','vigor','intercept','spellshroud','cannotWake','unpreventableCombat'],true) || $subject === null) return 0;
    $value = 0;
    foreach(GetField(3-intval($player)) as $source) {
        if($source->removed || !GACBLProgramLink($source->CardID) || HasNoAbilities($source)) continue;
        if(GAProgramLinkedTo($source,$subject)) $value += EvaluateStaticPropertyModifier($source->CardID,3-intval($player),$property,$subject,$source);
    }
    return $value;
}

function GAQueueDirectProgramLink($player, $source) {
    $choices = GAProgramLinkTargets($source->CardID);
    if(empty($choices)) {
        DoSacrificeFighter($player, $source->GetMzID());
        return;
    }
    $source->Counters['programLinkPending'] = 1;
    DecisionQueueController::AddDecision($player,'MZCHOOSE',implode('&',$choices),1,tooltip:'Choose_an_Automaton_ally_to_link');
    DecisionQueueController::AddDecision($player,'CUSTOM','GAProgramLink|'.$source->UniqueID,1,dontSkipOnPass:1);
}

function GAResolveDirectProgramLink($player, $parts, $answer) {
    $ref = FindFieldMzByUniqueID(intval($parts[0] ?? 0));
    if($ref === '') return;
    $source = GetZoneObject($ref);
    if(!in_array($answer,GAProgramLinkTargets($source->CardID),true)) { GAQueueDirectProgramLink($player,$source); return; }
    CreateAllyLink($player,$ref,$answer);
    FinalizeFieldEntryEnter($player,$ref);
}

function GACheckProgramLinks() {
    static $checking = false;
    if($checking) return;
    $checking = true;
    try {
        foreach([1,2] as $seat) foreach(GetField($seat) as $source) {
            if($source->removed || (!GACBLProgramLink($source->CardID) && empty($source->Counters['cblGrantedAllyLink'])) || !isset($source->Counters['linkedHostUID']) || !empty($source->Counters['programLinkPending'])) continue;
            $host = GAProgramLinkedAlly($source);
            if($host === null || ($source->CardID!=='30bJo25MTk' && empty($source->Counters['cblGrantedAllyLink']) && !PropertyContains(EffectiveCardSubtypes($host),'AUTOMATON'))) {
                global $playerID;
                DoSacrificeFighter($playerID,$source->GetMzID());
            }
        }
    } finally { $checking = false; }
}

function GameAfterEngineAction($action, $result) {
    GACheckProgramLinks();
}

// Capture granted triggers before link cleanup or later responses can remove their sources.
function GAProgramEvent($player, $programID, $macro, $host, $source = null) {
    return QueueTriggeredAbility($player, $programID, 'PROGRAM_EVENT', [
        'programMacro'=>$macro, 'programHostUID'=>strval($host->UniqueID),
        'programHostCardID'=>$host->CardID,
        'mzID'=>NormalizeMzIDForController(($source ?? $host)->GetMzID(),$player),
    ], NormalizeMzIDForController(($source ?? $host)->GetMzID(),$player));
}
function GAProgramFireEvent($player, $id) {
    $macro = DecisionQueueController::GetVariable('programMacro');
    if(!in_array($macro,['OnAttack','AllyDestroyed','GrantedAbility'],true)) return;
    $table = lcfirst($macro).'Abilities';
    if(isset($GLOBALS[$table][$id.':0'])) $GLOBALS[$table][$id.':0']($player);
}
function GAProgramAttackEvents($host) {
    if($host === null || $host->removed) return;
    $first = !in_array('GA_PROGRAM_ATTACKED',$host->TurnEffects,true);
    AddTurnEffect($host->GetMzID(),'GA_PROGRAM_ATTACKED');
    foreach(GetLinkedCards($host) as $source) {
        if(HasNoAbilities($source)) continue;
        if($source->CardID === 'zoDaUUR3HC' && $first)
            GAProgramEvent($source->Controller,$source->CardID,'GrantedAbility',$host,$source);
        if($source->CardID === '2wvg8TAwkz' && !HasNoAbilities($host))
            GAProgramEvent($host->Controller,$source->CardID,'GrantedAbility',$host);
    }
}
function GAProgramDeathGrants($host) {
    if(HasNoAbilities($host)) return 0;
    return count(array_filter(GetLinkedCards($host),fn($s)=>$s->CardID==='C6uWRWrnHL' && !HasNoAbilities($s)));
}
function GAProgramPowercells($player) {
    $refs=[];
    foreach(GetField($player) as $obj) if(!$obj->removed && PropertyContains(EffectiveCardSubtypes($obj),'POWERCELL')) $refs[]=$obj->GetMzID();
    return $refs;
}
function GAProgramSacrifice($player, $ref, $choices) {
    if(!in_array($ref,$choices,true)) return false;
    $obj=GetZoneObject($ref); $uid=intval($obj->UniqueID);
    $powercell=PropertyContains(EffectiveCardSubtypes($obj),'POWERCELL');
    DoSacrificeFighter($player,$ref);
    $left=FindFieldMzByUniqueID($uid)==='';
    if($left && $powercell) TriggerPowercellSacrifice($player);
    return $left;
}
function GAProgramEssences($player) {
    $refs=[];
    foreach(GetField($player) as $obj) if(!$obj->removed && CardName($obj->CardID)==='Neos Essence') $refs[]=$obj->GetMzID();
    return $refs;
}
function GAProgramBlitz($player, $source) {
    $host=GAProgramLinkedAlly($source);
    if($host===null) return;
    AddTurnEffect($host->GetMzID(),'ZJAzPDXr3F_POWER_'.count(GetLinkedCards($host)));
    if(intval($host->Controller)!==intval($player)) return;
    $state=json_decode(GetMacroGameIndex() ?: '{}',true) ?: [];
    $state['programBlitz'][]=['player'=>intval($player),'uid'=>intval($host->UniqueID),'cardID'=>$host->CardID];
    SetMacroGameIndex(json_encode($state));
}
function GAProgramEndEvents($player) {
    $state=json_decode(GetMacroGameIndex() ?: '{}',true) ?: [];
    $due=[]; $keep=[];
    foreach($state['programBlitz'] ?? [] as $event) {
        if(intval($event['player'])===intval($player)) $due[]=$event; else $keep[]=$event;
    }
    $state['programBlitz']=$keep;
    SetMacroGameIndex(json_encode($state));
    BeginTriggeredAbilityBatch();
    foreach($due as $event) QueueTriggeredAbility($player,'ZJAzPDXr3F','PROGRAM_EVENT',[
        'programMacro'=>'GrantedAbility','programHostUID'=>strval($event['uid']),'programHostCardID'=>$event['cardID']
    ]);
    EndTriggeredAbilityBatch();
}
function GAProgramDamageUnits($player, $amount, $championsOnly=false) {
    // Use the granted ability's unit card as the source, not the Program. Raw card
    // identity also prevents an On Attack ability being mistaken for combat damage.
    $source=DecisionQueueController::GetVariable('programHostCardID');
    $uids=[];
    foreach([1,2] as $seat) foreach(GetField($seat) as $obj) {
        if(!$obj->removed && (PropertyContains(EffectiveCardType($obj),'CHAMPION')
            || (!$championsOnly && PropertyContains(EffectiveCardType($obj),'ALLY')))) $uids[]=intval($obj->UniqueID);
    }
    BeginTriggeredAbilityBatch();
    foreach($uids as $uid) {
        $ref=FindFieldMzByUniqueID($uid);
        if($ref!=='') DealDamage($player,$source,$ref,$amount);
    }
    EndTriggeredAbilityBatch();
}
