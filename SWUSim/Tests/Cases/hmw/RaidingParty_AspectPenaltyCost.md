# NoCunning_FiveResources_NotPlayable
#// HMW_230 Raiding Party: printed cost 5, aspect Cunning. P-41 (2026-11-28): "cost 5, we can't play it with 5 resources, it
#// asks for 7". NOT A BUG — a leader+base with no Cunning among them pay the missing-aspect penalty (+2), so it costs 7.
#// Aggression/Villainy leader on a Command base (grk) covers neither Cunning nor anything Raiding Party prints.
## GIVEN
CommonSetup: grk/grw/{myResources:5;myhandCardIds:HMW_230}
SkipPreGame: true
WithActivePlayer: 1
## WHEN
## EXPECT
P1HANDGLOWNOT:0

---

# NoCunning_FiveResources_PlayAttemptDoesNothing
#// Same board, actually try it: the card stays in hand, nothing enters play, no resource is spent.
## GIVEN
CommonSetup: grk/grw/{myResources:5;myhandCardIds:HMW_230}
SkipPreGame: true
WithActivePlayer: 1
## WHEN
- P1>PlayHand:0
## EXPECT
P1GROUNDARENACOUNT:0
P1HANDCOUNT:1
P1RESAVAILABLE:5

---

# NoCunning_SixResources_StillNotPlayable
#// The penalty is +2, not +1: 6 still falls short of 5 + 2.
## GIVEN
CommonSetup: grk/grw/{myResources:6;myhandCardIds:HMW_230}
SkipPreGame: true
WithActivePlayer: 1
## WHEN
## EXPECT
P1HANDGLOWNOT:0

---

# NoCunning_SevenResources_PlayableForSeven
#// Exactly 7 pays it: the penalized price, all of it spent.
## GIVEN
CommonSetup: grk/grw/{myResources:7;myhandCardIds:HMW_230}
SkipPreGame: true
WithActivePlayer: 1
## WHEN
- P1>PlayHand:0
## EXPECT
P1GROUNDARENACOUNT:1
P1RESAVAILABLE:0

---

# WithCunning_FiveResources_PlayableForPrintedCost
#// CONTROL. A Cunning leader/base (yyk) covers the aspect, so there is no penalty and the printed 5 is what it costs.
## GIVEN
CommonSetup: yyk/grw/{myResources:5;myhandCardIds:HMW_230}
SkipPreGame: true
WithActivePlayer: 1
## WHEN
- P1>PlayHand:0
## EXPECT
P1GROUNDARENACOUNT:1
P1RESAVAILABLE:0
