# AoeIfFourUnits
#// ASH_112 Luke Skywalker (Ground, 5/5, Restore 1) — When Played: if you control at least 4 units, deal 3
#// damage to each enemy unit. P1 controls 3 units + Luke = 4, so each enemy (SEC_080 3/3, SOR_225 2/1)
#// takes 3 and is defeated.
## GIVEN
CommonSetup: ggw/ggk/{myResources:6;handCardIds:ASH_112}
WithP1GroundArena: SOR_095:1:0
WithP1GroundArena: SOR_046:1:0
WithP1SpaceArena: SOR_237:1:0
WithP2GroundArena: SEC_080:1:0
WithP2SpaceArena: SOR_225:1:0
P1OnlyActions: true
## WHEN
- P1>PlayHand:0
## EXPECT
P2GROUNDARENACOUNT:0
P2SPACEARENACOUNT:0

---

# NoAoeUnderFour
#// ASH_112 Luke Skywalker — the AoE fires ONLY with 4+ friendly units. P1 controls 1 unit + Luke = 2
#// (< 4), so the enemy SEC_080 and SOR_225 take no damage and survive.
## GIVEN
CommonSetup: ggw/ggk/{myResources:6;handCardIds:ASH_112}
WithP1GroundArena: SOR_095:1:0
WithP2GroundArena: SEC_080:1:0
WithP2SpaceArena: SOR_225:1:0
P1OnlyActions: true
## WHEN
- P1>PlayHand:0
## EXPECT
P2GROUNDARENACOUNT:1
P2SPACEARENACOUNT:1

---

# AoeDealsExactlyThree_FriendlyUnaffected
#// ASH_112 Luke Skywalker — the AoE deals EXACTLY 3 to each enemy unit and never touches friendly units.
#// P1 controls 3 units + Luke = 4, so both enemies take 3 (each has 7 HP and survives at 3 damage) while
#// every friendly unit — including Luke — takes 0.
## GIVEN
CommonSetup: ggw/ggk/{myResources:6;handCardIds:ASH_112}
WithP1GroundArena: SOR_095:1:0
WithP1GroundArena: SOR_046:1:0
WithP1SpaceArena: SOR_237:1:0
WithP2GroundArena: SOR_046:1:0
WithP2SpaceArena: JTL_153:1:0
P1OnlyActions: true
## WHEN
- P1>PlayHand:0
## EXPECT
P2GROUNDARENAUNIT:0:CARDID:SOR_046
P2GROUNDARENAUNIT:0:DAMAGE:3
P2SPACEARENAUNIT:0:CARDID:JTL_153
P2SPACEARENAUNIT:0:DAMAGE:3
P1GROUNDARENAUNIT:0:CARDID:SOR_095
P1GROUNDARENAUNIT:0:DAMAGE:0
P1GROUNDARENAUNIT:2:CARDID:ASH_112
P1GROUNDARENAUNIT:2:DAMAGE:0
P1SPACEARENAUNIT:0:CARDID:SOR_237
P1SPACEARENAUNIT:0:DAMAGE:0


---

# TyYorrick_Accepted_OneQuestion_PlusOneToEachEnemy
#// ASH_112 Luke — "deal 3 damage to each enemy unit" is a friendly ABILITY's damage, so HMW_185 Ty Yorrick ("If a friendly ability would deal damage, you may have that ability deal that much damage plus 1 instead") applies — ONE question for the whole
#// instance, accepted → EACH enemy unit takes 4 (owner ruling 2026-10-07, the same as Turbolaser Salvo / SKY_154 Anakin). P1 controls SOR_095, SOR_095, Ty + Luke = 4; two 3/7 enemies each take 4 (not 3), after a single YES.
## GIVEN
CommonSetup: ggw/ggk/{myResources:6;handCardIds:ASH_112}
WithP1GroundArena: [SOR_095:1:0 SOR_095:1:0 HMW_185:1:0]
WithP2GroundArena: [SOR_046:1:0 SOR_046:1:0]
P1OnlyActions: true
## WHEN
- P1>PlayHand:0
- P1>AnswerDecision:YES
## EXPECT
P2GROUNDARENAUNIT:0:DAMAGE:4
P2GROUNDARENAUNIT:1:DAMAGE:4
P1NODECISION

---

# TyYorrick_Declined_DealsExactlyThree
#// The pair of the section above: Ty declined → exactly 3 to each enemy unit.
## GIVEN
CommonSetup: ggw/ggk/{myResources:6;handCardIds:ASH_112}
WithP1GroundArena: [SOR_095:1:0 SOR_095:1:0 HMW_185:1:0]
WithP2GroundArena: [SOR_046:1:0 SOR_046:1:0]
P1OnlyActions: true
## WHEN
- P1>PlayHand:0
- P1>AnswerDecision:NO
## EXPECT
P2GROUNDARENAUNIT:0:DAMAGE:3
P2GROUNDARENAUNIT:1:DAMAGE:3
P1NODECISION


---

# Source_IsLukeHimself_VigilsByAnotherCardPlusOneApplies
#// INTERACTION pin (not a pin of the source threading: a source-less hit also reads as "another card", so this passes either way — the source is threaded for CR 18.2b correctness and has no observable reader for Luke today). With Luke as the source, SEC_050 Vigil's text applies: "If damage would be dealt to THIS unit BY ANOTHER CARD, deal that much damage plus 1 instead" — Luke is another card, so Vigil takes 4 —
#// and "if damage would be dealt to ANOTHER friendly unit, prevent 1 of that damage" — P2's SOR_046 (Vigil's friendly) takes 2.
## GIVEN
CommonSetup: ggw/ggk/{myResources:6;handCardIds:ASH_112}
WithP1GroundArena: [SOR_095:1:0 SOR_095:1:0 SOR_063:1:0]
WithP2GroundArena: [SEC_050:1:0 SOR_046:1:0]
P1OnlyActions: true
## WHEN
- P1>PlayHand:0
## EXPECT
P2GROUNDARENAUNIT:0:CARDID:SEC_050
P2GROUNDARENAUNIT:0:DAMAGE:4
P2GROUNDARENAUNIT:1:DAMAGE:2
