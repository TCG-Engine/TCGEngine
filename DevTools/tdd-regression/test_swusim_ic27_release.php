<?php
// IC27 released (owner, 2026-11-21: "Preview season is over since IC27 was officially released"): legal in Premier / Eternal
// and every pool built on them. The card data itself flipped to official on 2026-11-07. (The between-windows state — nothing
// previewing, preview pools off — held until SKY's window opened on 2026-12-05; see the amendment below.)
//   docker exec -w /var/www/html/TCGEngine otmtcge-swusim-web-server-1 php -d xdebug.mode=off DevTools/tdd-regression/test_swusim_ic27_release.php
chdir(dirname(__DIR__, 2));
require_once './SWUSim/Custom/DeckImport.php';   // Formats + DeckValidation + dictionaries + SWUResolveToImplementedPrint

$checks = [];
$released = ['premier', 'metapremier', 'eternal', 'padawan', 'twinsuns', 'teamsuns', 'dualingsuns',
             'at1v1-premier', 'at1v1-eternal', 'at4p-premier', 'at4p-eternal'];
foreach ($released as $f) {
    $checks["$f includes IC27"] = in_array('IC27', SWUFormatLegalSets($f), true);
    $checks["$f is not a preview format"] = SWUFormatIsPreview($f) === false;
}
// Amended 2026-12-05: IC27's release is what this test pins. The "nothing previews / every preview pool is off" state it
// also pinned was a SNAPSHOT of the gap between windows (2026-11-21..12-05); SKY's window opened on 2026-12-05 and that state
// is now pinned in test_swusim_sky_preview_window.php. IC27 itself is still not previewing, still not flagged, and still
// legal in every preview pool (a released set stays legal when a later set previews).
$preview = (array)(require './AppCore/SWU/PreviewSets.php');
$checks['IC27 is no longer previewing'] = !in_array('IC27', $preview, true);
foreach (['preview', 'eternal-preview', 'padawan-preview', 'twinsuns-preview', 'teamsuns-preview'] as $pf) {
    $checks["$pf still resolves for in-flight games"] = SWUGetFormat($pf) !== null;
    $checks["$pf keeps IC27 legal"] = in_array('IC27', SWUFormatLegalSets($pf), true);
}
$offered = [];
foreach (SWUMenuTree() as $gt) foreach ($gt['options'] as $opt) foreach ($opt['pools'] as $p) $offered[] = $p['format'];
$checks['the setup menu still offers Premier and Eternal'] = in_array('premier', $offered, true) && in_array('eternal', $offered, true);

// A real Premier list with one IC27 card swapped in: Premier-legal now (it was preview-only until today).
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
$withIc27 = $r['mainDeck']; $withIc27[0] = 'IC27_022';
$checks['premier accepts an IC27 card'] = SWUCheckFormat('premier', $r['leader'], $r['base'], $withIc27, []) === [];
$checks['eternal accepts an IC27 card'] = SWUCheckFormat('eternal', $r['leader'], $r['base'], $withIc27, []) === [];
// Premier's bans still bite (release adds a set; it does not loosen the ban list).
$withBan = $r['mainDeck']; $withBan[0] = 'ASH_248';
$checks['premier still refuses a banned card'] = !empty(SWUCheckFormat('premier', $r['leader'], $r['base'], $withBan, []));

$bad = array_keys(array_filter($checks, fn($v) => !$v));
echo empty($bad) ? "PASS (" . count($checks) . " checks)\n" : "FAIL: " . implode(' | ', $bad) . "\n";
exit(empty($bad) ? 0 : 1);
