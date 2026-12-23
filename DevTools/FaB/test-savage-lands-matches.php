<?php

// Run from the repo root with php DevTools/FaB/test-savage-lands-matches.php.
// Pass encounter IDs to run a subset of the matchup matrix.
putenv('FAB_ROGUELIKE_CONTENT_PACK_1=1');
$repo = dirname(__DIR__, 2);
require $repo . '/FaBSim/GeneratedCode/GeneratedCardDictionaries.php';
require $repo . '/FaBSim/GamestateParser.php';
require $repo . '/FaBSim/ZoneAccessors.php';
require $repo . '/FaBSim/ZoneClasses.php';
require_once $repo . '/FaBSim/TurnController.php';
require_once $repo . '/Core/CoreZoneModifiers.php';

function loadSavageLandsMatch(array $plan, string $profile): void {
    foreach ([1 => $plan['deck'], 2 => $plan['opponentDeck']] as $seat => $deck) {
        AddHero($seat, CardID: $deck['hero'], Owner: $seat, Controller: $seat);
        AddHealth($seat, $plan['health'][$seat]);
        foreach ($deck['equipment'] as $card) AddEquipment($seat, CardID: $card, Owner: $seat, Controller: $seat);
        foreach ($deck['weapons'] as $card) AddWeapons($seat, CardID: $card, Owner: $seat, Controller: $seat);
        foreach ($deck['mainDeck'] as $card) AddDeck($seat, CardID: $card);
        $cards = &GetDeck($seat);
        EngineShuffle($cards);
        unset($cards);
        if ($deck['hero'] === 'dash') DecisionQueueController::AddDecision($seat, 'CUSTOM', 'FAB_ARC_SETUP', 1);
        elseif ($deck['hero'] === 'fai') FaBFaiSetup($seat, true);
        else DoDrawCard($seat, intval(CardIntelligence($deck['hero'])), openingHand: true);
    }
    FaBSetState(array_replace(FaBGetState(), ['roguelikeRun' => $plan['runId'], 'roguelikeSeatKeyHash' => str_repeat('2', 64),
        'roguelikeEncounter' => ['act' => 'savage_lands', 'washedScent' => $plan['washedScent']],
        'botProfiles' => [1 => $profile, 2 => $plan['botProfile']]]));
    FaBRoguelikeSetup(2);
    FaBRoguelikeEquipPowers(1, $plan['powers']);
    if ($plan['deck']['hero'] === 'dash') {
        SetCurrentPhase('ROGUELIKE_SETUP');
        $queue = new DecisionQueueController();
        $queue->ExecuteStaticMethods(1);
        if (FaBHasPendingDecision()) {
            $choice = $queue->PopDecision(1);
            if ($choice->Type !== 'MZMAYCHOOSE') throw new RuntimeException('Unexpected Dash setup');
            $refs = explode('&', $choice->Param);
            $driver = array_filter($refs, fn($ref) => FaBWTRBase(FaBIdentityFromMZ($ref)['object']->CardID) === 'hyper_driver');
            $queue->ExecuteStaticMethods(1, reset($driver) ?: $refs[0]);
        }
        // Some starting items (e.g. Boom Grenade) add decisions before the first draw.
        for ($i = 0; $i < 12 && GetCurrentPhase() === 'ROGUELIKE_SETUP' && FaBHasPendingDecision(); ++$i) {
            if (!ProcessBotControllerStep(1, 'FaBSim')['applied']) throw new RuntimeException('Dash item decision stalled');
        }
        if (FaBHandCount(1) < 1 || GetCurrentPhase() === 'ROGUELIKE_SETUP') throw new RuntimeException('Dash setup incomplete');
    } else StartOfTurnPhase();
}

FaBRoguelikeRegisterCards();
// One isolated PHP process per fight. The JS campaign runner owns all persistent run state.
if (($argv[1] ?? '') === '--campaign-battle') {
    $input = json_decode(stream_get_contents(STDIN), true, 64, JSON_THROW_ON_ERROR);
    InitializeGamestate();
    SetRandomCounter($input['seed']);
    SetSeatOrder('12');
    SetLiveSeats('12');
    SetTurnPlayer(1);
    SetPriorityPlayer(1);
    SetTurnNumber(1);
    SetCurrentPhase('MAIN');
    $plan = FaBRoguelikeEncounter($input + ['runId' => str_repeat('1', 32)]);
    $profile = match ($input['hero']) {
        'fai', 'lexi', 'arakni' => $input['hero'], 'dash' => 'maxx', default => 'roguelike',
    };
    loadSavageLandsMatch($plan, $profile);
    for ($step = 0; !GetWinner() && $step < 1400 && GetTurnNumber() <= 60; ++$step) {
        $pending = BotControllerPendingPlayerForClient();
        if (!$pending || !ProcessBotControllerStep(1, 'FaBSim')['applied']) {
            throw new RuntimeException('Controller stalled on ' . (GetDecisionQueue($pending)[0]->Tooltip ?? FaBGetState()['window']));
        }
    }
    if (!GetWinner()) {
        $snapshot = [GetTurnNumber(), FaBGetState()['window'], $step];
        foreach ([1, 2] as $seat) {
            foreach (['Deck', 'Hand', 'Arsenal', 'Arena', 'Weapons', 'Pitch', 'Banish'] as $zone) {
                $snapshot[$seat + 2][$zone] = array_map(fn($ref) => FaBIdentityFromMZ($ref)['object']->CardID,
                    FaBChoiceRefs($seat, $zone));
            }
        }
        throw new RuntimeException('Match cap reached against ' . $input['opponent'] . ' ' . json_encode($snapshot));
    }
    echo json_encode(['winner' => intval(GetWinner()), 'health' => intval(GetHealth(1)), 'turns' => intval(GetTurnNumber())]);
    exit;
}
$content = FaBRoguelikeContent();
$act = $content['world']['regions']['savage_lands']['act'];
$rounds = $act['rounds'];
foreach ($act['detours'] as $round => $pool) $rounds[$round] += $pool;
$builds = [
    ['bravo', 'everfest_showman', 'roguelike', ['rogue605', 'rogue701', 'rogue709']],
    ['fai', 'travelling_duo', 'fai', ['rogue603', 'rogue707', 'rogue709']],
    ['lexi', 'roadside_bandit', 'lexi', ['rogue605', 'rogue702', 'rogue709']],
];
$failed = false;
foreach ($rounds as $round => $pool) foreach (array_keys($pool) as $opponent) {
    if (isset($argv[1]) && !in_array($opponent, array_slice($argv, 1), true)) continue;
    $report = ['started' => 0, 'wins' => 0, 'losses' => 0, 'draws' => 0, 'capped' => 0, 'stalls' => [],
        'idle' => 0, 'turns' => 0, 'attacks' => [], 'effects' => [], 'peak' => 0, 'capStates' => []];
    foreach ($builds as [$hero, $background, $profile, $powers]) foreach ([1, 2] as $seed) {
        InitializeGamestate();
        SetRandomCounter(1000 * $seed);
        SetSeatOrder('12');
        SetLiveSeats('12');
        SetTurnPlayer(1);
        SetPriorityPlayer(1);
        SetTurnNumber(1);
        SetCurrentPhase('MAIN');
        $starter = $content['heroes'][$hero];
        $build = $starter['backgrounds'][$background];
        $plan = FaBRoguelikeEncounter(['runId' => str_repeat('1', 32), 'hero' => $hero, 'background' => $background,
            'opponent' => $opponent, 'round' => $round, 'health' => $starter['startHealth'],
            'act' => 'savage_lands', 'campaign' => 'savage_lands',
            'powers' => array_slice($powers, 0, 1 + intdiv($round, 3)),
            'deck' => [...$starter['core'], ...$build['cards'], ...array_slice($starter['rewards'], 0, $round)],
            'gear' => [...$build['gear'], 'ironrot_plate', ...($round >= 3 ? ['ironrot_helm'] : [])]]);
        loadSavageLandsMatch($plan, $profile);
        $seen = $turnsWithAttack = $seenLayers = [];
        $rubble = 1;
        $might = 0;
        $observedTurns = [];
        $stalled = false;
        ++$report['started'];
        for ($step = 0; $step < 700 && !GetWinner() && GetTurnNumber() <= 26; ++$step) {
            $state = FaBGetState();
            $turn = intval(GetTurnNumber());
            $turnPlayer = intval(GetTurnPlayer());
            // Instant resolutions can escape stack sampling. Observe persistent results too.
            if ($opponent === 'rogue044') {
                $current = intval(FaBObjectCounters(GetHero(2)[0])['RUBBLE'] ?? 0);
                if ($rubble === 2 && $current === 0) $report['avalanches'] = ($report['avalanches'] ?? 0) + 1;
                $rubble = $current;
            }
            if ($opponent === 'rogue048') {
                if (!isset($observedTurns[$turn]) && in_array('cast_bones_red', $state['cardsPlayedThisTurn'][2] ?? [], true)) {
                    $observedTurns[$turn] = true;
                    $report['castBonesTurns'] = ($report['castBonesTurns'] ?? 0) + 1;
                }
                $current = count(FaBChoiceRefs(2, 'Arena', ['base' => 'might']));
                if (!$might && $current) $report['mightBursts'] = ($report['mightBursts'] ?? 0) + 1;
                $report['mightCreated'] = ($report['mightCreated'] ?? 0) + max(0, $current - $might);
                $might = $current;
            }
            if ($opponent === 'rogue040' && $turnPlayer === 2 && !isset($observedTurns[$turn])) {
                $observedTurns[$turn] = true;
                $phase = !empty($state['roguelikeEncounter']['stampedeCharged']) ? 'charged' :
                    ((FaBObjectCounters(GetHero(2)[0])['CHARGE'] ?? 0) === 2 ? 'interrupted' : 'resting');
                $report[$phase] = ($report[$phase] ?? 0) + 1;
            }
            $uid = intval($state['attackUID']);
            if ($uid && intval($state['attacker']) === 2 && !isset($seen[$uid])) {
                $attack = FaBFindUID($uid)['object'] ?? null;
                if ($attack !== null) {
                    $seen[$uid] = $turnsWithAttack[$turn] = true;
                    if ($opponent === 'rogue040' && in_array('WTR_POWER:3', (array)$attack->TurnEffects, true)) {
                        $report['chargedAttacks'] = ($report['chargedAttacks'] ?? 0) + 1;
                    }
                    $report['attacks'][$attack->CardID] = ($report['attacks'][$attack->CardID] ?? 0) + 1;
                    $report['peak'] = max($report['peak'], FaBAttackPower($state));
                }
            }
            foreach (GetStack() as $layer) {
                if (empty($layer->removed) && intval($layer->Controller) === 2 && !isset($seenLayers[$layer->UniqueID])) {
                    $seenLayers[$layer->UniqueID] = true;
                    $report['effects'][$layer->CardID] = ($report['effects'][$layer->CardID] ?? 0) + 1;
                }
            }
            $pending = BotControllerPendingPlayerForClient();
            if (!$pending || !ProcessBotControllerStep(1, 'FaBSim')['applied']) {
                $report['stalls'][] = [$hero, $seed, $turn, $pending, $state['window'], GetDecisionQueue($pending)[0]->Tooltip ?? ''];
                $stalled = $failed = true;
                break;
            }
            if ($turnPlayer === 2 && intval(GetTurnNumber()) !== $turn) {
                ++$report['turns'];
                if (empty($turnsWithAttack[$turn])) ++$report['idle'];
            }
        }
        if (!$stalled) {
            $outcome = match (intval(GetWinner())) {1 => 'wins', 2 => 'losses', FAB_ROGUELIKE_DRAW => 'draws', default => 'capped'};
            ++$report[$outcome];
            if ($outcome === 'capped') {
                $report['capStates'][] = [$hero, $seed, GetTurnNumber(), array_map(static fn($seat) => [
                    'life' => intval(GetHealth($seat)), 'deck' => count(FaBChoiceRefs($seat, 'Deck')),
                    'hand' => array_column(array_filter(GetHand($seat), fn($card) => empty($card->removed)), 'CardID'),
                    'arsenal' => array_column(array_filter(GetArsenal($seat), fn($card) => empty($card->removed)), 'CardID'),
                    'arena' => array_column(array_filter(GetArena($seat), fn($card) => empty($card->removed)), 'CardID'),
                ], [1, 2])];
            }
        }
    }
    echo $opponent, ' ', CardName($opponent), ' ', json_encode($report, JSON_UNESCAPED_UNICODE), PHP_EOL;
}
exit($failed ? 1 : 0);
