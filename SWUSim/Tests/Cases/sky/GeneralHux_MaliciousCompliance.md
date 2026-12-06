# FirstOrderLeader_PlusTwoHP_AndOverwhelm
#// COVERAGE: offer/decline=N/A (structural: two constant abilities — nothing is chosen, nothing is optional)
#//           gate-A (First Order leader) = positive here + NoLeaderAtAll_PrintedStats + NonFirstOrderLeader_NoBonus (trait is the gate) + OpponentsFirstOrderLeader_DoesNotCount ("YOU control") + DeployedFirstOrderLeader_StillCounts
#//           effect-A = +0/+2 (HP, and POWER untouched) + Overwhelm (HASKEYWORD here; the real spill in Overwhelm_SpillsExcessToTheBase vs NoLeader_NoSpill)
#//           gate-B (opponent controls a GROUND unit) = CantAttackBase_WhileAnOpponentControlsAGroundUnit (+ LoneGroundUnit_… resolves on the unit) vs OnlyASpaceUnit_CanAttackTheBase / NoEnemyUnits / OwnGroundUnitsDoNotBlock / LastGroundUnitDefeatedFirst_CanAttackTheBase (the boundary as pairs)
#//           control=Control_StolenHux_ReadsTheControllersLeaderAndOpponents · lost-abilities=LostAbilities_NoBonusNoOverwhelm_AndMayAttackTheBase
#//           modes=2P + TeamSuns_TeammatesGroundUnitDoesNotBlock ("an OPPONENT controls") + FFA_AnyOpponentsGroundUnitBlocksEveryBase (existential across seats) — "you control" is self-only
#//           reqboundary=N/A (structural: all three abilities are recomputed from the board on every read — no stored state, no decision) · dispatch=N/A (passives)
#// SKY_098 General Hux - Malicious Compliance (Ground 4/5, cost 4, Command+Villainy, unique, First Order/Official) — "While you control a First Order leader, this unit gets +0/+2 and gains Overwhelm. While an
#// opponent controls a ground unit, this unit can't attack bases." P1's leader is Kylo Ren LOF_001 (Force/First Order): Hux is 4/7 and has Overwhelm.

## GIVEN
CommonSetup: ggk/rrk/{myLeader:LOF_001}
P1OnlyActions: true
WithP1GroundArena: SKY_098:1:0

## WHEN

## EXPECT
P1GROUNDARENAUNIT:0:POWER:4
P1GROUNDARENAUNIT:0:HP:7
P1GROUNDARENAUNIT:0:HASKEYWORD:Overwhelm

---

# NoLeaderAtAll_PrintedStats
#// CONTROL for the whole file: with P1's ordinary (non-First-Order) leader Hux is his printed 4/5 with no Overwhelm — a condition that always answered "yes" would pass every positive section.

## GIVEN
CommonSetup: ggk/rrk
P1OnlyActions: true
WithP1GroundArena: SKY_098:1:0

## WHEN

## EXPECT
P1GROUNDARENAUNIT:0:POWER:4
P1GROUNDARENAUNIT:0:HP:5
P1GROUNDARENAUNIT:0:NOTKEYWORD:Overwhelm

---

# NonFirstOrderLeader_NoBonus
#// The TRAIT is the gate, not "any leader": P1's leader is Luke Skywalker SOR_005 (Force, Rebel) — no First Order → printed 4/5, no Overwhelm.

## GIVEN
CommonSetup: ggk/rrk/{myLeader:SOR_005}
P1OnlyActions: true
WithP1GroundArena: SKY_098:1:0

## WHEN

## EXPECT
P1GROUNDARENAUNIT:0:HP:5
P1GROUNDARENAUNIT:0:NOTKEYWORD:Overwhelm

---

# OpponentsFirstOrderLeader_DoesNotCount
#// "While YOU control a First Order leader": P2's leader is Kylo Ren LOF_001, P1's is ordinary → Hux stays 4/5 with no Overwhelm.

## GIVEN
CommonSetup: ggk/rrk/{theirLeader:LOF_001}
P1OnlyActions: true
WithP1GroundArena: SKY_098:1:0

## WHEN

## EXPECT
P1GROUNDARENAUNIT:0:HP:5
P1GROUNDARENAUNIT:0:NOTKEYWORD:Overwhelm

---

# DeployedFirstOrderLeader_StillCounts
#// A deployed leader is still a leader you control: Kylo (LOF_001) is deployed as a unit (ground idx 1), and Hux (idx 0) still gets +0/+2 and Overwhelm.

## GIVEN
CommonSetup: ggk/rrk/{myLeader:LOF_001:1:1:1}
P1OnlyActions: true
WithP1GroundArena: SKY_098:1:0

## WHEN

## EXPECT
P1GROUNDARENAUNIT:0:CARDID:SKY_098
P1GROUNDARENAUNIT:0:HP:7
P1GROUNDARENAUNIT:0:HASKEYWORD:Overwhelm
P1GROUNDARENAUNIT:1:CARDID:LOF_001

---

# Overwhelm_SpillsExcessToTheBase
#// The granted Overwhelm is real: Hux (4 power) attacks P2's SOR_128 (3/1) and the excess 3 goes to P2's base. (He attacks a UNIT, which his second ability allows.)

## GIVEN
CommonSetup: ggk/rrk/{myLeader:LOF_001}
P1OnlyActions: true
WithP1GroundArena: SKY_098:1:0
WithP2GroundArena: SOR_128:1:0

## WHEN
- P1>AttackGroundArena:0:0

## EXPECT
P2GROUNDARENACOUNT:0
P2BASEDMG:3

---

# NoLeader_NoSpill
#// The pair of the section above: with no First Order leader Hux has no Overwhelm, so killing SOR_128 puts nothing on the base.

## GIVEN
CommonSetup: ggk/rrk
P1OnlyActions: true
WithP1GroundArena: SKY_098:1:0
WithP2GroundArena: SOR_128:1:0

## WHEN
- P1>AttackGroundArena:0:0

## EXPECT
P2GROUNDARENACOUNT:0
P2BASEDMG:0

---

# CantAttackBase_WhileAnOpponentControlsAGroundUnit
#// Second ability, OFFER cell. P2 controls two ground units (SOR_046, SEC_080): Hux declares an attack and the target pool is the two units ONLY — P2's base is not offered. (Two units keep the pick from
#// auto-resolving, so the pool is inspectable; "naming an unoffered target throws", so only '?' can show an absence.)

## GIVEN
CommonSetup: ggk/rrk
P1OnlyActions: true
WithP1GroundArena: SKY_098:1:0
WithP2GroundArena: [SOR_046:1:0 SEC_080:1:0]

## WHEN
- P1>AttackGroundArena:0:?

## EXPECT
P1SELECTABLEEXACT:theirGroundArena-0&theirGroundArena-1
P2BASEDMG:0

---

# LoneGroundUnit_TheAttackCanOnlyLandOnTheUnit_BaseUntouched
#// One enemy ground unit (SOR_046): the base is not a legal target, so the declared attack resolves on the lone legal target — SOR_046 takes Hux's 4 combat damage and the base takes nothing. Without the
#// restriction the same declaration would offer base-vs-unit.

## GIVEN
CommonSetup: ggk/rrk
P1OnlyActions: true
WithP1GroundArena: SKY_098:1:0
WithP2GroundArena: SOR_046:1:0

## WHEN
- P1>AttackGroundArena:0:?

## EXPECT
P2GROUNDARENAUNIT:0:DAMAGE:4
P2BASEDMG:0
P1NODECISION
---

# CanStillAttackTheGroundUnit
#// The restriction is about BASES only: Hux attacks the same SOR_046 (3/7) and deals his 4 combat damage.

## GIVEN
CommonSetup: ggk/rrk
P1OnlyActions: true
WithP1GroundArena: SKY_098:1:0
WithP2GroundArena: SOR_046:1:0

## WHEN
- P1>AttackGroundArena:0:0

## EXPECT
P2GROUNDARENAUNIT:0:DAMAGE:4

---

# OnlyASpaceUnit_CanAttackTheBase
#// Boundary pair for the "GROUND" in the condition: P2's only unit is in SPACE (SOR_237), so no opponent controls a ground unit and Hux hits the base for 4.

## GIVEN
CommonSetup: ggk/rrk
P1OnlyActions: true
WithP1GroundArena: SKY_098:1:0
WithP2SpaceArena: SOR_237:1:0

## WHEN
- P1>AttackGroundArena:0:BASE

## EXPECT
P2BASEDMG:4

---

# OwnGroundUnitsDoNotBlock_NoEnemyUnits
#// "While an OPPONENT controls …": P1's own other ground unit (SOR_095) doesn't count, and with P2 controlling no units at all Hux hits the base for 4.

## GIVEN
CommonSetup: ggk/rrk
P1OnlyActions: true
WithP1GroundArena: [SKY_098:1:0 SOR_095:1:0]

## WHEN
- P1>AttackGroundArena:0:BASE

## EXPECT
P2BASEDMG:4

---

# LastGroundUnitDefeatedFirst_ThenHuxCanAttackTheBase
#// The condition is live: P1's SOR_095 (3/3) attacks and defeats P2's only ground unit SOR_128 (3/1) — then P2 controls no ground unit and Hux (ready, idx 0) attacks the base for 4.

## GIVEN
CommonSetup: ggk/rrk
P1OnlyActions: true
WithP1GroundArena: [SKY_098:1:0 SOR_095:1:0]
WithP2GroundArena: SOR_128:1:0

## WHEN
- P1>AttackGroundArena:1:0
- P1>AttackGroundArena:0:BASE

## EXPECT
P2GROUNDARENACOUNT:0
P2BASEDMG:4

---

# Control_StolenHux_ReadsTheControllersLeaderAndOpponents
#// Control follows the CONTROLLER. P2 owns this Hux, P1 controls him: P1's leader is Kylo (First Order) → +0/+2 (HP 7); P2 (an opponent of the controller) has two ground units → his attack offers those two
#// units only, never P2's base.

## GIVEN
CommonSetup: ggk/rrk/{myLeader:LOF_001}
P1OnlyActions: true
WithP1GroundArenaControlled: SKY_098:2
WithP2GroundArena: [SOR_046:1:0 SEC_080:1:0]

## WHEN
- P1>AttackGroundArena:0:?

## EXPECT
P1GROUNDARENAUNIT:0:CARDID:SKY_098
P1GROUNDARENAUNIT:0:HP:7
P1SELECTABLEEXACT:theirGroundArena-0&theirGroundArena-1
---

# LostAbilities_NoBonusNoOverwhelm_AndMayAttackTheBase
#// A unit under SOR_138 Force Lightning has lost ALL abilities — including the restriction: with a First Order leader and an enemy ground unit present, Hux is back to 4/5 with no Overwhelm, and his attack on the base lands (4).

## GIVEN
CommonSetup: ggk/rrk/{myLeader:LOF_001}
P1OnlyActions: true
WithP1GroundArena: SKY_098:1:0:SOR_138
WithP2GroundArena: SOR_046:1:0

## WHEN
- P1>AttackGroundArena:0:BASE

## EXPECT
P1GROUNDARENAUNIT:0:HP:5
P1GROUNDARENAUNIT:0:NOTKEYWORD:Overwhelm
P2BASEDMG:4

---

# TeamSuns_TeammatesGroundUnitDoesNotBlock
#// Text says "an OPPONENT controls": in Team Suns seat 3 is P1's TEAMMATE, so a ground unit there doesn't block. Only the teammate has a ground unit; the opponents (seats 2 and 4) have none → Hux hits seat 2's base for 4.

## GIVEN
CommonSetup: ggk/rrk
SkipPreGame: true
WithTeams: true
WithGamePhase: ActionPhase
WithP3Base: SOR_021:0
WithP4Base: SOR_021:0
WithInitiativePlayer: 1
WithInitiativeClaimed: true
WithActivePlayer: 1
WithP1GroundArena: SKY_098:1:0
WithP3GroundArena: SOR_046:1:0

## WHEN
- P1>AttackGroundArena:0:p2Base-0

## EXPECT
SEATCOUNT:4
P2BASEDMG:4

---

# FFA_AnyOpponentsGroundUnitBlocksEveryBase
#// Existential across seats: with no teams, seat 3 controls a ground unit and seat 2 and 4 none — "an opponent controls a ground unit" is true, so Hux can't attack ANY base. His only legal target is seat 3's
#// unit, which takes his 4; the bases of the empty-board seats 2 and 4 stay untouched.

## GIVEN
CommonSetup: ggk/rrk
SkipPreGame: true
WithSeatOrder: 1234
WithLiveSeats: 1234
WithGamePhase: ActionPhase
WithP3Base: SOR_021:0
WithP4Base: SOR_021:0
WithInitiativePlayer: 1
WithInitiativeClaimed: true
WithActivePlayer: 1
WithP1GroundArena: SKY_098:1:0
WithP3GroundArena: SOR_046:1:0

## WHEN
- P1>AttackGroundArena:0:?

## EXPECT
SEATCOUNT:4
P3GROUNDARENAUNIT:0:DAMAGE:4
P2BASEDMG:0
P4BASEDMG:0
---

# FFA_NoOpponentGroundUnit_CanAttackAFarSeatsBase
#// The pair of the section above: no opponent controls a ground unit anywhere → Hux attacks seat 4's base for 4.

## GIVEN
CommonSetup: ggk/rrk
SkipPreGame: true
WithSeatOrder: 1234
WithLiveSeats: 1234
WithGamePhase: ActionPhase
WithP3Base: SOR_021:0
WithP4Base: SOR_021:0
WithInitiativePlayer: 1
WithInitiativeClaimed: true
WithActivePlayer: 1
WithP1GroundArena: SKY_098:1:0

## WHEN
- P1>AttackGroundArena:0:p4Base-0

## EXPECT
SEATCOUNT:4
P4BASEDMG:4
