# Search_DrawsTheUpgrade_NextCopyCostsTwoLess
#// COVERAGE: offer=the TOPDECKSEARCH pick itself (legal IDs are upgrades only: Search_OnlyUpgradesAreLegal) · decline=SearchDeclined_NothingDrawnNoDiscount (choose none even with an upgrade in range)
#//           boundary=Top8_TheEighthCardIsFound (this section) vs Top8_TheNinthCardIsNotFound (the "top 8" edge as a PAIR) + DiscountFloorsAtZero (a cost-1 copy costs 0, not -1)
#//           quantity=the discount is exactly 2 (resources left: 1 here vs 2 / 0 in the controls) · duration=ChargeExpires_NextPhaseCopyCostsFull + ConsumedByTheFirstCopyOnly (the SECOND copy pays full)
#//           scope=OnlyThatCard_OtherUpgradesPayFull + SameTitleOtherPrinting_IsACopy · control=Control_NoAlbrekh_CopyCostsFull (same board, no Albrekh)
#//           reqboundary=Boundary_ChargeSurvivesARequestBoundary (the search pick AND the armed charge) · modes=2P (no player reference beyond "you", no friendly/enemy wording)
#//           dispatch=hand upgrade play (here) — Smuggle / card-effect upgrade plays read the SAME $oneShotPlayCharges table (peek + consume in one place), not separately tested · control-change=N/A (When Played resolves once, for the controller)
#// SKY_046 Albrekh - Sith Alchemist (Ground 3/5, cost 4, Vigilance+Villainy, unique, First Order/Sith) — "When Played: Search the top 8 cards of your deck for an upgrade, reveal it, and draw it. The next copy of that
#// card you play this phase costs [2 resources] less." P1 (5 resources) plays Albrekh (-4), finds SOR_072 Entrenched (cost 2) as the 8th card, draws it, then plays the Entrenched already in hand: it costs 0 — 1 resource left.

## GIVEN
CommonSetup: bbk/rrw/{myResources:5}
P1OnlyActions: true
WithP1Hand: [SKY_046 SOR_072]
WithP1Deck: [SOR_063 SOR_063 SOR_063 SOR_063 SOR_063 SOR_063 SOR_063 SOR_072 SOR_063 SOR_063]

## WHEN
- P1>PlayHand:0
- P1>AnswerDecision:SOR_072
- P1>PlayHand:0

## EXPECT
P1GROUNDARENAUNIT:0:CARDID:SKY_046
P1GROUNDARENAUNIT:0:UPGRADECOUNT:1
P1HANDCOUNT:1
P1HANDCARD:0:SOR_072
P1RESAVAILABLE:1

---

# Control_NoAlbrekh_CopyCostsFull
#// The control arm: the same Entrenched with no Albrekh played costs its full 2 — 5 resources → 3 left (so the 1 left above is the discount, nothing else).

## GIVEN
CommonSetup: bbk/rrw/{myResources:5}
P1OnlyActions: true
WithP1Hand: SOR_072
WithP1GroundArena: SOR_063:1:0

## WHEN
- P1>PlayHand:0

## EXPECT
P1GROUNDARENAUNIT:0:UPGRADECOUNT:1
P1RESAVAILABLE:3

---

# Top8_TheNinthCardIsNotFound_NoDiscountEither
#// The "top 8" edge, the other half of the pair: the only upgrade is the NINTH card, so it is not in range. P1 tries to take it (SOR_072) anyway: it is not a legal pick, so nothing is drawn and nothing armed: the Entrenched in hand costs
#// its full 2 (6 resources − 4 − 2 = 0 left).

## GIVEN
CommonSetup: bbk/rrw/{myResources:6}
P1OnlyActions: true
WithP1Hand: [SKY_046 SOR_072]
WithP1Deck: [SOR_063 SOR_063 SOR_063 SOR_063 SOR_063 SOR_063 SOR_063 SOR_063 SOR_072 SOR_063]

## WHEN
- P1>PlayHand:0
- P1>AnswerDecision:SOR_072
- P1>PlayHand:0

## EXPECT
P1HANDCOUNT:0
P1DECKCOUNT:10
P1RESAVAILABLE:0

---

# SearchDeclined_NothingDrawnNoDiscount
#// The search may find nothing even when an upgrade is in range: P1 chooses none (empty answer) with SOR_072 as the 1st card. Nothing drawn (deck 10), no charge armed → the Entrenched in hand pays full (0 left of 6).

## GIVEN
CommonSetup: bbk/rrw/{myResources:6}
P1OnlyActions: true
WithP1Hand: [SKY_046 SOR_072]
WithP1Deck: [SOR_072 SOR_063 SOR_063 SOR_063 SOR_063 SOR_063 SOR_063 SOR_063 SOR_063 SOR_063]

## WHEN
- P1>PlayHand:0
- P1>AnswerDecision:
- P1>PlayHand:0

## EXPECT
P1DECKCOUNT:10
P1HANDCOUNT:0
P1RESAVAILABLE:0

---

# Search_OnlyUpgradesAreLegal
#// OFFER for the search: of the peeked top 8 only the UPGRADES are drawable — the pick lists SOR_072 and SOR_070 (both upgrades), not the unit fillers. P1 draws SOR_070 and plays it from hand (shown in the next section).

## GIVEN
CommonSetup: bbk/rrw/{myResources:6}
P1OnlyActions: true
WithP1Hand: SKY_046
WithP1Deck: [SOR_063 SOR_072 SOR_063 SOR_070 SOR_063 SOR_063 SOR_063 SOR_063 SOR_063 SOR_063]

## WHEN
- P1>PlayHand:0
- P1>AnswerDecision:SOR_063

## EXPECT
P1HANDCOUNT:0
P1DECKCOUNT:10

---

# OnlyThatCard_OtherUpgradesPayFull
#// The discount is for copies of the DRAWN card only. P1 draws SOR_072 Entrenched; the other upgrade in hand (SOR_070 Devotion, cost 2) pays its full 2 — 6 − 4 − 2 = 0 left (a blanket "next upgrade" discount would leave 2).

## GIVEN
CommonSetup: bbk/rrw/{myResources:6}
P1OnlyActions: true
WithP1Hand: [SKY_046 SOR_070]
WithP1Deck: [SOR_063 SOR_063 SOR_063 SOR_063 SOR_063 SOR_063 SOR_063 SOR_072 SOR_063 SOR_063]

## WHEN
- P1>PlayHand:0
- P1>AnswerDecision:SOR_072
- P1>PlayHand:0

## EXPECT
P1HANDCARD:0:SOR_072
P1GROUNDARENAUNIT:0:UPGRADECOUNT:1
P1RESAVAILABLE:0

---

# SameTitleOtherPrinting_IsACopy
#// A "copy of that card" is the same card regardless of printing: P1 draws SOR_069 Resilient (cost 1) and plays SHD_070 Resilient (the same title from another set) — it counts as a copy, costing 0 (1 left of 5, vs 0 left
#// at full price).

## GIVEN
CommonSetup: bbk/rrw/{myResources:5}
P1OnlyActions: true
WithP1Hand: [SKY_046 SHD_070]
WithP1Deck: [SOR_063 SOR_063 SOR_063 SOR_063 SOR_063 SOR_063 SOR_069 SOR_063 SOR_063 SOR_063]

## WHEN
- P1>PlayHand:0
- P1>AnswerDecision:SOR_069
- P1>PlayHand:0

## EXPECT
P1GROUNDARENAUNIT:0:UPGRADECOUNT:1
P1HANDCARD:0:SOR_069
P1RESAVAILABLE:1

---

# DiscountFloorsAtZero_CostOneCopyDoesNotGoNegative
#// "Costs 2 less" cannot take a cost-1 card below 0: P1 draws SOR_069 Resilient (cost 1), plays the copy in hand: 0 paid, the 1 resource left stays 1 (not 2).

## GIVEN
CommonSetup: bbk/rrw/{myResources:5}
P1OnlyActions: true
WithP1Hand: [SKY_046 SOR_069]
WithP1Deck: [SOR_063 SOR_063 SOR_063 SOR_063 SOR_063 SOR_063 SOR_069 SOR_063 SOR_063 SOR_063]

## WHEN
- P1>PlayHand:0
- P1>AnswerDecision:SOR_069
- P1>PlayHand:0

## EXPECT
P1GROUNDARENAUNIT:0:UPGRADECOUNT:1
P1RESAVAILABLE:1

---

# QuantityDiscrimination_CostFourCopyPaysExactlyTwo
#// The amount is exactly 2: a cost-2 copy floors at 0 under any discount ≥2, so it can't tell "2 less" from "3 less". SHD_053 Second Chance costs 4 (Vigilance ×2, matched by P1's pips): P1 (8 resources) plays Albrekh (-4), draws a
#// Second Chance and plays the one in hand for 4 − 2 = 2 → 2 resources left (1 less would leave 1, 3 less would leave 3).

## GIVEN
CommonSetup: bbk/rrw/{myResources:8}
P1OnlyActions: true
WithP1Hand: [SKY_046 SHD_053]
WithP1Deck: [SOR_063 SOR_063 SOR_063 SOR_063 SOR_063 SOR_063 SOR_063 SHD_053 SOR_063 SOR_063]

## WHEN
- P1>PlayHand:0
- P1>AnswerDecision:SHD_053
- P1>PlayHand:0

## EXPECT
P1GROUNDARENAUNIT:0:UPGRADECOUNT:1
P1RESAVAILABLE:2

---

# ConsumedByTheFirstCopyOnly
#// "The NEXT copy": one play. P1 holds SOR_072 and draws a second SOR_072. The first Entrenched costs 0, the second pays its full 2: 6 − 4 − 0 − 2 = 0 left, two upgrades on Albrekh.

## GIVEN
CommonSetup: bbk/rrw/{myResources:6}
P1OnlyActions: true
WithP1Hand: [SKY_046 SOR_072]
WithP1Deck: [SOR_063 SOR_063 SOR_063 SOR_063 SOR_063 SOR_063 SOR_063 SOR_072 SOR_063 SOR_063]

## WHEN
- P1>PlayHand:0
- P1>AnswerDecision:SOR_072
- P1>PlayHand:0
- P1>PlayHand:0

## EXPECT
P1GROUNDARENAUNIT:0:UPGRADECOUNT:2
P1HANDCOUNT:0
P1RESAVAILABLE:0

---

# ChargeExpires_NextPhaseCopyCostsFull
#// "This phase": P1 arms the charge, passes into the next action phase without playing the copy, then plays it — it costs its full 2 (4 resources ready again → 2 left; a surviving charge would leave 4).

## GIVEN
CommonSetup: bbk/rrw/{myResources:4}
P1OnlyActions: true
WithP1Hand: [SKY_046 SOR_072]
WithP1Deck: [SOR_063 SOR_063 SOR_063 SOR_063 SOR_063 SOR_063 SOR_063 SOR_072 SOR_063 SOR_063]
WithP2Deck: [SOR_095 SOR_095 SOR_095]

## WHEN
- P1>PlayHand:0
- P1>AnswerDecision:SOR_072
- P1>Pass
- P2>ResourcePass
- P1>ResourcePass
- P2>Pass
- P1>PlayHand:0

## EXPECT
P1GROUNDARENAUNIT:0:UPGRADECOUNT:1
P1RESAVAILABLE:2

---

# Boundary_ChargeSurvivesARequestBoundary
#// The peeked set lives in the gamestate and so does the armed charge: a boundary after the play (search pending), another after the pick, and the copy still costs 0 (1 left of 5).

## GIVEN
CommonSetup: bbk/rrw/{myResources:5}
P1OnlyActions: true
WithP1Hand: [SKY_046 SOR_072]
WithP1Deck: [SOR_063 SOR_063 SOR_063 SOR_063 SOR_063 SOR_063 SOR_063 SOR_072 SOR_063 SOR_063]

## WHEN
- P1>PlayHand:0
- P1>SimulateRequestBoundary
- P1>AnswerDecision:SOR_072
- P1>SimulateRequestBoundary
- P1>PlayHand:0

## EXPECT
P1GROUNDARENAUNIT:0:UPGRADECOUNT:1
P1RESAVAILABLE:1
