# OnAttack_NextJediUnitPlayedEntersReady
#// COVERAGE: offer=N/A (structural: nothing is chosen — a flag is armed and the next Jedi play is readied) · decline=N/A (structural: no "you may", the effect is mandatory)
#//           boundary=NonJediKeepsTheCharge_ThenJediReady (the Jedi trait is the only gate) + ConsumedByTheFirstJediOnly (first Jedi vs second Jedi — "the NEXT" one unit)
#//           control=Control_StolenAayla_ArmsTheControllersCharge (owner P2 ≠ controller P1; the charge is the CONTROLLER's, "you play")
#//           duration=ChargeExpiresWithThePhase_NextPhaseJediEntersExhausted + SecondAttackSamePhase_StillOneCharge (re-arming never stacks to two readied units)
#//           reqboundary=Boundary_ChargeSurvivesARequestBoundary · dispatch=hand play (most sections) · own-discard play (Second Chance replay) · Smuggle = N/A (no Jedi unit has Smuggle)
#//           value-class=Jedi LEADER deploy (LeaderDeploy_IsNotAPlay_KeepsTheCharge) · modes=2P only (no player reference beyond "you", no friendly/enemy wording)
#//           stacking=N/A (the armed marker is a flag, not a count; SecondAttack section pins that two armings give one ready unit)
#// SKY_206 Aayla Secura - Let It Guide You (3/3 Ground, Cunning+Heroism, cost 2, unique, Force/Jedi/Republic/Twi'lek) — "On Attack: The next Jedi unit you
#// play this phase enters play ready." P1's seated Aayla attacks the enemy base, then P1 plays LOF_093 Gungi (Jedi, 2/5): it enters READY.

## GIVEN
CommonSetup: bbw/rrk/{myResources:8;handCardIds:LOF_093}
P1OnlyActions: true
WithP1GroundArena: SKY_206:1:0

## WHEN
- P1>AttackGroundArena:0:BASE
- P1>PlayHand:0

## EXPECT
P1GROUNDARENAUNIT:1:CARDID:LOF_093
P1GROUNDARENAUNIT:1:READY
P1NODECISION

---

# Control_NoAttack_JediEntersExhausted
#// The control arm of the section above: with no Aayla attack, the same Gungi enters play EXHAUSTED (CR 8.22.f), so the READY above is Aayla's doing.

## GIVEN
CommonSetup: bbw/rrk/{myResources:8;handCardIds:LOF_093}
P1OnlyActions: true
WithP1GroundArena: SKY_206:1:0

## WHEN
- P1>PlayHand:0

## EXPECT
P1GROUNDARENAUNIT:1:CARDID:LOF_093
P1GROUNDARENAUNIT:1:EXHAUSTED

---

# NonJediKeepsTheCharge_ThenJediReady
#// "The next JEDI unit": a non-Jedi unit does not qualify and does not spend the charge. After Aayla attacks, P1 plays SOR_108 Vanguard Infantry (Trooper
#// → exhausted, charge intact) and then LOF_093 Gungi (Jedi → READY).

## GIVEN
CommonSetup: bbw/rrk/{myResources:8;handCardIds:SOR_108,LOF_093}
P1OnlyActions: true
WithP1GroundArena: SKY_206:1:0

## WHEN
- P1>AttackGroundArena:0:BASE
- P1>PlayHand:0
- P1>PlayHand:0

## EXPECT
P1GROUNDARENAUNIT:1:CARDID:SOR_108
P1GROUNDARENAUNIT:1:EXHAUSTED
P1GROUNDARENAUNIT:2:CARDID:LOF_093
P1GROUNDARENAUNIT:2:READY

---

# ConsumedByTheFirstJediOnly
#// "The NEXT Jedi unit": one unit. The first Gungi enters ready; a second Jedi (LOF_230 Fallen Jedi) played the same phase enters exhausted.

## GIVEN
CommonSetup: bbw/rrk/{myResources:10;handCardIds:LOF_093,LOF_230}
P1OnlyActions: true
WithP1GroundArena: SKY_206:1:0

## WHEN
- P1>AttackGroundArena:0:BASE
- P1>PlayHand:0
- P1>PlayHand:0

## EXPECT
P1GROUNDARENAUNIT:1:CARDID:LOF_093
P1GROUNDARENAUNIT:1:READY
P1GROUNDARENAUNIT:2:CARDID:LOF_230
P1GROUNDARENAUNIT:2:EXHAUSTED

---

# AttackingAUnit_AaylaDies_ChargeRemains
#// On Attack fires on declaring the attack whatever the target, and the armed charge is independent of Aayla: she attacks P2's SOR_046 (3/7) and is
#// defeated by the counter-damage (3 on a 3 HP unit), yet the next Jedi unit P1 plays (LOF_093) still enters READY. A charge tied to Aayla being in play
#// would be gone.

## GIVEN
CommonSetup: bbw/rrk/{myResources:8;handCardIds:LOF_093}
P1OnlyActions: true
WithP1GroundArena: SKY_206:1:0
WithP2GroundArena: SOR_046:1:0

## WHEN
- P1>AttackGroundArena:0:0
- P1>PlayHand:0

## EXPECT
P1GROUNDARENAUNIT:0:CARDID:LOF_093
P1GROUNDARENAUNIT:0:READY
P1GROUNDARENACOUNT:1
P1NODECISION

---

# SecondAttackSamePhase_StillOneCharge
#// Aayla kills P2's Battle Droid token (1/1) and attacks AGAIN the same phase after SHD_182 Bravado readies her, so the On Attack arms twice before any Jedi is
#// played. The marker is a flag, not a count: ONE Jedi (LOF_093) enters ready, and the next one (LOF_230) enters exhausted. A counting charge would ready both.

## GIVEN
CommonSetup: rrw/bbk/{myResources:14;handCardIds:SHD_182,LOF_093,LOF_230}
SkipPreGame: true
P1OnlyActions: true
WithP1GroundArena: SKY_206:1:0
WithP2GroundArena: TWI_T01:1:0

## WHEN
- P1>AttackGroundArena:0:0
- P1>PlayHand:0
- P1>AnswerDecision:myGroundArena-0
- P1>AttackGroundArena:0:BASE
- P1>PlayHand:0
- P1>PlayHand:0

## EXPECT
P1GROUNDARENAUNIT:1:CARDID:LOF_093
P1GROUNDARENAUNIT:1:READY
P1GROUNDARENAUNIT:2:CARDID:LOF_230
P1GROUNDARENAUNIT:2:EXHAUSTED

---

# ChargeExpiresWithThePhase_NextPhaseJediEntersExhausted
#// "This phase": the charge is cleared at the regroup. Aayla attacks, P1 passes into the next action phase WITHOUT playing a Jedi, then plays LOF_093 —
#// it enters EXHAUSTED (the charge expired). Same shape as ASH_248 Neel's OnAttackFlagExpiresNextPhase.

## GIVEN
CommonSetup: bbw/rrk/{myResources:8;handCardIds:LOF_093}
P1OnlyActions: true
WithP1GroundArena: SKY_206:1:0
WithP1Deck: [SOR_095 SOR_095 SOR_095]
WithP2Deck: [SOR_095 SOR_095 SOR_095]

## WHEN
- P1>AttackGroundArena:0:BASE
- P1>Pass
- P2>ResourcePass
- P1>ResourcePass
- P2>Pass
- P1>PlayHand:0

## EXPECT
P1GROUNDARENAUNIT:1:CARDID:LOF_093
P1GROUNDARENAUNIT:1:EXHAUSTED

---

# Boundary_ChargeSurvivesARequestBoundary
#// The charge lives in the gamestate: after Aayla's attack, a fresh process (SimulateRequestBoundary) must still ready the next Jedi (LOF_093).

## GIVEN
CommonSetup: bbw/rrk/{myResources:8;handCardIds:LOF_093}
P1OnlyActions: true
WithP1GroundArena: SKY_206:1:0

## WHEN
- P1>AttackGroundArena:0:BASE
- P1>SimulateRequestBoundary
- P1>PlayHand:0

## EXPECT
P1GROUNDARENAUNIT:1:CARDID:LOF_093
P1GROUNDARENAUNIT:1:READY

---

# Control_StolenAayla_ArmsTheControllersCharge
#// "The next Jedi unit YOU play": P2 owns this Aayla but P1 controls her (she sits in P1's arena under P1's control). When she attacks, the charge is P1's, so
#// P1's Gungi enters READY. A handler keyed on the card's OWNER would arm P2's seat and leave P1's Jedi exhausted.

## GIVEN
CommonSetup: bbw/rrk/{myResources:8;handCardIds:LOF_093}
P1OnlyActions: true
WithP1GroundArenaControlled: SKY_206:2:1

## WHEN
- P1>AttackGroundArena:0:BASE
- P1>PlayHand:0

## EXPECT
P1GROUNDARENAUNIT:1:CARDID:LOF_093
P1GROUNDARENAUNIT:1:READY

---

# AaylaLosesAllAbilities_NoOnAttack_JediEntersExhausted
#// A unit under SOR_138 Force Lightning's "loses all abilities for this phase" has no On Attack: the attack happens but arms nothing, so P1's later Jedi enters
#// exhausted. (Force Lightning on one's own Aayla is a legal fixture: "choose a unit".)

## GIVEN
CommonSetup: bbw/rrk/{myResources:8;handCardIds:LOF_093}
P1OnlyActions: true
WithP1GroundArena: SKY_206:1:0:SOR_138

## WHEN
- P1>AttackGroundArena:0:BASE
- P1>PlayHand:0

## EXPECT
P1GROUNDARENAUNIT:1:CARDID:LOF_093
P1GROUNDARENAUNIT:1:EXHAUSTED

---

# LeaderDeploy_IsNotAPlay_KeepsTheCharge
#// A leader is DEPLOYED, not played: P1's Jedi leader Quinlan Vos (TWI_018, cost 5) deploys and must not spend the armed charge — the next Jedi unit P1
#// PLAYS (LOF_093) still enters READY. (Same shape as Neel's LeaderDeployDoesNotConsumeMatcher.)

## GIVEN
CommonSetup: bbw/rrk/{myResources:14;handCardIds:LOF_093;myLeader:TWI_018}
P1OnlyActions: true
WithP1GroundArena: SKY_206:1:0

## WHEN
- P1>AttackGroundArena:0:BASE
- P1>DeployLeader:0
- P1>PlayHand:0

## EXPECT
P1GROUNDARENAUNIT:2:CARDID:LOF_093
P1GROUNDARENAUNIT:2:READY

---

# OwnDiscardPlay_NextJediReplayedFromDiscardEntersReady
#// Dispatch path: "play" covers every route, not just the hand. P1's Barriss Offee (TWI_042, Jedi 1/1) carries SHD_053 Second Chance; after Aayla's attack P2's
#// SOR_095 kills Barriss, and P1 replays her for free from the discard pile (the TPF permission). She enters READY.

## GIVEN
CommonSetup: grw/grw
WithP1GroundArena: SKY_206:1:0
WithP1GroundArena: TWI_042:1:0
WithP1GroundArenaUpgrade: 1:SHD_053
WithP2GroundArena: SOR_095:1:0

## WHEN
- P1>AttackGroundArena:0:BASE
- P2>AttackGroundArena:0:1
- P1>PlayFromDiscard:1

## EXPECT
P1GROUNDARENAUNIT:1:CARDID:TWI_042
P1GROUNDARENAUNIT:1:READY
