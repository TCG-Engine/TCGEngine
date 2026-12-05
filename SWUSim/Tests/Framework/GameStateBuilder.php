<?php

class GameStateBuilder {
    private int    $_activePlayer    = 1;
    private string $_phase           = 'MAIN';
    private int    $_round           = 1;
    private int    $_initiativePlayer = 1;
    private bool   $_initiativeClaimed = false;
    private array  $_myBase          = [];
    private array  $_theirBase       = [];
    private array  $_seatBases       = []; // Twin Suns: bases for seats 3/4, keyed by seat
    private array  $_seatLeaders     = []; // Twin Suns: leaders for seats 3/4, keyed by seat -> ['l1'=>spec,'l2'=>spec]
    private array  $_myLeader        = [];
    private array  $_theirLeader     = [];
    private array  $_myLeader2       = []; // Twin Suns: optional second leader for seat 1
    private array  $_theirLeader2    = []; // Twin Suns: optional second leader for seat 2
    private array  $_resources       = []; // [[player, cardID, count, allReady, controller]]
    private array  $_hand            = []; // [[player, cardID]]
    private array  $_deck            = []; // [[player, cardID]]
    private array  $_discard         = []; // [[player, cardID]]
    private array  $_purged          = []; // [[player, cardID]]
    private array  $_groundUnits     = [1 => [], 2 => [], 3 => [], 4 => []];
    private array  $_spaceUnits      = [1 => [], 2 => [], 3 => [], 4 => []];
    private array  $_groundUpgradeRequests = [1 => [], 2 => [], 3 => [], 4 => []]; // WithP{n}GroundArenaUpgrade, keyed by FINAL arena index
    private array  $_baseUpgradeRequests   = [1 => [], 2 => [], 3 => [], 4 => []]; // WithP{n}BaseUpgrade (Fortify)
    private array  $_defeatedPlayers = [];
    private array  $_forcePlayers    = []; // players who control their Force token (CR §37)
    private int    $_nextUID         = 1;
    private ?string $_seatOrder      = null; // Twin Suns: clockwise seat list "123"; null = leave default "12"
    private ?string $_liveSeats      = null; // Twin Suns: non-eliminated seat list; null = mirror seat order
    private array   $_eliminatedSeats = []; // seats to run the REAL elimination on, after the board is built

    // ── Turn context ─────────────────────────────────────────────

    public function WithActivePlayer(int $player): self {
        $this->_activePlayer = $player;
        return $this;
    }

    public function WithGamePhase(string $phase): self {
        // 'ActionPhase' maps to engine's 'MAIN'
        $this->_phase = ($phase === 'ActionPhase') ? 'MAIN' : $phase;
        return $this;
    }

    public function WithCurrentRoundBeing(int $round): self {
        $this->_round = $round;
        return $this;
    }

    public function WithInitiativePlayerBeing(int $player): self {
        $this->_initiativePlayer = $player;
        return $this;
    }

    public function WithInitiativeClaimed(): self {
        $this->_initiativeClaimed = true;
        return $this;
    }

    // Twin Suns: seat lists are single-digit concatenations ("123"). SeatOrder = clockwise turn order;
    // LiveSeats = non-eliminated subset (defaults to SeatOrder when not set).
    public function WithSeatOrder(string $seatOrder): self {
        $this->_seatOrder = $seatOrder;
        return $this;
    }

    public function WithLiveSeats(string $liveSeats): self {
        $this->_liveSeats = $liveSeats;
        return $this;
    }

    // Seats that were ALREADY ELIMINATED when the fixture starts. Digit string, like the two above
    // ("3", "34"). Applied at the very END of build() by calling the engine's own SWUEliminateSeat(),
    // so the dead seat's board is cleaned up exactly as a real elimination cleans it: units owned by
    // that seat set aside (captives rescued first), units it merely CONTROLLED returned to their
    // owners' discards, its base marked removed, its decision queue and TempZone drained, and any
    // Blast/Plan/Initiative counter it held released back to centre.
    //
    // ⚠ NOT the same as WithLiveSeats, which writes the live-seat LIST and nothing else. A fixture
    // using WithLiveSeats alone leaves the dead seat's units standing in its arena and its base
    // readable — fine for consumers that filter by LiveSeats, invisible drift for consumers that read
    // a seat's board directly. Use this one whenever the test can observe the dead seat's BOARD.
    public function WithEliminatedSeats(string $seats): self {
        foreach (str_split(trim($seats)) as $ch) {
            if ($ch === '') continue;
            $this->_eliminatedSeats[] = intval($ch);
        }
        return $this;
    }

    // ── Bases ─────────────────────────────────────────────────────

    public function MyBase(string $cardID, int $damage = 0, bool $epicActionUsed = false, int $numUses = 0): self {
        $this->_myBase = ['cardID' => $cardID, 'damage' => $damage, 'epicActionUsed' => $epicActionUsed, 'numUses' => $numUses];
        return $this;
    }

    public function TheirBase(string $cardID, int $damage = 0, bool $epicActionUsed = false, int $numUses = 0): self {
        $this->_theirBase = ['cardID' => $cardID, 'damage' => $damage, 'epicActionUsed' => $epicActionUsed, 'numUses' => $numUses];
        return $this;
    }

    // Twin Suns: seed a base for an arbitrary seat (seats 3/4 — seats 1/2 come from CommonSetup / MyBase /
    // TheirBase). Needed for N-player combat tests that assert base damage on a specific opponent.
    public function WithBaseForPlayer(int $player, string $cardID, int $damage = 0, bool $epicActionUsed = false, int $numUses = 0): self {
        $this->_seatBases[$player] = ['cardID' => $cardID, 'damage' => $damage, 'epicActionUsed' => $epicActionUsed, 'numUses' => $numUses];
        return $this;
    }

    // ── Leaders ───────────────────────────────────────────────────
    // arg order matches TS: (cardID, ready=true, deployed=false, epicActionUsed=false)

    // $deployMode: '' = leader side only (no board presence); 'unit' = also place a real
    // ground-arena leader unit linked via DeployedUniqueID; 'pilot' = attach the leader as a
    // Pilot upgrade onto the player's first friendly arena unit (host Vehicle).
    // $damage applies to the deployed leader UNIT (deployMode='unit'); ignored otherwise (an
    // undeployed leader and a Pilot-attached leader carry no unit damage of their own).
    // $indexOverride (>=0): ground-arena position to insert the deployed leader unit at, shifting the
    // other units up. ONLY honored for deployMode='unit' (a real deployed leader unit); ignored for
    // pilot/flag/undeployed. -1 = append at the end (default, prior behavior).
    public function MyLeader(string $cardID, bool $ready = true, bool $deployed = false, bool $epicActionUsed = false, string $deployMode = '', int $damage = 0, int $indexOverride = -1): self {
        $this->_myLeader = ['cardID' => $cardID, 'ready' => $ready, 'deployed' => $deployed, 'epicActionUsed' => $epicActionUsed, 'deployMode' => $deployMode, 'damage' => $damage, 'indexOverride' => $indexOverride];
        return $this;
    }

    public function TheirLeader(string $cardID, bool $ready = true, bool $deployed = false, bool $epicActionUsed = false, string $deployMode = '', int $damage = 0, int $indexOverride = -1): self {
        $this->_theirLeader = ['cardID' => $cardID, 'ready' => $ready, 'deployed' => $deployed, 'epicActionUsed' => $epicActionUsed, 'deployMode' => $deployMode, 'damage' => $damage, 'indexOverride' => $indexOverride];
        return $this;
    }

    // Twin Suns: a second leader per seat. Phase 2 tests seed two UNDEPLOYED leaders and deploy them
    // live via SWUDeployLeader in the WHEN section (so DeployedUniqueID is set by the real engine).
    // A pre-`deployed=true` second leader is added to the zone but its arena unit is NOT spliced here.
    public function MyLeader2(string $cardID, bool $ready = true, bool $deployed = false, bool $epicActionUsed = false): self {
        $this->_myLeader2 = ['cardID' => $cardID, 'ready' => $ready, 'deployed' => $deployed, 'epicActionUsed' => $epicActionUsed];
        return $this;
    }

    public function TheirLeader2(string $cardID, bool $ready = true, bool $deployed = false, bool $epicActionUsed = false): self {
        $this->_theirLeader2 = ['cardID' => $cardID, 'ready' => $ready, 'deployed' => $deployed, 'epicActionUsed' => $epicActionUsed];
        return $this;
    }

    // Twin Suns: leaders for an arbitrary seat (3/4 — seats 1/2 use My/TheirLeader). Undeployed only
    // (no deployed-unit splice for seats 3/4, matching MyLeader2's simpler capability); enough to show
    // a full two-leader board for those seats. First → live index 0, second → index 1.
    public function WithLeaderForSeat(int $seat, string $cardID, bool $ready = true, bool $deployed = false, bool $epicActionUsed = false): self {
        $this->_seatLeaders[$seat]['l1'] = ['cardID' => $cardID, 'ready' => $ready, 'deployed' => $deployed, 'epicActionUsed' => $epicActionUsed];
        return $this;
    }

    public function WithLeader2ForSeat(int $seat, string $cardID, bool $ready = true, bool $deployed = false, bool $epicActionUsed = false): self {
        $this->_seatLeaders[$seat]['l2'] = ['cardID' => $cardID, 'ready' => $ready, 'deployed' => $deployed, 'epicActionUsed' => $epicActionUsed];
        return $this;
    }

    // ── Resources ─────────────────────────────────────────────────

    public function FillResourcesForPlayer(int $player, string $cardID, int $count, bool $allReady = true, int $controller = 0): self {
        $this->_resources[] = [
            'player'     => $player,
            'cardID'     => $cardID,
            'count'      => $count,
            'allReady'   => $allReady,
            'controller' => $controller ?: $player,
        ];
        return $this;
    }

    // A single resource in $seat's resource zone OWNED by $owner (e.g. an enemy card put into your
    // resources by SHD_122 Arquitens Assault Cruiser). A return-to-hand of it goes to the OWNER's hand.
    public function WithControlledResourceForPlayer(int $seat, string $cardID, int $owner, bool $ready = true): self {
        $this->_resources[] = [
            'player'     => $seat,
            'cardID'     => $cardID,
            'count'      => 1,
            'allReady'   => $ready,
            'controller' => $seat,
            'owner'      => $owner,
        ];
        return $this;
    }

    // ── Hand / Deck ───────────────────────────────────────────────

    public function WithCardInHandForPlayer(int $player, string $cardID): self {
        $this->_hand[] = ['player' => $player, 'cardID' => $cardID];
        return $this;
    }

    public function WithCardInDeckForPlayer(int $player, string $cardID): self {
        $this->_deck[] = ['player' => $player, 'cardID' => $cardID];
        return $this;
    }

    public function WithCardInDiscardForPlayer(int $player, string $cardID): self {
        $this->_discard[] = ['player' => $player, 'cardID' => $cardID];
        return $this;
    }

    public function WithCardInPurgedForPlayer(int $player, string $cardID): self {
        $this->_purged[] = ['player' => $player, 'cardID' => $cardID];
        return $this;
    }

    // ── Arena units ───────────────────────────────────────────────
    // ready=true → Status 1 (ready); ready=false → Status 0 (exhausted)
    // controller=0 → same as owner ($player)

    // $turnEffects: '~'-delimited active TurnEffects on the unit (e.g. "LOF_045~SENTINEL^SEC_041"),
    // or "-" for none. Serialized straight into the arena entry's TurnEffects field.
    public function WithGroundUnitForPlayer(int $player, string $cardID, bool $ready = true, int $damage = 0, int $controller = 0, string $turnEffects = '-'): self {
        $this->_groundUnits[$player][] = [
            'cardID'      => $cardID,
            'ready'       => $ready,
            'damage'      => $damage,
            'controller'  => $controller ?: $player,
            'upgrades'    => [],
            'turnEffects' => $turnEffects,
        ];
        return $this;
    }

    // Twin Suns Phase 5: seed a GlobalEffects flag on a seat (e.g. SWU_SHD208_LOSE for a Final
    // Showdown elimination test). seat → [CardID,...].
    private array $_seatGlobalEffects = [];
    public function WithGlobalEffectForPlayer(int $seat, string $cardID): self {
        $this->_seatGlobalEffects[$seat][] = $cardID;
        return $this;
    }

    // Twin Suns Phase 5: a ground unit placed in $seat's arena but OWNED by $owner (mind-controlled
    // onto $seat's board). Controller = $seat, Owner = $owner — the only builder path that sets Owner
    // ≠ arena seat, needed for elimination-cleanup tests.
    public function WithControlledGroundUnitForPlayer(int $seat, string $cardID, int $owner, bool $ready = true): self {
        $this->_groundUnits[$seat][] = [
            'cardID'      => $cardID,
            'ready'       => $ready,
            'damage'      => 0,
            'controller'  => $seat,
            'owner'       => $owner,
            'upgrades'    => [],
            'turnEffects' => '-',
        ];
        return $this;
    }

    // Space analogue of WithControlledGroundUnitForPlayer: a space unit in $seat's arena OWNED by $owner
    // (controlled by $seat) — the end state after a control-take (NGOR / Change of Heart).
    public function WithControlledSpaceUnitForPlayer(int $seat, string $cardID, int $owner): self {
        $this->_spaceUnits[$seat][] = [
            'cardID'      => $cardID,
            'ready'       => true,
            'damage'      => 0,
            'controller'  => $seat,
            'owner'       => $owner,
            'upgrades'    => [],
            'turnEffects' => '-',
        ];
        return $this;
    }

    public function WithSpaceUnitForPlayer(int $player, string $cardID, bool $ready = true, int $damage = 0, int $controller = 0, string $turnEffects = '-'): self {
        $this->_spaceUnits[$player][] = [
            'cardID'      => $cardID,
            'ready'       => $ready,
            'damage'      => $damage,
            'controller'  => $controller ?: $player,
            'upgrades'    => [],
            'turnEffects' => $turnEffects,
        ];
        return $this;
    }

    // ── Upgrades ──────────────────────────────────────────────────
    // Call AFTER the unit-adding method. unitIndex = 0-based index of the unit for that player.

    public function WithUpgradesOnGroundUnitForPlayer(int $player, int $unitIndex, array $upgrades): self {
        // Recorded by FINAL arena index (resolved against the deployed-leader splice at build time), so
        // index N targets whatever unit ends at ground index N — a bracketed unit OR the deployed leader.
        $this->_groundUpgradeRequests[$player][$unitIndex] =
            array_merge($this->_groundUpgradeRequests[$player][$unitIndex] ?? [], $upgrades);
        return $this;
    }

    // FORTIFY upgrade attached to a player's BASE. A base is a single host, so there is no index.
    public function WithUpgradeOnBaseForPlayer(int $player, string $cardID): self {
        $this->_baseUpgradeRequests[$player][] = $cardID;
        return $this;
    }

    public function WithUpgradesOnSpaceUnitForPlayer(int $player, int $unitIndex, array $upgrades): self {
        // ⚠ MERGE, not assign — matching the ground helper above. SchemaTestRunner applies arena
        // subcards in THREE separate passes (…ArenaUpgrade, then …ArenaPilot, then …ArenaCaptive), each
        // calling this method for the same unit. Under a plain assignment the later pass silently wiped
        // the earlier one, so a space unit given both upgrades and a pilot ended up holding ONLY the
        // pilot — no error, just a quietly smaller fixture, and ground behaved the OPPOSITE way because
        // it already merged. Found while seeding a space unit with 2 upgrades + a pilot leader: the
        // board showed 1 attached card instead of 3.
        $this->_spaceUnits[$player][$unitIndex]['upgrades'] =
            array_merge($this->_spaceUnits[$player][$unitIndex]['upgrades'] ?? [], $upgrades);
        return $this;
    }

    // ── Win condition ─────────────────────────────────────────────

    public function WithDefeatedPlayer(int $player): self {
        $this->_defeatedPlayers[] = $player;
        return $this;
    }

    // Grant a player control of their Force token (CR §37) — sets the SWU_HAS_FORCE flag at build.
    public function WithForceForPlayer(int $player): self {
        $this->_forcePlayers[] = $player;
        return $this;
    }

    // ── Static helper ─────────────────────────────────────────────

    public static function Upgrade(string $cardID, int $player, int $owner = 0): array {
        return [
            'CardID'      => $cardID,
            'Owner'       => $owner ?: $player,
            'Controller'  => $player,
            'TurnEffects' => [],
            'IsPilot'     => false,
        ];
    }

    // ── Build ─────────────────────────────────────────────────────

    public function Build(): self {
        // ⚠ Drop HMW_108's active-trait memo. It is a function STATIC, and the whole regression runs in
        // ONE php process — so without this the flag named by an earlier section would still read as
        // active in every later game. Production never needs it (a fresh request = a fresh process);
        // this is the harness paying for its own long-lived process, like simulateRequestBoundary's
        // transient-global reset list.
        if (function_exists('_SWUHmw108ActiveFlags')) _SWUHmw108ActiveFlags(true);
        $this->_applyToGlobals();
        return $this;
    }

    public function _applyToGlobals(): void {
        // HMW_011 Darth Sidious's "deployed this action" latch is REQUEST-scoped and cleared by SWUAfterAction.
        // A section that ends with a decision still pending never reaches that clear, so the latch leaked into
        // the NEXT section's game and an UNDEPLOYED Sidious reacted in 'deployed' mode (no exhaust) — found
        // 2026-09-14 by Front_AbilityDamage_OpenFireFourToAnEnemyUnit_Triggers, which failed only when run
        // after a deployed-Sidious section. Reset HERE, not in Build(): GameTestAdapter::loadState() — the
        // per-section entry point — calls this directly and never runs Build().
        unset($GLOBALS['gHmw011DeployedThisAction']);
        // HMW_108's active-trait memo (a function static) — the same per-section reset Build() does. Build() is
        // never called by the runner, so its copy of this line never ran per section.
        if (function_exists('_SWUHmw108ActiveFlags')) _SWUHmw108ActiveFlags(true);
        InitializeGamestate();

        // Turn context
        AddTurnPlayer($this->_activePlayer);
        AddFirstPlayer($this->_activePlayer);
        AddTurnNumber($this->_round);
        AddCurrentPhase($this->_phase);

        // Initiative counter — P{n}_CLAIMED or P{n}_UNCLAIMED
        $suffix = $this->_initiativeClaimed ? 'CLAIMED' : 'UNCLAIMED';
        AddInitiativeCounter("P{$this->_initiativePlayer}_{$suffix}");

        // Twin Suns seat state (defaults to the schema "12" when not set by the test).
        if ($this->_seatOrder !== null) SetSeatOrder($this->_seatOrder);
        if ($this->_liveSeats !== null) SetLiveSeats($this->_liveSeats);
        elseif ($this->_seatOrder !== null) SetLiveSeats($this->_seatOrder);

        // Bases. Seed the per-game use budget for repeatable base Actions (e.g. LOF_022) when the test
        // didn't set numUses explicitly, mirroring CreateGame so the harness and real game match.
        global $baseActionNumUses;
        if (!empty($this->_myBase)) {
            $b  = $this->_myBase;
            $nu = ($b['numUses'] === 0 && isset($baseActionNumUses[$b['cardID']]))
                ? intval($baseActionNumUses[$b['cardID']]) : $b['numUses'];
            AddBase(1, $b['cardID'], $b['damage'], $b['epicActionUsed'], $nu);
        }
        foreach ($this->_seatBases as $seat => $b) {   // Twin Suns seats 3/4
            $nu = ($b['numUses'] === 0 && isset($baseActionNumUses[$b['cardID']]))
                ? intval($baseActionNumUses[$b['cardID']]) : $b['numUses'];
            AddBase(intval($seat), $b['cardID'], $b['damage'], $b['epicActionUsed'], $nu);
        }
        if (!empty($this->_theirBase)) {
            $b  = $this->_theirBase;
            $nu = ($b['numUses'] === 0 && isset($baseActionNumUses[$b['cardID']]))
                ? intval($baseActionNumUses[$b['cardID']]) : $b['numUses'];
            AddBase(2, $b['cardID'], $b['damage'], $b['epicActionUsed'], $nu);
        }

        // Base-attached (Fortify) upgrades. The subcard shape MUST match what _SWUFinalizeUpgradeAttach
        // builds (CardDQHandlers.php) — a fixture that seeds a DIFFERENT shape than the engine produces
        // will happily contradict the engine it is testing (cf. the deployed-leader arena fixture).
        foreach ([1, 2, 3, 4] as $bp) {
            $reqs = $this->_baseUpgradeRequests[$bp] ?? [];
            if (empty($reqs)) continue;
            // GetBase() returns the base ZONE (an array) — the base itself is index 0, matching the
            // "myBase-0" mzID. It is NOT a bare object.
            $baseZone = &GetBase($bp);
            if (!isset($baseZone[0])) { unset($baseZone); continue; }
            $baseObj = $baseZone[0];
            if (!is_array($baseObj->Subcards)) $baseObj->Subcards = [];
            // Seeded as ASSOCIATIVE ARRAYS on purpose — that is what a real gamestate deserialize
            // produces (Base::__construct does json_decode(base64_decode($f), true)), and it is the
            // shape that hides bugs: reading $sub->CardID on it yields NULL, and (string)$sub emits an
            // "Array to string conversion" warning that corrupts the response stream. Engine code must
            // go through GetUpgradesOnUnit, which normalizes both shapes. The object shape is covered
            // by the tests that PLAY a Fortify upgrade (_SWUFinalizeUpgradeAttach builds objects).
            foreach ($reqs as $upCid) {
                $baseObj->Subcards[] = [
                    'CardID'      => $upCid,
                    'Owner'       => $bp,
                    'Controller'  => $bp,
                    'TurnEffects' => [],
                    'IsPilot'     => false,
                ];
            }
            unset($baseZone);
        }

        // Leaders — AddLeader signature: (player, CardID, EpicActionUsed, Ready, Deployed, ...)
        $leaderObjs = [1 => null, 2 => null];
        if (!empty($this->_myLeader)) {
            $l = $this->_myLeader;
            $leaderObjs[1] = AddLeader(1, $l['cardID'], $l['epicActionUsed'], $l['ready'], $l['deployed']);
        }
        if (!empty($this->_theirLeader)) {
            $l = $this->_theirLeader;
            $leaderObjs[2] = AddLeader(2, $l['cardID'], $l['epicActionUsed'], $l['ready'], $l['deployed']);
        }
        // Twin Suns second leaders (pushed after the first → live index 1). If deployed=true a real
        // ground-arena leader unit is spliced below and linked via DeployedUniqueID.
        $leaderObjs2 = [1 => null, 2 => null];
        if (!empty($this->_myLeader2)) {
            $l = $this->_myLeader2;
            $leaderObjs2[1] = AddLeader(1, $l['cardID'], $l['epicActionUsed'], $l['ready'], $l['deployed']);
        }
        if (!empty($this->_theirLeader2)) {
            $l = $this->_theirLeader2;
            $leaderObjs2[2] = AddLeader(2, $l['cardID'], $l['epicActionUsed'], $l['ready'], $l['deployed']);
        }
        // Twin Suns seats 3/4 leaders (undeployed; first → live index 0, optional second → index 1).
        foreach ($this->_seatLeaders as $seat => $ls) {
            if (!empty($ls['l1'])) { $l = $ls['l1']; AddLeader($seat, $l['cardID'], $l['epicActionUsed'], $l['ready'], $l['deployed']); }
            if (!empty($ls['l2'])) { $l = $ls['l2']; AddLeader($seat, $l['cardID'], $l['epicActionUsed'], $l['ready'], $l['deployed']); }
        }

        // Deployed-leader Pilot mode (CR Pilot): attach the leader as a Pilot upgrade onto the
        // player's first friendly arena unit (host Vehicle) BEFORE the arena loop materializes it,
        // so the host's Subcards carry the pilot and IsLeaderUnit() recognizes it. DeployedUniqueID
        // stays 0 (the leader is a Subcard, not a standalone arena unit). No host unit → no-op.
        foreach ([1 => $this->_myLeader, 2 => $this->_theirLeader] as $player => $leader) {
            if (($leader['deployMode'] ?? '') !== 'pilot') continue;
            $pilot = self::Upgrade($leader['cardID'], $player);
            $pilot['IsPilot'] = true;
            if (!empty($this->_groundUnits[$player])) {
                $this->_groundUnits[$player][0]['upgrades'][] = $pilot;
            } elseif (!empty($this->_spaceUnits[$player])) {
                $this->_spaceUnits[$player][0]['upgrades'][] = $pilot;
            }
        }

        // Resources — Status 1=ready, 0=exhausted
        foreach ($this->_resources as $r) {
            $status = $r['allReady'] ? 1 : 0;
            $owner  = $r['owner'] ?? '-'; // '-' → AddResources defaults Owner to the seating player
            for ($i = 0; $i < $r['count']; $i++) {
                AddResources($r['player'], $r['cardID'], $status, $owner);
            }
        }

        // Hand
        foreach ($this->_hand as $h) {
            AddHand($h['player'], $h['cardID']);
        }

        // Deck
        foreach ($this->_deck as $d) {
            AddDeck($d['player'], $d['cardID']);
        }

        // Discard (From='PLAY' — seeded as if defeated/resolved into the pile)
        foreach ($this->_discard as $d) {
            AddDiscard($d['player'], $d['cardID'], 'PLAY');
        }
        foreach ($this->_purged as $d) {
            AddPurged($d['player'], $d['cardID'], 0);
        }

        // Resolve WithP{n}GroundArenaUpgrade requests against the FINAL ground layout (after a deployed-unit
        // leader is spliced in). A request for index N targets whatever unit ends at ground index N: a
        // bracketed WithP{n}GroundArena unit OR the deployed leader itself. Split each into the bracketed
        // unit's upgrades (baked below) or the leader's upgrades (attached at the splice). Space arenas have
        // no leader, so WithUpgradesOnSpaceUnitForPlayer already bakes by final index — left untouched.
        // ⚠ Seats 3/4 included since 2026-08-24. The RUNNER already accepted WithP3/P4GroundArenaUpgrade
        // and filed the requests into $_groundUpgradeRequests[3]/[4], but this resolve loop ran over
        // [1, 2] only — so a far-seat upgrade request was collected and then silently dropped, leaving
        // the unit with empty Subcards and no error. Any four-seat assertion about an upgraded far-seat
        // unit was therefore green for the wrong reason (found via HMW_222 Sandcrawler Sales Team).
        // Seats 3/4 have no deployed-leader splice, so $hasLead is false for them and each request
        // resolves straight onto its bracketed unit.
        $leaderGroundUpgrades = [1 => [], 2 => [], 3 => [], 4 => []];
        foreach ([1, 2, 3, 4] as $player) {
            $leader   = $player === 1 ? $this->_myLeader : ($player === 2 ? $this->_theirLeader : null);
            $hasLead  = ($leader !== null && ($leader['deployMode'] ?? '') === 'unit');
            $K        = count($this->_groundUnits[$player]);
            $P        = -1; // leader's final ground index: indexOverride if valid, else appended last (K)
            if ($hasLead) { $ov = intval($leader['indexOverride'] ?? -1); $P = ($ov >= 0) ? max(0, min($ov, $K)) : $K; }
            foreach (($this->_groundUpgradeRequests[$player] ?? []) as $finalIdx => $ups) {
                if ($hasLead && $finalIdx === $P) {
                    $leaderGroundUpgrades[$player] = array_merge($leaderGroundUpgrades[$player], $ups);
                    continue;
                }
                $bracketIdx = ($hasLead && $finalIdx > $P) ? $finalIdx - 1 : $finalIdx; // shift past the spliced leader
                if ($bracketIdx >= 0 && $bracketIdx < $K) {
                    $this->_groundUnits[$player][$bracketIdx]['upgrades'] =
                        array_merge($this->_groundUnits[$player][$bracketIdx]['upgrades'] ?? [], $ups);
                }
            }
        }

        // Arena units — Status 1=ready, 0=exhausted; units placed by builder start in correct state.
        // Seats 3/4 (Twin Suns) carry only plain units in Phase 1 (no deployed-leader splice).
        foreach ([1, 2, 3, 4] as $player) {
            foreach ($this->_groundUnits[$player] as $unit) {
                $uid      = $this->_nextUID++;
                $status   = $unit['ready'] ? 1 : 0;
                $subcards = empty($unit['upgrades']) ? '-' : $unit['upgrades'];
                AddGroundArena($player, $unit['cardID'], $status, $unit['owner'] ?? $player, $unit['damage'],
                               $unit['controller'], $unit['turnEffects'] ?? '-', $subcards, $uid);
            }
            foreach ($this->_spaceUnits[$player] as $unit) {
                $uid      = $this->_nextUID++;
                $status   = $unit['ready'] ? 1 : 0;
                $subcards = empty($unit['upgrades']) ? '-' : $unit['upgrades'];
                AddSpaceArena($player, $unit['cardID'], $status, $unit['owner'] ?? $player, $unit['damage'],
                              $unit['controller'], $unit['turnEffects'] ?? '-', $subcards, $uid);
            }
        }

        // Deployed-leader Unit mode: place the leader as a real ground-arena unit (after any
        // GIVEN-declared units, so they keep their indices) and link it via DeployedUniqueID —
        // matching SWUDeployLeader's Unit branch. The arena unit's ready state follows the leader
        // spec's `ready`; a Leader CardID in an arena is auto-recognized by IsLeaderUnit().
        foreach ([1, 2] as $player) {
            $leader = $player === 1 ? $this->_myLeader : $this->_theirLeader;
            if (($leader['deployMode'] ?? '') !== 'unit' || $leaderObjs[$player] === null) continue;
            $uid    = $this->_nextUID++;
            $status = $leader['ready'] ? 1 : 0;
            $leaderUps = $leaderGroundUpgrades[$player] ?? [];   // WithP{n}GroundArenaUpgrade aimed at the leader's index
            // A leader whose deployed side prints a different arena (HMW_004 → The Death Star, a
            // Space unit) must be seeded there, matching SWUDeployLeader's LeaderDeployArena
            // branch — otherwise the fixture contradicts a real deploy. Leader-aimed upgrades are
            // a ground-only fixture (WithP{n}GroundArenaUpgrade), so space leaders seed bare.
            if (LeaderDeployArena($leader['cardID']) === 'SpaceArena') {
                AddSpaceArena($player, $leader['cardID'], $status, $player, $leader['damage'] ?? 0, $player, '-',
                              '-', $uid);
            } else {
                AddGroundArena($player, $leader['cardID'], $status, $player, $leader['damage'] ?? 0, $player, '-',
                               empty($leaderUps) ? '-' : $leaderUps, $uid);
            }
            $leaderObjs[$player]->DeployedUniqueID = $uid;

            // indexOverride: scoot the just-appended leader unit to a specific ground-arena index,
            // shifting the GIVEN-declared units up. Reindex mzIndex so it matches array position.
            $override = intval($leader['indexOverride'] ?? -1);
            if ($override >= 0) {
                $zone = &GetGroundArena($player);
                $leaderUnit = array_pop($zone);                    // remove from the end
                $pos = max(0, min($override, count($zone)));       // clamp into range
                array_splice($zone, $pos, 0, [$leaderUnit]);
                for ($i = 0; $i < count($zone); $i++) $zone[$i]->mzIndex = $i;
                unset($zone);
            }
        }

        // Twin Suns seats 3/4: DEPLOYED leaders get a real arena unit too (added 2026-08-24).
        // ⚠ Before this, WithP{3,4}Leader: CARD:1:1 set the leader's Deployed FLAG and spliced NOTHING —
        // a HALF-MATERIALISED state that is worse than unsupported: the leader reads as deployed while no
        // unit exists in any arena, so DeployedUniqueID is 0, IsLeaderUnit() finds nothing, and any
        // assertion about a far-seat deployed leader was quietly meaningless. Seats 1/2 got the splice
        // above; 3/4 were simply never wired.
        // Mirrors SWUDeployLeader's LeaderDeployArena branch, same as the seats-1/2 block.
        foreach ($this->_seatLeaders as $sSeat => $sLs) {
            foreach (['l1', 'l2'] as $slot) {
                $sl = $sLs[$slot] ?? null;
                if (empty($sl) || empty($sl['deployed'])) continue;
                $sUid    = $this->_nextUID++;
                $sStatus = !empty($sl['ready']) ? 1 : 0;
                if (LeaderDeployArena($sl['cardID']) === 'SpaceArena') {
                    AddSpaceArena($sSeat, $sl['cardID'], $sStatus, $sSeat, 0, $sSeat, '-', '-', $sUid);
                } else {
                    AddGroundArena($sSeat, $sl['cardID'], $sStatus, $sSeat, 0, $sSeat, '-', '-', $sUid);
                }
                // Link the leader CARD to its arena unit. Match on CardID within that seat's leader zone
                // (a seat may hold two leaders in Twin Suns) and only bind one that is still unlinked.
                $sLead = &GetLeader($sSeat);
                for ($i = 0; $i < count($sLead); $i++) {
                    if (($sLead[$i]->CardID ?? '') === $sl['cardID'] && intval($sLead[$i]->DeployedUniqueID ?? 0) === 0) {
                        $sLead[$i]->DeployedUniqueID = $sUid;
                        break;
                    }
                }
                unset($sLead);
            }
        }

        // Twin Suns second-leader deployed-unit: a real ground-arena unit for a deployed second leader,
        // appended after the first leader's unit (→ higher ground index) and linked via DeployedUniqueID.
        foreach ([1, 2] as $player) {
            $l2 = $player === 1 ? $this->_myLeader2 : $this->_theirLeader2;
            if (empty($l2) || empty($l2['deployed']) || $leaderObjs2[$player] === null) continue;
            $uid    = $this->_nextUID++;
            $status = $l2['ready'] ? 1 : 0;
            AddGroundArena($player, $l2['cardID'], $status, $player, 0, $player, '-', '-', $uid);
            $leaderObjs2[$player]->DeployedUniqueID = $uid;
        }

        // Defeated players — set base damage = base HP
        foreach ($this->_defeatedPlayers as $dp) {
            $base = &GetBase($dp);
            for ($i = 0; $i < count($base); $i++) {
                if (isset($base[$i]->removed) && $base[$i]->removed) continue;
                $base[$i]->Damage = intval(CardHp($base[$i]->CardID));
                // ⚠ A full base declares a WINNER only at TWO seats. This read `$dp === 1 ? 2 : 1`,
                // so a defeated seat 3 or 4 crowned seat 1 out of nowhere and any winner assertion in
                // such a fixture was meaningless. Above two seats a defeated base means that seat is
                // ELIMINATED, not that anyone has won — use WithEliminatedSeats for that.
                if (SeatCountForGame() <= 2) {
                    global $gWinner;
                    $gWinner = OtherPlayer($dp);
                }
                break;
            }
        }

        // The Force token (CR §37) — player state via the SWU_HAS_FORCE GlobalEffects flag.
        foreach ($this->_forcePlayers as $fp) {
            TheForceIsWithYou(intval($fp));
        }

        // Twin Suns Phase 5: seeded GlobalEffects flags (e.g. SWU_SHD208_LOSE).
        foreach ($this->_seatGlobalEffects as $seat => $cards) {
            foreach ($cards as $cid) AddGlobalEffects(intval($seat), $cid);
        }

        // Sync unique ID counter so NextUniqueID() doesn't collide
        global $gUniqueIDCounter;
        $gUniqueIDCounter = $this->_nextUID;

        // ── Already-eliminated seats ──────────────────────────────────────────────────────────────
        // LAST, and through the ENGINE's own SWUEliminateSeat() — the cleanup can only remove what has
        // already been placed, and routing through production means a fixture can never drift from what
        // an elimination really does. A hand-rolled "mark it dead" here is precisely the fake whose
        // shape becomes part of the contract.
        if (!empty($this->_eliminatedSeats)) {
            if (SeatCountForGame() <= 2) {
                throw new RuntimeException(
                    "WithEliminatedSeats needs a Twin Suns board: SWUEliminateSeat() is a no-op at two "
                    . "seats, so the directive would be SILENTLY IGNORED. Use CommonSetup3P/4P.");
            }
            foreach ($this->_eliminatedSeats as $seat) {
                if (!in_array($seat, GetLiveSeatsArray(), true)) {
                    throw new RuntimeException("WithEliminatedSeats: seat {$seat} is not a live seat to begin with.");
                }
                SWUEliminateSeat($seat, null);   // null killer = no 5-heal; nobody "did" this kill
            }
            if (count(GetLiveSeatsArray()) < 2) {
                throw new RuntimeException(
                    "WithEliminatedSeats left fewer than 2 live seats — the game ends before the WHEN "
                    . "steps run. Eliminate fewer seats, or add more with CommonSetup4P.");
            }
        }
    }
}
