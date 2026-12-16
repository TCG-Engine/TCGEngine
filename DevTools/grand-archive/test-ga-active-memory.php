<?php
chdir(dirname(__DIR__, 2));
require 'Core/EngineActionRunner.php';
EngineLoadRootRuntime('GrandArchiveSim');
$checks = 0;
function amCheck($ok, $message) {
    global $checks;
    if (!$ok) throw new RuntimeException($message);
    ++$checks;
}
function amReset($seat) {
    global $playerID;
    InitializeGamestate();
    $playerID = $seat;
    foreach ([1, 2] as $p) {
        AddField($p, 'LMyKyVC2O9', Owner: $p, Controller: $p);
        $q = &GetDecisionQueue($p); $q = [];
    }
}
foreach ([1, 2] as $seat) {
    amReset($seat);
    $poise = AddField($seat, 'oBkxedexOT', Owner: $seat, Controller: $seat);
    $essence = AddField($seat, '9WQZUGyMDr', Owner: $seat, Controller: $seat);
    $other = AddField(3-$seat, 'oBkxedexOT', Owner: 3-$seat, Controller: 3-$seat);
    amCheck(HasActiveMemory($poise), 'Poise has generated Active Memory');
    amCheck(HasActiveMemory($essence), 'Neos Essence has generated Active Memory');
    amCheck(GetMaterializeFloatingChoices($seat) === 'myField-1&myField-2', 'Only controlled Active Memory offered');
    amCheck(CountAvailableMaterializeMemoryPayments($seat) === 2, 'Affordability includes Active Memory');
    AddTurnEffect('myField-1', 'NO_ABILITIES');
    amCheck(!HasActiveMemory($poise), 'Suppression disables payment ability');
    amCheck(CountAvailableMaterializeMemoryPayments($seat) === 1, 'Suppressed ability cannot fund materialization');
    $poise->TurnEffects = [];
    AddTurnEffect('myField-1', 'IMMORTALITY_NEXT_TURN');
    amCheck(CountAvailableMaterializeMemoryPayments($seat) === 1, 'Unsacrificable objects cannot fund materialization');
    $poise->TurnEffects = [];
    $q = &GetDecisionQueue($seat); $q = [];
    QueueMaterializeFloatingPaymentChoice($seat, 2);
    $legal = GABotLegalActions('active-memory-test', $seat);
    $action = GABotChooseAction($legal['actions'], $legal);
    amCheck(count(explode('&', $action['cardID'])) === 2, 'Bot pays with field objects when memory is insufficient');
    AddMemory($seat, 'ddv1au7t9m'); AddMemory($seat, 'ddv1au7t9m');
    $action = GABotChooseAction($legal['actions'], $legal);
    amCheck($action['cardID'] === '-', 'Bot preserves field objects when ordinary memory suffices');
    $q = [];
    $paidRemaining = $customDQHandlers['PAYFLOATING']($seat, ['3'], 'theirField-1&myField-0&myField-1&myField-1&myField-2');
    amCheck($paidRemaining === 1, 'Exactly two valid distinct sacrifices pay two');
    amCheck($poise->removed && $essence->removed && !$other->removed, 'Only selected controlled objects sacrificed');
    amCheck(count(GetBanish($seat)) === 0, 'Active Memory is not banished');
    amCheck(in_array('oBkxedexOT', array_map(fn($o) => $o->CardID, GetGraveyard($seat))), 'Non-token sacrifice reaches graveyard');
    amCheck(intval(DecisionQueueController::GetVariable('MemoryCost')) === 1, 'Remaining cost is preserved');

    amReset($seat);
    $a = AddField($seat, 'oBkxedexOT', Owner: $seat, Controller: $seat);
    $b = AddField($seat, 'oBkxedexOT', Owner: $seat, Controller: $seat);
    amCheck($customDQHandlers['PAYFLOATING']($seat, ['1'], 'myField-1&myField-2') === 0, 'Payment capped at amount owed');
    amCheck($a->removed && !$b->removed, 'Excess choice is not sacrificed');
    amCheck($customDQHandlers['PAYFLOATING']($seat, ['2'], '-') === 2, 'Optional payment may be declined');
    amCheck(!$b->removed, 'Declining preserves object');

    amReset($seat);
    $float = AddGraveyard($seat, 'Z4c8gfEFJV');
    $a = AddField($seat, 'oBkxedexOT', Owner: $seat, Controller: $seat);
    amCheck($customDQHandlers['PAYFLOATING']($seat, ['2'], 'myGraveyard-0&myField-1') === 0, 'Mixed Floating and Active Memory pays cost');
    amCheck(count(GetBanish($seat)) === 1 && GetBanish($seat)[0]->CardID === 'Z4c8gfEFJV', 'Floating Memory still banishes');
    amCheck($a->removed, 'Mixed payment sacrifices Active Memory');
}
echo "Active Memory: $checks checks passed\n";
