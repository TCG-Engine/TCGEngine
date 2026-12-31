<?php
require __DIR__.'/test-ga-cbl-delayed.php';
$phaseBefore=$checks;
foreach([1,2] as $seat) {
    foreach(['aLsD1Newpr','dsQZwRFJpk','XN2CZkg8X9'] as $id) {
        spellSetup($seat);$champ=GetPlayerChampion($seat);$champ->CardID=$id;$champ->Subcards=[];
        $GLOBALS['enterAbilities'][$id.':0']($seat);autoCheck(autoLive(GetHand($seat))===7,'Dissonant Spirit draws seven');
        AddHand(3-$seat,'ddv1au7t9m');AddMemory(3-$seat,'k7Lc23hZnf');
        $opponent=GetPlayerChampion(3-$seat);$opponent->CardID='XN2CZkg8X9';
        GACBLDissonanceMain();autoAnswer($seat,'MZCHOOSE','myHand-0');
        autoAnswer(3-$seat,'MZCHOOSE','myMemory-0');
        autoCheck(autoLive(GetHand($seat))===6 && autoLive(GetMemory(3-$seat))===0,'Dissonance handles both player choices');
        autoCheck(autoLive(GetDeck(3-$seat))===1,'Dissonance bottoms opponent memory into own deck');
        GACBLDissonanceMain();autoCheck(empty(GetDecisionQueue($seat)) && empty(GetDecisionQueue(3-$seat)),'Dissonance triggers once despite two spirits');
    }
    foreach([true,false] as $own) foreach([0,2,4] as $hand) {
        spellSetup($seat);$sundae=autoField($seat,'rrodlchsYF');$sundae->Owner=$own?$seat:3-$seat;
        for($i=0;$i<$hand;++$i)AddHand($seat,'ddv1au7t9m');
        GADTRQueueEvent($sundae,'BeginEnd');
        if(!$own && $hand>0)autoAnswer($seat,'MZMULTICHOOSE',implode('&',array_map(fn($i)=>'myHand-'.$i,range(0,min(3,$hand)-1))));
        autoCheck(($sundae->removed??false)===!$own,'Sundae sacrifices only when not owned');
        autoCheck(autoLive(GetMemory($seat))===($own?0:min(3,$hand)),'Sundae moves three or as many as possible into memory');
    }
    foreach([2,5,6,8,9,11,12] as $total) {
        spellSetup($seat);for($i=0;$i<4;++$i)AddDeck(3-$seat,'ddv1au7t9m');
        GACBLMireRoll($seat,3-$seat,$total);
        autoCheck(autoLive(GetHand(3-$seat))===intval($total<=5),'Mire low roll draws for owner');
        autoCheck(autoLive(GetHand($seat))===($total===12?2:($total>=9?1:0)),'Mire high roll draws for end player');
    }
    foreach([false,true] as $accept) {
        spellSetup($seat);$mire=autoField(3-$seat,'mQXhzhZkz5');AddHand($seat,'ddv1au7t9m');
        GACBLMireEnd($seat);autoAnswer($seat,'YESNO',$accept?'YES':'NO');
        if($accept)autoAnswer($seat,'MZCHOOSE','myHand-0');
        autoCheck(autoLive(GetMemory($seat))===intval($accept),'Mire optional reserve paid by end player');
    }
}
echo 'CBL phase triggers: '.($checks-$phaseBefore)." additional checks passed.\n";
