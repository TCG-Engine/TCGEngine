<?php
// The @valuenet evaluator (2026-12-21): a small MLP win-probability model, trained offline by SWUSim/DevTools/rl/value_mlp.py on self-play positions and exported
// as plain weights. Forward pass: standardise each feature, relu on every hidden layer, sigmoid on the single output. P(win) from the seat's view, over the SAME
// features the logger wrote (SWUValueFeatures, SwuValueFeatures.php). Env SWU_VALUE_MODEL = path to the model JSON. A model whose featureVersion, feature names or
// layer shapes do not fit this extractor is refused (null): the caller then plays the plain heuristic.
//   {version:'swu-value-mlp-v1', featureVersion, names[], means[], stds[], layers:[[in][out]…], biases:[[out]…]}
// A CARD-AWARE model (value_mlp_cards.py, 'swu-value-mlp-cards-v1') adds groups (= SWU_VALUE_CARD_GROUPS) and cards:{cardId:[[groupIndex,[H weights]],…]}: layers[0] holds the
// dense rows only, and each card in play (SWUValueCards) adds its group's H-vector to the first layer. A card the model never saw adds nothing.

// Which model: env SWU_VALUE_MODEL unset or empty = the SHIPPED model (two seats: SWUSim/Rl/models/value_cards_v3.php; 3-4 seats: value_cards_v1.php); 'off' = no model (the plain heuristic); anything else = that
// file (.json, or a .php file value_export_php.py wrote). A .php model is `return`ed by include, so opcache serves it from shared memory; it is marked prevalidated (every
// shape check ran at export), so only its featureVersion is compared here.
const SWU_VALUENET_DEFAULT_MODEL = __DIR__ . '/models/value_cards_v1.php';
// TWO-SEAT GAMES: a self-play brain with settled lines, 4 shortlisted moves and margin 0.05. Since 2026-12-29 v3 (same size as v2, trained on five rounds of self-play with
// stronger weight decay): 57.5% against the plain heuristic where v2 won 56.2% (12,000 paired games, both seats), most of it on decks neither brain trained on. v2 with these
// settings beat v1 with K2 / 0.10 / unsettled the same way (2026-12-28: 57.9% to 52.1%). Games with 3-4 seats were never measured and keep the older package.
// To go back to v2, change the file name below. To reproduce v1's package in a two-seat run: SWU_VALUE_MODEL=<v1 file> SWU_VALUENET_SETTLE=0 SWU_VALUENET_K=2 SWU_VALUENET_DELTA=0.10.
const SWU_VALUENET_DUEL_MODEL = __DIR__ . '/models/value_cards_v3.php';
const SWU_VALUENET_DUEL_K = 4;
const SWU_VALUENET_DUEL_DELTA = 0.05;
function _SWUValueNetDuel(): bool {
    return !function_exists('GetSeatOrderArray') || count(GetSeatOrderArray()) <= 2;
}
function SWUValueNetModel(int $seat = 0): ?array {
    static $cache = [];
    $path = strval(($seat > 0 ? getenv('SWU_VALUE_MODEL_P' . $seat) : '') ?: (getenv('SWU_VALUE_MODEL') ?: ''));
    if ($path === 'off') return null;
    if ($path === '') $path = _SWUValueNetDuel() ? SWU_VALUENET_DUEL_MODEL : SWU_VALUENET_DEFAULT_MODEL;
    if (!is_file($path)) return null;
    $k = $path . '|' . @filemtime($path) . '|' . @filesize($path);
    if (!array_key_exists($k, $cache)) {
        if (str_ends_with($path, '.php')) {
            $m = include $path;
            $pv = is_array($m) && !empty($m['prevalidated']) && ($m['featureVersion'] ?? '') === SWUValueFeatureVersion() && !empty($m['names']);
            if (!$pv) fwrite(STDERR, "[valuenet] model $path refused (not prevalidated, or featureVersion != " . SWUValueFeatureVersion() . ")\n");
            $cache[$k] = $pv ? $m : null;
            return $cache[$k];
        }
        $m = json_decode(strval(@file_get_contents($path)), true);
        $ok = is_array($m) && ($m['featureVersion'] ?? '') === SWUValueFeatureVersion() && !empty($m['names']) && is_array($m['layers'] ?? null) && is_array($m['biases'] ?? null);
        if ($ok) {
            $names = (array)$m['names']; $in = count($names);
            $ok = !array_diff($names, SWUValueFeatureNames()) && count((array)($m['means'] ?? [])) === $in && count((array)($m['stds'] ?? [])) === $in
                  && count($m['layers']) >= 1 && count($m['layers']) === count($m['biases']);
            foreach ($m['layers'] as $li => $W) {
                if (!$ok) break;
                $ok = is_array($W) && count($W) === $in && is_array($W[0] ?? null);
                if (!$ok) break;
                $out = count($W[0]);
                foreach ($W as $row) if (!is_array($row) || count($row) !== $out) { $ok = false; break; }
                $ok = $ok && count((array)$m['biases'][$li]) === $out;
                $in = $out;
            }
            $ok = $ok && $in === 1;   // the last layer ends in ONE output
        }
        if ($ok && (isset($m['cards']) || isset($m['groups']))) {   // card-aware: the groups must be this extractor's, every embedding as wide as the first hidden layer
            $ok = ($m['groups'] ?? null) === SWU_VALUE_CARD_GROUPS && is_array($m['cards'] ?? null);
            $H = count((array)$m['biases'][0]); $idx = [];
            if ($ok) foreach ($m['cards'] as $cid => $entries) {
                if (!is_array($entries)) { $ok = false; break; }
                foreach ($entries as $e) {
                    if (!is_array($e) || count($e) !== 2 || !is_int($e[0]) || $e[0] < 0 || $e[0] >= count(SWU_VALUE_CARD_GROUPS) || !is_array($e[1]) || count($e[1]) !== $H) { $ok = false; break 2; }
                    $idx[strval($cid)][$e[0]] = $e[1];
                }
            }
            if ($ok) $m['cardIdx'] = $idx;   // cardId -> groupIndex -> weights, built once
        }
        if (!$ok) fwrite(STDERR, "[valuenet] model $path refused (missing fields, featureVersion != " . SWUValueFeatureVersion() . ", or layer shapes do not chain to one output)\n");
        $cache[$k] = $ok ? $m : null;
    }
    return $cache[$k];
}

function SWUValueNetScore(array $features, array $model, ?array $cards = null): float {
    $h = [];
    foreach ($model['names'] as $i => $n) $h[$i] = (floatval($features[$n] ?? 0) - floatval($model['means'][$i])) / floatval($model['stds'][$i]);
    $nL = count($model['layers']);
    for ($l = 0; $l < $nL; $l++) {
        $W = $model['layers'][$l]; $z = $model['biases'][$l]; $nOut = count($z);
        foreach ($h as $i => $hi) {
            if ($hi == 0.0) continue;   // relu zeros and exact-mean features add nothing
            $row = $W[$i];
            for ($j = 0; $j < $nOut; $j++) $z[$j] += $hi * $row[$j];
        }
        if ($l === 0 && $cards !== null && !empty($model['cardIdx'])) {   // card-aware first layer: add each card in play's group vector
            foreach (SWU_VALUE_CARD_GROUPS as $gi => $g) {
                foreach (($cards[$g] ?? []) as $cid) {
                    $w = $model['cardIdx'][$cid][$gi] ?? null;
                    if ($w !== null) for ($j = 0; $j < $nOut; $j++) $z[$j] += $w[$j];
                }
            }
        }
        if ($l < $nL - 1) foreach ($z as $j => $v) if ($v < 0) $z[$j] = 0.0;
        $h = $z;
    }
    return 1.0 / (1.0 + exp(-floatval($h[0])));
}

// ── The @valuenet chooser (design 2026-12-21) ────────────────────────────────────────────────────────────────────────────────────────────────────
// On only for 'heuristic-<style>@valuenet', only at FREE-PLAY decisions that reach the fallback (rules, filters, the resource floor, prompts, resourcing and
// mulligans stay heuristic). The heuristic scores every candidate as today; the shortlist is its pick plus the next K-1 by score (env SWU_VALUENET_K; two seats 4, more seats 2).
// Each shortlisted candidate is applied by the sequence lookahead and its line end scored by the MLP's P(win) from this seat's view. The heuristic's pick is
// overridden only when another candidate's line beats the pick's line by at least SWU_VALUENET_DELTA (two seats 0.05, more seats 0.10: hysteresis against model noise; 0.02 lost badly on unseen decks). Keeping the
// pick leaves the heuristic's own plan untouched; an override installs the overriding line's follow-up answers as the plan.
// HAND GUARD: hand features come from the hand BEFORE the move minus the card played (SwuValueFeatures.php header), as in SWUValueChoose.
// Coverage keys, only under the variant: valuenet:chose (a decision it judged), valuenet:override, valuenet:off (no usable model or scores).
// Defaults for 3-4 seats = the first shipped package (K=2 shortlisted moves, override margin 0.10); two seats use SWU_VALUENET_DUEL_* above. Env overrides either.
const SWU_VALUENET_DEFAULT_K = 2;
const SWU_VALUENET_DEFAULT_DELTA = 0.10;
// SWU_VALUENET=off (an ops switch, not a player setting) returns the heuristic's pick untouched. Any error inside the chooser returns the heuristic's pick too, counted as
// valuenet:error: SWUBotLookahead restores the game in a finally block, so a failure here can never leave the board changed, and a live game must never stop on the model.
function SWUValueNetChoose(array $ctx, ?array $fallbackPick): ?array {
    if (getenv('SWU_VALUENET') === 'off') return $fallbackPick;
    try {
        return _SWUValueNetChooseInner($ctx, $fallbackPick);
    } catch (\Throwable $e) {
        SWUBotRecordCoverage(intval($ctx['seat'] ?? 0), 'valuenet:error');
        return $fallbackPick;
    }
}

// ── SETTLE MODE (2026-12-25; ON in two-seat games since 2026-12-28, env SWU_VALUENET_SETTLE=0 turns it off) ───────────────────────────────────────────────────────────────
// The logger records positions ONLY at free-play decisions, but a line can end anywhere: mid-regroup after a round-ending pass, at the opponent's prompt, on a finished
// game. The model never trained on those. Settle mode plays the copy on — each pending prompt answered by the plain heuristic — to the next free-play decision, so what is
// scored is the kind of position that was recorded. The cards I cannot see are re-dealt on the copy first (my deck's order; the opponent's hand and deck as one pool), so
// the leaf may read my real hand zone, draws included. A finished game scores 1 / 0 / 0.5. SWU_VALUENET_SETTLE_SAMPLES (default 3): re-deals averaged for a line that
// crosses a round. Two-seat games only. SWU_VALUENET_LEAF_STATS=1 counts where lines end (coverage keys valuenet:leaf:<move>:<where>), in either mode.
const SWU_VALUENET_SETTLE_STEPS = 24;
function _SWUValueNetSettleOn(): bool {
    return getenv('SWU_VALUENET_SETTLE') !== '0' && _SWUValueNetDuel();
}
function _SWUValueNetWinner(): int {
    $w = intval(SWUGetGameWinner());
    return $w !== 0 ? $w : intval($GLOBALS['gWinner'] ?? 0);
}
function _SWUValueNetLeafKind(int $seat): string {
    if (_SWUValueNetWinner() !== 0) return 'over';
    $p = intval(SWUBotPendingDecisionSeat()); $main = GetCurrentPhase() === 'MAIN';
    if ($p === 0) return $main ? 'main' : 'between-phases';
    return ($p === $seat ? 'my-prompt' : 'their-prompt') . ($main ? '' : '-regroup');
}
// Re-deal hidden cards by permuting CardIDs in place, so every index, UniqueID and count stays as it was. Own generator (crc32): the engine RNG is never touched.
function _SWUValueNetRedeal(int $seat, int $sample): void {
    $pool = function (array $zones, string $salt) {
        $objs = [];
        foreach ($zones as $z) foreach ($z as $o) if ($o !== null && empty($o->removed)) $objs[] = $o;
        $ids = array_map(fn($o) => strval($o->CardID), $objs);
        $key = $salt . '|' . implode(',', $ids);
        $rank = []; foreach ($ids as $i => $_) $rank[$i] = crc32(md5($key . '|' . $i));
        asort($rank); $i = 0;
        foreach (array_keys($rank) as $from) $objs[$i++]->CardID = $ids[$from];
    };
    $opp = SWUBotOpponent($seat); $salt = GetTurnNumber() . '|' . $sample;
    $pool([GetDeck($seat)], $salt . '|me');
    $pool([GetHand($opp), GetDeck($opp)], $salt . '|them');
}
// Play the copy on to the next free-play decision. true = it got there (or the game ended).
function _SWUValueNetSettle(int $seat, string $style): bool {
    $names = ['SWUBotPlan', 'SWUBotCoverage', 'SWUBotLastRule', 'SWUBotLastDecisionDisabled', 'SWUBotFallbackScores', 'SWUBotUnrecognizedDecisions', 'SWUBotLookaheadCalls',
              'SWUBotLvHoldGuard', 'SWUBotLaActionPhaseOnly', 'playerID'];
    $saved = []; foreach ($names as $n) if (array_key_exists($n, $GLOBALS)) $saved[$n] = $GLOBALS[$n];
    $GLOBALS['SWUValueNetSettling'] = true; $GLOBALS['SWUBotPlan'] = []; unset($GLOBALS['SWUBotLaActionPhaseOnly']);
    try {
        for ($i = 0; $i < SWU_VALUENET_SETTLE_STEPS; $i++) {
            if (_SWUValueNetWinner() !== 0) return true;
            $p = intval(SWUBotPendingDecisionSeat());
            if ($p === 0) { if (GetCurrentPhase() === 'MAIN') return true; $GLOBALS['SWUValueNetStuck'] = 'phase-' . GetCurrentPhase(); return false; }
            $GLOBALS['playerID'] = $p;
            $legal = SWUBotLegalActions(strval($GLOBALS['gameName'] ?? ''), $p);
            $acts = (array)($legal['actions'] ?? []);
            if (empty($acts) && ($legal['decisionType'] ?? '') === 'CUSTOM') {   // an automatic step waiting in that seat's queue: the dispatch drained only the actor's
                SWUBotMemoSuspend();
                try { (new DecisionQueueController())->ExecuteStaticMethods($p, '-'); if (function_exists('SWUFlushDeferredReplacements')) SWUFlushDeferredReplacements(); } finally { SWUBotMemoResume(); }
                continue;   // no progress ends at the step cap
            }
            if (empty($acts)) { $GLOBALS['SWUValueNetStuck'] = 'no-answers-' . strval($legal['decisionType'] ?? $legal['kind'] ?? ''); return false; }
            $a = count($acts) === 1 ? $acts[0] : (SWUBotHeuristicChoose($p === $seat ? $style : 'midrange', $acts, $legal) ?? $acts[0]);
            SWUBotMemoSuspend();
            try { $ok = _SWUBotLookaheadDispatch($p, $a); } finally { SWUBotMemoResume(); }
            if (!$ok) { $GLOBALS['SWUValueNetStuck'] = 'dispatch-mode-' . intval($a['mode'] ?? 0); return false; }
        }
        $GLOBALS['SWUValueNetStuck'] = 'step-cap-' . strval($legal['decisionType'] ?? '') . '-' . strval($legal['decisionTooltip'] ?? '');
        return false;
    } finally {
        foreach ($names as $n) { if (array_key_exists($n, $saved)) $GLOBALS[$n] = $saved[$n]; else unset($GLOBALS[$n]); }
        unset($GLOBALS['SWUValueNetSettling']);
        SWUBotMemoReset();
    }
}
// An answer that names a re-dealt card means nothing on the real board: the plan stops before it and the heuristic answers from there.
function _SWUValueNetRealPath(array $path, int $handCount): array {
    foreach ($path as $i => $st) {
        $ans = strval($st['answer'] ?? '');
        $bad = preg_match('/Deck|Temp|theirHand|\b[A-Z]{3}_\d{3}\b/i', $ans) === 1;
        if (!$bad && preg_match_all('/myHand-(\d+)/', $ans, $m)) foreach ($m[1] as $n) if (intval($n) >= $handCount) $bad = true;
        if ($bad) return array_slice($path, 0, $i);
    }
    return $path;
}

function _SWUValueNetChooseInner(array $ctx, ?array $fallbackPick): ?array {
    if (($ctx['kind'] ?? '') !== 'free-play' || $fallbackPick === null || count($ctx['actions']) < 2) return $fallbackPick;
    $seat = intval($ctx['seat']); $style = strval($ctx['style']);
    $model = SWUValueNetModel($seat);
    $scores = $GLOBALS['SWUBotFallbackScores'] ?? [];
    if ($model === null || count($scores) !== count($ctx['actions'])) { SWUBotRecordCoverage($seat, 'valuenet:off'); return $fallbackPick; }
    $duel = _SWUValueNetDuel();
    $k = max(2, min(8, intval(getenv('SWU_VALUENET_K') ?: ($duel ? SWU_VALUENET_DUEL_K : SWU_VALUENET_DEFAULT_K))));
    $dEnv = getenv('SWU_VALUENET_DELTA'); $delta = ($dEnv === false || $dEnv === '' || !is_numeric($dEnv)) ? ($duel ? SWU_VALUENET_DUEL_DELTA : SWU_VALUENET_DEFAULT_DELTA) : max(0.0, floatval($dEnv));
    $cands = array_values($ctx['actions']);
    $order = array_keys($scores);
    usort($order, fn($a, $b) => $scores[$b] <=> $scores[$a] ?: $a <=> $b);   // best heuristic score first; ties keep the candidate order (the fallback's own tie rule)
    $short = array_slice($order, 0, $k);
    $hand = SWUValueHandSnapshot($seat);   // BEFORE any lookahead — the hand guard
    $handIdx = []; $i = 0;
    foreach (GetHand($seat) as $zi => $o) { if ($o !== null && empty($o->removed)) $handIdx[$zi] = $i++; }
    $settle = _SWUValueNetSettleOn(); $stats = getenv('SWU_VALUENET_LEAF_STATS') === '1';
    $samples = max(1, min(16, intval(getenv('SWU_VALUENET_SETTLE_SAMPLES') ?: 3))); $round0 = intval(GetTurnNumber()); $handZone = count(GetHand($seat));
    $left = SWU_BOT_LOOKAHEAD_BUDGET; $lines = [];
    foreach ($short as $pos => $ci) {
        $a = $cands[$ci]; $h = $hand;
        if (SWUBotActionKind($a) === 'play') {
            $zi = intval(substr(SWUBotActionMz($a), strlen('myHand-')));
            if (isset($handIdx[$zi])) array_splice($h, $handIdx[$zi], 1);
        }
        $read = fn() => ['f' => SWUValueFeatures($seat, $h, $style)] + (isset($model['cardIdx']) ? ['c' => SWUValueCards($seat, $h)] : []);
        if ($settle) $read = function () use ($seat, $style, $model) {
            $ok = _SWUValueNetSettle($seat, $style); $w = _SWUValueNetWinner();
            if ($w !== 0) return ['win' => $w === $seat ? 1.0 : ($w < 0 ? 0.5 : 0.0), 'end' => 'over', 'round' => intval(GetTurnNumber())];
            $now = SWUValueHandSnapshot($seat);
            return ['f' => SWUValueFeatures($seat, $now, $style), 'end' => $ok ? 'main' : 'unsettled:' . strval($GLOBALS['SWUValueNetStuck'] ?? ''), 'round' => intval(GetTurnNumber())]
                   + (isset($model['cardIdx']) ? ['c' => SWUValueCards($seat, $now)] : []);
        };
        elseif ($stats) { $plain = $read; $read = fn() => $plain() + ['end' => _SWUValueNetLeafKind($seat)]; }
        $score = fn(array $r) => $r['win'] ?? SWUValueNetScore($r['f'], $model, $r['c'] ?? null);
        $share = max(1, intdiv($left, count($short) - $pos));
        $before = intval($GLOBALS['SWUBotLookaheadCalls'] ?? 0);
        if (!$settle) $line = SWUBotLookaheadBest($seat, $a, $read, $score, SWU_BOT_LOOKAHEAD_DEPTH, $share);
        else {
            $GLOBALS['SWUBotLaActionPhaseOnly'] = true;
            try {
                $line = null; $sum = 0.0;
                for ($n = 0; $n < $samples; $n++) {
                    $GLOBALS['SWUBotLookaheadPrep'] = fn() => _SWUValueNetRedeal($seat, $n);
                    $l = SWUBotLookaheadBest($seat, $a, $read, $score, SWU_BOT_LOOKAHEAD_DEPTH, $share);
                    if ($l === null) break;
                    $line ??= $l; $sum += $l['_score'];
                    if ($line['round'] === $round0) { $n++; break; }   // no regroup crossed: one deal is enough
                }
                if ($line !== null) { $line['_score'] = $sum / max(1, $n); $line['_path'] = _SWUValueNetRealPath($line['_path'], $handZone); }
            } finally { unset($GLOBALS['SWUBotLaActionPhaseOnly'], $GLOBALS['SWUBotLookaheadPrep']); }
        }
        if ($stats) {
            $kd = SWUBotActionKind($a);
            SWUBotRecordCoverage($seat, 'valuenet:leaf:' . $kd . ':' . ($line['end'] ?? 'null'));
        }
        $left -= intval($GLOBALS['SWUBotLookaheadCalls'] ?? 0) - $before;
        $lines[$pos] = $line;
    }
    SWUBotRecordCoverage($seat, 'valuenet:chose');
    $base = $lines[0] ?? null;   // the heuristic's own pick leads the shortlist
    // SWU_VALUENET_LOG=<file>: one JSON line per judged decision (diagnostic only; off unless set): what the heuristic picked, what each shortlisted line was worth to the net.
    $logPath = strval(getenv('SWU_VALUENET_LOG') ?: '');
    if ($logPath !== '') {
        $desc = fn(array $a) => ['k' => SWUBotActionKind($a), 'c' => strval($a['cardID'] ?? ''), 'mz' => strval(SWUBotActionMz($a))];
        $rec = ['seat' => $seat, 'round' => intval(GetTurnNumber()), 'n' => count($cands),
                'short' => array_map(fn($pos) => ['h' => round(floatval($scores[$short[$pos]]), 3), 'v' => isset($lines[$pos]) ? round(floatval($lines[$pos]['_score']), 4) : null, 'a' => $desc($cands[$short[$pos]])], array_keys($short))];
        @file_put_contents($logPath, json_encode($rec) . "\n", FILE_APPEND | LOCK_EX);
    }
    if ($base === null) return $fallbackPick;
    $bestPos = 0; $bestV = $base['_score'];
    foreach ($lines as $pos => $line) {
        if ($line !== null && $line['_score'] > $bestV) { $bestV = $line['_score']; $bestPos = $pos; }
    }
    // Exploration (self-play only): now and then play a random shortlisted move the brain rates within SWU_VALUENET_EXPLORE_GAP of its best. Seeded by game, seat and decision.
    $eps = floatval(getenv('SWU_VALUENET_EXPLORE_P' . $seat) ?: 0);
    $picked = false;
    if ($eps > 0) {
        $n = $GLOBALS['SWUValueNetExploreN'][$seat] = ($GLOBALS['SWUValueNetExploreN'][$seat] ?? 0) + 1;
        $roll = fn(string $w) => hexdec(substr(md5(strval(getenv('SWU_VALUE_SEED')) . "|$seat|$n|$w"), 0, 7)) / 268435456;
        if ($roll('go') < $eps) {
            $gap = floatval(getenv('SWU_VALUENET_EXPLORE_GAP') ?: 0.15);
            $near = array_keys(array_filter($lines, fn($l) => $l !== null && $l['_score'] >= $bestV - $gap));
            $bestPos = $near[(int)floor($roll('which') * count($near))]; $picked = true;
            SWUBotRecordCoverage($seat, 'valuenet:explore');
        }
    }
    if ($bestPos === 0 || (!$picked && $bestV - $base['_score'] < $delta)) return $fallbackPick;
    SWUBotRecordCoverage($seat, 'valuenet:override');
    if (!empty($lines[$bestPos]['_path'])) $GLOBALS['SWUBotPlan'][$seat] = $lines[$bestPos]['_path'];
    else unset($GLOBALS['SWUBotPlan'][$seat]);
    return $cands[$short[$bestPos]];
}
