# Private_OpponentsMove_AsksFirst
#// Owner ruling 2026-12-23: in a PRIVATE game, undoing your own moves stays free, but undoing an opponent's move
#// needs their approval. P1's Undo would revert P2's play, so nothing changes yet. (A player's opponent was undoing
#// their leader action over and over in a private game.)
## GIVEN
CommonSetup: grw/brk/{myResources:12;theirResources:12}
WithPrivateGame: true
WithP1Hand: [SOR_095 SOR_095]
WithP2Hand: [SOR_095 SOR_095]
## WHEN
- P1>PlayHand:0
- P2>PlayHand:0
- P1>Undo
## EXPECT
P1GROUNDARENACOUNT:1
P2GROUNDARENACOUNT:1

---

# Private_OpponentsMove_Approved_IsUndoneAndNamed
#// The log says WHOSE move was undone.
## GIVEN
CommonSetup: grw/brk/{myResources:12;theirResources:12}
WithPrivateGame: true
WithP1Hand: [SOR_095 SOR_095]
WithP2Hand: [SOR_095 SOR_095]
## WHEN
- P1>PlayHand:0
- P2>PlayHand:0
- P1>Undo
- P2>ApproveUndo
## EXPECT
P1GROUNDARENACOUNT:1
P2GROUNDARENACOUNT:0
LASTLOGCONTAINS:P1 undid P2's action (approved by P2)

---

# Private_OpponentsMove_Denied_Stays
#// Deny keeps the move.
## GIVEN
CommonSetup: grw/brk/{myResources:12;theirResources:12}
WithPrivateGame: true
WithP1Hand: [SOR_095 SOR_095]
WithP2Hand: [SOR_095 SOR_095]
## WHEN
- P1>PlayHand:0
- P2>PlayHand:0
- P1>Undo
- P2>DenyUndo
## EXPECT
P1GROUNDARENACOUNT:1
P2GROUNDARENACOUNT:1
LOGCONTAINS:P2 denied P1's undo request

---

# Private_OwnMoves_StayFree_ButNotPastAnOpponentsMove
#// The first Undo takes back P1's own latest play at once; the second would reach P2's play, so it asks.
## GIVEN
CommonSetup: grw/brk/{myResources:12;theirResources:12}
WithPrivateGame: true
WithP1Hand: [SOR_095 SOR_095]
WithP2Hand: [SOR_095 SOR_095]
## WHEN
- P1>PlayHand:0
- P2>PlayHand:0
- P1>PlayHand:0
- P1>Undo
- P1>Undo
## EXPECT
P1GROUNDARENACOUNT:1
P2GROUNDARENACOUNT:1
P1HANDCOUNT:1

---

# Private_UndoPhase_AcrossAnOpponentsMove_AsksFirst
#// Undo Phase reaches back over P2's play, so it asks too.
## GIVEN
CommonSetup: grw/brk/{myResources:12;theirResources:12}
WithPrivateGame: true
WithP1Hand: [SOR_095 SOR_095]
WithP2Hand: [SOR_095 SOR_095]
## WHEN
- P1>PlayHand:0
- P2>PlayHand:0
- P1>UndoPhase
## EXPECT
P1GROUNDARENACOUNT:1
P2GROUNDARENACOUNT:1

---

# Private_PastRegroupResource_AsksFirst
#// Undoing back past the regroup resource step re-opens it for BOTH players, so it rewinds the opponent's resource
#// pick too. That step's undo point is filed under the initiative holder (P1 here), who must still ask.
## GIVEN
CommonSetup: grw/brk/{myResources:2;theirResources:2}
WithPrivateGame: true
WithInitiativePlayer: 1
WithP1Hand: [SOR_095 SOR_095]
WithP2Hand: [SOR_095 SOR_095]
WithP1Deck: [SOR_095 SOR_095 SOR_095 SOR_095]
WithP2Deck: [SOR_095 SOR_095 SOR_095 SOR_095]
## WHEN
- P1>Pass
- P2>Pass
- P1>AnswerDecision:myHand-0
- P2>AnswerDecision:myHand-0
- P1>Undo
## EXPECT
P1RESCOUNT:3
P2RESCOUNT:3
