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
    $ability($player);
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
