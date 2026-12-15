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
        checkRoguelike($plan['health'][2] === $enemyData['health'], "Wrong health for $opponent");
        checkRoguelike($plan['washedScent'] === ($act !== null && $opponent === 'rogue004'), "Wrong ford modifier for $opponent");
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
        if ($act !== null && in_array($opponent, ['rogue004', 'rogue033', 'rogue035'], true)) {
            if ($opponent === 'rogue035') FaBRoguelikeStartTurn(2);
            FaBCRUAdd(2, 'ATTACKS');
            $attack = (object)['CardID' => 'head_jab_red', 'TurnEffects' => []];
            FaBRoguelikeAttack(2, $attack);
            $expectedTag = $opponent === 'rogue004' ? 'WTR_POWER:-2' : 'ROGUE_BLOODROT';
            checkRoguelike(in_array($expectedTag, $attack->TurnEffects, true), "Missing signature attack for $opponent");
            if ($expectedTag === 'ROGUE_BLOODROT') {
                FaBRoguelikeHit(2, '', $attack, 1);
                checkRoguelike(count(FaBChoiceRefs(1, 'Arena', ['base' => 'bloodrot_pox'])) === 1,
                    "Signature hit failed to create Bloodrot for $opponent");
            }
            $state = FaBGetState();
            unset($state['roguelikeEncounter']['opened']);
            FaBSetState($state);
        }
        if ($opponent === 'rogue034') {
            FaBRoguelikeDamage(2, 3);
            checkRoguelike(empty(FaBGetState()['roguelikeEncounter']['strixScattered']), 'A small hit scattered the strix');
            FaBRoguelikeDamage(2, 4);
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
            checkRoguelike($enemyData['health'] === 18 && CardIntelligence($opponent) == 4
                && in_array('Guardian', CardTypes($opponent), true) && $deck['weapons'] === ['anothos'],
                'Avalanche Caller has the wrong stats or loadout');
            $pending = FaBFindUID(intval(FaBGetState()['pendingPayment']['uid'] ?? 0));
            checkRoguelike($pending && FaBWTRIsAttackAction($pending['object']), 'Avalanche Caller failed to open with an attack');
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
            $resolve(0, 7, 0);
            $resolve(7, 0, 0, 'ALLY');
            $resolve(4, 3, 1);
            $resolve(3, 4, 1);
            $resolve(0, 3, 1); // Prevention is not a full block.
            $resolve(7, 0, 2);
            $resolve(0, 8, 1);
            $resolve(5, 2, 2);
            checkRoguelike(GetHealth(1) == 20, 'Avalanche fired before three Rubble');
            // Let the bot's actual opening attack land on two Rubble.
            $power = FaBAttackPower(FaBGetState());
            checkRoguelike($power >= 4, 'Avalanche Caller opened below the Rockslide threshold');
            for ($step = 0; $step < 8 && FaBGetState()['attackUID']; ++$step) {
                if (intval(GetPriorityPlayer()) === 2) FaBBotAct(2);
                else FaBPassPriority(1);
                GameAfterEngineAction([], []);
            }
            checkRoguelike(GetHealth(1) == 20 - $power - 3 && empty(FaBObjectCounters(GetHero(2)[0])['RUBBLE']),
                'Avalanche did not deal three extra damage and clear Rubble');
            $resolve(7, 0, 1);
        }
        if ($opponent === 'rogue041') {
            $lead = (object)['CardID' => 'fervent_forerunner_red', 'TurnEffects' => []];
            if (!FaBCRUCount(2, 'ATTACKS')) FaBCRUAdd(2, 'ATTACKS');
            FaBRoguelikeHit(2, '', $lead, 1);
            FaBRoguelikeHit(2, '', $lead, 1);
            checkRoguelike(count(FaBChoiceRefs(2, 'Hand', ['base' => 'wounding_blow'])) === 1
                && in_array('GO_AGAIN', $lead->TurnEffects, true), 'The Scarbit Pair did not get exactly one follow-up');
        }
        if ($opponent === 'rogue042') {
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
