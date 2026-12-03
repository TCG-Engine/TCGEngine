<?php

function CustomWidgetInput($playerID, $actionCard, $action) {
    if ($action === 'Pass') {
        $player = intval($playerID);
        $queue = new DecisionQueueController();
        $decision = $queue->NextDecision($player);
        $answer = match ($decision->Type ?? '') {
            'MZMAYCHOOSE' => 'PASS',
            'MZMULTICHOOSE' => str_starts_with($decision->Param, '0|') ? '-' : null,
            default => null,
        };
        if ($answer !== null) {
            if (GameValidateDecisionAnswer($player, $answer)) {
                $queue->PopDecision($player);
                $queue->ExecuteStaticMethods($player, $answer);
            }
        } elseif ($decision === null) {
            FaBPassPriority($player);
        }
        return;
    }
    if ($action === 'Activate' && function_exists('ActivateAbility')) {
        ActivateAbility($playerID, $actionCard, 0);
    }
}

?>
