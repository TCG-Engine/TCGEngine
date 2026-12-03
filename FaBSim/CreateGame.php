<?php

include_once __DIR__ . '/GamestateParser.php';
include_once __DIR__ . '/ZoneAccessors.php';
include_once __DIR__ . '/ZoneClasses.php';
include_once __DIR__ . '/GeneratedCode/GeneratedCardDictionaries.php';
include_once __DIR__ . '/Custom/DeckImport.php';
include_once __DIR__ . '/BotDeck.php';
include_once __DIR__ . '/Custom/GameLogic.php';
include_once __DIR__ . '/TurnController.php';
include_once __DIR__ . '/../Core/CoreZoneModifiers.php';
include_once __DIR__ . '/../Core/GameAuth.php';
include_once __DIR__ . '/../FaBDeck/DeckService.php';

$gameName = GetGameCounter(__DIR__ . '/Games');
InitializeGamestate();
$roguelike = ($lobby->format ?? '') === 'roguelike' ? ($lobby->roguelike ?? null) : null;
if (($lobby->format ?? '') === 'roguelike' && $roguelike === null) throw new RuntimeException('Missing roguelike encounter.');
if (($lobby->format ?? '') === 'upf' && count($lobby->players) !== 4) throw new RuntimeException('UPF requires four players.');
if (count($lobby->players) < 2 || count($lobby->players) > 4) throw new RuntimeException('FaBSim requires two to four players.');
// Identity lookup during opening draws must already know every seat.
SetSeatOrder(implode('', range(1, count($lobby->players))));
SetLiveSeats(GetSeatOrder());
$playerNumber = 1;
$passiveSeats = [];
$botProfiles = [];
foreach ($lobby->players as $player) {
    if ($playerNumber > 4) throw new RuntimeException('FaBSim supports a maximum of four seats.');
    $player->setGamePlayerID($playerNumber);
    $isPassiveGoldfishSeat = isset($lobby->goldfishPlayers)
        && is_array($lobby->goldfishPlayers)
        && in_array($playerNumber, $lobby->goldfishPlayers, true)
        && trim((string)$player->getDeckLink()) === ''
        && trim((string)$player->getPreconstructedDeck()) === '';
    $isEncounterBot = $roguelike !== null && $playerNumber === 2;
    if (!$isEncounterBot && !in_array($player->getBotProfile(), ['', 'goldfish', 'fai', 'professor', 'ira', 'boltyn', 'levia', 'prism', 'lexi', 'dromai', 'arakni','uzuri','maxx'], true)) throw new RuntimeException('Unsupported FaB bot profile.');
    if ($isPassiveGoldfishSeat || $player->getBotProfile() === 'goldfish') {
        $passiveSeats[] = $playerNumber;
        FaBEnsureGoldfishOpponent($playerNumber);
        ++$playerNumber;
        continue;
    }
    if($player->getBotProfile()==='maxx' && count($lobby->players)!==2)throw new RuntimeException('The Maxx Armory Deck bot is duel-only.');
    $isDeckBot=$isEncounterBot||in_array($player->getBotProfile(),['fai','professor','ira','boltyn','levia','prism','lexi','dromai','arakni','uzuri','maxx'],true);
    if($isDeckBot)$botProfiles[$playerNumber]=$player->getBotProfile();
    $resolved = $isDeckBot ? ($roguelike['opponentDeck'] ?? FaBBotDeck($player->getBotProfile()))
        : ($roguelike['deck'] ?? FaBResolveDeckInput($player->getDeckLink(), method_exists($player, 'getUserId') ? $player->getUserId() : null));
    if (empty($resolved['success'])) throw new RuntimeException($resolved['message'] ?? 'Unable to load FaB deck.');
    if (($lobby->format ?? '') === 'upf' && ($errors = FaBUPFDeckErrors($resolved))) throw new RuntimeException(implode(' ', $errors));
    if ($roguelike !== null && $playerNumber === 1) {
        $cyphers = count(array_keys($roguelike['powers'] ?? [], 'rogue604', true));
        $resolved['mainDeck'] = array_merge($resolved['mainDeck'], array_fill(0, 3 * $cyphers, 'gorganian_tome'));
    }
    FaBLoadPlayer($playerNumber, $resolved, $isDeckBot);
    if ($roguelike !== null) {
        $health = &GetHealth($playerNumber);
        $health = $roguelike['health'][$playerNumber];
        unset($health);
    }
    ++$playerNumber;
}
if ($playerNumber <= 2) throw new RuntimeException('FaBSim requires at least two seats.');
$seatCount = min(4, $playerNumber - 1);
$seatList = implode('', range(1, $seatCount));
SetSeatOrder($seatList);
SetLiveSeats($seatList);

SetTurnPlayer(1);
SetTurnNumber(1);
SetCurrentPhase('SOT');
SetPhaseParameters('');
$initialState = FaBGetState();
$initialState['passiveSeats'] = $passiveSeats;
$initialState['botProfiles'] = $botProfiles;
$initialState['gameMode'] = ($lobby->format ?? '') === 'upf' ? 'UPF'
    : (empty($passiveSeats) ? strtoupper((string)($lobby->format ?? '')) : 'GOLDFISH');
if ($roguelike !== null) {
    $initialState['roguelikeRun'] = $roguelike['runId'];
    if (($roguelike['act'] ?? null) !== null) {
        $initialState['roguelikeEncounter'] = ['act' => $roguelike['act'], 'washedScent' => $roguelike['washedScent']];
    }
    $initialState['roguelikeSeatKeyHash'] = hash('sha256', $lobby->players[0]->getAuthKey());
}
FaBSetState($initialState);
if ($roguelike !== null) {
    FaBRoguelikeSetup(2);
    FaBRoguelikeEquipPowers(1, $roguelike['powers'] ?? []);
}
// Run setup continuations only after every seat exists, before normal turn play.
DecisionQueueController::SuspendAutoAdvance();
try { foreach(FaBSeatOrder() as $setupSeat) (new DecisionQueueController())->ExecuteStaticMethods($setupSeat); }
finally { DecisionQueueController::ResumeAutoAdvance(); }
if (FaBIsPassiveSeat(1)) SetTurnPlayer(FaBNextInteractiveSeat(1));
if (($roguelike['deck']['hero'] ?? '') === 'dash' && FaBHasPendingDecision()) {
    // Dash's starting item and opening hand must be in place for the first turn's effects.
    SetCurrentPhase('ROGUELIKE_SETUP');
} else {
    StartOfTurnPhase();
    SetCurrentPhase('MAIN');
}
SetWinner(0);
SaveUndoVersion(1, 'Start of game');
WriteGamestate(__DIR__ . '/');

$lobby->gameName = $gameName;
if (!SimGameWriteAuthKeysFromLobby('FaBSim', $gameName, $lobby)) throw new RuntimeException('Unable to store FaBSim authentication metadata.');

function FaBLoadPlayer($playerID, $resolved, bool $bot = false) {
    $heroObj = AddHero($playerID, CardID:$resolved['hero'], Owner:$playerID, Controller:$playerID, Status:2);
    foreach ($resolved['weapons'] as $cardID) {
        AddWeapons($playerID, CardID:$cardID, Owner:$playerID, Controller:$playerID, Status:2);
    }
    foreach ($resolved['equipment'] as $cardID) {
        AddEquipment($playerID, CardID:$cardID, Owner:$playerID, Controller:$playerID, Status:2);
    }
    foreach($resolved['inventory']??[] as $cardID)AddInventory($playerID,CardID:$cardID,Owner:$playerID,Controller:$playerID);
    FaBDYNSetup($playerID);
    foreach ($resolved['mainDeck'] as $cardID) AddDeck($playerID, CardID:$cardID);
    $deck = &GetDeck($playerID);
    EngineShuffle($deck, true);
    $health = &GetHealth($playerID);
    $resources = &GetResources($playerID);
    $actionPoints = &GetActionPoints($playerID);
    $health = max(1, intval(CardHealth($resolved['hero'])) ?: 20);
    $resources = 0;
    $actionPoints = 1;
    if(in_array($resolved['hero'],['fai','fai_rising_rebellion'],true)&&in_array('phoenix_flame_red',$resolved['mainDeck'],true)){
        if($bot)FaBFaiSetup($playerID,true);
        else {
            DecisionQueueController::AddDecision($playerID,'MZMODAL','1|1|Start_with_Phoenix_Flame_in_graveyard&Keep_it_in_deck',1,'Fai_setup');
            DecisionQueueController::AddDecision($playerID,'CUSTOM','FAB_FAI_SETUP',1);
        }
    }elseif(in_array($resolved['hero'],['dash','dash_inventor_extraordinaire'],true)){
        DecisionQueueController::AddDecision($playerID,'CUSTOM','FAB_ARC_SETUP',1);
    }else {
        $intellect = intval(CardIntelligence($resolved['hero']));
        DoDrawCard($playerID, str_starts_with($resolved['hero'], 'rogue') ? max(0, $intellect) : max(1, $intellect ?: 4), openingHand: true);
    }
}

FaBOMNSetup();
?>
