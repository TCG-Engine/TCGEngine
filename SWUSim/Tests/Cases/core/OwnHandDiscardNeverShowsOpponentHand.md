# BattleFury_OneCardInHand_DiscardsWithoutShowingTheOpponentsHand
#// COVERAGE: offer=BattleFury_TwoCardsInHand_PickerIsOwnHandOnly · decline=N/A (mandatory "discard a card", no "may") · boundary=0/1/2 cards in hand (the three sections here)
#//           control=N/A (own-hand discard reads only the controller's hand; control-change is guarded by lof/BattleFury.md::ControlChange_NewControllerDiscards)
#//           reqboundary=N/A (no state written across the decision) · modes=2P only (own hand, no player reference)
#// Bug report (Discord, 2026-12-18): "whenever I use [Battle Fury] on a unit and attack with it, it shows me the cards in the hand of the opponent."
#// SWUOfferDiscard queued the "Opponent's hand" look-at popup whenever the discard auto-resolved (≤1 legal card) — a presentation meant ONLY for
#// "look at an opponent's hand and discard" effects (from='opp'). An own-hand discard ('from' => 'own') must never queue it, and must not
#// record the opponent's hand as seen either. Fixtures: LOF_139 Battle Fury on SOR_095; the OPPONENT holds two cards so a leak is visible.

## GIVEN
CommonSetup: rrk/ggw/{handCardIds:SOR_046;theirhandCardIds:SOR_095,SOR_046}
P1OnlyActions: true
WithP1GroundArena: SOR_095:1:0
WithP1GroundArenaUpgrade: 0:LOF_139

## WHEN
- P1>AttackGroundArena:0:BASE

## EXPECT
P1HANDCOUNT:0
P1NODECISION
P2HANDCOUNT:2

---

# BattleFury_EmptyHand_StillNoOpponentHandPopup
#// 0 legal cards also takes the auto-resolve path: nothing to discard, and still no look at the opponent's hand.
## GIVEN
CommonSetup: rrk/ggw/{theirhandCardIds:SOR_095,SOR_046}
P1OnlyActions: true
WithP1GroundArena: SOR_095:1:0
WithP1GroundArenaUpgrade: 0:LOF_139

## WHEN
- P1>AttackGroundArena:0:BASE

## EXPECT
P1HANDCOUNT:0
P1NODECISION

---

# BattleFury_TwoCardsInHand_PickerOffersOnlyMyHand
#// With 2 cards the player picks: the pool is exactly their own hand (never the opponent's), and answering discards that card.
## GIVEN
CommonSetup: rrk/ggw/{handCardIds:SOR_046,SOR_128;theirhandCardIds:SOR_095,SOR_046}
P1OnlyActions: true
WithP1GroundArena: SOR_095:1:0
WithP1GroundArenaUpgrade: 0:LOF_139

## WHEN
- P1>AttackGroundArena:0:BASE

## EXPECT
P1SELECTABLEEXACT:myHand-0&myHand-1

---

# BattleFury_TwoCardsInHand_AnsweringDiscardsThatCardAndShowsNothingElse
## GIVEN
CommonSetup: rrk/ggw/{handCardIds:SOR_046,SOR_128;theirhandCardIds:SOR_095,SOR_046}
P1OnlyActions: true
WithP1GroundArena: SOR_095:1:0
WithP1GroundArenaUpgrade: 0:LOF_139

## WHEN
- P1>AttackGroundArena:0:BASE
- P1>AnswerDecision:myHand-1

## EXPECT
P1HANDCOUNT:1
P1HANDCARD:0:SOR_046
P1DISCARDCOUNT:1
P1DISCARDUNIT:0:CARDID:SOR_128
P1NODECISION
P2HANDCOUNT:2

---

# FavorableDelegate_WhenDefeated_OneCardInHand_NoOpponentHandPopup
#// The same shared helper serves every own-hand discard: TWI_208's When Defeated (the attacker dies to the 3-power defender).
## GIVEN
CommonSetup: yyw/rrk/{handCardIds:SOR_046;theirhandCardIds:SOR_095,SOR_046}
P1OnlyActions: true
WithP1GroundArena: TWI_208:1:4
WithP2GroundArena: SOR_095:1:0

## WHEN
- P1>AttackGroundArena:0:0

## EXPECT
P1GROUNDARENACOUNT:0
P1HANDCOUNT:0
P1NODECISION
