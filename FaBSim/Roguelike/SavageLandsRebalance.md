# Savage Lands | Ward, merchants and starting decks

[All 122 campaign histories](SavageLandsRebalanceRuns.md) · [Campaign runner](../../DevTools/FaB/sim-savage-lands.cjs)

Dash and Lexi reached the first merchant in **20 of 32** primary starts, up from 6 of 32. Four of nine final visits resulted in a power purchase, up from zero of 13. Overall primary clears dropped from nine to five across 112 starts. These changes improved opening survival and gave players more ways to spend gold. The later physical fights remain hard for most builds.

## What changed

| Item | Previous | Current |
|---|---|---|
| Ward of Protection | 9 gold, unlimited turns | 6 gold, four uses per fight |
| Acorn of Korshem | 7 gold | 3 gold |
| Sown Seed | 6 gold | 2 gold |
| One-time medic | 5 gold | 4 gold |

Ward still removes two power from the first attack targeting the hero each turn. It cannot trigger twice in the same turn. The first four qualifying turns consume its charges. A new fight restores both. Copies increase the reduction and share the four uses. The Savage Lands limit appears in the shop, inventory and reward text. The printed card image still shows the base effect. The shorter legacy route retains its original boss prices. Ward outside Savage Lands retains its original duration.

Fresh standalone Savage Lands campaigns add Ironrot Legs and six more attack cards to every Dash and Lexi background. Three additions per hero pitch for three resources. The four original kit cards and the first-win rations remain. No encounter rules or opponent stats vary by player hero.

* **Dash** gains red T-Bone, Jump Start and Payload, plus blue Under Loop, Zipper Hit and Zero to Sixty. Extra Mechanologist attacks support Boost, and Under Loop can return to the deck. The Metrix Racer starts with 23 cards.
* **Lexi** gains red Endless Arrow, Remorseless and Scar for a Scar, plus blue Searing Shot, Bolt’n Shot and Sleep Dart. Endless Arrow can return on hit and Scar for a Scar can attack from hand. The Roadside Bandit starts with 22 cards.

## How to read the results

Each strategy starts eight campaigns per hero using the same backgrounds, seed range and spending rules as the [previous merchant review](SavageLandsMerchantReview.md). The route follows Woottonhog, Scarbit Pair and Togark, then a round-four fight, Keeper, High Roller and Alpha. The bots use the forward camp, Wintergold, supply cache and Tribute. They skip optional hunts, take the first card reward and carry life, equipment, cards, powers and gold. A loss ends the run. A draw replays from the same checkpoint.

The first strategy buys Ward before healing. The second skips Ward and buys from randomized stock. Both prioritize ordinary healing at the last shop, then the medic, Acorn and Seed, in that order. This favors Acorn whenever both powers are affordable. Samples are small and shuffles can vary even at the same route seed. Differences between batches do not isolate the effect of a single change.

Round columns count campaigns that reached each fight. Visits include the cache. Shop spending excludes the two-gold payments at the forward camp and Tribute. Unspent gold includes early losses.

## Comparing the strategies

| Batch | Starts | R4 | R5 | R6 | Alpha | Clears | Shop gold spent | Ward gold | Ward share | Acorns | Seeds | Medics |
|---|---:|---:|---:|---:|---:|---:|---:|---:|---:|---:|---:|---:|
| Previous Ward | 56 | 29 | 25 | 18 | 10 | 6 | 404 | 261 | 64.6% | 0 | 0 | 1 |
| Previous skip | 56 | 30 | 21 | 5 | 3 | 3 | 325 | 0 | 0.0% | 0 | 0 | 0 |
| Two-use trial | 56 | 37 | 27 | 5 | 2 | 1 | 416 | 222 | 53.4% | 0 | 1 | 0 |
| Four-use Ward | 56 | 35 | 30 | 12 | 6 | 3 | 432 | 210 | 48.6% | 3 | 1 | 1 |
| Current skip | 56 | 34 | 28 | 7 | 3 | 2 | 388 | 0 | 0.0% | 0 | 0 | 0 |

* **Ward.** The two-use pilot left only five runs in round six. Four uses restored some of its value. The round-six gap between buying and skipping Ward narrowed from 18 versus 5 to 12 versus 7. The first merchant usually receives players with ten gold. Buying Ward now leaves four, enough for equipment or a refresh and a common card. Ward purchase frequency is scripted, so spending share measures the cost of the policy, not player demand.
* **Last fire.** All nine visitors could afford either power on entry. Three bought Acorn, one bought Seed and one paid the medic. All four power purchases were by Bravo. The other five heroes besides Bravo and Arakni never reached the Alpha on this route. The sample is too small to infer the best power or price for them.
* **Keeper.** Dash won one of ten visits and Lexi zero of nine. Bravo won eleven of fourteen. This is the largest remaining obstacle on the tested route. Compare the Collector route before changing a shared opponent. No enemy health, deck, damage, behavior or reward was tuned for a particular hero.
* **Coverage.** The final comparison covers 112 starts and 472 battles. Another ten starts across five alternate backgrounds added 46 battles. Eight alternate starts beat Togark, and all six reaching the Keeper lost there. These alternate starts and the two-use trial are excluded from the primary comparison.

## All heroes, primary starts

| Hero | Starts | R3 | R4 | R5 | R6 | Alpha | Clears |
|---|---:|---:|---:|---:|---:|---:|---:|
| arakni | 16 | 16 | 8 | 7 | 1 | 1 | 1 |
| bravo | 16 | 16 | 15 | 14 | 11 | 8 | 4 |
| dash | 16 | 16 | 10 | 10 | 1 | 0 | 0 |
| dorinthea | 16 | 10 | 4 | 2 | 0 | 0 | 0 |
| fai | 16 | 11 | 6 | 5 | 0 | 0 | 0 |
| kano | 16 | 16 | 16 | 11 | 6 | 0 | 0 |
| lexi | 16 | 14 | 10 | 9 | 0 | 0 | 0 |

### Buy Ward first

| Hero | R1 | R2 | R3 | R4 | R5 | R6 | Alpha | Clears | Visits | Spent | Unspent |
|---|---:|---:|---:|---:|---:|---:|---:|---:|---:|---:|---:|
| arakni | 8 | 8 | 8 | 4 | 4 | 0 | 0 | 0 | 8 | 44 | 38 |
| bravo | 8 | 8 | 8 | 8 | 8 | 8 | 6 | 3 | 22 | 129 | 9 |
| dash | 8 | 8 | 8 | 5 | 5 | 0 | 0 | 0 | 10 | 60 | 28 |
| dorinthea | 8 | 6 | 5 | 2 | 1 | 0 | 0 | 0 | 3 | 21 | 31 |
| fai | 8 | 6 | 6 | 3 | 2 | 0 | 0 | 0 | 5 | 36 | 25 |
| kano | 8 | 8 | 8 | 8 | 5 | 4 | 0 | 0 | 13 | 81 | 30 |
| lexi | 8 | 7 | 7 | 5 | 5 | 0 | 0 | 0 | 10 | 61 | 21 |
| **Total** | 56 | 51 | 50 | 35 | 30 | 12 | 6 | 3 | 71 | 432 | 182 |

| Round | Visits | Buyers | Mean gold in | Total spent | Mean gold left | Mean life gained | Sales on display | Discount purchases |
|---|---:|---:|---:|---:|---:|---:|---:|---:|
| 4 | 35 | 35 | 10.0 | 276 | 2.1 | 2.7 | 19 | 7 |
| 5 | 30 | 29 | 5.6 | 120 | 1.6 | 6.7 | 10 | 0 |
| 7 | 6 | 6 | 6.2 | 36 | 0.2 | 6.7 | 2 | 0 |

### Skip Ward

| Hero | R1 | R2 | R3 | R4 | R5 | R6 | Alpha | Clears | Visits | Spent | Unspent |
|---|---:|---:|---:|---:|---:|---:|---:|---:|---:|---:|---:|
| arakni | 8 | 8 | 8 | 4 | 3 | 1 | 1 | 1 | 8 | 46 | 37 |
| bravo | 8 | 8 | 8 | 7 | 6 | 3 | 2 | 1 | 15 | 90 | 18 |
| dash | 8 | 8 | 8 | 5 | 5 | 1 | 0 | 0 | 10 | 59 | 34 |
| dorinthea | 8 | 6 | 5 | 2 | 1 | 0 | 0 | 0 | 3 | 19 | 33 |
| fai | 8 | 6 | 5 | 3 | 3 | 0 | 0 | 0 | 6 | 36 | 25 |
| kano | 8 | 8 | 8 | 8 | 6 | 2 | 0 | 0 | 14 | 83 | 25 |
| lexi | 8 | 7 | 7 | 5 | 4 | 0 | 0 | 0 | 9 | 55 | 24 |
| **Total** | 56 | 51 | 49 | 34 | 28 | 7 | 3 | 2 | 65 | 388 | 196 |

| Round | Visits | Buyers | Mean gold in | Total spent | Mean gold left | Mean life gained | Sales on display | Discount purchases |
|---|---:|---:|---:|---:|---:|---:|---:|---:|
| 4 | 34 | 34 | 10.0 | 257 | 2.4 | 2.9 | 18 | 7 |
| 5 | 28 | 27 | 5.9 | 116 | 1.8 | 7.1 | 10 | 0 |
| 7 | 3 | 3 | 5.3 | 15 | 0.3 | 6.7 | 2 | 2 |

## Verification

All 122 final runs reconciled carried life and gold across travel, combat and purchases. Six draws replayed without retrying a loss. Tests covered the two content configurations, all 12 event cases, merchant purchases and starting kits. The browser suite ran in Chromium, Firefox and WebKit, with a separate four-use purchase and reload check at 320 and 1100 pixels.

The first four-use batch uncovered exhaustion cases involving attacks with insufficient pitch and an arrow stuck behind a defense reaction. The shared draw check now handles those cases. The Lexi bot also keeps its last arrow when paying to load a bow. Affected starts were rerun from the beginning. The no-Ward comparison was retained because none of those runs obtained Ward and its primary Lexi build uses the zero-cost Red Liner.

### Repeat from the repository root

Use the default seed range and one attempt per loss in a fresh PowerShell session.

```powershell
$env:CAUTIOUS='1'
$env:SKIP_WARD='0'
node DevTools/FaB/sim-savage-lands.cjs 8
$env:SKIP_WARD='1'
node DevTools/FaB/sim-savage-lands.cjs 8
$env:SKIP_WARD='0'
$env:ALT_BACKGROUNDS='1'
node DevTools/FaB/sim-savage-lands.cjs 2 dash lexi
```
