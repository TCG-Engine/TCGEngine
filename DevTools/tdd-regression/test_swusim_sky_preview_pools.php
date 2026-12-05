<?php
// http://localhost:3400/TCGEngine/DevTools/tdd-regression/test_swusim_sky_preview_pools.php
// SKY (next core set) is legal ONLY in the *preview* formats (owner, 2026-12-05). The Twin Suns / Team Suns /
// Dualing Suns STANDARD pools do NOT carry the preview set; the Twin Suns preview pools are revived instead.
// Spec: docs/superpowers/specs/2026-12-05-swusim-sky-purged-bolster-inherit-design.md §Formats.
header('Content-Type: text/plain');
include_once __DIR__ . '/../../AppCore/SWU/Formats.php';

$checks = [];

$previewFormats = ['preview', 'eternal-preview', 'padawan-preview', 'twinsuns-preview', 'teamsuns-preview'];
foreach ($previewFormats as $f) {
    $checks["$f legal SKY"]   = in_array('SKY', SWUFormatLegalSets($f), true);
    $checks["$f is enabled"]  = (SWUGetFormat($f)['enabled'] ?? false) === true;
    $checks["$f is preview"]  = SWUFormatIsPreview($f) === true;
    $checks["$f name has no IC27"] = !str_contains((string)SWUGetFormat($f)['displayName'], 'IC27');
}
foreach (['twinsuns', 'teamsuns', 'dualingsuns', 'premier', 'eternal', 'padawan'] as $f) {
    $checks["$f NOT legal SKY"] = !in_array('SKY', SWUFormatLegalSets($f), true);
    $checks["$f is NOT preview"] = SWUFormatIsPreview($f) === false;
}
// Open's wildcard pool still lists every registered set (preview ones included).
$checks['open lists SKY'] = in_array('SKY', SWUFormatLegalSets('open'), true);
// A released set stays in the standard pools.
$checks['twinsuns keeps IC27'] = in_array('IC27', SWUFormatLegalSets('twinsuns'), true);

$fails = array_keys(array_filter($checks, fn($v) => $v !== true));
foreach ($checks as $name => $ok) echo ($ok === true ? 'PASS ' : 'FAIL ') . $name . "\n";
echo count($fails) === 0 ? "\nALL PASS (" . count($checks) . ")\n" : "\n" . count($fails) . " FAILED\n";
