<?php

// ═══════════════════════════════════════════════════════════════════
// State Accessor classes — read live globals, never snapshot
// ═══════════════════════════════════════════════════════════════════

class UpgradeAccessor {
    private $obj;
    public function __construct($obj) { $this->obj = $obj; }

    public function __get(string $name) {
        switch ($name) {
            case 'cardID': return is_array($this->obj) ? $this->obj['CardID'] : $this->obj->CardID;
        }
        throw new RuntimeException("UpgradeAccessor: unknown property '$name'");
    }
}

class UnitAccessor {
    private $obj;
    public function __construct($obj) { $this->obj = $obj; }

    public function __get(string $name) {
        switch ($name) {
            case 'cardID': return $this->obj->CardID;
            case 'damage': return intval($this->obj->Damage);
        }
        throw new RuntimeException("UnitAccessor: unknown property '$name'");
    }

    public function isReady(): bool {
        return intval($this->obj->Status) === 1;
    }

    public function currentPower(): int {
        global $playerID;
        $saved = $playerID;
        $playerID = intval($this->obj->PlayerID);
        $v = ObjectCurrentPower($this->obj);
        $playerID = $saved;
        return intval($v);
    }

    public function currentHP(): int {
        global $playerID;
        $saved = $playerID;
        $playerID = intval($this->obj->PlayerID);
        $v = ObjectCurrentHP($this->obj);
        $playerID = $saved;
        return intval($v);
    }

    private function _upgrades(): array {
        return array_values(array_filter(
            (array)($this->obj->Subcards ?? []),
            fn($s) => is_array($s)
                ? (!isset($s['removed']) || !$s['removed'])
                : (!isset($s->removed) || !$s->removed)
        ));
    }

    public function upgradeCount(): int {
        return count($this->_upgrades());
    }

    public function upgrade(int $idx): UpgradeAccessor {
        $upgrades = $this->_upgrades();
        if (!isset($upgrades[$idx])) {
            throw new OutOfBoundsException(
                "No upgrade at index $idx (unit has " . count($upgrades) . " upgrades)"
            );
        }
        return new UpgradeAccessor($upgrades[$idx]);
    }

    // Dispatch to the generated HasKeyword_<Keyword>($obj) boolean (e.g. 'Sentinel', 'Raid').
    public function hasKeyword(string $keyword): bool {
        global $playerID;
        $fn = 'HasKeyword_' . $keyword;
        if (!function_exists($fn)) {
            throw new RuntimeException("UnitAccessor: no keyword function '$fn'");
        }
        $saved = $playerID;
        $playerID = intval($this->obj->PlayerID);
        $v = $fn($this->obj);
        $playerID = $saved;
        return (bool)$v;
    }

    // Dispatch to the generated GetKeyword_<Keyword>_Value($obj) for a VALUE keyword (Raid, Restore,
    // Exploit): the full stacked total — printed + every grant + conditional. 0 when the unit has none
    // (the generated function returns null there).
    public function keywordValue(string $keyword): int {
        global $playerID;
        $fn = 'GetKeyword_' . $keyword . '_Value';
        if (!function_exists($fn)) {
            throw new RuntimeException("UnitAccessor: no value-keyword function '$fn'");
        }
        $saved = $playerID;
        $playerID = intval($this->obj->PlayerID);
        $v = $fn($this->obj);
        $playerID = $saved;
        return intval($v ?? 0);
    }

    // Object-aware trait check (dispatches to TraitContains so granted traits — e.g. the
    // Clone trait a TWI_116 copy gains via its IsClone flag — are honored, not just printed traits).
    public function hasTrait(string $trait): bool {
        global $playerID;
        $saved = $playerID;
        $playerID = intval($this->obj->PlayerID);
        $v = TraitContains($this->obj, $trait);
        $playerID = $saved;
        return (bool)$v;
    }

    // Returns true if this unit is a Leader Unit (deployed leader or host of a
    // leader-pilot that converts its host — see IsLeaderUnit in KeywordEffects.php).
    public function isLeaderUnit(): bool {
        global $playerID;
        $saved = $playerID;
        $playerID = intval($this->obj->PlayerID);
        $v = IsLeaderUnit($this->obj);
        $playerID = $saved;
        return (bool)$v;
    }
}

class LeaderAccessor {
    private $obj;
    public function __construct($obj) { $this->obj = $obj; }

    public function isReady(): bool        { return (bool)$this->obj->Ready; }
    public function isDeployed(): bool     { return (bool)$this->obj->Deployed; }
    public function epicActionUsed(): bool { return (bool)$this->obj->EpicActionUsed; }
}

class ArenaZoneAccessor {
    private array $items;

    public function __construct(array $zone) {
        $this->items = array_values(
            array_filter($zone, fn($o) => !isset($o->removed) || !$o->removed)
        );
    }

    public function count(): int { return count($this->items); }

    public function get(int $index): UnitAccessor {
        if (!isset($this->items[$index])) {
            throw new OutOfBoundsException(
                "No unit at index $index (arena has " . count($this->items) . " units)"
            );
        }
        return new UnitAccessor($this->items[$index]);
    }
}

class ZoneCountAccessor {
    protected array $items;

    public function __construct(array $zone) {
        $this->items = array_values(
            array_filter($zone, fn($o) => !isset($o->removed) || !$o->removed)
        );
    }

    public function count(): int { return count($this->items); }

    public function topCardID(): ?string {
        return isset($this->items[0]) ? $this->items[0]->CardID : null;
    }
}

class ResourceZoneAccessor extends ZoneCountAccessor {
    // Credit tokens (CR §3.13) live in the resource zone but are NOT resources, so they are
    // excluded from resource counts. _isCredit detects them by card type ("Credit Token").
    private static function _isCredit($o): bool {
        return CardType($o->CardID ?? '') === 'Credit Token';
    }
    public function count(): int {
        return count(array_filter($this->items, fn($o) => !self::_isCredit($o)));
    }
    public function readyCount(): int {
        return count(array_filter($this->items,
            fn($o) => !self::_isCredit($o) && intval($o->Status) === 1));
    }
    public function creditCount(): int {
        return count(array_filter($this->items, fn($o) => self::_isCredit($o)));
    }
}

class BaseAccessor {
    private $obj;
    public function __construct($obj) { $this->obj = $obj; }

    public function __get(string $name) {
        switch ($name) {
            case 'damage':        return intval($this->obj->Damage);
            case 'hp':            return intval(CardHp($this->obj->CardID));
            case 'epicActionUsed': return (bool)($this->obj->EpicActionUsed ?? false);
            // Remaining per-game uses of a repeatable base Action (e.g. LOF_022); 0 for non-action bases.
            case 'actionUsesLeft': return _SWUBaseActionUsesLeft($this->obj, $this->obj->CardID ?? '');
            // Attached FORTIFY upgrades. Absent Subcards (every base before Fortify) reads as none.
            // GetUpgradesOnUnit normalizes round-tripped ARRAY subcards to objects, so assertions
            // behave the same before and after a gamestate round-trip.
            case 'upgradeCount':   return count(GetUpgradesOnUnit($this->obj));
            case 'upgrades':       return GetUpgradesOnUnit($this->obj);
        }
        throw new RuntimeException("BaseAccessor: unknown property '$name'");
    }
}

class PlayerStateAccessor {
    private int $player;
    public function __construct(int $player) { $this->player = $player; }

    public function __get(string $name) {
        switch ($name) {
            case 'base': {
                $zone = GetBase($this->player);
                $live = array_values(array_filter($zone, fn($o) => !isset($o->removed) || !$o->removed));
                if (empty($live)) throw new RuntimeException("No base for player $this->player");
                return new BaseAccessor($live[0]);
            }
            case 'leader': {
                $obj = SWUGetLeader($this->player);
                if ($obj === null) throw new RuntimeException("No leader for player $this->player");
                return new LeaderAccessor($obj);
            }
            case 'hand':        return new ZoneCountAccessor(GetHand($this->player));
            case 'deck':        return new ZoneCountAccessor(GetDeck($this->player));
            case 'discard':     return new ZoneCountAccessor(GetDiscard($this->player));
            case 'resources':   return new ResourceZoneAccessor(GetResources($this->player));
            case 'groundArena': return new ArenaZoneAccessor(GetGroundArena($this->player));
            case 'spaceArena':  return new ArenaZoneAccessor(GetSpaceArena($this->player));
            case 'force':       return PlayerHasTheForce($this->player); // The Force (CR §37) player state
        }
        throw new RuntimeException("PlayerStateAccessor: unknown property '$name'");
    }
}

class GameStateAccessor {
    public function player(int $n): PlayerStateAccessor {
        return new PlayerStateAccessor($n);
    }

    public function pendingDecision(int $player): ?object {
        $queue = GetDecisionQueue($player);
        $live  = array_values(array_filter($queue, fn($o) => !isset($o->removed) || !$o->removed));
        return $live[0] ?? null; // DecisionQueue object with ->Type, ->Param, ->Tooltip
    }

    public function isGameOver(): bool {
        global $gWinner;
        return $gWinner !== null;
    }

    public function winner(): ?int {
        global $gWinner;
        return $gWinner;
    }

    public function currentPhase(): string {
        return strval(GetCurrentPhase());
    }

    public function initiativeCounter(): string {
        return strval(GetInitiativeCounter());
    }

    public function gameLog(): string {
        global $gGameLog;
        return $gGameLog ?? '';
    }
}

// ═══════════════════════════════════════════════════════════════════
// GameTestAdapter — action dispatch
// ═══════════════════════════════════════════════════════════════════

class GameTestAdapter {
    public GameStateAccessor $state;

    public function __construct() {
        $this->state = new GameStateAccessor();
    }

    /** Restore all globals from a builder snapshot and reset the accessor. */
    public function loadState(GameStateBuilder $state): void {
        $state->_applyToGlobals();
        // Start each test with a clean undo stack (now player 1's Versions zone, part of the gamestate).
        if (function_exists('UndoStackClear')) UndoStackClear();
        $this->state = new GameStateAccessor();
    }

    /**
     * Play the card at $handIndex from $player's hand.
     * Routes through ActionMap("myHand-{N}") — same path as a real click.
     */
    public function playCardFromHand(int $player, int $handIndex): void {
        global $playerID;
        $saved = $playerID;
        $playerID = $player;
        ob_start();
        ActionMap("myHand-{$handIndex}");
        $this->_drainDQ($player);
        ob_end_clean();
        $playerID = $saved;
    }

    /**
     * Declare an attack with $attackerMzID targeting $targetMzID.
     * Routes through ActionMap("{arena}-{N}") — the same FSM entry as a real click (mirrors
     * playCardFromHand). ActionMap enforces the server's action guards (turn player, MAIN phase,
     * unit ready, no pending decisions), so an out-of-turn or otherwise illegal attack no-ops
     * exactly as it would in a live game — and only THEN injects $targetMzID into the picker.
     *
     * $attackerMzID: relative mzID, e.g. "myGroundArena-0"
     * $targetMzID:   relative mzID, e.g. "theirGroundArena-0" or "theirBase-0"
     */
    public function declareAttack(int $player, string $attackerMzID, string $targetMzID): void {
        global $playerID;
        $saved = $playerID;
        $playerID = $player;
        ob_start();
        // ActionMap returns "ATTACK" only when the attack was actually declared (guards passed).
        // An illegal attack (e.g. not this player's turn) returns "" and is a no-op — leave the
        // gamestate untouched, exactly as the server would.
        if (ActionMap($attackerMzID) === "ATTACK") {
            $this->_drainDQ($player);
            // Inject the chosen defender ONLY into the attack-target picker — the MZCHOOSE BeginSWUAttack
            // queues when there are 2+ valid targets, tagged "Choose_an_attack_target". A single-valid-target
            // attack (e.g. only the base is attackable) runs ExecuteSWUAttack inline with NO picker, so the
            // pending MZCHOOSE here would be an ON-ATTACK ability's own choice (e.g. SOR_116's "+2/+2 to a
            // friendly unit"). Consuming THAT with the attack target silently mis-resolves the ability and
            // swallows the test's explicit AnswerDecision; leave it pending so the next WHEN line answers it.
            $pending = $this->state->pendingDecision($player);
            // An empty $targetMzID (schema '?') leaves the attack-target picker pending for EXPECT to read.
            if ($targetMzID !== '' && $pending !== null && $pending->Type === 'MZCHOOSE'
                && ($pending->Tooltip ?? '') === 'Choose_an_attack_target') {
                // ⚠ VALIDATE, exactly as answerDecision() does. This injection used to hand the target
                // straight to ExecuteStaticMethods, so a section could attack a unit the legality pool had
                // DELIBERATELY EXCLUDED — SEC_012's protection, Sentinel, Hidden, "can't be attacked".
                // At two seats the hole was usually invisible (with one target left the attack resolves
                // INLINE with no picker, so the bogus mzID was simply ignored and the right thing happened
                // anyway); at 3+ seats the extra bases mean a picker DOES appear, and the unvalidated
                // injection went through. Measured on a 4-seat SEC_012 fixture: a protected unit was
                // attacked and killed.
                if (function_exists('SWUValidateDecisionAnswer')
                        && !SWUValidateDecisionAnswer($player, $targetMzID)) {
                    ob_end_clean();
                    $playerID = $saved;
                    throw new RuntimeException(
                        "Attack target '{$targetMzID}' is not a valid attack target for P{$player}: "
                        . 'MZCHOOSE [' . substr((string)($pending->Param ?? ''), 0, 200) . ']');
                }
                $dq = new DecisionQueueController();
                $dq->PopDecision($player);
                $dq->ExecuteStaticMethods($player, $targetMzID);
                $this->_drainDQ($player);
            }
        }
        ob_end_clean();
        $playerID = $saved;
    }

    /** Player passes their action (calls SWUPassAction directly). */
    public function passAction(int $player): void {
        global $playerID;
        $saved = $playerID;
        $playerID = $player;
        ob_start();
        // ⚠ KNOWN GAP (investigated 2026-08-26, deliberately NOT closed): this calls SWUPassAction
        // directly, so it does NOT apply CustomWidgetInput's "myHealth" gate — the real client refuses a
        // pass while any seat has a pending decision ("Cannot pass while decisions are pending.").
        //
        // Adding that check here is NOT correct as-is: production drains STATIC entries (CUSTOM /
        // PASSPARAMETER) between requests via ProcessGoldfishAutomation, so by the time a human can click
        // Pass the queues are clean. This adapter does not model that inter-request drain, so a plain
        // phase advance — `P1>Pass` then `P2>Pass` — still has P1's statics sitting there and a naive
        // AllQueuesEmpty() gate rejects it. Measured: 38 sections across ~15 files break that way, and
        // essentially all of them are legitimate "expires next phase / next round" advances, NOT abuses.
        //
        // Closing this properly means teaching the harness production's inter-request static drain, then
        // gating on what REMAINS. Until then: the harness is more permissive than the game on Pass.
        SWUPassAction($player);
        $this->_drainDQ($player);
        ob_end_clean();
        $playerID = $saved;
    }

    /**
     * Simulate a mid-game undo: checkpoint the current state (SaveVersion) then immediately restore it
     * (LoadVersion) — the exact SaveVersion→LoadVersion round-trip a real undo performs. The board is
     * unchanged, but every zone object is now the one LoadVersion reconstructed. In a live game a disk
     * write + re-ParseGamestate follows every action and re-normalizes these objects, so this corruption
     * is invisible; an in-memory "Play All" replay skips that boundary and carries it into the next action.
     * Regression guard for the LoadVersion invariant that a unit keeps a RELATIVE Location ('GroundArena')
     * and its owner PlayerID — a bad LoadVersion leaves absolute 'p2GroundArena' / PlayerID 0, which later
     * makes SWUGetValidAttackTargets build a null zone and fatal on count(null).
     */
    public function undoCycle(int $player): void {
        global $playerID;
        $saved = $playerID;
        $playerID = $player;
        ob_start();
        SaveVersion($player);
        LoadVersion($player);
        ob_end_clean();
        $playerID = $saved;
    }

    /** TEST-ONLY (WHEN `DevPurgeDiscard:<rawIdx>`): open an action, then run the production purge. */
    public function devPurgeDiscard(int $player, int $discardIndex): void {
        global $playerID; $saved = $playerID; $playerID = $player;
        ob_start(); SaveUndoVersion($player);   // what CustomInput does at the start of every user action: opens it AND snapshots
        SWUPurgeFromDiscard($player, $discardIndex, 'test'); $this->_drainDQ($player); ob_end_clean();
        $playerID = $saved;
    }

    /** Multi-step undo: revert one action (or, kind='phase', jump to the start of the current phase). */
    public function undo(int $player, string $kind = 'step'): void {
        global $playerID; $saved = $playerID; $playerID = $player;
        ob_start(); SWUDoUndo($player, $kind); $this->_drainDQ($player); ob_end_clean();
        $playerID = $saved;
    }
    /** Undo Phase — jump to the beginning of the current phase (post-resource first action). */
    public function undoPhase(int $player): void { $this->undo($player, 'phase'); }
    /** Opponent approves a pending undo request (public-queue consent flow). */
    public function approveUndo(int $player): void {
        global $playerID; $saved = $playerID; $playerID = $player;
        ob_start(); SWUApproveUndo($player); $this->_drainDQ($player); ob_end_clean();
        $playerID = $saved;
    }
    /** Opponent denies a pending undo request. */
    public function denyUndo(int $player): void {
        // ⚠ Pass the seat, like production (EngineActionRunner case 10009). This helper never even set
        // $playerID, so without the argument the denier was whatever seat happened to be current.
        ob_start(); SWUDenyUndo($player); ob_end_clean();
    }

    /** Use a leader's action ability (exhausts the leader, fires its handler). */
    public function useLeaderAbility(int $player, int $leaderIndex = 0, string $abilityId = ''): void {
        $this->_assertUnambiguous($player, "myLeader-$leaderIndex", $abilityId);
        global $playerID;
        $saved = $playerID;
        $playerID = $player;
                // ⚠ OPEN AN ACTION, exactly as production does. Ability actions reach the engine through
        // CustomInput.php in the live game, and CustomInput calls SaveUndoVersion() — which is where
        // the action-close ledger stamps a new action id. This adapter calls SWU*Action() directly, so
        // without this the ability action INHERITS the previous action's id, its close is rejected as a
        // duplicate, and the turn never passes. Measured on Osha: an attack and a leader ability both
        // ran under id=1. Play/attack are unaffected — they route through ActionMap, which stamps.
        if (function_exists('_SWUOpenAction')) _SWUOpenAction();
        ob_start();
        $leaderArr = GetLeader($player);
        $live = array_values(array_filter($leaderArr, fn($o) => !isset($o->removed) || !$o->removed));
        if (isset($live[$leaderIndex])) {
            SWULeaderAction($player, $live[$leaderIndex]->CardID, $leaderIndex, $abilityId);
            $this->_drainDQ($player);
        }
        ob_end_clean();
        $playerID = $saved;
    }

    /** Use the base's Epic Action (calls SWUBaseAction). */
    public function useBaseAbility(int $player, string $abilityId = ''): void {
        $this->_assertUnambiguous($player, 'myBase-0', $abilityId);
        global $playerID;
        $saved = $playerID;
        $playerID = $player;
                // ⚠ OPEN AN ACTION, exactly as production does. Ability actions reach the engine through
        // CustomInput.php in the live game, and CustomInput calls SaveUndoVersion() — which is where
        // the action-close ledger stamps a new action id. This adapter calls SWU*Action() directly, so
        // without this the ability action INHERITS the previous action's id, its close is rejected as a
        // duplicate, and the turn never passes. Measured on Osha: an attack and a leader ability both
        // ran under id=1. Play/attack are unaffected — they route through ActionMap, which stamps.
        if (function_exists('_SWUOpenAction')) _SWUOpenAction();
        ob_start();
        SWUBaseAction($player, $abilityId);
        $this->_drainDQ($player);
        ob_end_clean();
        $playerID = $saved;
    }

    /**
     * Without an ability id, a surface with two or more USABLE Actions is a test error — the section must name the one
     * it means. Zero usable stays a silent no-op (the engine refuses it), as before named abilities.
     */
    private function _assertUnambiguous(int $player, string $surface, string $abilityId): void {
        if ($abilityId !== '' || !function_exists('SWUActionEntriesFor')) return;
        $n = count(array_filter(SWUActionEntriesFor($player, $surface), fn($e) => $e['enabled']));
        if ($n >= 2) throw new RuntimeException("ambiguous: {$surface} has {$n} enabled Actions; name one");
    }

    /** Use a unit's Action ability (calls SWUUnitAction). $mzID like "myGroundArena-0"; $abilityId like "ASH_230.0". */
    public function useUnitAbility(int $player, string $mzID, string $abilityId = ''): void {
        $this->_assertUnambiguous($player, $mzID, $abilityId);
        global $playerID;
        $saved = $playerID;
        $playerID = $player;
                // ⚠ OPEN AN ACTION, exactly as production does. Ability actions reach the engine through
        // CustomInput.php in the live game, and CustomInput calls SaveUndoVersion() — which is where
        // the action-close ledger stamps a new action id. This adapter calls SWU*Action() directly, so
        // without this the ability action INHERITS the previous action's id, its close is rejected as a
        // duplicate, and the turn never passes. Measured on Osha: an attack and a leader ability both
        // ran under id=1. Play/attack are unaffected — they route through ActionMap, which stamps.
        if (function_exists('_SWUOpenAction')) _SWUOpenAction();
        ob_start();
        SWUUnitAction($player, $mzID, $abilityId);
        $this->_drainDQ($player);
        ob_end_clean();
        $playerID = $saved;
    }

    /**
     * Use a unit's "Action [...]" the way the live client does: "<mz>!CustomInput!Activate" through
     * CustomWidgetInput, with its active-player / empty-queue guards and its zone routing. useUnitAbility()
     * above calls SWUUnitAction() directly, so an mzID the input layer never routes (an opponent's
     * any-player Action — TS26_15 C-3P0, LAW_156, SHD_256) passed there while the live click did nothing.
     */
    public function activateUnitAbility(int $player, string $mzID, string $abilityId = ''): void {
        $this->_assertUnambiguous($player, $mzID, $abilityId);
        global $playerID;
        $saved = $playerID;
        $playerID = $player;
        ob_start();
        CustomWidgetInput($player, $mzID, 'Activate' . ($abilityId !== '' ? ":{$abilityId}" : ''));
        $this->_drainDQ($player);
        ob_end_clean();
        $playerID = $saved;
    }

    /**
     * Send exactly what a client widget click sends: mode 10001's "<actionCard>!CustomInput!<action>" → CustomWidgetInput, with
     * its turn gates (and 4P Always Two's partner vote, SWUSim/Custom/AlwaysTwoVote.php). The direct-call steps above
     * (passAction, takeInitiative, useBaseAbility, deployLeader …) skip that layer on purpose; this one is the production path.
     */
    public function widgetInput(int $player, string $actionCard, string $action = ''): void {
        global $playerID;
        $saved = $playerID;
        $playerID = $player;
        ob_start();
        CustomWidgetInput($player, $actionCard, $action);
        $this->_drainDQ($player);
        ob_end_clean();
        $playerID = $saved;
    }

    /** Deploy a leader to the ground arena via Epic Action. */
    public function deployLeader(int $player, int $leaderIndex = 0): void {
        global $playerID;
        $saved = $playerID;
        $playerID = $player;
        ob_start();
        // Same as the ability entry points above: production deploys a leader through
        // CustomInput.php, which calls SaveUndoVersion() and therefore opens an action. This
        // adapter calls SWUDeployLeader() directly, so without this the deploy inherits the
        // previous action's id, its close is rejected as a duplicate and the turn never passes —
        // which made the NEXT scripted action run out of turn and silently do nothing.
        if (function_exists('_SWUOpenAction')) _SWUOpenAction();
        SWUDeployLeader($player, 'Unit', '', $leaderIndex);
        $this->_drainDQ($player);
        ob_end_clean();
        $playerID = $saved;
    }

    /** Player claims initiative (calls SWUTakeInitiative directly). */
    public function takeInitiative(int $player): void {
        global $playerID;
        $saved = $playerID;
        $playerID = $player;
        ob_start();
        // Mirrors CustomInput.php, which calls SaveUndoVersion() (and therefore opens an action)
        // before this. Audit of deferral #6, 2026-08-29: of the 9 engine entry points this adapter
        // shares with production, 7 are stamped in production. Without the same stamp here the
        // action inherits the previous one's id and its close is refused as a duplicate.
        if (function_exists('_SWUOpenAction')) _SWUOpenAction();
        SWUTakeInitiative($player);
        $this->_drainDQ($player);
        ob_end_clean();
        $playerID = $saved;
    }

    /** Twin Suns: player takes a counter ('blast' or 'plan') via SWUTakeCounter. */
    public function takeCounter(int $player, string $which): void {
        global $playerID;
        $saved = $playerID;
        $playerID = $player;
        ob_start();
        // Mirrors CustomInput.php, which calls SaveUndoVersion() (and therefore opens an action)
        // before this. Audit of deferral #6, 2026-08-29: of the 9 engine entry points this adapter
        // shares with production, 7 are stamped in production. Without the same stamp here the
        // action inherits the previous one's id and its close is refused as a duplicate.
        if (function_exists('_SWUOpenAction')) _SWUOpenAction();
        SWUTakeCounter($player, $which);
        $this->_drainDQ($player);
        ob_end_clean();
        $playerID = $saved;
    }

    /** Twin Suns Phase 5 (test-only driver): directly eliminate a seat. $killer=null → no heal. */
    public function eliminateSeat(int $seat, ?int $killer = null): void {
        global $playerID;
        $saved = $playerID;
        $playerID = $seat;
        ob_start();
        SWUEliminateSeat($seat, $killer);
        $this->_drainDQ($seat);
        ob_end_clean();
        $playerID = $saved;
    }

    /** Twin Suns Phase 5 (test-only driver): declare an explicit winner set. */
    public function declareWinners(array $seats): void {
        ob_start();
        SWUDeclareTwinSunsWinners($seats);
        ob_end_clean();
    }

    /** Twin Suns Phase 5 (test-only driver): run the deferred end-of-phase scoring pass. */
    public function scorePhaseEnd(): void {
        ob_start();
        _SWUScoreTwinSunsEndOfPhase();
        ob_end_clean();
    }

    /** Twin Suns Phase 5 (test-only driver): run RegroupPhaseStart (fires Final Showdown + scoring). */
    public function runRegroupStart(): void {
        ob_start();
        RegroupPhaseStart();
        ob_end_clean();
    }

    /** Play a card from $player's discard pile by index. */
    public function playFromDiscard(int $player, int $idx, string $abilityId = ''): void {
        $this->_assertUnambiguous($player, "myDiscard-{$idx}", $abilityId);
        CustomWidgetInput($player, "PlayFromDiscard-{$idx}", $abilityId !== '' ? "Play:{$abilityId}" : '');
        AutoAdvanceAndExecute();
    }

    /**
     * Play a card from an opponent's discard pile by index.
     * $ownerSeat (Twin Suns) names WHICH opponent's pile; null keeps the 2-player wire form byte-identical.
     * Without it a four-seat "the permission is on seat 3's pile" assertion could not be WRITTEN at all —
     * the third harness two-seat limit found by this sweep, after P#DISCARDUNIT and WithP3/P4Base.
     */
    public function playFromOpponentDiscard(int $player, int $idx, ?int $ownerSeat = null): void {
        $tok = ($ownerSeat !== null && $ownerSeat > 0)
             ? "PlayFromOpponentDiscard-{$ownerSeat}-{$idx}"
             : "PlayFromOpponentDiscard-{$idx}";
        CustomWidgetInput($player, $tok);
        AutoAdvanceAndExecute();
    }

    /** Play a card from $player's resource zone using Smuggle. $resourceIdx is 0-based. */
    public function smuggleResource(int $player, int $resourceIdx): void {
        global $playerID;
        $saved = $playerID;
        $playerID = $player;
        ob_start();
        // Mirrors CustomInput.php, which calls SaveUndoVersion() (and therefore opens an action)
        // before this. Audit of deferral #6, 2026-08-29: of the 9 engine entry points this adapter
        // shares with production, 7 are stamped in production. Without the same stamp here the
        // action inherits the previous one's id and its close is refused as a duplicate.
        if (function_exists('_SWUOpenAction')) _SWUOpenAction();
        SWUSmuggleResource($player, $resourceIdx);
        $this->_drainDQ($player);
        ob_end_clean();
        $playerID = $saved;
    }

    /** Resource the card at $handIndex from $player's hand. */
    public function resourceCard(int $player, int $handIndex): void {
        global $playerID;
        $saved = $playerID;
        $playerID = $player;
        ob_start();
        DoResourceCard($player, "myHand-{$handIndex}");
        $this->_drainDQ($player);
        ob_end_clean();
        $playerID = $saved;
    }

    /** Return the raw discard array for $player (including removed entries). */
    public function getDiscard(int $player): array {
        return GetDiscard($player);
    }

    public function getHand(int $player): array {
        return GetHand($player);
    }

    /** Return pilotPlayableHand indices for $player (no $active guard). */
    public function getPilotPlayableHand(int $player): array {
        return SWUComputePilotPlayableHand($player);
    }

    /**
     * Answer a pending interactive DQ decision.
     * Pops the front decision (MZCHOOSE, YESNO, etc.) and re-runs
     * ExecuteStaticMethods with $value as lastDecision — identical to mode=100.
     *
     * $value: mzID string for MZCHOOSE, 'YES'/'NO' for YESNO, number for NUMBERCHOOSE
     */
    public function answerDecision(int $player, string $value): void {
        // Mirror production's answer validation (EngineActionRunner mode=100): an answer outside the
        // pending choice's candidate pool is rejected there, so a test using one must fail LOUDLY here
        // rather than silently acting on an out-of-pool target (the hole that let a section "defeat"
        // a unit the offer never contained).
        if (function_exists('SWUValidateDecisionAnswer') && !SWUValidateDecisionAnswer($player, $value)) {
            $headDesc = '(empty queue)';
            foreach (GetDecisionQueue($player) as $d) {
                if (empty($d->removed)) {
                    $headDesc = ($d->Type ?? '?') . ' [' . substr((string)($d->Param ?? ''), 0, 160) . ']'
                              . ' tooltip=' . (string)($d->Tooltip ?? '');
                    break;
                }
            }
            throw new RuntimeException(
                "AnswerDecision '{$value}' is not a candidate of P{$player}'s pending decision: {$headDesc}");
        }
        ob_start();
        // Mirror Core/EngineActionRunner exactly: the per-game answer hook runs BEFORE the pop, while the
        // answered decision is still the head (SWUSim logs named cards / option picks from it).
        if (function_exists('GameOnDecisionAnswered')) GameOnDecisionAnswered(intval($player), (string)$value);
        $dq = new DecisionQueueController();
        $dq->PopDecision($player);
        $dq->ExecuteStaticMethods($player, $value);
        $this->_mirrorProductionPostAction();
        ob_end_clean();
    }

    /**
     * Production runs ProcessGoldfishAutomation() after EVERY successful gamestate-writing engine action
     * — including answering a decision (Core/EngineActionRunner.php). Anything that function does after
     * the static drain must therefore also happen here, or the harness observes a state production never
     * reaches. Currently that is the deferred defeat-replacement flush: a "would be defeated → you may
     * instead …" replacement parked by a defeat that resolved inside a trigger/answer (rather than inside
     * the acting player's own SWUAfterAction) is only offered by this post-action flush. Without it the
     * unit is stranded in play, and a test would report that stranded state as correct.
     */
    private function _mirrorProductionPostAction(): void {
        SWUFlushDeferredReplacements();
        // Production's per-action hook (ProcessGoldfishAutomation) ends with this: a Twin Suns seat eliminated during
        // its own action hands the turn on (core/TwinSuns_EliminatedOnOwnAction_TurnMovesOn.md). No-op otherwise.
        if (function_exists('_SWUMoveTurnOffEliminatedSeat')) _SWUMoveTurnOffEliminatedSeat();
    }

    private function _drainDQ(int $player): void {
        $dq = new DecisionQueueController();
        $dq->ExecuteStaticMethods($player, '-');
        $this->_mirrorProductionPostAction();
    }

    /**
     * Simulate an HTTP request boundary mid-decision. In production every interactive decision ends the
     * request; the next answer arrives in a genuinely fresh PHP process that (1) re-ParseGamestates the
     * serialized state (zones, decision queue, EffectStack, $gDecisionQueueVariables / SWUVars) from disk
     * and (2) starts every NON-serialized in-memory continuation global from scratch. A step-driven test
     * runs ONE process, so both effects are absent — masking two bug classes:
     *   • cross-decision state parked in a transient global instead of the serialized gamestate; and
     *   • state that survives serialization but is RECONSTRUCTED in a different order/shape on re-parse
     *     (e.g. combat/trigger orchestration whose after-action coordination is queue-ordering sensitive).
     *
     * Reproduce both: WriteGamestate → reset transient continuation globals → ParseGamestate — the exact
     * round-trip production performs at each boundary. A test that inserts this between an action and the
     * answer to its interactive decision exercises the real fresh-process boundary.
     */
    public function simulateRequestBoundary(): void {
        global $gameName, $gShootFirstPending, $gDeferredReplacements,
               $gSec035DefeatSnapshot, $gAsh195DefeatSnapshot, $gCombatDefeatByMz, $gPlayGrantedExploit,
               $gScryState, $gPendingEntryEffects, $gExploitDeferTriggers, $gExploitDeferredBag,
               $gLastPlayResourcesPaid, $gWDPowerSnapshot, $gLastIndirectUnitUIDs, $gLastIndirectBaseDmg,
               $gSec035AttackPower, $gLastExploitedPowers, $gCloneCopyCardID, $gGrantedBountySnapshot,
               $gPlayGrantTurnEffect, $gPlayGrantExp, $gPlayGrantShield, $gPlayGrantPrevent2,
               $gEntryPlayGrantTE, $gForceEnterReady, $gInCombatDamage;
        // Round-trip through a scratch dir under the system temp — never the repo working tree.
        // ⚠ The dir is scoped BY UID. The CLI runner runs as root (uid 0) while the zzRegressionSWUSim.php
        // endpoint runs as Apache's user (uid 33): whichever ran first owned a shared dir, and the other
        // then could not write to it. WriteGamestate's failure is invisible here (the ob_start/ob_end_clean
        // below swallows the warning), so ParseGamestate simply re-read stale state and EVERY
        // SimulateRequestBoundary test failed with "nothing happened" — 16 phantom product bugs that
        // reproduced only over HTTP. Per-uid paths mean the two runners can never collide.
        // ⚠ Scope by the PROCESS uid, not getmyuid() — getmyuid() is the uid of the currently executing
        // SCRIPT's OWNER, which is a property of the file on disk, not of who is running it. The two
        // runners therefore did NOT reliably get distinct paths: a root CLI run whose entry script was
        // owned by 33 created /tmp/swusim_request_boundary_33 as root:0755, and the Apache endpoint
        // (really uid 33) could then never write into its own directory — every boundary section failed
        // there while the CLI runner stayed green. posix_geteuid() is who we actually are.
        // ⚠ ALSO SCOPE BY PROCESS. uid alone is not enough: the CLI runner hardcodes
        // $gameName = 'test_runner', so EVERY concurrent runner under the same uid shared
        // .../swusim_request_boundary_<uid>/Games/test_runner and raced over one Gamestate.txt.
        // With parallel agents that means one agent's WriteGamestate is read back by another's
        // ParseGamestate — observed twice in one wave: a boundary section failed with a card
        // (SEC_081) that was never in its fixture, and another saw a buff silently not apply.
        // Both passed in isolation. A phantom product bug produced purely by test infrastructure,
        // which is the most expensive kind. The write and the read both happen inside THIS call,
        // so per-process scoping is safe and makes concurrent runs independent.
        $uid  = function_exists('posix_geteuid') ? posix_geteuid() : getmyuid();
        $pid  = function_exists('getmypid') ? intval(getmypid()) : 0;
        $base = rtrim(sys_get_temp_dir(), '/') . '/swusim_request_boundary_' . $uid . '_' . $pid . '/';
        $dir  = $base . "Games/{$gameName}";
        if (!is_dir($dir)) { @mkdir($dir, 0777, true); @chmod($dir, 0777); }
        // ⚠ SWEEP OUR OWN DROPPINGS. The path is scoped per PID, and an Apache worker's PID is gone the
        // moment it retires — so every worker that ever ran a boundary section used to leave a directory
        // behind forever. Measured 2026-09-03: 2158 of them, 2146 belonging to dead PIDs, ~35MB and
        // growing every run. That is the documented ENOSPC hazard building up quietly.
        // Cheap and self-limiting: once per call, drop sibling dirs whose PID no longer exists. Only
        // /proc-visible PIDs are treated as live, so this is a no-op on a host without /proc rather than
        // a mass delete. Never touches the directory we are about to write.
        static $sweptOnce = false;
        if (!$sweptOnce) {
            $sweptOnce = true;
            foreach (glob(rtrim(sys_get_temp_dir(), '/') . '/swusim_request_boundary_*') ?: [] as $old) {
                if ($old === rtrim($base, '/') || !is_dir($old)) continue;
                $oldPid = (int)substr($old, strrpos($old, '_') + 1);
                if ($oldPid <= 0 || is_dir("/proc/{$oldPid}")) continue;   // live (or unknowable) → keep
                @exec('rm -rf ' . escapeshellarg($old));
            }
        }
        if (!is_dir($dir) || !is_writable($dir)) {
            // Fail LOUDLY rather than silently degrading into a fake state-loss bug.
            throw new RuntimeException("SimulateRequestBoundary: scratch dir '$dir' is not writable "
                . "(uid " . getmyuid() . ", sapi " . php_sapi_name() . ") — the boundary cannot be simulated.");
        }
        ob_start();
        WriteGamestate($base);                // 1) serialize (production writes on every pending-decision response)
        // 2) fresh process: EVERY non-serialized in-memory continuation global starts empty. This list must
        //    mirror the transient-global block in GameLogic.php (search `$gDeferredReplacements = $gDeferred`).
        //    Anything omitted here silently survives the boundary and hides a whole bug class — that is
        //    exactly how the JTL_094 pilot-replacement disappearance went unnoticed: only $gShootFirstPending
        //    was reset, so the pilot-replacement snapshot leaked across the boundary and every guard passed.
        // ── Added 2026-08-15 after an ORACLE AUDIT of the reset list (transient $gXxx globals that are
        //    neither reset here nor serialized in GamestateParser.php). Production loses ALL of these on
        //    every request; anything omitted here silently survives the boundary and hides a bug class.
        //    The three marked CROSSES are the JTL_094 shape — written, then read AFTER an interactive
        //    decision — so a boundary section written before this was hardened would pass VACUOUSLY.
        $GLOBALS['gSmuggleDeferred']        = null;   // CROSSES: written in SWUSmuggleResource, read by the deferHandler
        $GLOBALS['gShd001Pending']          = [];     // CROSSES: written in the defeat collector, read in a DQ handler
        $GLOBALS['gSWUWillrowPinnedCount']  = [];     // CROSSES: pinned count read across per-upgrade decisions
        $GLOBALS['gShd161DefeatOwner']      = [];     // defeat-time snapshot consumed at bounty-offer time
        $GLOBALS['gLastPlayedMzID']         = '';     // synchronous result channel; reset for faithfulness
        $GLOBALS['gPlayingEventCardID']     = '';
        $GLOBALS['gShd010Recollecting']     = false;
        $GLOBALS['gSimulDefeatWindow']      = false;
        // Its PAIR. The read in _SWUSimulObserverCount is gated on the window above, so leaving this set
        // is harmless TODAY — but production loses both at every boundary, and a reset window paired with
        // a stale snapshot is exactly the half-cleared shape the JTL_094 leak had. Reset for faithfulness.
        unset($GLOBALS['gSimulDefeatUnits']);
        $GLOBALS['gTwi040IgnoreAspect']     = false;
        // HMW_108's active-trait memo is a function static, so it survives an in-process re-parse the way
        // a real fresh process would not. Drop it here or a boundary section reads a pre-boundary answer.
        if (function_exists('_SWUHmw108ActiveFlags')) _SWUHmw108ActiveFlags(true);
        unset($GLOBALS['gSimulDefeatSidious']);
        unset($GLOBALS['gHmw011DeployedThisAction']);   // request-scoped by design (see the HMW_011 card file)
        $gShootFirstPending    = null;
        $gDeferredReplacements = [];
        $gSec035DefeatSnapshot = [];
        $gAsh195DefeatSnapshot = [];
        $gCombatDefeatByMz     = [];
        $gPlayGrantedExploit   = 0;
        // Hardened 2026-08-14: the list above covered 6 of the ~20 transient continuation globals, so a
        // guard could sit on a card whose state crosses the boundary in one of the OTHERS and still pass —
        // vacuously. Everything below is in-memory only (absent from GamestateParser.php, which serializes
        // just $gPendingTriggers/$gTriggerDepth and resets both on parse), so production starts each one
        // empty at every boundary. Keep this in sync with the transient-global block in GameLogic.php.
        $gScryState             = null;   // peeked cards live HERE, spliced OUT of the deck — see DoScry
        $gPendingEntryEffects   = [];
        $gExploitDeferTriggers  = false;
        $gExploitDeferredBag    = [];
        $gLastPlayResourcesPaid = 0;
        $gWDPowerSnapshot       = [];
        $gLastIndirectUnitUIDs  = [];
        $gLastIndirectBaseDmg   = 0;
        $gSec035AttackPower     = [];
        $gLastExploitedPowers   = [];
        $gCloneCopyCardID       = null;
        $gGrantedBountySnapshot = [];
        $gPlayGrantTurnEffect   = null;
        $gPlayGrantExp          = null;
        $gPlayGrantShield       = null;
        $gPlayGrantPrevent2     = null;
        $gEntryPlayGrantTE      = '';
        $gForceEnterReady       = false;
        $gInCombatDamage        = false;
        ParseGamestate($base);                // 3) re-parse — repopulates ONLY the serialized state
        ob_end_clean();
    }

    /**
     * Public drain — run pending STATIC decisions (RESOLVE_TRIGGER / CUSTOM / SYSTEM) on $player's
     * queue without popping or answering anything, stopping at the first interactive decision.
     *
     * Needed for cross-player reactions: the harness only drains the ACTING player's queue after
     * each action, but a trigger belonging to the NON-acting player (e.g. a unit's When Defeated
     * whose controller is the opponent that just got its unit killed) is left as a static
     * RESOLVE_TRIGGER at the front of that player's queue. In production EngineActionRunner drains
     * both queues (ProcessGoldfishAutomation) after every action; a step-driven test mirrors that
     * one player at a time via the `Drain` WHEN verb, then answers the interactive follow-up.
     */
    public function drainQueue(int $player): void {
        // Drain seat N's queue IN SEAT N's FRAME, as production does (ProcessGoldfishAutomation, fixed
        // 2026-09-14). Without this `- P2>Drain` resolved "my/their" relative to seat 1, so a P2 choice over
        // enemy units counted 0 targets and was silently skipped — a card read as never firing (found while
        // investigating HMW_160 Noxious Refinery, 2026-10-09).
        global $playerID;
        $saved = $playerID;
        $playerID = $player;
        ob_start();
        try { $this->_drainDQ($player); } finally { ob_end_clean(); $playerID = $saved; }
    }
}
