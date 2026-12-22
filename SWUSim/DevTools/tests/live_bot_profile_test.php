<?php
// The live Arenabot plays the learned-value stack ALWAYS (2026-12-22): every game created through SWUSim/CreateGame.php stores a bot profile "heuristic-<style>@valuenet" —
// Bot Practice (the Play Style the menu sent; unknown = normal) and room bot seats (Limited bots, Twin Suns fill bots). Players cannot select it. The suffix is composed inline in
// CreateGame.php (it must not pull the bot files into game creation), so this guards the two ways that could go wrong: a style whose @valuenet profile is NOT registered would fall
// back to first-legal play, and a creation path that forgot the suffix would leave one bot on the old stack.
//   docker exec -w /var/www/html/TCGEngine otmtcge-swusim-web-server-1 php -d apc.enable_cli=1 -d xdebug.mode=off SWUSim/DevTools/tests/live_bot_profile_test.php
require __DIR__ . '/fixtures/bot_test_bootstrap.php';
include_once './SWUSim/BotHeuristic.php';
require_once './APIs/Lobbies/Classes/Player.php';
require_once './SWUSim/CreateGame.php';

$styles = ['hyperaggro', 'softaggro', 'midrange', 'softcontrol', 'hardcontrol', 'aggro', 'normal', 'control'];
foreach ($styles as $st) {
    $check(isset($GLOBALS['SWUBotChoosers']["heuristic-$st@valuenet"]), "heuristic-$st@valuenet is a registered chooser (else the bot would fall back to first-legal)");
}
$deck = file_get_contents('./SWUSim/BotFixtures/ic27-meta-2026-12/' . (glob('./SWUSim/BotFixtures/ic27-meta-2026-12/*.txt')[0] ? basename(glob('./SWUSim/BotFixtures/ic27-meta-2026-12/*.txt')[0]) : ''));
$profileFor = function (string $botStyle) use ($deck) {
    $lobby = new stdClass();
    $lobby->numPlayers = 2; $lobby->maxPlayers = 2; $lobby->format = 'botpractice'; $lobby->isPrivate = true; $lobby->botPlayers = [2]; $lobby->botStyle = $botStyle;
    $lobby->players = [new Player(1, $deck, ''), new Player(2, $deck, '')];
    $g = SWUSetupGame($lobby, []);
    $GLOBALS['gameName'] = $g;
    ParseGamestate('./SWUSim/');
    $profile = strval(DecisionQueueController::GetVariable('SWUBotProfile'));
    foreach (glob('./SWUSim/Games/' . $g . '/*') ?: [] as $f) @unlink($f);   // this test's own game folder
    @rmdir('./SWUSim/Games/' . $g);
    return $profile;
};
foreach (['midrange', 'hardcontrol', 'aggro'] as $st) {
    $p = $profileFor($st);
    $check($p === "heuristic-$st@valuenet", "Bot Practice with Play Style '$st' stores '$p'");
}
$p = $profileFor('');
$check($p === 'heuristic-normal@valuenet', "an empty Play Style means normal: '$p'");
$p = $profileFor('not-a-style');
$check($p === 'heuristic-normal@valuenet', "an unknown Play Style means normal, never first-legal: '$p'");
// Room bot seats (Limited bots, Twin Suns fill-with-bot): each bot seat stores its own SWUBotProfile_<seat>.
$roomProfile = function (string $botProfile) use ($deck) {
    $lobby = new stdClass();
    $lobby->numPlayers = 2; $lobby->maxPlayers = 2; $lobby->format = 'premier'; $lobby->isPrivate = true;
    $human = new Player(1, $deck, ''); $bot = new Player(2, $deck, ''); $bot->setBotProfile($botProfile);
    $lobby->players = [$human, $bot];
    $g = SWUSetupGame($lobby, []);
    $GLOBALS['gameName'] = $g;
    ParseGamestate('./SWUSim/');
    $profile = strval(DecisionQueueController::GetVariable('SWUBotProfile_2'));
    foreach (glob('./SWUSim/Games/' . $g . '/*') ?: [] as $f) @unlink($f);
    @rmdir('./SWUSim/Games/' . $g);
    return $profile;
};
$p = $roomProfile('limited-softcontrol');
$check($p === 'heuristic-softcontrol@valuenet', "a Limited room bot plays its deck's style on the new stack: '$p'");
$p = $roomProfile('arenabot-gamma');
$check($p === 'heuristic-normal@valuenet', "any other room bot plays Normal on the new stack: '$p'");
bot_test_finish();
