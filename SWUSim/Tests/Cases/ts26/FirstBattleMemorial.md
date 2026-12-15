# EpicExpPerLeaderUnit
#// TS26_09 First Battle Memorial (Base, Vigilance) — Epic Action: for each friendly leader unit, give an
#// Experience token to a unit. With one deployed leader unit, give 1 Experience to SEC_080 (3 → 4 power).
## GIVEN
CommonSetup: bbw/rrk/{myBase:TS26_09;myLeaderDeployed:true}
SkipPreGame: true
P1OnlyActions: true
WithP1GroundArena: SEC_080:1:0
## WHEN
- P1>UseBaseAbility
- P1>AnswerDecision:myGroundArena-0
## EXPECT
P1GROUNDARENAUNIT:0:POWER:4
P1BASE:EPICUSED

---

# NoFriendlyLeaderUnitsMeansNoExperience
#// TS26_09 First Battle Memorial — "FOR EACH friendly LEADER UNIT". With the leader undeployed the count
#// is zero, so the Epic Action raises no offer and SEC_080 stays at its printed 3 power.

## GIVEN
CommonSetup: bbw/rrk/{myBase:TS26_09}
SkipPreGame: true
P1OnlyActions: true
WithP1GroundArena: SEC_080:1:0

## WHEN
- P1>UseBaseAbility

## EXPECT
P1GROUNDARENAUNIT:0:POWER:3
P1NODECISION

---

# TeamSuns_TheTEAMMATESLeaderUnitCounts
#// Bug report P-59 (Team Suns game 13988): "Experience awarded did not include friendly leaders controlled
#// by teammates." ⚠ USER RULING 2026-08-26: "for each FRIENDLY leader unit" spans the TEAM (the same ruling
#// Dooku's Palace / Sundari Palace already follow — this base was missed by that audit too). The count read
#// GetUnitsInPlay($player), i.e. only the activating seat's own board.
#// Seat 1 has NO leader unit of its own; seat 3 (its teammate) has one deployed. So the whole count comes
#// from across the table: exactly one Experience token is offered, and SEC_080 goes 3 → 4 power.

## GIVEN
CommonSetup: bbw/rrk/{myBase:TS26_09}
SkipPreGame: true
P1OnlyActions: true
WithTeams: true
WithP3Base: SOR_019:0
WithP4Base: SOR_019:0
WithP3Leader: SHD_014:1:1
WithP1GroundArena: SEC_080:1:0

## WHEN
- P1>UseBaseAbility
- P1>AnswerDecision:myGroundArena-0

## EXPECT
SEATCOUNT:4
P1GROUNDARENAUNIT:0:POWER:4
P1NODECISION

---

# TeamSuns_AnENEMYLeaderUnitDoesNotCount
#// The other half of the pool: the team span must not become "every seat". Same 4-seat board, but the
#// deployed leader belongs to seat 2 — an ENEMY. Seat 1 still has no friendly leader unit, so the Epic
#// Action offers nothing and SEC_080 stays at 3.

## GIVEN
CommonSetup: bbw/rrk/{myBase:TS26_09;theirLeaderDeployed:true}
SkipPreGame: true
P1OnlyActions: true
WithTeams: true
WithP3Base: SOR_019:0
WithP4Base: SOR_019:0
WithP1GroundArena: SEC_080:1:0

## WHEN
- P1>UseBaseAbility

## EXPECT
SEATCOUNT:4
P1GROUNDARENAUNIT:0:POWER:3
P1NODECISION
