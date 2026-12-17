<?php
// Scenarios — the ENGINE side (SWUSim/Scenarios/ holds the pure loader). Spec: docs/superpowers/specs/2026-12-15-swusim-scenarios-design.md
// A scenario game is an Arenabot game (botpractice) that records SWUScenario next to SWUCardPool. Every hook in the engine asks
// SWUScenarioActive() FIRST, so a game without a scenario never reaches any code in this file.
include_once __DIR__ . '/../Scenarios/Scenario.php';

// The scenario id this game was created with, '' for every ordinary game.
function SWUScenarioId(): string {
    $v = DecisionQueueController::GetVariable('SWUScenario');
    return is_string($v) ? $v : '';
}

function SWUScenarioActive(): bool {
    return SWUScenarioId() !== '';
}

// The loaded scenario for this game, or null (none, or its file is gone/invalid — the game then plays as an ordinary one).
function SWUScenarioCurrent(): ?array {
    $id = SWUScenarioId();
    return $id === '' ? null : SWUScenarioRead($id);   // NOT SWUScenarioLoad: no validation, no deck importer — see Scenarios/Scenario.php
}

// ── setupScenario ────────────────────────────────────────────────────────────────────────────────────────────────────
// Run ONCE by SWUSetupGame after the decks load and BEFORE the opening hands, so the cards a step takes from a deck never reach
// a hand. Steps put things into play; they do not PLAY them: no When Played, no triggers, no costs.
function SWURunScenarioSetup(): void {
    $s = SWUScenarioCurrent();
    if ($s === null) return;
    foreach ((array)($s['setupScenario'] ?? []) as $row) {
        $seat = intval($row['seat'] ?? 0);
        switch (strval($row['step'] ?? '')) {
            case 'placeUnit':    _SWUScenarioPlaceUnit($seat, strval($row['card']), strval($row['arena']), !empty($row['exhausted']), intval($row['damage'] ?? 0)); break;
            case 'addResources': _SWUScenarioAddResources($seat, intval($row['count'])); break;
            case 'damageBase':   _SWUScenarioDamageBase($seat, intval($row['amount'])); break;
            case 'addToken':     SWUCreateUnitTokens($seat, strval($row['token']), intval($row['count']), true); break;
        }
    }
}

// The first live copy of $cardID in $seat's deck, or null.
function _SWUScenarioDeckCopy(int $seat, string $cardID) {
    foreach (GetDeck($seat) as $c) {
        if (empty($c->removed) && strval($c->CardID ?? '') === $cardID) return $c;
    }
    return null;
}

function _SWUScenarioPlaceUnit(int $seat, string $cardID, string $arena, bool $exhausted, int $damage): void {
    $copy = _SWUScenarioDeckCopy($seat, $cardID);
    if ($copy !== null) $copy->Remove();   // the card is on the board now; it cannot also be drawn
    $uid = NextUniqueID();
    $status = $exhausted ? 0 : 1;
    if ($arena === 'space') AddSpaceArena($seat, CardID: $cardID, Status: $status, Owner: $seat, Damage: $damage, Controller: $seat, UniqueID: $uid);
    else                    AddGroundArena($seat, CardID: $cardID, Status: $status, Owner: $seat, Damage: $damage, Controller: $seat, UniqueID: $uid);
}

// The TOP $count cards of the deck become ready resources.
function _SWUScenarioAddResources(int $seat, int $count): void {
    foreach (GetDeck($seat) as $c) {
        if ($count <= 0) break;
        if (!empty($c->removed)) continue;
        $id = strval($c->CardID);
        $c->Remove();
        AddResources($seat, $id, 1, $seat, $seat);
        --$count;
    }
}

function _SWUScenarioDamageBase(int $seat, int $amount): void {
    $b = &GetBase($seat);
    if (!empty($b)) $b[0]->Damage = intval($b[0]->Damage ?? 0) + $amount;
}

// ── regroupScenario ──────────────────────────────────────────────────────────────────────────────────────────────────────
// Run at the start of EVERY regroup phase (RegroupPhaseStart → _SWURegroupStartRest, after the "When the regroup phase starts"
// window). Tokens go through SWUCreateUnitTokens, so token-creation reactions and the game log behave as for a card effect.
function SWURunScenarioRegroup(): void {
    $s = SWUScenarioCurrent();
    if ($s === null) return;
    foreach ((array)($s['regroupScenario'] ?? []) as $row) {
        if (strval($row['step'] ?? '') === 'addToken') SWUCreateUnitTokens(intval($row['seat']), strval($row['token']), intval($row['count']));
    }
}

// ── winScenario ──────────────────────────────────────────────────────────────────────────────────────────────────────────
// Alternate win conditions, checked STATE-BASED in the three places a game can end: SWUCheckBaseDefeatState (after base damage /
// a defeated base), the start of regroup (beside Confidence in Victory) and the end of every action (a unit that just entered play).
// They are evaluated BEFORE the ordinary base-defeat rule, so "kill your own base" gives the game to its owner. Two seats meeting
// their conditions in the same check = a DRAW (CR 6.3 spirit) — never "seat 1 by loop order".

// Is the ordinary "base at 0 remaining HP = defeated" rule switched OFF for this seat's base?
function SWUScenarioBaseDefeatSuppressed(int $seat): bool {
    $s = SWUScenarioCurrent();
    if ($s === null) return false;
    foreach ((array)($s['winScenario'] ?? []) as $row) {
        if (in_array($seat, array_map('intval', (array)($row['suppressBaseDefeat'] ?? [])), true)) return true;
    }
    return false;
}

// Damage on $seat's base, or null when it has none.
function _SWUScenarioBaseDamage(int $seat): ?array {
    $b = GetBase($seat);
    if (empty($b) || !empty($b[0]->removed)) return null;
    return ['damage' => intval($b[0]->Damage ?? 0), 'hp' => intval(SWUBaseMaxHp($b[0]->CardID))];
}

function _SWUScenarioConditionMet(array $when): bool {
    $cond = array_key_first($when);
    $c = (array)$when[$cond];
    $seat = intval($c['seat'] ?? 0);
    if ($cond === 'baseDamageAtLeast' || $cond === 'ownBaseDefeated') {
        $b = _SWUScenarioBaseDamage($seat);
        if ($b === null || $b['hp'] <= 0) return false;
        return $b['damage'] >= $b['hp'] + ($cond === 'baseDamageAtLeast' ? intval($c['overHp']) : 0);
    }
    if ($cond === 'controlsUnit') {
        foreach ([GetGroundArena($seat), GetSpaceArena($seat)] as $zone) {
            foreach ($zone as $o) {
                if (!empty($o->removed) || intval($o->Controller ?? $seat) !== $seat) continue;
                if (isset($c['card']) ? strval($o->CardID) === strval($c['card']) : intval(CardCost($o->CardID)) >= intval($c['minCost'])) return true;
            }
        }
    }
    return false;
}

// Decide the game if a scenario win condition holds. No-op when the game is already decided or has no winScenario.
function SWUScenarioCheckWin(): void {
    if (SWUGetGameWinner() !== 0) return;
    $s = SWUScenarioCurrent();
    if ($s === null || empty($s['winScenario'])) return;
    $winners = [];
    foreach ((array)$s['winScenario'] as $row) {
        if (_SWUScenarioConditionMet((array)$row['when'])) $winners[intval($row['win'])] = true;
    }
    if (count($winners) >= 2) {
        SWUDeclareGameDraw("GAMEOVER:Both players met their scenario win condition at once — the game is a draw!", 'both scenario win conditions were met');
    } elseif (count($winners) === 1) {
        $w = array_key_first($winners);
        SWUDeclareGameWinner($w, "GAMEOVER:Player {$w} wins! (scenario objective)", "P{$w} met the scenario's win condition");
    }
}

// ── the in-game objective panel ──────────────────────────────────────────────────────────────────────────────────────────
// Server-rendered into BOTH layouts (GameLayout.php / GameLayoutMobile.php, just above Last Played) so every seat and every spectator
// sees what the scenario is and how it can end. The lines come from SWUScenarioObjectiveLines — generated from the same data the
// rules run on, so the text cannot drift from the behaviour. '' for any game without a scenario, which leaves its page byte-identical.
function SWUScenarioPanelHtml(bool $open): string {
    $s = SWUScenarioCurrent();
    if ($s === null) return '';
    $e = fn($x) => htmlspecialchars((string)$x, ENT_QUOTES, 'UTF-8');
    $lis = '';
    foreach (SWUScenarioObjectiveLines($s) as $line) $lis .= '<li>' . $e($line) . '</li>';
    return '<details id="swuScenarioPanel" class="swu-scn"' . ($open ? ' open' : '') . '>'
         . '<summary class="swu-scn__head"><span class="swu-scn__kind">Scenario</span><span class="swu-scn__title">' . $e($s['title']) . '</span>' . SWUScenarioCreditHtml($s, 'swu-scn__credit') . '</summary>'
         . '<ul class="swu-scn__rules">' . $lis . '</ul></details>';
}
