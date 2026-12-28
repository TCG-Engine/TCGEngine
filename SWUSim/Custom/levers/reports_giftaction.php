<?php
// LEVER 'giftaction' (theme 'reports', p83). Discord 2026-12-27, IC27_003 Kylo Ren (leader): "the computer likes to use [his] ability and give my unit
// an experience token when they have no units on board". The card is right ("a unit" is any unit, and the pick is mandatory); USING it was the
// mistake. The 'buffs' refusal ("every candidate is theirs") reads the Action's FIRST prompt, and his is the discard he pays with.
// filter  — an Action that gives "a unit" a token or a "+N/+N for this phase" is taken off the list while no friendly unit is in play. A POWER-ONLY
//           buff (+N/+0, SHD_011 Kylo) also needs a READY friendly unit: on an exhausted one it expires unused.
//           Off the list, not scored low: the value model (Rl/SwuValueNet.php) may re-rank a low score back to the top.
// ability — SHD_011's discard-cost "+N/+0" goes just before the attack it improves, never after it.

const SWU_BOT_GIFT_ACTION_RE = '/(?:^|\n)\s*Action(?: \[[^\]]*\])?: Give (?:a unit \+(\d+)\/\+(\d+)|an? (?:Experience|Shield|Advantage) token to (?:a|another) (?:[\w-]+ )?unit)\b/i';

// ['power' => N, 'hp' => N] for a phase buff, ['power' => null, 'hp' => null] for a token, or null: not such an Action.
function _SWUBotGiftAction(int $seat, array $action): ?array {
    if (!in_array(SWUBotActionKind($action), ['leader-ability', 'unit-action'], true)) return null;
    if (!preg_match(SWU_BOT_GIFT_ACTION_RE, _SWUBotActionSourceText($seat, $action), $m)) return null;
    return isset($m[1]) && $m[1] !== '' ? ['power' => intval($m[1]), 'hp' => intval($m[2])] : ['power' => null, 'hp' => null];
}
// My side's units: mine, and a Team Suns teammate's.
function _SWUBotFriendlySideUnits(int $seat): array {
    $enemies = array_map('intval', SWUBotOpponents($seat)); $out = [];
    foreach (GetLiveSeatsArray() as $s) if (!in_array(intval($s), $enemies, true)) $out = array_merge($out, SWUBotUnits(intval($s)));
    return $out;
}

SWUBotLeverRegister('reports', 'giftaction', [
    'filter' => function (array $actions, array $ctx): ?array {
        $seat = intval($ctx['seat']); $units = null; $out = [];
        foreach ($actions as $a) {
            if (($g = _SWUBotGiftAction($seat, $a)) !== null) {
                $units ??= _SWUBotFriendlySideUnits($seat);
                $powerOnly = $g['power'] !== null && $g['hp'] === 0;
                if (!array_filter($units, fn($v) => !$powerOnly || !empty($v['ready']))) continue;
            }
            $out[] = $a;
        }
        return count($out) === count($actions) ? null : $out;
    },
    'ability' => function (array $ctx, int $seat, array $action, array $W): ?float {
        $g = _SWUBotGiftAction($seat, $action);
        if ($g === null || !$g['power'] || $g['hp'] !== 0) return null;
        if (!preg_match('/Action \[[^\]]*discard a card from your hand/i', _SWUBotActionSourceText($seat, $action))) return null;
        $best = null;
        foreach ((array)($ctx['actions'] ?? []) as $i => $a) {
            if (SWUBotActionKind($a) === 'attack') { $s = SWUBotScoreAction($ctx, $a, intval($i)); if ($s > 0.0) $best = max($best ?? $s, $s); }
        }
        return $best === null ? -0.5 : $best + 0.01;
    },
]);
