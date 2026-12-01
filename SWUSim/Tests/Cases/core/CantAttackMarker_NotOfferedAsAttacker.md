# CantAttack_NoSentinel_NotOffered
#// CONTROL (already green). A unit under a "can't attack for this phase" marker (TWI_039 Malevolence) is not an
#// attacker: SWUComputeActionsData()['attackers'] — the list the client glows AND the bot enumerates — omits it.
#// P-40 (2026-11-27): the Twin Suns bot looped forever on `myGroundArena-1!FSM!` — a Savage Opress that Malevolence
#// had marked can't-attack — because the attack declaration refused it but the attackers list still offered it.
## GIVEN
CommonSetup: bbk/grw/{myResources:3}
SkipPreGame: true
WithActivePlayer: 1
WithP1GroundArena: SOR_095:1:0:CANT_ATTACK
WithP2GroundArena: SOR_095:1:0
## WHEN
## EXPECT
P1ATTACKERCOUNT:0

---

# CantAttack_FacingASentinel_NotOffered
#// RED before the fix. SWUGetValidAttackTargets returned the enemy's Sentinels BEFORE it reached its
#// can't-attack check, so a marked unit facing a Sentinel still had "a legal target" and _SWUUnitCanAttackNow said yes.
## GIVEN
CommonSetup: bbk/grw/{myResources:3}
SkipPreGame: true
WithActivePlayer: 1
WithP1GroundArena: SOR_095:1:0:CANT_ATTACK
WithP2GroundArena: SOR_063:1:0
## WHEN
## EXPECT
P1ATTACKERCOUNT:0

---

# CantAttack_FacingASentinel_UnmarkedNeighbourStillOffered
#// Only the marked unit drops out. The same Sentinel board still offers a normal attacker (so the fix is not
#// "never offer anything into a Sentinel").
## GIVEN
CommonSetup: bbk/grw/{myResources:3}
SkipPreGame: true
WithActivePlayer: 1
WithP1GroundArena: [SOR_095:1:0:CANT_ATTACK SOR_095:1:0]
WithP2GroundArena: SOR_063:1:0
## WHEN
## EXPECT
P1ATTACKERCOUNT:1

---

# CantAttackVs_SoleOpponent_NoSentinel_NotOffered
#// CONTROL for the directional marker (TS26_31 Chaotic Diversion, "can't attack player 2's base or units"): at 2 seats
#// it names the sole opponent, so the unit has no attack at all. Proves the marker spelling below is read.
## GIVEN
CommonSetup: bbk/grw/{myResources:3}
SkipPreGame: true
WithActivePlayer: 1
WithP1GroundArena: SOR_095:1:0:CANT_ATTACK_VS-2
WithP2GroundArena: SOR_095:1:0
## WHEN
## EXPECT
P1ATTACKERCOUNT:0

---

# CantAttackVs_SoleOpponent_FacingASentinel_NotOffered
#// GUARD (green before and after the fix): the directional marker is already read AHEAD of the Sentinel early-return
#// (per-seat check at the top of SWUGetValidAttackTargets). Pins that, so it can't regress to the plain marker's hole.
## GIVEN
CommonSetup: bbk/grw/{myResources:3}
SkipPreGame: true
WithActivePlayer: 1
WithP1GroundArena: SOR_095:1:0:CANT_ATTACK_VS-2
WithP2GroundArena: SOR_063:1:0
## WHEN
## EXPECT
P1ATTACKERCOUNT:0

---

# CantAttack_FourSeats_OnlyOpposingSentinel_NotOffered
#// The reported shape: Twin Suns, 4 seats, ONE opponent holds a Sentinel and the others' boards offer nothing, so the
#// per-opponent union returned just that Sentinel for a unit that cannot attack at all.
## GIVEN
CommonSetup4P: bbk/bbk/bbk/bbk
SkipPreGame: true
WithActivePlayer: 1
WithGamePhase: ActionPhase
WithP1GroundArena: SOR_095:1:0:CANT_ATTACK
WithP3GroundArena: SOR_063:1:0
## WHEN
## EXPECT
P1ATTACKERCOUNT:0
