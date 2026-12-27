<?php
// Premier Preview is the pool the previewing set will be PLAYED in, so it applies the rotation that set brings (owner, 2026-12-27):
// SKY opens a new rotation symbol, and every symbol-A set (JTL, LOF, SEC, IBH) leaves. A symbol-A printing stays legal when a
// surviving set reprints the card ("their reprints in IC27 though will survive rotation"). Premier itself, Meta Premier and
// Always Two keep the symbol-A sets until the real rotation; the pools built on Eternal never rotate.
//   docker exec -w /var/www/html/TCGEngine otmtcge-swusim-web-server-1 php -d xdebug.mode=off DevTools/tdd-regression/test_swusim_preview_rotation.php
chdir(dirname(__DIR__, 2));
require_once './SWUSim/Custom/DeckImport.php';   // Formats + DeckValidation + dictionaries

$checks = [];
$symbolA = ['JTL', 'LOF', 'SEC', 'IBH'];
$checks['preview is exactly LAW onward plus SKY'] = SWUFormatLegalSets('preview') === ['LAW', 'ASH', 'HMW', 'IC27', 'SKY'];
foreach (['premier', 'metapremier', 'at1v1-premier', 'at4p-premier',
          'eternal', 'padawan', 'twinsuns', 'teamsuns', 'dualingsuns',
          'eternal-preview', 'padawan-preview', 'twinsuns-preview', 'teamsuns-preview'] as $f) {
    $checks["$f keeps the symbol-A sets"] = array_diff($symbolA, SWUFormatLegalSets($f)) === [];
}

// A legal rotated list built from LAW alone: 17 units x3. Each probe swaps one card in.
$units = [];
foreach (array_keys($GLOBALS['titleData']) as $id) {
    if (preg_match('/^LAW_\d+$/', $id) && CardType($id) === 'Unit') $units[] = $id;
    if (count($units) === 17) break;
}
$main = [];
foreach ($units as $u) array_push($main, $u, $u, $u);
$errs = function (string $format, string $card = '', string $base = 'HMW_022', string $leader = 'LAW_001') use ($main): array {
    $deck = $main;
    if ($card !== '') $deck[0] = $card;
    return SWUCheckFormat($format, $leader, $base, $deck, []);
};
$checks['CONTROL: the LAW list is legal in preview'] = $errs('preview') === [];
$checks['CONTROL: a SKY card is legal in preview']   = $errs('preview', 'SKY_139') === [];

// Not reprinted -> gone from preview, still fine in Premier.
foreach (['JTL_043', 'LOF_091', 'SEC_082', 'IBH_074'] as $id) {
    $checks["$id is refused by preview"] = $errs('preview', $id) !== [];
    $checks["$id is still legal in premier"] = $errs('premier', $id) === [];
}
$checks['a symbol-A leader is refused by preview'] = $errs('preview', '', 'HMW_022', 'JTL_006') !== [];
$checks['a symbol-A base is refused by preview']   = $errs('preview', '', 'JTL_022') !== [];   // not JTL_024: its +10 deck size refuses the list anyway

// Reprinted in a surviving set -> legal from EITHER printing, including IBH's second collector number for the same card.
foreach (['IBH_010', 'IBH_042', 'IC27_161', 'IBH_099', 'IC27_025', 'IBH_020', 'JTL_033', 'LOF_224', 'SEC_213', 'SEC_258'] as $id) {
    $checks["$id survives through its reprint"] = $errs('preview', $id) === [];
}
$checks['a reprinted symbol-A base survives (JTL_020 = HMW_022)'] = $errs('preview', '', 'JTL_020') === [];

$bad = array_keys(array_filter($checks, fn($v) => !$v));
echo empty($bad) ? "PASS (" . count($checks) . " checks)\n" : "FAIL: " . implode(' | ', $bad) . "\n";
exit(empty($bad) ? 0 : 1);
