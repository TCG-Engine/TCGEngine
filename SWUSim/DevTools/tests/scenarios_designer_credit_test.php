<?php
// Scenario designer credit — an optional "designer" string on a scenario file, shown dimmed beside the title
// ("Episode 3: Anakin vs Dooku   designed by Mobyus1") in the picker and the in-game objective panel.
//   docker exec -w /var/www/html/TCGEngine otmtcge-swusim-web-server-1 php -d xdebug.mode=off SWUSim/DevTools/tests/scenarios_designer_credit_test.php
chdir(dirname(__DIR__, 3));
require_once './SWUSim/Custom/DeckImport.php';
require_once './SWUSim/Scenarios/Scenario.php';
$fails = 0;
$check = function ($ok, $msg) use (&$fails) { echo ($ok ? 'PASS' : 'FAIL') . ": $msg\n"; if (!$ok) $fails++; };

$s = SWUScenarioLoad('ep3-anakin-vs-dooku');
$check(is_array($s) && ($s['designer'] ?? null) === 'Mobyus1', 'Episode 3 credits Mobyus1');
$check(is_array($s) && SWUScenarioValidate($s) === [], 'the credited scenario still validates clean');

// The field is optional, and must be a plain non-empty string when present.
$x = $s; unset($x['designer']);
$check(SWUScenarioValidate($x) === [], 'a scenario with NO designer is valid');
foreach ([['designer', 123, 'a number'], ['designer', ['Mobyus1'], 'a list'], ['designer', '   ', 'blank text']] as [$k, $v, $what]) {
    $x = $s; $x[$k] = $v;
    $errs = SWUScenarioValidate($x);
    $check(count(array_filter($errs, fn($e) => stripos($e, 'designer') !== false)) > 0, "rejected: designer as $what");
}

// The credit line markup (one helper, used by the picker and the panel).
$check(function_exists('SWUScenarioCreditHtml'), 'SWUScenarioCreditHtml exists');
if (function_exists('SWUScenarioCreditHtml')) {
    $h = SWUScenarioCreditHtml($s, 'pc__credit');
    $check(strpos($h, 'designed by Mobyus1') !== false && strpos($h, 'pc__credit') !== false, 'credit line reads "designed by Mobyus1" with its class');
    $y = $s; $y['designer'] = '<b>x</b> & "y"';
    $check(strpos(SWUScenarioCreditHtml($y, 'pc__credit'), '<b>') === false, 'the credit is HTML-escaped');
    $z = $s; unset($z['designer']);
    $check(SWUScenarioCreditHtml($z, 'pc__credit') === '', 'no designer → no markup at all');
}
echo $fails ? "\n$fails FAILED\n" : "\nALL PASS\n";
exit($fails ? 1 : 0);
