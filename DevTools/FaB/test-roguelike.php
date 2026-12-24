<?php

// Run from the repository root with php DevTools/FaB/test-roguelike.php.
$root = dirname(__DIR__, 2);
$fab = $root . '/FaBSim/';
require $fab . 'GeneratedCode/GeneratedCardDictionaries.php';
require $fab . 'GamestateParser.php';
require $fab . 'ZoneAccessors.php';
require $fab . 'ZoneClasses.php';
require_once $root . '/Core/CoreZoneModifiers.php';

function checkRoguelike(bool $condition, string $message): void {
    if (!$condition) throw new RuntimeException($message);
}

FaBRoguelikeRegisterCards();
$content = FaBRoguelikeContent();
checkRoguelike($content['rounds'][6]['rogue008']['health'] === 20, 'Ira should start at 20 life');
$runId = str_repeat('1', 32);
$suite = 0;

if (!FaBRoguelikeContentPack1Enabled()) {
    // The shared combat endpoint can load a regional match without the Adventure page's flag.
    InitializeGamestate();
    SetSeatOrder('12');
    SetLiveSeats('12');
    SetTurnPlayer(2);
    SetTurnNumber(2);
    SetCurrentPhase('MAIN');
    AddHero(1, CardID: 'bravo', Owner: 1, Controller: 1);
    AddHero(2, CardID: 'rogue042', Owner: 2, Controller: 2);
    AddHealth(1, 18);
    AddHealth(2, 13);
    FaBSetState(FaBGetState() + ['roguelikeRun' => $runId, 'roguelikeEncounter' => ['act' => 'savage_lands']]);
    foreach (array_fill(0, 4, 'pack_call_blue') as $card) AddDeck(2, $card);
    FaBFinishEndTurn(2);
    checkRoguelike(FaBHandCount(2) === 3 && count(FaBChoiceRefs(2, 'Deck')) === 1,
        'The Hide Tanner failed to refill in a saved match without the content pack flag');

    foreach (['kano' => 'aether_apprentice', 'dash' => 'workshop_tinkerer'] as $hero => $background) {
        try {
            FaBRoguelikeEncounter(['runId' => $runId, 'hero' => $hero, 'background' => $background,
                'opponent' => 'rogue020', 'round' => 0, 'deck' => [], 'gear' => [], 'powers' => [], 'health' => 20]);
            throw new RuntimeException("$hero encounter accepted with Content Pack 1 disabled");
        } catch (InvalidArgumentException $e) {
            checkRoguelike($e->getMessage() === 'Invalid encounter setup.', "Unexpected $hero encounter rejection");
        }
    }
}

foreach ($content['heroes'] as $hero => $heroData) {
    foreach ($heroData['rewards'] as $card) checkRoguelike(CardName($card) !== null, "Unknown reward $card");
    foreach ($heroData['backgrounds'] as $background => $backgroundData) {
        foreach ($content['rounds'] as $round => $opponents) {
            foreach ($opponents as $opponent => $enemyData) {
                $plan = FaBRoguelikeEncounter(['runId' => $runId, 'hero' => $hero, 'background' => $background,
                    'opponent' => $opponent, 'round' => $round, 'rewards' => array_fill(0, $round, 'skip'), 'purchases' => [], 'removed' => [], 'health' => 17]);
                checkRoguelike($plan['opponentDeck']['hero'] === $opponent, "Wrong encounter hero for $opponent");
                checkRoguelike($plan['health'] === [1 => 17, 2 => $enemyData['health']], "Wrong encounter health for $opponent");
                ++$suite;
            }
        }
    }
}

$marketPlan = FaBRoguelikeEncounter(['runId' => $runId, 'hero' => 'fai', 'background' => 'travelling_duo',
    'opponent' => 'rogue024', 'round' => 3, 'rewards' => ['blaze_headlong_red', 'skip', 'skip'],
    'purchases' => ['snatch_red'], 'removed' => ['blaze_headlong_red'], 'health' => 22]);
checkRoguelike(count(array_keys($marketPlan['deck']['mainDeck'], 'blaze_headlong_red', true)) === 1
    && in_array('snatch_red', $marketPlan['deck']['mainDeck'], true), 'Market purchases and removals were not carried into the encounter');
checkRoguelike($marketPlan['health'][1] === 22, 'Carryover lost health gained above the starting total');

$fights = 0;
$encountersByRound = $content['rounds'];
$encountersByRound[0] += $content['archive'];
$encountersByRound[$content['cave']['round']][$content['cave']['id']] = $content['cave']['enemy'];
$groups = [[$encountersByRound, null]];
if ($content['world'] !== null) {
    $savageLands = $content['world']['regions']['savage_lands']['act'];
    foreach ($savageLands['starterKits'] as $hero => $kit) {
        $starter = $content['heroes'][$hero];
        foreach ($starter['backgrounds'] as $background => $build) {
            $input = ['runId' => $runId, 'act' => 'savage_lands', 'campaign' => 'savage_lands',
                'hero' => $hero, 'background' => $background, 'opponent' => 'rogue001', 'round' => 0,
                'health' => $starter['startHealth'], 'powers' => [],
                'deck' => [...$starter['core'], ...$build['cards'], ...$kit['cards']],
                'gear' => [...$build['gear'], ...$kit['gear']]];
            $prepared = FaBRoguelikeEncounter($input);
            if ($hero === 'kano') {
                checkRoguelike($prepared['deck']['equipment'] === [] && $prepared['deck']['weapons'] === $build['gear'],
                    "Kano should start with only his weapon for $background");
            }
            checkRoguelike($prepared['deck']['mainDeck'] === $input['deck'], "Invalid starting kit for $background");
        }
    }
    $regionalRounds = $savageLands['rounds'];
    checkRoguelike(count($regionalRounds) === count($content['rounds'])
        && array_keys($regionalRounds[6]) === ['rogue040'], 'Savage Lands does not have seven rounds ending in the Alpha');
    $retiredInput = ['runId' => $runId, 'hero' => 'bravo', 'background' => 'everfest_showman',
        'opponent' => 'rhinar', 'round' => 2, 'health' => 20, 'act' => 'savage_lands',
        'deck' => ['head_jab_red'], 'gear' => [], 'powers' => []];
    $retiredPlan = FaBRoguelikeEncounter($retiredInput);
    checkRoguelike($retiredPlan['opponentDeck']['hero'] === 'rhinar', 'A saved Rhinar fight cannot be restarted');
    try {
        FaBRoguelikeEncounter($retiredInput + ['campaign' => 'savage_lands']);
        throw new RuntimeException('Standalone Rhinar was available before the late hunt.');
    } catch (InvalidArgumentException $e) {
        checkRoguelike($e->getMessage() === 'Invalid encounter setup.', 'Unexpected rejection for out-of-round hunt');
    }
    foreach ($savageLands['detours'] as $round => $hunts) $regionalRounds[$round] += $hunts;
    $groups[] = [$regionalRounds, 'savage_lands'];
}
foreach ($groups as [$rounds, $act]) foreach ($rounds as $round => $opponents) {
    foreach ($opponents as $opponent => $enemyData) {
        InitializeGamestate();
        SetSeatOrder('12');
        SetLiveSeats('12');
        SetTurnPlayer(2);
        SetTurnNumber(2);
        AddHero(1, CardID: 'bravo', Owner: 1, Controller: 1);
        AddHealth(1, 20);

        $loadout = $act === null ? ['rewards' => array_fill(0, $round, 'skip'), 'purchases' => [], 'removed' => []]
            : ['act' => $act, 'campaign' => $act, 'deck' => ['head_jab_red'], 'gear' => ['ironrot_plate'], 'powers' => [], 'washedScent' => true];
        $plan = FaBRoguelikeEncounter($loadout + ['runId' => $runId, 'hero' => 'bravo', 'background' => 'everfest_showman',
            'opponent' => $opponent, 'round' => $round, 'health' => 20]);
        if ($act === 'savage_lands') {
            foreach ($content['heroes'] as $heroId => $starter) {
                $variant = FaBRoguelikeEncounter($loadout + ['runId' => $runId, 'hero' => $heroId,
                    'background' => array_key_first($starter['backgrounds']), 'opponent' => $opponent,
                    'round' => $round, 'health' => $starter['startHealth']]);
                checkRoguelike($variant['opponentDeck'] === $plan['opponentDeck']
                    && $variant['health'][2] === $plan['health'][2]
                    && $variant['botProfile'] === $plan['botProfile']
                    && $variant['washedScent'] === $plan['washedScent'],
                    "Encounter $opponent changed for $heroId");
            }
        }
        checkRoguelike($plan['health'][2] === $enemyData['health'], "Wrong health for $opponent");
        checkRoguelike($plan['washedScent'] === ($act !== null && in_array($opponent, ['rogue001', 'rogue004'], true)), "Wrong ford modifier for $opponent");
        $deck = $plan['opponentDeck'];
        AddHero(2, CardID: $deck['hero'], Owner: 2, Controller: 2);
        AddHealth(2, $enemyData['health']);
        foreach ($deck['weapons'] as $weapon) AddWeapons(2, CardID: $weapon, Owner: 2, Controller: 2);
        foreach ($deck['equipment'] as $piece) AddEquipment(2, CardID: $piece, Owner: 2, Controller: 2);
        foreach ($deck['mainDeck'] as $card) AddDeck(2, $card);
        DoDrawCard(2, intval(CardIntelligence($opponent)));
        FaBSetState(FaBGetState() + ['roguelikeRun' => $runId, 'roguelikeSeatKeyHash' => hash('sha256', 'test'),
            'roguelikeEncounter' => ['act' => $act, 'washedScent' => $plan['washedScent']]]);
        $state = FaBGetState();
        $state['botProfiles'] = [2 => $plan['botProfile']];
        FaBSetState($state);
        FaBRoguelikeSetup(2);
        if ($opponent === 'rogue048') {
            checkRoguelike(FaBHandCount(2) === 4 && FaBChoiceRefs(2, 'Hand', ['base' => 'cast_bones']),
                'Veteran must exchange a card for Cast Bones without drawing an extra card');
        }
        if ($opponent === 'rogue044') {
            checkRoguelike((FaBObjectCounters(GetHero(2)[0])['RUBBLE'] ?? 0) === 1, 'The pass should start with one Rubble');
        }
        StartOfTurnPhase();
        checkRoguelike(FaBGetState()['roguelikeRun'] === $runId, "Turn start dropped the run ID for $opponent");
        checkRoguelike(CardName($opponent) === $enemyData['name'], "Missing runtime card metadata for $opponent");
        checkRoguelike(is_file($fab . 'concat/' . $opponent . '.webp') && is_file($fab . 'WebpImages/' . $opponent . '.webp'), "Missing art for $opponent");
        if ($opponent === 'rogue015') {
            checkRoguelike(FaBHandCount(2) === 1 && GetHand(2)[0]->CardID === 'crouching_tiger', 'Crane Master cannot open a turn');
        }
        if ($opponent === 'rogue016') {
            checkRoguelike((bool)FaBChoiceRefs(2, 'Hand', ['base' => 'searing_shot']), 'Quickshot Apprentice did not receive its starting arrow');
        }
        if ($opponent === 'rogue031') {
            $claw = FaBChoiceRefs(2, 'Weapons', ['base' => 'rogue032'])[0];
            checkRoguelike(FaBWTRCanActivate(2, $claw), 'Azvolai cannot attack with its claw');
        }
        if ($act !== null && in_array($opponent, ['rogue001', 'rogue004', 'rogue033', 'rogue035'], true)) {
            if ($opponent === 'rogue035') FaBRoguelikeStartTurn(2);
            FaBCRUAdd(2, 'ATTACKS');
            $attack = (object)['CardID' => 'head_jab_red', 'TurnEffects' => []];
            FaBRoguelikeAttack(2, $attack);
            $expectedTag = in_array($opponent, ['rogue001', 'rogue004'], true) ? 'WTR_POWER:-2' : 'ROGUE_BLOODROT';
            if ($opponent === 'rogue033') {
                $jab = GetArsenal(2)[0] ?? null;
                checkRoguelike(($jab->CardID ?? '') === 'head_jab_red' && empty($jab->FaceDown)
                    && in_array('WTR_POWER:1', $attack->TurnEffects, true), 'Missing raider ambush');
            }
            checkRoguelike(in_array($expectedTag, $attack->TurnEffects, true), "Missing signature attack for $opponent");
            if ($expectedTag === 'ROGUE_BLOODROT') {
                FaBRoguelikeHit(2, '', $attack, 1);
                checkRoguelike(count(FaBChoiceRefs(1, 'Arena', ['base' => 'bloodrot_pox'])) === 1,
                    "Signature hit failed to create Bloodrot for $opponent");
            }
            FaBCRUAdd(2, 'ATTACKS');
            $second = (object)['CardID' => 'head_jab_red', 'TurnEffects' => []];
            FaBRoguelikeAttack(2, $second);
            checkRoguelike(in_array('ROGUE_BLOODROT', $second->TurnEffects, true) === ($opponent === 'rogue033')
                && !in_array('WTR_POWER:-2', $second->TurnEffects, true), 'Incorrect follow-up attack for ' . $opponent);
            if ($opponent === 'rogue033') {
                checkRoguelike(in_array('WTR_POWER:1', $second->TurnEffects, true), 'Follow-up lacked its bonus');
                $later = (object)['CardID' => 'head_jab_red', 'TurnEffects' => []];
                FaBRoguelikeAttack(2, $later);
                checkRoguelike(!in_array('ROGUE_BLOODROT', $later->TurnEffects, true), 'Raiders used a third dose');
            }
            $state = FaBGetState();
            unset($state['roguelikeEncounter']['opened']);
            FaBSetState($state);
        }
        if ($opponent === 'rogue034') {
            FaBRoguelikeDamage(2, 4);
            checkRoguelike(empty(FaBGetState()['roguelikeEncounter']['strixScattered']), 'The flock scattered before its first attack');
            FaBCRUAdd(2, 'ATTACKS');
            $lead = (object)['CardID' => 'ravenous_rabble_red', 'TurnEffects' => []];
            FaBRoguelikeAttack(2, $lead);
            checkRoguelike(in_array('WTR_POWER:1', $lead->TurnEffects, true), 'The flock did not buff its opener');
            FaBRoguelikeDamage(2, 3);
            checkRoguelike(empty(FaBGetState()['roguelikeEncounter']['strixScattered']), 'A small hit scattered the strix');
            $before = FaBGetState();
            FaBSetState(array_replace($before, ['defender' => 2, 'attackTarget' => ['type' => 'HERO']]));
            for ($hit = 1; $hit <= 3; ++$hit) {
                FaBRoguelikeHit(1, '', $lead, 1);
                checkRoguelike(!empty(FaBGetState()['roguelikeEncounter']['strixScattered']) === ($hit === 3),
                    'Strix multi-hit threshold was incorrect');
            }
            FaBSetState($before);
            FaBRoguelikeDamage(2, 4);
            checkRoguelike(!empty(FaBGetState()['roguelikeEncounter']['strixScattered']), 'A four-damage blow failed to scatter the flock');
            checkRoguelike(in_array('NO_GO_AGAIN', array_column(FaBWTREffects(2), 'type'), true), 'Strix kept go again after scattering');
        }
        if ($opponent === 'rogue036') {
            checkRoguelike(count(FaBChoiceRefs(2, 'Pitch')) === 1
                && GetResources(2) >= 1 && FaBHandCount(2) === 3, 'Boneseer did not add a card and pitch another during the ritual');
        }
        if ($opponent === 'rogue037') {
            checkRoguelike((bool)FaBChoiceRefs(2, 'Arsenal', ['base' => 'sink_below']), 'Suraj did not start with Sink Below');
            $opening = array_column(array_filter(GetHand(2), fn($object) => is_object($object) && empty($object->removed)), 'CardID');
            checkRoguelike(in_array('destructive_deliberation_red', $opening, true) && in_array('zap_red', $opening, true),
                'Suraj did not keep an attack and spell for his opening turn');
            checkRoguelike(FaBWTRIntellectModifier(2) === -1, 'Suraj did not drop to four intellect after his opening draw');
        }
        if ($opponent === 'rogue043') {
            $trap = GetArsenal(2)[0] ?? null;
            checkRoguelike(($trap->CardID ?? '') === 'boulder_trap_yellow' && empty($trap->FaceDown), 'Togark did not set a visible trap');
        }
        checkRoguelike(FaBBotAct(2), "Bot did not take its opening step for $opponent");
        if ($opponent === 'rogue044') {
            checkRoguelike($enemyData['health'] === 16 && CardIntelligence($opponent) == 3
                && in_array('Guardian', CardTypes($opponent), true) && $deck['weapons'] === ['anothos'],
                'Avalanche Caller has the wrong stats or loadout');
            $payment = FaBGetState()['pendingPayment'];
            $pending = FaBFindUID(intval($payment['uid'] ?? 0));
            checkRoguelike($pending && (FaBWTRIsAttackAction($pending['object']) || !empty($payment['isWeaponAttack'])),
                'Avalanche Caller failed to open with an attack');
            for ($step = 0; $step < 4 && !empty(FaBGetState()['pendingPayment']); ++$step) {
                checkRoguelike(FaBBotAct(2), 'Avalanche Caller stalled while paying for its attack');
            }
            checkRoguelike(empty(FaBGetState()['pendingPayment']) && FaBChoiceRefs(2, 'Pitch'),
                'Avalanche Caller failed to pay for its attack');
            $resolve = static function(int $damage, int $blocked, int $expected, string $target = 'HERO'): void {
                FaBRoguelikeChainLinkResolved(2, ['damageDealt' => $damage, 'attackPower' => 7,
                    'defenseValue' => $blocked, 'defender' => 1, 'attackTarget' => ['type' => $target]]);
                checkRoguelike((FaBObjectCounters(GetHero(2)[0])['RUBBLE'] ?? 0) === $expected,
                    "Incorrect Rubble after $damage damage and $blocked defense against $target");
            };
            FaBSetObjectCounter(GetHero(2)[0], 'RUBBLE', 2);
            $resolve(7, 0, 2); // Hits cannot create Rubble.
            $resolve(0, 3, 2); // Prevention is not a full block.
            $resolve(0, 7, 2, 'HERO');
            $resolve(0, 7, 2, 'ALLY');
        }
        if ($opponent === 'rogue041') {
            $lead = (object)['CardID' => 'fervent_forerunner_red', 'TurnEffects' => []];
            if (!FaBCRUCount(2, 'ATTACKS')) FaBCRUAdd(2, 'ATTACKS');
            FaBRoguelikeAttack(2, $lead);
            checkRoguelike(in_array('WTR_POWER:1', $lead->TurnEffects, true), 'The Scarbit Pair did not buff its opener');
            FaBRoguelikeHit(2, '', $lead, 1);
            checkRoguelike(!FaBChoiceRefs(2, 'Hand', ['base' => 'wounding_blow'])
                && !in_array('GO_AGAIN', $lead->TurnEffects, true), 'One damage triggered the second bite');
            AddHealth(2, 6);
            $lead = (object)['CardID' => 'fervent_forerunner_red', 'TurnEffects' => []];
            FaBRoguelikeAttack(2, $lead);
            checkRoguelike(!in_array('WTR_POWER:1', $lead->TurnEffects, true), 'The weakened pair kept its bonus');
            FaBRoguelikeHit(2, '', $lead, 2);
            FaBRoguelikeHit(2, '', $lead, 2);
            checkRoguelike(count(FaBChoiceRefs(2, 'Hand', ['base' => 'wounding_blow'])) === 1
                && in_array('GO_AGAIN', $lead->TurnEffects, true), 'The Scarbit Pair did not get exactly one follow-up');
        }
        if (in_array($opponent, ['rogue042', 'kayo_berserker_runt'], true)) {
            FaBRoguelikeRandomDiscard(2, (object)['CardID' => 'head_jab_red']);
            checkRoguelike(!FaBChoiceRefs(2, 'Arena', ['base' => 'might']), 'A small discard triggered Hide Tanner');
            FaBRoguelikeRandomDiscard(2, (object)['CardID' => 'pack_call_red']);
            FaBRoguelikeRandomDiscard(2, (object)['CardID' => 'pack_call_red']);
            checkRoguelike(count(FaBChoiceRefs(2, 'Arena', ['base' => 'might'])) === 2
                && !FaBChoiceRefs(2, 'Equipment', ['base' => 'hide_tanner']), 'Hide Tanner failed to cash in once for two Might');
        }
        if ($opponent === 'rogue043') {
            FaBRoguelikeStartTurn(2);
            checkRoguelike(!FaBChoiceRefs(2, 'Arsenal') && FaBChoiceRefs(2, 'Graveyard', ['base' => 'boulder_trap']),
                'Togark did not clear an unused trap before switching to arrows');
        }
        if ($opponent === 'rogue047') {
            $wager = (object)['Type' => 'MZMODAL', 'Tooltip' => 'Wager_with_defending_hero', 'Param' => '1|1|Wager&Decline'];
            checkRoguelike(FaBBotChoice(2, $wager) === '0', 'The High Roller did not accept the wager');
            $attack = AddCombatChain(2, CardID: 'wage_vigor_red', Owner: 2, Controller: 2, Role: 'ATTACK');
            $uid = intval($attack->UniqueID);
            checkRoguelike(FaBHVYWager(2, $uid, 1, ['vigor']) && !FaBHVYWager(2, $uid, 1, ['agility']),
                'The High Roller did not make exactly one wager');
            FaBHVYResolveWagers(2, $uid);
            checkRoguelike(count(FaBChoiceRefs(1, 'Arena', ['base' => 'vigor'])) === 1, 'Blocking the wager did not award the player Vigor');
        }
        if ($opponent === 'rogue048') {
            checkRoguelike(count(FaBChoiceRefs(2, 'Arena', ['base' => 'might'])) > 0, 'The Veteran did not open by casting bones');
        }
        if ($opponent === 'rogue037') {
            $pending = FaBFindUID(intval(FaBGetState()['pendingPayment']['uid'] ?? 0));
            checkRoguelike(($pending['object']->CardID ?? '') === 'destructive_deliberation_red',
                'Suraj did not lead with his scripted attack');
            FaBRoguelikeStartTurn(2);
            FaBRoguelikeStartTurn(2);
            checkRoguelike(FaBWTRIntellectModifier(2) === -2, 'Suraj did not stop losing intellect at three');
        }
        if ($opponent === 'rogue038') {
            foreach (array_keys(FaBRoguelikeWorldData()['opponents'][$opponent]['cards']) as $card) {
                checkRoguelike(intval(CardPower($card)) <= 1, "Belcher has a high-power card in its deck");
            }
            FaBRoguelikeStartTurn(2);
            checkRoguelike((bool)FaBChoiceRefs(2, 'Hand', ['base' => 'gore_belching']), 'Belcher did not make Gore Belching');
            $first = (object)['CardID' => 'gore_belching_red', 'TurnEffects' => []];
            $second = clone $first;
            FaBRoguelikeHit(2, '', $first, 1);
            FaBRoguelikeHit(2, '', $second, 1);
            checkRoguelike(in_array('GO_AGAIN', $first->TurnEffects, true)
                && !in_array('GO_AGAIN', $second->TurnEffects, true), 'Belcher did not grant go again on only the first hit');
        }
        if ($opponent === 'rogue039') {
            FaBCRUAdd(2, 'ATTACKS');
            FaBRoguelikeChainLinkResolved(2, ['attackPower' => 5, 'defenseValue' => 4]);
            checkRoguelike(!FaBChoiceRefs(2, 'Arena', ['base' => 'vigor']), 'A partial block made the crowd boo');
            FaBRoguelikeChainLinkResolved(2, ['attackPower' => 5, 'defenseValue' => 5]);
            checkRoguelike(count(FaBChoiceRefs(2, 'Arena', ['base' => 'vigor'])) === 1, 'A fully blocked first attack did not give the Guardian Vigor');
        }
        if ($opponent === 'rogue046') {
            FaBCRUAdd(2, 'ATTACKS', 2);
            $claw = (object)['CardID' => 'mandible_claw', 'TurnEffects' => []];
            FaBRoguelikeAttack(2, $claw);
            checkRoguelike(in_array('WTR_POWER:1', $claw->TurnEffects, true), 'Collector missed its claw bonus');
        }
        if ($opponent === 'rogue040') {
            FaBCRUAdd(2, 'ATTACKS');
            $charge = (object)['CardID' => 'headstrong_stampede_red', 'TurnEffects' => []];
            FaBRoguelikeAttack(2, $charge);
            checkRoguelike(in_array('WTR_POWER:3', $charge->TurnEffects, true), 'Stampede Alpha did not open with a charge');
            FaBRoguelikeStartTurn(2);
            $state = FaBGetState();
            $state['defender'] = 2;
            $state['attackTarget'] = ['type' => 'HERO'];
            FaBSetState($state);
            FaBRoguelikeHit(1, '', (object)['CardID' => 'head_jab_red', 'TurnEffects' => []], 1);
            FaBRoguelikeStartTurn(2);
            checkRoguelike(empty(FaBGetState()['roguelikeEncounter']['stampedeCharged']), 'A hit did not break the Alpha’s next charge');
            AddHealth(2, 12);
            FaBRoguelikeStartTurn(2);
            checkRoguelike(!empty(FaBGetState()['roguelikeEncounter']['stampedeCharged'])
                && FaBObjectCounters(GetHero(2)[0])['CHARGE'] === 3, 'Wounded Alpha should charge on its fourth turn');
            FaBRoguelikeHit(1, '', (object)['CardID' => 'head_jab_red', 'TurnEffects' => []], 1);
            FaBRoguelikeStartTurn(2);
            checkRoguelike(empty(FaBGetState()['roguelikeEncounter']['stampedeCharged'])
                && FaBObjectCounters(GetHero(2)[0])['CHARGE'] === 2, 'Wounded Alpha charge could not be interrupted');
        }
        ++$fights;
    }
}

echo "Validated $suite starter and encounter combinations, including $fights opening bot steps.\n";

$legacy = FaBRoguelikeLegacyContent();
foreach (FaBRoguelikeAvailableCards($content) as $card) checkRoguelike(CardName($card) !== null, "Unknown legacy reward $card");
foreach ($legacy['powers'] as $power => $details) {
    checkRoguelike(CardName($power) === $details['name'], "Unregistered power $power");
    checkRoguelike(is_file($fab . 'concat/' . $power . '.webp') && is_file($fab . 'WebpImages/' . $power . '.webp'), "Missing power artwork $power");
}
checkRoguelike(FaBRoguelikeShopPrice('rogue601') === 6 && FaBRoguelikeShopPrice('rogue807') === 10, 'Wrong power prices');
$fullPlan = FaBRoguelikeEncounter(['runId' => $runId, 'hero' => 'fai', 'background' => 'travelling_duo',
    'opponent' => 'rogue025', 'round' => 3, 'health' => 7, 'deck' => ['head_jab_red', 'sigil_of_solace_red'],
    'gear' => ['harmonized_kodachi', 'harmonized_kodachi', 'ironrot_plate'], 'powers' => ['rogue603', 'rogue609']]);
checkRoguelike($fullPlan['opponentDeck']['hero'] === 'rogue025'
    && $fullPlan['health'][2] === 20 && in_array('rok', $fullPlan['opponentDeck']['weapons'], true), 'The original cave fight did not load');

InitializeGamestate();
SetSeatOrder('12');
SetLiveSeats('12');
SetTurnPlayer(1);
SetTurnNumber(1);
AddHero(1, CardID: 'fai', Owner: 1, Controller: 1);
AddHero(2, CardID: 'rogue025', Owner: 2, Controller: 2);
AddHealth(1, 7);
AddHealth(2, 20);
AddHand(1, 'head_jab_red');
AddDeck(1, 'leg_tap_red');
AddDeck(1, 'sink_below_red');
FaBSetState(FaBGetState() + ['roguelikeRun' => $runId, 'roguelikeSeatKeyHash' => hash('sha256', 'test')]);
FaBRoguelikeEquipPowers(1, ['rogue601', 'rogue603', 'rogue606', 'rogue609', 'rogue610', 'rogue802', 'rogue803', 'rogue807']);
checkRoguelike(GetHealth(1) === 12, 'Scales of Sol did not heal at setup');
StartOfTurnPhase();
$queue = new DecisionQueueController();
$knapsack = $queue->PopDecision(1);
checkRoguelike($knapsack->Type === 'MZMAYCHOOSE', 'Seeker Knapsack did not expose a choice');
$queue->ExecuteStaticMethods(1, 'p1Hand-0');
checkRoguelike(FaBChoiceRefs(1, 'Deck', ['base' => 'head_jab']) !== [], 'Seeker Knapsack did not bottom the selected card');
$copy = $queue->PopDecision(1);
checkRoguelike($copy->Type === 'MZCHOOSE', 'Deck of Cards did not expose a fresh choice');
$queue->ExecuteStaticMethods(1, FaBChoiceRefs(1, 'Hand', ['base' => 'crouching_tiger'])[0]);
checkRoguelike(FaBChoiceRefs(1, 'Deck', ['base' => 'crouching_tiger']) !== [], 'Deck of Cards did not copy the selected card');
$attack = AddCombatChain(1, CardID: 'head_jab_red', Owner: 1, Controller: 1, Role: 'ATTACK', ChainLink: 1);
checkRoguelike(FaBRoguelikeAttackPower(1, $attack) === 3 && FaBCurrentDefense($attack, 1) === intval(CardDefense('head_jab_red')) + 1,
    'Whetstone and Teachings of War did not modify power and defense');
checkRoguelike(FaBRoguelikeCost(1, 'harmonized_kodachi', true) === -1, 'Mountain Shard did not discount a weapon ability');
echo "Validated legacy rewards, all power assets, cave setup, and runtime power choices.\n";

InitializeGamestate();
SetSeatOrder('12');
SetLiveSeats('12');
SetTurnPlayer(1);
SetTurnNumber(1);
SetCurrentPhase('ROGUELIKE_SETUP');
AddHero(1, CardID: 'dash', Owner: 1, Controller: 1);
AddHero(2, CardID: 'rogue020', Owner: 2, Controller: 2);
AddDeck(1, 'teklo_core_blue');
foreach (range(1, 5) as $unused) AddDeck(1, 'zero_to_sixty_red');
FaBSetState(FaBGetState() + ['roguelikeRun' => $runId, 'roguelikeSeatKeyHash' => hash('sha256', 'test')]);
FaBRoguelikeEquipPowers(1, ['rogue606', 'rogue601']);
DecisionQueueController::AddDecision(1, 'CUSTOM', 'FAB_ARC_SETUP', 1);
$queue->ExecuteStaticMethods(1);
$itemChoice = $queue->PopDecision(1);
checkRoguelike($itemChoice?->Type === 'MZMAYCHOOSE' && FaBHandCount(1) === 0, 'Dash did not get her pregame item choice');
$queue->ExecuteStaticMethods(1, $itemChoice->Param);
checkRoguelike(GetResources(1) === 2 && FaBHandCount(1) === 4 && FaBARCEffect(1, 'ROGUE_WHETSTONE') === 0,
    'Dash skipped the first Teklo Core trigger or counted her opening hand as a draw during the turn');
$choice = $queue->PopDecision(1);
checkRoguelike($choice?->Type === 'MZMAYCHOOSE' && FaBGetState()['dtdStarting'], 'Missing opening Knapsack choice');
$queue->ExecuteStaticMethods(1, 'PASS');
checkRoguelike(!FaBGetState()['dtdStarting'], 'Declining Knapsack did not finish the start of turn');

InitializeGamestate();
SetSeatOrder('12');
SetLiveSeats('12');
SetTurnPlayer(1);
SetTurnNumber(1);
SetCurrentPhase('MAIN');
AddHero(1, CardID: 'fai', Owner: 1, Controller: 1);
AddHero(2, CardID: 'rogue028', Owner: 2, Controller: 2);
foreach (range(1, 5) as $unused) AddDeck(1, 'head_jab_red');
FaBSetState(FaBGetState() + ['roguelikeRun' => $runId]);
FaBRoguelikeEquipPowers(1, ['rogue601']);
FaBFaiSetup(1, false);
checkRoguelike(FaBHandCount(1) === 4 && FaBARCEffect(1, 'ROGUE_WHETSTONE') === 0,
    'Fai’s opening hand was counted by Earthlore Whetstone');
DoDrawCard(1, 1);
checkRoguelike(FaBHandCount(1) === 5 && FaBARCEffect(1, 'ROGUE_WHETSTONE') === 1,
    'Earthlore Whetstone missed a draw on the first turn');

foreach ([1, 2] as $seat) {
    AddHealth($seat, 20);
    SetShortcutPreferencesState($seat, ['windows' => array_fill_keys(array_keys(GetShortcutWindowRegistry()), false)]);
}
AddEquipment(2, CardID: 'celestial_kimono', Owner: 2, Controller: 2);
AddEquipment(2, CardID: 'wave_of_reality', Owner: 2, Controller: 2);
$attack = AddCombatChain(1, CardID: 'head_jab_red', Owner: 1, Controller: 1, Role: 'ATTACK', ChainLink: 1);
$state = FaBGetState();
$state['botProfiles'] = [2 => 'roguelike'];
$state['attacker'] = 1;
$state['defender'] = 2;
$state['attackUID'] = intval($attack->UniqueID);
$state['chainLink'] = 1;
$state['combatOpen'] = true;
$state['combatStep'] = $state['window'] = 'REACTION';
$state['attackTarget'] = ['type' => 'HERO', 'player' => 2, 'uid' => FaBUPRHeroUID(2), 'zone' => 'Hero'];
FaBSetState($state);
SetPriorityPlayer(2);
checkRoguelike(FaBDTDCombatPrevention() && ProcessBotControllerStep(1, 'FaBSim')['applied'], 'Bot failed its first Ward choice');
checkRoguelike(FaBStackTop()?->CardID === 'celestial_kimono' && GetDecisionQueue(2)[0]->Param === 'p2Equipment-1',
    'Expected the second Ward choice while Celestial Kimono was on the stack');

$saveRoot = sys_get_temp_dir() . '/fabsim-kimono-' . bin2hex(random_bytes(8)) . '/';
$gameName = 'kimono';
$saveDir = $saveRoot . 'Games/' . $gameName;
mkdir($saveDir, 0700, true);
try {
    WriteGamestate($saveRoot);
    ParseGamestate($saveRoot);
    checkRoguelike(GetDecisionQueue(2)[0]->Param === 'p2Equipment-0', 'Ward choice did not follow the remaining equipment after save');
    // Older saves kept the index from before Kimono was destroyed.
    GetDecisionQueue(2)[0]->Param = 'p2Equipment-1';
    for ($step = 0; FaBStackTop() !== null && $step < 8; ++$step) {
        $advanced = BotControllerPendingPlayerForClient() ? ProcessBotControllerStep(1, 'FaBSim')['applied'] : FaBPassPriority(1);
        checkRoguelike($advanced, 'Combat stalled with Celestial Kimono on the stack');
        WriteGamestate($saveRoot);
        ParseGamestate($saveRoot);
    }
    checkRoguelike(FaBStackTop() === null && !FaBHasPendingDecision() && intval(GetResources(2)) === 1,
        'Celestial Kimono did not resolve its resource gain');
} finally {
    if (is_file($saveDir . '/Gamestate.txt')) unlink($saveDir . '/Gamestate.txt');
    rmdir($saveDir);
    rmdir($saveRoot . 'Games');
    rmdir($saveRoot);
}
echo "Validated opening-hand draws and the bot’s saved Ward choices.\n";

InitializeGamestate();
SetSeatOrder('12');
SetLiveSeats('12');
SetTurnPlayer(2);
SetPriorityPlayer(2);
SetTurnNumber(2);
SetCurrentPhase('MAIN');
AddHero(1, CardID:'fai', Owner:1, Controller:1);
AddHero(2, CardID:'rogue027', Owner:2, Controller:2);
AddHealth(1, 20);
AddHealth(2, 6);
AddActionPoints(2, 1);
AddWeapons(2, CardID:'quicksilver_dagger', Owner:2, Controller:2, Status:2);
AddHand(2, CardID:'dauntless_red', Owner:2, Controller:2);
$state = FaBGetState();
$state['roguelikeRun'] = $runId;
$state['botProfiles'] = [2=>'roguelike'];
FaBSetState($state);
checkRoguelike(FaBBotAct(2) && !empty(FaBGetState()['pendingPayment']['isWeaponAttack']),
    'Swashbuckler played a buff when its last card was needed to pay for its weapon');
echo "Validated the Swashbuckler bot keeps pitch for its weapon.\n";

InitializeGamestate();
SetSeatOrder('12');
SetLiveSeats('12');
SetTurnPlayer(1);
SetPriorityPlayer(1);
SetTurnNumber(21);
SetCurrentPhase('MAIN');
AddHero(1, CardID: 'lexi', Owner: 1, Controller: 1);
AddHero(2, CardID: 'bravo', Owner: 2, Controller: 2);
AddHealth(1, 7);
AddHealth(2, 7);
AddWeapons(1, CardID: 'voltaire_strike_twice', Owner: 1, Controller: 1);
AddHand(1, 'fate_foreseen_red');
AddHand(1, 'boltn_shot_blue');
FaBSetState(array_replace(FaBGetState(), ['roguelikeRun' => $runId, 'botProfiles' => [1 => 'lexi']]));
checkRoguelike(FaBBotAct(1) && (FaBGetState()['pendingPayment']['fromZone'] ?? '') === 'Weapons',
    'Lexi did not activate Voltaire with a playable arrow');
checkRoguelike(FaBBotAct(1) && (GetPitch(1)[0]->CardID ?? '') === 'fate_foreseen_red',
    'Lexi pitched the last arrow to pay for loading it');

InitializeGamestate();
SetSeatOrder('12');
SetLiveSeats('12');
SetTurnPlayer(2);
SetPriorityPlayer(1);
SetTurnNumber(2);
SetCurrentPhase('MAIN');
AddHero(1, CardID:'fai', Owner:1, Controller:1);
AddHero(2, CardID:'rogue008', Owner:2, Controller:2);
AddHealth(1, 5);
AddHealth(2, 20);
FaBRoguelikeEquipPowers(1, ['rogue611', 'rogue616']);
$attack = AddCombatChain(2, CardID:'head_jab_red', Owner:2, Controller:2, Role:'ATTACK', ChainLink:1);
foreach ([5 => 1, 1 => 2, 6 => 0] as $life => $bonus) {
    AddHealth(1, $life);
    checkRoguelike(FaBRoguelikeAttackPower(1, $attack) === $bonus, "Wrong Bloodstone bonus at $life life");
}
$first = AddHand(1, CardID:'head_jab_red', Owner:1, Controller:1);
$second = AddHand(1, CardID:'leg_tap_blue', Owner:1, Controller:1);
$state = FaBGetState();
$state['roguelikeRun'] = $runId;
$state['botProfiles'] = [2 => 'ira'];
$state['combatOpen'] = true;
$state['chainLink'] = 1;
$state['attackUID'] = intval($attack->UniqueID);
$state['attackTarget'] = ['type' => 'HERO', 'player' => 1];
$state['attacker'] = 2;
$state['defender'] = 1;
$state['window'] = 'DEFEND_DECLARE';
$state['combatStep'] = 'DEFEND';
FaBSetState($state);
FaBELEAdd(1, 'NEXT_DEFENSE', 2);
checkRoguelike(FaBDeclareBlock(1, 'p1Hand-0') && FaBDeclareBlock(1, 'p1Hand-1'), 'Could not declare two blocks');
$firstBlock = FaBFindUID(intval($first->UniqueID));
checkRoguelike(!FaBRemoveBlock(2, $firstBlock['mzID']), 'The attacker could remove the defender’s block');
checkRoguelike(FaBRemoveBlock(1, $firstBlock['mzID']), 'Could not remove the first declared block');
$returned = FaBFindUID(intval($first->UniqueID));
$remaining = FaBFindUID(intval($second->UniqueID));
checkRoguelike($returned['zone'] === 'Hand' && $remaining['zone'] === 'CombatChain', 'Removing one block moved the wrong cards');
checkRoguelike(in_array('WTR_DEFENSE:2', $remaining['object']->TurnEffects, true)
    && !in_array('WTR_DEFENSE:2', $returned['object']->TurnEffects, true), 'The next-block bonus did not follow the remaining blocker');
checkRoguelike(FaBGetState()['defenseValue'] === intval(CardDefense('leg_tap_blue')) + 2, 'Defense total did not update');
FaBFinishDefendDeclaration(FaBGetState());
checkRoguelike(!FaBRemoveBlock(1, $remaining['mzID']), 'A confirmed block could still be removed');
echo "Validated Bloodstone at different life totals and removal of the first declared block.\n";

foreach (['savage_lands', null] as $wardAct) {
    InitializeGamestate();
    SetSeatOrder('12');
    SetLiveSeats('12');
    SetTurnPlayer(2);
    SetTurnNumber(2);
    SetCurrentPhase('MAIN');
    AddHero(1, CardID: 'bravo', Owner: 1, Controller: 1);
    AddHero(2, CardID: 'rogue008', Owner: 2, Controller: 2);
    AddHealth(1, 20);
    AddHealth(2, 20);
    FaBRoguelikeEquipPowers(1, ['rogue709']);
    $state = FaBGetState();
    $state['roguelikeRun'] = $runId;
    $state['roguelikeEncounter'] = ['act' => $wardAct];
    $state['attackTarget'] = ['type' => 'ALLY'];
    FaBSetState($state);
    $wardAttack = static function () {
        $attack = AddCombatChain(2, CardID: 'head_jab_red', Owner: 2, Controller: 2, Role: 'ATTACK', ChainLink: 1);
        FaBRoguelikePowersAttack(2, $attack, 1);
        return in_array('WTR_POWER:-2', (array)$attack->TurnEffects, true);
    };
    checkRoguelike(!$wardAttack(), 'Ward protected a non-hero target');
    $state = FaBGetState();
    $state['attackTarget'] = ['type' => 'HERO', 'player' => 1];
    FaBSetState($state);
    foreach ([2, 4, 6, 8, 10] as $turn) {
        SetTurnNumber($turn);
        FaBWTRSetEffects(1, []);
        checkRoguelike($wardAttack() === ($turn < 10 || !$wardAct), "Wrong Ward effect on turn $turn");
        checkRoguelike(!$wardAttack(), 'Ward triggered twice in one turn');
    }
    if ($wardAct) {
        $state = FaBGetState();
        $state['roguelikeEncounter'] = ['act' => $wardAct];
        FaBSetState($state);
        checkRoguelike($wardAttack(), 'Ward did not recharge in the next encounter');
    }
}
echo "Validated Savage Lands Ward charges and the original unlimited duration elsewhere.\n";

InitializeGamestate();
SetSeatOrder('12');
SetLiveSeats('12');
SetTurnPlayer(1);
SetPriorityPlayer(2);
SetTurnNumber(3);
SetCurrentPhase('MAIN');
AddHero(1, CardID: 'bravo', Owner: 1, Controller: 1);
AddHero(2, CardID: 'rogue044', Owner: 2, Controller: 2);
AddHealth(1, 20);
AddHealth(2, 16);
AddWeapons(2, CardID: 'anothos', Owner: 2, Controller: 2, Status: 2);
AddArsenal(2, CardID: 'disable_red', Owner: 2, Controller: 2);
$blue = AddHand(2, CardID: 'thunk_blue', Owner: 2, Controller: 2);
foreach (array_fill(0, 3, 'cartilage_crush_red') as $card) AddHand(2, CardID: $card, Owner: 2, Controller: 2);
$attack = AddCombatChain(1, CardID: 'pulverize_red', Owner: 1, Controller: 1, Role: 'ATTACK', ChainLink: 1);
FaBSetState(array_replace(FaBGetState(), ['roguelikeRun' => $runId, 'botProfiles' => [2 => 'roguelike'],
    'combatOpen' => true, 'chainLink' => 1, 'attackUID' => intval($attack->UniqueID), 'attacker' => 1,
    'defender' => 2, 'attackTarget' => ['type' => 'HERO', 'player' => 2], 'window' => 'DEFEND_DECLARE', 'combatStep' => 'DEFEND']));
for ($step = 0; $step < 4; ++$step) checkRoguelike(FaBBotAct(2), 'Avalanche Caller stalled while blocking');
checkRoguelike(FaBHandCount(2) === 1 && FaBFindUID(intval($blue->UniqueID))['zone'] === 'Hand',
    'Avalanche Caller spent the pitch it needed for Anothos on nonlethal defense');
for ($step = 0; $step < 16 && intval(GetTurnPlayer()) === 1; ++$step) {
    $priority = intval(GetPriorityPlayer());
    $advanced = $priority === 2 ? FaBBotAct(2) : FaBPassPriority(1);
    checkRoguelike($advanced, 'Could not reach the Avalanche Caller’s turn');
    GameAfterEngineAction([], []);
}
checkRoguelike(intval(GetTurnPlayer()) === 2 && FaBBotAct(2) && !empty(FaBGetState()['pendingPayment']['isWeaponAttack']),
    'Avalanche Caller did not use Anothos with a blue in hand and an unaffordable attack in arsenal');
echo "Validated Avalanche Caller reserves pitch and swings Anothos after defending.\n";

InitializeGamestate();
SetSeatOrder('12');
SetLiveSeats('12');
SetTurnPlayer(2);
SetPriorityPlayer(2);
SetTurnNumber(4);
SetCurrentPhase('MAIN');
AddHero(1, CardID: 'bravo', Owner: 1, Controller: 1);
$caller = AddHero(2, CardID: 'rogue044', Owner: 2, Controller: 2);
AddHealth(1, 20);
AddHealth(2, 16);
AddActionPoints(2, 1);
AddWeapons(2, CardID: 'anothos', Owner: 2, Controller: 2, Status: 2);
AddHand(2, 'boulder_drop_blue');
AddHand(2, 'thunk_blue');
FaBSetState(array_replace(FaBGetState(), ['roguelikeRun' => $runId, 'botProfiles' => [2 => 'roguelike']]));
FaBSetObjectCounter($caller, 'RUBBLE', 2);
checkRoguelike(FaBBotAct(2) && (FaBGetState()['pendingPayment']['cost'] ?? 0) === 1, 'Caller did not announce Rockslide');
for ($step = 0; $step < 12 && !FaBGetState()['attackUID']; ++$step) {
    $priority = intval(GetPriorityPlayer());
    checkRoguelike($priority === 2 ? FaBBotAct(2) : FaBPassPriority(1), 'Rockslide or Anothos stalled');
    GameAfterEngineAction([], []);
}
checkRoguelike(GetHealth(1) == 18 && empty(FaBObjectCounters($caller)['RUBBLE']), 'Third Rubble did not deal 2 damage and clear Rubble');
checkRoguelike(count(FaBChoiceRefs(2, 'Pitch')) === 2 && FaBAttackPower(FaBGetState()) === 6,
    'Rockslide did not let the Caller pitch both cards for six-power Anothos');
checkRoguelike(!FaBWTRCanActivate(2, 'p2Hero-0') && intval(FaBObjectCounters($caller)['ACTIVATED_TURN'] ?? 0) === 4,
    'Rockslide did not record its once-per-turn activation');
echo "Validated the two-card Rockslide and six-power Anothos sequence.\n";

InitializeGamestate();
SetSeatOrder('12');
SetLiveSeats('12');
SetTurnPlayer(2);
SetPriorityPlayer(2);
SetCurrentPhase('MAIN');
AddHero(1, CardID: 'bravo', Owner: 1, Controller: 1);
AddHero(2, CardID: 'rogue044', Owner: 2, Controller: 2);
AddDeck(1, 'pummel_red');
AddHand(1, 'head_jab_red');
$chosen = AddHand(1, 'leg_tap_blue');
$boulder = AddCombatChain(2, CardID: 'boulder_drop_blue', Owner: 2, Controller: 2, Role: 'ATTACK');
FaBSetState(array_replace(FaBGetState(), ['attacker' => 2, 'defender' => 1,
    'attackTarget' => ['type' => 'HERO', 'player' => 1]]));
FaBWTRHit(2, $boulder, 3);
checkRoguelike(FaBStackTop() === null, 'Boulder Drop queued its Crush below four damage');
FaBWTRHit(2, $boulder, 4);
$trigger = FaBStackTop();
checkRoguelike(($trigger->Params['rosEvent'] ?? '') === 'wtrBoulderDrop', 'Boulder Drop did not queue its Crush trigger');
FaBROSResolveTrigger(2, $trigger);
$queue = new DecisionQueueController();
$choice = $queue->NextDecision(1);
checkRoguelike(($choice->Type ?? '') === 'MZCHOOSE', 'The defender did not choose the card for Boulder Drop');
$queue->PopDecision(1);
$queue->ExecuteStaticMethods(1, FaBFindUID(intval($chosen->UniqueID))['mzID']);
checkRoguelike((GetDeck(1)[0]->UniqueID ?? 0) === $chosen->UniqueID && FaBHandCount(1) === 1,
    'Boulder Drop did not put the chosen card on top of the deck');
echo "Validated Boulder Drop’s four-damage Crush and defender choice.\n";

InitializeGamestate();
SetSeatOrder('12');
SetLiveSeats('12');
SetTurnPlayer(2);
SetPriorityPlayer(2);
SetTurnNumber(2);
SetCurrentPhase('MAIN');
AddHero(1, CardID: 'bravo', Owner: 1, Controller: 1);
AddHero(2, CardID: 'rogue047', Owner: 2, Controller: 2);
AddHealth(1, 20);
AddHealth(2, 24);
AddActionPoints(2, 1);
AddWeapons(2, CardID: 'high_riser', Owner: 2, Controller: 2, Status: 2);
AddHand(2, 'boulder_drop_blue');
AddArsenal(2, CardID: 'wage_vigor_red', Owner: 2, Controller: 2);
FaBSetState(array_replace(FaBGetState(), ['roguelikeRun' => $runId, 'botProfiles' => [2 => 'roguelike']]));
checkRoguelike(FaBBotAct(2) && !empty(FaBGetState()['pendingPayment']['isWeaponAttack']),
    'High Roller did not swing High Riser with one blue');
checkRoguelike(FaBBotAct(2) && FaBChoiceRefs(2, 'Pitch'), 'High Roller did not complete the High Riser payment');

InitializeGamestate();
SetSeatOrder('12');
SetLiveSeats('12');
SetTurnPlayer(1);
SetPriorityPlayer(2);
SetTurnNumber(3);
SetCurrentPhase('MAIN');
AddHero(1, CardID: 'fai', Owner: 1, Controller: 1);
AddHero(2, CardID: 'rogue045', Owner: 2, Controller: 2);
checkRoguelike((int)CardHealth('rogue045') === 18 && (int)CardIntelligence('rogue045') === 3,
    'Keeper should have 18 life and draw up to three cards');
AddHealth(1, 20);
AddHealth(2, (int)CardHealth('rogue045'));
AddHand(2, 'clash_of_might_red');
$attack = AddCombatChain(1, CardID: 'head_jab_red', Owner: 1, Controller: 1, Role: 'ATTACK', ChainLink: 1);
FaBSetState(array_replace(FaBGetState(), ['roguelikeRun' => $runId, 'botProfiles' => [2 => 'roguelike'],
    'combatOpen' => true, 'chainLink' => 1, 'attackUID' => intval($attack->UniqueID), 'attacker' => 1,
    'defender' => 2, 'attackTarget' => ['type' => 'HERO', 'player' => 2], 'window' => 'DEFEND_DECLARE', 'combatStep' => 'DEFEND']));
checkRoguelike(FaBBotAct(2) && FaBChoiceRefs(2, 'CombatChain', ['base' => 'clash_of_might']),
    'Boneyard Keeper skipped a clash block against a small attack');
echo "Validated High Riser payment and the Keeper’s clash block against a small attack.\n";

InitializeGamestate();
SetSeatOrder('12');
SetLiveSeats('12');
SetTurnPlayer(1);
SetPriorityPlayer(1);
SetTurnNumber(11);
SetCurrentPhase('MAIN');
AddHero(1, CardID: 'bravo', Owner: 1, Controller: 1);
AddHero(2, CardID: 'rogue034', Owner: 2, Controller: 2);
AddHealth(1, 7);
AddHealth(2, 11);
AddWeapons(1, CardID: 'anothos', Owner: 1, Controller: 1, Status: 2);
AddArsenal(1, CardID: 'crippling_crush_red', Owner: 1, Controller: 1);
AddArena(1, CardID: 'rogue701', Owner: 1, Controller: 1);
foreach (array_fill(0, 10, 'pack_call_blue') as $card) AddGraveyard(1, CardID: $card);
FaBSetState(array_replace(FaBGetState(), ['roguelikeRun' => $runId, 'roguelikeEncounter' => ['act' => 'savage_lands']]));
AddResources(1, 3);
checkRoguelike(!FaBRoguelikeStalemate(FaBGetState()), 'A funded hammer swing was treated as a draw');
AddResources(1, 1);
$remainingCard = AddDeck(2, 'head_jab_red');
checkRoguelike(!FaBRoguelikeStalemate(FaBGetState()), 'The match drew while Strix could still refill');
$remainingCard->removed = true;
checkRoguelike(!FaBRoguelikeStalemate(FaBGetState()), 'Dusk is still a live damage source');
// The pit still has no repeatable damage source without cards.
GetHero(2)[0]->CardID = 'rogue039';
SetConsecutivePasses(1);
checkRoguelike(FaBPassPriority(1) && intval(GetWinner()) === FAB_ROGUELIKE_DRAW, 'The exhausted Savage Lands match did not draw');
echo "Validated the Savage Lands fatigue draw with an unfunded attack in arsenal.\n";

// Merchant campaign runs can leave both Guardians with attacks they cannot pay for.
foreach (['rogue045', 'rogue040'] as $enemy) {
    InitializeGamestate();
    SetSeatOrder('12');
    SetLiveSeats('12');
    SetTurnPlayer(1);
    SetPriorityPlayer(1);
    SetTurnNumber(31);
    SetCurrentPhase('MAIN');
    AddHero(1, CardID: 'bravo', Owner: 1, Controller: 1);
    AddHero(2, CardID: $enemy, Owner: 2, Controller: 2);
    AddHealth(1, 3);
    AddHealth(2, 4);
    AddWeapons(1, CardID: 'anothos', Owner: 1, Controller: 1);
    AddArena(1, CardID: 'rogue605', Owner: 1, Controller: 1);
    if ($enemy === 'rogue045') {
        AddEquipment(1, CardID: 'hope_merchants_hood', Owner: 1, Controller: 1);
        AddEquipment(2, CardID: 'stonewall_impasse', Owner: 2, Controller: 2);
        AddArsenal(1, CardID: 'macho_grande_red', Owner: 1, Controller: 1);
        AddHand(2, 'thunk_blue');
        AddArsenal(2, CardID: 'thunk_blue', Owner: 2, Controller: 2);
    } else {
        AddHand(1, 'zealous_belting_red');
        AddArsenal(1, CardID: 'thunder_quake_red', Owner: 1, Controller: 1);
        AddArsenal(2, CardID: 'headstrong_stampede_blue', Owner: 2, Controller: 2);
    }
    FaBSetState(array_replace(FaBGetState(), ['roguelikeRun' => $runId, 'roguelikeEncounter' => ['act' => 'savage_lands']]));
    checkRoguelike(FaBRoguelikeStalemate(FaBGetState()), "Unfunded attacks stalled against $enemy");
    AddResources(2, 2);
    checkRoguelike(!FaBRoguelikeStalemate(FaBGetState()), "Funded arsenal attack drew against $enemy");
}

InitializeGamestate();
SetSeatOrder('12');
SetLiveSeats('12');
SetTurnPlayer(1);
SetPriorityPlayer(1);
SetTurnNumber(31);
SetCurrentPhase('MAIN');
AddHero(1, CardID: 'lexi', Owner: 1, Controller: 1);
AddHero(2, CardID: 'rogue043', Owner: 2, Controller: 2);
AddHealth(1, 5);
AddHealth(2, 3);
AddWeapons(1, CardID: 'shiver', Owner: 1, Controller: 1);
AddWeapons(2, CardID: 'red_liner', Owner: 2, Controller: 2);
AddArena(1, CardID: 'rogue605', Owner: 1, Controller: 1);
AddHand(1, 'fate_foreseen_red');
FaBSetState(array_replace(FaBGetState(), ['roguelikeRun' => $runId, 'roguelikeEncounter' => ['act' => 'savage_lands']]));
$arrow = AddHand(2, 'searing_shot_red');
checkRoguelike(!FaBRoguelikeStalemate(FaBGetState()), 'An arrow was still available');
$arrow->removed = true;
checkRoguelike(FaBRoguelikeStalemate(FaBGetState()), 'A defense reaction cannot break an exhausted bow stalemate');
GetHero(2)[0]->CardID = 'rogue045';
AddHand(2, 'wallop_blue');
AddHand(1, 'lightning_press_blue');
AddArsenal(2, CardID: 'thunk_blue', Owner: 2, Controller: 2);
checkRoguelike(FaBRoguelikeStalemate(FaBGetState()), 'Three pitch cannot fund Thunk from arsenal');
AddHand(1, 'boltn_shot_blue');
checkRoguelike(!FaBRoguelikeStalemate(FaBGetState()), 'Lexi can still load an arrow');
AddArsenal(1, CardID: 'fate_foreseen_red', Owner: 1, Controller: 1);
checkRoguelike(FaBRoguelikeStalemate(FaBGetState()), 'The only arsenal slot is blocked by a defense reaction');
AddResources(2, 2);
checkRoguelike(!FaBRoguelikeStalemate(FaBGetState()), 'A funded opposing attack can free a blocked arsenal');

InitializeGamestate();
SetSeatOrder('12');
SetLiveSeats('12');
SetTurnPlayer(2);
AddHero(1, CardID: 'lexi', Owner: 1, Controller: 1);
AddHero(2, CardID: 'rogue041', Owner: 2, Controller: 2);
AddHealth(1, 4);
AddHealth(2, 2);
AddHand(1, 'nimblism_red');
foreach (['Deck', 'Hand', 'Arsenal', 'Pitch'] as $zone) {
    $add = 'Add' . $zone;
    $remaining = $add(2, CardID: 'nimby_red');
    FaBRoguelikeStartTurn(2);
    checkRoguelike(!GetWinner(), "Pair fled with a card in $zone");
    $remaining->removed = true;
}
FaBRoguelikeStartTurn(2);
checkRoguelike(intval(GetWinner()) === 1 && intval(GetHealth(1)) === 4, 'Exhausted pair should flee from Lexi');

foreach (['rogue033', 'rogue034'] as $foe) {
    InitializeGamestate();
    SetSeatOrder('12');
    SetLiveSeats('12');
    SetTurnPlayer(2);
    SetPriorityPlayer(2);
    SetTurnNumber(2);
    SetCurrentPhase('MAIN');
    AddHero(1, CardID: 'bravo', Owner: 1, Controller: 1);
    AddHero(2, CardID: $foe, Owner: 2, Controller: 2);
    AddHealth(1, 7);
    AddHealth(2, 11);
    FaBSetState(array_replace(FaBGetState(), ['roguelikeRun' => $runId, 'roguelikeEncounter' => ['act' => 'savage_lands']]));
    for ($turn = 1; $turn <= 7; ++$turn) {
        FaBRoguelikeStartTurn(2);
        checkRoguelike(intval(GetHealth(1)) === 7 - max(0, $turn - 5), 'Dusk damage started early or failed to repeat');
    }
}

InitializeGamestate();
SetSeatOrder('12');
SetLiveSeats('12');
SetTurnPlayer(2);
SetPriorityPlayer(2);
SetTurnNumber(5);
SetCurrentPhase('MAIN');
AddHero(1, CardID: 'bravo', Owner: 1, Controller: 1);
AddHero(2, CardID: 'rogue038', Owner: 2, Controller: 2);
AddHealth(1, 3);
AddHealth(2, 1);
AddHand(2, 'gore_belching_red');
AddHand(2, 'overload_blue');
AddActionPoints(2, 1);
FaBSetState(array_replace(FaBGetState(), ['roguelikeRun' => $runId, 'botProfiles' => [2 => 'roguelike']]));
checkRoguelike(FaBBotAct(2) && ((FaBStackTop()->CardID ?? '') === 'overload_blue'
    || FaBChoiceRefs(2, 'CombatChain', ['base' => 'overload'])),
    'Belcher preferred a zero-power Gore Belching after exhausting its deck');
echo "Validated Belcher’s alternative attack after deck exhaustion.\n";
