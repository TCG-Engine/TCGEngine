# P1OwnsIt_EachPlayerDrawsACard
#// COVERAGE: offer=N/A (no choice anywhere on the card) · decline=N/A (not optional) · boundary=EmptyDeck_StillDrawsAndTakesDamage (0-card deck) ·
#//           control=N/A (no owner-scoped zone: each seat draws from its OWN deck) · reqboundary=N/A (nothing is written across a decision — the only
#//           state is the once-per-game flag, covered by OncePerGame_RoundTwoDoesNotDrawAgain across a round) ·
#//           modes=2P,TwinSuns,TeamSuns (text says "each player": every live seat draws, teammate included — FourSeats_EveryLiveSeatDraws)
#// SKY_027 The Imperial Palace (Base, Aggression, 29 HP) — "When the first action phase starts: Each player draws a card."
#// Real pregame path (as JTL_028 Nabat Village): both players take 6, mulligan no, resource 2 → 4 in hand. The base's hook then fires when setup
#// ends: EACH player draws one — 5 in hand, 13 left in the deck, for both. (Owner-only draw would leave P2 at 4 / 14.)
## GIVEN
P1LeaderBase: SOR_014/SKY_027
P1Deck: [SOR_095 SOR_095 SOR_095 SOR_095 SOR_095 SOR_095 SOR_095 SOR_095 SOR_095 SOR_095 SOR_095 SOR_095 SOR_095 SOR_095 SOR_095 SOR_095 SOR_095 SOR_095 SOR_095 SOR_095]
P2LeaderBase: SOR_014/SOR_024
P2Deck: [SOR_095 SOR_095 SOR_095 SOR_095 SOR_095 SOR_095 SOR_095 SOR_095 SOR_095 SOR_095 SOR_095 SOR_095 SOR_095 SOR_095 SOR_095 SOR_095 SOR_095 SOR_095 SOR_095 SOR_095]
InitChoice: 1
## WHEN
- P1>MulliganNo
- P1>ResourceHand:0
- P1>ResourceHand:0
- P2>MulliganNo
- P2>ResourceHand:0
- P2>ResourceHand:0
## EXPECT
P1HANDCOUNT:5
P1DECKCOUNT:13
P2HANDCOUNT:5
P2DECKCOUNT:13
P1NODECISION
P2NODECISION

---

# P2OwnsIt_EachPlayerDrawsACard
#// The mirror: the base is the OPPONENT's. Both still draw (a "P1 always draws" or "owner only" reading goes red here, the other section reds the
#// opposite reading).
## GIVEN
P1LeaderBase: SOR_014/SOR_024
P1Deck: [SOR_095 SOR_095 SOR_095 SOR_095 SOR_095 SOR_095 SOR_095 SOR_095 SOR_095 SOR_095 SOR_095 SOR_095 SOR_095 SOR_095 SOR_095 SOR_095 SOR_095 SOR_095 SOR_095 SOR_095]
P2LeaderBase: SOR_014/SKY_027
P2Deck: [SOR_095 SOR_095 SOR_095 SOR_095 SOR_095 SOR_095 SOR_095 SOR_095 SOR_095 SOR_095 SOR_095 SOR_095 SOR_095 SOR_095 SOR_095 SOR_095 SOR_095 SOR_095 SOR_095 SOR_095]
InitChoice: 1
## WHEN
- P1>MulliganNo
- P1>ResourceHand:0
- P1>ResourceHand:0
- P2>MulliganNo
- P2>ResourceHand:0
- P2>ResourceHand:0
## EXPECT
P1HANDCOUNT:5
P1DECKCOUNT:13
P2HANDCOUNT:5
P2DECKCOUNT:13

---

# NeitherSeatHasIt_NoExtraDraw
#// Negative control: with ordinary bases nobody draws at the first action phase — 4 in hand, 14 in the deck. Proves the draw in the sections above
#// comes from the base, not from the setup flow.
## GIVEN
P1LeaderBase: SOR_014/SOR_024
P1Deck: [SOR_095 SOR_095 SOR_095 SOR_095 SOR_095 SOR_095 SOR_095 SOR_095 SOR_095 SOR_095 SOR_095 SOR_095 SOR_095 SOR_095 SOR_095 SOR_095 SOR_095 SOR_095 SOR_095 SOR_095]
P2LeaderBase: SOR_014/SOR_024
P2Deck: [SOR_095 SOR_095 SOR_095 SOR_095 SOR_095 SOR_095 SOR_095 SOR_095 SOR_095 SOR_095 SOR_095 SOR_095 SOR_095 SOR_095 SOR_095 SOR_095 SOR_095 SOR_095 SOR_095 SOR_095]
InitChoice: 1
## WHEN
- P1>MulliganNo
- P1>ResourceHand:0
- P1>ResourceHand:0
- P2>MulliganNo
- P2>ResourceHand:0
- P2>ResourceHand:0
## EXPECT
P1HANDCOUNT:4
P1DECKCOUNT:14
P2HANDCOUNT:4
P2DECKCOUNT:14

---

# OncePerGame_RoundTwoDoesNotDrawAgain
#// "When the FIRST action phase starts": round 2's action phase must not draw again. 4 + 1 (first action phase) + 2 (regroup) = 7 — a base that
#// fired at every action phase would read 8.
## GIVEN
P1LeaderBase: SOR_014/SKY_027
P1Deck: [SOR_095 SOR_095 SOR_095 SOR_095 SOR_095 SOR_095 SOR_095 SOR_095 SOR_095 SOR_095 SOR_095 SOR_095 SOR_095 SOR_095 SOR_095 SOR_095 SOR_095 SOR_095 SOR_095 SOR_095]
P2LeaderBase: SOR_014/SOR_024
P2Deck: [SOR_095 SOR_095 SOR_095 SOR_095 SOR_095 SOR_095 SOR_095 SOR_095 SOR_095 SOR_095 SOR_095 SOR_095 SOR_095 SOR_095 SOR_095 SOR_095 SOR_095 SOR_095 SOR_095 SOR_095]
InitChoice: 1
## WHEN
- P1>MulliganNo
- P1>ResourceHand:0
- P1>ResourceHand:0
- P2>MulliganNo
- P2>ResourceHand:0
- P2>ResourceHand:0
- P1>Pass
- P2>Pass
- P1>ResourcePass
- P2>ResourcePass
## EXPECT
P1HANDCOUNT:7
P1DECKCOUNT:11
P2HANDCOUNT:7
P2DECKCOUNT:11

---

# EmptyDeck_StillDrawsAndTakesDamage
#// Boundary: P2's whole deck is the 6 opening cards, so at the first action phase its draw comes up empty — CR 6.1, 3 damage to ITS base — while
#// P1 (who owns the base, with a full deck) still draws. Proves "each player" includes the player whose draw fails, and that the failed draw is
#// not skipped nor charged to the owner.
## GIVEN
P1LeaderBase: SOR_014/SKY_027
P1Deck: [SOR_095 SOR_095 SOR_095 SOR_095 SOR_095 SOR_095 SOR_095 SOR_095 SOR_095 SOR_095 SOR_095 SOR_095 SOR_095 SOR_095 SOR_095 SOR_095 SOR_095 SOR_095 SOR_095 SOR_095]
P2LeaderBase: SOR_014/SOR_024
P2Deck: [SOR_095 SOR_095 SOR_095 SOR_095 SOR_095 SOR_095]
InitChoice: 1
## WHEN
- P1>MulliganNo
- P1>ResourceHand:0
- P1>ResourceHand:0
- P2>MulliganNo
- P2>ResourceHand:0
- P2>ResourceHand:0
## EXPECT
P1HANDCOUNT:5
P1BASEDMG:0
P2HANDCOUNT:4
P2BASEDMG:3

---

# SkipPreGameFixture_FiresWhenMainIsEntered
#// The SkipPreGame dispatch path (as NabatVillage.md): entering MAIN at load IS the first-action-phase hook. Hand 0 → one card for EACH player at load:
#// 1 in hand, 19 in the deck (and the second section's round proves it does not fire again).
## GIVEN
CommonSetup: bbw/grw/{myBase:SKY_027}
SkipPreGame: true
WithP1Deck: [SOR_095 SOR_095 SOR_095 SOR_095 SOR_095 SOR_095 SOR_095 SOR_095 SOR_095 SOR_095 SOR_095 SOR_095 SOR_095 SOR_095 SOR_095 SOR_095 SOR_095 SOR_095 SOR_095 SOR_095]
WithP2Deck: [SOR_095 SOR_095 SOR_095 SOR_095 SOR_095 SOR_095 SOR_095 SOR_095 SOR_095 SOR_095 SOR_095 SOR_095 SOR_095 SOR_095 SOR_095 SOR_095 SOR_095 SOR_095 SOR_095 SOR_095]
## WHEN
- P1>Drain
## EXPECT
P1HANDCOUNT:1
P1DECKCOUNT:19
P2HANDCOUNT:1
P2DECKCOUNT:19

---

# SkipPreGameFixture_OncePerGame_RoundTwoDoesNotDrawAgain
#// Same fixture, a full round on: 1 (load) + 2 (regroup) = 3 — not 4.
## GIVEN
CommonSetup: bbw/grw/{myBase:SKY_027}
SkipPreGame: true
WithP1Deck: [SOR_095 SOR_095 SOR_095 SOR_095 SOR_095 SOR_095 SOR_095 SOR_095 SOR_095 SOR_095 SOR_095 SOR_095 SOR_095 SOR_095 SOR_095 SOR_095 SOR_095 SOR_095 SOR_095 SOR_095]
WithP2Deck: [SOR_095 SOR_095 SOR_095 SOR_095 SOR_095 SOR_095 SOR_095 SOR_095 SOR_095 SOR_095 SOR_095 SOR_095 SOR_095 SOR_095 SOR_095 SOR_095 SOR_095 SOR_095 SOR_095 SOR_095]
## WHEN
- P1>Pass
- P2>Pass
- P1>ResourcePass
- P2>ResourcePass
## EXPECT
P1HANDCOUNT:3
P1DECKCOUNT:17
P2HANDCOUNT:3
P2DECKCOUNT:17

---

# FourSeats_EveryLiveSeatDraws
#// "Each player" in a 2v2 game is FOUR players: opponents (seats 2, 4) AND the owner's teammate (seat 3). A hand-rolled [1,2] or an
#// OpponentsOf() loop (which drops the teammate) goes red on seat 3 / seat 4. Seat 1 owns the base; seats 3 and 4 hold nothing of their own.
#// Hand 0 → regroup draws 2 → the base draws 1 for every seat: 3 in hand, 1 left of a 4-card deck.
## GIVEN
CommonSetup: bbw/grw/{myBase:SKY_027}
SkipPreGame: true
WithTeams: true
WithP3Base: SOR_019:0
WithP4Base: SOR_019:0
WithP1Deck: [SOR_095 SOR_046 SEC_080 SOR_046]
WithP2Deck: [SOR_095 SOR_046 SEC_080 SOR_046]
WithP3Deck: [SOR_095 SOR_046 SEC_080 SOR_046]
WithP4Deck: [SOR_095 SOR_046 SEC_080 SOR_046]
## WHEN
- P1>Pass
- P2>Pass
- P3>Pass
- P4>Pass
- P1>ResourcePass
- P2>ResourcePass
- P3>ResourcePass
- P4>ResourcePass
## EXPECT
SEATCOUNT:4
P1HANDCOUNT:3
P2HANDCOUNT:3
P3HANDCOUNT:3
P4HANDCOUNT:3
P3DECKCOUNT:1
P4DECKCOUNT:1

