# Savage Lands | Campaign balance review

**7.58/10 across 27 scenarios**, up from [7.50 before this pass](SavageLandsReassessment.md). The Veteran spends less time setting up. The ambush now threatens two stronger attacks, and the new Ward lets an injured player spend most of their savings before the fight. Early attrition remains the largest concern.

[All 55 campaign histories](SavageLandsCampaignRuns.md) · [Campaign runner](../../DevTools/FaB/sim-savage-lands.cjs) · [Battle harness](../../DevTools/FaB/test-savage-lands-matches.php) · [Original rubric](SavageLandsReview.md)

## What changed

* **Round four.** Hecklers start with a face-up Head Jab. Both Bloodrot attacks get +1. Against Hecklers and Strix, the Dusk counter reaches six on their sixth turn. From then on each of their turns starts with one damage to the player, including after the decks empty. A nine-gold Ward of Protection is available before round-four fights and hunts in the full campaign. It reduces the first incoming attack each turn by two. This spends most of the usual ten gold just before the supply cache.
* **Bonebreaker Veteran.** One Cast Bones preserves the opening ritual. Five copies of zero-cost Snatch replace two extra rituals, a bellow and two discard attacks. The bot prioritizes the strongest playable attack after setup. In six isolated games the Veteran passed 9 of 36 completed turns without attacking (25%), down from 17 of 45 (38%). Peak observed power fell from 12 to 11. The player record moved from 2–4 to 3–3.
* **Late spending.** Starting in round six, the last fire sells Acorn of Korshem for seven gold and Sown Seed for six. Purchases persist across previews and optional hunts. Owned powers disappear from stock. Players can bank five gold for the one-use medic before the Alpha. Both clears ended with zero gold. One Fai run bought Sown Seed, paid three life at the trap, and used the purse for the medic. Acorn was exercised in browser tests. No scored run bought it.

## Campaign evidence

Each run begins with a real starting deck and an offered common power. It keeps health, gold, gear, powers and card rewards through victory. Defeat ends a run. No replenishment occurs between fights except through ordinary game choices. The harness uses the live engine for battles, production event functions for rewards and camp purchases, and scripted travel and shop decisions. It takes the first offered combat reward, prioritizes healing at the cache and skips optional hunts in the scored batches.

| Hero | Starts | Reached round 4 | Reached round 6 | Reached Alpha | Cleared |
|---|---:|---:|---:|---:|---:|
| Bravo | 13 | 10 | 6 | 3 | 2 |
| Fai | 13 | 4 | 1 | 1 | 0 |
| Lexi | 8 | 0 | 0 | 0 | 0 |
| Kano | 13 | 4 | 0 | 0 | 0 |
| Dash | 8 | 0 | 0 | 0 | 0 |
| **Total** | **55** | **18** | **7** | **4** | **2** |

**162 completed fights, 110 player wins and 52 losses.** One additional Fai–Scarbit fight hit the safety cap. It remains an incomplete campaign. Four isolated reruns of that seed ended normally in losses. The cap could not be reproduced. Dash used the Maxx Mechanologist bot after choosing an actual starting item. Kano used the generic bot. These profiles do not capture expert play. Lexi and Dash both stopped by round two. Kano lost all four round-four visits.

**Round four in context.** Before selling Ward, the 40-run cautious batch produced two round-four wins from ten visits. The same route policy with Ward produced seven wins from ten. The 15 alternate runs added five wins in eight visits. Combined, player bots won 12 of 18 carried-health attempts. The separate fresh-life tests went 13–5 with no draws, compared with 14–2–2 previously. The samples are small and hero selection matters. Bravo accounted for all four Strix wins. These results cannot establish a human clear rate or isolate the effect of Ward from randomness.

**Method.** The primary batch used eight seeds per hero. The alternate batch reused seeds 4–8 for Bravo, Fai and Kano to sample the Collector and Veteran. Both policies chose the first offered opener and first route through round four. All selected Woottonhog, Scarbit and Togark. The main policy saved five gold before round six. The alternate spent earlier and could take the trap. Some engine shuffles use independent randomness. Repeated seeds are not independent samples or exact replays. Exploratory runs and checkpoint retries are excluded. Encounter rows without campaign evidence retain design judgments informed by the previous matchup matrix.

## Ratings

Fun covers satisfying choices, playability covers clarity and pace, balance covers fairness and rewards, interest covers theme and replay value, and uniqueness compares mechanics within this act. All are judgments out of ten. Each criterion and scenario carries equal weight. The last column counts player wins over completed fights in the two scored batches. A dash means no recorded battle for that row.

| Group | Fun | Playability | Balance | Interest | Uniqueness | Mean |
|---|---:|---:|---:|---:|---:|---:|
| Main route | 8.07 | 7.87 | 6.80 | 8.00 | 7.47 | 7.64 |
| Optional hunts | 7.60 | 7.80 | 6.60 | 8.00 | 7.20 | 7.44 |
| Travel events | 7.57 | 8.57 | 7.29 | 7.43 | 6.86 | 7.54 |
| All scenarios | 7.85 | 8.04 | 6.89 | 7.85 | 7.26 | 7.58 |

### Main route

| Round | Scenario | Fun | Playability | Balance | Interest | Uniqueness | Previous | Now | Campaign wins / finished |
|---:|---|---:|---:|---:|---:|---:|---:|---:|---:|
| 1 | Woottonhog | 7 | 9 | 7 | 6 | 6 | 7.2 | 7.0 | 38/55 |
| 1 | Barraging Brawnhide | 8 | 8 | 7 | 7 | 7 | 7.4 | 7.4 | — |
| 1 | Belcher | 8 | 7 | 6 | 8 | 7 | 7.2 | 7.2 | — |
| 2 | Scarbit Pair | 8 | 7 | 6 | 7 | 6 | 7.6 | 6.8 | 29/37 |
| 2 | The Hide Tanner | 7 | 7 | 7 | 7 | 6 | 6.8 | 6.8 | — |
| 3 | Togark the Wrangler | 9 | 9 | 6 | 9 | 9 | 8.6 | 8.4 | 18/29 |
| 3 | Avalanche Caller | 8 | 8 | 7 | 8 | 9 | 8.0 | 8.0 | — |
| 4 | Hecklers at Dawn | 8 | 8 | 7 | 8 | 7 | 6.4 | 7.6 | 5/11 |
| 4 | Strix at the Kill | 9 | 8 | 6 | 9 | 9 | 8.0 | 8.2 | 4/4 |
| 4 | The Showboating Guardian | 8 | 8 | 8 | 9 | 8 | 8.2 | 8.2 | 3/3 |
| 5 | The Boneyard Keeper | 7 | 7 | 7 | 8 | 7 | 7.2 | 7.2 | 5/7 |
| 5 | The Claw Collector | 8 | 8 | 6 | 8 | 7 | 7.6 | 7.4 | 2/5 |
| 6 | The Gougemoor High Roller | 9 | 8 | 7 | 9 | 8 | 8.2 | 8.2 | 3/5 |
| 6 | The Bonebreaker Veteran | 8 | 8 | 8 | 8 | 7 | 6.8 | 7.8 | 1/2 |
| 7 | Stampede Alpha | 9 | 8 | 7 | 9 | 9 | 8.4 | 8.4 | 2/4 |

**Woottonhog** — At 38 wins in 55 attempts, the riverbank is a meaningful first test. The repeated attack still asks the same question.

**Barraging Brawnhide** — The five-gold route helps fund protection, but the price of taking early damage is high.

**Belcher** — A leaked hit can still cost an entire hand. The reward remains modest for that risk.

**Scarbit Pair** — The second bite is easy to understand. Dash and Lexi never got past the pair and one Fai fight hit the simulation cap.

**The Hide Tanner** — Discard-dependent Might is readable, with limited opportunity for the defender to influence it.

**Togark the Wrangler** — The expiring trap still offers the best tactical puzzle. Arriving wounded makes losing the equipment particularly costly.

**Avalanche Caller** — Rubble and the hammer give a distinct alternative. Neither primary campaign policy selected this branch.

**Hecklers at Dawn** — The visible jab and two stronger poison attacks demand early blocks. Dusk puts a limit on waiting. Five of eleven campaign attempts succeeded.

**Strix at the Kill** — The flock still rewards a large blow or three hits. Dusk removes the empty-deck draw, although all four campaign attempts were Bravo victories.

**The Showboating Guardian** — Ward gives an alternative way to manage damage while avoiding a costly full block. Five gold helps rebuild savings.

**The Boneyard Keeper** — Clash remains a check on deck composition. The five wins in seven attempts came entirely from Bravo.

**The Claw Collector** — The Collector punished depleted hands in the alternate route. Two victories in five fights provide limited evidence.

**The Gougemoor High Roller** — The wager remains a good counterpoint to the pit. Saving for a power makes the pre-fight spending decision more interesting.

**The Bonebreaker Veteran** — One opening ritual and more payable attacks reduced idle turns from 17/45 to 9/36. The high-power threat survived the change.

**Stampede Alpha** — All four boss attempts began with 9–16 life. The ability to cancel a charge still matters with the medic and powers available.

### Optional hunts

| Round | Scenario | Fun | Playability | Balance | Interest | Uniqueness | Previous | Now | Campaign wins / finished |
|---:|---|---:|---:|---:|---:|---:|---:|---:|---:|
| 4 | Rek’vas Venomscale | 7 | 8 | 7 | 7 | 6 | 7.0 | 7.0 | — |
| 4 | Boneseer | 9 | 8 | 6 | 9 | 9 | 8.2 | 8.2 | — |
| 4 | Kayo, Berserker Runt | 7 | 8 | 6 | 8 | 6 | 7.0 | 7.0 | — |
| 7 | Rhinar | 7 | 7 | 7 | 7 | 6 | 6.6 | 6.8 | — |
| 7 | Suraj the Oracle | 8 | 8 | 7 | 9 | 9 | 8.2 | 8.2 | — |

**Rek’vas Venomscale** — The hunt can replace part of the money spent on Ward. Its venom still resembles the ambush.

**Boneseer** — The ritual remains a distinctive fight. Phantasm still makes the difficulty sensitive to which hero entered.

**Kayo, Berserker Runt** — The Sword is a powerful incentive, but a poor roll can wipe out several rounds of saved life.

**Rhinar** — The purse can pay for Sown Seed or the medic. Intimidate still constrains the defensive response.

**Suraj the Oracle** — The eight-gold prize covers either power. The late timing still limits the payoff from Broken Hourglass.

### Travel events

| Round | Scenario | Fun | Playability | Balance | Interest | Uniqueness | Previous | Now | Campaign wins / finished |
|---:|---|---:|---:|---:|---:|---:|---:|---:|---:|
| 1 | Scarborough’s Forward Camp | 7 | 9 | 7 | 7 | 6 | 7.2 | 7.2 | — |
| 1 | Bloodroot Ford | 8 | 9 | 8 | 8 | 9 | 8.4 | 8.4 | — |
| 4 | Haldor Root Warren | 7 | 9 | 8 | 6 | 5 | 7.0 | 7.0 | — |
| 4 | Wintergold in Bloom | 7 | 9 | 7 | 7 | 6 | 7.0 | 7.2 | — |
| 5 | The Hunters’ Supply Cache | 8 | 8 | 7 | 8 | 7 | 7.6 | 7.6 | — |
| 7 | The Boneyard Tribute | 8 | 8 | 7 | 8 | 8 | 7.8 | 7.8 | — |
| 7 | Trapped Pathway | 8 | 8 | 7 | 8 | 7 | 7.0 | 7.6 | — |

**Scarborough’s Forward Camp** — Paid healing helped meet round four with life to spare in some runs. Spending two gold still permits a Ward purchase after three standard wins.

**Bloodroot Ford** — Both animals are valid targets. Saving gold at the Ford also helps cover the Ward.

**Haldor Root Warren** — The value of removal depends on deck size. The extra two life at Wintergold is tempting before the ambush.

**Wintergold in Bloom** — Six life before the lost camp made the difference between very low and playable starting totals. The simulation always took that option.

**The Hunters’ Supply Cache** — The cache now competes with both the earlier Ward and late powers. Spending nine gold early limits repeated healing here.

**The Boneyard Tribute** — The two-gold heal and five-gold medic together let both successful runs spend their last seven gold.

**Trapped Pathway** — The purse can buy either a power or a heal. One Fai run took the trap at 11 life, then paid for healing and entered the boss at 13.

## Verification and reproduction

The PHP regressions passed with Content Pack 1 off and on (306 and 414 combinations), as did all ten event tests. The board and campaign layout harnesses passed on Chromium, Firefox and WebKit. The board checks include Dusk and the campaign checks cover affordability, purchases and persistence.

From the repository root, use the following PowerShell commands in a fresh shell. The JSON lines include each fight’s opponent, entry life, exit life, winner and turn number. The safety limit is 60 turns or 1,400 bot steps. The runner returns a failure exit status if a fight stalls or reaches the limit.

```powershell
$env:CAUTIOUS = '1'
node DevTools/FaB/sim-savage-lands.cjs 8
$env:FLANK = '1'
$env:FIRST_SEED = '4'
node DevTools/FaB/sim-savage-lands.cjs 5 bravo kano fai
php DevTools/FaB/test-savage-lands-matches.php rogue033 rogue034 rogue039 rogue048
```

Set SKIP_WARD to 1 for the comparison policy. The test harness also supports diagnostic branching. Leave BRANCHES unset for normal loss-ending campaigns.
