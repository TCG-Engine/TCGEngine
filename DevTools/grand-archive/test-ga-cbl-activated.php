<?php
require __DIR__.'/test-ga-cbl-elemental.php';
$activatedBefore=$checks;
foreach([1,2] as $seat) {
    foreach([0,1,4,5] as $songs) {
        spellSetup($seat);for($i=0;$i<$songs;++$i)AddSong($seat,'REWb9iR49h',FaceUp:1);
        AddSong($seat,'REWb9iR49h',FaceUp:0);$source=autoField($seat,'0jgcHR7wFp');$source->Status=1;$cost=max(0,4-$songs);
        autoCheck(GACBLHalfAngelCost($seat,$source->GetMzID())===$cost,'Echo counts face-up songs and clamps cost');
        if($cost>0)autoCheck(!CanActivateAbility($seat,$source->GetMzID(),0),'Echo cannot activate without affordable reserve');
        for($i=0;$i<$cost;++$i)AddHand($seat,'ddv1au7t9m');
        autoCheck(CanActivateAbility($seat,$source->GetMzID(),0),'Echo works rested with affordable reserve');
        ActivateAbility($seat,$source->GetMzID(),0);
        autoCheck(in_array('0jgcHR7wFp',utilityIDs(GetBanish($seat)),true),'Echo banishes as activation cost');
        for($i=0;$i<$cost;++$i)autoAnswer($seat,'MZCHOOSE',pairLiveHand()[0]);
        autoCheck(autoLive(GetMemory($seat))===$cost+1,'Echo pays discounted cost and draws memory');
    }
    spellSetup($seat);$source=autoField($seat,'CykXeNguVH');$source->Status=1;ActivateAbility($seat,$source->GetMzID(),0);
    autoCheck(in_array('CykXeNguVH',utilityIDs(GetBanish($seat)),true),'Incinerator banishes before draw/discard');
    autoAnswer($seat,'MZCHOOSE','myHand-0');autoCheck(autoLive(GetHand($seat))===0 && autoLive(GetGraveyard($seat))===1,'Incinerator draws then discards');
    foreach([false,true] as $music) {
        spellSetup($seat);if($music)SetMacroTurnIndex(json_encode(['CardActivated'=>[$seat=>['Q0WjUaH9Gs'=>1]]]));
        $source=AddField($seat,'Ttol9EPJyO',Owner:$seat,Controller:$seat);$base=CardPower($source->CardID);
        autoCheck(ObjectCurrentPower($source)===$base+2,'Twirling gets enter power');
        $cost=$music?1:4;autoCheck(GACBLTwirlingCost($seat,$source->GetMzID())===$cost,'Twirling discount uses turn activation history');
        StoreCombatAttackerState($source->GetMzID(),$seat);StoreCombatTargetState(FindChampionMZ(3-$seat),$seat);
        autoCheck(GetRetaliatorOptions($seat)===null,'Twirling attacks cannot be retaliated');ClearCombatAttackerState();
        for($i=0;$i<$cost;++$i)AddHand($seat,'ddv1au7t9m');
        ActivateAbility($seat,$source->GetMzID(),0);autoCheck($source->Status===2,'Twirling return has no rest cost');
        for($i=0;$i<$cost;++$i)autoAnswer($seat,'MZCHOOSE',pairLiveHand()[0]);
        autoCheck(in_array('Ttol9EPJyO',utilityIDs(GetHand($seat)),true),'Twirling returns to hand after payment');
        autoCheck(autoLive(GetMemory($seat))===$cost,'Twirling pays exact reserve cost');
    }
}
echo 'CBL activated utility: '.($checks-$activatedBefore)." additional checks passed.\n";
