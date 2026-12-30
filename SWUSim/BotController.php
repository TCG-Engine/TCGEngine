<?php
// SWUSim's implementation of the shared Core/BotController.php contract, mirroring
// GrandArchiveSim/BotController.php. Once the four functions below exist, the existing
// client-side bot-step polling (mode 10017 in Core/EngineActionRunner.php, the JS loop in
// Core/jsInclude.js) drives SWUSim with NO client changes.

require_once __DIR__ . '/BotLegalActions.php';
require_once __DIR__ . '/BotHeuristic.php';

// A gamestate hash for no-op detection, EXCLUDING bookkeeping that mutates on EVERY write
// regardless of whether the attempted action had any real effect. A raw text hash is useless
// here: each of the blocks below independently defeats it and strands the bot in an infinite
// loop re-choosing the same rejected action.
//
//   updateNumber          — incremented unconditionally by Core/EngineActionRunner.php whenever
//                           $result['writeGamestate'] is true, which is the default.
//   FlashMessage          — a rejected action still calls SetFlashMessage() with a reason.
//   Versions              — SWUSim's UNDO STACK (Schemas/SWUSim/GameSchema.txt:15). It snapshots
//                           every zone on every write and is by far the largest block; a real
//                           mid-game gamestate is ~742KB of which ~722KB is this.
//   MatchReplayCommands   — every ATTEMPTED action is appended for replay fidelity, on purpose.
//   MatchReplayInitialState — added after the Task 8 self-play harness caught it: on the FIRST
//                           action of a game, Core/MatchReplay.php's MatchReplayBeginPotentialAction()
//                           lazily snapshots the whole starting gamestate into this field
//                           (`if (MatchReplayIsEmptyStoredValue($previousInitial))`), and that runs
//                           before the action is validated — so a rejected first action fills a
//                           previously-empty block and moves the hash. GrandArchiveSim's equivalent
//                           avoids this by dropping every line beginning with 'MR1:', which covers
//                           both replay fields; excluding the block by name is the same fix and
//                           keeps this list the single description of what is masked.
//   GameLog               — a rejected action can still append an entry.
// Keys INSIDE the DecisionQueueVariables block that move on an action that changed nothing. Found by
// the Task 8 self-play harness, not guessed:
//
//   SWU_ACTION_ID — the action-close ledger's open counter. _SWUOpenAction()
//                   (Custom/GameLogic.php:19569) increments it from SaveUndoVersion(), and
//                   Custom/CustomInput.php calls SaveUndoVersion() BEFORE the verb it is about to
//                   attempt ("myLeader" :171, "myBase" :186, "myResources" :197) — so a refused
//                   leader deploy, base Epic Action or Smuggle still bumps it. That single counter
//                   was enough to make every rejected action look like a real state change:
//                   ProcessBotControllerStep()'s $noOp stayed false, its exclude-and-retry loop
//                   never excluded the rejected candidate, and 'first-legal' re-chose the same
//                   illegal DeployLeader 2,996 times in a row (harness run 3 of Task 8).
//
//   SWU_ACTION_CLOSED — the same ledger's closed counter (2026-12-30). A free Action with nothing to do (deployed
//                   Maz Kanata HMW_002, Osha HMW_017) closes itself, and with the opponent out of the round the
//                   turn comes straight back: only this key had moved, so the bot repeated the ability forever.
//                   DevTools/tdd-regression/test_swusim_noop_hash_action_closed.php.
function SWUBotVolatileDecisionVariables() {
    return ['SWU_ACTION_ID', 'SWU_ACTION_CLOSED'];
}

// UniqueIDCounter (2026-12-22): a play allocates a fresh id BEFORE the engine can refuse it ("Not enough ready resources"), so a rejected play moved the counter by one on every
// attempt; unmasked, the hash moved each step and the bot re-chose the rejected play 2,980 times (500k-game run; DevTools/tdd-regression/test_swusim_noop_hash_uniqueid.php).
// It is an allocation counter, not game state: anything that really changes the game also changes a zone or a variable the hash still reads.
function SWUBotExcludedHashBlocks() {
    return ['FlashMessage', 'Versions', 'MatchReplayCommands', 'MatchReplayInitialState', 'GameLog', 'UniqueIDCounter'];
}

function SWUBotComparableGamestateHash($gameName) {
    if (!function_exists('RegressionCurrentGamestateText') || !function_exists('RegressionNormalizeNewlines')
        || !function_exists('RegressionGamestateSchemaLayout') || !function_exists('RegressionConsumeGamestateLayout')) {
        return null;
    }
    $text = RegressionCurrentGamestateText('SWUSim', $gameName);
    if (!is_string($text)) return null;
    // Memoised on (text, live phase) — the only two inputs (the self-check below reads GetCurrentPhase()). Each bot step hashes
    // before AND after its action, and the next step's "before" is the same text as this step's "after": 0.8 ms per hash, 57% of a
    // self-play engine step (2026-10-13 timing).
    static $memoKey = null, $memoHash = null;
    $key = $text . "\0" . (function_exists('GetCurrentPhase') ? strval(GetCurrentPhase()) : '');
    if ($memoKey !== null && $key === $memoKey) return $memoHash;
    $memoKey = $key;
    $memoHash = _SWUBotComparableGamestateHashOf($text);
    return $memoHash;
}

function _SWUBotComparableGamestateHashOf(string $text) {
    $lines = explode("\n", RegressionNormalizeNewlines($text));
    // Every generated gamestate begins with currentPlayer then updateNumber.
    if (count($lines) > 1) unset($lines[1]);

    $layout = RegressionGamestateSchemaLayout('SWUSim');
    $blocks = [];
    // ⚠ SWUSim serializes FOUR copies of every per-player zone (p1..p4 — Twin Suns), even in a
    // two-player game. RegressionConsumeGamestateLayout()'s default is two, which is right for
    // GrandArchiveSim/AzukiSim and silently wrong here: with two copies the cursor stops partway
    // through p3Deck and EVERY block name from that point on is attached to the wrong lines. The
    // exclusion loop below then deleted lines that had nothing to do with FlashMessage / Versions /
    // MatchReplayCommands / GameLog, leaving the real MatchReplayCommands line — which grows by one
    // entry on EVERY attempted action, rejected ones included — inside the hash. That made the hash
    // move on every write, so ProcessBotControllerStep()'s $noOp was permanently false, its
    // exclude-and-retry loop never excluded anything, and a repeatedly-rejected candidate was
    // re-chosen forever (observed: 2,994 consecutive DeployLeader attempts in one self-play run).
    // RegressionGamestateSeatCount() mirrors zzGameCodeGenerator.php:43, which is the authority.
    $seatCopies = function_exists('RegressionGamestateSeatCount') ? RegressionGamestateSeatCount('SWUSim') : 4;
    $consumed = RegressionConsumeGamestateLayout($layout, $lines, $blocks, $seatCopies);

    // Self-check, because the failure above is silent by construction. CurrentPhase is a global,
    // single-value block that sits AFTER every per-player zone, so its content is only correct when
    // the per-player copy count was correct — comparing it against the live parsed value is a direct
    // test that the block map lines up with this gamestate. Returning null rather than a
    // wrong-but-plausible hash keeps a future misalignment loud (the caller treats null as "no
    // no-op information", never as "nothing changed").
    if ($consumed > count($lines) + 1) return null;
    if (function_exists('GetCurrentPhase')) {
        $phaseLine = null;
        foreach ($blocks as $block) {
            if ($block['name'] !== 'CurrentPhase' || $block['length'] !== 1) continue;
            $phaseLine = $lines[$block['start']] ?? null;
            break;
        }
        if ($phaseLine !== null && trim(strval($phaseLine)) !== trim(strval(GetCurrentPhase()))) {
            error_log('SWUBot: comparable-hash block layout is misaligned for SWUSim (CurrentPhase block '
                . "read '" . strval($phaseLine) . "' but the game is in '" . strval(GetCurrentPhase())
                . "') — no-op detection is disabled for this poll.");
            return null;
        }
    }

    $excluded = SWUBotExcludedHashBlocks();
    foreach ($blocks as $block) {
        if (!in_array($block['name'], $excluded, true)) continue;
        for ($i = $block['start']; $i < $block['start'] + $block['length']; $i++) unset($lines[$i]);
    }

    // DecisionQueueVariables cannot be excluded wholesale — it carries real game state
    // (GAMEOVER_WINNER, PASS, the combat/attacker vars). Only the per-key bookkeeping inside it is
    // masked. See SWUBotVolatileDecisionVariables() for why each key is here.
    foreach ($blocks as $block) {
        if ($block['name'] !== 'DecisionQueueVariables' || $block['length'] !== 1) continue;
        if (!array_key_exists($block['start'], $lines)) continue;
        $decoded = json_decode(strval($lines[$block['start']]), true);
        if (!is_array($decoded)) continue;
        foreach (SWUBotVolatileDecisionVariables() as $key) unset($decoded[$key]);
        ksort($decoded);
        $lines[$block['start']] = empty($decoded)
            ? '-'
            : json_encode($decoded, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }

    // The per-game TELEMETRY line. The generator appends it as the LAST line of the gamestate, after every schema block
    // (zzGameCodeGenerator.php: `$gTelemetry`), so no block name above can mask it. It is a statistics accumulator — never game state —
    // and the bot's own LOOKAHEAD bumps it on every step (it simulates plays; SWUTelemetryBumpCard/Turn are not rolled back). Left in the hash,
    // every step looked like a state change, so an action the engine rejects was never excluded and the bot re-chose it until the step cap
    // (IC27 baseline v2, 2026-12-11: Lando Blue Naboo vs Ahsoka Nabat Village, tb003 — ~400 identical decisions, a 10 MB gamestate).
    // Found as the LAST non-empty line (the layout ends at MatchReplayCommands; RandomCounter and then telemetry are hard-coded after it, so no
    // block index points at it). DevTools/tdd-regression/test_swusim_noop_hash_telemetry.php fails if the generator ever moves it.
    $tail = array_key_last(array_filter($lines, fn($l) => $l !== ''));
    if ($tail !== null && ($lines[$tail] === '-' || strncmp(strval($lines[$tail]), '{"cards":', 9) === 0)) $lines[$tail] = 'TELEMETRY';

    return hash('sha256', implode("\n", $lines));
}

// Arenabot, or a room game with bot seats (SWUBotSeatsActive, Custom/GameLogic.php).
function GameBotControllerMode() {
    return SWUBotSeatsActive() ? 'bot' : '';
}

// How long the client waits after a render before stepping a bot (Core/BotController.php). Room bots (Twin Suns
// "Fill Seat with Bot") get a long pause so three bots don't resolve in one blink after the human acts; 1v1
// Arenabot a short one. Owner request 2026-10-09; lowered from 1800/250 on 2026-10-28.
function GameBotControllerStepDelayMs() {
    if (SWUGameMode() === 'botpractice') return 150;
    if (SWUHasBotSeats()) return 1500;
    return 0;
}

function GetBotControllerPlayers() {
    if (!SWUBotSeatsActive()) return [];
    return GetSWUBotPlayers();
}

// Which seat needs a bot move, or 0. A pending DecisionQueue response always takes priority;
// otherwise, if the free-play turn player is bot-controlled, that seat is pending.
function BotControllerPendingPlayerForClient() {
    if (!SWUBotSeatsActive()) return 0;
    // The game is over: the bot owes nothing, so the client stops polling and a stray poll does nothing. Without
    // this the winning action's close passed the turn to the bot seat and the bot played on after the win (owner
    // report 2026-09-14, game 183227). SWUSim/DevTools/tests/bot_practice_game_over_test.php.
    if (function_exists('SWUGetGameWinner') && SWUGetGameWinner() !== 0) return 0;
    $botPlayers = GetSWUBotPlayers();
    if (empty($botPlayers)) return 0;

    $decisionSeat = SWUBotPendingDecisionSeat();
    if ($decisionSeat !== 0) {
        return in_array($decisionSeat, $botPlayers, true) ? $decisionSeat : 0;
    }

    // Mirrors GrandArchiveSim/BotController.php's own guard: off-MAIN with no pending decision,
    // SWUBotFreePlayActions() itself returns playerID => 0 (BotLegalActions.php's turn/phase
    // gate), which would otherwise make ProcessBotControllerStep()'s $legal['playerID'] mismatch
    // check fire on every poll while the game sits in a non-MAIN phase.
    if (function_exists('GetCurrentPhase') && GetCurrentPhase() !== 'MAIN') return 0;
    $turnPlayer = function_exists('GetTurnPlayer') ? intval(GetTurnPlayer()) : 0;
    return in_array($turnPlayer, $botPlayers, true) ? $turnPlayer : 0;
}

// A lookahead rule (BotRules.php 'control-wipe', 'break-lethal', the value chooser) stores the rest of its line as
// $GLOBALS['SWUBotPlan'][$seat]: the answers to the prompts its chosen play raises. Self-play runs a whole game in one
// process, but a live game runs every bot step in its own request, so a plan held only in memory was gone by the next
// step and the fallback answered the prompt instead — bug report P-9 (game 1461): 'control-wipe' played Pre Vizsla for
// its plan (defeat my Death Trooper + Door Technician) and the next request defeated nothing. The plan is kept beside
// the game with the board it was made for, and is only taken back while that board is unchanged (no other seat acted,
// no undo). It is a sidecar file, not a gamestate variable: those are RNG material.
function _SWUBotPlanPath(string $gameName, int $seat): ?string {
    $game = preg_replace('/[^A-Za-z0-9_-]/', '', $gameName);
    $dir = './SWUSim/Games/' . $game;
    return ($game === '' || !is_dir($dir)) ? null : $dir . '/BotPlan_' . $seat . '.json';
}

function SWUBotPlanRestore(string $gameName, int $seat): void {
    if (!empty($GLOBALS['SWUBotPlan'][$seat])) return;   // same process (self-play): memory already holds it
    $path = _SWUBotPlanPath($gameName, $seat);
    if ($path === null || !is_file($path)) return;
    $saved = json_decode(strval(@file_get_contents($path)), true);
    $hash = SWUBotComparableGamestateHash($gameName);
    if (is_array($saved) && !empty($saved['plan']) && $hash !== null && ($saved['hash'] ?? null) === $hash) {
        $GLOBALS['SWUBotPlan'][$seat] = $saved['plan'];
    }
}

function SWUBotPlanPersist(string $gameName, int $seat): void {
    $path = _SWUBotPlanPath($gameName, $seat);
    if ($path === null) return;
    $plan = $GLOBALS['SWUBotPlan'][$seat] ?? [];
    $hash = empty($plan) ? null : SWUBotComparableGamestateHash($gameName);
    if ($hash === null) { if (is_file($path)) @unlink($path); return; }
    @file_put_contents($path, json_encode(['hash' => $hash, 'plan' => $plan]), LOCK_EX);
}

function ProcessBotControllerStep($requestingPlayer = 0, $folderPath = '', $gameNameOverride = '') {
    if ($folderPath !== '' && $folderPath !== 'SWUSim') {
        return ['success' => false, 'message' => 'Bot controller does not handle this game.', 'applied' => false];
    }
    if (!SWUBotSeatsActive()) {
        return ['success' => true, 'message' => '', 'applied' => false, 'retryable' => false];
    }

    global $gameName;
    $activeGameName = $gameNameOverride !== '' ? $gameNameOverride : strval($gameName ?? '');
    if ($activeGameName === '') {
        return ['success' => false, 'message' => 'Bot controller game is not loaded.', 'applied' => false, 'retryable' => false];
    }

    $pendingPlayer = BotControllerPendingPlayerForClient();
    if ($pendingPlayer === 0) {
        return ['success' => true, 'message' => 'No bot action is currently pending.', 'applied' => false, 'retryable' => false];
    }

    global $playerID;
    $savedPlayerID = $playerID;
    $playerID = $pendingPlayer;
    SWUBotPlanRestore($activeGameName, $pendingPlayer);

    $legal = SWUBotLegalActions($activeGameName, $pendingPlayer);
    if (intval($legal['playerID'] ?? 0) !== $pendingPlayer) {
        $playerID = $savedPlayerID;
        // Explicit retryable => false rather than letting the key default (true, per mode
        // 10017's own reading of this shape): a bare mismatch here means BotControllerPending-
        // PlayerForClient() and SWUBotLegalActions() disagree about who's up right now (e.g. a
        // phase boundary crossed between the two calls), which will not resolve itself on a tight
        // 5s poll — NextTurn.php's own per-render MaybeRunBotControllerStep() call is what should
        // give this another look, not the client's backoff timer re-hammering the same mismatch.
        return [
            'success'   => true,
            'message'   => "No bot action is pending for player $pendingPlayer.",
            'applied'   => false,
            'retryable' => false,
        ];
    }
    $actions = is_array($legal['actions'] ?? null) ? $legal['actions'] : [];
    if (empty($actions)) {
        $playerID = $savedPlayerID;
        return ['success' => true, 'message' => 'No legal bot actions are available.', 'applied' => false];
    }

    // The enumerator's pre-filters cannot fully replicate the engine's own legality chain, so the
    // chooser's top pick can turn out to be illegal for reasons only discoverable by attempting
    // it. Retry with that candidate excluded rather than returning a no-op: a real poller
    // re-invokes the SAME chooser against the SAME unchanged action set, so without this loop a
    // persistently-illegal candidate is re-chosen and re-rejected forever.
    //
    // Exclusion is by EXACT cardID string equality, not a prefix match — verified against
    // BotLegalActions.php's actual action shapes before relying on it. Every action's cardID
    // already encodes its full identity, including the verb: free-play emits
    // "myLeader-0!CustomInput!DeployLeader:Unit" vs "myLeader-0!CustomInput!LeaderAbility" for the
    // SAME leader slot (two different full strings), and the decision bridge's answers
    // (BridgeEnumerateDecisionActions) are themselves the complete candidate identity (a YES/NO
    // token, a de-duplicated MZCHOOSE choice, a whole MZMULTICHOOSE/MZSPLITASSIGN/MZREARRANGE
    // result string). So an exact-match filter removes precisely the one candidate that was tried
    // — never a sibling verb on the same card/zone slot — and $cleanAction['cardID'] is always
    // derived from the very $action the filter is asked to remove, so that candidate is
    // guaranteed to match and be dropped. That means $remaining strictly shrinks by at least one
    // entry on every failed iteration, which alone bounds this loop at count($actions) iterations
    // regardless of the "Pass is always legal" argument below — and Pass (built directly into
    // free-play's action list and never excluded by another action's identity) additionally
    // guarantees that bound is reached with a SUCCESSFUL action, not just an empty list.
    //
    // Belt-and-braces cap: the guarantee above rests on 'first-legal' always choosing an element
    // of $remaining (SWUBotChooseAction($remaining, ...) does, by construction: $actions[0]).
    // Phase 2 registers additional choosers under new profile names via SWUBotRegisterChooser();
    // nothing in that contract stops a future chooser from returning an action absent from
    // $remaining (e.g. a normalization bug), which would make the filter remove nothing and spin
    // forever. A generous, logged cap converts that into one bounded, diagnosable request instead
    // of a hung PHP process — it must never trip under normal play, so a trip is treated as a bug
    // report, not a silent fallback.
    $remaining = $actions;
    $result = null; $cleanAction = null; $noOp = true;
    $maxIterations = max(50, count($actions) * 2);
    $iterations = 0;
    $capTripped = false;
    while (!empty($remaining)) {
        if (++$iterations > $maxIterations) {
            $capTripped = true;
            error_log("SWUBot: retry loop exceeded $maxIterations iterations for seat $pendingPlayer "
                . "(started with " . count($actions) . " candidates, " . count($remaining) . " remaining) — "
                . "aborting this poll; a chooser is likely returning actions outside the candidate set.");
            $cleanAction = null;
            $result = null;
            $noOp = true;
            break;
        }
        $action = SWUBotChooseAction($remaining, $legal);
        if ($action === null) break;
        $cleanAction = [
            // Always the seat this whole step is acting for, never the candidate's own
            // 'playerID' field. SWUBotPendingDecisionSeat() skips removed DecisionQueue entries
            // but DecisionQueueController::NextDecision() (Core/DecisionQueueController.php:80-86)
            // returns $playerQueue[0] with no such check — so in principle the two could disagree
            // about which seat is actually up, and trusting the action's own field could submit a
            // mode-100 answer as the human's seat instead of the bot's. Hardening; no Phase 1
            // repro is known to require this.
            'playerID'    => $pendingPlayer,
            'mode'        => intval($action['mode'] ?? 0),
            'cardID'      => strval($action['cardID'] ?? ''),
            'buttonInput' => strval($action['buttonInput'] ?? ''),
            'chkInput'    => $action['chkInput'] ?? [],
            'inputText'   => strval($action['inputText'] ?? ''),
        ];
        $beforeHash = SWUBotComparableGamestateHash($activeGameName);
        $result = EngineExecuteLoadedAction($cleanAction, 'SWUSim', $activeGameName, ['updateCache' => true]);
        $afterHash = SWUBotComparableGamestateHash($activeGameName);
        $noOp = ($beforeHash !== null && $afterHash !== null && $beforeHash === $afterHash);
        if (!$noOp) break;
        error_log("SWUBot: no gamestate change for seat $pendingPlayer (mode={$cleanAction['mode']}, cardID={$cleanAction['cardID']}) — excluding and retrying.");
        $remaining = array_values(array_filter(
            $remaining,
            fn($a) => strval($a['cardID'] ?? '') !== $cleanAction['cardID']
        ));
    }
    $playerID = $savedPlayerID;
    SWUBotPlanPersist($activeGameName, $pendingPlayer);

    if ($capTripped) {
        // Deliberately success => false and retryable => false: this is a "stop and look at the
        // log" signal, not a transient condition a retry timer should paper over. A correctly
        // behaving chooser (including 'first-legal') can never reach this branch — see the loop
        // comment above.
        return [
            'success'   => false,
            'message'   => "Bot retry loop exceeded $maxIterations iterations without a legal action; see error_log.",
            'applied'   => false,
            'retryable' => false,
        ];
    }
    // $remaining drained naturally: EVERY offered candidate (the enumerator applies no
    // availability pre-filter, so this is routinely most of the list) turned out to be a no-op,
    // and none of them was Pass itself resolving successfully.
    //
    // With BotControllerPendingPlayerForClient()'s MAIN/turn-player gate in place (fix round 1),
    // this branch should be UNREACHABLE by construction: SWUBotFreePlayActions() only emits any
    // candidates — Pass included — once it has confirmed this seat is the turn player in the
    // MAIN phase, and Pass's own gate (CustomInput.php's "myHealth" case) checks exactly those
    // same two conditions, so Pass cannot itself be a no-op here. Reaching this branch anyway
    // means the enumerator offered a Pass that didn't work, or omitted Pass altogether — an
    // enumerator defect, not a normal idle poll — so this is a bug-surfacing diagnostic, not a
    // routine "nothing to do" result, and success => false (matching the cap-trip branch) is the
    // honest encoding of that, not just an expedient one.
    //
    // success => false also happens to be load-bearing for a client-side reason, confirmed by
    // tracing Core/jsInclude.js's mode-10017 poller (~1083-1097): botStepRetryable is only read
    // inside the `response.success !== true` branch. The `else` arm (taken when success === true)
    // reschedules purely on `(window.BotController || {}).pendingPlayer` truthiness, which stays
    // nonzero here since the bot genuinely still owes a move — so a success => true response
    // would keep the 5s-ceiling poll going regardless of retryable. Only success => false routes
    // through the branch that actually honors retryable => false and suppresses that poll.
    // NextTurn.php's own per-render MaybeRunBotControllerStep() call still gives a
    // genuinely-recoverable position another look on the next state change.
    if (!$capTripped && $cleanAction !== null && $noOp) {
        error_log("SWUBot: all " . count($actions) . " candidate action(s) were no-ops for seat "
            . "$pendingPlayer, including what should have been an always-legal Pass — this "
            . "indicates an enumerator defect (a missing or broken Pass candidate), not a normal "
            . "idle poll; suppressing immediate retry.");
        return [
            'success'   => false,
            'message'   => 'Bot enumerator offered only no-op actions (Pass should always be legal here); see error_log.',
            'applied'   => false,
            'retryable' => false,
        ];
    }
    if ($cleanAction === null) {
        return ['success' => true, 'message' => 'Bot chooser returned no action.', 'applied' => false];
    }
    return [
        'success'        => !empty($result['success']),
        'message'        => strval($result['message'] ?? ''),
        'writeGamestate' => !empty($result['writeGamestate']),
        'updateCache'    => !empty($result['updateCache']),
        'applied'        => !$noOp,
        'retryable'      => true,
    ];
}
