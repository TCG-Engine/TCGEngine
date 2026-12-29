<?php
// Small shared predicates/helpers for card ability + DQ handler code. Included by
// GameLogic.php before the card registrations so both the monoliths and the
// per-card files (cards/<set>/*.php) can call them.

// True when a decision-queue answer represents "no choice / declined / passed".
//
// The pass token differs by decision TYPE: MZMAYCHOOSE passes as '-', some flows as '' / 'PASS', and a
// YESNO's No button submits the literal string **'NO'** (Core/UILibraries*.js ShowYesNoDecisionPopup →
// onSubmit('NO')). 'NO' was missing here, so a handler that queued a YESNO but declined via this helper
// treated a real "No" click as an ACCEPT — it fell straight through and resolved the effect.
//
// That shipped in three HMW cards (HMW_171 Trap Field, HMW_168 Ezra Bridger, HMW_060 Rampart's
// RAMPART_SAVE): declining Trap Field still defeated the upgrade AND dealt its 3 damage, so a player
// saying "no" watched it kill their own just-played unit. Their decline tests all answered '-' — the
// MZMAYCHOOSE token, which the client never sends for a YESNO — so every one of them passed.
//
// Safe to treat 'NO' as a decline everywhere: it is not a valid mzID, and no OPTIONCHOOSE in the repo
// offers a literal 'NO' label, so it can only ever arrive from a YESNO's No button.
// (The other convention — `if ($lastDecision !== 'YES') return;` — remains correct for YESNO handlers.)
if (!function_exists('SWUDecisionDeclined')) {
    function SWUDecisionDeclined($d): bool {
        return !$d || $d === '-' || $d === '' || $d === 'PASS' || $d === 'NO';
    }
}

// A zone object's UniqueID, or $default when the object is null/gone (defeated,
// removed). Mirrors the historical inline idiom exactly:
//   $obj ? intval($obj->UniqueID ?? $default) : $default
// No real unit ever has UniqueID <= 0 (the counter starts at 1), so the -1 and 0
// sentinels are interchangeable as "not a real unit"; callers pass whichever they
// used historically.
if (!function_exists('SWUObjUID')) {
    function SWUObjUID($obj, int $default = -1): int {
        return $obj ? intval($obj->UniqueID ?? $default) : $default;
    }
}

// True when a zone object is absent or has been removed from play — the ubiquitous
// "resolved target no longer valid" guard. Mirrors the inline idiom exactly:
//   $o === null || !empty($o->removed)
if (!function_exists('SWUObjGone')) {
    function SWUObjGone($o): bool {
        return $o === null || !empty($o->removed);
    }
}

// All in-play unit mzIDs for a side/arena, relative to the current $playerID.
//   $of    = 'my' | 'their' | null (both sides)
//   $arena = 'Ground' | 'Space'    | null (both arenas)
// Iteration is side-outer, arena-inner, so the returned order is exactly the
// historical inline merges — with 'team' where the pool is UNQUALIFIED (see the note in the body):
// SWUAllUnits() == array_merge(teamGround, teamSpace, theirGround, theirSpace);
// SWUAllUnits('my') == array_merge(myGround, mySpace);   // an explicit side is untouched
// SWUAllUnits(null,'Ground') == array_merge(teamGround, theirGround); etc.
// Outside a team game 'team' degrades to the caller's own zone, so all of these are byte-identical
// to the pre-Team-Suns behaviour at two seats.
// ─── "does this unit have a TOKEN UPGRADE on it?" ────────────────────────────
// The rules CATEGORY, read off the card data (CardType 'Token Upgrade'), NOT a hand-kept CardID list.
// That is the whole point: HMW_015 Bossk's reminder text says "(Shield and Weakness tokens are token
// upgrades.)", which restates the category with two examples rather than narrowing it — Experience
// (SOR_T01), Advantage (ASH_T02) and every reprint of them are token upgrades too, and a
// Shield-and-Weakness-only list would silently make those units untargetable.
// Captives and removed subcards are already excluded by GetUpgradesOnUnit.
if (!function_exists('_SWUHasTokenUpgrade')) {
    function _SWUHasTokenUpgrade($obj): bool {
        if ($obj === null) return false;
        foreach (GetUpgradesOnUnit($obj) as $sub) {
            if (CardType($sub->CardID ?? '') === 'Token Upgrade') return true;
        }
        return false;
    }
}

// ─── SKY_098 General Hux (Malicious Compliance) ─────────────────────────────────────────────────────────────
// "While you control a First Order leader" — a LEADER you control (the leader-zone entry exists whether it is
// undeployed or deployed as a unit), by TRAIT. Self-only: a teammate's leader / an opponent's never counts.
if (!function_exists('_SWUControlsFirstOrderLeader')) {
    function _SWUControlsFirstOrderLeader(int $controller): bool {
        if ($controller <= 0) return false;
        foreach (GetLeader($controller) as $l) {
            if (!empty($l->removed)) continue;
            if (TraitContains($l, 'First Order')) return true;
        }
        return false;
    }
}
// "While an opponent controls a ground unit, this unit can't attack bases" — EXISTENTIAL over every opponent
// seat (one opponent's ground unit blocks every base, including an empty-board opponent's), a Team Suns
// teammate is not an opponent, and a ground unit you control (even one you stole) never counts. A self ability,
// so it ends with lost abilities. Read live from the board by the attack-target list.
if (!function_exists('_SWUSky098CantAttackBases')) {
    function _SWUSky098CantAttackBases($attacker): bool {
        if ($attacker === null || _SWUStatIdentityCount($attacker, 'SKY_098') <= 0 || LostAbilities($attacker)) return false;
        $ctrl = intval($attacker->Controller ?? 0);
        if ($ctrl <= 0) return false;
        foreach (OpponentsOf($ctrl) as $opp) {
            foreach (GetGroundArena(intval($opp)) as $u) {
                if (empty($u->removed)) return true;
            }
        }
        return false;
    }
}

if (!function_exists('SWUAllUnits')) {
    function SWUAllUnits(?string $of = null, ?string $arena = null, $filter = null): array {
        // $filter: a ZoneSearch card-type filter (AnyUnitFilter default, NonLeaderUnitFilter, …).
        // Threaded through so callers that need a narrower pool still route through the helpers
        // instead of hand-rolling a ZoneSearch pair.
        if ($filter === null) $filter = AnyUnitFilter;
        // null = EVERY unit on the table. In a team game that is team + their; outside one 'team'
        // degenerates to 'my', so this stays byte-identical to the historical ['my','their'].
        // ⚠ THIS LINE IS THE FIX for the Phase 2 targeting hole: once 'their' excludes a teammate,
        // 'my' + 'their' no longer covers the table, so an unqualified pool must start from 'team'.
        $sides  = $of    !== null ? [$of]    : ['team', 'their'];
        $arenas = $arena !== null ? [$arena] : [GroundArena, SpaceArena]; // "Ground","Space"
        $out = [];
        foreach ($sides as $s) {
            foreach ($arenas as $a) {
                $out = array_merge($out, ZoneSearch($s . $a . 'Arena', $filter));
            }
        }
        return $out;
    }
}

// ─── "this phase" unit flags, read against the unit's CONTROLLER ─────────────
// SWU_PLAYED_UNIT_{uid} and SWU_UNIT_ATTACKED_{uid} are stored on the CONTROLLER's GlobalEffects
// (see ActivateCard / ExecuteSWUAttack). Reading them against the ACTING player is only correct while
// the pool is the actor's own board — the moment a pool spans other seats (Team Suns, or any
// unqualified "a unit" effect) that read silently returns false for every foreign unit.
// Use these instead of hand-rolling GlobalEffectCount($player, …).
if (!function_exists('SWUUnitPlayedThisPhase')) {
    function SWUUnitPlayedThisPhase($obj): bool {
        if ($obj === null) return false;
        return GlobalEffectCount(intval($obj->Controller ?? 0), 'SWU_PLAYED_UNIT_' . intval($obj->UniqueID ?? 0)) > 0;
    }
}
// ⚠ "ENTERED PLAY" IS NOT "PLAYED", and the two need different flags (bug #1025/#1026).
// A leader that DEPLOYS enters play but is not played (CR 6.x: "considered deployed, not played"), and a
// created token enters play without being played either. SWU_PLAYED_UNIT_ is set in exactly ONE place —
// ActivateCard's unit-entry branch — so it answers "was PLAYED" and nothing else. SWU_ENTERED_PHASE_ is
// set by CollectEntryTriggers (every entry, deploys included) and _SWUCreateOneToken; both clear in
// RegroupPhaseStart, i.e. once per round, so this answers "this phase" and "this round" alike.
//
// Pick by the CARD TEXT:
//     "entered play this phase" / "didn't enter play this round"  -> SWUUnitEnteredPlayThisPhase
//     "you played this phase"   / "was played this phase"         -> SWUUnitPlayedThisPhase
// Getting this wrong is silent: Premier fixtures almost only ever PLAY units, so a card reading the
// wrong flag looks correct until a leader deploys or a token is created.
if (!function_exists('SWUUnitEnteredPlayThisPhase')) {
    function SWUUnitEnteredPlayThisPhase($obj): bool {
        if ($obj === null) return false;
        return GlobalEffectCount(intval($obj->Controller ?? 0), 'SWU_ENTERED_PHASE_' . intval($obj->UniqueID ?? 0)) > 0;
    }
}
if (!function_exists('SWUUnitAttackedThisPhase')) {
    function SWUUnitAttackedThisPhase($obj): bool {
        if ($obj === null) return false;
        return GlobalEffectCount(intval($obj->Controller ?? 0), 'SWU_UNIT_ATTACKED_' . intval($obj->UniqueID ?? 0)) > 0;
    }
}
// ⚠ ANY-SEAT sibling, for text that asks "did this unit attack" about a unit on ANOTHER seat's board:
// SOR_245 Medal Ceremony ("up to 3 REBEL units that attacked this phase" — no "friendly", so the pool
// spans the table). Two things make the controller-scoped read above wrong there:
//   1. the pool reaches seats you are not, and at 3+ seats a hardcoded "seat 1 or seat 2" read misses
//      every far-seat attacker outright (bug report, local game 1310532: a seat-3 caster whose own
//      Rebels had attacked got "had no effect");
//   2. a unit whose CONTROL changed after it attacked still "attacked this phase", but its flag stayed
//      on the seat that controlled it AT THE TIME — so keying on the current controller loses it.
// Scanning every seat is correct for both, and UniqueIDs are globally unique so there is no collision.
// Prefer SWUUnitAttackedThisPhase for self-scoped text ("a unit YOU control that attacked").
if (!function_exists('SWUUnitAttackedThisPhaseAnySeat')) {
    function SWUUnitAttackedThisPhaseAnySeat($obj): bool {
        if ($obj === null) return false;
        $uid = intval($obj->UniqueID ?? 0);
        if ($uid <= 0) return false;
        for ($p = 1; $p <= SeatCountForGame(); $p++) {
            if (GlobalEffectCount($p, 'SWU_ATTACKED_' . $uid) > 0) return true;
        }
        return false;
    }
}
// The same any-seat read for "entered play this phase". SWU_ENTERED_PHASE_ is stamped on the seat that
// controlled the unit AS IT ENTERED, so a unit that changed control afterwards reads false through the
// controller-scoped SWUUnitEnteredPlayThisPhase (IC27_042 Obi-Wan: P2 plays a unit, P1 takes it with SOR_224,
// and it still "entered play this phase"). Use this for whole-table text ("choose a unit that entered play").
if (!function_exists('SWUUnitEnteredPlayThisPhaseAnySeat')) {
    function SWUUnitEnteredPlayThisPhaseAnySeat($obj): bool {
        if ($obj === null) return false;
        $uid = intval($obj->UniqueID ?? 0);
        if ($uid <= 0) return false;
        for ($p = 1; $p <= SeatCountForGame(); $p++) {
            if (GlobalEffectCount($p, 'SWU_ENTERED_PHASE_' . $uid) > 0) return true;
        }
        return false;
    }
}

// ─── "an enemy unit was defeated this phase" — EXISTENTIAL, across every opponent ─────────────
// Counts enemy units defeated this phase from $player's seat, by summing each OPPONENT's own
// SWU_FRIENDLY_DEFEATED. That is the flag to read, NOT the reader's SWU_ENEMY_DEFEATED, for two
// independent reasons — each of which alone makes the direct read wrong:
//
//   1. SWU_ENEMY_DEFEATED is stamped on the DEFEATING seat (CombatLogic 3515/3545/4430), so at 3+
//      seats a defeat between two OTHER seats is invisible to you, although both units are your
//      enemies. Two seats cannot show this: there, the defeater is the only other seat.
//   2. Its two remaining sites (CombatLogic 811/848) are guarded by `if ($owner !== $player)`, so a
//      player defeating their OWN unit — Exploit, a self-sacrifice, any "defeat a unit you control"
//      cost — stamps it on NOBODY. That one bites at TWO seats.
//
// SWU_FRIENDLY_DEFEATED, by contrast, is stamped UNCONDITIONALLY on the defeated unit's CONTROLLER at
// all nine defeat sites, so summing it over OpponentsOf() is both complete and 1:1 with unit defeats.
// Controller is also the right key where the two disagree: a unit you STOLE and then defeated was
// yours when it died, and the old Owner-based guard counted it as an enemy defeat for you.
//
// OpponentsOf() is team-aware, so a TEAMMATE's defeated unit correctly does NOT count as an enemy's.
//
// ⚠ Use this ONLY for text that says "an enemy unit was defeated". Text that says "if YOU'VE defeated
// an enemy unit" (SHD_182 Bravado) is actor-scoped and must keep reading SWU_ENEMY_DEFEATED.
if (!function_exists('SWUEnemyUnitsDefeatedThisPhase')) {
    function SWUEnemyUnitsDefeatedThisPhase(int $player): int {
        $n = 0;
        foreach (OpponentsOf($player) as $o) $n += GlobalEffectCount($o, 'SWU_FRIENDLY_DEFEATED');
        return $n;
    }
}

// UNQUALIFIED sibling: "the number of units that were defeated this phase" with no friendly/enemy
// qualifier at all (TWI_188 Wartime Profiteering). Every seat's units count, INCLUDING a teammate's —
// which is why this sums seats directly instead of going through OpponentsOf(). Same flag and the same
// 1:1 guarantee as SWUEnemyUnitsDefeatedThisPhase above.
if (!function_exists('SWUUnitsDefeatedThisPhase')) {
    function SWUUnitsDefeatedThisPhase(): int {
        $n = 0;
        for ($p = 1; $p <= SeatCountForGame(); $p++) $n += GlobalEffectCount($p, 'SWU_FRIENDLY_DEFEATED');
        return $n;
    }
}

// "…that attacked YOUR base this phase" (SHD_088 Ephant Mon, SHD_106 Rule with Respect, HMW_078
// Qui-Gon). Read against the READER's OWN seat, because SWU_MYBASE_ATTACKEDBY_{uid} is stamped on the
// ATTACKED BASE'S OWNER — "your base" IS the namespace, so this is correct at any seat count and cannot
// be lost when the attacker later changes control.
//
// ⚠ NOT SWU_DEALT_BASEDMG_{uid}, which these two used to read. That flag answers only "this unit damaged
// A base", with no owner attached, so at 3+ seats a unit that hit a THIRD player's base qualified as
// having attacked yours. It is also stamped only inside `if ($attackPower > 0)`, so a 0-power attacker
// — or one whose damage was prevented — did not register although it plainly attacked. CombatLogic's
// Overwhelm site already documents the distinction: combat damage splashed onto a base is NOT an attack
// on that base, and deliberately skips this flag.
if (!function_exists('SWUUnitAttackedMyBaseThisPhase')) {
    function SWUUnitAttackedMyBaseThisPhase(int $player, $obj): bool {
        if ($obj === null) return false;
        $uid = intval($obj->UniqueID ?? 0);
        return $uid > 0 && GlobalEffectCount($player, 'SWU_MYBASE_ATTACKEDBY_' . $uid) > 0;
    }
}

// ─── "a FRIENDLY X happened this phase" — spans YOU AND YOUR TEAMMATE ────────────────────────
// Owner ruling, 2026-09-26: "friendly" means the same thing in a phase-history condition as it does in
// a target pool (spec §2) — a teammate's unit is friendly, you simply do not CONTROL it. The pool half
// was converted in the Phase 3 friendly sweep; this is the flag half.
//
// Every flag in this family (SWU_FRIENDLY_DEFEATED / _LEFT_PLAY / _LEADER_LEFT_PLAY /
// _HEROISM_DEFEATED / _UPGRADE_DEFEATED / _ATTACKED, SWU_REBEL_DEFEATED, SWU_IMPERIAL_DEFEATED,
// SWU_ATTACKER_DEFEATED) is stamped on the CONTROLLER of the unit it happened to, so a teammate's event
// lands on the teammate's seat and a self-only read cannot see it.
//
// ⚠ SWUTeammatesOf() returns [] outside a team game, so this is BYTE-IDENTICAL to the old self-only read
// in Premier and in plain 4-player Twin Suns — where seat 3 is an ENEMY and must NOT count. That is what
// the paired non-team CONTROL in Tests/Cases/teamsuns/FriendlyPhaseFlagsSpanTheTeam.md pins.
//
// ⚠ Do NOT use this for text that says "an ENEMY unit" (use SWUEnemyUnitsDefeatedThisPhase) or for
// UNQUALIFIED text (use SWUUnitsDefeatedThisPhase) — a teammate belongs to neither of those sets.
if (!function_exists('SWUTeamFlagCount')) {
    function SWUTeamFlagCount(int $player, string $flag): int {
        $n = GlobalEffectCount($player, $flag);
        foreach (SWUTeammatesOf($player) as $mate) $n += GlobalEffectCount($mate, $flag);
        return $n;
    }
}

// ─── THE friendly / controlled split (Team Suns) ─────────────────────────────
// These two are the API. Card code should call one of them rather than naming a zone spec, so that
// when the team rules change there is exactly ONE function to edit per meaning.
//
//   SWUFriendlyUnits()   — "a friendly unit", "another friendly unit", auras over friendly units.
//                          Spans YOU AND YOUR TEAMMATE in a Team Suns game.
//   SWUControlledUnits() — "a unit you control", Coordinate counts, Exploit fodder, cost payment,
//                          action legality. ALWAYS self-only, in every format.
//
// ⚠ The distinction is real and load-bearing (spec §2): a teammate's unit is FRIENDLY but you do NOT
// CONTROL it. Outside a team game both return the same set, which is why Twin Suns / Premier are safe.
// $arena: 'Ground' | 'Space' | null (both).
if (!function_exists('SWUFriendlyUnits')) {
    function SWUFriendlyUnits(?string $arena = null, $filter = null): array { return SWUAllUnits('team', $arena, $filter); }
}
if (!function_exists('SWUControlledUnits')) {
    function SWUControlledUnits(?string $arena = null, $filter = null): array { return SWUAllUnits('my', $arena, $filter); }
}
// The units an ability COST of "exhaust / defeat a friendly unit" may be paid with. Team Suns keeps a cost on YOUR OWN board
// (a judgement pinned by core/TeamSuns_FriendlyPoolsSpanTheTeam.md::AbilityCostPaidWithAFriendlyUnit_StaysOwnBoard); Always Two
// lets it use the teammate's units — owner ruling 2026-11-20 (e.g. Fennec Shand ASH), alwaystwo/FriendlyUnitCosts.md.
// Outside a team game both are your own units, so every other format is unchanged.
if (!function_exists('SWUCostUnits')) {
    function SWUCostUnits(?string $arena = null, $filter = null): array {
        return (function_exists('SWUIsAlwaysTwo') && SWUIsAlwaysTwo()) ? SWUFriendlyUnits($arena, $filter) : SWUControlledUnits($arena, $filter);
    }
}
// The BOARDS whose units can pay such a cost for $player — for availability checks that walk arenas by seat.
if (!function_exists('SWUCostBoards')) {
    function SWUCostBoards(int $player): array {
        return (function_exists('SWUIsAlwaysTwo') && SWUIsAlwaysTwo()) ? SWUTeamBoards($player) : [$player];
    }
}

// OBJECT-returning sibling of GetUnitsInPlay for text that says "FRIENDLY" — spans the TEAM.
//
// ⚠ Why this exists. The Phase 3 friendly sweep converted everything that flowed through ZoneSearch
// (192 raw sites down to 2), but GetUnitsInPlay is a PER-SEAT ACCESSOR, not a ZoneSearch — so a card
// counting "each friendly X" that way was structurally out of that sweep's reach and stayed self-only.
// Seventeen cards were in that state; audited and converted 2026-08-26.
//
// Returns objects in the same shape as GetUnitsInPlay so a call site converts by swapping the function
// name and nothing else. SWUTeammatesOf returns [] outside a team game, so Premier and Twin Suns get
// literally GetUnitsInPlay's own array back — byte-identical.
//
// ⚠ Use this ONLY where the printed word is "friendly". Text that says "YOU CONTROL" (Coordinate,
// Exploit, "if you control N units", HMW_014 Wicket's deployed side) must stay on GetUnitsInPlay:
// a teammate's unit is friendly but you do NOT control it (spec §2).
if (!function_exists('SWUFriendlyUnitObjects')) {
    function SWUFriendlyUnitObjects(int $player): array {
        $out = GetUnitsInPlay($player);
        foreach (SWUTeammatesOf($player) as $mate) {
            foreach (GetUnitsInPlay($mate) as $u) $out[] = $u;
        }
        return $out;
    }
}

// "A friendly leader" — every friendly UNDEPLOYED leader in a leader zone, across ALL of a seat's leader
// slots and the team. ⚠ Not SWUGetLeader: that returns only the FIRST live leader, so a seat holding two
// leaders (Leader2) had its second one silently ignored (bug #1101, LAW_152 C-3PO in game 1438045).
// A deployed leader is excluded here because its face is the arena unit — read it from
// SWUFriendlyLeaderObjects (or from SWUFriendlyUnitObjects + IsLeaderUnit when counting units).
if (!function_exists('SWUFriendlyUndeployedLeaders')) {
    function SWUFriendlyUndeployedLeaders(int $player): array {
        $out = [];
        foreach (array_merge([$player], SWUTeammatesOf($player)) as $seat) {
            foreach (GetLeader(intval($seat)) as $l) {
                if (!empty($l->removed)) continue;
                if (($l->Deployed ?? false) === true || ($l->Deployed ?? '') === 'true') continue;
                $out[] = $l;
            }
        }
        return $out;
    }
}

// Undeployed friendly leaders + friendly LEADER UNITS in play (deployed leader, leader-Pilot host,
// ASH_135 Darksaber host — IsLeaderUnit). The object set to read "shares a Trait with a friendly leader" against.
if (!function_exists('SWUFriendlyLeaderObjects')) {
    function SWUFriendlyLeaderObjects(int $player): array {
        $out = SWUFriendlyUndeployedLeaders($player);
        foreach (SWUFriendlyUnitObjects($player) as $u) {
            if (empty($u->removed) && IsLeaderUnit($u)) $out[] = $u;
        }
        return $out;
    }
}

// Shared "play a card at a discount" offer, used by the discount-play family
// (Alliance Dispatcher, Strategic Acumen, Home One, …). Gathers affordable
// candidates in $zone of the given $types (optionally passing an extra $filter),
// lets the player choose, and plays the chosen at $discount. Cards with follow-ups
// pass a custom 'continuation'; gated/conditional cards compute state then call this.
//
//   $opts:
//     'discount'     int      (default 1; use a large value like 999 for a free play)
//     'zone'         'myHand' | 'myDiscard'                (default 'myHand')
//     'types'        ['Unit'|'Event'|'Upgrade'] | null     (null = any)
//     'filter'       callable(string $cardID): bool        (optional extra gate)
//     'prompt'       string                                (choose-target prompt)
//     'may'          bool     (default false — a mandatory ChooseTarget; true = optional
//                              MayChooseTarget the player can decline)
//     'question'     string   (the may-prompt yes/no question; defaults to 'prompt')
//     'continuation' string   (default the shared, zone-agnostic DISCOUNT_PLAY_FROM_HAND
//                              handler, which plays the chosen mzID from ANY zone via
//                              ActivateCard; follow-up cards override)
//     'afterAction'  bool     (default true — call SWUAfterAction when no targets;
//                              set false for When-Played contexts that don't)
if (!function_exists('SWUOfferDiscountPlay')) {
    function SWUOfferDiscountPlay(int $player, array $opts): void {
        global $playerID;
        $playerID    = intval($player);
        $discount    = intval($opts['discount'] ?? 1);
        $zone        = $opts['zone'] ?? 'myHand';
        $types       = $opts['types'] ?? null;
        $filter      = $opts['filter'] ?? null;
        $prompt      = $opts['prompt'] ?? 'Play_a_card_at_a_discount';
        $may         = $opts['may'] ?? false;
        $question    = $opts['question'] ?? $prompt;
        $afterAction = $opts['afterAction'] ?? true;
        // 'ownsClose' = the caller IS the action and has no play ceremony of its own to end it — a unit /
        // base Action that plays a UNIT (SOR_093 Alliance Dispatcher, TWI_120 Strategic Acumen, LOF_094 Jedi
        // Consular, TS26_10 Dooku's Palace). The nested play's own close is refused (it is nested), so the
        // continuation must close the action itself — see DISCOUNT_PLAY_FROM_HAND. Leave it off for an EVENT
        // or When Played caller: its play ceremony closes, and a second close would be a double one.
        $ownsClose   = !empty($opts['ownsClose']);
        // DISCOUNT_PLAY_FROM_HAND is zone-agnostic (it plays $lastDecision's mzID via
        // ActivateCard), so it serves discard plays too.
        $cont = $opts['continuation'] ?? ('DISCOUNT_PLAY_FROM_HAND|' . $discount . ($ownsClose ? '|close' : ''));

        $targets = SWUPlayablesAtDiscount($player, $zone, $types, $discount, $filter);
        if (empty($targets)) { if ($afterAction) SWUAfterAction($player); return; }
        // 'may' = the printed effect is optional ("you may", "up to N", "any number"), so the offer is
        // MZMAYCHOOSE and is presented even when only one target is legal — otherwise a lone target
        // auto-resolves and the player can never decline. Anything else stays a mandatory MZCHOOSE.
        if ($may) SWUQueueMayChooseTarget(intval($player), $targets, $question, $prompt, $cont);
        else      SWUQueueChooseTarget(intval($player), $targets, $prompt, $cont);
    }
}

// The most a play's Exploit can take off $o's cost: 2 per unit defeated, capped by the units $player CONTROLS (never a
// teammate's). Counts the sources SWUBeginPlayCard offers: the PRINTED Exploit (straight from the keyword table —
// GetKeyword_Exploit_Value reads ->Controller and fatals on a hand object) and TWI_005 Dooku's "next Separatist card
// gains Exploit 3" charge, which SWUBeginPlayCard spends on any Separatist play.
if (!function_exists('SWUPlayExploitDiscountBound')) {
    function SWUPlayExploitDiscountBound(int $player, $o): int {
        global $Exploit_Cards, $playerID;
        $cid = $o->CardID ?? '';
        $n = intval($Exploit_Cards[$cid] ?? 0);
        if (HasTrait($cid, 'Separatist') && GlobalEffectCount($player, 'SWU_DOOKU_NEXT_SEPARATIST_EXPLOIT') > 0) $n += 3;
        if ($n <= 0) return 0;
        $saved = $playerID; $playerID = $player;
        $fodder = count(SWUControlledUnits());
        $playerID = $saved;
        return 2 * min($n, $fodder);
    }
}

// Candidate mzIDs in $zone playable after $discount, filtered by $types and an
// optional $filter(cardID). Generalizes SWUHandPlayablesAtDiscount to any zone.
// $withExploit: the caller plays through SWUBeginPlayCard, which OFFERS Exploit — so a card affordable only by exploiting
// belongs in the pool (bug report P-18: HMW_008 Grievous never offered a 9-cost Battle Droid Legion to a player with 8
// and units to exploit). Leave it off for a play that goes through bare ActivateCard: that path offers no Exploit, and the
// pool must not promise a discount the play will not give.
if (!function_exists('SWUPlayablesAtDiscount')) {
    function SWUPlayablesAtDiscount(int $player, string $zone, ?array $types, int $discount, ?callable $filter = null, bool $withExploit = false): array {
        $ready = SWUTotalPaymentCapacity($player); // Credits/Droids can pay a play cost (CR 3.13)
        $out = [];
        foreach (ZoneSearch($zone, $types) as $mz) {
            $o = GetZoneObject($mz);
            if (SWUObjGone($o)) continue;
            if ($filter !== null && !$filter($o->CardID ?? '')) continue;
            $cost = max(0, SWUComputePlayCost($player, $o) - $discount);
            if ($withExploit && $cost > $ready) $cost -= SWUPlayExploitDiscountBound($player, $o);
            if ($cost <= $ready) $out[] = $mz;
        }
        return $out;
    }
}

// Unit mzIDs eligible to receive a token, applying the standard "give a token to a {friendly} {trait}
// unit" filters. Object-aware: trait matching routes through TraitContains, so a unit that GAINED the
// trait via an upgrade (e.g. SHD_069 Foundling → Mandalorian) is included and one that LOST it is
// excluded. Iteration order matches SWUAllUnits (myGround, mySpace, theirGround, theirSpace), so
// single-target auto-resolve / first-target picks are unchanged from the historical inline loops.
//   'friendlyOnly' bool          default true  ('my' side only; false = all units, both players)
//   'traits'       string|array  OR-list; '' or [] = any unit
//   'notTraits'    string|array  exclude a unit matching ANY of these; default []
//   'excludeUID'   int|null      skip this UniqueID (the "another …" clause); default null
if (!function_exists('_SWUCollectTokenTargets')) {
    function _SWUCollectTokenTargets(int $player, array $opts = []): array {
        $friendlyOnly = array_key_exists('friendlyOnly', $opts) ? !empty($opts['friendlyOnly']) : true;
        return _SWUCollectUnitTargets($player, [
            'side'       => $friendlyOnly ? 'my' : 'any',
            'traits'     => $opts['traits']     ?? [],
            'notTraits'  => $opts['notTraits']  ?? [],
            'excludeUID' => $opts['excludeUID'] ?? null,
        ]);
    }
}

// Choose one filtered unit and grant it N token(s): the canonical "give an Experience/Shield/Advantage
// token to a {friendly} {trait} unit" When-Played / On-Attack / When-Defeated helper. Collects via
// _SWUCollectTokenTargets, no-ops when none exist, then queues a mandatory (SWUQueueChooseTarget) or
// optional (may — SWUQueueMayChooseTarget) pick whose continuation grants the token(s).
//   'token'        'EXPERIENCE'|'SHIELD'|'ADVANTAGE'  default 'EXPERIENCE'
//   'amount'       int    default 1   (SHIELD grants exactly one — amount is not threaded into its
//                                       handler; only EXPERIENCE is exercised today)
//   'may'          bool   default false
//   'traits'       string|array   OR-list; '' or [] = any unit
//   'notTraits'    string|array   default []
//   'excludeSelf'  bool   default false  (true → exclude the source unit; resolves $mzID's UniqueID)
//   'friendlyOnly' bool   default true
//   'block'        int    decision-queue block priority; default 1
//   'prompt'       string choose tooltip; default 'Give_a_token_to_a_unit'
//   'question'     string may yes/no tooltip; default = prompt
if (!function_exists('GiveTokenUpgrade')) {
    function GiveTokenUpgrade(int $player, string $mzID, array $opts = []): void {
        $token = strtoupper($opts['token'] ?? 'EXPERIENCE');
        $cont  = ($token === 'SHIELD') ? 'GIVE_SHIELD' : "GIVE_{$token}";  // SHIELD is bare; EXP/ADV take |N
        $friendlyOnly = array_key_exists('friendlyOnly', $opts) ? $opts['friendlyOnly'] : true;
        $prompt = $opts['prompt'] ?? 'Give_a_token_to_a_unit';
        SWUOfferUnitTarget($player, $mzID, [
            'continuation' => $cont,
            'amount'       => max(1, intval($opts['amount'] ?? 1)),
            'may'          => !empty($opts['may']),
            'traits'       => $opts['traits']    ?? [],
            'notTraits'    => $opts['notTraits'] ?? [],
            'excludeSelf'  => !empty($opts['excludeSelf']),
            'side'         => $friendlyOnly ? 'my' : 'any',
            'block'        => intval($opts['block'] ?? 1),
            'prompt'       => $prompt,
            'question'     => $opts['question'] ?? $prompt,
        ]);
    }
}

// Generalized "collect a set of target mzIDs" for the choose-a-unit-and-apply-effect families.
// Object-aware (trait matching via TraitContains). Units come first in SWUAllUnits order
// (myGround, mySpace, theirGround, theirSpace — filtered by side/arena), then bases, so single-target
// auto-resolve and first-target picks match the historical inline loops.
//   'side'         'my'|'their'|'any'          default 'any'
//   'arena'        'Ground'|'Space'|null(both) default null
//   'traits'       string|array   OR-list; ''/[] = any
//   'notTraits'    string|array   exclude if it matches any; default []
//   'nonLeader'    bool           exclude IsLeaderUnit units; default false
//   'excludeUID'   int|null       exclude this UniqueID; default null
//   'extraFilter'  callable(object):bool   per-target predicate on the unit object; default null
//   'includeBases' bool           append base mzIDs to the result; default false
//   'baseSide'     'my'|'their'|'any'   which base(s) when includeBases; default 'any'
if (!function_exists('_SWUCollectUnitTargets')) {
    function _SWUCollectUnitTargets(int $player, array $opts = []): array {
        global $playerID; $playerID = intval($player);
        $side  = $opts['side']  ?? 'any';
        $arena = $opts['arena'] ?? null;
        $traits    = $opts['traits']    ?? [];
        $notTraits = $opts['notTraits'] ?? [];
        if (is_string($traits))    $traits    = ($traits === '')    ? [] : [$traits];
        if (is_string($notTraits)) $notTraits = ($notTraits === '') ? [] : [$notTraits];
        $nonLeader   = !empty($opts['nonLeader']);
        $excludeUID  = (array_key_exists('excludeUID', $opts) && $opts['excludeUID'] !== null)
            ? intval($opts['excludeUID']) : null;
        $extraFilter = $opts['extraFilter'] ?? null;
        // 'ofSeat' => int (Twin Suns): restrict the pool to ONE named seat's units. For text that scopes
        // to a specific player after a pick or a comparison — "a unit THAT OPPONENT controls", "a
        // non-leader unit THEY control (the defending player)". Distinct from 'side' => 'their', which
        // above two seats fans out across EVERY opponent and so OFFERS ILLEGAL TARGETS.
        // ⚠ That over-widening is the sweep's inverse defect: the pool GREW, so nothing looks broken —
        // no prompt goes missing and no effect fizzles; it only shows up as a target that should not
        // have been selectable. At ≤2 seats 'their' and 'ofSeat'=>theOneOpponent are the same set,
        // which is exactly why it stayed invisible.
        $ofSeat = (array_key_exists('ofSeat', $opts) && $opts['ofSeat'] !== null) ? intval($opts['ofSeat']) : null;
        // 'my'       -> SELF-ONLY  ("a unit you control")
        // 'friendly' -> TEAM-WIDE  ("a friendly unit") — Team Suns; identical to 'my' elsewhere
        // 'their'    -> opponents (already team-aware via OpponentsOf)
        // 'any'      -> the whole table
        $sideArg = ($side === 'any') ? null : (($side === 'friendly') ? 'team' : $side);
        $out = [];
        foreach (SWUAllUnits($sideArg, $arena) as $mz) {
            $o = GetZoneObject($mz);
            if (SWUObjGone($o)) continue;
            if ($ofSeat !== null && SWUMzOwner($mz, intval($player)) !== $ofSeat) continue;
            if ($excludeUID !== null && intval($o->UniqueID ?? -1) === $excludeUID) continue;
            if ($nonLeader && IsLeaderUnit($o)) continue;
            $skip = false;
            foreach ($notTraits as $nt) { if (TraitContains($o, $nt)) { $skip = true; break; } }
            if ($skip) continue;
            if (!empty($traits)) {
                $match = false;
                foreach ($traits as $t) { if (TraitContains($o, $t)) { $match = true; break; } }
                if (!$match) continue;
            }
            if ($extraFilter !== null && !$extraFilter($o)) continue;
            $out[] = $mz;
        }
        if (!empty($opts['includeBases'])) {
            foreach (SWUAllBaseMzIDs(intval($player), $opts['baseSide'] ?? 'any') as $bmz) $out[] = $bmz;
        }
        return $out;
    }
}

// Canonical "choose one target and apply an effect" helper. Collects via _SWUCollectUnitTargets,
// no-ops on empty, then queues a mandatory (SWUQueueChooseTarget) or optional (may) pick whose
// continuation applies the effect to the chosen mzID.
//   (all _SWUCollectUnitTargets opts, plus:)
//   'continuation' string   REQUIRED — universal handler, e.g. 'DEFEAT_UNIT','BOUNCE_UNIT','DEAL_TARGET'
//   'amount'       int      default 1 — appended as '|N' iff continuation is amount-taking
//   'source'       string   mzID of the unit DEALING the damage (DEAL_UNIT_DAMAGE only) — appended as its source token
//                           (GIVE_EXPERIENCE|GIVE_ADVANTAGE|HEAL_TARGET|DEAL_TARGET) and has no '|' yet
//   'excludeSelf'  bool     exclude the source unit (resolves $mzID's UID → excludeUID); default false
//   'may'          bool     default false
//   'block'        int      default 1
//   'prompt'       string   choose tooltip; default 'Choose_a_target'
//   'question'     string   may yes/no tooltip; default = prompt
if (!function_exists('SWUOfferUnitTarget')) {
    function SWUOfferUnitTarget(int $player, string $mzID, array $opts = []): void {
        global $playerID; $playerID = intval($player);
        $may    = !empty($opts['may']);
        $block  = intval($opts['block'] ?? 1);
        $amount = max(1, intval($opts['amount'] ?? 1));
        $excludeUID = !empty($opts['excludeSelf'])
            ? SWUObjUID(GetZoneObject($mzID))
            : ((array_key_exists('excludeUID', $opts) && $opts['excludeUID'] !== null) ? intval($opts['excludeUID']) : null);
        $targets = _SWUCollectUnitTargets($player, [
            'side'         => $opts['side']         ?? 'any',
            'arena'        => $opts['arena']        ?? null,
            'traits'       => $opts['traits']       ?? [],
            'notTraits'    => $opts['notTraits']    ?? [],
            'nonLeader'    => !empty($opts['nonLeader']),
            'excludeUID'   => $excludeUID,
            'extraFilter'  => $opts['extraFilter']  ?? null,
            'includeBases' => !empty($opts['includeBases']),
            'baseSide'     => $opts['baseSide']     ?? 'any',
            // ⚠ This forward list is an explicit WHITELIST — an option missing from it is silently
            // dropped, and the caller looks correct while the filter never runs. Keep it in sync with
            // _SWUCollectUnitTargets' option set.
            'ofSeat'       => (array_key_exists('ofSeat', $opts) && $opts['ofSeat'] !== null) ? intval($opts['ofSeat']) : null,
        ]);
        if (empty($targets)) return;
        $cont = (string)($opts['continuation'] ?? '');
        static $amountTaking = ['GIVE_EXPERIENCE' => 1, 'GIVE_ADVANTAGE' => 1, 'HEAL_TARGET' => 1, 'DEAL_TARGET' => 1, 'DEAL_UNIT_DAMAGE' => 1, 'DEAL_BASE_DAMAGE' => 1];
        if (strpos($cont, '|') === false && isset($amountTaking[$cont])) $cont .= "|{$amount}";
        // 'source' (mzID): the unit that DEALS the damage — the named dealer of a "deals damage equal to its power"
        // effect (CR 18.2a), or the card whose own ability it is (18.2b). DEAL_UNIT_DAMAGE reads it as its 2nd field.
        if (!empty($opts['source']) && str_starts_with($cont, 'DEAL_UNIT_DAMAGE|') && substr_count($cont, '|') === 1)
            $cont .= '|' . _SWUEncodeDamageSource((string)$opts['source']);
        $prompt   = $opts['prompt']   ?? 'Choose_a_target';
        $question = $opts['question'] ?? $prompt;
        if ($may) SWUQueueMayChooseTarget(intval($player), $targets, $question, $prompt, $cont, $block);
        else      SWUQueueChooseTarget(intval($player), $targets, $prompt, $cont, $block);
    }
}

// Choose one BASE (my/their/any) and apply an effect — the base-only sibling of SWUOfferUnitTarget,
// for effects whose target set is just the base slots (DEAL_BASE_DAMAGE, base heals). Continuation
// applies to the chosen base mzID (the universal handlers route base-vs-unit off the mzID string).
//   'continuation' string   REQUIRED (e.g. 'DEAL_BASE_DAMAGE', 'HEAL_TARGET')
//   'baseSide'     'my'|'their'|'any'   default 'any' (both bases)
//   'amount'       int      default 1 — appended '|N' for amount-taking handlers (DEAL_BASE_DAMAGE/HEAL_TARGET/DEAL_TARGET)
//   'may'          bool     default false
//   'block'        int      default 1
//   'prompt'       string   choose tooltip; default 'Choose_a_base'
//   'question'     string   may yes/no tooltip; default = prompt
// EVERY base a $player-perspective effect may target, as mzIDs.
// ⚠ THE reason this exists: ~30 sites across the codebase spelled the pool as the literal
// ['myBase-0','theirBase-0']. That is exactly two bases, so in Twin Suns a card reading "deal damage
// to A BASE" could only ever reach your own base and the ONE opponent currently in view — reported
// live on LAW_058 Honor-Bound Partisan ("didn't allow to choose other bases than P1").
// ZoneSearch already solves this: in an N-player game "their<Zone>" fans out to one seat-specific
// p{n}<Zone> per LIVE opponent (GameLogic's Twin Suns Phase 3 union), and in a 2-player game it
// returns the single theirBase-0 — so routing through it is byte-identical for premier.
// $side: 'any' (default) | 'my' | 'their'.
// Live opponents of $player holding at least one card — THE eligibility list for every "an opponent
// discards a card" effect. Two jobs, and the second is the one people forget:
//   * it stops an "an opponent" pick from fizzling against an empty hand, and
//   * with exactly one such opponent SWUQueueChooseOpponent auto-resolves, so no prompt is shown —
//     which is what keeps 2-player (and an early, empty Twin Suns board) silent.
// Gate on this being NON-EMPTY before charging any cost: with none eligible the picker queues nothing.
if (!function_exists('SWUOpponentsWithCards')) {
    function SWUOpponentsWithCards(int $player): array {
        $out = [];
        foreach (OpponentsOf(intval($player)) as $opp) {
            foreach (GetHand($opp) as $c) {
                if (empty($c->removed)) { $out[] = $opp; break; }
            }
        }
        return $out;
    }
}

if (!function_exists('SWUAllBaseMzIDs')) {
    function SWUAllBaseMzIDs(int $player, string $side = 'any'): array {
        global $playerID; $playerID = intval($player);
        $out = [];
        if ($side === 'my' || $side === 'any') $out[] = 'myBase-0';
        // ⚠ 'any' means EVERY LIVE SEAT'S base, so it cannot be 'my' + 'their': "their" is ZoneSearch's
        // OPPONENT fan-out and deliberately excludes a TEAMMATE. That is the identical hole SWUAllUnits()
        // already documents ("once 'their' excludes a teammate, 'my' + 'their' no longer covers the
        // table") — it was fixed for units and left open for bases, silently deleting the partner's base
        // from ~35 unqualified "a base" offers. SWUTeammatesOf returns [] outside a team game, so
        // 2-player and free-for-all Twin Suns stay byte-identical.
        if ($side === 'any') {
            foreach (SWUTeammatesOf(intval($player)) as $mate) $out[] = "p{$mate}Base-0";
        }
        if ($side === 'their' || $side === 'any') {
            foreach (ZoneSearch('theirBase', null) as $mz) $out[] = $mz;
        }
        return $out;
    }
}

if (!function_exists('SWUOfferBaseTarget')) {
    function SWUOfferBaseTarget(int $player, array $opts = []): void {
        global $playerID; $playerID = intval($player);
        $targets = SWUAllBaseMzIDs(intval($player), $opts['baseSide'] ?? 'any');
        if (empty($targets)) return;
        $amount = max(1, intval($opts['amount'] ?? 1));
        $cont   = (string)($opts['continuation'] ?? '');
        static $amountTaking = ['DEAL_BASE_DAMAGE' => 1, 'HEAL_TARGET' => 1, 'DEAL_TARGET' => 1];
        if (strpos($cont, '|') === false && isset($amountTaking[$cont])) $cont .= "|{$amount}";
        $prompt   = $opts['prompt']   ?? 'Choose_a_base';
        $question = $opts['question'] ?? $prompt;
        $block    = intval($opts['block'] ?? 1);
        if (!empty($opts['may'])) SWUQueueMayChooseTarget(intval($player), $targets, $question, $prompt, $cont, $block);
        else                      SWUQueueChooseTarget(intval($player), $targets, $prompt, $cont, $block);
    }
}

// Choose one card from a hand (opponent's or your own, optionally filtered) and discard it — the
// hand-target sibling of SWUOfferUnitTarget. For 'opp' it routes through SWULookAtOpponentHand (which
// also reveals the opponent's hand to the caster, per the "look at an opponent's hand" text). No-ops
// when no card matches. The universal DISCARD_FROM_OPP_HAND / DISCARD_FROM_OWN_HAND handlers do the
// discard on the chosen mzID.
//   'from'   'opp' | 'own'   default 'opp'
//   'filter' callable(string $cardID): bool   optional (unit-only, event-only, aspect-match, …)
//   'may'    bool   default false
//   'block'  int    default 1
//   'prompt' string ;  'question' string (may yes/no; default = prompt)
if (!function_exists('SWUOfferDiscard')) {
    function SWUOfferDiscard(int $player, array $opts = []): void {
        global $playerID; $playerID = intval($player);
        $from   = $opts['from'] ?? 'opp';
        $filter = $opts['filter'] ?? null;
        $oppSeat = isset($opts['opp']) ? intval($opts['opp']) : null;
        if ($from === 'own') {
            $targets = [];
            foreach (ZoneSearch('myHand', null) as $mz) {
                $o = GetZoneObject($mz);
                if (SWUObjGone($o)) continue;
                if ($filter !== null && !$filter($o->CardID ?? '')) continue;
                $targets[] = $mz;
            }
            $cont    = 'DISCARD_FROM_OWN_HAND|' . intval($player);
            $default = "Discard_a_card_from_your_hand";
        } else {
            // 'opp' (Twin Suns): WHICH opponent's hand. Null = the legacy single opponent, so every
            // pre-existing caller is byte-identical; a converted card queues SWUQueueChooseOpponent
            // first and passes the picked seat in.
            $targets = SWULookAtOpponentHand(intval($player), $filter, $oppSeat);
            $cont    = 'DISCARD_FROM_OPP_HAND';
            $default = "Discard_a_card_from_the_opponent's_hand";
        }
        // Viper-Probe presentation: when the discard auto-resolves (0 or 1 legal target → no MZCHOOSE, so
        // the player never sees the hand), explicitly show it — queued AFTER the discard (as the original
        // sites did) and fired even on 0 targets. Only meaningful for 'opp'.
        //
        // ⚠ ON BY DEFAULT for 'opp' since 2026-08-18. Every from=opp caller in the repo is a printed
        // "LOOK AT an opponent's hand and discard …" effect, and the look is an entitlement in its own
        // right — it is not contingent on the discard finding a target. Three of the seven callers
        // (Spark of Rebellion, Unmasking the Conspiracy, Charged with Espionage, Hold For Questioning)
        // never passed the flag, so on a 1-card hand — or, for the FILTERED ones, on any board with ≤1
        // matching card — the player was told to discard something they were never shown.
        // Opt out with 'showHandIfAuto' => false if a future card discards from a hand it may not look at.
        // ⚠ 'opp' ONLY. An own-hand discard ('from' => 'own': Battle Fury, J-Type Nubian Starship, Favorable Delegate, …) has no look at anyone's
        // hand, and this queued the "Opponent's hand" popup (+ SWURecordHandSeen) for the discarding player whenever their own discard
        // auto-resolved — bug report 2026-12-18 "it shows me the cards in the hand of the opponent". The comment above always said "only
        // meaningful for 'opp'"; the 2026-08-18 default-on change dropped that condition from the code.
        $showHand = ($from !== 'own' && ($opts['showHandIfAuto'] ?? true) && count($targets) <= 1);
        if (!empty($targets)) {
            $prompt   = $opts['prompt']   ?? $default;
            $question = $opts['question'] ?? $prompt;
            $block    = intval($opts['block'] ?? 1);
            if (!empty($opts['may'])) SWUQueueMayChooseTarget(intval($player), $targets, $question, $prompt, $cont, $block);
            else                      SWUQueueChooseTarget(intval($player), $targets, $prompt, $cont, $block);
        }
        // Same seat as the look above — otherwise the popup shows a different hand than the one the
        // player is picking from.
        if ($showHand) SWUQueueShowOpponentHand(intval($player), $oppSeat ?? null);
    }
}

// "Look at AN OPPONENT's hand and discard …" — the caster picks WHICH opponent (Twin Suns). Bug report
// 2026-10-01: SOR_200 Spark of Rebellion "not letting me pick the player"; five siblings shared the hole
// (SOR_201, JTL_207, LOF_226, TWI_223, SEC_230), each calling SWUOfferDiscard with no 'opp' — which falls
// back to the legacy single opponent.
// $optsFn names a function in the card's own file that returns the SWUOfferDiscard options (filter, prompt…):
// a filter is a closure and cannot cross the request boundary to the post-pick continuation, so the name is
// carried instead and the options rebuilt there (SWU_OPP_DISCARD, GameLogic.php). Prefix-checked on the way
// back. With ONE opponent this is exactly the old call — no picker, no extra queue entry — so Premier is
// byte-identical. With several, only opponents holding a card are offered (SWUOpponentsWithCards).
if (!function_exists('SWUOfferDiscardFromAnOpponent')) {
    function SWUOfferDiscardFromAnOpponent(int $player, string $optsFn): void {
        if (strpos($optsFn, '_SWUOppDiscardOpts_') !== 0 || !function_exists($optsFn)) return;
        if (count(OpponentsOf(intval($player))) <= 1) { SWUOfferDiscard(intval($player), $optsFn()); return; }
        $eligible = SWUOpponentsWithCards(intval($player));
        if (empty($eligible)) return;
        SWUQueueChooseOpponent(intval($player), "SWU_OPP_DISCARD|{$optsFn}|" . intval($player),
            "Choose_an_opponent_whose_hand_to_look_at", $eligible);
    }
}

// ─── SWUNestedPlay — play a card as part of ANOTHER card's resolution ────────────────────────────────
// "Play a unit from your discard pile", "play a card from your hand" and friends, WITHOUT handing the
// acting player a free extra action.
//
// ActivateCard finalises the action itself, and so does the outer effect (an event's FINISH_PLAY_CARD,
// a unit's entry-trigger flush). Two finalisations = two turn swaps = a second action off one play.
// There are TWO after-actions to neutralise, and they need DIFFERENT guards:
//
//   1. the IMMEDIATE one — ActivateCard's own. The JTL_089#1 $gTurnPlayer/PASS save-restore.
//   2. the DEFERRED one — if the played card arms an ENTRY TRIGGER, a SWU_TRIGGER_RESUME is queued and
//      finalises LATER, after the restore has already run, so leg 1 cannot reach it. HMW_171 Trap Field
//      makes this reachable for essentially every "play a unit" card: it reacts to ANY non-leader ground
//      unit entering play, either player's, and is owned by the base owner. Found as bug #997.
//
// The leg-2 flag is set ONLY when a resume was actually queued. Setting it unconditionally leaks — with
// no trigger nobody consumes it and it would suppress the finalisation of some LATER action — and
// clearing it here cannot work, because the resume runs in a later drain, long after this returns.
//
// ⚠ DO NOT USE where the outer context DELEGATES its whole action to the play. A base Epic Action or a
// leader Action with no trailing SWU_AFTER_ACTION (SOR_022 Energy Conversion Lab, JTL_003 Lando,
// JTL_005 Piett, JTL_011 Vonreg, SOR_003 Chewbacca) relies on ActivateCard's after-action being the
// action's ONLY one — suppressing it there strands the turn instead of fixing anything.
//
// Args mirror ActivateCard's leading parameters so migrating a call site is a rename.
if (!function_exists('SWUNestedPlay')) {
    function SWUNestedPlay(int $player, string $mzID, bool $ignoreCost = false, int $discount = 0, int $prepaid = 0): void {

        // The play runs as a NESTED frame, so its own after-action cannot end the outer action, and
        // the action-close stamp blocks the DEFERRED leg (a queued SWU_TRIGGER_RESUME finalising in a
        // later request). Both legs are the gate's job now — see SWUSim/docs/action-close-ownership.md.
        SWUWithNestedActionFrame(fn() => ActivateCard($player, $mzID, $ignoreCost, $discount, $prepaid));
    }
}

// After a leader/unit ACTION's SWUNestedPlay: must the CALLER end the action now? Capture
// $refusedBefore = $GLOBALS['gSWUNestedCloseRefusals'] BEFORE the play.
//   • the play completed and its own close was refused as nested → yes, nothing else will close it;
//   • a BARE SWU_TRIGGER_RESUME is queued (the played unit's entry trigger — e.g. AMBUSH — is still
//     pending) → no: that resume ends the action once the trigger resolves. Closing here passed the turn
//     BEFORE the Ambush prompt appeared and then closed twice (Discord report 2026-10-09, SHD_016 / HMW_018 /
//     ASH_002 playing an Ambush unit; tests: interactions/Fennec_AmbushNoSecondAttack.md RED_*);
//   • the actor still owes a blocking pick (e.g. the uniqueness choice) → no: that pick re-closes itself;
//   • otherwise the play fizzled (e.g. unaffordable) → yes, or the turn would stay with the actor.
if (!function_exists('_SWUNestedPlayLeftCloseToOuter')) {
    function _SWUNestedPlayLeftCloseToOuter(int $player, int $refusedBefore): bool {
        if (intval($GLOBALS['gSWUNestedCloseRefusals'] ?? 0) > $refusedBefore) return true;
        if (_SWUBareTriggerResumePending()) return false;
        if (_SWUPlayerHasBlockingDecision($player)) return false;
        return true;
    }
}

// ─── SWUNestedPlayUnit — "play a unit from <zone>" as part of another card's resolution, IN FULL ─────
// SWUNestedPlay enters at ActivateCard, which is only the SECOND HALF of playing a card: everything
// SWUBeginPlayCard owns before payment is skipped — every additional cost (Exploit, HMW_048 Vernestra
// Rwoh's discard-bottoming, HMW_125, HMW_049) and TWI_116 Clone's copy choice. Per CR step 3.c an
// additional cost is determined and paid on EVERY play, however the play was begun. Reported
// 2026-09-14: HMW_204 Nightbrother -> Vernestra from the discard never offered her cost, so she gained
// nothing (and the same through both of HMW_016 Maul's abilities).
//
// $grants (all optional) are the playing effect's riders on the unit it plays:
//   'enterReady' => bool     "…and enters play ready"
//   'turnEffect' => string   a TurnEffect marker stamped on entry (e.g. SWU_SNEAK_DEFEAT)
//   'shield'     => int      Shield tokens given on entry
//   'then'       => string   a FUNCTION NAME, called ($player, $playedMz) once the play has resolved —
//                            "Then, defeat it". $playedMz is '' when nothing was played.
// Because a pre-payment step can make the player choose, the play may finish in a LATER request. The
// grants survive that via SWU_PENDING_PLAY_GRANTS, and a "then" step runs wherever the play finishes:
// here, right after the nested frame, when it was synchronous; otherwise at the PLAY_CARD dispatch that
// resumes it, inside the same kind of nested frame. Either way the step runs AFTER a play whose own
// close was refused as nested — so the step's owner is what closes the action, on both paths.
//
// unitOnly: every caller grants "play a UNIT", and per CR 17.c a Piloting card played through such an
// effect cannot be played as an upgrade (the same reason DISCOUNT_PLAY_FROM_HAND passes it).
//
// ⚠ Same close-ownership caveat as SWUNestedPlay: only for an outer effect that ends its own action.
if (!function_exists('SWUNestedPlayUnit')) {
    function SWUNestedPlayUnit(int $player, string $mzID, int $discount = 0, array $grants = []): void {
        $then = (string) ($grants['then'] ?? '');
        // A stale record (a play abandoned mid-way) must not make this play look deferred below.
        SetSWUVar('SWU_PENDING_PLAY_GRANTS', '');
        $GLOBALS['gForceEnterReady']     = !empty($grants['enterReady']);
        $GLOBALS['gPlayGrantTurnEffect'] = (($grants['turnEffect'] ?? '') !== '') ? (string) $grants['turnEffect'] : null;
        $GLOBALS['gPlayGrantShield']     = (intval($grants['shield'] ?? 0) > 0) ? intval($grants['shield']) : null;
        $GLOBALS['gPlayGrantThen']       = ($then !== '') ? $then : null;
        $GLOBALS['gLastPlayedMzID']      = '';

        SWUWithNestedActionFrame(fn() => SWUBeginPlayCard($player, $mzID, $discount, unitOnly: true));

        $deferred = _SWUPlayGrantsPending();              // still waiting at an additional cost / payment
        $placed   = (string) ($GLOBALS['gLastPlayedMzID'] ?? '');
        _SWUPlayGrantsClear();
        if ($then !== '' && !$deferred && function_exists($then)) $then($player, $placed);
    }
}

// How many SWU_TRIGGER_RESUME entries are queued right now? Scans EVERY live seat, because the trigger that armed
// it may belong to an OPPONENT — Trap Field is owned by the base owner, i.e. the non-active player in
// the reported case.
if (!function_exists('_SWUNestedPlayResumeCount')) {
    function _SWUNestedPlayResumeCount(): int {
        $n = 0;
        foreach (GetLiveSeatsArray() as $s) {
            foreach (GetDecisionQueue($s) as $entry) {
                if (strpos(strval($entry->Param ?? ''), 'SWU_TRIGGER_RESUME') === 0) $n++;
            }
        }
        return $n;
    }
}

// ─── "A friendly token" — the shared cost pool ───────────────────────────────
// THE single source of truth for which tokens a "[defeat a friendly token]" cost can be paid with
// (LAW_019 Alliance Outpost's Epic, LAW_017 Han Solo's leader Action and his deployed On Attack).
// The offer, the availability gate and the burn-the-slot guard all call this, so they cannot disagree
// about what "payable" means. Every friendly token qualifies:
//   • token UNITS in $player's arenas                          → "myGroundArena-N"
//   • token UPGRADES (Shield, Experience, Advantage, …) attached to a unit or base $player controls
//     (CR 3.50.f: a player controls the token upgrades on units they control, whoever created them)
//                                                              → subcard mzID "myGroundArena-N.uK"
//   • Credit tokens in $player's resource zone (CR 3.13)       → "myResources-N"
//   • the Force token (CR 3.11; stored as player state, shown on the base) → "myBase-0"
// Non-token upgrades and every enemy token are excluded. Kept TYPE-DRIVEN (CardType contains "token")
// rather than a list of token CardIDs, so a token printed in a later set is payable the day it lands —
// the whitelist this replaced silently refused ASH_T02 Advantage (game 690588).
if (!function_exists('SWUFriendlyTokenMzIDs')) {
function SWUFriendlyTokenMzIDs(int $player): array {
    global $playerID; $saved = $playerID; $playerID = $player;
    $tokens = [];
    foreach (["myGroundArena", "mySpaceArena"] as $z) {
        foreach (ZoneSearch($z, ["Token Unit"]) as $mz) {
            $o = GetZoneObject($mz);
            if ($o !== null && empty($o->removed)) $tokens[] = $mz;
        }
    }
    foreach (SWUGetUpgradeSubcardMzIDs('') as $subMz) {
        if (strpos($subMz, 'my') !== 0) continue;                       // host controlled by $player
        $sub = MZParseSubcardID($subMz);
        if ($sub === null) continue;
        $host = GetZoneObject($sub['host']);
        $up = $host->Subcards[$sub['subIndex']] ?? null;
        $cid = is_array($up) ? ($up['CardID'] ?? '') : ($up->CardID ?? '');
        if ($cid !== '' && strpos(strtolower(CardType($cid) ?? ''), 'token') !== false) $tokens[] = $subMz;
    }
    $resources = GetResources($player);
    for ($i = 0; $i < count($resources); $i++) {
        if (empty($resources[$i]->removed) && SWUIsCreditToken($resources[$i]->CardID ?? '')) $tokens[] = "myResources-{$i}";
    }
    if (PlayerHasTheForce($player)) $tokens[] = "myBase-0";
    $playerID = $saved;
    return $tokens;
}
}

// Defeat one token from the pool above. The answer's SHAPE says which kind it is, so callers never
// have to carry a parallel "what kind was that" key alongside the mzID.
if (!function_exists('SWUDefeatFriendlyTokenByMzID')) {
function SWUDefeatFriendlyTokenByMzID(int $player, string $mz): void {
    if (MZParseSubcardID($mz) !== null)        { SWUDefeatUpgradeByMzID($player, $mz); return; }
    if (strpos($mz, 'myResources-') === 0)     { SWUDefeatCreditToken($mz); return; }
    if ($mz === 'myBase-0')                    { SWUDefeatForceToken($player); return; }
    SWUDefeatUnit($player, $mz);
}
}

// ── PROMPT TARGET LABELS ──────────────────────────────────────────────────────────────────────────
// A decision prompt that asks about an ALREADY-CHOSEN object must NAME it. Reported 2026-09-28 on SEC_010
// Dedra Meero: the opponent was asked "Deal 2 damage to your own unit?" with no way to tell WHICH unit,
// because the prompt popup covers the board — the game state cannot be reviewed while the question is open.
// So "that unit" / "it" / "your own unit" in a tooltip is a BUG whenever the referent is already fixed.
// (An unchosen target is different: "deal 2 damage to a unit?" is correct before a pick exists.)
//
// Returns the unit's NAME only — "Battlefield Marine".
// ⚠ NO stats and NO damage, by owner's ruling 2026-09-28. An earlier version appended live power/HP and
// damage on the theory that "is this lethal" is the real question. The owner's answer is better: HIGHLIGHT
// the unit on the board (SWUPromptHighlightParam below) and keep the sentence short. The board already
// shows power/HP/damage badges, so quoting them in the prompt duplicates the board and makes every prompt
// 2-3x longer — which is what threatened the phone layout in the first place.
//
// ⚠ Pass the OBJECT when you already have one. A string is resolved through MZResolveObject (not
// GetZoneObject, which returns null for a ".uN" subcard by design), and an mzID is FRAME-RELATIVE — a
// cross-player prompt is built after $playerID has been handed to the other seat, so a string captured in
// the caster's frame would resolve to the wrong object or to nothing.
// ⚠ Do NOT hand-roll the space→underscore transport: DecisionQueueController::AddDecision already does it
// (the tooltip is one field of a space-delimited row). Callers pass plain spaces.
if (!function_exists('SWUPromptUnitLabel')) {
function SWUPromptUnitLabel($unit, string $fallback = 'that unit'): string {
    $o = is_string($unit) ? MZResolveObject($unit) : $unit;
    if (!is_object($o)) return $fallback;
    $title = trim((string)CardTitle($o->CardID ?? ''));
    return $title !== '' ? $title : $fallback;
}
}

// The YESNO decision $param that tells the client which board unit to RING while the prompt is open
// (owner 2026-09-28: "highlight the selected unit on my side, and then prompt just the unit's name").
// Returns "hilite:<UniqueID>", or "-" when there is nothing to point at.
//
// The UniqueID, not an mzID, for two reasons: it is FRAME-INDEPENDENT (the recipient's client renders its
// own board, and every card span carries data-uniqueid — Core/UILibraries20261031.js), and it is digits.
// ⚠ That second point is load-bearing: unlike the tooltip, $param is NOT space-guarded by AddDecision (see
// the note at Core/DecisionQueueController.php:217) because it shares one space-delimited row — a card
// TITLE in $param would truncate the row. Never put a name here.
//
// Parsed by ParseYesNoDecisionPresentation and applied by ShowYesNoDecisionPopup, which also drops the
// overlay's dim while a highlight is showing — the dim is precisely what stopped the player reading the
// board, so pointing at a unit the player still cannot see would fix nothing.
if (!function_exists('SWUPromptHighlightParam')) {
function SWUPromptHighlightParam($unit): string {
    $o = is_string($unit) ? MZResolveObject($unit) : $unit;
    if (!is_object($o)) return '-';
    $uid = intval($o->UniqueID ?? 0);
    return $uid > 0 ? "hilite:{$uid}" : '-';
}
}

// The same job for a card that is NOT on the board — in a discard pile, a deck, a hand, or already
// defeated — where there are no live stats to quote. Use this for "Play that unit from your discard for
// free?" and friends. Six sites hand-rolled `str_replace(' ', '_', CardTitle($id))` before this existed;
// the underscore step is unnecessary (AddDecision does it) and is deliberately NOT repeated here.
if (!function_exists('SWUPromptCardName')) {
function SWUPromptCardName(string $cardID, string $fallback = 'that card'): string {
    $title = trim((string)CardTitle($cardID));
    return $title !== '' ? $title : $fallback;
}
}

// Is this a Battle Droid TOKEN, in ANY printing? Twin Suns prints its own (TS26_T01: same title, traits and
// stats as TWI_T01), so a card that names "a Battle Droid token" must match by title + token type, never by
// one CardID. Matching 'TWI_T01' alone silently skipped every TS26 droid (bug #1117, Roger Roger).
if (!function_exists('SWUIsBattleDroidToken')) {
    function SWUIsBattleDroidToken(string $cardID): bool {
        if ($cardID === '') return false;
        if (strval(CardTitle($cardID)) !== 'Battle Droid') return false;
        return strpos(strtolower(strval(CardType($cardID))), 'token') !== false;
    }
}


// "EACH PLAYER chooses a [non-leader] unit they control. Defeat those units." (LAW_099 Governor's Shuttle,
// TWI_238 Merciless Contest.) CR v9.0 7.1.a: a choice about OPEN information is made by each player in turn,
// "then resolve the ability simultaneously" — so one pick per live seat, caster first (SWUSeatsInPlayerOrder),
// and NOTHING is defeated until every seat has answered. Defeating a pick as soon as it is made let its When
// Defeated resolve before later seats had chosen (Merciless Contest did exactly that).
// The walk is a queued chain because each pick is interactive: the remaining seats and the chosen UIDs ride
// the continuation's Param (a positional mzID goes stale, and an in-memory global is empty across requests).
// A seat with nothing eligible is skipped silently.
if (!function_exists('SWUEachPlayerChoosesOwnUnitToDefeat')) {
    // $autoSingle: a seat with exactly ONE eligible unit has no choice to make, so record it inline instead of
    // queueing an auto-answer on that seat (what SWUOpponentChoosesOwnUnit always did for Merciless Contest).
    // Governor's Shuttle keeps its queued single pick (false) — its existing sections answer it explicitly.
    function SWUEachPlayerChoosesOwnUnitToDefeat(int $caster, bool $nonLeader, string $tooltip, bool $autoSingle = false): void {
        _SWUEachPlayerDefeatAsk($caster, SWUSeatsInPlayerOrder($caster), [], $nonLeader, $tooltip, $autoSingle);
    }
    function _SWUEachPlayerDefeatAsk(int $caster, array $remaining, array $uids, bool $nonLeader, string $tooltip, bool $autoSingle = false): void {
        global $playerID;
        while (!empty($remaining)) {
            $seat = intval(array_shift($remaining));
            $playerID = $seat;
            $units = [];
            if ($nonLeader) {
                foreach (['myGroundArena', 'mySpaceArena'] as $z) {
                    foreach (ZoneSearch($z, NonLeaderUnitFilter) as $mz) {
                        if (!SWUObjGone(GetZoneObject($mz))) $units[] = $mz;
                    }
                }
            } else {
                $units = SWUAllUnits('my');          // that seat's OWN units, in its own frame
            }
            if (empty($units)) continue;
            if ($autoSingle && count($units) === 1) {
                $only = GetZoneObject($units[0]);
                if (!SWUObjGone($only)) $uids[] = intval($only->UniqueID ?? 0);
                continue;
            }
            SWUQueueChooseTarget($seat, $units, $tooltip,
                "EACH_PLAYER_DEFEAT_PICK|{$caster}|" . implode(',', $uids) . '|' . implode(',', $remaining)
                . '|' . ($nonLeader ? '1' : '0') . "|{$tooltip}|" . ($autoSingle ? '1' : '0'));
            return;                                  // resumes in EACH_PLAYER_DEFEAT_PICK once this seat answers
        }
        _SWUEachPlayerDefeatResolve($caster, $uids);
    }
    // Defeat every chosen unit BY UID under the caster's frame, all at the same point and inside a
    // simultaneous-defeat window, so an observer that was itself one of the picks still sees its co-victims.
    function _SWUEachPlayerDefeatResolve(int $caster, array $uids): void {
        global $playerID; $playerID = $caster;
        SWUSimulDefeatBegin();
        foreach ($uids as $uid) {
            $uid = intval($uid);
            if ($uid <= 0) continue;
            $mz = SWUFindMzByUID($uid);
            if ($mz !== null) SWUDefeatUnit($caster, $mz);
        }
        SWUSimulDefeatEnd();
    }
}
$customDQHandlers["EACH_PLAYER_DEFEAT_PICK"] = function ($player, $parts, $lastDecision) {
    global $playerID;
    $caster    = intval($parts[0] ?? $player);
    $uids      = array_values(array_filter(explode(',', (string)($parts[1] ?? '')), fn($v) => $v !== ''));
    $remaining = array_values(array_filter(explode(',', (string)($parts[2] ?? '')), fn($v) => $v !== ''));
    $nonLeader = (($parts[3] ?? '0') === '1');
    $tooltip   = (string)($parts[4] ?? 'Choose_a_unit_you_control_to_defeat');
    $autoSingle = (($parts[5] ?? '0') === '1');
    if (!SWUDecisionDeclined($lastDecision)) {
        $playerID = intval($player);                 // the mzID was minted in THIS seat's frame
        $o = GetZoneObject($lastDecision);
        if ($o !== null && empty($o->removed)) $uids[] = intval($o->UniqueID ?? 0);
    }
    _SWUEachPlayerDefeatAsk($caster, $remaining, $uids, $nonLeader, $tooltip, $autoSingle);
};

// ── "EACH player discards …" — hidden information, chosen independently, discarded together ───────────────────────
// CR v9.0 7.1.a: "If an ability involves a choice made about hidden information (such as each player discarding a
// card from their hand), each player makes their choice independently, and then all players resolve the ability
// simultaneously." Each seat's pick is only RECORDED; nothing leaves any hand until the LAST seat has answered, then
// every recorded card is discarded at once. Discarding each pick as it was answered let later choosers see earlier
// discards (and let discard reactions resolve mid-choice).
// Seats answer on their OWN queues, in any order, possibly in different requests — so the state lives in global
// effects (it must survive the request boundary): the CASTER holds "SWU_HDISC|<batch>|<pending>|<seat,seat,…>", each
// seat holds one "SWU_HDISCPICK|<batch>|<CardID>" per card it will discard. Picks are recorded by CardID, not hand
// position: copies are identical, and the caster's just-played event may still be in (or just leave) the hand.
//   $mode 'discard' — discard $n cards of the seat's choice (all of them if the hand holds $n or fewer)
//   $mode 'keep'    — keep $n cards of the seat's choice and discard the rest (nothing if $n or fewer)
//   $eventCardID    — the event being played, if it is STILL a live card in the caster's hand at this point (LAW_204,
//                     TWI_177): one copy is excluded from the caster's pool. Pass '' when the event has already left
//                     the hand (SOR_174, HMW_161) — excluding it then would wrongly hide a real copy.
if (!function_exists('SWUEachSeatDiscardsSimultaneously')) {
    function SWUEachSeatDiscardsSimultaneously(int $caster, array $seats, string $mode, int $n, string $tooltip,
                                               string $eventCardID = ''): void {
        global $playerID;
        $saved   = $playerID;
        // Compact first, so the offered mzIDs are the indices the resolver will see (an event that has already
        // left the hand lingers as a REMOVED entry until cleanup — SOR_174's does).
        DecisionQueueController::CleanupRemovedCards();
        $batch   = NextUniqueID();
        $pending = 0;
        $inBatch = [];
        foreach ($seats as $seat) {
            $seat = intval($seat);
            $playerID = $seat;
            $mzs = _SWUHiddenDiscardPool($seat, ($seat === $caster) ? $eventCardID : '');
            if (empty($mzs)) continue;
            $inBatch[] = $seat;
            if ($mode === 'keep') {
                if (count($mzs) <= $n) continue;                                   // keeps everything
                DecisionQueueController::AddDecision($seat, "MZMULTICHOOSE", "{$n}|{$n}|" . implode('&', $mzs), 1, tooltip: $tooltip);
            } else {
                if (count($mzs) <= $n) {                                           // no choice: all of them
                    foreach ($mzs as $mz) AddGlobalEffects($seat, "SWU_HDISCPICK|{$batch}|" . GetZoneObject($mz)->CardID);
                    continue;
                }
                if ($n === 1) DecisionQueueController::AddDecision($seat, "MZCHOOSE", implode('&', $mzs), 1, tooltip: $tooltip);
                else          DecisionQueueController::AddDecision($seat, "MZMULTICHOOSE", "{$n}|{$n}|" . implode('&', $mzs), 1, tooltip: $tooltip);
            }
            DecisionQueueController::AddDecision($seat, "CUSTOM", "HIDDEN_DISCARD_PICK|{$caster}|{$batch}|{$mode}|{$eventCardID}", 1);
            $pending++;
        }
        $playerID = $saved;
        AddGlobalEffects($caster, "SWU_HDISC|{$batch}|{$pending}|" . implode(',', $inBatch));
        if ($pending === 0) _SWUHiddenDiscardFinish($caster, $batch);
    }
    // $seat's hand as mzIDs in its own frame, minus one copy of the event being played (when given).
    function _SWUHiddenDiscardPool(int $seat, string $eventCardID): array {
        $mzs = [];
        $skipped = ($eventCardID === '');
        foreach (array_values(ZoneSearch("myHand")) as $mz) {
            $o = GetZoneObject($mz);
            if (SWUObjGone($o)) continue;
            if (!$skipped && ($o->CardID ?? '') === $eventCardID) { $skipped = true; continue; }
            $mzs[] = $mz;
        }
        return $mzs;
    }
    function _SWUHiddenDiscardState(int $caster, int $batch): ?array {
        foreach (GetGlobalEffects($caster) as $e) {
            $id = strval($e->CardID ?? '');
            if (!str_starts_with($id, "SWU_HDISC|{$batch}|")) continue;
            [, , $pending, $seats] = array_pad(explode('|', $id), 4, '');
            return ['raw' => $id, 'pending' => intval($pending), 'seats' => array_values(array_filter(array_map('intval', explode(',', $seats))))];
        }
        return null;
    }
    // Everyone has chosen: discard every recorded card, seat by seat, all in this one step.
    function _SWUHiddenDiscardFinish(int $caster, int $batch): void {
        global $playerID;
        $saved = $playerID;
        $state = _SWUHiddenDiscardState($caster, $batch);
        if ($state === null) return;
        RemoveGlobalEffect($caster, $state['raw']);
        foreach ($state['seats'] as $seat) {
            $cids = [];
            foreach (GetGlobalEffects($seat) as $e) {
                $id = strval($e->CardID ?? '');
                if (str_starts_with($id, "SWU_HDISCPICK|{$batch}|")) $cids[] = substr($id, strlen("SWU_HDISCPICK|{$batch}|"));
            }
            SWUClearGlobalEffectsByPrefix($seat, "SWU_HDISCPICK|{$batch}|");
            $playerID = $seat;
            $discarded = 0;
            $hand = &GetHand($seat);
            foreach ($cids as $cid) {
                foreach ($hand as $card) {
                    if (!empty($card->removed) || ($card->CardID ?? '') !== $cid) continue;
                    $card->Remove();
                    SWUAddToDiscard($seat, $cid, 'HAND');   // sets the LAW_179/LAW_076 counters
                    $discarded++;
                    break;
                }
            }
            unset($hand);
            // SEC_016 Padmé "when you discard 1+ cards from your hand" — one collective event per seat.
            if ($discarded > 0 && function_exists('_SWUSec016React')) _SWUSec016React($seat);
        }
        DecisionQueueController::CleanupRemovedCards();
        $playerID = $saved;
    }
}
$customDQHandlers["HIDDEN_DISCARD_PICK"] = function ($player, $parts, $lastDecision) {
    global $playerID;
    $caster = intval($parts[0] ?? 0);
    $batch  = intval($parts[1] ?? 0);
    $mode   = (string)($parts[2] ?? 'discard');
    $event  = (string)($parts[3] ?? '');
    $seat   = intval($player);
    $playerID = $seat;                                     // the answer's mzIDs are in THIS seat's frame
    $chosen = [];
    foreach (explode('&', (string)$lastDecision) as $mz) {
        if ($mz === '' || $mz === '-' || $mz === 'PASS') continue;
        $o = GetZoneObject($mz);
        if (!SWUObjGone($o)) $chosen[$mz] = $o->CardID;
    }
    if ($mode === 'keep') {
        foreach (_SWUHiddenDiscardPool($seat, ($seat === $caster) ? $event : '') as $mz) {
            if (!isset($chosen[$mz])) AddGlobalEffects($seat, "SWU_HDISCPICK|{$batch}|" . GetZoneObject($mz)->CardID);
        }
    } else {
        foreach ($chosen as $cid) AddGlobalEffects($seat, "SWU_HDISCPICK|{$batch}|{$cid}");
    }
    $state = _SWUHiddenDiscardState($caster, $batch);
    if ($state === null) return;
    $left = max(0, $state['pending'] - 1);
    RemoveGlobalEffect($caster, $state['raw']);
    AddGlobalEffects($caster, "SWU_HDISC|{$batch}|{$left}|" . implode(',', $state['seats']));
    if ($left === 0) _SWUHiddenDiscardFinish($caster, $batch);
};

// ── PURGE (SKY) ───────────────────────────────────────────────────────────────────────────────────────────────
// SWUPurgeFromDiscard — move ONE entry of $player's discard pile to their Purged pile (spec 2026-12-05). The ONLY writer
// of the Purged zone: Inherit (SWUQueueInherit) calls it, and so will any later "purge" card.
//   $discardIndex — the RAW array index in the discard zone (the `myDiscard-N` mzID's N), NOT the live-count index the
//                   test DSL uses; removed entries still occupy a slot.
//   $why          — shown in the game log, e.g. "Inherit Jedi".
// Returns the purged CardID, or null for a bad / already-removed index (nothing happens).
// Purged is permanent and public; the card stops being "in your discard pile" the moment it is purged (call 6).
// SWU-PGN: nothing is written — games that can hold a preview-set card are not recorded (Recorder.php).
if (!function_exists('SWUPurgeFromDiscard')) {
    function SWUPurgeFromDiscard(int $player, int $discardIndex, string $why = ''): ?string {
        global $gTurnNumber;
        $discard = &GetDiscard($player);
        if ($discardIndex < 0 || !isset($discard[$discardIndex]) || $discard[$discardIndex] === null || !empty($discard[$discardIndex]->removed)) return null;
        $cardID = strval($discard[$discardIndex]->CardID ?? '');
        if ($cardID === '') return null;
        $discard[$discardIndex]->Remove();
        AddPurged($player, $cardID, intval($gTurnNumber));
        if (function_exists('AddGameLogEntry')) {
            AddGameLogEntry('PURGE', 'P' . $player . ' purges ' . GameLogCardRef($cardID) . ($why !== '' ? ' (' . $why . ')' : ''), 'ALL');
        }
        return $cardID;
    }
}

// ── INHERIT <trait> (SKY) ─────────────────────────────────────────────────────────────────────────────────────
// "You may inherit <trait>" = "you may purge a <trait> card from your discard pile" (Magic's exile). Every printing is
// optional, and an "If you do, …" payoff follows — so the payoff runs ONLY after a card was actually purged (spec
// 2026-12-05; no CR text yet — the printed card text and the owner's rulings are the source).
//
// SWUInheritPool       — the offered pool: "myDiscard-N" (RAW discard index) of the player's OWN live discard entries carrying
//                        the trait, minus $excludeDiscardIndex. "Another <trait> card" (SKY_044 Thrawn's Legionnaire, whose own
//                        card is already in the discard when its When Defeated resolves) passes that card's index.
//                        "Inherit A or B" (SKY_035 Grogu) passes "A/B": a card carrying EITHER trait is offered. Traits are read
//                        by OWNER (_SWUCardHasTrait), so an out-of-play card that lost the trait (HMW_108) is not offered.
// SWUQueueInherit      — queues the optional pick; returns false and queues NOTHING when the pool is empty (no empty prompt, and
//                        the payoff is not reached). $continuation is a CUSTOM handler spec "NAME" or "NAME|p1|p2" (NO spaces —
//                        the DQ param is split on spaces) run INLINE as the "If you do" payoff with $lastDecision = 'INHERITED'.
// SWU_INHERIT_PICK     — the answer handler: a decline does nothing; a pick is RE-VALIDATED against the pool (the answer is
//                        client input), purged through SWUPurgeFromDiscard, then the payoff runs.
if (!function_exists('SWUInheritPool')) {
    function SWUInheritPool(int $player, string $trait, int $excludeDiscardIndex = -1): array {
        $out = [];
        $traits = explode('/', $trait);
        $discard = GetDiscard($player);
        for ($i = 0; $i < count($discard); $i++) {
            $o = $discard[$i];
            if ($i === $excludeDiscardIndex || SWUObjGone($o)) continue;
            foreach ($traits as $one) {
                if (_SWUCardHasTrait($player, strval($o->CardID ?? ''), $one)) { $out[] = "myDiscard-$i"; break; }
            }
        }
        return $out;
    }
}
if (!function_exists('SWUQueueInherit')) {
    // $exclude = "ANOTHER <trait> card": an int discard index, OR the NAME of a resolver `_SWUInheritSelf_*(int $player): int` returning the
    // index of the source card's own entry. A raw index must not outlive the request: tombstoned entries are compacted away at save, so an
    // index frozen in a CUSTOM param goes stale across the pick (and two copies defeated together would claim the same one — final review #1).
    // A resolver is re-evaluated at queue time, at pick time, and by the payoff.
    function _SWUInheritResolveExclude($exclude, int $player): int {
        if (is_string($exclude) && strpos($exclude, '_SWUInheritSelf_') === 0 && function_exists($exclude)) return intval($exclude($player));
        return is_numeric($exclude) ? intval($exclude) : -1;
    }
    function SWUQueueInherit(int $player, string $trait, string $continuation, $exclude = -1): bool {
        global $playerID; $playerID = intval($player);
        $pool = SWUInheritPool(intval($player), $trait, _SWUInheritResolveExclude($exclude, intval($player)));
        if (empty($pool)) return false;
        $t = str_replace(' ', '_', $trait);
        $label = str_replace('/', '_or_', $t);
        $tip = "Inherit_{$label}_(purge_a_{$label}_card_from_your_discard_pile)?";
        SWUQueueMayChooseTarget(intval($player), $pool, $tip, $tip,
            "SWU_INHERIT_PICK|{$t}|{$exclude}|{$continuation}");
        return true;
    }
}
$customDQHandlers["SWU_INHERIT_PICK"] = function ($player, $parts, $lastDecision) {
    global $playerID, $customDQHandlers;
    $playerID = intval($player);
    if (SWUDecisionDeclined($lastDecision)) return;
    $trait = str_replace('_', ' ', strval($parts[0] ?? ''));
    $excl  = _SWUInheritResolveExclude(strval($parts[1] ?? '-1'), intval($player));   // re-resolved NOW, never a frozen index
    $cont  = strval($parts[2] ?? '');
    if (!preg_match('/^myDiscard-(\d+)$/', strval($lastDecision), $m)) return;
    $idx = intval($m[1]);
    if (!in_array("myDiscard-$idx", SWUInheritPool(intval($player), $trait, $excl), true)) return;
    $inheritedID = SWUPurgeFromDiscard(intval($player), $idx, "Inherit " . str_replace('/', ' or ', $trait));
    if ($inheritedID === null) return;
    // The purged card's identity, for a payoff that USES the inherited card (SKY_014 Rey: "uses the abilities of the inherited
    // card"). Set only around the inline payoff — every payoff that doesn't read it is unaffected.
    $GLOBALS['gInheritedCardID'] = $inheritedID;
    if ($cont !== '' && isset($customDQHandlers[$cont])) $customDQHandlers[$cont](intval($player), array_slice($parts, 3), 'INHERITED');
    $GLOBALS['gInheritedCardID'] = null;
};
