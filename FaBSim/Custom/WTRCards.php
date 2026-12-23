<?php

/* Welcome to Rathe semantic rules layer.
 * Card families add typed effects; combat/cost/turn hooks consume them. This keeps
 * the individual cards declarative and lets later replacement/listener macros
 * interact with the same events instead of duplicating whole card resolutions.
 */

function FaBWTRBase(string $cardID): string {
    return preg_replace('/_(red|yellow|blue)$/', '', strtolower($cardID));
}

function FaBWTRPitchValue(string $cardID, array $values): int {
    if (str_ends_with($cardID, '_red')) return intval($values[0] ?? 0);
    if (str_ends_with($cardID, '_yellow')) return intval($values[1] ?? 0);
    return intval($values[2] ?? 0);
}

function FaBWTRAddEffect(int $player, string $type, int $amount = 0, array $data = [], bool $nextTurn = false): void {
    if ($type === 'ARC_LEAD') $data = FaBARCLeadEffectData($player, $data);
    $state = FaBGetState(); $bucket = $nextTurn ? 'nextTurnEffects' : 'turnEffects'; $key = (string)$player;
    if (!isset($state[$bucket][$key]) || !is_array($state[$bucket][$key])) $state[$bucket][$key] = [];
    $state[$bucket][$key][] = array_merge(['type' => $type, 'amount' => $amount, 'uses' => 1], $data);
    FaBSetState($state);
}

function FaBWTREffects(int $player): array {
    $state = FaBGetState(); $effects = $state['turnEffects'][(string)$player] ?? [];
    return array_values(array_filter($effects, function ($effect) {
        if (empty($effect['persistentUID'])) return true;
        $source=FaBFindUID(intval($effect['persistentUID']));
        return $source !== null && $source['zone'] === 'Arena';
    }));
}

function FaBWTRMayGoAgain(int $player): bool {
    foreach(FaBWTREffects($player) as $effect) if (($effect['type']??'')==='NO_GO_AGAIN') return false;
    return true;
}

function FaBWTRHeroActive(int $player): bool {
    foreach(GetHero($player) as $iarHero)if(in_array('IAR_WIND_LOCK',(array)($iarHero->TurnEffects??[]),true))return false;
    if(FaBMPGEffects($player,'BLIND'))return false;
    $hero=GetHero($player)[0]??null;if($hero&&FaBSUPSuppressed($hero))return false;
    foreach(GetHero($player) as $o)if(empty($o->removed)&&(in_array('NO_ABILITIES',(array)($o->TurnEffects??[]),true)||!empty(FaBObjectCounters($o)['_overrides']['NO_ABILITIES'])))return false;
    foreach(FaBWTREffects($player) as $effect) if (($effect['type']??'')==='NO_HERO_ABILITY') return false;
    return true;
}

function FaBWTRSetEffects(int $player, array $effects): void {
    $state = FaBGetState(); $state['turnEffects'][(string)$player] = array_values($effects); FaBSetState($state);
}

function FaBWTRTag(object $obj, string $tag): void {
    $tag=FaBPENPowerTag($obj,FaBHVYPowerTag($obj,FaBOUTPowerTag($obj,$tag)));if($tag==='')return;
    $effects = is_array($obj->TurnEffects ?? null) ? $obj->TurnEffects : [];
    if(preg_match('/^WTR_(POWER|DEFENSE):([1-9][0-9]*)$/',$tag))FaBELEKorshemActivity();
    $effects[] = $tag; $obj->TurnEffects = array_values($effects);
}

function FaBWTRTagValue(object $obj, string $prefix): int {
    foreach ((array)($obj->TurnEffects ?? []) as $effect) if (str_starts_with((string)$effect, $prefix . ':')) return intval(substr((string)$effect, strlen($prefix) + 1));
    return 0;
}

function FaBWTRIsWeapon(object $obj): bool { return FaBHasType($obj, 'Weapon'); }
function FaBWTRIsAttackAction(object $obj): bool { return FaBHasType($obj, 'Attack') && FaBHasType($obj, 'Action'); }
function FaBWTRDefendedFromHand(array $state): bool { return !empty($state['handBlockUIDs']); }

// Flock has no X, mode, or optional asset-cost declaration. Its PrepareCard
// macro pays a mandatory reveal effect-cost, after the fixed assets are paid.
function FaBWTRFlockSource(array $pending): ?array {
    $found = FaBFindUID(intval($pending['uid'] ?? 0));
    return $found !== null && $found['zone'] === 'Stack'
        && intval($found['object']->Controller ?? 0) === intval($pending['player'] ?? 0)
        && FaBWTRBase((string)$found['object']->CardID) === 'flock_of_the_feather_walkers'
        ? $found : null;
}

function FaBWTRFlockRevealRefs(int $player, int $excludedUID = 0): array {
    if (FaBUPRBleak()) return [];
    $refs = [];
    foreach (FaBChoiceRefs($player, 'Hand', ['maxCost'=>1]) as $ref) {
        $found = FaBIdentityFromMZ($ref);
        if ($found !== null && intval($found['object']->UniqueID) !== $excludedUID) $refs[] = $ref;
    }
    return $refs;
}

// Do not count the same hand card both as pitch funding and as the reveal.
// $pitched is a prospective next pitch; it is still in Hand during CanPitch.
function FaBWTRFlockCanFundReveal(int $player, object $source, int $cost, ?object $pitched = null): bool {
    $sourceUID = intval($source->UniqueID);
    $pitchUID = $pitched === null ? 0 : intval($pitched->UniqueID);
    $pitchValue = $pitched === null ? 0 : FaBMONPitchValue($player, (string)$pitched->CardID);
    $spendsRecompense = $pitched !== null && $pitchValue === 1 && (bool)FaBMONArena($player, 'talisman_of_recompense');
    $pitchYield = $pitched === null ? 0 : FaBEVRPitch($player, $pitchValue, false);
    foreach (FaBWTRFlockRevealRefs($player, $sourceUID) as $ref) {
        $candidate = FaBIdentityFromMZ($ref);
        $revealUID = intval($candidate['object']->UniqueID);
        if ($revealUID === $pitchUID) continue;
        if (FaBAvailablePitch($player, $sourceUID, [$revealUID, $pitchUID], $spendsRecompense) + $pitchYield >= $cost) return true;
    }
    return false;
}

function FaBWTRFlockPitchPreservesCost(int $player, array $pending, object $pitched): bool {
    if (!isset($pending['wtrFlockStage'])) return true;
    $source = FaBWTRFlockSource($pending);
    if ($source === null || $pending['wtrFlockStage'] !== 'ASSETS' || !empty($pending['wtrFlockAssetsPaid'])) return false;
    return HasNoAbilities($source['object'])
        || FaBWTRFlockCanFundReveal($player, $source['object'], max(0, intval($pending['cost'])), $pitched);
}

// Restore the existing preannouncement snapshot, never a partial resource refund.
// The hash prevents a different or overwritten undo version being used by mistake.
function FaBWTRRollbackFlockPayment(array $pending, string $reason): bool {
    $player = intval($pending['player'] ?? 0);
    $versions = GetVersions($player);
    $version = $versions[0] ?? null;
    $expected = (string)($pending['wtrFlockUndoHash'] ?? '');
    if ($expected !== '' && is_object($version) && hash_equals($expected, hash('sha256', (string)$version->Version))) {
        LoadVersion($player, 0);
        if (function_exists('SetFlashMessage')) SetFlashMessage('Flock play reversed: ' . $reason);
        return true;
    }
    // A corrupted/overwritten snapshot must not turn an unpaid cost into a play.
    $state = FaBGetState();
    if (intval($state['pendingPayment']['uid'] ?? 0) === intval($pending['uid'] ?? 0)) {
        $state['pendingPayment']['wtrFlockStage'] = 'ERROR';
        $state['pendingPayment']['wtrFlockError'] = $reason . ' (preannouncement snapshot unavailable)';
        FaBSetState($state);
    }
    if (function_exists('SetFlashMessage')) SetFlashMessage('Flock payment stopped: preannouncement snapshot unavailable.');
    return true;
}

function FaBWTRFlockPaymentIsComplete(array $pending): bool {
    return ($pending['wtrFlockStage'] ?? '') === 'COMPLETE'
        && !empty($pending['wtrFlockAssetsPaid'])
        && intval($pending['wtrFlockChargedCost'] ?? -1) === max(0, intval($pending['cost']))
        && (!empty($pending['wtrFlockRevealPaid']) || empty($pending['wtrFlockRevealRequired']))
        && FaBWTRFlockSource($pending) !== null;
}

function FaBWTRAdvanceFlockPayment(): bool {
    $state = FaBGetState(); $pending = $state['pendingPayment'];
    if (!is_array($pending) || !isset($pending['wtrFlockStage'])) return false;
    $source = FaBWTRFlockSource($pending);
    if ($source === null) return FaBWTRRollbackFlockPayment($pending, 'source is no longer the announced card on Stack');
    if ($pending['wtrFlockStage'] === 'ERROR') return true;
    if ($pending['wtrFlockStage'] !== 'ASSETS') return true; // Awaiting reveal; never debit again.
    $player = intval($pending['player']); $cost = max(0, intval($pending['cost']));
    if (!empty($pending['wtrFlockAssetsPaid'])) return FaBWTRRollbackFlockPayment($pending, 'inconsistent payment stage');
    if (FaBMSTChi($player) < FaBMSTPendingChi($pending) || intval(GetResources($player)) < $cost) return true;
    $paysAction = in_array((string)$pending['kind'], ['ACTION', 'ATTACK'], true) || !empty($pending['abilityAction']);
    if ($paysAction && intval(GetActionPoints($player)) < 1) return FaBWTRRollbackFlockPayment($pending, 'action cost cannot be paid');
    $revealRequired = !HasNoAbilities($source['object']);
    // Calculate effect-cost availability using the hand that remains after pitching.
    if ($revealRequired && !FaBWTRFlockRevealRefs($player)) return FaBWTRRollbackFlockPayment($pending, 'mandatory reveal cost cannot be paid');
    AddResources($player, intval(GetResources($player)) - $cost);
    if ($paysAction) AddActionPoints($player, intval(GetActionPoints($player)) - 1);
    if(intval($pending['arcBoostDeclaredCount']??0)>0){
        $state=FaBGetState();
        $state['pendingPayment']['arcBoostAssetsPaid']=true;$state['pendingPayment']['arcBoostChargedCost']=$cost;
        FaBSetState($state);
        if(!FaBARCPayDeferredBoostCosts())return true;
        $state=FaBGetState();$pending=$state['pendingPayment'];
        if(!is_array($pending))return true;
    }
    // Bind exactly the eligible card identities before PrepareCard offers them.
    // Their positional Hand references may change when the shared writer saves.
    $revealUIDs = [];
    if ($revealRequired) foreach (FaBWTRFlockRevealRefs($player) as $ref) {
        $candidate = FaBIdentityFromMZ($ref);
        if ($candidate !== null) $revealUIDs[] = intval($candidate['object']->UniqueID);
    }
    if ($revealRequired && !$revealUIDs) return FaBWTRRollbackFlockPayment($pending, 'mandatory reveal became unavailable after assets');
    // Commit the stage before a generated macro can enqueue an await or call Finish.
    $state = FaBGetState();
    $state['pendingPayment']['wtrFlockAssetsPaid'] = true;
    $state['pendingPayment']['wtrFlockChargedCost'] = $cost;
    $state['pendingPayment']['wtrFlockRevealRequired'] = $revealRequired;
    $state['pendingPayment']['wtrFlockRevealUIDs'] = array_values(array_unique($revealUIDs));
    $state['pendingPayment']['wtrFlockStage'] = $revealRequired ? 'REVEAL' : 'COMPLETE';
    FaBSetState($state);
    if (!$revealRequired) return FaBTryCompletePayment();
    if (FaBRunSourceMacro('PrepareCard', $player, (string)$source['object']->CardID, ['mzID'=>$source['mzID']]) < 1) {
        return FaBWTRRollbackFlockPayment($pending, 'PrepareCard macro is unavailable');
    }
    return true;
}

function FaBWTRFlockRevealAnswerIsValid(int $player, string $answer): bool {
    $pending = FaBGetState()['pendingPayment'];
    if (!is_array($pending) || ($pending['wtrFlockStage'] ?? '') !== 'REVEAL'
        || intval($pending['player'] ?? 0) !== $player || empty($pending['wtrFlockAssetsPaid'])
        || empty($pending['wtrFlockRevealRequired']) || !empty($pending['wtrFlockRevealPaid'])
        || FaBWTRFlockSource($pending) === null) return false;
    // Exact membership rejects PASS, multiple refs, foreign zones, removed cards,
    // nonnumeric costs, and cards costing more than one. Recompute after payment.
    if (!in_array($answer, FaBWTRFlockRevealRefs($player), true)) return false;
    $found = FaBIdentityFromMZ($answer);
    return $found !== null && in_array(intval($found['object']->UniqueID),
        array_map('intval', (array)($pending['wtrFlockRevealUIDs'] ?? [])), true);
}

/** Remap only the head, owned plain-spell fixed-Barrier pitch choice for the writer. */
function FaBWTRPlainBarrierPitchChoicesForSave(array $zone, int $seat): array {
    $state = FaBGetState();
    $pending = $state['resolvingReaction'] ?? null;
    if (!is_array($pending) || ($pending['resolutionClass'] ?? '') !== 'PLAIN_SPELL'
        || ($state['pendingPayment'] ?? null) !== null || !FaBSeatIsLive($seat)) return $zone;
    $uid = intval($pending['uid'] ?? 0);
    $controller = intval($pending['controller'] ?? 0);
    $found = $uid > 0 ? FaBFindUID($uid) : null;
    if ($found === null || $found['zone'] !== 'Stack'
        || !FaBPlainSpellResolutionIsManaged($found['object'])
        || (string)$found['object']->CardID !== (string)($pending['cardID'] ?? '')
        || !FaBSeatIsLive($controller) || intval($pending['owner'] ?? 0) !== $controller
        || intval($found['object']->Controller ?? 0) !== $controller
        || intval($found['object']->Owner ?? 0) !== $controller
        || (string)($found['object']->Kind ?? '') !== (string)($pending['kind'] ?? '')
        || intval($found['object']->UniqueID ?? 0) !== $uid) return $zone;
    $live = [];
    foreach ($zone as $index => $row) {
        if ($row == null || $row->Removed()) continue;
        $live[] = $index;
    }
    if (count($live) < 2) return $zone;
    $index = $live[0]; $choice = $zone[$index]; $continuation = $zone[$live[1]];
    if (($choice->Type ?? '') !== 'MZCHOOSE' || ($choice->Tooltip ?? '') !== 'Pitch_for_arcane_barrier'
        || intval($choice->Block ?? 0) !== 1 || intval($continuation->Block ?? 0) !== 1) return $zone;
    $frameKey = FaBReactionQueuedAwaitFrame($continuation);
    $parts = explode('|', (string)($continuation->Param ?? ''));
    if ($frameKey === null || !in_array($frameKey, (array)($pending['ownedFrameKeys'] ?? []), true)
        || in_array($frameKey, (array)($pending['baselineFrameKeys'] ?? []), true)
        || count($parts) !== 4 || ($parts[3] ?? '') !== 'pitched' || !ctype_digit($parts[2] ?? '')
        || preg_match('/^' . preg_quote((string)$pending['cardID'], '/') . ':[0-9]+:ResolveCard-await$/D', $parts[0]) !== 1) return $zone;
    $variables = json_decode((string)GetDecisionQueueVariables(), true);
    $locals = $variables['__awaitFrames'][$frameKey]['locals'] ?? null;
    if (!is_array($locals) || ($locals['mzID'] ?? null) !== ($pending['sourceMZ'] ?? null)
        || intval($locals['uid'] ?? 0) !== $uid || intval($locals['packetSource'] ?? 0) !== $uid
        || intval($locals['victim'] ?? 0) !== $seat || empty($locals['isHero'])
        || intval($locals['packet'] ?? 0) < 1 || intval($locals['cost'] ?? 0) <= intval(GetResources($seat))
        || (string)($locals['pitchRefs'] ?? '') !== (string)($choice->Param ?? '')) return $zone;
    $target = FaBFindUID(intval($locals['packetTarget'] ?? 0));
    $barrier = FaBFindUID(intval($locals['barrierUID'] ?? 0));
    if ($target === null || $target['zone'] !== 'Hero' || intval($target['player']) !== $seat
        || $barrier === null || intval($barrier['player']) !== $seat
        || !in_array($barrier['zone'], ['Equipment','Weapons','Arena','CombatChain'], true)
        || FaBUPRBarrierValue($barrier['mzID']) !== intval($locals['cost'])) return $zone;
    $listed = explode('&', (string)$choice->Param);
    if ($listed === [''] || count(array_unique($listed)) !== count($listed)) return $zone;
    $eligible = explode('&', FaBARCPitchChoices($seat));
    $mapping = []; $next = 0;
    foreach (GetHand($seat) as $oldIndex => $object) {
        // Use exactly the writer's survivor predicate, including ineligible cards.
        if ($object == null || $object->Removed()) continue;
        if (intval($object->UniqueID ?? 0) > 0)
            $mapping['p' . $seat . 'Hand-' . $oldIndex] = 'p' . $seat . 'Hand-' . $next;
        ++$next;
    }
    $refs = [];
    foreach ($listed as $ref) {
        // Intersect the original candidate set; never add another currently legal card.
        if (!isset($mapping[$ref]) || !in_array($ref, $eligible, true)) return $zone;
        $refs[] = $mapping[$ref];
    }
    $param = implode('&', $refs);
    if ($param !== (string)$choice->Param) {
        $copy = clone $choice;
        $copy->Param = $param;
        $zone[$index] = $copy;
    }
    // Frame pitchRefs is a pre-save diagnostic. The exact queued return variable
    // is overwritten by the actual answer before the continuation consumes it;
    // that continuation recomputes pitchRefs if another card must be pitched.
    return $zone;
}

// The shared writer compacts removed objects without changing the live arrays.
// Persist a COPY of this one choice in post-write coordinates, selected by UID.
// Repeated writes derive from the same live state and cannot shift twice.
/** Persist Rise Above's all-Hand alternative-cost choices in post-write coordinates. */
function FaBWTRRiseAboveChoicesForSave(array $zone, int $seat): array {
    if ($seat < 1 || !FaBSeatIsLive($seat)) return $zone;
    $pending = FaBGetState()['pendingPayment'] ?? null;
    if (!is_array($pending) || intval($pending['player'] ?? 0) !== $seat
        || ($pending['kind'] ?? '') !== 'DEFENSE_REACTION') return $zone;
    $uid = intval($pending['uid'] ?? 0);
    $found = FaBFindUID($uid);
    if ($found === null || $found['zone'] !== 'Stack') return $zone;
    $source = $found['object'];
    if (!in_array($source->CardID, ['rise_above_red', 'rise_above_yellow', 'rise_above_blue'], true)
        || intval($source->Controller ?? 0) !== $seat
        || intval($source->SourceUniqueID ?? 0) !== $uid
        || ($source->Kind ?? '') !== 'DEFENSE_REACTION') return $zone;
    $refs = []; $next = 0;
    foreach (GetHand($seat) as $obj) {
        // Match the writer's removal predicate. Every live Hand card is eligible.
        if ($obj == null || $obj->Removed()) continue;
        $refs[] = 'p' . $seat . 'Hand-' . $next++;
    }
    if (!$refs) return $zone;
    $indices = [];
    foreach ($zone as $index => $decision) {
        if (is_object($decision) && !$decision->Removed()) $indices[] = $index;
    }
    for ($i = 0; $i + 1 < count($indices); ++$i) {
        $index = $indices[$i]; $choice = $zone[$index]; $resume = $zone[$indices[$i + 1]];
        $type = (string)($choice->Type ?? '');
        $tooltip = $type === 'MZCHOOSE' ? 'Pay_alternative_cost' : 'Pay_optional_cost';
        if (!in_array($type, ['MZCHOOSE', 'MZMAYCHOOSE'], true)
            || ($choice->Tooltip ?? '') !== $tooltip || ($resume->Type ?? '') !== 'CUSTOM') continue;
        $parts = explode('|', (string)($resume->Param ?? ''));
        if (count($parts) !== 4 || $parts[0] !== $source->CardID . ':0:PrepareCard-await'
            || $parts[2] !== '4' || $parts[3] !== 'chosen'
            || preg_match('/^' . preg_quote($source->CardID . ':0:PrepareCard#', '/') . '[1-9][0-9]*$/D', $parts[1]) !== 1) continue;
        $frame = DecisionQueueController::GetAwaitFrame($parts[1]);
        if (!is_array($frame) || intval($frame['locals']['uid'] ?? 0) !== $uid) continue;
        $copy = clone $choice;
        $copy->Param = implode('&', $refs);
        $zone[$index] = $copy;
    }
    return $zone;
}

/** Persist only the owned DTD Prepare pitch-before-banish chooser in writer coordinates. */
function FaBDTDPreparePitchChoicesForSave(array $zone, int $seat): array {
    if ($seat < 1 || !FaBSeatIsLive($seat)) return $zone;
    // Exact current producers of FaBDTDCostPitchChoices; unknown continuations stay untouched.
    $profiles = [
        'blood_dripping_frenzy_blue' => [0, 5],
        'expendable_limbs_blue' => [1, 8],
        'ram_raider_red' => [1, 8],
        'ram_raider_yellow' => [1, 8],
        'ram_raider_blue' => [1, 8],
        'shaden_scream_red' => [1, 5],
        'shaden_scream_yellow' => [1, 5],
        'shaden_scream_blue' => [1, 5],
        'shaden_swing_red' => [1, 5],
        'shaden_swing_yellow' => [1, 5],
        'shaden_swing_blue' => [1, 5],
        'tribute_to_demolition_red' => [1, 8],
        'tribute_to_demolition_yellow' => [1, 8],
        'tribute_to_demolition_blue' => [1, 8],
        'tribute_to_the_legions_of_doom_red' => [1, 8],
        'tribute_to_the_legions_of_doom_yellow' => [1, 8],
        'tribute_to_the_legions_of_doom_blue' => [1, 8],
    ];
    $pending = FaBGetState()['pendingPayment'] ?? null;
    if (!is_array($pending) || intval($pending['player'] ?? 0) !== $seat
        || !in_array($pending['kind'] ?? '', ['ACTION','ATTACK'], true)
        || intval($pending['cost'] ?? 0) <= intval(GetResources($seat))) return $zone;
    $uid = intval($pending['uid'] ?? 0); $source = FaBFindUID($uid);
    if ($uid < 1 || $source === null || $source['zone'] !== 'Stack') return $zone;
    $object = $source['object']; $id = (string)$object->CardID;
    if (!isset($profiles[$id]) || intval($object->Controller ?? 0) !== $seat
        || intval($object->Owner ?? 0) !== $seat || intval($object->SourceUniqueID ?? 0) !== $uid
        || (string)($object->Kind ?? '') !== (string)$pending['kind']
        || (string)($object->SourceZone ?? '') !== (string)($pending['fromZone'] ?? '')) return $zone;
    [$reserve, $pc] = $profiles[$id];
    $live = [];
    foreach ($zone as $index => $row) if (is_object($row) && !$row->Removed()) $live[] = $index;
    if (count($live) < 2) return $zone;
    $index = $live[0]; $choice = $zone[$index]; $resume = $zone[$live[1]];
    if (($choice->Type ?? '') !== 'MZCHOOSE' || ($choice->Tooltip ?? '') !== 'Pitch_before_banish_cost'
        || intval($choice->Block ?? 0) !== 1 || ($resume->Type ?? '') !== 'CUSTOM'
        || intval($resume->Block ?? 0) !== 1) return $zone;
    $parts = explode('|', (string)($resume->Param ?? ''));
    if (count($parts) !== 4 || $parts[0] !== $id . ':0:PrepareCard-await'
        || $parts[2] !== (string)$pc || $parts[3] !== 'chosen'
        || preg_match('/^' . preg_quote($id . ':0:PrepareCard#', '/') . '[1-9][0-9]*$/D', $parts[1]) !== 1) return $zone;
    $frame = DecisionQueueController::GetAwaitFrame($parts[1]);
    $locals = is_array($frame) ? ($frame['locals'] ?? null) : null;
    if (!is_array($locals) || intval($locals['uid'] ?? 0) !== $uid
        || ($locals['mzID'] ?? null) !== $source['mzID']
        || intval($locals['cost'] ?? 0) !== intval($pending['cost'])
        || ($locals['refs'] ?? null) !== (string)($choice->Param ?? '')) return $zone;
    $listed = explode('&', (string)$choice->Param);
    if ($listed === [''] || count(array_unique($listed)) !== count($listed)) return $zone;
    $eligible = explode('&', FaBDTDCostPitchChoices($seat, $reserve));
    $map = []; $removed = []; $next = 0;
    foreach (GetHand($seat) as $old => $card) {
        $ref = 'p' . $seat . 'Hand-' . $old;
        // Exactly the writer's survivor predicate; ineligible survivors still occupy a slot.
        if ($card == null || $card->Removed()) { $removed[$ref] = true; continue; }
        if (intval($card->UniqueID ?? 0) < 1) return $zone;
        $map[$ref] = 'p' . $seat . 'Hand-' . $next++;
    }
    $refs = [];
    foreach ($listed as $ref) {
        // Only the originally offered absolute own-Hand refs, never a newly eligible card.
        if (preg_match('/^p' . $seat . 'Hand-(0|[1-9][0-9]*)$/D', $ref) !== 1) return $zone;
        if (isset($removed[$ref])) continue;
        if (!isset($map[$ref]) || !in_array($ref, $eligible, true)) return $zone;
        $refs[] = $map[$ref];
    }
    // A removed candidate must never alias its successor after serialization.
    $param = $refs ? implode('&', $refs) : 'p' . $seat . 'Hand-999999';
    if ($param !== (string)$choice->Param) { $copy = clone $choice; $copy->Param = $param; $zone[$index] = $copy; }
    // The actual answer overwrites chosen before use; a repeated pitch recomputes refs.
    // Do not rewrite frame locals, callback Param, opaque strings, or any live zone.
    return $zone;
}

function EngineRemapZoneForSave(array $zone, string $zoneName, int $seat): array {
    if ($zoneName !== 'DecisionQueue' || $seat < 1) return $zone;
    $zone = FaBRemapPositionalChoicesForSave($zone);
    $zone = FaBCRULungingChoicesForSave($zone, $seat);
    $zone = FaBDeclaredReactionChoicesForSave($zone, $seat);
    $zone = FaBWTRPlainBarrierPitchChoicesForSave($zone, $seat);
    $zone = FaBWTRRiseAboveChoicesForSave($zone, $seat);
    $zone = FaBPreparedRouseChoicesForSave($zone, $seat);
    $zone = FaBPreparedDarkestChoicesForSave($zone, $seat);
    $zone = FaBDTDPreparePitchChoicesForSave($zone, $seat);
    $zone = FaBDTDPreventionChoicesForSave($zone, $seat);
    $zone = FaBPreparedHandChoicesForSave($zone, $seat);
    $zone = FaBRemapPendingCardChoiceForSave($zone, $seat);
    $zone = FaBOUTEndTriggerChoiceForSave($zone, $seat);
    $zone = FaBELEFusionChoicesForSave($zone, $seat);
    $zone = FaBHVYBeatChoicesForSave($zone, $seat);
    $pending = FaBGetState()['pendingPayment'];
    if (!is_array($pending) || ($pending['wtrFlockStage'] ?? '') !== 'REVEAL'
        || intval($pending['player'] ?? 0) !== $seat || empty($pending['wtrFlockAssetsPaid'])
        || !empty($pending['wtrFlockRevealPaid']) || !isset($pending['wtrFlockRevealUIDs'])
        || FaBWTRFlockSource($pending) === null) return $zone;
    $bound = array_fill_keys(array_map('intval', (array)$pending['wtrFlockRevealUIDs']), true);
    $eligible = [];
    foreach (FaBWTRFlockRevealRefs($seat) as $ref) {
        $found = FaBIdentityFromMZ($ref);
        if ($found !== null && isset($bound[intval($found['object']->UniqueID)])) {
            $eligible[intval($found['object']->UniqueID)] = true;
        }
    }
    $refs = []; $next = 0;
    foreach (GetHand($seat) as $obj) {
        // Match WriteGamestate's own skip predicate exactly.
        if ($obj == null || $obj->Removed()) continue;
        if (isset($eligible[intval($obj->UniqueID ?? 0)])) $refs[] = 'p' . $seat . 'Hand-' . $next;
        ++$next;
    }
    foreach ($zone as $index => $decision) {
        if (!is_object($decision) || ($decision->Type ?? '') !== 'MZCHOOSE'
            || ($decision->Tooltip ?? '') !== 'Reveal_a_card_for_the_additional_cost') continue;
        $copy = clone $decision;
        $copy->Param = implode('&', $refs);
        $zone[$index] = $copy;
    }
    return $zone;
}

function FaBWTRCanPlay(int $player, array $found, array $state): bool {
    $id = (string)$found['object']->CardID; $base = FaBWTRBase($id);
    if ($id === 'rest_before_battle_yellow' && !HasNoAbilities($found['object'])
        && !FaBMPGSuppressed($found['object']) && !FaBSUPSuppressed($found['object'])
        && FaBHVYCount($player,'WEAPON_ATTACKED') < 1) return false;
    $mandatoryDiscard = ['alpha_rampage','bloodrush_bellow','breakneck_battery','primeval_bellow','reckless_swing','savage_feast','savage_swing','wrecker_romp','barraging_big_horn','swing_fist_think_later'];
    $otherHand = FaBHandCount($player) - ($found['zone'] === 'Hand' ? 1 : 0);
    if (in_array($base, $mandatoryDiscard, true) && $otherHand < 1) return false;
    if (FaBWTRNeedsDiscard($id)) {
        $pitch=[];foreach(GetHand($player)as$obj)if(is_object($obj)&&empty($obj->removed)&&intval($obj->UniqueID)!==intval($found['object']->UniqueID))$pitch[]=max(0,intval(CardPitch($obj->CardID)));
        if(!$pitch || FaBAvailablePitch($player,intval($found['object']->UniqueID))-min($pitch)<FaBCardCost($found['object'],$player))return false;
    }
    if ($base === 'demolition_crew') {
        foreach (GetHand($player) as $obj) if (is_object($obj) && intval($obj->UniqueID) !== intval($found['object']->UniqueID) && intval(CardCost($obj->CardID)) >= 2) return true;
        return false;
    }
    if ($base === 'flock_of_the_feather_walkers') {
        return HasNoAbilities($found['object'])
            || FaBWTRFlockCanFundReveal($player, $found['object'], FaBCardCost($found['object'], $player));
    }
    if ($id === 'enlightened_strike_red' && $otherHand < 1) return false;
    if (FaBHasType($id, 'Attack Reaction') && FaBReactionPriorityForState($state)) {
        $attack = FaBFindUID(intval($state['attackUID']));
        if ($attack === null || intval($state['attacker']) !== $player) return false;
        $obj = $attack['object'];
        // These exact targetless reactions have no Weapon or Stealth play prerequisite.
        if (in_array($id, ['sirens_call_red','nights_embrace_blue'], true)) {
            $currentAttack = FaBFindCurrentAttack($state);
            return $currentAttack !== null
                && intval($currentAttack['object']->Controller ?? $player) === $player;
        }
        if(in_array($base,['agile_engagement','vigorous_engagement','cut_the_deck','shift_the_tide_of_battle'],true))return FaBHasType($obj,'Warrior');
        if(in_array($base,['fatal_engagement','take_the_upper_hand','up_the_ante'],true))return true;
        if($base==='coercive_tendency')return FaBHasType($obj,'Assassin');
        if(in_array($base,['courageous_steelhand','beacon_of_victory','roaring_beam'],true))return true;
        // Lumina has no Weapon play prerequisite; its DTD guard retains Light-attack eligibility.
        if ($id === 'lumina_lance_yellow') return true;
        if(in_array($base,['razors_edge','spike_with_bloodrot','spike_with_frailty','spike_with_inertia'],true))return FaBOUTTargets($player,'stealth')!=='';
        if($base==='short_and_sharp')return FaBOUTTargets($player,'short')!=='';
        if($base==='concealed_blade')return FaBOUTTargets($player,'hybrid')!=='';
        if(in_array($base,['spreading_plague','knives_out','gorgons_gaze'],true))return true;
        if (FaBUsesDeclaredReactionTarget($id)) return HasNoAbilities($found['object']) || FaBDeclaredReactionTargetRefs($player, $id) !== '';
        if($base==='cut_to_the_chase')return FaBDYNAttacks($player,'CONTRACT')!=='';
        if($base==='incision')return FaBHasType($obj,'Dagger');
        if($base==='puncture')return FaBDYNAttacks($player,'BLADE')!=='';
        if ($id === 'lunging_press_blue') return HasNoAbilities($found['object']) || count(FaBCRULungingTargets()) > 0;
        if ($base === 'lunging_press') return FaBWTRIsAttackAction($obj);
        if ($base === 'twinning_blade') return count(FaBChoiceRefs($player,'Weapons',['type'=>'Sword']))>0;
        if ($base === 'ancestral_empowerment') return FaBWTRIsAttackAction($obj) && FaBHasType($obj, 'Ninja');
        if ($base === 'pummel') return (FaBWTRIsWeapon($obj) && (FaBHasType($obj,'Club') || FaBHasType($obj,'Hammer'))) || (FaBWTRIsAttackAction($obj) && intval(CardCost($obj->CardID)) >= 2);
        if ($base === 'razor_reflex') return (FaBWTRIsWeapon($obj) && (FaBHasType($obj,'Dagger') || FaBHasType($obj,'Sword'))) || (FaBWTRIsAttackAction($obj) && intval(CardCost($obj->CardID)) <= 1);
        if ($base === 'rapid_reflex') return HasNoAbilities($found['object']) || FaBUPRAttackChoices($player, 'ZERO') !== '';
        if ($base === 'ironsong_response' && !FaBWTRDefendedFromHand($state)) return false;
        return FaBWTRIsWeapon($obj);
    }
    if (FaBHasType($id, 'Defense Reaction') && $found['zone'] === 'Hand' && FaBCurrentAttackHasKeyword($state,'Dominate') && FaBHandDefendingCount($state,$player) >= 1) return false;
    if (FaBHasType($id, 'Defense Reaction') && FaBReactionPriorityForState($state)) return FaBIsDefendingHero($player,$state);
    return true;
}

function FaBWTRCardDiscarded(int $player, string $cardID, int $uid = 0, ?object $lastKnown = null): void {
    FaBSEADiscarded($player,$cardID,$uid,$lastKnown);
    if (FaBHVYOwnedPower($player,(object)['CardID'=>$cardID]) < 6) return;
    if(FaBHVYHero($player,'kayo')&&!FaBHVYHero($player,'kayo_berserker_runt')&&intval(GetTurnPlayer())===$player&&GetCurrentPhase()==='MAIN'&&!FaBHVYCount($player,'KAYO_DISCARD')){FaBHVYAdd($player,'KAYO_DISCARD');FaBHVYToken($player,'might',1,$player,false);}
    FaBCRUAdd($player,'DISCARD_SIX');
    $hero = GetHero($player); $heroID = (string)($hero[0]->CardID ?? '');
    if (FaBWTRHeroActive($player) && in_array($heroID, ['rhinar','rhinar_reckless_rampage'], true) && intval(GetTurnPlayer()) === $player && GetCurrentPhase()==='MAIN') {
        FaBRequestIntimidate($player);
    }
    foreach (GetWeapons($player) as $weapon) if (is_object($weapon) && empty($weapon->removed) && $weapon->CardID === 'romping_club' && intval(FaBObjectCounters($weapon)['DISCARD_TURN']??0)!==intval(GetTurnNumber())) {
        FaBWTRTag($weapon, 'WTR_POWER:1'); FaBSetObjectCounter($weapon,'DISCARD_TURN',intval(GetTurnNumber()));
    }
}

function FaBWTRCardPitched(int $player, string $cardID): void {
    FaBUPRPitched($player,$cardID);
    FaBOUTPitch($player,$cardID);
    if ($cardID !== 'heart_of_fyendal_blue') return;
    foreach (FaBOpponents($player) as $opponent) if (FaBPENLifeMore($opponent,$player)) { FaBCRUGainLife($player,1); break; }
}

function FaBWTRPreventDamage(int $player, int $amount, string $damageType): int {
    $remaining=[];foreach(FaBWTREffects($player)as$effect){if(($effect['type']??'')!=='PREVENT_DAMAGE'||$amount<=0){$remaining[]=$effect;continue;}$prevent=min($amount,max(0,intval($effect['amount']??0)));$amount-=$prevent;$left=intval($effect['amount']??0)-$prevent;if($left>0){$effect['amount']=$left;$remaining[]=$effect;}}
    FaBWTRSetEffects($player,$remaining);return $amount;
}

function FaBWTRPayAdditionalCosts(int $player, object $stackObj): void {
    $base = FaBWTRBase($stackObj->CardID); $mandatory = ['madcap_charger','madcap_muscle','savage_beatdown','alpha_rampage','bloodrush_bellow','breakneck_battery','primeval_bellow','reckless_swing','savage_feast','savage_swing','wrecker_romp','barraging_big_horn','swing_fist_think_later'];
    if (in_array($base, $mandatory, true)) {
        $uids = FaBDiscardRandom($player, 1); $discard = empty($uids) ? null : FaBFindUID($uids[0]);
        if($discard!==null&&$discard['object']->CardID==='massacre_red'&&FaBWTRIsAttackAction($stackObj)&&FaBHasType($stackObj,'Brute'))FaBRequestIntimidate($player);
        FaBARCSetCard(intval($stackObj->UniqueID),'discardedPower',($discard?FaBHVYOwnedPower($player,$discard['object']):0));
        $stackObj->Params = array_merge((array)$stackObj->Params, ['discardedPower' => ($discard?FaBHVYOwnedPower($player,$discard['object']):0)]);
    }
}

function FaBWTRCardPlayed(int $player, string $mzID, string $cardID, string $fromZone): void {
    $found = FaBIdentityFromMZ($mzID); if ($found === null) return; $obj = $found['object'];
    $state = FaBGetState(); $state['cardsPlayedThisTurn'][(string)$player][] = $cardID; FaBSetState($state);
    // Snapshot additional Red at the play event; the temporary color marker may clear later.
    if ($fromZone !== 'Weapons' && empty(FaBObjectCounters($obj)['MON_ARENA_ATTACK'])
        && intval(CardPitch($cardID)) !== 1 && intval(FaBARCCard(intval($obj->UniqueID),'penColor',0)) === 1)
        FaBWTRAddEffect($player,'PEN_ADDED_RED_PLAYED',1);
    $effects = FaBWTREffects($player); $remaining = [];
    foreach ($effects as $effect) {
        $type = (string)($effect['type'] ?? ''); $applies = false;
        if ($type === 'NEXT_ATTACK') $applies = FaBHasType($cardID, 'Attack') || FaBWTRIsWeapon($obj);
        elseif ($type === 'SUP_NEXT_AA' || $type === 'NEXT_AA') $applies = FaBWTRIsAttackAction($obj);
        elseif ($type === 'NEXT_AA_LOW') $applies = FaBWTRIsAttackAction($obj) && intval(CardCost($cardID)) <= 1;
        elseif ($type === 'NEXT_AA_HIGH') $applies = FaBWTRIsAttackAction($obj) && intval(CardCost($cardID)) >= 2;
        elseif ($type === 'NEXT_BRUTE') $applies = FaBHasType($cardID, 'Brute') && (FaBHasType($cardID, 'Attack') || FaBWTRIsWeapon($obj));
        elseif ($type === 'NEXT_BRUTE_ACTION') $applies = FaBHasType($cardID,'Brute') && FaBWTRIsAttackAction($obj);
        elseif ($type === 'NEXT_GUARDIAN') $applies = FaBHasType($cardID, 'Guardian') && FaBWTRIsAttackAction($obj);
        elseif ($type === 'NEXT_WEAPON') $applies = FaBWTRIsWeapon($obj);
        elseif ($type === 'NEXT_SWORD') $applies = FaBWTRIsWeapon($obj) && FaBHasType($obj,'Sword');
        elseif ($type === 'SWORD_ORDINAL') {
            $sword = FaBWTRIsWeapon($obj) && FaBHasType($obj,'Sword');
            $ordinal = FaBCRUCount($player,'SWORDS') + 1; // CRU records this paid attack below.
            if ($sword && $ordinal > intval($effect['swordOrdinal'] ?? 0)) continue;
            $applies = $sword && $ordinal === intval($effect['swordOrdinal'] ?? 0);
        }
        elseif ($type === 'NEXT_COST') $applies = FaBWTRIsAttackAction($obj);
        elseif ($type === 'NEXT_GUARDIAN_COST') $applies = FaBWTRIsAttackAction($obj) && FaBHasType($cardID,'Guardian');
        elseif ($type === 'FIRST_ACTION_COST') $applies = FaBHasType($cardID,'Action') || FaBWTRIsWeapon($obj);
        if (!$applies) { $remaining[] = $effect; continue; }
        if (in_array($type,['FIRST_ACTION_COST','NEXT_COST','NEXT_GUARDIAN_COST'],true)) continue;
        if (!empty($effect['conditionalBlocks'])) FaBWTRTag($obj, 'WTR_LESS_THAN_TWO_BLOCKS:' . intval($effect['amount']));
        else if (intval($effect['amount'] ?? 0) !== 0) FaBWTRTag($obj, 'WTR_POWER:' . intval($effect['amount']));
        if (!empty($effect['goAgain'])) FaBWTRTag($obj, 'GO_AGAIN');
        if (!empty($effect['hitGoAgain'])) FaBWTRTag($obj, 'WTR_HIT_GO_AGAIN');
        if (!empty($effect['dominate'])) FaBWTRTag($obj, 'DOMINATE');
        if (!empty($effect['warriorDefended'])) FaBWTRTag($obj, 'WTR_WARRIOR_DEFENDED');
        foreach(['monDusk'=>'MON_DUSK_HIT','monPlow'=>'MON_PLOW','monSoul'=>'MON_SOUL_HIT','monBottom'=>'MON_BOTTOM_HIT','monPuppet'=>'MON_PUPPET_HIT'] as $key=>$tag)if(!empty($effect[$key]))FaBWTRTag($obj,$tag);
        if (!empty($effect['nature'])) FaBWTRTag($obj, 'WTR_NATURE_HIT');
    }
    FaBWTRSetEffects($player, $remaining);

    FaBHNTPlayed($player,$obj,$fromZone);FaBSEAPlayed($player,$obj,$fromZone);FaBMPGPlayed($player,$obj,$fromZone);FaBSUPPlayed($player,$obj,$fromZone);FaBPENPlayed($player,$obj,$fromZone);
    FaBFaiCardPlayed($player,$obj);
    FaBCRUCardPlayed($player,$obj,$fromZone);
    FaBMONCardPlayed($player,$obj,$fromZone);
    FaBELEPlayed($player,$obj,$fromZone);
    FaBUPRPlayed($player,$obj);
    FaBDYNPlayed($player,$obj,$fromZone);
    FaBArakniPlayed($player,$obj);
    FaBOUTPlayed($player,$obj,$fromZone);FaBDTDPlayed($player,$obj,$fromZone);FaBEVOPlayed($player,$obj,$fromZone);FaBHVYPlayed($player,$obj,$fromZone);FaBMSTPlayed($player,$obj,$fromZone);FaBROSPlayed($player,$obj,$fromZone);
    if(FaBWTRBase($obj->CardID)==='trade_in'&&$fromZone==='Arsenal')FaBWTRTag($obj,'GO_AGAIN');
    FaBBoltynCardPlayed($player,$obj);
    FaBARCCardPlayed($player,$obj,$fromZone);

    if (FaBWTRIsAttackAction($obj) || FaBWTRIsWeapon($obj)) {
        foreach(GetArena($player)as$aura)if(is_object($aura)&&empty($aura->removed)&&$aura->CardID==='quicken'){
            FaBWTRQueueQuicken($player, $aura, $obj);
        }
    }
    if(FaBWTRIsAttackAction($obj)&&intval(CardCost($cardID))>=3)foreach(FaBWTREffects($player)as$effect)if(($effect['type']??'')==='BRAVO_DOMINATE')FaBWTRTag($obj,'DOMINATE');
    if(FaBWTRIsWeapon($obj)){
        $weapon=FaBFindUID(intval(FaBObjectCounters($obj)['WEAPON_UID']??0));
        if($weapon!==null)foreach((array)$weapon['object']->TurnEffects as$tag)if(in_array($tag,['DOMINATE','WTR_DRAW_HIT'],true))FaBWTRTag($obj,$tag);
    }

    $base = FaBWTRBase($cardID);
    if ($base === 'scar_for_a_scar') FaBWTRQueueLifeOnPlay($player, $obj, 'GO_AGAIN');
    if ($base === 'wounded_bull') FaBWTRQueueLifeOnPlay($player, $obj, 'WTR_WOUNDED_BULL');
    if ($cardID === 'last_ditch_effort_blue' && count(FaBChoiceRefs($player,'Deck')) === 0) { FaBCRUSelfTag($obj, 'WTR_POWER:4'); FaBWTRTag($obj, 'GO_AGAIN'); }
    if (in_array('WTR_NIMBLE_PAID',(array)($obj->TurnEffects??[]),true)){FaBCRUSelfTag($obj,'WTR_POWER:1');FaBWTRTag($obj,'GO_AGAIN');}
    if (in_array('WTR_SLOG_PAID',(array)($obj->TurnEffects??[]),true))FaBWTRTag($obj,'DOMINATE');
    if ($base === 'unmovable' && $fromZone === 'Arsenal') FaBWTRTag($obj, 'WTR_DEFENSE:1');
}

function FaBWTRResolveCard(int $player, object $source, ?object $resolved): void {
    $id = (string)$source->CardID; $base = FaBWTRBase($id); $params = (array)($source->Params ?? []);
    if ($id === 'nights_embrace_blue') {
        if (!HasNoAbilities($source)) FaBWTRAddEffect($player, 'NIGHTS_EMBRACE_TURN', 1);
        return;
    }
    if (in_array($id, ['blade_rush_yellow','engage_steel_red','overbear_red'], true)) {
        if (HasNoAbilities($source)) return;
        if ($id === 'blade_rush_yellow') {
            $swords = FaBCRUCount($player,'SWORDS');
            if ($swords < 1) FaBWTRAddEffect($player,'SWORD_ORDINAL',0,['swordOrdinal'=>1,'goAgain'=>true]);
            if ($swords < 2) FaBWTRAddEffect($player,'SWORD_ORDINAL',1,['swordOrdinal'=>2]);
        } elseif ($id === 'engage_steel_red') {
            FaBWTRAddEffect($player,'NEXT_SWORD',3,['warriorDefended'=>true]);
        } else {
            FaBWTRAddEffect($player,'NEXT_WEAPON',0,['dominate'=>true]);
        }
        return;
    }
    if ($id === 'clearing_bellow_blue') {
        if (!HasNoAbilities($source)) FaBRequestIntimidate($player);
        return;
    }
    $buffs = [
        'awakening_bellow'=>['NEXT_BRUTE_ACTION',[3,2,1]], 'barraging_beatdown'=>['NEXT_BRUTE',[4,3,2]],
        'primeval_bellow'=>['NEXT_BRUTE',[5,4,3]], 'nimblism'=>['NEXT_AA_LOW',[3,2,1]],
        'sloggism'=>['NEXT_AA_HIGH',[6,5,4]], 'sharpen_steel'=>['NEXT_WEAPON',[3,2,1]],
        'en_garde'=>['NEXT_WEAPON',[3]],
        'driving_blade'=>['NEXT_WEAPON',[3,2,1]], 'warriors_valor'=>['NEXT_WEAPON',[3,2,1]],
        'natures_path_pilgrimage'=>['NEXT_WEAPON',[3,2,1]],
    ];
    if (isset($buffs[$base])) {
        [$type,$values] = $buffs[$base]; $data = [];
        if ($base === 'barraging_beatdown') $data['conditionalBlocks'] = true;
        if ($base === 'driving_blade') $data['goAgain'] = true;
        if ($base === 'warriors_valor') $data['hitGoAgain'] = true;
        if ($base === 'natures_path_pilgrimage') $data['nature'] = true;
        FaBWTRAddEffect($player, $type, FaBWTRPitchValue($id, $values), $data);
        if (in_array($base, ['awakening_bellow','barraging_beatdown'], true)) FaBRequestIntimidate($player);
        return;
    }
    if ($base === 'sigil_of_solace') { FaBCRUGainLife($player,FaBWTRPitchValue($id,[3,2,1])); return; }
    if ($id === 'tome_of_fyendal_yellow') { DoDrawCard($player,2); if(($source->SourceZone??'')==='Arsenal') FaBCRUGainLife($player,FaBHandCount($player)); return; }
    if ($id === 'bloodrush_bellow_yellow') { FaBWTRAddEffect($player,'BRUTE_TURN',2); if(intval($params['discardedPower']??0)>=6){DoDrawCard($player,2);if(FaBWTRMayGoAgain($player))AddActionPoints($player,intval(GetActionPoints($player))+1);} return; }
    if ($base === 'breakneck_battery' && intval($params['discardedPower']??0)>=6 && $resolved) { FaBWTRTag($resolved,'GO_AGAIN'); return; }
    if ($base === 'savage_feast' && intval($params['discardedPower']??0)>=6) { DoDrawCard($player,1); return; }
    if ($id === 'enlightened_strike_red' && $resolved) { if(intval($params['estrikeMode']??-1)===0)DoDrawCard($player,1); return; }
    if ($id === 'bone_head_barrier_yellow') { $roll=EngineRandomInt(1,6); FaBEVRRememberDieRoll($player,$roll); FaBWTRAddEffect($player,'PREVENT_DAMAGE',$roll); return; }
    if ($id === 'reckless_swing_blue' && intval($params['discardedPower']??0)>=6) DoDamage($player,'',intval(FaBGetState()['attacker']),2,'PHYSICAL');
    if ($base === 'blessing_of_deliverance') foreach (GetPitch($player) as $pitched) if (is_object($pitched) && empty($pitched->removed) && intval(CardCost($pitched->CardID))>=3) { DoDrawCard($player,1); break; }
    if ($base === 'flic_flak') FaBWTRAddEffect($player,'NEXT_COMBO_DEFENSE',2,['skipDefenseEvent'=>['uid'=>intval($source->UniqueID),'turn'=>intval(GetTurnNumber()),'played'=>count((array)(FaBGetState()['cardsPlayedThisTurn'][(string)$player]??[]))]]);
    if ($base === 'stonewall_confidence') FaBWTRAddEffect($player,'DEFENSE_HIGH_COST',FaBWTRPitchValue($id,[4,3,2]),['persistentUID'=>intval($resolved->UniqueID??0),'uses'=>99]);
    if ($id === 'forged_for_war_yellow') FaBWTRAddEffect($player,'EQUIPMENT_DEFENSE',1,['persistentUID'=>intval($resolved->UniqueID??0),'uses'=>99]);
    if ($base === 'pummel' || $base === 'razor_reflex' || in_array($base,['rout','overpower','ironsong_response','biting_blade','stroke_of_foresight','ancestral_empowerment','glint_the_quicksilver','singing_steelblade'],true)) FaBWTRResolveReaction($player,$source);
}

function FaBWTRResolveReaction(int $player, object $source): void {
    $state=FaBGetState(); $attack=FaBFindUID(intval($state['attackUID']??0)); if($attack===null)return;
    $id=$source->CardID; $base=FaBWTRBase($id); $amount=0;
    $maps=['pummel'=>[4,3,2],'razor_reflex'=>[3,2,1],'overpower'=>[4,3,2],'ironsong_response'=>[3,2,1],'biting_blade'=>[3,2,1],'stroke_of_foresight'=>[3,2,1]];
    if(isset($maps[$base])) $amount=FaBWTRPitchValue($id,$maps[$base]);
    if($base==='overpower' && FaBWTRDefendedFromHand($state)) $amount+=2;
    if($base==='ironsong_response' && !FaBWTRDefendedFromHand($state)) $amount=0;
    if($base==='rout')$amount=3; if($base==='ancestral_empowerment')$amount=1; if($base==='glint_the_quicksilver')FaBWTRTag($attack['object'],'GO_AGAIN');
    if($amount)FaBCRUSelfTag($attack['object'],'WTR_POWER:'.$amount);
    if($base==='ancestral_empowerment')DoDrawCard($player,1);
    if($base==='glint_the_quicksilver' && FaBWTRDefendedFromHand($state))DoDrawCard($player,1);
    if($base==='pummel'&&FaBWTRIsAttackAction($attack['object']))FaBWTRTag($attack['object'],'WTR_PUMMEL_HIT');
    if($base==='razor_reflex'&&FaBWTRIsAttackAction($attack['object']))FaBWTRTag($attack['object'],'WTR_HIT_GO_AGAIN');
    if($base==='biting_blade'&&FaBWTRDefendedFromHand($state))foreach(GetWeapons($player)as$weapon)if(is_object($weapon))FaBWTRTag($weapon,'WTR_POWER:1');
}

function FaBWTRAttackDeclared(int $player, object $attack, int $defender): void {
    $id=$attack->CardID;$base=FaBWTRBase($id);$state=FaBGetState();
    if(!HasNoAbilities($attack)&&(in_array($base,['pack_hunt','smash_instinct'],true)||$base==='alpha_rampage'))FaBRequestIntimidate($player,1,intval($attack->UniqueID));
    $combo=[
      'rising_knee_thrust'=>['leg_tap',2,true,false], 'blackout_kick'=>['rising_knee_thrust',3,false,false],
      'open_the_center'=>['head_jab',1,true,true],
      'hurricane_technique'=>['rising_knee_thrust',1,true,false], 'mugenshi_release'=>['whelming_gustwave',1,true,false],
    ];
    if(isset($combo[$base])){[$required,$power,$go,$dom]=$combo[$base];if(FaBWTRBase((string)$state['previousAttackCardID'])===$required){if($power)FaBCRUSelfTag($attack,'WTR_POWER:'.$power);if($go)FaBWTRTag($attack,'GO_AGAIN');if($dom)FaBWTRTag($attack,'DOMINATE');if($base==='hurricane_technique')FaBWTRTag($attack,'WTR_RETURN_HAND');}}
    if($base==='pounding_gale'&&FaBWTRBase((string)$state['previousAttackCardID'])==='open_the_center')FaBWTRTag($attack,'WTR_DOUBLE_DAMAGE');
    if($base==='flock_of_the_feather_walkers')FaBWTRQueueFlockToken($player, $attack);
    foreach(FaBWTREffects($player)as$effect)if(($effect['type']??'')==='WEAPON_TURN'&&FaBWTRIsWeapon($attack)){FaBWTRTag($attack,'WTR_POWER:'.intval($effect['amount']));if(!empty($effect['dominate']))FaBWTRTag($attack,'DOMINATE');if(!empty($effect['drawOnHit']))FaBWTRTag($attack,'WTR_DRAW_HIT');}
}

function FaBWTRNonEquipmentBlockCount(array $state): int {
    $n=0;foreach(FaBSeatOrder() as $seat)foreach(GetCombatChain($seat) as $obj)if(is_object($obj)&&empty($obj->removed)&&intval($obj->ChainLink??0)===intval($state['chainLink'])&&in_array($obj->Role??'',['DEFENSE','DEFENSE_REACTION'],true)&&($obj->FromZone??'')!=='Equipment')++$n;return $n;
}

function FaBWTRDefendedByType(object $attack, string $type): bool {
    $uid = intval($attack->UniqueID ?? 0); $found = FaBFindUID($uid);
    if ($uid < 1 || $found === null || $found['zone'] !== 'CombatChain') return false;
    $live = $found['object']; $link = intval($live->ChainLink ?? 0);
    if (($live->Role ?? '') !== 'ATTACK' || $link < 1 || HasNoAbilities($live)) return false;
    foreach (FaBSeatOrder() as $seat) foreach (GetCombatChain($seat) as $defender) {
        if (is_object($defender) && empty($defender->removed)
            && intval($defender->ChainLink ?? 0) === $link
            && in_array($defender->Role ?? '', ['DEFENSE','DEFENSE_REACTION'], true)
            && FaBHasType($defender, $type)) return true;
    }
    return false;
}

function FaBWTRAttackPowerModifier(int $player, object $attack, array $state): int {
    $delta=0;foreach((array)($attack->TurnEffects??[]) as $effect){if(str_starts_with((string)$effect,'WTR_POWER:'))$delta+=intval(substr($effect,10));if(str_starts_with((string)$effect,'WTR_LESS_THAN_TWO_BLOCKS:')&&FaBWTRNonEquipmentBlockCount($state)<2)$delta+=intval(substr($effect,25));if($effect==='WTR_WARRIOR_DEFENDED'&&FaBWTRDefendedByType($attack,'Warrior'))++$delta;}
    $delta+=FaBFaiPower($player,$attack);
    $base=FaBWTRBase($attack->CardID);
    if(!FaBCRUCount($player,'SNAG')&&$base==='barraging_brawnhide'&&FaBWTRNonEquipmentBlockCount($state)<2)$delta++;
    if(!FaBCRUCount($player,'SNAG')&&$base==='fluster_fist'&&FaBWTRBase((string)$state['previousAttackCardID'])==='open_the_center')$delta+=intval($state['chainHits']??0);
    foreach(FaBWTREffects($player)as$effect)if(($effect['type']??'')==='BRUTE_TURN'&&FaBHasType($attack,'Brute'))$delta+=intval($effect['amount']);
    if (($attack->Role ?? '') === 'ATTACK' && intval($attack->Controller ?? $player) === $player
        && FaBHasKeyword($attack, 'Stealth')
        && (!FaBWTRIsAttackAction($attack) || !FaBCRUCount($player, 'SNAG'))) {
        foreach (FaBWTREffects($player) as $effect)
            if (($effect['type'] ?? '') === 'NIGHTS_EMBRACE_TURN') $delta += intval($effect['amount'] ?? 0);
    }
    if(FaBWTRIsWeapon($attack)){
        $source=FaBFindUID(intval(FaBObjectCounters($attack)['WEAPON_UID']??0));
        if($source!==null){$delta+=intval(FaBObjectCounters($source['object'])['POWER']??0);foreach((array)$source['object']->TurnEffects as$tag)if(str_starts_with($tag,'WTR_POWER:'))$delta+=intval(substr($tag,10));}
    }
    if($attack->CardID==='anothos'){ $high=0;foreach(GetPitch($player)as$o)if(is_object($o)&&intval(CardCost($o->CardID))>=3)++$high;if($high>=2)$delta+=2; }
    return $delta;
}

function FaBWTRAttackHasGoAgain(array $state, object $attack): bool {
    foreach(FaBWTREffects(intval($state['attacker']))as$effect)if(($effect['type']??'')==='NO_GO_AGAIN')return false;
    if(FaBCRUGoAgain(intval($state['attacker']),$attack,$state))return true;
    if($attack->CardID==='harmonized_kodachi')foreach(GetPitch(intval($state['attacker']))as$o)if(is_object($o)&&empty($o->removed)&&is_numeric(CardCost($o->CardID))&&intval(CardCost($o->CardID))===0)return true;
    return false;
}

function FaBWTRMoveReplacement(object $obj,string $destination,int $owner):bool{
    if($destination!=='Graveyard')return false;if(FaBWTRBase($obj->CardID)==='drone_of_brutality'){FaBMoveUID(intval($obj->UniqueID),'Deck',$owner);return true;}if(in_array('WTR_RETURN_HAND',(array)($obj->TurnEffects??[]),true)&&!empty(FaBGetState()['attackHit'])){FaBMoveUID(intval($obj->UniqueID),'Hand',$owner);return true;}return false;
}

function FaBWTRApplyNextDefense(int $player, object $obj): void {
    if(FaBHasType($obj,'Action')&&FaBELECount($player,'NEXT_DEFENSE')){FaBWTRTag($obj,'WTR_DEFENSE:'.FaBELECount($player,'NEXT_DEFENSE'));FaBELEClear($player,'NEXT_DEFENSE');}
    $remaining=[];
    foreach(FaBWTREffects($player)as$effect){
        if(($effect['type']??'')==='NEXT_COMBO_DEFENSE'){
            // Exclude only the originating completion, before this new next-card effect can apply.
            $skip=(array)($effect['skipDefenseEvent']??[]);
            if(intval($skip['uid']??0)>0&&intval($skip['turn']??0)>0&&intval($skip['played']??0)>0&&intval($skip['uid'])===intval($obj->UniqueID)&&intval($skip['turn'])===intval(GetTurnNumber())&&intval($skip['played'])===count((array)(FaBGetState()['cardsPlayedThisTurn'][(string)$player]??[]))){
                unset($effect['skipDefenseEvent']);$remaining[]=$effect;continue;
            }
            if(FaBHasKeyword($obj,'Combo'))FaBWTRTag($obj,'WTR_DEFENSE:'.intval($effect['amount']));
        }else $remaining[]=$effect;
    }
    FaBWTRSetEffects($player,$remaining);
}

function FaBWTRDefenseModifier(int $player, object $obj): int {
    $delta=(FaBWTRIsAttackAction($obj)?FaBFaiEffect($player,'AOW_STATS'):0)+FaBELEDefense($player,$obj)+FaBEVRDefense($player,$obj)+FaBDYNDefense($player,$obj)+FaBOUTDefense($player,$obj)+FaBDTDDefense($player,$obj)+FaBEVODefense($player,$obj)+FaBHVYDefense($player,$obj)+FaBMSTDefense($player,$obj)+FaBROSDefense($player,$obj)+FaBHNTDefense($player,$obj)+FaBSUPDefense($player,$obj)+FaBBoltynDefense($player,$obj);
    // Steel's continuous bonus belongs to its own defending link.
    if ($obj->CardID === 'steel_on_steel_red' && FaBDefendingCardFacesWeapon($obj)) ++$delta;
    foreach((array)($obj->TurnEffects??[])as$tag)if(str_starts_with($tag,'WTR_DEFENSE:'))$delta+=intval(substr($tag,12));
    foreach(FaBWTREffects($player)as$e){
        $type=$e['type']??'';
        if($type==='DEFENSE_HIGH_COST'&&intval(CardCost($obj->CardID))>=3)$delta+=intval($e['amount']);
        if($type==='EQUIPMENT_DEFENSE'&&FaBHasType($obj,'Equipment'))$delta+=intval($e['amount']);
    }
    return $delta;
}

function FaBWTRCostModifier(int $player, object $obj): int {
    $delta=-intval(FaBObjectCounters($obj)['FAI_RESENTMENT']??0);
    foreach(FaBWTREffects($player)as$e){
        $type=$e['type']??'';
        if($type==='NEXT_COST'&&FaBWTRIsAttackAction($obj))$delta-=intval($e['amount']);
        if($type==='NEXT_GUARDIAN_COST'&&FaBWTRIsAttackAction($obj)&&FaBHasType($obj,'Guardian'))$delta-=intval($e['amount']);
        if($type==='FIRST_ACTION_COST'&&FaBHasType($obj,'Action'))$delta+=intval($e['amount']);
    }
    return $delta;
}

function FaBWTRHit(int $player, object $attack, int $amount): void {
    $state=FaBGetState();
    $state['hitsThisTurn'][(string)$player][]=intval($attack->UniqueID);
    $state['chainHits']=intval($state['chainHits']??0)+1;
    $state['consecutiveHits']=intval($state['consecutiveHits']??0)+1;
    if(FaBWTRIsAttackAction($attack))$state['attackActionHits'][(string)$player]=intval($state['attackActionHits'][(string)$player]??0)+1;
    $weaponUID=intval(FaBObjectCounters($attack)['WEAPON_UID']??0);
    if($weaponUID>0)$state['weaponHits'][(string)$weaponUID]=intval($state['weaponHits'][(string)$weaponUID]??0)+1;
    FaBSetState($state);
    if(FaBCRUHitSuppressed($attack,true))return;
    if(!FaBCRUHitSuppressed($attack)){
    $base=FaBWTRBase($attack->CardID);
    if($base==='snatch')FaBWTRQueueDrawOnHit($player,$attack);
    if($base==='command_and_conquer')FaBWTRQueueCommandAndConquerHit($player,$attack,$amount);
    FaBWTRQueuePureTokenHit($player,$attack,$amount);
    if(in_array('WTR_DRAW_HIT',(array)$attack->TurnEffects,true))FaBWTRQueueDrawOnHit($player,$attack);
    // Each granted ability triggers separately; capture the hit hero now.
    foreach ((array)($attack->TurnEffects ?? []) as $tag) {
        if ($tag === 'WTR_PUMMEL_HIT' && ($state['attackTarget']['type'] ?? '') === 'HERO') {
            FaBWTRQueueGrantedHit($player, $attack, 'DISCARD',
                intval($state['attackTarget']['player'] ?? $state['defender'] ?? 0));
        } elseif ($tag === 'WTR_HIT_GO_AGAIN') {
            FaBWTRQueueGrantedHit($player, $attack, 'GO_AGAIN');
        }
    }
    if(in_array('WTR_NATURE_HIT',(array)$attack->TurnEffects,true)&&empty(FaBChoiceRefs($player,'Arsenal'))){
        $topRefs=FaBChoiceRefs($player,'Deck');$topRef=$topRefs[0]??'';
        FaBRevealChoices($player,$topRef);
        $top=FaBIdentityFromMZ($topRef);
        if($top!==null&&FaBHasType($top['object'],'Action'))FaBMoveUID(intval($top['object']->UniqueID),'Arsenal',$player);
    }
    if($amount>=4)FaBWTRCrush($player,intval($state['defender']),$attack);
    }
    $hero=GetHero($player);$heroObj=$hero[0]??null;$heroID=$heroObj->CardID??'';
    if(FaBWTRHeroActive($player)&&in_array($heroID,['dorinthea','dorinthea_ironsong'],true)&&$weaponUID>0&&intval(FaBObjectCounters($heroObj)['USED_TURN']??0)!==intval(GetTurnNumber())){
        $weapon=FaBFindUID($weaponUID);
        if($weapon!==null)$weapon['object']->Status=2;
        FaBSetObjectCounter($heroObj,'USED_TURN',intval(GetTurnNumber()));
    }
    foreach(GetEquipment($player)as$equipment)if(is_object($equipment)&&empty($equipment->removed)&&$equipment->CardID==='mask_of_momentum'&&FaBWTRIsAttackAction($attack)&&intval($state['consecutiveHits'])>=3&&intval(FaBObjectCounters($equipment)['DRAWN_TURN']??0)!==intval(GetTurnNumber())){
        DoDrawCard($player,1);FaBSetObjectCounter($equipment,'DRAWN_TURN',intval(GetTurnNumber()));
    }
    if($attack->CardID==='dawnblade'&&$weaponUID>0&&intval($state['weaponHits'][(string)$weaponUID]??0)===2){
        $weapon=FaBFindUID($weaponUID);
        if($weapon!==null)FaBSetObjectCounter($weapon['object'],'POWER',intval(FaBObjectCounters($weapon['object'])['POWER']??0)+1);
    }
}

function FaBWTRNeedsDiscard(string $id): bool {
    return in_array(FaBWTRBase($id),['madcap_charger','madcap_muscle','savage_beatdown','alpha_rampage','bloodrush_bellow','breakneck_battery','primeval_bellow','reckless_swing','savage_feast','savage_swing','wrecker_romp','barraging_big_horn','swing_fist_think_later'],true);
}
function FaBWTRCanDraw(int $player):bool{foreach(FaBWTREffects($player)as$effect)if(($effect['type']??'')==='NO_DRAW_ACTION_PHASE'&&GetCurrentPhase()==='MAIN')return false;return true;}
function FaBWTRIntellectModifier(int $player):int{$evo=FaBSEACount($player,'INTELLECT')+FaBROSIntellect($player)+FaBEVOEffect($player,'INTELLECT')+FaBHVYCount($player,'BASE_INTELLECT')+FaBRoguelikeIntellectModifier($player);foreach(FaBLiveSeats() as $seat)$evo-=count(FaBMONArena($seat,'contest_the_mindfield'));foreach(FaBWTREffects($player)as$effect)if(($effect['type']??'')==='INTELLECT')return $evo+intval($effect['amount']);return $evo;}

/** Disable's Crush earns a responseable layer; no Arsenal card moves at capture. */
function FaBWTRQueueDisableCrush(int $player,int $defender,object $attack):void {
    $state=FaBGetState();$uid=intval($attack->UniqueID??0);
    if(!FaBSeatIsLive($player)||!FaBSeatIsLive($defender)||$uid<1
        ||FaBWTRBase((string)($attack->CardID??''))!=='disable'||HasNoAbilities($attack)
        ||($state['attackTarget']['type']??'')!=='HERO'
        ||intval($state['attackTarget']['player']??0)!==$defender)return;
    FaBROSQueue($player,(string)$attack->CardID,$uid,
        ['rosEvent'=>'wtrDisableCrush','wtrDisableVictim'=>$defender]);
}

/** Resolve against the captured hit Hero's current Arsenal, independently of source departure. */
function FaBWTRResolveDisableCrush(int $player,object $layer):void {
    if(!FaBSeatIsLive($player)||($layer->Kind??'')!=='ABILITY'
        ||intval($layer->Controller??0)!==$player||intval($layer->SourceUniqueID??0)<1
        ||FaBWTRBase((string)($layer->CardID??''))!=='disable'
        ||($layer->Params['rosEvent']??'')!=='wtrDisableCrush')return;
    $victim=intval($layer->Params['wtrDisableVictim']??0);if(!FaBSeatIsLive($victim))return;
    // Preserve the existing sole-Arsenal-card operation. Multiple-card selection is not qualified here.
    foreach(GetArsenal($victim)as$o)if(is_object($o)&&empty($o->removed)){
        $owner=intval($o->Owner??$victim);if(!in_array($owner,FaBSeatOrder(),true))return;
        $previous=$GLOBALS['fabEffectController']??0;$GLOBALS['fabEffectController']=$player;
        try{FaBMoveUID(intval($o->UniqueID),'Deck',$owner);}finally{$GLOBALS['fabEffectController']=$previous;}
        break;
    }
}

function FaBWTRResolveBoulderDrop(object $layer): void {
    $defender = intval($layer->Params['wtrBoulderDefender'] ?? 0);
    if (!FaBSeatIsLive($defender)) return;
    $hand = FaBChoiceRefs($defender, 'Hand');
    if (!$hand) return;
    DecisionQueueController::AddDecision($defender, 'MZCHOOSE', implode('&', $hand), 1, 'Choose_a_card_to_put_on_top_of_your_deck');
    DecisionQueueController::AddDecision($defender, 'CUSTOM', 'FAB_WTR_BOULDER_DROP', 1);
}

function FaBWTRCrush(int $player,int $defender,object $attack):void{
    $base=FaBWTRBase($attack->CardID);
    if($base==='disable')FaBWTRQueueDisableCrush($player,$defender,$attack);
    elseif ($base === 'boulder_drop' && FaBSeatIsLive($defender)) {
        $target = FaBGetState()['attackTarget'] ?? [];
        if (($target['type'] ?? '') === 'HERO' && intval($target['player'] ?? 0) === $defender) {
            FaBROSQueue($player, $attack->CardID, intval($attack->UniqueID),
                ['rosEvent' => 'wtrBoulderDrop', 'wtrBoulderDefender' => $defender]);
        }
    }
    elseif($base==='cartilage_crush')FaBWTRAddEffect($defender,'FIRST_ACTION_COST',1,[],true);
    elseif($base==='debilitate')FaBWTRAddEffect($defender,'NEXT_ATTACK',-2,[],true);
    elseif($base==='cranial_crush')FaBWTRAddEffect($defender,'NO_DRAW_ACTION_PHASE',0,[],true);
    elseif($base==='spinal_crush')FaBWTRAddEffect($defender,'NO_GO_AGAIN',0,[],true);
    elseif($base==='crush_confidence')FaBWTRAddEffect($defender,'NO_HERO_ABILITY',0,['expiresAfterTurnOf'=>$defender]);
}

function FaBWTRDefended(int $player,object $card):void { if(FaBWTRBase($card->CardID)==='steelblade_shunt'){ $s=FaBGetState();$a=FaBFindUID(intval($s['attackUID']??0));if($a!==null&&FaBWTRIsWeapon($a['object']))DoDamage($player,'',intval($s['attacker']),1,'PHYSICAL'); } }

function FaBWTRCreateArena(int $player,string $cardID,bool $raw=false,?int $owner=null):?object { if(!$raw&&FaBHasType($cardID,'Token'))return FaBHVYToken($player,$cardID,1,null,null,false,$owner); $o=AddArena($player,CardID:$cardID,Owner:($owner??$player),Controller:$player,Status:2);if($o!==null)FaBEVRAfterMove($player,$o,'','Arena');if($o!==null)FaBROSAfterMove($player,$o,'','Arena');if($o!==null)FaBHNTAfterMove($player,$o,'','Arena');if($o!==null)FaBSEAAfterMove($player,$o,'','Arena');if($o!==null)FaBMPGAfterMove($player,$o,'','Arena');if($o!==null)FaBSUPAfterMove($player,$o,'','Arena');if($o!==null)FaBPENAfterMove($player,$o,'','Arena');if($o!==null)FaBOMNAfterMove($player,$o,'','Arena');if($o!==null)FaBIARAfterMove($player,$o,'','Arena');if($o!==null&&$cardID==='zen_state')FaBSetObjectCounter($o,'BALANCE',1);if($o!==null&&$cardID==='spectral_shield')FaBPrismShieldCreated($player);return $o; }

function FaBWTRCanActivate(int $player,string $mzID):bool {
    if (FaBReactionResolutionIsPending()) return false;
    if(!FaBSeatIsLive($player)||intval(GetWinner())!==0||intval(GetPriorityPlayer())!==$player||FaBHasPendingDecision())return false;
    $f=FaBIdentityFromMZ($mzID);if($f===null||($f['player']!==$player&&$f['object']->CardID!=='great_library_of_solana'))return false;
    if(FaBSUPBaitLocked($player,$f['object']))return false;
    $state=FaBGetState();if($state['pendingPayment']!==null)return false;
    $id=$f['object']->CardID;
    if(FaBHasType($f['object'],'Weapon')&&!FaBDTDRestrictions($player,$f['object'],true,true))return false;
    if(FaBMONLocked($player)||FaBUPRLocked($player)||FaBUPRFrozen($f['object']))return false;
    if(FaBHasType($f['object'],'Equipment')&&FaBELECount($player,'NO_EQUIPMENT'))return false;
    if(!FaBEVOWeaponLegal($player,$f['object']))return false;
    if(FaBSEAWeaponCanAttack($player,$f))return true;
    if(FaBDYNWeaponCanAttack($player,$f))return true;
    if(FaBMONArenaCanAttack($player,$f))return true;
    if(FaBARCAbilityActions($player,$f))return true;
    // ARC owns exceptional hidden equipment abilities; native fallbacks still need a functional source.
    if(HasNoAbilities($f['object']))return false;
    $weapons=['seven_sin_nebula'=>1,'savage_claw'=>2,'shield_beater'=>4,'searing_emberblade'=>2,'titans_fist'=>3,'winters_wail'=>3,'duskblade'=>1,'rosetta_thorn'=>1,'dread_scythe'=>3,'galaxxi_black'=>1,'hatchet_of_body'=>1,'hatchet_of_mind'=>1,'hexagore_the_death_hydra'=>2,'ravenous_meataxe'=>2,'raydn_duskbane'=>0,'anothos'=>3,'romping_club'=>2,'dawnblade'=>1,'harmonized_kodachi'=>1,'nebula_blade'=>2,'teklo_plasma_pistol'=>0,'teklo_blaster'=>FaBTekloBlasterCost($player),'cintari_saber'=>1,'edge_of_autumn'=>1,'zephyr_needle'=>1,'mandible_claw'=>2,'reaping_blade'=>1,'talishar_the_lost_prince'=>2,'sledge_of_anvilheim'=>4,'plasma_barrel_shot'=>0];
    if(isset($weapons[$id])){
        if($id==='seven_sin_nebula'&&!FaBMONCount($player,'BANISH_PLAYED'))return false;
        if(FaBARCEffect($player,'ARC_LEDGER')&&FaBARCEffect($player,'ARC_ACTIONS')>=1)return false;
        $spec=['timing'=>'ACTION','cost'=>$weapons[$id]+FaBARCEffect($player,'ARC_FIRST_ATTACK_COST')+FaBCRUWeaponCost($player,$id),'cardID'=>$id,'sourceUID'=>intval($f['object']->UniqueID)];
        return FaBHNTWeaponLegal($player)&&$f['zone']==='Weapons'&&intval(GetTurnPlayer())===$player&&($id==='teklo_plasma_pistol'?intval(FaBObjectCounters($f['object'])['STEAM']??0)>0:($id==='sledge_of_anvilheim'||(FaBCRUWeaponReady($f['object'])&&($id!=='plasma_barrel_shot'||intval(FaBObjectCounters($f['object'])['STEAM']??0)>0))))&&in_array($state['window'],['ACTION','RESOLUTION'],true)&&intval(GetActionPoints($player))>0&&FaBAvailablePitch($player)>=FaBWTRAbilityCost($player,$spec);
    }
    $spec=FaBWTRAbilitySpec($id);
    return $spec!==null&&FaBWTRAbilityLegal($player,$f,$spec);
}

function FaBWTRActivate(int $player,string $mzID,?int $index=null):bool {
    if(!FaBWTRCanActivate($player,$mzID))return false;
    $f=FaBIdentityFromMZ($mzID);$o=$f['object'];$id=$o->CardID;
    if(FaBSEAWeaponCanAttack($player,$f))return FaBSEAWeaponAttack($player,$f);
    if(FaBDYNWeaponCanAttack($player,$f))return FaBDYNWeaponAttack($player,$f);
    if(FaBMONArenaCanAttack($player,$f))return FaBMONArenaAttack($player,$f);
    $actions=FaBARCAbilityActions($player,$f);
    if($actions){$index??=array_key_first($actions);return isset($actions[$index])&&FaBARCActivate($player,$f,$index);}
    SaveUndoVersion($player,'Before activating '.(CardName($id)?:$id));
    $weapons=['seven_sin_nebula'=>1,'savage_claw'=>2,'shield_beater'=>4,'searing_emberblade'=>2,'titans_fist'=>3,'winters_wail'=>3,'duskblade'=>1,'rosetta_thorn'=>1,'dread_scythe'=>3,'galaxxi_black'=>1,'hatchet_of_body'=>1,'hatchet_of_mind'=>1,'hexagore_the_death_hydra'=>2,'ravenous_meataxe'=>2,'raydn_duskbane'=>0,'anothos'=>3,'romping_club'=>2,'dawnblade'=>1,'harmonized_kodachi'=>1,'nebula_blade'=>2,'teklo_plasma_pistol'=>0,'teklo_blaster'=>FaBTekloBlasterCost($player),'cintari_saber'=>1,'edge_of_autumn'=>1,'zephyr_needle'=>1,'mandible_claw'=>2,'reaping_blade'=>1,'talishar_the_lost_prince'=>2,'sledge_of_anvilheim'=>4,'plasma_barrel_shot'=>0];
    if(isset($weapons[$id])){
        if($id==='seven_sin_nebula'&&!FaBMONCount($player,'BANISH_PLAYED'))return false;
        $weaponUID=intval($o->UniqueID);
        $target=FaBClaimOrRequestAttackTarget($player,$weaponUID,'ACTIVATE');
        if($target===null)return true;
        if($target===false)return false;
        $stack=AddStack(CardID:$id,Controller:$player,Kind:'ATTACK',SourceZone:'Weapons',SourceUniqueID:$weaponUID,Params:['attackTarget'=>$target]);
        $cost=FaBWTRAbilityCost($player,['timing'=>'ACTION','cost'=>$weapons[$id]+FaBARCEffect($player,'ARC_FIRST_ATTACK_COST')+FaBCRUWeaponCost($player,$id),'cardID'=>$id,'sourceUID'=>$weaponUID,'attackTarget'=>$target]);
        $s=FaBGetState();
        $s['pendingPayment']=['player'=>$player,'uid'=>intval($stack->UniqueID),'weaponUID'=>$weaponUID,'cost'=>$cost,'fromZone'=>'Weapons','kind'=>'ATTACK','isWeaponAttack'=>true,'returnWindow'=>$s['window'],'returnCombatStep'=>$s['combatStep']];
        $s['window']='PITCH';FaBSetState($s);SetConsecutivePasses(0);
        return FaBTryCompletePayment();
    }
    $spec=FaBWTRAbilitySpec($id);return $spec!==null&&FaBWTRAnnounceAbility($player,$f,$spec);
}

function FaBWTRStartTurn(int $player):void {
    FaBMPGBegin($player);FaBSEABegin($player);
    foreach(GetEquipment($player)as$o)if(is_object($o)&&empty($o->removed)&&$o->CardID==='fyendals_spring_tunic'&&intval(FaBObjectCounters($o)['ENERGY']??0)<3){
        FaBRunSourceMacro('StartTurn',$player,$o->CardID,['mzID'=>FaBFindUID(intval($o->UniqueID))['mzID']]);
    }
    foreach(GetArena($player)as$o){
        if(!is_object($o)||!empty($o->removed)||HasNoAbilities($o))continue;
        $id=$o->CardID;$base=FaBWTRBase($id);
        if($id==='seismic_surge'){FaBWTRAddEffect($player,'NEXT_GUARDIAN_COST',1);FaBMoveUID(intval($o->UniqueID),'Graveyard',$player);}
        elseif($base==='emerging_power'){FaBWTRAddEffect($player,'NEXT_GUARDIAN',FaBWTRPitchValue($id,[3,2,1]));FaBMoveUID(intval($o->UniqueID),'Graveyard',$player);}
        elseif($base==='blessing_of_deliverance'){
            FaBMoveUID(intval($o->UniqueID),'Graveyard',$player);
            $refs=array_slice(FaBChoiceRefs($player,'Deck'),0,FaBWTRPitchValue($id,[3,2,1]));$gain=0;
            FaBRevealChoices($player,implode('&',$refs));
            foreach($refs as$ref){$card=FaBIdentityFromMZ($ref);if(intval(CardCost($card['object']->CardID))>=3)++$gain;}
            FaBCRUGainLife($player,$gain);
        }
        elseif($base==='show_time'){FaBMoveUID(intval($o->UniqueID),'Graveyard',$player);DoDrawCard($player,1);}
        elseif(in_array($base,['stonewall_confidence','forged_for_war'],true))FaBMoveUID(intval($o->UniqueID),'Graveyard',$player);
    }
}

function FaBWTREndTurn(int $player):void {
    $hits=FaBGetState()['weaponHits']??[];
    foreach(GetWeapons($player)as$o)if(is_object($o)&&empty($o->removed)&&$o->CardID==='dawnblade'&&empty($hits[(string)$o->UniqueID]))FaBSetObjectCounter($o,'POWER',0);
}

function FaBWTRQueueAttackIntimidate(int $p,int $target,int $amount,int $sourceUID): void {
    $source=FaBFindUID($sourceUID);if(!$source)return;
    FaBROSQueue($p,$source['object']->CardID,$sourceUID,['rosEvent'=>'wtrAttackIntimidate','rosTarget'=>$target,'wtrIntimidateAmount'=>max(1,$amount)]);
}
function FaBWTRResolveAttackIntimidate(int $p,object $trigger): void {
    $target=intval($trigger->Params['rosTarget']??0);
    if(!FaBSeatIsLive($target)||!in_array($target,FaBOpponents($p),true))return;
    FaBIntimidate($p,$target,max(1,intval($trigger->Params['wtrIntimidateAmount']??1)),intval($trigger->SourceUniqueID),(string)$trigger->CardID);
}


/** Lessons Learned: choose non-targeted current own-GY reactions with distinct effective names. */
function FaBWTRLessonsRefs(int $player): string {
    $refs=[];
    foreach (FaBChoiceRefs($player,'Graveyard') as $ref) {
        $f=FaBIdentityFromMZ($ref);
        if ($f!==null && intval($f['player'])===$player && $f['zone']==='Graveyard'
            && FaBHasType($f['object'],'Attack Reaction')
            && array_filter(FaBOUTNames($f['object']),fn($name)=>trim((string)$name)!=='')) $refs[]=$ref;
    }
    return implode('&',$refs);
}

/** Validate the complete manual selection before moving any card or shuffling. */
function FaBWTRFinishLessons(int $player,string $choice,array $eligible): bool {
    $refs=in_array($choice,['','-','PASS'],true)?[]:explode('&',$choice);
    if (count($refs)>3) return false;
    $uids=[];$names=[];$eligible=array_map('intval',$eligible);
    foreach ($refs as $ref) {
        $f=FaBIdentityFromMZ($ref);
        if ($f===null || intval($f['player'])!==$player || $f['zone']!=='Graveyard'
            || !FaBHasType($f['object'],'Attack Reaction')) return false;
        $uid=intval($f['object']->UniqueID);
        $currentNames=array_values(array_filter(FaBOUTNames($f['object']),fn($name)=>trim((string)$name)!==''));
        if (!in_array($uid,$eligible,true) || in_array($uid,$uids,true)
            || !$currentNames || array_intersect($names,$currentNames)) return false;
        $uids[]=$uid;$names=array_merge($names,$currentNames);
    }
    foreach ($uids as $uid) FaBMoveUID($uid,'Deck',$player);
    // CR8.5.20b: shuffle the destination even when the player chose no cards.
    FaBShuffleDeck($player);
    return true;
}


/** Map only originally offered own-zone identities to the writer's survivor coordinates. */
function FaBPreparedHandParamForSave(int $seat,string $param,array $eligible): ?string {
    return FaBChoiceParamForSave($seat, $param, $eligible, 'Hand', GetHand($seat));
}

function FaBChoiceParamForSave(int $seat, string $param, array $eligible, string $zone, array $cards): ?string {
    $offered=explode('&',$param);
    if ($offered===[''] || count(array_unique($offered))!==count($offered)) return null;
    $map=[];$removed=[];$next=0;
    $prefix = 'p'.$seat.$zone.'-';
    foreach ($cards as $old=>$card) {
        $ref=$prefix.$old;
        if ($card===null || $card->Removed()) { $removed[$ref]=true;continue; }
        if (intval($card->UniqueID??0)<1) return null;
        $map[$ref]=$prefix.$next++;
    }
    $refs=[];
    foreach ($offered as $ref) {
        if (preg_match('/^'.$prefix.'(0|[1-9][0-9]*)$/D',$ref)!==1) return null;
        if (isset($removed[$ref])) continue;
        if (!isset($map[$ref]) || !in_array($ref,$eligible,true)) return null;
        $refs[]=$map[$ref];
    }
    return $refs?implode('&',$refs):$prefix.'999999';
}

/** These continuations consume the new answer and keep no prior card positions. */
function FaBRemapPendingCardChoiceForSave(array $queue, int $seat): array {
    foreach ($queue as $index => $choice) {
        if ($choice === null || $choice->Removed()) continue;
        $prefix = '';
        if ($choice->Type === 'MZMAYCHOOSE' && $choice->Tooltip === 'Find_Phoenix_Flame') {
            $param = FaBChoiceParamForSave($seat, $choice->Param, FaBChoiceRefs($seat, 'Temp', ['base'=>'phoenix_flame']),
                'Temp', GetTemp($seat));
        } else {
            if ($choice->Type === 'MZMULTICHOOSE' && in_array($choice->Tooltip, ['Reload', 'Heave_a_card'], true)
                && str_starts_with($choice->Param, '0|1|')) {
                $prefix = '0|1|';
            } elseif (!match ($choice->Type) {
                'MZMAYCHOOSE' => FaBArsenalHandChoice($choice) || $choice->Tooltip === 'Seeker_Knapsack_bottom_a_card',
                'MZCHOOSE' => in_array($choice->Tooltip,
                    ['Load_arrow', 'Load_arrow_face_up', 'Choose_a_card_to_put_back', 'Deck_of_Cards_copy_a_card', 'Pitch_for_heave'], true),
                default => false,
            }) break;
            $param = FaBPreparedHandParamForSave($seat, substr($choice->Param, strlen($prefix)), FaBChoiceRefs($seat, 'Hand'));
        }
        if ($param !== null && $prefix . $param !== $choice->Param) {
            $copy = clone $choice;
            $copy->Param = $prefix . $param;
            $queue[$index] = $copy;
        }
        break;
    }
    return $queue;
}

/** Known generated Prepare continuations overwrite chosen and never reuse their old refs afterward. */
function FaBPreparedHandChoicesForSave(array $zone,int $seat): array {
    $profiles=[
        'light_the_way_red'=>['ATTACK','MZMAYCHOOSE','Charge_your_soul','4','targets','CHARGE'],
        'spirit_of_war_red'=>['ATTACK','MZMAYCHOOSE','Charge_your_soul','7','refs','CHARGE'],
        'submerge_red'=>['ATTACK','MZCHOOSE','Put_card_fifth_from_top','1','refs','HAND'],
        'enlightened_strike_red'=>['ATTACK','MZCHOOSE','Put_a_card_on_the_bottom_of_your_deck','3','targets','HAND'],
        'emerging_avalanche_red'=>['ACTION','MZMAYCHOOSE','Reveal_Ice_to_fuse','1','targets','Ice'],
        'force_of_nature_blue'=>['ACTION','MZMAYCHOOSE','Reveal_Earth_to_fuse','1','targets','Earth'],
    ];
    if ($seat<1 || !FaBSeatIsLive($seat)) return $zone;
    $pending=FaBGetState()['pendingPayment']??null;
    if (!is_array($pending) || intval($pending['player']??0)!==$seat || ($pending['fromZone']??'')!=='Hand') return $zone;
    $uid=intval($pending['uid']??0);$source=FaBFindUID($uid);
    if ($uid<1 || $source===null || $source['zone']!=='Stack') return $zone;
    $o=$source['object'];$id=(string)$o->CardID;
    if (!isset($profiles[$id])) return $zone;
    [$kind,$type,$tooltip,$pc,$local,$selector]=$profiles[$id];
    if (($pending['kind']??'')!==$kind || ($o->Kind??'')!==$kind || ($o->SourceZone??'')!=='Hand'
        || intval($o->Controller??0)!==$seat || intval($o->Owner??0)!==$seat
        || intval($o->SourceUniqueID??0)!==$uid) return $zone;
    $live=[];foreach($zone as$i=>$q)if(is_object($q)&&!$q->Removed())$live[]=$i;
    if(count($live)<2)return $zone;
    $index=$live[0];$choice=$zone[$index];$resume=$zone[$live[1]];
    if (($choice->Type??'')!==$type || ($choice->Tooltip??'')!==$tooltip || intval($choice->Block??0)!==1
        || ($resume->Type??'')!=='CUSTOM' || intval($resume->Block??0)!==1) return $zone;
    $parts=explode('|',(string)($resume->Param??''));
    if (count($parts)!==4 || $parts[0]!==$id.':0:PrepareCard-await' || $parts[2]!==$pc || $parts[3]!=='chosen'
        || preg_match('/^'.preg_quote($id.':0:PrepareCard#','/').'[1-9][0-9]*$/D',$parts[1])!==1) return $zone;
    $frame=DecisionQueueController::GetAwaitFrame($parts[1]);$locals=is_array($frame)?($frame['locals']??null):null;
    if (!is_array($locals) || intval($locals['uid']??0)!==$uid || ($locals['mzID']??null)!==$source['mzID']
        || ($locals[$local]??null)!==(string)($choice->Param??'')) return $zone;
    $eligible=$selector==='CHARGE'?explode('&',FaBMONAffordableHand($seat,'',true))
        :($selector==='HAND'?FaBChoiceRefs($seat,'Hand'):explode('&',FaBELESelect($seat,'Hand',$selector)));
    $param=FaBPreparedHandParamForSave($seat,(string)$choice->Param,$eligible);
    if ($param!==null && $param!==(string)$choice->Param) { $copy=clone$choice;$copy->Param=$param;$zone[$index]=$copy; }
    // No live Hand, frame local, callback string, or newly eligible candidate is rewritten.
    return $zone;
}
