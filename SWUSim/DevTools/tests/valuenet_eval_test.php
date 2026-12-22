<?php
// The @valuenet evaluator (SWUSim/Rl/SwuValueNet.php): a plain-PHP forward pass over the weights value_mlp.py exports (standardise, relu hidden layers, sigmoid
// output). The expected probabilities in fixtures/valuenet_tiny.json were produced by the numpy model (value_mlp.predict_mlp), so this checks PHP against the
// trainer, not against itself. The loader refuses a model whose featureVersion, feature names or layer shapes do not fit this extractor.
//   docker exec -w /var/www/html/TCGEngine otmtcge-swusim-web-server-1 php -d apc.enable_cli=1 -d xdebug.mode=off SWUSim/DevTools/tests/valuenet_eval_test.php
require __DIR__ . '/fixtures/bot_test_bootstrap.php';
include_once './SWUSim/BotHeuristic.php';

$fx = json_decode(file_get_contents(__DIR__ . '/fixtures/valuenet_tiny.json'), true);
$fx['featureVersion'] = SWUValueFeatureVersion();
$tmp = sys_get_temp_dir() . '/valuenet_test_' . getmypid() . '.json';
$n = 0;   // a fresh path per write: the model cache is keyed on path + mtime + size, and a rewrite within one second would otherwise hit it
$write = function (array $m) use ($tmp, &$n) { $f = $tmp . '.' . (++$n); file_put_contents($f, json_encode($m)); putenv("SWU_VALUE_MODEL=$f"); };
$check(!array_diff($fx['names'], SWUValueFeatureNames()), 'fixture feature names all exist in the extractor');

$write($fx);
$model = SWUValueNetModel();
$check(is_array($model), 'a well-formed MLP model loads');
$maxErr = 0.0;
foreach ($fx['cases'] as $c) {
    $features = array_combine($fx['names'], $c['x']);
    $maxErr = max($maxErr, abs(SWUValueNetScore($features, $model) - $c['p']));
}
$check($maxErr < 1e-6, "PHP forward pass equals the numpy model on all " . count($fx['cases']) . " cases (max |diff| = $maxErr)");

$bad = $fx; $bad['featureVersion'] = 'deadbeef0000'; $write($bad);
$check(SWUValueNetModel() === null, 'a model with another featureVersion is refused');
$bad = $fx; $bad['names'][0] = 'no_such_feature'; $write($bad);
$check(SWUValueNetModel() === null, 'a model naming an unknown feature is refused');
$bad = $fx; $bad['layers'][0] = array_slice($bad['layers'][0], 1); $write($bad);
$check(SWUValueNetModel() === null, 'a first layer with the wrong number of rows is refused');
$bad = $fx; $bad['biases'][1] = [0.0]; $write($bad);
$check(SWUValueNetModel() === null, 'a bias vector that does not match its layer is refused');
$bad = $fx; $bad['layers'] = [$fx['layers'][0], $fx['layers'][1]]; $bad['biases'] = [$fx['biases'][0], $fx['biases'][1]]; $write($bad);
$check(SWUValueNetModel() === null, 'a network whose last layer does not end in ONE output is refused');
putenv('SWU_VALUE_MODEL=' . $tmp . '.missing');
$check(SWUValueNetModel() === null, 'a missing model file means no model (the bot then plays the plain heuristic)');
// ── Card-aware models (value_mlp_cards.py): {…, groups, cards:{cardId:[[groupIndex,[H weights]],…]}, layers[0] = dense rows only}. The score takes the dense features AND the
// card bag (SWUValueCards). Expected values come from the numpy trainer's predict_cards.
$cx = json_decode(file_get_contents(__DIR__ . '/fixtures/valuenet_cards_tiny.json'), true);
$cx['featureVersion'] = SWUValueFeatureVersion();
$write($cx);
$cm = SWUValueNetModel();
$check(is_array($cm) && !empty($cm['cards']), 'a well-formed card-aware model loads');
$maxErr = 0.0;
foreach ($cx['cases'] as $c) {
    $maxErr = max($maxErr, abs(SWUValueNetScore(array_combine($cx['names'], $c['x']), $cm, $c['c']) - $c['p']));
}
$check($maxErr < 1e-6, "card-aware PHP forward pass equals the numpy model on all " . count($cx['cases']) . " cases (max |diff| = $maxErr)");
$check(abs(SWUValueNetScore(array_combine($cx['names'], $cx['cases'][0]['x']), $cm, $cx['cases'][0]['c']) - SWUValueNetScore(array_combine($cx['names'], $cx['cases'][0]['x']), $cm, array_map(fn() => [], $cx['cases'][0]['c']))) > 1e-9,
    'the card bag changes the score (an empty bag gives a different answer)');
$unk = $cx['cases'][0]['c']; $unk['mb'][] = 'NEVER_SEEN_CARD';
$check(abs(SWUValueNetScore(array_combine($cx['names'], $cx['cases'][0]['x']), $cm, $unk) - $cx['cases'][0]['p']) < 1e-9, 'a card the model never saw adds nothing');
$bad = $cx; $bad['groups'][0] = 'xx'; $write($bad);
$check(SWUValueNetModel() === null, 'a card-aware model whose groups differ from the extractor is refused');
$bad = $cx; $first = array_key_first($bad['cards']); $bad['cards'][$first][0][1] = [0.1]; $write($bad);
$check(SWUValueNetModel() === null, 'a card embedding of the wrong width is refused');
$bad = $cx; $bad['cards'][$first][0][0] = 99; $write($bad);
$check(SWUValueNetModel() === null, 'a card embedding naming an unknown group is refused');
// ── Shipping format (2026-12-22): the PHP model file value_export_php.py writes (opcache keeps it in shared memory, so a live request pays no JSON parse) and the DEFAULT model ──
// SWU_VALUE_MODEL unset or empty = the shipped model (SWUSim/Rl/models/value_cards_v1.php); 'off' = no model (the plain heuristic); any other value = that file (.json or .php).
$tmpPhp = $tmp . '.exported.php';
$write($cx); $jsonPath = $tmp . '.' . $n;   // the card-aware fixture, as JSON
$out = shell_exec('python3 SWUSim/DevTools/rl/value_export_php.py ' . escapeshellarg($jsonPath) . ' ' . escapeshellarg($tmpPhp) . ' 2>&1');
$check(is_file($tmpPhp), 'the exporter writes a PHP model file: ' . trim(strval($out)));
putenv("SWU_VALUE_MODEL=$tmpPhp");
$pm = SWUValueNetModel();
$check(is_array($pm) && !empty($pm['cardIdx']), 'the exported PHP model loads');
$maxErr = 0.0;
foreach ($cx['cases'] as $c) $maxErr = max($maxErr, abs(SWUValueNetScore(array_combine($cx['names'], $c['x']), $pm, $c['c']) - $c['p']));
$check($maxErr < 1e-9, "the PHP file scores exactly like the numpy model on all " . count($cx['cases']) . " cases (max |diff| = $maxErr)");
putenv('SWU_VALUE_MODEL=');   // empty = the shipped default
$def = SWUValueNetModel();
$check(is_array($def) && !empty($def['cardIdx']) && $def['featureVersion'] === SWUValueFeatureVersion(), 'the shipped default model loads and matches the extractor (retrain if the features ever change)');
$check(array_diff($def['names'], SWUValueFeatureNames()) === [] && $def['groups'] === SWU_VALUE_CARD_GROUPS, 'the shipped model names only real features and the real card groups');
$p0 = SWUValueNetScore(array_fill_keys(SWUValueFeatureNames(), 0.0), $def, array_fill_keys(SWU_VALUE_CARD_GROUPS, []));
$check($p0 > 0.0 && $p0 < 1.0, "the shipped model scores a blank position inside (0,1): $p0");
putenv('SWU_VALUE_MODEL=off');
$check(SWUValueNetModel() === null, "SWU_VALUE_MODEL=off means no model");
putenv('SWU_VALUE_MODEL=' . $tmpPhp);
$bad = file_get_contents($tmpPhp); file_put_contents($tmpPhp . '.bad.php', str_replace(SWUValueFeatureVersion(), 'deadbeef0000', $bad));
putenv('SWU_VALUE_MODEL=' . $tmpPhp . '.bad.php');
$check(SWUValueNetModel() === null, 'a PHP model with another featureVersion is refused');
@unlink($tmpPhp); @unlink($tmpPhp . '.bad.php');
// ── The chooser as shipped (2026-12-22): validated defaults, never breaks a game, ops-only kill switch ──
// Defaults are the configuration the paired A/B validated (K = 2 shortlisted moves, override margin 0.10); env still overrides them for experiments.
// SWU_VALUENET=off (an ops switch, not a player setting) returns the heuristic's pick untouched. Any error inside the chooser returns the heuristic's pick too and is counted
// as valuenet:error: a live game must never stop on the model.
$check(SWU_VALUENET_DEFAULT_K === 2 && abs(SWU_VALUENET_DEFAULT_DELTA - 0.10) < 1e-12, 'defaults: K=2, margin 0.10 (the validated configuration)');
$build(function ($b) { $b->WithGroundUnitForPlayer(1, 'SOR_095'); $b->WithCardInHandForPlayer(1, 'SOR_103'); });
putenv('SWU_VALUE_MODEL=');   // the shipped model
$GLOBALS['SWUBotCoverage'] = []; $GLOBALS['SWUBotFallbackScores'] = [0 => 1.0, 1 => 0.5];
$A = ['kind' => 'pass', 'cardID' => 'PASS', 'mode' => 100]; $B2 = ['kind' => 'play', 'cardID' => 'myHand-0!FSM!', 'mode' => 10002];
$ctx = ['kind' => 'free-play', 'seat' => 1, 'style' => 'midrange', 'actions' => [$A, $B2]];
putenv('SWU_VALUENET=off');
$r = SWUValueNetChoose($ctx, $A);
$check($r === $A && empty($GLOBALS['SWUBotCoverage'][1]), 'SWU_VALUENET=off: the heuristic pick comes back untouched and nothing is recorded');
putenv('SWU_VALUENET');
$GLOBALS['SWUBotCoverage'] = [];
$bad = $ctx; $bad['actions'] = ['not-an-action', 'neither'];   // makes the chooser throw inside
$r = SWUValueNetChoose($bad, $A);
$check($r === $A && !empty($GLOBALS['SWUBotCoverage'][1]['valuenet:error']), 'an error inside the chooser returns the heuristic pick and counts valuenet:error');
$GLOBALS['SWUBotCoverage'] = [];
putenv('SWU_VALUENET'); putenv('SWU_VALUE_MODEL=off');
$r = SWUValueNetChoose($ctx, $A);
$check($r === $A && !empty($GLOBALS['SWUBotCoverage'][1]['valuenet:off']), 'no model: the heuristic pick, counted as valuenet:off');
putenv('SWU_VALUE_MODEL=');
foreach (glob($tmp . '.*') ?: [] as $f) @unlink($f);
bot_test_finish();
