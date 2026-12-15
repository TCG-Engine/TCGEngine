# Printed_SentinelAndOverwhelm
#// COVERAGE: offer/decline=N/A (structural: two printed keywords — nothing is chosen, nothing optional) · verify-only card: the keyword TABLES are generated from the text, so these sections prove the engine honours them on a SPACE unit
#//           sentinel: Sentinel_EnemySpaceAttackerMustAttackIt (pool shrinks to the Sentinel) + Sentinel_OnlyItsArena_GroundAttackersUnaffected (scope: "in THIS arena") + Sentinel_ExhaustedStillGuards… not claimed (CR: a Sentinel guards while in play, exhaustion is irrelevant)
//           overwhelm: Overwhelm_ExcessToTheOpponentsBase + Overwhelm_ExactlyLethal_NoExcess (boundary pair) + Overwhelm_AttackingABase_NoExcessRule (a base attack is not an "enemy unit" attack) · control=Control_StolenBuzzard_GuardsForItsController
//           reqboundary=N/A (structural: both are printed keywords read live from the table; no decision, no stored state) · dispatch=N/A (printed) · modes=2P (no player reference, no friendly/enemy wording beyond the keyword text)
#// SKY_103 Night Buzzard - Floating Dungeon (Space 4/8, cost 6, Command+Villainy, unique, First Order/Vehicle/Transport) — "Sentinel / Overwhelm". Printed keywords are on the unit.

## GIVEN
CommonSetup: ggk/rrk
P1OnlyActions: true
WithP1SpaceArena: SKY_103:1:0

## WHEN

## EXPECT
P1SPACEARENAUNIT:0:POWER:4
P1SPACEARENAUNIT:0:HP:8
P1SPACEARENAUNIT:0:HASKEYWORD:Sentinel
P1SPACEARENAUNIT:0:HASKEYWORD:Overwhelm

---

# Sentinel_EnemySpaceAttackerMustAttackIt
#// "Enemy units in THIS arena must attack a Sentinel when they attack you": P2's space SOR_193 (3/4) attacks. P1 has the Buzzard (Sentinel) AND a second space unit (SOR_237) — the second unit and P1's base are NOT legal, so the attack resolves on the Buzzard alone
#// (3 damage), the SOR_237 and the base untouched.

## GIVEN
CommonSetup: ggk/rrk
WithP1SpaceArena: [SKY_103:1:0 SOR_237:1:0]
WithP2SpaceArena: SOR_193:1:0

## WHEN
- P1>Pass
- P2>AttackSpaceArena:0:?

## EXPECT
P1SPACEARENAUNIT:0:CARDID:SKY_103
P1SPACEARENAUNIT:0:DAMAGE:3
P1SPACEARENAUNIT:1:DAMAGE:0
P1BASEDMG:0

---

# Sentinel_OnlyItsArena_GroundAttackersUnaffected
#// Scope: the guard is the SPACE arena. P2's GROUND SOR_095 (3/3) may still attack P1's ground SOR_046 or P1's base — the pool is the two of them, not the Buzzard (a space unit can't be attacked from the ground anyway, and the Sentinel does not extend to the ground arena).

## GIVEN
CommonSetup: ggk/rrk
WithP1SpaceArena: SKY_103:1:0
WithP1GroundArena: SOR_046:1:0
WithP2GroundArena: SOR_095:1:0

## WHEN
- P1>Pass
- P2>AttackGroundArena:0:?

## EXPECT
P2SELECTABLEEXACT:theirGroundArena-0&theirBase-0

---

# Overwhelm_ExcessToTheOpponentsBase
#// Overwhelm on the Buzzard: it (4 power) attacks P2's SOR_237 (2/3) in space; 3 damage is lethal, the excess 1 goes to P2's base.

## GIVEN
CommonSetup: ggk/rrk
P1OnlyActions: true
WithP1SpaceArena: SKY_103:1:0
WithP2SpaceArena: SOR_237:1:0

## WHEN
- P1>AttackSpaceArena:0:0

## EXPECT
P2SPACEARENACOUNT:0
P2BASEDMG:1

---

# Overwhelm_ExactlyLethal_NoExcess
#// The boundary pair: SOR_193 (3/4) takes exactly its 4 HP from the 4-power Buzzard — defeated, excess 0, so P2's base takes nothing.

## GIVEN
CommonSetup: ggk/rrk
P1OnlyActions: true
WithP1SpaceArena: SKY_103:1:0
WithP2SpaceArena: SOR_193:1:0

## WHEN
- P1>AttackSpaceArena:0:0

## EXPECT
P2SPACEARENACOUNT:0
P2BASEDMG:0

---

# Overwhelm_AttackingTheBase_DealsItsPowerOnce
#// Overwhelm is about attacking a UNIT: attacking P2's base (no units to guard it) deals the Buzzard's 4 power once — no doubling.

## GIVEN
CommonSetup: ggk/rrk
P1OnlyActions: true
WithP1SpaceArena: SKY_103:1:0

## WHEN
- P1>AttackSpaceArena:0:BASE

## EXPECT
P2BASEDMG:4

---

# Control_StolenBuzzard_GuardsForItsController
#// Control follows the CONTROLLER: P2 owns this Buzzard but P1 controls it (it sits in P1's space arena), so P2's space attacker must attack IT (it sits after the native SOR_237 in the arena) — P1's other space unit is protected. (SOR_193 deals 3 to the Buzzard.)

## GIVEN
CommonSetup: ggk/rrk
WithP1SpaceArenaControlled: SKY_103:2
WithP1SpaceArena: SOR_237:1:0
WithP2SpaceArena: SOR_193:1:0

## WHEN
- P1>Pass
- P2>AttackSpaceArena:0:?

## EXPECT
P1SPACEARENAUNIT:1:CARDID:SKY_103
P1SPACEARENAUNIT:1:DAMAGE:3
P1SPACEARENAUNIT:0:DAMAGE:0
