# CloneOfVader_GrantsAmbushToANewUnit
#// Bug report P-74 (game 15846): "clone TWI also copies the abilities of a card". NOT A BUG: a TWI_116 Clone copy
#// takes the card's printed attributes, abilities included (CR 9.2) — so a copy of IC27_067 Darth Vader has Ambush
#// AND its "each other friendly unit gains Ambush". The unit played after it (SOR_046, no Ambush of its own)
#// ambushes the enemy Vader for 3.
## GIVEN
CommonSetup: rrk/bbw/{myResources:20;handCardIds:TWI_116,SOR_046}
P1OnlyActions: true
WithP2GroundArena: IC27_067:1:0

## WHEN
- P1>PlayHand:0
- P1>AnswerDecision:theirGroundArena-0
- P1>AnswerDecision:NO
- P1>PlayHand:0
- P1>AnswerDecision:YES

## EXPECT
P2GROUNDARENAUNIT:0:DAMAGE:3

---

# Control_DeclinedCopy_NoAmbushForTheNewUnit
#// Same board, copy declined: the Clone is a 0/0 and dies, so SOR_046 is offered no Ambush.
## GIVEN
CommonSetup: rrk/bbw/{myResources:20;handCardIds:TWI_116,SOR_046}
P1OnlyActions: true
WithP2GroundArena: IC27_067:1:0

## WHEN
- P1>PlayHand:0
- P1>AnswerDecision:-
- P1>PlayHand:0

## EXPECT
P2GROUNDARENAUNIT:0:DAMAGE:0
P1NODECISION
