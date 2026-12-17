<?php
// Shared SWU deck-legality validator — usable by any SWU site (SWUSim game, SWUDeck builder).
//
// It is effectively a PURE "legal or not" check: no side effects, deterministic. Its only card-data
// needs are (a) the universe of card IDs, for reprint resolution — identical shared reference data
// every SWU site loads, read from the global $titleData; and (b) leader ASPECTS, for the Twin Suns
// alignment rule — the one genuinely per-leader input, which callers may pass in explicitly
// ($leaderAspects) so the check needs nothing from ambient state, falling back to the global
// $aspectData when omitted (so in-engine callers are unchanged).
//
// Static deps only (config + the reprint map); the card dictionary is a runtime global supplied by
// whichever site includes this — this file deliberately does NOT load a dictionary (that would couple
// AppCore/SWU to one site).

include_once __DIR__ . '/Overrides.php'; // CardIDOverride — reprint → earliest printing
include_once __DIR__ . '/Formats.php';             // SWUGetFormat / SWUFormatLegalSets / config
include_once __DIR__ . '/ScenarioOnlySets.php';   // MOB1 containment (pure data: SWUScenarioOnlyCards / SWUScenarioOnlyTrust)

// Short set prefix of a SET_NNN card ID.
function SWUCardSet($cardID) {
    return strtoupper(explode('_', (string)$cardID)[0] ?? '');
}

// Every known printing that shares a canonical (earliest) printing with $cardID, including $cardID
// and the canonical itself. Built once by inverting CardIDOverride over the full card-ID universe
// (the shared $titleData list) — the single source of reprint relationships shared with SWUDeck stats.
function SWUReprintGroup($cardID) {
    static $groups = null;
    if ($groups === null) {
        // Universe of card IDs to invert CardIDOverride (SET_NNN → earliest SET_NNN) over. On
        // SET_NNN-keyed sites (SWUSim) that's simply $titleData's keys. SWUDeck's $titleData is
        // UUID-keyed, so its reprint relationships would be invisible here — it instead publishes an
        // explicit SET_NNN universe in $GLOBALS['SWUReprintUniverse'] (built from CardIDLookup over
        // its UUIDs). Prefer that when present; otherwise fall back to $titleData's keys.
        $ids = $GLOBALS['SWUReprintUniverse'] ?? null;
        if (!is_array($ids)) {
            global $titleData;
            $ids = is_array($titleData) ? array_keys($titleData) : [];
        }
        $groups = [];
        foreach ($ids as $id) {
            $groups[CardIDOverride($id)][] = $id;
        }
    }
    $canon = CardIDOverride($cardID);
    $group = $groups[$canon] ?? [];
    if (!in_array($cardID, $group, true)) $group[] = $cardID;
    if (!in_array($canon,  $group, true)) $group[] = $canon;
    return array_values(array_unique($group));
}

// True when $cardID — by any of its printings — appears in one of $legalSets. Lets a deck list an
// older/alternate printing of a card that is legal via a reprint (e.g. SHD_030 Death Trooper is legal
// because SOR_033 is).
function SWUCardHasLegalPrint($cardID, array $legalSets) {
    foreach (SWUReprintGroup($cardID) as $print) {
        if (in_array(SWUCardSet($print), $legalSets, true)) return true;
    }
    return false;
}

// Rarity of one printing, normalized to a single-letter code.
//
// The two SWU sites' dictionaries disagree on BOTH the key scheme and the value vocabulary:
//     SWUSim   $rarityData['SOR_005']   = 'Special'
//     SWUDeck  $rarityData[2579145458]  = 'S'        (int UUID key, single-letter value)
// This validator always speaks SET_NNN (SWUDeck converts UUID→SET_NNN before calling
// SWUCheckFormat), so SWUDeck publishes a SET_NNN-keyed rarity map in $GLOBALS['SWURarityUniverse']
// — see SWUDeckSetReprintUniverse(). SWUSim needs nothing: its global $rarityData is already
// SET_NNN-keyed, so the fallback below reads it directly.
//
// ⚠ Never compare a raw CardRarity() result to 'Common'. Both sites export a function by that exact
// name with incompatible semantics; on SWUDeck it returns null for every SET_NNN id, so a naive
// check silently passes a deck of 50 Rares.
//
// Common/Uncommon/Rare/Legendary/Special have distinct first letters (C/U/R/L/S), which is exactly
// SWUDeck's vocabulary — so first-letter normalization is total and unambiguous over both.
function _SWURarityCode($rarity) {
    $r = (string)$rarity;
    return $r === '' ? '' : strtoupper(substr($r, 0, 1));
}

function SWUCardRarity($cardID) {
    $map = $GLOBALS['SWURarityUniverse'] ?? null;
    if (!is_array($map)) {
        global $rarityData;
        $map = is_array($rarityData) ? $rarityData : [];
    }
    return $map[$cardID] ?? null;
}

// True when $cardID — by ANY of its printings — appears in one of $legalSets AT one of
// $legalRarities. Deliberately group-wide, matching the Padawan ruling "card must be printed as a
// Common in a Main/Twin Suns Set":
//   • SHD_030 Death Trooper is Special, but SOR_033 is Common          -> legal
//   • SOR_125 Prepare for Takeoff is Uncommon, but JTL_128 is Common   -> legal from EITHER printing
// The $legalSets gate is what excludes weekly-play-pack Common variants: those live under promo set
// codes (C24_/J24_/GG_/JTLW_) that are absent from AllSets.php and therefore from every legalSets.
// A printing with NO rarity data fails closed (never matches).
function SWUCardHasLegalRarityPrint($cardID, array $legalSets, array $legalRarities) {
    $codes = array_map('_SWURarityCode', $legalRarities);
    foreach (SWUReprintGroup($cardID) as $print) {
        if (!in_array(SWUCardSet($print), $legalSets, true)) continue;
        $r = SWUCardRarity($print);
        if ($r === null) continue;                                  // fail closed on missing data
        if (in_array(_SWURarityCode($r), $codes, true)) return true;
    }
    return false;
}

// Starting-side alignment of a leader, for the Twin Suns leader-pairing rule (CR §12.2.1.a: the two
// leaders' faceup sides can't combine Heroism + Villainy). Returns 'HEROISM' | 'VILLAINY' | 'NEUTRAL'
// (color-only leaders have neither and pair with anyone). $leaderAspects (optional) maps cardID →
// aspect string; when omitted, reads the global $aspectData. Flip leaders that PRINT both alignments
// are keyed by their STARTING (faceup) side via an explicit override — their aspect data lists both,
// so a data-only read can't tell which side starts in play.
function _SWULeaderStartAlignment($cardID, $leaderAspects = null) {
    static $startSideOverride = [
        // Chancellor Palpatine "Playing Both Sides" (TWI) — prints Heroism+Villainy, STARTS Heroism
        // (flips to a Villainy side with no leader-unit deploy). Counts as Heroism for pairing.
        'TWI_017' => 'HEROISM',
    ];
    $cardID = (string)$cardID;
    $canon  = CardIDOverride($cardID);
    if (isset($startSideOverride[$cardID])) return $startSideOverride[$cardID];
    if (isset($startSideOverride[$canon]))  return $startSideOverride[$canon];
    if (!is_array($leaderAspects)) { global $aspectData; $leaderAspects = $aspectData ?? []; }
    $a    = $leaderAspects[$cardID] ?? ($leaderAspects[$canon] ?? '');
    $aStr = is_array($a) ? implode(',', $a) : (string)$a;
    $h = stripos($aStr, 'Heroism')  !== false;
    $v = stripos($aStr, 'Villainy') !== false;
    if ($h && !$v) return 'HEROISM';
    if ($v && !$h) return 'VILLAINY';
    return 'NEUTRAL';   // no alignment (color-only), or both-without-override → treat as neutral
}

// Config-driven format legality. Returns a list of blocking error strings ([] = legal). Banned IDs
// and copy-exception / deck-modifier keys are matched CANONICALLY (CardIDOverride on both sides)
// because deck cards are canonicalized before compare. $leader is a single CardID (standard formats)
// or an array (Twin Suns = 2). $leaderAspects (optional) supplies leader aspects for the alignment
// rule; omit it to read the global $aspectData.
// TEAM-wide leader uniqueness (Team Suns). SWUCheckFormat validates one deck at a time, but
// "your partner already has Vader" is a PAIRWISE property that only exists once both teammates'
// decks are known — so it cannot be a deck-validation error and lives here instead.
//
// $leaderSets is one leader array per player, e.g. [['SOR_010','JTL_006'], ['LAW_011','IBH_053']].
// Identity is the CANONICAL CardID, exactly as the per-deck highlander check above uses, so a
// reprint added to Overrides.php later is honoured with no change here. Returns the canonical IDs
// appearing more than once, in first-seen order; [] means the team is legal.
function SWUTeamLeaderConflicts(array $leaderSets) {
    $seen = [];      // canonical => count
    $order = [];     // canonical, in first-seen order
    foreach ($leaderSets as $leaders) {
        foreach ((array)$leaders as $ld) {
            if ($ld === '' || $ld === null) continue;
            $canon = CardIDOverride(strval($ld));
            if (!isset($seen[$canon])) { $seen[$canon] = 0; $order[] = $canon; }
            $seen[$canon]++;
        }
    }
    return array_values(array_filter($order, fn($c) => $seen[$c] > 1));
}

function SWUCheckFormat($formatId, $leader, $base, array $mainDeck, array $sideboard, $leaderAspects = null) {
    $fmt = SWUGetFormat($formatId);
    if ($fmt === null) {
        return ["Unknown format: $formatId"];
    }

    // Scenario-only cards (MOB1, Mobyus1's customs) are refused for EVERY user-supplied deck — placed BEFORE the unrestricted short-circuit
    // below, because Open / Goldfish / Hotseat / Arenabot accept any list. A scenario game's server-injected decks turn trust on.
    // Never edit this guard away: SWUDeck and the pools hide these cards, this is the only thing that stops a pasted deck.
    if (!SWUScenarioOnlyTrust()) {
        $soLeaders = is_array($leader) ? $leader : [$leader];
        $soAll = array_merge($soLeaders, [$base], $mainDeck, $sideboard);
        $soBad = array_values(array_unique(SWUScenarioOnlyCards(array_filter($soAll, fn($c) => $c !== '' && $c !== null))));
        if (!empty($soBad)) {
            return array_map(fn($id) => "$id is only available in Scenarios.", array_slice($soBad, 0, 3));
        }
    }

    // An UNRESTRICTED format (Open, Goldfish, Hotseat) enforces nothing — USER RULING 2026-09-08:
    // "Open format should allow any and all lists. so no deck min or max. no copies min or max. no
    // leader limit." That includes loading a Twin Suns list (two leaders, 80 singleton cards) into
    // Goldfish or Hotseat unchanged. Short-circuit rather than zeroing each rule in turn: a rule
    // added below would otherwise silently start applying to these formats.
    if (!empty($fmt['unrestricted'])) return [];

    $errors    = [];
    $legalSets = SWUFormatLegalSets($formatId);

    // Canonicalize config keys/entries so they match canonicalized deck cards.
    $bannedCanon = [];
    foreach ($fmt['banned'] as $id) { $bannedCanon[CardIDOverride($id)] = true; }

    $copyExceptions = [];
    foreach ($fmt['copyExceptions'] as $id => $max) { $copyExceptions[CardIDOverride($id)] = $max; }

    $deckSizeModifiers = [];
    foreach ($fmt['deckSizeModifiers'] as $id => $delta) { $deckSizeModifiers[CardIDOverride($id)] = $delta; }

    $minDeck = $fmt['minDeck'];   // format-configured minimum (50 default, 80 for Twin Suns)

    $legalRarities = $fmt['legalRarities'];   // null = no rarity restriction (every pre-Padawan format)

    // 1. Leader(s) legality + ban + count.
    $leaders = is_array($leader)
        ? array_values(array_filter($leader, fn($l) => $l !== '' && $l !== null))
        : (($leader !== '' && $leader !== null) ? [$leader] : []);
    if ($fmt['leaderCount'] !== 1 && count($leaders) !== $fmt['leaderCount']) {
        $errors[] = "$formatId requires exactly {$fmt['leaderCount']} leaders; found " . count($leaders) . ".";
    }
    // Highlander formats (maxCopies 1, e.g. Twin Suns): the 1-copy limit includes leaders
    // (CR §12.2.2), so the leaders must all be different cards.
    if ($fmt['maxCopies'] === 1 && count($leaders) > 1) {
        $leaderCanon = array_map('CardIDOverride', $leaders);
        if (count($leaderCanon) !== count(array_unique($leaderCanon))) {
            $errors[] = "$formatId decks cannot include duplicate leaders.";
        }
    }
    foreach ($leaders as $ld) {
        if (!SWUCardHasLegalPrint($ld, $legalSets)) {
            $errors[] = "Leader $ld is not legal in $formatId.";
        }
        if (isset($bannedCanon[CardIDOverride($ld)])) {
            $errors[] = "Leader $ld is banned in $formatId.";
        }
    }
    // Multi-leader alignment rule (Twin Suns, CR §12.2.1.a): the leaders' starting sides cannot
    // combine the Heroism and Villainy aspects. Color-only leaders (NEUTRAL) pair with anyone.
    if ($fmt['leaderCount'] > 1 && count($leaders) >= 2) {
        $aligns = array_map(fn($ld) => _SWULeaderStartAlignment($ld, $leaderAspects), $leaders);
        if (in_array('HEROISM', $aligns, true) && in_array('VILLAINY', $aligns, true)) {
            $errors[] = "$formatId leaders cannot combine the Heroism and Villainy aspects (their starting sides).";
        }
    }

    // 2. Base legality + ban + deck-size modifier.
    if ($base) {
        if (!SWUCardHasLegalPrint($base, $legalSets)) {
            $errors[] = "Base $base is not legal in $formatId.";
        }
        if (isset($bannedCanon[CardIDOverride($base)])) {
            $errors[] = "Base $base is banned in $formatId.";
        }
        // Rarity-restricted formats (Padawan): the base must have a legal-rarity printing. Only
        // checked when the set check above already passed, so an off-pool base yields ONE error.
        if ($legalRarities !== null
            && SWUCardHasLegalPrint($base, $legalSets)
            && !SWUCardHasLegalRarityPrint($base, $legalSets, $legalRarities)) {
            $errors[] = "Base $base must have a " . implode('/', $legalRarities) . " printing in $formatId.";
        }
        $baseCanon = CardIDOverride($base);
        if (isset($deckSizeModifiers[$baseCanon])) {
            $minDeck += $deckSizeModifiers[$baseCanon];
        }
    }

    // 3. Legality + ban + copy limits over the ENTIRE registered pool (main deck + sideboard),
    //    counted by canonical printing (CR 8.36). The copy limit spans the sideboard because
    //    sideboard cards swap 1-for-1 into the deck between games — a 4th copy parked in the
    //    sideboard could otherwise be swapped in to make an illegal deck. Off-format/banned cards
    //    in the sideboard are likewise illegal since they can enter the deck.
    $pool         = array_merge($mainDeck, $sideboard);
    $cardCounts   = array_count_values(array_map('CardIDOverride', $pool));
    $illegalCards = [];
    $bannedCards  = [];
    $overLimit    = [];
    $wrongRarity  = [];
    foreach ($cardCounts as $cardID => $count) {   // $cardID is already canonical
        if (!SWUCardHasLegalPrint($cardID, $legalSets)) {
            $illegalCards[] = $cardID;
        } elseif ($legalRarities !== null
                  && !SWUCardHasLegalRarityPrint($cardID, $legalSets, $legalRarities)) {
            // Only reached when the card IS in the pool, so each card produces at most one of
            // "not legal in <format>" / "must have a <rarity> printing".
            $wrongRarity[] = $cardID;
        }
        if (isset($bannedCanon[$cardID]))               $bannedCards[]  = $cardID;
        $limit = $copyExceptions[$cardID] ?? $fmt['maxCopies'];
        if ($count > $limit) $overLimit[] = "$cardID ($count copies, max $limit)";
    }
    if (!empty($illegalCards)) {
        $shown = array_slice($illegalCards, 0, 5);
        $more  = count($illegalCards) > 5 ? ' +' . (count($illegalCards) - 5) . ' more' : '';
        $errors[] = "Cards not legal in $formatId: " . implode(', ', $shown) . $more;
    }
    if (!empty($wrongRarity)) {
        $shown = array_slice($wrongRarity, 0, 5);
        $more  = count($wrongRarity) > 5 ? ' +' . (count($wrongRarity) - 5) . ' more' : '';
        $errors[] = 'Cards must have a ' . implode('/', $legalRarities) . " printing in $formatId: "
                  . implode(', ', $shown) . $more;
    }
    if (!empty($bannedCards)) {
        $errors[] = "Banned in $formatId: " . implode(', ', array_slice($bannedCards, 0, 5));
    }
    if (!empty($overLimit)) {
        $errors[] = 'Over the copy limit: ' . implode('; ', $overLimit);
    }

    // 4. Minimum deck size.
    $deckSize = count($mainDeck);
    if ($deckSize < $minDeck) {
        $note = ($minDeck !== 50) ? " (modified to $minDeck by base)" : '';
        $errors[] = "Deck has $deckSize cards; $formatId minimum is $minDeck$note.";
    }

    // 5. Sideboard maximum.
    if (count($sideboard) > 10) {
        $errors[] = 'Sideboard has ' . count($sideboard) . ' cards; maximum is 10.';
    }

    return $errors;
}

// Boolean convenience wrapper — true when the deck is legal for the format.
function SWUIsDeckLegal($formatId, $leader, $base, array $mainDeck, array $sideboard, $leaderAspects = null) {
    return SWUCheckFormat($formatId, $leader, $base, $mainDeck, $sideboard, $leaderAspects) === [];
}

// Back-compat wrapper for the Premier default.
function SWUCheckPremierFormat($leader, $base, array $mainDeck, array $sideboard) {
    return SWUCheckFormat('premier', $leader, $base, $mainDeck, $sideboard);
}

// ── Format detection from a deck (owner spec, 2026-09-25) ────────────────────────────────────
//
// The menu detects a deck's format when its link resolves, so the player does not pick a pool by
// hand. The rule is MOST RESTRICTIVE FIRST, first legal wins:
//
//   twinsuns -> twinsuns-preview -> padawan -> padawan-preview
//            -> premier -> preview -> eternal -> eternal-preview -> open
//
// Each preview variant sits immediately after its base, so a deck carrying IC27 cards fails the
// base (IC27 is not in its legalSets) and lands on the preview — no separate "does it contain a
// preview card" test is needed, the set lists already encode it. Likewise a deck of all commons
// passes padawan on legalRarities; one with a rare does not and falls through.
//
// ⚠ OPEN IS THE FLOOR and matches everything, so detection NEVER fails. There is no
//   "illegal deck" branch: a list with banned cards simply lands on Open. A link that will not
//   PARSE is a different concern and is handled by the caller.
//
// teamsuns is deliberately absent: it has the same two-leader shape as twinsuns, and free-for-all
// vs teams is a separate control the player sets. Detecting it would fight that toggle.
function SWUDetectFormatOrder(): array {
    return [
        'twinsuns', 'twinsuns-preview',
        'padawan',  'padawan-preview',
        'premier',  'preview',
        'eternal',  'eternal-preview',
        'open',
    ];
}

// $leaderID is a single CardID, or an array of two for Twin Suns.
// Returns a format id — always, because 'open' terminates the ladder.
function SWUDetectFormat($leaderID, $baseID, array $mainDeck, array $sideboard = []): string {
    foreach (SWUDetectFormatOrder() as $formatId) {
        $def = SWUGetFormat($formatId);
        if ($def === null) continue;                       // a disabled preview window, say
        $errors = SWUCheckFormat($formatId, $leaderID, $baseID, $mainDeck, $sideboard);
        if (empty($errors)) return $formatId;
    }
    return 'open';                                          // unreachable; the ladder ends at open
}
