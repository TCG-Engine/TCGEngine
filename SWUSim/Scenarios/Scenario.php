<?php
// Scenario files (SWUSim/Scenarios/*.json): loader, validator and objective text. PURE — no engine state.
// Spec: docs/superpowers/specs/2026-12-15-swusim-scenarios-design.md
//
// A scenario is an Arenabot game with fixed decks plus optional rule roots: setupScenario (once, before opening hands),
// regroupScenario (every regroup phase) and winScenario (alternate win conditions). Steps are {"step": "<name>", ...}.
// To add a kind of step, add a row to SWU_SCENARIO_STEPS and implement it in SWUSim/Custom/ScenarioRules.php.
// ⚠ NO top-level include of Custom/DeckImport.php (it pulls in the card dictionary). This file is loaded by GameLogic.php, i.e. inside
// GetNextTurn.php BEFORE that generated file's own plain `include` of GeneratedCardDictionaries.php — loading the dictionary first made
// every game page fatal with "Cannot redeclare CardTitle()" (2026-12-16). Only the VALIDATOR needs the importer; it loads it lazily,
// and the engine / objective panel read scenarios WITHOUT validating (SWUScenarioRead), so they never need it.
function _SWUScenarioNeedImporter(): void { include_once __DIR__ . '/../Custom/DeckImport.php'; }

// root => step => required fields. Seats are 1 (human) or 2 (bot).
const SWU_SCENARIO_STEPS = [
    'setupScenario' => [
        'placeUnit'    => ['seat', 'card', 'arena'],      // optional: exhausted (bool), damage (int)
        'addResources' => ['seat', 'count'],
        'damageBase'   => ['seat', 'amount'],
        'addToken'     => ['seat', 'token', 'count'],
    ],
    'regroupScenario' => [
        'addToken'     => ['seat', 'token', 'count'],
    ],
];
// winScenario entries are {win: seat, when: {<condition>: {...}}, suppressBaseDefeat?: [seats]}.
const SWU_SCENARIO_CONDITIONS = [
    'baseDamageAtLeast' => ['seat', 'overHp'],
    'ownBaseDefeated'   => ['seat'],
    'controlsUnit'      => ['seat'],   // plus exactly one of minCost | card
];
const SWU_SCENARIO_BOT_STYLES = ['hyperaggro', 'softaggro', 'midrange', 'softcontrol', 'hardcontrol'];
const SWU_SCENARIO_ARENAS = ['ground', 'space'];

function SWUScenarioDir(): string {
    // Tests may point this at a fixtures directory (Tests/Cases/scenarios/fixtures). Production never sets it.
    $d = $GLOBALS['gSWUScenarioDir'] ?? '';
    return $d !== '' ? rtrim($d, '/') : __DIR__;
}

// The scenario's data WITHOUT validating it (null: malformed id / missing / unreadable / id mismatch). For the engine and the objective
// panel, which run only on games that were validated when they were created, and which must not load the deck importer (see above).
// Cached per request, keyed by path + modification time.
function SWUScenarioRead(string $id): ?array {
    if (!preg_match('/^[a-z0-9-]+$/', $id)) return null;
    $path = SWUScenarioDir() . '/' . $id . '.json';
    if (!is_file($path)) return null;
    static $cache = [];
    $key = $path . '|' . intval(@filemtime($path));
    if (array_key_exists($key, $cache)) return $cache[$key];
    $s = json_decode((string)@file_get_contents($path), true);
    return $cache[$key] = (is_array($s) && strval($s['id'] ?? '') === $id) ? $s : null;
}

// The scenario with this id, or null (unknown, malformed id, unreadable, or INVALID). An invalid file never reaches a player: this is the
// entry point for the menu and JoinQueue. Validation resolves both decks (~0.7 ms), so the verdict is cached too.
function SWUScenarioLoad(string $id): ?array {
    $s = SWUScenarioRead($id);
    if ($s === null) return null;
    static $verdict = [];
    $key = SWUScenarioDir() . '/' . $id . '|' . md5(json_encode($s));
    if (!array_key_exists($key, $verdict)) $verdict[$key] = SWUScenarioValidate($s) === [];
    return $verdict[$key] ? $s : null;
}

// The dimmed credit beside a scenario's title ("designed by Mobyus1"): a <span class=$class> or '' when the file names no
// designer. ONE helper for the menu picker and the in-game panel so the wording and the escaping cannot drift.
function SWUScenarioCreditHtml(array $s, string $class): string {
    $d = $s['designer'] ?? null;
    if (!is_string($d) || trim($d) === '') return '';
    return '<span class="' . htmlspecialchars($class, ENT_QUOTES, 'UTF-8') . '">designed by '
         . htmlspecialchars(trim($d), ENT_QUOTES, 'UTF-8') . '</span>';
}

// [id => scenario] for every VALID file, sorted by title.
function SWUScenarioList(): array {
    $out = [];
    foreach ((array)glob(SWUScenarioDir() . '/*.json') as $f) {
        $s = SWUScenarioLoad(basename($f, '.json'));
        if ($s !== null) $out[$s['id']] = $s;
    }
    uasort($out, fn($a, $b) => strcmp(strval($a['title']), strval($b['title'])));
    return $out;
}

// card id => how many copies the seat's MAIN deck holds (leaders/base excluded), or null when the deck cannot be read.
function _SWUScenarioDeckCounts(array $deck): ?array {
    _SWUScenarioNeedImporter();
    $r = SWUResolveDeckInput(json_encode($deck));
    if (empty($r['success'])) return null;
    $counts = [];
    foreach ((array)($r['mainDeck'] ?? []) as $k => $v) {
        // mainDeck is either [cardId => count] or a flat list of ids, depending on the importer path
        if (is_int($k)) { $counts[strval($v)] = ($counts[strval($v)] ?? 0) + 1; }
        else $counts[strval($k)] = intval($v);
    }
    return $counts;
}

function _SWUScenarioReq(array $row, array $fields, string $where, array &$errs): void {
    foreach ($fields as $f) if (!array_key_exists($f, $row)) $errs[] = "$where: missing field '$f' ";
    if (isset($row['seat']) && !in_array($row['seat'], [1, 2], true)) $errs[] = "$where: seat must be 1 or 2";
    foreach (['count', 'amount', 'overHp'] as $n) {
        if (array_key_exists($n, $row) && (!is_int($row[$n]) || $row[$n] < 0 || ($n === 'count' && $row[$n] < 1))) $errs[] = "$where: $n must be a positive whole number";
    }
}

// Error strings; [] = valid.
function SWUScenarioValidate(array $s): array {
    _SWUScenarioNeedImporter();
    $errs = [];
    if (!preg_match('/^[a-z0-9-]+$/', strval($s['id'] ?? ''))) $errs[] = 'id must be lowercase letters, digits and dashes';
    if (trim(strval($s['title'] ?? '')) === '') $errs[] = 'title is required';
    if (array_key_exists('designer', $s) && (!is_string($s['designer']) || trim($s['designer']) === '')) $errs[] = 'designer must be a non-empty string';
    if (!in_array(strval($s['botStyle'] ?? ''), SWU_SCENARIO_BOT_STYLES, true)) $errs[] = 'botStyle must be one of ' . implode('|', SWU_SCENARIO_BOT_STYLES);
    if (array_key_exists('firstPlayer', $s) && !in_array($s['firstPlayer'], [1, 2, 'random'], true)) $errs[] = 'firstPlayer must be 1, 2 or "random"';

    $counts = []; $bases = []; $placed = [];
    foreach (['human' => 1, 'bot' => 2] as $side => $seat) {
        $deck = $s[$side]['deck'] ?? null;
        if (!is_array($deck)) { $errs[] = "$side.deck is required"; $counts[$seat] = null; continue; }
        $r = SWUResolveDeckInput(json_encode($deck));
        if (empty($r['success'])) { $errs[] = "$side.deck could not be loaded: " . strval($r['message'] ?? ''); $counts[$seat] = null; continue; }
        if (!empty($r['unresolved'])) $errs[] = "$side.deck has unknown card(s): " . implode(', ', array_slice($r['unresolved'], 0, 5));
        $counts[$seat] = _SWUScenarioDeckCounts($deck);
        if (is_string($r['base'] ?? null) && $r['base'] !== '') $bases[$seat] = $r['base'];
    }

    // Strict dictionary check, not SWUIsAcceptableCardID's shape fallback: a typo must fail HERE, not at game start.
    $cardOk = function ($id) { return is_string($id) && IsSWUCardID($id); };
    foreach (SWU_SCENARIO_STEPS as $root => $steps) {
        foreach ((array)($s[$root] ?? []) as $i => $row) {
            $where = "{$root}[{$i}]";
            $name = strval($row['step'] ?? '');
            if (!isset($steps[$name])) { $errs[] = "$where: unknown step '$name'"; continue; }
            _SWUScenarioReq($row, $steps[$name], $where, $errs);
            if ($name === 'damageBase' && isset($row['seat'], $row['amount'], $bases[$row['seat']]) && intval($row['amount']) >= intval(CardHp($bases[$row['seat']]))) {
                $errs[] = "$where: that much damage is lethal to seat {$row['seat']}'s base before the game starts";
            }
            if (isset($row['token']) && !$cardOk($row['token'])) $errs[] = "$where: unknown card '" . strval($row['token']) . "'";
            if ($name === 'placeUnit') {
                if (!in_array($row['arena'] ?? '', SWU_SCENARIO_ARENAS, true)) $errs[] = "$where: arena must be ground or space";
                $card = strval($row['card'] ?? '');
                if (!$cardOk($card)) $errs[] = "$where: unknown card '$card'";
                else {
                    // the card's own printed arena decides where it can stand
                    if (in_array($row['arena'] ?? '', SWU_SCENARIO_ARENAS, true) && strtolower(strval(CardArena($card))) !== $row['arena']) {
                        $errs[] = "$where: '$card' belongs in the " . strtolower(strval(CardArena($card))) . " arena, not {$row['arena']}";
                    }
                    $seat = $row['seat'] ?? 0;
                    $placed[$seat][$card] = ($placed[$seat][$card] ?? 0) + 1;
                    if (isset($counts[$seat]) && $counts[$seat] !== null) {
                        $held = $counts[$seat][$card] ?? 0;
                        if ($held < 1) $errs[] = "$where: '$card' is not in seat $seat's deck";
                        elseif ($placed[$seat][$card] > $held) $errs[] = "$where: '$card' is placed twice but seat $seat's deck holds $held";
                        elseif ($placed[$seat][$card] > 1 && CardUnique($card)) $errs[] = "$where: '$card' is unique and cannot be placed twice";
                    }
                }
            }
        }
    }
    foreach ((array)($s['winScenario'] ?? []) as $i => $row) {
        $where = "winScenario[$i]";
        if (!in_array($row['win'] ?? null, [1, 2], true)) $errs[] = "$where: win must be seat 1 or 2";
        $when = $row['when'] ?? null;
        if (!is_array($when) || count($when) !== 1) { $errs[] = "$where: when needs exactly one condition"; continue; }
        $cond = array_key_first($when);
        if (!isset(SWU_SCENARIO_CONDITIONS[$cond])) { $errs[] = "$where: unknown condition '$cond'"; continue; }
        _SWUScenarioReq((array)$when[$cond], SWU_SCENARIO_CONDITIONS[$cond], "$where.$cond", $errs);
        if ($cond === 'controlsUnit') {
            $c = (array)$when[$cond];
            if (isset($c['minCost']) === isset($c['card'])) $errs[] = "$where.controlsUnit: give exactly one of minCost | card";
            if (isset($c['card']) && !$cardOk($c['card'])) $errs[] = "$where.controlsUnit: unknown card '" . strval($c['card']) . "'";
        }
        foreach ((array)($row['suppressBaseDefeat'] ?? []) as $sd) if (!in_array($sd, [1, 2], true)) $errs[] = "$where: suppressBaseDefeat seats must be 1 or 2";
    }
    return $errs;
}

// Why a join request naming this scenario must be refused, or null. A scenario only ever rides Arenabot ('botpractice'), and an
// unknown / malformed / invalid id is REFUSED, never ignored — silently starting an ordinary game would be worse than an error.
// An empty id is "no scenario": null, so every other request is untouched.
function SWUScenarioJoinRefusal(string $scenarioId, string $format): ?string {
    if ($scenarioId === '') return null;
    if ($format !== 'botpractice') return 'Scenarios are played against Arenabot.';
    if (SWUScenarioLoad($scenarioId) === null) return 'Unknown scenario.';
    return null;
}

// What the SERVER substitutes for the client's deck / style / pool fields on a scenario join (a client cannot bring its own list):
// ['deckLink' => human deck JSON, 'deckLink2' => bot deck JSON, 'botStyle', 'firstPlayer' => 1|2|'random'], or null if unknown.
function SWUScenarioJoinInputs(string $scenarioId): ?array {
    $s = SWUScenarioLoad($scenarioId);
    if ($s === null) return null;
    return ['deckLink'    => json_encode($s['human']['deck'], JSON_UNESCAPED_SLASHES),
            'deckLink2'   => json_encode($s['bot']['deck'], JSON_UNESCAPED_SLASHES),
            'botStyle'    => strval($s['botStyle']),
            'firstPlayer' => $s['firstPlayer'] ?? 'random'];
}

function _SWUScenarioWho(int $seat): string { return $seat === 1 ? 'You' : 'The bot'; }

// One human-readable line per rule, for the in-game objective panel. Generated from the data so it cannot drift from the rules.
function SWUScenarioObjectiveLines(array $s): array {
    $lines = [];
    $suppressed = [];
    foreach ((array)($s['winScenario'] ?? []) as $row) foreach ((array)($row['suppressBaseDefeat'] ?? []) as $sd) $suppressed[intval($sd)] = true;
    if (count($suppressed) < 2) {
        $lines[] = "Defeat your opponent's base.";
        if ($suppressed) {
            $seat = intval(array_key_first($suppressed));
            $lines[0] = $seat === 2 ? "The bot's base is not defeated at 0 HP." : "Your base is not defeated at 0 HP.";
        }
    }
    foreach ((array)($s['winScenario'] ?? []) as $row) {
        $who = _SWUScenarioWho(intval($row['win']));
        $cond = array_key_first((array)$row['when']);
        $c = (array)$row['when'][$cond];
        if ($cond === 'baseDamageAtLeast') $lines[] = "$who win" . ($row['win'] === 1 ? '' : 's') . " when " . ($c['seat'] === 1 ? 'your' : "the bot's") . " base has taken " . intval($c['overHp']) . " damage beyond its HP.";
        elseif ($cond === 'ownBaseDefeated') $lines[] = "$who win" . ($row['win'] === 1 ? '' : 's') . " if " . ($c['seat'] === 1 ? 'your' : "the bot's") . " own base is defeated.";
        elseif ($cond === 'controlsUnit') $lines[] = "$who win" . ($row['win'] === 1 ? '' : 's') . " when " . ($c['seat'] === 1 ? 'you control' : 'the bot controls') . ' ' . (isset($c['minCost']) ? 'a unit costing ' . intval($c['minCost']) . ' or more.' : 'a ' . strval($c['card']) . '.');
    }
    foreach ((array)($s['regroupScenario'] ?? []) as $row) {
        if (($row['step'] ?? '') === 'addToken') $lines[] = _SWUScenarioWho(intval($row['seat'])) . ' create' . ($row['seat'] === 1 ? '' : 's') . ' ' . intval($row['count']) . ' ' . strval($row['token']) . ' token(s) each regroup phase.';
    }
    return $lines;
}
