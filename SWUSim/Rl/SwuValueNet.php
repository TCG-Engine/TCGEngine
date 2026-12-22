<?php
// The @valuenet evaluator (2026-12-21): a small MLP win-probability model, trained offline by SWUSim/DevTools/rl/value_mlp.py on self-play positions and exported
// as plain weights. Forward pass: standardise each feature, relu on every hidden layer, sigmoid on the single output. P(win) from the seat's view, over the SAME
// features the logger wrote (SWUValueFeatures, SwuValueFeatures.php). Env SWU_VALUE_MODEL = path to the model JSON. A model whose featureVersion, feature names or
// layer shapes do not fit this extractor is refused (null): the caller then plays the plain heuristic.
//   {version:'swu-value-mlp-v1', featureVersion, names[], means[], stds[], layers:[[in][out]…], biases:[[out]…]}
// A CARD-AWARE model (value_mlp_cards.py, 'swu-value-mlp-cards-v1') adds groups (= SWU_VALUE_CARD_GROUPS) and cards:{cardId:[[groupIndex,[H weights]],…]}: layers[0] holds the
// dense rows only, and each card in play (SWUValueCards) adds its group's H-vector to the first layer. A card the model never saw adds nothing.

// Which model: env SWU_VALUE_MODEL unset or empty = the SHIPPED model (SWUSim/Rl/models/value_cards_v1.php); 'off' = no model (the plain heuristic); anything else = that
// file (.json, or a .php file value_export_php.py wrote). A .php model is `return`ed by include, so opcache serves it from shared memory; it is marked prevalidated (every
// shape check ran at export), so only its featureVersion is compared here.
const SWU_VALUENET_DEFAULT_MODEL = __DIR__ . '/models/value_cards_v1.php';
function SWUValueNetModel(): ?array {
    static $cache = [];
    $path = strval(getenv('SWU_VALUE_MODEL') ?: '');
    if ($path === 'off') return null;
    if ($path === '') $path = SWU_VALUENET_DEFAULT_MODEL;
    if (!is_file($path)) return null;
    $k = $path . '|' . @filemtime($path) . '|' . @filesize($path);
    if (!array_key_exists($k, $cache)) {
        if (str_ends_with($path, '.php')) {
            $m = include $path;
            $pv = is_array($m) && !empty($m['prevalidated']) && ($m['featureVersion'] ?? '') === SWUValueFeatureVersion() && !empty($m['names']);
            if (!$pv) fwrite(STDERR, "[valuenet] model $path refused (not prevalidated, or featureVersion != " . SWUValueFeatureVersion() . ")\n");
            $cache = [$k => $pv ? $m : null];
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
        $cache = [$k => $ok ? $m : null];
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
// mulligans stay heuristic). The heuristic scores every candidate as today; the shortlist is its pick plus the next K-1 by score (env SWU_VALUENET_K, default 2).
// Each shortlisted candidate is applied by the sequence lookahead and its line end scored by the MLP's P(win) from this seat's view. The heuristic's pick is
// overridden only when another candidate's line beats the pick's line by at least SWU_VALUENET_DELTA (default 0.10: hysteresis against model noise; 0.02 lost badly on unseen decks). Keeping the
// pick leaves the heuristic's own plan untouched; an override installs the overriding line's follow-up answers as the plan.
// HAND GUARD: hand features come from the hand BEFORE the move minus the card played (SwuValueFeatures.php header), as in SWUValueChoose.
// Coverage keys, only under the variant: valuenet:chose (a decision it judged), valuenet:override, valuenet:off (no usable model or scores).
// Shipped defaults = the configuration the paired A/B validated on fresh seeds (K=2 shortlisted moves, override margin 0.10); env still overrides them for experiments.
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

function _SWUValueNetChooseInner(array $ctx, ?array $fallbackPick): ?array {
    if (($ctx['kind'] ?? '') !== 'free-play' || $fallbackPick === null || count($ctx['actions']) < 2) return $fallbackPick;
    $seat = intval($ctx['seat']); $style = strval($ctx['style']);
    $model = SWUValueNetModel();
    $scores = $GLOBALS['SWUBotFallbackScores'] ?? [];
    if ($model === null || count($scores) !== count($ctx['actions'])) { SWUBotRecordCoverage($seat, 'valuenet:off'); return $fallbackPick; }
    $k = max(2, min(8, intval(getenv('SWU_VALUENET_K') ?: SWU_VALUENET_DEFAULT_K)));
    $dEnv = getenv('SWU_VALUENET_DELTA'); $delta = ($dEnv === false || $dEnv === '' || !is_numeric($dEnv)) ? SWU_VALUENET_DEFAULT_DELTA : max(0.0, floatval($dEnv));
    $cands = array_values($ctx['actions']);
    $order = array_keys($scores);
    usort($order, fn($a, $b) => $scores[$b] <=> $scores[$a] ?: $a <=> $b);   // best heuristic score first; ties keep the candidate order (the fallback's own tie rule)
    $short = array_slice($order, 0, $k);
    $hand = SWUValueHandSnapshot($seat);   // BEFORE any lookahead — the hand guard
    $handIdx = []; $i = 0;
    foreach (GetHand($seat) as $zi => $o) { if ($o !== null && empty($o->removed)) $handIdx[$zi] = $i++; }
    $left = SWU_BOT_LOOKAHEAD_BUDGET; $lines = [];
    foreach ($short as $pos => $ci) {
        $a = $cands[$ci]; $h = $hand;
        if (SWUBotActionKind($a) === 'play') {
            $zi = intval(substr(SWUBotActionMz($a), strlen('myHand-')));
            if (isset($handIdx[$zi])) array_splice($h, $handIdx[$zi], 1);
        }
        $read = fn() => ['f' => SWUValueFeatures($seat, $h, $style)] + (isset($model['cardIdx']) ? ['c' => SWUValueCards($seat, $h)] : []);
        $score = fn(array $r) => SWUValueNetScore($r['f'], $model, $r['c'] ?? null);
        $share = max(1, intdiv($left, count($short) - $pos));
        $before = intval($GLOBALS['SWUBotLookaheadCalls'] ?? 0);
        $line = SWUBotLookaheadBest($seat, $a, $read, $score, SWU_BOT_LOOKAHEAD_DEPTH, $share);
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
    if ($bestPos === 0 || $bestV - $base['_score'] < $delta) return $fallbackPick;
    SWUBotRecordCoverage($seat, 'valuenet:override');
    if (!empty($lines[$bestPos]['_path'])) $GLOBALS['SWUBotPlan'][$seat] = $lines[$bestPos]['_path'];
    else unset($GLOBALS['SWUBotPlan'][$seat]);
    return $cands[$short[$bestPos]];
}
