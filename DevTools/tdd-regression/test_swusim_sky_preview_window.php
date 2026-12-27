<?php
// SKY's PREVIEW WINDOW (owner, 2026-12-05): SKY is the previewing set — only the five *-preview formats carry it; the standard
// pools (Premier, Metapremier, Eternal, Padawan, Twin Suns, Team Suns, Dualing Suns) and the 1v1 / 4P tournament variants stay
// released-sets-only. The preview pools are enabled, listed, public-queueable and offered by the setup menu, and menu labels
// carry the set suffix. This is the CURRENT-WINDOW snapshot (the between-windows twin was pinned by the IC27 release tests until
// 2026-12-05): when SKY releases, flip it the way the IC27 release flipped — remove 'SKY' from PreviewSets.php and
// Formats.php's $previewSets, add it to $eternalSets / the premier list, turn the *-preview formats off, then rewrite the
// "while previewing" half below into the between-windows half (the shape is in git history, test_swusim_ic27_release.php).
//   docker exec -w /var/www/html/TCGEngine otmtcge-swusim-web-server-1 php -d xdebug.mode=off DevTools/tdd-regression/test_swusim_sky_preview_window.php
chdir(dirname(__DIR__, 2));
require_once './SWUSim/Custom/DeckImport.php';   // Formats + DeckValidation + dictionaries

$checks = [];
$previewing = (array)(require './AppCore/SWU/PreviewSets.php');
$checks['SKY is the previewing set'] = $previewing === ['SKY'];
$checks['menu labels carry the set suffix'] = SWUPreviewSetSuffix() === ' (SKY)';

// The standard pools do NOT carry SKY and are not preview formats.
$standard = ['premier', 'metapremier', 'eternal', 'padawan', 'twinsuns', 'teamsuns', 'dualingsuns',
             'at1v1-premier', 'at1v1-eternal', 'at4p-premier', 'at4p-eternal'];
foreach ($standard as $f) {
    $checks["$f does not carry SKY"] = !in_array('SKY', SWUFormatLegalSets($f), true);
    $checks["$f is not a preview format"] = SWUFormatIsPreview($f) === false;
}
// The preview pools carry it, are flagged, enabled, listed and on the public queue.
$previewFormats = ['preview', 'eternal-preview', 'padawan-preview', 'twinsuns-preview', 'teamsuns-preview'];
foreach ($previewFormats as $pf) {
    $checks["$pf carries SKY"]            = in_array('SKY', SWUFormatLegalSets($pf), true);
    $checks["$pf is a preview format"]    = SWUFormatIsPreview($pf) === true;
    $checks["$pf is enabled"]             = !empty(SWUGetFormat($pf)['enabled']);
    $checks["$pf is listed"]              = array_key_exists($pf, SWUListFormats());
    $checks["$pf allows the public queue"] = SWUFormatAllowsPublicQueue($pf);
}
// The setup menu offers every preview pool (Constructed / Arenabot / PvP / Twin Suns / Team Suns) next to its standard one.
$offered = [];
foreach (SWUMenuTree() as $gt) foreach ($gt['options'] as $opt) foreach ($opt['pools'] as $p) $offered[] = $p['format'];
foreach ($previewFormats as $pf) $checks["the setup menu offers $pf"] = in_array($pf, $offered, true);
$checks['the setup menu still offers Premier and Eternal'] = in_array('premier', $offered, true) && in_array('eternal', $offered, true);

// A real Premier list with one SKY card swapped in: refused by Premier / Eternal / Twin Suns (not released), accepted by the
// preview pool and by Open.
$text = <<<'DECK'
Leader
1 JTL_006
Base
1 ASH_026
Deck
3 SEC_082
3 SEC_186
2 ASH_224
3 SEC_213
3 LAW_211
3 JTL_115
3 JTL_217
3 SEC_215
3 JTL_081
3 SEC_189
3 LAW_135
3 JTL_212
3 JTL_221
3 JTL_085
2 ASH_194
3 LAW_217
1 SEC_195
2 LOF_091
1 ASH_199
DECK;
$r = SWUResolveDeckInput($text);
$checks['fixture resolves'] = !empty($r['success']);
$withSky = $r['mainDeck']; $withSky[0] = 'SKY_139';   // Bash
$checks['premier refuses a SKY card']  = !empty(SWUCheckFormat('premier', $r['leader'], $r['base'], $withSky, []));
$checks['eternal refuses a SKY card']  = !empty(SWUCheckFormat('eternal', $r['leader'], $r['base'], $withSky, []));
// Amended 2026-12-27 (owner): this list is mostly symbol-A cards, which Premier Preview now rotates out, so the "preview accepts a
// SKY card" probe uses a LAW-only list (17 units x3). The rotation itself is pinned in test_swusim_preview_rotation.php.
$units = array_slice(array_values(array_filter(array_keys($GLOBALS['titleData']),
    fn($id) => preg_match('/^LAW_\d+$/', $id) && CardType($id) === 'Unit')), 0, 17);
$rotated = array_merge($units, $units, $units);
$checks['CONTROL: the rotated list is legal in preview'] = SWUCheckFormat('preview', 'LAW_001', 'HMW_022', $rotated, []) === [];
$rotatedSky = $rotated; $rotatedSky[0] = 'SKY_139';
$checks['preview accepts a SKY card']  = SWUCheckFormat('preview', 'LAW_001', 'HMW_022', $rotatedSky, []) === [];
$checks['eternal-preview accepts a SKY card'] = SWUCheckFormat('eternal-preview', $r['leader'], $r['base'], $withSky, []) === [];
$checks['open accepts a SKY card']     = SWUCheckFormat('open', $r['leader'], $r['base'], $withSky, []) === [];
// Premier's bans still bite inside the preview pool.
$withBan = $rotated; $withBan[0] = 'ASH_248';
$checks['preview still refuses a Premier-banned card'] = !empty(SWUCheckFormat('preview', 'LAW_001', 'HMW_022', $withBan, []));

$bad = array_keys(array_filter($checks, fn($v) => !$v));
echo empty($bad) ? "PASS (" . count($checks) . " checks)\n" : "FAIL: " . implode(' | ', $bad) . "\n";
exit(empty($bad) ? 0 : 1);
