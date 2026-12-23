# Savage Lands | After the encounter update

See the [campaign balance review](SavageLandsCampaignReview.md) for the subsequent tuning and carried-health runs.

**7.50/10, up from 7.13.** Travel improved the most, from 6.66 to 7.43. The trap can now fund a heal or help change a card’s pitch. The Alpha gives players a second reason to save an attack when its life falls to 12. The biggest remaining concern is round four. Player bots still won 14 of 18 games there.

[Original review and scoring rubric](SavageLandsReview.md) · [Campaign](World.json) · [Combat](Rules.php) · [Travel](Events.js) · [Match harness](../../DevTools/FaB/test-savage-lands-matches.php)

The same five dimensions carry equal weight. Fun measures satisfying decisions, playability measures clarity and pace, balance measures risk and fairness, interest measures theme and replay value, and uniqueness measures mechanical variety within this act. Scores are judgments on a ten-point scale. Unchanged scores reflect either similar play or offsetting tradeoffs. Each scenario has equal weight regardless of appearance frequency.

| Group | Fun | Playability | Balance | Interest | Uniqueness | Mean |
|---|---:|---:|---:|---:|---:|---:|
| Main route | 7.93 | 7.87 | 6.80 | 7.87 | 7.40 | 7.57 |
| Optional hunts | 7.60 | 7.80 | 6.40 | 8.00 | 7.20 | 7.40 |
| Travel events | 7.43 | 8.43 | 7.29 | 7.29 | 6.71 | 7.43 |
| All scenarios | 7.74 | 8.00 | 6.85 | 7.74 | 7.19 | 7.50 |

## What the tests showed

The original 120 games produced **70 wins, 47 losses and three draws** from the player side. The first full rerun produced 72 wins, 46 losses and two draws. After refining the Caller and Veteran, I replaced affected rows with their latest six-game reruns. The resulting comparison contains **73 wins, 45 losses and two draws**, with no stalls or capped games. W–L–D uses that same player perspective.

* **Caller** released one observed avalanche in the first pass. Prioritizing Rockslide when the hammer remains affordable or is already out of reach raised that to nine. Anothos accounted for 25 of 30 recorded attacks. The mechanic now appears reliably in the sample, at some cost to variety.
* **Veteran** produced 35 observed Might tokens across six games. Four turns showed Cast Bones in the played-card list. These are separate measurements. A token can come from other effects and sampling between bot steps can miss transient events. The rise from 8/38 to 17/45 attackless turns merits attention even though some were setup turns.
* **Alpha** registered 23 interrupted turns, eight charged turns and seven resting turns. Six attacks carried the charge bonus. Attackless turns fell from 14/38 to 10/36. Both versions won twice against the player bots.
* **Round four** went from 14–1–3 to 14–2–2. The pit now offers more gold for a tougher fight. Hecklers and Strix still account for both draws.
* **Regression coverage** passed with Content Pack 1 disabled and enabled, covering 306 and 414 starter and encounter combinations respectively. All nine event tests passed. The campaign and board suites passed in Chromium, Firefox and WebKit, including the single-use medic and charge indicator.

Bravo, Fai and Lexi each used two seeds per enemy. These isolated matches use starter life, fixed progression, no Ford preparation and no carried rewards. They do not measure human enjoyment or the effect of late healing on complete runs. No human playtest, full-run balance study or Kano and Dash matchup matrix was performed.

## Scores by scenario

### Main route

| Round | Scenario | Fun | Playability | Balance | Interest | Uniqueness | Before | Now | W–L–D |
|---:|---|---:|---:|---:|---:|---:|---:|---:|---:|
| 1 | Woottonhog | 7 | 9 | 8 | 6 | 6 | 6.8 | 7.2 | 4–2–0 |
| 1 | Barraging Brawnhide | 8 | 8 | 7 | 7 | 7 | 7.4 | 7.4 | 3–3–0 |
| 1 | Belcher | 8 | 7 | 6 | 8 | 7 | 7.2 | 7.2 | 3–3–0 |
| 2 | Scarbit Pair | 8 | 9 | 8 | 7 | 6 | 7.6 | 7.6 | 4–2–0 |
| 2 | The Hide Tanner | 7 | 7 | 7 | 7 | 6 | 6.8 | 6.8 | 3–3–0 |
| 3 | Togark the Wrangler | 9 | 9 | 7 | 9 | 9 | 8.4 | 8.6 | 3–3–0 |
| 3 | Avalanche Caller | 8 | 8 | 7 | 8 | 9 | 7.4 | 8.0 | 3–3–0 |
| 4 | Hecklers at Dawn | 7 | 7 | 5 | 7 | 6 | 6.0 | 6.4 | 5–0–1 |
| 4 | Strix at the Kill | 9 | 8 | 5 | 9 | 9 | 8.0 | 8.0 | 5–0–1 |
| 4 | The Showboating Guardian | 8 | 8 | 8 | 9 | 8 | 7.8 | 8.2 | 4–2–0 |
| 5 | The Boneyard Keeper | 7 | 7 | 7 | 8 | 7 | 7.0 | 7.2 | 4–2–0 |
| 5 | The Claw Collector | 8 | 8 | 7 | 8 | 7 | 7.0 | 7.6 | 4–2–0 |
| 6 | The Gougemoor High Roller | 9 | 8 | 7 | 9 | 8 | 8.2 | 8.2 | 4–2–0 |
| 6 | The Bonebreaker Veteran | 7 | 7 | 6 | 7 | 7 | 6.8 | 6.8 | 2–4–0 |
| 7 | Stampede Alpha | 9 | 8 | 7 | 9 | 9 | 7.8 | 8.4 | 4–2–0 |

**Woottonhog** — The Ford now helps the hog route too. The preview explains the exact +1 threshold. The deck still repeats a single attack.

**Barraging Brawnhide** — The horn and free weapon still price a two-card block well. The Ford interaction already existed here.

**Belcher** — The first-hit puzzle works. Little separates its ideal defense from the next round’s pair.

**Scarbit Pair** — The second bite remains an especially readable introduction to chains.

**The Hide Tanner** — A single discard creates a visible future threat, but the player has little control over the roll.

**Togark the Wrangler** — The trap expiry is explicit, so the player can plan an unboosted attack or wait for the bow.

**Avalanche Caller** — One initial Rubble and a higher activation priority produced nine observed avalanches across six matches. The hammer followed frequently, but seven of 35 completed turns had no attack.

**Hecklers at Dawn** — An extra dose on the first two-attack turn creates a reason to watch the chain beyond the opener. The two extra life did little for difficulty.

**Strix at the Kill** — Three hits in one turn now offer small attacks a way to scatter the flock. Even at 18 life the flock failed to beat a player bot.

**The Showboating Guardian** — The 20-life pit opponent pays five gold for risking the Vigor penalty. This is now the only round-four fight that won a match.

**The Boneyard Keeper** — Saving a playable attack reduced attackless turns from 15/42 to 12/40. Clash still favors certain decks.

**The Claw Collector** — The +1 on a follow-up claw gives a reason to hold defense after Wild Ride. Peak power rose from seven to eight.

**The Gougemoor High Roller** — Spending equipment to win a token remains one of the strongest choices. Wager mechanics are unchanged.

**The Bonebreaker Veteran** — Exchanging a card for Cast Bones standardizes hand size. The Veteran protects the opener and peaked at 12 power, but 17 of 45 completed turns had no attack.

**Stampede Alpha** — The visible charge and repeated threats at 12 life change endgame priorities. The rescue now resolves the expedition story.

### Optional hunts

| Round | Scenario | Fun | Playability | Balance | Interest | Uniqueness | Before | Now | W–L–D |
|---:|---|---:|---:|---:|---:|---:|---:|---:|---:|
| 4 | Rek’vas Venomscale | 7 | 8 | 7 | 7 | 6 | 7.0 | 7.0 | 4–2–0 |
| 4 | Boneseer | 9 | 8 | 6 | 9 | 9 | 8.0 | 8.2 | 3–3–0 |
| 4 | Kayo, Berserker Runt | 7 | 8 | 6 | 8 | 6 | 6.6 | 7.0 | 3–3–0 |
| 7 | Rhinar | 7 | 7 | 6 | 7 | 6 | 6.2 | 6.6 | 4–2–0 |
| 7 | Suraj the Oracle | 8 | 8 | 7 | 9 | 9 | 7.8 | 8.2 | 4–2–0 |

**Rek’vas Venomscale** — Timed Bloodrot still overlaps the raiders, though the equipment reward fills a distinct role.

**Boneseer** — The ritual and Phantasm counter remain compelling. Seeing Mark of Mastery’s effect before committing improves the hunt decision.

**Kayo, Berserker Runt** — Three gold limits the windfall alongside the Sword. Its impact is easier to evaluate before the fight. A 14-power peak keeps the risk high.

**Rhinar** — Six gold now pays for a late heal. The displayed pitch payoff makes it easier to judge the risk of Intimidate.

**Suraj the Oracle** — The scripted opener is disclosed. Eight gold helps pay the medic, though Broken Hourglass still has only one fight to matter.

### Travel events

| Round | Scenario | Fun | Playability | Balance | Interest | Uniqueness | Before | Now |
|---:|---|---:|---:|---:|---:|---:|---:|---:|
| 1 | Scarborough’s Forward Camp | 7 | 9 | 7 | 7 | 6 | 6.2 | 7.2 |
| 1 | Bloodroot Ford | 8 | 9 | 8 | 8 | 9 | 7.6 | 8.4 |
| 4 | Haldor Root Warren | 7 | 9 | 8 | 6 | 5 | 7.0 | 7.0 |
| 4 | Wintergold in Bloom | 7 | 8 | 7 | 7 | 6 | 7.0 | 7.0 |
| 5 | The Hunters’ Supply Cache | 8 | 8 | 7 | 8 | 7 | 7.4 | 7.6 |
| 7 | The Boneyard Tribute | 8 | 8 | 7 | 8 | 8 | 7.4 | 7.8 |
| 7 | Trapped Pathway | 7 | 8 | 7 | 7 | 6 | 4.0 | 7.0 |

**Scarborough’s Forward Camp** — A reroll adds lasting value to scouting. The medic remains attractive because event healing can exceed starting life.

**Bloodroot Ford** — Every opening pair includes at least one animal that can be weakened. The alternative now gives exact odds.

**Haldor Root Warren** — Rest or thin the deck. The simple trade still works.

**Wintergold in Bloom** — Immediate recovery versus a healing card still rewards thinking about future draws.

**The Hunters’ Supply Cache** — Three life alongside the pitch change makes skipping the market less punishing. The medic gives saved gold a later use.

**The Boneyard Tribute** — A mandatory shortlist of up to four random distinct cards makes the rare power a real sacrifice in larger decks. Small decks often still get their preferred cut.

**Trapped Pathway** — The shortcut funds the last fire and can buy time to recolor a card. It is less attractive with plenty of gold, and the safe route still overlaps Leave.

## Remaining design risks

The final medic is a single purchase. Extra gold beyond that still has limited value. The trap’s pitch option helps players who already have enough gold. The short world-map route shares the medic and the revised encounters, but the ratings assume the full campaign. The two openings that reward a full block still overlap. The new Strix condition helps small attacks, while abilities that deal damage without hitting remain less effective against the Alpha.
