# Printed_Raid3_AttackingBaseDealsSix
#// COVERAGE: printed=Printed_Raid3 (here) + Printed_Overwhelm_SpillsExcess (+ control: Control_StolenAdi_KeepsHerPrintedKeywords)
#//           offer=WhenPlayed_PoolIsFriendlyUnits_BothArenas (N+1, includes Adi herself, never the enemy) + the keyword menu is asserted by answering BOTH options (GiveRaid3_ToAnotherUnit / GiveOverwhelm_ToAnotherUnit)
#//           decline=N/A (structural: "Give a friendly unit …" is mandatory — no "may"; the menu is a MANDATORY choose-one, never a YESNO)
#//           quantity=GiveRaid3_ToHerself_StacksOntoPrintedRaid (printed 3 + granted 3 = 6, not max) · duration=Grant_ExpiresWhenTheActionPhaseEnds (control: the grant is live at KEYWORDVALUE:3 right after)
#//           reqboundary=Boundary_UnitPickAndKeywordPickSurviveBoundaries (the unit rides a UniqueID) · modes=2P + TeamSuns_FriendlyPoolIncludesTeammate (+ the grant lands on seat 3) + FFA_PoolIsOwnUnitsOnly
#//           dispatch=one When Played path for every route into play (hand play here) — a unit already in play (stolen) never re-fires it (Control section)
#// SKY_162 Adi Gallia (Ground 3/6, cost 5, Aggression+Heroism, Force/Jedi/Republic) — "Raid 3 / Overwhelm / When Played: Give a friendly unit Raid 3 or Overwhelm for this phase."
#// Printed Raid 3: a ready Adi (no hand play) attacks P2's empty-board base for 3 + 3 = 6.

## GIVEN
CommonSetup: rrw/bbk
P1OnlyActions: true
WithP1GroundArena: SKY_162:1:0

## WHEN
- P1>AttackGroundArena:0:BASE

## EXPECT
P2BASEDMG:6
P1GROUNDARENAUNIT:0:KEYWORDVALUE:Raid:3

---

# Printed_Overwhelm_SpillsExcess
#// Overwhelm: Adi (6 power while attacking, Raid 3) kills P2's 3/1 and the 5 excess damage hits P2's base.

## GIVEN
CommonSetup: rrw/bbk
P1OnlyActions: true
WithP1GroundArena: SKY_162:1:0
WithP2GroundArena: SOR_128:1:0

## WHEN
- P1>AttackGroundArena:0:0

## EXPECT
P2GROUNDARENACOUNT:0
P2BASEDMG:5

---

# WhenPlayed_PoolIsFriendlyUnits_BothArenas
#// OFFER cell (N+1): P1 plays Adi next to a ground SOR_095 and a SPACE-arena SOR_178 — the pick is every friendly unit in both arenas, INCLUDING Adi herself, and never P2's SOR_046. Left pending.

## GIVEN
CommonSetup: rrw/bbk/{myResources:10;handCardIds:SKY_162}
P1OnlyActions: true
WithP1GroundArena: SOR_095:1:0
WithP1SpaceArena: SOR_178:1:0
WithP2GroundArena: SOR_046:1:0

## WHEN
- P1>PlayHand:0

## EXPECT
P1HASDECISION
P1SELECTABLEEXACT:myGroundArena-0&myGroundArena-1&mySpaceArena-0

---

# GiveRaid3_ToAnotherUnit
#// Answer the unit (SOR_095), then "Raid3": SOR_095 now has Raid 3 and attacks P2's empty base for 3 + 3 = 6 (Adi is exhausted from being played, and is untouched).

## GIVEN
CommonSetup: rrw/bbk/{myResources:10;handCardIds:SKY_162}
P1OnlyActions: true
WithP1GroundArena: SOR_095:1:0

## WHEN
- P1>PlayHand:0
- P1>AnswerDecision:myGroundArena-0
- P1>AnswerDecision:Raid3
- P1>AttackGroundArena:0:BASE

## EXPECT
P2BASEDMG:6
P1GROUNDARENAUNIT:0:KEYWORDVALUE:Raid:3
P1GROUNDARENAUNIT:1:KEYWORDVALUE:Raid:3
P1NODECISION

---

# GiveOverwhelm_ToAnotherUnit
#// The other menu option: SOR_095 gets Overwhelm and kills P2's 3/1 — 3 power vs 1 HP spills 2 to the base (without Overwhelm the base takes 0). It did NOT get Raid (6 power would spill 5, not 2); SOR_095 trades with the 3/1 and dies, leaving Adi.

## GIVEN
CommonSetup: rrw/bbk/{myResources:10;handCardIds:SKY_162}
P1OnlyActions: true
WithP1GroundArena: SOR_095:1:0
WithP2GroundArena: SOR_128:1:0

## WHEN
- P1>PlayHand:0
- P1>AnswerDecision:myGroundArena-0
- P1>AnswerDecision:Overwhelm
- P1>AttackGroundArena:0:0

## EXPECT
P2GROUNDARENACOUNT:0
P2BASEDMG:2
P1GROUNDARENACOUNT:1
P1GROUNDARENAUNIT:0:CARDID:SKY_162

---

# GiveRaid3_ToHerself_StacksOntoPrintedRaid
#// Quantity: Adi may pick herself ("a friendly unit"); Raid is additive, so printed 3 + granted 3 = 6 (not the max, 3). No attack is needed — the stacked total is read directly.

## GIVEN
CommonSetup: rrw/bbk/{myResources:10;handCardIds:SKY_162}
P1OnlyActions: true
WithP1GroundArena: SOR_095:1:0

## WHEN
- P1>PlayHand:0
- P1>AnswerDecision:myGroundArena-1
- P1>AnswerDecision:Raid3

## EXPECT
P1GROUNDARENAUNIT:1:KEYWORDVALUE:Raid:6
P1GROUNDARENAUNIT:0:KEYWORDVALUE:Raid:0

---

# GiveOverwhelm_ToHerself_IsHarmless
#// She already has printed Overwhelm: granting it again is legal and changes nothing observable — no stray prompt, no Raid appears.

## GIVEN
CommonSetup: rrw/bbk/{myResources:10;handCardIds:SKY_162}
P1OnlyActions: true
WithP1GroundArena: SOR_095:1:0

## WHEN
- P1>PlayHand:0
- P1>AnswerDecision:myGroundArena-1
- P1>AnswerDecision:Overwhelm

## EXPECT
P1GROUNDARENAUNIT:1:KEYWORDVALUE:Raid:3
P1NODECISION

---

# Grant_ExpiresWhenTheActionPhaseEnds
#// Duration edge: "for this phase". SOR_095 is given Raid 3 (live — see GiveRaid3_ToAnotherUnit), then both players pass out of the action phase; at the next phase it is a bare 3/3 again.

## GIVEN
CommonSetup: rrw/bbk/{myResources:10;handCardIds:SKY_162}
P1OnlyActions: true
WithP1GroundArena: SOR_095:1:0

## WHEN
- P1>PlayHand:0
- P1>AnswerDecision:myGroundArena-0
- P1>AnswerDecision:Raid3
- P1>Pass

## EXPECT
P1GROUNDARENAUNIT:0:KEYWORDVALUE:Raid:0

---

# Boundary_UnitPickAndKeywordPickSurviveBoundaries
#// A fresh process after the unit pick AND another after the keyword menu opens: the grant still lands on exactly the picked unit (SOR_046, carried by its UniqueID), not Adi or SOR_095.

## GIVEN
CommonSetup: rrw/bbk/{myResources:10;handCardIds:SKY_162}
P1OnlyActions: true
WithP1GroundArena: SOR_095:1:0
WithP1GroundArena: SOR_046:1:0

## WHEN
- P1>PlayHand:0
- P1>AnswerDecision:myGroundArena-1
- P1>SimulateRequestBoundary
- P1>AnswerDecision:Raid3
- P1>SimulateRequestBoundary

## EXPECT
P1GROUNDARENAUNIT:1:KEYWORDVALUE:Raid:3
P1GROUNDARENAUNIT:0:KEYWORDVALUE:Raid:0
P1GROUNDARENAUNIT:2:KEYWORDVALUE:Raid:3

---

# Control_StolenAdi_KeepsHerPrintedKeywords
#// Control change: P2 owns this Adi, P1 controls her. Her printed Raid 3 works for her CONTROLLER (6 to P2's base) — and a unit already in play never re-fires a When Played, so no prompt appears.

## GIVEN
CommonSetup: rrw/bbk
P1OnlyActions: true
WithP1GroundArenaControlled: SKY_162:2

## WHEN
- P1>AttackGroundArena:0:BASE

## EXPECT
P2BASEDMG:6
P1NODECISION

---

# TeamSuns_FriendlyPoolIncludesTeammate
#// "Friendly" is team-wide: Adi's pool is P1's units AND seat 3's teammate unit, never the opposing seats' (2 and 4). The grant answered onto the TEAMMATE lands on seat 3's unit.

## GIVEN
CommonSetup: rrw/bbk/{myResources:10;handCardIds:SKY_162}
SkipPreGame: true
WithTeams: true
WithP3Base: SOR_021:0
WithP4Base: SOR_021:0
WithInitiativePlayer: 1
WithInitiativeClaimed: true
WithActivePlayer: 1
WithP1GroundArena: SOR_095:1:0
WithP2GroundArena: SOR_128:1:0
WithP3GroundArena: SOR_046:1:0
WithP4GroundArena: SOR_063:1:0

## WHEN
- P1>PlayHand:0

## EXPECT
SEATCOUNT:4
P1SELECTABLEEXACT:myGroundArena-0&myGroundArena-1&p3GroundArena-0

---

# TeamSuns_GrantLandsOnTheTeammatesUnit
#// The frame hazard: the answered `p3GroundArena-0` must put Raid 3 on seat 3's unit (not P1's, not an opponent's).

## GIVEN
CommonSetup: rrw/bbk/{myResources:10;handCardIds:SKY_162}
SkipPreGame: true
WithTeams: true
WithP3Base: SOR_021:0
WithP4Base: SOR_021:0
WithInitiativePlayer: 1
WithInitiativeClaimed: true
WithActivePlayer: 1
WithP1GroundArena: SOR_095:1:0
WithP2GroundArena: SOR_128:1:0
WithP3GroundArena: SOR_046:1:0
WithP4GroundArena: SOR_063:1:0

## WHEN
- P1>PlayHand:0
- P1>AnswerDecision:p3GroundArena-0
- P1>AnswerDecision:Raid3

## EXPECT
SEATCOUNT:4
P3GROUNDARENAUNIT:0:KEYWORDVALUE:Raid:3
P1GROUNDARENAUNIT:0:KEYWORDVALUE:Raid:0
P4GROUNDARENAUNIT:0:KEYWORDVALUE:Raid:0

---

# FFA_PoolIsOwnUnitsOnly
#// Every-player-for-themselves: the other seats are all enemies, so the pool is only P1's own units (no `p2…` / `p3…` / `p4…` frames).

## GIVEN
CommonSetup: rrw/bbk/{myResources:10;handCardIds:SKY_162}
SkipPreGame: true
WithSeatOrder: 1234
WithLiveSeats: 1234
WithP3Base: SOR_021:0
WithP4Base: SOR_021:0
WithInitiativePlayer: 1
WithInitiativeClaimed: true
WithActivePlayer: 1
WithP1GroundArena: SOR_095:1:0
WithP2GroundArena: SOR_128:1:0
WithP3GroundArena: SOR_046:1:0
WithP4GroundArena: SOR_063:1:0

## WHEN
- P1>PlayHand:0

## EXPECT
SEATCOUNT:4
P1SELECTABLEEXACT:myGroundArena-0&myGroundArena-1
