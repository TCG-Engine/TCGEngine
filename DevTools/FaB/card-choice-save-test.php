<?php

require_once __DIR__ . '/upf_test.php';
$failures = [];
$resetDuel = function (int $turn) use ($reset): void {
    $reset();
    SetSeatOrder('12');
    SetLiveSeats('12');
    SetTurnPlayer($turn);
    SetPriorityPlayer($turn);
    SetTurnNumber(10);
    $state = FaBGetState();
    $state['gameMode'] = 'BOT';
    FaBSetState($state);
};
$answer = function (int $seat, string $value): void {
    $queue = new DecisionQueueController();
    $queue->PopDecision($seat);
    $queue->ExecuteStaticMethods($seat, $value);
};

$saveRoot = sys_get_temp_dir() . '/fabsim-card-choice-' . bin2hex(random_bytes(8)) . '/';
$gameName = 'choices';
$saveDir = $saveRoot . 'Games/' . $gameName;
mkdir($saveDir, 0700, true);
try {
    foreach ([['over_flex_red', 'boltn_shot_red'], ['take_aim_red', 'winters_grasp_blue']] as $index => [$source, $chosenCard]) {
        $resetDuel(2);
        AddResources(2, 3);
        AddHand(2, CardID:$source, Owner:2, Controller:2);
        AddHand(2, CardID:'boltn_shot_red', Owner:2, Controller:2);
        AddHand(2, CardID:'winters_grasp_blue', Owner:2, Controller:2);
        if (!DoPlayCard(2, 'p2Hand-0') || !FaBStackTop()) throw new RuntimeException('Could not play ' . $source . '.');
        DoResolveCard(2, FaBFindUID(intval(FaBStackTop()->UniqueID))['mzID']);
        $check((GetDecisionQueue(2)[0]->Param ?? '') === 'p2Hand-1&p2Hand-2', 'Expected Reload after consuming the first hand slot.');
        WriteGamestate($saveRoot);
        ParseGamestate($saveRoot);
        $check((GetDecisionQueue(2)[0]->Param ?? '') === 'p2Hand-0&p2Hand-1', 'Reload refs were stale after hand compaction.');
        $answer(2, 'p2Hand-' . $index);
        $arsenal = GetArsenal(2)[0] ?? null;
        $check($arsenal?->CardID === $chosenCard && intval($arsenal->FaceDown) === 1, 'Reload failed to arsenal ' . $chosenCard . ' face down.');
    }

    foreach (['death_dealer', 'voltaire_strike_twice'] as $bow) {
        $resetDuel(2);
        AddWeapons(2, CardID:$bow, Owner:2, Controller:2, Status:2);
        AddHand(2, CardID:'polar_blast_blue', Owner:2, Controller:2);
        AddHand(2, CardID:'frazzle_yellow', Owner:2, Controller:2);
        AddHand(2, CardID:'electrify_blue', Owner:2, Controller:2);
        AddDeck(2, CardID:'buzz_bolt_red', Owner:2, Controller:2);
        if (!FaBWTRActivate(2, 'p2Weapons-0') || !DoPitchCard(2, 'p2Hand-0')) throw new RuntimeException('Could not pitch for '.$bow);
        DoResolveCard(2, FaBFindUID(intval(FaBStackTop()->UniqueID))['mzID']);
        $check((GetDecisionQueue(2)[0]->Param ?? '') === 'p2Hand-1', 'Expected the arrow before Hand compacted.');
        WriteGamestate($saveRoot);
        ParseGamestate($saveRoot);
        $check((GetDecisionQueue(2)[0]->Param ?? '') === 'p2Hand-0', 'Bow offered the wrong card after pitching.');
        $answer(2, 'p2Hand-0');
        $arsenal = GetArsenal(2)[0] ?? null;
        $check($arsenal?->CardID === 'frazzle_yellow' && intval($arsenal->FaceDown) === 0, 'Bow did not load the selected arrow.');
        if ($bow === 'voltaire_strike_twice') $answer(2, '0');
        else $check(count(FaBChoiceRefs(2, 'Hand', ['base'=>'buzz_bolt'])) === 1, 'Death Dealer did not draw.');
        $check(!FaBHasPendingDecision(), 'Bow left a choice pending.');
    }

    $resetDuel(2);
    $weapon = AddCombatChain(2, CardID:'merciless_battleaxe', Owner:2, Controller:2, Role:'ATTACK', ChainLink:1);
    AddDeck(2, CardID:'sink_below_red', Owner:2, Controller:2);
    AddHand(2, CardID:'stroke_of_foresight_blue', Owner:2, Controller:2)->Remove();
    FaBSetState(array_replace(FaBGetState(), ['attacker'=>2, 'defender'=>1, 'attackUID'=>intval($weapon->UniqueID), 'handBlockUIDs'=>[1]]));
    FaBRunSourceMacro('ResolveCard', 2, 'stroke_of_foresight_blue', ['mzID'=>'']);
    WriteGamestate($saveRoot);
    ParseGamestate($saveRoot);
    $check((GetDecisionQueue(2)[0]->Param ?? '') === 'p2Hand-0', 'Stroke of Foresight lost the drawn card during save.');
    GetDecisionQueue(2)[0]->Param = 'p2Hand-1'; // Earlier saves kept the index before compaction.
    $check(FaBBotAct(2) && FaBBotAct(2) && !FaBHasPendingDecision()
        && (GetDeck(2)[0]->CardID ?? '') === 'sink_below_red', 'Bot could not finish Stroke of Foresight.');

    $resetDuel(2);
    AddHand(2, CardID:'zap_blue', Owner:2, Controller:2);
    FaBRequestDiscard(2);
    WriteGamestate($saveRoot);
    ParseGamestate($saveRoot);
    $check(FaBBotAct(2) && FaBHandCount(2) === 0 && !FaBHasPendingDecision()
        && (GetGraveyard(2)[0]->CardID ?? '') === 'zap_blue', 'Bot stalled on a whole-hand mandatory discard.');

    $resetDuel(2);
    AddTemp(2, CardID:'sink_below_red', Owner:2, Controller:2)->Remove();
    $otherPromptCard = AddTemp(2, CardID:'zap_blue', Owner:2, Controller:2);
    AddDeck(2, CardID:'phoenix_flame_red', Owner:2, Controller:2);
    AddDeck(2, CardID:'sink_below_red', Owner:2, Controller:2);
    AddDeck(2, CardID:'phoenix_flame_red', Owner:2, Controller:2);
    $state = FaBGetState();
    $state['cardsPlayedThisTurn'][2] = ['rise_from_the_ashes_red', 'flamecall_awakening_red'];
    FaBSetState($state);
    FaBRunSourceMacro('AttackDeclared', 2, 'flamecall_awakening_red', ['mzID'=>'', 'attacker'=>2, 'defender'=>1]);
    WriteGamestate($saveRoot);
    ParseGamestate($saveRoot);
    $check((GetDecisionQueue(2)[0]->Param ?? '') === 'p2Temp-1&p2Temp-2', 'Flamecall did not offer only visible search candidates.');
    $answer(2, 'p2Temp-2');
    $check(count(FaBChoiceRefs(2, 'Hand', ['base'=>'phoenix_flame'])) === 1
        && count(FaBChoiceRefs(2, 'Deck', ['base'=>'phoenix_flame'])) === 1
        && FaBFindUID(intval($otherPromptCard->UniqueID))['zone'] === 'Temp'
        && !FaBHasPendingDecision(), 'Flamecall did not resolve its search cleanly.');

    $resetDuel(2);
    AddDeck(2, CardID:'phoenix_flame_red', Owner:2, Controller:2);
    $frame = DecisionQueueController::BeginAwaitFrame('flamecall_awakening_red:0:AttackDeclared', ['targets'=>'p2Deck-0']);
    DecisionQueueController::AddDecision(2, 'MZMAYCHOOSE', 'p2Deck-0', 1, 'Find_Phoenix_Flame');
    DecisionQueueController::AddDecision(2, 'CUSTOM', 'flamecall_awakening_red:0:AttackDeclared-await|'.$frame.'|3|chosen', 1);
    $answer(2, 'p2Deck-0');
    $check((GetHand(2)[0]->CardID ?? '') === 'phoenix_flame_red' && !FaBHasPendingDecision(),
        'Flamecall could not resume a search saved before regeneration.');

    foreach (['codex_of_frailty_yellow'=>'frailty', 'codex_of_inertia_yellow'=>'inertia'] as $codex => $token) {
        $reset();
        AddHand(2, CardID:'zap_blue', Owner:2, Controller:2);
        AddGraveyard(2, CardID:'phoenix_flame_red', Owner:2, Controller:2);
        AddDeck(2, CardID:'head_jab_red', Owner:2, Controller:2);
        FaBRunSourceMacro('ResolveCard', 1, $codex, ['mzID'=>'']);
        if ($token === 'frailty') $answer(2, 'p2Graveyard-0');
        WriteGamestate($saveRoot);
        ParseGamestate($saveRoot);
        $check((GetDecisionQueue(2)[0]->Tooltip ?? '') === 'Discard_card', 'Codex did not offer the opponent a discard.');
        $answer(2, 'p2Hand-0');
        $check(count(FaBMONArena(1, 'ponder')) === 1 && !FaBHasPendingDecision(), 'Codex lost its caster after an opponent answered.');
        foreach ([2, 3, 4] as $opponent) {
            $check(count(FaBMONArena($opponent, $token)) === 1, 'Codex assigned its token to the wrong player.');
        }
    }

    $resetDuel(2);
    $attack = AddCombatChain(2, CardID:'surgical_extraction_blue', Owner:2, Controller:2, Role:'ATTACK', ChainLink:1);
    $retained = AddHand(1, CardID:'wounding_blow_red', Owner:1, Controller:1);
    $banished = AddHand(1, CardID:'zap_blue', Owner:1, Controller:1);
    AddDeck(1, CardID:'zap_blue', Owner:1, Controller:1);
    $state = FaBGetState();
    $state = array_replace($state, ['attacker'=>2, 'defender'=>1, 'attackUID'=>intval($attack->UniqueID),
        'chainLink'=>1, 'combatOpen'=>true, 'combatStep'=>'REACTION', 'window'=>'REACTION',
        'attackTarget'=>['type'=>'HERO', 'player'=>1, 'uid'=>FaBUPRHeroUID(1), 'zone'=>'Hero']]);
    FaBSetState($state);
    FaBRunSourceMacro('Hit', 2, 'surgical_extraction_blue', ['mzID'=>'p2CombatChain-0', 'amount'=>4]);
    WriteGamestate($saveRoot);
    ParseGamestate($saveRoot);
    $check((GetDecisionQueue(2)[0]->Param ?? '') === 'p2Temp-0&p2Temp-1' && GetTemp(1) === [],
        'Surgical Extraction did not stage both cards privately for the attacker.');
    $answer(2, 'p2Temp-1');
    $check((FaBFindUID(intval($banished->UniqueID))['zone'] ?? '') === 'Banish'
        && (FaBFindUID(intval($retained->UniqueID))['zone'] ?? '') === 'Hand'
        && !FaBChoiceRefs(2, 'Temp') && !FaBHasPendingDecision(), 'Surgical Extraction left the choice pending or moved the wrong card.');
} finally {
    if (is_file($saveDir . '/Gamestate.txt')) unlink($saveDir . '/Gamestate.txt');
    rmdir($saveDir);
    rmdir($saveRoot . 'Games');
    rmdir($saveRoot);
}

if ($failures) {
    fwrite(STDERR, implode(PHP_EOL, $failures) . PHP_EOL);
    exit(1);
}
echo "Card choice save checks passed." . PHP_EOL;
