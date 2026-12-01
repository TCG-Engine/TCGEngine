# WhenDefeatedDiscard_TriggersDeployedPadme
#// P-42 (2026-11-29, game 10421, Twin Suns): "J-Type discards doesn't trigger Padmé SEC". J-Type Nubian Starship's
#// When Defeated is "Discard a card from your hand"; SEC_016 Padmé (deployed) — "When you reveal or discard 1 or more
#// cards from your hand: you may deal 1 damage to a unit." Official ruling (10/31/2025): a discard caused by ANY
#// ability still counts as the player discarding. P2's Open Fire (4) defeats P1's J-Type (4 HP); P1 discards a
#// card from hand, and Padmé must then offer her 1 damage.
#// ⚠ P1's When Defeated is a QUEUED TRIGGER on P1's queue: it is drained with `P1>Pass`, never AnswerDecision (which
#// would pop and discard it before it ran).
## GIVEN
CommonSetup: yyw/brk/{myLeader:SEC_016:1:1:1;theirBase:SOR_021}
SkipPreGame: true
WithActivePlayer: 2
WithInitiativePlayer: 2
WithInitiativeClaimed: true
WithP2Resources: 8
WithP1SpaceArena: LOF_194:1:0
WithP1Hand: [SOR_095 SOR_063]
WithP2Hand: SOR_172
WithP2GroundArena: SOR_046:1:0
## WHEN
- P2>PlayHand:0
- P2>AnswerDecision:theirSpaceArena-0
- P1>Pass
- P1>AnswerDecision:myHand-0
- P1>AnswerDecision:theirGroundArena-0
## EXPECT
P1SPACEARENACOUNT:0
P1HANDCOUNT:1
P2GROUNDARENAUNIT:0:DAMAGE:1

---

# WhenDefeatedDiscard_OneCardHand_AutoDiscards_StillTriggersPadme
#// Same, but P1 holds ONE card, so the discard has a single legal target and resolves without a pick. The reaction is
#// tied to the card actually leaving the hand, not to the player having been asked.
## GIVEN
CommonSetup: yyw/brk/{myLeader:SEC_016:1:1:1;theirBase:SOR_021}
SkipPreGame: true
WithActivePlayer: 2
WithInitiativePlayer: 2
WithInitiativeClaimed: true
WithP2Resources: 8
WithP1SpaceArena: LOF_194:1:0
WithP1Hand: SOR_095
WithP2Hand: SOR_172
WithP2GroundArena: SOR_046:1:0
## WHEN
- P2>PlayHand:0
- P2>AnswerDecision:theirSpaceArena-0
- P1>Pass
- P1>AnswerDecision:theirGroundArena-0
## EXPECT
P1HANDCOUNT:0
P2GROUNDARENAUNIT:0:DAMAGE:1

---

# WhenDefeatedDiscard_EmptyHand_NothingDiscarded_NoPadme
#// NEGATIVE control. With no card in hand nothing is discarded, so Padmé has nothing to react to: no offer is pending
#// and the enemy unit is untouched.
## GIVEN
CommonSetup: yyw/brk/{myLeader:SEC_016:1:1:1;theirBase:SOR_021}
SkipPreGame: true
WithActivePlayer: 2
WithInitiativePlayer: 2
WithInitiativeClaimed: true
WithP2Resources: 8
WithP1SpaceArena: LOF_194:1:0
WithP2Hand: SOR_172
WithP2GroundArena: SOR_046:1:0
## WHEN
- P2>PlayHand:0
- P2>AnswerDecision:theirSpaceArena-0
- P1>Pass
## EXPECT
P1NODECISION
P2GROUNDARENAUNIT:0:DAMAGE:0

---

# SiblingCard_FavorableDelegate_DiscardTriggersPadme
#// The same defect family: TWI_208 Favorable Delegate ("When Defeated: Discard a card from your hand") routes through
#// the same SWUOfferDiscard(own) continuation, so it must trigger Padmé too. Delegate (5 HP) starts with 2 damage so
#// Open Fire's 4 finishes it.
## GIVEN
CommonSetup: yyw/brk/{myLeader:SEC_016:1:1:1;theirBase:SOR_021}
SkipPreGame: true
WithActivePlayer: 2
WithInitiativePlayer: 2
WithInitiativeClaimed: true
WithP2Resources: 8
WithP1GroundArena: TWI_208:1:2
WithP1Hand: [SOR_095 SOR_063]
WithP2Hand: SOR_172
WithP2GroundArena: SOR_046:1:0
## WHEN
- P2>PlayHand:0
- P2>AnswerDecision:theirGroundArena-0
- P1>Pass
- P1>AnswerDecision:myHand-0
- P1>AnswerDecision:theirGroundArena-0
## EXPECT
P1HANDCOUNT:1
P2GROUNDARENAUNIT:0:DAMAGE:1

---

# BatchDiscard_ChoiceOfTwo_PadmeOffersOnce_NothingLeftPending
#// GUARD for the fix's other half. The single-card handler now fires Padmé itself, so the batch path ("discard 2",
#// SHD_181 Pillage) must opt out via DISCARD_FROM_OWN_HAND|…|BATCH and queue ONE collective reaction. The older sections
#// in sec/PadmeAmidala_WhatDoYouHaveToHide.md assert only DAMAGE:1 — a second, unanswered prompt leaves that unchanged,
#// so a per-card double trigger passed them. Answering the ONE offer must leave P1 with nothing pending.
## GIVEN
CommonSetup: yyw/brk/{myLeader:SEC_016:1:1:1;theirBase:SOR_021}
SkipPreGame: true
WithActivePlayer: 2
WithInitiativePlayer: 2
WithInitiativeClaimed: true
WithP2Resources: 8
WithP1Hand: [SOR_095 SOR_063 SOR_108]
WithP2Hand: SHD_181
WithP2GroundArena: SOR_046:1:0
## WHEN
- P2>PlayHand:0
- P1>AnswerDecision:myHand-0
- P1>AnswerDecision:myHand-1
- P1>AnswerDecision:theirGroundArena-0
## EXPECT
P1HANDCOUNT:1
P2GROUNDARENAUNIT:0:DAMAGE:1
P1NODECISION
