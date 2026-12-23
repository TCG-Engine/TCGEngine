<?php
// Legal-action heuristics use only this bot's hand and public board information.
function GameBotControllerMode(){return GetBotControllerPlayers()?'bot':'';}
function GetBotControllerPlayers(){return array_values(array_filter(array_map('intval',array_keys(FaBGetState()['botProfiles']??[])),fn($p)=>FaBSeatIsLive($p)));}
function BotControllerPendingPlayerForClient(){
    if(intval(GetWinner()))return 0;
    $bots=GetBotControllerPlayers();
    foreach(FaBLiveSeats() as $p)if(GetDecisionQueue($p))return in_array($p,$bots,true)?$p:0;
    $p=intval(GetPriorityPlayer());return in_array($p,$bots,true)?$p:0;
}
function FaBBotKeepValue(object $o,int $p): float {
    if(FaBIsMaxxBot($p))return FaBMaxxKeepValue($o,$p);
    if(FaBIsUzuriBot($p))return FaBUzuriKeepValue($o,$p);
    if(FaBIsArakniBot($p))return FaBArakniKeepValue($o,$p);
    if(FaBIsDromaiBot($p))return FaBDromaiKeepValue($o,$p);
    if(FaBIsLexiBot($p))return FaBLexiKeepValue($o,$p);
    if(FaBIsPrismBot($p))return FaBPrismKeepValue($o,$p);
    if(FaBIsLeviaBot($p))return FaBLeviaKeepValue($o,$p);
    if(FaBIsBoltynBot($p))return FaBBoltynKeepValue($o,$p);
    if(FaBIsIraBot($p))return FaBIraKeepValue($o,$p);
    if(FaBIsProfessorBot($p))return FaBProfessorKeepValue($o,$p);
    $v=floatval(CardPower($o->CardID))-floatval(CardCost($o->CardID));
    if(FaBPrintedKeywordIsActive($o->CardID,'Go again'))$v+=2;
    if($o->CardID==='art_of_war_yellow')$v+=4;
    if($o->CardID==='ancestral_empowerment_red')$v+=3;
    if(intval(CardPitch($o->CardID))===3)$v+=1;
    return $v;
}
function FaBBotChoice(int $p,object $d): ?string {
    if(FaBIsMaxxBot($p)){$answer=FaBMaxxChoice($p,$d);if($answer!==null)return $answer;}
    if(FaBIsUzuriBot($p)){$answer=FaBUzuriChoice($p,$d);if($answer!==null)return $answer;}
    if(FaBIsArakniBot($p)){$answer=FaBArakniChoice($p,$d);if($answer!==null)return $answer;}
    if(FaBIsDromaiBot($p)){$answer=FaBDromaiChoice($p,$d);if($answer!==null)return $answer;}
    if(FaBIsLexiBot($p)){$answer=FaBLexiChoice($p,$d);if($answer!==null)return $answer;}
    if(FaBIsPrismBot($p)){$answer=FaBPrismChoice($p,$d);if($answer!==null)return $answer;}
    if(FaBIsLeviaBot($p)){$answer=FaBLeviaChoice($p,$d);if($answer!==null)return $answer;}
    if(FaBIsBoltynBot($p)){$answer=FaBBoltynChoice($p,$d);if($answer!==null)return $answer;}
    if($d->Type==='MZMULTICHOOSE'){
        $parts=explode('|',$d->Param,3);$refs=array_values(array_filter(explode('&',$parts[2]??''),fn($ref)=>FaBIdentityFromMZ($ref)!==null));
        return implode('&',array_slice($refs,0,intval($parts[1]??0)));
    }
    if($d->Type==='MZREARRANGE')return $d->Param;
    if($d->Type==='NAMECARD')return 'Crouching Tiger';
    if($d->Type==='NUMBERCHOOSE'){
        $bounds=explode('|',$d->Param);
        return (string)intval($bounds[$d->Tooltip==='Choose_number_of_boosts'?1:0]??0);
    }
    if($d->Type==='MZMODAL'){
        if ($d->Tooltip === 'Wager_with_defending_hero' && FaBRoguelikeHero($p) === 'rogue047') return '0';
        if(FaBIsProfessorBot($p)&&str_contains($d->Tooltip,'Banish_top_card_to_boost'))return FaBProfessorBoostChoice($p);
        $parts=explode('|',$d->Param,3);$n=intval($parts[0]);
        // Art of War: pump the whole chain and exchange an attack for two cards.
        if(str_contains($d->Tooltip,'Art_of_War'))return '0,3';
        return implode(',',range(0,max(0,$n-1)));
    }
    if(in_array($d->Type,['MZCHOOSE','MZMAYCHOOSE'],true)){
        $resume = GetDecisionQueue($p)[1] ?? null;
        if (FaBOUTIsEndTriggerChoice($d, $resume)) {
            return explode('&', FaBOUTEndTargets($p))[0] ?: null;
        }
        $strokeChoice = $d->Type === 'MZCHOOSE' && $d->Tooltip === 'Choose_a_card_to_put_back'
            && ($resume->Type ?? '') === 'CUSTOM'
            && preg_match('/^stroke_of_foresight_(red|yellow|blue):0:ResolveCard-await\|/', $resume->Param) === 1;
        $refs = FaBIsDiscardRequestDecision($p) || $strokeChoice ? FaBChoiceRefs($p, 'Hand')
            : array_values(array_filter(explode('&', $d->Param), fn($ref) => FaBIdentityFromMZ($ref) !== null));
        if(!$refs)return $d->Type==='MZMAYCHOOSE'?'PASS':FaBDTDRecoverBotCombatPrevention($p,$d);
        usort($refs,function($a,$b)use($p){
            $fa=FaBIdentityFromMZ($a);$fb=FaBIdentityFromMZ($b);
            $score=function($f)use($p){if($f['zone']==='Hero')return $f['player']===$p?-1000:100-intval(GetHealth($f['player']));return -FaBBotKeepValue($f['object'],$p);};
            return $score($fb)<=>$score($fa);
        });return $refs[0];
    }
    return null;
}

function FaBBotSwashbucklerCanBuff(int $player, object $card, string $zone): bool {
    $weapon = GetWeapons($player)[0] ?? null;
    if ($weapon === null || $weapon->CardID !== 'quicksilver_dagger'
        || !FaBWTRCanActivate($player, 'p'.$player.'Weapons-0')) return false;
    $cost = FaBWTRAbilityCost($player, ['timing'=>'ACTION', 'cost'=>FaBDYNWeaponCost($weapon->CardID),
        'cardID'=>$weapon->CardID, 'sourceUID'=>intval($weapon->UniqueID)]);
    $excluded = $zone === 'Hand' ? intval($card->UniqueID) : 0;
    return FaBAvailablePitch($player, $excluded) >= FaBCardCost($card, $player) + $cost;
}

function FaBBotBruteCanKeepAttack(int $player, int $blocker = 0): bool {
    $hand = FaBChoiceRefs($player, 'Hand');
    $attacks = [...$hand, ...FaBChoiceRefs($player, 'Arsenal')];
    foreach ($attacks as $ref) {
        $attack = FaBIdentityFromMZ($ref)['object'];
        $uid = intval($attack->UniqueID);
        if ($uid === $blocker || !FaBWTRIsAttackAction($attack)) continue;
        $pitch = FaBAvailablePitch($player, $uid, [$blocker]) - intval(GetResources($player));
        if (FaBWTRNeedsDiscard($attack->CardID)) {
            // Leave one card for the random discard after paying resources.
            $discardPitch = [];
            foreach ($hand as $handRef) {
                $card = FaBIdentityFromMZ($handRef)['object'];
                if (in_array(intval($card->UniqueID), [$uid, $blocker], true)) continue;
                $discardPitch[] = FaBMONPitchValue($player, $card->CardID);
            }
            if (!$discardPitch) continue;
            $pitch -= min($discardPitch);
        }
        if ($pitch >= FaBCardCost($attack, $player)) return true;
    }
    return false;
}

function FaBBotAct(int $p): bool {
    $dq=new DecisionQueueController();$d=$dq->NextDecision($p);
    if($d){
        if(in_array($d->Type,['CUSTOM','SYSTEM','PASSPARAMETER','MZMOVE'],true)){$dq->ExecuteStaticMethods($p);return true;}
        $answer=FaBBotChoice($p,$d);if($answer===null)return false;
        if(function_exists('GameValidateDecisionAnswer')&&!GameValidateDecisionAnswer($p,$answer))return false;
        $dq->PopDecision($p);$dq->ExecuteStaticMethods($p,$answer);return true;
    }
    $s=FaBGetState();$candidates=[];
    $encounterHero = empty($s['roguelikeRun']) ? '' : FaBRoguelikeHero($p);
    if ($p === 2 && !empty($s['roguelikeRun']) && (GetHero($p)[0]->CardID ?? '') === 'kayo_berserker_runt') {
        $encounterHero = 'kayo_berserker_runt';
    }
    $canKeepBruteAttack = $s['window'] === 'DEFEND_DECLARE' && in_array($encounterHero, ['rogue040', 'rogue042', 'rogue045', 'rogue048'], true)
        && FaBBotBruteCanKeepAttack($p);
    $weaponCost = null;
    $weaponID = match ($encounterHero) {
        'rogue044' => 'anothos', 'rogue047' => 'high_riser', 'kayo_berserker_runt' => 'mandible_claw', default => null,
    };
    if ($weaponID !== null && in_array($s['window'], ['ACTION', 'DEFEND_DECLARE'], true)) {
        $weapon = FaBIdentityFromMZ(FaBChoiceRefs($p, 'Weapons', ['base' => $weaponID])[0] ?? '')['object'] ?? null;
        if ($weapon !== null && !HasNoAbilities($weapon)) {
            $baseCost = FaBDYNWeaponCost($weaponID) ?? (3 + FaBARCEffect($p, 'ARC_FIRST_ATTACK_COST') + FaBCRUWeaponCost($p, $weaponID));
            $weaponCost = FaBWTRAbilityCost($p, ['timing' => 'ACTION', 'cardID' => $weaponID, 'cost' => $baseCost,
                'sourceUID' => intval($weapon->UniqueID)]);
        }
    }
    $rockslideSetup = false;
    if ($encounterHero === 'rogue044' && $weaponCost !== null && $s['window'] === 'ACTION') {
        $rockslideCost = FaBWTRAbilityCost($p, FaBWTRAbilitySpec('rogue044'));
        $combinedCost = $rockslideCost + $weaponCost;
        $pitch = FaBAvailablePitch($p);
        // Build Rubble when the hammer remains affordable or would otherwise sit idle.
        $rockslideSetup = $pitch >= $combinedCost || $pitch < $weaponCost;
    }
    $swashbuckler = !empty($s['roguelikeRun']) && (GetHero($p)[0]->CardID ?? '') === 'rogue027';
    $oracleOpening = ($s['roguelikeEncounter']['oracleTurns'] ?? 0) === 1 && FaBRoguelikeHero($p) === 'rogue037';
    foreach(array_merge(['Hand','Arsenal','Banish','Weapons','Equipment','Hero'],FaBSEAHero($p)?['Arena','Graveyard','CombatChain']:(FaBIsLeviaBot($p)?['CombatChain']:((FaBIsPrismBot($p)||FaBIsLexiBot($p)||FaBIsDromaiBot($p))?['Arena']:[]))) as $z)foreach(FaBChoiceRefs($p,$z) as $ref){
        $o=FaBIdentityFromMZ($ref)['object'];$keep=FaBBotKeepValue($o,$p);
        if(CanPitchCard($p,$ref))$candidates[]=[FaBIsDromaiBot($p)?FaBDromaiPitchScore($p,$o):100+intval(CardPitch($o->CardID))*5-$keep,'PITCH',$ref];
        if(FaBCanBlock($p,$ref)){
            if($z==='Equipment'&&FaBCRUMustEquip($p))$candidates[]=[1000-$keep,'BLOCK',$ref];
            $remaining=FaBAttackPower($s)-FaBDefenseValue($s,$p);
            $defense=FaBCurrentDefense($o,$p);
            // Preserve attack fuel unless damage is significant or threatens lethal.
            $lethal=$remaining>=intval(GetHealth($p));
            $reserveWeaponPitch = !$lethal && $z === 'Hand' && $weaponCost !== null
                && FaBAvailablePitch($p) >= $weaponCost && FaBAvailablePitch($p, intval($o->UniqueID)) < $weaponCost;
            $reserveBruteAttack = $canKeepBruteAttack && $z === 'Hand' && $remaining <= 5 && intval(GetHealth($p)) - $remaining >= 5
                && !FaBBotBruteCanKeepAttack($p, intval($o->UniqueID));
            // Protect the opening ritual. Later copies can defend while the Veteran sets up an attack.
            if ($encounterHero === 'rogue048' && $o->CardID === 'cast_bones_red' && !$lethal
                && !FaBChoiceRefs($p, 'Graveyard', ['base' => 'cast_bones'])
                && !FaBChoiceRefs($p, 'Arena', ['base' => 'might'])) $reserveBruteAttack = true;
            $preserveEquipment=in_array($o->CardID,['fyendals_spring_tunic','mask_of_momentum'],true)&&!$lethal;
            if(FaBIsDromaiBot($p))$candidates[]=[FaBDromaiBlockScore($p,$o,$z),'BLOCK',$ref];
            if(FaBIsMaxxBot($p))$candidates[]=[FaBMaxxBlockScore($p,$o,$z),'BLOCK',$ref];
            if(FaBIsUzuriBot($p))$candidates[]=[FaBUzuriBlockScore($p,$o,$z),'BLOCK',$ref];
            if(FaBIsArakniBot($p))$candidates[]=[FaBArakniBlockScore($p,$o,$z),'BLOCK',$ref];
            $clashBlock = $encounterHero === 'rogue045' && ($o->CardID === 'stonewall_impasse' || str_starts_with($o->CardID, 'clash_of_'));
            if(!FaBIsMaxxBot($p)&&!FaBIsUzuriBot($p)&&!FaBIsArakniBot($p)&&!FaBIsDromaiBot($p)&&!$preserveEquipment&&!$reserveWeaponPitch&&!$reserveBruteAttack&&$remaining>0&&$defense>0&&(intval(GetHealth($p))<9||$remaining>=4||$z==='Equipment'||$clashBlock)) {
                $pitchPenalty = !$lethal && $weaponCost !== null && $z === 'Hand' && CardPitch($o->CardID) == 3 ? 4 : 0;
                $candidates[] = [min($remaining, $defense) * 3 - $keep - ($z === 'Equipment' ? 2 : 0) - $pitchPenalty + ($clashBlock ? 2 : 0), 'BLOCK', $ref];
            }
        }
        // A chain can remain open through resolution after its defender is eliminated.
        $canPlay = CanPlayCard($p,$ref);
        if ($canPlay && $swashbuckler && in_array(FaBWTRBase($o->CardID),
            ['dauntless', 'ironsong_determination', 'plow_through', 'push_forward'], true)) {
            $canPlay = FaBBotSwashbucklerCanBuff($p, $o, $z);
        }
        if($canPlay&&(!FaBHasType($o,'Attack')||FaBProfessorAttackTargets($p,intval($o->UniqueID)))){
            $v=$keep+2;
            if(FaBWTRIsAttackAction($o)){
                $go=FaBAttackHasGoAgain(array_replace($s,['attacker'=>$p]),$o);
                if($o->CardID==='blaze_headlong_red')$go=count(array_filter($s['cardsPlayedThisTurn'][(string)$p]??[],fn($id)=>intval(CardPitch($id))===1))>0;
                $v+=$go?6:0;
                if($o->CardID==='phoenix_flame_red')$v+=FaBFaiChainCount($p)>=2?3:-5;
                if(in_array($o->CardID,['breaking_point_red','red_hot_red'],true))$v+=intval($s['chainLink'])>=3?5:-3;
                if($o->CardID==='salt_the_wound_yellow')$v+=intval($s['chainHits']??0);
                if(!$go&&FaBHandCount($p)>2)$v-=3;
            }elseif($o->CardID==='art_of_war_yellow')$v=($p===intval(GetTurnPlayer())&&FaBHandCount($p)>=3&&$s['window']==='ACTION')?20:-100;
            elseif($o->CardID==='rise_from_the_ashes_red')$v=FaBHandCount($p)>1?14:-100;
            if(FaBIsProfessorBot($p))$v=FaBProfessorPlayScore($p,$o,$z);
            if(FaBIsIraBot($p))$v=FaBIraPlayScore($p,$o,$z);
            if(FaBIsBoltynBot($p))$v=FaBBoltynPlayScore($p,$o,$z);
            if(FaBIsPrismBot($p))$v=FaBPrismPlayScore($p,$o,$z);
            if(FaBIsLeviaBot($p))$v=FaBLeviaPlayScore($p,$o,$z);
            if(FaBIsLexiBot($p))$v=FaBLexiPlayScore($p,$o,$z);
            if(FaBIsMaxxBot($p))$v=FaBMaxxPlayScore($p,$o,$z);
            if(FaBIsUzuriBot($p))$v=FaBUzuriPlayScore($p,$o,$z);
            if(FaBIsArakniBot($p))$v=FaBArakniPlayScore($p,$o,$z);
            if(FaBIsDromaiBot($p))$v=FaBDromaiPlayScore($p,$o,$z);
            if ($encounterHero === 'rogue044' && FaBWTRIsAttackAction($o)) {
                // One big swing per turn. Prefer the hardest payable hit over saving a blue.
                $v = 10 + intval(CardPower($o->CardID));
            }
            if ($encounterHero === 'rogue038' && $o->CardID === 'gore_belching_red'
                && !FaBChoiceRefs($p, 'Deck', ['attackAction' => true])) $v = -100;
            if ($encounterHero === 'rogue046' && FaBWTRBase($o->CardID) === 'wild_ride'
                && FaBHandCount($p) >= 3 && FaBAvailablePitch($p, intval($o->UniqueID)) >= FaBCardCost($o, $p) + 2) {
                $v += 10;
            }
            if ($encounterHero === 'rogue048' && $o->CardID === 'cast_bones_red') {
                $hasMightTurn = FaBHVYCount($p, 'DESTROYED_might') || FaBChoiceRefs($p, 'Arena', ['base' => 'might']);
                $v = $hasMightTurn ? -100 : 25;
            }
            if ($encounterHero === 'rogue048' && FaBWTRIsAttackAction($o)) {
                // Cash in Might before another setup action. Snatch still works with a one-card hand.
                $v = 10 + intval(CardPower($o->CardID));
            }
            if ($oracleOpening) {
                $v += match ($o->CardID) {
                    'destructive_deliberation_red' => FaBCRUCount($p, 'ATTACKS') === 0 ? 20 : 0,
                    'zap_red' => FaBCRUCount($p, 'ATTACKS') > 0 ? 20 : 0,
                    default => 0,
                };
            } elseif ($encounterHero === 'rogue037' && intval(GetHealth(FaBDefaultDefender($p))) <= 4
                && in_array(FaBWTRBase($o->CardID), ['zap', 'aether_spindle', 'scalding_rain'], true)) {
                $v = 16 + FaBCardCost($o, $p);
            }
            $candidates[]=[$v,'PLAY',$ref];
        }
        if(FaBWTRCanActivate($p,$ref)){
            $v=-100;
            if($z==='Weapons')$v=FaBAttackHasGoAgain(array_replace($s,['attacker'=>$p]),$o)?12:1;
            if ($encounterHero === 'rogue044' && $o->CardID === 'rogue044' && $rockslideSetup) {
                $v = 24;
            }
            if ($encounterHero === 'rogue044' && $o->CardID === 'anothos' && FaBChoiceRefs($p, 'Pitch') && $weaponCost > intval(GetResources($p))) $v = 18;
            if ($encounterHero === 'rogue047' && $o->CardID === 'high_riser' && FaBHandCount($p) <= 1) $v = 9;
            if($o->CardID==='teklo_blaster')$v=FaBAttackHasGoAgain(array_replace($s,['attacker'=>$p]),$o)?24:6+FaBProfessorPower($p,$o)-FaBTekloBlasterCost($p);
            if($o->CardID==='fai'&&$p===intval(GetTurnPlayer())&&FaBFaiFlames($p)!==''&&FaBFaiChainCount($p)>=3)$v=18;
            if($o->CardID==='fyendals_spring_tunic'&&$p===intval(GetTurnPlayer())&&intval(GetResources($p))<1)$v=17;
            if($o->CardID==='stubby_hammerers'&&FaBHandCount($p)>=3)$v=18;
            if($o->CardID==='snapdragon_scalers'&&FaBHandCount($p)>0){$attack=FaBFindUID(intval($s['attackUID']));if($attack&&!FaBAttackHasGoAgain($s,$attack['object']))$v=15;}
            if(FaBIsIraBot($p))$v=FaBIraAbilityScore($p,$o,$v);
            if(FaBIsBoltynBot($p))$v=FaBBoltynAbilityScore($p,$o);
            if(FaBIsPrismBot($p))$v=FaBPrismAbilityScore($p,$o);
            if(FaBIsLeviaBot($p))$v=FaBLeviaAbilityScore($p,$o);
            if(FaBIsLexiBot($p))$v=FaBLexiAbilityScore($p,$o);
            if(FaBIsMaxxBot($p))$v=FaBMaxxAbilityScore($p,$o);
            if(FaBIsUzuriBot($p))$v=FaBUzuriAbilityScore($p,$o);
            if(FaBIsArakniBot($p))$v=FaBArakniAbilityScore($p,$o);
            if(FaBIsDromaiBot($p))$v=FaBDromaiAbilityScore($p,$o);
            if ($encounterHero === 'rogue046' && $o->CardID === 'mandible_claw' && FaBCRUCount($p, 'ATTACKS') > 0) $v += 20;
            if(FaBSEAHero($p)){if(FaBMONArenaCanAttack($p,FaBIdentityFromMZ($ref)))$v=8+intval(CardPower($o->CardID));elseif($z==='Hero'||$o->CardID==='gold')$v=4;elseif(FaBSEACogLimit($o->CardID)>0)$v=5;}
            $candidates[]=[$v,'ACTIVATE',$ref];
        }
        if(FaBCanArsenal($p,$ref)){
            $savePitch=FaBIsProfessorBot($p)&&count(FaBChoiceRefs($p,'Deck'))<4&&intval(CardPitch($o->CardID))===3;
            $uselessEvo=FaBIsProfessorBot($p)&&FaBHasType($o,'Evo')&&FaBEvoBase($p,$o)===null;
            if(!$savePitch&&!$uselessEvo)$candidates[]=[FaBIsLexiBot($p)?FaBLexiArsenalScore($o,$p):$keep+10,'ARSENAL',$ref];
        }
    }
    usort($candidates,fn($a,$b)=>$b[0]<=>$a[0]);
    foreach($candidates as [$score,$verb,$ref]){
        if($score<0)continue;
        if($verb==='PLAY'){PlayCard($p,$ref);return true;}
        $ok=match($verb){'PITCH'=>DoPitchCard($p,$ref),'BLOCK'=>FaBDeclareBlock($p,$ref),'ACTIVATE'=>FaBWTRActivate($p,$ref),'ARSENAL'=>FaBArsenalCard($p,$ref)};
        if($ok)return true;
    }
    return FaBPassPriority($p);
}
function ProcessBotControllerStep($requestingPlayer=0,$folderPath='',$gameNameOverride=''){
    if($folderPath!==''&&$folderPath!=='FaBSim')return ['success'=>false,'applied'=>false,'retryable'=>false];
    $p=BotControllerPendingPlayerForClient();if(!$p)return ['success'=>true,'applied'=>false,'retryable'=>false];
    global $playerID;$previous=$playerID;$playerID=$p;
    try{$applied=FaBBotAct($p);if($applied)GameAfterEngineAction([],[]);}finally{$playerID=$previous;}
    return ['success'=>$applied,'applied'=>$applied,'persistInWrapper'=>$applied,'retryable'=>false,'message'=>$applied?'':'No supported legal bot action.'];
}
