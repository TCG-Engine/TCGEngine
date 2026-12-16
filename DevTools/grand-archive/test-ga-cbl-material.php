<?php
require __DIR__.'/test-ga-cbl-combat-extra.php';
$materialBefore=$checks;
foreach([1,2] as $seat) {
    foreach([false,true] as $dante) {
        spellSetup($seat);if($dante)GetPlayerChampion($seat)->CardID='4FtNBFaOJp';
        $vector=autoField($seat,'eME9D7NQsv');AddMaterial($seat,'S84TY03uxj');
        autoCheck(HasElysianAura($vector) && HasStealth($vector),'Vector has printed keywords');
        GADTRQueueEvent($vector,'BeginRecollection');
        if($dante)autoAnswer($seat,'MZCHOOSE','myMaterial-0');
        autoCheck(count(array_filter(GetField($seat),fn($o)=>!$o->removed && $o->CardID==='S84TY03uxj'))===intval($dante),'Vector materializes nonchampion with Dante');
        autoCheck(!empty($vector->Counters['cblVectorUsed'])===$dante,'Vector triggers once only when bonus enabled');
        autoCheck(!GADTRQueueEvent($vector,'BeginRecollection'),'Vector does not repeat');
    }
    foreach([false,true] as $used) foreach([false,true] as $accept) {
        spellSetup($seat);AddMaterial($seat,'S84TY03uxj');
        if($used)SetMacroGameIndex(json_encode(['Materialize'=>[$seat=>['S84TY03uxj'=>1]]]));
        $maundy=AddField($seat,'XMCDfsfiwJ',Owner:$seat,Controller:$seat);
        if(!$used) {autoAnswer($seat,'YESNO',$accept?'YES':'NO');if($accept)autoAnswer($seat,'MZCHOOSE','myMaterial-0');}
        autoCheck($maundy->Status===(!$used&&$accept?1:2),'Maundy rests only when optional ability accepted');
        autoCheck(count(array_filter(GetField($seat),fn($o)=>!$o->removed && $o->CardID==='S84TY03uxj'))===intval(!$used&&$accept),'Maundy respects game-long VelTech materialize history');
    }
    spellSetup($seat);$vector=autoField($seat,'eME9D7NQsv');AddMaterial($seat,'oqhB00zhaD');
    autoCheck(empty(GACBLMaterialChoices($seat,'nonChampion')),'Vector excludes unaffordable memory cost');
    AddMemory($seat,'ddv1au7t9m');autoCheck(count(GACBLMaterialChoices($seat,'nonChampion'))===1,'Vector permits affordable memory cost');
    AddTurnEffect($vector->GetMzID(),'NO_ABILITIES');GetPlayerChampion($seat)->CardID='4FtNBFaOJp';
    autoCheck(!GADTRQueueEvent($vector,'BeginRecollection') && empty($vector->Counters['cblVectorUsed']),'Suppression does not consume Vector trigger');
}
echo 'CBL materialization cards: '.($checks-$materialBefore)." additional checks passed.\n";
