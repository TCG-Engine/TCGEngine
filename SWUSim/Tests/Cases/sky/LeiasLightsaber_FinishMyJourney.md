# Attach_PoolIsNonVehicleUnits_FriendlyOrEnemy
#// COVERAGE: attach=this section (offer asserted N+1: a friendly AND an enemy non-Vehicle are legal; a friendly and an enemy VEHICLE are not) + stats on every host class
#//           condition(true)=LeiaHost_AttackOffered_ShootsFirst / ReyHost_AttackKillsTheDefenderBeforeItHits / LeaderUnitHost_LeiaOrganaLeaderMayAttack / Control_StolenRey_ControllerMayAttack
#//           condition(false)=OtherUnitHost_NoOffer / EnemyHost_NoOffer (a unit you do not control cannot attack for you) / TeamSuns_TeammatesLeia_NoOffer / HostExhausted_NoOffer
#//           decline=Decline_NoAttackHostStaysReady · shoot-first=load-bearing in Leia (2/2 + 2/+1: takes 3 if the defender hits back, dies) + Rey (Wampa kills her only if it shoots)
#//           reqboundary=Boundary_AttackOfferSurvivesARequestBoundary (host carried by UniqueID) · dispatch=an upgrade has ONE When Played path (played from hand) — N/A for tokens/other routes
#//           duration=N/A here: "during this attack" is the engine's SHOOT_FIRST marker (SWU_DUR_ATTACK registry row, covered by the Shoot First / Han Solo sections) · payment=generic upgrade payment, no card-specific cost clause
#// SKY_219 Leia's Lightsaber (Upgrade, cost 2, +2/+1, Cunning+Heroism) — "Attach to a non-Vehicle unit. When Played: If attached unit is Rey or Leia Organa, you may attack with her. During this attack, she deals combat damage before the defending unit."
#// The pool when played: P1's SOR_095 and P2's SOR_046 (both non-Vehicle) — not either Cartel Spacer (a Vehicle).

## GIVEN
CommonSetup: yyw/rrk/{myResources:8;handCardIds:SKY_219}
P1OnlyActions: true
WithP1GroundArena: SOR_095:1:0
WithP1SpaceArena: SOR_178:1:0
WithP2GroundArena: SOR_046:1:0
WithP2SpaceArena: SOR_178:1:0

## WHEN
- P1>PlayHand:0

## EXPECT
P1HASDECISION
P1SELECTABLEEXACT:myGroundArena-0&theirGroundArena-0

---

# LeiaHost_AttackOffered_ShootsFirst
#// P1's Leia Organa (SOR_189, 2/2 ready) takes the saber (→ 4/3) and the "may attack" is accepted: she attacks P2's 3/1 SOR_128. She deals her damage FIRST — the defender dies and deals none — so she is undamaged. (Without shoot-first the 3 counter-damage kills her.)

## GIVEN
CommonSetup: yyw/rrk/{myResources:8;handCardIds:SKY_219}
P1OnlyActions: true
WithP1GroundArena: SOR_189:1:0
WithP1GroundArena: SOR_095:1:0
WithP2GroundArena: SOR_128:1:0

## WHEN
- P1>PlayHand:0
- P1>AnswerDecision:myGroundArena-0
- P1>AnswerDecision:YES
- P1>AnswerDecision:theirGroundArena-0

## EXPECT
P2GROUNDARENACOUNT:0
P1GROUNDARENACOUNT:2
P1GROUNDARENAUNIT:0:CARDID:SOR_189
P1GROUNDARENAUNIT:0:POWER:4
P1GROUNDARENAUNIT:0:HP:3
P1GROUNDARENAUNIT:0:DAMAGE:0
P1GROUNDARENAUNIT:0:EXHAUSTED

---

# ReyHost_AttackKillsTheDefenderBeforeItHits
#// Rey (SHD_046, 4/7 → 6/8) attacks P2's Wampa (4/5): she hits first for 6, the Wampa dies and deals none — Rey ends with 0 damage (normally she would take 4).

## GIVEN
CommonSetup: yyw/rrk/{myResources:8;handCardIds:SKY_219}
P1OnlyActions: true
WithP1GroundArena: SHD_046:1:0
WithP1GroundArena: SOR_095:1:0
WithP2GroundArena: SOR_164:1:0

## WHEN
- P1>PlayHand:0
- P1>AnswerDecision:myGroundArena-0
- P1>AnswerDecision:YES
- P1>AnswerDecision:theirGroundArena-0
- P1>AnswerDecision:-

## EXPECT
P2GROUNDARENACOUNT:0
P1GROUNDARENAUNIT:0:POWER:6
P1GROUNDARENAUNIT:0:HP:8
P1GROUNDARENAUNIT:0:DAMAGE:0

---

# OtherUnitHost_NoOffer
#// The condition is FALSE: the saber goes on a Battlefield Marine (3/3 → 5/4), which is neither Rey nor Leia Organa — the stats apply, no attack is offered, nothing is damaged.

## GIVEN
CommonSetup: yyw/rrk/{myResources:8;handCardIds:SKY_219}
P1OnlyActions: true
WithP1GroundArena: SOR_095:1:0
WithP1GroundArena: SOR_189:1:0
WithP2GroundArena: SOR_128:1:0

## WHEN
- P1>PlayHand:0
- P1>AnswerDecision:myGroundArena-0

## EXPECT
P1GROUNDARENAUNIT:0:POWER:5
P1GROUNDARENAUNIT:0:HP:4
P1GROUNDARENAUNIT:0:READY
P2GROUNDARENACOUNT:1
P2BASEDMG:0
P1NODECISION

---

# Decline_NoAttackHostStaysReady
#// The "may" declined: Leia is buffed (4/3) but does not attack — she stays READY, the defender is untouched, no prompt dangles.

## GIVEN
CommonSetup: yyw/rrk/{myResources:8;handCardIds:SKY_219}
P1OnlyActions: true
WithP1GroundArena: SOR_189:1:0
WithP1GroundArena: SOR_095:1:0
WithP2GroundArena: SOR_128:1:0

## WHEN
- P1>PlayHand:0
- P1>AnswerDecision:myGroundArena-0
- P1>AnswerDecision:NO

## EXPECT
P1GROUNDARENAUNIT:0:POWER:4
P1GROUNDARENAUNIT:0:READY
P2GROUNDARENACOUNT:1
P2GROUNDARENAUNIT:0:DAMAGE:0
P1NODECISION

---

# HostExhausted_NoOffer
#// Boundary of "you may attack": an EXHAUSTED Leia cannot attack, so nothing is offered after the attach (she still gets the +2/+1).

## GIVEN
CommonSetup: yyw/rrk/{myResources:8;handCardIds:SKY_219}
P1OnlyActions: true
WithP1GroundArena: SOR_189:0:0
WithP1GroundArena: SOR_095:1:0
WithP2GroundArena: SOR_128:1:0

## WHEN
- P1>PlayHand:0
- P1>AnswerDecision:myGroundArena-0

## EXPECT
P1GROUNDARENAUNIT:0:POWER:4
P1GROUNDARENAUNIT:0:EXHAUSTED
P2GROUNDARENAUNIT:0:DAMAGE:0
P1NODECISION

---

# EnemyHost_NoOffer
#// Legal to attach to an ENEMY unit (no "friendly" on the card) — but "attack with her" needs a unit YOU control: the saber goes on P2's Rey (+2/+1 for P2), P1 is offered no attack and P2's Rey does not attack.

## GIVEN
CommonSetup: yyw/rrk/{myResources:8;handCardIds:SKY_219}
P1OnlyActions: true
WithP1GroundArena: SOR_095:1:0
WithP2GroundArena: SHD_046:1:0

## WHEN
- P1>PlayHand:0
- P1>AnswerDecision:theirGroundArena-0

## EXPECT
P2GROUNDARENAUNIT:0:POWER:6
P2GROUNDARENAUNIT:0:HP:8
P2GROUNDARENAUNIT:0:READY
P1BASEDMG:0
P1NODECISION

---

# Control_StolenRey_ControllerMayAttack
#// Control change: P2 owns this Rey, P1 controls her — P1's the one who attacks with her (and shoots first: Wampa dies, Rey undamaged).

## GIVEN
CommonSetup: yyw/rrk/{myResources:8;handCardIds:SKY_219}
P1OnlyActions: true
WithP1GroundArenaControlled: SHD_046:2
WithP1GroundArena: SOR_095:1:0
WithP2GroundArena: SOR_164:1:0

## WHEN
- P1>PlayHand:0
- P1>AnswerDecision:myGroundArena-1
- P1>AnswerDecision:YES
- P1>AnswerDecision:theirGroundArena-0
- P1>AnswerDecision:-

## EXPECT
P2GROUNDARENACOUNT:0
P1GROUNDARENAUNIT:1:DAMAGE:0

---

# LeaderUnitHost_LeiaOrganaLeaderMayAttack
#// Value-CLASS variant: Leia Organa as a DEPLOYED LEADER UNIT (SOR_009 3/6 → 5/7) is "Leia Organa" too: she is already deployed (ground slot 1, after the native SOR_095), the saber goes on her and she attacks P2's 3/1 first-strike.

## GIVEN
CommonSetup: yyw/rrk/{myLeader:SOR_009;myLeaderDeployed:1;myResources:8;handCardIds:SKY_219}
P1OnlyActions: true
WithP1GroundArena: SOR_095:1:0
WithP2GroundArena: SOR_128:1:0

## WHEN
- P1>PlayHand:0
- P1>AnswerDecision:myGroundArena-1
- P1>AnswerDecision:YES
- P1>AnswerDecision:theirGroundArena-0

## EXPECT
P2GROUNDARENACOUNT:0
P1GROUNDARENAUNIT:1:CARDID:SOR_009
P1GROUNDARENAUNIT:1:POWER:5
P1GROUNDARENAUNIT:1:DAMAGE:0

---

# Boundary_AttackOfferSurvivesARequestBoundary
#// A fresh process between the attach and the "attack?" answer: the offer still belongs to Leia (carried by UniqueID, not by a slot that could shift) and she attacks.

## GIVEN
CommonSetup: yyw/rrk/{myResources:8;handCardIds:SKY_219}
P1OnlyActions: true
WithP1GroundArena: SOR_189:1:0
WithP1GroundArena: SOR_095:1:0
WithP2GroundArena: SOR_128:1:0

## WHEN
- P1>PlayHand:0
- P1>AnswerDecision:myGroundArena-0
- P1>SimulateRequestBoundary
- P1>AnswerDecision:YES
- P1>AnswerDecision:theirGroundArena-0

## EXPECT
P2GROUNDARENACOUNT:0
P1GROUNDARENAUNIT:0:DAMAGE:0

---

# TeamSuns_TeammatesLeia_NoOffer
#// Team Suns: seat 3 is P1's teammate. The saber may be attached to her Leia (a friendly unit), but P1 does not CONTROL her, so no attack is offered.

## GIVEN
CommonSetup: yyw/rrk/{myResources:8;handCardIds:SKY_219}
SkipPreGame: true
WithTeams: true
WithP3Base: SOR_021:0
WithP4Base: SOR_021:0
WithInitiativePlayer: 1
WithInitiativeClaimed: true
WithActivePlayer: 1
WithP1GroundArena: SOR_095:1:0
WithP2GroundArena: SOR_128:1:0
WithP3GroundArena: SOR_189:1:0

## WHEN
- P1>PlayHand:0
- P1>AnswerDecision:p3GroundArena-0

## EXPECT
SEATCOUNT:4
P3GROUNDARENAUNIT:0:POWER:4
P3GROUNDARENAUNIT:0:READY
P1NODECISION
