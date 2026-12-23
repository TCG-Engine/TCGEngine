# Savage Lands | Keeper and late-game recovery

[Campaign histories](SavageLandsFinalPassRuns.md) · [Previous balance pass](SavageLandsRebalance.md)

## Release assessment

Ship to a monitored beta with a way to recover a stalled fight. Hold general release until exhaustion handling has been verified in the player client. The cautious route now gets every hero to the Alpha at least once, with 10 clears in 112 starts (8.9%) versus five previously. Bravo still accounts for six clears. Dorinthea, Kano and Lexi reached the boss but never cleared in these samples.

Player wins against the Keeper rose from 19/58 to 47/62, including 11/20 for Dash and Lexi together versus 1/19. The High Roller stopped 29 of 47 visits, including 15 of 24 at or above starting life. Hold recovery steady and observe how human players approach the wager and the alternate Veteran route. The round-four reach rate rose despite no opening changes, a reminder that shuffle variation affects the comparison.

## Shared changes

The Keeper now has 18 life and three intellect, down from 21 and four. A second block leaves only one card in hand, limiting the counterattack. The clash deck and shield are unchanged. Every hero faces the same opponent.

Winning a mandatory fight in rounds four, five and six restores up to four, six and four life respectively. Recovery stops at starting life and preserves any excess. It applies before shopping, costs no gold and does not repeat for hunts. The short legacy route and opening kits are unchanged.

## Carried-health comparison

| Group | Starts | R4 | Keeper | High Roller | Alpha | Clears |
|---|---:|---:|---:|---:|---:|---:|
| Previous | 112 | 69 | 58 | 19 | 9 | 5 |
| Current | 112 | 76 | 62 | 47 | 18 | 10 |
| Ward | 56 | 37 | 31 | 26 | 12 | 6 |
| Stock | 56 | 39 | 31 | 21 | 6 | 4 |
| arakni | 16 | 8 | 7 | 5 | 2 | 2 |
| bravo | 16 | 16 | 15 | 15 | 6 | 6 |
| dash | 16 | 12 | 10 | 7 | 3 | 1 |
| dorinthea | 16 | 7 | 4 | 2 | 1 | 0 |
| fai | 16 | 6 | 5 | 4 | 2 | 1 |
| kano | 16 | 16 | 11 | 10 | 2 | 0 |
| lexi | 16 | 11 | 10 | 4 | 2 | 0 |
| Alternate builds (separate) | 10 | 7 | 6 | 6 | 2 | 0 |

| Fight | Previous mean life in | Current mean life in | At or above starting life |
|---|---:|---:|---:|
| Keeper | 16.4 | 17.9 | 44/62 |
| High Roller | 10.2 | 17.5 | 24/47 |
| Alpha | 15.8 | 21.8 | 15/18 |

Entry life is the carried amount after travel and purchases, before in-battle powers. The groups reaching each round differ, so the change in mean life includes both recovery and changes to who survived.

## Method

Used the [same runner and batch settings](SavageLandsRebalance.md#repeat-from-the-repository-root) as the previous pass. Eight starts per hero per shopping policy, cautious route, no hunts, one attempt per loss. Ward prioritizes protection. Stock skips Ward. Ten additional Ward starts cover alternate Dash and Lexi backgrounds. The seed controls route and reward choices, but combat shuffles can vary. Treat this as a bot comparison on one route. It does not estimate human win rates or cover the Collector and Veteran branch.

Verified entry life and gold against the individual combat results, travel, rations and purchases. The history marks draws and simulation caps separately.

Three primary fights reached the 60-turn simulation limit. Lexi timed out twice against the Keeper, and Dash once in the fighting pit. The runner stops on a cap by default. For this review the successful fight prefix was replayed from the log, checking purchases, gold, travel, powers and rewards against the original checkpoint before advancing to the next combat shuffle. A cap is not an engine draw. None of those three campaigns cleared. Excluding them leaves 10 wins in 109 starts. One Lexi hand still had a potential play, while other cases showed apparently exhausted positions. An additional Lexi run using an alternate background reached the same cap against the High Roller and lost to the Alpha after replay. Across all 122 campaigns, 566 fights resolved and four timed out. Human play was not tested for those stalls.
