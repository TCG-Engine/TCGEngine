<?php
// Card text lives in the authored database; these queries are shared by
// declaration, cost preview, and resolution so each uses the same live state.
function GACBLSpellLevel($player, $cardID, $subject = null) {
    $empower = 0;
    foreach($subject->TurnEffects ?? [] as $effect) {
        if(str_starts_with($effect, 'EMPOWER_PLUS_')) $empower += intval(substr($effect, 13));
    }
    if($empower === 0) $empower = PendingEmpowerAmount($player);
    return EffectiveAeneanSpellLevel($player, $cardID) + $empower;
}
function GACBLSpellTargets($kind) {
    $refs = [];
    foreach(array_merge(ZoneSearch('myField'), ZoneSearch('theirField')) as $ref) {
        $obj = GetZoneObject($ref);
        if($obj === null || $obj->removed) continue;
        $type = EffectiveCardType($obj);
        if($kind === 'immolation') {
            if(!PropertyContains($type, 'ITEM') && !PropertyContains($type, 'WEAPON')) continue;
            $reserve = EffectiveCardReserveCost($obj);
            if(CardCost_memory($obj->CardID) !== 0 && !($reserve >= 0 && $reserve <= 4)) continue;
        } elseif($kind === 'rime') {
            if($obj->Status != 1 || PropertyContains($type, 'CHAMPION')) continue;
        } elseif($kind === 'cremate') {
            if(!PropertyContains($type, 'ALLY') || !array_intersect(explode(',', EffectiveCardElement($obj)), GetAdvancedElementNames())) continue;
        } else return [];
        $refs[] = $ref;
    }
    return GAFilterActionTargets($refs);
}

function GACBLFrostbiteDamage($player, $source, $target, $amount) {
    if($amount <= 0 || $target === null || !in_array('CBL_FROSTBITE', $target->TurnEffects ?? [], true)) return $amount;
    $info = ResolveDamageSourceCardInfo($source, $player);
    if(empty($info['asSpell']) && !PropertyContains(CardSubtypes($info['cardID'] ?? ''), 'SPELL')) return $amount;
    foreach($target->TurnEffects ?? [] as $i=>$effect) {
        if($effect !== 'CBL_FROSTBITE') continue;
        $amount += 3;
        unset($target->TurnEffects[$i]);
    }
    $target->TurnEffects = array_values($target->TurnEffects);
    return $amount;
}
function GACBLPreventDamage($player, $source, $target, $amount) {
    $amount=GACBLSalvationPrevent($target,$amount);
    if($amount <= 0 || $target === null) return $amount;
    foreach(GetField($target->Controller) as $protector) {
        if($protector === $target || $protector->removed || $protector->CardID !== 'sggls5ETpl' || HasNoAbilities($protector)) continue;
        $info=ResolveDamageSourceCardInfo($source,$player);
        if(empty($info['asSpell']) && !PropertyContains(CardSubtypes($info['cardID'] ?? ''),'SPELL')) break;
        if(GADTRObjectProperty($protector,'halveOtherSpellDamage') > 0) $amount=intdiv($amount,2);
    }
    if($amount <= 0) return 0;
    foreach($target->TurnEffects ?? [] as $effect) if($effect==='CBL_STRATUS') $amount=max(0,$amount-1);
    if($amount<=0)return 0;
    // Each marker prevents one instance, so two copies cover four instances.
    foreach($target->TurnEffects ?? [] as $i=>$effect) {
        if($effect !== 'CBL_PREVENT_INSTANCE') continue;
        unset($target->TurnEffects[$i]);
        $target->TurnEffects = array_values($target->TurnEffects);
        return 0;
    }
    $hasDistantPrevention = false;
    foreach($target->TurnEffects ?? [] as $effect) {
        if(str_starts_with($effect, 'CBL_DISTANT_PREVENT_')) { $hasDistantPrevention = true; break; }
    }
    if(!$hasDistantPrevention) return $amount;
    $info = ResolveDamageSourceCardInfo($source, $player);
    if($info['obj'] === null || ($info['obj']->Location ?? '') !== 'Field' || !IsDistant($info['obj'])) return $amount;
    foreach($target->TurnEffects ?? [] as $i=>$effect) {
        if(!str_starts_with($effect, 'CBL_DISTANT_PREVENT_')) continue;
        $budget = intval(substr($effect, strlen('CBL_DISTANT_PREVENT_')));
        $prevented = min($amount, $budget);
        $amount -= $prevented; $budget -= $prevented;
        if($budget > 0) $target->TurnEffects[$i] = 'CBL_DISTANT_PREVENT_'.$budget;
        else unset($target->TurnEffects[$i]);
        if($amount <= 0) break;
    }
    $target->TurnEffects = array_values($target->TurnEffects);
    return $amount;
}

function GACBLBanishResolvingSpell($player, $cardID) {
    $index = GAResolvingGraveyardIndex($player);
    if($index < 0) return;
    $obj = GetGraveyard($player)[$index] ?? null;
    if($obj === null || $obj->removed || $obj->CardID !== $cardID) return;
    MZMove($player, 'myGraveyard-'.$index, 'myBanish');
    DecisionQueueController::CleanupRemovedCards();
}
function GACBLRecycleGraveyard($player) {
    // ZoneSearch excludes the still-resolving Action; older copies are included.
    $refs = ZoneSearch('myGraveyard', forPlayer:$player);
    EngineShuffle($refs);
    foreach($refs as $ref) MZMove($player, $ref, 'myDeck');
    DecisionQueueController::CleanupRemovedCards();
}
function GACBLRefundTargets() {
    return GAFilterActionTargets(array_values(array_filter(ZoneSearch('myField'), function($ref) {
        $obj = GetZoneObject($ref);
        return PropertyContains(EffectiveCardSubtypes($obj),'VELTECH')
            && (PropertyContains(EffectiveCardType($obj),'ITEM') || PropertyContains(EffectiveCardType($obj),'WEAPON'));
    })));
}
function GACBLNonHumanTargets() {
    return GAFilterActionTargets(array_values(array_filter(GAAllFieldTargets(['ALLY']),
        fn($ref)=>!PropertyContains(EffectiveCardSubtypes(GetZoneObject($ref)),'HUMAN'))));
}
function GACBLSacrificableAllies($player) {
    $refs = [];
    foreach(GetField($player) as $i=>$obj) {
        if(!$obj->removed && PropertyContains(EffectiveCardType($obj),'ALLY') && !HasImmortality($obj)) $refs[] = 'myField-'.$i;
    }
    return $refs;
}

function GACBLLiberoTargets($player) {
    return array_values(array_filter(GAAllFieldTargets(['PHANTASIA'], 'opponent'), function($ref) {
        $obj=GetZoneObject($ref);
        return !array_intersect(explode(',', EffectiveCardElement($obj)), GetAdvancedElementNames())
            && EffectiveCardReserveCost($obj)>=0 && EffectiveCardReserveCost($obj)<=2;
    }));
}

function GACBLChampionDamage($target, $amount) {
    if($amount <= 0 || !PropertyContains(EffectiveCardType($target),'CHAMPION')) return;
    foreach(GetField($target->Controller) as $obj) {
        if($obj->removed || $obj->CardID !== 'xKLIYc08Ba' || HasNoAbilities($obj)) continue;
        GADTRQueueEvent($obj,'GrantedAbility',['cblChampionDamage'=>strval($amount)]);
    }
}

function GACBLHalfAngelCost($player, $ref) {
    $songs=0;
    foreach(GetSong($player) as $obj) if(!$obj->removed && intval($obj->FaceUp)===1) ++$songs;
    return max(0,4-$songs);
}
function GACBLTwirlingCost($player, $ref) {
    foreach(CardActivatedTurnCards($player) as $id=>$count) {
        if($count > 0 && (PropertyContains(CardSubtypes($id),'HARMONY') || PropertyContains(CardSubtypes($id),'MELODY'))) return 1;
    }
    return 4;
}

function GACBLVelTechItems($player, $zones, $maxReserve=null) {
    $refs=[];
    foreach($zones as $zone) foreach(ZoneSearch('my'.$zone,forPlayer:$player) as $ref) {
        $obj=GetZoneObject($ref);
        if($obj===null || $obj->removed || !PropertyContains(EffectiveCardType($obj),'ITEM') || !PropertyContains(EffectiveCardSubtypes($obj),'VELTECH')) continue;
        $reserve=EffectiveCardReserveCost($obj);
        if($maxReserve!==null && ($reserve<0 || $reserve>$maxReserve)) continue;
        $refs[]=$ref;
    }
    return $refs;
}
function GACBLPayReserve($player) {
    // Expand the existing payment chooser before the await continuation is queued.
    $GLOBALS['customDQHandlers']['ReserveCard']($player, [], null);
    return true;
}

function GACBLIdyllScavenged($player, $cardID) {
    $ref=FindFieldMzByUniqueID(intval(DecisionQueueController::GetVariable('dtrEventUID')));
    $obj=$ref==='' ? null : GetZoneObject($ref);
    if($obj!==null) $obj->Counters['cblIdyllUsed']=1;
}

function GACBLAttackTargets($attacker, $refs) {
    if($attacker===null || !in_array('CBL_NO_CHAMPION_ATTACK',$attacker->TurnEffects ?? [],true)) return $refs;
    return array_values(array_filter($refs,fn($r)=>!PropertyContains(EffectiveCardType(GetZoneObject($r)),'CHAMPION')));
}
