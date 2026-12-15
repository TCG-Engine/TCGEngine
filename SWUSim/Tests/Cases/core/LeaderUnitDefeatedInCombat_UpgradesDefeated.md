# DefenderLeader_DefeatedInCombat_UpgradeToOwnersDiscard
#// Bug report P-58 (Twin Suns game 13515): "an upgrade like the Darksaber or Maul's Lightsaber is not
#// landing in the discard pile when the attached unit is destroyed" — both were on DEPLOYED LEADER units.
#// CR 9.3: when a unit leaves play its upgrades are defeated; a non-token upgrade goes to its owner's
#// discard, a token upgrade is set aside. The leader itself returns to its leader zone.
#// P1's deployed SOR_010 Vader (5/8) carries LOF_140 Darth Maul's Lightsaber (+4/+2) and an Experience
#// token (+1/+1) = 10/11 with 8 damage. P2's Wampa (4/5) attacks it: Vader is defeated BY COMBAT DAMAGE as
#// the DEFENDER. Intended: the Lightsaber is P1's ONLY discard (the Experience token is set aside, not
#// discarded), Vader is back in the leader zone, and the Wampa dies to the 10 power struck back.

## GIVEN
CommonSetup: rrk/bgw/{myLeader:SOR_010:1:1:0:8}
WithActivePlayer: 2
WithInitiativePlayer: 2
WithP1GroundArenaUpgrade: [0:LOF_140 0:SOR_T01]
WithP2GroundArena: SOR_164:1:0

## WHEN
- P2>AttackGroundArena:0:theirGroundArena-0

## EXPECT
P1LEADER:NOTDEPLOYED
P1GROUNDARENACOUNT:0
P2GROUNDARENACOUNT:0
P1DISCARDCOUNT:1
P1DISCARDUNIT:0:CARDID:LOF_140

---

# AttackerLeader_DefeatedInCombat_UpgradeToOwnersDiscard
#// The ATTACKER branch of the same combat-damage defeat (a separate code path from the defender's). P1's
#// deployed SOR_010 Vader (5/8) carries TS26_22 The Darksaber (+2/+2) = 7/10 with 9 damage, and attacks
#// P2's Consular Security Force (3/7): Vader dies to the 3 struck back, the CSF to the 7 dealt.
#// Intended: the Darksaber is P1's only discard and Vader is back in the leader zone. (Vader's own
#// "On Attack: you may deal 2 damage to a unit" is declined.)

## GIVEN
CommonSetup: rrk/bgw/{myLeader:SOR_010:1:1:0:9}
P1OnlyActions: true
WithP1GroundArenaUpgrade: 0:TS26_22
WithP2GroundArena: SOR_046:1:0

## WHEN
- P1>AttackGroundArena:0:theirGroundArena-0
- P1>AnswerDecision:-

## EXPECT
P1LEADER:NOTDEPLOYED
P1GROUNDARENACOUNT:0
P2GROUNDARENACOUNT:0
P1DISCARDCOUNT:1
P1DISCARDUNIT:0:CARDID:TS26_22
P2DISCARDCOUNT:1
P2DISCARDUNIT:0:CARDID:SOR_046


---

# EffectDefeat_LeaderUpgrade_DiscardedExactlyOnce
#// The non-combat route (SWUDefeatUnit) — it already handled this before P-58, and the fix moved the upgrade
#// defeat INTO SWUReturnLeaderToZone, the one exit every leader-unit defeat takes. This pins that the effect
#// route still discards the upgrade, and EXACTLY ONCE (a leftover per-caller call would discard it twice:
#// SWUDiscardHostSubcards doesn't clear Subcards). P2's SHD_079 Rival's Fall defeats P1's deployed Vader
#// carrying LOF_140 + an Experience token: P1's discard = the Lightsaber alone.

## GIVEN
CommonSetup: rrk/bgw/{myLeader:SOR_010:1:1:0:0}
WithActivePlayer: 2
WithInitiativePlayer: 2
WithInitiativeClaimed: true
WithP2Resources: 6
WithP2Hand: SHD_079
WithP1GroundArenaUpgrade: [0:LOF_140 0:SOR_T01]

## WHEN
- P2>PlayHand:0
- P2>AnswerDecision:theirGroundArena-0

## EXPECT
P1LEADER:NOTDEPLOYED
P1GROUNDARENACOUNT:0
P1DISCARDCOUNT:1
P1DISCARDUNIT:0:CARDID:LOF_140

---

# TWI135_TwoDefenders_LeaderDefenderUpgradeToDiscard
#// Sibling route of P-58: TWI_135 Darth Maul's two-defender attack defeats through its OWN helper
#// (_SWUMaulCombatDefeat), which also sent a leader home without defeating its upgrades. P1's Maul (5/6)
#// attacks P2's Battlefield Marine (3/3) AND P2's deployed Vader carrying LOF_140 Darth Maul's Lightsaber
#// (9/10, 6 damage). All three die. Intended: P2's discard = Marine + Lightsaber (2), Vader home. (Not the
#// Darksaber here: its granted Sentinel would hold Maul to a single defender.)

## GIVEN
CommonSetup: rrk/bbw/{theirLeader:SOR_010:1:1:0:6:1}
P1OnlyActions: true
WithP1GroundArena: TWI_135:1:0
WithP2GroundArena: SOR_095:1:0
WithP2GroundArenaUpgrade: 1:LOF_140

## WHEN
- P1>AttackGroundArena:0:0
- P1>AnswerDecision:Units
- P1>AnswerDecision:theirGroundArena-0&theirGroundArena-1

## EXPECT
P2LEADER:NOTDEPLOYED
P2GROUNDARENACOUNT:0
P2DISCARDCOUNT:2

---

# SHD090_RedirectDefeatsLeaderUnit_UpgradeToDiscard
#// Sibling route of P-58: SHD_090 Maul redirects his combat damage onto another friendly Underworld unit,
#// and that redirect defeat had its own leader branch that skipped the upgrades. The chosen unit is P1's
#// deployed SHD_005 Hondo Ohnaka (Underworld, 3/7) carrying LOF_140 (+4/+2 → 7/9) with 8 damage. Maul
#// attacks P2's SOR_181 (counter 2) and redirects it to Hondo: 8+2 ≥ 9, Hondo is defeated and goes home.
#// Intended: P1's discard = the Lightsaber alone.

## GIVEN
CommonSetup: rrk/rrk/{myLeader:SHD_005:1:1:0:8:1}
P1OnlyActions: true
WithP1GroundArena: SHD_090:1:0
WithP1GroundArenaUpgrade: 1:LOF_140
WithP2GroundArena: SOR_181:1:0

## WHEN
- P1>AttackGroundArena:0:0
- P1>AnswerDecision:myGroundArena-1

## EXPECT
P1LEADER:NOTDEPLOYED
P1GROUNDARENACOUNT:1
P1DISCARDCOUNT:1
P1DISCARDUNIT:0:CARDID:LOF_140
