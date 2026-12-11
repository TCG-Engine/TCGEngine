# Teams_PalpatineDeploy_OffersEveryDamagedNonLeaderUnit
#// COVERAGE: offer=WhenDeployed pool in a TEAM game (enemy AND teammate damaged units) ·
#//           decline=N/A (mandatory) · boundary=an UNDAMAGED unit is not offered ·
#//           control=the take-control answer itself (next section)
#// SOR_006 Emperor Palpatine — "When Deployed: Take control of a damaged non-leader unit." Petranaki P-51
#// (game 11981, Twin Suns Team): P4 deploys with 8 resources; P1 has a damaged K-2SO (2) and an undamaged
#// Village Protectors, teammate P2 has a damaged Kylo's TIE Silencer (2). Both damaged units are offered
#// ("a damaged non-leader unit" has no side restriction); the undamaged one is not.

## GIVEN
CommonSetup: ggw/bbw/{}
SkipPreGame: true
WithSeatOrder: 1234
WithLiveSeats: 1234
WithActivePlayer: 4
WithGamePhase: ActionPhase
WithP1GlobalEffect: SWU_MODE_TEAMS
WithP1Base: SOR_019:0
WithP2Base: SOR_019:0
WithP3Base: SOR_019:0
WithP4Base: SOR_019:0
WithP4Leader: SOR_006:1:0
WithP4Resources: 8
WithP1GroundArena: [SHD_043:1:0 SOR_145:0:2]
WithP2SpaceArena: [SHD_135:0:2]

## WHEN
- P4>DeployLeader

## EXPECT
SEATCOUNT:4
P4HASDECISION
P4DECISIONTOOLTIP:Choose_a_damaged_non-leader_unit_to_take_control_of
P4SELECTABLEEXACT:p1GroundArena-1&p2SpaceArena-0

---

# Teams_PalpatineDeploy_TakesControlOfTheDamagedEnemyUnit
#// The pick: K-2SO (P1's, 2 damage, exhausted) changes sides — it leaves P1's ground arena and joins P4's, and the game
#// log says so (P-51: P4 deployed Palpatine five times and undid each; a forced steal must READ as having happened).

## GIVEN
CommonSetup: ggw/bbw/{}
SkipPreGame: true
WithSeatOrder: 1234
WithLiveSeats: 1234
WithActivePlayer: 4
WithGamePhase: ActionPhase
WithP1GlobalEffect: SWU_MODE_TEAMS
WithP1Base: SOR_019:0
WithP2Base: SOR_019:0
WithP3Base: SOR_019:0
WithP4Base: SOR_019:0
WithP4Leader: SOR_006:1:0
WithP4Resources: 8
WithP1GroundArena: [SHD_043:1:0 SOR_145:0:2]
WithP2SpaceArena: [SHD_135:0:2]

## WHEN
- P4>DeployLeader
- P4>AnswerDecision:p1GroundArena-1

## EXPECT
P1GROUNDARENACOUNT:1
P4GROUNDARENACOUNT:2
P4NODECISION
LOGCONTAINS:P4's [[SOR_006|Emperor Palpatine]] took control of P1's [[SOR_145|K-2SO]]
