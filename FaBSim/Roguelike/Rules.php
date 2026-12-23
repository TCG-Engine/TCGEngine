<?php

require_once __DIR__ . '/Content.php';
require_once __DIR__ . '/Powers.php';

const FAB_ROGUELIKE_DRAW = 5; // FaBSim uses seat IDs 1–4 for winners.

function FaBRoguelikeStalemate(array $state): bool {
    if (empty($state['roguelikeRun']) || $state['window'] !== 'ACTION' || $state['combatOpen']
        || $state['pendingPayment'] !== null || !empty($state['nextTurnEffects'])
        || FaBStackTop() !== null || FaBHasPendingDecision()) return false;

    if (FaBRoguelikeRangerStalemate()) return true;
    if (($state['roguelikeEncounter']['act'] ?? '') === 'savage_lands' && FaBRoguelikeSavageLandsExhausted()) return true;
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

function FaBRoguelikeSavageLandsExhausted(): bool {
    // Prove the repeatable resource ceiling for these loadouts. Unknown cards or
    // persistent effects could create another play, so keep those fights open.
    // Hecklers and Strix can still deal Dusk damage with no cards left.
    $heroes = ['bravo', 'lexi', 'rogue037', 'rogue039', 'rogue040', 'rogue043', 'rogue045', 'rogue048'];
    foreach (FaBLiveSeats() as $seat) {
        if (!in_array(GetHero($seat)[0]->CardID ?? '', $heroes, true) || intval(GetChi($seat)) > 0) return false;
        foreach (['Deck', 'Pitch', 'Banish', 'Soul', 'Temp', 'Inventory'] as $zone) {
            if (FaBChoiceRefs($seat, $zone)) return false;
        }
        if (array_diff(array_column(FaBWTREffects($seat), 'type'), ['NO_GO_AGAIN'])) return false;
        foreach (FaBChoiceRefs($seat, 'Equipment') as $ref) {
            $id = FaBIdentityFromMZ($ref)['object']->CardID;
            if ($id === 'hope_merchants_hood' && !FaBChoiceRefs($seat, 'Hand')) continue;
            if (!in_array($id, ['ironrot_helm', 'ironrot_gauntlet', 'ironrot_legs', 'ironrot_plate',
                'apex_bonebreaker', 'stonewall_impasse', 'seekers_mitts'], true)) return false;
        }
        foreach (FaBChoiceRefs($seat, 'Arena') as $ref) {
            $id = FaBIdentityFromMZ($ref)['object']->CardID;
            if (!in_array($id, ['rogue605', 'rogue701', 'rogue702', 'rogue709'], true)) return false;
        }
        $nextResources = FaBRoguelikePowerCount($seat, 'rogue701') * intdiv(count(FaBChoiceRefs($seat, 'Graveyard')), 10);
        $nextResources = max($nextResources, intval(GetResources($seat)));
        $available = FaBAvailablePitch($seat) - intval(GetResources($seat)) + $nextResources;
        // A defense reaction occupying the only arsenal slot cannot be cleared
        // until someone can attack. Check the opposing seat before declaring a draw.
        $arsenal = FaBChoiceRefs($seat, 'Arsenal');
        $locked = count($arsenal) === 1 && !FaBELEArsenalSpace($seat)
            && FaBIdentityFromMZ($arsenal[0])['object']->CardID === 'fate_foreseen_red';
        foreach (FaBChoiceRefs($seat, 'Weapons') as $ref) {
            $weapon = FaBIdentityFromMZ($ref)['object'];
            if (in_array($weapon->CardID, ['red_liner', 'shiver', 'voltaire_strike_twice', 'death_dealer'], true)
                && ($locked || !FaBChoiceRefs($seat, 'Hand', ['type' => 'Arrow']))) continue;
            if ($weapon->CardID !== 'anothos' || $available >= 3) return false;
        }
        foreach (['Hand', 'Arsenal'] as $zone) foreach (FaBChoiceRefs($seat, $zone) as $ref) {
            $card = FaBIdentityFromMZ($ref)['object'];
            if (FaBHasType($card, 'Attack Reaction') || FaBHasType($card, 'Defense Reaction')) continue;
            $base = FaBWTRBase($card->CardID);
            if ($locked && $zone === 'Hand' && FaBHasType($card, 'Arrow')) continue;
            // Neither a pump nor an empty-deck opt can produce an attack on its own.
            if (in_array($base, ['read_the_glide_path', 'lightning_press'], true)) continue;
            if (!in_array($base, ['crippling_crush', 'debilitate', 'wrecker_romp', 'macho_grande', 'thunk',
                'zealous_belting', 'thunder_quake', 'headstrong_stampede', 'wallop', 'barraging_brawnhide'], true) && !FaBHasType($card, 'Arrow')) return false;
            $excludedUID = $zone === 'Hand' ? intval($card->UniqueID) : 0;
            $budget = FaBAvailablePitch($seat, $excludedUID) - intval(GetResources($seat)) + $nextResources;
            if ($budget >= FaBCardCost($card, $seat)) return false;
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
    global $functional_textData, $functional_text_plainData, $type_textData;
    foreach (FaBRoguelikeLegacyDecks()['encounters'] as $id => [$name, $health, $intellect, $class]) {
        $nameData[$id] = $name;
        $typesData[$id] = [$class, 'Hero'];
        $healthData[$id] = $health;
        $intelligenceData[$id] = $intellect;
    }
    // Campaign availability gates new encounters. Saved matches also load through shared combat endpoints.
    foreach (FaBRoguelikeWorldData()['opponents'] as $id => $opponent) {
        if (!isset($opponent['intellect'])) continue;
        $nameData[$id] = $opponent['name'];
        $typesData[$id] = array_merge($opponent['traits'] ?? [], [$opponent['class'], 'Hero']);
        $healthData[$id] = $opponent['health'];
        $intelligenceData[$id] = $opponent['intellect'];
        if (isset($opponent['rules'])) {
            $functional_textData[$id] = $functional_text_plainData[$id] = $opponent['rules'];
            $type_textData[$id] = implode(' ', $typesData[$id]);
        }
    }
    foreach (['rogue002' => ['Tusk', 2], 'rogue005' => ['Greater Tusk', 3], 'rogue032' => ['Shock and Claw', 2]] as $id => [$name, $power]) {
        $nameData[$id] = $name;
        $typesData[$id] = $id === 'rogue032' ? ['Elemental', 'Draconic', 'Weapon', 'Claw', '2H'] : ['Weapon', 'Horn', '2H'];
        $powerData[$id] = $power;
    }
    foreach (FaBRoguelikeLegacyContent()['powers'] as $id => $power) {
        $nameData[$id] = $power['name'];
        $typesData[$id] = ['Power'];
        $rarityData[$id] = $power['rarity'];
        $functional_textData[$id] = $functional_text_plainData[$id] = $power['text'];
    }
}

function FaBRoguelikeHero(int $player): string {
    $hero = GetHero($player)[0] ?? null;
    if ($hero === null || !str_starts_with($hero->CardID, 'rogue') || HasNoAbilities($hero)) return '';
    return $hero->CardID;
}

function FaBRoguelikeSetup(int $player): void {
    switch (FaBRoguelikeHero($player)) {
        case 'rogue016':
            AddHand($player, 'searing_shot_red');
            break;
        case 'rogue033':
            // A visible, guaranteed chain starter for the ambush.
            AddArsenal($player, CardID: 'head_jab_red', Owner: $player, Controller: $player, FaceDown: 0);
            break;
        case 'rogue037':
            AddArsenal($player, CardID: 'sink_below_red', Owner: $player, Controller: $player, FaceDown: 1);
            break;
        case 'rogue043':
            AddArsenal($player, CardID: 'boulder_trap_yellow', Owner: $player, Controller: $player, FaceDown: 0);
            break;
        case 'rogue040':
            FaBSetObjectCounter(GetHero($player)[0], 'CHARGE', 1);
            break;
        case 'rogue044':
            FaBSetObjectCounter(GetHero($player)[0], 'RUBBLE', 1);
            break;
        case 'rogue048':
            if (!FaBChoiceRefs($player, 'Hand', ['base' => 'cast_bones'])) {
                $ref = FaBChoiceRefs($player, 'Deck', ['base' => 'cast_bones'])[0] ?? '';
                $swap = FaBChoiceRefs($player, 'Hand')[0] ?? '';
                if ($ref !== '' && $swap !== '') {
                    $uid = FaBPENUID($ref);
                    FaBARCToDeck($player, FaBPENUID($swap), false);
                    FaBMoveUID($uid, 'Hand', $player);
                }
            }
            break;
    }
}

function FaBRoguelikeRandomDiscard(int $player, object $discarded): void {
    $hero = GetHero($player)[0]->CardID ?? '';
    if (!in_array($hero, ['rogue042', 'kayo_berserker_runt'], true)) return;
    $ref = FaBChoiceRefs($player, 'Equipment', ['base' => 'hide_tanner'])[0] ?? '';
    if ($ref === '' || HasNoAbilities(FaBIdentityFromMZ($ref)['object']) || FaBHVYOwnedPower($player, $discarded) < 6) return;
    FaBMONDestroy(FaBPENUID($ref));
    FaBHVYToken($player, 'might', 2, $player, false);
}

function FaBRoguelikeIntellectModifier(int $player): int {
    if (FaBRoguelikeHero($player) !== 'rogue037') return 0;
    return -min(2, FaBGetState()['roguelikeEncounter']['oracleTurns'] ?? 0);
}

function FaBRoguelikeSurajOpening(int $player): void {
    // Keep his opening hand size, but supply the attack and spell if he spent either defending.
    $opening = ['destructive_deliberation_red', 'zap_red'];
    foreach ($opening as $card) {
        $hand = array_filter(GetHand($player), fn($object) => is_object($object) && empty($object->removed));
        $heldCounts = array_count_values(array_column($hand, 'CardID'));
        if (isset($heldCounts[$card])) continue;
        $incoming = null;
        foreach (GetDeck($player) as $object) {
            if (is_object($object) && empty($object->removed) && $object->CardID === $card) {
                $incoming = intval($object->UniqueID);
                break;
            }
        }
        if ($incoming === null) continue;
        // Exchange a low-pitch card first so he can still pay for the attack.
        usort($hand, fn($a, $b) => intval(CardPitch($a->CardID)) <=> intval(CardPitch($b->CardID)));
        foreach ($hand as $held) {
            if (in_array($held->CardID, $opening, true) && $heldCounts[$held->CardID] === 1) continue;
            FaBMoveUID(intval($held->UniqueID), 'Deck', $player);
            FaBMoveUID($incoming, 'Hand', $player);
            break;
        }
    }
}

function FaBRoguelikeBoneseerRitual(int $player): void {
    $refs = array_slice(FaBChoiceRefs($player, 'Deck'), 0, 3);
    if (!$refs) return;
    FaBRevealChoices($player, implode('&', $refs));
    $cards = array_map(fn($ref) => FaBIdentityFromMZ($ref)['object'], $refs);
    usort($cards, fn($a, $b) => FaBBotKeepValue($b, $player) <=> FaBBotKeepValue($a, $player));
    FaBMoveUID(intval(array_shift($cards)->UniqueID), 'Hand', $player);
    if (!$cards) return;
    usort($cards, fn($a, $b) => intval(CardPitch($b->CardID)) <=> intval(CardPitch($a->CardID)));
    $pitched = FaBMoveUID(intval(array_shift($cards)->UniqueID), 'Pitch', $player);
    if ($pitched !== null) {
        AddResources($player, intval(GetResources($player)) + FaBMONPitchValue($player, $pitched->CardID), 'PITCH');
        FaBRunSourceMacro('CardPitched', $player, $pitched->CardID, ['mzID' => FaBDTDSource(intval($pitched->UniqueID))]);
    }
    if ($cards) FaBARCToDeck($player, intval($cards[0]->UniqueID), false);
}

function FaBRoguelikeCost(int $player, string $cardID, bool $ability): int {
    $turnPlayer = intval(GetTurnPlayer());
    $cost = $turnPlayer !== $player && FaBRoguelikeHero($turnPlayer) === 'rogue024' ? 1 : 0;
    if ($ability) return $cost - FaBRoguelikePowerCount($player, 'rogue803');
    return $cost - intval(FaBRoguelikeHero($player) === 'rogue030' && FaBWTRBase($cardID) === 'pummel');
}

function FaBRoguelikeStartTurn(int $player): void {
    $opponent = FaBDefaultDefender($player);
    if (in_array(FaBRoguelikeHero($player), ['rogue033', 'rogue034'], true)) {
        $state = FaBGetState();
        $turn = ($state['roguelikeEncounter']['duskTurn'] ?? 0) + 1;
        $state['roguelikeEncounter']['duskTurn'] = $turn;
        FaBSetState($state);
        FaBSetObjectCounter(GetHero($player)[0], 'DUSK', min(6, $turn));
        if ($turn >= 6 && FaBSeatIsLive($opponent)) {
            DoDamage($player, FaBChoiceRefs($player, 'Hero')[0], $opponent, 1, 'GENERIC');
            if (!FaBSeatIsLive($opponent)) return;
        }
    }
    if (FaBRoguelikeHero($opponent) === 'rogue040') {
        $turns = FaBGetState()['roguelikeEncounter']['stampedeTurns'] ?? 0;
        FaBSetObjectCounter(GetHero($opponent)[0], 'CHARGE',
            $turns % 2 === 0 || intval(GetHealth($opponent)) <= 12 ? 1 : 0);
    }
    switch (FaBRoguelikeHero($player)) {
        case 'rogue041':
            if (!FaBChoiceRefs($player, 'Hand') && !FaBChoiceRefs($player, 'Deck')
                && !FaBChoiceRefs($player, 'Arsenal') && !FaBChoiceRefs($player, 'Pitch')) {
                if (function_exists('SetFlashMessage')) SetFlashMessage('The exhausted Scarbit Pair flees into the brush.');
                TriggerGameOver($player);
            }
            break;
        case 'rogue036':
            FaBRoguelikeBoneseerRitual($player);
            break;
        case 'rogue037':
            $state = FaBGetState();
            $turns = ($state['roguelikeEncounter']['oracleTurns'] ?? 0) + 1;
            $state['roguelikeEncounter']['oracleTurns'] = $turns;
            FaBSetState($state);
            if ($turns === 1) FaBRoguelikeSurajOpening($player);
            if ($turns <= 2 && function_exists('SetFlashMessage')) {
                SetFlashMessage('Suraj will draw up to ' . (5 - $turns) . ' cards at the end of this turn.');
            }
            break;
        case 'rogue038':
            AddHand($player, 'gore_belching_red');
            break;
        case 'rogue043':
            $state = FaBGetState();
            $turns = ($state['roguelikeEncounter']['wranglerTurns'] ?? 0) + 1;
            $state['roguelikeEncounter']['wranglerTurns'] = $turns;
            FaBSetState($state);
            if ($turns === 2) {
                $trap = FaBChoiceRefs($player, 'Arsenal', ['base' => 'boulder_trap'])[0] ?? '';
                if ($trap !== '') FaBMoveUID(FaBPENUID($trap), 'Graveyard', $player);
            }
            break;
        case 'rogue040':
            $state = FaBGetState();
            $turns = ($state['roguelikeEncounter']['stampedeTurns'] ?? 0) + 1;
            $charging = $turns % 2 === 1 || intval(GetHealth($player)) <= 12;
            $interrupted = !empty($state['roguelikeEncounter']['stampedeInterrupted']);
            $state['roguelikeEncounter']['stampedeTurns'] = $turns;
            $state['roguelikeEncounter']['stampedeCharged'] = $charging && !$interrupted;
            unset($state['roguelikeEncounter']['stampedeInterrupted']);
            FaBSetState($state);
            FaBSetObjectCounter(GetHero($player)[0], 'CHARGE', !$charging ? 1 : ($interrupted ? 2 : 3));
            if (function_exists('SetFlashMessage')) {
                SetFlashMessage(match (true) {
                    !$charging => 'The Stampede Alpha prepares its next charge. Hit it on your turn to stop the bonus.',
                    $interrupted => 'Your hit broke the Stampede Alpha’s charge.',
                    default => 'The Stampede Alpha charges. Its first attack gets +3 power.',
                });
            }
            break;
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
    if (FaBCRUCount($player, 'ATTACKS') === 1) {
        if ($hero === 'rogue041' && intval(GetHealth($player)) > 6) FaBWTRTag($attack, 'WTR_POWER:1');
        if ($hero === 'rogue034' && empty($encounter['strixScattered'])) {
            if (empty($encounter['strixAttacked'])) {
                $state['roguelikeEncounter']['strixAttacked'] = true;
                FaBSetState($state);
            }
            FaBWTRTag($attack, 'WTR_POWER:1');
        }
        if ($hero === 'rogue037' && ($encounter['oracleTurns'] ?? 0) === 1) FaBWTRTag($attack, 'GO_AGAIN');
        if ($hero === 'rogue040') {
            if (!empty($encounter['stampedeCharged'])) FaBWTRTag($attack, 'WTR_POWER:3');
            FaBSetObjectCounter(GetHero($player)[0], 'CHARGE', 0);
        }
        if ($hero === 'rogue047' && !FaBHasKeyword($attack, 'Wager') && FaBFaiHeroHit()) {
            FaBHVYWager($player, intval($attack->UniqueID), intval($state['defender']), ['vigor']);
        }
    }
    if (($encounter['act'] ?? '') === 'savage_lands') {
        if ($hero === 'rogue046' && $attack->CardID === 'mandible_claw' && FaBCRUCount($player, 'ATTACKS') > 1) {
            FaBWTRTag($attack, 'WTR_POWER:1');
        }
        if ($hero === 'rogue033' && FaBCRUCount($player, 'ATTACKS') === 2 && empty($encounter['raiderRearmed'])) {
            $state['roguelikeEncounter']['raiderRearmed'] = true;
            FaBSetState($state);
            FaBWTRTag($attack, 'ROGUE_BLOODROT');
            FaBWTRTag($attack, 'WTR_POWER:1');
            if (function_exists('SetFlashMessage')) SetFlashMessage('Ambush! The raider’s second attack carries the last dose of Bloodrot.');
        }
        if (in_array($hero, ['rogue001', 'rogue004', 'rogue033'], true) && empty($encounter['opened'])) {
            $state['roguelikeEncounter']['opened'] = true;
            FaBSetState($state);
            if ($hero === 'rogue033') {
                FaBWTRTag($attack, 'ROGUE_BLOODROT');
                FaBWTRTag($attack, 'WTR_POWER:1');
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
    $state = FaBGetState();
    if ($hero === 'rogue041' && $amount >= 2 && FaBFaiHeroHit() && FaBCRUCount($player, 'ATTACKS') === 1
        && ($state['roguelikeEncounter']['scarbitTurn'] ?? -1) !== intval(GetTurnNumber())) {
        $state['roguelikeEncounter']['scarbitTurn'] = intval(GetTurnNumber());
        FaBSetState($state);
        FaBWTRTag($attack, 'GO_AGAIN');
        AddHand($player, 'wounding_blow_blue');
    }
    if ($hero === 'rogue038' && ($state['roguelikeEncounter']['belcherHitTurn'] ?? -1) !== intval(GetTurnNumber())) {
        $state['roguelikeEncounter']['belcherHitTurn'] = intval(GetTurnNumber());
        FaBSetState($state);
        FaBWTRTag($attack, 'GO_AGAIN');
    }
    $defender = intval($state['defender']);
    if (FaBFaiHeroHit() && $defender !== $player && FaBRoguelikeHero($defender) === 'rogue040') {
        $state['roguelikeEncounter']['stampedeInterrupted'] = true;
        FaBSetState($state);
        if (($state['roguelikeEncounter']['stampedeTurns'] ?? 0) % 2 === 0 || intval(GetHealth($defender)) <= 12) {
            FaBSetObjectCounter(GetHero($defender)[0], 'CHARGE', 2);
        }
    }
    if (FaBFaiHeroHit() && $defender !== $player && FaBRoguelikeHero($defender) === 'rogue034'
        && !empty($state['roguelikeEncounter']['strixAttacked']) && empty($state['roguelikeEncounter']['strixScattered'])) {
        FaBCRUAdd($player, 'STRIX_HITS');
        if (FaBCRUCount($player, 'STRIX_HITS') >= 3) FaBRoguelikeScatter($defender);
    }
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

function FaBRoguelikeRockslide(int $player, ?object $caller): void {
    if ($caller === null) return;
    $rubble = intval(FaBObjectCounters($caller)['RUBBLE'] ?? 0) + 1;
    FaBSetObjectCounter($caller, 'RUBBLE', $rubble >= 3 ? 0 : $rubble);
    if ($rubble >= 3) {
        $defender = FaBDefaultDefender($player);
        if (FaBSeatIsLive($defender)) {
            DoDamage($player, FaBChoiceRefs($player, 'Hero')[0], $defender, 2, 'GENERIC');
            if (function_exists('SetFlashMessage')) SetFlashMessage('Avalanche! The falling rocks deal 2 damage.');
        }
    } elseif (function_exists('SetFlashMessage')) {
        SetFlashMessage("Rockslide adds 1 Rubble ($rubble/3).");
    }
}

function FaBRoguelikeChainLinkResolved(int $player, array $state): void {
    if (FaBRoguelikeHero($player) === 'rogue039' && FaBCRUCount($player, 'ATTACKS') === 1
        && $state['attackPower'] > 0 && $state['defenseValue'] >= $state['attackPower']) {
        FaBSUPCrowd($player, false);
    }
}

function FaBRoguelikeBoo(int $player): void {
    if (FaBRoguelikeHero($player) === 'rogue039' && !FaBSEAHeroCreationBlocked($player)) {
        FaBHVYToken($player, 'vigor', 1, $player, false);
    }
}

function FaBRoguelikeScatter(int $target): void {
    $state = FaBGetState();
    $state['roguelikeEncounter']['strixScattered'] = true;
    FaBSetState($state);
    FaBWTRAddEffect($target, 'NO_GO_AGAIN');
    if (function_exists('SetFlashMessage')) SetFlashMessage('The strix scatter and lose go again.');
}

function FaBRoguelikeDamage(int $target, int $amount): void {
    if (!FaBSeatIsLive($target)) return;
    switch (FaBRoguelikeHero($target)) {
        case 'rogue034':
            $state = FaBGetState();
            if ($amount >= 4 && !empty($state['roguelikeEncounter']['strixAttacked']) && empty($state['roguelikeEncounter']['strixScattered'])) {
                FaBRoguelikeScatter($target);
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
