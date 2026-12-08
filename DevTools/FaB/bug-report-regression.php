<?php

require_once __DIR__ . '/../../FaBSim/GeneratedCode/GeneratedCardDictionaries.php';
require_once __DIR__ . '/../../FaBSim/GamestateParser.php';
require_once __DIR__ . '/../../FaBSim/ZoneAccessors.php';
require_once __DIR__ . '/../../FaBSim/ZoneClasses.php';
require_once __DIR__ . '/../../Core/CoreZoneModifiers.php';
require_once __DIR__ . '/../../Core/DecisionQueueController.php';
require_once __DIR__ . '/../../FaBSim/Custom/CustomInput.php';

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

resetReportGame();
$hand = AddHand(1, 'glint_the_quicksilver_blue');
$top = AddDeck(1, 'head_jab_blue');
$sink = AddCombatChain(1, CardID: 'sink_below_red', Owner: 1, Controller: 1);
FaBRunSourceMacro('ResolveCard', 1, $sink->CardID, ['mzID' => 'p1CombatChain-0']);
checkReportRegression(GetDecisionQueue(1)[0]->Type === 'MZMAYCHOOSE', 'Sink Below did not offer an optional prompt.');
CustomWidgetInput(1, '', 'Pass');
checkReportRegression(!FaBHasPendingDecision() && FaBFindUID($hand->UniqueID)['zone'] === 'Hand'
    && FaBFindUID($top->UniqueID)['zone'] === 'Deck', 'Pass performed Sink Below’s optional bottom and draw.');
DecisionQueueController::AddDecision(1, 'MZCHOOSE', 'p1Hand-0', 1, 'Choose_card');
CustomWidgetInput(1, '', 'Pass');
checkReportRegression(GetDecisionQueue(1)[0]->Type === 'MZCHOOSE', 'Pass dismissed a mandatory choice.');

resetReportGame('rhinar');
$victim = AddHand(2, 'head_jab_red');
AddHand(1, 'clearing_bellow_blue');
checkReportRegression(DoPlayCard(1, 'p1Hand-0') && DoResolveCard(1, 'Stack-0'), 'Could not resolve Clearing Bellow.');
$banished = FaBFindUID($victim->UniqueID);
checkReportRegression($banished['zone'] === 'Banish' && $banished['object']->FaceDown
    && $banished['object']->ReturnAtEndTurn, 'Clearing Bellow did not intimidate a card until end of turn.');

foreach (['polar_blast_red' => 3, 'polar_blast_yellow' => 2, 'polar_blast_blue' => 1] as $card => $cost) {
    foreach (['0', '1'] as $answer) {
        resetReportGame('lexi');
        AddResources(1, 3);
        AddResources(2, $cost);
        AddHand(1, $card);
        checkReportRegression(DoPlayCard(1, 'p1Hand-0') && DoResolveCard(1, 'Stack-0'), 'Could not play Polar Blast.');
        answerReportChoice(1, 'p2Hero-0');
        checkReportRegression(GetDecisionQueue(2)[0]->Type === 'MZMODAL', 'Polar Blast did not offer the opponent payment.');
        answerReportChoice(2, $answer);
        $hasDominate = static fn(int $p) => count(array_filter(FaBWTREffects($p),
            static fn(array $effect) => in_array('DOMINATE', $effect['tags'] ?? [], true))) > 0;
        checkReportRegression(!$hasDominate(2) && $hasDominate(1) === ($answer === '0')
            && intval(GetResources(2)) === ($answer === '0' ? $cost : 0),
            'Polar Blast gave Dominate to the wrong seat or ignored payment.');
    }
}

resetReportGame('lexi');
$arsenal = AddArsenal(1, 'electrify_red', FaceDown: 1);
checkReportRegression(FaBWTRActivate(1, 'p1Hero-0') && !FaBHasPendingDecision()
    && intval($arsenal->FaceDown) === 0, 'Lexi asked which card to turn face up with one legal arsenal card.');

resetReportGame('lexi');
$GLOBALS['playerID'] = 1;
AddWeapons(1, 'voltaire_strike_twice');
AddResources(1, 2);
for ($use = 0; $use < 2; ++$use) {
    checkReportRegression(ActionMap('p1Weapons-0') && FaBStackTop()?->CardID === 'voltaire_strike_twice'
        && !FaBHasPendingDecision(), 'Voltaire prompted for a use counter instead of activating.');
    DoResolveCard(1, 'Stack-0');
    DecisionQueueController::CleanupRemovedCards();
}
checkReportRegression(!FaBWTRCanActivate(1, 'p1Weapons-0'), 'Voltaire allowed a third activation.');

resetReportGame('bravo');
AddHand(1, 'rally_the_rearguard_red');
AddHand(1, 'chokeslam_blue');
checkReportRegression(DoPlayCard(1, 'p1Hand-0') && !FaBHasPendingDecision()
    && DoPitchCard(1, 'p1Hand-1') && FaBStackTop()?->CardID === 'rally_the_rearguard_red',
    'Rally the Rearguard required its defending discard cost to attack.');

resetReportGame('arakni_solitary_confinement');
AddDeck(2, 'ravenous_rabble_red', Owner: 2, Controller: 2);
FaBOUTInfiltrate(1, 2);
$stolen = FaBIdentityFromMZ('p2Banish-0')['object'];
$state = FaBGetState();
$state['combatOpen'] = true;
FaBSetState($state);
FaBCloseCombatChain();
checkReportRegression(CanPlayCard(1, 'p2Banish-0') && FaBPlayerHasPriorityAction(1)
    && !empty(json_decode(FaBSelectionMetadata($stolen), true)['color']),
    'Closing combat lost Infiltrate permission or omitted the playable card highlight.');
FaBOUTEndPermissions(1);
SetTurnNumber(3);
FaBOUTEndPermissions(2);
SetTurnNumber(4);
FaBSetState(FaBResetWindowState());
checkReportRegression(CanPlayCard(1, 'p2Banish-0'), 'Infiltrate permission failed to last through the next turn.');
checkReportRegression(DoPlayCard(1, 'p2Banish-0') && intval(FaBStackTop()?->Owner) === 2
    && empty(FaBGetState()['outInfiltrate'][$stolen->UniqueID]), 'Stolen play lost ownership or retained spent permission.');

resetReportGame('arakni_solitary_confinement');
$draw = AddDeck(1, 'spike_with_bloodrot_red');
FaBWTRCreateArena(1, 'ponder');
checkReportRegression(FaBPassPriority(1) && FaBPassPriority(2)
    && FaBFindUID($draw->UniqueID)['zone'] === 'Hand'
    && FaBCanArsenal(1, 'p1Hand-0') && FaBArsenalCard(1, 'p1Hand-0'),
    'An empty-handed player could not arsenal the card drawn from Ponder.');

resetReportGame('arakni_solitary_confinement');
$draw = AddDeck(1, 'spike_with_bloodrot_red');
FaBWTRCreateArena(1, 'ponder');
FaBWTRCreateArena(1, 'frailty');
checkReportRegression(FaBPassPriority(1) && FaBPassPriority(2)
    && !FaBCanArsenal(1, 'p1Hand-0') && GetDecisionQueue(1)[0]->Tooltip === 'Choose_end_phase_trigger',
    'The arsenal step opened while beginning-of-end triggers were waiting.');
answerReportChoice(1, 'p1Arena-1');
answerReportChoice(1, 'p1Arena-0');
GameAfterEngineAction('CHOICE', true);
checkReportRegression(FaBFindUID($draw->UniqueID)['zone'] === 'Hand' && FaBCanArsenal(1, 'p1Hand-0'),
    'Ponder and Frailty failed to finish before the arsenal step.');

resetReportGame('lexi');
$storm = AddHand(1, 'ice_storm_red');
$ice = AddHand(1, 'channel_lake_frigid_blue');
$lightning = AddHand(1, 'lightning_press_blue');
checkReportRegression(DoPlayCard(1, 'p1Hand-0'), 'Could not play Ice Storm.');
$choice = EngineRemapZoneForSave(GetDecisionQueue(1), 'DecisionQueue', 1)[0];
checkReportRegression($choice->Param === 'p1Hand-0' && $choice->Tooltip === 'Reveal_Ice_to_fuse',
    'Ice Storm kept the old hand index after staging itself on the stack.');
SaveVersion(2);
LoadVersion(2, 0);
answerReportChoice(1, FaBFindUID($ice->UniqueID)['mzID']);
SaveVersion(2);
LoadVersion(2, 1);
answerReportChoice(1, FaBFindUID($lightning->UniqueID)['mzID']);
checkReportRegression(FaBELEFused($storm->UniqueID) && FaBGetState()['pendingPayment'] === null,
    'Ice Storm did not complete both reveals after hand compaction.');

resetReportGame('lexi');
AddWeapons(1, 'voltaire_strike_twice');
$arrow = AddArsenal(1, 'flake_out_yellow');
$reveal = AddHand(1, 'channel_lake_frigid_blue');
$pitch = AddHand(1, 'read_the_glide_path_blue');
checkReportRegression(DoPlayCard(1, 'p1Arsenal-0'), 'Could not play Flake Out.');
answerReportChoice(1, 'p1Hand-0');
checkReportRegression(!CanPitchCard(1, 'p1Hand-0') && DoPitchCard(1, 'p1Hand-1')
    && FaBELEFused($arrow->UniqueID) && FaBFindUID($reveal->UniqueID)['zone'] === 'Hand'
    && FaBFindUID($pitch->UniqueID)['zone'] === 'Pitch',
    'Flake Out let its reserved reveal pay for the same play.');

resetReportGame('lexi');
AddWeapons(1, 'voltaire_strike_twice');
$arrow = AddArsenal(1, 'dazzling_crescendo_yellow');
AddHand(1, 'lightning_press_blue');
FaBELEAdd(1, 'WEAVE_Lightning', 3);
checkReportRegression(DoPlayCard(1, 'p1Arsenal-0'), 'Could not play Dazzling Crescendo.');
answerReportChoice(1, 'p1Hand-0');
checkReportRegression(FaBELEFused($arrow->UniqueID) && in_array('GO_AGAIN', FaBStackTop()->TurnEffects, true),
    'A fused arrow did not receive go again.');

echo "FaBSim bug report regression checks passed.\n";
