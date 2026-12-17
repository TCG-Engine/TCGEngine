# SharesNameWithUndeployedLeader_AspectPenaltyIgnored
#// COVERAGE: offer=N/A (no target or choice: a continuous cost passive) · decline=N/A (not optional) · boundary=this section (exactly 2 ready resources
#//           pays only if the +2 is ignored) vs NoEnclave_PenaltyStillApplies · control=EnemyLeaderDoesNotCount + OpponentsEnclaveDoesNotHelpMe (the two
#//           readings of "friendly" and "you play") · reqboundary=N/A (nothing is written: the passive is recomputed from the board on every cost read) ·
#//           modes=2P,TeamSuns (text says "a friendly leader": a teammate's leader counts — TeamSuns_TeammatesLeaderCounts_OwnPlaysOnly)
#// SKY_022 Coven Enclave (Base, Command, 27 HP) — "Ignore the aspect penalties on units you play that share a name with a friendly leader."
#// Fixture: P1 leader Leia Organa (SOR_009, Command+Heroism), base Coven Enclave (Command). SOR_189 Leia Organa (Cunning+Heroism, cost 2) is off-aspect
#// by ONE pip (Cunning) → 4 normally. Its SUBTITLE (Defiant Princess) differs from the leader's (Alliance General): the NAME is the title. With exactly
#// 2 ready resources the play only goes through if the penalty is ignored.
## GIVEN
CommonSetup: ggw/rrk/{myBase:SKY_022;myResources:2;myhandCardIds:SOR_189}
## WHEN
- P1>PlayHand:0
## EXPECT
P1GROUNDARENACOUNT:1
P1GROUNDARENAUNIT:0:CARDID:SOR_189
P1HANDCOUNT:0
P1RESAVAILABLE:0

---

# NoEnclave_PenaltyStillApplies
#// Control: the same board with an ORDINARY Command base. SOR_189 costs 4 (Cunning is off-aspect), the 2 resources cannot pay it, the card stays in hand.
## GIVEN
CommonSetup: ggw/rrk/{myResources:2;myhandCardIds:SOR_189}
## WHEN
- P1>PlayHand:0
## EXPECT
P1GROUNDARENACOUNT:0
P1HANDCOUNT:1
P1RESAVAILABLE:2

---

# NoEnclave_PaysTheFullPenalty_WithFourResources
#// Quantity: the control above is "can't afford 4", not "can't play it at all" — with 4 ready resources the un-waived play goes through and spends ALL FOUR
#// (cost 2 + 2 penalty). The Enclave section spent 2.
## GIVEN
CommonSetup: ggw/rrk/{myResources:4;myhandCardIds:SOR_189}
## WHEN
- P1>PlayHand:0
## EXPECT
P1GROUNDARENACOUNT:1
P1RESAVAILABLE:0

---

# Enclave_WaiverIsExactlyThePenalty_NotAFreePlay
#// The Enclave ignores the PENALTY, not the cost: SOR_189 still costs its printed 2. With 3 ready resources the play leaves ONE ready (a "free play" or a
#// double discount would leave 3 or more).
## GIVEN
CommonSetup: ggw/rrk/{myBase:SKY_022;myResources:3;myhandCardIds:SOR_189}
## WHEN
- P1>PlayHand:0
## EXPECT
P1GROUNDARENACOUNT:1
P1RESAVAILABLE:1

---

# DifferentName_PenaltyStillApplies
#// The name must MATCH the leader's: SOR_207 Crafty Smuggler (Cunning, cost 2) shares no name with Leia Organa, so its +2 stands and 2 resources can't pay.
## GIVEN
CommonSetup: ggw/rrk/{myBase:SKY_022;myResources:2;myhandCardIds:SOR_207}
## WHEN
- P1>PlayHand:0
## EXPECT
P1GROUNDARENACOUNT:0
P1HANDCOUNT:1
P1RESAVAILABLE:2

---

# DeployedLeaderUnit_StillCounts
#// A leader DEPLOYED as a unit is still "a friendly leader": Leia sits in the arena as a unit and the waiver holds (arena 2: the leader + the new unit).
## GIVEN
CommonSetup: ggw/rrk/{myBase:SKY_022;myResources:2;myhandCardIds:SOR_189;myLeaderDeployed:true}
## WHEN
- P1>PlayHand:0
## EXPECT
P1GROUNDARENACOUNT:2
P1RESAVAILABLE:0

---

# EnemyLeaderDoesNotCount
#// "Friendly": the opponent's leader is Leia Organa, mine is Luke (Vigilance+Heroism) — the Enclave has nothing to match, so SOR_189's +2 stands.
## GIVEN
CommonSetup: bbw/ggw/{myBase:SKY_022;myResources:2;myhandCardIds:SOR_189}
## WHEN
- P1>PlayHand:0
## EXPECT
P1GROUNDARENACOUNT:0
P1HANDCOUNT:1
P1RESAVAILABLE:2

---

# OpponentsEnclaveDoesNotHelpMe
#// "Units YOU play": the Enclave is the OPPONENT's, my leader is Leia and I play Leia — I still pay the penalty.
## GIVEN
CommonSetup: ggw/ggw/{theirBase:SKY_022;myResources:2;myhandCardIds:SOR_189}
## WHEN
- P1>PlayHand:0
## EXPECT
P1GROUNDARENACOUNT:0
P1HANDCOUNT:1
P1RESAVAILABLE:2

---

# SecondLeaderSlot_Counts
#// "A friendly leader" is ANY leader the player has, not just the first: with a Leader2 (Leia in the second slot, Luke in the first) the waiver applies.
## GIVEN
CommonSetup: bbw/rrk/{myBase:SKY_022;myResources:2;myhandCardIds:SOR_189;myLeader2:SOR_009}
## WHEN
- P1>PlayHand:0
## EXPECT
P1GROUNDARENACOUNT:1
P1RESAVAILABLE:0

---

# TeamSuns_TeammatesLeaderCounts_OwnPlaysOnly
#// Team Suns: "friendly" is the TEAM. Seat 1 owns the Enclave and its own leader is Luke; its teammate (seat 3) leads with Leia Organa — so seat 1's Leia
#// is waived. (The negative direction — the enemy seat 2's leader being Leia does not — is EnemyLeaderDoesNotCount.)
## GIVEN
CommonSetup: bbw/rrk/{myBase:SKY_022;myResources:2;myhandCardIds:SOR_189}
SkipPreGame: true
WithTeams: true
WithP3Base: SOR_019:0
WithP4Base: SOR_019:0
WithP3Leader: SOR_009
## WHEN
- P1>PlayHand:0
## EXPECT
SEATCOUNT:4
P1GROUNDARENACOUNT:1
P1RESAVAILABLE:0

---

# PilotPlayedAsAnUpgrade_NotAUnitPlay_NoWaiver
#// "Units you play": a Piloting card played AS AN UPGRADE is not a unit play (CR 17.c), so it keeps its penalty. JTL_197 Anakin Skywalker (Pilot; Cunning+
#// Heroism, cost 2) under my Anakin leader (TWI_012, Aggression+Heroism) and the Enclave: as a UNIT the waiver ignores its Cunning pip and 2 resources pay;
#// as a PILOT it still costs 4, so the Pilot option is not even offered and the play goes straight in as a unit (no Unit/Pilot prompt) — an Enclave that also
#// waived the pilot play would raise that prompt. A Vehicle host is in play so the Pilot option is a live question.
## GIVEN
CommonSetup: ggw/rrk/{myBase:SKY_022;myLeader:TWI_012;myResources:2;myhandCardIds:JTL_197}
WithP1SpaceArena: SOR_237:1:0
## WHEN
- P1>PlayHand:0
## EXPECT
P1NODECISION
P1GROUNDARENACOUNT:1
P1GROUNDARENAUNIT:0:CARDID:JTL_197
P1RESAVAILABLE:0
