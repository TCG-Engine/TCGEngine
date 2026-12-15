<?php
require __DIR__.'/dragapult-tests.php';
$beforeChecks = $checks;
$entries = [];
foreach (['sv06-148','me02.5-184','sv09-146','me03-073'] as $id) $entries[] = ['id'=>$id,'count'=>1];
$entries[] = ['id'=>'me02-083','count'=>1];
$entries[] = ['id'=>'mee-005','count'=>55];
verifyDragapult(PokeValidateDeck($entries) === [], 'All four Trainer printings pass deck validation');

dragapultBoard();
PokeAdd(1, 'Hand', 'sv06-148');
GetZoneObject('p1Active-0')->Energy = ['me04-086'];
verifyDragapult(!PokeCanPlayTrainer(1, 'p1Hand-0'), 'Hammer requires opposing Special Energy');
$bench = dragapultBench(2, 'me02-083');
GetZoneObject($bench)->Energy = ['mee-005','sv05-161','me04-086'];
PokeApplyAction(['type'=>'trainer','player'=>1,'source'=>'p1Hand-0']);
verifyDragapult(array_column(PokeDecisionOptions(1)['choices'], 'value') === [$bench], 'Only eligible opposing Pokémon');
dragapultAnswer($bench);
verifyDragapult(array_column(PokeDecisionOptions(1)['choices'], 'card') === ['sv05-161','me04-086'], 'Only Special Energy attachments');
dragapultAnswer('p1TempZone-1');
verifyDragapult(GetZoneObject($bench)->Energy === ['mee-005','sv05-161'] && GetZoneObject('p2Discard-0')->CardID === 'me04-086' && !PokeCount(1,'TempZone'), 'Hammer discards the selected attachment and clears previews');

foreach (['YES','NO'] as $mode) {
    dragapultBoard();
    foreach (['me02-083','sv09-120','me02-084'] as $id) PokeAdd(1,'Deck',$id);
    dragapultPlay('sv09-146');
    dragapultAnswer($mode);
    $choices = PokeDecisionOptions(1)['choices'];
    $expected = $mode === 'YES' ? ['me02-083','sv09-120'] : ['me02-084'];
    verifyDragapult(array_column($choices,'card') === $expected, 'Brock filters the chosen category');
    dragapultAnswer(implode('&', array_column($choices,'value')));
    $reveals = array_filter(PokeVar('log'), fn($e)=>$e['event']==='reveal-search');
    verifyDragapult(PokeCount(1,'Hand') === count($expected) && array_column($reveals,'card') === $expected, 'Brock reveals and takes selected cards');
}

dragapultBoard();
foreach (['me02-083','sv09-120','me02-084','me02.5-160'] as $id) PokeAdd(1,'Deck',$id);
dragapultPlay('me02.5-184');
$choices = PokeDecisionOptions(1)['choices'];
verifyDragapult(array_column($choices,'card') === ['me02-083','sv09-120'], 'Poffin filters small Basics');
dragapultAnswer(implode('&',array_column($choices,'value')));
verifyDragapult(PokeCount(1,'Bench') === 2, 'Poffin benches both Basics');

dragapultBoard();
foreach (['me02-083','mee-005','me04-086'] as $id) PokeAdd(2,'Hand',$id);
dragapultPlay('me03-073');
verifyDragapult(count(array_filter(PokeVar('log'), fn($e)=>$e['event']==='reveal-hand')) === 3, 'Swatter reveals the entire hand');
verifyDragapult(array_column(PokeDecisionOptions(1)['choices'],'card') === ['mee-005','me04-086'], 'Acting player chooses any Energy');
dragapultAnswer('p2Hand-2');
verifyDragapult(GetZoneObject('p2Deck-20')->CardID === 'me04-086' && PokeCount(2,'Hand') === 2, 'Swatter bottoms the chosen Energy');
dragapultBoard();
PokeAdd(2,'Hand','me02-083');
dragapultPlay('me03-073');
verifyDragapult(!PokeDecisionOptions(1) && PokeCount(2,'Hand') === 1, 'Swatter resolves without Energy');
echo 'PASS '.($checks-$beforeChecks)." Trainer checks\n";
