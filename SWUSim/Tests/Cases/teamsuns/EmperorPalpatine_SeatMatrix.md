# SeatMatrix_Seat1_Pool
#// SOR_006 Emperor Palpatine "When Deployed: take control of a damaged non-leader unit" in a 4-seat TEAM game,
#// EVERY deploying seat x EVERY other seat's damaged unit (16 sections: a Pool + 3 Takes per deployer).
#// Petranaki P-51 (game 11981). The pool and the steal are seat-agnostic; a far seat's unit is offered as
#// `p{n}GroundArena-0` and changes sides. Seats 1/2 take their leader from CommonSetup4P's myLeader/theirLeader —
#// a bare `WithP1Leader` does NOT replace the default leader there (the engine deployed the wrong leader).
#// COVERAGE: offer=Seat*_Pool · decline=N/A (mandatory) · boundary=N/A · control=Seat*_Takes*

## GIVEN
CommonSetup4P: bbk/bbk/bbk/bbk/{myLeader:SOR_006:1:0}
SkipPreGame: true
WithSeatOrder: 1234
WithLiveSeats: 1234
WithActivePlayer: 1
WithGamePhase: ActionPhase
WithP1GlobalEffect: SWU_MODE_TEAMS
WithP1Resources: 8
WithP2GroundArena: [SOR_145:0:2]
WithP3GroundArena: [SOR_145:0:2]
WithP4GroundArena: [SOR_145:0:2]

## WHEN
- P1>DeployLeader

## EXPECT
P1HASDECISION
P1SELECTABLEEXACT:p2GroundArena-0&p3GroundArena-0&p4GroundArena-0

---

# SeatMatrix_Seat1_Takes2

## GIVEN
CommonSetup4P: bbk/bbk/bbk/bbk/{myLeader:SOR_006:1:0}
SkipPreGame: true
WithSeatOrder: 1234
WithLiveSeats: 1234
WithActivePlayer: 1
WithGamePhase: ActionPhase
WithP1GlobalEffect: SWU_MODE_TEAMS
WithP1Resources: 8
WithP2GroundArena: [SOR_145:0:2]
WithP3GroundArena: [SOR_145:0:2]
WithP4GroundArena: [SOR_145:0:2]

## WHEN
- P1>DeployLeader
- P1>AnswerDecision:p2GroundArena-0

## EXPECT
P2GROUNDARENACOUNT:0
P1GROUNDARENACOUNT:2

---

# SeatMatrix_Seat1_Takes3

## GIVEN
CommonSetup4P: bbk/bbk/bbk/bbk/{myLeader:SOR_006:1:0}
SkipPreGame: true
WithSeatOrder: 1234
WithLiveSeats: 1234
WithActivePlayer: 1
WithGamePhase: ActionPhase
WithP1GlobalEffect: SWU_MODE_TEAMS
WithP1Resources: 8
WithP2GroundArena: [SOR_145:0:2]
WithP3GroundArena: [SOR_145:0:2]
WithP4GroundArena: [SOR_145:0:2]

## WHEN
- P1>DeployLeader
- P1>AnswerDecision:p3GroundArena-0

## EXPECT
P3GROUNDARENACOUNT:0
P1GROUNDARENACOUNT:2

---

# SeatMatrix_Seat1_Takes4

## GIVEN
CommonSetup4P: bbk/bbk/bbk/bbk/{myLeader:SOR_006:1:0}
SkipPreGame: true
WithSeatOrder: 1234
WithLiveSeats: 1234
WithActivePlayer: 1
WithGamePhase: ActionPhase
WithP1GlobalEffect: SWU_MODE_TEAMS
WithP1Resources: 8
WithP2GroundArena: [SOR_145:0:2]
WithP3GroundArena: [SOR_145:0:2]
WithP4GroundArena: [SOR_145:0:2]

## WHEN
- P1>DeployLeader
- P1>AnswerDecision:p4GroundArena-0

## EXPECT
P4GROUNDARENACOUNT:0
P1GROUNDARENACOUNT:2

---

# SeatMatrix_Seat2_Pool

## GIVEN
CommonSetup4P: bbk/bbk/bbk/bbk/{theirLeader:SOR_006:1:0}
SkipPreGame: true
WithSeatOrder: 1234
WithLiveSeats: 1234
WithActivePlayer: 2
WithGamePhase: ActionPhase
WithP1GlobalEffect: SWU_MODE_TEAMS
WithP2Resources: 8
WithP1GroundArena: [SOR_145:0:2]
WithP3GroundArena: [SOR_145:0:2]
WithP4GroundArena: [SOR_145:0:2]

## WHEN
- P2>DeployLeader

## EXPECT
P2HASDECISION
P2SELECTABLEEXACT:p1GroundArena-0&p3GroundArena-0&p4GroundArena-0

---

# SeatMatrix_Seat2_Takes1

## GIVEN
CommonSetup4P: bbk/bbk/bbk/bbk/{theirLeader:SOR_006:1:0}
SkipPreGame: true
WithSeatOrder: 1234
WithLiveSeats: 1234
WithActivePlayer: 2
WithGamePhase: ActionPhase
WithP1GlobalEffect: SWU_MODE_TEAMS
WithP2Resources: 8
WithP1GroundArena: [SOR_145:0:2]
WithP3GroundArena: [SOR_145:0:2]
WithP4GroundArena: [SOR_145:0:2]

## WHEN
- P2>DeployLeader
- P2>AnswerDecision:p1GroundArena-0

## EXPECT
P1GROUNDARENACOUNT:0
P2GROUNDARENACOUNT:2

---

# SeatMatrix_Seat2_Takes3

## GIVEN
CommonSetup4P: bbk/bbk/bbk/bbk/{theirLeader:SOR_006:1:0}
SkipPreGame: true
WithSeatOrder: 1234
WithLiveSeats: 1234
WithActivePlayer: 2
WithGamePhase: ActionPhase
WithP1GlobalEffect: SWU_MODE_TEAMS
WithP2Resources: 8
WithP1GroundArena: [SOR_145:0:2]
WithP3GroundArena: [SOR_145:0:2]
WithP4GroundArena: [SOR_145:0:2]

## WHEN
- P2>DeployLeader
- P2>AnswerDecision:p3GroundArena-0

## EXPECT
P3GROUNDARENACOUNT:0
P2GROUNDARENACOUNT:2

---

# SeatMatrix_Seat2_Takes4

## GIVEN
CommonSetup4P: bbk/bbk/bbk/bbk/{theirLeader:SOR_006:1:0}
SkipPreGame: true
WithSeatOrder: 1234
WithLiveSeats: 1234
WithActivePlayer: 2
WithGamePhase: ActionPhase
WithP1GlobalEffect: SWU_MODE_TEAMS
WithP2Resources: 8
WithP1GroundArena: [SOR_145:0:2]
WithP3GroundArena: [SOR_145:0:2]
WithP4GroundArena: [SOR_145:0:2]

## WHEN
- P2>DeployLeader
- P2>AnswerDecision:p4GroundArena-0

## EXPECT
P4GROUNDARENACOUNT:0
P2GROUNDARENACOUNT:2

---

# SeatMatrix_Seat3_Pool

## GIVEN
CommonSetup4P: bbk/bbk/bbk/bbk/{}
SkipPreGame: true
WithSeatOrder: 1234
WithLiveSeats: 1234
WithActivePlayer: 3
WithGamePhase: ActionPhase
WithP1GlobalEffect: SWU_MODE_TEAMS
WithP3Resources: 8
WithP3Leader: SOR_006:1:0
WithP1GroundArena: [SOR_145:0:2]
WithP2GroundArena: [SOR_145:0:2]
WithP4GroundArena: [SOR_145:0:2]

## WHEN
- P3>DeployLeader

## EXPECT
P3HASDECISION
P3SELECTABLEEXACT:p1GroundArena-0&p2GroundArena-0&p4GroundArena-0

---

# SeatMatrix_Seat3_Takes1

## GIVEN
CommonSetup4P: bbk/bbk/bbk/bbk/{}
SkipPreGame: true
WithSeatOrder: 1234
WithLiveSeats: 1234
WithActivePlayer: 3
WithGamePhase: ActionPhase
WithP1GlobalEffect: SWU_MODE_TEAMS
WithP3Resources: 8
WithP3Leader: SOR_006:1:0
WithP1GroundArena: [SOR_145:0:2]
WithP2GroundArena: [SOR_145:0:2]
WithP4GroundArena: [SOR_145:0:2]

## WHEN
- P3>DeployLeader
- P3>AnswerDecision:p1GroundArena-0

## EXPECT
P1GROUNDARENACOUNT:0
P3GROUNDARENACOUNT:2

---

# SeatMatrix_Seat3_Takes2

## GIVEN
CommonSetup4P: bbk/bbk/bbk/bbk/{}
SkipPreGame: true
WithSeatOrder: 1234
WithLiveSeats: 1234
WithActivePlayer: 3
WithGamePhase: ActionPhase
WithP1GlobalEffect: SWU_MODE_TEAMS
WithP3Resources: 8
WithP3Leader: SOR_006:1:0
WithP1GroundArena: [SOR_145:0:2]
WithP2GroundArena: [SOR_145:0:2]
WithP4GroundArena: [SOR_145:0:2]

## WHEN
- P3>DeployLeader
- P3>AnswerDecision:p2GroundArena-0

## EXPECT
P2GROUNDARENACOUNT:0
P3GROUNDARENACOUNT:2

---

# SeatMatrix_Seat3_Takes4

## GIVEN
CommonSetup4P: bbk/bbk/bbk/bbk/{}
SkipPreGame: true
WithSeatOrder: 1234
WithLiveSeats: 1234
WithActivePlayer: 3
WithGamePhase: ActionPhase
WithP1GlobalEffect: SWU_MODE_TEAMS
WithP3Resources: 8
WithP3Leader: SOR_006:1:0
WithP1GroundArena: [SOR_145:0:2]
WithP2GroundArena: [SOR_145:0:2]
WithP4GroundArena: [SOR_145:0:2]

## WHEN
- P3>DeployLeader
- P3>AnswerDecision:p4GroundArena-0

## EXPECT
P4GROUNDARENACOUNT:0
P3GROUNDARENACOUNT:2

---

# SeatMatrix_Seat4_Pool

## GIVEN
CommonSetup4P: bbk/bbk/bbk/bbk/{}
SkipPreGame: true
WithSeatOrder: 1234
WithLiveSeats: 1234
WithActivePlayer: 4
WithGamePhase: ActionPhase
WithP1GlobalEffect: SWU_MODE_TEAMS
WithP4Resources: 8
WithP4Leader: SOR_006:1:0
WithP1GroundArena: [SOR_145:0:2]
WithP2GroundArena: [SOR_145:0:2]
WithP3GroundArena: [SOR_145:0:2]

## WHEN
- P4>DeployLeader

## EXPECT
P4HASDECISION
P4SELECTABLEEXACT:p1GroundArena-0&p2GroundArena-0&p3GroundArena-0

---

# SeatMatrix_Seat4_Takes1

## GIVEN
CommonSetup4P: bbk/bbk/bbk/bbk/{}
SkipPreGame: true
WithSeatOrder: 1234
WithLiveSeats: 1234
WithActivePlayer: 4
WithGamePhase: ActionPhase
WithP1GlobalEffect: SWU_MODE_TEAMS
WithP4Resources: 8
WithP4Leader: SOR_006:1:0
WithP1GroundArena: [SOR_145:0:2]
WithP2GroundArena: [SOR_145:0:2]
WithP3GroundArena: [SOR_145:0:2]

## WHEN
- P4>DeployLeader
- P4>AnswerDecision:p1GroundArena-0

## EXPECT
P1GROUNDARENACOUNT:0
P4GROUNDARENACOUNT:2

---

# SeatMatrix_Seat4_Takes2

## GIVEN
CommonSetup4P: bbk/bbk/bbk/bbk/{}
SkipPreGame: true
WithSeatOrder: 1234
WithLiveSeats: 1234
WithActivePlayer: 4
WithGamePhase: ActionPhase
WithP1GlobalEffect: SWU_MODE_TEAMS
WithP4Resources: 8
WithP4Leader: SOR_006:1:0
WithP1GroundArena: [SOR_145:0:2]
WithP2GroundArena: [SOR_145:0:2]
WithP3GroundArena: [SOR_145:0:2]

## WHEN
- P4>DeployLeader
- P4>AnswerDecision:p2GroundArena-0

## EXPECT
P2GROUNDARENACOUNT:0
P4GROUNDARENACOUNT:2

---

# SeatMatrix_Seat4_Takes3

## GIVEN
CommonSetup4P: bbk/bbk/bbk/bbk/{}
SkipPreGame: true
WithSeatOrder: 1234
WithLiveSeats: 1234
WithActivePlayer: 4
WithGamePhase: ActionPhase
WithP1GlobalEffect: SWU_MODE_TEAMS
WithP4Resources: 8
WithP4Leader: SOR_006:1:0
WithP1GroundArena: [SOR_145:0:2]
WithP2GroundArena: [SOR_145:0:2]
WithP3GroundArena: [SOR_145:0:2]

## WHEN
- P4>DeployLeader
- P4>AnswerDecision:p3GroundArena-0

## EXPECT
P3GROUNDARENACOUNT:0
P4GROUNDARENACOUNT:2
