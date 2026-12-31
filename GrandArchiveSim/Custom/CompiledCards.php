<?php

function IsBeatriceBonusActive($player) {
    $champion = GetPlayerChampion($player);
    return $champion !== null && ChampionNameRoot($champion->CardID) === 'beatrice';
}

// Compiled is a persistent status of this stay in banishment, not a card ability.
function GAIsCompiled($obj) {
    return $obj !== null && empty($obj->removed) && ($obj->Location ?? '') === 'Banish'
        && !empty($obj->Counters['_compiled']) && empty($obj->Counters['_sealFaceDown']);
}

function GACompiledLeaving($obj, $trigger = '') {
    unset($obj->Counters['_compiled']);
    return true;
}

function GACompileChoices($player) {
    global $playerID;
    $prefix = intval($player) === intval($playerID) ? 'my' : 'their';
    $choices = [];
    foreach(['Hand' => GetHand($player), 'Memory' => GetMemory($player)] as $zone => $cards) {
        foreach($cards as $i => $card) {
            if($card !== null && empty($card->removed) && PropertyContains(EffectiveCardSubtypes($card), 'PROGRAM')) {
                $choices[] = $prefix . $zone . '-' . $i;
            }
        }
    }
    return $choices;
}

function GACompileProgram($player, $selection) {
    if(!in_array($selection, GACompileChoices($player), true)) return false;
    global $playerID;
    // MZMove takes references relative to the acting player.
    $relative = intval($player) === intval($playerID) ? $selection : FlipZonePerspective($selection);
    $moved = MZMove($player, $relative, 'myBanish');
    if($moved === null) return false;
    $moved->Counters['_compiled'] = 1;
    return true;
}

function GACompiledFast($player, $obj) {
    global $cbFastActivationCards, $unconditionalFastCards;
    $id = $obj->CardID;
    $lower = strtolower($id);
    $classes = $cbFastActivationCards[$id] ?? ($cbFastActivationCards[$lower] ?? null);
    $champion = GetPlayerChampion($player);
    if(GAIsCompiled($obj) && IsBeatriceBonusActive($player) && $champion !== null
        && !HasNoAbilities($champion) && ChampionHasInLineage($player, '38oEAzdP20')) return true;
    return CardSpeed($id) === true || PrintedFastActivationActive($player, $id)
        || isset($unconditionalFastCards[$id]) || isset($unconditionalFastCards[$lower])
        || ($classes !== null && IsClassBonusActive($player, $classes));
}

function GACanActivateCompiled($player, $obj, $fastOnly = false) {
    if(!GAIsCompiled($obj) || intval($obj->PlayerID ?? 0) !== intval($player)) return false;
    if($fastOnly && !GACompiledFast($player, $obj)) return false;
    return CanActivateCardForSelection($player, $obj, true)
        && !ActivationRefusedBeforeStart($player, $obj, false, true);
}

function GACompiledChoices($player, $programOnly = false) {
    global $playerID;
    $prefix = intval($player) === intval($playerID) ? 'my' : 'their';
    $choices = [];
    foreach(GetBanish($player) as $i => $card) {
        if(GAIsCompiled($card) && (!$programOnly || PropertyContains(EffectiveCardSubtypes($card), 'PROGRAM'))) $choices[] = $prefix.'Banish-'.$i;
    }
    return $choices;
}

function GABeatriceSacrificeChoices($player) {
    global $playerID;
    $prefix = intval($player) === intval($playerID) ? 'my' : 'their';
    $choices = [];
    foreach(GetField($player) as $i => $card) {
        if($card->removed) continue;
        $type = EffectiveCardType($card); $subtypes = EffectiveCardSubtypes($card);
        if((PropertyContains($type, 'ITEM') && PropertyContains($subtypes, 'POWERCELL'))
            || (PropertyContains($type, 'ALLY') && PropertyContains($subtypes, 'AUTOMATON'))) $choices[] = $prefix.'Field-'.$i;
    }
    return $choices;
}

function GABeatriceSacrifice($player, $selection) {
    if(!in_array($selection, GABeatriceSacrificeChoices($player), true)) return false;
    $obj = GetZoneObject($selection);
    $powercell = PropertyContains(EffectiveCardSubtypes($obj), 'POWERCELL');
    DoSacrificeFighter($player, $selection);
    // Tokens cease in the destination, so the departure is the success condition.
    if(!$obj->removed) return false;
    if($powercell) TriggerPowercellSacrifice($player);
    return true;
}

function GAQueueCompiledCost($player, $programOnly, $reserve = -1) {
    $choices = GACompiledChoices($player, $programOnly);
    if(empty($choices)) return false;
    DecisionQueueController::AddDecision($player, 'MZCHOOSE', implode('&', $choices), 100, tooltip:'Put_a_compiled_card_into_your_graveyard');
    DecisionQueueController::AddDecision($player, 'CUSTOM', 'GACompiledCost|'.intval($programOnly).'|'.$reserve, 100, dontSkipOnPass:1);
    return true;
}

function GAResolveCompiledCost($player, $parts, $answer) {
    $programOnly = !empty($parts[0]); $reserve = intval($parts[1] ?? -1);
    if(!in_array($answer, GACompiledChoices($player, $programOnly), true)) {
        if(!GAQueueCompiledCost($player, $programOnly, $reserve)) {
            // A missing mandatory payment must never fall through to the ability.
            $queue =& GetDecisionQueue($player);
            $queue = array_values(array_filter($queue, fn($d)=>$d->Param !== 'AbilityActivated|sPBk7xPbXw|0'));
        }
        return;
    }
    if(MZMove($player, $answer, 'myGraveyard') === null) return;
    if($reserve >= 0) {
        for($i=0;$i<$reserve;++$i) DecisionQueueController::AddDecision($player, 'CUSTOM', 'ReserveCard', 100);
        DecisionQueueController::AddDecision($player, 'CUSTOM', 'EffectStackOpportunity', 100);
    }
}

function GABeatriceDirective($player) {
    GACBLSummonGroup($player,'dmODHttWk6',2);
    $allies = [];
    foreach(GetField($player) as $card) {
        if(!$card->removed && PropertyContains(EffectiveCardType($card), 'ALLY')
            && PropertyContains(EffectiveCardSubtypes($card), 'AUTOMATON')) $allies[] = $card;
    }
    if(count($allies) >= 7) foreach($allies as $card) AddCounters($player, $card->GetMzID(), 'buff', 1);
}
