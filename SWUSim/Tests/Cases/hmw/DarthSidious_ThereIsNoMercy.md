# Front_CombatFourDamage_ExhaustToPing
#// HMW_011 Darth Sidious - There is No Mercy (Leader, [Aggression][Villainy], cost 6, 4/5 Ground,
#// Force/Sith, unique)
#// FRONT:    When you deal 4 or more damage to a unit or a base: You may exhaust this leader.
#//           If you do, deal 1 damage to a different unit or base.
#// EPIC:     Epic Action: If you control 6 or more resources, deploy this leader.  (the standard deploy
#//           line every leader carries — engine-generic, no card code)
#// DEPLOYED: Hidden · When you deal 4 or more damage to a unit or a base: You may deal 1 damage to a
#//           different unit or base.
#//
#// THE FIRST "WHEN YOU DEAL N OR MORE DAMAGE" OBSERVER IN THE ENGINE — nothing else in any set has this
#// trigger, so it needed a new collector wired into EVERY damage funnel (combat, ability, divided,
#// indirect, base). A path left unwired is a whole damage KIND the leader is blind to and no other test
#// would notice, which is why the funnels get one section each below.
#//
#// USER RULINGS (2026-08-21), none derivable from the printed text:
#//   1. COMBAT DAMAGE COUNTS (no "with an ability" qualifier).
#//   2. PER INSTANCE, NOT PER EVENT — "a unit", singular. 2+2 of a divided/indirect 4 triggers nothing;
#//      but ONE attack can fire it TWICE (the unit hit AND the Overwhelm excess into the base).
#//   3. YOUR OWN CARDS COUNT — "a unit or a base" names no controller.
#//
#// COVERAGE: offer=Front_OfferExcludesTheUnitThatWasDamaged (P1SELECTABLEEXACT) ·
#//           negative=Front_ThreeDamage_NoTriggerAtAll + Indirect_SplitTwoAndThree_DoesNOTTrigger ·
#//           boundary=Front_ThreeDamage_NoTriggerAtAll vs this section (3 vs 4, the PAIR) ·
#//           control=N/A (the trigger keys off the DEALER — the leader's own controller — and a leader
#//             cannot change control) · reqboundary=Front_AcrossTheRequestBoundary ·
#//           decline=Front_Declined_LeaderStaysREADY (+ the cannot-pay twin, Front_AlreadyExhausted)
#//
#// P1's 4-power Chain Code Collector attacks P2's 3/7: exactly 4 dealt to a unit → the offer appears.
#// P1 takes it, aiming the 1 at P2's base. The leader ends EXHAUSTED — that is the cost, and the only
#// thing that separates this side from the deployed one.

## GIVEN
CommonSetup: rrk/bbw/{myLeader:HMW_011}
WithActivePlayer: 1
WithP1GroundArena: SHD_216:1:0
WithP2GroundArena: SOR_046:1:0
WithP1Deck: [SOR_095 SOR_046 SEC_080]
WithP2Deck: [SOR_095 SOR_046 SEC_080]

## WHEN
- P1>AttackGroundArena:0:0
- P1>AnswerDecision:theirBase-0

## EXPECT
P2GROUNDARENAUNIT:0:DAMAGE:4
P2BASEDMG:1
P1LEADER0:EXHAUSTED

---

# Front_ThreeDamage_NoTriggerAtAll
#// BOUNDARY, low half — and the NEGATIVE that proves the threshold is load-bearing. A 3-power attacker
#// deals 3, which is under the bar: no offer, no ping, and the leader is untouched.
#// Pairs with the section above (exactly 4). The positive alone passes for ANY threshold value.

## GIVEN
CommonSetup: rrk/bbw/{myLeader:HMW_011}
WithActivePlayer: 1
WithP1GroundArena: SOR_095:1:0
WithP2GroundArena: SOR_046:1:0
WithP1Deck: [SOR_095 SOR_046 SEC_080]
WithP2Deck: [SOR_095 SOR_046 SEC_080]

## WHEN
- P1>AttackGroundArena:0:0

## EXPECT
P2GROUNDARENAUNIT:0:DAMAGE:3
P2BASEDMG:0
P1LEADER0:READY
P1NODECISION

---

# Front_Declined_LeaderStaysREADY
#// DECLINE. "You MAY exhaust this leader. If you do, …" — refusing costs nothing, so the leader must
#// still be READY afterwards and no damage is dealt. A cost paid before the choice would show here.

## GIVEN
CommonSetup: rrk/bbw/{myLeader:HMW_011}
WithActivePlayer: 1
WithP1GroundArena: SHD_216:1:0
WithP2GroundArena: SOR_046:1:0
WithP1Deck: [SOR_095 SOR_046 SEC_080]
WithP2Deck: [SOR_095 SOR_046 SEC_080]

## WHEN
- P1>AttackGroundArena:0:0
- P1>AnswerDecision:-

## EXPECT
P2GROUNDARENAUNIT:0:DAMAGE:4
P2BASEDMG:0
P1LEADER0:READY
P1NODECISION

---

# Front_AlreadyExhausted_NeverOffered
#// ⚠ CANNOT-PAY, which is NOT the same branch as decline. An exhausted leader cannot pay the cost, so
#// the reaction must not be offered AT ALL — an optional effect that could only waste an answer is a
#// fizzle-only offer, the shape that has produced real bugs elsewhere in this engine.
#// Same 4-damage attack as the first section, with the leader seeded exhausted.

## GIVEN
CommonSetup: rrk/bbw/{myLeader:HMW_011:0}
WithActivePlayer: 1
WithP1GroundArena: SHD_216:1:0
WithP2GroundArena: SOR_046:1:0
WithP1Deck: [SOR_095 SOR_046 SEC_080]
WithP2Deck: [SOR_095 SOR_046 SEC_080]

## WHEN
- P1>AttackGroundArena:0:0

## EXPECT
P2GROUNDARENAUNIT:0:DAMAGE:4
P2BASEDMG:0
P1NODECISION

---

# Front_OfferExcludesTheUnitThatWasDamaged
#// ⚠ THE OFFER CELL. "A DIFFERENT unit or base" — the pool is every unit and every base EXCEPT the one
#// that just took the 4. Asserted exactly, so a pool that is too WIDE (still containing the damaged
#// unit) fails as loudly as one that is too narrow.
#// ⚠ The attacker must SURVIVE for the pool to be interesting, so it is SOR_048 Vigilant Honor Guards
#//   (4/6) rather than a glass-cannon 4/2 — a dead attacker leaves the section unable to prove that a
#//   FRIENDLY unit is on the menu at all. The pool is: the attacker, the defender's ally, and both
#//   bases — but NOT theirGroundArena-0, which just took the hit.

## GIVEN
CommonSetup: rrk/bbw/{myLeader:HMW_011}
WithActivePlayer: 1
WithP1GroundArena: SOR_048:1:0
WithP2GroundArena: [SOR_046:1:0 SOR_095:1:0]
WithP1Deck: [SOR_095 SOR_046 SEC_080]
WithP2Deck: [SOR_095 SOR_046 SEC_080]

## WHEN
- P1>AttackGroundArena:0:0

## EXPECT
P1HASDECISION
P1SELECTABLEEXACT:myGroundArena-0&theirGroundArena-1&myBase-0&theirBase-0

---

# Deployed_NoExhaustCost_AndHasHidden
#// THE DEPLOYED SIDE, which is a SEPARATE ability set and clears the bar on its own. Same trigger, no
#// cost: a deployed Sidious pings without exhausting anything, and he keeps Hidden (generated from the
#// deploy text — the membership is a literal worth pinning).
#// P1's Chain Code Collector deals 4; the deployed leader unit is still READY afterwards.

## GIVEN
CommonSetup: rrk/bbw/{myLeader:HMW_011; myLeaderDeployed:true}
WithActivePlayer: 1
WithP1GroundArena: SHD_216:1:0
WithP2GroundArena: SOR_046:1:0
WithP1Deck: [SOR_095 SOR_046 SEC_080]
WithP2Deck: [SOR_095 SOR_046 SEC_080]

## WHEN
- P1>AttackGroundArena:0:0
- P1>AnswerDecision:theirBase-0

## EXPECT
P2BASEDMG:1
P1LEADER0DEPLOYED:true
P1LEADER0:READY

---

# Overwhelm_UnitHitAndBaseExcess_AreTWOSeparateTriggers
#// ⚠ RULING 2, the positive half. ONE attack, TWO qualifying instances: a 6-power Overwhelm attacker
#// into a 1-HP unit deals 6 to that unit (≥4) and spills 5 of excess into the base (≥4). Both are
#// separate damage instances, so a deployed (free) Sidious is offered TWICE.
#// This is also the section that proves the base funnel and the combat funnel are wired INDEPENDENTLY —
#// wire only one and exactly one of the two offers disappears.
#// HMW_051 Third Sister (6/3, Overwhelm) attacks a Death Star Stormtrooper (3/1).
#// ⚠ ORDER: the BASE trigger is collected first (SWUDealDamageToBase fires inside the attack) and the
#//   unit trigger second (the combat observer runs post-combat), so the FIRST offer is the one that
#//   excludes the base and the SECOND is the one that excludes the — by then defeated — unit. Answering
#//   both with theirBase-0 is therefore illegal on the first; it takes P1's own board instead.
#// Totals: 5 Overwhelm excess + 1 from the second ping = 6 on P2's base; the first ping lands on P1's.

## GIVEN
CommonSetup: rrk/bbw/{myLeader:HMW_011; myLeaderDeployed:true}
WithActivePlayer: 1
WithP1GroundArena: HMW_051:1:0
WithP2GroundArena: SOR_128:1:0
WithP1Deck: [SOR_095 SOR_046 SEC_080]
WithP2Deck: [SOR_095 SOR_046 SEC_080]

## WHEN
- P1>AttackGroundArena:0:0
- P1>AnswerDecision:myBase-0
- P1>AnswerDecision:theirBase-0

## EXPECT
P2BASEDMG:6
P1BASEDMG:1
P2GROUNDARENACOUNT:0
P1NODECISION

---

# Indirect_FourOnOneUnit_Triggers
#// THE INDIRECT FUNNEL, which writes ->Damage directly and bypasses the ability funnel entirely — a
#// whole damage KIND that is invisible unless wired separately (the JTL_177 shape).
#// P1 plays JTL_234 Torpedo Barrage (5 indirect at P2); P2 assigns 4 to their own unit and 1 to their
#// base. The 4 is one instance and P1's Sidious sees it.
#// ⚠ The DEALER is P1 (the ability's controller), even though P2 chose where it lands — CR 35.4.
#// ⚠ THE `P1>Drain` IS PART OF THE TEST, not padding. The indirect assignment finishes on P2's queue,
#//   which leaves P1 holding a LONE CUSTOM (the queued offer-builder) on an otherwise idle queue — and a
#//   lone CUSTOM on a player who is not otherwise acting never drains by itself. A real client polls its
#//   own queue every tick, so this resolves on its own in a live game; the harness needs the poll spelled
#//   out. Without it the pending decision is my un-drained CUSTOM (empty tooltip, empty target pool),
#//   which reads exactly like "the trigger never fired".

## GIVEN
CommonSetup: rrk/bbw/{myLeader:HMW_011; myLeaderDeployed:true; myResources:6}
WithActivePlayer: 1
WithP1Hand: JTL_234
WithP2GroundArena: SOR_046:1:0
WithP1Deck: [SOR_095 SOR_046 SEC_080]
WithP2Deck: [SOR_095 SOR_046 SEC_080]

## WHEN
- P1>PlayHand:0
- P1>AnswerDecision:Opponent
- P2>AnswerDecision:myGroundArena-0:4,myBase-0:1
- P1>Drain
- P1>AnswerDecision:theirBase-0

## EXPECT
P2GROUNDARENAUNIT:0:DAMAGE:4
P2BASEDMG:2

---

# Indirect_SplitTwoAndThree_DoesNOTTrigger
#// ⚠ RULING 2, the negative half — and the section the whole "per instance" reading rests on. The same
#// 5 indirect, assigned 2 to one unit and 3 to another: the EVENT total is 5 but no single unit was
#// dealt 4, and the text says "a unit", singular. No offer at all.
#// An implementation that summed the event instead of reading each hit passes every other section here.

## GIVEN
CommonSetup: rrk/bbw/{myLeader:HMW_011; myLeaderDeployed:true; myResources:6}
WithActivePlayer: 1
WithP1Hand: JTL_234
WithP2GroundArena: [SOR_046:1:0 SOR_046:1:0]
WithP1Deck: [SOR_095 SOR_046 SEC_080]
WithP2Deck: [SOR_095 SOR_046 SEC_080]

## WHEN
- P1>PlayHand:0
- P1>AnswerDecision:Opponent
- P2>AnswerDecision:myGroundArena-0:2,myGroundArena-1:3

## EXPECT
P2GROUNDARENAUNIT:0:DAMAGE:2
P2GROUNDARENAUNIT:1:DAMAGE:3
P2BASEDMG:0
P1NODECISION

---

# OperationCinder_ManyTriggers_EVENThoughItKillsSidious
#// ⚠ THE SECTION THE USER ASKED FOR, and the one that ties all three rulings together.
#// ASH_151 Operation Cinder: "Deal 5 damage to your base. Then, deal 5 damage to each unit."
#// With a DEPLOYED Sidious (4/5) that is FOUR qualifying instances, all dealt by P1:
#//   5 to P1's OWN base (ruling 3 — your own cards count) · 5 to Sidious himself · 5 to P1's other unit
#//   · 5 to P2's unit.
#// The 5 defeats Sidious mid-resolution, and every trigger still stands: he was in play when the damage
#// was dealt, and the ability does not need its source to resolve. That is why the collector decides the
#// MODE at collect time and rides it on the param — recomputing it when the offer drains would find a
#// Sidious already compacted away by CleanupRemovedCards and silently fizzle all four.
#// ⚠ This is the same-batch observer family: a live count taken after the fact misses an observer that
#//   traded. Here it would swallow the entire line the card is built around.
#// All four pings go into P2's base: 4 damage on top of nothing else. P1's base keeps its own 5.

## GIVEN
CommonSetup: rrk/bbw/{myLeader:HMW_011; myLeaderDeployed:true; myResources:8}
WithActivePlayer: 1
WithP1Hand: ASH_151
WithP1GroundArena: SOR_046:1:0
WithP2GroundArena: SOR_046:1:0
WithP1Deck: [SOR_095 SOR_046 SEC_080]
WithP2Deck: [SOR_095 SOR_046 SEC_080]

## WHEN
- P1>PlayHand:0
- P1>AnswerDecision:theirBase-0
- P1>AnswerDecision:theirBase-0
- P1>AnswerDecision:theirBase-0
- P1>AnswerDecision:theirBase-0

## EXPECT
P1BASEDMG:5
P2BASEDMG:4
P1LEADER0DEPLOYED:false
P1NODECISION

---

# Front_AcrossTheRequestBoundary
#// ⚠ THE REQUEST-BOUNDARY CELL, and a live path: the trigger is collected in one request and the offer
#// is answered in another, with the mode and the excluded target carried between them. Held in memory
#// instead, both are gone by the time the player answers and the reaction silently does nothing.
#// Identical to the first section plus a boundary before the answer.

## GIVEN
CommonSetup: rrk/bbw/{myLeader:HMW_011}
WithActivePlayer: 1
WithP1GroundArena: SHD_216:1:0
WithP2GroundArena: SOR_046:1:0
WithP1Deck: [SOR_095 SOR_046 SEC_080]
WithP2Deck: [SOR_095 SOR_046 SEC_080]

## WHEN
- P1>AttackGroundArena:0:0
- P1>SimulateRequestBoundary
- P1>AnswerDecision:theirBase-0

## EXPECT
P2GROUNDARENAUNIT:0:DAMAGE:4
P2BASEDMG:1
P1LEADER0:EXHAUSTED

---

# TwinSuns_DamageToASeatThreeUnit_StillTriggers
#// ⚠ THE SEAT-COUNT CELL. The trigger keys off the DEALER, so it is seat-agnostic by construction, and
#// the offer pool must reach every seat: P1 attacks a SEAT THREE unit for 4 and pings seat 3's base.
#// ⚠⚠ FIXTURE, and it cost a wrong bug report: seats 3 and 4 get NO BASE unless you seed one.
#//   CommonSetup only builds seats 1 and 2, so `WithP3Base` / `WithP4Base` are REQUIRED — without them
#//   ZoneSearch('theirBase') legitimately returns just p2Base-0, the pool looks "truncated to two
#//   seats", and it reads exactly like a broken seat fan-out. It is not: the fan-out is fine, there was
#//   simply no seat-3 base on the board to find, and the answer named a card that did not exist.
#// ⚠ The seat-3 unit is the one that took the 4, so it is correctly EXCLUDED from the pool ("a
#//   DIFFERENT unit or base") — the P4 unit below is what proves units from a far seat are reachable.

## GIVEN
CommonSetup: rrk/bbw/{myLeader:HMW_011}
WithSeatOrder: 1234
WithLiveSeats: 1234
WithActivePlayer: 1
WithGamePhase: ActionPhase
WithP1GroundArena: SHD_216:1:0
WithP3GroundArena: SOR_046:1:0
WithP4GroundArena: SOR_046:1:0
WithP3Base: SOR_019:0
WithP4Base: SOR_019:0
WithP1Deck: [SOR_095 SOR_046 SEC_080]

## WHEN
- P1>AttackGroundArena:0:P3G0
- P1>AnswerDecision:p3Base-0

## EXPECT
SEATCOUNT:4
P3BASEDMG:1
P1LEADER0:EXHAUSTED
P3GROUNDARENAUNIT:0:DAMAGE:4

---

# Overkill_KillingAOneHpUnitStillDealsFour
#// DAMAGE DEALT, NOT DAMAGE ABSORBED. A 4-power attacker into a 1-HP body still DEALS 4, so the trigger
#// fires even though only 1 of it mattered. An implementation that read the victim's damage counter (or
#// its remaining HP) after the fact would see 1 and never offer — and every other section in this file
#// uses a target big enough to soak the whole hit, so none of them can tell the two readings apart.
#// LAW_146 Massassi Group Marines (4/4) into SOR_128 Death Star Stormtrooper (3/1): the Stormtrooper is
#// defeated, the Marines take 3 back, and the deployed (free) Sidious pings P2's base for 1.

## GIVEN
CommonSetup: rrk/bbw/{myLeader:HMW_011; myLeaderDeployed:true}
WithActivePlayer: 1
WithP1GroundArena: LAW_146:1:0
WithP2GroundArena: SOR_128:1:0
WithP1Deck: [SOR_095 SOR_046 SEC_080]
WithP2Deck: [SOR_095 SOR_046 SEC_080]

## WHEN
- P1>AttackGroundArena:0:0
- P1>AnswerDecision:theirBase-0

## EXPECT
P2GROUNDARENACOUNT:0
P1GROUNDARENAUNIT:0:DAMAGE:3
P2BASEDMG:1

---

# DefendingFriendlyUnitDealsFourBack_TRIGGERS
#// "WHEN **YOU** DEAL 4 OR MORE DAMAGE" is about the DEALER, not about whose turn it is and not about
#// who is attacking. A friendly unit striking back while DEFENDING dealt that damage, so Sidious fires
#// on the OPPONENT'S turn.
#// P2's Cantina Bouncer (3/5) attacks P1's Wampa (4/5). The Wampa deals 4 to the attacker; P1's deployed
#// Sidious is offered and pings P2's base. Note the Bouncer's own 3 is under the threshold, so this
#// section has exactly ONE qualifying instance and cannot pass by accident.
#// Pairs with EnemyDefenderDealsFourBackToMyAttacker_NoTrigger, which is the same combat with the seats
#// swapped — together they isolate the DEALER from every other variable.
#// ⚠ Wampa's Overwhelm is an ATTACKING keyword, so it contributes nothing here; the 4 stays on the unit.
#// ⚠ `P1>Drain` is load-bearing and is NOT optional bookkeeping: the offer lands on P1's queue while P2
#// is the acting player, and it is not drained inside P2's own action. Without it the answer below has
#// no decision to land on and the section reads exactly like "the trigger never fired" — which is what
#// it looked like on the first encoding.

## GIVEN
CommonSetup: rrk/bbw/{myLeader:HMW_011; myLeaderDeployed:true}
WithActivePlayer: 2
WithInitiativePlayer: 2
WithInitiativeClaimed: true
WithP1GroundArena: SOR_164:1:0
WithP2GroundArena: SOR_202:1:0
WithP1Deck: [SOR_095 SOR_046 SEC_080]
WithP2Deck: [SOR_095 SOR_046 SEC_080]

## WHEN
- P2>AttackGroundArena:0:0
- P1>Drain
- P1>AnswerDecision:theirBase-0

## EXPECT
P1GROUNDARENAUNIT:0:DAMAGE:3
P2GROUNDARENAUNIT:0:DAMAGE:4
P2BASEDMG:1

---

# DefendingTrigger_OfferExcludesTheAttackerItJustDamaged
#// The OFFER on the defending path, left pending so it can be read. "A DIFFERENT unit or base" excludes
#// the object that took the qualifying damage — here the enemy attacker — while everything else on the
#// table stays legal, including the deployed Sidious himself and BOTH bases.
#// The attacking path's equivalent is Front_OfferExcludesTheUnitThatWasDamaged; this is the same rule
#// reached through the defender's return strike, which is a different funnel.

## GIVEN
CommonSetup: rrk/bbw/{myLeader:HMW_011; myLeaderDeployed:true}
WithActivePlayer: 2
WithInitiativePlayer: 2
WithInitiativeClaimed: true
WithP1GroundArena: SOR_164:1:0
WithP2GroundArena: SOR_202:1:0
WithP1Deck: [SOR_095 SOR_046 SEC_080]
WithP2Deck: [SOR_095 SOR_046 SEC_080]

## WHEN
- P2>AttackGroundArena:0:0
- P1>Drain

## EXPECT
P1DECISIONTOOLTIP:Deal_1_damage_to_a_different_unit_or_base
P1SELECTABLEEXACT:myGroundArena-0&myGroundArena-1&myBase-0&theirBase-0

---

# EnemyDefenderDealsFourBackToMyAttacker_NoTrigger
#// THE NEGATIVE HALF, and the one that makes the trigger's ownership load-bearing. Identical combat to
#// the section above with the seats swapped: P1's Cantina Bouncer attacks P2's Wampa, and the Wampa
#// deals 4 back. That 4 was dealt by an ENEMY unit, so P1's Sidious must not fire — even though the
#// damage lands during P1's own turn, on P1's own board, at exactly the threshold.
#// An observer keyed on "4 damage happened while I was the active player" passes the positive above and
#// fails only here.

## GIVEN
CommonSetup: rrk/bbw/{myLeader:HMW_011; myLeaderDeployed:true}
WithActivePlayer: 1
WithP1GroundArena: SOR_202:1:0
WithP2GroundArena: SOR_164:1:0
WithP1Deck: [SOR_095 SOR_046 SEC_080]
WithP2Deck: [SOR_095 SOR_046 SEC_080]

## WHEN
- P1>AttackGroundArena:0:0

## EXPECT
P1NODECISION
P1GROUNDARENAUNIT:0:DAMAGE:4
P2GROUNDARENAUNIT:0:DAMAGE:3
P1BASEDMG:0
P2BASEDMG:0

---

# BaseHitOfExactlyFour_Triggers
#// The BASE side of the threshold, reached by plain combat rather than by Overwhelm excess. The existing
#// base coverage in this file all arrives through the Overwhelm spill, which is a different funnel — a
#// straight 4-power attack into an undefended base is the ordinary route and had none.
#// LAW_146 Massassi Group Marines (4 power) hits P2's base for 4; the ping then has to land somewhere
#// other than the base it just damaged, so it goes to P1's own.

## GIVEN
CommonSetup: rrk/bbw/{myLeader:HMW_011; myLeaderDeployed:true}
WithActivePlayer: 1
WithP1GroundArena: LAW_146:1:0
WithP1Deck: [SOR_095 SOR_046 SEC_080]
WithP2Deck: [SOR_095 SOR_046 SEC_080]

## WHEN
- P1>AttackGroundArena:0:BASE
- P1>AnswerDecision:myBase-0

## EXPECT
P2BASEDMG:4
P1BASEDMG:1

---

# BaseHitOfThree_DoesNotTrigger
#// The boundary partner: one under the threshold on the SAME funnel. SOR_095 Battlefield Marine (3
#// power) hits the base for 3 and nothing is offered. Without this, "4 to a base triggers" is compatible
#// with an implementation that fires on ANY base damage.

## GIVEN
CommonSetup: rrk/bbw/{myLeader:HMW_011; myLeaderDeployed:true}
WithActivePlayer: 1
WithP1GroundArena: SOR_095:1:0
WithP1Deck: [SOR_095 SOR_046 SEC_080]
WithP2Deck: [SOR_095 SOR_046 SEC_080]

## WHEN
- P1>AttackGroundArena:0:BASE

## EXPECT
P2BASEDMG:3
P1BASEDMG:0
P1NODECISION

---

# FearAndDeadMen_TwoEnemyUnitsHitForFour_TwoSeparateOffers
#// THE "EACH ENEMY GROUND UNIT" FUNNEL. LAW_179 Fear and Dead Men: "Deal 4 damage to each enemy ground
#// unit." With a DEPLOYED Sidious and two enemy ground units that is TWO qualifying instances (ruling 2:
#// per instance, "a unit" singular), both dealt by P1 — so the deployed (free) Sidious is offered TWICE.
#// ⚠ Not a duplicate of OperationCinder_ManyTriggers: Cinder kills Sidious mid-resolution and mixes a base
#//   hit in; here Sidious survives (the event only hits ENEMY ground units — he takes nothing) and the two
#//   instances are both UNIT hits from one loop. An observer that coalesced same-loop unit hits into one
#//   offer passes Cinder's base+unit mix and fails only here.
#// P2: SOR_164 Wampa (4/5) + SOR_202 Cantina Bouncer (3/5) — both survive the 4, so neither offer is
#// cleaned up by a defeat. Both pings go to P2's base: 2 total.
#// ⚠ FIXTURE: LAW_179 costs 7 (Aggression/Villainy); rrk + HMW_011 covers both aspects, 7 resources.

## GIVEN
CommonSetup: rrk/bbw/{myLeader:HMW_011; myLeaderDeployed:true; myResources:7}
WithActivePlayer: 1
WithP1Hand: LAW_179
WithP2GroundArena: [SOR_164:1:0 SOR_202:1:0]
WithP1Deck: [SOR_095 SOR_046 SEC_080]
WithP2Deck: [SOR_095 SOR_046 SEC_080]

## WHEN
- P1>PlayHand:0
- P1>AnswerDecision:theirBase-0
- P1>AnswerDecision:theirBase-0

## EXPECT
P2GROUNDARENAUNIT:0:DAMAGE:4
P2GROUNDARENAUNIT:1:DAMAGE:4
P1GROUNDARENAUNIT:0:DAMAGE:0
P2BASEDMG:2
P1BASEDMG:0
P1NODECISION

---

# FearAndDeadMen_FirstOffer_ExcludesOnlyTheFirstUnitHit
#// The FIRST of the two offers, left pending so its pool can be read. "A DIFFERENT unit or base" is per
#// instance: the first offer excludes the unit THAT instance hit (Wampa, theirGroundArena-0) but keeps
#// the OTHER enemy unit (Cantina Bouncer) legal — it was hit by a different instance. An implementation
#// that excluded every unit the event damaged would drop theirGroundArena-1 here.
#// Pool: the deployed Sidious, the Bouncer, both bases.

## GIVEN
CommonSetup: rrk/bbw/{myLeader:HMW_011; myLeaderDeployed:true; myResources:7}
WithActivePlayer: 1
WithP1Hand: LAW_179
WithP2GroundArena: [SOR_164:1:0 SOR_202:1:0]
WithP1Deck: [SOR_095 SOR_046 SEC_080]
WithP2Deck: [SOR_095 SOR_046 SEC_080]

## WHEN
- P1>PlayHand:0

## EXPECT
P1HASDECISION
P1DECISIONTOOLTIP:Deal_1_damage_to_a_different_unit_or_base
P1SELECTABLEEXACT:myGroundArena-0&theirGroundArena-1&myBase-0&theirBase-0

---

# FearAndDeadMen_SecondOffer_ExcludesTheSecondUnitHit
#// The SECOND offer, after the first is answered into P2's base. Its excluded object is the Cantina Bouncer
#// (theirGroundArena-1) — and the Wampa, excluded from the first offer, is legal again. This pins that
#// the excluded target rides on EACH trigger's own param rather than on a shared "last damaged" slot (a
#// shared slot would exclude the same unit twice, or the wrong one).

## GIVEN
CommonSetup: rrk/bbw/{myLeader:HMW_011; myLeaderDeployed:true; myResources:7}
WithActivePlayer: 1
WithP1Hand: LAW_179
WithP2GroundArena: [SOR_164:1:0 SOR_202:1:0]
WithP1Deck: [SOR_095 SOR_046 SEC_080]
WithP2Deck: [SOR_095 SOR_046 SEC_080]

## WHEN
- P1>PlayHand:0
- P1>AnswerDecision:theirBase-0

## EXPECT
P2BASEDMG:1
P1HASDECISION
P1SELECTABLEEXACT:myGroundArena-0&theirGroundArena-0&myBase-0&theirBase-0

---

# Front_AbilityDamage_OpenFireFourToAnEnemyUnit_Triggers
#// The FRONT side from ABILITY damage (every other front section is combat): SOR_172 Open Fire deals 4 to
#// P2's Consular Security Force (the only unit, so the target auto-resolves). P1 exhausts Sidious and
#// pings P2's base for 1.

## GIVEN
CommonSetup: rrk/bbw/{myLeader:HMW_011;myResources:3;myhandCardIds:SOR_172}
P1OnlyActions: true
WithP2GroundArena: SOR_046:1:0

## WHEN
- P1>PlayHand:0
- P1>AnswerDecision:theirBase-0

## EXPECT
P2GROUNDARENAUNIT:0:DAMAGE:4
P2BASEDMG:1
P1LEADER:EXHAUSTED

---

# Front_AbilityDamage_FourToYourOwnUnit_Triggers
#// "When YOU deal 4 or more damage to a unit" names no controller for the unit: Open Fire into P1's OWN
#// Consular Security Force still triggers it.

## GIVEN
CommonSetup: rrk/bbw/{myLeader:HMW_011;myResources:3;myhandCardIds:SOR_172}
P1OnlyActions: true
WithP1GroundArena: SOR_046:1:0

## WHEN
- P1>PlayHand:0
- P1>AnswerDecision:theirBase-0

## EXPECT
P1GROUNDARENAUNIT:0:DAMAGE:4
P2BASEDMG:1
P1LEADER:EXHAUSTED

---

# Front_OverwhelmIntoOneHpUnit_TwoInstancesButOnlyOneOfferAndOnePing_P44
#// P-44 ("triggers pal leader red twice from 5 cost ewok"). The reporter's board: front-side (undeployed, ready)
#// Sidious, ASH_129 Defenders of the Forest (cost 5, 5/3, Ambush + Overwhelm) played into Jaxxon (HMW_219, 3/3
#// with 2 damage = 1 HP left). Per owner ruling 2 (2026-08-21) that attack is TWO qualifying instances: 5 dealt
#// to the unit and 4 of Overwhelm excess into the base. The FRONT side pays by EXHAUSTING, so only the first
#// offer can be paid: the player gets exactly ONE prompt and the leader pings ONCE (1 damage). The second
#// instance finds an exhausted leader and declines itself silently.

## GIVEN
CommonSetup: ggk/bbw/{myLeader:HMW_011; myResources:5}
WithActivePlayer: 1
WithP1Hand: [ASH_129]
WithP2GroundArena: HMW_219:0:2
WithP1Deck: [SOR_095 SOR_046 SEC_080]
WithP2Deck: [SOR_095 SOR_046 SEC_080]

## WHEN
- P1>PlayHand:0
- P1>AnswerDecision:YES
- P1>AnswerDecision:myBase-0

## EXPECT
P2BASEDMG:4
P1BASEDMG:1
P1LEADER0:EXHAUSTED
P1NODECISION
P2GROUNDARENACOUNT:0

---

# Front_OverwhelmIntoOneHpUnit_DeclineTheFirst_TheSecondInstanceIsStillOffered_P44
#// P-44 control arm. Same board; the player DECLINES the first offer, so the leader is still READY and the second
#// qualifying instance (the unit hit, after the base excess) must still be offered — "you MAY exhaust" is
#// per trigger, and declining one does not use up the other. Without this arm the P-44 fix could be a blanket
#// "only ever one Sidious prompt per action" and pass the section above while silently dropping a real offer.
#// The base-excess instance is offered first (it excludes the base); the unit-hit instance second (it excludes
#// the — by then defeated — unit, so both bases are legal).

## GIVEN
CommonSetup: ggk/bbw/{myLeader:HMW_011; myResources:5}
WithActivePlayer: 1
WithP1Hand: [ASH_129]
WithP2GroundArena: HMW_219:0:2
WithP1Deck: [SOR_095 SOR_046 SEC_080]
WithP2Deck: [SOR_095 SOR_046 SEC_080]

## WHEN
- P1>PlayHand:0
- P1>AnswerDecision:YES
- P1>AnswerDecision:-
- P1>AnswerDecision:theirBase-0

## EXPECT
P2BASEDMG:5
P1BASEDMG:0
P1LEADER0:EXHAUSTED
P1NODECISION
