# WhenPlayed_InheritJedi_Deals4DamageToAUnit
#// SKY_167 — "When Played: You may inherit Jedi (purge a Jedi card from your discard pile). If you do, deal 4 damage to a unit."
#// The 4 damage may go to ANY unit (here the enemy's 3/7 Consular Security Force).

## GIVEN
CommonSetup: rrw/rrk/{myResources:4;handCardIds:SKY_167}
P1OnlyActions: true
WithP1GroundArena: SOR_095:1:0
WithP1Discard: SOR_049
WithP2GroundArena: SOR_046:1:0

## WHEN
- P1>PlayHand:0
- P1>AnswerDecision:myGroundArena-0
- P1>AnswerDecision:myDiscard-0
- P1>AnswerDecision:theirGroundArena-0

## EXPECT
P1PURGEDUNIT:0:CARDID:SOR_049
P2GROUNDARENAUNIT:0:DAMAGE:4
P1GROUNDARENAUNIT:0:UPGRADE:0:CARDID:SKY_167

---

# WhenPlayed_Decline_NoDamage
## GIVEN
CommonSetup: rrw/rrk/{myResources:4;handCardIds:SKY_167}
P1OnlyActions: true
WithP1GroundArena: SOR_095:1:0
WithP1Discard: SOR_049
WithP2GroundArena: SOR_046:1:0

## WHEN
- P1>PlayHand:0
- P1>AnswerDecision:myGroundArena-0
- P1>AnswerDecision:-

## EXPECT
P1PURGEDCOUNT:0
P2GROUNDARENAUNIT:0:DAMAGE:0
P1GROUNDARENAUNIT:0:UPGRADE:0:CARDID:SKY_167

---

# WhenPlayed_NoJediInDiscard_NoPrompt_StillAttaches
## GIVEN
CommonSetup: rrw/rrk/{myResources:4;handCardIds:SKY_167}
P1OnlyActions: true
WithP1GroundArena: SOR_095:1:0
WithP1Discard: SOR_061
WithP2GroundArena: SOR_046:1:0

## WHEN
- P1>PlayHand:0
- P1>AnswerDecision:myGroundArena-0

## EXPECT
P1NODECISION
P2GROUNDARENAUNIT:0:DAMAGE:0
P1GROUNDARENAUNIT:0:UPGRADE:0:CARDID:SKY_167

---

# Attach_NonVehicleOnly_VehicleNotOffered
#// "Attach to a non-Vehicle unit": with two ground units and an X-Wing in play, only the ground units are offered as hosts.

## GIVEN
CommonSetup: rrw/rrk/{myResources:4;handCardIds:SKY_167}
P1OnlyActions: true
WithP1GroundArena: [SOR_095:1:0 SEC_080:1:0]
WithP1SpaceArena: SOR_237:1:0

## WHEN
- P1>PlayHand:0

## EXPECT
P1SELECTABLEEXACT:myGroundArena-0&myGroundArena-1
