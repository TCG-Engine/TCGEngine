<?php

// ═══════════════════════════════════════════════════════════════════
// SchemaTestRunner — parses GIVEN/WHEN/EXPECT .ref.md files and
// drives GameTestAdapter to run a full or partial SWUSim game.
//
// Pregame (MulliganNo/MulliganYes/ResourceHand commands before the
// first MAIN-phase action) is handled via Option B: the builder
// computes the post-pregame state directly, skipping the DQ chain.
// This requires homogeneous or positionally deterministic decks.
// ═══════════════════════════════════════════════════════════════════

class SchemaRunResult {
    public bool   $passed;
    public string $message;
    public array  $failedExpects;
    public int    $actionsExecuted;

    public function __construct(bool $passed, string $message, array $failedExpects = [], int $actionsExecuted = 0) {
        $this->passed          = $passed;
        $this->message         = $message;
        $this->failedExpects   = $failedExpects;
        $this->actionsExecuted = $actionsExecuted;
    }

    public static function failure(string $msg): self {
        return new self(false, $msg);
    }

    public static function success(int $actionCount): self {
        return new self(true, "All assertions passed ({$actionCount} actions executed).", [], $actionCount);
    }
}

class SchemaTestRunner {

    // ── Public API ───────────────────────────────────────────────────

    /**
     * Run a schema file given a path relative to the repo root.
     */
    public static function runFile(string $repoRelativePath): SchemaRunResult {
        $root     = dirname(__DIR__, 3); // Framework → Tests → SWUSim → repo root
        $fullPath = $root . DIRECTORY_SEPARATOR . ltrim($repoRelativePath, '/\\');
        if (!is_file($fullPath)) {
            return SchemaRunResult::failure("Schema file not found: {$repoRelativePath}");
        }
        return self::runString(file_get_contents($fullPath), basename($repoRelativePath));
    }

    /**
     * Run a schema given its raw markdown content.
     */
    public static function runString(string $content, string $label = 'schema'): SchemaRunResult {
        // Attribution for the action-close ledger (SWUSim/docs/action-close-ownership.md). The label is
        // "<path>::<SectionName>", which is the granularity a triage needs — a double close is reported
        // against the section that produced it, not just "somewhere in the suite".
        $GLOBALS['SWU_LEDGER_CTX'] = $label;
        // Per-section isolation for the action-nesting depth, same reason $playerID is reset:
        // it is a process global, and a section that ends mid-frame would otherwise make every
        // later section unable to close an action.
        $GLOBALS['gSWUActionDepth'] = 0;
        $parsed = self::_parse($content);
        if (!$parsed['ok']) return SchemaRunResult::failure($parsed['error']);

        ['given' => $givenLines, 'when' => $whenLines, 'expect' => $expectLines] = $parsed;

        // Classify WHEN actions: pregame (Mulligan*/ResourceHand before first MAIN action) vs main phase.
        ['pregame' => $pregame, 'main' => $mainActions] = self::_splitPregame($whenLines);

        // Build post-pregame state and load it.
        $builder = self::_buildInitialState($givenLines, $pregame);
        $g = new GameTestAdapter();
        $g->loadState($builder);

        // Advance to MAIN (AutoAdvance fires ActionPhaseStart before the APS→MAIN transition).
        if (!$g->state->isGameOver()) {
            ob_start(); AutoAdvanceAndExecute(); ob_end_clean();
        }

        // Apply post-setup state overrides (must run after AutoAdvanceAndExecute to avoid
        // being overwritten by phase transition logic).
        self::applyPostSetupDirectives($givenLines);

        // SWU-PGN shadow mode (env SWUPGN_SHADOW=1): record this game, one frame per action, and check the fold at the end.
        $shadow = function_exists('SwuPgnShadowOn') && SwuPgnShadowOn();
        if ($shadow) SwuPgnShadowBegin($label);

        // EXPECTERROR:<text> — the section EXPECTS a WHEN step to throw with <text> in its message (e.g. a bare
        // UseUnitAbility on a unit with two usable Actions → "ambiguous"). The steps after it don't run; the other
        // EXPECT lines are still evaluated. Without a matching throw, the section fails.
        $expectError = null;
        foreach ($expectLines as $el) if (preg_match('/^EXPECTERROR:(.+)$/', trim($el), $em)) $expectError = trim($em[1]);
        $expectLines = array_values(array_filter($expectLines, fn($el) => !preg_match('/^EXPECTERROR:/', trim($el))));
        $sawError = false;

        // Execute main-phase actions.
        foreach ($mainActions as $idx => $action) {
            try {
                if ($shadow) SwuPgnShadowAction(fn() => self::_execute($g, $action));
                else self::_execute($g, $action);
            } catch (Throwable $e) {
                if ($expectError !== null && stripos($e->getMessage(), $expectError) !== false) { $sawError = true; break; }
                if ($shadow) SwuPgnShadowEnd();
                $label = "Action " . ($idx + 1) . " [{$action['raw']}]";
                $trace = implode("\n  ", array_map(
                    fn($f) => ($f['file'] ?? '?') . ':' . ($f['line'] ?? '?') . ' → ' . ($f['function'] ?? '?'),
                    array_slice($e->getTrace(), 0, 8)
                ));
                $loc   = $e->getFile() . ':' . $e->getLine();
                return SchemaRunResult::failure("{$label} failed: " . $e->getMessage() . "\n  at {$loc}\n  " . $trace);
            }
        }

        if ($shadow) SwuPgnShadowEnd();

        // Evaluate EXPECT assertions.
        $failures = self::_evalExpect($g, $expectLines);
        if ($expectError !== null && !$sawError) $failures[] = "EXPECTERROR:{$expectError}: no WHEN step threw an error containing '{$expectError}'";
        if (!empty($failures)) {
            return new SchemaRunResult(false, implode("\n", $failures), $failures, count($mainActions));
        }

        return SchemaRunResult::success(count($mainActions));
    }

    /**
     * Split a schema file into one or more test segments.
     *
     * Segments are delimited by a markdown horizontal rule — a line that is
     * exactly "---". Each segment may begin with a single-"#" header giving the
     * test name (TitleCase); "##" section headers are NOT names. A file with no
     * "---" is a single segment (the legacy one-test-per-file case): its optional
     * "#" header is ignored by the parser and the name comes from the filename.
     *
     * @return array<int, array{name: ?string, content: string}>
     */
    public static function splitSegments(string $content): array {
        $chunks   = preg_split('/^\s*---\s*$/m', $content);
        $segments = [];
        foreach ($chunks as $chunk) {
            if (trim($chunk) === '') continue; // ignore empties from leading/trailing/doubled "---"
            // First single-"#" header anywhere in the segment is its name.
            // Excludes "##" section headers and "#//" comments.
            $name = null;
            if (preg_match('/^[ \t]*#(?!#|\/\/)[ \t]*(.+?)[ \t]*$/m', $chunk, $m)) {
                $name = trim($m[1]);
            }
            $segments[] = ['name' => $name, 'content' => $chunk];
        }
        if (empty($segments)) $segments[] = ['name' => null, 'content' => $content];
        return $segments;
    }

    // ── Parsing ──────────────────────────────────────────────────────

    private static function _parse(string $content): array {
        $sections = ['given' => [], 'when' => [], 'expect' => []];
        $current  = null;
        $braceBuf = null;   // non-null while accumulating a multi-line "{ ... }" block (e.g. CommonSetup opts)

        foreach (explode("\n", $content) as $raw) {
            $line = trim($raw);
            if ($braceBuf === null) {
                if ($line === '## GIVEN')  { $current = 'given';  continue; }
                if ($line === '## WHEN')   { $current = 'when';   continue; }
                if ($line === '## EXPECT') { $current = 'expect'; continue; }
            }
            if ($current === null) continue;
            // Strip inline comments.
            $clean = trim(preg_replace('/#.*$/', '', $line));

            // Mid-block: keep folding lines into one logical line until braces balance.
            if ($braceBuf !== null) {
                if ($clean !== '') $braceBuf .= ' ' . $clean;
                if (substr_count($braceBuf, '{') <= substr_count($braceBuf, '}')) {
                    $sections[$current][] = trim($braceBuf);
                    $braceBuf = null;
                }
                continue;
            }

            if ($clean === '') continue;
            // A line that opens more '{' than it closes starts a multi-line block.
            if (substr_count($clean, '{') > substr_count($clean, '}')) {
                $braceBuf = $clean;
                continue;
            }
            $sections[$current][] = $clean;
        }

        // Unterminated block: flush what we have so it surfaces downstream instead of vanishing.
        if ($braceBuf !== null && $current !== null) $sections[$current][] = trim($braceBuf);

        // ⚠ NO GIVEN DIRECTIVES IS AN ERROR, NOT AN EMPTY BOARD. This used to return ok unconditionally,
        // so three different mistakes — no '## GIVEN' heading, the heading with nothing under it, and a
        // GIVEN whose lines are all commented out — all handed _buildInitialState an empty list, which
        // builds the DEFAULT TWO-PLAYER state. In the Test Schema Editor that is a silent 200 and a game
        // id: on screen, two empty arenas and "Card" placeholders, i.e. indistinguishable from a broken
        // board. The owner pasted a Tests/Visual doc (all '#' comments) and got four of them before
        // asking what was wrong. A parse that found no directives has not parsed a schema; say so.
        if (empty($sections['given'])) {
            return ['ok' => false, 'error' =>
                'No GIVEN directives found. A schema needs a "## GIVEN" section with at least one '
                . 'directive (e.g. "CommonSetup: bbw/rrk"). Check the heading is exactly "## GIVEN" and '
                . 'that its lines are not all comments — a Tests/Visual doc is not a loadable schema.'];
        }

        return ['ok' => true] + $sections;
    }

    private static function _parseGiven(array $lines): array {
        // These keys can appear more than once; their values accumulate as arrays.
        static $multiKeys = ['WithP1GroundArena',        'WithP2GroundArena',
                             'WithP3GroundArena',         'WithP4GroundArena',
                             'WithP1SpaceArena',          'WithP2SpaceArena',
                             'WithP3SpaceArena',          'WithP4SpaceArena',
                             'WithP1Hand',                'WithP2Hand',
                             'WithP3Hand',                'WithP4Hand',
                             'WithP1Discard',             'WithP2Discard',
                             'WithP3Discard',             'WithP4Discard',
                             'WithP1Purged',              'WithP2Purged',
                             'WithP3Purged',              'WithP4Purged',
                             'WithP1BaseUpgrade',         'WithP2BaseUpgrade',
                             'WithP3BaseUpgrade',         'WithP4BaseUpgrade',
                             'WithP1BaseCaptive',         'WithP2BaseCaptive',
                             'WithP3BaseCaptive',         'WithP4BaseCaptive',
                             'WithP1GroundArenaUpgrade',  'WithP2GroundArenaUpgrade',
                             'WithP3GroundArenaUpgrade',  'WithP4GroundArenaUpgrade',
                             'WithP1GlobalEffect',        'WithP2GlobalEffect',
                             'WithP3GlobalEffect',        'WithP4GlobalEffect',
                             'WithP3SpaceArenaUpgrade',   'WithP4SpaceArenaUpgrade',
                             'WithP3GroundArenaPilot',    'WithP4GroundArenaPilot',
                             'WithP3SpaceArenaPilot',     'WithP4SpaceArenaPilot',
                             'WithP3GroundArenaCaptive',  'WithP4GroundArenaCaptive',
                             'WithP3SpaceArenaCaptive',   'WithP4SpaceArenaCaptive',
                             'WithP1SpaceArenaUpgrade',   'WithP2SpaceArenaUpgrade',
                             'WithP1GroundArenaPilot',    'WithP2GroundArenaPilot',
                             'WithP1SpaceArenaPilot',     'WithP2SpaceArenaPilot',
                             'WithP1GroundArenaCaptive',  'WithP2GroundArenaCaptive',
                             'WithP1SpaceArenaCaptive',   'WithP2SpaceArenaCaptive',
                             'WithP1GroundArenaControlled', 'WithP2GroundArenaControlled',
                             'WithP3GroundArenaControlled', 'WithP4GroundArenaControlled',
                             'WithP1SpaceArenaControlled',  'WithP2SpaceArenaControlled',
                             'WithP3SpaceArenaControlled',  'WithP4SpaceArenaControlled',
                             'WithP1ResourceControlled',    'WithP2ResourceControlled',
                             'WithP3ResourceControlled',    'WithP4ResourceControlled',
                             'WithP1Deck',                'WithP2Deck',
                             'WithP3Deck',                'WithP4Deck',
                             'WithGameLog',               'WithChat'];
        // List-valued keys accept either one spec per line OR a bracketed, whitespace-separated
        // array on a single line — e.g. "WithP2Deck: [SOR_225 SEC_080 SOR_128]" or
        // "WithP1GroundArena: [ASH_048:1:0 SEC_098:0:3]". Each token becomes its own accumulated
        // entry, so both forms (and a mix) interoperate. Arena/upgrade specs never contain spaces,
        // so whitespace-splitting is safe for them too (a bare single spec splits to one token).
        static $listKeys = ['WithP1Hand', 'WithP2Hand', 'WithP3Hand', 'WithP4Hand',
                            'WithP1Discard', 'WithP2Discard', 'WithP3Discard', 'WithP4Discard',
                            'WithP1Purged', 'WithP2Purged', 'WithP3Purged', 'WithP4Purged',
                            'WithP1Deck', 'WithP2Deck', 'WithP3Deck', 'WithP4Deck',
                            'WithP1GroundArena', 'WithP2GroundArena', 'WithP1SpaceArena', 'WithP2SpaceArena',
                            'WithP3GroundArena', 'WithP4GroundArena', 'WithP3SpaceArena', 'WithP4SpaceArena',
                            'WithP1BaseUpgrade', 'WithP2BaseUpgrade',
                            'WithP3BaseUpgrade', 'WithP4BaseUpgrade',
                            'WithP1BaseCaptive', 'WithP2BaseCaptive',
                            'WithP3BaseCaptive', 'WithP4BaseCaptive',
                            'WithP1GroundArenaUpgrade', 'WithP2GroundArenaUpgrade',
                            'WithP3GroundArenaUpgrade', 'WithP4GroundArenaUpgrade',
                            'WithP1GlobalEffect', 'WithP2GlobalEffect',
                            'WithP3GlobalEffect', 'WithP4GlobalEffect',
                            'WithP1SpaceArenaUpgrade', 'WithP2SpaceArenaUpgrade',
                            'WithP3SpaceArenaUpgrade', 'WithP4SpaceArenaUpgrade',
                            'WithP1GroundArenaPilot', 'WithP2GroundArenaPilot',
                            'WithP3GroundArenaPilot', 'WithP4GroundArenaPilot',
                            'WithP1SpaceArenaPilot', 'WithP2SpaceArenaPilot',
                            'WithP3SpaceArenaPilot', 'WithP4SpaceArenaPilot',
                            'WithP1GroundArenaCaptive', 'WithP2GroundArenaCaptive',
                            'WithP3GroundArenaCaptive', 'WithP4GroundArenaCaptive',
                            'WithP1SpaceArenaCaptive', 'WithP2SpaceArenaCaptive',
                            'WithP3SpaceArenaCaptive', 'WithP4SpaceArenaCaptive',
                            'WithP1GroundArenaControlled', 'WithP2GroundArenaControlled',
                            'WithP3GroundArenaControlled', 'WithP4GroundArenaControlled',
                            'WithP1SpaceArenaControlled', 'WithP2SpaceArenaControlled',
                            'WithP3SpaceArenaControlled', 'WithP4SpaceArenaControlled',
                            'WithP1ResourceControlled', 'WithP2ResourceControlled',
                            'WithP3ResourceControlled', 'WithP4ResourceControlled'];
        $out = [];
        foreach ($lines as $line) {
            if (!str_contains($line, ':')) continue;
            [$k, $v] = array_map('trim', explode(':', $line, 2));
            if (in_array($k, $listKeys, true)) {
                foreach (self::_parseDeckList($v) as $cid) $out[$k][] = $cid;
            } elseif (in_array($k, $multiKeys, true)) {
                $out[$k][] = $v;
            } else {
                self::_assertKnownGivenKey($k);
                $out[$k] = $v;
            }
        }
        return $out;
    }

    // ⚠ A GIVEN key the runner does not consume used to be SILENTLY DROPPED — the parser's final `else`
    // stored anything into $given and nothing ever complained. That is a whole bug class, not a typo
    // nuisance: a section whose premise depends on a mis-keyed directive still RUNS, just against a board
    // that was never set up, and it can sit green for months while asserting the wrong thing (the
    // `myDiscardCardIds` case, and the WithRound wiring that was accepted while doing nothing —
    // both 2026-08). Fail loudly instead.
    //
    // Suffix families are matched per seat rather than listed 4x. Keep in sync when adding a directive.
    // Validate the WithTeams value.
    //
    // ⚠ THE ONLY ACCEPTED VALUE IS 'true'. Team membership is SEAT PARITY (spec §5) —
    // team(seat) = seat % 2 — so red ALWAYS holds seats 1 and 3 and blue 2 and 4. That is not an
    // implementation shortcut: the lobby assigns seats from each team's fixed slots and StartRoom
    // renumbers everyone to table position, so by the time the engine sees the game the split is
    // already decided. There is exactly one possible team arrangement, hence nothing to specify.
    //
    // An earlier draft accepted a "P1+P3;P2+P4" spec. It was deleted as YAGNI: every value it could
    // accept was that one arrangement, and every other value was an error, so it amounted to a large
    // parser guarding a constant.
    //
    // What survives is the part that earns its keep — a specific, teaching error for the spec someone
    // will naturally reach for. "P1+P2;P3+P4" looks entirely reasonable and describes a table that
    // cannot exist, so it must fail loudly rather than quietly build a fixture whose teams disagree
    // with SWUTeamOf().
    private static function _assertValidTeamSpec(string $spec): void {
        $v = strtolower($spec);
        if ($v === 'true' || $v === 'false') return;   // 'false' is the explicit off switch (= omitting the line)
        $hint = (strpos($spec, '+') !== false || strpos($spec, ';') !== false)
            ? " A spec like 'P1+P2;P3+P4' describes a table that cannot exist, and even the correct"
              . " 'P1+P3;P2+P4' is redundant — it is the only arrangement there is."
            : '';
        throw new RuntimeException(
            "WithTeams: '{$spec}' — the only accepted values are 'true' and 'false' (omitting the line"
            . " is the same as 'false'). Team membership is SEAT PARITY (spec §5): red always holds"
            . " seats 1 and 3, blue 2 and 4, because the lobby forces alternating Red/Blue"
            . " seating.{$hint}");
    }

    private static function _assertKnownGivenKey(string $k): void {
        static $scalar = [
            'CommonSetup', 'CommonSetup2P', 'CommonSetup3P', 'CommonSetup4P',
            'SkipPreGame', 'P1OnlyActions', 'P2OnlyActions', 'P3OnlyActions', 'P4OnlyActions',
            'P1LeaderBase', 'P2LeaderBase', 'P3LeaderBase', 'P4LeaderBase',
            'WithActivePlayer', 'WithInitiativePlayer', 'WithInitiativeClaimed', 'WithGamePhase',
            'WithSeatOrder', 'WithLiveSeats', 'WithEliminatedSeats', 'WithDefeatedPlayer',
            'WithPrivateGame', 'WithRound',
            'InitChoice', 'InitRng', 'DeckSeed', 'WithTeams', 'WithAlwaysTwo',
            'WithGameLog', 'WithChat', 'WithHouseRules', 'WithCardPool', 'WithScenario', 'WithScenarioDir', 'WithScenarioSetup',
        ];
        static $perSeat = [
            'Deck', 'Hand', 'Discard', 'Purged', 'Resources', 'Credits', 'Force', 'Base', 'Leader', 'Leader2',
            'GlobalEffect', 'BaseUpgrade', 'BaseCaptive', 'ControlledUnit', 'ResourceControlled',
            'GroundArena', 'SpaceArena',
            'GroundArenaUpgrade', 'SpaceArenaUpgrade', 'GroundArenaPilot', 'SpaceArenaPilot',
            'GroundArenaCaptive', 'SpaceArenaCaptive', 'GroundArenaControlled', 'SpaceArenaControlled',
        ];
        if (in_array($k, $scalar, true)) return;
        if (preg_match('/^P\d+Deck$/', $k)) return;                    // P1Deck / P2Deck (pregame form)
        if (preg_match('/^WithP\d+(.+)$/', $k, $m) && in_array($m[1], $perSeat, true)) return;
        throw new RuntimeException(
            "Unknown GIVEN directive '{$k}' — it would have been silently ignored. "
            . "Check the spelling, or add it to SchemaTestRunner::_assertKnownGivenKey() if it is new.");
    }

    /**
     * Seed the GAME LOG and the CHAT stream — the two streams the board's merged sidebar panel
     * interleaves. Added 2026-09-26 so a log/chat board can be a LOADABLE SCHEMA instead of a CLI
     * fixture; Tests/Visual/Chat_4P_WhisperMatrix.md was the 1-in-5 Visual doc that would not open in
     * the Test Schema Editor, and pasting it silently produced an empty two-seat game.
     *
     *   WithGameLog: TYPE|VISIBILITY|text        e.g. ATTACK|ALL|P1's [[SOR_046|Rebel Trooper]] attacked
     *   WithChat:    SEAT|text                   a public message from that seat
     *   WithChat:    SEAT>TARGETS|text           a whisper, e.g. "2>1,4|P1 and P4 — P3 is the threat"
     *
     * ⚠ WALKS THE RAW ORDERED LINES, NOT _parseGiven's MAP. The panel merges the two streams by
     * TIMESTAMP alone, so the ONLY thing that makes a fixture useful is that chat and log can be
     * declared in the order they should appear. A key→values map cannot express "chat, log, chat" —
     * it would apply each key in its own pass and the board would show two clumps.
     *
     * ⚠ PIPES ARE LIMITED-SPLIT because the TEXT contains them: GameLogCardRef() emits [[id|title]].
     * Same reason AddGameLogEntry() puts its timestamp in field 2 rather than last.
     *
     * ⚠ Both writes go through the functions PRODUCTION calls — AddGameLogEntry() and
     * ChatAppendMessage() (the row builder SubmitChat.php uses) — so neither shape can drift here.
     * The 200µs pause is what guarantees a distinct stamp: entries are stamped to 4 decimal places
     * (100µs), and two entries sharing a stamp make the panel's ordering arbitrary.
     */
    private static function _applyChatAndLogDirectives(array $givenLines): void {
        $seats = function_exists('SeatCountForGame') ? max(2, intval(SeatCountForGame())) : 2;

        foreach ($givenLines as $line) {
            $pos = strpos($line, ':');
            if ($pos === false) continue;
            $key = trim(substr($line, 0, $pos));
            $val = trim(substr($line, $pos + 1));

            if ($key === 'WithGameLog') {
                $parts = explode('|', $val, 3);
                if (count($parts) !== 3 || trim($parts[0]) === '' || trim($parts[1]) === '') {
                    throw new RuntimeException(
                        "WithGameLog needs three '|' fields — TYPE|VISIBILITY|text (e.g. "
                        . "\"ATTACK|ALL|P1's base took 3 damage\"). Got: \"{$val}\"");
                }
                [$type, $vis, $text] = [trim($parts[0]), trim($parts[1]), $parts[2]];
                if ($text === '') throw new RuntimeException("WithGameLog has an empty text field: \"{$val}\"");
                if (!preg_match('/^(ALL|P\d(,P\d)*)$/', $vis)) {
                    throw new RuntimeException(
                        "WithGameLog visibility must be 'ALL' or a seat-tag list like 'P1,P3'. Got: \"{$vis}\"");
                }
                AddGameLogEntry($type, $text, $vis);
                usleep(200);
                continue;
            }

            if ($key !== 'WithChat') continue;

            $parts = explode('|', $val, 2);
            if (count($parts) !== 2) {
                throw new RuntimeException(
                    "WithChat needs a '|' between the sender and the message — SEAT|text, or "
                    . "SEAT>TARGETS|text for a whisper. Got: \"{$val}\"");
            }
            [$who, $text] = [trim($parts[0]), $parts[1]];
            if (trim($text) === '') throw new RuntimeException("WithChat has an empty message: \"{$val}\"");

            $whisperTo  = [];
            $targetSpec = '';
            if (strpos($who, '>') !== false) [$who, $targetSpec] = array_map('trim', explode('>', $who, 2));

            if (!ctype_digit($who) || intval($who) < 1 || intval($who) > $seats) {
                throw new RuntimeException(
                    "WithChat: seat '{$who}' does not exist — this game has {$seats} seat(s).");
            }
            $senderSeat = intval($who);

            if ($targetSpec !== '') {
                // The production parser, so the stored 'to' array is byte-identical to a real whisper's
                // (it rejects self-targets, out-of-range seats and duplicates, and it sorts).
                $whisperTo = function_exists('ChatParseWhisperTargets')
                    ? ChatParseWhisperTargets($targetSpec, $senderSeat, $seats) : null;
                if ($whisperTo === null || count($whisperTo) === 0) {
                    throw new RuntimeException(
                        "WithChat: \"{$targetSpec}\" is not a valid whisper target list for seat "
                        . "{$senderSeat} in a {$seats}-seat game.");
                }
            }

            // A chat row lives in APCu under the GAME's scope token, so this needs a game name and a
            // live APCu. Both hold in the Test Schema Editor (it runs in the web SAPI and allocates the
            // game before building). Under the CLI regression runner neither does — and a directive
            // that silently wrote nothing there is exactly the failure this whole change removes.
            $scope = strval($GLOBALS['gameName'] ?? '');
            if ($scope === '' || !function_exists('ChatAppendMessage')) {
                throw new RuntimeException(
                    'WithChat needs a game scope (a $gameName) and Core/NetworkingLibraries.php. It is '
                    . 'meant for the Test Schema Editor / a Tests/Visual board, not the CLI runner.');
            }
            $label = function_exists('NormalizeViewerIdentity')
                ? NormalizeViewerIdentity((string)$senderSeat, $seats)['label'] : 'P' . $senderSeat;
            if (ChatAppendMessage($scope, (string)$senderSeat, $label, $text, $whisperTo) === 0) {
                throw new RuntimeException(
                    "WithChat could not store a message for game '{$scope}' — APCu is off "
                    . '(the CLI needs -d apc.enable_cli=1) or the scope token is unusable.');
            }
            usleep(200);
        }
    }

    private static function _parseDeckList(string $val): array {
        $val = trim($val, '[] ');
        return array_values(array_filter(preg_split('/\s+/', $val)));
    }

    private static function _parseWhenLine(string $line): ?array {
        // "- P{N}>{Command}" or "- P{N}>{Command}:{args}"
        $stripped = ltrim($line, '- ');
        if (!preg_match('/^P(\d+)>(\w+)(?::(.*))?$/', $stripped, $m)) return null;
        return ['raw' => $line, 'player' => intval($m[1]), 'cmd' => $m[2], 'args' => trim($m[3] ?? '')];
    }

    /**
     * Pregame = any leading Mulligan/ResourceHand actions before the first MAIN action.
     * In-game ResourceHand/ResourcePass (regroup phase) appear after at least one MAIN command
     * and are NOT classified as pregame.
     */
    private static function _splitPregame(array $whenLines): array {
        static $pregameCmds = ['MulliganNo', 'MulliganYes', 'ResourceHand'];
        $pregame = [];
        $main    = [];
        $inMain  = false;

        foreach ($whenLines as $line) {
            $action = self::_parseWhenLine($line);
            if ($action === null) continue;

            if (!$inMain && in_array($action['cmd'], $pregameCmds, true)) {
                $pregame[] = $action;
            } else {
                $inMain = true;
                $main[] = $action;
            }
        }
        return ['pregame' => $pregame, 'main' => $main];
    }

    // ── State Setup ──────────────────────────────────────────────────

    /**
     * SkipPreGame: true  — state is defined entirely by GIVEN directives; no drew-6 math.
     *                      P1Deck/P2Deck describe the literal current deck contents.
     * SkipPreGame: false — Option B: count pregame ResourceHand actions to derive
     *                      post-draw hand/resource/deck counts (homogeneous deck assumed).
     */
    private static function _buildInitialState(array $givenLines, array $pregameActions): GameStateBuilder {
        $given      = self::_parseGiven($givenLines);
        // CommonSetup2P/3P/4P are rewritten into the canonical CommonSetup directive here, and the
        // far-seat codes handed back for the seats CommonSetup itself cannot dress.
        $csFarSeats = self::_normalizeCommonSetupArity($given);
        $skipPre    = strtolower($given['SkipPreGame'] ?? 'false') === 'true';
        if (isset($given['CommonSetup'])) $skipPre = true;

        [$p1LeaderSpec, $p1BaseSpec] = array_pad(explode('/', $given['P1LeaderBase'] ?? '/'), 2, '');
        [$p2LeaderSpec, $p2BaseSpec] = array_pad(explode('/', $given['P2LeaderBase'] ?? '/'), 2, '');
        [$p1Leader, $p1LeaderReady, $p1LeaderDeployed, $p1LeaderEpic] = self::_parseLeaderSpec($p1LeaderSpec);
        [$p2Leader, $p2LeaderReady, $p2LeaderDeployed, $p2LeaderEpic] = self::_parseLeaderSpec($p2LeaderSpec);
        [$p1BaseID, $p1BaseDmg, $p1BaseEpic] = self::_parseBaseSpec($p1BaseSpec);
        [$p2BaseID, $p2BaseDmg, $p2BaseEpic] = self::_parseBaseSpec($p2BaseSpec);

        $p1Deck     = self::_parseDeckList($given['P1Deck'] ?? '');
        $p2Deck     = self::_parseDeckList($given['P2Deck'] ?? '');
        $initPlayer = intval($given['WithInitiativePlayer'] ?? $given['InitChoice'] ?? 1);
        $initClaimed = strtolower($given['WithInitiativeClaimed'] ?? 'false') === 'true';

        $p1Card = $p1Deck[0] ?? '';
        $p2Card = $p2Deck[0] ?? '';

        if ($skipPre) {
            // Deck list is the literal current deck — no drew-6 adjustment.
            $p1HandCount = 0;
            $p2HandCount = 0;
            $p1DeckLeft  = count($p1Deck);
            $p2DeckLeft  = count($p2Deck);
            $resourced   = [1 => 0, 2 => 0];
        } else {
            // Post-pregame: drew D, resourced N → hand = D-N, resources = N, deck = total-D.
            // D defaults to 6 but a player's base or leader may modify the opening draw (JTL_021/028,
            // IC27_006); SWUStartingHandSizeFor is the same helper production's QueuePregameSetup uses.
            $resourced = [1 => 0, 2 => 0];
            foreach ($pregameActions as $a) {
                if ($a['cmd'] === 'ResourceHand') $resourced[$a['player']]++;
            }
            $p1Drew = SWUStartingHandSizeFor((string)$p1BaseID, [(string)$p1Leader]);
            $p2Drew = SWUStartingHandSizeFor((string)$p2BaseID, [(string)$p2Leader]);
            $p1HandCount = max(0, $p1Drew - $resourced[1]);
            $p2HandCount = max(0, $p2Drew - $resourced[2]);
            $p1DeckLeft  = max(0, count($p1Deck) - $p1Drew);
            $p2DeckLeft  = max(0, count($p2Deck) - $p2Drew);
            // This form fills hand, resources AND deck from the FIRST card (homogeneous deck assumed), so a
            // mixed list would silently become a one-card deck. Refuse it rather than mislead.
            foreach ([1 => $p1Deck, 2 => $p2Deck] as $pn => $list) {
                if (count(array_unique($list)) > 1)
                    throw new RuntimeException("P{$pn}Deck: lists different cards, but without SkipPreGame it builds "
                        . "every card from the first one. Use SkipPreGame / CommonSetup (literal deck) or WithP{$pn}Deck:.");
            }
        }

        // WithRound: N — the game's round counter (TurnNumber). CreateGame seeds it at 1 and
        // RegroupPhaseStart increments it, so round 1 is the game's first round. GameStateBuilder has
        // carried WithCurrentRoundBeing() all along but nothing was ever wired to it, so a "while it's the
        // first round" card could not be placed outside round 1 without driving a full regroup.
        // Added 2026-08-26 for HMW_208 Luke Skywalker (Dreaming Farmboy).
        $schemaRound = intval($given['WithRound'] ?? 1);
        if ($schemaRound < 1) throw new RuntimeException("WithRound: must be >= 1, got {$schemaRound}");

        // Start in APS so AutoAdvanceAndExecute fires ActionPhaseStart before MAIN begins.
        $b = (new GameStateBuilder())
            ->WithActivePlayer($initPlayer)
            ->WithInitiativePlayerBeing($initPlayer)
            ->WithGamePhase('APS')
            ->WithCurrentRoundBeing($schemaRound);

        if (!isset($given['CommonSetup'])) {
            $b->MyBase($p1BaseID, $p1BaseDmg, $p1BaseEpic)
              ->MyLeader($p1Leader, $p1LeaderReady, $p1LeaderDeployed, $p1LeaderEpic)
              ->TheirBase($p2BaseID, $p2BaseDmg, $p2BaseEpic)
              ->TheirLeader($p2Leader, $p2LeaderReady, $p2LeaderDeployed, $p2LeaderEpic);
        }

        if ($initClaimed) $b->WithInitiativeClaimed();

        if (isset($given['CommonSetup'])) {
            $csParts     = explode('/', $given['CommonSetup'], 3);
            $csMyCode    = trim($csParts[0] ?? 'grw');
            $csTheirCode = trim($csParts[1] ?? 'grw');
            $csOptsRaw   = trim($csParts[2] ?? '');
            [$csMyOpts, $csTheirOpts] = self::_parseCommonSetupOpts($csOptsRaw);
            CommonSetup($b, $csMyCode, $csTheirCode, $csMyOpts, $csTheirOpts);
        }

        if ($resourced[1] > 0 && $p1Card !== '') $b->FillResourcesForPlayer(1, $p1Card, $resourced[1], true);
        if ($resourced[2] > 0 && $p2Card !== '') $b->FillResourcesForPlayer(2, $p2Card, $resourced[2], true);

        for ($i = 0; $i < $p1HandCount && $p1Card !== ''; $i++) $b->WithCardInHandForPlayer(1, $p1Card);
        for ($i = 0; $i < $p2HandCount && $p2Card !== ''; $i++) $b->WithCardInHandForPlayer(2, $p2Card);

        // SkipPreGame: the list IS the deck, top first (a mixed list used to become N copies of its first card).
        for ($i = 0; $i < $p1DeckLeft && $p1Card !== ''; $i++) $b->WithCardInDeckForPlayer(1, $skipPre ? $p1Deck[$i] : $p1Card);
        for ($i = 0; $i < $p2DeckLeft && $p2Card !== ''; $i++) $b->WithCardInDeckForPlayer(2, $skipPre ? $p2Deck[$i] : $p2Card);

        // Arena units from GIVEN directives.
        foreach ($given['WithP1GroundArena'] ?? [] as $spec) {
            [$cid, $ready, $dmg, $te] = self::_parseUnitSpec($spec);
            $b->WithGroundUnitForPlayer(1, $cid, $ready, $dmg, 0, $te);
        }
        foreach ($given['WithP2GroundArena'] ?? [] as $spec) {
            [$cid, $ready, $dmg, $te] = self::_parseUnitSpec($spec);
            $b->WithGroundUnitForPlayer(2, $cid, $ready, $dmg, 0, $te);
        }
        foreach ($given['WithP1SpaceArena'] ?? [] as $spec) {
            [$cid, $ready, $dmg, $te] = self::_parseUnitSpec($spec);
            $b->WithSpaceUnitForPlayer(1, $cid, $ready, $dmg, 0, $te);
        }
        foreach ($given['WithP2SpaceArena'] ?? [] as $spec) {
            [$cid, $ready, $dmg, $te] = self::_parseUnitSpec($spec);
            $b->WithSpaceUnitForPlayer(2, $cid, $ready, $dmg, 0, $te);
        }
        // Split owner/controller seats (the end state after a control-take: NGOR / Change of Heart).
        // "WithP{n}{Ground|Space}ArenaControlled: CARD:ownerSeat" — CARD sits in P{n}'s arena, CONTROLLED
        // by P{n} but OWNED by ownerSeat, so a return-to-hand sends it to the owner's hand.
        // Seats 3/4 supported since 2026-08-24: a four-seat owner/controller split could not be EXPRESSED
        // before, so any card whose rule turns on controller-vs-owner (TS26_15 C-3P0, the Bounty
        // collector, SHD_161) had no far-seat fixture — the gap was invisible by construction.
        // ⚠ The implicit owner default was `3 - $seat`, a two-seat identity (1↔2) that yields 0 and -1 for
        // seats 3/4. It is now "the lowest OTHER seat", which is byte-identical at two seats and sane
        // above; far-seat tests should still name the owner explicitly rather than lean on it.
        foreach ([1, 2, 3, 4] as $seat) {
            $defOwner = ($seat === 1) ? 2 : 1;
            // Optional 3rd field = status (1 ready / 0 exhausted), defaulting to ready — needed for any
            // "when this unit readies" effect on a unit whose control has changed (JTL_192 In Debt).
            foreach ($given["WithP{$seat}GroundArenaControlled"] ?? [] as $spec) {
                [$cid, $owner, $st] = array_pad(explode(':', $spec), 3, '');
                $b->WithControlledGroundUnitForPlayer($seat, $cid, intval($owner) ?: $defOwner,
                    $st === '' ? true : (intval($st) === 1));
            }
            foreach ($given["WithP{$seat}SpaceArenaControlled"] ?? [] as $spec) {
                [$cid, $owner] = array_pad(explode(':', $spec), 2, '');
                $b->WithControlledSpaceUnitForPlayer($seat, $cid, intval($owner) ?: $defOwner);
            }
            // A resource in P{seat}'s zone OWNED by another seat (e.g. after SHD_122 Arquitens resources an
            // enemy card): "WithP{seat}ResourceControlled: CARD:ownerSeat".
            foreach ($given["WithP{$seat}ResourceControlled"] ?? [] as $spec) {
                [$cid, $owner] = array_pad(explode(':', $spec), 2, '');
                $b->WithControlledResourceForPlayer($seat, $cid, intval($owner) ?: $defOwner);
            }
        }
        // Twin Suns seats 3/4 — plain arena units for storage-layer tests.
        foreach ([3, 4] as $seat) {
            foreach ($given["WithP{$seat}GroundArena"] ?? [] as $spec) {
                [$cid, $ready, $dmg, $te] = self::_parseUnitSpec($spec);
                $b->WithGroundUnitForPlayer($seat, $cid, $ready, $dmg, 0, $te);
            }
            foreach ($given["WithP{$seat}SpaceArena"] ?? [] as $spec) {
                [$cid, $ready, $dmg, $te] = self::_parseUnitSpec($spec);
                $b->WithSpaceUnitForPlayer($seat, $cid, $ready, $dmg, 0, $te);
            }
        }
        // CommonSetup3P/4P far seats: dress seat 3 (and 4) with a base + leader from their 3-char code.
        // ⚠ Runs BEFORE the explicit WithP{n}Base / WithP{n}Leader loops below ON PURPOSE — the builder
        // keys those per seat, so a directive written by hand cleanly overrides the code-derived default
        // instead of colliding with it.
        foreach ($csFarSeats as $seat => $code) {
            CommonSetupFarSeat($b, $seat, $code);
        }
        // Twin Suns seats 3/4 bases (WithP{n}Base: CARDID[:damage]) — seats 1/2 come from CommonSetup.
        foreach ([3, 4] as $seat) {
            if (!isset($given["WithP{$seat}Base"])) continue;
            [$bcid, $bdmg] = array_pad(explode(':', trim($given["WithP{$seat}Base"]), 2), 2, '0');
            $b->WithBaseForPlayer($seat, trim($bcid), intval($bdmg));
        }
        // Twin Suns seats 3/4 leaders (WithP{n}Leader / WithP{n}Leader2: CARDID[:ready[:deployed[:epicUsed]]])
        // — seats 1/2 come from CommonSetup. DEPLOYED far-seat leaders are supported since 2026-08-24:
        // GameStateBuilder now splices a real arena unit and links DeployedUniqueID, mirroring the
        // seats-1/2 path (before that, `deployed` set the flag and created no unit at all).
        foreach ([3, 4] as $seat) {
            if (isset($given["WithP{$seat}Leader"])) {
                $l = self::_parseSecondLeader(trim($given["WithP{$seat}Leader"]));
                $b->WithLeaderForSeat($seat, $l['cardID'], $l['ready'], $l['deployed'], $l['epicUsed']);
            }
            if (isset($given["WithP{$seat}Leader2"])) {
                $l = self::_parseSecondLeader(trim($given["WithP{$seat}Leader2"]));
                $b->WithLeader2ForSeat($seat, $l['cardID'], $l['ready'], $l['deployed'], $l['epicUsed']);
            }
        }
        // Twin Suns Phase 5: a ground unit a seat CONTROLS but does not OWN (mind-control), so
        // elimination-cleanup can be tested. WithP{n}ControlledUnit: CARDID:owner
        foreach ([1, 2, 3, 4] as $seat) {
            if (!isset($given["WithP{$seat}ControlledUnit"])) continue;
            [$ccid, $cown] = array_pad(explode(':', trim($given["WithP{$seat}ControlledUnit"]), 2), 2, '');
            $b->WithControlledGroundUnitForPlayer($seat, trim($ccid), intval($cown));
        }
        // Twin Suns Phase 5: seed a GlobalEffects flag on a seat. WithP{n}GlobalEffect: CARDID
        // ⚠ Repeatable: GlobalEffectCount() is a COUNT, not a boolean, and several engine flags are
        // read as one (SWU_CARDS_PLAYED = "cards played this phase"). Seeding a count of 2 therefore
        // needs the flag listed twice — as two lines or as "[X X]". Before this was a multi-key the
        // second line silently OVERWROTE the first and the seat was left on a count of 1, which reads
        // exactly like the card under test ignoring its own threshold.
        foreach ([1, 2, 3, 4] as $seat) {
            if (!isset($given["WithP{$seat}GlobalEffect"])) continue;
            $flags = $given["WithP{$seat}GlobalEffect"];
            foreach ((is_array($flags) ? $flags : [$flags]) as $flag) {
                $flag = trim((string)$flag);
                if ($flag !== '') $b->WithGlobalEffectForPlayer($seat, $flag);
            }
        }
        // Twin Suns seat lists (single-digit concatenations, e.g. "123"). SeatOrder = clockwise turn
        // order; LiveSeats = non-eliminated subset (defaults to SeatOrder).
        // WithTeams — Team Suns in one directive, replacing the WithP1GlobalEffect: SWU_MODE_TEAMS +
        // WithSeatOrder + WithLiveSeats incantation every team section was repeating by hand.
        // Parsed BEFORE seat order below so it can supply the 4-seat defaults when they are omitted.
        $teamSpec = isset($given['WithTeams']) ? trim($given['WithTeams']) : '';
        if ($teamSpec !== '') self::_assertValidTeamSpec($teamSpec);   // validate FIRST, so a typo cannot pass as "off"
        // WithAlwaysTwo: 1v1|4p — Doubles (docs/superpowers/specs/2026-11-20-swusim-always-two-design.md). Four boards in
        // two teams, so it IMPLIES WithTeams; then the Always Two flags CreateGame sets: SWU_MODE_ALWAYSTWO, plus
        // SWU_ALWAYSTWO_SHARED_SEAT (1v1: one seat plays boards 1+3, the other 2+4) or SWU_ALWAYSTWO_VOTE (4p: partner vote).
        $a2Spec = isset($given['WithAlwaysTwo']) ? strtolower(trim($given['WithAlwaysTwo'])) : '';
        if ($a2Spec !== '') {
            if (!in_array($a2Spec, ['1v1', '4p'], true)) {
                throw new RuntimeException("WithAlwaysTwo: '{$given['WithAlwaysTwo']}' — the only accepted values are '1v1' and '4p'.");
            }
            if ($teamSpec !== '' && strtolower($teamSpec) !== 'true') {
                throw new RuntimeException("WithAlwaysTwo implies WithTeams: true — drop 'WithTeams: {$teamSpec}'.");
            }
            $teamSpec = 'true';
            $b->WithGlobalEffectForPlayer(1, 'SWU_MODE_ALWAYSTWO');
            $b->WithGlobalEffectForPlayer(1, $a2Spec === '1v1' ? 'SWU_ALWAYSTWO_SHARED_SEAT' : 'SWU_ALWAYSTWO_VOTE');
        }
        if (strtolower($teamSpec) === 'true') {
            if (!isset($given['WithSeatOrder'])) $b->WithSeatOrder('1234');
            if (!isset($given['WithLiveSeats'])) $b->WithLiveSeats('1234');
            $b->WithGlobalEffectForPlayer(1, 'SWU_MODE_TEAMS');   // the engine reads it off seat 1
        }
        // CommonSetup3P/4P implies its own seat count, exactly as WithTeams implies four. Supplying the
        // defaults here is most of the point of the directive: a 3-seat fixture that dressed three seats
        // but left SeatOrder at its 2-seat default would run as a 2-player game with a stranded seat 3,
        // and every far-seat assertion in it would be quietly meaningless. An explicit WithSeatOrder /
        // WithLiveSeats still wins — that is how an elimination fixture says "four seats, two alive".
        if (!empty($csFarSeats)) {
            $csOrder = implode('', range(1, count($csFarSeats) + 2));
            if (!isset($given['WithSeatOrder'])) $b->WithSeatOrder($csOrder);
            if (!isset($given['WithLiveSeats'])) $b->WithLiveSeats($csOrder);
        }
        if (isset($given['WithSeatOrder'])) $b->WithSeatOrder(trim($given['WithSeatOrder']));
        if (isset($given['WithLiveSeats'])) $b->WithLiveSeats(trim($given['WithLiveSeats']));
        // WithEliminatedSeats runs the REAL elimination at the end of build(). It is the complement of
        // WithLiveSeats, not a synonym: one is the resulting STATE, the other is the ACTION plus its
        // board cleanup. Giving both lets a fixture claim a live-seat list that the elimination then
        // contradicts, so refuse rather than silently pick a winner between them.
        if (isset($given['WithEliminatedSeats'])) {
            if (isset($given['WithLiveSeats'])) {
                throw new RuntimeException(
                    "WithEliminatedSeats and WithLiveSeats are mutually exclusive: the first DERIVES the "
                    . "live-seat list by eliminating, the second states it outright. Keep one.");
            }
            $elim = trim($given['WithEliminatedSeats']);
            if (!preg_match('/^[1-4]+$/', $elim)) {
                throw new RuntimeException(
                    "WithEliminatedSeats takes a digit string of seats, e.g. '3' or '34' — got '{$elim}'.");
            }
            $b->WithEliminatedSeats($elim);
        }

        // Explicit hand cards (multi-value: WithP1Hand / WithP2Hand).
        // Explicit hand / discard / deck cards (multi-value). Seats 3/4 (Twin Suns) supported.
        foreach ([1, 2, 3, 4] as $pn) {
            foreach ($given["WithP{$pn}Hand"] ?? [] as $cid) $b->WithCardInHandForPlayer($pn, trim($cid));
            foreach ($given["WithP{$pn}Discard"] ?? [] as $cid) $b->WithCardInDiscardForPlayer($pn, trim($cid));
            foreach ($given["WithP{$pn}Purged"] ?? [] as $cid) $b->WithCardInPurgedForPlayer($pn, trim($cid));
            foreach ($given["WithP{$pn}Deck"] ?? [] as $cid) $b->WithCardInDeckForPlayer($pn, trim($cid));
        }

        // Units ARRESTED and held under a base (WithP{n}BaseCaptive: CARD_ID[:owner], owner defaults to
        // the other seat). ⚠ A base captive is NOT a subcard — it is a "SWU_BASECAPTIVE|CardID|owner"
        // flag in the CAPTURING player's GlobalEffects (see _SWUBaseCaptureUnit), drained at
        // RegroupPhaseStart. Seeding it directly exists because you cannot otherwise build a
        // multi-arrest board in Twin Suns: a seat gets one action per turn, and letting the other
        // seats pass to come back round reaches the regroup phase, which rescues every captive.
        foreach ([1, 2, 3, 4] as $pn) {
            foreach ($given["WithP{$pn}BaseCaptive"] ?? [] as $spec) {
                foreach (explode(',', trim($spec)) as $one) {
                    $one = trim($one); if ($one === '') continue;
                    $bits   = explode(':', $one);
                    $cid    = trim($bits[0]);
                    $owner  = isset($bits[1]) ? intval($bits[1]) : ($pn === 1 ? 2 : 1);
                    // ⚠ Through the BUILDER, not a direct AddGlobalEffects: the game is not
                    // materialised at this point, so writing straight to the zone is a silent no-op.
                    if ($cid !== '') $b->WithGlobalEffectForPlayer($pn, 'SWU_BASECAPTIVE|' . $cid . '|' . $owner);
                }
            }
        }
        // FORTIFY upgrades attached to a BASE (WithP{n}BaseUpgrade: CARD_ID). No index — a base is a
        // single host, unlike an arena which needs idx:CARD_ID.
        // Seats 3/4 supported since 2026-08-24 (Twin Suns harness sweep).
        foreach ([1, 2, 3, 4] as $pn) {
            foreach ($given["WithP{$pn}BaseUpgrade"] ?? [] as $spec) {
                foreach (explode(',', trim($spec)) as $cid) {
                    $cid = trim($cid);
                    if ($cid !== '') $b->WithUpgradeOnBaseForPlayer($pn, $cid);
                }
            }
        }

        // Initial upgrades on arena units (multi-value: WithP{n}{Ground|Space}ArenaUpgrade: idx:CARD_ID).
        // ⚠ Seats 3/4 supported since 2026-08-24. Until then a FAR-SEAT unit could not carry an upgrade at
        // all — no Experience token, no Shield, no attachment — so any four-seat assertion about a
        // buffed/upgraded far-seat unit was unwritable by construction.
        foreach ([1, 2, 3, 4] as $pn) {
            foreach (['Ground', 'Space'] as $arenaType) {
                $key    = "WithP{$pn}{$arenaType}ArenaUpgrade";
                $byUnit = [];
                foreach ($given[$key] ?? [] as $spec) {
                    [$idxStr, $cardID] = array_pad(explode(':', trim($spec), 2), 2, '');
                    $byUnit[intval($idxStr)][] = trim($cardID);
                }
                $method = "WithUpgradesOn{$arenaType}UnitForPlayer";
                foreach ($byUnit as $unitIdx => $cardIDs) {
                    $upgrades = array_map(fn($cid) => GameStateBuilder::Upgrade($cid, $pn), $cardIDs);
                    $b->$method($pn, $unitIdx, $upgrades);
                }
            }
        }

        // Initial PILOT upgrades on arena units (WithP{n}{Ground|Space}ArenaPilot: idx:CARD_ID).
        // Same wiring as ArenaUpgrade but flags IsPilot=true, so the host counts as occupied
        // (SWUVehiclePilotCount) — the honest way to pre-seat a piloted Vehicle.
        foreach ([1, 2, 3, 4] as $pn) {
            foreach (['Ground', 'Space'] as $arenaType) {
                $key    = "WithP{$pn}{$arenaType}ArenaPilot";
                $byUnit = [];
                foreach ($given[$key] ?? [] as $spec) {
                    [$idxStr, $cardID] = array_pad(explode(':', trim($spec), 2), 2, '');
                    $byUnit[intval($idxStr)][] = trim($cardID);
                }
                $method = "WithUpgradesOn{$arenaType}UnitForPlayer";
                foreach ($byUnit as $unitIdx => $cardIDs) {
                    $pilots = array_map(function($cid) use ($pn) {
                        $u = GameStateBuilder::Upgrade($cid, $pn);
                        $u['IsPilot'] = true;
                        return $u;
                    }, $cardIDs);
                    $b->$method($pn, $unitIdx, $pilots);
                }
            }
        }

        // Initial CAPTIVE units held by an arena unit (WithP{n}{Ground|Space}ArenaCaptive: idx:CARD_ID).
        // Seeds a captured-unit subcard (IsCaptive=true) on the captor at $unitIdx, OWNED by the OTHER
        // player (captives are enemy units) — so a rescue (CR 8.34.4, e.g. JTL_050 Phantom II leaving play
        // as a unit) returns it to that owner's arena. The only harness way to pre-seat a captive.
        // Seats 3/4 supported since 2026-08-24. The owner defaults to "the lowest OTHER seat", which is
        // byte-identical at two seats but does NOT identify WHICH enemy above two seats — so the spec
        // takes an optional third field: "idx:CARD_ID[:ownerSeat]" (added 2026-08-26 for TWI_187 Cad
        // Bane, whose On Attack offers the rescue only to a captive's OWNER).
        foreach ([1, 2, 3, 4] as $pn) {
            $defaultOwner = ($pn === 1) ? 2 : 1;
            foreach (['Ground', 'Space'] as $arenaType) {
                $key    = "WithP{$pn}{$arenaType}ArenaCaptive";
                $byUnit = [];
                foreach ($given[$key] ?? [] as $spec) {
                    [$idxStr, $cardID, $ownerStr] = array_pad(explode(':', trim($spec), 3), 3, '');
                    $owner = (trim($ownerStr) === '') ? $defaultOwner : intval(trim($ownerStr));
                    if ($owner === $pn) {
                        throw new RuntimeException("{$key}: a captive cannot be owned by its own captor (seat {$pn})");
                    }
                    $byUnit[intval($idxStr)][] = ['cardID' => trim($cardID), 'owner' => $owner];
                }
                $method = "WithUpgradesOn{$arenaType}UnitForPlayer";
                foreach ($byUnit as $unitIdx => $rows) {
                    $captives = array_map(function($row) use ($pn) {
                        $c = GameStateBuilder::Upgrade($row['cardID'], $row['owner']); // Owner = the captive's owner
                        $c['Controller'] = $pn;                          // controlled/guarded by the captor
                        $c['IsCaptive']  = true;
                        return $c;
                    }, $rows);
                    $b->$method($pn, $unitIdx, $captives);
                }
            }
        }

        // Defeated players (sets gWinner + max base damage).
        foreach (explode(',', $given['WithDefeatedPlayer'] ?? '') as $dpStr) {
            $dp = intval(trim($dpStr));
            if ($dp > 0) $b->WithDefeatedPlayer($dp);
        }

        // The Force token (CR §37): WithP{n}Force: true → that player controls their Force token.
        // Seats 3/4 supported since 2026-08-24.
        foreach ([1, 2, 3, 4] as $pn) {
            if (strtolower($given["WithP{$pn}Force"] ?? 'false') === 'true') $b->WithForceForPlayer($pn);
        }

        // Explicit resource fill.
        // Single group:  "WithP1Resources: N:cardID"
        // Multi-group:   "WithP1Resources: 1:SHD_089:0,7:SOR_095"  (count:cardID[:status], status 0=exhausted 1=ready)
        // Seats 3/4 (Twin Suns) are supported for N-player tests.
        foreach ([1, 2, 3, 4] as $pn) {
            $key = "WithP{$pn}Resources";
            if (isset($given[$key])) {
                $groups = explode(',', trim($given[$key]));
                foreach ($groups as $group) {
                    $parts    = explode(':', trim($group));
                    $n        = max(0, intval($parts[0]));
                    $fillCard = trim($parts[1] ?? 'SOR_095') ?: 'SOR_095';
                    $allReady = isset($parts[2]) ? (intval($parts[2]) === 1) : true;
                    if ($n > 0) $b->FillResourcesForPlayer($pn, $fillCard, $n, $allReady);
                }
            }
        }

        // Credit tokens (CR §3.13): "WithP1Credits: N" creates N Credit tokens (LAW_T01) in the
        // player's resource zone. They are created via the resource fill but are NOT resources —
        // SWUResourceCount/SWUExhaustResources skip them, and they accumulate AFTER any real
        // resources filled above (so their mzID index = realResourceCount + offset).
        // Twin Suns: seats 3/4 need credits too, or a four-seat "an enemy Credit token" assertion cannot
        // be WRITTEN — the fifth two-seat limit this sweep found in the harness itself, after
        // P#DISCARDUNIT, WithP3/P4Base, PlayFromOpponentDiscard's missing seat, and the absent
        // unit-action offer assertion.
        foreach ([1, 2, 3, 4] as $pn) {
            $key = "WithP{$pn}Credits";
            if (isset($given[$key])) {
                $n = max(0, intval(trim($given[$key])));
                if ($n > 0) $b->FillResourcesForPlayer($pn, 'LAW_T01', $n, true);
            }
        }

        return $b;
    }

    // Twin Suns: parse a second-leader spec "CARDID[:ready[:deployed[:epicUsed]]]".
    private static function _parseSecondLeader(string $val): array {
        $p = array_map('trim', explode(':', $val));
        return [
            'cardID'   => $p[0] ?? '',
            'ready'    => !isset($p[1]) || $p[1] === '1' || $p[1] === 'true',
            'deployed' => isset($p[2]) && ($p[2] === '1' || $p[2] === 'true'),
            'epicUsed' => isset($p[3]) && ($p[3] === '1' || $p[3] === 'true'),
        ];
    }

    /**
     * Rewrite CommonSetup2P/3P/4P into the canonical `CommonSetup` directive, and return the far-seat
     * codes (seat => 3-char code) that CommonSetup itself cannot place.
     *
     *   CommonSetup2P: a/b[/{opts}]        — a pure ALIAS for CommonSetup. Same behaviour, but a
     *                                        4-seat file reads better when every section states its
     *                                        arity instead of leaving 2P as the unmarked default.
     *   CommonSetup3P: a/b/c[/{opts}]      — also dresses seat 3, and defaults SeatOrder/LiveSeats "123"
     *   CommonSetup4P: a/b/c/d[/{opts}]    — also dresses seat 4, and defaults them to "1234"
     *
     * The `{opts}` block is unchanged and still addresses seats 1-2 as my/their; a far seat is
     * customised with the existing WithP{n}Base / WithP{n}Leader / WithP{n}Resources directives, which
     * are applied later and therefore override the code-derived defaults.
     *
     * ⚠ WHY THE FAR SEATS NEED DRESSING AT ALL: a seat with no base and no leader has no aspects, pays
     * the full aspect penalty on every card, and a play it cannot afford is a SILENT NO-OP. In a
     * turn-order fixture that is indistinguishable from a skipped turn — it cost a real
     * mis-investigation before these directives existed.
     */
    private static function _normalizeCommonSetupArity(array &$given): array {
        $present = array_values(array_filter(
            ['CommonSetup', 'CommonSetup2P', 'CommonSetup3P', 'CommonSetup4P'],
            fn($k) => isset($given[$k])
        ));
        if (count($present) > 1) {
            throw new InvalidArgumentException(
                "GIVEN names " . implode(' and ', $present) . " — use exactly one. They are the same"
                . " directive at different arities, so two of them describe two different tables.");
        }
        if (empty($present) || $present[0] === 'CommonSetup') return [];

        $key   = $present[0];
        $arity = intval(substr($key, strlen('CommonSetup'), 1));   // 2, 3 or 4
        // Split off an optional trailing {opts} block first: it may itself contain '/' inside a card id
        // or a nested value, so the arity split must not see it.
        $raw   = trim((string)$given[$key]);
        $opts  = '';
        $brace = strpos($raw, '{');
        if ($brace !== false) {
            $opts = trim(substr($raw, $brace));
            $raw  = rtrim(substr($raw, 0, $brace), " \t/");
        }
        $codes = array_map('trim', explode('/', $raw));
        if (count($codes) !== $arity) {
            throw new InvalidArgumentException(
                "{$key} expects exactly {$arity} aspect codes separated by '/', got " . count($codes)
                . " (" . implode(', ', array_map(fn($c) => "'{$c}'", $codes)) . "). One per seat, in seat"
                . " order. Add an {opts} block after them if you need it.");
        }
        unset($given[$key]);
        $given['CommonSetup'] = $codes[0] . '/' . $codes[1] . ($opts !== '' ? '/' . $opts : '');

        $far = [];
        for ($seat = 3; $seat <= $arity; $seat++) $far[$seat] = $codes[$seat - 1];
        return $far;
    }

    // Parse "{key:val;key:val}" opts block from CommonSetup directive.
    // Returns [$myOpts, $theirOpts] arrays keyed for CommonSetup().
    private static function _parseCommonSetupOpts(string $raw): array {
        $raw = trim($raw, '{} ');
        if ($raw === '') return [[], []];

        $myOpts    = [];
        $theirOpts = [];

        foreach (explode(';', $raw) as $entry) {
            $entry = trim($entry);
            if ($entry === '') continue;
            $colonPos = strpos($entry, ':');
            if ($colonPos === false) continue;
            $key = trim(substr($entry, 0, $colonPos));
            $val = trim(substr($entry, $colonPos + 1));

            switch ($key) {
                case 'myResources':
                    $myOpts['resourceCount'] = intval($val);
                    break;
                case 'theirResources':
                    $theirOpts['resourceCount'] = intval($val);
                    break;
                // Leader override with optional inline params, mirroring the P1LeaderBase leader spec
                // plus a 4th damage field:  myLeader: CARDID[:ready[:deployed[:epicUsed[:damage]]]]
                //   ready    1=ready (default) / 0=exhausted
                //   deployed 1=deploy as a REAL linked ground-arena leader unit (deployMode='unit')
                //   epicUsed 1=Epic deploy already used
                //   damage   damage on the deployed leader UNIT (only meaningful when deployed=1)
                // Each field is optional; bare `myLeader: CARDID` is unchanged. Individual opts
                // (myLeaderReady/myLeaderDeployed/...) still work and override per-key if also present.
                case 'myLeader':
                    self::_applyLeaderParams($myOpts, $val);
                    break;
                case 'theirLeader':
                    self::_applyLeaderParams($theirOpts, $val);
                    break;
                // Twin Suns second leader:  myLeader2: CARDID[:ready[:deployed[:epicUsed]]]
                // (undeployed by default; tests usually deploy it live in WHEN). Stored for CommonSetup.
                case 'myLeader2':
                    $myOpts['leader2'] = self::_parseSecondLeader($val);
                    break;
                case 'theirLeader2':
                    $theirOpts['leader2'] = self::_parseSecondLeader($val);
                    break;
                case 'myBase':         // override the code-derived base with an explicit cardID
                    $myOpts['baseCardID'] = trim($val);
                    break;
                case 'theirBase':
                    $theirOpts['baseCardID'] = trim($val);
                    break;
                case 'handCardIds':     // legacy alias; prefer 'myhandCardIds' going forward
                case 'myhandCardIds':
                    $myOpts['handCardIds'] = array_map('trim', explode(',', $val));
                    break;
                case 'theirHandCardIds': // legacy alias; prefer 'theirhandCardIds' going forward
                case 'theirhandCardIds':
                    $theirOpts['handCardIds'] = array_map('trim', explode(',', $val));
                    break;
                case 'discardCardIds':
                    $myOpts['discardCardIds'] = array_map('trim', explode(',', $val));
                    break;
                case 'theirDiscardCardIds':
                    $theirOpts['discardCardIds'] = array_map('trim', explode(',', $val));
                    break;
                // The BASE's once-per-game Epic Action. CommonSetup already forwards
                // baseEpicActionUsed to MyBase()/TheirBase(); only the option to set it was missing.
                case 'myBaseEpicUsed':
                    $myOpts['baseEpicActionUsed'] = $val === '1' || $val === 'true';
                    break;
                case 'theirBaseEpicUsed':
                    $theirOpts['baseEpicActionUsed'] = $val === '1' || $val === 'true';
                    break;
                case 'myBaseDamage':
                    $myOpts['baseDamage'] = intval($val);
                    break;
                case 'theirBaseDamage':
                    $theirOpts['baseDamage'] = intval($val);
                    break;
                case 'myLeaderDeployed':       // deploy as a real ground-arena leader unit
                    $myOpts['leaderDeployed'] = $val === '1' || $val === 'true';
                    break;
                case 'theirLeaderDeployed':
                    $theirOpts['leaderDeployed'] = $val === '1' || $val === 'true';
                    break;
                case 'myLeaderDeployedPilot':  // deploy as a Pilot upgrade on the first friendly unit
                    $myOpts['leaderDeployedPilot'] = $val === '1' || $val === 'true';
                    break;
                case 'theirLeaderDeployedPilot':
                    $theirOpts['leaderDeployedPilot'] = $val === '1' || $val === 'true';
                    break;
                case 'myLeaderFlipped':        // TWI_017 "Flipatine": Deployed flag WITHOUT board presence
                    $myOpts['leaderFlipped'] = $val === '1' || $val === 'true';
                    break;
                case 'theirLeaderFlipped':
                    $theirOpts['leaderFlipped'] = $val === '1' || $val === 'true';
                    break;
                // NOTE: leader READY is set via the inline "myLeader: CID:ready:..." form (its 2nd
                // field), not a standalone opt. A normal deployed leader always has board presence
                // (use myLeaderDeployed / myLeaderDeployedPilot); the ONE exception is a double-leader-face
                // flip card (TWI_017), whose "Deployed" is just the flipped side with no arena unit —
                // seed that state with myLeaderFlipped.
                case 'myLeaderEpicUsed':
                    $myOpts['leaderEpicActionUsed'] = $val === '1' || $val === 'true';
                    break;
                case 'theirLeaderEpicUsed':
                    $theirOpts['leaderEpicActionUsed'] = $val === '1' || $val === 'true';
                    break;
            }
        }

        return [$myOpts, $theirOpts];
    }

    // Parse `CARDID[:ready[:deployed[:epicUsed[:damage[:indexOverride]]]]]` from a myLeader/theirLeader
    // opt into the side's opts array. Only fields actually present are written (so a bare CARDID leaves
    // ready/etc. at their CommonSetup defaults). The 6th field, indexOverride, is the ground-arena index
    // to insert a REGULAR-deploy (deployed=1) leader unit at, shifting the other WithP{n}GroundArena
    // units up; ignored unless deployed as a unit.
    private static function _applyLeaderParams(array &$opts, string $val): void {
        $p = array_map('trim', explode(':', $val));
        $opts['leaderCardID'] = $p[0];
        $truthy = fn($s) => $s === '1' || $s === 'true';
        if (isset($p[1]) && $p[1] !== '') $opts['leaderReady']          = $truthy($p[1]);
        if (isset($p[2]) && $truthy($p[2])) $opts['leaderDeployed']      = true;  // deployMode='unit'
        if (isset($p[3]) && $truthy($p[3])) $opts['leaderEpicActionUsed'] = true;
        if (isset($p[4]) && $p[4] !== '') $opts['leaderDamage']          = intval($p[4]);
        if (isset($p[5]) && $p[5] !== '') $opts['leaderIndexOverride']   = intval($p[5]);
    }

    // "SOR_024"     → ['SOR_024', 0,  epicActionUsed:false]
    // "SOR_024:27"  → ['SOR_024', 27, epicActionUsed:false]
    // "SOR_022:0:1" → ['SOR_022', 0,  epicActionUsed:true]   (3rd field: base Epic Action used)
    private static function _parseBaseSpec(string $spec): array {
        $parts        = explode(':', trim($spec));
        $cardId       = trim($parts[0]);
        $damage       = isset($parts[1]) ? intval($parts[1]) : 0;
        $epicUsed     = isset($parts[2]) ? (intval($parts[2]) === 1) : false;
        return [$cardId, $damage, $epicUsed];
    }

    // The exact legal-target set of a pending target-choice decision, as an array of candidate mzIDs.
    // A target choice stores its candidates in Param as an '&'-joined mzID list; MZMULTICHOOSE prefixes
    // it with "min|max|" (e.g. "1|2|theirGroundArena-0&theirSpaceArena-1"). Non-target decisions
    // (OPTIONCHOOSE labels, YESNO, TOPDECKSEARCH) return [] — SELECTABLE asserts don't apply to them.
    // ── Game-log entry fields ────────────────────────────────────────────────
    // A log entry is `type|visibility|@<microtime>|text`, and the TEXT ITSELF CONTAINS PIPES
    // (GameLogCardRef emits `[[id|title]]`), so it can only be read with the engine's own parser.
    // The four LOG assertions used to do `explode('|', $entry, 3)` and take field 2 as the text, which
    // was right until the timestamp was inserted (a54a2ef5, 2026-09-25) and then silently returned
    // "@1790430211.6202|P1's …" as the text. Substring needles kept matching, so nothing went red —
    // only the failure messages gave it away — but any needle meant to sit at the START of a line was
    // quietly unmatchable, and that is exactly what the two WIN/undo reds needed to express.
    // ⚠ Guarded by function_exists so the framework still loads if it is ever used without the engine.
    private static function _logField(string $entry, string $field): string {
        if (function_exists('SWUParseGameLogEntry')) {
            $p = SWUParseGameLogEntry($entry);
            return (string)($p[$field] ?? '');
        }
        $p = explode('|', $entry, 3);                     // legacy 3-field fallback
        return (string)($field === 'visibility' ? ($p[1] ?? 'ALL') : ($p[2] ?? ''));
    }
    private static function _logText(string $entry): string { return self::_logField($entry, 'text'); }

    private static function _selectableTargets(object $pending): array {
        $type  = strtoupper((string)($pending->Type ?? ''));
        // MZSPLITASSIGN ("total|target[:cap]&…|MODE|STEP"): its assignable targets are the pool. Added
        // 2026-09-14 so a divided/stepped assignment's pool can be asserted like any other offer.
        if ($type === 'MZSPLITASSIGN') {
            $segs = explode('|', (string)($pending->Param ?? ''));
            return array_values(array_filter(array_map(fn($s) => trim(explode(':', $s)[0]),
                explode('&', $segs[1] ?? '')), fn($s) => $s !== '' && $s !== '-'));
        }
        if (!in_array($type, ['MZCHOOSE', 'MZMAYCHOOSE', 'MZMULTICHOOSE'], true)) return [];
        $param = (string)($pending->Param ?? '');
        if ($type === 'MZMULTICHOOSE' && preg_match('/^\d+\|\d+\|(.*)$/s', $param, $mm)) $param = $mm[1];
        return array_values(array_filter(array_map('trim', explode('&', $param)), fn($s) => $s !== '' && $s !== '-'));
    }

    // "SOR_014"       → ['SOR_014', ready:true,  deployed:false, epicActionUsed:false]
    // "SOR_014:0"     → ['SOR_014', ready:false, deployed:false, epicActionUsed:false]
    // "SOR_014:1:1"   → ['SOR_014', ready:true,  deployed:true,  epicActionUsed:false]
    // "SOR_014:0:0:1" → ['SOR_014', ready:false, deployed:false, epicActionUsed:true]
    private static function _parseLeaderSpec(string $spec): array {
        $parts        = explode(':', trim($spec));
        $cardId       = trim($parts[0]);
        $ready        = isset($parts[1]) ? (intval($parts[1]) === 1) : true;
        $deployed     = isset($parts[2]) ? (intval($parts[2]) === 1) : false;
        $epicActionUsed = isset($parts[3]) ? (intval($parts[3]) === 1) : false;
        return [$cardId, $ready, $deployed, $epicActionUsed];
    }

    // "SOR_095:1:3" → ['SOR_095', ready:true,  damage:3]
    // "SOR_095:0"   → ['SOR_095', ready:false, damage:0]
    // "SOR_095"     → ['SOR_095', ready:true,  damage:0]
    // "CID"  |  "CID:ready"  |  "CID:ready:dmg"  |  "CID:ready:dmg:eff1~eff2"
    // 4th field = active TurnEffects on the unit ('~'-delimited, e.g. a granted keyword like
    // LOF_045 / SENTINEL^SEC_041 / RESTORE-1@attack^JTL_097). Returns "-" (none) when absent.
    private static function _parseUnitSpec(string $spec): array {
        $parts  = explode(':', trim($spec));
        $cardId = trim($parts[0]);
        $ready  = isset($parts[1]) ? (intval($parts[1]) === 1) : true;
        $damage = isset($parts[2]) ? intval($parts[2]) : 0;
        $turnEffects = (isset($parts[3]) && $parts[3] !== '') ? trim($parts[3]) : '-';
        return [$cardId, $ready, $damage, $turnEffects];
    }

    // ── Execution ────────────────────────────────────────────────────

    private static function _execute(GameTestAdapter $g, array $action): void {
        $player = $action['player'];
        $cmd    = $action['cmd'];
        $args   = $action['args'];

        switch ($cmd) {
            case 'PlayHand':
                $g->playCardFromHand($player, intval($args));
                break;

            case 'AttackGroundArena': {
                [$unitIdx, $target] = array_pad(explode(':', $args, 2), 2, '');
                $atk = "myGroundArena-" . intval($unitIdx);
                // Twin Suns: 'P<seat>G<idx>' / 'P<seat>S<idx>' / 'P<seat>B' names a SPECIFIC opponent's
                // unit/base in an N-player game (union targets).
                // Else 'BASE' → the one opponent's base; a full mzID ('theirSpaceArena-2') is taken as-is;
                // 'S<idx>' → cross-arena space (JTL_259); a bare number → this arena; empty → index 0.
                // '?' → declare the attack and leave the target picker PENDING, so EXPECT can assert the
                // offered pool (P<n>SELECTABLEEXACT) — the only way to show a target is NOT offered, since
                // naming an unoffered target throws.
                if ($target === '?')                     $def = '';
                elseif (($pt = _twSchemaSeatTarget($target)) !== null) $def = $pt;
                elseif ($target === 'BASE')              $def = 'theirBase-0';
                elseif (_schemaIsFullMzID($target))      $def = $target;
                elseif (str_starts_with($target, 'S'))   $def = 'theirSpaceArena-' . intval(substr($target, 1));
                else                                     $def = 'theirGroundArena-' . _schemaAttackIdx($target);
                $g->declareAttack($player, $atk, $def);
                break;
            }

            case 'AttackSpaceArena': {
                [$unitIdx, $target] = array_pad(explode(':', $args, 2), 2, '');
                $atk = "mySpaceArena-" . intval($unitIdx);
                // Twin Suns 'P<seat>...' seat-specific target (see AttackGroundArena).
                // Else 'BASE' → the one opponent's base; a full mzID is taken as-is; 'G<idx>' →
                // cross-arena ground (Strafing Gunship); a bare number → this arena; empty → index 0;
                // '?' → leave the target picker pending (see AttackGroundArena).
                if ($target === '?')                     $def = '';
                elseif (($pt = _twSchemaSeatTarget($target)) !== null) $def = $pt;
                elseif ($target === 'BASE')             $def = 'theirBase-0';
                elseif (_schemaIsFullMzID($target))     $def = $target;
                elseif (str_starts_with($target, 'G'))   $def = 'theirGroundArena-' . intval(substr($target, 1));
                else                                     $def = 'theirSpaceArena-' . _schemaAttackIdx($target);
                $g->declareAttack($player, $atk, $def);
                break;
            }

            case 'Pass':
                $g->passAction($player);
                break;

            case 'UndoCycle':
                // SaveVersion→LoadVersion round-trip (a mid-game undo). Reconstructs every zone object
                // via LoadVersion — regression guard for the relative-Location / owner-PlayerID invariant.
                $g->undoCycle($player);
                break;

            case 'Claim':
                $g->takeInitiative($player);
                break;

            case 'TakeCounter':   // Twin Suns: PN>TakeCounter:blast | PN>TakeCounter:plan
                $g->takeCounter($player, trim((string)$args));
                break;

            case 'EliminateSeat': {
                // Twin Suns Phase 5 (test-only): eliminate a seat directly.
                //   - P{n}>EliminateSeat:S        (killer = null → no heal)
                //   - P{n}>EliminateSeat:S:K      (K = eliminating seat → heals 5)
                $ea     = explode(':', trim((string)$args));
                $seat   = intval($ea[0]);
                $killer = (isset($ea[1]) && $ea[1] !== '') ? intval($ea[1]) : null;
                $g->eliminateSeat($seat, $killer);
                break;
            }

            case 'DeclareWinners':   // Twin Suns Phase 5 (test-only): PN>DeclareWinners:2,4
                $g->declareWinners(array_map('intval', explode(',', trim((string)$args))));
                break;

            case 'ScorePhaseEnd':    // Twin Suns Phase 5 (test-only): run deferred end-of-phase scoring
                $g->scorePhaseEnd();
                break;

            case 'RunRegroupStart':  // Twin Suns Phase 5 (test-only): run RegroupPhaseStart directly
                $g->runRegroupStart();
                break;

            case 'ResourceHand':
                // Answer the pending MZCHOOSE from ResourcePhase for this player.
                $g->answerDecision($player, "myHand-" . intval($args));
                break;

            case 'ResourcePass':
                // Decline the optional resource (SWUApplyRegroupResource guard skips on "-").
                $g->answerDecision($player, "-");
                break;

            // "[<abilityId>]" — named Action abilities; bare = the base's only usable Action ("ambiguous" otherwise).
            case 'UseBaseAbility':
                $g->useBaseAbility($player, trim((string)$args));
                break;

            // "<mz>[:<abilityId>]" — named Action abilities. Without an id the unit must have exactly one usable Action
            // (two or more is an "ambiguous" error, never a silent pick).
            case 'UseUnitAbility': {
                [$uMz, $uId] = array_pad(explode(':', trim($args), 2), 2, '');
                $g->useUnitAbility($player, $uMz, $uId);
                break;
            }
            // The LIVE client's wire form ("<mz>!CustomInput!Activate[:<id>]" → CustomWidgetInput), guards and all.
            // UseUnitAbility calls SWUUnitAction directly, so it could not see that the input layer dropped every
            // opponent-board mzID.
            case 'ActivateUnitAbility': {
                [$uMz, $uId] = array_pad(explode(':', trim($args), 2), 2, '');
                $g->activateUnitAbility($player, $uMz, $uId);
                break;
            }
            // "<idx>[:<abilityId>]" — named Action abilities.
            case 'UseLeaderAbility': {
                [$lIdx, $lId] = array_pad(explode(':', trim((string)($args ?? '0')), 2), 2, '');
                $g->useLeaderAbility($player, intval($lIdx), $lId);
                break;
            }

            case 'DeployLeader':
                $g->deployLeader($player, intval($args ?? 0));
                break;

            case 'SmuggleResource':
                $g->smuggleResource($player, intval($args));
                break;

            // "<idx>[:<abilityId>]" — named Action abilities on the discard pile (spec §9).
            case 'PlayFromDiscard': {
                [$dIdx, $dId] = array_pad(explode(':', trim((string)$args), 2), 2, '');
                $g->playFromDiscard($player, intval($dIdx), $dId);
                break;
            }
            case 'PlayFromOpponentDiscard': {
                // "PlayFromOpponentDiscard: <idx>"        → the one opponent (2-player, unchanged)
                // "PlayFromOpponentDiscard: P<seat>:<idx>" → that seat's pile (Twin Suns)
                if (preg_match('/^P(\d+):(\d+)$/', trim((string)$args), $m)) {
                    $g->playFromOpponentDiscard($player, intval($m[2]), intval($m[1]));
                } else {
                    $g->playFromOpponentDiscard($player, intval($args));
                }
                break;
            }

            case 'AnswerDecision':
                $g->answerDecision($player, $args);
                break;

            case 'Input': {
                // PN>Input:<actionCard>|<action> — exactly a client widget click (mode 10001 → CustomWidgetInput), e.g.
                // P1>Input:InitiativeCounter-0|TakeInitiative, P1>Input:myHealth-0|Pass, P1>Input:myBase-0|EpicAction.
                [$card, $act] = array_pad(explode('|', (string)$args, 2), 2, '');
                $g->widgetInput($player, trim($card), trim($act));
                break;
            }

            case 'Drain':
                // Run pending STATIC entries on $player's queue (cross-player reaction drain —
                // mirrors production's post-action ProcessGoldfishAutomation). No args.
                $g->drainQueue($player);
                break;

            case 'Concede':
                // $player concedes. Calls the SAME entry production uses — EngineActionRunner's
                // input 10006 does exactly `TriggerGameOver($playerID)` — so this exercises the real
                // concede outcome (2-player: opponent wins; Twin Suns: the seat is eliminated and
                // scoring defers to the phase boundary) rather than a test-only shortcut. No args.
                TriggerGameOver($player);
                break;

            case 'Kick':
                // $player is removed for inactivity — the SAME entry production's voting request uses
                // (SWUApplyKick, SWUSim/Custom/InactivityClock.php). No args.
                SWUApplyKick($player);
                break;

            case 'SimulateRequestBoundary':
                // Model the fresh-process boundary a real interactive decision creates: transient
                // in-memory continuation globals reset while serialized gamestate persists. Catches
                // bugs that park cross-decision state in a transient global. No args (player ignored).
                $g->simulateRequestBoundary();
                break;

            // TEST-ONLY: open an action and run the production SWUPurgeFromDiscard($player, <raw discard index>) — the
            // Purged zone's own tests (core/Purged.md) need a purge before any Inherit card exists.
            case 'DevPurgeDiscard': $g->devPurgeDiscard($player, intval($args)); break;
            case 'Undo':        $g->undo($player); break;         // multi-step: revert one action
            case 'UndoPhase':   $g->undoPhase($player); break;    // jump to start of current phase
            case 'ApproveUndo': $g->approveUndo($player); break;  // opponent approves a pending request
            case 'DenyUndo':    $g->denyUndo($player); break;     // opponent denies a pending request

            case 'ChooseMyGroundUnit':
                $g->answerDecision($player, "myGroundArena-{$args}");
                break;
            case 'ChooseMySpaceUnit':
                $g->answerDecision($player, "mySpaceArena-{$args}");
                break;
            case 'ChooseTheirGroundUnit':
                $g->answerDecision($player, "theirGroundArena-{$args}");
                break;
            case 'ChooseTheirSpaceUnit':
                $g->answerDecision($player, "theirSpaceArena-{$args}");
                break;

            case 'ResolveTrigger':
                // ResolveTrigger:TriggerType or ResolveTrigger:TriggerType:CardID
                // Picks the matching EffectStack entry and answers the MZCHOOSE with its index.
                $tParts     = explode(':', $args ?? '', 2);
                $triggerType = $tParts[0];
                $filterCardID = $tParts[1] ?? null;
                $stack = GetEffectStack();
                $mzIdx = null;
                foreach ($stack as $idx => $e) {
                    if (!empty($e->removed ?? false)) continue;
                    if (($e->TriggerType ?? '') !== $triggerType) continue;
                    if ($filterCardID !== null && ($e->CardID ?? '') !== $filterCardID) continue;
                    $mzIdx = $idx;
                    break;
                }
                if ($mzIdx === null)
                    throw new RuntimeException("ResolveTrigger:{$args}: no matching EffectStack entry");
                $g->answerDecision($player, "EffectStack-{$mzIdx}");
                break;

            default:
                throw new RuntimeException("Unknown schema command: {$cmd}");
        }

        // Drive automatic phase transitions (RGS→DRAW→RES, READY→APS→MAIN, etc.).
        ob_start();
        AutoAdvanceAndExecute();
        ob_end_clean();
    }

    // ── Public API for UI tooling ────────────────────────────────────

    /**
     * Parse schema markdown into sections for use by the test schema UI.
     * Returns: ['ok'=>bool, 'given'=>[], 'pregame'=>[], 'main'=>[], 'error'=>?string]
     */
    public static function parseForUI(string $content): array {
        $parsed = self::_parse($content);
        if (!$parsed['ok']) return ['ok' => false, 'error' => $parsed['error'] ?? 'Parse failed'];
        ['when' => $whenLines] = $parsed;
        ['pregame' => $pregame, 'main' => $main] = self::_splitPregame($whenLines);
        return [
            'ok'      => true,
            'given'   => $parsed['given'],
            'pregame' => $pregame,
            'main'    => $main,
            'expect'  => $parsed['expect'],
        ];
    }

    /** Evaluate EXPECT assertion lines against a live GameTestAdapter (read-only). */
    public static function evalExpectLines(GameTestAdapter $g, array $expectLines): array {
        return self::_evalExpect($g, $expectLines);
    }

    /** Build a GameStateBuilder from parsed GIVEN lines + pregame actions. */
    public static function buildInitialStateForUI(array $givenLines, array $pregame): GameStateBuilder {
        return self::_buildInitialState($givenLines, $pregame);
    }

    /**
     * Apply post-AutoAdvance state overrides from GIVEN directives.
     * Must be called AFTER AutoAdvanceAndExecute() so phase-transition logic
     * cannot overwrite these values.
     *
     * Supported directives:
     *   WithInitiativePlayer: N   — which player holds the initiative token
     *   WithInitiativeClaimed: true/false — whether it has been claimed this round
     *   WithActivePlayer: N       — which player is the active (turn) player
     *   WithRound: N              — the round counter (TurnNumber); 1 = the game's first round
     *   WithTeams: true           — Team Suns. Implies 4 live seats. 'true' is the ONLY value:
     *                               teams are seat parity (red 1+3, blue 2+4), so there is nothing to specify.
     *   P1OnlyActions: true       — shorthand for WithInitiativePlayer:2 + WithInitiativeClaimed:true + WithActivePlayer:1
     *                               P2 auto-passes after every P1 action (P2 holds claimed initiative)
     *   P{n}OnlyActions: true     — the same shorthand for ANY seat (added 2026-08-24). Only P1 existed
     *                               before, so a four-seat section in which a FAR seat is the sole actor
     *                               could not be written — the gap that left SHD_161's bounty defect
     *                               unassertable. The claimed initiative goes to the lowest OTHER seat,
     *                               so P1OnlyActions stays byte-identical (initiative → P2).
     *                               ⚠ At 3+ seats the claimed initiative silences only ONE seat, so every
     *                               OTHER seat is also marked in SWU_COUNTER_TAKEN — without that, the turn
     *                               walks past the actor after any action that swaps it (e.g. an attack).
     */
    public static function applyPostSetupDirectives(array $givenLines): void {
        $given = self::_parseGiven($givenLines);
        self::_applyChatAndLogDirectives($givenLines);
        // WithPrivateGame: true -> SimGameIsPrivateGame returns true, so undo is always free (no consent).
        // Default public (false). Reset every test so it never leaks across cases in one process.
        $GLOBALS['SWU_TEST_FORCE_PRIVATE'] = strtolower($given['WithPrivateGame'] ?? 'false') === 'true';
        // A schema test is never a developer's browser session, even when the suite itself is driven over HTTP from
        // localhost (curl …:3400/zzRegressionSWUSim.php): SWUUndoConsentDisabledForLocalDev must stand down, or every
        // consent case (undo/ConsentGating, undo/RequestApprove, core/GameLog_Undo …) silently loses its consent step.
        $GLOBALS['SWU_TEST_SCHEMA_RUN'] = true;
        // WithHouseRules: extraBaseHp=10,takeCredit,planScry=2 — the SAME SWUApplyHouseRules call SWUSetupGame makes for a
        // room's agreed rules. Absent = no call at all, so every other section's gamestate is byte-identical (the HR_*
        // variables share the RNG-material decision-queue slot).
        if (isset($given['WithHouseRules']) && function_exists('SWUApplyHouseRules')) {
            $hrActive = [];
            foreach (explode(',', $given['WithHouseRules']) as $hrPart) {
                $hrPart = trim($hrPart);
                if ($hrPart === '') continue;
                [$hrId, $hrVal] = array_pad(explode('=', $hrPart, 2), 2, null);
                $hrActive[trim($hrId)] = $hrVal === null ? true : intval($hrVal);
            }
            SWUApplyHouseRules($hrActive);
        }
        // WithCardPool: dualingsuns — the game's SWUCardPool variable, as SWUSetupGame stores it from the lobby's format.
        // Absent = nothing written, so every other section's gamestate is byte-identical (RNG-material slot, as above).
        if (isset($given['WithCardPool']) && trim((string)$given['WithCardPool']) !== '') {
            DecisionQueueController::StoreVariable('SWUCardPool', trim((string)$given['WithCardPool']));
        }
        // WithScenario: <id> — the game's SWUScenario variable, as SWUSetupGame stores it. Absent = nothing written (byte-identical).
        // WithScenarioDir: <dir under Tests/Cases> points the scenario loader at a fixtures directory (RESET to the real one when
        // absent, so a fixture never leaks into the next section). WithScenarioSetup: true runs the scenario's setupScenario steps
        // once — what SWUSetupGame does after the decks load; absent = the section starts exactly as GIVEN says.
        $GLOBALS['gSWUScenarioDir'] = isset($given['WithScenarioDir']) ? realpath(__DIR__ . '/../Cases/' . trim((string)$given['WithScenarioDir'])) : '';
        if (isset($given['WithScenario']) && trim((string)$given['WithScenario']) !== '') {
            DecisionQueueController::StoreVariable('SWUScenario', trim((string)$given['WithScenario']));
            if (strtolower(trim((string)($given['WithScenarioSetup'] ?? ''))) === 'true' && function_exists('SWURunScenarioSetup')) SWURunScenarioSetup();
        }
        for ($oaSeat = 1; $oaSeat <= 4; ++$oaSeat) {
            if (strtolower($given["P{$oaSeat}OnlyActions"] ?? '') !== 'true') continue;
            $oaHolder = ($oaSeat === 1) ? 2 : 1;   // any OTHER seat; 2 for seat 1 keeps P1OnlyActions identical
            SetInitiativeCounter("P{$oaHolder}_CLAIMED");
            // ⚠ THE CLAIMED INITIATIVE ONLY SILENCES **ONE** SEAT. SWUSwapTurnPlayer auto-passes a seat via
            // _SWUSeatTookCounterThisRound, and the initiative counter can name exactly one claimant — so at
            // three or four seats the OTHER opponents never auto-passed. After any action that swaps the
            // turn (an ATTACK is the common one), the turn walked to seat 3 and stopped there, and the
            // section's next "P{n}>…" line was silently rejected because it was no longer that seat's turn.
            // That made "attack, then act again as the same player" IMPOSSIBLE to express at four seats —
            // measured 2026-08-27, and it blocked pinning ASH_039 and SEC_144.
            //
            // SWU_COUNTER_TAKEN is the PRODUCTION list of seats that have taken a counter this round (the
            // Twin Suns blast/plan path), and _SWUSeatTookCounterThisRound already reads it. Marking every
            // other live seat there is the same statement the engine already understands — "these seats
            // have passed for the rest of the round" — so no test-only hook is needed.
            // Left untouched at two seats so every existing P1OnlyActions section stays byte-identical.
            if (function_exists('SeatCountForGame') && SeatCountForGame() > 2) {
                $taken = '';
                foreach (GetLiveSeatsArray() as $liveSeat) {
                    if (intval($liveSeat) !== $oaSeat) $taken .= strval($liveSeat);
                }
                SetSWUVar('SWU_COUNTER_TAKEN', $taken);
            }
            SetTurnPlayer($oaSeat);
            return;
        }
        if (isset($given['WithInitiativePlayer']) || isset($given['WithInitiativeClaimed'])) {
            $holder  = intval($given['WithInitiativePlayer'] ?? 1);
            $claimed = strtolower($given['WithInitiativeClaimed'] ?? 'false') === 'true';
            SetInitiativeCounter("P{$holder}_" . ($claimed ? 'CLAIMED' : 'UNCLAIMED'));
        }
        if (isset($given['WithActivePlayer'])) {
            SetTurnPlayer(intval($given['WithActivePlayer']));
        }
    }

    /** Parse a single raw WHEN line (e.g. "- P1>PlayHand:0") into an action array. */
    public static function parseSingleAction(string $line): ?array {
        return self::_parseWhenLine($line);
    }

    /** Execute a single parsed action against a live GameTestAdapter. */
    public static function executeSingleAction(GameTestAdapter $g, array $action): void {
        self::_execute($g, $action);
    }

    // ── Assertions ───────────────────────────────────────────────────

    private static function _evalExpect(GameTestAdapter $g, array $lines): array {
        $failures = [];
        foreach ($lines as $line) {
            $line = trim($line);
            if ($line === '') continue;

            if ($line === 'P1WIN') {
                if ($g->state->winner() !== 1)
                    $failures[] = "P1WIN: winner is " . var_export($g->state->winner(), true);

            } elseif ($line === 'P2WIN') {
                if ($g->state->winner() !== 2)
                    $failures[] = "P2WIN: winner is " . var_export($g->state->winner(), true);

            } elseif ($line === 'DRAW') {
                // CR 6.3: both bases reached 0 remaining HP in the same event — the game ended with no winner.
                // A draw is stored as the winner sentinel SWU_GAME_DRAW (-1), so it is distinct from both a
                // decided game and an undecided one (NOWINNER).
                if ($g->state->winner() !== -1)
                    $failures[] = "DRAW: winner is " . var_export($g->state->winner(), true);

            } elseif ($line === 'NOWINNER') {
                // The game has NOT been decided. The positive P1WIN/P2WIN forms cannot express this,
                // and "nobody has won yet" is exactly the property a premature game-over breaks —
                // e.g. one seat conceding a Twin Suns game must not hand anyone the victory while
                // other seats are still playing (bug report #985).
                // An undecided game reports NULL here (not 0), so normalise before comparing.
                $w = $g->state->winner();
                if (!($w === null || intval($w) === 0))
                    $failures[] = "NOWINNER: expected no winner, got " . var_export($w, true);

            } elseif ($line === 'NOEXTRAACTION') {
                // The action-close ledger: no action was closed twice during this section.
                // See SWUSim/docs/action-close-ownership.md.
                //
                // ⚠ STRICTLY STRONGER THAN `TURNPLAYER`, and it is the only form that works in the
                // 1834 files using `P1OnlyActions` — that directive claims initiative so the opponent
                // auto-passes, which makes a DOUBLE turn swap indistinguishable from a single one.
                // TURNPLAYER therefore cannot see this bug class at all in those fixtures; this can.
                //
                // ⚠ It is also stronger than TURNPLAYER even in an alternating fixture, because the
                // current nested-play fix does not PREVENT the second close, it UNDOES the extra swap
                // ($gTurnPlayer save/restore). TURNPLAYER sees the compensated result and passes;
                // this sees the structural double close. Measured on
                // OneMustDestroyToCreate_NoExtraAction section 1, which passes and still reports one.
                // ⚠ MEANS "no second close was ATTEMPTED", which is STRICTER than "no extra action
                // happened". The DEFERRED leg (a queued SWU_TRIGGER_RESUME finalising after the outer
                // effect already closed — an opponent's HMW_171 Trap Field is the usual way in)
                // legitimately attempts one and the gate refuses it. Do NOT put this on a section
                // whose whole point is that deferred leg; use TURNPLAYER there instead.
                $n = intval(GetSWUVar('SWU_DOUBLE_CLOSE_N', '0'));
                if ($n !== 0)
                    $failures[] = "NOEXTRAACTION: an action was closed {$n} extra time(s) — "
                                . "something ran SWUAfterAction's terminal swap twice for one action";

            } elseif (preg_match('/^TURNPLAYER:(\d+)$/', $line, $m)) {
                // Whose action it is right now. Catches actions that fail to pass the turn —
                // e.g. a declined optional "may" follow-up that leaks a free action.
                $expected = intval($m[1]);
                $actual   = intval(GetTurnPlayer());
                if ($actual !== $expected)
                    $failures[] = "{$line}: expected turn player {$expected}, got {$actual}";

            } elseif (preg_match('/^SEATCOUNT:(\d+)$/', $line, $m)) {
                // Twin Suns: number of seats in SeatOrder (the game's player count, 2..4).
                $expected = intval($m[1]);
                $actual   = SeatCountForGame();
                if ($actual !== $expected)
                    $failures[] = "{$line}: expected seat count {$expected}, got {$actual}";

            } elseif (preg_match('/^SEATLIVE:(\d+):(true|false)$/', $line, $m)) {
                // Twin Suns: whether a seat is in LiveSeats (non-eliminated).
                $seat     = intval($m[1]);
                $expected = ($m[2] === 'true');
                $actual   = IsSeatLive($seat);
                if ($actual !== $expected)
                    $failures[] = "{$line}: expected seat {$seat} live=" . var_export($expected, true)
                                . ", got " . var_export($actual, true);

            } elseif (preg_match('/^SWUVAR:([A-Z0-9_]+):(.*)$/', $line, $m)) {
                // A raw SWU game variable (SetSWUVar/GetSWUVar), e.g. SWU_TS_GAME_ENDING.
                // Needed to assert the MECHANISM rather than an outcome two rules happen to share:
                // in Team Suns an elimination must not set SWU_TS_GAME_ENDING at all, and asserting
                // "no winner yet" cannot tell that apart from Twin Suns' deferred scoring.
                $expected = $m[2];
                $actual   = (string)GetSWUVar($m[1]);
                if ($actual !== $expected)
                    $failures[] = "{$line}: expected '{$expected}', got '{$actual}'";

            } elseif ($line === 'NOGAMEWINNER') {
                // No winner has been declared yet. The counterpart to GAMEWINNERS:, which matches
                // [0-9,]+ and so cannot express an empty set. Team Suns needs this: an elimination
                // must NOT end the game until a whole team is gone.
                $actual = SWUGetGameWinners();
                if (!empty($actual))
                    $failures[] = "NOGAMEWINNER: expected no winner, got [" . implode(',', $actual) . "]";

            } elseif (preg_match('/^GAMEWINNERS:([0-9,]+)$/', $line, $m)) {
                // Twin Suns Phase 5: the end-game winner set (sorted seats; ties share).
                $expected = array_map('intval', explode(',', $m[1]));
                sort($expected);
                $actual = SWUGetGameWinners();
                if ($actual !== $expected)
                    $failures[] = "{$line}: expected winners [" . implode(',', $expected)
                                . "], got [" . implode(',', $actual) . "]";

            } elseif (preg_match('/^GAMEOVERREASON:(win|concede|abandon)$/', $line, $m)) {
                // Meta Premier (spec §4.2): how the game ended, as the rating layer will read it.
                // Absent GAMEOVER_REASON means an ordinary win.
                $actual = DecisionQueueController::GetVariable('GAMEOVER_REASON') ?? 'win';
                if ($actual !== $m[1])
                    $failures[] = "{$line}: expected '{$m[1]}', got '{$actual}'";

            } elseif (preg_match('/^GAMEDETAIL:(\w+):(.*)$/', $line, $m)) {
                // One scalar of SWUCaptureCurrentGameDetail() — what the Match layer stores per game (and the
                // Meta Premier rating layer reads). Booleans compare as 'true'/'false'.
                if (!function_exists('SWUCaptureCurrentGameDetail')) require_once __DIR__ . '/../../StatsSubmit.php';
                $d = SWUCaptureCurrentGameDetail();
                $v = $d[$m[1]] ?? null;
                $actual = is_bool($v) ? ($v ? 'true' : 'false') : (is_scalar($v) ? (string)$v : json_encode($v));
                if ($actual !== $m[2])
                    $failures[] = "{$line}: expected '{$m[2]}', got '{$actual}'";

            } elseif (preg_match('/^DQVARABSENT:([A-Za-z0-9_]+)$/', $line, $m)) {
                // A DecisionQueueVariables key that must NOT exist. That zone is deterministic-RNG hash material
                // (Core/DeterministicRNG.php EngineSnapshotState), so a bookkeeping flag stored there would shift every
                // game's random stream from the moment it is written.
                $v = DecisionQueueController::GetVariable($m[1]);
                if ($v !== null)
                    $failures[] = "{$line}: expected no {$m[1]}, got '" . strval($v) . "'";

            } elseif (preg_match('/^PREGAMEDONE:([01])$/', $line, $m)) {
                // Meta Premier (spec §4.3): has the first action phase opened (mulligans + resources done)?
                $actual = SWUPregameDone() ? '1' : '0';
                if ($actual !== $m[1])
                    $failures[] = "{$line}: expected '{$m[1]}', got '{$actual}'";

            } elseif (preg_match('/^OPPONENTSOF:(\d+):(.*)$/', $line, $m)) {
                // Twin Suns (Phase 3): the live opponents of a seat, as a comma-joined list.
                $p = intval($m[1]); $expected = trim($m[2]);
                $actual = implode(',', OpponentsOf($p));
                if ($actual !== $expected)
                    $failures[] = "{$line}: expected opponents [{$expected}], got [{$actual}]";

            } elseif (preg_match('/^ZONESEARCH:(\d+):(\w+):(\d+)$/', $line, $m)) {
                // Twin Suns (Phase 3): number of results ZoneSearch($zone) returns from a seat's view —
                // for "their<Zone>" in an N-player game this unions all opponents' zones.
                global $playerID; $savedPID = $playerID; $playerID = intval($m[1]);
                $actual = count(ZoneSearch($m[2]));
                $playerID = $savedPID;
                if ($actual !== intval($m[3]))
                    $failures[] = "{$line}: expected {$m[3]} results, got {$actual}";

            } elseif (preg_match('/^ATTACKTARGETS:(\d+):([GS]):(\d+):(\d+)$/', $line, $m)) {
                // Twin Suns (Phase 3): the number of valid attack targets for seat $1's unit at index $3 in
                // its Ground/Space arena — UNIONED across all live opponents (per-opponent Sentinel/base).
                global $playerID; $savedPID = $playerID; $playerID = intval($m[1]);
                $arena  = $m[2] === 'G' ? 'GroundArena' : 'SpaceArena';
                $atkObj = GetZoneObject("p{$m[1]}{$arena}-{$m[3]}");
                $actual = $atkObj === null ? -1
                        : count(SWUGetAllValidAttackTargets(intval($m[1]), $atkObj, $arena));
                $playerID = $savedPID;
                if ($actual !== intval($m[4]))
                    $failures[] = "{$line}: expected {$m[4]} attack targets, got {$actual}";

            } elseif (preg_match('/^(BLAST|PLAN)COUNTER:(.+)$/', $line, $m)) {
                // Twin Suns (Phase 4): the blast/plan counter's state ("AVAILABLE" or "P{n}").
                $actual = ($m[1] === 'BLAST') ? GetBlastCounter() : GetPlanCounter();
                if ($actual !== $m[2])
                    $failures[] = "{$line}: expected {$m[2]}, got {$actual}";

            } elseif (preg_match('/^FOURTHCOUNTER:(.*)$/', $line, $m)) {
                // Twin Suns house rules: the 4th counter (Take Credit / Take Restore) — 'AVAILABLE', 'P{n}', or '' when
                // neither rule is in play.
                $actual = function_exists('SWUFourthCounterState') ? SWUFourthCounterState() : '(SWUFourthCounterState missing)';
                if ($actual !== $m[1])
                    $failures[] = "{$line}: expected '{$m[1]}', got '{$actual}'";

            } elseif (preg_match('/^P(\d+)(FOURTH|PASS)AVAIL:(0|1)$/', $line, $m)) {
                // What the client is told for seat N — read straight from SWUComputeActionsData, the payload the
                // buttons are drawn from: 'fourthAvailable' (the Credit/Restore button) and 'passAvailable' (CR §12.6.1.a).
                // The harness's own Pass does not apply that gate (GameTestAdapter::passAction), so this is how a
                // section proves a seat may NOT pass.
                $key = ($m[2] === 'FOURTH') ? 'fourthAvailable' : 'passAvailable';
                $ad = SWUComputeActionsData(intval($m[1]));
                $avail = !empty($ad[$key]) ? '1' : '0';
                if ($avail !== $m[3])
                    $failures[] = "{$line}: expected {$m[3]}, got {$avail}";

            } elseif (preg_match('/^P(\d+)ATTACKERCOUNT:(\d+)$/', $line, $m)) {
                // How many units seat N's board is offered to attack with right now — SWUComputeActionsData()['attackers'],
                // the list the client draws its attack highlights from. 0 off-turn. (Always Two: either board of the turn team.)
                $ad = SWUComputeActionsData(intval($m[1]));
                $n = count((array)($ad['attackers'] ?? []));
                if ($n !== intval($m[2]))
                    $failures[] = "{$line}: expected {$m[2]}, got {$n}";

            } elseif (preg_match('/^P(\d+)(BLAST|PLAN)AVAIL:(0|1)$/', $line, $m)) {
                // Twin Suns UI: does seat N's actions data report the counter as available to take?
                // Read straight from SWUComputeActionsData ('blastAvailable' / 'planAvailable'), like FOURTH/PASSAVAIL.
                // This used to MIRROR that function (seat count > 2, seat hasn't taken a counter, counter AVAILABLE),
                // and a mirror drifts: Dualing Suns turned the counters on at two seats and took the Blast away, which
                // a copied seat-count gate could not see. Reading the payload the buttons are drawn from cannot drift.
                $key = ($m[2] === 'BLAST') ? 'blastAvailable' : 'planAvailable';
                $ad = SWUComputeActionsData(intval($m[1]));
                $avail = !empty($ad[$key]) ? '1' : '0';
                if ($avail !== $m[3])
                    $failures[] = "{$line}: expected {$m[3]}, got {$avail}";

            } elseif (preg_match('/^P(\d+)BASEDMG:(\d+)$/', $line, $m)) {
                $p        = intval($m[1]);
                $expected = intval($m[2]);
                $actual   = $g->state->player($p)->base->damage;
                if ($actual !== $expected)
                    $failures[] = "{$line}: expected base damage {$expected}, got {$actual}";

            } elseif (preg_match('/^P(\d+)BASEREMAINING:(-?\d+)$/', $line, $m)) {
                // Remaining base HP as the ENGINE reads it (SWUBaseRemainingHp: max HP − damage) — the number
                // "N or less remaining HP" cards and the bots compare against. Max HP includes Twin Suns house rules.
                $actual = SWUBaseRemainingHp(intval($m[1]));
                if ($actual !== intval($m[2]))
                    $failures[] = "{$line}: expected remaining base HP {$m[2]}, got {$actual}";

            } elseif (preg_match('/^P(\d+)BASEMAXHP:(\d+)$/', $line, $m)) {
                // The base's max HP as the CLIENT shows it (BasePrintedHP → the Base zone's PrintedHP virtual: the
                // health bar and the Twin Suns Home Panel pip). Must agree with the defeat check.
                $b = GetBase(intval($m[1]));
                $actual = empty($b) ? -1 : BasePrintedHP($b[0]);
                if ($actual !== intval($m[2]))
                    $failures[] = "{$line}: expected base max HP {$m[2]}, got {$actual}";

            } elseif (preg_match('/^P(\d+)BASE(UPGRADE|CAPTIVE)COUNT:(\d+)$/', $line, $m)) {
                // The base's Subcards array holds Fortify upgrades AND arrest captives together,
                // separated by IsCaptive. These are the two halves — assert them independently, or a
                // change that mixed the two up would keep the TOTAL right and still be wrong.
                $p = intval($m[1]); $expected = intval($m[3]);
                $bases = GetBase($p);
                $obj   = $bases[0] ?? null;
                $actual = ($obj === null) ? 0
                    : ($m[2] === 'UPGRADE' ? BaseUpgradeCount($obj) : BaseCaptiveCount($obj));
                if ($actual !== $expected)
                    $failures[] = "{$line}: expected {$expected} base "
                        . ($m[2] === 'UPGRADE' ? 'Fortify upgrade(s)' : 'captive(s)') . ", got {$actual}";

            } elseif (preg_match('/^P(\d+)GROUNDCOUNT:(\d+)$/', $line, $m)) {
                // Twin Suns Phase 5: non-removed unit count in seat N's ground arena.
                $p = intval($m[1]); $expected = intval($m[2]);
                $actual = count(array_filter(GetGroundArena($p), fn($o) => empty($o->removed)));
                if ($actual !== $expected)
                    $failures[] = "{$line}: expected {$expected} ground units, got {$actual}";

            } elseif (preg_match('/^P(\d+)SPACECOUNT:(\d+)$/', $line, $m)) {
                $p = intval($m[1]); $expected = intval($m[2]);
                $actual = count(array_filter(GetSpaceArena($p), fn($o) => empty($o->removed)));
                if ($actual !== $expected)
                    $failures[] = "{$line}: expected {$expected} space units, got {$actual}";

            } elseif (preg_match('/^P(\d+)DISCARDCOUNT:(\d+)$/', $line, $m)) {
                $p = intval($m[1]); $expected = intval($m[2]);
                $actual = count(array_filter(GetDiscard($p), fn($o) => empty($o->removed)));
                if ($actual !== $expected)
                    $failures[] = "{$line}: expected {$expected} discard cards, got {$actual}";

            } elseif (preg_match('/^P(\d+)PURGEDCOUNT:(\d+)$/', $line, $m)) {
                $p = intval($m[1]); $expected = intval($m[2]);
                $actual = count(array_filter(GetPurged($p), fn($o) => empty($o->removed)));
                if ($actual !== $expected)
                    $failures[] = "{$line}: expected {$expected} purged cards, got {$actual}";

            } elseif (preg_match('/^P(\d+)HANDGLOW(NOT)?:(\d+)$/', $line, $m)) {
                // Does the hand card at index N light up as playable? Asserts the REAL transport value
                // — SelectionMetadata() is what GetNextTurn emits per card — rather than the
                // affordability predicate alone, so the whole glow chain is covered.
                // Note SelectionMetadata only highlights during MAIN with BOTH decision queues empty
                // and only for the turn player, so leave no decision pending in a section using this.
                $p = intval($m[1]); $wantGlow = ($m[2] !== 'NOT'); $idx = intval($m[3]);
                $hand = GetHand($p);
                if (!isset($hand[$idx]) || !empty($hand[$idx]->removed)) {
                    $failures[] = "{$line}: no hand card at index {$idx} for player {$p}";
                } else {
                    $meta = json_decode(SelectionMetadata($hand[$idx]), true);
                    $glows = is_array($meta) && isset($meta['color']) && $meta['color'] === 'rgba(0, 255, 0, 0.95)';
                    if ($glows !== $wantGlow)
                        $failures[] = "{$line}: expected hand card {$idx} (" . ($hand[$idx]->CardID ?? '?')
                            . ") to " . ($wantGlow ? 'GLOW' : 'NOT glow') . ", got " . json_encode($meta);
                }

            } elseif (preg_match('/^P(\d+)DISCARDPLAYABLE(NOT)?:(\d+)$/', $line, $m)) {
                // Is the discard entry at VISIBLE index N offered as a play-from-discard (the client's
                // "Play" glow)? Reads the real transport value, SWUComputeActionsData()['playableDiscards'],
                // which the client renders from. The play action itself (PlayFromDiscard) does not consult
                // it, so a glow that disagrees with the charge is invisible to every section that just plays
                // the card — the Credits / Exploit drift the hand glow already had (P#HANDGLOW).
                // ⚠ Like P#HANDGLOW, the list only exists while the seat is active in MAIN with both
                // decision queues empty — leave no decision pending in a section using this.
                $p = intval($m[1]); $wantGlow = ($m[2] !== 'NOT'); $idx = intval($m[3]);
                $entries = function_exists('SWUComputeActionsData')
                    ? (SWUComputeActionsData($p)['playableDiscards'] ?? []) : [];
                $glows = false;
                foreach ($entries as $e) if (intval($e['idx'] ?? -1) === $idx) { $glows = true; break; }
                if ($glows !== $wantGlow)
                    $failures[] = "{$line}: expected discard entry {$idx} to be " . ($wantGlow ? '' : 'NOT ')
                        . "playable, got " . json_encode($entries);

            } elseif (preg_match('/^P(\d+)OPPDISCARDPLAYABLE(NOT)?:(\d+):(\d+)$/', $line, $m)) {
                // P#DISCARDPLAYABLE's twin for an OPPONENT's pile: is seat <owner>'s discard entry at VISIBLE
                // index N offered to seat P# as a play (SWUComputeActionsData()['opponentPlayableDiscards'],
                // what the client lights)? PlayFromOpponentDiscard never consults it, so a section that just
                // plays the card cannot see an offer that disagrees with the charge (bug report P-26: 4 ready
                // + 2 Credits for a cost-6 card was payable but never lit). Same "no decision pending" caveat.
                $p = intval($m[1]); $wantGlow = ($m[2] !== 'NOT'); $owner = intval($m[3]); $idx = intval($m[4]);
                $entries = function_exists('SWUComputeActionsData')
                    ? (SWUComputeActionsData($p)['opponentPlayableDiscards'] ?? []) : [];
                $glows = false;
                foreach ($entries as $e) {
                    if (intval($e['idx'] ?? -1) === $idx && intval($e['owner'] ?? -1) === $owner) { $glows = true; break; }
                }
                if ($glows !== $wantGlow)
                    $failures[] = "{$line}: expected P{$owner}'s discard entry {$idx} to be " . ($wantGlow ? '' : 'NOT ')
                        . "playable by P{$p}, got " . json_encode($entries);

            } elseif (preg_match('/^P(\d+)TEMPZONECOUNT:(\d+)$/', $line, $m)) {
                // TempZone is the scratch staging zone (SWUQueueDefeatUpgrade, the Credit-payment
                // picker, Law119Trigger …). It has no board slot, so nothing else can observe a leak:
                // an effect that stages into it and forgets to drain leaves phantom cards that only
                // show up in the NEXT popup. Assert 0 after any staged effect resolves.
                $p = intval($m[1]); $expected = intval($m[2]);
                $actual = count(array_filter(GetTempZone($p), fn($o) => empty($o->removed)));
                if ($actual !== $expected)
                    $failures[] = "{$line}: expected {$expected} staged TempZone cards, got {$actual}";

            } elseif (preg_match('/^P(\d+)RESCOUNT:(\d+)$/', $line, $m)) {
                $p        = intval($m[1]);
                $expected = intval($m[2]);
                $actual   = $g->state->player($p)->resources->count();
                if ($actual !== $expected)
                    $failures[] = "{$line}: expected resource count {$expected}, got {$actual}";

            } elseif (preg_match('/^P(\d+)CREDITCOUNT:(\d+)$/', $line, $m)) {
                $p        = intval($m[1]);
                $expected = intval($m[2]);
                $actual   = $g->state->player($p)->resources->creditCount();
                if ($actual !== $expected)
                    $failures[] = "{$line}: expected credit token count {$expected}, got {$actual}";

            } elseif (preg_match('/^P(\d+)NODECISION$/', $line, $m)) {
                $p       = intval($m[1]);
                $pending = $g->state->pendingDecision($p);
                if ($pending !== null)
                    $failures[] = "{$line}: expected no pending decision, got type " . $pending->Type;

            } elseif (preg_match('/^P(\d+)HASDECISION$/', $line, $m)) {
                $p       = intval($m[1]);
                $pending = $g->state->pendingDecision($p);
                if ($pending === null)
                    $failures[] = "{$line}: expected a pending decision, but none found";

            } elseif (preg_match('/^P(\d+)DECISIONTYPE:(\w+)$/', $line, $m)) {
                // The pending decision's TYPE — e.g. MZCHOOSE (mandatory) vs MZMAYCHOOSE (declinable). The
                // only way to pin "you must choose one": a decline answer to a mandatory choice is refused by
                // the harness before it runs, so it cannot be written as a WHEN line, and the candidate set
                // (SELECTABLEEXACT) is identical for both types.
                $p       = intval($m[1]);
                $pending = $g->state->pendingDecision($p);
                if ($pending === null)
                    $failures[] = "{$line}: expected a pending {$m[2]} decision, but none found";
                elseif (($pending->Type ?? '') !== $m[2])
                    $failures[] = "{$line}: expected decision type {$m[2]}, got " . ($pending->Type ?? '?');

            } elseif (preg_match('/^P(\d+)DECISIONHIGHLIGHT:(.+)$/', $line, $m)) {
                // The board unit a prompt is pointing AT, asserted by CardID rather than by the raw param.
                // A prompt about an already-chosen unit carries "hilite:<UniqueID>" so the client can ring it
                // (SWUPromptHighlightParam / ApplyYesNoDecisionHighlight) — see
                // SWUSim/Tests/Cases/sec/DedraMeero_NotWastingTime.md. Asserting the CardID keeps the test
                // readable and stable: a UniqueID is an allocation order, so pinning the literal would make
                // every section here break the moment a fixture gains a unit.
                // Expect "-" to assert that NO highlight is sent.
                $p       = intval($m[1]);
                $want    = trim($m[2]);
                $pending = $g->state->pendingDecision($p);
                if ($pending === null) {
                    $failures[] = "{$line}: expected a pending decision, but none found";
                } else {
                    $param = (string)($pending->Param ?? '');
                    if ($want === '-') {
                        if (preg_match('/(?:^|\|)hilite:/', $param))
                            $failures[] = "{$line}: expected NO highlight, got param '{$param}'";
                    } elseif (!preg_match('/(?:^|\|)hilite:(\d+)/', $param, $hm)) {
                        $failures[] = "{$line}: expected a hilite target, got param '{$param}'";
                    } else {
                        $mzHi  = SWUFindMzByUID(intval($hm[1]));
                        $objHi = ($mzHi !== null) ? MZResolveObject($mzHi) : null;
                        $gotID = is_object($objHi) ? (string)($objHi->CardID ?? '') : '';
                        if ($gotID !== $want)
                            $failures[] = "{$line}: expected the highlight to point at {$want}, got "
                                        . ($gotID !== '' ? $gotID : "UniqueID {$hm[1]} (not on the board)");
                    }
                }

            } elseif (preg_match('/^P(\d+)DECISIONNUMBERS:([\d,]+)$/', $line, $m)) {
                // Only the NUMBERS in the pending prompt, in order — for a prompt that quotes computed amounts
                // ("deal 5 … instead of 6"). Rewording it does not break the test; a wrong or swapped amount does.
                $p       = intval($m[1]);
                $pending = $g->state->pendingDecision($p);
                if ($pending === null) {
                    $failures[] = "{$line}: expected a pending decision, but none found";
                } else {
                    preg_match_all('/\d+/', (string)($pending->Tooltip ?? ''), $nums);
                    $got = implode(',', $nums[0]);
                    if ($got !== $m[2]) $failures[] = "{$line}: expected prompt numbers {$m[2]}, got '{$got}' from '" . ($pending->Tooltip ?? '') . "'";
                }

            } elseif (preg_match('/^P(\d+)DECISIONTOOLTIP:(.+)$/', $line, $m)) {
                // Exact-match the pending decision's tooltip — lets a test assert an offered pool/amount
                // that is embedded in the prompt (e.g. "Distribute_up_to_6_Advantage_among_friendly_units")
                // but never surfaced in the board state the other assertions read.
                //
                // Compared on the RENDERED text: underscores are normalised to spaces on BOTH sides, so a
                // test asserts what the player reads, not the transport encoding. The DecisionQueue row is
                // space-delimited, so AddDecision stores every tooltip underscored (see the note there) —
                // whether the source literal was written with underscores or with spaces. Without this,
                // every tooltip assertion is coupled to which style its card file happens to use, and
                // rewording a prompt from underscores to spaces breaks a test about behaviour it did not
                // change. Existing underscored expectations keep passing: both sides normalise identically.
                $p       = intval($m[1]);
                $pending = $g->state->pendingDecision($p);
                $norm    = fn($t) => str_replace('_', ' ', (string)$t);
                if ($pending === null)
                    $failures[] = "{$line}: expected a pending decision, but none found";
                elseif ($norm($pending->Tooltip ?? '') !== $norm($m[2]))
                    $failures[] = "{$line}: expected tooltip '{$m[2]}', got '" . ($pending->Tooltip ?? '') . "'";

            } elseif (preg_match('/^P(\d+)DECISIONPARAM:(.+)$/', $line, $m)) {
                // Exact-match the pending decision's Param — for a prompt whose OFFER lives in the Param rather
                // than in mzIDs (REVEALARRANGE's "ids|MAX", SCRY's peeked list), so a test can pin what was
                // revealed and any limit (2026-10-01: LAW_237 Qui-Gon's top 3 with a discard limit of 1).
                $p       = intval($m[1]);
                $pending = $g->state->pendingDecision($p);
                if ($pending === null)
                    $failures[] = "{$line}: expected a pending decision, but none found";
                elseif ((string)($pending->Param ?? '') !== trim($m[2]))
                    $failures[] = "{$line}: expected param '" . trim($m[2]) . "', got '" . ($pending->Param ?? '') . "'";

            } elseif (preg_match('/^P(\d+)SEARCHPLAYABLE(HAS|NOT):(.+)$/', $line, $m)) {
                // Assert membership in a pending TOPDECKSEARCH's *playable* set (the matchIDs field —
                // the cards the UI lets you actually pick/play, distinct from the full revealed set).
                // ⚠ matchIDs REFLECTS THE TYPE FILTER ONLY. _topDeckSearchBegin builds it from the
                // filter callable; a COUNT or COMBINED-COST budget ("count:N" / "cost:N[:M]") is carried
                // separately in TopDeckConstraint and enforced at resolve time by _topDeckResolveFromIDs.
                // So SEARCHPLAYABLENOT:<over-budget card> reads RED against a perfectly correct engine —
                // the card IS offered, it is the PICK that gets dropped. To assert a budget, pick the
                // over-budget card anyway and assert the refusal in the end state (it goes back to the
                // deck, nothing is played) — see sor/UwingReinforcement.md::CombinedCostBoundary_EightIsRefused.
                // Param format: allIDs|matchIDs|constraint|costMap. Leave the search decision pending
                // (don't answer it) so it can be read. Lets a test prove the offered pool is filtered
                // (e.g. affordability) — which the harness's answer path does NOT enforce on its own.
                $p        = intval($m[1]);
                $wantHas  = ($m[2] === 'HAS');
                $cardID   = $m[3];
                $pending  = $g->state->pendingDecision($p);
                if ($pending === null) {
                    $failures[] = "{$line}: expected a pending TOPDECKSEARCH decision, but none found";
                } elseif (($pending->Type ?? '') !== 'TOPDECKSEARCH') {
                    $failures[] = "{$line}: pending decision is '" . ($pending->Type ?? '') . "', not TOPDECKSEARCH";
                } else {
                    $fields   = explode('|', $pending->Param ?? '');
                    $playable = array_values(array_filter(explode(',', $fields[1] ?? '')));
                    $present  = in_array($cardID, $playable, true);
                    if ($wantHas && !$present)
                        $failures[] = "{$line}: '{$cardID}' not in playable set [" . implode(',', $playable) . "]";
                    if (!$wantHas && $present)
                        $failures[] = "{$line}: '{$cardID}' unexpectedly in playable set [" . implode(',', $playable) . "]";
                }

            } elseif (preg_match('/^P(\d+)SEARCH(LABEL|VERB):(.+)$/', $line, $m)) {
                // Assert the caller-supplied wording on a pending TOPDECKSEARCH (param segments 4 and 5).
                // The panel is SHARED by ~65 callers and the filter is a PHP closure that cannot cross the
                // request boundary, so the client has nothing to describe the selection with unless the
                // caller says. Before this channel existed the cost-budget subtitle hardcoded SOR_087
                // Vader's own wording ("Villainy units") and lied for every other caller — ASH_110 Ackbar
                // searches for SPACE units. Both fields are underscored on the wire (a DecisionQueue row is
                // space-delimited); compare normalised, exactly like P{n}DECISIONTOOLTIP.
                $p       = intval($m[1]);
                $which   = ($m[2] === 'LABEL') ? 4 : 5;
                $norm    = fn($t) => str_replace('_', ' ', (string)$t);
                $pending = $g->state->pendingDecision($p);
                if ($pending === null) {
                    $failures[] = "{$line}: expected a pending TOPDECKSEARCH decision, but none found";
                } elseif (($pending->Type ?? '') !== 'TOPDECKSEARCH') {
                    $failures[] = "{$line}: pending decision is '" . ($pending->Type ?? '') . "', not TOPDECKSEARCH";
                } else {
                    $fields = explode('|', $pending->Param ?? '');
                    $got    = $norm($fields[$which] ?? '');
                    if ($got !== $norm($m[3]))
                        $failures[] = "{$line}: expected {$m[2]} '{$m[3]}', got '{$got}'";
                }

            } elseif (preg_match('/^P(\d+)OPTION(HAS|NOT):(.+)$/', $line, $m)) {
                // Membership of a label in a pending OPTIONCHOOSE's option list (Param, '&'-split). A
                // leading "@CardID" image ref is naturally excluded (it won't equal a label). Leave the
                // decision pending to read it — lets a test assert an option is offered/withheld, e.g. an
                // affordability-gated "Play" that the harness's answer path would not enforce on its own.
                $p       = intval($m[1]);
                $wantHas = ($m[2] === 'HAS');
                $label   = $m[3];
                $pending = $g->state->pendingDecision($p);
                if ($pending === null) {
                    $failures[] = "{$line}: expected a pending decision, but none found";
                } else {
                    $opts    = array_values(array_filter(explode('&', $pending->Param ?? '')));
                    $present = in_array($label, $opts, true);
                    if ($wantHas && !$present)
                        $failures[] = "{$line}: option '{$label}' not offered [" . implode(',', $opts) . "]";
                    if (!$wantHas && $present)
                        $failures[] = "{$line}: option '{$label}' unexpectedly offered [" . implode(',', $opts) . "]";
                }

            } elseif (preg_match('/^P(\d+)SELECTABLE(HAS|NOT):(.+)$/', $line, $m)) {
                // Membership of a target mzID in a pending target-choice's exact legal-target set (the
                // SWUSim exact-legal-target assertion (membership form). Reads the
                // pending decision's Param — the '&'-joined candidate mzIDs (MZCHOOSE / MZMAYCHOOSE /
                // MZMULTICHOOSE, the latter prefixed "min|max|"). Leave the decision pending (don't answer
                // it) so it can be inspected. mzIDs are in the DECIDING player's frame (my*/their*).
                $p        = intval($m[1]);
                $wantHas  = ($m[2] === 'HAS');
                $mzWanted = $m[3];
                $pending  = $g->state->pendingDecision($p);
                if ($pending === null) {
                    $failures[] = "{$line}: expected a pending target-choice decision, but none found";
                } else {
                    $cands   = self::_selectableTargets($pending);
                    $present = in_array($mzWanted, $cands, true);
                    if ($wantHas && !$present)
                        $failures[] = "{$line}: '{$mzWanted}' not selectable [" . implode(',', $cands) . "]";
                    if (!$wantHas && $present)
                        $failures[] = "{$line}: '{$mzWanted}' unexpectedly selectable [" . implode(',', $cands) . "]";
                }

            } elseif (preg_match('/^P(\d+)UNITACTIONS(EXACT|HAS|NOT):(.*)$/', $line, $m)) {
                // ── THE UNIT-ACTION OFFER LIST ────────────────────────────────────────────────────────
                // Which units $player is actually OFFERED an "Action:" on, as mzIDs in their own frame —
                // i.e. $data['unitActions'] from SWUComputeActionsData, the same list the client uses to
                // decide what is clickable.
                //
                // ⚠ ADDED 2026-08-24 to close a real blind spot. The harness's `UseUnitAbility` command
                // calls the action DIRECTLY and never consults the offer list, so a card could be perfectly
                // gated and still be unreachable in a live game — invisible and unclickable — with every
                // test green. Three cards depended on that unverified path:
                //   • LAW_156 Hunter For Hire and SHD_256 Mercenary Gunship ("Any player may use this
                //     ability"), and
                //   • TS26_15 C-3P0 ("Only opponents may use this ability"),
                // all of which must be surfaced on a board the actor does NOT control ($anyPlayerUnitActions).
                // Before this assertion existed, unregistering a card from that list failed nothing.
                //
                // ⚠ Like P#HANDGLOW, this reads a value that only exists while the seat is ACTIVE:
                // SWUComputeActionsData gates on MAIN + it being $player's turn + BOTH decision queues
                // empty. Leave no decision pending in a section that uses it, or the list is empty by
                // construction rather than by fault.
                $p    = intval($m[1]);
                $kind = $m[2];
                $want = array_values(array_filter(explode('&', $m[3]), fn($x) => $x !== ''));
                $acts = [];
                if (function_exists('SWUComputeActionsData')) {
                    $d = SWUComputeActionsData($p);
                    $acts = array_values($d['unitActions'] ?? []);
                }
                if ($kind === 'EXACT') {
                    $a = $acts; $b = $want; sort($a); sort($b);
                    if ($a !== $b)
                        $failures[] = "{$line}: expected exactly [" . implode('&', $b) . "], got [" . implode('&', $a) . "]";
                } elseif ($kind === 'HAS') {
                    foreach ($want as $w)
                        if (!in_array($w, $acts, true))
                            $failures[] = "{$line}: unit action '{$w}' was NOT offered to P{$p} [" . implode('&', $acts) . "]";
                } else { // NOT
                    foreach ($want as $w)
                        if (in_array($w, $acts, true))
                            $failures[] = "{$line}: unit action '{$w}' was unexpectedly offered to P{$p} [" . implode('&', $acts) . "]";
                }

            } elseif (preg_match('/^P(\d+)ACTIONENTRIES:([^:]+):(EXACT|ENABLED|DISABLED|NOT):(.*)$/', $line, $m)) {
                // ── NAMED ACTION ABILITIES: what a surface lists for a clicker ───────────────────────────────
                // P1ACTIONENTRIES:<surface>:<mode>:<id&id|->, surface = a unit mz in P1's frame (myGroundArena-0,
                // theirSpaceArena-0, p3GroundArena-0), myBase-0 or myLeader-<idx>. EXACT = every listed id, greyed or
                // not; ENABLED / DISABLED = exactly the usable / greyed ones; NOT = none of these is listed. Sets are
                // order-insensitive; "-" is the empty set. Reads SWUActionEntriesFor directly (not gated on turn).
                $p    = intval($m[1]);
                $surf = $m[2];
                $kind = $m[3];
                $want = $m[4] === '-' ? [] : array_values(array_filter(explode('&', $m[4]), fn($x) => $x !== ''));
                $ents = function_exists('SWUActionEntriesFor') ? SWUActionEntriesFor($p, $surf) : [];
                $ids  = array_column($ents, 'id');
                $pick = match ($kind) {
                    'ENABLED'  => array_column(array_filter($ents, fn($e) => $e['enabled']), 'id'),
                    'DISABLED' => array_column(array_filter($ents, fn($e) => !$e['enabled']), 'id'),
                    default    => $ids,
                };
                if ($kind === 'NOT') {
                    foreach ($want as $w) if (in_array($w, $ids, true))
                        $failures[] = "{$line}: '{$w}' is listed [" . implode('&', $ids) . "]";
                } else {
                    $a = array_values($pick); $b = $want; sort($a); sort($b);
                    if ($a !== $b) $failures[] = "{$line}: expected [" . implode('&', $b) . "], got [" . implode('&', $a) . "]";
                }

            } elseif (preg_match('/^P(\d+)ACTIONREASON:([^:]+):([^:]+):(.*)$/', $line, $m)) {
                // The greyed reason of one entry, underscores for spaces ("Not_enough_resources").
                $p    = intval($m[1]);
                $want = str_replace('_', ' ', $m[4]);
                $got  = null;
                foreach ((function_exists('SWUActionEntriesFor') ? SWUActionEntriesFor($p, $m[2]) : []) as $e)
                    if ($e['id'] === $m[3]) $got = $e['reason'];
                if ($got !== $want) $failures[] = "{$line}: reason " . ($got === null ? "(no entry {$m[3]})" : "'{$got}'") . ", expected '{$want}'";

            } elseif (preg_match('/^P(\d+)ACTIONLABEL:([^:]+):([^:]+):(.*)$/', $line, $m)) {
                // The button label of one entry, underscores for spaces ("Leader_Ability", "Crosshair_[Exhaust]").
                $p    = intval($m[1]);
                $want = str_replace('_', ' ', $m[4]);
                $got  = null;
                foreach ((function_exists('SWUActionEntriesFor') ? SWUActionEntriesFor($p, $m[2]) : []) as $e)
                    if ($e['id'] === $m[3]) $got = $e['label'];
                if ($got !== $want) $failures[] = "{$line}: label " . ($got === null ? "(no entry {$m[3]})" : "'{$got}'") . ", expected '{$want}'";

            } elseif (preg_match('/^P(\d+)SELECTABLEEXACT:(.*)$/', $line, $m)) {
                // The FULL exact legal-target set of a pending target-choice, order-insensitive ('&'-joined
                // mzIDs, deciding player's frame). Asserts the exact legal-target set of a choice.
                $p       = intval($m[1]);
                $want    = array_values(array_filter(explode('&', $m[2]), fn($s) => $s !== ''));
                $pending = $g->state->pendingDecision($p);
                if ($pending === null) {
                    $failures[] = "{$line}: expected a pending target-choice decision, but none found";
                } else {
                    $cands = self::_selectableTargets($pending);
                    $a = $cands; $b = $want; sort($a); sort($b);
                    if ($a !== $b)
                        $failures[] = "{$line}: expected exactly [" . implode('&', $b) . "], got [" . implode('&', $a) . "]";
                }

            } elseif (preg_match('/^P(\d+)(NOT)?SEESTOPCARD$/', $line, $m)) {
                // Does player N currently have the "you may look at the top card of your deck at any
                // time" permission (LAW_094 Hondo / HMW_205 Intelligence Agency)? This is the harness's
                // FIRST visibility assertion — that gap is exactly why the clause was previously
                // recorded as untestable. It asserts the server-side PERMISSION, which is the half that
                // is game logic; the per-viewer PAYLOAD (that the entitled seat receives the card and
                // the opponent does not) is verified separately against a live GetNextTurn, since the
                // in-process runner renders no transport.
                $p    = intval($m[1]);
                $want = ($m[2] ?? '') === '';
                $has  = function_exists('_SWUCanSeeOwnTopCard') && _SWUCanSeeOwnTopCard($p);
                if ($has !== $want) {
                    $failures[] = "{$line}: expected player {$p} " . ($want ? 'to' : 'NOT to')
                        . ' have the look-at-top-card permission, but they ' . ($has ? 'do' : 'do not');
                }

            } elseif (preg_match('/^P(\d+)HASFORCE$/', $line, $m)) {
                $p = intval($m[1]);
                if (!$g->state->player($p)->force)
                    $failures[] = "{$line}: expected player $p to control the Force, but they do not";

            } elseif (preg_match('/^P(\d+)NOFORCE$/', $line, $m)) {
                $p = intval($m[1]);
                if ($g->state->player($p)->force)
                    $failures[] = "{$line}: expected player $p to NOT control the Force, but they do";

            } elseif (preg_match('/^P(\d+)BASEACTIONUSES:(\d+)$/', $line, $m)) {
                $p        = intval($m[1]);
                $expected = intval($m[2]);
                $actual   = $g->state->player($p)->base->actionUsesLeft;
                if ($actual !== $expected)
                    $failures[] = "{$line}: expected base repeatable-action uses-left {$expected} for player $p, got {$actual}";

            } elseif (preg_match('/^PHASE:(.+)$/', $line, $m)) {
                $expected = $m[1];
                $actual   = $g->state->currentPhase();
                if ($actual !== $expected)
                    $failures[] = "{$line}: expected phase {$expected}, got {$actual}";

            } elseif (preg_match('/^PHASEISNOT:(.+)$/', $line, $m)) {
                $notExpected = $m[1];
                $actual      = $g->state->currentPhase();
                if ($actual === $notExpected)
                    $failures[] = "{$line}: phase should not be {$notExpected}, but it is";

            } elseif (preg_match('/^INITIATIVECOUNTER:(.+)$/', $line, $m)) {
                $expected = $m[1];
                $actual   = $g->state->initiativeCounter();
                if ($actual !== $expected)
                    $failures[] = "{$line}: expected initiative counter {$expected}, got {$actual}";

            } elseif (preg_match('/^P(\d+)RESAVAILABLE:(\d+)$/', $line, $m)) {
                $p        = intval($m[1]);
                $expected = intval($m[2]);
                $actual   = $g->state->player($p)->resources->readyCount();
                if ($actual !== $expected)
                    $failures[] = "{$line}: expected ready resources {$expected}, got {$actual}";

            } elseif (preg_match('/^P(\d+)HANDCOUNT:(\d+)$/', $line, $m)) {
                $p        = intval($m[1]);
                $expected = intval($m[2]);
                $actual   = $g->state->player($p)->hand->count();
                if ($actual !== $expected)
                    $failures[] = "{$line}: expected hand count {$expected}, got {$actual}";

            } elseif (preg_match('/^P(\d+)DISCARDCOUNT:(\d+)$/', $line, $m)) {
                $p        = intval($m[1]);
                $expected = intval($m[2]);
                $actual   = $g->state->player($p)->discard->count();
                if ($actual !== $expected)
                    $failures[] = "{$line}: expected discard count {$expected}, got {$actual}";

            // ⚠ Widened from P[12] to any seat (2026-08-21): the Twin Suns sweep needs to assert WHICH
            // far seat's discard a card landed in — with P1/P2 only, a four-seat "who took from whom"
            // section cannot be written at all, and counts alone do not distinguish direction.
            } elseif (preg_match('/^P(\d+)DISCARDUNIT:(\d+):(CARDID|MODIFIER|FROM):(.*)$/', $line, $m)) {
                $p       = intval($m[1]);
                $idx     = intval($m[2]);
                $field   = $m[3];
                $expected = $m[4];
                $discard = $g->getDiscard($p);
                $actual  = null;
                $count   = 0;
                foreach ($discard as $entry) {
                    if ($entry->removed ?? false) continue;
                    if ($count === $idx) { $actual = $entry; break; }
                    $count++;
                }
                if ($actual === null) {
                    $failures[] = "P{$p}DISCARDUNIT:{$idx} not found";
                } else {
                    $propMap = ['CARDID' => 'CardID', 'FROM' => 'From', 'MODIFIER' => 'Modifier'];
                    $prop = $propMap[$field];
                    $val = $actual->$prop ?? '';
                    // Named Action abilities: a Modifier is a LIST of grants with their sources ("TPP:SHD_135,TPP1U:HMW_122");
                    // MODIFIER compares the grant kinds only ("TPP,TPP1U"), so a single-grant expectation reads as before.
                    if ($field === 'MODIFIER' && function_exists('SWUDiscardGrantList'))
                        $val = implode(',', array_column(SWUDiscardGrantList((string)$val), 'mod'));
                    if ($val !== $expected)
                        $failures[] = "{$line}: expected {$field} {$expected}, got {$val}";
                }

            } elseif (preg_match('/^P(\d+)PURGEDUNIT:(\d+):(CARDID|TURN):(.*)$/', $line, $m)) {
                $p = intval($m[1]); $idx = intval($m[2]); $expected = $m[4];
                $live = array_values(array_filter(GetPurged($p), fn($o) => empty($o->removed)));
                if (!isset($live[$idx])) {
                    $failures[] = "P{$p}PURGEDUNIT:{$idx} not found";
                } else {
                    $val = strval($m[3] === 'CARDID' ? $live[$idx]->CardID : $live[$idx]->Turn);
                    if ($val !== $expected) $failures[] = "{$line}: expected {$m[3]} {$expected}, got {$val}";
                }

            } elseif (preg_match('/^P(\d+)HANDCARD:(\d+):(\S+)$/', $line, $m)) {
                $p        = intval($m[1]);
                $idx      = intval($m[2]);
                $expected = $m[3];
                $hand     = $g->getHand($p);
                $actual   = null;
                $count    = 0;
                foreach ($hand as $entry) {
                    if ($entry->removed ?? false) continue;
                    if ($count === $idx) { $actual = $entry; break; }
                    $count++;
                }
                if ($actual === null) {
                    $failures[] = "P{$p}HANDCARD:{$idx} not found";
                } elseif (($actual->CardID ?? '') !== $expected) {
                    $failures[] = "{$line}: expected hand card {$expected}, got " . ($actual->CardID ?? '');
                }

            } elseif (preg_match('/^P(\d+)DECKCOUNT:(\d+)$/', $line, $m)) {
                $p        = intval($m[1]);
                $expected = intval($m[2]);
                $actual   = $g->state->player($p)->deck->count();
                if ($actual !== $expected)
                    $failures[] = "{$line}: expected deck count {$expected}, got {$actual}";

            } elseif (preg_match('/^P(\d+)DECKTOPCARD:(\S+)$/', $line, $m)) {
                $p        = intval($m[1]);
                $expected = $m[2];
                $actual   = $g->state->player($p)->deck->topCardID();
                if ($actual !== $expected)
                    $failures[] = "{$line}: expected deck top card {$expected}, got " . ($actual ?? 'null');

            } elseif (preg_match('/^P(\d+)GROUNDARENACOUNT:(\d+)$/', $line, $m)) {
                $p        = intval($m[1]);
                $expected = intval($m[2]);
                $actual   = $g->state->player($p)->groundArena->count();
                if ($actual !== $expected)
                    $failures[] = "{$line}: expected ground arena count {$expected}, got {$actual}";

            } elseif (preg_match('/^P(\d+)SPACEARENACOUNT:(\d+)$/', $line, $m)) {
                $p        = intval($m[1]);
                $expected = intval($m[2]);
                $actual   = $g->state->player($p)->spaceArena->count();
                if ($actual !== $expected)
                    $failures[] = "{$line}: expected space arena count {$expected}, got {$actual}";

            } elseif (preg_match('/^P(\d+)(GROUND|SPACE)ARENAUNIT:(\d+):(.+)$/', $line, $m)) {
                $p       = intval($m[1]);
                $arena   = strtolower($m[2]) . 'Arena';   // 'groundArena' or 'spaceArena'
                $idx     = intval($m[3]);
                $assert  = $m[4];

                try {
                    $unit = $g->state->player($p)->$arena->get($idx);
                } catch (OutOfBoundsException $e) {
                    $failures[] = "{$line}: " . $e->getMessage();
                    continue;
                }

                if ($assert === 'READY') {
                    if (!$unit->isReady())
                        $failures[] = "{$line}: unit is exhausted, expected ready";

                } elseif ($assert === 'EXHAUSTED') {
                    if ($unit->isReady())
                        $failures[] = "{$line}: unit is ready, expected exhausted";

                } elseif (preg_match('/^CARDID:(.+)$/', $assert, $am)) {
                    $expected = $am[1];
                    $actual   = $unit->cardID;
                    if ($actual !== $expected)
                        $failures[] = "{$line}: expected cardID {$expected}, got {$actual}";

                } elseif (preg_match('/^DAMAGE:(\d+)$/', $assert, $am)) {
                    $expected = intval($am[1]);
                    $actual   = $unit->damage;
                    if ($actual !== $expected)
                        $failures[] = "{$line}: expected damage {$expected}, got {$actual}";

                } elseif (preg_match('/^POWER:(\d+)$/', $assert, $am)) {
                    $expected = intval($am[1]);
                    $actual   = $unit->currentPower();
                    if ($actual !== $expected)
                        $failures[] = "{$line}: expected power {$expected}, got {$actual}";

                } elseif (preg_match('/^HP:(\d+)$/', $assert, $am)) {
                    $expected = intval($am[1]);
                    $actual   = $unit->currentHP();
                    if ($actual !== $expected)
                        $failures[] = "{$line}: expected hp {$expected}, got {$actual}";

                } elseif (preg_match('/^UPGRADECOUNT:(\d+)$/', $assert, $am)) {
                    $expected = intval($am[1]);
                    $actual   = $unit->upgradeCount();
                    if ($actual !== $expected)
                        $failures[] = "{$line}: expected upgrade count {$expected}, got {$actual}";

                } elseif (preg_match('/^SHIELDCOUNT:(\d+)$/', $assert, $am)) {
                    $expected = intval($am[1]);
                    $actual   = 0;
                    for ($i = 0; $i < $unit->upgradeCount(); $i++) {
                        if ($unit->upgrade($i)->cardID === 'SOR_T02') $actual++;
                    }
                    if ($actual !== $expected)
                        $failures[] = "{$line}: expected shield token count {$expected}, got {$actual}";

                } elseif (preg_match('/^ADVANTAGECOUNT:(\d+)$/', $assert, $am)) {
                    $expected = intval($am[1]);
                    $actual   = 0;
                    for ($i = 0; $i < $unit->upgradeCount(); $i++) {
                        if ($unit->upgrade($i)->cardID === 'ASH_T02') $actual++;
                    }
                    if ($actual !== $expected)
                        $failures[] = "{$line}: expected advantage token count {$expected}, got {$actual}";

                } elseif (preg_match('/^UPGRADE:(\d+):CARDID:(.+)$/', $assert, $am)) {
                    $upgradeIdx = intval($am[1]);
                    $expected   = $am[2];
                    try {
                        $actual = $unit->upgrade($upgradeIdx)->cardID;
                        if ($actual !== $expected)
                            $failures[] = "{$line}: expected upgrade cardID {$expected}, got {$actual}";
                    } catch (OutOfBoundsException $e) {
                        $failures[] = "{$line}: " . $e->getMessage();
                    }

                // Traits may be multi-word ("Capital Ship", "Force Wielder"), so spaces are allowed.
                } elseif (preg_match('/^HASTRAIT:([\w ]+)$/', $assert, $am)) {
                    if (!$unit->hasTrait(trim($am[1])))
                        $failures[] = "{$line}: expected unit to have trait " . trim($am[1]);

                } elseif (preg_match('/^NOTTRAIT:([\w ]+)$/', $assert, $am)) {
                    if ($unit->hasTrait(trim($am[1])))
                        $failures[] = "{$line}: expected unit to NOT have trait " . trim($am[1]);

                } elseif (preg_match('/^HASKEYWORD:(\w+)$/', $assert, $am)) {
                    if (!$unit->hasKeyword($am[1]))
                        $failures[] = "{$line}: expected unit to have keyword {$am[1]}";

                } elseif (preg_match('/^NOTKEYWORD:(\w+)$/', $assert, $am)) {
                    if ($unit->hasKeyword($am[1]))
                        $failures[] = "{$line}: expected unit to NOT have keyword {$am[1]}";

                // KEYWORDVALUE:Raid:3 — the stacked total of a VALUE keyword (Raid/Restore/Exploit).
                } elseif (preg_match('/^KEYWORDVALUE:(\w+):(\d+)$/', $assert, $am)) {
                    $kv = $unit->keywordValue($am[1]);
                    if ($kv !== intval($am[2]))
                        $failures[] = "{$line}: expected {$am[1]} value {$am[2]}, got {$kv}";

                } elseif ($assert === 'ISLEADERUNIT') {
                    if (!$unit->isLeaderUnit())
                        $failures[] = "{$line}: expected unit to be a Leader Unit, but it is not";

                } elseif ($assert === 'NOTLEADERUNIT') {
                    if ($unit->isLeaderUnit())
                        $failures[] = "{$line}: expected unit to NOT be a Leader Unit, but it is";

                } else {
                    $failures[] = "Unknown unit assertion in: {$line}";
                }

            } elseif (preg_match('/^P(\d+)LEADERCOUNT:(\d+)$/', $line, $m)) {
                // Twin Suns: number of live leaders for a seat.
                $p = intval($m[1]); $expected = intval($m[2]);
                $arr = &GetLeader($p);
                $live = 0;
                for ($i = 0; $i < count($arr); $i++) {
                    if (!isset($arr[$i]->removed) || !$arr[$i]->removed) $live++;
                }
                if ($live !== $expected)
                    $failures[] = "{$line}: expected {$expected} live leaders, got {$live}";

            } elseif (preg_match('/^P(\d+)LEADER(\d+)DEPLOYED:(true|false)$/', $line, $m)) {
                // Twin Suns: deployed state of the $idx-th live leader (per-instance).
                $p = intval($m[1]); $idx = intval($m[2]); $expected = ($m[3] === 'true');
                $L = SWUGetLeaderByIndex($p, $idx);
                if ($L === null) $failures[] = "{$line}: no live leader at index {$idx}";
                elseif ((bool)($L->Deployed ?? false) !== $expected)
                    $failures[] = "{$line}: leader {$idx} deployed=" . var_export((bool)($L->Deployed ?? false), true)
                                . ", expected " . var_export($expected, true);

            } elseif (preg_match('/^P(\d+)LEADER(\d+):(READY|EXHAUSTED)$/', $line, $m)) {
                // Twin Suns: ready/exhausted state of the $idx-th live leader (per-instance).
                $p = intval($m[1]); $idx = intval($m[2]); $wantReady = ($m[3] === 'READY');
                $L = SWUGetLeaderByIndex($p, $idx);
                if ($L === null) $failures[] = "{$line}: no live leader at index {$idx}";
                elseif ((bool)($L->Ready ?? false) !== $wantReady)
                    $failures[] = "{$line}: leader {$idx} " . ((bool)($L->Ready ?? false) ? 'ready' : 'exhausted')
                                . ", expected " . ($wantReady ? 'ready' : 'exhausted');

            } elseif (preg_match('/^P(\d+)LEADER:(.+)$/', $line, $m)) {
                $p      = intval($m[1]);
                $assert = $m[2];
                try {
                    $leader = $g->state->player($p)->leader;
                } catch (RuntimeException $e) {
                    $failures[] = "{$line}: " . $e->getMessage();
                    continue;
                }

                if ($assert === 'READY') {
                    if (!$leader->isReady())
                        $failures[] = "{$line}: leader is exhausted, expected ready";

                } elseif ($assert === 'EXHAUSTED') {
                    if ($leader->isReady())
                        $failures[] = "{$line}: leader is ready, expected exhausted";

                } elseif ($assert === 'DEPLOYED') {
                    if (!$leader->isDeployed())
                        $failures[] = "{$line}: leader is not deployed, expected deployed";

                } elseif ($assert === 'NOTDEPLOYED') {
                    if ($leader->isDeployed())
                        $failures[] = "{$line}: leader is deployed, expected not deployed";

                } elseif ($assert === 'EPICUSED') {
                    if (!$leader->epicActionUsed())
                        $failures[] = "{$line}: epic action is available, expected used";

                } elseif ($assert === 'EPICAVAILABLE') {
                    if ($leader->epicActionUsed())
                        $failures[] = "{$line}: epic action is used, expected available";

                } else {
                    $failures[] = "Unknown leader assertion in: {$line}";
                }

            } elseif (preg_match('/^P(\d+)(NO)?GLOBALEFFECT:(\S+)$/', $line, $m)) {
                // GlobalEffects phase/round flags (SWU_FRIENDLY_UPGRADE_DEFEATED, SWU_PLAYED_*, …).
                // There was a GIVEN seeder (WithP{n}GlobalEffect) but no way to OBSERVE one.
                $has = GlobalEffectCount(intval($m[1]), $m[3]) > 0;
                $want = ($m[2] ?? '') !== 'NO';
                if ($has !== $want)
                    $failures[] = "{$line}: expected flag {$m[3]} " . ($want ? "SET" : "ABSENT")
                                . " for P{$m[1]}, it was " . ($has ? "set" : "absent");

            } elseif (preg_match('/^P(\d+)BASE:UPGRADECOUNT:(\d+)$/', $line, $m)) {
                // Attached FORTIFY upgrades on that player's base.
                try {
                    $got = $g->state->player(intval($m[1]))->base->upgradeCount;
                } catch (RuntimeException $e) { $failures[] = "{$line}: " . $e->getMessage(); continue; }
                if ($got !== intval($m[2]))
                    $failures[] = "{$line}: expected {$m[2]} base upgrade(s), got {$got}";

            } elseif (preg_match('/^P(\d+)BASE:UPGRADE:(\d+):CARDID:(\S+)$/', $line, $m)) {
                try {
                    $ups = $g->state->player(intval($m[1]))->base->upgrades;
                } catch (RuntimeException $e) { $failures[] = "{$line}: " . $e->getMessage(); continue; }
                $idx = intval($m[2]);
                $got = isset($ups[$idx]) ? ($ups[$idx]->CardID ?? '') : '(none)';
                if ($got !== $m[3])
                    $failures[] = "{$line}: expected {$m[3]} at base upgrade index {$idx}, got {$got}";

            } elseif (preg_match('/^P(\d+)BASE:(EPICUSED|EPICAVAILABLE)$/', $line, $m)) {
                $p      = intval($m[1]);
                $assert = $m[2];
                try {
                    $base = $g->state->player($p)->base;
                } catch (RuntimeException $e) {
                    $failures[] = "{$line}: " . $e->getMessage();
                    continue;
                }

                if ($assert === 'EPICUSED') {
                    if (!$base->epicActionUsed)
                        $failures[] = "{$line}: base epic action is available, expected used";

                } elseif ($assert === 'EPICAVAILABLE') {
                    if ($base->epicActionUsed)
                        $failures[] = "{$line}: base epic action is used, expected available";
                }

            } elseif (preg_match('/^EFFECTSTACKCOUNT:(\d+)$/', $line, $m)) {
                $stack = GetEffectStack();
                $count = count(array_filter($stack, fn($e) => empty($e->removed ?? false)));
                if ($count !== intval($m[1]))
                    $failures[] = "{$line}: expected {$m[1]} EffectStack entries, got {$count}";

            } elseif (preg_match('/^EFFECTSTACKHAS:(\w+)$/', $line, $m)) {
                $stack = GetEffectStack();
                $found = false;
                foreach ($stack as $e) {
                    if (!empty($e->removed ?? false)) continue;
                    if (($e->TriggerType ?? '') === $m[1]) { $found = true; break; }
                }
                if (!$found)
                    $failures[] = "{$line}: no EffectStack entry with TriggerType={$m[1]}";

            } elseif (preg_match('/^LOGCONTAINS:(.+)$/', $line, $m)) {
                $needle  = trim($m[1]);
                $rawLog  = $g->state->gameLog();
                $entries = $rawLog !== '' ? explode('<NL>', $rawLog) : [];
                $found   = false;
                foreach ($entries as $entry) {
                    if (str_contains(self::_logText($entry), $needle)) { $found = true; break; }
                }
                if (!$found)
                    $failures[] = "{$line}: no log entry whose text contains '{$needle}'";

            // LOGTYPE:<TYPE>:<text> — the entry whose text contains <text> carries log type <TYPE>.
            //
            // The type is NOT cosmetic: the client builds the row's class as 'swu-log-' + type with no
            // whitelist (GameLayoutShared.php), so the type IS the styling, and since 2026-09-26 it also
            // carries meaning — ELIMINATED is red to signal "the game is ending this phase", while an
            // administrative exit (kick / concede) must stay neutral.
            // ⚠ THE OTHER LOG ASSERTIONS CANNOT EXPRESS THIS. They all match the entry TEXT and never
            // its TYPE| prefix, so `LOGCOUNT:0:ELIMINATED|` is vacuously true and a build that reddened
            // every removal would pass every one of them.
            } elseif (preg_match('/^LOGTYPE:([A-Z_]+):(.+)$/', $line, $m)) {
                $wantType = $m[1];
                $needle   = trim($m[2]);
                $rawLog   = $g->state->gameLog();
                $entries  = $rawLog !== '' ? explode('<NL>', $rawLog) : [];
                $seen     = [];
                foreach ($entries as $entry) {
                    if (!str_contains(self::_logText($entry), $needle)) continue;
                    $seen[] = self::_logField($entry, 'type');
                }
                if (empty($seen))
                    $failures[] = "{$line}: no log entry whose text contains '{$needle}'";
                elseif (!in_array($wantType, $seen, true))
                    $failures[] = "{$line}: entr" . (count($seen) === 1 ? 'y has' : 'ies have')
                                . " type [" . implode(',', $seen) . "], expected {$wantType}";

            // LOGCOUNT:<n>:<text> — exactly N log entries whose text contains <text>. The duplicate guard
            // for the game-log sweep: a central log line plus a leftover per-card one reads fine under
            // LOGCONTAINS and shows the player the same event twice.
            } elseif (preg_match('/^LOGCOUNT:(\d+):(.+)$/', $line, $m)) {
                $want    = intval($m[1]);
                $needle  = trim($m[2]);
                $rawLog  = $g->state->gameLog();
                $entries = $rawLog !== '' ? explode('<NL>', $rawLog) : [];
                $n = 0;
                foreach ($entries as $entry) {
                    if (str_contains(self::_logText($entry), $needle)) $n++;
                }
                if ($n !== $want)
                    $failures[] = "{$line}: expected {$want} log entr" . ($want === 1 ? 'y' : 'ies') . " containing '{$needle}', found {$n}";

            // P<n>LOGSEES:<text> / P<n>LOGNOTSEES:<text> — what seat <n> can SEE in the log, by the same rule
            // GetNextTurn.php applies per viewer: an entry is visible when its visibility is ALL or lists the
            // seat tag. The hidden-information half of the sweep (draws, scry) is only testable this way.
            } elseif (preg_match('/^P(\d+)LOG(SEES|NOTSEES):(.+)$/', $line, $m)) {
                $seat    = 'P' . intval($m[1]);
                $needle  = trim($m[3]);
                $rawLog  = $g->state->gameLog();
                $entries = $rawLog !== '' ? explode('<NL>', $rawLog) : [];
                $sees = false;
                foreach ($entries as $entry) {
                    $vis = self::_logField($entry, 'visibility');
                    $ok  = $vis === 'ALL' || in_array($seat, array_map('trim', explode(',', $vis)), true);
                    if ($ok && str_contains(self::_logText($entry), $needle)) { $sees = true; break; }
                }
                if ($m[2] === 'SEES' && !$sees)
                    $failures[] = "{$line}: {$seat} cannot see any log entry containing '{$needle}'";
                if ($m[2] === 'NOTSEES' && $sees)
                    $failures[] = "{$line}: {$seat} CAN see a log entry containing '{$needle}'";

            } elseif (preg_match('/^LASTLOGCONTAINS:(.+)$/', $line, $m)) {
                $needle  = trim($m[1]);
                $rawLog  = $g->state->gameLog();
                $entries = $rawLog !== '' ? array_filter(explode('<NL>', $rawLog)) : [];
                $last    = end($entries);
                $text    = $last !== false ? self::_logText($last) : '';
                if (!str_contains($text, $needle))
                    $failures[] = "{$line}: last log entry text '{$text}' does not contain '{$needle}'";

            } elseif (preg_match('/^P(\d+)HANDPILOTPLAYABLE:(\d+)$/', $line, $m)) {
                $p   = intval($m[1]);
                $idx = intval($m[2]);
                $list = $g->getPilotPlayableHand($p);
                if (!in_array($idx, $list, true))
                    $failures[] = "{$line}: hand index {$idx} not in pilotPlayableHand " . json_encode($list);

            } elseif (preg_match('/^P(\d+)HANDPILOTPLAYABLENOT:(\d+)$/', $line, $m)) {
                $p   = intval($m[1]);
                $idx = intval($m[2]);
                $list = $g->getPilotPlayableHand($p);
                if (in_array($idx, $list, true))
                    $failures[] = "{$line}: hand index {$idx} should NOT be in pilotPlayableHand " . json_encode($list);

            } else {
                $failures[] = "Unknown EXPECT assertion: {$line}";
            }
        }
        return $failures;
    }
}

// Twin Suns (Phase 3): decode a WHEN attack target that names a SPECIFIC opponent seat, for N-player
// combat tests. 'P<seat>G<idx>' → "p{seat}GroundArena-{idx}", 'P<seat>S<idx>' → "p{seat}SpaceArena-{idx}",
// 'P<seat>B' → "p{seat}Base-0". Returns null for any other form (the 2-player 'BASE'/'S<n>'/'G<n>'/index
// syntaxes are handled by the caller and stay byte-identical).
// True if an attack target is already a full zone mzID ("theirGroundArena-2", "p3SpaceArena-0",
// "theirBase-0"). Those are passed through verbatim.
//
// ⚠ WHY THIS EXISTS: the attack steps used to do `intval($target)` on whatever was after the second
// colon. `intval("theirGroundArena-1")` is **0**, so writing the full mzID — the natural thing to do,
// since every AnswerDecision uses that form — silently attacked index 0 instead. Tests written that
// way passed against the WRONG defender, and it manufactured at least one phantom "engine bug".
function _schemaIsFullMzID(string $target): bool {
    return (bool)preg_match('/^(their|my|p\d+)[A-Za-z]+-\d+$/', $target);
}

// Parse the bare-number form of an attack target index. Anything that is neither empty nor a plain
// integer is a typo or an unsupported spelling — fail LOUDLY instead of silently resolving to 0.
function _schemaAttackIdx(string $target): int {
    if ($target === '') return 0;                       // "AttackGroundArena:0" → first enemy unit
    if (preg_match('/^\d+$/', $target)) return intval($target);
    throw new RuntimeException("unrecognised attack target '{$target}' "
        . "(use a bare index like '1', a full mzID like 'theirGroundArena-1', 'BASE', "
        . "'S<idx>'/'G<idx>' for cross-arena, or a Twin Suns 'P<seat>G<idx>')");
}

function _twSchemaSeatTarget(string $target): ?string {
    if (!preg_match('/^P(\d+)([GSB])(\d*)$/', $target, $m)) return null;
    $seat = intval($m[1]);
    $idx  = $m[3] === '' ? 0 : intval($m[3]);
    if ($m[2] === 'B') return "p{$seat}Base-0";
    return $m[2] === 'G' ? "p{$seat}GroundArena-{$idx}" : "p{$seat}SpaceArena-{$idx}";
}
