# EnemyDefeatedByTrudgen_GivesExp
#// COVERAGE: offer=EnemyDefeated_OfferIsAllFriendlyUnits (exact pool, both arenas) · decline=N/A (structural: "Give an Experience token" is mandatory — no "may")
#//           negative=FriendlyDefeated_NoTrigger + FriendlyOwnedByOpponent_NoTrigger (control, judged at defeat) + TeamSuns_TeammatesUnitDefeated_NoTrigger
#//           dispatch=combat (here) + EnemyWithPilotDefeated_TriggersOnce (an event defeat, the pilot leaves with its host) + TrudgenTradesWithTheEnemy_StillGivesExperience (simultaneous batch)
#//           quantity=TrudgenAndGideon_EachGivesExperience (one trigger per observer) · reqboundary=Boundary_RecipientPickSurvivesARequestBoundary
#//           modes=2P + TeamSuns_EnemyDefeated_PoolIncludesTeammate ("friendly"/"enemy") + FFA_FarSeatEnemyDefeated_Triggers
#// SKY_097 Trudgen (Ground 3/4, cost 3, Command+Villainy, unique, First Order) — "When an enemy unit is defeated: Give an Experience token to a friendly unit."
#// Same text as SOR_036 Gideon Hask. Trudgen attacks P2's 3/1; the enemy dies, the Experience auto-lands on the only friendly unit (himself) → 4/5 with 3 damage.

## GIVEN
CommonSetup: bbk/grk
P1OnlyActions: true
WithP1GroundArena: SKY_097:1:0
WithP2GroundArena: SOR_128:1:0

## WHEN
- P1>AttackGroundArena:0:0

## EXPECT
P2GROUNDARENACOUNT:0
P1GROUNDARENAUNIT:0:POWER:4
P1GROUNDARENAUNIT:0:HP:5
P1GROUNDARENAUNIT:0:DAMAGE:3
P1GROUNDARENAUNIT:0:UPGRADECOUNT:1

---

# EnemyDefeated_OfferIsAllFriendlyUnits
#// The Experience recipient pool is EVERY friendly unit in both arenas and nothing else: Trudgen himself, the ground SOR_046 and the SPACE-arena SOR_178 (N+1). Left pending.

## GIVEN
CommonSetup: bbk/grk
P1OnlyActions: true
WithP1GroundArena: SKY_097:1:0
WithP1GroundArena: SOR_046:1:0
WithP1SpaceArena: SOR_178:1:0
WithP2GroundArena: SOR_128:1:0

## WHEN
- P1>AttackGroundArena:0:0

## EXPECT
P2GROUNDARENACOUNT:0
P1HASDECISION
P1SELECTABLEEXACT:myGroundArena-0&myGroundArena-1&mySpaceArena-0

---

# FriendlyDefeated_NoTrigger
#// A FRIENDLY unit being defeated does not trigger him: P1's own SOR_128 attacks P2's Wampa (4/5) and dies. No Experience, no decision.

## GIVEN
CommonSetup: bbk/grk
P1OnlyActions: true
WithP1GroundArena: SKY_097:1:0
WithP1GroundArena: SOR_128:1:0
WithP2GroundArena: SOR_164:1:0

## WHEN
- P1>AttackGroundArena:1:0

## EXPECT
P1GROUNDARENACOUNT:1
P2GROUNDARENAUNIT:0:DAMAGE:3
P1GROUNDARENAUNIT:0:UPGRADECOUNT:0
P1NODECISION

---

# FriendlyOwnedByOpponent_NoTrigger
#// "Enemy" is judged by CONTROL at the defeat, not ownership: P1 controls a Battlefield Marine OWNED by P2; it attacks P2's Wampa and dies — friendly to Trudgen's controller, so no trigger.

## GIVEN
CommonSetup: bbk/grk
P1OnlyActions: true
WithP1GroundArena: SKY_097:1:0
WithP1GroundArenaControlled: SOR_095:2
WithP2GroundArena: SOR_164:1:0

## WHEN
- P1>AttackGroundArena:1:0

## EXPECT
P1GROUNDARENACOUNT:1
P1GROUNDARENAUNIT:0:CARDID:SKY_097
P1GROUNDARENAUNIT:0:UPGRADECOUNT:0
P2DISCARDUNIT:0:CARDID:SOR_095
P1NODECISION

---

# EnemyWithPilotDefeated_TriggersOnce
#// An event defeat (not combat): P1's Vanquish defeats P2's piloted Cartel Spacer. The pilot card leaving with its host is not a second defeat — exactly ONE prompt, the Experience lands on Trudgen, none pending after.

## GIVEN
CommonSetup: bbk/grk/{myResources:5;handCardIds:SOR_078}
P1OnlyActions: true
WithP1GroundArena: SKY_097:1:0
WithP1GroundArena: SOR_046:1:0
WithP2SpaceArena: SOR_178:1:0
WithP2SpaceArenaPilot: 0:JTL_108

## WHEN
- P1>PlayHand:0
- P1>AnswerDecision:theirSpaceArena-0
- P1>AnswerDecision:myGroundArena-0

## EXPECT
P2SPACEARENACOUNT:0
P1GROUNDARENAUNIT:0:UPGRADECOUNT:1
P1GROUNDARENAUNIT:1:UPGRADECOUNT:0
P1NODECISION

---

# TrudgenTradesWithTheEnemy_StillGivesExperience
#// Simultaneous removal: the condition reads the pre-defeat state, so a Trudgen who dies in the very combat that defeats the enemy still reacts. Trudgen (3/4) attacks P2's Admiral Ozzel (4/3): both die; Trudgen's Experience goes to the only survivor, SOR_046. (Ozzel's own When Defeated also exhausts that lone survivor.)

## GIVEN
CommonSetup: bbk/grk
P1OnlyActions: true
WithP1GroundArena: SKY_097:1:0
WithP1GroundArena: SOR_046:1:0
WithP2GroundArena: SKY_195:1:0

## WHEN
- P1>AttackGroundArena:0:0

## EXPECT
P1GROUNDARENACOUNT:1
P1GROUNDARENAUNIT:0:CARDID:SOR_046
P1GROUNDARENAUNIT:0:UPGRADECOUNT:1
P1NODECISION

---

# TrudgenAndGideon_EachGivesExperience
#// Quantity: one trigger PER observer in play (two Trudgens would trip the Uniqueness rule, so the second observer is SOR_036 Gideon Hask, same text). Trudgen defeats P2's 3/1: TWO Experience prompts, both answered onto SOR_046 (3/7 → 5/9).

## GIVEN
CommonSetup: bbk/grk
P1OnlyActions: true
WithP1GroundArena: SKY_097:1:0
WithP1GroundArena: SOR_046:1:0
WithP1GroundArena: SOR_036:1:0
WithP2GroundArena: SOR_128:1:0

## WHEN
- P1>AttackGroundArena:0:0
- P1>AnswerDecision:myGroundArena-1
- P1>AnswerDecision:myGroundArena-1

## EXPECT
P2GROUNDARENACOUNT:0
P1GROUNDARENAUNIT:1:UPGRADECOUNT:2
P1GROUNDARENAUNIT:1:POWER:5
P1NODECISION

---

# Boundary_RecipientPickSurvivesARequestBoundary
#// A fresh process between the defeat and the answer still gives the Experience to exactly the chosen unit (SOR_046), not Trudgen.

## GIVEN
CommonSetup: bbk/grk
P1OnlyActions: true
WithP1GroundArena: SKY_097:1:0
WithP1GroundArena: SOR_046:1:0
WithP2GroundArena: SOR_128:1:0

## WHEN
- P1>AttackGroundArena:0:0
- P1>SimulateRequestBoundary
- P1>AnswerDecision:myGroundArena-1

## EXPECT
P1GROUNDARENAUNIT:1:UPGRADECOUNT:1
P1GROUNDARENAUNIT:0:UPGRADECOUNT:0

---

# TeamSuns_TeammatesUnitDefeated_NoTrigger
#// "Enemy": in Team Suns seat 3 is P1's TEAMMATE. P1 Vanquishes P3's SOR_095 — a friendly unit to Trudgen, so no trigger and no prompt.

## GIVEN
CommonSetup: bbk/grk/{myResources:5;handCardIds:SOR_078}
SkipPreGame: true
WithTeams: true
WithP3Base: SOR_021:0
WithP4Base: SOR_021:0
WithInitiativePlayer: 1
WithInitiativeClaimed: true
WithActivePlayer: 1
WithP1GroundArena: SKY_097:1:0
WithP2GroundArena: SOR_128:1:0
WithP3GroundArena: SOR_095:1:0

## WHEN
- P1>PlayHand:0
- P1>AnswerDecision:p3GroundArena-0

## EXPECT
SEATCOUNT:4
P1GROUNDARENAUNIT:0:UPGRADECOUNT:0
P1NODECISION

---

# TeamSuns_EnemyDefeated_PoolIncludesTeammate
#// Team Suns "friendly" includes the teammate's units: Trudgen defeats seat 2's SOR_128 and the Experience pool is Trudgen AND P3's SOR_095 (not the opposing seat 4's unit).

## GIVEN
CommonSetup: bbk/grk
SkipPreGame: true
WithTeams: true
WithP3Base: SOR_021:0
WithP4Base: SOR_021:0
WithInitiativePlayer: 1
WithInitiativeClaimed: true
WithActivePlayer: 1
WithP1GroundArena: SKY_097:1:0
WithP2GroundArena: SOR_128:1:0
WithP3GroundArena: SOR_095:1:0
WithP4GroundArena: SOR_063:1:0

## WHEN
- P1>AttackGroundArena:0:p2GroundArena-0

## EXPECT
SEATCOUNT:4
P1SELECTABLEEXACT:myGroundArena-0&p3GroundArena-0

---

# FFA_FarSeatEnemyDefeated_Triggers
#// Every-player-for-themselves: seat 4's unit is an enemy too. Trudgen's attack on seat 4's SOR_128 defeats it and he reacts (the Experience auto-lands on his own lone unit).

## GIVEN
CommonSetup: bbk/grk
SkipPreGame: true
WithSeatOrder: 1234
WithLiveSeats: 1234
WithP3Base: SOR_021:0
WithP4Base: SOR_021:0
WithInitiativePlayer: 1
WithInitiativeClaimed: true
WithActivePlayer: 1
WithP1GroundArena: SKY_097:1:0
WithP4GroundArena: SOR_128:1:0

## WHEN
- P1>AttackGroundArena:0:p4GroundArena-0

## EXPECT
SEATCOUNT:4
P4GROUNDARENACOUNT:0
P1GROUNDARENAUNIT:0:UPGRADECOUNT:1

---

# TeamSuns_ExperienceLandsOnTheTeammatesUnit
#// The frame hazard (a `p3GroundArena-0` mzID used to mean an opponent's card): answering the teammate's unit as the Experience recipient puts the token ON seat 3's unit, not Trudgen and not an opponent.

## GIVEN
CommonSetup: bbk/grk
SkipPreGame: true
WithTeams: true
WithP3Base: SOR_021:0
WithP4Base: SOR_021:0
WithInitiativePlayer: 1
WithInitiativeClaimed: true
WithActivePlayer: 1
WithP1GroundArena: SKY_097:1:0
WithP2GroundArena: SOR_128:1:0
WithP3GroundArena: SOR_095:1:0
WithP4GroundArena: SOR_063:1:0

## WHEN
- P1>AttackGroundArena:0:p2GroundArena-0
- P1>AnswerDecision:p3GroundArena-0

## EXPECT
SEATCOUNT:4
P3GROUNDARENAUNIT:0:UPGRADECOUNT:1
P1GROUNDARENAUNIT:0:UPGRADECOUNT:0
P4GROUNDARENAUNIT:0:UPGRADECOUNT:0
