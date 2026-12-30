# FinalClaim_BonusAttackWithOnAttack_EndsThePhase
#// The opponent has passed, so claiming the initiative ends the action phase, but Grogu's (ASH_155) bonus
#// attack holds that exit open and SWU_RETRY_ENDPHASE waits in P2's queue. An attacker with an On Attack
#// ability queues its combat resume at block 20. The retry used to sit at block 9, so it ran first, was
#// blocked by that resume, and re-queued itself in front of it again: an endless loop inside one request.
#// Sabine (SOR_142, 2 power) pings the base for 1 and then deals 2.
## GIVEN
CommonSetup2P: ygk/rgw
SkipPreGame: true
WithActivePlayer: 1
WithP2GroundArena: ASH_155:1:0
WithP2GroundArena: SOR_142:1:0
#// The regroup draws two cards per seat; an empty deck would deal base damage of its own.
WithP1Deck: SOR_046 SOR_046 SOR_046 SOR_046
WithP2Deck: SOR_046 SOR_046 SOR_046 SOR_046
## WHEN
- P1>Pass
- P2>Claim
- P2>AnswerDecision:myGroundArena-1
## EXPECT
P1BASEDMG:3
INITIATIVECOUNTER:P2_CLAIMED
PHASE:RES

---

# FinalClaim_BonusAttackWithOnAttackChoice_EndsThePhase
#// The same claim, with a prompt between the attack and its damage: Sabine attacks a unit and her ping
#// goes to the base. The phase still ends once, after combat (SOR_046 is 3/7 and defeats her).
## GIVEN
CommonSetup2P: ygk/rgw
SkipPreGame: true
WithActivePlayer: 1
WithP1GroundArena: SOR_046:1:0
WithP2GroundArena: ASH_155:1:0
WithP2GroundArena: SOR_142:1:0
WithP1Deck: SOR_046 SOR_046 SOR_046 SOR_046
WithP2Deck: SOR_046 SOR_046 SOR_046 SOR_046
## WHEN
- P1>Pass
- P2>Claim
- P2>AnswerDecision:myGroundArena-1
- P2>AnswerDecision:theirGroundArena-0
- P2>AnswerDecision:theirBase-0
## EXPECT
P1BASEDMG:1
P1GROUNDARENAUNIT:0:DAMAGE:2
P2GROUNDARENACOUNT:1
INITIATIVECOUNTER:P2_CLAIMED
PHASE:RES
