<?php

  require_once "../../Core/NetworkingLibraries.php";
  require_once "../../Core/HTTPLibraries.php";
  require_once "./Classes/Player.php";
  require_once __DIR__ . '/JoinQueue_blocklib.php';
  require_once __DIR__ . "/Classes/TeamRooms.php";   // SWURoomAutoTeamOnJoin / SWURoomAssignTeam
  require_once __DIR__ . "/Classes/LobbyAdapter.php"; // LobbyAdapterFor — the per-sim lobby seam
  require_once __DIR__ . "/Classes/LobbyStore.php";  // LobbyMutate — the ONE locked lobby write
  require_once __DIR__ . "/Classes/LobbySeatIdentity.php"; // LobbyFindExistingSeat — one human, one seat
  require_once __DIR__ . "/Classes/LobbyBots.php";  // LobbyHasRoomForHuman / LobbyYieldBotSeatIfFull — bots as placeholders
  require_once __DIR__ . '/../../SWUSim/Mod/DevGate.php';  // SWUBotPracticeAllowed — Bot Practice is admin-only
  // SWUSim 1v1 rooms outlive their matches and are saved to disk (Return to Lobby). File scope on purpose.
  if (($_POST['rootName'] ?? '') === 'SWUSim') require_once __DIR__ . '/../../SWUSim/Rooms.php';
  if (($_POST['rootName'] ?? '') === 'SWUSim') require_once __DIR__ . '/../../SWUSim/HighGround.php';   // High Ground rooms
  if (($_POST['rootName'] ?? '') === 'SWUSim') require_once __DIR__ . '/../../SWUSim/Limited/LimitedRoom.php';   // Limited (Sealed) rooms

  // Personal deck stats (Feature B): remember who created each seat so the match can attribute W/L.
  if (session_status() === PHP_SESSION_NONE) { @session_start(); }
  $joiningUserId = isset($_SESSION['userid']) ? (int)$_SESSION['userid'] : null;
  // The seat key the client already holds for a room it has been in (localStorage
  // `tcg:lobbyAuth:<lobbyID>`, 24h). Presenting it is how a GUEST proves which seat is theirs —
  // their seat carries userId NULL, so once they sign in nothing else can match it. Never trusted
  // for authorisation here, only for "which seat is already yours".
  $presentedAuthKey = isset($_POST['authKey']) ? trim(strval($_POST['authKey'])) : '';

  $response = new stdClass();
  
  if(!isset($_POST['rootName'])) {
    $response->success = false;
    $response->message = "Root name is required.";
    header('Content-Type: application/json');
    echo json_encode($response);
    exit;
  }
  $rootName = $_POST['rootName'];

  if($rootName === 'GrandArchiveSim') {
    $grandArchiveDeckImportPath = __DIR__ . '/../../GrandArchiveSim/Custom/DeckImport.php';
    if(is_file($grandArchiveDeckImportPath)) {
      include_once $grandArchiveDeckImportPath;
    }
    // Shared Core/Match framework + GA adapter. CreateGame defines GASetupGame (the setupGame hook
    // + the goldfish direct-call path); no ambient $lobby here, so its auto-run guard stays quiet.
    require_once __DIR__ . '/../../GrandArchiveSim/CreateGame.php';
    require_once __DIR__ . '/../../Core/Match/MatchFlow.php';
    require_once __DIR__ . '/../../GrandArchiveSim/MatchHooks.php';
  } else if($rootName === 'AzukiSim') {
    $azukiDeckImportPath = __DIR__ . '/../../AzukiSim/Custom/DeckImport.php';
    if(is_file($azukiDeckImportPath)) {
      include_once $azukiDeckImportPath;
    }
    $azukiRlBotProfilesPath = __DIR__ . '/../../AzukiSim/Custom/RlBotProfiles.php';
    if(is_file($azukiRlBotProfilesPath)) {
      include_once $azukiRlBotProfilesPath;
    }
    require_once __DIR__ . '/../../AzukiSim/CreateGame.php';
    require_once __DIR__ . '/../../Core/Match/MatchFlow.php';
    require_once __DIR__ . '/../../AzukiSim/MatchHooks.php';
  } else if($rootName === 'SWUSim') {
    $swuDeckImportPath = __DIR__ . '/../../SWUSim/Custom/DeckImport.php';
    if(is_file($swuDeckImportPath)) {
      include_once $swuDeckImportPath;
    }
    require_once __DIR__ . '/../../SWUSim/GameSetupRules.php';   // Arenabot card pool: SWUArenabotResolvePool / SWUArenabotDeckRefusal
    require_once __DIR__ . '/../../SWUSim/Scenarios/Scenario.php';   // SWUScenarioJoinRefusal / SWUScenarioJoinInputs (Scenarios fun format)
    require_once __DIR__ . '/../../AppCore/SWU/ScenarioOnlySets.php';   // SWUScenarioOnlyTrust — scenario decks may hold MOB1 cards
    $swuMatchFlowPath = __DIR__ . '/../../SWUSim/MatchFlow.php';
    if(is_file($swuMatchFlowPath)) {
      include_once $swuMatchFlowPath;
    }
    include_once __DIR__ . '/../../SWUSim/PublicQueue.php';   // SWUPublicQueueRefusal / SWUPublicQueueDeckErrors
  } else if($rootName === 'HellbreakSim') {
    include_once __DIR__ . '/../../HellbreakSim/GeneratedCode/GeneratedCardDictionaries.php';
    include_once __DIR__ . '/../../HellbreakSim/Custom/DeckImport.php';
  } else if($rootName === 'FaBSim') {
    include_once __DIR__ . '/../../FaBSim/GeneratedCode/GeneratedCardDictionaries.php';
    include_once __DIR__ . '/../../FaBSim/Custom/DeckImport.php';
    include_once __DIR__ . '/../../FaBDeck/DeckService.php';
  }

  $deckLink = isset($_POST['deckLink']) ? $_POST['deckLink'] : '';
  $deckLink2 = isset($_POST['deckLink2']) ? $_POST['deckLink2'] : '';
  // SWUSim Scenarios (optional, additive): the id of a scenario in SWUSim/Scenarios/. Absent = every request behaves exactly as before.
  // It rides Arenabot ('botpractice'); the SERVER then supplies both decks, the bot's style and the open pool — see the SWUSim guard below.
  $scenarioId = (($_POST['rootName'] ?? '') === 'SWUSim') ? strtolower(trim(strval($_POST['scenarioId'] ?? ''))) : '';
  $preconstructedDeck = isset($_POST['preconstructedDeck']) ? $_POST['preconstructedDeck'] : '';
  $createPrivate = isset($_POST['createPrivate']) && ($_POST['createPrivate'] === '1' || strtolower($_POST['createPrivate']) === 'true');
  // SWUSim High Ground (king of the hill) room — an additive flag on createPrivate; absent = today's private room.
  $createHighGround = $createPrivate && ($_POST['rootName'] ?? '') === 'SWUSim' && strval($_POST['highGround'] ?? '') === '1';
  $createGoldfish = isset($_POST['createGoldfish']) && ($_POST['createGoldfish'] === '1' || strtolower($_POST['createGoldfish']) === 'true');
  $createRlBot = isset($_POST['createRlBot']) && ($_POST['createRlBot'] === '1' || strtolower($_POST['createRlBot']) === 'true');
  $azukiRlBotProfile = function_exists('NormalizeAzukiRlBotProfile')
    ? NormalizeAzukiRlBotProfile($_POST['rlBotOpponent'] ?? 'raizan')
    : 'raizan';
  // GA heuristic-bot self-play (see GrandArchiveSim/BotController.php). botPlayers defaults to
  // both seats (full self-play, e.g. for automated regression matches); pass a single seat for a
  // human-vs-bot game instead.
  $createBot = isset($_POST['createBot']) && ($_POST['createBot'] === '1' || strtolower($_POST['createBot']) === 'true');
  // The RAW request, before any per-mode default is layered on. GA self-play defaults to BOTH seats;
  // SWUSim Bot Practice defaults to seat 2 ONLY (seat 1 is the human). Keeping the unmodified parse
  // here is what lets the two defaults differ without either mode reading the other's fallback.
  $requestedBotPlayers = [];
  if (isset($_POST['botPlayers'])) {
    foreach (explode(',', strval($_POST['botPlayers'])) as $seatStr) {
      $seat = intval(trim($seatStr));
      if ($seat === 1 || $seat === 2) $requestedBotPlayers[] = $seat;
    }
  }
  $gaBotPlayers = $requestedBotPlayers;
  if (empty($gaBotPlayers)) $gaBotPlayers = [1, 2];
  // SWUSim Bot Practice: the bot's Play Style (the menu's select). Optional; missing or unknown means
  // 'normal', so a Bot Practice game never falls back to the first-legal chooser. SWUSim/CreateGame.php
  // turns it into the SWUBotProfile game variable (heuristic-<style>). Ignored by every other format.
  // Accepted: the five archetypes the menu sends (SWUSim/Custom/BotArchetypes.php SWU_BOT_ARCHETYPES) and the three
  // legacy names older clients send (its SWU_BOT_STYLE_ALIASES). Until 2026-09-22 only the legacy three passed, so
  // every archetype but Midrange silently became 'normal' (DevTools/tdd-regression/test_swusim_botpractice_style5.php).
  $botStyle = strtolower(trim(strval($_POST['botStyle'] ?? '')));
  if (!in_array($botStyle, ['hyperaggro', 'softaggro', 'midrange', 'softcontrol', 'hardcontrol', 'aggro', 'normal', 'control'], true)) $botStyle = 'normal';
  $createTutorial = isset($_POST['createTutorial']) && ($_POST['createTutorial'] === '1' || strtolower($_POST['createTutorial']) === 'true');
  $casterMode = isset($_POST['casterMode']) && ($_POST['casterMode'] === '1' || strtolower($_POST['casterMode']) === 'true');
  $privateInviteCode = isset($_POST['privateInviteCode']) ? trim($_POST['privateInviteCode']) : '';
  // Grand Archive analytics sharing is opt-out. Legacy clients that omit the field retain the
  // default-on behavior; a match shares only when every participant leaves it enabled.
  $shareAnonymizedGameplayData = !isset($_POST['shareAnonymizedGameplayData'])
    || in_array(strtolower(trim(strval($_POST['shareAnonymizedGameplayData']))), ['1', 'true', 'yes', 'on'], true);

  $format = isset($_POST['format']) ? strtolower(trim($_POST['format'])) : 'premier';
  if ($createRlBot && $rootName === 'AzukiSim') {
    $format = 'rlbot';
  } else if ($createTutorial && in_array($rootName, ['AzukiSim', 'HellbreakSim'], true)) {
    $format = 'tutorial';
  }
  $queueType = isset($_POST['queueType']) ? strtolower(trim($_POST['queueType'])) : 'bo1';

  // ── Private invite: ADOPT the host lobby's format + match type ────────────────────────────────
  // An invite link carries only the code, never the settings the host chose. The joiner's own
  // format/queueType dropdowns are therefore meaningless here — they are whatever their menu happened
  // to be showing. Previously the lobby lookup further down REQUIRED them to match the host's
  // ($lobby->format !== $format → continue), so a Twin Suns Bo3 invite opened by someone sitting on
  // Premier Bo1 silently skipped the correct lobby and failed as "invalid or expired invite".
  // Resolve the invite HERE, before anything reads $format — in particular before the deck is
  // validated below, which must check the deck against the format the game will actually be played in.
  // Read-only pre-pass: it only learns the settings; the authoritative join (capacity, blocks, caster
  // mode, seat assignment) still happens in the invite branch further down.
  // A SWUSim room APCu has lost comes back from its disk snapshot first, so the invite resolves (SWUSim/Rooms.php).
  // A quiet end-game screen frees its seat here too: the capacity pre-check below reads the room before any lock.
  if ($privateInviteCode !== '' && function_exists('SWURoomPrepareForInvite')) SWURoomPrepareForInvite($privateInviteCode, time());
  if ($privateInviteCode !== '') {
    $inviteKey   = LobbyKeyForInvite($privateInviteCode, $rootName);
    $inviteLobby = $inviteKey !== null ? apcu_fetch($inviteKey) : false;
    // ⚠ The isPrivate test that used to be here is gone (2026-09-26): public Twin Suns waiting rooms
    // are shareable by link too. LobbyKeyForInvite() has ALREADY verified that this lobby's
    // inviteCode equals the code presented and that its rootName matches, so reaching this point
    // means the caller holds this room's code — which is the only thing the check was ever for.
    if (is_object($inviteLobby)) {
      $format    = strtolower(strval($inviteLobby->format ?? $format));
      $queueType = strtolower(strval($inviteLobby->queueType ?? $queueType));
    }
  }

  // Solo/local modes are created immediately (no matchmaking). 'goldfish' = 1 deck (empty P2);
  // 'hotseat' = 2 decks, shared authKey.
  $isModeFormat =
      ($rootName === 'FaBSim' && $format === 'bot') ||
      ($rootName === 'SWUSim'         && ($format === 'goldfish' || $format === 'hotseat' || $format === 'botpractice')) ||
      ($rootName === 'GrandArchiveSim' && ($format === 'goldfish' || $format === 'hotseat' || $format === 'bot')) ||
      ($rootName === 'AzukiSim'        && ($format === 'rlbot' || $format === 'tutorial')) ||
      ($rootName === 'HellbreakSim'    && $format === 'tutorial');
  // Arenabot's card pool — only ever used when the format is botpractice. See the SWUSim guard below.
  $arenabotPool = 'open';
  // Guard: for SWUSim, fall back to safe defaults on unknown/garbage. (Other roots ignore these.)
  if ($rootName === 'SWUSim') {
    if (!function_exists('SWUGetFormat') || SWUGetFormat($format) === null) $format = 'premier';
    if (!function_exists('SWUGetQueueType') || SWUGetQueueType($queueType) === null) $queueType = 'bo1';
    // SWUSim 1v1 Always Two plays Bo1 only (its game 2 could not carry each seat's second deck): a Bo3 request — e.g. the PvP
    // setup's hidden match-type value — creates the room Bo1. Every other format's queueType handling is unchanged.
    if (function_exists('SWUFormatAlwaysTwoMode') && SWUFormatAlwaysTwoMode($format) !== ''
        && function_exists('SWUFormatAllowsQueueType') && !SWUFormatAllowsQueueType($format, $queueType)) {
      $queueType = SWUFormatAllowedQueueTypes($format)[0] ?? 'bo1';
    }
    // High Ground: any 1v1 format that isn't rated. Checked before the deck, so the reason is the format, not the list.
    if ($createHighGround && ($hgRefusal = SWUHighGroundCreateRefusal()) !== null) {   // open to everyone since 2026-11-04 (DevGate.php)
      http_response_code(403);
      $response->success = false;
      $response->message = $hgRefusal;
      header('Content-Type: application/json');
      echo json_encode($response);
      exit;
    }
    if ($createHighGround && ($hgRefusal = SWUHighGroundFormatRefusal($format)) !== null) {
      http_response_code(400);
      $response->success = false;
      $response->message = $hgRefusal;
      header('Content-Type: application/json');
      echo json_encode($response);
      exit;
    }
    // Limited (Sealed): a private room only, created with NO deck — decks are built later from the packs the room opens
    // (docs/superpowers/specs/2026-11-04-swusim-limited-sealed-draft-design.md). An invite join adopted the room's format
    // above, so it lands here too. Creation is behind its own gate (SWUSim/Mod/DevGate.php).
    $limitedRefusal = null;
    if (SWUFormatIsLimited($format)) {
      if (!$createPrivate && $privateInviteCode === '')                                   $limitedRefusal = 'Limited is played in a private room.';
      elseif ($createPrivate && ($limitedRefusal = SWULimitedCreateRefusal()) !== null)   http_response_code(403);
      elseif ($createPrivate && !in_array(strval($_POST['limitedMode'] ?? ''), ['sealed', 'draft'], true)) $limitedRefusal = 'Choose Sealed or Draft.';
    }
    if ($limitedRefusal !== null) {
      $response->success = false;
      $response->message = $limitedRefusal;
      header('Content-Type: application/json');
      echo json_encode($response);
      exit;
    }
    // No account is required to play any SWUSim format (owner, 2026-09-21) — guests lose only chat (SubmitChat.php).
    // Arenabot keeps its own switch, the same one the menu uses, so a hand-built request cannot bypass it:
    // SWUSim/Mod/DevGate.php SWUBotPracticeAllowed().
    if (($bpRefusal = SWUBotPracticeRefusal($format)) !== null) {
      $response->success = false;
      $response->message = $bpRefusal;
      header('Content-Type: application/json');
      echo json_encode($response);
      exit;
    }
    // Arenabot's card pool (docs/superpowers/specs/2026-09-16-swusim-format-menu-design.md §2). Absent → Open, so an older
    // client behaves exactly as before; an unknown pool is refused rather than widened to Open. Both decks are checked HERE,
    // on the server: the menu's own check is a convenience, and it never looked at the bot's deck at all.
    // Scenarios: refuse a bad id BEFORE anything else looks at the decks, then replace every client-supplied deck/style/pool field with
    // the scenario's own. A hand-built request cannot bring its own list to a scenario.
    $scenarioFirstPlayer = 'random';
    if ($scenarioId !== '') {
      if (($scRefusal = SWUScenarioJoinRefusal($scenarioId, $format)) !== null) {
        $response->success = false;
        $response->message = $scRefusal;
        header('Content-Type: application/json');
        echo json_encode($response);
        exit;
      }
      $scIn = SWUScenarioJoinInputs($scenarioId);
      $deckLink = $scIn['deckLink'];
      $deckLink2 = $scIn['deckLink2'];
      $botStyle = $scIn['botStyle'];
      $scenarioFirstPlayer = $scIn['firstPlayer'];
      $preconstructedDeck = '';
      // A scenario's decks come from a validated server-side file, so they may hold scenario-only (MOB1) cards. ONLY here: every
      // user-supplied deck is validated with trust off (AppCore/SWU/ScenarioOnlySets.php).
      SWUScenarioOnlyTrust(true);
    }
    if ($format === 'botpractice') {
      $arenabotPool = $scenarioId !== '' ? 'open' : SWUArenabotResolvePool(isset($_POST['cardPool']) ? strval($_POST['cardPool']) : null);
      $arenabotRefusal = ($arenabotPool === null)
        ? 'Unknown card pool for Arenabot.'
        : SWUArenabotDeckRefusal($arenabotPool, strval($deckLink), strval($deckLink2));
      if ($arenabotRefusal !== null) {
        $response->success = false;
        $response->message = $arenabotRefusal;
        header('Content-Type: application/json');
        echo json_encode($response);
        exit;
      }
    }
    // Meta Premier gates (docs/superpowers/specs/2026-10-03-swusim-metapremier-ratings-design.md §2.3): logged in, queue
    // only, match type open, no abandon cooldown. The account is the SESSION's — never a posted id. Every other format
    // passes straight through (null).
    require_once __DIR__ . '/../../SWUSim/MetaPremier.php';
    $mpRefusal = SWUMetaPremierQueueRefusal($format, $queueType, $joiningUserId, $createPrivate, 'SWUMetaPremierCooldownLeftSafe');
    if ($mpRefusal !== null) {
      $response->success = false;
      $response->message = $mpRefusal['message'];
      $response->code = $mpRefusal['code'];               // additive fields: the menu can tell the reasons apart
      $response->secondsLeft = $mpRefusal['secondsLeft'];
      header('Content-Type: application/json');
      echo json_encode($response);
      exit;
    }
  }
  if ($rootName === 'GrandArchiveSim') {
    // GA has no DB-backed login, so no logged-in gate. Just normalize unknown values.
    if (!function_exists('GAGetFormat') || GAGetFormat($format) === null) $format = 'standard';
    if (!function_exists('GAGetQueueType') || GAGetQueueType($queueType) === null) $queueType = 'bo1';
  }
  if ($rootName === 'AzukiSim') {
    // Azuki currently supports mutual Bo1 quick rematches, not Bo3/sideboarding.
    $queueType = 'bo1';
  }

  // Authored tutorial games supply their own deterministic decks below.
  $isAzukiTutorialRequest = ($rootName === 'AzukiSim' && $format === 'tutorial');
  $isHellbreakTutorialRequest = ($rootName === 'HellbreakSim' && $format === 'tutorial');
  $isTutorialRequest = $isAzukiTutorialRequest || $isHellbreakTutorialRequest;
  // A Limited seat brings no deck: whatever was posted is dropped, so a reclaim can never write one onto the seat.
  $isLimitedRequest = ($rootName === 'SWUSim' && function_exists('SWUFormatIsLimited') && SWUFormatIsLimited($format));
  if ($isLimitedRequest) { $deckLink = ''; $preconstructedDeck = ''; }

  // Require either deckLink or preconstructedDeck for player-authored games.
  if(!$isTutorialRequest && !$isLimitedRequest && empty($deckLink) && empty($preconstructedDeck)) {
    $response->success = false;
    $response->message = "Either deck link or preconstructed deck is required.";
    header('Content-Type: application/json');
    echo json_encode($response);
    exit;
  }

  $deckValidation = ($isTutorialRequest || $isLimitedRequest)
    ? ['success' => true, 'message' => '']
    : ValidateDeckSubmissionForQueue($rootName, $deckLink, $preconstructedDeck, $format, $joiningUserId);
  if(!$deckValidation['success']) {
    $response->success = false;
    $response->message = $deckValidation['message'];
    header('Content-Type: application/json');
    echo json_encode($response);
    exit;
  }

  $response->success = false;
  $response->message = "Failed to join queue.";

  if ($createGoldfish || $createRlBot || $createBot || $createTutorial || $isModeFormat) {
    // Normalize: the legacy createGoldfish param maps to the goldfish mode format.
    if ($createGoldfish && !$isModeFormat) $format = 'goldfish';
    if ($createRlBot && $rootName === 'AzukiSim') $format = 'rlbot';
    if ($createBot && $rootName === 'GrandArchiveSim' && !$isModeFormat) $format = 'bot';
    if ($createTutorial && in_array($rootName, ['AzukiSim', 'HellbreakSim'], true)) $format = 'tutorial';
    $isHotseat = ($format === 'hotseat');
    $isGABot = ($rootName === 'GrandArchiveSim' && $format === 'bot');
    $isFaBBot = ($rootName === 'FaBSim' && $format === 'bot');
    // SWUSim Bot Practice: ONE human at seat 1, a bot at seat 2. Unlike goldfish, seat 2 is a REAL
    // seat — it needs a real deck, takes its own mulligan, and can lose its base.
    $isBotPractice = ($rootName === 'SWUSim' && $format === 'botpractice');
    $isAzukiRlBot = ($rootName === 'AzukiSim' && $format === 'rlbot');
    $isAzukiTutorial = ($rootName === 'AzukiSim' && $format === 'tutorial');
    $isHellbreakTutorial = ($rootName === 'HellbreakSim' && $format === 'tutorial');
    $isTutorial = $isAzukiTutorial || $isHellbreakTutorial;
    // Goldfish/Hotseat/Bot are Bo1-only for now (leave Bo3 open for later): force Bo1 regardless of input.
    $queueType = 'bo1';

    // Tutorials always use the authored starter scenario, independent of the queue form's deck choice.
    $hostPlayer = $isAzukiTutorial
      ? new Player(1, '', 'Raizan', $joiningUserId)
      : ($isHellbreakTutorial
        ? new Player(1, '', 'HellbreakFixture', $joiningUserId)
        : new Player(1, $deckLink, $preconstructedDeck, $joiningUserId));
    if ($isFaBBot) {
      $secondPlayer = new Player(2, '', '');
      $faBBotProfile=strval($_POST['botProfile']??'fai');
      if(!in_array($faBBotProfile,['fai','professor','ira','boltyn','levia','prism','lexi','dromai','arakni','uzuri','maxx'],true))throw new InvalidArgumentException('Unknown FaB bot profile.');
      $secondPlayer->setBotProfile($faBBotProfile);
      $secondPlayer->setDeckOk(true);
      $secondPlayer->setReady(true);
    } else if ($isAzukiRlBot) {
      $botProfile = function_exists('GetAzukiRlBotProfile')
        ? GetAzukiRlBotProfile($azukiRlBotProfile)
        : ['deck' => 'Raizan'];
      $secondPlayer = new Player(2, '', strval($botProfile['deck'] ?? 'Raizan'));
    } else if ($isAzukiTutorial) {
      $secondPlayer = new Player(2, '', 'Raizan');
    } else if ($isHellbreakTutorial) {
      $secondPlayer = new Player(2, '', 'HellbreakFixture');
    } else if ($isHotseat) {
      // Hotseat: a real second deck; one person plays both seats.
      $secondPlayer = new Player(2, $deckLink2, '', $joiningUserId);
    } else if ($isGABot) {
      // Bot self-play: a real second deck too (a bot-controlled seat still needs an actual deck to
      // pilot, unlike goldfish's empty dummy) — default to the same deck as P1 if none was supplied,
      // so a single decklist can be tested against itself with one request.
      $secondPlayer = new Player(2, $deckLink2 !== '' ? $deckLink2 : $deckLink, '', $joiningUserId);
    } else if ($isBotPractice) {
      // Bot Practice: seat 2 is the BOT's seat and it plays a real list, exactly like hotseat's
      // second seat — NOT goldfish's empty sponge. Falling through to the goldfish `else` below is
      // what made every game created through this endpoint dead on arrival: seat 2's deck load
      // failed, SWUSim/CreateGame.php's $deckLoadOk went false (there is no goldfish exemption for
      // this mode, correctly), QueuePregameSetup() never ran, and the game sat in phase APS with no
      // hands, no mulligan and no base while the bot polled "no action pending" forever.
      //
      // deckLink2 is the bot's list. It falls back to the host's own list (as GA self-play above
      // does) rather than to '' so a request that omits it produces a playable mirror match instead
      // of re-creating that dead seat — the menu that would enforce a second deck is Phase 5.
      $secondPlayer = new Player(2, $deckLink2 !== '' ? $deckLink2 : $deckLink, '', $joiningUserId);
    } else {
      // Goldfish: P2 is an empty passive seat (SWUSetupGame no longer gates pregame on it).
      $secondPlayer = new Player(2, '', '');
    }

    $lobby = new stdClass();
    $lobby->numPlayers = 2;
    $lobby->maxPlayers = 2;
    $lobby->ready = true;
    $lobby->id = uniqid($isTutorial ? 'tutorial_' : ($isAzukiRlBot ? 'rlbot_' : ($isHotseat ? 'hotseat_' : ($isGABot ? 'bot_' : ($isBotPractice ? 'botpractice_' : 'goldfish_')))), true);
    $lobby->rootName = $rootName;
    $lobby->format = $format;
    $lobby->queueType = $queueType;
    $lobby->isPrivate = true;
    if ($rootName === 'GrandArchiveSim') $lobby->shareAnonymizedGameplayData = $shareAnonymizedGameplayData;
    $lobby->casterMode = $casterMode;
    $lobby->isGoldfish = true;            // reuse the "skip matchmaking / skip Bo3 match" plumbing
    // Seat 2 is a passive empty sponge ONLY in goldfish. Hotseat, GA self-play and Bot Practice all
    // give it a real deck, so none of them may declare it goldfish. (Inert for SWUSim's CreateGame,
    // which never reads this field — but it is the recorded INTENT, and FaB/Hellbreak/GA do read it.)
    $lobby->goldfishPlayers = ($isHotseat || $isGABot || $isBotPractice || $isFaBBot) ? [] : [2];
    // Which seats a bot drives. GA self-play defaults to both seats; Bot Practice defaults to seat 2
    // (seat 1 is the human) and honours an explicit botPlayers request — until now this line dropped
    // that field for SWUSim outright and only worked via SWUSim/CreateGame.php's own [2] fallback.
    $lobby->botPlayers = $isGABot
      ? $gaBotPlayers
      : ($isBotPractice ? (empty($requestedBotPlayers) ? [2] : $requestedBotPlayers) : []);
    $lobby->botStyle = $isBotPractice ? $botStyle : '';
    $lobby->cardPool = $isBotPractice ? $arenabotPool : '';   // SWUSim/CreateGame.php records it as SWUCardPool
    $lobby->scenarioId = ($isBotPractice && $scenarioId !== '') ? $scenarioId : '';   // SWUSim/CreateGame.php records it as SWUScenario
    $lobby->scenarioFirstPlayer = ($isBotPractice && $scenarioId !== '') ? $scenarioFirstPlayer : 'random';
    $lobby->azukiRlBotPlayers = $isAzukiRlBot ? [2] : [];
    $lobby->azukiRlBotProfile = $isAzukiRlBot ? $azukiRlBotProfile : '';
    $lobby->players = [$hostPlayer, $secondPlayer];

    // CreateGame is pre-included via MatchFlow (SWU + GA), so call the setup function directly rather
    // than re-`include` (which would redeclare its functions and fatal).
    if ($rootName === 'SWUSim' && function_exists('SWUSetupGame')) {
      SWUSetupGame($lobby);
    } else if ($rootName === 'GrandArchiveSim' && function_exists('GASetupGame')) {
      GASetupGame($lobby);
    } else if ($rootName === 'AzukiSim' && function_exists('AzukiSetupGame')) {
      AzukiSetupGame($lobby);
    } else {
      include '../../' . $rootName . '/CreateGame.php';
    }

    $response->success = true;
    $response->message = "Successfully created $format game.";
    $response->ready = true;
    $response->playerID = 1;
    $response->authKey = $hostPlayer->getAuthKey();
    $response->gameName = $lobby->gameName ?? '';

    header('Content-Type: application/json');
    echo json_encode($response);
    exit;
  }

  // ONE ACCOUNT, ONE ROOM (owner ruling, 2026-09-26). Once this request has secured a seat, drop any
  // seat the same person still holds in a DIFFERENT open lobby. Abandoning a tab does not release a
  // seat — only Leave does, deliberately — so without this a player who created a room, wandered off
  // and queued again left their first seat holding a slot in a room other people could see and join
  // for the rest of the 900s TTL.
  //
  // ⚠ REGISTERED ONCE, RUNS AFTER THE RESPONSE, AND ONLY ON SUCCESS. There are five separate success
  // exits below, each with its own `echo json_encode($response); exit;`, and hand-patching all five
  // is how one of them silently gets missed. A shutdown hook fires on every one of them, cannot
  // change what the client was told, and keys off $response->lobbyID — which every lobby path sets
  // and the local/bot path above (already exited) never does, because it has no lobby to leave.
  // Releasing AFTER, never before: a join that fails deck validation must not cost someone the seat
  // they were already sitting in.
  register_shutdown_function(function () use (&$response, $rootName, $joiningUserId, $presentedAuthKey) {
    if (empty($response->success)) return;
    $keep = strval($response->lobbyID ?? '');
    if ($keep === '') return;
    LobbyReleaseOtherSeats($rootName, $joiningUserId, $presentedAuthKey, $keep);
  });

  // The joiner's account name, resolved ONCE per request and handed to every seat-creating path
  // below (two of which run INSIDE LobbyMutate, where I/O is forbidden). A guest resolves to '' with
  // no DB connection at all.
  $joiningUsername = _SWULobbyUsernameFor($joiningUserId);

  // First check if there's already someone in the queue
  $cacheInfo = apcu_cache_info();
  $matchFound = false;
  $ttl = 600; // 10 minutes in seconds
  $matchedTtl = 90; // keep matched lobbies briefly so existing pollers can receive the ready state

  // Join a specific private lobby by invite code.
  if ($privateInviteCode !== '') {
    // O(1) invite lookup (LobbyKeyForInvite keeps the full-cache scan as a fallback for lobbies
    // created before the index existed). Deliberately still a LOOP: every eligibility `continue`
    // below falls through to the shared "invalid, expired, or already full" response, and rewriting
    // them as a flat condition would change which failure each one reports.
    // WHY the join was refused, when we can say so without leaking anything.
    //
    // Every `continue` below used to fall through to one catch-all line that offered four causes at
    // once ("invalid, expired, or already full"), so a player could not tell a room that was full from
    // one that had started from a mistyped link — and only one of those is worth acting on.
    //
    // ⚠ THE BLOCK GATE DELIBERATELY LEAVES THIS NULL. Naming full and started specifically means the
    // remaining generic line is, by elimination, a reliable "you have been blocked here" signal. So a
    // block is worded exactly like a bad code, which is the one wording a blocked player cannot
    // distinguish from an honest mistake. Same reasoning for a casterMode mismatch, which a normal
    // client cannot produce at all.
    $inviteRefusal = null;
    $roomFullMessage = function ($lobby) {
      $n = intval($lobby->numPlayers ?? 0); $max = intval($lobby->maxPlayers ?? 0);
      return "That room is full ({$n}/{$max}). Nobody else can join until a seat opens.";
    };
    $inviteKey  = LobbyKeyForInvite($privateInviteCode, $rootName);
    $candidates = $inviteKey !== null ? [['info' => $inviteKey]] : [];
    foreach ($candidates as $entry) {
      if (!isset($entry['info'])) continue;
      $lobby = apcu_fetch($entry['info']);
      if ($lobby === false || !is_object($lobby)) continue;
      if (!isset($lobby->id, $lobby->numPlayers, $lobby->maxPlayers, $lobby->rootName)) continue;
      if ($lobby->rootName !== $rootName) continue;
      // NOTE: deliberately NOT filtered by format/queueType. The invite code alone identifies the
      // lobby, and the pre-pass above already adopted this lobby's settings into $format/$queueType.
      // Re-filtering on them here would reintroduce the original bug the moment the two disagree
      // (e.g. the pre-pass found nothing because the lobby expired between the two scans) — the join
      // would fail with a confusing "invalid or expired invite" instead of the real reason.
      // ⚠ NOT gated on isPrivate any more (owner feature request, 2026-09-26: a public Twin Suns room
      // needs a shareable "Copy Link"). HOLDING THE CODE IS THE WHOLE TEST, and the line below is what
      // performs it: a lobby with no inviteCode fails `isset` and can never match, and codes are minted
      // ONLY for private lobbies and public WAITING ROOMS — never for a plain public queue. Nothing is
      // widened for a public room that matchmaking would not already let this player into; every other
      // guard (caster mode, blocks, capacity, already-started) is below and unchanged.
      if (!isset($lobby->inviteCode) || strval($lobby->inviteCode) !== $privateInviteCode) continue;
      if (!empty($lobby->casterMode) !== $casterMode) continue;
      if (SWUJoinBlockedFromLobby($joiningUserId, $lobby)) continue; // blocked by ANY seat: stays GENERIC on purpose (see above)
      // A lobby whose match has begun cannot be joined. Was gated on SWUSim + a seat-count
      // predicate; now on the adapter, so it holds for every sim and every private format.
      //
      // ⚠ CHECKED BEFORE CAPACITY, AND THE ORDER IS THE MESSAGE. A started room is also a FULL room, so
      // with these the other way round every late arrival was told the room was full — true, but it
      // implies waiting will help, and it never will: a started game's seats are fixed. "Already
      // started" is the reason that tells them what to do instead.
      $joinAdapter = LobbyAdapterFor(strval($lobby->rootName));
      if ($joinAdapter !== null && $joinAdapter->wantsWaitingRoom($lobby) && !empty($lobby->gameName)) {
        $inviteRefusal = 'That game has already started. You can still watch it as a spectator.';
        continue;
      }
      // Bots in a Twin Suns room are placeholders (LobbyHasRoomForHuman): a room full only because of them is not full.
      // Someone already seated here (the link opened again, in this browser or another) is not a new occupant: the mutation
      // below gives them their seat back before it checks capacity, so a full room must not turn them away first.
      if (!LobbyHasRoomForHuman($lobby) && LobbyFindExistingSeat($lobby, $joiningUserId, $presentedAuthKey) === null) {
        $inviteRefusal = $roomFullMessage($lobby); continue;
      }

      // The scan above is a LOOKUP, not a claim: it tells us which key to mutate. Every eligibility
      // condition is re-checked inside the mutation, because the room can fill or start while the
      // deck below is resolving.
      $targetKey = $entry['info'];
      $snapshot  = $lobby;

      // ⚠ NETWORK I/O, DELIBERATELY BEFORE THE LOCK. This used to run inside the fetch→store
      // window as _SWURoomApplyDeck(): swudb takes 0.4s cold and 3.2-4.2s once it throttles, and
      // the whole lobby was written back afterwards from a snapshot that old — reverting every
      // heartbeat committed meanwhile, which is what made "the 4th joined and someone else
      // dropped" a real causal chain. It also collapses the SECOND resolution of the same deck
      // link: ValidateDeckSubmissionForQueue at the top of this file already fetched it once.
      $isRoom   = $joinAdapter !== null && $joinAdapter->wantsWaitingRoom($snapshot);
      $resolved = ($isRoom && !$isLimitedRequest) ? _SWURoomResolveDeck($snapshot, $deckLink, $preconstructedDeck)
                          : ['ok' => true, 'leaders' => [], 'base' => '', 'cards' => []];
      $resolved2 = ($isRoom && !$isLimitedRequest) ? _SWURoomResolveDeck2($snapshot, $deckLink2) : [];
      $twoDeckRoom = $isRoom && $joinAdapter !== null && intval($joinAdapter->seatModel($snapshot)['decksPerSeat'] ?? 1) >= 2;

      $joinErr = null; $newPlayer = null; $playerID = 0; $limitedJoinRefusal = null;
      $stored = LobbyMutate($targetKey, function ($lobby) use (
          $isRoom, $resolved, $resolved2, $twoDeckRoom, $deckLink2, $deckLink, $preconstructedDeck, $joiningUserId, $rootName, $isLimitedRequest,
          $presentedAuthKey, $shareAnonymizedGameplayData, $joiningUsername, &$joinErr, &$newPlayer, &$playerID, &$limitedJoinRefusal) {
        if ($isRoom && !empty($lobby->gameName))                      { $joinErr = 'started'; return false; }
        // ALREADY IN THIS ROOM? Re-seat them. Checked BEFORE the capacity gate on purpose: you are
        // not a new occupant of a room you are already sitting in, and a full room would otherwise
        // refuse its own player their seat back (reports 1 and 3, 2026-09-26).
        $existing = LobbyFindExistingSeat($lobby, $joiningUserId, $presentedAuthKey);
        if ($existing !== null) {
          $newPlayer = _SWUReclaimSeat($existing, $isRoom, $resolved, $deckLink, $preconstructedDeck, $joiningUserId, $joiningUsername);
          $playerID  = intval($existing->getPlayerID());
          $lobby->numPlayers = count(array_filter($lobby->players, fn($p) => $p instanceof Player));
          return true;
        }
        // A 1v1 room's end-game screen that has gone quiet (tab closed) frees its seat first (SWUSim/Rooms.php).
        if (function_exists('SWURoomReleaseQuietSeats')) SWURoomReleaseQuietSeats($lobby, time());
        // A full room whose bots are placeholders hands the OLDEST bot's seat to this human (Decision 6,
        // SWUSim/docs/todo-twinsuns-fill-bot.md). No-op for every other room.
        LobbyYieldBotSeatIfFull($lobby);
        if (intval($lobby->numPlayers) >= intval($lobby->maxPlayers)) { $joinErr = 'full'; return false; }
        $lobby->numPlayers++;
        if ($rootName === 'GrandArchiveSim') {
          $lobby->shareAnonymizedGameplayData = !empty($lobby->shareAnonymizedGameplayData) && $shareAnonymizedGameplayData;
        }
        // ⚠ THE BEHAVIOUR CHANGE. Every PRIVATE lobby waits for an explicit host Start instead of
        // auto-readying when it fills — that is the whole point of the waiting room: players agree
        // on decks first. Public queues are untouched, so fill = ready still holds for quick match.
        if (!$isRoom && $lobby->numPlayers == $lobby->maxPlayers) $lobby->ready = true;
        $playerID  = _SWUNextPlayerID($lobby);
        $newPlayer = new Player($playerID, $deckLink, $preconstructedDeck, $joiningUserId);
        $newPlayer->setUsername($joiningUsername);
        if ($isRoom && !$isLimitedRequest) _SWURoomApplyResolvedDeck($newPlayer, $resolved);
        if ($twoDeckRoom && !$isLimitedRequest) {
          if (empty($resolved2)) $newPlayer->setReady(false);   // a two-deck seat is not ready on one deck
          _SWURoomApplyResolvedDeck2($newPlayer, $resolved2, $deckLink2);
        }
        if ($isLimitedRequest) $newPlayer->touch();   // no deck to resolve, so start the presence clock here
        $lobby->players[] = $newPlayer;
        if (function_exists('SWUIsHighGround') && SWUIsHighGround($lobby)) SWUHighGroundOnJoin($lobby, $newPlayer);   // back of the line
        // A Limited room seats only during setup, and only up to its mode's cap. A reclaim never reaches here.
        if (function_exists('SWUIsLimitedRoom') && SWUIsLimitedRoom($lobby)
            && ($limitedJoinRefusal = SWULimitedOnJoin($lobby, $newPlayer)) !== null) { $joinErr = 'limited'; return false; }
        LobbyEnsureFixedSeats($lobby);
        // Team rooms: force the joiner onto the only team with room; otherwise they pick (spec §4.3).
        // Must run AFTER the player is appended so the counts include them.
        $autoTeam = SWURoomAutoTeamOnJoin($lobby);
        if ($autoTeam !== null) SWURoomAssignTeam($lobby, $newPlayer, $autoTeam);
        return true;
      });

      // The room filled or started while this request was resolving its deck. Same two causes as the
      // pre-lock gates above, so they get the same two messages rather than the catch-all.
      if ($joinErr === 'started') { $inviteRefusal = 'That game has already started. You can still watch it as a spectator.'; continue; }
      if ($joinErr === 'full')    { $inviteRefusal = $roomFullMessage($stored ?? $snapshot); continue; }
      if ($joinErr === 'limited') { $inviteRefusal = $limitedJoinRefusal; continue; }
      if ($joinErr !== null) continue;
      if ($stored === null) {
        $response->success = false;
        $response->message = "That room is busy right now — try again.";
        header('Content-Type: application/json');
        echo json_encode($response);
        exit;
      }
      $lobby = $stored;
      if (!empty($lobby->roomMatchId) && function_exists('SWURoomSave')) SWURoomSave($lobby);   // a new seat in a 1v1 room
      elseif (function_exists('SWUIsHighGround') && SWUIsHighGround($lobby)) SWURoomSaveLatest(strval($lobby->id));   // …or a High Ground room
      elseif (function_exists('SWUIsLimitedRoom') && SWUIsLimitedRoom($lobby)) SWURoomSaveLatest(strval($lobby->id));   // …or a Limited room

      // Game creation stays OUTSIDE the mutation: it writes files and rows, which is exactly the
      // I/O the lock must not span. Only a non-room private lobby reaches it here (a room waits
      // for the host's Start), and a second short mutation commits the gameName it produces.
      if ($lobby->ready) {
        if ($rootName === 'SWUSim' && empty($lobby->isGoldfish) && function_exists('SWUCreateMatchFromLobby')) {
          SWUCreateMatchFromLobby($lobby); // sets $lobby->gameName to game 1
        } else if ($rootName === 'GrandArchiveSim' && empty($lobby->isGoldfish) && function_exists('MatchCreateFromLobby')) {
          MatchCreateFromLobby('GrandArchiveSim', $lobby); // creates the Match + game 1, sets $lobby->gameName
        } else if ($rootName === 'AzukiSim' && empty($lobby->isGoldfish) && function_exists('MatchCreateFromLobby')) {
          MatchCreateFromLobby('AzukiSim', $lobby); // creates the Match + game 1, sets $lobby->gameName
        } else if ($rootName === 'AzukiSim' && function_exists('AzukiSetupGame')) {
          AzukiSetupGame($lobby);
        } else {
          include_once '../../' . $rootName . '/CreateGame.php';
        }
        if (isset($lobby->gameName) && $lobby->gameName !== '') {
          RegisterActiveGame($rootName, strval($lobby->gameName), true);
          // $matchedTtl: keep a matched lobby alive just long enough for the pollers already
          // waiting on it to receive the ready state.
          $lobby = LobbyCommitGameCreation($targetKey, $lobby, 'matched', $matchedTtl) ?? $lobby;
        }
      }

      $response->success = true;
      $response->message = "Successfully joined private game.";
      $response->ready = $lobby->ready;
      $response->playerID = $playerID;
      $response->authKey = $newPlayer->getAuthKey();
      $response->lobbyID = $lobby->id;
      $response->maxPlayers = $lobby->maxPlayers;
      $response->isRoom = $isRoom;
      $response->team   = $newPlayer->getTeam();
      $response->seat   = $newPlayer->getSeat();
      $response->inviteCode = $lobby->inviteCode;
      $response->casterMode = !empty($lobby->casterMode);
      if (function_exists('SWUIsLimitedRoom') && SWUIsLimitedRoom($lobby)) $response->limited = true;   // additive: Limited rooms only
      if (isset($lobby->gameName) && $lobby->gameName) $response->gameName = $lobby->gameName;
      header('Content-Type: application/json');
      echo json_encode($response);
      exit;
    }

    // A specific reason if one of the gates above could safely give us one; otherwise the generic line,
    // which now covers only the causes that genuinely cannot be distinguished FROM THE PLAYER'S SIDE:
    // a code that names no room, a room whose lobby has expired, a caster-mode mismatch, and a block.
    // It no longer says "private" — a public Twin Suns room is joinable by link too.
    $response->success = false;
    $response->message = $inviteRefusal
      ?? "That room link isn't valid or has expired. Check you copied the whole link, including the code at the end.";
    header('Content-Type: application/json');
    echo json_encode($response);
    exit;
  }

  // Create a private lobby that can only be joined via invite code.
  if ($createPrivate) {
    $lobbyId = uniqid();
    $lobby = new stdClass();
    $lobby->numPlayers = 1;
    [, $lobbyMaxPlayers] = ($rootName === 'SWUSim') ? SWUFormatSeatRange($format) : [2, 2];
    if ($rootName === 'FaBSim' && $format === 'upf') $lobbyMaxPlayers = 4;
    $lobby->maxPlayers = $lobbyMaxPlayers;
    $lobby->ready = false;
    $lobby->id = $lobbyId;
    $lobby->rootName = $rootName;
    $lobby->format = $format;
    $lobby->queueType = $queueType;
    $lobby->isPrivate = true;
    if ($rootName === 'GrandArchiveSim') $lobby->shareAnonymizedGameplayData = $shareAnonymizedGameplayData;
    $lobby->casterMode = $casterMode;
    $lobby->hostUserId = $joiningUserId;
    $lobby->hostPlayerID = 1;   // Identity of the room creator. Read this, never "playerID === 1" —
                                // Team Suns seats move, and host must not move with them.
    $lobby->inviteCode = bin2hex(random_bytes(12));
    $newPlayer = new Player(1, $deckLink, $preconstructedDeck, $joiningUserId);
    $newPlayer->setUsername($joiningUsername);
    if (LobbyUsesFixedSeats($lobby)) $newPlayer->setSeat(1);
    // $lobby->isPrivate is already true here, so this is simply "is this sim opted in, and is the
    // format not solo/local" — which for a private lobby is every format a human plays against another.
    $createAdapter = LobbyAdapterFor($rootName);
    $createIsRoom  = $createAdapter !== null && $createAdapter->wantsWaitingRoom($lobby);
    if ($createIsRoom && !$isLimitedRequest) _SWURoomApplyResolvedDeck($newPlayer, _SWURoomResolveDeck($lobby, $deckLink, $preconstructedDeck));
    if ($createIsRoom && !$isLimitedRequest) {
      $createResolved2 = _SWURoomResolveDeck2($lobby, $deckLink2);
      // A two-deck room with no second deck yet: the seat waits for one (Start is blocked until it arrives).
      if (empty($createResolved2) && $createAdapter !== null && intval($createAdapter->seatModel($lobby)['decksPerSeat'] ?? 1) >= 2) $newPlayer->setReady(false);
      _SWURoomApplyResolvedDeck2($newPlayer, $createResolved2, $deckLink2);
    }
    $lobby->players = array($newPlayer);
    if ($createHighGround) SWUHighGroundCreate($lobby, $newPlayer);   // 16 places, the line, Tonight
    if ($isLimitedRequest) { SWULimitedCreate($lobby, $newPlayer, strval($_POST['limitedMode'])); $newPlayer->touch(); }   // the room's mode, settings + seats

    apcu_store($lobbyId, $lobby, $ttl);
    // O(1) invite lookup. Three call sites used to walk the WHOLE apcu cache — which also holds
    // gamestates — and apcu_fetch every entry just to match one code. Same TTL as the lobby, so the
    // index cannot outlive what it points at.
    apcu_store('invite:' . $lobby->inviteCode, $lobbyId, $ttl);

    $response->success = true;
    $response->message = "Successfully created private lobby.";
    $response->ready = false;
    $response->playerID = 1;
    $response->authKey = $newPlayer->getAuthKey();
    $response->lobbyID = $lobby->id;
    $response->inviteCode = $lobby->inviteCode;
    $response->casterMode = !empty($lobby->casterMode);
    $response->maxPlayers = $lobby->maxPlayers;
    $response->isRoom = $createIsRoom;
    if ($createHighGround) {
      SWURoomSave($lobby);              // a persistent room from the start: it outlives an APCu wipe
      $response->highGround = true;     // additive: only High Ground creations carry it
    }
    if ($isLimitedRequest) {
      SWURoomSave($lobby);              // an event outlives APCu: persistent from the start
      $response->limited = true;        // additive: only Limited creations carry it
    }

    header('Content-Type: application/json');
    echo json_encode($response);
    exit;
  }

  // Public matchmaking (SWUSim). Every non-public path (mode formats, private-invite-by-code, createPrivate) has already
  // exited above. docs/superpowers/specs/2026-09-16-swusim-public-queues-design.md §2: refuse a format that may not queue
  // (the Twin Suns family, the local modes, the site-wide switch off), then check the deck against the format BEFORE it
  // can pair — a deck that fails only at pairing used to strand the other player.
  // testFailAtPairing is a LOCAL-DEV-only test hook (DevTools/tdd-regression/test_swusim_public_queue_http.php): it makes
  // this seat's deck fail the pairing-time check so the release path can be driven end to end.
  $swuTestFailAtPairing = false;
  if ($rootName === 'SWUSim') {
    $swuQueueRefusal = function_exists('SWUPublicQueueRefusal')
      ? SWUPublicQueueRefusal($format) : "Public matchmaking isn't open for this format.";
    if ($swuQueueRefusal === null) {
      $swuQueueDeckInput = trim((string)$deckLink) !== '' ? strval($deckLink) : strval($preconstructedDeck);
      $swuQueueErrors = SWUPublicQueueDeckErrors($format, $swuQueueDeckInput);
      if (!empty($swuQueueErrors)) $swuQueueRefusal = implode("\n", array_slice($swuQueueErrors, 0, 5));
    }
    if ($swuQueueRefusal !== null) {
      $response->success = false;
      $response->message = $swuQueueRefusal;
      header('Content-Type: application/json');
      echo json_encode($response);
      exit;
    }
    $swuTestFailAtPairing = !empty($_POST['testFailAtPairing']) && SWUIsLocalDevRequest();
  }

  // Does a PUBLIC lobby in this format pair into a ROOM, or into a quick match? (owner, 2026-09-20)
  //
  //   quick match — Constructed. Two seats, auto-starts the instant it fills; no page.
  //   public room — the Twin Suns family. Seats come from the format, the creator is the host, and
  //                 NOTHING auto-starts: the host presses Start when the room looks right. That is
  //                 also what settles 3-vs-4 for twinsuns (seats 3-4) without a rule of its own —
  //                 the host starts at 3 if that is who turned up, and startBlockers enforces the
  //                 minimum.
  //
  // Asked through the ADAPTER, not through a format predicate inline, so every sim keeps one answer
  // to "is this a room?" — the same call the private path already makes at its own create site.
  $publicAdapter = LobbyAdapterFor($rootName);
  $publicProbe = new stdClass();
  $publicProbe->format    = $format;
  $publicProbe->isPrivate = false;
  $publicProbe->rootName  = $rootName;
  $publicIsRoom = $publicAdapter !== null && $publicAdapter->wantsWaitingRoom($publicProbe);

  // ⚠ NO "PREFER MY OWN ROOM" REORDER HERE, DELIBERATELY. An early cut hoisted a lobby the joiner
  // already sat in to the front of this scan. It was measured DECORATIVE (removing it left every
  // assertion green, because the reclaim branch in the mutation below catches the duplicate whenever
  // the scan does reach that room, and LobbyReleaseOtherSeats clears the seat when it does not) and
  // it is arguably WRONG: you queued to find an opponent, and being parked back in your own empty
  // room is not matchmaking. Landing in somebody else's room is the better outcome, and your
  // abandoned seat is released either way.
  // Meta Premier (spec §5.1): only lobbies inside the widening rating window, closest rating first. Every other format
  // keeps first-found pairing over the unfiltered list.
  $mpJoinerRating = null;
  $mpWaitStart = null;     // when this player first queued (a re-queue keeps it — see SWUMetaPremierOwnWaitStart)
  if ($rootName === 'SWUSim' && SWUFormatIsRated($format)) {
    $mpJoinerRating = SWUMetaPremierQueueRating($joiningUserId, $queueType, $format);
    if (isset($cacheInfo['cache_list'])) {
      $mpWaitStart = SWUMetaPremierOwnWaitStart($cacheInfo['cache_list'], fn($k) => apcu_fetch($k), $format, $queueType, $joiningUserId);
      $cacheInfo['cache_list'] = SWUMetaPremierOrderCandidates($cacheInfo['cache_list'], fn($k) => apcu_fetch($k),
          $format, $queueType, $mpJoinerRating, $joiningUserId, time(), $mpWaitStart === null ? 0 : max(0, time() - $mpWaitStart));
    }
  }
  if (isset($cacheInfo['cache_list'])) {
      foreach ($cacheInfo['cache_list'] as $entry) {
          if (!isset($entry['info'])) continue;
          // Fetch the actual lobby data using the cache key
          $lobby = apcu_fetch($entry['info']);
          // Check if the lobby exists and meets the join criteria
          if (
            $lobby &&
            isset($lobby->numPlayers, $lobby->maxPlayers, $lobby->rootName) &&
            $lobby->rootName === $rootName &&
            (($lobby->format ?? 'premier') === $format) &&
            (($lobby->queueType ?? 'bo1') === $queueType) &&
            (!isset($lobby->isPrivate) || !$lobby->isPrivate) &&
            (!empty($lobby->casterMode) === $casterMode) &&
            // A lobby that already made its game is never joinable again. LeaveQueue can take a matched seat out
            // (numPlayers drops back below max and the write refreshes the TTL), and without this the next joiner was
            // "paired" into the finished lobby and handed the OLD game's name (found 2026-09-16, public-queues work).
            empty($lobby->gameName) && (($lobby->state ?? '') !== 'matched') &&
            LobbyHasRoomForHuman($lobby)   // an empty seat, or a placeholder bot (Twin Suns rooms)
          ) {
              if (SWUJoinBlockedFromLobby($joiningUserId, $lobby)) continue; // blocked by ANY seat, keep scanning
              // Finding nothing is the POINT of the ruling: the scan falls out and the create path
              // below gives this player a room of their own, which other people can then join.
              $targetKey = $entry['info'];

              // ⚠ A PUBLIC ROOM'S JOINER NEEDS ITS DECK RESOLVED, exactly as the private-invite join
              // and both create paths do. This branch predates public rooms: a public lobby could
              // only be a two-seat QUICK MATCH, which resolves decks at pairing and shows no roster,
              // so skipping it here was correct and the comment that used to sit on this line said
              // so. Once the Twin Suns family started pairing into public ROOMS, every seat that
              // JOINED one arrived with deckOk=false — "NO DECK / deck missing/invalid" on the tile,
              // an empty identity strip, and "Seat ? has an illegal or unreadable deck" blocking
              // Start forever. Only the seat that CREATED the room ever showed a deck.
              //
              // NETWORK I/O, deliberately before the lock — see the same hoist on the invite path.
              // A quick match still resolves nothing, so its join stays byte-identical.
              $publicResolved = $publicIsRoom
                ? _SWURoomResolveDeck($lobby, $deckLink, $preconstructedDeck)
                : ['ok' => true, 'leaders' => [], 'base' => '', 'cards' => []];

              // No deck resolution happens inside the lock, so nothing there needs hoisting — but the
              // seat-ID allocation and the capacity re-check are the same bugs as the private path.
              $joinErr = null; $newPlayer = null; $playerID = 0;
              $stored = LobbyMutate($targetKey, function ($lobby) use (
                  $deckLink, $preconstructedDeck, $joiningUserId, $rootName, $publicResolved,
                  $presentedAuthKey, $shareAnonymizedGameplayData, $swuTestFailAtPairing, $publicIsRoom,
                  $joiningUsername, &$joinErr, &$newPlayer, &$playerID) {
                if (!empty($lobby->gameName) || (($lobby->state ?? '') === 'matched')) { $joinErr = 'full'; return false; }
                // Already seated here? Re-seat, never append — see the invite path above.
                $existing = LobbyFindExistingSeat($lobby, $joiningUserId, $presentedAuthKey);
                if ($existing !== null) {
                  $newPlayer = _SWUReclaimSeat($existing, $publicIsRoom, $publicResolved, $deckLink, $preconstructedDeck, $joiningUserId, $joiningUsername);
                  $playerID  = intval($existing->getPlayerID());
                  $lobby->numPlayers = count(array_filter($lobby->players, fn($p) => $p instanceof Player));
                  return true;
                }
                // Re-checked under the lock: two people can reach a one-seat queue at once, and the
                // loser must fall through to the next lobby rather than overfill this one.
                LobbyYieldBotSeatIfFull($lobby);   // Decision 6, as on the invite path
                if (intval($lobby->numPlayers) >= intval($lobby->maxPlayers)) { $joinErr = 'full'; return false; }
                $lobby->numPlayers++;
                if ($rootName === 'GrandArchiveSim') {
                  $lobby->shareAnonymizedGameplayData = !empty($lobby->shareAnonymizedGameplayData) && $shareAnonymizedGameplayData;
                }
                // A quick match auto-starts the moment it fills; a public ROOM never does — its host
                // starts it. Mirrors the `!$isRoom` guard the invite path already carries on the same
                // assignment. Without this a Twin Suns room would fire into a game the instant a 4th
                // player joined, with nobody having chosen teams or checked their deck.
                if (!$publicIsRoom && $lobby->numPlayers == $lobby->maxPlayers) $lobby->ready = true;
                $playerID  = _SWUNextPlayerID($lobby);
                $newPlayer = new Player($playerID, $deckLink, $preconstructedDeck, $joiningUserId);
                $newPlayer->setUsername($joiningUsername);
                if ($publicIsRoom) _SWURoomApplyResolvedDeck($newPlayer, $publicResolved);
                $lobby->players[] = $newPlayer;
                if ($swuTestFailAtPairing) {   // local-dev test hook (Task 11)
                  $lobby->testFailAtPairing = array_merge((array)($lobby->testFailAtPairing ?? []), [strval($newPlayer->getAuthKey())]);
                }
                LobbyEnsureFixedSeats($lobby);
                // Team rooms: force the joiner onto the only team with room; otherwise they pick.
                // Must run AFTER the player is appended so the counts include them — the same call,
                // in the same position, as the private-invite join above.
                if ($publicIsRoom) {
                  $autoTeam = SWURoomAutoTeamOnJoin($lobby);
                  if ($autoTeam !== null) SWURoomAssignTeam($lobby, $newPlayer, $autoTeam);
                }
                return true;
              });
              if ($joinErr !== null) continue;   // full: keep scanning for another lobby
              if ($stored === null) continue;    // busy or vanished: same treatment
              $lobby = $stored;

              // Game creation writes files and rows — I/O, deliberately outside the lock. A second
              // short mutation commits the gameName it produces.
              if($lobby->ready) {
                if ($rootName === 'SWUSim' && empty($lobby->isGoldfish) && function_exists('SWUCreateMatchFromLobby')) {
                  // A pairing whose game cannot be created must never leave a `ready` lobby with no game: the joiner
                  // used to be sent to gameName=undefined and the host polled until the lobby expired
                  // (docs/superpowers/specs/2026-09-16-swusim-public-queues-design.md §2.3). Check each seat first so the
                  // failure is attributed; release the failing seat(s) and let the other player keep searching.
                  $swuFailing = SWUQueueFailingSeats($lobby);
                  if (empty($swuFailing)) {
                    SWUCreateMatchFromLobby($lobby); // sets $lobby->gameName to game 1
                    if (empty($lobby->gameName)) {
                      // Not attributable to one seat: release everyone with the same notice.
                      foreach ($lobby->players as $swuP) {
                        if ($swuP instanceof Player) $swuFailing[strval($swuP->getAuthKey())] = "The match could not be started — please queue again.";
                      }
                    }
                  }
                  if (!empty($swuFailing)) {
                    $lobby = LobbyMutate($targetKey, function ($l) use ($swuFailing) { SWUQueueDropSeats($l, $swuFailing); return true; }) ?? $lobby;
                    $swuJoinerKey = strval($newPlayer->getAuthKey());
                    if (isset($swuFailing[$swuJoinerKey])) {
                      $response->success = false;
                      $response->message = $swuFailing[$swuJoinerKey];
                    } else {
                      // Only the host's deck failed: the joiner now holds the lobby and keeps searching.
                      $response->success = true;
                      $response->message = "Successfully joined queue.";
                      $response->ready = false;
                      $response->playerID = $playerID;
                      $response->authKey = $swuJoinerKey;
                      $response->lobbyID = $lobby->id;
                    }
                    header('Content-Type: application/json');
                    echo json_encode($response);
                    exit;
                  }
                } else if ($rootName === 'GrandArchiveSim' && empty($lobby->isGoldfish) && function_exists('MatchCreateFromLobby')) {
                  MatchCreateFromLobby('GrandArchiveSim', $lobby); // creates the Match + game 1, sets $lobby->gameName
                } else if ($rootName === 'AzukiSim' && empty($lobby->isGoldfish) && function_exists('MatchCreateFromLobby')) {
                  MatchCreateFromLobby('AzukiSim', $lobby); // creates the Match + game 1, sets $lobby->gameName
                } else if ($rootName === 'AzukiSim' && function_exists('AzukiSetupGame')) {
                  AzukiSetupGame($lobby);
                } else {
                  include_once '../../' . $rootName . '/CreateGame.php';
                }
                if (isset($lobby->gameName) && $lobby->gameName !== '') {
                  RegisterActiveGame($rootName, strval($lobby->gameName), false);
                  $lobby = LobbyCommitGameCreation($targetKey, $lobby, 'matched', $matchedTtl) ?? $lobby;
                }
              }

              $response->success = true;
              $response->message = "Successfully joined queue.";
              $response->ready = $lobby->ready;
              $response->playerID = $playerID;
              $response->authKey = $newPlayer->getAuthKey();
              $response->lobbyID = $lobby->id;
              if(isset($lobby->gameName) && $lobby->gameName) $response->gameName = $lobby->gameName;
              // Same routing fields the create path reports: a seat that JOINS a public room needs to
              // land on the waiting-room page just as much as the one that made it.
              $response->isRoom = $publicIsRoom;
              $response->maxPlayers = $lobby->maxPlayers;
              $matchFound = true;
              header('Content-Type: application/json');
              echo json_encode($response);
              exit;
          }
      }
  }

  if (!$matchFound) {
      // If no match was found, create a new public lobby
      $lobbyId = uniqid();
      $lobby = new stdClass();
      $lobby->numPlayers = 1;
      // Seats come from the FORMAT, not from a hardcoded 2 — the private path at the createPrivate
      // block above has always done this, and a public Twin Suns room needs the same 3-4 or 4.
      // Constructed still resolves to 2, so its queue is byte-identical to before.
      [, $publicMaxPlayers] = ($rootName === 'SWUSim') ? SWUFormatSeatRange($format) : [2, 2];
      $lobby->maxPlayers = $publicMaxPlayers;
      $lobby->ready = false;
      $lobby->id = $lobbyId;
      $lobby->rootName = $rootName;
      $lobby->format = $format;
      $lobby->queueType = $queueType;
      $lobby->isPrivate = false;
      if ($rootName === 'GrandArchiveSim') $lobby->shareAnonymizedGameplayData = $shareAnonymizedGameplayData;
      $lobby->casterMode = $casterMode;
      // Meta Premier: the pairing window is measured against the creator's rating and from when the lobby opened.
      if ($rootName === 'SWUSim' && SWUFormatIsRated($format)) {
        $lobby->rating    = $mpJoinerRating ?? SWUMetaPremierQueueRating($joiningUserId, $queueType, $format);
        $lobby->createdAt = $mpWaitStart ?? time();
      }
      $newPlayer = new Player(1, $deckLink, $preconstructedDeck, $joiningUserId);
      $newPlayer->setUsername($joiningUsername);
      // A public ROOM needs a host, and the creator is it. Identity (hostPlayerID), never "seat 1" —
      // Team Suns reorders seats on every team pick, and StartRoom/KickSeat/AddBot all authenticate
      // against this field. Omitting it left hostPlayerID at 0, which SWUMigrateHostIfNeeded treats as
      // "host not seated" and would hand to the lowest id on the first Leave — survivable, but it
      // means the creator is not actually the host until someone drops.
      if ($publicIsRoom) {
        $lobby->hostUserId   = $joiningUserId;
        $lobby->hostPlayerID = 1;
        // A shareable link for a PUBLIC room (owner, 2026-09-26: "people are erroneously copying the
        // URL and pasting it in a chat to find players"). Same mechanism as a private room's invite,
        // and deliberately NOT a secret here — anyone can reach this room through matchmaking anyway,
        // so the code is only an addressing device that names THIS room instead of the queue.
        // ⚠ Only inside this branch. A plain public queue (Premier: maxPlayers 2) has no waiting-room
        // page to share, and minting a code for it would make it joinable by link for no reason.
        $lobby->inviteCode = bin2hex(random_bytes(12));
        if (LobbyUsesFixedSeats($lobby)) $newPlayer->setSeat(1);
        // Resolve the creator's deck so the roster shows a real identity strip immediately, exactly as
        // the private room create does. Never fatal.
        _SWURoomApplyResolvedDeck($newPlayer, _SWURoomResolveDeck($lobby, $deckLink, $preconstructedDeck));
      }
      $lobby->players = array($newPlayer);
      if ($swuTestFailAtPairing) $lobby->testFailAtPairing = [strval($newPlayer->getAuthKey())];   // local-dev test hook

      apcu_store($lobbyId, $lobby, $ttl);
      // The O(1) invite index, same TTL as the lobby so it cannot outlive what it points at.
      // Only a public ROOM has a code (see the mint above); a plain queue skips both lines.
      if (!empty($lobby->inviteCode)) apcu_store('invite:' . $lobby->inviteCode, $lobbyId, $ttl);

      $response->success = true;
      $response->message = "Successfully created lobby.";
      if (!empty($lobby->inviteCode)) $response->inviteCode = $lobby->inviteCode;
      $response->ready = false;
      $response->playerID = 1;
      $response->authKey = $newPlayer->getAuthKey();
      $response->lobbyID = $lobby->id;
      // The client routes on these: a room goes to the waiting-room page and waits for its host,
      // a quick match sits on the pairing spinner. The private create has reported them since it
      // shipped; the public one never needed to until room-shaped queues existed.
      $response->isRoom = $publicIsRoom;
      $response->maxPlayers = $lobby->maxPlayers;
  }


  header('Content-Type: application/json');
  echo json_encode($response);

  // Room seats: resolve the deck, check it against the ROOM'S OWN format (twinsuns or teamsuns)
  // rather than a hardcoded one, and cache the resolved LEADERS on the seat so the room roster
  // shows an accurate deckOk at create/join time — mirrors UpdateLobbyDeck.php's check. The leader
  // cache is what makes the team-wide leader-conflict check possible without re-resolving four
  // decks on every roster poll. Never fatal. Returns the deckOk value it just wrote.
  // Resolve a seat's deck and build the roster's identity strip. DOES NETWORK I/O — a swudb link is
  // a remote fetch. Call it BEFORE entering LobbyMutate, never inside: this is the multi-second
  // critical section that used to revert other players' heartbeats.
  //
  // $lobby is only read for its format, which is fixed for the life of the room, so an unlocked
  // snapshot is a safe thing to validate against.
  function _SWURoomResolveDeck($lobby, $deckLink, $preconstructedDeck) {
    $empty = ['ok' => false, 'leaders' => [], 'base' => '', 'cards' => []];
    $adapter = LobbyAdapterFor(strval($lobby->rootName ?? ''));
    if ($adapter === null) return $empty;
    $input = trim($deckLink) !== '' ? $deckLink : $preconstructedDeck;
    $v = $adapter->validateDeck($lobby, (string)$input);
    if (empty($v['ok'])) return $empty;
    $leaders = []; $base = '';
    foreach ($v['identity']['cards'] as $c) {
      if ($c['kind'] === 'leader')                   $leaders[] = $c['id'];
      elseif ($c['kind'] === 'base' && $base === '') $base      = $c['id'];
    }
    return ['ok' => true, 'leaders' => $leaders, 'base' => $base, 'cards' => $v['identity']['cards']];
  }

  // The account name for a seat, cached on the Player so the poll never has to ask.
  //
  // JoinQueue is the ONLY producer: every other endpoint that touches a lobby either creates no
  // Player (StartRoom, UpdateLobbyDeck, SetTeam) or creates a bot, which has no account. That is why
  // this lives here rather than in a shared file — one writer, one place to look.
  //
  // ⚠ DOES DB I/O, so it is called BEFORE LobbyMutate like every other lookup on this path, never
  // inside the lock. The per-request static means a join that both creates and reclaims still asks
  // once, and a guest (userId <= 0) never opens a connection at all.
  //
  // Mirrors MatchSeatDisplayNames' lazy connect (Core/Match/Match.php) rather than sharing it: that
  // one resolves a whole match's seats from a match record, which a lobby does not have yet.
  function _SWULobbyUsernameFor($userId): string {
    static $cache = [];
    $uid = intval($userId);
    if ($uid <= 0) return '';
    if (array_key_exists($uid, $cache)) return $cache[$uid];
    $cache[$uid] = '';
    $dbPath = __DIR__ . '/../../Database/ConnectionManager.php';
    $mhPath = __DIR__ . '/../../Core/MatchHistory.php';
    if (!is_file($dbPath) || !is_file($mhPath)) return '';
    require_once $dbPath;
    require_once $mhPath;
    if (!function_exists('GetLocalMySQLConnection') || !function_exists('MatchHistoryUsername')) return '';
    $conn = GetLocalMySQLConnection();
    if (!$conn) return '';
    $name = MatchHistoryUsername($conn, $uid);
    $cache[$uid] = ($name === null) ? '' : strval($name);
    return $cache[$uid];
  }

  // Stamp a resolved deck onto a seat. PURE — safe inside LobbyMutate.
  // ⚠ Every failure path writes EMPTIES through setDeckIdentity(), which is one call so leaders, base
  // and cards can never drift: a seat showing last deck's base under this deck's leaders is worse
  // than showing nothing.
  // A two-deck room's SECOND deck (SWUSim 1v1 Always Two): resolve it outside the lock like the first, or [] when the room takes
  // one deck or none was sent. Applied by _SWURoomApplyResolvedDeck2 inside the mutation.
  function _SWURoomResolveDeck2($lobby, $deckLink2) {
    $adapter = LobbyAdapterFor(strval($lobby->rootName ?? ''));
    if ($adapter === null || intval($adapter->seatModel($lobby)['decksPerSeat'] ?? 1) < 2 || trim(strval($deckLink2)) === '') return [];
    return _SWURoomResolveDeck($lobby, $deckLink2, '');
  }
  // PURE. A seat in a two-deck room is ready only when BOTH decks are legal.
  function _SWURoomApplyResolvedDeck2($player, array $resolved2, $deckLink2) {
    if (!($player instanceof Player) || empty($resolved2)) return;
    $player->setDeckOk2($resolved2['ok']);
    $player->setIdentityCards2($resolved2['cards']);
    if ($resolved2['ok']) $player->setDeckLink2($deckLink2);
    $player->setReady($player->getDeckOk() && $player->getDeckOk2());
  }

  function _SWURoomApplyResolvedDeck($player, array $resolved) {
    if (!($player instanceof Player)) return false;
    $player->setDeckIdentity($resolved['leaders'], $resolved['base'], $resolved['cards']);
    $player->setDeckOk($resolved['ok']);
    // Joining WITH a legal deck auto-readies, exactly as loading one later does (UpdateLobbyDeck).
    // Otherwise every seat would arrive un-ready and have to press a button to confirm the deck they
    // just chose. Unready remains available for "hold on".
    $player->setReady($resolved['ok']);
    // Start the presence clock now: a seat that has not polled yet must not look absent.
    $player->touch();
    return $resolved['ok'];
  }

  // RE-SEAT someone who is already in this room, instead of appending a second seat for them.
  //
  // Keeps playerID, seat, team and authKey — the client is still holding that authKey, and playerID
  // is what every other endpoint authenticates against — and swaps in whatever they just submitted.
  //
  // ⚠ AN EMPTY SUBMISSION MUST NOT WIPE A GOOD DECK. A rejoin that carries no deck (a bare page
  // reload, a client that only wants its seat back) would otherwise run the resolver on '' and set
  // deckOk=false, un-readying a seat whose deck was fine a second ago.
  function _SWUReclaimSeat($existing, $isRoom, array $resolved, $deckLink, $preconstructedDeck, $joiningUserId, $joiningUsername = '') {
    if (!($existing instanceof Player)) return null;
    // One way only (Player::setUserId): a guest who signs in gains the account; a seat that already
    // has one never changes hands.
    //
    // ⚠ THE NAME FOLLOWS THE ACCOUNT, AND ONLY WHEN THE ACCOUNT ACTUALLY LANDED. setUserId REFUSES
    // to move a seat that already belongs to someone, so writing the name unconditionally would
    // relabel that seat with the name of whoever presented the key — the display saying one thing
    // while the identity says another. This is the path a guest takes when they sign in to chat and
    // come back to the room, which is the whole reason the name is resolved on a reclaim at all.
    if ($joiningUserId !== null && intval($joiningUserId) > 0) {
      if ($existing->setUserId($joiningUserId) && strval($joiningUsername) !== '') {
        $existing->setUsername($joiningUsername);
      }
    }
    if (strval($deckLink) !== '' || strval($preconstructedDeck) !== '') {
      $existing->setDeckLink($deckLink);
      $existing->setPreconstructedDeck($preconstructedDeck);
      if ($isRoom) _SWURoomApplyResolvedDeck($existing, $resolved);
    }
    $existing->touch();   // they are demonstrably here; do not let them read as away
    return $existing;
  }

  // The next free seat id: one above the highest in use, never the seat COUNT.
  //
  // ⚠ This used to be `$lobby->numPlayers`, which collides the moment anybody has left — LeaveQueue
  // splices without renumbering, so a 3-seat room that lost seat 1 hands the next joiner id 3, which
  // seat 3 is still holding. Two tiles then render with the same id and StartRoom's host lookup
  // matches only the first of them.
  function _SWUNextPlayerID($lobby): int {
    $max = 0;
    foreach (($lobby->players ?? []) as $p) {
      if ($p instanceof Player) $max = max($max, intval($p->getPlayerID()));
    }
    return $max + 1;
  }

  function ValidateDeckSubmissionForQueue($rootName, $deckLink, $preconstructedDeck, $format = 'standard', $joiningUserId = null) {
    if($rootName === 'GrandArchiveSim') {
      if(!function_exists('GrandArchiveValidateDeckForQueue')) {
        return [
          'success' => false,
          'message' => 'Deck validation is temporarily unavailable.'
        ];
      }

      try {
        return GrandArchiveValidateDeckForQueue($deckLink, $preconstructedDeck, $format);
      } catch (Throwable $e) {
        error_log('GrandArchive queue deck validation failed: ' . $e->getMessage());
        return [
          'success' => false,
          'message' => 'Could not validate deck input. Please try again.'
        ];
      }
    }

    if($rootName === 'AzukiSim') {
      if(!function_exists('AzukiValidateDeckForQueue')) {
        return [
          'success' => false,
          'message' => 'Deck validation is temporarily unavailable.'
        ];
      }

      try {
        return AzukiValidateDeckForQueue($deckLink, $preconstructedDeck, $joiningUserId);
      } catch (Throwable $e) {
        error_log('AzukiSim queue deck validation failed: ' . $e->getMessage());
        return [
          'success' => false,
          'message' => 'Could not validate deck input. Please try again.'
        ];
      }
    }

    if($rootName === 'SWUSim') {
      if(!function_exists('SWUValidateDeckForQueue')) {
        return [
          'success' => false,
          'message' => 'Deck validation is temporarily unavailable.'
        ];
      }

      try {
        return SWUValidateDeckForQueue($deckLink, $preconstructedDeck, $format);
      } catch (Throwable $e) {
        error_log('SWUSim queue deck validation failed: ' . $e->getMessage());
        return [
          'success' => false,
          'message' => 'Could not validate deck input. Please try again.'
        ];
      }
    }

    if($rootName === 'HellbreakSim') {
      if(!function_exists('HellbreakValidateDeckForQueue')) {
        return [
          'success' => false,
          'message' => 'Hellbreak deck validation is temporarily unavailable.'
        ];
      }
      try {
        return HellbreakValidateDeckForQueue($deckLink, $preconstructedDeck, $joiningUserId);
      } catch (Throwable $e) {
        error_log('HellbreakSim queue deck validation failed: ' . $e->getMessage());
        return [
          'success' => false,
          'message' => 'Could not validate the Hellbreak deck. Please try again.'
        ];
      }
    }

    if($rootName === 'FaBSim') {
      if(!function_exists('FaBValidateDeckForQueue')) return ['success'=>false,'message'=>'FaB deck validation is temporarily unavailable.'];
      try {
        return FaBValidateDeckForQueue($deckLink, $preconstructedDeck, $joiningUserId, $format);
      } catch (Throwable $e) {
        error_log('FaBSim queue deck validation failed: ' . $e->getMessage());
        return ['success'=>false,'message'=>'Could not validate the FaB deck. Please try again.'];
      }
    }

    if(!empty($preconstructedDeck)) {
      return [
        'success' => true,
        'message' => ''
      ];
    }

    if(trim($deckLink) === '') {
      return [
        'success' => false,
        'message' => 'Either deck link or preconstructed deck is required.'
      ];
    }

    return [
      'success' => true,
      'message' => ''
    ];
  }

?>
