<?php
// LEVER 'asajjswap' (theme 'reports', p83). Discord 2026-12-27, HMW_001 Asajj Ventress (leader): "the ability is used very rarely, the bot should
// prioritize using its raid units specifically by swapping them in, to apply a 'restore' effect whenever its base has sustained significant damage".
// "Attack with a unit. For this attack, replace any Raid it has or gains with Restore, or vice versa." The lookahead stops at the attacker prompt (the
// 'lastswing' family), so the Action was the flat W['ability'] 0.40 under every plain attack; the attacker was the first listed.
// A swap is worth that unit's swing with the replaced keyword PLUS what its Restore heals, against the same reading of its plain attack. Restore heals
// whatever it attacks. A healed point is worth the style's own W['heal'], raised once my base is significantly damaged — to 0.9 (above the 0.6 a point of
// base damage earns), and to 1.5 with the base close to defeat (the rates 'healamount' already uses). Lethal and break-lethal are rules and go first.
// ability — her Action (front or deployed) is its best improving swap; with none it waits.   decision — the attacker, then the direction.

const SWU_BOT_ASAJJ_SWAP_RE = '/Action(?: \[[^\]]*\])?: Attack with a unit\. For this attack, replace any Raid it has or gains with Restore, or vice versa/i';
const SWU_BOT_ASAJJ_HEAL_AT = 10;   // damage on my base that counts as "significant"

function _SWUBotAsajjHealRate(int $seat, array $W): float {
    if (SWUBaseRemainingHp($seat) <= SWU_BOT_HEAL_BASE_PRESSURE) return 1.5;
    $dmg = intval((GetBase($seat)[0] ?? null)->Damage ?? 0);
    return $dmg >= SWUBotLeverNum('ASAJJ_HEAL_AT', SWU_BOT_ASAJJ_HEAL_AT) ? max(0.9, floatval($W['heal'])) : floatval($W['heal']);
}
// The swing of $v with $raid / $restore as its keywords, heal included.
function _SWUBotAsajjSwing(array $ctx, int $seat, array $v, int $powerDelta, int $restore, array $W): float {
    $att = $v; $att['attackPower'] = max(0, intval($v['attackPower']) + $powerDelta);
    $best = null;
    foreach (SWUBotAllowedTargets($ctx, $att) as [$k, $u]) { $s = SWUBotTargetValue($att, $k === 'base' ? null : $u, $W); $best = max($best ?? $s, $s); }
    $heal = min($restore, intval((GetBase($seat)[0] ?? null)->Damage ?? 0));
    return ($best ?? 0.0) + _SWUBotAsajjHealRate($seat, $W) * max(0, $heal);
}
// ['value' => the best swapped swing, 'gain' => over the plain attack, 'dir' => 'R2S'|'S2R'], or null: not ready, or no keyword to replace.
function _SWUBotAsajjSwap(array $ctx, int $seat, array $v, array $W): ?array {
    if (empty($v['ready']) || !isset($v['obj'])) return null;
    $raid = intval(GetKeyword_Raid_Value($v['obj'])); $restore = intval(GetKeyword_Restore_Value($v['obj']));
    $plain = _SWUBotAsajjSwing($ctx, $seat, $v, 0, $restore, $W); $best = null;
    foreach ([['R2S', $raid, -$raid, $raid + $restore], ['S2R', $restore, $restore, 0]] as [$dir, $n, $delta, $heals]) {
        if ($n <= 0) continue;
        $s = _SWUBotAsajjSwing($ctx, $seat, $v, $delta, $heals, $W);
        if ($best === null || $s > $best['value']) $best = ['value' => $s, 'gain' => $s - $plain, 'dir' => $dir];
    }
    return $best;
}

SWUBotLeverRegister('reports', 'asajjswap', [
    'ability' => function (array $ctx, int $seat, array $action, array $W): ?float {
        if (!preg_match(SWU_BOT_ASAJJ_SWAP_RE, _SWUBotActionSourceText($seat, $action))) return null;
        // The swap IS that unit's attack, so it carries the attack's own score (guides included) plus what the swap adds.
        $attacks = [];
        foreach ((array)($ctx['actions'] ?? []) as $i => $a) {
            if (SWUBotActionKind($a) === 'attack' && ($v = SWUBotViewForMz($seat, SWUBotActionMz($a))) !== null) $attacks[$v['uid']] = SWUBotScoreAction($ctx, $a, intval($i));
        }
        $best = null;
        foreach (SWUBotUnits($seat) as $v) {
            $s = _SWUBotAsajjSwap($ctx, $seat, $v, $W);
            if ($s === null || $s['gain'] <= 0.0 || !isset($attacks[$v['uid']])) continue;
            $best = max($best ?? -INF, $attacks[$v['uid']] + $s['gain']);
        }
        return $best ?? -0.5;
    },
    'decision' => function (array $ctx, int $seat, string $tip, string $type, string $head, string $c, array $W): ?float {
        if ($head === 'HMW_001#0') {
            $v = SWUBotViewForMz($seat, $c);
            if ($v === null) return null;
            $s = _SWUBotAsajjSwap($ctx, $seat, $v, $W);
            return $s !== null && $s['gain'] > 0.0 ? 100.0 + $s['gain'] : _SWUBotAsajjSwing($ctx, $seat, $v, 0, intval(GetKeyword_Restore_Value($v['obj'])), $W);
        }
        if ($head === 'HMW_001#1' && $type === 'OPTIONCHOOSE') {
            $uid = intval(explode('|', strval(($ctx['following'] ?? [])[0] ?? ''))[1] ?? 0);
            foreach (SWUBotUnits($seat) as $v) {
                if (intval($v['uid']) !== $uid || ($s = _SWUBotAsajjSwap($ctx, $seat, $v, $W)) === null) continue;
                return ($c === 'Replace_Restore_With_Raid') === ($s['dir'] === 'S2R') ? 1.0 : 0.0;
            }
        }
        return null;
    },
]);
