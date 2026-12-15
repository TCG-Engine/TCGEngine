# DeployAsPilot_ShieldDifferentArena
#// JTL_003 Lando Calrissian (leader) — "When deployed as an upgrade: You may give a Shield token to a
#// unit in a different arena." Lando deploys as a Pilot onto a space Vehicle (SOR_237), then shields a
#// unit in the GROUND arena (the only other-arena unit, SOR_095).

## GIVEN
CommonSetup: bbw/bbk/{
  myLeader:JTL_003;
  myBase:SOR_021;
  theirBase:SOR_021
}
SkipPreGame: true
P1OnlyActions: true
WithP1Resources: 7
WithP1SpaceArena: SOR_237:1:0
WithP1GroundArena: SOR_095:1:0

## WHEN
- P1>DeployLeader
- P1>AnswerDecision:Pilot
- P1>AnswerDecision:myGroundArena-0

## EXPECT
P1LEADER:DEPLOYED
P1GROUNDARENAUNIT:0:CARDID:SOR_095
P1GROUNDARENAUNIT:0:SHIELDCOUNT:1

---

# LeaderAction_NoGroundUnit_NoShield
#// JTL_003 Lando Calrissian (leader) — the Shield rider requires controlling BOTH a ground and a space
#// unit after the play. Here P1 controls no units, then plays a space unit (SOR_237); it controls a
#// space unit but no ground unit, so no Shield is granted. Proves the conjunctive condition.

## GIVEN
CommonSetup: bbw/bbk/{
  myLeader:JTL_003;
  myBase:JTL_019;
  theirBase:SOR_021
}
SkipPreGame: true
P1OnlyActions: true
WithP1Hand: SOR_237
WithP1Resources: 3

## WHEN
- P1>UseLeaderAbility
- P1>AnswerDecision:myHand-0

## EXPECT
P1SPACEARENACOUNT:1
P1SPACEARENAUNIT:0:CARDID:SOR_237
P1SPACEARENAUNIT:0:SHIELDCOUNT:0
P1RESAVAILABLE:0
P1LEADER:EXHAUSTED
P1NODECISION

---

# LeaderAction_NoResource_NoOp
#// JTL_003 Lando Calrissian (leader) — the action costs 1 resource. With 0 ready resources the cost
#// can't be paid, so the action never starts: Lando stays READY (action not spent), the hand unit is
#// not played, and no decision is pending. Unaffordable-cost guard.

## GIVEN
CommonSetup: bbw/bbk/{
  myLeader:JTL_003;
  myBase:JTL_019;
  theirBase:SOR_021
}
SkipPreGame: true
P1OnlyActions: true
WithP1Hand: SOR_237
WithP1Resources: 0

## WHEN
- P1>UseLeaderAbility

## EXPECT
P1LEADER:READY
P1NODECISION
P1HANDCOUNT:1
P1SPACEARENACOUNT:0

---

# LeaderAction_PlaysUnit_GivesShield
#// JTL_003 Lando Calrissian (leader) — Action [1 resource, Exhaust]: Play a unit from your hand (paying
#// its cost). If you do and you control a ground unit and a space unit, give a Shield token to a unit.
#// P1 already controls a ground unit (SOR_095). It pays 1 (leader) + 2 (SOR_237 Alliance X-Wing, Heroism
#// covered by Lando) = 3 → 0. Now controlling ground + space, it gives a Shield to the X-Wing.

## GIVEN
CommonSetup: bbw/bbk/{
  myLeader:JTL_003;
  myBase:JTL_019;
  theirBase:SOR_021
}
SkipPreGame: true
P1OnlyActions: true
WithP1GroundArena: SOR_095:1:0
WithP1Hand: SOR_237
WithP1Resources: 3

## WHEN
- P1>UseLeaderAbility
- P1>AnswerDecision:myHand-0
- P1>AnswerDecision:mySpaceArena-0

## EXPECT
P1SPACEARENACOUNT:1
P1SPACEARENAUNIT:0:CARDID:SOR_237
P1SPACEARENAUNIT:0:SHIELDCOUNT:1
P1RESAVAILABLE:0
P1HANDCOUNT:0
P1LEADER:EXHAUSTED

---

# LeaderAction_SoftPass_DeclinePlay
#// JTL_003 Lando Calrissian (leader) — "Play a unit from your hand" is OPTIONAL: the player may decline
#// (a soft pass), so even with an affordable unit in hand nothing is played. The action still costs 1
#// resource + exhausts Lando (already paid when the action started), and the hand is untouched. Ports the
#// reference "can be used as a soft pass by choosing nothing (hand is hidden information)".

## GIVEN
CommonSetup: bbw/bbk/{
  myLeader:JTL_003;
  myBase:JTL_019;
  theirBase:SOR_021
}
SkipPreGame: true
P1OnlyActions: true
WithP1Hand: SOR_237
WithP1Resources: 3

## WHEN
- P1>UseLeaderAbility
- P1>AnswerDecision:PASS

## EXPECT
P1SPACEARENACOUNT:0
P1HANDCOUNT:1
P1RESAVAILABLE:2
P1LEADER:EXHAUSTED
P1NODECISION

---

# ControlChange_StolenSpaceUnitSatisfiesArenaGate
#// JTL_003 Lando Calrissian (leader) — Action [1 resource, Exhaust]: "Play a unit from your hand
#// (paying its cost). If you do and YOU CONTROL a ground unit and a space unit, give a Shield token to
#// a unit." Control-change axis: the arena gate is CONTROL-based, not ownership-based. P1 owns no space
#// unit at any point — it takes control of P2's SOR_237 Alliance X-Wing with SOR_224 Change of Heart,
#// then plays SOR_063 (cost 3, Vigilance — covered by Lando) as its ground unit. The gate must count the
#// STOLEN X-Wing as "a space unit you control", so the Shield is granted. Mirror of the existing
#// LeaderAction_NoGroundUnit_NoShield negative: there the gate fails, here only the control change
#// makes it pass. Both sides asserted — P1 controls the X-Wing, P2's space arena is empty, and P2's
#// remaining unit gets no Shield.
#// Resources: 11 − 6 (Change of Heart, Cunning covered by the Cunning base) − 1 (Lando action)
#// − 3 (SOR_063) = 1.

## GIVEN
CommonSetup: ybw/ggk/{
  myLeader:JTL_003
}
SkipPreGame: true
WithP2SpaceArena: SOR_237:1:0
WithP2GroundArena: SOR_108:1:0
WithP1Hand: SOR_224
WithP1Hand: SOR_063
WithP1Resources: 11

## WHEN
- P1>PlayHand:0
- P1>AnswerDecision:theirSpaceArena-0
- P2>Pass
- P1>UseLeaderAbility
- P1>AnswerDecision:myHand-0
- P1>AnswerDecision:myGroundArena-0

## EXPECT
P1SPACEARENACOUNT:1
P1SPACEARENAUNIT:0:CARDID:SOR_237
P2SPACEARENACOUNT:0
P1GROUNDARENACOUNT:1
P1GROUNDARENAUNIT:0:CARDID:SOR_063
P1GROUNDARENAUNIT:0:SHIELDCOUNT:1
P2GROUNDARENAUNIT:0:SHIELDCOUNT:0
P1RESAVAILABLE:1
P1HANDCOUNT:0
P1LEADER:EXHAUSTED

---

# LeaderAction_SoftPass_StillClosesTheAction
#// ⚠ REGRESSION GUARD, live bug 2026-08-27 — and a lesson about the section right above it.
#//
#// LeaderAction_SoftPass_DeclinePlay already answers "PASS" and was already green, because it sets
#// `P1OnlyActions: true` — which makes TURNPLAYER UNOBSERVABLE. The bug lived entirely in the turn swap.
#//
#// JTL_003#0's decline branch calls SWUAfterAction(), i.e. the continuation is what CLOSES THE ACTION.
#// It was queued through SWUQueueMayChooseTarget with the old dontSkipOnPass default of 0, so a "PASS"
#// answer went sticky and ExecuteStaticMethods skipped it: Lando was exhausted, the resource was spent,
#// and P1 STILL HELD THE TURN — a free extra action. Measured: TURNPLAYER stayed 1.
#//
#// ⚠ Every real client decline is a "PASS": all three client decline paths (keyboard, inline board Pass
#// button, MZChoose popup Pass button) submit the literal "PASS" and NONE submits '-'. So this was the
#// path players actually took, not an edge case.
#//
#// This section deliberately omits P1OnlyActions so the turn swap is visible. Do not add it back.

## GIVEN
CommonSetup: gyw/bbk/{myLeader:JTL_003;myResources:5;handCardIds:SOR_095}
WithActivePlayer: 1

## WHEN
- P1>UseLeaderAbility
- P1>AnswerDecision:PASS

## EXPECT
TURNPLAYER:2
P1GROUNDARENACOUNT:0
P1HANDCOUNT:1
P1NODECISION

---

# LeaderAction_SoftPass_DashDecline_ClosesTheActionToo
#// The `-` twin of the section above — the two declines must stay indistinguishable in outcome. `-` was
#// always fine (it is not sticky), so this one is the CONTROL: if it ever goes red the harness itself
#// changed, and if the PASS twin alone goes red the DontSkipOnPass class has regressed.

## GIVEN
CommonSetup: gyw/bbk/{myLeader:JTL_003;myResources:5;handCardIds:SOR_095}
WithActivePlayer: 1

## WHEN
- P1>UseLeaderAbility
- P1>AnswerDecision:-

## EXPECT
TURNPLAYER:2
P1GROUNDARENACOUNT:0
P1HANDCOUNT:1
P1NODECISION

---

# DeployAsPilot_AttachedUnitGainsSentinel
#// JTL_003 Lando Calrissian (leader) — the Pilot side reads "Sentinel / Attached unit is a leader unit. /
#// Attached unit gains Sentinel." Deployed as an upgrade onto a space Vehicle, the vehicle has Sentinel
#// (Petranaki P-52, game 12164: Lando on Jendirian Valley did not give it Sentinel). The next section is
#// the control: the same Vehicle with no Lando has none, so this assertion cannot pass by accident.

## GIVEN
CommonSetup: bbw/bbk/{
  myLeader:JTL_003;
  myBase:SOR_021;
  theirBase:SOR_021
}
SkipPreGame: true
P1OnlyActions: true
WithP1Resources: 7
WithP1SpaceArena: SOR_237:1:0

## WHEN
- P1>DeployLeader
- P1>AnswerDecision:Pilot

## EXPECT
P1LEADER:DEPLOYED
P1SPACEARENAUNIT:0:HASKEYWORD:Sentinel

---

# DeployAsPilot_Control_VehicleWithoutLandoHasNoSentinel
#// CONTROL for the section above: the same Vehicle, Lando not deployed — no Sentinel.

## GIVEN
CommonSetup: bbw/bbk/{
  myLeader:JTL_003;
  myBase:SOR_021;
  theirBase:SOR_021
}
SkipPreGame: true
P1OnlyActions: true
WithP1Resources: 7
WithP1SpaceArena: SOR_237:1:0

## EXPECT
P1SPACEARENAUNIT:0:NOTKEYWORD:Sentinel
