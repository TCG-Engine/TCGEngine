# ThreeSeat_ObiWansController_CanPlayTheMilledCard
#// SEC_205 Obi-Wan Kenobi: "you MAY PLAY that card from their discard pile" — the permission belongs to
#// Obi-Wan's CONTROLLER ALONE. CONTROL arm of the P-43 report: at three seats seat 1 (Obi-Wan's controller)
#// hits seat 2's base, the top of seat 2's deck (SOR_095, cost 2) is discarded, and seat 1 plays it from
#// seat 2's pile. Without this arm, the bystander arm below could "pass" just because nothing is playable.
## GIVEN
CommonSetup3P: ygk/ygk/ygk
SkipPreGame: true
WithActivePlayer: 1
WithGamePhase: ActionPhase
WithP1GroundArena: SEC_205:1:0
WithP1Resources: 2
WithP3Resources: 2
WithP2Deck: [SOR_095 SOR_095 SOR_095]
WithP3Deck: [SOR_095 SOR_095 SOR_095]
## WHEN
- P1>AttackGroundArena:0:P2B
- P1>PlayFromOpponentDiscard:P2:0
## EXPECT
P2BASEDMG:4
P1GROUNDARENACOUNT:2
P1GROUNDARENAUNIT:1:CARDID:SOR_095
P2DISCARDCOUNT:0

---

# ThreeSeat_ABystanderSeat_CannotPlayTheMilledCard
#// THE P-43 BUG ("other players can play the discarded cards"). Same board; after seat 1 hits seat 2's base
#// the milled SOR_095 sits in seat 2's discard. Seat 1 does NOT play it. Seat 3 — a bystander with exactly
#// the 2 resources needed — tries to play it from seat 2's pile on its own turn. The stamp carried no grantee
#// seat, so the "any opponent of the pile's owner" reading let it through. It must be refused: the card
#// stays in seat 2's discard and seat 3 gets nothing.
## GIVEN
CommonSetup3P: ygk/ygk/ygk
SkipPreGame: true
WithActivePlayer: 1
WithGamePhase: ActionPhase
WithP1GroundArena: SEC_205:1:0
WithP3Resources: 2
WithP2Deck: [SOR_095 SOR_095 SOR_095]
## WHEN
- P1>AttackGroundArena:0:P2B
- P1>Pass
- P2>Pass
- P3>PlayFromOpponentDiscard:P2:0
## EXPECT
P2BASEDMG:4
P2DISCARDCOUNT:1
P3GROUNDARENACOUNT:0
P3RESAVAILABLE:2
