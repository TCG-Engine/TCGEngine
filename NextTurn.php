<?php
// Start the session before ANY output so its cookie can be sent and $_SESSION is
// populated for the whole request. With output_buffering off, headers are sent the
// moment the markup below is emitted, after which session_start() silently no-ops —
// which stripped the logged-in user's identity from the deck visibility dropdown
// (the Team/Patreon options), since those need LoggedInUser() deep in InitialLayout.php.
if (session_status() === PHP_SESSION_NONE) session_start();
// SWUSim 1v1 Always Two: a seat that plays two boards gets a TABLE of two real board views instead of one board
// (SWUSim/AlwaysTwoTable.php). Before any output; the halves come back here with swuEmbed set and render normally.
if (($_GET['folderPath'] ?? '') === 'SWUSim' && !isset($_GET['swuEmbed'])) {
  require_once __DIR__ . '/SWUSim/AlwaysTwoTable.php';
  if (SWUAlwaysTwoServeTable()) exit;
}
?>
  <head>
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <script src="./Core/AppSettings.js?v=<?php echo filemtime('./Core/AppSettings.js'); ?>"></script>
    <script src="./Core/CardMotion.js?v=<?php echo filemtime('./Core/CardMotion.js'); ?>"></script>
    <script src="./Core/SoundEvents.js?v=<?php echo filemtime('./Core/SoundEvents.js'); ?>"></script>
    <script
      src="https://cdn.jsdelivr.net/npm/chart.js@4.5.1/dist/chart.umd.min.js"
      integrity="sha384-jb8JQMbMoBUzgWatfe6COACi2ljcDdZQ2OxczGA3bGNeWe+6DChMTBJemed7ZnvJ"
      crossorigin="anonymous"></script>
    <script src="./Core/StyledDialog.js?v=<?php echo filemtime('./Core/StyledDialog.js'); ?>"></script>
    <script src="./Core/UILibraries20261031.js?v=<?php echo filemtime('./Core/UILibraries20261031.js'); ?>"></script>
    <script src="./Core/CounterRendering.js?v=<?php echo filemtime('./Core/CounterRendering.js'); ?>"></script>
    <script src="./Core/MZRearrangePopup.js?v=<?php echo filemtime('./Core/MZRearrangePopup.js'); ?>"></script>
    <script src="./Core/MZSplitAssignUI.js?v=<?php echo filemtime('./Core/MZSplitAssignUI.js'); ?>"></script>
    <script src="./Core/MZMultiChooseUI.js?v=<?php echo filemtime('./Core/MZMultiChooseUI.js'); ?>"></script>
    <script src="./Core/MZModalUI.js?v=<?php echo filemtime('./Core/MZModalUI.js'); ?>"></script>
    <script src="./Core/TwoSidedSliderUI.js?v=<?php echo filemtime('./Core/TwoSidedSliderUI.js'); ?>"></script>
    <script src="./Core/IconChoiceUI.js?v=<?php echo filemtime('./Core/IconChoiceUI.js'); ?>"></script>
    <script src="./Core/NumberChooseUI.js?v=<?php echo filemtime('./Core/NumberChooseUI.js'); ?>"></script>
    <script src="./Core/NameCardUI.js?v=<?php echo filemtime('./Core/NameCardUI.js'); ?>"></script>
    <script src="./Core/NameTraitUI.js?v=<?php echo filemtime('./Core/NameTraitUI.js'); ?>"></script>
    <script src="./Core/MatchReplayClient.js?v=<?php echo filemtime('./Core/MatchReplayClient.js'); ?>"></script>
    <script src="./Core/OptionChooseUI.js?v=<?php echo filemtime('./Core/OptionChooseUI.js'); ?>"></script>
    <link rel="stylesheet" type="text/css" href="./Core/Styles/ScreenAnimations.css?v=<?php echo filemtime('./Core/Styles/ScreenAnimations.css'); ?>">
    <!-- Preload shield-break frames so the first shatter doesn't stutter fetching frames 2-5 mid-animation. -->
    <link rel="preload" as="image" href="./Assets/Icons/space-shield_break1.svg">
    <link rel="preload" as="image" href="./Assets/Icons/space-shield_break2.svg">
    <link rel="preload" as="image" href="./Assets/Icons/space-shield_break3.svg">
    <link rel="preload" as="image" href="./Assets/Icons/space-shield_break4.svg">
    <link rel="preload" as="image" href="./Assets/Icons/space-shield_break5.svg">

    <style>
      @keyframes move {
        from {margin-top: 0;}
        to {margin-top: -50px;}
      }

      .draggable {
      }

      .droppable {
          border: 3px dashed #ffff00 !important;
      }

      <?php

        error_reporting(E_ALL);

        include './Core/HTTPLibraries.php';
        include_once './Core/GameAuth.php';
        include_once './Core/NetworkingLibraries.php';
        include './Core/ViewerIdentity.php';
        //We should always have a player ID as a URL parameter
        $folderPath = TryGet("folderPath", "");
        if($folderPath == "") {
          echo ("Invalid folder path.");
          exit;
        }

        // Define theme-specific colors based on folder path
        if ($folderPath === "GudnakSim") {
          $primaryBg = "#3e503fff";      // Grass green
          $secondaryBg = "#3e503fff";    // Grass green
          $borderColor = "transparent"; // No border
          $borderWidth = "0px";
          $accentBg = "#5AAD4D";       // Darker grass green
          $scrollbarBg = "#6BBF59";
          $scrollbarAccent = "#5AAD4D";
          $textColor = "#ffffff";      // White text for contrast
        } else if ($folderPath === "GrandArchiveSim") {
          // Grand Archive: Prismatic Ethereal — deep navy + soft gold
          $primaryBg = "#0d1b2a";      // Midnight blue (Material/Memory void)
          $secondaryBg = "#1a2f4a";    // Deeper navy
          $borderColor = "#c9a84c";    // Soft gold (Archive / high-rarity)
          $borderWidth = "2px";
          $accentBg = "#1d3a5e";       // Steel blue accent
          $scrollbarBg = "#0d1b2a";
          $scrollbarAccent = "#c9a84c"; // Gold scrollbar thumb
          $textColor = "#f0e6c8";      // Warm off-white / parchment
        } else {
          // Default grey theme
          $primaryBg = "#1e1e1e";      // Dark grey
          $secondaryBg = "#2a2a2a";    // Slightly lighter grey
          $borderColor = "#3a3a3a";    // Medium grey
          $borderWidth = "2px";
          $accentBg = "#333333";       // Dark grey
          $scrollbarBg = "#1e1e1e";
          $scrollbarAccent = "#5a5a5a";
          $textColor = "#ffffff";      // White text
        }
      ?>

        .panelTab {
          transition: background-color 0.3s, transform 0.3s, color 0.3s;
          background-color: <?php echo $primaryBg; ?>;
          border: <?php echo $borderWidth; ?> solid <?php echo $borderColor; ?>;
          border-radius: 8px;
          margin: 3px 3px;
          padding: 4px;
          font-family: 'Roboto', sans-serif; /* Modern font */
        }

        .panelTab:hover {
          background-color: <?php echo $secondaryBg; ?>;
          color: <?php echo $textColor; ?>;
          transform: scale(1.05);
        }

        .panelTab:active {
          background-color: <?php echo $accentBg; ?>;
          transform: scale(0.95);
          color: <?php echo $textColor; ?>;
        }

        /* Custom scrollbar styles */
        ::-webkit-scrollbar-thumb:hover {
          background: <?php echo $borderColor; ?>;
        }
        ::-webkit-scrollbar-thumb {
          border-radius: 10px;
          background: <?php echo $scrollbarAccent; ?>;
          border: 2px solid <?php echo $scrollbarBg; ?>;
        }
        ::-webkit-scrollbar-track {
          border-radius: 10px;
          background: <?php echo $scrollbarBg; ?>;
        }
        ::-webkit-scrollbar {
          width: 12px;
        }

        .filterBar {
          background-color: <?php echo $secondaryBg; ?>;
          border: <?php echo $borderWidth; ?> solid <?php echo $borderColor; ?>;
          border-radius: 8px;
          font-family: 'Roboto', sans-serif; /* Modern font */
          color: <?php echo $textColor; ?>;
        }

        .stuffParent {
          position:relative;
          top: 0px;
          bottom: 0px;
          left: 0px;
          right: 0px;
          width: 100%;
          height: 100%;
        }

        .stuff {
          position: absolute;
          top: 4px;
          bottom: 4px;
          left: 4px;
          right: 4px;
        }

        .myStuff {
          background-color: <?php echo $primaryBg; ?>;
          border: <?php echo $borderWidth; ?> solid <?php echo ($folderPath === "GudnakSim" ? "transparent" : ($folderPath === "GrandArchiveSim" ? $borderColor : "#5a5a5a")); ?>;
          border-radius: 8px;
          font-family: 'Roboto', sans-serif; /* Modern font */
          color: <?php echo $textColor; ?>;
        }

        .myStuffWrapper {
          background-color: <?php echo $secondaryBg; ?>;
        }

        .theirStuff {
          background-color: <?php echo $secondaryBg; ?>;
        }

        .theirStuffWrapper {
          background-color: <?php echo $secondaryBg; ?>;
        }

        /* ---- Mobile layout (≤1000px): deck editor panel reorganization ---- */
        @media (max-width: 1000px) {
          body, html { overflow-x: hidden; }
          .stuffParent { overflow: hidden; }
          /* Tighter radius on mobile for more screen real-estate */
          .myStuff { border-radius: 4px !important; }
          /* Header nav wraps gracefully on small screens */
          .flex-item { flex-wrap: wrap; }
        }
        </style>

    <?php

    $gameName = TryGet("gameName", "");
    if (!IsGameNameValid($gameName)) {
      echo ("Invalid game name.");
      exit;
    }
    $viewerMaxSeats = SimGameMaxSeats($folderPath);   // Twin Suns: 4 real seats, else 2
    $viewerInfo = NormalizeViewerIdentity(TryGet("playerID", "S"), $viewerMaxSeats);
    if ($viewerInfo['viewerID'] === '') {
      echo ("Invalid player ID.");
      exit;
    }
    $playerID = $viewerInfo['viewerID'];
    $viewerPerspective = NormalizeViewerPerspective($viewerInfo, TryGet("viewerPerspective", ""), $viewerMaxSeats);
    $isSpectatorViewer = $viewerInfo['isSpectator'];
    // Twin Suns view-cycling: which opponent seat to show as "their" board. The generated render
    // (NextTurnRender.php) re-validates this against live seats and falls back to the next live seat,
    // so passing a bogus value is safe. Absent/invalid → next-live (2-player = the one opponent).
    $opponentID = intval(TryGet("opponentID", "0"));

    if (!SimGameExists($folderPath, $gameName)) {
      echo ("Game does not exist");
      exit;
    }

    // The session was started at the very top of this file (before any output), so
    // $_SESSION is populated here and further down (e.g. the deck visibility dropdown's
    // Team/Patreon options). Resolve seat auth, then release the session lock so
    // concurrent same-session requests aren't blocked ($_SESSION stays readable after close).
    $authKey = SimGameResolveBoardAuthKey($folderPath, $gameName, $playerID, TryGet("authKey", ""));
    if (session_status() === PHP_SESSION_ACTIVE) session_write_close();

    if (!SimGameValidateViewerAuth($folderPath, $gameName, $viewerInfo, $authKey)) {
      SimGameRenderInvalidAuthPage($folderPath, $gameName, $playerID);
    }

    $spectatorAuthKey = SimGameGetSpectatorAuthKey($folderPath, $gameName);
    $privateSpectatorAuthRequired = SimGameIsPrivateGame($folderPath, $gameName);

    include "./" . $folderPath . "/ZoneClasses.php";
    include "./" . $folderPath . "/ZoneAccessors.php";
    include "./" . $folderPath . "/GamestateParser.php";
    include "./Core/UILibraries.php";
    include_once "./Core/RegressionTestFramework.php";
    include_once "./Core/MatchReplay.php";
    include "./Core/Constants.php";
    include_once "./AccountFiles/AccountSessionAPI.php";
    include_once "./Assets/patreon-php-master/src/PatreonDictionary.php";
    include_once "./Assets/patreon-php-master/src/PatreonLibraries.php";

    ParseGamestate("./" . $folderPath . "/");

    function IsRegressionLocalDevelopmentRequest() {
      if (getenv('DEVENV') === 'true') return true;
      $remoteAddr = $_SERVER['REMOTE_ADDR'] ?? '';
      $host = strtolower(strval($_SERVER['HTTP_HOST'] ?? $_SERVER['SERVER_NAME'] ?? ''));
      if (substr($host, 0, 1) === '[') {
        $closeBracket = strpos($host, ']');
        if ($closeBracket !== false) $host = substr($host, 0, $closeBracket + 1);
      } else if (substr_count($host, ':') === 1) {
        $host = preg_replace('/:\d+$/', '', $host);
      }
      return in_array($remoteAddr, ['127.0.0.1', '::1'], true) &&
        in_array($host, ['localhost', '127.0.0.1', '::1', '[::1]'], true);
    }

    $canUseRegressionControls = IsRegressionLocalDevelopmentRequest();
    $showRegressionControls =
      $canUseRegressionControls &&
      function_exists('SupportsRegressionRecording') &&
      SupportsRegressionRecording() &&
      !$isSpectatorViewer;
    $showManualControls = $showRegressionControls && in_array($folderPath, ['GrandArchiveSim', 'AzukiSim'], true);
    $regressionRecordingActive = $showRegressionControls ? RegressionIsRecordingActive($folderPath, $gameName) : false;
    $regressionFixtureOptions = $showRegressionControls ? RegressionListFixtureOptions($folderPath) : [];
    $regressionReplayState = $showRegressionControls ? RegressionReadReplayState($folderPath, $gameName) : null;
    $selectedRegressionFixtureSlug = is_array($regressionReplayState) ? strval($regressionReplayState['slug'] ?? '') : '';
    $matchReplayEnabled = MatchReplayIsEnabled();
    $matchReplayCanDownload = $matchReplayEnabled && MatchReplayCanDownload();
    $matchReplayPlaybackState = $matchReplayEnabled ? MatchReplayPlaybackState() : null;

    function IsDarkMode() { return false; }
    function IsMuted() { return false; }
    function AreAnimationsDisabled() { return false; }
    function IsChatMuted() { return false; }

    /*
    if ($currentPlayer == $playerID) {
      $icon = "ready.png";
    } else {
      $icon = "notReady.png";
    }
    echo '<link id="icon" rel="shortcut icon" type="image/png" href="./Images/' . $icon . '"/>';
    */
    $darkMode = IsDarkMode($playerID);

    if ($darkMode) $backgroundColor = "rgba(20,20,20,0.70)";
    else $backgroundColor = "rgba(255,255,255,0.70)";

    $borderColor = ($darkMode ? "#DDD" : "#1a1a1a");

    $assetPath = function_exists('GetAssetReflectionPath') ? GetAssetReflectionPath($folderPath) : $folderPath;
    $dictionaryFiles = glob("./" . $assetPath . "/GeneratedCode/GeneratedCardDictionaries*.js");
    $generateFilename = $dictionaryFiles[0];
    $lastSlashPos = strrpos($generateFilename, '/');
    if ($lastSlashPos !== false) {
      $generateFilename = substr($generateFilename, $lastSlashPos + 1);
    }
    echo '<script src="./' . $assetPath . '/GeneratedCode/' . $generateFilename . '"></script>';

    // Include GeneratedMacroCount.js for ability count and names (if it exists)
    $macroCountFile = "./" . $assetPath . "/GeneratedCode/GeneratedMacroCount.js";
    if (file_exists($macroCountFile)) {
      echo '<script src="' . $macroCountFile . '?v=' . @filemtime($macroCountFile) . '"></script>';
    }
    $gameLogClientFile = "./" . $folderPath . "/Custom/GameLogClient.js";
    $supportsGameLog = function_exists('GetModuleConfig') && GetModuleConfig('GameLog') !== null;
    if ($supportsGameLog && file_exists($gameLogClientFile)) {
      echo '<script src="' . $gameLogClientFile . '?v=' . @filemtime($gameLogClientFile) . '"></script>';
      echo '<script>if(window.GameLogClient){window.GameLogClient.init('
        . json_encode([
          'gameName' => strval($gameName),
          'viewer' => intval($viewerPerspective),
        ], JSON_UNESCAPED_SLASHES)
        . ');}</script>';
    }

    ?>

    <script>
      window.MatchReplayConfig = <?= json_encode([
        'enabled' => $matchReplayEnabled,
        'rootName' => $folderPath,
        'canDownload' => $matchReplayCanDownload,
        'playbackState' => $matchReplayPlaybackState,
        'apiBaseUrl' => './APIs/MatchReplay.php',
        'processInputUrl' => './ProcessInput.php',
        'nextTurnBaseUrl' => './NextTurn.php',
      ], JSON_UNESCAPED_SLASHES); ?>;
      if (window.MatchReplayClient) {
        window.MatchReplayClient.init(window.MatchReplayConfig);
      }
    </script>

    <head>
      <?php
        // In-game board design-system stack, derived from the app's SiteDef `theme` key.
        // .btn/.switch-scoped only — NOT components.css (its bare-`button` rule would restyle
        // every raw board button). 'neutral'/unknown links no overlay (tokens.css defaults win).
        require_once __DIR__ . '/SharedUI/Render/Head.php';   // pulls in SiteDef.php + _VersionAsset()
        // LoadSiteDef throws when a root has no SiteDef — fall back to neutral.
        $__siteDef = [];
        try { $__siteDef = LoadSiteDef($folderPath); } catch (\Throwable $e) { $__siteDef = []; }
        $__theme   = is_string($__siteDef['theme'] ?? null) ? $__siteDef['theme'] : 'neutral';
        $__board   = [
          '/TCGEngine/SharedUI/css/tokens.css',
          '/TCGEngine/SharedUI/css/button.css',
          '/TCGEngine/SharedUI/css/switch.css',
          '/TCGEngine/SharedUI/css/card-touch.css',   // suppresses the iOS long-press image callout
        ];
        $__themePath = "/TCGEngine/SharedUI/Themes/$__theme.tokens.css";
        if ($__theme !== 'neutral' && @file_exists(($_SERVER['DOCUMENT_ROOT'] ?? '') . $__themePath)) {
          $__board[] = $__themePath;
        }
        // SWUSim's New Petranaki HUD glass TOKENS + the .pa-glass layers, so the in-game sidebar can
        // be the same surface as the rest of the site (owner, 2026-09-22).
        // ⚠ Deliberately NOT swusim-overrides.css: that file carries per-surface selectors for SITE
        // pages (nav chips, .container panels, the waiting-room card) which have no business running
        // on a game board. css/petranaki-glass.css is the tokens and the reusable class only.
        if ($folderPath === 'SWUSim') {
          $__board[] = '/TCGEngine/SharedUI/Sites/SWUSim/css/petranaki-glass.css';
        }
        foreach ($__board as $__f) {
          echo '      <link rel="stylesheet" href="' . _VersionAsset($__f) . "\">\n";
        }
        $__boardTitle = $folderPath === 'HellbreakDeck' && is_string($__siteDef['branding']['headTitle'] ?? null)
          ? $__siteDef['branding']['headTitle']
          : $folderPath;
        $__legacyFavicon = $folderPath === 'SWUDeck'
          ? '/TCGEngine/Assets/Images/blueDiamond.png'
          : ($folderPath === 'AzukiDeck'
            ? '/TCGEngine/Assets/Images/icons/gudnakIcon.png'
            : ($folderPath === 'SoulMastersDB'
              ? '/TCGEngine/Assets/Images/icons/soulMastersIcon.png'
              : null));
        // Roots whose BOARD takes its favicon from the SiteDef — the branding source of truth.
        // ⚠ This is an ALLOWLIST whose default is "no favicon at all": a root listed neither here nor
        // in the legacy chain above emits no <link rel="icon">, so its board tab shows the browser
        // default. That is exactly how the SWUSim board sat unbranded while every SharedUI page around
        // it had an icon. Flipping the default to "use the SiteDef whenever it declares one" would
        // brand every board at once — but most SiteDefs still point at the shared gudnakIcon
        // placeholder, so that is a product call, not a refactor. Add roots here as they get real art.
        $__siteDefFaviconRoots = ['HellbreakDeck', 'SWUSim', 'FaBSim'];
        $__boardFavicon = in_array($folderPath, $__siteDefFaviconRoots, true)
                          && is_string($__siteDef['branding']['favicon'] ?? null)
          ? $__siteDef['branding']['favicon']
          : $__legacyFavicon;
      ?>
      <?php if ($__boardFavicon): ?>
      <link rel="icon" href="<?php echo htmlspecialchars($__boardFavicon, ENT_QUOTES); ?>">
      <?php endif; ?>
      <meta charset="utf-8">
      <title><?php echo htmlspecialchars($__boardTitle, ENT_QUOTES); ?></title>
      <link rel="preconnect" href="https://fonts.googleapis.com">
      <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
      <link href="https://fonts.googleapis.com/css2?family=Roboto:ital,wght@0,100;0,300;0,400;0,500;0,700;0,900;1,100;1,300;1,400;1,500;1,700;1,900&display=swap" rel="stylesheet">
      <link href="https://fonts.googleapis.com/css2?family=Barlow:ital,wght@0,100;0,200;0,300;0,400;0,500;0,600;0,700;0,800;0,900;1,100;1,200;1,300;1,400;1,500;1,600;1,700;1,800;1,900&family=Gemunu+Libre:wght@200..800&display=swap" rel="stylesheet">
    </head>

    <script>
<?php if ($folderPath === 'SWUSim') { ?>
      // The multiplayer TABLE (SWUSim/Custom/TableLayout.php): which games get it and who sits where, for this viewer (a spectator
      // gets the seat they picked). {kind:''} on every other page. Published before the first render and before the card size.
      window.SWUTableLayout = <?php echo json_encode(function_exists('SWUTableClientConfig') ? SWUTableClientConfig(intval($viewerPerspective)) : ['kind' => '']); ?>;
<?php } ?>
      function CalculateCardSizeByWidth() {
<?php if ($folderPath === 'SWUSim') { ?>
        // The table: two columns side by side when the window is wide (> 900px), the log/chat sidebar beside them (its width is
        // SWUTableLayout.sidebarW — TableLayout.php); card size from ONE column's width, the same in both (as the 1v1 Always Two
        // table). A narrow window stacks the columns: the window's own width.
        if (window.SWUTableLayout && window.SWUTableLayout.kind) {
          var tblSb = typeof window.SWUTableLayout.sidebarW === 'number' ? window.SWUTableLayout.sidebarW : 280;
          var tblW = window.innerWidth > 900 ? (window.innerWidth - tblSb) / 2 : window.innerWidth;
          return Math.max(36, Math.min(80, Math.floor((tblW - 24 - 7 * 4) / 7)));
        }
<?php } ?>
<?php if ($folderPath === 'SWUSim') { ?>
        // A half of the 1v1 Always Two table (SWUSim/AlwaysTwoTable.php): the two halves are ONE table, so both get the same card
        // size, from the BOARD's width — not the frame's. The 'a2' half's frame also holds the 280px log/chat sidebar
        // (GameLayoutShared.php pins it when the table is wide), which on a 1920 screen pushed that frame past 1000px into the desktop branch
        // (68px cards beside the other half's 80px). Owner, 2026-11-20: "static like a real tabletop game".
        var a2Embed = (/[?&]swuEmbed=(a2|a2side)(?:&|$)/.exec(location.search) || [])[1];
        if (a2Embed) {
          // The sidebar is beside the board only when the TABLE is wide (> 900px — the same test GameLayoutShared.php uses for 'a2-wide').
          var a2TableW; try { a2TableW = (window.top || window).innerWidth; } catch (e) { a2TableW = window.innerWidth; }
          var a2BoardW = window.innerWidth - ((a2Embed === 'a2' && a2TableW > 900) ? 280 : 0);
          return Math.max(36, Math.min(80, Math.floor((a2BoardW - 24 - 7 * 4) / 7)));
        }
<?php } ?>
        if (window.innerWidth <= 1000) {
          var viewportWidth = (window.visualViewport && window.visualViewport.width) ? window.visualViewport.width : window.innerWidth;
          // Phone-specific layouts can show fewer, larger cards. Gate on the same
          // phone/query override triggers their mobile layouts use, so a narrow desktop window
          // that keeps the wide desktop layout still gets the historical small-card grid.
          var isSWUDeckPhone = <?php echo (in_array($folderPath, ['SWUDeck', 'AzukiDeck'], true) ? 'true' : 'false'); ?> &&
            (/iPhone|iPod|Android.*Mobile|Windows Phone|BlackBerry|webOS|Opera Mini|IEMobile/i.test(navigator.userAgent)
              || /[?&](?:swuLayout|azukiLayout)=mobile/.test(location.search));
          var isAzukiPhone = <?php echo ($folderPath === 'AzukiSim' ? 'true' : 'false'); ?> &&
            (/iPhone|iPod|Android.*Mobile|Windows Phone|BlackBerry|webOS|Opera Mini|IEMobile/i.test(navigator.userAgent)
              || /[?&]azukiLayout=mobile/.test(location.search));
          var isGrandArchivePhone = <?php echo ($folderPath === 'GrandArchiveSim' ? 'true' : 'false'); ?> &&
            (/iPhone|iPod|Android.*Mobile|Windows Phone|BlackBerry|webOS|Opera Mini|IEMobile/i.test(navigator.userAgent)
              || /[?&](gaLayout|grandArchiveLayout)=mobile/.test(location.search));
          var mobileColumns = isSWUDeckPhone ? 4 : ((isAzukiPhone || isGrandArchivePhone) ? 6 : 7);
          var maxCardSize = isSWUDeckPhone ? 120 : ((isAzukiPhone || isGrandArchivePhone) ? 62 : 80);
          var rowPadding = 24; // account for wrapper padding and edge spacing
          var perCardHorizontalSpacing = 4; // two 1px margins + buffer for layout rounding
          var calculatedSize = Math.floor((viewportWidth - rowPadding - (mobileColumns * perCardHorizontalSpacing)) / mobileColumns);
          return Math.max(36, Math.min(maxCardSize, calculatedSize));
        }
        // AzukiSim's desktop board has six field rows plus the two hands. Size its
        // cards from both viewport axes so ultrawide/4K displays grow without a
        // short browser window making the board overflow vertically.
        <?php if ($folderPath === 'AzukiSim') { ?>
        return Math.max(88, Math.min(window.innerWidth / 16, window.innerHeight / 11.25, 168));
        <?php } else { ?>
        // SWUDeck's desktop deck editor shows larger cards (smaller divisor => bigger card,
        // fewer per row); other sims keep the historical /16 sizing.
        // ⚠ SWUSim's +33% is NOT applied here. It is height-aware and lives in CalculateCardSize()
        // below, because this function only sees WIDTH — and a flat width-side boost is exactly what
        // broke 1920x1080 (cards 33% larger in a viewport with no spare height: upgrade rows spilled
        // out of the arena and the whole board read as cramped).
        return window.innerWidth / <?php echo (in_array($folderPath, ['SWUDeck', 'AzukiDeck'], true) ? '13.5' : '16'); ?>;
        <?php } ?>
      }

      function CalculateCardSize() {
        var size = CalculateCardSizeByWidth();
<?php if ($folderPath === 'SWUSim') {
        require_once __DIR__ . '/SWUSim/Custom/GameLayoutDevice.php';   // SWUSimIsMobileRequest
        // The multiplayer table is built on the phone layout's rows, so it takes no desktop height boost: its size is the column rule.
        if (!SWUSimIsMobileRequest() && !(function_exists('SWUTableLayoutKind') && SWUTableLayoutKind() !== '')) { ?>
        // SWUSim's wide board is constrained by HEIGHT before width: it stacks two hand
        // bands plus a leader+base centre column per side. Measured, in units of cardSize:
        // hands 2 x 1.475, leader+base 4 x ~1.2, plus fixed gaps/padding/arena margins —
        // about 8 cardSizes plus ~48px. So clamp by height as well as width.
        //
        // Deliberately a CLAMP on top of the width result, not a replacement: the width
        // branches above stay authoritative, so every viewport that already fit is
        // untouched (1920x1080 stays 120, 800x1000 stays 80). Only viewports whose height
        // is the binding constraint change — which is the bug. Without this, a 780x438
        // laptop fell into the <=1000 phone-grid branch, which forced cardSize UP to 80 and
        // left the leader rendering inside the hand band, on top of the hand cards.
        //
        // Phones are excluded: they get GameLayoutMobile's vertical stack, a different
        // budget entirely. The floor stops the board becoming unreadable below ~400px tall,
        // where it can no longer fit at any size.
        //
        // Solved rather than guessed. Below 680px tall the centre lane puts leader and base
        // SIDE BY SIDE (see the max-height block in SWUSim/Custom/GameLayout.php), so a half
        // board costs one card row, not two: leader-or-base (cs + 13.3) + 16px padding, the
        // hand band at 1.475*cs, and ~45px reserved for the two-row initiative/pass cluster.
        //     cs + 29.3  <=  H/2 - 4 - 1.475cs - 45   ->   cs <= (H - 157) / 4.95
        // Every common resolution stays width-bound and therefore unchanged (1920x1080 -> 120,
        // 1366x768 -> 85.4, 1280x800 -> 80, 1024x640 -> 64), and 780x438 comes back up to the
        // width-derived 48.75 rather than the 39.3 the stacked lane forced.
        // ── HD boost: bigger cards, but only where the viewport actually has the height ────────
        // User request 2026-09-02: on a 2030x1275 board the cards and badges read too small — make
        // them 33% bigger. Applied as a HEIGHT-BUDGETED boost, not a flat width multiplier.
        //
        // WHY NOT A FLAT +33%: it was tried (divisor 16 -> 12) and it is wrong on short viewports.
        // The board is height-bound, not width-bound: the bottom half has to hold the hand band
        // (1.10 * cs), the bottom gap, the arena margin, the initiative/pass cluster AND an arena row
        // whose cards carry upgrade strips below them. At 1920x1080 a flat boost gave cs=160 and the
        // upgrade rows spilled straight out of the arena bracket. 1275px of height affords the full
        // 33%; 1080px does not.
        //
        // The budget line cs <= (H - 250) / 6.0 is solved from the two ends we care about: it clears
        // the full 4/3 boost at 1275 tall (170.8 >= 169.2) and lands 1920x1080 at ~138, which fits.
        //
        // ⚠ THE OUTER Math.max IS A NO-SHRINK GUARANTEE. `size` here is the historical width-derived
        // value, so no viewport can ever come out SMALLER than it is today — the boost can only add.
        // That is what keeps short/narrow boards (1366x768, 1024x640) and the <=1000px mobile grid
        // byte-identical instead of being dragged down by the height budget.
        // The 2P desktop TOP BAR (44px, see GameLayout.php #swuHudBarCss) takes height off both halves: budget it, or short windows
        // (900x600) draw cards 8% too big and the units run into the midline. The bar is permanent now (the old ?swuHud=panel / localStorage swuHudBar switch is gone); only a DOCKED tray (localStorage swuTrayDocked) has no bar.
        // Band re-derivation (owner 2026-12-18): the merged name/resources line now sits beside the piles instead of above the hand body, so each half's band reserves
        // max(hand, piles + 7 + 30) instead of hand + 30: 30px per half, 60px of the height-independent term, is returned to the board (measured: the arena columns grew
        // 30px at both ends at every size). bandFreed is added back into BOTH fixed terms below (250 -> 190 and 193 -> 133) — the 6.0 / 4.95 slopes are untouched.
        // 3-line left cluster (owner 2026-12-18, later): the band block is now TWO 25px lines (50px) above the piles, so a half reserves max(hand, pile + 7 + 50) (+ the bottom gap). With
        // hand-h = max(min(118, 1.475cs), 1.10cs) and pile = clamp(52, .7cs, 64) the hand is the taller term from cs ~ 88 up (1366x768 -> 118 vs 119: +1px; 1728x932 -> 127.9 vs 121),
        // i.e. at every size where THIS height budget is the binding term, so bandFreed stays 60. Below cs ~ 88 the block is taller than the hand (900x600: 109 vs 80; 1024x640: 109 vs 94),
        // but those windows are WIDTH-bound (the fit-4 / width size wins the min() above), so the budget is not what sets their card size; the arenas simply get that much less height.
        var bandFreed = 60;
        var hudBarH = 44;
        try {
          if (localStorage.getItem('swuTrayDocked') === '1') hudBarH = 0;
        } catch (e) {}
        size = Math.max(size, Math.min(size * (4 / 3), (window.innerHeight - 250 + bandFreed - hudBarH) / 6.0));

        // ── FOUR CARDS PER ARENA ROW (owner 2026-12-18: "a calculated width that allows 4 cards per row based on the screensize") ──
        // The width-derived size above lets 2-3 cards fit across one arena column on a small window (900x600: 2), which reads cramped. Solve cs so that
        // four unit slots fit one column's content box, and take the SMALLER of that and the height-budgeted size just computed (the budget stays
        // authoritative: tall/wide windows are unchanged, short/narrow ones shrink to 4 per row).
        //   content box  = colW - 2*(bleed + pad)      colW = col-w - 2*margin + 2*bleed      col-w = (board - resBadge(0) - center - 20) / 2
        //   => inner(cs) = (board - center(cs) - 20) / 2 - 2*margin - 2*pad(cs)       margin 24, pad(cs) = min(14, 0.16 cs)
        //   a unit slot is cs + 6 (card box cs + 4 incl. border, + the renderer's 2 x 1px margins; measured pitch = box + margins + gap), units are 10px apart:   need(cs) = 4 (cs + 6) + 3 * 10 + 8 (scrollbar gutter safety)
        //   center(cs) mirrors GameLayout.php: raw = 1.35 cs + 18; <= 680px tall the lane is two cards wide (2 raw + 6); otherwise capped 160 (<= 1100px) / 140 (<= 800px).
        //   The taller-window height cap on the lane (min-height: 681px block) only ever makes the real centre NARROWER, i.e. the column wider, so ignoring it is
        //   conservative: it can leave up to ~half the centre's saving as slack, never enough for a fifth card.
        //   inner - need falls monotonically with cs, so bisect for the root. The board is the window minus the docked log column (0 when it floats).
        if (!/[?&]swuEmbed=/.test(location.search)) {
          var fitVW = window.innerWidth, fitVH = window.innerHeight, fitSide = 0;
          try { if (localStorage.getItem('swuTrayDocked') === '1') fitSide = fitVW <= 800 ? 0 : (fitVW <= 1100 ? 220 : Math.min(200, Math.max(160, fitVW * 0.14))); } catch (e) {}
          var fitCenter = function (cs) {
            var raw = cs * 1.35 + 18;
            if (fitVH <= 680) return 2 * raw + 6;
            return fitVW <= 800 ? Math.min(140, raw) : (fitVW <= 1100 ? Math.min(160, raw) : raw);
          };
          var fitSlack = function (cs) {
            return ((fitVW - fitSide) - fitCenter(cs) - 20) / 2 - 48 - 2 * Math.min(14, cs * 0.16) - (4 * (cs + 6) + 30 + 8);
          };
          var fitLo = 20, fitHi = 400;
          for (var fi = 0; fi < 40; fi++) { var fitMid = (fitLo + fitHi) / 2; if (fitSlack(fitMid) >= 0) fitLo = fitMid; else fitHi = fitMid; }
          size = Math.min(size, Math.floor(fitLo * 10) / 10);
        }

        // Absolute safety clamp (pre-existing, 157 -> 193 for the new --swu-hand-bottom-gap: the
        // bottom band now reserves a few px so the hand is not flush against the viewport edge).
        // It bounds the mobile-grid branch and very short viewports, which the boost above does not.
        size = Math.max(38, Math.min(size, (window.innerHeight - 193 + bandFreed - hudBarH) / 4.95));
<?php   } elseif (SWUSimIsMobileRequest() && (function_exists('GetSeatOrderArray') ? count(GetSeatOrderArray()) : 2) <= 2) { ?>
        // ── PHONE, 2-player board: THREE CARDS PER ARENA ROW (owner 2026-12-18). Space | Ground sit side by side inside one mat, so a column's row is
        // narrow; the old rule (W-52)/7 left room for only two. Solve cs from the real geometry (measured at 320-600px, GameLayoutMobile.php swu-m2):
        //   arena row width aW = (W - 84) / 2     (W - 74 at <= 380px, where the mat's side margin/padding is 13/6 instead of 16/8)
        //   a unit slot is cs + 6 (card box cs + 4, + 2 x 1px renderer margins); the units are 8px apart (GameLayoutMobile.php sets column-gap 8 on the 2P phone arenas)
        //   3 (cs + 6) + 2 * 8 + 4 (scrollbar safety) <= aW     =>    cs = (aW - 38) / 3
        // The old 36px floor and 80px ceiling stay. Not applied to the 3P/4P phone boards (their seat rows have other geometry) or the Always Two embeds.
        if (!/[?&]swuEmbed=/.test(location.search)) {
          var phoneVW = (window.visualViewport && window.visualViewport.width) ? window.visualViewport.width : window.innerWidth;
          var phoneAW = phoneVW <= 380 ? (phoneVW - 74) / 2 : (phoneVW - 84) / 2;
          size = Math.max(36, Math.min(80, Math.floor(((phoneAW - 38) / 3) * 10) / 10));
        }
<?php   }
      } ?>
        return size;
      }

      var cardSize = CalculateCardSize();
      window.cardSize = cardSize;
      <?php if ($folderPath === 'AzukiSim') { ?>
      document.documentElement.style.setProperty('--azuki-card-size', cardSize + 'px');
      <?php } ?>

      window.addEventListener('resize', function() {
        window.cardSize = CalculateCardSize();
        <?php if ($folderPath === 'AzukiSim') { ?>
        document.documentElement.style.setProperty('--azuki-card-size', window.cardSize + 'px');
        <?php } ?>
      });

      // Note: 96 is the historical default card size.

    </script>

    <?php if ($folderPath === 'SWUSim'): /* the shared card-preview hover delay jsInclude.js reads */ ?>
    <script src="./Core/SWUSimCardPreviewDelay.js?v=<?php echo filemtime('./Core/SWUSimCardPreviewDelay.js'); ?>"></script>
    <?php /* the docked card-info panel (hover / long-press): art + rules text + keyword meanings + lasting effects */ ?>
    <script src="./Core/SWUCardInfoPanel.js?v=<?php echo filemtime('./Core/SWUCardInfoPanel.js'); ?>"></script>
    <?php endif; ?>
    <script src="./Core/jsInclude.js?v=<?php echo filemtime('./Core/jsInclude.js'); ?>"></script>
    <?php if ($folderPath === 'SWUSim'): /* localized card art (images only): rewrites SWU card-art URLs */ ?>
    <script src="./Core/SWUCardI18n.js?v=<?php echo filemtime('./Core/SWUCardI18n.js'); ?>"></script>
    <?php endif; ?>
    <script src="./<?php
      $generateFilename = glob("./" . $folderPath . "/GeneratedUI*.js")[0];
      $lastSlashPos = strrpos($generateFilename, '/');
      if ($lastSlashPos !== false) {
        $generateFilename = substr($generateFilename, $lastSlashPos + 1);
      }
      $fileMtime = @filemtime("./" . $folderPath . "/" . $generateFilename);
      echo("$folderPath/$generateFilename?v=$fileMtime");
      ?>">

    </script>

    <style>
      :root {
        <?php if (IsDarkMode($playerID)) echo ("color-scheme: dark;");
        else echo ("color-scheme: light;");

        ?>
      }
    </style>

  </head>

  <?php
    $initialGamestateUpdateMarker = 0;
    if (function_exists('GamestateUsesMemoryStorage') && GamestateUsesMemoryStorage()) {
      $initialGamestateUpdateMarker = intval($updateNumber);
    } else {
      $gamestateFile = "./" . $folderPath . "/Games/" . $gameName . "/Gamestate.txt";
      if (is_file($gamestateFile)) {
        $initialGamestateUpdateMarker = intval(filemtime($gamestateFile));
      }
    }
  ?>
  <body onkeydown='Hotkeys(event)' onload='OnLoadCallback(<?php echo ($initialGamestateUpdateMarker); ?>)'>

    <?php
      // Check if coming from match (for fade-in effect)
      $fromMatch = TryGet("fromMatch", "0");
      if ($fromMatch === "1") {
        echo '<style>
          @keyframes cloudsPartTop {
            0% { transform: translateY(0); opacity: 1; }
            100% { transform: translateY(-100%); opacity: 0; }
          }
          @keyframes cloudsPartBottom {
            0% { transform: translateY(0); opacity: 1; }
            100% { transform: translateY(100%); opacity: 0; }
          }
          @keyframes cloudsDrift {
            0% { background-position: 0% 50%; }
            100% { background-position: 100% 50%; }
          }
          .cloud-overlay {
            position: fixed;
            left: 0;
            right: 0;
            height: 55%;
            z-index: 9999;
            pointer-events: none;
            background: linear-gradient(180deg,
              rgba(60, 70, 80, 0.98) 0%,
              rgba(80, 90, 100, 0.95) 30%,
              rgba(100, 110, 120, 0.9) 60%,
              rgba(140, 150, 160, 0.7) 80%,
              rgba(180, 190, 200, 0.3) 95%,
              transparent 100%);
          }
          .cloud-overlay::before {
            content: "";
            position: absolute;
            top: 0;
            left: 0;
            right: 0;
            bottom: 0;
            background-image:
              radial-gradient(ellipse 80% 40% at 20% 60%, rgba(255,255,255,0.15) 0%, transparent 50%),
              radial-gradient(ellipse 60% 30% at 70% 40%, rgba(255,255,255,0.1) 0%, transparent 50%),
              radial-gradient(ellipse 90% 50% at 50% 80%, rgba(255,255,255,0.12) 0%, transparent 50%),
              radial-gradient(ellipse 70% 35% at 30% 30%, rgba(200,210,220,0.1) 0%, transparent 50%);
            animation: cloudsDrift 2s ease-out forwards;
          }
          .cloud-overlay-top {
            top: 0;
            animation: cloudsPartTop 1.2s ease-in-out 0.3s forwards;
          }
          .cloud-overlay-bottom {
            bottom: 0;
            transform: scaleY(-1);
            animation: cloudsPartBottom 1.2s ease-in-out 0.3s forwards;
          }
        </style>
        <div class="cloud-overlay cloud-overlay-top"></div>
        <div class="cloud-overlay cloud-overlay-bottom"></div>
        <script>
          // Remove the fromMatch parameter from the URL and clean up clouds after animation
          document.addEventListener("DOMContentLoaded", function() {
            var url = new URL(window.location);
            url.searchParams.delete("fromMatch");
            window.history.replaceState({}, document.title, url.toString());

            // Remove cloud overlays after animation completes
            setTimeout(function() {
              var clouds = document.querySelectorAll(".cloud-overlay");
              clouds.forEach(function(cloud) { cloud.remove(); });
            }, 1600);
          });
        </script>';
      }
    ?>

    <?php /* The legacy 30-second idle timer, its two "kicked for inactivity" popups and the
         SubmitInput("100005"/"100006") posts lived here and were DELETED on 2026-09-17, replaced by the
         real inactivity clock (spec docs/superpowers/specs/2026-09-17-swusim-inactivity-timer-and-kick-design.md).
         They were inert three times over: gated on an #iconHolder element that exists nowhere, posting
         two modes with no server handler, and calling a forfeit function with no callers — and they
         reset on document.onmousemove, so merely moving the pointer counted as playing.
         The clock now lives server-side (Core/GamePresence.php + SWUSim/Custom/InactivityClock.php) and
         only a state-changing ACTION resets it. */ ?>
    <script>
      var _lastUpdate = 0;
    </script>
    <!-- Your-turn chime (SWUSim: played by swuPlayTurnChime in GameLayoutShared.php).
         This element was inherited from SWUOnline and had been COMMENTED OUT, together with the
         favicon swap above it, because its playback was never ported — so nothing referenced it.
         ⚠ Its src was also "../Assets/…", which from /TCGEngine/NextTurn.php resolves to /Assets/…
         and 404s (measured). Root-absolute now, matching GrandArchiveSim's MainMenu sound. -->
    <audio id="yourTurnSound" src="/TCGEngine/Assets/prioritySound.wav" preload="auto"></audio>
    <script>
      window.RefreshMostRecentSimGameTimestamp = function() {
        var rawPlayerID = <?php echo json_encode(strval($playerID)); ?>;
        if (['1', '2', '3', '4'].indexOf(rawPlayerID) < 0) return;
        var authKey = <?php echo json_encode(strval($authKey)); ?>;
        var folderPath = <?php echo json_encode(strval($folderPath)); ?>;
        var gameName = <?php echo json_encode(strval($gameName)); ?>;
        if (!authKey || !folderPath || !gameName) return;

        try {
          localStorage.setItem('tcgengine:lastSimGame:' + folderPath, JSON.stringify({
            rootName: folderPath,
            gameName: gameName,
            playerID: rawPlayerID,
            authKey: authKey,
            updatedAt: Date.now()
          }));
        } catch (e) {}

        document.cookie = <?php echo json_encode(SimGameSeatCookieName($folderPath)); ?> + '=' + encodeURIComponent(authKey) + '; max-age=' + (30 * 24 * 60 * 60) + '; path=' + location.pathname.slice(0, location.pathname.lastIndexOf('/') + 1) + '; SameSite=Lax';
        if (typeof SetCookieValue === 'function') {
          SetCookieValue('lastAuthKey', authKey, 30);
        } else {
          document.cookie = 'lastAuthKey=' + encodeURIComponent(authKey) + '; max-age=' + (30 * 24 * 60 * 60) + '; path=/; SameSite=Lax';
        }
      };
      window.RefreshMostRecentSimGameTimestamp();

      function reload() {
        CheckReloadNeeded(0);
      }

      var _reloadRequestInFlight = false;

      function QueueReload(lastUpdate) {
        if (lastUpdate == "NaN") return;
        window.setTimeout(function() {
          CheckReloadNeeded(lastUpdate);
        }, 0);
      }

      window.QueueGameUpdate = function() {
        QueueReload(_lastUpdate);
      };

      // Opt-in, phone-friendly render diagnostics. Enable with ?renderTrace=1. This deliberately
      // records render/DOM/animation timing only; it does not capture game payloads or auth data.
      window.TCGRenderTrace = (function() {
        var enabled = false;
        try { enabled = new URLSearchParams(window.location.search).get('renderTrace') === '1'; } catch (e) {}
        var noop = function() {};
        if (!enabled) return { enabled: false, mark: noop, snapshot: function() { return {}; }, sampleFrames: noop };

        var startedAt = performance.now();
        var entries = [];
        var maxEntries = 600;
        var panel = null;
        var panelBody = null;
        var logEl = null;
        var toggleBtn = null;

        function shortTarget(el) {
          if (!el || el.nodeType !== 1) return '';
          if (el.id) return '#' + el.id;
          var card = typeof el.closest === 'function' ? el.closest('span[id]') : null;
          if (card && card.id) return '#' + card.id;
          return String(el.className || el.tagName || '').trim().slice(0, 90);
        }

        function snapshot() {
          var allImages = Array.prototype.slice.call(document.images || []);
          var activeAnimations = [];
          try { activeAnimations = typeof document.getAnimations === 'function' ? document.getAnimations() : []; } catch (e) {}
          return {
            exhaustedOverlays: document.querySelectorAll('.exhausted-status-overlay-layer').length,
            exhaustedEntering: document.querySelectorAll('.exhausted-status-card-enter').length,
            wakeEntering: document.querySelectorAll('.wake-status-card-enter').length,
            selectable: document.querySelectorAll('.selectable-card').length,
            activeAnimations: activeAnimations.length,
            images: allImages.length,
            incompleteImages: allImages.filter(function(img) { return !img.complete || img.naturalWidth === 0; }).length,
            incompleteCounterImages: allImages.filter(function(img) {
              return img.classList && img.classList.contains('counter-image-icon') && (!img.complete || img.naturalWidth === 0);
            }).length
          };
        }

        function renderPanel() {
          if (toggleBtn) toggleBtn.textContent = 'Trace ' + entries.length;
          if (!logEl || !panelBody || panelBody.style.display === 'none') return;
          logEl.textContent = entries.slice(-18).map(function(entry) {
            var detail = entry.detail && Object.keys(entry.detail).length ? ' ' + JSON.stringify(entry.detail) : '';
            return entry.ms.toFixed(1).padStart(7, ' ') + '  ' + entry.event + detail;
          }).join('\n');
          logEl.scrollTop = logEl.scrollHeight;
        }

        function mark(eventName, detail) {
          var entry = {
            ms: performance.now() - startedAt,
            event: String(eventName || 'event'),
            detail: detail && typeof detail === 'object' ? detail : {}
          };
          entries.push(entry);
          if (entries.length > maxEntries) entries.splice(0, entries.length - maxEntries);
          try { console.debug('[RenderTrace]', entry.ms.toFixed(1), entry.event, entry.detail); } catch (e) {}
          renderPanel();
        }

        function sampleFrames(update) {
          var frame = 0;
          function sample() {
            frame += 1;
            if (frame <= 4 || frame === 8 || frame === 12) {
              mark('frame:' + frame, Object.assign({ update: update }, snapshot()));
            }
            if (frame < 12) requestAnimationFrame(sample);
          }
          requestAnimationFrame(sample);
          window.setTimeout(function() {
            mark('frame:+300ms', Object.assign({ update: update }, snapshot()));
          }, 300);
        }

        function copyTrace(button) {
          var text = JSON.stringify({ userAgent: navigator.userAgent, viewport: [window.innerWidth, window.innerHeight], entries: entries }, null, 2);
          function done(ok) {
            if (!button) return;
            var original = button.textContent;
            button.textContent = ok ? 'Copied' : 'Copy failed';
            window.setTimeout(function() { button.textContent = original; }, 1200);
          }
          if (navigator.clipboard && typeof navigator.clipboard.writeText === 'function') {
            navigator.clipboard.writeText(text).then(function() { done(true); }, function() { done(false); });
            return;
          }
          try {
            var textarea = document.createElement('textarea');
            textarea.value = text;
            textarea.style.position = 'fixed';
            textarea.style.left = '-10000px';
            document.body.appendChild(textarea);
            textarea.select();
            var copied = document.execCommand('copy');
            textarea.remove();
            done(copied);
          } catch (e) { done(false); }
        }

        function installPanel() {
          if (!document.body || panel) return;
          panel = document.createElement('div');
          panel.id = 'tcg-render-trace';
          panel.style.cssText = 'position:fixed;left:6px;top:52px;z-index:30000;max-width:min(390px,calc(100vw - 12px));font:10px/1.25 ui-monospace,SFMono-Regular,Consolas,monospace;color:#dfffe5;pointer-events:auto;';
          toggleBtn = document.createElement('button');
          toggleBtn.type = 'button';
          toggleBtn.textContent = 'Trace 0';
          toggleBtn.style.cssText = 'padding:6px 9px;border:1px solid #43d66f;border-radius:6px;background:rgba(5,18,10,.94);color:#dfffe5;font:700 11px/1 sans-serif;';
          panelBody = document.createElement('div');
          panelBody.style.cssText = 'display:none;margin-top:4px;padding:6px;border:1px solid rgba(67,214,111,.7);border-radius:6px;background:rgba(3,10,6,.96);box-shadow:0 8px 24px rgba(0,0,0,.55);';
          var actions = document.createElement('div');
          actions.style.cssText = 'display:flex;gap:5px;margin-bottom:5px;';
          var copyBtn = document.createElement('button');
          copyBtn.type = 'button'; copyBtn.textContent = 'Copy JSON';
          var clearBtn = document.createElement('button');
          clearBtn.type = 'button'; clearBtn.textContent = 'Clear';
          [copyBtn, clearBtn].forEach(function(btn) {
            btn.style.cssText = 'padding:4px 7px;border:1px solid #496a52;border-radius:4px;background:#132219;color:#e8ffee;font:10px/1 sans-serif;';
          });
          logEl = document.createElement('pre');
          logEl.style.cssText = 'display:block;width:min(370px,calc(100vw - 30px));height:min(210px,48vh);margin:0;overflow:auto;white-space:pre-wrap;word-break:break-word;color:#dfffe5;';
          toggleBtn.onclick = function() {
            panelBody.style.display = panelBody.style.display === 'none' ? 'block' : 'none';
            renderPanel();
          };
          copyBtn.onclick = function() { copyTrace(copyBtn); };
          clearBtn.onclick = function() { entries.length = 0; mark('trace:cleared', snapshot()); };
          actions.appendChild(copyBtn); actions.appendChild(clearBtn);
          panelBody.appendChild(actions); panelBody.appendChild(logEl);
          panel.appendChild(toggleBtn); panel.appendChild(panelBody);
          document.body.appendChild(panel);
        }

        function installMutationObservers() {
          if (typeof MutationObserver !== 'function') return;
          var mobileRoot = document.getElementById('azukiMobileRoot');
          var roots = mobileRoot ? [mobileRoot] : [document.getElementById('myStuff'), document.getElementById('theirStuff')];
          var globalRoot = document.getElementById('globalStuff');
          if (globalRoot) roots.push(globalRoot);
          roots.filter(Boolean).forEach(function(root) {
            new MutationObserver(function(records) {
              var added = 0, removed = 0, attributes = 0;
              records.forEach(function(record) {
                added += record.addedNodes ? record.addedNodes.length : 0;
                removed += record.removedNodes ? record.removedNodes.length : 0;
                if (record.type === 'attributes') attributes += 1;
              });
              mark('dom:mutations', { root: shortTarget(root), records: records.length, added: added, removed: removed, attributes: attributes });
            }).observe(root, { childList: true, subtree: true, attributes: true, attributeFilter: ['class', 'style', 'src'] });
          });
        }

        function installAnimationTrace() {
          if (!window.Element || !Element.prototype.animate || Element.prototype.__tcgRenderTraceAnimate) return;
          var originalAnimate = Element.prototype.animate;
          Element.prototype.animate = function(keyframes, timing) {
            var target = shortTarget(this);
            var summary = { target: target };
            if (timing && typeof timing === 'object') {
              summary.duration = timing.duration || 0;
              summary.delay = timing.delay || 0;
              summary.fill = timing.fill || '';
            }
            try {
              var frames = Array.isArray(keyframes) ? keyframes : [];
              if (frames.length) {
                summary.fromOpacity = frames[0].opacity;
                summary.toOpacity = frames[frames.length - 1].opacity;
                summary.fromTransform = frames[0].transform || '';
                summary.toTransform = frames[frames.length - 1].transform || '';
              }
            } catch (e) {}
            mark('animate:start', summary);
            var animation = originalAnimate.apply(this, arguments);
            try {
              animation.addEventListener('finish', function() { mark('animate:finish', { target: target }); }, { once: true });
              animation.addEventListener('cancel', function() { mark('animate:cancel', { target: target }); }, { once: true });
            } catch (e) {}
            return animation;
          };
          Element.prototype.__tcgRenderTraceAnimate = true;
        }

        installAnimationTrace();
        window.setTimeout(function() {
          installPanel();
          installMutationObservers();
          mark('trace:ready', snapshot());
        }, 0);

        return { enabled: true, mark: mark, snapshot: snapshot, sampleFrames: sampleFrames, entries: entries };
      })();

      var _renderQueue = [];
      var _renderInProgress = false;
      var _lastRenderedUpdate = 0;

      function ParseFrameAnimations(responseArr) {
        if (!Array.isArray(responseArr) || responseArr.length < 2) return [];
        var raw = responseArr[responseArr.length - 1];
        if (!raw) return [];
        var trimmed = String(raw).trim();
        if (trimmed === "") return [];
        if (trimmed.charAt(0) !== "[" && trimmed.charAt(0) !== "{") return [];
        try {
          var parsed = JSON.parse(trimmed);
          if (Array.isArray(parsed)) return parsed;
          if (parsed && Array.isArray(parsed.animations)) return parsed.animations;
        } catch (e) {}
        return [];
      }

      function ParseChatPayload(responseArr) {
        if (!Array.isArray(responseArr) || responseArr.length < 2) return null;
        var startIndex = responseArr[0] === "CHATONLY" ? 1 : responseArr.length - 1;
        var endIndex = responseArr[0] === "CHATONLY" ? 1 : 1;
        for (var index = startIndex; index >= endIndex; --index) {
          var raw = responseArr[index];
          if (!raw) continue;
          var trimmed = String(raw).trim();
          if (trimmed === "" || trimmed.charAt(0) !== "{") continue;
          try {
            var parsed = JSON.parse(trimmed);
            if (parsed && typeof parsed === "object"
                && Object.prototype.hasOwnProperty.call(parsed, "version")
                && Array.isArray(parsed.messages)) {
              return parsed;
            }
          } catch (e) {}
        }
        return null;
      }

      function ParseBotControllerPayload(responseArr) {
        if (!Array.isArray(responseArr)) return null;
        var prefix = "BOTCONTROLLER:";
        for (var index = 1; index < responseArr.length; ++index) {
          var raw = String(responseArr[index] || "");
          if (raw.indexOf(prefix) !== 0) continue;
          try {
            var parsed = JSON.parse(raw.substring(prefix.length));
            return parsed && typeof parsed === "object" ? parsed : null;
          } catch (e) {
            return null;
          }
        }
        return null;
      }

      function NormalizeAnimationTarget(target, perspectivePlayerID) {
        if (!target) return "";
        var mzid = "";
        if (typeof target === "string") mzid = target;
        else if (typeof target === "object") mzid = target.value || target.mzID || "";
        mzid = String(mzid || "").trim();
        if (mzid === "") return "";

        // Absolute "p{n}<Zone>-<idx>" -> the viewer's own my*/their* vocabulary.
        // ⚠ This used to test only p1/p2 and decide "my" from perspective===1 / ===2, which broke two
        // ways in Twin Suns (both measured in game 3497):
        //   • A viewer at seat 3 or 4 never matched the "my" branch at all, so damage to their OWN
        //     base ("p3Base-0" seen by seat 3) normalized to nothing and never animated — while the
        //     other seats, which fall through to their preview tiles, animated fine.
        //   • Every non-viewer seat became "their", so as seat 3 BOTH p1 and p2 mapped to theirBase-0.
        //     Harmless in home view (that slot is 0x0, so the tile fallback wins) but in MATCHUP view
        //     it would animate the wrong opponent's base.
        // So: your own seat is "my"; the opponent actually IN VIEW is "their"; any other seat is left
        // ABSOLUTE on purpose, because it has no board slot here and only its preview tile can show it.
        var seatMatch = /^p(\d+)/.exec(mzid);
        if (seatMatch) {
          var seat = parseInt(seatMatch[1], 10);
          var rest = mzid.substring(seatMatch[0].length);
          var view = window.swuView;
          var inViewOpp = (view && view.oppSeat != null) ? parseInt(view.oppSeat, 10) : null;
          if (seat === parseInt(perspectivePlayerID, 10)) mzid = "my" + rest;
          else if (inViewOpp === null || inViewOpp === seat) mzid = "their" + rest;   // 2-player, or the seat on screen
        }

        return mzid;
      }

      function NormalizeAnimationUniqueID(animation) {
        if (!animation) return "";
        var uniqueID = animation.uniqueID;
        if ((uniqueID == null || uniqueID === "") && animation.target && typeof animation.target === "object") {
          uniqueID = animation.target.uniqueID;
        }
        if (uniqueID == null || uniqueID === "") return "";
        return String(uniqueID).trim();
      }

      function ResolveAnimationTargetElement(animation, perspectivePlayerID) {
        if (!animation) return null;
        var target = animation.target || animation.mzID || "";
        if (target === "P1BASE" || target === "P2BASE") {
          return document.getElementById(target);
        }
        var uniqueID = NormalizeAnimationUniqueID(animation);
        if (uniqueID) {
          var byUniqueID = document.querySelector("[data-uniqueid='" + uniqueID + "']");
          if (byUniqueID) return byUniqueID;
        }
        var mzid = NormalizeAnimationTarget(target, perspectivePlayerID);
        if (!mzid) return null;

        // TWIN SUNS — pick a RENDERED element, not merely a present one.
        // Two things conspire here, and only the pair explains the bug:
        //  1. A seat that is neither the viewer nor the in-view opponent has NO my*/their* slot, so
        //     NormalizeAnimationTarget leaves its target absolute ("p3Base-0") and the id/mzid lookups
        //     below miss entirely.
        //  2. In HOME view the opponent half of the board is REPLACED by preview tiles, so the
        //     their* slot still exists but is collapsed to 0x0 (measured in game 3497 as P2:
        //     theirBase-0 = 0x0, myBase-0 = 159x109). Preferring it unconditionally plays the
        //     animation on an invisible element — which is why the first cut of this fix animated
        //     P3/P4 (no slot, so they fell through to their tiles) but NOT P1 (slot present, hidden).
        // Every opponent is on screen as a tile whose cards carry data-mz="p{n}Zone-idx"
        // (swuRenderMiniBoard). So: use the big-board slot when it is actually rendered — matchup
        // view, and your own side always — otherwise use the tile.
        // ⚠ Size, not offsetParent: the home strips are position:fixed, for which offsetParent is
        // null even when they are perfectly visible.
        var rendered = function (el) {
          if (!el) return false;
          var r = el.getBoundingClientRect();
          return r.width > 0 && r.height > 0;
        };
        var byID   = document.getElementById(mzid);
        if (rendered(byID)) return byID;
        var byMzid = document.querySelector("[data-mzid='" + mzid + "']");
        if (rendered(byMzid)) return byMzid;
        // The tile is keyed by the ABSOLUTE target ("p1Base-0"), not the my/their rewrite.
        var byTile = document.querySelector("[data-mz='" + target + "']")
                  || document.querySelector("[data-mz='" + mzid + "']");
        if (rendered(byTile)) return byTile;
        // Nothing on screen: hand back whatever exists so behaviour is no worse than before.
        return byID || byMzid || byTile || null;
      }

      function GetFrameAnimationTargetKey(animation, perspectivePlayerID) {
        if (!animation) return "";
        var target = animation.target || animation.mzID || "";
        if (target === "P1BASE" || target === "P2BASE") return String(target);
        var uniqueID = NormalizeAnimationUniqueID(animation);
        if (uniqueID) return "UID:" + uniqueID;
        return NormalizeAnimationTarget(target, perspectivePlayerID);
      }

      function ApplySingleFrameAnimation(animation, perspectivePlayerID) {
        var semanticType = String(animation && animation.type || "").toUpperCase();
        if (semanticType === "ZONE_MOVE") return 0;
        if (semanticType === "CARD_LUNGE" && window.TCGCardMotion) {
          return window.TCGCardMotion.playLunge(animation, perspectivePlayerID);
        }
        var element = ResolveAnimationTargetElement(animation, perspectivePlayerID);
        if (!element) return 0;

        var durationMs = parseInt(animation.durationMs || 0, 10);
        if (Number.isNaN(durationMs) || durationMs < 0) durationMs = 0;
        var delayMs = parseInt(animation.delayMs || 0, 10);
        if (Number.isNaN(delayMs) || delayMs < 0) delayMs = 0;
        var easing = animation.easing || "ease";
        var totalMs = durationMs + delayMs;

        var type = String(animation.type || "").toUpperCase();
        if (type === "DAMAGE") {
          var amount = animation.amount != null ? animation.amount : "";
          var damageDelayStyle = delayMs > 0 ? " style='animation-delay:" + delayMs + "ms;opacity:0;'" : "";
          var damageLabelDelayStyle = delayMs > 0 ? " style='animation-delay:" + delayMs + "ms;opacity:0;'" : "";
          element.innerHTML += "<div class='dmg-animation dmg-animation-a'" + damageDelayStyle + "><div class='dmg-animation-a-inner'></div></div>";
          element.innerHTML += "<div class='dmg-animation-a-label'><div class='dmg-animation-a-label-inner'" + damageLabelDelayStyle + ">-" + amount + "</div></div>";
          if (totalMs < 500) totalMs = 500;
        } else if (type === "PREVENTED_DAMAGE") {
          var preventedDelayStyle = delayMs > 0 ? " style='animation-delay:" + delayMs + "ms;opacity:0;'" : "";
          var preventedLabelDelayStyle = delayMs > 0 ? " style='animation-delay:" + delayMs + "ms;opacity:0;'" : "";
          element.innerHTML += "<div class='prevented-dmg-animation prevented-dmg-animation-a'" + preventedDelayStyle + "><div class='prevented-dmg-animation-a-inner'></div></div>";
          element.innerHTML += "<div class='prevented-dmg-animation-a-label'><div class='prevented-dmg-animation-a-label-inner'" + preventedLabelDelayStyle + ">-0</div></div>";
          if (totalMs < 500) totalMs = 500;
        } else if (type === "BLOCKED_RECOVERY") {
          var blockedRecoveryDelayStyle = delayMs > 0 ? " style='animation-delay:" + delayMs + "ms;opacity:0;'" : "";
          var blockedRecoveryLabelDelayStyle = delayMs > 0 ? " style='animation-delay:" + delayMs + "ms;opacity:0;'" : "";
          element.innerHTML += "<div class='blocked-recovery-animation blocked-recovery-animation-a'" + blockedRecoveryDelayStyle + "><div class='blocked-recovery-animation-a-inner'></div></div>";
          element.innerHTML += "<div class='blocked-recovery-animation-a-label'><div class='blocked-recovery-animation-a-label-inner'" + blockedRecoveryLabelDelayStyle + ">+0</div><div class='blocked-recovery-animation-a-caption'" + blockedRecoveryLabelDelayStyle + ">Recover blocked</div></div>";
          if (totalMs < 500) totalMs = 500;
        } else if (type === "RESTORE") {
          var restoreAmount = animation.amount != null ? animation.amount : "";
          var restoreDelayStyle = delayMs > 0 ? " style='animation-delay:" + delayMs + "ms;opacity:0;'" : "";
          var restoreLabelDelayStyle = delayMs > 0 ? " style='animation-delay:" + delayMs + "ms;opacity:0;'" : "";
          element.innerHTML += "<div class='restore-animation restore-animation-a'" + restoreDelayStyle + "><div class='restore-animation-a-inner'></div></div>";
          element.innerHTML += "<div class='restore-animation-a-label'><div class='restore-animation-a-label-inner'" + restoreLabelDelayStyle + ">+" + restoreAmount + "</div></div>";
          if (totalMs < 500) totalMs = 500;
        } else if (type === "SHIELD_BREAK") {
          // Play the shatter at the broken shield's own top-right orb (slot 0 = rightmost,
          // each +20px to the left), matching the shield token layout (28px box centered
          // on the 20px orb). See UILibraries shield-orb render.
          var shieldSlot = parseInt(animation.slot || 0, 10);
          if (Number.isNaN(shieldSlot) || shieldSlot < 0) shieldSlot = 0;
          // Hide the underlying shield orb at this slot so only the shatter shows during the
          // animation. Orbs render in slot order (shi 0 = rightmost), so the Nth orb is slot N.
          // Setting the inline style before innerHTML += below preserves it through the re-parse.
          // The board re-render after the block removes the consumed shield for real.
          var shieldOrbs = element.querySelectorAll("img[title='Shield']");
          if (shieldOrbs[shieldSlot]) shieldOrbs[shieldSlot].style.display = "none";
          var shieldStyle = "top:1px; right:" + (shieldSlot * 20 + 1) + "px; width:28px; height:28px;";
          if (delayMs > 0) shieldStyle += " animation-delay:" + delayMs + "ms; opacity:0;";
          element.innerHTML += "<div class='shield-break-animation' style='" + shieldStyle + "'></div>";
          if (totalMs < 600) totalMs = 600;
        } else if (type === "EXHAUST") {
          // Tilt the card to its exhausted angle NOW, at the front of the animation window.
          //
          // Exhausting is a COST — it is paid when the action is declared, so it has to be visible
          // BEFORE the effect it paid for. The board re-render that would otherwise show it is held
          // back by ProcessRenderQueue until every blocking animation finishes, so on an attack that
          // declares and resolves in one update (a single-target attack — e.g. hitting the base when
          // the defender controls no units) the whole damage animation played with the attacker still
          // sitting upright, and it only snapped over afterwards.
          //
          // The angle is read from the app's own RotationRules (the generated schema visual) so this
          // matches whatever "exhausted" looks like in each sim, rather than hardcoding one. The
          // transform is inline on the pre-render element and is replaced wholesale by the board
          // re-render that follows — this only covers the gap until then.
          var exhaustDegrees = 0;
          try {
            var exhaustMzID = element.dataset ? (element.dataset.mzid || "") : "";
            var exhaustZone = String(exhaustMzID).replace(/-\d+$/, "").replace(/^(my|their|p\d)/, "");
            if (typeof RotationRules !== "undefined" && RotationRules[exhaustZone]) {
              RotationRules[exhaustZone].forEach(function(rule) {
                if (rule && rule.degrees) exhaustDegrees = rule.degrees;
              });
            }
          } catch (e) {}
          // Some apps (SWU) shade an exhausted card as well as tilting it — the server opts in with
          // `dim`. Reproduce the geometry UILibraries uses for the real .exhausted-status-overlay-layer
          // (its wrapper is inset 2px at z-index 1, the layer itself 50% black with a 10px radius) so
          // the catch-up and the re-rendered card look the same and nothing pops between them. Sitting
          // at z-index 1 also keeps it under the badges the real overlay draws on top of the shade.
          //
          // The shade is created at full opacity and faded in with WAAPI rather than a CSS transition:
          // a later DAMAGE animation on the same card does `innerHTML +=`, which re-parses this node,
          // and a re-parse mid-fade must land on the FINAL state, not restart. It also means an attack
          // lunge — which clones the card after this frame runs — clones it already shaded.
          var applyExhaustDim = function() {
            if (element.querySelector(".tcg-exhaust-dim-layer")) return;
            var shade = document.createElement("div");
            shade.className = "tcg-exhaust-dim-layer";
            shade.style.cssText = "position:absolute;top:2px;left:2px;width:calc(100% - 4px);"
              + "height:calc(100% - 4px);border-radius:10px;background:rgba(0, 0, 0, 0.5);"
              + "pointer-events:none;z-index:1;opacity:1;";
            element.appendChild(shade);
            try {
              if (typeof shade.animate === "function") {
                shade.animate([{ opacity: 0 }, { opacity: 1 }],
                  { duration: durationMs > 0 ? durationMs : 120, easing: "ease-out", fill: "none" });
              }
            } catch (e) {}
          };
          if (exhaustDegrees || animation.dim) {
            var applyExhaustPose = function() {
              if (exhaustDegrees) {
                element.style.transformOrigin = "center center";
                element.style.transition = "transform " + (durationMs > 0 ? durationMs : 120) + "ms ease-out";
                element.style.transform = "rotate(" + exhaustDegrees + "deg)";
              }
              if (animation.dim) applyExhaustDim();
            };
            if (delayMs > 0) window.setTimeout(applyExhaustPose, delayMs);
            else applyExhaustPose();
          }
        } else {
          var animationName = animation.name || (animation.params && animation.params.animationName) || "";
          var cssClass = animation.className || (animation.params && animation.params.className) || "";
          if (cssClass) {
            if (delayMs > 0) {
              window.setTimeout(function() { element.classList.add(cssClass); }, delayMs);
            } else {
              element.classList.add(cssClass);
            }
            if (totalMs > 0) {
              window.setTimeout(function() { element.classList.remove(cssClass); }, totalMs);
            }
          }
          if (animationName) {
            if (durationMs <= 0) durationMs = 300;
            totalMs = durationMs + delayMs;
            element.style.animation = animationName + " " + durationMs + "ms " + easing + " " + delayMs + "ms 1";
            window.setTimeout(function() { element.style.animation = ""; }, totalMs);
          }
        }

        return totalMs;
      }

      function PlayFrameAnimations(animations, perspectivePlayerID) {
        if (!Array.isArray(animations) || animations.length === 0) return 0;

        var popup = document.getElementById("CHOOSEMULTIZONE");
        if (!popup) popup = document.getElementById("MAYCHOOSEMULTIZONE");
        if (popup) popup.style.display = "none";

        var perTargetQueuedDelayMs = {};
        var sameTargetStaggerMs = 180;
        var blockingDelayMs = 0;
        for (var i = 0; i < animations.length; ++i) {
          var animation = animations[i];
          if (animation && typeof animation === "object") {
            animation = Object.assign({}, animation);
            // Shield breaks fire simultaneously: exempt from the same-target stagger so multiple
            // shields stripped (e.g. by Saboteur) all play at once and the break isn't pushed
            // behind the prevented-damage "-0" on the same unit.
            var animationType = String(animation.type || "").toUpperCase();
            var isShieldBreak = animationType === "SHIELD_BREAK";
            // A lunge is the motion that damage on either participant accompanies; it should not
            // consume that participant's same-target effect stagger. Zone moves run post-render.
            // An exhaust tilt is the same shape — it is the cost being paid, not an effect landing on
            // the card, so damage to that same card (a counter-attack) must not be pushed behind it.
            var skipsTargetStagger = isShieldBreak || animationType === "CARD_LUNGE"
              || animationType === "ZONE_MOVE" || animationType === "EXHAUST";
            var targetKey = skipsTargetStagger ? "" : GetFrameAnimationTargetKey(animation, perspectivePlayerID);
            if (targetKey) {
              var existingDelayMs = parseInt(animation.delayMs || 0, 10);
              if (Number.isNaN(existingDelayMs) || existingDelayMs < 0) existingDelayMs = 0;
              var staggerDelayMs = perTargetQueuedDelayMs[targetKey] || 0;
              animation.delayMs = existingDelayMs + staggerDelayMs;
              perTargetQueuedDelayMs[targetKey] = staggerDelayMs + sameTargetStaggerMs;
            }
          }
          var thisDuration = ApplySingleFrameAnimation(animation, perspectivePlayerID);
          var isBlocking = animation && animation.blocking !== false;
          if (isBlocking && thisDuration > blockingDelayMs) blockingDelayMs = thisDuration;
        }

        return blockingDelayMs;
      }

      function ProcessRenderQueue() {
        if (_renderInProgress) return;
        while (_renderQueue.length > 0 && _renderQueue[0].update <= _lastRenderedUpdate) {
          _renderQueue.shift();
        }
        if (_renderQueue.length === 0) return;

        var queuedUpdate = _renderQueue.shift();
        _renderInProgress = true;
        var frameEvents = ParseFrameAnimations(queuedUpdate.responseArr);
        var soundEventCount = frameEvents.filter(function(event) {
          return String(event && event.type || '').toUpperCase() === 'SOUND';
        }).length;
        if (window.TCGSound) {
          window.TCGSound.playFrameEvents(frameEvents, {
            rootName: <?php echo json_encode($folderPath); ?>,
            gameName: <?php echo json_encode(strval($gameName)); ?>,
            update: queuedUpdate.update,
            viewerSeat: <?php echo json_encode(strval($playerID)); ?>,
            perspectiveSeat: <?php echo intval($viewerPerspective); ?>
          });
        }
        var frameAnimations = frameEvents.filter(function(event) {
          return String(event && event.type || '').toUpperCase() !== 'SOUND';
        });
        if (!window.TCGCardMotion || !window.TCGCardMotion.isEnabled(<?php echo json_encode($folderPath); ?>)) {
          frameAnimations = [];
        }
        if (window.TCGRenderTrace && window.TCGRenderTrace.enabled) {
          window.TCGRenderTrace.mark('queue:dequeue', {
            update: queuedUpdate.update,
            remaining: _renderQueue.length,
            frameAnimations: frameAnimations.length,
            soundEvents: soundEventCount
          });
        }
        var timeoutAmount = PlayFrameAnimations(frameAnimations, <?php echo($viewerPerspective); ?>);
        if (window.TCGRenderTrace && window.TCGRenderTrace.enabled) {
          window.TCGRenderTrace.mark('frame-animations:scheduled', {
            update: queuedUpdate.update,
            blockingMs: timeoutAmount,
            state: window.TCGRenderTrace.snapshot()
          });
        }

        var finishRender = function() {
          var preparedZoneMoves = window.TCGCardMotion
            ? window.TCGCardMotion.prepareZoneMoves(frameAnimations, <?php echo($viewerPerspective); ?>)
            : [];
          var postRenderBlockingMs = 0;
          var releaseRenderQueue = function() {
            _renderInProgress = false;
            ProcessRenderQueue();
          };
          try {
            if (window.TCGRenderTrace && window.TCGRenderTrace.enabled) {
              window.TCGRenderTrace.mark('render:dispatch', { update: queuedUpdate.update });
            }
            RenderUpdate(queuedUpdate.responseArr, queuedUpdate.update);
            _lastRenderedUpdate = queuedUpdate.update;
            window.__lastRenderedGameUpdate = _lastRenderedUpdate;
            if (window.TCGCardMotion) {
              postRenderBlockingMs = window.TCGCardMotion.playPreparedZoneMoves(
                preparedZoneMoves,
                <?php echo($viewerPerspective); ?>
              );
            }
          } catch (e) {
            if (window.TCGCardMotion) window.TCGCardMotion.discardPrepared(preparedZoneMoves);
            releaseRenderQueue();
            throw e;
          }
          if (postRenderBlockingMs > 0) window.setTimeout(releaseRenderQueue, postRenderBlockingMs);
          else releaseRenderQueue();
        };

        if (timeoutAmount > 0) window.setTimeout(finishRender, timeoutAmount);
        else finishRender();
      }

      function QueueRenderUpdate(update, responseArr) {
        if (update <= _lastRenderedUpdate) return;
        _renderQueue.push({ update: update, responseArr: responseArr });
        ProcessRenderQueue();
      }

      function CheckReloadNeeded(lastUpdate) {
        if (_reloadRequestInFlight) return;
        _reloadRequestInFlight = true;
        var xmlhttp = new XMLHttpRequest();
        var _pollHandled = false;
        function _pollRetry() {
          // Transient server error (500/502) / network blip / timeout: reset the in-flight guard and
          // retry with a small backoff. Without this, a single failed request leaves
          // _reloadRequestInFlight stuck true and the update loop never reschedules — the game freezes
          // mid-play until the user reloads. Idempotent so a status!=200 + onerror pair fires once.
          if (_pollHandled) return; _pollHandled = true;
          _reloadRequestInFlight = false;
          window.setTimeout(function() { QueueReload(_lastUpdate); }, 3000);
        }
        xmlhttp.onerror = _pollRetry;
        xmlhttp.ontimeout = _pollRetry;
        xmlhttp.onreadystatechange = function() {
          if (this.readyState == 4 && this.status != 200) { _pollRetry(); return; }
          if (this.readyState == 4 && this.status == 200) {
            _pollHandled = true;
            _reloadRequestInFlight = false;
            var responseText = (this.responseText || "").trim();
            if (responseText == "NaN") {} //Do nothing, game is invalid
            else if(responseText == "" || responseText == "KEEPALIVE") {
              QueueReload(_lastUpdate);
            } else if (responseText.split("SIDEBOARD")[0] == "1236") {
              // Bo3: this game ended and sideboarding is pending. Show the end-game menu (the hub);
              // the menu's "Go to Next Game" navigates to the sideboard screen. Keep polling so the
              // menu stays in sync if the opponent forfeits/leaves. (After a full rematch a NEW match
              // is sideboarding — SWUEnterSideboardOrMenu detects that and navigates straight there,
              // since the completed-match overlay would otherwise block the menu rebuild.)
              if (typeof window.SWUEnterSideboardOrMenu === 'function') window.SWUEnterSideboardOrMenu();
              else if (typeof window.SWUShowEndGameMenu === 'function') window.SWUShowEndGameMenu();
              QueueReload(_lastUpdate);
              return;
            } else if (responseText.split("MATCHADVANCE")[0] == "1235") {
              // Bo3: this game advanced to the next child game — redirect (authKey carries over).
              var nextGame = responseText.split("MATCHADVANCE")[1] || "";
              if (nextGame) {
                var u = new URL(window.location.href);
                u.searchParams.set('gameName', nextGame);
                window.location.replace(u.toString());
                return;
              }
            } else if (responseText.split("ROOM")[0] == "1237") {
              // SWUSim High Ground: the host ended this hill match with no result — back to the room, players and watchers alike.
              // The reply names no room (it precedes auth); the room page remembered which room this board came from.
              var roomId = ''; try { roomId = localStorage.getItem('tcg:hg:lastRoom') || ''; } catch (e) {}
              window.location.replace(roomId ? 'SharedUI/WaitingRoom.php?lobby=' + encodeURIComponent(roomId) : 'SharedUI/MainMenu.php');
              return;
            } else if (responseText.split("REMATCH")[0] == "1234") {
              location.replace('GameLobby.php?gameName=<?php echo ($gameName); ?>&playerID=<?php echo ($playerID); ?>&authKey=<?php echo ($authKey); ?>');
            } else {
              var responseArr = responseText.split("<~>");
              var chatPayload = ParseChatPayload(responseArr);
              var chatChanged = ApplyChatPayload(chatPayload);
              if (responseArr[0] === "CHATONLY") {
                QueueReload(_lastUpdate);
                return;
              }
              var update = parseInt(responseArr[0], 10);
              if (Number.isNaN(update)) {
                _lastUpdate = "NaN";
                return;
              }
              if(update <= _lastUpdate) {
                QueueReload(_lastUpdate);
                return;
              }
              //An update was received, begin processing it

              _lastUpdate = update;
              QueueReload(update);
              QueueRenderUpdate(update, responseArr);
            }
          }
        };
        var dimensions = "&windowWidth=" + window.innerWidth + "&windowHeight=" + window.innerHeight;
        var lcpEl = document.getElementById("lastCurrentPlayer");
        var lastCurrentPlayer = "&lastCurrentPlayer=" + (!lcpEl ? "0" : lcpEl.innerHTML);
        var lastChatVersion = "&lastChatVersion=" + encodeURIComponent(_lastChatVersion);
        var lastChatID = "&lastChatID=" + encodeURIComponent(_lastChatID);
        // Inactivity clock: wakes the long poll when a kick vote opens or changes (SWUSim; harmless
        // elsewhere — other sims' GetNextTurn.php never reads the param).
        var lastPresenceVersion = (typeof ChatPresenceVersionParam === "function") ? ChatPresenceVersionParam() : "";
        if (lastUpdate == "NaN") window.location.replace("https://www.petranaki.net/Arena/MainMenu.php");
        else xmlhttp.open("GET", "./<?php echo($folderPath);?>/GetNextTurn.php?gameName=<?php echo ($gameName); ?>&playerID=<?php echo urlencode($playerID); ?>&viewerPerspective=<?php echo($viewerPerspective); ?>&opponentID=<?php echo intval($opponentID); ?>&lastUpdate=" + lastUpdate + "&authKey=<?php echo urlencode($authKey); ?>" + lastChatVersion + lastChatID + lastPresenceVersion + dimensions, true);
        xmlhttp.send();
      }

      function RenderUpdate(responseArr, renderedUpdate) {
        if (typeof window.RefreshMostRecentSimGameTimestamp === 'function') {
          window.RefreshMostRecentSimGameTimestamp();
        }
        if (window.TCGRenderTrace && window.TCGRenderTrace.enabled) {
          window.TCGRenderTrace.mark('render:start', {
            update: renderedUpdate,
            state: window.TCGRenderTrace.snapshot()
          });
        }
        var botControllerPayload = ParseBotControllerPayload(responseArr);
        if (botControllerPayload && typeof SetBotControllerState === "function") {
          SetBotControllerState(botControllerPayload);
        }
        if (window.GameLogClient && typeof window.GameLogClient.ingestResponse === 'function') {
          window.GameLogClient.ingestResponse(responseArr);
        }
        if (typeof FreezeCardDetailUntilMouseMove === 'function') FreezeCardDetailUntilMouseMove();
        // Twin Suns cross-view targeting: a repaint from the cached responseArr (a pair-switcher swipe)
        // sets this one-shot flag so an in-progress targeting decision survives the repaint and its cards
        // re-render wired to the selection handler. Default (unset) preserves today's behavior exactly.
        if (typeof ClearSelectionMode === 'function' && !(typeof window !== 'undefined' && window.__swuTwPreserveSelection)) {
          // A repaint fires on every server update — i.e. whenever the OPPONENT acts — and this clear
          // resets window.SelectionMode, including any picks the player has marked but not confirmed.
          // Stash an in-progress inline multi-select first so CheckAndShowDecisionQueue can re-adopt it
          // when the same decision is still pending (it re-validates every carried mzID against the
          // fresh render, so nothing stale survives). Without this, the pregame "choose 2 cards to
          // resource" step reset the moment the opponent confirmed theirs.
          if (typeof window.CaptureInlineSelectionForRepaint === 'function') window.CaptureInlineSelectionForRepaint();
          // Same defect, second UI: ClearSelectionMode() also calls HideMZSplitAssignUI(), which nulls
          // the split state, so a half-distributed "deal N damage divided as you choose" reset to all
          // zeroes (and Confirm went dead) whenever the opponent acted.
          if (typeof window.CaptureSplitAssignForRepaint === 'function') window.CaptureSplitAssignForRepaint();
          ClearSelectionMode();
        }
        if (typeof window !== 'undefined') window.__swuTwPreserveSelection = false;
        if (typeof window !== 'undefined') {
          window.__nextCardStatusByMzid = {};
          window.__nextReliquaryDrawByMzid = {};
          window.__nextVerdurePreserveByMzid = {};
        }
        var newHTML = "";
        var playerID = <?php echo($viewerPerspective); ?>;
        var viewerIdentity = <?php echo json_encode($playerID); ?>;
        var viewerCanAct = <?php echo($isSpectatorViewer ? 'false' : 'true'); ?>;
        <?php include "./" . $folderPath . "/NextTurnRender.php"; ?>
        if (window.TCGRenderTrace && window.TCGRenderTrace.enabled) {
          window.TCGRenderTrace.mark('render:dom-built', {
            update: renderedUpdate,
            state: window.TCGRenderTrace.snapshot()
          });
        }
        if (typeof window !== 'undefined') {
          window.__prevCardStatusByMzid = window.__nextCardStatusByMzid || {};
          window.__prevReliquaryDrawByMzid = window.__nextReliquaryDrawByMzid || {};
          window.__prevVerdurePreserveByMzid = window.__nextVerdurePreserveByMzid || {};
          window.__cardStatusHistoryReady = true;
        }
        if (typeof window !== 'undefined' && typeof window.ApplyExhaustedEnterAnimations === 'function') {
          window.ApplyExhaustedEnterAnimations();
        }
        if (typeof window !== 'undefined' && typeof window.ApplyWakeEnterAnimations === 'function') {
          window.ApplyWakeEnterAnimations();
        }
        if (typeof window !== 'undefined' && typeof window.ApplyReliquaryDrawAnimations === 'function') {
          window.ApplyReliquaryDrawAnimations();
        }
        if (typeof window !== 'undefined' && typeof window.ApplyVerdurePreserveAnimations === 'function') {
          window.ApplyVerdurePreserveAnimations();
        }
        UpdateTurnPlayerMiasma();
        if (renderedUpdate >= _lastUpdate && typeof MaybeRunBotControllerStep === 'function') {
          MaybeRunBotControllerStep();
        }
        // Game-over detection: check for GAMEOVER_WINNER set by server-side TriggerGameOver()
        if (!window._gameOverShown && window.DecisionQueueVariablesData) {
          try {
            var _goVars = JSON.parse(window.DecisionQueueVariablesData);
            if (_goVars && _goVars.GAMEOVER_WINNER) {
              var _goWinner = parseInt(_goVars.GAMEOVER_WINNER, 10);
              // -1 = a drawn game (SWUSim, CR 6.3): over, with no winning seat.
              if ((_goWinner > 0 || _goWinner === -1) && typeof ShowGameOver === 'function') {
                window._gameOverShown = true;
                // Not inside a sealed replay: re-saving it is refused (Core/MatchReplay.php MatchReplayCanDownload).
                if (window.MatchReplayConfig && window.MatchReplayConfig.enabled
                    && !(window.MatchReplayConfig.playbackState && window.MatchReplayConfig.playbackState.sealed)) {
                  window.MatchReplayConfig.canDownload = true;
                  if (window.MatchReplayClient && typeof window.MatchReplayClient.renderPanelList === 'function') {
                    window.MatchReplayClient.renderPanelList();
                  }
                }
                var _goStatsHtml = '';
                if (typeof BuildMacroGameStatsHtml === 'function') {
                  _goStatsHtml = BuildMacroGameStatsHtml(playerID);
                }
                // Match-enabled sims: show the match-aware end-game menu (contextual buttons + the
                // same card-activity stats matrix, in one overlay). Other sims keep the plain overlay.
                if (typeof window.SWUShowEndGameMenu === 'function') {
                  window.SWUShowEndGameMenu();
                } else if (typeof window.GAShowEndGameMenu === 'function') {
                  window.GAShowEndGameMenu(_goStatsHtml);
                } else if (typeof window.AzukiShowEndGameMenu === 'function') {
                  window.AzukiShowEndGameMenu(_goStatsHtml, _goWinner);
                } else {
                  ShowGameOver(_goWinner === -1 ? 'draw' : (viewerCanAct && playerID === _goWinner), undefined, _goStatsHtml);
                }
                if (window.GameLogClient && typeof window.GameLogClient.addGameOverButton === 'function') {
                  window.GameLogClient.addGameOverButton(document.getElementById('game-over-overlay'));
                }
              }
            }
          } catch (e) {}
        } else if (window._gameOverShown && window.DecisionQueueVariablesData) {
          // The game was UN-ENDED: Undo (or a bookmark load) rewound a finished game, so the gamestate no longer carries
          // GAMEOVER_WINNER. The flag above is one-shot, so without this re-arm the NEXT ending never raised the overlay
          // and the winner sat on "Waiting for the other player" (bug report P-73: win → Undo → win again).
          // Only a payload that parses AND lacks the winner counts, so a half-delivered poll cannot dismiss a real result.
          try {
            var _ugVars = JSON.parse(window.DecisionQueueVariablesData);
            if (_ugVars && typeof _ugVars === 'object' && !_ugVars.GAMEOVER_WINNER) {
              var _ugOv = document.getElementById('game-over-overlay');
              if (_ugOv && _ugOv.parentNode) _ugOv.parentNode.removeChild(_ugOv);
              var _ugBanner = document.getElementById('swuGameOverBanner');
              if (_ugBanner && _ugBanner.parentNode) _ugBanner.parentNode.removeChild(_ugBanner);
              if (window._swuEndGamePollTimer) { clearInterval(window._swuEndGamePollTimer); window._swuEndGamePollTimer = null; }
              window._gameOverShown = false;
            }
          } catch (e) {}
        }
        if (typeof UpdateVersionDropdown === 'function' && typeof window.myVersionsData !== 'undefined') {
          UpdateVersionDropdown(window.myVersionsData);
        }
        if (window.TCGRenderTrace && window.TCGRenderTrace.enabled) {
          window.TCGRenderTrace.mark('render:end', {
            update: renderedUpdate,
            state: window.TCGRenderTrace.snapshot()
          });
          window.TCGRenderTrace.sampleFrames(renderedUpdate);
        }
      }

    </script>

    <?php
    // Display hidden elements and Chat UI
    ?>
    <?php if ($showRegressionControls): ?>
    <div id="regressionControls" style="position:fixed; top:16px; right:16px; z-index:12000; background:rgba(7, 18, 30, 0.92); color:#f0e6c8; border:1px solid #c9a84c; border-radius:10px; padding:12px; min-width:220px; box-shadow:0 8px 24px rgba(0,0,0,0.35);">
      <div style="display:flex; align-items:center; justify-content:space-between; gap:10px; margin-bottom:8px;">
        <div style="font-weight:700;">Regression Tools</div>
        <button
          type="button"
          id="regressionToggle"
          onclick="toggleRegressionControls()"
          aria-expanded="true"
          title="Collapse regression tools"
          style="padding:2px 8px; font-size:14px; line-height:1; cursor:pointer;"
        >-</button>
      </div>
      <div id="regressionControlsBody">
      <div style="font-size:12px; margin-bottom:10px;">Status: <span id="regressionStatus"><?= $regressionRecordingActive ? 'Recording' : 'Idle'; ?></span></div>
      <?php if (!empty($regressionFixtureOptions)): ?>
      <div style="display:flex; flex-direction:column; gap:6px; margin-bottom:10px;">
        <label for="regressionFixtureSelect" style="font-size:12px;">Fixture</label>
        <select id="regressionFixtureSelect" style="padding:6px 8px; max-width:260px;" onchange="persistRegressionFixtureSelection()">
          <?php foreach ($regressionFixtureOptions as $fixtureOption): ?>
          <option value="<?= htmlspecialchars($fixtureOption['slug'], ENT_QUOTES, 'UTF-8'); ?>"<?= $selectedRegressionFixtureSlug === $fixtureOption['slug'] ? ' selected' : ''; ?>><?= htmlspecialchars($fixtureOption['name'], ENT_QUOTES, 'UTF-8'); ?></option>
          <?php endforeach; ?>
        </select>
        <button type="button" onclick="loadRegressionFixtureInitialState()" style="padding:6px 10px;">Load Initial State</button>
        <button type="button" onclick="replayRegressionFixture()" style="padding:6px 10px;">Replay Fixture Actions</button>
        <button type="button" id="replayRegressionNextButton" onclick="replayRegressionFixtureNextAction()" style="padding:6px 10px;">Replay Next Action</button>
        <div id="regressionReplaySummary" style="font-size:12px; line-height:1.35; white-space:pre-line; opacity:0.92;"></div>
      </div>
      <?php endif; ?>
      <div style="display:flex; flex-direction:column; gap:6px;">
        <button type="button" onclick="startRegressionRecording()" style="padding:6px 10px;">Start Recording</button>
        <button type="button" onclick="stopRegressionRecording()" style="padding:6px 10px;">Stop Recording</button>
        <button type="button" onclick="addRegressionAssertion()" style="padding:6px 10px;">Add Assertion</button>
        <button type="button" onclick="saveRegressionFixture()" style="padding:6px 10px;">Save Test</button>
        <button type="button" onclick="rerecordRegressionFixture()" style="padding:6px 10px;">Re-record Selected</button>
        <div style="display:flex; flex-direction:column; gap:4px; align-items:stretch; margin-top:4px; position:relative;">
          <div style="display:flex; gap:4px; align-items:center;">
            <input type="text" id="regressionCardIdInput" placeholder="Card name or ID" style="flex:1; padding:5px 7px; font-size:12px; min-width:0;" autocomplete="off" spellcheck="false" />
            <button type="button" onclick="linkCardToFixture()" style="padding:5px 8px; white-space:nowrap;">Link Card</button>
          </div>
          <div id="regressionCardLookupStatus" style="display:none; font-size:11px; line-height:1.35; color:#c7d8ff;"></div>
          <div id="regressionCardSuggestions" style="display:none; max-height:150px; overflow-y:auto; border:1px solid rgba(201, 168, 76, 0.28); border-radius:8px; background:rgba(9, 18, 33, 0.98); padding:4px;"></div>
        </div>
      </div>
      </div>
    </div>
    <script>
      var regressionCardSuggestionIndex = -1;

      function applyRegressionControlsCollapsedState(collapsed) {
        var body = document.getElementById("regressionControlsBody");
        var toggle = document.getElementById("regressionToggle");
        var panel = document.getElementById("regressionControls");
        if (!body || !toggle || !panel) return;
        body.style.display = collapsed ? "none" : "block";
        toggle.textContent = collapsed ? "+" : "-";
        toggle.setAttribute("aria-expanded", collapsed ? "false" : "true");
        toggle.setAttribute("title", collapsed ? "Expand regression tools" : "Collapse regression tools");
        panel.style.minWidth = collapsed ? "unset" : "220px";
      }

      function toggleRegressionControls() {
        var collapsed = localStorage.getItem("regressionControlsCollapsed") === "true";
        collapsed = !collapsed;
        localStorage.setItem("regressionControlsCollapsed", collapsed ? "true" : "false");
        applyRegressionControlsCollapsedState(collapsed);
      }

      (function initializeRegressionControlsState() {
        var collapsed = localStorage.getItem("regressionControlsCollapsed") === "true";
        applyRegressionControlsCollapsedState(collapsed);
      })();

      var regressionReplayState = <?= json_encode($regressionReplayState, JSON_UNESCAPED_SLASHES); ?>;

      function regressionSelectionStorageKey() {
        var folderPathInput = document.getElementById("folderPath");
        var gameNameInput = document.getElementById("gameName");
        return "regressionFixtureSelection:" +
          (folderPathInput ? folderPathInput.value : "") + ":" +
          (gameNameInput ? gameNameInput.value : "");
      }

      function persistRegressionFixtureSelection() {
        var select = document.getElementById("regressionFixtureSelect");
        if (!select || !select.value) return;
        localStorage.setItem(regressionSelectionStorageKey(), select.value);
        refreshRegressionReplaySummary();
      }

      function restoreRegressionFixtureSelection() {
        var select = document.getElementById("regressionFixtureSelect");
        if (!select || !select.options.length) return;

        var preferred = regressionReplayState && regressionReplayState.slug ? regressionReplayState.slug : localStorage.getItem(regressionSelectionStorageKey());
        if (!preferred) return;

        for (var index = 0; index < select.options.length; ++index) {
          if (select.options[index].value === preferred) {
            select.value = preferred;
            break;
          }
        }
      }

      function refreshRegressionReplaySummary() {
        var summary = document.getElementById("regressionReplaySummary");
        var button = document.getElementById("replayRegressionNextButton");
        var select = document.getElementById("regressionFixtureSelect");
        if (!summary) return;

        if (!regressionReplayState || !regressionReplayState.slug) {
          summary.textContent = "Replay state: idle";
          if (button) button.disabled = false;
          return;
        }

        var selectedSlug = select ? select.value : "";
        var isCurrentSelection = selectedSlug === regressionReplayState.slug;
        var lines = [];
        lines.push("Replay fixture: " + regressionReplayState.slug);
        lines.push("Progress: " + regressionReplayState.nextActionIndex + " / " + regressionReplayState.actionCount + " actions");

        if (regressionReplayState.matchesExpectedFinal === true) {
          lines.push("Snapshot: matches expected final");
        } else if (regressionReplayState.matchesExpectedFinal === false) {
          lines.push("Snapshot: differs from expected final");
        }

        if (regressionReplayState.lastMessage) {
          lines.push(regressionReplayState.lastMessage);
        }

        if (!isCurrentSelection && selectedSlug) {
          lines.push("Selected fixture differs from loaded replay state.");
        }

        summary.textContent = lines.join("\n");
        if (button) {
          button.disabled = isCurrentSelection && regressionReplayState.nextActionIndex >= regressionReplayState.actionCount;
        }
      }

      (function initializeRegressionFixtureSelection() {
        restoreRegressionFixtureSelection();
        refreshRegressionReplaySummary();
      })();

      function submitRegressionRequest(mode, inputText) {
        return fetch(
          "ProcessInput.php?gameName=" + encodeURIComponent(document.getElementById("gameName").value) +
          "&playerID=" + encodeURIComponent(document.getElementById("playerID").value) +
          "&authKey=" + encodeURIComponent(document.getElementById("authKey").value) +
          "&folderPath=" + encodeURIComponent(document.getElementById("folderPath").value) +
          "&mode=" + encodeURIComponent(mode) +
          "&inputText=" + encodeURIComponent(inputText || ""),
          { method: "GET" }
        ).then(function(response) {
          return response.text().then(function(message) {
            return (message || "").trim();
          });
        });
      }

      function startRegressionRecording() {
        submitRegressionRequest(11000, "").then(function() {
          location.reload();
        });
      }

      function stopRegressionRecording() {
        submitRegressionRequest(11001, "").then(function() {
          location.reload();
        });
      }

      function addRegressionAssertion() {
        var type = prompt("Assertion type:\nphase_is\nturn_player_is\nzone_count\ncard_exists\ncard_property_equals\ndecision_queue_empty\nflash_message_contains");
        if (!type) return;
        type = type.trim();
        var payload = { type: type };
        if (type === "phase_is" || type === "turn_player_is" || type === "flash_message_contains") {
          var value = prompt("Expected value:");
          if (value === null) return;
          payload.value = value;
        } else if (type === "zone_count") {
          payload.zone = prompt("Zone name (for example myField):", "myField");
          if (payload.zone === null) return;
          payload.value = prompt("Expected count:", "0");
          if (payload.value === null) return;
        } else if (type === "card_exists") {
          payload.zone = prompt("Zone name (for example myField):", "myField");
          if (payload.zone === null) return;
          payload.cardID = prompt("Card ID:");
          if (payload.cardID === null) return;
        } else if (type === "card_property_equals") {
          payload.mzId = prompt("MZ ID (for example myField-0):");
          if (payload.mzId === null) return;
          payload.property = prompt("Property name (for example Damage):");
          if (payload.property === null) return;
          payload.value = prompt("Expected value:");
          if (payload.value === null) return;
        } else if (type === "decision_queue_empty") {
          payload.player = prompt("Player to check (1, 2, or all):", "all");
          if (payload.player === null) return;
        } else {
          alert("Unsupported assertion type.");
          return;
        }

        submitRegressionRequest(11002, JSON.stringify(payload)).then(function(message) {
          if (message) alert(message);
          location.reload();
        });
      }

      function saveRegressionFixture() {
        var slug = prompt("Fixture slug:", "");
        if (!slug) return;
        var name = prompt("Fixture name:", slug);
        if (name === null) return;
        var notes = prompt("Notes (optional):", "");
        if (notes === null) return;

        submitRegressionRequest(11003, JSON.stringify({
          slug: slug,
          name: name,
          notes: notes
        })).then(function(message) {
          if (message) alert(message);
          location.reload();
        });
      }

      function rerecordRegressionFixture() {
        var select = document.getElementById("regressionFixtureSelect");
        if (!select || !select.value) {
          alert("Select an existing fixture first.");
          return;
        }

        var confirmed = confirm(
          "Re-record fixture '" + select.value + "'? This will overwrite its initial state, actions, assertions, and expected final snapshot while preserving its existing metadata."
        );
        if (!confirmed) return;

        persistRegressionFixtureSelection();
        submitRegressionRequest(11007, JSON.stringify({ slug: select.value })).then(function(message) {
          if (message) alert(message);
          location.reload();
        });
      }

      function submitRegressionFixtureLoad(replayActions) {
        var select = document.getElementById("regressionFixtureSelect");
        if (!select || !select.value) {
          alert("Select a fixture first.");
          return;
        }

        persistRegressionFixtureSelection();

        submitRegressionRequest(11004, JSON.stringify({ slug: select.value, replayActions: replayActions })).then(function(message) {
          location.reload();
        });
      }

      function loadRegressionFixtureInitialState() {
        submitRegressionFixtureLoad(false);
      }

      function replayRegressionFixture() {
        submitRegressionFixtureLoad(true);
      }

      function replayRegressionFixtureNextAction() {
        var select = document.getElementById("regressionFixtureSelect");
        if (!select || !select.value) {
          alert("Select a fixture first.");
          return;
        }

        persistRegressionFixtureSelection();

        submitRegressionRequest(11005, JSON.stringify({ slug: select.value })).then(function(message) {
          location.reload();
        });
      }

      function getRegressionCardLookupElements() {
        return {
          input: document.getElementById("regressionCardIdInput"),
          suggestions: document.getElementById("regressionCardSuggestions"),
          status: document.getElementById("regressionCardLookupStatus")
        };
      }

      function clearRegressionCardSuggestions() {
        var elements = getRegressionCardLookupElements();
        if (elements.suggestions) {
          elements.suggestions.innerHTML = "";
          elements.suggestions.style.display = "none";
        }
        regressionCardSuggestionIndex = -1;
      }

      function setRegressionCardLookupStatus(message, isError) {
        var elements = getRegressionCardLookupElements();
        if (!elements.status) return;
        if (!message) {
          elements.status.textContent = "";
          elements.status.style.display = "none";
          return;
        }
        elements.status.textContent = message;
        elements.status.style.display = "block";
        elements.status.style.color = isError ? "#ffb2b2" : "#c7d8ff";
      }

      function refreshRegressionCardSuggestionHighlight() {
        var elements = getRegressionCardLookupElements();
        if (!elements.suggestions) return;
        var children = Array.prototype.slice.call(elements.suggestions.children || []);
        children.forEach(function(child, index) {
          child.style.background = index === regressionCardSuggestionIndex ? "rgba(34, 62, 104, 0.98)" : "rgba(11, 24, 44, 0.84)";
          child.style.borderColor = index === regressionCardSuggestionIndex ? "rgba(219, 188, 99, 0.62)" : "rgba(150, 183, 235, 0.18)";
        });
      }

      function chooseRegressionCardSuggestion(name) {
        var elements = getRegressionCardLookupElements();
        if (!elements.input) return;
        elements.input.value = name;
        clearRegressionCardSuggestions();
        if (window.NameCardLookup && typeof window.NameCardLookup.getRepresentativeCardIdForName === "function") {
          var cardId = window.NameCardLookup.getRepresentativeCardIdForName(name);
          setRegressionCardLookupStatus(cardId ? ("Will link " + name + " (" + cardId + ").") : "");
        } else {
          setRegressionCardLookupStatus("");
        }
        elements.input.focus();
      }

      function updateRegressionCardSuggestions() {
        var elements = getRegressionCardLookupElements();
        if (!elements.input || !elements.suggestions) return [];
        if (!window.NameCardLookup || typeof window.NameCardLookup.findMatchingCardNames !== "function") {
          clearRegressionCardSuggestions();
          setRegressionCardLookupStatus("");
          return [];
        }

        var query = elements.input.value.trim();
        elements.suggestions.innerHTML = "";
        regressionCardSuggestionIndex = -1;

        if (!query) {
          clearRegressionCardSuggestions();
          setRegressionCardLookupStatus("");
          return [];
        }

        var matches = window.NameCardLookup.findMatchingCardNames(query, 8);
        if (matches.length === 0) {
          clearRegressionCardSuggestions();
          var directCardId = window.NameCardLookup.resolveCardIdFromInput(query);
          setRegressionCardLookupStatus(directCardId ? ("Will link card ID " + directCardId + ".") : "No local card-name matches yet.");
          return [];
        }

        matches.forEach(function(name, index) {
          var cardId = window.NameCardLookup.getRepresentativeCardIdForName(name) || "";
          var option = document.createElement("button");
          option.type = "button";
          option.style.display = "block";
          option.style.width = "100%";
          option.style.padding = "6px 8px";
          option.style.border = "1px solid rgba(150, 183, 235, 0.18)";
          option.style.borderRadius = "6px";
          option.style.background = "rgba(11, 24, 44, 0.84)";
          option.style.color = "#eef4ff";
          option.style.textAlign = "left";
          option.style.cursor = "pointer";
          option.style.fontSize = "12px";
          option.style.marginBottom = index === matches.length - 1 ? "0" : "4px";
          option.textContent = cardId ? (name + " (" + cardId + ")") : name;
          option.onmouseenter = function() {
            regressionCardSuggestionIndex = index;
            refreshRegressionCardSuggestionHighlight();
          };
          option.onclick = function() {
            chooseRegressionCardSuggestion(name);
          };
          elements.suggestions.appendChild(option);
        });

        elements.suggestions.style.display = "block";

        var resolvedCardId = window.NameCardLookup.resolveCardIdFromInput(query);
        if (resolvedCardId) {
          var resolvedName = typeof Cardname === "function" ? (Cardname(resolvedCardId) || query) : query;
          setRegressionCardLookupStatus("Will link " + resolvedName + " (" + resolvedCardId + ").");
        } else if (matches.length === 1) {
          var exactCardId = window.NameCardLookup.getRepresentativeCardIdForName(matches[0]);
          setRegressionCardLookupStatus(exactCardId ? ("Press Enter to link " + matches[0] + " (" + exactCardId + ").") : "");
        } else {
          setRegressionCardLookupStatus(matches.length + " matches. Keep typing or pick one below.");
        }
        return matches;
      }

      function initializeRegressionCardLookup() {
        var elements = getRegressionCardLookupElements();
        if (!elements.input) return;

        elements.input.addEventListener("input", function() {
          updateRegressionCardSuggestions();
        });
        elements.input.addEventListener("keydown", function(event) {
          var suggestionButtons = Array.prototype.slice.call((getRegressionCardLookupElements().suggestions || {}).children || []);
          if (event.key === "ArrowDown" && suggestionButtons.length > 0) {
            event.preventDefault();
            regressionCardSuggestionIndex = Math.min(regressionCardSuggestionIndex + 1, suggestionButtons.length - 1);
            refreshRegressionCardSuggestionHighlight();
            return;
          }
          if (event.key === "ArrowUp" && suggestionButtons.length > 0) {
            event.preventDefault();
            regressionCardSuggestionIndex = Math.max(regressionCardSuggestionIndex - 1, 0);
            refreshRegressionCardSuggestionHighlight();
            return;
          }
          if (event.key === "Enter") {
            if (regressionCardSuggestionIndex >= 0 && regressionCardSuggestionIndex < suggestionButtons.length) {
              event.preventDefault();
              suggestionButtons[regressionCardSuggestionIndex].click();
              return;
            }
            event.preventDefault();
            linkCardToFixture();
            return;
          }
          if (event.key === "Escape") {
            clearRegressionCardSuggestions();
            setRegressionCardLookupStatus("");
          }
        });
        elements.input.addEventListener("blur", function() {
          setTimeout(function() {
            clearRegressionCardSuggestions();
          }, 120);
        });
      }

      function linkCardToFixture() {
        var select = document.getElementById("regressionFixtureSelect");
        var input = document.getElementById("regressionCardIdInput");
        if (!select || !select.value) {
          alert("Select a fixture first.");
          return;
        }
        var rawValue = input ? input.value.trim() : "";
        if (!rawValue) {
          alert("Enter a card name or card ID to link.");
          return;
        }
        var cardId = rawValue;
        if (window.NameCardLookup && typeof window.NameCardLookup.resolveCardIdFromInput === "function") {
          cardId = window.NameCardLookup.resolveCardIdFromInput(rawValue);
        }
        if (!cardId) {
          setRegressionCardLookupStatus("No unique local card match found for \"" + rawValue + "\".", true);
          alert("No unique local card match found. Keep typing, pick a suggestion, or enter the exact card ID.");
          return;
        }
        submitRegressionRequest(11006, JSON.stringify({ slug: select.value, cardId: cardId })).then(function(message) {
          if (message) alert(message);
          if (input) input.value = "";
          clearRegressionCardSuggestions();
          setRegressionCardLookupStatus("");
        });
      }

      initializeRegressionCardLookup();
    </script>
    <?php endif; ?>
    <?php if ($showManualControls): ?>
    <div id="manualControls" style="position:fixed; top:16px; right:260px; z-index:12000; background:rgba(7, 18, 30, 0.92); color:#f0e6c8; border:1px solid #c9a84c; border-radius:10px; padding:12px; min-width:220px; box-shadow:0 8px 24px rgba(0,0,0,0.35);">
      <div style="display:flex; align-items:center; justify-content:space-between; gap:10px; margin-bottom:8px;">
        <div style="font-weight:700;">Manual Controls</div>
        <button
          type="button"
          id="manualToggle"
          onclick="toggleManualControls()"
          aria-expanded="true"
          title="Collapse manual controls"
          style="padding:2px 8px; font-size:14px; line-height:1; cursor:pointer;"
        >-</button>
      </div>
      <div id="manualControlsBody">
        <div style="display:flex; flex-direction:column; gap:6px;">
          <input type="text" id="manualCardIdInput" placeholder="Card ID" style="padding:6px 8px; font-size:12px;" />
          <button type="button" onclick="addManualCardToHand(1)" style="padding:6px 10px;">Add to P1 Hand</button>
          <button type="button" onclick="addManualCardToHand(2)" style="padding:6px 10px;">Add to P2 Hand</button>
          <button type="button" onclick="addManualCardToGraveyard(1)" style="padding:6px 10px;">Add to P1 Graveyard</button>
          <button type="button" onclick="addManualCardToGraveyard(2)" style="padding:6px 10px;">Add to P2 Graveyard</button>
          <button type="button" onclick="addManualCardToTopDeck(1)" style="padding:6px 10px;">Add to P1 Top Deck</button>
          <button type="button" onclick="addManualCardToTopDeck(2)" style="padding:6px 10px;">Add to P2 Top Deck</button>
        </div>
      </div>
    </div>
    <script>
      function applyManualControlsCollapsedState(collapsed) {
        var body = document.getElementById("manualControlsBody");
        var toggle = document.getElementById("manualToggle");
        var panel = document.getElementById("manualControls");
        if (!body || !toggle || !panel) return;
        body.style.display = collapsed ? "none" : "block";
        toggle.textContent = collapsed ? "+" : "-";
        toggle.setAttribute("aria-expanded", collapsed ? "false" : "true");
        toggle.setAttribute("title", collapsed ? "Expand manual controls" : "Collapse manual controls");
        panel.style.minWidth = collapsed ? "unset" : "220px";
      }

      function toggleManualControls() {
        var collapsed = localStorage.getItem("manualControlsCollapsed") === "true";
        collapsed = !collapsed;
        localStorage.setItem("manualControlsCollapsed", collapsed ? "true" : "false");
        applyManualControlsCollapsedState(collapsed);
      }

      (function initializeManualControlsState() {
        var collapsed = localStorage.getItem("manualControlsCollapsed") === "true";
        applyManualControlsCollapsedState(collapsed);
      })();

      function submitManualCardAdd(mode) {
        var input = document.getElementById("manualCardIdInput");
        var cardId = input ? input.value.trim() : "";
        if (!cardId) {
          alert("Enter a card ID first.");
          return;
        }

        submitRegressionRequest(mode, cardId).then(function(message) {
          if (message) alert(message);
          if (input) input.value = "";
          location.reload();
        });
      }

      function addManualCardToHand(player) {
        submitManualCardAdd(player === 1 ? 11008 : 11009);
      }

      function addManualCardToGraveyard(player) {
        submitManualCardAdd(player === 1 ? 11012 : 11013);
      }

      function addManualCardToTopDeck(player) {
        submitManualCardAdd(player === 1 ? 11010 : 11011);
      }
    </script>
    <?php endif; ?>
    <div id='popupContainer'></div>
    <div id="cardDetail" style="z-index:100000; display:none; position:fixed;"></div>
    <div id='mainDiv' style='position:fixed; z-index:0; left:0; top:0; width:100%; height:100%;'>

    <?php if (!in_array($folderPath, ["SWUDeck", "AzukiDeck", "HellbreakDeck"], true)): ?>
    <?php
      $chatToastBaselineID = 0;
      ChatPersistUseRoot($folderPath);   // saved chat for Petranaki only (Core/ChatStore.php): a reload after an APCu wipe refills it
      foreach (GetChatMessagesSince($gameName, 0) as $existingChatMessage) {
        $chatToastBaselineID = max($chatToastBaselineID, intval($existingChatMessage['id'] ?? 0));
      }
    ?>
    <style>
      #chatWidgetControls {
        box-sizing: border-box;
        width: 100%;
        min-width: 0;
      }
      #chatComposer {
        display: flex;
        flex: 1 1 auto;
        min-width: 0;
      }
      #chatComposer #chatText {
        min-width: 0;
      }
      #chatToastHost {
        position: fixed;
        z-index: 10001;
        display: flex;
        flex-direction: column;
        gap: 6px;
        width: min(300px, calc(100vw - 16px));
        pointer-events: none;
      }
      .chatToast {
        box-sizing: border-box;
        width: 100%;
        padding: 8px 10px;
        overflow: hidden;
        border: 1px solid rgba(255,255,255,0.24);
        border-radius: 7px;
        background: rgba(20,20,22,0.94);
        box-shadow: 0 5px 18px rgba(0,0,0,0.38);
        color: white;
        font: 13px/1.35 barlow, sans-serif;
        word-break: break-word;
        cursor: pointer;
        pointer-events: auto;
        animation: chatToastIn 160ms ease-out;
      }
      .chatToast.is-leaving {
        opacity: 0;
        transform: translateY(4px);
        transition: opacity 180ms ease, transform 180ms ease;
      }
      .chatToastLabel {
        margin-right: 4px;
        font-weight: 700;
      }
      @keyframes chatToastIn {
        from { opacity: 0; transform: translateY(4px); }
        to { opacity: 1; transform: translateY(0); }
      }
      @media (prefers-reduced-motion: reduce) {
        .chatToast { animation: none; }
        .chatToast.is-leaving { transition: none; }
      }
    </style>
    <div id='chatWidget' style='z-index:40; position:fixed; bottom:20px; left:140px; display:flex; flex-direction:column; align-items:flex-start; width:320px; max-width:calc(100vw - 156px);'>
        <div id='chatToastHost' aria-live='polite' aria-atomic='false'></div>
        <div id='chatExpanded' style='display:none; flex-direction:column; width:100%;'>
            <div id='chatLog'
                 style='background:rgba(0,0,0,0.82); border:1px solid #555; border-bottom:none; border-radius:5px 5px 0 0; color:white;
                        font-family:barlow,sans-serif; height:160px; overflow-y:auto; padding:4px 6px;'></div>
        </div>
        <?php
          // SWUSim High Ground: a watcher who is a MEMBER of the hill match's room may chat from the board (owner: "in a high
          // ground lobby, anyone can chat"). Proven by the room cookie, the same check SubmitChat.php applies — so every other
          // spectator still falls into the render-nothing branch below.
          $hgBoardChat = false;
          if ($isSpectatorViewer && $folderPath === 'SWUSim') {
            include_once './Core/ChatPolicy.php';
            $hgBoardChat = ChatViewerOverride('SWUSim', strval($gameName), [], $_COOKIE) !== null;
          }
        ?>
        <div id='chatWidgetControls' style='display:flex; gap:4px; align-items:center;'>
        <?php if ($isSpectatorViewer && !$hgBoardChat): ?>
            <!-- SPECTATORS CANNOT CHAT (owner, 2026-09-26). Render NOTHING — no input, no send button,
                 and deliberately NO explanation: a spectator is a guest of the table, not someone being
                 refused something they were promised. Contrast the guest branch below, which DOES explain
                 itself because logging in is an action the reader can take; there is nothing a spectator
                 could do about this, so a notice would only be noise.
                 Omitting #chatText also keeps the whisper row (GameLayoutShared.php) and the chat hotkeys
                 out of the way, exactly as the guest branch does.
                 SubmitChat.php enforces it server-side via SWUSim/Custom/ChatPolicy.php — this branch only
                 hides a control that would not work. -->
        <?php elseif ($folderPath === 'SWUSim' && intval($_SESSION['userid'] ?? 0) <= 0): ?>
            <!-- SWUSim guests can read chat but not send (owner, 2026-09-21); SubmitChat.php enforces it. No #chatText,
                 so the whisper row (GameLayoutShared.php) and the chat hotkeys stay out of the way too. -->
            <div id='chatGuestNote'
                 style='flex:1; background:#111; color:#bbb; font-size:13px; font-family:barlow,sans-serif; height:30px;
                        line-height:30px; border:1px solid #555; border-radius:5px; padding:0 8px; white-space:nowrap;'>
              <a href='/TCGEngine/SharedUI/LoginPage.php' target='_blank' rel='noopener' style='color:inherit; text-decoration:underline;'>Log in</a> to chat
            </div>
        <?php elseif (!IsChatMuted()): ?>
            <div id='chatComposer'>
                <input id='chatText'
                      style='flex:1; background:#111; color:white; font-size:14px; font-family:barlow,sans-serif;
                             height:30px; border:1px solid #555; border-radius:5px 0 0 5px; padding:0 7px; outline:none;'
                      type='text'
                      name='chatText'
                      value=''
                      placeholder='Message...'
                      aria-label='Chat message'
                      autocomplete='off'
                      onkeydown='ChatKey(event)'>
                <button id='chatSendBtn' type='button' style='flex:0 0 auto; border:1px solid #555; border-left:none; border-radius:0 5px 5px 0; width:50px; height:30px;
                               background:#333; color:white; margin:0; padding:0; font-size:13px; font-weight:600; box-shadow:none; cursor:pointer;'
                        onclick='SubmitChat()'>Send
                </button>
            </div>
        <?php endif; ?>
        <button id='chatToggleBtn'
                type='button'
                aria-expanded='false'
                aria-controls='chatExpanded'
                onclick='_ToggleChat()'
                style='flex:0 0 auto; border:1px solid #555; border-radius:5px; background:#222; color:white; height:30px; padding:0 10px;
                       font-size:13px; font-weight:600; box-shadow:none; cursor:pointer; margin:0; white-space:nowrap;'>
            <span id='chatToggleLabel'>&#128172; Chat</span>
        </button>
        <?php /* SWUSim moved this to its gear Settings panel + the profile Cosmetics section, beside
                 the Show-playmats toggle. AzukiSim has its own toggle in AzukiDeck's layout. The other
                 sims have no settings panel, so the chat-bar button stays their only control. */ ?>
        <?php if (!in_array($folderPath, ['AzukiSim', 'SWUSim', 'HellbreakSim'], true)): ?>
        <button id='cardMotionToggleBtn'
                type='button'
                onclick='window.TCGCardMotion && window.TCGCardMotion.toggle(<?php echo json_encode($folderPath); ?>, this)'
                aria-pressed='true'
                style='border:1px solid #555; border-radius:5px; background:#222; color:white; height:28px; padding:0 9px;
                       font-size:12px; font-weight:600; box-shadow:none; cursor:pointer; margin-top:2px; white-space:nowrap;'>
            Motion: On
        </button>
        <?php endif; ?>
        </div>
    </div>
    <script>
    function _ToggleChat() {
        var exp = document.getElementById('chatExpanded');
        var btn = document.getElementById('chatToggleBtn');
        if (!exp || !btn) return;
        var open = exp.style.display === 'flex';
        exp.style.display = open ? 'none' : 'flex';
        exp.style.flexDirection = 'column';
        btn.setAttribute('aria-expanded', open ? 'false' : 'true');
        var label = document.getElementById('chatToggleLabel');
        if (label) label.innerHTML = open ? '&#128172; Chat' : '&#10005; Close';
        if (!open) {
            if (typeof _ClearChatToasts === 'function') _ClearChatToasts();
            var log = document.getElementById('chatLog');
            if (log) log.scrollTop = log.scrollHeight;
        }
    }
    if (window.TCGCardMotion && <?php echo !in_array($folderPath, ['AzukiSim', 'SWUSim', 'HellbreakSim'], true) ? 'true' : 'false'; ?>) {
        window.TCGCardMotion.updateToggleButton('cardMotionToggleBtn', <?php echo json_encode($folderPath); ?>);
    }
    InitializeChatNotifications(<?php echo intval($chatToastBaselineID); ?>);
    StartChatPoll();
    </script>
    <?php endif; ?>

    <?php if ($isSpectatorViewer): ?>
    <?php
      // WHICH SEATS A SPECTATOR MAY WATCH FROM. This used to be two hardcoded buttons, so a Twin Suns
      // spectator simply could not see the game as P3 or P4 — the two far seats were unreachable from
      // the UI even though the backend already accepted any perspective >= 1
      // (Core/ViewerIdentity.php NormalizeViewerPerspective). The clamp was purely in this picker.
      //
      // Derived from the LIVE seat list, not the seat order: once a seat is eliminated its board has
      // been cleaned out (units set aside, base removed), so a camera pointed at it would show an
      // empty half-board. GetLiveSeatsArray() is SWUSim's, hence function_exists — this page serves
      // every sim, and a 2-seat sim has no such function and needs no such choice.
      $specSeats = [1, 2];
      if (function_exists('GetLiveSeatsArray')) {
          $live = array_values(array_filter(array_map('intval', (array)GetLiveSeatsArray()), fn($s) => $s >= 1));
          if (count($live) >= 2) $specSeats = $live;
      }
    ?>
    <div id='spectatorControls'
         style='position:fixed; top:16px; left:16px; z-index:12000; background:rgba(7, 18, 30, 0.92); color:#f0e6c8; border:1px solid #c9a84c; border-radius:6px; padding:10px 12px; font-family:barlow,sans-serif; font-size:13px;'>
      <?php /* ⚠ LABELS ARE "P3", NOT "As P3". This box is a FIXED overlay and already sits on top of
              the viewer's own home-strip stats (measured: it covers Hand/Deck/Discard at y=78). Going
              from two seats to four widened it by ~94px and made that worse, so the labels carry only
              the seat number — the "Spectator View" heading already supplies the verb. Where this
              overlay BELONGS is a gameboard-design question, deliberately left for that review. */ ?>
      <div style='font-weight:700; margin-bottom:8px;'>Spectator View</div>
      <div style='display:flex; gap:8px; align-items:center; flex-wrap:wrap;'>
        <?php foreach ($specSeats as $specSeat): ?>
        <button type='button'
                onclick='SetSpectatorPerspective(<?php echo intval($specSeat); ?>)'
                style='padding:6px 10px; <?php echo($viewerPerspective === $specSeat ? "background:#c9a84c; color:#0d1b2a;" : "background:#1d3a5e; color:#f0e6c8;"); ?> border:1px solid #c9a84c; border-radius:4px; cursor:pointer;'>P<?php echo intval($specSeat); ?></button>
        <?php endforeach; ?>
      </div>
    </div>
    <script>
      var SPECTATOR_SEATS = <?php echo json_encode(array_map('intval', $specSeats)); ?>;
      function SetSpectatorPerspective(perspective) {
        // Only a seat this game actually has. An out-of-range value would be accepted by the server
        // (perspective >= 1) and render a board nobody is sitting at.
        var seat = SPECTATOR_SEATS.indexOf(perspective) >= 0 ? perspective : SPECTATOR_SEATS[0];
        var url = new URL(window.location.href);
        url.searchParams.set('playerID', 'S');
        url.searchParams.set('viewerPerspective', String(seat));
        window.location.replace(url.toString());
      }
    </script>
    <?php endif; ?>

    <?php include "./" . $folderPath . "/InitialLayout.php"; ?>
    <?php
      // SWUSim in-game cosmetics bridge: emit window.SWU_COSMETICS so the board JS (which was
      // written to consume it but never had a producer) can apply the viewer's board background,
      // per-side card backs, and playmats. Gated to SWUSim; placed after the layout include so
      // SWUSimIsMobileRequest() (from GameLayoutDevice.php) is defined.
      if ($folderPath === 'SWUSim') {
        require_once __DIR__ . '/SWUSim/CosmeticsBridge.php';
        $swuCosMobile     = function_exists('SWUSimIsMobileRequest') ? SWUSimIsMobileRequest() : false;
        $swuCosViewerId   = function_exists('LoggedInUser') ? LoggedInUser() : '';
        // Seat count drives the Twin Suns per-seat keyart override (schema-editor test games); a
        // 2-seat game keeps the legacy single-seat override. GetSeatOrder() is "" for 2-player.
        $swuCosSeatCount  = max(2, strlen(trim((string)GetSeatOrder())));
        $swuCosOverrides  = SWUCosmeticSeatOverrides($authKey, $swuCosSeatCount);
        echo SWUCosmeticsBridgeScript($gameName, $viewerPerspective, $swuCosViewerId, $swuCosMobile, $swuCosOverrides);
      }
    ?>
    </div>


    <input type='hidden' id='gameName' value='<?= htmlspecialchars($gameName, ENT_QUOTES, 'UTF-8'); ?>'>
    <input type='hidden' id='playerID' value='<?= htmlspecialchars($playerID, ENT_QUOTES, 'UTF-8'); ?>'>
    <input type='hidden' id='viewerPerspective' value='<?= htmlspecialchars(strval($viewerPerspective), ENT_QUOTES, 'UTF-8'); ?>'>
    <input type='hidden' id='authKey' value='<?= htmlspecialchars($authKey, ENT_QUOTES, 'UTF-8'); ?>'>
    <input type='hidden' id='spectatorAuthKey' value='<?= htmlspecialchars($spectatorAuthKey, ENT_QUOTES, 'UTF-8'); ?>'>
    <input type='hidden' id='privateSpectatorAuthRequired' value='<?= $privateSpectatorAuthRequired ? '1' : '0'; ?>'>
    <input type='hidden' id='folderPath' value='<?= htmlspecialchars($folderPath, ENT_QUOTES, 'UTF-8'); ?>'>


  </body>
