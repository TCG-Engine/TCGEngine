<?php

require_once __DIR__ . '/Content.php';
require_once __DIR__ . '/Powers.php';

const FAB_ROGUELIKE_DRAW = 5; // FaBSim uses seat IDs 1–4 for winners.

function FaBRoguelikeStalemate(array $state): bool {
    if (empty($state['roguelikeRun']) || $state['window'] !== 'ACTION' || $state['combatOpen']
        || $state['pendingPayment'] !== null || !empty($state['nextTurnEffects'])
        || FaBStackTop() !== null || FaBHasPendingDecision()) return false;

    if (FaBRoguelikeRangerStalemate()) return true;
    foreach (FaBLiveSeats() as $seat) {
        if (intval(GetResources($seat)) > 0 || intval(GetChi($seat)) > 0 || FaBWTREffects($seat)) return false;
        foreach (['Hand', 'Deck', 'Arsenal', 'Pitch', 'Banish', 'Soul', 'Temp', 'Inventory'] as $zone) {
            if (FaBChoiceRefs($seat, $zone)) return false;
        }
        // Prove exhaustion only for sources whose remaining abilities are known
        // to need cards or resources. Other sources may make next turn playable.
        foreach (['Hero' => ['fai', 'rogue014'], 'Weapons' => ['searing_emberblade'],
            'Equipment' => ['ironrot_plate'], 'Arena' => ['rogue606']] as $zone => $inertCards) {
            foreach (FaBChoiceRefs($seat, $zone) as $ref) {
                if (!in_array(FaBIdentityFromMZ($ref)['object']->CardID, $inertCards, true)) return false;
            }
        }
    }
    return true;
}

function FaBRoguelikeRangerStalemate(): bool {
    if ((GetHero(1)[0]->CardID ?? '') !== 'lexi' || FaBRoguelikeHero(2) !== 'rogue016') return false;
    $arsenal = FaBChoiceRefs(1, 'Arsenal');
    if (count($arsenal) !== 1 || !FaBHasType(FaBIdentityFromMZ($arsenal[0])['object'], 'Defense Reaction')
        || FaBELEArsenalSpace(1)) return false;

    $support = ['weave_lightning', 'over_flex', 'read_the_glide_path', 'electrify', 'lightning_press',
        'release_the_tension', 'take_aim', 'ice_quake'];
    foreach ([1, 2] as $seat) {
        $permanents = ['Weapons' => $seat === 1 ? ['voltaire_strike_twice', 'death_dealer'] : ['red_liner'],
            'Equipment' => ['ironrot_plate'], 'Arena' => ['rogue701', 'rogue705', 'rogue807']];
        foreach ($permanents as $zone => $inertCards) {
            foreach (FaBChoiceRefs($seat, $zone) as $ref) {
                if (!in_array(FaBIdentityFromMZ($ref)['object']->CardID, $inertCards, true)) return false;
            }
        }
        $zones = ['Hand', 'Deck', 'Pitch', 'Banish', 'Soul', 'Temp', 'Inventory'];
        if ($seat === 2) $zones[] = 'Arsenal';
        foreach ($zones as $zone) {
            foreach (FaBChoiceRefs($seat, $zone) as $ref) {
                $card = FaBIdentityFromMZ($ref)['object'];
                if ($seat === 1 && $zone !== 'Banish' && FaBHasType($card, 'Arrow')) continue;
                if (!in_array(FaBWTRBase($card->CardID), $support, true)) return false;
            }
        }
    }
    return true;
}

// Encounter-only card definitions live outside the constructed deck catalog.
function FaBRoguelikeRegisterCards(): void {
    global $nameData, $typesData, $healthData, $intelligenceData, $powerData, $rarityData;
    foreach (FaBRoguelikeLegacyDecks()['encounters'] as $id => [$name, $health, $intellect, $class]) {
        $nameData[$id] = $name;
        $typesData[$id] = [$class, 'Hero'];
        $healthData[$id] = $health;
        $intelligenceData[$id] = $intellect;
    }
    if (FaBRoguelikeContentPack1Enabled()) {
        foreach (FaBRoguelikeWorldData()['opponents'] as $id => $opponent) {
            if (!isset($opponent['intellect'])) continue;
            $nameData[$id] = $opponent['name'];
            $typesData[$id] = [$opponent['class'], 'Hero'];
            $healthData[$id] = $opponent['health'];
            $intelligenceData[$id] = $opponent['intellect'];
        }
    }
    foreach (['rogue002' => ['Tusk', 2], 'rogue005' => ['Greater Tusk', 4], 'rogue032' => ['Shock and Claw', 2]] as $id => [$name, $power]) {
        $nameData[$id] = $name;
        $typesData[$id] = $id === 'rogue032' ? ['Elemental', 'Draconic', 'Weapon', 'Claw', '2H'] : ['Weapon', 'Horn', '2H'];
        $powerData[$id] = $power;
    }
    foreach (FaBRoguelikeLegacyContent()['powers'] as $id => $power) {
        $nameData[$id] = $power['name'];
        $typesData[$id] = ['Power'];
        $rarityData[$id] = $power['rarity'];
    }
}

function FaBRoguelikeHero(int $player): string {
    $hero = GetHero($player)[0] ?? null;
    if ($hero === null || !str_starts_with($hero->CardID, 'rogue') || HasNoAbilities($hero)) return '';
    return $hero->CardID;
}

function FaBRoguelikeSetup(int $player): void {
    if (FaBRoguelikeHero($player) === 'rogue016') AddHand($player, 'searing_shot_red');
}

function FaBRoguelikeCost(int $player, string $cardID, bool $ability): int {
    $turnPlayer = intval(GetTurnPlayer());
    $cost = $turnPlayer !== $player && FaBRoguelikeHero($turnPlayer) === 'rogue024' ? 1 : 0;
    if ($ability) return $cost - FaBRoguelikePowerCount($player, 'rogue803');
    return $cost - intval(FaBRoguelikeHero($player) === 'rogue030' && FaBWTRBase($cardID) === 'pummel');
}

function FaBRoguelikeStartTurn(int $player): void {
    $opponent = FaBDefaultDefender($player);
    switch (FaBRoguelikeHero($player)) {
        case 'rogue034':
            if (!empty(FaBGetState()['roguelikeEncounter']['strixScattered'])) FaBWTRAddEffect($player, 'NO_GO_AGAIN');
            break;
        case 'rogue035':
            $state = FaBGetState();
            $state['roguelikeEncounter']['rekvasTurns'] = ($state['roguelikeEncounter']['rekvasTurns'] ?? 0) + 1;
            FaBSetState($state);
            if ($state['roguelikeEncounter']['rekvasTurns'] % 2 === 0 && function_exists('SetFlashMessage')) {
                SetFlashMessage('The Rek’vas flares its hood. Its first attack is venomous.');
            }
            break;
        case 'rogue018':
            FaBHVYToken($player, 'embodiment_of_earth');
            break;
        case 'rogue010':
            FaBHVYToken($player, 'runechant', 2);
            break;
        case 'rogue015':
            AddHand($player, 'crouching_tiger');
            break;
        case 'rogue017':
            AddHand($player, 'gorganian_tome');
            DoDrawCard($player, 1);
            break;
        case 'rogue021':
            AddHand($player, 'smash_with_big_tree_red');
            AddResources($player, intval(GetResources($player)) + 2);
            break;
        case 'rogue022':
            AddHealth($player, intval(GetHealth($player)) + FaBMONBloodDebt($opponent));
            AddBanish($opponent, 'ghostly_visit_red');
            break;
        case 'rogue028':
            FaBHVYToken($player, 'spectral_shield');
            break;
    }
}

function FaBRoguelikePlayed(int $player, object $card): void {
    $hero = FaBRoguelikeHero($player);
    if ($hero === 'rogue025') AddResources($player, intval(GetResources($player)) + 1);
    if ($hero === 'rogue031' && FaBELEElement($card, 'Lightning')) AddActionPoints($player, intval(GetActionPoints($player)) + 1);
    if (FaBRoguelikeHero(FaBDefaultDefender($player)) === 'rogue026' && !FaBWTRIsWeapon($card) && !FaBHasType($card, 'Equipment')) {
        FaBHVYToken($player, 'gold', max(1, intval(CardCost($card->CardID))));
    }
}

function FaBRoguelikeAttack(int $player, object $attack): void {
    $hero = FaBRoguelikeHero($player);
    $state = FaBGetState();
    $encounter = $state['roguelikeEncounter'] ?? [];
    if (($encounter['act'] ?? '') === 'savage_lands') {
        if (in_array($hero, ['rogue004', 'rogue033'], true) && empty($encounter['opened'])) {
            $state['roguelikeEncounter']['opened'] = true;
            FaBSetState($state);
            if ($hero === 'rogue033') {
                FaBWTRTag($attack, 'ROGUE_BLOODROT');
                if (function_exists('SetFlashMessage')) SetFlashMessage('The raider’s opening attack carries Bloodrot.');
            } elseif (!empty($encounter['washedScent'])) {
                FaBWTRTag($attack, 'WTR_POWER:-2');
            }
        }
        if ($hero === 'rogue035' && ($encounter['rekvasTurns'] ?? 1) % 2 === 0 && FaBCRUCount($player, 'ATTACKS') === 1) {
            FaBWTRTag($attack, 'ROGUE_BLOODROT');
        }
    }
    if ($hero === 'rogue018' || ($hero === 'rogue008' && FaBCRUCount($player, 'ATTACKS') === 2)) {
        FaBWTRTag($attack, 'WTR_POWER:1');
    }
    if (in_array($hero, ['rogue003', 'rogue017'], true) && FaBWTRIsAttackAction($attack)) {
        if ($hero === 'rogue017') AddDeck($player, $attack->CardID);
        $deck = &GetDeck($player);
        EngineShuffle($deck);
    }
}

function FaBRoguelikeHit(int $player, string $source, object $attack, int $amount): void {
    $hero = FaBRoguelikeHero($player);
    if ($hero === 'rogue016' && FaBWTRIsAttackAction($attack)) {
        AddDeck($player, 'searing_shot_red');
        $deck = &GetDeck($player);
        array_unshift($deck, array_pop($deck));
        foreach ($deck as $index => $object) $object->mzIndex = $index;
    }
    if ($hero === 'rogue019') {
        $choices = match (FaBWTRBase($attack->CardID)) {
            'soulbead_strike' => ['crane_dance_red', 'crane_dance_yellow', 'crane_dance_blue'],
            'crane_dance' => ['find_center_blue', 'herons_flight_red'],
            default => [],
        };
        if ($choices) AddHand($player, $choices[EngineRandomInt(0, count($choices) - 1)]);
    }
    if (!FaBFaiHeroHit()) return;
    if (in_array('ROGUE_BLOODROT', (array)$attack->TurnEffects, true)) {
        FaBHVYToken(FaBDefaultDefender($player), 'bloodrot_pox', 1, null, null, false, $player);
    }
    if ($hero === 'rogue024') DoDamage($player, $source, intval(FaBGetState()['defender']), 1, 'GENERIC');
    if ($hero === 'rogue028') FaBHVYToken($player, 'spectral_shield', 2);
    if ($hero === 'rogue023' && $amount >= 4) FaBWTRCreateArena($player, 'towering_titan_blue');
    if ($hero === 'rogue029' && FaBWTRIsWeapon($attack)) {
        $weapon = FaBFindUID(intval(FaBObjectCounters($attack)['WEAPON_UID'] ?? 0))['object'] ?? null;
        if ($weapon !== null) FaBSetObjectCounter($weapon, 'POWER', (FaBPowerCounters($weapon) + 1) * ($amount >= 4 ? 2 : 1));
    }
}

function FaBRoguelikeDamage(int $target, int $amount): void {
    if (!FaBSeatIsLive($target)) return;
    switch (FaBRoguelikeHero($target)) {
        case 'rogue034':
            $state = FaBGetState();
            if ($amount >= 4 && empty($state['roguelikeEncounter']['strixScattered'])) {
                $state['roguelikeEncounter']['strixScattered'] = true;
                FaBSetState($state);
                FaBWTRAddEffect($target, 'NO_GO_AGAIN');
                if (function_exists('SetFlashMessage')) SetFlashMessage('The strix scatter and lose go again.');
            }
            break;
        case 'rogue015':
            $colors = ['red', 'yellow', 'blue'];
            for ($i = 0; $i < $amount; ++$i) AddHand($target, 'nimblism_' . $colors[EngineRandomInt(0, 2)]);
            break;
        case 'rogue019':
            for ($i = 0; $i < 4; ++$i) {
                $zen = FaBHVYToken($target, 'zen_state');
                if ($zen !== null) FaBSetObjectCounter($zen, 'BALANCE', 0);
            }
            break;
    }
}
