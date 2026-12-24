# Mothma_PoolExhausted
#// Bug report P-75 (game 15854): "extra action after mon mothma sec action".
#// SEC_103 Mon Mothma, SHD_145 Headhunting and TS26_59 Brothers attack in a loop. Once one of those attacks had
#// resolved, ending the loop (decline, or nothing left to attack with) never closed the action, so the same
#// player kept the turn. None of these sections may use P1OnlyActions: it makes TURNPLAYER unobservable.

## GIVEN
CommonSetup: ggw/grk/{myResources:7;handCardIds:SEC_103}
WithP1GroundArena: SOR_046:1:0
WithP2GroundArena: SOR_128:1:0
WithP2GroundArena: LAW_180:1:0
WithP2Hand: [SOR_095]

## WHEN
- P1>PlayHand:0
- P1>AnswerDecision:myGroundArena-0
- P1>AnswerDecision:theirGroundArena-0

## EXPECT
TURNPLAYER:2
NOEXTRAACTION

---

# Mothma_AttackThenDecline
## GIVEN
CommonSetup: ggw/grk/{myResources:7;handCardIds:SEC_103}
WithP1GroundArena: SOR_046:1:0
WithP1GroundArena: SOR_046:1:0
WithP2GroundArena: SOR_128:1:0
WithP2GroundArena: LAW_180:1:0
WithP2Hand: [SOR_095]

## WHEN
- P1>PlayHand:0
- P1>AnswerDecision:myGroundArena-0
- P1>AnswerDecision:theirGroundArena-0
- P1>AnswerDecision:-

## EXPECT
TURNPLAYER:2
NOEXTRAACTION

---

# HH_NoAttack
## GIVEN
CommonSetup: rrk/rrk
WithP1Resources: 6
WithP1Hand: SHD_145
WithP1GroundArena: SOR_046:1:0
WithP1GroundArena: SOR_046:1:0
WithP2GroundArena: SOR_128:1:0
WithP2GroundArena: LAW_180:1:0
WithP2Hand: [SOR_095]

## WHEN
- P1>PlayHand:0
- P1>AnswerDecision:-

## EXPECT
TURNPLAYER:2
NOEXTRAACTION

---

# HH_PoolExhausted
## GIVEN
CommonSetup: rrk/rrk
WithP1Resources: 6
WithP1Hand: SHD_145
WithP1GroundArena: SOR_046:1:0
WithP2GroundArena: SOR_128:1:0
WithP2GroundArena: LAW_180:1:0
WithP2Hand: [SOR_095]

## WHEN
- P1>PlayHand:0
- P1>AnswerDecision:myGroundArena-0
- P1>AnswerDecision:theirGroundArena-0

## EXPECT
TURNPLAYER:2
NOEXTRAACTION

---

# HH_AttackThenDecline
## GIVEN
CommonSetup: rrk/rrk
WithP1Resources: 6
WithP1Hand: SHD_145
WithP1GroundArena: SOR_046:1:0
WithP1GroundArena: SOR_046:1:0
WithP2GroundArena: SOR_128:1:0
WithP2GroundArena: LAW_180:1:0
WithP2Hand: [SOR_095]

## WHEN
- P1>PlayHand:0
- P1>AnswerDecision:myGroundArena-0
- P1>AnswerDecision:theirGroundArena-0
- P1>AnswerDecision:-

## EXPECT
TURNPLAYER:2
NOEXTRAACTION

---

# Bro_NoAttack
## GIVEN
CommonSetup: ggk/rrk/{myResources:3;handCardIds:TS26_59}
WithP1GroundArena: [SOR_242:1:0 SOR_230:1:0]
WithP2GroundArena: LAW_124:1:0
WithP2GroundArena: LAW_180:1:0
WithP2Hand: [SOR_095]

## WHEN
- P1>PlayHand:0
- P1>AnswerDecision:-

## EXPECT
TURNPLAYER:2
NOEXTRAACTION

---

# Bro_AttackThenDecline
## GIVEN
CommonSetup: ggk/rrk/{myResources:3;handCardIds:TS26_59}
WithP1GroundArena: [SOR_242:1:0 SOR_230:1:0]
WithP2GroundArena: LAW_124:1:0
WithP2GroundArena: LAW_180:1:0
WithP2Hand: [SOR_095]

## WHEN
- P1>PlayHand:0
- P1>AnswerDecision:myGroundArena-0
- P1>AnswerDecision:theirGroundArena-0
- P1>AnswerDecision:-

## EXPECT
TURNPLAYER:2
NOEXTRAACTION

---

# Bro_TwoAttacks
## GIVEN
CommonSetup: ggk/rrk/{myResources:3;handCardIds:TS26_59}
WithP1GroundArena: [SOR_242:1:0 SOR_230:1:0]
WithP2GroundArena: LAW_124:1:0
WithP2GroundArena: LAW_180:1:0
WithP2Hand: [SOR_095]

## WHEN
- P1>PlayHand:0
- P1>AnswerDecision:myGroundArena-0
- P1>AnswerDecision:theirGroundArena-0
- P1>AnswerDecision:myGroundArena-1
- P1>AnswerDecision:theirGroundArena-0

## EXPECT
TURNPLAYER:2
NOEXTRAACTION
