<?php

require_once __DIR__ . '/../../FaBSim/GeneratedCode/GeneratedCardDictionaries.php';
require_once __DIR__ . '/../../FaBSim/GamestateParser.php';
require_once __DIR__ . '/../../FaBSim/ZoneAccessors.php';
require_once __DIR__ . '/../../FaBSim/ZoneClasses.php';
require_once __DIR__ . '/../../Core/CoreZoneModifiers.php';
require_once __DIR__ . '/../../Core/DecisionQueueController.php';

function checkReportRegression(bool $condition, string $message): void {
    if (!$condition) throw new RuntimeException($message);
}

function resetReportGame(string $hero = 'bravo', string $opponent = 'fai'): void {
    InitializeGamestate();
    SetSeatOrder('12');
    SetLiveSeats('12');
    SetTurnPlayer(1);
    SetTurnNumber(2);
    SetCurrentPhase('MAIN');
    SetPriorityPlayer(1);
    foreach ([1 => $hero, 2 => $opponent] as $seat => $id) {
        AddHero($seat, CardID: $id, Owner: $seat, Controller: $seat);
        AddHealth($seat, 20);
        SetShortcutPreferencesState($seat, ['holdPriority' => true,
            'windows' => array_fill_keys(array_keys(GetShortcutWindowRegistry()), false)]);
    }
    AddActionPoints(1, 1);
}

function answerReportChoice(int $player, string $answer): void {
    $queue = new DecisionQueueController();
    checkReportRegression($queue->NextDecision($player) !== null, 'Expected a pending choice.');
    $queue->PopDecision($player);
    $queue->ExecuteStaticMethods($player, $answer);
}

FaBRoguelikeRegisterCards();
resetReportGame();
AddHand(1, 'draw_a_crowd_blue');
$departing = AddHand(1, 'distant_rumbling_blue');
$target = AddHand(1, 'buckling_blow_red');
FaBMoveUID($departing->UniqueID, 'Arena', 1);
DecisionQueueController::AddDecision(1, 'MZCHOOSE', 'p1Hand-0&p1Hand-2', 1, 'Put_card_fifth_from_top');
$queued = GetDecisionQueue(1);
$saved = EngineRemapZoneForSave($queued, 'DecisionQueue', 1);
checkReportRegression($saved[0]->Param === 'p1Hand-0&p1Hand-1' && $queued[0]->Param === 'p1Hand-0&p1Hand-2',
    'Saving a choice did not translate the card index without mutating the live prompt.');
DecisionQueueController::CleanupRemovedCards();
checkReportRegression(GetDecisionQueue(1)[0]->Param === 'p1Hand-0&p1Hand-1'
    && FaBIdentityFromMZ('p1Hand-1')['object']->UniqueID === $target->UniqueID,
    'Live compaction dropped the intended Distant Rumbling card.');

resetReportGame();
AddArena(1, 'surface_shaking_blue');
$first = AddHand(1, 'stamp_authority_blue');
$second = AddHand(1, 'disable_red');
AddDeck(1, 'draw_a_crowd_blue');
AddDeck(1, 'buckling_blow_red');
FaBRunSourceMacro('ResolveAbility', 1, 'surface_shaking_blue', ['mzID' => 'p1Arena-0', 'rosTarget' => 2]);
answerReportChoice(1, 'p1Hand-0&p1Hand-1');
$cards = array_map(fn($ref) => FaBIdentityFromMZ($ref)['object']->UniqueID, FaBChoiceRefs(1, 'Deck'));
checkReportRegression($cards === [$first->UniqueID, $second->UniqueID] && FaBHandCount(1) === 2,
    'Surface Shaking failed to put both selected cards on bottom and draw twice.');

resetReportGame('arakni_solitary_confinement');
AddArsenal(1, 'malign_yellow');
AddHand(1, 'prowl_red');
AddHand(2, 'head_jab_red');
$codex = AddStack(CardID: 'codex_of_bloodrot_yellow', Owner: 1, Controller: 1, Kind: 'ACTION');
FaBRunSourceMacro('ResolveCard', 1, $codex->CardID, ['mzID' => 'Stack-0']);
checkReportRegression(!GetDecisionQueue(1) && count(GetDecisionQueue(2)) === 2,
    'Codex asked the caster to use an occupied arsenal.');
answerReportChoice(2, 'p2Hand-0');
checkReportRegression(count(FaBChoiceRefs(1, 'Arena', ['base' => 'ponder'])) === 1
    && count(FaBChoiceRefs(2, 'Arena', ['base' => 'bloodrot_pox'])) === 1
    && count(FaBChoiceRefs(2, 'Arsenal')) === 1, 'Codex did not finish for both seats.');

resetReportGame('viserai', 'bravo');
AddHand(1, 'chokeslam_red');
AddHand(1, 'arknight_shard_blue');
AddHand(1, 'debilitate_red');
checkReportRegression(DoPlayCard(1, 'p1Hand-0') && DoPitchCard(1, 'p1Hand-1') && DoPitchCard(1, 'p1Hand-2'),
    'Could not pay for an attack with Arknight Shard.');
$layer = FaBStackTop();
checkReportRegression($layer->CardID === 'arknight_shard_blue' && FaBARCRunechants(1) === 0,
    'Arknight Shard created a Runechant before resolving its pitch trigger.');
DoResolveCard(1, FaBFindUID($layer->UniqueID)['mzID']);
checkReportRegression(FaBARCRunechants(1) === 1 && FaBStackTop()->CardID === 'chokeslam_red',
    'Arknight Shard did not leave its Runechant for the next attack.');

resetReportGame();
AddArsenal(1, CardID: 'gorganian_tome', FaceDown: 1);
AddGraveyard(1, 'gorganian_tome');
AddGraveyard(2, 'gorganian_tome', FaceDown: 1);
foreach (['head_jab_red', 'head_jab_yellow', 'head_jab_blue'] as $id) AddDeck(1, $id);
checkReportRegression(DoPlayCard(1, 'p1Arsenal-0'), 'Could not play Tome from arsenal.');
DoResolveCard(1, FaBFindUID(FaBStackTop()->UniqueID)['mzID']);
checkReportRegression(FaBHandCount(1) === 2
    && count(FaBChoiceRefs(1, 'Graveyard', ['base' => 'gorganian_tome'])) === 2,
    'A Tome played from arsenal did not enter the graveyard face up or counted a private copy.');

resetReportGame('lexi', 'rogue016');
$state = FaBGetState();
$state['roguelikeRun'] = 'test';
FaBSetState($state);
AddWeapons(1, 'voltaire_strike_twice');
AddWeapons(2, 'red_liner');
AddArsenal(1, 'fate_foreseen_red');
AddArsenal(2, 'take_aim_red');
AddHand(1, 'dazzling_crescendo_blue');
AddDeck(2, 'release_the_tension_red');
checkReportRegression(FaBRoguelikeStalemate($state), 'The ranger encounter stayed open with neither side able to attack.');
AddDeck(2, 'searing_shot_red');
checkReportRegression(!FaBRoguelikeStalemate($state), 'A remaining bot arrow did not prevent a premature draw.');

resetReportGame('fai', 'rogue014');
$state = FaBGetState();
$state['roguelikeRun'] = 'test';
FaBSetState($state);
AddWeapons(1, 'searing_emberblade');
AddEquipment(1, 'ironrot_plate');
AddArena(1, 'rogue606');
checkReportRegression(FaBPassPriority(1, true) && FaBPassPriority(2, true)
    && intval(GetWinner()) === FAB_ROGUELIKE_DRAW, 'Exhausted encounter continued past both passes.');

resetReportGame();
SetPriorityPlayer(2);
$attack = AddCombatChain(1, CardID: 'chokeslam_red', Role: 'ATTACK', ChainLink: 1, Owner: 1, Controller: 1);
$plate = AddCombatChain(2, CardID: 'ironhide_plate', Role: 'DEFENSE', ChainLink: 1,
    FromZone: 'Equipment', Owner: 2, Controller: 2);
$helm = AddCombatChain(2, CardID: 'ironhide_helm', Role: 'DEFENSE', ChainLink: 1,
    FromZone: 'Equipment', Owner: 2, Controller: 2);
AddHand(2, 'driving_blade_yellow');
AddHand(2, 'overpower_blue');
$state = array_replace(FaBGetState(), ['attacker' => 1, 'defender' => 2, 'attackUID' => $attack->UniqueID,
    'combatOpen' => true, 'combatStep' => 'DEFEND', 'chainLink' => 1, 'window' => 'DEFEND_DECLARE',
    'declaredBlockUIDs' => [$plate->UniqueID, $helm->UniqueID]]);
FaBSetState($state);
checkReportRegression(FaBPassPriority(2, true), 'Could not finish declaring Ironhide blocks.');
answerReportChoice(2, '1');
checkReportRegression(GetDecisionQueue(2)[0]->Tooltip === 'Pitch_for_equipment', 'First Ironhide skipped payment.');
answerReportChoice(2, 'p2Hand-0');
answerReportChoice(2, '1');
checkReportRegression(!GetDecisionQueue(2) && intval(GetResources(2)) === 0 && count(FaBChoiceRefs(2, 'Pitch')) === 1
    && in_array('WTR_DEFENSE:2', $plate->TurnEffects, true) && in_array('WTR_DEFENSE:2', $helm->TurnEffects, true),
    'Second Ironhide did not pay from the resource left over from the first.');

resetReportGame('lexi', 'rogue023');
$attack = AddCombatChain(1, CardID: 'ball_lightning_red', Role: 'ATTACK', ChainLink: 1, Owner: 1, Controller: 1);
$state = array_replace(FaBGetState(), ['roguelikeRun' => 'test', 'attacker' => 1, 'defender' => 2,
    'attackUID' => $attack->UniqueID, 'combatOpen' => true, 'chainLink' => 1]);
FaBSetState($state);
AddArena(1, 'rogue705');
FaBWTRAddEffect(1, 'ROGUE_WHETSTONE', 1);
FaBWTRTag($attack, 'WTR_POWER:1');
checkReportRegression(FaBAttackPower(FaBGetState()) === 7, 'Magnifying Glass combined two separate power gains.');
FaBCRUAdd(1, 'CHOKESLAM');
checkReportRegression(FaBAttackPower(FaBGetState()) === 3, 'Magnifying Glass bypassed Chokeslam.');

echo "FaBSim bug report regression checks passed.\n";
