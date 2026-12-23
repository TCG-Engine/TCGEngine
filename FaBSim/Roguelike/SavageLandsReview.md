# Savage Lands | FaBSim encounter review

This is the original baseline. See the [post-update scores and test results](SavageLandsReassessment.md) for the current implementation.

**The best fights change the value of a card in hand.** Togark makes an unboosted attack desirable. The pit makes a perfect block costly. The High Roller pays you for it. The Alpha asks you to save an attack for exactly the right turn. Preserve that progression.

The biggest weakness is the economy. Gold accumulates through four rounds before the only shop. It then loses most of its value, just as the late hunts and a trap offer more of it. A player who skips the market for a pitch change has almost nowhere to spend their savings.

## Scope and scoring

This review covers all 15 main encounters, five optional hunts and seven regional travel events in the full Content Pack 1 campaign. A run takes one fight per round. Three-entry pools show two options, so the opener, fourth round and first hunt can vary. A hunt adds a fight without advancing the round. Life carries forward on victory. A draw permits a retry.

The older world-map Act II uses rounds 1, 4 and 7. It combines four hunts before the boss, keeps Rhinar for old saves, and omits the supply cache. The same encounters apply, but an imported deck and the shorter economy warrant separate tuning. Scores below assume a fresh seven-round campaign.

Each dimension is out of 10. **Fun** measures satisfying choices and payoff. **Playability** covers clarity, pace and agency. **Balance** weighs risk, reward, position and build dependence. **Interest** measures theme and replay value. **Uniqueness** measures how differently the mechanic plays within this act. A 5 is functional with a substantial weakness, 7 is solid and 9 is exceptional. Means weight the five dimensions equally. Each scenario counts once regardless of appearance probability.

These are design judgments from implementation review and automated matches. I did not conduct human playtests or a browser usability study. The sample can flag problems but cannot estimate human win rates.

| Group | Fun | Playability | Balance | Interest | Uniqueness | Mean |
|---|---:|---:|---:|---:|---:|---:|
| Main route | 7.73 | 7.53 | 6.73 | 7.67 | 7.07 | 7.35 |
| Optional hunts | 7.60 | 7.00 | 5.80 | 8.00 | 7.20 | 7.12 |
| Travel events | 6.57 | 8.14 | 5.86 | 6.71 | 6.00 | 6.66 |
| All scenarios | 7.41 | 7.59 | 6.33 | 7.48 | 6.81 | 7.13 |

W–L–D shows player bot wins, losses and draws across six matches per opponent.

## Main route

| Round | Scenario | Fun | Playability | Balance | Interest | Uniqueness | Mean | W–L–D |
|---:|---|---:|---:|---:|---:|---:|---:|---:|
| 1 | Woottonhog | 7 | 8 | 8 | 6 | 5 | 6.8 | 4–2–0 |
| 1 | Barraging Brawnhide | 8 | 8 | 7 | 7 | 7 | 7.4 | 3–3–0 |
| 1 | Belcher | 8 | 7 | 6 | 8 | 7 | 7.2 | 3–3–0 |
| 2 | Scarbit Pair | 8 | 9 | 8 | 7 | 6 | 7.6 | 4–2–0 |
| 2 | The Hide Tanner | 7 | 7 | 7 | 7 | 6 | 6.8 | 3–3–0 |
| 3 | Togark the Wrangler | 9 | 8 | 7 | 9 | 9 | 8.4 | 3–3–0 |
| 3 | Avalanche Caller | 7 | 7 | 6 | 8 | 9 | 7.4 | 2–4–0 |
| 4 | Hecklers at Dawn | 6 | 8 | 6 | 5 | 5 | 6.0 | 5–0–1 |
| 4 | Strix at the Kill | 9 | 7 | 6 | 9 | 9 | 8.0 | 5–0–1 |
| 4 | The Showboating Guardian | 8 | 7 | 7 | 9 | 8 | 7.8 | 4–1–1 |
| 5 | The Boneyard Keeper | 7 | 6 | 7 | 8 | 7 | 7.0 | 3–3–0 |
| 5 | The Claw Collector | 7 | 8 | 7 | 7 | 6 | 7.0 | 3–3–0 |
| 6 | The Gougemoor High Roller | 9 | 8 | 7 | 9 | 8 | 8.2 | 4–2–0 |
| 6 | The Bonebreaker Veteran | 7 | 8 | 6 | 7 | 6 | 6.8 | 2–4–0 |
| 7 | Stampede Alpha | 9 | 7 | 6 | 9 | 8 | 7.8 | 4–2–0 |

**Woottonhog** · 10 life — Two non-equipment defenders stop a +1 bonus. Taking the point to keep a good hand is a useful first lesson. Fifteen copies of the same attack across three colors leave little to discover. Keep this the simple route and show the live bonus on the block prompt.

**Barraging Brawnhide** · 14 life — Big Horn can earn go again below two non-equipment defenders, so Greater Tusk makes underblocking matter. Five gold versus the hog’s three gives the risk a price. Preview which attacks have the threshold so players avoid overblocking ordinary swings.

**Belcher** · 12 life — A free Gore Belching each turn and go again on the first hit turn a single point into a potential chain. The blue supporting deck keeps the second swing plausible. Show the unused first-hit trigger, especially after a fully blocked attack.

**Scarbit Pair** · 12 life — The +1 opener and generated blue Wounding Blow sell the second animal joining in. Ten Wounding Blow attacks appeared in six fights. Coming straight from Belcher, the same full-block answer can feel repetitive. Explain that stopping the opener ends this trigger for the turn.

**The Hide Tanner** · 13 life — A random six-power discard consumes the gloves for two Might next turn. The warning gives players time to race or hold defense. Six attackless turns out of 31 suggest checking how often the payoff is wasted before increasing power.

**Togark the Wrangler** · 16 life — A visible Boulder Trap expires at the start of Togark’s second turn and occupies the slot he wants for arrows. Attack at base power, risk equipment with a pump, or use the window to set up. Show the expiry beside the trap.

**Avalanche Caller** · 16 life — Paying one for Rubble competes with hammer and Crush turns. Three counters promise two damage, but the harness saw only two Caller stack entries across six games. Track actual releases and test starting with one Rubble before adding damage.

**Hecklers at Dawn** · 15 life — Bloodrot on the opening hit puts an immediate price on saving a card. Once that attack resolves the signature threat is gone. Give the raiders one visible chance to rearm after a specific play, or advertise this as the short recovery route.

**Strix at the Kill** · 16 life — After the flock attacks, four damage in one instance permanently removes its opener bonus and go again. Saving a big swing until then is satisfying. Small-hit decks pay disproportionately. Test a secondary scatter condition such as three hits in one turn.

**The Showboating Guardian** · 18 life — Fully stopping the first positive-power attack earns a boo and gives the Guardian Vigor. Letting one through can be correct, a welcome reversal after Belcher and Scarbit. Preview the Vigor alongside the final point of defense.

**The Boneyard Keeper** · 21 life — Clash turns even a partial block into a contest for Might or Vigor. A powerful top card matters on defense as well as offense. Repeated losses can punish low-power builds twice. Show both reveals and who got the token in one message. The Keeper went without an attack on 15 of 42 completed turns, so check whether the defensive plan outlasts its appeal.

**The Claw Collector** · 22 life — Wild Ride into Mandible Claw gives the discard a visible purpose. The player can reserve a small block for the claw, but has little control over the discard itself. Flag when the claw is live and distinguish the sequence from Kayo’s twin claws.

**The Gougemoor High Roller** · 24 life — Winning a wager by stopping damage gives the defender a real upside. Spending equipment to take a token can fund a counterattack. This is a strong inversion of the fighting pit. Preview the exact token and recipient as the block changes.

**The Bonebreaker Veteran** · 21 life — Setup supplies Cast Bones if absent, sometimes adding a card to the opening hand. Visible Might makes a large turn legible, though the Tanner already taught this lesson. Test exchanging a card for Cast Bones so opener size stays consistent. No Cast Bones stack entry appeared in this run. Log plays and Might creation directly before assuming the AI delivers the advertised turn.

**Stampede Alpha** · 25 life — A hit just before an odd Alpha turn cancels +3 on its first attack. Keeping one cheap attack can save more life than blocking with it. The returning Big Horn rewards earlier learning. Keep a persistent charge indicator and close the story by showing what became of the hunters. The Alpha went without attacking on 14 of 38 completed turns. Check how often it spends a charge defending away its hand.

## Optional hunts

| Round | Scenario | Fun | Playability | Balance | Interest | Uniqueness | Mean | W–L–D |
|---:|---|---:|---:|---:|---:|---:|---:|---:|
| 4 | Rek’vas Venomscale | 7 | 8 | 7 | 7 | 6 | 7.0 | 4–2–0 |
| 4 | Boneseer | 9 | 7 | 6 | 9 | 9 | 8.0 | 3–3–0 |
| 4 | Kayo, Berserker Runt | 7 | 7 | 5 | 8 | 6 | 6.6 | 3–3–0 |
| 7 | Rhinar | 7 | 6 | 5 | 7 | 6 | 6.2 | 4–2–0 |
| 7 | Suraj the Oracle | 8 | 7 | 6 | 9 | 9 | 7.8 | 4–2–0 |

**Rek’vas Venomscale** · 19 life — Venom on the first attack every second turn rewards saving blocks for the right moment. More sustained than Hecklers, but it repeats Bloodrot and overlaps the Alpha’s rhythm. Show the next venom turn and whether Scabskin Leathers would displace existing gear.

**Boneseer** · 18 life — Revealing three, keeping one, pitching one and bottoming one gives a two-intellect enemy a memorable ritual. Six-power attack blocks can break Phantasm, a major matchup split. Preview that counter and show the three outcomes together. Mark of Mastery favors repeated attacks.

**Kayo, Berserker Runt** · 18 life — Half or double power on big attacks, twin claws and the Tanner gloves make a vivid gamble. The Sword of the Brave and Timid can transform every attack action for the rest of the run. Preview the damage range and test whether that prize crowds out the other hunts. The observed peak was 14 power, compared with eight for the Alpha.

**Rhinar** · 22 life — Intimidate shrinks the defending hand before a block can be chosen. Planning around equipment helps, but a poor hand can leave little agency. Raven’s Heart pays off every two pitched cards, with only the Alpha left. Let players inspect how often their deck can use it.

**Suraj the Oracle** · 21 life — Sink Below in arsenal, a curated physical attack plus spell, and intellect falling from five to four to three create a clear survival puzzle. The opener can replace cards spent blocking. Disclose that consistency. Broken Hourglass randomly recycles or banishes graveyard cards, a narrow prize for one remaining fight.

## Travel events

| Round | Scenario | Fun | Playability | Balance | Interest | Uniqueness | Mean |
|---:|---|---:|---:|---:|---:|---:|---:|
| 1 | Scarborough’s Forward Camp | 6 | 8 | 6 | 6 | 5 | 6.2 |
| 1 | Bloodroot Ford | 7 | 8 | 7 | 8 | 8 | 7.6 |
| 4 | Haldor Root Warren | 7 | 9 | 8 | 6 | 5 | 7.0 |
| 4 | Wintergold in Bloom | 7 | 8 | 7 | 7 | 6 | 7.0 |
| 5 | The Hunters’ Supply Cache | 8 | 8 | 6 | 8 | 7 | 7.4 |
| 7 | The Boneyard Tribute | 8 | 8 | 5 | 8 | 8 | 7.4 |
| 7 | Trapped Pathway | 3 | 8 | 2 | 4 | 3 | 4.0 |

**Scarborough’s Forward Camp** — Two gold buys five life even above starting health, up to 99. Scouting repeats threats available through free previews and Back. Reveal the actual opening attack or grant a one-use defensive benefit.

**Bloodroot Ford** — Wash scent for −2 on Brawnhide’s first attack or search for three gold with a two-thirds success chance. The best link between travel and combat loses its choice when Brawnhide is absent. Target a visible enemy in every offered pair.

**Haldor Root Warren** — Four life versus removing a chosen card is an honest attrition decision. Thinning a bad draw can help several times. Show the remaining deck size and fatigue risk before removal.

**Wintergold in Bloom** — Six life now versus two plus red Sigil of Solace gives the flower a useful time horizon. The extra draw cost makes immediate healing attractive. Preview the Sigil beside the choice so pitch and timing are visible.

**The Hunters’ Supply Cache** — An eight-slot market also offers healing and removal, competing with one pitch change. Accumulated gold makes browsing hard to pass up. Let the quartermaster offer a paid recolor inside the shop or pair the free recolor with a second service.

**The Boneyard Tribute** — Two gold for three life competes with removing a chosen card and seeing a rare power offer. Thinning and a rare together can make the sacrifice a double benefit. Test a random shortlist of cards to surrender and preview the rare pool.

**Trapped Pathway** — Three life buys five gold after the only campaign shop. Taking this path also rules out the Tribute. The safe option duplicates Leave. Move the trap before the cache or replace the purse with a one-use shield against the Alpha.

## What to change first

1. **Give late gold a use.** Move the trap before the cache and let the final camp sell a limited heal or a single-use defensive item after a hunt. Compare the fraction of players who take each route and gold left at the boss. The six gold on each late hunt currently overstates its practical prize.
2. **Check delivery of the core mechanics.** Log Rubble releases, Cast Bones resolutions, Might consumed, and charged turns split into interrupted, attacked and passed. The bot’s Rockslide setup looks for two high-cost cards and enough combined pitch for the hammer. Try loosening that condition before changing enemy stats. A stack snapshot can miss effects that resolve within a step.
3. **Test the difficulty curve with carried life.** The player bots went 14–1–3 in round four, with one draw against each opponent. Round three was 5–7–0. A deliberate respite is useful, but three fatigue retries in the respite are expensive. Compare remaining life, time to win and retries across contiguous runs. Keep an easier path while making the pit the higher-risk, higher-reward option.
4. **Test build sensitivity.** Pair Bravo and Fai runs against Strix and Boneseer with identical starting life. Add Kano and Dash to check whether attack-hit requirements and physical defense incentives leave meaningful alternatives. Compare taking either final hunt with going straight to the Alpha, including the reward and health spent.
5. **Finish the expedition story.** Surface one clue about the party at each fork, then give the Alpha victory a short outcome tied to the route. The current ending resolves the charge but leaves the missing hunters’ fate unclear.

## Evidence and limits

Reviewed [route and decks](World.json), [legacy opponents](LegacyDecks.json), [campaign assembly](Content.php), [combat rules](Rules.php), [powers](Powers.php), [travel choices](Events.js), [run flow](Run.js) and [opponent decisions](../Custom/Bot.php).

The [PHP checks](../../DevTools/FaB/test-roguelike.php) passed with Content Pack 1 off and on, reporting 306 and 414 starter and encounter combinations respectively. All nine [event tests](../../DevTools/FaB/test-roguelike-events.cjs) passed.

The [match harness](../../DevTools/FaB/test-savage-lands-matches.php) uses Bravo, Fai and Lexi with two seeds each. Each fight starts fresh with the hero’s starting life, predetermined progression, player going first and no scent wash. This excludes cumulative damage, player drafting, travel and actual hunt rewards. It stops at 700 steps or after turn 26. Attackless turns count completed enemy turns without a recorded attack, including potentially useful setup or spell turns. Peak power is sampled when the harness first sees an attack and can miss subsequent changes.

Across 120 games, player bots recorded 70 wins, 47 losses and 3 draws. There were no capped games or stalls.

| Opponent | Attackless turns / completed enemy turns | Peak observed attack power |
|---|---:|---:|
| Woottonhog | 0/27 | 7 |
| Barraging Brawnhide | 0/27 | 8 |
| Belcher | 0/24 | 6 |
| Scarbit Pair | 3/24 | 4 |
| The Hide Tanner | 6/31 | 9 |
| Togark the Wrangler | 6/35 | 8 |
| Avalanche Caller | 1/30 | 7 |
| Hecklers at Dawn | 3/20 | 4 |
| Strix at the Kill | 1/16 | 5 |
| The Showboating Guardian | 9/32 | 8 |
| Rek’vas Venomscale | 5/28 | 6 |
| Boneseer | 0/30 | 10 |
| Kayo, Berserker Runt | 3/19 | 14 |
| The Boneyard Keeper | 15/42 | 12 |
| The Claw Collector | 4/25 | 8 |
| The Gougemoor High Roller | 3/31 | 7 |
| The Bonebreaker Veteran | 8/38 | 9 |
| Stampede Alpha | 14/38 | 8 |
| Rhinar | 14/37 | 8 |
| Suraj the Oracle | 18/32 | 5 |
