# OpponentPlaysAnEvent_ResourcesTheTopCard
#// COVERAGE: offer=N/A (STRUCTURAL: mandatory, nothing chosen) · decline=N/A (STRUCTURAL: no "may")
#//           boundary=N/A (STRUCTURAL: no number) · negative=OpponentPlaysAUnit_NoReaction and
#//           YouPlayAnEvent_NoReaction · quantity=TwoSaws_TwoResources · empty=EmptyDeck_NothingHappens
#//           control=N/A (the reactor resources from ITS controller's deck) · reqboundary=N/A (STRUCTURAL: no decision)
#//           modes=2P,TwinSuns (text says "an opponent") — TwinSuns_ReactorOnSeatThree
#//
#// HMW_119 Saw Gerrera — Unit (Ground) 3/6, cost 4, [Command][Heroism], Rebel.
#// "When an opponent plays an event: Resource the top card of your deck."
#// SOR_251 Confiscate is a neutral 1-cost event that fizzles with no upgrade in play.

## GIVEN
CommonSetup: ggw/ggw/{myResources:2;theirResources:1}
SkipPreGame: true
WithActivePlayer: 1
WithInitiativePlayer: 1
WithP1GroundArena: HMW_119:1:0
WithP1Deck: [SOR_095 SEC_080]
WithP2Hand: SOR_251

## WHEN
- P1>Pass
- P2>PlayHand:0

## EXPECT
P1RESCOUNT:3
P1DECKCOUNT:1
P1RESAVAILABLE:2

---

# OpponentPlaysAUnit_NoReaction

## GIVEN
CommonSetup: ggw/ggw/{myResources:2;theirResources:2}
SkipPreGame: true
WithActivePlayer: 1
WithInitiativePlayer: 1
WithP1GroundArena: HMW_119:1:0
WithP1Deck: [SOR_095 SEC_080]
WithP2Hand: SOR_095

## WHEN
- P1>Pass
- P2>PlayHand:0

## EXPECT
P2GROUNDARENACOUNT:1
P1RESCOUNT:2
P1DECKCOUNT:2

---

# YouPlayAnEvent_NoReaction

## GIVEN
CommonSetup: ggw/ggw/{myResources:2}
SkipPreGame: true
P1OnlyActions: true
WithP1GroundArena: HMW_119:1:0
WithP1Deck: [SOR_095 SEC_080]
WithP1Hand: SOR_251

## WHEN
- P1>PlayHand:0

## EXPECT
P1RESCOUNT:2
P1DECKCOUNT:2

---

# TwoSaws_TwoResources

## GIVEN
CommonSetup: ggw/ggw/{myResources:2;theirResources:1}
SkipPreGame: true
WithActivePlayer: 1
WithInitiativePlayer: 1
WithP1GroundArena: [HMW_119:1:0 HMW_119:1:0]
WithP1Deck: [SOR_095 SEC_080 SOR_128]
WithP2Hand: SOR_251

## WHEN
- P1>Pass
- P2>PlayHand:0

## EXPECT
P1RESCOUNT:4
P1DECKCOUNT:1

---

# EmptyDeck_NothingHappens

## GIVEN
CommonSetup: ggw/ggw/{myResources:2;theirResources:1}
SkipPreGame: true
WithActivePlayer: 1
WithInitiativePlayer: 1
WithP1GroundArena: HMW_119:1:0
WithP2Hand: SOR_251

## WHEN
- P1>Pass
- P2>PlayHand:0

## EXPECT
P1RESCOUNT:2
P1BASEDMG:0

---

# TwinSuns_ReactorOnSeatThree
#// P1 plays the event; Saw sits on seat 3, an opponent of P1. Seat 3 resources; P1's own deck is untouched.

## GIVEN
CommonSetup: ggw/rrk/{myResources:1}
SkipPreGame: true
WithSeatOrder: 1234
WithLiveSeats: 1234
WithActivePlayer: 1
WithGamePhase: ActionPhase
P1OnlyActions: true
WithP3Base: SOR_021:0
WithP4Base: SOR_021:0
WithP1Hand: SOR_251
WithP1Deck: [SOR_095 SEC_080]
WithP3GroundArena: HMW_119:1:0
WithP3Deck: [SOR_046 SOR_128]

## WHEN
- P1>PlayHand:0

## EXPECT
SEATCOUNT:4
P3RESCOUNT:1
P3DECKCOUNT:1
P1DECKCOUNT:2

---

# SawKilledByTheEventItself_StillResourcesTheTopCard
#// Player report (2026-12-02): the AI played LAW_133 Lost and Forgotten ("Defeat a non-leader unit") on Saw and
#// Saw died WITHOUT resourcing. CR 7.6.3: a triggered ability needs its card in play when the triggering
#// condition OCCURS (Saw is, when the event is played) and "must resolve once triggered, even if the card with the
#// ability leaves play before the triggered ability resolves"; CR 7.6.8: the event resolves completely FIRST —
#// so the order is event kills Saw, THEN Saw's trigger resolves from the discard pile. The collector counted
#// Saws still in play AFTER the event's effects, so a Saw the event itself removed counted as zero.
#// P1 plays Lost and Forgotten on P2's lone Saw (single target → auto). P2's Saw is defeated AND P2 resources the
#// top card of its deck: P2 resources 2 → 3, deck 2 → 1, Saw sits in P2's discard.

## GIVEN
CommonSetup: bbw/ggw/{myResources:6;theirResources:2}
SkipPreGame: true
WithActivePlayer: 1
WithInitiativePlayer: 1
WithP1Hand: LAW_133
WithP2GroundArena: HMW_119:1:0
WithP2Deck: [SOR_095 SEC_080]

## WHEN
- P1>PlayHand:0

## EXPECT
P2GROUNDARENACOUNT:0
P2DISCARDCOUNT:1
P2RESCOUNT:3
P2DECKCOUNT:1

---

# SawKilledByTheEvent_WithASecondSawSurviving_BothResource
#// Two Saws; the event kills only one. Each Saw was in play when the event was played, so EACH resources one
#// card — 2, not 1 (the survivor alone) and not 0. P2 resources 2 → 4, deck 3 → 1.

## GIVEN
CommonSetup: bbw/ggw/{myResources:6;theirResources:2}
SkipPreGame: true
WithActivePlayer: 1
WithInitiativePlayer: 1
WithP1Hand: LAW_133
WithP2GroundArena: [HMW_119:1:0 HMW_119:1:0]
WithP2Deck: [SOR_095 SEC_080 SOR_128]

## WHEN
- P1>PlayHand:0
- P1>AnswerDecision:theirGroundArena-0

## EXPECT
P2GROUNDARENACOUNT:1
P2RESCOUNT:4
P2DECKCOUNT:1

---

# NoSawInPlay_TheEventResourcesNothing_Control
#// CONTROL for the snapshot fix: the count comes from what was in play WHEN THE EVENT WAS PLAYED, so an event that
#// defeats an ordinary unit (SEC_080, no Saw anywhere) must not resource anything for anyone — P2's resources and
#// deck are untouched. Proves the fix did not turn "an event killed a unit" into a Saw reaction.

## GIVEN
CommonSetup: bbw/ggw/{myResources:6;theirResources:2}
SkipPreGame: true
WithActivePlayer: 1
WithInitiativePlayer: 1
WithP1Hand: LAW_133
WithP2GroundArena: SEC_080:1:0
WithP2Deck: [SOR_095 SEC_080]

## WHEN
- P1>PlayHand:0

## EXPECT
P2GROUNDARENACOUNT:0
P2RESCOUNT:2
P2DECKCOUNT:2
