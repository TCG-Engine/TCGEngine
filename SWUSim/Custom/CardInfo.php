<?php
// Card-info panel data (hover / long-press preview). Read-only: nothing here changes game state.
// Plan: docs/superpowers/plans/2026-12-18-swusim-card-info-preview.md (Task 1).
//
// ⚠ NOT included from GameLogic.php on purpose — a new include in the engine bundle can blank every board.
// Only SWUSim/CardInfo.php (the endpoint) pulls this in, after the engine is loaded.
//
// The keyword list is EFFECTIVE, not printed: it asks the same HasKeyword_* functions the board's badges ask, so
// a keyword the unit lost (SWUKeywordSuppressed / LostAbilities) is absent and one it was granted is present.

// One line per keyword a unit can be badged with. Wording follows the reminder text printed on the cards.
function SWUKeywordGlossary(): array {
    return [
        'AMBUSH'     => ['name' => 'Ambush',     'meaning' => 'After you play this unit, it may ready and attack an enemy unit.'],
        'BOUNTY'     => ['name' => 'Bounty',     'meaning' => 'When this unit is defeated, the opponent collects its Bounty ability.'],
        'COORDINATE' => ['name' => 'Coordinate', 'meaning' => 'Has extra abilities while you control 3 or more units.'],
        'GRIT'       => ['name' => 'Grit',       'meaning' => 'This unit gets +1/+0 for each damage on it.'],
        'HIDDEN'     => ['name' => 'Hidden',     'meaning' => "This unit can't be attacked if it was played this phase."],
        'OVERWHELM'  => ['name' => 'Overwhelm',  'meaning' => "When attacking an enemy unit, deal excess damage to the opponent's base."],
        'RAID'       => ['name' => 'Raid',       'meaning' => 'This unit gets +X/+0 while attacking.'],
        'RESTORE'    => ['name' => 'Restore',    'meaning' => 'When this unit attacks, heal X damage from your base.'],
        'SABOTEUR'   => ['name' => 'Saboteur',   'meaning' => "When this unit attacks, ignore Sentinel and defeat the defender's Shields."],
        'SENTINEL'   => ['name' => 'Sentinel',   'meaning' => "Units in this arena can't attack your non-Sentinel units or your base."],
        'SHIELDED'   => ['name' => 'Shielded',   'meaning' => 'When you play this unit, give it a Shield token.'],
    ];
}

// Label + duration for a turn-effect id. A registry hit wins; anything else is humanised ("NAIA_BANISHED" →
// "Naia banished") rather than hidden, and gets NO duration — we never invent one for an effect we don't know.
function SWUEffectLabel(string $effectID, array $params = []): array {
    global $turnEffectRegistry;
    $durations = ['attack' => 'Until end of attack', 'phase' => 'Until end of phase', 'round' => 'Until end of round', 'perm' => 'Permanent'];
    $reg = (isset($turnEffectRegistry) && is_array($turnEffectRegistry)) ? ($turnEffectRegistry[$effectID] ?? null) : null;
    $tpl = is_array($reg) ? (string)($reg['label'] ?? '') : '';
    if ($tpl === '' && is_array($reg)) {   // a card-sourced stat row has no label of its own: the amount IS the explanation
        if (($reg['kind'] ?? '') === 'STAT_BUFF')   $tpl = '+{0}/+{1}';
        if (($reg['kind'] ?? '') === 'STAT_DEBUFF') $tpl = '-{0}/-{1}';
    }
    if ($tpl !== '') {
        $label = preg_replace_callback('/\{(\d+)\}/', fn($m) => (string)($params[(int)$m[1]] ?? '?'), $tpl);
        $d = $reg['duration'] ?? null;
        return ['label' => $label, 'duration' => ($d !== null && isset($durations[$d])) ? $durations[$d] : null];
    }
    $h = strtolower(trim(str_replace(['_', '-'], ' ', $effectID)));
    return ['label' => $h === '' ? $effectID : ucfirst($h), 'duration' => null];
}

function _SWUCardInfoDurationText(?string $d): ?string {
    $durations = ['attack' => 'Until end of attack', 'phase' => 'Until end of phase', 'round' => 'Until end of round', 'perm' => 'Permanent'];
    return ($d !== null && isset($durations[$d])) ? $durations[$d] : null;
}

// Does the card's OWN printed text carry this keyword (as opposed to being granted)?
function _SWUCardPrintsKeyword(string $cardID, string $name): bool {
    $t = (string)(CardText($cardID) ?? '');
    return $t !== '' && preg_match('/(^|\n)\s*' . preg_quote($name, '/') . '\b/i', $t) === 1;
}

// Everything the panel shows for one card object. $viewer is the asking seat (reserved: today every field is
// public once the endpoint has decided the object is visible).
function SWUCardInfoForObject($obj, int $viewer): array {
    $cardID = strval($obj->CardID ?? '');
    $out = [
        'cardID'   => $cardID,
        'title'    => strval(CardTitle($cardID) ?? ''),
        'text'     => strval(CardText($cardID) ?? ''),
        'keywords' => [],
        'effects'  => [],
    ];
    $parsed = SWUParsedTurnEffects($obj);

    // ── Effective keywords ────────────────────────────────────────────────────────────────────────────────────
    $glossary = SWUKeywordGlossary();
    $has = [   // KEYWORD => [present?, value|null]
        'AMBUSH' => 'HasKeyword_Ambush', 'BOUNTY' => 'HasKeyword_Bounty', 'COORDINATE' => 'HasKeyword_Coordinate',
        'GRIT' => 'HasKeyword_Grit', 'HIDDEN' => 'HasKeyword_Hidden', 'OVERWHELM' => 'HasKeyword_Overwhelm',
        'RAID' => 'HasKeyword_Raid', 'RESTORE' => 'HasKeyword_Restore', 'SABOTEUR' => 'HasKeyword_Saboteur',
        'SENTINEL' => 'HasKeyword_Sentinel', 'SHIELDED' => 'HasKeyword_Shielded',
    ];
    $valued = ['RAID' => 'GetKeyword_Raid_Value', 'RESTORE' => 'GetKeyword_Restore_Value'];
    // Keywords are a UNIT property. The engine's keyword reads dereference the controller, so a card with none
    // (a hand / discard / resource card, a leader that is not deployed) has no effective keywords to show — and
    // asking would throw. Printed text still shows; the rules text is what the player wants there.
    $isUnit = intval($obj->Controller ?? 0) > 0;
    foreach ($isUnit ? $has : [] as $kw => $fn) {
        if (!function_exists($fn) || !$fn($obj)) continue;
        $value = isset($valued[$kw]) ? (int)($valued[$kw]($obj) ?? 0) : null;
        $source = null; $duration = null;
        if (!_SWUCardPrintsKeyword($cardID, $glossary[$kw]['name'])) {
            foreach ($parsed as $e) {
                if (in_array($e['kind'], ['GRANT_KEYWORD', 'GRANT_KEYWORD_VALUE'], true) && $e['value'] === $kw) {
                    $source = $e['sourceCardID'] ?? null;
                    $duration = _SWUCardInfoDurationText($e['duration'] ?? null);   // a grant is always registry-known or @-suffixed
                    break;
                }
            }
            if ($source === null) {   // granted by an attached upgrade whose own text names the keyword
                foreach (GetUpgradesOnUnit($obj) as $up) {
                    if (_SWUCardPrintsKeyword(strval($up->CardID ?? ''), $glossary[$kw]['name'])
                        || preg_match('/gains?\s+' . preg_quote($glossary[$kw]['name'], '/') . '\b/i', (string)(CardText(strval($up->CardID ?? '')) ?? '')) === 1) { $source = strval($up->CardID); break; }
                }
            }
        }
        $out['keywords'][] = ['key' => $kw, 'name' => $glossary[$kw]['name'], 'value' => $value ?: null, 'meaning' => $glossary[$kw]['meaning'], 'source' => $source, 'duration' => $duration];
    }

    // ── Lasting effects: ONLY what the board does not already show. An attached upgrade / token is a card on the unit
    // (visible, hoverable) — not listed. A keyword grant is shown in the Keywords list with its duration — not repeated.
    // What is left is the invisible kind: stat buffs / debuffs, "loses Sentinel", "can't be attacked", "returns at regroup".
    global $turnEffectRegistry;
    foreach ($parsed as $e) {
        if (in_array($e['kind'], ['GRANT_KEYWORD', 'GRANT_KEYWORD_VALUE'], true) && isset($has[$e['value']])) continue;
        $base = $e['base'];
        $lab = SWUEffectLabel($base, $e['params'] ?? []);
        if (!isset($turnEffectRegistry[$base]) && !empty($e['sourceCardID']) && $e['sourceCardID'] === $base) {
            $lab = ['label' => strval(CardTitle($base) ?: $base), 'duration' => null];   // a card id the registry has no row for
        }
        $known = isset($turnEffectRegistry[$base]) || strpos((string)$e['raw'], '@') !== false;
        $out['effects'][] = [
            'id'       => $base,
            'label'    => $lab['label'],
            'source'   => $e['sourceCardID'] ?? null,
            'duration' => $known ? _SWUCardInfoDurationText($e['duration'] ?? null) : null,
        ];
    }
    return $out;
}
