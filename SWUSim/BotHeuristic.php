<?php
// The swappable "chooser" half of the SWUSim bot seam:
//   SWUBotLegalActions() -> chooser($actions, $legal) -> one action -> EngineExecuteLoadedAction()
//
// Phase 1 registered ONE profile, 'first-legal', which does no evaluation at all. Its job is to
// prove the enumerate -> choose -> execute loop terminates on a real game before any scoring
// exists. Phase 2a adds 'random', which does no evaluation either but selects UNIFORMLY, so the
// enumerator's rarely-index-0 arms actually execute before a scorer starts selecting into them.
// Phase 2b is now the three heuristic profiles — 'heuristic-aggro', 'heuristic-normal',
// 'heuristic-control' — built by the RL bots spec (docs/superpowers/specs/2026-09-13-swusim-rl-bots-design.md,
// Section 2): the style filter, the confident rules, then the fallback scorer. A model-backed chooser can
// register later the same way, without touching enumeration or execution.

require_once __DIR__ . '/Custom/BotFeatures.php';   // per-seat feature switches (the strength test's variants)
require_once __DIR__ . '/Custom/BotEvaluator.php';
require_once __DIR__ . '/Rl/CardTags.php';
require_once __DIR__ . '/Custom/BotFlavours.php';
require_once __DIR__ . '/Custom/BotStyles.php';
require_once __DIR__ . '/Custom/BotResourcing.php';
require_once __DIR__ . '/Custom/BotGuides.php';
require_once __DIR__ . '/Custom/BotNameCard.php';
require_once __DIR__ . '/Custom/BotFallback.php';
require_once __DIR__ . '/Custom/BotCardValue.php';  // proposal 'cardvalue' — board-aware card valuation
require_once __DIR__ . '/Custom/BotCurveValue.php';  // curve value: a card in hand priced against its cost (spec 2026-10-05)
require_once __DIR__ . '/Custom/BotRules.php';
require_once __DIR__ . '/Custom/BotLookahead.php';   // the fallback judges Actions by applying them (BotFallback.php)
require_once __DIR__ . '/Rl/SwuKeys.php';            // RL Phase 3: swu-v1 state and move keys
require_once __DIR__ . '/Rl/SwuPolicy.php';          // RL Phase 3: the learned layer ('@rl' variant)
require_once __DIR__ . '/Rl/SwuValueFeatures.php';  // the learned value model's features (spec 2026-09-19)
require_once __DIR__ . '/Rl/SwuValue.php';            // the @value chooser
require_once __DIR__ . '/Rl/SwuValueNet.php';         // the @valuenet evaluator (MLP win probability, 2026-12-21)

if (!isset($GLOBALS['SWUBotChoosers'])) $GLOBALS['SWUBotChoosers'] = [];

function SWUBotRegisterChooser($profileName, callable $fn) {
    $GLOBALS['SWUBotChoosers'][strval($profileName)] = $fn;
}

// A PROCESS-LEVEL profile override, for callers that have no persisted per-game bot config.
// Today that is DevTools/SWUSimBotSelfPlayTest.php's --chooser= flag.
//
// It deliberately OUTRANKS the SWUBotProfile DecisionQueue variable. That variable lives inside the
// gamestate's DecisionQueueVariables block, which every engine write re-serializes and every
// ParseGamestate re-reads from disk — so a CLI process cannot hold a value there across a game
// without writing it into the saved game, and an operator-typed flag must not be silently
// overridden by whatever a loaded gamestate happened to carry. Nothing in the running product sets
// this; it is null unless a harness sets it, so the DQ-variable path is unchanged for real games.
function SWUBotSetForcedChooserProfile($profileName) {
    $GLOBALS['SWUBotForcedChooserProfile'] =
        ($profileName === null || strval($profileName) === '') ? null : strval($profileName);
}

// A PER-SEAT override, so a harness can pit two profiles against each other in one game (the self-play
// harness's --chooser2=). Same standing as the process-wide override — null unless a harness sets it.
function SWUBotSetForcedChooserProfileForSeat(int $seat, ?string $profileName) {
    if ($profileName === null || $profileName === '') unset($GLOBALS['SWUBotForcedChooserProfileBySeat'][$seat]);
    else $GLOBALS['SWUBotForcedChooserProfileBySeat'][$seat] = $profileName;
}

// Per-seat override > process-wide override > the SWUBotProfile DQ variable > 'first-legal'.
function SWUBotActiveChooserProfile(int $seat = 0) {
    $bySeat = $GLOBALS['SWUBotForcedChooserProfileBySeat'][$seat] ?? null;
    if ($seat > 0 && $bySeat !== null && strval($bySeat) !== '') return strval($bySeat);
    $forced = $GLOBALS['SWUBotForcedChooserProfile'] ?? null;
    if ($forced !== null && strval($forced) !== '') return strval($forced);
    // A room game's bot seat carries its own profile (SWUMarkBotSeats).
    if ($seat > 0 && class_exists('DecisionQueueController')) {
        $own = DecisionQueueController::GetVariable('SWUBotProfile_' . $seat);
        if ($own !== null && $own !== '') return strval($own);
    }
    $value = class_exists('DecisionQueueController')
        ? DecisionQueueController::GetVariable('SWUBotProfile') : null;
    return ($value !== null && $value !== '') ? strval($value) : 'first-legal';
}

function SWUBotChooseAction(array $actions, array $legal) {
    if (empty($actions)) return null;
    $profile = SWUBotActiveChooserProfile(intval($legal['playerID'] ?? 0));
    $chooser = $GLOBALS['SWUBotChoosers'][$profile] ?? $GLOBALS['SWUBotChoosers']['first-legal'] ?? null;
    if ($chooser === null) return $actions[0];
    return call_user_func($chooser, $actions, $legal);
}

SWUBotRegisterChooser('first-legal', function (array $actions, array $legal) {
    return $actions[0] ?? null;
});

// ── 'random' ─────────────────────────────────────────────────────────────────────────────────────
// Uniform over the candidate set. Its job is COVERAGE, not strength: 'first-legal' only ever
// executes whatever happens to sit at index 0 of the enumerator's output, so entire families —
// measured, not guessed — were offered thousands of times and chosen zero times (the unit
// activated-ability arm "…!CustomInput!Activate", 260 offers / 0 picks across 24 games; the second
// label of every OPTIONCHOOSE, including the Pilot half of "Unit&Pilot"). This profile is what
// makes them execute before a scoring chooser starts selecting into them.
//
// ⚠ EngineRandomInt() ONLY — never rand()/mt_rand(). Core/DeterministicRNG.php derives its stream
// from the gamestate plus the per-game RNG_SEED, so a seeded sweep reproduces exactly and undo
// (whose snapshot payload carries $gRandomCounter — Custom/GameLogic.php:19671) restores the same
// stream. A libc-random bot would make every stall this harness finds unreproducible.
//
// ⚠ AND THE DRAW IS COUNTER-NEUTRAL. EngineRandomInt() -> EngineDeterministicBytes() calls
// IncrementDeterministicRandomCounter(), and $gRandomCounter is SERIALIZED into the SWUSim
// gamestate (SWUSim/GamestateParser.php:277) as a trailing line AFTER the last schema-declared
// block — so it is outside every block SWUBotExcludedHashBlocks() is able to name, and it is not
// masked. Consuming a draw here would therefore move SWUBotComparableGamestateHash() across an
// action that changed nothing else, which is precisely the condition that disables
// ProcessBotControllerStep()'s no-op detector and leaves its exclude-and-retry loop re-picking a
// rejected candidate forever (three separate instances of that failure are recorded in
// SWUSim/BotController.php's header).
//
// Measured directly, not theorised — a rejected "myHand-9999!FSM!" against a live modern-fixture
// game, hashing either side of the write exactly the way ProcessBotControllerStep() does:
//   no draw at all           -> before === after   (noOp correctly detected)
//   one CONSUMING draw       -> before !== after   (noOp MISSED — the detector is dead)
//   this chooser's draw      -> before === after   (noOp correctly detected)
// Note the failure is LATENT, not loud: the modern sweep still went 6/6 with a consuming draw,
// because those games never needed the retry loop (maxRetries=0 throughout). Losing a safety net
// silently while the sweep stays green is precisely how the earlier infinite loops got in, which is
// why this is fixed at the source rather than left to be caught by a future red sweep.
//
// Restoring costs nothing in variety, because the hash MATERIAL is the live gamestate and
// EngineSnapshotState() includes $updateNumber, which Core/EngineActionRunner.php:1067 increments
// on every engine write — including the rejected ones inside a single retry loop. Successive draws
// therefore hash different material even at an identical counter: measured over 12 consecutive
// writes against a fixed 4-candidate set, the restored-counter chooser returned all 4 candidates.
SWUBotRegisterChooser('random', function (array $actions, array $legal) {
    $actions = array_values($actions);
    $count = count($actions);
    if ($count === 0) return null;
    if ($count === 1) return $actions[0];
    // Fail SAFE, not open: with no deterministic RNG available, degrade to 'first-legal' rather
    // than reaching for mt_rand() and silently making the run unreproducible.
    if (!function_exists('EngineRandomInt') || !function_exists('GetDeterministicRandomCounter')
        || !function_exists('SetDeterministicRandomCounter')) {
        return $actions[0];
    }
    $counter = GetDeterministicRandomCounter();
    try {
        $index = EngineRandomInt(0, $count - 1);
    } finally {
        SetDeterministicRandomCounter($counter);
    }
    return $actions[$index] ?? $actions[0];
});

// TEST-ONLY: SWUBOT_VARIANT_P<seat>="no-wipedraw" applies a feature variant ON TOP of the profile's own, so a switch can be measured
// together with '@valuenet' (a profile carries only one variant). Unset (production) = nothing. An unknown name throws: a typo must
// not run as a silent control arm.
function _SWUBotSeatEnvVariant(int $seat): array {
    $v = strval(getenv('SWUBOT_VARIANT_P' . $seat) ?: '');
    if ($v === '') return [];
    $off = SWUBotVariantDisabled($v);
    if ($off === null) throw new RuntimeException("SWUBOT_VARIANT_P$seat: unknown variant '$v'");
    return $off;
}

// ── 'heuristic-aggro' / 'heuristic-normal' / 'heuristic-control' ─────────────────────────────────
// The RL bots spec's decision stack (Section 2): rules 1–2 on the full candidate set (lethal outranks the
// style), then the style filter (layer 1) and the resourcing-floor constraint, then the remaining layer-2
// rules, then the fallback scorer with its guides (layer 4). A rule's answer must be one of the candidates; anything else is ignored and recorded as
// "invalid:<rule>" (a Task 10 gate is that this never happens). Deterministic — no RNG anywhere.
//
// Coverage: $GLOBALS['SWUBotCoverage'][$seat]["rule:<name>" | "invalid:<name>" | "fallback"] => count,
// read by the self-play harness's metrics. $GLOBALS['SWUBotTestExtraRules'] is a TEST-ONLY hook
// (SWUSim/DevTools/tests/bot_stack_test.php): extra rules appended after layer 2. Nothing in the running
// product sets it.
// $variant selects the feature switches for THIS decision (BotFeatures.php); the previous set is restored on return,
// so code outside a decision always sees everything on. $GLOBALS['SWUBotLastDecisionDisabled'] records the set used.
function SWUBotHeuristicChoose(string $style, array $actions, array $legal, string $variant = ''): ?array {
    $prev = $GLOBALS['SWUBotDisabledFeatures'] ?? [];
    $prevRl = $GLOBALS['SWURlOn'] ?? false;
    SWUBotSetDisabledFeatures(array_merge(SWUBotVariantDisabled($variant) ?? [], _SWUBotSeatEnvVariant(intval($legal['playerID'] ?? 0))));
    $GLOBALS['SWUBotLastDecisionDisabled'] = $GLOBALS['SWUBotDisabledFeatures'];
    $GLOBALS['SWURlOn'] = ($variant === 'rl');   // the learned layer (SWUSim/Rl/SwuPolicy.php), fallback decisions only
    $prevValue = $GLOBALS['SWUValueOn'] ?? false;
    $GLOBALS['SWUValueOn'] = ($variant === 'value');   // the learned value model (SWUSim/Rl/SwuValue.php)
    $prevValueNet = $GLOBALS['SWUValueNetOn'] ?? false;
    $GLOBALS['SWUValueNetOn'] = ($variant === 'valuenet');   // the MLP value model re-ranking the heuristic's shortlist (SWUSim/Rl/SwuValueNet.php)
    // The deciding seat, for valuations that read a hand: feature 'lockpiece' (p35) prices a name-lock only from the locked seat.
    $prevViewer = $GLOBALS['SWUBotViewerSeat'] ?? null;
    $GLOBALS['SWUBotViewerSeat'] = intval($legal['playerID'] ?? 0);
    if (function_exists('SWUBotMemoBegin')) SWUBotMemoBegin();   // per-decision memo (BotEvaluator.php)
    try {
        return _SWUBotHeuristicChooseStack($style, $actions, $legal);
    } finally {
        if (function_exists('SWUBotMemoEnd')) SWUBotMemoEnd();
        SWUBotSetDisabledFeatures($prev);
        $GLOBALS['SWURlOn'] = $prevRl;
        $GLOBALS['SWUValueOn'] = $prevValue;
        $GLOBALS['SWUValueNetOn'] = $prevValueNet;
        if ($prevViewer === null) unset($GLOBALS['SWUBotViewerSeat']); else $GLOBALS['SWUBotViewerSeat'] = $prevViewer;
    }
}

function _SWUBotHeuristicChooseStack(string $style, array $actions, array $legal): ?array {
    $seat = intval($legal['playerID'] ?? 0);
    $ctx = ['style' => $style, 'seat' => $seat, 'opp' => SWUBotOpponent($seat),
            'kind' => strval($legal['kind'] ?? ''), 'type' => strval($legal['decisionType'] ?? ''),
            'param' => strval($legal['decisionParam'] ?? ''), 'tooltip' => strval($legal['decisionTooltip'] ?? ''),
            'following' => (array)($legal['following'] ?? []),
            // Answers a proposal gates (BotLegalActions.php SWUBotStripGatedAnswers) leave unless that proposal is on for this decision.
            'actions' => array_values(function_exists('SWUBotStripGatedAnswers') ? SWUBotStripGatedAnswers($actions) : $actions)];
    SWUValueLogPosition($ctx);   // value-model data collection (spec 2026-09-19); a no-op unless SWU_VALUE_LOG is set
    $inSet = function ($pick) use (&$ctx) {
        foreach ($ctx['actions'] as $a) { if (($a['cardID'] ?? null) === ($pick['cardID'] ?? '')) return true; }
        return false;
    };
    $run = function (array $rules) use (&$ctx, $inSet, $seat) {
        foreach ($rules as $name => $fn) {
            // Rule-level bisection ("@no-rule:<name>", BotFeatures.php). Default-on: with no variant the
            // disabled set is empty, so every rule runs and behaviour is unchanged.
            if (!SWUBotFeatureOn("rule:$name")) continue;
            $pick = $fn($ctx);
            if ($pick === null) continue;
            if (!$inSet($pick)) { SWUBotRecordCoverage($seat, "invalid:$name"); continue; }
            SWUBotRecordCoverage($seat, "rule:$name");
            $GLOBALS['SWUBotLastRule'] = $name;
            return $pick;
        }
        return null;
    };
    // FEATURE 'selfburnguard' (p50, 2026-10-15, BotFallback.php): a play whose own-base damage defeats my base is never on the list.
    if (function_exists('SWUBotSelfBurnFilter')) {
        $sb = SWUBotSelfBurnFilter($ctx);
        if (count($sb) !== count($ctx['actions'])) { SWUBotRecordCoverage($seat, 'filter:self-burn'); $ctx['actions'] = $sb; }
    }
    if (function_exists('SWUBotLeverChain')) {   // lever registry (Custom/BotLevers.php): an action filter; never empties the list
        $lf = SWUBotLeverChain('filter', $ctx['actions'], $ctx);
        if (is_array($lf) && !empty($lf)) $ctx['actions'] = array_values($lf);
    }
    $all = $ctx['actions'];
    if (($p = $run(SWUBotRulesBeforeFilter())) !== null) return SWUBotTrace($ctx, $all, SWUBotRandomiseClass($ctx, $p), 'rule');
    $ctx['actions'] = SWUBotStyleFilter($ctx);
    // Proposal 'krennicplan' (BotRules.php): bank Credits for 7+ cards, attack before sacrificing. Inert unless enabled.
    $kp = SWUBotKrennicPlanFilter($ctx);
    if (count($kp) !== count($ctx['actions'])) { SWUBotRecordCoverage($seat, 'filter:krennic-plan'); $ctx['actions'] = $kp; }
    // Rule 10, the resourcing floor, as a fixed constraint: it removes PASS below the leader's deploy threshold
    // and leaves WHICH card to the fallback's keep values (and to the learned layer in training).
    $floored = SWUBotResourceFloorFilter($ctx);
    if (count($floored) !== count($ctx['actions'])) { SWUBotRecordCoverage($seat, 'filter:resource-floor'); $ctx['actions'] = $floored; }
    if (($p = $run(array_merge(SWUBotRulesAfterFilter(), $GLOBALS['SWUBotTestExtraRules'] ?? []))) !== null) return SWUBotTrace($ctx, $all, SWUBotRandomiseClass($ctx, $p), 'rule');
    SWUBotRecordCoverage($seat, 'fallback');
    $pick = SWUBotFallbackChoose($ctx);
    // Layer 3 — the learned layer replaces ONLY the fallback's choice (spec Section 2).
    if (!empty($GLOBALS['SWURlOn'])) $pick = SWURlChoose($ctx, $pick);
    if (!empty($GLOBALS['SWUValueOn'])) $pick = SWUValueChoose($ctx, $pick);
    if (!empty($GLOBALS['SWUValueNetOn'])) $pick = SWUValueNetChoose($ctx, $pick);
    // Which guide (BotGuides.php) favoured the pick, if any — so sweeps can report how often each one decides.
    $g = _SWUBotGuides($ctx); $pc = strval($pick['cardID'] ?? '');
    if (in_array($pc, $g['attackFirst'], true)) SWUBotRecordCoverage($seat, 'guide:attack-first');
    elseif ($pc !== '' && $g['maxUnits'] === $pc) SWUBotRecordCoverage($seat, 'guide:max-units');
    elseif ($pc === 'PASS' && SWUBotAtResourceStop($ctx)) SWUBotRecordCoverage($seat, 'guide:stop');
    // "@rand:<class>" (BotFeatures.php): the decision-class diagnostic. Inert unless the variant is active.
    $pick = SWUBotRandomiseClass($ctx, $pick);
    return SWUBotTrace($ctx, $all, $pick, 'fallback');
}

// Where a run's trace goes when nobody names a file. DevTools/SWUSimBotSelfPlayTest.php calls these so that
// EVERY self-play run saves its decision trace (2026-09-29): tracing used to be opt-in per invocation, and the
// measurement scripts that did not pass SWUBOT_TRACE produced runs whose gameplan could not be reconstructed
// afterwards — a 2000-game canary and a 10x500 field run kept only their one-line SWUBOT_METRICS, so answering
// "how often did it play Koska Reeves after a trade" needed a fresh 200-game run on a DIFFERENT seed block,
// which cannot be cross-referenced against the games whose win rates were measured.
//
// The path carries everything that makes a game: both decks, both chooser profiles, the seed and the first
// player. That is what keeps concurrent sweep workers off each other's files and, critically, keeps two ARMS
// of the same seed block apart — an arm rides the chooser profile ('heuristic-softcontrol@try-creditbank'),
// so baseline and proposal traces of seed kx0001 land in different directories instead of interleaving.
// SWUBOT_TRACE_DIR relocates the root (tests point it at a temp dir).
function SWUBotTraceDefaultDir(): string {
    $d = getenv('SWUBOT_TRACE_DIR');
    return ($d !== false && $d !== '') ? rtrim($d, '/') : __DIR__ . '/DevTools/traces';
}
// A path component: a deck's basename without .txt, or a chooser profile. '@' and '+' survive because they
// carry the variant ('@try-creditbank', '@no-p6'); everything else outside [A-Za-z0-9._-] collapses to '-'.
function SWUBotTraceSlug(string $s): string {
    $s = preg_replace('/\.txt$/', '', basename(trim($s)));
    $s = trim(preg_replace('/[^A-Za-z0-9._@+-]+/', '-', $s), '-');
    return $s === '' ? 'unnamed' : $s;
}
function SWUBotTracePathFor(?string $deck1, ?string $deck2, string $chooser1, string $chooser2,
                            string $seed, int $firstPlayer): string {
    // deck2 defaults to deck1 for the same reason the harness does: a mirror is one deck named once.
    $d1 = SWUBotTraceSlug($deck1 ?? 'builtin');
    $d2 = SWUBotTraceSlug($deck2 ?? ($deck1 ?? 'builtin'));
    return SWUBotTraceDefaultDir() . '/' . $d1 . '__' . $d2
         . '__' . SWUBotTraceSlug($chooser1) . '__' . SWUBotTraceSlug($chooser2)
         . '/' . SWUBotTraceSlug($seed) . '.fp' . max(1, $firstPlayer) . '.jsonl';
}

// Debug trace, ON for every self-play run (the harness names the file; see SWUBotTracePathFor above) and
// otherwise OFF unless the SWUBOT_TRACE environment variable names one. Pass it through the container
// with `docker exec -e SWUBOT_TRACE=/tmp/trace.jsonl …`. Appends one JSON line per decision the stack answers:
// round, seat, style, decision, the candidates (hand plays show their card and current play cost), the pick,
// and the layer that answered. Read-only; changes no behaviour.
//
// SWUBOT_TRACE_MODE=combo (the sweep retros, SWUSim/DevTools/rl/sweep_fixtures.sh) records only the decisions
// that mark a COMBO — a trigger-ordering prompt, a decision the non-turn player makes mid-action, a Plot
// prompt — and adds 'stack': each ordering candidate's [CardID, TriggerType, Controller]. That keeps a sweep's
// traces small enough to keep for every game, so the retro can mine them for interactions no test covers.
function SWUBotTrace(array $ctx, array $all, ?array $pick, string $layer): ?array {
    $path = getenv('SWUBOT_TRACE');
    if (!$path || !empty($GLOBALS['SWUValueNetSettling'])) return $pick;   // settling = an imagined answer inside a lookahead (SwuValueNet.php)
    $seat = intval($ctx['seat']);
    $turn = intval(GetTurnPlayer());
    $isOrdering = ($ctx['tooltip'] ?? '') === 'Choose_trigger_to_resolve';
    if (getenv('SWUBOT_TRACE_MODE') === 'combo'
        && !$isOrdering && !($ctx['kind'] === 'decision' && $seat !== $turn) && stripos(strval($ctx['tooltip']), 'plot') === false) return $pick;
    $stack = null;
    if ($isOrdering) {
        $stack = [];
        foreach ($all as $a) {
            if (!preg_match('/EffectStack-(\d+)$/', strval($a['cardID'] ?? ''), $m)) continue;
            $e = GetEffectStack()[intval($m[1])] ?? null;
            if ($e !== null) $stack[] = [strval($e->CardID), strval($e->TriggerType), intval($e->Controller)];
        }
    }
    $show = function ($a) use ($seat) {
        $c = strval($a['cardID'] ?? '');
        if (SWUBotActionKind($a) === 'play') {
            $o = GetHand($seat)[intval(substr(SWUBotActionMz($a), strlen('myHand-')))] ?? null;
            if ($o !== null) $c .= ' ' . $o->CardID . '$' . SWUComputePlayCost($seat, $o);
        }
        return $c;
    };
    $hand = array_map(fn($o) => $o->CardID . '$' . intval(CardCost($o->CardID)), array_values(array_filter(GetHand($seat), fn($o) => $o !== null && empty($o->removed))));
    $rec = ['round' => intval(GetTurnNumber()), 'phase' => strval(GetCurrentPhase()), 'seat' => $seat, 'style' => $ctx['style'],
            'kind' => $ctx['kind'], 'type' => $ctx['type'], 'tooltip' => $ctx['tooltip'], 'next' => strval($ctx['following'][0] ?? ''),
            'ready' => SWUResourceCount($seat, true), 'capacity' => SWUTotalPaymentCapacity($seat), 'hand' => $hand,
            'turn' => $turn, 'stack' => $stack,
            'candidates' => array_map($show, $all), 'pick' => $pick === null ? null : $show($pick), 'layer' => $layer,
            'rule' => $layer === 'rule' ? ($GLOBALS['SWUBotLastRule'] ?? null) : null];
    // SWUBOT_TRACE_BOARD=1 adds the whole board (read-only), so a traced decision can be shown as a position: both
    // bases, every unit, resources, the opponent's hand SIZE, the initiative. Added 2026-09-19 for loss mining.
    if (getenv('SWUBOT_TRACE_BOARD')) {
        $side = function (int $p) {
            return ['hpLeft' => SWUBaseRemainingHp($p), 'base' => strval((GetBase($p)[0] ?? null)->CardID ?? ''),
                    'res' => SWUResourceCount($p) . '/' . SWUResourceCount($p, true) . 'r',
                    'handSize' => count(array_filter(GetHand($p), fn($o) => $o !== null && empty($o->removed))),
                    'deck' => count(array_filter(GetDeck($p), fn($o) => $o !== null && empty($o->removed))),
                    'units' => array_map(fn($v) => $v['cardID'] . ' ' . $v['arena'][0] . ' ' . $v['power'] . '/' . $v['remaining']
                                          . ($v['ready'] ? '' : ' exh') . ($v['sentinel'] ? ' SENT' : '') . ($v['upgrades'] ? " +{$v['upgrades']}up" : '')
                                          . ($v['isLeader'] ? ' LDR' : ''), SWUBotUnits($p))];
        };
        $rec['board'] = ['me' => $side($seat), 'opp' => $side(SWUBotOpponent($seat)), 'init' => strval(GetInitiativeCounter() ?? '')];
    }
    @file_put_contents($path, json_encode($rec, JSON_UNESCAPED_SLASHES) . "\n", FILE_APPEND);
    return $pick;
}

function SWUBotRecordCoverage(int $seat, string $key): void {
    $GLOBALS['SWUBotCoverage'][$seat][$key] = ($GLOBALS['SWUBotCoverage'][$seat][$key] ?? 0) + 1;
}
function SWUBotResetCoverage(): void { $GLOBALS['SWUBotCoverage'] = []; }

// The five archetypes (SWUSim/Custom/BotArchetypes.php) plus the three legacy names, which must keep
// resolving: botStyle is a POST field on APIs/Lobbies/JoinQueue.php and is stored on saved lobbies.
foreach (array_merge(SWU_BOT_ARCHETYPES, array_keys(SWU_BOT_STYLE_ALIASES)) as $style) {
    SWUBotRegisterChooser("heuristic-$style", fn(array $actions, array $legal) => SWUBotHeuristicChoose($style, $actions, $legal));
    // Variant profiles for the strength test (BotFeatures.php): "heuristic-<style>@base", "heuristic-<style>@no-<feature>".
    foreach (SWUBotVariants() as $v) {
        SWUBotRegisterChooser("heuristic-$style@$v", fn(array $actions, array $legal) => SWUBotHeuristicChoose($style, $actions, $legal, $v));
    }
    // The learned layer (RL Phase 3): "heuristic-<style>@rl", configured by SWU_RL_* (SWUSim/Rl/SwuPolicy.php).
    SWUBotRegisterChooser("heuristic-$style@rl", fn(array $actions, array $legal) => SWUBotHeuristicChoose($style, $actions, $legal, 'rl'));
    // The learned value model (spec 2026-09-19): "heuristic-<style>@value", configured by SWU_VALUE_MODEL.
    SWUBotRegisterChooser("heuristic-$style@value", fn(array $actions, array $legal) => SWUBotHeuristicChoose($style, $actions, $legal, 'value'));
    // The MLP value model on the heuristic's shortlist (2026-12-21): "heuristic-<style>@valuenet", configured by SWU_VALUE_MODEL / SWU_VALUENET_K / SWU_VALUENET_DELTA.
    SWUBotRegisterChooser("heuristic-$style@valuenet", fn(array $actions, array $legal) => SWUBotHeuristicChoose($style, $actions, $legal, 'valuenet'));
}
