<?php
// Merge official metadata into the generator input, preserving every existing card ID.
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
ini_set('memory_limit', '512M');
$root = dirname(__DIR__, 2);
$source = json_decode(file_get_contents(__DIR__ . '/cbl/catalog.json'), true, 512, JSON_THROW_ON_ERROR);
$supplemental = json_decode(file_get_contents(__DIR__ . '/cbl/supplemental-songs.json'), true, 512, JSON_THROW_ON_ERROR);
$songIDs = ['494zcdJQbw', 'GyWSMnMM1Y', 'REWb9iR49h', 'B2M4UK3UB2'];
if (count($supplemental['cards'] ?? []) !== count($songIDs)) throw new RuntimeException('Incomplete supplemental Song catalog');
foreach ($supplemental['cards'] as $song) {
    if (!in_array($song['uuid'] ?? '', $songIDs, true) || !in_array('SONG', $song['subtypes'] ?? [], true)) throw new RuntimeException('Invalid supplemental Song');
}
$path = $root . '/GrandArchiveSim/GeneratedCode/cardArrayCache.json';
$cache = json_decode(file_get_contents($path), true, 512, JSON_THROW_ON_ERROR);
if (empty($source['cards']) || empty($cache['cardArray'])) throw new RuntimeException('Empty catalog or generator cache');
$indices = [];
foreach ($cache['cardArray'] as $i => $card) $indices[$card['uuid']] = $i;
$seen = [];
$added = 0;
$updated = 0;
foreach (array_merge($source['cards'], $supplemental['cards']) as $card) {
    $id = $card['uuid'] ?? '';
    if ($id === '' || isset($seen[$id]) || empty($card['name'])) throw new RuntimeException('Invalid or duplicate source card');
    $seen[$id] = true;
    if (!in_array($id, $songIDs, true) && !in_array('CBL', array_column(array_column($card['editions'] ?? [], 'set'), 'prefix'), true)) throw new RuntimeException('Card does not belong to CBL');
    $card['id'] = $id;
    if (isset($indices[$id])) {
        // Update reprints with their official CBL editions, keeping local extension properties.
        $index = $indices[$id];
        $merged = array_replace($cache['cardArray'][$index], $card);
        if ($merged != $cache['cardArray'][$index]) ++$updated;
        $cache['cardArray'][$index] = $merged;
    } else {
        $cache['cardArray'][] = $card;
        ++$added;
    }
}
if (!in_array('--apply', $argv, true)) {
    echo "Preview: $added new cards, $updated metadata updates. Run with --apply to import.\n";
    exit;
}
$temp = $path . '.cbl.tmp';
if (file_put_contents($temp, json_encode($cache, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR), LOCK_EX) === false || !rename($temp, $path)) throw new RuntimeException('Could not save generator input');
echo "Imported $added cards and updated $updated existing cards. Abilities are not marked implemented.\n";
echo "Regenerate with: DEVENV=true php -d memory_limit=1G zzCardCodeGenerator.php rootName=GrandArchiveSim downloadImages=0\n";
