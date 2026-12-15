<?php
chdir(dirname(__DIR__, 2));
require 'Core/EngineActionRunner.php';
EngineLoadRootRuntime('GrandArchiveSim');
$checks = 0;
function songAssert($ok,$message) { global $checks; if(!$ok) throw new RuntimeException($message); ++$checks; }
function songClear() { foreach([1,2] as $p) { $q = &GetDecisionQueue($p); $q=[]; } }
function songReset($seat,$id) {
    global $playerID;
    InitializeGamestate(); $playerID=$seat; SetTurnPlayer($seat); SetCurrentPhase('MAIN');
    foreach([1,2] as $p) {
        $champ=AddField($p,'H7UiwwSLS5',Owner:$p,Controller:$p);
        $champ->Subcards=['LMyKyVC2O9']; $champ->Counters['aria']=20; $champ->Damage=10;
        AddHand($p,'KSPb0OSqiu');
        for($i=0;$i<10;++$i) AddDeck($p,'ddv1au7t9m');
        SetShortcutPreferencesState($p,['holdPriority'=>true]);
    }
    AddSong($seat,$id,FaceUp:0); songClear(); $stack=&GetEffectStack(); $stack=[];
}
function songDeclare($seat,$answer) {
    global $customDQHandlers;
    $rows=array_values(array_filter(GetDecisionQueue($seat),fn($d)=>str_starts_with($d->Param,'GADeclareTarget|')));
    songAssert(count($rows)===1,'Exactly one target declaration pending');
    $parts=explode('|',$rows[0]->Param); array_shift($parts); songClear();
    $customDQHandlers['GADeclareTarget']($seat,$parts,$answer);
}
function songWindow($seat) { global $customDQHandlers; songClear(); $customDQHandlers['EffectStackOpportunity']($seat,[],'-'); }
function songResolve() { songClear(); ResolveTopOfEffectStack(); }
function songReload() {
    global $gameName;
    $gameName='ga_cbl_song_test_'.getmypid(); $dir='GrandArchiveSim/Games/'.$gameName;
    if(!is_dir($dir)) mkdir($dir,0777,true);
    try { WriteGamestate('GrandArchiveSim/'); InitializeGamestate(); ParseGamestate('GrandArchiveSim/'); }
    finally { @unlink($dir.'/Gamestate.txt'); @rmdir($dir); }
}
foreach([1,2] as $seat) {
    songReset($seat,'3TSih3nbDE');
    AddField(3-$seat,'e5o3cm9lbe',Owner:$seat,Controller:3-$seat);
    AddField(3-$seat,'fln04uv297',Owner:3-$seat,Controller:3-$seat);
    AddField(3-$seat,'on7hyo6K1I',Owner:3-$seat,Controller:3-$seat);
    songClear();
    songAssert(GAAngelRegaliaTargets($seat)===['theirField-1'],'Angel excludes shrouded and expensive regalia');
    songAssert(GASingSong($seat,'mySong-0'),'Angel sings'); songWindow($seat);
    songAssert(count(GetEffectStack())===2,'Angel Premiere is separate');
    songAssert((new DecisionQueueController())->NextDecision($seat)->Type==='MZMAYCHOOSE','Premiere targets declared before responses');
    songDeclare($seat,'theirField-1'); songReload();
    songResolve();
    songAssert(count(GetMaterial($seat))===1 && GetMaterial($seat)[0]->CardID==='e5o3cm9lbe','Stolen regalia returns to owner material');
    songAssert(count(GetMemory(3-$seat))===1 && count(GetMemory($seat))===0,'Previous controller draws memory for cost one');
    songResolve(); songAssert(GetPlayerChampion($seat)->Damage===10,'No Finale below four face-up Songs');
    foreach(['KSPb0OSqiu','PeunLtKX0J','494zcdJQbw'] as $id) AddSong($seat,$id,FaceUp:1);
    songAssert(GASingSong($seat,'mySong-0'),'Angel may be sung again'); songWindow($seat);
    songAssert(count(GetEffectStack())===1,'Repeat Angel has no Premiere');
    songResolve(); songAssert(GetPlayerChampion($seat)->Damage===6,'Finale recovers four at resolution');

    songReset($seat,'3TSih3nbDE'); AddField(3-$seat,'gyk90s0hst',Owner:3-$seat,Controller:3-$seat); songClear();
    GASingSong($seat,'mySong-0'); songWindow($seat); songDeclare($seat,'theirField-1');
    AddTurnEffect('theirField-1','SPELLSHROUD'); songResolve();
    songAssert(count(GetMaterial(3-$seat))===0,'New spell protection invalidates declared Premiere target');

    songReset($seat,'PeunLtKX0J');
    AddGraveyard($seat,'ddv1au7t9m'); AddGraveyard(3-$seat,'ddv1au7t9m'); AddGraveyard(3-$seat,'ddv1au7t9m');
    $food=AddField($seat,'tCTH0Bpfr5',Owner:$seat,Controller:$seat); AddTurnEffect('myField-1','OMNISHROUD');
    AddTurnEffect('theirField-0','OMNISHROUD'); songClear();
    songAssert(GASingSong($seat,'mySong-0'),'Parfait begins opponent declaration');
    songDeclare($seat,'theirField-0'); songWindow($seat);
    songAssert((new DecisionQueueController())->NextDecision($seat)->Type==='MZMULTICHOOSE','Premiere offers up to two graveyard targets');
    songDeclare($seat,'myGraveyard-0&theirGraveyard-0');
    songAssert(DecisionQueueController::GetVariable('pendingTargetDeclaration')!==null,'Mixed graveyards rejected');
    songDeclare($seat,'theirGraveyard-0&theirGraveyard-1'); songReload();
    // A departed target cannot be replaced by a fresh same-name card or index.
    MZMove($seat,'theirGraveyard-0','theirBanish'); DecisionQueueController::CleanupRemovedCards();
    AddGraveyard(3-$seat,'ddv1au7t9m');
    songResolve();
    songAssert(count(GetBanish(3-$seat))===2,'Remaining legal graveyard target still banished');
    songAssert(count(GetGraveyard(3-$seat))===1,'Same-name replacement is not retargeted');
    songAssert(count(GetGraveyard($seat))===1,'Other graveyard untouched');
    songResolve();
    $dq=new DecisionQueueController(); $choice=$dq->NextDecision(3-$seat);
    songAssert($choice !== null && $choice->Type==='MZCHOOSE' && $choice->Param==='theirField-1','Opponent chooses Food, despite its shroud');
    $playerID=3-$seat;
    $dq->PopDecision(3-$seat); $dq->ExecuteStaticMethods(3-$seat,'theirField-1');
    $playerID=$seat;
    songAssert(count(array_filter(GetField(3-$seat),fn($o)=>!$o->removed && $o->CardID==='tCTH0Bpfr5'))===1,'Opponent gains control of Food');
    songAssert(count(GetMemory($seat))===1,'Song controller draws into memory after transfer');
    songAssert(GetPlayerChampion($seat)->Damage===10,'No unrelated recovery');

    songReset($seat,'3TSih3nbDE');
    AddField(3-$seat,'gyk90s0hst',Owner:3-$seat,Controller:3-$seat); songClear();
    GASingSong($seat,'mySong-0'); songWindow($seat); songDeclare($seat,'theirField-1'); songResolve();
    songAssert(count(GetMaterial(3-$seat))===1 && count(GetMemory(3-$seat))===0,'Cost-zero regalia returns without memory draw');

    songReset($seat,'3TSih3nbDE');
    foreach(['KSPb0OSqiu','PeunLtKX0J','494zcdJQbw'] as $id) AddSong($seat,$id,FaceUp:1);
    GASingSong($seat,'mySong-0'); songWindow($seat);
    NegateCardActivation(3-$seat,'EffectStack-1');
    songResolve();
    songAssert(GetPlayerChampion($seat)->Damage===6,'Negating Premiere does not negate Finale; newly revealed Song counts');

    songReset($seat,'PeunLtKX0J');
    AddGraveyard($seat,'EIpkYYSP3s'); AddGraveyard($seat,'ddv1au7t9m');
    GASingSong($seat,'mySong-0'); songDeclare($seat,'theirField-0'); songWindow($seat);
    songDeclare($seat,'myGraveyard-0&myGraveyard-1'); songResolve();
    songAssert(count(GetGraveyard($seat))===0 && count(GetBanish($seat))===2,'Both graveyard targets banished; printed field shroud is inactive in graveyard');
    songResolve();
    songAssert(count(GetMemory($seat))===0,'No Food means no transfer and no draw');
    songAssert(GASingSong($seat,'mySong-0'),'Parfait can be sung again');
    songDeclare($seat,'-'); songWindow($seat);
    songAssert(count(GetEffectStack())===1,'Repeated Parfait does not repeat Premiere');
    songResolve();

    songReset($seat,'PeunLtKX0J');
    GASingSong($seat,'mySong-0'); songDeclare($seat,'-'); songWindow($seat);
    songAssert(count(GetEffectStack())===2,'Targetless Parfait still has Premiere');
    songResolve(); songResolve();
    songAssert(count(GetMemory($seat))===0 && count(GetMemory(3-$seat))===0,'Declining opponent target gives no draw');
}
echo "PASS: $checks CBL Song checks\n";
