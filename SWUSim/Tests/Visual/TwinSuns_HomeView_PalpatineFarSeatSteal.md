# VISUAL CHECK — Team Suns HOME view: Emperor Palpatine (SOR_006) taking control of a FAR seat's damaged unit
#
# Visual-only schema (Tests/Visual/ is not scanned by the regression endpoint). Driven by
# DevTools/ui-harness/swusim-palpatine-farseat-xbrowser.mjs in Chromium, Firefox and WebKit.
#
# WHY THIS EXISTS — Petranaki P-51 (game 11981, Team Suns): "Emperor Palpatine's Take Control ability was
# unable to resolve." The engine half is clean at every deployer/target seat pair (core-multiseat matrix, 16/16); this is the CLIENT
# half: P4 deploys, and every candidate sits on a seat that is a PREVIEW TILE on P4's home view.
#
# THE BOARD — P4 (Blue, with teammate P2) deploys Palpatine. Damaged non-leader units sit on P1 and P3 (the
# enemy Red team); P2's unit is undamaged and must NOT be offered. Two candidates → a real prompt.
# WHAT TO LOOK AT: P1 and P3 tiles glow (solid ring, unit-level); P2's does not; clicking P3's tile moves that
# unit to P4's board. Chromium + Firefox + WebKit.

## GIVEN
CommonSetup: rrk/bbw/{myLeader:IBH_053; myLeader2:SHD_011; theirLeader:SHD_007; theirLeader2:SHD_010}
WithSeatOrder: 1234
WithLiveSeats: 1234
WithGamePhase: ActionPhase
WithActivePlayer: 4
WithP1GlobalEffect: SWU_MODE_TEAMS
WithP4Resources: 8
WithP4Leader: SOR_006:1:0
WithP4Leader2: TWI_010
WithP4Base: SOR_026:0
WithP3Base: SOR_026:0
WithP3Leader:  SHD_014
WithP3Leader2: SHD_015
WithP1GroundArena: [SOR_145:0:2]
WithP2GroundArena: [SOR_046:1:0]
WithP3GroundArena: [SOR_145:0:2]

## WHEN
- P4>DeployLeader

## EXPECT
SEATCOUNT:4
P4HASDECISION
P4SELECTABLEEXACT:p1GroundArena-0&p3GroundArena-0
