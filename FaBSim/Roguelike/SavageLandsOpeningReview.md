# Savage Lands | Starting builds and early difficulty

**7.61/10 across 27 scenarios**, up from [7.58](SavageLandsCampaignReview.md). Dash, Lexi and Kano reached round three in **23 of 24 primary runs**, up from 5 of 24. They reached round four in 11 of 24, up from 2 of 24. The largest gap is now between spell damage and physical attacks at Togark.

[All 70 campaign histories](SavageLandsOpeningRuns.md) · [Campaign runner](../../DevTools/FaB/sim-savage-lands.cjs) · [Original rubric](SavageLandsReview.md)

## Changes

* **Shared encounters.** Scarbit Pair keeps 12 life. Its first attack gains one power above six life, and the extra attack now requires at least two damage to the opposing hero. Once the pair starts a turn with no hand, deck, arsenal or pitch, it flees. Togark draws to three instead of four and retains 16 life and the same face-up Boulder Trap. The fatigue check recognizes empty bows with only a defense reaction remaining. A regression test compares opponent decks, weapons, armor, health, bot profiles and Ford modifiers across every hero for all 20 encounters.
* **New standalone Savage Lands runs.** Dash, Lexi and Kano receive Ironrot Helm, Ironrot Gauntlet and four cards in addition to their normal starts. The new rations restore up to four missing life after the first win, capped at starting life without reducing excess life. No bonus applies on a loss, draw or later round. Existing saves and Solana starts get no new supplies.
* **Dash** gets Zero to Sixty, Zipper Hit, Throttle and High Speed Impact for more attacks that work with Boost. The simulator handles setup choices for items, prefers Hyper Driver and can use the guns.
* **Lexi** gets Bolt’n Shot and Searing Shot plus Snatch and Entwine Lightning to attack without an open arsenal. The bot can also load Voltaire and Death Dealer.
* **Kano** gets red and blue Zap, Scalding Rain and Aether Spindle. The opening offer excludes Earthlore Whetstone, Frail Rose and Cracked Bloodstone because their attack bonuses do little for spells.

## How to read the runs

The primary batch follows eight route seeds per hero. Each campaign carries life, gold, gear, powers and rewards until defeat or victory. The bot takes the first reward, prioritizes healing, buys Ward when it can and skips optional hunts. The first three fights are Woottonhog, Scarbit Pair and Togark. The runner uses the live PHP combat engine with scripted travel choices. Dash uses the Mechanologist bot. Kano, Bravo and Dorinthea use the general roguelike bot. Engine shuffles can vary even with the same route seed. Changes to bot behavior also affect the comparison.

The previous comparison uses the same eight primary starts per returning hero from the [prior campaign histories](SavageLandsCampaignRuns.md), excluding the alternate route batch. An unfinished attempt counts as no further progress. These small samples measure one route and bot strategy. They cannot establish human win rates or isolate the effect of a single change.

Round columns count campaigns entering each fight once. Mean life is measured on entry to round three among survivors. A draw retries from the same checkpoint. No losses are retried.

### Primary backgrounds

| Hero | Background | R1 | R2 | R3 | R4 | R5 | R6 | Alpha | Clears | Mean R3 life |
|---|---|---:|---:|---:|---:|---:|---:|---:|---:|---:|
| arakni | doctor | 8 | 8 | 8 | 4 | 4 | 3 | 2 | 0 | 23.0 |
| bravo | everfest_showman | 8 | 8 | 8 | 7 | 6 | 6 | 4 | 2 | 18.8 |
| dorinthea | lowly_solanian | 8 | 6 | 5 | 3 | 1 | 1 | 0 | 0 | 9.6 |
| fai | travelling_duo | 8 | 6 | 6 | 3 | 2 | 0 | 0 | 0 | 16.3 |
| kano | aether_apprentice | 8 | 8 | 8 | 8 | 7 | 4 | 2 | 0 | 13.1 |
| lexi | roadside_bandit | 8 | 7 | 7 | 1 | 1 | 0 | 0 | 0 | 10.1 |
| dash | metrix_racer | 8 | 8 | 8 | 2 | 0 | 0 | 0 | 0 | 13.9 |
| **Total** | | **56** | **51** | **50** | **28** | **21** | **14** | **8** | **2** | |

### Additional backgrounds

| Hero | Background | R1 | R2 | R3 | R4 | R5 | R6 | Alpha | Clears | Mean R3 life |
|---|---|---:|---:|---:|---:|---:|---:|---:|---:|---:|
| kano | midnight_scholar | 2 | 2 | 2 | 2 | 2 | 2 | 2 | 0 | 15.5 |
| kano | tide_seer | 2 | 2 | 2 | 2 | 2 | 2 | 2 | 1 | 7.0 |
| lexi | ancient_ollin | 2 | 2 | 2 | 1 | 1 | 0 | 0 | 0 | 15.0 |
| lexi | exuberant_adventurer | 2 | 2 | 2 | 1 | 1 | 0 | 0 | 0 | 17.5 |
| lexi | hired_crow | 2 | 2 | 2 | 0 | 0 | 0 | 0 | 0 | 12.0 |
| dash | demolitionist | 2 | 2 | 2 | 0 | 0 | 0 | 0 | 0 | 13.5 |
| dash | workshop_tinkerer | 2 | 2 | 2 | 0 | 0 | 0 | 0 | 0 | 12.5 |
| **Total** | | **14** | **14** | **14** | **6** | **6** | **4** | **4** | **1** | |

## Findings

* **Scarbit Pair now tests health conservation.** Dash, Lexi and Kano survived all 23 primary visits but spent 146 life between them, or 6.3 per fight. Across all seven heroes, only one of 51 primary visits ended in defeat. A separate six-fight check using the older isolated builds recorded five player wins and seven blue Wounding Blow attacks. The follow-up still matters. A 98% campaign win rate leaves little direct danger on this route.
* **Togark is the main remaining obstacle.** Dash and Lexi won three of 15 visits. Kano won eight of eight. Even at nearly identical mean entry life, Dash and Kano had very different outcomes. Future testing should compare the physical decks’ damage and remaining attacks against the Avalanche Caller route before adjusting the shared fight again.
* **Later rounds remain uneven.** All 13 primary Strix and Guardian fights ended in victory, compared with eight wins in 15 against Hecklers. Bravo earned both primary clears. Kano’s Tide Seer earned the only additional clear. Two runs per alternate build are enough to expose setup failures but too few to rank backgrounds.
* **Validation.** All 291 battles resolved across 70 scored runs, including one draw followed by a replay. An earlier pilot exposed an exhausted Shiver and Red Liner with just a defense reaction left. The PHP tests now cover this state and a playable-arrow control. Both content configurations passed (306 and 414 combinations), as did 11 event tests and campaign layout checks in Chromium, Firefox and WebKit.

## Ratings

Each criterion has equal weight out of ten. Means give each scenario equal weight regardless of visit count. Scores are design judgments informed by campaign results. A dash indicates no primary combat sample. For unvisited fights, optional hunts and unchosen travel options, the assessment uses the rules and previous review evidence. Travel events have no win condition.

| Group | Fun | Playability | Balance | Interest | Mechanical uniqueness | Mean |
|---|---:|---:|---:|---:|---:|---:|
| Main route | 8.07 | 8.00 | 6.87 | 8.07 | 7.53 | 7.71 |
| Optional hunts | 7.60 | 7.80 | 6.60 | 8.00 | 7.20 | 7.44 |
| Travel events | 7.57 | 8.57 | 7.29 | 7.43 | 6.86 | 7.54 |
| All scenarios | 7.85 | 8.11 | 6.93 | 7.89 | 7.30 | 7.61 |

### Main route

| Round | Scenario | Fun | Playability | Balance | Interest | Mechanical uniqueness | Previous mean | New mean | Primary wins / fights | Assessment |
|---:|---|---:|---:|---:|---:|---:|---:|---:|---:|---|
| 1 | Woottonhog | 7 | 9 | 8 | 6 | 6 | 7.0 | 7.2 | 51/56 | The two-card block is a clear introduction to the act. The hog still repeats one attack, and spending equipment alone cannot contain it. |
| 1 | Barraging Brawnhide | 8 | 8 | 7 | 7 | 7 | 7.4 | 7.4 | — | The five-gold route helps fund protection, but the price of taking early damage is high. |
| 1 | Belcher | 8 | 7 | 6 | 8 | 7 | 7.2 | 7.2 | — | A leaked hit can still cost an entire hand. The reward remains modest for that risk. |
| 2 | Scarbit Pair | 8 | 9 | 7 | 8 | 7 | 6.8 | 7.8 | 50/51 | Allowing one damage makes partial blocks worthwhile. Racing to six switches off the bonus. Only one primary loss suggests the challenge now lies in preserving life. |
| 2 | The Hide Tanner | 7 | 7 | 7 | 7 | 6 | 6.8 | 6.8 | — | Discard-dependent Might is readable, with limited opportunity for the defender to influence it. |
| 3 | Togark the Wrangler | 9 | 9 | 6 | 9 | 9 | 8.4 | 8.4 | 28/50 | The trap still appeared in all six isolated fights. The smaller hand gives players room to race, yet Dash and Lexi together won only three of 15 primary attempts against eight of eight for Kano. |
| 3 | Avalanche Caller | 8 | 8 | 7 | 8 | 9 | 8.0 | 8.0 | — | Rubble gives a predictable alternative to the trap. Its three-counter payoff can be slow beside the hammer. |
| 4 | Hecklers at Dawn | 8 | 8 | 7 | 8 | 7 | 7.6 | 7.6 | 8/15 | Face-up Head Jab telegraphs Bloodrot. The two stronger swings and Dusk reward spending defense early, though the poison sequence repeats. |
| 4 | Strix at the Kill | 9 | 8 | 6 | 9 | 9 | 8.2 | 8.2 | 7/7 | Scattering with one large hit or three small hits rewards different decks. Seven wins in seven visits suggest the flock may still be a softer option than Hecklers. |
| 4 | The Showboating Guardian | 8 | 8 | 7 | 9 | 8 | 8.2 | 8.0 | 6/6 | A full block can concede Vigor. Ward softens the decision, and six victories in six attempts suggest a forgiving route to the five-gold prize. |
| 5 | The Boneyard Keeper | 7 | 7 | 7 | 8 | 7 | 7.2 | 7.2 | 14/21 | Clash keeps both players interested in the top deck but can repeatedly reward the same high-power build. |
| 5 | The Claw Collector | 8 | 8 | 6 | 8 | 7 | 7.4 | 7.4 | — | The Collector punished depleted hands in the alternate route. Two victories in five fights provide limited evidence. |
| 6 | The Gougemoor High Roller | 9 | 8 | 7 | 9 | 8 | 8.2 | 8.2 | 8/14 | The wager remains a good counterpoint to the pit. Saving for a power makes the pre-fight spending decision more interesting. |
| 6 | The Bonebreaker Veteran | 8 | 8 | 8 | 8 | 7 | 7.8 | 7.8 | — | One Cast Bones preserves the ritual. The previous pacing test recorded nine idle turns out of 36, down from 17 of 45. More efficient swings still resemble the Tanner. |
| 7 | Stampede Alpha | 9 | 8 | 7 | 9 | 9 | 8.4 | 8.4 | 2/8 | The alternating charge pays off the lesson of keeping one cheap hit in reserve. Entering wounded limits the freedom to gamble. |

### Optional hunts

| Round | Scenario | Fun | Playability | Balance | Interest | Mechanical uniqueness | Previous mean | New mean | Primary wins / fights | Assessment |
|---:|---|---:|---:|---:|---:|---:|---:|---:|---:|---|
| 4 | Rek’vas Venomscale | 7 | 8 | 7 | 7 | 6 | 7.0 | 7.0 | — | The hunt can replace part of the money spent on Ward. Its venom still resembles the ambush. |
| 4 | Boneseer | 9 | 8 | 6 | 9 | 9 | 8.2 | 8.2 | — | The ritual remains a distinctive fight. Phantasm still makes the difficulty sensitive to which hero entered. |
| 4 | Kayo, Berserker Runt | 7 | 8 | 6 | 8 | 6 | 7.0 | 7.0 | — | The Sword is a powerful incentive, but a poor roll can wipe out several rounds of saved life. |
| 7 | Rhinar | 7 | 7 | 7 | 7 | 6 | 6.8 | 6.8 | — | The purse can pay for Sown Seed or the medic. Intimidate still constrains the defensive response. |
| 7 | Suraj the Oracle | 8 | 8 | 7 | 9 | 9 | 8.2 | 8.2 | — | The eight-gold prize covers either power. The late timing still limits the payoff from Broken Hourglass. |

### Travel events

| Round | Scenario | Fun | Playability | Balance | Interest | Mechanical uniqueness | Previous mean | New mean | Primary wins / fights | Assessment |
|---:|---|---:|---:|---:|---:|---:|---:|---:|---:|---|
| 1 | Scarborough’s Forward Camp | 7 | 9 | 7 | 7 | 6 | 7.2 | 7.2 | — | The five extra life can exceed normal health. Rations only cover missing life, so paying two gold still has value. Scouting remains less attractive. |
| 1 | Bloodroot Ford | 8 | 9 | 8 | 8 | 9 | 8.4 | 8.4 | — | Both animals are valid targets. Saving gold at the Ford also helps cover the Ward. |
| 4 | Haldor Root Warren | 7 | 9 | 8 | 6 | 5 | 7.0 | 7.0 | — | The larger starting decks give removal more targets. Six life at Wintergold remains the safer choice for injured parties. |
| 4 | Wintergold in Bloom | 7 | 9 | 7 | 7 | 6 | 7.2 | 7.2 | — | Six life before the ambush provides immediate relief. The scripted route always took it, so the delayed value of Sigil remains untested. |
| 5 | The Hunters’ Supply Cache | 8 | 8 | 7 | 8 | 7 | 7.6 | 7.6 | — | The cache now competes with both the earlier Ward and late powers. Spending nine gold early limits repeated healing here. |
| 7 | The Boneyard Tribute | 8 | 8 | 7 | 8 | 8 | 7.8 | 7.8 | — | Paying two for immediate life can leave exactly enough for the medic. The sacrifice still has a higher ceiling if the player can spare a card. |
| 7 | Trapped Pathway | 8 | 8 | 7 | 8 | 7 | 7.6 | 7.6 | — | The five-gold purse can fund late purchases, though the three-life cost makes the gamble hardest to justify for players who need healing most. |

## Repeat the batches

Run from the repository root in PowerShell with the default one attempt per fight, starting seed 1 and no flank override.

```powershell
$env:CAUTIOUS='1'
node DevTools/FaB/sim-savage-lands.cjs 8
$env:ALT_BACKGROUNDS='1'
node DevTools/FaB/sim-savage-lands.cjs 2 dash lexi kano
Remove-Item Env:ALT_BACKGROUNDS
Remove-Item Env:CAUTIOUS
```
