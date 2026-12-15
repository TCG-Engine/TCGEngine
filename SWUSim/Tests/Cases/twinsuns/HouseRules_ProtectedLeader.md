#// TWIN SUNS HOUSE RULE — Protected Leader (docs/superpowers/specs/2026-12-14-twinsuns-protected-leader-design.md).
#// A deploying leader gets a Shield token, and Sentinel — or an Experience token instead when it already has Sentinel.
#// A pilot deploy gives them to the attached unit. The Sentinel is LIVE: while the rule is on, every leader unit has it
#// (so it leaves with a pilot, and "loses all abilities" strips it); the deploy itself only hands out the tokens.
# UnitDeploy_ShieldAndSentinel
#// SOR_010 Vader (no Shielded, no Sentinel) deploys: 1 Shield, nothing else, and Sentinel. The Battlefield Marine beside
#// him is not a leader unit and gets no Sentinel — the rule is about leaders only.
## GIVEN
CommonSetup3P: bbk/bbk/bbk/{myLeader:SOR_010;myResources:7}
SkipPreGame: true
WithActivePlayer: 1
WithHouseRules: protectedLeader
WithP1GroundArena: SOR_095:1:0
## WHEN
- P1>DeployLeader
## EXPECT
P1LEADER:DEPLOYED
P1GROUNDARENAUNIT:1:CARDID:SOR_010
P1GROUNDARENAUNIT:1:SHIELDCOUNT:1
P1GROUNDARENAUNIT:1:UPGRADECOUNT:1
P1GROUNDARENAUNIT:1:HASKEYWORD:Sentinel
P1GROUNDARENAUNIT:0:NOTKEYWORD:Sentinel

---

# NoRule_UnitDeploy_NothingExtra
#// The control: the same deploy with the rule off — no Shield, no Sentinel.
## GIVEN
CommonSetup3P: bbk/bbk/bbk/{myLeader:SOR_010;myResources:7}
SkipPreGame: true
WithActivePlayer: 1
WithP1GroundArena: SOR_095:1:0
## WHEN
- P1>DeployLeader
## EXPECT
P1LEADER:DEPLOYED
P1GROUNDARENAUNIT:1:CARDID:SOR_010
P1GROUNDARENAUNIT:1:UPGRADECOUNT:0
P1GROUNDARENAUNIT:1:NOTKEYWORD:Sentinel

---

# Shielded_GetsASecondShield
#// SOR_002 Iden Versio has Shielded: her keyword's Shield plus the rule's = 2. (Rule-off she would have 1.)
## GIVEN
CommonSetup3P: bbk/bbk/bbk/{myLeader:SOR_002;myResources:6}
SkipPreGame: true
WithActivePlayer: 1
WithHouseRules: protectedLeader
## WHEN
- P1>DeployLeader
## EXPECT
P1LEADER:DEPLOYED
P1GROUNDARENAUNIT:0:CARDID:SOR_002
P1GROUNDARENAUNIT:0:SHIELDCOUNT:2
P1GROUNDARENAUNIT:0:UPGRADECOUNT:2

---

# PrintedSentinel_GetsExperienceInstead
#// SOR_003 Chewbacca already has Sentinel: the rule gives an Experience token in its place, plus the Shield — 2 upgrades,
#// 1 of them a Shield. (Judged ignoring the rule's own Sentinel, or every leader would read as already having it.)
## GIVEN
CommonSetup3P: bbk/bbk/bbk/{myLeader:SOR_003;myResources:7}
SkipPreGame: true
WithActivePlayer: 1
WithHouseRules: protectedLeader
## WHEN
- P1>DeployLeader
## EXPECT
P1LEADER:DEPLOYED
P1GROUNDARENAUNIT:0:CARDID:SOR_003
P1GROUNDARENAUNIT:0:SHIELDCOUNT:1
P1GROUNDARENAUNIT:0:UPGRADECOUNT:2

---

# Pilot_AttachedUnitGetsShieldAndSentinel
#// JTL_011 Major Vonreg deploys as a Pilot onto SOR_237 X-Wing: the Vehicle gets the Shield and Sentinel. Upgrades = Vonreg
#// himself + the Shield.
## GIVEN
CommonSetup3P: bbk/bbk/bbk/{myLeader:JTL_011;myResources:6}
SkipPreGame: true
WithActivePlayer: 1
WithHouseRules: protectedLeader
WithP1SpaceArena: SOR_237:1:0
## WHEN
- P1>DeployLeader
- P1>AnswerDecision:Pilot
## EXPECT
P1LEADER:DEPLOYED
P1SPACEARENAUNIT:0:CARDID:SOR_237
P1SPACEARENAUNIT:0:SHIELDCOUNT:1
P1SPACEARENAUNIT:0:UPGRADECOUNT:2
P1SPACEARENAUNIT:0:HASKEYWORD:Sentinel

---

# NoRule_Pilot_NothingExtra
#// The control for the pilot section: rule off — just Vonreg attached, no Shield, no Sentinel.
## GIVEN
CommonSetup3P: bbk/bbk/bbk/{myLeader:JTL_011;myResources:6}
SkipPreGame: true
WithActivePlayer: 1
WithP1SpaceArena: SOR_237:1:0
## WHEN
- P1>DeployLeader
- P1>AnswerDecision:Pilot
## EXPECT
P1LEADER:DEPLOYED
P1SPACEARENAUNIT:0:UPGRADECOUNT:1
P1SPACEARENAUNIT:0:NOTKEYWORD:Sentinel

---

# Pilot_LandoAlreadyGrantsSentinel_GetsExperience
#// Owner's example: JTL_003 Lando's pilot side says "Attached unit gains Sentinel", so the Vehicle gets Experience instead.
#// Upgrades = Lando + Shield + Experience. (His "may give a Shield to a unit in a different arena" has no ground unit to
#// pick, so it raises nothing.)
## GIVEN
CommonSetup3P: bbk/bbk/bbk/{myLeader:JTL_003;myResources:7}
SkipPreGame: true
WithActivePlayer: 1
WithHouseRules: protectedLeader
WithP1SpaceArena: SOR_237:1:0
## WHEN
- P1>DeployLeader
- P1>AnswerDecision:Pilot
## EXPECT
P1LEADER:DEPLOYED
P1SPACEARENAUNIT:0:SHIELDCOUNT:1
P1SPACEARENAUNIT:0:UPGRADECOUNT:3
P1SPACEARENAUNIT:0:HASKEYWORD:Sentinel

---

# LiveSentinel_AlreadyDeployedLeader
#// The Sentinel is derived, not stamped: a leader that is ALREADY deployed when the board starts (no deploy ran, so no
#// tokens) still has it while the rule is on.
## GIVEN
CommonSetup3P: bbk/bbk/bbk/{myLeader:SOR_010:1:1}
SkipPreGame: true
WithActivePlayer: 1
WithHouseRules: protectedLeader
## EXPECT
P1GROUNDARENAUNIT:0:CARDID:SOR_010
P1GROUNDARENAUNIT:0:UPGRADECOUNT:0
P1GROUNDARENAUNIT:0:HASKEYWORD:Sentinel

---

# LosesAllAbilities_NoSentinel
#// The rule's Sentinel is an ordinary keyword: P2's LAW_132 The Tree Remembers makes P1's deployed leader lose all
#// abilities, and with them the rule's Sentinel. (The section above is the same leader WITH it.)
## GIVEN
CommonSetup3P: bbk/bbk/bbk/{myLeader:SOR_010:1:1}
SkipPreGame: true
WithActivePlayer: 2
WithHouseRules: protectedLeader
WithP2Resources: 4:SOR_095:1
WithP2Hand: LAW_132
## WHEN
- P2>PlayHand:0
## EXPECT
P1GROUNDARENAUNIT:0:CARDID:SOR_010
P1GROUNDARENAUNIT:0:NOTKEYWORD:Sentinel
