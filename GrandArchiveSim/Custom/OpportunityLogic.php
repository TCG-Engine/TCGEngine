<?php
// GrandArchiveSim/Custom/OpportunityLogic.php
// Custom logic for the "Opportunity" card in the Grand Archive Sim.


/**
 * Check if a player currently has Opportunity to act at fast speed.
 * A player has Opportunity when:
 *  - The EffectStack is non-empty (a spell/ability is pending resolution), OR
 *  - Combat is active (between attack declaration and cleanup)
 */
function HasOpportunity($player) {
    if(!empty(GetLiveEffectStackEntries())) return true;
    if(IsCombatActive()) return true;
    if(PlayerHasFastOpportunityDecision($player)) return true;

    $pendingHandler = DecisionQueueController::GetVariable("PendingOpportunityHandler");
    if($pendingHandler !== null && $pendingHandler !== "" && HasPendingOpportunityResponseWindow()) return true;

    return false;
}

function PlayerHasFastOpportunityDecision($player) {
    $player = intval($player);
    $queue = GetDecisionQueue($player);
    for($i = 0; $i < count($queue); ++$i) {
        $decision = $queue[$i];
        if($decision === null || !is_object($decision)) continue;
        if(isset($decision->removed) && $decision->removed) continue;

        $type = $decision->Type ?? "";
        $param = $decision->Param ?? "";

        if(IsFastOpportunityDecision($decision)) {
            return true;
        }

        if($type === "CUSTOM") {
            if($param === "EffectStackOpportunity"
                || strpos($param, "EffectStackActiveResponse") === 0
                || $param === "EffectStackOpponentResponse"
                || $param === "OpportunityWindowFirstResponse"
                || $param === "OpportunityWindowSecondResponse") {
                return true;
            }
        }
    }
    return false;
}

function IsFastOpportunityDecision($decision) {
    if($decision === null || !is_object($decision)) return false;
    if(isset($decision->removed) && $decision->removed) return false;

    $type = $decision->Type ?? "";
    $tooltip = $decision->Tooltip ?? "";
    return ($type === "MZCHOOSE" || $type === "MZMAYCHOOSE") && $tooltip === "Take_a_fast_action?";
}

function TryPassFastOpportunityDecision($player) {
    $player = intval($player);
    $dqController = new DecisionQueueController();
    $decision = $dqController->NextDecision($player);
    if(!IsFastOpportunityDecision($decision)) return false;

    $dqController->PopDecision($player);
    $dqController->ExecuteStaticMethods($player, "PASS");
    return true;
}

function GetLiveEffectStackEntries() {
    $effectStack = GetEffectStack();
    return array_values(array_filter($effectStack, function($obj) {
        return $obj !== null && !(isset($obj->removed) && $obj->removed);
    }));
}

function ResumeIdleEffectStackIfNeeded() {
    $dqController = new DecisionQueueController();
    if(!$dqController->AllQueuesEmpty()) return false;

    $effectStack = GetLiveEffectStackEntries();
    if(empty($effectStack)) return false;

    $topObj = $effectStack[count($effectStack) - 1] ?? null;
    $priorityPlayer = $topObj !== null ? intval($topObj->Controller ?? 0) : 0;
    if($priorityPlayer <= 0) $priorityPlayer = intval(GetTurnPlayer());
    if($priorityPlayer <= 0) return false;

    DecisionQueueController::AddDecision($priorityPlayer, "CUSTOM", "EffectStackOpportunity", 100, dontSkipOnPass:1);
    $dqController->ExecuteStaticMethods($priorityPlayer, "-");
    return true;
}

function QueueShortcutAwareMayChoose($player, $choices, $customHandler, $customParts = [], $windowId = "", $block = 100, $tooltip = "Take_a_fast_action?") {
    if(empty($choices)) return false;
    if($windowId !== "" && ShouldAutoPassShortcutWindow($player, $windowId)) return false;

    $cardList = implode("&", $choices);
    $handlerParam = $customHandler;
    if(!empty($customParts)) {
        $handlerParam .= "|" . implode("|", $customParts);
    }

    DecisionQueueController::AddDecision($player, "MZMAYCHOOSE", $cardList, $block, $tooltip);
    DecisionQueueController::AddDecision($player, "CUSTOM", $handlerParam, $block, "", 1);
    return true;
}

function InferOpportunityWindowId($nextHandler, $firstPlayer = null, $nextPlayer = null) {
    switch($nextHandler) {
        case "AbilityOpportunityResume":
            return "ABILITY_RESPONSE";
        case "BeforeRecollectionContinue":
            return "REC_START";
        case "CombatDealDamage":
        case "CleaveDealDamage":
            return "COMBAT_DAMAGE";
        case "NoOp":
            // The REC_START window opens during BeforeRecollectionPhase(), i.e. while the phase
            // code is "BREC" -- RecollectionPhase() ("REC") never opens a window of its own.
            if(GetCurrentPhase() === "BREC") return "REC_START";
            if(GetCurrentPhase() === "END") return "END_START";
            return "";
        default:
            return "";
    }
}

function QueueEffectStackOpportunityRound($priorityPlayer, $windowId = "STACK_RESPONSE") {
    GACheckProgramLinks();
    if(GACBLDeclarePendingTargets()) return true;
    $effectStack = GetLiveEffectStackEntries();
    if(empty($effectStack)) return false;

    // Interdiction (Feu Awakening, 0rKmarZ8QN): while its activation is on the effects stack, players can't gain opportunity.
    foreach($effectStack as $stackObj) {
        if(($stackObj->CardID ?? "") === "0rKmarZ8QN") return false;
    }

    $otherPlayer = ($priorityPlayer == 1) ? 2 : 1;
    $fastCards = GetPlayableOpportunityChoices($priorityPlayer);
    if(QueueShortcutAwareMayChoose($priorityPlayer, $fastCards, "EffectStackActiveResponse", [$otherPlayer], $windowId)) {
        return true;
    }

    $fastCards2 = GetPlayableOpportunityChoices($otherPlayer);
    if(QueueShortcutAwareMayChoose($otherPlayer, $fastCards2, "EffectStackOpponentResponse", [], $windowId)) {
        return true;
    }

    return false;
}

function GetEffectStackWindowId($mzID = "") {
    if($mzID === "") {
        $effectStack = GetLiveEffectStackEntries();
        if(empty($effectStack)) return "STACK_RESPONSE";
        $mzID = "EffectStack-" . (count($effectStack) - 1);
    }

    $obj = GetZoneObject($mzID);
    if($obj !== null && ($obj->TriggerType ?? "") === "ENTER") {
        return "ENTER_RESPONSE";
    }
    if($obj !== null && ($obj->TriggerType ?? "") !== "" && ($obj->TriggerType ?? "") !== "-") {
        return "TRIGGER_RESPONSE";
    }
    return "STACK_RESPONSE";
}

function GetEffectStackActivationTargets($player, $filters = []) {
    $effectStack = GetLiveEffectStackEntries();
    $targets = [];
    for($i = 0; $i < count($effectStack); ++$i) {
        $obj = $effectStack[$i];
        if($obj === null || $obj->removed) continue;
        if(is_array($obj->TurnEffects ?? null) && in_array("CANT_BE_NEGATED", $obj->TurnEffects)) continue;
        if(isset($filters['excludeController']) && intval($filters['excludeController']) === intval($obj->Controller)) continue;
        if(isset($filters['controller']) && intval($filters['controller']) !== intval($obj->Controller)) continue;
        $cardID = $obj->CardID;
        if(isset($filters['types'])) {
            $matched = false;
            foreach($filters['types'] as $type) {
                if(PropertyContains(CardType($cardID), $type)) {
                    $matched = true;
                    break;
                }
            }
            if(!$matched) continue;
        }
        if(isset($filters['subtypes'])) {
            $matched = false;
            foreach($filters['subtypes'] as $subtype) {
                if(PropertyContains(CardSubtypes($cardID), $subtype)) {
                    $matched = true;
                    break;
                }
            }
            if(!$matched) continue;
        }
        if(isset($filters['elements']) && !GAElementMatchesAny(CardElement($cardID), $filters['elements'])) continue;
        if(isset($filters['reserveCost']) && intval(CardCost_reserve($cardID)) !== intval($filters['reserveCost'])) continue;
        if(isset($filters['sourceZone']) && GetEffectStackSourceZone("EffectStack-" . $i) !== $filters['sourceZone']) continue;
        $targets[] = "EffectStack-" . $i;
    }
    return $targets;
}

function GetEffectStackSourceZone($mzID) {
    $parts = explode("-", $mzID);
    if(count($parts) < 2) return "";
    $idx = intval($parts[1]);
    $_ti = json_decode(GetMacroTurnIndex() ?: '{}', true) ?: [];
    return $_ti["EffectStackSourceZone"][$idx] ?? "";
}

function QueuePreventNegateReserveSelection($player, $payAmount, $followupHandler, $block = 100) {
    if($payAmount <= 0) return false;
    if(CountAvailableReservePayments($player) < $payAmount) return false;
    $source = GetReservePaymentChoiceSource($player);
    if($source === "") return false;
    DecisionQueueController::AddDecision(
        $player,
        "MZMULTICHOOSE",
        $payAmount . "|" . $payAmount . "|" . $source,
        $block,
        "Choose_{$payAmount}_card(s)_to_pay_reserve_cost"
    );
    DecisionQueueController::AddDecision($player, "CUSTOM", $followupHandler, $block);
    return true;
}

function TrackEffectStackSourceZone($mzID, $sourceZone) {
    $parts = explode("-", $mzID);
    if(count($parts) < 2) return;
    $_ti = json_decode(GetMacroTurnIndex() ?: '{}', true) ?: [];
    if(!isset($_ti["EffectStackSourceZone"])) $_ti["EffectStackSourceZone"] = [];
    $_ti["EffectStackSourceZone"][intval($parts[1])] = $sourceZone;
    SetMacroTurnIndex(json_encode($_ti));
}

function ReconcileEffectStackSourceZones() {
    $_ti = json_decode(GetMacroTurnIndex() ?: '{}', true) ?: [];
    if(!isset($_ti["EffectStackSourceZone"]) || !is_array($_ti["EffectStackSourceZone"])) return;
    $oldSources = $_ti["EffectStackSourceZone"];
    $effectStack = GetEffectStack();
    $newSources = [];
    for($i = 0; $i < count($effectStack); ++$i) {
        $obj = $effectStack[$i];
        if($obj === null || $obj->removed) continue;
        if(isset($oldSources[$i])) $newSources[] = $oldSources[$i];
    }
    if(empty($newSources)) unset($_ti["EffectStackSourceZone"]);
    else $_ti["EffectStackSourceZone"] = $newSources;
    SetMacroTurnIndex(empty($_ti) ? '{}' : json_encode($_ti));
}

function GetEffectStackImbued($mzID) {
    $parts = explode("-", $mzID);
    if(count($parts) < 2) return false;
    $idx = intval($parts[1]);
    $_ti = json_decode(GetMacroTurnIndex() ?: '{}', true) ?: [];
    return !empty($_ti["EffectStackImbued"][$idx]);
}

function TrackEffectStackImbued($mzID, $isImbued = true) {
    $parts = explode("-", $mzID);
    if(count($parts) < 2) return;
    $_ti = json_decode(GetMacroTurnIndex() ?: '{}', true) ?: [];
    if(!isset($_ti["EffectStackImbued"])) $_ti["EffectStackImbued"] = [];
    $_ti["EffectStackImbued"][intval($parts[1])] = $isImbued ? 1 : 0;
    SetMacroTurnIndex(json_encode($_ti));
}

function ReconcileEffectStackImbued() {
    $_ti = json_decode(GetMacroTurnIndex() ?: '{}', true) ?: [];
    if(!isset($_ti["EffectStackImbued"]) || !is_array($_ti["EffectStackImbued"])) return;
    $oldImbued = $_ti["EffectStackImbued"];
    $effectStack = GetEffectStack();
    $newImbued = [];
    for($i = 0; $i < count($effectStack); ++$i) {
        $obj = $effectStack[$i];
        if($obj === null || $obj->removed) continue;
        if(!empty($oldImbued[$i])) $newImbued[] = 1;
        else $newImbued[] = 0;
    }
    if(empty($newImbued)) unset($_ti["EffectStackImbued"]);
    else $_ti["EffectStackImbued"] = $newImbued;
    SetMacroTurnIndex(empty($_ti) ? '{}' : json_encode($_ti));
}

function TrackCardActivationNegated($player, $cardID, $negatedController = null) {
    $_ti = json_decode(GetMacroTurnIndex() ?: '{}', true) ?: [];
    if(!isset($_ti["CardActivationNegated"])) $_ti["CardActivationNegated"] = [];
    $_ti["CardActivationNegated"][$player] = ($_ti["CardActivationNegated"][$player] ?? 0) + 1;
    if(!isset($_ti["CardActivationNegatedCards"])) $_ti["CardActivationNegatedCards"] = [];
    if(!isset($_ti["CardActivationNegatedCards"][$player])) $_ti["CardActivationNegatedCards"][$player] = [];
    $_ti["CardActivationNegatedCards"][$player][] = $cardID;
    if($negatedController !== null) {
        if(!isset($_ti["ControlledActivationNegated"])) $_ti["ControlledActivationNegated"] = [];
        $_ti["ControlledActivationNegated"][$negatedController] = ($_ti["ControlledActivationNegated"][$negatedController] ?? 0) + 1;
        if(!isset($_ti["ControlledActivationNegatedCards"])) $_ti["ControlledActivationNegatedCards"] = [];
        if(!isset($_ti["ControlledActivationNegatedCards"][$negatedController])) $_ti["ControlledActivationNegatedCards"][$negatedController] = [];
        $_ti["ControlledActivationNegatedCards"][$negatedController][] = $cardID;
    }
    SetMacroTurnIndex(json_encode($_ti));
}

function CardActivationNegatedThisTurn($player) {
    $_ti = json_decode(GetMacroTurnIndex() ?: '{}', true) ?: [];
    return ($_ti["CardActivationNegated"][$player] ?? 0) > 0;
}

function TriggerReversalsPolarity($controller, $cardID) {
    if(CardElement($cardID) !== "ARCANE") return;
    $damage = max(0, intval(CardCost_reserve($cardID)));
    if($damage <= 0) return;
    $targets = array_merge(
        ZoneSearch("myField", ["CHAMPION"], forPlayer: $controller),
        ZoneSearch("theirField", ["CHAMPION"], forPlayer: $controller)
    );
    if(empty($targets)) return;
    $targetStr = implode("&", $targets);
    $field = &GetField($controller);
    for($i = 0; $i < count($field); ++$i) {
        if($field[$i]->removed || $field[$i]->CardID !== "zVdqJRbsk1" || HasNoAbilities($field[$i])) continue;
        DecisionQueueController::AddDecision($controller, "MZCHOOSE", $targetStr, 1, "Choose_champion_for_Reversal's_Polarity");
        DecisionQueueController::AddDecision($controller, "CUSTOM", "ReversalsPolarityDamage|" . $damage, 1);
    }
}

$customDQHandlers["ReversalsPolarityDamage"] = function($player, $parts, $lastDecision) {
    if($lastDecision === "-" || $lastDecision === "" || $lastDecision === "PASS") return;
    $damage = max(0, intval($parts[0] ?? 0));
    if($damage <= 0) return;
    DealDamage($player, "zVdqJRbsk1", $lastDecision, $damage);
};

function NegatedActivationDestination($mzID, $mode = "default") {
    $obj = GetZoneObject($mzID);
    if($obj === null) return "myGraveyard";
    if($mode === "banish") return "myBanish";
    if($mode === "memory") return "myMemory";
    if(PropertyContains(CardType($obj->CardID), "REGALIA")) return "myBanish";
    return "myGraveyard";
}

// Moonveil Android (c34iTVRS8h): [Class Bonus] Whenever you negate a card activation an opponent controls, put two buff counters on it.
function TriggerMoonveilAndroidNegate($player) {
    $field = GetField($player);
    for($i = 0; $i < count($field); ++$i) {
        if($field[$i]->removed || $field[$i]->CardID !== "c34iTVRS8h" || HasNoAbilities($field[$i])) continue;
        if(!IsClassBonusActive($player, ["ASSASSIN", "CLERIC"])) continue;
        AddCounters($player, "myField-" . $i, "buff", 2);
    }
}

// Slipstream Vault (6ilt42sehq): "Negate all card activations targeting it." Activations on the stack when the Vault resolves are the ones affected.
// A card that declared its target when activated (Slipstream Vault itself) is negated right away. Every other card chooses its target as it resolves,
// so each live card activation is tagged with the ally's UniqueID and the Vault's controller; AllowGeneratedTargetResolution() negates it if it then
// picks that ally. Triggered and activated abilities are not card activations and are left alone.
function GASlipstreamVaultNegateTargeting($vaultController, $allyUniqueID) {
    $allyUniqueID = intval($allyUniqueID);
    if($allyUniqueID <= 0) return;
    $effectStack = GetEffectStack();
    for($i = count($effectStack) - 1; $i >= 0; --$i) {
        $entry = $effectStack[$i] ?? null;
        if($entry === null || !empty($entry->removed)) continue;
        if(!in_array($entry->TriggerType ?? "", ["", "-"], true)) continue; // a trigger, not a card activation
        if(is_array($entry->TurnEffects ?? null) && in_array("CANT_BE_NEGATED", $entry->TurnEffects)) continue;
        if(!is_array($entry->Counters)) $entry->Counters = [];
        if($entry->CardID === "6ilt42sehq" && intval($entry->Counters["slipstreamTargetUID"] ?? 0) === $allyUniqueID) {
            NegateCardActivation($vaultController, "EffectStack-" . $i);
            continue;
        }
        $tag = $allyUniqueID . ":" . intval($vaultController) . ":" . $entry->CardID . ":" . intval($entry->Controller);
        $existing = strval($entry->Counters["vaultShield"] ?? "");
        $tags = $existing === "" ? [] : explode(";", $existing);
        if(!in_array($tag, $tags, true)) $tags[] = $tag;
        $entry->Counters["vaultShield"] = implode(";", $tags);
    }
}

// True when the activation resolving right now was tagged by a Slipstream Vault for one of the units in $selection (an "&"-joined mzID list); the
// activation is then negated (its handler stops, and the usual negation bookkeeping runs).
function GAVaultShieldNegatesResolvingActivation($selection) {
    $shield = strval(DecisionQueueController::GetVariable("vaultShield") ?? "");
    if($shield === "") return false;
    $shielded = [];
    foreach(explode(";", $shield) as $tag) {
        $parts = explode(":", $tag);
        if(count($parts) === 4) $shielded[intval($parts[0])] = ["vault" => intval($parts[1]), "cardID" => $parts[2], "controller" => intval($parts[3])];
    }
    foreach(explode("&", strval($selection)) as $mz) {
        if($mz === "" || $mz === "-") continue;
        $obj = GetZoneObject($mz);
        if($obj === null || !isset($obj->UniqueID)) continue;
        $info = $shielded[intval($obj->UniqueID)] ?? null;
        if($info === null) continue;
        DecisionQueueController::ClearVariable("vaultShield");
        $vaultController = $info["vault"];
        $cardID = $info["cardID"];
        $controller = $info["controller"];
        if($cardID !== "") {
            TrackCardActivationNegated($vaultController, $cardID, $controller);
            TriggerReversalsPolarity($controller, $cardID);
            QueueConstellatorySpireTrigger($vaultController);
            if($controller != $vaultController) TriggerMoonveilAndroidNegate($vaultController);
        }
        return true;
    }
    return false;
}

function NegateCardActivation($player, $targetMZ, $destinationMode = "default") {
    $target = GetZoneObject($targetMZ);
    if($target === null || $target->removed) return false;
    if(($target->TriggerType ?? '') === 'DTR_EVENT' && !empty($target->Counters['tristanIntentToken'])) {
        GATristanReleaseIntent(intval($target->Controller), $target->Counters['tristanIntentToken']);
    }
    if(!in_array($target->TriggerType ?? '', ['', '-'], true)) {
        $target->Remove();
        DecisionQueueController::CleanupRemovedCards();
        return true;
    }
    $cardID = $target->CardID;
    $controller = intval($target->Controller);
    $dest = NegatedActivationDestination($targetMZ, $destinationMode);
    global $playerID;
    $savedPlayerID = $playerID;
    $playerID = $controller;
    if (($target->TriggerType ?? '') === 'PREMIERE'
        || in_array('TEMPORARY_ACTIVATION_COPY', $target->TurnEffects ?? [], true)) $target->Remove();
    else MZMove($controller, $targetMZ, $dest);
    $playerID = $savedPlayerID;
    ReconcileEffectStackSourceZones();
    TrackCardActivationNegated($player, $cardID, $controller);
    TriggerReversalsPolarity($controller, $cardID);
    QueueConstellatorySpireTrigger($player);
    if($controller != $player) TriggerMoonveilAndroidNegate($player);
    DecisionQueueController::CleanupRemovedCards();
    return true;
}

/**
 * Re-arm PostResolutionCheck for $player after a deferred "negate unless X" decision
 * (pendingNegateTarget) has just been settled by whichever controller answered it.
 *
 * PostResolutionCheck guards itself against running while pendingNegateTarget is set (it
 * would otherwise resolve the next EffectStack entry before the answer determining that
 * entry's own fate — negated-and-banished vs. left to resolve normally — has come back from
 * the OTHER player's queue, which drains independently and is not visible to $player's
 * ExecuteStaticMethods loop). Once the Resolve/PayChoice handler clears pendingNegateTarget,
 * it must call this to actually continue $player's EffectStack processing — otherwise it
 * silently stalls forever, since the guarded-out PostResolutionCheck was already popped and
 * nothing else re-queues it.
 */
function ResumeEffectStackPostResolutionCheck($player) {
    DecisionQueueController::AddDecision($player, "CUSTOM", "PostResolutionCheck", 200);
    (new DecisionQueueController())->ExecuteStaticMethods($player, "-");
}

function QueueNegateActivation($player, $filters = [], $destinationMode = "default", $payAmount = -1, $handler = "NegateActivationResolve") {
    $targets = GetEffectStackActivationTargets($player, $filters);
    if(empty($targets)) return;
    DecisionQueueController::AddDecision($player, "MZCHOOSE", implode("&", $targets), 1, "Choose_activation_to_negate");
    DecisionQueueController::AddDecision($player, "CUSTOM", $handler . "|" . $destinationMode . "|" . intval($payAmount), 1);
}

function QueueNegateAllActivationsByCard($player, $cardID, $controller, $destinationMode = "default", $payAmount = -1, $enterSourceUniqueID = null) {
    $matches = [];
    $effectStack = GetEffectStack();
    for($i = 0; $i < count($effectStack); ++$i) {
        $obj = $effectStack[$i];
        if($obj === null || $obj->removed) continue;
        if(is_array($obj->TurnEffects ?? null) && in_array("CANT_BE_NEGATED", $obj->TurnEffects)) continue;
        if($obj->CardID !== $cardID) continue;
        if(intval($obj->Controller) !== intval($controller)) continue;
        if($enterSourceUniqueID !== null && (($obj->TriggerType ?? "") !== "ENTER"
            || intval($obj->TriggerSourceUniqueID ?? 0) !== intval($enterSourceUniqueID))) continue;
        $matches[] = "EffectStack-" . $i;
    }
    if(empty($matches)) return;

    DecisionQueueController::StoreVariable("NegateByCardTargets", implode(",", $matches));
    DecisionQueueController::StoreVariable("NegateByCardDestination", $destinationMode);
    DecisionQueueController::StoreVariable("NegateByCardPay", strval(intval($payAmount)));
    DecisionQueueController::StoreVariable("NegateByCardPlayer", strval($player));
    DecisionQueueController::AddDecision($player, "CUSTOM", "NegateByCardContinue|0", 1);
}

$customDQHandlers["NegateActivationResolve"] = function($player, $parts, $lastDecision) {
    if($lastDecision === "-" || $lastDecision === "" || $lastDecision === "PASS") return;
    $destinationMode = $parts[0] ?? "default";
    $payAmount = intval($parts[1] ?? -1);
    if($payAmount <= 0) {
        NegateCardActivation($player, $lastDecision, $destinationMode);
        return;
    }
    $target = GetZoneObject($lastDecision);
    if($target === null || $target->removed) return;
    DecisionQueueController::StoreVariable("pendingNegateTarget", $lastDecision);
    DecisionQueueController::StoreVariable("pendingNegateDestination", $destinationMode);
    DecisionQueueController::StoreVariable("pendingNegatePayAmount", strval($payAmount));
    $controller = intval($target->Controller);
    if(CountAvailableReservePayments($controller) < $payAmount) {
        NegateCardActivation($player, $lastDecision, $destinationMode);
        return;
    }
    DecisionQueueController::AddDecision($controller, "YESNO", "-", 100, "Pay_" . $payAmount . "_to_prevent_negate?");
    DecisionQueueController::AddDecision($controller, "CUSTOM", "NegateActivationPayChoice|" . $player, 100);
};

$customDQHandlers["NegateByCardContinue"] = function($player, $parts, $lastDecision) {
    $index = intval($parts[0] ?? 0);
    $targetsStr = DecisionQueueController::GetVariable("NegateByCardTargets") ?? "";
    if($targetsStr === "") return;
    $targets = array_values(array_filter(explode(",", $targetsStr), fn($v) => $v !== ""));
    if($index >= count($targets)) {
        DecisionQueueController::ClearVariable("NegateByCardTargets");
        DecisionQueueController::ClearVariable("NegateByCardDestination");
        DecisionQueueController::ClearVariable("NegateByCardPay");
        DecisionQueueController::ClearVariable("NegateByCardPlayer");
        DecisionQueueController::ClearVariable("NegateByCardCurrentIndex");
        DecisionQueueController::ClearVariable("NegateByCardCurrentTarget");
        ResumeEffectStackPostResolutionCheck($player);
        return;
    }

    $negatingPlayer = intval(DecisionQueueController::GetVariable("NegateByCardPlayer") ?? $player);
    $destinationMode = DecisionQueueController::GetVariable("NegateByCardDestination") ?? "default";
    $payAmount = intval(DecisionQueueController::GetVariable("NegateByCardPay") ?? "-1");
    $targetMZ = GARegulusStackRef($targets[$index]);
    $targetObj = $targetMZ === "" ? null : GetZoneObject($targetMZ);
    if($targetObj === null || $targetObj->removed) {
        DecisionQueueController::AddDecision($negatingPlayer, "CUSTOM", "NegateByCardContinue|" . ($index + 1), 1);
        return;
    }

    if($payAmount <= 0 || CountAvailableReservePayments(intval($targetObj->Controller)) < $payAmount) {
        NegateCardActivation($negatingPlayer, $targetMZ, $destinationMode);
        DecisionQueueController::AddDecision($negatingPlayer, "CUSTOM", "NegateByCardContinue|" . ($index + 1), 1);
        return;
    }

    DecisionQueueController::StoreVariable("NegateByCardCurrentIndex", strval($index));
    DecisionQueueController::StoreVariable("NegateByCardCurrentTarget", $targetMZ);
    DecisionQueueController::AddDecision(intval($targetObj->Controller), "YESNO", "-", 100,
        "Pay_" . $payAmount . "_to_prevent_negate?");
    DecisionQueueController::AddDecision(intval($targetObj->Controller), "CUSTOM", "NegateByCardPayChoice|" . $negatingPlayer, 100);
};

$customDQHandlers["NegateByCardPayChoice"] = function($payingPlayer, $parts, $lastDecision) {
    $negatingPlayer = intval($parts[0] ?? $payingPlayer);
    $targetMZ = DecisionQueueController::GetVariable("NegateByCardCurrentTarget");
    $destinationMode = DecisionQueueController::GetVariable("NegateByCardDestination") ?? "default";
    $payAmount = intval(DecisionQueueController::GetVariable("NegateByCardPay") ?? "0");
    $currentIndex = intval(DecisionQueueController::GetVariable("NegateByCardCurrentIndex") ?? "0");

    if($lastDecision === "YES" && QueuePreventNegateReserveSelection(
        $payingPlayer,
        $payAmount,
        "NegateByCardReserveSelected|" . $negatingPlayer,
        100
    )) {
        return;
    } else {
        NegateCardActivation($negatingPlayer, $targetMZ, $destinationMode);
    }
    DecisionQueueController::AddDecision($payingPlayer, "CUSTOM", "NegateByCardContinue|" . ($currentIndex + 1), 1);
};

$customDQHandlers["NegateByCardReserveSelected"] = function($payingPlayer, $parts, $lastDecision) {
    $negatingPlayer = intval($parts[0] ?? $payingPlayer);
    $targetMZ = DecisionQueueController::GetVariable("NegateByCardCurrentTarget");
    $destinationMode = DecisionQueueController::GetVariable("NegateByCardDestination") ?? "default";
    $payAmount = intval(DecisionQueueController::GetVariable("NegateByCardPay") ?? "0");
    $currentIndex = intval(DecisionQueueController::GetVariable("NegateByCardCurrentIndex") ?? "0");

    if(!ProcessReservePaymentSelections($payingPlayer, $lastDecision, $payAmount)) {
        NegateCardActivation($negatingPlayer, $targetMZ, $destinationMode);
    }
    DecisionQueueController::AddDecision($payingPlayer, "CUSTOM", "NegateByCardContinue|" . ($currentIndex + 1), 1);
};

$customDQHandlers["NegateActivationPayChoice"] = function($payingPlayer, $parts, $lastDecision) {
    $negatingPlayer = intval($parts[0] ?? $payingPlayer);
    $targetMZ = DecisionQueueController::GetVariable("pendingNegateTarget");
    $destinationMode = DecisionQueueController::GetVariable("pendingNegateDestination") ?? "default";
    $payAmount = intval(DecisionQueueController::GetVariable("pendingNegatePayAmount") ?? "0");

    if($lastDecision === "YES" && QueuePreventNegateReserveSelection(
        $payingPlayer,
        $payAmount,
        "NegateActivationReserveSelected|" . $negatingPlayer,
        100
    )) {
        return;
    } else {
        NegateCardActivation($negatingPlayer, $targetMZ, $destinationMode);
    }
    DecisionQueueController::ClearVariable("pendingNegateTarget");
    DecisionQueueController::ClearVariable("pendingNegateDestination");
    DecisionQueueController::ClearVariable("pendingNegatePayAmount");
    ResumeEffectStackPostResolutionCheck($negatingPlayer);
};

$customDQHandlers["NegateActivationReserveSelected"] = function($payingPlayer, $parts, $lastDecision) {
    $negatingPlayer = intval($parts[0] ?? $payingPlayer);
    $targetMZ = DecisionQueueController::GetVariable("pendingNegateTarget");
    $destinationMode = DecisionQueueController::GetVariable("pendingNegateDestination") ?? "default";
    $payAmount = intval(DecisionQueueController::GetVariable("pendingNegatePayAmount") ?? "0");

    if(!ProcessReservePaymentSelections($payingPlayer, $lastDecision, $payAmount)) {
        NegateCardActivation($negatingPlayer, $targetMZ, $destinationMode);
    }
    DecisionQueueController::ClearVariable("pendingNegateTarget");
    DecisionQueueController::ClearVariable("pendingNegateDestination");
    DecisionQueueController::ClearVariable("pendingNegatePayAmount");
    ResumeEffectStackPostResolutionCheck($negatingPlayer);
};

$customDQHandlers["NegateActivationTetherChoice"] = function($player, $parts, $lastDecision) {
    if($lastDecision === "-" || $lastDecision === "" || $lastDecision === "PASS") return;
    $target = GetZoneObject($lastDecision);
    if($target === null || $target->removed) return;
    DecisionQueueController::StoreVariable("pendingNegateTarget", $lastDecision);
    $controller = intval($target->Controller);
    DecisionQueueController::AddDecision($controller, "YESNO", "-", 1, "Take_unpreventable_damage_to_prevent_negate?");
    DecisionQueueController::AddDecision($controller, "CUSTOM", "NegateActivationTetherResolve|" . $player, 1);
};

$customDQHandlers["NegateActivationTetherResolve"] = function($controller, $parts, $lastDecision) {
    $negatingPlayer = intval($parts[0] ?? $controller);
    $targetMZ = DecisionQueueController::GetVariable("pendingNegateTarget");
    if($lastDecision === "YES") {
        $champMZ = FindChampionMZ($controller);
        if($champMZ !== null) DealUnpreventableDamage($negatingPlayer, "215upufyoz", $champMZ, 1 + PlayerLevel($negatingPlayer));
    } else {
        NegateCardActivation($negatingPlayer, $targetMZ, "default");
    }
    DecisionQueueController::ClearVariable("pendingNegateTarget");
    ResumeEffectStackPostResolutionCheck($negatingPlayer);
};

$customDQHandlers["NegateActivationDrawChoice"] = function($player, $parts, $lastDecision) {
    if($lastDecision === "-" || $lastDecision === "" || $lastDecision === "PASS") return;
    $target = GetZoneObject($lastDecision);
    if($target === null || $target->removed) return;
    DecisionQueueController::StoreVariable("pendingNegateTarget", $lastDecision);
    $controller = intval($target->Controller);
    DecisionQueueController::AddDecision($controller, "YESNO", "-", 1, "Let_opponent_draw_two_to_prevent_negate?");
    DecisionQueueController::AddDecision($controller, "CUSTOM", "NegateActivationDrawResolve|" . $player, 1);
};

$customDQHandlers["NegateActivationDrawResolve"] = function($controller, $parts, $lastDecision) {
    $negatingPlayer = intval($parts[0] ?? $controller);
    $targetMZ = DecisionQueueController::GetVariable("pendingNegateTarget");
    if($lastDecision === "YES") {
        Draw($negatingPlayer, 2);
    } else {
        NegateCardActivation($negatingPlayer, $targetMZ, "banish");
    }
    DecisionQueueController::ClearVariable("pendingNegateTarget");
    ResumeEffectStackPostResolutionCheck($negatingPlayer);
};

$customDQHandlers["NegateActivationSuffocatingChoice"] = function($player, $parts, $lastDecision) {
    if($lastDecision === "-" || $lastDecision === "" || $lastDecision === "PASS") return;
    $target = GetZoneObject($lastDecision);
    if($target === null || $target->removed) return;
    DecisionQueueController::StoreVariable("pendingNegateTarget", $lastDecision);
    $controller = intval($target->Controller);
    $damage = 3 + PlayerLevel($player);
    DecisionQueueController::AddDecision($controller, "YESNO", "-", 1,
        "Have_Suffocating_Ash_deal_" . $damage . "_unpreventable_damage_to_your_champion_to_prevent_negate?");
    DecisionQueueController::AddDecision($controller, "CUSTOM", "NegateActivationSuffocatingResolve|" . $player . "|" . $damage, 1);
};

$customDQHandlers["NegateActivationSuffocatingResolve"] = function($controller, $parts, $lastDecision) {
    $negatingPlayer = intval($parts[0] ?? $controller);
    $damage = intval($parts[1] ?? "0");
    $targetMZ = DecisionQueueController::GetVariable("pendingNegateTarget");
    if($lastDecision === "YES") {
        $champMZ = FindChampionMZ($controller);
        if($champMZ !== null && $damage > 0) {
            DealUnpreventableDamage($negatingPlayer, "d6xkecLJ5S", $champMZ, $damage);
        }
    } else {
        NegateCardActivation($negatingPlayer, $targetMZ, "default");
    }
    DecisionQueueController::ClearVariable("pendingNegateTarget");
    ResumeEffectStackPostResolutionCheck($negatingPlayer);
};

$customDQHandlers["BlossomingDenialFinal"] = function($player, $parts, $lastDecision) {
    $opponent = ($player == 1) ? 2 : 1;
    // Each opponent summons two Flowerbud tokens
    MZAddZone($opponent, "myField", "yn78t73w1p");
    MZAddZone($opponent, "myField", "yn78t73w1p");
    // [Level 5+] Recover X where X = phantasias on field
    if(PlayerLevel($player) >= 5) {
        $phantasiaCount = count(ZoneSearch("myField", ["PHANTASIA"])) + count(ZoneSearch("theirField", ["PHANTASIA"]));
        if($phantasiaCount > 0) RecoverChampion($player, $phantasiaCount);
    }
};

// Imperial Accord (1S7Q5fqX5u): negate advanced element unless pays (6), may banish negated card
$customDQHandlers["ImperialAccordNegate"] = function($player, $parts, $lastDecision) {
    if($lastDecision === "-" || $lastDecision === "" || $lastDecision === "PASS") return;
    $target = GetZoneObject($lastDecision);
    if($target === null || $target->removed) return;
    $cardID = $target->CardID;
    DecisionQueueController::StoreVariable("imperialAccordCardID", $cardID);
    $controller = intval($target->Controller);
    if(CountAvailableReservePayments($controller) < 6) {
        NegateCardActivation($player, $lastDecision, "default");
        return;
    }
    DecisionQueueController::StoreVariable("pendingNegateTarget", $lastDecision);
    DecisionQueueController::StoreVariable("pendingNegateDestination", "default");
    DecisionQueueController::StoreVariable("pendingNegatePayAmount", "6");
    DecisionQueueController::AddDecision($controller, "YESNO", "-", 1, "Pay_6_to_prevent_negate?");
    DecisionQueueController::AddDecision($controller, "CUSTOM", "ImperialAccordPayChoice|" . $player, 1);
};

$customDQHandlers["ImperialAccordPayChoice"] = function($payingPlayer, $parts, $lastDecision) {
    $negatingPlayer = intval($parts[0] ?? $payingPlayer);
    $targetMZ = DecisionQueueController::GetVariable("pendingNegateTarget");
    $payAmount = intval(DecisionQueueController::GetVariable("pendingNegatePayAmount") ?? "0");

    if($lastDecision === "YES" && QueuePreventNegateReserveSelection(
        $payingPlayer,
        $payAmount,
        "ImperialAccordReserveSelected|" . $negatingPlayer,
        1
    )) {
        return;
    } else {
        // Controller didn't pay — negate fires.
        NegateCardActivation($negatingPlayer, $targetMZ, "default");
    }
    DecisionQueueController::ClearVariable("pendingNegateTarget");
    DecisionQueueController::ClearVariable("pendingNegateDestination");
    DecisionQueueController::ClearVariable("pendingNegatePayAmount");
    ResumeEffectStackPostResolutionCheck($negatingPlayer);
};

$customDQHandlers["ImperialAccordReserveSelected"] = function($payingPlayer, $parts, $lastDecision) {
    $negatingPlayer = intval($parts[0] ?? $payingPlayer);
    $targetMZ = DecisionQueueController::GetVariable("pendingNegateTarget");
    $payAmount = intval(DecisionQueueController::GetVariable("pendingNegatePayAmount") ?? "0");

    if(ProcessReservePaymentSelections($payingPlayer, $lastDecision, $payAmount)) {
        // Controller paid — negate doesn't happen; clear stored card ID.
        DecisionQueueController::ClearVariable("imperialAccordCardID");
    } else {
        NegateCardActivation($negatingPlayer, $targetMZ, "default");
    }
    DecisionQueueController::ClearVariable("pendingNegateTarget");
    DecisionQueueController::ClearVariable("pendingNegateDestination");
    DecisionQueueController::ClearVariable("pendingNegatePayAmount");
    ResumeEffectStackPostResolutionCheck($negatingPlayer);
};

$customDQHandlers["ImperialAccordMayBanish"] = function($player, $parts, $lastDecision) {
    $cardID = DecisionQueueController::GetVariable("imperialAccordCardID");
    DecisionQueueController::ClearVariable("imperialAccordCardID");
    if(empty($cardID)) return;
    // Find card in opponent's graveyard
    $gy = GetZone("theirGraveyard");
    for($i = count($gy) - 1; $i >= 0; --$i) {
        if(!$gy[$i]->removed && $gy[$i]->CardID === $cardID) {
            DecisionQueueController::AddDecision($player, "MZMAYCHOOSE", "theirGraveyard-" . $i, 1, tooltip:"Banish_negated_card?");
            DecisionQueueController::AddDecision($player, "CUSTOM", "ImperialAccordBanish", 1);
            return;
        }
    }
};

$customDQHandlers["ImperialAccordBanish"] = function($player, $parts, $lastDecision) {
    if($lastDecision === "-" || $lastDecision === "" || $lastDecision === "PASS") return;
    $obj = GetZoneObject($lastDecision);
    if($obj === null || $obj->removed) return;
    MZMove(intval($obj->Controller), $lastDecision, "myBanish");
    DecisionQueueController::CleanupRemovedCards();
};

function QueueConstellatorySpireTrigger($player) {
    $field = GetField($player);
    for($i = 0; $i < count($field); ++$i) {
        if($field[$i]->removed || $field[$i]->CardID !== "yd609g44vm" || HasNoAbilities($field[$i]) || $field[$i]->Status != 2) continue;
        DecisionQueueController::AddDecision($player, "YESNO", "-", 1, "Rest_The_Constellatory_Spire_to_deal_2_damage?");
        DecisionQueueController::AddDecision($player, "CUSTOM", "ConstellatorySpireRest|" . $i, 1);
    }
}

$customDQHandlers["ConstellatorySpireRest"] = function($player, $parts, $lastDecision) {
    if($lastDecision !== "YES") return;
    $idx = intval($parts[0] ?? -1);
    $mzID = "myField-" . $idx;
    $spire = GetZoneObject($mzID);
    if($spire === null || $spire->removed || $spire->CardID !== "yd609g44vm" || $spire->Status != 2) return;
    ExhaustCard($player, $mzID);
    $targets = array_merge(ZoneSearch("myField", ["ALLY", "CHAMPION", "PHANTASIA"]), ZoneSearch("theirField", ["ALLY", "CHAMPION", "PHANTASIA"]));
    if(empty($targets)) return;
    DecisionQueueController::AddDecision($player, "MZCHOOSE", implode("&", $targets), 1, "Choose_unit_for_2_damage");
    DecisionQueueController::AddDecision($player, "CUSTOM", "ConstellatorySpireDamage", 1);
};

$customDQHandlers["ConstellatorySpireDamage"] = function($player, $parts, $lastDecision) {
    if($lastDecision === "-" || $lastDecision === "" || $lastDecision === "PASS") return;
    DealDamage($player, "yd609g44vm", $lastDecision, 2);
};

// =============================================================================
// Opportunity / Priority System
// =============================================================================

/**
 * Get the list of fast-speed cards a player can play from their hand.
 * Returns an array of mzID strings from the player's own perspective (e.g. "myHand-0").
 *
 * @param int $player The player to check.
 * @return array Array of mzID strings for fast-speed hand cards.
 */
// Cards with [Class Bonus] Fast Activation — cardID => required class(es)
$cbFastActivationCards = [
    "a5igwbsmks" => ["TAMER"], // Spirited Falconer
    "itwys9kf4r" => ["ASSASSIN"], // Cloaked Executioner
    "cqadnk9iz0" => ["TAMER"], // Baby Green Slime
    "2bbmoqk2c7" => ["GUARDIAN", "WARRIOR"], // Rose, Eternal Paragon (GUARDIAN, WARRIOR)
    "f0ht2tsn0y" => ["CLERIC"], // Astarte, Celestial Dawn
    "jozihslnhz" => ["ASSASSIN"], // Sinister Mindreaver
    "yky280mtts" => ["TAMER"], // Flamebreak Chorus
    "uPn9SZdqrr" => ["GUARDIAN"], // Gustguard Bastion
    "Rgg4dJYxnl" => ["CLERIC"], // Tend the Land
    "ysj63dw50a" => ["CLERIC", "TAMER"], // Convalescing Mare
    "xt6uaz6a7g" => ["ASSASSIN"], // Surveil the Winds
];

// Cards with unconditional Fast Activation (no class bonus required)
$unconditionalFastCards = [
    "aljx2ru1w3" => true, // Flashfire Horse
    "JeyOuhr3sj" => true, // Protector Raccoon
    "G8pN8Hackq" => true, // Aella, Zephyr's Hand
    "e8ygl32jef" => true, // Two of Spades
    "oye74ibwo8" => true, // Baleful Oblation
];

// Fast Activation printed as a line of its own ("[Class Bonus] **Fast Activation**", "[Level 2+] **Fast Activation**", "**Fast Activation**, **Ranged 2**"), as opposed to
// text that merely grants it to other cards ("the next Horse ally card you activate ... as though it had fast activation"). The two tables above only know the cards that were
// registered by hand; every other card that prints the keyword was never playable at fast speed. Returns the bracketed conditions on that line, or null when the card prints none.
// Champion-bonus conditions ([Merlin Bonus] ...) and counters ([Sheen 8+]) are not evaluated here: a card with one of those stays out of this path.
function PrintedFastActivationConditions($cardID) {
    static $cache = [];
    $cardID = strval($cardID);
    if(array_key_exists($cardID, $cache)) return $cache[$cardID];
    $text = strval(CardEffect($cardID));
    $result = null;
    if(preg_match('/(?:^|<br>|\n)\s*((?:\[[^\]]+\]\s*)*)\*{0,2}Fast Activation/i', $text, $m)) {
        $result = [];
        preg_match_all('/\[([^\]]+)\]/', $m[1], $conds);
        foreach($conds[1] as $c) {
            if(strcasecmp($c, "Class Bonus") === 0) $result[] = ["type" => "class"];
            else if(preg_match('/^Level (\d+)\+$/i', $c, $lv)) $result[] = ["type" => "level", "level" => intval($lv[1])];
            else $result[] = ["type" => "unsupported"];
        }
    }
    $cache[$cardID] = $result;
    return $result;
}

// "[Damage N+]": the champion has N or more damage on it (not damage taken this turn).
function ChampionDamageAtLeast($player, $amount) {
    $champion = GetPlayerChampion($player);
    return $champion !== null && intval($champion->Damage ?? 0) >= $amount;
}

function PrintedFastActivationActive($player, $cardID) {
    $conditions = PrintedFastActivationConditions($cardID);
    if($conditions === null) return false;
    foreach($conditions as $c) {
        if($c["type"] === "class") {
            if(!IsClassBonusActive($player, CardClasses($cardID))) return false;
        } else if($c["type"] === "level") {
            if(PlayerLevel($player) < $c["level"]) return false;
        } else {
            return false;
        }
    }
    return true;
}

function EncodeOpportunityAbilityChoice($mzID, $abilityIndex, $label = "") {
    $cleanLabel = trim(preg_replace('/\s+/', '_', str_replace(["@", "&", ":"], ["", "_", "-"], $label)));
    return $mzID . "@Activate-" . intval($abilityIndex) . ($cleanLabel !== "" ? "@" . $cleanLabel : "");
}

function DecodeOpportunityAbilityChoice($selection) {
    if(!is_string($selection) || $selection === "") return null;
    $parts = explode("@", $selection);
    if(count($parts) < 2) return null;
    $mzID = $parts[0];
    $payload = $parts[1] ?? "";
    if(strpos($payload, "Activate-") !== 0) return null;
    return [
        'mzID' => $mzID,
        'abilityIndex' => intval(substr($payload, strlen("Activate-")))
    ];
}

function GetPlayableFastAbilities($player) {
    global $playerID;
    global $Cardistry_Cards;
    $savedPlayerID = $playerID;
    $playerID = $player;
    // Abilities printed "Activate this ability only at slow speed" are refused while this listing is built (see GAIsSlowSpeed in GeneratedAbilityOverrides.php).
    $savedFastWindowContext = $GLOBALS['GAFastWindowAbilityContext'] ?? false;
    $GLOBALS['GAFastWindowAbilityContext'] = true;

    $choices = [];
    $existingFlash = GetFlashMessage();
    $abilityZones = [
        "myField" => GetField($player),
        "myIntent" => GetIntent($player),
        "theirField" => GetField($player === 1 ? 2 : 1),
    ];

    foreach($abilityZones as $zonePrefix => $zone) {
        foreach($zone as $i => $obj) {
            if($zonePrefix === "theirField" && !GAHasPublicActivatedAbility($obj)) continue;
            if($obj == null) continue;
            if($obj->removed || HasNoAbilities($obj)) continue;
            if($obj->CardID === "uvgflagxbb" && HasOpportunity($player)) continue;
            if($obj->CardID === "wCAIuvPOAT" && CountPreservedCardsInMaterial($player) < 5) continue;
            if(GetCounterCount($obj, "frenzy") > 0) continue;
            if(isset($Cardistry_Cards[$obj->CardID]) && isset($obj->Counters['cardistry_used'])) continue;

            $mzID = $zonePrefix . "-" . $i;
            GAApplyActivateAbilityCountOverrides();
            $staticAbilityCount = CardActivateAbilityCount($obj->CardID);
            $staticAbilityNames = CardActivateAbilityCountNames($obj->CardID);

            for($abilityIndex = 0; $abilityIndex < $staticAbilityCount; ++$abilityIndex) {
                $canActivate = CanActivateAbility($player, $mzID, $abilityIndex);
                SetFlashMessage($existingFlash);
                if(!$canActivate) continue;

                $label = $staticAbilityNames[$abilityIndex] ?? ("Ability_" . ($abilityIndex + 1));
                $choices[] = EncodeOpportunityAbilityChoice($mzID, $abilityIndex, $label);
            }

            $dynamicAbilitiesRaw = GetDynamicAbilities($obj);
            if($dynamicAbilitiesRaw === "" || $dynamicAbilitiesRaw === "[]") continue;

            $dynamicAbilities = json_decode($dynamicAbilitiesRaw, true);
            if(!is_array($dynamicAbilities)) continue;

            foreach($dynamicAbilities as $dynamicAbility) {
                $abilityIndex = intval($dynamicAbility['index'] ?? -1);
                if($abilityIndex < 0) continue;

                $canActivate = CanActivateAbility($player, $mzID, $abilityIndex);
                SetFlashMessage($existingFlash);
                if(!$canActivate) continue;

                $label = str_replace(" ", "_", $dynamicAbility['name'] ?? ("Ability_" . ($abilityIndex + 1)));
                $choices[] = EncodeOpportunityAbilityChoice($mzID, $abilityIndex, $label);
            }
        }
    }

    SetFlashMessage($existingFlash);
    $playerID = $savedPlayerID;
    $GLOBALS['GAFastWindowAbilityContext'] = $savedFastWindowContext;
    return $choices;
}

function GetPlayableFastHandAbilities($player) {
    global $playerID;
    $savedPlayerID = $playerID;
    $playerID = $player;

    $choices = [];
    $existingFlash = GetFlashMessage();
    $hand = &GetHand($player);
    for($i = 0; $i < count($hand); ++$i) {
        $obj = $hand[$i];
        if($obj === null || (isset($obj->removed) && $obj->removed)) continue;
        $mzID = "myHand-" . $i;
        if(!CanActivateOpportunityCard($player, $mzID, $obj)) continue;

        $staticAbilityCount = CardHandActivatedAbilityCount($obj->CardID);
        $staticAbilityNames = CardHandActivatedAbilityCountNames($obj->CardID);

        for($abilityIndex = 0; $abilityIndex < $staticAbilityCount; ++$abilityIndex) {
            $canActivate = CanHandActivateAbility($player, $mzID, $abilityIndex);
            SetFlashMessage($existingFlash);
            if(!$canActivate) continue;

            $label = $staticAbilityNames[$abilityIndex] ?? ("Ability_" . ($abilityIndex + 1));
            $choices[] = EncodeOpportunityAbilityChoice($mzID, $abilityIndex, $label);
        }
    }

    SetFlashMessage($existingFlash);
    $playerID = $savedPlayerID;
    return $choices;
}

function GetPlayableOpportunityChoices($player) {
    $choices = GetPlayableFastCards($player);
    $abilityChoices = GetPlayableFastAbilities($player);
    if(!empty($abilityChoices)) $choices = array_merge($choices, $abilityChoices);
    $handAbilityChoices = GetPlayableFastHandAbilities($player);
    if(!empty($handAbilityChoices)) $choices = array_merge($choices, $handAbilityChoices);
    return $choices;
}

function ResolveOpportunitySelection($player, $selection) {
    $abilityChoice = DecodeOpportunityAbilityChoice($selection);
    if($abilityChoice !== null) {
        $sourceObj = GetZoneObject($abilityChoice['mzID']);
        if($sourceObj !== null && isset($sourceObj->Location) && $sourceObj->Location === "Hand") {
            HandActivatedAbility($player, $abilityChoice['mzID'], $abilityChoice['abilityIndex']);
        } else {
            // Chosen from a response window: a slow-speed-only ability must still be refused here.
            $GLOBALS['GAFastWindowAbilityContext'] = true;
            ActivateAbility($player, $abilityChoice['mzID'], $abilityChoice['abilityIndex']);
            $GLOBALS['GAFastWindowAbilityContext'] = false;
        }
        ResumeIdleEffectStackIfNeeded();
        return true;
    }

    if(TryResolveOpportunityActionMapSelection($player, $selection)) {
        ResumeIdleEffectStackIfNeeded();
        return true;
    }

    // A Stifling Trap picked from memory can only ever be the Class Bonus alternate cost (it has no way to
    // pay reserve from memory); never fall through to the generic reserve-paying ActivateCard() below.
    if(is_string($selection) && strpos($selection, "myMemory-") === 0) {
        $memObj = GetZoneObject($selection);
        if($memObj !== null && empty($memObj->removed) && MemoryTrapConfig($memObj->CardID) !== null) {
            TryStiflingTrapMemory($player, $selection);
            ResumeIdleEffectStackIfNeeded();
            return true;
        }
    }

    if(TryLostPromisesMemory($player, $selection) || TryGlimmerCast($player, $selection)) {
        ResumeIdleEffectStackIfNeeded();
        return true;
    }

    ActivateCard($player, $selection, false);
    ResumeIdleEffectStackIfNeeded();
    return true;
}

function CanActivateOpportunityCard($player, $mzID, $obj) {
    $existingFlash = GetFlashMessage();
    $opponent = ($player == 1) ? 2 : 1;

    // Corhazi Outlook lockdown: blocks all activations.
    if(GlobalEffectCount($opponent, "rw8qq1uwq8-lockdown") > 0) {
        SetFlashMessage($existingFlash);
        return false;
    }

    // Reuse the shared selection legality gate to avoid diverging checks.
    if(!CanActivateCardForSelection($player, $obj, true)) {
        SetFlashMessage($existingFlash);
        return false;
    }

    SetFlashMessage($existingFlash);
    return true;
}

function CanUseDiaoChanMemoryFastCast($player, $mzID, $obj) {
    if($obj === null || (isset($obj->removed) && $obj->removed)) return false;
    if(!PropertyContains(CardSubtypes($obj->CardID), "REACTION")) return false;
    if(!PropertyContains(CardSubtypes($obj->CardID), "SPELL")) return false;
    if(!CanActivateOpportunityCard($player, $mzID, $obj)) return false;

    $champObj = GetPlayerChampion($player);
    if($champObj === null || $champObj->Status != 2 || HasNoAbilities($champObj)) return false;

    $glimmerCount = GetCounterCount($champObj, "glimmer");
    $spellCost = CalculateActivationReserveCost($player, $obj, true);
    if($spellCost > $glimmerCount) return false;

    $existingFlash = GetFlashMessage();
    $canActivate = CanActivateCard($player, $mzID, true);
    SetFlashMessage($existingFlash);
    return $canActivate;
}

function TryResolveOpportunityActionMapSelection($player, $selection) {
    if(!is_string($selection) || $selection === "") return false;
    $isZoneSelection = strpos($selection, "myGraveyard-") === 0
        || strpos($selection, "myBanish-") === 0;
    if(!$isZoneSelection) return false;

    global $playerID;
    $savedPlayerID = $playerID;
    $playerID = $player;
    $result = ActionMap($selection, true);
    $playerID = $savedPlayerID;
    return $result === "PLAY";
}

function CanUseFastOpportunityGraveyardCard($player, $mzID, $obj) {
    if($obj === null || (isset($obj->removed) && $obj->removed)) return false;
    if(CardSpeed($obj->CardID) !== true) return false;
    if(!CanActivateOpportunityCard($player, $mzID, $obj)) return false;
    if(IsGraveyardAbilitySuppressed($player, $obj->CardID)) return false;

    if($obj->CardID === "w7o3agvvnc") {
        return IsClassBonusActive($player, ["CLERIC", "MAGE"]) && CanPayRestChampionCost($player);
    }

    if($obj->CardID === "MG8QoeZBXY") {
        return IsClassBonusActive($player, ["RANGER"])
            && CountAvailableReservePayments($player) >= 3
            && !empty(GetAetherwingWeapons($player));
    }

    if(CanPayEphemerate($player, $obj->CardID,$obj)) return true;
    return false;
}

function CanUseFastOpportunityBanishCard($player, $mzID, $obj) {
    if(GAIsCompiled($obj)) return GACanActivateCompiled($player, $obj, true);
    if($obj === null || (isset($obj->removed) && $obj->removed)) return false;
    if(CardSpeed($obj->CardID) !== true) return false;
    if(!CanActivateOpportunityCard($player, $mzID, $obj)) return false;
    $turnEffects = $obj->TurnEffects ?? [];

    if($obj->CardID === "w7o3agvvnc") {
        return IsClassBonusActive($player, ["CLERIC", "MAGE"]) && CanPayRestChampionCost($player);
    }

    if($obj->CardID === "uutqo9hm33" && GetCounterCount($obj, "charge") > 0) return true;
    if($obj->CardID === "RhSPMn8Lix" && in_array("_ignitionDraw", $turnEffects)) return true;
    if($obj->CardID === "5Xfg69S1XX" && in_array("_seethingIntercession", $turnEffects)) return true;
    if($obj->CardID === "fjpimrl974" && in_array("_ashenRiffle", $turnEffects)) return true;
    return false;
}

function GetPlayableFastCards($player) {
    global $playerID;
    global $cbFastActivationCards, $unconditionalFastCards;
    $savedPlayerID = $playerID;
    $playerID = $player;

    $hand = &GetHand($player);
    $fastCards = [];
    for($i = 0; $i < count($hand); $i++) {
        $obj = $hand[$i];
        if($obj === null || (isset($obj->removed) && $obj->removed)) continue;
        $cardID = strval($obj->CardID ?? "");
        $cardIDLower = strtolower($cardID);
        $mzID = "myHand-" . $i;
        if(!CanActivateOpportunityCard($player, $mzID, $obj)) continue;
        $speed = CardSpeed($cardID);
        $cbFastClasses = $cbFastActivationCards[$cardID] ?? ($cbFastActivationCards[$cardIDLower] ?? null);
        $isUnconditionalFast = isset($unconditionalFastCards[$cardID]) || isset($unconditionalFastCards[$cardIDLower]) || PrintedFastActivationActive($player, $cardID);
        if($speed === true) {
            // Check if player can afford the reserve cost
            if(CanAffordCardActivation($player, $obj)) {
                $fastCards[] = $mzID;
            }
        } elseif($cbFastClasses !== null && IsClassBonusActive($player, $cbFastClasses)) {
            // Check if player can afford the reserve cost
            if(CanAffordCardActivation($player, $obj)) {
                $fastCards[] = $mzID;
            }
        } elseif($isUnconditionalFast) {
            // Check if player can afford the reserve cost
            if(CanAffordCardActivation($player, $obj)) {
                $fastCards[] = $mzID;
            }
        } elseif($obj->CardID === "zeig1e49wb" && GetShiftingCurrents($player) === "NORTH") {
            // Solar Pinnacle: Fast Activation while SC faces North
            if(CanAffordCardActivation($player, $obj)) {
                $fastCards[] = $mzID;
            }
        } elseif($obj->CardID === "yrzexkW5Ej" && GetCurrentPhase() === "BREC" && $player != GetTurnPlayer()) {
            // Sink the Mind: may be activated during an opponent's recollection phase
            // (the REC_START window opens while the phase code is "BREC")
            if(CanAffordCardActivation($player, $obj)) {
                $fastCards[] = $mzID;
            }
        } elseif($obj->CardID === "0oyxjld8jh") {
            // Guan Yu, Prime Exemplar: Fast Activation if a Human ally you controlled died this turn
            $deadAllies = AllyDestroyedTurnCards($player);
            $hasHumanDeath = false;
            foreach($deadAllies as $deadCardID => $deadCount) {
                if(PropertyContains(CardSubtypes($deadCardID), "HUMAN")) {
                    $hasHumanDeath = true;
                    break;
                }
            }
            if($hasHumanDeath && CanAffordCardActivation($player, $obj)) {
                $fastCards[] = $mzID;
            }
        } elseif(GAStaticProperty($player, "fastActivation", $obj) > 0) {
            if(CanAffordCardActivation($player, $obj)) $fastCards[] = $mzID;
        } elseif(GlobalEffectCount($player, "w1wgpeifd0") > 0 && PropertyContains(CardType($obj->CardID), "ALLY")) {
            // Expeditious Opening: next ally activated this turn gets fast activation
            if(CanAffordCardActivation($player, $obj)) {
                $fastCards[] = $mzID;
            }
        } elseif(GlobalEffectCount($player, "t4owmcva0f") > 0
            && PropertyContains(CardType($obj->CardID), "ACTION")
            && PropertyContains(CardClasses($obj->CardID), "RANGER")) {
            // Bombastic Sprint: next Ranger action activated this turn gets fast activation
            if(CanAffordCardActivation($player, $obj)) {
                $fastCards[] = $mzID;
            }
        } elseif(GlobalEffectCount($player, "6yW2zOwWmU") > 0) {
            // Accelerate: next card you activate this turn gets fast activation
            if(CanAffordCardActivation($player, $obj)) {
                $fastCards[] = $mzID;
            }
        } elseif($obj->CardID === "B1EbF6jcYF" && IsAliceBonusActive($player)) {
            // Golden Gambit: [Alice Bonus] Fast Activation
            if(CanAffordCardActivation($player, $obj)) {
                $fastCards[] = $mzID;
            }
        } elseif($obj->CardID === "Erpyb3AGgp" && IsMerlinBonusActive($player) && GetSheenCount($player) >= 8) {
            // Conjuring Fluorescence: [Merlin Bonus] [Sheen 8+] Fast Activation
            if(CanAffordCardActivation($player, $obj)) {
                $fastCards[] = $mzID;
            }
        } elseif($obj->CardID === "kJoyEo9Ls1" && IsArisannaBonusActive($player)) {
            // Apothecary's Harvest: [Arisanna Bonus] Fast Activation
            if(CanAffordCardActivation($player, $obj)) {
                $fastCards[] = $mzID;
            }
        } elseif($obj->CardID === "pvzvqx16w4" && ChampionDamageAtLeast($player, 35)) {
            // Annihilation: [Damage 35+] Fast Activation
            if(CanAffordCardActivation($player, $obj)) {
                $fastCards[] = $mzID;
            }
        }
    }

    // Diao Chan inherited ability: include eligible Reaction Spells from memory
    // Only when it's the opponent's turn, champion is awake, and has glimmer
    $turnPlayer = GetTurnPlayer();
    if($player != $turnPlayer && ChampionHasInLineage($player, "00xbh8oc00")) {
        $champObj = GetPlayerChampion($player);
        if($champObj !== null && $champObj->Status == 2 && !HasNoAbilities($champObj)) {
            $glimmerCount = GetCounterCount($champObj, "glimmer");
            if($glimmerCount > 0) {
                $memory = &GetMemory($player);
                for($mi = 0; $mi < count($memory); ++$mi) {
                    if(isset($memory[$mi]->removed) && $memory[$mi]->removed) continue;
                    $memMzID = "myMemory-" . $mi;
                    if(CanUseDiaoChanMemoryFastCast($player, $memMzID, $memory[$mi])) {
                        $fastCards[] = $memMzID;
                    }
                }
            }
        }
    }

    // Lost Promises (gN8uFKSip0): [Alice Bonus] while champion is defending,
    // banish 6 from GY → activate from memory without paying reserve cost
    if($player != $turnPlayer && IsAliceBonusActive($player) && IsChampionBeingAttacked($player)) {
        $gy = GetZone("myGraveyard");
        $gyCount = 0;
        foreach($gy as $gyObj) {
            if($gyObj === null || (isset($gyObj->removed) && $gyObj->removed)) continue;
            $gyCount++;
        }
        if($gyCount >= 6) {
            $memory = &GetMemory($player);
            for($mi = 0; $mi < count($memory); ++$mi) {
                if(isset($memory[$mi]->removed) && $memory[$mi]->removed) continue;
                if($memory[$mi]->CardID === "gN8uFKSip0") {
                    $fastCards[] = "myMemory-" . $mi;
                }
            }
        }
    }

    // Stifling Trap (z5exbwdp7q): [Class Bonus] if it's not your turn, remove two preparation counters
    // from your champion to activate it from MEMORY without paying its reserve cost.
    if($player != $turnPlayer) {
        $memory = &GetMemory($player);
        for($mi = 0; $mi < count($memory); ++$mi) {
            if($memory[$mi] === null || (isset($memory[$mi]->removed) && $memory[$mi]->removed)) continue;
            $memMzID = "myMemory-" . $mi;
            if(CanUseStiflingTrapMemoryActivation($player, $memMzID, $memory[$mi])) {
                $fastCards[] = $memMzID;
            }
        }
    }

    $graveyard = GetZone("myGraveyard");
    for($gi = 0; $gi < count($graveyard); ++$gi) {
        $gyObj = $graveyard[$gi];
        if($gyObj === null || (isset($gyObj->removed) && $gyObj->removed)) continue;
        $mzID = "myGraveyard-" . $gi;
        if(CanUseFastOpportunityGraveyardCard($player, $mzID, $gyObj)) {
            $fastCards[] = $mzID;
        }
    }

    $banish = GetZone("myBanish");
    for($bi = 0; $bi < count($banish); ++$bi) {
        $bObj = $banish[$bi];
        if($bObj === null || (isset($bObj->removed) && $bObj->removed)) continue;
        $mzID = "myBanish-" . $bi;
        if(CanUseFastOpportunityBanishCard($player, $mzID, $bObj)) {
            $fastCards[] = $mzID;
        }
    }

    $playerID = $savedPlayerID;
    return $fastCards;
}

// --- EffectStack Opportunity ---------------------------------------------------
// After a card enters the EffectStack, the player who activated it gets priority
// first (they can chain more fast cards), then the opponent. Both must pass for
// the topmost card to resolve.

/**
 * Stifling Trap (z5exbwdp7q): "[Class Bonus] If it's not your turn, you may remove two preparation
 * counters from your champion to activate this card from your memory without paying its reserve cost."
 * The alternate cost only waives the RESERVE cost: element requirement, lockdowns and every other
 * activation gate still apply (checked here, without side effects, so the counters are never spent on
 * an activation that would then be refused). Reaction speed is what lets it be used in a priority window.
 */
// The same alternate cost exists on the other Traps ("[Class Bonus] If it's not your turn, you may remove a preparation counter from your champion to activate this card from your memory without paying its
// reserve cost"): Scorching Trap (wjbqjdmthh) and Collapsing Trap (v2214upufo) remove ONE counter. 'target' is the "is there anything to target" precheck so the counters are never spent on a refused activation.
function MemoryTrapConfig($cardID) {
    switch($cardID) {
        case "z5exbwdp7q": return ['counters' => 2, 'target' => fn() => !empty(array_merge(ZoneSearch("myField", ["ALLY"]), ZoneSearch("theirField", ["ALLY"])))];
        case "wjbqjdmthh": return ['counters' => 1, 'target' => fn() => function_exists('IsCombatActive') && IsCombatActive()];
        case "v2214upufo": return ['counters' => 1, 'target' => fn() => true];
    }
    return null;
}

function StiflingTrapAlternateCostPayable($player, $cardID = "z5exbwdp7q") {
    if($player == GetTurnPlayer()) return false;
    $config = MemoryTrapConfig($cardID);
    if($config === null) return false;
    global $playerID;
    $savedPlayerID = $playerID;
    $playerID = $player;
    $classBonus = IsClassBonusActive($player, explode(",", CardClasses($cardID)));
    $champMZ = $classBonus ? FindChampionMZ($player) : null;
    $champObj = $champMZ !== null ? GetZoneObject($champMZ) : null;
    $payable = $champObj !== null && empty($champObj->removed) && GetCounterCount($champObj, "preparation") >= $config['counters'];
    $playerID = $savedPlayerID;
    return $payable;
}

function CanUseStiflingTrapMemoryActivation($player, $mzID, $obj) {
    if($obj === null || (isset($obj->removed) && $obj->removed)) return false;
    $config = MemoryTrapConfig($obj->CardID);
    if($config === null) return false;
    if(!StiflingTrapAlternateCostPayable($player, $obj->CardID)) return false;
    if(!CanActivateOpportunityCard($player, $mzID, $obj)) return false;
    // The counters must not be spent on an activation with nothing to target (Stifling Trap: an ally; Scorching Trap: an attacking unit).
    if(!$config['target']()) return false;
    // Pre-announcement gates with ignoreCost (the reserve cost is the part being waived).
    return !ActivationRefusedBeforeStart($player, $obj, true, true);
}

/**
 * Activate Stifling Trap from memory via the Class Bonus alternate cost: remove two preparation counters
 * from the champion, then move the card to hand and activate it with ignoreCost (same shape as the
 * Diao Chan glimmer cast; the source zone is forced to memory for "from memory" checks).
 * Returns true if the activation was initiated.
 */
function TryStiflingTrapMemory($player, $mzID) {
    if(strpos($mzID, "myMemory-") !== 0) return false;
    $obj = GetZoneObject($mzID);
    if($obj === null || !empty($obj->removed) || MemoryTrapConfig($obj->CardID) === null) return false;
    if(!CanUseStiflingTrapMemoryActivation($player, $mzID, $obj)) return false;
    $champMZ = FindChampionMZ($player);
    if($champMZ === null) return false;
    RemoveCounters($player, $champMZ, "preparation", MemoryTrapConfig($obj->CardID)['counters']);
    DecisionQueueController::StoreVariable("activationSourceZoneOverride", "myMemory");
    MZMove($player, $mzID, "myHand");
    $hand = &GetHand($player);
    $handIdx = count($hand) - 1;
    ActivateCard($player, "myHand-" . $handIdx, true);
    return true;
}

/**
 * Try to activate Lost Promises (gN8uFKSip0) from memory via the banish-6 alternate cost.
 * Returns true if the activation was initiated (caller should not call ActivateCard after this).
 * @param int    $player The player trying to use Lost Promises
 * @param string $mzID   The selected card's mzID (expected "myMemory-N")
 */
function TryLostPromisesMemory($player, $mzID) {
    if(strpos($mzID, "myMemory-") !== 0) return false;
    $obj = GetZoneObject($mzID);
    if($obj === null || $obj->removed || $obj->CardID !== "gN8uFKSip0") return false;
    if(!IsAliceBonusActive($player)) return false;
    if(!IsChampionBeingAttacked($player)) return false;
    $gy = GetZone("myGraveyard");
    $gyCount = 0;
    foreach($gy as $gyObj) {
        if($gyObj === null || (isset($gyObj->removed) && $gyObj->removed)) continue;
        $gyCount++;
    }
    if($gyCount < 6) return false;
    LostPromisesBanishLoop($player, 6, $mzID);
    return true;
}

/**
 * DQ handler: After a card is placed on the EffectStack and costs are paid,
 * grant Opportunity. Per rules, the player who activated receives priority first.
 *
 * $player = the player who just placed a card on the EffectStack.
 */
$customDQHandlers["EffectStackOpportunity"] = function($player, $parts, $lastDecision) {
    DecisionQueueController::ClearVariable("cblArcaneReserveCard");
    ReconcileEffectStackSourceZones();
    DecisionQueueController::CleanupRemovedCards();
    $effectStack = GetLiveEffectStackEntries();
    if(empty($effectStack)) return;

    $activation = $effectStack[count($effectStack) - 1];
    if(in_array($activation->TriggerType ?? "", ["", "-"], true)
        && empty($activation->Counters["activationDeclared"])) {
        if(GACompletePostCostTargets(intval($activation->Controller), $activation)) return;
        $activation->Counters["activationDeclared"] = 1;
        DecisionQueueController::StoreVariable('DispatchingActivation', 'YES');
        BeginTriggeredAbilityBatch();
        foreach(json_decode($activation->Counters['activationCostTriggers'] ?? '[]', true) ?: [] as $entry) {
            QueueTriggeredAbility($entry['player'], $entry['cardID'], $entry['triggerType'], $entry['context'], $entry['sourceMZ']);
        }
        unset($activation->Counters['activationCostTriggers']);
        GAActivationCompleted(intval($activation->Controller), $activation);
        GAQueueSongPremiere($activation);
        DispatchMacroListeners("CardActivationDeclared", intval($activation->Controller), [
            "cardID" => $activation->CardID, "element" => EffectiveCardElement($activation),
            "type" => EffectiveCardType($activation),
            "targets" => $activation->Counters['activationTargets'] ?? '{}',
        ], ["Field", "GlobalEffects"]);
        EndTriggeredAbilityBatch();
        DecisionQueueController::ClearVariable('DispatchingActivation');
        if(DecisionQueueController::GetVariable('PendingTriggerOrderGroup')) return;
    }
    if(GADeclarePendingPremiereTargets()) return;
    if(GACBLDeclarePendingTargets()) return;
    if(!QueueEffectStackOpportunityRound($player, GetEffectStackWindowId())) {
        ResolveTopOfEffectStack();
    }
};

/**
 * DQ handler: active player responded to EffectStack Opportunity.
 * $parts[0] = the other player's ID.
 */
$customDQHandlers["EffectStackActiveResponse"] = function($player, $parts, $lastDecision) {
    $otherPlayer = intval($parts[0]);
    if($lastDecision === "-" || $lastDecision === "" || $lastDecision === "PASS") {
        // Active player passed, check opponent
        $fastCards = GetPlayableOpportunityChoices($otherPlayer);
        if(!QueueShortcutAwareMayChoose($otherPlayer, $fastCards, "EffectStackOpponentResponse", [], GetEffectStackWindowId())) {
            // Both passed (opponent has no cards), resolve
            ResolveTopOfEffectStack();
        }
    } else {
        // Active player took a fast action — they keep priority
        ResolveOpportunitySelection($player, $lastDecision);
    }
};

/**
 * DQ handler: opponent responded to EffectStack Opportunity.
 */
$customDQHandlers["EffectStackOpponentResponse"] = function($player, $parts, $lastDecision) {
    if($lastDecision === "-" || $lastDecision === "" || $lastDecision === "PASS") {
        // Both players passed, resolve top of stack
        ResolveTopOfEffectStack();
    } else {
        // Opponent took a fast action — they get priority
        ResolveOpportunitySelection($player, $lastDecision);
    }
};

/**
 * DQ handler: After a card resolves from the EffectStack and all its abilities
 * finish, check whether there are more cards on the stack to resolve.
 * If stack is non-empty, grant Opportunity (turn player gets priority first after resolution).
 * If stack is empty, check for a pending Opportunity window (combat/ability) and re-grant it.
 *
 * Uses high block (200) so it runs after any ability decisions queued on THIS SAME player's
 * queue (block 1-100). That's not enough on its own for a "negate unless X" effect
 * (NegateActivationDrawChoice/PayChoice/TetherChoice/SuffocatingChoice, ImperialAccordNegate):
 * those defer the actual YES/NO to the TARGET's controller, which is queued on a different
 * player's queue and drains independently — invisible to this player's ExecuteStaticMethods
 * loop, which would otherwise fall straight through to resolving the next EffectStack entry
 * (deciding the very target's fate the deferred answer was supposed to control) before that
 * answer ever comes back. So also bail here while pendingNegateTarget is set; the
 * Resolve/PayChoice handler that eventually clears it calls ResumeEffectStackPostResolutionCheck()
 * to pick this back up once the target's fate is actually settled.
 */
$customDQHandlers["PostResolutionCheck"] = function($player, $parts, $lastDecision) {
    // A cross-controller pay-or-negate choice must settle before stack priority resumes.
    $pendingByCardTarget = DecisionQueueController::GetVariable("NegateByCardCurrentTarget");
    if($pendingByCardTarget !== null && $pendingByCardTarget !== "") return;
    $pendingNegateTarget = DecisionQueueController::GetVariable("pendingNegateTarget");
    if($pendingNegateTarget !== null && $pendingNegateTarget !== "") {
        return;
    }
    GAClearResolvingActions();
    DecisionQueueController::StoreVariable("isImbued", "NO");
    ClearDamageSourcesDealtThisResolution();
    ReconcileEffectStackSourceZones();
    ReconcileEffectStackImbued();
    DecisionQueueController::CleanupRemovedCards();
    $effectStack = GetLiveEffectStackEntries();

    if(!empty($effectStack)) {
        // More cards to resolve — turn player gets priority first (per rules)
        $turnPlayer = GetTurnPlayer();
        if(!QueueEffectStackOpportunityRound($turnPlayer, GetEffectStackWindowId())) {
            ResolveTopOfEffectStack();
        }
    } else {
        $consumedOuterWindow = DecisionQueueController::GetVariable("ConsumedOuterOpportunityWindow");
        if($consumedOuterWindow === "YES") {
            $pendingHandler = DecisionQueueController::GetVariable("PendingOpportunityHandler");
            DecisionQueueController::ClearVariable("ConsumedOuterOpportunityWindow");
            $firstPlayer = intval(DecisionQueueController::GetVariable("PendingOpportunityFirstPlayer") ?? GetTurnPlayer());
            $nextPlayer = intval(DecisionQueueController::GetVariable("PendingOpportunityNextPlayer") ?? GetTurnPlayer());
            $pendingWindow = InferOpportunityWindowId($pendingHandler, $firstPlayer, $nextPlayer);
            if(ShouldResumeConsumedOuterOpportunity($pendingHandler, $pendingWindow)) {
                GrantOpportunityWindow($firstPlayer, $pendingHandler, $nextPlayer, $pendingWindow);
                return;
            }
            ClearOpportunityVariables();
            return;
        }

        // Stack is empty — check for a pending Opportunity window (combat/ability)
        $pendingHandler = DecisionQueueController::GetVariable("PendingOpportunityHandler");
        if($pendingHandler !== null && $pendingHandler !== "") {
            $firstPlayer = intval(DecisionQueueController::GetVariable("PendingOpportunityFirstPlayer") ?? GetTurnPlayer());
            $nextPlayer = intval(DecisionQueueController::GetVariable("PendingOpportunityNextPlayer") ?? GetTurnPlayer());
            $pendingWindow = InferOpportunityWindowId($pendingHandler, $firstPlayer, $nextPlayer);
            // Re-grant the Opportunity window (re-checks fast cards for both players)
            GrantOpportunityWindow($firstPlayer, $pendingHandler, $nextPlayer, $pendingWindow);
        }
    }
};

/**
 * Normalize a "my"/"their"-prefixed mzID string so it's unambiguous regardless of who's
 * the ambient viewer at the moment it's read back.
 *
 * "my"/"their" zone names are only meaningful relative to whatever the ambient global
 * $playerID happens to be *at the moment they're resolved*, not to who they were written
 * down by. ResolveTopOfEffectStack() always sets $playerID = $cardOwner (the trigger's
 * controller) right before firing a deferred ability -- so any mzID captured into a
 * QueueTriggeredAbility() context must be re-expressed relative to that same controller
 * *at capture time*, or it can silently flip meaning once replayed under a different
 * ambient $playerID than was active when it was captured.
 *
 * @param string $mzID       A "my"/"their"-prefixed zone reference (or a global zone, unaffected).
 * @param int    $controller The player this trigger's ability will run as (matches the
 *                            Controller passed to QueueTriggeredAbility).
 */
function NormalizeMzIDForController($mzID, $controller) {
    global $playerID;
    return (intval($controller) === intval($playerID)) ? $mzID : FlipZonePerspective($mzID);
}

/*
 * CONVENTION for an mzID parked in a DecisionQueueController variable (or any other stored
 * context) that a DIFFERENT player's decision handler will read later -- e.g. "unless an
 * opponent pays (N)" cards, where the stored object belongs to the caster/attacker but the
 * handler runs inside the opponent's own action (ambient $playerID == the handler's $player):
 *   - STORE it expressed relative to the player whose handler will read it:
 *         StoreVariable("X", NormalizeMzIDForController($mzRelativeToAmbient, $handlerPlayer));
 *     (so "myField-0" written by the caster becomes "theirField-0" for the opponent's handler).
 *   - READ it back through NormalizeMZForPlayerPerspective($player, $stored) (GameLogic.php), which
 *     is a no-op when the handler's $player is the ambient $playerID and flips otherwise.
 * Never store a raw "myX-N"/"theirX-N" and resolve it unconverted in another player's handler:
 * it silently points at the wrong object (Shifting Mirage's stealth landed on the opponent's
 * champion; Gloamspire Headhunter destroyed itself instead of the hit ally). Combat's own
 * CombatAttacker/CombatTarget/CombatWeapon variables follow the attacker-relative variant of the
 * same idea: read them through GetCombatAttackerMZ()/GetCombatTargetMZ(), which re-localize via
 * CombatAttackerPlayer.
 */

/**
 * Generic helper to queue a triggered ability onto the EffectStack instead of firing it
 * synchronously. This is the shared primitive for moving a trigger type off the old
 * "look up the dispatch table and call it immediately" pattern and onto the stack, so
 * both players get a real Opportunity window (and, for simultaneous triggers, proper
 * turn-order stacking) before it resolves.
 *
 * $context is an associative array of ambient DQ variables (e.g. "mzID", or a card-specific
 * snapshot value like a counter count read off the source object before it left the field)
 * that the deferred ability closure will need. It's captured here -- at queue time, while the
 * relevant game state is still fresh -- and stored on the stack entry's own Counters slot
 * (a free-form JSON field, unused by any real card mechanic on EffectStack objects), then
 * replayed into DQ variables by ResolveTopOfEffectStack() right before the closure runs.
 * This avoids the entries clobbering each other's ambient state when multiple triggers of
 * different kinds are queued back to back. Any "my"/"their"-prefixed mzID in $context must
 * already be normalized via NormalizeMzIDForController() before being passed in here.
 *
 * If called between BeginTriggeredAbilityBatch()/EndTriggeredAbilityBatch(), the push is deferred:
 * see those functions' docblocks for why (letting the controller choose stacking order among
 * their own simultaneous triggers) and how (grouping by controller, an interactive choice for
 * any group of 2+, immediate push for groups of 1 -- identical to the unbatched path below).
 *
 * @param int         $player      The ability's controller.
 * @param string      $cardID      The source card's ID (dispatch tables are keyed by CardID).
 * @param string      $triggerType A tag ResolveTopOfEffectStack() switches on (e.g. "ALLY_DESTROYED").
 * @param array       $context     Ambient DQ variables to snapshot and replay at resolution time.
 * @param string|null $sourceMZ    The triggering source's own currently-resolvable zone location,
 *                                 used ONLY to render an ordering choice when this entry ends up
 *                                 batched alongside another simultaneous trigger for the same
 *                                 controller (see BeginTriggeredAbilityBatch()). Several dispatchers
 *                                 (e.g. OnAttackTrigger) intentionally store the same shared mzID in
 *                                 $context for ability-replay purposes even though the attacker,
 *                                 intent card, and weapon are three distinct objects -- $sourceMZ
 *                                 lets the choice UI tell them apart regardless. Defaults to
 *                                 $context['mzID'] when omitted, which is already correct for
 *                                 dispatchers where each candidate's own mzID *is* distinct.
 * @return bool True if a stack entry was queued (or buffered for a batch).
 */
function QueueTriggeredAbility($player, $cardID, $triggerType, $context = [], $sourceMZ = null) {
    global $__pendingTriggerBatch;
    $pendingActivation = GAPendingDeclaredActivation();
    if($pendingActivation !== null) {
        $entries = json_decode($pendingActivation->Counters['activationCostTriggers'] ?? '[]', true) ?: [];
        $entries[] = ['player'=>$player,'cardID'=>$cardID,'triggerType'=>$triggerType,'context'=>$context,'sourceMZ'=>$sourceMZ ?? ($context['mzID'] ?? null)];
        $pendingActivation->Counters['activationCostTriggers'] = json_encode($entries);
        return true;
    }
    if (($__pendingTriggerBatch['depth'] ?? 0) > 0) {
        $__pendingTriggerBatch['entries'][] = [
            'player' => $player,
            'cardID' => $cardID,
            'triggerType' => $triggerType,
            'context' => $context,
            'sourceMZ' => $sourceMZ ?? ($context['mzID'] ?? null),
        ];
        return true;
    }
    return PushTriggeredAbilityNow($player, $cardID, $triggerType, $context);
}

/**
 * Push a single stack entry and, if nothing is already mid-resolution, kick off its Opportunity
 * window. This is exactly QueueTriggeredAbility()'s old unconditional body -- factored out so both
 * the unbatched path and EndTriggeredAbilityBatch()'s single-entry-group case share one immediate-
 * push behavior, byte-identical to pre-batching QueueTriggeredAbility().
 */
function PushTriggeredAbilityNow($player, $cardID, $triggerType, $context = []) {
    $stackObj = AddEffectStack(
        CardID: $cardID,
        Controller: $player,
        TriggerType: $triggerType,
        Counters: $context,
        TriggerSourceUniqueID:intval($context['enterSourceUniqueID'] ?? 0),
        TriggerCopiedCardID:strval($context['enterCopiedCardID'] ?? '')
    );
    if($stackObj === null) return false;

    if(DecisionQueueController::GetVariable("ResolvingEffectStack") !== "YES" && DecisionQueueController::GetVariable("DispatchingActivation") !== "YES") {
        // dontSkipOnPass:1 is load-bearing. When the push happens from inside a handler that is itself
        // running in an ExecuteStaticMethods() loop whose $lastDecision is "PASS" (e.g. CombatApplyAttackerDamage
        // after the defender declined "Retaliate?"), the nested ExecuteStaticMethods() below is a no-op (same
        // player already executing) and the outer loop would silently SKIP an unflagged EffectStackOpportunity,
        // stranding the trigger on the EffectStack forever.
        DecisionQueueController::AddDecision($player, "CUSTOM", "EffectStackOpportunity", 100, dontSkipOnPass:1);
        $dqController = new DecisionQueueController();
        $dqController->ExecuteStaticMethods($player, "-");
    }
    return true;
}

/**
 * Open a batching window: QueueTriggeredAbility() calls made before the matching
 * EndTriggeredAbilityBatch() are buffered instead of pushed immediately.
 *
 * Why this exists: several dispatchers (OnAttackTrigger, OnHitTrigger, OnKillTrigger,
 * OnDiscardCard, DestroyObjectSelection) make more than one QueueTriggeredAbility call in a row
 * for triggers that all fire from the *same* game event (e.g. one attack's attacker + intent card
 * + weapon, or one "destroy all" resolving several allies at once). Per rules, when 2+ of a
 * player's own abilities would trigger simultaneously, that player chooses the order they go on
 * the stack. Pushing each one immediately -- the pre-batch behavior -- pre-empts that choice with
 * whatever order happened to be hardcoded at the call site, and worse, that order wasn't even
 * consistent: if nobody had a fast response available, each push's own Opportunity check resolved
 * it synchronously before the next call in the loop even ran (so they landed in *declaration*
 * order), but the moment either player had something to respond with, the first push's Opportunity
 * window paused instead of resolving, so the rest of the loop piled its pushes on top of it and
 * they resolved in reverse-of-declaration (LIFO) order instead. Same event, same cards, two
 * different outcomes depending on unrelated board state -- never the controller's choice either way.
 *
 * Batching fixes this by deferring every push in the window until EndTriggeredAbilityBatch(), which
 * groups the buffered entries by controller and, for any controller with 2+ entries, asks them to
 * choose. A lone entry (the overwhelming majority of dispatches -- most events only ever trigger
 * one of a player's cards) is pushed immediately via PushTriggeredAbilityNow(), so single-trigger
 * behavior is untouched.
 *
 * Calls nest via a depth counter: only the outermost End() flushes, so an inner batch (e.g.
 * OnKillTrigger's own attacker/intent/weapon dispatch) can run inside an outer one (e.g.
 * DispatchCombatKillTriggers batching an entire multi-kill Cleave swing) without either
 * prematurely flushing the other's entries.
 */
function BeginTriggeredAbilityBatch() {
    global $__pendingTriggerBatch;
    if (!is_array($__pendingTriggerBatch)) $__pendingTriggerBatch = ['depth' => 0, 'entries' => []];
    $__pendingTriggerBatch['depth']++;
}

/**
 * Close a batching window opened by BeginTriggeredAbilityBatch(). See that function's docblock
 * for why this exists. No-op until the outermost matching call (depth reaches 0).
 */
function EndTriggeredAbilityBatch() {
    global $__pendingTriggerBatch;
    if (!is_array($__pendingTriggerBatch) || $__pendingTriggerBatch['depth'] <= 0) return;
    $__pendingTriggerBatch['depth']--;
    if ($__pendingTriggerBatch['depth'] > 0) return;

    GALightweaverResetRevealGroup();
    $entries = $__pendingTriggerBatch['entries'];
    $__pendingTriggerBatch['entries'] = [];
    if (empty($entries)) return;

    // Group by controller, preserving each controller's first-appearance order in $entries.
    $controllerOrder = [];
    $byController = [];
    foreach ($entries as $e) {
        $c = intval($e['player']);
        if (!isset($byController[$c])) { $byController[$c] = []; $controllerOrder[] = $c; }
        $byController[$c][] = $e;
    }

    foreach ($controllerOrder as $controller) {
        $group = $byController[$controller];
        if (count($group) === 1) {
            PushTriggeredAbilityNow($group[0]['player'], $group[0]['cardID'], $group[0]['triggerType'], $group[0]['context']);
        } else {
            QueueTriggerStackOrderChoice($controller, $group);
        }
    }
}

/**
 * Ask $controller to choose the resolution order for 2+ of their own abilities that just
 * triggered simultaneously (see BeginTriggeredAbilityBatch()). Presents the remaining candidates
 * as an MZCHOOSE over each entry's sourceMZ ("pick the one that resolves next"); the pick is
 * appended to an already-chosen list and, once one candidate remains, the whole order is pushed.
 *
 * Falls back to auto-resolving in original (declaration) order -- no prompt -- if any candidate's
 * sourceMZ is missing or two candidates share one (can't render a choice that isn't unambiguous).
 */
function QueueTriggerStackOrderChoice($controller, $group) {
    if(GALightweaverNeedsOrderChoice($group) || isset($group[0]['context']['enterSourceUniqueID'])) {
        DecisionQueueController::StoreVariable('PendingTriggerOrderGroup', base64_encode(json_encode($group)));
        DecisionQueueController::StoreVariable('PendingTriggerOrderChosen', base64_encode(json_encode([])));
        GALightweaverOrderPick($controller);
        return;
    }
    $sourceMZs = array_map(fn($e) => $e['sourceMZ'], $group);
    if (in_array(null, $sourceMZs, true) || in_array("", $sourceMZs, true) || count(array_unique($sourceMZs)) !== count($sourceMZs)) {
        PushOrderedTriggeredAbilities($group);
        return;
    }
    DecisionQueueController::StoreVariable("PendingTriggerOrderGroup", base64_encode(json_encode($group)));
    DecisionQueueController::StoreVariable("PendingTriggerOrderChosen", base64_encode(json_encode([])));
    QueueNextTriggerOrderPick($controller);
}

function QueueNextTriggerOrderPick($controller) {
    $group = json_decode(base64_decode(DecisionQueueController::GetVariable("PendingTriggerOrderGroup") ?? "", true) ?: "[]", true) ?: [];
    if (count($group) <= 1) {
        FinishTriggerOrderChoice($controller);
        return;
    }
    $choices = array_map(fn($e) => $e['sourceMZ'], $group);
    DecisionQueueController::AddDecision($controller, "MZCHOOSE", implode("&", $choices), 100, "Choose_the_ability_to_resolve_next");
    DecisionQueueController::AddDecision($controller, "CUSTOM", "TriggerOrderPickResolve", 100);
}

$customDQHandlers["TriggerOrderPickResolve"] = function($player, $parts, $lastDecision) {
    $group = json_decode(base64_decode(DecisionQueueController::GetVariable("PendingTriggerOrderGroup") ?? "", true) ?: "[]", true) ?: [];
    $chosen = json_decode(base64_decode(DecisionQueueController::GetVariable("PendingTriggerOrderChosen") ?? "", true) ?: "[]", true) ?: [];

    $pickedIdx = null;
    foreach ($group as $idx => $e) {
        if (($e['sourceMZ'] ?? null) === $lastDecision) { $pickedIdx = $idx; break; }
    }
    if ($pickedIdx === null) $pickedIdx = 0; // defensive: malformed/unrecognized selection, don't stall the queue

    $chosen[] = $group[$pickedIdx];
    unset($group[$pickedIdx]);
    $group = array_values($group);

    DecisionQueueController::StoreVariable("PendingTriggerOrderGroup", base64_encode(json_encode($group)));
    DecisionQueueController::StoreVariable("PendingTriggerOrderChosen", base64_encode(json_encode($chosen)));

    if (count($group) <= 1) {
        FinishTriggerOrderChoice($player);
    } else {
        QueueNextTriggerOrderPick($player);
    }
};

function FinishTriggerOrderChoice($controller) {
    $group = json_decode(base64_decode(DecisionQueueController::GetVariable("PendingTriggerOrderGroup") ?? "", true) ?: "[]", true) ?: [];
    $chosen = json_decode(base64_decode(DecisionQueueController::GetVariable("PendingTriggerOrderChosen") ?? "", true) ?: "[]", true) ?: [];
    DecisionQueueController::ClearVariable("PendingTriggerOrderGroup");
    DecisionQueueController::ClearVariable("PendingTriggerOrderChosen");
    // $chosen is in resolve-first..resolve-last order (earliest pick resolves first);
    // any single leftover candidate resolves last, so it's appended, not prepended.
    PushOrderedTriggeredAbilities(array_merge($chosen, $group));
}

/**
 * Push every entry in $orderedEntries (resolve-first..resolve-last) onto the stack, then kick off
 * exactly one Opportunity window -- mirroring PushTriggeredAbilityNow(), but for a whole batch at
 * once so no earlier push in the list can synchronously resolve before a later one is even on the
 * stack (which would silently re-serialize a "simultaneous" batch back into declaration order).
 * Pushed in reverse ($orderedEntries[0], the one that should resolve first, goes on LAST) so the
 * stack's own LIFO draw naturally resolves them in the chosen order.
 */
function PushOrderedTriggeredAbilities($orderedEntries) {
    $pushed = false;
    $lastPlayer = null;
    foreach (array_reverse($orderedEntries) as $e) {
        $stackObj = AddEffectStack(
            CardID: $e['cardID'],
            Controller: $e['player'],
            TriggerType: $e['triggerType'],
            Counters: $e['context'],
            TriggerSourceUniqueID:intval($e['context']['enterSourceUniqueID'] ?? 0),
            TriggerCopiedCardID:strval($e['context']['enterCopiedCardID'] ?? '')
        );
        if ($stackObj !== null) {
            $pushed = true; $lastPlayer = $e['player'];
        }
    }
    if ($pushed && DecisionQueueController::GetVariable("ResolvingEffectStack") !== "YES" && DecisionQueueController::GetVariable("DispatchingActivation") !== "YES") {
        DecisionQueueController::AddDecision($lastPlayer, "CUSTOM", "EffectStackOpportunity", 100, dontSkipOnPass:1);
        $dqController = new DecisionQueueController();
        $dqController->ExecuteStaticMethods($lastPlayer, "-");
    }
}

/**
 * Resolve the top card of the EffectStack.
 *
 * Swaps $playerID to match the card owner so that all my/their zone references
 * resolve correctly, then calls the generated CardActivated() wrapper (which
 * stores mzID, tracks MacroTurnIndex, calls OnCardActivated, and processes
 * ability decisions). After resolution, queues PostResolutionCheck to handle
 * remaining EffectStack entries.
 */
function ResolveTopOfEffectStack() {
    ReconcileEffectStackSourceZones();
    ReconcileEffectStackImbued();
    DecisionQueueController::CleanupRemovedCards();
    // Keep the physical EffectStack index. GetLiveEffectStackEntries() filters/reindexes its
    // result, so using its count as an mzID index resolves the wrong slot whenever a removed
    // entry leaves a hole in the underlying zone (and can strand an attack card indefinitely).
    $effectStack = GetEffectStack();
    $topIndex = null;
    for($i = count($effectStack) - 1; $i >= 0; --$i) {
        $candidate = $effectStack[$i] ?? null;
        if($candidate !== null && empty($candidate->removed)) {
            $topIndex = $i;
            break;
        }
    }
    if($topIndex === null) return;
    $topObj = $effectStack[$topIndex];
    $cardOwner = $topObj->Controller;
    $topMZ = "EffectStack-" . $topIndex;
    $topIsImbued = (is_array($topObj->TurnEffects ?? null) && in_array("IMBUED", $topObj->TurnEffects))
        || GetEffectStackImbued($topMZ);
    $triggerType = $topObj->TriggerType ?? "";

    // Swap $playerID to the card owner for correct my/their resolution
    global $playerID;
    $savedPlayerID = $playerID;
    $playerID = $cardOwner;
    // The decisions this resolution queues are new work: they must not inherit the PASS the response window was answered with (the window handlers that call this run inside an
    // ExecuteStaticMethods() pass whose last answer is "PASS", and a queued CUSTOM/SYSTEM entry is skipped on PASS -- Cone of Frost's whole effect vanished whenever its caster passed the window
    // because its champion had an activatable ability). A leading PASSPARAMETER "-" resets the running answer for everything the ability queues after it.
    DecisionQueueController::AddDecision($cardOwner, "PASSPARAMETER", "-", 0);
    DecisionQueueController::StoreVariable("isImbued", $topIsImbued ? "YES" : "NO");
    DecisionQueueController::StoreVariable("ResolvingEffectStack", "YES");
    ClearDamageSourcesDealtThisResolution();
    // Slipstream Vault's shield travels with the card activations it was cast over (Counters["vaultShield"], replayed below); an entry that
    // carries none must not inherit the previous entry's.
    DecisionQueueController::ClearVariable("vaultShield");
    DecisionQueueController::ClearVariable('activationTargets');
    DecisionQueueController::ClearVariable('activationTargetsFizzle');
    DecisionQueueController::ClearVariable('revealAbilityID');
    DecisionQueueController::ClearVariable('revealIdentityCardID');

    // Restore any ambient DQ variables (e.g. "mzID", or a card-specific snapshot value)
    // that were captured into this entry's Counters slot when it was queued -- ability
    // code reads these as ambient context, and since resolution is now deferred (an
    // Opportunity window may have run, other things may have happened), they can't be
    // recomputed live and must be replayed from what was true when the trigger fired.
    $triggerContext = is_array($topObj->Counters) ? $topObj->Counters : [];
    foreach($triggerContext as $ctxKey => $ctxValue) {
        DecisionQueueController::StoreVariable($ctxKey, is_string($ctxValue) ? $ctxValue : strval($ctxValue));
    }

    // Batched (BeginTriggeredAbilityBatch()) so that whatever this entry's own resolution does --
    // whether a hand-written Fire*TriggeredAbility dispatcher or a generated ability/macro closure
    // (invoked below via CardActivated(), or transitively via any of the Fire*TriggeredAbility calls) --
    // any QueueTriggeredAbility() calls it makes for the SAME controller are grouped into one
    // stacking-order choice instead of landing in whatever order the closure happened to call them.
    // This is what covers a generated closure's OWN self-contained multi-kill/multi-trigger effect
    // (e.g. Red Slime's On Death dealing power damage to all allies, which can chain-kill several of
    // its controller's own other allies in one synchronous sweep: each of THEIR On Death triggers
    // queues here, inside this same window) without touching or regenerating any generated code.
    // Nests safely inside any dispatcher's own inner batch (e.g. OnKillTrigger's attacker/intent/
    // weapon batch) via BeginTriggeredAbilityBatch()'s depth counter.
    BeginTriggeredAbilityBatch();
    if($triggerType === "ENTER") {
        $cardID = $topObj->CardID ?? "";
        $sourceUniqueID = intval($topObj->TriggerSourceUniqueID ?? 0);
        $copiedCardID = $topObj->TriggerCopiedCardID ?? "";
        if(isset($GLOBALS['enterTargetsAbilities'][$cardID.':0'])) {
            GASetTargetResolutionContext($cardOwner, $topObj);
            $oldSource=$GLOBALS['gaDeclaredSourceCard'] ?? null;
            $GLOBALS['gaDeclaredSourceCard']=$cardID;
            try {
                if(!GADeclaredTargetsFizzle()) FireEnterTriggeredAbility($cardOwner, $cardID, $sourceUniqueID, $copiedCardID);
            } finally { $GLOBALS['gaDeclaredSourceCard']=$oldSource; }
        } else FireEnterTriggeredAbility($cardOwner, $cardID, $sourceUniqueID, $copiedCardID);
        $topObj->Remove();
        DecisionQueueController::CleanupRemovedCards();
    } else if($triggerType === "PREMIERE") {
        GAFireSongPremiere(intval($cardOwner), $topObj);
        $topObj->Remove();
        DecisionQueueController::CleanupRemovedCards();
    } else if($triggerType === "BREW") {
        $cardID = $topObj->CardID ?? "";
        $sourceUniqueID = intval($topObj->TriggerSourceUniqueID ?? 0);
        if(function_exists("FireBrewTriggeredAbility")) {
            FireBrewTriggeredAbility($cardOwner, $cardID, $sourceUniqueID);
        }
        $topObj->Remove();
        DecisionQueueController::CleanupRemovedCards();
    } else if($triggerType === "WITHER") {
        if(function_exists("FireWitherTriggeredAbility")) {
            FireWitherTriggeredAbility($cardOwner);
        }
        $topObj->Remove();
        DecisionQueueController::CleanupRemovedCards();
    } else if($triggerType === "PROGRAM_EVENT") {
        GAProgramFireEvent($cardOwner,$topObj->CardID);
        $topObj->Remove();
        DecisionQueueController::CleanupRemovedCards();
    } else if($triggerType === "AUTOMATON_EVENT") {
        GACBLFireEvent($cardOwner,$topObj);
        $topObj->Remove();
        DecisionQueueController::CleanupRemovedCards();
    } else if($triggerType === "DTR_EVENT") {
        GADTRFireEvent($cardOwner,$topObj->CardID);
        $topObj->Remove();
        DecisionQueueController::CleanupRemovedCards();
    } else if($triggerType === "ALLY_DESTROYED") {
        $cardID = $topObj->CardID ?? "";
        if(function_exists("FireAllyDestroyedTriggeredAbility")) {
            FireAllyDestroyedTriggeredAbility($cardOwner, $cardID);
        }
        $topObj->Remove();
        DecisionQueueController::CleanupRemovedCards();
    } else if($triggerType === "LEAVE_FIELD") {
        $cardID = $topObj->CardID ?? "";
        if(function_exists("FireLeaveFieldTriggeredAbility")) {
            FireLeaveFieldTriggeredAbility($cardOwner, $cardID);
        }
        $topObj->Remove();
        DecisionQueueController::CleanupRemovedCards();
    } else if($triggerType === "ON_BANISH") {
        $cardID = $topObj->CardID ?? "";
        if(function_exists("FireOnBanishTriggeredAbility")) {
            FireOnBanishTriggeredAbility($cardOwner, $cardID);
        }
        $topObj->Remove();
        DecisionQueueController::CleanupRemovedCards();
    } else if($triggerType === "DISCARD_CARD") {
        $cardID = $topObj->CardID ?? "";
        if(function_exists("FireDiscardCardTriggeredAbility")) {
            FireDiscardCardTriggeredAbility($cardOwner, $cardID);
        }
        $topObj->Remove();
        DecisionQueueController::CleanupRemovedCards();
    } else if($triggerType === "REVEAL_CARD") {
        $cardID = $topObj->CardID ?? "";
        if(function_exists("FireRevealTriggeredAbility")) {
            FireRevealTriggeredAbility($cardOwner, $cardID);
        }
        $topObj->Remove();
        DecisionQueueController::CleanupRemovedCards();
    } else if($triggerType === "PLAY_CARD") {
        $cardID = $topObj->CardID ?? "";
        if(function_exists("FirePlayCardTriggeredAbility")) {
            FirePlayCardTriggeredAbility($cardOwner, $cardID);
        }
        $topObj->Remove();
        DecisionQueueController::CleanupRemovedCards();
    } else if($triggerType === "REST_CARD") {
        $cardID = $topObj->CardID ?? "";
        if(function_exists("FireRestCardTriggeredAbility")) {
            FireRestCardTriggeredAbility($cardOwner, $cardID);
        }
        $topObj->Remove();
        DecisionQueueController::CleanupRemovedCards();
    } else if($triggerType === "DEAL_DAMAGE") {
        $cardID = $topObj->CardID ?? "";
        if(function_exists("FireDealDamageTriggeredAbility")) {
            FireDealDamageTriggeredAbility($cardOwner, $cardID);
        }
        $topObj->Remove();
        DecisionQueueController::CleanupRemovedCards();
    } else if($triggerType === "ON_ATTACK") {
        $cardID = $topObj->CardID ?? "";
        if(function_exists("FireAttackTriggeredAbility")) {
            FireAttackTriggeredAbility($cardOwner, $cardID);
        }
        $topObj->Remove();
        DecisionQueueController::CleanupRemovedCards();
    } else if($triggerType === "ON_HIT") {
        $cardID = $topObj->CardID ?? "";
        // Put the combat participants captured when the hit happened back for this resolution only (see QueueHitTriggeredAbility()); live values, when combat is still running, win.
        $restoredHitState = [];
        foreach(['CombatTarget' => 'HitCombatTarget', 'CombatTargetUniqueID' => 'HitCombatTargetUniqueID', 'CombatAttacker' => 'HitCombatAttacker', 'CombatAttackerPlayer' => 'HitCombatAttackerPlayer'] as $liveVar => $snapVar) {
            $snapValue = DecisionQueueController::GetVariable($snapVar);
            DecisionQueueController::ClearVariable($snapVar);
            $liveValue = DecisionQueueController::GetVariable($liveVar);
            if($snapValue !== null && $snapValue !== "" && ($liveValue === null || $liveValue === "" || $liveValue === "-")) {
                DecisionQueueController::StoreVariable($liveVar, $snapValue);
                $restoredHitState[] = $liveVar;
            }
        }
        if(function_exists("FireHitTriggeredAbility")) {
            FireHitTriggeredAbility($cardOwner, $cardID);
        }
        foreach($restoredHitState as $liveVar) DecisionQueueController::ClearVariable($liveVar);
        $topObj->Remove();
        DecisionQueueController::CleanupRemovedCards();
    } else if($triggerType === "ON_KILL") {
        $cardID = $topObj->CardID ?? "";
        if(isset($GLOBALS['killTargetsAbilities'][$cardID.':0'])) {
            GASetTargetResolutionContext($cardOwner,$topObj);
            $oldSource=$GLOBALS['gaDeclaredSourceCard'] ?? null;
            $GLOBALS['gaDeclaredSourceCard']=$cardID;
            try { if(!GADeclaredTargetsFizzle()) FireKillTriggeredAbility($cardOwner,$cardID); }
            finally {$GLOBALS['gaDeclaredSourceCard']=$oldSource;}
        } else if(function_exists("FireKillTriggeredAbility")) {
            FireKillTriggeredAbility($cardOwner, $cardID);
        }
        $topObj->Remove();
        DecisionQueueController::CleanupRemovedCards();
    } else {
        // Call the generated CardActivated() wrapper, which:
        //  - Stores mzID variable for ability code
        //  - Tracks MacroTurnIndex
        //  - Calls OnCardActivated (moves card, fires abilities)
        //  - Calls ExecuteStaticMethods to process any ability decisions
        GASetTargetResolutionContext($cardOwner, $topObj);
        CardActivated($cardOwner, $topMZ);
    }
    EndTriggeredAbilityBatch();
    ReconcileEffectStackSourceZones();

    // Queue PostResolutionCheck to run after all ability interactions (block 200)
    DecisionQueueController::AddDecision($cardOwner, "CUSTOM", "PostResolutionCheck", 200);

    // Process PostResolutionCheck now if no interactive decisions are pending
    $dqController = new DecisionQueueController();
    $dqController->ExecuteStaticMethods($cardOwner, "-");

    // Restore $playerID
    DecisionQueueController::ClearVariable("ResolvingEffectStack");
    $playerID = $savedPlayerID;
}

// --- General Opportunity Window ------------------------------------------------
// Used for combat and ability Opportunity windows. Stores a pending handler
// in DQ variables so that after any EffectStack detour (fast card played during
// the window), PostResolutionCheck can re-grant the window.

/**
 * Grant a full 2-player priority Opportunity window.
 * $firstPlayer gets priority first. After both pass, $nextHandler runs for $nextPlayer.
 * If either player plays a fast card, the EffectStack handles it, and after it
 * empties, PostResolutionCheck re-grants this window via the stored variables.
 *
 * @param int    $firstPlayer Player who gets priority first.
 * @param string $nextHandler CUSTOM DQ handler name to queue after both pass.
 * @param int    $nextPlayer  Player for whom to queue $nextHandler (default = $firstPlayer).
 * @param string $windowId    Stable shortcut-window ID used for auto-pass preferences.
 */
function GrantOpportunityWindow($firstPlayer, $nextHandler, $nextPlayer = null, $windowId = "") {
    GACheckProgramLinks();
    if($nextPlayer === null) $nextPlayer = $firstPlayer;
    $secondPlayer = ($firstPlayer == 1) ? 2 : 1;

    if(IsSameOpportunityWindowAlreadyPending($firstPlayer, $nextHandler, $nextPlayer, $windowId)) {
        return;
    }

    // Store pending state so PostResolutionCheck can re-grant after EffectStack detour
    DecisionQueueController::StoreVariable("PendingOpportunityHandler", $nextHandler);
    DecisionQueueController::StoreVariable("PendingOpportunityNextPlayer", strval($nextPlayer));
    DecisionQueueController::StoreVariable("PendingOpportunityFirstPlayer", strval($firstPlayer));

    // Check first player's fast cards
    $fastCards1 = GetPlayableOpportunityChoices($firstPlayer);
    if(!QueueShortcutAwareMayChoose($firstPlayer, $fastCards1, "OpportunityWindowFirstResponse", [], $windowId)) {
        // First player can't act, try second
        $fastCards2 = GetPlayableOpportunityChoices($secondPlayer);
        if(!QueueShortcutAwareMayChoose($secondPlayer, $fastCards2, "OpportunityWindowSecondResponse", [], $windowId)) {
            // Neither can act, resolve immediately
            ResolveOpportunityWindow();
        }
    }
}

/**
 * Both players passed the Opportunity window. Clear pending state and queue the next handler.
 */
function ResolveOpportunityWindow() {
    $nextHandler = DecisionQueueController::GetVariable("PendingOpportunityHandler");
    $nextPlayer = intval(DecisionQueueController::GetVariable("PendingOpportunityNextPlayer") ?? "1");
    ClearOpportunityVariables();

    if($nextHandler === null || $nextHandler === "" || $nextHandler === "NoOp") return;

    global $playerID;
    $savedPlayerID = $playerID;
    $playerID = $nextPlayer;

    DecisionQueueController::AddDecision($nextPlayer, "CUSTOM", $nextHandler, 100, dontSkipOnPass:1);
    $dqController = new DecisionQueueController();
    $dqController->ExecuteStaticMethods($nextPlayer, "-");

    $playerID = $savedPlayerID;
}

function HasPendingOpportunityResponseWindow() {
    for($player = 1; $player <= 2; ++$player) {
        $queue = GetDecisionQueue($player);
        for($i = 0; $i < count($queue); ++$i) {
            $decision = $queue[$i];
            if($decision === null || $decision->Type !== "CUSTOM") continue;
            if($decision->Param === "OpportunityWindowFirstResponse" || $decision->Param === "OpportunityWindowSecondResponse") {
                return true;
            }
        }
    }
    return false;
}

function IsSameOpportunityWindowAlreadyPending($firstPlayer, $nextHandler, $nextPlayer, $windowId = "") {
    if(!HasPendingOpportunityResponseWindow()) return false;

    return DecisionQueueController::GetVariable("PendingOpportunityHandler") === $nextHandler
        && intval(DecisionQueueController::GetVariable("PendingOpportunityNextPlayer") ?? "0") === intval($nextPlayer)
        && intval(DecisionQueueController::GetVariable("PendingOpportunityFirstPlayer") ?? "0") === intval($firstPlayer);
}

function ClearOpportunityVariables() {
    DecisionQueueController::ClearVariable("PendingOpportunityHandler");
    DecisionQueueController::ClearVariable("PendingOpportunityNextPlayer");
    DecisionQueueController::ClearVariable("PendingOpportunityFirstPlayer");
    DecisionQueueController::ClearVariable("ConsumedOuterOpportunityWindow");
}

function IsCombatOpportunityContinuation($handler) {
    return in_array($handler, ["CombatDealDamage", "CleaveDealDamage", "AbilityOpportunityResume", "NoOp"], true);
}

function ShouldResumeConsumedOuterOpportunity($handler, $windowId = "") {
    if($windowId === "REC_START") return true;
    return IsCombatOpportunityContinuation($handler);
}

/**
 * First player in an Opportunity window responded.
 */
$customDQHandlers["OpportunityWindowFirstResponse"] = function($player, $parts, $lastDecision) {
    $pendingHandler = DecisionQueueController::GetVariable("PendingOpportunityHandler") ?? "";
    $firstPlayer = intval(DecisionQueueController::GetVariable("PendingOpportunityFirstPlayer") ?? $player);
    $nextPlayer = intval(DecisionQueueController::GetVariable("PendingOpportunityNextPlayer") ?? $player);
    $windowId = InferOpportunityWindowId($pendingHandler, $firstPlayer, $nextPlayer);
    if($lastDecision === "-" || $lastDecision === "" || $lastDecision === "PASS") {
        // First player passed, check second player
        $secondPlayer = ($player == 1) ? 2 : 1;
        $fastCards = GetPlayableOpportunityChoices($secondPlayer);
        if(!QueueShortcutAwareMayChoose($secondPlayer, $fastCards, "OpportunityWindowSecondResponse", [], $windowId)) {
            // Both passed (second has no cards), resolve
            ResolveOpportunityWindow();
        }
    } else {
        // Taking a fast action consumes this outer window. The action's own
        // effect-stack / ability-response flow will provide any follow-up priority.
        DecisionQueueController::StoreVariable("ConsumedOuterOpportunityWindow", "YES");
        $pendingHandler = DecisionQueueController::GetVariable("PendingOpportunityHandler");
        if(!ShouldResumeConsumedOuterOpportunity($pendingHandler, $windowId)) {
            ClearOpportunityVariables();
        }
        ResolveOpportunitySelection($player, $lastDecision);
    }
};

/**
 * Second player in an Opportunity window responded.
 */
$customDQHandlers["OpportunityWindowSecondResponse"] = function($player, $parts, $lastDecision) {
    if($lastDecision === "-" || $lastDecision === "" || $lastDecision === "PASS") {
        // Both players passed, resolve
        ResolveOpportunityWindow();
    } else {
        // Taking a fast action consumes this outer window. The action's own
        // effect-stack / ability-response flow will provide any follow-up priority.
        DecisionQueueController::StoreVariable("ConsumedOuterOpportunityWindow", "YES");
        $pendingHandler = DecisionQueueController::GetVariable("PendingOpportunityHandler");
        $firstPlayer = intval(DecisionQueueController::GetVariable("PendingOpportunityFirstPlayer") ?? $player);
        $nextPlayer = intval(DecisionQueueController::GetVariable("PendingOpportunityNextPlayer") ?? $player);
        $windowId = InferOpportunityWindowId($pendingHandler, $firstPlayer, $nextPlayer);
        if(!ShouldResumeConsumedOuterOpportunity($pendingHandler, $windowId)) {
            ClearOpportunityVariables();
        }
        ResolveOpportunitySelection($player, $lastDecision);
    }
};

$customDQHandlers["AbilityOpportunityResume"] = function($player, $parts, $lastDecision) {
    $resumeHandler = DecisionQueueController::GetVariable("AbilityResumePendingHandler");
    $resumeNextPlayer = intval(DecisionQueueController::GetVariable("AbilityResumePendingNextPlayer") ?? "0");
    $resumeFirstPlayer = intval(DecisionQueueController::GetVariable("AbilityResumePendingFirstPlayer") ?? "0");

    DecisionQueueController::ClearVariable("AbilityResumePendingHandler");
    DecisionQueueController::ClearVariable("AbilityResumePendingNextPlayer");
    DecisionQueueController::ClearVariable("AbilityResumePendingFirstPlayer");

    if($resumeHandler === null || $resumeHandler === "" || $resumeFirstPlayer <= 0) return;
    $resumeWindow = InferOpportunityWindowId(
        $resumeHandler,
        $resumeFirstPlayer,
        $resumeNextPlayer > 0 ? $resumeNextPlayer : $resumeFirstPlayer
    );
    GrantOpportunityWindow($resumeFirstPlayer, $resumeHandler, $resumeNextPlayer > 0 ? $resumeNextPlayer : $resumeFirstPlayer, $resumeWindow);
};

/**
 * No-op handler for Opportunity windows that don't have a next step
 * (e.g., ability Opportunity — after both pass, game simply continues).
 */
$customDQHandlers["NoOp"] = function($player, $parts, $lastDecision) {
    // Intentionally empty
};

/**
 * DQ handler: After an activated ability resolves, grant Opportunity.
 * Per rules: the player who activated the ability receives priority first.
 * After both pass, game simply continues (NoOp).
 */
$customDQHandlers["AbilityOpportunity"] = function($player, $parts, $lastDecision) {
    // A cross-controller pay-or-negate choice must settle before stack priority resumes.
    $pendingByCardTarget = DecisionQueueController::GetVariable("NegateByCardCurrentTarget");
    if($pendingByCardTarget !== null && $pendingByCardTarget !== "") return;
    ReconcileEffectStackSourceZones();
    DecisionQueueController::CleanupRemovedCards();
    $effectStack = GetLiveEffectStackEntries();
    if(!empty($effectStack)) {
        // An activated ability can resolve while another effect is still on the
        // stack. In that case resume the normal stack-priority flow.
        DecisionQueueController::AddDecision($player, "CUSTOM", "EffectStackOpportunity", 100, dontSkipOnPass:1);
        return;
    }

    $consumedOuterWindow = DecisionQueueController::GetVariable("ConsumedOuterOpportunityWindow");
    if($consumedOuterWindow === "YES") {
        $pendingHandler = DecisionQueueController::GetVariable("PendingOpportunityHandler");
        $firstPlayer = intval(DecisionQueueController::GetVariable("PendingOpportunityFirstPlayer") ?? $player);
        $nextPlayer = intval(DecisionQueueController::GetVariable("PendingOpportunityNextPlayer") ?? $player);
        $pendingWindow = InferOpportunityWindowId($pendingHandler, $firstPlayer, $nextPlayer);
        if($pendingHandler === null || $pendingHandler === "" || !ShouldResumeConsumedOuterOpportunity($pendingHandler, $pendingWindow)) {
            // A fast action chosen from an outer normal opportunity window should
            // use only its own stack-response flow. Suppress any intermediate
            // ability-granted window until PostResolutionCheck clears the flag.
            return;
        }
        // Some continuation windows are not resumed by PostResolutionCheck
        // (for example, field activated abilities that never enter the EffectStack).
        // Clear the consumed flag and continue into the normal pending-handler
        // resume path below so Opportunity is re-granted correctly.
        DecisionQueueController::ClearVariable("ConsumedOuterOpportunityWindow");
    }

    $pendingHandler = DecisionQueueController::GetVariable("PendingOpportunityHandler");
    if($pendingHandler !== null && $pendingHandler !== "") {
        DecisionQueueController::StoreVariable("AbilityResumePendingHandler", $pendingHandler);
        DecisionQueueController::StoreVariable(
            "AbilityResumePendingNextPlayer",
            strval(intval(DecisionQueueController::GetVariable("PendingOpportunityNextPlayer") ?? $player))
        );
        DecisionQueueController::StoreVariable(
            "AbilityResumePendingFirstPlayer",
            strval(intval(DecisionQueueController::GetVariable("PendingOpportunityFirstPlayer") ?? $player))
        );
        ClearOpportunityVariables();
        GrantOpportunityWindow($player, "AbilityOpportunityResume", $player, "ABILITY_RESPONSE");
        return;
    }

    GrantOpportunityWindow($player, "NoOp", $player, "ABILITY_RESPONSE");
};

// Horticounter's payment is optional even at zero; glimpse only on a successful negate.
$customDQHandlers["HorticounterTarget"] = function($player, $parts, $lastDecision) {
    if(!in_array($lastDecision, GetEffectStackActivationTargets($player), true)) return;
    $target = GetZoneObject($lastDecision);
    $amount = max(0, intval($parts[1] ?? 0));
    DecisionQueueController::StoreVariable("pendingNegateTarget", $lastDecision);
    DecisionQueueController::StoreVariable("horticounterPayment", strval($amount));
    if(CountAvailableReservePayments(intval($target->Controller)) < $amount) {
        HorticounterFinish($player, false);
        return;
    }
    $controller = intval($target->Controller);
    DecisionQueueController::AddDecision($controller, "YESNO", "-", 100, "Pay_" . $amount . "_to_prevent_negate?");
    DecisionQueueController::AddDecision($controller, "CUSTOM", "HorticounterPayChoice|" . $player, 100);
};

function HorticounterFinish($player, $paid) {
    global $playerID;
    $savedPlayerID = $playerID;
    $playerID = $player;
    try {
        $target = DecisionQueueController::GetVariable("pendingNegateTarget");
        $negated = !$paid && in_array($target, GetEffectStackActivationTargets($player), true)
            && NegateCardActivation($player, $target, "banish");
        DecisionQueueController::ClearVariable("pendingNegateTarget");
        DecisionQueueController::ClearVariable("horticounterPayment");
        if($negated) Glimpse($player, 3);
        ResumeEffectStackPostResolutionCheck($player);
    } finally {
        $playerID = $savedPlayerID;
    }
}

$customDQHandlers["HorticounterPayChoice"] = function($player, $parts, $lastDecision) {
    $negatingPlayer = intval($parts[0] ?? $player);
    $amount = max(0, intval(DecisionQueueController::GetVariable("horticounterPayment")));
    if($lastDecision === "YES" && $amount > 0 && QueuePreventNegateReserveSelection($player, $amount, "HorticounterReserveSelected|" . $negatingPlayer)) return;
    HorticounterFinish($negatingPlayer, $lastDecision === "YES" && $amount === 0);
};

$customDQHandlers["HorticounterReserveSelected"] = function($player, $parts, $lastDecision) {
    $amount = max(0, intval(DecisionQueueController::GetVariable("horticounterPayment")));
    HorticounterFinish(intval($parts[0] ?? $player), ProcessReservePaymentSelections($player, $lastDecision, $amount));
};
