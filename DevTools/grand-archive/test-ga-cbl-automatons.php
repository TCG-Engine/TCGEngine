<?php
chdir(dirname(__DIR__,2));
require 'Core/EngineActionRunner.php';EngineLoadRootRuntime('GrandArchiveSim');
$checks=0;
function autoCheck($ok,$label){global $checks;if(!$ok)throw new RuntimeException($label);++$checks;}
function autoClear(){foreach([1,2] as $p){$q=&GetDecisionQueue($p);$q=[];}$s=&GetEffectStack();$s=[];}
function autoReset($seat){global $playerID;InitializeGamestate();$playerID=$seat;SetTurnPlayer($seat);SetCurrentPhase('MAIN');foreach([1,2] as $p)AddField($p,'sPBk7xPbXw',Owner:$p,Controller:$p,Subcards:['LMyKyVC2O9','tafqldAGRF','pNiyaGlIe7']);autoClear();for($i=0;$i<12;++$i)AddDeck($seat,'ddv1au7t9m');}
function autoAnswer($seat,$type,$answer){global $playerID;$oldPlayer=$playerID;$playerID=$seat;$dq=new DecisionQueueController();$next=$dq->NextDecision($seat);autoCheck(($next->Type??'')===$type,'Expected '.$type.' got '.($next->Type??'none'));$dq->PopDecision($seat);$dq->ExecuteStaticMethods($seat,$answer);$playerID=$oldPlayer;}
function autoField($seat,$id){$o=AddField($seat,$id,Owner:$seat,Controller:$seat);autoClear();return $o;}
function autoLink($seat,$id,$host){$p=autoField($seat,$id);CreateAllyLink($seat,$p->GetMzID(),$host->GetMzID());return $p;}
function autoLive($zone){return count(array_filter($zone,fn($o)=>!$o->removed));}
foreach([1,2] as $seat){
    autoReset($seat);$seq=autoField($seat,'ZXhKVGYdJs');$bot=autoField($seat,'dmODHttWk6');
    $human=autoField($seat,'BoQUtdry1C');$enemy=autoField(3-$seat,'BoQUtdry1C');$enemyBot=autoField(3-$seat,'dmODHttWk6');
    autoCheck(HasSpellshroud($seq),'Contrapasso printed Spellshroud');
    $state=json_decode(GetMacroGameIndex(),true)?:[];$state['cblCascade'][(string)$seq->UniqueID]=98;SetMacroGameIndex(json_encode($state));
    DecisionQueueController::StoreVariable('ResolvingEffectStack','YES');GADTRQueueEvent($seq,'BeginRecollection');
    autoCheck(count(GetEffectStack())===2,'Contrapasso counts controlled Program and Automaton once each');
    autoCheck(array_column(array_map(fn($x)=>$x->Counters,GetEffectStack()),'cblCascadeStep')===['99','100'],'Cascade chosen when triggered');
    DecisionQueueController::ClearVariable('ResolvingEffectStack');ResolveTopOfEffectStack();
    autoCheck(FindFieldMzByUniqueID($seq->UniqueID)==='','Contrapasso sacrifices itself at 100');
    autoCheck(FindFieldMzByUniqueID($human->UniqueID)==='' && FindFieldMzByUniqueID($enemy->UniqueID)==='','Contrapasso destroys both players non-Automatons');
    autoCheck(!$bot->removed && !$enemyBot->removed,'Contrapasso spares Automatons');
    autoClear();$new=autoField(3-$seat,'BoQUtdry1C');$newBot=autoField($seat,'dmODHttWk6');
    autoCheck(GetCounterCount($new,'debuff')===2 && GetCounterCount($newBot,'debuff')===0,'Permanent entry effect works after source leaves on both boards');
    autoReset($seat);$seq=autoField($seat,'ZXhKVGYdJs');DecisionQueueController::StoreVariable('ResolvingEffectStack','YES');
    GADTRQueueEvent($seq,'BeginRecollection');GetEffectStack()[0]->Remove();autoClear();GADTRQueueEvent($seq,'BeginRecollection');
    autoCheck(GetEffectStack()[0]->Counters['cblCascadeStep']==='2','Negating cascade still advances history');
    AddTurnEffect($seq->GetMzID(),'NO_ABILITIES');autoClear();GADTRQueueEvent($seq,'BeginRecollection');autoCheck(count(GetEffectStack())===0,'Suppressed Contrapasso cannot cascade');
    autoReset($seat);$seq=autoField($seat,'ZXhKVGYdJs');GetPlayerChampion($seat)->CardID='H7UiwwSLS5';GADTRQueueEvent($seq,'BeginRecollection');autoCheck(count(GetEffectStack())===0,'Contrapasso requires Beatrice Bonus');

    autoReset($seat);$ciri=autoField($seat,'IuYNGBL2vQ');$cell=autoField($seat,'qzzadf9q1v');$opCell=autoField(3-$seat,'qzzadf9q1v');
    autoCheck(HasActiveMemory($cell) && !HasActiveMemory($opCell),'Ciriatto grants active memory only to controlled Powercells');
    autoCheck(!HasActiveMemory($ciri),'Ciriatto does not grant active memory to itself');
    autoCheck(HasStealth($ciri),'Ciriatto Enter grants stealth');AddTurnEffect($ciri->GetMzID(),'NO_ABILITIES');autoCheck(!HasActiveMemory($cell),'Suppression disables Ciriatto grant');

    foreach(['N06C45Dgbp','OOVu373gch','on7hyo6K1I'] as $id){
        autoReset($seat);$mat=AddMaterial($seat,$id);AddMemory($seat,'ddv1au7t9m');AddMemory($seat,'ddv1au7t9m');AddGraveyard($seat,'fiY2DzPLw6');
        autoCheck(CardMemoryCost($mat)===1,'Beatrice reduces Cognoid materialization cost by one');
        autoCheck(CountAvailableMaterializeMemoryPayments($seat,'myMaterial-0')===0,'Cognoid cannot pay memory or floating memory');
        $active=autoField($seat,'fiY2DzPLw6');autoCheck(CountAvailableMaterializeMemoryPayments($seat,'myMaterial-0')===1,'Cognoid counts active memory');
        autoCheck(QueueMaterializePayment($seat,'myMaterial-0',1),'Cognoid queues active-only payment');
        autoAnswer($seat,'MZMULTICHOOSE',$active->GetMzID());
        if($id==='N06C45Dgbp')for($i=0;$i<2;++$i){$refs=ZoneSearch('myHand');autoAnswer($seat,'MZCHOOSE',$refs[0]);}
        autoCheck(autoLive(GetMemory($seat))===2,'Cognoid never spends random memory');
        autoCheck(FindFieldMzByUniqueID($active->UniqueID)==='','Cognoid sacrifices active memory');
        autoCheck(count(array_filter(GetField($seat),fn($o)=>!$o->removed && $o->CardID===$id))===1,'Cognoid materializes after payment');
    }
    autoReset($seat);$slime=autoField($seat,'caLUApuvNt');$base=ObjectCurrentPower($slime);autoLink($seat,'L3BdN3gCiF',$slime);autoCheck(ObjectCurrentPower($slime)===$base+2,'Construct Slime linked class bonus');
    autoReset($seat);$droid=autoField($seat,'dfC7hMaT9n');AddGraveyard($seat,'fiY2DzPLw6');autoLink($seat,'L3BdN3gCiF',$droid);autoAnswer($seat,'MZMAYCHOOSE','myGraveyard-0');
    autoCheck(autoLive(GetHand($seat))===1 && GetCounterCount($droid,'buff')===1,'Hydrocycler link draws and buffs after banish');
    autoReset($seat);$droid=autoField($seat,'ECuPTFSS1X');$deck=&GetDeck($seat);$deck=[];AddDeck($seat,'LMyKyVC2O9');AddDeck($seat,'fiY2DzPLw6');AddDeck($seat,'ddv1au7t9m');autoLink($seat,'L3BdN3gCiF',$droid);
    autoCheck(autoLive(GetHand($seat))===0 && autoLive(GetGraveyard($seat))===1 && GetGraveyard($seat)[0]->CardID==='fiY2DzPLw6','Hydrofilter scavenges floating directly to graveyard');
    autoCheck(autoLive(GetDeck($seat))===2,'Hydrofilter preserves unexamined cards and misses');
    autoReset($seat);$mal=autoField($seat,'Q4qwgYZ4eg');autoLink($seat,'L3BdN3gCiF',$mal);autoLink($seat,'L3BdN3gCiF',$mal);
    autoCheck(GetAttackMultistrike($mal->GetMzID(),$seat)===2,'Malacoda multistrike counts each linked Program');DoAllyDestroyed($seat,$mal->GetMzID());
    autoCheck(count(array_filter(GetField($seat),fn($o)=>!$o->removed && $o->CardID==='dmODHttWk6'))===2,'Malacoda remembers links for death summons');
    autoReset($seat);$ram=autoField($seat,'IjCUaDr9hF');DoSacrificeFighter($seat,$ram->GetMzID());autoCheck(autoLive(GetMemory($seat))===1,'RAM Droid death draws into memory');
    autoReset($seat);$over=autoField($seat,'yEJDXq2vY1');autoLink($seat,'L3BdN3gCiF',$over);OnAttackTrigger($seat,$over->GetMzID());$tokens=array_values(array_filter(GetField($seat),fn($o)=>!$o->removed && $o->CardID==='dmODHttWk6'));autoCheck(count($tokens)===1 && $tokens[0]->Status===1,'Overseer summons rested Servitor per link');
    autoReset($seat);$crawler=autoField($seat,'mo8Invdjpe');autoLink($seat,'L3BdN3gCiF',$crawler);OnDealDamage(3-$seat,'ddv1au7t9m',$crawler->GetMzID(),2);autoCheck($crawler->Damage===1,'Windshield prevents one damage');
    DealUnpreventableDamage(3-$seat,'ddv1au7t9m',$crawler->GetMzID(),1);autoCheck($crawler->Damage===2,'Unpreventable damage bypasses Windshield');
    autoReset($seat);AddHand($seat,'OOVu373gch');GACBLDeploy($seat,'myHand-0');autoCheck(count(array_filter(GetField($seat),fn($o)=>!$o->removed && $o->CardID==='qzzadf9q1v'))===0,'Deploy suppresses Enter abilities');
}
foreach([1,2] as $seat){
    autoReset($seat);$sting=autoField($seat,'01YEKMfWSO');AddGraveyard($seat,'LMyKyVC2O9');GADTRPhaseEvents($seat,'BeginRecollection');autoAnswer($seat,'MZMAYCHOOSE','myGraveyard-0');autoCheck(GetCounterCount($sting,'buff')===1,'Sting recollection banishes fire for buff');
    autoReset($seat);$stratum=autoField($seat,'k4jpIuEvRb');$base=GetCounterCount($stratum,'durability');$cell=autoField($seat,'qzzadf9q1v');GADTRPhaseEvents($seat,'BeginEnd');autoAnswer($seat,'MZMAYCHOOSE',$cell->GetMzID());autoCheck(GetCounterCount($stratum,'durability')===$base+3,'Stratum sacrifices Powercell for durability');
    $stratum->Counters['durability']=8;GADTRPhaseEvents($seat,'BeginRecollection');autoCheck(autoLive(GetMemory($seat))===0,'Stratum needs nine durability');$stratum->Counters['durability']=9;GADTRPhaseEvents($seat,'BeginRecollection');autoCheck(autoLive(GetMemory($seat))===1,'Stratum draws at nine durability');
    autoReset($seat);$incin=autoField($seat,'FM1QqhQVFB');AddGraveyard($seat,'LMyKyVC2O9');AddGraveyard($seat,'LMyKyVC2O9');DoAllyDestroyed($seat,$incin->GetMzID());autoAnswer($seat,'MZMULTICHOOSE','myGraveyard-0&myGraveyard-1');autoCheck(autoLive(GetMemory($seat))===1 && autoLive(GetBanish($seat))===2,'Incinerator banishes two other fire cards');
    autoReset($seat);$incin=autoField($seat,'FM1QqhQVFB');AddGraveyard($seat,'LMyKyVC2O9');DoAllyDestroyed($seat,$incin->GetMzID());autoCheck(autoLive(GetMemory($seat))===0 && empty(GetDecisionQueue($seat)),'Incinerator cannot use itself as second fire card');
    autoReset($seat);$host=autoField($seat,'dmODHttWk6');autoLink($seat,'L3BdN3gCiF',$host);AddHand($seat,'oTPhCI18OS');AddHand($seat,'ddv1au7t9m');AddHand($seat,'ddv1au7t9m');
    autoCheck(ActionMap('myHand-0')==='PLAY','Parallelization activation starts');autoAnswer($seat,'MZCHOOSE','myField-0');
    for($i=0;$i<2;++$i){$refs=ZoneSearch('myHand');autoAnswer($seat,'MZCHOOSE',$refs[0]);}
    $champ=GetPlayerChampion($seat);OnDealDamage(3-$seat,'ddv1au7t9m',$champ->GetMzID(),2);autoCheck($champ->Damage===0,'Barrier prevents first two of pool');OnDealDamage(3-$seat,'ddv1au7t9m',$champ->GetMzID(),2);autoCheck($champ->Damage===1,'Barrier counts Program and uses remaining point');
    autoReset($seat);$rev=autoField($seat,'on7hyo6K1I');GetPlayerChampion($seat)->Damage=5;OnAttackTrigger($seat,$rev->GetMzID());autoCheck(GetPlayerChampion($seat)->Damage===2,'Revitalizer attack recovers three');
    autoReset($seat);$seq=autoField($seat,'ZXhKVGYdJs');GACBLContrapasso($seat,$seq->UniqueID,99);autoCheck(!$seq->removed,'Cascade 99 does not wipe');
    GACBLContrapasso($seat,$seq->UniqueID,100);$newSeq=autoField($seat,'ZXhKVGYdJs');autoCheck(GACBLCascadeStep($newSeq)===1,'New Contrapasso identity starts at one');
    GACBLContrapasso($seat,$newSeq->UniqueID,100);$human=autoField($seat,'BoQUtdry1C');autoCheck(GetCounterCount($human,'debuff')===4,'Independent permanent Contrapasso effects stack');
    autoReset($seat);$mat=AddMaterial($seat,'OOVu373gch');$hydroid=autoField($seat,'fiY2DzPLw6');AddMemory($seat,'ddv1au7t9m');QueueMaterializePayment($seat,'myMaterial-0',1);
    autoAnswer($seat,'MZMULTICHOOSE','myMemory-0');autoCheck(!$mat->removed && !$hydroid->removed && autoLive(GetMemory($seat))===1,'Invalid Cognoid payment cannot fall through');
    autoAnswer($seat,'MZMULTICHOOSE',$hydroid->GetMzID());autoCheck($mat->removed,'Valid replacement active payment completes materialization');
}
foreach([1,2] as $seat)foreach([$seat,3-$seat] as $owner){
    autoReset($seat);for($i=0;$i<5;++$i)AddDeck(3-$seat,'ddv1au7t9m');$host=autoField($owner,'dfC7hMaT9n');AddGraveyard($owner,'fiY2DzPLw6');
    AddHand($seat,'L3BdN3gCiF');for($i=0;$i<4;++$i)AddHand($seat,'ddv1au7t9m');autoCheck(ActionMap('myHand-0')==='PLAY','Real Hydrocycler link activation');autoAnswer($seat,'MZCHOOSE',$host->GetMzID());
    for($i=0;$i<CardCost_reserve('L3BdN3gCiF');++$i){$refs=ZoneSearch('myHand');autoAnswer($seat,'MZCHOOSE',$refs[0]);}
    autoAnswer($owner,'MZMAYCHOOSE','myGraveyard-0');autoCheck(GetCounterCount($host,'buff')===1,'Real Program resolution triggers Hydrocycler once for host controller');
    autoCheck(autoLive(GetBanish($owner))===1,'Link trigger spends host controller graveyard');
}
echo "CBL Automatons: $checks checks passed\n";
