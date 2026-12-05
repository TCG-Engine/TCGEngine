# Bolster_Accept_DefeatsTheBolsterUnitAndGivesTwoExperience
#// BOLSTER N (SKY, spec 2026-12-05): "When another friendly unit enters play, you MAY defeat this unit. If you do, give N
#// Experience tokens to the new unit." Optional, and it is a trigger ordered in the entering unit's entry window.
#// Bolster unit: SKY_212 Luke (Bolster 2). Entering unit: a vanilla Battlefield Marine (no entry trigger of its own).
#// COVERAGE: offer=n/a decline=Bolster_Decline boundary=n/a control=n/a reqboundary=n/a modes=1v1,ts-team

## GIVEN
CommonSetup: ggw/rrk/{myResources:2;handCardIds:SOR_095}
P1OnlyActions: true
WithP1GroundArena: SKY_212:1:0

## WHEN
- P1>PlayHand:0
- P1>AnswerDecision:YES

## EXPECT
P1GROUNDARENACOUNT:1
P1GROUNDARENAUNIT:0:CARDID:SOR_095
P1GROUNDARENAUNIT:0:UPGRADECOUNT:2
P1DISCARDCOUNT:1
P1DISCARDUNIT:0:CARDID:SKY_212
LOGCONTAINS:bolsters

---

# Bolster_Decline_NothingHappens
## GIVEN
CommonSetup: ggw/rrk/{myResources:2;handCardIds:SOR_095}
P1OnlyActions: true
WithP1GroundArena: SKY_212:1:0

## WHEN
- P1>PlayHand:0
- P1>AnswerDecision:NO

## EXPECT
P1GROUNDARENACOUNT:2
P1GROUNDARENAUNIT:0:CARDID:SKY_212
P1GROUNDARENAUNIT:1:CARDID:SOR_095
P1GROUNDARENAUNIT:1:UPGRADECOUNT:0
P1DISCARDCOUNT:0
P1NODECISION

---

# Bolster_KeywordValue_IsTwo
## GIVEN
CommonSetup: ggw/rrk
WithP1GroundArena: SKY_212:1:0

## EXPECT
P1GROUNDARENAUNIT:0:HASKEYWORD:Bolster
P1GROUNDARENAUNIT:0:KEYWORDVALUE:Bolster:2

---

# Bolster_NotOnTheBolsterUnitsOwnEntry
#// "ANOTHER friendly unit": playing Luke himself offers no Bolster (his only entry trigger is his own When Played, an arena
#// choice). No Bolster YESNO is pending.

## GIVEN
CommonSetup: yyw/rrk/{myResources:3;handCardIds:SKY_212}
P1OnlyActions: true

## WHEN
- P1>PlayHand:0

## EXPECT
P1DECISIONTYPE:OPTIONCHOOSE

---

# Bolster_NotForAnEnemyUnit
#// "friendly": an opponent's unit entering play never offers P1's Bolster unit anything.

## GIVEN
CommonSetup: rrk/ggw/{theirResources:2;theirhandCardIds:SOR_095}
WithActivePlayer: 2
P2OnlyActions: true
WithP1GroundArena: SKY_212:1:0

## WHEN
- P2>PlayHand:0

## EXPECT
P1NODECISION
P2NODECISION
P1GROUNDARENAUNIT:0:CARDID:SKY_212

---

# Bolster_OrderedWithTheEntryTrigger_BolsterFirst
#// Bolster is ORDERED in the entering unit's window (owner, 2026-12-05). Crafty Smuggler (Shielded) enters with two triggers:
#// its own Shielded and the Bolster. Resolving Bolster first, the Experience tokens and the Shield both end up on it.

## GIVEN
CommonSetup: yyw/rrk/{myResources:2;handCardIds:SOR_207}
P1OnlyActions: true
WithP1GroundArena: SKY_212:1:0

## WHEN
- P1>PlayHand:0
- P1>AnswerDecision:EffectStack-1
- P1>AnswerDecision:YES

## EXPECT
P1GROUNDARENACOUNT:1
P1GROUNDARENAUNIT:0:CARDID:SOR_207
P1GROUNDARENAUNIT:0:SHIELDCOUNT:1
P1GROUNDARENAUNIT:0:UPGRADECOUNT:3

---

# Bolster_BolsterUnitGone_Fizzles
#// REVIEW FOCUS 1 — Death Trooper's When Played (2 damage to a friendly ground unit) is ordered BEFORE Bolster and kills the
#// 1-HP-left Luke, so when Bolster resolves its unit is gone: no prompt, no Experience on the new unit.

## GIVEN
CommonSetup: bbk/rrk/{myResources:3;handCardIds:SOR_033}
P1OnlyActions: true
WithP1GroundArena: SKY_212:1:2
WithP2GroundArena: SOR_046:1:0

## WHEN
- P1>PlayHand:0
- P1>AnswerDecision:EffectStack-0
- P1>AnswerDecision:myGroundArena-0
- P1>AnswerDecision:theirGroundArena-0

## EXPECT
P1NODECISION
P1GROUNDARENACOUNT:1
P1GROUNDARENAUNIT:0:CARDID:SOR_033
P1GROUNDARENAUNIT:0:UPGRADECOUNT:0
P1DISCARDUNIT:0:CARDID:SKY_212

---

# Bolster_TwoBolsterUnits_EachOffersItsOwnBolster
#// REVIEW FOCUS 3 — two Bolster units, one entry: two offers. Accepting both defeats both and gives 2+2 = 4 Experience.
#// (Two Lukes are placed by the fixture; uniqueness is not enforced at fixture time.)

## GIVEN
CommonSetup: ggw/rrk/{myResources:2;handCardIds:SOR_095}
P1OnlyActions: true
WithP1GroundArena: [SKY_212:1:0 SKY_212:1:0]

## WHEN
- P1>PlayHand:0
- P1>AnswerDecision:EffectStack-0
- P1>AnswerDecision:YES
- P1>AnswerDecision:YES

## EXPECT
P1GROUNDARENACOUNT:1
P1GROUNDARENAUNIT:0:UPGRADECOUNT:4
P1DISCARDCOUNT:2

---

# Bolster_NotOnAPilotPlay_ThePilotNeverEntersPlayAsAUnit
#// A Pilot played as an UPGRADE is not "a unit entering play" (owner, 2026-12-05) — no Bolster offer.

## GIVEN
CommonSetup: bbk/bbk/{myLeader:SOR_001;myBase:SOR_019;theirLeader:SOR_001;theirBase:SOR_019}
SkipPreGame: true
WithActivePlayer: 1
WithInitiativePlayer: 2
WithInitiativeClaimed: true
WithP1Resources: 3
WithP1Hand: JTL_035
WithP1SpaceArena: SOR_225:1:0
WithP1GroundArena: SKY_212:1:0

## WHEN
- P1>PlayHand:0
- P1>AnswerDecision:Pilot

## EXPECT
P1SPACEARENAUNIT:0:UPGRADECOUNT:1
P1GROUNDARENAUNIT:0:CARDID:SKY_212
P1NODECISION

---

# Bolster_NewUnitGone_FizzlesAndKeepsTheBolsterUnit
#// REVIEW FOCUS 2 — the ENTERING unit leaves before Bolster resolves: Admiral Ackbar's When Played ("you may defeat this unit")
#// is ordered first and he defeats himself, so Bolster's new unit is gone — it fizzles and Luke is NOT defeated for nothing.

## GIVEN
CommonSetup: ggw/rrk/{myResources:5;handCardIds:ASH_110}
P1OnlyActions: true
WithP1GroundArena: SKY_212:1:0

## WHEN
- P1>PlayHand:0
- P1>AnswerDecision:EffectStack-0
- P1>AnswerDecision:YES

## EXPECT
P1NODECISION
P1GROUNDARENACOUNT:1
P1GROUNDARENAUNIT:0:CARDID:SKY_212
P1GROUNDARENAUNIT:0:UPGRADECOUNT:0

---

# Bolster_StacksAdditively_PrintedPlusGranted
#// Two instances of Bolster sum (spec call 3, like Raid/Restore): printed 2 + a granted Bolster 3 = 5.

## GIVEN
CommonSetup: ggw/rrk
WithP1GroundArena: SKY_212:1:0:BOLSTER-3

## EXPECT
P1GROUNDARENAUNIT:0:KEYWORDVALUE:Bolster:5

---

# Bolster_TeamSuns_ATeammatesBolsterUnitIsOfferedToTheTeammate
#// "friendly" = the entering unit's TEAM. P1 (team {1,3}) plays a Marine; P3's Luke gets the offer and P3 answers.

## GIVEN
CommonSetup: ggw/rrk
SkipPreGame: true
WithTeams: true
WithActivePlayer: 1
WithGamePhase: ActionPhase
WithP3Base: SOR_019:0
WithP4Base: SOR_019:0
WithP1Resources: 2
WithP1Hand: SOR_095
WithP3GroundArena: SKY_212:1:0

## WHEN
- P1>PlayHand:0
- P3>Pass
- P3>AnswerDecision:YES

## EXPECT
SEATCOUNT:4
P1GROUNDARENAUNIT:0:CARDID:SOR_095
P1GROUNDARENAUNIT:0:UPGRADECOUNT:2
P3GROUNDARENACOUNT:0

---

# Bolster_TheDefeatIsReal_TheBolsterUnitsWhenDefeatedFires
#// Bolster "defeats this unit" — a REAL defeat. Moff Gideon (ASH_097, granted Bolster 1 by the fixture) has "When Defeated: you may
#// return a non-unique Imperial unit from your discard pile to your hand": bolstering with him fires it.

## GIVEN
CommonSetup: ggw/rrk/{myResources:2;handCardIds:SOR_095}
P1OnlyActions: true
WithP1GroundArena: ASH_097:1:0:BOLSTER-1
WithP1Discard: SEC_080

## WHEN
- P1>PlayHand:0
- P1>AnswerDecision:YES
- P1>AnswerDecision:myDiscard-0

## EXPECT
P1GROUNDARENAUNIT:0:CARDID:SOR_095
P1GROUNDARENAUNIT:0:UPGRADECOUNT:1
P1HANDCOUNT:1
P1DISCARDUNIT:0:CARDID:ASH_097

---

# Bolster_OnALeaderDeploy_TheDeployedLeaderUnitEntersPlay
#// A deployed leader is a unit ENTERING play (it is not a play, but it is an entry): the Bolster unit gets an offer.

## GIVEN
CommonSetup: bbw/rrk/{myResources:6;myLeader:SOR_005}
P1OnlyActions: true
WithP1GroundArena: SKY_212:1:0

## WHEN
- P1>DeployLeader
- P1>AnswerDecision:YES

## EXPECT
P1GROUNDARENACOUNT:1
P1GROUNDARENAUNIT:0:CARDID:SOR_005
P1GROUNDARENAUNIT:0:UPGRADECOUNT:2

---

# Bolster_OnTokenCreated_SingleToken
#// A CREATED token unit enters play too (it is not played, but it is an entry). Covering the Wing (JTL_076) creates one X-Wing
#// token; Luke's Bolster is offered for it. (The card's own "you may give a Shield token to another unit" is declined first.)

## GIVEN
CommonSetup: bbw/rrk/{myResources:2;handCardIds:JTL_076}
P1OnlyActions: true
WithP1GroundArena: SKY_212:1:0

## WHEN
- P1>PlayHand:0
- P1>AnswerDecision:-
- P1>AnswerDecision:YES

## EXPECT
P1GROUNDARENACOUNT:0
P1SPACEARENACOUNT:1
P1SPACEARENAUNIT:0:CARDID:JTL_T02
P1SPACEARENAUNIT:0:UPGRADECOUNT:2
P1DISCARDCOUNT:2
P1DISCARDUNIT:0:CARDID:JTL_076
P1DISCARDUNIT:1:CARDID:SKY_212

---

# Bolster_TwoTokensFromOneEffect_OneOrderingWindow
#// SPEC CALL 2 — Droid Deployment creates TWO Battle Droid tokens in ONE instruction. Luke's two Bolster triggers (one per token)
#// collect into ONE window: a single "choose the trigger to resolve" prompt, then the first resolved Bolster defeats Luke, and the
#// second FIZZLES (his unit is gone) — no second prompt.

## GIVEN
CommonSetup: bbk/rrk/{myResources:2;handCardIds:TWI_237}
P1OnlyActions: true
WithP1GroundArena: SKY_212:1:0

## WHEN
- P1>PlayHand:0
- P1>AnswerDecision:EffectStack-0
- P1>AnswerDecision:YES

## EXPECT
P1NODECISION
P1GROUNDARENACOUNT:2
P1GROUNDARENAUNIT:0:CARDID:TWI_T01
P1GROUNDARENAUNIT:0:UPGRADECOUNT:2
P1GROUNDARENAUNIT:1:CARDID:TWI_T01
P1GROUNDARENAUNIT:1:UPGRADECOUNT:0
P1DISCARDCOUNT:2
P1DISCARDUNIT:0:CARDID:TWI_237
P1DISCARDUNIT:1:CARDID:SKY_212

---

# Bolster_TokenWithAmbush_BolsterFirst_TheExperienceLandsBeforeTheAttack
#// A created X-Wing token under Wedge (SOR_100: friendly Vehicles +1/+1 and Ambush) enters with TWO triggers — its Ambush and
#// Luke's Bolster — in ONE ordering window (owner: the Bolster goes in the bag after the token enters play). Bolster first: the
#// token is 3/3 (+1/+1) + 2 Experience = 5 power when it Ambushes, so the Frigate (4/7) takes 5.

## GIVEN
CommonSetup: bbw/rrk/{myResources:2;handCardIds:JTL_076}
P1OnlyActions: true
WithP1GroundArena: [SOR_100:1:0 SKY_212:1:0]
WithP2SpaceArena: JTL_069:1:0

## WHEN
- P1>PlayHand:0
- P1>AnswerDecision:EffectStack-1
- P1>AnswerDecision:-
- P1>AnswerDecision:YES
- P1>AnswerDecision:YES

## EXPECT
P2SPACEARENAUNIT:0:DAMAGE:5

---

# Bolster_TokenWithAmbush_AmbushFirst_TheTokenAttacksWithoutTheExperience
#// The same board, the other order: Ambush resolves first, so the token attacks as a plain 3/3 and the Frigate takes 3 (the
#// Bolster resolves afterwards, giving the Experience too late to matter for that attack).

## GIVEN
CommonSetup: bbw/rrk/{myResources:2;handCardIds:JTL_076}
P1OnlyActions: true
WithP1GroundArena: [SOR_100:1:0 SKY_212:1:0]
WithP2SpaceArena: JTL_069:1:0

## WHEN
- P1>PlayHand:0
- P1>AnswerDecision:EffectStack-0
- P1>AnswerDecision:-
- P1>AnswerDecision:YES
- P1>AnswerDecision:YES

## EXPECT
P2SPACEARENAUNIT:0:DAMAGE:3

---

# Bolster_OnRescue_ARescuedCaptiveEntersPlay
#// CR 8.34.3: a rescued unit is "considered to enter play", so Bolster is offered for it. P1's Consular Security Force defeats P2's
#// captor (Death Star Stormtrooper), freeing P1's Marine; Luke offers to bolster it.

## GIVEN
CommonSetup: ggw/rrk
P1OnlyActions: true
WithP1GroundArena: [SKY_212:1:0 SOR_046:1:0]
WithP2GroundArena: SOR_128:1:0
WithP2GroundArenaCaptive: 0:SOR_095

## WHEN
- P1>AttackGroundArena:1:0
- P1>AnswerDecision:YES

## EXPECT
P2GROUNDARENACOUNT:0
P1GROUNDARENACOUNT:2
P1GROUNDARENAUNIT:0:CARDID:SOR_046
P1GROUNDARENAUNIT:1:CARDID:SOR_095
P1GROUNDARENAUNIT:1:UPGRADECOUNT:2
P1DISCARDUNIT:0:CARDID:SKY_212

---

# Bolster_OnRescue_TwoCaptivesOneOrderingWindow
#// One host, TWO captives freed by the same defeat: two Bolster triggers collect into ONE ordering window (spec call 2, as for
#// tokens). The first resolved defeats Luke; the second fizzles — no second prompt.

## GIVEN
CommonSetup: ggw/rrk
P1OnlyActions: true
WithP1GroundArena: [SKY_212:1:0 SOR_046:1:0]
WithP2GroundArena: SOR_128:1:0
WithP2GroundArenaCaptive: 0:SOR_095
WithP2GroundArenaCaptive: 0:SEC_080

## WHEN
- P1>AttackGroundArena:1:0
- P1>AnswerDecision:EffectStack-0
- P1>AnswerDecision:YES

## EXPECT
P1NODECISION
P1GROUNDARENACOUNT:3
P1DISCARDUNIT:0:CARDID:SKY_212
#// WHICH captive got the Experience proves the ordering window existed: EffectStack-0 is the FIRST captive's trigger (the Marine).
P1GROUNDARENAUNIT:1:CARDID:SOR_095
P1GROUNDARENAUNIT:1:UPGRADECOUNT:2
P1GROUNDARENAUNIT:2:CARDID:SEC_080
P1GROUNDARENAUNIT:2:UPGRADECOUNT:0

---

# Bolster_OnRescue_EffectDefeat_TwoCaptivesOneOrderingWindow
#// The same two-captive rescue through an EFFECT defeat (Vanquish → SWUDefeatUnit → SWURescueCaptivesOf), where no other trigger
#// batch is open: the two Bolster triggers still collect into ONE ordering window (the rescue loop is a batch), the first defeats
#// Luke and the second fizzles.

## GIVEN
CommonSetup: bbw/rrk/{myResources:8;handCardIds:SOR_078}
P1OnlyActions: true
WithP1GroundArena: SKY_212:1:0
WithP2GroundArena: SOR_128:1:0
WithP2GroundArenaCaptive: 0:SOR_095
WithP2GroundArenaCaptive: 0:SEC_080

## WHEN
- P1>PlayHand:0
- P1>AnswerDecision:theirGroundArena-0
- P1>AnswerDecision:EffectStack-0
- P1>AnswerDecision:YES

## EXPECT
P1NODECISION
P1GROUNDARENACOUNT:2
P1DISCARDCOUNT:2
P1DISCARDUNIT:1:CARDID:SKY_212
#// WHICH captive got the Experience proves the ordering window existed (EffectStack-0 = the first captive's trigger).
P1GROUNDARENAUNIT:0:CARDID:SOR_095
P1GROUNDARENAUNIT:0:UPGRADECOUNT:2
P1GROUNDARENAUNIT:1:CARDID:SEC_080
P1GROUNDARENAUNIT:1:UPGRADECOUNT:0
