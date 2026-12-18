<?php
// Card-info panel data for ONE card on the board (hover / long-press preview).
//   GET SWUSim/CardInfo.php?gameName=&playerID=&authKey=&mzID=[&viewerPerspective=]
// Plan: docs/superpowers/plans/2026-12-18-swusim-card-info-preview.md (Task 2).
//
// ⚠ HIDDEN INFORMATION. This names a card by its mzID, so it must never answer for a card the board would not
// show the asker: another seat's hand, ANY deck (its order is never public), a face-down resource. Visibility is
// the ONE shared rule the zone popup uses (Core/PopupZoneVisibility.php → the schema's Display: Visibility=) —
// do not write a second one. And every refusal looks IDENTICAL — {"hidden":true} with no card data — so a wrong
// authKey, an unknown game, a bad seat, a malformed or out-of-range mzID and a hidden zone can't be told apart
// (no "does this card exist" oracle). Read-only: no write lock, no gamestate write.
header('Content-Type: application/json');
header('Cache-Control: no-store');
chdir(__DIR__ . '/..');

function _swuCardInfoHidden(): void { echo json_encode(['hidden' => true]); exit; }

try {
    ob_start();
    include_once './Core/NetworkingLibraries.php';
    include_once './Core/HTTPLibraries.php';
    include_once './Core/CoreZoneModifiers.php';
    include_once './Core/ViewerIdentity.php';
    include_once './Core/PopupZoneVisibility.php';
    ob_end_clean();

    $folderPath = 'SWUSim';
    $gameName = strval($_GET['gameName'] ?? '');
    if (!IsGameNameValid($gameName)) _swuCardInfoHidden();
    $viewerInfo = NormalizeViewerIdentity(strval($_GET['playerID'] ?? ''), SimGameMaxSeats($folderPath));
    if ($viewerInfo['viewerID'] === '') _swuCardInfoHidden();
    if (!SimGameValidateViewerAuth($folderPath, $gameName, $viewerInfo, strval($_GET['authKey'] ?? ''))) _swuCardInfoHidden();
    $perspective = intval(NormalizeViewerPerspective($viewerInfo, strval($_GET['viewerPerspective'] ?? ''), SimGameMaxSeats($folderPath)));

    // "<zone>-<index>" only. Anything else — path characters, a sub-card suffix, an empty zone — is refused.
    $mzID = strval($_GET['mzID'] ?? '');
    if (preg_match('/^([A-Za-z][A-Za-z0-9]*)-(\d{1,3})$/', $mzID, $mm) !== 1) _swuCardInfoHidden();
    [$zoneName, $index] = [$mm[1], intval($mm[2])];

    // Engine load, exactly as the zone popup does it (plus the animation stubs the parse path may reference).
    ob_start();
    if (!function_exists('ConvertMzIDToAbsolute'))         { function ConvertMzIDToAbsolute($m, $p): string { return ''; } }
    if (!function_exists('QueueDamageAnimation'))          { function QueueDamageAnimation($t, $a): void {} }
    if (!function_exists('QueueRestoreAnimation'))         { function QueueRestoreAnimation($t, $a): void {} }
    if (!function_exists('QueuePreventedDamageAnimation')) { function QueuePreventedDamageAnimation($t): void {} }
    if (!function_exists('QueueShieldBreakAnimation'))     { function QueueShieldBreakAnimation($t): void {} }
    include_once './Core/UILibraries.php';
    include_once './SWUSim/GamestateParser.php';
    include_once './SWUSim/ZoneAccessors.php';
    include_once './SWUSim/ZoneClasses.php';
    include_once './SWUSim/GeneratedCode/GeneratedCardDictionaries.php';
    ParseGamestate('./SWUSim/');
    ob_end_clean();
    require_once __DIR__ . '/Custom/CardInfo.php';

    global $playerID;
    $playerID = $perspective;
    $spectatorCanSeeHands = function_exists('SimGameViewerCanSeeHands') && SimGameViewerCanSeeHands($folderPath, $gameName, $viewerInfo);
    if (!PopupMayShowZone($folderPath, $zoneName, $viewerInfo, $perspective, $spectatorCanSeeHands)) _swuCardInfoHidden();

    $zone = &GetZone($zoneName);
    if (!is_array($zone) || !isset($zone[$index])) _swuCardInfoHidden();
    $obj = $zone[$index];
    if (!is_object($obj) || !empty($obj->removed) || strval($obj->CardID ?? '') === '') _swuCardInfoHidden();

    $viewerSeat = !empty($viewerInfo['isSpectator']) ? 0 : intval($viewerInfo['viewerSeat'] ?? 0);
    echo json_encode(SWUCardInfoForObject($obj, $viewerSeat));
} catch (Throwable $e) {
    while (ob_get_level() > 0) ob_end_clean();
    _swuCardInfoHidden();
}
