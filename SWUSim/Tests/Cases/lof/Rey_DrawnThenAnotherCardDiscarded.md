# DrawnByHan_AnotherCardDiscardedAtRandom_ReyStillTriggers
#// Petranaki P-81: IC27_155 Han Solo "search the top 10 cards of your deck for a card and draw it, then discard a random card from your
#// hand." The drawn LOF_148 Rey's trigger waits for the ability to finish (CR 7.6.11), tracked by her POSITION in the hand. The random
#// discard took a card BEFORE her and did not report it, so her position pointed past the end of the hand and the trigger was lost.
#// Five fillers sit before her; the pick is seeded, and P1HANDCARD:4 proves that Rey is still in hand (a filler was discarded).

## GIVEN
CommonSetup: rbw/rrk/{myResources:10}
P1OnlyActions: true
WithP1Hand: [IC27_155 SOR_046 SOR_046 SOR_046 SOR_046 SOR_046]
WithP1Deck: [LOF_148 SOR_128 SOR_128]
WithP2GroundArena: LAW_124:1:0

## WHEN
- P1>PlayHand:0
- P1>AnswerDecision:LOF_148

## EXPECT
P1HANDCOUNT:5
P1HANDCARD:4:LOF_148
P1DISCARDUNIT:0:CARDID:SOR_046
P1DECISIONTOOLTIP:Reveal_LOF_148_to_deal_2_to_a_unit_and_2_to_a_base?

---

# DrawnByHan_ReyHerselfDiscarded_NoTrigger
#// The other half of P-81 ("happened when it was discarded and when it was not"): when the random discard takes REY, she is no longer in
#// hand to be revealed, so there is no prompt. Correct as it was. (She is the only card in hand, so the pick is forced.)

## GIVEN
CommonSetup: rbw/rrk/{myResources:10}
P1OnlyActions: true
WithP1Hand: IC27_155
WithP1Deck: [LOF_148 SOR_128 SOR_128]
WithP2GroundArena: LAW_124:1:0

## WHEN
- P1>PlayHand:0
- P1>AnswerDecision:LOF_148

## EXPECT
P1HANDCOUNT:0
P1DISCARDUNIT:0:CARDID:LOF_148
P2BASEDMG:0
P1NODECISION

---

# ChosenDiscard_CardBeforeRey_SheStillTriggers
#// IBH_074 "Draw 2 cards, then discard a card from your hand." Rey is drawn first, SOR_128 second; P1 discards the SOR_046 in front of
#// them. Everything slides down one, so an unreported discard reads SOR_128 in Rey's old position and drops her trigger.

## GIVEN
CommonSetup: rrk/rrk/{myResources:4}
P1OnlyActions: true
WithP1Hand: [IBH_074 SOR_046]
WithP1Deck: [LOF_148 SOR_128 SOR_128]
WithP2GroundArena: LAW_124:1:0

## WHEN
- P1>PlayHand:0
- P1>AnswerDecision:myHand-1

## EXPECT
P1HANDCOUNT:2
P1HANDCARD:0:LOF_148
P1DECISIONTOOLTIP:Reveal_LOF_148_to_deal_2_to_a_unit_and_2_to_a_base?

---

# ChosenDiscard_TheDrawnRey_AnotherReyInHandDoesNotTrigger
#// The trigger belongs to the DRAWN copy. P1 already holds a Rey, draws SOR_128 and another Rey, and discards the DRAWN one: the Rey left in
#// hand was not drawn, so nothing triggers.

## GIVEN
CommonSetup: rrk/rrk/{myResources:4}
P1OnlyActions: true
WithP1Hand: [IBH_074 LOF_148]
WithP1Deck: [LOF_148 SOR_128 SOR_128]
WithP2GroundArena: LAW_124:1:0

## WHEN
- P1>PlayHand:0
- P1>AnswerDecision:myHand-2

## EXPECT
P1HANDCOUNT:2
P1HANDCARD:0:LOF_148
P1HANDCARD:1:SOR_128
P2BASEDMG:0
P1NODECISION

---

# LothalInsurgent_OpponentDrawsRey_AnotherCardDiscarded_SheTriggers
#// SOR_190: "each opponent draws a card then discards a random card from their hand." The same loss on the OPPONENT's seat: P2 (Aggression)
#// draws Rey behind five fillers and a filler is discarded at random, so P2 may still reveal her.

## GIVEN
CommonSetup: yyw/rrk/{myResources:6}
P1OnlyActions: true
WithP1Hand: [SOR_210 SOR_190]
WithP2Hand: [SOR_046 SOR_046 SOR_046 SOR_046 SOR_046]
WithP2Deck: [LOF_148 SOR_128]

## WHEN
- P1>PlayHand:0
- P1>PlayHand:0

## EXPECT
P2HANDCOUNT:5
P2HANDCARD:4:LOF_148
P2DISCARDUNIT:0:CARDID:SOR_046
P2DECISIONTOOLTIP:Reveal_LOF_148_to_deal_2_to_a_unit_and_2_to_a_base?
