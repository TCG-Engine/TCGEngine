<?php
// HMW released (owner, 2026-09-16): legal in Premier / Eternal (and so Padawan / Twin Suns, which build on the Eternal
// list). (It was written when the preview window was IC27 only; the window has since moved on — see the amendments below.) docs/superpowers/specs/2026-09-16-swusim-public-queues-design.md §1.
//   docker exec -w /var/www/html/TCGEngine otmtcge-swusim-web-server-1 php -d xdebug.mode=off DevTools/tdd-regression/test_swusim_hmw_release.php
chdir(dirname(__DIR__, 2));
require_once './SWUSim/Custom/DeckImport.php';   // Formats + DeckValidation + dictionaries + SWUResolveToImplementedPrint

$checks = [];
foreach (['premier', 'eternal', 'padawan', 'twinsuns', 'teamsuns'] as $f) {
    $checks["$f includes HMW"] = in_array('HMW', SWUFormatLegalSets($f), true);
    // Amended 2026-11-21: IC27 released into Premier / Eternal (owner), so every pool here carries it. IC27's own release is
    // pinned in test_swusim_ic27_release.php; this test keeps HMW's.
    $checks["$f includes IC27 (released 2026-11-21)"] = in_array('IC27', SWUFormatLegalSets($f), true);
    // Amended 2026-12-05: HMW is a RELEASED set, so these pools stay non-preview whatever set is previewing (SKY since
    // 2026-12-05 — it is in none of them; the window itself is pinned in test_swusim_sky_preview_window.php).
    $checks["$f is not a preview format"] = SWUFormatIsPreview($f) === false;
}
// Every preview pool is its base's pool plus the previewing set(s): HMW (released) stays legal in each of them. This held
// when nothing previewed (the pools were identical) and holds while SKY previews (the pools are wider).
$previewing = (array)(require './AppCore/SWU/PreviewSets.php');
foreach (['preview' => 'premier', 'eternal-preview' => 'eternal', 'padawan-preview' => 'padawan',
          'twinsuns-preview' => 'twinsuns', 'teamsuns-preview' => 'teamsuns'] as $pf => $bf) {
    $checks["$pf includes HMW"] = in_array('HMW', SWUFormatLegalSets($pf), true);
    $checks["$pf adds only the previewing set(s) to $bf"] =
        array_values(array_diff(SWUFormatLegalSets($pf), SWUFormatLegalSets($bf))) === array_values($previewing);
}

// A real Premier list with one HMW card swapped in: Premier-legal now. An IC27 card: preview formats and Open only.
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
$withHmw = $r['mainDeck']; $withHmw[0] = 'HMW_059';
$checks['premier accepts an HMW card'] = SWUCheckFormat('premier', $r['leader'], $r['base'], $withHmw, []) === [];
$withIc27 = $r['mainDeck']; $withIc27[0] = 'IC27_022';
$checks['premier accepts an IC27 card (released 2026-11-21; was refused)'] = SWUCheckFormat('premier', $r['leader'], $r['base'], $withIc27, []) === [];
// Amended 2026-12-27 (owner): this list is mostly symbol-A cards, which Premier Preview now rotates out (test_swusim_preview_rotation.php),
// so the probe uses Eternal Preview, which never rotates.
$checks['eternal-preview still accepts an IC27 card (released)'] = SWUCheckFormat('eternal-preview', $r['leader'], $r['base'], $withIc27, []) === [];
$checks['open accepts an IC27 card'] = SWUCheckFormat('open', $r['leader'], $r['base'], $withIc27, []) === [];

// Reprint aliasing is untouched: HMW reprints still load their implemented originals; HMW-only cards load as themselves.
$checks['HMW_022 still aliases to JTL_020'] = SWUResolveToImplementedPrint('HMW_022') === 'JTL_020';
$checks['HMW_239 still aliases to LOF_224'] = SWUResolveToImplementedPrint('HMW_239') === 'LOF_224';
$checks['HMW_059 loads as itself'] = SWUResolveToImplementedPrint('HMW_059') === 'HMW_059';

$bad = array_keys(array_filter($checks, fn($v) => !$v));
echo empty($bad) ? "PASS (" . count($checks) . " checks)\n" : "FAIL: " . implode(' | ', $bad) . "\n";
exit(empty($bad) ? 0 : 1);
