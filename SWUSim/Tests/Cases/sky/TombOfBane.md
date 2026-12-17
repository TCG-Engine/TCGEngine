# MayPrompt_AfterSetup
#// COVERAGE: offer=SkipPreGame_Accept_SearchesExactlyTheTopEight (SEARCHPLAYABLEHAS the 8th card / NOT the 9th) · decline=Decline_DeckUntouched ·
#//           boundary=SkipPreGame_PickTheEighthCard + ShortDeck_ThreeCardsLeft + EmptyDeck_NoPrompt · control=N/A (own deck only) ·
#//           reqboundary=Accept_SurvivesRequestBoundary (the peeked cards ride the finalize param) ·
#//           modes=2P only (text names only "your deck": self-only in every format)
#// SKY_021 Tomb of Bane (Base, Vigilance, 28 HP) — "When the first action phase starts: You may search the top 8 cards of your deck for a card and
#//   discard it. (Put the other cards on the bottom of your deck in a random order.)"
#// REAL pregame path (uniform decks; the distinct-card window sections are the SkipPreGame ones below). The may-prompt is raised when setup ends, before
#// anyone acts, and nothing has been peeked yet (deck still 14).
## GIVEN
P1LeaderBase: SOR_014/SKY_021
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
P1DECISIONTOOLTIP:Search_the_top_8_cards_of_your_deck_(Tomb_of_Bane)?
P1DECKCOUNT:14
P1DISCARDCOUNT:0
P2NODECISION

---

# Decline_DeckUntouched
#// Declining is a real branch: no search, no peek, nothing discarded, deck exactly as it was.
## GIVEN
P1LeaderBase: SOR_014/SKY_021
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
- P1>AnswerDecision:NO
## EXPECT
P1NODECISION
P1DECKCOUNT:14
P1DISCARDCOUNT:0

---

# Accept_PickACard_DiscardedAndDeckLosesExactlyOne
#// Accepting then picking discards ONE card (FROM DECK) and puts the 7 others back on the bottom: deck 14 − 1 = 13, nothing lost or duplicated.
## GIVEN
P1LeaderBase: SOR_014/SKY_021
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
- P1>AnswerDecision:YES
- P1>AnswerDecision:SOR_095
## EXPECT
P1NODECISION
P1DISCARDCOUNT:1
P1DISCARDUNIT:0:FROM:DECK
P1DECKCOUNT:13
P1HANDCOUNT:4

---

# Accept_EmptyAnswer_StillDiscardsACard
#// The search names no attribute ("for a card"), so coming up empty is not allowed (CR v9.0 8.26.1): an empty answer takes the first card rather than
#// resolving as "no card found". Exactly ONE card is discarded.
## GIVEN
P1LeaderBase: SOR_014/SKY_021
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
- P1>AnswerDecision:YES
- P1>AnswerDecision:
## EXPECT
P1DISCARDCOUNT:1
P1DECKCOUNT:13

---

# Accept_SurvivesRequestBoundary
#// The peeked IDs ride the finalize decision's own Param, so a fresh process between the search and the pick still discards the pick and returns
#// the other 7 (deck 13).
## GIVEN
P1LeaderBase: SOR_014/SKY_021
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
- P1>AnswerDecision:YES
- P1>SimulateRequestBoundary
- P1>AnswerDecision:SOR_095
## EXPECT
P1DISCARDCOUNT:1
P1DECKCOUNT:13

---

# ShortDeck_ThreeCardsLeft
#// Fewer than 8 left: a 9-card deck leaves 3 after the opening hand. The search covers those 3 and nothing is lost: pick one → discard 1, deck 2.
## GIVEN
P1LeaderBase: SOR_014/SKY_021
P1Deck: [SOR_095 SOR_095 SOR_095 SOR_095 SOR_095 SOR_095 SOR_095 SOR_095 SOR_095]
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
- P1>AnswerDecision:YES
- P1>AnswerDecision:SOR_095
## EXPECT
P1DISCARDCOUNT:1
P1DECKCOUNT:2

---

# EmptyDeck_NoPrompt
#// Nothing to search: a deck that is exactly the 6 opening cards raises NO may-prompt (a fizzle-only optional is never offered).
## GIVEN
P1LeaderBase: SOR_014/SKY_021
P1Deck: [SOR_095 SOR_095 SOR_095 SOR_095 SOR_095 SOR_095]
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
P1DECKCOUNT:0
P1BASEDMG:0

---

# P2OwnsIt_OnlyP2IsAsked_AndSearchesItsOwnDeck
#// The mirror, plus the scope exclusion: P2's base, so the prompt is P2's. P1 is untouched (deck 14, nothing discarded) and P2 discards from P2's OWN deck.
## GIVEN
P1LeaderBase: SOR_014/SOR_024
P1Deck: [SOR_095 SOR_095 SOR_095 SOR_095 SOR_095 SOR_095 SOR_095 SOR_095 SOR_095 SOR_095 SOR_095 SOR_095 SOR_095 SOR_095 SOR_095 SOR_095 SOR_095 SOR_095 SOR_095 SOR_095]
P2LeaderBase: SOR_014/SKY_021
P2Deck: [SOR_095 SOR_095 SOR_095 SOR_095 SOR_095 SOR_095 SOR_095 SOR_095 SOR_095 SOR_095 SOR_095 SOR_095 SOR_095 SOR_095 SOR_095 SOR_095 SOR_095 SOR_095 SOR_095 SOR_095]
InitChoice: 1
## WHEN
- P1>MulliganNo
- P1>ResourceHand:0
- P1>ResourceHand:0
- P2>MulliganNo
- P2>ResourceHand:0
- P2>ResourceHand:0
- P2>AnswerDecision:YES
- P2>AnswerDecision:SOR_095
## EXPECT
P1NODECISION
P1DECKCOUNT:14
P1DISCARDCOUNT:0
P2DISCARDCOUNT:1
P2DECKCOUNT:13

---

# NeitherSeatHasIt_NoPrompt
#// Negative control: ordinary bases → no prompt, no peek.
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
P1DECKCOUNT:14

---

# OncePerGame_RoundTwoDoesNotAskAgain
#// After declining, a full round: no second may-prompt at round 2's action phase start (hand 4 + 2 regroup = 6, deck 12).
## GIVEN
P1LeaderBase: SOR_014/SKY_021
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
- P1>AnswerDecision:NO
- P1>Pass
- P2>Pass
- P1>ResourcePass
- P2>ResourcePass
## EXPECT
P1NODECISION
P1HANDCOUNT:6
P1DECKCOUNT:12

---

# SkipPreGame_Accept_SearchesExactlyTheTopEight
#// The window, with DISTINCT cards (a SkipPreGame fixture enters MAIN at load — that IS the first-action-phase hook — so the may-prompt is pending at load). Deck: the 8-card window
#// (SEC_080 SOR_128 LAW_180 SOR_046 SOR_237 SOR_225 JTL_069 SOR_063), then SOR_207 — the 9th, OUTSIDE it. Offer, not outcome: the 8th card is a pick, the 9th
#// is not in the peeked set.
## GIVEN
CommonSetup: bbw/grw/{myBase:SKY_021}
SkipPreGame: true
WithP1Deck: [SEC_080 SOR_128 LAW_180 SOR_046 SOR_237 SOR_225 JTL_069 SOR_063 SOR_207 SOR_095 SOR_095 SOR_095 SOR_095 SOR_095]
WithP2Deck: [SOR_095 SOR_095 SOR_095 SOR_095 SOR_095 SOR_095 SOR_095 SOR_095 SOR_095 SOR_095 SOR_095 SOR_095 SOR_095 SOR_095 SOR_095 SOR_095 SOR_095 SOR_095 SOR_095 SOR_095]
## WHEN
- P1>AnswerDecision:YES
## EXPECT
P1HASDECISION
P1SEARCHPLAYABLEHAS:SOR_063
P1SEARCHPLAYABLEHAS:SEC_080
P1SEARCHPLAYABLENOT:SOR_207

---

# SkipPreGame_PickTheEighthCard_DiscardedAndTheRestGoToTheBottom
#// The window EDGE: pick the 8th card. It is discarded (FROM DECK), the other 7 peeked cards go to the BOTTOM, so the new top is the 9th card (SOR_207) —
#// which also proves the window was exactly 8. Deck 14 − 1 = 13.
## GIVEN
CommonSetup: bbw/grw/{myBase:SKY_021}
SkipPreGame: true
WithP1Deck: [SEC_080 SOR_128 LAW_180 SOR_046 SOR_237 SOR_225 JTL_069 SOR_063 SOR_207 SOR_095 SOR_095 SOR_095 SOR_095 SOR_095]
WithP2Deck: [SOR_095 SOR_095 SOR_095 SOR_095 SOR_095 SOR_095 SOR_095 SOR_095 SOR_095 SOR_095 SOR_095 SOR_095 SOR_095 SOR_095 SOR_095 SOR_095 SOR_095 SOR_095 SOR_095 SOR_095]
## WHEN
- P1>AnswerDecision:YES
- P1>AnswerDecision:SOR_063
## EXPECT
P1NODECISION
P1DISCARDCOUNT:1
P1DISCARDUNIT:0:CARDID:SOR_063
P1DISCARDUNIT:0:FROM:DECK
P1DECKCOUNT:13
P1DECKTOPCARD:SOR_207

---

# SkipPreGame_PickTheFirstCard
#// The other edge: pick the first card of the window. Top afterwards is still the 9th card.
## GIVEN
CommonSetup: bbw/grw/{myBase:SKY_021}
SkipPreGame: true
WithP1Deck: [SEC_080 SOR_128 LAW_180 SOR_046 SOR_237 SOR_225 JTL_069 SOR_063 SOR_207 SOR_095 SOR_095 SOR_095 SOR_095 SOR_095]
WithP2Deck: [SOR_095 SOR_095 SOR_095 SOR_095 SOR_095 SOR_095 SOR_095 SOR_095 SOR_095 SOR_095 SOR_095 SOR_095 SOR_095 SOR_095 SOR_095 SOR_095 SOR_095 SOR_095 SOR_095 SOR_095]
## WHEN
- P1>AnswerDecision:YES
- P1>AnswerDecision:SEC_080
## EXPECT
P1DISCARDCOUNT:1
P1DISCARDUNIT:0:CARDID:SEC_080
P1DECKCOUNT:13
P1DECKTOPCARD:SOR_207

---

# SkipPreGame_EmptyAnswerTakesTheFirstCard
#// With distinct cards the empty answer is pinned to WHICH card: the first of the window (SEC_080), not a random one.
## GIVEN
CommonSetup: bbw/grw/{myBase:SKY_021}
SkipPreGame: true
WithP1Deck: [SEC_080 SOR_128 LAW_180 SOR_046 SOR_237 SOR_225 JTL_069 SOR_063 SOR_207 SOR_095 SOR_095 SOR_095 SOR_095 SOR_095]
WithP2Deck: [SOR_095 SOR_095 SOR_095 SOR_095 SOR_095 SOR_095 SOR_095 SOR_095 SOR_095 SOR_095 SOR_095 SOR_095 SOR_095 SOR_095 SOR_095 SOR_095 SOR_095 SOR_095 SOR_095 SOR_095]
## WHEN
- P1>AnswerDecision:YES
- P1>AnswerDecision:
## EXPECT
P1DISCARDCOUNT:1
P1DISCARDUNIT:0:CARDID:SEC_080
P1DECKCOUNT:13

---

# SkipPreGame_Decline_DeckUntouched
#// Declining leaves the window exactly where it was: the next card on top is the first of the window.
## GIVEN
CommonSetup: bbw/grw/{myBase:SKY_021}
SkipPreGame: true
WithP1Deck: [SEC_080 SOR_128 LAW_180 SOR_046 SOR_237 SOR_225 JTL_069 SOR_063 SOR_207 SOR_095 SOR_095 SOR_095 SOR_095 SOR_095]
WithP2Deck: [SOR_095 SOR_095 SOR_095 SOR_095 SOR_095 SOR_095 SOR_095 SOR_095 SOR_095 SOR_095 SOR_095 SOR_095 SOR_095 SOR_095 SOR_095 SOR_095 SOR_095 SOR_095 SOR_095 SOR_095]
## WHEN
- P1>AnswerDecision:NO
## EXPECT
P1NODECISION
P1DECKCOUNT:14
P1DECKTOPCARD:SEC_080
P1DISCARDCOUNT:0

