# WhenPlayed_InheritForce_SearchTop5_DrawsTheForceUnit
#// COVERAGE: offer=InheritPool_ForceCardsOnly (+ search legality asserted by the illegal-pick sections) · decline=Decline_NoSearch_NothingPurged
#//           boundary=Top5_FifthCardFound / Top5_SixthCardNotFound · control=N/A (no owner-scoped zone: the discard / deck are the CASTER's own zones and
#//           the card has no take-control interaction — a stolen Shmi is played by whoever controls the play, and the text only says "your")
#//           reqboundary=Inherit_ThenSearch_AcrossRequestBoundary · modes=2P only (text says "you"/"your deck" only: no player reference, no friendly/enemy wording)
#// SKY_107 — "When Played: You may inherit Force. If you do, search the top 5 cards of your deck for a Force unit, reveal it, and
#// draw it." Preview card: no official ruling exists (the rulings database covers released sets only). Reasoned from the closest
#// released analogues: SKY_215 Leia (inherit Force payoff) and SHD_245 Greef Karga (search top 5, reveal, draw).
#// Fixtures: SOR_061 Guardian of the Whills (Force,Fringe unit) / SOR_095 Battlefield Marine (no Force) / SOR_167 Force Throw (Force EVENT).

## GIVEN
CommonSetup: ggw/rrk/{myResources:3;handCardIds:SKY_107}
P1OnlyActions: true
WithP1Discard: SOR_061
WithP1Deck: [SOR_095 SOR_095 SOR_061 SOR_095 SOR_095 SOR_095 SOR_095]

## WHEN
- P1>PlayHand:0
- P1>AnswerDecision:myDiscard-0
- P1>AnswerDecision:SOR_061

## EXPECT
P1GROUNDARENACOUNT:1
P1GROUNDARENAUNIT:0:CARDID:SKY_107
P1PURGEDCOUNT:1
P1PURGEDUNIT:0:CARDID:SOR_061
P1DISCARDCOUNT:0
P1HANDCOUNT:1
P1HANDCARD:0:SOR_061
P1DECKCOUNT:6

---

# WhenPlayed_Decline_NoSearch_NothingPurged
## GIVEN
CommonSetup: ggw/rrk/{myResources:3;handCardIds:SKY_107}
P1OnlyActions: true
WithP1Discard: SOR_061
WithP1Deck: [SOR_061 SOR_095 SOR_095 SOR_095 SOR_095 SOR_095 SOR_095]

## WHEN
- P1>PlayHand:0
- P1>AnswerDecision:-

## EXPECT
P1GROUNDARENACOUNT:1
P1PURGEDCOUNT:0
P1DISCARDCOUNT:1
P1HANDCOUNT:0
P1DECKCOUNT:7
#// A search that ran anyway would have sent the whole top 5 (incl. this card) to the bottom, so the top card would no longer be SOR_061.
P1DECKTOPCARD:SOR_061
P1NODECISION

---

# WhenPlayed_NoForceCardInDiscard_NoPrompt_NoSearch
#// The clause is gated by its own precondition: with no Force card in the discard pile there is nothing to inherit, so no prompt
#// is raised at all (a Force UNIT is sitting in the top 5, so a search that ran anyway would draw it).
## GIVEN
CommonSetup: ggw/rrk/{myResources:3;handCardIds:SKY_107}
P1OnlyActions: true
WithP1Discard: SOR_095
WithP1Deck: [SOR_061 SOR_095 SOR_095 SOR_095 SOR_095 SOR_095]

## WHEN
- P1>PlayHand:0

## EXPECT
P1NODECISION
P1HANDCOUNT:0
P1DECKCOUNT:6
P1DECKTOPCARD:SOR_061
P1DISCARDCOUNT:1
P1PURGEDCOUNT:0

---

# WhenPlayed_EmptyDiscard_NoPrompt
## GIVEN
CommonSetup: ggw/rrk/{myResources:3;handCardIds:SKY_107}
P1OnlyActions: true
WithP1Deck: [SOR_061 SOR_095 SOR_095 SOR_095 SOR_095 SOR_095]

## WHEN
- P1>PlayHand:0

## EXPECT
P1NODECISION
P1GROUNDARENACOUNT:1
P1HANDCOUNT:0
P1DECKCOUNT:6

---

# WhenPlayed_InheritPool_ForceCardsOnly_ANonForceCardIsNotOffered
#// Discard: Force unit, Force EVENT (any card type counts — "inherit Force" purges a Force CARD), and a non-Force unit. Only the first two
#// are offered; two legal entries so the pick does not auto-resolve and the pool is observable.
## GIVEN
CommonSetup: ggw/rrk/{myResources:3;handCardIds:SKY_107}
P1OnlyActions: true
WithP1Discard: [SOR_061 SOR_095 SOR_167]
WithP1Deck: [SOR_095 SOR_095 SOR_095 SOR_095 SOR_095 SOR_095]

## WHEN
- P1>PlayHand:0

## EXPECT
P1SELECTABLEEXACT:myDiscard-0&myDiscard-2
P1HASDECISION

---

# WhenPlayed_InheritForceEvent_ThenSearch_StillFindsAForceUnit
#// The inherited card's own type is irrelevant to the payoff: purging a Force EVENT enables the search for a Force UNIT.
## GIVEN
CommonSetup: ggw/rrk/{myResources:3;handCardIds:SKY_107}
P1OnlyActions: true
WithP1Discard: SOR_167
WithP1Deck: [SOR_095 SOR_061 SOR_095 SOR_095 SOR_095 SOR_095]

## WHEN
- P1>PlayHand:0
- P1>AnswerDecision:myDiscard-0
- P1>AnswerDecision:SOR_061

## EXPECT
P1PURGEDUNIT:0:CARDID:SOR_167
P1HANDCOUNT:1
P1HANDCARD:0:SOR_061
P1DECKCOUNT:5

---

# Search_Top5_FifthCardIsFound
## GIVEN
CommonSetup: ggw/rrk/{myResources:3;handCardIds:SKY_107}
P1OnlyActions: true
WithP1Discard: SOR_061
WithP1Deck: [SOR_095 SOR_095 SOR_095 SOR_095 SOR_061 SOR_095]

## WHEN
- P1>PlayHand:0
- P1>AnswerDecision:myDiscard-0
- P1>AnswerDecision:SOR_061

## EXPECT
P1HANDCOUNT:1
P1HANDCARD:0:SOR_061
P1DECKCOUNT:5

---

# Search_Top5_SixthCardIsOutOfWindow_NotDrawn
#// The only Force unit is 6th from the top. Naming it must NOT draw it — the window is 5 (the pick is re-checked server-side, so the
#// answer is refused and everything peeked goes to the bottom).
## GIVEN
CommonSetup: ggw/rrk/{myResources:3;handCardIds:SKY_107}
P1OnlyActions: true
WithP1Discard: SOR_061
WithP1Deck: [SOR_095 SOR_095 SOR_095 SOR_095 SOR_095 SOR_061]

## WHEN
- P1>PlayHand:0
- P1>AnswerDecision:myDiscard-0
- P1>AnswerDecision:SOR_061

## EXPECT
P1HANDCOUNT:0
P1DECKCOUNT:6
P1PURGEDCOUNT:1

---

# Search_ForceNonUnit_IsNotALegalPick
#// A Force EVENT in the top 5 is not a "Force unit" — naming it draws nothing.
## GIVEN
CommonSetup: ggw/rrk/{myResources:3;handCardIds:SKY_107}
P1OnlyActions: true
WithP1Discard: SOR_061
WithP1Deck: [SOR_167 SOR_095 SOR_095 SOR_095 SOR_095 SOR_095]

## WHEN
- P1>PlayHand:0
- P1>AnswerDecision:myDiscard-0
- P1>AnswerDecision:SOR_167

## EXPECT
P1HANDCOUNT:0
P1DECKCOUNT:6

---

# Search_NonForceUnit_IsNotALegalPick
#// A unit WITHOUT the Force trait in the top 5 is not a legal pick either (the other half of "Force unit").
## GIVEN
CommonSetup: ggw/rrk/{myResources:3;handCardIds:SKY_107}
P1OnlyActions: true
WithP1Discard: SOR_061
WithP1Deck: [SOR_095 SOR_095 SOR_095 SOR_095 SOR_095 SOR_095]

## WHEN
- P1>PlayHand:0
- P1>AnswerDecision:myDiscard-0
- P1>AnswerDecision:SOR_095

## EXPECT
P1HANDCOUNT:0
P1DECKCOUNT:6

---

# Search_NoForceUnitInTop5_CanChooseNone_DeckKeepsAllCards
## GIVEN
CommonSetup: ggw/rrk/{myResources:3;handCardIds:SKY_107}
P1OnlyActions: true
WithP1Discard: SOR_061
WithP1Deck: [SOR_095 SOR_095 SOR_095 SOR_095 SOR_095 SOR_095]

## WHEN
- P1>PlayHand:0
- P1>AnswerDecision:myDiscard-0
- P1>AnswerDecision:

## EXPECT
P1HANDCOUNT:0
P1DECKCOUNT:6
P1PURGEDCOUNT:1
P1NODECISION

---

# Search_ShortDeck_FewerThanFiveCards_StillSearches
#// Deck of 2 cards: the search looks at what exists and the Force unit among them is found.
## GIVEN
CommonSetup: ggw/rrk/{myResources:3;handCardIds:SKY_107}
P1OnlyActions: true
WithP1Discard: SOR_061
WithP1Deck: [SOR_095 SOR_061]

## WHEN
- P1>PlayHand:0
- P1>AnswerDecision:myDiscard-0
- P1>AnswerDecision:SOR_061

## EXPECT
P1HANDCOUNT:1
P1HANDCARD:0:SOR_061
P1DECKCOUNT:1

---

# Search_EmptyDeck_NoSearchNoDecision_ButTheCardIsStillPurged
## GIVEN
CommonSetup: ggw/rrk/{myResources:3;handCardIds:SKY_107}
P1OnlyActions: true
WithP1Discard: SOR_061

## WHEN
- P1>PlayHand:0
- P1>AnswerDecision:myDiscard-0

## EXPECT
P1PURGEDCOUNT:1
P1HANDCOUNT:0
P1DECKCOUNT:0
P1NODECISION

---

# WhenPlayed_ReqBoundary_InheritPick_ThenSearch
#// Same as the happy path with a request boundary between the inherit pick and the search answer — the pending search must survive.
## GIVEN
CommonSetup: ggw/rrk/{myResources:3;handCardIds:SKY_107}
P1OnlyActions: true
WithP1Discard: SOR_061
WithP1Deck: [SOR_095 SOR_095 SOR_061 SOR_095 SOR_095 SOR_095 SOR_095]

## WHEN
- P1>PlayHand:0
- P1>AnswerDecision:myDiscard-0
- P1>SimulateRequestBoundary
- P1>AnswerDecision:SOR_061

## EXPECT
P1PURGEDUNIT:0:CARDID:SOR_061
P1HANDCOUNT:1
P1HANDCARD:0:SOR_061
P1DECKCOUNT:6

---

# WhenPlayed_TurnPasses_AfterTheWholeAbility
#// The ability must close the action exactly once (alternating turn, no P1OnlyActions: TURNPLAYER is observable).
## GIVEN
CommonSetup: ggw/rrk/{myResources:3;handCardIds:SKY_107}
WithActivePlayer: 1
WithP1Discard: SOR_061
WithP1Deck: [SOR_095 SOR_061 SOR_095 SOR_095 SOR_095 SOR_095]

## WHEN
- P1>PlayHand:0
- P1>AnswerDecision:myDiscard-0
- P1>AnswerDecision:SOR_061

## EXPECT
P1HANDCOUNT:1
TURNPLAYER:2
NOEXTRAACTION
