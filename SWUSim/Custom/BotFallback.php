<?php
// Layer 4 of the RL bots spec's decision stack — the FALLBACK SCORER. Only reached when no layer-2 rule
// answered. Scores every candidate with the per-style weights (SWUBotWeights) and the guides; the highest
// score wins, ties go to the lowest index. Deterministic: no RNG anywhere in the heuristic stack.
// Spec: docs/superpowers/specs/2026-09-13-swusim-rl-bots-design.md, Section 2 ("Layer 4", "The guides").

// What attacking $def (an enemy unit view) or the base ($def === null) with $att is worth.
// Feature 'leaderrisk' (p28, shipped 2026-10-03; @no-leaderrisk): a deployed LEADER unit that is defeated RETURNS to its leader zone
// exhausted (memory `leader-units-are-defeated-then-return`) — the player loses a body for a round, not a card,
// so pricing its loss like a real unit makes the bot under-attack with leaders.
// PROPOSAL 'tradewhenbehind' (default OFF): while behind on units, an even trade is worth taking (owner Q10,
// "most of the time a 1-to-1 trade is good") — as a CONDITION, where the flat loss weight could not express it.
const SWU_BOT_LEADERRISK_FACTOR = 0.3;   // 'leaderrisk': a leader's loss in a trade, as a share of a unit's (lever 'leadergone' undoes it)
function _SWUBotLossFactor(array $att): float {
    $f = 1.0;
    if (SWUBotFeatureOn('leaderrisk') && !empty($att['isLeader'])) $f *= SWU_BOT_LEADERRISK_FACTOR;
    if (SWUBotProposalOn('tradewhenbehind') && function_exists('SWUBotUnits')) {
        $seat = intval($att['controller']);
        if (count(SWUBotUnits($seat)) < count(SWUBotUnits(SWUBotOpponent($seat)))) $f *= 0.5;
    }
    return SWUBotLeverChain('lossfactor', $f, $att);   // lever registry (BotLevers.php)
}

// PROPOSAL 'mgtrade' (default OFF): what killing $def is worth BEYOND the card — the damage it will not deal.
// The kill term prices a target by its VALUE, a cost proxy, so a cheap high-power body (Battlefield Marine, 2 for
// 3/3) is worth 1.80 to a midrange seat while hitting the base for 4 is worth 2.40 — and the bot hits the base.
// Measured 2026-09-23: 73% of a midrange bot's attacks went at the base across 40 traced games while it lost the
// board 3.1 units to 4.8 and died in round 6. Here a kill also earns one round of the base damage it prevents
// (target power x $W['threat'], which SWUBotWeights sets to $W['base'] for a midrange seat and 0 for everyone
// else), so a swing and a kill are finally priced in the same currency.
// ONLY WHILE BEHIND ON BOARD POWER (owner A1 "trade up while behind", A5b "judge the board by POWER, not bodies").
// Ahead or level, the term is zero and the seat races exactly as it does today.
// ⚠ Not the older 'tradewhenbehind' (above): that one only DISCOUNTS the loss side of a trade and counts BODIES.
// This one pays the kill side, counts POWER, and reaches 'kill-survive' — which that one never touched.
function _SWUBotThreatRemoved(array $att, array $def, array $W): float {
    $rate = floatval($W['threat'] ?? 0.0);
    if ($rate <= 0.0 || !function_exists('SWUBotUnits')) return 0.0;
    $seat = intval($att['controller']);
    $power = function (int $s): int { $n = 0; foreach (SWUBotUnits($s) as $v) $n += intval($v['attackPower']); return $n; };
    if ($power(SWUBotOpponent($seat)) <= $power($seat)) return 0.0;
    return $rate * intval($def['attackPower']);
}

// Feature 'breach' (p26, @no-breach). The attack power a kill of $def OPENS for $att's other units: their ready, non-Saboteur
// units in $def's arena (a Saboteur already ignores Sentinel; an exhausted unit cannot attack this round), and only when
// $def is a Sentinel and its controller has no OTHER Sentinel left there (an exhausted Sentinel still guards).
// ⚠ One step only: a Shielded Sentinel is not breached by one hit (SWUBotCombatOutcome sees no kill), and pop-then-kill
// is not planned. The opponent acting between my attacks is not modelled either.
// Twin Suns: when ANOTHER live opponent has no Sentinel in this arena, my units there already reach that base — the kill
// opens nothing new, so it is worth 0 (review 2026-10-03).
// Reads the ONE arena's raw unit objects, not SWUBotUnits (a full view per unit on both boards): this runs for every
// attacker x Sentinel target the scorer and the buff-gain lookahead price.
function _SWUBotBreachOpened(array $att, array $def): int {
    if (empty($def['sentinel'])) return 0;
    $defSeat = intval($def['controller']); $arena = $def['arena'];
    foreach (GetUnitsInArena($defSeat, $arena) as $u) {
        if (intval($u->UniqueID ?? 0) !== $def['uid'] && HasKeyword_Sentinel($u)) return 0;
    }
    foreach (SWUBotOpponents(intval($att['controller'])) as $o) {
        if ($o !== $defSeat && !(_SWUBotSentinelArenas($o)[$arena] ?? false)) return 0;
    }
    $open = 0;
    foreach (GetUnitsInArena(intval($att['controller']), $arena) as $u) {
        $uid = intval($u->UniqueID ?? 0);
        if ($uid === $att['uid'] || $uid === intval($def['_popper'] ?? 0) || intval($u->Status ?? 0) !== 1 || HasKeyword_Saboteur($u)) continue;
        $open += max(0, intval(ObjectCurrentPower($u))   // = SWUBotUnitView's attackPower
            + (function_exists('GetKeyword_Raid_Value') ? intval(GetKeyword_Raid_Value($u) ?? 0) : 0));
    }
    return $open;
}

// $v with +$bonus power defeats the ONLY Sentinel some opponent has in $v's arena AND that kill opens base damage for my
// other units (the ruling's "if and only if it enables more damage from the other units": a breach with no beneficiary
// is no plan — review 2026-10-03, G3).
function _SWUBotCanBreach(array $v, int $bonus): bool {
    $att = $v; $att['attackPower'] += $bonus; $att['power'] += $bonus;
    foreach (SWUBotOpponents(intval($v['controller'])) as $opp) {
        $sents = array_values(array_filter(SWUBotUnits($opp), fn($u) => $u['arena'] === $v['arena'] && $u['sentinel']));
        if (count($sents) !== 1) continue;
        $o = SWUBotCombatOutcome($att, $sents[0]);
        if (($o === 'kill-survive' || $o === 'trade') && _SWUBotBreachOpened($att, $sents[0]) > 0) return true;
    }
    return false;
}

// Feature 'popkill' (p27, @no-popkill). An attack that only pops $def's ONE Shield (a 'bounce' or 'die' on a Shielded unit, no
// Saboteur) sets up a kill: the best value another READY unit of mine in $def's arena then gets attacking the unshielded
// $def (SWUBotTargetValue on the popped copy — so a breach it opens counts too), or 0 when none of them kills it. A follow-up
// that cannot legally target $def (it is not a Sentinel while its controller has one there) earns nothing. One step: two
// Shields need two pops, and are not credited.
function _SWUBotPopKillCredit(array $att, array $def, array $W): float {
    if (intval($def['shields']) !== 1 || !empty($att['saboteur'])) return 0.0;
    if (empty($def['sentinel']) && SWUBotArenaHasSentinel(intval($def['controller']), $def['arena'])) return 0.0;
    // The popper has attacked (or died) by the follow-up: a breach that kill makes opens nothing for it ('_popper').
    $popped = $def; $popped['shields'] = 0; $popped['_popper'] = $att['uid'];
    $best = 0.0;
    foreach (SWUBotUnits(intval($att['controller'])) as $u) {
        if ($u['uid'] === $att['uid'] || !$u['ready'] || $u['arena'] !== $def['arena']) continue;
        $o = SWUBotCombatOutcome($u, $popped);
        if ($o === 'kill-survive' || $o === 'trade') $best = max($best, SWUBotTargetValue($u, $popped, $W));
    }
    return $best;
}

// FEATURE 'wdbait' (p46, 2026-10-13): a unit whose When Defeated deals damage (The Legacy Run) played while a card SEEN in an opponent's hand
// would defeat it (removal / wipe — Pre Vizsla, Chimaera) is bait: their answer pays the When Defeated back. Worth SWU_BOT_WDBAIT_SHARE of
// what that When Defeated kills now. A take-control card (No Glory, Only Results) is no bait — its When Defeated would fire for THEM.
// Ninin's Maul Blue: 2 of 2 after a look showed Pre Vizsla; both Pre Vizslas took 6 back.
const SWU_BOT_WDBAIT_SHARE = 0.5;
function _SWUBotWdBaitValue(int $seat, string $cid, array $W): float {
    if (!SWUBotFeatureOn('wdbait') || _SWUBotWdDamage($cid) === null || !str_contains(strval(CardType($cid)), 'Unit')) return 0.0;
    $seen = false;
    foreach (SWUBotOpponentCardModel($seat) as $m) {
        if (intval($m['known'] ?? 0) <= 0 || stripos(strval(CardText(strval($m['cid']))), 'take control') !== false) continue;
        if (array_intersect(SWUBotCardTags(strval($m['cid'])), ['removal', 'wipe'])) { $seen = true; break; }
    }
    if (!$seen) return 0.0;
    [$v] = _SWUBotWdBoardValue($seat, $cid, SWUBotEnemyUnits($seat), $W);
    if ($v > 0.0) _SWUBotFired('wdbait', $seat);
    return SWU_BOT_WDBAIT_SHARE * $v;
}

// FEATURE 'nightpick' (p46): what replaying $cid through HMW_204 Nightbrother is worth — the body is defeated at the next regroup, so its
// EFFECTS (When Played now; a damage When Defeated priced by what it kills, as 'playdefeatwd') plus the one attack it makes now (it enters
// ready): W['base'] x power. Ninin's Maul Blue: Lookouts (hand hate again), The Legacy Run (6 at the regroup), Pre Vizsla, Pyke — each
// attacked at once.
function _SWUBotNightPickValue(int $seat, string $cid, array $W): float {
    $eff = _SWUBotEffectOnlyValue($seat, $cid, $W) ?? 0.0;
    if (_SWUBotWdDamage($cid) !== null) {
        $flat = 0.0;
        foreach (['damage-enemy-unit', 'damage-enemy-unit-spread'] as $t) if (in_array($t, SWUBotCardTags($cid), true)) $flat += floatval($W[$t] ?? 0.0);
        $enemies = SWUBotEnemyUnits($seat);
        $eff += (empty($enemies) ? 0.0 : max($flat, _SWUBotWdBoardValue($seat, $cid, $enemies, $W)[0])) - $flat;
    }
    return 0.1 + $eff + floatval($W['base']) * max(0, intval(CardPower($cid)));
}

// Feature 'shieldtrader' (p37): a cheap unit (non-leader, cost <= 2) while it carries a Shield token is a FIGHTER — JTL_032 Director
// Krennic's unit. Owner, Krennic Splash 2026-10-06: "while it is shielded … use it to either soften up sentinels, kill weenies, trade
// shields"; without the Shield, "hit base to chip for 2. then sac it". Traced: shielded, it hit the base in 25 of its 42 attacks.
const SWU_BOT_BARE_FODDER_DISCOUNT = 0.5;     // without it: below a same-value body, still above a 0-power token (owner: the Spy goes first)
function _SWUBotShieldTrader(array $v): bool {
    return SWUBotFeatureOn('shieldtrader') && empty($v['isLeader']) && intval($v['shields']) > 0 && intval($v['cost']) <= 2;
}

// An ANSWER: a removal or wipe card (tags v3). 'traskreturn' (p39).
function _SWUBotIsAnswer(string $cid): bool {
    return $cid !== '' && (bool)array_intersect(SWUBotCardTags($cid), ['removal', 'wipe']);
}

// 'phaseexpiry' (p41): a kill that lands only when the defender's phase buff expires is worth most of a kill — the opponent may
// still heal or bounce it before the phase ends.
const SWU_BOT_PHASE_EXPIRY_KILL = 0.9;

function SWUBotTargetValue(array $att, ?array $def, array $W): float {
    if ($def === null) return SWUBotLeverChain('target', $W['base'] * $att['attackPower'] + (SWUBotFeatureOn('baseheal') ? _SWUBotBaseHitHeal($att, $W) : 0.0), $att, null, $W);
    // 'leaderdraw' (p41): the card a ready Wicket draws when this attack hits a pricier unit.
    $draw = (SWUBotFeatureOn('leaderdraw') && intval($def['cost']) > intval($att['cost']) && _SWUBotLeaderAttackDraws(intval($att['controller'])))
        ? $W['draw'] : 0.0;
    // PROPOSAL 'popfirst' (BotCreditEngine.php): the Credit Action's pick pops this Shield before it is sacrificed — above a base hit.
    $pop = 0.0;
    if (SWUBotProposalOn('popfirst') && ($pt = SWUBotCreditPopTarget(intval($att['controller']), $att)) !== null && intval($pt['uid']) === intval($def['uid'])) {
        $pop = $W['base'] * max(1, intval($att['attackPower'])) + 0.5 + _SWUBotShieldPopValue(intval($att['controller']), $def, $W, true);
        _SWUBotFired('popfirst', intval($att['controller']));
    }
    return SWUBotLeverChain('target', _SWUBotUnitTargetValue($att, $def, $W) + $draw + $pop, $att, $def, $W);   // lever registry
}

// Group p63 'tsfocus' — Twin Suns free-for-all (3-4 seats, not Team Suns), owner 2026-10-22 (Discord: "the bots will never attack into units
// they cant kill outright regardless of if that player's winning … If you have weenie units and 5 HP left on base? … they're ignoring
// everything else to kick you while you're down"). The first elimination ends the game and the highest base wins (CR 12.7), so damage pays
// on the seat between me and the win. A non-killing hit was chip and every open base was a full base hit, so the leader's Sentinel walled
// their base for good and the open base of the LOWEST seat took every swing.
function _SWUBotTSFreeForAll(): bool {
    return SeatCountForGame() > 2 && !(function_exists('SWUIsTeamGame') && SWUIsTeamGame());
}
function _SWUBotTSLeaderHp(int $seat): int {
    $hp = 0;
    foreach (SWUBotOpponents($seat) as $o) $hp = max($hp, SWUBaseRemainingHp($o));
    return $hp;
}
// Feature 'tslowseat': while I trail the healthiest opponent, a hit on a LOWER seat's base only brings on an elimination I lose — it is worth
// what a chip is, unless it is a kill that wins. Null = no cap.
function _SWUBotTSLowSeatBaseCap(int $seat, array $att, int $owner, array $W): ?float {
    if (!SWUBotFeatureOn('tslowseat') || !_SWUBotTSFreeForAll()) return null;
    $lead = _SWUBotTSLeaderHp($seat); $hp = SWUBaseRemainingHp($owner);
    if (SWUBaseRemainingHp($seat) >= $lead || $hp >= $lead) return null;
    if (intval($att['attackPower']) >= $hp && SWUBotKillWins($seat, $owner)) return null;
    _SWUBotFired('tslowseat', $seat);
    return $W['chip'] * min(max(0, intval($att['attackPower'])), $hp);
}
// The free-play base value: the best of the enemy bases $att can reach, each capped as above.
function _SWUBotTSBaseValue(int $seat, array $att, array $W, float $full): float {
    if (!SWUBotFeatureOn('tslowseat') || !_SWUBotTSFreeForAll()) return $full;
    $best = null;
    foreach (SWUBotAttackTargets($seat, $att)['bases'] ?? [] as $o) {
        $cap = _SWUBotTSLowSeatBaseCap($seat, $att, intval($o), $W);
        $v = $cap === null ? $full : min($full, $cap);
        $best = $best === null ? $v : max($best, $v);
    }
    return $best ?? $full;
}
// Feature 'tssentinelchip': a hit that leaves the lone Sentinel of an opponent at or above my base HP and the healthiest standing (and my
// attacker standing too) is progress — its share (attack / HP) of the kill, valued as the 'sentinelclear' clear is: the Sentinel, plus the
// base damage the wall holds back from my units there. Damage stays on a unit, so the share is not lost at the round's end. 0 otherwise.
function _SWUBotTSSentinelChipValue(int $seat, array $att, array $def, array $W): float {
    if (!SWUBotFeatureOn('tssentinelchip') || !_SWUBotTSFreeForAll() || empty($def['sentinel']) || intval($def['shields']) > 0) return 0.0;
    $owner = intval($def['controller']); $hp = SWUBaseRemainingHp($owner);
    if ($hp < _SWUBotTSLeaderHp($seat) || $hp < SWUBaseRemainingHp($seat)) return 0.0;
    foreach (SWUBotUnits($owner) as $u) if ($u['arena'] === $def['arena'] && !empty($u['sentinel']) && $u['uid'] !== $def['uid']) return 0.0;
    if (SWUBotCombatOutcome($att, $def) !== 'bounce') return 0.0;
    [, $wall] = _SWUBotWalledAttackers($seat, strval($def['arena']), $def);
    _SWUBotFired('tssentinelchip', $seat);
    return min(1.0, intval($att['attackPower']) / max(1, intval($def['remaining']))) * _SWUBotSentinelClearValue($def, $wall, $W);
}

// Feature 'leaderdraw' (p41): $seat has a ready, undeployed leader reading "When a friendly unit attacks a unit that costs more than
// it: You may exhaust this leader. If you do, draw a card." (HMW_014 Wicket). Ninin vs Wicket Green R6.
function _SWUBotLeaderAttackDraws(int $seat): bool {
    foreach (GetLeader($seat) as $l) {
        if ($l === null || !empty($l->removed) || !empty($l->Deployed) || empty($l->Ready)) continue;
        if (preg_match('/When a friendly unit attacks a unit that costs more than it: You may exhaust this leader\. If you do, draw a card/i',
                strval(CardText(strval($l->CardID ?? ''))))) return true;
    }
    return false;
}

// Feature 'baseheal' (p42): a base hit by a unit reading "When Attack Ends: If this unit dealt combat damage to a base, heal that much
// damage from your base" (ASH_031 Hera Syndulla) also heals — W['heal'] a point, up to the damage on my base. Owner, Mando Colossus:
// "Hera + Aggressive Negotiations to swing big and heal big getting doubly ahead" (the AN went on the bigger Brute).
function _SWUBotBaseHitHeal(array $att, array $W): float {
    $text = $att['isLeader'] ? strval(CardDeployText($att['cardID']) ?? '') : strval(CardText($att['cardID']));
    if (!preg_match('/When Attack Ends: If this unit dealt combat damage to a base, heal that much damage from your base/i', $text)) return 0.0;
    $dmg = intval((GetBase(intval($att['controller']))[0] ?? null)->Damage ?? 0);
    return SWUBotLeverNum('BASEHEAL_MULT', 1.0) * $W['heal'] * min(max(0, intval($att['attackPower'])), $dmg);
}

// Feature 'cleanup' (p42), owner 2026-10-08 (Mando Colossus): "The Mandalorian plays hard control, so prefer to clean up the board until
// you've stabilized against aggro's gameplan." For a HARD CONTROL seat facing an aggro leader (SWU_BOT_AGGRO_LEADERS) whose board can still
// reach my base (SWUBotBasePotential > 0 — not yet stabilised), the base target is capped just under the best unit the attacker defeats
// (a clean kill, or a trade scored ≥ 0). NULL — no cap — when there is nothing to defeat. (A lethal base hit needs no exemption: the
// rule layer takes it first — bot_cleanup_test C.)
const SWU_BOT_CLEANUPSOFT_LAST_ROUND = 5;
const SWU_BOT_CLEANUPMID_LAST_ROUND = 4;
function _SWUBotCleanupCap(array $ctx, array $att, array $W): ?float {
    $seat = intval($att['controller']);
    // FEATURE 'cleanupsoft' (p44) (owner 2026-10-12): SOFT control too, in rounds 1-5 (Krennic Splash vs aggro: R1-R4 unit attacks 21 in wins, 3 in losses).
    $rank = SWUBotStyleRank(strval($ctx['style'] ?? ''));
    $soft = $rank === 3 && SWUBotFeatureOn('cleanupsoft') && intval(GetTurnNumber()) <= SWU_BOT_CLEANUPSOFT_LAST_ROUND;
    // FEATURE 'cleanupmid' (p70) (owner 2026-11-08): "every midrange deck tries to stabilize against aggro but puts early pressure into control" —
    // MIDRANGE in rounds 1-4, against an aggro read that includes the meta style map (SWUBotOpponentReadsAggro: Wicket). The control half
    // needs nothing: the cap never applies against a non-aggro opponent. Tarfful Blue R1-R4 unit attacks: humans 45/96, the bot 58/355.
    $mid = $rank === 2 && SWUBotFeatureOn('cleanupmid') && intval(GetTurnNumber()) <= SWU_BOT_CLEANUPMID_LAST_ROUND;
    if ($rank < 4 && !$soft && !$mid) return null;
    if (!SWUBotProposalOn('cleanupall') && !($mid ? SWUBotOpponentReadsAggro($seat) : SWUBotOpponentIsAggroLeader($seat))) return null;
    $threat = false;
    foreach (SWUBotOpponents($seat) as $o) if (SWUBotProposalOn('cleanupclock') ? SWUBotClock($o, $seat) < 4 : SWUBotBasePotential($o, $seat, false) > 0) $threat = true;
    if (!$threat) return null;
    $best = null;
    foreach (SWUBotAllowedTargets($ctx, $att) as [$k, $u]) {
        if ($k === 'base' || !in_array(SWUBotCombatOutcome($att, $u), SWUBotProposalOn('cleanupkillonly') ? ['kill-survive'] : ['kill-survive', 'trade'], true)) continue;
        $tv = SWUBotTargetValue($att, $u, $W);
        if ($tv >= 0.0) $best = $best === null ? $tv : max($best, $tv);
    }
    if ($best !== null && $soft) _SWUBotFired('cleanupsoft', $seat);
    if ($best !== null && $mid) _SWUBotFired('cleanupmid', $seat);
    return $best === null ? null : $best - 0.01;
}

// Feature 'chewieattack' (p42), owner 2026-10-08 (Chewbacca, LAW_013 deployed): "it should say yes to kill something, soften it up for Red
// Five, or break a shield on a sentinel". True when $n damage on some enemy unit defeats it, leaves it in reach of a ready friendly "On
// Attack: You may deal N damage to a damaged unit" (JTL_151 Red Five), or pops the Shield of an enemy Sentinel. (A Shield on anything else
// just eats the hit.)
function _SWUBotChewieOnAttackWorth(int $seat, int $n): bool {
    $finish = 0;
    foreach (SWUBotUnits($seat) as $v) {
        if ($v['ready'] && preg_match('/On Attack: You may deal (\d+) damage to a damaged unit/i', strval(CardText($v['cardID'])), $m)) $finish = max($finish, intval($m[1]));
    }
    // OWNER RULING 2026-10-09 (the restricted rule lost 4 / 20 paired games vs aggro leaders, p=.0015; neutral otherwise): "Vs aggro: always
    // yes" — against an aggro leader the race wants the 2 damage and the Credit whenever an enemy unit is there to hit.
    $vsAggro = SWUBotOpponentIsAggroLeader($seat);
    foreach (SWUBotOpponents($seat) as $o) foreach (SWUBotUnits($o) as $u) {
        if ($vsAggro) return true;
        if ($u['shields'] > 0) { if ($u['sentinel']) return true; continue; }
        if (SWUBotDamageKills($u, intval($n)) || ($finish > 0 && SWUBotDamageKills($u, intval($n + $finish)))) return true;
    }
    return false;
}

// PROPOSAL 'leaderhunt' (2026-10-12, human-game read): a deployed ENEMY leader unit that is defeated cannot deploy again — its body is
// gone for the game, more than a card of the same value. The owner's Grievous deck killed 9 of 9 opponent leaders that deployed; the Krennic
// deck answered 9 of 10 (the one left, Lama Su, won). A kill of one adds this share of W['kill'] x its value: large for control, small for
// aggro (W['kill'] 0.3), which goes face.
const SWU_BOT_LEADER_KILL_PREMIUM = 0.5;
function _SWUBotLeaderKillPremium(array $def, array $W): float {
    if (!SWUBotProposalOn('leaderhunt') || empty($def['isLeader'])) return 0.0;
    return SWU_BOT_LEADER_KILL_PREMIUM * floatval($W['kill']) * SWUBotUnitValue($def);
}

// A proposal's branch changed a value for $seat: counted in SWUBOT_METRICS coverage as "proposal:<name>", so a smoke run shows the code is
// REACHED in real games (the 'noglorywd' lesson: a proposal that never fires measures null for no reason). Owner 2026-10-12: bot features
// are verified by runs, not unit tests.
function _SWUBotFired(string $name, int $seat): void {
    if (function_exists('SWUBotRecordCoverage') && $seat > 0) SWUBotRecordCoverage($seat, "proposal:$name");
}

// FEATURE 'leaderkill' (p44) (owner 2026-10-12): a midrange / control deck (ARCHETYPE rank >= 2) values a kill of an enemy LEADER unit at the base
// damage it would deal over the next SWU_BOT_LEADERKILL_ROUNDS rounds — it cannot deploy again. (The target filter lets that kill through
// while racing — SWUBotAllowedTargets.) Grievous Blue: Grievous killed Boba the action Boba deployed and traded with Bossk, both racing.
const SWU_BOT_LEADERKILL_ROUNDS = 2;
function _SWUBotLeaderKillThreat(array $def, array $W): float {
    if (!SWUBotFeatureOn('leaderkill') || empty($def['isLeader']) || intval($W['archetypeRank'] ?? 0) < 2) return 0.0;
    return SWU_BOT_LEADERKILL_ROUNDS * floatval($W['base']) * max(0, intval($def['attackPower']));
}

// FEATURE 'enginekill' (p44) (owner 2026-10-12): a unit that pays its controller every round is worth more dead — healers, burners, Credit makers,
// Sentinel strippers, ally buffers. Its per-round value, in base-damage points (the largest one it has):
//   Restore N → N · "On Attack: Deal N damage to … base" → N · "loses Sentinel" → 2 · a repeatable Credit maker → 1.5 · "Each other friendly
//   … gets +N/+N" → 1.5. A When Played is spent once it is in play — not an engine. Grievous Blue: 11 attacks went at engines.
const SWU_BOT_ENGINEKILL_CREDIT = 1.5;
const SWU_BOT_ENGINEKILL_BUFF = 1.5;
const SWU_BOT_ENGINEKILL_SENTINEL = 2.0;
function SWUBotEngineValueFromText(string $text): float {
    $v = 0.0;
    $text = preg_replace('/(^|\n)\s*When Played:[^\n]*/i', '$1', $text);   // a When Played fires once — never an engine
    if (preg_match('/^\s*Restore (\d+)/mi', $text, $m)) $v = max($v, floatval($m[1]));
    if (preg_match('/On Attack:[^.]*?\bdeal (\d+) damage to (?:a|an|each|each enemy|the defending player\'s|an enemy) base/i', $text, $m)) $v = max($v, floatval($m[1]));
    if (preg_match('/\blose[s]? Sentinel\b/i', $text)) $v = max($v, SWU_BOT_ENGINEKILL_SENTINEL);
    if (preg_match('/(?:Action \[[^\]]*\]:|When [^:]*?:|On Attack:)\s*Create (?:a|an|\d+) Credit tokens?/i', $text)
        && !preg_match('/When Played:\s*Create (?:a|an|\d+) Credit/i', $text)) $v = max($v, SWU_BOT_ENGINEKILL_CREDIT);
    if (preg_match('/\b(?:Each )?other friendly [^.]*?\bgets? \+\d+\/\+\d+/i', $text)) $v = max($v, SWU_BOT_ENGINEKILL_BUFF);
    return $v;
}
function SWUBotEngineValue(string $cid): float {
    static $memo = [];
    return $memo[$cid] ??= SWUBotEngineValueFromText(strval(CardText($cid)));
}
function _SWUBotEngineKillPremium(array $def, array $W): float {
    if (!SWUBotFeatureOn('enginekill') || !empty($def['isLeader'])) return 0.0;
    return floatval($W['base']) * SWUBotEngineValue(strval($def['cardID'] ?? ''));
}

// PROPOSAL 'growkill' (2026-10-14, default OFF): a unit that gives ITSELF an Experience token when it attacks (LAW_037 Han Solo) is worth the
// base damage it would deal over the next SWU_BOT_GROWKILL_ROUNDS rounds left alive — its power now each round, plus the +1 it gains per
// attack (1 + 2 over two rounds). Han Solo at 1 power: 0.6 x (2 + 3) = 3.0 on top of his cost-proxy value.
const SWU_BOT_GROWKILL_ROUNDS = 2;
function SWUBotSelfGrowsOnAttack(string $cid): bool {
    static $memo = [];
    return $memo[$cid] ??= (bool)preg_match('/On Attack:[^.]*?\bGive (?:an|\d+) Experience tokens? to (?:this unit|him|her|itself)/i', strval(CardText($cid)));
}
function _SWUBotGrowKillPremium(array $def, array $W): float {
    if (!SWUBotProposalOn('growkill') || !SWUBotSelfGrowsOnAttack(strval($def['cardID'] ?? ''))) return 0.0;
    $r = SWU_BOT_GROWKILL_ROUNDS;
    return floatval($W['base']) * ($r * max(0, intval($def['attackPower'])) + $r * ($r + 1) / 2);
}

// Everything a KILL of $def earns beyond W[kill] x its value: 'leaderhunt', 'leaderkill', 'enginekill', 'growkill'. $seat = the killer, for coverage.
function _SWUBotKillExtras(array $def, array $W, int $seat = 0): float {
    $lh = _SWUBotLeaderKillPremium($def, $W); $lk = _SWUBotLeaderKillThreat($def, $W); $ek = _SWUBotEngineKillPremium($def, $W);
    $gk = _SWUBotGrowKillPremium($def, $W);
    if ($lk > 0.0) _SWUBotFired('leaderkill', $seat);
    if ($ek > 0.0) _SWUBotFired('enginekill', $seat);
    if ($gk > 0.0) _SWUBotFired('growkill', $seat);
    return SWUBotLeverChain('killextra', $lh + $lk + $ek + $gk, $def, $W, $seat);   // lever registry
}

// What a unit's DAMAGE When Defeated kills among $enemies (unit views, already as they stand after the combat that defeats it), in unit-value
// points: "Deal N damage divided as you choose among enemy units" (LOF_213 The Legacy Run) — the best set whose HP left fits in N (a Shield
// takes a whole share, so a shielded unit is skipped); "deal N damage to a unit [and give a Weakness token to it]" (HMW_202 Inferno Squad) —
// the best single unit it finishes (a Weakness is one more). 0 for any other When Defeated.
function _SWUBotWdDamage(string $cid): ?array {
    $t = strval(CardText($cid));
    if (preg_match('/When Defeated:[^.]*?Deal (\d+) damage divided as you choose among enemy units/i', $t, $m)) return ['n' => intval($m[1]), 'divided' => true];
    if (preg_match('/When Defeated:[^.]*?\bdeal (\d+) damage to an? (?:enemy )?(?:ground |space )?unit( and give a Weakness token to it)?/i', $t, $m))
        return ['n' => intval($m[1]) + (empty($m[2]) ? 0 : 1), 'divided' => false];
    return null;
}
function _SWUBotWdKillValue(string $cid, array $enemies): float {
    $wd = _SWUBotWdDamage($cid);
    if ($wd === null) return 0.0;
    $n = $wd['n'];
    $cands = array_values(array_filter($enemies, fn($u) => intval($u['shields']) === 0 && intval($u['remaining']) > 0 && intval($u['remaining']) <= $n));
    if (!$wd['divided']) return empty($cands) ? 0.0 : max(array_map(fn($u) => SWUBotUnitValue($u), $cands));
    $best = array_fill(0, $n + 1, 0.0);   // 0/1 knapsack over HP left
    foreach ($cands as $u) {
        $w = intval($u['remaining']); $val = SWUBotUnitValue($u);
        for ($b = $n; $b >= $w; $b--) $best[$b] = max($best[$b], $best[$b - $w] + $val);
    }
    return $best[$n];
}

// _SWUBotWdKillValue in SCORE points, for a When Defeated that fires now ('playdefeatwd', p45): the best set of kills (W[kill] x unit value
// each) and — feature 'wdshieldpop' (p45) — Shield pops, one point each, priced as the split picker prices them ('splitpop', p32). Ninin vs
// Ahsoka: 4 to Neel (dead) and 2 into Han Solo's Shield. Returns [value, uids of the units it kills].
function _SWUBotWdBoardValue(int $seat, string $cid, array $enemies, array $W): array {
    $wd = _SWUBotWdDamage($cid);
    if ($wd === null || empty($enemies)) return [0.0, []];
    $n = $wd['n'];
    $items = [];   // [points, value, uid of a kill | 0 for a pop]
    foreach ($enemies as $u) {
        if (intval($u['shields']) > 0) {
            if (SWUBotFeatureOn('wdshieldpop')) $items[] = [1, _SWUBotShieldPopValue($seat, $u, $W, true), 0];
            continue;
        }
        $r = intval($u['remaining']);
        if ($r > 0 && $r <= $n) $items[] = [$r, floatval($W['kill']) * SWUBotUnitValue($u), intval($u['uid'])];
    }
    $best = array_fill(0, $wd['divided'] ? $n + 1 : 1, [0.0, [], 0]);   // [value, uids killed, pops]
    if (!$wd['divided']) {   // one target: the best single kill or pop
        foreach ($items as [, $v, $uid]) if ($v > $best[0][0]) $best[0] = [$v, $uid ? [$uid] : [], $uid ? 0 : 1];
        $n = 0;
    } else {
        foreach ($items as [$w, $v, $uid]) {   // 0/1 knapsack over the points
            for ($b = $n; $b >= $w; $b--) {
                $p = $best[$b - $w];
                if ($p[0] + $v > $best[$b][0]) $best[$b] = [$p[0] + $v, $uid ? array_merge($p[1], [$uid]) : $p[1], $p[2] + ($uid ? 0 : 1)];
            }
        }
    }
    if ($best[$n][2] > 0) _SWUBotFired('wdshieldpop', $seat);
    return [$best[$n][0], $best[$n][1]];
}

// Proposal 'uniqueattackfirst': among this decision's actions, an attack by my unit $uid that scores above zero.
function _SWUBotCopyHasWorthwhileAttack(array $ctx, int $seat, int $uid): bool {
    foreach (($ctx['actions'] ?? []) as $k => $a) {
        if (SWUBotActionKind($a) !== 'attack') continue;
        $att = SWUBotViewForMz($seat, SWUBotActionMz($a));
        if ($att === null || intval($att['uid'] ?? 0) !== $uid) continue;
        if (SWUBotScoreAction($ctx, $a, intval($k)) > 0.0) return true;
    }
    return false;
}

// My unit view of the copy of unique $cid I already control (same title AND subtitle), or null.
function _SWUBotUniqueCopy(int $seat, string $cid): ?array {
    if (!CardUnique($cid)) return null;
    foreach (SWUBotUnits($seat) as $v) {
        if (CardTitle($v['cardID']) === CardTitle($cid) && strval(CardSubtitle($v['cardID'])) === strval(CardSubtitle($cid))) return $v;
    }
    return null;
}

// FEATURE 'wdattack' (p44) (owner 2026-10-12): my attacker that dies in this attack also fires its When Defeated — its kills come back (W[kill] x
// their value), on the board left after the combat (the defender gone if it dies too, else carrying the combat damage). Maul Blue v2: The
// Legacy Run / Inferno Squad sent into bigger units on purpose 9 times.
function _SWUBotWdAttackPayoff(array $att, array $def, bool $defDies, array $W): float {
    if (!SWUBotFeatureOn('wdattack') || !empty($att['isLeader']) || _SWUBotWdDamage(strval($att['cardID'])) === null) return 0.0;
    $enemies = [];
    foreach (SWUBotEnemyUnits(intval($att['controller'])) as $u) {
        if ($u['uid'] === $def['uid']) {
            if ($defDies) continue;
            if (intval($u['shields']) > 0 && empty($att['saboteur'])) $u['shields']--; else $u['remaining'] -= max(0, intval($att['attackPower']));
        }
        $enemies[] = $u;
    }
    $v = floatval($W['kill']) * _SWUBotWdKillValue(strval($att['cardID']), $enemies);
    if ($v > 0.0) _SWUBotFired('wdattack', intval($att['controller']));
    return $v;
}

// FEATURE 'spenttrade' (p44) (owner 2026-10-12: "this is a midrange strategy"). A cheap unit (cost <= 2, or a token) whose value is SPENT — its only
// text a When Played that already fired (Disposable B1), or a When Defeated that pays back (Imperial Door Technician's heal). Grievous Blue: 9
// such trades. For a midrange deck that is not racing, the trade costs SWU_BOT_SPENT_LOSS of what losing it costs, and the kill also earns
// the round of base damage the target would have dealt.
const SWU_BOT_SPENT_LOSS = 0.25;
function _SWUBotSpentCheap(array $v): bool {
    if (!empty($v['isLeader']) || intval($v['cost']) > 2) return false;
    if (intval($v['cost']) <= 0) return true;   // a token
    $cid = strval($v['cardID']);
    return _SWUBotOnlySpentWhenPlayed($cid)
        || (bool)preg_match('/When Defeated:[^.]*\b(heal \d+|draw|create|resource this unit|return this unit|play this unit)\b/i', strval(CardText($cid)));
}
function _SWUBotSpentTradeOn(array $att, array $W): bool {
    return SWUBotFeatureOn('spenttrade') && intval($W['archetypeRank'] ?? -1) === 2 && intval($W['racingRank'] ?? -1) === 2 && _SWUBotSpentCheap($att);
}

// Feature 'kylohp' (p80, P-63, game 14176): damage on an ENEMY unit SKY_003 Kylo Ren swings for its remaining HP is not chip — it STAYS, and
// takes that much off every swing it has left. The human's lone Rampart (1/5 + Kylo's Lightsaber + Mastery) hit the Sidious bot for 8, 8, 9,
// 9 while Arvel Skeen / 0-0-0 hit the base, priced as chip x damage. A hit that leaves it standing (bounce / die) now also earns
// W[base] x the damage x SWU_BOT_KYLO_SWINGS. Paired with defendPower: with Kylo's Lightsaber it strikes back for its HP, so the hit
// usually costs the attacker — that trade is now weighed instead of read as a free chip.
// ⚠ A FLAT 3 swings, not the clock it has on my base (P-64, owner 2026-12-14): capping at that clock (2 on the P-63 board) tied a dying
// hit with a base hit exactly, and the tie went to the base again — but shrinking the unit also SLOWS its clock, so the damage keeps
// paying past it. The reporter's next game (Nala Se 7, 10, 13) was the same race.
const SWU_BOT_KYLO_SWINGS = 3;
function _SWUBotKyloSwingCut(array $att, array $def, array $W): float {
    if (!SWUBotFeatureOn('kylohp') || empty($def['obj']) || !_SWUBotKyloHpSwings($def['obj'])) return 0.0;
    if (intval($def['shields']) > 0 && empty($att['saboteur'])) return 0.0;   // the hit only pops a Shield
    if (!SWUBotHitLands($att, $def)) return 0.0;   // 'yodamark' (p81, P-66): Yoda prevents it — nothing stays on the unit
    $dmg = min(max(0, intval($att['attackPower'])), max(0, intval($def['remaining'])));
    if ($dmg <= 0) return 0.0;
    _SWUBotFired('kylohp', intval($att['controller']));
    return floatval($W['base']) * $dmg * SWU_BOT_KYLO_SWINGS;
}

// Feature 'yodamark' (p81, P-66): the bot's OWN IC27_035 Yoda "On Attack: You may choose an enemy unit. Prevent all combat damage … dealt to and
// dealt by that unit for this phase." The pick went to the DEFENDER Yoda was killing (game 14216 R4: the 3-HP Moisture Farmer, "dealt 0, took 0"),
// i.e. it cancelled its own kill. Now: the defender only when Yoda's hit does not kill it AND its strike-back would kill Yoda (marking it saves
// her); any other enemy unit for the swing it can no longer make this phase (W[base] x attack power if ready, a sliver if exhausted); the
// decline stays 0. null = not this prompt.
function _SWUBotYodaMarkPick(int $seat, string $tip, string $c, array $W): ?float {
    if (!SWUBotFeatureOn('yodamark') || $tip !== 'Choose_an_enemy_unit:_combat_damage_to_and_by_it_is_prevented_this_phase') return null;
    $v = ($c !== '' && str_contains($c, '-')) ? SWUBotViewForMz($seat, $c) : null;
    if ($v === null || !SWUBotIsEnemyMz($seat, $c)) return 0.0;   // the decline
    _SWUBotFired('yodamark', $seat);
    $defUid = intval(GetSWUVar('SWU_CURRENT_DEFENDER_UID', '0')); $atkUid = intval(GetSWUVar('SWU_CURRENT_ATTACKER_UID', '0'));
    if ($defUid > 0 && intval($v['uid']) === $defUid) {
        $yoda = null;
        foreach (SWUBotUnits($seat) as $u) if (intval($u['uid']) === $atkUid) $yoda = $u;
        if ($yoda === null) return -0.5;
        $killsIt = !(intval($v['shields']) > 0 && empty($yoda['saboteur'])) && SWUBotDamageKills($v, intval($yoda['attackPower']));
        $diesTo  = intval($yoda['shields']) <= 0 && SWUBotDamageKills($yoda, intval($v['defendPower'] ?? $v['power']));
        return (!$killsIt && $diesTo) ? floatval($W['loss']) * SWUBotUnitValue($yoda) : -0.5;
    }
    return !empty($v['ready']) ? floatval($W['base']) * max(0, intval($v['attackPower'])) : 0.01 * max(0, intval($v['attackPower']));
}

// SWUBotTargetValue against a unit, before the leader draw.
function _SWUBotUnitTargetValue(array $att, array $def, array $W): float {
    $lossF = _SWUBotLossFactor($att);
    // Only a KILL breaches, so it is priced in those two branches alone (bounce / die never pay for the scan).
    $breach = fn(): float => SWUBotFeatureOn('breach') ? $W['base'] * _SWUBotBreachOpened($att, $def) : 0.0;
    $out = SWUBotCombatOutcome($att, $def); $late = false;
    // 'phaseexpiry' (p41): a "+N/+N for this phase" runs out at the phase end and the damage stays (Ninin vs Wicket Green R4).
    if (SWUBotFeatureOn('phaseexpiry')) [$out, $late] = _SWUBotPhaseExpiryOutcome($att, $def, $out);
    // A phase-end kill: the defender still stands (and blocks, as a Sentinel) for the rest of this phase, can be saved by a heal
    // or a bounce, and leaves no Overwhelm excess.
    $killF = $late ? SWU_BOT_PHASE_EXPIRY_KILL : 1.0;
    // PROPOSAL 'exhausteddiscount' (default OFF): the body share of a kill on an EXHAUSTED enemy — it has no attack left this round.
    $exhF = (SWUBotProposalOn('exhausteddiscount') && empty($def['ready'])) ? SWUBotLeverNum('EXHAUSTED_KILL_SHARE', 0.75) : 1.0;
    switch ($out) {
        case 'kill-survive':
            // 'lockpiece' (p35): an attack is a free kill — the locked bomb may still come down this round.
            $v = $killF * ($exhF * $W['kill'] * (SWUBotUnitValue($def) + _SWUBotLockFreeKillExtra($def)) + _SWUBotThreatRemoved($att, $def, $W)
                           + _SWUBotKillExtras($def, $W, intval($att['controller'])))
                 + ($late ? 0.0 : $breach());
            // The Overwhelm excess reaches the base — which also makes Aggro prefer the lowest-HP kill.
            if (!$late && SWUBotOverwhelmKills($att, $def)) $v += $W['base'] * ($att['attackPower'] - $def['remaining']);
            return $v;
        case 'trade':
            // 'spenttrade': a spent cheap body is a fraction of a loss, and the kill saves a round of the target's damage.
            $lossBody = SWUBotUnitValue($att); $spent = 0.0;
            if (_SWUBotSpentTradeOn($att, $W)) {
                $lossBody = SWU_BOT_SPENT_LOSS * max(0.0, _SWUBotSacrificeCostByValue($att));
                $spent = floatval($W['base']) * max(0, intval($def['attackPower']));
                _SWUBotFired('spenttrade', intval($att['controller']));
            }
            return $killF * ($exhF * $W['kill'] * (SWUBotUnitValue($def) + _SWUBotLockFreeKillExtra($def)) + _SWUBotThreatRemoved($att, $def, $W)
                             + _SWUBotKillExtras($def, $W, intval($att['controller'])) + $spent)
                   - $lossF * $W['loss'] * $lossBody + _SWUBotWdAttackPayoff($att, $def, true, $W)
                   + ($late ? 0.0 : $breach()) - _SWUBotObserverTax($att, $W);
        case 'bounce':
            // Guide: pop a Shield with the smallest attacker. 'shieldtrader': a Shield for a Shield is priced as the pop is worth.
            if ($def['shields'] > 0 && !$att['saboteur'])
                return (_SWUBotShieldTrader($att) ? _SWUBotShieldPopValue(intval($att['controller']), $def, $W, true) : $W['chip'])
                       - 0.05 * $att['attackPower'] + (SWUBotFeatureOn('popkill') ? _SWUBotPopKillCredit($att, $def, $W) : 0.0);
            $dmg = SWUBotHitLands($att, $def) ? min($att['attackPower'], $def['remaining']) : 0;   // 'yodamark' (p81): a prevented hit chips nothing
            return $W['chip'] * $dmg - ($def['grit'] ? $W['grit'] * $dmg : 0.0)   // guide: don't feed Grit
                   + _SWUBotKyloSwingCut($att, $def, $W);
        default: // 'die'
            // A popper that dies still takes the Shield with it ('popkill').
            return -$lossF * $W['loss'] * SWUBotUnitValue($att) + _SWUBotKyloSwingCut($att, $def, $W)
                   + (SWUBotFeatureOn('popkill') && $def['shields'] > 0 && !$att['saboteur'] ? _SWUBotPopKillCredit($att, $def, $W) : 0.0)
                   + _SWUBotWdAttackPayoff($att, $def, false, $W)
                   - _SWUBotObserverTax($att, $W);
    }
}

// Feature 'sentinelclear' (p48). Owner, 2026-10-13 (Bug Report game 1647080): "an aggro bot should not ignore attacks into a Sentinel if it
// means it can clear it this round especially if the opponent has no resources left" — there, Neel into the base, then Ahsoka's buff on
// BD-1, and BD-1 + the readied Luke clear Moff Gideon (2/5). 'breach' prices a SINGLE attack that kills the only Sentinel; a JOINT clear
// was priced as chip, below almost anything else. So: when $att's arena is walled by ONE unshielded enemy Sentinel, and $att's hit plus
// this round's other ready attackers there (those that survive the hit) plus a ready leader "+N/+0 for this phase" Action reach its HP,
// a surviving non-lethal hit is worth its share (attack / HP) of the kill — the Sentinel's value plus a round of the base damage the wall
// holds back from my units there. In full when the opponent has no ready resource to save it with; half otherwise.
const SWU_BOT_SENTINEL_CLEAR_OPEN_RES = 0.5;
// The +N of a ready, undeployed leader's "Action [Exhaust]: … gets +N/+0 for this phase" (ASH_009 Ahsoka: two sentences, one Action), or 0.
function _SWUBotLeaderPhaseBuff(int $seat): int {
    foreach (GetLeader($seat) as $l) {
        if ($l === null || !empty($l->removed) || !empty($l->Deployed) || empty($l->Ready)) continue;
        if (preg_match('/Action \[Exhaust\]:(?:(?!Action)[^\n])*?gets \+(\d+)\/\+0 for this phase/i', strval(CardText(strval($l->CardID ?? ''))), $m)) return intval($m[1]);
    }
    return 0;
}
// Can the leader's buff go on $v? Ahsoka's reads "Choose a unit with less power than a friendly unit" — some other friendly unit must be
// stronger. A buff without that clause can go on any of my units.
function _SWUBotLeaderBuffFits(int $seat, int $power, int $uid): bool {
    $l = GetLeader($seat)[0] ?? null;
    if ($l === null || stripos(strval(CardText(strval($l->CardID ?? ''))), 'less power than a friendly unit') === false) return true;
    foreach (SWUBotUnits($seat) as $f) if ($f['uid'] !== $uid && intval($f['power']) > $power) return true;
    return false;
}
// The SMALLEST clear (owner, shielded-Gideon line 2026-10-13: "a buffed BD-1 can clear and Luke can still hit 2 to base ready"): over the
// subsets of $atk ([uid => attack power], my ready attackers walled by the Sentinel), the one reaching $hp — with the leader's +$buff on one
// member it fits, if needed — that leaves the most damage for the BASE: the attackers outside it, plus the buff when no member needed it
// and one of them can take it. Ties: fewer attackers. Null when nothing clears. ['used' => [uid => true], 'buffOn' => uid|null, 'face' => int].
function _SWUBotMinimalClear(int $seat, array $atk, int $hp, int $buff): ?array {
    $uids = array_keys($atk); $n = count($uids);
    if ($n === 0 || $n > 8) return null;
    $fits = [];
    foreach ($atk as $u => $pw) $fits[$u] = $buff > 0 && _SWUBotLeaderBuffFits($seat, intval($pw['power']), intval($u));
    $best = null;
    for ($mask = 1; $mask < (1 << $n); $mask++) {
        $used = []; $sum = 0; $face = 0; $faceFit = false;
        foreach ($uids as $k => $u) {
            if ($mask & (1 << $k)) { $used[$u] = true; $sum += $atk[$u]['attack']; }
            else { $face += $atk[$u]['attack']; $faceFit = $faceFit || $fits[$u]; }
        }
        $buffOn = null;
        if ($sum < $hp) {
            if ($sum + $buff < $hp) continue;
            foreach ($used as $u => $_) if ($fits[$u]) { $buffOn = $u; break; }
            if ($buffOn === null) continue;
        } elseif ($faceFit) $face += $buff;
        $cand = ['used' => $used, 'buffOn' => $buffOn, 'face' => $face];
        if ($best === null || $face > $best['face'] || ($face === $best['face'] && count($used) < count($best['used']))) $best = $cand;
    }
    return $best;
}
// My ready attackers in $arena walled by $def (no Saboteur, surviving the hit), as [uid => ['attack' => attack power, 'power' => power]],
// leaving out $skipUid; and the attack power of all my units there (the damage the wall holds back each round).
function _SWUBotWalledAttackers(int $seat, string $arena, array $def, int $skipUid = 0): array {
    $atk = []; $wall = 0;
    foreach (SWUBotUnits($seat) as $v) {
        if ($v['arena'] !== $arena) continue;
        $wall += max(0, intval($v['attackPower']));
        if ($v['uid'] === $skipUid || !$v['ready'] || !empty($v['saboteur']) || SWUBotCombatOutcome($v, $def) === 'die') continue;
        $atk[$v['uid']] = ['attack' => max(0, intval($v['attackPower'])), 'power' => intval($v['power'])];
    }
    return [$atk, $wall];
}
function _SWUBotLoneSentinel(int $seat, string $arena): ?array {
    $sents = [];
    foreach (SWUBotEnemyUnits($seat) as $e) if ($e['arena'] === $arena && !empty($e['sentinel'])) $sents[] = $e;
    return count($sents) === 1 ? $sents[0] : null;
}
function _SWUBotSentinelClearValue(array $def, int $wall, array $W): float {
    $sure = SWUResourceCount(intval($def['controller']), true) > 0 ? SWU_BOT_SENTINEL_CLEAR_OPEN_RES : 1.0;
    return $sure * ($W['kill'] * SWUBotUnitValue($def) + $W['base'] * $wall);
}
// The clear in $arena this round, or null: ['def', 'used' => the attackers that make it, 'buffOn' => who takes the leader's buff (null: no
// buff needed), 'value']. An unshielded lone Sentinel only — a Shield is a Saboteur's to break (_SWUBotSaboteurSentinelGain).
function _SWUBotSentinelClearPlan(int $seat, string $arena, array $W): ?array {
    $def = _SWUBotLoneSentinel($seat, $arena);
    if ($def === null || intval($def['shields']) > 0) return null;
    [$atk, $wall] = _SWUBotWalledAttackers($seat, $arena, $def);
    $mc = _SWUBotMinimalClear($seat, $atk, max(1, intval($def['remaining'])), _SWUBotLeaderPhaseBuff($seat));
    if ($mc === null) return null;
    return ['def' => $def, 'used' => $mc['used'], 'buffOn' => $mc['buffOn'], 'value' => _SWUBotSentinelClearValue($def, $wall, $W)];
}
// The attack half: a surviving non-lethal hit by an attacker IN the clear is its share (attack / HP) of the kill — nothing while the clear
// still waits for the leader's buff (the buff goes first; the leader half below), and nothing for an attacker the clear leaves for the base.
function _SWUBotSentinelClearShare(int $seat, array $att, array $W): float {
    $plan = _SWUBotSentinelClearPlan($seat, strval($att['arena']), $W);
    if ($plan === null || $plan['buffOn'] !== null || empty($plan['used'][$att['uid']]) || SWUBotCombatOutcome($att, $plan['def']) !== 'bounce') return 0.0;
    _SWUBotFired('sentinelclear', $seat);
    return min(1.0, intval($att['attackPower']) / max(1, intval($plan['def']['remaining']))) * $plan['value'];
}
// The leader half: the buff the clear is waiting for is worth the clear.
function _SWUBotSentinelClearBuffValue(int $seat, array $W): float {
    if (_SWUBotLeaderPhaseBuff($seat) <= 0) return 0.0;
    $best = 0.0;
    foreach (['Ground', 'Space'] as $ar) {
        $plan = _SWUBotSentinelClearPlan($seat, $ar, $W);
        if ($plan !== null && $plan['buffOn'] !== null) $best = max($best, $plan['value']);
    }
    if ($best > 0) _SWUBotFired('sentinelclearbuff', $seat);
    return $best;
}
// The buff's target: the clear's chosen member (the decision branch gives it the pick).
function _SWUBotSentinelClearBuffTarget(int $seat, array $v, array $W): bool {
    $plan = _SWUBotSentinelClearPlan($seat, strval($v['arena']), $W);
    return $plan !== null && $plan['buffOn'] !== null && intval($plan['buffOn']) === intval($v['uid']);
}
// A SABOTEUR attacker's choice between the base and the lone Sentinel walling its arena (owner, shielded-Gideon line 2026-10-13: "Saboteur
// Neel into Moff to break shield and deal 2 damage into it. then a buffed BD-1 can clear and Luke can still hit 2 to base ready. so same
// damage to base but higher valued since it cleared a shielded Sentinel"). Each option is what the round then does: the base damage dealt
// (the attacker's own if it goes face, plus the smallest clear's leftovers) and the clear's value if one exists. Counts the unit the
// attacker's own On Attack readies (ASH_248 Neel's grant → the payoff in hand) when it plays into this arena. Returns the Sentinel option
// minus the base option (> 0: hit the Sentinel), or null when it does not apply. Ties go to the base.
function _SWUBotSaboteurSentinelGain(int $seat, array $att, array $W): ?array {
    if (empty($att['saboteur'])) return null;
    $def = _SWUBotLoneSentinel($seat, strval($att['arena']));
    if ($def === null || intval($def['remaining']) <= intval($att['attackPower'])) return null;   // it kills alone: the kill path prices that
    [$atk, $wall] = _SWUBotWalledAttackers($seat, strval($att['arena']), $def, intval($att['uid']));
    // The readied payoff, when this attack arms a "next unit you play this phase … enters play ready" grant.
    if (function_exists('_SWUBotNeelPayoff') && preg_match('/On Attack[^.]*next unit you play this phase with (\d+) or less power enters play ready/i', strval(CardText($att['cardID'])), $m)) {
        $j = _SWUBotNeelPayoff($seat, intval($m[1]), SWUTotalPaymentCapacity($seat), null, _SWUBotNeelFriendMax($seat));
        $o = $j === null ? null : (GetHand($seat)[$j] ?? null);
        if ($o !== null && _SWUBotPlayArena(strval($o->CardID)) === strval($att['arena'])) {
            $pid = strval($o->CardID); $text = strval(CardText($pid));
            $atk[-1 - $j] = ['attack' => intval(CardPower($pid)) + (preg_match('/\bRaid (\d+)/i', $text, $r) ? intval($r[1]) : 0), 'power' => intval(CardPower($pid))];
        }
    }
    $buff = _SWUBotLeaderPhaseBuff($seat);
    $clearV = _SWUBotSentinelClearValue($def, $wall, $W);
    $hp = intval($def['remaining']);
    // Base: my damage to the base; then a clear (an unshielded Sentinel) with the rest.
    $baseOpt = $W['base'] * intval($att['attackPower']);
    if (intval($def['shields']) === 0 && ($mc = _SWUBotMinimalClear($seat, $atk, $hp, $buff)) !== null) $baseOpt += $clearV + $W['base'] * $mc['face'];
    // Sentinel: Saboteur breaks the Shields, my hit lands, the rest clear what is left.
    $sentOpt = 0.0;
    if (($mc = _SWUBotMinimalClear($seat, $atk, $hp - intval($att['attackPower']), $buff)) !== null) $sentOpt = $clearV + $W['base'] * $mc['face'];
    return ['def' => $def, 'gain' => $sentOpt - $baseOpt];
}

// Feature 'observertax' (p41): the base damage $victim takes for each of its units defeated — the sum of N over the opponents'
// units reading "When an enemy unit is defeated: Deal N damage to its controller's base" (LOF_130 HK-47) that still have
// their abilities.
function _SWUBotObserverPings(int $victim): int {
    $n = 0;
    foreach (OpponentsOf($victim) as $o) {
        foreach (SWUBotUnits(intval($o)) as $u) {
            if (function_exists('LostAbilities') && LostAbilities($u['obj'])) continue;
            if (preg_match("/When an enemy unit is defeated: Deal (\\d+) damage to its controller's base/i", strval(CardText($u['cardID'])), $m))
                $n += intval($m[1]);
        }
    }
    return $n;
}

// Feature 'observertax' (p41): what losing attacker $att costs its base through the opponents' HK-47s — a point of base damage
// each, and the game when the pings reach the base's remaining HP (Ninin vs Wicket Green R11: Wicket died into HK-47 at 1 HP).
const SWU_BOT_OBSERVER_LETHAL = 100.0;
function _SWUBotObserverTax(array $att, array $W): float {
    return SWUBotLeverChain('observertax', _SWUBotObserverTaxCore($att, $W), $att, $W);   // lever registry (BotLevers.php)
}
function _SWUBotObserverTaxCore(array $att, array $W): float {
    if (!SWUBotFeatureOn('observertax')) return 0.0;
    $seat = intval($att['controller']);
    $pings = _SWUBotObserverPings($seat);
    if ($pings <= 0) return 0.0;
    return $pings >= SWUBaseRemainingHp($seat) ? SWU_BOT_OBSERVER_LETHAL : $W['base'] * $pings;
}

// Feature 'splitpop' (p32) — what popping one Shield on unit $v is worth, from $seat's view. Owner rule of thumb
// (2026-10-04): "see a shield on a unit as adding +P power to the unit for each shield, since it can tank that many hits,
// P being its current power. Popping a shield on a 4-power unit, especially a Sentinel, is very valuable. A shield on a
// 3-power, 1hp unit is not so valuable since 1 indirect ping or 1 Weakness token can clear that unit. That unit's value
// goes down if I have a Saboteur on the board or an ambushing Saboteur in hand like Fennec Shand."
// So: chip × current power (one chip per point of the hit it would absorb), × 1.5 on a Sentinel. Floored to ONE chip when
// the Shield barely protects: a 1-HP unit (a Weakness token or an indirect point clears it through the Shield), or when
// the side that attacks it ignores Shields anyway — for an enemy unit, my Saboteur in its arena or an Ambush Saboteur in
// my hand; for my own unit, an enemy Saboteur in play (their hand is hidden).
function _SWUBotShieldPopValue(int $seat, array $v, array $W, bool $enemy): float {
    $chip = $W['chip'];
    if (intval($v['remaining']) <= 1) return $chip;
    // Who attacks this unit: me, for an enemy unit; my opponents (OpponentsOf — a Team Suns teammate is not one), for mine.
    $attackers = $enemy ? [$seat] : OpponentsOf($seat);
    foreach ($attackers as $a) {
        foreach (SWUBotUnits(intval($a)) as $u) if ($u['saboteur'] && $u['arena'] === $v['arena']) return $chip;
        if ($enemy) {
            foreach (GetHand(intval($a)) as $h) {
                if (!empty($h->removed)) continue;
                $t = strval(CardText(strval($h->CardID)) ?? '');
                if (preg_match('/\bAmbush\b/', $t) && preg_match('/\bSaboteur\b/', $t)) return $chip;
            }
        }
    }
    return $chip * max(1, intval($v['power'])) * (!empty($v['sentinel']) ? 1.5 : 1.0);
}

// A split-damage answer ("mz:a,mz:b", MZSPLITASSIGN), part by part: an enemy unit defeated is worth kill × its
// value, an enemy unit only damaged chip × the damage, the enemy base base × the damage; my own units and base
// cost the mirror (a lost unit loss × value; my base SWU_BOT_OWN_BASE_DAMAGE a point, whatever the style — the
// style weights say how much I want to HIT a base, not how much I can afford to take). A defeated unit on either
// side counts 0.5 more: a body on the board. $unpreventable (indirect damage, CR 35.3) ignores Shields; otherwise
// a Shield absorbs the whole instance. Feature 'splits'.
const SWU_BOT_OWN_BASE_DAMAGE = 0.5;
const SWU_BOT_SPLIT_WASTED_POINT = 0.01;   // 'splitpop': a point a Shield absorbs past the one that popped it — a tie-breaker, not a value
function _SWUBotSplitScore(int $seat, string $candidate, array $W, bool $unpreventable): float {
    $s = 0.0; $toBase = [];
    foreach (explode(',', $candidate) as $pair) {
        $bits = explode(':', $pair);
        if (count($bits) < 2) continue;
        $mz = trim($bits[0]); $amt = intval($bits[1]);
        if ($amt <= 0) continue;
        $enemy = SWUBotIsEnemyMz($seat, $mz);   // owner seat, not a "their" prefix (p{n} at 3-4 seats)
        if (str_contains($mz, 'Base')) {
            $s += $enemy ? $W['base'] * $amt : -SWU_BOT_OWN_BASE_DAMAGE * $amt;
            if ($enemy) $toBase[$mz] = ($toBase[$mz] ?? 0) + $amt;
            continue;
        }
        $v = SWUBotViewForMz($seat, $mz);
        if ($v === null) continue;
        // A Shield absorbs the whole instance — but popping it is worth what the Shield was worth ('splitpop', p32). Scored
        // 0, a pop tied with dumping the same point into an overkill.
        // ONE point pops ONE Shield, whatever is assigned: a target's share of a split is one damage instance, and a Shield
        // prevents the whole instance — a unit with 2 Shields still has one left after it. Every point past the first is
        // wasted, so it costs a little (owner: "don't waste 2 of the split on it. 1 ping is enough to pop one of the
        // shields"); without the cost a wasted point scored 0 and could tie with a point spent somewhere useful.
        if (!$unpreventable && $v['shields'] > 0) {
            if (SWUBotFeatureOn('splitpop')) {
                $s += ($enemy ? 1 : -1) * _SWUBotShieldPopValue($seat, $v, $W, $enemy) - SWU_BOT_SPLIT_WASTED_POINT * ($amt - 1);
            }
            continue;
        }
        $part = 0.0;
        if (SWUBotDamageKills($v, intval($amt))) $part = ($enemy ? $W['kill'] : -$W['loss']) * SWUBotUnitValue($v) + ($enemy ? 0.5 : -0.5);
        elseif (!$enemy && SWUBotProposalOn('indirectsoak') && _SWUBotSoakIntoReach($seat, $v, $amt)) $part = -SWU_BOT_SOAK_LOSS * $W['loss'] * SWUBotUnitValue($v);
        else $part = ($enemy ? 1 : -1) * $W['chip'] * $amt;
        // lever registry: what a share of the split landing on MY OWN unit costs (lever 'doomedsoak' prices a unit that dies anyway as fodder).
        if (!$enemy) $part = floatval(SWUBotLeverChain('splitown', $part, $seat, $v, $amt, $W));
        $s += $part;
    }
    // Feature 'splitlethal' (p33, bug #1126): points that FINISH an enemy base are the game, not W['base'] each — game 1485163's
    // Devastator spread 4 indirect over two kills while the Krennic base sat on 4 HP. "theirBase" is the opponent (the first
    // one at 3-4 seats); "p<n>Base" names its seat.
    if (SWUBotFeatureOn('splitlethal')) {
        foreach ($toBase as $mz => $amt) {
            $owner = preg_match('/^p(\d+)/', $mz, $pm) ? intval($pm[1]) : (SWUBotOpponents($seat)[0] ?? 0);
            if ($owner > 0 && $amt >= SWUBaseRemainingHp($owner)) $s += SWU_BOT_PING_LETHAL;
        }
    }
    return $s;
}

// '@try-indirectsoak' (2026-10-07 gap screen): $amt damage on my unit $v takes it from out of the reach of the strongest enemy unit in its
// arena to within it (remaining <= that power) — it is then a likely loss, not chip (Krennic vs Boba Blue: indirect soaked onto Moff Gideon,
// then Marrok killed him; diagnosis .claude/tmp/diag_boba). An arena with no enemy unit: nothing can finish it.
const SWU_BOT_SOAK_LOSS = 0.75;
function _SWUBotSoakIntoReach(int $seat, array $v, int $amt): bool {
    $reach = 0;
    foreach (SWUBotOpponents($seat) as $o) foreach (SWUBotUnits(intval($o)) as $u) if ($u['arena'] === $v['arena']) $reach = max($reach, intval($u['attackPower']));
    return $v['remaining'] > $reach && $v['remaining'] - $amt <= $reach;   // reach 0 would need a lethal share, priced above as a loss
}

// Continuations whose target is HURT (an enemy is the good pick) vs HELPED (a friendly is).
// ⚠ 'DEAL_UNIT_DAMAGE' was MISSING here until 2026-09-29 (prod bug #1100, game 1402804: the bot used Luke
// JTL_012's mandatory "deal 1 damage to a unit" Action with no enemy units on board and killed its own
// Y-Wing). It is the most common continuation in the tree — 141 sites, against 102 across all five that were
// listed — so the refusal guard in _SWUBotAbilityValue was blind to more call sites than it covered.
// The target PICKER was never blind: its classifier (below, ~:257) falls back to _SWUBotTooltipEffect(),
// which reads "Deal_1_damage_to_a_unit" as hostile. Only the ACTIVATION guard had no such fallback.
const SWU_BOT_HOSTILE_CONTINUATIONS    = ['DEFEAT_UNIT', 'DEAL_TARGET', 'BOUNCE_UNIT', 'GIVE_WEAKNESS', 'EXHAUST_UNIT', 'DEAL_UNIT_DAMAGE'];
// ⚠ 'LAW_006#0' (Vel Sartha's "give an Experience token to a unit") is a card-OWN continuation, so the verb list never
// matched it: with every candidate an enemy unit the activation guard didn't fire and the bot handed the human an
// Experience AND a Credit (Petranaki P-39, 2026-11-27). It helps its target exactly like GIVE_EXPERIENCE.
const SWU_BOT_BENEFICIAL_CONTINUATIONS = ['GIVE_EXPERIENCE', 'GIVE_SHIELD', 'GIVE_ADVANTAGE', 'HEAL_TARGET', 'READY_UNIT', 'LAW_006#0'];

function _SWUBotContinuationHead(array $ctx): string {
    return explode('|', strval(($ctx['following'] ?? [])[0] ?? ''))[0];
}

// A pending decision's attacker: the attack-target prompt's SWUResolveAttack param, or an Ambush's
// "SWUAmbushAnswer|{mz}|{targets}".
function _SWUBotDecisionAttacker(array $ctx): ?array {
    $mz = SWUBotAttackerMz($ctx);
    if ($mz === null) {
        foreach ((array)($ctx['following'] ?? []) as $p) {
            if (str_starts_with(strval($p), 'SWUAmbushAnswer|')) { $mz = explode('|', strval($p))[1] ?? null; break; }
        }
    }
    return $mz !== null ? SWUBotViewForMz(intval($ctx['seat']), $mz) : null;
}

function _SWUBotControlsReadyVehicle(int $seat): bool {
    foreach (SWUBotUnits($seat) as $v) { if ($v['ready'] && TraitContains($v['obj'], 'Vehicle')) return true; }
    return false;
}

// Choose_trigger_to_resolve: buffs before the attack — Ambush and Support wait. The LOF_231 Darth Tyranus
// exception (spec): a Shielded trigger whose unit's pending Ambush already has a kill-survive target without
// the Shield goes AFTER the Ambush, so the Shield is still there afterwards. HMW_216 Insurgent Camp ("ready that
// unit") also goes after the played unit's own Ambush: the Ambush readies it anyway, so a Camp resolved first is
// spent for nothing, while one resolved after readies the unit post-attack.
function _SWUBotTriggerScore(array $ctx, string $candidate): float {
    if (!preg_match('/EffectStack-(\d+)$/', $candidate, $m)) return 0.0;
    $stack = GetEffectStack();
    $e = $stack[intval($m[1])] ?? null;
    if ($e === null) return 0.0;
    $type = strval($e->TriggerType ?? '');
    if ($type === 'Ambush' || $type === 'Support') return 0.0;
    // Feature 'tokenfirst' (p42): a trigger that gives the played unit a token ("…give an Advantage token to that unit", ASH_017 Greef)
    // goes before the unit's own triggers, which may use it (ASH_171 Pegasus Tri-Wing: "defeat a friendly upgrade. If you do, ready this
    // unit" — it resolved first 645 of 645 times and never saw Greef's token).
    if (SWUBotFeatureOn('tokenfirst') && preg_match('/^([A-Z0-9]+_[A-Z0-9]+)(#\d+)?$/', $type, $tm)
        && preg_match('/give an? \w+ token to that unit/i', strval(CardText($tm[1])) . ' ' . strval(CardDeployText($tm[1])))) return 1.2;
    if ($type === 'Shielded') {
        $mz = explode('|', strval($e->Params ?? ''))[0];
        foreach ($stack as $o) {
            if ($o === $e || !empty($o->removed) || strval($o->TriggerType ?? '') !== 'Ambush') continue;
            if (intval($o->Controller) !== intval($e->Controller) || explode('|', strval($o->Params ?? ''))[0] !== $mz) continue;
            $att = SWUBotViewForMz(intval($ctx['seat']), $mz);
            if ($att === null) break;
            foreach (SWUBotAttackTargets(intval($ctx['seat']), $att)['units'] as $u) {
                if (SWUBotCombatOutcome($att, $u) === 'kill-survive') return -1.0;
            }
        }
    }
    if ($type === 'HMW_216') {   // Params = the played unit's UID; an Ambush carries "mz|uid"
        $uid = strval($e->Params ?? '');
        foreach ($stack as $o) {
            if ($o === $e || !empty($o->removed) || strval($o->TriggerType ?? '') !== 'Ambush') continue;
            if (intval($o->Controller) === intval($e->Controller) && (explode('|', strval($o->Params ?? ''))[1] ?? '') === $uid) return -1.0;
        }
    }
    return 1.0;
}


// Feature 'readythreat' (p57, owner 2026-10-20): "a ready unit should be worth more to a defensive strategy … if a 5/4 is exhausted and a
// 3/3 is ready and i have no sentinel, then i should hit the 3/3 if i can trade or survive the kill." For a CONTROL seat (soft or hard), a
// READY enemy unit the attack kills (kill-survive or trade) is worth its current attack power more, in kill currency — W['kill'] x power,
// the attack it still has this round — when no friendly Sentinel stands in its arena to take that attack. A ready 3/3 (value 2) then
// prices as 5, level with an exhausted 5/4 (value 5), and 'readytie' sends the tie to the ready one.
function _SWUBotReadyThreatPremium(array $ctx, int $seat, array $att, array $def, array $W): float {
    if (!SWUBotFeatureOn('readythreat') || empty($def['ready']) || SWUBotStyleRank(strval($ctx['style'] ?? '')) < 3) return 0.0;
    if (!in_array(SWUBotCombatOutcome($att, $def), ['kill-survive', 'trade'], true)) return 0.0;
    foreach (SWUBotUnits($seat) as $mine) if (!empty($mine['sentinel']) && $mine['arena'] === $def['arena']) return 0.0;
    return floatval($W['kill']) * max(0, intval($def['attackPower']));
}

function SWUBotScoreAction(array $ctx, array $action, int $index): float {
    $seat = intval($ctx['seat']);
    $W = SWUBotWeights(strval($ctx['style']), $seat);
    $c = strval($action['cardID'] ?? '');

    if (($ctx['kind'] ?? '') !== 'decision') {
        switch (SWUBotActionKind($action)) {
            case 'pass':       return 0.0;
            case 'initiative':
                // 2026-10-11 Krennic workshop, proposal 'claimspent' (owner Q2): a control-wing seat claims only when it is free — the
                // opponent has nothing left this round — and otherwise PASSES, keeping the right to answer what they do next. The fallback's
                // flat +0.05 over pass made 239 of 279 traced Krennic claims. A claim-draw leader (Mando: owner-ruled claim plan) is exempt.
                if (SWUBotProposalOn('claimspent') && _SWUBotClaimDrawCost($seat) === null
                    && SWUBotRacingRank(strval($ctx['style'] ?? ''), $seat) >= 3 && !_SWUBotOpponentSpent($seat)) return -0.01;
                $iv = SWUBotFeatureOn('mandoclaim') ? _SWUBotClaimDrawInitiative($ctx, $seat, $W) : $W['initiative'];
                $iv = SWUBotLeverChain('initiative', $iv, $ctx, $seat, $W);   // lever registry
                if (SWUBotFeatureOn('actionbeforeclaim') && ($cv = _SWUBotClaimWaitsForAction($ctx, $seat)) !== null) return min($iv, $cv);
                return $iv;
            case 'deploy':     if (_SWUBotDeployStrikeWaits($seat)) return -0.4;   // 'deploystrike' (p39)
                               if (_SWUBotEngineLeaderStaysHome($ctx, $seat)) return -0.4;   // proposal 'enginedeploy' (end of file)
                               if (_SWUBotKyloReplayReady($seat)) { _SWUBotFired('kylodeploy', $seat); return 3.0; }      // feature 'kyloengine' (p52)
                               if (_SWUBotChewieDeployNow($seat)) { _SWUBotFired('chewiedeploy', $seat); return 3.0; }    // feature 'chewieline' (p52)
                               if (_SWUBotLandoBombFlip($ctx, $seat)) { _SWUBotFired('landoflipbomb', $seat); return 3.0; } // feature 'landoflipbomb' (p53)
                               $dv = $W['deploy'] + (SWUBotFeatureOn('enablers') ? _SWUBotDeployDiscount($seat, $action, $W) : 0.0)
                                                  + (SWUBotFeatureOn('pilotdeploy') ? _SWUBotPilotDeployValue($seat, $action, $W) : 0.0)
                                                  + (SWUBotFeatureOn('plotdeploy') ? _SWUBotPlotDeployValue($seat, $W) : 0.0);
                               // Feature 'deployswing' (p42): racing, + the attack the deployed leader unit (it enters ready) makes this turn.
                               // Before the holds below, which must still cap it.
                               if (SWUBotFeatureOn('deployswing') && (SWUBotProposalOn('deployswingall') || _SWUBotRaceIsOn($seat))) $dv += _SWUBotDeploySwingValue($ctx, $action, $W);
                               // Feature 'supportfirst' (p42): a Support deploy carries the planned Support attacker's attack.
                               if (SWUBotFeatureOn('supportfirst')) $dv += _SWUBotSupportDeployValue($ctx, $action, $W);
                               $dv = SWUBotFeatureOn('deployreplay') ? _SWUBotDeployReplayScore($ctx, $action, $dv, $W) : $dv;
                               // PROPOSAL 'deploysafe' (2026-10-12): midrange / control does not deploy a leader unit that dies at the opponent's
                               // next action, unless the deploy itself defeats an enemy unit.
                               if (SWUBotProposalOn('deploysafe') && SWUBotRacingRank(strval($ctx['style'] ?? ''), $seat) >= 2 && _SWUBotDeployUnsafe($ctx, $action)) $dv = min($dv, -0.4);
                               // Feature 'actionfirst' (p42): the same leader's front Action, while it is worth using, goes before the deploy.
                               if (SWUBotFeatureOn('actionfirst') && ($af = _SWUBotDeployWaitsForAction($ctx, $action)) !== null) $dv = min($dv, $af);
                               // Feature 'landoflip' (p42): a "defeat a friendly Credit token … create 3" deploy never goes with 0 Credits.
                               if (SWUBotFeatureOn('landoflip') && ($fl = _SWUBotActionLeaderOfDeploy($seat, $action)) !== null && _SWUBotCreditFlipLeader($fl)
                                   && _SWUBotUsableCredits($seat) === 0) $dv = min($dv, -0.4);
                               return SWUBotLeverChain('deploy', $dv, $ctx, $seat, $action, $W);   // lever registry
            case 'leader-ability': if (_SWUBotKeepBodyHolds($seat)) return -0.4;   // 'keepbody' (p40)
                               $av = _SWUBotAbilityValue($ctx, $action, $W);
                               // Feature 'sachealwait' (p49, BotCreditEngine.php): the Credit Action yields to every other worthwhile action while the
                               // unit it would take would heal an undamaged base — after the opponent's attacks the heal lands. Stays above PASS.
                               if ($av > 0.0 && function_exists('SWUBotCreditSacShouldWait') && empty($GLOBALS['SWUBotSacWaitDepth']) && SWUBotCreditSacShouldWait($seat)) {
                                   $GLOBALS['SWUBotSacWaitDepth'] = 1;
                                   try {
                                       $other = 0.0;
                                       foreach ($ctx['actions'] as $k2 => $a2) {
                                           if ($a2 === $action || in_array(SWUBotActionKind($a2), ['pass', 'initiative'], true)) continue;
                                           $other = max($other, SWUBotScoreAction($ctx, $a2, $k2));
                                       }
                                   } finally { $GLOBALS['SWUBotSacWaitDepth'] = 0; }
                                   if ($other > 0.1) { _SWUBotFired('sachealwait', $seat); $av = min($av, $other - 0.01); }
                               }
                               // FEATURE 'koskaorder' (p52, 2026-10-16, G3-15): the Credit Action goes before a castable Koska Reeves while nothing friendly died.
                               if (SWUBotFeatureOn('koskaorder') && SWUTeamFlagCount($seat, 'SWU_FRIENDLY_DEFEATED') === 0 && SWUBotCreditSacLeaderFront($seat) !== null
                                   && _SWUBotKoskaCastable($ctx, $seat)) { _SWUBotFired('koskasac', $seat); $av = max($av, 0.6); }
                               // PROPOSAL 'popfirst' (BotCreditEngine.php): the Action waits for its pick's Shield-pop attack.
                               if ($av > 0.0 && SWUBotProposalOn('popfirst') && ($pf = SWUBotCreditPopFirstLine($seat)) !== null) {
                                   $popScore = SWUBotTargetValue($pf[0], $pf[1], $W);
                                   if ($popScore > 0.1) $av = min($av, $popScore - 0.01);
                               }
                               // Feature 'sentinelclear' (p48): the leader buff a Sentinel clear is waiting for goes first.
                               if (SWUBotFeatureOn('sentinelclear') && SWUBotRacingRank(strval($ctx['style'] ?? ''), $seat) <= 1) {
                                   $sc = _SWUBotSentinelClearBuffValue($seat, $W);
                                   // FEATURE 'sentinelclearfloor' (p55): with no buff to clear for, the clear value is 0 and max() LIFTED a waiting
                                   // (negative) Action to 0 — a tie with PASS that the lower index (the Action) won: Hemlock's target-less Action
                                   // then landed its mandatory Weakness on my own unit (nb002 R15). Only a real buff value raises the Action.
                                   if (!SWUBotFeatureOn('sentinelclearfloor') || $sc > 0.0) $av = max($av, $sc);
                               }
                               return $av;
            case 'unit-action': case 'base-epic': return _SWUBotAbilityValue($ctx, $action, $W);
            case 'attack':
                $att = SWUBotViewForMz($seat, SWUBotActionMz($action));
                if ($att === null) return 0.0;
                $best = null;
                foreach (SWUBotAllowedTargets($ctx, $att) as [$k, $u]) {
                    $tv = SWUBotTargetValue($att, $k === 'base' ? null : $u, $W);
                    // Group p63 'tsfocus': which base, and the leader's Sentinel.
                    $tv = $k === 'base' ? _SWUBotTSBaseValue($seat, $att, $W, $tv) : $tv + _SWUBotTSSentinelChipValue($seat, $att, $u, $W);
                    $best = $best === null ? $tv : max($best, $tv);
                }
                $guides = $ctx['_guides'] ?? _SWUBotGuides($ctx);
                $score = ($best ?? 0.0) + (in_array(strval($action['cardID'] ?? ''), $guides['attackFirst'], true) ? $W['attackFirst'] : 0.0);
                // FEATURE 'mandodrawattack' (p53, 2026-10-17, G1-40): deployed Mando's "On Attack: If you have the initiative, you may draw" — 39% of his
                // attacks came without it (331 after the opponent claimed that round). While I hold it, the attack carries the draw.
                if (SWUBotFeatureOn('mandodrawattack') && !empty($att['isLeader']) && strval($att['cardID'] ?? '') === 'ASH_014' && function_exists('_SWUHasInitiative')
                    && _SWUHasInitiative($seat)) { _SWUBotFired('mandodrawattack', $seat); $score += floatval($W['draw'] ?? 1.0) * SWUBotDrawMultiplier($seat); }
                // FEATURE 'armorerengine' (p52, 2026-10-16, G2-06): an Improvised Identity host's plain attack waits for its Action (which attacks too).
                if (_SWUBotIdentityHost($seat, SWUBotActionMz($action)) !== null) {
                    $hmz = SWUBotActionMz($action);
                    if (_SWUBotFind($ctx, fn($a) => SWUBotActionKind($a) === 'unit-action' && SWUBotActionMz($a) === $hmz) !== null) return -0.4;
                }
                // Feature 'enablerfirst' (Bug Report game 1647080): an On Attack "next unit you play this phase" grant is worth what it adds
                // to the payoff in hand — and the go-wide guide may start its line with this swing (SWUBotAggroMaxUnitsPick).
                if (SWUBotFeatureOn('enablerfirst')) $score += _SWUBotAttackEnablerBonus($seat, strval($att['cardID'] ?? ''), $W);
                if ($guides['maxUnits'] === strval($action['cardID'] ?? '')) $score += $W['maxUnits'];
                // Feature 'sentinelclear' (p48): an aggro hit that softens the lone Sentinel this round's attacks can clear is its share of the kill.
                if (SWUBotFeatureOn('sentinelclear') && SWUBotRacingRank(strval($ctx['style'] ?? ''), $seat) <= 1) $score += _SWUBotSentinelClearShare($seat, $att, $W);
                // Feature 'healwaste' (p42): a Restore N attack with less than N damage on my base wastes the restore — it waits, by what it wastes,
                // while an enemy unit is ready to hit my base first (owner: "sometimes best to let the opponent attack first when you have 0
                // damage on base if you can restore 1 or 2 after their hit"). Rule 8 still sends it before the round ends.
                if (SWUBotFeatureOn('healwaste') && ($wasted = _SWUBotRestoreWasted($seat, $att)) > 0) $score -= $wasted * $W['heal'];
                // Feature 'unitedge' (p42): the unit play that switches on "While you control more units than an opponent" goes first.
                if (SWUBotFeatureOn('unitedge') && ($edgePlay = _SWUBotUnitEdgePlay($ctx, $att)) !== null) $score = min($score, $edgePlay - 0.01);
                // Feature 'forceregen' (p42): holding the Force, a refilling Force-unit attack waits for the Force spender worth using now.
                if (SWUBotFeatureOn('forceregen') && !SWUBotProposalOn('forcerefillonly') && PlayerHasTheForce($seat) && _SWUBotAttackRefillsForce($seat, $att)
                    && ($sp = _SWUBotForceSpenderScore($ctx)) !== null) $score = min($score, $sp - 0.01);
                return SWUBotLeverChain('attack', $score, $ctx, $seat, $att, $action, $W);   // lever registry
            case 'play':
                $i = intval(substr(SWUBotActionMz($action), strlen('myHand-')));
                $obj = GetHand($seat)[$i] ?? null;
                if ($obj === null) return 0.0;
                $cid = strval($obj->CardID ?? '');
                // A hand-size attack event is worth the attack it makes (feature 'anvader', p29). With nothing behind it in
                // hand it is a plain attack that spends a card — the ordinary pricing (and the dud gate) judge that.
                if (SWUBotFeatureOn('anvader') && _SWUBotIsHandSizeAttackEvent($cid)) {
                    $h = count(array_filter(GetHand($seat), fn($o) => $o !== null && empty($o->removed))) - 1;
                    // No ready unit: NULL, and the dud gate below holds an attack event that cannot attack.
                    // FEATURE 'anfix' (p69, levers/teamread_anfix.php): the swing goes through the play levers ('finisherhold' holds it short of lethal).
                    if ($h > 0 && ($swing = _SWUBotHandSwingBest($ctx, $seat, $h, $W)) !== null)
                        return SWUBotFeatureOn('anfix') ? SWUBotTrAnfixPrice($swing, $ctx, $seat, $cid, $h, $action, $W) : $swing;
                }
                // An effect event that would change nothing, or too little, on the enemy side is held (feature 'dudgate').
                // Feature 'anakinpitch' (p42): …unless it switches on an Anakin half with an Anakin in hand to cash it.
                $anakin = SWUBotFeatureOn('anakinpitch') ? _SWUBotAnakinPitchValue($seat, $i, $cid, $W) : 0.0;
                if (SWUBotFeatureOn('dudgate') && _SWUBotIsEffectEvent($cid) && !($anakin > 0.0 && (SWUBotProposalOn('pitchdeck') || _SWUBotAnakinInHand($seat)))
                    && _SWUBotEventIsDud($seat, $action, $cid, $W)) return -0.5;
                // Any other event the ENGINE would log as "had no effect" (feature 'noeffect'; the Armorer fixture's
                // round-1 Reforge with no friendly upgrade to defeat).
                if (SWUBotFeatureOn('noeffect') && str_contains(strval(CardType($cid)), 'Event') && !_SWUBotIsEffectEvent($cid)
                    && _SWUBotEventHadNoEffect($seat, $action, $cid, $W)) return -0.5;
                // A play whose best line still helps the opponent is held (feature 'nogift'; Bug #1066, Perseverance
                // with only an enemy unit to heal and shield).
                // An upgrade with an owner-ruled host policy (feature 'hostpolicy'): held when no legal host is one it
                // may go on; otherwise its side of the table is already decided, so it is not re-judged as a gift (a
                // Bounty on an enemy unit reads as "+1 upgrade" to the gift read).
                $policyHosts = SWUBotFeatureOn('hostpolicy') ? _SWUBotPolicyHosts($seat, $cid) : null;
                if ($policyHosts !== null && empty($policyHosts)) return -0.5;
                if ($policyHosts === null && SWUBotFeatureOn('nogift') && _SWUBotPlayIsGift($seat, $action, $cid, $W)) return -0.5;
                // PROPOSAL 'flipholdhand' (owner 2026-10-19): a FLIP-DEPENDENT Plot card waits in hand for the resources while the leader is
                // undeployed — see _SWUBotFlipHandHold.
                if (SWUBotProposalOn('flipholdhand') && _SWUBotFlipHandHold($seat, $cid)) { _SWUBotFired('flipholdhand', $seat); return -0.5; }
                $v = _SWUBotPlayValue($seat, $cid, $W) + $anakin;
                // Play an enabler BEFORE the unit it improves (feature 'enablerfirst').
                if (SWUBotFeatureOn('enablerfirst')) $v += _SWUBotEnablerFirstBonus($seat, $action, $cid, $W);
                // Feature 'discountfirst' (p40): a static cost reducer (the Krennic unit) goes before the card it makes fit.
                if (SWUBotFeatureOn('discountfirst')) $v += _SWUBotDiscountOrderBonus($seat, $action, $cid);
                // PROPOSAL 'earlyremoval' (default OFF). _SWUBotPlayValue is TARGET-BLIND — a removal event scores
                // develop x cost + W['removal'] whether the best target is a 2-drop or a bomb. This gives it a target.
                // 'threatholdall' (default OFF) lifts the control-wing gate on the shipped p5 hold.
                if ((SWUBotProposalOn('earlyremoval') || SWUBotFeatureOn('threathold') || SWUBotProposalOn('restrictedearly'))
                    && (SWUBotStyleRank(strval($ctx['style'] ?? '')) >= 3 || SWUBotProposalOn('threatholdall'))) {
                    $held = _SWUBotEarlyRemovalAdjust($seat, $cid, $v, $W);
                    if ($held === null) return -0.5;
                    $v = $held;
                }
                // PROPOSAL 'holdanswers', play half (owner, Q2-D): "Barriss Offee will not be valuable here because they
                // most likely won't damage your ground units with their own units. and since you are not playing the
                // aggro, then you do not need Advantage tokens to race with." Control wing: a heal that targets a UNIT
                // earns nothing while none of my units is damaged, and Advantage tokens earn nothing while not racing.
                if (SWUBotProposalOn('holdanswers') && SWUBotStyleRank(strval($ctx['style'] ?? '')) >= 3) {
                    $t = strval(CardText($cid));
                    $tags = SWUBotCardTags($cid);
                    if (in_array('heal', $tags, true) && preg_match('/heal[^.]*from a unit/i', $t) && !preg_match('/base/i', $t)
                        && !array_filter(SWUBotUnits($seat), fn($u) => $u['remaining'] < $u['hp'])) $v -= $W['heal'];
                    // 'gives-advantage' is the tags-v3 name for this exact clause: v2 folded Advantage into
                    // `buff`, and keying on `buff` alone silently stopped the deduction the moment the tag split
                    // (ASH_044 Barriss Offee went from ['buff'] to ['gives-advantage']).
                    if (array_intersect($tags, ['buff', 'gives-advantage']) && stripos($t, 'Advantage token') !== false
                        && !SWUBotIsRacing($seat, SWUBotOpponent($seat))) $v -= $W['buff'];
                }
                // PROPOSAL 'playsurvivor' (default OFF): prefer a body that SURVIVES the opponent's best attacker.
                // Control keeps trading fresh units away; a unit that dies to the first swing bought nothing.
                if (SWUBotProposalOn('playsurvivor') && str_contains(strval(CardType($cid)), 'Unit')) {
                    $hp = intval(CardHp($cid));
                    $worst = 0;
                    foreach (SWUBotEnemyUnits($seat) as $e) $worst = max($worst, intval($e['attackPower']));
                    if ($hp > 0 && $worst >= $hp) $v -= 1.0;
                }
                // PROPOSAL 'mgsentinel' — the PLAY half (owner, 2026-09-23, rulings 2 and 4). "Playing: priority
                // against aggro — a Sentinel goes down ahead of a bigger non-Sentinel body", and "play a body
                // before attacking ONLY for Sentinels; otherwise judge the board by POWER, not by body count."
                // The magnitude is W['attackFirst'] (6.00), this engine's existing "this decides the action" weight,
                // because the ruling is a PRIORITY and not a preference: a plain bonus the size of a deploy (1.50)
                // loses to any expensive body — an 8-drop Reinforcement Walker scores 6.40 against Captain Typho's
                // 1.60 — and would leave both rulings unexpressed. At 6.00 the Sentinel also outranks the attacks
                // in the same list, which is ruling 4.
                // Traced 2026-09-23: Luke ASH resourced Sentinels 32 times and played 17, while losing the board
                // every round. The resourcing half lives in BotResourcing.php.
                // ⚠ Reads the opposite way to 'sentineltiming' below, which holds a Sentinel back until the
                // attacks are done. They are alternatives, never a pair: run at most one of them in an arm.
                if (SWUBotProposalOn('mgsentinel') && SWUBotStyleRank(strval($ctx['style'] ?? '')) === 2
                    && _SWUBotHasPrintedSentinel($cid) && SWUBotOpponentIsAggroLeader($seat)) {
                    $v += $W['attackFirst'];
                }
                // PROPOSAL 'sentineltiming' (default OFF): a Sentinel is played to guard the OPPONENT'S turn, so it
                // belongs at the END of my round — while I still have attacks to make, playing it early only exposes
                // it to removal. Held back while any attack is still on offer.
                if (SWUBotProposalOn('sentineltiming') && function_exists('_SWUBotHasPrintedSentinel') && _SWUBotHasPrintedSentinel($cid)) {
                    foreach ($ctx['actions'] as $other) { if (SWUBotActionKind($other) === 'attack') { $v -= 1.0; break; } }
                }
                // A Force card without the Force: its effect cannot happen — only the body counts (feature 'force').
                if (SWUBotFeatureOn('force') && function_exists('PlayerHasTheForce') && !PlayerHasTheForce($seat) && _SWUBotNeedsTheForce($cid)) {
                    $v = $W['develop'] * intval(CardCost($cid)) + (str_contains(strval(CardType($cid)), 'Unit') ? $W['unitPlay'] : 0.0);
                    // Feature 'curveplay' (p38): the curve surplus must survive this reset, or the WITH-Force copy (which keeps
                    // its surplus) scores below the body-only copy. The pricer already prices the Force-gated effect at 0 here.
                    if (SWUBotFeatureOn('curveplay')) {
                        $v += floatval($W['curve'] ?? 0.0) * (SWUBotCurveSurplus($seat, $cid, intval(round($W['horizon'] ?? SWU_CURVE_STATIC_HORIZON))) ?? 0.0);
                    }
                }
                // A second copy of a unique unit I control defeats one (the uniqueness rule) — feature 'picks'.
                // …unless the copy in play is SPENT and this cheap copy's When Played is worth playing again (feature 'uniquereplay', p31).
                $replay = SWUBotFeatureOn('uniquereplay') && _SWUBotUniqueReplayWorthIt($seat, $cid);
                // 'uniquerefresh' (p41): only what is still intact of a WORN copy is lost — a fully worn one costs nothing to replace.
                if (SWUBotFeatureOn('picks') && !$replay && _SWUBotUniqueClash($seat, $cid))
                    $v -= ($W['develop'] * intval(CardCost($cid)) + 1.0) * (SWUBotFeatureOn('uniquerefresh') ? 1.0 - _SWUBotUniqueWear($seat, $cid) : 1.0);
                // PROPOSAL 'uniqueattackfirst' (default OFF, '@try-uniqueattackfirst'; bug report game 1647080, 2026-10-19): the copy already in play is READY and has an attack
                // worth making — playing the second copy first makes the uniqueness rule defeat it and throws that attack away (Blue Leader
                // replaced at 2 damage before it swung). Attack with it first; once it is spent the replacement is priced as before.
                if (SWUBotProposalOn('uniqueattackfirst') && _SWUBotUniqueClash($seat, $cid) && ($copy = _SWUBotUniqueCopy($seat, $cid)) !== null
                    && !empty($copy['ready']) && _SWUBotCopyHasWorthwhileAttack($ctx, $seat, intval($copy['uid']))) {
                    _SWUBotFired('uniqueattackfirst', $seat);
                    return -0.5;
                }
                // …and over an UNDAMAGED copy it gains nothing: held (feature 'unique'; owner report 2026-09-14, Bot
                // Practice game 183227 — Sabine's Masterpiece played over a healthy one). A damaged copy is a heal.
                // A refinement of 'picks', so it needs 'picks' on too (bot_picks_test compares picks on/off).
                if (SWUBotFeatureOn('picks') && SWUBotFeatureOn('unique') && !$replay && _SWUBotUniqueClash($seat, $cid) && _SWUBotUniqueCopyHealthy($seat, $cid)) return -0.5;
                $guides = $ctx['_guides'] ?? _SWUBotGuides($ctx);
                if ($guides['maxUnits'] === strval($action['cardID'] ?? '')) $v += $W['maxUnits'];
                // '@try-wipeinit' (off since 2026-12-31): a unit played into the arena of the wipe I am setting up for next round dies to it.
                // Feature 'selectivewipe' (p42): …unless that wipe is SELECTIVE ("Defeat any number of …", ASH_053 Pre Vizsla) — its player
                // picks the units, so it never takes mine (user report 2026-10-09: Krennic Blue took the initiative at 7 resources with units in hand).
                if (SWUBotProposalOn('wipeinit') && str_contains(strval(CardType($cid)), 'Unit') && ($wp = _SWUBotWipeNextRound($seat)) !== null
                    && !(SWUBotFeatureOn('selectivewipe') && _SWUBotWipeIsSelective($wp['cid']))
                    // Feature 'mitigation' (p42): …nor a unit that mitigates THIS round's damage (a Sentinel, an Ambush kill, Krennic fodder).
                    && !(SWUBotFeatureOn('mitigation') && _SWUBotMitigationPlay($seat, $cid))
                    && in_array(_SWUBotPlayArena($cid), $wp['arenas'], true)) return min($v, -0.4);
                // Feature 'disclosereserve' (p36): playing the last card my Condemn's disclose needs gives back the -6/-0.
                if (SWUBotFeatureOn('disclosereserve') && ($pts = _SWUBotDiscloseReserveCost($seat, $i)) > 0) $v -= $W['base'] * $pts;
                // Feature 'fodderfirst' (p30): the paired-defeat card waits for the cheap unit that will be its price.
                if (SWUBotFeatureOn('fodderfirst') && _SWUBotPairedDefeatWantsFodder($seat, $i, $cid)) return min($v, -0.4);
                // Feature 'etbsetup' (p31): the gated When Played waits for the cheap unit that turns it on.
                if (SWUBotFeatureOn('etbsetup') && _SWUBotEtbWantsSetup($seat, $i, $cid)) return min($v, -0.4);
                // Feature 'lockpiece' (p35): the bomb a Galen blanks waits while an attack can kill that Galen this round.
                if (SWUBotFeatureOn('lockpiece') && _SWUBotBlankedBombWaits($seat, $cid)) return min($v, -0.4);
                // Feature 'observerfirst' (p31): the kill waits for the HK-47 that turns it into base damage.
                if (SWUBotFeatureOn('observerfirst') && _SWUBotKillWaitsForObserver($seat, $i, $cid)) return min($v, -0.4);
                // Feature 'wipeaware' (p30): not into a shown per-unit wipe's lethal range.
                if (SWUBotFeatureOn('wipeaware') && ($per = _SWUBotShownPerUnitWipe($seat)) > 0 && _SWUBotPlayEntersWipeRange($seat, $action, $per)) {
                    if (!_SWUBotRebuildAfterWipe($seat)) return min($v, -0.5);
                    _SWUBotFired('rebuildafterwipe', $seat);   // proposal 'rebuildafterwipe': they spent the wipe, rebuild now
                }
                // Feature 'attackreserve' (p42): the token a ready "On Attack: You may pay N …, create a token" unit would lose.
                if (SWUBotFeatureOn('attackreserve')) $v -= SWUBotLeverNum('ATTACK_RESERVE_MULT', 1.0) * _SWUBotAttackReserveCost($seat, $obj, $W);
                // Feature 'mandoclaim' (p42): a play that spends the resource the claim's draw needs is charged that draw.
                if (SWUBotFeatureOn('mandoclaim') && ($cn = _SWUBotClaimDrawCost($seat)) !== null && SWUTotalPaymentCapacity($seat) >= $cn
                    && SWUTotalPaymentCapacity($seat) - intval(SWUComputePlayCost($seat, $obj)) < $cn) $v -= floatval($W['draw'] ?? 0.0) * SWUBotDrawMultiplier($seat) * SWUBotLeverNum('CLAIM_DRAW_MULT', 1.0);
                // Feature 'landoflip' (p42): before a "triple a Credit" leader flips, the last banked Credit is not spent.
                if (SWUBotFeatureOn('landoflip') && _SWUBotKeepsFlipCredit($seat) && _SWUBotUsableCredits($seat) - SWUBotCreditSpendFor($seat, $cid) < 1) return min($v, -0.5);
                // Feature 'forceregen' (p42): without the Force, a "When Played: You may use the Force" play waits for a refilling attack.
                if (SWUBotFeatureOn('forceregen') && !SWUBotProposalOn('forcespendonly') && preg_match(SWU_BOT_FORCE_WP_RE, strval(CardText($cid))) && !PlayerHasTheForce($seat)
                    && ($rw = _SWUBotForceRefillAttackScore($ctx, $seat)) !== null) $v = min($v, $rw - 0.01);
                // Feature 'deployfirst' (p42): a unit a deploy on offer would discount (Piett's Capital Ships) waits for that deploy.
                if (SWUBotFeatureOn('deployfirst') && _SWUBotDeployWouldDiscount($seat, $cid)) return min($v, -0.4);
                // Feature 'deploybuff' (p42): …and a unit play waits for a deploy whose leader buffs every unit played (ASH_017 Greef).
                if (SWUBotFeatureOn('deploybuff') && _SWUBotDeployBuffsPlay($seat, $cid)) return min($v, -0.4);
                // FEATURE 'maulpitch' (p44): a hard cast of the Anakin pitch waits for Maul's "play it, then defeat it" Action.
                if (_SWUBotPitchWaitsForAction($ctx, $seat, $cid)) { _SWUBotFired('maulpitch', $seat); return min($v, -0.4); }
                // FEATURE 'condetb' (p44): a gated When Played (Disposable B1, Lifetree Caravan) waits for the unit that switches it on.
                if (_SWUBotCondEtbWaits($seat, $i, $cid)) return min($v, -0.4);
                // Step 3 features (p52, end of file): plays that wait for the engine move that should go first.
                if (SWUBotFeatureOn('talzinforce') && str_contains(strval(CardType($cid)), 'Unit') && function_exists('PlayerHasTheForce') && !PlayerHasTheForce($seat)
                    && _SWUBotNeedsTheForce($cid) && _SWUBotForceRefillReady($seat)) { _SWUBotFired('talzinwait', $seat); return min($v, -0.4); }
                if ((_SWUBotKyloReplayReady($seat) || _SWUBotChewieDeployNow($seat)) && _SWUBotFind($ctx, fn($a) => SWUBotActionKind($a) === 'deploy') !== null) return min($v, -0.4);
                if (_SWUBotKoskaWaitsForSac($seat, $cid)) { _SWUBotFired('koskawait', $seat); return min($v, -0.4); }
                // Step 4a features (p53, end of file): Lando's flip round waits for the deploy; Home One / Bo-Katan premiums.
                if (_SWUBotLandoBombFlip($ctx, $seat)) { _SWUBotFired('landoflipwait', $seat); return min($v, -0.4); }
                $v += _SWUBotBombPlayBonus($seat, $cid);
                return SWUBotLeverChain('play', $v + _SWUBotWdBaitValue($seat, $cid, $W), $ctx, $seat, $cid, $action, $W);   // 'wdbait' (p46); lever registry
        }
        return -$index * 1e-6;
    }

    $tip = strval($ctx['tooltip'] ?? '');
    $type = strval($ctx['type'] ?? '');
    $head = _SWUBotContinuationHead($ctx);
    // 2026-10-15 ASH lever hunt, bug class: 'discloseanswer', 'plotpick', 'hostileexhaust' (_SWUBotPromptFixScore, end of file).
    if (($pf = _SWUBotPromptFixScore($ctx, $seat, $tip, $type, $head, $c, $W)) !== null) return $pf - $index * 1e-6;
    if (($ym = _SWUBotYodaMarkPick($seat, $tip, $c, $W)) !== null) return $ym - $index * 1e-6;   // 'yodamark' (p81)
    if (($lv = SWUBotLeverFirst('decision', $ctx, $seat, $tip, $type, $head, $c, $W)) !== null) return $lv - $index * 1e-6;   // lever registry
    // Feature 'uniquewd' (p45): the uniqueness pick inside Maul's "play it, then defeat it" defeats the OTHER copy — the played one carries
    // Maul's marker and dies to the Action anyway; defeating it instead would waste the old copy's When Defeated (and keep nothing).
    if (SWUBotFeatureOn('uniquewd') && $tip === 'Uniqueness_rule_choose_a_copy_to_defeat') {
        $marked = fn(string $mz) => in_array('HMW_016', (array)((SWUBotViewForMz($seat, $mz)['obj'] ?? null)->TurnEffects ?? []), true);
        $any = false;
        foreach ($ctx['actions'] as $a) if ($marked(strval($a['cardID'] ?? ''))) $any = true;
        if ($any) return ($marked($c) ? -1.0 : 1.0) - $index * 1e-6;
    }
    // Feature 'copypick' (p62): TS26_34 Fives' "enter play with the "When Played" abilities of another unit" — each copy as it resolves.
    if (SWUBotFeatureOn('copypick') && $c !== 'PASS' && preg_match('/^([A-Z0-9]+_[A-Z0-9]+)#/', $head, $cpm)
        && preg_match('/enter play with the \W?When Played\W? abilities of another unit/i', strval(CardText($cpm[1])))
        && ($cpv = _SWUBotCopyPickValue($seat, $action, $W)) !== null) return $cpv - $index * 1e-6;
    // Feature 'tuck' (p42): Qui-Gon's return pick (front "LOF_016#0", deployed "you may" "LOF_016#2") is the unit whose return buys the
    // best free play — never the cheapest, which "Return … to hand" read as hostile chose. A unit that buys nothing, or a losing pair,
    // scores below PASS (0), so the deployed "you may" is declined only then.
    if (SWUBotFeatureOn('tuck') && preg_match('/^([A-Z0-9]+_[A-Z0-9]+)#/', $head, $tm) && str_starts_with($tip, 'Return_a_friendly')
        && ($ex = _SWUBotTuckExcluded($tm[1])) !== null && ($v = SWUBotViewForMz($seat, $c)) !== null) {
        // The FRONT Action's pick keeps the "swing first" rule (a ready unit that can hit the base is not the one returned); the deployed
        // "you may" fires once, after Qui-Gon's own attack, and cannot wait.
        $front = false;
        foreach (GetLeader($seat) as $ql) if (is_object($ql) && strval($ql->CardID ?? '') === $tm[1] && !in_array(strval($ql->Deployed ?? 'false'), ['true', '1'], true)) $front = true;
        $g = _SWUBotTuckGainFor($seat, $v, $ex, $front);
        // A unit the tuck may not take (no cheaper play, or 'swing first' — a ready unit that can hit the base) ranks LAST: at a flat -1.0
        // it beat any real pair worth less than -1 (2026-10-09, share 0.25: the ready Amidala was returned over Depa at -1.5).
        return $g === null ? -1000.0 - $index * 1e-6 : $g - $index * 1e-6;
    }
    // Feature 'doubleplay' (p42): Grievous's "Choose_a_unit_to_play" — each unit scores what playing it directly scores, so a play the
    // bot would hold (a duplicate unique) is held here too; PASS (0) declines when none is worth it. Was the first card in hand.
    if (SWUBotFeatureOn('doubleplay') && preg_match('/^([A-Z0-9]+_[A-Z0-9]+)#/', $head, $dm) && preg_match('/^myHand-(\d+)$/', $c, $hm)
        && preg_match(SWU_BOT_DOUBLEPLAY_RE, strval(CardText($dm[1])))) {
        if (SWUBotProposalOn('doubleplaycost')) { $dpo = GetHand($seat)[intval($hm[1])] ?? null; return ($dpo === null ? -1.0 : 0.1 * intval(CardCost(strval($dpo->CardID ?? '')))) - $index * 1e-6; }   // lever: the costliest
        return _SWUBotHandPlayScore($ctx, intval($hm[1])) - $index * 1e-6;
    }
    // Feature 'playdefeat' (p42): Maul's "play it, then defeat it" pick — the unit's effects (+ the replay), not its body. A unit with no
    // effect scores below PASS (0). Was the biggest body (the "Play_a_…" play-value pick below).
    if (SWUBotFeatureOn('playdefeat') && preg_match('/^([A-Z0-9]+_[A-Z0-9]+)#/', $head, $pdm) && preg_match('/^myHand-(\d+)$/', $c, $phm)
        && preg_match(SWU_BOT_PLAYDEFEAT_RE, strval(CardText($pdm[1])), $pdd)) {
        $leader = null;
        foreach (GetLeader($seat) as $lo) if (is_object($lo) && strval($lo->CardID ?? '') === $pdm[1]) $leader = $lo;
        $v = $leader !== null ? _SWUBotPlayDefeatValue($ctx, $leader, intval($phm[1]), intval($pdd[1]), $W) : null;
        return ($v ?? -1.0) - $index * 1e-6;
    }
    // Feature 'aspectpick' (p42): LAW_018 Lando's "Choose an aspect, then discard a card from a deck" names the aspect most of MY remaining
    // deck has (the deck it mills by default — my own list, never its order). Every option tied, so the first listed (Vigilance) went
    // 7,059 of 7,059 times. ('landomill', a proposal, reads the opponent's shown cards after the flip and takes precedence when on.)
    if (SWUBotFeatureOn('aspectpick') && $tip === 'Choose_an_aspect' && !_SWUBotLandomillOn() && (_SWUBotLandoPhase($seat)[0] ?? false)) {
        $counts = _SWUBotAspectCounts(array_map(fn($o) => strval($o->CardID ?? ''), array_filter(GetDeck($seat), fn($o) => $o !== null && empty($o->removed))));
        return 1.0 + 0.01 * floatval($counts[$c] ?? 0) - $index * 1e-6;
    }
    // Feature 'healamount' (p42): "Heal N damage from <a unit> or from your base" (HEAL_TARGET|N; ASH_005 Luke, deployed) — each worth the
    // HP it actually restores: a unit point 1.0, a base point 0.9, or 1.5 with the base at SWU_BOT_HEAL_BASE_PRESSURE or less. Was the unit
    // by value every time (2,202/2,202), ~16% of them a 1-damage unit.
    if (SWUBotFeatureOn('healamount') && $head === 'HEAL_TARGET') {
        $n = intval(explode('|', strval(($ctx['following'] ?? [])[0] ?? ''))[1] ?? 0);
        if ($n > 0 && $c === 'myBase-0') {
            $dmg = intval((GetBase($seat)[0] ?? null)->Damage ?? 0);
            return min($n, $dmg) * (SWUBaseRemainingHp($seat) <= SWUBotLeverNum('HEAL_BASE_PRESSURE', SWU_BOT_HEAL_BASE_PRESSURE) ? 1.5 : 0.9) - $index * 1e-6;
        }
        if ($n > 0 && ($hv = SWUBotViewForMz($seat, $c)) !== null && !SWUBotIsEnemyMz($seat, $c)) {
            return min($n, intval($hv['hp']) - intval($hv['remaining'])) * SWUBotLeverNum('HEAL_UNIT_RATE', 1.0) - $index * 1e-6;
        }
    }
    // Feature 'creditdeploy' (p42): an option to "create a Credit token" (LAW_019 Alliance Outpost) is taken when one more Credit makes my
    // leader's resource-cost deploy ("Epic Action [N resources]: Deploy this leader", LAW_013 Chewbacca) affordable this round or next —
    // the owner's line: a token defeated in round 1 for the Credit, Chewbacca deployed on 3 resources + the Credit. (14 of 513 traced uses
    // took the Credit: the option pick's board read has no Credits in it.)
    if (SWUBotFeatureOn('creditdeploy') && $type === 'OPTIONCHOOSE' && in_array('Credit', explode('&', strval($ctx['param'] ?? '')), true)
        && _SWUBotCreditAdvancesDeploy($seat)) return $c === 'Credit' ? 1.0 : 0.0;
    // Feature 'advready' (p42): an Advantage token (ASH_T02, +1/+0 until the unit's next attack or defense ends) goes to a READY friendly
    // unit — it swings this round — before an exhausted one (ASH_013 Ezra: 14-20% went to an exhausted unit while a ready one stood by);
    // and Ezra's "Exhaust … to give an Advantage token to a different unit?" is declined when no friendly unit but the attacker exists
    // (the forced give then went to an ENEMY, 228 of 3,536 uses).
    if (SWUBotFeatureOn('advready')) {
        if ($head === 'GIVE_ADVANTAGE' && ($av = SWUBotViewForMz($seat, $c)) !== null) {
            return (SWUBotIsEnemyMz($seat, $c) ? -1.0 : ($av['ready'] ? 10.0 : 1.0) + 0.1 * $av['attackPower']) - $index * 1e-6;
        }
        if ($type === 'YESNO' && str_starts_with($tip, 'Exhaust_') && str_contains($tip, '_give_an_Advantage_token_to_a_different_unit')) {
            $att = SWUBotViewForMz($seat, strval(explode('|', strval(($ctx['following'] ?? [])[0] ?? ''))[1] ?? ''));
            $others = array_filter(SWUBotUnits($seat), fn($u) => $att === null || $u['uid'] !== $att['uid']);
            if (empty($others)) return $c === 'NO' ? 0.1 : 0.0;
        }
    }
    // Feature 'armorerpicks' (p42): ASH_001 The Armorer — "play an upgrade from your resources" on a unit. The upgrade is the one worth
    // most to play; the host is the attach scorer's pick (its host policy already sends Preparation — "When Played: Exhaust attached
    // unit" — to a unit that is exhausted). Was the first-listed resource (163/163) and the first-listed unit.
    if (SWUBotFeatureOn('armorerpicks') && preg_match('/^([A-Z0-9]+_[A-Z0-9]+)#/', $head, $am)
        && preg_match('/play an upgrade from your resources/i', strval(CardText($am[1])) . ' ' . strval(CardDeployText($am[1])))) {
        if (preg_match('/^myResources-(\d+)$/', $c, $rm)) {
            $u = strval((GetResources($seat)[intval($rm[1])] ?? null)->CardID ?? '');
            // FEATURE 'downgradehost' (p50, 2026-10-15, G2-09): a downgrade (Grav Charge "deal 4 to it", Exiled from the Force) went on the Armorer's
            // OWN unit 15 of 15 times — the deployed side's host is friendly, the front side's only "a unit that entered play this phase".
            // Below PASS unless an enemy unit entered play this phase.
            if (SWUBotFeatureOn('downgradehost') && $u !== '' && SWUBotIsDowngrade($u) && !_SWUBotEnemyEnteredThisPhase($seat)) {
                _SWUBotFired('downgradehost', $seat);
                return -1.0 - $index * 1e-6;
            }
            return ($u !== '' ? 0.01 + max(0.0, _SWUBotPlayValue($seat, $u, $W, 'resources')) : -1.0) - $index * 1e-6;
        }
        $up = strval(explode('|', strval(($ctx['following'] ?? [])[0] ?? ''))[1] ?? '');
        if ($up !== '' && str_contains(strval(CardType($up)), 'Upgrade') && ($s = _SWUBotAttachScore($seat, $c, $up, $W)) !== null) return $s - $index * 1e-6;
    }
    // Feature 'healwaste' (p42, owner 2026-10-08: "don't waste on a heal of 4 or less [Yoda's 5]. that goes for other restores too"): "use the
    // Force to heal N" is declined while my base carries less than N damage — the Force is kept (Qui-Gon's tuck spends it too).
    if (SWUBotFeatureOn('healwaste') && $type === 'YESNO' && preg_match('/use_the_Force_to_heal_(\d+)/i', $tip, $hw)
        && intval((GetBase($seat)[0] ?? null)->Damage ?? 0) < intval($hw[1]) - (SWUBotProposalOn('yodapartial') ? 2 : 0)) return $c === 'NO' ? 0.1 : 0.0;
    // Feature 'thrawnwd' (p42): JTL_002 Thrawn's "use that ability again" — declined when the When Defeated helps an opponent (SEC_215
    // Sheathipede's "Each opponent may ready a resource" was reused 95 times). Otherwise YES, as before.
    if (SWUBotFeatureOn('thrawnwd') && $type === 'YESNO' && $head === 'THRAWN_REUSE') {
        $src = strval(explode('|', strval(($ctx['following'] ?? [])[0] ?? ''))[2] ?? '');
        preg_match('/When Defeated:(.*)$/is', strval(CardText($src)), $wm);
        if (_SWUBotWdHelpsOpponent(strval($wm[1] ?? ''))) return $c === 'NO' ? 0.1 : 0.0;
    }
    // Feature 'dedra' (p42): SEC_010 Dedra Meero — "Choose an enemy unit. Its controller may deal N damage to it. If they don't, draw a
    // card." Her pick is an N-damage hostile target (a unit the N would defeat first: then both answers cost them); as the opponent, the
    // N is taken only when the unit survives it, or is a token (cost 0) worth less than her card. Was first-listed / always YES.
    if (SWUBotFeatureOn('dedra') && preg_match('/^([A-Z0-9]+_[A-Z0-9]+)#(\d+)$/', $head, $dd)
        && preg_match("/Its controller may deal (\\d+) damage to it\\. If they don't, draw a card/i", strval(CardText($dd[1])), $dn)) {
        if ($type === 'YESNO') {
            $uid = intval(explode('|', strval(($ctx['following'] ?? [])[0] ?? ''))[2] ?? 0);
            $mz = $uid > 0 ? SWUFindMzByUID($uid) : null;
            $v = $mz !== null ? SWUBotUnitView(GetZoneObject($mz), str_contains($mz, 'Space') ? 'Space' : 'Ground') : null;
            $take = $v === null || intval($v['shields']) > 0 || intval($v['remaining']) > intval($dn[1]) || intval($v['cost']) <= 0;
            return $c === ($take ? 'YES' : 'NO') ? 0.1 : 0.0;
        }
        if ((str_starts_with($c, 'their') || preg_match('/^p\d+/', $c)) && SWUBotFeatureOn('dedratarget') && ($ds = _SWUBotDedraTargetScore($seat, $c, intval($dn[1]), $W)) !== null) return $ds - $index * 1e-6;
        if (str_starts_with($c, 'their') || preg_match('/^p\d+/', $c)) return (_SWUBotTargetScore($seat, $c, true, intval($dn[1]), $head, $W) ?? 0.0) - $index * 1e-6;
    }
    // Feature 'chewieattack' (p42): LAW_013 Chewbacca deployed — "On Attack: You may defeat a friendly resource. If you do, deal 2 damage to a
    // unit …": a resource only when the 2 is worth it (_SWUBotChewieOnAttackWorth), otherwise below PASS. Was first-listed: 98.6% accepted.
    if (SWUBotFeatureOn('chewieattack') && preg_match('/^([A-Z0-9]+_[A-Z0-9]+)#\d+$/', $head, $cw) && preg_match('/^my(Resources)-\d+$/', $c)
        && preg_match('/On Attack: You may defeat a friendly resource\. If you do, deal (\d+) damage to a unit/i', strval(CardDeployText($cw[1])), $cn)) {
        return (_SWUBotChewieOnAttackWorth($seat, intval($cn[1])) ? 1.0 : -1.0) - $index * 1e-6;
    }
    // Feature 'lciwplan' (p42): SEC_180 Let's Call It War — "Deal 3 damage to a unit. Then, if you have the initiative, you may deal 2 damage to
    // another unit in the same arena." While I hold the initiative the first target is worth itself plus the best 2 on another unit in its
    // arena (owner, Mando: "clear two low-health space units"). Scored alone, the 3 went on a 1-HP TIE and the 2 only chipped a 3-HP Y-Wing.
    if (SWUBotFeatureOn('lciwplan') && preg_match('/^([A-Z0-9]+_[A-Z0-9]+)#0$/', $head, $lw) && SWUBotIsEnemyMz($seat, $c)
        && preg_match('/Deal (\d+) damage to a unit\. Then, if you have the initiative, you may deal (\d+) damage to another unit in the same arena/i', strval(CardText($lw[1])), $ln)
        && function_exists('PlayerHasIniative') && PlayerHasIniative($seat) && ($first = _SWUBotTargetScore($seat, $c, true, intval($ln[1]), 'DEAL_UNIT_DAMAGE', $W)) !== null) {
        $arena = str_contains($c, 'Space') ? 'Space' : 'Ground'; $follow = 0.0;
        foreach (SWUBotOpponents($seat) as $o) foreach (SWUBotUnits($o) as $u) {
            if ($u['arena'] !== $arena) continue;
            $mz = SWUFindMzByUID($u['uid']);
            if ($mz === null || $mz === $c) continue;
            $follow = max($follow, _SWUBotTargetScore($seat, $mz, true, intval($ln[2]), 'DEAL_UNIT_DAMAGE', $W) ?? 0.0);
        }
        return $first + $follow - $index * 1e-6;
    }
    // Feature 'pitchtarget' (p42): ASH_163 Reckless Sacrifice — "Discard a unit from your hand. Deal 5 damage to a unit that costs more than
    // the discarded card." The discard is the unit that keeps the best 5-damage enemy target in reach, then the one worth least to keep. Every
    // unit scored the same, so the first listed went: a 2-cost Karis put a 2-cost Gungi out of reach and the 5 fizzled (owner, Mando: "the
    // best Turn 2 play is Reckless Sacrifice when you have any of the Villainy 1-drops in hand").
    if (SWUBotFeatureOn('pitchtarget') && preg_match('/^([A-Z0-9]+_[A-Z0-9]+)#0$/', $head, $pt) && preg_match('/^myHand-(\d+)$/', $c, $ph)
        && preg_match('/Discard a unit from your hand\. Deal (\d+) damage to a unit that costs more than the discarded card/i', strval(CardText($pt[1])), $pn)
        && ($po = GetHand($seat)[intval($ph[1])] ?? null) !== null) {
        $gain = 0.0;
        foreach (SWUBotOpponents($seat) as $o) foreach (SWUBotUnits($o) as $u) {
            if (intval(CardCost($u['cardID'])) <= intval(CardCost(strval($po->CardID ?? '')))) continue;
            $mz = SWUFindMzByUID($u['uid']);
            if ($mz !== null) $gain = max($gain, _SWUBotTargetScore($seat, $mz, true, intval($pn[1]), 'DEAL_UNIT_DAMAGE', $W) ?? 0.0);
        }
        return $gain + 0.5 - 0.01 * SWUBotHandKeepValue($seat, $po, $W) - $index * 1e-6;
    }
    $debuff = $head === 'APPLY_PHASE_DEBUFF' && SWUBotFeatureOn('targeting');
    $buff = $head === 'APPLY_PHASE_BUFF' && SWUBotFeatureOn('buffs');   // "+N/+N for this phase" helps its target
    $effect = (in_array($head, SWU_BOT_HOSTILE_CONTINUATIONS, true) || $debuff) ? 'hostile'
            : ((in_array($head, SWU_BOT_BENEFICIAL_CONTINUATIONS, true) || $buff) ? 'beneficial' : _SWUBotTooltipEffect($tip));
    // A neutral prompt behind a card's own continuation ("ASH_052#0"): read that card's text. Picking a friendly unit
    // for a card that defeats is a sacrifice — ASH_052 Chimaera, "You may choose a friendly unit and an enemy
    // non-leader unit. If you do, defeat those units." A card that deals N damage or gives -N/-N is hostile.
    // ⚠ A PAIRED defeat ("a friendly unit AND an enemy … defeat those units") is a TRADE, not a sacrifice: declining
    // the friendly pick cancels the enemy kill too. Priced as a pure sacrifice, Chimaera's When Played resolved in only
    // 19% of 3,895 baseline plays (2026-10-01, found from the owner's human-game logs). $pairedGain = the best enemy kill.
    $pairedGain = null;
    if ($effect === '' && preg_match('/^([A-Z0-9]+_[A-Z0-9]+)#/', $head, $m)) {
        if (stripos($tip, 'friendly') !== false && preg_match('/\bdefeat\b/i', strval(CardText($m[1])))) $effect = 'sacrifice';
        elseif (SWUBotFeatureOn('targeting')) $effect = _SWUBotCardTextEffect($m[1]);
    }
    // Checked whenever the prompt is a sacrifice, HOWEVER it was classed: Chimaera's own tooltip
    // ("Defeat_a_friendly_and_an_enemy_unit?") is already 'sacrifice' from the tooltip reader, so a check inside the
    // branch above never ran (caught by bot_chimaera_test).
    if ($effect === 'sacrifice' && preg_match('/^([A-Z0-9]+_[A-Z0-9]+)#/', $head, $pm)
        && preg_match('/\bfriendly\b[^.]*\band an enemy\b[^.]*\.\s*If you do, defeat those units/i', strval(CardText($pm[1])))) {
        $pairedGain = _SWUBotBestEnemyNonLeaderValue($seat);
    }
    // p{n}: another seat's zone at 3-4 seats (ZoneSearch). Missing it here sent every Twin Suns enemy target past the
    // hostile/beneficial scoring to the flat first-legal value below (SWUSim/docs/todo-twinsuns-fill-bot.md, research A).
    $onBoard = (bool)preg_match('/^(my|their|p\d+)(GroundArena|SpaceArena|Base)-/', $c);
    // Part 21 'namecard': "Name a card" — the opponent's likeliest / most impactful card (BotNameCard.php).
    if ($type === 'NAMECARD' && SWUBotFeatureOn('namecard')) return SWUBotNameCardScore($seat, $c, (array)($ctx['following'] ?? []));
    // Feature 'lastswing' (p75): the unit Saw sends on its "… then defeat it" swing — its swing less its loss; a leader unit only to win.
    // The deployed side's prompt is a MAY: below PASS (0), it declines.
    if (SWUBotFeatureOn('lastswing') && $onBoard && str_starts_with($c, 'my') && preg_match('/^([A-Z0-9]+_[A-Z0-9]+)#/', $head, $lm)
        && ($boost = _SWUBotLastSwingBoost(strval(CardText($lm[1])) . ' ' . strval(CardDeployText($lm[1])))) !== null
        && ($lv = SWUBotViewForMz($seat, $c)) !== null) {
        return (_SWUBotLastSwingValue($ctx, $lv, $boost, $W, true) ?? -SWU_BOT_NEVER_SAC_COST) - $index * 1e-6;
    }
    // Feature 'inquisitor' (p82): SOR_011 Grand Inquisitor's friendly pick — never a unit under 3 HP, an exhausted one over a ready one.
    if (SWUBotFeatureOn('inquisitor') && $onBoard && preg_match('/^SOR_011#([01])$/', $head, $im) && ($iv = SWUBotViewForMz($seat, $c)) !== null) {
        _SWUBotFired('inquisitor', $seat);
        return _SWUBotInquisitorValue($iv, $im[1] === '0' ? 2 : 1, $W) - $index * 1e-6;
    }
    // "Defeat a friendly unit" as a cost: declining is worth giving up 1 point of unit value, so a MAY
    // sacrifice takes only a token, a cheap unit, or one whose When Defeated pays it back.
    if ($c === 'PASS') {
        if ($pairedGain !== null) return 0.0;   // declining a TRADE forfeits nothing but the trade itself
        if ($effect === 'sacrifice') return -1.0;
        return SWUBotAtResourceStop($ctx) ? $W['stopPass'] : 0.0;   // guide: the style's resource stop (rule 11)
    }
    // PROPOSAL 'landomill' (default OFF): Lando's "choose an aspect, then discard a card from a deck" — which aspect,
    // and whose deck. Inert unless the proposal is on and this seat's leader carries that Action.
    $lando = _SWUBotLandoDecisionScore($ctx, $c, $index);
    if ($lando !== null) return $lando;
    // Split damage and the indirect player pick (feature 'splits'). A heal split is not damage.
    if ($type === 'MZSPLITASSIGN' && stripos($tip, 'damage') !== false && stripos($tip, 'heal') === false && SWUBotFeatureOn('splits')) {
        return _SWUBotSplitScore($seat, $c, $W, stripos($tip, 'indirect') !== false);
    }
    // A Weakness-token split (HMW_071 Ravage) is -1/-1 per token: scored as unpreventable damage, so the tokens go on
    // enemy units and never on mine (owner report 2026-09-15, Bot Practice game 189011 — Ravage defeated its own 0-0-0).
    if ($type === 'MZSPLITASSIGN' && stripos($tip, 'Weakness') !== false && SWUBotFeatureOn('splits')) {
        // Feature 'weakness': the kill a token makes, then the strongest body it shrinks — not a flat chip per token.
        if (SWUBotFeatureOn('weakness')) return _SWUBotWeaknessSplitScore($seat, $c, $W);
        return _SWUBotSplitScore($seat, $c, $W, true);
    }
    // "Choose a player" at 3-4 seats ("You&P2&P3", SWUPlayerPickerLabels). The fallback took the first option — "You" —
    // so every harmful pick landed on the bot itself. Harmful → the healthiest enemy; beneficial → me, then a teammate.
    // 2 seats ("You&Opponent") never reaches this: Arenabot's picks are unchanged.
    if ($type === 'OPTIONCHOOSE' && preg_match('/^(You|P\d+)$/', $c) && preg_match('/(^|&)P\d+(&|$)/', strval($ctx['param'] ?? ''))) {
        return _SWUBotTSPlayerPick($seat, $c, $tip, strval($ctx['param'] ?? ''));
    }
    if ($type === 'OPTIONCHOOSE' && $tip === 'Choose_a_player_to_deal_indirect_damage' && SWUBotFeatureOn('splits')) {
        return $c === 'You' ? -1.0 : $W['base'];
    }
    // FEATURE 'nightpick' (p46, 2026-10-13): HMW_204 Nightbrother's replay from the discard — enters ready, defeated at the next regroup. Was the
    // first unit in the discard (the index tiebreak below).
    if (SWUBotFeatureOn('nightpick') && str_starts_with($head, 'HMW_204#') && preg_match('/^myDiscard-(\d+)$/', $c, $nm)) {
        $no = GetDiscard($seat)[intval($nm[1])] ?? null;
        if ($no !== null && empty($no->removed)) { _SWUBotFired('nightpick', $seat); return _SWUBotNightPickValue($seat, strval($no->CardID ?? ''), $W) - $index * 1e-6; }
    }
    // PROPOSAL 'piettcheat' (default OFF): a discounted play-from-hand prompt (Piett's "Play_a_Capital_Ship_unit_(costs_1_less)")
    // plays the card worth most, not the first legal one.
    // 'piettcheat' (Piett's discounted leader Action) and 'aspectwaiver' (the eight LAW common bases' penalty
    // waiver) share one problem: a "Play_a_…" prompt otherwise falls through to `0.01 - $index * 1e-6`, the
    // enumeration-order tiebreak, so the bot spends the unlock on whatever sits lowest in hand. Traced on
    // Daimyo's Palace: myHand-0 / myHand-4 every time, including the round-5 game that held LAW_044.
    // 'aspectwaiver' is a SHIPPED FEATURE (p16) and default ON, so a "Play_a_..." prompt now always
    // picks by value rather than by hand index. That index tiebreak is what chose myHand-0 every time.
    if ((SWUBotProposalOn('piettcheat') || SWUBotFeatureOn('aspectwaiver'))
        && str_starts_with($tip, 'Play_a_') && str_starts_with($c, 'myHand-')) {
        $o = GetHand($seat)[intval(substr($c, strlen('myHand-')))] ?? null;
        if ($o !== null) return 0.5 + 0.01 * _SWUBotPlayValue($seat, strval($o->CardID ?? ''), $W, 'hand', _SWUBotPlayPromptRoute($tip));
    }
    // PROPOSAL 'handpick' (2026-10-12): a card picked from an OPPONENT's revealed hand — every such prompt in the pool is a discard (Spark of
    // Rebellion, Hold For Questioning, Remnant Lookouts, Bazine Netal …) — is the one that hurts me most. It fell to the tiebreak below: the
    // first card in their hand. 1.0 up keeps every card above an optional prompt's PASS (0).
    if (SWUBotFeatureOn('handpick') && preg_match('/^(their|p(\d+))Hand-(\d+)$/', $c, $hp)) {   // 'handpick' SHIPPED 2026-10-19 (p56)
        $owner = $hp[1] === 'their' ? SWUBotOpponent($seat) : intval($hp[2]);
        $ho = GetHand($owner)[intval($hp[3])] ?? null;
        if ($ho !== null) return 1.0 + _SWUBotOppHandThreat($seat, $owner, strval($ho->CardID ?? ''), $W) - $index * 1e-6;
    }
    // Feature 'discardpick' (p29): a card discarded from MY hand — a cost (LAW_011 Darth Vader's ping) or an effect — is the
    // one worth least to keep. Before this every such prompt fell to the enumeration tiebreak below: hand index 0, which
    // was Chimaera 95 times in 200 traced Vader games — and SEC_197 Furtive Handmaiden's loot ("Choose_a_card_to_discard")
    // threw away the same Chimaera. Matched on the word, not a prefix: the prompts say "Discard_a_card_from_your_hand",
    // "Choose_a_card_to_discard", "An opponent discards…" (the bot choosing from its own hand). 0.5 − 0.01 × keep keeps
    // every hand card ABOVE an optional prompt's PASS, exactly as the near-zero tiebreak did: WHETHER to discard is
    // unchanged; only WHICH card is. Not a MULTI-select ("Discard any number of cards…", LAW_011 deployed): that is a
    // choice of how MANY, and lifting its single-card candidates above '-' made deployed Vader dump one card every attack.
    if (SWUBotFeatureOn('discardpick') && $type !== 'MZMULTICHOOSE' && stripos($tip, 'discard') !== false && preg_match('/^myHand-(\d+)$/', $c, $hm)) {
        $o = GetHand($seat)[intval($hm[1])] ?? null;
        if ($o !== null) return 0.5 - 0.01 * SWUBotHandKeepValue($seat, $o, $W) - $index * 1e-6;
    }
    // Feature 'anvader' (p29): the hand-size attack event's attacker is the unit its hand pays most (the event has left
    // the hand, so the bonus is the hand as it is now).
    if (SWUBotFeatureOn('anvader') && $onBoard && str_starts_with($c, 'my') && preg_match('/^([A-Z0-9]+_[A-Z0-9]+)#/', $head, $am)
        && _SWUBotIsHandSizeAttackEvent($am[1]) && ($av = SWUBotViewForMz($seat, $c)) !== null) {
        return _SWUBotHandSwingValue($ctx, $av, count(array_filter(GetHand($seat), fn($o) => $o !== null && empty($o->removed))), $W) - $index * 1e-6;
    }
    if (SWUBotFeatureOn('dumpdamage') && $type === 'MZMULTICHOOSE' && $tip === 'Discard_any_number_of_cards_from_your_hand'
        && ($ds = _SWUBotDumpScore($seat, $c, $W)) !== null) {
        return $ds - $index * 1e-6;
    }
    // Guide: the opening two resources are the resourcing engine's two lowest keep values.
    if ($tip === 'Choose_2_cards_to_resource') return _SWUBotSameSelection($c, SWUBotChooseResourceCards($ctx, 2)) ? 1.0 : -$index * 1e-6;
    // Part 22 'powersource': a friendly unit picked as the damage SOURCE — "Choose (another) friendly unit to deal damage
    // equal to its power" (LAW_008 Krennic's When Deployed, SOR_127 Strike True, HMW_114 Breach, ASH_139 Hold Them Off),
    // "…equal to its Raid" (Volley Fire), "A friendly space unit deals its power…" (Turbolaser Salvo). The tooltip reads
    // as "deal damage" + a friendly candidate, which the classifier priced as SELF-HARM — the cheapest body won, so the
    // bot struck with a 0-power Spy token (owner report 2026-10-03, game 1438045). The friendly unit is the one that
    // DEALS the damage: score it by how much. (Self-harm COSTS — "Defeat another friendly unit to…", "Deal 1 to a
    // friendly unit…" — do not match and keep their pricing.)
    if ($onBoard && SWUBotFeatureOn('powersource') && !SWUBotIsEnemyMz($seat, $c)
        && preg_match('/friendly_(?:space_|ground_)?unit_(?:to_deal|deals)_(?:damage_equal_to_)?its_(power|Raid)/i', $tip, $pm)) {
        $v = SWUBotViewForMz($seat, $c);
        if ($v !== null) return 1.0 + (strcasecmp($pm[1], 'Raid') === 0 ? max(0, $v['attackPower'] - $v['power']) : max(0, $v['power'])) - $index * 1e-6;
    }
    if ($effect === 'sacrifice' && $onBoard) {
        // Team Suns: "friendly" pools include a teammate's board (ZoneSearch team<Zone>). Never pay my cost with theirs: a
        // teammate's unit read as viewless and scored ~0 here, above every unit of mine and above PASS.
        if (SWUBotIsTeammateMz($seat, $c)) return SWU_BOT_TEAMMATE_HARM - $index * 1e-6;
        // A token/upgrade COST ("Defeat a friendly token", LAW_019 Alliance Outpost): pay the CHEAPEST one. Without
        // this every candidate scored null and the first was paid — the Shield on the reported Secretive Sage.
        if (SWUBotFeatureOn('upgradepicks') && ($uv = _SWUBotUpgradeValue($c)) !== null) return -$uv;
        $v = str_starts_with($c, 'my') ? SWUBotViewForMz($seat, $c) : null;
        // A one-time trade can't wait: an unused unit only loses ties ('unusedsac').
        // 'chimaeraweakest' (2026-10-11 Krennic workshop, owner Q3: "Chimaera's friendly pick: the weakest"): price the friendly half by plain
        // unit value instead of the When-Defeated-discounted sacrifice cost — a protected unit (nogideon) stays out of it either way.
        if ($v !== null && $pairedGain !== null && SWUBotProposalOn('chimaeraweakest')) {
            return $pairedGain - max(SWUBotUnitValue($v), SWUBotSacrificeCost($v) >= SWU_BOT_NEVER_SAC_COST ? SWU_BOT_NEVER_SAC_COST : 0.0) - 0.01 * SWUBotUnusedSacPremium($v);
        }
        if ($v !== null && $pairedGain !== null) return $pairedGain - SWUBotSacrificeCost($v) - 0.01 * SWUBotUnusedSacPremium($v);   // the trade: what dies on their side, less what I give
        return $v === null ? -$index * 1e-6 : -(SWUBotSacrificeCost($v) + SWUBotUnusedSacPremium($v));
    }

    if ($tip === 'Choose_an_attack_target' || $tip === 'Choose_Ambush_target') {
        $att = _SWUBotDecisionAttacker($ctx);
        if ($att === null) return -$index * 1e-6;
        // 3-4 seats: between enemy bases, the HEALTHIEST — the seat between me and the win (CR 12.7); in Team Suns the
        // WEAKEST (SWUBotFocusHp). A tiny tie-break, so it never outweighs the style's base-vs-unit choice. 2 seats: one
        // base, score unchanged.
        if (str_contains($c, 'Base-')) {
            $bv = SWUBotTargetValue($att, null, $W) + (SeatCountForGame() > 2 ? 1e-4 * SWUBotFocusHp(SWUMzOwner($c, $seat)) : 0.0);
            // Feature 'cleanup' (p42): hard control vs an aggro board still reaching my base — a unit it defeats goes first.
            if (SWUBotFeatureOn('cleanup') && ($cap = _SWUBotCleanupCap($ctx, $att, $W)) !== null) $bv = min($bv, $cap);
            // Group p63 'tsfocus': trailing, a lower seat's base is worth a chip.
            if (($tsCap = _SWUBotTSLowSeatBaseCap($seat, $att, SWUMzOwner($c, $seat), $W)) !== null) $bv = min($bv, $tsCap + 1e-4 * SWUBotFocusHp(SWUMzOwner($c, $seat)));
            return $bv;
        }
        $def = SWUBotViewForMz($seat, $c);
        // Feature 'sentinelclear' (p48): a Saboteur breaking the lone Sentinel the round can then clear — the base's value plus what it adds.
        if ($def !== null && SWUBotFeatureOn('sentinelclear') && SWUBotRacingRank(strval($ctx['style'] ?? ''), $seat) <= 1
            && ($sg = _SWUBotSaboteurSentinelGain($seat, $att, $W)) !== null && $sg['gain'] > 0 && $sg['def']['uid'] === $def['uid']) {
            _SWUBotFired('sentinelbreak', $seat);
            return SWUBotTargetValue($att, null, $W) + $sg['gain'];
        }
        if ($def === null) return -$index * 1e-6;
        // Feature 'readytie' (p57): between kills of equal value, the READY unit — it can still attack this round.
        $readyTie = (SWUBotFeatureOn('readytie') && !empty($def['ready']) && SWUBotCombatOutcome($att, $def) === 'kill-survive') ? 0.001 : 0.0;
        return SWUBotTargetValue($att, $def, $W) + $readyTie + _SWUBotReadyThreatPremium($ctx, $seat, $att, $def, $W)
               + _SWUBotTSSentinelChipValue($seat, $att, $def, $W);   // group p63 'tsfocus'
    }

    // Twin Suns (3-4 seats) targeting rules (owner, 2026-10-01): which unit/base for an exhaust, bounce, capture, defeat,
    // heal, buff or base ping. Null = no rule for this prompt/candidate, and the ordinary scoring below decides.
    if ($onBoard && SeatCountForGame() > 2 && in_array($type, ['MZCHOOSE', 'MZMAYCHOOSE'], true)) {
        $ts = _SWUBotTSUnitPick($seat, $c, $tip, $head, strval(($ctx['following'] ?? [])[0] ?? ''), $W);
        if ($ts !== null) return $ts;
    }
    // Feature 'takecontrolpick' (p71): a 1v1 "take control of … unit" pick. Its tooltip reads neither hostile nor beneficial, so it fell to
    // the flat first-listed value below — 18 of 18 HMW_110 Palpatine steals took the first enemy listed (2026-11-09 Krennic post-ban run).
    if ($onBoard && SWUBotFeatureOn('takecontrolpick') && in_array($type, ['MZCHOOSE', 'MZMAYCHOOSE'], true)
        && ($tc = _SWUBotTakeControlScore($seat, $c, $tip, $head, $W)) !== null) return $tc;

    // A known continuation, or an unknown one whose prompt reads hostile / beneficial. Hurting only your own
    // units scores below PASS, so an optional "deal damage to a unit" with no enemy target is declined.
    if ($head === 'JTL_100#0' && $onBoard && SWUBotFeatureOn('poeunit') && ($ph = _SWUBotPoeHopScore($seat, $c)) !== null) return $ph - $index * 1e-6;
    if ($head === 'ATTACH_UPGRADE' && $onBoard && SWUBotFeatureOn('picks')) {
        $s = _SWUBotAttachScore($seat, $c, strval(explode('|', strval(($ctx['following'] ?? [])[0] ?? ''))[1] ?? ''), $W);
        return $s ?? -$index * 1e-6;
    }
    // The decision's 6th segment is the verb: "Play" — the picks are played for FREE (DoTopDeckPlay) — or "Take" (drawn).
    if ($type === 'TOPDECKSEARCH' && $tip === 'Search_top_cards' && SWUBotFeatureOn('picks'))
        return _SWUBotSearchScore($seat, $c, $W, _SWUBotSearchRoute(strval($ctx['param'] ?? '')));
    // Feature 'neelcombo' (p47, BotRules.php) Line A: Ahsoka's buff goes on a SAFE Neel, who swings next to arm his grant.
    if ($onBoard && $head === 'APPLY_PHASE_BUFF' && str_contains(strval(($ctx['following'] ?? [])[0] ?? ''), '|ASH_009')
        && function_exists('SWUBotNeelBuffTargetUid') && ($nu = SWUBotNeelBuffTargetUid($seat)) !== null) {
        $v = SWUBotViewForMz($seat, $c);
        if ($v !== null && intval($v['controller']) === $seat && $v['uid'] === $nu) return 1000.0;
    }
    // Feature 'sentinelclear' (p48): a leader "+N/+0 for this phase" a Sentinel clear is waiting for goes on a unit in that clear.
    if ($onBoard && $head === 'APPLY_PHASE_BUFF' && SWUBotFeatureOn('sentinelclear') && SWUBotRacingRank(strval($ctx['style'] ?? ''), $seat) <= 1
        && ($v = SWUBotViewForMz($seat, $c)) !== null && intval($v['controller']) === $seat && _SWUBotSentinelClearBuffTarget($seat, $v, $W)) return 500.0 + intval($v['attackPower']);
    // Part 20 'buffspread': a Support leader's flip turn — who makes the Support attack, and where its phase buffs go.
    if ($onBoard && SWUBotFeatureOn('buffspread')) {
        if ($head === 'SWUSupportChooseAttacker') {
            $v = SWUBotViewForMz($seat, $c);
            return $v === null ? -$index * 1e-6 : _SWUBotSupportAttackerScore($seat, $v, strval(explode('|', strval(($ctx['following'] ?? [])[0] ?? ''))[1] ?? ''));
        }
        if ($head === 'APPLY_PHASE_BUFF' && ($s = _SWUBotBuffSpreadScore($ctx, $seat, $c)) !== null) return $s;
    }
    $hostile = $effect === 'hostile';
    if (($hostile || $effect === 'beneficial') && $onBoard) {
        // An UPGRADE candidate ("Defeat an upgrade", SEC_163 Outer Rim Constable): whose it is decides the SIGN.
        // Hostile + enemy, or beneficial + mine, is the good half; the other two are self-harm. A lone friendly
        // candidate therefore scores below PASS (0), so a "you may" is declined rather than aimed at myself.
        if (SWUBotFeatureOn('upgradepicks') && ($uv = _SWUBotUpgradeValue($c)) !== null) {
            return ($hostile === SWUBotIsEnemyMz($seat, $c)) ? $uv : -$uv;
        }
        $next = strval(($ctx['following'] ?? [])[0] ?? '');
        $amt = _SWUBotEffectAmount($tip, $next);
        // Feature 'powerdamage' (p49): "deal damage equal to its power" carries the dealer's power (ASH_102#0|<dealer uid>).
        if ($amt === 0 && $hostile && function_exists('SWUBotPowerDamageAmount')) $amt = SWUBotPowerDamageAmount($head, $next);
        $s = _SWUBotTargetsScore($seat, $c, $hostile, $amt, $head, $W, $hostile ? _SWUBotWeaknessCount($tip, $next) : 0);
        // FEATURE 'noglorywd' (p60), the 2-seat half: "take control of …, then defeat it" (JTL_043) — the stolen unit's When Defeated fires
        // for ME, priced as that much more unit value at the kill rate (the 3-4 seat picker adds it to the same metric, _SWUBotTSUnitPick).
        // Until 2026-10-21 the feature lived only in that Twin Suns picker, so a 1v1 game never reached it (0 fires in 660 games).
        $tl = strtolower(str_replace('_', ' ', $tip));
        if ($s !== null && $hostile && SWUBotFeatureOn('noglorywd') && SWUBotIsEnemyMz($seat, $c) && str_contains($tl, 'take control') && str_contains($tl, 'defeat')
            && ($sv = SWUBotViewForMz($seat, $c)) !== null && ($swd = _SWUBotStolenWdValue($seat, $sv)) > 0) {
            $s += $swd * (1.0 + floatval($W['kill']));
            _SWUBotFired('noglorywd', $seat);
        }
        // Feature 'strikeleader' (p49): the strike that kills an enemy leader unit takes it.
        if ($s !== null && $hostile && function_exists('SWUBotStrikeLeaderPremium')) $s += SWUBotStrikeLeaderPremium($seat, $c, $amt, $head, $W);
        // PROPOSAL 'removalready' (default OFF): among enemy targets, prefer a READY one — an exhausted unit cannot
        // attack this round, so removing it saves nothing until the regroup. The same logic as the shipped
        // 'shrinkfirst' rule (p6), applied to every hostile target choice rather than to one play.
        if ($s !== null && $hostile && SWUBotProposalOn('removalready') && SWUBotIsEnemyMz($seat, $c)) {
            $tv = SWUBotViewForMz($seat, $c);
            if ($tv !== null && !$tv['ready']) $s -= 0.5;
        }
        // A "+N/+0 for this phase" on an EXHAUSTED friendly unit expires unused — unless it is the unit attacking
        // right now (an On Attack buff lands before damage). Worth nothing, so any ready candidate outranks it
        // whatever the bodies' values (feature 'buffattack'; owner report 2026-09-21, Ahsoka ASH_009).
        if ($s !== null && $head === 'APPLY_PHASE_BUFF' && str_starts_with($c, 'my') && SWUBotFeatureOn('buffattack')
            && intval(explode('|', strval(($ctx['following'] ?? [])[0] ?? ''))[2] ?? 0) === 0) {
            $tv = SWUBotViewForMz($seat, $c);
            $att = _SWUBotDecisionAttacker($ctx);
            if ($tv !== null && !$tv['ready'] && ($att === null || $att['uid'] !== $tv['uid'])) $s = -$index * 1e-6;
        }
        return $s ?? -$index * 1e-6;
    }

    if ($type === 'YESNO') {
        // Mulligans are LEARNED (spec); the fallback keeps. Any other yes/no: take the optional effect.
        if (str_starts_with($tip, 'Take_a_mulligan')) {
            $mull = _SWUBotShouldMulligan($seat, strval($ctx['style'] ?? ''));
            $mull = SWUBotLeverChain('mulligan', $mull, $seat, strval($ctx['style'] ?? ''));   // lever registry
            if ($mull !== null) return $c === ($mull ? 'YES' : 'NO') ? 0.1 : 0.0;
            return $c === 'NO' ? 0.1 : 0.0;   // default: the bot has never mulliganed
        }
        // "Deal N damage to your base" as a cost (TWI_146 Steela Gerrera's search) that would defeat my own base: never.
        // At 3-4 seats that eliminated the bot mid-action (found by DevTools/SWUSimTwinSunsSelfPlay.php, seed ts-19).
        if (preg_match('/deal_(\d+)(_damage)?_to_your_base/i', $tip, $m) && SWUBaseRemainingHp($seat) <= intval($m[1])) return $c === 'NO' ? 0.1 : 0.0;
        // An optional draw that would deck me out first is declined (the deck-out guard).
        if (stripos($tip, 'draw') !== false && SWUBotDrawMultiplier($seat) < 0) return $c === 'NO' ? 0.1 : 0.0;
        // "Use the Force to …" something hostile with no enemy unit to hit: keep the Force (feature 'force').
        if (SWUBotFeatureOn('force') && stripos($tip, 'Use_the_Force') !== false && preg_match('/-\d+\/-\d+|deal|defeat/i', $tip)
            && empty(array_filter(SWUBotEnemyUnits($seat), fn($v) => !$v['isLeader']))) return $c === 'NO' ? 0.1 : 0.0;
        return $c === 'YES' ? 0.1 : 0.0;
    }
    // Feature 'traskreturn' (p39): ASH_133 Trask Walker takes back the best ANSWER and returns it to hand. Owner (Krennic Blue, 2026-10-06):
    // Trask takes back "Chimaera". Traced: "Bottom + heal 3" 225 of 225 — the discard pick was the first-legal tiebreak (the oldest
    // card) and the mode lookahead priced the heal as a gain and a card in hand as nothing.
    if (SWUBotFeatureOn('traskreturn') && $head === 'ASH_133#0' && preg_match('/^myDiscard-(\d+)$/', $c, $dm)) {
        $cid = strval((GetDiscard($seat)[intval($dm[1])] ?? null)->CardID ?? '');
        return 1.0 + (_SWUBotIsAnswer($cid) ? 10.0 : 0.0) + 0.1 * intval(CardCost($cid)) - $index * 1e-6;
    }
    if (SWUBotFeatureOn('traskreturn') && $type === 'OPTIONCHOOSE' && $head === 'ASH_133#1') {
        $mz = strval(explode('|', strval(($ctx['following'] ?? [])[0] ?? ''))[1] ?? '');
        $cid = preg_match('/^myDiscard-(\d+)$/', $mz, $dm) ? strval((GetDiscard($seat)[intval($dm[1])] ?? null)->CardID ?? '') : '';
        if (_SWUBotIsAnswer($cid)) return $c === 'Return' ? 1.0 : 0.0;
    }
    // IC27_147 Asajj Ventress — Death From Above (owner rule, 2026-11-03): set her up when her 5 beats what the attacker
    // would deal to the base, so a weak attacker carries her (a 1-power unit is +4). Not a lookahead — the attack has not
    // resolved yet; the engine re-checks it at damage. Ahead of 'modes', whose generic delta would price the arm as nothing.
    if ($type === 'OPTIONCHOOSE' && $head === 'IC27_147#0' && function_exists('_SWUIc27147AttackerBaseDamage')) {
        $uid = intval(explode('|', strval(($ctx['following'] ?? [])[0] ?? ''))[4] ?? 0);
        $dmg = PHP_INT_MAX;
        foreach (GetLiveSeatsArray() as $s) {
            foreach (GetUnitsInPlay(intval($s)) as $u) {
                if (empty($u->removed) && intval($u->UniqueID ?? 0) === $uid) $dmg = _SWUIc27147AttackerBaseDamage($u);
            }
        }
        return $c === ($dmg < 5 ? 'Asajj_Ventress' : 'Attack') ? 1.0 : 0.0;
    }
    // A card's own modal choice (its continuation "CARD#n"): judged by what each option does (feature 'modes').
    if ($type === 'OPTIONCHOOSE' && SWUBotFeatureOn('modes') && strval($ctx['param'] ?? '') !== 'Unit&Pilot'
        && $tip !== 'Choose_a_player_to_deal_indirect_damage' && preg_match('/^[A-Z0-9]+_[A-Z0-9]+#/', $head)) {
        $s = _SWUBotOptionDelta($ctx, $action, $W);
        if ($s !== null) return $s - $index * 1e-6;
    }
    // Feature 'pilotchoice' (p42): a pilot leader's deploy — Pilot whenever a host it can use exists, and the best such host.
    if (SWUBotFeatureOn('pilotchoice') && ($pc = _SWUBotPilotChoiceScore($ctx, $seat, $c, $type, $tip)) !== null) return $pc - $index * 1e-6;
    // Feature 'pilothand' (p76): a pilot from hand or discard — Pilot onto a ready host (an exhausted one for Wedge or a cheap pilot), else Unit.
    if (SWUBotFeatureOn('pilothand') && ($ph = _SWUBotPilotHandScore($ctx, $seat, $c, $type, $tip)) !== null) return $ph - $index * 1e-6;
    if ($type === 'OPTIONCHOOSE' && strval($ctx['param'] ?? '') === 'Unit&Pilot') {
        // Guide: a Pilot goes on a ready Vehicle.
        $want = _SWUBotControlsReadyVehicle($seat) ? 'Pilot' : 'Unit';
        return $c === $want ? 0.2 : 0.0;
    }
    if ($tip === 'Choose_trigger_to_resolve') return _SWUBotTriggerScore($ctx, $c);
    if ($tip === 'Resource_up_to_1_card') {
        // Every style keeps resourcing up to its stop (SWUBotAtResourceStop, a guide: owner ruling 2026-09-14).
        return $c === (SWUBotChooseResourceCards($ctx, 1)[0] ?? null) ? 1.0 : 0.0;
    }
    // Anything else: take it, in first-legal order. Every candidate scores above PASS (0), so an optional
    // "you may" is accepted by default. Owner: "typically it's beneficial"; the harmful cases are caught
    // above by the prompt's wording.
    return 0.01 - $index * 1e-6;
}

// PROPOSAL 'handpick' (2026-10-12, human-game read): what card $cid in $owner's hand threatens $seat. Opponents in the owner's games took
// the ANSWER every time (Condemn, Chimaera, Craving Power x2, Pre Vizsla, Anakin). The answer part: the best unit of mine it defeats
// (SWUBotHandCardKills), or my whole non-leader board for a wipe, priced as W['loss']. The bomb part: its cost, in full when they can cast it by
// next round and divided by one more for each round further out.
const SWU_BOT_HANDPICK_COST_RATE = 0.3;
function _SWUBotOppHandThreat(int $seat, int $owner, string $cid, array $W): float {
    $answer = 0.0;
    $tags = SWUBotCardTags($cid);
    $text = strval(CardText($cid));
    if (in_array('wipe', $tags, true)) {
        foreach (SWUBotUnits($seat) as $u) if (!$u['isLeader']) $answer += SWUBotUnitValue($u);
    } elseif (in_array('debuff-all-enemy-units', $tags, true) || in_array('damage-wipe-enemy', $tags, true)) {
        // Item 10 (owner 2026-10-12): a GLOOM ("Give each enemy unit -3/-3", Bo-Katan SEC_051) or a one-sided damage sweep answers EVERY unit
        // of mine it kills, not just the best one. A -N/-N ignores Shields; damage does not.
        $gloom = preg_match('/-(\d+)\/-\d+/', $text, $gm) ? intval($gm[1]) : null;
        $dmg = preg_match('/deal (\d+) damage to each/i', $text, $dm) ? intval($dm[1]) : null;
        foreach (SWUBotUnits($seat) as $u) {
            $dies = ($gloom !== null && intval($u['remaining']) <= $gloom) || ($dmg !== null && intval($u['shields']) === 0 && intval($u['remaining']) <= $dmg);
            if ($dies) $answer += SWUBotUnitValue($u);
        }
    } else {
        // Item 10: a unit whose When Defeated pays me back (The Legacy Run's 6 damage) is a smaller loss to their removal.
        $theirs = SWUBotEnemyUnits($seat);
        foreach (SWUBotUnits($seat) as $u) {
            if (SWUBotHandCardKills($cid, $u)) $answer = max($answer, max(0.0, SWUBotUnitValue($u) - _SWUBotWdKillValue($u['cardID'], $theirs)));
        }
    }
    $cost = intval(CardCost($cid));
    $soon = 1.0 / (1 + max(0, $cost - SWUResourceCount($owner) - 1));
    return floatval($W['loss']) * $answer + SWU_BOT_HANDPICK_COST_RATE * $cost * $soon;
}

// FEATURE 'handhate' (p44) (owner 2026-10-12, item 1). A look-and-discard play (tag discard-opponent-hand) is worth the card it takes: the most
// threatening card the bot believes is in an opponent's hand (SWUBotOpponentCardModel — SEEN cards in full, the rest by meta likelihood),
// never less than a card when I pick from the whole hand; a NAMED discard (Garindan: "Name a card") only what it can name. "If you do, they
// draw a card" (tag opponent-draw) hands one card back. Maul Blue v2: 51 hand-hate plays; Garindan hit 9/9 naming a SEEN card, 1/4 blind.
function _SWUBotHandHateValue(int $seat, string $cid, array $W): float {
    if (!SWUBotFeatureOn('handhate')) return 0.0;
    $tags = SWUBotCardTags($cid);
    if (!in_array('discard-opponent-hand', $tags, true)) return 0.0;
    $owner = 0;
    foreach (SWUBotOpponents($seat) as $o) {
        if (count(array_filter(GetHand(intval($o)), fn($h) => $h !== null && empty($h->removed))) > 0) { $owner = intval($o); break; }
    }
    if ($owner === 0) return 0.0;
    $best = 0.0;
    foreach (SWUBotOpponentCardModel($seat) as $m) {
        if (floatval($m['inHand']) <= 0.0) continue;
        $best = max($best, min(1.0, floatval($m['inHand'])) * _SWUBotOppHandThreat($seat, $owner, strval($m['cid']), $W));
    }
    $v = preg_match('/\bName a card\b/i', strval(CardText($cid))) ? $best : max(floatval($W['draw']), $best);
    if (in_array('opponent-draw', $tags, true)) $v -= floatval($W['draw']);
    if ($v != 0.0) _SWUBotFired('handhate', $seat);
    return $v;
}

// ══ TWIN SUNS (3-4 seats) TARGETING RULES ═════════════════════════════════════════════════════════════════════════
// Owner, 2026-10-01 (SWUSim/docs/todo-twinsuns-fill-bot.md, "Targeting rules"). Scores are only ever compared within one
// prompt; a hostile pick on my own side scores below PASS (0) so an optional one is declined. Never reached at 2 seats.

// A "pseudo-random" opponent (rules 10/11 — mill, look at a hand: "it doesn't matter to the bot"). Derived from the game,
// the round and the prompt rather than any RNG, so it never touches the game's RNG stream (which the no-op hash and
// undo depend on) and a replayed decision picks the same seat.
function _SWUBotTSRandomOpponent(int $seat, string $tip): int {
    $opps = SWUBotOpponents($seat);
    global $gameName;
    return $opps[crc32(strval($gameName) . '|' . intval(GetTurnNumber()) . '|' . $tip . '|' . $seat) % count($opps)];
}

// Would $dmg to $victim's base defeat it, and if so does that kill win (SWUBotKillWins)? null = not a kill.
function _SWUBotTSBaseKill(int $seat, int $victim, int $dmg): ?bool {
    if ($dmg <= 0 || $dmg < SWUBaseRemainingHp($victim)) return null;
    return SWUBotKillWins($seat, $victim);
}

// A "choose a player" pick ("You&P2&P3" or "P1&P2&P3").
function _SWUBotTSPlayerPick(int $seat, string $c, string $tip, string $param): float {
    $pick  = $c === 'You' ? $seat : intval(substr($c, 1));
    $t     = strtolower(str_replace('_', ' ', $tip));
    $enemy = SWUIsEnemySeat($seat, $pick);
    $mine  = $pick === $seat;
    // 10/11 — mill / discard from a DECK, look at or reveal a hand or deck: a pseudo-random opponent.
    if (preg_match('/\b(mill|deck)\b/', $t) || preg_match('/\b(look at|reveal)\b/', $t)) {
        if (!$enemy) return -1.0;
        return $pick === _SWUBotTSRandomOpponent($seat, $tip) ? 1.0 : 0.5;
    }
    // 2 — damage to a base ("Deal_2_to_which_opponent's_base?"): the focus (SWUBotFocusHp); a defeat only if it wins.
    if (preg_match('/\bbase\b/', $t) && preg_match('/\b(deal|damage)\b/', $t) && !preg_match('/\bheal\b/', $t)) {
        if (!$enemy) return $mine ? -1.0 : -2.0;   // a teammate below me (Team Suns: no friendly fire)
        $kill = _SWUBotTSBaseKill($seat, $pick, preg_match('/(\d+)/', $t, $m) ? intval($m[1]) : 0);
        if ($kill === false) return -0.5;
        return ($kill === true ? 2.0 : 1.0) + 1e-4 * SWUBotFocusHp($pick);
    }
    // 1 — discard from HAND: the opponent holding the most cards.
    if (preg_match('/\bdiscard/', $t)) {
        if (!$enemy) return $mine ? -1.0 : -2.0;
        return 1.0 + 0.01 * count(array_filter(GetHand($pick), fn($o) => $o !== null && empty($o->removed))) + 1e-5 * SWUBaseRemainingHp($pick);
    }
    $helps = (bool)preg_match('/\b(draws?|ready|heal|gains?|for free|play|create)\b/', $t) && !preg_match('/\b(exhaust|damage|defeat)\b/', $t);
    if ($helps) {
        if ($mine) return 1.0;
        if (!$enemy) return 0.5;   // a teammate
        // 9 — a benefit that must name an enemy (TS26 Count Dooku's second pick): the WEAKEST — fewest units, then least HP.
        return -1.0 - 0.01 * count(SWUBotUnits($pick)) - 1e-4 * SWUBaseRemainingHp($pick);
    }
    if (!$enemy) return $mine ? -1.0 : -2.0;   // harm: a teammate is hit last of all (Team Suns: no friendly fire)
    return ($pick === SWUBotOpponent($seat) ? 1.0 : 0.5) + 1e-4 * SWUBotFocusHp($pick);
}

// One unit/base candidate of an MZCHOOSE / MZMAYCHOOSE. null = no Twin Suns rule for it.
function _SWUBotTSUnitPick(int $seat, string $c, string $tip, string $head, string $next, array $W): ?float {
    $t = strtolower(str_replace('_', ' ', $tip));
    $enemy = SWUBotIsEnemyMz($seat, $c);
    $mine  = str_starts_with($c, 'my');
    // 2 — a ping to a base: the focus enemy (SWUBotFocusHp); a defeat only if it wins.
    if (str_contains($c, 'Base-')) {
        $heals = $head === 'HEAL_TARGET' || preg_match('/\bheal\b/', $t);   // "Heal_3_damage_from_a_unit_or_base" says "damage" too
        if (!$heals && ($head === 'DEAL_BASE_DAMAGE' || (preg_match('/\b(deal|damage)\b/', $t) && str_contains($t, 'base')))) {
            if (!$enemy) return $mine ? -1.0 : SWU_BOT_TEAMMATE_HARM;
            $owner = SWUMzOwner($c, $seat);
            $dmg = _SWUBotEffectAmount($tip, $next);
            if ($dmg <= 0) $dmg = intval(explode('|', $next)[1] ?? 0);
            $kill = _SWUBotTSBaseKill($seat, $owner, $dmg);
            if ($kill === false) return -0.5;
            return ($kill === true ? 2.0 : 1.0) + 1e-4 * SWUBotFocusHp($owner);
        }
        // 7 — heal: my base when it is the LOWEST remaining HP at the table.
        if ($heals) {
            if (!$mine) return -1.0;
            $myHp = SWUBaseRemainingHp($seat);
            foreach (SWUBotOpponents($seat) as $o) if (SWUBaseRemainingHp($o) < $myHp) return 0.2;
            return 3.0;
        }
        return null;
    }
    $v = SWUBotViewForMz($seat, $c);
    if ($v === null) return null;
    // A hostile rule on a teammate's unit is below the same rule on mine (Team Suns: no friendly fire).
    $notEnemy = $mine || !SWUBotIsTeammateMz($seat, $c) ? -1.0 : SWU_BOT_TEAMMATE_HARM;
    $hostileVs = function (float $metric) use ($enemy, $notEnemy): float { return $enemy ? 1.0 + 0.01 * $metric : $notEnemy; };
    // 4 — bounce (return to hand): the highest-HP enemy SENTINEL, else the highest-power enemy unit. Leaders cannot be
    // bounced; a TOKEN can (it leaves play), and every upgrade on the target goes with it (a Voltron'd Spy token).
    if ($head === 'BOUNCE_UNIT' || preg_match('/\breturn\b.*\bhand\b|\bbounce\b/', $t)) {
        if ($v['isLeader']) return $enemy ? -1.0 : $notEnemy;
        return $enemy ? ($v['sentinel'] ? 2.0 + 0.01 * $v['hp'] : 1.0 + 0.01 * ($v['power'] + $v['upgrades'])) : $notEnemy;
    }
    // 5 — capture / take control: the most valuable enemy unit.
    if (preg_match('/\bcaptur|\btake control\b/', $t) || str_starts_with($head, 'CAPTURE')) {
        $metric = SWUBotUnitValue($v);
        // FEATURE 'noglorywd' (p60, shipped 2026-10-21): "take control of …, then defeat it" — the unit dies under MY control, so its
        // When Defeated fires for me (a plain capture/steal keeps the unit, so it gets nothing here).
        if ($enemy && SWUBotFeatureOn('noglorywd') && preg_match('/\btake control\b/', $t) && preg_match('/\bdefeat\b/', $t)
            && ($swd = _SWUBotStolenWdValue($seat, $v)) > 0) { $metric += $swd; _SWUBotFired('noglorywd', $seat); }
        return $hostileVs($metric);
    }
    // 3 — exhaust: the highest-power READY enemy unit (exhausting an exhausted one does nothing).
    if ($head === 'EXHAUST_UNIT' || preg_match('/^exhaust\b|\bexhaust (a|an|another|up to|the|target)\b/', $t)) {
        if (!$enemy) return $notEnemy;
        return $v['ready'] ? 1.0 + 0.01 * $v['power'] : 0.05;
    }
    // 6 — defeat: the highest threat (power, then value).
    if ($head === 'DEFEAT_UNIT' || preg_match('/^defeat (a|an|another|up to)\b/', $t)) {
        return $hostileVs($v['power'] + 0.1 * SWUBotUnitValue($v));
    }
    // 7 — heal a unit: my most-damaged unit.
    if ($head === 'HEAL_TARGET' || preg_match('/\bheal\b/', $t)) {
        if ($enemy) return -1.0;
        $damage = $v['hp'] - $v['remaining'];
        return ($mine ? 1.0 : 0.5) + 0.01 * $damage;
    }
    // 8 — Shield / Experience / Advantage / a buff on my unit: my strongest READY attacker.
    if (in_array($head, ['GIVE_SHIELD', 'GIVE_EXPERIENCE', 'GIVE_ADVANTAGE', 'APPLY_PHASE_BUFF'], true)
        || preg_match('/\b(shield|experience|advantage)\b|\+\d+\/\+\d+/', $t)) {
        if ($enemy) return -1.0;
        return ($mine ? 1.0 : 0.5) + ($v['ready'] ? 0.5 : 0.0) + 0.01 * $v['attackPower'];
    }
    return null;
}

// Feature 'takecontrolpick' (p71): the score of $c for a 1v1 "Take_control_of_… unit" prompt (HMW_110 Emperor Palpatine, HMW Rish Loo,
// SEC Grand Moff Tarkin, TWI Sly Moore, LOF Liberated By Darkness); null = not such a prompt. An enemy unit the steal's own Weakness
// defeats (Palpatine gives 2) is a kill, its upgrades gone with it; any other is taken whole, off their board and onto mine. Either way the
// most valuable enemy goes — Ninin's one loss in the read was Palpatine taking Vernestra over a 6/7 Luke the Weakness would have killed.
// My own (or a teammate's) unit scores below PASS, so a "you may" with no enemy worth taking is declined.
function _SWUBotTakeControlScore(int $seat, string $c, string $tip, string $head, array $W): ?float {
    if (!preg_match('/^take_control_of_/i', $tip) || preg_match('/upgrade|resource/i', $tip) || !preg_match('/unit/i', $tip)) return null;
    if (str_contains($c, 'Base-') || ($v = SWUBotViewForMz($seat, $c)) === null) return null;
    if (!SWUBotIsEnemyMz($seat, $c)) return SWUBotIsTeammateMz($seat, $c) ? SWU_BOT_TEAMMATE_HARM : -1.0;
    _SWUBotFired('takecontrolpick', $seat);
    $weak = 0;
    if (preg_match('/^([A-Z0-9]+_[A-Z0-9]+)#/', $head, $m) && preg_match('/give (\d+|a) Weakness tokens? to it/i', strval(CardText($m[1])), $wm))
        $weak = $wm[1] === 'a' ? 1 : intval($wm[1]);
    $score = SWUBotUnitValue($v) * (1.0 + $W['kill']);
    if ($weak > 0 && intval($v['remaining']) <= $weak) $score += 1.0 + _SWUBotKillExtras($v, $W, $seat);
    return $score;
}

// What an unknown continuation's prompt does to its target, read from the raw tooltip: 'sacrifice'
// (defeat one of your own units as a cost), 'hostile', 'beneficial', or '' when the wording says neither.
function _SWUBotTooltipEffect(string $tooltip): string {
    $t = strtolower(str_replace('_', ' ', $tooltip));
    if (preg_match('/\bdefeat (a |an |another )?friendly\b/', $t)) return 'sacrifice';
    // "Give a unit -2/-2" is HOSTILE despite "give" (feature 'targeting'; Talzin debuffed its own units 229 times).
    if (SWUBotFeatureOn('targeting') && preg_match('/-\d+\/-\d+/', $t)) return 'hostile';
    // So is "Give a Weakness token" (HMW_T02, -1/-1): HMW_100 Torrent's own continuation sends it here rather than via
    // GIVE_WEAKNESS, and "give" read as beneficial — the bot Torrented its own Sentinel to death (game 1438045).
    if (SWUBotFeatureOn('targeting') && preg_match('/\bweakness\b/', $t)) return 'hostile';
    if (preg_match('/\b(deal|damage|defeat|exhaust|capture)\b/', $t) || preg_match('/\breturn\b.*\bhand\b/', $t)) return 'hostile';
    if (preg_match('/\b(heal|give|ready|shield|experience|advantage|attach)\b/', $t)) return 'beneficial';
    return '';
}

// The damage (or HP reduction) a hostile prompt deals: "Deal_N_damage…", "…-P/-N…", or the APPLY_PHASE_DEBUFF
// continuation "APPLY_PHASE_DEBUFF|P|N|src". 0 = no amount (exhaust, bounce, defeat, capture, or unknown).
function _SWUBotEffectAmount(string $tip, string $next): int {
    if (preg_match('/deal_(\d+)_damage/i', $tip, $m)) return intval($m[1]);
    if (SWUBotFeatureOn('targeting2') && preg_match('/deal_(\d+)_to_/i', $tip, $m)) return intval($m[1]);   // "Deal_3_to_a_unit"
    if (preg_match('/-\d+\/-(\d+)/', $tip, $m)) return intval($m[1]);
    $p = explode('|', $next);
    return ($p[0] ?? '') === 'APPLY_PHASE_DEBUFF' ? intval($p[2] ?? 0) : 0;
}

// How many Weakness tokens a hostile prompt gives its ONE target (feature 'weakness'): "GIVE_WEAKNESS|N" (Talzin's
// Shuttle), "Give_N_Weakness_tokens…" (Torrent off a Naboo base names its count), any other "…Weakness_token…" = 1.
// 0 = not a Weakness give. Damage in the same prompt (Inferno Squad's "Deal_1_damage…and_give_a_Weakness_token") stays
// in _SWUBotEffectAmount: a Shield stops that half, never this one.
function _SWUBotWeaknessCount(string $tip, string $next): int {
    if (!SWUBotFeatureOn('weakness')) return 0;
    $p = explode('|', $next);
    if (($p[0] ?? '') === 'GIVE_WEAKNESS') return max(1, intval($p[1] ?? 1));
    if (preg_match('/give_(\d+)_weakness_tokens/i', $tip, $m)) return intval($m[1]);
    return preg_match('/weakness_token/i', $tip) ? 1 : 0;
}

// What $weak Weakness tokens (plus $dmg damage a Shield may stop) on the unit view $v are worth to $seat (feature
// 'weakness'). One scale for a single pick and for each part of a spread, so a spread sums cleanly:
//   CLEAN UP — the tokens defeat it: an enemy kill is priced as every other targeted kill; my own unit, as a sacrifice.
//   SOFTEN UP — it survives: each token takes 1 HP and 1 power for the rest of the game; chip-priced (2 points a token),
//   and scaled by the unit's power so the tokens CONCENTRATE on the strongest body (a token on a 1/5 is worth less than
//   one on a 3/5).
function _SWUBotWeaknessScore(int $seat, array $v, bool $enemy, int $dmg, string $head, int $weak, array $W): float {
    // $loss = the HP the give takes, as the core counts it (Weakness + damage a Shield does not stop) — a lever's "is it a kill" test.
    $loss = $weak + ((!str_starts_with($head, 'APPLY_PHASE_DEBUFF') && $v['shields'] > 0) ? 0 : $dmg);
    return SWUBotLeverChain('weakness', _SWUBotWeaknessScoreCore($seat, $v, $enemy, $dmg, $head, $weak, $W), $seat, $v, $enemy, $weak, $W, $loss);   // lever registry
}
function _SWUBotWeaknessScoreCore(int $seat, array $v, bool $enemy, int $dmg, string $head, int $weak, array $W): float {
    $shieldStopsDamage = !str_starts_with($head, 'APPLY_PHASE_DEBUFF') && $v['shields'] > 0;
    $loss = $weak + ($shieldStopsDamage ? 0 : $dmg);
    $kill = SWUBotUnitValue($v) * (1.0 + $W['kill']) + 1.0;
    $soften = $W['chip'] * 2 * $weak * (1.0 + 0.1 * max(0, intval($v['power'])))
            + ($shieldStopsDamage ? 0.0 : SWUBotUnitValue($v) * $W['chip'] * $dmg / max(1, $v['hp']));
    if ($enemy) {
        if (SWUBotDamageKills($v, intval($loss))) return $kill;
        // 'budgetsetup' (p41): what the token adds to my budget wipe's kill set — on top, since a softened body is softened either way.
        $budget = (SWUBotFeatureOn('budgetsetup') && !$v['isLeader']) ? _SWUBotBudgetSetupValue($seat, $v, $loss, $W) : 0.0;
        if (SWUBotFeatureOn('setup') && !$v['isLeader'] && $v['remaining'] - $loss <= _SWUBotFinisherHPFor($seat, $v)) return max($soften, 0.8 * $kill) + $budget;
        return $soften + $budget;
    }
    if (SWUBotDamageKills($v, intval($loss))) return SWUBotFeatureOn('fodder') ? -SWUBotSacrificeCost($v) : -SWUBotUnitValue($v);
    return -$soften;
}

// ── Feature 'budgetsetup' (p41) — Weakness as setup for a budget wipe ────────────────────────────────────────────────
// Ninin vs Wicket Green R5-R7: three Weakness tokens and 3 damage took Luminara (7/7) to 1 HP, and Pre Vizsla's "total of 6 or
// less remaining HP" then defeated her, Teebo and Crix Madine. The token's share of that: SWU_BOT_BUDGET_SETUP of the kill
// weight times what it adds to the wipe's best kill set (a future, answerable kill, and the wipe may never come).
const SWU_BOT_BUDGET_SETUP = 0.5;
const SWU_BOT_BUDGET_SETUP_ROUNDS = 2;   // the R5 token came two rounds before the R7 Pre Vizsla: a resource a round until then

// The biggest budget N among the budget wipes in my hand that I can cast within SWU_BOT_BUDGET_SETUP_ROUNDS rounds (one more
// resource each regroup), else 0.
function _SWUBotBudgetWipeCap(int $seat): int {
    $res = count(array_filter(GetResources($seat), fn($o) => $o !== null && empty($o->removed)));
    $cap = 0;
    foreach (GetHand($seat) as $o) {
        if ($o === null || !empty($o->removed)) continue;
        $cid = strval($o->CardID ?? '');
        if (!preg_match('/Defeat any number of non-leader units with a total of (\d+) or less remaining HP/i', strval(CardText($cid)), $m)) continue;
        if (intval(CardCost($cid)) > $res + SWU_BOT_BUDGET_SETUP_ROUNDS) continue;
        $cap = max($cap, intval($m[1]));
    }
    return $cap;
}

// The best total value of units (['remaining' => HP, 'value' => worth]) whose remaining HP sums to <= $cap: an exact 0/1 knapsack
// over HP (budgets are single digits). A unit at 0 HP or less is dead already and is not counted.
function _SWUBotBudgetKillValue(array $units, int $cap): float {
    $best = array_fill(0, max(0, $cap) + 1, 0.0);
    foreach ($units as $u) {
        $hp = intval($u['remaining']);
        if ($hp <= 0 || $hp > $cap) continue;
        for ($h = $cap; $h >= $hp; $h--) $best[$h] = max($best[$h], $best[$h - $hp] + floatval($u['value']));
    }
    return max($best);
}

// What a Weakness give of $loss on enemy unit $v adds to my budget wipe: SWU_BOT_BUDGET_SETUP x kill weight x (the best kill set's
// value after the token - before it). The enemy non-leader units of every opponent, priced by SWUBotUnitValue.
function _SWUBotBudgetSetupValue(int $seat, array $v, int $loss, array $W): float {
    $cap = _SWUBotBudgetWipeCap($seat);
    if ($cap <= 0) return 0.0;
    $before = []; $after = [];
    foreach (OpponentsOf($seat) as $o) {
        foreach (SWUBotUnits(intval($o)) as $u) {
            if ($u['isLeader']) continue;
            $row = ['uid' => $u['uid'], 'remaining' => $u['remaining'], 'value' => SWUBotUnitValue($u)];
            $before[] = $row;
            if ($u['uid'] === $v['uid']) $row['remaining'] -= $loss;
            $after[] = $row;
        }
    }
    return SWU_BOT_BUDGET_SETUP * $W['kill'] * max(0.0, _SWUBotBudgetKillValue($after, $cap) - _SWUBotBudgetKillValue($before, $cap));
}

// A Weakness spread ("mz:n,mz:n", MZSPLITASSIGN — HMW_071 Ravage), part by part on _SWUBotWeaknessScore's scale.
function _SWUBotWeaknessSplitScore(int $seat, string $candidate, array $W): float {
    $s = 0.0;
    foreach (explode(',', $candidate) as $pair) {
        $bits = explode(':', $pair);
        if (count($bits) < 2 || intval($bits[1]) <= 0) continue;
        $v = SWUBotViewForMz($seat, trim($bits[0]));
        if ($v === null) continue;
        $s += _SWUBotWeaknessScore($seat, $v, SWUBotIsEnemyMz($seat, trim($bits[0])), 0, 'GIVE_WEAKNESS', intval($bits[1]), $W);
    }
    return $s;
}

// "If it costs N or less, defeat it" on the continuation's card (The Tree Remembers): N, else null. Feature 'targeting2'.
function _SWUBotDefeatIfCostAtMost(string $head): ?int {
    if (!preg_match('/^([A-Z0-9]+_[A-Z0-9]+)#/', $head, $m)) return null;
    return preg_match('/if it costs (\d+) or less, defeat it/i', strval(CardText($m[1])), $c) ? intval($c[1]) : null;
}

// A neutral prompt ("Choose_a_unit") behind a card's own continuation: its printed text decides.
function _SWUBotCardTextEffect(string $cardID): string {
    $text = strval(CardText($cardID));
    if (preg_match('/deal \d+ damage to (a|an|another|that) (\w+ )?unit|-\d+\/-\d+/i', $text)) return 'hostile';
    // Feature 'powerdamage' (p49): "…deal damage equal to its power to a unit" (ASH_102 Ravager) — no number, still damage.
    if (SWUBotFeatureOn('powerdamage') && preg_match('/deals? damage equal to (its|that unit\'s|attached unit\'s) power to (a|an|another|that) (\w+ )?unit/i', $text)) return 'hostile';
    // targeting2: "…If it costs N or less, defeat it." / "loses all abilities" are hostile too.
    if (SWUBotFeatureOn('targeting2') && preg_match('/\bdefeat it\b|loses all abilities/i', $text)) return 'hostile';
    // Part 25 'defeatpick': "…choose a friendly unit and an enemy non-leader unit. If you do, defeat THOSE UNITS" (ASH_052
    // Chimaera) — the enemy half read as neutral, so every enemy scored the flat 0.01 and the FIRST listed was taken:
    // a shielded 1-cost Han Solo over an 8-cost Pre Vizsla (owner report 2026-10-03, game 1438045). Reached only for a
    // prompt the friendly-defeat check above has not already classed as a sacrifice.
    if (SWUBotFeatureOn('defeatpick') && preg_match('/\bdefeat (those units|that unit|them)\b/i', $text)) return 'hostile';
    return '';
}

// One on-board pick. An enemy unit hurt by a KNOWN amount: a defeat is worth the whole unit and more; a hit that
// does not defeat, the share of the unit it removes (feature 'targeting'). A Shield stops damage, not a -N/-N.
function _SWUBotTargetScore(int $seat, string $mz, bool $hostile, int $amount, string $head, array $W, int $weak = 0): ?float {
    $enemy = SWUBotIsEnemyMz($seat, $mz);
    // Team Suns: hurting a teammate is never a price worth paying (fodder pricing would make their unit "cheap").
    if ($hostile && SWUBotIsTeammateMz($seat, $mz)) return SWU_BOT_TEAMMATE_HARM;
    $good = $hostile ? $enemy : !$enemy;
    if (str_contains($mz, 'Base-')) return $good ? $W['base'] : -$W['base'];
    $v = SWUBotViewForMz($seat, $mz);
    if ($v === null) return null;
    // $weak Weakness tokens (feature 'weakness'): HP reduction a Shield does not stop — clean up, else soften up.
    if ($weak > 0 && $hostile) return _SWUBotWeaknessScore($seat, $v, $enemy, $amount, $head, $weak, $W);
    // 'defeatimmune' (p36): my defeat effect on an enemy that can't be defeated by enemy card abilities does nothing.
    if ($hostile && $enemy && $amount === 0 && _SWUBotHeadDefeats($head) && SWUBotDefeatFizzles($v)) return 0.0;
    $score = $good ? SWUBotUnitValue($v) : -SWUBotUnitValue($v);
    // 'leaderhunt': a defeat aimed at an enemy leader unit takes its body for the game.
    if ($hostile && $enemy && $amount === 0 && _SWUBotHeadDefeats($head)) {
        $GLOBALS['SWUBotKillCtx'] = 'removal';   // lever 'blockerdeny' prices a Sentinel breach only for removal, not attacks ('breach' has those)
        try { $score += _SWUBotKillExtras($v, $W, $seat); } finally { unset($GLOBALS['SWUBotKillCtx']); }
    }
    // A hostile effect aimed at MY OWN board is a sacrifice: price it as fodder, not as a loss of printed value
    // (feature 'fodder'), so the unit whose defeat pays me back is the one that goes.
    if (!$good && $hostile && !$enemy && SWUBotFeatureOn('fodder')) {
        $score = -SWUBotSacrificeCost($v);
        // ⚠ …but fodder pricing assumes the unit DIES. For a DAMAGE effect that the unit survives it costs only
        // the damage, so pricing every friendly candidate as a sacrifice made the most-hurt unit look like the
        // cheapest one — and a 1-damage ping then picked the ship it KILLS over one it would merely chip
        // (prod bug #1100, game 1402804: Luke JTL_012 shot a 1-HP Y-Wing while a healthy Black One stood next
        // to it). Mirrors the enemy branch below, on the same chip scale. $amount is 0 for defeat/bounce/
        // exhaust (_SWUBotEffectAmount), so those keep the pure sacrifice price, which is correct for them.
        if ($amount > 0 && SWUBotFeatureOn('targeting')) {
            $absorbed = !str_starts_with($head, 'APPLY_PHASE_DEBUFF') && $v['shields'] > 0;
            if ($absorbed) $score = -0.1 * SWUBotUnitValue($v);            // a Shield eats it; the shield is the cost
            elseif ($amount < $v['remaining']) $score = -SWUBotUnitValue($v) * $W['chip'] * $amount / max(1, $v['hp']);
        }
    }
    // "If it costs N or less, defeat it": a unit it defeats is a kill; any other gets only the rider (feature 'targeting2').
    if ($hostile && $enemy && SWUBotFeatureOn('targeting2') && ($n = _SWUBotDefeatIfCostAtMost($head)) !== null) {
        return intval($v['cost']) <= $n ? SWUBotUnitValue($v) * (1.0 + $W['kill']) + 1.0 : 0.1 * SWUBotUnitValue($v);
    }
    if ($hostile && $enemy && $amount > 0 && SWUBotFeatureOn('targeting')) {
        $blocked = !str_starts_with($head, 'APPLY_PHASE_DEBUFF') && $v['shields'] > 0;
        // A Shield stops the hit — and popping it is worth what the Shield was worth ('splitpop', p32). At 0, IG-2000's
        // "1 damage to each of up to 3 units" chipped a 6/6 Pre Vizsla over popping a third Mandalorian token's Shield
        // (owner, 2026-10-04: "it would actually be better to pop 3 shields than to only pop 2 and ping 1 on Pre Vizsla").
        if ($blocked) $score = SWUBotFeatureOn('splitpop') ? _SWUBotShieldPopValue($seat, $v, $W, true) : 0.0;
        elseif (SWUBotDamageKills($v, intval($amount))) $score = SWUBotUnitValue($v) * (1.0 + $W['kill']) + 1.0 + _SWUBotKillExtras($v, $W, $seat);
        elseif (SWUBotFeatureOn('setup') && !$v['isLeader'] && $v['remaining'] - $amount <= _SWUBotFinisherHPFor($seat, $v))
            $score = 0.8 * (SWUBotUnitValue($v) * (1.0 + $W['kill']) + 1.0);   // my finisher defeats it next
        else $score = SWUBotUnitValue($v) * $W['chip'] * $amount / max(1, $v['hp']);
    }
    // Exhaust a READY enemy; buffs go on units that attack this round (a ready friendly unit).
    if ($v['ready'] && (($hostile && $enemy && $head === 'EXHAUST_UNIT') || (!$hostile && !$enemy))) $score += $W['ready'];
    return $score;
}

// Is $head a DEFEAT of the chosen unit — the DEFEAT_UNIT continuation, or a card continuation ("LAW_133#…") whose text defeats
// without taking control first (No Glory, Only Results defeats a unit its caster then controls: not an enemy ability)?
function _SWUBotHeadDefeats(string $head): bool {
    if ($head === 'DEFEAT_UNIT') return true;
    if (!preg_match('/^([A-Z0-9]+_[A-Z0-9]+)#/', $head, $m)) return false;
    $t = strval(CardText($m[1]));
    return (bool)preg_match('/\bdefeat\b/i', $t) && !preg_match('/take control/i', $t);
}

// A candidate: one pick, or an '&'-joined multi-select scored as the sum of its picks (feature 'targeting').
function _SWUBotTargetsScore(int $seat, string $candidate, bool $hostile, int $amount, string $head, array $W, int $weak = 0): ?float {
    $parts = (str_contains($candidate, '&') && SWUBotFeatureOn('targeting')) ? explode('&', $candidate) : [$candidate];
    $sum = 0.0;
    foreach ($parts as $p) {
        $s = _SWUBotTargetScore($seat, $p, $hostile, $amount, $head, $W, $weak);
        if ($s === null) return null;
        $sum += $s;
    }
    return $sum;
}

// ── PROPOSAL 'landomill' (default OFF) — owner ruling 2026-09-23, Lando Calrissian Full Sabacc (LAW_018) ───────────
// "Lando names my own deck early on to ramp up to bombs early. after flip turn (and after my leader unit is killed and
// returned to the leader zone), i either don't use his ability, or i will mill the opponent based on their deck and
// what is left in their deck" — with a spare resource left after the plays you wanted, and when their deck is low the
// mill IS the win condition. Traced 2026-09-23: the shipped bot mills its OWN deck 50/50 times, right before the flip
// and wrong after it.
// ⚠ The Action is a FRONT-side ability, so it is unavailable while deployed: the phases are pre-flip
// (EpicActionUsed false) and flipped-and-returned (EpicActionUsed true, Deployed false).
// ⚠ PUBLIC INFORMATION ONLY. A live Arenabot game does not know the opponent's list, so "their deck" is read from
// what they have SHOWN: their discard pile, their units in play, then their leader and base. Reading GetDeck($opp)
// would be peeking at hidden information and would not transfer out of self-play.
const SWU_BOT_LANDO_ACTION = '/Choose an aspect, then discard a card from a deck/i';

// [$isLandoLeader, $postFlip] for this seat's undeployed Lando, in whichever slot he sits (a Twin Suns seat has two
// leaders). $leaders narrows it to the leader whose Action is being priced (_SWUBotActionLeader).
function _SWUBotLandoPhase(int $seat, ?array $leaders = null): array {
    foreach ($leaders ?? GetLeader($seat) as $l) {
        if ($l === null || !empty($l->removed)) continue;
        $deployed = !empty($l->Deployed) && strval($l->Deployed) !== 'false';
        if ($deployed || !preg_match(SWU_BOT_LANDO_ACTION, strval(CardText(strval($l->CardID ?? ''))))) continue;
        $flipped = !empty($l->EpicActionUsed) && strval($l->EpicActionUsed) !== 'false';
        return [true, $flipped];
    }
    return [false, false];
}

// How often an aspect appears across a bag of CardIDs.
function _SWUBotAspectCounts(array $cardIDs): array {
    $out = [];
    foreach ($cardIDs as $id) {
        foreach (explode(',', strval(CardAspect(strval($id)) ?? '')) as $a) {
            $a = trim($a);
            if ($a !== '') $out[$a] = ($out[$a] ?? 0) + 1;
        }
    }
    return $out;
}

// The aspect worth naming: my own deck before the flip, what they have SHOWN after it.
function _SWUBotLandoAspectCounts(int $seat, bool $postFlip): array {
    if (!$postFlip) {
        return _SWUBotAspectCounts(array_map(fn($o) => strval($o->CardID ?? ''),
            array_filter(GetDeck($seat), fn($o) => $o !== null && empty($o->removed))));
    }
    $opp = SWUBotOpponent($seat);
    $seen = array_map(fn($o) => strval($o->CardID ?? ''), array_filter(GetDiscard($opp), fn($o) => $o !== null && empty($o->removed)));
    foreach (SWUBotUnits($opp) as $v) $seen[] = strval($v['cardID']);
    $counts = _SWUBotAspectCounts($seen);
    if (!empty($counts)) return $counts;
    // Nothing shown yet: their leader and base are the only public read on what their deck is made of.
    $ids = [];
    foreach (GetLeader($opp) as $l) { if ($l !== null && empty($l->removed)) $ids[] = strval($l->CardID ?? ''); }
    $b = GetBase($opp)[0] ?? null;
    if ($b !== null) $ids[] = strval($b->CardID ?? '');
    return _SWUBotAspectCounts($ids);
}

// A card's COLOR aspects — every aspect but Heroism / Villainy.
function _SWUBotColorAspects(string $cardID): array {
    $out = [];
    foreach (explode(',', strval(CardAspect($cardID) ?? '')) as $a) {
        $a = trim($a);
        if ($a !== '' && $a !== 'Heroism' && $a !== 'Villainy') $out[] = $a;
    }
    return $out;
}

// A seat's leader COLOR aspects (public: the leader is face up).
function _SWUBotLeaderColorAspects(int $seat): array {
    $out = [];
    foreach (GetLeader($seat) as $l) {
        if ($l === null || !empty($l->removed)) continue;
        foreach (_SWUBotColorAspects(strval($l->CardID ?? '')) as $a) $out[] = $a;
    }
    return array_values(array_unique($out));
}

// 'landocall' (owner 2026-11-19): the color that makes THEIR deck a near-certain hit, so Full Sabacc mills theirs from the first round —
// "when their leader and base share a color, always pick the opponent and pick that color. and then against another Lando (LAW) leader,
// always pick the color of their base. if they are playing Lando Lake Country, then always pick 'Cunning'" — and any other colorless base
// the same way, their leader's color ("that's another certain hit … always name red against Boba Lakes"). null: theirs is a mixed deck.
function _SWUBotLandoSureCall(int $seat): ?string {
    $opp = SWUBotOpponent($seat);
    $base = GetBase($opp)[0] ?? null;
    $baseColors = $base === null ? [] : _SWUBotColorAspects(strval($base->CardID ?? ''));
    $leaders = array_filter(GetLeader($opp), fn($l) => $l !== null && empty($l->removed));
    if (empty($leaders)) return null;
    foreach ($leaders as $l) {
        if (!preg_match(SWU_BOT_LANDO_ACTION, strval(CardText(strval($l->CardID ?? ''))))) continue;
        // their base's color; a colorless base (Lake Country) leaves Lando's own, Cunning
        return $baseColors[0] ?? (_SWUBotColorAspects(strval($l->CardID ?? ''))[0] ?? null);
    }
    $shared = null;   // a colorless base (Lake Country) adds no color, so their leader's alone decides
    if (!empty($baseColors) || $base === null) $shared = $baseColors;
    foreach ($leaders as $l) {
        $colors = _SWUBotColorAspects(strval($l->CardID ?? ''));
        $shared = $shared === null ? $colors : array_values(array_intersect($shared, $colors));
    }
    return count($shared) === 1 ? $shared[0] : null;
}

// The ONE aspect (any of the six, Heroism / Villainy included) that at least SWU_BOT_SURE_ASPECT_SHARE of my remaining deck carries, else null.
// A card counts once per aspect it has (a double-aspect card is not two hits), so the share IS the chance a milled card matches. The deck is
// my own: its contents are known to me, its order is not read.
const SWU_BOT_SURE_ASPECT_SHARE = 0.90;
function _SWUBotSureAspect(int $seat): ?string {
    $cards = array_filter(GetDeck($seat), fn($o) => $o !== null && empty($o->removed));
    $n = count($cards);
    if ($n === 0) return null;
    $counts = [];
    foreach ($cards as $o) {
        $asp = [];
        foreach (explode(',', strval(CardAspect(strval($o->CardID ?? '')) ?? '')) as $a) { $a = trim($a); if ($a !== '') $asp[$a] = true; }
        foreach ($asp as $a => $_) $counts[$a] = ($counts[$a] ?? 0) + 1;
    }
    arsort($counts);
    $top = array_key_first($counts);
    return ($top !== null && $counts[$top] / $n >= SWUBotLeverNum('SURE_ASPECT_SHARE', SWU_BOT_SURE_ASPECT_SHARE)) ? strval($top) : null;
}

// 'landocall': milling MY deck before the flip, name my base's color — "blue for Lando blue" — or my leader's on a colorless base ("yellow
// if my base is Lake Country").
function _SWUBotLandoOwnCall(int $seat, bool $useSure = true): ?string {
    // 'landosure' (owner 2026-12-10): a deck that carries ONE aspect on 90%+ of its remaining cards names THAT aspect, whatever the base's color
    // is — Lando Blue "Hero" builds are Heroism on every card and Vigilance on ~55%, so "blue for Lando blue" missed 4 mills in 10. Reads the
    // list at runtime (my own remaining deck), so it follows any build: Hero, Vigilance, Cunning (yellow), a splash base.
    if ($useSure && SWUBotFeatureOn('landosure') && ($sureAspect = _SWUBotSureAspect($seat)) !== null) return $sureAspect;
    $base = GetBase($seat)[0] ?? null;
    $colors = $base === null ? [] : _SWUBotColorAspects(strval($base->CardID ?? ''));
    return $colors[0] ?? (_SWUBotLeaderColorAspects($seat)[0] ?? null);
}

// 'landomill' — SHIPPED 2026-10-08 as a p42 feature (owner: "turn it on"); '@try-landomill' still names the proposal.
function _SWUBotLandomillOn(): bool { return SWUBotProposalOn('landomill') || SWUBotFeatureOn('landomill'); }

// Lando mills THEIR deck after the flip (2026-09-23) or once he has 10+ resources (owner 2026-10-08: "Lando aims for 9 for Bo-Katan and
// off-aspect Chimaera … no guaranteed Credits are needed when Lando has 10+ resources. 9 + 1 for the mill ability"). Credit tokens are
// not resources (CR 3.13; SWUResourceCount skips them).
const SWU_BOT_LANDO_MILL_THEIRS_AT = 10;
function _SWUBotLandoMillsTheirs(int $seat, bool $postFlip): bool {
    return $postFlip || SWUResourceCount($seat) >= SWU_BOT_LANDO_MILL_THEIRS_AT;
}

// The two prompts the Action raises. Returns null when this is not a landomill decision.
function _SWUBotLandoDecisionScore(array $ctx, string $c, int $index): ?float {
    if (!_SWUBotLandomillOn()) return null;
    $seat = intval($ctx['seat']);
    [$isLando, $flipped] = _SWUBotLandoPhase($seat);
    if (!$isLando) return null;
    $post = _SWUBotLandoMillsTheirs($seat, $flipped);   // after the flip, or at 10+ resources (owner 2026-10-08)
    $sure = SWUBotFeatureOn('landocall') ? _SWUBotLandoSureCall($seat) : null;
    // 'landocall' tuned (owner 2026-11-19, after the screen leaned negative vs mono decks): "if the bot misses the first two hits against an
    // opponent, then pivot to naming its own deck on the 4R turn. this is to guarantee at least 1 Credit going into the flip turn" — no Credit
    // banked by 4R is what those misses leave ('landoflip' keeps that Credit for the 6R + 3C flip).
    if ($sure !== null && !$flipped && SWUResourceCount($seat) >= SWU_BOT_LANDO_PIVOT_AT && _SWUBotUsableCredits($seat) === 0) {
        _SWUBotFired('landopivot', $seat);
        $sure = null;
    }
    if ($sure !== null) $post = true;                 // a near-certain hit: mill THEIRS, before the flip too
    $tip = strval($ctx['tooltip'] ?? '');
    if ($tip === 'Choose_an_aspect') {
        $call = $sure ?? ($post || !SWUBotFeatureOn('landocall') ? null : _SWUBotLandoOwnCall($seat));
        if ($call !== null && $c === $call) {
            _SWUBotFired('landocall', $seat);
            // 'landosure' coverage = only the calls it CHANGED (the 90%+ aspect is not the base's color).
            if ($sure === null && !$post && SWUBotFeatureOn('landosure') && $call !== _SWUBotLandoOwnCall($seat, false)) _SWUBotFired('landosure', $seat);
            return 3.0 - $index * 1e-6;
        }
        $counts = _SWUBotLandoAspectCounts($seat, $post);
        // OWNER RULING 2026-10-08: milling THEIR deck, name one of THEIR aspects — the leader's COLOR, never Heroism / Villainy: "against a
        // Lake Country deck, it is safe to pick the aspect that is not Hero or Villain … Boba Fett JTL Lake Country, you would mill Red
        // off them (Aggression)" (their cards share the leader's color, not its alignment). Feature 'aspectpick'.
        if ($post && SWUBotFeatureOn('aspectpick') && in_array($c, _SWUBotLeaderColorAspects(SWUBotOpponent($seat)), true)) {
            return 2.0 + 0.01 * floatval($counts[$c] ?? 0) - $index * 1e-6;
        }
        return 1.0 + 0.01 * floatval($counts[$c] ?? 0) - $index * 1e-6;
    }
    if ($tip === 'Discard_from_which_deck?') {
        $want = $post ? "Opponent's_deck" : 'Your_deck';
        if ($c === $want) return 1.0;
        return $c === 'PASS' || $c === '-' ? -1.0 : -$index * 1e-6;   // never decline the mill itself
    }
    return null;
}

// WHEN to use the Action once the leader has come back (the pre-flip half is already the bot's behaviour):
//   - skip it while resources + Credits already cover the biggest card in hand — the Credit buys nothing;
//   - with their deck nearly out, the mill IS the win condition, so it goes FIRST;
//   - otherwise it is a spare-resource play: below the round's real plays, above passing.
function _SWUBotLandoAbilityScore(array $ctx, array $action, array $W): ?float {
    if (!_SWUBotLandomillOn()) return null;
    $seat = intval($ctx['seat']);
    $l = _SWUBotActionLeader($seat, $action);
    if ($l === null) return null;
    [$isLando, $post] = _SWUBotLandoPhase($seat, [$l]);
    if (!$isLando || !_SWUBotLandoMillsTheirs($seat, $post)) return null;
    $theirDeck = count(array_filter(GetDeck(SWUBotOpponent($seat)), fn($o) => $o !== null && empty($o->removed)));
    if ($theirDeck <= SWU_BOT_LANDO_MILL_KILL) return 10.0;            // milling them out is the plan now
    // 'millclock' (owner 2026-10-21, threshold dropped 2026-11-19: "the mill threshold can be for any resource count post-flip. Lando tries to
    // get 1 Credit pre-flip to turn it into 3 Credits. after that, the Credits are less valuable since you will get to 8R/9R anyways") — the
    // mill's denial (their removal and bombs) and deck clock, not the Credit, are the point after the flip, so it is a real play: just above
    // the initiative claim, which ends my round and outscored the 0.02 spare play (5,572 traced rounds), and never the −0.5 below.
    if ($post && SWUBotFeatureOn('millclock')) {
        _SWUBotFired('millclock', $seat);
        return floatval($W['initiative'] ?? 0.05) + 0.01;
    }
    $biggest = 0;
    foreach (GetHand($seat) as $o) { if ($o !== null && empty($o->removed)) $biggest = max($biggest, intval(CardCost(strval($o->CardID ?? '')))); }
    if ($biggest > 0 && SWUTotalPaymentCapacity($seat) >= $biggest) return -0.5;   // nothing left to ramp toward
    return 0.02;                                                       // the spare-resource play, after everything else
}

// Their deck at or under this, and the mill outranks the round's plays: each card they cannot draw is damage.
const SWU_BOT_LANDO_MILL_KILL = 5;
// 'landocall': from this resource count, before the flip, no banked Credit sends the mill back to my own deck (owner 2026-11-19).
const SWU_BOT_LANDO_PIVOT_AT = 4;

// What losing one of my units costs: its value (cost + what dies with it), less what its When Defeated
// ability gives back. Owner: Krennic's sacrificial ramp spends cheap units with beneficial When Defeated.
// The most valuable enemy NON-LEADER unit, in SWUBotUnitValue's currency — what a paired defeat (Chimaera) kills when its
// enemy pick goes to the best target. Every opposing seat (_SWUAllEnemyUnits is team-aware). 0 with none.
function _SWUBotBestEnemyNonLeaderValue(int $seat): float {
    $best = 0.0;
    if (!function_exists('_SWUAllEnemyUnits')) return $best;
    foreach (_SWUAllEnemyUnits($seat) as $u) {
        $v = SWUBotUnitView($u);
        if (!empty($v['isLeader']) || SWUBotDefeatFizzles($v)) continue;   // 'defeatimmune' (p36)
        $best = max($best, SWUBotUnitValue($v));
    }
    return $best;
}

// Feature 'doomedsac' (p18, owner rulings 2a/2b 2026-10-01). A unit that is going to die anyway costs little to sacrifice;
// a deployed leader is still priced above a 2-cost body, so it goes only when no other fodder is on offer.
const SWU_BOT_DOOMED_SAC_COST = 0.5;          // below a healthy 1-cost body (1.0), above fodder that pays back (<= 0)
const SWU_BOT_DOOMED_LEADER_SAC_COST = 2.5;   // above any 2-cost body or token: "assumes no other fodder unit is available"
const SWU_BOT_DOOMED_HP = 2;                  // "2 or less remaining HP"

// "It will die anyway": 2 or less HP left, no Shield, and an enemy unit in its arena hits that hard.
function SWUBotUnitIsDoomed(array $v): bool {
    if (intval($v['remaining']) > SWU_BOT_DOOMED_HP || intval($v['shields']) > 0 || !function_exists('_SWUAllEnemyUnits')) return false;
    foreach (_SWUAllEnemyUnits(intval($v['controller'])) as $u) {
        $e = SWUBotUnitView($u);
        if ($e['arena'] === $v['arena'] && $e['power'] >= intval($v['remaining'])) return true;
    }
    return false;
}

// Feature 'unusedsac' (p18, task 3 from the owner's Online games): a unit still READY in the action phase has not
// attacked yet this round, so sacrificing it now throws that attack away. Measured: the bot's Krennic sacrificed an
// unused unit 31% of the time, the human 0% — attack first, then cash the exhausted body in. Charged only where the
// sacrifice can WAIT (a repeatable Action: the use decision and its pick); for a one-time trade (Chimaera) it only breaks
// ties, so a good trade is never declined over it.
const SWU_BOT_UNUSED_SAC_PER_POWER = 0.5;

function SWUBotUnusedSacPremium(array $v): float {
    if (!SWUBotFeatureOn('unusedsac') || intval($v['attackPower']) <= 0) return 0.0;
    if (empty($v['ready']) && !_SWUBotFreshBody($v)) return 0.0;
    if (!function_exists('GetCurrentPhase') || strval(GetCurrentPhase()) !== 'MAIN') return 0.0;
    return SWU_BOT_UNUSED_SAC_PER_POWER * intval($v['attackPower']);
}

// FEATURE 'freshsac' (p44) (owner 2026-10-12). A unit exhausted because it was PLAYED this phase — it has not attacked, and the opponent has not
// had to answer it — was free to sacrifice ('unusedsac' charges only a READY one). Rounds 1-5, a non-fodder fresh body is charged like a
// ready one. Fodder — a When Defeated that pays back (draw, heal, a resource, a body) or a spent When-Played-only body, i.e. anything whose
// sacrifice cost is below its value — stays free. Krennic Splash, 42 games: fresh non-fodder sacrifices went 2-7; vs aggro, a unit left at the
// end of R3 went 8-1, none 1-5.
const SWU_BOT_FRESHSAC_LAST_ROUND = 5;
function _SWUBotFreshBody(array $v): bool {
    if (!SWUBotFeatureOn('freshsac') || !empty($v['isLeader']) || intval($v['cost']) <= 0 || !isset($v['obj'])) return false;
    if (intval(GetTurnNumber()) > SWU_BOT_FRESHSAC_LAST_ROUND) return false;
    if (!function_exists('SWUUnitEnteredPlayThisPhase') || !SWUUnitEnteredPlayThisPhase($v['obj'])) return false;
    if (function_exists('SWUUnitAttackedThisPhase') && SWUUnitAttackedThisPhase($v['obj'])) return false;
    if (_SWUBotSacrificeCostByValue($v) < SWUBotUnitValue($v) - 1e-9) return false;   // fodder
    _SWUBotFired('freshsac', intval($v['controller']));
    return true;
}

// Feature 'sentinelsac' (p42), owner 2026-10-08: "generally, do not sac active Sentinels. so Gideon or Koska when a token unit is present".
// An ACTIVE Sentinel (printed or gained — the view reads the live keyword) is priced SWU_BOT_SENTINEL_SAC_PREMIUM above its own cost, so
// every other body goes first; a doomed one (it dies anyway) is not protected. ASH_097 Moff Gideon's When Defeated payback priced him as
// fodder: Krennic's Credit Action took him over a bare Krennic unit and over a 3/3 Battlefield Marine.
const SWU_BOT_SENTINEL_SAC_PREMIUM = 10.0;
// 2026-10-11 Krennic workshop, proposal 'nogideon' (owner Q3: "yes" to never sacrificing Gideon, both Krennic lists). ASH_097 Moff Gideon's
// When Defeated payback priced him as fodder: the Credit Action took him 34 times in 200 traced games, Chimaera 4. Priced out of every
// sacrifice pick — and a sacrifice Action whose only fodder is Gideon is not worth using.
const SWU_BOT_NEVER_SAC_COST = 1000.0;
// Team Suns (owner 2026-10-12, "no friendly fire"): a hostile pick, sacrifice or friendly COST aimed at a TEAMMATE's unit or
// base. Below every pick of my own (a never-sacrifice unit included) and below PASS, so the teammate is hit only when the
// engine leaves no other legal answer.
const SWU_BOT_TEAMMATE_HARM = -2000.0;
// PROPOSAL 'rewall' (2026-10-14): against an aggro leader, my LAST active Sentinel in an arena the opponent is in is never sacrificed (the
// Credit Action, Chimaera's friendly pick) unless it dies anyway. The 'sentinelsac' premium only orders it last: the reference canary still
// had Krennic's Credit Action take its own Sentinel 1,264 times (Moff Gideon 924), mostly in R2-R5, and Chimaera ~340.
function _SWUBotIsLastWall(array $v): bool {
    if (empty($v['sentinel']) || !empty($v['isLeader']) || SWUBotUnitIsDoomed($v)) return false;
    $seat = intval($v['controller']);
    if (!SWUBotOpponentIsAggroLeader($seat)) return false;
    foreach (SWUBotUnits($seat) as $u) if ($u['uid'] !== $v['uid'] && $u['arena'] === $v['arena'] && !empty($u['sentinel'])) return false;
    foreach (SWUBotEnemyUnits($seat) as $e) if ($e['arena'] === $v['arena']) { _SWUBotFired('rewall-keep', $seat); return true; }
    return false;
}
function SWUBotSacrificeCost(array $v): float {
    return SWUBotLeverChain('sacrifice', _SWUBotSacrificeCostCore($v), $v);   // lever registry
}
function _SWUBotSacrificeCostCore(array $v): float {
    if (SWUBotProposalOn('nogideon') && strval($v['cardID'] ?? '') === 'ASH_097') return SWU_BOT_NEVER_SAC_COST;
    if (SWUBotProposalOn('rewall') && _SWUBotIsLastWall($v)) return SWU_BOT_NEVER_SAC_COST;
    $cost = _SWUBotSacrificeCostBase($v);
    if (SWUBotFeatureOn('sentinelsac') && !empty($v['sentinel']) && (SWUBotProposalOn('sentsacdoomed') || !SWUBotUnitIsDoomed($v))) $cost += SWUBotLeverNum('SENTINEL_SAC_PREMIUM', SWU_BOT_SENTINEL_SAC_PREMIUM);
    return $cost;
}
function _SWUBotSacrificeCostBase(array $v): float {
    // 'shieldtrader': a printed-Shielded cheap unit is kept while its Shield is up (priced at its full value); once it is gone, fodder (owner: "then sac it") —
    // but after a 0-power token ("I'd sac the Spy since it is weaker on defense"). JTL_032's "When Defeated" is only words in its text,
    // so only a real "When Defeated:" ability earns that discount here.
    if (SWUBotFeatureOn('shieldtrader') && empty($v['isLeader']) && intval($v['cost']) <= 2 && preg_match('/\bShielded\b/', $text = strval(CardText($v['cardID'])))) {
        $own = preg_match('/When Defeated:/i', $text) ? _SWUBotSacrificeCostByValue($v) : SWUBotUnitValue($v);
        if (intval($v['shields']) > 0) return $own;   // its value counts the Shield: above a same-cost body
        $bare = max(0.0, $own - SWUBotLeverNum('BARE_FODDER_DISCOUNT', SWU_BOT_BARE_FODDER_DISCOUNT));
        return SWUBotFeatureOn('doomedsac') && SWUBotUnitIsDoomed($v) ? min($bare, SWU_BOT_DOOMED_SAC_COST + 0.01 * intval($v['power'])) : $bare;
    }
    if (SWUBotFeatureOn('doomedsac')) {
        if (!empty($v['isLeader'])) {
            // 2a: Condemned ("loses all abilities") — sending it back restores the leader's front side.
            $condemned = isset($v['obj']) && function_exists('_SWUUnitHasUpgrade') && _SWUUnitHasUpgrade($v['obj'], 'SEC_038');
            if ($condemned || SWUBotUnitIsDoomed($v)) return min(SWU_BOT_DOOMED_LEADER_SAC_COST, SWUBotUnitValue($v));
        } elseif (SWUBotUnitIsDoomed($v)) {
            // 2b: dying anyway — unless the When Defeated pricing below already makes it cheaper still.
            $byValue = _SWUBotSacrificeCostByValue($v);
            return min(SWU_BOT_DOOMED_SAC_COST, $byValue);
        }
    }
    return _SWUBotSacrificeCostByValue($v);
}

// Feature 'spentetb' (p31): a unit whose ONLY text is a When Played — already used, it is in play — is its body: what its printed
// cost paid for the effect is spent (Ninin's Chimaera took her Solar Sailer, not a unit with an ongoing ability). Any other
// ability or keyword (On Attack, When Defeated, an Action, a "While …", Sentinel, Raid…) keeps the printed-cost pricing.
function _SWUBotOnlySpentWhenPlayed(string $cid): bool {
    $t = trim(strval(CardText($cid)));
    return (bool)preg_match('/^When Played:/i', $t)
        && !preg_match('/When Defeated|On Attack|Action \[|\bWhile\b|Sentinel|Raid|Restore|Overwhelm|Grit|Saboteur|Ambush|Shielded|Hidden|Bounty|Smuggle|Exploit|Piloting|Coordinate/i', $t);
}

function _SWUBotSacrificeCostByValue(array $v): float {
    $value = SWUBotUnitValue($v);
    // Feature 'krennicengine' (p49, BotCreditEngine.php): JTL_032's per-round When Defeated discount is an engine, not a body.
    if (function_exists('SWUBotDiscountEngineValue')) $value += SWUBotDiscountEngineValue(intval($v['controller']), strval($v['cardID']));
    if (SWUBotFeatureOn('spentetb') && _SWUBotOnlySpentWhenPlayed($v['cardID'])) $value = min($value, _SWUBotUnitStatsValue($v));
    $text = strval(CardText($v['cardID']));
    $hasWd = stripos($text, 'When Defeated') !== false;
    if (!$hasWd) return $value;
    if (!SWUBotFeatureOn('fodder')) return max(0.0, $value - 1.5);
    // Feature 'fodder': price the When Defeated by WHAT IT DOES, not a flat allowance. The flat 1.5 collapsed the
    // choice to printed cost, so the cheapest body always went — measured over 48 Krennic games, LAW_159 Expendable
    // Mercenary ("When Defeated: You may resource this unit") was played 40 times and sacrificed 0, while a 1-cost
    // Imperial Door Technician went 39/30. Owner 2026-09-15: sacrificing the Mercenary to Krennic is the deck's
    // ramp — "gaining an exhausted resource and a Credit".
    preg_match('/When Defeated:(.*)$/is', $text, $m);
    $wd = strval($m[1] ?? '');
    // The unit comes BACK (as a resource, into play, or to hand): defeating it is a gain, so it is the first fodder.
    if (preg_match('/\bresource this unit\b|\bplay this unit\b|\breturn this unit\b/i', $wd)) return -1.0;
    // Feature 'thrawnwd' (p42): JTL_002 Thrawn's reuse available — the When Defeated pays back TWICE (one that helps an opponent is not
    // reused, so it is not doubled).
    $times = (SWUBotFeatureOn('thrawnwd') && function_exists('_SWUThrawnReuseMode') && _SWUThrawnReuseMode(intval($v['controller'])) !== null
              && !_SWUBotWdHelpsOpponent($wd)) ? 2 : 1;
    // It pays something back: heal, draw, or a replacement body.
    // Feature 'healfodder' (p49): a heal-only payback counts up to my base's damage (an undamaged base heals nothing).
    if (function_exists('SWUBotHealWdShare') && ($share = SWUBotHealWdShare(intval($v['controller']), $wd)) !== null) return max(0.0, $value - 2.5 * $times * $share);
    if (preg_match('/\bheal \d+|\bdraw (a card|\d+)|\bcreate \d+/i', $wd)) return max(0.0, $value - 2.5 * $times);
    return max(0.0, $value - 1.5 * $times);
}

// A When Defeated text that hands something to an OPPONENT: SEC_215 "Each opponent may ready a resource", JTL_221 "Choose an opponent.
// For this phase, they may play this unit …" (feature 'thrawnwd').
function _SWUBotWdHelpsOpponent(string $wd): bool {
    return (bool)preg_match('/\bopponents?\b[^.]*\bmay\b|Choose an opponent\.[^.]*\bthey may\b/i', $wd);
}

// 2026-10-10 human-game screen, proposal 'noglorywd'. What an enemy unit's When Defeated is worth to ME when I take control of it and
// then defeat it — it fires for its controller at that moment, which is me. SWUBotUnitValue's currency, on the fodder rule's scale:
//   removal — the best OTHER enemy non-leader it kills (at least 1.5): "defeat a/an … unit" any of them; "deal N damage to a unit" only
//             an unshielded one with N or less HP left (2 damage into an 11-cost ship is chip, not that ship's value)
//   heal / draw / create — 2.5;  anything else — 1.5;  one that hands an opponent something (now: them) — 0.
function _SWUBotStolenWdValue(int $seat, array $v): float {
    if (!preg_match('/When Defeated:(.*)$/is', strval(CardText($v['cardID'])), $m)) return 0.0;
    $wd = strval($m[1]);
    if (_SWUBotWdHelpsOpponent($wd)) return 0.0;
    $cap = preg_match('/\bdefeat (a|an|another|up to)\b/i', $wd) ? PHP_INT_MAX
         : (preg_match('/\bdeal (\d+) damage to (a|an|another)\b/i', $wd, $dm) ? intval($dm[1]) : null);
    if ($cap !== null) {
        $best = 0.0;
        if (function_exists('_SWUAllEnemyUnits')) {
            foreach (_SWUAllEnemyUnits($seat) as $u) {
                $e = SWUBotUnitView($u);
                if (!empty($e['isLeader']) || strval($e['uid'] ?? '') === strval($v['uid'] ?? '')) continue;   // not the stolen unit itself
                if ($cap !== PHP_INT_MAX && (intval($e['shields']) > 0 || intval($e['remaining']) > $cap)) continue;   // damage that doesn't kill
                $best = max($best, SWUBotUnitValue($e));
            }
        }
        return max(1.5, $best);
    }
    if (preg_match('/\bheal \d+|\bdraw (a card|\d+)|\bcreate (a|an|\d+)\b/i', $wd)) return 2.5;
    return 1.5;
}

// Owner's draw rule (2026-09-13): draw freely in the early and mid game, but watch the deck-out clock.
// An empty deck costs 3 damage per card not drawn, so 6 per regroup. Measured after drawing $k more, against
// the OPPONENT's deck — a Data Vault deck starts 10 cards deeper, so a long game there ends with me decking first.
//   1.0  — at least 6 regroups of cards left (12), even after allowing for any deficit vs the opponent
//   0.0  — enough cards for now, but the deficit vs the opponent eats the buffer: stop seeking extra draw
//   0.25 — under 12 cards, but the opponent decks out no later than me
//  -1.0  — under 12 cards and I deck out first: drawing only speeds up my own clock
function SWUBotDrawMultiplier(int $seat, int $k = 2): float {
    $live = fn($p) => count(array_filter(GetDeck($p), fn($o) => $o !== null && empty($o->removed)));
    $mine = $live($seat) - $k;
    $theirs = $live(SWUBotOpponent($seat));
    // 2026-10-10 human-game screen, proposal 'fatigueself': once this draw would empty my deck (deck-out next regroup) and I
    // have a board to close with, draw is actively harmful — I take 3/card at the regroup. Push the bot off draw toward closing.
    if (function_exists('SWUBotProposalOn') && SWUBotProposalOn('fatigueself') && $mine <= 0
        && SWUBotBasePotential($seat, SWUBotOpponent($seat), false) > 0) return -2.0;
    if ($mine >= 12 + max(0, $theirs - $mine)) return 1.0;
    if ($mine >= 12) return 0.0;
    return $mine >= $theirs ? 0.25 : -1.0;
}

// Feature 'bombtiming' (owner, 2026-09-17: commit a big unit "when it advances the clock").
// Diagnosis: hard control sees ~7 cards costing 6+ a game and plays 2.33 of them, and dealt only 21-24% of a kill
// across 6-8 rounds. Both conditions must hold, and condition 2 is what makes this "advances the clock" rather than
// merely "is safe": a 6-cost 2-power body that survives everything but does not move the clock earns nothing.
const SWU_BOT_BOMB_COST = 6;
function _SWUBotBombTimingValue(int $seat, string $cid, array $W): float {
    if (!SWUBotFeatureOn('bombtiming')) return 0.0;
    if (intval(CardCost($cid)) < SWU_BOT_BOMB_COST) return 0.0;
    if (!str_contains(strval(CardType($cid)), 'Unit')) return 0.0;
    $opp = SWUBotOpponent($seat);
    $arena = str_contains(strval(CardArena($cid)), 'Space') ? 'Space' : 'Ground';
    $power = intval(CardPower($cid)); $hp = intval(CardHp($cid));
    // A synthetic defender view: SWUBotCombatOutcome reads only shields / power / remaining from the defender.
    $bomb = ['shields' => 0, 'power' => $power, 'attackPower' => $power, 'remaining' => $hp, 'saboteur' => false];
    // 1. It survives: no single enemy unit in its arena defeats it in one attack.
    foreach (SWUBotUnits($opp) as $e) {
        if ($e['arena'] !== $arena) continue;
        if (in_array(SWUBotCombatOutcome($e, $bomb), ['kill-survive', 'trade'], true)) return 0.0;
    }
    // 2. It shortens the clock: recompute SWUBotClock's arithmetic with this unit's power added.
    $guarded = _SWUBotSentinelArenas($opp);
    $pot = SWUBotBasePotential($seat, $opp, false);
    $with = $pot + (($guarded[$arena] ?? false) ? 0 : $power);
    $hpLeft = SWUBaseRemainingHp($opp);
    $clockNow  = $pot  <= 0 ? SWU_BOT_NO_CLOCK : max(1, intdiv($hpLeft + $pot  - 1, $pot));
    $clockWith = $with <= 0 ? SWU_BOT_NO_CLOCK : max(1, intdiv($hpLeft + $with - 1, $with));
    if ($clockWith >= $clockNow) return 0.0;
    // Worth the same per-point rate the attack case uses, so it stays style-scaled and learnable.
    return $W['base'] * $power;
}

// What playing $cid is worth: develop × printed cost, its tag weights, and Aggro's bonus for a unit.
// PROPOSAL 'earlyremoval' — the PLAY half (the resourcing half is in BotResourcing.php). Owner ruling 2026-09-18
// (Q13/Q14). Returns the adjusted play value, or NULL to HOLD the card (the caller scores it -0.5, as the dud gate
// does).
//   bomb-killer + the best enemy target is cheap (cost <= 3) → HOLD it for a bomb, unless the opponent threatens
//     lethal next round (then survival beats saving it — owner, Q15: you hold only "if there is not immediate
//     threat to losing the game").
//   restricted + round <= 4 + a legal cheap target → +W['removal']: spend it now, it goes dead later.
// Cost 3 as "cheap" matches the restricted caps themselves (Crushing Blow 2, The Tree Remembers 3); round 4 is the
// owner's "5R turn … where aggro gets close to finishing the game" (round N = N+1 resources).
const SWU_BOT_CHEAP_TARGET_COST = 3;
const SWU_BOT_EARLY_REMOVAL_LAST_ROUND = 4;
// Three proposals share this hook (all default OFF):
//   'earlyremoval'    — the ORIGINAL, kept byte-for-byte so its measured −22 (p=0.011) stays reproducible:
//                       cost-only hold + restricted-early bonus.
//   'threathold'      — the THREAT-AWARE hold only (SWUBotShouldHoldBombKiller, BotFlavours.php), owner 2026-09-18.
//                       SHIPPED 2026-09-19: now a FEATURE (default ON, '@no-threathold'), not a proposal.
//   'restrictedearly' — the restricted-early bonus only (plus its late auto-resource half in BotResourcing.php):
//                       the split, to learn whether these halves were ever part of earlyremoval's loss.
function _SWUBotEarlyRemovalAdjust(int $seat, string $cid, float $v, array $W): ?float {
    [$cls] = SWUBotRemovalClass($cid);
    $notDying = !SWUBotLethalNextRound(SWUBotMostDangerousOpponent($seat), $seat);
    if ($cls === 'bombkiller') {
        if (SWUBotProposalOn('earlyremoval')) {
            $cheap = SWUBotBestEnemyTargetCost($seat, $cid) <= SWU_BOT_CHEAP_TARGET_COST;
            return ($cheap && $notDying) ? null : $v;
        }
        if (SWUBotFeatureOn('threathold')) {   // SHIPPED 2026-09-19 (feature group 'p5')
            return (SWUBotShouldHoldBombKiller($seat, $cid) && $notDying) ? null : $v;
        }
        return $v;
    }
    if ($cls === 'restricted' && (SWUBotProposalOn('earlyremoval') || SWUBotProposalOn('restrictedearly'))
        && intval(GetTurnNumber()) <= SWU_BOT_EARLY_REMOVAL_LAST_ROUND
        && SWUBotRestrictedRemovalHasTarget($seat, $cid)) {
        return $v + $W['removal'];
    }
    return $v;
}

// 2026-10-10 human-game screen, proposal 'millcredit'. Cards milled off an opponent's deck ("Mill N cards from an opponent's
// deck": SOR_058, TWI_047, JTL_208, HMW_223). Parsed once per CardID.
function _SWUBotOppMillAmount(string $cid): int {
    static $parsed = [];
    if (!array_key_exists($cid, $parsed)) {
        $parsed[$cid] = preg_match("/(?:mill|mills|discard) (\\d+) cards? from an opponent'?s deck/i", strval(CardText($cid)), $m) ? intval($m[1]) : 0;
    }
    return $parsed[$cid];
}

function _SWUBotPlayValue(int $seat, string $cid, array $W, string $fromZone = 'hand', string $route = 'paid'): float {
    // PROPOSAL 'cardvalue' (default OFF): the whole valuation comes from BotCardValue.php instead — Body +
    // Effect - SelfCost, read off the board, in expected base damage. It already includes the
    // `develop x cost` floor and the unitPlay term, so this returns outright rather than adding to the
    // flat tag sum below; a half-migrated valuation would be two models disagreeing.
    // ⚠ The bomb-timing and ctxpower terms below still apply on top — they are about WHEN to commit a card
    // and about board-dependent POWER, neither of which the card model prices.
    if (function_exists('SWUBotProposalOn') && SWUBotProposalOn('cardvalue')) {
        return SWUBotCardValue($seat, $cid, $fromZone, 'midrange', $W)
             + _SWUBotBombTimingValue($seat, $cid, $W)
             + $W['base'] * SWUBotContextSurplus($seat, $cid);
    }
    $v = $W['develop'] * intval(CardCost($cid));
    // Feature 'condetbvalue' (p49, BotCreditEngine.php): a When Played gated on what has entered (Disposable B1) or how many units I
    // control (Lifetree Caravan) that is OFF now carries none of its tag value, and no curve surplus above its cost.
    $condOff = SWUBotFeatureOn('condetbvalue') && $fromZone === 'hand' && function_exists('_SWUBotCondEtbShortfall') && _SWUBotCondEtbShortfall($seat, $cid) > 0;
    // Feature 'mercplay' (p49): the resource a resource-loop unit becomes when the Credit Action takes it this round.
    if (function_exists('SWUBotMercLoopValue')) $v += SWUBotMercLoopValue($seat, $cid, $W);
    foreach (SWUBotCardTags($cid) as $t) {
        if ($condOff) break;
        if ($t === 'debuff-all-enemy-units' || $t === 'heal-on-enemy-defeat') continue;   // board-scaled below, never flat
        // PROPOSAL 'indirectprice' (2026-10-15 ASH lever hunt G1-05/G2-18): tags v3 split 'indirect-damage' out of 'burn' and it never got a
        // weight row, so it priced 0 — Planetary Bombardment sat in hand with 6+ resources in 88/95 Boba DV and 219/233 Piett games. It takes
        // the base-damage weight 'burn' carried before the split.
        $w = ($t === 'indirect-damage' && SWUBotProposalOn('indirectprice')) ? floatval($W['damage-enemy-base'] ?? 0.0) : ($W[$t] ?? 0.0);
        $v += $w * ($t === 'draw' ? SWUBotDrawMultiplier($seat) : 1.0);
        if ($t === 'search-top-deck' && SWUBotFeatureOn('searchvalue')) $v += _SWUBotSearchValue($seat, $cid, $W);
    }
    $v += _SWUBotHandHateValue($seat, $cid, $W);   // proposal 'handhate'
    // FEATURE 'curveplay' (p38; spec 2026-10-05-swusim-curve-value-design.md §4.1): the card's curve SURPLUS — what it is worth
    // over what it costs, in resources, from the owner's prices — is ADDED on top of the cost floor and the tag sum (never
    // replacing them: 'unitvalue' measured −50 doing that). An unpriced card adds 0.
    // $route: 'paid' | 'waived' | 'nopenalty' | 'free' (BotCurveValue.php) | 'nocurve' — a comparison that must not use curve value.
    if (function_exists('SWUBotFeatureOn') && SWUBotFeatureOn('curveplay') && $route !== 'nocurve') {   // feature p38
        $cs = SWUBotCurveSurplus($seat, $cid, intval(round($W['horizon'] ?? SWU_CURVE_STATIC_HORIZON)), true, $route) ?? 0.0;
        $v += floatval($W['curve'] ?? 0.0) * ($condOff ? min(0.0, $cs) : $cs);
    }
    // "Give each enemy unit -X/-X" (owner 2026-10-01): worth the weight once PER enemy unit the shrink would kill —
    // zero on a board of big units, the most on a wide board of weak ones.
    if (in_array('debuff-all-enemy-units', SWUBotCardTags($cid), true)) {
        $v += ($W['debuff-all-enemy-units'] ?? 0.0) * SWUBotDebuffAllEnemyKills($seat, $cid);
    }
    // HEAL-ON-ENEMY-DEFEAT (owner 2026-10-01: Chimaera's lifegain "is what makes the card so good"). Per point of life:
    //   the ENGINE itself — N × the enemy kills it can expect: its own When Played kill plus the removal/sweeps in hand;
    //   any OTHER card while I control engines — N × the kills it makes (Lost and Forgotten heals 5 with Chimaera out).
    // Capped at the base's damage + a round of headroom: life past that is wasted.
    $wHeal = floatval($W['heal-on-enemy-defeat'] ?? 0.0);
    if ($wHeal > 0.0) {
        if (in_array('heal-on-enemy-defeat', SWUBotCardTags($cid), true)) {
            $kills = SWUBotPlayEnemyKills($seat, $cid); $skipped = false;
            foreach (GetHand($seat) as $o) {
                if ($o === null || !empty($o->removed)) continue;
                $hc = strval($o->CardID ?? '');
                if ($hc === $cid && !$skipped) { $skipped = true; continue; }   // the engine's own copy
                $kills += SWUBotPlayEnemyKills($seat, $hc);
            }
            $v += $wHeal * min(SWUBotHealOnDefeatAmount($cid) * $kills, SWUBotHealCap($seat));
        } elseif (($per = SWUBotHealPerEnemyKill($seat)) > 0) {
            $v += $wHeal * min($per * SWUBotPlayEnemyKills($seat, $cid), SWUBotHealCap($seat));
        }
    }
    // POWER STRIKE (owner 2026-10-01): worthless without a striker — the damage-enemy-unit value it carries is taken
    // back — and worth a KILL when the striker's power can defeat an enemy unit. Never a flat weight.
    if (in_array('power-strike', SWUBotCardTags($cid), true)) {
        $p = SWUBotPowerStrikePower($seat, $cid);
        if ($p <= 0) $v -= ($W['damage-enemy-unit'] ?? 0.0) * (in_array('damage-enemy-unit', SWUBotCardTags($cid), true) ? 1.0 : 0.0);
        elseif (SWUBotPowerStrikeCanKill($seat, $p)) {
            // Feature 'cravingstrike' (p71): the kill is worth what it kills — half the weight for a token, up to double for a bomb (unit
            // value / 4, about an average unit).
            if (SWUBotFeatureOn('cravingstrike')) {
                $v += $W['kill'] * max(0.5, min(2.0, SWUBotPowerStrikeBestKill($seat, $p) / 4.0));
                _SWUBotFired('cravingstrike', $seat);
            } else $v += $W['kill'];
        }
    }
    // 2026-10-10 human-game screen, proposal 'millcredit': milling the opponent's deck brings their deck-out (CR §6.1, 3
    // damage/undrawable card) forward. Worth ~3 base-damage equivalents per card milled once their deck is at/below the
    // fatigue horizon; nothing while their deck is deep (milling a healthy deck is near-worthless to a racing bot).
    if (function_exists('SWUBotProposalOn') && SWUBotProposalOn('millcredit') && ($milled = _SWUBotOppMillAmount($cid)) > 0) {
        $oppDeck = count(array_filter(GetDeck(SWUBotOpponent($seat)), fn($o) => $o !== null && empty($o->removed)));
        if ($oppDeck <= SWUBotFatigueHorizon()) $v += ($W['base'] ?? 0.6) * 3 * $milled;
    }
    // 2026-10-10 human-game screen, proposal 'exhaustlock': an exhaust effect denies the opponent's best ready attacker its swing
    // this round — worth ~the base damage that attack threatened (Vane/Hemlock tempo). The flat 'exhaust' weight stays; this is a
    // board-scaled bonus on top, zero against an empty/exhausted enemy board.
    if (function_exists('SWUBotProposalOn') && SWUBotProposalOn('exhaustlock') && in_array('exhaust', SWUBotCardTags($cid), true)) {
        $bestReady = 0;
        foreach (SWUBotUnits(SWUBotOpponent($seat)) as $u) if (!empty($u['ready'])) $bestReady = max($bestReady, intval($u['attackPower']));
        $v += ($W['base'] ?? 0.6) * $bestReady;
    }
    // PROPOSAL 'creditbank' (default OFF): paying for this card out of BANKED CREDITS is a real cost when
    // those Credits are part of a line (owner 2026-09-29, #1099: 6R + 2 Credits + the waiver casts SRI).
    // Zero when nothing is banked, or when no card in hand is reachable with the bank — a Credit that is
    // part of no plan is still worth nothing to hold.
    if (SWUBotProposalOn('creditbank')) $v -= _SWUBotCreditSpendCost($seat, $cid, $W);
    if (str_contains(strval(CardType($cid)), 'Unit')) $v += $W['unitPlay'];
    $v += _SWUBotBombTimingValue($seat, $cid, $W);
    // Feature 'ctxpower' (p28): this function prices a unit by its COST, so a card whose power depends on the
    // board is worth the same here whether it is a 3/3 or a 9/9. Add the board-dependent SURPLUS, priced
    // per point like any other power (W['base'] — the same currency SWUBotTargetValue uses for a swing).
    // Zero for every card without an arm, and zero on an empty board, so the default-OFF proposal changes
    // nothing until it is switched on.
    $v += $W['base'] * SWUBotContextSurplus($seat, $cid);
    // Part 23 'bigcredit': a credit-RAMP deck spends a banked Credit only on a big play (owner 2026-10-03, game 1438045:
    // "krennic didn't bank credits. wasted them right away on Onyx Squad Brute").
    // Feature 'earlycredits' (p40): R1-3 vs an aggro leader the Credits pay for board — owner 2026-10-06, "Spend by R3, then bank".
    if (SWUBotFeatureOn('bigcredit') && SWUBotCreditSpendFor($seat, $cid) > 0 && SWUBotBanksCredits($seat) && !SWUBotCreditWorthy($cid)
        && !(SWUBotFeatureOn('earlycredits') && intval(GetTurnNumber()) <= SWU_BOT_EARLY_CREDIT_ROUNDS && SWUBotOpponentIsAggroLeader($seat))) {
        $v = min($v, -0.5);
    }
    // '@try-wipecredit' (2026-10-07 gap screen): a play that spends a Credit the wipe needs NEXT round is held — Lando (any credit deck) began
    // R4 with Hyperspace Disaster, 5 resources and 1 Credit, spent it on Anakin, and was one short in R5 (7 losses; diagnosis .claude/tmp/diag_vader).
    if (SWUBotProposalOn('wipecredit') && ($spend = SWUBotCreditSpendFor($seat, $cid)) > 0 && !in_array('wipe', SWUBotCardTags($cid), true)
        && ($w = _SWUBotWipeNextRound($seat)) !== null && _SWUBotCapNextRound($seat) - $spend < _SWUBotSeatCost($seat, $w['cid'])) {
        $v = min($v, -0.5);
    }
    return $v;
}

// ── Part 23 'bigcredit' ───────────────────────────────────────────────────────────────────────────────────────────
// Owner ruling 2026-10-03: a banked Credit is for a BIG play — a bomb, removal or a wipe — never the shortfall on a cheap
// body (the round-1 Krennic bot sacrificed a unit for a Credit and spent it at once on a 2-cost Onyx Squadron Brute).
// Chosen over the two 'creditbank' proposals, which protected a whole 6R line and measured WORSE vs Ahsoka Blue (they
// pushed plays below PASS everywhere); this one holds only a cheap play that NEEDS the Credit, so the bot still plays
// every card its resources pay for.
// Only a credit-RAMP deck banks — Krennic. Lando (LAW_018) spends his Credits up to the flip turn: a LANDO plan, not a tempo rule
// (owner, 2026-10-20 — Lando Blue "is not really tempo"); it was keyed off the hand-kept 'tempo' tag until detection replaced it.
// Feature 'earlycredits' (p40) lifts the hold below in rounds 1-3 against an aggro leader. Autopsy 2026-10-06: the bot held 1.0-1.3
// Credits every round while behind on board (R2: 0.9 units vs the owner's 2.2). Owner: "Spend by R3, then bank". The 2026-10-03 report
// that started 'bigcredit' was vs HMW_008, not an aggro leader, and stays held.
const SWU_BOT_EARLY_CREDIT_ROUNDS = 3;
const SWU_BOT_BIGCREDIT_MIN_COST = 5;
const SWU_BOT_BIGCREDIT_TAGS = ['removal', 'wipe', 'debuff-all-enemy-units', 'damage-enemy-unit'];

function SWUBotBanksCredits(int $seat): bool {
    $f = function_exists('SWUBotDeckFlavours') ? SWUBotDeckFlavours($seat) : [];
    return in_array('credit-ramp', $f, true) && strval((GetLeader($seat)[0] ?? null)->CardID ?? '') !== 'LAW_018';
}

// How many banked Credits playing hand card $cid takes: the shortfall the ready resources cannot cover (the engine
// spends Credits automatically, and only then — "defeated 1 Credit token to pay 1 less").
function SWUBotCreditSpendFor(int $seat, string $cid): int {
    if (!function_exists('SWUUsableCreditTokenMzIDs') || !function_exists('SWUComputePlayCost')) return 0;
    $banked = count(SWUUsableCreditTokenMzIDs($seat));
    if ($banked <= 0) return 0;
    foreach (GetHand($seat) as $h) {
        if ($h === null || !empty($h->removed) || strval($h->CardID ?? '') !== $cid) continue;
        return max(0, min($banked, intval(SWUComputePlayCost($seat, $h)) - SWUResourceCount($seat, true)));
    }
    return 0;
}

function SWUBotCreditWorthy(string $cid): bool {
    return intval(CardCost($cid)) >= SWU_BOT_BIGCREDIT_MIN_COST || !empty(array_intersect(SWUBotCardTags($cid), SWU_BOT_BIGCREDIT_TAGS));
}


// An ENABLER — a card whose WHEN PLAYED text improves "the next unit you play this phase" — is worth what it adds
// to that next unit, so it is played BEFORE it (feature 'enablerfirst'; Bug Report game 1105765, ASH_248 Neel and
// HMW_254 Captain Tarpals). Two priced benefits, both read off the card text:
//   · "enters play ready" → the attack that unit can now make this phase, priced like any attack (W['base'] x power,
//     Raid included — a 0-power Tarpals with Raid 2 swings for 2);
//   · "costs N resource(s) less" → the resources saved (W['develop'] x N).
// Zero unless an ELIGIBLE payoff is in hand AND still affordable after this card is paid for — an unused grant is
// worth nothing, and promoting the enabler then would just reorder two plays for no reason. Other benefits
// ("gains Hidden / Shielded") are deliberately not priced: no number to price them with.
// Feature 'keepbody' (p40). Rounds 1-3 vs an aggro leader: Krennic's Credit Action ("Action [Exhaust, defeat a friendly unit]: Create a
// Credit token") does not sacrifice my ONLY unit unless its When Defeated draws. Autopsy 2026-10-06: the bot ended R1 with 0.2 units (a
// 1-drop, sacrificed at once), the owner with 1.2. Owner ruling: "Sac it if it draws" (Ant Droid, Nightsister); a body without a draw stays.
const SWU_BOT_KEEP_BODY_ROUNDS = 3;
function _SWUBotKeepBodyHolds(int $seat): bool {
    if (!SWUBotFeatureOn('keepbody') || intval(GetTurnNumber()) > SWU_BOT_KEEP_BODY_ROUNDS || !SWUBotOpponentIsAggroLeader($seat)) return false;
    $leader = GetLeader($seat)[0] ?? null;
    if ($leader === null || !preg_match('/defeat a friendly unit\]:\s*Create a Credit token/i', strval(CardText(strval($leader->CardID ?? ''))))) return false;
    $units = array_values(array_filter(SWUBotUnits($seat), fn($v) => empty($v['isLeader'])));
    return count($units) === 1 && !preg_match('/When Defeated:[^.]*\bdraw\b/i', strval(CardText($units[0]['cardID'])));
}

// Feature 'discountfirst' (p40). A unit whose STATIC text makes another card cheaper — JTL_032 Director Krennic: "The first unit you
// play each round that has a 'When Defeated' ability costs 1 less" — is played FIRST when that is the only order in which both fit this
// round. Autopsy 2026-10-06: holding the Krennic unit + Ant Droid on round 1 (the owner's opener), the bot played only the Ant Droid in
// 28 of 28 games — Ant Droid first costs 1, and the 2-cost unit no longer fits. 'enablerfirst' reads only a When Played "next unit you
// play this phase" grant. Judged by the lookahead (the hand's play costs after this play), so the discount's own conditions — which
// unit, once a round — are the engine's, not a reading of the text.
const SWU_BOT_DISCOUNT_ORDER_BONUS = 1.0;   // the whole second play this round
function _SWUBotDiscountOrderBonus(int $seat, array $action, string $cid): float {
    if (!str_contains(strval(CardType($cid)), 'Unit') || !preg_match('/\bcosts? \d+ (resources? )?less\b/i', strval(CardText($cid)))
        || preg_match('/next unit you play this phase/i', strval(CardText($cid))) || !function_exists('SWUBotLookahead')) return 0.0;
    $i = intval(substr(SWUBotActionMz($action), strlen('myHand-')));
    $self = GetHand($seat)[$i] ?? null;
    if ($self === null) return 0.0;
    $cap = SWUTotalPaymentCapacity($seat);
    $selfCost = intval(SWUComputePlayCost($seat, $self));
    $left = $cap - $selfCost;
    $costs = function () use ($seat) {
        $out = [];
        foreach (GetHand($seat) as $j => $o) { if ($o !== null && empty($o->removed)) $out[strval($o->CardID ?? '') . '#' . $j] = intval(SWUComputePlayCost($seat, $o)); }
        return $out;
    };
    $before = $costs();
    $after = SWUBotLookahead($seat, $action, fn() => ['c' => array_values(array_filter(array_map(fn($o) => $o === null || !empty($o->removed) ? null : [strval($o->CardID ?? ''), intval(SWUComputePlayCost($seat, $o))], GetHand($seat))))]);
    if ($after === null) return 0.0;
    foreach (GetHand($seat) as $j => $o) {
        if ($j === $i || $o === null || !empty($o->removed)) continue;
        $pid = strval($o->CardID ?? '');
        $was = $before[$pid . '#' . $j] ?? PHP_INT_MAX;
        $now = PHP_INT_MAX;
        foreach ($after['c'] as [$c2, $k2]) if ($c2 === $pid) $now = min($now, $k2);
        // It fits ONLY after this play, and playing it first would leave too little for this one: the order decides a whole play.
        if ($now < $was && $now <= $left && $cap - $was < $selfCost) return SWU_BOT_DISCOUNT_ORDER_BONUS;
    }
    return 0.0;
}

function _SWUBotEnablerFirstBonus(int $seat, array $action, string $cid, array $W): float {
    $text = strval(CardText($cid));
    // The grant must come from PLAYING this card (When Played). A "When Defeated" version says nothing about which card
    // to play first; the "On Attack" version orders an attack instead (_SWUBotAttackEnablerBonus below).
    if (!preg_match('/When Played/i', $text)) return 0.0;
    if (!preg_match('/next unit you play this phase(.*?)\./is', $text, $m)) return 0.0;
    $i = intval(substr(SWUBotActionMz($action), strlen('myHand-')));
    $self = GetHand($seat)[$i] ?? null;
    if ($self === null) return 0.0;
    $left = SWUTotalPaymentCapacity($seat) - intval(SWUComputePlayCost($seat, $self));
    return _SWUBotNextUnitGrantGain($seat, $m[1], $left, $W, fn($j) => $j !== $i);
}

// The ON ATTACK half of the same grant (feature 'enablerfirst'; Bug Report game 1647080: "bot did not attack with
// Neel before playing Tarpals"). ASH_248 Neel is "When Played/On Attack", so a Neel already in play arms the grant
// again by attacking — the swing goes BEFORE the payoff is played, and is worth what the grant adds to it. The
// attack spends nothing, so the payoff only has to fit the whole capacity. $inHand narrows the payoffs (the go-wide
// guide passes its chosen subset).
// Zero when a "enters play ready" grant is already armed (a Neel played or swung this phase): his handler keeps ONE
// flag, and a unit cannot enter "more ready" — a "costs N less" grant stacks (SEC_110 adds one discount per attack).
function _SWUBotAttackEnablerBonus(int $seat, string $cid, array $W, ?callable $inHand = null): float {
    if (!preg_match('/([^\n:]*):[^\n:]*?next unit you play this phase(.*?)\./i', strval(CardText($cid)), $m)) return 0.0;
    if (stripos($m[1], 'On Attack') === false) return 0.0;   // the trigger that carries the grant must be the attack's own
    if (stripos($m[2], 'enters play ready') !== false && GlobalEffectCount($seat, 'SWU_ASH248_READY') > 0) return 0.0;
    return _SWUBotNextUnitGrantGain($seat, $m[2], SWUTotalPaymentCapacity($seat), $W, $inHand ?? fn($j) => true);
}

// What a "the next unit you play this phase <clause>" grant is worth: the best ELIGIBLE payoff in hand that is still
// affordable out of $left resources. Shared by the When Played and On Attack halves of 'enablerfirst'.
function _SWUBotNextUnitGrantGain(int $seat, string $clause, int $left, array $W, callable $inHand): float {
    $readies = stripos($clause, 'enters play ready') !== false;
    $cheaper = preg_match('/costs (\d+) resource/i', $clause, $c) ? intval($c[1]) : 0;
    if (!$readies && $cheaper <= 0) return 0.0;
    // A condition this cannot evaluate ("if it shares a keyword with a friendly unit") — do not guess.
    if (preg_match('/\bif\b/i', $clause)) return 0.0;
    $maxPower = preg_match('/with (\d+) or less power/i', $clause, $p) ? intval($p[1]) : PHP_INT_MAX;
    $best = 0.0;
    foreach (GetHand($seat) as $j => $o) {
        if (!$inHand($j) || $o === null || !empty($o->removed)) continue;
        $pid = strval($o->CardID ?? '');
        if (!str_contains(strval(CardType($pid)), 'Unit')) continue;
        $power = intval(CardPower($pid));
        if ($power > $maxPower) continue;
        $cost = intval(SWUComputePlayCost($seat, $o)) - $cheaper;
        if ($cost > $left) continue;                       // the grant would expire unused
        $raid = preg_match('/\bRaid (\d+)/i', strval(CardText($pid)), $r) ? intval($r[1]) : 0;
        $gain = $readies ? $W['base'] * max(0, $power + $raid) : $W['develop'] * $cheaper;
        $best = max($best, $gain);
    }
    return $best;
}

// Deploying a leader that makes cards in hand cheaper — Piett: "Each Capital Ship unit you play costs 2 resources
// less." — comes before hard-casting them (feature 'enablers'). Judged by the lookahead: each hand card's play
// cost before and after the deploy.
// Feature 'deploystrike' (p39): a leader whose deploy is "When Deployed: Another friendly unit deals damage equal to its power to an
// enemy unit" (LAW_008 Director Krennic) waits until that strike KILLS. Owner 2026-10-06 — Krennic Blue: "Deploy when you have another
// body that can deal big damage to the enemy"; Krennic Splash: "when the When Deployed ping kills". Traced: R6 (7 resources) in 305 of
// 366 deploys. A Shield absorbs the strike, so a shielded enemy is not a kill.
const SWU_BOT_DEPLOY_STRIKE_LEADERS = ['LAW_008'];
function _SWUBotDeployStrikeWaits(int $seat): bool {
    // 2026-10-11 Krennic workshop, proposal 'krennicdeploy' (+4/+6). Owner Q1: "saving for a big unit in play that i know would stick so i
    // can do a big power strike. or if i knew i was already stabilized i deployed to apply pressure." Replaces the any-kill gate below,
    // which deployed at R6 in 75% of games (the owner: R11 median vs the same Hemlock) — deploying also ends the front-side Credit engine.
    if (function_exists('SWUBotKrennicDeployOn') && SWUBotKrennicDeployOn() && strval((GetLeader($seat)[0] ?? null)->CardID ?? '') === 'LAW_008') {
        return !_SWUBotKrennicBigStrikeReady($seat) && !_SWUBotStabilised($seat);
    }
    if (!SWUBotFeatureOn('deploystrike') || !in_array(strval((GetLeader($seat)[0] ?? null)->CardID ?? ''), SWU_BOT_DEPLOY_STRIKE_LEADERS, true)) return false;
    $power = 0;
    foreach (SWUBotUnits($seat) as $v) if (!$v['isLeader']) $power = max($power, intval($v['power']));
    foreach (SWUBotEnemyUnits($seat) as $e) if (intval($e['shields']) === 0 && $power > 0 && $power >= intval($e['remaining'])) return false;
    return true;
}

// 'krennicdeploy': a BIG strike from a host that STICKS — a friendly non-leader unit with power >= the arm's bar (5 / 4 / 6) that no single
// enemy unit in its arena can defeat (a Shield, or more HP left than the strongest enemy there hits for), with an enemy non-leader unit to
// strike at.
function _SWUBotKrennicBigStrikeReady(int $seat): bool {
    $enemies = SWUBotEnemyUnits($seat);
    if (empty(array_filter($enemies, fn($e) => empty($e['isLeader'])))) return false;
    foreach (SWUBotUnits($seat) as $v) {
        if (!empty($v['isLeader']) || intval($v['power']) < SWUBotKrennicDeployBig()) continue;
        $reach = 0;
        foreach ($enemies as $e) if ($e['arena'] === $v['arena']) $reach = max($reach, intval($e['power']));
        if (intval($v['shields']) > 0 || intval($v['remaining']) > $reach) return true;
    }
    return false;
}

// 'krennicdeploy': "stabilised" = the opponent's board needs SWU_BOT_STABILISED_CLOCK+ rounds to kill me AND my units out-power theirs —
// I hold the board, so a deploy is pressure, not a body thrown into a race.
const SWU_BOT_STABILISED_CLOCK = 4;
function _SWUBotStabilised(int $seat): bool {
    $opp = SWUBotOpponent($seat);
    if (SWUBotClock($opp, $seat) < SWU_BOT_STABILISED_CLOCK) return false;
    $mine = 0; $theirs = 0;
    foreach (SWUBotUnits($seat) as $v) if (empty($v['isLeader'])) $mine += intval($v['attackPower']);
    foreach (SWUBotUnits($opp) as $v) $theirs += intval($v['attackPower']);
    return $mine > $theirs;
}

// 2026-10-11 Krennic workshop ('claimspent' / 'claimbomb'): the opponent has nothing left to do this round — no ready resource or usable
// Credit, no ready unit that can attack, and no ready undeployed leader with an Action. Claiming the initiative then costs nothing.
function _SWUBotOpponentSpent(int $seat): bool {
    foreach (SWUBotOpponents($seat) as $o) {
        $o = intval($o);
        if (SWUResourceCount($o, true) > 0) return false;
        if (function_exists('SWUUsableCreditTokenMzIDs') && count(SWUUsableCreditTokenMzIDs($o)) > 0) return false;
        foreach (SWUBotUnits($o) as $u) if (!empty($u['ready']) && intval($u['attackPower']) > 0) return false;
        foreach (GetLeader($o) as $l) {
            if ($l === null || !empty($l->removed)) continue;
            $cid = strval($l->CardID ?? '');
            if (_SWULeaderReadyUndeployed($o, $cid) && preg_match('/\bAction \[/', strval(CardText($cid)))) return false;
        }
    }
    return true;
}

function _SWUBotDeployDiscount(int $seat, array $action, array $W): float {
    if (!function_exists('SWUBotLookahead')) return 0.0;
    $costs = function () use ($seat) {
        $out = [];
        foreach (GetHand($seat) as $i => $o) { if ($o !== null && empty($o->removed)) $out[$i] = intval(SWUComputePlayCost($seat, $o)); }
        return $out;
    };
    $before = $costs();
    $after = SWUBotLookahead($seat, $action, fn() => ['c' => $costs()]);
    if ($after === null) return 0.0;
    $saved = 0;
    foreach ($before as $i => $c) $saved += max(0, $c - ($after['c'][$i] ?? $c));
    return $saved > 0 ? 3.0 + $W['develop'] * $saved : 0.0;
}

// Deploying a leader ONTO a Vehicle — the pilot side — is worth the damage it adds to a swing I have not made yet
// (feature 'pilotdeploy'). Owner report 2026-09-16 (game 469688): with 6 resources, Boba Fett (upgrade side 4/4) and
// two ready Vehicles, the bot attacked with both ships and left Boba in the leader zone. A deploy scored a flat
// W['deploy'] (1.5) while attacking with a 4-power ship scored W['base'] x 4 = 4.0, so attacking always won and the
// pilot slot went to waste — the same blind spot feature 'enablers' fixes for cost reductions, one step later.
//
// The bonus is the upgrade side's power at the same per-point rate the attack case uses, so it is style-scaled:
// Aggro pays 1.0 a point and deploys first, Control pays 0.3 and still prefers a removal Action. Only a READY host
// counts — a pilot on an exhausted ship adds nothing until next round, which the flat deploy weight already covers.
function _SWUBotPilotDeployValue(int $seat, array $action, array $W): float {
    if (!function_exists('CardLeaderCanDeployAsUpgrade') || !function_exists('SWUGetLeaderPilotVehicles')) return 0.0;
    global $playerID;
    $saved = $playerID; $playerID = $seat;
    $li = intval(explode('-', explode('!', strval($action['cardID'] ?? ''), 2)[0])[1] ?? 0);
    $lObj = (GetZone('myLeader')[$li] ?? null);
    $leaderCid = ($lObj === null) ? '' : strval($lObj->CardID ?? '');
    $ready = false;
    if ($leaderCid !== '' && CardLeaderCanDeployAsUpgrade($leaderCid)) {
        // SWUGetLeaderPilotVehicles is the ENGINE's own eligibility list (friendly, still a Vehicle, pilot seats
        // free), so a host that already carries a Pilot — or has lost the trait — never reaches this.
        foreach (SWUGetLeaderPilotVehicles($seat) as $mz) {
            $host = GetZoneObject($mz);
            if ($host !== null && intval($host->Status ?? 0) === 1) { $ready = true; break; }
        }
    }
    $playerID = $saved;
    return $ready ? $W['base'] * floatval(CardUpgradePower($leaderCid) ?? 0) : 0.0;
}

// Deploying a leader while Plot cards sit in my resources is worth the cards it PLAYS (feature 'plotdeploy').
// Plot: "When you deploy a leader, you may play this card from your resources, paying its cost." The deploy itself
// spends nothing (an Epic Action gates on resources CONTROLLED), so the whole pool is still there to pay with — but
// only if the deploy comes FIRST. Owner deck guide 2026-09-16: Ahsoka's flip turn plots Jar Jar (2) and the Naboo
// Starship (4) out of exactly 6 resources, "+12 damage on flip turn and closing the game here". Any ordinary play
// made before the deploy takes the Plot budget with it.
//
// Measured over 60 games: Ahsoka deployed on round 5 every time — the right turn — yet plotted nothing in 24 of 42
// deploys, and the only discriminator was ordering (0.56 cards played before the deploy when it plotted, 1.75 when
// it did not). The resourcer already banks Plot cards first (SWUBotChooseResourceCards), so the cards were there;
// the scorer just had no reason to deploy before spending. Cheapest-first, because plotting two cheap cards beats
// plotting one expensive one — Plot is capped by the budget, not by a card limit.
// The Plot cards in $seat's resources it could actually PAY for if it deployed right now, cheapest first —
// cheapest because Plot is capped by the resource budget, not by a card limit, so two cheap cards beat one dear
// one. Shared by the deploy's score and by the max-units guide, which must agree about what a deploy produces.
// PROPOSAL 'flipholdhand' (owner 2026-10-19, Ahsoka): "you typically do not play the Naboo ship from hand ever. and if a Jar Jar is already
// in resources, then only in niche cases is it okay to play a Jar Jar from hand. for example, if its boost can clear a sentinel or if its
// boost can setup lethal next round." Generalised (owner: split it) to the FLIP-DEPENDENT Plot cards only — most Plot decks cast theirs
// from hand (Topple the Summit, Galen Erso, Chancellor Palpatine), and holding those would throw removal and tempo away:
//   • a "friendly leader unit(s) gain/get" card (Naboo Royal Starship) does nothing before the flip: never from hand while undeployed;
//   • an on-play "+N/+N for this phase" buff (Jar Jar Binks) is a flip burst: with none banked it goes to the resources instead; with one
//     banked it is played from hand only when the +2 clears an enemy Sentinel this round or sets up lethal next round.
// Lifted once the leader has deployed (owner) — SWUBotLeaderDeployThreshold is 0 then.
function _SWUBotFlipHandHold(int $seat, string $cid): bool {
    if (SWUBotLeaderDeployThreshold($seat) <= 0) return false;
    $text = strval(CardText($cid));
    if (!preg_match('/(^|\n)\s*Plot\b/', $text)) return false;
    if (preg_match('/friendly leader units? (gains?|gets?)\b/i', $text)) return true;
    if (!preg_match('/When Played:[^\n]*\+(\d+)\/\+\d+ for this phase/i', $text, $m)) return false;
    $banked = 0;
    foreach (GetResources($seat) as $r) if ($r !== null && empty($r->removed) && CardTitle(strval($r->CardID ?? '')) === CardTitle($cid)) $banked++;
    if ($banked === 0) return true;
    return !_SWUBotFlipBuffNiche($seat, intval($m[1]));
}

// The niche cases where a banked flip buff may still be played from hand: the +$buff lets a ready friendly unit kill an enemy Sentinel it
// cannot kill now, or this round's damage plus $buff and next round's swing reach the opponent's base when they did not without it.
function _SWUBotFlipBuffNiche(int $seat, int $buff): bool {
    $mine = SWUBotUnits($seat);
    foreach (SWUBotEnemyUnits($seat) as $e) {
        if (empty($e['sentinel'])) continue;
        foreach ($mine as $u) {
            if (empty($u['ready']) || $u['arena'] !== $e['arena']) continue;
            if (intval($e['shields']) > 0 && empty($u['saboteur'])) continue;
            $atk = intval($u['attackPower']);
            if ($atk < intval($e['remaining']) && $atk + $buff >= intval($e['remaining'])) return true;
        }
    }
    $opp = SWUBotOpponent($seat);
    $left = function_exists('SWUBaseRemainingHp') ? SWUBaseRemainingHp($opp) : PHP_INT_MAX;
    $now = 0; $next = 0;
    foreach ($mine as $u) { if (!empty($u['ready'])) $now += max(0, intval($u['attackPower'])); $next += max(0, intval($u['power'])); }
    return $now > 0 && $now + $next < $left && $now + $buff + $next >= $left;
}

function _SWUBotAffordablePlots(int $seat): array {
    if (!function_exists('HasKeyword_Plot')) return [];
    global $playerID;
    $saved = $playerID; $playerID = $seat;
    $cap = function_exists('SWUTotalPaymentCapacity') ? intval(SWUTotalPaymentCapacity($seat)) : intval(SWUResourceCount($seat));
    $plots = [];
    foreach (GetResources($seat) as $r) {
        if ($r === null || !empty($r->removed) || !HasKeyword_Plot($r)) continue;
        $cid = strval($r->CardID ?? '');
        if ($cid === '') continue;
        // The printed cost plus this deck's aspect penalty — the same figure the Plot payment will face.
        $cost = function_exists('SWUComputePlayCost') ? intval(SWUComputePlayCost($seat, $r)) : intval(CardCost($cid));
        $plots[] = [$cost, $cid];
    }
    $playerID = $saved;
    // PROPOSAL 'flippackage': with an owner package banked and payable, THAT is what the deploy plays (not the cheapest cards first).
    if (SWUBotProposalOn('flippackage') && ($pk = SWUBotAffordableFlipPackage($seat, $cap)) !== null) {
        return array_map(fn($cid) => [_SWUBotPlotCardCost($seat, $cid), $cid], $pk);
    }
    usort($plots, fn($a, $b) => $a[0] <=> $b[0]);
    $spent = 0; $out = [];
    foreach ($plots as [$cost, $cid]) {
        if ($cost < 0 || $spent + $cost > $cap) continue;
        $spent += $cost;
        $out[] = [$cost, $cid];
    }
    return $out;
}

function _SWUBotPlotDeployValue(int $seat, array $W): float {
    $value = 0.0;
    foreach (_SWUBotAffordablePlots($seat) as [$cost, $cid]) $value += _SWUBotPlayValue($seat, $cid, $W);
    return $value;
}

// An Action that PLAYS a card from hand (Piett's front side) is worth the best card it plays: a pending choice of
// hand cards → the best of them; no choice (one legal card auto-resolves) → the cards that left the hand and are now
// my units (feature 'enablers').
// Could I already cast this card WITHOUT the action being scored? Proposal 'aspectwaiver' — an action that only
// lets me do something I could already do has enabled nothing.
function _SWUBotCardAlreadyPlayable(int $seat, $obj): bool {
    if (!function_exists('SWUComputePlayCost') || !function_exists('SWUTotalPaymentCapacity')) return false;
    return intval(SWUComputePlayCost($seat, $obj)) <= SWUTotalPaymentCapacity($seat);
}

function _SWUBotEnabledPlayValue(int $seat, array $handBefore, array $after, array $W): float {
    $d = $after['decision'] ?? null;
    if ($d !== null) {
        $parts = array_values(array_filter(explode('&', strval($d['param'] ?? ''))));
        if (empty($parts) || count(array_filter($parts, fn($p) => !preg_match('/^myHand-\d+$/', $p))) > 0) return 0.0;
        // Feature 'discardprompt' (p83): choosing the hand card a COST discards plays nothing (Kylo's Action scored 8.3 for a 12-drop in hand).
        if (SWUBotFeatureOn('discardprompt') && preg_match('/^(Discard|Choose_a_card_to_discard)/i', strval($d['tooltip'] ?? ''))) return 0.0;
        $best = 0.0;
        foreach ($parts as $p) {
            $o = GetHand($seat)[intval(substr($p, strlen('myHand-')))] ?? null;
            if ($o === null) continue;
            // PROPOSAL 'aspectwaiver': only credit a card this action actually UNLOCKS.
            // ⚠ THIS IS WHY A ONCE-PER-GAME WAIVER GETS BURNED IN ROUND 1. The value is otherwise the best card
            // the prompt offers whether or not I could already cast it, so LAW_020 Daimyo's Palace scored 0.6 for
            // "enabling" an on-aspect 2-drop it never needed — above PASS, so it was spent immediately. Traced:
            // six of eight games burned it in round 1 at capacity 2, and one game reached round 5 holding LAW_044
            // with the waiver already gone. Reading the cost here is safe: SWUBotLookahead has already RESTORED
            // the pre-action state, so this is "could I cast it WITHOUT this action?".
            if (SWUBotFeatureOn('aspectwaiver') && _SWUBotCardAlreadyPlayable($seat, $o)) continue;
            // Feature 'epicwipe' (p37): against an aggro leader that has NOT flipped, an unlocked wipe is not worth the waiver yet — owner
            // follow-up 2026-10-06, "wipe on HER flip turn only" (rule 5 opens it once she has deployed).
            if (SWUBotFeatureOn('epicwipe') && in_array('wipe', SWUBotCardTags(strval($o->CardID)), true) && SWUBotOpponentIsAggroLeader($seat)
                && empty(array_filter(SWUBotUnits(SWUBotOpponent($seat)), fn($v) => $v['isLeader']))) continue;
            $best = max($best, _SWUBotPlayValue($seat, strval($o->CardID), $W));
        }
        // Nothing unlocked → the action enables nothing, so it is worth nothing here.
        if (SWUBotFeatureOn('aspectwaiver') && $best <= 0.0) return 0.0;
        return $best + 0.1;
    }
    // ⚠ THE SAME "did it actually unlock anything?" TEST IS NEEDED HERE. This branch runs when the prompt
    // AUTO-RESOLVED because there was one legal card — which is the common case for a waiver in the early game,
    // and exactly the round-1 board that burned it. Without the filter the action is credited for the cheap
    // on-aspect card it happened to play, which it could have played anyway.
    $gone = $handBefore;
    foreach ((array)($after['hand'] ?? []) as $cid) { $k = array_search($cid, $gone, true); if ($k !== false) unset($gone[$k]); }
    $inPlay = array_map(fn($u) => $u[0], (array)($after['sig']['mine'] ?? []));
    $alreadyCastable = [];
    if (SWUBotFeatureOn('aspectwaiver')) {
        foreach (GetHand($seat) as $o) {
            if ($o !== null && empty($o->removed) && _SWUBotCardAlreadyPlayable($seat, $o)) $alreadyCastable[] = strval($o->CardID ?? '');
        }
    }
    $v = 0.0;
    foreach ($gone as $cid) {
        // ⚠ An EVENT is played too: it resolves and goes to the discard, so it is never "in play". Requiring that made
        // a waiver unlocking an event worth 0 — LAW_044 Single Reactor Ignition, the very card the owner's 6R + 2 Credit
        // line uses the waiver for (found 2026-10-03 while adding 'waiverhold', which would otherwise have held it).
        if (!in_array($cid, $inPlay, true) && !(SWUBotFeatureOn('waiverhold') && stripos(strval(CardType($cid)), 'Event') !== false)) continue;
        if (in_array($cid, $alreadyCastable, true)) continue;
        $v += _SWUBotPlayValue($seat, $cid, $W, 'hand', 'waived');   // played through the waiver: no aspect penalty
    }
    return $v;
}

// Where an upgrade goes (feature 'picks'): a helpful upgrade on the strongest friendly attacker (ready first); a
// harmful one (negative stats, or "attached unit can't / cannot / loses") on the most valuable enemy.
// Feature 'hostpolicy' (p17). Every attachment is called an "Upgrade", but some are DOWNGRADES — and the board read
// cannot see most of what makes them one (a Bounty, a lost ability, "can't ready"), so neither the gift check nor the
// host pick could tell. Owner rulings 2026-10-01 place each listed card; anything unlisted keeps the generic scoring.
//   enemy      — only on an enemy unit
//   own        — only on my own unit
//   own-small  — only on my own unit whose printed stats it raises (LOF_056: printed 5/5 — "doesn't see play")
//   entrenched — an enemy unit WITHOUT Overwhelm, or my own Sentinel (SOR_072, "the only one so far that is truly mixed")
//   condemn    — SEC_038: an enemy unit not already Condemned, or MY unit that already is. A second copy's "loses all
//                other abilities" stops the first copy's ability being gained (official reminder), so on my unit it
//                cancels the defender's -6/-0 disclose — and on an enemy unit it would cancel my own Condemn.
const SWU_BOT_UPGRADE_HOST_POLICY = [
    // Grants a Bounty, or pays the opponent when the unit is defeated.
    'SHD_221' => 'enemy', 'SHD_068' => 'enemy', 'SHD_071' => 'enemy', 'SHD_123' => 'enemy', 'SHD_125' => 'enemy',
    'SHD_173' => 'enemy', 'SHD_176' => 'enemy', 'SHD_222' => 'enemy', 'SHD_226' => 'enemy', 'SHD_261' => 'enemy',
    'LAW_141' => 'enemy',
    // Strips abilities / stops or taxes readying.
    'SHD_072' => 'enemy', 'SEC_054' => 'enemy', 'SHD_193' => 'enemy', 'LAW_077' => 'enemy',
    'JTL_192' => 'enemy', 'ASH_088' => 'enemy',
    // Negative stats, or damages its host.
    'TWI_070' => 'enemy', 'LAW_127' => 'enemy', 'ASH_054' => 'enemy', 'ASH_085' => 'enemy', 'ASH_150' => 'enemy',
    'ASH_198' => 'enemy',   // Nowhere to Hide: "no one ever plays it on their own unit"
    'SOR_122' => 'enemy',   // Traitorous: its whole value is taking control of an enemy unit
    // Owner: always on my own unit.
    'ASH_228' => 'own',     // Preparation — on a unit that just entered play or already attacked (already exhausted)
    'LOF_139' => 'own', 'JTL_260' => 'own', 'LOF_138' => 'own', 'LAW_225' => 'own',
    'LOF_056' => 'own-small',
    'SOR_072' => 'entrenched',
    'SEC_038' => 'condemn',
];

// Is $cid a DOWNGRADE — worse for the unit it is attached to (feature 'weakness', p19)? The Weakness token (HMW_T02,
// -1/-1) and every enemy-only policy card. Not SOR_122 Traitorous: once attached, its host is MINE, so it is my upgrade.
function SWUBotIsDowngrade(string $cid): bool {
    if ($cid === 'HMW_T02') return true;
    return $cid !== 'SOR_122' && (SWU_BOT_UPGRADE_HOST_POLICY[$cid] ?? '') === 'enemy';
}

// May $upgradeID go on the unit view $v (on $enemy's side)? null = the card has no policy.
function _SWUBotHostAllowed(string $upgradeID, array $v, bool $enemy): ?bool {
    $policy = SWU_BOT_UPGRADE_HOST_POLICY[$upgradeID] ?? null;
    if ($policy === null) return null;
    switch ($policy) {
        case 'enemy': return $enemy;
        case 'own':   return !$enemy;
        case 'own-small':
            $p = intval(CardPower($v['cardID'])); $h = intval(CardHp($v['cardID']));
            return !$enemy && $p <= 5 && $h <= 5 && ($p < 5 || $h < 5);
        case 'entrenched': return $enemy ? !$v['overwhelm'] : $v['sentinel'];
        case 'condemn':    return $enemy !== _SWUUnitHasUpgrade($v['obj'], 'SEC_038');
    }
    return null;
}

// The legal hosts for $cid the policy allows, or null when the card has no policy.
function _SWUBotPolicyHosts(int $seat, string $cid): ?array {
    if (!isset(SWU_BOT_UPGRADE_HOST_POLICY[$cid])) return null;
    $out = [];
    foreach (SWUGetUpgradeValidTargets($seat, $cid) as $mz) {
        $v = SWUBotViewForMz($seat, $mz);
        if ($v !== null && _SWUBotHostAllowed($cid, $v, SWUBotIsEnemyMz($seat, $mz))) $out[] = $mz;
    }
    return $out;
}

function _SWUBotAttachScore(int $seat, string $mz, string $upgradeID, array $W): ?float {
    $v = SWUBotViewForMz($seat, $mz);
    if ($v === null) return null;
    $enemy = SWUBotIsEnemyMz($seat, $mz);
    if (SWUBotFeatureOn('hostpolicy') && ($allowed = _SWUBotHostAllowed($upgradeID, $v, $enemy)) !== null) {
        if (!$allowed) return -100.0;
        if ($enemy) return SWUBotUnitValue($v);          // the bigger enemy, the more it takes
        if (SWU_BOT_UPGRADE_HOST_POLICY[$upgradeID] === 'own-small')            // the most printed stats gained
            return 10.0 - intval(CardPower($v['cardID'])) - intval(CardHp($v['cardID']));
        // "When Played: Exhaust attached unit" (Preparation) costs nothing on a unit that is already exhausted.
        $exhaustsHost = preg_match('/When Played: Exhaust attached unit/i', strval(CardText($upgradeID))) === 1;
        return $v['attackPower'] + 0.1 * SWUBotUnitValue($v)
             + ($exhaustsHost ? ($v['ready'] ? -$W['ready'] : $W['ready']) : ($v['ready'] ? $W['ready'] : 0.0));
    }
    $harmful = intval(CardUpgradePower($upgradeID)) < 0 || intval(CardUpgradeHp($upgradeID)) < 0
        || preg_match("/attached unit (can't|cannot|loses)/i", strval(CardText($upgradeID)))
        || (SWUBotFeatureOn('targeting2') && preg_match('/loses all (other )?abilities|gets -\d+\/-\d+/i', strval(CardText($upgradeID))));
    if ($harmful) return $enemy ? SWUBotUnitValue($v) : -SWUBotUnitValue($v);
    if ($enemy) return -SWUBotUnitValue($v);
    // Part 20 'readyhost': "When played: attack with attached unit" — only a READY host can make that attack, worth what
    // it hits for with the upgrade on. An exhausted host gets nothing from it (JTL_203 Han Solo went on an exhausted T-6).
    $attack = (SWUBotFeatureOn('readyhost') && $v['ready'] && in_array('grants-attack', SWUBotCardTags($upgradeID), true))
        ? 1.0 + $v['attackPower'] + max(0, intval(CardUpgradePower($upgradeID))) : 0.0;
    return $v['attackPower'] + ($v['ready'] ? $W['ready'] : 0.0) + 0.1 * SWUBotUnitValue($v) + $attack;
}

// ── Part 20 'buffspread' — a Support leader's flip turn (owner rulings 2026-10-02, Ahsoka ASH_009) ──────────────────
// Arenas where an attack cannot reach a base: some opponent has a Sentinel there (exhausted ones still guard).
function _SWUBotBlockedArenas(int $seat): array {
    $out = ['Ground' => false, 'Space' => false];
    foreach (SWUBotOpponents($seat) as $opp) {
        foreach (_SWUBotSentinelArenas($opp) as $arena => $has) if ($has) $out[$arena] = true;
    }
    return $out;
}

// My Support attack is still to come: a live Support trigger of mine on the effect stack.
function _SWUBotSupportPending(int $seat): bool {
    foreach (GetEffectStack() as $e) {
        if (empty($e->removed) && strval($e->TriggerType ?? '') === 'Support' && intval($e->Controller ?? 0) === $seat) return true;
    }
    return false;
}

// The Raid the Support SOURCE has (e.g. SEC_099 Naboo Royal Starship's Raid 2 on a deployed Ahsoka): Support LENDS it to the
// Supported unit (owner ruling, "Support lends gained abilities"), so a Support attacker breaches with it. The source is
// the unit at $sourceMz (the Support-attacker prompt carries it: "SWUSupportChooseAttacker|<mz>"), else the unit of mine
// whose card a live Support trigger names — never "my leader with the most Raid": a Twin Suns seat has two leaders.
// 0 when there is no source.
function _SWUBotSupportLentRaid(int $seat, ?string $sourceMz = null): int {
    $raid = fn(array $v) => max(0, intval($v['attackPower']) - intval($v['power']));
    if ($sourceMz !== null && $sourceMz !== '') { $v = SWUBotViewForMz($seat, $sourceMz); return $v === null ? 0 : $raid($v); }
    $cards = [];
    foreach (GetEffectStack() as $e) {
        if (empty($e->removed) && strval($e->TriggerType ?? '') === 'Support' && intval($e->Controller ?? 0) === $seat) $cards[strval($e->CardID ?? '')] = true;
    }
    $best = 0;
    foreach (SWUBotUnits($seat) as $v) if (isset($cards[$v['cardID']])) $best = max($best, $raid($v));
    return $best;
}

// The unit that should make the Support attack: a ready non-leader unit ("another unit"), in an arena that reaches the
// base if any does, the strongest attacker there (Raid is lent to whoever it is, so it never changes the pick).
function _SWUBotSupportPlanUid(int $seat, int $bonus = 0): int {
    $blocked = _SWUBotBlockedArenas($seat);
    $lent = _SWUBotSupportLentRaid($seat);
    // 'stacklethal' (p36): the Plot buffs still to come and the base they must finish.
    $stack = SWUBotFeatureOn('stacklethal');
    $plotLeft = $stack ? _SWUBotPlotBuffsLeft($seat) : 0;
    $hp = $stack ? SWUBaseRemainingHp(SWUBotOpponent($seat)) : PHP_INT_MAX;
    $best = null; $bestKey = null;
    foreach (SWUBotUnits($seat) as $v) {
        if (!$v['ready'] || $v['isLeader']) continue;
        // 'breach' (p26): a Sentinel this unit can defeat with the buff on offer is not a write-off.
        $clear = !$blocked[$v['arena']] || (SWUBotFeatureOn('breach') && _SWUBotCanBreach($v, $bonus + $lent));
        // 'stacklethal' (p36): this unit's ONE attack with every buff on it (and its own On Attack boost) finishes the base.
        $lethal = $stack && !$blocked[$v['arena']] && $v['attackPower'] + $bonus + $plotLeft + _SWUBotSelfAttackBoost($seat, $v) + $lent >= $hp;
        $key = [$lethal ? 1 : 0, $clear ? 1 : 0, $v['attackPower'], $v['remaining'], -$v['uid']];
        if ($bestKey === null || $key > $bestKey) { $best = $v; $bestKey = $key; }
    }
    return $best === null ? 0 : $best['uid'];
}

// 'stacklethal' (p36): the "+N/+N to another friendly unit for this phase" still to come from Plot cards in my resources, greedily
// as far as my ready resources pay (SEC_111 Jar Jar Binks: +2 for 2). Only meaningful in a deploy's Plot window.
function _SWUBotPlotBuffsLeft(int $seat): int {
    $cap = SWUTotalPaymentCapacity($seat); $sum = 0;
    foreach (GetResources($seat) as $r) {
        if ($r === null || !empty($r->removed)) continue;
        $cid = strval($r->CardID ?? '');
        if (!function_exists('HasKeyword_Plot') || !HasKeyword_Plot($r)) continue;
        if (!preg_match('/give another friendly unit \+(\d+)\/\+\d+ for this phase/i', strval(CardText($cid)), $m)) continue;
        $c = intval(CardCost($cid));
        if ($c > $cap) continue;
        $cap -= $c; $sum += intval($m[1]);
    }
    return $sum;
}

// 'stacklethal' (p36): the boost $v gives ITSELF on attack — "On Attack: … this unit gets +N/+0 for this attack" (ASH_203 Mando's
// N-1 Starfighter: "You may exhaust a friendly (non-upgrade) leader. If you do, …" — needs a ready leader of mine).
function _SWUBotSelfAttackBoost(int $seat, array $v): int {
    $t = strval(CardText($v['cardID']));
    if (!preg_match('/On Attack:[^"]*?this unit gets \+(\d+)\/\+0 for this attack/i', $t, $m)) return 0;
    if (stripos($t, 'exhaust a friendly (non-upgrade) leader') !== false) {
        $ready = false;
        foreach (SWUBotUnits($seat) as $u) if ($u['isLeader'] && $u['ready']) $ready = true;
        foreach (GetLeader($seat) as $l) if ($l !== null && empty($l->removed) && _SWULeaderReadyUndeployed($seat, strval($l->CardID ?? ''))) $ready = true;
        if (!$ready) return 0;
    }
    return intval($m[1]);
}

// The Support attacker: the strongest in an arena that reaches the base. After the Plot buffs that is the planned unit —
// the same order _SWUBotSupportPlanUid uses — so no separate plan check is needed (a mutation of one proved it inert).
function _SWUBotSupportAttackerScore(int $seat, array $v, string $sourceMz = ''): float {
    $blocked = _SWUBotBlockedArenas($seat)[$v['arena']] && !(SWUBotFeatureOn('breach') && _SWUBotCanBreach($v, _SWUBotSupportLentRaid($seat, $sourceMz)));
    return ($blocked ? 0.1 : 1.0) * (1.0 + 0.1 * $v['attackPower'] + 0.001 * $v['remaining']);
}

// Feature 'buffsave' (p73, bug report P-20): the friendly unit a "+$pow/+$hp for this phase" saves from a one-hit kill this phase, or 0.
// Saved = some READY enemy unit that can attack it (same arena; no other friendly Sentinel there unless it has Saboteur) kills it now, and
// none does with the buff on (SWUBotCombatOutcome: Shields, Saboteur, hpImmune). Worth it only when the unit's loss outweighs the base
// damage the buff would add (W['loss'] × value vs W['base'] × $pow), and never over a buffed Support attack that finishes the base
// ('stacklethal''s arithmetic). The most valuable saved unit wins. P-20: Karis 7 vs Ahsoka 5/6 → 7/8 survives and kills Karis back.
function _SWUBotBuffSaveUid(int $seat, int $pow, int $hp, array $W): int {
    if ($hp <= 0) return 0;
    $opp = SWUBotOpponent($seat);
    $plan = _SWUBotSupportPlanUid($seat, $pow);
    foreach (SWUBotUnits($seat) as $p) {
        if ($p['uid'] !== $plan) continue;
        $reach = $p['attackPower'] + $pow + _SWUBotPlotBuffsLeft($seat) + _SWUBotSelfAttackBoost($seat, $p) + _SWUBotSupportLentRaid($seat);
        if (!_SWUBotBlockedArenas($seat)[$p['arena']] && $reach >= SWUBaseRemainingHp($opp)) return 0;   // the buff finishes them instead
    }
    $mine = SWUBotUnits($seat);
    $best = 0; $bestValue = 0.0;
    foreach ($mine as $v) {
        $value = SWUBotUnitValue($v);
        if (floatval($W['loss'] ?? 1.0) * $value <= floatval($W['base'] ?? 0.6) * $pow) continue;
        $guarded = false;
        foreach ($mine as $s) if ($s['uid'] !== $v['uid'] && $s['arena'] === $v['arena'] && $s['sentinel']) $guarded = true;
        $buffed = array_merge($v, ['remaining' => $v['remaining'] + $hp, 'hp' => $v['hp'] + $hp, 'power' => $v['power'] + $pow]);
        $killsNow = false; $killsAfter = false;
        foreach (SWUBotOpponents($seat) as $o) foreach (SWUBotUnits($o) as $e) {
            if (!$e['ready'] || $e['arena'] !== $v['arena'] || ($guarded && !$e['saboteur'])) continue;
            if (in_array(SWUBotCombatOutcome($e, $v), ['kill-survive', 'trade'], true)) $killsNow = true;
            if (in_array(SWUBotCombatOutcome($e, $buffed), ['kill-survive', 'trade'], true)) $killsAfter = true;
        }
        if ($killsNow && !$killsAfter && $value > $bestValue) { $best = $v['uid']; $bestValue = $value; }
    }
    return $best;
}

// A friendly "+N for this phase" during the flip turn, or null when this is not one (the ordinary scoring decides).
//  · the Support attack is still pending (Jar Jar's Plot): the planned Support attacker. The leader only when there is
//    none — a +2/+2 on her still beats passing (an explicit "avoid the leader" was proved inert by mutation and removed);
//  · the Supported unit's borrowed On Attack (the source is a leader card, the attacker is not a leader): the leader;
//  · the leader's own On Attack: any ready unit that still attacks.
// Everywhere: a buff on a unit in a Sentinel-blocked arena is wasted for the base race, so it scores near the bottom; one on
// an exhausted unit (other than the one attacking now) does nothing at all, so it scores below that — a blocked unit still
// attacks a unit. Tied, the just-played (exhausted) Jar Jar or Royal Starship took the +2 over a ready ship whenever a
// space Sentinel stood (2026-10-03 canary traces, Ahsoka vs Luke ASH DV).
function _SWUBotBuffSpreadScore(array $ctx, int $seat, string $c): ?float {
    if (!preg_match('/^(my|p\d+)(GroundArena|SpaceArena)-\d+$/', $c)) return null;
    $v = SWUBotViewForMz($seat, $c);
    if ($v === null || intval($v['controller']) !== $seat) return null;
    $src = strval(explode('|', strval(($ctx['following'] ?? [])[0] ?? ''))[3] ?? '');
    $pending = _SWUBotSupportPending($seat);
    // The attacker of an On Attack prompt rides in the combat resume step ("SWU_TRIGGER_RESUME|1|COMBAT|<attacker>|…"):
    // _SWUBotDecisionAttacker reads only the attack-target / Ambush prompts and returns null here.
    $att = _SWUBotDecisionAttacker($ctx);
    foreach ((array)($ctx['following'] ?? []) as $f) {
        if ($att === null && preg_match('/^SWU_TRIGGER_RESUME\|\d+\|COMBAT\|([^|]+)\|/', strval($f), $m)) $att = SWUBotViewForMz($seat, $m[1]);
    }
    $fromLeader = $src !== '' && stripos(strval(CardType($src)), 'Leader') !== false && $att !== null;
    if (!$pending && !$fromLeader) return null;
    $amount = intval(explode('|', strval(($ctx['following'] ?? [])[0] ?? ''))[1] ?? 0);   // APPLY_PHASE_BUFF|<amount>|…
    // Feature 'buffsave' (p73, bug report P-20): a "+N/+M" whose HP lifts a friendly unit out of a ready enemy's one-hit reach goes there —
    // ahead of the planned Support attacker, and whether or not that unit is ready (HP defends an exhausted unit too). Checked first.
    if ($pending && !$fromLeader && SWUBotFeatureOn('buffsave') && preg_match('/\+(\d+)\/\+(\d+)/', strval($ctx['tooltip'] ?? ''), $bm)
        && $v['uid'] === _SWUBotBuffSaveUid($seat, intval($bm[1]), intval($bm[2]), SWUBotWeights(strval($ctx['style'] ?? 'midrange'), $seat))) {
        _SWUBotFired('buffsave', $seat);
        return 50.0 + 0.01 * SWUBotUnitValue($v);
    }
    // While the Support attack is pending (Jar Jar's prompt), the unit that MAKES it — the plan, and only the plan — also
    // borrows the Support source's Raid. Any other candidate attacks without it.
    $lent = ($pending && !$fromLeader && !$v['isLeader'] && $v['uid'] === _SWUBotSupportPlanUid($seat, $amount)) ? _SWUBotSupportLentRaid($seat) : 0;
    $blocked = _SWUBotBlockedArenas($seat)[$v['arena']] && !(SWUBotFeatureOn('breach') && _SWUBotCanBreach($v, $amount + $lent));
    $attackingNow = $att !== null && $att['uid'] === $v['uid'];
    if (!$v['ready'] && !$attackingNow) return 0.001 + 0.0001 * SWUBotUnitValue($v);   // expires unused, but no worse than PASS
    if ($blocked) return 0.01 + 0.0001 * SWUBotUnitValue($v);                        // still attacks — a unit, not the base
    $score = 1.0 + 0.01 * SWUBotUnitValue($v);
    if ($pending && !$fromLeader) {
        if ($v['uid'] === _SWUBotSupportPlanUid($seat, $amount)) $score += 10.0;   // the leader gets hers from the Supported attack
    } elseif (!$att['isLeader'] && $v['isLeader']) {
        $score += 10.0;                                                      // the Supported unit buffs the leader: she attacks next
    }
    return $score;
}

// A search's pick ("CardID,CardID"; "" = none): the play value of what it takes, a little more per card.
// Curve-value route of a "Play_a_…" hand prompt (final review, 2026-10-06): "ignore 1 of its … aspect penalties" (a LAW
// base) is 'waived' — one battlefield pip; ignoring the whole penalty is 'nopenalty'; "…for free" is 'free'; a discount
// ("costs 1 less") still pays its penalty — 'paid'.
function _SWUBotPlayPromptRoute(string $tip): string {
    if (preg_match('/ignor\w*_1_of_its/i', $tip)) return 'waived';                       // a LAW base: one battlefield pip
    if (stripos($tip, 'ignor') !== false && stripos($tip, 'aspect') !== false) return 'nopenalty';   // the whole penalty
    if (stripos($tip, 'for_free') !== false || stripos($tip, 'for free') !== false) return 'free';
    return 'paid';
}

// Curve-value route of a TOPDECKSEARCH (final review, 2026-10-06): FREE only when the picks are PLAYED within a combined-cost
// budget — DoTopDeckPlay's "cost:N" constraint with the verb "Play" (Ackbar, U-Wing). A discounted "Play" search (Kelleran
// Beq, "count:1", 3 less) and a "Take" search are 'paid'. Param segments: all|match|constraint|costs|label|verb|scope.
function _SWUBotSearchRoute(string $param): string {
    $p = explode('|', $param);
    return (stripos(strval($p[5] ?? ''), 'play') !== false && str_starts_with(strval($p[2] ?? ''), 'cost:')) ? 'free' : 'paid';
}

function _SWUBotSearchScore(int $seat, string $candidate, array $W, string $route = 'paid'): float {
    // Feature 'searchpick' (p36): a UNIQUE card whose name is already in play under me, or earlier in this pick, is defeated by
    // the uniqueness rule the moment it lands — worth -1, not its play value (17 of 125 traced Ackbar searches did this).
    $uniq = SWUBotFeatureOn('searchpick');
    $names = [];
    $name = fn(string $c) => strval(CardTitle($c)) . '|' . strval(CardSubtitle($c));
    if ($uniq) foreach (SWUBotUnits($seat) as $v) if (CardUnique($v['cardID'])) $names[$name($v['cardID'])] = true;
    $s = 0.0;
    foreach (array_filter(explode(',', $candidate)) as $cid) {
        $cid = trim($cid);
        if ($uniq && CardUnique($cid)) {
            if (isset($names[$name($cid)])) { $s -= 1.0; continue; }
            $names[$name($cid)] = true;
        }
        $s += _SWUBotPlayValue($seat, $cid, $W, 'hand', $route) + 0.01;
    }
    return $s;
}

// Playing a unique unit I already control (same title and subtitle) defeats one copy (the uniqueness rule).
function _SWUBotUniqueClash(int $seat, string $cid): bool {
    if (!CardUnique($cid)) return false;
    foreach (SWUBotUnits($seat) as $v) {
        if (CardTitle($v['cardID']) === CardTitle($cid) && strval(CardSubtitle($v['cardID'])) === strval(CardSubtitle($cid))) return true;
    }
    return false;
}

// Feature 'uniquereplay' (p31): a second copy of a CHEAP unique unit with a When Played, over a SPENT copy (exhausted or damaged)
// — the uniqueness rule defeats the old copy and the new one's When Played resolves again, a ready body for a used one. Ninin vs
// Ackbar Data Vault R3 (a second Nuvo Vindi, another Weakness token); owner 2026-10-04: "this is usually true for cheap units with
// When Played abilities." Cheap = printed cost 3 or less.
const SWU_BOT_UNIQUE_REPLAY_MAX_COST = 3;
function _SWUBotUniqueReplayWorthIt(int $seat, string $cid): bool {
    if (intval(CardCost($cid)) > SWU_BOT_UNIQUE_REPLAY_MAX_COST || !preg_match('/When Played/i', strval(CardText($cid)))) return false;
    foreach (SWUBotUnits($seat) as $v) {
        if (CardTitle($v['cardID']) === CardTitle($cid) && strval(CardSubtitle($v['cardID'])) === strval(CardSubtitle($cid)))
            return !$v['ready'] || $v['remaining'] < $v['hp'];
    }
    return false;
}

// The copy of unique $cid I already control is at full HP (nothing to refresh). Feature 'unique'.
// 'uniquerefresh' (p41): a copy carrying a downgrade (a Weakness token, a Bounty) is not healthy either — its current HP already
// includes the -1, so remaining >= hp read it as untouched (Ninin vs Wicket Green R7).
function _SWUBotUniqueCopyHealthy(int $seat, string $cid): bool {
    foreach (SWUBotUnits($seat) as $v) {
        if (CardTitle($v['cardID']) === CardTitle($cid) && strval(CardSubtitle($v['cardID'])) === strval(CardSubtitle($cid)))
            return $v['remaining'] >= $v['hp'] && !(SWUBotFeatureOn('uniquerefresh') && $v['downgrades'] > 0);
    }
    return false;
}

// Feature 'uniquerefresh' (p41): how worn my copy of unique $cid is — (damage + Weakness tokens) / printed HP, capped at 1. A fresh
// copy arrives without either.
function _SWUBotUniqueWear(int $seat, string $cid): float {
    foreach (SWUBotUnits($seat) as $v) {
        if (CardTitle($v['cardID']) !== CardTitle($cid) || strval(CardSubtitle($v['cardID'])) !== strval(CardSubtitle($cid))) continue;
        $weak = 0;
        foreach (GetUpgradesOnUnit($v['obj']) as $s) if (strval($s->CardID ?? '') === 'HMW_T02') $weak++;
        return min(1.0, (intval($v['obj']->Damage ?? 0) + $weak) / max(1, intval(CardHp($v['cardID']))));
    }
    return 0.0;
}

// What an effect can change, as numbers (Phase 1b part 3). A side's value: each unit's SWUBotUnitValue scaled by the
// share of its PRINTED HP it has left (so a -2/-2 that leaves a 4/5 at 3 HP counts — the current HP drops with it),
// 0.8 when exhausted, plus a tenth of its power (a -N/-0 counts a little).
// An UPGRADE / TOKEN candidate ("myGroundArena-0.u0") → what that attachment is worth, or null when the mzID is not
// a subcard at all (so callers can fall through to the unit paths unchanged).
//
// ⚠ SWUBotViewForMz CANNOT SEE THESE. It resolves with GetZoneObject, which returns null for a ".uN" mzID by design
// (Core/CoreZoneModifiers.php spells out why: the generic resolver is MZResolveObject, and an un-taught caller gets a
// clean miss rather than auto-vivifying a bogus key). Without this the whole hostile/sacrifice branch scored null for
// every upgrade candidate and fell through to the enumeration-order tiebreak — feature 'upgradepicks'.
//
// The value is the HOST'S OWN ACCOUNTING, not a new scale: _SWUBotUnitValueV1 already prices a unit's attachments as
// 1.0 per upgrade plus another 0.5 for a Shield, so a Shield token is 1.5 and any other token 1.0 — the same numbers
// that decide whether the host is worth killing. A real upgrade CARD is floored at its printed cost instead, because
// a 3-cost upgrade is worth more than a token and the host's flat +1 undersells it.
// SOR_T02 / SOR_T01 are the CANONICAL Shield / Experience ids: DoGiveShieldToken and DoGiveExperienceToken always
// create those two, and every game-logic shield count keys on SOR_T02, so the other sets' printings never reach play.
function _SWUBotUpgradeValue(string $mz): ?float {
    if (!function_exists('MZIsSubcardID') || !MZIsSubcardID($mz)) return null;
    $o = MZResolveObject($mz);
    if (!is_object($o)) return null;                       // gone, or a host that has left play
    $cid = strval($o->CardID ?? '');
    $uv = max(1.0, floatval(intval(CardCost($cid)))) + ($cid === 'SOR_T02' ? 0.5 : 0.0);
    // A downgrade is worth NEGATIVE to its host's side: defeating the Weakness on my unit is the good pick, on theirs
    // the bad one — every caller's sign flips with it (feature 'weakness').
    return (SWUBotFeatureOn('weakness') && SWUBotIsDowngrade($cid)) ? -$uv : $uv;
}

function _SWUBotSideValue(int $p): float {
    $v = 0.0;
    foreach (SWUBotUnits($p) as $u) {
        $hp = max(1, intval(CardHp($u['cardID'])));
        $v += SWUBotUnitValue($u) * min(1.0, max(0, $u['remaining']) / $hp) * ($u['ready'] ? 1.0 : 0.8) + 0.1 * max(0, $u['power']);
    }
    return $v;
}

// 'owed' = the opponent must answer next (an indirect-damage assignment, a discard): the effect is still landing.
// 3-4 seats: 'theirs' and 'theirBase' are SUMMED over every live enemy, so a change to ANY of them registers (the dud,
// gift, mode and ability lookaheads all read deltas of this). 2 seats: the one opponent, unchanged.
function _SWUBotBoardRead(int $seat): array {
    $opps = SWUBotOpponents($seat);
    $theirs = 0.0; $theirBase = 0;
    foreach ($opps as $o) { $theirs += _SWUBotSideValue($o); $theirBase += SWUBaseRemainingHp($o); }
    // Team Suns: 'mine' is OUR side — a teammate's board lost is a loss (a sweeper that clears it is not free).
    $mine = 0.0;
    foreach (SWUBotFriendlySeats($seat) as $f) $mine += _SWUBotSideValue($f);
    return ['theirs' => $theirs, 'mine' => $mine, 'theirBase' => $theirBase, 'myBase' => SWUBaseRemainingHp($seat),
            'owed' => (function_exists('SWUBotPendingDecisionSeat') && in_array(SWUBotPendingDecisionSeat(), $opps, true)) ? 1 : 0];
}

// Enemy value removed + base damage − my value lost; an effect the opponent still has to resolve counts 1.
function _SWUBotBoardDelta(array $before, array $after, array $W): float {
    return ($before['theirs'] - $after['theirs']) + $W['base'] * ($before['theirBase'] - $after['theirBase'])
         - ($before['mine'] - $after['mine']) + floatval($after['owed'] ?? 0);
}

// Events whose whole value is what they do to the board (tags v2) — and events that attack ("Attack with a unit…",
// SEC_179 Aggressive Negotiations: untagged, and cast with no ready unit it does nothing; owner report 2026-09-14).
function _SWUBotIsEffectEvent(string $cid): bool {
    if (!str_contains(strval(CardType($cid)), 'Event')) return false;
    $tags = SWUBotCardTags($cid);
    if (!empty(array_intersect($tags, ['removal', 'wipe', 'damage-enemy-unit', 'debuff-all-enemy-units', 'exhaust', 'bounce', 'damage-enemy-base']))) return true;
    // An attack or Weakness event whose whole value is that effect. One that also draws (SOR_150 Heroic Sacrifice,
    // "Draw a card, then attack with a unit") is worth its draw even with no attack, so it stays out.
    return !in_array('draw', $tags, true)
        && preg_match('/\bAttack with an? (\w+ )?unit\b|\bWeakness tokens?\b/i', strval(CardText($cid))) === 1;
}

// The dud gate (feature 'dudgate'): play the event in the lookahead (its targets chosen for the best board change).
// A dud — held — when it changes nothing on the enemy side; when it is removal taking less than half its printed cost
// in enemy value; or when it is a wipe costing me more than it takes. Under pressure (the opponent's clock on me is 2
// or less) only the first test applies.
function _SWUBotEventIsDud(int $seat, array $action, string $cid, array $W): bool {
    if (!function_exists('SWUBotLookaheadBest')) return false;
    $before = _SWUBotBoardRead($seat);
    // 'dudheal' (p41): the HP the event heals on my base counts, a base point each (Lost and Forgotten's "heal 3 damage from
    // your base"; Ninin vs Wicket Green R8). Only the dud gate reads it — the other lookahead callers keep their delta.
    $heal = SWUBotFeatureOn('dudheal');
    $line = SWUBotLookaheadBest($seat, $action, fn() => _SWUBotBoardRead($seat),
        fn(array $r) => _SWUBotBoardDelta($before, $r, $W) + ($heal ? $W['base'] * max(0, $r['myBase'] - $before['myBase']) : 0.0),
        SWU_BOT_LOOKAHEAD_DEPTH, 12);
    if ($line === null) return false;
    $enemyChanged = ($before['theirs'] - $line['theirs']) > 1e-6 || $line['theirBase'] < $before['theirBase'] || !empty($line['owed']);
    if (!$enemyChanged) return true;
    if (SWUBotClock(SWUBotMostDangerousOpponent($seat), $seat) <= 2) return false;
    $tags = SWUBotCardTags($cid);
    $d = floatval($line['_score']);
    if (in_array('wipe', $tags, true)) return $d < 0.0;
    if (in_array('removal', $tags, true)) return $d < 0.5 * intval(CardCost($cid));
    return false;
}

// Feature 'nogift': what the opponent's side is worth to THEM, on the axes a friendly-minded effect improves —
// remaining HP, power, Shields, upgrades, readiness, unit count, base HP. _SWUBotSideValue misses Shields and
// upgrades, so a Shield handed to an undamaged enemy unit would read as nothing.
function _SWUBotGiftRead(int $seat): float {
    $v = 0.0;
    foreach (SWUBotOpponents($seat) as $opp) $v += floatval(SWUBaseRemainingHp($opp));   // every live enemy (3-4 seats)
    foreach (SWUBotEnemyUnits($seat) as $u) {
        // A downgrade (a Weakness, a Bounty) is not something the opponent gained (feature 'weakness').
        $ups = $u['upgrades'] - (SWUBotFeatureOn('weakness') ? intval($u['downgrades'] ?? 0) : 0);
        $v += 2.0 + max(0, $u['remaining']) + max(0, $u['power']) + 2.0 * $u['shields'] + $ups + ($u['ready'] ? 1.0 : 0.0);
    }
    return $v;
}

// Feature 'copypick' (p62, Discord report 2026-10-22): TS26_34 Fives copies another unit's When Played. Every candidate scored the flat
// first-listed value, so Fives copied TS26_15 C-3P0's "An opponent takes control of this unit" and handed ITSELF (a 6/6 Sentinel) to an
// opponent, with TS26_62 R2-D2's base ping on the board. The copy is resolved in the lookahead (its follow-up picks made for the best line)
// and scored by the board change, plus the cards it draws me less the cards it draws an opponent. PASS is 0: a copy that only hurts declines.
function _SWUBotCopyPickValue(int $seat, array $action, array $W): ?float {
    if (!function_exists('SWUBotLookaheadBest')) return null;
    $hands = function () use ($seat): array {
        $n = fn(int $p) => count(array_filter(GetHand($p), fn($o) => $o !== null && empty($o->removed)));
        return [$n($seat), array_sum(array_map($n, SWUBotOpponents($seat)))];
    };
    $before = _SWUBotBoardRead($seat);
    [$mine0, $theirs0] = $hands();
    $line = SWUBotLookaheadBest($seat, $action, function () use ($seat, $hands) {
        $r = _SWUBotBoardRead($seat);
        [$r['_myHand'], $r['_theirHand']] = $hands();
        return $r;
    }, fn(array $r) => _SWUBotBoardDelta($before, $r, $W) + floatval($W['draw']) * (($r['_myHand'] - $mine0) - ($r['_theirHand'] - $theirs0)),
       SWU_BOT_LOOKAHEAD_DEPTH, 12);
    if ($line === null) return null;
    _SWUBotFired('copypick', $seat);
    return floatval($line['_score']);
}

// Play the card in the lookahead (its choices made for the best board change for me) and hold it when even that
// line leaves the opponent better off. Only cards whose text can help a unit are tried (the lookahead is not free).
function _SWUBotPlayIsGift(int $seat, array $action, string $cid, array $W): bool {
    if (!function_exists('SWUBotLookaheadBest')) return false;
    // Every UPGRADE is tried: its benefit is often only its PRINTED stats, which no text matches — LAW_129 Mastery
    // ("costs 1 resource less to play on a <uq> unit", +3/+3) went on the owner's Huyang when the bot had no unit
    // left (game 1438045). A debuff upgrade still passes: on an enemy host it lowers the gift read.
    if (!str_contains(strval(CardType($cid)), 'Upgrade')
        && !preg_match('/\b(heal|give|gives|ready|attach|gets \+)/i', strval(CardText($cid)))) return false;
    $before = _SWUBotBoardRead($seat);
    $gift0 = _SWUBotGiftRead($seat);
    $line = SWUBotLookaheadBest($seat, $action, function () use ($seat) {
        $r = _SWUBotBoardRead($seat);
        $r['_gift'] = _SWUBotGiftRead($seat);
        return $r;
    }, fn(array $r) => _SWUBotBoardDelta($before, $r, $W), SWU_BOT_LOOKAHEAD_DEPTH, 12);
    return $line !== null && floatval($line['_gift'] ?? $gift0) - $gift0 > 1e-6;
}

// Feature 'noeffect': play the event in the lookahead (its choices made for the best board change) and read the
// ENGINE's verdict — "P1's X had no effect" is logged only when the whole gamestate is unchanged by the ability
// (SWULogNoEffectCheck, SWUSim/Custom/GameLogEvents.php). The dud gate above only sees the enemy side, so an event
// aimed at my own board (ASH_090 Reforge: "Defeat an upgrade on a friendly unit") slipped past it into nothing.
function _SWUBotEventHadNoEffect(int $seat, array $action, string $cid, array $W): bool {
    if (!function_exists('SWUBotLookaheadBest')) return false;
    $logLen = strlen(_SWUBotLogValue());
    $ref = '[[' . $cid . '|';
    $before = _SWUBotBoardRead($seat);
    $line = SWUBotLookaheadBest($seat, $action, function () use ($seat, $logLen, $ref) {
        $r = _SWUBotBoardRead($seat);
        $r['_noEffect'] = false;
        foreach (explode('<NL>', substr(_SWUBotLogValue(), $logLen)) as $e) {
            if (str_contains($e, $ref) && str_contains($e, 'had no effect')) { $r['_noEffect'] = true; break; }
        }
        return $r;
    }, fn(array $r) => _SWUBotBoardDelta($before, $r, $W), SWU_BOT_LOOKAHEAD_DEPTH, 12);
    return $line !== null && !empty($line['_noEffect']);
}

// The game log's raw value ("TYPE|VISIBILITY|text" joined by "<NL>"). It starts as the placeholder '0', which the
// first entry REPLACES, so '0' reads as empty.
function _SWUBotLogValue(): string {
    global $gGameLog;
    $v = is_object($gGameLog) ? strval($gGameLog->Value ?? '') : strval($gGameLog ?? '');
    return $v === '0' ? '' : $v;
}

// A card's modal option ("Choose one", an arena): play the answer in the lookahead and score the board change.
// Feature 'modes'. null when it cannot be judged.
function _SWUBotOptionDelta(array $ctx, array $action, array $W): ?float {
    if (!function_exists('SWUBotLookaheadBest')) return null;
    $seat = intval($ctx['seat']);
    $before = _SWUBotBoardRead($seat);
    $line = SWUBotLookaheadBest($seat, $action, fn() => _SWUBotBoardRead($seat),
        fn(array $r) => _SWUBotBoardDelta($before, $r, $W), SWU_BOT_LOOKAHEAD_DEPTH, 12);
    return $line === null ? null : floatval($line['_score']);
}

// The Force (feature 'force'). A card NEEDS it when its effect is gated on spending it: "(You may) use the Force
// (lose your Force token). If you do, …". Not "the Force is with you" (that CREATES the token), not a "Choose one"
// with a Force-free mode (Shatterpoint), not "If you do either" / "If you do not" (they do something anyway).
function _SWUBotNeedsTheForce(string $cid): bool {
    $t = strval(CardText($cid));
    return (bool)preg_match('/use the Force \(lose your Force token\)\. If you do(?! either)/i', $t)
        && stripos($t, 'Choose one') === false && stripos($t, 'If you do not') === false;
}

// Another card (in hand or a non-leader unit in play) that needs the Force.
function _SWUBotHasOtherForceUse(int $seat): bool {
    foreach (GetHand($seat) as $o) { if ($o !== null && empty($o->removed) && _SWUBotNeedsTheForce(strval($o->CardID ?? ''))) return true; }
    foreach (SWUBotUnits($seat) as $v) { if (!$v['isLeader'] && _SWUBotNeedsTheForce($v['cardID'])) return true; }
    return false;
}

// The printed text behind a leader or unit Action (the leader's front side while undeployed).
// The leader whose Action this is: 'myLeader-1!CustomInput!LeaderAbility' → GetLeader($seat)[1]. Null for any other
// action. A Twin Suns seat has two leaders, and reading slot 0 priced one leader's Action with the other's text (#1127).
function _SWUBotActionLeader(int $seat, array $action): ?object {
    if (SWUBotActionKind($action) !== 'leader-ability') return null;
    $i = preg_match('/^myLeader-(\d+)$/', SWUBotActionMz($action), $m) ? intval($m[1]) : 0;
    $l = GetLeader($seat)[$i] ?? null;
    return is_object($l) && empty($l->removed) ? $l : null;
}

function _SWUBotActionSourceText(int $seat, array $action): string {
    $k = SWUBotActionKind($action);
    // A named Action ability is priced by the card that GIVES it (Improvised Identity on Chewbacca is Improvised
    // Identity's Action, not Chewbacca's); a deployed leader's own is on its deployed side.
    if ($k === 'unit-action' && ($aid = SWUBotActionAbilityId($action)) !== '' && function_exists('SWUActionIdParts')) {
        $p = SWUActionIdParts($aid);
        return strval(($p['deploySide'] ? CardDeployText($p['cardID']) : CardText($p['cardID'])) ?? '');
    }
    if ($k === 'leader-ability') { $l = _SWUBotActionLeader($seat, $action); return $l !== null ? strval(CardText(strval($l->CardID ?? ''))) : ''; }
    if ($k === 'unit-action') { $v = SWUBotViewForMz($seat, SWUBotActionMz($action)); return $v !== null ? strval(CardText($v['cardID'])) : ''; }
    return '';
}

// My finisher this round (feature 'setup'): the largest N among ready "Action [Exhaust]: Defeat a non-leader unit
// with N or less remaining HP" sources — the ready undeployed leader's front side (Aurra Sing) or a ready unit.
function _SWUBotFinisherHP(int $seat): int {
    $re = '/Action \[Exhaust\]: Defeat a non-leader unit with (\d+) or less remaining HP/i';
    $n = 0;
    foreach (GetLeader($seat) as $l) {
        if ($l === null || !empty($l->removed)) continue;
        $cid = strval($l->CardID ?? '');
        if (_SWULeaderReadyUndeployed($seat, $cid) && preg_match($re, strval(CardText($cid)), $m)) $n = max($n, intval($m[1]));
    }
    foreach (SWUBotUnits($seat) as $v) {
        if ($v['ready'] && preg_match($re, strval(CardText($v['cardID'])), $m)) $n = max($n, intval($m[1]));
    }
    return $n;
}

// The finisher threshold against THIS target $v: _SWUBotFinisherHP, raised to 1 when my leader can finish a 1-HP unit this round.
//   'ndsetup' (p36)        — a ready UNDEPLOYED leader's Action: Doctor Hemlock ("Action [1 resource, Exhaust]: Give a Weakness token
//                            to a unit without a Weakness token on it" — a ready resource, a target with none) or Mother Talzin
//                            ("Action [Exhaust, use the Force (lose your Force token)]: Give a unit -1/-1" — needs the Force). Owner
//                            2026-10-04: No Disintegrations sets these up.
//   'onattackfinish' (p36) — a READY deployed leader whose On Attack gives a Weakness token / -1/-1 to a unit (Hemlock, Talzin):
//                            Reprint_Cad split Ninth Sister 1/1/1, then Hemlock's attack token finished the Interceptor.
function _SWUBotFinisherHPFor(int $seat, array $v): int {
    return intval(SWUBotLeverChain('finisherhp', _SWUBotFinisherHPForCore($seat, $v), $seat, $v));   // lever registry
}
function _SWUBotFinisherHPForCore(int $seat, array $v): int {
    $n = _SWUBotFinisherHP($seat);
    // FEATURE 'ambushsetup' (p46, 2026-10-13): a just-played unit of mine whose Ambush is still on the effect stack attacks next — damage that
    // leaves $v within its power (same arena) sets that kill up. Snub Fighter Squadron's When Played 1, then its 4-power Ambush: Ninin 4/4.
    if (SWUBotFeatureOn('ambushsetup') && empty($v['isLeader'])) {
        foreach (GetEffectStack() as $e) {
            $e = (object)$e;
            if (!empty($e->removed) || strval($e->TriggerType ?? '') !== 'Ambush' || intval($e->Controller ?? 0) !== $seat) continue;
            $a = SWUBotViewForMz($seat, explode('|', strval($e->Params ?? ''))[0]);
            if ($a !== null && $a['arena'] === $v['arena'] && intval($a['attackPower']) > $n) { $n = intval($a['attackPower']); _SWUBotFired('ambushsetup', $seat); }
        }
    }
    $nd = SWUBotFeatureOn('ndsetup'); $oa = SWUBotFeatureOn('onattackfinish');
    if (!$nd && !$oa) return $n;
    foreach (GetLeader($seat) as $l) {
        if (!$nd || $l === null || !empty($l->removed)) continue;
        $cid = strval($l->CardID ?? '');
        if (!_SWULeaderReadyUndeployed($seat, $cid)) continue;
        $t = strval(CardText($cid));
        if (preg_match('/Action \[1 resource, Exhaust\]: Give a Weakness token to a unit without a Weakness token on it/i', $t)
            && SWUTotalPaymentCapacity($seat) >= 1 && intval($v['downgrades'] ?? 0) === 0) return max($n, 1);
        if (preg_match('/Action \[Exhaust, use the Force[^\]]*\]: Give a unit -1\/-1/i', $t)
            && function_exists('PlayerHasTheForce') && PlayerHasTheForce($seat)) return max($n, 1);
    }
    if ($oa) {
        foreach (SWUBotUnits($seat) as $u) {
            if (!$u['isLeader'] || !$u['ready']) continue;
            if (preg_match('/On Attack: You may give (a Weakness token to a unit|a unit -1\/-1)/i', strval(CardDeployText($u['cardID'])))) return max($n, 1);
        }
    }
    return $n;
}

// A compact view of the board for judging what an ability did (see _SWUBotAbilityValue).
function _SWUBotBoardSignature(int $seat): array {
    $opps = SWUBotOpponents($seat);   // 2 seats: [the opponent] — every array below is then exactly [me, opp] as before
    $live = fn($z) => count(array_filter($z, fn($o) => $o !== null && empty($o->removed)));
    $units = function ($p) { $o = []; foreach (SWUBotUnits($p) as $v) $o[$v['uid']] = [$v['cardID'], $v['power'], $v['remaining'], $v['ready'], $v['shields'], $v['upgrades']]; ksort($o); return $o; };
    // ⚠ CREDITS MUST BE IN THE SIGNATURE (feature 'creditvalue'). Without them an Action whose ONLY effect is
    // "create a Credit token" leaves the signature unchanged, and _SWUBotAbilityValue reads that as "this action
    // changed nothing" and returns -0.5 — a ramp effect scored as a dud. 'resources' counts the resource ZONE,
    // which excludes Credit tokens (CR 3.13, see SWUTotalPaymentCapacity).
    $credits = fn($p) => function_exists('SWUUsableCreditTokenMzIDs') ? count(SWUUsableCreditTokenMzIDs($p)) : 0;
    $theirs = [];
    foreach ($opps as $o) $theirs += $units($o);   // keyed by UniqueID, which is game-wide
    ksort($theirs);
    // Team Suns: a teammate's units and seat count as MINE, so an ability that only hurts (or helps) them is a change.
    $mates = array_slice(SWUBotFriendlySeats($seat), 1);
    $mine = $units($seat);
    foreach ($mates as $f) $mine += $units($f);
    ksort($mine);
    $per = function (callable $f) use ($seat, $opps, $mates) { $out = [$f($seat)]; foreach ($opps as $o) $out[] = $f($o); foreach ($mates as $m) $out[] = $f($m); return $out; };
    return ['mine' => $mine, 'theirs' => $theirs, 'bases' => $per(fn($p) => SWUBaseRemainingHp($p)),
            'hands' => $per(fn($p) => $live(GetHand($p))), 'resources' => $per(fn($p) => $live(GetResources($p))),
            'credits' => $per($credits),
            // FEATURE 'actionbeforeclaim' (p51, 2026-10-15): the Force token too — Avar Kriss's "The Force is with you" changed nothing the signature
            // saw, scored -0.5, and the seat claimed the initiative instead (Avar used her Action in 11% of pre-deploy rounds).
            'force' => SWUBotFeatureOn('actionbeforeclaim') ? $per(fn($p) => function_exists('PlayerHasTheForce') && PlayerHasTheForce($p) ? 1 : 0) : [],
            'decks' => $per(fn($p) => $live(GetDeck($p))), 'discards' => $per(fn($p) => $live(GetDiscard($p)))];
}

// What N new Credits are worth to $seat RIGHT NOW: the best card in hand they bring from unaffordable to
// affordable, priced with the ordinary play value and scaled by W['creditRamp']; otherwise a flat ramp value.
//
// This is the whole point of the feature — a Credit is not worth a fixed amount, it is worth the thing it buys.
// On the traced Krennic board (7 capacity, LAW_044 at cost 10) one Credit buys NOTHING and the bot is right to
// refuse; at 9 capacity the same Credit is the difference between casting a board wipe and not.
// ⚠ Uses SWUComputePlayCost, so it already accounts for aspect penalties — which is why LAW_044 reads as 10
// here and not its printed 8. It does NOT know about a base's once-per-game aspect waiver (Daimyo's Palace),
// so a line that needs the waiver is still invisible; that is the separate "save the unlock" gap.
// The most Credits a plan may assume. Measured, not chosen: across the owner's 15 games the bank
// NEVER exceeded 2, and the SRI line needs exactly 2 (6 resources + 2 + the waiver = 8).
const SWU_BOT_CREDIT_MAX_BANK = 2;

// ── BANKED CREDITS: the engine CLOSES AT DEPLOY ──────────────────────────────────────────────────────────
// Owner 2026-09-29 (#1099) + their own 15 games of the deck. Krennic's Credit engine is on the LEADER'S
// FRONT SIDE ONLY — "Action [Exhaust, defeat a friendly unit]: Create a Credit token". The DEPLOYED side is
// "When Deployed: another friendly unit deals damage equal to its power", with no Credit ability at all.
// DEPLOYING ENDS BANKING, PERMANENTLY.
//
// ⚠ MEASURED IN THE OWNER'S OWN PLAY (SWUSim/BotData, 15 human-piloted Krennic games):
//   · 29 Credits created BEFORE deploy, 1 after — and that one was a leader DEFEATED AND RETURNED to the
//     leader zone (game 1401546: deployed round 7, back to undeployed round 8, Credit round 10), i.e. the
//     front side was available again. Effectively 29/29.
//   · Peak bank NEVER exceeded 2 — matching the line exactly: 6 resources + 2 Credits + the aspect waiver
//     casts LAW_044 (8 printed, +2 Aggression waived).
//   · Deploy landed round 4-6.
//
// ⚠ THE FIRST VERSION OF THIS FUNCTION GOT THE ECONOMICS WRONG and measured a null (-0.8pp, 91% of games
// IDENTICAL). It used a flat 3-turn lookahead with no deadline, no cap, and the same price either side of
// deploy. All three are wrong: the plan has a HARD DEADLINE (deploy), the bank is worth nothing beyond what
// the line needs, and credits are REPLACEABLE while the engine is open but finite once it closes.

// The credit plan: what the bank is protecting, how many Credits the line needs, and whether it is still
// reachable. Returns [planValue, creditsNeeded, reachable].
function _SWUBotCreditPlan(int $seat, array $W): array {
    static $depth = 0;
    if ($depth > 0) return [0.0, 0, false];
    if (!function_exists('SWUComputePlayCost') || !function_exists('SWUBotLeaderDeployThreshold')) return [0.0, 0, false];
    $res      = SWUResourceCount($seat);
    $banked   = function_exists('SWUUsableCreditTokenMzIDs') ? count(SWUUsableCreditTokenMzIDs($seat)) : 0;
    // ⚠ THE DEPLOY DEADLINE RIDES SWUBotLeaderDeployThreshold, which returns 0 once the leader is DEPLOYED
    // (or its Epic is spent) — see _SWUBotLeaderThreshold, BotResourcing.php. So post-deploy $deployAt is 0,
    // which collapses $planRes to today's resources and $makeable to zero all by itself: the engine being
    // shut is expressed by the threshold, not by a separate flag.
    // An explicit `$engineOpen` check was written here first and measured NON-LOAD-BEARING in both places
    // for exactly that reason; it was removed rather than left as decoration. The test pins the property
    // this now leans on (section G asserts the threshold is 0 once deployed).
    $deployAt = SWUBotLeaderDeployThreshold($seat);
    // Resources on the LAST turn before the engine closes. The owner casts on the 6R turn and deploys at 7.
    $planRes  = max($res, $deployAt - 1);
    // Credits still creatable: one a turn at most (the Action exhausts), and none once the threshold is 0.
    $makeable = max(0, $deployAt - $res);
    $base     = GetBase($seat)[0] ?? null;
    $waiver   = $base !== null && empty($base->EpicActionUsed)
                && preg_match('/ignoring 1 of its/i', strval(CardText(strval($base->CardID ?? ''))));
    $bestVal = 0.0; $bestNeed = 0;
    $depth++;
    try {
        foreach (GetHand($seat) as $o) {
            if ($o === null || !empty($o->removed)) continue;
            $cid     = strval($o->CardID ?? '');
            $actual  = intval(SWUComputePlayCost($seat, $o));
            $penalty = max(0, $actual - intval(CardCost($cid)));
            // The waiver removes ONE battlefield pip's penalty — never Heroism/Villainy (owner, 2026-10-06; it was min(2, penalty)).
            $waived  = $actual - ($waiver ? _SWUBotWaiverDiscount($seat, $cid) : 0);
            // Already affordable with what is in hand RIGHT NOW? Then it is not something being banked FOR —
            // without this a 4-drop became its own "plan" and protected the very Credit about to buy it.
            if ($waived <= $res + $banked) continue;
            $need    = $waived - $planRes;
            if ($need <= 0) continue;                       // resources alone get there: the bank is not needed
            // ⚠ CAP the plan at a believable bank. The owner's 15 games never held more than 2 Credits, and
            // the line needs exactly 2 — each one costs a turn AND a body to the sacrifice. Without this,
            // "6 resources + 4 Credits" reads as reachable and every expensive card becomes the plan.
            if ($need > SWU_BOT_CREDIT_MAX_BANK) continue;
            if ($need > $banked + $makeable) continue;      // unreachable even with everything: not the plan
            $v = _SWUBotPlayValue($seat, $cid, $W);
            if ($v > $bestVal) { $bestVal = $v; $bestNeed = $need; }
        }
    } finally { $depth--; }
    if ($bestVal <= 0.0) return [0.0, 0, false];
    return [($W['creditRamp'] ?? 0.0) * $bestVal, $bestNeed, true];
}

// What playing $cid costs in BANKED CREDITS. Credits cover only the shortfall the ready resources cannot
// (mirroring _SWUSpendAltPaymentShortfall), and only the Credits the LINE actually needs are charged for —
// a surplus beyond the plan is spent first and is free.
function _SWUBotCreditSpendCost(int $seat, string $cid, array $W): float {
    if (!function_exists('SWUUsableCreditTokenMzIDs')) return 0.0;
    $banked = count(SWUUsableCreditTokenMzIDs($seat));
    if ($banked <= 0) return 0.0;
    $obj = null;
    foreach (GetHand($seat) as $h) if (strval($h->CardID ?? '') === $cid) { $obj = $h; break; }
    if ($obj === null) return 0.0;
    $cost  = intval(SWUComputePlayCost($seat, $obj));
    $spend = max(0, min($banked, $cost - SWUResourceCount($seat, true)));
    if ($spend <= 0) return 0.0;
    [$plan, $need, $reachable] = _SWUBotCreditPlan($seat, $W);
    if (!$reachable || $need <= 0) return 0.0;
    // Spend the SURPLUS first: Credits beyond what the line needs are free (the owner never banks past 2).
    $surplus    = max(0, $banked - $need);
    $chargeable = max(0, $spend - $surplus);
    if ($chargeable <= 0) return 0.0;
    return $plan * ($chargeable / $need);
}

function _SWUBotCreditUnlockValue(int $seat, int $credits, array $W): float {
    if ($credits <= 0) return 0.0;
    if (!function_exists('SWUTotalPaymentCapacity') || !function_exists('SWUComputePlayCost')) return 0.0;
    $cap  = SWUTotalPaymentCapacity($seat);
    $best = 0.0;
    foreach (GetHand($seat) as $o) {
        if ($o === null || !empty($o->removed)) continue;
        $cost = intval(SWUComputePlayCost($seat, $o));
        if ($cost <= $cap || $cost > $cap + $credits) continue;   // already affordable, or still out of reach
        $best = max($best, _SWUBotPlayValue($seat, strval($o->CardID ?? ''), $W));
    }
    // ⚠ ZERO WHEN NOTHING IS UNLOCKED, deliberately — no flat "ramp is nice" term. A first version gave one
    // (0.5 per Credit) and it made the bot pay a unit and an action for a Credit it could not spend: measured over
    // 24 games vs Ahsoka, base damage dealt fell 7.9 → 5.8 while the win rate stayed 0. A Credit is worth the card
    // it buys or it is worth nothing.
    return $best > 0.0 ? ($W['creditRamp'] ?? 0.0) * $best : 0.0;
}

// Does the card those Credits unlock defeat MY OWN units too? Then the body I pay for the Credit was going to
// die anyway, so it is not a real cost.
//
// This is the insight the traced Krennic board turns on. LAW_044 Single Reactor Ignition is "Defeat ALL units":
// sacrificing a 3/7 to cast it costs nothing, because the 3/7 is in the blast. Without this the scorer priced the
// body at its full sacrifice value (4.0, less the 1.0 allowance) and refused — the unlock was worth 1.53 against
// a 3.0 penalty, so the Action still scored -1.07 and the stack still would not ramp.
// Uses the tags-v3 friendly-wipe halves, which is exactly what they were split out for.
function _SWUBotUnlockWipesMyBoard(int $seat, int $credits): bool {
    if ($credits <= 0 || !function_exists('SWUTotalPaymentCapacity') || !function_exists('SWUComputePlayCost')) return false;
    $cap = SWUTotalPaymentCapacity($seat);
    foreach (GetHand($seat) as $o) {
        if ($o === null || !empty($o->removed)) continue;
        $cost = intval(SWUComputePlayCost($seat, $o));
        if ($cost <= $cap || $cost > $cap + $credits) continue;
        if (array_intersect(SWUBotCardTags(strval($o->CardID ?? '')), ['damage-wipe-friendly', 'defeat-wipe-friendly'])) return true;
    }
    return false;
}

// How many Credits an Action's own text creates, or 0. Read from the SOURCE text so it is the acting ability
// that is measured, not the card's other faces.
function _SWUBotCreditsCreated(string $text): int {
    if (!preg_match('/create (a|an|\d+|two|three) credit tokens?/i', $text, $m)) return 0;
    $n = strtolower($m[1]);
    return match ($n) { 'a', 'an' => 1, 'two' => 2, 'three' => 3, default => max(1, intval($n)) };
}

// ── Part 29: a card discarded from MY hand is a real cost (BotFeatures.php, group p29) ─────────────────────────────────────
// Does $cid need more Heroism icons than this seat provides — off-aspect BECAUSE of Heroism (a Villainy deck's splash)?
function _SWUBotOffAspectHeroism(int $seat, string $cid): bool {
    $need = count(array_filter(array_map('trim', explode(',', strval(CardAspect($cid) ?? ''))), fn($a) => $a === 'Heroism'));
    if ($need === 0 || !function_exists('PlayerAspects')) return false;
    return $need > count(array_filter((array)PlayerAspects($seat), fn($a) => $a === 'Heroism'));
}

// Feature 'heropitch': a card still to be played wants "a Heroism card in your discard pile" (LOF_070 Anakin Skywalker's
// second -3/-3) and the discard has none yet. Hand and deck both count — the deck's copy is the one the pitch is for.
function _SWUBotWantsHeroismInDiscard(int $seat): bool {
    foreach (GetDiscard($seat) as $o) {
        if ($o !== null && empty($o->removed) && str_contains(strval(CardAspect(strval($o->CardID ?? '')) ?? ''), 'Heroism')) return false;
    }
    foreach ([GetHand($seat), GetDeck($seat)] as $zone) {
        foreach ($zone as $o) {
            if ($o !== null && empty($o->removed) && preg_match('/Heroism card in your discard pile/i', strval(CardText(strval($o->CardID ?? ''))))) return true;
        }
    }
    return false;
}

// ── Feature 'pilotchoice' (p42) — the pilot leaders' deploy (JTL_006 Vader, JTL_009 Boba, JTL_012 Luke) ────────────────────────
// "Deploy_as_Unit_or_Pilot?" was a 0.2 guide (Pilot only with a READY Vehicle) and "Choose_a_Vehicle_to_deploy_onto" was never scored
// (the first listed Vehicle took the pilot: a token, a 1-HP ship). Pilot whenever a usable host exists — any host for a "When deployed as
// an upgrade" pilot (Boba's split, Vader's TIEs), a READY one otherwise (Vonreg's / Luke's value is the host's attack, and a leader unit
// deploys ready). A pilot that names a trait ("If it's a Fighter, it gains …", Luke) uses only a host with that trait. Else: Unit.
// NULL for any other prompt.
// The deploying leader is read off the continuation ("LEADER_DEPLOY_CHOICE|<cid>|<i>" / "LEADER_DEPLOY_PILOT|<cid>|<i>").
function _SWUBotPilotNeedsTrait(string $leaderCid): string {
    return preg_match("/If it's an? ([\w ]+?), it gains/i", strval(CardDeployText($leaderCid)), $m) ? $m[1] : '';
}
function _SWUBotPilotHostScore(int $seat, string $mz, string $trait): ?float {
    $v = SWUBotViewForMz($seat, $mz);
    if ($v === null) return null;
    if ($trait !== '' && !TraitContains($v['obj'], $trait)) return -1.0;
    // Ready first (the pilot's power swings this round), then the sturdiest (the pilot dies with its host), then power. A token host
    // is no worse in itself — a 1/1 TIE just loses on HP.
    return 1.0 + ($v['ready'] ? 2.0 : 0.0) + 0.3 * $v['remaining'] + 0.1 * $v['power'];
}
function _SWUBotPilotChoiceScore(array $ctx, int $seat, string $c, string $type, string $tip): ?float {
    $next = explode('|', strval(($ctx['following'] ?? [])[0] ?? ''));
    if (!in_array($next[0] ?? '', ['LEADER_DEPLOY_CHOICE', 'LEADER_DEPLOY_PILOT'], true)) return null;
    $trait = _SWUBotPilotNeedsTrait(strval($next[1] ?? ''));
    if ($type === 'OPTIONCHOOSE' && strval($ctx['param'] ?? '') === 'Unit&Pilot') {
        global $playerID;
        $saved = $playerID; $playerID = $seat;
        $hosts = function_exists('SWUGetLeaderPilotVehicles') ? (array)SWUGetLeaderPilotVehicles($seat) : [];
        $playerID = $saved;
        // A "When deployed as an upgrade" pilot (Boba's split, Vader's TIEs) pays off on any host; any other pilot's value is the host's
        // attack (Vonreg's, Luke's On Attack), and a deployed leader UNIT enters ready and swings now — so it wants a READY host.
        $anyHost = (bool)preg_match('/When deployed as an upgrade:/i', strval(CardDeployText(strval($next[1] ?? ''))));
        $usable = array_filter($hosts, fn($mz) => ($s = _SWUBotPilotHostScore($seat, strval($mz), $trait)) !== null && $s > 0.0
                                                  && ($anyHost || (SWUBotViewForMz($seat, strval($mz))['ready'] ?? false)));
        return $c === (empty($usable) ? 'Unit' : 'Pilot') ? 1.0 : 0.0;
    }
    if ($tip === 'Choose_a_Vehicle_to_deploy_onto') return _SWUBotPilotHostScore($seat, $c, $trait);
    return null;
}

// ── Feature 'pilothand' (p76, Petranaki P-31, game 5439) — a pilot played from hand or discard: Unit or Pilot ─────────────────────────
// "Play_as_Unit_or_Pilot?" was the 0.2 guide below (Pilot only with a READY Vehicle), so a Vehicle played earlier the same turn never got a
// pilot: R1 Open Circle Ace, then Dagger Squadron Pilot as a 2/1 ground unit that Mae killed. Owner rulings 2026-11-13/14:
//   1. Pilots are "mostly more worth it as pilots", big bodies included. An EXHAUSTED host only for Wedge (JTL_008) decks — "he doesn't
//      mind playing pilots on his exhausted ships" — or a cheap pilot (_SWUBotPilotExhaustedHostOk).
//   2. Han Solo (JTL_203) is a Unit when his Ambush is needed on the ground (tempo decks); Chewbacca (JTL_103) is a Unit against control
//      (removal-proof body); Poe (JTL_100, feature 'poeunit') is a Unit for the X-Wing.
// A punish check (pilot only where the opponent can't bounce / strip / kill the host this round) was measured on the post-ban panel and
// REMOVED 2026-11-14: as "could have it" it cost games (Han Solo Green 279 -> 263/800, p .011), as "likely to have it" it changed none.
// Every other prompt: NULL.
// Han, Chewbacca and Poe: the pilots that are sometimes worth more as units.
function _SWUBotPilotWantsUnit(int $seat, string $pilot): bool {
    if ($pilot === 'JTL_203') {
        if (!SWUBotSeatIsTempo($seat)) return false;
        // His Ambush (4 power) defeats a ground unit and he (5 HP) survives the counter-blow.
        foreach (SWUBotOpponents($seat) as $opp) foreach (SWUBotUnits($opp) as $v) {
            if ($v['arena'] !== 'Ground') continue;
            if (SWUBotDamageKills($v, intval(CardPower($pilot))) && $v['power'] < intval(CardHP($pilot))) return true;
        }
        return false;
    }
    if ($pilot === 'JTL_103') return _SWUBotOpponentReadsControl($seat);
    // Owner 2026-11-14 (feature 'poeunit'): "Poe JTL_100 is best played as a unit to get the X-Wing" — his unit side can still hop onto a
    // Vehicle (_SWUBotPoeHopScore).
    if ($pilot === 'JTL_100' && SWUBotFeatureOn('poeunit')) return true;
    return false;
}
// The meta's read of an opponent's leader + base is nearer soft control than midrange.
function _SWUBotOpponentReadsControl(int $seat): bool {
    foreach (SWUBotOpponents($seat) as $opp) {
        $rank = SWUBotLeaderBaseStyleRank(strval((GetLeader($opp)[0] ?? null)->CardID ?? ''), strval((GetBase($opp)[0] ?? null)->CardID ?? ''));
        if ($rank !== null && $rank >= 2.5) return true;
    }
    return false;
}
// Poe's "You may attach this unit as an upgrade to a friendly Vehicle" (feature 'poeunit'). "vs control the player doesn't hop, to get two
// threats out instead of one. The piloted X-Wing is easily removed by blue players" — declined there (every host below PASS); otherwise the
// host a deployed pilot leader would pick.
function _SWUBotPoeHopScore(int $seat, string $c): ?float {
    if (_SWUBotOpponentReadsControl($seat)) return -1.0;
    return _SWUBotPilotHostScore($seat, $c, '');
}
// Every deck but Wedge pilots an EXHAUSTED host only with a cheap pilot — one whose unit side is no bigger than its upgrade (Dagger,
// Nien Nunb, Independent Smuggler).
function _SWUBotPilotExhaustedHostOk(int $seat, string $pilot): bool {
    foreach (GetLeader($seat) as $l) if ($l !== null && strval($l->CardID ?? '') === 'JTL_008') return true;
    return intval(CardPower($pilot)) + intval(CardHP($pilot)) <= intval(CardUpgradePower($pilot)) + intval(CardUpgradeHp($pilot));
}
function _SWUBotPilotHandScore(array $ctx, int $seat, string $c, string $type, string $tip): ?float {
    $next = explode('|', strval(($ctx['following'] ?? [])[0] ?? ''));
    if ($type !== 'OPTIONCHOOSE' || strval($ctx['param'] ?? '') !== 'Unit&Pilot') return null;
    if (!in_array($next[0] ?? '', ['PILOT_PLAY_CHOICE', 'OWN_DISCARD_PILOT_CHOICE'], true)) return null;
    $pilot = strval($next[2] ?? '');
    global $playerID;
    $saved = $playerID; $playerID = $seat;
    $hosts = function_exists('SWUGetPilotValidTargets') ? (array)SWUGetPilotValidTargets($seat, $pilot) : [];
    $playerID = $saved;
    $exhaustedOk = _SWUBotPilotExhaustedHostOk($seat, $pilot);
    $usable = array_filter($hosts, fn($mz) => ($v = SWUBotViewForMz($seat, strval($mz))) !== null && ($v['ready'] || $exhaustedOk));
    $want = (empty($usable) || _SWUBotPilotWantsUnit($seat, $pilot)) ? 'Unit' : 'Pilot';
    if ($want !== (_SWUBotControlsReadyVehicle($seat) ? 'Pilot' : 'Unit')) _SWUBotFired('pilothand', $seat);
    return $c === $want ? 1.0 : 0.0;
}

// ── Features 'shipdiscount' + 'deployfirst' (p42) — JTL_005 Admiral Piett ──────────────────────────────────────────────────
// Front: "Action [Exhaust]: Play a Capital Ship unit from your hand. It costs 1 resource less." The bot priced it by what it UNLOCKS, so
// an affordable ship read the discount as nothing and was hard-cast while the Action was ready (367/300-game traces, Blue). Its value:
// the ship's own play score, plus the best OTHER hand card the saved resources pay for (it fits only because of the discount). With no
// such card it is the same outcome as the direct play, so it sits just under it. NULL when no $trait unit can be played through it.
function _SWUBotDiscountPlayActionValue(array $ctx, int $seat, string $trait, int $discount): ?float {
    $cap = SWUTotalPaymentCapacity($seat);
    $hand = GetHand($seat);
    $best = null;
    foreach ($hand as $i => $o) {
        $cid = strval($o->CardID ?? '');
        if ($o === null || !empty($o->removed) || !str_contains(strval(CardType($cid)), 'Unit') || !HasTrait($cid, $trait)) continue;
        $full = intval(SWUComputePlayCost($seat, $o));
        $pay = max(0, $full - $discount);
        if ($pay > $cap) continue;
        $extra = null;
        foreach ($hand as $j => $q) {
            if ($j === $i || $q === null || !empty($q->removed)) continue;
            $c = intval(SWUComputePlayCost($seat, $q));
            if ($c > $cap - $pay || $c <= $cap - $full) continue;   // fits only thanks to the discount
            $s = _SWUBotHandPlayScore($ctx, intval($j));
            if ($s > 0.0) $extra = max($extra ?? $s, $s);
        }
        $v = _SWUBotHandPlayScore($ctx, intval($i)) + ($extra ?? ($full <= $cap ? -0.01 : 0.0));
        $best = max($best ?? $v, $v);
    }
    return $best;
}

// Deployed: "Each Capital Ship unit you play costs 2 resources less." Playing such a unit while a deploy that would discount it is on
// offer RIGHT NOW wastes the discount — 'blockerfirst' hard-cast a 5-cost ship just before deploying Piett in ~25% of traced games. True
// when $cid is such a unit and that leader can deploy now (the play then waits; the deploy goes first). Read off the LEADER, not the
// action list: 'blockerfirst' re-scores its plays against a list cut down to the plays alone.
function _SWUBotDeployWouldDiscount(int $seat, string $cid): bool {
    if (!str_contains(strval(CardType($cid)), 'Unit')) return false;
    foreach (GetLeader($seat) as $l) {
        if ($l === null || !empty($l->removed) || in_array(strval($l->Deployed ?? 'false'), ['true', '1'], true)) continue;
        if (in_array(strval($l->EpicActionUsed ?? 'false'), ['true', '1'], true) || SWUResourceCount($seat) < _SWUBotLeaderThreshold($seat, $l)) continue;
        if (preg_match('/Each ([\w ]+?) unit you play costs \d+ resources? less/i', strval(CardDeployText(strval($l->CardID ?? ''))), $m)
            && HasTrait($cid, $m[1])) return true;
    }
    return false;
}

// Feature 'deploybuff' (p42): a leader that can deploy NOW whose deployed side reads "When you play or create a unit: …" (ASH_017 Greef:
// "Give an Advantage token to that unit") — a unit played before that deploy misses it (41% of Greef's deploys came after 2+ plays).
function _SWUBotDeployBuffsPlay(int $seat, string $cid): bool {
    if (!str_contains(strval(CardType($cid)), 'Unit')) return false;
    foreach (GetLeader($seat) as $l) {
        if ($l === null || !empty($l->removed) || in_array(strval($l->Deployed ?? 'false'), ['true', '1'], true)) continue;
        if (in_array(strval($l->EpicActionUsed ?? 'false'), ['true', '1'], true) || SWUResourceCount($seat) < _SWUBotLeaderThreshold($seat, $l)) continue;
        if (preg_match('/When you play (or create )?a unit:/i', strval(CardDeployText(strval($l->CardID ?? ''))))) return true;
    }
    return false;
}

// Feature 'creditdeploy' (p42): one more Credit brings an undeployed leader's "Epic Action [N resources]: Deploy this leader" within reach
// — this round (the payment capacity now) or next (one more resource), where it is short without it.
function _SWUBotCreditAdvancesDeploy(int $seat): bool {
    $credits = function_exists('SWUUsableCreditTokenMzIDs') ? count(SWUUsableCreditTokenMzIDs($seat)) : 0;
    foreach (GetLeader($seat) as $l) {
        if ($l === null || !empty($l->removed) || in_array(strval($l->Deployed ?? 'false'), ['true', '1'], true)) continue;
        if (in_array(strval($l->EpicActionUsed ?? 'false'), ['true', '1'], true)) continue;
        if (!preg_match('/Epic Action \[(\d+) resources?\]: Deploy this leader/i', strval(CardText(strval($l->CardID ?? ''))), $m)) continue;
        $n = intval($m[1]);
        foreach ([SWUTotalPaymentCapacity($seat), SWUResourceCount($seat) + 1 + $credits] as $cap) if ($cap < $n && $cap + 1 >= $n) return true;
    }
    return false;
}

// Feature 'deployswing' (p42): a deploy puts a READY leader unit on the board (CR 4.329) — in a race (audit: "in a race, price a non-pilot
// deploy as the leader unit's attack this turn"), worth its best attack this turn, priced as any attack is (SWUBotTargetValue). HMW_007 Vader's free deploy scored the flat 1.5, below most plays and attacks: in 24 of 47 probe games
// that reached 6 resources he never deployed before the game ended. 0 when no ready leader unit appears (a pilot deploy stops at its
// Unit/Pilot prompt) or it has nothing to attack.
// A race is on: either side's clock on the other's base (SWUBotClock, in rounds) is SWU_BOT_DEPLOYSWING_RACE or less.
const SWU_BOT_DEPLOYSWING_RACE = 3;
function _SWUBotRaceIsOn(int $seat): bool {
    foreach (SWUBotOpponents($seat) as $opp) {
        $race = SWUBotLeverNum('DEPLOYSWING_RACE', SWU_BOT_DEPLOYSWING_RACE);
        if (SWUBotClock($seat, $opp) <= $race || SWUBotClock($opp, $seat) <= $race) return true;
    }
    return false;
}

function _SWUBotDeploySwingValue(array $ctx, array $deploy, array $W): float {
    $seat = intval($ctx['seat']);
    $leader = _SWUBotLeaderOfAction($seat, $deploy);
    if ($leader === null || !function_exists('SWUBotLookahead')) return 0.0;
    $cid = strval($leader->CardID ?? '');
    $r = SWUBotLookahead($seat, $deploy, function () use ($ctx, $seat, $cid, $W) {
        $best = 0.0;
        foreach (SWUBotUnits($seat) as $v) {
            if (!$v['isLeader'] || $v['cardID'] !== $cid || !$v['ready']) continue;
            foreach (SWUBotAllowedTargets($ctx, $v) as [$k, $u]) $best = max($best, SWUBotTargetValue($v, $k === 'base' ? null : $u, $W));
        }
        return ['v' => $best];
    });
    return floatval($r['v'] ?? 0.0);
}

// Feature 'supportfirst' (p42): a SUPPORT leader's deploy ("When you deploy this leader, you may attack with another unit. It gains this
// unit's other abilities for this attack") makes the planned Support attacker's attack in the same action — so the deploy is worth that
// attack too, plus the lent "On Attack: If you have the initiative, you may draw a card" (ASH_014 The Mandalorian) while I hold it. Owner,
// Mando: "6R deploy and use Mando's support on any unit that stuck"; at the flat 1.5 the stuck unit attacked first and the Support was lost.
// 0 when no ready unit is there to make the attack.
// ── PROPOSAL 'deploysafe' (2026-10-12, human-game read) ─────────────────────────────────────────────────────────────────────────
// A defeated leader unit returns exhausted and cannot deploy again, so a leader that dies before it acts is a lost body for the game. In the
// owner's 31 human games ~12 opponent leaders died within one action of deploying: Vader, Lando and Qui-Gon into Krennic's strike, Boba
// into a ready Grievous. Not held: a deploy whose own line DEFEATS an enemy unit — it is a removal spell (Krennic's strike, Maul's replay).
const SWU_BOT_DEPLOYSAFE_BUDGET = 12;
const SWU_BOT_DEPLOY_STRIKE_RE = '/When Deployed: Another friendly unit deals damage equal to its power to an enemy unit/i';

// Can an enemy defeat my unit $L at its next action? A READY enemy unit in $L's arena that may attack it (no friendly Sentinel there, unless
// $L is one or the attacker is a Saboteur) and kills it, surviving or trading a unit worth less; or an undeployed enemy deploy-strike leader
// (LAW_008 Krennic) that can deploy now with a non-leader unit whose power reaches $L's HP (a Shield stops that damage).
function _SWUBotUnitExposed(int $seat, array $L): bool {
    $guarded = !$L['sentinel'] && SWUBotArenaHasSentinel($seat, $L['arena']);
    foreach (SWUBotOpponents($seat) as $o) {
        $o = intval($o);
        foreach (SWUBotUnits($o) as $u) {
            if (!$u['ready'] || $u['arena'] !== $L['arena'] || ($guarded && !$u['saboteur'])) continue;
            $out = SWUBotCombatOutcome($u, $L);
            if ($out === 'kill-survive' || ($out === 'trade' && SWUBotUnitValue($u) < SWUBotUnitValue($L))) return true;
        }
        if (intval($L['shields']) > 0) continue;
        foreach (GetLeader($o) as $l) {
            if (!is_object($l) || !empty($l->removed) || !_SWUBotLeaderCanDeployNow($o, $l)) continue;
            if (!preg_match(SWU_BOT_DEPLOY_STRIKE_RE, strval(CardDeployText(strval($l->CardID ?? ''))))) continue;
            foreach (SWUBotUnits($o) as $u) if (!$u['isLeader'] && intval($u['power']) >= intval($L['remaining'])) return true;
        }
    }
    return false;
}

// Anything that could kill a fresh leader unit before it acts: a ready enemy unit, or an enemy leader that can deploy now. The cheap gate
// in front of the lookahead (the deploy candidate is scored at every free-play decision while it is on offer).
function _SWUBotDeployThreatPossible(int $seat): bool {
    foreach (SWUBotOpponents($seat) as $o) {
        foreach (SWUBotUnits(intval($o)) as $u) if ($u['ready']) return true;
        foreach (GetLeader(intval($o)) as $l) if (is_object($l) && empty($l->removed) && _SWUBotLeaderCanDeployNow(intval($o), $l)) return true;
    }
    return false;
}

// Does $deploy put a leader unit on the board that an enemy can defeat at its next action, while the deploy defeats no enemy unit? Judged on
// the deploy's best line (its When Deployed choices included): a line that defeats an enemy unit, or leaves the leader safe, clears it.
function _SWUBotDeployUnsafe(array $ctx, array $deploy): bool {
    $seat = intval($ctx['seat']);
    $leader = _SWUBotLeaderOfAction($seat, $deploy);
    if ($leader === null || !function_exists('SWUBotLookaheadBest') || !_SWUBotDeployThreatPossible($seat)) return false;
    $cid = strval($leader->CardID ?? '');
    $uids = fn() => array_map(fn($v) => $v['uid'], SWUBotEnemyUnits($seat));
    $before = $uids();
    $line = SWUBotLookaheadBest($seat, $deploy, function () use ($seat, $cid, $before, $uids) {
        $exposed = false;
        foreach (SWUBotUnits($seat) as $v) if ($v['isLeader'] && $v['cardID'] === $cid && _SWUBotUnitExposed($seat, $v)) $exposed = true;
        return ['removed' => count(array_diff($before, $uids())), 'exposed' => $exposed];
    }, fn(array $r) => ($r['removed'] > 0 || !$r['exposed']) ? 1.0 : 0.0, SWU_BOT_LOOKAHEAD_DEPTH, SWU_BOT_DEPLOYSAFE_BUDGET);
    return $line !== null && !empty($line['exposed']) && intval($line['removed'] ?? 0) === 0;
}

function _SWUBotSupportDeployValue(array $ctx, array $deploy, array $W): float {
    $seat = intval($ctx['seat']);
    $leader = _SWUBotLeaderOfAction($seat, $deploy);
    if ($leader === null) return 0.0;
    $dtext = strval(CardDeployText(strval($leader->CardID ?? '')));
    if (!preg_match('/^Support \(/', $dtext) || ($uid = _SWUBotSupportPlanUid($seat)) === 0) return 0.0;
    $best = null;
    foreach (SWUBotUnits($seat) as $v) {
        if ($v['uid'] !== $uid) continue;
        foreach (SWUBotAllowedTargets($ctx, $v) as [$k, $u]) {
            $tv = SWUBotTargetValue($v, $k === 'base' ? null : $u, $W);
            $best = $best === null ? $tv : max($best, $tv);
        }
    }
    if ($best === null) return 0.0;
    $draw = preg_match('/On Attack: If you have the initiative, you may draw a card/i', $dtext) && function_exists('PlayerHasIniative') && PlayerHasIniative($seat)
        ? floatval($W['draw'] ?? 0.0) * SWUBotDrawMultiplier($seat) : 0.0;
    return SWUBotLeverNum('SUPPORT_ATTACK_SHARE', 1.0) * max(0.0, $best) + $draw;
}

// Feature 'actionfirst' (p42): a leader deploys whether ready or exhausted, and its unit enters ready (CR 4.329) — so in the round it
// deploys, its front Action, while worth using, comes first and costs the deploy nothing. Audit 2026-10-08: Lando 0 of 1,092 deploys
// after his Action (47% deployed with no Credit for the When Deployed), Obi-Wan 0/1,011, Talzin 35/1,965. Left alone:
//   - a deploy that discounts what that Action plays (JTL_005 Piett, "Each Capital Ship unit you play costs 2 resources less": deploy
//     first — 'deployfirst' also gets there, but bot_enablers_test runs without it and pins "deploy Piett first");
//   - a SUPPORT leader (ASH_009 Ahsoka …): its flip turn is planned by 'buffspread' / 'stacklethal' (bot_stacklethal_test);
//   - an Action whose COST defeats a friendly unit (LAW_008 Krennic): the deploy may need that body ("another friendly unit deals
//     damage…", 'deploystrike' — bot_deploystrike_test);
//   - a When Deployed replay of a unit defeated this phase (HMW_016 Maul): 'deployreplay' owns that hold.
// Returns the score the deploy must stay under, or NULL.
function _SWUBotDeployWaitsForAction(array $ctx, array $deploy): ?float {
    $seat = intval($ctx['seat']);
    $leader = _SWUBotLeaderOfAction($seat, $deploy);
    if ($leader === null) return null;
    $dtext = strval(CardDeployText(strval($leader->CardID ?? '')));
    if (preg_match('/Each [\w ]+? unit you play costs \d+ resources? less|\bSupport\b/i', $dtext) || preg_match(SWU_BOT_DEPLOYREPLAY_RE, $dtext)) return null;
    if (preg_match('/Action \[[^\]]*defeat a friendly unit/i', strval(CardText(strval($leader->CardID ?? ''))))) return null;
    foreach ((array)($ctx['actions'] ?? []) as $i => $a) {
        if (SWUBotActionKind($a) !== 'leader-ability' || _SWUBotLeaderOfAction($seat, $a) !== $leader) continue;
        $av = SWUBotScoreAction($ctx, $a, intval($i));
        return $av > 0.0 ? $av - 0.01 : null;
    }
    return null;
}

const SWU_BOT_HEAL_BASE_PRESSURE = 15;   // 'healamount': a base this close to defeat counts its HP for more than a unit's

// ── Feature 'landoflip' (p42) — LAW_018 Lando's flip: "When Deployed: You may defeat a friendly Credit token. If you do, create 3 Credit
// tokens." Owner 2026-10-08: "before Lando flips, make sure you have 1 Credit to triple it. do not deploy Lando with 0 Credits"; with one
// banked from 5R the 6R Action is skipped (6R + 3C = 9 for Bo-Katan / Chimaera; using it on 6R leaves 5R + 3C = 8).
function _SWUBotCreditFlipLeader(object $l): bool {
    return (bool)preg_match('/defeat a friendly Credit token\. If you do, create \d+ Credit tokens/i', strval(CardDeployText(strval($l->CardID ?? ''))));
}
function _SWUBotUsableCredits(int $seat): int {
    return function_exists('SWUUsableCreditTokenMzIDs') ? count(SWUUsableCreditTokenMzIDs($seat)) : 0;
}
function _SWUBotActionLeaderOfDeploy(int $seat, array $action): ?object { return _SWUBotLeaderOfAction($seat, $action); }
function _SWUBotLeaderCanDeployNow(int $seat, object $l): bool {
    return !in_array(strval($l->Deployed ?? 'false'), ['true', '1'], true) && !in_array(strval($l->EpicActionUsed ?? 'false'), ['true', '1'], true)
        && SWUResourceCount($seat) >= _SWUBotLeaderThreshold($seat, $l);
}
// A "triple a Credit" leader still to flip (undeployed, Epic Action unspent): its last banked Credit is kept for the flip.
function _SWUBotKeepsFlipCredit(int $seat): bool {
    foreach (GetLeader($seat) as $l) {
        if ($l === null || !empty($l->removed) || !_SWUBotCreditFlipLeader($l)) continue;
        if (!in_array(strval($l->Deployed ?? 'false'), ['true', '1'], true) && !in_array(strval($l->EpicActionUsed ?? 'false'), ['true', '1'], true)) return true;
    }
    return false;
}

// ── Feature 'mandoclaim' (p42) — ASH_014 The Mandalorian: "When you take the initiative: You may pay 1 resource. If you do, draw a card." ─
// Owner plan 2026-10-08: "2R/T1 immediately claim and draw · 3R play a 2-drop then claim and draw · 4R play a 3-drop then claim and draw".
// Taking the initiative ENDS my actions this round, so the plays that still leave the resource go first (attacks already do: the attack-first
// guide and rule 8), then the claim. The claim is worth the draw (W['draw'] × the deck-out multiplier), kept just under those plays; a play
// that spends that last resource is charged the draw.
// Audit 2026-10-08: the claim was worth 0.05 — taken only when nothing else was left, 43% of the time with no resource for the draw.
// The claim's resource cost N while the draw is on offer (an undeployed leader with the text, the initiative unclaimed) — else null.
function _SWUBotClaimDrawCost(int $seat): ?int {
    if (!str_contains(strval(GetInitiativeCounter() ?? ''), 'UNCLAIMED')) return null;
    foreach (GetLeader($seat) as $l) {
        if ($l === null || !empty($l->removed) || in_array(strval($l->Deployed ?? 'false'), ['true', '1'], true)) continue;
        if (preg_match('/When you take the initiative: You may pay (\d+) resources?\. If you do, draw a card/i', strval(CardText(strval($l->CardID ?? ''))), $m)) return intval($m[1]);
    }
    return null;
}
function _SWUBotClaimDrawInitiative(array $ctx, int $seat, array $W): float {
    $n = _SWUBotClaimDrawCost($seat);
    $cap = SWUTotalPaymentCapacity($seat);
    if ($n === null || $cap < $n) return $W['initiative'];
    $v = $W['initiative'] + floatval($W['draw'] ?? 0.0) * SWUBotDrawMultiplier($seat) * SWUBotLeverNum('CLAIM_DRAW_MULT', 1.0);
    foreach ((array)($ctx['actions'] ?? []) as $i => $a) {
        // (Attacks need no cap here: the 'attack-first' guide and rule 8 "no unused attacks" already put them before the claim — test D.)
        if (SWUBotActionKind($a) !== 'play') continue;
        $o = GetHand($seat)[intval(substr(SWUBotActionMz($a), strlen('myHand-')))] ?? null;
        if ($o === null) continue;
        // FEATURE 'mandoclaimplay' (p53, 2026-10-17, G1-10): a claim that would leave 2+ resources idle loses to the castable play it forgoes — Mando
        // Colossus claimed first in 54% of R2s and stranded 2 (3R, Hera castable: claim, pay 1, draw). The owner's "2R claim" opening (nothing
        // castable) is untouched.
        $strands = SWUBotFeatureOn('mandoclaimplay') && $cap - $n >= 2;
        if (!$strands && $cap - intval(SWUComputePlayCost($seat, $o)) < $n) continue;   // it spends the draw's resource: the claim may go first
        $s = SWUBotScoreAction($ctx, $a, intval($i));
        if ($strands && $s > 0.0) _SWUBotFired('mandoclaimplay', $seat);
        if ($s > 0.0) $v = min($v, $s - 0.01);
    }
    return $v;
}

// ── Feature 'attackreserve' (p42) — deployed HMW_010 Tarfful ───────────────────────────────────────────────────────────────
// "On Attack: You may pay 1 resource. If you do, create a Beast token." Owner, 2026-10-08: "on 7R, you can play Anakin plus Tarfful swing
// + 1R for beast token … evaluate whether spending resources or saving 1 for a Beast token On Attack is worth more." While a READY unit
// of mine (it can still attack this phase) reads that, playing $obj so that fewer than N resources are left costs the token — priced as
// the play of a unit its size (develop x (power + HP) / 2 + unitPlay; a 3/3 Beast = a 3-drop). The largest such token is charged once.
// A token UNIT's CardID by its printed title ("Beast" -> HMW_T03), or null. Token IDs are SET_T##.
function _SWUBotTokenUnitByTitle(string $title): ?string {
    static $cache = [];
    if (array_key_exists($title, $cache)) return $cache[$title];
    foreach (($GLOBALS['titleData'] ?? []) as $id => $t) {
        if (preg_match('/_T\d+$/', strval($id)) && strcasecmp(strval($t), $title) === 0 && strval(CardType($id)) === 'Token Unit') return $cache[$title] = strval($id);
    }
    return $cache[$title] = null;
}

function _SWUBotAttackReserveCost(int $seat, $obj, array $W): float {
    $cap = SWUTotalPaymentCapacity($seat);
    $left = $cap - intval(SWUComputePlayCost($seat, $obj));
    $cost = 0.0;
    foreach (SWUBotUnits($seat) as $v) {
        if (!$v['ready']) continue;
        $text = strval(CardText($v['cardID'])) . "\n" . ($v['isLeader'] ? strval(CardDeployText($v['cardID'])) : '');
        if (!preg_match('/On Attack: You may pay (\d+) resources?\. If you do, create an? ([\w\- ]+?) token/i', $text, $m)) continue;
        $n = intval($m[1]);
        if ($cap < $n || $left >= $n) continue;
        $tok = _SWUBotTokenUnitByTitle($m[2]);
        if ($tok === null) continue;
        $cost = max($cost, $W['develop'] * (intval(CardPower($tok)) + intval(CardHp($tok))) / 2 + $W['unitPlay']);
    }
    return $cost;
}

// ── Feature 'villainpitch' (p42) — HMW_010 Tarfful, the 'heropitch' mirror ─────────────────────────────────────────────────
// An off-aspect $aspect card ($seat cannot pay its $aspect icon) and "a card still to be played wants an $aspect card in my discard,
// and there is none yet" — LOF_070 Anakin's two halves ("If there is a Heroism / Villainy card in your discard pile …").
function _SWUBotOffAspectOf(int $seat, string $cid, string $aspect): bool {
    $need = count(array_filter(array_map('trim', explode(',', strval(CardAspect($cid) ?? ''))), fn($a) => $a === $aspect));
    if ($need === 0 || !function_exists('PlayerAspects')) return false;
    return $need > count(array_filter((array)PlayerAspects($seat), fn($a) => $a === $aspect));
}
function _SWUBotWantsAspectInDiscard(int $seat, string $aspect): bool {
    foreach (GetDiscard($seat) as $o) {
        if ($o !== null && empty($o->removed) && str_contains(strval(CardAspect(strval($o->CardID ?? '')) ?? ''), $aspect)) return false;
    }
    foreach ([GetHand($seat), GetDeck($seat)] as $zone) {
        foreach ($zone as $o) {
            if ($o !== null && empty($o->removed) && preg_match("/$aspect card in your discard pile/i", strval(CardText(strval($o->CardID ?? ''))))) return true;
        }
    }
    return false;
}

// Feature 'anakinpitch' (p42), owner 2026-10-08 (Mando Colossus): "Reckless Sacrifice + the villainy card is also a great way to instantly
// activate Anakin … before the 6R turn … especially against aggro". A "Discard a unit from your hand" play (ASH_163) puts the event AND the
// pitched unit in my discard: each Anakin half ("If there is a Heroism / Villainy card in your discard pile …") it switches on is worth
// W['removal'] (Anakin's -3/-3, as 'heropitch' / 'villainpitch' price the pitched card). The pitch is the unit that switches on most —
// never an Anakin (with only Anakin to pitch, the play throws away its own payoff: 0).
const SWU_BOT_ANAKIN_ASPECTS = ['Heroism', 'Villainy'];
function _SWUBotAnakinPitchValue(int $seat, int $i, string $cid, array $W): float {
    if (!preg_match('/Discard a unit from your hand/i', strval(CardText($cid)))) return 0.0;
    $want = array_values(array_filter(SWU_BOT_ANAKIN_ASPECTS, fn($a) => _SWUBotWantsAspectInDiscard($seat, $a)));
    if (empty($want)) return 0.0;
    $aspects = fn(string $c) => array_map('trim', explode(',', strval(CardAspect($c) ?? '')));
    $own = $aspects($cid);
    $best = 0;
    foreach (GetHand($seat) as $j => $o) {
        if ($j === $i || $o === null || !empty($o->removed) || !str_contains(strval(CardType(strval($o->CardID ?? ''))), 'Unit')) continue;
        if (_SWUBotIsAnakinPayoff(strval($o->CardID ?? ''))) continue;   // never pitch the Anakin it is for
        $best = max($best, count(array_intersect($want, array_merge($own, $aspects(strval($o->CardID ?? ''))))));
    }
    return SWUBotLeverNum('ANAKIN_PITCH_MULT', 1.0) * $W['removal'] * $best;
}
function _SWUBotIsAnakinPayoff(string $cid): bool {
    return (bool)preg_match('/If there is a (Heroism|Villainy) card in your discard pile/i', strval(CardText($cid)));
}
// An Anakin in hand to cash the pitch: then a pitch that hits nothing else is still the play (the dud gate does not hold it).
function _SWUBotAnakinInHand(int $seat): bool {
    foreach (GetHand($seat) as $o) {
        if ($o !== null && empty($o->removed) && _SWUBotIsAnakinPayoff(strval($o->CardID ?? ''))) return true;
    }
    return false;
}

// Tarfful's "Action [N resources, Exhaust, discard a card from your hand]: Create a Beast token" is the PITCH LINE (owner ruling
// 2026-10-08) and nothing else: an off-aspect Villainy card to pitch, the discard still wanting one, fewer than 6 resources (the flip
// turn) — then it is taken with the last N resources, after the unit plays ("a 2-drop and then [the pitch] on the 4R or 5R turn"; in
// round 1 the 2 resources ARE the last). NULL when $action is not such an Action.
const SWU_BOT_PITCH_LINE = 3.0;
const SWU_BOT_PITCH_BEFORE_RESOURCES = 6;
function _SWUBotPitchActionValue(array $ctx, int $seat, array $action): ?float {
    if (!preg_match('/Action \[(\d+) resources?, Exhaust, discard a card from your hand\]: Create a/i', _SWUBotActionSourceText($seat, $action), $m)) return null;
    $pitch = false;
    foreach (GetHand($seat) as $o) if ($o !== null && empty($o->removed) && _SWUBotOffAspectOf($seat, strval($o->CardID ?? ''), 'Villainy')) $pitch = true;
    if (!$pitch || !_SWUBotWantsAspectInDiscard($seat, 'Villainy')) return -0.5;
    if (count(array_filter(GetResources($seat), fn($o) => $o !== null && empty($o->removed))) >= SWUBotLeverNum('PITCH_BEFORE_RESOURCES', SWU_BOT_PITCH_BEFORE_RESOURCES)) return -0.5;
    if (SWUTotalPaymentCapacity($seat) > intval($m[1])) {
        foreach ((array)($ctx['actions'] ?? []) as $i => $a) {
            if (SWUBotActionKind($a) === 'play' && SWUBotScoreAction($ctx, $a, intval($i)) > 0.0) return 0.02;   // the plays first
        }
    }
    return SWUBotLeverNum('PITCH_LINE', SWU_BOT_PITCH_LINE);
}

// What a hand card is worth to KEEP — what discarding it gives up (feature 'discardpick'): its play value, less the aspect
// penalty THIS seat pays for it (an off-aspect card is a worse play than its printed cost says), never below 0.
// Feature 'heropitch' (owner 2026-10-03): an off-aspect Heroism card is "worth more in the discard to activate Anakin fully"
// — below every ordinary card, by Anakin's extra -3/-3 (priced as a removal).
function SWUBotHandKeepValue(int $seat, $obj, array $W): float {
    $cid = strval($obj->CardID ?? '');
    if (SWUBotFeatureOn('heropitch') && _SWUBotOffAspectHeroism($seat, $cid) && _SWUBotWantsHeroismInDiscard($seat)) return -$W['removal'];
    if (SWUBotFeatureOn('villainpitch') && _SWUBotOffAspectOf($seat, $cid, 'Villainy') && _SWUBotWantsAspectInDiscard($seat, 'Villainy')) return -$W['removal'];
    $penalty = function_exists('SWUComputePlayCost') ? max(0, intval(SWUComputePlayCost($seat, $obj)) - intval(CardCost($cid))) : 0;
    // Fix 2 (owner, 2026-10-06): an UNPRICED card adds no curve term, so next to a priced under-curve card it looks better
    // than it is. Keep/discard comparisons use curve value only when every card in hand is priced.
    $allPriced = true;
    foreach (GetHand($seat) as $h) if ($h !== null && empty($h->removed) && SWUBotCurveValue($seat, strval($h->CardID ?? '')) === null) { $allPriced = false; break; }
    // 'nopenalty' when priced: this line already charges the aspect penalty itself (− develop × penalty); a 'paid' curve
    // surplus would charge it a second time.
    return max(0.0, _SWUBotPlayValue($seat, $cid, $W, 'hand', $allPriced ? 'nopenalty' : 'nocurve') - $W['develop'] * $penalty);
}

// The card a discard cost would take: the lowest keep value in hand. NULL for an empty hand.
function _SWUBotCheapestDiscard(int $seat, array $W): ?float {
    $low = null;
    foreach (GetHand($seat) as $o) {
        if ($o === null || !empty($o->removed)) continue;
        $k = SWUBotHandKeepValue($seat, $o, $W);
        $low = $low === null ? $k : min($low, $k);
    }
    return $low;
}

// What N damage to "a unit or base" is worth (feature 'pingvalue'): REMOVAL — the best enemy unit it defeats (a Shield
// absorbs it) — or LETHAL on a base. 1 chip on a base otherwise buys nothing a card is worth: the human pilot aimed 80
// of 82 pings at units. (Lethal "together with this round's attacks" needs no rule of its own: the attacks go first, and
// the ping is then lethal by itself.)
// $chip (feature 'dumpdamage'): base damage short of lethal counts too, at the per-point rate of any base hit — deployed
// Vader's dump is spent late, where the human pilot aimed 18 of 38 uses at a base.
const SWU_BOT_PING_LETHAL = 100.0;
function _SWUBotPingEffect(int $seat, int $n, array $W, bool $chip = false): float {
    $best = $chip ? $W['base'] * $n : 0.0;
    foreach (SWUBotOpponents($seat) as $opp) {
        if (SWUBaseRemainingHp($opp) <= $n) return SWU_BOT_PING_LETHAL;
        foreach (SWUBotUnits($opp) as $v) {
            if ($v['shields'] === 0 && SWUBotDamageKills($v, intval($n))) $best = max($best, $W['kill'] * SWUBotUnitValue($v));
        }
    }
    return $best;
}

// A PING Action whose COST discards a card from my hand — "Action [Exhaust, discard a card from your hand]: Deal N damage
// to a unit or base" (LAW_011 Darth Vader's front side): its effect less the card it costs. NULL otherwise (or with an
// empty hand) — the ordinary pricing stands. ⚠ The other discard-cost Actions (SHD_011 Kylo Ren's +2/+0, ASH_217 Mayor's
// Majordomo's exhaust, HMW_010 Tarfful's Beast token) are left alone on purpose: their effect has no price here, and
// "a flat W['ability'] less a card" would stop Tarfful ever making a Beast.
function _SWUBotDiscardCostActionValue(int $seat, array $action, array $W): ?float {
    if (!preg_match('/Action \[[^\]]*discard a card from your hand[^\]]*\]:\s*Deal (\d+) damage to a unit or base/i', _SWUBotActionSourceText($seat, $action), $m)) return null;
    $cost = _SWUBotCheapestDiscard($seat, $W);
    if ($cost === null) return null;
    return _SWUBotPingEffect($seat, intval($m[1]), $W) - $cost;
}

// Feature 'dumpdamage' (p29): "Discard any number of cards from your hand. Deal damage to a unit or base equal to the
// number of cards discarded this way" (LAW_011 Darth Vader, deployed On Attack). A candidate set of k cards is worth what
// k damage does, less what those cards are worth to keep. Owner 2026-10-03: "hold cards until you can use Aggressive
// Negotiations for a double buffed attack" — SEC_179 gives +1/+0 per card in hand, so while it is in hand every card is
// ALSO a point of that future swing: its keep rises by the same per-point rate.
function _SWUBotDumpScore(int $seat, string $c, array $W): ?float {
    $parts = $c === '-' || $c === '' ? [] : explode('&', $c);
    $hand = GetHand($seat); $cost = 0.0; $chosen = [];
    foreach ($parts as $p) {
        if (!preg_match('/^myHand-(\d+)$/', $p, $m) || !isset($hand[intval($m[1])])) return null;
        $chosen[intval($m[1])] = true;
        $cost += SWUBotHandKeepValue($seat, $hand[intval($m[1])], $W);
    }
    if (empty($parts)) return 0.0;
    foreach ($hand as $i => $o) {
        // A hand-size swing still to come (not one of the cards being dumped): each dumped card is a point of it lost.
        if ($o !== null && empty($o->removed) && !isset($chosen[$i]) && preg_match('/\+1\/\+0 for each card in your hand/i', strval(CardText(strval($o->CardID ?? ''))))) {
            $cost += $W['base'] * count($parts);
            break;
        }
    }
    return _SWUBotPingEffect($seat, count($parts), $W, true) - $cost;
}

// Feature 'anvader' (p29): a HAND-SIZE ATTACK EVENT — SEC_179 Aggressive Negotiations, "Attack with a unit. For this attack,
// it gets +1/+0 for each card in your hand." Its play value was develop × cost, the attack it makes unpriced, so the bot cast
// it 0.04 times a game and never with Vader. It is worth the attack it makes: $att's best allowed target with $h more power,
// and $h again when the attacker's own On Attack cashes the hand as damage (LAW_011 deployed — the owner's "double buffed
// attack", 2026-10-03). The engine fixes the +$h when the attack begins, so the On Attack discards do not shrink it.
function _SWUBotIsHandSizeAttackEvent(string $cid): bool {
    return (bool)preg_match('/Attack with a unit\. For this attack, it gets \+1\/\+0 for each card in your hand/i', strval(CardText($cid)));
}
function _SWUBotHandSwingValue(array $ctx, array $att, int $h, array $W): float {
    $buffed = $att; $buffed['attackPower'] += $h;   // attack-only, like Raid — the unit itself is no bigger
    $best = null;
    foreach (SWUBotAllowedTargets($ctx, $buffed) as [$k, $u]) {
        $tv = SWUBotTargetValue($buffed, $k === 'base' ? null : $u, $W);
        $best = $best === null ? $tv : max($best, $tv);
    }
    $text = $att['isLeader'] ? strval(CardDeployText($att['cardID']) ?? '') : strval(CardText($att['cardID']));
    $cashes = (bool)preg_match('/On Attack: Discard any number of cards from your hand\. Deal damage/i', $text);
    return ($best ?? 0.0) + ($cashes ? $W['base'] * $h : 0.0);
}
// The best ready attacker for a hand-size attack event, or NULL when no unit can attack. $h = the cards left in hand
// once the event itself has gone. The event's attack IS that unit's attack, so it carries the 'attackFirst' guide when
// the guide favours that unit — without it the plain attack (3.6 + the flat 6.00 guide) always beat the 9-power swing.
function _SWUBotHandSwingBest(array $ctx, int $seat, int $h, array $W): ?float {
    global $playerID;
    $guides = $ctx['_guides'] ?? _SWUBotGuides($ctx);
    $best = null;
    foreach (SWUBotUnits($seat) as $v) {
        if (!$v['ready']) continue;
        $saved = $playerID; $playerID = $seat; $mz = SWUFindMzByUID($v['uid']); $playerID = $saved;
        $s = _SWUBotHandSwingValue($ctx, $v, $h, $W)
           + ($mz !== null && in_array($mz . '!FSM!', $guides['attackFirst'], true) ? $W['attackFirst'] : 0.0);
        $best = $best === null ? $s : max($best, $s);
    }
    return $best;
}

// Feature 'fodderfirst' (p30): a PAIRED-DEFEAT card ("choose a friendly unit and an enemy non-leader unit. If you do,
// defeat those units" — ASH_052 Chimaera) cast with no friendly unit in play can only give ITSELF. True when that is the
// board, an enemy non-leader unit is there to take, and a cheaper UNIT in hand is castable now with the paired card still
// affordable after it — the cheap unit is then played first, to be the price (owner's Hemlock games, 2026-10-03).
function _SWUBotPairedDefeatWantsFodder(int $seat, int $i, string $cid): bool {
    if (!preg_match('/choose a friendly unit and an enemy non-leader unit\. If you do, defeat those units/i', strval(CardText($cid)))) return false;
    // WIDENED 2026-10-04 (Ninin vs Maul Blue, R16): not only an empty board — the hand unit must be a CHEAPER price than the
    // cheapest one already in play (an empty board leaves only the paired card itself, so anything is cheaper).
    $price = PHP_FLOAT_MAX;
    foreach (SWUBotUnits($seat) as $v) $price = min($price, SWUBotSacrificeCost($v));
    $target = false;
    foreach (SWUBotOpponents($seat) as $o) foreach (SWUBotUnits($o) as $v) if (!$v['isLeader']) { $target = true; break 2; }
    if (!$target) return false;
    $hand = GetHand($seat); $self = $hand[$i] ?? null;
    if ($self === null) return false;
    $cap = SWUTotalPaymentCapacity($seat); $own = intval(SWUComputePlayCost($seat, $self));
    foreach ($hand as $j => $o) {
        if ($j === $i || $o === null || !empty($o->removed) || !str_contains(strval(CardType(strval($o->CardID ?? ''))), 'Unit')) continue;
        if (floatval(CardCost(strval($o->CardID ?? ''))) >= $price) continue;   // not a cheaper price than what is in play
        $c = intval(SWUComputePlayCost($seat, $o));
        if ($c <= $cap && $cap - $c >= $own) return true;
    }
    return false;
}

// Feature 'observerfirst' (p31): a unit in hand that pays off ENEMY DEFEATS — "When an enemy unit is defeated: Deal N damage to
// its controller's base" (LOF_130 HK-47) — goes down BEFORE this round's kill, when none is in play yet and both fit this round
// (Ninin vs Maul Blue, R16: HK-47 first, then Chimaera's kill pinged the base). True for the KILL play $i that should wait.
function _SWUBotKillWaitsForObserver(int $seat, int $i, string $cid): bool {
    $re = "/When an enemy unit is defeated: Deal \\d+ damage to its controller's base/i";
    if (SWUBotPlayEnemyKills($seat, $cid) <= 0) return false;
    foreach (SWUBotUnits($seat) as $v) if (preg_match($re, strval(CardText($v['cardID'])))) return false;   // already observing
    $hand = GetHand($seat); $self = $hand[$i] ?? null;
    if ($self === null) return false;
    $cap = SWUTotalPaymentCapacity($seat); $own = intval(SWUComputePlayCost($seat, $self));
    foreach ($hand as $j => $o) {
        if ($j === $i || $o === null || !empty($o->removed)) continue;
        $pid = strval($o->CardID ?? '');
        if (!str_contains(strval(CardType($pid)), 'Unit') || !preg_match($re, strval(CardText($pid)))) continue;
        $c = intval(SWUComputePlayCost($seat, $o));
        if ($c <= $cap && $cap - $c >= $own) return true;
    }
    return false;
}

// Feature 'wipeaware' (p30): a "Defeat all units. For each enemy unit defeated this way, deal N damage to its controller's base"
// wipe (LAW_044 Single Reactor Ignition) that an opponent has SHOWN — it is in their discard — and can cast again (they
// control at least its printed cost in resources). Returns N, or 0. Public information only: no peeking at their hand.
function _SWUBotShownPerUnitWipe(int $seat): int {
    $per = 0;
    foreach (SWUBotOpponents($seat) as $o) {
        foreach (GetDiscard($o) as $c) {
            if ($c === null || !empty($c->removed)) continue;
            $cid = strval($c->CardID ?? '');
            if (preg_match("/Defeat all units\\. For each enemy unit defeated this way, deal (\\d+) damage to its controller's base/i", strval(CardText($cid)), $m)
                && SWUResourceCount($o) >= intval(CardCost($cid))) $per = max($per, intval($m[1]));
        }
    }
    return $per;
}
// PROPOSAL 'rebuildafterwipe' (owner 2026-10-21, Lando Blue vs Hemlock DV's repeated Single Reactor Ignitions): "rebuild is best especially
// if their wipe cost them all their resources". True while an opponent has SHOWN a wipe (a 'wipe'-tagged card in their discard) and cannot
// pay for that card again this round; the 'wipeaware' and 'wipecap' holds lift then. Public information only.
function _SWUBotRebuildAfterWipe(int $seat): bool {
    if (!SWUBotProposalOn('rebuildafterwipe')) return false;
    foreach (SWUBotOpponents($seat) as $o) {
        $cap = SWUTotalPaymentCapacity($o);
        foreach (GetDiscard($o) as $c) {
            if ($c === null || !empty($c->removed)) continue;
            $cid = strval($c->CardID ?? '');
            if (in_array('wipe', SWUBotCardTags($cid), true) && $cap < intval(CardCost($cid))) return true;
        }
    }
    return false;
}
// Does this play leave me with enough units — tokens included, so it is read off the lookahead — for that wipe to finish my
// base? Only a play that ADDS units counts: one that does not was never the overextension.
function _SWUBotPlayEntersWipeRange(int $seat, array $action, int $per): bool {
    $hp = SWUBaseRemainingHp($seat); $now = count(SWUBotUnits($seat));
    if (!function_exists('SWUBotLookaheadBest')) return false;
    $o = SWUBotActionKind($action) === 'play' ? _SWUBotHandObject($seat, $action) : null;
    $text = $o !== null ? strval(CardText(strval($o->CardID ?? ''))) : '';
    // "Defeat any number of non-leader units with a total of N or less remaining HP. Create a … token for each unit defeated"
    // (ASH_053 Pre Vizsla): the lookahead's branch cap explores only the first few of its many answers — which include my own
    // units — and undercounted the tokens. Count directly: the most ENEMY non-leader units that fit N (smallest first), + itself.
    if (preg_match('/Defeat any number of non-leader units with a total of (\d+) or less remaining HP\. Create an? .+? token for each unit defeated/i', $text, $m)) {
        $hps = [];
        foreach (SWUBotOpponents($seat) as $opp) foreach (SWUBotUnits($opp) as $v) if (!$v['isLeader']) $hps[] = max(0, $v['remaining']);
        sort($hps); $left = intval($m[1]); $tokens = 0;
        foreach ($hps as $h) { if ($h > $left) break; $left -= $h; $tokens++; }
        $after = $now + 1 + $tokens;
    } else {
        // Otherwise the worst case for me the lookahead finds: the line that leaves the most units.
        $line = SWUBotLookaheadBest($seat, $action, fn() => ['n' => count(SWUBotUnits($seat))], fn(array $r) => $r['n'], SWU_BOT_LOOKAHEAD_DEPTH, 12);
        $after = $line === null ? $now : intval($line['n']);
    }
    return $after > $now && $after * $per >= $hp;
}

// Feature 'etbsetup' (p31): a When Played gated on "If you control a unit that costs N or less" (HMW_154 Dooku's Solar Sailer)
// with the condition OFF, while a unit in hand of printed cost N or less is castable now and the gated card stays affordable
// after it — the cheap unit goes first and turns the When Played on (Ninin vs Lando: IDT, then the Sailer took Chimaera).
function _SWUBotEtbWantsSetup(int $seat, int $i, string $cid): bool {
    if (!preg_match('/When Played: If you control a unit that costs (\d+) or less,/i', strval(CardText($cid)), $m)) return false;
    $n = intval($m[1]);
    foreach (SWUBotUnits($seat) as $v) if (intval(CardCost($v['cardID'])) <= $n) return false;   // already on (tokens cost 0)
    $hand = GetHand($seat); $self = $hand[$i] ?? null;
    if ($self === null) return false;
    $cap = SWUTotalPaymentCapacity($seat); $own = intval(SWUComputePlayCost($seat, $self));
    foreach ($hand as $j => $o) {
        if ($j === $i || $o === null || !empty($o->removed)) continue;
        $pid = strval($o->CardID ?? '');
        if (!str_contains(strval(CardType($pid)), 'Unit') || intval(CardCost($pid)) > $n) continue;
        $c = intval(SWUComputePlayCost($seat, $o));
        if ($c <= $cap && $cap - $c >= $own) return true;
    }
    return false;
}

// Feature 'lockpiece' (p35): $cid in my hand is blanked by an enemy Galen (SWU_GALEN — it would come down with no abilities),
// and a ready friendly unit can kill that Galen by attack this round (kill-survive or trade). Then the kill goes first and the
// bomb follows whole — Ninin vs Luke (ASH) Data Vault: Galen named Chimaera; Galen died, then Chimaera.
function _SWUBotBlankedBombWaits(int $seat, string $cid): bool {
    $title = str_replace(' ', '_', strval(CardTitle($cid)));
    if ($title === '' || !function_exists('_SWUGalenNames') || !_SWUGalenNames($seat, $title)) return false;
    foreach (SWUBotEnemyUnits($seat) as $g) {
        if (!in_array($title, _SWUBotLockTitles($g), true) || strval($g['cardID']) !== 'SEC_046') continue;
        foreach (SWUBotUnits($seat) as $att) {
            if (!$att['ready']) continue;
            $reach = false;
            foreach (SWUBotAttackTargets($seat, $att)['units'] as $u) if ($u['uid'] === $g['uid']) { $reach = true; break; }
            if ($reach && in_array(SWUBotCombatOutcome($att, $g), ['kill-survive', 'trade'], true)) return true;
        }
    }
    return false;
}

// Feature 'selectivewipe' (p42): a wipe whose player CHOOSES the units ("Defeat any number of …" — ASH_053 Pre Vizsla, HMW_094 Sando Aqua
// Monster): it never has to take a friendly unit.
function _SWUBotWipeIsSelective(string $cid): bool {
    return (bool)preg_match('/Defeat any number of/i', strval(CardText($cid)));
}

// ── Feature 'mitigation' (p42) — owner 2026-10-09: "planning for a wipe should not prevent damage mitigation for the current round/board
// state". The opponent can still hurt me THIS round in $arena: a ready enemy unit there that reaches my base, or their leader able to deploy
// now (a deployed leader unit enters ready — "their leader might deploy and swing the base for free if you just claim initiative").
function _SWUBotThreatThisRound(int $seat, string $arena): bool {
    foreach (SWUBotOpponents($seat) as $o) {
        foreach (SWUBotUnits($o) as $u) if ($u['arena'] === $arena && $u['ready'] && SWUBotUnitBaseThreat($seat, $u) > 0) return true;
        foreach (GetLeader($o) as $l) {
            if ($l === null || !empty($l->removed) || ($arena !== strval(CardLeaderUnitArena(strval($l->CardID ?? '')) ?: 'Ground'))) continue;
            if (function_exists('_SWUBotLeaderCanDeployNow') && _SWUBotLeaderCanDeployNow($o, $l)) return true;
        }
    }
    return false;
}
// A unit play that MITIGATES this round (owner: "put down a Sentinel to slow down my opponent", "ambush units to slow them down", and "as
// Director Krennic (LAW) … still play units that benefit from getting sac'd so i can do that before i wipe"): a Sentinel into an arena
// under threat this round; an Ambush unit that defeats a ready enemy unit in its arena; or, with my leader's "Action [Exhaust, defeat a
// friendly unit]" ready, a non-Sentinel unit that is fodder for it (_SWUBotFodderRank).
function _SWUBotMitigationPlay(int $seat, string $cid): bool {
    if (!str_contains(strval(CardType($cid)), 'Unit')) return false;
    $text = strval(CardText($cid)); $arena = _SWUBotPlayArena($cid);
    if ((_SWUBotHasPrintedSentinel($cid) || preg_match('/\bgains Sentinel\b/i', $text)) && _SWUBotThreatThisRound($seat, $arena)) return true;
    if (preg_match('/\bAmbush\b/', $text)) {
        foreach (SWUBotOpponents($seat) as $o) foreach (SWUBotUnits($o) as $u) {
            if ($u['arena'] === $arena && $u['ready'] && intval($u['shields']) === 0 && intval(CardPower($cid)) >= intval($u['remaining'])) return true;
        }
    }
    foreach (GetLeader($seat) as $l) {
        if ($l === null || !empty($l->removed) || empty($l->Ready) || in_array(strval($l->Deployed ?? 'false'), ['true', '1'], true)) continue;
        if (preg_match('/Action \[Exhaust, defeat a friendly unit\]/i', strval(CardText(strval($l->CardID ?? ''))))
            && !_SWUBotHasPrintedSentinel($cid)   // never a Sentinel as fodder (owner: "do not sac active Sentinels"; "NOT Moff Gideon")
            && function_exists('_SWUBotFodderRank') && _SWUBotFodderRank($cid, intval(CardCost($cid))) !== null) return true;
    }
    return false;
}

// The arena a unit card enters ('Ground' | 'Space'), from its printed arena. Feature 'wipeinit' (p36).
function _SWUBotPlayArena(string $cid): string {
    return stripos(strval(CardArena($cid)), 'Space') !== false ? 'Space' : 'Ground';
}

// ── Feature 'disclosereserve' (p36) — keep the hand that powers my disclose defence ──────────────────────────────
// Reprint_Cad (Hemlock Red) vs Ninin (Ahsoka Yellow), 2026-10-04: SEC_038 Condemn on Ahsoka ("On Attack: the defending player
// may disclose Vigilance Villainy. If they do, this unit gets -6/-0"); after three blanked attacks Reprint_Cad PLAYED Marrok, the
// last card that could disclose. Owner: hold it. My upgrade on an ENEMY unit => [the aspects my hand must show].
const SWU_BOT_DISCLOSE_DEFENCES = ['SEC_038' => ['Vigilance', 'Villainy']];

// Each enemy unit carrying my disclose defence: ['req' => aspects, 'blanked' => attack power the -6/-0 removes].
function _SWUBotDiscloseReserves(int $seat): array {
    $out = [];
    foreach (SWUBotEnemyUnits($seat) as $u) {
        if (!isset($u['obj'])) continue;
        foreach (GetUpgradesOnUnit($u['obj']) as $s) {
            $req = SWU_BOT_DISCLOSE_DEFENCES[strval($s->CardID ?? '')] ?? null;
            if ($req !== null && intval($s->Controller ?? ($s->Owner ?? 0)) === $seat)
                $out[] = ['req' => $req, 'blanked' => min(6, max(0, intval($u['rawAttackPower'] ?? $u['attackPower'])))];
        }
    }
    return $out;
}

// Can my hand, leaving out index $skip, still disclose $req? The engine's own icon reader and cover test (PlayerCanDisclose).
function _SWUBotDiscloseCovers(int $seat, ?int $skip, array $req): bool {
    if (!function_exists('SWUCardAspectIcons') || !function_exists('_SWUAspectsCover')) return false;
    $have = [];
    foreach (GetHand($seat) as $j => $o) {
        if ($j === $skip || $o === null || !empty($o->removed)) continue;
        $have = array_merge($have, SWUCardAspectIcons(strval($o->CardID ?? '')));
    }
    return _SWUAspectsCover($have, $req);
}

// The attack power I stop blanking if hand card $i leaves (played or resourced): summed over the defences it breaks.
function _SWUBotDiscloseReserveCost(int $seat, int $i): int {
    $pts = 0;
    foreach (_SWUBotDiscloseReserves($seat) as $r) {
        if (_SWUBotDiscloseCovers($seat, null, $r['req']) && !_SWUBotDiscloseCovers($seat, $i, $r['req'])) $pts += $r['blanked'];
    }
    return $pts;
}
function _SWUBotBreaksDiscloseReserve(int $seat, int $i): bool {
    foreach (_SWUBotDiscloseReserves($seat) as $r) {
        if (_SWUBotDiscloseCovers($seat, null, $r['req']) && !_SWUBotDiscloseCovers($seat, $i, $r['req'])) return true;
    }
    return false;
}

// Feature 'weaknessaction' (p31): "Action [N resource(s), Exhaust]: Give a Weakness token to a unit…" (HMW_003 Doctor Hemlock's
// front side) is worth its BEST target on the Weakness scale (_SWUBotWeaknessScore: a kill, else a soften) less the resources
// it costs. NULL for any other Action. "…without a Weakness token on it" excludes units that already carry one.
function _SWUBotWeaknessActionValue(int $seat, array $action, array $W): ?float {
    if (!preg_match('/Action \[([^\]]*)\]: Give a Weakness token to a unit( without a Weakness token on it)?\./i', _SWUBotActionSourceText($seat, $action), $m)) return null;
    $res = preg_match('/(\d+) resources?/i', $m[1], $r) ? intval($r[1]) : 0;
    $best = null;
    foreach (SWUBotOpponents($seat) as $o) {
        foreach (SWUBotUnits($o) as $v) {
            if (!empty($m[2]) && isset($v['obj']) && function_exists('_SWUUnitHasUpgrade') && _SWUUnitHasUpgrade($v['obj'], 'HMW_T02')) continue;
            $s = _SWUBotWeaknessScore($seat, $v, true, 0, 'GIVE_WEAKNESS', 1, $W);
            $best = $best === null ? $s : max($best, $s);
        }
    }
    return $best === null ? -0.5 : $best - $W['develop'] * $res;
}

// A leader / unit / base Action, judged by applying it with the lookahead (BotLookahead.php):
//   - it would change nothing and raise no decision (an Epic Action with nothing to play) → never use it;
//   - it costs friendly units, either directly or through a "defeat a friendly unit" choice → the flat
//     ability value, less whatever sacrifice goes beyond 1 point of value;
//   - otherwise → the flat ability value.
// If the lookahead cannot apply the action, the flat value stands (the pre-2026-09-13 behaviour).
// ── Feature 'tuck' (p42) — LOF_016 Qui-Gon Jinn ─────────────────────────────────────────────────────────────────────────
// "Return a friendly non-leader unit to its owner's hand. Play a non-Villainy unit that costs less than the returned unit from your
// hand for free." (front Action; deployed: after a completed attack, "You may …"). The owner's loops: Yoda -> Kelleran Beq,
// Kelleran -> Depa Billaba, Depa -> Queen Amidala, Amidala -> Captain Typho — play Yoda, tuck him, play him again for his heal.
// What one pair is worth, in RESOURCES (the scale SWUBotUnitValue uses, ~1 per cost):
//   + the returned unit's When Played re-bought (it is cast again later) — half its cost, when it has one (Ambush / Shielded too);
//   + the free unit's cost (it reaches the board without paying);
//   - the returned unit's body as it stands now (scaled by its HP left — the card comes back whole; upgrades make it dearer) and its
//     unused attack this round.
// Before this the bot priced the Action at the flat W['ability'] and, at the return prompt, read "Return … to hand" as HOSTILE: it
// returned its CHEAPEST unit (24 of 120 traced uses were the 1-cost Luke, which nothing can undercut) and always declined the
// deployed "you may". And the Action's lookahead charged the returned body as a SACRIFICE (Depa -> Amidala scored -2.7).
// SHIPPED 0.25 (was 0.5) 2026-10-09: screen 1.0 / 0.5 / 0.25 → Qui-Gon 26.1 / 28.0 / 30.7%; 0.25 vs 0.5 confirmed +5.2pp (94/41,
// p<.0001). Lower still measured better (0.1 / 0: +1.9 / +2.5pp vs 0.25) but switches off the owner's loops (Depa → Amidala no longer
// pays) — owner 2026-10-09: keep 0.25 and fix the tuck's pricing instead (the free play's own effects are not counted). Guard:
// bot_tuckrebuy_test.php.
const SWU_BOT_TUCK_REBUY_SHARE = 0.25;
const SWU_BOT_FORCE_HEAL_RE = '/When Played: You may use the Force\. If you do, heal/i';   // LOF_101 Yoda ('yodaloop')

// Feature 'yodaloop' (p42, owner 2026-10-08: "Yoda's heal first"): a hand unit castable NOW whose When Played spends the Force on a heal —
// the tuck, which spends the Force too, waits for it.
function _SWUBotCastableForceHealInHand(int $seat): bool {
    // Owner: "no need to heal when there's nothing on base" — and "don't waste on a heal of 4 or less": only a heal that lands in FULL.
    $dmg = intval((GetBase($seat)[0] ?? null)->Damage ?? 0);
    $cap = SWUTotalPaymentCapacity($seat);
    foreach (GetHand($seat) as $o) {
        if ($o === null || !empty($o->removed) || !preg_match(SWU_BOT_FORCE_HEAL_RE, strval(CardText(strval($o->CardID ?? ''))))) continue;
        if (!preg_match('/use the Force\. If you do, heal (\d+)/i', strval(CardText(strval($o->CardID ?? ''))), $hm) || $dmg < intval($hm[1])) continue;
        if (intval(SWUComputePlayCost($seat, $o)) <= $cap) return true;
    }
    return false;
}

// Feature 'forceregen' (p42) — FORCE SEQUENCING (leader audit 2026-10-08, the Qui-Gon deck). The Force is one token; a refill while I hold
// it does nothing. LOF_023 Jedi Temple refills it "When a friendly Force unit attacks". So: holding the Force, a spender worth using now goes
// BEFORE a refilling attack (attacking first wasted the refill, and the tuck then ended the round with no Force); without it, a "When
// Played: You may use the Force" play (LOF_101 Yoda's heal 5) goes AFTER one (cast first, the heal was lost).
const SWU_BOT_FORCE_WP_RE = '/When Played: You may use the Force/i';
function _SWUBotAttackRefillsForce(int $seat, array $att): bool {
    return str_contains(strval(CardTrait($att['cardID']) ?? ''), 'Force')
        && (bool)preg_match('/When a friendly Force unit attacks: The Force is with you/i', strval(CardText(strval((GetBase($seat)[0] ?? null)->CardID ?? ''))));
}
// The best score among the refilling attacks on offer, or NULL when none is worth making.
function _SWUBotForceRefillAttackScore(array $ctx, int $seat): ?float {
    $best = null;
    foreach ((array)($ctx['actions'] ?? []) as $i => $a) {
        if (SWUBotActionKind($a) !== 'attack' || ($v = SWUBotViewForMz($seat, SWUBotActionMz($a))) === null || !_SWUBotAttackRefillsForce($seat, $v)) continue;
        $s = SWUBotScoreAction($ctx, $a, intval($i));
        if ($s > 0.0) $best = $best === null ? $s : max($best, $s);
    }
    return $best;
}
// The best score among the Force spenders on offer — an Action whose cost uses the Force (LOF_016's tuck), a "When Played: You may use
// the Force" play — or NULL when none is worth using.
function _SWUBotForceSpenderScore(array $ctx): ?float {
    $seat = intval($ctx['seat']); $best = null;
    foreach ((array)($ctx['actions'] ?? []) as $i => $a) {
        $kind = SWUBotActionKind($a);
        if (in_array($kind, ['leader-ability', 'unit-action'], true)) $spends = (bool)preg_match('/Action \[[^\]]*use the Force/i', _SWUBotActionSourceText($seat, $a));
        elseif ($kind === 'play') $spends = preg_match('/^myHand-(\d+)/', SWUBotActionMz($a), $hm) && preg_match(SWU_BOT_FORCE_WP_RE, strval(CardText(strval((GetHand($seat)[intval($hm[1])] ?? null)->CardID ?? ''))));
        else continue;
        if (!$spends) continue;
        $s = SWUBotScoreAction($ctx, $a, intval($i));
        if ($s > 0.0) $best = $best === null ? $s : max($best, $s);
    }
    return $best;
}

// Feature 'yodaloop': a TUCK deck (its leader returns a unit and plays a cheaper one free — LOF_016) and a chain piece of it: a unit that
// is not of the excluded aspect, costs 5+, and has something to re-buy (When Played / Ambush / Shielded) — Kelleran, Depa, Amidala, Yoda.
// Owner: "only don't resource" them.
function _SWUBotTuckChainPiece(int $seat, string $cid): bool {
    foreach (GetLeader($seat) as $l) {
        if ($l === null || !empty($l->removed) || ($ex = _SWUBotTuckExcluded(strval($l->CardID ?? ''))) === null) continue;
        return str_contains(strval(CardType($cid)), 'Unit') && intval(CardCost($cid)) >= 5
            && ($ex === '' || !str_contains(strval(CardAspect($cid) ?? ''), $ex))
            && (bool)preg_match('/When Played|\bAmbush\b|\bShielded\b/i', strval(CardText($cid)));
    }
    return false;
}

// The aspect a tuck card's free play excludes ('Villainy'), '' for none, or NULL when $cid does not tuck (front or deployed text).
function _SWUBotTuckExcluded(string $cid): ?string {
    $re = '/return a friendly non-leader unit to its owner\'s hand\.\s*Play an? (?:non-(\w+) )?unit that costs less than the returned unit from your hand for free/i';
    foreach ([strval(CardText($cid)), strval(CardDeployText($cid))] as $t) if (preg_match($re, $t, $m)) return strval($m[1] ?? '');
    return null;
}

// The gain of returning the unit $v: the best cheaper unit in hand it lets me play free. NULL when there is none.
function _SWUBotTuckGainFor(int $seat, array $v, string $excluded, bool $canWait = false): ?float {
    if ($v['isLeader']) return null;
    // Feature 'yodaloop' (owner 2026-10-08: "if possible to swing to base and get the 5 damage in, then take that line"): where the tuck can
    // WAIT (the front Action), a ready unit that can hit the enemy base swings first and is returned after.
    if ($canWait && SWUBotFeatureOn('yodaloop') && $v['ready'] && (SWUBotAttackTargets($seat, $v)['base'] ?? false)) return null;
    $free = null;
    foreach (GetHand($seat) as $o) {
        if ($o === null || !empty($o->removed)) continue;
        $cid = strval($o->CardID ?? '');
        if (!str_contains(strval(CardType($cid)), 'Unit') || intval(CardCost($cid)) >= intval($v['cost'])) continue;
        if ($excluded !== '' && str_contains(strval(CardAspect($cid) ?? ''), $excluded)) continue;
        $free = max($free ?? 0, intval(CardCost($cid)));
    }
    if ($free === null) return null;
    $rebuy = preg_match('/When Played|\bAmbush\b|\bShielded\b/i', strval(CardText($v['cardID']))) ? SWU_BOT_TUCK_REBUY_SHARE * intval($v['cost']) : 0.0;
    // Feature 'yodaloop' (p42, owner 2026-10-08: "tuck Yoda every round once he's used"): a Force-heal When Played (LOF_101 Yoda) is re-bought
    // at its whole cost, so it is the first unit the tuck returns.
    if (SWUBotFeatureOn('yodaloop') && preg_match(SWU_BOT_FORCE_HEAL_RE, strval(CardText($v['cardID'])))) $rebuy = 1.0 * intval($v['cost']);
    // SWUBotUnitValue ignores damage; the returned card comes back whole, so the body that leaves is the HP it has left.
    $body = SWUBotUnitValue($v) * max(0, intval($v['remaining'])) / max(1, intval($v['hp']));
    return $rebuy + $free - $body - SWUBotUnusedSacPremium($v);
}

// The best pair on my board, or NULL when no unit can be returned for a cheaper free play.
function _SWUBotTuckBest(int $seat, string $excluded, bool $canWait = false): ?float {
    $best = null;
    foreach (SWUBotUnits($seat) as $v) {
        $g = _SWUBotTuckGainFor($seat, $v, $excluded, $canWait);
        if ($g !== null) $best = max($best ?? $g, $g);
    }
    return $best;
}

// ── Feature 'doubleplay' (p42) — HMW_008 General Grievous ───────────────────────────────────────────────────────────────
// "Action [Exhaust]: Play 2 units from your hand (one at a time, paying their costs)." Two plays for one action. Each hand unit is
// scored EXACTLY as the free-play stack scores playing it (SWUBotScoreAction — every hold included: a duplicate unique, fodder
// first, no gift…), so the Action and its pick can never disagree with what the bot would do with the card directly.
const SWU_BOT_DOUBLEPLAY_RE = '/Action \[[^\]]*\]: Play 2 units from your hand \(one at a time, paying their costs\)/i';

function _SWUBotHandPlayScore(array $ctx, int $i): float {
    $c = $ctx; $c['kind'] = 'free-play';
    return SWUBotScoreAction($c, ['playerID' => intval($ctx['seat']), 'mode' => 10002, 'cardID' => "myHand-$i!FSM!"], 0);
}

// The best two units payable together, each worth what playing it directly scores. With only one worth playing the Action is that
// play and nothing more, so it sits just under the direct play of the same card. -0.5 when no unit is worth playing.
function _SWUBotDoublePlayValue(array $ctx, int $seat): float {
    // 'condetb': a pair plays B1 second, so its gated When Played is on — the pair is priced without that hold.
    $GLOBALS['SWUBotCondEtbPairing'] = true;
    try { return _SWUBotDoublePlayValueRaw($ctx, $seat); } finally { unset($GLOBALS['SWUBotCondEtbPairing']); }
}
function _SWUBotDoublePlayValueRaw(array $ctx, int $seat): float {
    $cap = SWUTotalPaymentCapacity($seat);
    $plays = [];
    foreach (GetHand($seat) as $i => $o) {
        if ($o === null || !empty($o->removed) || !str_contains(strval(CardType(strval($o->CardID ?? ''))), 'Unit')) continue;
        $cost = intval(SWUComputePlayCost($seat, $o));
        if ($cost > $cap) continue;
        $s = _SWUBotHandPlayScore($ctx, intval($i));
        if ($s > 0.0) $plays[] = [$s, $cost];
    }
    if (empty($plays)) return -0.5;
    $best = max(array_column($plays, 0)) - 0.01;
    foreach ($plays as $a => [$s1, $c1]) foreach ($plays as $b => [$s2, $c2]) if ($a < $b && $c1 + $c2 <= $cap) $best = max($best, $s1 + $s2);
    return $best;
}

// Feature 'healwaste' (p42): the Restore points $att's attack would waste (Restore N past my base's damage), when an enemy unit is ready to
// hit my base before it — 0 otherwise.
function _SWUBotRestoreWasted(int $seat, array $att): int {
    if (!isset($att['obj']) || !function_exists('HasKeyword_Restore') || !HasKeyword_Restore($att['obj'])) return 0;
    $n = intval(GetKeyword_Restore_Value($att['obj']));
    $wasted = max(0, $n - intval((GetBase($seat)[0] ?? null)->Damage ?? 0));
    if ($wasted <= 0) return 0;
    foreach (SWUBotOpponents($seat) as $opp) {
        foreach (SWUBotUnits($opp) as $u) if ($u['ready'] && (SWUBotAttackTargets($opp, $u)['base'] ?? false)) return $wasted;
    }
    return 0;
}

// ── Feature 'unitedge' (p42) — HMW_008 General Grievous, deployed ─────────────────────────────────────────────────────────
// "While you control more units than an opponent, this unit gets +3/+0." When $att reads that, has not got the edge yet, and a unit
// play on offer would give it (one more unit beats the opponent with the fewest), the best such play's score — the attack waits for
// it. NULL otherwise. Audit 2026-10-08: 7 attacks at an even count with that unit in hand.
function _SWUBotUnitEdgePlay(array $ctx, array $att): ?float {
    $seat = intval($ctx['seat']);
    $text = strval(CardText($att['cardID'])) . "\n" . ($att['isLeader'] ? strval(CardDeployText($att['cardID'])) : '');
    if (!preg_match('/While you control more units than an opponent, this unit gets \+\d+\/\+0/i', $text)) return null;
    $mine = count(SWUBotUnits($seat));
    $fewest = min(array_map(fn($o) => count(SWUBotUnits($o)), SWUBotOpponents($seat) ?: [0]));
    if ($mine > $fewest || $mine + 1 <= $fewest) return null;
    $best = null;
    foreach ((array)($ctx['actions'] ?? []) as $i => $a) {
        if (SWUBotActionKind($a) !== 'play') continue;
        $o = GetHand($seat)[intval(substr(SWUBotActionMz($a), strlen('myHand-')))] ?? null;
        if ($o === null || !str_contains(strval(CardType(strval($o->CardID ?? ''))), 'Unit')) continue;
        $s = SWUBotScoreAction($ctx, $a, intval($i));
        if ($s > 0.0) $best = max($best ?? $s, $s);
    }
    return $best;
}

// ── Features 'playdefeat' + 'deployreplay' (p42) — HMW_016 Maul, Old Master ──────────────────────────────────────────────
// Front: "Play a unit from your hand. It costs 1 resource less. Then, defeat it." The body dies at once, so the play is worth the
// unit's EFFECTS — its When Played and When Defeated (both still resolve) — never its body; a unit with neither is worth nothing.
// Deployed: "When Deployed: You may play a unit that was defeated this phase from your discard pile. It costs 5 resources less." —
// Maul's line: the Action first (the effects now), then the deploy brings the body back cheap. Audit 2026-10-08: 25 of 128 uses
// played an effect-less unit (Mae x12), the pick took the biggest body, and 21 of 31 deploys replayed nothing.
const SWU_BOT_PLAYDEFEAT_RE = '/Play a unit from your hand\. It costs (\d+) resources? less\. Then, defeat it/i';
const SWU_BOT_DEPLOYREPLAY_RE = '/When Deployed: You may play a unit that was defeated this phase from your discard pile\. It costs (\d+) resources? less/i';
const SWU_BOT_BODY_TAGS = ['ambush', 'shielded', 'grit', 'sentinel', 'saboteur', 'raid', 'restore', 'overwhelm', 'hidden'];

// What $cid's When Played / When Defeated effects are worth (its tags, keywords excluded). NULL when it has neither.
function _SWUBotEffectOnlyValue(int $seat, string $cid, array $W): ?float {
    if (!preg_match('/When Played|When Defeated/i', strval(CardText($cid)))) return null;
    $v = 0.0;
    foreach (SWUBotCardTags($cid) as $t) {
        if (!in_array($t, SWU_BOT_BODY_TAGS, true)) $v += floatval($W[$t] ?? 0.0) * ($t === 'draw' ? SWUBotDrawMultiplier($seat) : 1.0);
        if ($t === 'search-top-deck' && SWUBotFeatureOn('searchvalue')) $v += _SWUBotSearchValue($seat, $cid, $W);
    }
    return $v + _SWUBotHandHateValue($seat, $cid, $W);   // proposal 'handhate'
}

// FEATURE 'maulpitch' (p44) (owner 2026-10-12, item 4). A "play it, then defeat it" Action (HMW_016 Maul) on an off-aspect HEROISM unit (LOF_242
// Refugee of The Path, 0/3) puts a Heroism card in the discard for LOF_070 Anakin ("If there is a Heroism card in your discard pile, you may
// give a unit -3/-3"). Owner: worth it with Anakin in hand AND with Anakin still in the deck — "it's still a positive to set up Anakin even if
// he's not in hand"; best on Turn 1 for 2 resources. Worth an Anakin half (W[removal] x ANAKIN_PITCH_MULT), scaled by the chance an Anakin is
// cast: 1 in hand, else the deck's Anakins x SWU_BOT_MAULPITCH_DRAWS / deck size (capped). Maul Blue v2: 11 Maul→Refugee pitches set up 8
// of the 9 double -3/-3 Anakins.
const SWU_BOT_MAULPITCH_DRAWS = 6;        // ~3 rounds of draws
const SWU_BOT_MAULPITCH_DECK_CAP = 0.8;
function _SWUBotMaulPitchValue(int $seat, string $cid, array $W): float {
    if (!SWUBotFeatureOn('maulpitch') || !_SWUBotOffAspectHeroism($seat, $cid) || !_SWUBotWantsHeroismInDiscard($seat)) return 0.0;
    $live = fn(array $zone) => array_values(array_filter($zone, fn($o) => $o !== null && empty($o->removed)));
    $p = 0.0;
    if (_SWUBotAnakinInHand($seat)) $p = 1.0;
    else {
        $deck = $live(GetDeck($seat));
        $n = count(array_filter($deck, fn($o) => _SWUBotIsAnakinPayoff(strval($o->CardID ?? ''))));
        if ($n > 0) $p = min(SWU_BOT_MAULPITCH_DECK_CAP, $n * SWU_BOT_MAULPITCH_DRAWS / max(1, count($deck)));
    }
    if ($p <= 0.0) return 0.0;
    _SWUBotFired('maulpitch', $seat);
    return $p * SWUBotLeverNum('ANAKIN_PITCH_MULT', 1.0) * floatval($W['removal']);
}

// 'maulpitch', the hard-cast half (owner: "always play it with Maul's ability to guarantee it goes to discard. an opponent can ignore killing
// it since it has 0 power"): a hard cast of a pitch unit waits while a "play it, then defeat it" Action can take it.
function _SWUBotPitchWaitsForAction(array $ctx, int $seat, string $cid): bool {
    if (!SWUBotFeatureOn('maulpitch') || !_SWUBotOffAspectHeroism($seat, $cid) || !_SWUBotWantsHeroismInDiscard($seat)) return false;
    foreach ((array)($ctx['actions'] ?? []) as $a) {
        if (SWUBotActionKind($a) !== 'leader-ability') continue;
        $l = _SWUBotLeaderOfAction($seat, $a);
        if ($l !== null && preg_match(SWU_BOT_PLAYDEFEAT_RE, strval(CardText(strval($l->CardID ?? ''))))) return true;
    }
    return false;
}

// FEATURE 'condetb' (p44) (owner 2026-10-12, item 5: "Disposable B1 should always come after other units"). A When Played gated on what has entered
// play is OFF: HMW_103 Disposable B1 "If another friendly unit entered play this phase" (no friendly unit has), HMW_136 Lifetree Caravan "If you
// control N or more units (including this one)" (too few). Returns the units that must enter first, or 0 when it is already on / not gated.
function _SWUBotCondEtbShortfall(int $seat, string $cid): int {
    $t = strval(CardText($cid));
    if (preg_match('/When Played: If another friendly unit entered play this phase/i', $t)) {
        foreach (SWUBotUnits($seat) as $v) if (isset($v['obj']) && function_exists('SWUUnitEnteredPlayThisPhase') && SWUUnitEnteredPlayThisPhase($v['obj'])) return 0;
        return 1;
    }
    if (preg_match('/When Played: If you control (\d+) or more units \(including this one\)/i', $t, $m)) return max(0, intval($m[1]) - (count(SWUBotUnits($seat)) + 1));
    return 0;
}
// …and it waits while other unit plays in hand, castable now with it still affordable after, would make up the shortfall.
function _SWUBotCondEtbWaits(int $seat, int $i, string $cid): bool {
    if (!SWUBotFeatureOn('condetb') || !empty($GLOBALS['SWUBotCondEtbPairing']) || !str_contains(strval(CardType($cid)), 'Unit')) return false;
    $short = _SWUBotCondEtbShortfall($seat, $cid);
    if ($short <= 0) return false;
    $hand = GetHand($seat); $self = $hand[$i] ?? null;
    if ($self === null) return false;
    $left = SWUTotalPaymentCapacity($seat) - intval(SWUComputePlayCost($seat, $self));
    $others = [];
    foreach ($hand as $j => $o) {
        if ($j === $i || $o === null || !empty($o->removed) || !str_contains(strval(CardType(strval($o->CardID ?? ''))), 'Unit')) continue;
        $others[] = intval(SWUComputePlayCost($seat, $o));
    }
    sort($others);
    $n = 0;
    foreach ($others as $c) { if ($c > $left) break; $left -= $c; $n++; }
    if ($n < $short) return false;
    _SWUBotFired('condetb', $seat);
    return true;
}

// The leader object behind "myLeader-N!…" (any verb), or null.
function _SWUBotLeaderOfAction(int $seat, array $action): ?object {
    if (!preg_match('/^myLeader-(\d+)!/', strval($action['cardID'] ?? ''), $m)) return null;
    $l = GetLeader($seat)[intval($m[1])] ?? null;
    return is_object($l) && empty($l->removed) ? $l : null;
}

// Hand unit $i through a "play it, then defeat it" leader ($discount less): its effects, plus — when that leader's own deploy (offered
// right now) replays a unit defeated this phase and the resources left cover it — the replay, which is that unit's ordinary play value.
// NULL when the unit is not affordable or has no effect.
function _SWUBotPlayDefeatValue(array $ctx, object $leader, int $i, int $discount, array $W): ?float {
    $seat = intval($ctx['seat']);
    $o = GetHand($seat)[$i] ?? null;
    if ($o === null || !empty($o->removed) || !str_contains(strval(CardType(strval($o->CardID ?? ''))), 'Unit')) return null;
    $cid = strval($o->CardID);
    $cap = SWUTotalPaymentCapacity($seat);
    $pay = max(0, intval(SWUComputePlayCost($seat, $o)) - $discount);
    if ($pay > $cap) return null;
    $eff = _SWUBotEffectOnlyValue($seat, $cid, $W);
    // Feature 'playdefeatwd' (p45): the unit dies at once, so a DAMAGE When Defeated (LOF_213 The Legacy Run's 6 divided, HMW_202 Inferno
    // Squad) resolves on the board as it stands — priced by what it kills (W[kill] x the best kill set), not by its flat damage tags; with no
    // enemy unit it does nothing. Never below the flat price while there is a target (the chip on a survivor is still worth something).
    $enemies = SWUBotEnemyUnits($seat);
    $dead = [];
    if ($eff !== null && SWUBotFeatureOn('playdefeatwd') && _SWUBotWdDamage($cid) !== null) {
        $tags = SWUBotCardTags($cid);
        $flat = 0.0;
        foreach (['damage-enemy-unit', 'damage-enemy-unit-spread'] as $t) if (in_array($t, $tags, true)) $flat += floatval($W[$t] ?? 0.0);
        [$kills, $dead] = _SWUBotWdBoardValue($seat, $cid, $enemies, $W);
        $eff += (empty($enemies) ? 0.0 : max($flat, $kills)) - $flat;
        if ($kills > $flat) _SWUBotFired('playdefeatwd', $seat);
    }
    // Feature 'uniquewd' (p45): a second copy of a unique I control — the uniqueness rule defeats the OLD copy (the pick below keeps the
    // one this Action is about to defeat anyway), so BOTH die: the old copy's body is lost and its damage When Defeated fires too, on what
    // the first left standing. Ninin vs Poggle: The Legacy Run hard-cast R3, the second copy through Maul R5 — 6 + 6 damage.
    if ($eff !== null && SWUBotFeatureOn('uniquewd') && ($old = _SWUBotUniqueCopy($seat, $cid)) !== null) {
        $left = array_values(array_filter($enemies, fn($u) => !in_array(intval($u['uid']), $dead, true)));
        [$second] = _SWUBotWdBoardValue($seat, strval($old['cardID']), $left, $W);
        $eff += $second - floatval($W['loss']) * SWUBotUnitValue($old);
        if ($second > 0.0) _SWUBotFired('uniquewd', $seat);
    }
    $pitch = _SWUBotMaulPitchValue($seat, $cid, $W);
    if ($eff === null && $pitch <= 0.0) return null;
    $eff = ($eff ?? 0.0) + $pitch;
    if (SWUBotFeatureOn('deployreplay') && preg_match(SWU_BOT_DEPLOYREPLAY_RE, strval(CardDeployText(strval($leader->CardID))), $rm)) {
        $deployOffered = false;
        foreach ((array)($ctx['actions'] ?? []) as $a) {
            if (str_ends_with(strval($a['cardID'] ?? ''), '!CustomInput!DeployLeader:Unit') && _SWUBotLeaderOfAction($seat, $a) === $leader) $deployOffered = true;
        }
        if ($deployOffered && $cap - $pay >= max(0, intval(CardCost($cid)) - intval($rm[1]))) $eff += _SWUBotPlayValue($seat, $cid, $W, 'discard');
    }
    return $eff;
}

// 'playdefeatwd': a "play it, then defeat it" leader Action on offer whose unit's damage When Defeated KILLS an enemy unit now, worth more
// than $score. Rule 'blocker-first' steps aside for it — killing their bodies answers the body deficit better than adding one of mine.
function _SWUBotPlayDefeatKillBeats(array $ctx, float $score): bool {
    $seat = intval($ctx['seat']);
    $enemies = SWUBotEnemyUnits($seat);
    if (empty($enemies)) return false;
    $W = SWUBotWeights(strval($ctx['style'] ?? ''), $seat);
    foreach ((array)($ctx['actions'] ?? []) as $a) {
        if (SWUBotActionKind($a) !== 'leader-ability' || ($l = _SWUBotLeaderOfAction($seat, $a)) === null) continue;
        if (!preg_match(SWU_BOT_PLAYDEFEAT_RE, strval(CardText(strval($l->CardID ?? ''))), $pm)) continue;
        foreach (GetHand($seat) as $j => $o) {
            if ($o === null || !empty($o->removed) || _SWUBotWdKillValue(strval($o->CardID ?? ''), $enemies) <= 0.0) continue;
            $v = _SWUBotPlayDefeatValue($ctx, $l, intval($j), intval($pm[1]), $W);
            if ($v !== null && $v > $score) return true;
        }
    }
    return false;
}

// The deploy of a leader whose When Deployed replays a unit defeated this phase: + the best such replay the resources cover. With
// nothing to replay yet, it waits behind that leader's own "play, then defeat" Action when that Action is worth using (it fills the
// discard for the replay). Any other deploy: $dv unchanged.
function _SWUBotDeployReplayScore(array $ctx, array $action, float $dv, array $W): float {
    $seat = intval($ctx['seat']);
    $leader = _SWUBotLeaderOfAction($seat, $action);
    if ($leader === null || !preg_match(SWU_BOT_DEPLOYREPLAY_RE, strval(CardDeployText(strval($leader->CardID))), $rm)) return $dv;
    $cap = SWUTotalPaymentCapacity($seat);
    $best = 0.0;
    foreach (GetDiscard($seat) as $o) {
        $cid = strval($o->CardID ?? '');
        if ($o === null || !empty($o->removed) || !str_contains(strval(CardType($cid)), 'Unit')) continue;
        if (GlobalEffectCount($seat, 'SWU_DEFEATED_CARD_' . $cid) <= 0 || max(0, intval(CardCost($cid)) - intval($rm[1])) > $cap) continue;
        $best = max($best, _SWUBotPlayValue($seat, $cid, $W, 'discard'));
    }
    if ($best > 0.0) return $dv + $best;
    foreach ((array)($ctx['actions'] ?? []) as $i => $a) {
        if (SWUBotActionKind($a) !== 'leader-ability' || _SWUBotLeaderOfAction($seat, $a) !== $leader) continue;
        $av = _SWUBotAbilityValue($ctx, $a, $W);
        if ($av > 0.0) return min($dv, $av - 0.01);
    }
    return $dv;
}

// ── Feature 'searchvalue' (p42) — "Search the top N cards of your deck for …" ────────────────────────────────────────────────────────
// The 'search-top-deck' tag had no weight: every search was worth 0 (LOF_057 Owen Lars read as effect-less). OWNER RULINGS 2026-10-08:
//   to hand ("draw it/them", "into your hand") — a draw per card it can find; into play ("play it/them") — a draw per card played PLUS the
//   resources saved (W['develop'] each); anything else (discard it, put it on top, resource it) — half a draw. A draw = W['draw'] × the
//   deck-out multiplier. "up to N" / "N" / "a" counts as written; "any number of" counts as 2.
function _SWUBotSearchValue(int $seat, string $cid, array $W): float {
    $text = str_replace("\n", ' ', strval(CardText($cid)));
    if (!preg_match('/Search the top \d+ cards of your deck for (.*?)(?:\(|$)/i', $text, $m)) return 0.0;
    $clause = strtolower($m[1]);
    $words = ['a' => 1, 'an' => 1, 'one' => 1, 'two' => 2, 'three' => 3, 'four' => 4];
    $n = 1;
    if (preg_match('/^(?:up to )?(\d+|a|an|one|two|three|four)\b/', $clause, $c)) $n = ctype_digit($c[1]) ? intval($c[1]) : ($words[$c[1]] ?? 1);
    elseif (str_starts_with($clause, 'any number of')) $n = 2;
    $draw = floatval($W['draw'] ?? 0.0) * SWUBotDrawMultiplier($seat) * SWUBotLeverNum('SEARCH_MULT', 1.0);
    if (preg_match('/\bdraw (it|them)\b|into your hand/', $clause)) return $n * $draw;
    if (preg_match('/\bplay (it|them|each of them)\b/', $clause)) {
        $saved = 0;
        if (preg_match('/costs? (\d+) resources? less/', $clause, $s)) $saved = intval($s[1]);
        elseif (preg_match('/combined cost (\d+) or less/', $clause, $s)) $saved = intval($s[1]);
        elseif (str_contains($clause, 'for free') && preg_match('/costs? (\d+) or less/', $clause, $s)) $saved = $n * intval($s[1]);
        return $n * $draw + floatval($W['develop'] ?? 0.0) * $saved;
    }
    return 0.5 * $draw;
}

// ── Feature 'twoping' (p42) — LOF_009 Darth Maul, Sith Revealed ─────────────────────────────────────────────────────────────
// "Deal 1 damage to a unit and 1 damage to a different unit" — BOTH mandatory. The best first target plus the best DIFFERENT second
// one, each priced as the targeting pick prices it (_SWUBotTargetScore: an enemy hit is a gain, my own unit a loss). With one enemy
// unit the second ping lands on mine. Returns [value, kills] (kills: a ping defeats an enemy unit), or null for any other text.
function _SWUBotTwoPingValue(int $seat, string $text, array $W): ?array {
    if (!preg_match('/Deal (\d+) damage to a unit and (\d+) damage to a different unit/i', $text, $m)) return null;
    global $playerID;
    $saved = $playerID; $playerID = $seat;
    // The whole table: 'team*' (my units, and a teammate's in Team Suns — 'my' outside one) + 'their*'.
    $mzs = [];
    foreach (['teamGroundArena', 'teamSpaceArena', 'theirGroundArena', 'theirSpaceArena'] as $z) {
        foreach (ZoneSearch($z, AnyUnitFilter) as $mz) { $o = GetZoneObject($mz); if ($o !== null && empty($o->removed)) $mzs[] = strval($mz); }
    }
    $playerID = $saved;
    $score = function (string $mz, int $n) use ($seat, $W) { return _SWUBotTargetScore($seat, $mz, true, $n, '', $W) ?? 0.0; };
    $best = null; $kills = false;
    foreach ($mzs as $a) foreach ($mzs as $b) {
        if ($a === $b) continue;
        $v = $score($a, intval($m[1])) + $score($b, intval($m[2]));
        if ($best === null || $v > $best) $best = $v;
    }
    foreach ($mzs as $mz) {
        if (!SWUBotIsEnemyMz($seat, $mz)) continue;   // owner seat: at 3-4 seats ZoneSearch names an enemy p{n}…, never their…
        $u = SWUBotViewForMz($seat, $mz);
        if ($u !== null && intval($u['shields']) === 0 && intval($u['remaining']) <= max(intval($m[1]), intval($m[2]))) $kills = true;
    }
    return $best === null ? null : [$best, $kills];
}

// ── Feature 'freekill' (p42) — LAW_004 Aurra Sing ──────────────────────────────────────────────────────────────────────────
// "Action [Exhaust]: Defeat a non-leader unit with N or less remaining HP." Free, and it never costs an attack — every attack is still
// there afterwards, and the one that would have spent itself on that unit can hit something else. So with a target it is the best kill's
// value, and it goes before any attack on offer. NULL for any other text; -0.5 with nothing to kill. Audit 2026-10-08: flat 0.40, used in
// 60-68% of the rounds with a target, 39 attacks into a unit it could have taken for free.
function _SWUBotFreeKillValue(array $ctx, int $seat, string $text, array $W): ?float {
    if (!preg_match('/Action \[Exhaust\]: Defeat a non-leader unit with (\d+) or less remaining HP/i', $text, $m)) return null;
    global $playerID;
    $saved = $playerID; $playerID = $seat;
    $best = null;
    // 3-4 seats: GetZone('their…') is seat 1↔2 only — for seat 3 that is seat 1, a Team Suns TEAMMATE. Read every live enemy's
    // units through ZoneSearch's p{n} fan-out instead. 2 seats: unchanged.
    $mzs = [];
    foreach (['theirGroundArena', 'theirSpaceArena'] as $z) {
        if (SeatCountForGame() > 2) { foreach (ZoneSearch($z, AnyUnitFilter) as $mz) $mzs[] = strval($mz); continue; }
        foreach (GetZone($z) as $i => $o) if ($o !== null && empty($o->removed)) $mzs[] = "$z-$i";
    }
    foreach ($mzs as $mz) {
        $v = SWUBotViewForMz($seat, $mz);
        if ($v === null || $v['isLeader'] || intval($v['remaining']) > intval($m[1])) continue;
        $s = SWUBotUnitValue($v) * (1.0 + $W['kill']) + 1.0;   // the targeting pick's price of a kill
        $best = max($best ?? $s, $s);
    }
    $playerID = $saved;
    if ($best === null) return -0.5;
    foreach ((array)($ctx['actions'] ?? []) as $i => $a) {
        if (SWUBotActionKind($a) === 'attack') $best = max($best, SWUBotScoreAction($ctx, $a, intval($i)) + 0.01);
    }
    return $best;
}

// ── Feature 'lastswing' (p75) — LAW_001 Saw Gerrera ───────────────────────────────────────────────────────────────────────
// "Attack with a unit. It gets +2/+0 and gains Overwhelm for this attack. After completing this attack, defeat it." (the front Action; the
// deployed When Attack Ends offers the same swing to ANOTHER unit). Discord 2026-11-13, Twin Suns: the bot sent its PARTNER LEADER on it.
// The lookahead stops at the attack-target prompt, so the Action was the flat W['ability'] with neither the swing nor the defeat counted.
// A candidate is worth its best boosted swing (Overwhelm's excess included) less its sacrifice cost. It dies in the combat or after it, so
// the swing is read on a copy that survives the combat and the loss is charged once, as the sacrifice — which prices a When Defeated
// payback (a combat death charges the whole card). A friendly LEADER unit goes only on a swing that wins: its Epic Action is spent, so it
// does not come back. Null = not a candidate. $marginal (the PICK): less the plain attack the unit gives up — the
// deployed side's MAY sent a ready Battlefield Marine to die for +2 it could have swung for 3 and lived. The Action itself stays absolute:
// the free-play choice already weighs it against that plain attack.
function _SWUBotLastSwingBoost(string $text): ?int {
    return preg_match('/attack with (?:a|another) unit\. It gets \+(\d+)\/\+0[^.]*for this attack\. After completing this attack, defeat it\./i', $text, $m)
        ? intval($m[1]) : null;
}
function _SWUBotLastSwingValue(array $ctx, array $v, int $boost, array $W, bool $marginal = false): ?float {
    if (empty($v['ready'])) return null;
    $seat = intval($v['controller']);
    $att = $v; $att['attackPower'] += $boost; $att['power'] += $boost; $att['overwhelm'] = true;
    $survivor = $att; $survivor['shields'] = max(1, intval($att['shields']));
    $kills = fn(int $owner, int $dmg) => $dmg > 0 && $dmg >= SWUBaseRemainingHp($owner) && SWUBotKillWins($seat, $owner);
    $best = null;
    foreach (SWUBotAllowedTargets($ctx, $att) as [$k, $u]) {
        $swing = SWUBotTargetValue($survivor, $k === 'base' ? null : $u, $W);
        $wins = $k === 'base'
            ? count(array_filter(SWUBotAttackTargets($seat, $att)['bases'] ?? [], fn($o) => $kills(intval($o), intval($att['attackPower'])))) > 0
            : SWUBotOverwhelmKills($att, $u) && $kills(intval($u['controller']), intval($att['attackPower']) - intval($u['remaining']));
        if (!empty($v['isLeader']) && !$wins) continue;
        $s = $wins ? $swing : $swing - SWUBotSacrificeCost($v);
        $best = max($best ?? $s, $s);
    }
    if ($best === null) return null;
    _SWUBotFired('lastswing', $seat);
    if ($marginal) {
        $plain = 0.0;
        foreach (SWUBotAllowedTargets($ctx, $v) as [$k, $u]) $plain = max($plain, SWUBotTargetValue($v, $k === 'base' ? null : $u, $W));
        $best -= $plain;
    }
    return $best;
}

function _SWUBotAbilityValue(array $ctx, array $action, array $W): float {
    $seat = intval($ctx['seat']);
    if (_SWUBotHostileActionNoTarget($seat, $action)) return -0.5;   // feature 'nohostiletarget' (p50, end of file)
    if (_SWUBotInquisitorActionPointless($seat, $action, $W)) return -0.5;   // feature 'inquisitor' (p82, end of file)
    if (($ev = _SWUBotEngineActionValue($ctx, $seat, $action, $W)) !== null) return $ev;   // step 3 features (p52, end of file)
    if (($lv = SWUBotLeverFirst('ability', $ctx, $seat, $action, $W)) !== null) return $lv;   // lever registry (BotLevers.php)
    // Feature 'landoflip' (p42): a Credit is already banked and the flip is available now — the Action is not needed (owner: "the ability
    // may not be necessary if you already had one banked from the 5R turn. this way you can play a 9-drop").
    if (SWUBotFeatureOn('landoflip') && ($fl = _SWUBotActionLeader($seat, $action)) !== null && _SWUBotCreditFlipLeader($fl)
        && !SWUBotProposalOn('landoflipaction') && _SWUBotUsableCredits($seat) >= 1 && _SWUBotLeaderCanDeployNow($seat, $fl)) return -0.5;
    // Feature 'landokeep' (p77, owner 2026-11-19: "do not spend those Credits to maximize the 6R turn to be 6R + 3C"): with no ready resource
    // the engine pays the pre-flip Action's [1 resource] with a banked Credit, unasked — a Credit spent to MAYBE make one (5R, 0 ready, 1
    // Credit: paid, missed, 0 left). Before the flip, the Action waits for a ready resource.
    if (SWUBotFeatureOn('landokeep') && ($fl = _SWUBotActionLeader($seat, $action)) !== null && _SWUBotCreditFlipLeader($fl)
        && _SWUBotKeepsFlipCredit($seat) && _SWUBotUsableCredits($seat) >= 1 && SWUResourceCount($seat, true) < 1
        && preg_match('/^Action \[1 resource/i', strval(CardText(strval($fl->CardID ?? ''))))) {
        _SWUBotFired('landokeep', $seat);
        return -0.5;
    }
    if (SWUBotFeatureOn('freekill') && SWUBotActionKind($action) === 'leader-ability'
        && ($fk = _SWUBotFreeKillValue($ctx, $seat, _SWUBotActionSourceText($seat, $action), $W)) !== null) return $fk;
    // Feature 'lastswing' (p75): Saw's "attack with a unit … then defeat it" is its best candidate's swing; none worth it, and it waits.
    if (SWUBotFeatureOn('lastswing') && SWUBotActionKind($action) === 'leader-ability'
        && ($boost = _SWUBotLastSwingBoost(_SWUBotActionSourceText($seat, $action))) !== null) {
        $best = null;
        foreach (SWUBotUnits($seat) as $v) if (($s = _SWUBotLastSwingValue($ctx, $v, $boost, $W)) !== null) $best = max($best ?? $s, $s);
        return ($best === null || $best <= 0.0) ? -0.5 : $best;
    }
    // Feature 'twoping' (p42): Maul's two mandatory pings, priced as a pair; no gain and it waits. A ping that kills is a kill for the
    // Force: without one, the Force stays for another card that needs it (the 'force' gate's rule, which read kills off "-N/-N" only).
    if (SWUBotFeatureOn('twoping') && ($tp = _SWUBotTwoPingValue($seat, _SWUBotActionSourceText($seat, $action), $W)) !== null) {
        [$v, $kills] = $tp;
        if ($v <= 0.0) return -0.5;
        if (!$kills && preg_match('/use the Force/i', _SWUBotActionSourceText($seat, $action)) && _SWUBotHasOtherForceUse($seat)) return min($v, 0.02);
        return $W['ability'] + $v;
    }
    // Feature 'playdefeat' (p42): the best unit's effects (+ the deploy replay it sets up). None worth it: the Action waits.
    if (SWUBotFeatureOn('playdefeat') && ($l = _SWUBotActionLeader($seat, $action)) !== null && preg_match(SWU_BOT_PLAYDEFEAT_RE, strval(CardText(strval($l->CardID ?? ''))), $pm)) {
        $best = null;
        foreach (GetHand($seat) as $i => $o) {
            $v = _SWUBotPlayDefeatValue($ctx, $l, intval($i), intval($pm[1]), $W);
            if ($v !== null) $best = max($best ?? $v, $v);
        }
        return ($best === null || $best <= 0.0) ? -0.5 : $best;
    }
    if (SWUBotFeatureOn('doubleplay') && preg_match(SWU_BOT_DOUBLEPLAY_RE, _SWUBotActionSourceText($seat, $action))) return _SWUBotDoublePlayValue($ctx, $seat);
    if (SWUBotFeatureOn('villainpitch') && ($pv = _SWUBotPitchActionValue($ctx, $seat, $action)) !== null) return $pv;
    // Feature 'tuck' (p42): priced by its best pair; no pair, or a losing one, and the Action waits. Ahead of the lookahead, which
    // charges the returned body as a sacrifice.
    if (SWUBotFeatureOn('tuck') && ($l = _SWUBotActionLeader($seat, $action)) !== null && ($ex = _SWUBotTuckExcluded(strval($l->CardID ?? ''))) !== null) {
        if (SWUBotFeatureOn('yodaloop') && preg_match('/use the Force/i', _SWUBotActionSourceText($seat, $action)) && _SWUBotCastableForceHealInHand($seat)) return -0.5;
        $g = _SWUBotTuckBest($seat, $ex, true);   // the front Action can wait for a swing
        return ($g === null || $g <= 0.0) ? -0.5 : $W['ability'] + $W['develop'] * $g;
    }
    // PROPOSAL 'landomill' (default OFF): once Lando has flipped and come back, the Action is a spare-resource play —
    // or a skip, or the win condition when their deck is nearly out. Pre-flip it is left exactly as it was.
    if (SWUBotActionKind($action) === 'leader-ability' && ($l = _SWUBotLandoAbilityScore($ctx, $action, $W)) !== null) return $l;
    // PROPOSAL 'piettcheat' (default OFF). Owner, 2026-09-22: Piett "should cheat out capital ships to be able to trade
    // and stall against Vader". The lookahead stops at the ship prompt, so the discounted play scored as a bare
    // ability (1.5) — no more than playing the same ship at full price. Value it as the best ship it can play, plus
    // the resource it saves.
    if (SWUBotProposalOn('piettcheat') && SWUBotActionKind($action) === 'leader-ability') {
        $txt = _SWUBotActionSourceText($seat, $action);
        if (preg_match('/Play an? ([A-Z][\w ]*?) unit from your hand\. It costs (\d+) resources? less/', $txt, $m)
            && function_exists('SWUHandPlayablesAtDiscount')) {
            $best = null;
            foreach (SWUHandPlayablesAtDiscount($seat, ['Unit'], intval($m[2])) as $mz) {
                $o = GetZoneObject($mz);
                if ($o === null || !empty($o->removed) || !HasTrait($o->CardID, $m[1])) continue;
                $v = _SWUBotPlayValue($seat, strval($o->CardID), $W);
                $best = $best === null ? $v : max($best, $v);
            }
            if ($best !== null) return $best + 0.1 * intval($m[2]);
        }
    }
    // Feature 'shipdiscount' (p42): Piett's "Play a Capital Ship unit from your hand. It costs 1 resource less" — the ship, plus the
    // card the saved resource pays for. (Maul's "…Then, defeat it" is 'playdefeat', above.)
    if (SWUBotFeatureOn('shipdiscount') && SWUBotActionKind($action) === 'leader-ability'
        && preg_match('/Play an? ([A-Z][\w ]*?) unit from your hand\. It costs (\d+) resources? less\.(?!\s*Then, defeat it)/', _SWUBotActionSourceText($seat, $action), $sm)
        && ($sv = _SWUBotDiscountPlayActionValue($ctx, $seat, $sm[1], intval($sm[2]))) !== null) return $sv;
    // Feature 'pingvalue' (p29): the lookahead stops at the discard prompt, so a discard-cost Action was a flat
    // W['ability'] with its cost unpriced — the bot pinged a base for 1 with its Chimaera.
    if (SWUBotFeatureOn('pingvalue') && ($pv = _SWUBotDiscardCostActionValue($seat, $action, $W)) !== null) return $pv;
    // Feature 'weaknessaction' (p31): the same blind spot for a Weakness Action — flat W['ability'] whether or not it kills.
    if (SWUBotFeatureOn('weaknessaction') && ($wv = _SWUBotWeaknessActionValue($seat, $action, $W)) !== null) return $wv;
    if (!function_exists('SWUBotLookahead')) return $W['ability'];
    $before = _SWUBotBoardSignature($seat);
    $handIDs = fn() => array_values(array_map(fn($o) => strval($o->CardID), array_filter(GetHand($seat), fn($o) => $o !== null && empty($o->removed))));
    $handBefore = $handIDs();
    $readBefore = _SWUBotBoardRead($seat);
    $after = SWUBotLookahead($seat, $action, function () use ($seat, $handIDs) {
        $d = null;
        $live = array_values(array_filter(GetDecisionQueue($seat), fn($e) => $e !== null && empty($e->removed)));
        if (!empty($live)) $d = ['tooltip' => strval($live[0]->Tooltip ?? ''), 'param' => strval($live[0]->Param ?? ''),
                                 'type' => strval($live[0]->Type ?? ''), 'next' => strval(($live[1] ?? null)->Param ?? '')];
        return ['sig' => _SWUBotBoardSignature($seat), 'decision' => $d, 'hand' => $handIDs(), 'read' => _SWUBotBoardRead($seat)];
    });
    if ($after === null) return $W['ability'];
    if ($after['decision'] === null && $after['sig'] == $before) return -0.5;
    $lost = 0.0;
    // An Action can wait until after the attacks, so an unused unit it costs carries its attack too ('unusedsac').
    // Kept apart from $lost: the 1.0 allowance below must not swallow it — a resource-back Mercenary costs -1, so
    // -1 + its attack would vanish under the allowance, and payback fodder is most of what Krennic sacrifices.
    $unused = 0.0;
    foreach (SWUBotUnits($seat) as $v) { if (!isset($after['sig']['mine'][$v['uid']])) { $lost += SWUBotSacrificeCost($v); $unused += SWUBotUnusedSacPremium($v); } }
    $d = $after['decision'];
    // The Action resolved on its own (a single legal target skips the prompt) and all it did was make the enemy
    // side stronger — nothing gained on mine, no card drawn (feature 'buffs').
    if ($d === null && SWUBotFeatureOn('buffs') && isset($after['read'])) {
        $r0 = $readBefore; $r1 = $after['read'];
        if ($r1['theirs'] - $r0['theirs'] > 1e-6 && $r1['mine'] - $r0['mine'] <= 1e-6 && $after['hand'] == $handBefore) return -0.5;
        // …and the same refusal when the enemy's gain is a CREDIT, which the board read above does not see. P-38 (2026-11-23):
        // Vel Sartha's front Action ("Give an Experience token to a unit. An opponent creates a Credit token") used in R1 with
        // both arenas empty — no unit to receive the Experience, so it resolved without a prompt and its only change was the
        // opponent's Credit; the signature moved (so not a no-op), the read didn't, and it kept the flat W['ability'].
        // Refused only when an opponent's Credits rose and NOTHING else in the signature moved. A Credit token sits in the
        // resource zone, so it also counts in that seat's 'resources' — the strip takes it out of both.
        $s1 = $after['sig']; $nOpp = count(SWUBotOpponents($seat));
        $oppCredits = fn(array $s) => array_sum(array_slice($s['credits'], 1, $nOpp));
        $strip = function (array $s) use ($nOpp) {
            for ($i = 1; $i <= $nOpp; $i++) { $s['resources'][$i] -= $s['credits'][$i]; $s['credits'][$i] = 0; }
            return $s;
        };
        if ($oppCredits($s1) > $oppCredits($before) && $strip($s1) == $strip($before)) return -0.5;
    }
    // …and the hostile mirror: it resolved on its own and all it did was HURT my units. Owner report 2026-10-07:
    // Tarkintown's Epic Action ("Deal 3 damage to a damaged non-leader unit") spent on the bot's own unit — the only
    // damaged one on the board, so the lone target skipped the MZCHOOSE prompt the all-mine refusal below reads, and
    // the Action kept the flat W['ability'] whether the unit survived or died. Refused only when that harm (lost HP,
    // a popped Shield, a defeat) is the WHOLE change: no friendly unit gained, nothing else in the signature moved
    // (their units, bases, hands, resources, Credits, decks, their discard — my discard is where my dead unit goes).
    // A printed "friendly" target is a designed cost whose gain may not show in the signature (the Pershing
    // carve-out below), so it is left to the pricing that follows.
    if ($d === null && SWUBotFeatureOn('buffs') && !preg_match('/\bfriendly\b/i', _SWUBotActionSourceText($seat, $action))) {
        $s1 = $after['sig'];
        $harmed = false; $helped = false;
        foreach ($before['mine'] as $uid => $row) {
            $now = $s1['mine'][$uid] ?? null;   // [cardID, power, remaining, ready, shields, upgrades]
            if ($now === null || $now[2] < $row[2] || $now[4] < $row[4]) $harmed = true;
            if ($now !== null && ($now[1] > $row[1] || $now[2] > $row[2] || $now[4] > $row[4] || $now[5] > $row[5])) $helped = true;
        }
        if (count(array_diff_key($s1['mine'], $before['mine'])) > 0) $helped = true;
        $restSame = true;
        foreach (['theirs', 'bases', 'hands', 'resources', 'credits', 'decks'] as $k) if ($s1[$k] != $before[$k]) $restSame = false;
        if (array_slice($s1['discards'], 1) != array_slice($before['discards'], 1)) $restSame = false;
        if ($harmed && !$helped && $restSame) return -0.5;
    }
    // The Action's target prompt can only help the enemy (a buff whose every candidate is theirs) or only hurt
    // me (a hostile effect whose every candidate is mine): don't use it (feature 'buffs'; owner report
    // 2026-09-14, Bot Practice game 183227 — Ahsoka Tano ASH_009 buffing the player's unit).
    if ($d !== null && SWUBotFeatureOn('buffs') && ($d['type'] ?? '') === 'MZCHOOSE') {
        $head = explode('|', strval($d['next'] ?? ''))[0];
        // p{n}: another seat's unit at 3-4 seats. Without it a my…+p3… list read as "all mine", and a hostile Action
        // with real enemy targets was refused (SWUSim/docs/todo-twinsuns-fill-bot.md, research A).
        $cands = array_values(array_filter(explode('&', strval($d['param'])), fn($m) => preg_match('/^(my|their|p\d+)\w*Arena-\d+$/', $m)));
        $helps = $head === 'APPLY_PHASE_BUFF' || in_array($head, SWU_BOT_BENEFICIAL_CONTINUATIONS, true);
        $hurts = $head === 'APPLY_PHASE_DEBUFF' || in_array($head, SWU_BOT_HOSTILE_CONTINUATIONS, true);
        $allTheirs = !empty($cands) && count(array_filter($cands, fn($m) => SWUBotIsEnemyMz($seat, $m))) === count($cands);
        // Team Suns: a teammate's unit is "mine" here — a hostile Action with no enemy target is refused, not aimed at them.
        $allMine = !empty($cands) && count(array_filter($cands, fn($m) => str_starts_with($m, 'my') || SWUBotIsTeammateMz($seat, $m))) === count($cands);
        // ⚠ A prompt that DECLARES a friendly target is a designed COST, not a misfire, so all-mine candidates
        // are the intended state and refusing would disable the card. SHD_028 Doctor Pershing is a unit Action
        // — "Action [Exhaust, deal 1 damage to a friendly unit]: Draw a card" — whose every candidate is always
        // mine; adding DEAL_UNIT_DAMAGE to the hostile list above would otherwise have stopped the bot ever
        // drawing with him. The discriminator is the prompt's own wording: Pershing asks
        // "Deal_1_damage_to_a_friendly_unit", Luke JTL_012 asks "Deal_1_damage_to_a_unit" and is all-mine only
        // because the enemy board happens to be empty. Such a cost falls through to the sacrifice/lookahead
        // pricing below, which weighs it against what the ability actually buys.
        $declaredFriendly = (bool)preg_match('/\bfriendly\b/i', str_replace('_', ' ', strval($d['tooltip'] ?? '')));
        if (($helps && $allTheirs) || ($hurts && $allMine && !$declaredFriendly)) return -0.5;
    }
    if ($d !== null && _SWUBotTooltipEffect($d['tooltip']) === 'sacrifice') {
        // The candidate the pick will take: the cheapest once its unused attack is counted (as the pick scores it).
        $cheapest = null; $cheapestUnused = 0.0;
        foreach (array_filter(explode('&', $d['param'])) as $mz) {
            $v = SWUBotViewForMz($seat, $mz);
            if ($v === null) continue;
            $c = SWUBotSacrificeCost($v); $u = SWUBotUnusedSacPremium($v);
            if ($cheapest === null || $c + $u < $cheapest + $cheapestUnused) { $cheapest = $c; $cheapestUnused = $u; }
        }
        $lost += $cheapest ?? 0.0;
        $unused += $cheapestUnused;
    }
    $value = $W['ability'];
    // PROPOSAL 'creditvalue' (default OFF): an Action that RAMPS is worth what the Credit buys. Added to the flat
    // ability value rather than max()'d with it, because the ramp is IN ADDITION to whatever else the Action does —
    // and it is what offsets the sacrifice deducted below. Traced refusal before this: -2.6 on the reported board.
    if (SWUBotProposalOn('creditvalue')) {
        $n = _SWUBotCreditsCreated(_SWUBotActionSourceText($seat, $action));
        if ($n > 0) {
            $value += _SWUBotCreditUnlockValue($seat, $n, $W);
            // The unlocked card wipes MY board too, so the fodder was already dead — drop the sacrifice penalty.
            if (_SWUBotUnlockWipesMyBoard($seat, $n)) $lost = min($lost, 0.0);
        }
    }
    if (SWUBotFeatureOn('enablers')) {
        $enabled = _SWUBotEnabledPlayValue($seat, $handBefore, $after, $W);
        // PROPOSAL 'aspectwaiver': a base Epic Action whose whole effect is "play a card, ignoring an aspect
        // penalty" is ONCE PER GAME, so it is worth exactly what it unlocks — with NO flat ability floor. The
        // floor is what burned it: W['ability'] is 0.40 on any board, which beats PASS, so the waiver was spent in
        // round 1 in six of eight traced games. Dropping the floor is the whole "save it" mechanism.
        if (SWUBotFeatureOn('aspectwaiver') && SWUBotActionKind($action) === 'base-epic'
            && preg_match('/ignoring 1 of its/i', strval(CardText(strval((GetBase($seat)[0] ?? null)->CardID ?? ''))))) {
            // Part 24 'waiverhold': unlocking NOTHING is a LOSS, not a tie. $enabled is exactly 0 then, which tied PASS
            // (0) and the waiver went by enumeration order — and its "play a card" prompt is MANDATORY, so it then
            // forced a play the bot itself scored below PASS (owner report 2026-10-03, game 1438045: with the
            // initiative gone, Coaxium Mine's waiver was spent on an ON-aspect Director Krennic, paid with the banked
            // Credit 'bigcredit' had just held). Below PASS and below taking the initiative (0.05).
            if (SWUBotFeatureOn('waiverhold') && $enabled <= 0.0) return SWU_BOT_WAIVER_UNLOCKS_NOTHING;
            return $enabled - max(0.0, $lost - 1.0);
        }
        $value = max($value, $enabled);
    }
    // FEATURE 'buffattack', group p7 (owner report #1052, game 690588): an Action that BUFFS a unit which can still attack
    // this phase is worth what the buff adds to that attack. Flat W['ability'] (0.40) sits BELOW the attack it
    // would improve (W['base'] x power), so the bot attacked with Gungi for 2 and then spent Ahsoka's Action on
    // him — and "+2/+0 for this phase" on a unit that has already swung does nothing at all.
    // …and an Action whose ONLY effect is +N/+0 for this phase, with no ready unit to spend it, is not used at all
    // (owner report 2026-09-21, Petranaki Arenabot: Ahsoka's Action "wasted" on an exhausted unit).
    if (SWUBotFeatureOn('buffattack')) {
        $gain = _SWUBotBuffAttackGain($ctx, $seat, $before, $after, $W, $action);
        if ($gain <= 0.0 && _SWUBotIsPowerOnlyPhaseBuff($before, $after, $handBefore)) return -0.5;
        $value = max($value, $W['ability'] + $gain);
    }
    // An Action that costs the Force (Talzin's -1/-1): never onto an empty enemy board, and held when its -N/-N kills
    // nothing while another card needs the Force (feature 'force').
    $text = _SWUBotActionSourceText($seat, $action);
    // Feature 'forcebuff' (p42): only a HOSTILE Force Action is judged so — LOF_008 Obi-Wan's Experience needs no enemy and kills nothing
    // by design (0 uses on 2,065 empty enemy boards).
    $forceHostile = !SWUBotFeatureOn('forcebuff') || preg_match('/\]:.*(-\d+\/-\d+|deal \d+ damage|defeat)/is', $text);
    if (SWUBotFeatureOn('force') && $forceHostile && preg_match('/Action \[[^\]]*use the Force/i', $text)) {
        $enemies = array_values(array_filter(SWUBotEnemyUnits($seat), fn($v) => !$v['isLeader']));
        if (empty($enemies)) return -0.5;
        $n = preg_match('/-\d+\/-(\d+)/', $text, $m) ? intval($m[1]) : 0;
        $kills = count(array_filter($enemies, fn($v) => SWUBotDamageKills($v, intval($n)))) > 0;
        if (!$kills && _SWUBotHasOtherForceUse($seat)) $value = min($value, 0.02);   // below the initiative (0.05)
        // FEATURE 'talzinforce' (p52, 2026-10-16, G4-04): …and it WAITS (below PASS) — 0.02 still beat passing, so the Force went and a later
        // Assassin or Karis found none; a Force card still in the deck counts too.
        if (!$kills && SWUBotFeatureOn('talzinforce') && (_SWUBotHasOtherForceUse($seat) || _SWUBotForceCardsInDeck($seat) >= 2)) { _SWUBotFired('talzinforce', $seat); return -0.5; }
    }
    return $value - max(0.0, $lost - 1.0) - $unused;
}

// What a buff adds to the attacks my READY units can still make this phase — the extra damage it enables,
// priced with the same weights the attack itself is scored with, so the two are directly comparable.
// Two shapes, because the Action's target prompt may or may not have resolved inside the lookahead:
//   · it auto-resolved (one legal target — the reported game) → the power rise shows in the board signature;
//   · it is still pending → read the amount off the APPLY_PHASE_BUFF continuation and try each candidate.
// Zero when the buff lands on an exhausted unit (it cannot attack this phase), on a unit with nothing worth
// attacking, or on the enemy — so this never promotes an Action that does not improve an attack.
function _SWUBotBuffAttackGain(array $ctx, int $seat, array $before, array $after, array $W, ?array $action = null): float {
    $views = [];
    foreach (SWUBotUnits($seat) as $v) $views[$v['uid']] = $v;
    $bestAttack = function (array $att) use ($ctx, $W): float {
        $best = 0.0;
        foreach (SWUBotAllowedTargets($ctx, $att) as [$k, $u]) $best = max($best, SWUBotTargetValue($att, $k === 'base' ? null : $u, $W));
        return $best;
    };
    $gainFor = function (?array $v, int $delta) use ($bestAttack): float {
        if ($v === null || $delta <= 0 || !$v['ready']) return 0.0;   // exhausted: the buff expires unused
        $boosted = $v; $boosted['attackPower'] += $delta; $boosted['power'] += $delta;
        return max(0.0, $bestAttack($boosted) - $bestAttack($v));
    };
    $gain = 0.0;
    // Signature index: [cardID, power, remaining, ready, shields, upgrades] (_SWUBotBoardSignature).
    foreach (($after['sig']['mine'] ?? []) as $uid => $row) {
        $prev = $before['mine'][$uid] ?? null;
        if ($prev === null) continue;
        $gain = max($gain, $gainFor($views[$uid] ?? null, intval($row[1]) - intval($prev[1])));
    }
    $d = $after['decision'] ?? null;
    // Feature 'mgbuff' (p28, shipped 2026-10-03; @no-mgbuff) — owner ruling 2026-09-23. The branch below only reads the generic
    // APPLY_PHASE_BUFF continuation, so a card that applies its buff inside its OWN handler is invisible and its
    // Action keeps the flat W['ability'] — the T-6 Shuttle (ASH_109) was offered 16 times in 40 traced games and
    // used 0. Six cards share that shape. Read the amount off the ACTION'S PRINTED TEXT instead, then price it with
    // the same machinery, so mgbuff and buffattack agree on what a buff is worth.
    if ($gain <= 0.0 && $d !== null && $action !== null && SWUBotFeatureOn('mgbuff')
        && !str_starts_with(strval($d['next'] ?? ''), 'APPLY_PHASE_BUFF')) {
        $text = _SWUBotActionSourceText($seat, $action);
        if (preg_match('/\+(\d+)\/\+\d+ for this phase/i', $text, $m)) {
            foreach (array_filter(explode('&', strval($d['param'] ?? ''))) as $mz) {
                if (!str_starts_with($mz, 'my')) continue;          // buffing THEIR unit adds nothing to my attacks
                $gain = max($gain, $gainFor(SWUBotViewForMz($seat, $mz), intval($m[1])));
            }
        }
    }
    if ($gain <= 0.0 && $d !== null) {
        $parts = explode('|', strval($d['next'] ?? ''));
        if (($parts[0] ?? '') === 'APPLY_PHASE_BUFF') {
            $amount = intval($parts[1] ?? 0);
            foreach (array_filter(explode('&', strval($d['param'] ?? ''))) as $mz) {
                if (!str_starts_with($mz, 'my')) continue;            // a buff on THEIR unit adds nothing to my attacks
                $gain = max($gain, $gainFor(SWUBotViewForMz($seat, $mz), $amount));
            }
        }
    }
    return $gain;
}

// Is the Action's whole effect a "+N/+0 for this phase" power buff? Power only matters to an attack, so such a
// buff is worth nothing unless _SWUBotBuffAttackGain finds a ready unit to spend it. Same two shapes:
//   · still pending → the target prompt's continuation is APPLY_PHASE_BUFF|N|0;
//   · auto-resolved → the only change anywhere is a power rise on my units (same hand, same everything else).
// An HP buff (+N/+N) is NOT power-only: it keeps a unit alive, so it is left to the flat value.
function _SWUBotIsPowerOnlyPhaseBuff(array $before, array $after, array $handBefore): bool {
    $d = $after['decision'] ?? null;
    if ($d !== null) {
        $parts = explode('|', strval($d['next'] ?? ''));
        return ($parts[0] ?? '') === 'APPLY_PHASE_BUFF' && intval($parts[1] ?? 0) > 0 && intval($parts[2] ?? 0) === 0;
    }
    $sig = $after['sig'] ?? null;
    if ($sig === null || ($after['hand'] ?? null) != $handBefore) return false;
    foreach ($before as $k => $v) { if ($k !== 'mine' && ($sig[$k] ?? null) != $v) return false; }
    if (array_keys($sig['mine'] ?? []) != array_keys($before['mine'])) return false;
    $rose = false;
    // Signature index: [cardID, power, remaining, ready, shields, upgrades] (_SWUBotBoardSignature).
    foreach ($before['mine'] as $uid => $row) {
        $now = $sig['mine'][$uid];
        foreach ([0, 2, 3, 4, 5] as $i) { if ($now[$i] != $row[$i]) return false; }
        if (intval($now[1]) < intval($row[1])) return false;
        if (intval($now[1]) > intval($row[1])) $rose = true;
    }
    return $rose;
}

// PROPOSALS 'mullnocast' / 'mullcurve' / 'mullstyle' (all default OFF) — the opening hand. Returns true to
// mulligan, false to keep, or NULL when no mulligan proposal is active (the shipped bot always keeps).
// Costs are PRINTED: at the mulligan there are no resources yet. Round N carries N+1 resources (CR 5.4), so
// "castable by round 2" is cost <= 3. The hand is 6 cards (CR 1.8).
function _SWUBotShouldMulligan(int $seat, string $style): ?bool {
    $costs = [];
    $tags = [];
    foreach (GetHand($seat) as $o) {
        if ($o === null || !empty($o->removed)) continue;
        $cid = strval($o->CardID ?? '');
        $costs[] = intval(CardCost($cid));
        $tags[] = SWUBotCardTags($cid);
    }
    if (empty($costs)) return null;
    // Feature 'foddermull' (p49, BotCreditEngine.php): a Credit-sac hand with no round-1 body goes back.
    if (function_exists('SWUBotFodderMulligan') && SWUBotFodderMulligan($seat)) return true;
    $atMost = fn(int $n) => count(array_filter($costs, fn($c) => $c <= $n));
    $atLeast = fn(int $n) => count(array_filter($costs, fn($c) => $c >= $n));
    if (SWUBotProposalOn('mullnocast')) return $atMost(3) < 2;
    if (SWUBotProposalOn('mullcurve'))  return $atMost(2) === 0 || $atLeast(6) >= 3;
    // PROPOSAL 'mgmull' (default OFF, "@try-mgmull") — owner ruling 2026-09-23 (5), the MATCHUP-dependent keep.
    // All three traced Luke ASH openings were mulligans ("one probably, two definitely") and the bot kept them all.
    //   vs AGGRO:   a curve PLUS a body that blocks — a Sentinel, or a unit that survives their round-2 attack.
    //   vs CONTROL: set aside the two cards you would resource; the remaining four must produce a play in R1-R3.
    // ⚠ The owner also gave a third test (vs MIDRANGE: three castable by round 3, plus a play on curve in R1-2).
    // It is NOT implemented, because at the mulligan the only read of the opponent is their LEADER and the engine
    // has a list of aggro leaders but none of control ones — a midrange opponent is indistinguishable from a
    // control one here. The control test is the milder of the two, so it is what an unknown opponent gets.
    // Round N carries N+1 resources (CR 5.4): R2 = 3, R3 = 4. "Survives their round-2 attack" = 3+ HP.
    if (SWUBotProposalOn('mgmull') && SWUBotStyleRank($style) === 2) {
        $hp = []; $sentinel = [];
        foreach (GetHand($seat) as $o) {
            if ($o === null || !empty($o->removed)) continue;
            $cid = strval($o->CardID ?? '');
            $isUnit = strval(CardType($cid)) === 'Unit';
            $hp[] = $isUnit ? intval(CardHp($cid)) : 0;
            $sentinel[] = $isUnit && _SWUBotHasPrintedSentinel($cid);
        }
        if (function_exists('SWUBotOpponentIsAggroLeader') && SWUBotOpponentIsAggroLeader($seat)) {
            $blocks = false;
            foreach ($costs as $k => $c) { if ($c <= 4 && ($sentinel[$k] || $hp[$k] >= 3)) { $blocks = true; break; } }
            return $atMost(3) < 2 || !$blocks;
        }
        $rest = $costs; rsort($rest); $rest = array_slice($rest, 2);        // the two I would resource are the priciest
        return empty($rest) || min($rest) > 4;                             // nothing castable by round 3
    }
    if (SWUBotProposalOn('mullstyle')) {
        $rank = SWUBotStyleRank($style);
        if ($rank <= 1) return $atMost(2) === 0;                                   // the aggro wing needs an early drop
        $answers = count(array_filter($tags, fn($t) => (bool)array_intersect($t, ['removal', 'wipe'])));
        if ($rank >= 3) return $answers === 0 || $atMost(3) < 2;                   // control needs an answer AND a curve
        return $atMost(3) < 2;                                                     // midrange: just the curve
    }
    // FEATURE 'curvemull' (p38; spec 2026-10-05-swusim-curve-value-design.md §4.3) — the curve-value keep (BotCurveValue.php).
    // LAST, so an explicit '@try-<mulligan proposal>' above still decides when it is switched on.
    if (SWUBotFeatureOn('curvemull')) return _SWUBotCurveMulligan($seat, $style);
    return null;
}

// Which moves the guides favour, for this candidate list (BotGuides.php).
//
// Guide-level bisection ("@no-guide:<name>", BotFeatures.php) is gated HERE because this is the single
// chokepoint: the weight applications at lines ~126 and ~150 and the coverage recording in
// BotHeuristic.php all read this array (directly or via $ctx['_guides']). Default-on — with no variant
// every guide is on and behaviour is unchanged.
//
// Why guides need their own switch: the anti-control bias measured 2026-09-18 leaves ~11 points in the CORE
// stack, which is three separate things — the layer-2 RULES ("@no-rule:<name>"), these GUIDES, and the raw
// fallback weights. 'attackFirst' is weight 6.00 FLAT across all five archetypes, an order of magnitude above
// base (0.60) or kill (1.50), so whenever it fires it decides the action outright for control exactly as
// hard as for aggro. That is a hypothesis, not a finding — this switch is how to test it.
function _SWUBotGuides(array $ctx): array {
    $pick = SWUBotFeatureOn('guide:maxUnits') ? SWUBotAggroMaxUnitsPick($ctx) : null;
    return ['attackFirst' => SWUBotFeatureOn('guide:attackFirst')
                ? array_map(fn($a) => strval($a['cardID'] ?? ''), SWUBotAttackFirstAttacks($ctx)) : [],
            'maxUnits' => $pick === null ? null : strval($pick['cardID'] ?? '')];
}

// The highest-scoring candidate; ties go to the lowest index. Never null for a non-empty list.
function SWUBotFallbackChoose(array $ctx): ?array {
    $ctx['_guides'] = _SWUBotGuides($ctx);
    $best = null; $bestScore = 0.0;
    $keep = !empty($GLOBALS['SWUValueNetOn']); if ($keep) $GLOBALS['SWUBotFallbackScores'] = [];   // @valuenet re-ranks the shortlist: it needs every candidate's heuristic score
    foreach (array_values($ctx['actions']) as $i => $a) {
        $s = SWUBotScoreAction($ctx, $a, $i);
        if ($keep) $GLOBALS['SWUBotFallbackScores'][$i] = $s;
        if ($best === null || $s > $bestScore) { $best = $a; $bestScore = $s; }
    }
    return $best;
}

// ════ 2026-10-15 ASH lever hunt — BUG CLASS (.claude/tmp/ash-levers-20261015/LEVERS.md, step 1). SHIPPED as feature group 'p50' / 'bugfix1'. ════

// The aspect icons a "Disclose_<Icons>_to_…" / "…_or_…" / "…_so_…" prompt asks for, or null for any other prompt (Leia's "Disclose_an_aspect"
// and Ebon Hawk's "Disclose_Heroism_and-or_Villainy" are not this shape). The engine appends "~REQ~…" for the client; the name carries the same.
function _SWUBotDiscloseRequired(string $tip): ?array {
    if (!preg_match('/^Disclose_((?:Vigilance|Command|Aggression|Cunning|Heroism|Villainy)+)_(?:to|or|so)_/', $tip, $m)) return null;
    preg_match_all('/Vigilance|Command|Aggression|Cunning|Heroism|Villainy/', $m[1], $mm);
    return $mm[0];
}

// Any ready enemy unit costing less than $n (Shin Hati's front trigger: exhausting an exhausted unit, or my own, does nothing for me).
function _SWUBotReadyEnemyCostingBelow(int $seat, int $n): bool {
    foreach (SWUBotEnemyUnits($seat) as $e) if ($e['ready'] && intval(CardCost($e['cardID'])) < $n) return true;
    return false;
}
function _SWUBotEnemyEnteredThisPhase(int $seat): bool {
    if (!function_exists('SWUUnitEnteredPlayThisPhase')) return false;
    foreach (SWUBotEnemyUnits($seat) as $e) if (isset($e['obj']) && SWUUnitEnteredPlayThisPhase($e['obj'])) return true;
    return false;
}

// Feature 'plotdud' (p73): what a Plot card's EFFECT is worth on the board right now, in curve-value resources — the board-aware value
// (SWUBotCurveValue) without the Plot keyword's own part, which prices the option to play it later, not what it does. Null = unpriced.
function _SWUBotPlotEffectValue(int $seat, string $cid, array $W): ?float {
    if (!function_exists('SWUBotCurveValue')) return null;
    $r = SWUBotCurveValue($seat, $cid, true, intval(round($W['horizon'] ?? SWU_CURVE_STATIC_HORIZON)), 'paid');
    if ($r === null) return null;
    return floatval($r['value']) - floatval(($r['parts'] ?? [])['plot'] ?? 0.0);
}

// Prompt fixes, scored ahead of the generic decision branches. Null = not one of these prompts.
//   'discloseanswer' (G1-01..04): every free disclose was answered '-' — the index tiebreak lists it first (Condemn's -6/-0 defence declined
//      2,228/2,228, Typho 854, Karis 121, Mina 41; Clan Ordo took its 2). Disclosing costs nothing (the cards stay in hand), so the smallest
//      covering set is taken; a set that does not cover is below '-'.
//   'plotpick' (G2-34): "Play_a_Plot_card_from_your_resources" took the first candidate in 99% of 10,750 decisions — now its play value;
//      a dud stays in the resources (below PASS).
//   'hostileexhaust' (G1-23): Shin Hati exhausted MY unit 39 of 575 times. The front trigger is declined with no ready enemy to exhaust;
//      the deployed "may exhaust" never takes my own unit.
function _SWUBotPromptFixScore(array $ctx, int $seat, string $tip, string $type, string $head, string $c, array $W): ?float {
    if (($es = _SWUBotEnginePromptScore($ctx, $seat, $tip, $type, $head, $c, $W)) !== null) return $es;   // step 3 features (p52)
    if (SWUBotFeatureOn('discloseanswer') && $type === 'MZMULTICHOOSE' && ($req = _SWUBotDiscloseRequired($tip)) !== null) {
        if ($c === '-' || $c === '' || $c === 'PASS') return 0.0;
        $have = []; $n = 0;
        foreach (explode('&', $c) as $mz) {
            if (!preg_match('/^myHand-(\d+)$/', $mz, $hm)) return null;
            $o = GetHand($seat)[intval($hm[1])] ?? null;
            if ($o === null || !empty($o->removed)) continue;
            $have = array_merge($have, SWUCardAspectIcons(strval($o->CardID ?? ''))); $n++;
        }
        if ($n === 0 || !_SWUAspectsCover($have, $req)) return -1.0;
        _SWUBotFired('discloseanswer', $seat);
        return 1.0 - 0.01 * $n;
    }
    if (SWUBotFeatureOn('plotpick') && $tip === 'Play_a_Plot_card_from_your_resources' && preg_match('/^myResources-(\d+)$/', $c, $rm)) {
        $u = strval((GetResources($seat)[intval($rm[1])] ?? null)->CardID ?? '');
        if ($u === '') return -1.0;
        $v = _SWUBotPlayValue($seat, $u, $W, 'resources');
        _SWUBotFired('plotpick', $seat);
        // Feature 'plotdud' (p73, bug report P-29): a non-unit Plot card leaves no body, so its develop × cost floor buys nothing — it is
        // worth only what its effect does to THIS board. Topple the Summit with only my own unit damaged scored +0.15 and was played.
        if (SWUBotFeatureOn('plotdud') && !str_contains(strval(CardType($u)), 'Unit') && ($eff = _SWUBotPlotEffectValue($seat, $u, $W)) !== null
            && $eff <= 0.0) { _SWUBotFired('plotdud', $seat); return -0.1; }
        // PROPOSAL 'flippackage': the window plays the owner's package first (Naboo Royal Starship + Jar Jar on Ahsoka's 6), whatever the
        // single cards score — one at a time by value let two Jar Jars spend 4 and price Naboo Royal Starship out.
        if (SWUBotProposalOn('flippackage') && ($pk = SWUBotAffordableFlipPackage($seat, intval(SWUTotalPaymentCapacity($seat)))) !== null
            && in_array($u, $pk, true)) { _SWUBotFired('flippackage', $seat); return 5.0 + max(0.0, $v); }
        return $v > 0.0 ? 0.01 + $v : -0.1;
    }
    if (SWUBotFeatureOn('hostileexhaust')) {
        if ($type === 'YESNO' && $tip === 'Exhaust_Shin_to_exhaust_a_cheaper_unit?'
            && preg_match('/ASH_016#0\|(\d+)/', implode(' ', array_map('strval', (array)($ctx['following'] ?? []))), $sm)) {
            if ($c === 'YES' && !_SWUBotReadyEnemyCostingBelow($seat, intval($sm[1]))) { _SWUBotFired('hostileexhaust', $seat); return -1.0; }
            return null;
        }
        if ($type === 'MZMAYCHOOSE' && $head === 'ASH_016#1' && preg_match('/^(my|team)/', $c)) { _SWUBotFired('hostileexhaust', $seat); return -1.0; }
    }
    return null;
}

// FEATURE 'nohostiletarget' (p50, G4-07): an unqualified hostile leader/unit Action ("Give a unit -1/-1", "Deal N damage to a unit", "Exhaust a
// unit") with NO enemy unit on the board can only hit my own: Talzin's Force Action put -1/-1 on her own units 115 times (82 in Red), mostly
// after the opponent's wipe. It waits.
function _SWUBotHostileActionNoTarget(int $seat, array $action): bool {
    // FEATURE 'noweaknesstarget' (p55 'selfweakfix', 2026-10-19, Hemlock DV read): HMW_003 Doctor Hemlock's "Action [1 resource, Exhaust]: Give a Weakness token to a unit without a Weakness
    // token on it" is MANDATORY once used: with no enemy able to take the token it lands on my own unit (20 self-gives in 40 plain games vs
    // Mando Colossus, e.g. R1-R2 on my Mandalorian token). It waits while no ENEMY unit is eligible ("without a Weakness token" counts) —
    // unless lever 'nebulashield' wants the token on my own unit (vs hard control known to hold Nebula Ignition).
    if (SWUBotFeatureOn('noweaknesstarget')
        && preg_match('/^\s*Action \[[^\]]*\]:\s*Give a Weakness token to a unit( without a Weakness token on it)?\./mi', _SWUBotActionSourceText($seat, $action), $wm)) {
        if (SWUBotFeatureOn('nebulashield') && function_exists('_SWUBotLvNebulaSeen') && _SWUBotLvNebulaSeen($seat)) return false;   // p56
        foreach (SWUBotEnemyUnits($seat) as $e) {
            if (empty($wm[1]) || !isset($e['obj']) || !function_exists('_SWUUnitHasUpgrade') || !_SWUUnitHasUpgrade($e['obj'], 'HMW_T02')) return false;
        }
        _SWUBotFired('noweaknesstarget', $seat);
        return true;
    }
    if (!SWUBotFeatureOn('nohostiletarget') || !empty(SWUBotEnemyUnits($seat))) return false;
    if (!preg_match('/^\s*Action \[[^\]]*\]:\s*(?:Give a unit -\d+\/-\d+|Deal \d+ damage to a unit\b|Exhaust a unit\b)/mi', _SWUBotActionSourceText($seat, $action))) return false;
    _SWUBotFired('nohostiletarget', $seat);
    return true;
}

// FEATURE 'selfburnguard' (p50, G3-01): a card whose own-base damage would defeat my base is never played — 79 baseline games ended on the
// caster's own Operation Cinder / Boba Fett's Rancor "Deal 5 damage to your base" (54 of them Dedra, 4% of her games). A pass can still win;
// a self-kill never can. Savage Opress's "use the Force … If you don't, deal 9" counts only without the Force.
function SWUBotSelfBurnDamage(int $seat, string $cid): int {
    $t = strval(CardText($cid));
    if (preg_match('/(?:^|\n)\s*(?:When Played:\s*)?Deal (\d+) damage to your base/i', $t, $m)) return intval($m[1]);
    if (preg_match('/When Played[^:\n]*:[^\n]*?use the Force[^\n]*?If you don\'t, deal (\d+) damage to your base/i', $t, $m)
        && !(function_exists('PlayerHasTheForce') && PlayerHasTheForce($seat))) return intval($m[1]);
    return 0;
}
function SWUBotSelfBurnFilter(array $ctx): array {
    if (!SWUBotFeatureOn('selfburnguard') || ($ctx['kind'] ?? '') === 'decision') return $ctx['actions'];
    $seat = intval($ctx['seat']); $hp = SWUBaseRemainingHp($seat);
    $out = [];
    foreach ($ctx['actions'] as $a) {
        if (SWUBotActionKind($a) === 'play' && ($o = _SWUBotHandObject($seat, $a)) !== null && ($d = SWUBotSelfBurnDamage($seat, strval($o->CardID ?? ''))) > 0 && $d >= $hp) {
            _SWUBotFired('selfburnguard', $seat);
            continue;
        }
        $out[] = $a;
    }
    return empty($out) ? $ctx['actions'] : $out;
}

// ════ 2026-10-15 ASH lever hunt — STEP 2 (gradient levers). PROPOSALS, default OFF, one ASH arm each. ════

// FEATURE 'actionbeforeclaim' (p51, G3-03 + G3-04). Control leaders claimed the initiative without using their front Action in 42-79% of
// pre-deploy rounds (Dedra 79%, Avar 55%, Aurra 48%, Krennic 42%; Lando 6%), and Dedra's first action of round 1 was a claim in 983 of 1,352
// games. The claim's score, or null for no change:
//   (a) a worthwhile Action still on offer (leader / unit / base, score > 0) goes first — the claim scores just below it;
//   (b) a control seat (rank >= 3) whose ready front-side leader Action needs an ENEMY target that is not there yet PASSES while the opponent
//       can still act: their next play gives the Action its target, and the claim would end my round with the Action unused.
function _SWUBotClaimWaitsForAction(array $ctx, int $seat): ?float {
    if (!empty($GLOBALS['SWUBotClaimWaitDepth'])) return null;
    $GLOBALS['SWUBotClaimWaitDepth'] = 1;
    try {
        $best = null;
        foreach ($ctx['actions'] as $k => $a) {
            if (!in_array(SWUBotActionKind($a), ['leader-ability', 'unit-action', 'base-epic'], true)) continue;
            $s = SWUBotScoreAction($ctx, $a, $k);
            if ($s > 0.0 && ($best === null || $s > $best)) $best = $s;
        }
    } finally { $GLOBALS['SWUBotClaimWaitDepth'] = 0; }
    if ($best !== null) { _SWUBotFired('actionbeforeclaim', $seat); return $best - 0.01; }
    if (SWUBotRacingRank(strval($ctx['style'] ?? ''), $seat) >= 3 && !_SWUBotOpponentSpent($seat)) {
        foreach (GetLeader($seat) as $l) {
            if ($l === null || !empty($l->removed) || in_array(strval($l->Deployed ?? 'false'), ['true', '1'], true) || !in_array(strval($l->Ready ?? 'false'), ['true', '1'], true)) continue;
            if (preg_match('/^\s*Action \[[^\]]*\]:\s*(?:Choose an enemy unit|Defeat a non-leader unit|If you created a token this phase, exhaust an enemy unit)/mi', strval(CardText(strval($l->CardID ?? ''))))
                && !_SWUBotFind($ctx, fn($a) => SWUBotActionKind($a) === 'leader-ability')) {
                _SWUBotFired('reactivepass', $seat);
                return -0.01;
            }
        }
    }
    return null;
}

// PROPOSAL 'enginedeploy' (G3-05 / G3-06). Every leader deployed in its first legal round (Dedra round 3 in 1,352/1,352 games, Lando R5
// 1,145/1,400). An aggro leader's payoff IS its deployed side; a control leader's engine is its FRONT Action, given up for the rest of the game
// (Dedra: "2 damage or a card" every round for a 2/5). A control seat (rank >= 3) whose undeployed leader has a repeatable front Action keeps it
// home until round SWU_BOT_ENGINE_DEPLOY_ROUND while the opponent's board needs 3+ rounds to kill my base.
const SWU_BOT_ENGINE_DEPLOY_ROUND = 7;
function _SWUBotEngineLeaderStaysHome(array $ctx, int $seat): bool {
    if (!SWUBotProposalOn('enginedeploy') || SWUBotRacingRank(strval($ctx['style'] ?? ''), $seat) < 3 || intval(GetTurnNumber()) >= SWU_BOT_ENGINE_DEPLOY_ROUND) return false;
    $l = GetLeader($seat)[0] ?? null;
    if ($l === null || !preg_match('/^\s*Action \[(?![^\]]*Epic)[^\]]*\]:/mi', strval(CardText(strval($l->CardID ?? ''))))) return false;
    foreach (SWUBotOpponents($seat) as $o) if (SWUBotClock($o, $seat) < 3) return false;
    _SWUBotFired('enginedeploy', $seat);
    return true;
}

// ════ 2026-10-16 ASH lever hunt — STEP 3: deck engines. SHIPPED as feature group 'p52' / 'engines3' (BotFeatures.php). ════
// Each touches only its own leader/card, so they share one run. Evidence per lever: .claude/tmp/ash-levers-20261015/levers-group*.md.

function _SWUBotLeaderFront(int $seat, string $cid): ?object {
    foreach (GetLeader($seat) as $l) {
        if ($l === null || !empty($l->removed) || strval($l->CardID ?? '') !== $cid) continue;
        if (in_array(strval($l->Deployed ?? 'false'), ['true', '1'], true)) return null;
        return $l;
    }
    return null;
}
function _SWUBotHandCards(int $seat): array {
    $out = [];
    foreach (GetHand($seat) as $i => $o) if ($o !== null && empty($o->removed)) $out[$i] = strval($o->CardID ?? '');
    return $out;
}

// ── 'leiadisclose' (G2-01..03) — SEC_004 Leia Organa: the disclosed card decides who may take the Experience ("a unit that doesn't share
// an aspect with the disclosed card"). The pick was the first card in hand: of 652 front Actions 225 gave the token to an ENEMY unit and 257
// to nobody. A card is worth the best FRIENDLY unit it leaves legal (a ready one first); a card that leaves only enemies is below PASS, and
// the Action waits when no hand card feeds a friendly unit.
function _SWUBotLeiaDiscloseValue(int $seat, string $cid): float {
    $icons = SWUCardAspectIcons($cid);
    $best = -1.0;
    foreach (SWUBotUnits($seat) as $u) {
        if (!empty(array_intersect(SWUCardAspectIcons(strval($u['cardID'])), $icons))) continue;
        $best = max($best, 1.0 + 0.1 * intval($u['power']) + (!empty($u['ready']) ? 0.5 : 0.0));
    }
    return $best;
}
function _SWUBotLeiaHasFriendlyRecipient(int $seat): bool {
    foreach (_SWUBotHandCards($seat) as $cid) {
        $icons = SWUCardAspectIcons($cid);
        if (empty(array_intersect($icons, ['Vigilance', 'Command', 'Aggression', 'Cunning', 'Heroism']))) continue;   // not discloseable
        if (_SWUBotLeiaDiscloseValue($seat, $cid) > 0.0) return true;
    }
    return false;
}

// ── 'kyloengine' (G1-16..18) — LOF_001 Kylo Ren: "Discard a card from your hand. If you discarded an upgrade this way, draw a card" and,
// deployed, "Play any number of upgrades from your discard pile on this unit". 298 of 456 discards were NOT upgrades (no draw), and a
// deploy after another play replayed nothing 33 of 36 times. The Action waits with no upgrade in hand; the discard is an upgrade, one Kylo
// can wear first (a downgrade like Condemn is kept to play from hand); the replay never puts a downgrade on Kylo; and the deploy goes first
// while an affordable upgrade waits in the discard.
function _SWUBotKyloHasUpgradeInHand(int $seat): bool {
    foreach (_SWUBotHandCards($seat) as $cid) if (str_contains(strval(CardType($cid)), 'Upgrade')) return true;
    return false;
}
function _SWUBotKyloReplayReady(int $seat): bool {
    if (!SWUBotFeatureOn('kyloengine') || _SWUBotLeaderFront($seat, 'LOF_001') === null) return false;
    $cap = SWUTotalPaymentCapacity($seat);
    foreach (GetDiscard($seat) as $o) {
        if ($o === null || !empty($o->removed)) continue;
        $cid = strval($o->CardID ?? '');
        if (str_contains(strval(CardType($cid)), 'Upgrade') && !SWUBotIsDowngrade($cid) && intval(CardCost($cid)) <= $cap) return true;
    }
    return false;
}

// ── 'talzinforce' (G4-04/05) — Mother Talzin LOF_002 "Action [Exhaust, use the Force]: Give a unit -1/-1". 63-64% of uses killed nothing;
// Talzin's Assassin was cast without the Force 16-36% of the time. A non-killing -1/-1 waits whenever another Force card is in hand OR 2+ wait
// in the deck (Karis's When Defeated fires on the opponent's turn); a "When Played: use the Force" unit without the Force waits while a
// ready Force-unit attack can refill it this phase.
function _SWUBotForceCardsInDeck(int $seat): int {
    $n = 0;
    foreach (GetDeck($seat) as $o) if ($o !== null && empty($o->removed) && _SWUBotNeedsTheForce(strval($o->CardID ?? ''))) $n++;
    return $n;
}
function _SWUBotForceRefillReady(int $seat): bool {
    foreach (SWUBotUnits($seat) as $u) if (!empty($u['ready']) && _SWUBotAttackRefillsForce($seat, $u)) return true;
    return false;
}

// ── 'armorerengine' (G2-05/06) — ASH_230 Improvised Identity ("Action: Search the top 3 … discard it. Then, you may attack with this unit"):
// 382 uses, only 46 followed by an attack — the host had already swung, so Maul, Bendu and Pong Krell were discarded for nothing. The
// Action IS the host's attack: worth W['ability'] + that attack while the host is ready, nothing once it is exhausted, and a plain attack by
// that host waits for it. JTL_028 Nabat Village's opening bottom-3 was the first three cards 100/100: now the three worth least to keep.
function _SWUBotIdentityHost(int $seat, string $mz): ?array {
    if (!SWUBotFeatureOn('armorerengine')) return null;
    $v = SWUBotViewForMz($seat, $mz);
    if ($v === null || !isset($v['obj']) || !function_exists('_SWUUnitHasUpgrade') || !_SWUUnitHasUpgrade($v['obj'], 'ASH_230')) return null;
    return $v;
}
function _SWUBotIdentityAttackValue(array $ctx, array $host, array $W): float {
    $best = 0.0;
    foreach (SWUBotAllowedTargets($ctx, $host) as [$k, $u]) $best = max($best, SWUBotTargetValue($host, $k === 'base' ? null : $u, $W));
    return $W['ability'] + $best;
}

// ── 'chewieline' (G4-27/G3-12/G3-13) — LAW_013 Chewbacca: "Action [1 resource, Exhaust, defeat a friendly resource]: Deal 2 damage to a unit
// and create a Credit token" / "Epic Action [4 resources]: Deploy". Using the Action in rounds 1-2 cut the round-3 deploy from 30% of games to
// 9%. Before the deploy it is used only to kill a unit costing 3+ (2 damage, no Shield); the round the deploy is affordable it goes first.
function _SWUBotChewieActionKills(int $seat): bool {
    foreach (SWUBotEnemyUnits($seat) as $e) {
        if (empty($e['isLeader']) && intval($e['shields']) === 0 && intval($e['remaining']) <= 2 && intval(CardCost($e['cardID'])) >= 3) return true;
    }
    return false;
}
function _SWUBotChewieDeployNow(int $seat): bool {
    return SWUBotFeatureOn('chewieline') && _SWUBotLeaderFront($seat, 'LAW_013') !== null && SWUResourceCount($seat, true) >= 4;
}

// ── 'koskaorder' (G3-15) — ASH_079 Koska Reeves "When Played: If a friendly unit was defeated this phase, create a Mandalorian token" (and with
// a token she is a Sentinel): Krennic played her BEFORE the round's sacrifice 465 times, after it 38. While the Credit Action can still take a
// unit this phase and nothing friendly has died, Koska waits and the Action goes first.
function _SWUBotKoskaWaitsForSac(int $seat, string $cid): bool {
    if (!SWUBotFeatureOn('koskaorder') || $cid !== 'ASH_079' || SWUTeamFlagCount($seat, 'SWU_FRIENDLY_DEFEATED') > 0) return false;
    $l = SWUBotCreditSacLeaderFront($seat);
    return $l !== null && _SWUBotLeaderReady($l) && SWUBotCreditSacPick($seat) !== null;
}
function _SWUBotKoskaCastable(array $ctx, int $seat): bool {
    foreach ($ctx['actions'] as $a) {
        if (SWUBotActionKind($a) !== 'play') continue;
        $o = _SWUBotHandObject($seat, $a);
        if ($o !== null && strval($o->CardID ?? '') === 'ASH_079') return true;
    }
    return false;
}

// ── 'asajjping' (G2-12/13) — JTL_001 Asajj Ventress: "Deal 1 damage to a friendly unit. If you do, deal 1 damage to an enemy unit in the same
// arena." 47% of her Actions (319/678) hit her own unit with no enemy unit in that arena, 34 killed it. The Action waits without a contested
// arena; the friendly pick is a unit in a contested arena that survives the 1.
function _SWUBotContestedArenas(int $seat): array {
    $mine = []; $theirs = [];
    foreach (SWUBotUnits($seat) as $u) $mine[$u['arena']] = true;
    foreach (SWUBotEnemyUnits($seat) as $e) $theirs[$e['arena']] = true;
    return array_keys(array_intersect_key($mine, $theirs));
}

// Step 3 prompt picks, ahead of the generic branches (called from _SWUBotPromptFixScore). Null = not one of these prompts.
function _SWUBotEnginePromptScore(array $ctx, int $seat, string $tip, string $type, string $head, string $c, array $W): ?float {
    if (SWUBotFeatureOn('leiadisclose') && $head === 'SEC_004#0') {
        if (!preg_match('/^myHand-(\d+)$/', $c, $m)) return ($c === 'PASS' || $c === '-') ? 0.0 : null;
        $o = GetHand($seat)[intval($m[1])] ?? null;
        if ($o === null) return null;
        _SWUBotFired('leiadisclose', $seat);
        return _SWUBotLeiaDiscloseValue($seat, strval($o->CardID ?? ''));
    }
    if (SWUBotFeatureOn('kyloengine') && $head === 'LOF_001#0' && preg_match('/^myHand-(\d+)$/', $c, $m)) {
        $o = GetHand($seat)[intval($m[1])] ?? null;
        if ($o === null) return null;
        $cid = strval($o->CardID ?? ''); $keep = 0.01 * SWUBotHandKeepValue($seat, $o, $W);
        _SWUBotFired('kyloengine', $seat);
        if (!str_contains(strval(CardType($cid)), 'Upgrade')) return 0.5 - $keep;
        return (SWUBotIsDowngrade($cid) ? 2.0 : 3.0) - $keep;
    }
    if (SWUBotFeatureOn('kyloengine') && str_starts_with($head, 'LOF_001#1') && preg_match('/^myDiscard-(\d+)$/', $c, $m)) {
        $cid = strval((GetDiscard($seat)[intval($m[1])] ?? null)->CardID ?? '');
        if ($cid === '') return null;
        return SWUBotIsDowngrade($cid) ? -1.0 : 1.0 + 0.1 * intval(CardCost($cid));
    }
    if (SWUBotFeatureOn('armorerengine') && $type === 'MZMULTICHOOSE' && str_starts_with($tip, 'Put_3_cards_from_your_hand_on_the_bottom')) {
        $sum = 0.0;
        foreach (explode('&', $c) as $mz) {
            if (!preg_match('/^myHand-(\d+)$/', $mz, $m) || ($o = GetHand($seat)[intval($m[1])] ?? null) === null) return null;
            $sum += SWUBotHandKeepValue($seat, $o, $W);
        }
        _SWUBotFired('nabatbottom', $seat);
        return 1.0 - 0.001 * $sum;
    }
    if (SWUBotFeatureOn('asajjping') && in_array($head, ['JTL_001#0', 'JTL_001#1'], true) && preg_match('/^(my|team)/', $c)) {
        $v = SWUBotViewForMz($seat, $c);
        if ($v === null) return null;
        $contested = in_array($v['arena'], _SWUBotContestedArenas($seat), true);
        _SWUBotFired('asajjping', $seat);
        return ($contested ? 1.0 : -1.0) + (intval($v['remaining']) > 1 ? 0.5 : -1.0);
    }
    return null;
}

// Step 3 Action gates (called first in _SWUBotAbilityValue). Null = no opinion.
function _SWUBotEngineActionValue(array $ctx, int $seat, array $action, array $W): ?float {
    $text = _SWUBotActionSourceText($seat, $action);
    $kind = SWUBotActionKind($action);
    if ($kind === 'base-epic' && SWUBotFeatureOn('outpostepic') && strval((GetBase($seat)[0] ?? null)->CardID ?? '') === 'LAW_019' && !_SWUBotOutpostEpicWorth($seat)) {
        _SWUBotFired('outpostepic', $seat);
        return -0.5;
    }
    if ($kind === 'leader-ability') {
        if (SWUBotFeatureOn('leiadisclose') && _SWUBotLeaderFront($seat, 'SEC_004') !== null && !_SWUBotLeiaHasFriendlyRecipient($seat)) { _SWUBotFired('leiawait', $seat); return -0.5; }
        if (SWUBotFeatureOn('kyloengine') && _SWUBotLeaderFront($seat, 'LOF_001') !== null && !_SWUBotKyloHasUpgradeInHand($seat)) { _SWUBotFired('kylowait', $seat); return -0.5; }
        if (SWUBotFeatureOn('asajjping') && _SWUBotLeaderFront($seat, 'JTL_001') !== null && empty(_SWUBotContestedArenas($seat))) { _SWUBotFired('asajjwait', $seat); return -0.5; }
        if (SWUBotFeatureOn('chewieline') && _SWUBotLeaderFront($seat, 'LAW_013') !== null && !_SWUBotChewieActionKills($seat)) { _SWUBotFired('chewiewait', $seat); return -0.5; }
    }
    // The Action source text is the HOST's own text, not the gained one: the host carries Improvised Identity and has no Action of its own.
    if ($kind === 'unit-action' && ($host = _SWUBotIdentityHost($seat, SWUBotActionMz($action))) !== null && !preg_match('/(^|\n)\s*Action( \[|:)/', $text)) {
        _SWUBotFired('identityattack', $seat);
        return empty($host['ready']) ? -0.5 : _SWUBotIdentityAttackValue($ctx, $host, $W);
    }
    return null;
}

// ════ 2026-10-17 ASH lever hunt — STEP 4a: hard control + the biggest remaining deck gaps. SHIPPED as feature group 'p53' / 'hardctl4'. ════

// 'landoflipbomb' (G4-16) — LAW_018 Lando: "When Deployed: You may defeat a friendly Credit token. If you do, create 3 Credit tokens." The
// flip round with a banked Credit is 6R + 3C: Bo-Katan (9) was drawn by R4 in 129 Lando Colossus games and cast by R5 in only 28 (17-11 when
// it was). On that round the deploy goes first and every other play waits while a 9-drop it makes castable is in hand.
// Feature 'landolc' (p59, owner 2026-10-20): Lando on Lake Country (JTL_031) goes into the flip with 5R + 3C = 8 for The Mandalorian / Liberty —
// his 1-resource Action first (levers/plan_landolc.php), so the deploy does not jump ahead of it and the bomb bar is 8. Every other base: 9.
function _SWUBotLandoLC(int $seat): bool {
    if (function_exists('SeatCountForGame') && SeatCountForGame() > 2) return false;   // 2-player only (spec)
    return SWUBotFeatureOn('landolc') && strval((GetBase($seat)[0] ?? null)->CardID ?? '') === 'JTL_031';
}
function _SWUBotLandoBombCost(int $seat): int {
    return _SWUBotLandoLC($seat) ? 8 : 9;
}
function _SWUBotLandoBombFlip(array $ctx, int $seat): bool {
    if (!SWUBotFeatureOn('landoflipbomb') || _SWUBotLeaderFront($seat, 'LAW_018') === null) return false;
    if (_SWUBotFind($ctx, fn($a) => SWUBotActionKind($a) === 'deploy') === null) return false;
    if (_SWUBotLandoLC($seat) && _SWUBotFind($ctx, fn($a) => SWUBotActionKind($a) === 'leader-ability') !== null) return false;   // 'landolc': the Action first
    $credits = function_exists('SWUUsableCreditTokenMzIDs') ? count(SWUUsableCreditTokenMzIDs($seat)) : 0;
    if ($credits < 1) return false;
    $after = SWUResourceCount($seat, true) + $credits + 2;
    $bar = _SWUBotLandoBombCost($seat);
    foreach (_SWUBotHandCards($seat) as $cid) if (intval(CardCost($cid)) >= $bar && _SWUBotSeatCost($seat, $cid) <= $after) return true;
    return false;
}

// 'homeonewall' (G3-35) — ASH_065 Home One (8, Sentinel 7/10): Lando Blue vs Vader is real 75% / bot 33% (worst cell, 41 matches), and Home One
// was cast in 10 of 33 sightings there. Against a space-flavoured deck with ships out and no space Sentinel of mine, it is the space wall.
// 'bokatanwipe' rides the same bundle: SEC_051 Bo-Katan's -3/-3 is worth a premium when it kills 2+ enemy units.
function _SWUBotBombPlayBonus(int $seat, string $cid): float {
    if (SWUBotFeatureOn('homeonewall') && $cid === 'ASH_065') {
        $opp = SWUBotOpponent($seat);
        if (in_array('space', SWUBotDeckFlavours($opp), true) && array_filter(SWUBotEnemyUnits($seat), fn($u) => $u['arena'] === 'Space')
            && !array_filter(SWUBotUnits($seat), fn($u) => $u['arena'] === 'Space' && !empty($u['sentinel']))) { _SWUBotFired('homeonewall', $seat); return 2.0; }
    }
    if (SWUBotFeatureOn('landoflipbomb') && $cid === 'SEC_051') {
        $kills = count(array_filter(SWUBotEnemyUnits($seat), fn($u) => empty($u['isLeader']) && intval($u['remaining']) <= 3));
        if ($kills >= 2) { _SWUBotFired('bokatanwipe', $seat); return 2.0; }
    }
    return 0.0;
}

// 'dedratarget' (G3-39) — SEC_010 Dedra's Action: the opponent took the 2 damage 1,237 times (201 kills) and gave the card 941 — they eat 2 on
// a unit that survives it. The pick is a unit where BOTH answers are good for me: one the 2 defeats (lose it or give a card — the lesser of
// the kill and the card); a healthy unit is only a chip.
function _SWUBotDedraTargetScore(int $seat, string $c, int $n, array $W): ?float {
    $v = SWUBotViewForMz($seat, $c);
    if ($v === null) return null;
    _SWUBotFired('dedratarget', $seat);
    if (intval($v['shields']) === 0 && intval($v['remaining']) <= $n) return 1.0 + min(floatval($W['kill']) * SWUBotUnitValue($v), floatval($W['draw'] ?? 1.0));
    return 0.2 + 0.01 * intval($v['power']);
}

// 'outpostepic' (G4-30) — LAW_019 Alliance Outpost's once-per-game Epic Action ([defeat a friendly token]: Experience / Shield / Credit):
// 18 of 63 uses were exact no-ops (a Shield off Han Solo, a Shield back on Han Solo), 30 moved a Shield. It waits unless a token UNIT can be
// spent (a Spy, a Mandalorian) or a token sits on a unit that dies anyway.
function _SWUBotOutpostEpicWorth(int $seat): bool {
    foreach (SWUBotUnits($seat) as $u) {
        if (str_contains(strval(CardType($u['cardID'])), 'Token')) return true;
        if ((intval($u['shields']) > 0 || intval($u['upgrades'] ?? 0) > 0) && SWUBotUnitIsDoomed($u)) return true;
    }
    return false;
}

// ── Feature 'inquisitor' (p82) — SOR_011 Grand Inquisitor ─────────────────────────────────────────────────────────────────────────────
// Front: "Action [Exhaust]: Deal 2 damage to a friendly unit with 3 or less power and ready it." Deployed: "On Attack: You may deal 1 damage to
// another friendly unit with 3 or less power and ready it." Player report 2026-12-18: the bot "is killing off already damaged units, instead of
// using his ability on undamaged units to make them ready … instruct the AI not to use this ability on units that have fewer than 3 HP."
// Three faults, all measured on a built board (.claude/tmp/inquisitor_probe.php):
//   · the Action is a flat W['ability'] (0.40) whatever the targets, so with no attack left to take it beats Pass — even when EVERY target dies;
//   · the tooltip "Deal_2_damage_to_a_friendly_unit…" reads as hostile damage, the target pick was the generic score (the 'mix' board chose a unit
//     that was already READY — 2 damage for nothing — over the exhausted one it could have readied);
//   · nothing priced the kill of my own unit.
// The point of the ability is READYING: an exhausted unit that comes back to attack. So a target is worth its re-attack (W['base'] × attack power);
// a READY unit gains nothing and only takes the damage; and — the owner's rule — a unit with fewer than 3 HP REMAINING is never a target (the 2 damage
// would defeat it; the deployed side's 1 damage is held to the same bar). The Action waits while no friendly unit qualifies; the deployed MAY
// declines (PASS 0 beats a negative pick).
const SWU_BOT_INQUISITOR_MIN_REMAINING_HP = 3;
function _SWUBotInquisitorValue(array $v, int $dmg, array $W): float {
    if (intval($v['remaining']) < SWU_BOT_INQUISITOR_MIN_REMAINING_HP) return -SWU_BOT_NEVER_SAC_COST;
    if (!empty($v['ready'])) return -0.5 - 0.1 * $dmg;                                   // already ready: the damage buys nothing
    return floatval($W['base'] ?? 0.6) * max(0, intval($v['attackPower'])) - 0.05 * $dmg;   // exhausted: the attack it gets back
}
// The front Action is worth taking only when some friendly unit (power 3 or less) is a positive target.
function _SWUBotInquisitorActionPointless(int $seat, array $action, array $W): bool {
    if (!SWUBotFeatureOn('inquisitor')) return false;
    $l = _SWUBotActionLeader($seat, $action);
    if ($l === null || strval($l->CardID ?? '') !== 'SOR_011') return false;
    foreach (SWUBotUnits($seat) as $v) {
        if (intval($v['power']) > 3) continue;
        if (_SWUBotInquisitorValue($v, 2, $W) > 0) return false;
    }
    _SWUBotFired('inquisitor', $seat);
    return true;
}
