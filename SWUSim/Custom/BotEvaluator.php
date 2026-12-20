<?php
// Board reads for the heuristic bot stack (and, later, the RL state key). See
// docs/superpowers/specs/2026-09-13-swusim-rl-bots-design.md — Section 2 ("Normal's clock test", layer-2
// rules 2 and 3) and Section 3 (the clock-based state key).
//
// PURE READS: nothing here mutates the game or touches the RNG counter (the no-op hash depends on that —
// see SWUSim/BotHeuristic.php's header).
//
// Deliberate approximations, all in the SAFE direction — they make a confident rule fire LESS, never more:
//   • On Attack / On Defense / "while attacking" abilities other than Raid are ignored.
//   • Overwhelm excess is not counted toward lethal.
//   • Any card-text route to a Sentinel counts as a route (SWUBotOpponentCanGetSentinel).
// Bot Practice is 2-seat, so "the opponent" is the other seat. Twin Suns room bots (3-4 seats,
// SWUSim/docs/todo-twinsuns-fill-bot.md) generalise it below; at 2 seats every helper returns exactly the old answer.

const SWU_BOT_NO_CLOCK = 99;   // "no reachable damage" — larger than any real clock

// Every LIVE enemy seat of $seat: teammates (Team Suns) and eliminated seats excluded. 2 seats: [the other seat].
function SWUBotOpponents(int $seat): array {
    if (function_exists('SeatCountForGame') && SeatCountForGame() > 2 && function_exists('OpponentsOf')) {
        $opps = array_values(array_map('intval', OpponentsOf($seat)));
        if (!empty($opps)) return $opps;
    }
    return [$seat === 1 ? 2 : 1];
}

// "The" opponent every single-opponent read uses. 2 seats: the other seat (unchanged). 3-4 seats: the live enemy
// with the MOST remaining base HP — the one the attack policy focuses, and the one standing between this seat and
// the win (CR 12.7: highest base HP wins). Ties go to the lowest seat, so the choice is deterministic. Never a dead
// seat: a dead seat's base reads 0, which kept SWUBotLethalNow() permanently true (Deep research B).
// Team Suns (owner 2026-10-12): the WEAKEST enemy base instead — there is no HP scoring, and finishing one seat leaves
// the other team a single player, one kill from the team wipe that ends the game.
function SWUBotOpponent(int $seat): int {
    $opps = SWUBotOpponents($seat);
    if (count($opps) === 1) return $opps[0];
    $best = $opps[0]; $bestHp = null;
    foreach ($opps as $o) {
        $hp = SWUBotFocusHp($o);
        if ($bestHp === null || $hp > $bestHp) { $best = $o; $bestHp = $hp; }
    }
    return $best;
}

// How much the focus wants $seat's base, as a tie-break magnitude: its remaining HP in free-for-all (the healthiest base),
// minus it in Team Suns (the weakest). Every "which enemy base" tie-break reads this, so the two never disagree.
function SWUBotFocusHp(int $seat): int {
    $hp = SWUBaseRemainingHp($seat);
    return (function_exists('SWUIsTeamGame') && SWUIsTeamGame()) ? -$hp : $hp;
}

// Team Suns: is $mz (in $seat's frame) a TEAMMATE's? Never harmed — not a target, not fodder, not a cost (owner
// 2026-10-12). False outside a team game, and for my own zones.
function SWUBotIsTeammateMz(int $seat, string $mz): bool {
    if (!preg_match('/^p(\d+)/', $mz, $m) || !function_exists('SWUIsTeamGame') || !SWUIsTeamGame()) return false;
    $owner = intval($m[1]);
    return $owner !== $seat && !SWUIsEnemySeat($seat, $owner);
}

// $seat and its live teammates — "our" side. [$seat] outside Team Suns.
function SWUBotFriendlySeats(int $seat): array {
    return array_merge([$seat], function_exists('SWUTeammatesOf') ? array_map('intval', SWUTeammatesOf($seat)) : []);
}

// Is $mz (in $seat's frame) an ENEMY's? "their…" is the 2-seat frame. Above 2 seats ZoneSearch names every other
// seat's zone p{n}… (GameLogic.php ZoneSearch), so a "their" prefix test was false for EVERY real enemy there; this
// reads the owning seat instead. A teammate's p{n} zone is not an enemy (SWUIsEnemySeat).
function SWUBotIsEnemyMz(int $seat, string $mz): bool {
    if (str_starts_with($mz, 'their')) return true;
    if (preg_match('/^p(\d+)/', $mz, $m)) return SWUIsEnemySeat($seat, intval($m[1]));
    return false;
}

// The live enemy closest to killing $seat (lowest SWUBotClock on it; ties to the lowest seat). The "am I about to
// die" reads use it, so a second opponent's lethal is never hidden behind the focus opponent. 2 seats: the opponent.
function SWUBotMostDangerousOpponent(int $seat): int {
    $opps = SWUBotOpponents($seat);
    if (count($opps) === 1) return $opps[0];
    $best = $opps[0]; $bestClock = PHP_INT_MAX;
    foreach ($opps as $o) {
        $c = SWUBotClock($o, $seat);
        if ($c < $bestClock) { $best = $o; $bestClock = $c; }
    }
    return $best;
}

// ── Per-decision memo (perf, 2026-10-13) ─────────────────────────────────────────────────────────────────────────
// Inside one SWUBotHeuristicChoose() the board only changes in the lookahead (its dispatch, and the restore after it),
// and the feature set / viewer seat are fixed — so a pure read of the board (a unit view list, the weights, the race
// clock) gives the same answer every time it is asked. The heuristic asked SWUBotUnits ~45x per decision and rebuilt
// every unit's power/HP/keywords each time (62% of bot time in the 2026-10-13 profile). SWUBotMemo() caches a read for
// the current board: SWUBotMemoBegin/End bracket a decision, SWUBotLookahead() suspends it while its action runs and
// resets it on both sides of the action and after the restore. Outside a decision (tests, engine code) it computes fresh.
// Fast flag (perf 2026-12-19): $GLOBALS['SWUBotMemoFast'] is true exactly while the memo is active (depth>0), not suspended, and verify mode is off.
// Hot read sites test it directly and probe $GLOBALS['SWUBotMemo'] without building a closure or going through the layered calls; with it
// false they take the legacy _SWUEngineMemo -> SWUBotMemo path (which carries the verify check). Both paths use the SAME keys. This is the
// ONLY place it is set: every change of depth/suspension below calls it.
function _SWUBotMemoSyncFast(): void {
    $GLOBALS['SWUBotMemoFast'] = intval($GLOBALS['SWUBotMemoDepth'] ?? 0) > 0 && intval($GLOBALS['SWUBotMemoSuspended'] ?? 0) <= 0 && !SWUBotMemoVerifyOn();
}
// Store a value a fast site computed on a miss; returns it.
function SWUBotMemoStore(string $key, $value) { return $GLOBALS['SWUBotMemo'][$key] = $value; }
function SWUBotMemoBegin(): void { $GLOBALS['SWUBotMemoDepth'] = intval($GLOBALS['SWUBotMemoDepth'] ?? 0) + 1; $GLOBALS['SWUBotMemo'] = []; _SWUBotMemoSyncFast(); }
function SWUBotMemoEnd(): void { $GLOBALS['SWUBotMemoDepth'] = max(0, intval($GLOBALS['SWUBotMemoDepth'] ?? 0) - 1); $GLOBALS['SWUBotMemo'] = []; _SWUBotMemoSyncFast(); }
function SWUBotMemoReset(): void { $GLOBALS['SWUBotMemo'] = []; }
function SWUBotMemoSuspend(): void { $GLOBALS['SWUBotMemoSuspended'] = intval($GLOBALS['SWUBotMemoSuspended'] ?? 0) + 1; $GLOBALS['SWUBotMemo'] = []; _SWUBotMemoSyncFast(); }
function SWUBotMemoResume(): void { $GLOBALS['SWUBotMemoSuspended'] = max(0, intval($GLOBALS['SWUBotMemoSuspended'] ?? 0) - 1); $GLOBALS['SWUBotMemo'] = []; _SWUBotMemoSyncFast(); }
// Verify mode (env SWU_BOT_MEMO_VERIFY=1; perf work 2026-12-19): every cache HIT is recomputed and compared, and a difference throws
// "memo stale: <key>". Off by default, never on in production; a sweep run with it on proves the memo (and any cheaper path to it)
// returns what a fresh read would.
function SWUBotMemoVerifyOn(): bool {
    return ($GLOBALS['SWUBotMemoVerify'] ??= (getenv('SWU_BOT_MEMO_VERIFY') === '1'));
}
function SWUBotMemo(string $key, callable $compute) {
    if (intval($GLOBALS['SWUBotMemoDepth'] ?? 0) <= 0 || intval($GLOBALS['SWUBotMemoSuspended'] ?? 0) > 0) return $compute();
    if (isset($GLOBALS['SWUBotMemo'][$key]) || array_key_exists($key, $GLOBALS['SWUBotMemo'] ?? [])) {
        if (SWUBotMemoVerifyOn() && serialize($compute()) !== serialize($GLOBALS['SWUBotMemo'][$key])) throw new RuntimeException('memo stale: ' . $key);
        return $GLOBALS['SWUBotMemo'][$key];
    }
    return $GLOBALS['SWUBotMemo'][$key] = $compute();
}

// Every live enemy's units, in seat order. 2 seats: SWUBotUnits(the opponent), unchanged.
function SWUBotEnemyUnits(int $seat): array {
    $out = [];
    foreach (SWUBotOpponents($seat) as $o) foreach (SWUBotUnits($o) as $v) $out[] = $v;
    return $out;
}

// A flat, read-only view of one unit. $arena ('Ground'|'Space') is passed by callers that know it; otherwise
// it is read from the object's Location (the zone name, e.g. "GroundArena" — ZoneClasses' mzID builder
// uses it). Subcards go through GetUpgradesOnUnit(), which normalises the array-vs-object shapes and drops
// removed and captive subcards.
function SWUBotUnitView($obj, string $arena = ''): array {
    $raid = function_exists('GetKeyword_Raid_Value') ? intval(GetKeyword_Raid_Value($obj) ?? 0) : 0;
    $power = intval(ObjectCurrentPower($obj));
    $hp    = intval(ObjectCurrentHP($obj));
    $shields = 0; $upgrades = 0; $downgrades = 0; $upgradeValue = 0;
    foreach (GetUpgradesOnUnit($obj) as $s) {
        $upgrades++;
        // Feature 'upgradecost' (p36): what the attachments are worth as CARDS — a token 1, a downgrade 0, anything else its
        // printed cost (a Han Solo pilot is a 5-drop, not a +1). Read by _SWUBotUnitValueV1.
        $sid = strval($s->CardID ?? '');
        // Only the host's OWN non-token attachments are re-priced; one the other side controls (a Condemn on an enemy) keeps the
        // flat 1 it always had ("one more card that dies with it", bot_doomedsac_test 2a).
        $own = intval($s->Controller ?? ($s->Owner ?? 0)); $host = intval($obj->Controller ?? 0);
        $mine = $own === 0 || $host === 0 || $own === $host;
        if (!function_exists('SWUBotIsDowngrade') || !SWUBotIsDowngrade($sid))
            $upgradeValue += $mine ? max(1, intval(CardCost($sid))) : 1;   // a token has no cost: max(1, 0) keeps it at 1
        if (strval($s->CardID ?? '') === 'SOR_T02') $shields++;   // Shield token
        // A Weakness token, a Bounty…: attached, but worse for the unit (SWUBotIsDowngrade, BotFallback.php). Still in
        // 'upgrades' — that is the raw subcard count the RL features and the debug line read.
        if (function_exists('SWUBotIsDowngrade') && SWUBotIsDowngrade(strval($s->CardID ?? ''))) $downgrades++;
    }
    if ($arena === '') $arena = (stripos(strval($obj->Location ?? ''), 'Space') !== false) ? 'Space' : 'Ground';
    $attackPower = $power + $raid;   // Raid applies only while attacking (CR 7.5.8)
    if (function_exists('SWUBotFeatureOn') && SWUBotFeatureOn('condemnfore')) $attackPower = max(0, $attackPower - _SWUBotCondemnExpected($obj));
    // Feature 'kylohp' (p80): an ENEMY unit SKY_003 Kylo Ren can make swing for its remaining HP threatens that much (P-62).
    if (function_exists('SWUBotFeatureOn') && SWUBotFeatureOn('kylohp') && _SWUBotKyloHpSwings($obj)) {
        $hpSwing = $hp - intval($obj->Damage ?? 0);
        if ($hpSwing > $attackPower) {
            if (function_exists('_SWUBotFired')) _SWUBotFired('kylohp', intval($GLOBALS['SWUBotViewerSeat'] ?? 0));
            $attackPower = $hpSwing;
        }
    }
    return [
        'obj' => $obj, 'uid' => intval($obj->UniqueID ?? 0), 'cardID' => strval($obj->CardID ?? ''),
        'controller' => intval($obj->Controller ?? 0),
        'arena' => $arena,
        'power' => $power, 'attackPower' => $attackPower,
        'rawAttackPower' => $power + $raid,   // before any 'condemnfore' expectation: what a disclose defence actually blanks
        'hp' => $hp, 'remaining' => $hp - intval($obj->Damage ?? 0),
        // What it strikes back with as a DEFENDER (read by SWUBotCombatOutcome). Feature 'kylohp' (p80): SKY_053 Kylo Ren's Lightsaber —
        // "While defending, you may have this unit deal combat damage equal to its remaining HP instead of its power" (P-62/P-63).
        'defendPower' => (function_exists('SWUBotFeatureOn') && SWUBotFeatureOn('kylohp') && _SWUUnitHasActiveUpgrade($obj, 'SKY_053')
                          && !LostAbilities($obj)) ? max($power, $hp - intval($obj->Damage ?? 0)) : $power,
        // "isn't defeated by having no remaining HP" right now (SEC_012 Cassian with the initiative, SOR_004 Chirrut outside the
        // regroup phase, LOF_043's marker) — read by SWUBotDamageKills (feature 'hpimmune', p66).
        'hpImmune' => function_exists('SWUImmuneToHpDefeat') && SWUImmuneToHpDefeat($obj),
        'ready' => intval($obj->Status ?? 0) === 1,            // Status: 1 = ready, 0 = exhausted
        'sentinel' => (bool)HasKeyword_Sentinel($obj), 'saboteur' => (bool)HasKeyword_Saboteur($obj),
        'overwhelm' => (bool)HasKeyword_Overwhelm($obj), 'grit' => (bool)HasKeyword_Grit($obj),
        'shields' => $shields, 'upgrades' => $upgrades, 'downgrades' => $downgrades, 'upgradeValue' => $upgradeValue,
        'cost' => intval(CardCost(strval($obj->CardID ?? ''))),
        'isLeader' => function_exists('IsLeaderUnit') && IsLeaderUnit($obj),
        // IC27_035 Yoda's mark: "Prevent all combat damage that would be dealt to and dealt by that unit for this phase" (feature 'yodamark').
        'combatImmune' => function_exists('_SWUIc27035Marked') && _SWUIc27035Marked($obj),
    ];
}

// Feature 'yodamark' (p81, Petranaki bug report P-66, game 14216: "enemy units swinging into a unit that can't take damage due to Yoda instead
// of damaging base"). A unit IC27_035 Yoda marked deals and takes no combat damage this phase, unless the damage is unpreventable (ASH_196).
// p80's Kylo swing credit made Gungi hit the marked Moisture Farmer for 0 instead of the base. Does $att's combat damage reach $def, and
// does $def's reach $att?
function SWUBotHitLands(array $att, array $def): bool {
    if (!function_exists('SWUBotFeatureOn') || !SWUBotFeatureOn('yodamark')) return true;
    $unprev = function_exists('_SWUDamageUnpreventable') && !empty($att['obj']) && _SWUDamageUnpreventable($att['obj']);
    return $unprev || (empty($def['combatImmune']) && empty($att['combatImmune']) && !_SWUBotYodaSelfMarks($att, $def));
}
function SWUBotCounterLands(array $att, array $def): bool {
    if (!function_exists('SWUBotFeatureOn') || !SWUBotFeatureOn('yodamark')) return true;
    $unprev = function_exists('_SWUDamageUnpreventable') && !empty($def['obj']) && _SWUDamageUnpreventable($def['obj']);
    return $unprev || (empty($def['combatImmune']) && empty($att['combatImmune']) && !_SWUBotYodaSelfMarks($att, $def));
}
// The ATTACKING Yoda's own On Attack, foreseen: into a unit whose strike-back would kill her, the bot marks that defender to live (P-66 R3/R4:
// Yoda into the Lightsaber Moisture Farmer, "dealt 0, took 0" both times) — so the attack lands nothing either way. Priced as that, the base wins.
function _SWUBotYodaSelfMarks(array $att, array $def): bool {
    if (strval($att['cardID'] ?? '') !== 'IC27_035' || empty($def['obj']) || (!empty($att['obj']) && LostAbilities($att['obj']))) return false;
    if (intval($att['shields'] ?? 0) > 0) return false;   // a Shield takes the strike-back: no need to mark the defender
    return SWUBotDamageKills($att, intval($def['defendPower'] ?? $def['power']));
}

// Feature 'kylohp' (p80, Petranaki bug report P-62, game 14175: "the bot doesn't prioritize hitting units … even though Kylo can have a
// unit swing for much more damage"). SKY_003 Kylo Ren – Force Majeure: front "Action [1 resource, Exhaust]: Attack with a unit. For this
// attack, it deals combat damage equal to its remaining HP instead of its power"; deployed "While a friendly unit is attacking, you may
// have it deal combat damage equal to its remaining HP instead of its power." The human's 1/7 Nala Se (+Kylo's Lightsaber) hit the bot's
// base for 9-10 every round while the bot read her as a 1-power body and raced. Does $obj swing for its remaining HP?
//   • deployed Kylo (not blanked): every unit its controller has;
//   • front-side Kylo: ONE unit a round — the controller's unit with the largest remaining-HP-over-power gain. Not gated on Kylo being
//     ready (he readies each regroup, and this read also prices next round's threat), only on a resource to pay the Action with.
// ENEMY units only (from the deciding bot's seat): an own Kylo is the bot PLAYING the card, a separate question. Memoised per controller.
function _SWUBotKyloHpSwings($obj): bool {
    $ctrl = intval($obj->Controller ?? 0);
    if ($ctrl <= 0) return false;
    $viewer = $GLOBALS['SWUBotViewerSeat'] ?? null;
    if ($viewer === null || intval($viewer) === $ctrl || !SWUIsEnemySeat(intval($viewer), $ctrl)) return false;
    $who = SWUBotMemo('kylohp|' . $ctrl, function () use ($ctrl) {
        if (_SWULeaderDeployed($ctrl, 'SKY_003')) {
            foreach (GetUnitsInPlay($ctrl) as $u)   // the deployed text lives on Kylo's unit: a blanked Kylo grants nothing
                if (empty($u->removed) && strval($u->CardID ?? '') === 'SKY_003') return LostAbilities($u) ? 0 : -1;
            return 0;
        }
        $ldr = SWUFindLeaderByCardID($ctrl, 'SKY_003');
        if ($ldr === null || !empty($ldr->Deployed) || (function_exists('_SWUBrainInvadersInPlay') && _SWUBrainInvadersInPlay())) return 0;
        if (SWUTotalPaymentCapacity($ctrl) < 1 && SWUResourceCount($ctrl) < 1) return 0;
        $best = 0; $bestGain = 0;
        foreach (GetUnitsInPlay($ctrl) as $u) {
            if (!empty($u->removed)) continue;
            $gain = (intval(ObjectCurrentHP($u)) - intval($u->Damage ?? 0)) - intval(ObjectCurrentPower($u));
            if ($gain > $bestGain) { $bestGain = $gain; $best = intval($u->UniqueID ?? 0); }
        }
        return $best;   // that unit's UID, or 0
    });
    return $who === -1 || ($who > 0 && $who === intval($obj->UniqueID ?? 0));
}

// Feature 'condemnfore' (p36): the attack power an ENEMY Condemn (SEC_038 — "On Attack: the defending player may disclose
// Vigilance Villainy. If they do, this unit gets -6/-0") is expected to take off $obj: 6 when its controller (the defender) can
// disclose, else 0. The defender itself (viewer seat) reads its own hand exactly; anyone else sees only its hand SIZE, and a
// player who cast Condemn plays Vigilance/Villainy, so a non-empty hand is assumed to disclose. Reprint_Cad vs Ninin 2026-10-04.
function _SWUBotCondemnExpected($obj): int {
    $host = intval($obj->Controller ?? 0);
    foreach (GetUpgradesOnUnit($obj) as $s) {
        if (strval($s->CardID ?? '') !== 'SEC_038') continue;
        // "The DEFENDING player" discloses — the Condemn's controller when it sits on an enemy (the usual case), else the opponent.
        $def = intval($s->Controller ?? ($s->Owner ?? 0));
        if ($def === 0 || $def === $host) $def = intval(SWUBotOpponents($host)[0] ?? 0);
        if ($def === 0) continue;
        $viewer = $GLOBALS['SWUBotViewerSeat'] ?? null;
        if ($viewer !== null && intval($viewer) === $def) {
            $can = function_exists('PlayerCanDisclose') && PlayerCanDisclose($def, ['Vigilance', 'Villainy']);
        } else {
            $can = count(array_filter(GetHand($def), fn($o) => $o !== null && empty($o->removed))) > 0;
        }
        return $can ? 6 : 0;
    }
    return 0;
}

function SWUBotUnits(int $seat): array {
    return SWUBotMemo("units|$seat", function () use ($seat) {
        $out = [];
        foreach (['Ground', 'Space'] as $arena) {
            foreach (GetUnitsInArena($seat, $arena) as $u) $out[] = SWUBotUnitView($u, $arena);
        }
        return $out;
    });
}

// An mzID in $seat's frame ("myGroundArena-0", "theirSpaceArena-1") → its view, or null if it is gone.
function SWUBotViewForMz(int $seat, string $mz): ?array {
    global $playerID;
    $saved = $playerID; $playerID = $seat;
    $o = GetZoneObject($mz);
    $playerID = $saved;
    if ($o === null || !is_object($o) || !empty($o->removed)) return null;
    // No view for an object without a Controller (hand, discard, leader…). A hand pick in a decision param
    // ('myHand-1') reached SWUBotUnitView, whose Raid read needs ->Controller → TypeError on every bot step:
    // bug #1127's freeze. Arena units and EffectStack entries (trigger-order picks) carry one and keep their view.
    if (!property_exists($o, 'Controller')) return null;
    return SWUBotUnitView($o, str_contains($mz, 'SpaceArena') ? 'Space' : (str_contains($mz, 'GroundArena') ? 'Ground' : ''));
}

// The arenas where $defSeat has a Sentinel — readiness ignored: an exhausted Sentinel still guards (CR 7.5.11).
// Reads only the keyword (the same HasKeyword_Sentinel() the unit view uses), not a full view per unit: a full
// view per enemy unit per attacker made SWUBotClock() quadratic — ~27 ms a call on a late-game board, which
// rule 4's lookahead leaves pay twice each (sweep run 3, 2026-09-13).
function _SWUBotSentinelArenas(int $defSeat): array {
    $out = ['Ground' => false, 'Space' => false];
    foreach (['Ground', 'Space'] as $arena) {
        foreach (GetUnitsInArena($defSeat, $arena) as $u) { if (HasKeyword_Sentinel($u)) { $out[$arena] = true; break; } }
    }
    return $out;
}

function SWUBotArenaHasSentinel(int $defSeat, string $arena): bool {
    return _SWUBotSentinelArenas($defSeat)[$arena] ?? false;
}

// Base damage $seat's units could deal to $defSeat's base: every unit (or only ready ones) whose arena has
// no enemy Sentinel, plus Saboteurs anywhere (CR 6.3.2b, 7.5.10).
function SWUBotBasePotential(int $seat, int $defSeat, bool $readyOnly): int {
    if (function_exists('SWUBotProposalOn') && SWUBotProposalOn('sentinelpot')) return _SWUBotBasePotentialThroughSentinels($seat, $defSeat, $readyOnly);
    $guarded = _SWUBotSentinelArenas($defSeat);
    $total = 0;
    foreach (SWUBotUnits($seat) as $v) {
        if ($readyOnly && !$v['ready']) continue;
        if (!$v['saboteur'] && ($guarded[$v['arena']] ?? false)) continue;
        $total += $v['attackPower'];
    }
    return $total;
}

// PROPOSAL 'sentinelpot' (default OFF). Loss mining 2026-09-19: the model above treats ONE Sentinel as blocking its
// whole arena, but a Sentinel only redirects attacks while it is in play (CR 7.5.11) — once it is defeated the rest
// of the arena's attackers reach the base. Seen in a lost game: at 19 HP, facing 7+7+2 on the ground, rule 4 played a
// 3-HP Sentinel "to break lethal" instead of Lost and Forgotten, and took 15 next round.
// Per arena: Saboteurs ignore Sentinels and always count. The rest are spent, smallest first, on the defender's
// Sentinels, easiest first — one attack per Shield (a Shield prevents a whole instance, CR 3.7.6), then enough power
// to cover remaining HP (no Overwhelm carry). Attackers left over reach the base. Greedy, deterministic.
function _SWUBotBasePotentialThroughSentinels(int $seat, int $defSeat, bool $readyOnly): int {
    $total = 0;
    $defenders = SWUBotUnits($defSeat);
    foreach (['Ground', 'Space'] as $arena) {
        $att = [];
        foreach (SWUBotUnits($seat) as $v) {
            if ($v['arena'] !== $arena || ($readyOnly && !$v['ready'])) continue;
            if ($v['saboteur']) { $total += $v['attackPower']; continue; }
            $att[] = intval($v['attackPower']);
        }
        sort($att);
        $sent = array_values(array_filter($defenders, fn($d) => $d['arena'] === $arena && $d['sentinel']));
        usort($sent, fn($a, $b) => [$a['shields'], $a['remaining']] <=> [$b['shields'], $b['remaining']]);
        foreach ($sent as $d) {
            for ($i = 0; $i < intval($d['shields']) && !empty($att); $i++) array_shift($att);   // pop the Shields
            $need = max(1, intval($d['remaining']));
            while ($need > 0 && !empty($att)) $need -= array_shift($att);
            if ($need > 0) { $att = []; break; }   // this Sentinel survives: nothing else in the arena gets through
        }
        $total += array_sum($att);
    }
    return $total;
}

// ── THREAT = base damage a unit can deal ─────────────────────────────────────────────────────────────
// Owner ruling 2026-09-18: judge removal and wipes by the BASE DAMAGE THEY PREVENT, not by what the target
// costs — "if it's not really considered a bomb, it can still use removal if that would be the best way to
// mitigate damage to base", and "paying 7 to only wipe Boba Fett on a 4+ cost ship is the only play to mitigate
// 8+ damage". Same Sentinel/Saboteur rules as SWUBotBasePotential below (CR 6.3.2b, 7.5.10): a unit facing my
// Sentinel in its arena cannot reach my base, unless it has Saboteur.
function SWUBotUnitBaseThreat(int $defSeat, array $v): int {
    $guarded = _SWUBotSentinelArenas($defSeat);
    $own = (!$v['saboteur'] && ($guarded[$v['arena']] ?? false)) ? 0 : intval($v['attackPower']);
    return $own + ((function_exists('SWUBotFeatureOn') && SWUBotFeatureOn('aurathreat')) ? _SWUBotAuraGrantedPower($v) : 0)
                + ((function_exists('SWUBotProposalOn') && SWUBotProposalOn('indirectthreat')) ? _SWUBotOnAttackPlayerDamage($v) : 0);
}

// '@try-indirectthreat' (2026-10-07 gap screen): the damage a unit's printed On Attack deals the defending player — "Deal N indirect damage
// to the defending player" (TIE Bomber JTL_237: 3) or "Deal N damage to (a|the defending player's) base". It lands whatever the attack is
// forced into, so a Sentinel does not stop it (Krennic vs Boba Blue: a 0-power Bomber read as no threat; diagnosis .claude/tmp/diag_boba).
function _SWUBotOnAttackPlayerDamage(array $v): int {
    static $parsed = [];
    $cid = strval($v['cardID']);
    if (!array_key_exists($cid, $parsed)) {
        $t = strval(CardText($cid));
        $parsed[$cid] = preg_match("/On Attack:[^.]*?Deal (\d+) indirect damage to the defending player/i", $t, $m)
            || preg_match("/On Attack:[^.]*?Deal (\d+) damage to (?:a|the defending player's|each enemy) base/i", $t, $m) ? intval($m[1]) : 0;
    }
    return $parsed[$cid];
}

// Feature 'aurathreat' (p28, shipped 2026-10-03; @no-aurathreat) — owner ruling 4 (2026-09-22): a unit's threat includes the damage it GRANTS
// its allies. Victor Leader ("each other friendly space unit gets +1/+1") with four other ships threatens its own 2
// plus 4 more — removing it mitigates 6, where the 5/6 Stolen AT-Hauler mitigates 5. Read from printed text:
// "Each other friendly [space|ground ]unit gets +N/…" × the other friendly units it reaches.
function _SWUBotAuraGrantedPower(array $v): int {
    static $parsed = [];
    $cid = strval($v['cardID']);
    if (!array_key_exists($cid, $parsed)) {
        $parsed[$cid] = preg_match('/Each other friendly (space |ground )?unit gets \+(\d+)\/[+-]?\d+/i', strval(CardText($cid)), $m)
            ? [trim(strtolower($m[1])), intval($m[2])] : null;
    }
    if ($parsed[$cid] === null) return 0;
    [$arena, $n] = $parsed[$cid];
    $others = 0;
    foreach (SWUBotUnits(intval($v['controller'])) as $u) {
        if ($u['uid'] === $v['uid']) continue;
        if ($arena === '' || strtolower($u['arena']) === $arena) $others++;
    }
    return $n * $others;
}

// 2026-10-10 human-game screen, proposal 'fatiguewin' (+ fatiguehorizon3/8). Deck-out damage a player will take at upcoming
// regroups: CR §6.1 deals 3 damage per card they cannot draw, and a regroup draws 2. Projected over horizon/2 regroups — the window
// IS the horizon: a deck larger than the horizon cannot run dry inside it, so it contributes 0 with no separate gate (a mutation
// check proved an explicit "deck > horizon" early return was dead code).
function SWUBotFatigueDamageSoon(int $defSeat): int {
    $h = SWUBotFatigueHorizon();
    $live = count(array_filter(GetDeck($defSeat), fn($o) => $o !== null && empty($o->removed)));
    $regroups = max(1, intdiv($h + 1, 2));   // horizon is in cards, 2 drawn per regroup: 3->2, 5->3, 8->4 regroups projected
    $dmg = 0; $deck = $live;
    for ($r = 0; $r < $regroups; $r++) { $dmg += 3 * max(0, 2 - $deck); $deck = max(0, $deck - 2); }
    return $dmg;
}

// 2026-10-10 human-game screen, proposal 'healrace'. A seat's recurring base-heal (Restore N: "When this unit attacks, heal N
// damage from your base") makes its base effectively tankier in a race — the owner out-races aggro with Chimaera/Owen Lars
// heal, and the bot "cannot close against a healing deck". Summed over the seat's units.
function _SWUBotRecurringBaseHeal(int $seat): int {
    static $parsed = [];
    $total = 0;
    foreach (SWUBotUnits($seat) as $v) {
        $cid = strval($v['cardID']);
        if (!array_key_exists($cid, $parsed)) $parsed[$cid] = preg_match('/\bRestore (\d+)\b/i', strval(CardText($cid)), $m) ? intval($m[1]) : 0;
        $total += $parsed[$cid];
    }
    return $total;
}

// $defSeat's base HP as the race/lethal math should see it: their printed remaining HP, less the deck-out damage they are
// about to take (proposal 'fatiguewin'), plus the base they will heal back over a short race (proposal 'healrace', ~2 race
// rounds of Restore). Never drops below 1 from fatigue alone — deck-out is a separate loss the engine applies.
function SWUBotEffectiveBaseHp(int $defSeat): int {
    $hp = SWUBaseRemainingHp($defSeat);
    if (function_exists('SWUBotFatigueOn') && SWUBotFatigueOn()) $hp = max(1, $hp - SWUBotFatigueDamageSoon($defSeat));
    if (function_exists('SWUBotProposalOn') && SWUBotProposalOn('healrace')) $hp += 2 * _SWUBotRecurringBaseHeal($defSeat);
    return $hp;
}

// Rounds for $seat's board to reduce $defSeat's base to 0. Counts exhausted units: everything readies at
// the regroup (CR 5.5.1d).
function SWUBotClock(int $seat, int $defSeat): int {
    $pot = SWUBotBasePotential($seat, $defSeat, false);
    if ($pot <= 0) return SWU_BOT_NO_CLOCK;
    return max(1, intdiv(SWUBotEffectiveBaseHp($defSeat) + $pot - 1, $pot));
}

// THE DAMAGE BUDGET (proposal 'dmgbudget', BotFeatures.php). Owner ruling 2026-09-18: "control wants to minimize
// damage to below 50-60% of their base total by the 6R/7R turn. if they keep it below 40% then they are performing
// really well." Round N carries N+1 resources (2 starting + 1 per regroup, CR 5.4), so "the 6R/7R turn" is round
// 5-6. A linear pace of 10% of base HP per round reaches 50% at round 5 and is capped at 55% — the middle of the
// owner's 50-60% band — from round 6 on, so a seat at 70% on round 8 is still over budget.
const SWU_BOT_DMG_BUDGET_PER_ROUND = 0.10;
const SWU_BOT_DMG_BUDGET_CAP = 0.55;

// Fraction of $seat's base total already taken as damage, 0..1.
function SWUBotBaseDamageFraction(int $seat): float {
    $b = GetBase($seat);
    if (empty($b) || !empty($b[0]->removed)) return 0.0;
    $hp = SWUBaseMaxHp($b[0]->CardID);
    return $hp > 0 ? min(1.0, intval($b[0]->Damage ?? 0) / $hp) : 0.0;
}

// Is $seat taking damage faster than the owner's pace for this round?
function SWUBotOverDamageBudget(int $seat): bool {
    $round = max(1, intval(GetTurnNumber()));
    $budget = min(SWU_BOT_DMG_BUDGET_CAP, SWU_BOT_DMG_BUDGET_PER_ROUND * $round);
    return SWUBotBaseDamageFraction($seat) > $budget;
}

function SWUBotLethalNow(int $seat, int $defSeat): bool {
    return SWUBotBasePotential($seat, $defSeat, true) >= SWUBaseRemainingHp($defSeat);
}

// Feature 'lethalrace' (p34): SWUBotLethalNow sums every ready attacker, but SWU alternates actions — a lethal that needs K
// attacks hands the defender K-1 actions in between. Unsafe when their K-1 biggest ready attackers that reach my base (my
// Sentinels guard an arena, Saboteur ignores them) deal my base's remaining HP. K counts my base-reaching attackers biggest
// first. Burn, readying and new units are not modelled. Sweep evidence: .claude/tmp/hemlock/hv4 (80 of 84 such games lost).
function SWUBotLethalRaceSafe(int $seat, int $defSeat): bool {
    $reach = function (int $att, int $def): array {
        $guarded = _SWUBotSentinelArenas($def); $p = [];
        foreach (SWUBotUnits($att) as $v) {
            if ($v['ready'] && ($v['saboteur'] || !($guarded[$v['arena']] ?? false))) $p[] = intval($v['attackPower']);
        }
        rsort($p);
        return $p;
    };
    $need = SWUBaseRemainingHp($defSeat); $k = 0;
    foreach ($reach($seat, $defSeat) as $pow) { if ($need <= 0) break; $need -= $pow; $k++; }
    return array_sum(array_slice($reach($defSeat, $seat), 0, max(0, $k - 1))) < SWUBaseRemainingHp($seat);
}

function SWUBotLethalNextRound(int $seat, int $defSeat): bool {
    return SWUBotBasePotential($seat, $defSeat, false) >= SWUBotEffectiveBaseHp($defSeat);
}

// Normal's clock test (spec Section 2): race when my clock is 3 or less AND faster than theirs; on a tie
// the initiative holder swings first, so they win the race. The counter reads "P{n}_UNCLAIMED" or
// "P{n}_CLAIMED" (SWUTakeInitiative); either way P{n} holds it.
function SWUBotIsRacing(int $seat, int $defSeat): bool {
    return SWUBotMemo("racing|$seat|$defSeat", fn() => _SWUBotIsRacingNow($seat, $defSeat));   // per-decision memo
}
function _SWUBotIsRacingNow(int $seat, int $defSeat): bool {
    // Feature 'actionclock' (p37): inside the race window, who wins is decided in ACTIONS (see _SWUBotActionRaceWins). The unit views
    // are built ONCE: the round clock is the sum of the same attack lists (as SWUBotClock / SWUBotBasePotential count them), so the
    // simulation costs no extra views — computing both separately made every game ~21% slower (measured 2026-10-05). The
    // 'sentinelpot' proposal counts the clock differently, so under it the old path runs.
    if (function_exists('SWUBotFeatureOn') && SWUBotFeatureOn('actionclock') && !(function_exists('SWUBotProposalOn') && SWUBotProposalOn('sentinelpot'))) {
        $a = _SWUBotRaceAttacks($seat, $defSeat); $b = _SWUBotRaceAttacks($defSeat, $seat);
        $clock = fn(array $att, int $hp) => array_sum($att) <= 0 ? SWU_BOT_NO_CLOCK : max(1, intdiv($hp + array_sum($att) - 1, array_sum($att)));
        $hm = SWUBaseRemainingHp($seat); $ht = SWUBaseRemainingHp($defSeat);
        $mine = $clock($a, $ht);
        if ($mine > 3) return false;
        $meFirst = str_starts_with(strval(GetInitiativeCounter() ?? ''), 'P' . $seat . '_');
        if (($won = _SWUBotActionRaceSim($a, $b, $hm, $ht, $meFirst)) !== null) return $won;
        $theirs = $clock($b, $hm);
        if ($mine !== $theirs) return $mine < $theirs;
        return $meFirst;
    }
    $mine = SWUBotClock($seat, $defSeat);
    $theirs = SWUBotClock($defSeat, $seat);
    if ($mine > 3) return false;
    if ($mine !== $theirs) return $mine < $theirs;
    return str_starts_with(strval(GetInitiativeCounter() ?? ''), 'P' . $seat . '_');
}

// Feature 'actionclock' (p37) — owner 2026-10-04 (Ahsoka Yellow lost to Han Solo JTL Red): "they can do more damage per action even
// if we have more damage available. we have to take more actions to deal all our damage." SWUBotClock divides HP by SUMMED power, so
// a wide board and a tall one with equal totals tie — but SWU alternates actions. Measured first: on 22,868 race decisions the two
// verdicts disagree 7.9% of the time, and there the action verdict named the eventual winner 79% of the time (round verdict 21%)
// — docs/superpowers/research/2026-09-premier-meta/2026-10-05_action_clock.md. Owner chose a shipped feature (option A).
// Each side's attacks that reach the other base (every unit, as SWUBotClock counts them; a Sentinel guards its arena, Saboteur
// ignores it), largest first.
function _SWUBotRaceAttacks(int $att, int $def): array {
    $guarded = _SWUBotSentinelArenas($def); $p = [];
    foreach (SWUBotUnits($att) as $v) {
        if (intval($v['attackPower']) > 0 && ($v['saboteur'] || !($guarded[$v['arena']] ?? false))) $p[] = intval($v['attackPower']);
    }
    rsort($p);
    return $p;
}
// Does $seat empty $def's base first? A static board: every unit attacks once a round, largest first, the sides ALTERNATE, the
// initiative holder first. null when neither base falls within 30 rounds (the round verdict decides).
function _SWUBotActionRaceWins(int $seat, int $def): ?bool {
    return _SWUBotActionRaceSim(_SWUBotRaceAttacks($seat, $def), _SWUBotRaceAttacks($def, $seat), SWUBaseRemainingHp($seat),
        SWUBaseRemainingHp($def), str_starts_with(strval(GetInitiativeCounter() ?? ''), 'P' . $seat . '_'));
}
// The race itself, on attack lists already built (largest first): $hm my base HP, $ht theirs.
function _SWUBotActionRaceSim(array $mine, array $theirs, int $hm, int $ht, bool $meFirst): ?bool {
    if (empty($mine) && empty($theirs)) return null;
    for ($r = 0; $r < 30; $r++) {
        $a = $mine; $b = $theirs; $myTurn = $meFirst;
        while (!empty($a) || !empty($b)) {
            if ($myTurn && !empty($a)) $ht -= array_shift($a);
            elseif (!$myTurn && !empty($b)) $hm -= array_shift($b);
            if ($ht <= 0) return true;
            if ($hm <= 0) return false;
            $myTurn = !$myTurn;
        }
    }
    return null;
}

// Rule 5's "stabilises" (spec Section 2): after the wipe the opponent's clock is at least 3 rounds AND longer
// than before. SWU_BOT_NO_CLOCK (no reachable damage) is the longest clock there is.
function SWUBotStabilises(int $clockBefore, int $clockAfter): bool {
    return $clockAfter >= 3 && $clockAfter > $clockBefore;
}

// Does $amount damage (or an HP shrink of $amount) defeat unit view $v? It reaches its remaining HP — unless the unit "isn't
// defeated by having no remaining HP" (view 'hpImmune'). Feature 'hpimmune' (p66, Discord 2026-10-25: "3 different units get
// sacked into a Cassian that already had lethal damage on him, but the Cassian had initiative so it didn't matter" — every
// attack on a lethal-damaged SEC_012 read as a kill, so a unit that died to his counter-damage scored as a TRADE). Every "this
// damage kills it" check in the bot goes through here; a view built by hand without 'hpImmune' keeps the plain comparison.
function SWUBotDamageKills(array $v, int $amount): bool {
    if ($amount < intval($v['remaining'] ?? 0)) return false;
    if (empty($v['hpImmune']) || !function_exists('SWUBotFeatureOn') || !SWUBotFeatureOn('hpimmune')) return true;
    if (function_exists('_SWUBotFired')) _SWUBotFired('hpimmune', intval($GLOBALS['SWUBotViewerSeat'] ?? 0));   // the verdict it overturned
    return false;
}

// Combat arithmetic for $att attacking $def (CR 6.3.4-5): simultaneous damage, a Shield prevents one
// instance (CR 3.7.6), Saboteur defeats the defender's Shields On Attack (CR 7.5.10), Grit's bonus from
// NEW damage does not apply this combat (CR 7.5.6c) — ObjectCurrentPower already counts existing damage.
function SWUBotCombatOutcome(array $att, array $def): string {
    $defShielded = $def['shields'] > 0 && !$att['saboteur'];
    $attShielded = $att['shields'] > 0;
    $kills = !$defShielded && SWUBotHitLands($att, $def) && SWUBotDamageKills($def, intval($att['attackPower']));   // HitLands: 'yodamark' (p81)
    $dies  = !$attShielded && SWUBotCounterLands($att, $def) && SWUBotDamageKills($att, intval($def['defendPower'] ?? $def['power']));   // defendPower: 'kylohp' (p80)
    if ($kills && !$dies) return 'kill-survive';
    if ($kills && $dies)  return 'trade';
    if (!$kills && !$dies) return 'bounce';
    return 'die';
}

// Feature 'phaseexpiry' (p41): the HP $obj loses when its "for this phase" stat effects expire at the phase end — the net of
// its phase- and attack-duration STAT_BUFF/STAT_DEBUFF HP (a round- or perm-duration one survives the expiry). Never negative:
// a debuff that expires gives HP back, which kills nothing. Ninin vs Wicket Green R4: C-3PO's +2/+2 on Cassian = 2.
function _SWUBotPhaseExpiryHp($obj): int {
    if ($obj === null || !function_exists('SWUParsedTurnEffects')) return 0;
    $net = 0;
    foreach (SWUParsedTurnEffects($obj) as $e) {
        if ($e['duration'] !== SWU_DUR_PHASE && $e['duration'] !== SWU_DUR_ATTACK) continue;
        if ($e['kind'] === 'STAT_BUFF')   $net += intval($e['params'][1] ?? 0);
        if ($e['kind'] === 'STAT_DEBUFF') $net -= intval($e['params'][1] ?? 0);
    }
    return max(0, $net);
}

// Feature 'phaseexpiry' (p41): SWUBotCombatOutcome, then the deaths the phase end adds — a unit whose damage reaches its HP
// once its phase buff expires dies then. Returns [outcome, lateKill]: lateKill = the defender dies only at the phase end (no
// Overwhelm excess, no Sentinel breach this phase, and an answer — a heal, a bounce — could still save it).
function _SWUBotPhaseExpiryOutcome(array $att, array $def, string $out): array {
    $kills = $out === 'kill-survive' || $out === 'trade';
    $dies  = $out === 'trade' || $out === 'die';
    $late = false;
    if (!$kills && !($def['shields'] > 0 && !$att['saboteur'])) {
        $exp = _SWUBotPhaseExpiryHp($def['obj'] ?? null);
        if ($exp > 0 && SWUBotDamageKills(['remaining' => $def['remaining'] - $exp] + $def, intval($att['attackPower']))) { $kills = true; $late = true; }
    }
    if (!$dies && $att['shields'] <= 0) {
        $exp = _SWUBotPhaseExpiryHp($att['obj'] ?? null);
        if ($exp > 0 && SWUBotDamageKills(['remaining' => $att['remaining'] - $exp] + $att, intval($def['defendPower'] ?? $def['power']))) $dies = true;
    }
    return [$kills ? ($dies ? 'trade' : 'kill-survive') : ($dies ? 'die' : 'bounce'), $late];
}

// True when $att has Overwhelm and its hit defeats $def, so excess damage reaches the base (CR 7.5.7;
// a Shield stops both the kill and the excess, 7.5.7e).
function SWUBotOverwhelmKills(array $att, array $def): bool {
    if (!$att['overwhelm']) return false;
    $defShielded = $def['shields'] > 0 && !$att['saboteur'];
    return !$defShielded && SWUBotDamageKills($def, intval($att['attackPower']));   // no defeat → no excess (Cassian ruling 10/31/2025)
}

// What a unit is worth to remove or lose: its printed cost plus what dies with it — upgrades and tokens
// are defeated when the unit leaves play (CR 1.5.5d, 3.6.11). The guide "removal value counts everything
// that goes with the unit".
// Feature 'defeatimmune' (p36): a DEFEAT effect of mine fizzles on this enemy unit — it "can't be defeated by enemy card abilities"
// (SWUAvoidsDefeat: Chewbacca, alone or as a Pilot, Shadowed Intentions, Rey…). Weakness / damage (state-based 0 HP) and a
// take-control-then-defeat still answer it. Reprint_Cad vs Ninin 2026-10-04: Chewbacca piloted the Sheathipede.
function SWUBotDefeatFizzles(array $v): bool {
    return function_exists('SWUBotFeatureOn') && SWUBotFeatureOn('defeatimmune') && isset($v['obj'])
        && function_exists('SWUAvoidsDefeat') && SWUAvoidsDefeat($v['obj']);
}

function SWUBotUnitValue(array $v): float {
    // Feature 'lockpiece' (p35): a unit whose name-lock holds a card in its victim's hand is worth more dead.
    $lock = SWUBotLockPremium($v) + _SWUBotPilotHostPremium($v);
    if (function_exists('SWUBotProposalOn') && (SWUBotProposalOn('unitvalue') || SWUBotProposalOn('unitvalue2'))) return SWUBotUnitValueV2($v) + $lock;
    // 'aurathreat': what the unit grants its allies is worth removing too — one point of granted power per point.
    if (function_exists('SWUBotFeatureOn') && SWUBotFeatureOn('aurathreat')) return _SWUBotUnitValueV1($v) + _SWUBotAuraGrantedPower($v) + $lock;
    return _SWUBotUnitValueV1($v) + $lock;
}

// ── Feature 'lockpiece' (p35) — the unit that locks my bomb ──────────────────────────────────────
// Ninin vs Luke (ASH) Data Vault, 2026-10-04: SEC_046 Galen Erso named Chimaera (it "loses all abilities") and ASH_077 Ryder
// Azadi named Pre Vizsla (it "can't be played"); Ninin killed Galen and Chimaera came down whole. The engine stores the locks
// as global effects keyed by the naming unit's UID: SWU_GALEN|uid|Title (SEC_046) and SWU_NAMEBLOCK|uid|Title (SOR_062
// Regional Governor, ASH_077 Ryder Azadi), titles with spaces as underscores.
// What it is worth: the locked card's printed cost, in the victim's HAND only (owner: "this way i can still play the bomb same
// round") — half for any kill, all of it for a free kill that leaves the card castable this round (_SWUBotLockFreeKillExtra).
// ⚠ VIEWER: only the locked seat may price it. The lock's own controller valuing its Galen would otherwise read the opponent's
// hand. SWUBotHeuristicChoose sets SWUBotViewerSeat; unset (a direct call from a tool or test) counts as the victim's view.
function _SWUBotLockTitles(array $v): array {
    $uid = intval($v['uid'] ?? 0);
    if ($uid === 0 || !function_exists('GetGlobalEffects')) return [];
    $out = [];
    foreach (array_merge([intval($v['controller'])], SWUBotOpponents(intval($v['controller']))) as $s) {
        foreach (GetGlobalEffects($s) as $e) {
            $p = explode('|', strval($e->CardID ?? ''));
            if (count($p) === 3 && in_array($p[0], ['SWU_GALEN', 'SWU_NAMEBLOCK'], true) && intval($p[1]) === $uid) $out[] = $p[2];
        }
    }
    return $out;
}

// The best card $v locks in a victim's hand: ['cost' => printed, 'play' => play cost, 'seat' => victim], or null.
function _SWUBotLockBomb(array $v): ?array {
    if (!function_exists('SWUBotFeatureOn') || !SWUBotFeatureOn('lockpiece') || $v['isLeader']) return null;
    $titles = _SWUBotLockTitles($v);
    if (empty($titles)) return null;
    $viewer = $GLOBALS['SWUBotViewerSeat'] ?? null;
    $best = null;
    foreach (SWUBotOpponents(intval($v['controller'])) as $victim) {
        if ($viewer !== null && intval($viewer) !== intval($victim)) continue;
        foreach (GetHand($victim) as $o) {
            if ($o === null || !empty($o->removed)) continue;
            $cid = strval($o->CardID ?? '');
            if (!in_array(str_replace(' ', '_', strval(CardTitle($cid))), $titles, true)) continue;
            $c = intval(CardCost($cid));
            if ($best === null || $c > $best['cost']) $best = ['cost' => $c, 'play' => intval(SWUComputePlayCost($victim, $o)), 'seat' => intval($victim)];
        }
    }
    return $best;
}

function SWUBotLockPremium(array $v): float {
    $b = _SWUBotLockBomb($v);
    return $b === null ? 0.0 : 0.5 * $b['cost'];
}

// '@try-pilothost' (2026-10-07 gap screen): an enemy Vehicle with no Pilot is worth more dead while that side's pilot LEADER can land on it —
// undeployed, Epic Action unused, within one resource of its threshold ("Deploy this leader as an upgrade on a friendly Vehicle"; Boba Fett
// JTL_009 piloted a ship in 80/80 Krennic Blue losses, and a leader unit is out of reach of most removal). The +4/+4-ish a pilot brings,
// split over the hosts it could pick. Priced from the OPPONENT's view only: the host's controller (viewer seat) adds nothing.
const SWU_BOT_PILOT_HOST_PREMIUM = 4.0;
function _SWUBotPilotHostPremium(array $v): float {
    if (!function_exists('SWUBotProposalOn') || !SWUBotProposalOn('pilothost')) return 0.0;
    $host = intval($v['controller']);
    $viewer = $GLOBALS['SWUBotViewerSeat'] ?? null;
    if ($viewer !== null && intval($viewer) === $host) return 0.0;
    if (!_SWUBotIsPilotlessVehicle($v)) return 0.0;
    $ready = false;
    foreach (GetLeader($host) as $l) {
        if ($l === null || !empty($l->removed) || (!empty($l->Deployed) && strval($l->Deployed) !== 'false')) continue;
        if (!empty($l->EpicActionUsed) && strval($l->EpicActionUsed) !== 'false') continue;
        if (!preg_match('/Deploy this leader as an upgrade on a friendly Vehicle/i', strval(CardText(strval($l->CardID ?? ''))))) continue;
        if (SWUResourceCount($host) + 1 >= _SWUBotLeaderThreshold($host, $l)) $ready = true;
    }
    if (!$ready) return 0.0;
    $hosts = count(array_filter(SWUBotUnits($host), '_SWUBotIsPilotlessVehicle'));
    return SWU_BOT_PILOT_HOST_PREMIUM / max(1, $hosts);
}
function _SWUBotIsPilotlessVehicle(array $v): bool {
    if (!str_contains(strval(CardTrait($v['cardID']) ?? ''), 'Vehicle')) return false;
    foreach (GetUpgradesOnUnit($v['obj']) as $s) if (str_contains(strval(CardTrait(strval($s->CardID ?? '')) ?? ''), 'Pilot')) return false;
    return true;
}

// The other half, for a kill that spends no resources (an attack) while the locked card is castable this round afterwards.
function _SWUBotLockFreeKillExtra(array $v): float {
    $b = _SWUBotLockBomb($v);
    return ($b !== null && SWUTotalPaymentCapacity($b['seat']) >= $b['play']) ? 0.5 * $b['cost'] : 0.0;
}

// The attachments that ADD to a unit's value: every subcard but its downgrades (feature 'weakness'). A Weakness's -1/-1
// is already in power/HP; counting it as a premium priced a Weakened unit above a healthy copy.
function _SWUBotValuedUpgrades(array $v): int {
    $n = intval($v['upgrades']);
    if (function_exists('SWUBotFeatureOn') && SWUBotFeatureOn('weakness')) $n -= intval($v['downgrades'] ?? 0);
    return max(0, $n);
}

function _SWUBotUnitValueV1(array $v): float {
    $cost = floatval($v['cost']);
    // A token has no printed cost; value it by its body (feature 'targeting', diagnosis 2026-09-14: a TIE token was
    // worth 0, so a ping that could defeat it hit a 4/5 instead).
    if ($cost <= 0 && function_exists('SWUBotFeatureOn') && SWUBotFeatureOn('targeting')) $cost = (floatval($v['power']) + floatval($v['hp'])) / 2.0;
    // 'upgradecost' (p36): each attachment at its card's worth (SWUBotUnitView 'upgradeValue') instead of a flat 1.
    $ups = (function_exists('SWUBotFeatureOn') && SWUBotFeatureOn('upgradecost') && isset($v['upgradeValue'])) ? floatval($v['upgradeValue']) : floatval(_SWUBotValuedUpgrades($v));
    return $cost + $ups + 0.5 * floatval($v['shields']);
}

// PROPOSAL 'unitvalue' (default OFF) — THE VALUE ALGORITHM. Owner ruling 2026-09-19: "look at stats first (power
// being a little more valuable than hp), whether or not it is a saboteur or sentinel, whether or not it has upgrades
// like shields or equipment … also consider when defeated effects. For example, Loth Cat when defeated exhausts a
// ground unit, so it is more valuable to kill it when it's my last ground unit attacking into it."
// Same SCALE as the cost-based value it replaces (so every weight that multiplies it keeps its meaning): the stat
// weights are the game's own pricing, fitted over the pool's 107 vanilla units — cost ≈ 0.584·power + 0.409·HP − 0.68
// (rmse 0.49) — so power IS worth ~1.4× HP, as ruled. Keyword premiums are the mean cost residual of units whose only
// text is that keyword (Sentinel +1.05 n=45, Restore +0.92, Grit +0.84, Raid +0.81, Overwhelm +0.31, Saboteur +0.28);
// Ambush/Hidden/Shielded are play-time only and are NOT counted — the Shield TOKENS a unit actually has are (+0.67
// each, the Shielded residual). Current power (upgrades included) and REMAINING HP. Each non-Shield upgrade adds
// 0.5: its stats are already in power/HP, but the card dies with the unit.
// When Defeated: what the ability would do for its controller RIGHT NOW is subtracted (the kill is worth less), or
// added when it hurts its controller (Savage Opress). See _SWUBotWhenDefeatedPayout.
const SWU_BOT_UV_POWER = 0.584;
const SWU_BOT_UV_HP = 0.409;
const SWU_BOT_UV_BASE = -0.676;
const SWU_BOT_UV_SHIELD = 0.67;
const SWU_BOT_UV_UPGRADE = 0.5;
const SWU_BOT_UV_KEYWORDS = ['sentinel' => 1.05, 'restore' => 0.92, 'grit' => 0.84, 'raid' => 0.81, 'overwhelm' => 0.31, 'saboteur' => 0.28];

function _SWUBotUnitStatsValue(array $v): float {
    $val = max(0.5, SWU_BOT_UV_POWER * floatval($v['power']) + SWU_BOT_UV_HP * max(0, floatval($v['remaining'])) + SWU_BOT_UV_BASE);
    foreach (['sentinel', 'grit', 'overwhelm', 'saboteur'] as $k) { if (!empty($v[$k])) $val += SWU_BOT_UV_KEYWORDS[$k]; }
    if (intval($v['attackPower']) > intval($v['power'])) $val += SWU_BOT_UV_KEYWORDS['raid'];
    if (isset($v['obj']) && function_exists('HasKeyword_Restore') && HasKeyword_Restore($v['obj'])) $val += SWU_BOT_UV_KEYWORDS['restore'];
    return $val + SWU_BOT_UV_SHIELD * intval($v['shields']) + SWU_BOT_UV_UPGRADE * max(0, _SWUBotValuedUpgrades($v) - intval($v['shields']));
}

function SWUBotUnitValueV2(array $v): float {
    return max(0.2, _SWUBotUnitStatsValue($v) + _SWUBotAbilityPremium($v) - _SWUBotWhenDefeatedPayout($v));
}

// PROPOSAL 'unitvalue2' (default OFF) — 'unitvalue' RESCALED. Measured 2026-09-19: 'unitvalue' changed half of all
// games and trended DOWN (−50 / 3,780, p .076). Hypothesis: pricing a unit by its BODY alone loses what the designers
// charged for its TEXT, so every ability unit is undervalued against the cost-based scale the kill/loss weights were
// tuned on (a 4-cost 3/3 with a strong ability priced 2.3 instead of 4), which shifts every trade and every removal
// target. The premium restores exactly that, from PRINTED stats: cost − the fitted price of its body, never negative.
// Keywords are already priced above, so a unit whose only text is keywords gets ~0 here; it is the non-keyword text
// that this pays for. 'unitvalue' keeps its measured behaviour (premium 0) so its −50 stays reproducible.
function _SWUBotAbilityPremium(array $v): float {
    if (!SWUBotProposalOn('unitvalue2')) return 0.0;
    static $cache = [];
    $cid = strval($v['cardID']);
    if (!array_key_exists($cid, $cache)) {
        $cost = floatval(CardCost($cid));
        $body = SWU_BOT_UV_POWER * floatval(CardPower($cid)) + SWU_BOT_UV_HP * floatval(CardHp($cid)) + SWU_BOT_UV_BASE;
        $cache[$cid] = $cost > 0 ? max(0.0, $cost - $body) : 0.0;   // a token (no printed cost) gets nothing
    }
    return $cache[$cid];
}

// What $v's printed When Defeated ability would give its CONTROLLER against the current board, in unit-value units
// (≈ resources). Positive = it pays them back (killing it is worth less); negative = it hurts them. The clause is
// sorted into categories by its printed words (148 distinct clauses in the pool, 2026-09-19); the board decides
// how much each is worth now. Unrecognised clauses get a small default.
//   exhaust a unit  — worth ~1 only while the OTHER side has 2+ ready units in that arena: with one ready unit left,
//                     that unit is almost always the attacker, exhausted by its own attack (owner's Loth-Cat case).
//   damage a unit   — the best other-side unit it would defeat (its stats value), else 0.3 per point.
//   damage a base   — 0.5 per point; "your base" is the controller's own — negative.
//   -N/-N           — as damage N.   tokens: 1 each.   draw: 1 per card.   heal: 0.3 per point.
//   comes back      — return to hand / resource it / play it again: 1.5.   ready a unit: 0.8.
//   give a token    — 0.6.   defeat a unit: 1.5.   the opponent gains (Credits, a resource): −0.5.
function _SWUBotWhenDefeatedPayout(array $v): float {
    static $clauses = [];
    $cid = strval($v['cardID']);
    if (!array_key_exists($cid, $clauses)) {
        $clauses[$cid] = preg_match('/When (?:Played ?\/ ?)?Defeated:\s*([^\n]*)/i', strval(CardText($cid)), $m) ? $m[1] : '';
    }
    $t = $clauses[$cid];
    if ($t === '') return 0.0;
    $arena = preg_match('/\bspace unit/i', $t) ? 'Space' : (preg_match('/\bground unit/i', $t) ? 'Ground' : '');
    $theirs = array_values(array_filter(SWUBotEnemyUnits(intval($v['controller'])), fn($u) => $arena === '' || $u['arena'] === $arena));
    $pay = 0.0; $hit = false;
    if (preg_match('/\bexhaust (a|an|each|up to \w+)\b[^.]*unit/i', $t)) {
        $hit = true;
        $pay += count(array_filter($theirs, fn($u) => $u['ready'])) >= 2 ? 1.0 : 0.0;
    }
    $n = null;
    if (preg_match('/deal (\d+) damage (divided )?[^.]*\b(unit|units)\b/i', $t, $m) && !preg_match('/damage to (your|a|each)[^.]*base/i', $t)) $n = intval($m[1]);
    if (preg_match("/damage equal to this unit's power/i", $t)) $n = intval($v['power']);
    if (preg_match('/[-–](\d+)\/[-–]\d+/u', $t, $m)) $n = intval($m[1]);
    if ($n !== null) {
        $hit = true;
        $best = 0.0;
        foreach ($theirs as $u) { if (SWUBotDamageKills($u, intval($n)) && $u['shields'] == 0) $best = max($best, _SWUBotUnitStatsValue($u)); }
        $pay += $best > 0 ? $best : 0.3 * $n;
    }
    if (preg_match('/deal (\d+) (indirect )?damage to (a player|each opponent|an opponent|the opponent|a base|each enemy base)/i', $t, $m)) { $hit = true; $pay += 0.5 * intval($m[1]); }
    if (preg_match('/deal (\d+) damage to your base/i', $t, $m)) { $hit = true; $pay -= 0.5 * intval($m[1]); }
    if (preg_match('/\bcreate (a|an|one|two|three|\d+)?\b/i', $t, $m) && !preg_match('/(opponent|each player) creates/i', $t)) {
        $hit = true;
        $words = ['' => 1, 'a' => 1, 'an' => 1, 'one' => 1, 'two' => 2, 'three' => 3];
        $pay += floatval($words[strtolower($m[1] ?? '')] ?? intval($m[1] ?? 1));
    }
    if (preg_match('/(opponent|each player) creates|opponent may ready a resource/i', $t)) { $hit = true; $pay -= 0.5; }
    if (preg_match('/\bdraw (a card|(\d+) cards?)/i', $t, $m)) { $hit = true; $pay += isset($m[2]) && $m[2] !== '' ? intval($m[2]) : 1.0; }
    if (preg_match('/\bheal (up to )?(\d+)/i', $t, $m)) { $hit = true; $pay += 0.3 * intval($m[2]); }
    if (preg_match('/return[^.]*to (its owner\'s|your|their) hand|resource this unit|into play as a resource|play (this unit|it|him|her|that unit)[^.]*from/i', $t)) { $hit = true; $pay += 1.5; }
    if (preg_match('/\bready (a|another)\b[^.]*unit/i', $t)) { $hit = true; $pay += 0.8; }
    if (preg_match('/give (a|an|\d+)?[^.]*(Experience|Shield|Advantage) token/i', $t)) { $hit = true; $pay += 0.6; }
    if (preg_match('/\bdefeat (a|an)\b/i', $t)) { $hit = true; $pay += 1.5; }
    return $hit ? $pay : 0.4;
}

// Could $oppSeat get a Sentinel into play during the rest of this round? Rule 3's guard. Conservative:
// any payment capacity at all counts (their hand is hidden), and so does any leader or unit whose text
// could produce a Sentinel for free — an undeployed leader with Epic Action left whose deployed side has
// Sentinel, an undeployed leader whose front text mentions Sentinel, or a unit with an Action mentioning it.
function SWUBotOpponentCanGetSentinel(int $oppSeat): bool {
    if (SWUTotalPaymentCapacity($oppSeat) > 0) return true;
    $truthy = fn($v) => !empty($v) && strval($v) !== 'false';
    foreach (GetLeader($oppSeat) as $l) {
        if ($l === null || !empty($l->removed)) continue;
        if ($truthy($l->Deployed ?? null)) continue;
        $cid = strval($l->CardID ?? '');
        if (!$truthy($l->EpicActionUsed ?? null) && stripos(strval(CardDeployText($cid) ?? ''), 'Sentinel') !== false) return true;
        if (stripos(strval(CardText($cid) ?? ''), 'Sentinel') !== false) return true;
    }
    foreach (SWUBotUnits($oppSeat) as $v) {
        $t = strval(CardText($v['cardID']) ?? '');
        if (stripos($t, 'Action') !== false && stripos($t, 'Sentinel') !== false) return true;
    }
    return false;
}

// ── CONTEXT VALUE (feature 'ctxpower', p28) ────────────────────────────────────────────────────
// What a card in HAND is worth ON THE CURRENT BOARD, over and above its printed stats. Returns the SURPLUS,
// never the whole value, so every caller stays additive: 0.0 means "printed stats already price this card"
// and no existing behaviour moves. That is also why an empty board must return exactly 0.0.
//
// WHY THIS EXISTS. The aggro wing resources by `-$cost` alone (BotResourcing.php) and _SWUBotPlayValue()
// prices a unit by COST, so neither can see a card whose power depends on the board. Block 3 of the owner's
// run measured the cost: the bot buried JTL_115 Clone Combat Squadron 17 times at an average effective power
// of 5.9 (peak 9) while playing it 3 times at an average of 4.3 — burying it when big, playing it when small.
//
// Deliberately a small per-card table, not a text parser. Only two cards in that whole deck pool scale
// ("for each"), a wrong guess here silently mis-prices a resource pick, and the repo already keeps per-card
// knowledge per card. Add an arm when a card earns one.
// "Give each enemy unit -X/-X" (tag debuff-all-enemy-units, owner 2026-10-01): how many enemy units the shrink would
// KILL right now — remaining HP <= X. A stat reduction ignores Shields, so they are not counted against it. Every
// opposing seat (_SWUAllEnemyUnits is team-aware), so it is right in Twin Suns. Lawbringer LAW_101 shrinks only the
// units of ONE chosen aspect, so for "with that aspect" the best aspect is counted, as a player would pick it.
function SWUBotDebuffAllEnemyKills(int $seat, string $cid): int {
    if (!function_exists('_SWUAllEnemyUnits') || !preg_match('/-\d+\/-(\d+)/', strval(CardText($cid)), $m)) return 0;
    $x = intval($m[1]);
    $byAspect = []; $all = 0;
    foreach (_SWUAllEnemyUnits($seat) as $u) {
        if (intval(ObjectCurrentHP($u)) - intval($u->Damage ?? 0) > $x) continue;
        $all++;
        foreach (array_filter(array_map('trim', explode(',', strval(CardAspect(strval($u->CardID ?? '')))))) as $a) {
            $byAspect[$a] = ($byAspect[$a] ?? 0) + 1;
        }
    }
    if (stripos(strval(CardText($cid)), 'with that aspect') !== false) return empty($byAspect) ? 0 : max($byAspect);
    return $all;
}

// POWER STRIKE (tag power-strike, owner 2026-10-01): the power the strike would hit for. A card whose striker is ITSELF
// ("This unit deals damage equal to his power", "equal to this unit's power" — Crosshair, Lang, Latts Razzi, Kelnacca)
// strikes with its own printed power once played; any other needs a FRIENDLY unit already in play, and is worthless
// without one. Returns 0 when there is no striker.
function SWUBotPowerStrikePower(int $seat, string $cid): int {
    $text = strval(CardText($cid));
    if (str_contains(strval(CardType($cid)), 'Unit')
        && preg_match('/\b(?:this unit|he|she|it)\s+deals damage equal to (?:his|her|its)\s+power|equal to this unit\'s power/i', $text)) {
        return max(0, intval(CardPower($cid)));
    }
    $best = 0;
    foreach (SWUBotUnits($seat) as $u) $best = max($best, intval($u['power']));
    // Feature 'cravingstrike' (p71): an UPGRADE striker ("deal damage … equal to attached unit's power", LOF_091 Craving Power +2/+2) is
    // attached first, so its own +power is in the strike. Without it every Craving strike read 2 short.
    if ($best > 0 && SWUBotFeatureOn('cravingstrike') && str_contains(strval(CardType($cid)), 'Upgrade')) $best += max(0, intval(CardUpgradePower($cid)));
    return $best;
}

// Feature 'cravingstrike' (p71): the unit value of the best enemy unit a power strike of $power defeats (0 = none). A flat kill bonus
// priced a 1-HP token like a 7/7, and Craving Power sat in hand through 16 of 26 kill windows the bot itself could see (2026-11-09 run).
function SWUBotPowerStrikeBestKill(int $seat, int $power): float {
    $best = 0.0;
    if ($power <= 0) return $best;
    foreach (SWUBotOpponents($seat) as $o) foreach (SWUBotUnits($o) as $u) {
        if (intval($u['shields'] ?? 0) === 0 && SWUBotDamageKills($u, $power)) $best = max($best, SWUBotUnitValue($u));   // a Shield eats the strike
    }
    return $best;
}

// Can a power strike of $power defeat at least one enemy unit right now (remaining HP <= power)? Team-aware.
function SWUBotPowerStrikeCanKill(int $seat, int $power): bool {
    if ($power <= 0 || !function_exists('_SWUAllEnemyUnits')) return false;
    foreach (_SWUAllEnemyUnits($seat) as $u) {
        if (intval(ObjectCurrentHP($u)) - intval($u->Damage ?? 0) <= $power) return true;
    }
    return false;
}

// ── HEAL-ON-ENEMY-DEFEAT engines (owner 2026-10-01; tag heal-on-enemy-defeat) ───────────────────────────────────────────
// "When an enemy unit is defeated: Heal N damage from your base" — Chimaera (2), Iden Versio deployed (1).
const SWU_BOT_HEAL_HEADROOM = 4;   // life past the base's CURRENT damage, still worth healing (~ one more round of hits)

function SWUBotHealOnDefeatAmount(string $cid): int {
    return preg_match('/When an enemy unit is defeated:\s*Heal (\d+) damage from your base/i', strval(CardText($cid)), $m) ? intval($m[1]) : 0;
}

// Life healed per enemy kill by the engines I CONTROL right now (a deployed leader is an arena unit, so it counts).
function SWUBotHealPerEnemyKill(int $seat): int {
    $n = 0;
    foreach (SWUBotUnits($seat) as $v) $n += SWUBotHealOnDefeatAmount($v['cardID']);
    return $n;
}

// How much healing is still worth having: the base's damage plus a round of headroom.
function SWUBotHealCap(int $seat): int {
    $b = GetBase($seat)[0] ?? null;
    $cap = intval($b->Damage ?? 0) + SWU_BOT_HEAL_HEADROOM;
    return function_exists('SWUBotLeverChain') ? intval(SWUBotLeverChain('healcap', $cap, $seat)) : $cap;   // lever registry ('healblocked')
}

// Enemy units this card defeats when played (an estimate, for the heal engines): a removal or paired-defeat card kills one
// if an enemy non-leader unit exists; an enemy sweep kills every enemy unit; a -X/-X kills what it shrinks to death.
function SWUBotPlayEnemyKills(int $seat, string $cid): int {
    $tags = SWUBotCardTags($cid);
    $enemies = function_exists('_SWUAllEnemyUnits') ? _SWUAllEnemyUnits($seat) : [];
    if (array_intersect($tags, ['wipe', 'defeat-wipe-enemy', 'damage-wipe-enemy'])) return count($enemies);
    if (in_array('debuff-all-enemy-units', $tags, true)) return SWUBotDebuffAllEnemyKills($seat, $cid);
    if (in_array('removal', $tags, true)) {
        foreach ($enemies as $u) if (!(function_exists('IsLeaderUnit') && IsLeaderUnit($u))) return 1;
    }
    return 0;
}

function SWUBotContextSurplus(int $seat, string $cid): float {
    if (!function_exists('SWUBotFeatureOn') || !SWUBotFeatureOn('ctxpower')) return 0.0;
    switch ($cid) {

        // JTL_115 Clone Combat Squadron — "This unit gets +1/+1 for each other friendly space unit."
        // Every friendly space unit counts once for that text. A friendly JTL_085 Victor Leader counts
        // TWICE and both are real: it is another space unit AND its "each other friendly space unit gets
        // +1/+1" lands on this card once it arrives. Owner 2026-09-24: "when my board has 3+ units, this is
        // a big unit especially with Victor Leader on the board."
        case 'JTL_115':
            $n = 0.0;
            foreach (SWUBotUnits($seat) as $v) {
                if ($v['arena'] !== 'Space') continue;
                $n += 1.0;
                if ($v['cardID'] === 'JTL_085') $n += 1.0;   // the buff it grants, on top of being a body
            }
            return $n;

        // SEC_179 Aggressive Negotiations — "Attack with a unit. For this attack, it gets +1/+0 for each
        // card in your hand." The event has left hand by the time it resolves, so it counts the OTHERS.
        // Worth NOTHING when no unit can reach the base: owner 2026-09-24, "+2 damage to base with a unit
        // that is able to hit base (eg. no Sentinels)". _SWUBotBasePotentialThroughSentinels answers exactly
        // that and already models Shields and Saboteur.
        // The owner's "+2 a round after 6R" needs no round rule: a seat that stops resourcing draws 2 a
        // round, so hand size — and this surplus — climbs by 2 on its own.
        case 'SEC_179':
            if (_SWUBotBasePotentialThroughSentinels($seat, SWUBotOpponent($seat), false) <= 0) return 0.0;
            $others = 0.0;
            foreach (GetHand($seat) as $c) {
                if ($c === null || !empty($c->removed)) continue;
                if (strval($c->CardID ?? '') !== 'SEC_179') $others += 1.0;
            }
            return $others;
    }
    return 0.0;
}
