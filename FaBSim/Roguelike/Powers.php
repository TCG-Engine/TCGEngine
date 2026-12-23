<?php

function FaBRoguelikePowerCards(int $player): array {
    return array_values(array_filter(GetArena($player), fn($card) =>
        empty($card->removed) && isset(FaBRoguelikeLegacyContent()['powers'][$card->CardID])));
}

function FaBRoguelikePowerCount(int $player, string $id): int {
    return count(array_filter(FaBRoguelikePowerCards($player), fn($card) => $card->CardID === $id));
}

function FaBRoguelikeIsBloodstone(string $id): bool {
    return in_array($id, ['rogue611', 'rogue612', 'rogue613', 'rogue614', 'rogue615', 'rogue616'], true);
}

function FaBRoguelikeEquipPowers(int $player, array $powers): void {
    $copyable = array_values(array_filter($powers, fn($id) => !FaBRoguelikeIsBloodstone($id)
        && !in_array($id, ['rogue604', 'rogue609', 'rogue708'], true)));
    $cypherEquipped = false;
    foreach ($powers as $id) {
        if ($id === 'rogue604') {
            if ($cypherEquipped) continue;
            $cypherEquipped = true;
        }
        if ($id === 'rogue708' && $copyable) $id = $copyable[EngineRandomInt(0, count($copyable) - 1)];
        AddArena($player, CardID: $id, Owner: $player, Controller: $player);
        if ($id === 'rogue609' && intval(GetHealth($player)) <= 10) AddHealth($player, intval(GetHealth($player)) + 5);
    }
}

function FaBRoguelikeRestoreEquipment(int $player): void {
    $occupied = [];
    foreach (GetEquipment($player) as $card) {
        if (empty($card->removed)) $occupied[FaBRoguelikeGearSlot($card->CardID)] = true;
    }
    $weaponHands = 0;
    foreach (GetWeapons($player) as $card) {
        if (empty($card->removed)) $weaponHands += FaBRoguelikeGearSlot($card->CardID) === 'Two hands' ? 2 : 1;
    }
    $options = [];
    foreach (GetGraveyard($player) as $card) {
        if (!empty($card->removed) || !FaBHasType($card, 'Equipment')) continue;
        $slot = FaBRoguelikeGearSlot($card->CardID);
        if ($slot !== '' && !isset($occupied[$slot]) && ($slot !== 'Off-Hand' || $weaponHands < 2)) $options[] = $card->CardID;
    }
    if ($options) AddEquipment($player, CardID: $options[EngineRandomInt(0, count($options) - 1)], Owner: $player, Controller: $player);
}

function FaBRoguelikePowersStartTurn(int $player): void {
    foreach (FaBRoguelikePowerCards($player) as $power) {
        switch ($power->CardID) {
            case 'rogue602':
                FaBRoguelikeRestoreEquipment($player);
                break;
            case 'rogue603':
                AddHand($player, 'crouching_tiger');
                break;
            case 'rogue606':
            case 'rogue610':
                if (FaBHandCount($player)) DecisionQueueController::AddDecision($player, 'CUSTOM', 'FAB_ROGUE_POWER_HAND|' . $power->CardID, 1, '', 1);
                break;
            case 'rogue608':
                if (!FaBChoiceRefs($player, 'Arena', ['base' => 'gold'])) FaBHVYToken($player, 'gold');
                break;
            case 'rogue701':
                $cards = count(FaBChoiceRefs($player, 'Deck')) + count(FaBChoiceRefs($player, 'Graveyard'));
                AddResources($player, intval(GetResources($player)) + intdiv($cards, 10));
                break;
            case 'rogue801':
                $hand = array_values(array_filter(GetHand($player), fn($card) => empty($card->removed)));
                if ($hand) AddHand($player, $hand[EngineRandomInt(0, count($hand) - 1)]->CardID);
                break;
            case 'rogue804':
                $pool = ['rogue601', 'rogue602', 'rogue603', 'rogue605', 'rogue606', 'rogue607', 'rogue608', 'rogue610'];
                AddArena($player, CardID: $pool[EngineRandomInt(0, count($pool) - 1)], Owner: $player, Controller: $player);
                break;
            case 'rogue806':
                $top = array_slice(FaBChoiceRefs($player, 'Deck'), 0, 4);
                $uids = array_map(fn($ref) => intval(FaBIdentityFromMZ($ref)['object']->UniqueID), $top);
                foreach ($uids as $uid) FaBMoveUID($uid, 'Banish', $player);
                if (!FaBChoiceRefs($player, 'Deck')) FaBWTRAddEffect($player, 'ROGUE_BLASMOPHET', 5);
                break;
            case 'rogue807':
                DoDrawCard($player, 1);
                break;
        }
    }
}

function FaBRoguelikeRegisterPowerHandlers(array &$handlers): void {
    $handlers['FAB_ROGUE_POWER_HAND'] = function ($player, $parts, $lastDecision) {
        $refs = FaBChoiceRefs($player, 'Hand');
        if (!$refs) return;
        $bottom = ($parts[0] ?? '') === 'rogue606';
        DecisionQueueController::AddDecision($player, $bottom ? 'MZMAYCHOOSE' : 'MZCHOOSE', implode('&', $refs),
            0, $bottom ? 'Seeker_Knapsack_bottom_a_card' : 'Deck_of_Cards_copy_a_card');
        DecisionQueueController::AddDecision($player, 'CUSTOM', 'FAB_ROGUE_POWER_CHOSEN|' . intval($bottom), 0);
    };
    $handlers['FAB_ROGUE_POWER_CHOSEN'] = function ($player, $parts, $lastDecision) {
        $chosen = FaBIdentityFromMZ((string)$lastDecision);
        if (!$chosen || $chosen['player'] !== intval($player) || $chosen['zone'] !== 'Hand') return;
        if (!empty($parts[0])) {
            FaBMoveUID(intval($chosen['object']->UniqueID), 'Deck', intval($player));
            DoDrawCard($player, 1);
        } else {
            AddDeck($player, $chosen['object']->CardID);
            FaBShuffleDeck($player);
        }
    };
}

function FaBRoguelikePowersEndTurn(int $player): void {
    $count = FaBRoguelikePowerCount($player, 'rogue703');
    for ($i = 0; $i < $count; ++$i) {
        $grave = array_values(array_filter(GetGraveyard($player), fn($card) => empty($card->removed)));
        foreach ($grave as $card) {
            $keep = !FaBHasType($card, 'Equipment') && !FaBWTRIsWeapon($card) && EngineRandomInt(0, 1) === 0;
            FaBMoveUID(intval($card->UniqueID), $keep ? 'Deck' : 'Banish', $player);
        }
        FaBShuffleDeck($player);
    }
}

function FaBRoguelikePowersPlayed(int $player, object $card, string $from): void {
    $attack = FaBWTRIsAttackAction($card);
    $action = FaBHasType($card, 'Action');
    $seed = $from === 'Arsenal' ? FaBRoguelikePowerCount($player, 'rogue706') : 0;
    if ($seed) DoDrawCard($player, $seed);
    if ($attack) {
        for ($i = FaBRoguelikePowerCount($player, 'rogue704'); $i > 0; --$i) AddBanish($player, $card->CardID);
    }
    if (intval(CardPitch($card->CardID)) === 2 && $action && !$attack) {
        $bell = FaBRoguelikePowerCount($player, 'rogue702');
        if ($bell) FaBWTRAddEffect($player, 'NEXT_ATTACK', 2 * $bell);
    }
    if (!$action && !FaBWTRIsWeapon($card)) {
        $tome = FaBRoguelikePowerCount($player, 'rogue607');
        if ($tome) FaBWTRAddEffect($player, 'NEXT_ATTACK', $tome);
    }
}

function FaBRoguelikeAttackPower(int $player, object $attack): int {
    $points = FaBARCEffect($player, 'ROGUE_WHETSTONE') + FaBARCEffect($player, 'ROGUE_BLASMOPHET');
    foreach (FaBLiveSeats() as $seat) {
        if ($seat !== $player && FaBRoguelikeHero($seat) === 'rogue018') ++$points;
    }
    $action = FaBWTRIsAttackAction($attack);
    $bloodstone = false;
    foreach (FaBRoguelikePowerCards($player) as $power) {
        $bloodstone = $bloodstone || FaBRoguelikeIsBloodstone($power->CardID);
        $points += match ($power->CardID) {
            'rogue603' => $attack->CardID === 'crouching_tiger' ? 1 : 0,
            'rogue702' => $action && intval(CardPitch($attack->CardID)) === 2 ? 2 : 0,
            'rogue704' => $action ? max(0, count(FaBChoiceRefs($player, 'Banish', ['base' => FaBWTRBase($attack->CardID)])) - 1) : 0,
            'rogue707' => FaBRoguelikeAttackKeywords($attack),
            'rogue711' => 2 * intdiv(count(FaBChoiceRefs($player, 'Pitch')), 2),
            'rogue802' => $action ? 1 : 0,
            'rogue805' => count(FaBChoiceRefs($player, 'Graveyard', ['type' => 'Equipment'])),
            default => 0,
        };
    }
    if ($bloodstone) {
        $life = intval(GetHealth($player));
        $points += $life === 1 ? 2 : ($life >= 2 && $life <= 5 ? 1 : 0);
    }
    return $points;
}

function FaBRoguelikeMagnifyingGlass(int $player, object $attack, int $netGain): int {
    $copies = FaBRoguelikePowerCount($player, 'rogue705');
    if (!$copies || (FaBWTRIsAttackAction($attack) && FaBCRUCount($player, 'CHOKESLAM'))) return 0;
    // Earthlore Whetstone grants a separate +1 for each draw. Direct buffs,
    // such as Lightning Press, each carry their own power tag on the attack.
    $gains = FaBARCEffect($player, 'ROGUE_WHETSTONE');
    $remaining = $netGain - $gains;
    $suppressed = 0;
    foreach ((array)$attack->TurnEffects as $tag) {
        if (str_starts_with($tag, 'WTR_POWER:')) {
            $amount = intval(substr($tag, 10));
            $remaining -= $amount;
            if ($amount > 0) ++$gains;
        }
        if (str_starts_with($tag, 'CRU_SUPPRESS_POWER:') && FaBWTRIsAttackAction($attack)
            && FaBCRUCount($player, 'SNAG')) {
            $remaining += intval(substr($tag, 19));
            ++$suppressed;
        }
    }
    return $copies * (max(0, $gains - $suppressed) + intval($netGain > 0 && $remaining > 0));
}

function FaBRoguelikeAttackKeywords(object $attack): int {
    $keywords = array_map('strtolower', (array)CardCard_keywords($attack->CardID));
    foreach (['GO_AGAIN' => 'go again', 'DOMINATE' => 'dominate', 'OVERPOWER' => 'overpower'] as $tag => $keyword) {
        if (in_array($tag, (array)($attack->TurnEffects ?? []), true)) $keywords[] = $keyword;
    }
    return $keywords ? count(array_unique($keywords)) : 0;
}

function FaBRoguelikeApplyWard(int $defender, object $attack): void {
    $ward = FaBRoguelikePowerCount($defender, 'rogue709');
    if (!$ward || FaBARCEffect($defender, 'ROGUE_WARD_USED')) return;
    $state = FaBGetState();
    if (($state['attackTarget']['type'] ?? 'HERO') !== 'HERO') return;

    // Copies strengthen a charge without extending its duration. Other acts keep the printed rule.
    if (($state['roguelikeEncounter']['act'] ?? '') === 'savage_lands') {
        $limit = FaBRoguelikeWorldData()['regions']['savage_lands']['act']['wardUsesPerFight'];
        $uses = $state['roguelikeEncounter']['wardUses'][$defender] ?? 0;
        if ($uses >= $limit) return;
        $state['roguelikeEncounter']['wardUses'][$defender] = $uses + 1;
        FaBSetState($state);
        if (function_exists('SetFlashMessage')) {
            $left = $limit - $uses - 1;
            SetFlashMessage("Ward of Protection reduced the attack. Uses left this fight: $left.");
        }
    }
    FaBWTRAddEffect($defender, 'ROGUE_WARD_USED', 1);
    FaBWTRTag($attack, 'WTR_POWER:' . (-2 * $ward));
}

function FaBRoguelikePowersAttack(int $player, object $attack, int $defender): void {
    $ordinal = FaBCRUCount($player, 'ATTACKS');
    $rose = FaBRoguelikePowerCount($player, 'rogue605');
    if ($rose && ($ordinal === 1 || $ordinal === 2)) FaBWTRTag($attack, 'WTR_POWER:' . ($rose * ($ordinal === 1 ? 2 : -2)));
    FaBRoguelikeApplyWard($defender, $attack);
    if (FaBWTRIsAttackAction($attack) && FaBRoguelikePowerCount($player, 'rogue710')) {
        FaBWTRTag($attack, intval(CardCost($attack->CardID)) < 2 ? 'GO_AGAIN' : 'DOMINATE');
    }
}
