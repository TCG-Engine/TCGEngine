<?php
chdir(dirname(__DIR__, 2));
require 'Core/EngineActionRunner.php';
EngineLoadRootRuntime('GrandArchiveSim');
// This suite isolates activation infrastructure; test-ga-respark.php covers authored targets.
unset($activationTargetsAbilities['KSPb0OSqiu:0']);
$checks = 0;
function ariaCheck($ok, $message) {
    global $checks;
    if (!$ok) throw new RuntimeException($message);
    ++$checks;
}
function ariaReset($seat, $aria) {
    global $playerID;
    InitializeGamestate();
    $playerID = $seat;
    SetTurnPlayer($seat);
    SetCurrentPhase('MAIN');
    foreach ([1,2] as $p) {
        $champ = AddField($p, 'H7UiwwSLS5', Owner: $p, Controller: $p);
        $champ->Counters['aria'] = $aria;
        $champ->Subcards = ['LMyKyVC2O9'];
        $q = &GetDecisionQueue($p); $q = [];
    }
    $stack = &GetEffectStack(); $stack = [];
}
foreach ([1,2] as $seat) {
    ariaReset($seat, 1);
    $song = AddHand($seat, 'KSPb0OSqiu');
    ariaCheck(CalculateActivationAriaCost($seat, $song) === 2, 'Printed aria cost preserved');
    ariaCheck(CalculateActivationReserveCost($seat, $song) === 0, 'Aria is not a reserve payment');
    for ($i = 0; $i < 5; ++$i) AddHand($seat, 'ddv1au7t9m');
    ariaCheck(ActivationAffordabilityRefused($seat, $song, false), 'Hand cannot substitute for insufficient aria');
    ariaCheck(!ActivationAffordabilityRefused($seat, $song, true), 'Explicit free activation waives aria');
    DoActivateCard($seat, 'myHand-0');
    ariaCheck(!$song->removed && count(GetEffectStack()) === 0, 'Unaffordable activation leaves source untouched');
    ariaCheck(GetCounterCount(GetPlayerChampion($seat), 'aria') === 1, 'Refused activation does not spend aria');

    ariaReset($seat, 4);
    $song = AddHand($seat, 'KSPb0OSqiu');
    AddGlobalEffects($seat, 'XUCHANG_COST_INCREASE');
    ariaCheck(CalculateActivationAriaCost($seat, $song) === 4, 'Numeric tax increases aria');
    ariaCheck(CalculateActivationReserveCost($seat, $song) === 0, 'Numeric tax is not also charged in reserve');
    ariaCheck(GlobalEffectCount($seat, 'XUCHANG_COST_INCREASE') === 1, 'Preview preserves one-shot modifier');
    ariaCheck(!ActivationAffordabilityRefused($seat, $song, false), 'Exact aria payment is affordable with no reserve cards');
    DoActivateCard($seat, 'myHand-0');
    ariaCheck($song->removed, 'Paid Song enters activation flow: '.GetFlashMessage());
    ariaCheck(GetCounterCount(GetPlayerChampion($seat), 'aria') === 0, 'Aria deducted once including tax');
    ariaCheck(GetCounterCount(GetPlayerChampion(3-$seat), 'aria') === 4, 'Opponent counters untouched');
    ariaCheck(GlobalEffectCount($seat, 'XUCHANG_COST_INCREASE') === 0, 'Actual activation consumes one-shot tax');
    $stack = GetEffectStack();
    ariaCheck(count($stack) === 1 && intval($stack[0]->Counters['ariaPaid'] ?? -1) === 4, 'Stack persists payment amount');
    $queue = GetDecisionQueue($seat);
    ariaCheck(count(array_filter($queue, fn($d) => $d->Param === 'ReserveCard')) === 0, 'No reserve prompts for aria');
    ariaCheck(count(array_filter($queue, fn($d) => $d->Param === 'EffectStackOpportunity')) === 1, 'Normal response window queued');

    ariaReset($seat, 0);
    $song = AddHand($seat, 'KSPb0OSqiu');
    AddGlobalEffects($seat, 'rxxwQT054x_COST');
    ariaCheck(CalculateActivationAriaCost($seat, $song) === 0, 'Numeric discount can reduce aria to zero');
    ariaCheck(!ActivationAffordabilityRefused($seat, $song, false), 'Zero-cost Song needs no counters');
    DoActivateCard($seat, 'myHand-0');
    ariaCheck($song->removed && GlobalEffectCount($seat, 'rxxwQT054x_COST') === 0, 'Discount consumed only on activation');

    ariaReset($seat, 2);
    $song = AddHand($seat, 'KSPb0OSqiu');
    // Exercise the reserve-specific framework hook independently of numeric taxes.
    $originalModifier = $reserveCostModifierAbilities['AACH0EPqqL:0'];
    $reserveCostModifierAbilities['AACH0EPqqL:0'] = fn($p, $subject, $value, $source) => GAIsSongCard($subject->CardID) ? 1 : 0;
    AddField($seat, 'AACH0EPqqL', Owner: $seat, Controller: $seat);
    ariaCheck(CalculateActivationAriaCost($seat, $song) === 2, 'Reserve-specific modifier does not tax aria');
    ariaCheck(CalculateActivationReserveCost($seat, $song) === 1, 'Reserve-specific modifier adds separate reserve payment');
    ariaCheck(ActivationAffordabilityRefused($seat, $song, false), 'Aria cannot pay a separate reserve surcharge');
    AddHand($seat, 'ddv1au7t9m');
    ariaCheck(!ActivationAffordabilityRefused($seat, $song, false), 'Both currencies must be affordable');
    DoActivateCard($seat, 'myHand-0');
    ariaCheck(GetCounterCount(GetPlayerChampion($seat), 'aria') === 0, 'Mixed cost removes printed aria');
    ariaCheck(count(array_filter(GetDecisionQueue($seat), fn($d) => $d->Param === 'ReserveCard')) === 1, 'Mixed cost queues reserve separately');
    $reserveCostModifierAbilities['AACH0EPqqL:0'] = $originalModifier;

    ariaReset($seat, 3);
    $ordinary = AddHand($seat, 'ddv1au7t9m');
    ariaCheck(CalculateActivationAriaCost($seat, $ordinary) === 0, 'Ordinary card never acquires an aria cost');
    ariaCheck(CalculateActivationReserveCost($seat, $ordinary) === max(0, intval(CardCost_reserve('ddv1au7t9m'))), 'Ordinary reserve cost unchanged');
}
echo "Aria costs: $checks checks passed\n";
