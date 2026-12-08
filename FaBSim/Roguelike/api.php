<?php

ini_set('display_errors', '0');
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');

require_once __DIR__ . '/Rules.php';
require_once __DIR__ . '/../../Core/HTTPLibraries.php';
require_once __DIR__ . '/../../Core/NetworkingLibraries.php';
require_once __DIR__ . '/../../Core/GameAuth.php';

try {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        http_response_code(405);
        header('Allow: POST');
        throw new InvalidArgumentException('Use POST for encounter requests.');
    }
    if (strtolower(trim(explode(';', $_SERVER['CONTENT_TYPE'] ?? '', 2)[0])) !== 'application/json') {
        http_response_code(415);
        throw new InvalidArgumentException('Use a JSON request.');
    }

    $body = file_get_contents('php://input', false, null, 0, 131073);
    if (strlen($body) > 131072) throw new InvalidArgumentException('Encounter request is too large.');
    $input = json_decode($body, true, 8, JSON_THROW_ON_ERROR);
    if (!is_array($input) || !is_string($input['runId'] ?? null) || !preg_match('/\A[0-9a-f]{32}\z/', $input['runId'])) {
        throw new InvalidArgumentException('Invalid run ID.');
    }

    if (($input['action'] ?? '') === 'start') {
        foreach (['hero', 'background', 'opponent'] as $field) {
            if (!is_string($input[$field] ?? null)) throw new InvalidArgumentException('Invalid encounter setup.');
        }
        if (isset($input['act']) && !is_string($input['act'])) throw new InvalidArgumentException('Invalid encounter act.');
        if (isset($input['campaign']) && !in_array($input['campaign'], ['solana_frontier', 'savage_lands'], true)) {
            throw new InvalidArgumentException('Invalid campaign region.');
        }
        if (isset($input['washedScent']) && !is_bool($input['washedScent'])) throw new InvalidArgumentException('Invalid trail preparation.');
        if (!is_int($input['round'] ?? null) || !is_int($input['health'] ?? null)) {
            throw new InvalidArgumentException('Invalid encounter setup.');
        }
        $cardFields = array_key_exists('deck', $input) ? ['deck', 'gear', 'powers'] : ['rewards', 'purchases', 'removed'];
        foreach ($cardFields as $field) {
            if (!is_array($input[$field] ?? null) || !array_is_list($input[$field]) || array_filter($input[$field], fn($card) => !is_string($card))) {
                throw new InvalidArgumentException('Invalid encounter setup.');
            }
        }
        require_once __DIR__ . '/../GeneratedCode/GeneratedCardDictionaries.php';
        FaBRoguelikeRegisterCards();
        $encounter = FaBRoguelikeEncounter($input);
        require_once __DIR__ . '/../../APIs/Lobbies/Classes/Player.php';
        $human = new Player(1, '');
        $bot = new Player(2, '');
        $bot->setBotProfile($encounter['botProfile']);
        $lobby = (object)['players' => [$human, $bot], 'format' => 'roguelike', 'isPrivate' => true, 'roguelike' => $encounter];
        require __DIR__ . '/../CreateGame.php';
        $result = ['gameName' => strval($lobby->gameName), 'authKey' => $human->getAuthKey()];
    } elseif (($input['action'] ?? '') === 'status') {
        $gameName = $input['gameName'] ?? null;
        $authKey = $input['authKey'] ?? null;
        if (!is_string($gameName) || !preg_match('/\A[0-9]{1,16}\z/', $gameName)
            || !is_string($authKey) || !preg_match('/\A[0-9a-f]{32}\z/', $authKey)) {
            throw new InvalidArgumentException('Invalid encounter link.');
        }
        if (!SimGameExists('FaBSim', $gameName)) {
            http_response_code(404);
            throw new InvalidArgumentException('This match is no longer available.');
        }
        require_once __DIR__ . '/../GamestateParser.php';
        require_once __DIR__ . '/../ZoneAccessors.php';
        require_once __DIR__ . '/../ZoneClasses.php';
        require_once __DIR__ . '/../GeneratedCode/GeneratedCardDictionaries.php';
        ParseGamestate(dirname(__DIR__) . '/');
        $state = FaBGetState();
        if (($state['roguelikeRun'] ?? '') !== $input['runId']
            || !hash_equals($state['roguelikeSeatKeyHash'] ?? '', hash('sha256', $authKey))) {
            http_response_code(403);
            throw new InvalidArgumentException('This match does not belong to your run.');
        }
        $winner = intval(GetWinner());
        $draw = $winner === FAB_ROGUELIKE_DRAW;
        $result = ['winner' => $draw ? 0 : $winner, 'health' => intval(GetHealth(1)), 'draw' => $draw];
    } else {
        throw new InvalidArgumentException('Unknown encounter action.');
    }
    echo json_encode($result, JSON_THROW_ON_ERROR);
} catch (InvalidArgumentException | JsonException $e) {
    if (http_response_code() < 400) http_response_code(400);
    echo json_encode(['error' => $e->getMessage()]);
} catch (Throwable $e) {
    error_log('FaBSim roguelike: ' . $e->getMessage());
    http_response_code(500);
    echo json_encode(['error' => 'FaBSim could not load the encounter.']);
}
