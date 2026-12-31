<?php
// Run after the normal card dictionary generator, to check all imported identities.
require_once dirname(__DIR__, 2) . '/GrandArchiveSim/GeneratedCode/GeneratedCardDictionaries.php';
$catalog = json_decode(file_get_contents(__DIR__ . '/cbl/catalog.json'), true, 512, JSON_THROW_ON_ERROR);
$seen = [];
foreach ($catalog['cards'] as $card) {
    $id = $card['uuid'];
    if (isset($seen[$id])) throw new RuntimeException("Duplicate CBL identity: $id");
    $seen[$id] = true;
    if (CardName($id) !== $card['name']) throw new RuntimeException("Missing or mismatched generated card: $id");
    $expectedAria = ($card['cost']['type'] ?? '') === 'aria' ? intval($card['cost']['value']) : -1;
    if (CardCost_aria($id) !== $expectedAria) throw new RuntimeException("Incorrect generated aria cost: $id");
    if (in_array('SONG', $card['subtypes'], true) && ($card['cost']['type'] ?? '') !== 'aria') throw new RuntimeException("Song cost was lost: $id");
}
if (count($seen) !== 178) throw new RuntimeException('Unexpected CBL catalog size');
$songs = json_decode(file_get_contents(__DIR__ . '/cbl/supplemental-songs.json'), true, 512, JSON_THROW_ON_ERROR);
foreach ($songs['cards'] as $song) {
    if (CardName($song['uuid']) !== $song['name'] || CardCost_aria($song['uuid']) !== intval($song['cost']['value'])) throw new RuntimeException('Supplemental Song metadata missing: ' . $song['name']);
}
echo 'OK: ' . count($seen) . " CBL identities available in generated dictionaries; four supplemental Songs available; generated aria costs verified.\n";
