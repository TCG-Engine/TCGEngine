# NoAnakinInDiscard_PrintedPower_NoSaboteur
#// COVERAGE: offer/decline=N/A (structural: two CONSTANT abilities — nothing is chosen, nothing is optional)
#//           quantity=OneAnakin_Plus2 / TwoAnakinCopies_Plus4 / DifferentSubtitles_BothCount (the formula is "per CARD NAMED Anakin Skywalker", not a flag, not distinct names, not distinct cards)
#//           negative=NearMissNamesDoNotCount (Anakin's Interceptor / Anakin's Podracer / Darth Vader) + OpponentsDiscardDoesNotCount ("YOUR discard pile") + TeamSuns_TeammatesDiscardDoesNotCount
#//           boundary=PowerNine_NoSaboteur vs PowerTen_Saboteur (the 10 threshold, as a PAIR) — each also asserted through the real effect (a Shielded defender: Saboteur defeats the Shield and the damage lands)
#//           control=Control_StolenVader_ReadsTheControllersDiscard (controller P1, owner P2) · lost-abilities=LostAbilities_BothPassivesGone · persistence=AnakinEntersTheDiscardMidGame_PowerGrowsLive
#//           reqboundary=N/A (structural: both abilities are recomputed on every read from the board and the discard — no stored state, no decision) · dispatch=N/A (passives; hand play and arena entry read the same code)
#//           modes=2P + TeamSuns_TeammatesDiscardDoesNotCount ("your" is self-only, no friendly/enemy wording) · TwinSuns=N/A (no player reference)
#// SKY_149 Darth Vader - Fueled By Hate (Ground 4/8, cost 6, Aggression+Villainy, unique, Force/Sith) — "This unit gets +2/+0 for each card named Anakin Skywalker in your discard pile. While this unit has 10 or
#// more power, he gains Saboteur." Control arm: an empty discard leaves the printed 4 power and no Saboteur.

## GIVEN
CommonSetup: rrk/bbk
P1OnlyActions: true
WithP1GroundArena: SKY_149:1:0

## WHEN

## EXPECT
P1GROUNDARENAUNIT:0:POWER:4
P1GROUNDARENAUNIT:0:HP:8
P1GROUNDARENAUNIT:0:NOTKEYWORD:Saboteur

---

# OneAnakin_Plus2
#// One card named Anakin Skywalker (SKY_058 Small Fry) in P1's discard pile → +2/+0 (6 power), HP untouched.

## GIVEN
CommonSetup: rrk/bbk
P1OnlyActions: true
WithP1GroundArena: SKY_149:1:0
WithP1Discard: SKY_058

## WHEN

## EXPECT
P1GROUNDARENAUNIT:0:POWER:6
P1GROUNDARENAUNIT:0:HP:8

---

# TwoAnakinCopies_Plus4
#// "FOR EACH card named": two copies of the SAME card count twice (+4 → 8), not once.

## GIVEN
CommonSetup: rrk/bbk
P1OnlyActions: true
WithP1GroundArena: SKY_149:1:0
WithP1Discard: [SKY_058 SKY_058]

## WHEN

## EXPECT
P1GROUNDARENAUNIT:0:POWER:8
P1GROUNDARENAUNIT:0:NOTKEYWORD:Saboteur

---

# DifferentSubtitles_BothCount
#// "Named Anakin Skywalker" is the TITLE only: SKY_058 (Small Fry) and JTL_197 (I'll Try Spinning) are different cards with the same name → +4 → 8.

## GIVEN
CommonSetup: rrk/bbk
P1OnlyActions: true
WithP1GroundArena: SKY_149:1:0
WithP1Discard: [SKY_058 JTL_197]

## WHEN

## EXPECT
P1GROUNDARENAUNIT:0:POWER:8

---

# NearMissNamesDoNotCount
#// Name matching is exact: TWI_142 "Anakin's Interceptor", LAW_219 "Anakin's Podracer" and SOR_087 "Darth Vader" in the discard pile add nothing. The ONE real Anakin (SKY_058) is the only +2 → 6.

## GIVEN
CommonSetup: rrk/bbk
P1OnlyActions: true
WithP1GroundArena: SKY_149:1:0
WithP1Discard: [TWI_142 LAW_219 SOR_087 SKY_058]

## WHEN

## EXPECT
P1GROUNDARENAUNIT:0:POWER:6

---

# OpponentsDiscardDoesNotCount
#// "YOUR discard pile": two Anakins in P2's discard pile do nothing — Vader stays at the printed 4.

## GIVEN
CommonSetup: rrk/bbk
P1OnlyActions: true
WithP1GroundArena: SKY_149:1:0
WithP2Discard: [SKY_058 SKY_058]

## WHEN

## EXPECT
P1GROUNDARENAUNIT:0:POWER:4

---

# PowerNine_NoSaboteur_ShieldAbsorbsTheHit
#// Boundary pair, below the line. Two Anakins (+4) and an Experience token (+1/+1) make Vader 9/9: NOT 10, so no Saboteur. Attacking SOR_046 (3/7) which holds a Shield, the Shield absorbs the whole hit —
#// no damage to the defender, Shield spent.

## GIVEN
CommonSetup: rrk/bbk
P1OnlyActions: true
WithP1GroundArena: SKY_149:1:0
WithP1GroundArenaUpgrade: 0:SOR_T01
WithP1Discard: [SKY_058 SKY_058]
WithP2GroundArena: SOR_046:1:0
WithP2GroundArenaUpgrade: 0:SOR_T02

## WHEN
- P1>AttackGroundArena:0:0

## EXPECT
P1GROUNDARENAUNIT:0:POWER:9
P1GROUNDARENAUNIT:0:NOTKEYWORD:Saboteur
P2GROUNDARENAUNIT:0:DAMAGE:0
P2GROUNDARENAUNIT:0:SHIELDCOUNT:0

---

# PowerTen_GainsSaboteur_DefeatsTheShieldAndTheHitLands
#// Boundary pair, on the line. Three Anakins → 4 + 6 = 10 power exactly: Vader gains Saboteur. Attacking the same Shielded SOR_046 (3/7), Saboteur defeats the Shield first and all 10 damage lands — SOR_046 is
#// defeated.

## GIVEN
CommonSetup: rrk/bbk
P1OnlyActions: true
WithP1GroundArena: SKY_149:1:0
WithP1Discard: [SKY_058 SKY_058 JTL_197]
WithP2GroundArena: SOR_046:1:0
WithP2GroundArenaUpgrade: 0:SOR_T02

## WHEN
- P1>AttackGroundArena:0:0

## EXPECT
P2GROUNDARENACOUNT:0

---

# PowerTen_HasKeywordBeforeAnyAttack
#// The keyword is a static grant, not an attack-time effect: at exactly 10 power (three Anakins) Vader shows Saboteur on the board.

## GIVEN
CommonSetup: rrk/bbk
P1OnlyActions: true
WithP1GroundArena: SKY_149:1:0
WithP1Discard: [SKY_058 SKY_058 JTL_197]

## WHEN

## EXPECT
P1GROUNDARENAUNIT:0:POWER:10
P1GROUNDARENAUNIT:0:HASKEYWORD:Saboteur

---

# AnakinEntersTheDiscardMidGame_PowerGrowsLive
#// The count is read live, not at entry. P1's SKY_058 (2/3) attacks P2's SOR_046 (3/7) and is defeated (3 damage on 3 HP) → it goes to P1's discard pile → Vader (idx 0) is now 6 power. A value cached when
#// Vader entered play would still read 4.

## GIVEN
CommonSetup: rrk/bbk
P1OnlyActions: true
WithP1GroundArena: [SKY_149:1:0 SKY_058:1:0]
WithP2GroundArena: SOR_046:1:0

## WHEN
- P1>AttackGroundArena:1:0

## EXPECT
P1GROUNDARENACOUNT:1
P1GROUNDARENAUNIT:0:CARDID:SKY_149
P1GROUNDARENAUNIT:0:POWER:6

---

# Control_StolenVader_ReadsTheControllersDiscard
#// "YOUR discard pile" follows the CONTROLLER. P2 owns this Vader, P1 controls him: P1's discard holds one Anakin, P2's holds two → he reads P1's → 6 power (the owner's pile would give 8).

## GIVEN
CommonSetup: rrk/bbk
P1OnlyActions: true
WithP1GroundArenaControlled: SKY_149:2
WithP1Discard: SKY_058
WithP2Discard: [SKY_058 SKY_058]

## WHEN

## EXPECT
P1GROUNDARENAUNIT:0:CARDID:SKY_149
P1GROUNDARENAUNIT:0:POWER:6

---

# LostAbilities_BothPassivesGone
#// A unit that loses all abilities (SOR_138 Force Lightning on him) loses BOTH constant abilities: three Anakins in the discard would make him 10 with Saboteur, but he is back to his printed 4 with no Saboteur.

## GIVEN
CommonSetup: rrk/bbk
P1OnlyActions: true
WithP1GroundArena: SKY_149:1:0:SOR_138
WithP1Discard: [SKY_058 SKY_058 JTL_197]

## WHEN

## EXPECT
P1GROUNDARENAUNIT:0:POWER:4
P1GROUNDARENAUNIT:0:NOTKEYWORD:Saboteur

---

# LostAbilities_PowerTenFromTokens_StillNoSaboteur
#// The Saboteur half on its own. Under SOR_138 Force Lightning Vader has lost his abilities, but six Experience tokens still make him 10 power (4 + 6; tokens are other cards' effects, not his ability). The
#// threshold is met and the keyword must STILL not be granted — it is his own ability. (Structural: the generic keyword layer withholds every keyword from a unit that lost all abilities, so the Saboteur code carries no gate of its own; this pins that.) (The section above can't see this: with his +2s gone the power is below 10 anyway.)

## GIVEN
CommonSetup: rrk/bbk
P1OnlyActions: true
WithP1GroundArena: SKY_149:1:0:SOR_138
WithP1GroundArenaUpgrade: 0:SOR_T01
WithP1GroundArenaUpgrade: 0:SOR_T01
WithP1GroundArenaUpgrade: 0:SOR_T01
WithP1GroundArenaUpgrade: 0:SOR_T01
WithP1GroundArenaUpgrade: 0:SOR_T01
WithP1GroundArenaUpgrade: 0:SOR_T01

## WHEN

## EXPECT
P1GROUNDARENAUNIT:0:POWER:10
P1GROUNDARENAUNIT:0:NOTKEYWORD:Saboteur

---

# TeamSuns_TeammatesDiscardDoesNotCount
#// Text says "your discard pile" (NOT "a friendly"): in Team Suns the TEAMMATE's discard is not yours. Seat 3 (P1's teammate) has two Anakins in its discard; P1's own is empty → Vader stays 4.

## GIVEN
CommonSetup: rrk/bbk
SkipPreGame: true
WithTeams: true
WithGamePhase: ActionPhase
WithP3Base: SOR_021:0
WithP4Base: SOR_021:0
WithInitiativePlayer: 2
WithInitiativeClaimed: true
WithActivePlayer: 1
WithP1GroundArena: SKY_149:1:0
WithP3Discard: [SKY_058 SKY_058]

## WHEN

## EXPECT
SEATCOUNT:4
P1GROUNDARENAUNIT:0:POWER:4
