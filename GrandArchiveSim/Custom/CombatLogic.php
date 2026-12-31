<?php
/**
 * Combat logic for handling attacks, damage calculation, and combat-related effects.
 *
 * Grand Archive combat flow:
 *   1. Attack cards are played from hand -> EffectStack -> resolve -> enter champion's intent (myIntent zone).
 *   2. A player declares an attack by selecting an awake ally or champion on the field.
 *   3. The attacker is rested (exhausted) as a cost.
 *   4. (Optional) The attacking player may choose a weapon to add to the attack (champion only).
 *   5. The attacking player chooses an attack target -- enemy ally or champion (step 2.c).
 *      - Stealth: units with Stealth can't be targeted unless the attacker has True Sight.
 *      - Intercept: after a champion is attacked, an awake defender with Intercept may redirect that attack.
 *      - Cleave: if the attacker has Cleave, all eligible enemy units become defenders.
 *   6. Additional costs are paid (step 2.d).
 *   7. Restrictions (e.g. Taunt) are reconciled (step 2.e).
 *   8. Combat damage is dealt:
 *      - Attacker's total power = unit power + sum of attack-card powers in intent.
 *      - Damage is dealt to the defender; defender retaliates.
 *   9. After combat, attack cards in intent go to graveyard.
 */

// --- helpers -------------------------------------------------------------------

/**
 * Return the indices of subcards that count as a functional weapon's loaded payload.
 */
function GetFunctionalWeaponLoadedSubcardIndices($weaponObj) {
    if($weaponObj === null || !is_array($weaponObj->Subcards) || empty($weaponObj->Subcards)) return [];

    $weaponSubtypes = EffectiveCardSubtypes($weaponObj);
    $requiredSubtype = null;
    if(PropertyContains($weaponSubtypes, "GUN")) $requiredSubtype = "BULLET";
    else if(PropertyContains($weaponSubtypes, "BOW")) $requiredSubtype = "ARROW";
    else if(PropertyContains($weaponSubtypes, "AETHERWING")) $requiredSubtype = "AETHERCHARGE";
    if($requiredSubtype === null) return [];

    $loadedIndices = [];
    foreach($weaponObj->Subcards as $idx => $cardID) {
        if(PropertyContains(CardSubtypes($cardID), $requiredSubtype)) {
            $loadedIndices[] = $idx;
        }
    }
    return $loadedIndices;
}

function FunctionalWeaponIsLoaded($weaponObj) {
    return !empty(GetFunctionalWeaponLoadedSubcardIndices($weaponObj));
}

/**
 * Return an array of mzIDs for weapon cards on a player's field.
 * Only returns weapons with durability > 0.
 */
function GetAvailableWeapons($player) {
    $weapons = ZoneSearch("myField", ["WEAPON"]);
    $intentCards = GetIntentCards($player);
    $hasAttackCardsInIntent = !empty($intentCards);
    foreach($intentCards as $intentMZ) {
        $intentObj = &GetZoneObject($intentMZ);
        if($intentObj != null && !$intentObj->removed && $intentObj->CardID === "svd53zc9p4") {
            return [];
        }
    }
    $available = [];
    foreach($weapons as $mzID) {
        $obj = &GetZoneObject($mzID);
        if(GALinkedProperty($obj, "cannotUseInAttack") > 0) continue;
        if(GetCounterCount($obj, "durability") > 0) {
            $weaponSubtypes = EffectiveCardSubtypes($obj);
            // Weapons with 0 or less POWER cannot be chosen to attack with.
            if(ObjectCurrentPower($obj) <= 0) continue;
            $isFunctionalWeapon = PropertyContains($weaponSubtypes, "GUN")
                || PropertyContains($weaponSubtypes, "BOW")
                || PropertyContains($weaponSubtypes, "AETHERWING");
            if($isFunctionalWeapon && !FunctionalWeaponIsLoaded($obj) && !GreaterBoonOfDetachmentLoadsWeapon($player, $obj)) continue;
            if($isFunctionalWeapon && $hasAttackCardsInIntent) continue;
            // Mechanized Smasher (qsm3n9yvn1): can't be used with attack cards
            if($obj->CardID === "qsm3n9yvn1" && !empty($intentCards)) continue;
            // Mechanized Smasher: requires 4 wind element cards in memory
            if($obj->CardID === "qsm3n9yvn1") {
                $windMem = ZoneSearch("myMemory", cardElements: ["WIND"]);
                if(count($windMem) < 4) continue;
            }
            // Tideholder Claymore (5iqigcom2r): requires enough hand cards to pay additional cost
            if($obj->CardID === "5iqigcom2r") {
                $waterGY = ZoneSearch("myGraveyard", cardElements: ["WATER"]);
                $cost = max(0, 10 - count($waterGY));
                $hand = &GetHand($player);
                if(count($hand) < $cost) continue;
            }
            // Defender's Maul (chnppup4iz): additional cost to attack — pay (2)
            if($obj->CardID === "chnppup4iz") {
                $hand = &GetHand($player);
                if(count($hand) < 2) continue;
            }
            // Oathbreaker's Justice (f5ooozsikp): additional cost to attack — pay (3)
            if($obj->CardID === "f5ooozsikp") {
                $hand = &GetHand($player);
                if(count($hand) < 3) continue;
            }
            if($obj->CardID === "pyx8bd7ozu") {
                $hand = &GetHand($player);
                if(count($hand) < 2) continue;
            }
            $available[] = $mzID;
        }
    }
    return $available;
}

// Greater Boon of Detachment (MzGWQK0E2o): "You may declare attacks with unloaded Ranger weapons you control as though they were loaded."
function GreaterBoonOfDetachmentLoadsWeapon($player, $weaponObj) {
    if(!PropertyContains(CardClasses($weaponObj->CardID), "RANGER")) return false;
    foreach(GetField($player) as $boonObj) {
        if($boonObj !== null && !$boonObj->removed && $boonObj->CardID === "MzGWQK0E2o" && !HasNoAbilities($boonObj)) return true;
    }
    return false;
}

function GetAttackWeaponChoices($player, $attackerObj) {
    if($attackerObj === null || $attackerObj->removed || GASwordMayAttackAsAlly($attackerObj)) return [];
    $cardType = EffectiveCardType($attackerObj);
    if(PropertyContains($cardType, "CHAMPION")) {
        return GetAvailableWeapons($player);
    }

    $choices = [];
    $availableWeapons = GetAvailableWeapons($player);

    // Huaji of Heaven's Rise (v1iyt8rugx): unique Warrior allies may attack using this weapon.
    if(PropertyContains(EffectiveCardSubtypes($attackerObj), "WARRIOR")
        && PropertyContains($cardType, "UNIQUE")) {
        foreach($availableWeapons as $wMZ) {
            $wObj = GetZoneObject($wMZ);
            if($wObj !== null && !$wObj->removed && $wObj->CardID === "v1iyt8rugx" && !HasNoAbilities($wObj)
                && IsClassBonusActive($player, explode(",", CardClasses("v1iyt8rugx")))) {
                $choices[] = $wMZ;
                return $choices;
            }
        }
    }

    // Galahad, Court Knight (eO5wsjwRyQ): [Class Bonus] can attack using Sword weapons.
    if($attackerObj->CardID === "eO5wsjwRyQ" && !HasNoAbilities($attackerObj)
        && IsClassBonusActive($player, ["WARRIOR"])) {
        foreach($availableWeapons as $wMZ) {
            $wObj = GetZoneObject($wMZ);
            if($wObj !== null && !$wObj->removed && PropertyContains(CardSubtypes($wObj->CardID), "SWORD")) {
                $choices[] = $wMZ;
            }
        }
    }

    // Shadow's Claw (vm4kj3q2sv): [Tristan Bonus] Phantasia allies may attack using this weapon.
    if(PropertyContains($cardType, "ALLY")
        && PropertyContains($cardType, "PHANTASIA")
        && IsClassBonusActive($player, ["ASSASSIN"])) {
        foreach($availableWeapons as $wMZ) {
            $wObj = GetZoneObject($wMZ);
            if($wObj !== null && !$wObj->removed && $wObj->CardID === "vm4kj3q2sv" && !HasNoAbilities($wObj)) {
                $choices[] = $wMZ;
            }
        }
    }

    return $choices;
}

/**
 * Return the mzID of the currently selected combat weapon, or null.
 */
function GetCombatWeapon() {
    $mz = DecisionQueueController::GetVariable("CombatWeapon");
    if($mz === null || $mz === "-" || $mz === "") return null;
    return $mz;
}

function AttackHasPositivePowerWithoutWeapon($attackerObj, $player) {
    $originalWeapon = DecisionQueueController::GetVariable("CombatWeapon");
    DecisionQueueController::StoreVariable("CombatWeapon", "-");
    $hasPositivePower = GetTotalAttackPower($attackerObj, $player) > 0;
    if($originalWeapon === null) DecisionQueueController::ClearVariable("CombatWeapon");
    else DecisionQueueController::StoreVariable("CombatWeapon", $originalWeapon);
    return $hasPositivePower;
}

function AttackHasAnyTargetOption($player, $attackerMZ, $weaponChoices = [], $includeNoWeapon = true) {
    $originalWeapon = DecisionQueueController::GetVariable("CombatWeapon");
    $testWeapons = $includeNoWeapon ? array_merge(["-"], $weaponChoices) : $weaponChoices;
    foreach($testWeapons as $weaponMZ) {
        DecisionQueueController::StoreVariable("CombatWeapon", $weaponMZ);
        if(AttackerHasCleave($attackerMZ, $player)) {
            if($originalWeapon === null) DecisionQueueController::ClearVariable("CombatWeapon");
            else DecisionQueueController::StoreVariable("CombatWeapon", $originalWeapon);
            return true;
        }
        if(!empty(GetValidAttackTargets($attackerMZ))) {
            if($originalWeapon === null) DecisionQueueController::ClearVariable("CombatWeapon");
            else DecisionQueueController::StoreVariable("CombatWeapon", $originalWeapon);
            return true;
        }
    }
    if($originalWeapon === null) DecisionQueueController::ClearVariable("CombatWeapon");
    else DecisionQueueController::StoreVariable("CombatWeapon", $originalWeapon);
    return false;
}

function GetAttackTargetOptionsAcrossWeaponChoices($player, $attackerMZ, $weaponChoices = [], $includeNoWeapon = true) {
    $originalWeapon = DecisionQueueController::GetVariable("CombatWeapon");
    $testWeapons = $includeNoWeapon ? array_merge(["-"], $weaponChoices) : $weaponChoices;
    $targets = [];
    foreach($testWeapons as $weaponMZ) {
        DecisionQueueController::StoreVariable("CombatWeapon", $weaponMZ);
        foreach(GetValidAttackTargets($attackerMZ) as $targetMZ) {
            if(!in_array($targetMZ, $targets, true)) $targets[] = $targetMZ;
        }
    }
    if($originalWeapon === null) DecisionQueueController::ClearVariable("CombatWeapon");
    else DecisionQueueController::StoreVariable("CombatWeapon", $originalWeapon);
    return $targets;
}

function ReplacePendingAttackTargetChoiceWithCleave($player, $attackerMZ) {
    $queue = &GetDecisionQueue($player);
    for($qi = count($queue) - 1; $qi >= 0; --$qi) {
        $decision = $queue[$qi] ?? null;
        if($decision === null) continue;
        $param = $decision->Param ?? '';
        if($decision->Type === "MZCHOOSE" && ($decision->Tooltip ?? '') === "Choose_attack_target") {
            array_splice($queue, $qi, 1);
            continue;
        }
        if($decision->Type === "CUSTOM" && $param === "AttackTargetChosen|" . $attackerMZ) {
            array_splice($queue, $qi, 1);
            continue;
        }
    }
    DecisionQueueController::AddDecision($player, "CUSTOM", "CleaveAttack|" . $attackerMZ, 100);
}

/**
 * Return an array of mzIDs for attack cards currently in a player's intent zone.
 */
function GetIntentCards($player) {
    global $playerID;
    $zone = $player == $playerID ? "myIntent" : "theirIntent";
    $zoneArr = &GetZone($zone);
    $results = [];
    for($i = 0; $i < count($zoneArr); ++$i) {
        $intentObj = $zoneArr[$i] ?? null;
        if($intentObj === null || $intentObj->removed) continue;
        $results[] = $zone . "-" . $i;
    }
    return $results;
}

/**
 * The stat a unit assigns combat damage with: its POWER, or its LIFE while Mist Resonance's Harmonize effect (hw8dxKAnMX_HARMONIZE: "allies you control assign damage with their life stat instead of
 * power stat until end of turn") applies to it. Only the unit's own stat is swapped; attack cards and weapons keep adding their own power.
 */
function CombatDamageStat($obj) {
    if($obj === null) return 0;
    if(PropertyContains(EffectiveCardType($obj), "ALLY") && in_array("hw8dxKAnMX_HARMONIZE", explode(",", CardCurrentEffects($obj)), true)) {
        return max(0, ObjectCurrentHP($obj));
    }
    return ObjectCurrentPower($obj);
}

/**
 * Calculate the total attack power for a combat:
 *   base unit power  +  sum of power from all attack cards in the attacker's intent.
 */
function GetTotalAttackPower($attackerObj, $player, $ignoredIntentMZ = null) {
    $totalPower = CombatDamageStat($attackerObj);
    foreach($attackerObj->TurnEffects ?? [] as $effect) {
        if(str_starts_with($effect,"DTR_ATTACK_POWER_")) $totalPower += intval(substr($effect,strlen("DTR_ATTACK_POWER_")));
    }
    $intentCards = GetIntentCards($player);
    foreach($intentCards as $mzID) {
        if($ignoredIntentMZ !== null && $mzID === $ignoredIntentMZ) continue;
        $intentObj = &GetZoneObject($mzID);
        if(in_array('TRISTAN_CLEANED', $intentObj->TurnEffects ?? [], true)) continue;
        $intentPower = ObjectCurrentPower($intentObj);
        if($intentPower > 0) {
            $totalPower += $intentPower;
        }
    }
    // Add weapon power if a weapon was selected for this attack
    $weaponMZ = GetCombatWeapon();
    if($weaponMZ !== null) {
        $weaponObj = &GetZoneObject($weaponMZ);
        if($weaponObj !== null) {
            $weaponPower = ObjectCurrentPower($weaponObj);
            if($weaponPower > 0) {
                $totalPower += $weaponPower;
            }
        }
    }

    // Merlin, Kingslayer (rz1bqry41l): "CARDNAME's attacks get +2 [POWER] until end of turn" once the recollection trigger found an even level count.
    // It is the champion's attack that gets the bonus (counted once, whatever mix of weapon and attack card it uses), not each attack card.
    if($attackerObj !== null && PropertyContains(EffectiveCardType($attackerObj), "CHAMPION") && $attackerObj->CardID === "rz1bqry41l"
       && !HasNoAbilities($attackerObj) && in_array("rz1bqry41l", $attackerObj->TurnEffects)) {
        $totalPower += 2;
    }

    // Beguiling Coup (q1b6htzcox): [Element Bonus] if this is one of your omens and
    // you have no other reserve cost 1 omens, your champion's attacks get +1 POWER.
    if($attackerObj !== null && PropertyContains(EffectiveCardType($attackerObj), "CHAMPION")) {
        $banish = GetBanish($player);
        $reserveOneOmenCount = 0;
        $hasBeguilingCoupOmen = false;
        foreach($banish as $bObj) {
            if($bObj->removed) continue;
            if(GetCounterCount($bObj, "omen") <= 0) continue;
            if(intval(CardCost_reserve($bObj->CardID)) !== 1) continue;
            ++$reserveOneOmenCount;
            if($bObj->CardID === "q1b6htzcox") {
                $hasBeguilingCoupOmen = true;
            }
        }
        if($hasBeguilingCoupOmen && $reserveOneOmenCount === 1) {
            $totalPower += 1;
        }
    }

    // Lorraine, Blademaster (TJTeWcZnsQ): On Enter grants
    // "CARDNAME's attacks get +2 POWER until end of turn."
    // Apply this once to the full attack total (not per intent card).
    if($attackerObj !== null
        && $attackerObj->CardID === "TJTeWcZnsQ"
        && in_array("TJTeWcZnsQ", $attackerObj->TurnEffects ?? [])) {
        $totalPower += 2;
    }

    return $totalPower;
}

// $attackerObj is optional: pass it when the caller already has it resolved (e.g.
// GetAttackThreatAmount), otherwise it's resolved here via GetCombatAttackerMZ() (ambient
// $playerID, same perspective convention GetIntentCards($player) below already relies on).
function AttackHasDamageDoubleEffect($player, $ignoredIntentMZ = null, $attackerObj = null) {
    if($attackerObj === null) {
        $attackerMZ = GetCombatAttackerMZ();
        $attackerObj = $attackerMZ !== null ? GetZoneObject($attackerMZ) : null;
    }
    $intentCards = GetIntentCards($player);
    foreach($intentCards as $intentMZ) {
        if($ignoredIntentMZ !== null && $intentMZ === $ignoredIntentMZ) continue;
        $intentObj = GetZoneObject($intentMZ);
        if($intentObj === null || $intentObj->removed) continue;
        $tag = $intentObj->CardID . "_DOUBLE";
        if(in_array($tag, $intentObj->TurnEffects ?? [])) return true;
        // Some generated onAttack closures for an ATTACK card played from hand tag the ambient
        // "mzID" DQ variable directly (e.g. AddTurnEffect($mzID, ...)) instead of resolving the
        // true intent-card mzID the way Rending Flames' own Custom-code implementation does. Per
        // OnAttackTrigger()'s own doc comment, that ambient value is the ATTACKING UNIT's own field
        // mzID for every onAttack closure fired during that dispatch, not the intent card -- so a
        // naively-authored closure's tag lands on the attacker instead (confirmed live for Strike of
        // Singularity/AMv1u54B2s). Check there too.
        if($attackerObj !== null && !$attackerObj->removed && in_array($tag, $attackerObj->TurnEffects ?? [])) {
            return true;
        }
    }
    return false;
}

function GetAttackThreatAmount($attackerObj, $player, $ignoredIntentMZ = null) {
    $totalPower = GetTotalAttackPower($attackerObj, $player, $ignoredIntentMZ);
    if($totalPower <= 0) return 0;
    if(AttackHasDamageDoubleEffect($player, $ignoredIntentMZ, $attackerObj)) {
        $totalPower *= 2;
    }
    return $totalPower;
}

function ResolveIntentThreatAttackerMZ($player) {
    $combatAttacker = GetCombatAttackerMZ();
    if($combatAttacker !== null && $combatAttacker !== "-") {
        $attackerObj = GetZoneObject($combatAttacker);
        if($attackerObj !== null && !$attackerObj->removed && intval($attackerObj->Controller ?? 0) === intval($player)) {
            return $combatAttacker;
        }
    }

    $champions = ZoneSearch("myField", ["CHAMPION"]);
    return empty($champions) ? null : $champions[0];
}

function IntentThreatenedDamageDisplay($obj) {
    $player = intval($obj->Controller ?? 0);
    if($player <= 0) return 0;
    global $playerID;
    $savedPlayerID = $playerID;
    $playerID = $player;

    $attackerMZ = ResolveIntentThreatAttackerMZ($player);
    if($attackerMZ === null) {
        $fallback = max(0, ObjectCurrentPower($obj));
        $playerID = $savedPlayerID;
        return $fallback;
    }

    $attackerObj = GetZoneObject($attackerMZ);
    if($attackerObj === null || $attackerObj->removed) {
        $fallback = max(0, ObjectCurrentPower($obj));
        $playerID = $savedPlayerID;
        return $fallback;
    }

    $totalWithCard = GetAttackThreatAmount($attackerObj, $player);
    $playerID = $savedPlayerID;
    return max(0, $totalWithCard);
}

/**
 * Check whether the attacking side has True Sight for this combat.
 * True Sight can come from:
 *   - The attacking unit itself ("This unit's attacks can target units with stealth.")
 *   - Attack cards in the attacker's intent zone ("This attack can target units with stealth.")
 *   - Weapons used in the attack
 */
function AttackerHasTrueSight($attackerMZ, $player) {
    if(!is_string($attackerMZ) || $attackerMZ === "" || $attackerMZ === "-") return false;
    // Check the attacking unit
    $attacker = &GetZoneObject($attackerMZ);
    if(HasTrueSight($attacker)) return true;

    // Check attack cards in intent
    $intentCards = GetIntentCards($player);
    foreach($intentCards as $intentMZ) {
        $intentObj = &GetZoneObject($intentMZ);
        if(HasTrueSight($intentObj)) return true;
    }

    // Check the weapon used in this attack
    $weaponMZ = GetCombatWeapon();
    if($weaponMZ !== null) {
        $weaponObj = &GetZoneObject($weaponMZ);
        if($weaponObj !== null && HasTrueSight($weaponObj)) return true;
    }

    return false;
}

/**
 * Check whether the attacking side has Cleave for this combat.
 * Cleave can come from:
 *   - The attacking unit itself ("Attack all units a chosen opponent controls.")
 *   - Attack cards in the attacker's intent zone (e.g. Hurricane Sweep)
 *   - Weapons used in the attack
 */
function AttackerHasCleave($attackerMZ, $player) {
    if(!is_string($attackerMZ) || $attackerMZ === "" || $attackerMZ === "-") return false;
    // Check the attacking unit
    $attacker = &GetZoneObject($attackerMZ);
    if($attacker === null) return false;
    if(!HasNoAbilities($attacker) && HasKeyword_Cleave($attacker)) return true;

    // Check attack cards in intent
    $intentCards = GetIntentCards($player);
    foreach($intentCards as $intentMZ) {
        $intentObj = &GetZoneObject($intentMZ);
        if(HasKeyword_Cleave($intentObj)) return true;
    }

    // Bestial Frenzy (HsaWNAsmAQ): cleave via turn effect
    if(!HasNoAbilities($attacker) && ObjectHasEffect($attacker, "HsaWNAsmAQ_CLEAVE")) return true;

    // Bandersnatch, Frumious Foe (4yqL9xtzVi): cleave via activated ability turn effect
    if(!HasNoAbilities($attacker) && ObjectHasEffect($attacker, "4yqL9xtzVi_CLEAVE")) return true;

    // Heartsong Reclamation (d253WtyIXr): Animal/Beast allies you control gain cleave this turn
    if(!HasNoAbilities($attacker)
        && GlobalEffectCount($player, "d253WtyIXr_CLEAVE") > 0
        && PropertyContains(EffectiveCardType($attacker), "ALLY")
        && (PropertyContains(EffectiveCardSubtypes($attacker), "ANIMAL")
            || PropertyContains(EffectiveCardSubtypes($attacker), "BEAST"))) {
        return true;
    }

    // Hemorrhaging Rend (xiazfnm292): [Damage 20+] Cleave — check if intent has this card and champion has 20+ damage
    foreach($intentCards as $intentMZ) {
        $intentObj = &GetZoneObject($intentMZ);
        if($intentObj->CardID === "xiazfnm292") {
            $champMZ = FindChampionMZ($player);
            if($champMZ !== null) {
                $champObj = GetZoneObject($champMZ);
                if($champObj !== null && $champObj->Damage >= 20) return true;
            }
        }
    }

    // Check the weapon used in this attack
    $weaponMZ = GetCombatWeapon();
    if($weaponMZ !== null) {
        $weaponObj = &GetZoneObject($weaponMZ);
        if($weaponObj !== null && !HasNoAbilities($weaponObj) && HasKeyword_Cleave($weaponObj)) return true;
    }

    return false;
}

/**
 * Get valid attack targets on the opponent's field.
 * Enforces:
 *   - Stealth: units with Stealth can't be targeted unless the attacker has True Sight.
 *   - Taunt: if any remaining opposing awake unit has Taunt, only those may be targeted.
 */
function GetValidAttackTargets($attackerMZ) {
    if(GALinkedProperty(GetZoneObject($attackerMZ), "cannotUseInAttack") > 0) return [];
    if(!is_string($attackerMZ) || $attackerMZ === "" || $attackerMZ === "-") return [];
    global $playerID;
    $player = (strpos($attackerMZ, "my") === 0) ? $playerID : (($playerID == 1) ? 2 : 1);

    // Ominous Shadow (gveirpdm44): can only attack units your champion dealt combat damage to this turn
    $attacker = &GetZoneObject($attackerMZ);
    if($attacker !== null && $attacker->CardID === "gveirpdm44" && !HasNoAbilities($attacker)) {
        $champDamageTargets = GetChampionCombatDamageTargets($player);
        if(empty($champDamageTargets)) return []; // No valid targets
        // Filter to only units still on opponent field
        $opponents = ZoneSearch("theirField", ["ALLY", "CHAMPION"]);
        $validTargets = [];
        foreach($opponents as $mzID) {
            if(in_array($mzID, $champDamageTargets)) {
                $validTargets[] = $mzID;
            }
        }
        return GACBLAttackTargets($attacker, $validTargets);
    }

    $opponents = ZoneSearch("theirField", ["ALLY", "CHAMPION"]);

    // Siegeable domains are valid attack targets (not units, but can be attacked)
    $oppField = GetZone("theirField");
    foreach($oppField as $oi => $oObj) {
        if(!$oObj->removed && IsSiegeable($oObj)) {
            $siegeMZ = "theirField-" . $oi;
            if(!in_array($siegeMZ, $opponents)) {
                $opponents[] = $siegeMZ;
            }
        }
    }

    if(empty($opponents)) return $opponents;

    // Stealth: filter out units with Stealth unless the attacker has True Sight
    $hasTrueSight = AttackerHasTrueSight($attackerMZ, $player);
    if(!$hasTrueSight) {
        $nonStealthOpponents = [];
        foreach($opponents as $mzID) {
            $obj = &GetZoneObject($mzID);
            if(!HasStealth($obj)) {
                $nonStealthOpponents[] = $mzID;
            }
        }
        $opponents = $nonStealthOpponents;
        if(empty($opponents)) return $opponents;
    }

    $opponents = GACBLAttackTargets($attacker, $opponents);
    $bypassIntercept = AttackBypassesInterceptAndTaunt($attackerMZ, $player);

    // Check for Taunt -- awake units with Taunt must be targeted before other units.
    // Unblockable bypasses Taunt just as it bypasses Intercept (same $bypassIntercept flag).
    // Taunt only applies while the unit is awake (Status == 2).
    if(!$bypassIntercept) {
        $tauntTargets = [];
        foreach($opponents as $mzID) {
            $obj = &GetZoneObject($mzID);
            if(HasTaunt($obj) && $obj->Status == 2) {
                $tauntTargets[] = $mzID;
            }
        }
        // If any opposing unit has Taunt (and is awake), only those may be targeted
        if(!empty($tauntTargets)) {
            return $tauntTargets;
        }
    }

    // Beguiling Bandit (jyrqgyj9vn): can't be attacked unless attacker pays (1)
    // Filter out BB if attacker has no available reserve sources
    $reservableSources = count(GetZone("myHand"));
    $myFieldCards = GetZone("myField");
    foreach($myFieldCards as $fObj) {
        if(!$fObj->removed && isset($fObj->Status) && $fObj->Status == 2 && HasReservable($fObj)) {
            $reservableSources++;
        }
    }
    if($reservableSources == 0) {
        $opponents = array_values(array_filter($opponents, function($mzID) {
            $obj = GetZoneObject($mzID);
            return $obj === null || $obj->CardID !== "jyrqgyj9vn" || HasNoAbilities($obj);
        }));
        if(empty($opponents)) return $opponents;
    }

    // Hailfinch (3XV4QlQXfy): can't be attacked unless attacker pays (2)
    // Filter out Hailfinch if attacker has fewer than 2 reserve sources
    if($reservableSources < 2) {
        $opponents = array_values(array_filter($opponents, function($mzID) {
            $obj = GetZoneObject($mzID);
            return $obj === null || $obj->CardID !== "3XV4QlQXfy" || HasNoAbilities($obj);
        }));
        if(empty($opponents)) return $opponents;
    }

    return $opponents;
}

function AttackBypassesInterceptAndTaunt($attackerMZ, $player) {
    $attacker = &GetZoneObject($attackerMZ);

    if($attacker !== null && $attacker->CardID === "gveirpdm44" && !HasNoAbilities($attacker)) return true;
    if($attacker !== null && HasStealth($attacker)) {
        $attackerGlobalEffectsZone = ($player === $GLOBALS['playerID']) ? "myGlobalEffects" : "theirGlobalEffects";
        if(ZoneContainsCardID($attackerGlobalEffectsZone, "2bzajcZZRD_STEALTH_FREE")) return true;
    }
    if($attacker !== null && $attacker->CardID === "uCIEMgGjWe" && IsClassBonusActive($player, CardClasses("uCIEMgGjWe"))) return true;
    if($attacker !== null && in_array("6g7xgwve1d", $attacker->TurnEffects)) return true;
    if($attacker !== null) {
        if(array_intersect(["5v598k3m1w_ATTACK", "5v598k3m1w-SHENJU_ATTACK"], $attacker->TurnEffects)) return true;
        // Before target selection, preview the next attack's unblockable. A Command
        // granted during combat must wait for the following attack.
        if(DecisionQueueController::GetVariable("CombatTarget") === null
            && array_intersect(["5v598k3m1w", "5v598k3m1w-SHENJU"], $attacker->TurnEffects)) return true;
    }
    if($attacker !== null && in_array("b0iz7wm7ow_UNBLOCKABLE", $attacker->TurnEffects)) return true;
    if($attacker !== null && in_array("UNBLOCKABLE", $attacker->TurnEffects)) return true;

    $intentCards = GetIntentCards($player);
    foreach($intentCards as $intentMZ) {
        $intentObj = &GetZoneObject($intentMZ);
        if($intentObj !== null && $intentObj->CardID === "jTBNAEedbg"
            && in_array("PREPARED", $intentObj->TurnEffects)) {
            return true;
        }
    }
    foreach($intentCards as $intentMZ) {
        $intentObj = &GetZoneObject($intentMZ);
        if($intentObj !== null && $intentObj->CardID === "DHn9J7gX6g"
            && in_array("PREPARED", $intentObj->TurnEffects)
            && IsClassBonusActive($player, explode(",", CardClasses("DHn9J7gX6g")))) {
            return true;
        }
    }
    foreach($intentCards as $intentMZ) {
        $intentObj = &GetZoneObject($intentMZ);
        if($intentObj !== null && $intentObj->CardID === "yguf3aw2ct"
            && in_array("UNBLOCKABLE", $intentObj->TurnEffects ?? [])) {
            return true;
        }
        if($intentObj !== null && $intentObj->CardID === "o191zv86la"
            && in_array("PREPARED", $intentObj->TurnEffects ?? [])
            && IsClassBonusActive($player, ["ASSASSIN"])) {
            return true;
        }
    }
    return false;
}

function GetAvailableInterceptRedirectTargets($attackerMZ, $targetMZ, $attackerPlayer) {
    $targetObj = GetZoneObject($targetMZ);
    if($targetObj === null || !PropertyContains(EffectiveCardType($targetObj), "CHAMPION")) return [];
    if(AttackBypassesInterceptAndTaunt($attackerMZ, $attackerPlayer)) return [];

    $defenderPlayer = ($attackerPlayer == 1) ? 2 : 1;
    global $playerID;
    $zone = ($defenderPlayer == $playerID) ? "myField" : "theirField";
    $attackerHasTrueSight = AttackerHasTrueSight($attackerMZ, $attackerPlayer);
    $interceptTargets = [];
    foreach(GetZone($zone) as $idx => $obj) {
        if($obj->removed) continue;
        if($obj->Status != 2) continue;
        if(!PropertyContains(EffectiveCardType($obj), "ALLY")) continue;
        if(PlayerLevel($obj->Controller) < PrideAmount($obj)) continue;
        if(!HasIntercept($obj)) continue;
        if(HasStealth($obj) && !$attackerHasTrueSight) continue;
        $interceptTargets[] = $zone . "-" . $idx;
    }
    return $interceptTargets;
}

function ConvertMzToPlayerPerspective($mzID, $targetPlayer) {
    global $playerID;
    if($mzID === null || $mzID === "-" || $mzID === "") return $mzID;
    return ($targetPlayer == $playerID) ? $mzID : FlipZonePerspective($mzID);
}

function CombatTargetMarker() {
    return "COMBAT_TARGET_MARKER";
}

function GetFieldObjectUniqueID($mzID, $perspectivePlayer = null) {
    if($mzID === null || $mzID === "" || $mzID === "-") return null;
    global $playerID;
    $savedPlayerID = $playerID;
    if($perspectivePlayer !== null && intval($perspectivePlayer) > 0) {
        $playerID = intval($perspectivePlayer);
    }
    $obj = GetZoneObject($mzID);
    $playerID = $savedPlayerID;
    if($obj === null || $obj->removed || !isset($obj->UniqueID)) return null;
    $uniqueID = intval($obj->UniqueID);
    return $uniqueID > 0 ? $uniqueID : null;
}

function ClearCombatAttackerState() {
    // Remove the consumed Command bonus on every combat exit, including a missing attacker.
    foreach([1, 2] as $owner) {
        foreach(GetField($owner) as $obj) {
            if($obj === null) continue;
            $obj->TurnEffects = array_values(array_filter($obj->TurnEffects ?? [], fn($effect) => !str_starts_with($effect, "DTR_ATTACK_POWER_")));
            $obj->TurnEffects = array_values(array_filter($obj->TurnEffects ?? [], fn($effect) => !str_starts_with($effect, "yakyp6odw3-RANGED_")));
            $obj->TurnEffects = array_values(array_diff($obj->TurnEffects ?? [],
                ["5v598k3m1w_ATTACK", "5v598k3m1w-SHENJU_ATTACK"]));
        }
    }
    DecisionQueueController::ClearVariable("CombatAttacker");
    DecisionQueueController::ClearVariable("CombatAttackerUniqueID");
}

/**
 * Per-object (not blanket) protection for Core/DecisionQueueController.php's CleanupRemovedCards():
 * it splices every other ->removed object out of its zone as normal, but SKIPS one whose UniqueID
 * is returned here, leaving it in place (still flagged ->removed, just not yet purged) for whatever
 * still needs to read it as a phantom. A blanket "defer cleanup for all of combat" flag was tried
 * first and reverted: it also suppressed OTHER, unrelated objects' cleanup that happened to occur
 * during the same combat (an unrelated kill, a banished weapon from a different ability), compacting
 * their zones later than baseline (pre-migration) ever did and shifting a later card's position out
 * from under fixtures recorded against baseline's timing (bulwark-sword, life-essence-amulet,
 * lorraine-cleave-draw, weapon-true-sight, and others). Per-object protection leaves every
 * OTHER object's cleanup timing completely untouched, exactly matching baseline, while still
 * protecting exactly what's needed.
 *
 * The protected set is the union of two sources:
 *  - ProtectRemovedCardUniqueID()'s short-lived explicit list (below): covers an object destroyed
 *    moments before it's even queued -- e.g. a weapon's durability hits 0 in CombatDealDamage(),
 *    destroying it instants before that same function calls OnHitTrigger() to queue the weapon's
 *    own on-hit ability, which still needs to find and CardID-check it.
 *  - Every not-yet-fired ON_ATTACK/ON_HIT/ON_KILL/LEAVE_FIELD EffectStack entry's own
 *    "selfUniqueID" context (stored by QueueAttackTriggeredAbility() and friends, and
 *    QueueLeaveFieldTriggeredAbility(), GameLogic.php): covers the object for as long as its
 *    queued entry is still waiting to resolve -- an Opportunity window round, a fast-card
 *    response resolving ahead of it on the stack, however long that takes. LEAVE_FIELD is the
 *    one case here where the object has *already* been moved (not destroyed) by the time this
 *    matters: OnLeaveField() queues before the caller's own MZMove() runs, so the object at its
 *    captured mzID is marked removed the instant that move happens, not from dying -- protecting
 *    it keeps GetZoneObject($mzID) inside the (generated, unmodifiable) leaveFieldAbilities
 *    closures resolving to the same pre-move object they'd have seen firing synchronously.
 */
function GetProtectedRemovedCardUniqueIDs() {
    $ids = [];
    $explicit = json_decode(DecisionQueueController::GetVariable("ProtectedRemovedCardUniqueIDs") ?? "[]", true);
    if (is_array($explicit)) {
        foreach ($explicit as $uid) { $ids[] = intval($uid); }
    }
    $stack = GetEffectStack();
    foreach ($stack as $entry) {
        if ($entry === null || !empty($entry->removed)) continue;
        $type = $entry->TriggerType ?? "";
        if ($type !== "ON_ATTACK" && $type !== "ON_HIT" && $type !== "ON_KILL" && $type !== "LEAVE_FIELD") continue;
        $context = is_array($entry->Counters) ? $entry->Counters : [];
        if (isset($context['selfUniqueID'])) {
            $uid = intval($context['selfUniqueID']);
            if ($uid > 0) $ids[] = $uid;
        }
    }
    return array_values(array_unique($ids));
}

/**
 * Add a UniqueID to the short-lived explicit protected list (see GetProtectedRemovedCardUniqueIDs()
 * above). Call this right before anything that might destroy an object an about-to-be-queued
 * on-attack/on-hit/on-kill ability still needs to find -- e.g. weapon durability loss
 * (CombatDealDamage/CleaveDealDamage) or at the top of OnAttackTrigger()/OnHitTrigger()/
 * OnKillTrigger() to protect the attacker/weapon/each intent card THEY are about to inspect (any of
 * which may have just been destroyed by an unrelated earlier event this same combat step).
 * $uniqueID may be null (a convenience for callers passing straight through
 * GetFieldObjectUniqueID()'s possibly-null result) -- silently ignored.
 */
function ProtectRemovedCardUniqueID($uniqueID) {
    if ($uniqueID === null) return;
    $uniqueID = intval($uniqueID);
    if ($uniqueID <= 0) return;
    $explicit = json_decode(DecisionQueueController::GetVariable("ProtectedRemovedCardUniqueIDs") ?? "[]", true);
    if (!is_array($explicit)) $explicit = [];
    if (!in_array($uniqueID, $explicit, true)) {
        $explicit[] = $uniqueID;
        DecisionQueueController::StoreVariable("ProtectedRemovedCardUniqueIDs", json_encode($explicit));
    }
}

/**
 * Close the short explicit list opened by ProtectRemovedCardUniqueID() once the dispatch that
 * needed it has finished queueing everything it's going to queue. Called at the end of
 * OnAttackTrigger()/OnHitTrigger()/OnKillTrigger(), and as a backstop after every engine action
 * (EngineActionSettled(), the EngineExecuteLoadedAction() hook in Core/EngineActionRunner.php) and
 * once per turn from WakeUpPhase() -- so an early return skipping the explicit clear inside one of
 * those three functions still can't leak the explicit list past the current action. Safe (a no-op)
 * when nothing is on it. Clearing it doesn't reduce protection for anything actually still pending:
 * GetProtectedRemovedCardUniqueIDs()'s stack scan keeps covering every queued-but-unfired entry
 * regardless of what's on this explicit list.
 */
function ClearProtectedRemovedCardUniqueIDs() {
    DecisionQueueController::ClearVariable("ProtectedRemovedCardUniqueIDs");
}

function EngineActionSettled() {
    ClearProtectedRemovedCardUniqueIDs();
}

function ClearCombatTargetState($clearMarkers = false) {
    if($clearMarkers) {
        ClearCombatTargetMarkers();
    }
    DecisionQueueController::ClearVariable("CombatTarget");
    DecisionQueueController::ClearVariable("CombatTargetUniqueID");
}

function StoreCombatAttackerState($attackerMZ, $attackerPlayer = null) {
    if($attackerMZ === null || $attackerMZ === "" || $attackerMZ === "-") {
        ClearCombatAttackerState();
        return;
    }
    DecisionQueueController::StoreVariable("CombatAttacker", $attackerMZ);
    global $playerID;
    $resolvedPlayer = $attackerPlayer !== null ? intval($attackerPlayer) : intval(DecisionQueueController::GetVariable("CombatAttackerPlayer") ?? strval($playerID));
    $uniqueID = GetFieldObjectUniqueID($attackerMZ, $resolvedPlayer);
    DecisionQueueController::StoreVariable("CombatAttackerUniqueID", $uniqueID === null ? null : strval($uniqueID));
}

function StoreCombatTargetState($targetMZ, $attackerPlayer = null) {
    if($targetMZ === null || $targetMZ === "" || $targetMZ === "-") {
        ClearCombatTargetState();
        return;
    }
    DecisionQueueController::StoreVariable("CombatTarget", $targetMZ);
    global $playerID;
    $resolvedPlayer = $attackerPlayer !== null ? intval($attackerPlayer) : intval(DecisionQueueController::GetVariable("CombatAttackerPlayer") ?? strval($playerID));
    $uniqueID = GetFieldObjectUniqueID($targetMZ, $resolvedPlayer);
    DecisionQueueController::StoreVariable("CombatTargetUniqueID", $uniqueID === null ? null : strval($uniqueID));
}

function ClearCombatStateForMissingAttacker() {
    ClearCombatTargetState(true);
    ClearCombatAttackerState();
    DecisionQueueController::ClearVariable("CombatAttackerPlayer");
    DecisionQueueController::ClearVariable("CombatIsCleave");
    DecisionQueueController::ClearVariable("CombatMultistrikeUIDs");
    DecisionQueueController::ClearVariable("CombatWeapon");
    DecisionQueueController::ClearVariable("CombatDamageAmount");
    DecisionQueueController::ClearVariable("CombatLorraineBlademasterDraw");
}

function ResolveCombatParticipantByUniqueID($attackerPlayer, $zoneName, $mzPrefix, $uniqueIDVarName, $mzVarName, $clearMarkersOnMissing = false) {
    $uniqueID = intval(DecisionQueueController::GetVariable($uniqueIDVarName) ?? "0");
    if($uniqueID <= 0) {
        if($mzVarName === "CombatTarget") ClearCombatTargetState($clearMarkersOnMissing);
        else ClearCombatAttackerState();
        return null;
    }

    global $playerID;
    $savedPlayerID = $playerID;
    $playerID = $attackerPlayer;

    $field = GetZone($zoneName);
    for($i = 0; $i < count($field); ++$i) {
        $obj = $field[$i] ?? null;
        if($obj === null || $obj->removed || !isset($obj->UniqueID)) continue;
        if(intval($obj->UniqueID) !== $uniqueID) continue;
        $mzID = $mzPrefix . $i;
        $playerID = $savedPlayerID;
        if($mzVarName === "CombatTarget") StoreCombatTargetState($mzID);
        else StoreCombatAttackerState($mzID);
        return $mzID;
    }

    $playerID = $savedPlayerID;
    if($mzVarName === "CombatTarget") ClearCombatTargetState($clearMarkersOnMissing);
    else ClearCombatStateForMissingAttacker();
    return null;
}

function ResolveCombatAttackerByUniqueID($attackerPlayer) {
    return ResolveCombatParticipantByUniqueID($attackerPlayer, "myField", "myField-", "CombatAttackerUniqueID", "CombatAttacker");
}

function ResolveCombatTargetByUniqueID($attackerPlayer) {
    return ResolveCombatParticipantByUniqueID($attackerPlayer, "theirField", "theirField-", "CombatTargetUniqueID", "CombatTarget", true);
}

function RefreshCombatTargetForHit($attackerPlayer) {
    $targetUniqueID = intval(DecisionQueueController::GetVariable("CombatTargetUniqueID") ?? "0");
    if($targetUniqueID <= 0) {
        ClearCombatTargetState(true);
        return null;
    }

    $targetMZ = ResolveCombatTargetByUniqueID($attackerPlayer);
    if($targetMZ === null || $targetMZ === "" || $targetMZ === "-") {
        ClearCombatTargetState(true);
        return null;
    }

    $targetObj = GetZoneObject($targetMZ);
    if($targetObj === null || $targetObj->removed || intval($targetObj->UniqueID ?? 0) !== $targetUniqueID) {
        ClearCombatTargetState(true);
        return null;
    }

    return $targetMZ;
}

function SyncCombatStateToFieldUniqueIDs() {
    $attackerPlayer = intval(DecisionQueueController::GetVariable("CombatAttackerPlayer") ?? "0");
    if($attackerPlayer <= 0) return;
    if(ResolveCombatAttackerByUniqueID($attackerPlayer) === null) return;
    ResolveCombatTargetByUniqueID($attackerPlayer);
}

function ClearCombatTargetMarkers() {
    $marker = CombatTargetMarker();
    foreach(GetAllZones() as $zoneName) {
        $zone = &GetZone($zoneName);
        if(!is_array($zone)) continue;
        foreach($zone as $obj) {
            if($obj === null || !property_exists($obj, "TurnEffects") || !is_array($obj->TurnEffects)) continue;
            while(($key = array_search($marker, $obj->TurnEffects)) !== false) {
                array_splice($obj->TurnEffects, $key, 1);
            }
        }
    }
}

function MarkCombatTarget($attackerPlayer, $targetMZ) {
    if($targetMZ === null || $targetMZ === "-" || $targetMZ === "") return false;
    global $playerID;
    $savedPlayerID = $playerID;
    $playerID = $attackerPlayer;

    ClearCombatTargetMarkers();
    $targetObj = GetZoneObject($targetMZ);
    if($targetObj === null || $targetObj->removed) {
        $playerID = $savedPlayerID;
        return false;
    }
    AddTurnEffect($targetMZ, CombatTargetMarker());

    $playerID = $savedPlayerID;
    return true;
}

function ResolveCombatTargetMarker($attackerPlayer) {
    global $playerID;
    $savedPlayerID = $playerID;
    $playerID = $attackerPlayer;

    $marker = CombatTargetMarker();
    $defenderField = GetZone("theirField");
    for($i = 0; $i < count($defenderField); ++$i) {
        $obj = $defenderField[$i] ?? null;
        if($obj === null || $obj->removed) continue;
        if(in_array($marker, $obj->TurnEffects ?? [])) {
            $targetMZ = "theirField-" . $i;
            StoreCombatTargetState($targetMZ);
            $playerID = $savedPlayerID;
            return $targetMZ;
        }
    }

    $playerID = $savedPlayerID;
    return null;
}

function CancelCombatForMissingTarget($attackerPlayer) {
    SetFlashMessage("Attack canceled because the target left the field.");
    ClearCombatTargetState(true);
    ClearIntent($attackerPlayer);
    ClearCombatAttackerState();
    DecisionQueueController::ClearVariable("CombatAttackerPlayer");
    DecisionQueueController::ClearVariable("CombatIsCleave");
    DecisionQueueController::ClearVariable("CombatMultistrikeUIDs");
    DecisionQueueController::ClearVariable("CombatWeapon");
    DecisionQueueController::ClearVariable("CombatDamageAmount");
    DecisionQueueController::ClearVariable("CombatLorraineBlademasterDraw");
    ClearProtectedRemovedCardUniqueIDs();
}

/**
 * Flip a zone mzID between player perspectives.
 * e.g. "myField-2" becomes "theirField-2" and vice versa.
 */
function FlipZonePerspective($mzID) {
    if(strpos($mzID, "my") === 0) {
        return "their" . substr($mzID, 2);
    } else if(strpos($mzID, "their") === 0) {
        return "my" . substr($mzID, 5);
    }
    return $mzID; // global zones like EffectStack don't flip
}

/**
 * Returns true if $player's champion is the current combat target.
 * CombatTarget is stored from the attacker's perspective ("theirField-N"),
 * so we resolve it using the raw field array to be perspective-safe.
 * @param int $player The player to check (should be the defending/non-attacking player).
 */
function IsChampionBeingAttacked($player) {
    $combatTarget = DecisionQueueController::GetVariable("CombatTarget");
    if($combatTarget === null || $combatTarget === "" || $combatTarget === "-") return false;
    $attackerPlayer = intval(DecisionQueueController::GetVariable("CombatAttackerPlayer") ?? 0);
    if($attackerPlayer === 0 || $attackerPlayer === $player) return false;
    // CombatTarget was stored from the attacker's perspective.
    // "theirField" from the attacker = the defending player's field.
    $parts = explode("-", $combatTarget);
    if(count($parts) < 2 || $parts[0] !== "theirField") return false;
    $fieldIdx = intval($parts[1]);
    $field = GetField($player);
    if(!isset($field[$fieldIdx]) || $field[$fieldIdx]->removed) return false;
    return PropertyContains(EffectiveCardType($field[$fieldIdx]), "CHAMPION");
}

/**
 * Check whether a field object currently has Ambush.
 * Ambush (Comprehensive Rules): "This unit may retaliate against attackers while it isn't
 * defending." It lets an awake unit retaliate against an attack made on another unit its
 * controller controls (i.e. it need not be the actual defender itself).
 * Sources:
 *   - Static keyword from generated dictionary (HasKeyword_Ambush) -- covers every printed
 *     "Ambush" card generically, including the cards this check used to hardcode by CardID
 *     (Sinister Mindreaver, Guan Yu Prime Exemplar, Cloaked Executioner, Lurching Rogue,
 *     Aquaveil Ambusher) and Shade Striker, which the whitelist never covered because "Ambush"
 *     was missing from Data/ProcessKeywordsGA.php's recognized keyword list (a parser gap, not
 *     a card-specific issue -- confirmed all six cards' printed Ambush is now picked up after
 *     adding it there and regenerating GeneratedKeywordCode.php).
 *   - TurnEffect "AMBUSH" (temporary grant, e.g. Mortal Ambition's Ally/Human/Horse buff)
 *   - Gloamspire Mantle (fooz13xfpk): while on the field, Umbra element Phantasia allies have Ambush
 *   - Changban, Heroic Impasse (kmuuqzfvg8): while on the field, allies with buff counters have Ambush
 *
 * @param object $fieldObj The candidate retaliator.
 * @param array $ownField The candidate's own field (to look for Gloamspire Mantle / Changban).
 * @return bool
 */
function HasAmbush($fieldObj, array $ownField): bool {
    if(HasNoAbilities($fieldObj)) return false;
    if(HasKeyword_Ambush($fieldObj)) return true;
    if(in_array("AMBUSH", $fieldObj->TurnEffects ?? [])) return true;
    // Mary Ann, Maladroit Maid (mt5zs1w6c0): has ambush while one of your omens has ambush
    if(MaryAnnOmensHaveKeyword($fieldObj, "Ambush")) return true;
    // Gloamspire Mantle (fooz13xfpk): Umbra element Phantasia allies have Ambush
    if(PropertyContains(EffectiveCardType($fieldObj), "PHANTASIA")
        && EffectiveCardElement($fieldObj) === "UMBRA") {
        foreach($ownField as $mantleObj) {
            if($mantleObj !== null && !$mantleObj->removed && $mantleObj->CardID === "fooz13xfpk" && !HasNoAbilities($mantleObj)) {
                return true;
            }
        }
    }
    // Changban, Heroic Impasse (kmuuqzfvg8): allies with buff counters have Ambush
    if(PropertyContains(EffectiveCardType($fieldObj), "ALLY") && GetCounterCount($fieldObj, "buff") > 0) {
        foreach($ownField as $chObj) {
            if($chObj !== null && !$chObj->removed && $chObj->CardID === "kmuuqzfvg8" && !HasNoAbilities($chObj)) {
                return true;
            }
        }
    }
    return false;
}

/**
 * Returns an array of mzID strings (from the defender's perspective: "myField-X")
 * for all units eligible to retaliate in the current single-target combat.
 *
 * Returns null if retaliation is categorically blocked for this attack.
 * Returns an empty array if no unit qualifies.
 *
 * Perspective-safe: uses GetField() and GetIntent() with explicit player indices
 * instead of relying on the global $playerID for zone resolution.
 *
 * @param int $attackerPlayer
 * @param string|null $candidateTarget Optional target preview; does not change combat state.
 * @return array|null
 */
function GetRetaliatorOptions(int $attackerPlayer, ?string $candidateTarget = null): ?array {
    $defenderPlayer = ($attackerPlayer == 1) ? 2 : 1;
    $attackerMZ = DecisionQueueController::GetVariable("CombatAttacker"); // attacker perspective: myField-X
    $targetMZ   = $candidateTarget ?? DecisionQueueController::GetVariable("CombatTarget"); // attacker perspective: theirField-X
    if($attackerMZ === null || $targetMZ === null) return null;

    $attackerIdx = intval(explode("-", $attackerMZ, 2)[1] ?? 0);
    // CombatTarget is "theirField-X" from attacker perspective → defender's field at index X
    $targetIdx   = intval(explode("-", $targetMZ, 2)[1] ?? 0);

    $attackerField = GetField($attackerPlayer);
    $defenderField = GetField($defenderPlayer);

    $targetObj   = $defenderField[$targetIdx] ?? null;
    $attackerObj = $attackerField[$attackerIdx] ?? null;

    if($targetObj === null || $targetObj->removed) return null;

    if($attackerObj !== null && GADTRObjectProperty($attackerObj,"noRetaliation") > 0) return null;

    // Siegeables can't retaliate
    if(IsSiegeable($targetObj)) return null;

    // Intent zone — absolute access, no $playerID dependency
    $attackerIntentZone = GetIntent($attackerPlayer);

    // Check if any intent card has NO_RETALIATE (e.g. Seeking Shot [Class Bonus])
    foreach($attackerIntentZone as $iObj) {
        if($iObj === null || $iObj->removed) continue;
        if(in_array("NO_RETALIATE", $iObj->TurnEffects ?? [])) return null;
    }

    // Xiao Qiao, Cinderkeeper (3hgldrogit): [Class Bonus] attacks can't be retaliated
    if($attackerObj !== null && $attackerObj->CardID === "3hgldrogit" && !HasNoAbilities($attackerObj)
        && IsClassBonusActive($attackerPlayer, ["ASSASSIN", "TAMER"])) {
        return null;
    }

    // Sun Jian, Wolvesbane (b23a85z88j): attacks can't be retaliated while attacking a Beast unit
    if($attackerObj !== null && $attackerObj->CardID === "b23a85z88j" && !HasNoAbilities($attackerObj)) {
        if(PropertyContains(CardSubtypes($targetObj->CardID), "BEAST")) return null;
    }

    // Blazing Bowman (qry41lw9n0, KmM2o1ozGr): attacks can't be retaliated
    if($attackerObj !== null && ($attackerObj->CardID === "qry41lw9n0" || $attackerObj->CardID === "KmM2o1ozGr")
        && !HasNoAbilities($attackerObj)) {
        return null;
    }

    // Carnwennan, Shrouded Edge (Au8eN2Jtuu): [CB] attacks using this weapon can't be retaliated.
    // GetCombatWeapon() stores the mzID from the attacker's perspective ("myField-X"),
    // so we resolve it via GetField($attackerPlayer) to stay perspective-safe.
    $combatWeaponMZ = GetCombatWeapon();
    if($combatWeaponMZ !== null) {
        $weaponIdx = intval(explode("-", $combatWeaponMZ, 2)[1] ?? 0);
        $weaponObj = $attackerField[$weaponIdx] ?? null;
        if($weaponObj !== null && $weaponObj->CardID === "Au8eN2Jtuu" && !HasNoAbilities($weaponObj)
            && IsClassBonusActive($attackerPlayer, ["ASSASSIN"])) {
            return null;
        }
    }

    // Devastating Blow (At1UNRG7F0): [CB][Level 3+] can't be retaliated
    foreach($attackerIntentZone as $iObj2) {
        if($iObj2 === null || $iObj2->removed) continue;
        if($iObj2->CardID === "At1UNRG7F0"
            && IsClassBonusActive($attackerPlayer, ["GUARDIAN", "WARRIOR"])
            && PlayerLevel($attackerPlayer) >= 3) {
            return null;
        }
    }

    // mzID of the target from the defender's perspective
    $defenderMZ_fromDefender = "myField-" . $targetIdx;

    // Build the list of valid retaliators.
    $retaliatorOptions = [];

    // The actual defender can retaliate if ready and has power
    // Steadfast: "can retaliate while rested".
    if(($targetObj->Status == 2 || HasSteadfast($targetObj)) && ObjectCurrentPower($targetObj) > 0) {
        $retaliatorOptions[] = $defenderMZ_fromDefender;
    }

    foreach($defenderField as $i => $fieldObj) {
        if($fieldObj === null || $fieldObj->removed) continue;
        $mzID = "myField-" . $i; // defender's perspective
        if($mzID === $defenderMZ_fromDefender) continue; // actual defender already handled above
        if($fieldObj->Status != 2 && !HasSteadfast($fieldObj)) continue;
        if(ObjectCurrentPower($fieldObj) <= 0) continue;
        if(GetCounterCount($fieldObj, "frenzy") > 0) continue;
        // Lurking Assailant (uq2r6v374c): [Level 1+] may retaliate while not defending
        if($fieldObj->CardID === "uq2r6v374c") {
            $retaliatorOptions[] = $mzID;
            continue;
        }
        // Ambush (generic): static keyword (any printed-Ambush card, via HasKeyword_Ambush),
        // a temporary "AMBUSH" TurnEffect grant, or a conditional static grant (Gloamspire
        // Mantle, Changban). See HasAmbush() above for the full source list.
        if(HasAmbush($fieldObj, $defenderField) && !in_array($mzID, $retaliatorOptions)) {
            $retaliatorOptions[] = $mzID;
        }
    }

    // Innocuous Disposer (pd2aigr677): attacks can't be retaliated by Human allies
    if($attackerObj !== null && $attackerObj->CardID === "pd2aigr677" && !HasNoAbilities($attackerObj)) {
        $retaliatorOptions = array_values(array_filter($retaliatorOptions, function($mzID) use ($defenderField) {
            $idx = intval(explode("-", $mzID, 2)[1] ?? 0);
            $obj = $defenderField[$idx] ?? null;
            if($obj === null) return true;
            return !(PropertyContains(EffectiveCardType($obj), "ALLY") && PropertyContains(EffectiveCardSubtypes($obj), "HUMAN"));
        }));
    }

    // Vorpal Sword (PIcB5KuuMd): Specter allies can't retaliate while Vorpal Sword is on attacker's field
    $hasVorpal = false;
    foreach($attackerField as $vObj) {
        if($vObj === null || $vObj->removed) continue;
        if($vObj->CardID === "PIcB5KuuMd" && !HasNoAbilities($vObj)) {
            $hasVorpal = true;
            break;
        }
    }
    if($hasVorpal) {
        $retaliatorOptions = array_values(array_filter($retaliatorOptions, function($mzID) use ($defenderField) {
            $idx = intval(explode("-", $mzID, 2)[1] ?? 0);
            $obj = $defenderField[$idx] ?? null;
            if($obj === null) return true;
            return !(PropertyContains(EffectiveCardType($obj), "ALLY") && PropertyContains(EffectiveCardSubtypes($obj), "SPECTER"));
        }));
    }

    return $retaliatorOptions;
}

/**
 * Multistrike N ("You may assign up to N additional targets as you declare this attack"): the printed keyword on an attack card in the attacker's
 * intent (Crosswind Cuts) or a granted MULTISTRIKE_N turn effect on the attacker (Windstrike Soldier). The largest N applies.
 */
function GetAttackMultistrike($attackerMZ, $player) {
    $best = 0;
    foreach(GetIntentCards($player) as $intentMZ) {
        $intentObj = GetZoneObject($intentMZ);
        if($intentObj === null || $intentObj->removed || HasNoAbilities($intentObj)) continue;
        if(preg_match('/\*\*Multistrike (\d+)\*\*/i', strval(CardEffect($intentObj->CardID)), $m)) $best = max($best, intval($m[1]));
    }
    $attacker = GetZoneObject($attackerMZ);
    if($attacker !== null && !$attacker->removed && !HasNoAbilities($attacker)) {
        foreach($attacker->TurnEffects ?? [] as $effect) {
            if(preg_match('/^MULTISTRIKE_(\d+)$/', $effect, $m)) $best = max($best, intval($m[1]));
        }
    }
    if($attacker !== null && !HasNoAbilities($attacker)) $best=max($best,GAStaticProperty($player,'multistrike',$attacker));
    return $best;
}

/** UniqueIDs of the defenders a Multistrike attack declared (primary first), or null when this combat is not a Multistrike with extra targets. */
function GetMultistrikeDefenderUIDs() {
    $raw = DecisionQueueController::GetVariable("CombatMultistrikeUIDs");
    if($raw === null || $raw === "" || $raw === "-") return null;
    return array_values(array_filter(array_map('intval', explode(",", $raw)), fn($uid) => $uid > 0));
}

/**
 * Returns an array of mzID strings (from the defender's perspective: "myField-X")
 * for all surviving ALLY/CHAMPION units in the defender's field that are eligible
 * to retaliate after a cleave attack.
 *
 * Perspective-safe: uses GetField() with an explicit player index.
 *
 * @param int $defenderPlayer
 * @return array
 */
function GetCleaveRetaliatorMZs(int $defenderPlayer): array {
    $retaliators = [];
    foreach(GetField($defenderPlayer) as $i => $fieldObj) {
        if($fieldObj === null || $fieldObj->removed) continue;
        $multistrikeUIDs = GetMultistrikeDefenderUIDs();
        if($multistrikeUIDs !== null && !in_array(intval($fieldObj->UniqueID ?? 0), $multistrikeUIDs, true)) continue;
        if($fieldObj->Status != 2 && !HasSteadfast($fieldObj)) continue;
        $type = EffectiveCardType($fieldObj);
        if(!PropertyContains($type, "ALLY") && !PropertyContains($type, "CHAMPION")) continue;
        if(ObjectCurrentPower($fieldObj) <= 0) continue;
        $retaliators[] = "myField-" . $i; // defender's perspective
    }
    return $retaliators;
}

/**
 * Send all attack cards from intent zone to graveyard after combat resolves.
 */
function ClearIntent($player) {
    global $Renewable_Cards, $playerID;
    $intentCards = GetIntentCards($player);
    // Work backwards so index removal doesn't shift remaining cards
    for($i = count($intentCards) - 1; $i >= 0; --$i) {
        $iObj = GetZoneObject($intentCards[$i]);
        if(GATristanHold($iObj)) {
            if(!in_array('TRISTAN_CLEANED', $iObj->TurnEffects, true)) $iObj->TurnEffects[] = 'TRISTAN_CLEANED';
            continue;
        }
        $intentCard = $intentCards[$i];
        $zone = "myGraveyard";
        if($iObj !== null && in_array("CURSE_TO_LINEAGE", $iObj->TurnEffects)) {
            // Card was put into champion's lineage by OnHit — banish the physical copy
            $zone = "myBanish";
        } else if($iObj !== null && IsEphemeral($iObj)) {
            // Ephemeral attack card (activated via Ephemerate, e.g. Mordred, Fated Luminary):
            // banished instead of leaving the intent for the graveyard.
            $zone = "myBanish";
        } else if($iObj !== null && isset($Renewable_Cards[$iObj->CardID])) {
            // Renewable: goes to material deck instead of graveyard
            $zone = "myMaterial";
        }
        if($player != $playerID) {
            $intentCard = FlipZonePerspective($intentCards[$i]);
        }
        $movedObj = MZMove($player, $intentCard, $zone);
        // PREPARED (see OnCardActivated()'s GA_TagPreparedAttack follow-up in GameLogic.php) is
        // scoped to "while this is an active/declared attack" -- e.g. Find the Lost/jTBNAEedbg's
        // "As long as CARDNAME was prepared, it has unblockable," Strike from the Mist/DHn9J7gX6g's
        // "can't be intercepted." It has no meaning once the attack card leaves the intent zone, so
        // strip it here rather than let it linger indefinitely on the card in its new zone (the
        // graveyard/banish/material deck).
        if($movedObj !== null && in_array("PREPARED", $movedObj->TurnEffects ?? [], true)) {
            $movedObj->TurnEffects = array_values(array_filter(
                $movedObj->TurnEffects,
                fn($e) => $e !== "PREPARED"
            ));
        }
        // EPHEMERAL has done its job once the card is banished out of the intent; do not let it
        // linger on the banished card.
        if($movedObj !== null && in_array("EPHEMERAL", $movedObj->TurnEffects ?? [], true)) {
            $movedObj->TurnEffects = array_values(array_filter(
                $movedObj->TurnEffects,
                fn($e) => $e !== "EPHEMERAL"
            ));
        }
    }
}

// --- attack declaration (from intent) ------------------------------------------

/**
 * Declare an attack with the player's champion after an attack card enters intent.
 * Called from the DQ after an ATTACK card resolves. Finds the champion, validates,
 * exhausts it, and queues target selection + combat resolution.
 * Does NOT call ExecuteStaticMethods (we are already inside the DQ loop).
 */
function DeclareChampionAttack($player) {
    // Find the player's champion on the field
    $champions = ZoneSearch("myField", ["CHAMPION"]);
    if(empty($champions)) {
        SetFlashMessage("No champion on field to attack with.");
        ClearIntent($player);
        return false;
    }

    // Use the first champion found
    //TODO: If multiple champions, let player choose
    $championMZ = $champions[0];
    $champion = &GetZoneObject($championMZ);

    // Champion must be awake to attack
    if($champion->Status != 2 && !GARegulusIntentNoRest($player)) {
        SetFlashMessage("Champion must be awake to attack.");
        // Intent cards stay until end of turn
        return false;
    }

    // First turn restriction: only the player who took the opening turn is blocked.
    $currentTurn = GetTurnNumber();
    $firstPlayer = GetFirstPlayer();
    if($currentTurn == 1 && $player == $firstPlayer && !GADTRIsExtraTurn()) {
        SetFlashMessage("Cannot attack on the first turn.");
        return false;
    }

    // Peaceful Reunion: attacks are blocked for both players until beginning of caster's next turn.
    // Effect is stored only on the caster; check both sides here.
    $prOpponent = ($player == 1) ? 2 : 1;
    if(GlobalEffectCount($player, "wr42i6eifn") > 0 || GlobalEffectCount($prOpponent, "wr42i6eifn") > 0) {
        SetFlashMessage("Attacks are prevented until the beginning of your next turn.");
        return false;
    }

    $hasCleave = AttackerHasCleave($championMZ, $player);
    $availableWeapons = GetAttackWeaponChoices($player, $champion);
    $requiresWeaponForPower = !AttackHasPositivePowerWithoutWeapon($champion, $player);

    if($requiresWeaponForPower && empty($availableWeapons)) {
        SetFlashMessage("Cannot attack with a unit that has 0 or less power.");
        return false;
    }

    $includeNoWeapon = !$requiresWeaponForPower;

    // Check valid targets across the legal weapon choices for this attack.
    if(!AttackHasAnyTargetOption($player, $championMZ, $availableWeapons, $includeNoWeapon)) {
        SetFlashMessage("No valid attack targets.");
        return false;
    }

    // Attack cards already create an undo point on activation; avoid duplicate snapshot.
    if(empty(GetIntentCards($player))) {
        // Create an undo point once declaration is validated, right before state changes.
        SaveUndoVersion($player, "Declare Attack");
    }

    // Rest the champion as cost (Grand Archive: "rest" = exhaust)
    if(!GARegulusIntentNoRest($player, true)) RestCard($player, $championMZ);

    // Store attacker context before resolving the attacker's UniqueID.
    DecisionQueueController::StoreVariable("CombatAttackerPlayer", strval($player));
    StoreCombatAttackerState($championMZ, $player);
    UpdateCombatLorraineBlademasterFlag($player, $championMZ);

    // Step 2.b -- Weapon selection: if the attacker is a champion, offer weapon choice
    if(!empty($availableWeapons)) {
        $weaponList = implode("&", $availableWeapons);
        $weaponDecisionType = $requiresWeaponForPower ? "MZCHOOSE" : "MZMAYCHOOSE";
        DecisionQueueController::AddDecision($player, $weaponDecisionType, $weaponList, 95, "Choose_weapon?");
        DecisionQueueController::AddDecision($player, "CUSTOM", "WeaponSelected", 95);
    } else {
        DecisionQueueController::StoreVariable("CombatWeapon", "-");
    }

    // Preserve the original immediate cleave path when there is no weapon-choice ambiguity.
    if($hasCleave && empty($availableWeapons)) {
        DecisionQueueController::AddDecision($player, "CUSTOM", "CleaveAttack|" . $championMZ, 100);
    } else {
        ChooseAttackTarget($player, $championMZ, $availableWeapons, $includeNoWeapon);
    }

    return true;
}

$customDQHandlers["DeclareChampionAttack"] = function($player, $parts, $lastDecision) {
    DeclareChampionAttack($player);
};

// Command Chessman: player chooses a Chessman ally to perform the attack
$customDQHandlers["CommandChessmanChooseAttacker"] = function($player, $parts, $lastDecision) {
    $chessmanAllies = ZoneSearch("myField", ["ALLY"], cardSubtypes: ["CHESSMAN"]);
    // Filter to awake Chessman allies only
    $awakeChessman = [];
    foreach($chessmanAllies as $mz) {
        $obj = GetZoneObject($mz);
        if($obj !== null && !$obj->removed && $obj->Status == 2) {
            $awakeChessman[] = $mz;
        }
    }
    if(empty($awakeChessman)) {
        SetFlashMessage("No awake Chessman ally to perform the attack.");
        ClearIntent($player);
        return;
    }
    $allyStr = implode("&", $awakeChessman);
    DecisionQueueController::AddDecision($player, "MZCHOOSE", $allyStr, 100, "Choose_Chessman_ally_to_attack");
    DecisionQueueController::AddDecision($player, "CUSTOM", "CommandChessmanAttack", 100);
};

// Command Chessman: perform the attack with the chosen ally
$customDQHandlers["CommandChessmanAttack"] = function($player, $parts, $lastDecision) {
    if($lastDecision === "-" || $lastDecision === "" || $lastDecision === "PASS") return;
    BeginCombatPhase($lastDecision);
};

// Command Automaton: player chooses an Automaton ally to perform the attack
$customDQHandlers["CommandAutomatonChooseAttacker"] = function($player, $parts, $lastDecision) {
    $automatonAllies = ZoneSearch("myField", ["ALLY"], cardSubtypes: ["AUTOMATON"]);
    $awakeAutomaton = [];
    foreach($automatonAllies as $mz) {
        $obj = GetZoneObject($mz);
        if($obj !== null && !$obj->removed && $obj->Status == 2) {
            $awakeAutomaton[] = $mz;
        }
    }
    if(empty($awakeAutomaton)) {
        SetFlashMessage("No awake Automaton ally to perform the attack.");
        ClearIntent($player);
        return;
    }
    $allyStr = implode("&", $awakeAutomaton);
    DecisionQueueController::AddDecision($player, "MZCHOOSE", $allyStr, 100, "Choose_Automaton_ally_to_attack");
    DecisionQueueController::AddDecision($player, "CUSTOM", "CommandAutomatonAttack", 100);
};

// Command Automaton: perform the attack with the chosen ally
$customDQHandlers["CommandAutomatonAttack"] = function($player, $parts, $lastDecision) {
    if($lastDecision === "-" || $lastDecision === "" || $lastDecision === "PASS") return;
    BeginCombatPhase($lastDecision);
};

// --- attack declaration (from field click) -------------------------------------

/**
 * Entry point: player clicked an ally/champion on their field to declare an attack.
 *
 * Steps (per rules):
 *   2.a  Select attacker -- must be awake (Status == 2) or granted permission by an effect.
 *   2.a' Rest the attacker as a cost.
 *   2.b  Choose additional weapons to add to the attack (champion only).
 *   2.c  Choose attack target (respecting Intercept / Cleave).
 *   2.d  Pay any calculated / additional costs.
 *   2.e  Reconcile restrictions (Taunt, etc.).
 *        If at any point the attack becomes illegal, reverse all steps.
 */
/**
 * Fervent Lancer: "As long as there's a card banished by this ally, it must attack a champion each turn if able."
 * True when the turn player controls an awake Lancer holding a banished card that still has a champion to attack
 * (it is a power-positive attacker, and it is not the first player's first turn).
 */
function FerventLancerMustAttack($player) {
    global $playerID;
    if(GetTurnNumber() == 1 && $player == GetFirstPlayer() && !GADTRIsExtraTurn()) return false;
    $field = GetField($player);
    for($fi = 0; $fi < count($field); ++$fi) {
        $obj = $field[$fi];
        if($obj->removed || $obj->CardID !== "aws20fsihd" || HasNoAbilities($obj) || $obj->Status != 2) continue;
        if(!is_array($obj->Counters) || empty($obj->Counters['banished_card'])) continue;
        if(ObjectCurrentPower($obj) <= 0) continue;
        if(function_exists("TotalWhiteoutSuppressesActivatedAbilities") && TotalWhiteoutSuppressesActivatedAbilities($obj)) continue;
        $mz = (($player == $playerID) ? "myField-" : "theirField-") . $fi;
        foreach(GetValidAttackTargets($mz) as $targetMZ) {
            $targetObj = GetZoneObject($targetMZ);
            if($targetObj !== null && PropertyContains(EffectiveCardType($targetObj), "CHAMPION")) return true;
        }
    }
    return false;
}

function BeginCombatPhase($actionCard, $fromEffect = false) {
    $turnPlayer = GetTurnPlayer();
    $obj = &GetZoneObject($actionCard);
    if($fromEffect && $obj !== null) $turnPlayer = intval($obj->Controller);
    if(GALinkedProperty($obj, "cannotUseInAttack") > 0) return false;
    if(function_exists("TotalWhiteoutSuppressesActivatedAbilities") && TotalWhiteoutSuppressesActivatedAbilities($obj)) {
        SetFlashMessage("Total Whiteout prevents that rested object from being used for an attack.");
        return false;
    }
    $cardType = EffectiveCardType($obj);
    $countsAsAllyAttacker = PropertyContains($cardType, "ALLY")
        || ($obj->CardID === "YKrCbNs3rh" && !HasNoAbilities($obj));

    // Attacks are slow-speed only: cannot declare while anything is pending on EffectStack.
    if(!$fromEffect && function_exists("GetLiveEffectStackEntries") && !empty(GetLiveEffectStackEntries())) {
        SetFlashMessage("Cannot attack while an effect is pending on the stack.");
        return false;
    }

    // Only allies and champions can declare attacks as the attacking unit.
    // Exception: Spirit Blade: Ensoul (CQ1bxUyi0Q) allows Sword weapons to attack as allies.
    $ensoulSwordAttacking = GASwordMayAttackAsAlly($obj);
    $countsAsAllyAttacker = $countsAsAllyAttacker || $ensoulSwordAttacking;
    if(!$ensoulSwordAttacking
       && !$countsAsAllyAttacker && !PropertyContains($cardType, "CHAMPION")) {
        SetFlashMessage("Only allies and champions can declare attacks.");
        return false;
    }

    $prideAmount = PrideAmount($obj);
    if($prideAmount > 0 && PlayerLevel($turnPlayer) < $prideAmount) {
        SetFlashMessage("Must be level " . $prideAmount . " or higher to attack with Pride.");
        return false;
    }

    // Step 2.a -- The object must be able to attack (must be awake, Status == 2)
    if($obj->Status != 2) {
        SetFlashMessage("This unit must be awake to attack.");
        return false;
    }

    // Validate power > 0.
    // Command / attack-card attacks can still be legal if the loaded intent adds enough POWER,
    // and 0-power champions can still attack if they have an available weapon.
    if(ObjectCurrentPower($obj) <= 0) {
        $hasIntentPower = AttackHasPositivePowerWithoutWeapon($obj, $turnPlayer);
        $hasWeaponAttack = !empty(GetAttackWeaponChoices($turnPlayer, $obj));
        if(!$hasIntentPower && !$hasWeaponAttack) {
            SetFlashMessage("Cannot attack with a unit that has 0 or less power.");
            return false;
        }
    }

    // Rule 1.h -- Only the player who took the opening turn can't attack on turn 1.
    $currentTurn = GetTurnNumber();
    $firstPlayer = GetFirstPlayer();
    if($currentTurn == 1 && $turnPlayer == $firstPlayer && !GADTRIsExtraTurn()) {
        SetFlashMessage("Cannot attack on the first turn.");
        return false;
    }

    // Bring Down the Mighty (ybds1rkgnp): target ally can't attack until beginning of caster's next turn
    if(in_array("CANT_ATTACK_NEXT_TURN", $obj->TurnEffects)) {
        SetFlashMessage("This unit can't attack (Bring Down the Mighty).");
        return false;
    }
    if($countsAsAllyAttacker && GetCounterCount($obj, "frenzy") > 0) {
        SetFlashMessage("This ally can't attack while it has a frenzy counter.");
        return false;
    }
    // Training Dummy (EeFXEYMmF3): can't attack.
    if($obj->CardID === "EeFXEYMmF3" || $obj->CardID === "Zxab4Vi0wx") {
        SetFlashMessage("This unit can't attack.");
        return false;
    }

    // Peaceful Reunion: attacks are blocked for both players until beginning of caster's next turn.
    // Effect is stored only on the caster; check both sides here.
    $prOpp = ($turnPlayer == 1) ? 2 : 1;
    if(GlobalEffectCount($turnPlayer, "wr42i6eifn") > 0 || GlobalEffectCount($prOpp, "wr42i6eifn") > 0) {
        SetFlashMessage("Attacks are prevented until the beginning of your next turn.");
        return false;
    }

    // Plea for Peace (ir99sx6q3p): players must pay (1) for each attack declaration.
    // Effect is stored on the caster; check both sides.
    $pleaActive = (GlobalEffectCount($turnPlayer, "ir99sx6q3p") > 0 || GlobalEffectCount($prOpp, "ir99sx6q3p") > 0);
    if($pleaActive) {
        $hand = GetZone("myHand");
        if(count($hand) < 1) {
            SetFlashMessage("Must pay (1) to attack (Plea for Peace). Not enough cards in hand.");
            return false;
        }
    }

    // Crowd's Favor (gpmJdGYqoC): pay (1) for each attack declaration.
    // Only attacks that target an object the status holder controls pay: in a two-player game that is the attacker's opponent holding the status
    // (the holder's own attacks are free).
    $crowdFavorActive = GlobalEffectCount($prOpp, "gpmJdGYqoC") > 0;
    if($crowdFavorActive) {
        $hand = GetZone("myHand");
        if(count($hand) < 1) {
            SetFlashMessage("Must pay (1) to attack (Crowd's Favor). Not enough cards in hand.");
            return false;
        }
    }

    // Suited Trickery (uxhmucm8si): champions must pay (2) for each attack declaration.
    $suitedTrickeryActive = (GlobalEffectCount($turnPlayer, "uxhmucm8si") > 0 || GlobalEffectCount($prOpp, "uxhmucm8si") > 0);
    if($suitedTrickeryActive && PropertyContains($cardType, "CHAMPION")) {
        $hand = GetZone("myHand");
        if(count($hand) < 2) {
            SetFlashMessage("Must pay (2) to attack with a champion (Suited Trickery). Not enough cards in hand.");
            return false;
        }
    }

    // Eminent Lethargy (GGRtLQgaYU): players must pay (2) for each attack declaration.
    $lethActive = (GlobalEffectCount($turnPlayer, "GGRtLQgaYU") > 0 || GlobalEffectCount($prOpp, "GGRtLQgaYU") > 0);
    if($lethActive) {
        $hand = GetZone("myHand");
        if(count($hand) < 2) {
            SetFlashMessage("Must pay (2) to attack (Eminent Lethargy). Not enough cards in hand.");
            return false;
        }
    }

    // Oppressive Presence (j9hjjvkyyr): allies can't attack unless they pay (X), where X is the
    // highest POWER among fire allies the caster controlled when the effect resolved.
    $oppressivePresenceTax = 0;
    if($countsAsAllyAttacker) {
        $oppressivePresenceTax = GetOppressivePresenceAttackTax($turnPlayer);
        if($oppressivePresenceTax > 0) {
            $hand = GetZone("myHand");
            if(count($hand) < $oppressivePresenceTax) {
                SetFlashMessage("Must pay (" . $oppressivePresenceTax . ") to attack with allies (Oppressive Presence). Not enough cards in hand.");
                return false;
            }
        }
    }

    $yudiAttackTax = 0;
    if(EffectiveCardElement($obj) !== "TERA") {
        $yudiAttackTax = GetYudiAttackTax();
        if($yudiAttackTax > 0) {
            $hand = GetZone("myHand");
            if(count($hand) < $yudiAttackTax) {
                SetFlashMessage("Must pay (" . $yudiAttackTax . ") to attack with a non-tera unit (Yudi, Gossamer Jade).");
                return false;
            }
        }
    }

    $tariffRingTax = 2 * (GlobalEffectCount($turnPlayer, "xnrw8qq1uw") + GlobalEffectCount($prOpp, "xnrw8qq1uw"));
    if($tariffRingTax > 0) {
        $hand = GetZone("myHand");
        if(count($hand) < $tariffRingTax) {
            SetFlashMessage("Must pay (" . $tariffRingTax . ") to declare an attack (Tariff Ring). Not enough cards in hand.");
            return false;
        }
    }

    // Ducal Seal (qFwqqT0XWo): players must pay (3) for each attack declaration.
    $ducalActive = (GlobalEffectCount($turnPlayer, "DUCAL_SEAL_ATTACK_TAX") > 0 || GlobalEffectCount($prOpp, "DUCAL_SEAL_ATTACK_TAX") > 0);
    if($ducalActive) {
        $hand = GetZone("myHand");
        $neededTotal = 3 + ($pleaActive ? 1 : 0) + ($crowdFavorActive ? 1 : 0) + ($lethActive ? 2 : 0);
        if(count($hand) < $neededTotal) {
            SetFlashMessage("Must pay (3) to attack (Ducal Seal). Not enough cards in hand.");
            return false;
        }
    }

    // Chibi, Battle of Red Cliffs (881gacexpv): players can't declare attacks with allies
    // unless they pay (1) for each attack declaration. Check both players' fields.
    $chibiActive = false;
    if($countsAsAllyAttacker) {
        // Art of War (fjne9ri261): allies that entered this turn can't declare attacks
        if(in_array("ENTERED_THIS_TURN", $obj->TurnEffects)) {
            foreach(array_merge(GetField(1), GetField(2)) as $awObj) {
                if(!$awObj->removed && $awObj->CardID === "fjne9ri261" && !HasNoAbilities($awObj)) {
                    SetFlashMessage("Allies that entered this turn can't declare attacks (Art of War).");
                    return false;
                }
            }
        }
        foreach(array_merge(GetField(1), GetField(2)) as $cObj) {
            if(!$cObj->removed && $cObj->CardID === "881gacexpv" && !HasNoAbilities($cObj)) {
                $chibiActive = true;
                break;
            }
        }
        if($chibiActive) {
            $hand = GetZone("myHand");
            if(count($hand) < 1) {
                SetFlashMessage("Must pay (1) to attack with allies (Chibi, Battle of Red Cliffs). Not enough cards in hand.");
                return false;
            }
        }
    }

    // Torch Marshal (izgiu216l2): additional cost (2) to declare attack with this ally
    $torchMarshalCost = 0;
    if($obj->CardID === "izgiu216l2" && !HasNoAbilities($obj)) {
        $torchMarshalCost = 2;
        $neededHand = $torchMarshalCost + ($chibiActive ? 1 : 0);
        $hand = GetZone("myHand");
        if(count($hand) < $neededHand) {
            SetFlashMessage("Must pay (2) to attack with Torch Marshal. Not enough cards in hand.");
            return false;
        }
    }

    $availableWeapons = GetAttackWeaponChoices($turnPlayer, $obj);
    $includeNoWeapon = !PropertyContains($cardType, "CHAMPION") || AttackHasPositivePowerWithoutWeapon($obj, $turnPlayer);

    // Step 2.c (pre-check) -- Must have at least one valid target across legal weapon choices.
    if(!AttackHasAnyTargetOption($turnPlayer, $actionCard, $availableWeapons, $includeNoWeapon)) {
        SetFlashMessage("No valid attack targets.");
        return false;
    }

    // Attack cards already create an undo point on activation; avoid duplicate snapshot.
    if(empty(GetIntentCards($turnPlayer))) {
        // Create an undo point once declaration is validated, right before state changes.
        SaveUndoVersion($turnPlayer, "Declare Attack");
    }

    // Step 2.a' -- Rest the attacker as a cost to attack
    RestCard($turnPlayer, $actionCard);

    // Plea for Peace (ir99sx6q3p): pay (1) reserve for each attack declaration
    if($pleaActive) {
        DecisionQueueController::AddDecision($turnPlayer, "CUSTOM", "ReserveCard", 100);
    }

    // Crowd's Favor (gpmJdGYqoC): pay (1) reserve for each attack declaration
    if($crowdFavorActive) {
        DecisionQueueController::AddDecision($turnPlayer, "CUSTOM", "ReserveCard", 100);
    }

    // Suited Trickery (uxhmucm8si): pay (2) reserve for champion attack declaration
    if($suitedTrickeryActive && PropertyContains($cardType, "CHAMPION")) {
        DecisionQueueController::AddDecision($turnPlayer, "CUSTOM", "ReserveCard", 100);
        DecisionQueueController::AddDecision($turnPlayer, "CUSTOM", "ReserveCard", 100);
    }

    // Chibi, Battle of Red Cliffs (881gacexpv): pay (1) reserve for ally attack declaration
    if($chibiActive) {
        DecisionQueueController::AddDecision($turnPlayer, "CUSTOM", "ReserveCard", 100);
    }

    // Oppressive Presence (j9hjjvkyyr): pay (X) reserve for ally attack declaration
    for($op = 0; $op < $oppressivePresenceTax; ++$op) {
        DecisionQueueController::AddDecision($turnPlayer, "CUSTOM", "ReserveCard", 100);
    }

    for($yt = 0; $yt < $yudiAttackTax; ++$yt) {
        DecisionQueueController::AddDecision($turnPlayer, "CUSTOM", "ReserveCard", 100);
    }

    for($tr = 0; $tr < $tariffRingTax; ++$tr) {
        DecisionQueueController::AddDecision($turnPlayer, "CUSTOM", "ReserveCard", 100);
    }

    // Eminent Lethargy (GGRtLQgaYU): pay (2) reserve for each attack declaration
    if($lethActive) {
        DecisionQueueController::AddDecision($turnPlayer, "CUSTOM", "ReserveCard", 100);
        DecisionQueueController::AddDecision($turnPlayer, "CUSTOM", "ReserveCard", 100);
    }

    // Ducal Seal (qFwqqT0XWo): pay (3) reserve for each attack declaration
    if($ducalActive) {
        for($ds = 0; $ds < 3; ++$ds) {
            DecisionQueueController::AddDecision($turnPlayer, "CUSTOM", "ReserveCard", 100);
        }
    }

    // Torch Marshal (izgiu216l2): additional cost to declare attack — pay (2)
    if($obj->CardID === "izgiu216l2" && !HasNoAbilities($obj)) {
        DecisionQueueController::AddDecision($turnPlayer, "CUSTOM", "ReserveCard", 100);
        DecisionQueueController::AddDecision($turnPlayer, "CUSTOM", "ReserveCard", 100);
    }

    // Store attacker context before resolving the attacker's UniqueID.
    DecisionQueueController::StoreVariable("CombatAttackerPlayer", strval($turnPlayer));
    StoreCombatAttackerState($actionCard, $turnPlayer);
    UpdateCombatLorraineBlademasterFlag($turnPlayer, $actionCard);

    // Step 2.b -- Weapon selection
    if(PropertyContains($cardType, "CHAMPION")) {
        if(!empty($availableWeapons)) {
            $weaponList = implode("&", $availableWeapons);
            $weaponDecisionType = AttackHasPositivePowerWithoutWeapon($obj, $turnPlayer) ? "MZMAYCHOOSE" : "MZCHOOSE";
            DecisionQueueController::AddDecision($turnPlayer, $weaponDecisionType, $weaponList, 95, "Choose_weapon?");
            DecisionQueueController::AddDecision($turnPlayer, "CUSTOM", "WeaponSelected", 95);
        } else {
            DecisionQueueController::StoreVariable("CombatWeapon", "-");
        }
    } else {
        if(!empty($availableWeapons)) {
            $weaponList = implode("&", $availableWeapons);
            DecisionQueueController::AddDecision($turnPlayer, "MZMAYCHOOSE", $weaponList, 95, "Attack_with_weapon?");
            DecisionQueueController::AddDecision($turnPlayer, "CUSTOM", "WeaponSelected", 95);
        } else {
            DecisionQueueController::StoreVariable("CombatWeapon", "-");
        }
    }

    // Step 2.c -- Choose attack target
    $hasCleave = AttackerHasCleave($actionCard, $turnPlayer);
    if($hasCleave && empty($availableWeapons)) {
        // Cleave: all opposing units become defenders automatically
        DecisionQueueController::AddDecision($turnPlayer, "CUSTOM", "CleaveAttack|" . $actionCard, 100);
    } else {
        ChooseAttackTarget($turnPlayer, $actionCard, $availableWeapons, $includeNoWeapon);
    }

    // Execute the decision queue
    $dqController = new DecisionQueueController();
    $dqController->ExecuteStaticMethods($turnPlayer, "-");

    return true;
}

/**
 * Queue interactive target selection for the attack.
 */
function ChooseAttackTarget($player, $attackerMZ, $weaponChoices = null, $includeNoWeapon = true) {
    $validTargets = is_array($weaponChoices)
        ? GetAttackTargetOptionsAcrossWeaponChoices($player, $attackerMZ, $weaponChoices, $includeNoWeapon)
        : GetValidAttackTargets($attackerMZ);
    if(empty($validTargets)) return;
    $targetList = implode("&", $validTargets);

    // Tweedledum, Rattled Dancer (UmZpK4rt2M): opponent chooses the attack target
    $atkObj = GetZoneObject($attackerMZ);
    if($atkObj !== null && $atkObj->CardID === "UmZpK4rt2M" && !HasNoAbilities($atkObj)) {
        $opponent = ($player == 1) ? 2 : 1;
        // Flip targets to opponent perspective so MZCHOOSE highlights the right cards
        $flipped = [];
        foreach($validTargets as $t) $flipped[] = FlipZonePerspective($t);
        $flippedList = implode("&", $flipped);
        DecisionQueueController::AddDecision($opponent, "MZCHOOSE", $flippedList, 100, "Tweedledum:_choose_attack_target");
        DecisionQueueController::AddDecision($opponent, "CUSTOM", "TweedledumTargetChosen|" . $attackerMZ . "|" . $player, 100);
        return;
    }

    DecisionQueueController::AddDecision($player, "MZCHOOSE", $targetList, 100, "Choose_attack_target");
    DecisionQueueController::AddDecision($player, "CUSTOM", "AttackTargetChosen|" . $attackerMZ, 100);
}

// --- On Attack trigger dispatch -------------------------------------------------

/**
 * Dispatch On Attack abilities for a unit that just declared an attack.
 * Called via the generated OnAttack() macro wrapper.
 */
function OnAttackTrigger($player, $mzID) {
    global $onAttackAbilities;
    // See GetProtectedRemovedCardUniqueIDs()/ProtectRemovedCardUniqueID() above: protects the
    // attacker, weapon, and each intent card this dispatch is about to inspect from being purged
    // before the on-attack closures below get a chance to queue and later resolve against them --
    // any one of them may have just been destroyed by an unrelated earlier event this same combat
    // step. Cleared once queueing (not resolution) is done.
    ProtectRemovedCardUniqueID(GetFieldObjectUniqueID($mzID, $player));
    $weaponMZForProtection = GetCombatWeapon();
    if ($weaponMZForProtection !== null) {
        ProtectRemovedCardUniqueID(GetFieldObjectUniqueID($weaponMZForProtection, $player));
    }
    foreach (GetIntentCards($player) as $iMZForProtection) {
        ProtectRemovedCardUniqueID(GetFieldObjectUniqueID($iMZForProtection, $player));
    }
    // Dispatch OnAttack for the attacker itself (ally or champion attacking directly)
    // Note: the closures below are queued with the OUTER $mzID (the attacker's own reference) for
    // every branch, including the intent-card and weapon ones -- this function never re-points the
    // ambient "mzID" DQ var per branch the way OnHitTrigger/OnKillTrigger do, so that's what those
    // closures have always seen as "mzID" when they fired synchronously. Matching it exactly here
    // (rather than passing each branch's own $iMZ/$weaponMZ) keeps this a pure deferral with no
    // observable behavior change. (The attacker/intent/weapon branches below pass their own real
    // location as QueueAttackTriggeredAbility's separate $sourceMZ instead, so a stack-order choice
    // -- see BeginTriggeredAbilityBatch() -- can still tell the three apart.)
    BeginTriggeredAbilityBatch();
    $obj = GetZoneObject($mzID);
    if($obj !== null && !HasNoAbilities($obj) && isset($onAttackAbilities[$obj->CardID . ":0"])) {
        QueueAttackTriggeredAbility($player, $obj->CardID, $mzID, $mzID);
        // Seiryuu's Command (v9d2242357): DOUBLE_ON_ATTACK — fire on-attack abilities a second time
        if(in_array("DOUBLE_ON_ATTACK", $obj->TurnEffects ?? [])) {
            QueueAttackTriggeredAbility($player, $obj->CardID, $mzID, $mzID);
        }
    }
    GAProgramAttackEvents($obj);
    // Also dispatch OnAttack for any attack cards currently in the player's intent zone
    $intentCards = GetIntentCards($player);
    foreach($intentCards as $iMZ) {
        $iObj = GetZoneObject($iMZ);
        if($iObj === null) continue;
        if(in_array('TRISTAN_CLEANED', $iObj->TurnEffects ?? [], true)) continue;
        if(isset($onAttackAbilities[$iObj->CardID . ":0"])) {
            QueueAttackTriggeredAbility($player, $iObj->CardID, $mzID, $iMZ);
        }
    }
    // Weapon OnAttack: if a weapon was selected for this attack, fire its OnAttack.
    if($obj !== null) {
        $weaponMZ = GetCombatWeapon();
        if($weaponMZ !== null) {
            $weaponObj = GetZoneObject($weaponMZ);
            if($weaponObj !== null && !HasNoAbilities($weaponObj) && isset($onAttackAbilities[$weaponObj->CardID . ":0"])) {
                QueueAttackTriggeredAbility($player, $weaponObj->CardID, $mzID, $weaponMZ);
            }
        }
    }
    EndTriggeredAbilityBatch();
    // The reads above are done -- clear protection now, not at the end of this function. What's
    // below can itself trigger nested resolution (Draw(), other queued abilities auto-firing via
    // QueueTriggeredAbility()'s own ExecuteStaticMethods call), and a real CleanupRemovedCards()
    // pass during any of that would otherwise still see (and skip) an object that no longer needs
    // protecting, silently leaving it uncompacted with nothing left to purge it until much later.
    ClearProtectedRemovedCardUniqueIDs();
    // Generated "Whenever ... attacks" listeners (Inflamed Bladehand, Brooch X Ultra, AquaTech Shell). Nothing dispatched the
    // OnAttack macro listeners before, so those three abilities never ran.
    DispatchMacroListeners("OnAttack", $player, ["mzID" => $mzID], ["Field", "GlobalEffects"]);
    // Majestic Spirit's Crest (Tx6iJQNSA6): TurnEffect on champion — when champion attacks, draw 1
    if($obj !== null && PropertyContains(EffectiveCardType($obj), "CHAMPION")) {
        if(in_array("Tx6iJQNSA6", $obj->TurnEffects)) {
            Draw($player, 1);
        }
    }

    // Fractured Crown (suo6gb0op3): linked champion's first attack each turn gets +2 POWER
    if($obj !== null
        && PropertyContains(EffectiveCardType($obj), "CHAMPION")
        && is_array($obj->Subcards)
        && in_array("suo6gb0op3", $obj->Subcards)
        && GlobalEffectCount($player, "FRACTURED_CROWN_FIRED") == 0) {
        AddGlobalEffects($player, "FRACTURED_CROWN_FIRED");
        // Apply +2 POWER to attack cards in intent
        $intentCards = GetIntentCards($player);
        foreach($intentCards as $iMZ) {
            AddTurnEffect($iMZ, "suo6gb0op3");
        }
        // A weapon attack has no attack card in the intent: the bonus goes on the champion itself (as Servile Possessions does).
        if(empty($intentCards)) AddTurnEffect($mzID, "suo6gb0op3");
    }

    // Tonoris, Might of Humanity (yevpmu6gvn): next attack +3 POWER — consume and apply
    // Blistering Insurgent: whenever your champion attacks for the first time each turn, it gets +1 POWER.
    if($obj !== null
        && PropertyContains(EffectiveCardType($obj), "CHAMPION")
        && OnAttackCallCount($player) === 1) {
        $field = GetField($player);
        for($i = 0; $i < count($field); ++$i) {
            if($field[$i] === null || $field[$i]->removed) continue;
            if($field[$i]->CardID !== "XgnBkRQgg1") continue;
            if(HasNoAbilities($field[$i])) continue;
            AddTurnEffect("myField-" . $i, "XgnBkRQgg1_POWER");
        }
    }

    if($obj !== null && in_array("yevpmu6gvn", $obj->TurnEffects)) {
        AddTurnEffect($mzID, "yevpmu6gvn_POWER");
        $obj->TurnEffects = array_values(array_diff($obj->TurnEffects, ["yevpmu6gvn"]));
    }

    // Suzaku's Command applies to this attack only; pending effects expire unused at end of turn.
    if($obj !== null) {
        foreach(["5v598k3m1w", "5v598k3m1w-SHENJU"] as $commandEffect) {
            if(!in_array($commandEffect, $obj->TurnEffects)) continue;
            AddTurnEffect($mzID, $commandEffect . "_ATTACK");
            $obj->TurnEffects = array_values(array_diff($obj->TurnEffects, [$commandEffect]));
        }
    }

    if($obj !== null) {
        foreach($obj->TurnEffects ?? [] as $effect) {
            if(!str_starts_with($effect,"DTR_NEXT_ATTACK_POWER_")) continue;
            AddTurnEffect($mzID,"DTR_ATTACK_POWER_".substr($effect,strlen("DTR_NEXT_ATTACK_POWER_")));
            $obj->TurnEffects = array_values(array_diff($obj->TurnEffects,[$effect]));
        }
    }

    // Take Aim (vnta6qsesw): next attack this turn gets +2 POWER — consume and apply
    if($obj !== null && in_array("vnta6qsesw", $obj->TurnEffects)) {
        AddTurnEffect($mzID, "vnta6qsesw_POWER");
        $obj->TurnEffects = array_values(array_diff($obj->TurnEffects, ["vnta6qsesw"]));
    }

    // Devised Conspiracy (dih0LPaigc): champion's next attack this turn gets +2 POWER.
    if($obj !== null && in_array("dih0LPaigc", $obj->TurnEffects)) {
        AddTurnEffect($mzID, "dih0LPaigc_POWER");
        $obj->TurnEffects = array_values(array_diff($obj->TurnEffects, ["dih0LPaigc"]));
    }

    if($obj !== null && in_array("fekR8D4FpB_NEXT_ATTACK", $obj->TurnEffects)) {
        AddTurnEffect($mzID, "fekR8D4FpB_POWER");
        $obj->TurnEffects = array_values(array_diff($obj->TurnEffects, ["fekR8D4FpB_NEXT_ATTACK"]));
    }

    // Galvanizing Gale (f00cEmu6Ql): target ally's next attack this turn gets +3 POWER
    if($obj !== null && in_array("f00cEmu6Ql", $obj->TurnEffects)) {
        AddTurnEffect($mzID, "f00cEmu6Ql_POWER");
        $obj->TurnEffects = array_values(array_diff($obj->TurnEffects, ["f00cEmu6Ql"]));
    }
    // Wuthering Sforzando: consume the target ally's next-attack bonus.
    if($obj !== null && in_array("Nlw3ZpjSxw", $obj->TurnEffects)) {
        AddTurnEffect($mzID, "Nlw3ZpjSxw_POWER");
        $obj->TurnEffects = array_values(array_diff($obj->TurnEffects, ["Nlw3ZpjSxw"]));
    }
    if($obj !== null && in_array("vNrkfKLlt6", $obj->TurnEffects)) {
        AddTurnEffect($mzID, "vNrkfKLlt6_POWER");
        $obj->TurnEffects = array_values(array_diff($obj->TurnEffects, ["vNrkfKLlt6"]));
    }
    foreach($obj->TurnEffects ?? [] as $equipEffect) {
        if(strpos($equipEffect, "eU8IEVpFZg_NEXT_") !== 0) continue;
        $bonus = intval(substr($equipEffect, strlen("eU8IEVpFZg_NEXT_")));
        AddTurnEffect($mzID, "eU8IEVpFZg_POWER_" . $bonus);
        $obj->TurnEffects = array_values(array_diff($obj->TurnEffects, [$equipEffect]));
        break;
    }

    // Luminous Surge (KOqdA7G6by): target unit's next attack this turn gets bonus POWER
    foreach($obj->TurnEffects ?? [] as $te) {
        if(strpos($te, "KOqdA7G6by_NEXT_") === 0) {
            $bonus = intval(substr($te, strlen("KOqdA7G6by_NEXT_")));
            if($bonus > 0) AddTurnEffect($mzID, "KOqdA7G6by_POWER_" . $bonus);
            $obj->TurnEffects = array_values(array_filter($obj->TurnEffects, fn($e) => $e !== $te));
            break;
        }
    }

    // Enrage (wcfvrfw35s): champion's next attack this turn gets +X POWER
    foreach($obj->TurnEffects ?? [] as $te) {
        if(strpos($te, "wcfvrfw35s_NEXT_") === 0) {
            $bonus = intval(substr($te, strlen("wcfvrfw35s_NEXT_")));
            if($bonus > 0) {
                AddTurnEffect($mzID, "wcfvrfw35s_POWER_" . $bonus);
            }
            $obj->TurnEffects = array_values(array_filter($obj->TurnEffects, fn($e) => $e !== $te));
            break;
        }
    }

    // Diana, Cursebreaker (o0qtb31x97): "On Attack: Wake up Diana" granted turn effect
    if($obj !== null && in_array("CURSEBREAKER_ON_ATTACK", $obj->TurnEffects)) {
        WakeupCard($player, $mzID);
    }

    // Herd of the Hearth (wXsHpcrH3P): Horse allies gain "On Attack: Draw a card, then discard a card" this turn.
    if($obj !== null && in_array("wXsHpcrH3P_ONATTACK", $obj->TurnEffects ?? [])) {
        Draw($player, 1);
        $hand = GetHand($player);
        if(count($hand) > 0) {
            $targets = [];
            for($hi = 0; $hi < count($hand); ++$hi) {
                if(!$hand[$hi]->removed) {
                    $targets[] = "myHand-" . $hi;
                }
            }
            if(!empty($targets)) {
                DecisionQueueController::AddDecision($player, "MZCHOOSE", implode("&", $targets), 1, tooltip:"Discard_a_card");
                DecisionQueueController::AddDecision($player, "CUSTOM", "HerdOfTheHearthDiscard", 1);
            }
        }
    }

    // Mechanical Hare (j3q2svdv3z): 2+ buff counters → "On Attack: Banish up to two target cards in a single graveyard"
    if($obj !== null && $obj->CardID === "j3q2svdv3z" && !HasNoAbilities($obj)) {
        if(GetCounterCount($obj, "buff") >= 2) {
            MechanicalHareOnAttack($player);
        }
    }

    // Calamity Cannon (lwabipl6gt): first Gun attack this turn gets +10 POWER — consume and apply
    if($obj !== null && PropertyContains(EffectiveCardType($obj), "CHAMPION") && in_array("CALAMITY_CANNON_ACTIVE", $obj->TurnEffects)) {
        $weaponMZ = GetCombatWeapon();
        if($weaponMZ !== null) {
            $weaponObj = GetZoneObject($weaponMZ);
            if($weaponObj !== null && PropertyContains(CardSubtypes($weaponObj->CardID), "GUN")) {
                $obj->TurnEffects = array_values(array_diff($obj->TurnEffects, ["CALAMITY_CANNON_ACTIVE"]));
                AddTurnEffect($mzID, "lwabipl6gt_POWER");
            }
        }
    }

    // Jin, Zealous Maverick (5ramr16052): next attack +1 POWER + On Attack wake up — consume and apply
    if($obj !== null && in_array("5ramr16052", $obj->TurnEffects)) {
        AddTurnEffect($mzID, "5ramr16052_POWER");
        $obj->TurnEffects = array_values(array_diff($obj->TurnEffects, ["5ramr16052"]));
        WakeupCard($player, $mzID);
    }

    // Memento Pocketwatch (f0jbv5n196): On Charge 3 → next attack gets +3 POWER (consume global effect)
    if(GlobalEffectCount($player, "f0jbv5n196_NEXT_ATTACK") > 0) {
        RemoveGlobalEffect($player, "f0jbv5n196_NEXT_ATTACK");
        AddTurnEffect($mzID, "f0jbv5n196_POWER");
    }

    // Greater Boon of Inari (ozltjoTDQe): each agility gained this turn gave "your champion's next attack this turn against a champion gets +2 POWER".
    if($obj !== null && PropertyContains(EffectiveCardType($obj), "CHAMPION") && GlobalEffectCount($player, "INARI_NEXT_ATTACK") > 0) {
        $inariTarget = DecisionQueueController::GetVariable("CombatTarget");
        $inariTargetObj = ($inariTarget !== null && $inariTarget !== "" && $inariTarget !== "-") ? GetZoneObject($inariTarget) : null;
        if($inariTargetObj !== null && PropertyContains(EffectiveCardType($inariTargetObj), "CHAMPION")) {
            while(GlobalEffectCount($player, "INARI_NEXT_ATTACK") > 0) {
                RemoveGlobalEffect($player, "INARI_NEXT_ATTACK");
                AddTurnEffect($mzID, "ozltjoTDQe_POWER");
            }
        }
    }

    // Ingress of Sanguine Ire (dfchplzf6m): first attack this turn gets +3 POWER — consume active marker
    if($obj !== null && in_array("INGRESS_ACTIVE", $obj->TurnEffects)) {
        AddTurnEffect($mzID, "dfchplzf6m_POWER");
        $obj->TurnEffects = array_values(array_diff($obj->TurnEffects, ["INGRESS_ACTIVE"]));
    }

    // Mordred, Aurelian Regent (XPl2UAO9se): next attack this turn gets +3 POWER
    // and gains "On Hit: Recover 3."
    if($obj !== null && in_array("XPl2UAO9se:NEXT_ATTACK_BONUS", $obj->TurnEffects ?? [])) {
        AddTurnEffect($mzID, "XPl2UAO9se:POWER");
        $obj->TurnEffects = array_values(array_diff(
            $obj->TurnEffects,
            ["XPl2UAO9se:NEXT_ATTACK_BONUS"]
        ));
        AddTurnEffect($mzID, "XPl2UAO9se:RECOVER_ON_HIT");
    }

    // Vainglory Retribution (qtzsekkjn3): first attack without a weapon during your next turn gets +X POWER.
    if($obj !== null && PropertyContains(EffectiveCardType($obj), "CHAMPION") && in_array("VAINGLORY_ACTIVE", $obj->TurnEffects)) {
        if(GetCombatWeapon() === null) {
            $bonus = intval($obj->Counters["vainglory_power"] ?? 0);
            $obj->TurnEffects = array_values(array_diff($obj->TurnEffects, ["VAINGLORY_ACTIVE"]));
            if(is_array($obj->Counters) && isset($obj->Counters["vainglory_power"])) {
                unset($obj->Counters["vainglory_power"]);
            }
            if($bonus > 0) {
                AddTurnEffect($mzID, "qtzsekkjn3-" . $bonus);
            }
        }
    }

    // Vanitas, Convergent Ruin (8m69iq4d5v): next attack without a weapon this turn gets +N POWER
    // (N accumulates by 1 for each Spell activated while Vanitas is on the field)
    if($obj !== null && PropertyContains(EffectiveCardType($obj), "CHAMPION")) {
        foreach($obj->TurnEffects ?? [] as $vte) {
            if(strpos($vte, "8m69iq4d5v_SPELL_") === 0) {
                if(GetCombatWeapon() === null) {
                    $bonus = intval(substr($vte, strlen("8m69iq4d5v_SPELL_")));
                    $obj->TurnEffects = array_values(array_filter($obj->TurnEffects, fn($e) => $e !== $vte));
                    if($bonus > 0) AddTurnEffect($mzID, "8m69iq4d5v_SPELL_POWER_" . $bonus);
                }
                break;
            }
        }
    }

    // Guandu, Theater of War (95ynk6lmnf): whenever you declare an attack with an ally
    if($obj !== null && PropertyContains(EffectiveCardType($obj), "ALLY")) {
        $field = &GetField($player);
        for($gi = 0; $gi < count($field); ++$gi) {
            if(!$field[$gi]->removed && $field[$gi]->CardID === "95ynk6lmnf" && !HasNoAbilities($field[$gi])) {
                AddCounters($player, "myField-" . $gi, "battle", 1);
                AddGlobalEffects($player, "GUANDU_ATTACK_TRIGGER");
                $guanduCount = GlobalEffectCount($player, "GUANDU_ATTACK_TRIGGER");
                if($guanduCount == 3) {
                    DrawIntoMemory($player, 1);
                }
                Glimpse($player, 1);
                break;
            }
        }
    }

    // Radiant Origin of Tamer (zS0TJ97QSV): whenever you declare an attack with a non-Human ally,
    // put a training counter on it.
    if($obj !== null && PropertyContains(EffectiveCardType($obj), "ALLY")
        && !PropertyContains(EffectiveCardSubtypes($obj), "HUMAN")) {
        $field = &GetField($player);
        for($ri = 0; $ri < count($field); ++$ri) {
            if(!$field[$ri]->removed && $field[$ri]->CardID === "zS0TJ97QSV" && !HasNoAbilities($field[$ri])) {
                AddCounters($player, "myField-" . $ri, "training", 1);
            }
        }
    }

    // Radiant Origin of Warrior (lqILsIDHNc): whenever your champion attacks using a weapon,
    // put a training counter on it.
    if($obj !== null && PropertyContains(EffectiveCardType($obj), "CHAMPION")) {
        $weaponMZ = GetCombatWeapon();
        if($weaponMZ !== null) {
            $field = &GetField($player);
            for($ri = 0; $ri < count($field); ++$ri) {
                if(!$field[$ri]->removed && $field[$ri]->CardID === "lqILsIDHNc" && !HasNoAbilities($field[$ri])) {
                    AddCounters($player, "myField-" . $ri, "training", 1);
                }
            }
        }
    }

    // Hulao Gate, Sun's Ascent (snke7lneo4): whenever a unit declares an attack, deal 2 damage to it
    foreach(array_merge(GetField(1), GetField(2)) as $hgObj) {
        if(!$hgObj->removed && $hgObj->CardID === "snke7lneo4" && !HasNoAbilities($hgObj)) {
            DealDamage($player, $hgObj->GetMzID(), $mzID, 2);
            break;
        }
    }

    // Jin, Fate Defiant (zd8l14052j): Inherited Effect —
    // When Jin attacks with a Polearm weapon or Polearm attack card,
    // target Horse or Human ally gets +1 POWER until end of turn.
    if($obj !== null && PropertyContains(EffectiveCardType($obj), "CHAMPION")
            && ChampionHasInLineage($player, "zd8l14052j")) {
        $isPolearmAttack = false;
        $weaponMZ = GetCombatWeapon();
        if($weaponMZ !== null) {
            $weaponObj = GetZoneObject($weaponMZ);
            if($weaponObj !== null && PropertyContains(CardSubtypes($weaponObj->CardID), "POLEARM")) {
                $isPolearmAttack = true;
            }
        }
        if(!$isPolearmAttack) {
            $intentCards = GetIntentCards($player);
            foreach($intentCards as $iMZ) {
                $iObj = GetZoneObject($iMZ);
                if($iObj !== null && PropertyContains(CardSubtypes($iObj->CardID), "POLEARM")) {
                    $isPolearmAttack = true;
                    break;
                }
            }
        }
        if($isPolearmAttack) {
            $horseTargets = ZoneSearch("myField", ["ALLY"], cardSubtypes: ["HORSE"]);
            $humanTargets = ZoneSearch("myField", ["ALLY"], cardSubtypes: ["HUMAN"]);
            $targets = array_values(array_unique(array_merge($horseTargets, $humanTargets)));
            if(!empty($targets)) {
                DecisionQueueController::AddDecision($player, "MZMAYCHOOSE", implode("&", $targets), 1,
                    tooltip:"Choose_Horse_or_Human_ally_for_+1_POWER_(Jin_Fate_Defiant)");
                DecisionQueueController::AddDecision($player, "CUSTOM", "JinFateDefiantBuff", 1);
            }
        }
    }

    // Righteous Retribution (TO9qqKHakv): champion's first attack gets +X POWER from stored prevention
    if($obj !== null && PropertyContains(EffectiveCardType($obj), "CHAMPION")) {
        $retPower = (is_array($obj->Counters) && isset($obj->Counters['retribution_power'])) ? intval($obj->Counters['retribution_power']) : 0;
        if($retPower > 0) {
            AddTurnEffect($mzID, "TO9qqKHakv-" . $retPower);
            unset($obj->Counters['retribution_power']);
        }
    }

    // Servile Possessions mastery (0d93t7bfwc): [Ciel Bonus] champion attack bonus based on omen count
    if($obj !== null && PropertyContains(EffectiveCardType($obj), "CHAMPION")
            && HasServilePossessionsMastery($player) && IsCielBonusActive($player)) {
        $omenCount = GetOmenCount($player);
        if($omenCount >= 1) {
            // Apply power bonus to attack cards in intent
            $intentCards = GetIntentCards($player);
            $bonusPower = 0;
            if($omenCount >= 5) $bonusPower = 3;
            else if($omenCount >= 3) $bonusPower = 2;
            else $bonusPower = 1;
            if(!empty($intentCards)) {
                foreach($intentCards as $iMZ) {
                    AddTurnEffect($iMZ, "SERVILE_POSSESSIONS_POWER_" . $bonusPower);
                }
            } else {
                // No intent cards — direct champion attack, apply bonus to the champion itself
                AddTurnEffect($mzID, "SERVILE_POSSESSIONS_POWER_" . $bonusPower);
            }
            // 5+ omens: draw a card into memory
            if($omenCount >= 5) {
                DrawIntoMemory($player, 1);
            }
        }
    }
    ClearProtectedRemovedCardUniqueIDs();
}

/**
 * Dispatch On Hit abilities for a unit whose attack just dealt damage.
 * Called after combat damage is dealt (including after critical resolution).
 * Fires for: the attacking unit, attack cards in intent, and weapons.
 *
 * @param int    $player     The attacking player
 * @param string $attackerMZ The attacker's mzID
 */
function OnHitTrigger($player, $attackerMZ, $isExtraRepeat = false) {
    global $onHitAbilities;
    if(!isset($onHitAbilities) || !is_array($onHitAbilities)) return;

    // See GetProtectedRemovedCardUniqueIDs()/ProtectRemovedCardUniqueID() above: protects the
    // attacker, weapon, and each intent card this dispatch is about to inspect (e.g. weapon
    // durability hitting 0 in CombatDealDamage(), right before it calls this) from being purged
    // before the on-hit closures below get a chance to queue and later resolve against them.
    // Cleared once queueing (not resolution) is done.
    ProtectRemovedCardUniqueID(GetFieldObjectUniqueID($attackerMZ, $player));
    $weaponMZForProtection = GetCombatWeapon();
    if ($weaponMZForProtection !== null) {
        ProtectRemovedCardUniqueID(GetFieldObjectUniqueID($weaponMZForProtection, $player));
    }
    foreach (GetIntentCards($player) as $iMZForProtection) {
        ProtectRemovedCardUniqueID(GetFieldObjectUniqueID($iMZForProtection, $player));
    }

    // RefreshCombatTargetForHit() drops the combat target once it has died, so remember whether it was an ally
    // before that: a lethal hit is still a hit ("On Ally Hit" must fire even when the hit ally dies).
    $hitWasAlly = false;
    $preHitTarget = DecisionQueueController::GetVariable("CombatTarget");
    if($preHitTarget !== null && $preHitTarget !== "-" && $preHitTarget !== "") {
        $preHitObj = GetZoneObject($preHitTarget);
        $hitWasAlly = $preHitObj !== null && PropertyContains(EffectiveCardType($preHitObj), "ALLY");
    }

    RefreshCombatTargetForHit($player);

    // Preserve prior macro context and set source mzID per dispatched On Hit ability.
    $prevMzID = DecisionQueueController::GetVariable("mzID");

    // Dispatch On Hit for the attacker itself. The immediate StoreVariable("mzID", ...) that used
    // to precede each synchronous closure call below is gone -- QueueHitTriggeredAbility() now
    // captures each branch's own mzID into the queued entry's context and replays it as the
    // ambient "mzID" right before the closure actually fires (see ResolveTopOfEffectStack()).
    // Batched (BeginTriggeredAbilityBatch()) so, when 2+ of these fire from the same hit, the
    // controller chooses stacking order instead of it being hardcoded attacker/intent/weapon.
    BeginTriggeredAbilityBatch();
    $obj = GetZoneObject($attackerMZ);
    if($obj !== null && !HasNoAbilities($obj) && isset($onHitAbilities[$obj->CardID . ":0"])) {
        QueueHitTriggeredAbility($player, $obj->CardID, $attackerMZ);
    }

    if($obj !== null && !HasNoAbilities($obj)) {
        $target = GetZoneObject(GetCombatTargetMZ() ?? "");
        if($target !== null && PropertyContains(EffectiveCardType($target),"CHAMPION")) {
            foreach($obj->TurnEffects ?? [] as $effect) if($effect === "Kn69AGzKin") {
                QueueTriggeredAbility($player,"Kn69AGzKin","DTR_EVENT",[
                    "dtrEventMacro"=>"EscortHit", "dtrEventUID"=>strval($obj->UniqueID),
                    "dtrHitOpponent"=>strval($target->Controller), "mzID"=>$attackerMZ,
                ]);
            }
        }
    }

    // Dispatch On Hit for attack cards in intent
    $intentCards = GetIntentCards($player);
    foreach($intentCards as $iMZ) {
        $iObj = GetZoneObject($iMZ);
        if($iObj === null) continue;
        if(isset($onHitAbilities[$iObj->CardID . ":0"])) {
            QueueHitTriggeredAbility($player, $iObj->CardID, $iMZ);
        }
        if(!HasNoAbilities($iObj)) foreach($iObj->TurnEffects ?? [] as $grant) {
            if($grant === "BIREFRINGENCE_ON_HIT") QueueHitTriggeredAbility($player, "wuTQLLq5US", $iMZ);
        }
        GATristanQueueHit($player, $iMZ);
        // Cometary Vantage: the intent card gained "On Hit: Load this card into an Aetherwing weapon you control."
        if(in_array("y4c89re0bd_LOAD_ON_HIT", $iObj->TurnEffects ?? [])) GAQueueIntentAetherwingLoad($player, $iMZ);
    }

    // Dispatch On Hit for combat weapon
    $weaponMZ = GetCombatWeapon();
    if($weaponMZ !== null) {
        $weaponObj = GetZoneObject($weaponMZ);
        if($weaponObj !== null && isset($onHitAbilities[$weaponObj->CardID . ":0"])) {
            QueueHitTriggeredAbility($player, $weaponObj->CardID, $weaponMZ);
        }
    }
    EndTriggeredAbilityBatch();

    // The reads above are done -- clear protection now, not at the end of this function. See the
    // matching comment in OnAttackTrigger for why (nested resolution below could otherwise see a
    // real CleanupRemovedCards() pass skip an object that no longer needs protecting).
    ClearProtectedRemovedCardUniqueIDs();

    // Fulminator Rising Storm: when an arcane unit you control deals combat damage,
    // you may spend a static counter from Fulminator to deal 1 damage to the hit object.
    $fulminatorTarget = DecisionQueueController::GetVariable("CombatTarget");
    $fulminatorAttacker = GetZoneObject($attackerMZ);
    $fulminatorTargetObj = ($fulminatorTarget === null || $fulminatorTarget === "-" || $fulminatorTarget === "")
        ? null : GetZoneObject($fulminatorTarget);
    $fulminatorAttackerType = $fulminatorAttacker === null ? "" : EffectiveCardType($fulminatorAttacker);
    if($fulminatorAttacker !== null && $fulminatorTargetObj !== null
        && !$fulminatorAttacker->removed && !$fulminatorTargetObj->removed
        && (PropertyContains($fulminatorAttackerType, "ALLY") || PropertyContains($fulminatorAttackerType, "CHAMPION"))
        && EffectiveCardElement($fulminatorAttacker) === "ARCANE") {
        $field = GetField($player);
        foreach($field as $fulminatorObj) {
            if($fulminatorObj === null || $fulminatorObj->removed || HasNoAbilities($fulminatorObj)) continue;
            if($fulminatorObj->CardID !== "F1JIgewvFI"
                && $fulminatorObj->CardID !== "x9sSpjpP3G") continue;
            if(GetCounterCount($fulminatorObj, "static") <= 0) continue;
            $weaponUniqueID = intval($fulminatorObj->UniqueID ?? 0);
            $targetUniqueID = intval($fulminatorTargetObj->UniqueID ?? 0);
            if($weaponUniqueID <= 0 || $targetUniqueID <= 0) continue;
            DecisionQueueController::AddDecision($player, "YESNO", "-", 1, tooltip:"Remove_static_counter_from_Fulminator_to_deal_1_damage?");
            DecisionQueueController::AddDecision($player, "CUSTOM", "FulminatorRisingStormPing|" . $weaponUniqueID . "|" . $targetUniqueID, 1);
        }
    }

    if($prevMzID === null || $prevMzID === "") DecisionQueueController::ClearVariable("mzID");
    else DecisionQueueController::StoreVariable("mzID", $prevMzID);

    // Shadeblood Coating (nd8dy77ikm): granted On Hit — put a preparation counter on your champion.
    if($obj !== null && in_array("nd8dy77ikm_ONHIT", $obj->TurnEffects ?? [])) {
        AddPrepCounter($player, 1);
    }

    // Curtain of Shadows (y7AFl2B1B3): Ominous Shadows gain "On Hit: Put a preparation counter on your champion."
    if($obj !== null
        && $obj->CardID === "gveirpdm44"
        && PropertyContains(EffectiveCardType($obj), "ALLY")
        && !HasNoAbilities($obj)
        && GlobalEffectCount($player, "y7AFl2B1B3_ON_HIT") > 0) {
        AddPrepCounter($player, 1);
    }

    // Mordred, Aurelian Regent (XPl2UAO9se): granted On Hit — Recover 3.
    if($obj !== null && in_array("XPl2UAO9se:RECOVER_ON_HIT", $obj->TurnEffects ?? [])) {
        RecoverChampion($player, 3);
        $obj->TurnEffects = array_values(array_diff(
            $obj->TurnEffects,
            ["XPl2UAO9se:RECOVER_ON_HIT"]
        ));
    }

    // Fractured Memories (UAJGQFbXjs) [Merlin Bonus]:
    // Your champion has "On Champion Hit: You may move all sheen counters on the hit champion
    // to your Fractured Memories. If 3+ counters were moved this way, deal 3 damage to that champion."
    $fracturedAttackerMZ = $attackerMZ;
    $combatAttackerUniqueID = intval(DecisionQueueController::GetVariable("CombatAttackerUniqueID") ?? "0");
    if($combatAttackerUniqueID > 0) {
        $resolvedFracturedAttackerMZ = ResolveCombatAttackerByUniqueID($player);
        if($resolvedFracturedAttackerMZ !== null) $fracturedAttackerMZ = $resolvedFracturedAttackerMZ;
    }
    $attackerObjFractured = GetZoneObject($fracturedAttackerMZ);
    if($attackerObjFractured !== null
       && !HasNoAbilities($attackerObjFractured)
       && PropertyContains(EffectiveCardType($attackerObjFractured), "CHAMPION")
       && IsMerlinBonusActive($player)
       && HasFracturedMemories($player)) {
        $hitTarget = DecisionQueueController::GetVariable("CombatTarget");
        if($hitTarget !== null && $hitTarget !== "-" && $hitTarget !== "") {
            $hitObj = GetZoneObject($hitTarget);
            if($hitObj !== null && !$hitObj->removed && PropertyContains(EffectiveCardType($hitObj), "CHAMPION")) {
                if(GetCounterCount($hitObj, "sheen") > 0) {
                    DecisionQueueController::StoreVariable("FracturedMemoriesHitTarget", $hitTarget);
                    DecisionQueueController::StoreVariable("FracturedMemoriesHitSource", $fracturedAttackerMZ);
                    DecisionQueueController::AddDecision($player, "YESNO", "-", 1, tooltip:"Move_all_sheen_counters_from_hit_champion_to_Fractured_Memories?");
                    DecisionQueueController::AddDecision($player, "CUSTOM", "FracturedMemoriesOnChampionHit", 1);
                }
            }
        }
    }

    // Mana's Cascade (xywyzv14iv): On Champion Hit — opponent banishes random memory
    $attackerObjHit = GetZoneObject($attackerMZ);
    if($attackerObjHit !== null && in_array("xywyzv14iv_ON_HIT", $attackerObjHit->TurnEffects ?? [])) {
        $hitTarget = DecisionQueueController::GetVariable("CombatTarget");
        if($hitTarget !== null && $hitTarget !== "-" && $hitTarget !== "") {
            $hitObj = GetZoneObject($hitTarget);
            if($hitObj !== null && !$hitObj->removed && PropertyContains(EffectiveCardType($hitObj), "CHAMPION")) {
                $opponent = ($player == 1) ? 2 : 1;
                $oppMemory = GetZone("theirMemory");
                if(!empty($oppMemory)) {
                    $validIndices = [];
                    for($mi = 0; $mi < count($oppMemory); ++$mi) {
                        if(!$oppMemory[$mi]->removed) $validIndices[] = $mi;
                    }
                    if(!empty($validIndices)) {
                        $randIdx = $validIndices[array_rand($validIndices)];
                        MZMove($player, "theirMemory-" . $randIdx, "theirBanish");
                    }
                }
            }
        }
    }

    // Vanitas, Dominus Rex (3vkxrw9462): On Champion Hit — opponent's materializations cost 1 more
    // until beginning of your next turn
    $attackerObjVanitas = GetZoneObject($attackerMZ);
    if($attackerObjVanitas !== null && $attackerObjVanitas->CardID === "3vkxrw9462"
       && !HasNoAbilities($attackerObjVanitas)
       && PropertyContains(EffectiveCardType($attackerObjVanitas), "CHAMPION")) {
        $hitTarget = DecisionQueueController::GetVariable("CombatTarget");
        if($hitTarget !== null && $hitTarget !== "-" && $hitTarget !== "") {
            $hitObj = GetZoneObject($hitTarget);
            if($hitObj !== null && !$hitObj->removed && PropertyContains(EffectiveCardType($hitObj), "CHAMPION")) {
                AddGlobalEffects($player, "3vkxrw9462");
            }
        }
    }

    // Vanitas, Convergent Ruin (8m69iq4d5v): On Champion Hit, if 7+ damage dealt —
    // opponent's materializations cost 1 more until beginning of your next turn
    if($attackerObjVanitas !== null && $attackerObjVanitas->CardID === "8m69iq4d5v"
       && !HasNoAbilities($attackerObjVanitas)
       && PropertyContains(EffectiveCardType($attackerObjVanitas), "CHAMPION")) {
        $hitTarget = DecisionQueueController::GetVariable("CombatTarget");
        $hitDamage = intval(DecisionQueueController::GetVariable("CombatDamageAmount") ?? "0");
        if($hitTarget !== null && $hitTarget !== "-" && $hitTarget !== "" && $hitDamage >= 7) {
            $hitObj = GetZoneObject($hitTarget);
            if($hitObj !== null && !$hitObj->removed && PropertyContains(EffectiveCardType($hitObj), "CHAMPION")) {
                AddGlobalEffects($player, "8m69iq4d5v");
            }
        }
    }

    // Pleiades (rsps1qnzfl): intent cards with rsps1qnzfl-ONHIT TurnEffect
    // summon an Astral Shard token for each one on hit
    foreach($intentCards as $iMZ) {
        $pObj = GetZoneObject($iMZ);
        if($pObj !== null && in_array("rsps1qnzfl-ONHIT", $pObj->TurnEffects ?? [])) {
            MZAddZone($player, "myField", "eP07Xxscuq");
        }
    }

    // Dragon's Dawn (9f92917r84): On Champion Hit — draw a card
    $ddWeaponMZ = GetCombatWeapon();
    if($ddWeaponMZ !== null) {
        $ddObj = GetZoneObject($ddWeaponMZ);
        if($ddObj !== null && $ddObj->CardID === "9f92917r84"
            && in_array("9f92917r84-ONCHIT_DRAW", $ddObj->TurnEffects ?? [])) {
            $hitTarget = DecisionQueueController::GetVariable("CombatTarget");
            if($hitTarget !== null && $hitTarget !== "-" && $hitTarget !== "") {
                $hitObj = GetZoneObject($hitTarget);
                if($hitObj !== null && !$hitObj->removed && PropertyContains(EffectiveCardType($hitObj), "CHAMPION")) {
                    Draw($player, 1);
                }
            }
        }
    }

    // Spirit Blade: Infusion (CgyJxpEgzk): On Champion Hit — draw a card
    $sbiWeaponMZ = GetCombatWeapon();
    if($sbiWeaponMZ !== null) {
        $sbiObj = GetZoneObject($sbiWeaponMZ);
        if($sbiObj !== null && in_array("CgyJxpEgzk-ONCHIT_DRAW", $sbiObj->TurnEffects ?? [])) {
            $hitTarget = DecisionQueueController::GetVariable("CombatTarget");
            if($hitTarget !== null && $hitTarget !== "-" && $hitTarget !== "") {
                $hitObj = GetZoneObject($hitTarget);
                if($hitObj !== null && !$hitObj->removed && PropertyContains(EffectiveCardType($hitObj), "CHAMPION")) {
                    Draw($player, 1);
                }
            }
        }
    }

    // Devised Conspiracy (dih0LPaigc): while active, your champion and Ominous Shadows
    // gain "On Champion Hit: Banish the top card of that player's deck. You may play it."
    $dcHitTarget = DecisionQueueController::GetVariable("CombatTarget");
    if(GlobalEffectCount($player, "dih0LPaigc_ON_HIT") > 0
        && $dcHitTarget !== null && $dcHitTarget !== "-" && $dcHitTarget !== "") {
        $dcAttacker = GetZoneObject($attackerMZ);
        $dcHitObj = GetZoneObject($dcHitTarget);
        $dcValidAttacker = false;
        if($dcAttacker !== null && !HasNoAbilities($dcAttacker)) {
            if(PropertyContains(EffectiveCardType($dcAttacker), "CHAMPION")) {
                $dcValidAttacker = true;
            } else if($dcAttacker->CardID === "gveirpdm44" && PropertyContains(EffectiveCardType($dcAttacker), "ALLY")) {
                $dcValidAttacker = true;
            }
        }
        if($dcValidAttacker && $dcHitObj !== null && !$dcHitObj->removed && PropertyContains(EffectiveCardType($dcHitObj), "CHAMPION")) {
            $theirDeck = GetZone("theirDeck");
            if(!empty($theirDeck)) {
                $banishedObj = MZMove($player, "theirDeck-0", "theirBanish");
                if($banishedObj !== null) {
                    $banish = GetZone("theirBanish");
                    $banishedMZ = "theirBanish-" . (count($banish) - 1);
                    AddTurnEffect($banishedMZ, "_devisedConspiracy");
                }
            }
        }
    }

    // Tristan, Grim Stalker (K5luT8aRzc): On Ally Hit passive —
    // when any ally you control hits an enemy ally, you may remove 3 prep counters to destroy the hit ally.
    $attackerObj = GetZoneObject($attackerMZ);
    $isAllyAttacker = $attackerObj !== null && PropertyContains(EffectiveCardType($attackerObj), "ALLY");
    if($isAllyAttacker) {
        $hitTarget = DecisionQueueController::GetVariable("CombatTarget");
        if($hitTarget !== null) {
            $hitObj = GetZoneObject($hitTarget);
            if($hitObj !== null && !$hitObj->removed && PropertyContains(EffectiveCardType($hitObj), "ALLY")) {
                // Look for Tristan on the attacker's field
                $myField = GetZone("myField");
                foreach($myField as $fi => $fObj) {
                    if($fObj === null) continue;
                    if(!$fObj->removed && $fObj->CardID === "K5luT8aRzc" && !HasNoAbilities($fObj)) {
                        if(GetPrepCounterCount($fObj) >= 3) {
                            $tristanMZ = "myField-" . $fi;
                            DecisionQueueController::StoreVariable("TristanHitTarget", $hitTarget);
                            DecisionQueueController::StoreVariable("TristanChampMZ", $tristanMZ);
                            DecisionQueueController::AddDecision($player, "YESNO", "-", 1, tooltip:"Remove_3_prep_counters_to_destroy_hit_ally?");
                            DecisionQueueController::AddDecision($player, "CUSTOM", "TristanOnAllyHit", 1);
                        }
                        break;
                    }
                }
            }
        }
    }

    // Relic of Dancing Embers (i8g5013x9j): Whenever a fire element ally you control
    // deals combat damage to a champion while CARDNAME is awake, may sacrifice to deal 3.
    $attackerObj = GetZoneObject($attackerMZ);
    if($attackerObj !== null && PropertyContains(EffectiveCardType($attackerObj), "ALLY")
       && PropertyContains(EffectiveCardElement($attackerObj), "FIRE")) {
        $hitTarget = DecisionQueueController::GetVariable("CombatTarget");
        if($hitTarget !== null && $hitTarget !== "-" && $hitTarget !== "") {
            $hitObj = GetZoneObject($hitTarget);
            if($hitObj !== null && !$hitObj->removed && PropertyContains(EffectiveCardType($hitObj), "CHAMPION")) {
                $defenderPlayer = ($player == 1) ? 2 : 1;
                $myField = GetZone("myField");
                foreach($myField as $fi => $fObj) {
                    if(!$fObj->removed && $fObj->CardID === "i8g5013x9j" && !HasNoAbilities($fObj)
                       && $fObj->Status == 2) { // Must be awake
                        DecisionQueueController::AddDecision($player, "YESNO", "-", 1,
                            tooltip:"Sacrifice_Relic_of_Dancing_Embers_to_deal_3_damage?");
                        DecisionQueueController::AddDecision($player, "CUSTOM",
                            "RelicDancingEmbers|" . $fi . "|" . $defenderPlayer, 1);
                        break;
                    }
                }
            }
        }
    }

    // Innocuous Disposer (pd2aigr677): [Class Bonus] On Ally Hit:
    // If the hit ally is a Human, you may remove a preparation counter from your champion.
    // If you do, destroy the hit ally.
    $attackerObj = GetZoneObject($attackerMZ);
    if($attackerObj !== null && $attackerObj->CardID === "pd2aigr677" && !HasNoAbilities($attackerObj)
       && IsClassBonusActive($player, ["ASSASSIN"])) {
        $hitTarget = DecisionQueueController::GetVariable("CombatTarget");
        if($hitTarget !== null && $hitTarget !== "-" && $hitTarget !== "") {
            $hitObj = GetZoneObject($hitTarget);
            if($hitObj !== null && !$hitObj->removed && PropertyContains(EffectiveCardType($hitObj), "ALLY")
               && PropertyContains(EffectiveCardSubtypes($hitObj), "HUMAN")) {
                // Check if champion has prep counters
                $myField = GetZone("myField");
                foreach($myField as $fi => $fObj) {
                    if(!$fObj->removed && PropertyContains(EffectiveCardType($fObj), "CHAMPION")) {
                        if(GetPrepCounterCount($fObj) >= 1) {
                            DecisionQueueController::StoreVariable("InnocuousDisposerTarget", $hitTarget);
                            DecisionQueueController::StoreVariable("InnocuousDisposerChampMZ", "myField-" . $fi);
                            DecisionQueueController::AddDecision($player, "YESNO", "-", 1,
                                tooltip:"Remove_prep_counter_to_destroy_hit_Human_ally?");
                            DecisionQueueController::AddDecision($player, "CUSTOM", "InnocuousDisposerOnHit", 1);
                        }
                        break;
                    }
                }
            }
        }
    }

    // Exploit Vulnerability (hy83sghwfi): granted On Ally Hit — if attacking ally has
    // EXPLOIT_VULNERABILITY_ON_HIT TurnEffect & hit target is an ally, destroy the hit ally.
    $attackerObj = GetZoneObject($attackerMZ);
    if($attackerObj !== null && in_array("EXPLOIT_VULNERABILITY_ON_HIT", $attackerObj->TurnEffects)) {
        $hitTarget = DecisionQueueController::GetVariable("CombatTarget");
        if($hitTarget !== null && $hitTarget !== "-" && $hitTarget !== "") {
            $hitObj = GetZoneObject($hitTarget);
            if($hitObj !== null && !$hitObj->removed && PropertyContains(EffectiveCardType($hitObj), "ALLY")) {
                AllyDestroyed($player, $hitTarget);
            }
        }
    }

    // Shardwing Searchlight (8bRp3n2IAn): each Memorite object that participated in the hit
    // gains its own On Hit trigger to put a sheen counter on the hit object.
    $hitTarget = DecisionQueueController::GetVariable("CombatTarget");
    if($hitTarget !== null && $hitTarget !== "-" && $hitTarget !== "") {
        $hitObj = GetZoneObject($hitTarget);
        if($hitObj !== null && !$hitObj->removed) {
            $searchlightSources = [$attackerMZ];
            $searchlightWeaponMZ = GetCombatWeapon();
            if($searchlightWeaponMZ !== null && !in_array($searchlightWeaponMZ, $searchlightSources)) {
                $searchlightSources[] = $searchlightWeaponMZ;
            }
            foreach($searchlightSources as $searchlightSourceMZ) {
                $searchlightSourceObj = GetZoneObject($searchlightSourceMZ);
                if($searchlightSourceObj === null || HasNoAbilities($searchlightSourceObj)) continue;
                if(!PropertyContains(EffectiveCardSubtypes($searchlightSourceObj), "MEMORITE")) continue;
                if(!PropertyContains(CardCurrentEffects($searchlightSourceObj), "SHARDWING_SEARCHLIGHT_ONHIT")) continue;
                AddCounters($player, $hitTarget, "sheen", 1);
            }
        }
    }

    // Shadow's Twin (5vettczb14): [CB] On Hit abilities trigger an additional time
    if(!$isExtraRepeat) {
        $weaponMZST = GetCombatWeapon();
        if($weaponMZST !== null) {
            $stObj = GetZoneObject($weaponMZST);
            if($stObj !== null && $stObj->CardID === "5vettczb14" && !HasNoAbilities($stObj)
               && IsClassBonusActive($player, ["RANGER"])) {
                OnHitTrigger($player, $attackerMZ, true);
            }
        }
    }

    // Vorpal Sword (PIcB5KuuMd): [Merlin Bonus] On Ally Hit — may remove prep counter, wake attacker, once/turn.
    // On a weapon, On Hit means "when an attack using this deals combat damage" (rule: On Hit, 3), so the trigger belongs to the attack made WITH the Sword
    // (the champion's weapon attack, or the Sword itself attacking as though it were an ally), not to every ally attack while the Sword is in play.
    if($hitWasAlly) {
        foreach([GetCombatWeapon(), $attackerMZ] as $vorpalMZ) {
            if($vorpalMZ === null || $vorpalMZ === "-") continue;
            $fObj = GetZoneObject($vorpalMZ);
            if($fObj === null || $fObj->removed || $fObj->CardID !== "PIcB5KuuMd" || HasNoAbilities($fObj)) continue;
            if(!IsMerlinBonusActive($player) || in_array("PIcB5KuuMd_USED", $fObj->TurnEffects)) break;
            $vorpalZone = strpos($vorpalMZ, "their") === 0 ? "theirField" : "myField";
            foreach(GetZone($vorpalZone) as $ci => $cObj) {
                if($cObj === null || $cObj->removed || !PropertyContains(EffectiveCardType($cObj), "CHAMPION")) continue;
                if(GetPrepCounterCount($cObj) >= 1) {
                    DecisionQueueController::StoreVariable("VorpalSwordMZ", $vorpalMZ);
                    DecisionQueueController::StoreVariable("VorpalSwordChampMZ", $vorpalZone . "-" . $ci);
                    DecisionQueueController::StoreVariable("VorpalSwordAttackerMZ", $attackerMZ);
                    DecisionQueueController::AddDecision($player, "YESNO", "-", 1,
                        tooltip:"Remove_prep_counter_to_wake_attacker?");
                    DecisionQueueController::AddDecision($player, "CUSTOM", "VorpalSwordOnAllyHit", 1);
                }
                break;
            }
            break;
        }
    }
    ClearProtectedRemovedCardUniqueIDs();
}

/**
 * Mark a combat target for "banish instead of dying" replacements that depend on being hit.
 * This runs before damage is applied so lethal hits still carry the marker into destruction checks.
 */
function ApplyPreCombatHitReplacementTags($attackerMZ, $targetMZ) {
    if($attackerMZ === null || $attackerMZ === "" || $attackerMZ === "-") return;
    if($targetMZ === null || $targetMZ === "" || $targetMZ === "-") return;

    $attackerObj = GetZoneObject($attackerMZ);
    $targetObj = GetZoneObject($targetMZ);
    if($attackerObj === null || $targetObj === null || $targetObj->removed) return;
    if(!PropertyContains(EffectiveCardType($targetObj), "ALLY")
        && !PropertyContains(EffectiveCardType($targetObj), "CHAMPION")) {
        return;
    }

    // Xiao Qiao, Cinderkeeper (3hgldrogit): if a unit hit by it this turn would die, banish instead.
    if($attackerObj->CardID === "3hgldrogit" && !HasNoAbilities($attackerObj)) {
        AddTurnEffect($targetMZ, "HIT_BY_3hgldrogit");
    }
}

/**
 * Track whether a combat kill occurred during damage resolution.
 * Stores units killed by combat damage during the current combat-damage
 * resolution batch. Reset by combat handlers before dealing damage and
 * consumed after the relevant damage steps complete.
 *
 * Per rules: On Kill only triggers when the unit enters the graveyard
 * directly from play due to combat damage, NOT through secondary effects
 * like On Hit abilities. Therefore OnKillTrigger fires BEFORE OnHitTrigger.
 */
$_combatKillEvents = [];

/**
 * Mark that a combat kill just occurred. Called from OnDealDamage when
 * damage >= HP and a CombatAttacker variable is set (indicating combat context).
 */
function SetCombatKillOccurred($killedCardID = null, $sheenCount = 0, $power = null, $hp = null, $destinationToken = "") {
    global $_combatKillEvents;
    $killedCardID = $killedCardID ?? "";
    $sheenCount = max(0, intval($sheenCount));
    $power = $power === null ? null : max(0, intval($power));
    $hp = $hp === null ? null : max(0, intval($hp));
    $eventParts = [$killedCardID, strval($sheenCount)];
    if($power !== null || $hp !== null) {
        $eventParts[] = strval($power ?? 0);
        $eventParts[] = strval($hp ?? 0);
    }
    if($destinationToken !== "") $eventParts[] = $destinationToken;
    $event = implode("~", $eventParts);
    $stored = DecisionQueueController::GetVariable("CombatKillEvents");
    $kills = ($stored === null || $stored === "") ? [] : explode("|", $stored);
    $kills[] = $event;
    DecisionQueueController::StoreVariable("CombatKillEvents", implode("|", $kills));
    $_combatKillEvents[] = [
        "cardID" => $killedCardID,
        "sheenCount" => $sheenCount,
        "power" => $power,
        "hp" => $hp,
        "destinationToken" => $destinationToken
    ];
}

/**
 * Check and reset the recorded combat kills.
 * @return array<int, array{cardID:string,sheenCount:int,power:?int,hp:?int}> Kill metadata since last reset.
 */
function ConsumeCombatKill() {
    global $_combatKillEvents;
    $stored = DecisionQueueController::GetVariable("CombatKillEvents");
    if($stored === null || $stored === "") {
        $kills = $_combatKillEvents;
    } else {
        $kills = [];
        foreach(explode("|", $stored) as $event) {
            if($event === null || $event === "") continue;
            $parts = explode("~", $event);
            $cardID = $parts[0] ?? "";
            if($cardID === "") continue;
            $kills[] = [
                "cardID" => $cardID,
                "sheenCount" => intval($parts[1] ?? "0"),
                "power" => array_key_exists(2, $parts) ? max(0, intval($parts[2])) : null,
                "hp" => array_key_exists(3, $parts) ? max(0, intval($parts[3])) : null,
                "destinationToken" => strval($parts[4] ?? "")
            ];
        }
    }
    $_combatKillEvents = [];
    DecisionQueueController::ClearVariable("CombatKillEvents");
    return $kills;
}

/**
 * Reset the recorded combat kills (call before dealing combat damage).
 */
function ResetCombatKill() {
    global $_combatKillEvents;
    $_combatKillEvents = [];
    DecisionQueueController::ClearVariable("CombatKillEvents");
    DecisionQueueController::ClearVariable("CombatKilledCardID");
    DecisionQueueController::ClearVariable("CombatKilledSheenCount");
    DecisionQueueController::ClearVariable("CombatKilledPower");
    DecisionQueueController::ClearVariable("CombatKilledHP");
}

function DispatchCombatKillTriggers($player, $attackerMZ, $killEvents) {
    // Batches across ALL kill events in this call (e.g. every defender a multi-target Cleave swing
    // killed at once), not just each event's own attacker/intent/weapon dispatch (OnKillTrigger's
    // own inner batch) -- BeginTriggeredAbilityBatch()'s depth counter lets both nest safely.
    BeginTriggeredAbilityBatch();
    foreach($killEvents as $killEvent) {
        $killedCardID = is_array($killEvent) ? ($killEvent["cardID"] ?? "") : strval($killEvent);
        $sheenCount = is_array($killEvent) ? intval($killEvent["sheenCount"] ?? 0) : 0;
        $power = is_array($killEvent) && array_key_exists("power", $killEvent) ? $killEvent["power"] : null;
        $hp = is_array($killEvent) && array_key_exists("hp", $killEvent) ? $killEvent["hp"] : null;
        if($killedCardID === "") continue;
        DecisionQueueController::StoreVariable("CombatKilledCardID", $killedCardID);
        DecisionQueueController::StoreVariable("CombatKilledSheenCount", strval($sheenCount));
        if($power !== null) DecisionQueueController::StoreVariable("CombatKilledPower", strval(max(0, intval($power))));
        if($hp !== null) DecisionQueueController::StoreVariable("CombatKilledHP", strval(max(0, intval($hp))));
        DecisionQueueController::StoreVariable("CombatKilledDestinationToken", strval($killEvent["destinationToken"] ?? ""));
        OnKillTrigger($player, $attackerMZ);
        DecisionQueueController::ClearVariable("CombatKilledDestinationToken");
        DecisionQueueController::ClearVariable("CombatKilledPower");
        DecisionQueueController::ClearVariable("CombatKilledHP");
    }
    DecisionQueueController::ClearVariable("CombatKilledCardID");
    DecisionQueueController::ClearVariable("CombatKilledSheenCount");
    EndTriggeredAbilityBatch();
}

function LorraineBlademasterAttackHasOnKillDraw($player, $attackerMZ) {
    $championMZ = FindChampionMZ($player);
    if($championMZ === null || $attackerMZ !== $championMZ) return false;

    $championObj = GetZoneObject($championMZ);
    if($championObj === null || $championObj->CardID !== "TJTeWcZnsQ") return false;

    return ObjectHasEffect($championObj, "TJTeWcZnsQ")
        || in_array("TJTeWcZnsQ", $championObj->TurnEffects ?? [], true);
}

function UpdateCombatLorraineBlademasterFlag($player, $attackerMZ) {
    if(LorraineBlademasterAttackHasOnKillDraw($player, $attackerMZ)) {
        DecisionQueueController::StoreVariable("CombatLorraineBlademasterDraw", "1");
    } else {
        DecisionQueueController::ClearVariable("CombatLorraineBlademasterDraw");
    }
}

/**
 * Dispatch On Kill abilities for a unit whose attack just killed a defender.
 * Called after combat damage is dealt and the defender has been destroyed,
 * but BEFORE OnHitTrigger fires (per rules: On Kill only triggers from
 * direct combat damage kills, not from secondary On Hit effects).
 *
 * Fires for: the attacking unit, attack cards in intent, and weapons.
 * Mirrors OnHitTrigger's dispatch pattern.
 *
 * @param int    $player     The attacking player
 * @param string $attackerMZ The attacker's mzID
 */
function OnKillTrigger($player, $attackerMZ) {
    global $onKillAbilities;

    // See GetProtectedRemovedCardUniqueIDs()/ProtectRemovedCardUniqueID() above: protects the
    // attacker, weapon, and each intent card this dispatch is about to inspect from being purged
    // before the on-kill closures below get a chance to queue and later resolve against them.
    // Cleared once queueing (not resolution) is done.
    ProtectRemovedCardUniqueID(GetFieldObjectUniqueID($attackerMZ, $player));
    $weaponMZForProtection = GetCombatWeapon();
    if ($weaponMZForProtection !== null) {
        ProtectRemovedCardUniqueID(GetFieldObjectUniqueID($weaponMZForProtection, $player));
    }
    foreach (GetIntentCards($player) as $iMZForProtection) {
        ProtectRemovedCardUniqueID(GetFieldObjectUniqueID($iMZForProtection, $player));
    }

    // Preserve prior macro context and set source mzID per dispatched On Kill ability.
    $prevMzID = DecisionQueueController::GetVariable("mzID");

    // Dispatch On Kill for the attacker itself. As with OnHitTrigger, each branch's own mzID is
    // now captured by QueueKillTriggeredAbility() into the queued entry's context instead of
    // being set live via StoreVariable("mzID", ...) for a synchronous closure call.
    // Batched (BeginTriggeredAbilityBatch()) so, when 2+ of these fire from the same kill, the
    // controller chooses stacking order instead of it being hardcoded attacker/intent/weapon.
    // Nests safely inside DispatchCombatKillTriggers()'s own outer batch (multi-target Cleave).
    BeginTriggeredAbilityBatch();
    $obj = GetZoneObject($attackerMZ);
    if(isset($onKillAbilities) && is_array($onKillAbilities)) {
        if($obj !== null && !HasNoAbilities($obj) && isset($onKillAbilities[$obj->CardID . ":0"])) {
            QueueKillTriggeredAbility($player, $obj->CardID, $attackerMZ);
        }

        // Dispatch On Kill for attack cards in intent
        $intentCards = GetIntentCards($player);
        foreach($intentCards as $iMZ) {
            $iObj = GetZoneObject($iMZ);
            if($iObj === null) continue;
            if(isset($onKillAbilities[$iObj->CardID . ":0"])) {
                QueueKillTriggeredAbility($player, $iObj->CardID, $iMZ);
            }
        }

        // Dispatch On Kill for combat weapon
        $weaponMZ = GetCombatWeapon();
        if($weaponMZ !== null) {
            $weaponObj = GetZoneObject($weaponMZ);
            if($weaponObj !== null && isset($onKillAbilities[$weaponObj->CardID . ":0"])) {
                QueueKillTriggeredAbility($player, $weaponObj->CardID, $weaponMZ);
            }
        }
    }
    EndTriggeredAbilityBatch();

    // The reads above are done -- clear protection now, not at the end of this function. See the
    // matching comment in OnAttackTrigger for why: the Lorraine Blademaster Draw() a few lines
    // below (and anything else past this point) can trigger nested resolution, and a real
    // CleanupRemovedCards() pass during any of that would otherwise still see (and skip) an object
    // that no longer needs protecting, silently leaving it uncompacted with nothing left to purge
    // it until much later (this is what broke weapon-true-sight).
    ClearProtectedRemovedCardUniqueIDs();

    if($prevMzID === null || $prevMzID === "") DecisionQueueController::ClearVariable("mzID");
    else DecisionQueueController::StoreVariable("mzID", $prevMzID);

    // Granted On Kill effects via TurnEffects on the attacker (champion).
    // Lorraine, Blademaster (TJTeWcZnsQ): On Enter grants "On Kill: Draw a card" to attacks.
    // During queued cleave resolution, re-check the attacking champion directly in case
    // the immediate attacker lookup is missing the champion's live TurnEffects.
    $hasLorraineDraw = DecisionQueueController::GetVariable("CombatLorraineBlademasterDraw") === "1"
        || LorraineBlademasterAttackHasOnKillDraw($player, $attackerMZ);
    if($hasLorraineDraw) {
        Draw($player, amount: 1);
    }

    // Fractured Memories (UAJGQFbXjs) [Merlin Bonus]:
    // Your champion has "On Ally Kill: Put X sheen counters onto your Fractured Memories,
    // where X is the amount of sheen counters that were on the killed ally."
    $killedCardID = DecisionQueueController::GetVariable("CombatKilledCardID");
    if($killedCardID !== null && $killedCardID !== "" && PropertyContains(CardType($killedCardID), "ALLY")) {
        $killedSheenCount = intval(DecisionQueueController::GetVariable("CombatKilledSheenCount") ?? "0");
        $fracturedKillAttackerMZ = $attackerMZ;
        $combatAttackerUniqueID = intval(DecisionQueueController::GetVariable("CombatAttackerUniqueID") ?? "0");
        if($combatAttackerUniqueID > 0) {
            $resolvedFracturedKillAttackerMZ = ResolveCombatAttackerByUniqueID($player);
            if($resolvedFracturedKillAttackerMZ !== null) $fracturedKillAttackerMZ = $resolvedFracturedKillAttackerMZ;
        }
        $fracturedKillAttackerObj = GetZoneObject($fracturedKillAttackerMZ);
        if($fracturedKillAttackerObj !== null
           && !HasNoAbilities($fracturedKillAttackerObj)
           && PropertyContains(EffectiveCardType($fracturedKillAttackerObj), "CHAMPION")
           && IsMerlinBonusActive($player)
           && HasFracturedMemories($player)
           && $killedSheenCount > 0) {
            AddSheenToMastery($player, $killedSheenCount);
        }
    }
    ClearProtectedRemovedCardUniqueIDs();
}

$customDQHandlers["HerdOfTheHearthDiscard"] = function($player, $parts, $lastDecision) {
    if($lastDecision === "-" || $lastDecision === "" || $lastDecision === "PASS") return;
    DoDiscardCard($player, $lastDecision);
};

// --- DQ handlers ---------------------------------------------------------------

/**
 * Handler: player chose a weapon for the attack (or passed).
 * Stores the weapon mzID so GetTotalAttackPower, TrueSight/Cleave checks, and
 * CombatCleanup (durability loss) can reference it.
 */
$customDQHandlers["WeaponSelected"] = function($player, $parts, $lastDecision) {
    if($lastDecision === "-" || $lastDecision === "") {
        // Player declined to use a weapon
        DecisionQueueController::StoreVariable("CombatWeapon", "-");
    } else {
        DecisionQueueController::StoreVariable("CombatWeapon", $lastDecision);
        $weaponObj = &GetZoneObject($lastDecision);
        $loadedSubcardIndices = GetFunctionalWeaponLoadedSubcardIndices($weaponObj);
        if($weaponObj !== null && !empty($loadedSubcardIndices)) {
            $remainingSubcards = $weaponObj->Subcards;
            foreach($loadedSubcardIndices as $subcardIdx) {
                $loadedCardID = $weaponObj->Subcards[$subcardIdx] ?? null;
                if($loadedCardID === null) continue;
                MZAddZone($player, "myIntent", $loadedCardID);
                $intentZone = &GetZone("myIntent");
                $newIdx = count($intentZone) - 1;
                $intentZone[$newIdx]->Controller = $player;
                unset($remainingSubcards[$subcardIdx]);
            }
            $weaponObj->Subcards = array_values($remainingSubcards);
        }

        // Tideholder Claymore (5iqigcom2r): additional cost to attack — pay (10) reduced by (1) per water GY card
        if($weaponObj !== null && $weaponObj->CardID === "5iqigcom2r") {
            $waterGY = ZoneSearch("myGraveyard", cardElements: ["WATER"]);
            $cost = max(0, 10 - count($waterGY));
            for($wc = 0; $wc < $cost; ++$wc) {
                DecisionQueueController::AddDecision($player, "CUSTOM", "ReserveCard", 100);
            }
        }

        // Defender's Maul (chnppup4iz): additional cost to attack — pay (2)
        if($weaponObj !== null && $weaponObj->CardID === "chnppup4iz") {
            for($dmc = 0; $dmc < 2; ++$dmc) {
                DecisionQueueController::AddDecision($player, "CUSTOM", "ReserveCard", 100);
            }
        }

        // Oathbreaker's Justice (f5ooozsikp): additional cost to attack — pay (3)
        if($weaponObj !== null && $weaponObj->CardID === "f5ooozsikp") {
            for($ojc = 0; $ojc < 3; ++$ojc) {
                DecisionQueueController::AddDecision($player, "CUSTOM", "ReserveCard", 100);
            }
        }

        // Bulwark Sword (8kmoi0a5uh): additional cost to attack — pay (2)
        if($weaponObj !== null && $weaponObj->CardID === "8kmoi0a5uh") {
            for($bsc = 0; $bsc < 2; ++$bsc) {
                DecisionQueueController::AddDecision($player, "CUSTOM", "ReserveCard", 100);
            }
        }

        // Mechanized Smasher (qsm3n9yvn1): additional cost to attack — reveal 4 wind cards from memory
        if($weaponObj !== null && $weaponObj->CardID === "pyx8bd7ozu") {
            for($abc = 0; $abc < 2; ++$abc) {
                DecisionQueueController::AddDecision($player, "CUSTOM", "ReserveCard", 100);
            }
        }
        if($weaponObj !== null && $weaponObj->CardID === "qsm3n9yvn1") {
            $windMem = ZoneSearch("myMemory", cardElements: ["WIND"]);
            if(count($windMem) >= 4) {
                for($wmi = 0; $wmi < 4; ++$wmi) {
                    $remaining = ZoneSearch("myMemory", cardElements: ["WIND"]);
                    if(!empty($remaining)) {
                        DecisionQueueController::AddDecision($player, "MZCHOOSE", implode("&", $remaining), 97, "Reveal_wind_card_from_memory_(" . ($wmi+1) . "/4)");
                        DecisionQueueController::AddDecision($player, "CUSTOM", "MechanizedSmasherReveal", 97);
                    }
                }
            }
        }

        $attackerMZ = DecisionQueueController::GetVariable("CombatAttacker");
        if(is_string($attackerMZ) && $attackerMZ !== "" && $attackerMZ !== "-"
            && AttackerHasCleave($attackerMZ, $player)) {
            ReplacePendingAttackTargetChoiceWithCleave($player, $attackerMZ);
        }
    }
};

/**
 * Handler: player chose an attack target.
 * Stores combat state and resolves declaration-time retargeting before combat proceeds.
 */
$customDQHandlers["AttackTargetChosen"] = function($player, $parts, $lastDecision) {
    $attackerMZ = $parts[0];
    if($lastDecision === "-" || $lastDecision === "") {
        // No target chosen / fizzled -- clean up intent and return
        ClearIntent($player);
        ClearCombatAttackerState();
        DecisionQueueController::ClearVariable("CombatWeapon");
        ClearProtectedRemovedCardUniqueIDs();
        return;
    }

    $validTargets = GetValidAttackTargets($attackerMZ);
    if(!AttackerHasCleave($attackerMZ, $player) && !in_array($lastDecision, $validTargets, true)) {
        SetFlashMessage("Invalid attack target.");
        ChooseAttackTarget($player, $attackerMZ);
        return;
    }

    // Store selected target before On Attack so declaration-time abilities can inspect CombatTarget.
    StoreCombatTargetState($lastDecision, $player);
    MarkCombatTarget($player, $lastDecision);

    // Multistrike: before On Attack, the attacker may assign up to N additional legal targets (zero is valid). The set is frozen by MultistrikeExtrasChosen.
    if(($parts[1] ?? "") !== "MS") {
        $multistrike = GetAttackMultistrike($attackerMZ, $player);
        if($multistrike > 0) {
            $extraTargets = array_values(array_diff($validTargets, [$lastDecision]));
            if(!empty($extraTargets)) {
                DecisionQueueController::AddDecision($player, "MZMULTICHOOSE", "0|" . min($multistrike, count($extraTargets)) . "|" . implode("&", $extraTargets), 100,
                    tooltip:"Multistrike:_choose_up_to_" . $multistrike . "_additional_targets");
                DecisionQueueController::AddDecision($player, "CUSTOM", "MultistrikeExtrasChosen|" . $attackerMZ . "|" . $lastDecision, 100);
                return;
            }
        }
    }
    $isMultistrike = GetMultistrikeDefenderUIDs() !== null;

    // Fire On Attack triggers (may grant effects like critical)
    OnAttack($player, $attackerMZ);

    // Guided Starlight (b0iz7wm7ow): consume unblockable after attack declaration
    $gsObj = &GetZoneObject($attackerMZ);
    if($gsObj !== null) {
        $gsKey = array_search("b0iz7wm7ow_UNBLOCKABLE", $gsObj->TurnEffects);
        if($gsKey !== false) {
            array_splice($gsObj->TurnEffects, $gsKey, 1);
        }
    }

    // Surveillance Stone (kk46Whz7CJ): opponent may banish it to draw on the attacker's 3rd attack
    if(OnAttackCallCount($player) === 3) {
        $ssOwner = ($player == 1) ? 2 : 1;
        $ssField = GetField($ssOwner);
        for($ssi = count($ssField) - 1; $ssi >= 0; $ssi--) {
            if($ssField[$ssi] !== null && !$ssField[$ssi]->removed && $ssField[$ssi]->CardID === "kk46Whz7CJ") {
                DecisionQueueController::AddDecision($ssOwner, "YESNO", "-", 51, tooltip:"Banish_Surveillance_Stone_to_draw?");
                DecisionQueueController::AddDecision($ssOwner, "CUSTOM", "SurveillanceStone", 51);
                break;
            }
        }
    }

    // Store combat state for the damage and retaliation handlers. A Multistrike attack with extra targets resolves through the Cleave pipeline,
    // limited to the declared defenders (Atmos Shield / interceptor redirects of the primary target do not apply to it).
    DecisionQueueController::StoreVariable("CombatIsCleave", $isMultistrike ? "1" : "0");

    // Track that the champion was attacked this turn (for Servant's Obligation)
    $wasAttackedObj = GetZoneObject($lastDecision);
    if($wasAttackedObj !== null && PropertyContains(EffectiveCardType($wasAttackedObj), "CHAMPION")) {
        if(!in_array("WAS_ATTACKED", $wasAttackedObj->TurnEffects)) {
            AddTurnEffect($lastDecision, "WAS_ATTACKED");
        }
    }

    $defPlayer = ($player == 1) ? 2 : 1;
    $needsDefenderResolution = false;

    // Atmos Shield (80yu75k0hl): whenever another neos unit you control is targeted
    // for an attack, you may change the target to Atmos Shield
    $asTargetObj = GetZoneObject($lastDecision);
    if($asTargetObj !== null
       && EffectiveCardElement($asTargetObj) === "NEOS"
       && (PropertyContains(EffectiveCardType($asTargetObj), "ALLY")
           || PropertyContains(EffectiveCardType($asTargetObj), "CHAMPION"))
       && $asTargetObj->CardID !== "80yu75k0hl" && !$isMultistrike) {
        $defField = GetField($defPlayer);
        global $playerID;
        $prefix = ($defPlayer == $playerID) ? "myField" : "theirField";
        foreach($defField as $dfIdx => $dfObj) {
            if($dfObj !== null && !$dfObj->removed && $dfObj->CardID === "80yu75k0hl" && !HasNoAbilities($dfObj)) {
                $shieldMZ = $prefix . "-" . $dfIdx;
                $shieldMZForDefender = ConvertMzToPlayerPerspective($shieldMZ, $defPlayer);
                DecisionQueueController::AddDecision($defPlayer, "YESNO", "-", 98,
                    tooltip:"Redirect_attack_to_Atmos_Shield?");
                DecisionQueueController::AddDecision($defPlayer, "CUSTOM",
                    "AtmosShieldRedirect|" . $shieldMZForDefender, 98);
                $needsDefenderResolution = true;
                break;
            }
        }
    }

    $interceptTargets = $isMultistrike ? [] : GetAvailableInterceptRedirectTargets($attackerMZ, $lastDecision, $player);
    if(!empty($interceptTargets)) {
        $defenderTargets = [];
        foreach($interceptTargets as $targetMZ) {
            $defenderTargets[] = ConvertMzToPlayerPerspective($targetMZ, $defPlayer);
        }
        DecisionQueueController::AddDecision($defPlayer, "MZMAYCHOOSE", implode("&", $defenderTargets), 98,
            "Choose_an_interceptor");
        DecisionQueueController::AddDecision($defPlayer, "CUSTOM", "InterceptTargetChosen", 98);
        $needsDefenderResolution = true;
    }

    if($needsDefenderResolution) {
        DecisionQueueController::AddDecision($defPlayer, "CUSTOM", "FinalizeAttackDeclaration|" . $player, 99, dontSkipOnPass:1);
        return;
    }

    FinalizeAttackDeclaration($player);
};

/**
 * Handler: the Multistrike additional-target answer. Freezes the declared defenders by UniqueID (primary first), then finishes the declaration.
 * $parts[0] = attacker mzID, $parts[1] = primary target mzID, $lastDecision = "&"-joined additional targets (or "-" for none).
 */
$customDQHandlers["MultistrikeExtrasChosen"] = function($player, $parts, $lastDecision) {
    $attackerMZ = $parts[0] ?? "";
    $primary = $parts[1] ?? "";
    if($attackerMZ === "" || $primary === "") return;
    $uids = [];
    $primaryUID = GetFieldObjectUniqueID($primary, $player);
    if($primaryUID !== null) $uids[] = $primaryUID;
    $maxExtras = GetAttackMultistrike($attackerMZ, $player);
    $legal = GetValidAttackTargets($attackerMZ);
    $extras = 0;
    if($lastDecision !== "-" && $lastDecision !== "" && $lastDecision !== null) {
        foreach(array_unique(explode("&", strval($lastDecision))) as $mz) {
            if($mz === $primary || !in_array($mz, $legal, true) || $extras >= $maxExtras) continue;
            $uid = GetFieldObjectUniqueID($mz, $player);
            if($uid === null || in_array($uid, $uids, true)) continue;
            $uids[] = $uid;
            ++$extras;
        }
    }
    if($extras > 0) DecisionQueueController::StoreVariable("CombatMultistrikeUIDs", implode(",", $uids));
    else DecisionQueueController::ClearVariable("CombatMultistrikeUIDs");
    global $customDQHandlers;
    $customDQHandlers["AttackTargetChosen"]($player, [$attackerMZ, "MS"], $primary);
};

/**
 * Atmos Shield (80yu75k0hl): redirect attack to Atmos Shield.
 * $parts[0] = shield mzID (in $playerID perspective).
 */
$customDQHandlers["AtmosShieldRedirect"] = function($player, $parts, $lastDecision) {
    if($lastDecision !== "YES") return;
    $shieldMZCurrent = $parts[0];
    $shieldObj = GetZoneObject($shieldMZCurrent);
    if($shieldObj === null || $shieldObj->removed) return;
    $attackerPlayer = intval(DecisionQueueController::GetVariable("CombatAttackerPlayer") ?? "1");
    $shieldMZForAttacker = ConvertMzToPlayerPerspective($shieldMZCurrent, $attackerPlayer);
    StoreCombatTargetState($shieldMZForAttacker, $attackerPlayer);
    MarkCombatTarget($attackerPlayer, $shieldMZForAttacker);
};

$customDQHandlers["InterceptTargetChosen"] = function($player, $parts, $lastDecision) {
    if($lastDecision === "-" || $lastDecision === "") return;

    $interceptObj = GetZoneObject($lastDecision);
    if($interceptObj === null || $interceptObj->removed) return;
    if($interceptObj->Status != 2) return;
    if(!PropertyContains(EffectiveCardType($interceptObj), "ALLY")) return;
    if(PlayerLevel($interceptObj->Controller) < PrideAmount($interceptObj)) return;
    if(!HasIntercept($interceptObj)) return;

    $attackerPlayer = intval(DecisionQueueController::GetVariable("CombatAttackerPlayer") ?? "1");
    $attackerMZ = DecisionQueueController::GetVariable("CombatAttacker");
    if(HasStealth($interceptObj) && !AttackerHasTrueSight($attackerMZ, $attackerPlayer)) return;

    $interceptMZForAttacker = ConvertMzToPlayerPerspective($lastDecision, $attackerPlayer);
    StoreCombatTargetState($interceptMZForAttacker, $attackerPlayer);
    MarkCombatTarget($attackerPlayer, $interceptMZForAttacker);
};

function FinalizeAttackDeclaration($attackerPlayer) {
    $targetMZ = DecisionQueueController::GetVariable("CombatTarget");
    $attackerMZ = DecisionQueueController::GetVariable("CombatAttacker");
    if($targetMZ === null || $targetMZ === "-" || $targetMZ === "") return;
    $targetMZ = ResolveCombatTargetMarker($attackerPlayer);
    if($targetMZ === null) {
        CancelCombatForMissingTarget($attackerPlayer);
        return;
    }

    // Beguiling Bandit (jyrqgyj9vn): attacker must pay (1) to attack it
    $bbTargetObj = GetZoneObject($targetMZ);
    if($bbTargetObj !== null && $bbTargetObj->CardID === "jyrqgyj9vn" && !HasNoAbilities($bbTargetObj)) {
        DecisionQueueController::AddDecision($attackerPlayer, "CUSTOM", "ReserveCard", 97);
    }

    // Hailfinch (3XV4QlQXfy): attacker must pay (2) to attack it
    $hfTargetObj = GetZoneObject($targetMZ);
    if($hfTargetObj !== null && $hfTargetObj->CardID === "3XV4QlQXfy" && !HasNoAbilities($hfTargetObj)) {
        DecisionQueueController::AddDecision($attackerPlayer, "CUSTOM", "ReserveCard", 97);
        DecisionQueueController::AddDecision($attackerPlayer, "CUSTOM", "ReserveCard", 97);
    }

    // Blazing Destrier (ptY1FUlbbs): when attacked, deal 2 to attacker and your champion
    $bdTargetObj = GetZoneObject($targetMZ);
    if($bdTargetObj !== null && $bdTargetObj->CardID === "ptY1FUlbbs" && !HasNoAbilities($bdTargetObj)) {
        $defenderPlayer = ($attackerPlayer == 1) ? 2 : 1;
        if($attackerMZ !== null && $attackerMZ !== "-" && $attackerMZ !== "") {
            DealDamage($defenderPlayer, $targetMZ, $attackerMZ, 2);
        }
        DealChampionDamage($defenderPlayer, 2);
    }

    // Telemetry: log the attack now that attacker/target/weapon are all resolved, even though
    // damage hasn't been dealt yet (a fully-prevented or retargeted attack still counts as one).
    if(function_exists('GATelemetryLogCombatEvent')) {
        $atkObj = GetZoneObject($attackerMZ);
        $tgtObj = GetZoneObject($targetMZ);
        $weaponMZ = GetCombatWeapon();
        $weaponObj = $weaponMZ !== null ? GetZoneObject($weaponMZ) : null;
        GATelemetryLogCombatEvent([
            'type' => 'attack_initiated',
            'turn' => function_exists('GetTurnNumber') ? intval(GetTurnNumber()) : 0,
            'attackerSeat' => intval($attackerPlayer),
            'attackerCardId' => $atkObj !== null ? strval($atkObj->CardID) : '',
            'targetSeat' => ($tgtObj !== null && isset($tgtObj->Controller)) ? intval($tgtObj->Controller) : (intval($attackerPlayer) == 1 ? 2 : 1),
            'targetCardId' => $tgtObj !== null ? strval($tgtObj->CardID) : '',
            'weaponCardId' => $weaponObj !== null ? strval($weaponObj->CardID) : null,
            'cleave' => DecisionQueueController::GetVariable("CombatIsCleave") === "1",
        ]);
    }

    // Grant Opportunity window before damage step (turn player gets priority first)
    $turnPlayer = GetTurnPlayer();
    GrantOpportunityWindow($turnPlayer, GetMultistrikeDefenderUIDs() !== null ? "CleaveDealDamage" : "CombatDealDamage", $attackerPlayer, "COMBAT_DAMAGE");
}

$customDQHandlers["FinalizeAttackDeclaration"] = function($player, $parts, $lastDecision) {
    $attackerPlayer = intval($parts[0] ?? "0");
    if($attackerPlayer <= 0) return;
    FinalizeAttackDeclaration($attackerPlayer);
};

/**
 * Handler: Deal single-target combat damage after the damage-step Opportunity.
 * $playerID is the attacker (swapped by ResolveOpportunityWindow).
 */
$customDQHandlers["CombatDealDamage"] = function($player, $parts, $lastDecision) {
    $attackerMZ = DecisionQueueController::GetVariable("CombatAttacker");
    $targetMZ   = DecisionQueueController::GetVariable("CombatTarget");
    $attackerPlayer = intval(DecisionQueueController::GetVariable("CombatAttackerPlayer"));
    $defenderPlayer = ($attackerPlayer == 1) ? 2 : 1;

    if($attackerMZ === null || $targetMZ === null) return;

    // Validate attacker still exists (may have been removed during Opportunity)
    $attacker = &GetZoneObject($attackerMZ);
    if($attacker === null) {
        ClearIntent($attackerPlayer);
        ClearCombatStateForMissingAttacker();
        return;
    }

    $targetMZ = ResolveCombatTargetMarker($attackerPlayer);
    if($targetMZ === null) {
        CancelCombatForMissingTarget($attackerPlayer);
        return;
    }

    $totalPower = GetTotalAttackPower($attacker, $attackerPlayer);
    // Weapon durability loss: occurs in the damage step regardless of how much damage is dealt.
    // (Per rules: durability is still removed if damage = 0, but NOT if the damage step is skipped.)
    $weaponMZ = GetCombatWeapon();
    if($weaponMZ !== null) {
        $weaponObj = &GetZoneObject($weaponMZ);
        if($weaponObj !== null && !$weaponObj->removed) {
            // Protect the weapon before it might be destroyed below: its own on-hit ability
            // (queued moments later, from OnHitTrigger()) still needs to find and CardID-check it.
            // See GetProtectedRemovedCardUniqueIDs()/ProtectRemovedCardUniqueID() (above).
            ProtectRemovedCardUniqueID($weaponObj->UniqueID ?? null);
            RemoveCounters($attackerPlayer, $weaponMZ, "durability", 1);
            if(GetCounterCount($weaponObj, "durability") <= 0) {
                DoAllyDestroyed($attackerPlayer, $weaponMZ);
            }
        }
    }

    // Flip mzIDs to defender's perspective for critical / retaliation handlers
    $defenderMZ_fromDefender = FlipZonePerspective($targetMZ);
    $attackerMZ_fromDefender = FlipZonePerspective($attackerMZ);

    if($totalPower > 0) {
        $criticalAmount = GetCriticalAmount($attacker, $attackerPlayer);

        if($criticalAmount > 0) {
            $opponentHand = &GetZone("theirHand");
            if(count($opponentHand) >= $criticalAmount) {
                // Critical: ask defender to discard to prevent double damage
                DecisionQueueController::AddDecision($defenderPlayer, "YESNO", "critical", 100,
                    "Discard_" . $criticalAmount . "_to_prevent_critical?");
                DecisionQueueController::AddDecision($defenderPlayer, "CUSTOM",
                    "CriticalResolve|" . $attackerMZ_fromDefender . "|" . $defenderMZ_fromDefender . "|" . $totalPower . "|" . $criticalAmount, 100);
                // Retaliation Opportunity on defender's queue after critical resolves
                DecisionQueueController::AddDecision($defenderPlayer, "CUSTOM", "CombatRetaliationOpportunity", 150, dontSkipOnPass:1);
            } else {
                // Defender can't pay — cache doubled damage; applied after retaliation is chosen
                DecisionQueueController::StoreVariable("CombatDamageAmount", strval($totalPower * 2));
                DecisionQueueController::AddDecision($player, "CUSTOM", "CombatRetaliationOpportunity", 150, dontSkipOnPass:1);
            }
        } else {
            // No critical — cache damage amount; applied after retaliation is chosen
            DecisionQueueController::StoreVariable("CombatDamageAmount", strval($totalPower));
            DecisionQueueController::AddDecision($player, "CUSTOM", "CombatRetaliationOpportunity", 150, dontSkipOnPass:1);
        }
    } else {
        // Zero power — clear any stale damage amount and proceed to retaliation
        DecisionQueueController::StoreVariable("CombatDamageAmount", "0");
        DecisionQueueController::AddDecision($player, "CUSTOM", "CombatRetaliationOpportunity", 150, dontSkipOnPass:1);
    }
};

/**
 * Handler: Advance to the retaliation step (shared by single/cleave).
 * Skips straight to cleanup when no unit can retaliate; otherwise continues
 * directly into the retaliation handler without opening another Opportunity window.
 */
$customDQHandlers["CombatRetaliationOpportunity"] = function($player, $parts, $lastDecision) {
    $attackerPlayer = intval(DecisionQueueController::GetVariable("CombatAttackerPlayer") ?? "1");
    $defenderPlayer = ($attackerPlayer == 1) ? 2 : 1;
    $isCleave = DecisionQueueController::GetVariable("CombatIsCleave") === "1";

    global $playerID;

    if(!$isCleave && ResolveCombatTargetMarker($attackerPlayer) === null) {
        CancelCombatForMissingTarget($attackerPlayer);
        return;
    }

    $canRetaliate = $isCleave
        ? !empty(GetCleaveRetaliatorMZs($defenderPlayer))
        : !empty(GetRetaliatorOptions($attackerPlayer));

    if(!$canRetaliate) {
        // Nothing to retaliate with — skip directly to cleanup. Mirror
        // ResolveOpportunityWindow's synchronous next-handler handoff.
        $savedPlayerID = $playerID;
        $playerID = $defenderPlayer;
        if(!$isCleave) {
            // For single-target attacks, apply attacker damage now (was deferred until after
            // retaliation is chosen; there is no retaliation, so apply it before cleanup).
            DecisionQueueController::AddDecision($defenderPlayer, "CUSTOM", "CombatApplyAttackerDamage", 150);
        }
        DecisionQueueController::AddDecision($defenderPlayer, "CUSTOM", "CombatCleanup|" . $attackerPlayer, 200, dontSkipOnPass:1);
        $dqController = new DecisionQueueController();
        $dqController->ExecuteStaticMethods($defenderPlayer, "-");
        $playerID = $savedPlayerID;
        return;
    }

    $nextHandler = $isCleave ? "CleaveProceedToRetaliation" : "CombatProceedToRetaliation";

    // No extra Opportunity window here. Continue with the same immediate
    // next-handler dispatch that ResolveOpportunityWindow would perform.
    ClearOpportunityVariables();
    $savedPlayerID = $playerID;
    $playerID = $defenderPlayer;

    DecisionQueueController::AddDecision($defenderPlayer, "CUSTOM", $nextHandler, 100);
    $dqController = new DecisionQueueController();
    $dqController->ExecuteStaticMethods($defenderPlayer, "-");

    $playerID = $savedPlayerID;
};

/**
 * Handler: Proceed to single-target retaliation after Opportunity.
 * $playerID is the defender (swapped by ResolveOpportunityWindow).
 */
$customDQHandlers["CombatProceedToRetaliation"] = function($player, $parts, $lastDecision) {
    $attackerPlayer = intval(DecisionQueueController::GetVariable("CombatAttackerPlayer") ?? "1");
    $defenderPlayer = ($attackerPlayer == 1) ? 2 : 1;

    // GetRetaliatorOptions covers all block conditions and builds the eligible list.
    $retaliatorOptions = GetRetaliatorOptions($attackerPlayer);
    if(empty($retaliatorOptions)) {
        DecisionQueueController::AddDecision($defenderPlayer, "CUSTOM", "CombatApplyAttackerDamage", 150);
        DecisionQueueController::AddDecision($defenderPlayer, "CUSTOM", "CombatCleanup|" . $attackerPlayer, 200, dontSkipOnPass:1);
        return;
    }

    $attackerMZ = DecisionQueueController::GetVariable("CombatAttacker");
    $targetMZ   = DecisionQueueController::GetVariable("CombatTarget");
    $attackerMZ_fromDefender = FlipZonePerspective($attackerMZ);
    $defenderMZ_fromDefender = FlipZonePerspective($targetMZ);
    $retaliatorOptionStr = implode("&", $retaliatorOptions);

    // Retaliation step: let the defending player choose whether to retaliate
    if(!ShouldAutoPassShortcutWindow($defenderPlayer, "COMBAT_RETALIATION")) {
        DecisionQueueController::AddDecision($defenderPlayer, "MZMAYCHOOSE", $retaliatorOptionStr, 100, "Retaliate?");
        DecisionQueueController::AddDecision($defenderPlayer, "CUSTOM", "Retaliate|" . $attackerMZ_fromDefender . "|" . $defenderMZ_fromDefender, 100);
    }

    // Apply attacker damage after retaliation is chosen (block 150, after block-100 Retaliate).
    // dontSkipOnPass:1 ensures this fires even when the defender passes the retaliation choice.
    DecisionQueueController::AddDecision($defenderPlayer, "CUSTOM", "CombatApplyAttackerDamage", 150, dontSkipOnPass:1);

    // Cleanup on defender's queue after retaliation (block 200)
    DecisionQueueController::AddDecision($defenderPlayer, "CUSTOM", "CombatCleanup|" . $attackerPlayer, 200, dontSkipOnPass:1);
};

/**
 * Handler: Cleave attack -- damages all opposing units.
 */
$customDQHandlers["CleaveAttack"] = function($player, $parts, $lastDecision) {
    $attackerMZ = $parts[0];

    // Fire On Attack triggers (may grant effects like critical)
    OnAttack($player, $attackerMZ);

    // Surveillance Stone (kk46Whz7CJ): opponent may banish it to draw on the attacker's 3rd attack
    if(OnAttackCallCount($player) === 3) {
        $ssOwner = ($player == 1) ? 2 : 1;
        $ssField = GetField($ssOwner);
        for($ssi = count($ssField) - 1; $ssi >= 0; $ssi--) {
            if($ssField[$ssi] !== null && !$ssField[$ssi]->removed && $ssField[$ssi]->CardID === "kk46Whz7CJ") {
                DecisionQueueController::AddDecision($ssOwner, "YESNO", "-", 51, tooltip:"Banish_Surveillance_Stone_to_draw?");
                DecisionQueueController::AddDecision($ssOwner, "CUSTOM", "SurveillanceStone", 51);
                break;
            }
        }
    }

    // Store combat state
    DecisionQueueController::StoreVariable("CombatAttackerPlayer", strval($player));
    DecisionQueueController::StoreVariable("CombatIsCleave", "1");

    // Grant Opportunity window before damage step
    $turnPlayer = GetTurnPlayer();
    GrantOpportunityWindow($turnPlayer, "CleaveDealDamage", $player, "COMBAT_DAMAGE");
};

/**
 * Handler: Deal Cleave damage to all opponents after Opportunity.
 * $playerID is the attacker (swapped by ResolveOpportunityWindow).
 */
$customDQHandlers["CleaveDealDamage"] = function($player, $parts, $lastDecision) {
    $attackerMZ = DecisionQueueController::GetVariable("CombatAttacker");
    $attackerPlayer = intval(DecisionQueueController::GetVariable("CombatAttackerPlayer"));

    if($attackerMZ === null) return;

    global $playerID;
    $savedPlayerID = $playerID;
    $playerID = $attackerPlayer;

    $attacker = &GetZoneObject($attackerMZ);
    if($attacker === null) {
        ClearIntent($attackerPlayer);
        ClearCombatStateForMissingAttacker();
        $playerID = $savedPlayerID;
        return;
    }

    $totalPower = GetTotalAttackPower($attacker, $attackerPlayer);

    // Weapon durability loss: occurs in the damage step regardless of how much damage is dealt.
    $weaponMZ = GetCombatWeapon();
    if($weaponMZ !== null) {
        $weaponObj = &GetZoneObject($weaponMZ);
        if($weaponObj !== null && !$weaponObj->removed) {
            // Protect the weapon before it might be destroyed below: its own on-hit ability
            // (queued moments later, from OnHitTrigger()) still needs to find and CardID-check it.
            // See GetProtectedRemovedCardUniqueIDs()/ProtectRemovedCardUniqueID() (above).
            ProtectRemovedCardUniqueID($weaponObj->UniqueID ?? null);
            RemoveCounters($attackerPlayer, $weaponMZ, "durability", 1);
            if(GetCounterCount($weaponObj, "durability") <= 0) {
                DoAllyDestroyed($attackerPlayer, $weaponMZ);
            }
        }
    }

    $opponents = ZoneSearch("theirField", ["ALLY", "CHAMPION"]);

    // Cleave includes siegeable domains in the set of defending objects
    $oppField = GetZone("theirField");
    foreach($oppField as $oi => $oObj) {
        if(!$oObj->removed && IsSiegeable($oObj)) {
            $siegeMZ = "theirField-" . $oi;
            if(!in_array($siegeMZ, $opponents)) {
                $opponents[] = $siegeMZ;
            }
        }
    }

    // Cleave does not target, so Stealth does not exempt units from being damaged.

    // Multistrike: only the defenders declared with the attack take damage (the set was frozen at declaration; a unit entering later is excluded).
    $multistrikeUIDs = GetMultistrikeDefenderUIDs();
    if($multistrikeUIDs !== null) {
        $opponents = array_values(array_filter($opponents, function($mz) use ($multistrikeUIDs) {
            $o = GetZoneObject($mz);
            return $o !== null && in_array(intval($o->UniqueID ?? 0), $multistrikeUIDs, true);
        }));
    }

    // Cleave critical: doubles all damage (no per-target discard choice)
    $criticalAmount = GetCriticalAmount($attacker, $attackerPlayer);
    $effectivePower = ($criticalAmount > 0) ? $totalPower * 2 : $totalPower;

    // Resolve defenders from highest field index to lowest so lethal removals
    // don't shift later targets and cause skipped damage.
    usort($opponents, function($a, $b) {
        $aIdx = intval(substr($a, strrpos($a, "-") + 1));
        $bIdx = intval(substr($b, strrpos($b, "-") + 1));
        return $bIdx <=> $aIdx;
    });

    $actualCleaveDamage = 0;
    ResetCombatKill();
    foreach($opponents as $defenderMZ) {
        if($effectivePower > 0) {
            DecisionQueueController::StoreVariable("CombatTrackedDamageSource", $attackerMZ);
            DecisionQueueController::StoreVariable("CombatTrackedDamageTarget", $defenderMZ);
            DecisionQueueController::StoreVariable("CombatTrackedDamageAmount", "0");
            ApplyPreCombatHitReplacementTags($attackerMZ, $defenderMZ);
            $attackerObjForDamage = GetZoneObject($attackerMZ);
            if($attackerObjForDamage !== null && $attackerObjForDamage->CardID === "bgbhr5vm38"
                && IsClassBonusActive($attackerPlayer, CardClasses("bgbhr5vm38")) && GetInfluence($attackerPlayer) <= 4) {
                DealUnpreventableDamage($attackerPlayer, $attackerMZ, $defenderMZ, $effectivePower);
            } else {
                DealDamage($attackerPlayer, $attackerMZ, $defenderMZ, $effectivePower);
            }
            $actualCleaveDamage += intval(DecisionQueueController::GetVariable("CombatTrackedDamageAmount") ?? "0");
            DecisionQueueController::ClearVariable("CombatTrackedDamageSource");
            DecisionQueueController::ClearVariable("CombatTrackedDamageTarget");
            DecisionQueueController::ClearVariable("CombatTrackedDamageAmount");
        }
    }
    if($actualCleaveDamage > 0) {
        DecisionQueueController::StoreVariable("CombatDamageAmount", strval($actualCleaveDamage));
        DecisionQueueController::AddDecision($player, "CUSTOM", "CleaveOnHit|" . $attackerPlayer . "|" . $attackerMZ, 101);
    }

    $playerID = $savedPlayerID;

    // Queue CombatRetaliationOpportunity (shared with single-target)
    DecisionQueueController::AddDecision($player, "CUSTOM", "CombatRetaliationOpportunity", 150, dontSkipOnPass:1);
};

$customDQHandlers["CleaveCombatKillTrigger"] = function($player, $parts, $lastDecision) {
    if(count($parts) < 3) return;
    $attackerPlayer = intval($parts[0]);
    $attackerMZ = $parts[1];
    $killedCardID = $parts[2];
    $killedSheenCount = intval($parts[3] ?? "0");
    $killedPower = array_key_exists(4, $parts) ? max(0, intval($parts[4])) : null;
    $killedHP = array_key_exists(5, $parts) ? max(0, intval($parts[5])) : null;
    if($attackerMZ === null || $attackerMZ === "" || $attackerMZ === "-") return;

    global $playerID;
    $savedPlayerID = $playerID;
    $playerID = $attackerPlayer;

    DecisionQueueController::StoreVariable("CombatKilledCardID", $killedCardID);
    DecisionQueueController::StoreVariable("CombatKilledSheenCount", strval($killedSheenCount));
    if($killedPower !== null) DecisionQueueController::StoreVariable("CombatKilledPower", strval($killedPower));
    if($killedHP !== null) DecisionQueueController::StoreVariable("CombatKilledHP", strval($killedHP));
    DecisionQueueController::StoreVariable("CombatKilledDestinationToken", strval($parts[6] ?? ""));
    OnKillTrigger($attackerPlayer, $attackerMZ);
    DecisionQueueController::ClearVariable("CombatKilledDestinationToken");
    DecisionQueueController::ClearVariable("CombatKilledPower");
    DecisionQueueController::ClearVariable("CombatKilledHP");
    DecisionQueueController::ClearVariable("CombatKilledCardID");
    DecisionQueueController::ClearVariable("CombatKilledSheenCount");

    $playerID = $savedPlayerID;
};

$customDQHandlers["CleaveOnHit"] = function($player, $parts, $lastDecision) {
    if(count($parts) < 2) return;
    $attackerPlayer = intval($parts[0]);
    $attackerMZ = $parts[1];
    if($attackerMZ === null || $attackerMZ === "" || $attackerMZ === "-") return;

    global $playerID;
    $savedPlayerID = $playerID;
    $playerID = $attackerPlayer;

    OnHitTrigger($attackerPlayer, $attackerMZ);

    $playerID = $savedPlayerID;
};

/**
 * Handler: Proceed to Cleave retaliation after Opportunity.
 * Each surviving defender independently retaliates.
 * $playerID is the defender (swapped by ResolveOpportunityWindow).
 */
$customDQHandlers["CleaveProceedToRetaliation"] = function($player, $parts, $lastDecision) {
    $attackerMZ = DecisionQueueController::GetVariable("CombatAttacker");
    $attackerPlayer = intval(DecisionQueueController::GetVariable("CombatAttackerPlayer") ?? "1");
    $defenderPlayer = ($attackerPlayer == 1) ? 2 : 1;

    if($attackerMZ === null) {
        DecisionQueueController::AddDecision($defenderPlayer, "CUSTOM", "CombatCleanup|" . $attackerPlayer, 200, dontSkipOnPass:1);
        return;
    }

    $attackerMZ_fromDefender = FlipZonePerspective($attackerMZ);

    // Offer retaliation to each eligible surviving defender independently.
    // GetCleaveRetaliatorMZs was already called in CombatRetaliationOpportunity to confirm
    // at least one unit qualifies, but we re-evaluate here in case state changed during
    // the opportunity window.
    if(!ShouldAutoPassShortcutWindow($defenderPlayer, "COMBAT_RETALIATION")) {
        foreach(GetCleaveRetaliatorMZs($defenderPlayer) as $survivorMZ) {
            DecisionQueueController::AddDecision($defenderPlayer, "MZMAYCHOOSE", $survivorMZ, 100, "Retaliate_with_" . $survivorMZ . "?");
            DecisionQueueController::AddDecision($defenderPlayer, "CUSTOM", "Retaliate|" . $attackerMZ_fromDefender, 100);
        }
    }

    // Cleanup on defender's queue after all retaliation decisions (block 200)
    DecisionQueueController::AddDecision($defenderPlayer, "CUSTOM", "CombatCleanup|" . $attackerPlayer, 200, dontSkipOnPass:1);
};

/**
 * Handler: defending player chose whether to retaliate.
 * $parts[0] = attacker mzID (from defender's perspective, i.e. theirField-X)
 * $parts[1] = defender mzID (from defender's perspective, i.e. myField-X) -- only for single-target
 * $lastDecision = the card they clicked (myField-X) or "-" if they passed.
 */
$customDQHandlers["Retaliate"] = function($player, $parts, $lastDecision) {
    $attackerMZ = $parts[0]; // from defender's perspective: theirField-X
    if($lastDecision === "-" || $lastDecision === "") {
        // Defender chose not to retaliate
        return;
    }

    // $lastDecision is the defender's unit from their perspective (myField-X)
    $defender = &GetZoneObject($lastDecision);
    // Track the retaliating unit so passive power bonuses (e.g. Intrepid Highwayman) can check it
    DecisionQueueController::StoreVariable("CombatRetaliator", $lastDecision);
    $defenderPower = CombatDamageStat($defender);
    DecisionQueueController::ClearVariable("CombatRetaliator");
    if($defenderPower > 0 && $defender->Damage < ObjectCurrentHP($defender)) {
        // Rest the retaliator as the cost to retaliate (before dealing damage), unless it has Steadfast
        if(!HasSteadfast($defender)) {
            OnRestCard($player, $lastDecision);
        }
        $retaliatorObjForDamage = GetZoneObject($lastDecision);
        if($retaliatorObjForDamage !== null && $retaliatorObjForDamage->CardID === "bgbhr5vm38"
            && IsClassBonusActive($player, CardClasses("bgbhr5vm38")) && GetInfluence($player) <= 4) {
            DealUnpreventableDamage($player, $lastDecision, $attackerMZ, $defenderPower);
        } else {
            DealDamage($player, $lastDecision, $attackerMZ, $defenderPower);
        }
    }
};

/**
 * Handler: Surveillance Stone — banish self and draw if YES.
 */
$customDQHandlers["SurveillanceStone"] = function($player, $parts, $lastDecision) {
    if($lastDecision !== "YES") return;
    $ssField = GetField($player);
    for($ssi = count($ssField) - 1; $ssi >= 0; $ssi--) {
        if($ssField[$ssi] !== null && !$ssField[$ssi]->removed && $ssField[$ssi]->CardID === "kk46Whz7CJ") {
            MZMove($player, "myField-" . $ssi, "myBanish");
            Draw($player, amount: 1);
            break;
        }
    }
};

/**
 * Handler: Tristan, Grim Stalker (K5luT8aRzc) On Ally Hit response.
 * $lastDecision = "YES" or "NO" from the preceding YESNO decision.
 */
$customDQHandlers["TristanOnAllyHit"] = function($player, $parts, $lastDecision) {
    if($lastDecision !== "YES") return;
    $champMZ = DecisionQueueController::GetVariable("TristanChampMZ");
    if($champMZ === null) return;
    $champObj = GetZoneObject($champMZ);
    if($champObj === null || $champObj->removed || $champObj->CardID !== "K5luT8aRzc") return;
    if(GetPrepCounterCount($champObj) < 3) return;
    RemoveCounters($player, $champMZ, "preparation", 3);
    $hitTarget = DecisionQueueController::GetVariable("TristanHitTarget");
    if($hitTarget !== null) {
        $targetObj = GetZoneObject($hitTarget);
        if($targetObj !== null && !$targetObj->removed) {
            DoAllyDestroyed($player, $hitTarget);
        }
    }
};

$customDQHandlers["FracturedMemoriesOnChampionHit"] = function($player, $parts, $lastDecision) {
    if($lastDecision !== "YES") {
        DecisionQueueController::ClearVariable("FracturedMemoriesHitTarget");
        DecisionQueueController::ClearVariable("FracturedMemoriesHitSource");
        return;
    }
    if(!HasFracturedMemories($player)) {
        DecisionQueueController::ClearVariable("FracturedMemoriesHitTarget");
        DecisionQueueController::ClearVariable("FracturedMemoriesHitSource");
        return;
    }
    $hitTarget = DecisionQueueController::GetVariable("FracturedMemoriesHitTarget");
    $hitSource = DecisionQueueController::GetVariable("FracturedMemoriesHitSource");
    DecisionQueueController::ClearVariable("FracturedMemoriesHitTarget");
    DecisionQueueController::ClearVariable("FracturedMemoriesHitSource");
    if($hitTarget === null || $hitTarget === "" || $hitTarget === "-") return;
    $hitObj = GetZoneObject($hitTarget);
    if($hitObj === null || $hitObj->removed || !PropertyContains(EffectiveCardType($hitObj), "CHAMPION")) return;
    $movedSheen = GetCounterCount($hitObj, "sheen");
    if($movedSheen <= 0) return;
    RemoveCounters($player, $hitTarget, "sheen", $movedSheen);
    AddSheenToMastery($player, $movedSheen);
    if($movedSheen >= 3) {
        if($hitSource === null || $hitSource === "" || $hitSource === "-" || GetZoneObject($hitSource) === null) {
            $combatAttackerUniqueID = intval(DecisionQueueController::GetVariable("CombatAttackerUniqueID") ?? "0");
            if($combatAttackerUniqueID > 0) {
                $hitSource = ResolveCombatAttackerByUniqueID($player);
            }
            if($hitSource === null || $hitSource === "" || $hitSource === "-") {
                $hitSource = DecisionQueueController::GetVariable("CombatAttacker");
            }
        }
        if($hitSource === null || $hitSource === "" || $hitSource === "-") return;
        DealDamage($player, $hitSource, $hitTarget, 3);
    }
};

/**
 * Handler: Innocuous Disposer (pd2aigr677) [CB] On Ally Hit: remove prep counter to destroy Human ally.
 */
$customDQHandlers["InnocuousDisposerOnHit"] = function($player, $parts, $lastDecision) {
    if($lastDecision !== "YES") return;
    $champMZ = DecisionQueueController::GetVariable("InnocuousDisposerChampMZ");
    if($champMZ === null) return;
    $champObj = GetZoneObject($champMZ);
    if($champObj === null || $champObj->removed) return;
    if(GetPrepCounterCount($champObj) < 1) return;
    RemoveCounters($player, $champMZ, "preparation", 1);
    $hitTarget = DecisionQueueController::GetVariable("InnocuousDisposerTarget");
    if($hitTarget !== null) {
        $targetObj = GetZoneObject($hitTarget);
        if($targetObj !== null && !$targetObj->removed) {
            DoAllyDestroyed($player, $hitTarget);
        }
    }
};

// PIcB5KuuMd — Vorpal Sword: [Merlin Bonus] On ally hit, remove prep from champion and wake attacker (1/turn)
$customDQHandlers["VorpalSwordOnAllyHit"] = function($player, $parts, $lastDecision) {
    if($lastDecision !== "YES") return;
    $vorpalMZ = DecisionQueueController::GetVariable("VorpalSwordMZ");
    $champMZ = DecisionQueueController::GetVariable("VorpalSwordChampMZ");
    $attackerMZ = DecisionQueueController::GetVariable("VorpalSwordAttackerMZ");
    if($vorpalMZ === null || $champMZ === null || $attackerMZ === null) return;
    $champObj = GetZoneObject($champMZ);
    if($champObj === null || $champObj->removed) return;
    if(GetPrepCounterCount($champObj) < 1) return;
    $attackerObj = GetZoneObject($attackerMZ);
    if($attackerObj === null || $attackerObj->removed) return;
    RemoveCounters($player, $champMZ, "preparation", 1);
    AddTurnEffect($vorpalMZ, "PIcB5KuuMd_USED");
    WakeupCard($player, $attackerMZ);
};

/**
 * Handler: clean up after combat resolves (intent + variables).
 */
$customDQHandlers["CombatCleanup"] = function($player, $parts, $lastDecision) {
    // $parts[0] = attacker player ID (when cleanup is on the defender's queue)
    $attackerPlayer = !empty($parts[0]) ? intval($parts[0]) : $player;

    // Per rules, End of Combat Step ordering:
    //   1. Attacking and defending objects are removed from combat.
    //   2. Any cards in the intent are placed into the graveyard.
    // So clear combat state variables first, then clear the intent.
    ClearCombatAttackerState();
    ClearCombatTargetState(true);
    DecisionQueueController::ClearVariable("CombatAttackerPlayer");
    DecisionQueueController::ClearVariable("CombatIsCleave");
    DecisionQueueController::ClearVariable("CombatMultistrikeUIDs");
    DecisionQueueController::ClearVariable("CombatWeapon");
    DecisionQueueController::ClearVariable("CombatLorraineBlademasterDraw");

    global $playerID;
    $savedPlayerID = $playerID;
    $playerID = $attackerPlayer;
    ClearIntent($attackerPlayer);
    $playerID = $savedPlayerID;
    ClearProtectedRemovedCardUniqueIDs();
};

// --- critical resolution -------------------------------------------------------

/**
 * Handler: defender chose whether to discard to prevent critical doubling.
 * Runs in the DEFENDER's player context.
 * $parts[0] = attacker mzID (from defender's perspective: theirField-X)
 * $parts[1] = target mzID  (from defender's perspective: myField-X)
 * $parts[2] = base total power
 * $parts[3] = critical discard amount
 * $lastDecision = "YES" or "NO"
 */
$customDQHandlers["CriticalResolve"] = function($player, $parts, $lastDecision) {
    $attackerMZ = $parts[0]; // from defender's perspective: theirField-X
    $targetMZ = $parts[1];   // from defender's perspective: myField-X
    $totalPower = intval($parts[2]);
    $critAmount = intval($parts[3]);

    $attackerPlayer = ($player == 1) ? 2 : 1;

    if($lastDecision === "YES") {
        // Defender pays: discard N cards, then deal normal damage
        DiscardCards($player, $critAmount);
        // Queue damage after discards resolve (block 50 < retaliation block 100)
        // Keep mzIDs in defender's perspective for correct interpretation in handler
        DecisionQueueController::AddDecision($player, "CUSTOM",
            "FinishCombatDamage|" . $attackerMZ . "|" . $targetMZ . "|" . $totalPower, 50);
    } else {
        // Defender refuses: cache doubled damage; applied after retaliation is chosen
        DecisionQueueController::StoreVariable("CombatDamageAmount", strval($totalPower * 2));
    }
};

/**
 * Handler: deal combat damage after critical discard resolves.
 * Runs in the DEFENDER's player context.
 * $parts[0] = attacker mzID (from defender's perspective: theirField-X)
 * $parts[1] = target mzID  (from defender's perspective: myField-X)
 * $parts[2] = damage amount
 */
$customDQHandlers["FinishCombatDamage"] = function($player, $parts, $lastDecision) {
    // Cache the combat damage amount; it will be applied after retaliation is chosen.
    DecisionQueueController::StoreVariable("CombatDamageAmount", strval(intval($parts[2])));
};

/**
 * Handler: Apply cached attacker combat damage after retaliation has been chosen.
 * Runs in the DEFENDER's player context; temporarily switches to the attacker's context
 * so that GetZoneObject, OnHitTrigger, OnKillTrigger, and TrackChampionCombatDamage all
 * resolve zone perspective correctly (matching the original CombatDealDamage behaviour).
 */
$customDQHandlers["CombatApplyAttackerDamage"] = function($player, $parts, $lastDecision) {
    $amount = intval(DecisionQueueController::GetVariable("CombatDamageAmount") ?? "0");
    if($amount <= 0) return;

    $attackerPlayer = intval(DecisionQueueController::GetVariable("CombatAttackerPlayer"));
    // CombatAttacker / CombatTarget are stored in the attacker's perspective.
    $attackerMZ = DecisionQueueController::GetVariable("CombatAttacker");
    $targetMZ   = DecisionQueueController::GetVariable("CombatTarget");
    if($attackerMZ === null || $targetMZ === null) return;
    $targetMZ = ResolveCombatTargetMarker($attackerPlayer);
    if($targetMZ === null) {
        CancelCombatForMissingTarget($attackerPlayer);
        return;
    }

    // Temporarily switch to the attacker's perspective so all GetZoneObject lookups
    // (including those inside OnDealDamage, OnHitTrigger, OnKillTrigger) work correctly.
    global $playerID;
    $savedPlayerID = $playerID;
    $playerID = $attackerPlayer;

    $attacker = GetZoneObject($attackerMZ); // myField-X in attacker context = attacker's unit
    if($attacker !== null) {
        ResetCombatKill();
        DecisionQueueController::StoreVariable("CombatTrackedDamageSource", $attackerMZ);
        DecisionQueueController::StoreVariable("CombatTrackedDamageTarget", $targetMZ);
        DecisionQueueController::StoreVariable("CombatTrackedDamageAmount", "0");
        ApplyPreCombatHitReplacementTags($attackerMZ, $targetMZ);
        DealDamage($attackerPlayer, $attackerMZ, $targetMZ, $amount);
        $dealtAmount = intval(DecisionQueueController::GetVariable("CombatTrackedDamageAmount") ?? "0");
        DecisionQueueController::ClearVariable("CombatTrackedDamageSource");
        DecisionQueueController::ClearVariable("CombatTrackedDamageTarget");
        DecisionQueueController::ClearVariable("CombatTrackedDamageAmount");
        if(PropertyContains(EffectiveCardType($attacker), "CHAMPION") && $dealtAmount > 0) {
            TrackChampionCombatDamage($attackerPlayer, $targetMZ, $dealtAmount);
        }
        $killedCardIDs = ConsumeCombatKill();
        if(!empty($killedCardIDs)) DispatchCombatKillTriggers($attackerPlayer, $attackerMZ, $killedCardIDs);
        if($dealtAmount > 0) {
            DecisionQueueController::StoreVariable("CombatDamageAmount", strval($dealtAmount));
            OnHitTrigger($attackerPlayer, $attackerMZ);
        }
    }

    $playerID = $savedPlayerID;
};

// --- damage resolution ---------------------------------------------------------

function HasRendingFlamesCombatDouble($player, $source) {
    $combatAttacker = DecisionQueueController::GetVariable("CombatAttacker");
    $combatAttackerPlayer = intval(DecisionQueueController::GetVariable("CombatAttackerPlayer") ?? "0");
    if($combatAttacker === null || $combatAttacker !== $source || $combatAttackerPlayer !== intval($player)) {
        return false;
    }
    return AttackHasDamageDoubleEffect($combatAttackerPlayer);
}

function ApplyCombatDamageReplacements($player, $source, $amount) {
    if($amount > 0 && HasRendingFlamesCombatDouble($player, $source)) {
        $amount *= 2;
    }

    return $amount;
}

function RecordTrackedCombatDamageAmount($source, $target, $amount) {
    $trackedSource = DecisionQueueController::GetVariable("CombatTrackedDamageSource");
    $trackedTarget = DecisionQueueController::GetVariable("CombatTrackedDamageTarget");
    if($trackedSource === $source && $trackedTarget === $target) {
        DecisionQueueController::StoreVariable("CombatTrackedDamageAmount", strval(max(0, intval($amount))));
    }
}

/**
 * Mechanical Hare (j3q2svdv3z): On Attack with 2+ buff counters — banish up to 2 cards
 * from a single graveyard. Choose which graveyard, then pick up to 2 cards.
 */
function MechanicalHareOnAttack($player) {
    $myGY = ZoneSearch("myGraveyard");
    $theirGY = ZoneSearch("theirGraveyard");
    if(empty($myGY) && empty($theirGY)) return;
    if(!empty($myGY) && !empty($theirGY)) {
        DecisionQueueController::AddDecision($player, "YESNO", "-", 1, tooltip:"Target_your_own_graveyard?");
        DecisionQueueController::AddDecision($player, "CUSTOM", "MechanicalHareGYChoice", 1);
    } else if(!empty($myGY)) {
        MechanicalHareBanishStart($player, "myGraveyard");
    } else {
        MechanicalHareBanishStart($player, "theirGraveyard");
    }
}

function MechanicalHareBanishStart($player, $gyRef) {
    $gyCards = ZoneSearch($gyRef);
    if(empty($gyCards)) return;
    $gyStr = implode("&", $gyCards);
    DecisionQueueController::AddDecision($player, "MZMAYCHOOSE", $gyStr, 1, tooltip:"Banish_a_card?");
    DecisionQueueController::AddDecision($player, "CUSTOM", "MechanicalHareBanish1|$gyRef", 1);
}

$customDQHandlers["MechanicalHareGYChoice"] = function($player, $parts, $lastDecision) {
    $gyRef = ($lastDecision === "YES") ? "myGraveyard" : "theirGraveyard";
    MechanicalHareBanishStart($player, $gyRef);
};

$customDQHandlers["MechanicalHareBanish1"] = function($player, $parts, $lastDecision) {
    $gyRef = $parts[0];
    if($lastDecision === "-" || $lastDecision === "" || $lastDecision === "PASS") return;
    MZMove($player, $lastDecision, BanishDestinationOf($lastDecision));
    // Second pick
    $gyCards = ZoneSearch($gyRef);
    if(empty($gyCards)) return;
    $gyStr = implode("&", $gyCards);
    DecisionQueueController::AddDecision($player, "MZMAYCHOOSE", $gyStr, 1, tooltip:"Banish_another_card?");
    DecisionQueueController::AddDecision($player, "CUSTOM", "MechanicalHareBanish2", 1);
};

$customDQHandlers["MechanicalHareBanish2"] = function($player, $parts, $lastDecision) {
    if($lastDecision === "-" || $lastDecision === "" || $lastDecision === "PASS") return;
    MZMove($player, $lastDecision, BanishDestinationOf($lastDecision));
};

/**
 * Apply damage to a target unit. If damage >= HP, destroy it.
 * After applying damage, trigger any DealDamage abilities on the target card.
 */
function QueueOnDealDamagePreventionIfNeeded($player, $target, $originalAmount, $remainingAmount, $targetObj = null) {
    if(intval($originalAmount) <= 0) return;
    if(intval($remainingAmount) > 0) return;
    if($targetObj !== null && isset($targetObj->removed) && $targetObj->removed) return;
    $absoluteTarget = ConvertMzIDToAbsolute($target, $player);
    $targetUniqueID = intval($targetObj->UniqueID ?? 0);
    QueuePreventedDamageAnimation($absoluteTarget, 500, true, $targetUniqueID > 0 ? $targetUniqueID : null);
}

function GetDanteHemomancerDamageSourceKey($source, $sourceController, $sourceCardID) {
    $normalizedSource = strval($source ?? "");
    if($normalizedSource === "" || $normalizedSource === "-") {
        $normalizedSource = strval($sourceCardID ?? "");
    } else if(strpos($normalizedSource, "-") !== false) {
        $normalizedSource = ConvertMzIDToAbsolute($normalizedSource, intval($sourceController));
    }
    return $normalizedSource . "|" . intval($sourceController) . "|" . strval($sourceCardID ?? "");
}

function HasDanteHemomancerDamageFired($source, $sourceController, $sourceCardID) {
    $sourceKey = GetDanteHemomancerDamageSourceKey($source, $sourceController, $sourceCardID);
    if($sourceKey === "||") return false;
    $tracked = json_decode(DecisionQueueController::GetVariable("danteHemomancerDamageSourcesThisResolution") ?? "[]", true);
    if(!is_array($tracked)) return false;
    return in_array($sourceKey, $tracked, true);
}

function MarkDanteHemomancerDamageFired($source, $sourceController, $sourceCardID) {
    $sourceKey = GetDanteHemomancerDamageSourceKey($source, $sourceController, $sourceCardID);
    if($sourceKey === "||") return;
    $tracked = json_decode(DecisionQueueController::GetVariable("danteHemomancerDamageSourcesThisResolution") ?? "[]", true);
    if(!is_array($tracked)) $tracked = [];
    if(!in_array($sourceKey, $tracked, true)) {
        $tracked[] = $sourceKey;
        DecisionQueueController::StoreVariable("danteHemomancerDamageSourcesThisResolution", json_encode($tracked));
    }
}

function TriggerDanteHemomancerEmpoweredSpellDamage($player, $source, $amount) {
    if(intval($amount) <= 0) return;
    $sourceInfo = ResolveDamageSourceCardInfo($source, $player);
    $sourceCardID = $sourceInfo["cardID"] ?? null;
    if($sourceCardID === null) return;
    if(!PropertyContains(CardType($sourceCardID), "ACTION")) return;
    if(!PropertyContains(CardSubtypes($sourceCardID), "SPELL")) return;
    $sourceController = intval($sourceInfo["controller"] ?? $player);
    $sourceObj = GetZoneObject($source);
    $sourceWasEmpowered = false;
    if($sourceObj !== null && !$sourceObj->removed) {
        $sourceWasEmpowered = in_array("EMPOWERED", $sourceObj->TurnEffects ?? []);
        if(in_array("DANTE_HEMOMANCER_DAMAGE_FIRED", $sourceObj->TurnEffects ?? [])) return;
    } else if($sourceController === intval($player) && DecisionQueueController::GetVariable("resolvedActivationWasEmpowered") === "YES") {
        $sourceWasEmpowered = true;
        if(HasDanteHemomancerDamageFired($source, $sourceController, $sourceCardID)) return;
    }
    if(!$sourceWasEmpowered) return;

    $hasDante = false;
    foreach(GetField($sourceController) as $fieldObj) {
        if($fieldObj === null || $fieldObj->removed || HasNoAbilities($fieldObj)) continue;
        if($fieldObj->CardID === "4FtNBFaOJp") {
            $hasDante = true;
            break;
        }
    }
    if(!$hasDante) return;
    if($sourceObj !== null && !$sourceObj->removed) {
        AddTurnEffect($source, "DANTE_HEMOMANCER_DAMAGE_FIRED");
    } else {
        MarkDanteHemomancerDamageFired($source, $sourceController, $sourceCardID);
    }
    DecisionQueueController::AddDecision($sourceController, "YESNO", "-", 1, tooltip:"Recover_2?");
    DecisionQueueController::AddDecision($sourceController, "CUSTOM", "DanteHemomancerRecover", 1);
}

// Combat damage is dealt by the combat's attacker to its target, or back by the target; damage from any other source
// while a combat is open (a Spell cast in response, for one) is not combat damage.
function IsCombatDamageFrom($source) {
    if(DecisionQueueController::GetVariable("CombatAttacker") === null) return false;
    $sourceObj = GetZoneObject($source);
    if($sourceObj === null) return false;
    $sourceUID = intval($sourceObj->UniqueID ?? 0);
    if($sourceUID <= 0) return false;
    return $sourceUID === intval(DecisionQueueController::GetVariable("CombatAttackerUniqueID") ?? "0")
        || $sourceUID === intval(DecisionQueueController::GetVariable("CombatTargetUniqueID") ?? "0");
}

function OnDealDamage($player, $source, $target, $amount, $skipAssassinsMantlePrompt = false, $scalemailAsked = []) {
    $originalAmount = intval($amount);
    $targetObj = &GetZoneObject($target);
    if($targetObj === null) return; // Target no longer on the field (e.g. stale mzID after redirect)

    if(GACBLMusicUnpreventable($player,$source)) {
        DealUnpreventableDamage($player,$source,$target,$amount);
        return;
    }
    $programSource = GetZoneObject($source);
    if($programSource !== null && IsCombatDamageFrom($source)
        && GAStaticProperty($programSource->Controller,'unpreventableCombat',$programSource)>0) {
        DealUnpreventableDamage($player,$source,$target,$amount);
        return;
    }

    $amount += GADTRMarkedDamageBonus($targetObj, $amount);
    $amount = GACBLFrostbiteDamage($player, $source, $targetObj, $amount);

    // Bulwark counters prevent the next combat damage to that ally.
    if($amount > 0 && $targetObj !== null && PropertyContains(EffectiveCardType($targetObj), "ALLY")
        && GetCounterCount($targetObj, "bulwark") > 0
        && DecisionQueueController::GetVariable("CombatAttacker") !== null) {
        RemoveCounters($targetObj->Controller ?? $player, $target, "bulwark", 1);
        return;
    }

    if($amount > 0 && $targetObj !== null && PropertyContains(EffectiveCardType($targetObj), "CHAMPION")) {
        $targetController = $targetObj->Controller ?? $player;
        $amount = ApplyFatedKeepsakePrevention($targetController, $amount);
        if($amount <= 0) { QueueOnDealDamagePreventionIfNeeded($player, $target, $originalAmount, $amount, $targetObj); return; }

        // Assassin's Mantle (3tcs0axa03): if your champion would take damage, you may banish it;
        // if you do, prevent 1 of that damage and put a preparation counter on your champion.
        if(!$skipAssassinsMantlePrompt) {
            global $playerID;
            $fieldZone = ($targetController == $playerID) ? "myField" : "theirField";
            $field = GetZone($fieldZone);
            foreach($field as $fi => $fObj) {
                if($fObj === null || $fObj->removed || $fObj->CardID !== "3tcs0axa03" || HasNoAbilities($fObj)) continue;
                $mantleMZ = $fieldZone . "-" . $fi;
                DecisionQueueController::AddDecision($targetController, "YESNO", "-", 1, tooltip:"Banish_Assassin's_Mantle_to_prevent_1_damage?");
                DecisionQueueController::AddDecision($targetController, "CUSTOM", "AssassinsMantlePrevent|$mantleMZ|$source|$target|$player|$amount", 1);
                return;
            }
        }
    }

    // Forged Scalemail (7lr2jiu66i): "If damage would be dealt to linked unit, you may banish Forged Scalemail. If you do, prevent 2 of that damage
    // and draw a card." The choice is the Scalemail controller's, so it is asked before any damage is applied (like Assassin's Mantle above) and the
    // damage resumes from ScalemailPrevent with the Scalemails already asked recorded, so each is offered once. Nothing is banished, prevented or drawn
    // until the answer.
    if($amount > 0 && is_array($scalemailAsked)) {
        foreach(GetLinkedCards($targetObj) as $scalemailObj) {
            if($scalemailObj->CardID !== "7lr2jiu66i" || HasNoAbilities($scalemailObj)) continue;
            $scalemailUID = intval($scalemailObj->UniqueID ?? 0);
            if($scalemailUID <= 0 || in_array($scalemailUID, $scalemailAsked, true)) continue;
            $scalemailController = intval($scalemailObj->Controller);
            $targetUID = intval(GetFieldObjectUniqueID($target, $player) ?? 0);
            $sourceUID = intval(GetFieldObjectUniqueID($source, $player) ?? 0);
            DecisionQueueController::AddDecision($scalemailController, "YESNO", "-", 1, tooltip:"Banish_Forged_Scalemail_to_prevent_2_damage_and_draw?");
            DecisionQueueController::AddDecision($scalemailController, "CUSTOM",
                "ScalemailPrevent|$scalemailUID|$source|$target|$player|$amount|$targetUID|$sourceUID|" . implode(",", array_merge($scalemailAsked, [$scalemailUID])), 1);
            return;
        }
    }

    // Siegeable domains: damage removes durability counters instead of adding Damage.
    // Destroyed when durability reaches 0. On Hit still triggers via the combat flow.
    if(IsSiegeable($targetObj)) {
        if($amount > 0) {
            $targetController = $targetObj->Controller ?? $player;
            // Iron Halo, Forcefield Node (8GTa6NS2RG): prevent 2 damage to another object you control.
            $targetField = GetField($targetController);
            foreach($targetField as $fieldObj) {
                if($fieldObj->removed || $fieldObj->CardID !== "8GTa6NS2RG" || HasNoAbilities($fieldObj)) continue;
                if($fieldObj->GetMzID() === $target) continue; // "another object"
                $amount -= min(2, $amount);
                if($amount <= 0) { QueueOnDealDamagePreventionIfNeeded($player, $target, $originalAmount, $amount, $targetObj); return; }
            }
            $currentDurability = GetCounterCount($targetObj, "durability");
            $toRemove = min($amount, $currentDurability);
            if($toRemove > 0) {
                RemoveCounters($targetController, $target, "durability", $toRemove);
            }
            RecordTrackedCombatDamageAmount($source, $target, $amount);
            $domainLethal = (GetCounterCount($targetObj, "durability") <= 0);
            if(function_exists('GATelemetryLogCombatEvent')) {
                $srcObj = GetZoneObject($source);
                GATelemetryLogCombatEvent([
                    'type' => 'damage_resolved',
                    'turn' => function_exists('GetTurnNumber') ? intval(GetTurnNumber()) : 0,
                    'sourceSeat' => intval($player),
                    'sourceCardId' => $srcObj !== null ? strval($srcObj->CardID) : '',
                    'targetSeat' => intval($targetController),
                    'targetCardId' => strval($targetObj->CardID),
                    'amount' => intval($amount),
                    'isCombat' => (DecisionQueueController::GetVariable("CombatAttacker") !== null),
                    'lethal' => $domainLethal,
                    'domain' => true,
                ]);
                GATelemetryBumpTurn(intval($player), 'damageDealt', intval($amount));
                GATelemetryBumpTurn(intval($targetController), 'damageTaken', intval($amount));
            }
            if($domainLethal) {
                // Keep mzID in the current combat perspective (attacker-context during combat damage),
                // matching normal lethal resolution paths.
                AllyDestroyed($player, $target);
            }
        }
        return;
    }

    // Potion Infusion: Frostbite — next water damage to this unit +4
    $frostbiteInfo = ResolveDamageSourceCardInfo($source, $player);
    $frostbiteSource = $frostbiteInfo['obj'];
    $frostbiteElement = $frostbiteSource !== null && ($frostbiteSource->Location ?? '') === 'Field'
        ? EffectiveCardElement($frostbiteSource) : CardElement($frostbiteInfo['cardID']);
    if(PropertyContains($frostbiteElement, "WATER")) {
        if(in_array("FROSTBITE_WATER_VULN", $targetObj->TurnEffects ?? [])) {
            $amount += 4;
            $targetObj->TurnEffects = array_values(array_filter($targetObj->TurnEffects, fn($e) => $e !== "FROSTBITE_WATER_VULN"));
        }
    }

    // Poisoned Dagger (0D6AfZyKXh): [CB] target takes +1 damage until EOT
    if($amount > 0 && in_array("0D6AfZyKXh-CURSED", $targetObj->TurnEffects ?? [])) {
        $amount += 1;
    }

    // Hexbound Blade (RfQhLQ539Z): Inherited Effect —
    // If damage would be dealt to this unit by an umbra element source,
    // that source deals that much damage plus 1 instead.
    if($amount > 0 && $targetObj !== null && PropertyContains(EffectiveCardType($targetObj), "CHAMPION")) {
        $targetController = $targetObj->Controller ?? $player;
        if(ChampionHasInLineage($targetController, "RfQhLQ539Z")) {
            $hexSourceObj = GetZoneObject($source);
            if($hexSourceObj !== null && EffectiveCardElement($hexSourceObj) === "UMBRA") {
                $amount += 1;
            }
        }
    }

    // Enfeebled Dagger (idpdon8f0h): [CB] source unit deals that much damage minus 3
    $sourceInfo2 = ResolveDamageSourceCardInfo($source, $player);
    $sourceObj2 = $sourceInfo2["obj"];
    if($sourceObj2 !== null && in_array("ENFEEBLED_DAGGER_REDUCE", $sourceObj2->TurnEffects ?? [])) {
        $amount = max(0, $amount - 3);
        if($amount <= 0) { QueueOnDealDamagePreventionIfNeeded($player, $target, $originalAmount, $amount, $targetObj); return; }
    }

    // Varuck, Smoldering Spire (IyM7IBCQeb): "Damage dealt by fire element sources you
    // control can't be prevented." If the source is fire element and the source's controller
    // has Varuck on the field, bypass all prevention effects → use DealUnpreventableDamage path.
    $sourceInfo = ResolveDamageSourceCardInfo($source, $player);
    $sourceObj = $sourceInfo["obj"];
    $sourceController = intval($sourceInfo["controller"] ?? $player);
    $isCombatContext = DecisionQueueController::GetVariable("CombatAttacker") !== null;

    // Capacitance X Psycho: non-combat damage from its controller's sources is
    // unpreventable, and an awake copy increases an exact-one instance to two.
    if(!$isCombatContext && $sourceInfo["cardID"] !== null) {
        $hasCapacitance = false;
        $hasAwakeCapacitance = false;
        foreach(GetField($sourceController) as $capObj) {
            if($capObj->removed || $capObj->CardID !== "FjklZcbjPV" || HasNoAbilities($capObj)) continue;
            $hasCapacitance = true;
            if(intval($capObj->Status ?? 0) === 2) $hasAwakeCapacitance = true;
        }
        if($hasCapacitance) {
            if(intval($amount) === 1 && $hasAwakeCapacitance) $amount = 2;
            DealUnpreventableDamage($player, $source, $target, $amount);
            return;
        }
    }
    if($sourceInfo["cardID"] !== null) {
        $sourceElement = $sourceObj !== null ? EffectiveCardElement($sourceObj) : CardElement($sourceInfo["cardID"]);
        if(PropertyContains($sourceElement, "FIRE")) {
            $sourceController = $sourceInfo["controller"] ?? $player;
            if(GlobalEffectCount($sourceController, "ecZsQQAYJJ") > 0) {
                DealUnpreventableDamage($player, $source, $target, $amount);
                return;
            }
            $scField = &GetField($sourceController);
            foreach($scField as $scObj) {
                if(!$scObj->removed && $scObj->CardID === "IyM7IBCQeb" && !HasNoAbilities($scObj)) {
                    // Fire source + Varuck present → unpreventable
                    DealUnpreventableDamage($player, $source, $target, $amount);
                    return;
                }
            }
        }
    }

    // Overwhelming Swing (aebjvwbciz): [Class Bonus][Level 2+] combat damage is unpreventable
    if($isCombatContext && $targetObj !== null && $targetObj->CardID === "peyG8Hfgqt"
        && !HasNoAbilities($targetObj) && IsClassBonusActive($targetObj->Controller, ["WARRIOR"])) {
        return;
    }
    if($isCombatContext) {
        $intentCards = GetIntentCards($player);
        foreach($intentCards as $intentMZ) {
            $intentObj = GetZoneObject($intentMZ);
            if($intentObj !== null && $intentObj->CardID === "aebjvwbciz"
                && IsClassBonusActive($player, explode(",", CardClasses("aebjvwbciz")))
                && PlayerLevel($player) >= 2) {
                DealUnpreventableDamage($player, $source, $target, $amount);
                return;
            }
        }
    }

    // Blazing Lunge (wewvlfkfp7): [CB] banished 2 fire cards in intent — combat damage is unpreventable
    if($isCombatContext) {
        $intentCards = GetIntentCards($player);
        foreach($intentCards as $intentMZ) {
            $intentObj = GetZoneObject($intentMZ);
            if($intentObj !== null && $intentObj->CardID === "wewvlfkfp7"
               && in_array("wewvlfkfp7_UNPREVENTABLE", $intentObj->TurnEffects ?? [])) {
                DealUnpreventableDamage($player, $source, $target, $amount);
                return;
            }
        }
    }

    // Piercing Aetherfuel (vo5q7letxz): champion's next Aetherwing attack is unpreventable
    if($isCombatContext) {
        $sourceObj = GetZoneObject($source);
        if($sourceObj !== null && in_array("PIERCING_AETHERFUEL", $sourceObj->TurnEffects ?? [])) {
            // Verify this is an Aetherwing attack (Aethercharge cards in intent)
            if(CountAetherchargesInIntent($player) > 0) {
                // Consume the effect (next attack only)
                $sourceObj->TurnEffects = array_values(array_diff($sourceObj->TurnEffects, ["PIERCING_AETHERFUEL"]));
                DealUnpreventableDamage($player, $source, $target, $amount);
                return;
            }
        }
    }

    // Suzaku's Command Shenju (5v598k3m1w-SHENJU): combat damage is unpreventable
    if($isCombatContext) {
        $sourceObj = GetZoneObject($source);
        if($sourceObj !== null && in_array("5v598k3m1w-SHENJU_ATTACK", $sourceObj->TurnEffects ?? [])) {
            DealUnpreventableDamage($player, $source, $target, $amount);
            return;
        }
    }

    // Penetrator Round (97n2jnltv5): [CB][Level 2+] combat damage is unpreventable
    if($isCombatContext) {
        $intentCards2 = GetIntentCards($player);
        foreach($intentCards2 as $intentMZ2) {
            $intentObj2 = GetZoneObject($intentMZ2);
            if($intentObj2 !== null && $intentObj2->CardID === "97n2jnltv5"
               && in_array("97n2jnltv5_UNPREVENTABLE", $intentObj2->TurnEffects ?? [])) {
                DealUnpreventableDamage($player, $source, $target, $amount);
                return;
            }
        }
    }

    // Covenant of Thorns (1vt1cn1tzg): if damage would be dealt to your champion,
    // that damage is dealt to the linked ally instead.
    if($amount > 0 && PropertyContains(EffectiveCardType($targetObj), "CHAMPION")) {
        $targetController = $targetObj->Controller ?? $player;
        global $playerID;
        $fieldZone = $targetController == $playerID ? "myField" : "theirField";
        $field = GetZone($fieldZone);
        foreach($field as $fieldObj) {
            if($fieldObj === null || $fieldObj->removed || $fieldObj->CardID !== "1vt1cn1tzg" || HasNoAbilities($fieldObj)) continue;
            $linkedAllyMZ = GetLinkedAllyMZ($targetController, $fieldObj);
            if($linkedAllyMZ === null) continue;
            $linkedObj = GetZoneObject($linkedAllyMZ);
            if($linkedObj === null || $linkedObj->removed || !PropertyContains(EffectiveCardType($linkedObj), "ALLY")) continue;
            // Preserve the original damage source/controller context while redirecting
            // the target through the normal DealDamage macro pipeline.
            DealDamage($player, $source, $linkedAllyMZ, $amount);
            return;
        }
    }

    // Iron Halo, Forcefield Node (8GTa6NS2RG): prevent 2 damage to another object you control.
    if($amount > 0) {
        $targetController = $targetObj->Controller ?? $player;
        $targetField = GetField($targetController);
        foreach($targetField as $fieldObj) {
            if($fieldObj === null || $fieldObj->removed || $fieldObj->CardID !== "8GTa6NS2RG" || HasNoAbilities($fieldObj)) continue;
            if($fieldObj->GetMzID() === $target) continue; // "another object"
            $amount -= min(2, $amount);
            if($amount <= 0) { QueueOnDealDamagePreventionIfNeeded($player, $target, $originalAmount, $amount, $targetObj); return; }
        }
    }

    // Deflecting Advantage (40TLLuE6oG): prevent next N damage from sources you don't control,
    // where N is stored in TurnEffect suffix.
    if($amount > 0) {
        foreach($targetObj->TurnEffects as $idx => $effect) {
            if(strpos($effect, "40TLLuE6oG_") !== 0) continue;
            $parts = explode("_", $effect);
            if(count($parts) < 3) continue;
            $owner = intval($parts[1]);
            $budget = intval($parts[2]);
            $sourceObj = GetZoneObject($source);
            $sourceController = ($sourceObj !== null && !$sourceObj->removed) ? intval($sourceObj->Controller ?? -1) : -1;
            if($sourceController === $owner) continue;
            $prevented = min($budget, $amount);
            $amount -= $prevented;
            $remaining = $budget - $prevented;
            if($remaining <= 0) {
                unset($targetObj->TurnEffects[$idx]);
                $targetObj->TurnEffects = array_values($targetObj->TurnEffects);
            } else {
                $targetObj->TurnEffects[$idx] = "40TLLuE6oG_" . $owner . "_" . $remaining;
            }
            if($amount <= 0) { QueueOnDealDamagePreventionIfNeeded($player, $target, $originalAmount, $amount, $targetObj); return; }
            break;
        }
    }

    // Ominous Shadow (gveirpdm44): prevent 3 of any damage dealt to it
    if($amount > 0 && $targetObj->CardID === "gveirpdm44" && !HasNoAbilities($targetObj)) {
        $amount -= 3;
        if($amount <= 0) { QueueOnDealDamagePreventionIfNeeded($player, $target, $originalAmount, $amount, $targetObj); return; }
    }

    // Simple Slime (Zxab4Vi0wx): prevent 3 of damage that would be dealt to it
    if($amount > 0 && $targetObj->CardID === "Zxab4Vi0wx" && !HasNoAbilities($targetObj)) {
        $amount -= 3;
        if($amount <= 0) { QueueOnDealDamagePreventionIfNeeded($player, $target, $originalAmount, $amount, $targetObj); return; }
    }

    // Jabberwocky, Calamity's Call (yicNKtzC3H): prevent all damage while no player controls Vorpal Sword (PIcB5KuuMd)
    if($amount > 0 && $targetObj->CardID === "yicNKtzC3H" && !HasNoAbilities($targetObj)) {
        if(!ZoneContainsCardID("myField", "PIcB5KuuMd") && !ZoneContainsCardID("theirField", "PIcB5KuuMd")) {
            QueueOnDealDamagePreventionIfNeeded($player, $target, $originalAmount, $amount, $targetObj); return; // All damage prevented
        }
    }

    // Froglet Footman (fbvt9rdhkj): prevent 1 damage while it has a buff counter
    if($amount > 0 && $targetObj->CardID === "fbvt9rdhkj" && !HasNoAbilities($targetObj)) {
        if(GetCounterCount($targetObj, "buff") > 0) {
            $amount -= 1;
            if($amount <= 0) { QueueOnDealDamagePreventionIfNeeded($player, $target, $originalAmount, $amount, $targetObj); return; }
        }
    }

    // Queen Piece (m69XrVkaVh): [Alice Bonus] prevent all damage while you control a Chessman Pawn ally
    if($amount > 0 && $targetObj->CardID === "m69XrVkaVh" && !HasNoAbilities($targetObj)) {
        $targetController = $targetObj->Controller ?? $player;
        if(IsAliceBonusActive($targetController)) {
            global $playerID;
            $pawnZone = $targetController == $playerID ? "myField" : "theirField";
            $pawnAllies = ZoneSearch($pawnZone, ["ALLY"], cardSubtypes: ["PAWN", "CHESSMAN"]);
            // Filter to only Chessman Pawn allies (both subtypes)
            $hasPawn = false;
            foreach($pawnAllies as $pMZ) {
                $pObj = GetZoneObject($pMZ);
                if($pObj !== null && PropertyContains(EffectiveCardSubtypes($pObj), "CHESSMAN")
                    && PropertyContains(EffectiveCardSubtypes($pObj), "PAWN")
                    && $pObj->GetMzID() !== $target) {
                    $hasPawn = true;
                    break;
                }
            }
            if($hasPawn) QueueOnDealDamagePreventionIfNeeded($player, $target, $originalAmount, $amount, $targetObj); return; // All damage prevented
        }
    }

    // Shangxiang, Fierce Princess (s2tzwv1uw3): if imbued, prevent 2 damage from non-norm sources
    if($amount > 0 && $targetObj->CardID === "s2tzwv1uw3" && !HasNoAbilities($targetObj)
       && in_array("IMBUED", $targetObj->TurnEffects)) {
        $shangxiangInfo = ResolveDamageSourceCardInfo($source, $player);
        $sourceObj = $shangxiangInfo['obj'];
        $sourceElement = $sourceObj !== null && ($sourceObj->Location ?? '') === 'Field'
            ? EffectiveCardElement($sourceObj) : CardElement($shangxiangInfo['cardID']);
        if($sourceElement !== null && !PropertyContains($sourceElement, "NORM")) {
            $amount -= 2;
            if($amount <= 0) { QueueOnDealDamagePreventionIfNeeded($player, $target, $originalAmount, $amount, $targetObj); return; }
        }
    }

    // Conduit of Seasons (nm77bnz4cc): prevent 2 damage while SC faces West
    if($amount > 0 && $targetObj->CardID === "nm77bnz4cc" && !HasNoAbilities($targetObj)) {
        $targetController = $targetObj->Controller ?? $player;
        if(GetShiftingCurrents($targetController) === "WEST") {
            $amount -= 2;
            if($amount <= 0) { QueueOnDealDamagePreventionIfNeeded($player, $target, $originalAmount, $amount, $targetObj); return; }
        }
    }

    // Bairui, Resplendent Barrier (sqGcyYocLW): protect your champion up to three times.
    if($amount > 0 && PropertyContains(EffectiveCardType($targetObj), "CHAMPION")) {
        $targetController = $targetObj->Controller ?? $player;
        global $playerID;
        $zone = $targetController == $playerID ? "myField" : "theirField";
        $field = GetZone($zone);
        foreach($field as $fi => $fieldObj) {
            if($fieldObj === null || $fieldObj->removed || $fieldObj->CardID !== "sqGcyYocLW" || HasNoAbilities($fieldObj)) continue;
            if(GetCounterCount($fieldObj, "charge") > 2) continue;
            $prevented = min(2, $amount);
            if($prevented <= 0) break;
            $amount -= $prevented;
            AddCounters($targetController, $zone . "-" . $fi, "charge", 1);
            if($amount <= 0) { QueueOnDealDamagePreventionIfNeeded($player, $target, $originalAmount, $amount, $targetObj); return; }
            break;
        }
    }

    // Floodward Sergeant (64xGWbG9Xf): prevent damage once per turn
    if($amount > 0 && $targetObj->CardID === "64xGWbG9Xf" && !HasNoAbilities($targetObj)
        && !in_array("64xGWbG9Xf", $targetObj->TurnEffects)) {
        $targetObj->TurnEffects[] = "64xGWbG9Xf";
        QueueOnDealDamagePreventionIfNeeded($player, $target, $originalAmount, $amount, $targetObj); return; // All damage prevented
    }

    if($targetObj->CardID==='mo8Invdjpe' && !HasNoAbilities($targetObj) && GADTRObjectProperty($targetObj,'preventDamage')>0) {
        $amount=max(0,$amount-1);
        if($amount===0) { QueueOnDealDamagePreventionIfNeeded($player,$target,$originalAmount,$amount,$targetObj); return; }
    }

    // Barrier Servant: prevent next damage if tagged with BARRIER_PREVENT_DAMAGE (one-time)
    if(in_array("BARRIER_PREVENT_DAMAGE", $targetObj->TurnEffects)) {
        $targetObj->TurnEffects = array_values(array_filter($targetObj->TurnEffects, fn($e) => $e !== "BARRIER_PREVENT_DAMAGE"));
        QueueOnDealDamagePreventionIfNeeded($player, $target, $originalAmount, $amount, $targetObj); return; // Damage fully prevented
    }

    // Veiled Gambit (hxdfyA0eP1): prevent next 4 damage until EOT
    foreach($targetObj->TurnEffects as $te) {
        if(strpos($te, "VEILED_GAMBIT_") === 0) {
            $preventAmount = intval(substr($te, strlen("VEILED_GAMBIT_")));
            $prevented = min($preventAmount, $amount);
            $amount -= $prevented;
            $remaining = $preventAmount - $prevented;
            $targetObj->TurnEffects = array_values(array_filter($targetObj->TurnEffects, fn($e) => $e !== $te));
            if($remaining > 0) {
                $targetObj->TurnEffects[] = "VEILED_GAMBIT_" . $remaining;
            }
            if($amount <= 0) { QueueOnDealDamagePreventionIfNeeded($player, $target, $originalAmount, $amount, $targetObj); return; }
            break;
        }
    }

    // Evasive Maneuvers (1n3gygojwk): prevent next 2 damage to target unit this turn
    foreach($targetObj->TurnEffects as $te) {
        if(strpos($te, "EVASIVE_MANEUVERS_") === 0) {
            $preventAmount = intval(substr($te, strlen("EVASIVE_MANEUVERS_")));
            $prevented = min($preventAmount, $amount);
            $amount -= $prevented;
            $remaining = $preventAmount - $prevented;
            $targetObj->TurnEffects = array_values(array_filter($targetObj->TurnEffects, fn($e) => $e !== $te));
            if($remaining > 0) {
                $targetObj->TurnEffects[] = "EVASIVE_MANEUVERS_" . $remaining;
            }
            if($amount <= 0) { QueueOnDealDamagePreventionIfNeeded($player, $target, $originalAmount, $amount, $targetObj); return; }
            break;
        }
    }

    // Diffusive Block (o7eanl1gxr): prevent next 2 damage to target unit this turn
    foreach($targetObj->TurnEffects as $te) {
        if(strpos($te, "DIFFUSIVE_BLOCK_") === 0) {
            $preventAmount = intval(substr($te, strlen("DIFFUSIVE_BLOCK_")));
            $prevented = min($preventAmount, $amount);
            $amount -= $prevented;
            $remaining = $preventAmount - $prevented;
            $targetObj->TurnEffects = array_values(array_filter($targetObj->TurnEffects, fn($e) => $e !== $te));
            if($remaining > 0) {
                $targetObj->TurnEffects[] = "DIFFUSIVE_BLOCK_" . $remaining;
            }
            if($amount <= 0) { QueueOnDealDamagePreventionIfNeeded($player, $target, $originalAmount, $amount, $targetObj); return; }
            break;
        }
    }

    // Imperial Countermeasure (HRPSt74B7g): prevent next 4 damage to target unit this turn.
    foreach($targetObj->TurnEffects as $te) {
        if(strpos($te, "IMPERIAL_COUNTERMEASURE_") === 0) {
            $preventAmount = intval(substr($te, strlen("IMPERIAL_COUNTERMEASURE_")));
            $prevented = min($preventAmount, $amount);
            $amount -= $prevented;
            $remaining = $preventAmount - $prevented;
            $targetObj->TurnEffects = array_values(array_filter($targetObj->TurnEffects, fn($e) => $e !== $te));
            if($remaining > 0) {
                $targetObj->TurnEffects[] = "IMPERIAL_COUNTERMEASURE_" . $remaining;
            }
            if($amount <= 0) { QueueOnDealDamagePreventionIfNeeded($player, $target, $originalAmount, $amount, $targetObj); return; }
            break;
        }
    }

    // Luster's Shroud (tizLamFGPS): prevent the next 3 damage to target unit this turn.
    foreach($targetObj->TurnEffects as $te) {
        if(strpos($te, "tizLamFGPS_") === 0) {
            $preventAmount = intval(substr($te, strlen("tizLamFGPS_")));
            $prevented = min($preventAmount, $amount);
            $amount -= $prevented;
            $remaining = $preventAmount - $prevented;
            $targetObj->TurnEffects = array_values(array_filter($targetObj->TurnEffects, fn($e) => $e !== $te));
            if($remaining > 0) {
                $targetObj->TurnEffects[] = "tizLamFGPS_" . $remaining;
            }
            if($amount <= 0) { QueueOnDealDamagePreventionIfNeeded($player, $target, $originalAmount, $amount, $targetObj); return; }
            break;
        }
    }

    // Alice Lineage Release (daip7s9ztd): prevent next 3 damage to each awake Chessman ally this turn
    foreach($targetObj->TurnEffects as $te) {
        if(strpos($te, "ALICE_LR_PREVENT_") === 0) {
            $preventAmount = intval(substr($te, strlen("ALICE_LR_PREVENT_")));
            $prevented = min($preventAmount, $amount);
            $amount -= $prevented;
            $remaining = $preventAmount - $prevented;
            $targetObj->TurnEffects = array_values(array_filter($targetObj->TurnEffects, fn($e) => $e !== $te));
            if($remaining > 0) {
                $targetObj->TurnEffects[] = "ALICE_LR_PREVENT_" . $remaining;
            }
            if($amount <= 0) { QueueOnDealDamagePreventionIfNeeded($player, $target, $originalAmount, $amount, $targetObj); return; }
            break;
        }
    }

    // Golden Bishop (s4oelWMRJE): prevent next 2 damage to target Chessman unit this turn
    if(in_array("GOLDEN_BISHOP_PREVENT_2", $targetObj->TurnEffects)) {
        $prevented = min(2, $amount);
        $amount -= $prevented;
        $targetObj->TurnEffects = array_values(array_filter($targetObj->TurnEffects, fn($e) => $e !== "GOLDEN_BISHOP_PREVENT_2"));
        if($amount <= 0) { QueueOnDealDamagePreventionIfNeeded($player, $target, $originalAmount, $amount, $targetObj); return; }
    }

    // Pang Tong, Young Phoenix (0mz09ojy0t): prevent all but 3 damage when hand count == memory count
    if($targetObj->CardID === "0mz09ojy0t" && !HasNoAbilities($targetObj) && $amount > 3) {
        $ptController = $targetObj->Controller ?? $player;
        // GetHand/GetMemory take the player directly; the old "myHand"/"theirHand" pick assumed the viewer was player 1 and compared the wrong player's zones on player 2's turn.
        $handCount = count(array_filter(GetHand($ptController), fn($c) => !$c->removed));
        $memCount = count(array_filter(GetMemory($ptController), fn($c) => !$c->removed));
        if($handCount === $memCount) {
            $amount = 3;
        }
    }

    // Fleeting Guard (2la6uk1qvl): prevent X damage where X = caster's ephemeral object count + 1
    foreach($targetObj->TurnEffects as $te) {
        if(strpos($te, "FLEETING_GUARD_") === 0) {
            $caster = intval(substr($te, strlen("FLEETING_GUARD_")));
            $prevention = CountEphemeralObjects($caster) + 1;
            $amount -= $prevention;
            if($amount <= 0) { QueueOnDealDamagePreventionIfNeeded($player, $target, $originalAmount, $amount, $targetObj); return; }
            break;
        }
    }

    // Hua Xiong, Insurgent's Fang (TvugEkGGVd): prevent next 2 damage to target unit this turn
    if(in_array("HUA_XIONG_PREVENT_2", $targetObj->TurnEffects)) {
        $prevented = min(2, $amount);
        $amount -= $prevented;
        $targetObj->TurnEffects = array_values(array_filter($targetObj->TurnEffects, fn($e) => $e !== "HUA_XIONG_PREVENT_2"));
        if($amount <= 0) { QueueOnDealDamagePreventionIfNeeded($player, $target, $originalAmount, $amount, $targetObj); return; }
    }

    // Nascent Barrier (6bc3ogf0o8): prevent up to N damage to champion (encoded as NASCENT_BARRIER_N)
    if(PropertyContains(EffectiveCardType($targetObj), "CHAMPION")) {
        // Water Barrier (xWJND68I8X): prevent all but 1 of next damage to champion
        if(in_array("WATER_BARRIER", $targetObj->TurnEffects) && $amount > 1) {
            $amount = 1;
            $targetObj->TurnEffects = array_values(array_filter($targetObj->TurnEffects, fn($e) => $e !== "WATER_BARRIER"));
        }
        // Return to the Depths [Ciel Bonus] (fNlJ0MaxiI): prevent all but 1; if 3+ prevented, may banish GY with omen
        if(in_array("RETURN_TO_DEPTHS_CIEL", $targetObj->TurnEffects) && $amount > 1) {
            $prevented = $amount - 1;
            $amount = 1;
            $targetObj->TurnEffects = array_values(array_filter($targetObj->TurnEffects, fn($e) => $e !== "RETURN_TO_DEPTHS_CIEL"));
            if($prevented >= 3) {
                $targetPlayer = $targetObj->Controller;
                $gyTargets = ZoneSearch("myGraveyard", forPlayer: $targetPlayer);
                if(!empty($gyTargets)) {
                    $gyStr = implode("&", $gyTargets);
                    DecisionQueueController::AddDecision($targetPlayer, "MZMAYCHOOSE", $gyStr, 1, tooltip:"Banish_from_GY_with_omen_counter?_(Return_to_the_Depths)");
                    DecisionQueueController::AddDecision($targetPlayer, "CUSTOM", "ReturnToDepthsOmen", 1);
                }
            }
        }
        // Searing Rebuke (hdvpug4d5m): prevent the next 3 damage to your champion; [Class Bonus] whenever damage is prevented this
        // way, deal 3 damage to target champion you don't control.
        if(in_array("SEARING_REBUKE_3", $targetObj->TurnEffects)) {
            $rebukePrevented = min(3, $amount);
            $amount -= $rebukePrevented;
            $rebukeCB = in_array("SEARING_REBUKE_CB", $targetObj->TurnEffects);
            $targetObj->TurnEffects = array_values(array_filter($targetObj->TurnEffects, fn($e) => $e !== "SEARING_REBUKE_3" && $e !== "SEARING_REBUKE_CB"));
            if($rebukePrevented > 0 && $rebukeCB) {
                $rebukeOpponent = ($targetObj->Controller == 1) ? 2 : 1;
                DealChampionDamage($rebukeOpponent, 3, $targetObj->Controller);
            }
        }
        foreach($targetObj->TurnEffects as $te) {
            if(strpos($te, "NASCENT_BARRIER_") === 0) {
                $preventAmount = intval(substr($te, strlen("NASCENT_BARRIER_")));
                $prevented = min($preventAmount, $amount);
                $amount -= $prevented;
                $targetObj->TurnEffects = array_values(array_filter($targetObj->TurnEffects, fn($e) => $e !== $te));
                break;
            }
        }
        // Calming Breeze (XgJ72Ot13P): if 3 or less damage, prevent it entirely
        if($amount > 0 && $amount <= 3 && in_array("CALMING_BREEZE", $targetObj->TurnEffects)) {
            $amount = 0;
        }
        // Righteous Retribution (TO9qqKHakv): prevent up to 5 of next damage, store prevented for power boost
        foreach($targetObj->TurnEffects as $rrIdx => $rrEffect) {
            if(strpos($rrEffect, "RIGHTEOUS_RETRIBUTION_") === 0) {
                $rrBudget = intval(substr($rrEffect, strlen("RIGHTEOUS_RETRIBUTION_")));
                $rrPrevented = min($rrBudget, $amount);
                $amount -= $rrPrevented;
                unset($targetObj->TurnEffects[$rrIdx]);
                $targetObj->TurnEffects = array_values($targetObj->TurnEffects);
                if($rrPrevented > 0) {
                    if(!is_array($targetObj->Counters)) $targetObj->Counters = [];
                    $targetObj->Counters['retribution_power'] = $rrPrevented;
                }
                break;
            }
        }
        foreach($targetObj->TurnEffects as $vrIdx => $vrEffect) {
            if(strpos($vrEffect, "VAINGLORY_RETRIBUTION_") !== 0) continue;
            $vrBudget = intval(substr($vrEffect, strlen("VAINGLORY_RETRIBUTION_")));
            if($amount > $vrBudget) break;
            $vrPrevented = $amount;
            $amount = 0;
            unset($targetObj->TurnEffects[$vrIdx]);
            $targetObj->TurnEffects = array_values($targetObj->TurnEffects);
            if($vrPrevented > 0) {
                if(!is_array($targetObj->Counters)) $targetObj->Counters = [];
                $targetObj->Counters["vainglory_power"] = intval($targetObj->Counters["vainglory_power"] ?? 0) + $vrPrevented;
                if(!in_array("VAINGLORY_NEXT_TURN", $targetObj->TurnEffects)) {
                    $targetObj->TurnEffects[] = "VAINGLORY_NEXT_TURN";
                }
            }
            break;
        }
        if($amount <= 0) { QueueOnDealDamagePreventionIfNeeded($player, $target, $originalAmount, $amount, $targetObj); return; }
    }

    // Storm of Thorns (39i1f0ht2t): prevent 1 damage to units you control this turn;
    // if the damage source is a unit, deal 1 damage to that source.
    static $stormOfThornsGuard = false;
    if(!$stormOfThornsGuard && $amount > 0) {
        $targetController = $targetObj->Controller ?? $player;
        $isUnit = PropertyContains(EffectiveCardType($targetObj), "ALLY") || PropertyContains(EffectiveCardType($targetObj), "CHAMPION");
        if($isUnit && GlobalEffectCount($targetController, "39i1f0ht2t") > 0) {
            $amount -= 1;
            // Reflect: if source is a unit on the field, deal 1 damage back
            $sourceObj = GetZoneObject($source);
            if($sourceObj !== null && !$sourceObj->removed) {
                $sourceType = EffectiveCardType($sourceObj);
                if(PropertyContains($sourceType, "ALLY") || PropertyContains($sourceType, "CHAMPION")) {
                    $stormOfThornsGuard = true;
                    DealDamage($targetController == 1 ? 2 : 1, $target, $source, 1);
                    $stormOfThornsGuard = false;
                }
            }
            if($amount <= 0) { QueueOnDealDamagePreventionIfNeeded($player, $target, $originalAmount, $amount, $targetObj); return; }
        }
    }

    // Protective Fractal: prevent 1 damage per effect
    $protectivePrevention = GetProtectiveFractalPrevention($targetObj);
    if($protectivePrevention > 0) {
        $amount -= 1;
        $targetObj->TurnEffects = array_values(array_filter($targetObj->TurnEffects, fn($e) => $e !== "1lw9n0wpbh"));
        if($amount <= 0) { QueueOnDealDamagePreventionIfNeeded($player, $target, $originalAmount, $amount, $targetObj); return; } // All damage prevented
    }

    // Linked Shield damage prevention (Unit Link items)
    if($amount > 0) {
        $linkedCards = GetLinkedCards($targetObj);
        foreach($linkedCards as $linkedObj) {
            if(HasNoAbilities($linkedObj)) continue;
            switch($linkedObj->CardID) {
                case "y208kkz07n": // Vaporjet Shield: [CB] prevent 1 damage to linked unit
                    if(IsClassBonusActive($linkedObj->Controller, ["GUARDIAN"])) {
                        $amount -= 1;
                    }
                    break;
                case "zadf9q1vk8": // Prototype Shield: [CB] prevent 3 while linked unit is attacking
                    if(IsClassBonusActive($linkedObj->Controller, ["GUARDIAN"])) {
                        // CombatAttacker is stored from the attacker's perspective, so comparing it with $target missed the damage a retaliating defender deals (the card says it is prevented too); compare unique ids.
                        $combatAttackerUID = intval(DecisionQueueController::GetVariable("CombatAttackerUniqueID") ?? "0");
                        if($combatAttackerUID > 0 && intval($targetObj->UniqueID ?? 0) === $combatAttackerUID) {
                            $amount -= 3;
                        }
                    }
                    break;
                case "7lr2jiu66i": // Forged Scalemail: the optional banish/prevent/draw is offered before damage (ScalemailPrevent)
                    break;
                case "labt8hvoww": // Shield of Parvati: prevent 2 and sacrifice
                    {
                        $amount -= min(2, $amount);
                        $shieldController = $linkedObj->Controller;
                        $linkedMZ = $linkedObj->GetMzID();
                        MZMove($shieldController, NormalizeMZForPlayerPerspective($shieldController, $linkedMZ), "myGraveyard");
                        DecisionQueueController::CleanupRemovedCards();
                    }
                    break;
                case "l2ipxnctse": // Protective Helm: prevent 1 damage from distant source
                    {
                        $phSourceObj = GetZoneObject($source);
                        if($phSourceObj !== null && IsDistant($phSourceObj)) {
                            $amount -= 1;
                        }
                    }
                    break;
            }
        }
        if($amount <= 0) { QueueOnDealDamagePreventionIfNeeded($player, $target, $originalAmount, $amount, $targetObj); return; }
    }

    // Enthralling Visage (ycwz9gv4vm): prevent 2 damage, banish target graveyard card
    if($amount > 0) {
        foreach($targetObj->TurnEffects as $idx => $effect) {
            if(strpos($effect, "ycwz_") === 0) {
                $evParts = explode("_", substr($effect, 5));
                $evOwner = intval($evParts[0]);
                $evCardID = $evParts[1];
                $budget = 2;
                $prevented = min($budget, $amount);
                $amount -= $prevented;
                unset($targetObj->TurnEffects[$idx]);
                $targetObj->TurnEffects = array_values($targetObj->TurnEffects);
                if($prevented > 0) {
                    global $playerID;
                    $gravZone = ($evOwner == $playerID) ? "myGraveyard" : "theirGraveyard";
                    $gravCards = GetZone($gravZone);
                    for($gi = count($gravCards) - 1; $gi >= 0; --$gi) {
                        if(!$gravCards[$gi]->removed && $gravCards[$gi]->CardID === $evCardID) {
                            MZMove($evOwner, NormalizeMZForPlayerPerspective($evOwner, $gravZone . "-" . $gi), "myBanish");
                            break;
                        }
                    }
                }
                break;
            }
        }
        if($amount <= 0) { QueueOnDealDamagePreventionIfNeeded($player, $target, $originalAmount, $amount, $targetObj); return; }
    }

    $amount = GACBLPreventDamage($player, $source, $targetObj, $amount);
    if($amount <= 0) { QueueOnDealDamagePreventionIfNeeded($player, $target, $originalAmount, $amount, $targetObj); return; }

    // PREVENT_ALL_N: prevent up to N of any damage this turn (Guarded Dissipation)
    if($amount > 0) {
        foreach($targetObj->TurnEffects as $idx => $effect) {
            if(strpos($effect, "PREVENT_ALL_") === 0) {
                $budget = intval(substr($effect, 12));
                $prevented = min($budget, $amount);
                $amount -= $prevented;
                $remaining = $budget - $prevented;
                if($remaining <= 0) {
                    unset($targetObj->TurnEffects[$idx]);
                    $targetObj->TurnEffects = array_values($targetObj->TurnEffects);
                } else {
                    $targetObj->TurnEffects[$idx] = "PREVENT_ALL_" . $remaining;
                }
                break;
            }
        }
        if($amount <= 0) { QueueOnDealDamagePreventionIfNeeded($player, $target, $originalAmount, $amount, $targetObj); return; }
    }

    // Crystallized Anthem (XfAJlQt9hH): prevent up to 2 damage to each unit this turn,
    // and when damage is prevented this way, put 2 sheen on caster's Fractured Memories.
    if($amount > 0) {
        foreach($targetObj->TurnEffects as $idx => $effect) {
            if(strpos($effect, "CRYSTALLIZED_ANTHEM_") === 0) {
                $budget = intval(substr($effect, strlen("CRYSTALLIZED_ANTHEM_")));
                $prevented = min($budget, $amount);
                $amount -= $prevented;
                $remaining = $budget - $prevented;
                if($remaining <= 0) {
                    unset($targetObj->TurnEffects[$idx]);
                    $targetObj->TurnEffects = array_values($targetObj->TurnEffects);
                } else {
                    $targetObj->TurnEffects[$idx] = "CRYSTALLIZED_ANTHEM_" . $remaining;
                }
                if($prevented > 0) {
                    // Put 2 sheen on the caster's Fractured Memories
                    $casterPlayer = $targetObj->Controller ?? $player;
                    AddSheenToMastery($casterPlayer, 2);
                }
                break;
            }
        }
        if($amount <= 0) { QueueOnDealDamagePreventionIfNeeded($player, $target, $originalAmount, $amount, $targetObj); return; }
    }

    // Hector, Praetorian Guard (AsDKTmP3kp): [Class Bonus] if damage would be dealt to one or more non-token neos element units you control, prevent X of that damage
    // where X is the amount of tokens you control. Apply this replacement effect only once per turn.
    if($amount > 0 && (PropertyContains(EffectiveCardType($targetObj), "ALLY") || PropertyContains(EffectiveCardType($targetObj), "CHAMPION"))
       && !PropertyContains(EffectiveCardType($targetObj), "TOKEN") && EffectiveCardElement($targetObj) === "NEOS") {
        $hcController = $targetObj->Controller ?? $player;
        foreach(GetField($hcController) as $hcObj) {
            if($hcObj === null || $hcObj->removed || $hcObj->CardID !== "AsDKTmP3kp" || HasNoAbilities($hcObj)) continue;
            if(in_array("AsDKTmP3kp_USED", $hcObj->TurnEffects ?? [])) break;
            if(!IsClassBonusActive($hcController, ["GUARDIAN"])) break;
            $hcTokens = 0;
            foreach(GetField($hcController) as $hcToken) {
                if($hcToken !== null && !$hcToken->removed && PropertyContains(EffectiveCardType($hcToken), "TOKEN")) ++$hcTokens;
            }
            if($hcTokens <= 0) break;
            $hcObj->TurnEffects[] = "AsDKTmP3kp_USED";
            $amount -= min($amount, $hcTokens);
            break;
        }
        if($amount <= 0) { QueueOnDealDamagePreventionIfNeeded($player, $target, $originalAmount, $amount, $targetObj); return; }
    }

    // Radiant Repudiation (RO2CcBrILQ): prevent up to N damage to this neos unit,
    // and when damage is prevented this way, deal 2 damage to stored target.
    if($amount > 0) {
        foreach($targetObj->TurnEffects as $idx => $effect) {
            if(strpos($effect, "RADIANT_REPUDIATION_") === 0) {
                $budget = intval(substr($effect, strlen("RADIANT_REPUDIATION_")));
                $prevented = min($budget, $amount);
                $amount -= $prevented;
                $remaining = $budget - $prevented;
                if($remaining <= 0) {
                    unset($targetObj->TurnEffects[$idx]);
                    $targetObj->TurnEffects = array_values($targetObj->TurnEffects);
                } else {
                    $targetObj->TurnEffects[$idx] = "RADIANT_REPUDIATION_" . $remaining;
                }
                if($prevented > 0 && isset($targetObj->Counters['_radiantCaster'])) {
                    QueueTriggeredAbility(intval($targetObj->Counters['_radiantCaster']), 'RO2CcBrILQ', 'DTR_EVENT', ['dtrEventMacro'=>'GrantedAbility','dtrEventUID'=>'0']);
                } elseif($prevented > 0 && isset($targetObj->Counters['_radiantTargetUID'])) {
                    // Find the stored target by UniqueID on either field (the zone name depends on which seat is resolving).
                    $rtUID = intval($targetObj->Counters['_radiantTargetUID']);
                    foreach(["myField", "theirField"] as $rtZone) {
                        foreach(GetZone($rtZone) as $rtIdx => $rtCandidate) {
                            if($rtCandidate === null || $rtCandidate->removed || intval($rtCandidate->UniqueID ?? 0) !== $rtUID) continue;
                            $rtMZ = $rtZone . "-" . $rtIdx;
                            DealDamage($rtCandidate->Controller ?? $player, $target, $rtMZ, 2);
                            break 2;
                        }
                    }
                }
                break;
            }
        }
        if($amount <= 0) { QueueOnDealDamagePreventionIfNeeded($player, $target, $originalAmount, $amount, $targetObj); return; }
    }

    // Flash Grenade (isxy5lh23q): prevent 3 damage to each distant unit you control this turn
    if($amount > 0) {
        $targetController = $targetObj->Controller ?? $player;
        $targetType = EffectiveCardType($targetObj);
        if((PropertyContains($targetType, "ALLY") || PropertyContains($targetType, "CHAMPION"))
            && IsDistant($targetObj)) {
            $prevented = min($amount, 3 * GlobalEffectCount($targetController, "isxy5lh23q"));
            $amount -= $prevented;
        }
        if($amount <= 0) { QueueOnDealDamagePreventionIfNeeded($player, $target, $originalAmount, $amount, $targetObj); return; }
    }

    // PREVENT_NONCOMBAT_N: prevent up to N non-combat damage this turn (Dodge Roll)
    $isCombat = IsCombatDamageFrom($source);
    if(!$isCombat && $amount > 0 && $targetObj->CardID === "ifmmvbm26h" && !HasNoAbilities($targetObj)) {
        if(IsClassBonusActive($targetObj->Controller ?? $player, ["CLERIC", "WARRIOR"])) {
            $amount = max(0, $amount - 2);
        }
        if($amount <= 0) { QueueOnDealDamagePreventionIfNeeded($player, $target, $originalAmount, $amount, $targetObj); return; }
    }
    // Safeguard Amulet (yj2rJBREH8): prevent up to 4 non-combat damage to champion (one-time).
    if(!$isCombat && $amount > 0 && PropertyContains(EffectiveCardType($targetObj), "CHAMPION")) {
        if(in_array("yj2rJBREH8", $targetObj->TurnEffects ?? [])) {
            $prevented = min(4, $amount);
            $amount -= $prevented;
            $targetObj->TurnEffects = array_values(array_filter($targetObj->TurnEffects, fn($e) => $e !== "yj2rJBREH8"));
        }
        if($amount <= 0) { QueueOnDealDamagePreventionIfNeeded($player, $target, $originalAmount, $amount, $targetObj); return; }
    }
    if(!$isCombat && $amount > 0) {
        foreach($targetObj->TurnEffects as $idx => $effect) {
            if(strpos($effect, "PREVENT_NONCOMBAT_") === 0) {
                $budget = intval(substr($effect, 18));
                $prevented = min($budget, $amount);
                $amount -= $prevented;
                $remaining = $budget - $prevented;
                if($remaining <= 0) {
                    unset($targetObj->TurnEffects[$idx]);
                    $targetObj->TurnEffects = array_values($targetObj->TurnEffects);
                } else {
                    $targetObj->TurnEffects[$idx] = "PREVENT_NONCOMBAT_" . $remaining;
                }
                break;
            }
        }
        if($amount <= 0) { QueueOnDealDamagePreventionIfNeeded($player, $target, $originalAmount, $amount, $targetObj); return; }
    }

    // PREVENT_COMBAT_N: prevent up to N combat damage this turn (Deflecting Edge)
    if($isCombat && $amount > 0) {
        foreach($targetObj->TurnEffects as $idx => $effect) {
            if(strpos($effect, "PREVENT_COMBAT_") === 0) {
                $budget = intval(substr($effect, 15));
                $prevented = min($budget, $amount);
                $amount -= $prevented;
                $remaining = $budget - $prevented;
                if($remaining <= 0) {
                    unset($targetObj->TurnEffects[$idx]);
                    $targetObj->TurnEffects = array_values($targetObj->TurnEffects);
                } else {
                    $targetObj->TurnEffects[$idx] = "PREVENT_COMBAT_" . $remaining;
                }
                break;
            }
        }
        if($amount <= 0) { QueueOnDealDamagePreventionIfNeeded($player, $target, $originalAmount, $amount, $targetObj); return; }
    }

    // PREVENT_EXACT_N: prevent damage only if exactly N (Perfect Repulsion), then draw a card
    if($amount > 0) {
        foreach($targetObj->TurnEffects as $idx => $effect) {
            if(strpos($effect, "PREVENT_EXACT_") === 0) {
                $exactAmount = intval(substr($effect, 14));
                if($amount === $exactAmount) {
                    $amount = 0;
                    unset($targetObj->TurnEffects[$idx]);
                    $targetObj->TurnEffects = array_values($targetObj->TurnEffects);
                    $controller = $targetObj->Controller;
                    Draw($controller, 1);
                }
                break;
            }
        }
        if($amount <= 0) { QueueOnDealDamagePreventionIfNeeded($player, $target, $originalAmount, $amount, $targetObj); return; }
    }

    // Champion-only prevention effects
    $isChampion = PropertyContains(EffectiveCardType($targetObj), "CHAMPION");
    if($isChampion && $amount > 0) {
        // SURGE_PROTECTOR_SHIELD: prevent all champion damage and sacrifice the tagged shield
        $controller = $targetObj->Controller;
        $shieldField = GetField($controller);
        global $playerID;
        foreach($shieldField as $si => $sObj) {
            if($sObj === null || $sObj->removed) continue;
            if(in_array("SURGE_PROTECTOR_SHIELD", $sObj->TurnEffects ?? [])) {
                $amount = 0;
                MZMove($controller, "myField-" . $si, "myGraveyard");
                DecisionQueueController::CleanupRemovedCards();
                return;
            }
        }
        // PREVENT_CHAMP_ENLIGHTEN: prevent all of next damage to champion; gain enlighten = amount prevented (Spellshield: Arcane)
        if(in_array("PREVENT_CHAMP_ENLIGHTEN", $targetObj->TurnEffects)) {
            $prevented = $amount;
            $amount = 0;
            $targetObj->TurnEffects = array_values(array_filter($targetObj->TurnEffects, fn($e) => $e !== "PREVENT_CHAMP_ENLIGHTEN"));
            AddCounters($targetObj->Controller, $target, "enlighten", $prevented);
            return;
        }
        // PREVENT_CHAMP_EXIA_RECOVER: prevent all of next damage to champion; recover the amount prevented.
        if(in_array("PREVENT_CHAMP_EXIA_RECOVER", $targetObj->TurnEffects)) {
            $prevented = $amount;
            $amount = 0;
            $targetObj->TurnEffects = array_values(array_filter($targetObj->TurnEffects, fn($e) => $e !== "PREVENT_CHAMP_EXIA_RECOVER"));
            if($prevented > 0) RecoverChampion($targetObj->Controller, $prevented);
            return;
        }
        $amount = ApplyCrystallizedDestinyPrevention($target, $amount);
        if($amount <= 0) { QueueOnDealDamagePreventionIfNeeded($player, $target, $originalAmount, $amount, $targetObj); return; }
        // PREVENT_CHAMP_MILL: prevent all of next damage to champion; mill X where X = amount prevented (Hailstorm Guard)
        if(in_array("PREVENT_CHAMP_MILL", $targetObj->TurnEffects)) {
            $prevented = $amount;
            $amount = 0;
            $targetObj->TurnEffects = array_values(array_filter($targetObj->TurnEffects, fn($e) => $e !== "PREVENT_CHAMP_MILL"));
            if($prevented > 0) {
                global $playerID;
                $deckRef = intval($targetObj->Controller) === intval($playerID) ? "myDeck" : "theirDeck";
                $graveyardRef = intval($targetObj->Controller) === intval($playerID) ? "myGraveyard" : "theirGraveyard";
                MillCards($playerID, $deckRef, $graveyardRef, $prevented);
            }
            return;
        }
        // PREVENT_CHAMP_ASTRA_GLIMPSE: prevent all of next damage to champion; Glimpse X where X = amount prevented (Spellshield: Astra)
        if(in_array("PREVENT_CHAMP_ASTRA_GLIMPSE", $targetObj->TurnEffects)) {
            $prevented = $amount;
            $amount = 0;
            $targetObj->TurnEffects = array_values(array_filter($targetObj->TurnEffects, fn($e) => $e !== "PREVENT_CHAMP_ASTRA_GLIMPSE"));
            if($prevented > 0) {
                Glimpse($targetObj->Controller, $prevented);
            }
            return;
        }
        // PREVENT_CHAMP_WIND_BUFF: prevent all of next damage to champion; if 3+ prevented, buff an ally (Spellshield: Wind)
        if(in_array("PREVENT_CHAMP_WIND_BUFF", $targetObj->TurnEffects)) {
            $prevented = $amount;
            $amount = 0;
            $targetObj->TurnEffects = array_values(array_filter($targetObj->TurnEffects, fn($e) => $e !== "PREVENT_CHAMP_WIND_BUFF"));
            if($prevented >= 3) {
                $controller = $targetObj->Controller;
                global $playerID;
                $fieldZone = $controller == $playerID ? "myField" : "theirField";
                $allies = ZoneSearch($fieldZone, ["ALLY"]);
                if(!empty($allies)) {
                    DecisionQueueController::AddDecision($controller, "MZCHOOSE", implode("&", $allies), 1, tooltip:"Put_a_buff_counter_on_an_ally");
                    DecisionQueueController::AddDecision($controller, "CUSTOM", "SpellshieldWindBuff", 1);
                }
            }
            return;
        }
        // PREVENT_CHAMP_TERA_PRESERVE: prevent all damage to champion; reveal X from deck, put into material deck preserved
        // (Spellshield: Tera)
        if(in_array("PREVENT_CHAMP_TERA_PRESERVE", $targetObj->TurnEffects)) {
            $prevented = $amount;
            $amount = 0;
            $targetObj->TurnEffects = array_values(array_filter($targetObj->TurnEffects, fn($e) => $e !== "PREVENT_CHAMP_TERA_PRESERVE"));
            if($prevented > 0) {
                $controller = $targetObj->Controller;
                global $playerID;
                $deckRef = $controller == $playerID ? "myDeck" : "theirDeck";
                $deck = GetZone($deckRef);
                $revealCount = min($prevented, count($deck));
                $revealIDs = [];
                for($ri = 0; $ri < $revealCount; ++$ri) {
                    if(!$deck[$ri]->removed) {
                        $revealIDs[] = $deck[$ri]->CardID;
                    }
                }
                if(!empty($revealIDs)) {
                    SetFlashMessage('REVEAL:' . implode('|', $revealIDs));
                }
                // Move top $revealCount cards from deck to material deck (preserved)
                // MZMoveTopOfZone, not a loop of MZMove($controller, "myDeck-0", ...) with a $deckZone[0] read: MZMove only
                // flags the slot removed, so "myDeck-0" (and $deckZone[0]) kept resolving to the same removed slot and only the
                // first card was ever moved/marked preserved however much damage was prevented.
                for($ri = 0; $ri < $revealCount; ++$ri) {
                    $movedObj = MZMoveTopOfZone($controller, "myDeck", "myMaterial");
                    if($movedObj === null) break;
                    MarkCardIDPreserved($movedObj->CardID);
                }
            }
            return;
        }
        // PREVENT_BY_NAME_*: prevent damage from any source whose CardID matches the named card
        // (Crimson Prescience)
        foreach($targetObj->TurnEffects as $idx => $effect) {
            if(strpos($effect, "PREVENT_BY_NAME_") === 0) {
                $namedCardID = substr($effect, 16);
                $sourceObj = GetZoneObject($source);
                if($sourceObj !== null && $sourceObj->CardID === $namedCardID) {
                    $amount = 0;
                    return;
                }
            }
        }
        // KoF3AMSlUe-N: prevent up to N damage to champion for each damage instance this turn (Veiling Breeze)
        foreach($targetObj->TurnEffects as $effect) {
            if(strpos($effect, "KoF3AMSlUe-") === 0) {
                $budget = intval(substr($effect, strlen("KoF3AMSlUe-")));
                if($budget <= 0) continue;
                $prevented = min($budget, $amount);
                $amount -= $prevented;
                if($amount <= 0) break;
            }
        }
        // PREVENT_CHAMP_N: prevent up to N damage to champion this turn (legacy pattern)
        foreach($targetObj->TurnEffects as $idx => $effect) {
            if(strpos($effect, "PREVENT_CHAMP_") === 0 && strpos($effect, "PREVENT_CHAMP_ENLIGHTEN") !== 0 && strpos($effect, "PREVENT_CHAMP_WIND_BUFF") !== 0 && strpos($effect, "PREVENT_CHAMP_ASTRA_GLIMPSE") !== 0 && strpos($effect, "PREVENT_CHAMP_TERA_PRESERVE") !== 0) {
                $budget = intval(substr($effect, 14));
                $prevented = min($budget, $amount);
                $amount -= $prevented;
                $remaining = $budget - $prevented;
                if($remaining <= 0) {
                    unset($targetObj->TurnEffects[$idx]);
                    $targetObj->TurnEffects = array_values($targetObj->TurnEffects);
                } else {
                    $targetObj->TurnEffects[$idx] = "PREVENT_CHAMP_" . $remaining;
                }
                break;
            }
        }
        if($amount <= 0) { QueueOnDealDamagePreventionIfNeeded($player, $target, $originalAmount, $amount, $targetObj); return; }
    }

    // Intangible Geist (Zu53izIFTX): CB prevent all combat damage
    if($targetObj->CardID === "Zu53izIFTX") {
        $combatAttacker = DecisionQueueController::GetVariable("CombatAttacker");
        if($combatAttacker !== null && IsClassBonusActive($targetObj->Controller, CardClasses("Zu53izIFTX"))) {
            QueueOnDealDamagePreventionIfNeeded($player, $target, $originalAmount, $amount, $targetObj); return; // Combat damage prevented
        }
    }

    // Morgan, Soul Guide (ka5av43ehj): [Level 1+] prevent all non-combat damage to Morgan
    if($targetObj->CardID === "ka5av43ehj" && !$isCombat) {
        $targetController = $targetObj->Controller ?? $player;
        if(PlayerLevel($targetController) >= 1) {
            QueueOnDealDamagePreventionIfNeeded($player, $target, $originalAmount, $amount, $targetObj); return; // Non-combat damage prevented
        }
    }
    // Ethereal Slime (n06zlhihka): [Level 5+] prevent all non-combat damage.
    if($targetObj->CardID === "n06zlhihka" && !$isCombat && !HasNoAbilities($targetObj)) {
        $targetController = $targetObj->Controller ?? $player;
        if(PlayerLevel($targetController) >= 5) {
            return;
        }
    }

    if (!$isCombat && $amount > 0 && $targetObj->CardID !== "5k1vt1cn1t") {
        $targetController = $targetObj->Controller ?? $player;
        $controllerField = &GetField($targetController);
        foreach ($controllerField as $blancheObj) {
            if ($blancheObj === null || $blancheObj->removed) continue;
            // The [Level 2+] on Blanche's text gates only her Fast Activation; the prevention is unconditional (it was wrongly gated on level 2).
            if ($blancheObj->CardID === "5k1vt1cn1t" && !HasNoAbilities($blancheObj)) {
                $memoryCount = count(GetMemory($targetController));
                $amount = max(0, $amount - $memoryCount);
                break;
            }
        }
        if ($amount <= 0) $amount = 0;
    }

    // Intrepid Spearman (pal7cpvn96): [Level 1+] once per turn replacement effect —
    // when combat damage would be dealt to this card, reveal a random memory card;
    // if it is wind element, prevent 3 of that damage.
    if($isCombat && $amount > 0 && $targetObj->CardID === "pal7cpvn96"
            && !in_array("pal7cpvn96", $targetObj->TurnEffects)) {
        $targetController = $targetObj->Controller ?? $player;
        if(PlayerLevel($targetController) >= 1) {
            $memory = GetMemory($targetController);
            if(!empty($memory)) {
                $randomIdx = array_rand($memory);
                $revealedCard = $memory[$randomIdx];
                // Visual reveal via flash message
                $existing = GetFlashMessage();
                if(is_string($existing) && strpos($existing, 'REVEAL:') === 0) {
                    SetFlashMessage($existing . '|' . $revealedCard->CardID);
                } else {
                    SetFlashMessage('REVEAL:' . $revealedCard->CardID);
                }
                if(PropertyContains(EffectiveCardElement($revealedCard), "WIND")) {
                    $amount = max(0, $amount - 3);
                }
                $targetObj->TurnEffects[] = "pal7cpvn96";
                if($amount <= 0) { QueueOnDealDamagePreventionIfNeeded($player, $target, $originalAmount, $amount, $targetObj); return; }
            }
        }
    }

    // Bubble Mage class bonus: if target has the amplify effect, it takes +1 damage
    if(ObjectHasEffect($targetObj, "0n0DM1T9gz")) {
        $amount += 1;
    }
    // Relentless Outburst (oobp8g4cpe): target champion takes +1 damage this turn.
    if(PropertyContains(EffectiveCardType($targetObj), "CHAMPION") && in_array("oobp8g4cpe", $targetObj->TurnEffects ?? [])) {
        $amount += 1;
    }
    // Blazing Charge (s5jwsl7ded): if target is champion with BLAZING_CHARGE_NEXT_TURN, +1 damage
    if(PropertyContains(EffectiveCardType($targetObj), "CHAMPION") && in_array("BLAZING_CHARGE_NEXT_TURN", $targetObj->TurnEffects)) {
        $amount += 1;
    }
    // Prima Materia (vt9y597fqr): next astra source damage to units +3
    if($amount > 0) {
        $primaSourceInfo = ResolveDamageSourceCardInfo($source, $player);
        $primaSourceObj = $primaSourceInfo["obj"];
        $primaSourceCardID = $primaSourceInfo["cardID"];
        $primaSourceController = intval($primaSourceInfo["controller"] ?? $player);
        $primaSourceElement = null;
        if($primaSourceObj !== null && $primaSourceCardID !== null) {
            $primaSourceElement = EffectiveCardElement($primaSourceObj);
        } else if($primaSourceCardID !== null) {
            $primaSourceElement = CardElement($primaSourceCardID);
        }
        $isUnit = PropertyContains(EffectiveCardType($targetObj), "ALLY") || PropertyContains(EffectiveCardType($targetObj), "CHAMPION");
        if($isUnit && $primaSourceElement === "ASTRA" && GlobalEffectCount($primaSourceController, "PRIMA_MATERIA_BOOST") > 0) {
            $amount += 3;
            RemoveGlobalEffect($primaSourceController, "PRIMA_MATERIA_BOOST");
        }
    }
    // Weaken Resistance (bb3oeup7oq): next Spell source damage to this unit +LV
    if($amount > 0) {
        $sourceInfoWR = ResolveDamageSourceCardInfo($source, $player);
        $sourceCardIDWR = $sourceInfoWR["cardID"];
        if($sourceCardIDWR !== null && (!empty($sourceInfoWR["asSpell"]) || PropertyContains(CardSubtypes($sourceCardIDWR), "SPELL"))) {
            foreach($targetObj->TurnEffects as $wrIdx => $wrEffect) {
                if(strpos($wrEffect, "WEAKEN_RES_") === 0) {
                    $wrBonus = intval(substr($wrEffect, 11));
                    $amount += $wrBonus;
                    unset($targetObj->TurnEffects[$wrIdx]);
                    $targetObj->TurnEffects = array_values($targetObj->TurnEffects);
                    break;
                }
            }
        }
    }

    // Spell-source damage amplifiers on units
    if($amount > 0) {
        $sourceInfoSpell = ResolveDamageSourceCardInfo($source, $player);
        $sourceObjSpell = $sourceInfoSpell["obj"];
        $isUnitTarget = PropertyContains(EffectiveCardType($targetObj), "ALLY") || PropertyContains(EffectiveCardType($targetObj), "CHAMPION");
        $sourceSpellCardID = $sourceInfoSpell["cardID"];
        $sourceController = $sourceInfoSpell["controller"] ?? $player;

        // Aenean Cryosalvo: "if a Fractal source you control would deal damage" -- Fractals are phantasias, never Spells, so this cannot sit inside the Spell-source block below (it was dead there).
        if($sourceSpellCardID !== null && $isUnitTarget) $amount += CryosalvoFractalDamageBonus($sourceController, $sourceSpellCardID);
        if($sourceSpellCardID !== null && $isUnitTarget && (!empty($sourceInfoSpell["asSpell"]) || PropertyContains(CardSubtypes($sourceSpellCardID), "SPELL"))) {
            $amount += AeneanGutteringFlamesBonus($sourceController, $sourceSpellCardID);
            $amount += GreaterBoonOfIsisBonus($sourceController);
            // Essence Crucible (DF5Ffwv7DJ): spell sources you control deal +X, X = refinement counters.
            global $playerID;
            $srcFieldZone = ($sourceController == $playerID) ? "myField" : "theirField";
            $srcField = GetZone($srcFieldZone);
            foreach($srcField as $si => $sObj) {
                if($sObj->removed || $sObj->CardID !== "DF5Ffwv7DJ" || HasNoAbilities($sObj)) continue;
                $amount += GetCounterCount($sObj, "refinement");
            }

            // Senaris, Six of Diamonds (EIpkYYSP3s): next three suited spell source damages this turn are +3.
            $senarisIsSuited = PropertyContains(CardSubtypes($sourceSpellCardID), "SUITED");
            $senarisCountBefore = GlobalEffectCount($sourceController, "EIpkYYSP3s");
            if($senarisIsSuited && $senarisCountBefore > 0) {
                $amount += 3;
                RemoveGlobalEffect($sourceController, "EIpkYYSP3s");
                $senarisCountAfter = GlobalEffectCount($sourceController, "EIpkYYSP3s");
            }

            // Nipping Kicker (UBB1DWYDeS): next suited spell source damage to this unit is +3.
            foreach($targetObj->TurnEffects as $nkIdx => $nkEffect) {
                if(strpos($nkEffect, "UBB1DWYDeS_") !== 0) continue;
                $nkController = intval(substr($nkEffect, strlen("UBB1DWYDeS_")));
                if($nkController !== $sourceController) continue;
                if(!PropertyContains(CardSubtypes($sourceSpellCardID), "SUITED")) continue;
                $amount += 3;
                unset($targetObj->TurnEffects[$nkIdx]);
                $targetObj->TurnEffects = array_values($targetObj->TurnEffects);
                break;
            }
        }
    }

    // Sovereign Sanctuary (w6OqqsfEso): prevent 2 damage to any unit you control
    if($amount > 0) {
        $isUnitCheck = PropertyContains(EffectiveCardType($targetObj), "ALLY") || PropertyContains(EffectiveCardType($targetObj), "CHAMPION");
        if($isUnitCheck) {
            $targetController = $targetObj->Controller ?? $player;
            global $playerID;
            $ctrlFieldZone = ($targetController == $playerID) ? "myField" : "theirField";
            $ctrlField = GetZone($ctrlFieldZone);
            foreach($ctrlField as $ssObj) {
                if($ssObj !== null && !$ssObj->removed && $ssObj->CardID === "w6OqqsfEso" && !HasNoAbilities($ssObj)) {
                    $amount = max(0, $amount - 2);
                    break;
                }
            }
            if($amount <= 0) {
                $absoluteTarget = ConvertMzIDToAbsolute($target, $player);
                QueuePreventedDamageAnimation($absoluteTarget, 500, true);
                return;
            }
        }
    }

    // The Majestic Spirit (tsvbgl6ffq): another crux element unit you control prevents half, rounded up
    if($amount > 0
        && $targetObj->Controller !== null
        && (PropertyContains(EffectiveCardType($targetObj), "ALLY") || PropertyContains(EffectiveCardType($targetObj), "CHAMPION"))
        && EffectiveCardElement($targetObj) === "CRUX") {
        $targetMZ = $targetObj->GetMzID();
        $targetController = $targetObj->Controller;
        $field = GetField($targetController);
        foreach($field as $idx => $fieldObj) {
            if($fieldObj === null || $fieldObj->removed || $fieldObj->CardID !== "tsvbgl6ffq" || HasNoAbilities($fieldObj)) continue;
            // "Another" object: compare the objects themselves (the old string compare built the zone name as if the viewer were player 1).
            if($fieldObj === $targetObj || (isset($fieldObj->UniqueID, $targetObj->UniqueID) && $fieldObj->UniqueID === $targetObj->UniqueID)) continue;
            $amount = intdiv($amount, 2);
            if($amount <= 0) {
                $absoluteTarget = ConvertMzIDToAbsolute($target, $player);
                QueuePreventedDamageAnimation($absoluteTarget, 500, true);
                return;
            }
        }
    }

    // Stand Before the Queen (v9SJgS6z40): prevent next 2 damage; first prevented this way may grant stealth
    if($amount > 0) {
        foreach($targetObj->TurnEffects as $idx => $effect) {
            if(strpos($effect, "STAND_BEFORE_THE_QUEEN_") !== 0) continue;
            $budget = intval(substr($effect, strlen("STAND_BEFORE_THE_QUEEN_")));
            $prevented = min($budget, $amount);
            $amount -= $prevented;
            $remaining = $budget - $prevented;
            if($remaining <= 0) {
                unset($targetObj->TurnEffects[$idx]);
                $targetObj->TurnEffects = array_values($targetObj->TurnEffects);
            } else {
                $targetObj->TurnEffects[$idx] = "STAND_BEFORE_THE_QUEEN_" . $remaining;
            }
            if($prevented > 0 && in_array("STAND_BEFORE_THE_QUEEN_STEALTH", $targetObj->TurnEffects)) {
                $targetObj->TurnEffects = array_values(array_filter(
                    $targetObj->TurnEffects,
                    fn($e) => $e !== "STAND_BEFORE_THE_QUEEN_STEALTH"
                ));
                $opponent = (($targetObj->Controller ?? $player) == 1) ? 2 : 1;
                if(count(GetHand($opponent)) >= 2) {
                    // GetMzID() is relative to the ambient player; the pay handler runs inside the
                    // OPPONENT's action, so store it relative to them (stored-mzID convention:
                    // OpportunityLogic.php, above NormalizeMzIDForController()).
                    DecisionQueueController::StoreVariable("StandBeforeTheQueenTarget", NormalizeMzIDForController($targetObj->GetMzID(), $opponent));
                    DecisionQueueController::AddDecision($opponent, "YESNO", "-", 1, tooltip:"Pay_2_to_prevent_stealth?");
                    DecisionQueueController::AddDecision($opponent, "CUSTOM", "StandBeforeTheQueenPay", 1);
                } else {
                    AddTurnEffect($targetObj->GetMzID(), "STEALTH");
                }
            }
            if($amount <= 0) {
                $absoluteTarget = ConvertMzIDToAbsolute($target, $player);
                QueuePreventedDamageAnimation($absoluteTarget, 500, true);
                return;
            }
            break;
        }
    }

    $amount = ApplyCombatDamageReplacements($player, $source, $amount);
    if($amount <= 0) {
        $absoluteTarget = ConvertMzIDToAbsolute($target, $player);
        QueuePreventedDamageAnimation($absoluteTarget, 500, true);
        return;
    }
    if(GAReplaceChampionDamageWithRecovery($player, $target, $amount)) return;
    RecordTrackedCombatDamageAmount($source, $target, $amount);
    TrackMacroGameOpponentChampionDamage($source, $target, $amount, $player);
    $targetObj->Damage += $amount;
    GACBLMarkedDamage($player, $source, $targetObj, $amount);
    GACBLChampionDamage($targetObj, $amount);
    TrackPRDChampionDamage($player, $source, $targetObj, $amount, $isCombat);
    TriggerDanteHemomancerEmpoweredSpellDamage($player, $source, $amount);
    
    // Queue damage animation for the target card
    if($amount > 0) {
        $absoluteTarget = ConvertMzIDToAbsolute($target, $player);
        $targetUniqueID = intval($targetObj->UniqueID ?? 0);
        QueueDamageAnimation($absoluteTarget, $amount, 500, true, $targetUniqueID > 0 ? $targetUniqueID : null);
    }
    
    if(PropertyContains(EffectiveCardType($targetObj), "CHAMPION")) {
        TrackChampionDamageThisTurn($targetObj, $amount);
        TriggerSanguineGoblet($targetObj->Controller ?? $player, $amount);
        $sourceInfoChampion = ResolveDamageSourceCardInfo($source, $player);
        $sourceCtrl = intval($sourceInfoChampion["controller"] ?? $player);
        $targetCtrl = intval($targetObj->Controller ?? $player);
        if($sourceCtrl !== $targetCtrl) {
            TriggerShademistPriestess($targetCtrl);
        }
        if(LuBuDiaoChanChampionReplacement($player, $target)) return;
    }

    // Foster tracking: mark that this unit received damage and remove fostered state
    if(!in_array("DAMAGED_SINCE_LAST_TURN", $targetObj->TurnEffects)) {
        $targetObj->TurnEffects[] = "DAMAGED_SINCE_LAST_TURN";
    }
    $targetObj->TurnEffects = array_values(array_filter($targetObj->TurnEffects, fn($e) => $e !== "FOSTERED"));

    // Trigger per-card DealDamage abilities on the target card, via the Effects Stack
    QueueDealDamageTriggeredAbility($targetObj->Controller ?? $player, $targetObj->CardID, $source, $target, $amount);

    // Everflame Staff (nrvth9vyz1): whenever a fire Spell source you control deals damage,
    // put a refinement counter on Everflame Staff
    $sourceInfo2 = ResolveDamageSourceCardInfo($source, $player);
    $sourceObj2 = $sourceInfo2["obj"];
    $everflameSourceCardID = null;
    $everflameSourceController = intval($sourceInfo2["controller"] ?? $player);
    $everflameSourceCardID = $sourceInfo2["cardID"];
    $everflameElement = $sourceObj2 !== null && ($sourceObj2->Location ?? "") === "Field"
        ? EffectiveCardElement($sourceObj2) : CardElement($everflameSourceCardID);
    if($everflameSourceCardID !== null && PropertyContains($everflameElement, "FIRE")
        && PropertyContains(CardSubtypes($everflameSourceCardID), "SPELL")) {
        $sourceController = $everflameSourceController;
        global $playerID;
        $staffZone = $sourceController == $playerID ? "myField" : "theirField";
        $staffField = GetZone($staffZone);
        foreach($staffField as $si => $sObj) {
            if(!$sObj->removed && $sObj->CardID === "nrvth9vyz1" && !HasNoAbilities($sObj)) {
                AddCounters($sourceController, $staffZone . "-" . $si, "refinement", 1);
            }
        }
    }

    // Magebane Lash (oh300z2sns): Nico Bonus — whenever Nico takes non-combat damage, recover 2
    if(!$isCombat && $amount > 0
            && PropertyContains(EffectiveCardType($targetObj), "CHAMPION")
            && $targetObj->CardID === "5bbae3z4py") {
        MagebaneNicoBonusCheck($targetObj->Controller ?? $player);
    }

    // Fabled Ruby Fatestone (mzf5dmpqbc): [Guo Jia Bonus]
    $rubyTargetIsUnit = PropertyContains(EffectiveCardType($targetObj), "ALLY") || PropertyContains(EffectiveCardType($targetObj), "CHAMPION");
    if(!$isCombat && $amount > 0) {
        CheckRubyFatestoneQuestCounter($source, $rubyTargetIsUnit, $player);
    }

    // Aegis of Dawn (abipl6gt7l): whenever champion dealt 4+ damage, summon Automaton Drone
    if($amount >= 4 && PropertyContains(EffectiveCardType($targetObj), "CHAMPION")) {
        AegisOfDawnTrigger($targetObj->Controller ?? $player);
    }
    RadiantOriginGuardianTrigger($source, $amount);

    $currentHp = ObjectCurrentHP($targetObj);
    if(function_exists('GATelemetryLogCombatEvent')) {
        $sourceInfoTel = ResolveDamageSourceCardInfo($source, $player);
        GATelemetryLogCombatEvent([
            'type' => 'damage_resolved',
            'turn' => function_exists('GetTurnNumber') ? intval(GetTurnNumber()) : 0,
            'sourceSeat' => intval($sourceInfoTel['controller'] ?? $player),
            'sourceCardId' => strval($sourceInfoTel['cardID'] ?? ''),
            'targetSeat' => intval($targetObj->Controller ?? $player),
            'targetCardId' => strval($targetObj->CardID),
            'amount' => intval($amount),
            'isCombat' => (bool)$isCombat,
            'lethal' => ($targetObj->Damage >= $currentHp),
        ]);
        GATelemetryBumpTurn(intval($sourceInfoTel['controller'] ?? $player), 'damageDealt', intval($amount));
        GATelemetryBumpTurn(intval($targetObj->Controller ?? $player), 'damageTaken', intval($amount));
    }
    if($targetObj->Damage >= $currentHp) {
        GAResolveLethalDamage($player, $target);
    }
}

/**
 * Apply unpreventable damage to a target unit. Bypasses BARRIER_PREVENT_DAMAGE.
 * Otherwise identical to OnDealDamage: amplify effects still apply, death still triggers.
 */
function DealUnpreventableDamage($player, $source, $target, $amount) {
    $targetObj = &GetZoneObject($target);
    if($targetObj === null) return;
    $amount += GADTRMarkedDamageBonus($targetObj, $amount);
    $amount = GACBLFrostbiteDamage($player, $source, $targetObj, $amount);

    // Siegeable domains: same handling as OnDealDamage (unpreventable doesn't change the mechanic)
    if(IsSiegeable($targetObj)) {
        if($amount > 0) {
            $targetController = $targetObj->Controller ?? $player;
            $currentDurability = GetCounterCount($targetObj, "durability");
            $toRemove = min($amount, $currentDurability);
            if($toRemove > 0) {
                RemoveCounters($targetController, $target, "durability", $toRemove);
            }
            RecordTrackedCombatDamageAmount($source, $target, $amount);
            $domainLethal = (GetCounterCount($targetObj, "durability") <= 0);
            if(function_exists('GATelemetryLogCombatEvent')) {
                $srcObj = GetZoneObject($source);
                GATelemetryLogCombatEvent([
                    'type' => 'damage_resolved',
                    'turn' => function_exists('GetTurnNumber') ? intval(GetTurnNumber()) : 0,
                    'sourceSeat' => intval($player),
                    'sourceCardId' => $srcObj !== null ? strval($srcObj->CardID) : '',
                    'targetSeat' => intval($targetController),
                    'targetCardId' => strval($targetObj->CardID),
                    'amount' => intval($amount),
                    'isCombat' => (DecisionQueueController::GetVariable("CombatAttacker") !== null),
                    'lethal' => $domainLethal,
                    'domain' => true,
                ]);
                GATelemetryBumpTurn(intval($player), 'damageDealt', intval($amount));
                GATelemetryBumpTurn(intval($targetController), 'damageTaken', intval($amount));
            }
            if($domainLethal) {
                // Keep mzID in the current combat perspective (attacker-context during combat damage),
                // matching normal lethal resolution paths.
                AllyDestroyed($player, $target);
            }
        }
        return;
    }

    // Enfeebled Dagger (idpdon8f0h): [CB] source unit deals that much damage minus 3
    $sourceObjED = GetZoneObject($source);
    if($sourceObjED !== null && in_array("ENFEEBLED_DAGGER_REDUCE", $sourceObjED->TurnEffects)) {
        $amount = max(0, $amount - 3);
        if($amount <= 0) return;
    }

    // Bubble Mage class bonus: if target has the amplify effect, it takes +1 damage
    if(ObjectHasEffect($targetObj, "0n0DM1T9gz")) {
        $amount += 1;
    }
    // Relentless Outburst (oobp8g4cpe): target champion takes +1 damage this turn.
    if(PropertyContains(EffectiveCardType($targetObj), "CHAMPION") && in_array("oobp8g4cpe", $targetObj->TurnEffects ?? [])) {
        $amount += 1;
    }
    // Blazing Charge (s5jwsl7ded): if target is champion with BLAZING_CHARGE_NEXT_TURN, +1 damage
    if(PropertyContains(EffectiveCardType($targetObj), "CHAMPION") && in_array("BLAZING_CHARGE_NEXT_TURN", $targetObj->TurnEffects)) {
        $amount += 1;
    }
    // Prima Materia (vt9y597fqr): next astra source damage to units +3
    if($amount > 0) {
        $primaSourceInfo2 = ResolveDamageSourceCardInfo($source, $player);
        $primaSourceObj2 = $primaSourceInfo2["obj"];
        $primaSourceCardID2 = $primaSourceInfo2["cardID"];
        $primaSourceController2 = intval($primaSourceInfo2["controller"] ?? $player);
        $primaSourceElement2 = null;
        if($primaSourceObj2 !== null && $primaSourceCardID2 !== null) {
            $primaSourceElement2 = EffectiveCardElement($primaSourceObj2);
        } else if($primaSourceCardID2 !== null) {
            $primaSourceElement2 = CardElement($primaSourceCardID2);
        }
        $isUnit = PropertyContains(EffectiveCardType($targetObj), "ALLY") || PropertyContains(EffectiveCardType($targetObj), "CHAMPION");
        if($isUnit && $primaSourceElement2 === "ASTRA" && GlobalEffectCount($primaSourceController2, "PRIMA_MATERIA_BOOST") > 0) {
            $amount += 3;
            RemoveGlobalEffect($primaSourceController2, "PRIMA_MATERIA_BOOST");
        }
    }
    // Weaken Resistance (bb3oeup7oq): next Spell source damage to this unit +LV
    if($amount > 0) {
        $sourceInfoWR2 = ResolveDamageSourceCardInfo($source, $player);
        $sourceCardIDWR2 = $sourceInfoWR2["cardID"];
        if($sourceCardIDWR2 !== null && (!empty($sourceInfoWR2["asSpell"]) || PropertyContains(CardSubtypes($sourceCardIDWR2), "SPELL"))) {
            foreach($targetObj->TurnEffects as $wrIdx => $wrEffect) {
                if(strpos($wrEffect, "WEAKEN_RES_") === 0) {
                    $wrBonus = intval(substr($wrEffect, 11));
                    $amount += $wrBonus;
                    unset($targetObj->TurnEffects[$wrIdx]);
                    $targetObj->TurnEffects = array_values($targetObj->TurnEffects);
                    break;
                }
            }
        }
    }

    // Spell-source damage amplifiers on units
    if($amount > 0) {
        $sourceInfoSpell = ResolveDamageSourceCardInfo($source, $player);
        $sourceObjSpell = $sourceInfoSpell["obj"];
        $isUnitTarget = PropertyContains(EffectiveCardType($targetObj), "ALLY") || PropertyContains(EffectiveCardType($targetObj), "CHAMPION");
        $sourceSpellCardID = $sourceInfoSpell["cardID"];
        $sourceController = $sourceInfoSpell["controller"] ?? $player;

        // Aenean Cryosalvo: "if a Fractal source you control would deal damage" -- Fractals are phantasias, never Spells, so this cannot sit inside the Spell-source block below (it was dead there).
        if($sourceSpellCardID !== null && $isUnitTarget) $amount += CryosalvoFractalDamageBonus($sourceController, $sourceSpellCardID);
        if($sourceSpellCardID !== null && $isUnitTarget && (!empty($sourceInfoSpell["asSpell"]) || PropertyContains(CardSubtypes($sourceSpellCardID), "SPELL"))) {
            $amount += AeneanGutteringFlamesBonus($sourceController, $sourceSpellCardID);
            $amount += GreaterBoonOfIsisBonus($sourceController);

            // Essence Crucible (DF5Ffwv7DJ): spell sources you control deal +X, X = refinement counters.
            global $playerID;
            $srcFieldZone = ($sourceController == $playerID) ? "myField" : "theirField";
            $srcField = GetZone($srcFieldZone);
            foreach($srcField as $si => $sObj) {
                if($sObj->removed || $sObj->CardID !== "DF5Ffwv7DJ" || HasNoAbilities($sObj)) continue;
                $amount += GetCounterCount($sObj, "refinement");
            }

            // Senaris, Six of Diamonds (EIpkYYSP3s): next three suited spell source damages this turn are +3.
            $senarisIsSuited = PropertyContains(CardSubtypes($sourceSpellCardID), "SUITED");
            $senarisCountBefore = GlobalEffectCount($sourceController, "EIpkYYSP3s");
            if($senarisIsSuited && $senarisCountBefore > 0) {
                $amount += 3;
                RemoveGlobalEffect($sourceController, "EIpkYYSP3s");
                $senarisCountAfter = GlobalEffectCount($sourceController, "EIpkYYSP3s");
            }

            // Nipping Kicker (UBB1DWYDeS): next suited spell source damage to this unit is +3.
            foreach($targetObj->TurnEffects as $nkIdx => $nkEffect) {
                if(strpos($nkEffect, "UBB1DWYDeS_") !== 0) continue;
                $nkController = intval(substr($nkEffect, strlen("UBB1DWYDeS_")));
                if($nkController !== $sourceController) continue;
                if(!PropertyContains(CardSubtypes($sourceSpellCardID), "SUITED")) continue;
                $amount += 3;
                unset($targetObj->TurnEffects[$nkIdx]);
                $targetObj->TurnEffects = array_values($targetObj->TurnEffects);
                break;
            }
        }
    }
    $amount = ApplyCombatDamageReplacements($player, $source, $amount);
    if($amount <= 0) return;
    if(GAReplaceChampionDamageWithRecovery($player, $target, $amount)) return;
    RecordTrackedCombatDamageAmount($source, $target, $amount);
    TrackMacroGameOpponentChampionDamage($source, $target, $amount, $player);
    $targetObj->Damage += $amount;
    GACBLMarkedDamage($player, $source, $targetObj, $amount);
    GACBLChampionDamage($targetObj, $amount);
    TrackPRDChampionDamage($player, $source, $targetObj, $amount, DecisionQueueController::GetVariable("CombatAttacker") !== null);
    TriggerDanteHemomancerEmpoweredSpellDamage($player, $source, $amount);
    
    // Queue damage animation for the target card
    if($amount > 0) {
        $absoluteTarget = ConvertMzIDToAbsolute($target, $player);
        $targetUniqueID = intval($targetObj->UniqueID ?? 0);
        QueueDamageAnimation($absoluteTarget, $amount, 500, true, $targetUniqueID > 0 ? $targetUniqueID : null);
    }
    
    if(PropertyContains(EffectiveCardType($targetObj), "CHAMPION")) {
        TrackChampionDamageThisTurn($targetObj, $amount);
        TriggerSanguineGoblet($targetObj->Controller ?? $player, $amount);
        $sourceInfoChampion = ResolveDamageSourceCardInfo($source, $player);
        $sourceCtrl = intval($sourceInfoChampion["controller"] ?? $player);
        $targetCtrl = intval($targetObj->Controller ?? $player);
        if($sourceCtrl !== $targetCtrl) {
            TriggerShademistPriestess($targetCtrl);
        }
        if(LuBuDiaoChanChampionReplacement($player, $target)) return;
    }

    // Foster tracking: mark that this unit received damage and remove fostered state
    if(!in_array("DAMAGED_SINCE_LAST_TURN", $targetObj->TurnEffects)) {
        $targetObj->TurnEffects[] = "DAMAGED_SINCE_LAST_TURN";
    }
    $targetObj->TurnEffects = array_values(array_filter($targetObj->TurnEffects, fn($e) => $e !== "FOSTERED"));

    // Trigger per-card DealDamage abilities on the target card, via the Effects Stack
    QueueDealDamageTriggeredAbility($targetObj->Controller ?? $player, $targetObj->CardID, $source, $target, $amount);
    RadiantOriginGuardianTrigger($source, $amount);

    // Magebane Lash (oh300z2sns): Nico Bonus — whenever Nico takes non-combat damage, recover 2
    $isNonCombat = DecisionQueueController::GetVariable("CombatAttacker") === null;
    if($isNonCombat && $amount > 0
            && PropertyContains(EffectiveCardType($targetObj), "CHAMPION")
            && $targetObj->CardID === "5bbae3z4py") {
        MagebaneNicoBonusCheck($targetObj->Controller ?? $player);
    }

    // Fabled Ruby Fatestone (mzf5dmpqbc): [Guo Jia Bonus]
    $rubyDUPTargetIsUnit = PropertyContains(EffectiveCardType($targetObj), "ALLY") || PropertyContains(EffectiveCardType($targetObj), "CHAMPION");
    if($isNonCombat && $amount > 0) {
        CheckRubyFatestoneQuestCounter($source, $rubyDUPTargetIsUnit, $player);
    }

    // Aegis of Dawn (abipl6gt7l): whenever champion dealt 4+ damage, summon Automaton Drone
    if($amount >= 4 && PropertyContains(EffectiveCardType($targetObj), "CHAMPION")) {
        AegisOfDawnTrigger($targetObj->Controller ?? $player);
    }
    RadiantOriginGuardianTrigger($source, $amount);

    $currentHp = ObjectCurrentHP($targetObj);
    if(function_exists('GATelemetryLogCombatEvent')) {
        $sourceInfoTel = ResolveDamageSourceCardInfo($source, $player);
        GATelemetryLogCombatEvent([
            'type' => 'damage_resolved',
            'turn' => function_exists('GetTurnNumber') ? intval(GetTurnNumber()) : 0,
            'sourceSeat' => intval($sourceInfoTel['controller'] ?? $player),
            'sourceCardId' => strval($sourceInfoTel['cardID'] ?? ''),
            'targetSeat' => intval($targetObj->Controller ?? $player),
            'targetCardId' => strval($targetObj->CardID),
            'amount' => intval($amount),
            'isCombat' => !$isNonCombat,
            'lethal' => ($targetObj->Damage >= $currentHp),
        ]);
        GATelemetryBumpTurn(intval($sourceInfoTel['controller'] ?? $player), 'damageDealt', intval($amount));
        GATelemetryBumpTurn(intval($targetObj->Controller ?? $player), 'damageTaken', intval($amount));
    }
    if($targetObj->Damage >= $currentHp) {
        GAResolveLethalDamage($player, $target);
    }
}

// ============================================================================
// Ominous Shadow — Champion Combat Damage Target Tracking
// ============================================================================

/**
 * Track that a champion dealt combat damage to a target unit this turn.
 * Stored as TurnEffects on the target: "CHAMP_DMG_BY_P1" or "CHAMP_DMG_BY_P2".
 * Called from CombatDealDamage after combat damage is dealt by a champion.
 * @param int    $player   The player whose champion dealt damage.
 * @param string $targetMZ The mzID of the target that was damaged.
 */
function TrackChampionCombatDamage($player, $targetMZ, $amount = 0) {
    $targetObj = &GetZoneObject($targetMZ);
    if($targetObj === null || $targetObj->removed) return;
    $tag = "CHAMP_DMG_BY_P" . $player;
    if(!in_array($tag, $targetObj->TurnEffects)) {
        $targetObj->TurnEffects[] = $tag;
    }
    // Set global flag for cards that check "champion dealt combat damage this turn"
    if(GlobalEffectCount($player, "CHAMP_DEALT_COMBAT_DMG") === 0) {
        AddGlobalEffects($player, "CHAMP_DEALT_COMBAT_DMG");
    }
    if($amount > 0) {
        foreach(GetField($player) as $champObj) {
            if($champObj->removed || !PropertyContains(EffectiveCardType($champObj), "CHAMPION")) continue;
            if(!isset($champObj->Counters) || !is_array($champObj->Counters)) $champObj->Counters = [];
            $champObj->Counters["_champCombatDamageDealtThisTurn"] = intval($champObj->Counters["_champCombatDamageDealtThisTurn"] ?? 0) + intval($amount);
            break;
        }
    }
}

/**
 * Get all unit mzIDs on the opponent's field that this player's champion dealt combat damage to this turn.
 * Used by Ominous Shadow's attack restriction.
 * @param int $player The attacking player (Ominous Shadow's controller).
 * @return array mzIDs (in "theirField-N" form) of valid targets.
 */
function GetChampionCombatDamageTargets($player) {
    $tag = "CHAMP_DMG_BY_P" . $player;
    $opponents = ZoneSearch("theirField", ["ALLY", "CHAMPION"]);
    $targets = [];
    foreach($opponents as $mzID) {
        $obj = GetZoneObject($mzID);
        if($obj !== null && in_array($tag, $obj->TurnEffects)) {
            $targets[] = $mzID;
        }
    }
    return $targets;
}

// Mechanized Smasher: reveal a wind card from memory as additional attack cost
$customDQHandlers["MechanizedSmasherReveal"] = function($player, $parts, $lastDecision) {
    if($lastDecision !== "-" && $lastDecision !== "") {
        DoRevealCard($player, $lastDecision);
    }
};

// Additional attacks start after the current combat finishes. Resolve the
// attacker by identity so deaths and field compaction cannot redirect the attack.
$customDQHandlers["GAAdditionalCopyAttack"] = function($player, $parts, $lastDecision) {
    $mz = FindFieldMzByUniqueID(intval($parts[0] ?? 0));
    $attacker = $mz === "" ? null : GetZoneObject($mz);
    $cardID = strval($parts[1] ?? "");
    if($attacker === null || $attacker->removed || intval($attacker->Controller) !== intval($player)
        || !PropertyContains(CardType($cardID), "ATTACK")) return;
    if(empty(GetValidAttackTargets($mz))) return;
    $other = $player === 1 ? 2 : 1;
    $queue = &GetDecisionQueue($other);
    foreach($queue as $i => $decision) {
        if(strpos($decision->Param, "CombatCleanup") === 0) { array_splice($queue, $i, 1); break; }
    }
    $copy = MZAddZone($player, "myIntent", $cardID);
    if($copy === null) return;
    $copy->TurnEffects[] = "INTENT_COPY";
    DecisionQueueController::StoreVariable("CombatAttackerPlayer", strval($player));
    StoreCombatAttackerState($mz, $player);
    DecisionQueueController::StoreVariable("CombatIsCleave", "0");
    DecisionQueueController::StoreVariable("CombatWeapon", "-");
    ChooseAttackTarget($player, $mz);
};

// Slice and Dice (3jg01o26b4): execute the additional attack
// Runs at block 250 (after first combat's retaliation/cleanup flow completes on player 1's queue).
// Removes the stale CombatCleanup from the opponent's queue, adds a +3 POWER copy of Slice and Dice
// to the attacker's intent, restores combat state, and queues target selection for the second attack.
$customDQHandlers["SliceAndDiceNewAttack"] = function($player, $parts, $lastDecision) {
    $attackerMZ = $parts[0];
    $attackerObj = GetZoneObject($attackerMZ);
    if($attackerObj === null || (isset($attackerObj->removed) && $attackerObj->removed)) return;

    // Remove the stale CombatCleanup from the opponent's queue to prevent double-cleanup
    $opponent = ($player == 1) ? 2 : 1;
    $opponentQueue = &GetDecisionQueue($opponent);
    for($qi = 0; $qi < count($opponentQueue); $qi++) {
        if(strpos($opponentQueue[$qi]->Param, "CombatCleanup") === 0) {
            array_splice($opponentQueue, $qi, 1);
            break;
        }
    }

    // Add the Slice and Dice copy to intent WITHOUT PREPARED, WITH +3 POWER
    MZAddZone($player, "myIntent", "3jg01o26b4");
    $intentArr = GetZone("myIntent");
    $newIntentIdx = count($intentArr) - 1;
    AddTurnEffect("myIntent-" . $newIntentIdx, "3jg01o26b4-COPY_POWER");

    // Restore combat variables for the new attack
    DecisionQueueController::StoreVariable("CombatAttackerPlayer", strval($player));
    StoreCombatAttackerState($attackerMZ, $player);
    DecisionQueueController::StoreVariable("CombatIsCleave", "0");
    DecisionQueueController::StoreVariable("CombatWeapon", "-");

    // Queue target selection for the second attack
    ChooseAttackTarget($player, $attackerMZ);
};

function GloamspireHeadhunterOnHit($player) {
    if(!IsClassBonusActive($player, ["ASSASSIN"])) return;
    // CombatTarget is stored relative to the attacker; GetCombatTargetMZ() re-localizes it to the
    // ambient perspective.
    $hitTarget = GetCombatTargetMZ();
    if($hitTarget === null) return;
    $targetObj = GetZoneObject($hitTarget);
    if($targetObj === null || $targetObj->removed || !PropertyContains(EffectiveCardType($targetObj), "ALLY")) return;
    $targetController = $targetObj->Controller;
    if(count(GetHand($targetController)) >= 3) {
        // The pay/destroy handler runs inside the hit ally's controller's action, so store the
        // target relative to that player (stored-mzID convention: OpportunityLogic.php).
        DecisionQueueController::StoreVariable("GloamspireHeadhunterTarget", NormalizeMzIDForController($hitTarget, $targetController));
        DecisionQueueController::AddDecision($targetController, "YESNO", "-", 1, tooltip:"Pay_3_to_save_the_hit_ally?");
        DecisionQueueController::AddDecision($targetController, "CUSTOM", "GloamspireHeadhunterPay", 1);
        return;
    }
    DoAllyDestroyed($targetController, $hitTarget);
    DecisionQueueController::CleanupRemovedCards();
}

?>

