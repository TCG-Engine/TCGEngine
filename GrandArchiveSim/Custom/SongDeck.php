<?php
// Song decks are unordered. Only their owner may inspect face-down Songs.
function GASongVisibleToViewer($song, int $owner, int $viewer): bool {
    return intval($song->FaceUp ?? 0) === 1 || ($owner > 0 && $viewer === $owner);
}

function GAIsSongCard(string $id): bool {
    return in_array('SONG', explode(',', str_replace(' ', '', strtoupper((string) CardSubtypes($id)))), true);
}

function GACanReplaceEmpower(int $player): bool {
    $champion = GetPlayerChampion($player);
    return $champion !== null && !$champion->removed && !HasNoAbilities($champion)
        && ChampionNameRoot($champion->CardID) === 'casella'
        && ChampionHasInLineage($player, 'PGEOxsS9ns');
}

function IsCasellaBonusActive(int $player): bool {
    return ChampionHasInLineage($player, 'PGEOxsS9ns')
        || ChampionHasInLineage($player, 'AilaEbfFA9')
        || ChampionHasInLineage($player, 'H7UiwwSLS5');
}

// Offer only owned Songs whose element and costs currently permit activation.
// Previewing the chooser must not replace the player's existing flash message.
function GASingSongChoices(int $player): string {
    global $playerID;
    $zone = $player === intval($playerID) ? 'mySong' : 'theirSong';
    $choices = [];
    foreach (GetSong($player) as $index => $song) {
        if ($song->removed || !GAIsSongCard($song->CardID)) continue;
        if (!ActivationRefusedBeforeStart($player, $song, false, true)) $choices[] = $zone.'-'.$index;
    }
    return implode('&', $choices);
}

// Called by a resolving singing ability, never by an unrestricted zone click.
// The original stays in Song; the paid copy uses ordinary declarations and costs.
function GASingSong(int $player, string $ref): bool {
    $song = GetZoneObject($ref);
    if ($song === null || $song->removed || !GAIsSongCard($song->CardID)) return false;
    $owned = false;
    foreach (GetSong($player) as $candidate) if ($candidate === $song) $owned = true;
    if (!$owned || DecisionQueueController::GetVariable('pendingTargetDeclaration') !== null) return false;
    if (ActivationRefusedBeforeStart($player, $song)) return false;
    $copy = MZAddZone($player, 'myTempZone', $song->CardID);
    if ($copy === null) return false;
    DecisionQueueController::StoreVariable('singingOriginal', strval($song->mzIndex));
    DecisionQueueController::StoreVariable('temporaryActivationCopyCardID', $song->CardID);
    DecisionQueueController::StoreVariable('activationSourceZoneOverride', 'mySong');
    try {
        DoActivateCard($player, 'myTempZone-'.$copy->mzIndex);
        $pending = json_decode(DecisionQueueController::GetVariable('pendingTargetDeclaration') ?? '{}', true);
        $started = $copy->removed || (isset($copy->Counters['targetDeclarationToken'])
            && ($pending['token'] ?? null) === $copy->Counters['targetDeclarationToken']);
        if (!$started) $copy->Remove();
        return $started;
    } finally {
        // A suspended target declaration has its own serialized context.
        foreach (['singingOriginal','temporaryActivationCopyCardID','activationSourceZoneOverride'] as $key)
            DecisionQueueController::ClearVariable($key);
    }
}

function GACommitSungCopy(int $player, $copy): void {
    $index = DecisionQueueController::GetVariable('singingOriginal');
    DecisionQueueController::ClearVariable('singingOriginal');
    if ($index === null || !ctype_digit(strval($index))) return;
    $songs = GetSong($player);
    $song = $songs[intval($index)] ?? null;
    if ($song === null || $song->removed || $song->CardID !== $copy->CardID) return;
    $copy->Counters['songPremiere'] = intval($song->FaceUp) === 0 ? 1 : 0;
    $copy->Counters['songOriginalIndex'] = intval($index);
    $song->FaceUp = 1;
}

// Called only after the activation's costs and declarations have completed.
function GAQueueSongPremiere($activation): void {
    global $premiereAbilities;
    if (empty($activation->Counters['songPremiere']) || !empty($activation->Counters['songPremiereQueued'])) return;
    if (!isset($premiereAbilities[$activation->CardID.':0'])) return;
    $activation->Counters['songPremiereQueued'] = 1;
    QueueTriggeredAbility(intval($activation->Controller), $activation->CardID, 'PREMIERE',
        ['songOriginalIndex' => intval($activation->Counters['songOriginalIndex'] ?? -1)],
        'EffectStack-'.$activation->mzIndex);
}

function GAFireSongPremiere(int $player, $entry): void {
    global $premiereAbilities;
    $ability = $premiereAbilities[$entry->CardID.':0'] ?? null;
    if ($ability === null) return;
    // Premiere has its own context; never inherit the Song's declared targets.
    DecisionQueueController::StoreVariable('mzID', 'EffectStack-'.$entry->mzIndex);
    GASetTargetResolutionContext($player, $entry);
    $oldSource = $GLOBALS['gaDeclaredSourceCard'] ?? null;
    $GLOBALS['gaDeclaredSourceCard'] = $entry->CardID;
    try { $ability($player); }
    finally { $GLOBALS['gaDeclaredSourceCard'] = $oldSource; }
}

function GALoadSongDeck(int $player, array $deck): void {
    $zone = &GetSong($player);
    $zone = [];
    foreach ($deck['song'] ?? [] as $id) AddSong($player, $id, FaceUp: 0);
}

function GAValidateSongDeck(array $deck): string {
    $songs = $deck['song'] ?? [];
    if (!is_array($songs)) return 'Song deck must be a list of cards.';
    if (count($songs) > 4) return 'Song deck may contain at most four different Songs.';
    if ($songs && !in_array('PGEOxsS9ns', $deck['material'] ?? [], true)) return 'Casella, Volant Songstress must be in your material deck to unlock the Song deck.';
    $names = [];
    foreach ($songs as $id) {
        if (!is_string($id) || !GAIsSongCard($id)) return 'Only Song cards may be in the Song deck.';
        $name = CardName($id);
        if (isset($names[$name])) return 'Song deck must contain different Songs.';
        $names[$name] = true;
    }
    foreach (array_merge($deck['mainDeck'] ?? [], $deck['material'] ?? []) as $id) {
        if (GAIsSongCard($id)) return 'Song cards belong in the Song deck or sideboard.';
    }
    foreach ($deck['sideboard'] ?? [] as $id) {
        if (!GAIsSongCard($id)) continue;
        $name = CardName($id);
        if (isset($names[$name])) return 'Only one copy of each Song is allowed across Song deck and sideboard.';
        $names[$name] = true;
    }
    return '';
}

// Inner lineage contains printed card identities, not field objects. Exclude the
// current champion, Spirits, and non-champion attachments such as Curses.
function GAInnerChampionCostChoices(int $player, string $ref): array {
    $champion = GetZoneObject($ref);
    if ($champion === null || $champion->removed || HasNoAbilities($champion) || intval($champion->Controller ?? 0) !== $player
        || !PropertyContains(EffectiveCardType($champion), 'CHAMPION')) return [];
    $choices = [];
    foreach ($champion->Subcards ?? [] as $index => $id) {
        if (PropertyContains(CardType($id), 'CHAMPION') && !PropertyContains(CardSubtypes($id), 'SPIRIT')) $choices[$index] = $id;
    }
    return $choices;
}

function GAQueueInnerChampionCost(int $player, string $ref): void {
    $choices = GAInnerChampionCostChoices($player, $ref);
    if (!$choices) return;
    $obj = GetZoneObject($ref);
    $labels = [];
    foreach ($choices as $index => $id) $labels[] = str_replace([' ', '|', '&'], '_', CardName($id)).'_('.($index+1).')';
    $payload = rawurlencode(json_encode($choices));
    DecisionQueueController::AddDecision($player, 'MZMODAL', '1|1|'.implode('&', $labels), 100,
        tooltip:'Banish_a_non-Spirit_champion_from_inner_lineage');
    DecisionQueueController::AddDecision($player, 'CUSTOM', 'GAInnerChampionCost|'.$obj->UniqueID.'|'.$payload, 100, dontSkipOnPass:1);
}

function GAResolveInnerChampionCost(int $player, array $parts, $answer): void {
    $ref = FindFieldMzByUniqueID(intval($parts[0] ?? 0));
    $choices = $ref === '' ? [] : GAInnerChampionCostChoices($player, $ref);
    $offered = json_decode(rawurldecode($parts[1] ?? ''), true);
    if (!is_array($offered)) $offered = [];
    $keys = array_keys($offered);
    $index = is_string($answer) && ctype_digit($answer) ? ($keys[intval($answer)] ?? null) : null;
    if ($index === null || !isset($choices[$index]) || $choices[$index] !== ($offered[$index] ?? null)) {
        // A mandatory cost cannot be declined or paid with a forged/stale selection.
        if ($choices) GAQueueInnerChampionCost($player, $ref);
        else {
            $queue = &GetDecisionQueue($player);
            $queue = array_values(array_filter($queue, fn($d) => $d->Param !== 'AbilityActivated|H7UiwwSLS5|0'));
        }
        return;
    }
    $champion = GetZoneObject($ref);
    $id = $champion->Subcards[$index];
    array_splice($champion->Subcards, $index, 1);
    if (isset($champion->Counters['gaLineageUnplayed'])) {
        array_splice($champion->Counters['gaLineageUnplayed'], $index, 1);
        if (!in_array(1, $champion->Counters['gaLineageUnplayed'], true)) unset($champion->Counters['gaLineageUnplayed']);
    }
    MZAddZone($player, 'myBanish', $id);
}

function GADeclarePendingPremiereTargets(): bool {
    global $premiereTargetsAbilities, $playerID;
    foreach(array_reverse(GetLiveEffectStackEntries()) as $entry) {
        if(($entry->TriggerType ?? '') !== 'PREMIERE' || !empty($entry->Counters['premiereDeclared'])) continue;
        $entry->Counters['premiereDeclared'] = 1;
        if(!isset($premiereTargetsAbilities[$entry->CardID.':0'])) continue;
        $saved = $playerID; $playerID = intval($entry->Controller);
        try { return GABeginTargetDeclaration($playerID, $entry, [], 'opportunity'); }
        finally { $playerID = $saved; }
    }
    return false;
}
function GAAngelRegaliaTargets(int $player): array {
    $refs = [];
    foreach(GAAllFieldTargets(['REGALIA']) as $ref) {
        $obj = GetZoneObject($ref);
        if(intval($obj->Controller) === $player || CardCost_memory($obj->CardID) < 0 || CardMemoryCost($obj) > 1) continue;
        $refs[] = $ref;
    }
    return FilterSpellshroudTargets($refs);
}
function GAAngelReturnRegalia(int $player, string $ref): void {
    if(!in_array($ref,GAAngelRegaliaTargets($player),true)) return;
    $obj = GetZoneObject($ref);
    $owner = intval($obj->Owner); $controller = intval($obj->Controller);
    $cost = CardMemoryCost($obj); $uid = intval($obj->UniqueID);
    OnLeaveField($player,$ref);
    $ref = FindFieldMzByUniqueID($uid);
    if($ref === '') return;
    global $playerID;
    $dest = $owner === intval($playerID) ? 'myMaterial' : 'theirMaterial';
    $moved = MZMove($player,$ref,$dest);
    if($moved !== null && $cost === 1) DrawIntoMemory($controller,1);
}
function GAParfaitFoodChoices(int $controller, int $recipient): string {
    $refs = [];
    foreach(GetField($controller) as $i=>$obj) {
        if($obj->removed || intval($obj->Controller) !== $controller || !PropertyContains(EffectiveCardType($obj),'ITEM')
            || !PropertyContains(EffectiveCardSubtypes($obj),'FOOD')) continue;
        $refs[] = ($controller === $recipient ? 'my' : 'their').'Field-'.$i;
    }
    return implode('&',$refs);
}
function GAParfaitGiveFood(int $recipient, int $controller, string $ref): void {
    $choices = explode('&',GAParfaitFoodChoices($controller,$recipient));
    if(!in_array($ref,$choices,true)) return;
    global $playerID;
    $actualRef = $recipient === intval($playerID) ? $ref : FlipZonePerspective($ref);
    if(GAChangeFieldController($actualRef,$recipient)) DrawIntoMemory($controller,1);
}

// Coruscant IEM checks only its controller's live, revealed fire Songs.
function GACanActivateCoruscantIEM($player, $mzID) {
    $source = GetZoneObject($mzID);
    if($source === null || $source->removed || intval($source->Controller ?? 0) !== intval($player)
        || HasNoAbilities($source) || !IsCasellaBonusActive($player)) return false;
    foreach(GetSong($player) as $song) {
        if(!$song->removed && intval($song->FaceUp) === 1
            && PropertyContains(EffectiveCardElement($song), 'FIRE')) return true;
    }
    return false;
}
