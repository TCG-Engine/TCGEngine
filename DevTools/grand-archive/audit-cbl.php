<?php
// Read-only hosted audit; --apply updates the local coverage artifact only.
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require_once dirname(__DIR__) . '/../CardEditor/Database/CardAbilityRepository.php';
$catalog = json_decode(file_get_contents(__DIR__ . '/cbl/catalog.json'), true, 512, JSON_THROW_ON_ERROR);
$definitions = json_decode(file_get_contents(__DIR__ . '/cbl/abilities-core.json'), true, 512, JSON_THROW_ON_ERROR);
$songs = json_decode(file_get_contents(__DIR__ . '/cbl/abilities-songs.json'), true, 512, JSON_THROW_ON_ERROR);
$definitions['cards'] = array_merge($definitions['cards'], $songs['cards']);
$repository = OpenCardAbilityRepository('GrandArchiveSim');
$hosted = $repository->loadCardsWithRevisions('GrandArchiveSim');
$report = ['set'=>'CBL', 'auditedAt'=>gmdate('c'), 'total'=>count($catalog['cards']), 'authored'=>0, 'keywordSupported'=>0, 'cards'=>[]];
foreach ($catalog['cards'] as $card) {
    $id = $card['uuid'];
    $abilities = array_values(array_filter($hosted[$id]['abilities'] ?? [], fn($a) => trim($a['ability_code'] ?? '') !== ''));
    $authored = count($abilities) > 0;
    $report['authored'] += intval($authored);
    $status = $authored ? 'existing-authored-needs-review' : 'needs-authoring';
    if ($authored && isset($definitions['cards'][$id])) {
        $defaults = ['prereqCode'=>null, 'abilityName'=>null, 'abilityType'=>'macro', 'listenerZones'=>null, 'isImplemented'=>true];
        $expected = array_map(fn($a) => array_replace($defaults, $a), $definitions['cards'][$id]);
        $actual = array_map(fn($a) => array_replace($defaults, [
            'macroName'=>$a['macro_name'], 'abilityCode'=>$a['ability_code'],
            'prereqCode'=>$a['prereq_code'] ?? null, 'abilityName'=>$a['ability_name'] ?? null,
            'abilityType'=>$a['ability_type'] ?? 'macro', 'listenerZones'=>$a['listener_zones'] ?? null,
            'isImplemented'=>(bool)$a['is_implemented'],
        ]), $abilities);
        if ($actual !== $expected) throw new RuntimeException("Hosted definition differs from tested CBL definition: $id");
        $status = 'authored-with-focused-tests';
    }
    if(!$authored && $id === '9WQZUGyMDr' && trim($card['effect_raw'] ?? '') === 'Active Memory (While paying for a memory cost, you may sacrifice this object to pay for 1 of that cost.)') {
        $status = 'implemented-by-keyword';
        ++$report['keywordSupported'];
    }
    $report['cards'][] = ['id'=>$id, 'name'=>$card['name'], 'status'=>$status, 'text'=>$card['effect_raw'] ?? ''];
}
$report['remaining'] = $report['total'] - $report['authored'] - $report['keywordSupported'];
if (in_array('--apply', $argv, true)) {
    file_put_contents(__DIR__ . '/cbl/coverage.json', json_encode($report, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR) . "\n");
}
echo $report['authored'] . '/' . $report['total'] . ' CBL identities have authored code; ' . $report['keywordSupported'] . ' supported by generated keywords; ' . $report['remaining'] . " remain. Coverage is not a claim of exhaustive interaction testing.\n";
