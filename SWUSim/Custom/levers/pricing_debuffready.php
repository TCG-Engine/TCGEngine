<?php
// LEVER 'debuffready' (theme 'pricing'). Bug report P-47 (game 11679, 2026-12-04): P2's Corona Four attacked and its "On Attack: you may give a
// unit -2/-0 for this phase" went on P1's EXHAUSTED Arvel Skeen (4/4) instead of P1's READY General Veers (3/3). The card was fine — the offer
// listed both — the bot priced the two by unit value alone: a power debuff reads as "an enemy unit" because the scorer's amount for it is the HP part
// of "-P/-N" (0 for -2/-0), so none of the chip / ready branches apply, and the bigger body won.
// An EXHAUSTED unit cannot attack again this phase; a READY one can, and the debuff takes power off that attack as well as off its counter-damage. So
// decision — for a POWER debuff ("APPLY_PHASE_DEBUFF|P|N|src", P > 0) a READY enemy unit that can attack is lifted just above the best EXHAUSTED enemy
//            unit on offer when it would otherwise score below it. Lifted, not the exhausted one capped (as readykill does, probe 2026-10-19): a cap
//            would drop both under the base/decline score. Friendly targets, bases, PASS and every other prompt are untouched.

SWUBotLeverRegister('pricing', 'debuffready', [
    'decision' => function (array $ctx, int $seat, string $tip, string $type, string $head, string $c, array $W): ?float {
        if ($head !== 'APPLY_PHASE_DEBUFF' || $c === 'PASS' || str_contains($c, 'Base-') || !SWUBotIsEnemyMz($seat, $c)) return null;
        $p = explode('|', strval(($ctx['following'] ?? [])[0] ?? ''));
        if (intval($p[1] ?? 0) <= 0) return null;   // only a POWER debuff: -0/-N takes HP, which readiness does not change
        $v = SWUBotViewForMz($seat, $c);
        if ($v === null || empty($v['ready']) || intval($v['attackPower']) <= 0) return null;
        $best = null;
        foreach ((array)($ctx['actions'] ?? []) as $a) {
            $mz = strval($a['cardID'] ?? '');
            if ($mz === $c || $mz === 'PASS' || str_contains($mz, 'Base-') || !SWUBotIsEnemyMz($seat, $mz)) continue;
            $x = SWUBotViewForMz($seat, $mz);
            if ($x === null || !empty($x['ready'])) continue;
            $xv = SWUBotUnitValue($x);
            $best = $best === null ? $xv : max($best, $xv);
        }
        if ($best === null) return null;
        return SWUBotUnitValue($v) > $best ? null : $best + 0.01;
    },
]);
