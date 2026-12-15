# SeatMatrix_Seat1_TokenOnSeat1
#// JTL_242 Shuttle ST-149 in a 4-seat TEAM game, EVERY acting seat x EVERY seat holding the token (16 sections).
#// Petranaki P-55 / P-56 (game 13209): "not allowing player to take control of token upgrade". The engine half is
#// clean at every pair — the offer addresses a far seat's token as `p{n}GroundArena-0.u0` (own seat: `my…`), and the
#// pick + attach lands. A token on the FAR seat is not special server-side; the client half is covered by
#// DevTools/ui-harness/swusim-st149-farseat-xbrowser.mjs (Visual/TwinSuns_HomeView_ShuttleST149_FarSeatToken.md).
#// COVERAGE: offer=Seat*_TokenOnSeat* pick · decline=N/A (see jtl/ShuttleST149_UnderKrennicsAuthority.md) ·
#//           boundary=N/A · control=every seat pair is its own control

## GIVEN
CommonSetup: ggw/bbw/{}
SkipPreGame: true
WithSeatOrder: 1234
WithLiveSeats: 1234
WithActivePlayer: 1
WithGamePhase: ActionPhase
WithP1GlobalEffect: SWU_MODE_TEAMS
WithP1Base: SOR_019:0
WithP2Base: SOR_019:0
WithP3Base: SOR_019:0
WithP4Base: SOR_019:0
WithP1Hand: JTL_242
WithP1Resources: 8
WithP1GroundArena: [SOR_095:1:0]
WithP1GroundArenaUpgrade: 0:SOR_T01

## WHEN
- P1>PlayHand:0
- P1>AnswerDecision:EffectStack-0

- P1>AnswerDecision:myGroundArena-0.u0

## EXPECT
P1GROUNDARENAUNIT:0:UPGRADECOUNT:0
P1SPACEARENAUNIT:0:CARDID:JTL_242

---

# SeatMatrix_Seat1_TokenOnSeat2

## GIVEN
CommonSetup: ggw/bbw/{}
SkipPreGame: true
WithSeatOrder: 1234
WithLiveSeats: 1234
WithActivePlayer: 1
WithGamePhase: ActionPhase
WithP1GlobalEffect: SWU_MODE_TEAMS
WithP1Base: SOR_019:0
WithP2Base: SOR_019:0
WithP3Base: SOR_019:0
WithP4Base: SOR_019:0
WithP1Hand: JTL_242
WithP1Resources: 8
WithP2GroundArena: [SOR_095:1:0]
WithP2GroundArenaUpgrade: 0:SOR_T01

## WHEN
- P1>PlayHand:0
- P1>AnswerDecision:EffectStack-0

- P1>AnswerDecision:p2GroundArena-0.u0

## EXPECT
P2GROUNDARENAUNIT:0:UPGRADECOUNT:0
P1SPACEARENAUNIT:0:CARDID:JTL_242

---

# SeatMatrix_Seat1_TokenOnSeat3

## GIVEN
CommonSetup: ggw/bbw/{}
SkipPreGame: true
WithSeatOrder: 1234
WithLiveSeats: 1234
WithActivePlayer: 1
WithGamePhase: ActionPhase
WithP1GlobalEffect: SWU_MODE_TEAMS
WithP1Base: SOR_019:0
WithP2Base: SOR_019:0
WithP3Base: SOR_019:0
WithP4Base: SOR_019:0
WithP1Hand: JTL_242
WithP1Resources: 8
WithP3GroundArena: [SOR_095:1:0]
WithP3GroundArenaUpgrade: 0:SOR_T01

## WHEN
- P1>PlayHand:0
- P1>AnswerDecision:EffectStack-0

- P1>AnswerDecision:p3GroundArena-0.u0

## EXPECT
P3GROUNDARENAUNIT:0:UPGRADECOUNT:0
P1SPACEARENAUNIT:0:CARDID:JTL_242

---

# SeatMatrix_Seat1_TokenOnSeat4

## GIVEN
CommonSetup: ggw/bbw/{}
SkipPreGame: true
WithSeatOrder: 1234
WithLiveSeats: 1234
WithActivePlayer: 1
WithGamePhase: ActionPhase
WithP1GlobalEffect: SWU_MODE_TEAMS
WithP1Base: SOR_019:0
WithP2Base: SOR_019:0
WithP3Base: SOR_019:0
WithP4Base: SOR_019:0
WithP1Hand: JTL_242
WithP1Resources: 8
WithP4GroundArena: [SOR_095:1:0]
WithP4GroundArenaUpgrade: 0:SOR_T01

## WHEN
- P1>PlayHand:0
- P1>AnswerDecision:EffectStack-0

- P1>AnswerDecision:p4GroundArena-0.u0

## EXPECT
P4GROUNDARENAUNIT:0:UPGRADECOUNT:0
P1SPACEARENAUNIT:0:CARDID:JTL_242

---

# SeatMatrix_Seat2_TokenOnSeat1

## GIVEN
CommonSetup: ggw/bbw/{}
SkipPreGame: true
WithSeatOrder: 1234
WithLiveSeats: 1234
WithActivePlayer: 2
WithGamePhase: ActionPhase
WithP1GlobalEffect: SWU_MODE_TEAMS
WithP1Base: SOR_019:0
WithP2Base: SOR_019:0
WithP3Base: SOR_019:0
WithP4Base: SOR_019:0
WithP2Hand: JTL_242
WithP2Resources: 8
WithP1GroundArena: [SOR_095:1:0]
WithP1GroundArenaUpgrade: 0:SOR_T01

## WHEN
- P2>PlayHand:0
- P2>AnswerDecision:EffectStack-0

- P2>AnswerDecision:p1GroundArena-0.u0

## EXPECT
P1GROUNDARENAUNIT:0:UPGRADECOUNT:0
P2SPACEARENAUNIT:0:CARDID:JTL_242

---

# SeatMatrix_Seat2_TokenOnSeat2

## GIVEN
CommonSetup: ggw/bbw/{}
SkipPreGame: true
WithSeatOrder: 1234
WithLiveSeats: 1234
WithActivePlayer: 2
WithGamePhase: ActionPhase
WithP1GlobalEffect: SWU_MODE_TEAMS
WithP1Base: SOR_019:0
WithP2Base: SOR_019:0
WithP3Base: SOR_019:0
WithP4Base: SOR_019:0
WithP2Hand: JTL_242
WithP2Resources: 8
WithP2GroundArena: [SOR_095:1:0]
WithP2GroundArenaUpgrade: 0:SOR_T01

## WHEN
- P2>PlayHand:0
- P2>AnswerDecision:EffectStack-0

- P2>AnswerDecision:myGroundArena-0.u0

## EXPECT
P2GROUNDARENAUNIT:0:UPGRADECOUNT:0
P2SPACEARENAUNIT:0:CARDID:JTL_242

---

# SeatMatrix_Seat2_TokenOnSeat3

## GIVEN
CommonSetup: ggw/bbw/{}
SkipPreGame: true
WithSeatOrder: 1234
WithLiveSeats: 1234
WithActivePlayer: 2
WithGamePhase: ActionPhase
WithP1GlobalEffect: SWU_MODE_TEAMS
WithP1Base: SOR_019:0
WithP2Base: SOR_019:0
WithP3Base: SOR_019:0
WithP4Base: SOR_019:0
WithP2Hand: JTL_242
WithP2Resources: 8
WithP3GroundArena: [SOR_095:1:0]
WithP3GroundArenaUpgrade: 0:SOR_T01

## WHEN
- P2>PlayHand:0
- P2>AnswerDecision:EffectStack-0

- P2>AnswerDecision:p3GroundArena-0.u0

## EXPECT
P3GROUNDARENAUNIT:0:UPGRADECOUNT:0
P2SPACEARENAUNIT:0:CARDID:JTL_242

---

# SeatMatrix_Seat2_TokenOnSeat4

## GIVEN
CommonSetup: ggw/bbw/{}
SkipPreGame: true
WithSeatOrder: 1234
WithLiveSeats: 1234
WithActivePlayer: 2
WithGamePhase: ActionPhase
WithP1GlobalEffect: SWU_MODE_TEAMS
WithP1Base: SOR_019:0
WithP2Base: SOR_019:0
WithP3Base: SOR_019:0
WithP4Base: SOR_019:0
WithP2Hand: JTL_242
WithP2Resources: 8
WithP4GroundArena: [SOR_095:1:0]
WithP4GroundArenaUpgrade: 0:SOR_T01

## WHEN
- P2>PlayHand:0
- P2>AnswerDecision:EffectStack-0

- P2>AnswerDecision:p4GroundArena-0.u0

## EXPECT
P4GROUNDARENAUNIT:0:UPGRADECOUNT:0
P2SPACEARENAUNIT:0:CARDID:JTL_242

---

# SeatMatrix_Seat3_TokenOnSeat1

## GIVEN
CommonSetup: ggw/bbw/{}
SkipPreGame: true
WithSeatOrder: 1234
WithLiveSeats: 1234
WithActivePlayer: 3
WithGamePhase: ActionPhase
WithP1GlobalEffect: SWU_MODE_TEAMS
WithP1Base: SOR_019:0
WithP2Base: SOR_019:0
WithP3Base: SOR_019:0
WithP4Base: SOR_019:0
WithP3Hand: JTL_242
WithP3Resources: 8
WithP1GroundArena: [SOR_095:1:0]
WithP1GroundArenaUpgrade: 0:SOR_T01

## WHEN
- P3>PlayHand:0
- P3>AnswerDecision:EffectStack-0

- P3>AnswerDecision:p1GroundArena-0.u0

## EXPECT
P1GROUNDARENAUNIT:0:UPGRADECOUNT:0
P3SPACEARENAUNIT:0:CARDID:JTL_242

---

# SeatMatrix_Seat3_TokenOnSeat2

## GIVEN
CommonSetup: ggw/bbw/{}
SkipPreGame: true
WithSeatOrder: 1234
WithLiveSeats: 1234
WithActivePlayer: 3
WithGamePhase: ActionPhase
WithP1GlobalEffect: SWU_MODE_TEAMS
WithP1Base: SOR_019:0
WithP2Base: SOR_019:0
WithP3Base: SOR_019:0
WithP4Base: SOR_019:0
WithP3Hand: JTL_242
WithP3Resources: 8
WithP2GroundArena: [SOR_095:1:0]
WithP2GroundArenaUpgrade: 0:SOR_T01

## WHEN
- P3>PlayHand:0
- P3>AnswerDecision:EffectStack-0

- P3>AnswerDecision:p2GroundArena-0.u0

## EXPECT
P2GROUNDARENAUNIT:0:UPGRADECOUNT:0
P3SPACEARENAUNIT:0:CARDID:JTL_242

---

# SeatMatrix_Seat3_TokenOnSeat3

## GIVEN
CommonSetup: ggw/bbw/{}
SkipPreGame: true
WithSeatOrder: 1234
WithLiveSeats: 1234
WithActivePlayer: 3
WithGamePhase: ActionPhase
WithP1GlobalEffect: SWU_MODE_TEAMS
WithP1Base: SOR_019:0
WithP2Base: SOR_019:0
WithP3Base: SOR_019:0
WithP4Base: SOR_019:0
WithP3Hand: JTL_242
WithP3Resources: 8
WithP3GroundArena: [SOR_095:1:0]
WithP3GroundArenaUpgrade: 0:SOR_T01

## WHEN
- P3>PlayHand:0
- P3>AnswerDecision:EffectStack-0

- P3>AnswerDecision:myGroundArena-0.u0

## EXPECT
P3GROUNDARENAUNIT:0:UPGRADECOUNT:0
P3SPACEARENAUNIT:0:CARDID:JTL_242

---

# SeatMatrix_Seat3_TokenOnSeat4

## GIVEN
CommonSetup: ggw/bbw/{}
SkipPreGame: true
WithSeatOrder: 1234
WithLiveSeats: 1234
WithActivePlayer: 3
WithGamePhase: ActionPhase
WithP1GlobalEffect: SWU_MODE_TEAMS
WithP1Base: SOR_019:0
WithP2Base: SOR_019:0
WithP3Base: SOR_019:0
WithP4Base: SOR_019:0
WithP3Hand: JTL_242
WithP3Resources: 8
WithP4GroundArena: [SOR_095:1:0]
WithP4GroundArenaUpgrade: 0:SOR_T01

## WHEN
- P3>PlayHand:0
- P3>AnswerDecision:EffectStack-0

- P3>AnswerDecision:p4GroundArena-0.u0

## EXPECT
P4GROUNDARENAUNIT:0:UPGRADECOUNT:0
P3SPACEARENAUNIT:0:CARDID:JTL_242

---

# SeatMatrix_Seat4_TokenOnSeat1

## GIVEN
CommonSetup: ggw/bbw/{}
SkipPreGame: true
WithSeatOrder: 1234
WithLiveSeats: 1234
WithActivePlayer: 4
WithGamePhase: ActionPhase
WithP1GlobalEffect: SWU_MODE_TEAMS
WithP1Base: SOR_019:0
WithP2Base: SOR_019:0
WithP3Base: SOR_019:0
WithP4Base: SOR_019:0
WithP4Hand: JTL_242
WithP4Resources: 8
WithP1GroundArena: [SOR_095:1:0]
WithP1GroundArenaUpgrade: 0:SOR_T01

## WHEN
- P4>PlayHand:0
- P4>AnswerDecision:EffectStack-0

- P4>AnswerDecision:p1GroundArena-0.u0

## EXPECT
P1GROUNDARENAUNIT:0:UPGRADECOUNT:0
P4SPACEARENAUNIT:0:CARDID:JTL_242

---

# SeatMatrix_Seat4_TokenOnSeat2

## GIVEN
CommonSetup: ggw/bbw/{}
SkipPreGame: true
WithSeatOrder: 1234
WithLiveSeats: 1234
WithActivePlayer: 4
WithGamePhase: ActionPhase
WithP1GlobalEffect: SWU_MODE_TEAMS
WithP1Base: SOR_019:0
WithP2Base: SOR_019:0
WithP3Base: SOR_019:0
WithP4Base: SOR_019:0
WithP4Hand: JTL_242
WithP4Resources: 8
WithP2GroundArena: [SOR_095:1:0]
WithP2GroundArenaUpgrade: 0:SOR_T01

## WHEN
- P4>PlayHand:0
- P4>AnswerDecision:EffectStack-0

- P4>AnswerDecision:p2GroundArena-0.u0

## EXPECT
P2GROUNDARENAUNIT:0:UPGRADECOUNT:0
P4SPACEARENAUNIT:0:CARDID:JTL_242

---

# SeatMatrix_Seat4_TokenOnSeat3

## GIVEN
CommonSetup: ggw/bbw/{}
SkipPreGame: true
WithSeatOrder: 1234
WithLiveSeats: 1234
WithActivePlayer: 4
WithGamePhase: ActionPhase
WithP1GlobalEffect: SWU_MODE_TEAMS
WithP1Base: SOR_019:0
WithP2Base: SOR_019:0
WithP3Base: SOR_019:0
WithP4Base: SOR_019:0
WithP4Hand: JTL_242
WithP4Resources: 8
WithP3GroundArena: [SOR_095:1:0]
WithP3GroundArenaUpgrade: 0:SOR_T01

## WHEN
- P4>PlayHand:0
- P4>AnswerDecision:EffectStack-0

- P4>AnswerDecision:p3GroundArena-0.u0

## EXPECT
P3GROUNDARENAUNIT:0:UPGRADECOUNT:0
P4SPACEARENAUNIT:0:CARDID:JTL_242

---

# SeatMatrix_Seat4_TokenOnSeat4

## GIVEN
CommonSetup: ggw/bbw/{}
SkipPreGame: true
WithSeatOrder: 1234
WithLiveSeats: 1234
WithActivePlayer: 4
WithGamePhase: ActionPhase
WithP1GlobalEffect: SWU_MODE_TEAMS
WithP1Base: SOR_019:0
WithP2Base: SOR_019:0
WithP3Base: SOR_019:0
WithP4Base: SOR_019:0
WithP4Hand: JTL_242
WithP4Resources: 8
WithP4GroundArena: [SOR_095:1:0]
WithP4GroundArenaUpgrade: 0:SOR_T01

## WHEN
- P4>PlayHand:0
- P4>AnswerDecision:EffectStack-0

- P4>AnswerDecision:myGroundArena-0.u0

## EXPECT
P4GROUNDARENAUNIT:0:UPGRADECOUNT:0
P4SPACEARENAUNIT:0:CARDID:JTL_242
