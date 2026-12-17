# DrawsTwoThenOffersEveryCardInHand
#// COVERAGE: offer=DrawsTwoThenOffersEveryCardInHand (all 6 cards incl. the 2 just drawn) · decline=N/A (mandatory — the printed text has no "may") ·
#//           boundary=Short_OneCardLeft_ThenStillDiscards (a draw that comes up one short) + AutoDiscard_TwoInHand_NoPrompt (hand = exactly the 2 to discard) ·
#//           control=N/A (own hand/deck only; a base has no owner≠controller state) · reqboundary=Prompt_SurvivesRequestBoundary ·
#//           modes=2P only (text names only "your hand"/"your deck": self-only in every format)
#// SKY_028 Caretaker Village (Base, Cunning, 27 HP) — "When the first action phase starts: Draw 2 cards, then discard 2 cards from your hand."
#// REAL pregame path (as JTL_028 Nabat Village; uniform decks — a pregame deck cannot list distinct cards): 6 drawn, 2 resourced → 4 in hand. When setup
#// ends the base draws 2 (6 in hand, deck 12) and asks for TWO discards over ALL six cards — the two just drawn included.
## GIVEN
P1LeaderBase: SOR_014/SKY_028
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
P1HASDECISION
P1DECISIONTOOLTIP:Discard_2_cards_from_your_hand_(Caretaker_Village)
P1HANDCOUNT:6
P1DECKCOUNT:12
P1DISCARDCOUNT:0
P1SELECTABLEEXACT:myHand-0&myHand-1&myHand-2&myHand-3&myHand-4&myHand-5
P2NODECISION

---

# AnswerDiscardsTwo
#// Answering discards exactly two: hand back to 4, discard pile 2, deck unchanged at 12, nothing left to answer.
## GIVEN
P1LeaderBase: SOR_014/SKY_028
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
- P1>AnswerDecision:myHand-4&myHand-5
## EXPECT
P1HANDCOUNT:4
P1DISCARDCOUNT:2
P1DECKCOUNT:12
P1NODECISION

---

# AnswerNamingThreeCards_OnlyTheOfferedTwoAreDiscarded
#// The resolver re-clamps to the offered count (carried in the CUSTOM's own Param): a forged/stale answer naming three cards discards two, not three.
## GIVEN
P1LeaderBase: SOR_014/SKY_028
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
- P1>AnswerDecision:myHand-0&myHand-1&myHand-2
## EXPECT
P1HANDCOUNT:4
P1DISCARDCOUNT:2

---

# Prompt_SurvivesRequestBoundary
#// A fresh process between the draw and the answer: the offered hand and the cap (2) live in the decision itself.
## GIVEN
P1LeaderBase: SOR_014/SKY_028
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
- P1>SimulateRequestBoundary
- P1>AnswerDecision:myHand-4&myHand-5
## EXPECT
P1HANDCOUNT:4
P1DISCARDCOUNT:2

---

# Short_OneCardLeft_ThenStillDiscards
#// "Then" is not "if you do": a deck with ONE card left at the first action phase draws it, comes up one short (3 damage to the base, CR 6.1) and STILL
#// asks for the two discards. A discard gated on the draw succeeding would raise no prompt. (Deck of 7: 6 opening + 1.)
## GIVEN
P1LeaderBase: SOR_014/SKY_028
P1Deck: [SOR_095 SOR_095 SOR_095 SOR_095 SOR_095 SOR_095 SOR_095]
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
P1HASDECISION
P1DECISIONTOOLTIP:Discard_2_cards_from_your_hand_(Caretaker_Village)
P1HANDCOUNT:5
P1DECKCOUNT:0
P1BASEDMG:3

---

# P2OwnsIt_OnlyP2IsAsked
#// The mirror, and the negative for the non-owner: the base is P2's, so the prompt is P2's; P1 draws nothing extra (4, deck 14) and is asked nothing.
## GIVEN
P1LeaderBase: SOR_014/SOR_024
P1Deck: [SOR_095 SOR_095 SOR_095 SOR_095 SOR_095 SOR_095 SOR_095 SOR_095 SOR_095 SOR_095 SOR_095 SOR_095 SOR_095 SOR_095 SOR_095 SOR_095 SOR_095 SOR_095 SOR_095 SOR_095]
P2LeaderBase: SOR_014/SKY_028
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
P2HASDECISION
P2DECISIONTOOLTIP:Discard_2_cards_from_your_hand_(Caretaker_Village)
P2HANDCOUNT:6
P1NODECISION
P1HANDCOUNT:4
P1DECKCOUNT:14

---

# NeitherSeatHasIt_NothingHappens
#// Negative control: ordinary bases → no draw, no prompt (4 in hand, 14 in the deck).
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
P1NODECISION
P2NODECISION
P1HANDCOUNT:4
P1DECKCOUNT:14

---

# OncePerGame_RoundTwoDoesNotAskAgain
#// After answering, a full round: 4 + 2 (regroup draw) = 6 and no second prompt at round 2's action phase start. A base that fired at every action
#// phase would draw 2 more and ask again.
## GIVEN
P1LeaderBase: SOR_014/SKY_028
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
- P1>AnswerDecision:myHand-4&myHand-5
- P1>Pass
- P2>Pass
- P1>ResourcePass
- P2>ResourcePass
## EXPECT
P1HANDCOUNT:6
P1DISCARDCOUNT:2
P1NODECISION

---

# SkipPreGame_DiscardTheTwoJustDrawn
#// Distinct cards, so WHICH two went is observable. A SkipPreGame fixture enters MAIN at load, and entering MAIN IS the first-action-phase hook (the same
#// as NabatVillage.md's SkipPreGame sections), so the prompt is pending at load. Hand SOR_128 LAW_180 SOR_225 JTL_069; the base draws SOR_046 SOR_237 (slots
#// 4,5) and asks for two. Discarding slots 4,5 discards exactly the two just drawn.
## GIVEN
CommonSetup: bbw/grw/{myBase:SKY_028}
SkipPreGame: true
WithP1Hand: SOR_128
WithP1Hand: LAW_180
WithP1Hand: SOR_225
WithP1Hand: JTL_069
WithP1Deck: [SOR_046 SOR_237 SOR_095 SOR_095 SOR_095 SOR_095 SOR_095 SOR_095 SOR_095 SOR_095]
WithP2Deck: [SOR_095 SOR_095 SOR_095 SOR_095 SOR_095 SOR_095 SOR_095 SOR_095 SOR_095 SOR_095 SOR_095 SOR_095 SOR_095 SOR_095 SOR_095 SOR_095 SOR_095 SOR_095 SOR_095 SOR_095]
## WHEN
- P1>AnswerDecision:myHand-4&myHand-5
## EXPECT
P1HANDCOUNT:4
P1DISCARDCOUNT:2
P1DISCARDUNIT:0:CARDID:SOR_237
P1DISCARDUNIT:1:CARDID:SOR_046
P1NODECISION

---

# SkipPreGame_DiscardTwoCardsAlreadyInHand
#// The other direction: discarding two ORIGINAL cards (slots 0,1 = SOR_128, LAW_180) leaves the drawn pair in hand — the discard is the player's choice,
#// not "the cards you just drew".
## GIVEN
CommonSetup: bbw/grw/{myBase:SKY_028}
SkipPreGame: true
WithP1Hand: SOR_128
WithP1Hand: LAW_180
WithP1Hand: SOR_225
WithP1Hand: JTL_069
WithP1Deck: [SOR_046 SOR_237 SOR_095 SOR_095 SOR_095 SOR_095 SOR_095 SOR_095 SOR_095 SOR_095]
WithP2Deck: [SOR_095 SOR_095 SOR_095 SOR_095 SOR_095 SOR_095 SOR_095 SOR_095 SOR_095 SOR_095 SOR_095 SOR_095 SOR_095 SOR_095 SOR_095 SOR_095 SOR_095 SOR_095 SOR_095 SOR_095]
## WHEN
- P1>AnswerDecision:myHand-0&myHand-1
## EXPECT
P1HANDCOUNT:4
P1DISCARDCOUNT:2
P1DISCARDUNIT:0:CARDID:LAW_180
P1DISCARDUNIT:1:CARDID:SOR_128
P1NODECISION

---

# AutoDiscard_TwoInHand_NoPrompt
#// Nothing to choose between: hand 0, a 2-card deck. The base draws both (hand 2 = exactly the 2 cards to discard) and both go with NO prompt.
## GIVEN
CommonSetup: bbw/grw/{myBase:SKY_028}
SkipPreGame: true
WithP1Deck: [SOR_095 SEC_080]
WithP2Deck: [SOR_095 SOR_095 SOR_095 SOR_095 SOR_095 SOR_095 SOR_095 SOR_095 SOR_095 SOR_095 SOR_095 SOR_095 SOR_095 SOR_095 SOR_095 SOR_095 SOR_095 SOR_095 SOR_095 SOR_095]
## WHEN
- P1>Drain
## EXPECT
P1HANDCOUNT:0
P1DISCARDCOUNT:2
P1DECKCOUNT:0
P1BASEDMG:0
P1NODECISION

---

# AutoDiscard_OneInHand_DiscardsIt
#// Boundary below the auto case: hand 0 and a ONE-card deck. The draw takes the card, comes up one short (3 damage) and the single card in hand is
#// discarded with no prompt (min(2, hand) = 1) — "discard 2" does as much as it can.
## GIVEN
CommonSetup: bbw/grw/{myBase:SKY_028}
SkipPreGame: true
WithP1Deck: [SEC_080]
WithP2Deck: [SOR_095 SOR_095 SOR_095 SOR_095 SOR_095 SOR_095 SOR_095 SOR_095 SOR_095 SOR_095 SOR_095 SOR_095 SOR_095 SOR_095 SOR_095 SOR_095 SOR_095 SOR_095 SOR_095 SOR_095]
## WHEN
- P1>Drain
## EXPECT
P1HANDCOUNT:0
P1DISCARDCOUNT:1
P1DISCARDUNIT:0:CARDID:SEC_080
P1BASEDMG:3
P1NODECISION
