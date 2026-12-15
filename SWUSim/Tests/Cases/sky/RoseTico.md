# WhenPlayed_NextOpponentEventLosesAllAbilities
#// COVERAGE: positive=this section (the blanked event deals no damage, still goes to the discard, still logs) · negative=Control_NoRose_EventResolves + OwnEventUnaffected
#//           boundary(pair)=NextEventOnly_SecondEventResolves (event #1 blanked / event #2 resolves) · duration=RoundExpiry_UnusedEffectLapsesAtRoundEnd (a flag nobody consumed does not leak into the next round)
#//           clause 2 (When Defeated)=WhenDefeated_ArmsTheOpponent + WhenDefeated_DoesNotBlankTheEventThatKilledHer ("next" = after the effect exists)
#//           control=N/A (the flag is stamped on the OPPONENT, not on Rose — nothing control-dependent) · reqboundary=Boundary_FlagSurvivesARequestBoundary
#//           modes=TeamSuns_EachOpponentBlanked_TeammateNot + FFA_EveryOpponentBlanked_FarSeatIncluded ("each opponent")
#//           keyword/dispatch=Bolster2_AcceptDefeatsRose_WhichArmsTheOpponent (a defeat through her own Bolster fires the When Defeated) + Bolster2_Decline_NothingIsArmed (the printed Bolster 2; the mechanic itself is covered by keywords/Bolster.md)
#//           payment=a blanked event still costs its full price (SOR_089 Relentless's own precedent); no discount/alt-cost clause on Rose
#// SKY_115 Rose Tico (Ground 4/6, cost 5, Command+Heroism, Resistance) — "Bolster 2 / When Played/When Defeated: The next event played by each opponent this round loses all abilities."
#// P1 plays Rose (her own Bolster only reacts to ANOTHER friendly unit entering, so nothing happens there). P2's very next event — Open Fire (deal 4 to a unit), aimed at P1's SOR_046 — has no effect: no target prompt, no damage, but it is played and discarded.

## GIVEN
CommonSetup: yyw/rrk
SkipPreGame: true
WithActivePlayer: 1
WithP1Hand: SKY_115
WithP1Resources: 10
WithP1GroundArena: SOR_046:1:0
WithP2Hand: SOR_172
WithP2Resources: 6

## WHEN
- P1>PlayHand:0
- P2>PlayHand:0

## EXPECT
P1GROUNDARENAUNIT:0:DAMAGE:0
P1GROUNDARENAUNIT:1:DAMAGE:0
P2DISCARDCOUNT:1
P2NODECISION
LOGCONTAINS:loses all abilities

---

# Control_NoRose_EventResolves
#// Control: the same fixture without Rose — P2's Open Fire resolves and deals 4 to SOR_046.

## GIVEN
CommonSetup: yyw/rrk
SkipPreGame: true
WithActivePlayer: 2
WithP1GroundArena: SOR_046:1:0
WithP2Hand: SOR_172
WithP2Resources: 6

## WHEN
- P2>PlayHand:0
- P2>AnswerDecision:theirGroundArena-0

## EXPECT
P1GROUNDARENAUNIT:0:DAMAGE:4
P2DISCARDCOUNT:1

---

# NextEventOnly_SecondEventResolves
#// "The NEXT event": P2's first event is blanked, its SECOND resolves (4 damage on SOR_046).

## GIVEN
CommonSetup: yyw/rrk
SkipPreGame: true
WithActivePlayer: 1
WithP1Hand: SKY_115
WithP1Resources: 10
WithP1GroundArena: SOR_046:1:0
WithP2Hand: [SOR_172 SOR_172]
WithP2Resources: 8

## WHEN
- P1>PlayHand:0
- P2>PlayHand:0
- P1>Pass
- P2>PlayHand:0
- P2>AnswerDecision:theirGroundArena-0

## EXPECT
P1GROUNDARENAUNIT:0:DAMAGE:4
P2DISCARDCOUNT:2

---

# OwnEventUnaffected
#// "By each OPPONENT": P1's own event right after Rose resolves normally — Open Fire deals 4 to P2's SOR_046.

## GIVEN
CommonSetup: yyw/rrk
SkipPreGame: true
WithActivePlayer: 1
WithP1Hand: [SKY_115 SOR_172]
WithP1Resources: 12
WithP2GroundArena: SOR_046:1:0

## WHEN
- P1>PlayHand:0
- P2>Pass
- P1>PlayHand:0
- P1>AnswerDecision:theirGroundArena-0

## EXPECT
P2GROUNDARENAUNIT:0:DAMAGE:4

---

# WhenDefeated_ArmsTheOpponent
#// Clause 2: Rose is ALREADY in play (no When Played), takes the attack into P2's 9/9 Rey and dies — her When Defeated arms P2: P2's next event (Open Fire on P1's SOR_046) is blanked.

## GIVEN
CommonSetup: yyw/rrk
SkipPreGame: true
WithActivePlayer: 1
WithP1GroundArena: SKY_115:1:0
WithP1GroundArena: SOR_046:1:0
WithP2GroundArena: LAW_149:1:0
WithP2Hand: SOR_172
WithP2Resources: 6

## WHEN
- P1>AttackGroundArena:0:0
- P2>PlayHand:0

## EXPECT
P1GROUNDARENACOUNT:1
P1GROUNDARENAUNIT:0:CARDID:SOR_046
P1GROUNDARENAUNIT:0:DAMAGE:0
P2DISCARDCOUNT:1
P2NODECISION

---

# WhenDefeated_DoesNotBlankTheEventThatKilledHer
#// "NEXT event": Rose (3 damage on, 6 HP) is killed by P2's Open Fire — that event is already resolving, so it is NOT blanked (Rose dies); her When Defeated then arms P2, and P2's SECOND Open Fire (on SOR_046) is blanked.

## GIVEN
CommonSetup: yyw/rrk
SkipPreGame: true
WithActivePlayer: 1
WithP1GroundArena: SKY_115:1:3
WithP1GroundArena: SOR_046:1:0
WithP2Hand: [SOR_172 SOR_172]
WithP2Resources: 8

## WHEN
- P1>Pass
- P2>PlayHand:0
- P2>AnswerDecision:theirGroundArena-0
- P1>Pass
- P2>PlayHand:0

## EXPECT
P1GROUNDARENACOUNT:1
P1GROUNDARENAUNIT:0:CARDID:SOR_046
P1GROUNDARENAUNIT:0:DAMAGE:0
P2DISCARDCOUNT:2
P2NODECISION

---

# Boundary_FlagSurvivesARequestBoundary
#// The armed flag lives in the saved game: a fresh process between Rose's play and P2's event still blanks it.

## GIVEN
CommonSetup: yyw/rrk
SkipPreGame: true
WithActivePlayer: 1
WithP1Hand: SKY_115
WithP1Resources: 10
WithP1GroundArena: SOR_046:1:0
WithP2Hand: SOR_172
WithP2Resources: 6

## WHEN
- P1>PlayHand:0
- P1>SimulateRequestBoundary
- P2>PlayHand:0

## EXPECT
P1GROUNDARENAUNIT:0:DAMAGE:0
P2DISCARDCOUNT:1
P2NODECISION

---

# RoundExpiry_UnusedEffectLapsesAtRoundEnd
#// Duration edge: "this round". Rose arms P2 but P2 plays NO event in round 1; the round crosses regroup, and in ROUND 2 P2's Open Fire resolves normally (4 damage) — the unused effect did not leak.

## GIVEN
SkipPreGame: true
CommonSetup: yyw/rrk
WithActivePlayer: 1
WithP1Hand: SKY_115
WithP1Resources: 10
WithP1GroundArena: SOR_046:1:0
WithP2Hand: SOR_172
WithP2Resources: 6
WithP1Deck: [SOR_128 SOR_128]
WithP2Deck: [SOR_128 SOR_128]

## WHEN
- P1>PlayHand:0
- P2>Pass
- P1>Claim
- P2>Pass
- P1>ResourcePass
- P2>ResourcePass
- P1>Pass
- P2>PlayHand:0
- P2>AnswerDecision:theirGroundArena-0

## EXPECT
P1GROUNDARENAUNIT:0:DAMAGE:4

---

# Bolster2_AcceptDefeatsRose_WhichArmsTheOpponent
#// Dispatch path: Rose leaves play through her OWN Bolster 2 (When another friendly unit enters play, you may defeat this unit; if you do, give it 2 Experience). P1 plays a Battlefield Marine and accepts: Rose is defeated (a real defeat), the marine gets 2 Experience, and Rose's When Defeated arms P2 — P2's Open Fire (aimed at the marine) is blanked.

## GIVEN
CommonSetup: yyw/rrk
SkipPreGame: true
WithActivePlayer: 1
WithP1Hand: SOR_095
WithP1Resources: 6
WithP1GroundArena: SKY_115:1:0
WithP2Hand: SOR_172
WithP2Resources: 6

## WHEN
- P1>PlayHand:0
- P1>AnswerDecision:YES
- P2>PlayHand:0

## EXPECT
P1GROUNDARENACOUNT:1
P1GROUNDARENAUNIT:0:CARDID:SOR_095
P1GROUNDARENAUNIT:0:UPGRADECOUNT:2
P1GROUNDARENAUNIT:0:DAMAGE:0
P1DISCARDUNIT:0:CARDID:SKY_115
P2DISCARDCOUNT:1
P2NODECISION

---

# Bolster2_Decline_NothingIsArmed
#// The Bolster declined: Rose stays in play, no When Defeated happens, so P2's Open Fire (on Rose) is NOT blanked — it deals 4.

## GIVEN
CommonSetup: yyw/rrk
SkipPreGame: true
WithActivePlayer: 1
WithP1Hand: SOR_095
WithP1Resources: 6
WithP1GroundArena: SKY_115:1:0
WithP2Hand: SOR_172
WithP2Resources: 6

## WHEN
- P1>PlayHand:0
- P1>AnswerDecision:NO
- P2>PlayHand:0
- P2>AnswerDecision:theirGroundArena-0

## EXPECT
P1GROUNDARENACOUNT:2
P1GROUNDARENAUNIT:0:CARDID:SKY_115
P1GROUNDARENAUNIT:0:DAMAGE:4
P1GROUNDARENAUNIT:0:KEYWORDVALUE:Bolster:2
P1GROUNDARENAUNIT:1:UPGRADECOUNT:0
---

# TeamSuns_EachOpponentBlanked_TeammateNot
#// Team Suns: "each opponent" = seats 2 and 4 (never the teammate, seat 3). Round-robin 1→2→3: P2's Open Fire (on P1's SOR_046) is BLANKED; P3's (the teammate) Open Fire on seat 2's unit RESOLVES (4 damage).

## GIVEN
CommonSetup: yyw/rrk
SkipPreGame: true
WithTeams: true
WithP3Base: SOR_021:0
WithP4Base: SOR_021:0
WithInitiativePlayer: 1
WithInitiativeClaimed: true
WithActivePlayer: 1
WithP1Hand: SKY_115
WithP1Resources: 10
WithP1GroundArena: SOR_046:1:0
WithP2GroundArena: SOR_046:1:0
WithP2Hand: SOR_172
WithP2Resources: 6
WithP3Hand: SOR_172
WithP3Resources: 6

## WHEN
- P1>PlayHand:0
- P2>PlayHand:0
- P3>PlayHand:0
- P3>AnswerDecision:p2GroundArena-0

## EXPECT
SEATCOUNT:4
P1GROUNDARENAUNIT:0:DAMAGE:0
P2GROUNDARENAUNIT:0:DAMAGE:4

---

# FFA_EveryOpponentBlanked_FarSeatIncluded
#// Every-player-for-themselves: each of seats 2, 3 and 4 is an opponent. Each plays Open Fire at P1's SOR_046 in turn; ALL THREE are blanked (including the far seat 4).

## GIVEN
CommonSetup: yyw/rrk
SkipPreGame: true
WithSeatOrder: 1234
WithLiveSeats: 1234
WithP3Base: SOR_021:0
WithP4Base: SOR_021:0
WithInitiativePlayer: 1
WithInitiativeClaimed: true
WithActivePlayer: 1
WithP1Hand: SKY_115
WithP1Resources: 10
WithP1GroundArena: SOR_046:1:0
WithP2Hand: SOR_172
WithP2Resources: 6
WithP3Hand: SOR_172
WithP3Resources: 6
WithP4Hand: SOR_172
WithP4Resources: 6

## WHEN
- P1>PlayHand:0
- P2>PlayHand:0
- P3>PlayHand:0
- P4>PlayHand:0

## EXPECT
SEATCOUNT:4
P1GROUNDARENAUNIT:0:DAMAGE:0
P2DISCARDCOUNT:1
P3DISCARDCOUNT:1
P4DISCARDCOUNT:1
