---
name: swusim-implement-card
description: Use when implementing SWU card abilities — looks up card text, writes all DSL tests first, then self peer-reviews against the CR + game logic + card data and implements; only stops for the user on a card it can't verify to 98% alone. Supports single cards and batches.
---

# SWUSim Implement Card

## Overview

TDD workflow for card ability implementation. Works for a single card or a batch of cards.

Three phases. After all tests are written, do a **self peer-review** rather than a blanket stop-and-wait.

**Gate after Step 2 — self peer-review, then proceed (policy updated 2026-06-22):**
There is **no tier-based hard stop**. After writing tests and RED-checking, review your own work for **flow correctness** against four sources before implementing — then proceed straight through implementation:
- **CARD-SPECIFIC RULINGS** (`.claude/SWUSim/refs/card-specific-rulings.md`) — **check this FIRST for any card from a released set.** It is the official card-database clarification list (9 sets · 962 cards · 1618 rulings), and it settles exactly the questions the printed text leaves open. Search by CARD NAME (`### <Name>` / `### <Name> - <Subtitle>`), never by set — reprints are filed under the set whose ruling issued them.
  - ⚠ **It frequently contradicts the "obvious" reading**, which is why guessing here is expensive. If it names your card, its answer WINS over your inference from the card text.
  - ⚠ **A repeated phrase across many cards is a KEYWORD rule, not a per-card exception** (Overwhelm/Shield, "play for free" vs the aspect penalty, search-then-bottom-in-random-order, Ambush timing, When-Attack-Ends on a dead attacker). Implement it in the keyword, not the card.
  - ⚠ **PREVIEW SETS ARE ABSENT** (no HMW/IC27) — the database only covers released cards. For a preview card, reason from the CR plus the closest released analogue and SAY SO in the batch summary rather than inventing a ruling.
- **The CR** (`.claude/SWUSim/refs/comprehensive-rules.md`) — confirm the timing window, interaction order, and any rules-keyword semantics (e.g. "When this unit is attacked" = the On Defense window, CR 15.c).
- **Game logic** — trace the actual code path the card will take (the combat-pause, the disclose flow, the trigger collection point) and confirm the tests drive the real execution path, not just a fixture stand-in.
- **Card data** — every stat/cost/aspect/trait in the tests derived from the dictionary arrays (not memory or a prose doc), for *every* fixture including the incidental ones.

If that self-review leaves you at **≥98% confidence** the tests are correct and the implementation is clear, just implement it (show the tests + design in the eventual batch summary so the user can course-correct *after*).

**Only STOP and ask** when a card is **too complex to verify confidently on your own** — i.e. the self-review can't get you to 98%:
- an ambiguous ruling / interaction that **`card-specific-rulings.md`**, the dictionary and the CR all fail to settle (check the rulings file BEFORE escalating — it exists to answer precisely this, and a released card is far more likely to be listed than not);
- new shared infrastructure with a **real design choice** the user alone should make (a *mechanical mirror* of an existing seam is NOT a real choice — verify and proceed);
- a scope/realism decision (which scenarios matter); or you simply can't reach confident correctness.

Flag that *specific* card/fork — don't gate the whole batch. Rationale: the mechanical test-writing (correct DSL, RED-by-construction, vetted fixtures/stats) is reliable, and a disciplined CR + game-logic + card-data self-review catches the flow errors a human review would; the residual human value is genuine design/ruling intent, which is rare and surfaced as a targeted question, not a blanket gate.

---

## Confidence bar — 98% minimum on every new card (policy set 2026-06-15; 94% 2026-06-22; **raised to 98% 2026-08-02**)

**No card is "Done" until you'd honestly rate correctness ≥ 98%.** This is a per-card bar, not a batch average — one shaky card at 80% is not offset by four solid ones. Before marking a card Done, ask yourself: *"If the user manually playtested this right now, what's the chance they find a wrong number or a broken interaction?"* If that chance is over ~2%, the card is not done.

**Why the bar is this high.** A later independent validation pass over an already-"finished" set routinely finds a dozen behaviors nobody tested — and every one of those is a bug that shipped, or a bug that *could* ship on the next refactor with nothing to catch it. **The target is that such a pass finds ZERO new behaviors.** So the standard is not "my tests pass"; it is *"an independent test-writer, working only from the printed card text, could not think of a scenario I haven't written."* Write the tests you would want to find if you were auditing someone else's work.

### The coverage matrix — derive it from the CARD TEXT, mechanically
Decompose the printed text into **clauses** first (see the clause-decomposition gate below), then walk both lists. Every cell is either a section or a **written, specific reason it is N/A** ("no cost, so no payment axis") — never a silent omission.

**Per CLAUSE (do this for each clause independently, then once for all clauses firing together):**
1. **Positive** — the clause does its thing.
2. **Negative — prove the gate is load-bearing.** Every `if` / `while` / "you control a X" / "that costs N or less" / "while defending" needs its FALSE case asserting the clause does NOT fire. This is the single most commonly missing test, and it is missing even when the code is right (Gold Leader JTL_054's aura was correct but neither "when IT attacks" nor "when another friendly unit defends" was tested).
3. **Optional branch** — take AND decline (`AnswerDecision:-` / `PASS`). A decline that silently does the wrong thing is a classic latent bug.
4. **No valid target** — must no-op cleanly (no crash, no dangling decision) — and decide explicitly whether the *sibling* clauses still resolve. "Defeat X **and** do Y" is NOT gated by Y being possible; only an explicit "**If you do,**" gates. Getting this backwards fizzles the whole card (Lightspeed Assault).
5. **Quantity discrimination** — pick a value that separates the intended formula from a plausible wrong one ("distinct aspects" vs "card count" needs a same-aspect case that heals 1, not a 2-distinct case that heals 2), and include the **zero** case.
6. **Boundary** — exactly-N vs N±1 for any threshold ("2 or less", "prevent all but 4", "6 or more power").

**Per CARD (cross-cutting — these are where the deep bugs live):**
7. **Dispatch-path matrix — every way the ability can be REACHED is a different code path.** Played from hand · played as an upgrade via Piloting · created as a token · put into play / played for free by another card · **relocated or moved** · leader FRONT side vs DEPLOYED side. Cross this with the trigger halves: a card with When Played *and* On Attack needs the condition tested on **both** halves (Fett's Firespray read "control Boba" correctly on When Played but On Attack was untested; Iden Versio's attach trigger fired on play but not on relocation).
8. **Value-CLASS variants, not just different numbers.** A cost-0 **token** upgrade is a different case from a cheap real upgrade; a token unit from a real unit; a leader unit from a normal unit; a deployed leader from an undeployed one. If the text says "an upgrade that costs 2 or less", a Shield/Experience token IS a legal target — test it.
9. **Persistence across state transitions.** Whatever the card writes must survive every transition it can experience: an **arena move**, a **control change** (owner ≠ controller), a host change, leaving and re-entering play, and the **request boundary** (see the transient-globals shape below). Assert the effect still applies *after* the transition, not just before.
10. **Duration edges.** A "for this phase" restriction must **expire** — test the next phase, where the restricted thing now works. A "once per round/game" must **not re-fire** on the second attempt. A delayed "at the start of the regroup phase" must still find its target after the unit has moved arenas.
11. **Interaction with the standard modifiers.** Shields absorbing damage (does the rider still fire?), "can't be defeated/damaged/captured by enemy card abilities", indirect/unpreventable damage, prevention caps — and for ANY cost, that **Credit tokens / SEC_122 Droids can pay it** (gate offers on `SWUTotalPaymentCapacity`, never a bare ready-resource count).
12. **Scope exclusions — what the effect must NOT touch.** An effect naming zones or sets must leave the adjacent ones alone: "search their deck and hand" must not hit units in play or a same-named **deployed leader**; "another" excludes self; "friendly" excludes enemy (and an unqualified "a unit" includes enemies); "a base" with no qualifier means EITHER base.

### How many sections is "enough" — the measured floor (set 2026-08-13)

A prose matrix does not produce coverage; a number you can fail does. Baseline measured over **every JTL + LOF test file** (437 files, 1707 sections, mean 3.9, median 3):

| card text | JTL/LOF actual (mean / median) | **floor for new work** |
|---|---|---|
| 1 clause  | 2.7 / 2 | **4** |
| 2 clauses | 4.4 / 4 | **7** |
| 3 clauses | 6.7 / 5 | **10** |
| 4+ clauses | 7.4 / 7 | **12** |
| leader (two sides) | — | **floor per SIDE, summed** |

⚠ **TWO WAYS TO MEASURE THIS WRONG, both of which INVENT a backlog you then pad against (SOR, 2026-09-01):**
1. **Do not count `Epic Action:` as a clause.** A leader's Epic deploy is generic engine behaviour with
   no per-leader wiring and needs no per-leader tests, so it must not raise the floor. (The LAW pass
   already recorded the sibling error — counting connectives like "If you do" / "Then".)
2. **A leader's floor is PER SIDE, SUMMED — never one combined floor over both sides' text.** A leader
   with 1 front clause and 2 deployed clauses is 4 + 7 = 11, not "3 clauses → 10".
   Getting these wrong reported SOR as 6 files / 10 sections short when the honest answer was **2 files /
   3 sections** — three of the five "short" leaders were exactly AT floor.

**42% of JTL/LOF files have ≤2 sections**, and 49 of them have ≤2 sections for a card with ≥2 clauses. Both sets have since needed a validate-port that found ~8 engine bugs apiece — the thin coverage is *why*, not a coincidence. Cards written to the current bar land at 6–15 (HMW_064 Scorch, 1 clause → 6; HMW_003 Doctor Hemlock, leader → 15).

The floor is a **trip-wire, not a target**. Under it you have almost certainly skipped a matrix cell — go find which one. Over it with cells still unwalked is equally not Done. Do not pad to reach a number; add the missing *cell*.

### The five cells that actually go missing (measured, not guessed)

Every cell below is already in the matrix above, and every one is still skipped most of the time. Miss rate = share of JTL/LOF cards whose printed text makes the cell applicable, where no test covers it:

| cell | miss rate | why it keeps happening / how to actually do it |
|---|---|---|
| **Offer asserted** — `P1SELECTABLEEXACT` | **90%** (85/94) | Answering a target proves the BRANCH, never the POOL. Worst live gap: still **75% missing in HMW**, written to this bar. Needs **N+1 fixtures** — one excluded target plus at least TWO legal ones, or the last legal target auto-resolves and there is no offer left to inspect. `P1SELECTABLENOT:` / `P1SELECTABLEHAS:` are the cheaper partial forms. |
| **Request boundary** — `SimulateRequestBoundary` | **100%** (0 of 96) | Invisible to a green suite *by construction*, which is exactly why nobody writes it. Applies to any value written before an `AddDecision` and read by the handler behind it. |
| **Control change** — `WithP1GroundArenaControlled: CARD:2` | **87%** (47/54) | Two distinct readings, both load-bearing: (a) *owner ≠ controller* — "your hand / deck / discard / base" resolves for the CONTROLLER but the zone belongs to the OWNER, so a stolen unit's "return it to your hand" lands in the wrong zone; (b) *who resolves it* — under a take-control effect the NEW controller resolves a When Defeated, searching THEIR deck and taking the damage. The directive syntax is `CARDID:<ownerSeat>`. |
| **Boundary pair** | **73%** (51/70) | The positive alone passes for *any* threshold value. Only N vs N±1 pins the number, and it must be a PAIR — a lone "blocked at 5" proves nothing without "works at 6". |
| **Decline branch** — `AnswerDecision:-` | **48%** (67/139) | And **decline ≠ cannot-pay**: "you may discard a card" needs a refusal WITH a card in hand AND an empty hand. `-` declines an MZMAYCHOOSE; `NO` is for YESNO. |

**The diagnostic pattern:** "If you do" failure branches are **97% covered** (only 2 of 64 missing) — because the card text contains a sentence pointing at them. Every cell above is missed precisely because *nothing in the printed text names it*. So invert the instinct: **the cells you'll skip are the ones the card text doesn't mention.** Walk them from the matrix, never from re-reading the card.

### ★ A SIMULTANEITY / BATCH-OBSERVER SECTION ONLY DISCRIMINATES IN ONE ORDER

"Deal N damage to each of them" / "defeat those units" from a single ability is SIMULTANEOUS (official
Rancor Keeper ruling, 07/21/2026), so co-victims share one defeat batch and an observer that is itself a
victim must still see the others — the `SWUSimulDefeatBegin/End` window. **But the section proving it is
order-sensitive: the observer must leave play BEFORE the event it has to observe.** Put the observer
where the effect resolves it FIRST (for a caster-first "each player chooses" walk, that is the CASTER's
own pick) and the co-victim second. Reversed, the observer is still alive when the co-victim dies, the
ordinary live scan finds it, and the section passes with the batch window deleted — testing nothing.
Measured on HMW_263 Wrecker (2026-08-27): the window was invisible to 12 green sections until one was
written in the discriminating order. Corollary: if you add a batch window, mutate it out and name the
section that reds — an unverified one is the "belt and braces nobody dares touch later" shape.

### ⚠ A GREEN mutation is often a BROKEN PROBE — prove the mutated line is REACHED (HMW wave 17, 2026-09-04)

The "three causes" list above needs a FOURTH, and it was the most expensive one of this run: **the
mutation never ran, or never ran on the path the section takes.** Six forms, each of which produced a
confident-looking green:

1. **The file was half-flushed.** The documented phantom-`php -l` race is not limited to lints — a
   scripted write followed immediately by a SUITE RUN executes against a truncated file (the tail
   zero-filled, so PHP reports `unexpected character 0x00`). The run then prints no summary line, which
   reads as "nothing failed". **Gate every mutation on a passing `php -l` before running the suite, and
   treat a missing `N passed / N failed` line as VOID, never as a result.** Retry the lint up to ~3
   times; it passed on attempt 2 twice in one session.
2. **The mutated code is not on the section's path.** Shedding `_SWUDefeatAllAdvantageTokens($defenderMzID)`
   changed nothing because the unit under test was the ATTACKER; switching to `$attackerMzID` changed
   nothing either, because that helper no-ops on an already-REMOVED unit. Both greens said "this guard
   is not load-bearing"; both were wrong about the probe, not about the code. **Before believing a green
   mutation, name the line the section executes and confirm your edit is on it** — mutate what the
   section ASSERTS (there: "does an Advantage subcard contribute power at defeat", which reds cleanly).
3. **The section never reached the state it asserts about.** A section that has to get to a LATER PHASE
   or ROUND lands somewhere you did not intend, and then asserts the unchanged board. Measured twice in
   one card (HMW_054, 2026-09-09): "fires at the NEXT regroup, not every regroup" stayed green with the
   one-shot consume DELETED, because a second `Pass` does nothing — it sits on the regroup's own
   "play a resource" prompt. The round is `Pass` → phase **RES** → `ResourcePass` ×2 → phase **MAIN** →
   `Pass, Pass` → the next regroup. ⚠ And `P1OnlyActions` auto-passes the opponent in round ONE only, so
   the closing step needs BOTH seats — and round 2's action phase opens with **P2** to act (probed on
   IC27_106, 2026-11-06: `TURNPLAYER:2` after the two `ResourcePass`), so a round-2 P1 action needs a
   `P2>Pass` in front of it or it silently never happens. **Before trusting a multi-phase section, probe where it actually
   lands** (a throwaway section asserting `PHASE:ZZZ` prints the real phase in the failure message).
4. **An engine-wide invariant absorbs the mutation — and that green is CORRECT.** `_SWUActionCloseGate()`
   refuses a duplicate action close for every card by construction, so "call `SWUAfterAction` from this
   card too" is green everywhere (measured on HMW_050). Do not chase it and do not delete the section:
   **write the invariant into the section comment** and say what the section still buys (there: that the
   card participates in the contract at all, and that it is the only section running without
   `P1OnlyActions`). Same move as the ★ note below.
5. **The mutation is valid PHP that changes nothing — an OPTION KEY the helper does not read.** Adding
   `'exclude' => [$mzID]` to `_SWUCollectUnitTargets` (HMW_182, 2026-09-14) was green across 11 sections;
   the helper's key is `excludeUID`, and it ignores unknown keys silently. With the real key, 8 sections
   red. **Before a mutation that ADDS an option, grep the helper for the key it actually reads.** The same
   goes for an option VALUE: setting a one-shot row's `consume` to `'none'` (HMW_130, 2026-09-16) stayed green
   because the helper has no such mode — probe the behaviour instead (arm the charge twice → the
   spent-once section reds).
6. **The guard is redundant on the simple case and load-bearing on another.** HMW_122 Boga's up-front
   affordability gate on the discard play stayed green: for a plain unit, ActivateCard pays before it
   commits, so an unaffordable play was refused cleanly without it. It matters where the pipeline opens a
   picker BEFORE the charge — an Exploit unit unaffordable even at maximum Exploit would ask which units to
   defeat, then abort. The section that reds it is that board. **A green guard is a question — "which
   board needs this?" — not a verdict; write that board, or delete the guard.**

★ And the finding that falls out of it: **when a behaviour holds STRUCTURALLY rather than by a guard,
say so in the section comment.** A defeated host's Advantage tokens are never shed by the attack-ends
path at all, so "the When Defeated resolves before the attack-ends window" is true by construction — it
has no guard and a future "tidy-up" of the shed order would not be caught. Recording that is worth more
than a guard that cannot exist.

### ⚠ Three card SHAPES whose bug is invisible to every single-use / single-board section (HMW, 2026-09-09)

1. **A leader whose DEPLOYED face is a bare `Action:` (no `[Exhaust]`).** `$unitActionCostKind` defaults
   to `'exhaust'`, so the deployed side silently inherits the FRONT side's cost and becomes once-per-turn
   instead of repeatable. Two cards shipped with this (SHD_013 Han Solo, SHD_016 Fennec Shand). Set
   `$unitActionCostKind["<CardID>"] = 'none'` — and **the guard is a REPEATABILITY section** (use the
   ability twice in one phase). No single-use section can see it. Read both faces off the printed card,
   not the text dump: the cost bracket is exactly what a transcription drops.
2. **"…then do X to the unit you just played."** Marking the unit as it enters play and searching for the
   marker is WRONG on any repeatable ability: the marker is a turn effect and lasts the whole PHASE, so
   the second use finds the FIRST unit played this phase. Snapshot the in-play UIDs BEFORE the nested
   play and require both — the snapshot answers "new at all", the marker answers "which of the new ones
   was PLAYED" (a played unit whose When Played creates a token adds two). Guard = two identical units
   played by two uses; the bug puts both riders on the first one.
3. **An additional cost that also SPENDS PAYMENT CAPACITY** ("defeat any number of ready resources you
   control; N less each" — HMW_049). Every other member of the cost-reducer family spends something that
   could not have paid the bill, so they subtract the whole pool; here each pick removes a payer and the
   outlay is `k + max(0, cost − N·k)`, an INTERIOR minimum. The affordability glow must minimise over k,
   and `_SWUPlayIsPayableAtDiscount` needs its `$capacityLoss` argument or the gate counts each pick
   twice. ⚠ **Only capacity that is NOT fodder separates the correct formula from the naive one** — at
   every all-resources board the two agree. The discriminating fixture is a **Credit token** (capacity,
   never fodder, CR 3.13); measured on HMW_049, the naive formula left the whole rest of the file green.

### ⚠ "HAD N power" — the ATTACKING section cannot discriminate; write the DEFENDING one (HMW_109)

The power-at-defeat family (SEC_035, ASH_195, JTL_104, HMW_109) reads
`max(ObjectCurrentPower, the attacker's stashed ATTACK power)`. For an ATTACKER the stash is taken at
damage time, before anything is stripped or shed — so an attacking section answers the same number
whether or not subcards are counted, and every "do the tokens still count?" mutation comes back green.
**A DEFENDER has no stash**, so its power is read from the live object alone; that is the only section
that pins "the snapshot sees the subcards". Write both, and expect only the defending one to red.

⚠ The stash is now taken for EVERY attacker (`$gAttackPowerAtDefeat`), not per-CardID. It was a
two-name allowlist, and its default — stash nothing — is wrong for any card that asks the question, so
a new family member added without editing CombatLogic silently read its printed power.

### ⚠ Far seats CAN act — `WithP{n}ResourceControlled` is the missing half (2026-09-04)

Seats 3/4 have no `Hand`/`Deck`/`Resources` directive, which reads as "a far seat cannot take an action"
— and the older note that there is no `WithP{n}Leader` is now STALE (it exists, deployed forms included).
**`WithP{n}ResourceControlled: CARD:seat` seeds a READY resource**, so repeating it N times funds a far
seat's Epic deploy, and `P{n}>DeployLeader` is then a real far-seat ACTION. That is what makes a Team
Suns section possible when the teammate has to DO something (a unit entering play under them, say)
rather than merely sit on the board. Keep the general rule — put the actor on seat 1/2 where you can —
but this is the escape hatch when the far seat must act.

⚠ **A 1-of-1 mandatory `MZMULTICHOOSE` does NOT auto-resolve.** Unlike a single-target `MZCHOOSE` (which
short-circuits through `PASSPARAMETER`), a multi-select with `min=max=1` still prompts. A section that
omits the pick asserts against an unresolved decision and reads exactly like the ability doing nothing.

⚠ **The prose-mention trap has a second form.** Writing CardIDs into prose placed AFTER the
`### Already Done` heading breaks any completeness diff that scans "everything after the heading" — the
note naming what is LEFT gets counted as DONE. Derive the done-set from the `### Already Done` LINE
(`lines[index('### Already Done') + 1]`), never from the heading onward.

### ⚠ Fixture idioms that make a whole assertion class UNOBSERVABLE (live bug-report batch, 2026-08-17)

The cells above go missing because nobody writes them. These go missing for a worse reason: the section
**is** written, and it **cannot fail**. Six live bug reports each landed on a file whose existing sections
were all built on one of these, so a green suite of 8800 tests said nothing about the defect.

| fixture convenience | what it silently disables | build it this way instead |
|---|---|---|
| `P1OnlyActions: true` | **`TURNPLAYER`.** It claims initiative, so the opponent auto-passes and the turn returns either way — a DOUBLE `SWUAfterAction` is indistinguishable from a single one | any card that could run an extra After Action (reaction deploys, event-initiated attacks, Support, nested plays) gets ONE section without it asserting `TURNPLAYER:2`, **plus a decline/no-op control** — the control is what proves the second swap came from the reaction and not the play. Measured on HMW_005 (2026-08-31): **14 green sections stayed green with the leader Action's closer deleted**; two sections without the directive caught it immediately, and at two seats `TURNPLAYER:2` catches BOTH directions at once (no close leaves it on 1, a double close swaps back to 1). ⚠ Drive the opponent with a **REAL action** (`P2>AttackGroundArena:0:BASE`) — **`P2>Drain` only drains that seat's decision queue and does NOT swap the turn**, so the next `P1>` line runs OUT OF TURN (the harness permits it) and the whole section reads as an off-by-one close. Probe the turn player step-by-step before trusting the sequence. |
| opponent's discard pile left EMPTY | every "if it's a unit / if it costs N" **negative** — a gate that reads the pile instead of the discarded card finds nothing and is accidentally right | seed the pile with a card of the **OPPOSITE kind**, so a stale read produces a wrong answer. Write both directions; they fail in opposite directions under mutation |
| the observer SURVIVES the combat | the entire simultaneous-defeat family. "When an enemy unit is defeated" reactions are collected AFTER removal, so an observer that TRADED is already gone | a **trade cell**: the observer dies in the same batch. ⚠ ALSO cover the mass-defeat path (`SOR_043`) — `$leftCards` and the pre-effect snapshot are different branches of `_SWUSimulObserverCount` |
| opponent holds 0–1 cards in hand | every cross-player queue-ordering bug. `SWUDiscardCards` resolves INLINE at/below the threshold and only QUEUES a pick above it | give them 2+ and drive the pick with a `P2>` WHEN line — the queued form puts the choice on THEIR queue, which is where the ordering bugs live |
| only one legal target | the offer pool (it auto-resolves) | N+1 fixtures, as in the offer row above |

**And the rule that makes all of it stick: a guard is only load-bearing once you have watched it fail.**
⚠ **Make every mutation PRINT its replacement count and assert it is exactly 1.** A mutation that silently
fails to apply produces a green run, which reads as "this guard is not load-bearing" — the inverse of the
documented empty-output trap, and it cost a wrong conclusion on 2026-08-19 (a `\$` swallowed by shell quoting
inside `python3 -c`, so the file was never edited). Drive mutations from a heredoc'd script that does
`n = s.count(old); print(n); assert n == 1`, and treat a 0 as a broken probe rather than as evidence.
Before marking a card Done, revert the handler (Edit tool, not a shell one-liner — `$vars` interpolate
away) and confirm each new negative section goes RED **for its own assertion**. A section that stays green
against a broken handler is documentation, not a test.

### ⚠ A filter you hand to a shared OFFER helper may be ADVISORY — re-check it when the answer returns (HMW_043, 2026-08-13)

`_topDeckSearchBegin($player, $n, $filter, …)` uses `$filter` **only** to build the `matchIDs` hint sent to
the client. Its finalize resolves the answer through `_topDeckResolveFromIDs($allIDs, …)` — against *every
peeked card*. So the filter is a UI suggestion, and whatever comes back is honoured. Building HMW_043 on
it, answering the search with a cost-5 unit played it, and answering with a cost-3 **event** placed the
event into the ground arena as a unit. Both are the load-bearing gate of the card.

**This is invisible to a normal test pass**, because a test that answers *legally* exercises the filter
that was never enforced. The cell that catches it is the one that answers ILLEGALLY and asserts the
refusal — strictly stronger than asserting the client offer list, and the form to prefer whenever the
offer is a CardID list rather than a target pool.

★ **The same family, one step wider: a shared helper that DISPATCHES on a string may know only some
values and silently no-op on the rest.** `_SWUApplyTokenRider($player,$mz,$upgradeToken)` handled exactly
`'EXPERIENCE'` and `'SHIELD'` and fell off the end for anything else — so `SWUCreateUnitTokens(...,
$upgradeToken: 'HMW_T02')` (HMW_237 Easy Prey: "create a Beast token. Give a Weakness token to it") read
as fully wired and produced a bare token. Nothing warned; the parameter existed and was accepted.
**Before passing a NEW value to any string-dispatched helper, read its branches and confirm yours has
one** — and prefer giving such a helper a sane fallback (it now falls through to `DoGiveTokenUpgrade`)
over adding an Nth `if`, so the next caller cannot land in the same hole.

★★ **AND THE SIBLING-FUNCTION VARIANT: a new "did X happen this phase" flag has as many producers as
X has implementations — hook EVERY one, and prove each independently.** HMW_005 Jar Jar's "if you gave a
token upgrade to a unit this phase" looked like one condition; there are FOUR token upgrades (SOR_T01
Experience, SOR_T02 Shield, HMW_T02 Weakness, ASH_T02 Advantage) and four sibling `DoGive*` functions
that each append their own subcard, with **no chokepoint between them**. Hooking three of four leaves one
whole token KIND silently invisible to the condition, with the suite green.
**So: before writing a new phase/round flag, grep for every function that performs the verb**, hook them
all through ONE `_SWUNote*` helper, and give each producer **its own test section** — then unhook them
**one at a time** and confirm only that producer's sections red. Four independent mutations, not one.
(Wrappers that route into the primitives — `_SWUApplyTokenRider`, CardHelpers' `GiveTokenUpgrade`, the
`GIVE_*` universal handlers — are covered transitively; the PRIMITIVES are what must be hooked.)
⚠ Clear the flag where its siblings clear (`RegroupPhaseStart` for "this phase"), and give it a section
that crosses the boundary — a flag that is set once and never cleared passes every positive forever.

Generalise it: **whenever you pass a predicate into a shared helper that builds an offer, find out whether
the helper re-applies it on resolution. If it does not, re-check it in your own handler**, and name one
function as THE gate so the offer and the resolution cannot disagree (the `_SWULaw019FriendlyTokens` /
`_SWUHmw043IsLegalPick` shape). Same family as the alternate-path-skips-the-ceremony bugs: one rule, two
code paths, only one of them enforcing it.
⚠ The hole is still open in the shared `SOR_087#0` finalize (SOR_087, LAW_063, ASH Ackbar, SOR_104) — it
re-checks `SWUCardPlayBlocked` but never the card filter.

### ★★ THREE FORMATS ARE LIVE — decide which ones the CARD'S WORDING implicates (policy 2026-08-26)

SWUSim runs three shapes of game, and a card can behave differently in each:

| format | seats | what is distinctive |
|---|---|---|
| **Premier / Eternal** | 2 | the historical baseline every card was written against |
| **Twin Suns** | 3–4, every player for themselves | more than one opponent exists, so "an opponent" is a CHOICE and `their<Zone>` FANS OUT |
| **Team Suns** | 4, as 2v2 | "friendly" spans your TEAM; "you control" still does not |

**Do NOT write all three for every card.** Measured 2026-08-26 over 1523 cards: **1023 touch neither
axis** — no player reference, no friendly/enemy wording — and for those the three formats are literally
the same code path, so extra sections can never fail for a format-specific reason. Padding them dilutes
the signal and trains the next reader to skim.

**Triage from the printed text and write what the wording implicates.** This is guidance for judging a
new card, not a checklist to satisfy — the aim is simply that a card whose text reaches into another
format gets thought about in that format ONCE, while it is being written:

| the text contains | write a section for | why |
|---|---|---|
| a player reference — "an opponent", "each player", "the defending player", "that player", "its controller" | **Twin Suns** (3–4 seats) | `OtherPlayer()` answers 2 for seat 1 and **1 for everyone else**; `GetOpponent()` returns **NULL** at seats 3/4 |
| **"friendly"** / **"enemy"** | **Team Suns** (`WithTeams: true`) | a teammate's unit is friendly but you do NOT control it |
| **"you control"**, Coordinate, Exploit, "if you control N" | *nothing extra* — and SAY SO | self-only in every format, by design |
| neither | *nothing extra* — 2P is complete | all three formats share one path |

**Where the bugs actually are.** Of the cards whose text names a player and which had NO far-seat
section, roughly **half were genuinely broken** (measured across the 2026-08-25/26 sweeps: Vonreg and
all 10 pilot leaders, Whistling Birds, TIE Bomber, Fallen Lightsaber, plus 14 more in the
determined-seat family). The "friendly" population is the opposite — mostly correct-but-untested, since
the pools already route through the friendly helpers. **So prioritise the player-reference axis.**

⚠ Twin Suns and Team Suns are the SAME code path for any card that does not say "friendly"/"enemy"
(`SWUTeamOf` collapses to the seat itself outside a team game). A Team Suns section on such a card is
a duplicate of the Twin Suns one — write the Twin Suns one and move on.

### ★★ TWIN SUNS — every card with a player reference is a 3–4 seat card (policy set 2026-08-21)

Twin Suns shipped. A card is **not** Done at the 98% bar until it behaves correctly at four seats, and the
mistake is never exotic: it is the 2-player shortcut that was correct for the engine's whole prior life.
`OtherPlayer()` is literally `$player === 1 ? 2 : 1`, so at four seats it answers 2 for seat 1 and **1 for
everyone else** — the reported "Cad Bane's ping always went to Player 1".

**Read the printed text and classify EVERY player reference before writing code:**

| the text says | it means | use |
|---|---|---|
| "**an** opponent", "**a** player", "choose an opponent" | *of your choice* — a real PROMPT with 2+ eligible | `SWUQueueChooseOpponent($p, $handler, $tip, $eligible)` (`$includeSelf: true` for "**a player**", which includes YOU) |
| "**each** opponent", "**each** player" | a LOOP, one resolution per seat | `foreach (OpponentsOf($p) …)` / `foreach (GetLiveSeatsArray() …)` |
| "**that** player", "**its controller**", "the **defending** player", "**that unit's** controller" | already DETERMINED by the board | pass that seat through — **adding a prompt here is its own bug** |
| a per-seat CONDITION ("each opponent **who controls more resources than you**") | loop AND re-test per seat | loop + evaluate the condition inside it |

**Three invariants** (full plan: `SWUSim/docs/twinsuns-opponent-choice-plan.md`):
1. **Premier stays byte-identical.** `SWUQueueChooseOpponent` auto-resolves invisibly at one eligible
   opponent, so a conversion adds no 2-player prompt. **If an existing 2-player section breaks, STOP** —
   that is the signal you changed something else. (The lone exception: `$includeSelf` legitimately adds a
   2-player choice, because "a player" always had two answers and the card was missing one.)
2. **Auto-target when the choice is degenerate, INCLUDING at four seats.** Early multiplayer boards are
   mostly empty; if only one opponent can actually be affected, resolve silently. That is what the
   `$eligible` list is for — and gate on it being non-empty BEFORE paying a cost, or an accepted "you may"
   spends the cost and fizzles.
3. **Never enumerate players by hand.** `GetLiveSeatsArray()` / `OpponentsOf()` / `SeatCountForGame()` /
   `IsSeatLive()`. Never `[1, 2]`, never `OtherPlayer()` as "the other side". ⚠ LIVE seats, not seat
   order — an eliminated seat must not be offered, looped over, or damaged.

**Required section: one that CANNOT PASS AT TWO SEATS.** A green 2-player suite proves only that you did
not regress Premier — `GetLiveSeatsArray()` returns `[1,2]` there, so a no-op refactor looks identical.
Assert a FAR seat (3 or 4) is affected, or that the picker offers `P2`/`P3`/`P4` and **not** `P1`
(`P1OPTIONHAS:` / `P1OPTIONNOT:`). Mutate by reverting to `OtherPlayer()`: the far-seat section must red
while the 2-player ones stay green.

⚠ **FIXTURE — this has caused two wrong "engine bug" reports.** `CommonSetup` builds **seats 1 and 2
ONLY**. Far-seat units need `WithP{n}GroundArena`; far-seat **bases need `WithP3Base`/`WithP4Base`**, or
`ZoneSearch('theirBase')` legitimately returns one base, the pool looks "truncated to two seats", and it
reads exactly like a broken fan-out. Also needed: `WithSeatOrder`, `WithLiveSeats`,
`WithGamePhase: ActionPhase`. Before reporting a suspected fan-out bug, instrument first —
log `SeatCountForGame()`, `GetLiveSeatsArray()`, `OpponentsOf()` and the actual zone contents.

#### Hardening from Pass 1 of the sweep (51 cards, 2026-08-24) — do not re-derive these

**ELIGIBILITY = WHO ACTS. Three shapes, and the SENTENCE DOES NOT TELL YOU WHICH.** Decide from what the
effect *does to* the chosen seat, never from how the clause is worded:

| shape | rule | example |
|---|---|---|
| the chosen player acts on **their OWN board** | **FILTER precisely** — an opponent who cannot make the demanded choice must not be on the menu | `LAW_216`: the choice is GROUND-only, so an opponent whose whole board is in SPACE would be choosing among nothing |
| something is **done TO them** | **DO NOT FILTER** — "can't be affected" is often the caster's BEST line | `TS26_43` heals an opponent's base as a DRAWBACK, so aiming it at an UNDAMAGED base is correct play; filtering nerfs the card |
| they act on a **BOARD-WIDE pool** | gate ONCE globally, **filter nobody** | `SHD_205`: both modes read and mutate only the CASTER's resources and units |

⚠ `TWI_252` and `TWI_222` are one card apart in the same set, share the sentence *"choose an opponent"*,
and take **opposite** eligibility rules. There is no shortcut here.
⚠ **A LOOK always resolves** — even at an empty hand — so a "look at an opponent's hand" clause can never
filter anyone out (`SEC_233` Beguile). And when ONE opponent is named once with several clauses hanging
off it, **scope the pick into every downstream pool** (`'ofSeat' => $opp`), or the caster looks at seat 3's
hand and bounces seat 4's unit. That defect is invisible in review because the pool **GREW** rather than
shrank.

**AUTO-RESOLVE THE FORCED-OPTIMAL CHOICE (USER RULING 2026-08-24).** Where the effect is strictly
beneficial and the chosen opponent is never referenced again, resolve to the optimum instead of raising a
prompt nobody would answer differently. A visible `OK`/ACK is still welcome where the game log alone would
be missed.

**⚠ GREP FREE `#N` INDICES BEFORE NAMING A CONTINUATION.** A duplicate `$customDQHandlers["CARD#N"]` key
**silently overwrites** — `SEC_193#1` collided with a registration 45 lines below in the same file, the
picker queued, the continuation never ran, and the symptom read as a decision-queue *ordering* bug. One
grep costs nothing:

```bash
grep -n 'customDQHandlers\["SEC_193#' SWUSim/Custom/cards/sec/*.php
```

Related: `AddGameLogEntry` is invisible in CLI regression output — probe with `fwrite(STDERR, …)`.

**⚠ THE `$eligible` YOU COMPUTED MUST ACTUALLY BE PASSED.** `ASH_006` built the list and then called the
picker without it. The code read correctly and the suite stayed green; only a `P#OPTIONNOT` **menu**
assertion caught it. Eligibility needs its own assertion — behaviour alone cannot see it.

**Three test-design rules, each learned from a section that PASSED UNDER THE BUG:**
1. **Assert the PROMPT, never just answer it.** A spare answer is silently ABSORBED and the harness does
   not validate `OPTIONCHOOSE` candidates, so a section that answers a prompt it never asserted proves
   nothing (`SEC_260`, `LAW_085`). Assert the PENDING prompt (`P#OPTIONHAS/NOT`, `P#DECISIONTOOLTIP`).
2. **A menu assertion needs TWO eligible opponents.** At one, the picker correctly auto-resolves
   invisibly and there is no menu to assert (`LOF_015`, `LAW_216`, `SEC_193` all failed this way first).
3. **Pick fixture seats so the LEGACY answer ≠ the CORRECT answer.** A four-seat section is not
   automatically a *discriminating* one — `SHD_172` and `SHD_161` both passed under the very bug they
   were written to pin. Then prove it: revert to the legacy helper and watch that section, and only that
   section, red.
   ★ **For a REACTOR — "when an opponent does X, YOUR card responds" — that means NEVER PARKING THE
   REACTOR ON SEAT 1.** `OtherPlayer($n)` answers **1 for every seat except seat 1**, so a reactor sitting
   on seat 1 gets the *correct* answer out of the broken code for every acting seat, and the whole
   four-seat section passes under the bug. Park it on seat 3: the legacy shape then looks at seat 1,
   finds nothing, and the section reds. Measured on HMW_169 Crosshair (2026-08-27) — with Crosshair on
   seat 1 the `OtherPlayer` mutation reddened only the *Team Suns* section; moving it to seat 3 made
   both red. The same asymmetry makes seat 1 a bad home for any far-seat fixture whose point is WHO
   responded.

⚠ **A seat-count sweep can find TWO-PLAYER bugs.** `TS26_15` C-3PO gates on the CONTROLLER, not the owner
— and because those two readings name **opposite** players at two seats, fixing the four-seat reading
corrected Premier as well. Do not assume the 2-player behaviour is the settled baseline.

⚠ **`WithP{n}BaseDamage` does not exist.** Seats 1–2 take base damage via `CommonSetup`'s
`theirBaseDamage`; seats 3–4 use `WithP{n}Base: CARDID[:damage]`.

⚠ **Knowing the family is not protection.** `HMW_154` was written on 2026-08-21 *during this sweep*, with
"each opponent discards" in its text, and shipped a single `SWUDiscardCards($player, 1)` — plus a comment
asserting "2-player: 'each opponent' is the single opponent", which is how a 2-seat assumption gets
written down as though it were a fact about the card. Check the target seat of every discard / damage /
draw / capture explicitly, on every card, including the one you are writing right now.

### ★ A GATE SHARED BY N CLAUSES NEEDS N TESTS — one per clause, not one per card

A card-wide precondition (`LostAbilities`, a once-per-round flag, a controller check) usually has to be
re-checked in EVERY clause, because each clause is wired into a different hook. One test proves one
hook. HMW_169 Crosshair has "when this unit is damaged…" and "when an opponent draws…"; the natural
blanked-Crosshair test reaches it through clause 1 (blank it, damage it, watch nothing happen) and
leaves clause 2's gate **completely unexercised** — deleting that gate left the suite green. The second
test has to reach the card by the OTHER route (blank it and never damage it, then have the opponent
draw). Count the clauses, then count your gate tests; if the numbers differ, one hook is unguarded.

### The coverage ledger — one line per test file, mandatory

Intent is not a forcing function; a line someone can grep for is. **Every new test file's first section carries a `COVERAGE:` comment** naming, for each of the five cells above, either the section that covers it or a *specific* reason it is N/A:

```
#// COVERAGE: offer=Front_UnitWithWeaknessIsNotSelectable · decline=Deployed_OnAttack_Decline_NoToken
#//           boundary=Epic_BlockedAtFiveResources · control=N/A (no owner-scoped zone, no take-control interaction)
#//           reqboundary=N/A (no state written across a decision)
#//           modes=2P,TwinSuns (text says "an opponent") · TeamSuns=N/A (no friendly/enemy wording)
```

**`modes=` is the format triage written down** — a guideline, not a gate. Name the formats this card's
WORDING implicates and the reason, so the judgement is visible to the next reader instead of re-derived.
The point is not compliance; it is that a card thought about carefully once needs far less debugging
later, and the line is where that thinking is recorded:
- `modes=2P only (no player reference, no friendly/enemy wording)` — the common case, ~2/3 of cards
- `modes=2P,TwinSuns (text says "the defending player")` — a determined-seat or choose-an-opponent card
- `modes=2P,TeamSuns (text says "each friendly unit")` — a friendly-scoped card
- `modes=2P,TwinSuns,TeamSuns` — text does both

⚠ `modes=2P only` on a card whose text DOES name a player or say "friendly" is worth a second look —
that is the population where half the cards turned out to be broken. Not an error to be caught, just
the place where a few minutes up front has repeatedly saved a bug report later.

`N/A` is a legitimate answer — a silent omission is not. Audit a set with:

```bash
grep -L "COVERAGE:" SWUSim/Tests/Cases/<set>/*.md      # files with no ledger at all
grep -h "COVERAGE:" -A2 SWUSim/Tests/Cases/<set>/*.md | grep -oE "(offer|decline|boundary|control|reqboundary)=N/A" | sort | uniq -c
# format triage: which cards claim 2P-only, and do any of them actually name a player or say "friendly"?
grep -h "modes=" SWUSim/Tests/Cases/<set>/*.md | sort | uniq -c
```

If a set's ledger shows `offer=N/A` on most cards, that is the tell that the cell was waved off rather than judged — go back and check the ones whose text has a qualifier ("another", "an enemy", "upgraded", "exhausted", "non-unique", "that costs N or less").

### Before marking Done — the adversarial audit (mandatory)
Re-read the printed text **as if you had never seen the implementation**, list every scenario an independent auditor would write from that text alone, and diff that list against your sections. Anything unmatched becomes a section or a stated N/A. Two failure modes this catches, both seen repeatedly:
- **A test NAME that doesn't match what it asserts** — audit by reading assertions, never titles.
- **"The code obviously does this"** — that reasoning is exactly what leaves a correct behavior untested until a refactor breaks it silently.
- **The REAL execution path, not just a fixture stand-in.** A deployed-leader ability dropped into the arena via `WithP*GroundArena` tests the handler but NOT the deploy→attack dispatch; add one test that actually `DeployLeader`s and acts. (And note `CommonSetup`'s leader codes map to a *fixed* leader per aspect-combo — `bw` is Luke SOR_005, not every Vigilance+Heroism leader; either override it with the `myLeader:CARDID` opt or use explicit `P1LeaderBase: <CARDID>/<BASE>:<dmg>` when you need a specific leader. For a *pre-deployed* leader, `myLeaderDeployed:true` (as a unit) / `myLeaderDeployedPilot:true` (as a Pilot on the first friendly unit) set it up without a DeployLeader step. to pre-damage a base for heal assertions use the SEPARATE `myBaseDamage:` / `theirBaseDamage:` CommonSetup options — **`myBase:BASEID:damage` silently DROPS the damage** (`myBase` takes only a cardID), so a heal/lethal-damage assertion written that way passes trivially against an undamaged base.)

**When in doubt, ASK — don't guess and don't silently ship at 70%.** If a card's ruling is ambiguous, an interaction is unclear, or you can't get a scenario to a confident green, **stop and ask the user** a specific question (ruling? intended scenario? acceptable to defer this edge?), OR propose the extra tests you'd write to close the gap and let them confirm. Surfacing "I'm at ~80% on card X because edge Y is untested — want me to add tests A/B or is that out of scope?" is always correct; quietly marking it Done is not. A confidence self-review at the end of a batch (per-card %, with anything <98% flagged for the user) is a good habit — the user may opt to manually playtest the flagged ones.

**Leaders are two-sided — the 98% bar applies to EACH side independently, never averaged.** A leader card has a *leader (front) side* (its Epic deploy + any "Action:" / "When you take the initiative:" ability it has **while undeployed**) AND a *leader unit (deployed) side* (`deployTextData[CID]` — On Attack, When Deployed, attack-end / "completes an attack", passives, a deployed `Action [...]:`, and granted keywords). These are **separate ability sets dispatched by different code**, so a rock-solid front side tells you *nothing* about the deployed side. Treat them as two cards: a leader is not Done until you'd honestly rate **both** sides ≥98% on their own — a 99% front side does not offset an unimplemented deployed side (that's two verdicts, and the deployed one fails). Before marking any leader Done:
- **Read `deployTextData[CID]` separately from the front text** and enumerate every deployed-side ability.
- **Confirm a real handler is registered for each.** A generated `Has<Trigger>Ability(CID)` detector returning true with **no** matching `$*Abilities["CID:0"]` handler is a **silent in-game no-op**, not a false positive — this is the ASH_011 / `SWUSim/docs/leader-gaps.md` class. Mapping: **Event → `$whenPlayedAbilities["CID:0"]`** (there is no `$eventAbilities` — a closure there is never called); On Attack → `$onAttackAbilities["CID:0"]`; When Deployed → `$whenPlayedAbilities["CID:0"]` (**NOT** `leaderAbilities[CID]` — that's the *front* Action); attack-end/completes → `$onAttackEndAbilities["CID:0"]`; deployed `Action [...]:` → `$unitAbilities[CID]` + `$unitActionCostKind`/`$unitActionResourceCosts` (`SWUUnitAction` does **not** fall back to `leaderAbilities`); passive → `ObjectCurrentPower`/`ObjectCurrentHP` field-presence or keyword-grant code.
- **Add at least one test that actually `DeployLeader`s and exercises the deployed ability** (cf. `Tests/Cases/ash/CadBane_PingLeaders.md`). `WithP*GroundArena` placement tests the handler closure but NOT the deploy→dispatch wiring — see the REAL-execution-path axis above.
- **Force-action exhaust nuance:** a deployed `Action [use the Force]` (no `[Exhaust]`) must NOT exhaust the leader unit and must stay usable while exhausted — wire it with a non-exhaust costKind + a Force-token payment, never the default `'exhaust'`. (The front side of the same leader is often `[Exhaust, use the Force]`; the deployed side drops the exhaust.)

---

## Step 0 — Triage: is there anything to implement at all?

**"Implement a card" ≠ "write code for a card."** Two whole classes of card resolve to *verification only* — no tests, no code, just confirm the generator already handled them and mark them Done. Run this triage on **every** card before any research, and drop the no-ops out of the batch up front (it prevents an unnecessary research + test cycle):

1. **Vanilla (blank text box).** If `$textData` has no entry / empty text, the card is fully implemented by the dictionaries (a vanilla upgrade's +power/+HP flows through the existing `ObjectCurrentPower`/`ObjectCurrentHP` upgrade loop). No tests ever. Mark Done.

2. **Keyword-only text, keyword(s) already implemented.** If `$textData` is *nothing but* keyword(s) + their reminder text — **one OR more** keywords, e.g. just `Grit (…)`, or `Ambush (…) Overwhelm (…)`, or `Saboteur (…) Raid 2 (…)` — confirm all three and then mark Done — write nothing:
   - `$textData` is keyword-only (no other sentence/ability; multiple keyword lines are fine),
   - **each** keyword's card ID is in the matching registry in `SWUSim/GeneratedCode/GeneratedKeywordCode.php` — `$Grit_Cards`, `$Sentinel_Cards`, `$Shielded_Cards`, `$Restore_Cards` (value), `$Saboteur_Cards`, `$Ambush_Cards`, `$Overwhelm_Cards`, `$Raid_Cards` (value), etc.,
   - each keyword already has a generic behavior test under `SWUSim/Tests/Cases/keywords/` (or `sor/`).
   A per-card test here would be GREEN on first RED-check — the Step 2 scope rule says drop it. Membership is auto-derived from card text by the generator, so it's guaranteed correct.

   **⚠ "Keyword + rider" is NOT a no-op.** The keyword-only fast-path applies only when the text is *exclusively* keyword reminder lines. A keyword plus **any** other sentence — "Ambush. When Played: return a unit from your discard" (SOR_101), "Raid 1. If you control a Trooper, this costs 1 less" (SOR_248) — has a real ability the keyword wiring does not cover. The keyword half is free, but the rider is genuine work (often Medium): continue to Step 1 for the rider. A card is only fully Simple/no-op when its *entire* text reduces to already-built primitives.

```bash
DICT=SWUSim/GeneratedCode/GeneratedCardDictionaries.php
KW=SWUSim/GeneratedCode/GeneratedKeywordCode.php
# text (is it keyword-only / empty?)
awk '/\$textData = array \(/,/^\);/' "$DICT" | grep "'CARD_ID'"
# registry membership — note the [ ... ]; delimiter here is DIFFERENT from the dictionary's = array ( … ^);
awk '/Sentinel_Cards = \[/,/\];/' "$KW" | grep 'CARD_ID'   # swap in the right registry name
# generic coverage
grep -rilE 'sentinel|grit|shielded|restore|saboteur|ambush|overwhelm|raid' SWUSim/Tests/Cases/keywords/
```

> **awk delimiter gotcha:** the dictionary arrays are `$foo = array ( … );` (match `= array \(` … `^\);`). The keyword registries in `GeneratedKeywordCode.php` are `$Foo_Cards = [ … ];` (match `_Cards = \[` … `\];`). Don't reuse the dictionary pattern on the registries. If `$VAR`-in-`awk` ever misbehaves, use the literal path.

**Keyword-*granting* cards** (an upgrade/passive that gives a keyword to *another* unit — "Attached unit gains Sentinel", "each other friendly unit gains Raid 1") are NOT auto-wired by the registries, but they're **often already implemented** in `SWUSim/Custom/KeywordEffects.php`'s `HasConditionalKeyword_*` switches. Before treating one as new work: grep that file for the card ID, and check whether the grant *mechanism* already has generic coverage (e.g. `core/UpgradeSaboteur_Grant.md` covers Saboteur-via-upgrade). If the `case` exists AND the mechanism is tested for that keyword → mark Done. If the `case` exists but that grant path has **no** test (e.g. Sentinel-/Restore-via-upgrade) → add ONE behavioral guard test (it'll be GREEN since implemented — that's fine, it's a regression guard for hand-maintained switch code, not a redundant test). Only if no `case` exists is it genuine new implementation → Step 1.

**3. Already implemented but unmarked.** Cards are frequently *already coded* yet missing from the Done list. **Always grep the card ID across the whole `Custom/` tree before treating it as new work:**

```bash
grep -rn "CARD_ID" SWUSim/Custom/     # -r descends cards/<set>/ (split cards) AND the monoliths + KeywordEffects.php
# ⚠ Hits in CardMocks.php / CardDataSupplement.php are DATA, not an implementation — those files
# list CardIDs for preview cards and API-gap traits. They carry a SCAFFOLD-IGNORE marker; ignore
# them when judging "is this card already implemented?" (a mocked card usually is NOT).
```

> **⚠ Card code layout (since the session-95 split).** A card's ability/DQ registrations now live in its own file **`SWUSim/Custom/cards/<set>/<TitleSubtitle>.php`** (reprints consolidated into the earliest printing's file), loaded by `cards/_loader.php`. The monoliths (`CardDQHandlers.php`, `LeaderAbilities.php`, `BaseAbilities.php`) keep only shared helper families, generic utilities, engine glue, and a few load-order-coupled cards; **`CardEffects.php` was deleted** (its `OnPlayEvent` event-play logic was inlined into `ActivateCard` in `GameLogic.php`). Shared helpers `SWUOfferUnitTarget`/`SWUOfferBaseTarget`/`SWUOfferDiscard`/`GiveTokenUpgrade` live in `CardHelpers.php`; the object-aware trait check is **`TraitContains($obj,$trait)`** (`_SWUUnitHasTrait` was deleted — don't re-add it). Because file names are `TitleSubtitle` (not derivable from the CardID), resolve a card by grepping its registration key (`grep -rln "'<CID>'" SWUSim/Custom/cards/`) or via `cards/_index.generated.php` (regen with `php SWUSim/DevTools/regen-card-index.php` if stale). **Always grep/scan recursively (`SWUSim/Custom/` or `…/**/*.php`), never a bare `Custom/*.php`** — the latter misses every split card.

If the effect already exists (e.g. SOR_172 Open Fire was already complete in `cards/sor/OpenFire.php`), just add a test (if none) and mark Done — don't re-implement. Note the **dead-code caveat** from the passive row: a `case` in the GA-fallback `ObjectCurrentPower`/`HP` (~line 10555 of `GameLogic.php`) is NOT live.

> **⚠ The INVERSE trap — a `GeneratedAbilityStubs.php` entry is NOT evidence the card is implemented.** The stub only *declares* that the card has a WhenPlayed/OnAttack/WhenDefeated/etc. trigger (the generator detected trigger text); the actual effect lives in a `$whenPlayedAbilities`/`$onAttackAbilities`/`$whenDefeatedAbilities`/`$customDQHandlers` / `OnPlayEvent` handler that may never have been written. A card with a stub but **no** matching Custom handler **silently no-ops in-game** — the trigger fires and dispatches to nothing. So `HasWhenPlayedAbility(CARD)` returning true means "wired to fire," not "implemented." Always confirm via the four-ability-file grep above; an empty result with a non-empty stub = genuine unimplemented work, not a done card. (This is how a whole band of SOR cards — tier-classified but never batched — was found silently broken.)

After triage: mark every no-op / already-done card per Step 4, and carry only the cards with genuine *unimplemented* behavior into Step 1.

**Modifying an ALREADY-implemented card (behavior/UX change, not net-new).** Some tasks aren't "implement a blank card" — they tweak a card that already works (e.g. "show the opponent's hand only when the discard auto-resolves"). The triage above still applies (grep the four ability files to find the existing handler), but two extra habits matter:
- **Capture a baseline regression BEFORE writing or editing any test** (`curl …/zzRegressionSWUSim.php`, note pass/fail counts and any already-red tests). A modification routinely touches existing passing tests and can sit next to a pre-existing failure — the baseline is what lets you tell *your* new RED from breakage that was already there. (Real case: a sibling test was already failing for an unrelated reason; without the baseline it'd have looked like collateral from the change.)
- **The card usually already has tests** — read them first; your change may need to *edit* their WHEN/EXPECT, which trips the "ask before modifying confirmed tests" rule. Surface those diffs at the Step 2 review gate.

---

## Step 1 — Research the Cards

For each card in the batch, look up its data:

```bash
# Name, text, type, aspects, traits, unique
grep "'CARD_ID'" SWUSim/GeneratedCode/GeneratedCardDictionaries.php | grep -v "[0-9][0-9]*$\|titleData\|cardUUID\|costData\|powerData\|hpData\|rarityData\|setData\|uniqueData\|arenaData"
```

**For cost, power, and HP, query each array section separately** — never rely on ordering of bare numbers in combined output:

```bash
awk '/\$costData = array \(/,/^\);/'  SWUSim/GeneratedCode/GeneratedCardDictionaries.php | grep "'CARD_ID'"
awk '/\$powerData = array \(/,/^\);/' SWUSim/GeneratedCode/GeneratedCardDictionaries.php | grep "'CARD_ID'"
awk '/\$hpData = array \(/,/^\);/'    SWUSim/GeneratedCode/GeneratedCardDictionaries.php | grep "'CARD_ID'"
# For UPGRADES, the +power/+HP modifier lives in separate arrays — read these, not powerData/hpData:
awk '/\$upgradePowerData = array \(/,/^\);/' SWUSim/GeneratedCode/GeneratedCardDictionaries.php | grep "'CARD_ID'"
awk '/\$upgradeHpData = array \(/,/^\);/'    SWUSim/GeneratedCode/GeneratedCardDictionaries.php | grep "'CARD_ID'"
```

**⚠ PILOTS contribute their `upgradePower`/`upgradeHp` to the host, NOT their unit power/hp (JTL Phase 17 gotcha).** A Piloting card has BOTH unit stats (powerData/hpData, used when played as a unit) AND upgrade stats (upgradePowerData/upgradeHpData, used when attached as a pilot) — and the two usually differ (JTL_046 is a 3/2 unit but a +2/+0 pilot). When a test attaches a pilot to a Vehicle, the host's expected power = host base + pilot's **upgradePower** + any Experience/Grit, never the pilot's unit power. Seeding the pilot's unit power into a POWER expectation reddens the test (real case: JTL_046 host expected 6, actual 5 — pilot upgradePower 2 not unit power 3).

**More JTL Phase 11-21 test gotchas (folded at the autonomous→pair-programmed retro):**
- **Indirect damage to a player auto-resolves to the base ONLY when that player controls no units** (1 spec → no popup) — give the damaged player NO units and assert `P{n}BASEDMG:X`. If they DO control units it's a cross-player `MZSPLITASSIGN`: use `WithActivePlayer: 1` (not `P1OnlyActions`) and answer as the damaged player `P2>AnswerDecision:myBase-0:N` (assigner's own frame, comma-sep `mz:amt`). whenPlayed/whenDefeated **AND mid-combat onAttack** indirect-splits all work cleanly now (the old JTL_227 "onAttack indirect-split mis-resolves" bug was fixed by the session-50 indirect-funnel rework — the assignment rides the decision PARAM so it survives the request boundary; guard: `SuperheavyIonCannon227_OnAttack_ExhaustIndirect`).
- **The ability-stub generator misses some dual-mode / Piloting cards** (`HasOnAttackAbility`/`HasWhenPlayedAbility` absent → the trigger silently no-ops even with a handler registered). Confirm the stub exists; if not, hand-add the `case 'CARD':` to the right `Has…Ability` switch in `GeneratedAbilityStubs.php` and note it (JTL_187 Bossk unit-side On Attack, JTL_210 Mandalorian as-unit WhenPlayed).
- **A Piloting card used as a generic "played a card" fixture prompts a Unit/Pilot OPTIONCHOOSE** when a friendly Vehicle host is present (or even no host in some flows) — it desyncs your WHEN. Use a NON-Piloting card (e.g. a vanilla keyword unit like SHD_147) when you just need "played a card of trait X" (JTL_186 test fix).
- **Off-aspect cost stacks per pip:** a double-same-pip card (e.g. Cunning/Cunning) is **+4** off-aspect — give ≥ printed cost + 4 resources, or match the leader/base aspect, or the play silently fails and the rest of the WHEN misaligns (JTL_210).
- **Per-card regroup-phase effects** (when-regroup-starts / ready-step taxes) go in `RegroupPhaseStart` (drain-loop on a marker, modeled on `SWU_SNEAK_DEFEAT`) or via the `SWUQueueFalconRegroupTriggers` pattern; tests reach the ready step with `P1>Pass`, `P1>ResourcePass`, `P2>ResourcePass` and need 6-card decks.

**JTL Phase 22-24 gotchas (folded at the end-of-run retro):**
- **⚠ Inside the ATTACKER's `OnAttack`, a *mandatory* multi-target `MZCHOOSE` (`SWUQueueChooseTarget`) auto-resolves to nothing and presents NO decision.** `OnAttackTrigger` restores `$playerID` to its pre-trigger value before `MZCountChoices` runs, so the count comes back 0 and the choice is silently skipped (the answer never lands — your WHEN's `AnswerDecision` then mis-feeds the next decision). **Use `SWUQueueMayChooseTarget` (MZMAYCHOOSE) instead** — it's the proven in-combat OnAttack choose (JTL_151 Red Five). **MZMULTICHOOSE also works** in OnAttack (JTL_018 Kazuda's "any number"). Single-target `SWUQueueChooseTarget` is fine because it emits `PASSPARAMETER` (auto, no answer). Symptom: a unit-target effect that works fine as a `WhenPlayed` silently no-ops as an `OnAttack`, and a `P1HASDECISION` probe after the attack shows none pending. (Cost the whole JTL_250 Sabine's Masterpiece debug — Vigilance/Command/Aggression branches.) Reference: JTL_250, JTL_151. **⚠ The skip applies ONLY to a decision queued DIRECTLY in the OnAttack closure** (because `OnAttackTrigger` restores `$playerID` right after the closure returns, before `MZCountChoices`). A relative-mzID `MZCHOOSE` queued from a *later CONTINUATION* (a `CUSTOM` handler reached mid-combat — e.g. step 2 of a multi-pick flow) is SAFE: `ExecuteStaticMethods` does NOT restore `$playerID` around a CUSTOM, so as long as that handler leaves `$playerID` = the decider, the count is correct. Pattern (JTL_056 Hondo "move an upgrade" On Attack): the FIRST pick is a `MZMAYCHOOSE` in the closure (fine), and the destination `MZCHOOSE` is queued from the `MOVE_UPGRADE` continuation (fine, mandatory MZCHOOSE and all). So you don't have to force every mid-combat pick to MAY/MULTI — only the closure-level one.
- **"Take an extra action"** (JTL_018 Kazuda) = finish the action via **`SWUAfterActionExtra($player)`** (cleanup + `SetSWUVar('PASS','0')`, **no `SWUSwapTurnPlayer`**) so the same player acts again — vs `SWUAfterAction` which swaps. Test it by having the player take a SECOND action right after (e.g. attack) and asserting it landed (`P2BASEDMG>0`); if the turn had swapped, the second action would be illegal.

**LOF Phase 12-14 gotchas (folded at the autonomous→pair-programmed retro):**
- **⚠ Some units are hard-coded "can't attack" in `BeginSWUAttack`** — LOF_044 (Loth-Wolf, never), LOF_063 (Oggdo Bogdo, only while damaged), JTL_059 (never). When you need a unit as an **attacker** fixture (esp. a Creature for "attack with a Creature"), check it isn't one of these — a no-op attack reads as "my handler is broken" (cost a Pounce/LOF_224 iteration). `LOF_044`'s dictionary text only shows "Sentinel" — the can't-attack rule is engine-side, not in the text.
- **Event/leader-driven attacks (`BeginSWUAttack` from a DQ handler) with `noBases=false` queue an unanswered target `MZCHOOSE`** whenever both an enemy unit AND the base are legal targets (2+ targets → no auto-resolve). The test must supply `AnswerDecision:theirGroundArena-N` (or set up exactly one legal target — e.g. `noBases=true` + one enemy unit — to auto-resolve, like LOF_124). Symptom: handler provably runs (probe shows it) but zero combat happens.
- **Leader-action after-action convention:** the leader closure exhausts the leader; **the `#0` CUSTOM continuation must call `SWUAfterAction` itself** on BOTH the decline and effect paths — EXCEPT when it delegates to something that already owns the after-action: `BeginSWUAttack` (owns it once it actually attacks → call `SWUAfterAction` only on the decline branch, mirror JTL_017#0) and `DISCOUNT_PLAY_FROM_HAND` (owns it via ActivateCard/decline — queue it with NO trailing `SWU_AFTER_ACTION`). To reuse a **universal handler** (DEAL_UNIT_DAMAGE etc.) in an action, append a trailing `CUSTOM "SWU_AFTER_ACTION"` decision (LOF_134/LOF_178 pattern). For a nested **play-from-hand** inside an action (LOF_016/LOF_018), wrap `ActivateCard` with `$gTurnPlayer`/`PASS` save-restore then call `SWUAfterAction` once (the inner play's own swap is neutralised — LOF_076 pattern).
- **`$gPlayGrant{TurnEffect,Shield,Exp}` entry seams** (GameLogic.php, consumed once at unit entry right after `$newCardMzID`): set before `ActivateCard` to give the entering unit a phase keyword / Shield / Experience. Composes — LOF_225 "play a unit; Hidden + Exp + Shield" sets all three at once. Add a new seam there for any other "play X and give it Y" grant.
- **Leader/Force-cost gates:** a leader Action whose cost includes "use the Force" needs an entry in **`$leaderActionForceCost`** (gated in `SWULeaderActionAffordable`) so it's unavailable without the Force token; the closure then calls `UseTheForce()`. Resource-cost leaders go in `$leaderActionResourceCosts`. `UseTheForce` now bumps a per-phase `SWU_FORCE_USED_THIS_PHASE` counter (LOF_007 Epic deploy reads it); per-phase attack/play flags follow the `SWU_ATTACKED_<TRAIT>` / `SWU_PLAYED_<X>` family (add one in `BeginSWUAttack` / `ActivateCard` + clear at `RegroupPhaseStart`).
- **Defer these card classes (need pair-programmed seams, not Hard-tier grind):** "an opponent chooses…" cross-player input mid-action (LOF_177, LOF_015), continuous-prevention "can't be defeated / prevent N damage" passives (LOF_043, LOF_220), interactive non-active-player decisions during combat (OnDefense combat-pause — LOF_067/047/252), and on-attack multi-bounce/grant combat seams (LOF_205). Note them with a `⚠ DEFERRED` one-liner naming the missing seam; don't burn a long session forcing them.
- **DSL/fixture notes:** `discardCardIds`/`deckCardIds`/`WithP1Force:true` are CommonSetup opts; `WithP1Deck:` lines are top-first (assert `P1DECKTOPCARD:`); leader tests use explicit `P1LeaderBase: LEADER/BASE` + `SkipPreGame: true` and assert `P1LEADER:EXHAUSTED`/`:EPICUSED`, `P1NOFORCE`/`P1HASFORCE`; a played **event sits in its caster's discard** so discard-count includes it (don't expect 0 after "return a card from discard"); `MZMULTICHOOSE` param is `min|max|list` (`2|2|…` = exactly two, answer `mz0&mz1`).

**LOF Phase 15-21 gotchas (new-mechanic seams; folded at the end-of-run retro):**
- **Reactive windows = hook the core helper + queue a YESNO/continuation.** "When you use the Force" reactions hook `UseTheForce` (`_SWUQueueUseForceReactions`); "repeat the next When-Played" hooks `OnWhenPlayed` (mirror of JTL Thrawn's When-Defeated reuse). **Guard recursion:** the reaction must not re-enter the same hook — LOF_260 re-creates the Force with `TheForceIsWithYou` (NOT `UseTheForce`); LOF_197 `RemoveGlobalEffect`s its flag BEFORE re-dispatching; LOF_105's keyword-mirror EXCLUDES other copies of itself.
- **★ "PAY ANY NUMBER OF RESOURCES" AND "PAY UP TO N" ARE DIFFERENT SHAPES — pick by the sentence, not by feel.** *"Pay any number of resources. For each/every N paid this way, …"* is the **SEC_040 Emergency Powers** shape: ONE `NUMBERCHOOSE "0|<ready resources>"`, then convert the answer to effects. Do NOT clip the range to "useful" multiples — "any number" is literal, and over-paying can be deliberate (a card that counts EXHAUSTED resources, e.g. HMW_117 Chewbacca). *"Pay up to N"*, where each single resource buys something, is the LOF_255 Curious Flock iterative loop below. Reaching for the loop on an "any number" card is a real divergence, not a style choice (cost a rework on HMW_036 Kelnacca, 2026-08-26).
  ⚠ **Both are SCALED-EFFECT COSTS: resources ONLY, never Credit tokens or SEC_122 Droids** (USER-CONFIRMED 2026-08-26 — "Credits cannot be used as they are not resources, they are separate tokens"). Gate on `SWUResourceCount($p, readyOnly: true)` and pay with `SWUExhaustResources`, NEVER `SWUTotalPaymentCapacity`/`SWUPayInlineAbilityCost` — that pair is the correct gate for an ordinary "you may pay N" (JTL_096) and the bug here. Shared guard: `Tests/Cases/core/CreditsDoNotScaleResourcePaidEffects.md`. The discriminating board is *4 resources + 3 Credits, resources spent on the card itself* — zero ready but a payment CAPACITY of 3.
- **Variable-count selects without new client UI = a self-re-queuing continuation.** "Exhaust any number with combined power/cost ≤ N" (`_SWUCombinedBudgetOffer` + `SWU_BUDGET_EXHAUST`) and "pay up to N for a per-resource effect" (LOF_255) both loop: do one pick/payment, subtract from the budget, re-`SWUQueueMayChooseTarget`/`YESNO` with the reduced budget, stop on decline / empty / budget<0. No MZSPLITASSIGN, no new decision type. Carry the running budget + UID through the handler token (`HANDLER|budget|metric|…`); re-resolve the unit by UID (`SWUFindMzByUID`) each round since mzIDs shift.
- **Always grep for an existing marker/helper before building a "new" seam.** Temporary take-control (LOF_189) reuses `SWUTakeControlOfUnit` + the `TEMPORARY_STEAL` turn-effect marker (SOR_224) — RegroupPhaseStart already returns those to their owner; do NOT reuse JTL_235's `SWU_JTL235_RETURN_` (that bounces to HAND). Look-at-opponent-hand + discard (LOF_226) = `SWULookAtOpponentHand($p, $filter)` + `DISCARD_FROM_OPP_HAND` + `SWUQueueShowOpponentHand` (SOR_201). Name-a-card (LOF_204) = the `NAMECARD` decision type (SOR_185); the answer is the card TITLE string (`P1>AnswerDecision:Zeb Orrelios`), read it in a CUSTOM continuation (safe vs the OnAttack `$playerID`-restore gotcha).
- **Cross-player "opponent chooses/decides" DOES work now — stop blanket-deferring it.** Queue the decision for the opponent (`AddDecision($opp, "YESNO"/"MZCHOOSE", …)`) from a **CUSTOM continuation** (NOT inline from a trigger closure — `DispatchTrigger`/`OnAttackTrigger` restore `$playerID`, the CUSTOM path doesn't); encode the caster in the handler token, set `$playerID` to whichever player owns the next step. The test answers as that player (`P2>AnswerDecision:NO` works even under `P1OnlyActions`). `SWUOpponentChoosesOwnUnit($caster, $nonLeader, $tooltip, $handler)` is the ready-made "opponent picks one of THEIR units" seam (GameLogic.php). LOF_222 proves the YESNO form; this un-blocks the old LOF_177/LOF_015 "opponent chooses" deferrals.
- **A non-pilot upgrade's When-Played ability receives the HOST as `$mzID`.** `CollectWhenPlayedAsUpgradeTriggers` routes a `HasWhenPlayedAbility` upgrade through the `WhenPlayed` window with mzID = the host unit, so register `$whenPlayedAbilities["UP:0"]` and read the host via `GetZoneObject($mzID)` (e.g. `CardTitle(...) === 'Qui-Gon Jinn'` for LOF_201's "if attached unit is X").
- **Doubling a VALUE keyword (LOF_186 "Raid is doubled") must double the GRAND total, not the conditional slice.** `GetConditionalKeyword_Raid_Value` only contributes the conditional part; the generated `GetKeyword_Raid_Value` = `base_max + conditional`. To make the final 2×, have the conditional function add `(base_max + amount)` — recomputing `base_max` with the same max-branch logic (`max(printed, TurnEffectValue, granted?1)`). Keeps it in hand-editable KeywordEffects.php (no generated-file/generator edit).
- **"Loses all abilities for this round"** reuses the LostAbilities token system: register the source CardID in `$turnEffectRegistry` as `['kind'=>'LOSE_ABILITIES']`, add it to the `LostAbilities()` check in `KeywordEffects.php`, and `AddTurnEffect($mz, 'CARD')`. Test via an innate-keyword fixture (SOR_063 Sentinel) + `P{n}{...}ARENAUNIT:idx:NOTKEYWORD:Sentinel`.
- **Starting-hand-size bases** (JTL_021/028) live in `CreateGame.php::QueuePregameSetup` via shared helpers (`SWUStartingHandModifier`/`SWUBaseSuppressesMulligan`); the harness bypasses pregame (Option B) so extend its `_buildInitialState` drew-count to call the SAME helper, then test through the **non-SkipPreGame** flow (`P{n}HANDCOUNT:X`). Mulligan-suppression isn't exercisable there (Option B doesn't simulate the mulligan DQ) — verify by inspection.
- **Generator quote-guard for dual own+granted triggers:** a card whose text has BOTH an own and a granted (quoted) `"On Attack:"` (e.g. JTL_018's deploy side `gains: "On Attack:..."`) was wrongly excluded by `strpos($combined,'"On Attack:')===false`. The generator now uses `preg_match('/(?<!")On Attack:/', $combined)` (an UNQUOTED occurrence). Same fix would apply to the When-Defeated/On-Defense quote-guards if a dual card surfaces there; hand-add the `case` to the stub file too (the generator isn't re-run mid-session).

**Set-validation gap-fix lessons (folded card-by-card while clearing the LOF deferral backlog):**
- **A leader's DEPLOYED side has its own abilities in `$deployTextData` — Method-B catches these as "stub w/o handler" even when the leader-side Action is done.** The deployed unit's On Attack just needs `$onAttackAbilities["LEADER:0"]` (same registry as any unit; the deployed leader's CardID is the key). Use **`MZMAYCHOOSE`** for multi-target picks (the OnAttack mandatory-MZCHOOSE skip), and combat owns the after-action (no `SWUAfterAction`). Test by `P1>DeployLeader` (free — threshold only, resources persist) then `P1>AttackGroundArena`, with `WithInitiativePlayer:2` + `WithInitiativeClaimed:true` so P1 acts freely. ⚠ A deployed "**defender gets −X/−0**" (LOF_014) must add `SWU_DEF_DEBUFF_N` **synchronously in `ExecuteSWUAttack`** (like SOR_212), NOT via the deferred OnAttack trigger — `SWUCombatDamage` reads/consumes the marker before the trigger fires. ⚠ A deployed leader with **Shielded** masks its own counter-damage observably (the shield absorbs the whole counter regardless of size — `SWUConsumeShieldToken` has no `>0` guard), so a −X/−0 debuff is unobservable on it; verify via the leader-side/SOR_212 test instead.
- **"For this phase, you may play it from your discard [, it costs N less]" — the modifier encodes the whole grant (HMW_122 Boga, 2026-09-14).** `TPP<N>[U]`: at cost, N less, `U` = UNIT-ONLY. Use `U` whenever the text says "play that **unit**" — a Pilot played by a "play a unit" ability may only be played as a unit (official Piloting ruling, 03/06/2025), and without `U` the Unit/Pilot fork is offered. Decode ONLY through `SWUParseDiscardModifier` (the own-discard path used to match the literal `'TPP2'`, so any other amount was "cannot be played"). An at-cost own-discard UNIT play runs the hand pipeline (`SWUBeginPlayCard(unitOnly)`), so reducers, Exploit and Credits apply — test each (a second reducer like SEC_110, an Exploit unit with its one-short twin, a Credit), and pin the glow with **`P#DISCARDPLAYABLE[NOT]:N`**: the play action never reads the glow, so only that assertion sees a glow/charge drift. When stamping, **never downgrade** a better permission already on the entry (a `TPF` from Cobb Vanth / Second Chance).
- **"Play those from your discard for FREE this phase" is NOT Hard — it already exists.** Discard the card with the `TPF` modifier: `SWUAddToDiscard($p, $cid, 'DECK'|'PLAY', 'TPF')`. `TPF` = "this-phase free play-from-discard" (cleared by `SWUClearDiscardModifiers` at the phase turn; `TPP` = play-at-cost; `OTPF`/`OTPP` = from an *opponent's* discard). The player then uses the existing **`PlayFromDiscard`** action (DSL: `P{n}>PlayFromDiscard:liveIdx`). Combined-cost search = `_topDeckSearchBegin($p, $n, $filter, "cost:N", $finalize)`; the finalize can server-side-validate the budget (greedy keep-while-`runningCost ≤ N`) before discarding the kept and `_topDeckPutRemainingToBottom` for the rest. (LOF_117 Sifo-Dyas: was deferred "Hard"; the whole thing is ~15 lines.) **Lesson: before deferring a card as Hard, grep for the affordance — `TPF`/`Modifier`, `PlayFromDiscard`, `SWUPlayDiscardUnitDiscounted`, `_topDeckSearchBegin` — the seam is often already built.**
  **★ And grep the printed SENTENCE, not only the mechanic.** SWU reuses whole clauses verbatim across sets, so a distinctive sentence is a searchable key straight into a finished implementation. HMW_035 Hunter's second mode — *"Attack with a unit, even if it's exhausted. It can't attack bases for this attack."* — is SOR_110 Frontline Shuttle's text word for word, and SOR_110 already carried BOTH halves that make it non-trivial: `SWUUnitsWithNonBaseAttackTarget()` (which doubles as the LAW_065 fizzle guard, and deliberately does not filter by readiness) and `BeginSWUAttack(noBases: true)`. A card flagged as the hard one in its batch became a 10-line handler. Search `SWUSim/Custom/cards/` and the dictionary's `$textData` for the most distinctive 4–6 words of each clause BEFORE designing anything.
- **Per-source/per-target continuous aura (LOF_191 "chosen unit gets +1/+0 + Saboteur while this in play"):** link source→target with a global effect `SWU_<CARD>_{srcUID}_{tgtUID}` (mirror JTL_047's `SWU_YULAREN_{uid}_{kw}`). A `_SWU…HasBuff($obj)` helper loops the controller's in-play SOURCE cards and checks the link to `$obj`'s UID — so the buff ends automatically when the source leaves play (loop finds no source); no leave-play cleanup needed (UIDs never repeat). Hook it in `ObjectCurrentPower` (stat) and the relevant `HasConditionalKeyword_X` (keyword).
- **⚠ A unit's When-Played that offers HAND cards must `DecisionQueueController::CleanupRemovedCards()` BEFORE building the `myHand-N` list.** The just-played unit is still in the hand array (removed flag) when its When-Played fires, and it's cleaned up before the player answers — so an offered `myHand-N` index shifts and the chosen mz resolves to NULL at handler time (symptom: the effect silently no-ops; probe shows `up=NULL`). Compact first, then index. (LOF_150 Cin Drallig.)

**IBH Phase 1-9 lessons (autonomous set; folded at the end-of-run retro):**
- **⚠ An EVENT is still physically in the caster's hand during `OnPlayEvent`** — it isn't discarded until `FINISH_PLAY_CARD` (block 10), which runs AFTER the block-1 effect. So a "discard / put / choose **a card from your hand**" event (IBH_074 I Want Proof) sees ITSELF in `ZoneSearch("myHand")` and would wrongly offer it. Exclude one instance of the playing `$cardID` from the targets (`foreach $hand … if (!$excluded && CardID===$cardID) {$excluded=true; continue;}`). (Contrast LOF_150: a *unit's* When-Played hand list needs `CleanupRemovedCards` first; an *event's* does not — the event lingers by design.)
- **"On Attack: deal N to a base" → deal to the ENEMY base directly (`SWUDealDamageToBase(N, OtherPlayer($p))`), NOT a 2-base `MZCHOOSE`.** A `DEAL_BASE_DAMAGE` choice queued from an OnAttack continuation survives ONLY when there's a combat pause (the attacker hit a *unit*); when the attacker hits the *base* directly there's no pause, so the OnAttack `$playerID`-restore drops the mandatory pick and the rider silently no-ops (base takes combat only). Enemy-base is the only meaningful target for an attacker anyway (IBH_006 Y-Wing, IBH_053 Vader deployed; mirror LOF_163).
- **Test a unit's WhenDefeated by having IT attack into lethal (attacker self-defeat), NOT by an enemy killing it.** A DEFENDER defeated in cross-player combat leaves its `RESOLVE_TRIGGER|WhenDefeated|…` *pending* in the regression (the active player is the attacker, so the defender's queue isn't flushed before EXPECT) → the effect reads as not-firing. Drive it as `P1OnlyActions` + the IBH unit `AttackGroundArena:0:…` into a bigger body so it dies to the counter; P1 is active and the WhenDefeated resolves inline (IBH_015 Tauntaun, IBH_082 Ozzel). Pair with the existing skill #9 note (WhenDefeated collects after cleanup → survivors reindex).
- **To force a base attack with enemy units on the board, the WHEN target token is `BASE` — `AttackGroundArena:0:BASE`** — NOT `:theirBase-0` (which, with enemy units present, is ignored and the unit attacks an enemy instead). (Reconfirmed across IBH OnAttack tests; already in the GIVEN/DSL notes.) **⚠ Likewise the UNIT target is a bare INDEX, not a full mzID: `AttackGroundArena:0:1` attacks the defender at idx 1.** Writing `:theirGroundArena-1` `intval()`s to **0** → it silently hits idx 0 (the WRONG unit), and the attack still "works" so only a value mismatch reveals it. The parser only special-cases `BASE` / `S<n>` (cross-arena space) / `G<n>` (cross-arena ground); everything else is `intval`'d to a same-arena index. **Assert `…UNIT:<idx>:CARDID:<id>` at the attacked index** so a mis-resolved target reds the test loudly. (Cost 2 debug cycles on ASH_062 + the Grogu tests — the `-N` suffix looked like an index but parsed to 0.)
- **Heavy intra-set reprints wire identically:** group duplicate CardIDs (same name/effect) into one batch, register them on the same closure (`$X["IBH_006:0"] = $X["IBH_024:0"] = $X["IBH_032:0"] = fn`), and write one full behavioral test for the canonical + a one-line reprint guard per duplicate. ~30 IBH needs-work IDs collapsed to ~27 unique effects this way.
- **Force an upgrade onto a SPECIFIC host for free** (LOF_150 "play a Lightsaber on this unit for free"): `_SWUFinalizeUpgradeAttach($p, $upgradeCardID, $upgradeHandMz, $hostMz, 0, ignoreCost:true, isPilot:false)` — host is forced (no choice), cost ignored, and it still fires the upgrade's own `whenPlayedAsUpgrade`. To honor a host restriction anyway, filter the offer with `in_array($hostMz, SWUGetUpgradeValidTargets($p, $upgradeCardID), true)`.
- **"Deals combat damage = X instead of its power" for one attack** (LOF_206 "damage equal to its remaining HP instead of power"): register an attack-duration MARKER in `$turnEffectRegistry` (`'SWU_HP_AS_DAMAGE' => ['kind'=>'MARKER','duration'=>SWU_DUR_ATTACK,…]`), `AddTurnEffect($attackerMz, 'SWU_HP_AS_DAMAGE')` in the handler right before `BeginSWUAttack`, then in `SWUCombatDamage` just after `$attackPower = ObjectCurrentPower(...)` + Raid, override `$attackPower` when `in_array('…', $attacker->TurnEffects)`. Marker auto-expires at attack-end via `SWUExpireTurnEffects(SWU_DUR_ATTACK)` — no cleanup. "Remaining HP" = `ObjectCurrentHP - Damage`, measured at damage-deal (pre-counter; combat damage is simultaneous). For a "granted attack with a friendly X unit" action, clone **JTL_146** (scan both arenas for ready trait-X units → `SWUQueueChooseTarget` → continuation does the marker + `BeginSWUAttack`; combat owns `SWUAfterAction`).
- **Per-instance trait suppression — "each enemy unit loses the <Trait> trait this phase"** (LOF_033 Nameless Terror On Attack): `HasTrait` is CardID-keyed (static dictionary) so it CANNOT do per-instance. Use the existing object-aware **`TraitContains($obj, $trait)`** (in GameLogic, next to HasTrait — it already returns `false` when `in_array('NO_TRAIT_'.strtoupper($trait), $obj->TurnEffects)`, and otherwise honors upgrade grants / `HasTrait($obj->CardID, $trait)`; `_SWUUnitHasTrait` was the old name for this and is **deleted** — don't re-add it). Register `NO_TRAIT_FORCE` as a phase-duration MARKER (`['kind'=>'MARKER','label'=>…]` — phase is the registry default). The handler **snapshots** the affected units in play now (`ZoneSearch('theirGroundArena'/'theirSpaceArena')`) and `AddTurnEffect($mz, 'NO_TRAIT_FORCE')` each — units entering later this phase are NOT marked (it's a per-instance marker, not a continuous aura). **General rule the user gave: any "units lose/gain X this phase" effect counts only the units in play when it resolves.** Then route the trait CONSUMERS: because the fallback is identical until a marker exists (and the marker only ever lands on specific units), you can safely `replace_all` every **object** read `HasTrait($obj->CardID…, 'Force')` → `TraitContains($obj, 'Force')` across files (~25 sites). ⚠ NEVER route a bare-CardID read (`HasTrait($cardID/$c/$cid, …)`) — the helper would `GetZoneObject(a CardID string)` → null → wrong; those are hand/deck/play-time reads that correctly stay `HasTrait` (trait-loss is in-play-only).
- **"Return a unit to its owner's hand; then its owner may play it for free" — cross-player bounce + free-replay** (LOF_185 Baylan Skoll): `SWUBounceUnit($player, $mz)` returns the unit to `$obj->Owner`'s hand (APPENDED — defeats its upgrades, rescues captives, returns bool). The replayed card is therefore the LAST in the owner's hand: `$idx = count(GetHand($owner)) - 1`. Hand the OWNER the optional free play (LOF_015 cross-player pattern): set `$playerID = $owner`, `AddDecision($owner,'YESNO','-',1)` + `AddDecision($owner,'CUSTOM',"H|myHand-{$idx}",1)` — `myHand-{idx}` resolves to the owner because the continuation runs with `$player=$owner` (works even when owner == opponent). The free play itself is `ActivateCard($owner, $handMz, true)` wrapped in the **JTL_089#1 turn/PASS save-restore** (`$savedTP=$gTurnPlayer; $savedPass=GetSWUVar('PASS','0'); …; $gTurnPlayer=$savedTP; SetSWUVar('PASS',$savedPass)`) so the nested play doesn't double-advance the outer action; When-Played fires on this path. Assert a fresh-copy tell (e.g. pre-damage the unit, expect `DAMAGE:0` after replay). ⚠ **Test gotcha:** a double-pip OFF-aspect card (LOF_185 = Cunning,Villainy) costs +2 per off-aspect pip — if the test's `myResources` can't cover the penalty the play silently fails and the When-Played never fires (probe shows nothing). Bump resources or match the CommonSetup aspects.
- **Source-conditional damage prevention — "if a friendly <X> would deal damage to a friendly unit, prevent it"** (LOF_108 Malakili, the Bendu combo): the ability-damage funnel `SWUDealDamageToUnit($unitMz, $amount, $player)` does NOT know the source card, so it gained an optional 4th param `?string $sourceMzID = null`. AoE/multi-unit damage handlers pass their own mz as the source (e.g. Bendu LOF_170: `SWUDealDamageToUnit($mz, 3, $player, $mzID)`); the funnel then runs `_SWULof108PreventsCreatureDamage($sourceMzID, $unit)` and **returns early** (no Damage/anim/defeat) when the source has the gating trait (Creature), source.Controller == target.Controller (friendly→friendly), and that controller has the source card (LOF_108) in `GetField`. Only callers that PASS source get checked — fine here because combat damage is a separate path and friendly units can't attack friendly units (user-confirmed), so the ability funnel is the only relevant case. Default-null keeps all other callers unchanged.
- **Combat-pause: a DEFENDER's On Defense reaction that must resolve BEFORE combat damage** (LOF_047 give-Exp, LOF_067 Force→attacker -2/-0 — "when this unit is attacked, before damage is dealt"). The On Defense seam already exists (`HasOnDefenseAbility` stub → `$onDefenseAbilities["X:0"]`, dispatched under the defender's controller). BUT historically the defender's reaction decision (a non-active-player YESNO) raced and lost: `ExecuteStaticMethods` drains ONE player's queue fully, so the active player's block-20 `SWU_TRIGGER_RESUME` committed `SWUCombatDamage` before the defender's block-1 YESNO was ever processed. The fix (in GameLogic, generic for the whole cluster): (1) `OnDefenseTrigger` sets `SWU_PENDING_DEF_REACTION='1'` after dispatching (only true On Defense triggers — On-Attack opponent decisions like indirect-damage/Watto do NOT set it, so their old timing is preserved); (2) the `SWU_TRIGGER_RESUME` empty-stack COMBAT branch, when that flag is set AND `_SWUPlayerHasBlockingDecision($other)` (the non-active player still has a non-static/input decision), hops the resume onto the DEFENDER's queue instead of committing damage — so combat waits until the reaction resolves; (3) the commit queues `SWUCombatDamage|aMz|tMz|uid|{activePlayer}` onto the CURRENT drain's `$player` (not always the active player) and the handler re-derives the attacker frame from `parts[3]`, so damage runs in whichever drain commits it (the defender's, when paused) without stranding. Flag is cleared at attack start (ExecuteSWUAttack) and on commit. To ADD an On Defense card now, just register `$onDefenseAbilities["X:0"]` (+ hand-add the `case` to `HasOnDefenseAbility` if the generator hasn't been re-run) — the pause is automatic. Test: defender reacts (`P2>AnswerDecision:YES`) and the effect (Exp/+HP, attacker debuff) is reflected in the SAME attack's damage/counter numbers.
- **Base-damage reaction — "when damage is dealt to your base: …"** (LOF_252 The Daughter, may-use-Force → heal 2). Hook a collector in `SWUDealDamageToBase` (CombatLogic) right after the base's `Damage` is incremented — this is the ONE central base-damage point (combat line ~890, Overwhelm overflow ~1041, and `OnDamageBase` for effect damage all route through it). The reaction is owned by the BASE OWNER (`$targetPlayer`) — often the non-active player in combat — but it is POST-damage, so NO combat-pause is needed: it sits on their queue and resolves after the damage event (contrast the pre-damage On Defense cluster). Guard with `$damage > 0 && base.Damage < CardHp(base)` (skip if the base was just defeated). `SWUQueueMayUseTheForce($targetPlayer, …)` no-ops when they don't hold the Force; the handler heals via `OnHealBase($p, $p, 2)`. Test: attack the base (`P1>AttackGroundArena:0:BASE`), then `P2>AnswerDecision:YES` — assert net `P2BASEDMG` = dealt − healed.
- **"When you draw THIS card during the action phase: …"** (LOF_148). Hook in `DoDrawCard` after it builds `$drawn` (the drawn cards' hand mzIDs). `_SWUOnPlayerDrew($p, $count)` already exists but only gets a COUNT (for "any draw" reactions like JTL_111) — for "draw this specific card" you need the identities, so add a parallel `_SWUOnDrawLof148($p, $drawn)` that scans `$drawn` for the CardID. Gate on `GetCurrentPhase() === 'MAIN'` (the action phase; the regroup draw is a different phase) plus the card's condition. **Leader/base aspect condition** ("control an Aggression leader or base"): iterate `[GetLeader($p), GetBase($p)]` and test `strpos(CardAspect($c->CardID), 'Aggression') !== false`. **"deal 2 to a unit and 2 to a base"** = the JTL_010#0 chain: `SWUQueueChooseTarget($p, units, …, "H#1")` → handler deals via `SWUDealDamageToUnit($lastDecision, 2, $p)` then `SWUQueueChooseTarget($p, ['myBase-0','theirBase-0'], …, "DEAL_BASE_DAMAGE|2")`. **Test it** by playing a "When Played: Draw a card" unit (SOR_111) with the card seeded on top via `WithP1Deck: LOF_148` (first deck entry = top) while on an Aggression CommonSetup (`rrk/…` gives P1 an Aggression base+leader).

**ASH Phase 7-8 lessons (deck/hand + bounce/control/targeted-defeat; folded at the autonomous→pair-programmed retro):**
- **⚠ Multi-card `WithP1Deck`/`WithP2Deck` use BRACKET-space syntax, NOT comma:** `WithP1Deck: [SOR_095 SOR_046]` (space-separated inside `[ ]`). A comma list `SOR_095,SOR_046` is parsed as ONE invalid CardID → deck size 1 → a "draw 2" lands only 1 and the test is silently off by a card (cost a cycle on ASH_185). Single card stays bare (`WithP1Deck: SOR_095`).
- **⚠ `SWUDiscardCards($player, N)` makes the OPPONENT discard, and with >1 card in their hand it queues an OPPONENT choice that does NOT auto-resolve under `P1OnlyActions`** — the discard never completes and the test reads as "the effect didn't fire" (ASH_162 opp-discards-on-base-hit). Seed the opponent's hand to **exactly 1 card** (`theirHandCardIds:SOR_095`) so the discard auto-resolves, or drive the opponent's pick explicitly. Same shape as IBH_082 ("auto when they hold exactly 1").
- **⚠ `SWUQueueDefeatUpgrade(..., may:true, min:0)` (the "may" path) stages a SECOND `myTempZone-N` pick even when the host has a single matching upgrade — it does NOT auto-defeat.** Tests must answer BOTH the host pick AND `myTempZone-0` (ASH_165 cost a cycle). Only `min:1` auto-defeats a lone upgrade (one answer). **Friendly-scoped defeat** ("defeat a FRIENDLY upgrade" — ASH_171/ASH_246): `SWUQueueDefeatUpgrade`/`SWUGetUnitsWithUpgrades` span BOTH sides (the filter is upgrade-property only), so collect friendly hosts yourself, `StoreVariable("DefeatUpgParams","1|1|")` + `StoreVariable("DefeatUpgThen", "<then>")`, queue the host pick (PASSPARAMETER if 1, else MZCHOOSE/MZMAYCHOOSE) + `AddDecision(CUSTOM,"DEFEAT_UPGRADE")`. `min=1` → a lone upgrade auto-defeats (no temp-zone answer) and the `DefeatUpgThen` continuation fires after the defeat (gets the host mzID; pass extra state via a separate DQ variable, e.g. ASH_171 stores `ASH171SelfUID` to ready the just-played unit).
- **An UPGRADE's "When Played" fires via the `CollectWhenPlayedAsUpgradeTriggers` FALLBACK** (when the card has only `HasWhenPlayedAbility`, no `WhenPlayedAsUpgrade`): the closure `$whenPlayedAbilities["X:0"]($player, $mzID)` receives **`$mzID` = the HOST unit's mz**, not the upgrade. Use it to read the host's other upgrades (ASH_199 "return any number of OTHER upgrades on attached unit" — stage them in TempZone for an `MZMULTICHOOSE`, exclude the card's own CardID + tokens, `SWUReturnUpgradeToHand($hostMz, $cid, $player)` each). In a test, playing an upgrade from hand auto-attaches when there is exactly ONE valid host (no host-choice decision). ⚠ A plain upgrade may attach to ENEMY units too, so any enemy unit in the fixture adds a host prompt — answer it and assert `P1DECISIONTOOLTIP:Choose_a_unit` (HMW_097 Dire Prowess, 2026-09-16).
- **Debug trick — surfacing a computed value through the regression:** `AddGameLogEntry($type, $text, $visibility)` — the message must go in **arg 2 (`$text`)**; `LOGCONTAINS:`/`LASTLOGCONTAINS:` match the log entry's TEXT (`parts[2]`), so a message put in arg 1 (`$type`) is never found. To PRINT a computed value, log it as text then add `LASTLOGCONTAINS:ZZ_NOMATCH` — the failure message echoes the actual last-log text (e.g. `'ASH163DBG cost=2 tgcount=0 ld=myHand-1'`, which revealed a wrong fixture, not a code bug).
- **A "deal N to / affect a unit costing MORE/LESS than X" filter that silently finds no target → suspect the FIXTURE's cost FIRST, not the handler** (ASH_163: SEC_080 is cost **2**, equal-not-greater, so "costs more than the discarded 2-cost card" correctly excluded it — I'd assumed cost 3). Re-confirms the per-fixture stat rule, sharpened for cost-threshold filters: verify the candidate's `costData` before concluding the comparison logic is broken. Note `_SWUIsUpgraded($obj)` is the canonical "is this unit upgraded?" predicate; played units enter **exhausted (Status 0)**, so "ready this unit" on play is meaningful.
- **Zone-gated unit Action with a "use the Force" cost + arena move + can't-ready** (LOF_098 — while in the SPACE arena: "Action [use the Force]: move to the ground arena and give each friendly Heroism unit +2/+2 this phase"). (1) Cost: register `$unitAbilities["X"]` (auto-detected as a provider by `SWUGetUnitActionProvider`) and set `$unitActionCostKind["X"] = 'none'` — no exhaust, no ready requirement (right when the unit is meant to act while exhausted). The handler pays with `UseTheForce($p)`. (2) Availability/zone-gating goes in `SWUUnitActionAffordable` (`case 'X': if (!PlayerHasTheForce($p) || strpos($mzID,'SpaceArena')===false) $ok=false;`). (3) Arena move: `SWUMoveUnitBetweenArenas($mz, 'GroundArena')` preserves damage/upgrades/UID and returns the new mz. (4) AoE aspect buff: loop friendly units, `strpos(CardAspect($c), 'Heroism')`, `AddTurnEffect($mz, SWUMakeTurnEffect('SWUBUFF',[2,2],SWU_DUR_PHASE))` — "friendly" (not "another friendly") INCLUDES self, so move first then buff. (5) **"While in the space arena, can't ready"** is continuous (not a consumed `SWU_CANT_READY` flag): block BOTH the `ReadyPhase` SPACE loop (regroup, sets `Status` directly) AND `OnReadyCard` (explicit "Ready a unit" effects) with a `CardID === 'X' && in-space` check. Per the user: this blocks effects that say "ready a unit" but NOT "enters play ready" (a separate entry path that never calls these) — so hooking the ready FUNCTIONS is exactly the right granularity.

**SHD Phase 3-12 lessons (upgrades/passives/deck-search + two-sided leaders; folded at the autonomous→pair-programmed retro):**
- **⚠ A "while attacking a UNIT" combat conditional must exclude the base explicitly — `$target` is NON-null for base attacks.** `GetZoneObject("theirBase-0")` returns the base object, so a check like `$target !== null && empty($target->removed)` is TRUE when attacking a base too. Gate combat-time "vs unit" buffs/keyword-grants with `strpos((string)$targetMzID, 'Base') === false` as well (cost the SHD_007 Moff Gideon "+1 while attacking a unit" a wrong base-attack buff). The existing SHD_138 `$shd138VsBounty` only avoids this by accident (a base has no Bounty).
- **⚠ CORRECTED 2026-08-24 — an UNDEPLOYED leader's aspects DO count toward the aspect penalty.** `PlayerAspects()` loops `GetLeader($player)` and `GetBase($player)` with **no `Deployed` check**, so the leader card contributes its icons from the leader zone whether deployed or not (which is the CR-correct reading). This entry previously claimed the opposite — "aspects for cost = the BASE (+ a deployed leader unit)" — and pricing a fixture that way makes a hand card look UNAFFORDABLE when the engine will happily offer it (it cost a red section on HMW_018 The Warrior, whose [Cunning][Heroism] leader front covers both pips of a Cunning+Heroism unit under a Cunning base, penalty 0). **Derive a fixture's effective cost from leader icons + base icons together**, and if you need a card to be genuinely unaffordable, squeeze the RESOURCES rather than assuming a penalty. The real trap in this area is the one below: a leader-action no-op is SILENT, because **the schema runner's `useLeaderAbility` wraps the call in `ob_start()/ob_end_clean()` — it SWALLOWS all output AND PHP warnings**, so a silent no-op inside a leader Action shows nothing. Debug by dropping an `error_log("...")` in the offer/handler and running with `php -d display_errors=stderr … 2>&1 | grep PROBE`.
- **Epic deploy is fully GENERIC — no per-leader wiring.** `SWUDeployLeader` gates on `SWUResourceCount($player) < intval(CardCost($cardID))`, i.e. the deploy threshold IS the leader's printed cost (SHD_001 cost 6 = "6+ resources", etc.). Just implement the front + deployed abilities; the "Epic Action: if you control N resources, deploy" needs zero code. Deployed-side dispatch map: On Attack → `$onAttackAbilities["CID:0"]` (combat keys on the attacker's CardID = the leader's); When Deployed → `$whenPlayedAbilities["CID:0"]`; deployed `Action:` → `$unitAbilities["CID"]` + `$unitActionCostKind["CID"]` (+`$leaderActionResourceCosts` for the FRONT resource cost); deployed passive → `ObjectCurrentPower/HP` (leader-presence buffs mirror SOR_001: scan `GetLeader($controller)` — works undeployed AND deployed since the leader entry persists) or a keyword registry (deployed Restore/Overwhelm/Saboteur/Grit auto-fire from the generated `*_Cards` lists). Test a leader with `myLeader:CARDID` + `SkipPreGame:true`; front = `UseLeaderAbility`; deployed = `DeployLeader` then `AttackGroundArena:<deployed-idx>` / `UseUnitAbility:myGroundArena-<deployed-idx>` (the deployed leader lands at the NEXT arena index after any pre-placed units).
  ⚠ (IC27_002 Rey, 2026-10-26) A deployed "On Attack: you may <effect> a <condition> unit" built on `SWUOfferUnitTarget(['may' => true])` raises ONE `MZMAYCHOOSE` — pick a unit or decline with `-`; there is NO YES/NO step. Tests copied from a YES/NO-gated sibling (IC27_001's "you may defeat… If you do") fail with "'YES' is not a candidate". And when the closest RELEASED analogue predates a convention, copy the convention, not its plumbing: SHD_004 Rey pays its `[1 resource]` inline AFTER exhausting (`SWUPayInlineAbilityCost`), while the current form is `$leaderActionResourceCosts` (checked BEFORE the exhaust, paid centrally so Credits/Droids can pay).
- **"Play a unit from hand then act on THE PLAYED unit" (deal damage / capture / grant Ambush) = the `$gPlayGrantTurnEffect` findable-marker pattern (SEC_018).** Set `global $gPlayGrantTurnEffect; $gPlayGrantTurnEffect = 'MARKER';` then `ActivateCard($player, $handMz, false, $discount)` (save/restore `$gTurnPlayer` + the `PASS` SWUVar around it), null the marker, then scan all arenas for the unit whose `TurnEffects` contains `'MARKER'` — that's the just-played unit. Reuse `'SEC_007'` as the marker to grant the played unit **Ambush this phase**.
- **⚠ Reactive "When you play a [Smuggle/Underworld/keyword/upgrade] card" LEADER fronts belong to the reactive-trigger subsystem, not Phase 12.** `SWUCollectOwnPlayReactions` scans **deployed UNIT observers only** (`GetUnitsInPlay`), NOT undeployed leaders — so an undeployed-leader "when you play X" reaction has no hook. Defer these leaders (SHD_005/008/010/014/018) to the reactive-trigger phase rather than half-wiring them.
- **Test-assertion gotchas:** (1) **`UPGRADECOUNT` counts shield tokens** (SOR_T02 are Subcards) — after granting a shield, `UPGRADECOUNT` = upgrades + shields; assert `SHIELDCOUNT` for the shield and don't expect `UPGRADECOUNT:1`. (2) **A top-deck search "choose none" is an EMPTY `AnswerDecision:` (blank), NOT `PASS`** — answering `TOPDECKSEARCH` with `PASS` drains the peeked cards OUT of the deck (they're lost, deck shrinks); the no-pick convention is a blank answer (cf. `PrepareForTakeoff_SearchTop8_ChooseNoneof1`). (3) `myBaseDamage:N` / `theirBaseDamage:N` are the CommonSetup opts to pre-damage a base (for "15+ damage on base" gates etc.). (4) **"Put into play as a resource" enters EXHAUSTED** (`SWURampResourceExhausted` / `AddResources(...,Status:0)`); only explicit "…and ready it" wording uses `SWURampResourceReady`.

**SHD Phase 13-14 lessons (the reactive-trigger subsystem + control/modal/alt-win; folded at the end-of-run retro):**
- **Reactive "when X happens" observers already have hooks — extend the collector, don't build new plumbing.** `SWUCollectOwnPlayReactions` ("when YOU play a card/unit/event/upgrade" — add a `$cid === 'X'` case in the deployed-unit-observer loop), `SWUCollectOpponentPlayReactions` ("when an OPPONENT plays a card" — but its early `return` was TWI_210-specific; move any cost-condition INSIDE its block so an unconditional observer isn't skipped), `CollectWhenPlayedAsUpgradeTriggers` (field observer "when you play an upgrade on a unit" — check `_SWUCountActiveUnitsWithCardID` and carry the host UID), `SWUCollectLeavePlayReactions` ("when an [enemy/friendly] unit is defeated/leaves play" — add a `$d`-loop case; needs `$d['upgraded']` etc. captured at the defeat-entry sites BEFORE `SWUDiscardHostSubcards`), `SWUCollectCombatHitTriggers` ("this unit deals combat damage to a base/unit" — switch on the attacker CardID gated on `$combatCtx['dealtToBase']`/`['dealtToUnit']`), `_SWUOnUnitDamaged($obj,$amount,$isCombat)` ("a unit is dealt [combat] damage and SURVIVES" — self-observer in its switch, or a `_SWUShdXXXCheckObserve` field observer). The base-attack observer is inline at the `strpos($targetMzID,'Base')` point in ExecuteSWUAttack (next to ASH_160). Control exchange = LAW_170's `SWUTakeControlOfUnit` (twice); modal "an opponent chooses one" = LAW_080 (OPTIONCHOOSE queued for `OtherPlayer`, branch in the `#0` CUSTOM).
- **⚠ TWO subsystem gaps in the reactive flush — interactive decisions don't always drain.** (1) An interactive **YESNO/choose queued in the LEAVE-PLAY flush** (defeat observer) does NOT drain on the defender-defeat/opponent-observer path — mandatory auto-resolving choices work, but a "may" that needs an answer is orphaned. For a benefit-only "may" (e.g. SHD_137 "you may ready this unit") use the **SOR_015 auto-resolve precedent**: resolve it inline as always-yes, but only when there IS a benefit (e.g. only ready an EXHAUSTED unit) so the once/round isn't wasted. (2) ~~A cross-player interactive target-choose over the ENEMY's board does NOT resolve~~ — **THIS WAS A MISDIAGNOSIS (corrected session 70).** It works exactly like TWI_210 (`CunningOpponentPlayedReaction`), which queues an interactive OPTIONCHOOSE→unit-choose over ALL units (both boards) and drains fine via `FlushEntryTriggerBag`. The recipe (SHD_172 Krayt): `SWUCollectOpponentPlayReactions` `AddTrigger($opp, …)` → `DispatchTrigger` → a reaction fn that queues an **intermediate CUSTOM** (`CardID#0`) → that continuation (which `ExecuteStaticMethods` does NOT $playerID-restore) builds the target list under `$playerID=reactor` + queues the MZMAYCHOOSE. ⚠ Test-drive note: a cross-player single reaction needs an extra `AnswerDecision:EffectStack-0` step (the `RESOLVE_NEXT_TRIGGER` orchestration) BEFORE the target answer — cf. TWI_210's arbitrary-answer first step. ⚠⚠ **Real pre-existing engine bug this exposed:** two IDENTICAL reactive triggers (a NON-UNIQUE reactive card, 2 copies) **hang the EffectStack flush** — never hit before because all prior reactive cards were unique. Workaround: add **ONE** trigger carrying a `cost~count` payload and LOOP the effect once per copy (CR-equivalent for identical triggers), instead of N identical `AddTrigger`s (SHD_172). A proper EffectStack duplicate-handling fix is still owed. So: an opponent-turn enemy-target interactive reaction is BUILDABLE — do NOT defer it.
- **Two central-function extensions were needed and are safe (guard tightly, full-regression after):** `_SWUOnUnitDamaged` gained a `bool $isCombat` param (combat call sites pass `true`, the effect-damage site stays `false`) so "when dealt COMBAT damage" observers (SHD_084/250) don't fire on effect damage; defeat-entry arrays gained `'upgraded' => _SWUIsUpgraded($obj)` at all three sites (two combat + `SWUDefeatUnit`) for "when an UPGRADED enemy is defeated" (SHD_137). A "when a player discards from hand" observer must hook **BOTH** `DoDiscardCard` (self-chosen discards, via `MZMove`) **AND** `SWUAddToDiscard` when `$from==='HAND'` (forced discards — `SWUDiscardCards`/`DISCARD_FROM_OWN_HAND` bypass `DoDiscardCard`); they're disjoint so no double-fire, and a once/round guard in the dispatch case dedupes multi-card discards.
- **Once/round "may" reactions: consume the marker on USE (in the reaction handler when the effect resolves), NOT on trigger** — so declining doesn't waste the round's use, and a later qualifying event can re-trigger. The observer's `GlobalEffectCount(...'_USED') <= 0` gate then reflects actual use. (Clear every `SWU_SHDxxx_USED` at RegroupPhaseStart next to the ASH_128/ASH_032 clears.)
- **`DoCaptureUnit($player, $captorMz, $targetMz)` takes the captor as a mzID STRING, not the object** (cf. SHD_124/232 — `SWUFindMzByUID` returns a mzID string; don't pass `GetZoneObject(...)`). **Opponent-play-reaction tests need the TWI_210 turn setup:** `WithActivePlayer:1` + `WithInitiativePlayer:1`, then `P1>Pass` BEFORE `P2>PlayHand:0`, then `P1>AnswerDecision:…`; and remember the played card's aspect penalty for the OPPONENT (an off-aspect card needs printed cost + penalty in `theirResources`, or it silently fails to play and the reaction never fires).

**Use the dictionary's `$nameData` name verbatim** in comments and test filenames — the CardID is the source of truth, the printed name comes from `$nameData`, never from memory or an inherited comment. A wrong name propagates fast and silently: SOR_139 is **Force Choke**, but had been labeled the non-existent "Swift Strike" across its comments, three code files, two test filenames, a doc, and memory. Registry/handler keys are CardID-keyed so a misnomer is only cosmetic — but it misleads every future reader, so get the name right once, here.

**The dictionary is authoritative for stats over any prose doc (e.g. sor-implement.md).** A doc once listed Protector (SOR_057) as +0/+2 while `upgradePowerData`/`upgradeHpData` said +1/+1 — trusting the doc produced two wrong test expectations. SOR_049 Obi-Wan is **4/6** in the dictionary but "3/6" in the prose doc — seeding a POWER expectation from the doc reddened two tests. Always derive expected combat/heal numbers from the array lookups — **for EVERY unit in the test, including the ability's own subject/chosen unit, not just the targets.** It's easy to rigorously look up the targets while eyeballing the "incidental" fixture (the unit being buffed, the leader, the attacker); that incidental unit is exactly where a doc-vs-dictionary stat drift slips a wrong expected number through. (Reminder, see 3c-stats: **combat lethality uses `ObjectCurrentHP`**, so an upgrade's/buff's +HP DOES keep a unit alive in combat; and a **Sentinel unit force-redirects** an attack onto itself rather than rejecting it as a no-op.)

The dictionary uses PHP `$name = array ( ... );` syntax with a **leading-space indent** — so the anchored `/^\$costData /,/^\];/` form matches nothing and returns empty. Match `= array \(` … `^\);` as above. If a section ever comes back empty, first confirm the array headers with `grep -nE "= array \(" …` and slice by line range (`awk "NR>=START && NR<=END"`).

This is critical — power and HP are easy to swap when reading combined grep output. Always use the array-specific lookup. When extracting the bare number, strip the `SET_NNN` digits first (e.g. `grep -oE '=> [0-9]+'`) — a naive `grep -oE '[0-9]+'` also captures the card number (`'SOR_049' => 4` → `049` *and* `4`).

**Leaders are double-sided — read BOTH ability arrays.** A Leader's `textData` holds only the leader-side text (the action ability + the "Epic Action: deploy" line). The deployed **Leader Unit**'s abilities (On Attack, etc.) live in a *separate* array, `deployTextData`. Implementing only the `textData` side silently misses half the card (this bit SOR_017 Han Solo, whose ramp-from-deck On Attack is deploy-side only). The leader's unit-side power/HP share the normal `powerData`/`hpData` arrays.

```bash
awk '/\$deployTextData = array \(/,/^\);/' SWUSim/GeneratedCode/GeneratedCardDictionaries.php | grep "'CARD_ID'"
```

Collect for each card: **name, ability text (`$textData`, plus `$deployTextData` for leaders), type, cost, power, HP, arena, aspects, traits, unique flag**.

**Before deciding a card "needs new infrastructure" (or splitting it out as harder-than-Simple), verify the engine doesn't already support the mechanism.** Twice, cards were over-tiered for missing infra the engine already had: **bases ARE valid `MZCHOOSE` targets** via `myBase-0`/`theirBase-0` (`MZZoneCount`→`GetZone` accepts any zone name — units, bases, resources, hand, deck), and **DQ variables persist** across the request boundary (`StoreVariable` writes the `DecisionQueueVariables` gamestate zone). Grep the actual primitive (`MZZoneCount`, `GetZone`, `GetKeyword_*_Value` which reads granted keyword values via `SWUTurnEffectKeywordValue`, `SWUApplyPhaseBuff`/`Debuff`, the `$turnEffectRegistry` CardID-token convention) before assuming it's absent.

Then for each card identify:
- Trigger type: Epic Action / WhenPlayed / OnAttack / WhenDefeated / passive / etc.
- Effect: what it does (damage, shield, draw, exhaust, discard, etc.)
- Target restriction: "non-leader unit", "friendly", "enemy base", "Vehicle", etc.
- Whether it requires player input (choice = MZCHOOSE; automatic = no choice)
- Dependencies: does this card's test rely on another card in the batch being implemented first?

---

## Step 2 — Survey DSL Capabilities & Write All Tests (RED)

Before writing any tests, check what commands and assertions already exist:

```bash
grep -n "case '" SWUSim/Tests/Framework/SchemaTestRunner.php | grep -v "//"
grep -n "P1LEADER\|P1BASE\|P[12]GROUND\|SHIELDCOUNT\|EPICUSED" SWUSim/Tests/Framework/SchemaTestRunner.php
```

Identify all new DSL commands and assertions the batch will need. List them explicitly — these are what make the tests RED by design.

### ⚠ Clause decomposition — ONE test per clause/branch (do this FIRST)

**Before writing any test, decompose the card text into every INDEPENDENT clause and conditional branch, and enumerate them explicitly.** Then write at least one test per enumerated clause. A card is not "done" until every clause it prints has a passing test that OBSERVES it. This is the #1 source of shipped bugs: a multi-clause card gets *some* clauses implemented + tested and one **silently absent** — invisible to a happy-path test that only exercises the present clause (real examples: LOF_073 Mythosaur — protection clause wired, "friendly leaders gain Mandalorian" clause missing; LOF_261 Constructed Lightsaber — Villainy→Raid 2 and Heroism→Restore 2 wired, the third branch "neutral host → Sentinel" missing).

What counts as a separate clause/branch to enumerate:
- **Each sentence / each trigger** — When Played, When Defeated, On Attack, Action, Epic Action, and every standalone passive sentence is its own clause. A card with "When Played: X. When Defeated: Y." needs a test for X **and** Y (they're often the same handler wired to two triggers — verify BOTH fire).
- **Each `If … / If …` branch** — a card with "If attached unit is Heroism, gains Restore 2. If Villainy, gains Raid 2. If neither, gains Sentinel." is THREE branches → three tests (one host per branch).
- **Each keyword in a granted list** — "gains Ambush, Grit, Sentinel, …" — treat as one test that exercises the *distinct* ones (especially numeric grants like Raid N / Restore N vs boolean keywords).
- **Each half of a multi-part passive** — "Friendly upgraded units can't be exhausted OR returned to hand … AND friendly leaders gain Mandalorian" = protection (2 verbs) + trait grant = separate tests.

**The cross-function grant trap (why branches go missing):** conditional keyword/trait grants live in DIFFERENT engine functions per keyword — Raid in `HasKeyword_Raid`, Restore in the Restore fn, Sentinel in `HasConditionalKeyword_Sentinel`, a granted trait in `TraitContains` (the object-aware trait check; `_SWUUnitHasTrait` was deleted). A multi-branch card is therefore N edits in N different files; it's easy to land N-1 and miss the last. **After implementing (Step 3e verify), grep the CardID and confirm the number of grant hits equals the number of grant branches** — `grep -rn '<CardID>' SWUSim/Custom/` (recursive, so it descends `cards/<set>/`); 2 hits for a 3-branch card is the tell.

**Observability — a GRANT clause is only testable through a CONSUMER that reads it via the object-based path** (`TraitContains($obj,$trait)` for traits, `HasKeyword_X` / the `HASKEYWORD` assertion for keywords — NOT bare-CardID `HasTrait`). For a trait grant, find a card whose behavior depends on the granted trait (e.g. SHD_073 Mandalorian Armor gives a Shield "if attached unit is a Mandalorian" — attach it to a leader that Mythosaur made Mandalorian). **Pick a probe host that exercises the SPECIFIC branch, and avoid a host that already has the keyword/trait PRINTED** (SOR_049 Obi-Wan has Sentinel printed → a Sentinel test on it false-passes regardless of the grant).

**Write all test files before implementing anything.**

### Recurring bug shapes beyond missing clauses (JTL validate-port, 2026-07-23) — decompose the TARGET SET and the OPTIONALITY, not just the clauses
A clause can be present and still wrong. Four shapes cost real bugs this port — enumerate each explicitly when decomposing:
- **"another X unit" with NO "friendly" qualifier → ANY unit, friendly OR enemy.** SWU targeting defaults to "any" unless the text says "friendly"/"enemy". Restricting to friendly is a bug (JTL_088 Phasma "+2/+2 to another First Order unit" targets an ENEMY too; JTL_120 Dorsal Turret "Attach to a Vehicle unit" attaches to an enemy Vehicle; JTL_129 Focus Fire; JTL_078 Direct Hit "non-leader Vehicle"). **Always add a test that the enemy side IS (or a leader/other-arena is NOT) selectable** — build the target list from all four arenas, then filter ONLY by the printed restriction.
- **"Heal/deal UP TO N" and "You may" → support doing LESS and DECLINING.** A mandatory single-target choose (`SWUQueueChooseTarget`, which AUTO-RESOLVES a lone target) is wrong for "you may" / "up to" effects — use `SWUQueueMayChooseTarget` so even one legal target still offers a decline (canChooseNoTargets), and for "up to N" add an amount pick (OPTIONCHOOSE 1..min(N,cap)) so the player can heal/deal fewer than max. (JTL_071 CR90 "heal up to 3" — heal-less + decline; JTL_003 Lando "Play a unit from hand" — soft-pass decline / hidden info.) Tests: a heal-max case, a heal-LESS case, and a DECLINE case.
- **A zero-effect selection must be filtered out.** If choosing a target would do nothing (no friendly Vehicle in that arena for Focus Fire; an undamaged/immune target for some heals), it must be UNSELECTABLE. Add the legality condition to the target filter, and a `SELECTABLENOT:` guard.
- **Restrictions/immunities must apply at SELECTION time, not just resolution.** "This unit can't attack" (JTL_059) has to exclude the unit from event-granted "attack with a unit" pickers (Outflank), not merely no-op at resolution — use `_SWUUnitHardCantAttack` in the picker. Same for any "can't be targeted / can't ready" restriction: enforce it where the candidate list is built.

**Trigger ATTRIBUTION on non-standard damage paths.** A "when this unit deals damage to a base / a unit" trigger must fire on EVERY path that unit deals damage, not just the direct-attack path: Overwhelm spillover to a base is damage-to-a-base (set `combatCtx['dealtToBase']`); divided/split damage must run through the Shield + non-combat-reaction pipeline, not write `Damage` directly (`_SWUApplySplitHits`). And a non-standard attach/play path (`SWUMoveUnitToUpgrade` for a pilot) bypasses the shared `_SWUFinalizeUpgradeAttach` trigger dispatch → host "when a Pilot attaches" reactions silently don't fire (JTL_213 Sidon). When you add a bespoke attach/damage path, route it through the shared collector or explicitly re-fire the observers.

**Test BOTH the On-Attack AND the When-Played/When-Defeated half.** Many multi-trigger cards had only one half covered (Rafa JTL_219, Phasma JTL_088 On-Attack; FO Stormtrooper JTL_132 When-Defeated). A card with two trigger windows needs a section per window even when they share a handler.

### More recurring bug shapes (SEC validate-port, 2026-07-24) — the "do nothing" and "stacking/stale" families
Seven more shapes cost real bugs this port. Enumerate a test for each whenever the card matches:
- **"Name a card, then an opponent reveals their hand …" with an EMPTY opponent hand → skip the whole ability (NO prompt).** A naming/reveal ability that can produce zero effect when the opponent's hand is empty must short-circuit before the NAMECARD prompt (`if (count(GetHand(OtherPlayer($p)))===0) return;`). Bug family: SEC_186 Garindan, SEC_210 Stolen Starpath, SEC_260 Inspector's Shuttle — all raised a pointless prompt. Always add an `OpponentHandEmpty_NoPrompt` section (`P1NODECISION`) for any name-a-card / look-at-hand / reveal-hand ability.
- **"An opponent MAY pay N. If they don't, X" with the opponent UNABLE to afford → skip the prompt, auto-resolve the "don't" branch.** Don't offer a choice the player can't act on. `if (SWUResourceCount($opp,true) < N) { /* do X */ return; }` before queueing the YESNO (SEC_218 Cikatro). Add a `CannotPay_AutoResolve` section (opponent 0 resources).
- **A self-targeting "discard/return from YOUR hand" effect must EXCLUDE the in-flight event.** A played event is `Remove()`d to discard BEFORE its effect runs, but `ZoneSearch("myHand")` STILL returns the removed entry — filter `empty($o->removed)` or the event is selectable / discards itself (SEC_178 Pursue the Lead: self-discard offered the in-flight card + wrongly made a Spy). Add a `SelfDiscard_InFlightNotSelectable` section.
- **A deferred When-Defeated target-choose that reads `$self` via the positional mzID is STALE.** By dispatch time the defeated unit is cleaned up and a survivor shifts into its slot, so `GetZoneObject($mzID)` returns the WRONG unit — which a "give ANOTHER friendly" clause then self-excludes → fizzle (SEC_202 Rebel Propagandist). Fix: guard `($self->CardID ?? '')===<CardID> && empty($self->removed)` before trusting it as self; on defeat, self has left play so every survivor is "another". Add a `WhenDefeatedByCombat_<effect>` section (attacker dies to a bigger blocker) for ANY When-Defeated that references "this unit" / "another".
- **A "+X/+Y for this phase" buff that can trigger MULTIPLE times must STACK.** `SWUApplyPhaseBuff` emits an identical `SWUBUFF-X-Y` string that `AddTurnEffect` DE-DUPES, so repeated applications collapse to one. For a stacking buff (SEC_081 Major Partagaz "when another Official attacks: +2/+2"), emit a unique-per-trigger token — `AddTurnEffect($mz, SWUMakeTurnEffect('SWUBUFF',[X,Y],SWU_DUR_PHASE,'<TAG>_'.$stackIdx))` where `$stackIdx` counts existing `^<TAG>_` tokens on the unit. Add a `BuffStacks` section (two triggers → +2X/+2Y).
- **An upgrade printed "attach to a unit" (no friendly/enemy qualifier) must be attachable to ANY unit.** Default upgrade targeting is friendly-only in SWUSim; a printed-unrestricted upgrade needs its CardID added to the attach-to-any-unit `case` list in `SWUGetUpgradeValidTargets` (GameLogic.php). Bug: SEC_175 Ambition's Reward (+1/+1, no restriction) couldn't attach to an enemy. Confirm the card's printed text carries no friendly/enemy attach restriction, then add an enemy-attach section.
- **"Exhaust N enemy resources" (an EFFECT) is up-to-N, not all-or-nothing.** `SWUExhaustResources` is all-or-nothing (correct only for COST payment). An effect that reads "exhaust 2 enemy resources" must exhaust as many as available up to N — pass the `$partial=true` flag (SEC_235 The Wrong Ride). Add a `FewerThanNReady_ExhaustsAvailable` section.

### More recurring bug shapes (ASH validate-port, 2026-07-25) — leader-sides, attacker-death triggers, token events, cost-flag scope, unpreventable
Nine shapes each cost real bugs across the ASH port (466→934 sections, ~30 engine bugs). Enumerate a test for each whenever the card matches:
- **A LEADER's DEPLOYED (leader-unit) side is a DIFFERENT ability from the front — and is easy to leave unimplemented.** Ezra ASH_013 / Shin ASH_016 / Greef ASH_017 all had the undeployed (front) side wired but NOT the deployed side, which usually **drops the self-exhaust cost** (front pays "exhaust this leader"; deployed is a free field-observer) or carries a once-per-round limit instead. Wire BOTH the front (undeployed) AND the deployed side (a `#1` handler + a `_SWULeaderDeployed(...)` hook beside the `_SWULeaderReadyUndeployed(...)` one — mirror ASH_005 Luke), and add a `Deployed_<effect>` section. The deployed once-per-round rides the leader's NumUses (`SWUHasUseAvailable`/`SWUConsumeUse`), NOT a self-exhaust.
- **A "when a friendly unit's attack ends / on-defeat / deal-excess" trigger whose EFFECT targets OTHER units must fire even when the SOURCE unit dies in that same combat.** The whole family — Shin ASH_016 (leader observer), WhistlingBirds ASH_183 (upgrade AoE), Rukh ASH_036 (own WhenAttackEnds), WipeThemOut ASH_137 (deal-excess) — sits in `SWUCollectCombatHitTriggers` **below** the `if ($attacker===null||removed) return;` attacker-survival gate, so it's skipped on a trade. Fix: (a) capture the marker into `$combatCtx` at combat START (before `SWUExpireTurnEffects(SWU_DUR_ATTACK)`), and (b) place the `AddTrigger` **above** that survival gate (like the Boba LAW_007/252 hooks). Add a `<effect>_FiresWhenAttackerTrades` section (pre-damage the attacker so a small defender trades with it). ⚠ Not everything is fixable this way — WipeThemOut's excess MayChoose still doesn't SURFACE through the combat trigger flush once the attacker is removed (a deeper ordering/index-shift edge — deferred).
- **A TOKEN upgrade/unit event must fire the SAME observers as a real card — and a token CEASES to exist on leaving play (never to hand).** Bugs: a Shield token consumed in combat didn't fire the "friendly upgrade defeated" observer (`SWUConsumeShieldToken` → add `_SWUOnUpgradeDefeated`) so Baylan ASH_039 / Zeb ASH_161 missed it; an Experience token granted by an effect didn't fire Sabine ASH_208's "when 1+ upgrades attach" (`DoGiveExperienceToken` → call the observer; a multi-token giver fires it ONCE via a `$fireObserver=false` param + one explicit call); a created TOKEN unit wasn't buffed by Outcast ASH_041's "when a friendly unit enters play" (add the effect to `_SWUCreateOneToken`, not just the play-reactions path); Jabba ASH_042 returning a token upgrade wrongly put it in HAND (`SWUReturnUpgradeToHand` must short-circuit for token cardTypes). When a card's ability keys off "a unit enters play / an upgrade attaches / an upgrade is defeated", grep the token paths (`_SWUCreateOneToken`, `DoGiveShieldToken`/`DoGiveExperienceToken`, `SWUConsumeShieldToken`) and confirm each fires the observer.
- **A "first/next X you play/do this PHASE" cost-flag must be set on ANY qualifying event, NOT only while controlling the card.** PeliMotto ASH_212 + PitDroid ASH_075 gated the "used" flag on `_SWUControlsCardInPlay(...)`, so a play made BEFORE the card entered didn't count → a later play was wrongly treated as the phase's first. Set the flag unconditionally on the qualifying play (mirror JTL_260 Death Star Plans); the DISCOUNT itself separately requires controlling the card. Also enforce the target restriction: a "on ANOTHER FRIENDLY unit" discount must reject the source-card host AND enemy hosts (check `$host` in the cost delta; best-case at the null-host affordability peek). For an UPGRADE, the flag/charge happens in `_SWUFinalizeUpgradeAttach` (after the host is chosen), NOT in ActivateCard — set the flag there. Add `<X>OnSelf_NoDiscount` + `<X>BeforeCardEntered_SecondPaysFull` sections.
- **A PREVENTION/cap must skip UNPREVENTABLE damage** (indirect `$isIndirect`, or a source whose damage is unpreventable via `_SWUDamageUnpreventable`). AtAttin ASH_070's "prevent all but 4" capped indirect + ASH_196-Underworld combat damage. Thread the attacker object into the base/unit damage call and guard the cap. ⚠ Threading a unit OBJECT where an int-player was expected breaks downstream `intval($damager)` (SOR_175 flag) — normalize `is_object($damager) ? $damager->Controller : $damager` at every int use.
- **A conditional keyword/trait grant that says "the only friendly non-leader unit" (or similar self-referential set) must also require the SUBJECT itself still qualifies.** Shin ASH_049 kept Sentinel after The Darksaber ASH_135 made her a LEADER unit — the condition counted OTHER non-leader units but never re-checked `!IsLeaderUnit($obj)` on herself. Add a `<Grant>_LostWhenBecomesLeaderUnit` section (attach ASH_135 / a leader-pilot).
- **Support LENDS the supported unit's When-Attack-Ends abilities too, not just On-Attack.** The `SUPPORT_GRANT` marker is stripped by `SWUExpireTurnEffects(SWU_DUR_ATTACK)` BEFORE the attack-end collection, so the lent WhenAttackEnds (ASH_101/036/033/223) missed it — capture the grant into `$combatCtx['supportGrant']` before expiry and read it at the attack-end consumers. Add a `Support_LendsAttackEnd<effect>` section.
- **A deck-search with NO valid pick must RETURN the peeked cards, not mill them.** The shared `_topDeckSearchBegin` auto-skips a no-target search, which skipped the finalize → the array_spliced cards were lost (ElzarMann ASH_224). The finalize now has `dontSkipOnPass`. Add a `NoMatch_CardsReturnToDeck` section (assert deck count unchanged).
- **A base-damage cap / "capped to N" and a "prevent all but N" both need `> N`, not `>= N`, and a `DAMAGE:N`-exactly control** (a defender/base at exactly the threshold takes full). Cheap to get wrong; add an `Exactly<N>Unaffected` section.

### More recurring bug shapes (ASH validate-tests re-run, 2026-07-26) — leave-play observers, control-transfer, base-prevention, leader-unit status, reduced-deploy
Five more shapes, each a real engine bug found closing the ASH portable residual (+120 sections):
- **EVERY leave-play path that defeats a unit's upgrades must fire `_SWUOnUpgradeDefeated`, not just combat/ability-defeat/bounce.** CAPTURE was the miss: `DoCaptureUnit` **and** the base-capture `_SWUBaseCaptureUnit` (SEC_195) discarded the captured unit's upgrades via `SWUAddToDiscard` WITHOUT the observer, so ASH_161 Zeb / ASH_039 / ASH_055 didn't react when their host (or Zeb himself) was captured. Pass the captive's controller as `$controller`; the `$hostObj===ASH_161` OR-clause covers Zeb's OWN upgrades as he's captured. When ANY new leave-play/upgrade-defeat primitive is added, grep that it calls `_SWUOnUpgradeDefeated` for each non-token upgrade. Guard: `Zeb…::ZebCaptured_OwnUpgrade_Trigger`.
- **⛔ REVERSED 2026-11-04 — taking control of a unit does NOT transfer its upgrades (CR 27.1.a: they "keep their original controllers"), EXCEPT TOKEN upgrades (CR 2.g: a player controls any token upgrade attached to a unit they control).** The old reading here (transfer every non-pilot upgrade) made P1's Zeb fire for P2's printed upgrade on a stolen unit. `SWUTakeControlOfUnit` now re-assigns Controller + Owner on TOKEN subcards only; printed upgrades and Pilots keep theirs. Guards: `Zeb…::NGORTakeControlThenDefeat_RealUpgrade_StaysEnemy_ZebDoesNotFire` / `…_OriginalControllersZebFires` / `…_TokenUpgrade_BecomesMine_MyZebFires`.
- **A prevention/cap must skip UNPREVENTABLE damage on the BASE path too, not only unit damage.** Extends the AtAttin ASH_070 shape: JTL_074 Close the Shield Gate (`SWU_SHIELD_GATE` in `SWUDealDamageToBase`) prevented even ASH_196-Underworld combat damage to a base. Hoist the `$isIndirect || (is_object($damager) && _SWUDamageUnpreventable($damager))` computation above the shield-gate block and reuse it there (the combat attacker is already threaded). Guard: `Gorian…::BypassesCloseTheShieldGate`.
- **A card that keys off "a leader unit" (defeated / in play / attacked) must read the LIVE object via `IsLeaderUnit(GetZoneObject($d['mzID']))`, NOT the printed `CardType 'Leader'`.** A unit made a leader unit by The Darksaber ASH_135 or a deployed Pilot leader has printed type "Unit". Pellaeon ASH_093's `SWU_LEADER_DEFEATED_PHASE` flag missed those. The live object is intact in the defeat-collection (before upgrade-strip), mirroring the adjacent Jyn Erso live-trait read. Guard: `Pellaeon…::RaidWhenDarksaberLeaderUnitDefeated`. (⚠ DSL: an exact-lethal fixture seat may NOT defeat — pre-damage to ≤1 HP remaining to guarantee it.)
- **A leader with a REDUCED deploy threshold** (Bo-Katan ASH_010 = resources + friendly Mandalorian-unit count ≥ 10; cf. LOF_007 Avar Kriss = resources + Force-uses) needs its OWN `elseif ($cardID===…)` branch in `SWUDeployLeader` — the default branch gates on flat `SWUResourceCount < CardCost`. Guard both a blocked (`Deploy_Blocked_BelowThreshold`) and an allowed-via-the-reducer (`Deploy_Allowed_<Reducer>ReducesThreshold`) case.
- **DEFERRED family to recognize (don't rat-hole):** a "when another friendly unit is defeated" reaction (The Twins ASH_127) firing per-co-defeated-unit needs a TRUE simultaneous-defeat batch — but "defeat all units" (SOR_043) defeats sequentially, so a co-defeated reactor misses some. Fixing = routing board-wipes through one `$leftCards` batch (broad/risky). Also the **pilot-as-upgrade / play-from-deck dispatch family** (Peli ASH_212 first-non-unit waiver, Elzar ASH_224 enters-ready via play-from-deck) and **upgrade friendliness by controller-vs-owner** (Vane/Pegasus on a stolen or enemy host) are CR-nuanced — flag for a ruling, don't silently override a deliberate design comment.

### More recurring bug shapes (JTL re-validation, 2026-08-02) — request boundaries, bespoke paths that skip the ceremony, generated array fields, payment capacity
Seven shapes, each a real engine bug found re-validating an ALREADY-ported set (+23 sections, 7 bugs). The
first two are the highest-yield in the whole list: they are invisible to a green suite.
- **★ State parked in an in-memory global and read AFTER an interactive decision is GONE in production.** Every interactive decision ENDS the request; the answer arrives in a fresh process where non-serialized globals are empty. JTL_094 Luke's pilot-replacement rebuild data lived in `$gReplaceSnapshots`, written when the offer was queued and read when the player answered — so in real games the handler found nothing and **returned silently: Luke was neither rebuilt as a unit nor discarded, he vanished from the game.** HMW_060's `RAMPART_SAVE` had the identical shape. Fix by riding the payload on the CUSTOM decision's own `Param` (serialized with the gamestate, auto-freed with the decision — base64url it, zone fields are space-delimited) or a serialized SWUVar; the `$gPlayGrantedExploit` "restored from the CUSTOM param" comment is the house precedent. **Rule: if a value is written before `AddDecision` and read in the handler behind it, it MUST be serialized.** ⚠ The suite CANNOT see this — it runs one process. Guard every such flow with a `SimulateRequestBoundary` section, and when you add a new transient continuation global, add it to `simulateRequestBoundary()` in `GameTestAdapter.php` or it silently becomes untestable (that omission is exactly why the Luke bug survived).
- **★ A BESPOKE path that moves a card must re-do everything the normal ceremony does — and "bagging" a trigger is not "firing" it.** The relocation helpers (`SWURelocatePilotSubcard`, `SWUMoveUpgradeCrossUnit`, `SWUMoveUnitToUpgrade`) spliced subcards between hosts and fired nothing, so: (a) the moved upgrade's OWN `$onAttachedAbilities` never ran (JTL_036 Iden didn't re-shield her new host) because `CollectOnAttachedTriggers` had exactly ONE call site — `_SWUFinalizeUpgradeAttach` — despite its own doc-comment claiming it fires "for any source"; and (b) `_SWUFireHostPilotAttachReactions` only `AddTrigger`s into the pending bag, which the play ceremony flushes — a bespoke path has no ceremony, so JTL_223 Razor Crest's reaction was queued and **never surfaced**. When you add any move/attach/create primitive, mirror the ceremony: fire host reactions + `CollectOnAttachedTriggers` + **`FlushEntryTriggerBag($hostController)`**. Same shape as the earlier `_SWUCreateOneToken` token-flush note. **A doc-comment claiming "any source" is a claim to VERIFY, not to trust — grep the call sites.**
- **A generated `Add<Zone>` accessor destroys any field type the generator has no branch for.** `zzGameCodeGenerator.php` joins all fields into one space-delimited constructor line and only special-cased `Type == "json"`. `TurnEffects` is `array[string]`, so handing it a real array produced the literal string `"Array"` (+ an `Array to string conversion` warning) and **wiped every TurnEffect on the moved unit** — phase buffs/debuffs, granted keywords, and delayed-effect markers alike (Sneak Attack's regroup-defeat marker vanished, so the unit survived). Fix in the GENERATOR (an `array` branch emitting the same `implode('~')` the zone class parses with) then regenerate — never hand-edit `ZoneAccessors.php`. **An `Array to string conversion` warning is never cosmetic; it is silent data loss.**
- **An affordability gate must count TOTAL payment capacity, not ready resources.** Blue Leader JTL_096 gated its "you may pay 2" on `SWUResourceCount($p, true)`, so a player with 1 ready resource + 1 Credit token — who CAN pay — was never even offered the ability. Use the shared **`SWUTotalPaymentCapacity($player)`** (ready resources + defeatable Credits + SEC_122 Droids) for the offer, and route the payment through `SWUOfferAltPayment` so the player picks the mix. ⚠ ~65 card sites and ~38 shared sites still call `SWUResourceCount`; many are legitimate ("X = your ready resources", opponent comparisons), but any that gate a PAYABLE COST are this bug.
- **A deferred/parked queue drained from exactly ONE place will be missed by every other path.** `SWUFlushDeferredReplacements()` was called only from `SWUAfterAction`, so a defeat resolving inside a NON-ACTIVE player's trigger drain (which runs after that) left the would-be-defeated unit **stranded in play forever** — neither defeated nor replaced. Production drains via `ProcessGoldfishAutomation()` after EVERY gamestate-writing action (`Core/EngineActionRunner.php`), so that is the honest place to flush. When you add a parked bag, enumerate every path that can fill it, not just the happy one.
- **In "Defeat X and do Y to Z", the first clause is NOT conditional on the second being possible.** Lightspeed Assault gated the friendly's defeat on an enemy target existing, so the whole event fizzled; an ability resolves as much of itself as it can, so the friendly dies and nothing else happens (user ruling 2026-08-02). Reserve the gate for an explicit "**If you do,**" rider. Add a `<NoSecondTarget>_FirstClauseStillResolves` section.
- **A "while this unit is DEFENDING/ATTACKING …" aura needs both self- and bystander-negatives.** Gold Leader JTL_054's "-1/-0 to the attacker while defending" must NOT debuff Gold Leader when IT attacks, and must NOT apply when a DIFFERENT friendly unit is the defender. Both were already correct — but neither was tested, and a misleading test NAME hid the omission (only the assertions themselves revealed the cases). Always add `Attacking_NoDebuffOnItself` + `OtherUnitDefending_NoDebuff`.

### More recurring bug shapes (JTL re-validation #2, 2026-08-07) — damage-path attribution, live-arena, offer-vs-branch
One engine bug + eight correct-but-untested axes. These are **coverage-matrix cells**, not card quirks — add them for any card that matches:
- **★ "When this unit deals damage to X" must fire on EVERY damage path it can reach, and once PER path.** JTL_177 Stay on Target's granted "deals damage to a base: draw" was checked only at combat end on `$combatCtx['dealtToBase']` — which covers a direct hit and Overwhelm spill but NOT **indirect**. An attacker damaging the base by both paths in one attack drew once instead of twice. When the text says **damage** (not "combat damage"), enumerate: direct combat · Overwhelm excess · **indirect the unit deals** · ability damage. Indirect never passes through `SWUCombatDamage`, so it needs its own hook — `SWUApplyIndirectAssignment` already threads `$sourceUID` for exactly this (the SEC_012 marker is the precedent). Generalizes the older Overwhelm-attribution note.
- **Live-arena membership, not printed arena.** Any card reading "space unit" / "ground unit" must be tested with a unit that MOVED arenas (JTL_096 Blue Leader is the fixture: printed Space, moves to ground). Applies to target pools (Barrel Roll), count-based cost discounts (AT-DP Occupier), and auras. Seat `WithP{n}GroundArena: JTL_096:1:N` to model the post-move state directly.
- **The actor-negative is a DIFFERENT test from the absence-guard.** "When YOU deploy/play X" needs the case where the **OPPONENT** does it while you control the source — distinct from "you don't control the source at all". Invincible had the latter only.
- **A zone operation must act on the OWNER's zone, not the resolver's.** A deck search/shuffle triggered by you against an opponent's deck must leave YOUR deck untouched — assert your own `DECKCOUNT` + `DECKTOPCARD`. Invisible unless the test seeds a deck for the searcher too (no other Annihilator section did).
- **A name check must be tested with a DIFFERENT printing than the rest of the file uses.** "If you control Boba Fett" spans 8 printings; a CardID-keyed impl passes every section that happens to use the same one.
- **Answering an option proves the BRANCH, never the OFFER.** For any OPTIONCHOOSE/target pool, add one section that leaves the decision pending and asserts the offer itself — `P1OPTIONHAS:`/`P1OPTIONNOT:` for labels, `P1SELECTABLEEXACT:` for targets, `P1DECISIONTOOLTIP:` for a computed amount embedded in the prompt. A stray or missing option passes all the branch tests. ⚠ `SELECTABLEEXACT` joins its targets with **`&`** (`myGroundArena-0&theirGroundArena-0`), the decision Param's own separator — a comma-joined list fails with "expected exactly [a,b], got [a&b]".
- **"First time this unit has attacked this phase" needs a COUNT, not the "has attacked" flag.** `SWU_ATTACKED_<uid>` (`_SWURecordAttackFlags`) is deliberately IDEMPOTENT — it answers "which units attacked", so it reads the same on a unit's first and second attack. `SWU_UNIT_ATTACKED_<uid>` is added once PER attack in `ExecuteSWUAttack` (the Maul double-attack path adds it instead, never as well) and cleared at every phase start, so a count of exactly 1 at On Attack time means "this is the first". It lives on the controller AT THE TIME — sum it over every live seat, or a mid-phase steal makes a second attack read as a first (IC27_106 Kylo Ren, guarded by a Change of Heart steal-after-attacking section).
- **A moved/relocated upgrade must still satisfy its OWN attach restriction at the destination.** U-Wing Lander moving JTL_227 ("attach to a Capital Ship or Transport") must not offer a Fighter. ⚠ When the restriction narrows the pool to one, the pick AUTO-RESOLVES — that is itself the proof: assert the end state + `P1NODECISION` rather than a pending choice.
- **A conditional grant with N positive branches needs MORE THAN ONE negative.** Biggs grants per Fighter/Transport/Speeder; one non-matching host (Capital Ship) doesn't prove the check isn't "is it that one other trait" — add a second (Walker).
- **⚠ DSL: there is no pre-condition `## EXPECT` block.** A second `## EXPECT` placed before `## WHEN` is not evaluated at that point (it merges into the post-state), so a "starting resources" sanity line fails confusingly. Assert only the end state.

### More recurring bug shapes (IC27 build, 2026-08-04) — load-order, generator detection, pre-cleanup collection
Found building a NEW set card-by-card (not a validate-port), so these bite during ORIGINAL implementation:
- **⚠⚠ A per-card file CANNOT register into a registry that is initialized AFTER `cards/_loader.php`.** The loader runs at `GameLogic.php:15`; **`$playCostModifiers = []` is initialized around line 2331**, so a `$playCostModifiers["X"] = …` written in `cards/<set>/X.php` is silently WIPED and the card no-ops. It passes its own RED check and then still fails — there is no error. Put cost-modifier closures in GameLogic beside SHD_182 / LAW_179 / TS26_71 (which all live there for exactly this reason) and leave a pointer comment in the card file. **Before registering into any array from a per-card file, check where that array is initialized relative to line 15.**
- **⚠⚠ The stub generator missed a SPACED multi-trigger header.** `"When Played / On Attack / When Defeated:"` (IC27_024 Thrawn) matched only the LAST window: the detector handled the tight `"When Played/"` but not the spaced form, so two of three triggers dispatched to nothing — a silent in-game no-op with a handler registered. Fixed in `zzCardCodeGenerator.php` (`/When Played\s*\//i`, `/On Attack\s*\//i`). **For any card whose text joins trigger windows with slashes, verify EVERY window has a stub before trusting the dispatch** — and remember `GeneratedAbilityStubs.php` is gitignored, so a hand-patch is local-only and the GENERATOR edit is what ships.
- **~~A When-Defeated target collection runs BEFORE `CleanupRemovedCards`~~ — STALE as of 2026-10-24.** Probed on FOUR defeat paths (combat, a single-target defeat event, NGOR take-control-then-defeat, a simultaneous TWI_173 AoE): the dying source has ALREADY left the arena when its When Defeated builds a pool, so a self-exclusion (the IC27_024 Thrawn idiom) is dead code — its mutation stays green. Don't copy the idiom on faith; instead write an exact-pool section (`P1SELECTABLEEXACT`) with the source seated LAST, which pins the engine invariant and reds if dispatch ever moves before cleanup (IC27_099 Eighth Brother). Thrawn's own exclusion is harmless and was left in place.
- **`P1OnlyActions` hands P2 the CLAIMED initiative**, so after a regroup P2 is the turn player and P1 cannot act until a `P2>Pass` — but P2 needs no pass before the FIRST action of a phase (its auto-pass only fires in response to a P1 action). A round-crossing test that omits it silently drops every action after the regroup.
- **★ A leader's two sides can land on OPPOSITE sides of the COST-vs-EFFECT line — and the same sentence reads differently on each.** IC27_001 Darth Vader is `Action [1 resource, Exhaust, defeat a friendly unit]` on the FRONT (the defeat is inside the brackets ⇒ a cost REQUIREMENT: gate it in `SWULeaderActionAffordable`, the leader must not exhaust without a sacrifice, and there is no decline) but `On Attack: You may defeat another friendly unit. If you do, …` DEPLOYED (an EFFECT: never gated, freely declinable, and the payoff hangs off "If you do"). **SOR_006 Emperor Palpatine is the canonical both-sides template — copy it wholesale for this shape.** Decide the classification per SIDE from the printed punctuation (brackets = cost, "you may … If you do" = effect), not per card. **The two sides can also differ in their TARGET FILTER, which is the easiest asymmetry to flatten by accident** — HMW_003 Doctor Hemlock's front gives a Weakness token to "a unit **without a Weakness token on it**" while its deployed On Attack says only "a unit", so the deployed side may stack a second one. Sharing one filter between the sides (or one helper call) silently makes the deployed side weaker than printed. Write the two sides' target pools independently and add the section that proves they DIFFER (`Deployed_..._StacksOnAlreadyWeakenedUnit`).
- **⚠ FIXTURE TRAP: a card that DRAWS needs a seeded deck, or the draw DAMAGES the base instead.** An empty deck turned "draw a card and heal 2" into base damage going UP, which reads exactly like "the heal is broken" — three sections failed on a fixture omission, not the implementation. Distinct from the documented empty-deck *regroup* penalty: this fires on any draw. Seed `WithP{n}Deck` in every section whose card can draw.
- **⚠ FIXTURE TRAP: CommonSetup's `myResources:N` and an explicit `WithP{n}Resources:` line COMBINE, they do not replace.** An "unaffordable cost" section that sets both silently ends up holding a ready resource, so the action succeeds and the test fails for the wrong reason. Use one or the other.
- **★ On the RED check, every GREEN section needs a STATED REASON.** Absence-guards legitimately pass pre-implementation — but so do two failure modes that look identical: a section whose expected value the unimplemented engine already produces (an assertion of `1` where the correct answer is `2`), and a section whose two halves cancel out (return 3 resources + resource 3 back leaves the COUNT unchanged, so it passes either way). Both shipped into this run's first drafts and were caught only by asking "why is this one green?" per section. If you cannot name the reason, the section is not discriminating — fix it before implementing.

### More recurring bug shapes (LOF validate-port A–D, 2026-08-07) — duration ENDINGS, decline-vs-cannot-pay, two paths for one event
Three engine bugs + the gap shapes that dominated a 35-card tail. The three bugs share ONE root cause worth
internalizing: **the same game event reached through a second code path that skips the ceremony the first
one performs.** Enumerate the paths before writing the card, not after.
- **★★ An alternate way into a zone skips the canonical observer hooks.** `TOPDECKSEARCH_FINALIZE` put its
  picks into hand with a bare `AddHand()`, so a SEARCH-AND-DRAW ("search the top 5 … reveal it, and DRAW
  it") fired NO when-you-draw observers at all — LOF_148 Rey never triggered off SOR_123 Recruit, while a
  plain draw worked. For any "when you draw / when this enters / when this is discarded" card, test the
  card's window through **every** route into that zone (normal draw · search-and-draw · put-into-hand ·
  bounce), not just the common one. **UPDATED 2026-09-11 (SSOT #4):** don't call the observers by hand any
  more — a DRAW goes through a funnel that runs all of it (observers, the `SWU_DREW_PHASE` counter,
  telemetry, undo consent, and the CR 7.6.8 / 7.6.11 trigger timing): `SWUFinishTopDeckSearch` for "search
  … and draw it", `SWUDrawTopCardFront` for "look at the top card … draw it", `_SWUAfterCardsDrawn` for any
  other draw. See the §3c table and "Game-log & SSOT pass (2026-09-11)" below.
- **★★ Two implementations of one event can ORDER their steps differently — and only one is right.** A
  captured unit must not observe the defeat that FREES it. `SWUDefeatUnit` (effect path) collected the
  defeat triggers first and was correct; the COMBAT defender branch called `SWURescueCaptivesOf` before
  `CollectCombatStep3Triggers`, so a released HK-47 LOF_130 was already back on the board and dealt damage
  for the very defeat that freed him. **Whenever a card's behaviour depends on WHO IS IN PLAY at an
  instant, test both the combat-defeat and the effect-defeat path** — they are separate code. Fix shape:
  when a step must run early for one reason (detach before `SWUDiscardHostSubcards`, or the captives get
  discarded as upgrades) and late for another (materialize after the observers), SPLIT it in two rather
  than moving it (`SWUDetachCaptivesOf` + a deferred `DoRescueUnit`).
- **★ A per-instance trigger stored as a BOOLEAN silently caps at one.** "Attacks and defeats a unit" on a
  two-defender attack must fire per defeated defender, but the multi-defender path carried
  `$anyDefDefeated` as a bool. If a condition can be satisfied N times by one event, carry a COUNT
  (`$combatCtx['defendersDefeated']`) and let the ABILITY'S COST decide whether it repeats — a cost that
  can only be paid once (LOF_017's front "exhaust this leader") still fires once, a costless one (its
  deployed side) fires N times. Test both sides; the asymmetry IS the rule.

**Gap shapes that dominated the tail — add these cells for any card that matches:**
- **A "while this unit is in play" aura needs an END test.** Nothing proved BD-1 LOF_191's +1/+0 + Saboteur
  went away when BD-1 died; a permanent one-shot buff passes the only obvious section.
- **"for this attack" / "for this phase" needs an EXPIRY test.** Zuckuss's +4/+0, Chirrut's -2/-0 and
  Corrupted Saber's defender debuff all had the positive but not the ending. For "this attack", assert the
  stat is back to printed AFTER the attack (cheapest form) or that a second attacker takes full damage.
- **DECLINE and CANNOT-PAY are two different branches.** "You may discard a card. If you do, …" needs both
  a refusal WITH a card in hand and an EMPTY HAND; "you may use the Force" needs both a NO with a token
  held (token RETAINED) and no token at all (no prompt). Cards routinely had one and not the other.
- **"another"/"other" self-exclusion**, and the mirror: an unqualified **"a unit" reaches ENEMY units**
  (Last Words' Experience, Medical Frigate's heal target pool excluding only itself).
- **OWNERSHIP vs CONTROL in the same sentence.** "Its OWNER puts it on top of THEIR deck" and "play it from
  YOUR discard pile" both break on a stolen unit: it is a legal *friendly* target but lands in the OWNER's
  zone, so the controller gets nothing. Test with `WithP{n}GroundArenaControlled: CARD:<ownerSeat>`.
- **Control-change decides WHO RESOLVES.** Under JTL_043 No Glory, Only Results the new controller resolves
  the When Defeated — searching THEIR deck, choosing the target, taking the damage. One section per card
  with a control-change-then-defeat is cheap and catches "your"-scoped wording every time.

### More recurring bug shapes (LAW re-validation C/D/E, 2026-08-13) — cross-seat frames, both-seats rules, every-path parity
Thirteen engine bug families in one pass over an already-twice-validated set. The first three are the
highest-yield: each was invisible to a green suite because only the SAME-seat variant was ever tested.
- **★ A frame-relative mzID is only valid in the frame that minted it — re-resolve by UID at the consumer's frame.** Two members in one day: ASH_062's decline path resolved the protected unit under the DEFENDER's frame and handed it to `SWUDealDamageToUnit` (which re-frames to the SOURCE) — cross-player, the deferred ping hit an empty slot and silently vanished, the target's own Shield never popped; LAW_103 Display Piece scanned the OWNER's discard by seat but returned `myDiscard-N`, then MZMoved under the CONTROLLER's frame — a stolen unit was stranded. `AMIDALA_PREVENT_ABILITY` carries the house-pattern fix (re-find by UID under the applier's frame; or my→their translation à la `ENEMY_SOURCED_DEFEAT`). **Test rule: every prevent/defer/return flow gets a CROSS-player variant — the same-seat one proves nothing about frames.**
- **★ Server-side answer validation exists now (`SWUValidateDecisionAnswer`): an out-of-pool answer to an MZCHOOSE/MZMAYCHOOSE is REJECTED** (production: request refused; harness: throws with the pending pool printed). 28 tracked tests had been green only through the old hole — some acting on targets the offer never contained. Never "aim" a continuation at an unoffered mz; and use a deliberate bad answer (`zzz`) as the flow-discovery dump.
- **★ Rules that bind "a player" bind BOTH seats — enforcement at an acting-player-only chokepoint misses opponent-directed effects.** The uniqueness rule (CR 8.19.1.b) ran only for the actor, so LAW_170 Double-Cross handing the OPPONENT a duplicate unique unit was never enforced. When a continuation can run on the non-acting seat, thread the ACTING player through its Param so the post-resolution re-entry resumes the right action-end.
- **First-attack/attacked-this-phase CONSUMERS live at `ExecuteSWUAttack` (the one chokepoint every attack passes through), never `BeginSWUAttack`** — an Ambush or event-driven attack skips declaration entirely (LAW_219's strike-first, LAW_112's heal). The WRITER (`_SWURecordAttackFlags`) was fixed earlier; the READERS were still blind.
- **Every discard path fires `OnCardDiscarded` and stamps `From`.** The self-chosen `DoDiscardCard` path (MZMove) never fired the when-discarded handlers — the mirror-image of the forced-discard-bypasses-Padmé bug — and its entry lacked the `From` field the handlers gate on. And "Discard N… return each X" (JTL_215 BoShek) means the card IS discarded first (triggers + stamps) and then returns; routing straight to hand skips the event. When adding any card-movement primitive, ask "which observers does the normal path fire?" and fire them all.
- **A "for each X done this way" reward gates on the sub-effect SUCCEEDING.** LAW_002 Tobias paid Credit+draw per pick even when defeat-immunity blocked the defeat; `SWUDefeatUnit` returns false — use it. Same as the Tier-B "if they do" control-transfer gate.
- **An "in play" presence check for a card's own observer must count the SOURCE when it is in the current defeat batch** (CR simultaneous-removal): deployed Boba LAW_007 trading died before his own attack-end observer looked for "a friendly LAW_007". The Dengar `$leftCards` pattern; for the attacker case, the attacker object itself (still reachable pre-cleanup) is the witness.
- **"Shares a Trait with X" / "a friendly leader" reads LIVE objects on BOTH sides**: `TraitContains` over the printed-trait union + the grantable specials (Rebel/Underworld/Mandalorian/Jedi/Force/Clone), and "a friendly leader" = the undeployed zone leader PLUS every arena `IsLeaderUnit` (deployed, leader-pilot host, Darksaber host). LAW_152 C-3PO had printed-only traits and zone-leader-only lookup — three distinct wrong answers.
- **Any "upgrade attached to…" collector must accept PILOT subcards** (printed CardType "Unit") — LAW_195's printed-type gate missed pilot-only hosts. The pilot-as-upgrade dispatch family keeps recurring; grep `IsPilot`/Pilot-trait wherever `CardType(...'Upgrade')` filters subcards.
- **An offer built MID-COMBAT goes stale at `CleanupRemovedCards`** — positional mzIDs shift. Queue a CUSTOM builder that constructs the pool at drain time, post-cleanup (SEC_143's `SEC143_OFFER`; same shape as the queued Traitorous revert).
- **Attack-end vs cross-player When-Defeated is an ORDER CHOICE** (ruling 2026-08-13, supersedes the fixed WD-first relay): when both players hold triggered abilities in that window the ACTIVE player picks who resolves first (`You`/`Opponent`); the `Opponent` branch parks the relay ONE BLOCK past the When-Defeated entry so its targeted-damage continuations resolve before survival is re-checked.
- **Fizzle-only optional COSTS are never offered** (ruling 2026-08-13, the "pay 2 after dying on Ambush" family): if the pay's effect can only fizzle, auto-decline with NO prompt; guard with `P{n}NODECISION` + untouched resources. A missing prompt is a bug only when the choice is MATERIAL.
- **Printed text with no "may" is MANDATORY** — an `'may' => true` softening is a real divergence (LAW_057 Benthic, fixed by ruling; the LOF_009 Maul family). When you see one, flag for a ruling rather than encoding the decline in tests.
- **Axis-scan verdict for the build matrix**: even after this exhaustive port, LAW's offer-assertion axis is still 85% missing and request-boundary 100% — ported scenarios only add those cells where the source material asserts them. The build-time matrix remains the only forcing function for offer/reqboundary sections; do not assume a port will backfill them.

### More recurring bug shapes (SOR re-validation, 2026-08-13) — wrong constants, shared-pool membership, alternate-path pricing
Twelve engine bug families in the oldest, most-played set. The unifying lesson: a handler can be
structurally perfect and still wrong in one LITERAL, and every test seeded from the handler (instead of
the printed text) confirms the wrong literal.
- **★ Diff every aspect/trait/count LITERAL in the handler against the printed text, word by word.** SOR_114 Escort Skiff's Ambush gate checked "you control a CUNNING unit" where the card reads "another COMMAND unit" — wrong since the set was built, green the whole time because the fixtures were written FROM the handler. The negative that catches it: seed the WRONG-aspect unit and assert the gate does NOT open.
- **★ An upgrade's attach pool is classified from CARD TEXT into the explicit group lists in `SWUGetUpgradeValidTargets` — never by copying a neighboring entry.** "Attach to a unit" (CR 2.e) = ANY unit including enemy (Snapshot Reflexes SOR_215/SHD_223 + Infiltrator's Skill SOR_166 sat friendly-only for months); other groups: non-leader, non-Vehicle, Vehicle-only. The lists are internally inconsistent, so membership by analogy propagates old holes ("masked-by-old-hole" family). Every new upgrade gets an enemy-attach (or enemy-excluded) section.
- **A SINGULAR zone article is a rules constraint the offer can't express** — "choose up to 4 cards in **a** discard pile" (SOR_252 Restock) legitimately shows both piles in the flat multi-choose, so the CUSTOM handler is the enforcement point: first pick fixes the pile, cross-pile picks are dropped. Generalize: when the UI pool can't encode a dynamic narrowing, enforce it server-side in the handler and TEST the cross-pile answer.
- **An alternate play mode's affordability gate must price the same EFFECTIVE cost as its pay path** — the top-deck Piloting mode gate priced the undiscounted cost, so a discount that made the mode affordable never unlocked it. Thread discounts into the gate (`SWUGetPilotValidTargets(..., $discount)`), and test "affordable only WITH the discount".
- **Take-control effects must refuse LEADER units, checked LIVE** — SOR_122 Traitorous took control of (and on expiry DEFEATED) a piloted leader unit. `SWUControlsLeaderUnit` now live-scans arenas with `IsLeaderUnit` (the Deployed flag alone misses pilot-leader and Darksaber hosts). Any "take control of a unit" pool needs a leader-unit-excluded section with the leader made a unit via a PILOT, not just deploy.
- **A damage observer hooked into combat is not hooked into ABILITY damage** — deployed Cassian SOR_013 never fired on non-combat base damage. Enumerate the paths (combat, Overwhelm, ability, indirect) for every "when X takes damage" trigger — the JTL_177 lesson, still recurring.
- **`AddTrigger` outside the entry/attack ceremony needs an explicit `FlushTriggerBag`** — the ceremony flushes for you; a trigger bagged from inside another handler's resolution (Cassian's non-combat path, Ambush granted to a CREATED token) sits in the bag forever with no error. If you bag it yourself, flush it yourself.
- **A "count units that left" supplement must include the WHOLE defeat batch** — SOR_036 Gideon Hask (and SEC_051 Bo-Katan) missed experience for same-batch defeats; the `$leftCards` batch supplement is the pattern.
- **Token rulings now settled (2026-08-13), build to them:** bounce/capture of a token is CEASE, not defeat (`_SWUCeaseTokenUnit`: no When-Defeated, leave-play reactions fire as non-defeat, CR 9.3 upgrade defeats still fire, and it still "counts as returned to hand" for cards that care); a Vehicle token CREATED under an Ambush-granting aura (Wedge SOR_100) DOES get the Ambush offer.
- **A dead attacker's queued combat damage must re-validate the attacker by UID** — the handler re-resolved positionally and a BYSTANDER dealt the damage. Fixed in the core path; the section shape (attacker dies to the defender's first strike/trade, assert no bystander damage) is cheap insurance on any new combat-adjacent card.
- **"When you play an event" observers are a SNAPSHOT taken before the event's effects** (SOR_182 Bossk, fixed 2026-08-14): a unit the event itself seats must not observe its own arrival. The event branch captures `$evtObserverUIDs` pre-dispatch and the block-5 collector filters against it — thread the allowlist if you add a new event-play reaction path.
- **The CR 17.c pilot-as-upgrade sweep is DONE (2026-08-14)**: in `SWUCollectOwnPlayReactions`, "play a unit" observers read `$isUnitPlay`, "play an upgrade" observers `$isUpgradePlay`, and "non-unit card" counts a pilot-as-upgrade as non-unit. New observers must pick from those three, never the raw CardType.
- **Axis confirmation:** SOR's port moved offer-assertion missing 100%→55% and control 100%→82%, but request-boundary stayed 98% — second set confirming a port only backfills axes the source material asserts. Request-boundary sections exist only if built at implementation time.

### ★★ The request-boundary cell, and the bug class it exists to catch (SOR pass 3, 2026-08-14)
SOR's request-boundary axis went **98% missing → 0%** in one deliberate sweep of 40 cards, after four
prior passes had left it untouched. The sweep itself found no card bugs — but building the tooling for
it found a **live production bug that had eaten deck cards on every scry since the mechanic shipped**.
That is the shape of this cell: the sections are cheap insurance, and the *act of taking the boundary
seriously* is what surfaces the defect.
- **★ The cheapest correct way to write the cell: copy the card's happy-path section verbatim, rename it, and insert ONE `- P1>SimulateRequestBoundary` line immediately before the answer to the interactive decision.** Same GIVEN, same answers, same EXPECT. Two minutes per card. Pick the section that carries the most state across the decision (a "this phase / for this attack" duration, a counted amount, a target chosen now and used later, a multi-step chain).
- **A card with NO interactive decision still crosses request boundaries — do not write it off as N/A.** Production ends a request at every player ACTION too, so state written by one action and read by the next crosses a fresh process: a phase-scoped discount charge, a granted keyword, an "entered this round" flag, a played-this-phase counter, a "bases can't be healed this phase" lock. Put the boundary between the two actions. 8 of SOR's 40 were this shape.
- **★ Nothing may HOLD GAME OBJECTS in memory across an interactive decision — not just scalars.** `DoScry` spliced the peeked cards OUT of the deck into `$gScryState` and rebuilt from it at finalize; across the real boundary that global was empty, the finalize dereferenced null, and the cards were **destroyed** (deck 2 → 0 per Inferno Four, 1 per R2-D2). The correct pattern was already twenty lines below it in `REVEALARRANGE_FINALIZE`: **leave the objects exactly where they are and let the FINALIZE handler do the whole mutation**, carrying only a count in the CUSTOM param. Any "peek / reveal / stage / set aside then let the player choose" ability must be built this way. (Also fix duplicates while you are there: map CardID → LIST, not last-wins, and put anything the answer omits back rather than dropping it.)
- **Before trusting ANY boundary guard, confirm the simulator wipes the global your card actually uses.** `GameTestAdapter::simulateRequestBoundary` reset 6 of ~20 transient globals, so guards on cards using the other 14 passed vacuously. The oracle is `GamestateParser.php`: only `$gPendingTriggers`/`$gTriggerDepth` appear there (and it resets both on parse) — everything else in the transient-global block of `GameLogic.php` is in-memory only and MUST be in the reset list. Adding a new transient global without adding it there makes its whole bug class untestable.
- **A boundary is only real if a decision is actually pending** — a lone legal target auto-resolves and there is nothing to interrupt. Seat a second legal target, then prove the prompt exists with a throwaway out-of-pool answer (`zzz`), which throws and prints the pending decision's type, pool and tooltip.
- **Run BOTH runners at the end of a boundary-heavy pass.** The CLI runner and the `zzRegressionSWUSim.php` endpoint had silently diverged (67 endpoint-only failures) because the scratch dir was scoped by `getmyuid()` — the *script owner's* uid, a property of the file, not of the process. Fixed to `posix_geteuid()`. The divergence grows with every boundary section added, and only the endpoint shows it.

### The control-change cell — which cards it actually applies to (JTL Phase C, 2026-08-14)

The axis regex flags any card whose text says "your hand / your deck / your discard / your base / your
resources", but only some of those are REACHABLE. Triage before writing, and record the N/A reason:

- **Shape A — the ability's controller changes.** A UNIT with an ability that fires while in play (On
  Attack, completes-an-attack, an Action, a constant). Steal it and fire the ability: every "your X" must
  mean the NEW controller's X. ⚠ Use a steal that leaves the unit ALIVE — **SOR_224 Change of Heart** or
  **JTL_235 Commandeer**. `JTL_043` No Glory, Only Results is "take control of a non-leader unit, **then
  defeat it**" (IMMEDIATE), so it can only exercise When-Defeated abilities under a new controller.
- **Shape B — owner vs controller on a ZONE.** A stolen unit that leaves play goes to its **OWNER's**
  zone. So a thief's "play a Vehicle unit from **your** discard pile" must NOT see the enemy-owned unit
  it just stole and killed. JTL_043 is the right vehicle here — the immediate defeat is the point.
- **Genuinely N/A, and say why:** a LEADER (untargetable — every take-control effect reads "non-leader
  unit", and `IsLeaderUnit()` strips `Unit`/`Token Unit` so leader-PILOT hosts are excluded too), a BASE
  (one owner), an EVENT (fixed caster, ownership-scoped zones), or a unit whose only seat-relative text
  is a **When Played** ability — that does not re-fire when control changes later.
- **★ A leader that cannot be stolen can still have a control-change scenario** — via a stolen unit its
  ability INTERACTS with. Han Solo's "attack with a unit … reveal from your deck" proves the attacker
  offer is control-based and "your deck" is the leader controller's; Lando's "if you control a ground
  unit and a space unit" is satisfied by a stolen space unit the controller does not own. Do not write
  a leader off just because the leader itself is untakeable.
- **★ Assert BOTH seats.** "The thief's deck lost a card" is half a test; add "the owner's deck did not".
  The pair is what separates a correct implementation from a fixture that happened to pick the right
  seat. Best shape seen: seed the two decks so the readings differ in the OUTPUT (a decoy that would
  raise a prompt on a wrong read, or a cost that changes the damage by 1).

### More recurring bug shapes (JTL axis pass, 2026-08-14) — the in-flight event, silent fixture drops, and unvalidated pools

- **★ An event is ALREADY IN ITS OWNER'S DISCARD while its own When Played resolves — and it is NOT flagged `removed` there.** `ActivateCard` appends the event via `SWUAddToDiscard` *before* dispatching the ability. So any card reading "another card in a discard pile" must exclude itself explicitly: JTL_205 Commence Patrol offered itself, and answering it put Commence Patrol on the bottom of its own owner's deck AND still created the X-Wing — a free 2/2 out of thin air. ⚠ This is the same in-flight-event family as SEC_178 Pursue the Lead and SEC_232 Kreia's Whispers, **but the usual defence does not work**: those sit in HAND flagged `removed`, so an `empty($o->removed)` filter catches them; the discard copy is a LIVE entry and sails straight through. Exclude the **last live entry** if it is this card, never every copy by name — a second copy already in the pile is a different card and is a legal target (guard both directions).
- **★ An unknown `CommonSetup` key is SILENTLY DROPPED — a typo'd seed is invisible.** `myDiscardCardIds` is not a key (the only discard keys are `discardCardIds` for self and `theirDiscardCardIds`); the parser's exact-match switch ignores anything else. A section using it seeded nothing, so its only discard entry was the in-flight event — and it sat green for months **asserting the bug above**. When a section's premise depends on a seeded zone, assert the seed itself (a count or a CARDID) in the same section, so a dropped key fails loudly instead of quietly changing what you are testing.
- **Multi-select answers are now pool-validated** (`MZMULTICHOOSE`, 2026-08-14) — an out-of-pool pick throws, as it already did for `MZCHOOSE`/`MZMAYCHOOSE`. Before that, a multi-select could "choose" cards the offer never contained, which is how SOR_245 Medal Ceremony's resolution-only section passed vacuously. ⚠ `DONE` is the multi-select TERMINATOR ("finished picking"), not an mzID — it is exempt, like `PASS`/`-`.
- **An offer assertion is only worth writing if the board makes the pool DISCRIMINATE.** Seed at least one target that belongs and one that must be excluded by the card's printed restriction (wrong arena, wrong controller, wrong trait, too expensive, already upgraded, leader vs non-leader). A pool of "everything on the board" proves nothing. The sharpest guards from this pass each excluded something a lazier board would have admitted — a power-2 DEPLOYED LEADER that passes a "power 2 or less" gate and is caught only by the non-leader clause; an undamaged 4/7 excluded on REMAINING HP while a damaged 6/9 is included.

### More recurring bug shapes (SOR pass 3, 2026-08-14) — timing windows, frames, and "unattached" ≠ "defeated"
- **A keyword with two halves can have them in two different WINDOWS — check each against the CR separately.** Saboteur's ignore-Sentinel half is a CR 3.2 restriction check; its defeat-the-defender's-Shields half is a CR 3.3 Begin-attack trigger, alongside Restore. The shield half sat in the damage step, so an attacker that died during its own Begin-attack resolution left the Shields standing. Build any "when this unit attacks" effect in the Begin-attack window, and test it with an attacker that DIES before damage.
- **A new attack/combat entry point must re-do the whole Begin-attack ceremony.** The Maul two-defender path never routes through `ExecuteSWUAttack`, so it had no shield-defeat at all — a granted Saboteur there did nothing. Same family as the Ambush-skips-BeginSWUAttack flag bug.
- **★ A helper handed mzIDs minted for ANOTHER seat must resolve them in THAT seat's frame.** `SWUGetUpgradeValidTargets($dctrl,…)` returns `$dctrl`-relative mzIDs; `_SWUUpgradeCanAttachTo` resolved them under the caller's frame, every UID comparison missed, and it answered "no legal host" for every enemy-controlled destination — silently emptying the move-upgrade pool. When a function takes a player param AND returns mzIDs, the caller owes it a matching `$playerID`.
- **★ "Becomes unattached" is NOT "is defeated" — wire every separation route.** SOR_122 Traitorous / JTL_083's control-revert lived only in the `SWUDefeatUpgrade` chokepoint, so MOVING the upgrade to a new host left the old host permanently stolen. Extract the observer and call it from the move path too. Ask of any detach-triggered ability: defeat, move, bounce, host leaves play, host captured — which of those does my code actually see?
- **★ Anything that can deal LETHAL damage needs a "the game ended mid-effect" section — the rest of the effect must NOT resolve.** Recording the winner is not the same as stopping the game, and the difference can change the RESULT: LAW_208 Collateral Damage defeats K-2SO SOR_145 with its first hit and wins with its second, and the parked When Defeated then offered the loser "deal 3 damage to that player's base" — into a winner's base at 27/30, turning a clean win into a mutual loss. Same shape without any trigger: SOR_152 left its reveal/arrange prompt up on a decided game. `AddDecision` is now suppressed once `SWUGetGameWinner() !== 0`, so build to that — and assert `P1WIN` **with `P1NODECISION` + `P2NODECISION`**, plus a boundary partner one damage short where the deferred work DOES resolve. A `P1WIN` assertion alone passes while the game keeps playing itself.
- **★ When several guards would each "fix" a bug, measure which one is load-bearing and ship only that.** Three candidate fixes here: clearing the decision queues (did **nothing** — the offending work is queued AFTER the win, as the winning effect unwinds), guarding the trigger paths (fixed one repro, not the other), and the queueing predicate (fixed both, and made the trigger guards redundant). Disable each candidate in turn against the repros before shipping. Unverified "belt and braces" code in a game-over path is exactly what nobody dares touch later.
- **★★ MZCHOOSE now MEANS mandatory — pick the offer type from the printed text, every time (2026-08-14).** `SWUValidateDecisionAnswer` used to accept `PASS`/`-`/`''` for ANY decision type before it looked at the type, so a mandatory choose could be walked away from and an optional effect typed `MZCHOOSE` still "worked". Both are gone. The rule now: printed **"you may" / "up to N" / "any number of"** → `SWUQueueMayChooseTarget`, or `SWUQueueChooseTarget(..., may: true)` / the `'declinable' => true` option on `SWUOfferDiscountPlay`/`SWUOfferUnitTarget` when you want MZMAYCHOOSE but keep the single-target auto-resolve. Anything else stays `MZCHOOSE` and the player is committed. **USER RULING (Fleet Lieutenant SOR_240): you may pass on an "attack with a unit" offer, but once you have CHOSEN THE ATTACKER you must choose the target** — the two stages have different optionality, so type them separately. The whole-set audit found exactly one mis-typing (LOF_206 Babu Frik trapped a player who had already paid its exhaust cost), and 6 false positives that all had the same shape: a mandatory first stage plus an optional "Then, you may attack with another" second stage. Read which STAGE the "may" attaches to.
- **★★ "PLAY A UNIT/CARD FROM YOUR HAND" IS **ALWAYS** DECLINABLE — `SWUQueueMayChooseTarget`, even with no printed "you may" (USER RULING, 2026-08-15).** The hand is a **HIDDEN ZONE**: a player can never be forced to reveal that they were holding a playable card, so the offer must always carry a decline. This OVERRIDES the "read the printed text" rule above for this one family — Timely Intervention SHD_129 and Fennec Shand SHD_016 both read "Play a unit from your hand" with no "may" and are still declinable. It applies to a card played from hand by ANY effect: an event, a leader/unit Action, an Epic Action, or a When Played. It does NOT extend to public zones — "play a unit from your DISCARD" or "from your RESOURCES" reveals nothing hidden, so type those from the printed text as normal.
  ⚠ **Declining does NOT refund the cost.** The event still resolves to the discard and its resource is spent; an Action still pays its `[N resource, Exhaust]`. The cost buys the ABILITY, not the effect resolving — write that into the decline section's assertions (`P1LEADER:EXHAUSTED`, resources down) or it will be "fixed" the wrong way later.
  ⚠ Converting a card here **changes the answer count**: a single-target mandatory `MZCHOOSE` auto-resolves, an `MZMAYCHOOSE` always prompts. Every existing single-target section of that card then needs an explicit pick inserted. (Cost 6 section edits across two cards when the ruling landed.)
  The family is ~47 cards and was found **inconsistent** — see the SHD worklist for the audit and the list still to convert.
- **★ An optional offer must NOT auto-resolve a lone target.** `SWUQueueChooseTarget` short-circuits a single target through `PASSPARAMETER`, which is right for a mandatory effect (there is no decision to make) and wrong for an optional one — it silently resolves the thing the player was entitled to decline, and it makes a card's optionality depend on the board: declinable with two legal targets, forced with one. Passing `may: true` (or `'may' => true` to the shared offer helpers) now skips the shortcut. When you build an optional effect, write the **decline-with-exactly-one-legal-target** section; it was unreachable across ~11 cards until 2026-08-14 and every one of them then gained a real branch. ⚠ A card with a MANDATORY step and an OPTIONAL step only changes on the optional one — LOF_125's stale answer for its still-auto-resolving first step started landing on its second step's new prompt.
- **★★ "Up to N" — USER RULING (2026-08-14): the TARGET choice is MANDATORY and the soft pass is an AMOUNT of ZERO.** Never make the target declinable to express "the player wants no effect"; offer the amount, always including 0. The same wording had produced four different shapes across the set — a `NUMBERCHOOSE 0|5` (right), a declinable target (wrong lever), an amount choice that SKIPPED itself when only 1 point was healable so the effect was *forced* on the player, and no amount choice at all. All four are now: mandatory `MZCHOOSE` target + `Heal0..HealN`. Watch for an unconditional rider — TS26_47 Take Cover's Shield is given regardless, which makes Heal0 a genuine play (keep the damage, take the token), so the rider must not be gated on the amount.
- **⚠ A MANDATORY single-target choose STILL auto-resolves — so flipping an offer's optionality changes the ANSWER COUNT in both directions.** Making Satine's target mandatory again made its lone damaged unit auto-resolve, so the unit answer added hours earlier became spare, was eaten by the amount OPTIONCHOOSE, and that took an unrecognised value and silently resolved as Heal1 where the test asserted Heal2 — a wrong-value pass, not an error. Whenever you change `may`/mandatory on an offer, re-count prompts against answers in every section of that card.
- **"Any number of X" is a 0..N PICK, not "all of them".** LOF_205 Force Speed returned every non-unique upgrade with no offer, so neither "none" nor a subset existed. Stage the candidates into TempZone and raise `MZMULTICHOOSE "0|N|…"` (ASH_199 There Is No Conflict is the canonical in-repo implementation) — and carry the host/defender across the decision by **UniqueID**, since the answer arrives in a later request and the arena can reindex.
- **⚠ A `-` answer with no earlier answer to consume is how a section goes spuriously green.** `ForceSpeed::ReturnZeroUpgrades_AnyNumberIncludesNone` meant to decline an upgrade-return; with no attack-target answer before it, the `-` landed on the ATTACK TARGET choose and abandoned the attack — and an attack that never happens also returns no upgrades, so both assertions held for the wrong reason. It also hid a real gap (the card's "return any number" is implemented as "return ALL", with no offer). Count prompts against answers, and make a decline section assert something the abandoned-flow CANNOT produce (here: the attack's damage).
- **Fixture facts:** `WithP{n}GroundArenaControlled:` units sort AFTER every plain `WithP{n}GroundArena:` unit (same rule as a deployed leader) — a wrong upgrade index produces a convincing fake bug. **But a unit PLAYED during the WHEN is appended after both**, so a board of one seeded + one controlled + one played unit indexes seeded / controlled / played. ⚠ **When a section's whole premise is WHICH participant acted, a wrong index does not fail — it passes while testing nothing.** HMW_035's take-control section answered with the newly played unit instead of the stolen one and every behavioural assertion still held (the enemy died, the base took 0, the Shield landed). Anchor such a section with an IDENTITY-bearing pair at the acting index — `…UNIT:<i>:CARDID:<id>` **and** `…UNIT:<i>:DAMAGE:<n>` — so the participant, not just the outcome, is pinned. The positive keyword assertion is `HASKEYWORD:` (`KEYWORD:` is not an assertion name). Hand mzIDs are positionally STABLE across sequential picks — after `myHand-0` is discarded the next offer is still `myHand-1..3`.

### More recurring bug shapes (HMW validate-port, 2026-09-07) — the ONCE-EACH-ROUND decline family, entry-wide rules, and offers minted pre-cleanup

Five engine bugs, one family, plus a set of fixture traps that each produced a convincing phantom bug.

- **★★★ "USE THIS ABILITY ONLY ONCE EACH ROUND" IS SPENT BY *USING* IT — A DECLINE SPENDS NOTHING.**
  USER RULING 2026-09-07. For a **triggered "you may" whose entire effect is the optional part**,
  declining never used the ability: nothing was given, no state changed, so a later qualifying trigger
  the same round must still offer. Consume the budget **in the continuation, on the accepted answer**,
  never at collect/offer time.
  - The contrast that defines the boundary: an **ACTION** (ASH_230 Improvised Identity) already charged
    an activation, so refusing a sub-choice inside it cannot refund the action — those keep charging up
    front. Same for an auto-resolving "always-yes" reaction with no decline branch (SHD_137 Punishing
    One), which correctly consumes only when there IS a benefit.
  - Five cards were charging at collect time and are fixed: HMW_062 Nuvo Vindi, ASH_047 Gar Saxon,
    SEC_002 Jabba (deployed), SOR_115 Agent Kallus, SOR_013 Cassian (deployed, TWO arm sites).
  - ⚠ **When you sweep this family, scan `deployTextData` as well as `textData`.** Reading card text
    alone found 17 cards; adding the deployed side found **27**, and the extra ten were most of the
    family (Bossk, Cad Bane, Thrawn, Enfys Nest, Cassian, Jabba, Shin Hati). Most once-per-round
    reactions live on a leader's deployed side.
  - ⚠ **A PER-UNIT budget must thread its UniqueID through the trigger param.** Kallus's limit is
    `NumUses` on the unit, not a player flag; moving the charge into the continuation means the
    continuation has to be told WHICH copy owes it, or with two copies one draws twice and the other
    never.
  - The guard is always the same pair: `OncePerRound` (used → the second is blocked) and
    `DECLINING_DoesNotSpendTheRound` (declined → the second still offers). Neither alone is coverage.
- **★★ AN "ENTER PLAY" RULE IS ENTRY-WIDE — WALK EVERY ROUTE, NOT JUST THE PLAY.** HMW_234 Ritual
  Dragon's "friendly units enter play ready" had three sections, all reaching the arena by PLAYING from
  hand. A **created token** never passes through the play ceremony at all, and a **rescued** captive is a
  third path that reads nothing like "entering play". Any rule phrased "enters play" needs one section
  per route: played · token-created · rescued · returned/relocated.
- **★★ AN OFFER POOL IS MINTED *BEFORE* CLEANUP, SO A DEATH IN THE SAME EVENT SHIFTS ITS mzIDs.** If the
  unit whose damage triggered the offer also DEFEATED something, the survivor is still at its
  pre-compaction index in the pool and has slid down by the time the continuation resolves — the answer
  then lands on nothing and the ability silently does nothing. Either re-resolve by UniqueID in the
  continuation, or build the fixture so nothing dies before the answer. (Found on SEC_002 Jabba; the
  fix there is NOT landed — see the worklist.)
- **★ FIXTURE TRAPS THAT EACH FAKED AN ENGINE BUG IN THIS PORT** — check these before writing engine code:
  - **A cross-player reaction needs `P{n}>Drain`.** An offer that lands on the NON-acting player's queue
    is not drained inside the acting player's action; without the drain the answer has nothing to land
    on and the section reads exactly like "the trigger never fired".
  - **A SENTINEL defender forces every attack onto itself.** Seating one silently turns the combat under
    test into a different combat, and the resulting wrong-amount offer looks like the rule not working.
  - **`theirLeaderDeployedPilot:true` attaches to the FIRST friendly unit (ground index 0)**, not the
    host you had in mind. Seat the intended host there.
  - **A one-target offer AUTO-RESOLVES**, so `SELECTABLEEXACT` reports "no pending decision" and proves
    nothing about the exclusion under test. Seed two legal targets.
- **★ AN OUTCOME ASSERTION IS NOT AN OFFER ASSERTION.** Repeatedly in this port a card's pool was
  "covered" by answering it and checking the result — which passes unchanged if the pool wrongly
  CONTAINS an extra card, because the engine happened to pick the right one (or the pool auto-resolved).
  If the clause names an exclusion ("a non-Vehicle unit", "an ENEMY unit", "even if it's exhausted"),
  one section must leave the choose pending and read `SELECTABLEEXACT` on a board holding both the
  legal and the illegal bodies.
- **★ A `COVERAGE:` N/A must be STRUCTURAL, and that distinction is what lets an axis honestly read 0%.**
  "N/A — a continuous keyword grant, nothing is selected anywhere on the card" survives any rewrite;
  "N/A — only one legal target here" is falsified by the next fixture change. Eighteen ledger entries
  were written or verified across this port, and they are what turned an axis scan from a heuristic into
  an exact query.

### More recurring bug shapes (HMW sixteenth preview wave, 2026-09-07) — DURATION and DECLINE cells that cannot fail, and a silently-dropped `amount`

Four cards. Every lesson here is a section that LOOKED like it covered a cell and provably did not —
each was caught by a green mutation, none by reading.

- **★★ A DURATION TEST THAT CROSSES A ROUND BOUNDARY CANNOT TELL `SWU_DUR_ATTACK` FROM
  `SWU_DUR_PHASE`.** Both expire there, so "attack once, cross the regroup, attack again" is green
  under either. Mutating HMW_001 Asajj Ventress's marker from ATTACK to PHASE left that section
  passing. **The discriminating shape is a SECOND ATTACK IN THE SAME PHASE** — ready the attacker
  mid-phase (SHD_182 Bravado "Ready a unit" is the cheap way) and assert the effect is gone. Write
  that one whenever a card says "for this attack"; the round-crossing version is a weaker duplicate.
- **★★ A DECLINE BRANCH WHOSE ONLY RIDER IS ATTACK-DURATION POWER IS INVISIBLE ON A SMALL DEFENDER.**
  The buff has already expired by the time any `POWER:` assertion is read, and without Overwhelm the
  excess over the defender is discarded — so "declined" and "applied anyway" produce an identical
  board. HMW_041 Keeper of Skara Nal's obvious decline section (vs a 2/2) passed a mutation that
  applied its +15/+0 on a refusal. **The decline needs a defender with MORE HP than the unit's printed
  power**, so the damage dealt reads the power back. Same trap for any "if you do, this unit gets
  +X/+0 for this attack" card — the whole ASH_172 Razor Crest family.
- **★ `SWUOfferUnitTarget`'s `'amount'` is SILENTLY DROPPED for any continuation not in its
  `$amountTaking` list** (`GIVE_WEAKNESS` is not in it; `GIVE_EXPERIENCE`/`GIVE_ADVANTAGE`/
  `DEAL_*`/`HEAL_TARGET` are). `'amount' => 2` there gives ONE token and every `UPGRADECOUNT`/stat
  assertion on a normal body still reads plausibly. Put the count IN THE CONTINUATION STRING
  (`'GIVE_WEAKNESS|2'`) — an explicit pipe passes through untouched — and prove the count with a body
  that DIES at N and survives at N-1 (a vanilla 2/2 for two -1/-1 tokens), never with a count assertion.
- **★ A GENERATED public entry point still has a hand-written seam.** `GetKeyword_Raid_Value` /
  `GetKeyword_Restore_Value` are generated and must not be edited, but they add
  `GetConditionalKeyword_*_Value`, which is hand-written — so a card that has to change a FINAL keyword
  value contributes an additive delta there (`other - this` turns the value into the other keyword's)
  and reaches all seven consumers at once instead of patching each call site. A helper that reads both
  keywords to compute one of them needs a `static $busy` latch, and the latch is not defensive: it is
  what makes the inner reads UNSWAPPED, which is the value the delta must be computed against.
- **★ "Has or GAINS" needs NO code when the underlying value is already recomputed live** — but it
  forbids a snapshot taken at declaration, which is the obvious implementation and misses exactly the
  case those two words exist to cover. Cover the "gains" half with an AURA-granted instance, not a
  printed one.
- **A leader's front and deployed Actions can differ on CR 6.4.587.c.** A front `Action [Exhaust]` has a
  state-changing cost, so it stays usable with no legal target and fizzles; a deployed `Action:` with
  NO cost must be gated out of the offer entirely (`SWUUnitActionAffordable`). Same card, opposite
  answers — HMW_009 Chewbacca and HMW_001 Asajj Ventress both split this way.
- **Process:** a `php -l` that reports a syntax error immediately after a scripted write is usually the
  BIND-MOUNT FLUSH RACE, not your edit — three mutation probes were wrongly written off as broken
  before a retry loop on the lint made all three apply cleanly. Retry before believing it.
- **Fixture:** `WithP{n}GlobalEffect` used to be a single-value key while `GlobalEffectCount` is a
  COUNT, so a second line silently overwrote the first and left the seat on 1 — indistinguishable from
  the card ignoring its own threshold. It is now a multi-key (repeat the line, or `[X X]`). Whenever a
  fixture seeds a counter, assert the seed.

### More recurring bug shapes (HMW ninth–eleventh preview waves, 2026-08-26) — fixtures that trip the WRONG gate, and re-entrant funnels

Eight cards, and the two highest-yield lessons are both about a test that LOOKS right and cannot fail.

- **★★ WHEN A CARD HAS TWO INDEPENDENT GATES, A FIXTURE THAT TRIPS BOTH TESTS NEITHER. Choose the
  fixture that sits exactly on the boundary of the OTHER gate.** This bit twice in one run, on
  unrelated mechanics, and both times a green mutation was the only thing that caught it:
  - HMW_265 Twi'lek Kalikori — "any number of Twi'lek **units** with combined cost 5 or less". The
    type-conjunct section used HMW_013 (a Twi'lek **Leader**), which costs 6 — so the COMBINED-COST
    budget already refused it and deleting `CardType === 'Unit'` left the section GREEN. The corpus has
    exactly three Twi'lek non-units, all leaders, at costs 6/6/**5**; only LAW_009 at 5 sits inside the
    budget, and only it isolates the type check.
  - HMW_102 Dragon's Might — "defeat a **non-leader** unit with 4 or less **power**". The Darksaber
    (ASH_135, **+4/+2**) pushes almost any host above the power threshold, so the leader-exclusion
    section would pass with `nonLeader` deleted. SHD_028 Doctor Pershing is a static **0**/5 unique
    non-Vehicle unit → exactly 4 power with the Darksaber on: inside the threshold, excluded only for
    being a leader unit.
  The habit: after choosing a fixture for an exclusion, ask **"what else about this fixture would have
  excluded it anyway?"** — then mutate the gate you meant to test and confirm it reds.

- **★★ AN EXCLUSION THAT WORKS NARROWS THE POOL — AND A MANDATORY CHOOSE AUTO-RESOLVES AT ONE TARGET.**
  All four of HMW_102's offer sections failed on their first run *because the filter was correct*: one
  excluded + one legal left a single target, `SWUQueueChooseTarget` short-circuited through
  `PASSPARAMETER`, and `P1HASDECISION` found nothing. Seed **one excluded + TWO legal**, always. (The
  N+1 rule is already stated above for MAY-choose offers; it applies to MANDATORY ones for a different
  reason, and the failure looks like the card being broken rather than the test being short a fixture.)

- **★★ A RE-ENTRANT FUNNEL MUST SUPPRESS EVERYTHING UPSTREAM OF THE RESUME POINT, not only the effect
  that caused the deferral.** HMW_185 Ty Yorrick's optional "+1" defers a whole damage instance behind a
  YESNO (the SEC_101 Amidala shape) and re-enters the funnel with the adjusted amount. For indirect
  damage that funnel *starts* with JTL_165 Hunting Aggressor's automatic +1 — so the re-entry applied it
  a SECOND time and 1 indirect became 4 instead of 3. Name the flag for what it means
  (`$increasesApplied`, not `$skipTyOffer`) and gate every earlier modifier on it. Ask of any deferral:
  *what did the function already do before the point I am resuming at?*

- **★ AN AFFORDABILITY FILTER THAT RE-DERIVES A PRICE BY HAND WILL DRIFT.** LOF_100 Kelleran Beq's
  search filter priced candidates as `CardCost + SWUAspectPenalty - 3` instead of calling
  `SWUComputePlayCost`. That ignores every play-cost FIELD MODIFIER, so with a discounter in play the
  offer was too narrow and legal picks never appeared on the menu — invisible until a second discounter
  (HMW_145 Shyyyo) existed to disagree with it. It also double-counted the aspect penalty, which
  `SWUComputePlayCost` already includes. **Any offer that filters on affordability must price through
  the same pipeline that will charge the play.** Worth a grep for other hand-rolled
  `CardCost + … -` affordability checks.

- **★ TWO GATES CAN COVER FOR EACH OTHER — read each one off its own source so they stay independent.**
  HMW_145's "while YOU control a Kashyyyk base" was checking `GetBase($subjectPlayer)` (the PAYER's
  base), which silently also blocked the opponent — so dropping the separate "only your own plays" gate
  changed nothing and that mutation came back green. "You" means the SOURCE's controller; reading it as
  `GetBase($srcController)` is behaviourally identical while both gates exist and makes each mutation
  discriminate. This is the FIX half of the documented "two redundant fixes make single-mutation testing
  lie" rule: when you find two guards overlapping, either delete one or re-anchor them so they answer
  different questions.

- **★ A TEST THAT ANSWERS A NUMBER NEEDS A RESOLVER THAT BOUNDS IT.** The harness feeds an
  `AnswerDecision` straight to the handler without consulting a `NUMBERCHOOSE`'s range (exactly as
  documented for `MZMULTICHOOSE`'s cap). So "answer 7, assert the outcome" tests the arithmetic and NOT
  the offered range — clipping the range in a mutation came back green. Carry the offered maximum in the
  CUSTOM param and clamp to it in the resolver; only then do the range sections discriminate.

- **BEFORE BUDGETING FOR NEW PLUMBING, GREP FOR A FLAG THAT ALREADY ANSWERS THE QUESTION.** Ty Yorrick's
  base-damage leg needed to tell ability damage from combat damage, and `SWUDealDamageToBase` looked
  like it needed an `$isCombat` threaded through six call sites — but `$GLOBALS['gInCombatDamage']` was
  already set at exactly those sites and already read by JTL_009 Boba Fett's "non-combat damage"
  reaction. The sibling of "grep the printed SENTENCE": grep for the DISCRIMINATOR too.

- **⚠ DSL/fixture gotchas from this run:**
  - **A Piloting card has its OWN piloting cost** (`$pilotingCostData`), frequently different from its
    unit cost — JTL_057 is unit-cost 1 but piloting-cost 2, and the attach path charges the latter.
    Budgeting a fixture from the printed unit cost is off by one and reads like the card misfiring.
  - A **TOPDECKSEARCH with ZERO legal matches still PROMPTS** — the player sees the peeked cards and
    answers blank. `_topDeckSearchBegin`'s `dontSkipOnPass` comment reads like an auto-skip and is easy
    to mis-read as "no prompt appears".
  - `$playCostFieldModifiers` is initialised AFTER `cards/_loader.php`, so a cost modifier CANNOT live
    in a per-card file (the load-order trap, confirmed again). It goes in GameLogic beside JTL_032.
  - On a **vanilla** preview card, cross-check the blank `$textData` against the card's source record
    (`CardMocks.php` while the set is mocked; the FFG cache / `flip-audit.php` once it is official). A STALE
    dictionary is the other way to read blank.

### ★ A GREEN mutation has THREE causes — diagnose it, never shrug (HMW completion retro, 2026-08-25)

The 8-card run that finished HMW produced three green mutations, one per cause. Treat a green mutation
as a FINDING that must be explained before you move on:

1. **A COVERAGE GAP.** Filtering HMW_221 Teeka's grant pool to units *without* Sentinel changed nothing,
   because no section asserted SOR_086's deliberate no-filter rule. Fix = add the section, then re-run
   the same mutation and watch it red.
2. **THE CODE IS GENUINELY REDUNDANT.** Removing HMW_180 Stormchaser's `CleanupRemovedCards()` changed
   nothing on either dispatch path. A unit's When Played dispatches from the entry-trigger flush, AFTER
   ActivateCard has compacted the hand — so the call is a no-op here even though ASH_132 Queen Soruna and
   LOF_150 Cin Drallig both carry it with a comment asserting it is required. **Delete it rather than
   keeping a no-op with a false justification attached** — that comment is what gets copied onto the next
   card and believed. (⚠ Whether ASH_132/LOF_150's own calls are also no-ops is unchecked.)
3. **YOUR PREMISE ABOUT THE CODE WAS WRONG.** See the ZoneSearch entry below. This is the expensive one,
   because the "fix" you were about to ship is the bug.

**★★ `ZoneSearch("their<Zone>")` IS THE TWIN SUNS FAN-OUT — it is NOT a two-seat hardcode.** At 3+ seats
ZoneSearch itself expands `their…` across every live opponent and returns seat-addressed
`p{n}<Zone>-{i}` mzIDs (GameLogic ~27685); at two seats it stays a plain `their…` search, byte-identical.
So `['myGroundArena','theirGroundArena']` — the shape SHD_201 Principled Outlaw, `_SWUAllUnitsOnly` and
`SWUAllUnits` all use — is already correct. Building HMW_230 Raiding Party, I read that shape as the
documented two-seat-hardcode family, hand-rolled a `GetLiveSeatsArray()` + `SWUForeignMzID` loop, and only
the green mutation caught it. The hand-rolled loop was **strictly worse**: a raw arena walk also skips
`AnyUnitFilter` and ZoneSearch's leader-unit type mapping. Verify with a passing control before
"fixing" a shared shape — "shared code shape is not a shared bug" cuts both ways.
⚠ Tell: at four seats even seat 2 comes back as `p2GroundArena-0`, never `theirGroundArena-0`. A
`their…` mzID in a four-seat pool means something is still resolving the old way.

**★★ "X loses <keyword> for this phase" NEVER EXPIRES without a `$turnEffectRegistry` row.** The
suppressor needs TWO registrations and it is easy to do only the first: `$keywordSuppressors['CARD']`
in KeywordEffects.php (what makes it suppress) **and** a `$turnEffectRegistry['CARD']` row in
GameLogic.php (what makes it EXPIRE). `SWUExpireTurnEffects` bails on any token whose base is
unregistered — "unregistered → untouched" — so a bare-CardID suppressor with no row is PERMANENT.
SOR_140 has both. **Confirmed still missing on JTL_077 (loses Saboteur, plus its `JTL_077_SENTINEL`
grant), LOF_209 (loses Hidden) and SEC_185 (loses ALL keywords and can't gain any)** — verified by
probing LOF_209's token across a full round boundary, not inferred. Adding the four rows is measured
green. Any new "loses X this phase" card gets a duration test, not just a suppression test.

**A modal card's two halves may have DIFFERENT rules — grep each mode separately.** Both of HMW_221
Teeka's modes exist word-for-word as their own cards, and they disagree: SOR_086 grants to ANY unit with
no filtering, SOR_140 strips only from units that CURRENTLY have the keyword. Symmetrising them is the
obvious tidy-up and it is wrong. The "grep the printed SENTENCE" habit pays per CLAUSE, not per card —
it found the precedent for 5 of this run's 8 cards.

**⚠ TRUNCATED SUITE OUTPUT IS NOT A RESULT — check for the SUMMARY LINE.** The regression endpoint
returned a body with no `N passed / N failed` line four separate times in one session; parsed naively
that reads as "0 failures". Once it nearly recorded "removing this filter hangs the engine" (a 10-minute
timeout that, isolated, resolved cleanly — the container was slow, not the code). **Assert the summary
line is present before believing any mutation result**, and re-run rather than interpreting silence.
Same family as the macOS `timeout`-binary trap already noted above.

**Cross-card negatives earn their keep.** Removing HMW_212 The Chieftain's "is the Chieftain in play"
gate reds THREE sections — its own, plus the `Raid…DoesNotApplyWhileDefending` negatives written for
HMW_018 and HMW_230. A keyword-scope negative that feels obvious when you write it is exactly what
catches a later card that changes the keyword globally.

**Harness: far-seat arena upgrades now seed.** `WithP3/P4GroundArenaUpgrade` was accepted by the runner
and DROPPED by GameStateBuilder (its resolve loop ran `foreach ([1, 2])`), so a four-seat unit could not
carry an upgrade and any "the far-seat upgrade is gone" assertion passed without one ever existing.
Fixed 2026-08-25. Guard such a section with a `SELECTABLEEXACT` on the pool, which cannot pass vacuously.

### ⚠ When mutation testing LIES, and three process traps (HMW `--iterative` retro, 2026-08-21)

Six sessions of one-card-per-pass preview work (HMW, sessions 105/108/110). The card-level lessons are in
the bug-shape blocks above; these are the ones about the PROCESS, and each cost a wrong conclusion.

**1. TWO REDUNDANT FIXES MAKE SINGLE-MUTATION TESTING LIE.** HMW_011's self-damage bug had two
independent fixes (state the dealer at the call site; fix the funnel's fallback inference). Reverting
EITHER alone left the section GREEN — only reverting BOTH went red. A single-mutation pass would have
recorded two confirmed guards where there were none.
**When one defect has more than one fix, mutate them TOGETHER**, and say so in the write-up rather than
claiming each is load-bearing.

**2. A SECTION THAT CANNOT FAIL IS DOCUMENTATION — and the four-seat variant is easy to write by
accident.** A first-draft Twin Suns section asserted only that the source unit died; it passed against
the unfixed code too. Before adding a section, ask what it asserts that the OLD behaviour would not
satisfy. For a multiplayer section that usually means the seats must answer DIFFERENTLY (one accepts,
one declines) or hold DIFFERENT cards, so the outcome identifies WHICH seat did what. Uniform fixtures
pass either way.

**3. RUN THE FULL SUITE AFTER EVERY CARD — a card you fix may be a FIXTURE in another card's tests.**
SHD_181 Pillage went 10/10 in its own file while silently breaking two `law/TransmissionJamming`
sections that use it to fill a discard pile. Only the full run caught it. A card-local green is not a
green.

**4. A "FIRST OF ITS KIND" CARD IS SHARED INFRASTRUCTURE, not a card.** HMW_011 Darth Sidious was the
engine's first "when you deal N or more damage" observer — no family to join, so it had to be wired into
EVERY damage funnel (combat both directions, ability, divided, indirect, base). Miss one and a whole
damage KIND is invisible with the suite still green. Before writing, grep every card's text for the
trigger phrase: no hits means budget for the funnels, not for a handler.

**5. `php -l` RIGHT AFTER A SCRIPTED WRITE CAN REPORT A PHANTOM PARSE ERROR** (an "Unclosed '{'" pointing
thousands of lines from the edit) — a bind-mount/flush race, not your code. **Re-run the lint before
"fixing" anything**; it happened twice in one session and both times the file was already valid.

**6. BUILD THE USER'S OWN SCENARIO AS A TEST, VERBATIM.** When a report names a specific line ("play
Operation Cinder with Sidious out"), write that exact board rather than a minimal equivalent. That one
found TWO bugs — and the second was completely hidden behind the first until it was fixed.

**7. THE `--iterative` REVIEW GRANULARITY EARNS ITS KEEP.** It caught a card written EARLIER THE SAME DAY
that contained an instance of the very bug family being swept. Knowing a family is not protection from
it; the per-card stop is what surfaces that.

### ⚠ Fixture faults that MIMIC an engine bug — the three that stacked on one section (SOR pass 2, 2026-08-14)
A single ported section produced what looked like three separate engine bugs (a lost When-Defeated, a
destroyed deck, a vanished prompt). All three were the FIXTURE. Check these before writing any engine code:
- **`SkipPreGame: true` is REQUIRED whenever you seed a deck.** Without it the pre-game DRAWS the seeded
  cards into hand, so `WithP{n}Deck` reads as "silently ignored" and every deck assertion is 0.
- **`handCardIds:` inside CommonSetup can reset the deck** — seed the hand with top-level `WithP{n}Hand:`
  lines instead when the same section also seeds a deck.
- **The auto-resolve artifact is the #1 phantom-bug generator, and its signature is a SPARE ANSWER.**
  A single-legal-target choose auto-resolves, so the answer written for it lands on the NEXT decision:
  here `AnswerDecision:theirSpaceArena-0` popped a correctly-paused SCRY prompt and fed it a mzID, which
  the finalizer could not parse — presenting as "the engine destroyed my deck". Count prompts against
  answers, and seed TWO legal targets whenever the choose is meant to be interactive.
- **A section can pass for the WRONG reason under the same fault**: with one enemy unit, an OPTIONCHOOSE
  fed an unrecognised value silently took its FIRST option, so the assertion held while nothing was
  actually chosen. When you fix an auto-resolve artifact in one section of a family, re-check its siblings.

### ★ Asserting SCRY/peek CONTENTS with no contents directive (SOR_087×SOR_031, 2026-08-13)
The harness cannot inspect a SCRY offer, so answer with the cards you EXPECT to be peeked and assert
the resulting deck ORDER (`P1DECKTOPCARD`, plus `P1DECKCOUNT` for the no-loss invariant).
⚠ **Updated 2026-08-14 — the old "count −N proves a mis-peek" trick NO LONGER WORKS and must not be
reused.** It relied on two behaviours that were themselves the bug: the peeked cards were spliced off
the deck at peek time, and `SCRY_FINALIZE` silently DROPPED any answered ID it could not match. Both
are gone — the cards now stay on the deck until the finalize runs, and anything the answer fails to
account for goes back on top. So a wrong peek costs you ORDER, never COUNT. Assert order, and
mutation-verify the section once (flip a bottoming to the top and confirm it goes red).

### More recurring bug shapes (live bug-report batch, 2026-08-17) — same-batch observers, reaction-vs-action, private-zone prompts, cross-player queues

Six consecutive user-reported bugs. Every one was on a card with thorough-looking coverage; see the
fixture-blind-spot table above for *why* that coverage could not see them.

1. **A "when an enemy unit is defeated" observer that TRADED still reacts** — and the reaction is collected
   AFTER removal, so a live in-play count returns 0. Use **`_SWUSimulObserverCount($seat,$cardID,$leftCards)`**,
   never `_SWUCountActiveUnitsWithCardID` / a raw `GetUnitsInPlay` loop / `_SWULeaderDeployed`. Found in
   ASH_052 Chimaera, SOR_002 Iden (deployed side), HMW_062 Nuvo Vindi; four siblings already had it.
   ⚠ **Not every member is a bug** — SHD_137 Punishing One reads the same shape but its effect (ready
   ITSELF) is worthless to a dead unit, so the "wrong" code is deliberate. Verify each with a passing
   control before changing it.
2. **A deployed leader IS defeated in combat, then returns to its leader zone** (user ruling 2026-08-17).
   So `_SWULeaderDeployed` is fine as a "is this active right now?" precondition but WRONG as an observer
   count inside any post-removal collection. Pin the ruling with `P{n}LEADER:EXHAUSTED` beside the effect.
3. **A deploy/attack that is a TRIGGERED REACTION must not run its own After Action.** `SWUDeployLeader`
   ends with one — correct for an Epic-Action deploy (the deploy IS the action), wrong for ASH_018 Grogu,
   whose deploy reacts to a card play that already runs one. Two After Actions = two `SWUSwapTurnPlayer` =
   a free extra action. Pass `$isAction=false`. ⚠ **Keep the Plot arming**: CR 19.761.a keys Plot on the
   deploy EVENT, not on a deploy action, so the triggering play's own After Action opens the window.
4. **A prompt over a `Visibility=Self` or `BindTo=`-bound zone renders the ZONE, not the cards.** Offering
   `myDeck-N` made the client draw the deck pile — one stacked image showing only its count, reported as
   "no cards, only the number 42". Stage the peeked cards into **TempZone** (`Display: Mode=None`, which
   is exactly what routes an MZCHOOSE to the card-image popup) and map the answer index back to the LIVE
   deck entry. ⚠ Do NOT route a "look at" through `_topDeckSearchBegin` — it applies ASH_084's
   search-doubler, and a look is not a search. Assert the POOL (`P1SELECTABLEEXACT:myTempZone-…`); the
   harness has no client, so answers against the wrong zone resolve happily.
   ⚠ And a **concurrent** trigger (a mass wipe queuing one scry per defeat) means the handler must NOT
   drain TempZone — clear at the START of each trigger instead, or the still-pending sibling's pool is
   emptied and auto-skips.
5. **"An opponent discards/chooses X, THEN I react to what it was" is a queue-ordering problem.** Queues
   are per player: with 2+ cards `SWUDiscardCards` puts the pick on THEIR queue, so a continuation on the
   caster's queue runs FIRST and reads a pre-effect board. **`SWUDiscardCards` now returns bool** — true =
   queued as a choice (queue the continuation on the opponent's queue), false = resolved inline (queue it
   on your own). ⚠ Do not just always use the opponent's queue: a lone `CUSTOM` on a player who is not
   otherwise acting **never drains**, which silently kills the whole ability. House precedent that already
   did it right: **ASH_148 Ninth Sister**.
6. **Server-side action guards already exist and ARE testable.** `ActionMap` blocks every FSM action while
   any player has pending decisions, and `myHand` additionally requires the turn player — and the harness's
   `PlayHand` routes through that same `ActionMap`, so "can the opponent interrupt my triggers?" is a
   normal `Cases/` test, not a manual check.

### ★ HMW wave 2026-09-10 — value-keyword STACKING, Galen × FORTIFY, and a pick hidden behind regroup

- **★★ A PREVIEW IMPORT NEEDS THREE REGENS, and the third one is silent when skipped.** After
  `CardMocks.php` grows: `zzCardCodeGenerator.php rootName=SWUSim` (the engine's dictionary),
  `rootName=SWUDeck`, **and `Data/ProcessKeywordsSWU.php`**. Skipping the keyword regen left HMW_126 out of
  `$Fortify_Cards`, so PLAYING it attached it to a UNIT like any upgrade — reads as a card bug. All three
  exit "You must be logged in" from the CLI unless run as `docker exec -e DEVENV=true …`.
- **★★ USER RULING — RAID STACKS: every instance is SUMMED (CR 7.5.8.b).** Printed + every grant; the
  generator's Raid template is now additive (it was `max()`). For any NEW Raid grant: a NON-unique source
  must COUNT copies (`_SWUCountActiveUnitsWithCardID`, `_SWUCountBaseUpgrades`, the per-upgrade loop in
  `GetConditionalKeyword_Raid_Value`) — never a boolean — and the guard is a two-copy section. ⚠ Before
  "fixing" an existing `break`/boolean, check the source's UNIQUENESS: a unique source read off one
  controller's board can never have two copies, so its `break` is inert (SEC_140 / SEC_099 / SEC_155 /
  SEC_104 were false alarms). Code that RE-DERIVES the generated base (LOF_186 Marchion Ro's doubler)
  must change in lockstep. Restore has the identical CR text and is NOT yet ruled — ask.
- **★★ USER RULING — SEC_046 GALEN vs FORTIFY.** Naming a Fortify UPGRADE blanks all its abilities;
  naming the BASE blanks only its "Attached base gains …" abilities (the upgrade's own printed abilities
  survive). Every Fortify read site calls `_SWUFortifyBlanked($baseController, $cardID)`; a new "Attached
  base gains" card goes into `_SWUFortifyGrantsToBase()` too. Guard pair per card in
  `keywords/Fortify_GalenErso.md`: upgrade named → off, and base named → off (granted) or STILL ON (own).
- **★ A MANDATORY multi-target pick queued at REGROUP sits behind the regroup "Resource up to 1 card"
  prompt, so a "nothing happened" section passes whether or not your gate exists** — and `P1NODECISION`
  can't be asserted there at all (the resource prompt is always pending). Build the board so the pick
  AUTO-RESOLVES onto one target (its effect then lands before the assertion), or assert the pending
  decision's `P{n}DECISIONTOOLTIP`. Caught only by asking why a gated section was green.
- **An exclusion that no board can reach: prove it, then record it.** The existing rule is "construct a
  board where the excluded case CAN arise". When a search finds none (HMW_104 Garnac's "another unit": Begin
  attack always exhausts the attacker and the offer is ready-only), mutate the exclusion away, confirm the
  green, and write that structural reason in the `COVERAGE:` ledger. Don't fake a section.
- **DSL: `…UNIT:i:KEYWORDVALUE:<Kw>:<N>`** asserts a value keyword's stacked TOTAL (`GetKeyword_<Kw>_Value`)
  — use it where the damage dealt can't isolate the number (a far-seat board, an ambiguous attack target).
- **CR numbering: keyword rules are CR 7.5.N (Raid 7.5.8, Restore 7.5.9, Hidden 7.5.18) and "When Attack
  Ends" is CR 7.6.16** — not "8.N" / "16.c". Grep the CR file before citing any number.

### ★ HMW second wave 2026-09-10 — decisions handed BACK, sweeps hidden by combat, team-dropping pools

- **★★ A CROSS-SEAT CHAIN CAN HAND THE DECISION BACK TO THE CASTER — assert the turn MID-resolution.** "A
  player chooses a unit they control. You may defeat that unit" (HMW_058): the other seat picks, THEN the
  caster decides. The play pause (`FINISH_PLAY_CARD` → `_SWUSeatOwingCrossPlayerDecision`) waited for the
  other seat but always skipped the acting player, so once it had hopped onto the other seat's queue it
  closed the action — turn passed — while the caster's prompt was still pending. The END state was right,
  so only a section that stops after the other seat's pick and asserts `TURNPLAYER:1` + the pending
  tooltip could see it. Fixed with the opt-in `$includeActor` (FINISH_PLAY_CARD only). For any card whose
  decisions alternate seats, write that mid-state section.
  ⚠ When one fix touches several call sites, MUTATE EACH ALONE: the same flag on the block-5 reaction
  collector was green under mutation (queue order already covered it) and was reverted, not kept.
- **★ A STATE CHECK YOUR HANDLER DOES CAN BE MASKED BY A LATER ENGINE SWEEP ON ONE DISPATCH PATH.** Giving a
  Weakness can drop its host to 0 HP, so the giver runs `SWUCheckShrinkDefeats()`. Tested through On Attack
  the sweep was green under deletion, because the attack's own resolution sweeps afterwards; through When
  Played (nothing follows) it reds. Put the 0-HP / defeat-by-shrink section on the path with NOTHING after
  the effect.
- **★ POOLS AND PICKERS THAT SILENTLY DROP A TEAMMATE.** "A player" → `SWUQueueChoosePlayer` (every live
  seat, self and teammate included), never `SWUQueueChooseOpponent(..., includeSelf: true)`, which starts
  from `OpponentsOf` and so drops the teammate. An unqualified "a unit / another unit" pool →
  `SWUAllUnits()` (team + their), never a `my` + `their` scan, which in a team game skips the teammate
  (JTL_242's `SWUQueueMoveUpgrade` still does). One Team Suns section catches both.
- **TOKEN UPGRADES ARE KINDS, NOT CardIDs.** Every set reprints them (16 CardIDs: SHD_T02 / LOF_T02 / … are
  Shields). "Give another one of those tokens" dispatches by TITLE to the primitive (`DoGiveShieldToken` /
  `DoGiveExperienceToken` / `DoGiveAdvantageToken` / else `DoGiveTokenUpgrade`), and the guard seeds a
  REPRINT token.
- **"THIS CARD FROM YOUR DISCARD" ON A STOLEN UNIT:** the card goes to its OWNER's discard while the
  CONTROLLER resolves, so nothing happens — but the controller's discard may hold an OLDER copy of their
  own. Gate on the owner-keyed `SWU_DEFEATED_CARD_<CardID>` multiset (stamped on every defeat path) before
  searching the resolver's pile, and seed that older copy in the control section.
- **Fixture: at 3+ seats `AttackGroundArena:0:BASE` is invalid** (it maps to `theirBase-0`); name the seat's
  base explicitly — `AttackGroundArena:0:p2Base-0`.

### ★ SKY mechanics 2026-12-05 — Purged, Bolster N, Inherit \<trait\> (all BUILT; spec `docs/superpowers/specs/2026-12-05-swusim-sky-purged-bolster-inherit-design.md`)
- **Inherit** ("you may purge a <trait> card from your discard pile; if you do, …"): one line in the card — `SWUQueueInherit($player, 'Jedi', 'MY_CARD#PAYOFF'[, $excludeDiscardIndex])` queues the optional pick (`myDiscard-N`, raw index; `-` declines; returns false and prompts NOTHING when the pool is empty). The `MY_CARD#PAYOFF` CUSTOM handler is the "If you do" half and runs only after `SWUPurgeFromDiscard` moved the card. "ANOTHER <trait>" for a card already in the discard (SKY_044): find its own entry by `From=PLAY` + `Turn=now` (NOT via `$mzID` — a When Defeated `$mzID` arrives in the ATTACKER's frame) and pass that index as the exclusion.
- **Bolster N** is a generated value keyword (`GetKeyword_Bolster_Value`); the trigger is `SWUCollectBolsterTriggers($enteredObj)` and it is ALREADY wired at every "unit enters play" door: `CollectEntryTriggers`, `_SWUCreateOneToken` (+ `_SWUTokenBatchBegin/End` so ONE instruction that makes several tokens/frees several captives is ONE ordering window), `DoRescueUnit`. A **Pilot is never an entry** (owner). A new door that puts a unit into play must call it BEFORE its bag flush. Non-card-action doors must flush with `_SWUFlushEntryTriggersFrom` (the non-finalising OBSERVER resume), never `FlushEntryTriggerBag` bare — that resume finalises the OUTER action.
- **A new per-seat ZONE (Purged) is not free:** the client payload is POSITIONAL (block stride 31→32, `swuReadSeatBlock` in GameLayoutShared.php), the saved gamestate is positional, and `Core/DeterministicRNG.php` hashes every zone incl. EMPTY ones — so a new zone moved every game's shuffle stream until empty `*Purged` zones were skipped. Re-derive offsets from the generated `NextTurnRender.php`; run the undo/RandomnessSurvivesUndo tests.
- **Test idioms learned:** `AnswerDecision:EffectStack-N` given to a YESNO is silently taken as a decline — an ordering test must assert WHICH unit benefited or it cannot tell one window from two offers. A non-active seat's trigger waits in its queue until that seat acts (`P3>Pass` / `P1>Pass` first). An upgrade needs a host pick (`AnswerDecision:myGroundArena-0`) before its When Played. An EVENT's own remaining clause resolves before the entry triggers its effect raised.

### ★ IC27 fifteenth wave 2026-11-05 — enemy triggers that never resolve, the Piloting cost path, slash abilities
- **★★ An ENEMY unit's When Defeated does not resolve inside the acting player's section.** It is bagged on its CONTROLLER's
  queue as a pending CUSTOM and waits there, so P1 defeating P2's TWI_032 shows NO Battle Droid even with no suppressor in
  play. A "this When Defeated must NOT fire" section written that way passes VACUOUSLY (5 Razor Crest sections did, pre-impl).
  Write it with the dying unit's controller ACTING (`P2OnlyActions`, P2 attacks with it), assert `P2NODECISION`, and keep a
  paired positive control that proves the fixture fires without the suppressor. (IC27_172 Razor Crest.)
- **★ The PILOTING path prices itself.** `SWUComputePilotCost` never runs `$playCostFieldModifiers`, so every "cards cost N
  more/less" aura silently skips a Pilot played as an upgrade (a card being played). Add the aura there explicitly and test the
  Pilot play with a resource count an UNTAXED Piloting play could afford. Open sibling: SHD_202 Qi'ra. (IC27_043 Raddus.)
- **A "cannot afford" negative whose play raises a prompt passes vacuously.** `PlayHand` on a Pilot leaves the Unit/Pilot
  OPTIONCHOOSE pending, so "card still in hand" holds whether or not the play was affordable. Add `P{n}NODECISION`.
- **A search-window section needs a card AT the edge.** "Top 10" with the only distinct card at position 11 passes a top-3
  search too. Put one distinct card at position N (HAS) and one at N+1 (NOT). (IC27_155 Han, mutation H3.)
- **CR: a "When Played/When Defeated" ability is BOTH abilities.** Anything that removes "When Defeated" abilities removes the
  When Played half too — gate `CollectEntryTriggers`, not just the defeat collector. All 27 slash cards are units.
- **Seeded discard entries are `From='PLAY'`, `Turn=0`.** A seeded copy cannot stand in for "arrived another way"; for
  "defeated this phase" provenance compare `Turn` with the round (`SWUAddToDiscard` stamps it) and test a real HAND discard
  (SOR_091 Legion → SOR_167 Force Throw). A Pilot defeated AS AN UPGRADE stamps no `SWU_DEFEATED_CARD_`. (IC27_042 Obi-Wan.)
- **`WithP{n}GroundArenaControlled` units are placed AFTER the seat's own units** — index them last.
- **"Entered play this phase" over the whole table needs `SWUUnitEnteredPlayThisPhaseAnySeat`.** The flag sits on the seat
  that controlled the unit AS IT ENTERED; the controller-scoped helper loses a unit that changed sides. Sibling left alone:
  TWI_052 Hello There.

### ★ IC27 fourteenth wave 2026-11-05 — "put X in its owner's deck. Its owner draws N"
- **The ORDER boundary is an owner deck of ONE card.** Put-then-draw draws the moved unit back with no deck-out; draw-then-put
  deals 3 and leaves the unit in the deck. A 2+ card deck ends identically under both orders. Pair it with the EMPTY-deck
  section (draws the unit, takes 3 for the second). (IC27_165 Luke.)
- **"Its owner" after a removal is DETERMINED by the chosen unit.** Read `SWUObjSeat($o, true)` BEFORE the move (the object is
  gone after). Two discriminating sections: a stolen unit (`WithP2GroundArenaControlled: <yours>:1`, so owner = you) reds the
  controller reading, and a far-seat owner reds `OtherPlayer`. Declining = no referent = no draw; a ceasing token still draws.

### ★ IC27 thirteenth wave 2026-11-04 — "enters play" has THREE doors, one Ty question per blast, count-capped budgets
- **★★ "When a unit enters play" = THREE entry points, not the play path.** `CollectEntryTriggers` (played from anywhere,
  deployed leaders, Smuggle, discard plays, freed captives), `_SWUCreateOneToken` (created token units) and `DoRescueUnit`
  — CR 8.34.3: a rescued unit is "considered to enter play" though it is not played. `DoRescueUnit` used to skip ALL
  entry observers on purpose; IC27_076 Cody is now hooked there, while ASH_041 Outcast and HMW_171 Trap Field still miss
  rescue (open siblings). One section per door — captives seed with `WithP2GroundArenaCaptive: 0:<CardID>` and are freed
  by defeating the guard.
- **"Deal N to each enemy unit AND each enemy base" with HMW_185 Ty Yorrick in play = ONE "+1?" question** (owner ruling
  2026-10-07, JTL_131). `SWUDealSplitDamage` never asks Ty, but `SWUDealDamageToBase` asks once PER BASE — defer the whole
  blast behind `_SWUHmw185Defer` and pass `$skipTyOffer = true` to the base calls. The guard is `P1NODECISION` after the
  YES: a second, per-base question reds it. (IC27_124 K-2SO.)
- **"Up to N units with combined X or less"** = `SWUQueueBudgetMultiChoose(..., $block, $maxPicks)` +
  `SWUFilterBudgetAnswer(..., $budget, $maxPicks)` — the COUNT cap is a separate argument from the budget, and
  `P1DECISIONPARAM:0|N|…` pins the offered cap. Test the count cap with cost-0 TOKENS (four fit any budget). (IC27_123 Jyn.)
- **A "for this phase" expiry test must be mutated to `SWU_DUR_PERM`, not `SWU_DUR_ROUND`.** RegroupPhaseStart clears
  round effects straight after its regroup-start triggers, so at the first observable point (phase `RES`) a phase grant and
  a round grant read the same — the ROUND mutation stays green by design, the PERM one reds.
- **A When Defeated on P1's queue that fires during P2's turn** (P2 attacks it) needs `- P1>Drain` after P2's action, or
  the section asserts the board before the trigger resolved.

### ★ IC27 twelfth wave 2026-11-04 — "even if exhausted" attacker pools, a sibling's ruling, two-window cards
- **An "attack with a unit, even if it's exhausted" pool has NO shared predicate — compose it, and test each piece.**
  `_SWUUnitCanAttackNow` requires READY; LAW_065 4-LOM checks only that a target exists, so it still offers a Loth-Wolf.
  The full pool (IC27_077 Mon Mothma): `!_SWUUnitHardCantAttack($o)` + the LOF_063 Oggdo Bogdo "only while damaged"
  line (copied from `_SWUUnitCanAttackNow`) + `SWUGetAllValidAttackTargets($p, $o, $arena, $noBases)` non-empty, and
  "another" excluded by UniqueID — the source usually entered EXHAUSTED, so "even if it's exhausted" makes it eligible
  otherwise. Each exclusion gets its own offer section (one per mutation), and the empty pool raises NO prompt (the
  4-LOM "BeginSWUAttack readies before looking for a target" trap).
- **A preview card's open question is often answered by a RELEASED sibling's ruling** — search the rulings file for
  cards sharing the mechanic SENTENCE, not just the name: SEC_103 Mon Mothma's "units that can't attack bases can still
  damage bases through … Overwhelm" settled IC27_077's Overwhelm + can't-attack-bases.
- **"On Attack/When Defeated: X. Then, you may Y"** (IC27_084 Negotiator) = ONE resolver called from both registries
  (`$onAttackAbilities` + `$whenDefeatedAbilities`, CardID:0). Prove both windows on one board: a pre-damaged attacker
  trades, so the On Attack offer resolves first, then the When Defeated one — answer them in that order. "Then" is NOT
  "If you do": the second clause runs on an empty deck too (mutating it into an `=== null` gate reds the empty-deck
  section, and also every section whose deck is unseeded — seed decks deliberately).

### ★ IC27 eleventh wave 2026-11-03 — "resource a card" has 13 producers, aura recursion, batched mutations
- **★★ "When you resource a card" = EVERY route into a resource zone.** Rulings errata 07/20/2026 renamed "put into play
  as a resource" to "resource", so a ramp IS resourcing. There is no funnel — `SWULogResourced` writes ONE line per
  effect (Stockpile's two cards), not per card. The observer `_SWUIc27089OnResourced($seat, $count)` (IC27_089 Maz) is
  called from: `DoResourceCard`, `SWUApplyRegroupResource`, `_SWURampResource` (all ramp helpers + Smuggle/Plot refills),
  Arquitens (`SHD_122`), and the card files Stockpile, Overgrowth, Issue a Command, Display Piece, Expendable Mercenary,
  Broken Horn, King Grakchawwaa, Osha. **A new card that moves a card into `myResources` must call it**; a new "when you
  resource" card should reuse it. "You" = the seat whose zone RECEIVES the card (Display Piece: the defeated unit's
  controller). NOT resourcing: a resource changing control (SHD_213 DJ), a Credit token, pregame starting resources.
- **★ An aura gated on a KEYWORD that can read POWER recurses — latch PER UNIT, not globally.** IC27_023 Tarkin ("each
  friendly unit with Sentinel gets +1/+1") reads `HasKeyword_Sentinel`; LOF_085 Praetorian Guard's Sentinel reads "a unit
  with 4+ power", which includes Tarkin's bonus. A per-UniqueID `static $inProgress` returning 0 for the unit already
  being evaluated terminates; a GLOBAL latch also zeroes the unit Praetorian is reading, so a Sentinel 3-power unit that
  Tarkin makes 4 no longer gives the Guard Sentinel. Grep the conditional-keyword switch for `ObjectCurrentPower` before
  writing any keyword-gated stat aura.
- **Mutations batch ONE PER CARD PER ROUND.** Different cards' sections are disjoint, so 46 mutations ran in 6 full suites
  instead of 46 (apply → `php -l` → suite → restore by WRITING the saved content back, all in one script, asserting each
  replacement count is 1). Read each round's reds per card.
- **The owner commits mid-pass (twice this run).** After the last restore, an EMPTY `git status` proves no mutant was
  committed — a captured mutant would show the restored file as modified. Check it before reporting.
- ⚠ The CR 6.4.587.c "an `Action [Exhaust]` is never target-gated" rule is applied to new cards (Krennic, Jabba, C-3PO),
  but the SOR_093 / TWI_120 / SOR_177 / LOF_094 discount-play family is still gated in `SWUUnitActionAffordable` — known
  inconsistency, owner's call; don't copy those gates.

### ★ IC27 tenth wave 2026-11-03 — the damage-commit seam, cross-seat drains, attacker swaps, enemy-targeted links
- **★★ A replacement "if X would deal combat damage" commits at the START of the `SWUCombatDamage` handler — NOT at
  `_SWUOfferCombatPreventions`.** The prevention seam can run while ANOTHER seat's On Attack decision is still open
  (Condemn's disclose), so a commit there resolves before that decision lands and its effect hits the wrong unit
  (IC27_147: Condemn's -6/-0 landed on Asajj). Re-check legality at the handler start; if the commit queues a decision
  (uniqueness), re-queue the damage step behind it and return.
- **★★ A continuation answered by ANOTHER seat must drain the ACTING seat's queue.** If a teammate (Team Suns) answers a
  choice whose handler queues steps onto the attacker's queue, nothing processes them — the game stalls. End such a
  handler with `(new DecisionQueueController())->ExecuteStaticMethods($actingSeat, "-")` when `$player !== $actingSeat`,
  as `BeginSWUAttack` does. Only a section where the OTHER seat answers can see it.
- **★ "Put into play AS THE ATTACKER" (owner + judge ruling, IC27_147).** What the MODIFIED "attack with a unit" put on
  the attacker moves to the new attacker ("+2/+0 for this attack", a granted ability, "after completing this attack,
  defeat it"); a LASTING EFFECT another ability applies during the attack stays (Condemn's -6/-0, Dryden's own double).
  The line is TIME: the attack-starting effect stamps its riders before the target is declared, so SNAPSHOT the
  attacker's attack-duration effects at declaration (saved in the gamestate) and move only those. A one-rule "carry
  every attack-duration effect" passes every attack-action section and fails only the On Attack ones; write both kinds
  on ONE attack (Commence on Dryden: 5 + 2 = 7, not 14 or 5).
- **★ "While this unit is in play, the chosen ENEMY unit …": store the link ON THE TARGET, keyed by the source UID.**
  Huyang/BD-1 key a global effect to one seat and scan only the target's controller's board for the source; for an
  ENEMY target, and under any control change, that misses — Huyang's own ruling says a control change does NOT end it.
  (Fixed 2026-11-03: both now read `_SWUChosenUnitLinkCount`, every seat on both ends.) For a new card, a PERM turn
  effect `CARD-{srcUID}` rides `SWUTakeControlOfUnit` (UID + TurnEffects kept); count it while `_SWUUnitUIDInPlay`.
- **★ The STACKING board for a unique source is two copies on ONE Team Suns TEAM.** Uniqueness is per player, so P1 and
  P3 can each control one. A "count → flag" mutation stayed green on two cards until that section existed (IC27_013
  Restore grant, CR 7.9.b; IC27_019 debuff). HMW_039 Talzin had the same flag bug (fixed 2026-11-03).
- **Fixture traps:** `LOF_202` Mind Trick only exhausts READY units, so it cannot blank a just-played (exhausted) unit —
  use `JTL_244` There Is No Escape. There is no "lost abilities" assertion: prove a blank landed with an aura keyword
  the unit can no longer gain (`SEC_140` Hondo → `NOTKEYWORD:Raid`). Paying with a Credit token in play first raises
  "defeat Credit tokens to pay less" — answer `-` to keep it.

### ★ IC27 ninth wave 2026-10-30 — one observer at five sites, seeded state that cannot discriminate, pregame through production
- **"When a (friendly) unit deals DAMAGE to a base" has FIVE producers**, each calling `SWUDealDamageToBase` and then
  stamping `SWU_DMGDBASE_`: the direct combat hit, the shared Overwhelm spill (`_SWUOverwhelmSpillToBase`), TWI_135 Maul's
  two-defender spill, a unit's ABILITY damage (the `SWU_DMG_SRC` branch inside `SWUDealDamageToBase`) and indirect
  (`SWUApplyIndirectAssignment`). Hook the observer right after the call at each, and read
  **`$GLOBALS['gSWULastBaseDamageDealt']`** — the amount that call ACTUALLY dealt (0 when Close the Shield Gate / Alliance
  Shield Generator prevented it). ⚠ The ability branch also runs for combat and indirect, so gate it
  `empty(gInCombatDamage) && !$isIndirect` or each hit reports twice; the board that catches the double is an attacker
  WITH an On Attack (its dispatch leaves `SWU_DMG_SRC` set for the whole attack). ⚠ Many indirect callers pass no
  `$sourceUID` (JTL_143's `SWUDealIndirectToEachOpponent`) — fall back to `SWU_DMG_SRC` naming the controller. One section
  per producer, one mutation per hook (IC27_122 The Ghost).
- **A seeded "already applied once" token cannot catch a dedupe bug** when the mutant writes a DIFFERENT token: a fixture
  `IC27_113-1` plus a mutant's bare `IC27_113` are two tokens, so "the second grant stacks" stayed green. Prove stacking
  with a REAL second application (SHD_182 Bravado readies the attacker for a second attack). Raid stacks per the
  2026-09-10 ruling, so a repeatable grant needs one token per grant (`CARD-<n>`).
- **A pregame change needs a PRODUCTION test.** The schema harness never deals or mulligans — it COMPUTES the opening
  count (`SWUStartingHandSizeFor`, now also reading leaders). Build a real game with `SWUSetupGame(…, ['forcedFirstPlayer'
  => 1, 'resolvedDecks' => …])` and answer the mulligan through `EngineRunAction` mode 100
  (`test_ic27006_luke_starting_hand.php`); two mutations there were invisible to the whole schema suite.
- **"Prevent all combat damage dealt to and by X for this phase" = one phase MARKER read at four points** — the attacker's
  outgoing power, the defender's outgoing power, `$preventAttackerDmg` (TWI_096's flag) and the attacker's power INTO a
  marked defender — plus TWI_135's two-defender path. Zeroing the power into a marked defender also correctly removes
  Overwhelm excess (prevented damage is not excess). Exempt `_SWUDamageUnpreventable` and write the ASH_196 section.
- **Same-sentence reuse at call time.** A card whose ability is another card's text verbatim delegates to that closure at
  CALL time (`$onAttackAbilities["ASH_172:0"]($p, $mz)` inside its own closure) — never `= $onAttackAbilities[...]` at load,
  which depends on the per-card glob order.
- **Mutation tooling:** zsh does not word-split `$var` in `for pair in "a b"` loops (the script got one argument and touched
  nothing); run Python mutators with `-u` or their per-mutation lines only appear at the end.

### ★ IC27 eighth wave 2026-10-29 — handler frames, multiplicative modifiers, and boards that can't discriminate
- **A CUSTOM handler that receives an mzID through `$parts` must set `$playerID = $player` before using it.** The
  mzID was minted in the queuing player's frame (`myGroundArena-N`); `$playerID` at handler time can be another
  seat. LAW_086 The Stranger's YES did nothing for a SEAT-2 Stranger for its whole life — every section attacked
  from seat 1 — and was only found because IC27_142 Greedo needed it from seat 2. Any card whose handler takes a
  stored mzID gets one section driven from seat 2 (`P1>Pass` then `P2>…`).
- **"Double a unit's power" is a MULTIPLICATIVE modifier (CR 15.2/15.3), not a +X snapshot, and it cannot live in
  `ObjectCurrentPowerRaw`**: an attack adds Raid / "+N for this attack" ON TOP of Raw, and those must be doubled too.
  `_SWUPowerMultiplier` is applied at the END of each power reader (`ObjectCurrentPower`, `ObjectCurrentPowerInAttack`,
  `SWUCombatDamage` attack + defend power, The Stranger's Grit delta). The discriminating sections: a later buff in
  the same phase ((3+2)×2, not 6+2), a 0-power Raid unit attacking ((0+2)×2, not 2), and two applications (×4).
- **Sequential combat damage ("deals after/before") is only proven by the board where the order DECIDES the
  outcome** — the second unit dies and deals nothing. A "second unit survives, then deals" board ends exactly like
  simultaneous damage and stays green with the whole ordering deleted (IC27_142 Greedo, measured). Keep it as a
  positive, but never as the only one.
- **When the net board equals "nothing happened", assert the log.** IC27_144 Jango discarding the event he then
  returns leaves hand and pile identical to a no-op; `LOGCONTAINS:discard pile to their hand` is what fails.
- **A 3-HP unit dies to a 3-power counter.** When a section needs the attacker to survive, pick a defender whose
  power is below the attacker's HP — two "doubled unit attacks" sections were red for the fixture, not the engine.

### ★ IC27 sixth wave 2026-10-29 — fixture HP, discard-from-hand, and measuring an outcome you delegated
- **The standard far-seat base `SOR_019` is a 25-HP base, not 30.** Nearly every Twin Suns / Team Suns section
  seeds `WithP3Base: SOR_019:0` / `WithP4Base: SOR_019:0`, so any expectation derived from a far-seat base's HP
  ("half its remaining HP", "heal to full", lethal) must read the real HP. A 30-HP assumption reads exactly like
  an engine bug (IC27_110 Supremacy: P3 took 11, not 14).
- **"When this unit is discarded from your hand"** = a synchronous `$cardDiscardedHandlers['CID:0']` that
  checks `$entry->From === 'HAND'` and stamps the discard `Modifier` (SHD_135's shape; IC27_063 is the hand-only
  variant). `OnCardDiscarded` runs on BOTH the forced (`SWUAddToDiscard`) and the self-chosen (`DoDiscardCard`)
  paths — write one section per path, plus the DECK and PLAY negatives.
- **`SWUNestedPlay` returns nothing, so "play X. If it's …, do Y" must MEASURE that the play happened** (count
  the copies left in the source zone before/after, IC27_066 Mother Talzin). And Y reads the card's PRINTED cost —
  a free play cost 0, which is exactly the wrong number.
- **A "for each X that WAS on this unit" When Defeated** is last-known information: count it inside
  `CollectWhenDefeatedTriggers` beside the JTL_104 power snapshot (subcards still attached) and persist it in a
  SWUVar keyed by the mzID, so a later request (trigger-order prompt, Thrawn / Shadow Caster reuse) still has it
  (IC27_045 Qi'ra).

### ★ IC27 fourth wave 2026-10-24 — pick the predicate, not the precedent
- **Copy a precedent's SHAPE, but re-check its PREDICATE against the shared helper.** The "you may attack
  with a unit" family (SEC_172, SOR_240's `_SWUReadyFriendlyUnits`) offers any READY unit, including a
  Loth-Wolf that "can't attack" — picking it silently fizzles. `_SWUUnitCanAttackNow($p, $u, $arena)` is the
  real "could declare an attack now" predicate (ready + not can't-attack + has a target); use it for any new
  attacker pool, and write an offer section with a can't-attack unit in it (IC27_143 Wat Tambor).
- **A unit `Action [Exhaust]` whose only problem is "no target" is NOT gated** (CR 6.4.587.c — the exhaust
  changes game state). `SOR_094` Bail Organa's target gate in `SWUUnitActionAffordable` predates that sweep;
  don't copy it. Test the no-target case as "usable, exhausts, resolves to nothing" (IC27_070 C-3PO).
- **A self-chosen discard from YOUR hand goes through `DoDiscardCard`** (OnCardDiscarded + Padmé SEC_016 +
  Migs SHD_163 + the per-phase counters). The universal `DISCARD_FROM_OWN_HAND` handler uses
  `SWUAddToDiscard` and skips the Padmé/Migs reactions.
- **"pay [N] AND discard a card. If you do" is offered only when BOTH halves can be done** — gate on
  `SWUTotalPaymentCapacity` and a non-empty hand, write a cannot-pay section for EACH half, and a Credit
  section (pay with `SWUPayInlineAbilityCost`). A new "next card costs N less" is ONE `$oneShotPlayCharges`
  row + one RegroupPhaseStart clear line; decide stacking explicitly (`N × count` + `clearPrefix`, the
  TS26_35 shape) and pre-arm a charge with `WithP1GlobalEffect:` to test it (IC27_145 Poggle).
- **The preview tool's reprint detection only reads SWUDB's printing links.** SWUDB filed IC27_053
  Disciples' Devotion (SEC_071 with a punctuation fix) as a separate card, so the tool said "new". Before
  mocking a "new" preview card, title-match it against the dictionary; a reprint gets an `Overrides.php` line,
  never a mock (a mock gets a new CardID, so literal-CardID checks like `'SEC_071'` in KeywordEffects miss it).
- **Mock titles can carry trailing whitespace** (`'Red Leader '`), which breaks every title match. Diff the
  mock against the preview image before the regen.

### ★ IC27 third wave 2026-10-07 — a controller-only aura helper, and a control section that could not fail

- **★★ A "friendly" STAT AURA built on `SWUTraitCommanderBonus` silently drops the TEAMMATE.** The helper
  reads `GetGroundArena/GetSpaceArena($controller)` only — fine at 2 seats and in Twin Suns, wrong in Team
  Suns, where "friendly" is the team (user ruling 2026-08-25). The Team Suns POOLING sweep converted target
  pools, not stat auras, so every aura on that helper (and the inline Yularen/Cody loops) still has the gap.
  New aura → the `_SWUIc27034Bonus` shape + one Team Suns section with the source on seat 1 and the
  recipient on teammate seat 3, plus a 4-seat NON-team section proving seat 3 is then NOT friendly (that
  pins "team", not seat parity or "every seat").
- **★ A CONTROL section only discriminates if the WRONG seat's board LACKS the source.** The first
  owner-vs-controller section put an Interceptor on BOTH seats (one owned, one stolen), so a mutation
  reading the recipient's OWNER instead of its CONTROLLER still found an Interceptor and stayed green. Put
  the source on exactly one seat, then steal the RECIPIENT. Same rule as "pick fixture seats so the legacy
  answer ≠ the correct answer", for the control axis.
- **The full suite runs in ~11 s now**, so the RED check and every mutation can be a full run with
  `?withDetails=1`. Parse the `✗` marks out of the HTML (each one is followed by the section name); with
  other agents active, re-run CLEAN before blaming a red outside your card on your mutation.

### ★ IC27 second wave 2026-09-10 — attack pools, clauses that must wait, and telling ONE event from two

- **★★ THE ATTACK-TARGET POOL IS ASSERTABLE — through the harness's own answer validation.** There is no way
  to leave the attack-target MZCHOOSE pending (`AttackGroundArena` always injects its target), so a
  `SELECTABLEEXACT` over attack targets is impossible. But `declareAttack` VALIDATES the injected target
  against the pool and THROWS on an out-of-pool one — so "attack the non-Sentinel unit, it takes the damage"
  is a pool-MEMBERSHIP proof (IC27_103 Grand Inquisitor's granted Saboteur). The negative is the
  single-legal-target case: with the Sentinel the only legal target, the attack resolves inline against it
  and the named target is ignored — assert the named unit untouched and the Sentinel damaged. Use this pair
  for any Saboteur / Sentinel / Hidden / "can't be attacked" card.
- **★★ "DO X. DO Y." — QUEUE Y AS ITS OWN CUSTOM BEHIND X, don't build its pool up front.** For two
  independent clauses where X can change Y's pool (IC27_166: return a unit, then Shield a friendly unit),
  `SWUOfferUnitTarget` for X, then `AddDecision($p,'CUSTOM','CARD#0',1)` on the SAME block — it drains after
  X's continuation, builds Y's pool from the post-X board, and still runs when X had no target at all.
  The discriminating OFFER section returns one of YOUR units while two friendlies remain: a pool built at
  play time would still list the stale index. Mutating "offer Y at play time" reds exactly that section.
- **★ TO PROVE ONE EVENT vs SEVERAL, USE A CAP, NOT A THRESHOLD.** A threshold prevention ("5 or more",
  HMW_081) only separates the readings at sizes that straddle it. A cap (ASH_070 At Attin Safety Droid:
  "prevent all but 4") separates ANY split: IC27_038 Admiral Holdo's regroup deck-out is one 9 → 4, whereas
  a separate draw instruction would be 6 → 4 plus 3 = 7. It was the ONLY section that distinguished the two
  readings — every other section passed under both.
- **Regroup draw modifiers go in `_SWURegroupExtraDraws($p)`** (called by `DrawPhase` into the SAME
  `DoDrawCard($p, 2 + N)`), counting only what the seat CONTROLS with abilities active. A "for this phase"
  blank (SOR_138 marker) has expired by the regroup draw — a cheap duration-edge section.
- **One condition feeding N keyword readers → ONE predicate.** "While damaged, gains Raid 3 and Saboteur"
  is two edits in two functions (`GetConditionalKeyword_Raid_Value`, `HasConditionalKeyword_Saboteur`); both
  call `_SWUIc27103Active`, so the halves cannot drift. The blank is FREE (the generated readers check
  `SWUKeywordSuppressed` first) — prove it by mutating that line in `GeneratedKeywordCode.php`, one reader at
  a time, and check the restore with `grep -F` (ugrep ate a plain grep's `$`).
- **A keyword-only card with one unusual PROPERTY** (IC27_041 Captain Rex: NO aspects, so no penalty under any
  leader) is still a Step-0 no-op. Verify the property with a THROWAWAY probe in the scratchpad (play at
  printed cost / one short), not a committed section — it cannot fail for this card specifically.
- **Fixture: SOR_111 Patrolling V-Wing is a SPACE unit** — the go-to "When Played: draw a card" fixture lands
  in `SPACEARENACOUNT`, not ground. Read the arena from the dictionary like every other stat.

### ★ HMW fifth wave 2026-09-15 — entry routes, team-aware "enemy", same-window ordering

Four cards, three engine fixes — each found only because a section walked a route the card text never names.

- **★★ AN AURA THAT SHRINKS HP MUST BE MET ON EVERY ENTRY ROUTE — and token CREATION was missing.** Play,
  smuggle and take-control ran the no-remaining-HP state check; `_SWUCreateOneToken` never did, so a token
  made under SHD_037 Snoke or HMW_065 Clone of the Zillo Beast sat at 0 HP. Fixed as
  `_SWUAfterTokensCreated()`, once per create instruction and AFTER riders (an Experience rider can save
  the token — the play path's entry grants likewise land before its sweep). For any new −X/−X or +HP-
  dependent card: play · token-create · take-control · smuggle, one section each, and guard the fix on a
  RELEASED victim (Snoke) so it outlives the preview card.
- **★★ "FRIENDLY" AURA = the TEAM, and "OTHER" = IDENTITY.** Exclude the source by UniqueID, never by
  CardID (Omega's shape): a teammate's copy is an "other friendly unit" and the two stack. The
  discriminating section is TWO copies on one team — name-based "other" reads 6/6, a boolean "a copy
  exists" reads −2 instead of −4.
- **★★ "BY ENEMY CARD ABILITIES" MUST BE TEAM-AWARE — `SWUIsEnemySeat($actor, $seat)`.** The SWUAvoids*
  gates compared seat identity, so a TEAMMATE's "defeat a friendly unit" (IBH_095 ruling) was refused by
  TWI_220. Only the DEFEAT gate is fixed; the other 7 sites are a recorded TO DO (OTMTCGE memory
  `enemy-seat-team-aware-sweep-todo`). The board that finds it: a friendly-scoped effect on a teammate's
  PROTECTED unit, plus the enemy-still-refused partner so the fix cannot over-widen.
- **★★ SAME-WINDOW TRIGGERS ARE ORDERABLE (USER RULING 2026-09-15) — two flush paths never meet.** A When
  Defeated flushes to the flat `RESOLVE_TRIGGER` queue, a When Played to the EffectStack, so an ability that
  DEFEATS then PLAYS always forced WD-first with no prompt. Fix shape (HMW_099): `SWUBeginDeferWhenDefeated()`
  around the defeat → carry `SWU_DEFER_WD_BAG` in the play continuation's param → append to
  `$gExploitDeferredBag` before the nested play (ActivateCard's Exploit replay batches it with the entry
  triggers). Flush it alone on EVERY no-play path, and mark the continuation `dontSkipOnPass` (a Pass-button
  decline otherwise strands it). Test with the MIRRORED pair (WD-first / WP-first). Play-THEN-defeat
  (HMW_016, SEC_018) is still open — its When Played is committed before the defeat.
- **`SWUAllUnits` / `SWUFriendlyUnits`' `$filter` is a ZoneSearch CARD-TYPE filter, NOT a callable.** A trait
  predicate passed there is silently wrong; loop and test `TraitContains` yourself.
- **An in-handler re-check of an MZ pool is unreachable** — `SWUValidateDecisionAnswer` already refuses an
  out-of-pool MZCHOOSE/MZMAYCHOOSE answer (measured green, deleted on HMW_099). The re-check rule above is for
  CardID-list offers (TOPDECKSEARCH), which the server does NOT validate.
- **A When Attack Ends on a DEAD attacker arrives with an EMPTY mzID** (CR 7.6.16.c, the dead-attacker path in
  CollectAfterAttackTriggers). A self-targeting "you may … this unit" must return without a prompt.
  And "for each X on this unit" when the effect itself defeats the unit: COUNT before the state check (CR 11
  Last Known Information), then sweep.
- **Before believing a `NOEXTRAACTION` failure on a nested play, run a RELEASED control.** A played unit WITH
  an entry trigger has the documented deferred close leg; SHD_129 Timely Intervention reproduced it
  identically. Put `NOEXTRAACTION` on a vanilla-play section and `TURNPLAYER` on the When Played one.

### ★★ HMW Phase R + the deferred three (2026-09-17) — "no code needed" is a claim, borrowed markers, hidden turn passes

- **★★ PROVE every "auto-wired / no code needed" verdict — per card, through the path a real game takes.**
  After the official-data flip I called 18 leftover HMW cards auto-wired from their text and was wrong twice
  over: Devotion (HMW_096, "Attached unit gains Restore 2") looked unimplemented because an upgrade's keyword
  GRANT is not in `$Restore_Cards` — it works only because `Overrides.php` aliases it to SOR_070; Pounce
  (HMW_239) likewise loads as LOF_224. And the tracker was missing 12 genuinely-vanilla cards. Three checks:
  (1) a printed keyword on a UNIT → assert it is in the generated `$<Kw>_Cards` list; (2) an UPGRADE/aura
  keyword grant is NOT automatic → it needs a `GetConditionalKeyword_*` / grant line OR an alias; (3) a
  reprint → resolve it with `SWUResolveToImplementedPrint()` and probe the ALIASED id.
  ⚠ **A fixture seats the RAW CardID and skips deck-import aliasing**, so a probe of an aliased reprint via
  `WithP1Hand: HMW_239` / `WithP1GroundArenaUpgrade: 0:HMW_096` fails even though real games work. Probe
  reprints through `SWUResolveDeckInput`, or seat the canonical id.
- **★★ Borrowing an engine MARKER borrows every reader's interpretation of it.** ASH_230 Improvised Identity
  put its transplanted abilities on Support's `SUPPORT_GRANT` carrier (uid 0). `BeginSWUAttack` reads that
  marker as "a Support bonus attack nested inside a play/deploy action whose resume owns the close", so the
  attack skipped its After Action and the player kept the turn (game 505692). Before reusing a TurnEffect
  token, flag or carrier: `grep` every READER, and write down which of their assumptions your use violates.
  Distinguish your use by a param the readers can test (the fix keys on the lender UID > 0).
- **★ `P1OnlyActions: true` makes `TURNPLAYER` unobservable — a whole file can hide an extra-action bug.**
  Every Improvised Identity section used it. Any card whose ability STARTS AN ATTACK, plays a card, or ends an
  action on a bespoke path needs at least one section WITHOUT it asserting `TURNPLAYER:2` + `NOEXTRAACTION`,
  plus the same shape through `SimulateRequestBoundary` when the attack has a real target choice.
- **★ A card that gains traits (or anything) "even while not in play" meets the ~260 bare-CardID `HasTrait`
  reads, which carry no owner.** HMW_134 Zam Wesell: precise hooks in `TraitContains` (controller) and
  `_SWUCardHasTrait` (owner), plus a seat resolver for bare reads. ⚠ A top-deck search `array_splice`s the
  peeked cards OUT of every zone before its filter runs — "no copy findable anywhere" is a real state; fall
  back to the acting player rather than returning nothing.
- **★ When a mutation stays green, the finding may be STRUCTURAL — record it, and delete redundant code.**
  Log Trap (HMW_149): the resume branch's position relative to `SWU_CHAINED_ATTACK` cannot matter (every "attack
  with another unit" trigger queues its attack inside trigger resolution), and re-queuing the resume before the
  second attack was redundant (the combat closes the action itself) — it was DELETED, not kept "just in case".
  First Legion's suppression-before-grant order only discriminated through an UNDEPLOYED leader (a deployed
  leader's own trait is already stripped). Write the structural reason into the section comment.
- **Floor scans: a printed keyword line is not a clause.** Counting text LINES flagged 14 HMW files / 23
  sections; excluding keyword lines (Overwhelm, Restore, Hidden, Fortify…) and "Attach to" restrictions left
  3 / 4. Count ability lead-ins, never lines.

### ★★ Game-log & SSOT pass (2026-09-11) — trigger TIMING, the drawn COPY, and counting the parallels
The helper rows are in the §3c table ("ONE FUNNEL PER GAME EVENT"). The lessons behind them:
- **★★ Triggers never interrupt the ability that raised them — ★ USER RULINGS 2026-09-11 (CR 7.6.8 /
  7.6.11).** "Leader abilities and events must fully resolve first" and "Rey triggers, but won't resolve
  til after." The engine now enforces this for DRAW triggers in two holds:
  - **Inside an EVENT or an ACTION ability** (leader / unit / base), they wait for the whole action and are
    released by `SWUAfterAction`, which re-closes the action behind them on the queue they landed on.
  - **Inside a TRIGGERED ability** (When Played / When Defeated / On Attack), they are NESTED: a block-2
    marker on the queue that is running (`DecisionQueueController::ExecutingSeat()`) releases them right
    after that ability's block-1 chain, ahead of its sibling triggers.
  - **Test it:** a card that draws and then has MORE instructions ("draw a card, THEN put a card from your
    hand on top") needs a section asserting the NEXT pending prompt is the ability's own, not the drawn
    card's trigger (`lof/Rey_DrawnByYoda_…`, `lof/Rey_DrawnByVaughn_…`).
  - **Cross-seat case:** also cover a draw that runs on the OPPONENT's queue (Watto's "an opponent
    chooses … you draw"). A bookkeeping CUSTOM left on a seat that isn't draining never runs, and the
    combat hop-back waits on it forever.
- **★★ The trigger belongs to the DRAWN copy.** Yoda / Leia: put the drawn Rey back → no trigger, even with
  another Rey in hand; put the OTHER Rey back → the drawn one triggers once.
  - Hand rows carry no UniqueID, so the drawn copy is a hand POSITION.
  - Write the mirrored pair; the "no trigger" half passes by coincidence when positions aren't tracked, and
    only the "old Rey back → triggers" half discriminates.
- **★★ Count the parallel sites by the VERB in the card text, never by a helper name.** Both SSOT counts
  started ~5× low:
  - "4 refill loops" was ~20, because the ramp helper's hand-rolled CALLERS were the same pattern.
  - "4 custom finalizers" was 9 draw paths.
  - Grep the card texts for the verb ("resource the top card", "draw it", "put … on the top/bottom of your
    deck"), then read each file that moves that zone raw.
  - Match the FULL text, DeployText included: a header-line scan missed Admiral Trench's "Draw 1 of the
    remaining cards".
- **★ A genuine-looking "had no effect" line is worth reading.** The game log prints "P1's X had no effect"
  when an ability closure changed nothing.
  - Triaging all 560 cards found over-triggers (Coordinate / Force-host / unit-only abilities collected when
    their condition can't hold — gate them at COLLECTION: `_SWUOnAttackAbilityActive`,
    `_SWUWhenPlayedAbilityActive`, `_SWUWhenPlayedIsUnitOnly`) and no-op stubs (register them in
    `$swuLogEffectAppliedElsewhere`).
  - It also found two real bugs: SEC_013 Luthen firing TWICE on an effect self-defeat, and IC27_024
    Thrawn's When Defeated excluding the survivor that had SHIFTED into his positional slot.
- **★ A positional self-exclusion in a When Defeated goes stale.** By dispatch time the defeated card may be
  cleaned up and a survivor shifted into its mzID. Exclude the slot only if it still holds THIS card
  (`CardID === 'X'`), the SEC_202 Rebel Propagandist idiom. Excluding whatever sits there excludes the
  survivor.
- **★ An event that delegates to ActivateCard is already committed.** Smuggle's event branch, a play from
  an opponent's discard and Plot all hand the card to ActivateCard, so they must not bump the counter,
  spend charges or log a play line themselves. Vanguard Ace ("for each other card you played this phase")
  is the cheapest discriminating observer: 2 tokens instead of 1 is a double commit.

### ⚠ DSL + design traps (HMW preview completion, 2026-08-26)

- **★ `WithTeams: true` is the whole Team Suns setup** — it turns on `SWU_MODE_TEAMS` and defaults seat
  order and live seats to `1234`, replacing the three-line incantation team sections used to repeat.
  `false` (or omitting it) is a non-team game. ⚠ **`true`/`false` are the ONLY values**: teams are SEAT
  PARITY (red always 1+3, blue always 2+4, because the lobby forces alternating seating and StartRoom
  renumbers everyone to table position), so there is exactly one possible arrangement and nothing to
  specify. A `P1+P2;P3+P4` spec describes a table that cannot exist and is rejected with an explanation.
- **★ `WithRound: N` sets the round counter** (TurnNumber; 1 = the game's first round). Added for HMW_208
  Luke Skywalker "while it's the first round of the game". ⚠ Prefer it for the GATE and still write ONE
  section that advances a REAL round (both players `Pass`, then both `ResourcePass`), so the card is
  proven against the counter the game actually increments and not against the directive.
  ⚠ That round-advance chain needs a trailing **`P2>Pass`** under `P1OnlyActions`: P2 holds the CLAIMED
  initiative, so it LEADS the next round and P1's play is refused by the turn-player gate — presenting as
  an empty arena, i.e. exactly like the card failing to resolve.
- **★ An unknown GIVEN directive now THROWS** (`_assertKnownGivenKey`). It used to be silently dropped by
  the parser's final `else`, which is a bug class, not a typo nuisance: a section whose premise depends on
  a mis-keyed directive still RUNS, against a board that was never set up. Enabling it immediately caught
  `twinsuns/Phase5.md` using `myBase:`/`theirBase:` — **CommonSetup opts written at top level** — so its
  "all three seats tie on base HP" premise had never applied. **When you add a directive, add it there.**
- **Ambush prompts as a YESNO** ("it MAY attack an enemy unit"), and with a SINGLE enemy unit the target
  auto-resolves — so `YES` is the whole answer. A target mzID there is silently absorbed and no attack
  happens, which reads exactly like the trigger never firing. Two enemy units → `YES`, then the target.
- **★ For any section whose premise is "+N made the difference", pick a value STRICTLY BETWEEN the two
  readings.** A "Raid 1 applied" section that ambushes a 3/**1** proves nothing — it dies to 1 damage with
  or without the bonus. Retargeting at a 2/**2** (where only `power + 1` is lethal) is what makes it red
  when the grant is removed. This one carried its name for a whole draft and only the mutation pass
  exposed it, which is the argument for mutating every guard rather than the ones you doubt.
- **A unit placed by `WithP{n}GroundArena` never ENTERS PLAY**, so no entry observer fires on it. An
  entry-triggered grant must be tested by PLAYING the unit; seeding it asserts against grants never made.
- **★★ THE ALLOWLIST-DEFAULT SHAPE RECURRED — second instance, now fixed.** `ActivateCard` resolved
  enters-ready as `SWUUnitEntersReady($effectiveCardID) || _SWUCardEntersReadyFor(…)`, guarded by a list
  of the four known CONDITIONAL cards. The left operand is a bare substring match for "this unit enters
  play ready" — a phrase every conditional card also contains INSIDE its own condition — so any
  conditional card missing from the list entered play ready **always**. Membership was load-bearing, not
  an optimisation, and HMW_208 was the first card to fall in the hole (it was ACTIVELY WRONG the moment
  it entered the dictionary, not merely unimplemented). Rewritten to
  `_SWUCardEntersReadyFor($player, $effectiveCardID)` as the single source of truth — it already answered
  each conditional exactly and fell back to the text-match — and keyed on `$effectiveCardID` like every
  other entry consumer, so a TWI_116 Clone copying a conditional card now evaluates that card's
  condition. Restoring the old form reds **13 sections across all four** released cards: the default had
  been wrong for every one of them, not just the new card.
  **The reusable question, whenever you add a per-card switch: "what happens to a card that is NOT
  listed?" If the answer is wrong, the default is the bug — invert it instead of appending a name.**

### ⚠ DSL traps that cost real time on the LOF port (2026-08-07)
- **★ An offer with a SINGLE legal option AUTO-RESOLVES**, so `P1SELECTABLEEXACT:`/`P1DECISIONTOOLTIP:`
  finds *no pending decision* and the section fails confusingly. Whenever the POINT of the test is the
  offer's contents, seed **two** legal options. Corollary and worse: a stray answer aimed at an
  auto-resolved choice silently lands on the NEXT decision and blanks it — that looked exactly like "the
  When Defeated never fired" on Sifo-Dyas until the handler was instrumented and shown to run correctly.
  ⚠ **Testing an EXCLUSION filter needs N+1 fixtures, and the instinct is off by one.** To prove
  "a unit *without* a Weakness token" excludes the weakened one, "one excluded + one legal" is NOT
  enough — the single survivor auto-resolves and there is no offer left to inspect. Seed one excluded
  plus **two** legal, and assert the pair (HMW_003 Doctor Hemlock front side).
- **★ `- P{n}>Pass` is NOT a no-op filler — it ENDS THE ACTION PHASE and can move the numbers you are
  asserting.** Under `P1OnlyActions` the opponent auto-passes, so a lone `P1>Pass` reaches regroup, and with
  no seeded deck the CR 6.1 deck-out draw put **6 damage on the base** — silently moving a fixture's 14 to 20
  and 15 to 21. For a card whose condition READS a threshold (HMW_074's "a base has 15 or more damage") that
  inverts the answer, and the negative section then fails only AFTER the card is implemented, looking like an
  engine bug. **Use `- P{n}>Drain` for a pure read-the-board section**: it runs the pending static queue (the
  harness stand-in for production's post-action automation) without advancing the phase. Reserve `Pass` for
  when reaching the next phase IS the point — and seed decks for both players when it is.
- **★ `myBase:BASEID:damage` SILENTLY DROPS THE DAMAGE.** `myBase` takes only a cardID; pre-damaging needs
  the separate `myBaseDamage:` / `theirBaseDamage:` options. Any heal-or-lethal assertion written the wrong
  way passes trivially against an undamaged base (one tracked file was doing exactly this).
- **A unit played this turn cannot attack.** To get a just-played unit off the board mid-phase, defeat it
  with an event (LOF_264 It's Worse) rather than attacking into something lethal.
- **A deployed leader's exhaust state lives on the ARENA UNIT, not the leader zone** — assert
  `P1GROUNDARENAUNIT:<i>:EXHAUSTED`, not `P1LEADER:EXHAUSTED`. (And check the DEPLOYED text before
  asserting an exhaust at all: a deployed side often drops the front's `[Exhaust]`.)
- **Two identical simultaneous triggers raise a `Choose_trigger_to_resolve` MZCHOOSE** over
  `EffectStack-0&EffectStack-1` before either resolves. CR-legal; the test must answer it.
- **Off-aspect inflation applies to the OPPONENT's cards too** — a P2 event needs P2's base+leader aspects
  checked, not P1's (NGOR at cost 5 became 7 and the section silently did nothing).

### ★ Process lessons (LOF port) — how to tell a real bug from a test artifact
- **Instrument, don't speculate.** Two "obvious" diagnoses were wrong until an `error_log` in the handler
  showed what actually ran: the Sifo-Dyas trigger WAS firing (the test ate its own answer), and the
  Maul+Fallen-Lightsaber case never reached the fizzle path at all (`d1Gone=0 d2Gone=0`).
- **Isolate by swapping ONE mechanism.** Running the same board with a plain draw instead of a
  search-and-draw is what separated "the condition is wrong" from "this path is wrong".
- **Audit assertions, never titles — a CONFIRMED test can fail to test its own name.**
  `D_ExpOnlyFromAttackedDefeatedUnit_NotBystander` attacked BOTH units, so it contained no bystander and
  the official ruling it claimed to encode was untested for months. It surfaced only because an unrelated
  change made it fail.
- **A green section can be spuriously green.** The "lethal self-damage" section passed before its setup was
  fixed. Its BOUNDARY PARTNER (exactly-30 survives) is what exposed it — which is the argument for always
  writing boundary pairs rather than a single threshold case.

### ★ Process lessons (SEC re-validation, 2026-08-09) — a logged bug is a CLAIM, and empty output is not evidence
- **★★ Re-reproduce a recorded bug before writing any code against it — some were never true.** A
  worklist entry read "confirmed: SEC_094 Mina Bonteri's When Defeated is lost on a control change, and on
  an ability-defeat too; only combat works", and it survived across sessions as pending engine work. Both
  halves were false. It was the auto-resolve trap: the take-control effect was played onto Mina while she
  was the only non-leader unit, so its target auto-resolved and the answer written for it consumed her
  disclose prompt. One `error_log` in the handler printed `MINA_WD_FIRED player=2` — right player, right
  moment — and killed the theory in a single run; the fixture just needed a second unit so the
  take-control choice really prompts. The ability-defeat half was green on the first try. **Count your
  prompts against your answers: one spare answer is the signature of this whole bug class.**
- **★★ Empty command output is NOT evidence of a hang — verify your tooling ran.** macOS/zsh has **no
  `timeout` binary**, so every `timeout 45 docker exec …` probe exited instantly with "command not found"
  and printed nothing, which reads exactly like a timed-out hang. On that basis a real regression was
  reported to the user as "pre-existing, reproduces on baseline". It was neither. Use
  `docker exec … timeout NN php …` — the binary exists INSIDE the container — and sanity-check that a
  diagnostic tool produces output on a known-good input before trusting its silence.
- **To prove "mine vs pre-existing", actually revert.** Copy the modified files to a scratch dir,
  `git checkout --` them, re-run the identical probe, then restore. Anything less is a guess — and this
  is cheap enough that there is no excuse for guessing.
- **A COUNT-level parity check hides gaps when OUR side has extra sections.** Queen Amidala showed 14
  local vs 15 external = "gap 1"; the TITLE diff showed **three** uncovered scenarios, because one local
  section had no external counterpart and inflated the count. One of those three is what found the whole
  Maul step-1 bug. Always diff scenario TITLES, never counts.

### More recurring bug shapes (SEC re-validation, 2026-08-09) — ORDERING against a queued decision, and second-ORDER paths
Three engine bugs on a set that had already been fully ported and declared closed. All three are about
**WHEN something resolves relative to an interactive decision**, which is the axis a green suite is worst
at seeing. Add these cells for any card that matches:
- **★★ An inline step placed after something that may have QUEUED an interactive decision jumps the
  queue.** SEC_018 DJ ("play a unit … the chosen unit captures it") captured synchronously right after
  `ActivateCard`. But playing a second copy of a unique unit queues the CR 1050.3 choose-and-defeat, which
  cannot resolve inline — so the capture ran FIRST and re-indexed the arena underneath a positional offer
  built while three units were present. Choosing the just-played copy hit an out-of-range slot, did
  nothing, and the **mandatory** defeat was skipped: the player kept two copies of a unique unit.
  **The queue is the ordering authority — REORDERING beats re-resolving.** Re-resolving the offer by
  UniqueID would not have helped here (the chosen copy had become a CAPTIVE, a subcard, so it is not
  findable in any arena). Fix pattern: detect the queued decision (scan `GetDecisionQueue($player)` for
  the handler token) and defer your own step behind it as its own CUSTOM, re-resolving participants by
  UniqueID when it runs. **Ask of every "play/create/move a card, then do X" card: can the play itself
  raise a decision? Uniqueness, Shielded, Ambush, and When-Played all can.**
- **★★ Giving a bespoke path the real ceremony can be the FIRST thing to exercise a shared path's
  untested shape — budget for that.** `CollectCombatStep1Triggers()` had exactly ONE caller
  (`ExecuteSWUAttack`), so TWI_135 Darth Maul's "attack 2 units instead of 1" branch ran NO combat step-1
  trigger at all: neither defender's On Defense, no upgrade-granted On Defense, no SEC_101/ASH_062
  prevention offer, no SEC_231 Spy. Wiring it up then immediately hit a LATENT flaw one layer down — with
  2+ triggers all belonging to the NON-active player, the trigger-resume was parked on the active
  player's queue while the ordering prompt went on the other player's, so the prompt never gated the
  resume: it re-fired, re-queued itself, and **span forever**; suppressing that exposed a duplicate
  ordering prompt that stalled the chain instead. Both were unreachable before, because a normal attack
  has ONE defender. **Rule: an orchestration entry must ride the SAME queue as the decision that is
  supposed to gate it** (`Block` orders only WITHIN one player's queue — there is no cross-queue
  sequencing).
- **★ The tell for a bespoke path is HAND-COPIED bookkeeping.** `_SWUMaulDoubleCombat` had re-implemented
  the attacked-this-phase flags, `SWU_CURRENT_ATTACKER`, Condemn suppression and SEC_139's damaged-defender
  read — all things the shared ceremony already does. **If a path re-derives what a shared function
  provides, audit what else that function does which the copy omitted.** That single question would have
  found this years earlier.
- **Once a previously-synchronous path gains a PAUSE, three things break at once** — check all three
  whenever you insert a decision into an existing flow: (a) positional mzIDs captured before the pause go
  stale (carry **UniqueIDs** and re-resolve); (b) a "degrade to the simpler path" shortcut becomes a
  double-fire (`_SWUMaulDoubleCombat` fell back to `ExecuteSWUAttack` when a defender vanished, which
  after the pause re-runs all of step 1 — make the commit tolerate an absent participant instead); and
  (c) tallies computed at commit time now MISS anything that happened during the pause (a defender killed
  by a step-1 trigger stopped counting, silently cutting LOF_017 Revan's "attacks and defeats" Experience
  from 2 to 0).
- **⚠ A test can be GREEN FOR THE WRONG REASON in a way only an ordering fix reveals.** Revan's two
  `MaulSaber_TwoOneHpDefenders_BothPinged` sections passed for months because combat damage killed the
  1-HP defenders that the never-fired On-Attack ping was supposed to kill. The end state was right; every
  step producing it was wrong. When a section's NAME describes a mechanism, assert something only that
  mechanism can produce (here: the Battle Droid tokens the On Defense creates, not just the death count).

### More recurring bug shapes (IBH port, 2026-08-09) — "each OTHER" when the first half can be PREVENTED
One engine bug in a small reprint-heavy set, plus the gap shapes that dominated its tail.
- **★★ "Do X to a unit, then do Y to each OTHER unit" — enforce "other" by IDENTITY, never by absence.**
  IBH_052 Watch This returns a unit to hand then exhausts each other enemy in that arena. Its handler
  exhausted *everything still standing*, on the stated assumption that the chosen unit had already left:
  its own comment read *"the returned unit is already gone, so 'each other' = all remaining enemies."*
  That holds only while the first half SUCCEEDS. Against JTL_103 Chewbacca ("can't be defeated or
  returned to hand by enemy card abilities") the return is refused, the protected unit is still there,
  and the absence-based exclusion swept it up — so the card partially beat a protection it must not
  touch. Fix: snapshot the chosen unit's **UniqueID before** the first half and skip that UID in the
  loop. **Checklist item: for any two-part "X the chosen one, then Y everyone else", ask what happens
  when X is prevented** (can't-be-defeated / can't-be-returned / can't-be-captured / shield / immunity)
  — the two halves are independent, so Y must still fire on the OTHERS and must still spare the chosen.
- **A duration test must read the STAT, not the outcome.** IBH_021 Improvised Detonation's "+2/+0 for
  this attack" was covered only by the damage dealt (3+2=5) — which passes identically if the buff is
  permanent. Asserting `POWER` is back to the printed value AFTER the attack is the only thing that
  proves the duration ends. Same for any "for this phase" grant.
- **An "incidental" exclusion is not a tested exclusion.** IBH_064 Hoth Lieutenant's "attack with ANOTHER
  unit" appeared covered, but the existing section's own comment admitted he "enters exhausted anyway" —
  so the exclusion was never exercised. Play him READY (SOR_219 Sneak Attack: "costs 3 less and enters
  play ready") and assert the offer still excludes him. **When a section's comment explains why the
  excluded case cannot arise, the exclusion is untested — construct a board where it CAN arise.**
- **A heal/reduce must be tested for the CLAMP and for the undamaged target.** "Heal N" needs (a) a unit
  with fewer than N damage ending at exactly 0 (never negative), and (b) an UNDAMAGED unit being a legal
  target that simply does nothing — the target is "a unit", not "a damaged unit". Both were missing on
  IBH_013 Recovery and IBH_066 Too Strong for Blasters.
- **"Reveal/draw the top N" needs deck-size clamps**: fewer than N cards, and an EMPTY deck resolving as
  a clean no-op with no dangling decision (IBH_009 I've Found Them).
- **A base with a NON-STANDARD HP total needs a boundary PAIR, because the harness cannot assert base
  HP.** IBH's bases are 20, not 30, and there is no `BASEHP` assertion — only `P1BASEDMG`/`P2BASEDMG`/
  `P1WIN`. Prove it as survives-at-19 + `P1WIN`-at-20; on a 30-HP base neither value is lethal, so the
  pair is what pins the number. A single damage assertion proves nothing about the threshold.

### More recurring bug shapes (TS26 validate-port, 2026-08-09) — OUTCOME-gated clauses, riders through replacements, and never trusting card TEXT as a rules oracle
The largest single-set haul so far: **22 engine bugs across 78 cards.** Three shapes repeated; the rest
are one-offs worth the checklist line.

- **★★★ A clause gated on an earlier one: decide from the WORDING whether it measures the OUTCOME.**
  ⚠ **CORRECTED 2026-09-14 by a JUDGE RULING — prevented DAMAGE still satisfies "If you do".** "If the
  damage is prevented, you still tried to damage it"; the prevention satisfies the "If you do" but fires
  no "when dealt damage" triggers (CR 9.2 + the Malakili ruling; CR 8.9 governs the triggers only). This
  entry used to cite TS26_62 R2-D2 as a bug for drawing off prevented damage — that was the CORRECT
  behaviour, and the "fix" (plus the same shape on HMW_168 Ezra and HMW_051 Third Sister) was wrong.
  So, by wording:
  - **"deal N damage … If you do"** → gate on the ACCEPTED CHOICE. Never sample the damage.
  - **"for each damage dealt this way"** → MEASURE it: prevented damage is not dealt (CR 8.9). TS26_19
    Coleman Trebor healed off prevented damage; that fix stands.
  - **"Ready/exhaust X. If you do"** → MEASURE it: CR 1.e says readying an already-ready card is NOT
    "readied" for "If you do" (TS26_31 Chaotic Diversion, below).
  - "if it is defeated" / "if it survives" → measure; those name an outcome, not an attempt.
  **Checklist item: for every "if you do" / "for each … this way" / "if it is defeated", ask what
  PREVENTS the first half, then ask which of the shapes above the sentence is** — base-damage
  prevention (JTL_074), no-heal locks (SOR_160 Wolffe, TWI_132 Confederate Tri-Fighter),
  can't-be-defeated/returned/captured, Shields, can't-ready (SHD_193 Frozen in Carbonite) are the
  fixtures that make the difference observable, whichever way the card reads. Same family, mirrored: TS26_31 Chaotic Diversion ("Ready an enemy unit. **If you
  do**, it can't attack…") stamped the restriction on whoever was CHOSEN, so an already-ready target or
  one under Frozen in Carbonite was silenced by a ready that never happened — gate on
  exhausted-before AND ready-after.
- **★★ The inverse: a clause joined by "Then" is UNCONDITIONAL, and a no-op helper must not swallow it.**
  TS26_39 Captain Vaughn — "Search the top 3 … and draw it. **Then**, put a card from your hand on top."
  `_topDeckSearchBegin` no-ops on an empty deck and never reaches its continuation, taking the
  unconditional second clause with it. **When a first clause is delegated to a shared helper, check what
  that helper does with EMPTY input** — if it returns early, the second clause needs its own path.
- **★★ A "create N tokens AND give them X" rider must be passed to the BATCH create API, never stamped
  on the returned UID(s).** ASH_094 Moff Jerjerrod's "create twice that number instead" makes its extra
  tokens LATER, inside its own decision handler, so anything stamped at the original call site misses
  them. Bit TS26_14 Yoda (a phase-scoped Sentinel, which rode the existing `$turnEffect` channel) and
  TS26_55 Jedi General (a PERSISTENT Experience upgrade, which had no channel at all until this port
  added `$upgradeToken` + `_SWUApplyTokenRider`). Ask of any token-creating card: *what does Jerjerrod
  do to this?*
- **A "when X is defeated" observer must be BATCH-AWARE.** TS26_13 Darth Sidious counted himself out of
  his own trigger: `SWUCollectLeavePlayReactions` runs AFTER every card in the batch is marked removed,
  so a live board read saw zero Sidious. A lone Sidious dying made nothing; a board wipe made 1 droid
  instead of 4. Two-part fix — a per-seat snapshot that adds back a Sidious present in `$leftCards`
  **only when the live scan missed him** (different callers reach the collector on opposite sides of
  the removed-mark; adding back unconditionally DOUBLED every droid), plus `SWUSimulDefeatBegin/End`
  around mass-defeat loops (SOR_043 "defeat all units" walks units one at a time, so the board shrinks
  mid-effect for any observer).
- **A restriction that names a PLAYER needs a directional marker, not a blanket one.** TS26_31's
  "it can't attack YOUR base or units YOU control" used the generic `CANT_ATTACK` turn effect, which also
  stopped the unit attacking its ORIGINAL controller after SOR_224 Change of Heart moved it. New
  `CANT_ATTACK_VS-<seat>` + `_SWUDirectionalCantAttackBlocksAll` (blocks everything only while the named
  seat is the unit's SOLE opponent, so it stays Twin-Suns-safe).
- **Any effect that readies by writing `Status` directly MUST call `_SWUUnitCantReadyNow`.** TS26_63
  Rex's DC-17s wrote `$host->Status = 1` to avoid recursing into OnReadyCard's observers — and thereby
  skipped its can't-ready checks, readying a host under Frozen in Carbonite. **And a once-per-round use
  must not be spent on a no-op**: the same card burned its use when the host was ALREADY ready, so a
  later enemy ready in the round did nothing. Put both the can't-ready check and the already-ready check
  BEFORE consuming the flag.
- **A one-shot discount that can be armed TWICE must stack.** TS26_35 Ahsoka's Lightsabers used
  `amount => 2, consume => 'remove'`, so two copies triggering before any event is played gave −2, not
  −4. The correct shape is `amount => N * GlobalEffectCount(...)` + `consume => 'clearPrefix'`
  (cf. TS26_06 Rex, ASH_027, SHD_006).
- **A cost modifier reading "for each OTHER card you played this phase" must not count ITSELF.**
  `ActivateCard` bumped `SWU_CARDS_PLAYED` BEFORE computing the cost, so TS26_36 Tribunal charged 8
  instead of 10 with nothing else played. Fixed by moving the bump AFTER the cost computation — which
  also makes the cost pipeline agree with the pre-play UI affordability check. ⚠ Patching the modifier
  with a `-1` would have been WRONG: that path runs before the bump and would read the card as 2 MORE
  expensive, potentially filtering it out of the playable set.
- **`BeginSWUAttack` does NOT enforce readiness for an effect-driven attack.** A card that says "attack
  with a unit" WITHOUT "even if it's exhausted" must gate on readiness itself (TS26_25 Fiery Alliance
  swung with an exhausted unit). Its target pool must also NOT filter to ready units — an exhausted unit
  is a legal choice, you just do as much as you can.
- **"For each X you control (AS A LEADER OR UNIT)" — the parenthetical is load-bearing.** TS26_55 Jedi
  General scanned only the Leader ZONE and missed a unit made a leader unit by grant (ASH_135 The
  Darksaber). When widening such a scan, skip printed-Leader cards on the arena pass or a DEPLOYED
  leader (which stays in the Leader zone in this engine) is counted twice.
- **A condition must not be implemented as an AFFORDABILITY gate.** See the TS26_02 Anakin entry in the
  session log: an exhaust-only leader Action is ALWAYS usable as a soft pass, and moving its "2+ units
  entered" condition into `SWULeaderActionAffordable` made the whole action vanish instead of resolving
  to nothing. Conditions belong in the handler; affordability is about paying the cost.

### More recurring bug shapes (HMW second preview wave, 2026-08-12) — cross-player chains that bounce BACK, and branches unblocked by DATA
One engine bug plus the cells that found it. Add these whenever a card matches:
- **★★ An On Attack that hands a decision to the OPPONENT and then hands one back to the CASTER commits
  combat ahead of it.** The `SWU_TRIGGER_RESUME` COMBAT branch hops onto the non-active player's queue
  when THEY owe a decision (the On Defense pause) — but it only ever looks one way. HMW_188 Giant Gorax
  ("each opponent chooses one: **you** deal 3 damage to a unit or base they control / …") bounces the
  pick back to the caster, and once hopped the resume could no longer see it: combat damage committed
  first, and the 3 then resolved against a board combat had already changed (it landed on a unit combat
  had just defeated, and Overwhelm spilled the wrong number). Fixed with a symmetric hop-back guarded on
  `$player !== $activePlayer`. **The reusable test rule: every assertion in a pre-damage-effect section
  is order-tolerant EXCEPT one where the effect can REMOVE the defender.** Damage-to-their-base, or
  damage a big body survives, passes identically in either order — so add the section where the On Attack
  effect KILLS the defender and assert the Overwhelm/no-counter consequence. That is the only cell that
  can see this whole bug class.
- **★ "Blocking" is not the same as "pending" — and the single-legal-target case is a different code
  path.** `_SWUPlayerHasBlockingDecision` deliberately ignores `PASSPARAMETER`/`CUSTOM`, so when the
  caster's pick narrows to ONE legal target it auto-resolves, isn't "blocking", and was skipped by the
  pause entirely (new `_SWUPlayerHasPendingWork` covers it). Any target pool that can shrink to one —
  "a unit **or base** they control" against an empty board is the common shape — needs its own section
  asserting the effect landed AND `P{n}NODECISION`, not just the multi-target one.
- **⚠ DSL: an opponent's `AnswerDecision` drains only THEIR queue — a section that ENDS on a cross-player
  answer needs a trailing `P{n}>Drain`.** `Drain` is the harness stand-in for production's post-action
  `ProcessGoldfishAutomation`; without it the caster's auto-resolving follow-up (and anything queued
  behind it) never runs, and the section fails looking exactly like a missing implementation. Sections
  that happen to end on a further `P1>AnswerDecision` drain by accident, which is why this hides.
- **★ "This branch is currently unexercisable" is a WORKLIST ITEM keyed to DATA, not a permanent state.**
  HMW_142 Wookiee Rangers' "or a Kashyyyk base" clause was correct for weeks but untested because no
  Kashyyyk base existed in any set; the next preview wave shipped four. **Whenever a set's card pool
  grows, grep your own comments for "unexercisable"/"not previewed"/"no fixture exists" and re-check
  each** — this is the data-side twin of "a logged bug is a CLAIM, re-reproduce it". Pair the new
  positive with the controller-scoping negative (the OPPONENT holding it grants nothing) and a
  trait-scoping negative (a sibling card with the same shell but a different trait), against an
  otherwise identical board, so the one new fixture is provably the only differentiator.
- **A vanilla card is a Step-0 no-op for its OWN text, but its TRAITS can be the payload.** Twelve
  blank-text bases needed no code and no tests of their own — and unblocked a conditional-keyword branch,
  and supplied the gate fixture for a Legendary in the same wave. When triaging a vanilla batch, ask what
  OTHER cards' conditions its traits now satisfy before marking the batch closed.

### More recurring shapes (HMW fourth preview wave, 2026-08-14) — reused primitives that carry a hidden gate, and drain ORDER
- **★ A primitive named "consume/spend X" may carry gating that belongs to ONE of its callers.**
  `SWUConsumeShieldToken($unit)` refuses when SEC_046 Galen Erso has named "Shield" — correct for the
  combat callers (naming Shield blanks the token's damage-PREVENTION ability) but wrong for a card that
  DEFEATS a Shield token outright (HMW_077 Boss Nass), since naming it does not make the token
  indestructible. Fixed with a `$forPrevention = true` param so the default keeps every existing caller
  byte-identical. **Before reusing a primitive for a new REASON, read its early-return guards and ask
  which caller each one was written for** — a guard that is correct for prevention, payment, or combat
  is not automatically correct for an effect that merely moves the same object.
- **★ A cross-player When Defeated needs `P{n}>Drain` BEFORE the answer, not after — and the wrong
  order is silent.** The acting player's action leaves the opponent holding an **undispatched**
  `CUSTOM RESOLVE_TRIGGER|WhenDefeated|<CardID>`; their MZMAYCHOOSE does not exist yet. Answering at
  that point lands on the RESOLVE_TRIGGER entry and CANCELS the trigger, which presents exactly like
  "the When Defeated never fired". `TestSchemaStep` shows the difference in one call — the `pending`
  array names the entry type, so you can see a `CUSTOM RESOLVE_TRIGGER` where you expected a choose.
  Sequence: `P1>PlayHand` → `P1>AnswerDecision:…` → **`P2>Drain`** → `P2>AnswerDecision:…`.
- **⚠ ugrep, part 2: a zero-result grep used as an "is this implemented?" ORACLE must be self-tested.**
  The documented anchor-alternation trap has two more forms on this host: `grep -rl X dirA/ dirB/`
  (multiple directory args with trailing slashes) and `grep -r X dir --include=*.php` both returned
  **zero matches for a string that was demonstrably present**. Any grep whose EMPTY result you are
  about to treat as evidence must first be run against a file you know contains the term; if it comes
  back empty there, the grep is broken, not the codebase.
- **A "damage AND give a token" clause is NOT gated by the damage landing.** Joined by "and" rather
  than "If you do", so a Shield token absorbing the whole hit still leaves the rider to resolve
  (HMW_202 Inferno Squad). Write the shielded-target section explicitly — the natural implementation
  instinct is to gate the rider on the damage, and nothing else catches it.
- **Deriving "excess" arithmetically instead of from the OUTCOME breaks against a shield.** For any
  card spilling Overwhelm-style excess from ABILITY damage (HMW_114 Breach), compute it as
  `power − remainingHP` **only when the target actually left play**; surviving for any reason (fully
  prevented, or simply not lethal) means zero excess by definition. A `power − printedHP` formula hands
  the base a full spill off an attack that dealt nothing.
- **Reach for `SWUCreateUnitTokens(..., $upgradeToken)` for any "create a token AND give it X".** The
  batch API threads the rider through ASH_094 Moff Jerjerrod's doubling; a `DoGiveShieldToken` stamped
  on the returned UID misses his extra token. Cheap to get right at build time, invisible until someone
  plays Jerjerrod.

### ★★★ NEVER derive a rules set from CARD TEXT — use the authoritative per-card list (TS26, 2026-08-09)
CR 7.6.16.c: a **"When Attack Ends" ability fires by DEFAULT when its own unit is defeated by combat damage**;
requiring survival is a per-card OPT-IN. SWUSim had this inverted for every attack-end card.

The trap is in the fix, not the bug. Classifying by phrasing — "Attack Ends" fires on death, bare
"completes an attack" fires on death, "(and survives)" does not — **misclassified 11 cards** that read as
bare "completes an attack" but genuinely require survival (SOR_015 Boba · SOR_192 Ezra · SOR_146 Zeb ·
TWI_053 Finn · LAW_074 Maz · LAW_215 Vermillion · SEC_107 Valorum · SHD_059 Embo · SOR_009 Leia ·
LOF_156 Infused Brawler · LAW_001 Saw Gerrera). Shipping that heuristic would have **broken 11 working
cards to fix 5**, and it also produced a scope estimate that was off by ~6× ("~34 cards"; really 6).

**The rule: when a behaviour splits a set of cards into two groups, the split must come from an
authoritative per-card list, not from a substring of the printed text.** Card text is written for humans
and omits riders the rules take as read. Build the list explicitly (`_SWUAttackEndRequiresSurvival` holds
21 CardIDs plus a text fallback), and when adding a new card decide its membership deliberately.
Corollary for scoping: **count the affected cards from the list, not from a grep** — a text-derived count
is not evidence of blast radius.

### More recurring bug shapes (LAW pass 3 + the upgrade sweep, 2026-08-17) — an ALLOWLIST whose default contradicts the rules, fizzle-only optionals, and grants that must die with their upgrade

- **★★★ If you add a per-card switch for a new mechanic, make its DEFAULT the rules-correct answer and put
  only RESTRICTIONS in the switch.** `SWUGetUpgradeValidTargets` initialised its host pool to
  FRIENDLY-ONLY and then carried a 32-case fall-through group whose entire job was to restore the CR 2.e
  default ("an upgrade with no printed controller restriction may be played on ANY unit"). That made it an
  ALLOWLIST: a card nobody had reported was silently friendly-only, which INVERTED whole cards — LAW_127
  Kill Switch (-1/-1 + exhaust), LAW_141 Targeted For Removal, TWI_070 Perilous Position are pure
  drawbacks that could only be played on your OWN units. 52 upgrades were affected; fixing them one case at
  a time would have taken a session. Inverting the default fixed all of them, deleted 32 cases, and cost
  exactly **14 existing sections** one extra answer. Guard: `Tests/Cases/core/UpgradeAttachDefaultIsAnyUnit.md`.
  - Corollary for reviewers: **an allowlist is a defect whenever the thing it lists is the RULE.** Ask "what
    happens to a card that is not in this switch?" — if the answer is "the wrong thing", the default is the bug.
- **⛔ A `case` that carries its OWN body must be placed AFTER a completed body — never between the bare
  labels of a fall-through group.** Inserting one in the middle silently re-points every label above it into
  the new body. This took the suite 8988/0 → **8933/55**, and the failures presented as an unrelated
  "upgrades on enemy hosts / control change" regression across five sets. It was diagnosed by REVERTING
  (`git stash push -- <file>`, re-run, restore) and bisecting the two edits — not by reading the code.
- **★★ The fizzle-only optional — TWO bugs in one pass, one of them state-corrupting.**
  An optional COST, or an optional targeted clause with no legal target, must not be offered at all.
  - LAW_257 Hidden Hand Supplier: "you may pay 1, if you do give Experience to ANOTHER unit" was offered
    with no other unit in play; answering YES **spent the resource and gave nothing**.
  - LAW_065 4-LOM: "you may attack with a friendly Bounty Hunter, even if it's exhausted" was offered with
    an EMPTY enemy board, and choosing an attacker left it **READY** — `BeginSWUAttack` readies the attacker
    for the "even if exhausted" clause and then aborts for want of a target without restoring that. A free
    ready, repeatable.
  - **Every "You may pay N" and every optional targeted clause needs a no-legal-target section**, and it must
    assert the STATE (resource still ready / attacker still exhausted), not just that nothing happened.
- **★ A grant dies with its upgrade — Confiscate-then-act is a one-line negative that nobody writes.**
  Six LAW cards (LAW_141, LAW_225, LAW_125, LAW_128, LAW_111, LAW_105) had a granted ability with no section
  proving it is REVOKED when the upgrade leaves. Play SOR_251 Confiscate on your own upgrade, then take the
  action: a grant registered once on the host and never revoked looks identical in every other section.
- **★ A granted ability is controlled by the HOST's controller (CR 2.e), not by whoever paid for the
  upgrade.** LAW_150 Fulcrum on an ENEMY unit buffs **their** Rebels; LAW_077 Shadow of Stygeon Prime damages
  **their** base. A test file comment claiming the opposite had been sitting there unchallenged — the
  enemy-host section is what settles it.
- **★ An aura must RECOMPUTE, not stamp.** Assert it disappearing when its source leaves play (LAW_139
  Admiral Motti: deploy a leader at 6/9, defeat Motti, the leader is 4/7 again). A bonus written once onto
  the target passes every other section.
- **"On Attack" is not "attacks a base".** A unit-attack section catches a trigger wrongly gated on the
  attack's TARGET — five LAW cards only ever attacked the base (LAW_181, LAW_192, LAW_225, LAW_037, LAW_107).
- **Printed cost vs alternate cost.** LAW_224 Liberty's "return all upgrades that cost 4 or less" reads the
  PRINTED cost: JTL_103 Chewbacca (unit 5 / Piloting 3) stays attached even when genuinely played for 3.
  Guard both the seeded-upgrade path AND the live Piloting dispatch path.
- **★ A test that SEEDS around a pool is a tell that the pool is wrong.** ASH_088's file already asserted the
  ENEMY-host behaviour — by seeding the upgrade onto P2's unit with `WithP2GroundArenaUpgrade`, because the
  play that would put it there was not legal. Grep for a seeded enemy-host upgrade with no matching
  attach-pool section; it is a cheap detector for exactly this class.

### ⚠ DSL/harness facts learned on the LAW pass 3 (2026-08-17) — each one cost a red first

- **`WithP1Credits: N` changes the FLOW, not just the board.** Credits pay any cost, so EVERY later play
  raises a "spend Credits on this cost?" multi-choose FIRST. Any accumulate/stacking section needs an
  explicit `AnswerDecision:-` before the counts line up — and a dumped decision on such a board is usually
  the PAYMENT offer, not the one you meant to assert (this faked a convincing inverted-filter bug on LAW_140).
- **The bracket seat form does NOT accept a duplicate CardID.** `WithP1GroundArena: [SEC_080:1:0 SEC_080:1:3]`
  silently seats ONE unit. Use separate `WithP1GroundArena:` lines (which do accept duplicates).
- **A unit ENTERS PLAY EXHAUSTED**, so it satisfies its own "exhausted unit" filters — LAW_213 Cutthroat
  Podracer is always a legal target for its own "deal 2 damage to an exhausted ground unit".
- **The top-deck SEARCH decision is not mzID-based.** `SELECTABLEEXACT` returns empty and `OPTIONHAS` matches
  the whole packed option string (`<window>|<matches>|count:N|<costs>`). Assert a search's depth limit
  BEHAVIOURALLY instead — put the only legal card just outside the window and prove the search comes back empty.
- **Option labels are the engine's own strings** (`Your_deck`, `Opponent's_deck`), not the test's shorthand.
  Dump them before asserting.
- **Discard identity is `P{n}DISCARDUNIT:<i>:CARDID:<id>`** (there is no `DISCARDCARD`). A Shield token seeds
  as `SOR_T02`, an Experience token as `SOR_T01`, a Credit as `LAW_T01`.
- **The pass chain depends on who has already ACTED.** After P1 takes an action, the turn is already P2's, so
  the chain to the next action phase starts `P2>Pass` → `P1>Pass` → both resource passes. Starting it with
  `P1>Pass` silently no-ops and the "next phase" assertion then measures the wrong phase.
- **A When-Defeated on a P2-side unit needs `P2>Drain`** before its effect lands (LAW_116 in a mass wipe:
  without the drain only one of the two triggers had resolved, which looks exactly like a dropped observer).

### ⚠ DSL/harness facts learned on the SOR validate-port (2026-09-01)

- **`P{n}GROUNDARENAUNIT:i:HP:` is CURRENT MAX HP, not remaining HP.** It is printed HP plus every
  modifier — it does NOT subtract damage. A unit on 5 HP with 4 damage still asserts `HP:5`. To assert
  survival you need `HP:` **and** `DAMAGE:` (or `ARENACOUNT` for the death). Every "it survived on 1"
  section written against `HP:1` alone is asserting the wrong quantity and usually still passes.
- **`P{n}SELECTABLEEXACT` returns `[]` for the non-mzID decision types** — OPTIONCHOOSE, TOPDECKSEARCH,
  SCRY, NUMBERCHOOSE and MZSPLITASSIGN. An empty `SELECTABLEEXACT:` is therefore not "the pool is empty",
  it is "wrong assertion for this decision type", and it passes vacuously. Use `P{n}DECISIONTOOLTIP` /
  `OPTIONHAS` for those, or assert the pool BEHAVIOURALLY (below).
- **SCRY answers are now POOL-VALIDATED** (`SWUValidateDecisionAnswer`, added 2026-09-01). The old idiom
  "prove the peek window by answering with a card outside it and asserting nothing moved" is DEAD — it
  only ever worked because `SCRY_FINALIZE` is deliberately forgiving. That answer is now REFUSED, which
  a test cannot assert. **Prove a peek window positively instead**: act on the one card that IS in the
  window and watch the never-peeked next card surface. Membership and multiplicity are validated; ORDER
  and the top/bottom split stay free, because both are the player's choice.
- **`P2>Drain` does NOT swap the turn.** It drains that seat's queue and nothing else, so a following
  `P1>` line runs OUT OF TURN — which reads exactly like an off-by-one action-close bug and will send you
  hunting a phantom. When you need the turn to actually change hands, make P2 take a real action.
- **The action close is INVISIBLE under `P1OnlyActions: true`** — the same blindness the directive has for
  `TURNPLAYER`. 14 sections stayed green with the closer deleted. Any card that could open or close an
  extra action needs at least one section WITHOUT the directive, asserting `TURNPLAYER:2`.

### ⚠ Engine/DSL facts from the HMW thirteenth preview wave (2026-09-01)

- **★ A QUEUED TRIGGER'S PARAM IS PIPE-SPLIT BY THE DISPATCHER BEFORE YOUR HANDLER SEES IT.** The
  drain does `$paramParts = explode('|', $params); $unitMzID = $paramParts[0]; $extra = array_slice($paramParts, 1);`
  — so an `AddTrigger($p, 'X', 'X', "{a}|{b}")` delivers only `{a}` as `$mzID` and drops `{b}` into
  `$extra`. Use **commas** for a multi-field trigger param. The failure is silent: the second field
  reads as 0 and the effect simply does not happen. ⚠ Note the opposite convention one line away — a
  **CUSTOM decision's** own Param IS pipe-split into `$parts`, which is where `|` is correct.
- **★ A `$customDQHandlers` continuation's payload starts at `$parts[0]`, not `$parts[1]`.** `$parts`
  holds the args AFTER the handler name, so `"CARD#0|{uid}"` puts the uid at index 0 (the shape SHD_045
  Bossk uses). Reading `[1]` yields null → `SWUFindMzByUID(0)` → null → the continuation silently
  no-ops. Both of these cost a debug cycle in one wave and both were found with an `fwrite(STDERR)`
  probe rather than by reading the code.
- **`AddDecision` is `DecisionQueueController::AddDecision`** — there is no bare function, and calling
  one fatals the action.
- **★ A FAR-SEAT SECTION WHOSE *ACTOR* IS SEAT 3 OR 4 CAN ONLY USE WHAT THE FAR-SEAT DIRECTIVES
  PROVIDE.** There is `WithP3/P4GroundArena|SpaceArena|Base|Hand|Deck|Discard|…` but **no
  `WithP3Leader`**, and `CommonSetup` dresses seats 1–2 only — so `P3>DeployLeader` (or anything else
  needing a far seat's leader) is a SILENT NO-OP and the section passes because nothing happened.
  Caught only by a green mutation. When the far seat must ACT, put the actor on seat 1 or 2 and the
  far-seat role on 3/4; keep seats 3/4 for boards, not for leaders.
- **A deployed leader used as an ATTACKER fixture must have no deployed "On Attack".** Its prompt
  PAUSES combat, so the damage never lands and the section reads as the attack not happening. SHD_007
  Moff Gideon (Overwhelm + a while-attacking-a-unit passive) is the clean base-attacker; SOR_010 Vader,
  SOR_005 Luke and SOR_014 Sabine all interfere.
- **A deployed leader unit enters play READY** (`Status:1`), so "exhaust that leader" is a real cost.

### ★★ A RANDOM-TARGET CARD NEEDS BOTH READINGS DETERMINISTIC, NOT JUST THE RIGHT ONE (HMW_217, 2026-09-01)

For a card that picks at random there is no decision to assert, so the pool can only be tested
behaviourally — and the obvious board makes a section that **cannot fail reliably**: if the wrong
implementation would draw from a 2-member pool, the section is a coin flip, and a coin flip is not a
test. It will often pass under the very mutation written to catch it.

Build boards where the CORRECT and the WRONG reading each have a fixed outcome:
- **the wrong pool is EMPTY vs exactly one member** — e.g. put only a teammate on the table, so the
  correct pool ("enemy") fizzles and a "not me" pool deterministically hits the teammate;
- **two IDENTICAL bodies** — whichever is picked dies, so `ARENACOUNT` 2→1 is fixed while the draw
  stays genuinely random (this also separates "hit one" from "hit all" and "hit none");
- **exactly one legal target** for every ordinary positive.

### ★★ "ATTACKED a base" ≠ "DEALT DAMAGE to a base" — and the engine records the second (USER RULING 2026-09-01)

Three things count as a unit dealing damage to a base: **(1)** an ATTACK on it, **(2)** a unit ABILITY
that pings it (SOR_142 Sabine's On Attack), **(3)** OVERWHELM excess spilling to it — plus **(4)**
indirect damage the unit's controller deals. The engine's per-unit family — `SWU_UNITDMGBASE_{uid}` and
the owner-qualified `SWU_DMGDBASE_{uid}_{seat}` — is stamped by ALL of them, so it answers "damaged",
which is right for SEC_077 Retaliation ("a unit that dealt damage to a base") and WRONG for anything
whose text says "attacked".
**So read the printed verb before reaching for the marker**, and when the card says *attacked*, stamp a
new attack-only marker rather than reusing the damage family — the reuse is the obvious implementation
and every positive section still passes. Two negatives (Overwhelm spill, ability ping) are what catch it.
⚠ And prefer storing such a marker in the **ATTACKED BASE OWNER's** namespace rather than the attacker's
controller's: "your base" then IS the namespace you read (correct at any seat count, no seat suffix) and
the answer survives a control change, which nothing migrates per-unit flags across.

### ★★ A `COVERAGE:` ledger N/A is a CLAIM, and claims ROT (SOR pass, 2026-09-01)

The per-file `COVERAGE:` ledger is the mechanism that makes a later axis scan exact instead of heuristic —
keep writing it. But **19 of SOR's ledger N/As were wrong or stale** when agents were told to verify them
rather than read them: written when the card had one clause and never revisited, or asserting "no offer to
assert" for a card that plainly has a pool. A ledger nobody re-checks is worse than none, because it
launders an untested cell into a documented decision.

Two rules follow, and they cost nothing at write time:
1. **An N/A must name the STRUCTURAL reason, not the situational one.** "N/A — no target selection, the
   buff is self-referential" survives a rewrite. "N/A — only one legal target" does not: the next fixture
   change makes it false and nothing tells you.
2. **When you touch a card's handler or add a clause, re-read its ledger in the same edit.** It is two
   lines up from the section you are already editing.

⚠ And when you consume a ledger — an axis scan, a coverage sweep — **verify a sample before trusting the
population**. That is how these 19 were found.

### ★★ WRITING THE LEDGER IS WHAT FINDS THE BACKLOG — it is not documentation (SOR, 2026-09-01)

Retrofitting `COVERAGE:` ledgers to SOR's last 25 ledger-less files was expected to be a paperwork task
on a set already reading 0% missing on five axes. It produced **19 OPEN CELLS across 16 files** that no
instrument had reported.

**Why the scan cannot see them:** the axis scan asks whether a file mentions an assertion FAMILY
(`SELECTABLEEXACT`, `SimulateRequestBoundary`, …) anywhere. Writing the ledger asks, per CLAUSE, whether
*this specific cell* is walked — and forces you to justify every N/A as STRUCTURAL rather than
situational. That second question is strictly stronger, and it is the one that surfaces
"the pool exists, two sections drive it, and nobody ever asserted it".

So: **write the ledger while the card is in your head, and when you retrofit one, treat every
`⚠ SITUATIONAL` you are tempted to write as a finding rather than a footnote.** The shape of SOR's 19:
8 unasserted offer pools, 4 situational request boundaries, 4 uncovered Team Suns "friendly" readings,
2 uncovered Twin Suns "an opponent" prompts.

### ⚠ A NEIGHBOURING CARD'S CODE IN THE SAME FILE WILL FAKE A BUG (SOR, 2026-09-01)

Grepping for LOF_264 It's Worse ("defeat a NON-LEADER unit" — unqualified, so both sides) landed on an
enemy-only `ZoneSearch("theirGroundArena")` in the same file and looked like a clear scoping bug. That
pool belongs to **LOF_222 A Precarious Predicament**, whose text genuinely says "an ENEMY non-leader
unit". Per-card files hold reprints and closely-related cards, so a line number is not attribution:
**read the handler's own registration key and the text of the card that owns it before opening a bug.**

### ★★ INSTRUMENT THE STATE CHANGE, NOT THE FUNCTION YOU THINK OWNS IT (SOR pass, 2026-09-01)

The hardest bug of the pass (units at 0 HP surviving a shrink) took **four wrong fix placements** because
every one was reasoned from the call graph: the end of `SWUDefeatUnit` (unreachable from most of its ten
exits), a wrapper around `SWUDefeatUnit` (**combat defeats never call it at all** — proven by making it
*throw* and watching the suite not notice), after the Overwhelm spill (never reached — attacker-death and
defender-death are separate branches), and at the branch rejoin (ran before `CollectCombatStep3Triggers`
and broke three other sections).

What actually located it in one step: a `debug_backtrace()` in **`SWUAddToDiscard`** — the function where
the state change is *observable* — printing who really calls it on each route. **When you cannot find the
right place to hook, stop reading the call graph and instrument the moment the state changes.**
Corollary, and the cheapest test in the toolkit: **make the function you believe is central THROW, and run
the suite.** If nothing fails, it is not on the path you think it is.

### ★★ SKY iterative preview run (2026-12-05) — 19 cards, one at a time: the SEAMS that already existed, and the probe traps

**Reach for the existing seam before building one** (each of these was found by reading a precedent, and each saved a design):
- **An optional choice made DURING combat** (defender's "you may deal HP instead of power", an attacker's "you may…") → `_SWUOfferCombatPreventions` (CombatLogic.php): the one commit point after every On Attack/On Defense trigger and before damage, offered to the right SEAT (defender's controller; or the leader's controller for a team's attacker). YES stamps an attack-duration TurnEffect the resolvers read. ⚠ **There are TWO combat resolvers** — `SWUCombatDamage` AND `_SWUMaulDoubleCombat` (TWI_135's two defenders). A new combat-time marker must be read in BOTH; `SWU_HP_AS_DAMAGE` was silently ignored by Maul until SKY_003.
- **"The next <thing> you play costs N less" for a SPECIFIC card** → a `$oneShotPlayCharges` row with `flagFor` (per-card flag, see `_SWUChargeFlag` / `_SWUSky046Flag`); every reader of the table goes through `_SWUChargeFlag`. A flag, not a count, unless the text stacks.
- **"Play this from your discard pile"** Actions → a LIVE grant in `SWUDiscardOwnGrants` (SHD_038 shape, `source === own CardID` → id `<CardID>.0`); a host restriction rides a global set only around `ActivateCard` in `SWUPlayFromDiscard`.
- **"Use another card's abilities"** → `OnWhenPlayed($p,$cid,$hostMz)` (inline-safe, LOF_197 does it) and `SWUUseOnAttackAbility($p,$cid,$hostMz,true)` (the Enfys/Thrawn seam). Only cards that really HAVE the ability: an EVENT has no "When Played"; an UPGRADE's quoted On Attack is text it grants. `SWUQueueInherit`'s payoff now sees the purged card in `$GLOBALS['gInheritedCardID']`.
- **Passives** (+N/+M, conditional keywords, "can't attack bases") are hooks in `ObjectCurrentPowerRaw` / `ObjectCurrentHP` / `HasConditionalKeyword_*` / `SWUGetValidAttackTargets` keyed on `_SWUStatIdentityCount($obj,'<ID>')`; no card file needed. A hook that a generic layer already covers (lost-abilities strips EVERY keyword in `_SWUKeywordSuppressedNow`) is a redundant guard — a surviving mutant means DELETE it, not pin it.

**Harness facts that cost a red each:**
- `AttackGroundArena:i:BASE` does NOT assert the base is legal: if it is not, the declared attack resolves on the lone legal target (or the pick is left pending). Prove "the base is not offered" with `:?` + `SELECTABLEEXACT` and ≥2 legal units.
- A play that auto-picks its single legal host still leaves a `PASSPARAMETER` pending — answer it (`AnswerDecision:<host>`), as the Brutal Traditions tests do. Same for a lone dealer/target in a two-step pick: N+1 fixtures, or the section never reaches the pool.
- A deployed leader lands in the arena AFTER its native units (idx 1 behind one unit). `P1OnlyActions` overrides `WithInitiativePlayer`. Team Suns / FFA opponents appear as `p2GroundArena-N` in pools. SOR_063 (Sentinel) restricts Darth Maul's two-defender pick to itself — use a non-Sentinel host.
- A top-N search edge section must PICK the out-of-range card (`AnswerDecision:<id>`), not answer empty — an empty answer cannot see the card being in range, so "top 9" survived until it did.
- A multiplicative/floored quantity needs a base ≥ discount+1: a cost-2 card cannot tell "2 less" from "3 less" (both floor at 0) — add a cost-4 section.

**Mutation traps (new this run):** `'consume'=>'none'` is not a mode the table has (the spend still ran) — read what the code does with the value before mutating it. A mutant that is EQUIVALENT because of a structural rule (a prefix-match test where the only prefix-twin is a Vehicle the attach rule already excludes) is documented in the section comment, not chased. And **find a protection card by reading its TEXT**, not by a regex over the dictionary: SEC_061 Willrow Hood matched "can't be returned…" but protects his UPGRADE; the unit-level protection is JTL_103.

### ★★ SKY batch-2 retro (2026-12-10, unattended "go batch", 7 cards + 1 deferred) — read the SIBLING first, the keyword definition second

- **A new card with the text of an existing one is a two-line hook, not a design** (SKY_097 Trudgen = SOR_036 Gideon = SEC_051 Bo-Katan): add the CardID to the shared dispatch `case` AND the observer-count loop (`_SWUSimulObserverCount` … `AddTrigger`), and run the SIBLING's own test files with yours. Grep the OTHER cards' wording first: `docker exec … php -r` over `$textData` with a regex finds every card sharing a phrase in seconds (it found Gideon, and Relentless for Rose Tico).
- **A shared helper's default pool can be wrong for the whole family.** `GiveTokenUpgrade`'s `friendlyOnly` is side `'my'` (SELF-ONLY): "a friendly unit" in Team Suns silently dropped the teammate for Gideon/Bo-Katan until a Team Suns section on the NEW card found it. Fix at the family's own reaction (`GideonExpReaction` → `SWUOfferUnitTarget` side `'friendly'`), not by flipping the helper default (80 callers, many "you control"). Side vocabulary: `'my'` = self only, `'friendly'` = team-wide, `'their'` = opponents (team-aware), `'any'` = whole table.
- **Define the keyword before writing its test.** I assumed Bolster "gives Experience to the least-HP unit on entry"; it is "when ANOTHER friendly unit enters, you MAY defeat this unit → N Experience to the newcomer". Read `keywords/<Kw>.md`'s header comment first — and note that a keyword that DEFEATS its host is a free dispatch-path test (Rose Tico's When Defeated via her own Bolster).
- **"Any number of times" / loops:** `SWUQueueInherit` returns false on an empty pool, so a payoff handler that readies and then calls the same offer function again IS the loop; gate each offer on there being something to gain (exhausted resource — Asajj's precedent) or it never ends sensibly. Within ONE request a purged discard entry stays a tombstone: the second offer's index is `myDiscard-1`; after `SimulateRequestBoundary` it compacts to `myDiscard-0`.
- **"The next event … loses all abilities":** the blanking seam is the `$eventBlanked` block in `ActivateCard`'s event branch (SOR_089 Relentless, SEC_046 Galen). A per-player flag in GlobalEffects, tagged with `$gTurnNumber`, consumed at the next event and swept at `RegroupPhaseStart`, is the whole card. "Next" = after the effect exists, so a When Defeated resolving INSIDE the killing event does not blank it (own section). Two expiry layers (tag + sweep) are each individually redundant — document it, prove both-removed reds.
- **A window the CR never defines may still be defined by ANOTHER card in the engine** (Osha "When Attack or Defense Ends": the CR has no Defense-Ends rule, I deferred it — then the owner pointed at the Advantage token, whose "attack or defense ends" text plus the official Advantage ruling 07/21/2026 ("Attack Ends/Defense Ends trigger at the same time as combat damage") gave the timing). Before deferring a window, grep the card-specific rulings AND the TOKENS' text for the same phrase. Built as `$onDefenseEndAbilities` + `_SWUCollectDefenseEndTriggers` (CombatLogic.php), which mirrors the attacker side including the dead-unit rule (CR 16.c).
- **⚠ A trigger owned by the NON-ACTIVE seat must not go through `FlushEntryTriggerBag`** — a lone foreign-owned trigger there queues the active player's `SWU_TRIGGER_RESUME` on the foreign queue and the drain spins forever once that seat has an optional pick pending (seen only under `P1OnlyActions`/goldfish — write the section BOTH ways). Park it flat with `FlushTriggerBag` like a defender's When Defeated. And a trigger added AFTER `CollectAfterAttackTriggers` is stranded (that function ends with the entry flush): collect before it.
- **Hangs: use `php -d max_execution_time=20`** to turn a spin into a fatal with the file/line, then a temporary call-count guard in the hot helper (`_parseSWUVars`) that dumps `debug_print_backtrace` once — and `docker exec … timeout 60` around any new section; `TaskStop` leaves the container php alive (`docker exec … pkill -f run-schema-tests`).
- **Fixture traps this batch:** two copies of one unique card trip the Uniqueness rule (use a different unique with the same text for a quantity section); an attacker that trades dies, so index 0 changes — assert the survivor by CARDID, not the dead unit's keyword; an On Attack "you may heal" on the attacker (Rey SHD_046) leaves a pending prompt that must be answered with `-`; a deployed leader sits AFTER native units; teammate/opponent seat frames are `p3GroundArena-0` for every seat but your own.

### ★★ SKY batch-3 retro (2026-12-17, unattended "go batched", 4 BASES: 021/022/027/028) — phase-start bases, the log-source trap, penalty waivers, and fixture/tool traps

- **★★ "When the first action phase starts" bases share ONE hook: `_SWUFirstActionPhaseBases()`** (GameLogic.php, beside JTL_028 Nabat Village; called from `MainPhase()` and from `ActionPhaseStart()` as the no-setup fallback; once per game per player via `SWU_FIRSTAP_BASE_DONE`). A new such base = add its CardID to the `in_array` list + one branch + a `_SWU<Card>FirstActionPhase($owner)` function in its card file. Never a new phase hook per card.
- **★★★ A phase-start/inline ability that DRAWS must NOT set the stored log source.** `SWULogWithSource` SETS `SWU_LOG_SRC`; `_SWUAfterCardsDrawn` reads it, decides "inside a triggered ability" and queues a `SWU_RELEASE_DRAW_TRIGGERS` CUSTOM that nothing drains → a stray pending decision on the seat (`P1NODECISION` read "got type CUSTOM"). Use **`SWULogInlineSource`** (log-only override) for attribution there. Tell: a section asserting `P1NODECISION` after a draw-only effect.
- **★★ Pregame vs SkipPreGame fixtures for a game-START effect.** A real-pregame section (`P1LeaderBase` + `P1Deck:` + `InitChoice: 1` + MulliganNo/ResourceHand steps) can only hold UNIFORM decks (`P1Deck:` with distinct cards is refused; `WithP1Deck:` silently skips the pregame, deck stays 20 / hand 0). Distinct-card sections use `SkipPreGame: true`, which enters MAIN at load — the first-action-phase hook fires AT LOAD, so the prompt/draw is pending before the first WHEN line (no round needed). Do both: uniform-deck real-pregame for the flow + counts, SkipPreGame for WHICH cards. (The older NabatVillage_FirstActionPhaseTiming comment saying SkipPreGame reaches the hook "through round 2" is stale.)
- **★ "Ignore the aspect penalty on X you play" = one line in `SWUAspectPenalty`** (the chokepoint, `$asPilot` aware) calling a card-file predicate — NOT a play-cost modifier. Copy the Nala Se / Mon Mothma shape, guard `!$asPilot && CardType Unit` ("units you play"). "Friendly leader" = **`SWUFriendlyLeaderObjects($p)`** (every undeployed leader slot + team + leader UNITS in play); name = `SWUObjectTitle` (title, never subtitle). Sections: exactly-N-resources boundary vs the un-waived control, a 4-resource control that pays the FULL penalty, "waiver is the penalty not a free play" (leaves the printed cost spent), different name, enemy leader, opponent's Enclave, Leader2, deployed leader unit, Team Suns teammate's leader. Pilot-as-upgrade negative idiom: give an affordable UNIT play and an unaffordable PILOT play, assert `P1NODECISION` — a wrongly-waived pilot would raise the Unit/Pilot prompt.
- **Find fixtures by QUERY, not memory.** One `docker exec … php -r` over `$titleData/$typeData/$aspectData/$costData` (and `$Piloting_Cards` from GeneratedKeywordCode.php) listing units that share a TITLE with a leader gave every fixture in one call (SOR_189 Leia vs leader SOR_009; JTL_197 Anakin vs TWI_012).
- **"You may search … for a card and discard it"** = a YESNO first, then `_topDeckSearchBegin(..., "count:1:must", …)` (a search naming no attribute cannot come up empty, CR v9.0 8.26.1; an empty answer takes the FIRST card), finalizing with `SWUAddToDiscard($p,$id,'DECK')` + `_topDeckPutRemainingToBottom`. One combined prompt lets the player peek before deciding — wrong. No YESNO when the deck is empty. Window-edge sections need DISTINCT cards (pick the 8th, assert the 9th is the new top) → SkipPreGame.
- **"Draw N, then discard N"** (Caretaker Village): "Then" is not "if you do" — prove it with a deck that comes up short (3 damage) and still asks. MZMULTICHOOSE over the WHOLE hand (drawn cards included), carry the cap in the CUSTOM Param and re-clamp, discard highest index first through `DoDiscardCard`; hand ≤ N → discard inline, no prompt.
- **DSL facts:** `WithP{n}Leader2` is for seats 3/4 only — seats 1/2 use the CommonSetup opt `myLeader2:CARDID`. `myhandCardIds:` seeds the hand. A SkipPreGame fixture with `WithTeams: true` needs `WithP3Base/WithP4Base` and `P1>Drain` is a valid no-op WHEN for a load-time effect.
- **Process traps that cost a cycle:** (1) macOS `sed -i` needs `-i ''` — a failed sed in an `&&` chain SKIPPED the suite run and I re-read stale output; check each command's exit before reading results. (2) A mutation referencing a variable not in scope (`$owner` inside a closure without `use`) is a BROKEN probe — it reds 2-seat sections for the wrong reason; re-run with the `use` added and confirm only the intended section reds. (3) The mutation runner must assert `count == 1` on the OLD string — a phrase that also appears in a comment (`"count:1:must"`) failed the assert (good) and needed a longer anchor. (4) New card files need `php SWUSim/DevTools/regen-card-index.php` (the index is TRACKED). (5) I wrote the handlers before the tests this run; the first suite run then surfaced fixture errors instead of a RED — keep tests-first, the mutation pass is a substitute only for proving guards, not for RED.
- **Tracker format differs per set:** SKY's tracker has `## Cards done` (not `### Already Done`); a grep for the heading returned 0 ids and made all 31 mocks look unimplemented. Slice by the REAL heading (`sed -n '/^## Cards done/,/^## Open/p'`) before trusting the diff.

### ★ SKY_035 Grogu retro (2026-12-29) — a clause queued AFTER damage lands behind the triggers that damage raised

- **"Deal N to a unit (and M to a base). <next clause>": pick every target FIRST, then deal it all in ONE handler and run the next clause INLINE there.** The bag a defeat fills is flushed when the damaging handler returns, so anything a LATER continuation queues sits behind it: a friendly When Defeated resolved in the MIDDLE of Grogu's When Played (on a first build that gave both halves) (CR 7.6.8/7.6.11: it must wait). Exception: HMW_185 Ty Yorrick's "+1?" defers the damage, so there the next clause queues behind the question (`_SWUHmw185Decider($player) > 0`).
- **The section that catches it** kills a unit with a CHOOSING When Defeated (SOR_049 Obi-Wan pre-damaged to 2 HP, two other friendlies) and asserts `P1DECISIONTOOLTIP` is still the card's OWN next pick.
- **"Inherit A or B"** = `SWUQueueInherit($p, 'A/B', …)`; read the purged card's traits from `$GLOBALS['gInheritedCardID']` with `_SWUCardHasTrait($p, …)`. A card carrying both traits gives ONE "If you inherit" half, the player's pick (USER RULING 2026-12-29; judge clarification pending).

---

### Test file naming & layout — the `Title_Subtitle` standard (set 2026-07-15)

**One file per card, named by the card's title, holding ALL that card's tests as sections.** Path: `SWUSim/Tests/Cases/{set}/{Name}.md`.
- **Filename = `Title_Subtitle.md`** for unique cards (a unit/leader/etc. with a subtitle) — CamelCase, punctuation stripped: `AdmiralAckbar_AssumeAttackCoordinates.md`. This disambiguates same-name cards — e.g. the two Moff Gideons become `MoffGideon_IndomitableWarlord.md` (ASH_008) and `MoffGideon_RemnantCommander.md` (ASH_097).
- **Filename = `Title.md`** (no subtitle) for cards with no subtitle — most non-unique units, events, upgrades: `ANewOrder.md`, `Vanquish.md`.
- Derive Title/Subtitle from the dictionary's `$titleData` / `$subtitleData` (never memory). `{set}` = the lowercase set dir (`ash`, `sor`, …).
- **Do NOT** prefix with a category (`Act_`, `Adv_`, `Leader_`) or bury the card id (`Act_ASH109_...`) — those old schemes were retrofitted away. The card is identified by its title; the *behavior* goes in the section name, not the filename.

**Multiple tests per file = one file, split into sections.** A file may hold many tests, separated by a markdown `---` rule; each test opens with a single-`#` header naming the behavior (TitleCase). `##` are the section keywords (GIVEN/WHEN/EXPECT); `#//` is a comment. Example:

```markdown
# WhenPlayed_DealsTwoIfBountyHunter
#// ASH_042 — comment/description lines use #// so the only # line is the behavior name.

## GIVEN
...
## EXPECT
...

---

# WhenPlayed_NoBountyHunter_NoEffect
## GIVEN
...
```

A file with no `---` is a single test (name comes from the filename). The parser (`SchemaTestRunner::splitSegments`) splits on `---` and reads each `#` header as the test name; both the direct runner and the regression discover these automatically (`SchemaBasedTest.php` registers one `test_` fn per section). The `zzTestSchemaEditor` "Test" dropdown lists the sections.

**Mechanic / keyword coverage that isn't a single card goes in a shared file, NOT a card file:** rules/token mechanics → `Tests/Cases/core/` (e.g. `Advantage.md`, `CreditToken.md`); keyword mechanics → `Tests/Cases/keywords/` (e.g. `Support.md`, `Hidden.md`, `Pilot.md`, `Torpedo.md`, `LeaderPilot.md`, `BountyUpgrades.md`). A test that exercises one specific card's ability belongs in that card's `Title_Subtitle.md`, even if it also demonstrates a keyword.

Use the standard DSL format:

```markdown
## GIVEN
P1LeaderBase: LEADER_ID/BASE_ID
P2LeaderBase: LEADER_ID/BASE_ID
SkipPreGame: true
WithP1GroundArena: UNIT_ID:1:0    # status 1=ready, 0=exhausted; last field = damage

## WHEN
- P1>PlayHand:0
- P1>AnswerDecision:myGroundArena-0

## EXPECT
P1GROUNDARENAUNIT:0:SHIELDCOUNT:1
P1BASE:EPICUSED
```

**Status convention (CRITICAL — easy to get backwards):** everywhere a unit/resource status appears — GIVEN specs *and* the engine's `Status` field — **1 = ready, 0 = exhausted**. There is NO "2". `_parseUnitSpec` reads `ready = (intval(status) === 1)`; `OnReadyCard` sets `Status=1`, `OnExhaustCard` sets `Status=0`. (The `:READY` / `:EXHAUSTED` assertion keywords are unaffected — those are words, not numbers.)

**GIVEN directives cheat sheet:**
- `WithP1GroundArena: CARD_ID:status:damage[:turnEffects]` — **status: 1=ready, 0=exhausted**; optional 4th field = `~`-delimited active TurnEffects on the unit (e.g. `SEC_098:0:3:LOF_045~SENTINEL^SEC_041` — a granted Restore + Sentinel). Player-facing/registry tokens only; the engine's `SWU_*` backend flags aren't set this way.
- `WithP1Resources: N` or `WithP1Resources: N:CARD_ID:status` or `N:CARD_ID:status,M:CARD_ID:status` — **status 1=ready, 0=exhausted**
- `WithP1Hand: CARD_ID` — card in hand. **MULTI-VALUE directives** (`WithP1/2Hand`, `WithP1/2Discard`, `WithP1/2GroundArena`, `WithP1/2SpaceArena`, `WithP1/2*ArenaUpgrade`, `WithP1/2Deck`) take EITHER one spec per repeated line OR a **bracketed, whitespace-separated array on one line**: `WithP1Deck: [SOR_225 SEC_080 SOR_128]`, `WithP1GroundArena: [SOR_095:1:0 SEC_098:0:3:LOF_045]`. **⚠ Still NOT comma-lists** — `WithP1Deck: A,B,C` creates ONE card whose CardID is the literal `"A,B,C"` (silently breaks draw/mill tests). Use the bracket form or repeat the line.
- `P1LeaderBase: LEADER_SPEC/BASE_SPEC` — LEADER_SPEC can be `SOR_014:1:1:1` (ready:deployed:epicUsed bits). **⚠ The `:1:1:1` deployed bit sets the leader's *flag* only — it does NOT create the deployed leader-unit in the arena.** It satisfies "if you control a leader unit" condition checks (`SWUControlsLeaderUnit` reads the flag), but a test where the deployed unit must **attack** (`AttackGroundArena:idx`) or be counted by `GetUnitsInPlay` (a deployed-passive like IG-88's Raid grant) must deploy via `DeployLeader` in WHEN — that creates the real arena unit (at idx 0 of an empty arena; needs ≥5 resources for the Epic Action). Cross-arena trick to dodge index ambiguity: deploy the leader to one arena, put the attacker/recipient in the other. Symptom of getting this wrong: the attack hits nothing (base 0 damage) / the passive doesn't apply.
- `CommonSetup: {base}{leader}/{base}{leader}/{opts}` — **preferred default** over explicit `P1LeaderBase`/`P2LeaderBase` unless the test specifically needs particular leaders. 3-char codes: base = `b`Vigilance / `g`Command / `r`Aggression / `y`Cunning / `n`none; leader = `{aspect}{alignment}`, e.g. `yw`=Cunning+Heroism (Han Solo), `gw`=Command+Heroism (Leia), `rk`=Aggression+Villainy (Vader), `yk`=Cunning+Villainy (Thrawn). Opts block `{myResources:6;myhandCardIds:SOR_095}` — other opt keys: `theirResources`, `myhandCardIds`/`theirhandCardIds` (hand cards; legacy aliases `handCardIds`/`theirHandCardIds` still work), `discardCardIds` / `theirDiscardCardIds` (seed a discard pile), `myBaseDamage` / `theirBaseDamage`, `myLeader:CARDID[:ready[:deployed[:epicUsed[:damage[:indexOverride]]]]]` / `theirLeader:…` (override the code's leader with ANY cardID — e.g. a JTL pilot, no need for `P1LeaderBase`. Optional inline params: `ready` 1/0 · `deployed` 1=deploy as a REAL linked ground-arena leader unit, deployMode='unit' · `epicUsed` 1 · `damage` on that deployed UNIT · `indexOverride` (6th) = ground-arena index to insert the deployed unit at, shifting the other `WithP{n}GroundArena` units up (plain deploy appends it LAST) — so `myLeader:ASH_003:1:1:1:2:0` = a ready, epic-used, **2-damage** deployed Baylan leader unit at ground **index 0**, in ONE opt, no separate `WithP1GroundArena` line. `damage`/`indexOverride` only take effect when `deployed=1`. Bare `myLeader:CARDID` is unchanged; leader READY is this 2nd inline field, not a standalone opt. **⚠ `WithP{n}GroundArenaUpgrade: N:CARD` indices address the FINAL arena layout (after the deployed leader is spliced in), so index N targets whatever unit ends at ground index N — INCLUDING the deployed leader itself: to shield/upgrade a deployed leader placed at `indexOverride` 0, use `WithP{n}GroundArenaUpgrade: 0:SOR_T02` (fixed 2026-07-03; previously indices were bracket-relative / leader-excluded, so a deployed leader could not be fixture-upgraded at all).**), `myBase:CARDID` / `theirBase:CARDID` (override the code's base with ANY cardID — the code's base letter still picks the color, but the actual base card is swapped; **needed for any non-canonical base**: the 5 color bases are all 30HP no-ability, so a base with different HP — 25/26/27/28/34/35 — or an ability/Force trigger/starting-hand mod CANNOT be stood in for by a color letter), `myLeaderDeployed:true` / `theirLeaderDeployed:true` (deploy leader as a real ground-arena leader unit, DeployedUniqueID-linked), `myLeaderDeployedPilot:true` / `theirLeaderDeployedPilot:true` (attach leader as a Pilot upgrade onto the player's FIRST friendly unit — make that unit a Vehicle host), `myLeaderEpicUsed` (+ `their`). NOTE: there is no board-less "deployed flag" and no standalone `LeaderReady`/`LeaderIndexOverride` opts — a deployed leader is a real, `DeployedUniqueID`-linked unit placed via the inline `myLeader:…:deployed:…:index` form (or `myLeaderDeployed`/`myLeaderDeployedPilot`). The opts block may be written **multiline** (one `key:val;` per indented line, closing `}` on its own line) — the brace-folding parser treats it identically to inline, and multiline is the preferred style for blocks with several opts. ⚠ **Every player needs a VALID leader code** — `nn`/`nnn` ("no leader") is rejected with `unknown leader code 'nn'`; for an auto-passing opponent just use any real code (e.g. `rrk`). Implies `SkipPreGame` — so CommonSetup is **incompatible with the pregame draw-6 simulation** (`SkipPreGame: false` + `ResourceHand` pregame actions that derive hand/resource/deck counts); the 3 such tests (`jtl/Colossus_DrawsOneFewer`, `jtl/NabatVillage_DrawsThreeMore`, `win_con/SimpleFullGame`) stay on explicit `P1LeaderBase`. Because it picks an aspect-matched leader/base, cards play at their **printed** cost (no off-aspect penalty) — see fixture-aspect note below. ⚠ **CommonSetup with NO `myResources` opt gives few/zero ready resources, so a test that plays a card from hand silently no-ops** (the card stays in hand, no error). Whenever the WHEN includes a `PlayHand`, set `{myResources:N}` ≥ the card's cost (Sidon JTL_213 cost real debug — `TestSchemaStep` showed the card still in hand and `pending:[]`).
- `P1OnlyActions: true` — P1 gets back-to-back actions; P2 auto-passes after each P1 action. Expands to `WithInitiativePlayer: 2` + `WithInitiativeClaimed: true` + `WithActivePlayer: 1`. Use this when the test only needs P1 to act and P2 should never interject. **Do NOT use `WithInitiativePlayer: 2` + `WithInitiativeClaimed: true` without also setting `WithActivePlayer: 1`** — otherwise P1's first `PlayHand` is blocked by ActionMap's turn-player check.
- **When the OPPONENT must actually act** (events targeting your units, reactive/On-Defense triggers — common in Phase 7), do NOT use `P1OnlyActions` (it makes P2 auto-pass). Set `WithActivePlayer: 1` and leave initiative **unclaimed** (omit `WithInitiativeClaimed`), so the turn alternates normally: `P1>action` → turn swaps to P2 → `P2>action` → back to P1, etc. The player holding *claimed* initiative is the one that auto-passes, so claiming defeats genuine alternation. Drive the exact `P1>… / P2>…` sequence yourself (each action swaps the turn player), and end with consecutive passes to reach regroup. Verify the alternation through `TestSchemaStep` before trusting the WHEN block — a mis-ordered turn just silently no-ops.

**WHEN commands cheat sheet:**
- `UseLeaderAbility` / `UseBaseAbility` / `DeployLeader`
- `PlayHand:idx` / `AttackGroundArena:idx:target` / `AttackSpaceArena:idx:target`
- `Pass` / `Claim` / `ResourceHand:idx` / `ResourcePass`
- `SmuggleResource:idx`
- `AnswerDecision:value` — feeds `$lastDecision` to the next pending DQ entry. Multi-select (MZMULTICHOOSE) answers are `&`-delimited: `AnswerDecision:mz-0&mz-1`.
  - **`MZMAYCHOOSE` ("you may" target):** answer with the **explicit target mzID** to take it, or `AnswerDecision:-` to **decline** (NOT `:NO`). Unlike a mandatory single-target (which auto-`PASSPARAMETER`s), a may-choose with one legal target still needs an explicit pick — there is no auto-resolve.
  - **`OPTIONCHOOSE`:** answer with the **label verbatim**, e.g. `AnswerDecision:Ground`. ⚠ **Option labels MUST be single-token (no spaces)** — the `DecisionQueue` constructor does `explode(" ")`, so a multi-word `Param` is truncated at the first space (`"Draw&Discard and heal 3"` stores as `"Draw&Discard"`). Tests still pass (handlers key on the *answer*, not the param) but the live UI shows truncated labels. Use single words (`Draw&Discard`, `Play&Discard&Leave`) and put detail in the tooltip.
- **Two-entry-trigger ordering:** a unit with an *entry-active* keyword (**Shielded** gives a shield on entry, **Ambush** attacks) **and** a WhenPlayed has TWO entry triggers. `FlushEntryTriggerBag` first queues a "choose trigger to resolve" `MZCHOOSE` — answer it with `AnswerDecision:EffectStack-N` (the entries are added WhenPlayed-first, so `EffectStack-0` = the WhenPlayed) *before* the WhenPlayed's own YESNO/target answers. Passive keywords (Sentinel/Overwhelm/Grit/Raid) do NOT add an entry trigger, so they need no ordering step. (Reference: `CountDooku_DefeatsLowHpUnit.md`.) **⚠ An entry keyword with no valid target adds NO trigger** — e.g. **Ambush with no enemy unit to attack** is skipped, so a card with `Ambush + WhenPlayed` played into an empty enemy board has only ONE entry trigger and goes STRAIGHT to the WhenPlayed decision (no ordering MZCHOOSE). Verify the real sequence via `TestSchemaStep` before adding an `EffectStack-N` answer — feeding `EffectStack-0` to the WhenPlayed's own MZMAYCHOOSE silently mis-answers it (treated as a non-matching pick → the effect no-ops). Reference: SOR_183 played into an empty board.

**EXPECT assertions cheat sheet** (the runner is the source of truth — when in doubt, re-derive with `grep -oE "preg_match\('[^']+'" SWUSim/Tests/Framework/SchemaTestRunner.php`):
- `P1BASEDMG:N` / `P2BASEDMG:N`
- `P1GROUNDARENACOUNT:N` / `P1SPACEARENACOUNT:N`
- `P1GROUNDARENAUNIT:idx:CARDID:X` / `:SHIELDCOUNT:N` / `:DAMAGE:N` / `:POWER:N` / `:HP:N` / `:READY` / `:EXHAUSTED` / `:UPGRADECOUNT:N` / `:UPGRADE:n:CARDID:X` / `:HASKEYWORD:Kw` / `:NOTKEYWORD:Kw` / `:KEYWORDVALUE:Kw:N` (stacked Raid/Restore/Exploit total)
  - **`UPGRADECOUNT` counts ALL subcards — Shield (`SOR_T02`) and Experience (`SOR_T01`) tokens too**, not just "real" upgrades. A unit with a Lightsaber + a Shield is `UPGRADECOUNT:2`. To assert upgrades on a unit that also has tokens, use `SHIELDCOUNT` (filters `SOR_T02`) and/or a specific `UPGRADE:idx:CARDID`. `HASKEYWORD`/`NOTKEYWORD` dispatch to the real `HasKeyword_<Kw>($obj)` (incl. suppression/grant/conditional layers).
- `P1SPACEARENAUNIT:idx:...` — same fields
- `P1LEADER:READY` / `:EXHAUSTED` / `:DEPLOYED` / `:NOTDEPLOYED` / `:EPICUSED` / `:EPICAVAILABLE`
- `P1BASE:EPICUSED` / `P1BASE:EPICAVAILABLE`
- `P1RESCOUNT:N` / `P1RESAVAILABLE:N` / `P1HANDCOUNT:N` / `P1DISCARDCOUNT:N`
- `P1DISCARDUNIT:idx:CARDID:X` / `:MODIFIER:X` / `:FROM:X`
- `P1DECKCOUNT:N` / `P1DECKTOPCARD:CARD_ID`
- `P1NODECISION` / `P1HASDECISION`
- `PHASE:X` / `PHASEISNOT:X` / `INITIATIVECOUNTER:X`
- `EFFECTSTACKCOUNT:N` / `EFFECTSTACKHAS:TriggerType`
- `LOGCONTAINS:text` / `LASTLOGCONTAINS:text` — substring match against game log entry text
- `P1WIN` / `P2WIN`

For batches: order tests so that simpler/standalone cards come before tests that depend on other batch cards being implemented.

**Scope — test what's NEW, not the engine.** Core mechanics are already covered generically by the suite: leader deploy + unit-side stats (`GrandAdmiralThrawn_Deploy.md`), below-threshold deploy no-op (`Palpatine_Deploy_BelowThreshold_NoOp.md`), basic attack/damage, resourcing. Don't write a per-card deploy or below-threshold test just because the card has those mechanics — only test the card's *distinctive* behavior. A standalone-mechanic test that passes RED-check on the first run is a signal the shared infra already covers it; drop it. **Exception — negative/absence guards.** A test asserting an effect does *not* happen (e.g. "non-Force host grants no debuff", "friendly unit is unaffected") legitimately passes pre-implementation, because nothing implemented yet = no effect. Keep it: it stays meaningful as a guard once the positive case exists. Distinguish "redundant — engine already does this" (drop) from "asserts an absence" (keep, expect green early). **And a behavior-CHANGE guard:** when your work changes engine *timing/cleanup* rather than adding a visible effect (e.g. an effect that used to linger now expires at attack/phase end), the whole suite stays green either way — so add a test that **would FAIL under the old behavior** to prove the change actually fires. (SOR_217: a base-damage-only test passes the buggy lingering version; only asserting `POWER:<base>` *after* the attack proves the attack-end expiry ran.)

**Standard fixture library — reach for these before inventing a filler.** All are **vanilla** (blank text box) unless flagged, so none carry a `WhenDefeated` trigger that could block `PlayHand` (see #2) — they're safe to drop in, attack with, or kill. Pick by the dimension the test stresses (arena, HP extreme, big body, keyword, upgrade):

| Role | Card | Stats | Traits / notes |
|------|------|-------|----------------|
| Ground baseline — **Heroism** | SOR_095 Battlefield Marine | 3/3 | Rebel, Trooper |
| Ground baseline — **Villainy** | SEC_080 Imperial Dark Trooper | 3/3 | Imperial, Droid, Trooper |
| Ground glass cannon — **Heroism** | LAW_180 Inspired Recruit | 3/**1** | Rebel, Trooper (dies to any damage) |
| Ground glass cannon — **Villainy** | SOR_128 Death Star Stormtrooper | 3/**1** | Imperial, Trooper (dies to any damage) |
| Ground HP wall — **Heroism** | SOR_046 Consular Security Force | 3/**7** | Rebel, Trooper (survives big hits) |
| Ground big body — **neutral** | LAW_124 Industrious Team | 4/7 | Underworld, Bounty Hunter. ⚠ **Has a WhenPlayed** — drop in via `WithP*GroundArena` only, NEVER `PlayHand` (safe to kill: no WhenDefeated) |
| Space baseline — **Heroism** | SOR_237 Alliance X-Wing | 2/3 | Rebel, Vehicle, Fighter |
| Space baseline — **Villainy** | SOR_225 TIE/ln Fighter | 2/**1** | Imperial, Vehicle, Fighter |
| Space big body — **neutral** | JTL_069 Munificent Frigate | 4/7 | Separatist, Vehicle, Capital Ship (vanilla) |
| Keyword — **Shielded** | SOR_207 Crafty Smuggler | 2/2 | gives itself a Shield on entry |
| Keyword — **Sentinel** | SOR_063 Cloud City Wing Guard | 2/4 | |
| Upgrade — symmetric | SOR_120 Academy Training | +2/+2 | |
| Upgrade — HP-only | SOR_069 Resilient | +0/+3 | good for "does +HP keep it alive in combat" |
| Token upgrades | SOR_T01 Experience / SOR_T02 Shield | +1/+1 / shield | |
| Clean event — **neutral** | SOR_251 Confiscate | cost 1 | "Defeat an upgrade." **Neutral aspect** (no off-aspect penalty, any leader affords it) and **fizzles cleanly with no upgrades in play** (no decision). Ideal fixture for testing a "when you play an event" reaction without the event's own effect interfering. |

Notes:
- The ground vanillas double as **trait fixtures**: every Heroism filler is a Rebel/Trooper, every Villainy filler is an Imperial/Trooper; the vehicles cover **Vehicle/Fighter** (for Vehicle / non-Vehicle upgrade-attach restrictions). The neutral big bodies (LAW_124, JTL_069) are Side-agnostic, so they suit either leader without a Side mismatch.
- **Prefer a filler that matches the leader's Side aspect** — Light side leaders → **Heroism** fillers (SOR_095, SOR_237); Dark side leaders → **Villainy** fillers (SEC_080, SOR_225). Mixing sides adds an off-aspect cost penalty (#7) and makes the board unrealistic. Easiest fix when a Villainy-leader test reuses a Heroism filler is a straight swap (SOR_095 → SEC_080, SOR_237 → SOR_225).
- The glass cannon now has a **Side-aligned pair** (LAW_180 Heroism / SOR_128 Villainy, both 3/1); the HP wall (SOR_046) is Heroism-only with no same-stat Villainy vanilla — for a Villainy durable body use the neutral LAW_124 (4/7, GIVEN-only).

**Before writing any test, verify these for every unit used as a test fixture:**

1. **Stats from the dictionary, not memory.** Derive every expected `P1BASEDMG` / `P2BASEDMG` from the array-specific awk lookups above. Never eyeball power values — they are easy to swap.

2. **Units that die must not be in `HasWhenDefeatedAbility`.** Even if the card's handler is not implemented, `FlushTriggerBag` will queue a `RESOLVE_TRIGGER` DQ entry, making `AllQueuesEmpty()` return false. That silently blocks `PlayHand` for both players via ActionMap. Check `GeneratedAbilityStubs.php`'s `HasWhenDefeatedAbility` switch before choosing a unit to kill. **Default to a vanilla filler from the library above** (SOR_095 / SEC_080 / SOR_128) — they have no defeated trigger by construction. (`SOR_189` Leia is also safe to *kill*, but she carries a `WhenPlayed`, so only drop her in via `WithP1GroundArena`, never `PlayHand`.)

3. **"You may" — pick the optional-effect shape by what's optional (do NOT default to YESNO).** Three shapes:
   - **"You may [deal/give/exhaust/defeat/return/heal **a unit**]"** (optional *single-target*) → **`MZMAYCHOOSE`**, ONE pick-or-pass popup — not a YESNO + separate choose. Use `SWUQueueMayChooseTarget(...)` (Step 3c helpers). A "may" target **never** auto-resolves even with one legal target (the player must still be able to decline), and the follow-up handler must no-op on a `'-'` decline.
   - **"You may [pay N / discard / draw — no target]"** → still `YESNO` (e.g. SOR_206 "pay 2, then draw"). **⚠ A YESNO's prompt text lives in the `tooltip:`, NOT the param** — `AddDecision($p, "YESNO", "-", $block, tooltip:"Attack_with_X?")`. The client renders `decision.Tooltip` (underscores→spaces) and otherwise shows a generic **"Please choose Yes or No:"**. Putting the prompt in the param (`AddDecision($p,"YESNO","Attack_with_X?",…)`) leaves `Tooltip` empty → the player sees the useless generic text. Build a unit-specific prompt from the CardID with `CardTitle($obj->CardID)` + `str_replace(' ','_',$title)` (e.g. `"Attack_with_" . str_replace(' ','_',CardTitle($cid)) . "?"` → "Attack with Obi-Wan Kenobi?"). Verify via `TestSchemaStep` — the `pending` entry shows the on-the-wire `tooltip`. (Regression is blind to this — it never renders the popup.)
   - **"Either X or Y" (mandatory branch between two effects)** → `OPTIONCHOOSE` with two labeled buttons (e.g. SOR_189 "Ready a resource" / "Exhaust a unit") — not a YESNO (it isn't a decline).
   Never collapse a genuinely optional effect to an automatic one.

3a. **A unit is often its own valid target — check the source's statline, not just the board.** "Defeat a unit with 4 or less remaining HP" on a 5/**4** unit (Count Dooku) means the source *always* self-qualifies, so the selection is *never* a single-target `PASSPARAMETER` auto-resolve — it's a real `MZCHOOSE`. For any "[verb] a unit with [stat/trait condition]" where the text doesn't say "**another** unit" / "**enemy** unit", verify whether the playing unit itself meets the condition; if so, the test must answer the `MZCHOOSE` (don't assume auto-resolve). Same for "a friendly unit" effects (the source counts).

4. **Leader deploy is free.** Leaders deploy as their epic action — no resource cost. Never add `SWUExhaustResources` to the deploy path. `P1RESAVAILABLE` after a solo deploy should equal the pre-deploy resource count.

5. **Any test where a unit leaves play must assert arena COUNTs for both players, not just indexed fields.** Per-index assertions (`P1GROUNDARENAUNIT:0:CARDID` etc.) structurally cannot detect a phantom extra entry sitting at a higher index — a real bug once survived every indexed assertion and was only caught by `P1GROUNDARENACOUNT:1`. Count assertions are one line each; add them whenever a defeat, sacrifice, or bounce is involved.

6. **Any ability with a cost needs an unaffordable-cost test asserting a full no-op.** Costs include printed additional costs (e.g. Palpatine's "defeat a friendly unit"), epic-action conditions ("if you control N or more resources"), and resource-free conditions like "a card in hand to resource" (SOR_017 Han Solo). Assert that *nothing* happened: source stays `READY` (or `EPICAVAILABLE`), resources unchanged, `P1NODECISION` — the player keeps their action. Reference: `GrandAdmiralThrawn_LeaderAction_Unaffordable.md`, `Palpatine_Deploy_BelowThreshold_NoOp.md`.

7. **A fixture that plays a card from hand must cover that card's aspects — or the play silently fails.** Each unmatched aspect adds +2 to the ready-resource cost (`SWUAspectPenalty`); if the fixture can't pay, `PlayHand` is a silent no-op (arena count stays 0, *no error message*). Prefer `CommonSetup` with a base/leader whose aspect codes match the card (e.g. a Cunning+Heroism card → `yw` Han Solo leader), so the cost stays printed. Only reach for explicit `P1LeaderBase` when the test genuinely needs specific leaders; if you do use a mismatched leader, budget the +2-per-off-aspect into `WithP1Resources`. **⚠ DOUBLE-PIP aspect cards** (`$aspectData` = `"Aggression,Aggression"`, `"Vigilance,Vigilance"`, etc. — the SOR aspect events) have **two** pips of the same aspect, so a fully off-aspect leader/base pays **+4** (two unmatched × 2), not +2. Cover both pips (e.g. an Aggression leader **and** Aggression base) or budget +4 into `WithP1Resources`. Symptom of underpaying: `PlayHand` silently no-ops and your modal/effect never starts (the first decision never appears).

8. **Audit EVERY fixture against the trigger's target filter, not just the intended target.** A unit added for another purpose — a defender/blocker, a stat-buff bystander — can itself satisfy a "you may target a [trait/aspect] unit" filter and become a *second* valid target, breaking a single-target assumption (hit when SOR_066, the unit killing Distant Patroller, was also `[Vigilance]` → had to answer the choose explicitly). Check each fixture's trait/aspect/HP against the predicate.

9. **A `WhenDefeated` trigger collects targets AFTER the dying unit is already cleaned up — survivors reindex.** When the source defeats itself (e.g. attacks into lethal and triggers its own WhenDefeated), the unit is gone from its arena by the time the ability collects, so a survivor that *was* at a higher index shifts down. Answer the choose with the **post-defeat** index (Admiral Motti dies at ground idx 0 → the Villainy unit it readies is `myGroundArena-0`, not `-1`). For attacker-side `OnAttack` triggers the attacker is still present, so no shift there.

10. **Test a "random" effect deterministically by collapsing the random space to one outcome.** A "discard a random card" / "deal damage to a random enemy" / etc. can't be asserted while multiple choices exist — set the board so exactly ONE is eligible. E.g. "each opponent draws a card then discards a *random* card from their hand": give the opponent an EMPTY hand + a 1-card deck, so the drawn card is the only one to discard (SOR_190 Lothal Insurgent). Then `array_rand` over a single index is fixed.

11. **Test leave-play / defeat behavior by PRE-PLACING the end-state board, not by driving the setup actions in the same WHEN.** A test that does `DeployLeader → AnswerDecision → P2 defeats it` couples three subsystems and is fragile (esp. the turn-structure traps below); the deploy/attach is already covered by its own test. Instead seed the exact pre-defeat state and drive only the defeat: e.g. `P1LeaderBase: JTL_001:1:1/...` (leader ready + **deployed flag**) + `WithP1SpaceArena: JTL_T01:1:0` + `WithP1SpaceArenaUpgrade: 0:JTL_001` (the leader-pilot already attached) + `WithActivePlayer: 2`, then `P2>AttackSpaceArena:0:0`. Assert the leave-play result (host gone, leader `NOTDEPLOYED`, counts). Reference: `LeaderPilot_Asajj_HostDefeatedInCombat_ReturnsToZone.md`. **⚠ Fixture subcards are NOT pilots by default:** `WithP*ArenaUpgrade` builds subcards via `GameStateBuilder::Upgrade`, which hard-sets `IsPilot => false`. So any leave-play / capacity logic gated on `IsPilot` won't see a fixture-placed pilot — recognize a leader-pilot subcard by its leader **CardType** (a leader can only be a subcard via Piloting), not the flag. (Caught 2026-06-18 building the leader-pilot leave-play tests.)

12. **In an opponent-must-act test, the OPPONENT must afford its own card too.** Rule #7's aspect/cost check applies to P2 when P2 plays the card that drives the test (e.g. P2's Takedown needs Vigilance from P2's leader/base; P2 needs enough ready resources). A mis-aspected or under-resourced opponent card silently no-ops, so the defeat/effect never happens and the test asserts initial state — looks like an engine bug but is a fixture bug. Symptom: `P2RESAVAILABLE` shows P2's resources unspent.

---

## Gate after Step 2 — self peer-review, then proceed (see the policy at the top)

Do NOT blanket-stop here. Run the **self peer-review** against the CR + game logic + card data (top-of-file policy), confirming for each card:
- The full list of new DSL commands and assertions needed is correct and wired.
- Each test drives the **real execution path** (trace it in the engine code), with stats/costs/aspects derived from the dictionary.
- The implementation plan is clear (shared infra first, then which card depends on which), and any "new" seam is a verified mechanical mirror of an existing one — not a real design choice.

If that gets you to **≥98% confidence**, proceed straight into Step 3 and surface the tests + design in the eventual batch summary so the user can course-correct after.

**STOP and present only the specific card** you can't verify to 98% on your own (ambiguous ruling, a real design choice on new shared infra, or you can't reach confident correctness) — show its tests, the new DSL, and the open question; keep going on the rest of the batch.

---

## Step 3 — Implement

### 3a. Shared infrastructure first

If the batch introduces new shared mechanics (e.g. a new discard field, a new zone interaction, a new decision type), implement those before any card-specific logic. These are the foundation the card tests build on.

Only add what the tests actually require.

### 3b. New DSL commands / assertions

- **New WHEN command** → add `case 'CommandName':` to `SchemaTestRunner.php` switch + `public function commandName()` to `GameTestAdapter.php`
- **New EXPECT assertion** → add `elseif (preg_match(...))` block to `SchemaTestRunner.php` assertion section + expose the property on the relevant Accessor in `GameTestAdapter.php`

### 3c. Card game logic (one card at a time)

> **⚠ Where a card's closures actually go (since the session-95 split).** A card's own registrations — the `$baseAbilities` / `$leaderAbilities` / `$whenPlayedAbilities` / `$onAttackAbilities` / `$customDQHandlers` / … closures for THIS card — now live in the card's own file **`SWUSim/Custom/cards/<set>/<TitleSubtitle>.php`** (create it if the card has no file yet; add to the reprint's earliest-printing file for a reprint), NOT in the monolith. The monolith filenames in the "Where to add it" column below name the **registry / shared mechanism** — treat them as "register into `$baseAbilities`", "register into `$customDQHandlers`", etc., and place that registration in the per-card file. What genuinely still lives in shared files (edit those directly): passives in `GameLogic.php`'s `ObjectCurrentPower`/`HP`, combat hooks in `CombatLogic.php`, keyword-grant switches in `KeywordEffects.php`, cost math in `SWUComputePlayCost`, new `Do*`/`SWUOffer*` helpers, and the `AddTrigger`/`DispatchTrigger` reactive plumbing. The registries are appended-to (order-independent), so a per-card file behaves identically to the old monolith entry. Shared-helper offer families (`SWUOfferUnitTarget`/`SWUOfferBaseTarget`/`SWUOfferDiscard`/`GiveTokenUpgrade`) live in `CardHelpers.php`; use `TraitContains($obj,$trait)` for object-aware trait checks (`_SWUUnitHasTrait` is deleted).

| Ability type | Where to add it |
|---|---|
| **A card that PLAYS another card** ("play a unit from your discard", "play a card from your hand") | **`SWUNestedPlay($player, $mzID, $ignoreCost, $discount)`** in `CardHelpers.php` — NEVER a bare `ActivateCard`. ActivateCard finalises the action itself, and so does the outer effect (an event's `FINISH_PLAY_CARD`, a unit's entry-trigger flush), so the turn swaps twice and the player gets a FREE EXTRA ACTION. There are TWO after-actions and they need different guards: the IMMEDIATE one (the `$gTurnPlayer`/`PASS` save-restore) and the DEFERRED one — if the played card arms an ENTRY TRIGGER a `SWU_TRIGGER_RESUME` is queued and finalises LATER, after the restore. The helper does both. ⚠ This produced FIVE bugs in one week because each fix was invented locally; `DevTools/tests/nested_play_guard_test.php` now fails on any raw `ActivateCard` in a card file. ⚠ EXCEPTION: a leader/base Action that DELEGATES its whole action to the play must call `ActivateCard` directly — there its after-action is the action's only one and the helper strands the turn. ⚠ TESTING: a double after-action is INVISIBLE under `P1OnlyActions` — assert `TURNPLAYER` on an ALTERNATING turn, and for the deferred leg give an opponent HMW_171 Trap Field (it reacts to ANY non-leader ground unit entering play). ⚠ A "play up to N" card HIDES the bug at EVEN counts (the swaps cancel) — test with an ODD number of plays. ⚠ **`SWUNestedPlay` enters at ActivateCard and SKIPS every pre-payment step** — the additional cost (HMW_048 Vernestra), the cost-modifier pickers (Exploit, HMW_125, HMW_049) and the Clone copy choice. For a nested "play a UNIT" use **`SWUNestedPlayUnit($player, $mz, $discount, $grants)`** — the full `SWUBeginPlayCard(unitOnly)` ceremony in a nested frame, with play grants (`enterReady`, `turnEffect`, `shield`, `then`) that survive a deferred play (HMW_204 Nightbrother → Vernestra from the discard, 2026-09-14). Anything done to the played unit AFTER the call returns must move into a grant or `then`, because a cost picker defers the play past the return. ⚠ **"FOR FREE" IS THE OTHER WAY ROUND (HMW_099, 2026-09-15).** Exploit, HMW_125 and HMW_049's "N less each" pickers are cost MODIFIERS, not additional costs, and CR 6.2 step 3.d says a free play bypasses EVERY cost modifier — so a free play must NOT raise them. Use `SWUNestedPlay($p, $mz, true, 0)` (ignoreCost), never `SWUNestedPlayUnit` with a huge discount (that still offers Greater Sarlacc's resource-defeat picker). Only an additional NON-resource cost survives a free play (HMW_048 Vernestra is the lone one today) — if the free pool can contain such a card, that is the case SWUNestedPlay does not cover. Pin it with a Sarlacc section asserting `P1NODECISION` + untouched resources. |
| **Assert `NOEXTRAACTION` on any card that plays another card, attacks from an ability, or runs a reactive trigger** | It asserts no action was closed twice. **It is the only form that works in the ~1834 files using `P1OnlyActions`** — that directive claims initiative so the opponent auto-passes, making a DOUBLE turn swap indistinguishable from a single one, so `TURNPLAYER` is blind there. It is also stronger than `TURNPLAYER` in an alternating fixture, because it sees a STRUCTURAL double close even when the turn ends up correct. ⚠ It means "no second close was ATTEMPTED", which is stricter than "no extra action happened": the DEFERRED leg (a queued `SWU_TRIGGER_RESUME`, typically via an opponent's HMW_171 Trap Field) legitimately attempts one and the gate refuses it — use `TURNPLAYER` on those sections instead. See `SWUSim/docs/action-close-ownership.md`. |
| **★ ONE FUNNEL PER GAME EVENT (SSOT pass, 2026-09-11)** — each was re-implemented at ~20 sites, and every copy drifted | Use these; never the raw zone write they replace. They carry the log line, the observers, the counters and the trigger timing, so a hand-rolled copy is a bug even when its test passes. |
| **Committing a PLAY** (any path that plays a card) | **`SWUCommitPlay($player, $cardID, $logSuffix, $as, $chargeObj)`** — the play line, telemetry, `SWU_CARDS_PLAYED`, one-shot charges, the "first unit / non-unit / Clone / Gambit" flags. ⚠ A path that DELEGATES to ActivateCard must NOT also commit (a smuggled event and every opponent-discard play were counted TWICE); a hand Pilot commits with `$logSuffix = null` (its attach writes the line). Pass `$chargeObj` only if this path's cost APPLIED the charges. |
| **DRAWING a card** ("draw it", "draw a card") | **`DoDrawCard`** · **`SWUFinishTopDeckSearch($player, $peekedIDs, $pick, 'bottom'\|'discard', $revealed)`** for "search … and draw it" (returns `[cardID, handMz]` pairs for the rider) · **`SWUDrawTopCardFront($player, $revealed)`** for "look at the top card … draw it" · else **`_SWUAfterCardsDrawn($player, $drawnMz)`** right after your own move. NEVER a bare `AddHand` for a draw: 9 paths skipped the observers (Axe Woves, JTL_111, LOF_148 Rey) and the counter (LAW_051). ⚠ "Put it into your hand" / "return to hand" is NOT a draw. |
| **Top card of a deck → resource** ("resource the top card of your deck") | **`SWUResourceTopOfDeck($player, $ready = false, $reason = '')`** — first LIVE card, slide animation, "resourced the top card of their deck (source)". ⚠ `'myDeck-0'` is NOT the top card — after an uncleaned removal it is a dead slot (Outlaw Corona's bounty once silently did nothing). `$reason` only for rule refills ("Smuggle slot refill"). |
| **A card INTO a deck** (top / bottom / random bottom / shuffled in) | **`SWUMoveCardToDeck($player, $mzID, $where)`** (from hand / discard / deck, to its OWNER's deck, logged by zone) · **`SWUPutCardsOnDeck($owner, $cardIDs, 'top'\|'bottom'\|'bottomRandom'\|'shuffle', $from)`** for cards already out of their zone (`$from` = `hand`/`deck` hidden count, `discard`/`play`/`revealed` named, `''` = internal staging, no line) · **`SWUMoveChosenHandCardToDeck`** for "then put a card from your hand on the top or bottom" (see the next row). NEVER `new Deck(...)` + unshift. |
| **"…then put a card from your hand back"** (Yoda TWI_004, Leia IC27_008, Vaughn TS26_39) | Carry the chosen hand **POSITION** from the picker, not just the CardID, and move exactly that copy (`SWUMoveChosenHandCardToDeck`). Hand rows have no UniqueID; with two copies in hand the choice matters — a drawn LOF_148 Rey's trigger belongs to the DRAWN copy (★ USER RULING 2026-09-11). Any code that moves a hand card out while draw triggers wait must report it: `_SWUDeferredDrawNoteHandRemoval($player, $ordinal)`. |
| **Starting an Action ability** (leader / unit / base / Epic) | **`SWUBeginActionAbility($player, $cardID, $kind)`** at the dispatch site — it opens the CR 7.6.8 draw-trigger hold and writes "P1 used X's Action". |
| **A PLAYED unit entering play by a path other than ActivateCard** (inline placements: own-discard play, Smuggle) | **`_SWUPlayedUnitEntry($player, $cardID, $newCardMzID, $uid, $fromMz, $resourcesPaid)`** right after placement — the "next unit you play" charges (LOF_180 Ambush, LOF_010 Hidden), the played flags (`SWU_PLAYED_UNIT_<uid>`, `SWU_UNITS_PLAYED_ROUND`, Villainy / FO / Force / Bounty Hunter / Pilot), play-source grants, the paid stamp, pending entry effects. Then `SWUCheckShrinkDefeats()` and a defeated-on-entry check before collecting entry triggers (a unit replayed under SHD_037 Snoke survived at -1 HP). |
| **Whose is this object?** (owner / controller of a card that may not carry the field) | **`SWUObjSeat($obj, $owner = false)`** — the field if > 0, else the seat whose zone holds the object (by identity, no frame). ⚠ `ZoneClasses.php`: Discard / Hand / Deck / Leader / Base carry NO Owner or Controller, and Resources default both to -1, so `intval($o->Owner ?? $player)` on them answers the ACTING player: HMW_060 Rampart asked the defeater, TWI_040 A Fine Addition took an opponent's discard card as the caster's. Arena units always carry both, so `->Controller` is fine there. |
| **A game-log line only some seats may see** ("You drew X") | **`SWULogPrivate($seat, $type, $text)`** / **`SWULogSeats($seats, …)`** — never a hand-built `'P' . $seat` visibility (a seat of 0 writes a line nobody can see; `gamelog_visibility_arg_test.php` fails any computed visibility outside the helpers). A public line is plain `AddGameLogEntry($type, $text)`. Resource lines: `SWULogResourced` ("P1 resourced … (Source)"). |
| Base Epic Action | `$baseAbilities["CARD_ID"]` closure (in the card's `cards/<set>/<Title>.php`; shared `BaseAbilities.php` holds only families/glue) |
| Leader ability | `SWUSim/Custom/LeaderAbilities.php` — `$leaderAbilities["CARD_ID"]` closure. **For the leader (undeployed, front) side ability, prefer the bare base CardID as the key** — `$leaderAbilities["JTL_011"]`, no `:0` suffix. The *deployed* (unit) side's abilities register in the normal `whenPlayed`/`onAttack`/`whenDefeated` registries under `CardID:0` — so the same base CardID cleanly distinguishes the two sides across namespaces (front side = `$leaderAbilities["X"]`, unit side = `$onAttackAbilities["X:0"]`). |
| Timed-ability window — When Played / When Deployed, On Attack, On Defense, When Defeated, On Attack-End, etc. | `SWUSim/Custom/CardDQHandlers.php` — the matching registry (`$whenPlayedAbilities` / `$onAttackAbilities` / `$onDefenseAbilities` / `$whenDefeatedAbilities` / …) keyed **`CardID:0`**. **Every one of these windows uses the `:N` window-index suffix** (`:0` for the card's first/only such window, `:1` for a second window of the same kind). This is the *one* exception to "bare CardID" — the trigger windows are the `:` namespace; leader-front-side abilities and continuation/reactive handlers are bare-CardID/`#N`. |
| Custom DQ handler (post-choice continuation step) | `SWUSim/Custom/CardDQHandlers.php` — `$customDQHandlers["HANDLER_NAME"]`. **Naming (convention v2, `#0`-based, session-51):** a card-specific continuation handler's key is **`CardID#0` for the first step, then `CardID#1`, `#2`, …** — continuations are **ALWAYS `#N`-suffixed, never bare** (`$customDQHandlers["SOR_006#0"]`/`["SOR_006#1"]`/…). The `#N` suffix is the type-marker: **`#N` = "I'm a continuation step inside an ability's resolution"**, which is exactly what distinguishes it from a bare-CardID *reactive trigger type* (AddTrigger row below) and a `CardID:N` *ability-window entry*. **Number continuations `0,1,2…` in order of first encounter, walking the card's abilities `leader front-side → when-deployed → on-attack`** (a continuation shared by several abilities takes the number of the *earliest* ability that reaches it). **Multiple entry points route to the right handler and SHARE a number when the continuation logic is identical** even if cost/parameter differ (Dooku `TWI_005`'s leader + deployed sides both queue `TWI_005#0`; SHD_013). Keep each ability's entry next to its own continuations and order the registrations #0→#1→#2 top-to-bottom (see SOR_006). Cross-card *universal* handlers keep ALL-CAPS descriptive names (`DEAL_UNIT_DAMAGE`, `HEAL_TARGET`, …) — never a CardID. **Three separators, one meaning each:** `:` = ability/trigger **window index** (entry registries, `whenPlayedAbilities["X:0"]`, `["X:1"]` for a 2nd window); `#` = **continuation step** (here, `#0`-based) — *and* an extra reactive trigger type on one card (AddTrigger row); `-` = dynamic TurnEffect value (`"SOR_051-3-3"`). All three namespaces are CardID-keyed and don't collide at runtime. **Because continuations are always `#N` and never bare, a `#N` handler key is now textually distinct from the bare-CardID trigger token / `case` / TurnEffect token, so handler-key references are safe to blind-replace in a rename.** ⚠ When wiring a continuation, **every channel that queues it must carry the `#N`**: the `'CUSTOM'` AddDecision param, the trailing handler arg of `SWUQueueChooseTarget`/`SWUQueueMayChooseTarget`/`SWUOpponentChoosesOwnUnit`/`SWUQueueDefeatUpgrade(thenHandler:)`/`_topDeckSearchBegin(finalizeHandler)`, the indirect `"KEY#0~args"` string, and any `$cardID`-variable handler (`SWUQueueChooseTarget(…, $cardID . '#0')`). A missed channel silently no-ops the step — caught by regression only if the card has a test, so cross-check defined-vs-referenced keys after bulk work. |
| Reactive trigger (`AddTrigger` / `DispatchTrigger`) — a card that arms a delayed/conditional response (on-defeat, on-play-of-X, on-heal, excess-damage, etc.) | `SWUSim/Custom/{GameLogic,CombatLogic}.php`. **The trigger-TYPE string is a third CardID-keyed namespace:** bare **CardID for a card's first trigger type, then `CardID#1`, `#2`** if one card arms multiple distinct trigger types (a reactive trigger is an *entry* — armed and later fired by an event — so it uses the **bare CardID**, unlike a continuation step which is always `#N`-suffixed) — **never** a PascalCase/card-name token (`BlizzardExcess`, `CassianDraw`) or a malformed CardID (`JTL156Attack`). `AddTrigger($player, $type, $cardID, …)` — **`$type` must equal `$cardID`** (or `$cardID#N`); the matching `case '<CardID>':` in the `DispatchTrigger` switch routes it. ⚠ The dispatcher **functions** keep descriptive names (`CassianDrawTrigger`, `ShadowCasterReuseTrigger`) — only the *key strings* are CardID-keyed: `case 'SOR_013': CassianDrawTrigger(...)`. When the same string doubles as a `customDQHandlers` key (Cassian/Kallus), rename both in lockstep. **`SWU_*` GlobalEffect FLAG names keep card-NAMES** (`SWU_KRENNIC_USED`) — separate, intentional, leave them. **Bulk-rename safety net (a mis-map here is invisible to any card lacking a test):** after a sweep, run the two structural checks that don't depend on coverage — (1) **no duplicate `case` labels** in the `DispatchTrigger` switch (`grep -oE "case '[^']+':" \| sort \| uniq -d`); (2) **every `AddTrigger` type == its cardID arg** (extract the 2nd+3rd args, assert equal). These caught Blizzard's `SOR_088`→`JTL_169` mis-map (a sed cascade) that the regression *also* caught only because Blizzard happens to have a test. The full set→CardID sweep + this safety net = session-50; convention recorded in [[swusim-project]]. |
| **Upgrade-granted TIMED / REACTIVE ability** ("Attached unit gains: 'On Attack…/When attacked…/completes an attack…'") | **Mirror the `OnAttackFromUpgrade` scan** — it's a cheap, uniform recipe. (1) declare a new global registry `$onXFromUpgradeAbilities` (add it to the `global …;` line at the top of CardDQHandlers.php); (2) at the matching combat collection point, scan the unit's upgrades and `AddTrigger($actor, 'OnXFromUpgrade', $upgrade->CardID, $hostMzID)` for each upgrade in the registry — `CollectCombatStep1Triggers` for on-attack/**on-attacked** (the latter fires for the ATTACKER, passing the defender mzID), `CollectAfterAttackTriggers` for **on-attack-END** (the surviving-attacker null-check there IS the "and survives" gate); (3) a `DispatchTrigger` case → an `OnXFromUpgradeTrigger($player,$cardID,$mzID)` fn that calls the registry closure; (4) the ability closure keyed by the UPGRADE's CardID. ⚠ For an on-attacked reactive that queues a relative-mzID pick for the actor, route it through an intermediate `CUSTOM` so the pick's `MZCountChoices` runs under the actor (DispatchTrigger restores `$playerID` after the closure). **"When this upgrade detaches → owner takes control":** don't build a new hook — add the CardID to the **SOR_122 Traitorous return-control condition** in `SWUDefeatUpgrade` (one line). Built this session: `OnAttackEndFromUpgrade` (JTL_197 return-to-hand), `OnAttackedFromUpgrade` (JTL_260 attacker steals it), JTL_083 detach-return. |
| **"Can't be [defeated / returned to hand / captured / damaged / exhausted / taken control of] by enemy card abilities"** (SHD_187, TWI_220, JTL_103, LOF_040, LOF_073, SEC_012, LAW_149) | One **`SWUAvoidsX($obj)` helper per verb** (GameLogic.php), each true if `$obj` has the immunity via its own CardID, an attached-upgrade grant (`_SWUUnitHasUpgrade`), or a controller field-passive (`_SWUCountUnitsWithCardID` + `_SWUIsUpgraded`). Gate at the single ability chokepoint for each verb, applied **ONLY for an ENEMY actor** (`$actor !== $obj->Controller`, or `!== Owner` for take-control so returning to owner is allowed): `SWUBounceUnit` / `DoCaptureUnit` / `SWUTakeControlOfUnit` / `OnExhaustCard` (self-exhaust from attacking always passes — actor==controller) / `SWUDealDamageToUnit` (prevents the instance). **Defeat is the subtle one:** gate inside `SWUDefeatUnit` but add a `$fromDamage` param — the 3 HP-based SBA call sites (damage-lethal in `SWUDealDamageToUnit`/`SWUDealSplitDamage`/shrink sweep) pass `true` so "defeated by no remaining HP" (governed by the SEPARATE `SWUImmuneToHpDefeat`) and combat (which never calls `SWUDefeatUnit`) are NOT blocked — only direct "defeat" effects are. ALWAYS add a "combat still kills it" negative guard test. Reference: the 6 `SWUAvoids*` helpers + `SuperheavyIonCannon`-adjacent immunity tests. |
| "Choose up to N" / "each of up to N" multi-select | Use **MZMULTICHOOSE** (do NOT simplify to a single MZCHOOSE). `AddDecision($player, "MZMULTICHOOSE", "{min}\|{max}\|{specs}", $block, tooltip:"...")` where `specs` is the `&`-delimited mzID string; the follow-up `CUSTOM` handler reads the result with `explode("&", $lastDecision)` (skip `"-"`/`""`/`"PASS"` = chose none). Empty target list → return (fizzle), don't queue. Tests answer it with `AnswerDecision:mz-0&mz-1` (the `&` is preserved). Renders in the real UI as green field-selectable units (verify via UI smoke test). Reference: SOR_080 General Tagge (Experience to up to 3 Troopers). **⚠ The modal's "Select All" button only renders when `{max} === candidate count`** (`Core/MZMultiChooseUI.js`) — for an "any number" effect (`max` 99) cap it: `effectiveMax = min($max, count($specs))`, else Select All is silently hidden. **⚠ A scripted `AnswerDecision` does NOT enforce the decision's `{max}` or its offered target set — the harness feeds your answer straight to the handler.** So a test that answers N mzIDs and asserts the *outcome* can pass GREEN even when the engine actually offered only 1 (a live UI would show "up to 1") — a false positive that masks an enumeration/cap bug. Two consequences: (1) **the resolver must validate the answer itself** — re-derive the offered set + cap inside the `CUSTOM` handler and ignore picks outside it / beyond `{max}` (then "answer + assert outcome" tests genuinely guard the offer; reference: `EXPLOIT_RESOLVE` validates against `SWUExploitFodder` and caps at the effective Exploit X); and/or (2) **assert the offered max** in the test rather than only the result. When a "select up to N" card relies on the UI to enforce the cap, you have NOT tested the cap — verify the real offered max via `TestSchemaStep` or harden the handler. **The durable form of (1) is to CARRY THE OFFERED MAX IN THE CUSTOM'S OWN `Param` and re-clamp to it in the resolver** — the offer and the resolution then cannot disagree, and it survives the request boundary. Re-confirmed on HMW_125 The Marauder (2026-08-27): capping the picker at 2 left ALL TWELVE sections green, because the over-choose section was answering seven mzIDs straight into the handler; adding `$offeredMax` to the Param made that same mutation red. **A cap that only exists in the `AddDecision` is not tested by any section that answers it.** (Caught 2026-06-16: a Dooku Exploit-5 test passed by answering 5 token mzIDs while the engine offered only 1, because token units were excluded from the fodder enumeration and the handler defeated whatever it was handed.) |
| "Deal N damage **divided as you choose** among units" (split / divided damage) | **MZSPLITASSIGN** → the universal **`SPLIT_DAMAGE`** handler → **`SWUDealSplitDamage($player, $lastDecision)`** (GameLogic.php). `AddDecision($player, "MZSPLITASSIGN", "{amount}\|{mz1&mz2&…}", $block, tooltip:"...")` + `CUSTOM SPLIT_DAMAGE`; answer/`$lastDecision` is comma-separated `mzID:amount`. Collect targets, `if (empty) return` (fizzle). **Do NOT use the GA `ProcessSplitDamage`** — it deals-and-cleans-up per hit, so a unit killed by its share stales a co-target's mzID (index-shift bug). `SWUDealSplitDamage` is SWU-correct: snapshots target UIDs, applies ALL damage, then resolves defeats in one sweep. **Rules:** divided damage is **simultaneous** (all applied, then defeats resolve) and the **full pool must be assigned** (overkill onto one unit is legal — only fizzles with zero targets); the UI gates confirm on remaining == 0, tests submit a full assignment (`AnswerDecision:theirGroundArena-0:4,theirSpaceArena-0:2`). `MZSplitAssignUI.js` is already `<script>`-included in `NextTurn.php`. References: SOR_135 Palpatine (deal-split), SOR_092 Overwhelming Barrage (buff a dealer, then split its *buffed* `ObjectCurrentPower`). |
| "Heal/distribute **up to N**" (partial-OK split) | Same **MZSPLITASSIGN**, with the **"up to" mode**: param `"{amount}\|{mz1:cap1&mz2:cap2&…}\|UPTO"` — per-target caps (`:cap`) + the trailing `\|UPTO` flag let the player submit with points unassigned (heal *less* than N) and cap each target (e.g. at its current `Damage`, so you can't over-heal). Backward-compatible: no `:cap` → cap = pool; no `\|UPTO` → must assign all (the damage-split default). For a **split-HEAL** (SOR_052 Redemption: "heal up to 8 across units/bases, then deal that much to itself"), the handler heals each via `OnHealUnit`/`OnHealBase` (they clamp at 0 **and** fire the heal animation), and **sums the ACTUAL healed** (read `Damage`/base damage before→after) — "deal that much" reads actual-healed, NOT the assigned amount. Bases are targets via `myBase-0`/`theirBase-0`. Test the over-assign-clamps case (assign 6 to a 2-damage unit → heals 2, self-damage 2). Reference: SOR_052. |
| "You may [target a unit]" (optional single-target) | **MZMAYCHOOSE** — one pick-or-pass popup, via `SWUQueueMayChooseTarget(...)` (see the choose-target helper note below). NOT a YESNO + separate choose. No auto-resolve even for one target; the follow-up handler must no-op on a `'-'` decline. Reference: SOR_010 Vader, SOR_050 The Ghost. |
| "Choose a player / arena / direction" (named options), **or** a mandatory "Either X or Y" branch | **OPTIONCHOOSE.** `AddDecision($player, "OPTIONCHOOSE", "Ground&Space", $block, tooltip:"...")` + a `CUSTOM` handler reading the chosen label from `$lastDecision`. **A decision's Type is opaque server-side** (`answerDecision` just feeds `$lastDecision` regardless), so a new named-choice flavor costs ~nothing server-side — the work is the client UI (a `Core/<X>UI.js` modeled on `NumberChooseUI.js` + a branch in the `UILibraries…js` decision dispatcher + a `<script>` include in `NextTurn.php`). **Option labels render verbatim** (no underscore→space conversion) BUT **must be single-token — no spaces**: `DecisionQueue`'s `explode(" ")` truncates a multi-word `Param` at the first space, so `"Ready a resource&Exhaust a unit"` is stored as just `"Ready"` (SOR_189's labels are a latent display bug). Use single words and carry detail in the tooltip. **Optional card image:** prefix the param with `"@CardID&"` (e.g. `"@{$topID}&Play&Discard&Leave"`) to show the card being acted on above the buttons — `OptionChooseUI` renders leading `@`-segments as images and excludes them from the options (SOR_119 / SOR_192 "look at the top card"). Tests answer via `AnswerDecision:Ground` (bypass the UI). Reference: SOR_221 Outmaneuver ("Ground&Space"), SOR_171 Mission Briefing ("You&Opponent"), SOR_189 Leia (either/or), SOR_192 Ezra ("@CardID&Play&Discard&Leave"). |
| **"Choose two (different modes), in any order"** modal (the aspect events SOR_058/107/155/203) | **NO new decision type / UI** — reuse **sequential OPTIONCHOOSE**: pick 1-of-N → resolve that mode → pick 1-of-(N−1) → resolve. Generic driver **`SWUQueueModalChoose($player,$cardID,$labels,$picksLeft,$block=1)`** (GameLogic.php) emits an `OPTIONCHOOSE` of single-token mode labels + `MODAL_CHOOSE|{cardID}|{picksLeft}|{block}|{labels}`; **`MODAL_CHOOSE`** calls per-card **`_SWUModalResolveMode($player,$cardID,$label)`** (a switch mapping each label to an existing primitive — `GIVE_SHIELD`/`DEAL_UNIT_DAMAGE`/`HEAL_TARGET`/`BOUNCE_UNIT`/`READY_UNIT`/`SWUMillTopCard`/`SWURampResourceReady`/etc.) then queues the next picker at **`$block+1`**. ⚠ **The increasing block is load-bearing for MULTI-STEP modes** (e.g. "a friendly unit deals its power to a non-unique enemy" = dealer→target, 2 sub-decisions): a mode's chained sub-decisions run at block 1, so the next picker MUST be at a higher block or it interleaves between them. (Single-decision modes work at any block.) Labels single-token (`Discard6`/`PowerStrike`/`DefeatUpgrades`), detail in the tooltip. Each mode collects its own targets (filter by remaining-HP / power / unique as the text says) and fizzles cleanly with no target. ⚠ **"Defeat up to N upgrades" must span DIFFERENT units** — `SWUQueueDefeatUpgrade(max:N)` is HOST-SCOPED (one host, up to N of ITS upgrades). For cross-unit, chain N "may defeat 1" flows via the **`thenHandler`** param (`SWUQueueDefeatUpgrade(max:1,min:0,may:true,thenHandler:'NEXT')`; the next link fires at the normal end of `DEFEAT_UPGRADE#1`, re-reading the board so picks span units — SOR_155). **The modal + chained TempZone DOES drive in regression** (single-pick MZMAYCHOOSE per link). ⚠ **Defeated NON-token upgrades go to their owner's discard** — a "defeat 2 upgrades" test's `P1DISCARDCOUNT` = event + 2 (a classic bad-EXPECT trap; tokens are set aside, not discarded). Reference: SOR_058/107/155/203. |
| "Search top N of deck for X, draw/play it" | One-liner on the proven primitives in `GameLogic.php`: `DoTopDeckSearch($player, $n, $filterPredicate, $maxPicks)` (reveal+draw the picks) or `DoTopDeckPlay($player, $n, $filterPredicate, $costBudget [, $maxCount])` (play units free within a cost budget, optional count cap → frontend `cost:N:M`). Predicate is `fn($c) => HasTrait($c,'Rebel')` / `fn($c) => CardType($c)==='Unit'`. Test `AnswerDecision:CARDID` (single) or `CARD1,CARD2` (multi) or empty (none); **fillers must NOT match the filter** so the match set is exactly the intended pick(s). Reference: SOR_084/087/096/104/123/125. **"Search your ENTIRE deck"** (SOR_042 Search Your Feelings) is just `DoTopDeckSearch($p, count(GetDeck($p)), fn=>true, 1)` — peeking the whole deck IS a full search (private to the searcher), and `_topDeckPutRemainingToBottom` reshuffles the rest (a full reshuffle since the whole deck was peeked). No new UI. |
| **Mass-defeat / mass-op over many units** ("Defeat all units", AOE) (SOR_043 Superlaser Blast) | **Snapshot every UniqueID first, then act by UID** (`SWUFindMzByUID` → `SWUDefeatUnit`) so the index shift from each defeat can't stale the loop — same discipline as `SWUDealSplitDamage`. `AnyUnitFilter` across all 4 arenas includes deployed leaders (returned to zone) + tokens; each defeat fires WhenDefeated via the `SWUDefeatUnit` collector. ⚠ **Test discard-count gotcha: a player's OWN defeated units go to THEIR discard**, so an event that defeats both sides puts (event + own units) in the caster's discard and (their units) in the opponent's. |
| **Cross-arena attack** ("This unit can attack units in the [other] arena") (SOR_212 Strafing Gunship) | **NO FSM changes needed** — combat is fully mzID-driven (`ExecuteSWUAttack`/`SWUCombatDamage` resolve `theirGroundArena-N` regardless of the attacker's arena). The ONLY arena-restricted spot is **`SWUGetValidAttackTargets`** — append the cross-arena enemy mzIDs there for the specific card (in the non-Sentinel-restricted path; cross-arena Sentinel/Sabine is an unhandled edge). For a **"while attacking a [arena] unit, the defender gets −X/−0"** rider: ⚠ the `SWU_DEF_DEBUFF_N` marker lives on the **ATTACKER** (SWUCombatDamage reads it from the attacker to cut the defender's counter-power, ~line 558; Jyn SOR_018 precedent), NOT the defender — `AddTurnEffect($attackerMzID, 'SWU_DEF_DEBUFF_2')` when the target is in the cross arena (consumed in combat, one-shot, −0 HP is a no-op). DSL: extend `AttackSpaceArena:idx:G<n>` (the harness feeds the target mzID as the MZCHOOSE answer — no re-validation, so isolate to ≥2 valid targets so the MZCHOOSE is pending). Reference: SOR_212. |
| **Iterative "reveal/do one at a time until you stop or hit N"** (accumulator loop across requests) (SOR_223 Don't Get Cocky) | Carry the running state in the **CUSTOM handler param** (no SWUVar): each step re-queues `HANDLER|{targetUID}|{csv-accumulated-state}` + a `YESNO`. A step does one unit of work (`array_shift` the deck top, log a public REVEAL, append its CardID), then **resolves** if the hard cap (≥N) OR the resource is exhausted (deck empty), else queues the next `YESNO`. Resolve reads the accumulated CSV (sum `CardCost`, apply the effect, `_topDeckPutRemainingToBottom` to return cards shuffled). Test every stop-condition: stop-early, "bust" (over the threshold → no effect), resource-empties-mid-loop auto-stop, and the hard-N cap (answer YES (N−1)× then assert the Nth auto-stops with `P1NODECISION`). Reference: SOR_223. |
| **Passive hook on the OPPONENT playing an event** (surcharge / blank-first-event) (SOR_153 Saw Gerrera: opponent's event costs 2 base damage; SOR_089 Relentless: opponent's first event each round loses all abilities) | Hook **`ActivateCard`'s event branch** (right after the event moves to discard, before `OnPlayEvent`), gated on the EVENT-PLAYER's opponent controlling the source: `_SWUCountUnitsWithCardID(OtherPlayer($player), $cid) > 0`. **Surcharge** = a side-effect at play time (e.g. `SWUDealDamageToBase(2, $player)`) — always payable, NOT a `$playCostFieldModifier` (those are resource-cost only, so no double-charge). **Blank an event** = set `$eventBlanked` and SKIP `OnPlayEvent` (and the alt-cost YESNO); the event still discards. **"first … each round"** = a per-player `GlobalEffects` flag (`SWU_EVENT_PLAYED_ROUND`) set on every event play, checked-before-set, cleared at **RegroupPhaseStart** (the round boundary). Test the "first only" rule with a second event in the same round (P2 event → P1 pass → P2 event) that DOES resolve. Reference: SOR_153, SOR_089. |
| "Put this card into play as a resource" | `SWURampResourceReady($player, $mzID)` (GameLogic.php) — zone-agnostic, moves a card from hand/deck/discard into the resource zone READY. The only per-card work is finding the source mzID: for "put **this** unit/event into play as a resource" (SOR_083 on defeat / SOR_126 event), the card is already in DISCARD when the ability resolves — locate it with `_SWUFindDiscardMzID($player, $cardID)` (returns any non-removed copy; that's correct for simultaneous defeats). |
| **Deck mill** ("discard a card from a deck", "discard N from the defending player's deck") (SOR_047 Kanan, SOR_204 Greedo, SOR_188 Chopper) | **`SWUMillTopCard($player)`** discards the top of `$player`'s deck (to discard, `From:DECK`) and RETURNS the milled CardID (`null` on empty deck) — call it N times for "discard N". **"Defending player's deck" = the opponent** in 2-player (same as IG-88's "defending player"). React on the milled card's properties via the returned CardID: **`CardType($milled)`** — `strpos(…, 'Unit') === false` = "if it's not a unit" (SOR_204 → deal 2 to a ground unit), `strpos(…, 'Event') !== false` = "if it's an event" (SOR_188 → `SWUExhaustResources($defender, 1)`). **"per DIFFERENT aspect among the discarded cards"** = collect `CardAspect($milled)` (comma-split into individual icons) into a SET keyed by aspect string, then `count()` the DISTINCT keys (NOT total mentions — 2 cards each `Aggression` → 1) and `OnHealBase($p,$p,$distinct)`. **Conditional keyword by TRAIT** (Chopper "Raid 1 while you control another Spectre") → a `case` in `GetConditionalKeyword_Raid_Value` with a `HasTrait` loop over `GetUnitsInPlay($obj->Controller)` excluding self `UniqueID` (the existing cases use the aspect helper `PlayerHasUnitWithAspectInPlay` — trait ≠ aspect). Seed/assert decks with `WithP1Deck`/`WithP2Deck` + `P*DECKCOUNT`/`P*DISCARDCOUNT`. References: SOR_047, SOR_204, SOR_188. |
| **Return a card from a discard pile / the resource zone to its OWNER's hand** (SOR_183 Bounty Hunter Crew, SOR_197 Lando) | NOT `BOUNCE_UNIT` (that's arena-only). **Discard → hand:** `SWUReturnFromDiscardToHand($player, $discardMzID)` moves to `$player`'s OWN hand (relative `MZMove(... "myHand")`). For "an event from ANY discard pile to its owner's hand", route by the pile via **`SWUReturnDiscardCardToOwnerHand($player, $mzID)`** — `theirDiscard-N` re-resolves as the opponent's `myDiscard-N` so the card lands in the OPPONENT's hand (the discard pile's player owns its cards, CR 7.5). Collect events with `ZoneSearch('myDiscard', ['Event'])` + `ZoneSearch('theirDiscard', ['Event'])`. **Resource → hand:** `SWUReturnResourceToHand`, or inline `AddHand($owner, CardID:$o->CardID)` per chosen resource. ⚠ **Resource/zone `Owner` is often `0` (unset)** — default to the controller (`$owner = intval($o->Owner ?? 0); if ($owner <= 0) $owner = $player;`), else `AddHand(0)` silently drops the card (the unit's RESCOUNT/COUNT still drops, but HANDCOUNT stays 0 — the symptom). **"Return up to N":** `MZMULTICHOOSE "0|N|{specs}"` → snapshot the chosen objects BEFORE any removal (each removal shifts indices), then mark `removed` + `AddHand` for all, then ONE `CleanupRemovedCards`. References: SOR_183, SOR_197. |
| **Pick among a unit's upgrades / any subcard** ("defeat an upgrade", "defeat any number of upgrades", future captive/subcard picks) | Subcards have NO mzID, so **stage them into the `TempZone` zone** (a per-player `Mode=None` Value zone) to give them real `myTempZone-N` mzIDs — then reuse the normal decision UIs with **zero new client code** (mirrors GA's Exorcise Curses). The generic entry point is **`SWUQueueDefeatUpgrade($player, $tooltip, may:, max:, filter:, min:)`** (GameLogic.php) → host pick (MZMAYCHOOSE/MZCHOOSE/PASSPARAMETER) → `DEFEAT_UPGRADE` resolves the host via `_SWUResolveDefeatUpgradeHost`, which stages the filter-matching upgrades and queues the pick **by `$min`/`$max`**: `max<=1` → `MZCHOOSE` (min≥1) or `MZMAYCHOOSE` (min 0) — these render `myTempZone-N` in the **card-image popup** because `CategorizeMZChooseSpecs` routes `DisplayMode None/Single` specific-card specs to `ShowMZChoosePopup`; `max>1` → `MZMULTICHOOSE` (modal with Select All / Clear). Then `DEFEAT_UPGRADE#1` defeats the picks. **Three rules that make this robust:** (1) **positional map, not CardID re-matching** — stage in `GetUpgradesOnUnit`-index order, stash that index list (`matchIdx`) in a DQ variable, map `myTempZone-N → matchIdx[N]`, **sort the chosen real indices DESCENDING** before `SWUDefeatUpgrade` (index-shift safe; duplicate-safe — identical upgrades never ambiguous); (2) **`window.myTempZoneData` is auto-emitted** once `TempZone` is in `Module: Versions=` (NextTurnRender re-strides itself + the timestamped `GeneratedUI_*.js` gets a `GetZoneData` case; loader auto-picks the newest via `glob(...)[0]`) — no transport hand-patch, but you MUST regen (and a regen can surface a latent schema gap, see the debugging section); (3) **drain TempZone at every exit**, and leave `$playerID` set when queuing the relative-mzID pick (the MZCountChoices gotcha). **`SWUUpgradeMatchesFilter($cardID, $filter)`** is the upgrade predicate (`unique`/`leader`/`cost`, comma-AND'd; empty = any). Reference: SOR_162/SHD_166 (may, single), SOR_251/SHD_262 (mandatory, single), SOR_170 (any number, min 0). |
| **"Choose two. You may choose the same option more than once"** (a REPEATABLE modal — HMW_035 Hunter) | **Do NOT reuse `SWUQueueModalChoose`/`MODAL_CHOOSE`.** That driver deletes the chosen label before the next pick (`array_filter($labels, fn($l) => $l !== $lastDecision)`) — correct for a plain "Choose two", and exactly wrong here. Fork a per-card chain in the card file with the same shape (OPTIONCHOOSE at `$block` + a CUSTOM, next picker at `$block + 1`). **Two rules make it correct: (a) RECOMPUTE the available modes before EVERY pick, from a CUSTOM queued at `$block + 1` so the labels are built at DRAIN time** — pick 1 can attack and remove the last enemy unit, which makes an attack mode illegal for pick 2, and a snapshot taken when the ability started re-offers it and strands the chosen attacker READY (the LAW_065 shape); **(b) filter a fizzle-only mode out of the LABEL LIST rather than letting it be chosen and fail.** When only one mode survives the filter, resolve it without an OPTIONCHOOSE (a one-answer question is the same no-op prompt the house rule already bans). ⚠ The fork was chosen over adding an `allowRepeat` flag because this card needed BOTH changes; one shared-surface flag would not have been enough, and two would have complicated the driver for its four existing callers. |
| New zone input (e.g. `myBase`) | `SWUSim/Custom/CustomInput.php` — new `case` in `CustomWidgetInput` |
| Missing `Do*` helper | `SWUSim/Custom/GameLogic.php` — near other `Do*` helpers |
| "A unit loses <keyword> for this phase" (keyword suppression) | Tag the target with a TurnEffect equal to the **suppressor's CardID** (`AddTurnEffect($mz, "SOR_140")`), and register it in **`$keywordSuppressors`** in `KeywordEffects.php` (`'SOR_140' => ['SENTINEL']`). The generated `HasKeyword_*` calls `SWUKeywordSuppressed($obj, 'KW')` first, so suppression overrides innate/granted/conditional. The bare CardID doubles as the Active Effects UI source. Adding a new "loses X" card = one registry line, **no regen**. |
| **"A unit loses ALL abilities" / "can't gain abilities"** | Use the **`LostAbilities($obj)`** gate in `KeywordEffects.php` — do NOT rely on `HasNoAbilities`, which exists but is **unwired** for SWU (only the play-cost loop + unrelated GA cards read it; grep the *consumers* before trusting it). `LostAbilities` recognizes the sources (extend the list): a "this phase" TurnEffect marker = the suppressor's CardID (e.g. `'SOR_138'`, registered in `$turnEffectRegistry` as `['kind'=>'LOSE_ABILITIES']` and expired centrally by `SWUExpireTurnEffects` — see "Turn-effect registry & durations") **and** an attached lose-abilities upgrade (e.g. `SHD_072`, via `GetUpgradesOnUnit`). It's wired at every ability surface so the unit has none AND can't gain: `SWUKeywordSuppressed` returns `true` for it (one line → ALL keywords off, beating innate/granted/conditional/upgrade), the OnAttack fire point (`CombatLogic.php` `HasOnAttackAbility` check), `SWUUnitActionAffordable` (activated "Action [Exhaust]:" abilities), and the commander/field passive **providers** (`SWUTraitCommanderBonus`, `SWUEnemySnokeCount` — a *source* that lost abilities stops granting; stat buffs to the recipient are NOT abilities, so a unit that lost abilities still *receives* +X/+Y). A lose-abilities **upgrade** (SHD_072) is enemy-targetable — add its CardID to the `SOR_122` case in `SWUGetUpgradeValidTargets` (any non-leader unit, any arena). Reference: SOR_138 Force Lightning, SHD_072. |
| Passive (continuous while-in-play effect) | `SWUSim/Custom/GameLogic.php` — in `ObjectCurrentPower` / `ObjectCurrentHP` overrides, or in `CollectEntryTriggers` for keyword grants. **⚠ Two definitions exist:** the LIVE SWU `ObjectCurrentPower`/`ObjectCurrentHP` are at the TOP of the file (~line 157/203); a DEAD GA fallback (`if(!function_exists(...))`, never declared) sits at ~line 10555. A `case` in the 10555 block is dead code — confirm `grep -n "function ObjectCurrentPower"` and edit/verify only the FIRST (live) one. A card appearing as a `case` only in the 10555 block is **NOT implemented** (this gave a false positive on SOR_230/SOR_161). For "other friendly {trait} units get +X/+Y", use one shared helper called from BOTH live functions, self-excluded by `UniqueID`. ⚠ **NOT `SWUTraitCommanderBonus` for new cards** — it scans only the CONTROLLER's board, so a Team Suns teammate's units get nothing (an open family gap: SOR_242/230, SEC_009, LOF_089, TS26_13, JTL_161, ASH_010 + inline TWI_092/TWI_114). Copy `_SWUIc27034Bonus` (IC27_034, card file): loop `array_merge([$ctrl], SWUTeammatesOf($ctrl))`, COUNT sources (a teammate's copy of a unique source stacks), read the trait with `TraitContains`. |
| Trigger at a phase boundary ("when you ready cards during regroup", "at the start of the action phase") | The phase handler in `GameLogic.php` — `ReadyPhase`, `ActionPhaseStart`, `RegroupPhaseStart`, `DrawPhase`, `ResourcePhase`. Queue the decisions there; auto-advance pauses while any queue is non-empty, so the phase cycle waits for the player. (SOR_193 Millennium Falcon hooks `ReadyPhase`.) |
| Delayed "at the start of the next phase" effect | Arm a `GlobalEffects` flag when the source resolves; consume it in the target phase handler (SOR_017 Han Solo arms `SWU_HAN_DEFEAT_RESOURCE`, consumed in `ActionPhaseStart`). See the delayed-trigger gotcha in 3d. |
| **Combat-hit triggers: "When this unit deals combat damage…" / "…attacks and defeats a unit"** (SOR_085 Rukh, SOR_149 Mace, SOR_133 Seventh Sister, SOR_088) | `SWUCombatDamage` captures a **`$combatCtx`** = `{dealtToBase, dealtToUnit, defenderDefeated, defenderIsLeader, excess}` at the damage-application points (`dealtToUnit` is set ONLY when the hit is NOT shield-absorbed and `$attackPower > 0` — a shield-prevented hit deals no combat damage, so it must NOT trigger; set it in BOTH the Shoot First and normal branches; `defenderDefeated` = `$defenderHP <= 0 && !SWUImmuneToHpDefeat($target)`; `excess = max(0, -$defenderHP)` = the Overwhelm-style overkill). Thread `$combatCtx` through `CollectCombatStep3Triggers` → `CollectAfterAttackTriggers` → **`SWUCollectCombatHitTriggers`**, which `AddTrigger`s the attacker's combat-hit ability into the SAME bag as OnAttackEnd (so it rides the EffectStack flush — decision-based ones like "you may deal 3/excess to an enemy ground unit" defer `SWUAfterAction`). Add a `DispatchTrigger` case per card → a handler (`RukhDefeatTrigger` defeats the still-alive non-leader defender via `SWUDefeatUnit` — note a raw `SWUDefeatUnit` does NOT cascade the defeated unit's own WhenDefeated, fine for these; `MaceReadyTrigger` `OnReadyCard`s the attacker; the "deal N to an enemy ground unit" ones use `SWUQueueMayChooseTarget(..., 'DEAL_UNIT_DAMAGE|N')` over `theirGroundArena`). Ride extra params (excess) through `AddTrigger`'s `extraParams` → `DispatchTrigger`'s `$extra`. **⚠ A GRANTED (non-CardID-keyed) combat-hit trigger** — e.g. SOR_150 Heroic Sacrifice's "this attack, the chosen unit gains 'when it deals combat damage: defeat it'" — can't ride the `switch ($attacker->CardID)` (it's granted to *any* unit via a per-attack TurnEffect marker). Add a marker check AFTER the switch. **But the marker must be a `SWU_DUR_ATTACK` token captured into `$combatCtx` at combat START, NOT read live in `SWUCollectCombatHitTriggers`:** `SWUCombatDamage` runs `SWUExpireTurnEffects('attack')` (line ~638) BEFORE `CollectCombatStep3Triggers` (line ~643), so by the time the collection runs the attack token is already stripped — reading `$attacker->TurnEffects` there finds nothing. Snapshot it where `$combatCtx` is initialized (e.g. `$combatCtx['attackerSelfDefeat'] = (attacker has the SOR_150 marker)`), exactly like `$hasShootFirst` is read into a local early; then the collection checks `$combatCtx[...]`. The granted trigger fires on combat damage to a unit OR base (`dealtToBase || dealtToUnit`); the `DispatchTrigger` handler defeats the attacker (`$attackerMzID`) — no leader exclusion, since "defeat it" defeats the source itself. Reference: SOR_150. **Integration-test a granted keyword via a base epic** — ECL (SOR_022, already implemented) plays a ≤6-cost unit with Ambush; a unit that ALSO has an entry keyword (Rukh = Shielded) then has TWO entry triggers → answer the trigger-order `MZCHOOSE` with `EffectStack-0` first, then the Ambush `YESNO` (the shield resolves and absorbs the ambush counter-damage → attacker ends undamaged). References: SOR_085, SOR_149, SOR_133, SOR_088, `Rukh_ECL_AmbushAttack_Defeats.md`. |
| **Reactive "when an enemy unit is defeated / leaves play"** (SOR_036 Gideon, SOR_015 Boba) **and granted "When Defeated"** (SOR_105 Krell) | All defeat sources funnel through ONE collection point — **`CollectWhenDefeatedTriggers($activePlayer, $defeatedCards)`**, where each `$d['player']` is the defeated unit's **controller** and the unit is still in-array (`removed=true`, pre-cleanup). **The single funnel is `SWUDefeatUnit` itself** (it collects right after the null-check, before cleanup) — so combat step 3 AND every *effect* defeat (the `DEFEAT_UNIT` DQ handler → Takedown SOR_077 / Vanquish SOR_078, sacrifices, shrink-sweeps) all fire WhenDefeated + leave-play reactions automatically. ⚠ **Do NOT also pre-collect in the damage paths** (`SWUDealDamageToUnit` / `SWUDealSplitDamage` once did — removed 2026-06-15); they now just call `SWUDefeatUnit`, which is the only collector, so a direct-defeat effect (no combat, no damage event) correctly triggers Gideon/Boba/Krell. Before this centralization, `DEFEAT_UNIT` bypassed collection and those reactions silently missed on effect-kills. Guard test: play Takedown on an enemy unit and assert the reaction fires (`BobaFett_EnemyDefeatedByEffect_ReadyResource.md`, `GideonHask_EnemyDefeatedWithEvent_GivesExp.md`). Add reactions there via **`SWUCollectLeavePlayReactions($leftCards, $defeated)`** before the flush: for each leaver it sets the **`SWU_ENEMY_LEFT_PLAY`** phase flag on the opponent (cleared at `RegroupPhaseStart`; set here in step 3 *before* `CollectAfterAttackTriggers`, so a unit the attacker just defeated counts for an OnAttackEnd "if an enemy left play this phase" check), and `AddTrigger`s the observers — a Gideon (SOR_036) controlled by the opponent → `GideonExp`; Krell's grant (the leaver's controller has SOR_105 in play AND the leaver isn't Krell — `"each OTHER friendly unit"`) → `KrellDraw`. Each reaction gets a `DispatchTrigger` case → a function that queues its decision (MZCHOOSE/YESNO). For "leaves play" broader than defeat (bounce, capture), also call `SWUCollectLeavePlayReactions(…, false)` + `FlushTriggerBag` from **`SWUBounceUnit`** (and any other leave-play primitive) — defeat is only one way to leave play. **Leader-side reactive abilities are active ONLY while the leader is undeployed** (`_SWULeaderReadyUndeployed($player, $cardID)` — checks leader-zone CardID + `!Deployed` + `Ready`); once deployed, the unit-side (`deployTextData`, e.g. Boba's OnAttackEnd) replaces them, so the two never both fire. "Ready up to N resources" = `SWUReadyResources($player, $n)` (resources are fungible → auto-ready N exhausted, no choice). **An "always-yes" optional reaction** ("you may exhaust this leader; if you do, ready a resource" — Boba; like SLT SOR_083's "may put into play as a resource") should **auto-resolve with NO prompt, but only when it benefits the player** — gate it at collect time (`SWUResourceCount($p) > SWUResourceCount($p, true)` = an exhausted resource exists) and skip entirely when there's nothing to gain (don't pay the cost / don't ask). Confirm with a "full resources → no-op, leader stays READY" guard test plus a bounce-trigger test (use Waylay SOR_222). References: SOR_036, SOR_105, SOR_015. |
| **Reactive "When you play an event / a card" (own-play reaction)** (SOR_182 Bossk: play an event → may deal 2 to a unit; SOR_143 Fighters for Freedom: play another [Aggression] card → may deal 1 to a base) | **Mirror the existing opponent-play collector, don't invent new dispatch.** There is already `SWUCollectOpponentPlayReactions` (TWI_210) wired at the three play sites. Add the own-play twin **`SWUCollectOwnPlayReactions($playingPlayer, $playedCardID, $playedUID=0)`** (GameLogic.php) and call it right next to each `SWUCollectOpponentPlayReactions` call — **`CollectEntryTriggers`** (unit entry; pass the played unit's `$obj->UniqueID`), **`CollectWhenPlayedAsUpgradeTriggers`** (upgrade; UID 0), and the **event-branch block-5 handler** (`$customDQHandlers["TWI_210"]`; UID 0). This gives identical, proven coverage (incl. discard plays that route through `ActivateCard`) for free. The collector reads `CardType($playedCardID)`/`CardAspect($playedCardID)` and `AddTrigger`s each friendly observer in `GetUnitsInPlay($playingPlayer)` (event-filter for Bossk, Aggression-aspect-filter for FFF) → a `DispatchTrigger` case → a reaction fn using `SWUQueueMayChooseTarget`. **"another [X]" self-exclusion = `$uid !== $playedUID`** (the just-played unit doesn't trigger its own copy; events/upgrades pass UID 0 so they never self-exclude). Bossk's "a unit" always self-qualifies → no no-target fizzle. Test with a 2nd copy of the reactive card as the "another [Aspect]" fixture (doubles as the self-exclusion proof — exactly ONE trigger) and Confiscate (neutral event) as the clean event / non-Aggression guard. References: SOR_182, SOR_143. |
| **Cross-player decision: "an opponent chooses … during YOUR action"** (SOR_040 Avenger / SOR_041 PotDS: opponent defeats their own unit; SOR_187 I Had No Choice: opponent picks among a caster-chosen set; SOR_233 I Am Your Father: opponent YESNO branch; SOR_145 K-2SO: each-opponent OPTIONCHOOSE; SOR_174 Smoke and Cinders: each player keeps N) | **`MZCountChoices`→`MZZoneCount` resolves `my`/`their` via the GLOBAL `$playerID`**, so a relative-mzID decision queued for the OPPONENT must be validated under `$playerID = opponent`. Two routing rules make this robust: (1) **`ExecuteStaticMethods` does NOT save/restore `$playerID` around a `CUSTOM` handler** (line 81) — so a CUSTOM can leave `$playerID = opp` for the next decision's validation — **but `DispatchTrigger` DOES restore it** after a WhenPlayed/OnAttack/WhenDefeated closure (line ~2420). **⇒ A trigger closure must queue the cross-player work via an intermediate `CUSTOM`, never inline** (events in `OnPlayEvent` don't restore, so inline is fine there, but the intermediate CUSTOM works uniformly). (2) **Leave `$playerID = opp` on return** when you queue the opponent's relative-mzID `MZCHOOSE`/`MZMULTICHOOSE`. **Forced single-target cross-player → resolve SYNCHRONOUSLY** (a cross-player `PASSPARAMETER` auto-resolve is fragile — cf. SOR_167); collect under `$playerID=opp`, and on count==1 just call the effect directly. Reusable helpers: **`SWUOpponentChoosesOwnUnit($caster,$nonLeader,$tooltip,$handler)`** + universal **`OPP_DEFEAT_OWN_UNIT|{nonLeader}`** (opponent defeats one of THEIR units — 0 no-op / 1 synchronous / 2+ MZCHOOSE). **"opponent picks among a CASTER-chosen set"** (SOR_187): carry the chosen units by **UniqueID** (stable across perspective + mutation), re-resolve to opp-perspective mzIDs under `$playerID=opp`, leave it set; map the answer back by UID in the follow-up. **Cross-player YESNO** (SOR_233) needs NO `$playerID` care (no relative mzIDs) — just `AddDecision($controller,"YESNO","-",1,tooltip:…)` + a `#1` continuation carrying `{caster}|{targetUID}`. **`SWUDiscardCards($p,n)`** already makes `OtherPlayer($p)` discard; **`SWUKeepNDiscardRest($p,$keep,$tip)`** (each player keeps N — `CleanupRemovedCards` first so spec mzIDs match compacted indices, queue opponent's before caster's so `$playerID` is left = caster). New leave-play primitive **`SWUUnitToBottomOfDeck($p,$mzID)`** (sibling of `SWUBounceUnit`). **All these cross-player shapes drive cleanly in regression within ONE action** (see the regression-divergence note). References: SOR_040/041/187/233/145/174. |
| **"Attack with a unit. Then (you may) attack with another"** (chained / sequential attacks — SOR_009 Leia, SOR_103 Rebel Assault) | The first attacker is chosen normally; the follow-up handler **arms `SetSWUVar('SWU_CHAINED_ATTACK', "{rebelOnly},{mayDecline},{bonus},{excludeUID}")`** (comma-delimited — see the SWUVar gotcha) then calls `BeginSWUAttack`. The chained attack must fire **after the first attack's FULL trigger resolution** (so it nests correctly when the first attacker is e.g. the deployed Leia, whose own OnAttackEnd chain must resolve first). This rides the **EffectStack `SWU_TRIGGER_RESUME` stack-empty handler**, NOT the flat `FlushTriggerBag`: `CollectAfterAttackTriggers` flushes after-attack triggers via **`FlushEntryTriggerBag`** (the EffectStack path — the flat path queues sibling triggers that *interleave*), and the resume's stack-empty branch fires `ChainedAttackTrigger($spec)` → `SWUQueueAnotherAttack(...)` → `CUSTOM CHAINED_ATTACK|{bonus}` (one-shot `SWUAddAttackPowerBonus` + `BeginSWUAttack`), **re-queuing a resume** so the next attack also defers `SWUAfterAction`. If no trigger flush queued a resume (first attacker has no OnAttackEnd), `CollectAfterAttackTriggers` queues a bare resume when the var is set. This handles arbitrary nesting AND a *declined* optional OnAttackEnd (the chain still fires). The deployed-leader OnAttackEnd side ("you may attack with another") calls `SWUQueueAnotherAttack` directly (already in a post-attack trigger context). Note `CollectAfterAttackTriggers` only ever holds the single OnAttackEnd (WhenDefeated was flushed separately), so the EffectStack 2+ MZCHOOSE-ordering path is never hit. "More units than the **defending player**" (IG-88 SOR_012's conditional +1/+0) = the opponent in 2-player, so resolve it before the target is chosen. References: SOR_009, SOR_012, SOR_103, `RebelAssault_PicksLeia_NestedChain.md`. |
| **"Isn't defeated by having no remaining HP" (deployed-leader HP-defeat immunity)** | There is NO single SBA — HP-defeat happens at **5 sites**: both spots in `SWUCombatDamage` (`$attackerHP<=0` / `$defenderHP<=0`), `SWUDealDamageToUnit`, `SWUDealSplitDamage`'s sweep, and `SWUCheckShrinkDefeats`. Add one predicate (`SWUImmuneToHpDefeat($obj)`) and gate ALL FIVE with `&& !SWUImmuneToHpDefeat(...)`. Tie the window to the phase via `GetCurrentPhase()` — e.g. Chirrut SOR_004 is immune while `GetCurrentPhase() !== 'RGS'`; at regroup `RegroupPhaseStart` runs `SWUCheckShrinkDefeats` **while the phase is `'RGS'`** (confirmed: `SetCurrentPhase('RGS')` precedes the handler), so immunity lifts and he's swept then. This is HP-defeat only — a "defeat target unit" effect still works. **Test the interaction with "for this phase" debuffs:** `RegroupPhaseStart` expires `SWUDEBUFF_`/`SWUBUFF_` **before** the sweep, so a unit shrunk to lethal during the action phase (and kept alive by the immunity) can *survive* regroup if the debuff's removal lifts its damage back below HP (Chirrut + Open Fire 4 dmg + Make an Opening −2/−2 → lives). Reference: SOR_004. |
| **"This unit can't be attacked [while condition]"** (SOR_142 Sabine Wren: protected while ≥3 aspects among other friendly units, unless she has Sentinel) | Exclude the unit from **`SWUGetValidAttackTargets`** (CombatLogic.php) — `continue` past it in the opponent-units loop when the condition holds. Gate on `!HasKeyword_Sentinel($u)` (an "unless she gains Sentinel" clause flips protection OFF and makes her a forced Sentinel target instead). This is the SWU-correct mechanism: the opponent's valid-target list (UI glow + auto-fire + MZCHOOSE options) simply omits her. ⚠ **The server does NOT re-validate a MZCHOOSE attack-target answer against the offered list** (a general gap), so a *direct* `AttackGroundArena:idx:protectedIdx` in a test BYPASSES the exclusion and hits her. **To test "can't be attacked," isolate the protected unit as the ONLY unit in the attacked arena** (put the condition-enabling units in the *other* arena) so the attack has just the base left and AUTO-FIRES at it — that proves the exclusion. (For aspect-counting use `CardAspect` comma-split into a set, same as Kanan/Sabine; "other friendly units" excludes the unit itself by UID.) Reference: SOR_142. |
| **"Choose any number of players. They each draw / …"** (SOR_045 Yoda When Defeated) | 2-player: an `OPTIONCHOOSE` with single-token labels **`You&Opponent&Both`** → a handler that draws for the chosen set (`You`/`Both` → controller; `Opponent`/`Both` → opponent). (Multiplayer Twin Suns will swap this for per-player checkboxes + confirm; keep the 2-player 3-way for now.) Reference: SOR_045. |
| **"... can't ready this round (including the regroup phase)"** (SOR_186 No Good to Me Dead) | Tag the unit by UniqueID on its controller: `AddGlobalEffects($controller, 'SWU_CANT_READY_'.$uid)`. Gate readying in TWO places: `OnReadyCard` (no-op if the flag is set — blocks action-phase ready effects) **and** the round-start ready loop (the function with `$gTurnNumber++` / "=== Round N ===", NOT `RegroupPhaseStart`) where you skip the unit AND consume the flag (`SWUClearGlobalEffectsByPrefix`) so it readies next round. The target list is ANY unit (an already-exhausted unit is a legal target — the exhaust no-ops but the flag still locks the next ready). Reference: SOR_186. |
| **"control [a card titled X] (as a leader, unit, or upgrade)"** (SOR_184 Fett's Firespray: ready if you control Boba/Jango Fett) | `_SWUControlsTitle($player, ['Boba Fett','Jango Fett'])` (GameLogic.php) — exact-`CardTitle` match across the friendly **leader zone** (deployed or not), **arena units**, and their **upgrade subcards**. ⚠ "Boba Fett**'s Armor**" is a different title and must NOT match — match titles exactly, not substrings. Modern templating is "leader, unit, or upgrade" even when older text says just "leader or unit" (scan upgrades too). |
| Unit "enters play ready" (or other entry-status override) | `ActivateCard` unit branch in `GameLogic.php` — `$entryStatus` is `1` if `SWUUnitEntersReady($cardID)` (the card's own text) **OR** the global `$gForceEnterReady` is set. For a *source* that plays another unit ready ("Play an Imperial unit … it enters play ready", SOR_129 Ozzel), set `$gForceEnterReady = true` right before `ActivateCard(...)` and reset it after — don't try to ready the unit post-hoc. |
| A play SOURCE that stamps a TurnEffect on the unit it plays (grant a keyword / mark for later) | Set the consume-once global **`$gPlayGrantTurnEffect`** to the token right before `ActivateCard(...)`, reset after (mirrors `$gForceEnterReady`). The unit branch `AddTurnEffect`s it onto the entering unit at placement (you don't need the post-`ActivateCard` mzID). SOR_003 Chewbacca tags `'SOR_003'` (Sentinel this phase via its registry row); SOR_219 Sneak Attack tags `'SWU_SNEAK_DEFEAT'` (a `RegroupPhaseStart` sweep defeats every unit still carrying it). |
| An EVENT that plays a unit/card from hand (nested play) | The inner `ActivateCard` calls its own `SWUAfterAction`, which would double-advance the event (the event flow's `FINISH_PLAY_CARD` owns the after-action). Neutralise it like `SWUPlayTopDeckCard`: capture `$gTurnPlayer` + `GetSWUVar('PASS')` before the inner `ActivateCard`, restore both after. (SOR_219 Sneak Attack plays a hand unit at a discount this way; SOR_246/SOR_192 play the top deck card.) |
| **A UNIT's When Played (or any trigger) that plays ANOTHER card for free** ("play a X for free from hand/discard", "play a Vehicle -5") | **NOT a blocked seam** (prior sessions wrongly deferred SHD_242/194 as "nested-free-play-drain fails"). The failure was calling `ActivateCard` *synchronously inside the trigger closure*. Do it from a **deferred CUSTOM continuation** instead (the closure queues an MZMAYCHOOSE/MZMULTICHOOSE + `CardID#0`; the `#0` handler calls `ActivateCard`). Run later by `ExecuteStaticMethods`, the nested play **drains to the arena AND auto-fires the played card's own When Played exactly once** — same context as SEC_194's event `#0` (proven: SEC_240 free-played via SHD_242 ends at DAMAGE:2, not 4). Still wrap the inner `ActivateCard` in the `$gTurnPlayer`+PASS save/restore. Compose with the entry seams: `$gForceEnterReady` (enters ready), `$gPlayGrantTurnEffect='MARKER'` (grant/find it), discount via `ActivateCard($p,$mz,false,$discount)` or free via `ignoreCost=true`. Reference: SHD_242 (hand OR discard picker), SHD_194 (search→play -5 ready). |
| **"Return this unit to its owner's hand at the end of the phase"** (temp play) | Register a PERM marker in `$turnEffectRegistry` (`'SWU_X_RETURN' => ['kind'=>'MARKER','duration'=>SWU_DUR_PERM]` — perm so it survives the `SWUExpireTurnEffects(SWU_DUR_PHASE)` sweep) and grant it at play via `$gPlayGrantTurnEffect`. Add a RegroupPhaseStart drain loop (BEFORE the phase-expiry at ~L4498) that `SWUBounceUnit`s each carrier to its owner's hand — an exact mirror of the LAW_074 `SWU_LAW074_BOTTOM` bottom-sweep (which uses `SWUUnitToBottomOfDeck`). Reference: SHD_194 (`SWU_SHD194_RETURN`). |
| **"... that didn't enter play this round" / "entered this round"** (SOR_179 Boba Fett: deal 3 to an exhausted defender that didn't enter this round) | **Reuse the existing `SWU_PLAYED_UNIT_{uid}` GlobalEffects flag** — `ActivateCard` already sets it on every unit entry and `RegroupPhaseStart` clears it, so it IS "entered play this round." Read `GlobalEffectCount($unit->Controller, 'SWU_PLAYED_UNIT_'.$uid) > 0`. Do NOT build new entered-this-round tracking. (For an `OnAttack` that hits the defender, read the defender via `GetSWUVar('SWU_CURRENT_DEFENDER')`, guard base attacks with `strpos($mz,'Arena')===false`, and check `$defender->Status` for exhausted — see SOR_054 pattern.) |
| **"Action [N resources]:" with NO exhaust** (repeatable resource-only unit action, SOR_184 Fett's Firespray) | Register `$unitActionResourceCosts["CARD"]=N` AND `$unitActionCostKind["CARD"]='none'`. The `'none'` kind (added 2026-06-15) skips both the ready requirement and the exhaust, so the unit can use the action repeatedly while it can pay N ready resources. (`'exhaust'` = default: needs ready, taps the unit; `'defeat'` = sacrifices it.) Add a `SWUUnitActionAffordable` case if the effect needs a valid target to exist. |
| Upgrade with a "When Played:" ability | Register as `$whenPlayedAbilities["CARD_ID:0"]` (NOT `$whenPlayedAsUpgradeAbilities`). `HasWhenPlayedAsUpgradeAbility` is **Pilot-only**; `CollectWhenPlayedAsUpgradeTriggers` (ATTACH_UPGRADE handler) adds a `WhenPlayedAsUpgrade` trigger only if the first stub matches, ELSE falls back to a plain `WhenPlayed` trigger. So a non-pilot upgrade ("When Played: if attached unit is X…", e.g. SOR_136 Vader's Lightsaber / SOR_053) lands in `$whenPlayedAbilities`, and its closure receives the **HOST unit's mzID** as `$mzID`. Reach for `$whenPlayedAsUpgradeAbilities` only when the card is a Pilot. |
| Upgrade attach restriction ("Attach to a non-Vehicle/Vehicle unit") | Add a `case 'CARD_ID':` to `SWUGetUpgradeValidTargets`'s per-card switch in `GameLogic.php` (e.g. SOR_136 → the non-Vehicle case). It's **friendly-only by default** (`my{Ground,Space}Arena`); falling through to default skips the trait filter entirely. |
| Play-cost modifier ("costs N less/more if …") | `SWUSim/Custom/GameLogic.php` — `SWUComputePlayCost` is the single source of truth (called by both `CanAffordActivationReserve` UI affordability and `ActivateCard` payment, so they never drift). **TWO registries** depending on who the source is: (a) **subject-keyed** `$playCostModifiers["CARD_ID"] = fn($player, $subjectObj): int` when the card modifies *its own* cost (SOR_248 Volunteer Soldier −1 if you control a Trooper; SHD_182 Bravado −2); (b) **field/source-keyed** `$playCostFieldModifiers["SOURCE_ID"] = fn($subjectObj, $subjectPlayer, $sourceObj): int` when a unit *in play* modifies *other* cards' costs (SOR_034 Del Meeko +1 to each event an opponent plays). Negative = cheaper, positive = dearer. **Do NOT hand-edit the cost math in `ActivateCard`.** NOTE: the schema's `PlayCostModifier` macro / generated `EvaluatePlayCostModifier` is an empty stub — these two registries are the real SWU wiring. Known gap: the play-from-discard TPP/OTPP cost sites still compute cost inline. **"Ignore the aspect penalty on [trait] cards you play"** (SOR_008 Hera, Spectre) is NOT a cost-modifier registry entry — hook the single chokepoint **`SWUAspectPenalty($player,$cardID)`** directly (return 0 when `HasTrait($cardID, 'Spectre') && _SWUControlsHera($player)`); it's called by every cost site (hand/discard play + affordability glow), so one edit covers all paths. "Controls the Hera leader" = the leader-zone CardID is SOR_008 (deployed or not — the leader-zone entry persists). |
| **Persistent passive tied to a unit** ("While this unit is in play, …") | GroundArena/SpaceArena units have **no serialized `Counters` field** (only `TurnEffects`, which clear each turn) — so you can't hang lasting state on the unit object. Store it as a **GlobalEffects flag keyed by the unit's `UniqueID`** on the controller (`AddGlobalEffects($player, "SWU_X|{uid}|{data}")`), and at **read** time verify the UID is still in play (`_SWUUnitInPlayWithUID`); lazily `array_splice` stale flags. The effect then **auto-ends when the unit leaves play** — no `SWUDefeatUnit`/`SWUBounceUnit`/capture hooks needed. Reference: SOR_062 Regional Governor (`SWUCardPlayBlocked` + `SWU_NAMEBLOCK\|{uid}\|{title}`). |
| **Per-phase "a friendly/your unit was [defeated/…] this phase"** counter | Set a `GlobalEffects` flag when the event fires; read it (`GlobalEffectCount($player, 'SWU_X') > 0`) when the card resolves. ⚠ **"Friendly" / "your" = the `Controller`, NOT the `Owner`** — a taken-control unit is friendly to whoever *currently* controls it. Flag the affected unit's `Controller`. For "a friendly unit was **defeated**", that's THREE defeat sites: both combat-defeat spots in `SWUCombatDamage` (`$attacker->Controller` / `$target->Controller`) **plus** `SWUDefeatUnit` (effect/sacrifice defeats — so a self-sacrifice counts). **Clear it at `RegroupPhaseStart` with `SWUClearGlobalEffectsByPrefix` (clears ALL instances) — NOT `RemoveGlobalEffect`**, which drops only the first, leaking a stale flag into next phase when the event fired ≥2× that phase. Reference: SOR_051 Luke (`SWU_FRIENDLY_DEFEATED`). |
| **Per-phase "return/act on the SPECIFIC cards that were [defeated/discarded/…] this phase"** (SOR_091 "return each unit in your discard defeated this phase to hand") | Like the counter above but you must later RE-IDENTIFY the exact cards. ⚠ **Do NOT tag the discard/zone entry with a marker prop (`$entry->DefeatedThisPhase`) or match by `UniqueID` — those do NOT survive the gamestate serialize/parse boundary between actions.** The in-memory `AddDiscard` deep-copy sets `UniqueID`/extra props, but they're GONE by the next request (confirmed: GetNextTurn shows no `UniqueID` on discard entries), so a later-action event reads `0`/unset and matches nothing. The cross-request-safe key is a **GlobalEffects multiset counted per CardID** — `AddGlobalEffects($owner, 'SWU_DEFEATED_CARD_'.$cardID)` at each of the THREE defeat sites (keyed by the **owner**, whose discard the card lands in), then the event returns *up to that count* of each CardID from the player's discard (`GlobalEffectCount(... 'SWU_DEFEATED_CARD_'.$cid)`, decrementing a local tally as you pick copies). CardID (not UniqueID) is fine because copies are interchangeable. GlobalEffects persists across requests (that's how SWU_FRIENDLY_DEFEATED works); custom zone-object props do not. Clear the prefix at `RegroupPhaseStart`. Reference: SOR_091. |
| **Per-phase "you damaged an opponent's base this phase"** (SOR_175 "each opponent whose base you've damaged this phase discards 2") | Flag inside **`SWUDealDamageToBase`** when `$damage > 0`: the damager is the caller's saved `$playerID` (the actor) — `$damager = ($savedPID > 0 && $savedPID !== $targetPlayer) ? $savedPID : OtherPlayer($targetPlayer)` — guard out self-base-damage (`$damager === $targetPlayer` → skip). Store `AddGlobalEffects($damager, 'SWU_DMGBASE_'.$targetPlayer)`. The event checks `GlobalEffectCount($player, 'SWU_DMGBASE_'.OtherPlayer($player)) > 0`. To make the opponent discard, reuse **`SWUDiscardCards($player, $n)`** (it makes `OtherPlayer($player)` discard $n — auto-discards all if hand ≤ n, else queues n `MZCHOOSE` for the opponent to pick). Clear `SWU_DMGBASE_` at `RegroupPhaseStart`. Reference: SOR_175. |
| **Reactive "When another UNIQUE unit is defeated" / "once each round"** (SOR_115 Agent Kallus) | Another observer in the `SWUCollectLeavePlayReactions` defeat funnel (alongside Gideon/Krell). Self-exclusion ("**another** unit") is **automatic** — scan for the source unit IN PLAY (`_SWUCountUnitsWithCardID`, skips `removed`); a defeated source is already `removed` so an in-play copy never sees its own defeat. Uniqueness of the *defeated* unit = **`CardUnique($d['cardID'])`** (the generated accessor over `$uniqueData`). The reaction fires for **any** unique unit (friendly OR enemy) — re-read the dictionary text, the plan's prose may say "enemy" when the card says "another unique unit". **"Use only once each round":** gate at COLLECT time on a per-round `GlobalEffects` flag (`GlobalEffectCount($p,'SWU_X_USED') <= 0`), and SET the flag right there when you `AddTrigger` — so the trigger only ever fires once/round and a *declined* optional draw still consumes the round (standard "the ability triggered" ruling). The round boundary is `RegroupPhaseStart` (where `$gTurnNumber` increments) — clear the flag there with the other per-phase flags. Reference: SOR_115. |
| **"Cards played this phase" counter** ("if you played another card", "for each other card you played", "your Nth card") | `SWU_CARDS_PLAYED` GlobalEffects counter (one entry per card, any type). Increment at **EVERY** play entry point — same all-paths discipline as the play-legality block: `ActivateCard` (hand + Ezra/YMOH deck-plays), `SWUSmuggleResource`, `SWUPlayFromDiscard`/`SWUPlayFromOpponentDiscard`, and the top-deck-play finalize `SOR087_SEARCH_FINALIZE` (once **per unit** placed). No double-count — those non-`ActivateCard` paths place cards directly. Clear at `RegroupPhaseStart` with `SWUClearGlobalEffectsByPrefix`. The count **includes the just-played card**, so "another card" = `GlobalEffectCount > 1` and "each other card" = `count − 1`. Reference: SOR_190 Lothal Insurgent, SOR_191 Vanguard Ace. |
| **A play-legality block** ("opponents can't play X", "you can't play units") | Implement as ONE shared predicate (`SWUCardPlayBlocked($player, $cardID)`) and call it at **every** play entry point — not just `ActivateCard` (hand): also `SWUPlayFromDiscard`/`SWUPlayFromOpponentDiscard`, `SWUSmuggleResource`, and the top-deck-play finalize `SOR087_SEARCH_FINALIZE` (which bypasses `ActivateCard` — blocked picks go to the bottom instead of entering play; covers Vader SOR_087 / U-Wing SOR_104). Also gate the **glow** in `CanAffordActivationReserve` (return `false`) so the blocked card doesn't light up — same "one affordability function" discipline as costs. Block BEFORE paying (no cost, no state change). |

**Choose-a-target: use the helpers, don't hand-roll the `PASSPARAMETER/MZCHOOSE/MZMAYCHOOSE` tail.** Two helpers in `GameLogic.php` collapse the ubiquitous "choose a target → run a handler" idiom:
- `SWUQueueChooseTarget(int $player, array $targets, string $tooltip, string $handler, int $block = 1)` — mandatory choose. 1 target → auto `PASSPARAMETER`; 2+ → `MZCHOOSE`; then `CUSTOM $handler`. No-ops on `[]` (so drop the `if (!empty(...))` guard). `$handler` may carry args (`"DEAL_UNIT_DAMAGE|4"`). Pass `$block` to match surrounding decisions (older handlers sometimes use block `0`).
- `SWUQueueMayChooseTarget(int $player, array $targets, string $yesTooltip, string $chooseTooltip, string $handler, int $block = 1)` — **"You may"** choose. Emits ONE `MZMAYCHOOSE` (pick a target **or** decline via the Pass button) + `CUSTOM $handler` — collect the targets **once** in the trigger and pass them (no separate re-collecting handler, no double-predicate). The whole "you may give a Shield to another Spectre unit" card becomes one closure that calls this. `$yesTooltip` is retained for call-site readability; `$chooseTooltip` is the popup prompt. (Earlier versions queued a `YESNO` + a `MAY_CHOOSE` follow-up — that indirection is gone; it's a single `MZMAYCHOOSE` now.)
  - **The `$handler` MUST no-op on a `'-'` decline** (`if (!$lastDecision || $lastDecision === '-' || $lastDecision === 'PASS') return;`) — `MZMAYCHOOSE` runs the follow-up even when the player passes. Every universal effect handler (`DEAL_UNIT_DAMAGE`, `GIVE_SHIELD`, `GIVE_EXPERIENCE`, `HEAL_TARGET`, `EXHAUST_UNIT`, `READY_UNIT`, `DEFEAT_UNIT`, `BOUNCE_UNIT`) already does; a bespoke one must.
  - **Keep a hand-written handler instead** only when the target list or an effect amount is computed at *resolution* time from changeable state ("deal damage = resources you control"; "defeat a unit with ≤4 remaining HP"; reveal-then-target), or the decline needs special cleanup (attack-during-WhenPlayed `CleanupRemovedCards`). In those cases compute the list/amount up front in the **ability** and still call `SWUQueueMayChooseTarget` when you can (the reveal/commit moves into the follow-up handler — SOR_176 ISB Agent); fall back to a bespoke handler only when a mid-sequence sub-choice follows (a host→subcard pick like the upgrade-defeat family — now generalized via `SWUQueueDefeatUpgrade` + TempZone staging; see the "Pick among a unit's upgrades / any subcard" row).

**Collect "another X" targets with `_SWUCollectUnits`, and know whether X is a TRAIT or an ASPECT.** `_SWUCollectUnits(int $excludeUID, callable $pred): array` (CardDQHandlers.php) walks all four arenas, excludes one `UniqueID` ("another …"), and returns mzIDs where `$pred($obj)` holds. The predicate distinguishes:
- **Trait** (Spectre, Imperial, Rebel, Mandalorian, Force…) → `fn($o) => HasTrait($o->CardID, 'Spectre')`
- **Aspect** (the `[Vigilance]`/`[Command]`/`[Aggression]`/… icons) → `fn($o) => strpos(CardAspect($o->CardID) ?? '', 'Vigilance') !== false`

Easy to conflate — "Spectre unit" is a **trait**; "[Vigilance] unit" is an **aspect**. Use `fn($o)=>true` for "any unit", `fn($o)=>!IsLeaderUnit($o)` for "non-leader". Friendly-only or single-arena cases still inline `ZoneSearch`. A shared When-Played/On-Attack ability is one assignment: `$whenPlayedAbilities["X:0"] = $onAttackAbilities["X:0"] = fn(...)` (keyed off the source unit's mzID; exclude self by its `UniqueID`).

**Universal effect handlers — reuse these as the `$handler` arg; no new handler needed:**
- `DEAL_UNIT_DAMAGE|N` — deal N to the chosen unit
- `DEFEAT_UNIT` — defeat the chosen unit
- `EXHAUST_UNIT` / `READY_UNIT` — exhaust/ready the chosen unit
- `READY_RESOURCE` — ready the chosen resource
- `BOUNCE_UNIT` — return the chosen unit to hand
- `GIVE_SHIELD` — give a Shield token to the chosen unit
- `GIVE_EXPERIENCE|N` — give N Experience tokens to the chosen unit
- `HEAL_TARGET|N` — heal N from the chosen unit **or base** (handles `myBase-0`/`theirBase-0` mzIDs)
- `DEAL_BASE_DAMAGE|N` — deal N to the chosen base (`myBase-0`/`theirBase-0`); no-ops on a `-` decline
- `DRAW_CARD|N` — draw N for the acting player (target-less; queue directly, not via the choose helpers)
- `GRANT_PHASE_KEYWORD|CARDID` — give the chosen unit a keyword for this phase. Pass the **source CardID** (`GRANT_PHASE_KEYWORD|SOR_086`) and add a `$turnEffectRegistry` row (`'SOR_086' => ['kind'=>'GRANT_KEYWORD','value'=>'SENTINEL','label'=>'Sentinel']`). Expiry is registry-driven — do NOT extend any RegroupPhaseStart list. See **"Turn-effect registry & durations"** below.
- `APPLY_PHASE_DEBUFF|p|h|src` / `APPLY_PHASE_BUFF|p|h|src` — −/+ p/h for this phase. `src` = the source CardID; **register it** (`'SOR_124' => ['kind'=>'STAT_BUFF']` / `'SOR_076' => ['kind'=>'STAT_DEBUFF']`) so it carries provenance + expires centrally. An unregistered `src` falls back to a synthetic token (works, but no source-card art in the popup).
- `SWU_AFTER_ACTION` — close the current action (see base/leader-epic note below)

These handlers deliberately **don't** call `SWUAfterAction`, so events can use them. Event effect cases (in `OnPlayEvent`) need no `SWUAfterAction` — the event flow queues `FINISH_PLAY_CARD` (block 10) which cleans up. **Base/leader epic** abilities, however, must close the action: queue the effect (via `SWUQueueChooseTarget`) **then** `CUSTOM SWU_AFTER_ACTION` last (don't write a card-specific handler just to add the `SWUAfterAction`). Getting cleanup backwards = double-advance or a stuck turn.

**Frame-animations come free if you use the animating helpers.** Damage/heal cards must queue a frame-animation, but the standard primitives already do it: `SWUDealDamageToUnit` / `SWUDealSplitDamage` → `SWUQueueDamageAnim`; `OnHealUnit` / `OnHealBase` → `SWUQueueHealAnim`; combat shield-absorb → `SWUQueuePreventedAnim`. So prefer those helpers and the animation comes along — when writing a NEW damage/heal primitive, mirror them (queue the anim). **Buffs/debuffs have no frame-animation** (only Damage / Heal / Prevented exist) — pass the **source CardID** to `SWUApplyPhaseBuff`/`SWUApplyPhaseDebuff` so the change shows as an Active-Effects badge instead. The regression is blind to animations (it bypasses the live `ProcessInput` path); for a new animating effect, do the headless UI smoke test (Step 3e). NOTE: frame-animations are delivered via a **dedicated `{gameName}_anim` cache key** (not a piece of the shared game-state cache blob — that blob is mutated by unlocked read-modify-write and would clobber a transient piece); don't store new per-action transient data as a cache piece.

For batches: implement cards in dependency order. Run the regression after each card so failures are local.

### 3b-effects. Turn-effect registry & durations (keyword grants, buffs/debuffs)

Per-unit "for this phase / this attack / while in play" effects are **registry tokens**, not ad-hoc strings (reworked 2026-06-16). When a CARD grants a TurnEffect, use the **source CardID** as the token so the Active Effects popup shows provenance (card art + a duration chip) for free.

- **Token format (`#` freed for handler step keys, 2026-06-17):** `CARDID[-params][@duration]`. `@duration` is `attack`|`phase`|`perm`; **omitted ⇒ phase** (the default). **`-params` carries DYNAMIC values only, dash-delimited** (`SOR_051-3-3` = −3/−3). **STATIC values live on the registry row as `'amount'`, keeping the token bare** (`SOR_154` is Raid 2 because its row says `'amount'=>2`). The base CardID/synthetic token never contains a dash, so the first `-` cleanly splits base from params; `#` is NOT used in tokens. Sourceless effects use a synthetic base (the bare keyword name, or `TEMPORARY_STEAL`/`NO_ABILITIES`).
- **Registry:** `$turnEffectRegistry` in `GameLogic.php`, keyed by base token → `['kind'=>…, 'value'=>…, 'amount'=>…, 'duration'=>…, 'label'=>…]`. Only set `duration` when it's NOT phase. Kinds: `GRANT_KEYWORD` (+`value`=keyword), `GRANT_KEYWORD_VALUE` (Raid/Restore/Exploit; static value in `'amount'`, else a dash param), `STAT_BUFF`/`STAT_DEBUFF` (dynamic `-power-hp`), `SUPPRESS_KEYWORD`, `LOSE_ABILITIES`, `CONTROL`. **Implementing a grant card = add one registry row (+ `'amount'` if a fixed value) + emit the CardID token.**
- **Readers (never re-implement):** `SWUHasTurnEffectKeyword($obj,'SENTINEL')`, `SWUTurnEffectKeywordValue/Sum($obj,'RAID')`, `SWUTurnEffectStatBonus($obj,'power'|'hp')`. The generated `HasKeyword_*`/`GetKeyword_*_Value` call these — if you touch them, patch the generator **`Data/ProcessKeywordsSWU.php`** too.
- **Producers:** `SWUApplyPhaseBuff/Debuff($mz,$p,$h,$source)` emit `CARDID#p_h`; the `GRANT_PHASE_KEYWORD|CARDID` handler tags a CardID grant.
- **Expiry is central:** `SWUExpireTurnEffects('phase')` (in `RegroupPhaseStart`) drops `attack`+`phase` tokens; `SWUExpireTurnEffects('attack')` (at the end of `SWUCombatDamage`, after damage resolves) drops `attack` tokens when the attack ends; `perm` is never swept (rides until the unit leaves play, when the arena entry is discarded). The old hand-maintained predicate (`$phaseGrantKeywords`/`$phaseAbilityMarkers`/`SWUBUFF_`/`SWUDEBUFF_` substring list) is **gone** — add a registry row, don't edit a predicate.
- **Free UI:** the `Mode=CardIDs` "Active Effects" hover popup (`Core/CounterRendering.js`, fed by `CardDisplayEffects`) shows each effect's source-card art + an Attack/Phase/Permanent chip automatically. No client work for a normal grant card. To **hide** a registered-but-implied token from the popup (e.g. `SHOOT_FIRST`'s deal-first ordering) while keeping its mechanic + expiry, add it to **`$backendOnlyTurnEffects`** — that list only filters the display, not `CardCurrentEffects`/`SWUExpireTurnEffects`.
- **Attack-duration with provenance** (e.g. SOR_217 Shoot First's "+1/+0 for this attack"): use a registered token with `'duration' => SWU_DUR_ATTACK` (a `STAT_BUFF` via `SWUApplyPhaseBuff(...,'SOR_217')`, or a bare marker like `SHOOT_FIRST`) — `SWUExpireTurnEffects('attack')` at the end of `SWUCombatDamage` drops it when the attack resolves, and the phase sweep is the fizzle-safety net. **Still legacy (NOT in this system):** the inline one-shots `SWUAddAttackPowerBonus` (`SWU_ATK_POWER_*`) and `SWU_DEF_DEBUFF_*` are read-and-removed in-place during damage calc (no registry row, no popup) — fine for a fleeting attack bonus with no provenance need; use the registered path when you want it shown in Active Effects.
- **ALWAYS test the duration, not just the grant.** A wrong `duration` (or a missing registry row) silently mis-expires — historically several "this phase" grants persisted forever because nothing tested expiry. For a `phase` grant: play it → assert the effect is present → `P2>Pass`/`P1>Pass` to end the action phase (regroup runs `SWUExpireTurnEffects`) → assert it's **gone** (`NOTKEYWORD:Sentinel`, `NOTKEYWORD:Raid`, or stat back to base). For `perm`, assert it **survives** the regroup. Reference: `GladiatorStarDestroyer_Sentinel_ExpiresNextPhase`, `RallyingCry_Raid2_ExpiresNextPhase`.

### 3c-stats. Stat modifiers, shrinks (−X/−Y), and passive debuffs

SWU "give −X/−Y", "+X/+Y", and "while you control Z, units get …" effects all flow through `ObjectCurrentPower` / `ObjectCurrentHP` in `GameLogic.php`. Before assuming the framework table's "add a `case`" advice applies, **check what those two functions actually do** — historically they did **not** loop `TurnEffects` at all, so the first stat-modifying effect has to *add* that loop (it is not a pre-existing hook). HP reads through `ObjectCurrentHP` exactly as power reads through `ObjectCurrentPower`; the UI's `ObjectCurrentPowerDisplay`/`HPDisplay` just delegate to them, so a correct stat change surfaces on the board automatically (no display-layer work, low-risk UI smoke test).

- **"For this phase" buffs/debuffs:** apply via `SWUApplyPhaseBuff/Debuff($mz,$power,$hp,$source)` (emits the registry token `CARDID-power-hp`) and add a `$turnEffectRegistry` row (`['kind'=>'STAT_BUFF'|'STAT_DEBUFF']`). `ObjectCurrentPower`/`HP` already fold these in via `SWUTurnEffectStatBonus($obj,'power'|'hp')` (STAT_BUFF − STAT_DEBUFF) and `return max(0, $base)` — a printed stat is floored at 0 (clamp the *final* result). Expiry is central (`SWUExpireTurnEffects`); do **not** hand-add a `case`/string-match or touch `RegroupPhaseStart`. Write a floor-at-0 test (−4 on a 3-power unit → 0, not −1). See "Turn-effect registry & durations".
- **Field-presence passives** (e.g. Snoke SHD_037 "each enemy non-leader unit gets −2/−2"): subtract in the same two functions by scanning the *opponent's* arena for the source card. No `TurnEffect` is stored — it's continuous, recomputed on every read.
- **There is NO general state-based-action defeat check.** A shrink that drops a unit's effective HP to 0 does **not** auto-defeat it. Add an explicit sweep (`ObjectCurrentHP($obj) − Damage ≤ 0` → `SWUDefeatUnit`) and call it at every board-change point: after applying a shrink, **and** in `ActivateCard`'s unit-enters-play path (so a continuous passive like Snoke defeats both existing enemy units and a small unit played under it). Guard against the just-entered unit being defeated on entry (re-check by `UniqueID` before running its entry triggers on a now-stale mzID).
- **The shrink is HP reduction, not damage** — shields do **not** prevent it. A 2/2 shielded unit shrunk −2/−2 dies. The defeat sweep must be shield-independent.
- **Combat lethality uses `ObjectCurrentHP`** (printed + upgrades + "for this phase" buffs − debuffs), **not** printed `CardHp` — `SWUCombatDamage` in `CombatLogic.php` (lines ~430/459/460). So a **+HP buff/upgrade keeps a unit alive in combat**, and a debuff/shrink makes it die more easily. (Historical: combat used to use printed `CardHp`; that simplification was fixed 2026-06-14 — ignore older notes claiming "combat uses printed HP" or "don't rework combat".) **A "for this phase" +HP buff that kept a damaged unit alive is resolved at end of phase:** `RegroupPhaseStart` runs `SWUCheckShrinkDefeats()` after `SWUExpireTurnEffects('phase')` strips the STAT_BUFF/STAT_DEBUFF tokens, defeating any unit now at/over its un-buffed HP. **Test BOTH** the in-phase survival (assert `P…GROUNDARENACOUNT:1` while the buff is up) AND the post-expiry defeat (`Pass` to end the action phase → the unit dies, `COUNT:0`). Reference: `OverwhelmingBarrage_BuffThenSplit` (survives) + `OverwhelmingBarrage_DelayedDefeatWithoutBuff` (dies at regroup). **When testing a −X/−Y debuff's *survival* case, target an UNDAMAGED enemy** — one that already took combat damage can be defeated by the −HP (`ObjectCurrentHP − Damage ≤ 0` → `SWUCheckShrinkDefeats`), so use a separate undamaged target if you need it to survive (SOR_051 Luke's −6 test).
- **"+X/+0 for THIS ATTACK" ≠ "for this phase" — use the right primitive.** A per-attack buff (Surprise Strike, "attack with a unit; +2/+0 if it's a {trait} unit") must be `SWUAddAttackPowerBonus($mzID, $power)` — a one-shot bonus `SWUCombatDamage` adds to attack power and consumes (mirrors Raid), so `ObjectCurrentPower` is identical before/after, only the dealt damage rises. Do NOT use `SWUApplyPhaseBuff` for it — that persists to `RegroupPhaseStart` and was a real bug (lingering +3). Reserve `SWUApplyPhaseBuff` for genuine "for this phase". **Test BOTH:** the dealt damage (proves it applied) AND post-attack `POWER:<base>` (proves it didn't linger — a base-damage-only test passes the buggy phase-buff version). When the attack is granted inside a WhenPlayed/OnAttack entry trigger, do NOT call `SWUAfterAction` after `BeginSWUAttack` (the trigger-resume owns it); only the *event* form (SOR_220) calls it on the null/decline path.

### 3d. Gotchas

- **`$playerID` before `GetZoneObject`** — `GetZoneObject("myGroundArena-0")` resolves `"my"` against `$playerID`. If it's not set, the object comes back null. Always `global $playerID; $savedPID = $playerID; $playerID = $player;` before calling `GetZoneObject` with a relative mzID, then restore after.
- **`$playerID` when QUEUEING a relative-mzID decision — do NOT restore before returning.** A queued `MZMULTICHOOSE`/`MZCHOOSE` whose param uses relative mzIDs (`myGroundArena-N`) is validated by the harness's `MZCountChoices` *immediately after the queuing handler returns*, resolving those zones under the global `$playerID`. If the handler restored `$playerID` to anything other than the decision's player (common in CUSTOM / phase handlers that save+restore), `MZCountChoices` counts 0 valid choices and the decision **auto-resolves to `-` (choose none) — silently skipping it.** So any handler that queues such a decision must leave `$playerID =` the decision's player on return (the same reason `ActivateCard`'s event branch deliberately doesn't restore). This is the OPPOSITE of the synchronous `GetZoneObject` case above (where restoring after is correct). **Diagnostic signature:** a live step-through works (the player clicks the menu) but the regression's scripted `AnswerDecision` "doesn't land" — the resolver receives `-` instead of the pick. That UI-passes / regression-skips split ⇒ suspect `$playerID` at `MZCountChoices` time. (Caught 2026-06-16: the SEC_122 Falcon-regroup Droid `MZMULTICHOOSE`, queued from `SOR193_REGROUP` which restored `$playerID`, auto-resolved to none → the Falcon bounced; the action-phase Exploit multichoose worked only because its call site already had `$playerID` = the actor. Centralized in `SWUOfferDroidPayment`, which leaves `$playerID` set.)
- **Indices shift the moment a unit is defeated mid-ability.** `SWUDefeatUnit` calls `CleanupRemovedCards()` immediately, so every mzID captured *before* the defeat (the attacker's own mzID, pre-built MZCHOOSE strings, DQ continuation params) is stale *after* it. Two rules: (a) compute target lists **after** the zone mutation, never before — `SOR006_ONATTACK_SACRIFICE` in `CardDQHandlers.php` is the canonical pattern (defeat first, then `ZoneSearch`); (b) any DQ param that references a unit across a potential mutation must carry the **UniqueID** alongside the mzID and re-resolve by UID. Use **`SWUFindMzByUID($uid)`** (GameLogic.php) for this — it scans all four arenas and returns the current mzID or null. Example: SOR_234 ("two Imperials deal power to the *same* unit" — re-resolves the shared target between hits); also for AOE "deal X to each unit" (snapshot UIDs, then `SWUFindMzByUID` per hit).
- **A deployed leader defeated by an ENEMY effect/combat must be removed under the CALLER's `$playerID` context, not the leader-owner's.** `SWUReturnLeaderToZone` once set `$playerID = $ownerPlayer` *before* fetching the leader-unit's mzID, so when P1's Takedown defeated P2's deployed leader, the relative `theirGroundArena-0` (resolved while collecting under P1) was re-resolved under P2's context → pointed at P1's empty arena → the leader-unit was never removed (arena count stayed 1, `Deployed` never cleared). Fix: remove the unit under the incoming `$playerID` first, then set `$playerID = $ownerPlayer` only for the GetLeader reset loop. Symptom: a deployed leader survives an enemy direct-defeat or stays on board as a defeated combat-defender. Guard: `Chirrut_Deployed_DiesToTakedown.md`.
- **Always null-check `GetZoneObject` on a possibly-stale mzID.** Never assume an index still exists after a defeat/bounce. (Historical note: before 2026-06-12, probing a missing index through this by-ref function silently *appended a `null` element to the zone array*, corrupting arena counts far from the call site. The generated `GetZoneObject` now has an isset guard and returns null — but the discipline stands, and any hand-rolled by-ref accessor returning `$arr[$idx]` has the same auto-vivification footgun.)
- **Use `empty($obj->removed)`, never `!isset($obj->removed)`, for "is this unit still in play?".** `isset()` is TRUE when the property exists but is `false`, so `!isset($obj->removed)` wrongly evaluates to FALSE on a live unit whose `removed` was initialized to `false` — silently SKIPPING the block it guards. (Caught 2026-06-18: the combat *defender*-defeat branch used `!isset($target->removed)` while the attacker branch and `SWUDefeatUnit` used truthy checks; a leave-play path was skipped for certain hosts.) The correct "not removed" idiom across the engine is `empty($obj->removed)` (true for unset / null / false) or `(!isset($obj->removed) || !$obj->removed)`.
- **Costs gate before any state change; effects fizzle after.** Check affordability of ALL cost components — resource costs, printed additional costs ("defeat a friendly unit"), epic-action conditions — *before* mutating anything. Unpayable cost = complete no-op and the player keeps their action; paid cost whose effect has no valid targets = legitimate fizzle. Conditions ("if you control N or more resources") count **total** resources; payments require **ready** resources. Helpers: `SWULeaderActionAffordable` + `SWUResourceCount` in `GameLogic.php`, costs registered in `$leaderActionResourceCosts` in `LeaderAbilities.php`.
- **One affordability function, shared by the action gate and the UI flag.** If an action gets a glow in `SWUComputeActionsData`, both the flag and the server-side action must call the same eligibility function. Duplicated eligibility logic *will* drift — the glow once disagreed with the server about leader actions.
- **Every action entry point validates its own preconditions server-side.** The UI glow is a convenience, not a gate. `SWUDeployLeader` once allowed 0-resource and double deploys because only the glow checked anything. New action functions must no-op on illegal input.
- **Cross-action state must be a schema zone, never a bare PHP global.** Globals die with the request: they pass the single-process regression suite and silently fail in the real game (`$gGameLog` did exactly this — green tests, empty UI log). Counters, logs, and flags that survive between actions belong in `GameSchema.txt`. Zone values must stay single-line (the gamestate format is line-based); encode embedded newlines as `<NL>`. **GlobalEffects flags must be SPACE-FREE** — the `GlobalEffects` constructor does `explode(" ")`, so a flag with spaces is truncated at the first space. Encode any free text (e.g. a card title) before storing — `str_replace(' ', '_', $title)` — and compare the normalized form (same constraint as OPTIONCHOOSE labels and DecisionQueue params).
- **`SetSWUVar`/`GetSWUVar` values live in a PIPE-delimited `KEY=VALUE` string — a `|` OR `=` in the value corrupts storage.** For a multi-field SWUVar spec, delimit with **`,`** (e.g. `"{rebelOnly},{mayDecline},{bonus},{uid}"`), never `|`. Same constraint if that spec also rides through a pipe-delimited DQ param (`RESOLVE_TRIGGER|…`, CUSTOM `Param`). Symptom of getting it wrong is silent + downstream: the value reads back truncated, so a parsed flag/amount comes out as `0`/empty (a `mayDecline` flag became `false` → an optional choice couldn't be declined; a `+1` bonus became `+0`). Tests still "run" — they just assert the wrong number. (Same delimiter-discipline family as the GlobalEffects/OPTIONCHOOSE space rule above.)
- **Delayed "at the start of the next phase" triggers ride on a GlobalEffects flag and must survive the regroup.** "At the start of the next action phase, do X" = arm a `GlobalEffects` flag (a persisted schema zone — count-based so multiple arms stack) when the source resolves, then consume it (and `RemoveGlobalEffect`) in the target phase handler. **Critically, do NOT add the flag to `RegroupPhaseStart`'s per-phase cleanup loop** — it has to live *through* the regroup to fire at the next action phase. (SOR_017 Han Solo's "defeat a resource you control" pending trigger is the canonical example: armed in the leader action / On-Attack, consumed in `ActionPhaseStart`.)
- **Deployed leaders: `"Unit"` filter EXCLUDES them, `"Leader Unit"` filter INCLUDES them.** A deployed leader's `CardType()` is `"Leader"` (not `"Unit"`), so `ZoneSearch(["Unit"])` skips it — perfect for "non-leader unit" restrictions (no extra filter needed). **`ZoneSearch` now maps a deployed leader to also match the `"Leader Unit"` token** (fixed 2026-06-15 — one line in `ZoneSearch` adds `'Leader Unit'` to the type list when `IsLeaderUnit($obj)`), so the ubiquitous `['Unit','Token Unit','Leader Unit']` pattern correctly finds deployed leaders. **So the right way to "include deployed leaders" is to put `'Leader Unit'` in the filter — never `'Leader'`, and never a bare `ZoneSearch` enumeration.** Before this fix, the `'Leader Unit'` token matched nothing (the data uses `'Leader'`), silently excluding deployed leaders from EVERY "a unit" effect (deal damage, give −X/−Y, etc.) and from state-based sweeps — they were untargetable. If you ever see a deployed leader not being found/targeted/swept, confirm the search uses `'Leader Unit'` and that the `ZoneSearch` mapping is intact. **Test fixtures: a deployed leader IS a valid target for "deal N to a unit" / "−X/−Y a unit" — adding such a fixture can turn a 1-target auto-`PASSPARAMETER` into a 2-target `MZCHOOSE` (audit rule #8 applies to deployed leaders too).**
- **`ZoneSearch` exact-matches type strings, so `["Unit"]`/`["Unit","Leader Unit"]` SILENTLY EXCLUDE Token Units** (Battle Droids, TIE Fighters, Clone Troopers — `CardType` `"Token Unit"`, which does not intersect `"Unit"`). Any "units you control" / "friendly units" / "enemy units" effect almost always means tokens too — use the full `['Unit','Token Unit','Leader Unit']` triplet (drop `'Leader Unit'` only for an explicit "non-leader" restriction). When you write a unit enumeration, **decide explicitly whether tokens count and write the type list to match** — omitting `'Token Unit'` is an easy, silent bug (the engine offers fewer targets; a token-answering test can still pass falsely — see the MZMULTICHOOSE row). Canonical correct reference: SOR_245 Medal Ceremony / `SWUExploitFodder`. (Caught 2026-06-16: Exploit fodder enumerated `["Unit","Leader Unit"]`, so Battle Droid tokens weren't offerable as defeat targets — UI showed "defeat up to 1".)
- **`ZoneSearch`'s `$cardSubtypes` (5th) arg is a DEAD stub in SWUSim.** `CardSubtypes()` always returns `''` (SWU keeps traits in trait data, not subtypes), so `ZoneSearch($zone, $types, null, null, ['Droid'])` silently matches NOTHING (returns 0). Filter by trait with **`GetField($player)` + `HasTrait($obj->CardID, 'Droid')`** instead — the canonical pattern for every trait-gated enumeration (Droid, Trooper, Spectre, Force, …); the choose-target predicates at the top of this section already use `HasTrait`. (Caught 2026-06-16: SEC_122's "−1 per friendly Droid" first tried the `$cardSubtypes` arg and counted 0 discount.)
- **"If you have the initiative" = the `InitiativeCounter` prefix**, not a separate flag: `$holder = strpos((string)GetInitiativeCounter(), 'P1') === 0 ? 1 : 2;` (it returns `P1_CLAIMED`/`P1_UNCLAIMED`/`P2_…`). Test it via GIVEN `WithInitiativePlayer: N` + `WithInitiativeClaimed: true` (`P1OnlyActions` gives P2 the initiative).
- **A played event is already in its own discard when `OnPlayEvent` runs.** `ActivateCard` moves the event to discard *before* calling `OnPlayEvent`, so a card that reads/targets a discard pile sees itself there (e.g. SOR_252 Restock's discard count includes Restock). Account for it in counts, and note such an event can technically target itself (usually harmless). Caught a wrong test expectation.
- **A just-played event lingers as a removed-but-uncompacted entry in its CASTER's hand** during its own resolution — so any handler that collects the **caster's own hand** mid-event (to discard/pick/count it) must call `DecisionQueueController::CleanupRemovedCards()` *before* `ZoneSearch`. Otherwise `ZoneSearch` (skips removed) and `GetZoneObject` (raw array index) disagree: `ZoneSearch` returns `myHand-0` for the survivor while index 0 is still the removed event, so the wrong card (or none) gets acted on. Symptom: the effect "works" in the live engine but the regression shows the caster's hand one too high / the wrong card touched. Only bites the *caster's* hand (an opponent's hand has no removed event in it). Reference: SOR_167 Force Throw choose-self. **Generalized (2026-06-21): ANY hand picker queued from a card that JUST left hand hits this** — `SWUQueueDisclose` (the disclose card/event that triggered it was just removed) calls `CleanupRemovedCards()` before building the MZMULTICHOOSE, else the offered hand mzIDs are offset by the stale slot and resolve to the wrong cards at answer time (coverage came up one icon short). See [[swusim-disclose-mechanic]].
- **Don't smuggle metadata into shared decision PARAMS — use the tooltip (or a dedicated continuation).** A leading pseudo-spec (`DISCLOSEREQ=…`) prepended to a `MZMULTICHOOSE` param's specs INSTANTLY broke server MZMULTICHOOSE handling (5 tests red). MZMULTICHOOSE/MZCHOOSE specs are shared, fragile infra. To pass client-only UX hints (e.g. disclose's required aspects for confirm-gating), append to the **tooltip** with a sentinel the popup strips (`"~REQ~Aspect-Aspect"`) — the server never parses the tooltip semantically. Client reads card data from `window.aspectData` (already emitted to the generated JS dict). See [[swusim-disclose-mechanic]].
- **Multi-step "all within ONE action" (e.g. a Plot window across a leader deploy): intercept `SWUAfterAction` behind a SWUVar flag** rather than fighting `ActivateCard`'s lifecycle. ActivateCard owns its terminal After Action (sync / async SWU_TRIGGER_RESUME / upgrade `_SWUFinalizeUpgradeAttach` — all funnel through `SWUAfterAction`). Set a `SWU_*_IN_PROGRESS` flag; in `SWUAfterAction`, if set, redirect to your orchestrator (re-offer / next step) instead of `SWUSwapTurnPlayer`; clear it + swap when done. For "exclude cards added mid-window" (CR 19.d replacements), use a position window `[0, K-P)` (snapshot count K, increment P per step) — `CleanupRemovedCards` keeps originals compacted at the front and appends new entries at the end. See [[swusim-plot-mechanic]].
- **`BeginSWUAttack($player, $mzID)` auto-resolves a single valid attack target** (runs `ExecuteSWUAttack` immediately) and queues a `MZCHOOSE` only for 2+. For "attack with a unit" event/leader tests, give the opponent only a base so the attack target is deterministic with no extra `AnswerDecision`. It also handles exhausting the attacker and the combat continuation — don't call `SWUAfterAction` after it.
- **OnAttack handlers don't receive the defender.** `$onAttackAbilities["X:0"]` is called with `($player, $hostMzID)` — the attack target is not passed. For abilities that hit "the defender" (e.g. SOR_054 Jedi Lightsaber's granted "give the defender −2/−2"), `ExecuteSWUAttack` exposes it via `SetSWUVar('SWU_CURRENT_DEFENDER', $targetMzID)`; read it with `GetSWUVar('SWU_CURRENT_DEFENDER')` (resolves relative to the attacker's `$playerID`). Guard out base attacks (`strpos($mz, 'Arena') === false`).
- **Verify helper arity before calling it — and grep the name before DEFINING a new one.** `grep -n "function HelperName" SWUSim/**` first, both when *calling* (signatures drift: `HealBase` is **`HealBase($player, $targetPlayer, $amount)`** / `OnHealBase($player, $targetPlayer, $amount)`, NOT the 2-arg form some docs imply — a wrong-arity call passes RED-check then fatals at runtime) AND **before adding your own shared helper.** A generic-sounding name (`_SWUUnitHasUpgrade`, `_SWUHasX`, …) may already exist in another file — redefining it is a fatal **`cannot redeclare function`** that takes down the ENTIRE regression suite (every test errors), not just one card. Reuse the existing definition (mind its param types — `_SWUUnitHasUpgrade(object $unit, …)` is non-nullable, so null-guard the call). The redeclare fatal can also be masked by an unrelated failure (e.g. an ENOSPC temp-disk error swallowing the curl output) — if the WHOLE suite suddenly errors after you add a helper, suspect a duplicate definition first.
- **"Deals combat damage before the defender" (deal-first / first-strike)** rides the `$hasShootFirst` branch in `SWUCombatDamage` (attacker hits first; if the defender is defeated it deals NO counter-damage). The marker is the **`SHOOT_FIRST` TurnEffect** (the deal-first *ordering only*) — set `$hasShootFirst = in_array('SHOOT_FIRST', $attacker->TurnEffects) || $attacker->CardID === 'SOR_198'` (SOR_198 Han Solo has the innate ordering). ⚠ **The SOR_217 "Shoot First" card ALSO grants +1/+0 — that half is a SEPARATE registry `STAT_BUFF` (token `SOR_217`), folded into `ObjectCurrentPower`, not added in combat.** So the producer applies BOTH (`SWUApplyPhaseBuff($mz,1,0,'SOR_217')` + `AddTurnEffect($mz,'SHOOT_FIRST')`); SOR_198 gets only the ordering (no buff). General lesson: when a card's named mechanic bundles an ordering effect + a stat rider, keep them as two decoupled tokens so an innate-ordering card (SOR_198) reuses just the ordering. Test BOTH a kill (defender deals 0 counter → attacker `DAMAGE:0`) AND a survive (defender takes the power and counters). Reference: SOR_217, SOR_198.
- **Restore fires on EVERY attack (a unit OR a base target), not just base attacks** — it lives in `ExecuteSWUAttack` (once per attack, heals the attacker's own base by the Restore value), NOT inside the `theirBase` branch of `SWUCombatDamage`. (Fixed 2026-06-15: it was previously base-attack-only, masked because every existing Restore test attacked the base. Card text is "When this unit attacks, heal X.") When testing Restore on a *unit* attack, pre-damage the attacker's base (`myBaseDamage`) and have the unit survive the combat.
- **New ability registries** need an `include_once` in `GameLogic.php`.
- **`MZCHOOSE` target string** must be pre-computed before the `AddDecision` call; no function calls as inline params.
- **Always call `SWUAfterAction($player)`** at the end of any ability DQ handler that doesn't chain to another action.
- **Passive keyword grants** (e.g. "while X is in play, units gain Ambush") are applied at play time via `CollectEntryTriggers` or a post-play hook. Tag the unit with the **granting card's CardID token** (e.g. `AddTurnEffect($mz,'SOR_100')`) and add a `$turnEffectRegistry` row (`['kind'=>'GRANT_KEYWORD','value'=>'AMBUSH','duration'=>SWU_DUR_PERM]` for while-in-play, omit `duration` for "this phase"). See "Turn-effect registry & durations".
- **Leader deploy is a free epic action.** `SWUDeployLeader` must NOT exhaust resources. Never add `SWUExhaustResources` to the deploy path.
- **`WhenDefeated` units block `PlayHand` even when unimplemented.** If a unit is in `HasWhenDefeatedAbility`, `FlushTriggerBag` queues a `RESOLVE_TRIGGER` DQ entry regardless of whether `$whenDefeatedAbilities` has a handler. That entry makes `AllQueuesEmpty()` return false, blocking ActionMap for all players. Choose test-fixture units that are NOT in `HasWhenDefeatedAbility`.
- **`WithInitiativePlayer: 2` alone breaks `PlayHand`.** ActionMap checks `$playerID == $turnPlayer`. If P2 holds initiative and `WithActivePlayer: 1` is not also set, TurnPlayer defaults to P2 and P1's `PlayHand` silently does nothing. Use `P1OnlyActions: true` instead of the three-line pattern.

### 3e. Verify

Run the regression after each card is implemented:

```bash
curl http://localhost:3400/TCGEngine/zzRegressionSWUSim.php
```

The suite has **no single-test filter that targets one case**: `?filter=` is matched against the compiled harness *filename* (`SchemaBasedTest.php`) before the per-test function name, so `?filter=bodhi` (or any case/card name) matches zero files and runs nothing. To exercise just one case, use the live-engine path in the UI smoke test below (`TestSchemaSetup` → `TestSchemaStep` → `GetNextTurn`), which drives a single schema through the real engine.

**⚠ Clause-coverage gate (before declaring the card done).** Re-read the card text and confirm EVERY enumerated clause/branch (from the Step-2 decomposition) has a passing test that OBSERVES it — not just that the card "works." For a multi-branch conditional grant, **grep the CardID and confirm the impl-hit count matches the branch count**: `grep -rn '<CardID>' SWUSim/Custom/` (recursive — descends `cards/<set>/`) — a 3-branch card (e.g. host-aspect → Raid / Restore / Sentinel) that shows only 2 keyword-function hits has a missing branch; a 2-clause passive (protection + trait grant) that shows only the protection is half-done. This 30-second grep is what catches the "one clause silently absent" bug class (Mythosaur, LOF_261) that a happy-path test sails past.

Debug from output — don't skip steps. Common failure patterns:
- `Call to undefined function Do*()` → missing `Do*` implementation
- `expected X, got 0` on SHIELDCOUNT / DAMAGE → `$playerID` not set before `GetZoneObject`
- `Unknown schema command` → WHEN command not wired in SchemaTestRunner
- `Unknown EXPECT assertion` → assertion regex not added to SchemaTestRunner

Debugging rules learned the hard way:
- **Reproduce a "known / deferred engine bug" via `TestSchemaStep` BEFORE trying to fix it — a later infra rework may have already resolved it.** A plan note flagged JTL_227's "onAttack-mid-combat indirect-split mis-resolves" as a genuine bug to fix; stepping the exact scenario showed it now resolves perfectly (the session-50 indirect rework fixed it as a side effect). The right action was to write the deferred guard test and flip the note, not to "fix" working code. Bug notes age; the engine moves under them.
- **A comment is not evidence the code exists.** A card can *look* implemented because a comment says where its logic "is handled" — `KeywordEffects.php` claimed the combat resolver re-checked SOR_130's "while attacking a damaged unit" Overwhelm, but the resolver never did; the card was fully unimplemented. Before trusting that a passive/keyword is wired, grep the **named consumer** (e.g. `CombatLogic.php` for a combat-time effect) and confirm the card ID actually appears there. Same archaeology habit as the dead-duplicate-function trap — a producer's claim with no consumer is a half-built feature. Also relevant when a `case` exists only in the dead GA-fallback `ObjectCurrentPower`/`HP` (~line 10555): present in the file, absent from the live function.
- **The game log accumulates across the entire suite run.** Entries you grep may belong to a *different* test — misreading the preceding test's log entries as the failing test's once cost hours. Anchor to the current test's boundary before interpreting log lines, or assert via `LASTLOGCONTAINS` instead of eyeballing.
- **When a guarded action doesn't happen, instrument the COLLECTION/loop, not the predicate.** A `&&` short-circuit hides the cause: `if (HP - dmg <= 0 && !Immune($o))` — if `$o` is never even iterated (e.g. `ZoneSearch` didn't return it), an `error_log` inside `Immune()` logs *nothing* and looks like "the guard is firing." Log what the loop is iterating (mzID + CardID + the first operand's value) one level up. A deployed-leader sweep miss looked exactly like a phase/immunity bug until the loop dump showed the leader was never in the search results. (PHP `error_log` may go nowhere in the container. ⚠ **`@file_put_contents('/var/www/html/TCGEngine/.claude/tmp/…')` is NOT reliable in every env — that container path does not always map to the local workspace, so the file never appears locally (cost a debug cycle in the SEC Phase-13 run).** The robust, env-independent probe is **`AddGameLogEntry('ABILITY', 'TAG '.$var…)`** at the point of interest, then read it back via `curl …/GetNextTurn.php?gameName=N&playerID=1 | grep -o 'TAG[^"<~]*'` (drive the scenario with `TestSchemaSetup`+`TestSchemaStep` first). Remove the temp log line when done.)
- **`TestSchemaStep.php`'s `pending` array is the fastest way to diagnose a target-collection bug.** It shows the on-the-wire decision (type + param + tooltip) for each step — e.g. it immediately revealed that a deal-damage MZCHOOSE only listed the enemy arena (deployed leader missing) and that Open Fire (SOR_172) emits an `MZCHOOSE` even for a single target (no `1→PASSPARAMETER` optimization, so a test must answer it). When reusing an existing card in a multi-step scenario, drive it through `TestSchemaStep` first to learn its actual decision shape before writing the WHEN block.
- **`GetNextTurn`'s per-card `CurrentPower`/`CurrentHP` render fields are unreliable for deployed leaders** (often show `-1`/`0` for healthy units) — a snapshot-context artifact, NOT the real engine value. Don't read them when smoke-testing; assert via the regression's engine-side `:POWER`/`:HP`/`:DAMAGE` checks (read `Damage`, `Status`, `TurnEffects` from the raw object instead).
- **If an assertion result contradicts everything upstream, instrument the assertion, not the action.** When the action flow traces correct end-to-end but the EXPECT still fails, dump the raw zone state (including `removed` flags and element count) at assertion time. A phantom `null` zone entry was invisible to all upstream tracing and instantly visible in a raw dump.
- **Fixes to generated files must land in the generator too, then be verified by regenerating.** Patch both, re-run `zzGameCodeGenerator.php?rootName=SWUSim`, and confirm the regenerated file still contains the change (it also won't show in `git diff` — generated files are untracked, so grep for the change directly).
- **Regenerating silently destroys hand-edits in untracked generated files — with zero git evidence.** And the regression suite stays green if the loss is in the transport layer (a hand-wired GetNextTurn piece was once erased this way; tests passed while the UI broke). After any regen, run the UI smoke test below. Treat a *consumer with no producer* — e.g. a `window.*Data` read that nothing assigns — as the signature of an erased hand-patch or a half-built feature.
- **A regen also REVEALS latent schema gaps (the inverse of the erase trap) — a previously-working generated file can mask a schema missing a declaration the generator references unconditionally.** `zzGameCodeGenerator.php` rewrites every generated file from the CURRENT schema, so a stale generated file built under an older (more complete) schema keeps working until you regen for some *unrelated* reason — then a swath of unrelated tests fatal with `Call to undefined function Get<X>()`/`Set<X>()`. The fix is NOT to revert the regen: the schema is genuinely missing that scalar zone's declaration. Diff against the GA schema (the template — `Schemas/GrandArchiveSim/GameSchema.txt`), add the missing zone declaration **and** its `Module: Versions=` entry, and regen again. (Caught 2026-06-17: adding the `TempZone` zone forced a regen that surfaced a missing `MacroGameIndex` scalar — the generator always emits `GetMacroGameIndexArray()` → `GetMacroGameIndex()`, but SWU's schema had only `MacroTurnIndex`; 16 capture/shield tests fatal'd. GA declared `MacroGameIndex - Value:string`; SWU didn't.) Companion habit: **after adding any new zone, run the full regression — a green-before/red-after on unrelated tests means the regen exposed a pre-existing gap, not your feature.**
- **⚠ Running `zzCardCodeGenerator.php` rewrites the WHOLE `GeneratedCardDictionaries.php`, and *with `withPreview=1`* it re-fetches the live card API — whose data can have DRIFTED from the (untracked, no-backup) dictionary the project was built on.**
  ⚠ **CORRECTION (2026-08-19): a PLAIN `php zzCardCodeGenerator.php rootName=SWUSim` is safe** — Phase 1 logs `Loading card array from cache (use withPreview=1 to fetch from API)`, so it rebuilds from the cached corpus and cannot pull upstream drift. The drift warning below applies to `withPreview=1` only. **A plain regen is the REQUIRED first step after any preview-card import** (followed by `Data/ProcessKeywordsSWU.php` for the keyword registries), and it is not the hazardous operation this entry long implied.
  ⚠ **PRECONDITION for any preview-set card: confirm it is IN THE DICTIONARY before researching it.** A card can sit in the tracked `AppCore/SWU/CardMocks.php` and be entirely absent from `GeneratedCardDictionaries.php` — `awk`-ing `$textData` for it then returns EMPTY, which reads exactly like "vanilla, Step-0 no-op" and would mark a real card Done with no code. `grep -c "'<CID>'" SWUSim/GeneratedCode/GeneratedCardDictionaries.php` returning 0 means REGENERATE, not "blank text box". (All three HMW cards of 2026-08-19 were in this state.) A single-card stub regen once pulled: Unicode typography (curly quotes that defeat the generator's straight-`"` grant-style detection, en-dashes in `–3/–3`, non-breaking hyphens in `non‑leader`), reworded triggers, and a corrected stat — silently breaking 5 unrelated tests. **Prefer hand-editing `GeneratedAbilityStubs.php` directly to add ONE card's trigger** — *but only for a true one-off where no regen is planned.* A hand-edit to a generated file is silently WIPED the next time anyone runs the generator (the files are untracked, so there's no git evidence either). **If the work already regenerates** (you're touching `zzCardCodeGenerator.php`, or the card's trigger text isn't auto-detected), put the membership in a generator **manual list** so it survives regen — the generator now has these hooks: `$onAttachedManual` (Phase 5 SWUSim block) and `$manualStubAdditions` (Phase 7, `['whenPlayed'=>[...], 'whenPlayedAsUpgrade'=>[...]]`). (Caught 2026-06-18: a card hand-added to the stub for a "When played as a unit:" trigger the auto-match doesn't catch would have been erased by the same feature's Phase-1 regen; moving it to `$manualStubAdditions` made it durable — verified by a fresh regen reproducing it.) If you must regenerate: the generator now normalizes punctuation (`NormalizeCardPunctuation`), but **run the full regression immediately after** and treat any newly-red unrelated test as data drift (cross-check stats against `cards.json`, which is authoritative). Other *untested* cards may have silently changed — the regression only guards tested ones.
- **Stub detection is coupled to exact text phrasing; the upstream dataset rewords triggers.** `GeneratedAbilityStubs.php` is generated by matching substrings in card text. The current dataset uses phrasings the base rules miss: `"When this unit completes an attack:"` (→ onAttackEnd, not `"On Attack End:"`), `"When Deployed:"` (→ whenPlayed for leaders, not `"When Played:"`), `"When this upgrade becomes attached…"` (→ whenPlayedAsUpgrade, not `"When played as an upgrade:"`), `"When this unit is attacked:"` (→ **onDefense**, not `"On Defense:"` — see the CR-window note below). If a trigger won't fire and `Has<Trigger>Ability(cardID)` returns false despite matching card text, **add the phrasing to the generator's Phase-7 detection** (`zzCardCodeGenerator.php`) — note `Has<Trigger>Ability` stubs come from **`zzCardCodeGenerator.php`** (the API-refetch one), so to avoid a dictionary regen, **hand-edit `GeneratedAbilityStubs.php` to add the one `case`** AND patch the generator's detection (so a future regen keeps it), but do NOT run the card generator just for this. Register the handler in the array matching the trigger window the engine actually fires (`whenPlayedAsUpgrade` dispatches to `OnWhenPlayedAsUpgrade`; the whenPlayed fallback dispatches to `OnWhenPlayed` — they are different arrays).
- **CR window-equivalence — don't invent a new trigger type for an alternate phrasing; map it to the existing window.** Per **CR 15.c**, *"'On Attack,' 'On Defense,' 'When a unit attacks,' and 'When a unit is attacked' abilities all resolve in the same timing window."* So **"When this unit is attacked:" = the On Defense window** (`$onDefenseAbilities["X:0"]`, fired for the defender in `CollectCombatStep1Triggers`); a plan that proposes a brand-new `WhenAttacked` trigger is over-engineering — register it as On Defense. Check the CR (`.claude/SWUSim/refs/comprehensive-rules.md`) before building a new trigger type for any "When a unit [verb]s" phrasing.
- **Being the FIRST consumer of a wired-but-unused window = expect latent bugs; test the cross-player path.** A trigger window can be fully wired in the engine yet have **zero registered handlers** (so it has never actually fired). `On Defense` was exactly this until SOR_196 — `HasOnDefenseAbility` had detected `LAW_121`/`TS26_24` but neither had a handler, so the path was effectively untested. Implementing the first real one surfaced **two latent bugs** worth knowing for any defender/opponent-context trigger: (1) **relative-mzID frame** — the trigger's mzID was captured in the *active player's* frame (`theirGroundArena-N`) but dispatched under the *defender's* controller, so it resolved to the attacker; fix is a frame-flip at the `AddTrigger` site (`preg_replace('/^their/','my',$mzID)` — the defender always sits in the attacker's `their` zone). (2) **single-trigger orchestration owner** — `FlushCombatTriggerBag`'s 1-trigger branch queued `RESOLVE_NEXT_TRIGGER`/`SWU_TRIGGER_RESUME` on the *trigger's owner*, which is the active player for On Attack (works) but the **opponent** for On Defense → the orchestration never drained in the attacker's action and combat hung; fix is to queue orchestration on the **active player** (the effect still dispatches under the EffectStack entry's `Controller`, so it applies to the right player). General rule: when a single combat/entry trigger is owned by the non-acting player, its orchestration belongs on the acting player's timeline. Reference: SOR_196 Chewbacca (first On Defense).

- **Cards readied at "the start of the next round" are NOT readied during regroup itself — the ready loop runs at the next ReadyPhase, AFTER the regroup-resource step.** To observe a post-regroup ready state (e.g. SOR_186 "can't ready this round" leaving a unit exhausted while others ready), drive the action phase to a close with consecutive passes (`P2>Pass` then `P1>Pass` reaches regroup), then resolve the regroup-resource `MZMAYCHOOSE` for **both** players with `P1>ResourcePass` + `P2>ResourcePass` — only then does the new round's ready loop run and the state become assertable. A WHEN block that stops at the first regroup prompt asserts mid-regroup (units not yet readied) and fails confusingly.
- **The regression runner's `answerDecision` diverges from the live `ProcessInput` path for TWO consecutive *opponent* (P2) decisions after a turn-swap in the same WHEN block.** `P1OnlyActions` makes P2 auto-pass (it eats P2's decisions); but even *without* it, the in-process runner only applies the FIRST of two consecutive `P2>AnswerDecision`s when a turn-swap (`P1>Attack` → `P2>Pass` → `P1>Play…`) preceded them — the live `TestSchemaStep` path applies both correctly (verify there: both `MZCHOOSE`s appear and resolve, final state correct). A *single-turn* opponent-multi-decision (`P1>PlayHand` → `P2>Answer` → `P2>Answer`, no intervening swap) DOES work in regression (`Pillage_ForcesDiscard`). **CONFIRMED in Phase F — a single P1 action that queues a cross-player decision drives cleanly in regression, in every shape tested:** `P1>PlayHand` → `P2>AnswerDecision` (opponent MZCHOOSE — SOR_041; or YESNO — SOR_233), **AND `P1>Answer(target/multichoose)` → `P2>Answer(mzchoose/multichoose)`** (caster-decision-then-opponent-decision within the SAME action, no turn swap — SOR_187 caster picks 2 → opponent picks 1; SOR_174 both players keep-2). So the broken case is *narrowly* TWO consecutive `P2` decisions after a turn-swap — NOT "any opponent decision." Write the cross-player test normally (drive `P1>…` then `P2>…`); only fall back to a smoke test for the genuine two-P2-after-swap shape. So: when your card's opponent-choice path can't be driven cleanly in a multi-turn regression test, don't ship a red/brittle test — verify it with a live smoke test and lean on the **shared helper's own single-turn regression** (e.g. `SWUDiscardCards`'s choose-N path is already covered by Pillage; a card that just *calls* it only needs to test its own gating/invocation, not re-prove the helper). Reference: SOR_175 (opponent discards 2-of-3), SOR_187/SOR_233/SOR_174 (Phase F cross-player paths).

- **SEC run (Phases 6–11) regression-driving lessons — three more in-process-runner gaps + two setup shortcuts:**
  - **Cross-player `WhenDefeated` (your unit killed on the OPPONENT'S turn) leaves a pending `RESOLVE_TRIGGER` the runner does NOT auto-drain** → the whenDefeated effect never applies in the snapshot (cost SEC_055's heal-on-defeat; the live step harness showed `RESOLVE_TRIGGER|WhenDefeated|… player:1` still pending after `P2>Attack`). **Fix: test a whenDefeated by having the unit die as the ATTACKER** (`P1>AttackGroundArena:0:0` into a bigger/defended unit, or pre-damage it with `CARDID:1:N` so the counter kills it) — then it resolves inside P1's own action and drains cleanly. (SEC_055, SEC_154, SEC_207, SEC_215, SEC_221, SEC_261 all tested this way.)
  - **TWO consecutive SAME-PLAYER `MZCHOOSE` decisions queued by one event do NOT both drive in the runner** (even the first may not apply) — SEC_232 "draw 3, then put one card on top of deck and another on the bottom" left the deck untouched in regression but resolved end-to-end in the live `TestSchemaStep` path (TOP choose → answer → BOTTOM choose → answer → `pending:[]`). **Guard the drivable prefix** (assert the draw) and verify the sequential picks live; don't ship the red multi-pick test.
  - **A cross-player auto-`PASSPARAMETER` (opponent has exactly 1 legal target) does NOT auto-drain** — the active player's auto-decision drains, the opponent's does not (SEC_147 each-player-discard: P1 auto-discarded, P2 didn't). **Fix: give the opponent ≥2 targets so it's a real `MZCHOOSE`, then answer `P2>AnswerDecision:myHand-0` explicitly** (a single opponent decision after one P1 action drives fine).
  - **Resource setup + assertion:** `WithP1Resources: 3:SOR_046:1,1:SOR_046:0` = 3 ready + 1 exhausted resources (comma-sep `count:cardID:status` groups); assert ready count with `P{n}RESAVAILABLE:K` (works for P1 AND P2). Use these for exhaust-/ready-a-resource cards (SEC_215/216/225/235) and cost-discount cards (assert leftover resources to prove `-N`).
  - **Exhausted leader setup:** `CommonSetup: …/{myLeaderReady:0}` starts P1's leader exhausted (for "ready a non-unit leader" — SEC_188). Assert leader state with `P1LEADER:READY` / `P1LEADER:EXHAUSTED`.
  - **Cost-modifier patterns (Phase 9):** subject-keyed one-shots → `$playCostModifiers[$cardID]`; armed "next X costs less" → a `SWU_…_DISCOUNT_NEXT` global set in the trigger, read in `SWUComputePlayCost`, consumed in `ActivateCard`, cleared at `RegroupPhaseStart` (SEC_110/261); "first X each phase" → a `SWU_…_USED` flag set at the play/attach site (SEC_064 marks at `ATTACH_UPGRADE`). Keyword-grant-to-others (Raid/Restore/Overwhelm/Hidden/Sentinel "each other friendly…") → add a case/loop in the matching `GetConditionalKeyword_X_Value` / `HasConditionalKeyword_X` (SEC_047/099/104/140/201/203) rather than a handler.

- **SEC Phase 12 — combat reactions, ability-loss, interactive prevention (9 new reusable seams):**
  - **`onDefenseFromUpgrade` seam** (SEC_052) — mirror of `onAttackFromUpgrade`: scan the DEFENDER's upgrades in `CollectCombatStep1Triggers`, `AddTrigger($defController,'OnDefenseFromUpgrade',$up->CardID,$defMzForDef)`; `OnDefenseFromUpgradeTrigger` dispatches `$onDefenseFromUpgradeAbilities[CardID]` AND sets `SWU_PENDING_DEF_REACTION` so the combat-pause holds. Register a granted On-Defense-from-upgrade by adding `$onDefenseFromUpgradeAbilities["X"]`.
  - **Disclose woven into On-Defense** (SEC_098 own-unit, SEC_052 upgrade) — the disclose MZMULTICHOOSE is a blocking decision, so the existing combat-pause hops the resume onto the defender's queue exactly like LOF_067's Force YESNO. Just register `$onDefenseAbilities["X:0"]` → `SWUQueueDisclose(...)`.
  - **⚠ `PlayerCanDisclose` cross-context** — it now restores `$playerID` AFTER its hand loop (was before → read the caller's hand). For a disclose whose discloser ≠ the ambient `$playerID` (e.g. SEC_038 Condemn: the DEFENDER discloses but the trigger fires under the ATTACKER), set `$playerID = $discloser` before `SWUQueueDisclose`.
  - **Defender UID re-validation in combat** (SEC_187) — `ExecuteSWUAttack` captures `SWU_CURRENT_DEFENDER_UID`; `SWUCombatDamage` re-resolves the unit target by UID and **fizzles the attack (no damage) if the defender left play before damage** (any On-Defense bounce/defeat), instead of hitting whatever shifted into the stale `theirGroundArena-N`. So a mandatory pre-damage self-bounce On-Defense is just `$onDefenseAbilities["X:0"] = SWUBounceUnit` (synchronous, no pause needed).
  - **Attack-duration LOSE_ABILITIES** (SEC_038 self while attacking, SEC_157 the defender for this attack) — register the CardID with `['kind'=>'LOSE_ABILITIES','duration'=>SWU_DUR_ATTACK]`; since that equals the registry default, `SWUMakeTurnEffect` emits a BARE `'CARDID'` token → `LostAbilities`'s raw `in_array` detects it AND `SWUExpireTurnEffects('attack')` drops it at attack-end. Set it in `BeginSWUAttack` (own, pre-target so line-492 own-OnAttack is suppressed) or in `CollectCombatStep1Triggers` (defender, before the OnDefense collection). The OnDefense collection now gates on `!LostAbilities($defender)`.
  - **⚠ VALUE keywords don't honor suppression** — `GetKeyword_Raid_Value`/`Restore` read the registry directly (no `SWUKeywordSuppressed`). For a lose-abilities unit, guard the COMBAT reads: `$raidVal = LostAbilities($attacker) ? null : GetKeyword_Raid_Value($attacker)` (SWUCombatDamage ~905, Restore ~827). Combat is the only place Raid/Restore matter, so this is complete.
  - **Multi-attack loop** (SEC_103 "any number of other units, even if exhausted") — `SWU_MONMOTHMA_LOOP` var holds the exclude-UID CSV; `_SWUMonMothmaOffer` MAY-offers the remaining OTHER units (ready or exhausted) → `BeginSWUAttack(noBases=true)`. Rides the chained-attack hooks: `CollectAfterAttackTriggers` queues a resume while the var is set; the SWU_TRIGGER_RESUME stack-empty branch re-offers after each attack. NO `SWUAfterAction` (the play's FINISH_PLAY_CARD finalizes — mirror SEC_172).
  - **"When damage is dealt to this unit" reaction** (SEC_143) — POST-damage, no pause. `_SWUOnUnitDamaged($obj)` dispatcher fired from `CollectCombatStep3Triggers` (capture `$combatCtx['attackerTookDmg']` at the counter-damage points; defender via `dealtToUnit`; each gated on survived + >0) AND from `SWUDealDamageToUnit` (survived).
  - **Granted On-Defense via a per-unit marker** (SEC_231) — a non-interactive reaction (e.g. create a Spy) just checks the marker on the defender in `CollectCombatStep1Triggers` and acts directly (no trigger/pause). One token can double as a GRANT_KEYWORD (Sentinel) AND the On-Defense signal.
  - **⚠⚠ Interactive pre-damage prevention** (SEC_101, first one) — **combat path MUST go through `AddTrigger` (a synthetic trigger type), NOT a direct decision**: a plain queued decision leaves `FlushCombatTriggerBag`=0, so `ExecuteSWUAttack` queues `SWUCombatDamage` directly and combat commits with NO pause (the offer never resolves first). The trigger forces the SWU_TRIGGER_RESUME/combat-pause path; the handler sets a one-shot marker `SWUCombatDamage` consumes before each of its **6** unit-damage points (the 3 combat-ordering branches — Shoot First, LAW_086 defender-first, normal-simultaneous — × the attacker + target chains). ⚠ **It's 6, not 4** — the defender-first branch added two; any "prevent / bypass / modify combat damage to a unit" card must touch ALL 6 (ASH_062 The Mandalorian prevent via `_SWUConsumeAsh062Prevent`, ASH_196 Gorian Shard's Corsair unpreventable-bypass via `_SWUDamageUnpreventable` — both prepend their branch to all six chains). Grep `_SWUConsumeAmidalaPrevent` in CombatLogic to enumerate the live set before editing. **Ability path:** add `$skipPrevent` to `SWUDealDamageToUnit`, defer + offer, re-apply (skipPrevent) on decline. **Indirect is exempt for free** — it writes `Damage` directly, never through `SWUDealDamageToUnit` or `SWUCombatDamage`'s unit path.

- **SEC Phase 13 — novel subsystems (reusable seams; folded at the end-of-run retro):**
  - **Source-linked state that ends when the SOURCE leaves play = UID-keyed GlobalEffects flag + a LAZY sweep, not a precise leave-play hook** (SEC_192 Tarkin take-control-reverts-when-he-leaves). Store `SWU_X|{srcUID}|{payload}` on the source's controller; run a sweep (`_SWURevertSec192Steals` from `SWUAfterAction`, next to `SWUFlushDeferredReplacements`) that reverts/cleans any entry whose `srcUID` is no longer in play (`_SWUUnitInPlayWithUID`). This covers ALL leave-play paths uniformly (defeat / bounce / capture / return-to-hand) with one hook; UIDs never repeat so a stale flag can't mis-match. Same idea drives **base captives** (SEC_195 Arrest): bases have no Subcards, so `_SWUBaseCaptureUnit` mirrors `DoCaptureUnit`'s CR 8.34 steps but stores the captive in `SWU_BASECAPTIVE|{cardID}|{owner}`, and `_SWURescueBaseCaptives` (RegroupPhaseStart) rescues via `DoRescueUnit` — note **`DoRescueUnit($captiveSubcard,$hostObj)` ignores `$hostObj`**, so a synthesized `(object)['CardID'=>…,'Owner'=>…]` + null host works.
  - **Per-action tracking ("during their PREVIOUS action this phase")** (SEC_194) — the phase-level `SWU_DMGBASE_` is damage-/phase-scoped, not action-scoped. Set a TRANSIENT in `ExecuteSWUAttack` when the target is a base (`SWU_ACTION_BASEATK`=base owner), then FINALIZE in `SWUAfterAction` into `SWU_LAST_ACTION` = `"{actor},BASEATK,{owner}"` or `"{actor},OTHER"` (every action overwrites it → it always holds the *previous* action; reset at RegroupPhaseStart). The reader checks `opp,BASEATK,me`. ⚠⚠ **`,`-delimited, NEVER `|`** — `|` is the SWUVar KEY=VALUE delimiter, so a `|`-joined value silently truncates to its first field (a `"2|BASEATK|1"` read back as `"2"` → condition always false; cost a debug cycle even though the comma rule is already documented — it bites on *structured values*, not just multi-field specs).
  - **"Can't be played from your hand" = a hand-SOURCE block, not a global one** (SEC_053). Add a `_SWUCantPlayFromHand($cardID)` registry; gate in `ActivateCard` on `strpos($mzID,'Hand')!==false` (so the Plot/resource path `myResources-N` is unaffected) + suppress the hand glow in `CanAffordActivationReserve` (confirmed hand-only caller). Don't reuse `SWUCardPlayBlocked` (that's the global name-block path → would block Plot too).
  - **On-demand Plot-from-resources play** (SEC_245) — reuse the leader-deploy Plot affordability scan (`$Plot_Cards` + `SWUComputePlayCost ≤ ready`) MINUS the `SWU_PLOT_K/P` window gate; MZMAYCHOOSE → guarded nested `ActivateCard` (JTL_089#1 turn/PASS save-restore). ⚠ Ruling: "play a card WITH Plot from your resources" does NOT trigger the Plot keyword's deploy "replace with top of deck" (that's the leader-deploy ability) — the card's own ramp clause is the refill (verify via resource arithmetic: exactly 1 deck card consumed, not 2). "Put top card into play as a resource" = `SWURampResourceReady` (enters READY — the SEC_107 convention).
  - **New play-from-opponent's-discard variant = extend the OTPF/OTPP modifier family** (SEC_205). `OTPN` = "opponent may play from their discard at cost, IGNORING aspect penalties": add it to the modifier check + cost branch in `SWUPlayFromOpponentDiscard` (`cost = CardCost`, no `SWUAspectPenalty`). Combat base-hit (`SWUCollectCombatHitTriggers` `case` gated on `dealtToBase`) mills the defender's deck (`SWUMillTopCard`) and stamps the milled discard entry. "For this phase" rides the existing `SWUClearDiscardModifiers` (RegroupPhaseStart). ⚠ Pre-existing limit: `SWUPlayFromOpponentDiscard` only places UNITS.
  - **Power-at-defeat snapshot** (SEC_035 "if he had 7+ power, return to hand") — the whenDefeated closure runs AFTER subcards (Experience) are stripped, so it reads base power. Capture the real power in `CollectWhenDefeatedTriggers`'s subcards-intact block (the same place JTL_073/SEC_039 read upgrades — and it runs for COMBAT defeats too) into an mzID-keyed global, read it in the closure. The positive test must use a value only reachable via subcards (base <7, Exp-boosted ≥7) so a pass proves the snapshot, not base power.
  - **Per-instance trait GRANT** (SEC_156 "attached unit gains the Rebel trait") — the mirror of the SEC_054 trait-LOSS line: `TraitContains($obj,'REBEL')` returns true when `_SWUUnitHasUpgrade($obj,'SEC_156')`. Counters that use `TraitContains` (not bare `HasTrait`) then see the granted trait; prove it with a counting test where a granted unit changes the tally (value distinguishes grant-counts vs grant-ignored).
  - **In-combat reveal-top-N + trait-match** (SEC_220) — the first decision (OPTIONCHOOSE which deck) is safe in OnAttack (fixed labels, not mz-counted); the reveal + trait-filtered MZMAYCHOOSE run in continuations (safe from the OnAttack `$playerID`-restore skip). Reveal = `array_shift` off the deck (SOR_223 seam), trait union via `CardTrait` split, bottom via `_topDeckPutRemainingToBottom`.
  - **Galen-style "named cards lose ALL abilities while X in play"** (SEC_046) — NAMECARD (SOR_062 NAMEBLOCK template) → `SWU_GALEN|{uid}|{encName}`. The reusable primitive is a CARD-LEVEL helper **`_SWUGalenSuppressesCard($owner,$cardID)`** (non-leader card owned by `$owner`, named by an in-play opposing namer) — it works for cards NOT in play, which a `LostAbilities($obj)`-only approach can't reach. **"Loses ALL abilities" means gating EVERY surface, and they split two ways:** (1) **already covered by `LostAbilities`** — anything that flows through `SWUKeywordSuppressed` (innate/granted keywords incl. Sentinel/**Shielded-on-entry**) or already has a `LostAbilities($attacker)` guard (the combat **Raid/Restore** value reads, line ~996/827 — VALUE keywords don't honor suppression otherwise) — these only need the in-arena object to have `Owner` set (it does). (2) **need an EXPLICIT gate with `_SWUGalenSuppressesCard($player,$cardID)`** (or `LostAbilities($obj)` where an in-arena object is in hand) wherever the surface keys on a CardID / hand card / resource (no reliable object `Owner`): **When Played** (`CollectEntryTriggers`), **When Defeated** (`CollectWhenDefeatedTriggers`), **Plot** (`_SWUEligiblePlotResources`+`PlayerHasPlotsToPlay`), **Smuggle** (`SWUSmuggleResource`), **Piloting** (the Unit/Pilot offer — the hand object's `Owner` is unset, so gate on `$player` not `HasKeyword_Piloting`), a reactive **base trigger** (Force bases in CombatLogic), **shield prevention** (`SWUConsumeShieldToken` → return false; the token stays attached but does nothing), **Events** (`OnPlayEvent` — a named event still pays cost + discards but does nothing), **On Attack End** (`CollectAfterAttackTriggers`, gate `LostAbilities($attacker)`), **combat-hit "deals combat damage"** (`SWUCollectCombatHitTriggers` early-return), **When-Played-as-Upgrade** (`CollectWhenPlayedAsUpgradeTriggers`), **play-cost modifiers** (subject-keyed + the field-source loop in `SWUComputePlayCost`), and **reactive observers** (Gideon/own-/opp-play — use a LostAbilities-filtered count `_SWUCountActiveUnitsWithCardID`, NOT the plain `_SWUCountUnitsWithCardID` which control/"you control N" checks keep, since a suppressed unit is still *controlled*). Also: **base Epic Actions** (`SWUBaseAction`), **Bounty** (all 3 offer sites — capture + the 2 defeat blocks), and the **from-upgrade combat seams** (`onAttack`/`onDefense`/`onAttacked`/`onAttackEnd`-FromUpgrade — gate per-upgrade so a named upgrade grants nothing). ⚠ **The repo has no single ability chokepoint** — "loses ALL abilities" means auditing EVERY trigger COLLECTOR; grep `grep -rn "LostAbilities(" Custom/` to see what's already gated, then sweep the collectors that aren't (events, OnAttackEnd, combat-hit, whenPlayedAsUpgrade, cost modifiers, reactive observers, base epics, bounty, the from-upgrade seams were ALL gaps found by sweeping in two passes after the first cut — budget a dedicated sweep for any "loses all abilities" card). ⚠ **Printed STATS are not abilities** — naming "Experience" must NOT remove the +1/+1 (a deliberate NEGATIVE test); the upgrade stat loop in `ObjectCurrentPower/HP` correctly ignores `LostAbilities`. Continuous + auto-ends when the namer leaves play (lazy `_SWUUnitInPlayWithUID`). Test each surface by playing Galen + NAMECARD (`AnswerDecision:<title>`, spaces OK) then the opponent's matching action.
  - **"At the start of the NEXT action phase, …"** (SEC_073) — arm a GlobalEffects flag that SURVIVES the regroup (do NOT add it to RegroupPhaseStart's clear list — mirror `SWU_HAN_DEFEAT_RESOURCE`); consume + resolve it in `ActionPhaseStart`. A "each enemy unit, its controller pays 1 or it's exhausted" is ONE cross-player MZMULTICHOOSE (set `$playerID=target` before queuing; `cap = min(units, ready resources)`; cap 0 → exhaust all inline): selected = pay 1 each (kept), unselected = exhausted. The multi-round regression drive works: `P1>PlayHand` → `P2>Pass` → `P1>Pass` (→regroup) → `P1>ResourcePass` + `P2>ResourcePass` (→ next action phase, the queued decision appears) → answer it (probe the exact sequence with `TestSchemaStep` first — the `pending` array shows when the decision surfaces).
  - **Win condition** (SEC_145 "you win the game") — set **`global $gWinner; $gWinner = $caster;`** (the same var the base-defeat path sets; the test asserts `P1WIN`/`P2WIN` via `state->winner()`). Arena-control win = arm `SWU_CONFIDENCE|{caster}|{arena}` at play (OPTIONCHOOSE Ground/Space), check at RegroupPhaseStart (caster controls units in that arena via `GetGroundArena/GetSpaceArena($p)` count, opponent controls 0), one-shot consume.
  - **"Play only as your first action in the action phase"** (SEC_145) — a per-player `SWU_ACTED_PHASE` flag set in `SWUAfterAction` (guarded so it doesn't stack) and cleared in `ActionPhaseStart`; gate the card in `SWUCardPlayBlocked` (`$cardID===X && GlobalEffectCount($player,'SWU_ACTED_PHASE')>0`). The play-legality check runs BEFORE the play's own SWUAfterAction, so the caster's first action sees the flag unset. Test by taking any action first (an attack is free) then asserting the card stays in hand.

- **SEC Phase 14 — TWO-SIDED LEADERS (all 18 SEC_001–018; folded at the end-of-run retro):**
  - **The two-sided-leader recipe.** Front ability = `$leaderAbilities["SEC_XXX"]` (BARE CardID — the "Action [...]:" line; `SWULeaderAction` exhausts the leader BEFORE calling the closure, so the closure only PAYS resources, never re-exhausts). Resource cost → `$leaderActionResourceCosts["SEC_XXX"]=N` (gate-checked before exhaust). Per-card availability conditions ("if a friendly damaged unit exists", "if 4+ exhausted units") → a `case` in **`SWULeaderActionAffordable`**. Deploy side = the NORMAL trigger registries under `SEC_XXX:0` (`$onAttackAbilities`/`$onAttackEndAbilities`/`$whenPlayedAbilities`) OR a reactive (combat/hook). A leader-front **passive** (not an Action) is active **while undeployed**: `_SWULeaderReadyUndeployed($p,'X')` for a ready-gated/exhaust-cost passive, or a plain leader-zone-CardID check (`_SWUControlsMonMothma` = `GetLeader` CardID===X) for a continuous one that's on BOTH sides; the deployed-side ability replaces the front passive.
  - **Front-vs-deploy reactive SPLIT** (SEC_013 Luthen, SEC_016 Padmé) — the same reactive trigger on both sides with different payoffs: front = "may **exhaust this leader** → smaller effect", deploy = "may → bigger effect (no exhaust)". ONE trigger/dispatcher fn branches on `_SWULeaderReadyUndeployed` (front) vs `_SWULeaderDeployed` (deploy); the front's exhaust is the cost (YESNO → set `$l->Ready=false` in the `GetLeader` loop, then the effect). Fire it via `AddTrigger` at the event site so it rides the flush — e.g. SEC_013 at the combat **attacker-death** site (next to `SWU_ATTACKER_DEFEATED`), SEC_017 in `SWUCollectCombatHitTriggers`. ⚠ The deploy side and front side use **distinct trigger types** when both can be armed from the same site: bare `SEC_017` (deploy, CardID-keyed) + `SEC_017#1` (leader-front observer for ANY friendly attacker). "a unit or base" target set = `_SWUAllUnitsAndBases` + `DEAL_TARGET|N`; "a unit" only = `_SWUAllUnitsOnly`.
  - **`_SWUFinalizeUpgradeAttach` gained `$suppressAfterAction` (8th param) + returns the triggered count.** Use when a card plays an upgrade then does MORE (SEC_003 Lama Su: attach → deal 1 to the host → close) or when combat owns the close (onAttackEnd play-from-discard). **`prepaid=1` = a clean "−1 cost" discount** (`SWUPayCost($p,$cost,$prepaid)` exhausts `cost−prepaid`). Caller owns the After Action: call `SWUAfterAction` only when `$triggered===0` (a triggered upgrade's own flush owns it). Host-filter via `SWUGetUpgradeValidTargets ∩ <friendly non-Vehicle>`.
  - **⚠ `SWUReturnResourceToHand` Owner==0 latent-bug FIX** (SEC_008 Bail) — resource `Owner` is often **0 (set, not null)** so `intval($obj->Owner ?? $player)` returned 0 → `AddHand(0)` SILENTLY DROPPED the returned card (HANDCOUNT stayed 0). Now defaults `$owner<=0 → $player`. The documented zone-Owner gotcha bites shared helpers too — any `AddHand($obj->Owner …)` on a resource/zone object needs the `<=0 → controller` guard.
  - **Reconciling SPECULATIVE wiring** (SEC_012 Cassian) — when a memory/plan flags a card with speculative wiring from a prior session, grep ALL its sites, **REMOVE** them, and re-derive from the printed text. SEC_012's bogus "immune while initiative" (in `SWUImmuneToHpDefeat`/`SWUAvoidsDefeat`) was deleted; the real "friendly units that damaged an opponent's base this phase can't be attacked (unless Sentinel)" **reused the EXISTING per-unit `SWU_DEALT_BASEDMG_{uid}` flag** (set in combat for SEC_077, cleared at RGS) — grep for an existing per-unit/phase flag BEFORE building new tracking; gated in BOTH `SWUGetValidAttackTargets` loops with a Sentinel exception (SOR_142 pattern). Leader-front passive ⇒ gate on `…CardID==='SEC_012' && empty($l->Deployed)`.
  - **`SWUQueueAnotherAttack` constraint extended with `costlt:N` / `costle:N`** (SEC_006 Yularen) — the chained-attack subsystem (`SWU_CHAINED_ATTACK="rebelOnly,mayDecline,bonus,uid,constraint"`) now supports cost caps. Leader "attack then attack a CHEAPER one" arms `costlt:{firstCost}` before `BeginSWUAttack`; deploy "costs 4 or less" = `costle:4`.
  - **Custom disclose (OR over aspects) ≠ `SWUQueueDisclose`** (SEC_004 Leia) — "disclose [Vigilance, Command, …, or Heroism]" is an OR (reveal a card with ANY one of those icons), NOT the AND-multiset `SWUQueueDisclose` covers. Implement as a plain MZ(MAY)CHOOSE over hand cards with ≥1 matching icon (`array_intersect(SWUCardAspectIcons($cid), $five)`), then read the CHOSEN card's aspects for the follow-up ("a unit that doesn't share an aspect with the disclosed card" = `array_intersect` empty). Shared offer fn takes a `$may` flag (leader mandatory / deploy On-Attack MAYCHOOSE — safe in OnAttack) + a `$closeAction` flag (leader owns close, deploy combat-owns).
  - **Play-then-find (act on a unit AFTER playing it from hand)** (SEC_007 Dryden Ambush-grant, SEC_018 DJ capture) — set `$gPlayGrantTurnEffect='SEC_XXX'` (a findable MARKER `$turnEffectRegistry` row) before the nested `ActivateCard` (with `$gTurnPlayer`/PASS save-restore neutralizing the inner after-action), then scan all 4 arenas for the unit bearing that token. SEC_018 then `DoCaptureUnit($captor,$newMz)`. ⚠ "When Played resolves AFTER capture" is approximated (When Played fires on the normal play path, BEFORE capture — an edge for non-vanilla played units; test with a vanilla unit). "Rescued units enter play ready" = gate `DoRescueUnit`'s entry Status on `_SWULeaderDeployed($owner,'SEC_018')`.
  - **Cross-player leader decision** (SEC_010 Dedra) — "choose an enemy unit; ITS CONTROLLER may …" = leader MZCHOOSE → a **CUSTOM continuation** queues the OPPONENT's YESNO (`$playerID→opp`, decision owner = opp) → a 2nd CUSTOM resolves under the opp frame (YES) or the caster (NO). Drives cleanly in regression as a single P1 action; test with **`WithActivePlayer:1`** (NOT `P1OnlyActions`, which makes P2 auto-pass and EATS the YESNO) + `P2>AnswerDecision:YES/NO`.
  - **DSL/fixture notes:** `AttackGroundArena:idx:BASE` attacks the base directly even with enemy units present (forces `theirBase-0`); needed for "deal/observe base damage with a board". Token-unit fixtures: **TWI_T01** (Battle Droid, 1/1 ground) for "ready/count a token unit"; **SEC_T01** = the Spy token. A deployed-leader reactive that's a FIELD-OBSERVER (keyed on the CardID being in play, e.g. SEC_002 Jabba's amount-aware on-damaged, SEC_011 token-count passive) is testable by placing the leader-unit via `WithP*GroundArena: SEC_XXX:1:0` + the `:1:1:1` deployed leader flag — it exercises the real observer path (the flag isn't strictly needed; the observer reads CardID-in-play). Combat amount-aware reactions: `_SWUOnUnitDamaged($obj,$amount)` now threads the dealt amount (captured as `attackerDmgAmt`/`defenderDmgAmt` in `SWUCombatDamage`) for "deal THAT MUCH" effects.

- **LAW Phase 5-8 lessons (upgrades, bases, two-sided leaders; folded at the end-of-run retro):**
  - **⚠ Cross-player auto When-Defeated triggers don't self-drain — the test needs a trailing `P1>Pass`.** When an ENEMY action (e.g. `P2>AttackGroundArena`) defeats a unit whose granted/own When-Defeated belongs to P1, the `RESOLVE_TRIGGER` CUSTOM is queued in P1's decision queue but NOT processed during P2's action cycle (it's the non-active player's queue). It sits pending. A trailing **`- P1>Pass`** drains it (P1's next action processes the auto-CUSTOM first). Symptom: the trigger fires (`pending: RESOLVE_TRIGGER|…`) but its effect (damage/credit) hasn't applied at assertion time, with 0 failed elsewhere. Do NOT feed `AnswerDecision:-` — that CANCELS the auto-trigger. (LAW_201 Thermal Detonator.) Same-player defeats (P1 attacks and P1's unit dies) resolve inline — no extra step.
  - **⚠ A played upgrade auto-attaches when there's exactly one legal host → its When-Played fires immediately after `PlayHand:N`, with NO separate `ChooseMyGroundUnit` step.** Adding a phantom `ChooseMyGroundUnit:0` then desyncs the very next decision (it gets eaten as that answer). The host-choice prompt only appears with ≥2 legal hosts. Step the flow via `TestSchemaStep` to see whether the pending after `PlayHand` is the host-choice or already the When-Played decision. (LAW_187 Staccato Repeater.)
  - **`UPGRADECOUNT:N` counts Shield (SOR_T02) and Experience (SOR_T01) token subcards too**, not just real upgrades — a host that gets +1 upgrade AND a granted shield is `UPGRADECOUNT:2`. `SHIELDCOUNT:N` counts only SOR_T02 subcards. (LAW_111 Leia's Disguise: the When-Played shield made the host UPGRADECOUNT 2.)
  - **Multi-target damage where targets can DIE mid-resolution: resolve picks to stable keys FIRST** (Token-unit/arena → UniqueID via `SWUFindMzByUID`; Credit tokens → re-resolve `SWUUsableCreditTokenMzIDs` each iteration; hand discards → sort mzIDs DESCENDING by index). Dealing/defeating by the original `myZone-N` strings mis-targets after the first lethal hit reindexes the zone — the same discipline as the SOR_043 mass-defeat row, but it bites `MZMULTICHOOSE`-then-act handlers too (LAW_187, LAW_201, LAW_017, LAW_011).
  - **New per-phase flags go in the central hook + clear at RegroupPhaseStart next to `SWU_FRIENDLY_DEFEATED`:** `SWU_REBEL_DEFEATED` (set in `SWUCollectLeavePlayReactions` when a defeated unit `HasTrait Rebel`; LAW_005 Jyn), `SWU_CREATED_TOKEN` (set in ALL token creators — `SWUCreateCreditToken`/`DoGiveShieldToken`/`DoGiveExperienceToken`/`SWUCreateUnitToken`; LAW_016 The Client). A leader-front PASSIVE-only side (no Action, e.g. LAW_009 Hera) needs `SWULeaderActionAffordable → false` so the engine doesn't offer a phantom `UseLeaderAbility` (the affordability check does NOT verify `$leaderAbilities[cardID]` exists). Same `→false` guard for any DEFERRED leader's front (LAW_014/LAW_015).
  - **Self-defeat-after-attack** = grant the **`LAW_062`** attack-duration marker (unconditional; `SWUMakeTurnEffect('LAW_062',[],SWU_DUR_ATTACK)` → sets `combatCtx['law062SelfDefeat']` → reuses the `LAW_205`/`HeroicSacrificeDefeatTrigger` dispatcher) alongside `SWUAddAttackPowerBonus` + an `OVERWHELM` marker for "attack with a unit, +X/+0 + Overwhelm, then defeat it" leaders (LAW_001 Saw). Granted **When-Defeated via an upgrade subcard** → add to the `CollectWhenDefeatedTriggers` subcard scan (SEC_156/JTL_073 pattern); pass needed payload (host cost, ready-flag) via the **mzID slot** since `FlushTriggerBag` drops `extraParams` (LAW_141, LAW_201).

**Resource-reveal / multi-defeat lessons (Elia Kane SEC_242 + Scanning Officer SHD_114; folded at the standalone-batch retro):**
- **Reusing a generic helper across cards → the card-specific logic lives in the HANDLER, not the helper; resist a cardID param.** `SWURevealResources($activePlayer,$ownerPlayer,$count)` just reveals N resources Ready-first (anti-exploit `mt_rand` tiebreak), card-agnostic. Both Elia Kane (player picks 1 to defeat, replace **ready**) and Scanning Officer (auto-defeat **each revealed Smuggle**, replace **exhausted**) differ ONLY in the post-reveal handler — so no per-card weighting/param is needed. Before threading a cardID through a shared helper, check whether the divergence is actually downstream of it. (See `[[swusim-look-at-opponent-resources]]` for the shuffler's priority order + the "only a REVEALED mzID may be defeated" enforcement for player-pick variants.)
- **⚠ Defeating/moving MULTIPLE cards out of one indexed zone in a single pass — two separate hazards:** (1) **defeat in DESCENDING index order** (each `SWUDefeatResource` runs `CleanupRemovedCards` and compacts, so a low index processed first shifts the rest — same discipline as the SOR_043 / LAW_187 mass-defeat rows, now also for resources); (2) **`MZMove`/`SWURampResourceExhausted`/`…Ready` only mark the SOURCE card `removed` — they do NOT compact it out**, so a loop that replaces N-from-deck must **re-scan for the first non-removed `myDeck` card each pass** rather than blindly taking `myDeck-0` (which stays the spent, now-removed card → only the first of N moves succeeds). Single-move callers (SEC_242) never expose this; the multi-move SHD_114 did.
- **Multi-card deck/hand fixtures are WHITESPACE-separated, optionally bracketed** — `WithP2Deck: [SEC_080 SOR_095 SOR_100]`, NOT comma-separated (`A,B,C` parses as ONE CardID `"A,B,C"` and silently seeds a 1-card deck). `_parseDeckList` trims `[] ` then splits on `\s+`. A wrong-count replacement/draw assertion is the symptom.

**TWI Phase 7-22 lessons (direct-damage → leaders, 16 phases; folded at the autonomous→pair-programmed retro):**
- **~~PRE-EXISTING ENGINE BUG — own-play reactions do NOT fire when the played unit enters the SPACE arena.~~ RESOLVED (re-verified 2026-08-11).** This was true during the TWI port: `SWUCollectOwnPlayReactions` was not reached for a space-unit play, so a "when you play a unit" reaction silently no-opped on space fixtures. **It fires correctly now** — HMW_115 Leia Organa ("when you play another unit that costs 3 or less: heal 1") heals off a space play (SOR_225 TIE/ln Fighter, cost 2) in `LeiaOrgana_TheseAreMyFriends::ACheapSPACEUnitAlsoHeals`, which is the standing guard. The `$isPlay` reaction block in `CollectEntryTriggers` is arena-agnostic. **So DO test the space path** — and note the old advice inverted the risk: steering fixtures to ground would have left the space path permanently unguarded. (Illustrates the standing rule: re-reproduce a recorded engine bug before designing around it — bug notes age, the engine moves under them.)
- **Test-writing: the attacker-choose in an "attack with a unit" leader/event action AUTO-RESOLVES with exactly 1 ready unit** (`SWUQueueChooseTarget` → PASSPARAMETER). Do NOT answer it — only answer the attack TARGET's `MZCHOOSE`. Over-answering feeds the (superfluous) attacker answer to the target choose → the attack mis-targets and the assertion is confusing (attacker takes the wrong counter). Seed ≥2 ready units only if you actually want to exercise the attacker pick.
- **⚠ `SWU_PLAYED_VILLAINY` and the other play-flags at `ActivateCard` ~L10030 are in the UNIT branch — EVENTS never reach them.** A per-phase "you played an event this phase" flag (TWI_014 Asajj) must be set in **`OnPlayEvent`** (fires for every event), not the unit-play block. (Clear it at RegroupPhaseStart.) Same trap for any "played a [type] card this phase" flag whose type includes events.
- **Chained-attack `SWU_CHAINED_ATTACK` already supports a bare-TRAIT constraint.** `"0,0,0,{uid},Droid"` (5th CSV field) restricts the chained attacker to Droid units (the resolver's final `elseif` does `!HasTrait($o->CardID, $constraint)`). So "attack with a Droid, then another Droid" (TWI_082) is ~15 lines — no new constraint code. (space/ground/costlt:/costle: are the other constraint forms.)
- **Nested play-from-HAND during an event resolution (TWI_225): TWO gotchas.** (1) The chosen `myHand-N` mzID can go STALE by the time the `#0` continuation runs (the event's `FINISH_PLAY_CARD` block-10 discard shifts the hand) — resolve the chosen object's CardID first, then re-find its CURRENT hand index. (2) The `ActivateCard($p,$mz,false,$discount)` discount floors at 0 but the **off-aspect penalty still applies first** (`cost = SWUComputePlayCost − discount`), so a played unit's cost can be higher than its printed cost minus the discount — budget `printed + aspect_penalty − discount` in the test (a Vigilance/Heroism unit under a Cunning leader is +4). Wrap the nested `ActivateCard` in the `$gTurnPlayer`/`PASS` save-restore.
- **`GetBase($player)` returns an ARRAY — use `$base[0]->Damage`, never `$base->Damage`** (a `$base->Damage` read is null → a "15+ base damage" gate silently never fires).
- **A self-re-queuing budget/capture loop (Cad Bane TWI_187) re-offers with the ORIGINAL zone indices — the board does NOT compact mid-loop** (`DoCaptureUnit`/`SWUDefeatUnit` mark `removed` but the next MZMAYCHOOSE's offered set already excludes them). So the re-offer lists `theirGroundArena-1&2` (not `-0&1`) after capturing index 0 — a test answers the CURRENT offered index, not a recompacted one. (Same family as the resource multi-defeat re-scan.)
- **"Random unit or base" can't be deterministically collapsed** (both bases are always in the pool, ≥2 targets) — implement with `array_rand`, `AddGameLogEntry` a spaceless tag (`TWI202_HIT`), assert `LOGCONTAINS:TWI202_HIT`, and smoke-verify a real target took the damage via `TestSchemaStep`+`GetNextTurn`.
- **Leaders — both sides, fast recipe.** Front `Action:` = `$leaderAbilities["CID"]` (bare CardID; `SWULeaderAction` exhausts the leader BEFORE the closure — the closure only PAYS resources + does the effect + closes). Resource cost → `$leaderActionResourceCosts["CID"]=N`; per-card conditions ("if a friendly unit was defeated this phase", Coordinate, "needs a damaged enemy") → a `case 'CID':` in **`SWULeaderActionAffordable`** (a leader with NO front Action — pure passive + Epic, e.g. Nala Se TWI_001 — needs NO `$leaderAbilities` entry; the affordability guard's `if (!isset($leaderAbilities[$cardID])) return false;` suppresses the phantom glow). Epic deploy is 100% generic (threshold = leader's printed cost — no code). Deployed side = the normal registries under `CID:0` (`$onAttackAbilities`/`$whenPlayedAbilities` for On Attack / When Deployed) + deployed passives as field-presence checks in `ObjectCurrentPower/HP` (`_SWULeaderDeployed($ctrl,'CID')`) or the `HasConditionalKeyword_*` fns; **deployed-side keywords (Sentinel/Restore/Overwhelm) are auto-derived by the generator from `deployTextData`** — no wiring. A deployed "each OTHER friendly unit gains X" is one line in `HasConditionalKeyword_X` gated on `_SWULeaderDeployed`. Test a front side with `myLeader:CID:1` + `UseLeaderAbility`; test a deployed side with `myLeader:CID` + `DeployLeader` (Epic needs ≥ printed-cost resources) then attack, OR `myLeader:CID:1:1` to seed it pre-deployed.
- **`SWUDefeatUnit($player, $mzID)` is 2 args (player FIRST)** — a 1-arg `SWUDefeatUnit($mz)` fatals the whole action; grep an existing call before writing one.
- **Grant tokens `'SENTINEL'`/`'SABOTEUR'`/`'RAID'`(+value)/`'OVERWHELM'` are ready-made registry rows** — `AddTurnEffect($mz, 'SENTINEL')` grants Sentinel this phase; `SWUMakeTurnEffect('RAID',[1],SWU_DUR_PHASE)` grants Raid 1. No new registry row needed for a plain "give a unit [keyword] this phase" card.

**TWI Phase 23-27 lessons (subsystem/complex cards; folded at the end-of-run retro):**
- **⚠ `SWUTakeControlOfUnit($newController, $mz)` returns the new mzID in the NEW CONTROLLER's frame** — it computes `GetMzID()` while `$playerID = $newController`, so the returned string (e.g. `"myGroundArena-N"`) is relative to `$newController`, NOT your handler's `$playerID`. The single-controller "take control" idiom (LOF_189: `$new = SWUTakeControlOfUnit($player,…); AddTurnEffect($new,'TEMPORARY_STEAL')`) works because `$newController === $player`. But when you take control FOR someone else (a 2P control SWAP — TWI_204 has the OPPONENT take a unit), the returned mzID is in the opponent's frame: set `$playerID = $opp` before `AddTurnEffect($new,…)`/any use, else the marker lands on a slot in the caster's arena (wrong/absent unit). Reuse `TEMPORARY_STEAL` for "control until regroup" — `RegroupPhaseStart` auto-returns each such unit to its Owner (no revert code). Symptom that caught it: only one of the two swapped units reverted at regroup.
- **"Becomes a copy of X" (TWI_116 Clone) = CardID swap + an `IsClone`-style flag + leave-play revert.** CR §2/§9.2: a card's **printed attributes INCLUDE its text box / abilities** — a "copy" shares name/cost/aspects/traits/arena/power/HP **and abilities/keywords**. So set the entering object's `CardID` to the copied card and ALL attribute/ability/keyword/arena/entry-trigger reads resolve for free (place via the copied `CardID`, run `CollectEntryTriggers`/`SWUApplyPassiveEntryGrants` with it so the copied When Played + entry keywords fire). Two must-dos: (1) mark it with a durable flag for the bits the dictionary can't give — the granted trait (`TraitContains` special-case), non-unique (`SWUEnforceUniqueness` skip); (2) **revert `CardID` to the real card on EVERY leave-play** or you corrupt deck/discard ownership — the choke is `SWUAddToDiscard(..., $sourceObject)` (reverts when `$sourceObject->IsClone`), but confirm the defeat path PASSES the object: `SWUDefeatUnit` did **not** originally (fixed to pass `$obj`); also patch capture (`DoCaptureUnit`) + bounce (`SWUBounceUnit`). The intercept for the play-time "may become a copy" choice goes in `SWUBeginPlayCard` (mirror the Piloting Unit/Pilot choice), stashing the chosen CardID in a global that `ActivateCard` consumes.
- **A durable per-object bit needs a REAL schema field — dynamic props aren't serialized.** `$obj->foo = true` (an undeclared property) survives in-process but is DROPPED by the per-action gamestate round-trip in real games (`Serialize()` only writes declared fields). To add one: append `Foo:boolean=false` to the zone's line in `Schemas/SWUSim/GameSchema.txt` (append at END → backward-compatible via the `count($arr) > N` parse guard) AND hand-patch `SWUSim/ZoneClasses.php` for BOTH `GroundArena` and `SpaceArena` (property decl + parse at the new index + serialize) to match what the schema-driven generator would emit. **Guard it with an `UndoCycle` test** — that `SaveVersion→LoadVersion` round-trip is the only in-process test that exercises serialization (a non-persistent field passes every other test but breaks live).
- **`LostAbilities($obj)` is the central "this object has no abilities" cascade (~26 gates):** combat On Attack/On Defense/combat-hit/attack-end triggers, **keyword suppression** (`SWUKeywordSuppressed` calls it), unit-action affordability, reactive-observer collectors, defeat-replacement. To make a whole CLASS lose all abilities (TWI_255 Brain Invaders: "each leader loses all abilities except epic actions"), extend `LostAbilities` with the discriminator (`IsLeaderUnit($obj) && _SWUFieldPresence()`) — put the CHEAP discriminator FIRST so the hot non-leader path short-circuits before any board scan. That covers the deployed side; the **front (undeployed) leader Action is separate** — gate `SWULeaderActionAffordable` (returning false there also stops the direct `SWULeaderAction` dispatch, which re-checks affordability). **Epic deploy is gated by NEITHER** (separate path) — so "except epic actions" is free. Gaps to note: "can't gain abilities" and initiative-/defeat-triggered FRONT reactive abilities aren't centrally gated; deployed-leader field-presence passives that buff OTHER units (keyed on `_SWULeaderDeployed`, not the leader's own abilities) aren't suppressed.
- **Field-wide GRANTED activated Action (TWI_047 Satine: "each unit incl. enemy gains Action […]")** rides `SWUGetUnitActionProvider`'s fallback: after the own-CardID/upgrade checks, `if (_SWUGranterInPlay()) return 'GRANTER_CID'`, then register `$unitAbilities['GRANTER_CID']` + `$unitActionCostKind['GRANTER_CID']='exhaust'`. The provider is object-based, so **each unit's own controller activates it on their turn — enemy units work for their controller with NO `$anyPlayerUnitActions`** (that registry is only for "ANY player uses THIS one unit's action", LAW_156). Affordability is auto-true (no `SWUUnitActionAffordable` case needed) unless the effect has a precondition. A unit with its OWN action keeps it (single-provider model surfaces one — the grant is shadowed for that unit; document it).
- **A novel COMBAT variant (Maul 2-defender) — write a dedicated pragmatic routine, don't refactor the 580-line `SWUCombatDamage`.** Reuse the primitives: `_SWUShieldOrReduceCombat` (shield/reduction), `_SWUConsumeAmidalaPrevent`/`_SWUConsumeAsh062Prevent`/`_SWUDamageUnpreventable` (the prevention chain), the defeat block (discard/leader-return/`SWU_*_DEFEATED` flags/`_SWUUnitDefeatReplacement`), then `SWUExpireTurnEffects(SWU_DUR_ATTACK)` + `CollectCombatStep3Triggers` (batched When Defeated) + `CleanupRemovedCards` + `SWUAfterAction` (guarded by `!_SWUInTriggerResumeMode()`). **Snapshot all powers up front** so simultaneity holds (a defeated defender still deals its counter). Skip exotic per-card modifiers the card can't have and document the gap.
- **Official rulings can POST-DATE the set's CR** (Maul/Clone are TWI; the bundled CR is v9.0). When the CR can't settle a timing/interaction, surface the specific ruling question — the user supplied the official rulings mid-implementation (Maul: base+unit forbidden, Sentinel forces ALL defenders, Overwhelm combined-excess; Clone: capture→rescue re-choose). Don't guess a novel interaction as if the CR covers it.

**TS26 Phase 1-15 lessons (autonomous set, all 78 cards were mechanical mirrors of existing seams; folded at the autonomous→pair-programmed retro):**
- **~~This branch has NO Twin Suns N-player helpers~~ — SUPERSEDED (Twin Suns merged; marked stale 2026-09-10).** At the TS26 port `OpponentsOf` & co. were undefined on main, so this note said to use `OtherPlayer()`. That advice is now WRONG: `OpponentsOf` / `GetLiveSeatsArray` / `SWUQueueChooseOpponent` exist and are REQUIRED, and `OtherPlayer()` as "the other side" is the two-seat bug. Follow "★★ TWIN SUNS — every card with a player reference is a 3–4 seat card" above.
- **⚠ When a nested play silently no-ops, suspect OFF-ASPECT COST first, not a code bug.** `SWUPlayTopDeckCard` / `DISCOUNT_PLAY_FROM_HAND|N` / `SWUPlayDiscardUnitDiscounted` / a nested `ActivateCard` all no-op when the effective cost exceeds ready resources — and a Villainy/off-side unit under a non-matching base/leader is **+2 per unmatched pip** (SEC_080 played "for 2" under a Villainy leader but costs **4** under a Cunning/Vigilance one). An UNDEPLOYED leader contributes NO aspects; a DEPLOYED leader unit DOES. When a "play the top card / play from hand" test shows an empty arena, bump `myResources` generously (or match aspects) before touching the handler. (Cost 2 debug cycles: Dooku's Palace, Ahsoka front.)
- **"Entered play this phase (incl. tokens and leaders)" = the new `SWU_ENTERED_PHASE_{uid}` flag** (TS26_02 Anakin / TS26_04 Padmé). Set it at **`CollectEntryTriggers`** (the universal PLAYED-unit funnel — the deploy path calls it too, so deployed leaders are covered) AND at **`_SWUCreateOneToken`** (tokens do NOT go through CollectEntryTriggers). Cleared at RGS. Distinct from `SWU_PLAYED_UNIT_{uid}` (hand-plays only; Luke SOR_005 semantics — don't extend that one to tokens/leaders). Read: `GlobalEffectCount($ctrl, 'SWU_ENTERED_PHASE_'.$uid) > 0`.
- **Two-sided / multi-window leaders: a shared handler needs a close-flag param** so the FRONT Action closes via `SWUAfterAction` while the DEPLOYED On-Attack / When-Attack-Ends lets combat own it. Pattern: `"CARD#0|{arg}|{close}"`, and in the handler `if ($close === 1) SWUAfterAction(...)`. Used by Maul TS26_03 (front+WhenDeployed+OnAttack) and Rex TS26_06 (front+OnAttack). Front-side leader passives ("while you control this undeployed leader, …") gate on `GetLeader($ctrl)` CardID + `empty($l->Deployed)`; deployed-side on `_SWULeaderDeployed`; the two are mutually exclusive so both clauses can live in the same `HasConditionalKeyword_*`.
- **"Next EVENT/unit you play this phase costs N less" is a count-based flag** `SWU_<CARD>_DISCOUNT_NEXT`: arm N copies, subtract `GlobalEffectCount(...)` in `SWUComputePlayCost` (gated on `CardType Event`/`Unit`), consume in `ActivateCard` (RemoveGlobalEffect for one-shot, or `SWUClearGlobalEffectsByPrefix` to consume all), clear at RGS. TWI_121 (unit) and TS26_35/TS26_06 (event) are the templates.
- **An undeployed-leader "when you play an event" reaction hooks `OnPlayEvent` directly** (NOT `SWUCollectOwnPlayReactions`, which scans deployed units only). Guard on `_SWULeaderReadyUndeployed($p, 'CARD')`; queue the reactive YESNO at the TOP of `OnPlayEvent` before the switch. Exhaust the undeployed leader by setting `$l->Ready = false` in the `GetLeader` loop. (TS26_08 Ahsoka front.)
- **`CHAINED_ATTACK` now takes a noBases flag** (`"CHAINED_ATTACK|{bonus}|{noBases}"`) for "attack with another unit that can't attack bases" (TS26_04 Padmé). `SWUQueueAnotherAttack` filters READY units only + allows bases — roll a custom entered-units may-choose → `CHAINED_ATTACK|0|1` when you need include-exhausted / noBases / an entered-this-phase filter.
- **Reminder-text keyword arithmetic**: `Grit` is **+1/+0 (power only)** in this engine, NOT +1/+1 — a Grit unit's *remaining* HP is unchanged by damage, so it can still be killed normally (don't assume the Grit paradox). `Raid N` is a while-attacking power bonus (not a heal — that's `Restore N`). Read the parenthetical reminder in `$textData`; don't infer from the keyword name. (Cost the Dooku's Solar Sailer test — confused Raid 2 for Restore 2.)
- **Count-distinct-keywords helper (Darksaber TS26_22 / Maul TS26_03):** build a set over the bool keywords via `HasKeyword_{Kw}($obj)` (Sentinel/Ambush/Overwhelm/Grit/Saboteur/Shielded/Hidden/Bounty) PLUS the VALUE keywords via `GetKeyword_{Kw}_Value($obj) > 0` (Raid/Restore) — value keywords have no `HasKeyword_` boolean. Count `Experience` tokens by scanning `Subcards` for `SOR_T01`.
- **The overwhelming majority of a set's cards are mechanical mirrors of an existing seam** — before building anything, grep for the twin: opp-may-ready-resource=SEC_215, granted-WhenDefeated-give-Exp=SHD_104, look-top-play/discard/leave=SOR_192, deployed-each-other-Overwhelm=TWI_009, next-X-discount=TWI_121, may-pay-N-then-effect=TWI_212, play-a-hand-unit-then-act-on-it=SHD_013, count-capped-attack-loop=SHD_145, upgrade-granted On-Attack=`$onAttackAbilities[UPGRADE:0]` via the OnAttackFromUpgrade scan, granted-WhenDefeated=the `CollectWhenDefeatedTriggers` subcard scan + a `DispatchTrigger` case. The real work is finding the existing twin, not inventing plumbing.

**TS26 Phase 16-18 lessons (pair-programmed, cross-player reactions & control transfer):**
- **⚠ A cross-player reaction queued as a raw `AddDecision(nonActivePlayer, "CUSTOM", …)` mid-combat SITS PENDING and never drains** — the non-active player's queue isn't processed during the attacker's action (cost the Moralo TS26_73 "when your base is dealt combat damage: may deal 1" debug — the CUSTOM sat on P1's queue while P2 attacked). Route the base-owner reaction through the **combat trigger bag**: `AddTrigger($baseOwner, 'CARD', 'CARD', '')` in `CollectCombatStep1Triggers` (fire on the **base-attack** window — `strpos($defenderMzID,'Base')!==false`) + a `DispatchTrigger` case that builds the may-choose and sets `SetSWUVar('SWU_PENDING_DEF_REACTION','1')` (identical to Barriss TS26_78's On-Defense pause). It drains cross-player and the reactor answers via `P2>AnswerDecision`. Firing at base-attack rather than strictly post-damage is a benign timing simplification. Do NOT reach for the raw AddDecision path for a non-active reactor.
- **Mutual / cross-player discard where the OPPONENT also makes a choice** (Reveal Intentions TS26_80 "each player discards from the hand of the player to their right"): build each decider's target list with `$playerID` set to **that decider** first (so `ZoneSearch("theirHand")` is relative to them), and use **ONE handler keyed off `$player`** (the decider) for both sides — the hand owner is always `OtherPlayer($player)`. The opponent's decision drains inside the same resolution and is answered as `P2>AnswerDecision:theirHand-N` (cf. SEC_147 for own-hand discards). A trailing "then each draws" `CUSTOM` queued LAST drains after the cross-player decision (verified: both draws land).
- **⚠ A relative-mzID universal handler must set `$playerID = intval($player)` (the decider) before resolving `$lastDecision`** — `APPLY_PHASE_BUFF/DEBUFF/BOUNCE` already do; **`DEAL_UNIT_DAMAGE` did NOT** (fixed), so a non-active decider's `theirGroundArena-N` target resolved under the wrong frame and hit the wrong unit (cost the C-3P0 TS26_15 ping debug). When a **non-active** player deals unit damage / buffs / bounces via a queued choice, confirm the handler re-sets the frame; if you write a new relative-mzID universal handler, set `$playerID` at the top.
- **A non-leader unit's activated Action usable by a NON-OWNER** (C-3P0 TS26_15 "only opponents may use"): register `$unitAbilities["CARD"]` (default `'exhaust'` cost kind — SWUUnitAction pays the exhaust; don't re-exhaust in the closure) and gate the restriction in **`SWUUnitActionAffordable`** (owner-block: `intval($player) === intval($actor->Owner ?? $player) → false`), which covers BOTH the clickable-action list and the activation. Permanent control transfer = `SWUTakeControlOfUnit(OtherPlayer($player), $mzID)` in the `$whenPlayedAbilities["CARD:0"]` handler (it strips `TEMPORARY_STEAL` → permanent; preserves `Owner` so the gate still identifies the original owner).
- **⚠ Played units enter EXHAUSTED in this engine** (not ready) — you CANNOT test a just-played unit's `Action [Exhaust]` the same round; advance a round so the ready phase readies it: `…play… , P2>Pass, P1>Pass, P1>ResourcePass, P2>ResourcePass, <now the unit is ready>`. Also: the unit-spec DSL is `cid:ready:damage:turnEffects` with **no controller override**, and `WithGroundUnitForPlayer` places a controlled unit in the OWNER's arena (not the controller's), so it does NOT model a transferred unit — drive a real play+transfer when you need owner≠controller.
- **~~Twin Suns politics cards degrade to a 2P reading~~ — SUPERSEDED (marked stale 2026-09-10).** Written when main had no N-player helpers. "An opponent takes control" / "only opponents may use" now get the real N-player reading (`SWUQueueChooseOpponent`, `OpponentsOf`) plus a far-seat section — see the Twin Suns policy above.

**UI smoke test.** The regression suite runs in a single PHP process and is blind to the transport layer: persistence, wire pieces, `window.*Data` assignment, glow flags. For any card whose behavior surfaces in the UI (logs, reveals, glows, decision menus), verify the real request roundtrip headlessly:

```bash
# Build a real game from a test schema (DEVENV bypasses auth in the container)
curl -s -X POST "http://localhost:3400/TCGEngine/SWUSim/TestSchemaSetup.php" \
  --data-urlencode "schema@SWUSim/Tests/Cases/sor/MyTest.md"
# → {"gameName":N,"whenSteps":[…]}; then fetch the rendered state ("<~>"-separated pieces)
curl -s "http://localhost:3400/TCGEngine/SWUSim/GetNextTurn.php?gameName=N&playerID=1&lastUpdate=0"
```

**`TestSchemaSetup.php` applies only the GIVEN** — it builds initial state and *parses* (does not execute) the WHEN steps, returning them in `whenSteps`. To actually drive the scenario — and crucially to reach and answer **interactive decisions** (popups, MZCHOOSE, OPTIONCHOOSE, glows) that the bare `GetNextTurn` snapshot can't surface — feed WHEN lines one at a time through `TestSchemaStep.php`, fetching `GetNextTurn` between steps:

```bash
# Execute one WHEN line through the REAL engine (ProcessInput path); repeat per step.
curl -s -X POST "http://localhost:3400/TCGEngine/SWUSim/TestSchemaStep.php" \
  --data-urlencode "gameName=N" --data-urlencode "step=- P1>PlayHand:0"
# → {"success":true,"autoResolved":..,"pending":[{"player":1,"type":"OPTIONCHOOSE","param":"…","tooltip":"…"}]}
curl -s -X POST "http://localhost:3400/TCGEngine/SWUSim/TestSchemaStep.php" \
  --data-urlencode "gameName=N" --data-urlencode "step=- P1>AnswerDecision:OK"
```

The `pending` array in the `TestSchemaStep` response is the authoritative view of the on-the-wire decision (type + param + tooltip) — e.g. it's what proved a snapshot popup param still carried a card that had *already* been discarded. This is the only smoke path that exercises decision menus end-to-end. This exercises state → `WriteGamestate` → `ParseGamestate` → `GetNextTurn` — the path the suite never touches. For **hidden-information abilities** (private deck peeks, opponent-hidden reveals), fetch GetNextTurn as *both* `playerID=1` and `playerID=2` and confirm private entries only appear for the entitled seat. `LOGCONTAINS` cannot catch leaks — it reads the unfiltered in-process log; only the per-viewer GetNextTurn payload proves the filtering.

---

## Step 4 — Update Set Implementation Tracker

After all cards in the batch pass and the regression is green, check for a per-set tracking file.

For each unique set in the batch (derive from card ID — e.g. `SOR_189` → set `SOR`):

```bash
# Check if the tracker exists (lowercase set name)
ls SWUSim/docs/{lowercase_set}-implement.md 2>/dev/null
```

If the file does **not** exist: nothing to do.

If the file **exists**: append each implemented card ID to the `### Already Done` comma-separated list. The list is on the line immediately after the `### Already Done` heading.

```bash
# Example: add SOR_189 to the Already Done list in SWUSim/docs/sor-implement.md
# Read the current Already Done line, append the new IDs, write it back using the Edit tool.
```

Use the **Read** tool to fetch the current file content, locate the `### Already Done` line, then use the **Edit** tool to append the new card ID(s) to the end of that comma-separated line. Do not reformat or reorder existing IDs.

If a card is in the batch but already appears in `Already Done`, skip it.
