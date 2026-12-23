# Savage Lands merchant playtest

[Campaign histories](SavageLandsMerchantRuns.md) · [Previous run review](SavageLandsOpeningReview.md) · [Campaign runner](../../DevTools/FaB/sim-savage-lands.cjs)

Across 112 carried-health campaigns, buying Ward first led to six clears in 56 starts. Skipping it led to three clears in 56 starts. The previous primary batch cleared twice in 56 starts. Only Bravo and Arakni cleared in this test. These are small bot samples with different battle shuffles. They cannot establish a human win rate or isolate a single change.

## What the player can buy

The full standalone campaign offers two map shops. Both use the existing card grid with two class slots, a talent or class slot, two equipment slots, two generic cards and one power. The shops filter owned gear and powers and reserve the guaranteed powers for their named merchants. One in three stock rolls discounts a random item by half. A refresh costs two gold, keeps guaranteed offers and excludes the remaining cards from the previous display. The healer and card removal each start at one gold and increase by one after use, with separate prices carried between visits. Normal healing restores up to five life without exceeding starting life.

- **Round four, Lost Camp Outfitter.** Ward of Protection costs nine gold. The round-five supply cache reopens this inventory or lets the player take the recovery and pitch change. Returning to the map and completing an optional hunt preserve purchases and discounts.
- **Round seven, Last Fire Trader.** Acorn of Korshem costs seven gold and Sown Seed costs six. A one-time medic costs five and can raise life above its starting value. These purchases have moved out of the fight previews. The shorter legacy route retains its previous boss offers.

## Campaigns

Each row counts entries into each round, with a replayed draw counted once. Visits include the cache. Spent and unspent gold are totals for that hero across all eight starts. Spending includes shop purchases and services. Event payments are tracked separately in the run histories.

### Buy Ward first

| Hero | R1 | R2 | R3 | R4 | R5 | R6 | Alpha | Clears | Visits | Spent | Unspent |
|---|---:|---:|---:|---:|---:|---:|---:|---:|---:|---:|---:|
| arakni | 8 | 8 | 8 | 4 | 4 | 3 | 3 | 3 | 11 | 65 | 29 |
| bravo | 8 | 8 | 8 | 8 | 7 | 7 | 5 | 3 | 20 | 124 | 7 |
| dash | 8 | 8 | 8 | 1 | 1 | 0 | 0 | 0 | 2 | 12 | 50 |
| dorinthea | 8 | 6 | 5 | 4 | 3 | 1 | 1 | 0 | 8 | 53 | 15 |
| fai | 8 | 6 | 6 | 3 | 2 | 1 | 0 | 0 | 5 | 36 | 28 |
| kano | 8 | 8 | 8 | 8 | 7 | 6 | 1 | 0 | 16 | 102 | 22 |
| lexi | 8 | 7 | 7 | 1 | 1 | 0 | 0 | 0 | 2 | 12 | 44 |
| **Total** | 56 | 51 | 50 | 29 | 25 | 18 | 10 | 6 | 64 | 404 | 195 |

### Skip Ward

| Hero | R1 | R2 | R3 | R4 | R5 | R6 | Alpha | Clears | Visits | Spent | Unspent |
|---|---:|---:|---:|---:|---:|---:|---:|---:|---:|---:|---:|
| arakni | 8 | 8 | 8 | 4 | 3 | 1 | 1 | 1 | 8 | 46 | 37 |
| bravo | 8 | 8 | 8 | 8 | 7 | 3 | 2 | 2 | 17 | 104 | 12 |
| dash | 8 | 8 | 7 | 3 | 1 | 0 | 0 | 0 | 4 | 24 | 41 |
| dorinthea | 8 | 6 | 5 | 3 | 1 | 0 | 0 | 0 | 4 | 26 | 29 |
| fai | 8 | 6 | 6 | 3 | 3 | 0 | 0 | 0 | 6 | 36 | 28 |
| kano | 8 | 8 | 8 | 8 | 5 | 1 | 0 | 0 | 13 | 77 | 25 |
| lexi | 8 | 7 | 7 | 1 | 1 | 0 | 0 | 0 | 2 | 12 | 44 |
| **Total** | 56 | 51 | 49 | 30 | 21 | 5 | 3 | 3 | 54 | 325 | 216 |

## Spending by visit

Gold in, gold left and life gained are per-visit averages. Spending is total gold. Sale displays include any discount still available from the prior visit. The separately logged refresh can also generate a discount.

| Round | Visits | Buyers | Gold in | Spent | Gold left | Life gained | Sale displays on entry | Discounted purchases |
|---|---:|---:|---:|---:|---:|---:|---:|---:|
| 4 | 29 | 29 | 10.0 | 279 | 0.4 | 2.1 | 16 | 0 |
| 5 | 25 | 25 | 3.9 | 74 | 1.0 | 5.5 | 14 | 3 |
| 7 | 10 | 10 | 5.2 | 51 | 0.1 | 5.7 | 5 | 1 |

The table above covers Ward first. The table below covers skipping Ward.

| Round | Visits | Buyers | Gold in | Spent | Gold left | Life gained | Sale displays on entry | Discounted purchases |
|---|---:|---:|---:|---:|---:|---:|---:|---:|
| 4 | 30 | 30 | 10.0 | 215 | 2.8 | 2.8 | 15 | 6 |
| 5 | 21 | 20 | 6.2 | 95 | 1.7 | 7.1 | 7 | 0 |
| 7 | 3 | 3 | 5.3 | 15 | 0.3 | 6.7 | 2 | 2 |

## Balance findings

1. **Ward crowds out other purchases.** All 29 first visits under the Ward policy started with ten gold. Ward took nine, or 261 of 404 gold spent across all shops. All 29 purchases were dictated by the policy. The stronger evidence of its value is the later survival gap. Of those who reached the first merchant, 18/29 reached round six with Ward and 5/30 without it. The comparison also changes what else the bots can afford.
2. **The last shop rewards saving.** The bots paid two gold at the Tribute before shopping, then prioritized healing. None bought Acorn or Sown Seed. Before paying the Tribute all 13 visitors could afford Sown Seed. Only four could still afford it on arrival, before any healing. The one-time medic sold once. Test a power-first or hunt-funded route before changing the prices.
3. **Most stranded gold belongs to early losses.** Of the 195 gold left across the Ward batch, 156 belonged to runs that ended before reaching the first shop. Across both batches Dash and Lexi reached round four only 6 times in 32 starts. Additional spending options at the last fire cannot help them against Togark.
4. **Refresh and removal need human playtesting.** The alternate script refreshed once. Neither policy removes cards. The UI and event tests exercise these services, but this experiment offers little evidence on players’ willingness to pay for them.

## Method and checks

Eight starts per hero per strategy, seeds 1–8. The runner uses the same primary builds and cautious route as the prior review. It pays the forward camp, uses Wintergold, browses the cache, pays the Tribute when affordable and skips optional hunts. It takes the first reward and carries health, gold, deck, gear and powers. Both policies prioritize ordinary healing after the Ward decision, then the final medic and fixed powers, then affordable powers or gear for free slots. Discounted class cards and leftover boss gold can also fund card purchases.

The 456 resolved battles include two draws. Bravo seed 3 initially hit the turn cap against the Keeper in one strategy and the Alpha in the other. After extending the existing fatigue check for the stranded cards, both starts were rerun from the beginning. Each drew and replayed its stalled fight from the same checkpoint. No losses were retried. All 112 gold balances reconcile with event payments, combat rewards and shop transactions.

Run from the project root in PowerShell with other simulation options at their defaults.

```powershell
$env:CAUTIOUS='1'
$env:SKIP_WARD='0'
node DevTools/FaB/sim-savage-lands.cjs 8
$env:SKIP_WARD='1'
node DevTools/FaB/sim-savage-lands.cjs 8
```
