<?php

include_once __DIR__ . '/../GeneratedCode/GeneratedCardDictionaries.php';
include_once __DIR__ . '/DeckTextParser.php';
include_once __DIR__ . '/../../AppCore/SWU/DeckLinkImport.php'; // shared deck-builder link import (melee.gg, swubase, …)
include_once __DIR__ . '/../../AppCore/SWU/Overrides.php'; // CardIDOverride — reprint → earliest printing
include_once __DIR__ . '/../../AppCore/SWU/Formats.php'; // SWUGetFormat / SWUFormatLegalSets / config
include_once __DIR__ . '/../../AppCore/SWU/DeckValidation.php'; // shared legality validator: SWUCheckFormat / SWUCardHasLegalPrint / SWUReprintGroup / SWUCardSet / SWUIsDeckLegal

// Sets whose card abilities the sim actually implements. A reprint printed only
// in a non-implemented set (e.g. SHD/TWI promos) must be aliased to one of these
// so the engine fires the real ability. SOR is implemented though not Premier-legal.
const SWUImplementedSets = ['SOR', 'JTL', 'LOF', 'SEC', 'IBH', 'LAW', 'ASH'];

// NOTE: the format-legality validator (SWUCheckFormat/SWUCardHasLegalPrint/SWUReprintGroup/
// SWUCardSet/_SWULeaderStartAlignment/SWUIsDeckLegal) now lives in AppCore/SWU/DeckValidation.php,
// shared with SWUDeck. SWUResolveToImplementedPrint stays here — it's sim-engine-specific.


// Pick a printing of $cardID that the sim implements. Keeps the given printing
// when its set is implemented; otherwise prefers the canonical, then any reprint
// in an implemented set; falls back to the CANONICAL if none exists.
// ⚠ The fallback must be the canonical, not $cardID: card handlers are keyed by the earliest printing, so a reprint
// of an SHD/TWI card (sets this list does not name) kept its own id and loaded with no abilities — IC27_176 Breaking
// In did nothing. For a card that is not a reprint the two are the same id.
function SWUResolveToImplementedPrint($cardID) {
    if ($cardID === '' || $cardID === null) return $cardID;
    if (in_array(SWUCardSet($cardID), SWUImplementedSets, true)) return $cardID;
    $canon = CardIDOverride($cardID);
    if (in_array(SWUCardSet($canon), SWUImplementedSets, true)) return $canon;
    foreach (SWUReprintGroup($cardID) as $print) {
        if (in_array(SWUCardSet($print), SWUImplementedSets, true)) return $print;
    }
    return $canon;
}


/**
 * Validate a deck link or paste without fully loading the deck.
 */
function SWUValidateDeckForQueue($deckLink, $preconstructedDeck = '', $formatId = 'premier') {
    $input = trim($deckLink) !== '' ? trim($deckLink) : $preconstructedDeck;
    if ($input === '') {
        return ['success' => false, 'message' => 'No deck provided.'];
    }

    $resolved = SWUResolveDeckInput($input);
    if (!$resolved['success']) {
        return ['success' => false, 'message' => $resolved['message'] ?? 'Could not read deck.'];
    }

    if (empty($resolved['leader'])) {
        return ['success' => false, 'message' => 'Deck is missing a leader.'];
    }
    if (empty($resolved['base'])) {
        return ['success' => false, 'message' => 'Deck is missing a base.'];
    }

    // Scenario-only cards (MOB1) are refused for every pasted/linked deck — BEFORE the deck-size and format rules, because Open / Goldfish /
    // Hotseat / Arenabot enforce nothing else. A scenario game's server-injected decks arrive with trust switched on (APIs/Lobbies/JoinQueue.php).
    if (!SWUScenarioOnlyTrust()) {
        $soAll = array_merge((array)$resolved['leader'], [$resolved['base']], (array)($resolved['mainDeck'] ?? []), (array)($resolved['sideboard'] ?? []));
        $soBad = array_values(array_unique(SWUScenarioOnlyCards($soAll)));
        if (!empty($soBad)) {
            return ['success' => false, 'message' => implode(', ', array_slice($soBad, 0, 3)) . ' ' . (count($soBad) === 1 ? 'is' : 'are') . ' only available in Scenarios.'];
        }
    }

    // Deck-size floor comes from the FORMAT (base may modify it). This used to be a hardcoded 50,
    // which refused every short list in Open / Goldfish / Hotseat / Arenabot — formats that enforce
    // no deck size at all — and under-checked Twin Suns (80). An unrestricted format has minDeck 0
    // and no deck-size modifiers. Other legality (sets, banlist, copies) is layered on later.
    $fmt = SWUGetFormat($formatId) ?? SWUGetFormat('premier');
    $minDeck = $fmt['minDeck'];
    $baseCanon = CardIDOverride($resolved['base']);
    if (isset($fmt['deckSizeModifiers'][$baseCanon])) {
        $minDeck += $fmt['deckSizeModifiers'][$baseCanon];
    }
    $deckSize = is_array($resolved['mainDeck']) ? count($resolved['mainDeck']) : 0;
    if ($deckSize < $minDeck) {
        return ['success' => false, 'message' => "Deck has $deckSize cards; minimum is $minDeck."];
    }

    return ['success' => true, 'message' => ''];
}

/**
 * Resolve a deck from a URL, JSON string, or free-text paste.
 *
 * Returns:
 *   success    bool
 *   message    string   (error description on failure)
 *   leader     string   card ID
 *   base       string   card ID
 *   mainDeck   string[] expanded card IDs (one entry per copy)
 *   sideboard  string[] expanded card IDs
 *   unresolved string[] names/IDs that could not be resolved
 */
// May this input be SAVED to a deck library? Owner, 2026-09-25: only a LINK may be.
//
// A pasted JSON blob or a free-text list has no source to go back to. Saving one stores a
// snapshot that can never be re-synced with the deck it came from, and there is nothing to show
// in the Deck Link box when the player picks it later — which is the whole point of the saved
// list. Links (and the bare friendly code, which is a link in short form) are re-resolvable.
//
// ⚠ Keep the branch order below in step with SWUResolveDeckInput(): this must say yes ONLY to
// inputs that function routes to a link importer, or the library fills with links it cannot
// read back.
function SWUDeckInputIsLink($input): bool {
    $input = trim((string)$input);
    if ($input === '') return false;
    if ($input[0] === '{') return false;                                  // pasted JSON
    if (strpos($input, "\n") !== false || strpos($input, "\r") !== false) return false;  // free text

    foreach (['swudeck.com', 'swudb.com', 'swustats.net'] as $host) {
        if (stripos($input, $host) !== false) return true;
    }
    // The localhost form SWUResolveDeckInput accepts is dev-only and deliberately NOT savable:
    // a library entry pointing at a loopback address is worthless on any other machine.
    if (SWUDeckLinkParse($input) !== null) return true;                   // melee.gg, swubase, …
    if (preg_match('/^[A-Za-z]{12}$/', $input)) return true;              // bare friendly code
    return false;
}

function SWUResolveDeckInput($deckLink) {
    $deckLink = trim($deckLink);
    if ($deckLink === '') {
        return SWUDeckError('Deck link is required.');
    }

    // ── Standardized SWU JSON (direct paste or API response) ─────────────────
    if ($deckLink[0] === '{') {
        $data = json_decode($deckLink, true);
        if (is_array($data)) {
            return SWUNormalizeStandardJSON($data);
        }
        return SWUDeckError('Could not parse the pasted JSON. Please verify its format.');
    }

    // ── Free-text deck list (multi-line paste) ────────────────────────────────
    if (strpos($deckLink, "\n") !== false || strpos($deckLink, "\r") !== false) {
        return SWUParseFreeText($deckLink);
    }

    // ── SWUDeck URL (sibling project) ─────────────────────────────────────────
    // Example: https://swudeck.com/decks/<id>  or  swudeck.com/deck/<id>
    if (stripos($deckLink, 'swudeck.com') !== false) {
        return SWUImportFromSWUDeck($deckLink);
    }

    // ── SWUDB URL ─────────────────────────────────────────────────────────────
    // Example: https://swudb.com/deck/<id>
    if (stripos($deckLink, 'swudb.com') !== false) {
        return SWUImportFromSWUDB($deckLink);
    }

    // ── SWUStats / SWUDeck game link (a deck stored as a SWUStats game) ────────
    // Prod: https://swustats.net/TCGEngine/NextTurn.php?gameName=<id>&folderPath=SWUDeck
    // Dev:  http://localhost:3100/TCGEngine/NextTurn.php?gameName=<id>&folderPath=SWUDeck
    // Friendly/short link (what SWUDeck's "Copy Link" now hands out):
    //       https://swustats.net/deck/<12-letter code>   (Karabast variant appends ?gameName=<code>)
    // The localhost/loopback form is accepted ONLY under DEVENV (dev-only; avoids a prod
    // SWUSim fetching arbitrary internal hosts).
    if (stripos($deckLink, 'swustats.net') !== false
        || (getenv('DEVENV') === 'true'
            && preg_match('#^https?://(localhost|127\.0\.0\.1|host\.docker\.internal)(:\d+)?/#i', $deckLink))) {
        return SWUImportFromSWUStats($deckLink);
    }

    // ── Other deck builders (shared with SWUDeck) ─────────────────────────────
    // melee.gg, swubase, protectthepod, swucardhub, swuforge, swumetastats, sw-unlimited-db, twinsunshub.
    if (SWUDeckLinkParse($deckLink) !== null) {
        return SWUImportFromDeckLink($deckLink);
    }

    // ── Bare friendly deck code (the short code on its own, no URL) ────────────
    if (preg_match('/^[A-Za-z]{12}$/', $deckLink)) {
        return SWUImportFromSWUStats($deckLink);
    }

    return SWUDeckError('Unsupported deck format. Paste a deck list, JSON, or a deck link from SWUStats, SWUDB, melee.gg, SWUBase, Protect the Pod, SWU Card Hub, SWUForge, SWU Meta Stats, SW-Unlimited-DB or TwinSunsHub.');
}

// ─── Source: standardized SWU JSON ───────────────────────────────────────────

/**
 * Normalize the standardized SWU JSON format:
 * {
 *   "metadata": { "name": "...", "author": "..." },
 *   "leader":   { "id": "SOR_014", "count": 1 },
 *   "base":     { "id": "SOR_022", "count": 1 },
 *   "deck":     [ { "id": "SHD_154", "count": 3 }, ... ],
 *   "sideboard":[ { "id": "SHD_262", "count": 2 }, ... ]
 * }
 */
// Accept a card ID if it passes the dictionary check OR matches the SET_NNN pattern.
// Deck sources like SWUDB already guarantee valid IDs; pure format matching is safe here.
//
// ⚠ A SET CODE MAY CONTAIN DIGITS. The fallback used to demand `[A-Z]{2,5}`, which matches no TS26_
// or IC27_ card at all — so whenever the dictionary was unreachable (see
// SWUSim/DevTools/tests/lobby_adapter_deck_scope_test.php) a Twin Suns list silently lost its TS26
// leader and every TS26 card, and reported itself as "1 leader, 79 cards". The generated
// DecomposeCardID() has always used `[A-Z0-9]{2,5}`; this now agrees with it, less the token forms
// (SET_T##), which are never deck entries. The leading letter keeps a purely numeric "set" out.
function SWUIsAcceptableCardID($cardId) {
    if (function_exists('IsSWUCardID') && IsSWUCardID($cardId)) return true;
    return (bool)preg_match('/^[A-Z][A-Z0-9]{1,4}_\d{2,4}$/', $cardId);
}

// Fold a CardID padded differently from the dictionary onto the real card: TS26_030 -> TS26_30 (TS26 is
// keyed two-digit, see CardIDDoubleDigitSets), SOR_14 -> SOR_014. Some deck sources pad every number to
// three digits, and SWUIsAcceptableCardID's shape fallback lets those through, so a game was built with
// ids no dictionary holds: no art, no title, no ability (game 1647080). Uses the generated
// DecomposeCardID/BuildCardID grammar. An id that is already a card, a token, or one with no card behind
// it after re-padding is returned unchanged.
function SWUCanonicalCardID($cardId) {
    $cardId = (string)$cardId;
    if ($cardId === '' || !function_exists('DecomposeCardID') || !function_exists('BuildCardID')) return $cardId;
    if (IsSWUCardID($cardId)) return $cardId;
    $parts = DecomposeCardID($cardId);
    if ($parts === null || $parts['isToken']) return $cardId;
    $built = BuildCardID($parts['set'], $parts['number']);
    return IsSWUCardID($built) ? $built : $cardId;
}

function SWUNormalizeStandardJSON($data) {
    $leader    = '';
    $base      = '';
    $mainDeck  = [];
    $sideboard = [];
    $unresolved = [];

    // Leader (+ optional second leader — Twin Suns decks; swudb.com's getDeckJson already
    // returns a `secondleader` field of the same shape as `leader` for these decks).
    $leaders = [];
    $leaderId = trim((string)($data['leader']['id'] ?? ''));
    if ($leaderId !== '') {
        if (SWUIsAcceptableCardID($leaderId)) {
            $leaders[] = $leaderId;
        } else {
            $unresolved[] = $leaderId;
        }
    }
    $secondLeaderId = trim((string)($data['secondleader']['id'] ?? ''));
    if ($secondLeaderId !== '') {
        if (SWUIsAcceptableCardID($secondLeaderId)) {
            $leaders[] = $secondLeaderId;
        } else {
            $unresolved[] = $secondLeaderId;
        }
    }
    $leader = count($leaders) > 1 ? $leaders : ($leaders[0] ?? '');

    // Base
    $baseId = trim((string)($data['base']['id'] ?? ''));
    if ($baseId !== '') {
        if (SWUIsAcceptableCardID($baseId)) {
            $base = $baseId;
        } else {
            $unresolved[] = $baseId;
        }
    }

    // Main deck
    foreach (($data['deck'] ?? []) as $entry) {
        $cardId = trim((string)($entry['id'] ?? ''));
        $count  = intval($entry['count'] ?? 1);
        if ($cardId === '' || $count <= 0) continue;
        if (!SWUIsAcceptableCardID($cardId)) {
            if (!in_array($cardId, $unresolved)) $unresolved[] = $cardId;
            continue;
        }
        for ($i = 0; $i < $count; ++$i) $mainDeck[] = $cardId;
    }

    // Sideboard
    foreach (($data['sideboard'] ?? []) as $entry) {
        $cardId = trim((string)($entry['id'] ?? ''));
        $count  = intval($entry['count'] ?? 1);
        if ($cardId === '' || $count <= 0) continue;
        if (SWUIsAcceptableCardID($cardId)) {
            for ($i = 0; $i < $count; ++$i) $sideboard[] = $cardId;
        }
    }

    if ($leader === '' && $base === '' && empty($mainDeck)) {
        return SWUDeckError('The JSON did not contain any recognizable SWU cards.');
    }

    $name = trim((string)($data['metadata']['name'] ?? ''));
    return SWUDeckSuccess($leader, $base, $mainDeck, $sideboard, $unresolved, $name);
}

// ─── Source: SWUDeck ─────────────────────────────────────────────────────────

function SWUImportFromSWUDeck($url) {
    // Extract deck ID from URL.
    // Supported patterns:
    //   https://swudeck.com/decks/<id>
    //   https://swudeck.com/deck/<id>
    if (!preg_match('#/decks?/([a-zA-Z0-9_-]+)#i', $url, $m)) {
        return SWUDeckError('Could not extract a deck ID from the SWUDeck URL.');
    }
    $deckId = $m[1];

    // SWUDeck exposes its deck data as JSON — try the API endpoint.
    $apiUrl  = 'https://swudeck.com/api/decks/' . rawurlencode($deckId);
    $data    = SWUFetchDeckJson($apiUrl, ['Accept: application/json']);
    if (!is_array($data)) {
        return SWUDeckError('Could not load the SWUDeck deck. It may be private or unavailable.');
    }

    // SWUDeck returns the standardized JSON format directly.
    return SWUNormalizeStandardJSON($data);
}

// ─── Source: SWUDB ────────────────────────────────────────────────────────────

function SWUImportFromSWUDB($url) {
    // Extract deck ID from URL.
    // Supported patterns:
    //   https://swudb.com/deck/<id>
    //   https://www.swudb.com/deck/<id>
    if (!preg_match('#/deck/([a-zA-Z0-9_-]+)#i', $url, $m)) {
        return SWUDeckError('Could not extract a deck ID from the SWUDB URL.');
    }
    $deckId = $m[1];

    // getDeckJson returns SET_NNN card IDs directly — the correct endpoint for SWUSim.
    // (The /api/deck/ endpoint returns Strapi UUID-based IDs which are not usable here.)
    $apiUrl = 'https://swudb.com/api/getDeckJson/' . rawurlencode($deckId);
    $data   = SWUFetchDeckJson($apiUrl, ['Accept: application/json']);
    if (!is_array($data)) {
        return SWUDeckError('Could not load the SWUDB deck. It may be private or unavailable.');
    }

    return SWUNormalizeStandardJSON($data);
}

// ─── Source: other deck builders (AppCore/SWU/DeckLinkImport.php) ────────────

function SWUImportFromDeckLink($url) {
    $fetched = SWUDeckLinkFetch($url);
    if (!$fetched['success']) {
        return SWUDeckError($fetched['message']);
    }
    $result = SWUNormalizeStandardJSON($fetched['deck']);
    // melee.gg names that matched no card — report them instead of silently shipping a short deck.
    if ($result['success'] && !empty($fetched['unresolved'])) {
        $result['unresolved'] = array_values(array_unique(array_merge($result['unresolved'], $fetched['unresolved'])));
    }
    return $result;
}

// ─── Source: SWUStats / SWUDeck game link ────────────────────────────────────

/**
 * Extract the deck identifier from a SWUStats/SWUDeck deck link.
 *
 * Accepted shapes (in precedence order):
 *   ?gameName=<numericId>          legacy game link
 *   ?gameName=<12-letter code>     the "Karabast import link" variant
 *   /deck/<12-letter code>         the friendly short link ("Copy Link")
 *   <12-letter code>               the bare short code
 *
 * A 12-letter code is passed through verbatim — LoadDeck.php resolves it to the numeric
 * deck id itself (ResolveFriendlyCode), so no lookup is needed on this side.
 * Returns '' when nothing identifiable is present.
 */
function SWUExtractSWUStatsDeckId($url) {
    if (preg_match('/[?&]gameName=(\d+)/', $url, $m))                     return $m[1];
    if (preg_match('/[?&]gameName=([A-Za-z]{12})(?![A-Za-z])/', $url, $m)) return $m[1];
    if (preg_match('#/deck/([A-Za-z]{12})(?![A-Za-z0-9])#', $url, $m))     return $m[1];
    if (preg_match('/^[A-Za-z]{12}$/', trim($url), $m))                    return $m[0];
    return '';
}

function SWUImportFromSWUStats($url) {
    // A SWUStats deck lives as a "game" (?gameName=<numericId>) and is also reachable by its
    // friendly short code (/deck/<code>) — accept either.
    $deckId = SWUExtractSWUStatsDeckId($url);
    if ($deckId === '') {
        return SWUDeckError('Could not extract a deck id or share code from the SWUStats link.');
    }

    // Fetch base follows the link host: swustats.net stays swustats.net; a local/loopback link
    // or a bare share code (dev only) is reached via the Docker host gateway, since "localhost"
    // inside this game container is the container itself, not the host's :3100 SWUDeck mapping.
    $base = 'https://swustats.net';
    if (getenv('DEVENV') === 'true'
        && (preg_match('#^https?://(localhost|127\.0\.0\.1|host\.docker\.internal)(:\d+)?#i', $url)
            || preg_match('/^[A-Za-z]{12}$/', trim($url)))) {
        $base = 'http://host.docker.internal:3100';
    }

    // LoadDeck.php with setId=true returns the standardized SWU JSON (SET_NNN ids) SWUSim expects.
    $apiUrl = $base . '/TCGEngine/APIs/LoadDeck.php?deckID=' . rawurlencode($deckId) . '&format=json&setId=true';
    $data   = SWUFetchDeckJson($apiUrl, ['Accept: application/json']);
    if (!is_array($data)) {
        return SWUDeckError('Could not load the deck from SWUStats. It may be private or unavailable.');
    }

    return SWUNormalizeStandardJSON($data);
}

function SWUNormalizeSWUDBLegacy($data) {
    $leader    = trim((string)($data['leader_id'] ?? ($data['leaderId'] ?? '')));
    $base      = trim((string)($data['base_id']   ?? ($data['baseId']   ?? '')));
    $mainDeck  = [];
    $unresolved = [];

    foreach (($data['cards'] ?? []) as $entry) {
        $cardId   = trim((string)($entry['id'] ?? ($entry['card_id'] ?? '')));
        $quantity = intval($entry['quantity'] ?? ($entry['count'] ?? 1));
        if ($cardId === '' || $quantity <= 0) continue;
        if (!SWUIsAcceptableCardID($cardId)) {
            if (!in_array($cardId, $unresolved)) $unresolved[] = $cardId;
            continue;
        }
        for ($i = 0; $i < $quantity; ++$i) $mainDeck[] = $cardId;
    }

    if ($leader === '' && $base === '' && empty($mainDeck)) {
        return SWUDeckError('The SWUDB response did not contain recognizable SWU cards.');
    }

    return SWUDeckSuccess($leader, $base, $mainDeck, [], $unresolved);
}

// ─── Source: free-text paste ──────────────────────────────────────────────────

/**
 * Parse a free-text SWU deck list.
 *
 * Supported section headers (case-insensitive):
 *   Leader / Leader:
 *   Base / Base:
 *   Deck / Main Deck / Main:
 *   Sideboard:
 *
 * Card lines:  [N]  <name or ID>
 *   e.g.  "3 K-2SO"  or  "1x Sabine Wren (SOR_014)"  or  "SOR_014"
 */
function SWUParseFreeText($text) {
    // Leaders are COLLECTED, not first-wins. A Twin Suns / Team Suns list has two, and this parser
    // used to keep only the first and silently drop the rest — so a Twin Suns deck could not be
    // expressed as text at all, and every such list failed format-checking with "requires exactly 2
    // leaders; found 1". The swudb JSON path (see the `secondleader` handling above) has always
    // returned both, and SWUDeckSuccess already documents $leader as "a single CardID or an array of
    // 2", so this only brings the text path up to a contract the rest of the file already keeps.
    $leaders   = [];
    $base      = '';
    $mainDeck  = [];
    $sideboard = [];
    $unresolved = [];

    $section = 'main';
    $lines = preg_split('/\r?\n/', $text);

    foreach ($lines as $raw) {
        $line = trim($raw);
        if ($line === '') continue;

        // Section headers
        if (preg_match('/^#?\s*(leader)\s*:?\s*$/i', $line)) { $section = 'leader'; continue; }
        if (preg_match('/^#?\s*(base)\s*:?\s*$/i', $line))   { $section = 'base';   continue; }
        if (preg_match('/^#?\s*(sideboard)\s*:?\s*$/i', $line)) { $section = 'sideboard'; continue; }
        if (preg_match('/^#?\s*(deck|main(\s+deck)?)\s*:?\s*$/i', $line)) { $section = 'main'; continue; }
        if ($line[0] === '#') continue; // other comment

        // Try to parse "N card name (optional set id)"
        // Patterns:
        //   "3 K-2SO"
        //   "3x K-2SO"
        //   "1 Sabine Wren (SOR_014)"
        //   "SOR_014"     (bare ID)
        //   "K-2SO"       (bare name)
        $quantity = 1;
        $token    = $line;

        if (preg_match('/^(\d+)x?\s+(.+)$/', $line, $m)) {
            $quantity = intval($m[1]);
            $token    = trim($m[2]);
        }

        // Strip parenthetical set reference, e.g. "(SOR_014)" at end
        $setId = '';
        if (preg_match('/\(([A-Z]{2,5}_\d+)\)\s*$/', $token, $sm)) {
            $setId = $sm[1];
            $token = trim(substr($token, 0, -strlen($sm[0])));
        }

        // Resolve: prefer explicit set ID, then card name lookup, then bare-token-as-ID
        $cardId = null;
        if ($setId !== '' && SWUIsAcceptableCardID($setId)) {
            $cardId = $setId;
        } elseif (SWUIsAcceptableCardID($token)) {
            $cardId = $token;
        } else {
            $cardId = CardNameToID($token);
        }

        if ($cardId === null) {
            if (!in_array($token, $unresolved)) $unresolved[] = $token;
            continue;
        }

        // Place into section
        for ($i = 0; $i < $quantity; ++$i) {
            switch ($section) {
                case 'leader':
                    // Deduped: "2 SOR_001" in a Leader section is one leader listed with a quantity,
                    // never the same leader twice (no format allows that). Two DIFFERENT lines give
                    // two leaders. Not capped here — SWUCheckFormat owns leaderCount, so a 3-leader
                    // list must reach it as 3 and be rejected with a real message.
                    if (!in_array($cardId, $leaders, true)) $leaders[] = $cardId;
                    break;
                case 'base':
                    if ($base === '') $base = $cardId;
                    break;
                case 'sideboard':
                    $sideboard[] = $cardId;
                    break;
                default:
                    $mainDeck[] = $cardId;
            }
        }
    }

    // Collapse to the shape every consumer already handles: a bare CardID for a one-leader deck
    // (unchanged for every standard format), an ARRAY once there are two or more.
    $leader = count($leaders) > 1 ? $leaders : (string)($leaders[0] ?? '');

    if ($leader === '' && $base === '' && empty($mainDeck)) {
        return SWUDeckError('Unable to parse the deck list. Please check the format.');
    }

    return SWUDeckSuccess($leader, $base, $mainDeck, $sideboard, $unresolved);
}

// ─── Helpers ─────────────────────────────────────────────────────────────────

if (!function_exists('IsSWUCardID')) {
function IsSWUCardID($cardId) {
    global $titleData;
    return is_array($titleData) && isset($titleData[$cardId]);
}
}

function SWUFetchDeckJson($url, $headers = []) {
    $ch = curl_init($url);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_TIMEOUT, 10);
    curl_setopt($ch, CURLOPT_FOLLOWLOCATION, true);
    curl_setopt($ch, CURLOPT_MAXREDIRS, 3);
    if (!empty($headers)) {
        curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
    }
    curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
    curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, false);
    $body = curl_exec($ch);
    curl_close($ch); // no-op on PHP 8.5+ but harmless on older versions

    if ($body === false || $body === '') return null;

    $decoded = json_decode($body, true);
    if (is_string($decoded)) $decoded = json_decode($decoded, true);
    return is_array($decoded) ? $decoded : null;
}

function SWUDeckSuccess($leader, $base, $mainDeck, $sideboard, $unresolved, $name = '') {
    // Alias every printing to one the sim implements so reprints (incl. cards
    // printed only in non-implemented sets) play with their real abilities.
    // $leader is a single CardID (standard decks) or an array of 2 (Twin Suns).
    // Ids are first folded onto the dictionary's padding (SWUCanonicalCardID): every import path ends
    // here, so this is the one place that covers them all.
    $resolve = fn($id) => SWUResolveToImplementedPrint(SWUCanonicalCardID($id));
    $resolvedLeader = is_array($leader) ? array_map($resolve, $leader) : $resolve($leader);
    return [
        'success'    => true,
        'message'    => '',
        'name'       => $name,
        'leader'     => $resolvedLeader,
        'base'       => $resolve($base),
        'mainDeck'   => array_map($resolve, $mainDeck),
        'sideboard'  => array_map($resolve, $sideboard),
        'unresolved' => $unresolved,
    ];
}

function SWUDeckError($message) {
    return [
        'success'    => false,
        'message'    => $message,
        'name'       => '',
        'leader'     => '',
        'base'       => '',
        'mainDeck'   => [],
        'sideboard'  => [],
        'unresolved' => [],
    ];
}

// ─── Personal deck stats (Feature B) helpers ──────────────────────────────────

// Deck identity used as the favoritedeck `decklink` key. MUST match SavedDecks save logic.
function SWUComputeDeckIdentity($input) {
    $input = trim((string)$input);
    if ($input === '') return '';
    if (preg_match('#^https?://#i', $input) === 1) return $input;
    return 'raw:' . sha1($input);
}

// Matchup base bucket: Common bases consolidate by color+type; Rare/Special keep their own cardId.
function SWUNormalizeBaseForMatchup($baseId) {
    global $rarityData, $aspectData, $hpData;
    $baseId = (string)$baseId;
    if ($baseId === '') return '';
    if (($rarityData[$baseId] ?? '') !== 'Common') return $baseId;   // rare/special → own entry
    $aspectColors = ['Vigilance'=>'Blue', 'Command'=>'Green', 'Aggression'=>'Red', 'Cunning'=>'Yellow'];
    $asp = $aspectData[$baseId] ?? [];
    if (!is_array($asp)) $asp = [$asp];
    $color = $aspectColors[$asp[0] ?? ''] ?? 'Neutral';
    $hp = intval($hpData[$baseId] ?? 0);
    $tier = ($hp === 28) ? 'Force' : (($hp === 27) ? 'Splash' : ($hp . 'HP'));
    return $color . ' ' . $tier;
}

// Human label for a stored oppBase token (bucket string passes through; cardId → its title).
function SWUMatchupBaseLabel($token) {
    global $titleData;
    $token = (string)$token;
    if (strpos($token, ' ') !== false) return $token;   // bucket like "Green 30HP"
    return $titleData[$token] ?? $token;                // rare base cardId → title
}
