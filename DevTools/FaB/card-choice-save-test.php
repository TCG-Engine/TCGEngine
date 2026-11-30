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
