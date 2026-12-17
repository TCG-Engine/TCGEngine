---
name: swusim-implement-set-plan
description: Use when the user wants to drive a whole multi-batch SWUSim implementation plan doc (e.g. docs/<set>-complex-plan.md) to completion in one session — "run/execute the <set> plan", "work through the remaining phases". For many card batches across phases at once; for a single batch use swusim-implement-card. Pass --iterative to implement ONE CARD PER PASS and stop for review after each (use for preview sets and any run the user wants to review card by card).
---

# SWUSim Implement Set-Plan

Thin orchestrator: drive a multi-batch implementation **plan doc** to completion by looping `swusim-implement-card` per batch, keeping the plan + set tracker current, and folding a retro into the card skill at two checkpoints — the autonomous→pair-programmed handoff and the end of the run. The plan doc (e.g. `docs/<set>-complex-plan.md`) is the source of truth for *what* to build and in *what order*; this skill is the loop that runs it. It writes no card logic itself — `swusim-implement-card` does that. Keep in mind the 98% confidence rule established in the `swusim-implement-card` skill itself. This is per card. Not per batch. **For leaders it is also per *side*:** the leader (front) side AND the leader unit (deployed `deployTextData`) side are separate ability sets that must *each* independently clear 98% — a leader with a finished front Action but an unimplemented deployed On Attack / When Deployed / passive / deployed Action is **not** Done (the ASH/LOF deployed-side gaps in `SWUSim/docs/leader-gaps.md` are exactly this miss). Don't mark a leader done on its front side alone.

> **★ CARD RULINGS — read before implementing any card from a RELEASED set.**
> `.claude/SWUSim/refs/card-specific-rulings.md` is the official card-database clarification list
> (9 sets · 962 cards · 1618 rulings). It settles the questions printed text leaves open and **frequently
> contradicts the obvious reading**, so a batch implemented without consulting it will encode plausible
> guesses. `swusim-implement-card` (which this plan drives) makes it the FIRST of its four self-review
> sources; that applies to every card in every batch here.
> - Search by CARD NAME (`### <Name>` / `### <Name> - <Subtitle>`), never by set — reprints are filed
>   under the set whose ruling issued them.
> - ⚠ A phrase repeated across many cards is a **KEYWORD** rule, not a per-card exception — implement it
>   once in the keyword and the whole batch benefits.
> - ⚠ **PREVIEW SETS ARE ABSENT** (no HMW/IC27), which is exactly the `--iterative` preview case: reason
>   from the CR + the closest released analogue and FLAG the assumption in the per-card summary.

## Modes — default (batch, autonomous) vs `--iterative` (one card per pass)

**Default:** the loop unit is a **batch**, the user gives ONE "go", and the run proceeds unattended
(Steps 2–4 as written).

**`--iterative`:** the loop unit is a **single CARD**, and the run **stops after every card** for the
user to review before the next one starts. Use it when the user says "one at a time", "let me review
each card", or on a **preview set** where cards arrive a few at a time and each deserves a dedicated
look. It is a mode switch, not an extra step — where the two disagree, the rules below win:

| | default | `--iterative` |
|---|---|---|
| loop unit | batch | **one card** (a leader = one card, BOTH sides, in one pass) |
| approval | one "go" for the whole range | **stop and hand off after every card** |
| Hard-tier / ambiguous card | defer to backlog, keep running | **raise it at that card's own review** — its turn already stops, so there is nothing to defer to |
| retro | two checkpoints | **at the end of the run**, or whenever the user calls it |
| regression | green-gate per batch | green-gate **per card** |

### The `--iterative` loop

1. **Pick the next card** and say which it is, plus how many remain, BEFORE starting work.
2. **Implement exactly that one card** via `swusim-implement-card` — full 98% bar, full coverage matrix,
   section floor, `COVERAGE:` ledger. Same quality bar as default; only the batching changes.
3. **Green-gate it**, then update the plan doc + set tracker for that card alone.
4. **STOP and hand off for review** (format below). Do not start the next card, and do not
   "just get a head start" on it — the review may change how the next one is built.
5. On the user's go-ahead, repeat. A bare "next"/"go"/"continue" means *proceed to the next card*.

### The per-card review hand-off — what to actually put in front of the user

Keep it short enough to read in one pass. Every card review states:

- **The card**: ID, title, and its printed text (both sides for a leader) — so the user can judge the
  implementation against the text without looking it up.
- **What you built**: the handler(s) and any shared helper touched, in a sentence or two.
- **The judgement calls**: every place the text was ambiguous and you picked a reading — this is the
  part the user is actually reviewing. Say what you chose and why. If there were none, say so.
- **Coverage**: sections added and which matrix cells they cover; call out the NEGATIVE and the
  request-boundary cell explicitly, since those are the two most-skipped.
- **Suite**: before → after counts, `0 failed`.
- **Anything you could not settle**: a ruling question, a design fork, a deferred sub-clause.

### Resumability — the iterative run WILL span sessions

A one-card-per-pass run over a preview set takes many turns and may cross a session boundary, so the
"where am I" must live on DISK, not in context. After each card, the plan doc + the set tracker's
`### Already Done` line ARE the resume point — keep both current *before* handing off, never after the
user replies. On a cold start, recompute the remaining list rather than trusting a batch checkbox.

⚠ **On a PREVIEW set the batch checkboxes are NOT the card list** — a preview set grows after the plan
doc is written, so batches only ever covered what existed then (HMW's plan read "ALL 21 cards are
implemented" with 30 cards mocked and HMW_003 unimplemented). **Derive the remaining cards from the
diff:** the tracker's `### Already Done` line vs the set's CardIDs in `AppCore/SWU/CardMocks.php`
(`grep -oE "'HMW_[0-9T]+'"`), then confirm anything that surfaces with the quoted-CardID-under-`Custom/`
check. ⚠ **Run that diff MECHANICALLY (`sort -u` both lists, `comm -23`) at the START, and again at the end** — never by
eyeballing the Done line against a mock listing. ⚠ **Read the tracker's REAL heading first** — SKY's is `## Cards done` (… `## Open`), not `### Already Done`, and grepping the wrong heading returns 0 ids (all 31 mocks looked unimplemented on 2026-12-17). IC27's tenth wave opened with 5 cards and the end-of-run `comm` found 2
more (IC27_013, IC27_019) that the opening read had skipped.

⚠ **After a set FLIPS to official FFG data (HMW, 2026-09-16) its mocks are DELETED, so the CardMocks diff
returns nothing.** The oracle is then **`php SWUSim/DevTools/scaffold-cards.php <SET> --dry`** (as
`docker exec -e DEVENV=true …`): it lists every CardID with text beyond keywords and no handler. Vanilla /
keyword-only cards, tokens and reprint bases never appear there — they need no code, so do not batch
them. Every other mention of the CardMocks diff in this skill applies only while the set is mocked.

Order the diff yourself (simplest first unless the user says otherwise) and state the order at
the start of the run.

## Step 1 — Orient

1. Invoke **`swusim-session-start`** (loads project memory — zone schema, conventions, file status — + the lean `.claude/SWUSim/instructions.md` orientation).
2. Read the target **plan doc** end to end. Identify its **phases** (`## Phase X`) and **batches** (`- [ ] **Batch X.Y …**` with card IDs). If the user named a phase range, scope to it; otherwise start at the first unchecked batch.
3. Capture a **baseline regression**: `curl http://localhost:3400/TCGEngine/zzRegressionSWUSim.php`. Record passing/failing — every later "+N" is measured against this, and a pre-existing red test is not yours.
4. **Spelling pass — on a PREVIEW set, before researching any card** (the owner asks for it every wave). Mocks in
   `AppCore/SWU/CardMocks.php` are hand-typed, and a typo there is a RULES bug, not cosmetics: a trailing space in a
   title breaks name matching (`'Red Leader '`), a stray article changes a clause (IC27_035 "dealt to **an** dealt by").
   For every NEW mock: download its `imageUrl` (and `imageUrlBack` for a leader) to the scratchpad, Read the image, and
   compare title, subtitle, stats, aspects, traits, `text`, `epicAction` and `deployText` word for word. ⚠ **Count the
   aspect ICONS on the image** (the pips under the cost) — a missing aspect is invisible to a text compare: IC27_077 Mon
   Mothma's mock said Command only while the card shows Command + Heroism, which costs +2 under a Heroism leader/base.
   Also check `git diff --stat AppCore/SWU/CardMocks.php` before AND after your fix — the owner adds mocks without
   committing, so a big diff is usually their new wave, not your edit. Fix confirmed
   typos in `CardMocks.php`, then re-run the three preview regens (SWUSim + SWUDeck dictionaries from cache,
   `Data/ProcessKeywordsSWU.php`) so the engine reads the corrected text. Odd-but-printed wording (a joke subtitle,
   "Obi-Wannnn!!!") stays as printed. Note each fix — and each "looks wrong but matches the image" — in the plan's
   phase header, and list them in the first hand-off.

## Step 2 — State the autonomy contract, then wait for one "go"

> **`--iterative` runs skip most of this step.** There is no unattended range to contract for — every
> card stops for review by construction. State instead: the ORDERED card list you derived, that you'll
> do them one at a time holding each to the same 98% bar and coverage matrix, that you'll stop after
> each for review, and that you never commit. Then start the first card. The per-card quality bullets
> below still apply verbatim; only the "without pausing" and two-checkpoint-retro parts do not.

Lay the contract out so the user can confirm or amend it ONCE, then run the whole range unattended. **Do not start implementing until the user says "go".**

> For this run I'll:
> - proceed through the in-scope batches/phases without pausing for per-batch review;
> - hold every card to the **98% bar and the full coverage matrix** in `swusim-implement-card` — for each clause: positive, the NEGATIVE that proves the gate is load-bearing, take/decline, no-valid-target, quantity discrimination, boundary; and per card: the dispatch-path matrix (played / as an upgrade / as a token / put into play by another card / relocated / leader front vs deployed), value-CLASS variants, persistence across arena-move + control-change + request boundary, duration edges, interaction with shields/immunity/unpreventable/Credit payment, and scope exclusions. **Expect several times more sections per card than a happy-path pass would produce** — that is the point, and it is what stops a later validation pass from finding untested behavior;
> - run the retro (`references/swu-impl-retro.txt`) at **two checkpoints only** — when the **autonomous phases** are all done (the handoff into pair-programming) and again at the **end of the pair-programmed phases** — folding approved lessons into `swusim-implement-card` myself (no review);
> - **triage every card against the THREE LIVE FORMATS from its printed wording** — Premier/Eternal (2P),
>   Twin Suns (3–4P, every player for themselves) and Team Suns (4P, 2v2) — and write only the sections
>   the wording actually implicates. A player reference ("an opponent"/"a player" = a PROMPT · "each
>   opponent/player" = a LOOP over live seats · "that player"/"its controller" = already DETERMINED, no
>   prompt) earns a **Twin Suns section that cannot pass at two seats**; the word **"friendly"/"enemy"**
>   earns a **Team Suns section** (`WithTeams: true`); **"you control"** earns neither and stays self-only.
>   Never hand-roll `[1,2]` or `OtherPlayer()`. Note the verdict in the `modes=` field of the COVERAGE
>   ledger, including when it is "2P only" — it is a guideline for thinking the card through once, not a
>   gate to satisfy.
>   ⚠ Do NOT write all three for every card: ~2/3 of cards touch neither axis and the three formats are
>   the same code path for them, so the extra sections can never fail and only dilute the signal. But
>   ⚠ the cards that DO name a player and lack a far-seat section were ~50% genuinely broken when swept,
>   so that axis is where the time pays;
> - hold every card to the **measured section floor** in `swusim-implement-card` (1 clause → 4 sections, 2 → 7, 3 → 10, 4+ → 12; per SIDE for leaders) and write the one-line `COVERAGE:` ledger in each new test file. The floor is a trip-wire: under it, a matrix cell was skipped. For calibration, JTL/LOF average 3.9 sections/card and 42% of their files have ≤2 — both sets then needed a validate-port that found ~8 engine bugs each;
> - **defer rather than halt:** when I hit a Hard-tier card, an ambiguous ruling the dictionary/CR can't settle, or a self-contained design fork, I **park it in a deferral backlog and keep running the rest of the scope fully autonomously** — I do NOT stop the whole run to ask. I surface the collected backlog at the next retro checkpoint for us to clear together. The ONLY things that halt the run mid-stream are a blocker the *rest of the scope genuinely depends on* (e.g. new shared infrastructure other in-scope cards need) or being stuck too long on one card;
> - never commit (you commit manually); never run host PHP (regression only via the curl endpoint);
> - ask before modifying any **existing confirmed** test.
>
> Say **go** and I'll run it.

**Why defer-don't-halt** (proven on the LAW run, user-confirmed preference): stopping the autonomous run on every Hard card fragments it into a dozen little stop-and-waits and kills momentum. Parking Hard/ambiguous cards in a backlog and finishing everything else first means the user gets one consolidated list of genuine design decisions to make together — and the deferred cards are often unblocked anyway by infrastructure a *later* batch builds, so several clear themselves by the time you reach the backlog.

If the user amends a rule, honor the amendment for the whole run.

## Step 3 — Per-batch loop

> **`--iterative`:** substitute *card* for *batch* throughout this step and run the `--iterative` loop above instead — implement one card, green-gate it, update BOTH docs, then STOP.

For each in-scope batch, in plan order:

1. **Invoke `swusim-implement-card`** with the batch's card IDs. It owns the real work: triage (vanilla / keyword-only = verify-only no-ops), look up text, write all DSL tests first (RED), implement, drive the regression to green. Honor its tier gate — no hard stop for Simple/Medium; for a **Hard-tier** card, **defer it to the backlog (Step 5) and keep going** rather than halting the run.
2. **Verify green** before moving on: the regression shows `0 failed` and the batch's new tests pass. A red batch is not done — fix it or escalate (Step 5).
3. **Update the docs:**
   - Flip the batch checkbox `- [ ]` → `- [x]` in the plan and append a one-line done-note (passing count + the key infra/helper added).
   - Append the implemented card IDs to the set tracker `SWUSim/docs/{set}-implement.md`'s `### Already Done` line (`{set}` derived from the card ID — `SOR_146` → `sor`). Skip IDs already listed; don't reorder.
4. **Maintain a todo list** (one item per batch + the two retro checkpoints); mark items done as you go.

## Step 4 — Retro (two checkpoints only)

> **`--iterative`:** the two-checkpoint rule does not apply — there is no autonomous->pair handoff to sit on. Retro at the END of the run (or whenever the user calls for one), and fold the lessons in the same way. Do NOT retro after every card; a per-card retro is noise, and the review hand-off already surfaces what the user needs per card.

Run the retro at **exactly two** points — **not** after every phase:

- **Autonomous → pair-programmed handoff:** when the last `(autonomous)` phase's batches are all done, before starting the first `(pair-programmed)` phase.
- **End of run:** when the last `(pair-programmed)` phase completes.

At each checkpoint:

1. Run the **`references/swu-impl-retro.txt`** reflection: what did the phases since the last checkpoint teach that would improve `swusim-implement-card`?
2. **Fold the high-value lessons into `swusim-implement-card`** yourself (you have edit permission on it for set-plan runs). Prefer extending an existing implementation-table row / gotcha note over adding a new one; keep it concise.
3. **Surface the deferral backlog (Step 5):** list each parked card + its one-line reason so the user can decide which to tackle in the pair-programmed phase (or defer further). Re-test each first — some are now unblocked and can just be implemented.
4. Note what you folded in the running summary. Change nothing else.

## Step 5 — Defer vs. halt

Most snags get **deferred, not halted** — keep the autonomous run moving and surface them in a batch later.

**DEFER to the backlog and keep running** (the common case):
- a card is **Hard-tier**, or its ruling is ambiguous and the dictionary/CR doesn't settle it;
- a card needs a **self-contained design choice** that only affects that one card.

Maintain a running **deferral backlog** — CardID + one line on *why* deferred (the ruling question / the design fork). Append the card to the set tracker's `### Already Done` line only once it's actually done; deferred cards stay OFF that line and ON the backlog. Surface the whole backlog at the next retro checkpoint (Step 4) and again at finish (Step 6) so the user gets one consolidated list to clear together. ⚠ Re-test each deferred card when you reach the backlog — infrastructure built by a *later* batch often unblocks it, so it may now be Simple (this happened repeatedly clearing the LAW backlog).

**HALT the run and ask** only when continuing is actually blocked:
- a batch needs **new shared infrastructure with a real design choice** that the *rest of the in-scope cards depend on* — flag that specific fork before the dependent cards;
- you're **stuck too long on one card** — don't grind, ask for help;
- you'd otherwise **modify an existing confirmed test** — ask first.

Everything else is yours to handle: a wrong EXPECT, a fixture's aspect cost, a misdiagnosed "harness" failure — fix and continue.

## Step 6 — Finish

> **`--iterative`:** the run finishes when the derived card list is empty — not when the plan doc's batches are all ticked (on a preview set those are not the same thing). Re-run the `Already Done` vs `CardMocks.php` diff before claiming the set is done, and report it.

When the scope is complete, report **start → end regression counts**, the phases/batches done, the retros folded, and **the remaining deferral backlog** (the parked Hard/ambiguous cards + why) so the user knows exactly what's left and why. The set is **not** card-complete while the backlog is non-empty — say so plainly. Remind the user the tree is **uncommitted** (they commit manually). If they're wrapping up the session, invoke **`swusim-session-close`** to update project memory.

## ★ A RULE THAT HOLDS FOR ONE CARD USUALLY HOLDS FOR A FAMILY — scan `deployTextData` too, then AUDIT before sweeping (2026-09-07)

A single card's ruling is almost never a single card's fix. When one lands mid-run:

1. **Build the family list from BOTH text sources.** `textData` alone found 17 cards carrying
   "use this ability only once each round"; adding `deployTextData` found **27**, and the ten extra were
   most of the family — leaders carry these reactions on their DEPLOYED side, which is invisible to a
   front-text grep. The same blind spot applies to any family scan (keyword grants, reactions,
   once-per-phase limits).
2. **AUDIT each member before changing it — a shared shape is not a shared bug.** Of the 27, only
   **five** were actually wrong; ten were already correct and twelve were out of scope (Actions or
   non-optional abilities, where the rule legitimately differs). Sweeping the list blindly would have
   broken the ten and the twelve.
3. **Find the member that is already RIGHT and use it as the model.** Here the user named it (SHD_010
   Bossk, whose comment already read "consumed on actual re-collect"); reading it first gave the exact
   shape to copy into the other four instead of inventing one per card.
4. **Every fixed member needs its own guard, and the guard is a PAIR** — the limit still biting when the
   ability IS used, and the limit NOT biting when it is declined. One without the other is not coverage.
5. **State the three buckets separately when you report**: fixed / already-correct / out-of-scope. A bare
   "27 cards in the family" tells the user nothing about what you changed.

## Common mistakes

| Mistake | Fix |
|---|---|
| Skipping the "go" gate and just running | State the contract first; one confirmation, then full speed. |
| Calling a red test a "harness limitation" | Suspect a **bad EXPECT** first — defeated non-token upgrades go to discard; a player's OWN defeated units go to THEIR discard; double-pip aspect cards cost +4 off-aspect. Verify before blaming the harness. |
| Running a retro after every phase | Only two retros: at the autonomous→pair-programmed handoff and at the very end. Don't retro per-phase. |
| Updating the plan but not the set tracker (or vice-versa) | Both: plan checkbox **and** `SWUSim/docs/{set}-implement.md`. |
| Declaring a set card-complete from "the rest are auto-wired" | **Prove it per card, then diff the TRACKER against the full DICTIONARY** (every `<SET>_` CardID, tokens included), not against CardMocks (empty after a flip) and not against `scaffold-cards --dry` alone (it only lists cards with non-keyword text and no handler). HMW, 2026-09-17: the "auto-wired" list hid an unverified upgrade keyword grant (Devotion — works only via its SOR_070 reprint alias) and the tracker was missing 12 vanilla cards. See `swusim-implement-card` ★★ HMW Phase R for the three per-card checks. |
| Treating "implemented" as "released" | They are separate switches. HMW was card-complete while still listed as a PREVIEW set in three places (`AppCore/SWU/Formats.php` `$previewSets`, `AppCore/SWU/PreviewSets.php`, absent from `$premierSets`/`$eternalSets`), so Premier/Eternal decks could not use it and its games wrote no stats. When a set's run finishes, say plainly whether it is released in config, and ask — release is the owner's call. |
| Spawning subagents to "go faster" | Run batches inline — the loop is sequential by design (each batch's green regression gates the next). |
| Typing a "play a unit from your HAND" offer as a mandatory `MZCHOOSE` | **Always `SWUQueueMayChooseTarget`, even with no printed "you may"** (user ruling 2026-08-15): the hand is a HIDDEN zone, so a player can never be forced to reveal they held a playable card. Applies to events, leader/unit Actions, Epic Actions and When Playeds alike. Does NOT extend to discard/resource plays (public zones — type those from the printed text). Declining still costs the activation price, and the conversion adds a prompt, so re-count answers in every existing section of that card. |
| Running ahead in `--iterative` mode — implementing the next card before the user has reviewed the last | The whole point of the mode is that a review can change how the NEXT card is built. Stop means stop: update both docs, hand off, wait. Batching "just two, they're both simple" defeats it. |
| Dropping the quality bar because `--iterative` feels lighter | One card per pass is about REVIEW GRANULARITY, not scope reduction. Same 98% bar, same coverage matrix, same section floor, same `COVERAGE:` ledger, same green gate — per card. |
| Losing your place in an `--iterative` run across a session boundary | The resume point is the plan doc + the tracker's `### Already Done` line, updated BEFORE each hand-off. On a cold start recompute the remaining list from the `CardMocks.php` diff — never trust a batch checkbox on a preview set. |
| Skipping the FORMAT TRIAGE, or padding it | Three formats are live (2P · Twin Suns 3–4P · Team Suns 4P 2v2). Decide from the PRINTED WORDING which ones a card implicates and write only those: a player reference → a Twin Suns section that cannot pass at two seats; "friendly"/"enemy" → a Team Suns section (`WithTeams: true`); "you control" → neither. Record it as `modes=` in the COVERAGE ledger, "2P only" included. ⚠ Both failure directions are real: ~2/3 of cards touch neither axis, so blanket 3× sections can never fail and just train readers to skim — while cards that DO name a player and had no far-seat section were **~50% genuinely broken** when swept (Vonreg + all 10 pilot leaders, Whistling Birds, TIE Bomber, Fallen Lightsaber, and 14 more). ⚠ Twin Suns and Team Suns share one code path for any card that does not say "friendly", so a Team Suns section there is a duplicate. |
| Measuring the section FLOOR with `Epic Action` counted as a clause, or one combined floor for a two-sided leader | Both INVENT a backlog. Epic deploy is generic engine behaviour needing no per-leader tests, so it must not raise the floor; and a leader's floor is **per SIDE, summed** (1 front clause + 2 deployed = 4+7=11, not "3 clauses → 10"). Measured wrong, SOR read 6 files / 10 sections short when the honest answer was 2 files / 3 sections. |
| Treating the `COVERAGE:` ledger as paperwork | Writing it is what FINDS the backlog. The axis scan only asks whether a file mentions an assertion family anywhere; the ledger asks, per clause, whether *that* cell is walked and forces every N/A to be justified structurally. Retrofitting SOR's last 25 files surfaced **19 open cells** on a set already reading 0% missing on five axes. |
| Writing a far-seat section whose ACTOR is seat 3 or 4 || Writing a far-seat section whose ACTOR is seat 3 or 4 | There is no `WithP3Leader`, and `CommonSetup` dresses seats 1-2 only — so `P3>DeployLeader` (or anything needing a far seat's leader) is a SILENT NO-OP and the section passes because nothing happened. Put the ACTOR on seat 1 or 2 and the far-seat ROLE on 3/4; seats 3/4 are for boards (arenas, bases, hands, decks), not leaders. Caught only by a green mutation. |
| Testing a RANDOM-target card on a board where the wrong reading is a coin flip | With no decision to assert, the pool is only testable behaviourally — and a 2-member wrong pool makes the section pass ~half the time, often under the very mutation written to catch it. Build boards where BOTH readings are deterministic: the wrong pool EMPTY vs exactly one member, or two IDENTICAL bodies so whichever is picked dies. |
| Writing a `COVERAGE:` N/A that is SITUATIONAL rather than STRUCTURAL | An N/A is a claim, and claims rot: **19 of SOR's were wrong or stale** when verified rather than read. "N/A — the buff is self-referential, nothing is chosen" survives a rewrite; "N/A — only one legal target" is falsified by the next fixture change and nothing tells you. And when a later batch touches a card's handler, re-read that card's ledger **in the same edit** — it is two lines above the section you are already in. |
| Asserting survival with `HP:` alone | `P{n}GROUNDARENAUNIT:i:HP:` is CURRENT MAX HP — printed + modifiers, **damage NOT subtracted**. A unit on 5 HP with 4 damage still reads `HP:5`. Survival needs `HP:` **and** `DAMAGE:`, or `ARENACOUNT` for the death. |
| Shipping a card that only works at TWO SEATS | Twin Suns is live, so this is a correctness bug, not future work. `OtherPlayer()` is `$player === 1 ? 2 : 1` — at four seats it answers 2 for seat 1 and **1 for everyone else** (the reported "Cad Bane's ping always went to Player 1"). Read the text and classify: "**an** opponent"/"**a** player" = a PROMPT (`SWUQueueChooseOpponent`, `$includeSelf` for "a player"); "**each** opponent/player" = a LOOP (`OpponentsOf` / `GetLiveSeatsArray`); "**that** player"/"**its controller**" = already DETERMINED — adding a prompt there is its own bug. ⚠ A green suite proves only that PREMIER did not regress; require one section that **cannot pass at two seats** and mutate by reverting to `OtherPlayer()`. ⚠ `CommonSetup` builds seats 1–2 ONLY — far-seat units need `WithP{n}GroundArena` and far-seat BASES need `WithP3Base`/`WithP4Base`, or the fixture fault reads exactly like an engine bug. Full plan + inventory: `SWUSim/docs/twinsuns-opponent-choice-plan.md`. See `swusim-implement-card` → "TWIN SUNS IS LIVE". |
| Committing at the end | Never. The user commits manually. |
| Marking a batch done while regression is red | Green-gate every batch; `0 failed` or it's not done. |
| Halting the whole run on a Hard / ambiguous card | **Defer it to the backlog and keep going** (Step 5). Only halt for a blocker the rest of the scope depends on, or being stuck. Surface the backlog at the checkpoints. |
| Calling a set "card-complete" with a non-empty backlog | It isn't. Report the backlog; run `swusim-set-validation` before any complete claim. |
| Deriving the card list ONCE, at the start of a preview run | **A preview set can grow WHILE you are working.** `AppCore/SWU/CardMocks.php` was rewritten THREE times during the 2026-08-26 HMW run (103 → 108 → 109 CardIDs), so the list derived at the start was stale twice over — and the second growth landed *after* a diff had just reported the set complete. **Re-run the `### Already Done` vs `CardMocks.php` diff at the END of the run as well as the start**, and treat any "card-complete" claim as true only as of that last diff. Say so when reporting it. |
| Reading completeness off the plan's BATCHES on a PREVIEW set | The batches only ever covered the cards previewed when the doc was written, and a preview set GROWS. HMW's plan had every batch `[x]` and a Status reading "ALL 21 cards are implemented" while HMW_003 sat unimplemented and 30 cards were mocked. **The oracle is a diff: the `### Already Done` line vs the set's CardIDs in `AppCore/SWU/CardMocks.php`** (`grep -oE "'HMW_[0-9T]+'"`), plus the usual quoted-CardID-under-`Custom/` check for anything the diff surfaces. Fix the doc's stale counts/Status while you are there — a wrong "all done" claim is what stops the next run from looking. |
| Marking a card Done on happy-path coverage | The bar is 98%, and it is a COVERAGE matrix, not a vibe. The most-missed cell is the **negative** — the case proving a condition is load-bearing (the clause must NOT fire when its gate is false). Second-most-missed: the same ability reached by a DIFFERENT dispatch path (as an upgrade, as a token, relocated, deployed-vs-front) and persistence across an arena move / control change / request boundary. Run the adversarial audit before Done: re-read the printed text cold, list what an independent auditor would test, diff against your sections. See the `swusim-implement-card` "coverage matrix". |
| Marking a leader Done on its front side alone | A leader has two ability sets (front + deployed `deployTextData`); each must independently clear 98%. Verify the deployed On Attack / When Deployed / passive / deployed Action has a real handler, not just the front Action. See `SWUSim/docs/leader-gaps.md`. |
| Implementing a clause but getting its TARGET SET / OPTIONALITY wrong | "another X unit" (no "friendly") is enemy-legal too; "up to N" / "you may" needs a decline + heal-less (MAY-choose, not mandatory-choose); a zero-effect target must be unselectable; "can't attack/ready" must apply at SELECTION time. See the `swusim-implement-card` "Recurring bug shapes" block. |
| Shipping a "do-nothing / stacking / stale" bug | Name-a-card vs an EMPTY opponent hand must skip the prompt; "opponent may pay N" the opponent can't afford must auto-resolve; a self-hand discard must exclude the in-flight event (still in ZoneSearch as removed); a When-Defeated target-choose reading `$self` by positional mzID is STALE after cleanup; a repeatable "+X/+Y this phase" buff DE-DUPES unless each application gets a unique token; an upgrade printed "attach to a unit" is enemy-attachable. See the `swusim-implement-card` "More recurring bug shapes (SEC …)" block. |
| Shipping an "attacker-death / token-event / cost-flag-scope" bug | A "when a friendly unit's attack ends / on-defeat / deal-excess" whose effect targets OTHER units must fire when the SOURCE unit trades/dies (move the trigger above the attacker-survival gate + capture the marker in combatCtx before expiry); a TOKEN create/attach/consume/return must fire the same observers as a real card AND a token CEASES on leaving play (never to hand); a "first/next X this phase" cost-flag must be set on ANY qualifying play (not only while controlling the card); a prevention/cap must skip UNPREVENTABLE (indirect + `_SWUDamageUnpreventable`) damage; a "only friendly non-leader unit" grant must re-check the subject isn't itself a leader unit; Support lends WhenAttackEnds abilities too. See the `swusim-implement-card` "More recurring bug shapes (ASH …)" block. |
| Shipping a "request-boundary / bespoke-path" bug — **a green suite cannot see either** | Any value written before an `AddDecision` and read by the handler behind it MUST be serialized (ride the CUSTOM `Param` or an SWUVar) — an in-memory global is EMPTY in the next request, and the handler usually returns silently, so the card just disappears (JTL_094 Luke was neither rebuilt nor discarded in real games). Guard every such flow with a `SimulateRequestBoundary` section, and add any new transient global to `simulateRequestBoundary()` or it becomes untestable. Likewise, a bespoke move/attach/create path must re-do the whole ceremony: fire host reactions, `CollectOnAttachedTriggers`, **and `FlushEntryTriggerBag`** — `AddTrigger` only BAGS a trigger; without the flush it never surfaces. See the `swusim-implement-card` "More recurring bug shapes (JTL re-validation …)" block. |
| Shipping a "payment capacity / generated-field / single-flush-point" bug | Gate a "you may pay N" on **`SWUTotalPaymentCapacity()`** (ready resources + Credits + SEC_122 Droids), never a bare `SWUResourceCount` — otherwise a player who can pay is never offered the ability. A generated `Add<Zone>` accessor silently stringifies any field type the generator lacks a branch for (`array[string]` → the literal `"Array"`, wiping every TurnEffect on an arena move) — fix the GENERATOR and regenerate, and treat any `Array to string conversion` warning as data loss, not noise. A parked/deferred bag drained from only ONE call site strands work on every other path. |
| Shipping a "leave-play observer / control-transfer / leader-unit-status / reduced-deploy" bug | EVERY leave-play path that defeats upgrades (combat, ability-defeat, bounce, AND capture/base-capture) must fire `_SWUOnUpgradeDefeated` — capture was the miss (Zeb ASH_161); taking control of a unit leaves its printed upgrades (Pilots included) with their ORIGINAL controllers (CR 27.1.a) and moves only its TOKEN upgrades to the new controller (CR 2.g) — reversed 2026-11-04; a base-prevention (Close the Shield Gate) must skip UNPREVENTABLE damage like the unit path; a card keyed off "a leader unit" must read the LIVE object via `IsLeaderUnit(GetZoneObject($d['mzID']))` not printed CardType (Darksaber/pilot-made leaders — Pellaeon ASH_093); a leader with a reduced deploy threshold (Bo-Katan ASH_010 = resources + Mandalorian units) needs its own `SWUDeployLeader` branch. See the `swusim-implement-card` "More recurring bug shapes (ASH validate-tests re-run …)" block. |
| Shipping a duration with no ENDING, or a decline with no CANNOT-PAY | The two cheapest cells a batch skips, and the LOF tail was full of both. (1) A **"while this unit is in play" aura needs an END test** (defeat the source, assert the buff drops) and **"for this attack"/"for this phase" needs an EXPIRY test** (assert the stat is back to printed after the attack, or that the next phase behaves normally) — the positive alone passes a permanent-buff bug. (2) **DECLINE and CANNOT-PAY are different branches**: "you may discard a card. If you do…" needs a refusal WITH a card AND an empty hand; "you may use the Force" needs a NO with the token held (token RETAINED) AND no token at all (no prompt). See the `swusim-implement-card` "More recurring bug shapes (LOF validate-port …)" block. |
| Reaching one game event through a second code path that skips the ceremony | The root cause behind all three LOF engine bugs, and invisible to a green suite. An **alternate way into a zone skips the canonical observers** (a search-and-draw put cards in hand with a bare `AddHand()` and fired NO when-you-draw triggers, while a plain draw worked) — test every route into the zone, and fix by calling the same observer the canonical mover calls. **Two implementations of one event can ORDER their steps differently** (the combat defender branch released captives BEFORE collecting the defeat observers; the effect path collected first and was correct) — any card whose behaviour depends on who is in play at an instant must be tested on BOTH the combat-defeat and effect-defeat paths. And **a per-instance trigger stored as a BOOLEAN silently caps at one** — if one event can satisfy a condition N times, carry a COUNT and let the ability's COST decide whether it repeats. |
| Shipping a "cross-seat frame / both-seats rule / every-path parity" bug | A frame-relative mzID is only valid in the frame that MINTED it — a deferred prevent/return continuation that stores `my…-N` and hands it to a source-framed applier silently misses cross-player (re-resolve by UID under the applier's frame; every prevent/defer flow needs a CROSS-player decline test, the same-seat one proves nothing). A rule binding "a player" binds BOTH seats — enforcement hung off the acting player's chokepoint misses opponent-directed effects (uniqueness × Double-Cross), and a continuation running on the non-acting seat must carry the ACTING player to resume the right action-end. First-attack/attacked-this-phase READERS live at `ExecuteSWUAttack`, never declaration-only (Ambush/event attacks skip it). Every discard path fires `OnCardDiscarded` + stamps `From` ("discard… return" = discarded FIRST); "for each X done this way" rewards gate on the sub-effect SUCCEEDING; an "upgrade attached to…" collector must accept PILOT subcards; an offer built mid-combat must be a QUEUED post-cleanup builder. See the `swusim-implement-card` "More recurring bug shapes (LAW re-validation …)" block. |
| Confusing OWNERSHIP with CONTROL, or forgetting control-change decides WHO RESOLVES | "Its OWNER puts it on THEIR deck" / "play it from YOUR discard pile" both break on a stolen unit: it is a legal *friendly* target but lands in the OWNER's zone, so the controller gets nothing (`WithP{n}GroundArenaControlled: CARD:<ownerSeat>`). Separately, under JTL_043 No Glory, Only Results the NEW CONTROLLER resolves a When Defeated — searching THEIR deck, choosing the target, taking the damage. One control-change-then-defeat section per card with "your"-scoped wording is cheap and catches this every time. |
| Shipping an "each OTHER" bug, or a duration/exclusion that is only INCIDENTALLY covered | Three cheap cells the IBH port found missing. (1) **"Do X to the chosen unit, then Y to each OTHER unit"** must enforce "other" by **identity**, not by absence — snapshot the chosen unit's UniqueID BEFORE X. The absence test breaks the moment X is PREVENTED (can't-be-returned / can't-be-defeated / can't-be-captured / shield), leaving the protected unit standing and then hitting it with Y anyway (IBH_052 Watch This exhausted the very unit it failed to return). Always add the "X is prevented, Y still applies to everyone else" section. (2) **A duration must be proven by re-reading the STAT after the window closes**, not by the outcome — "+2/+0 for this attack" asserted only via damage dealt passes identically if the buff is permanent. (3) **An exclusion whose test comment explains why the excluded case can't arise is UNTESTED** — "another unit" looked covered only because the source "enters exhausted anyway"; play it READY (SOR_219 Sneak Attack) and assert the offer still excludes it. Also: "heal N" needs the CLAMP (fewer than N damage → exactly 0) and an UNDAMAGED legal target; "reveal top N" needs short-deck and empty-deck; a base with non-standard HP needs a boundary PAIR (`P1WIN` at the threshold) since the harness has no base-HP assertion. |
| Shipping an ORDERING bug — an inline step that jumps a QUEUED interactive decision | The whole SEC re-validation was this shape. For any "play/create/move a card, **then** do X" card, ask whether the play itself can raise a decision (uniqueness, Shielded, Ambush, When Played all can). If it does, your inline X runs FIRST and re-indexes the board underneath the pending positional offer — the answer then lands on a stale slot, silently does nothing, and a *mandatory* rules step gets skipped (SEC_018 DJ let a player keep two copies of a unique unit). **The queue is the ordering authority: REORDER (defer your step behind the decision as its own CUSTOM, re-resolving participants by UniqueID) rather than trying to re-resolve a stale offer** — re-resolution can't help when the object has left the arena entirely (DJ's chosen copy had become a captive subcard). Related: `Block` orders only WITHIN one player's queue, so **an orchestration entry must ride the SAME queue as the decision meant to gate it**, or it fires unblocked and can spin forever. |
| Assuming a recorded bug is real, or that empty output means "hang" | Two process traps that each cost a session. (1) **A logged "confirmed bug" is a CLAIM — re-reproduce it before writing code against it.** A worklist entry asserting SEC_094 Mina Bonteri's When Defeated was lost on control-change *and* ability-defeat was false on both counts; it was the auto-resolve trap (a single-option offer auto-resolved and ate the answer written for it, blanking the next prompt). One `error_log` in the handler settled it in a single run. **Count prompts against answers — one spare answer is that bug's signature.** (2) **macOS/zsh has no `timeout` binary**, so `timeout NN docker exec …` prints nothing and reads exactly like a hang; a real regression was mis-reported as pre-existing on that basis. Use `docker exec … timeout NN php …`, and to prove "mine vs pre-existing" actually revert (copy files aside, `git checkout --`, re-run, restore). |
| Shipping a clause that ASSUMES its trigger landed, or a helper that swallows an unconditional "Then" | The TS26 port's biggest family — **three bugs in one set**. Decide from the WORDING whether a gated clause measures the outcome. ⚠ JUDGE RULING 2026-09-14: **"deal N damage … If you do" is satisfied even when the damage is PREVENTED** (gate on the choice; prevented damage fires no damage triggers). "**for each damage dealt this way**", "ready/exhaust X. If you do" (CR 1.e) and "if it is defeated" DO measure (sample before/after). Base-damage prevention (JTL_074 Close the Shield Gate), no-heal locks (SOR_160, TWI_132), can't-ready (SHD_193), Shields and can't-be-defeated are the fixtures that make the difference observable. Mirror image: a clause joined by "**Then**" is UNCONDITIONAL, so when the first half is delegated to a shared helper, check what that helper does with EMPTY input — `_topDeckSearchBegin` no-ops on an empty deck and took Captain Vaughn's second clause down with it. See the `swusim-implement-card` "More recurring bug shapes (TS26 …)" block. |
| Deriving a rules split from CARD TEXT instead of an authoritative per-card list | **The most expensive near-miss of the TS26 port.** CR 7.6.16.c makes "When Attack Ends" fire by DEFAULT when its own unit dies, with survival as a per-card OPT-IN. Classifying by phrasing ("Attack Ends" vs bare "completes an attack" vs "(and survives)") misclassified **11 cards** that read as bare "completes" but genuinely require survival — shipping it would have BROKEN 11 working cards to fix 5, and the same heuristic produced a blast-radius estimate off by ~6×. When a behaviour splits cards into two groups, build the split as an explicit CardID list and decide each new card's membership deliberately; card text is written for humans and omits riders the rules take as read. **Count affected cards from the list, never from a grep.** |
| Stamping a "create N tokens AND give them X" rider on the returned UID | ASH_094 Moff Jerjerrod's "create twice that number instead" makes its extra tokens LATER, inside its own decision handler, so anything stamped at the original call site misses them (bit TS26_14 Yoda and TS26_55 Jedi General). Pass the rider to the BATCH create API (`SWUCreateUnitTokens(..., $turnEffect, $upgradeToken)`) so it rides the replacement. Ask of any token-creating card: *what does Jerjerrod do to this?* |
| Shipping a "wrong-literal gate / shared-pool membership / alternate-path pricing" bug | A handler can be structurally right and wrong in one LITERAL — diff every aspect/trait/count constant against the printed text word by word, and write the wrong-literal NEGATIVE (SOR_114's Ambush gate checked Cunning where the card says Command, green since the set was built because fixtures were seeded from the handler). An upgrade's attach pool is classified from CARD TEXT into `SWUGetUpgradeValidTargets`' explicit group lists, never copied from a neighbor ("attach to a unit" = enemy-legal, CR 2.e — Snapshot Reflexes sat friendly-only for months); every upgrade gets an enemy-attach(-or-excluded) section. An alternate play mode's affordability gate must price the same EFFECTIVE (discounted) cost as its pay path. A singular zone article ("cards in **a** discard pile") the flat offer can't express is enforced in the CUSTOM handler — and tested with the cross-pile answer. If you `AddTrigger` outside the entry/attack ceremony, you `FlushTriggerBag` yourself. See the `swusim-implement-card` "More recurring bug shapes (SOR re-validation …)" block. |
| Blaming the engine for a fixture fault (three of them stacked on one section) | Before writing engine code against a failing new section, clear the three fixture faults that mimic engine bugs: (1) seeding a deck without `SkipPreGame: true` — the pre-game DRAWS it, so every deck assertion reads 0 and `WithP{n}Deck` looks ignored; (2) `handCardIds:` in CommonSetup resetting that deck — use top-level `WithP{n}Hand:` instead; (3) the auto-resolve artifact — a single-legal-target choose resolves itself and the answer written for it lands on the NEXT prompt, which presented as "the engine ate my deck" when a stray mzID reached a paused SCRY finalizer. **Its signature is one spare answer: count prompts against answers.** Seed TWO legal targets whenever the choose is meant to be interactive, and re-check sibling sections — under the same fault an OPTIONCHOOSE fed an unrecognised value silently takes its FIRST option, so a section can pass for the wrong reason. See the `swusim-implement-card` "Fixture faults that MIMIC an engine bug" block. |
| Treating the request-boundary cell as optional, or writing it off as "this card has no decision" | It is the ONE axis a later validation pass provably never backfills — four sweeps left SOR at 98% missing, and a single deliberate pass took it to 0%. The cell is two minutes: **copy the card's happy-path section, rename it, insert one `- P1>SimulateRequestBoundary` before the answer** — same GIVEN, same EXPECT. A card with no interactive decision still needs it, placed between the two player ACTIONS that write and read phase-scoped state (a discount charge, a granted keyword, an entered-this-round flag, a played-this-phase counter). And the rule the cell enforces is bigger than scalars: **nothing may hold GAME OBJECTS in memory across a decision** — `DoScry` parked the peeked cards in a global and production destroyed them on every scry; the fix is to leave the objects in place and mutate only in the finalize handler. Before trusting any boundary guard, confirm the simulator actually wipes your card's global (it wiped 6 of ~20), and run BOTH runners at the end — the CLI and the `zzRegressionSWUSim.php` endpoint had silently diverged by 67 failures. See the `swusim-implement-card` "request-boundary cell" block. |
| Shipping a two-halved keyword in one window, a cross-seat helper in one frame, or "unattached" as "defeated" | Three shapes from SOR pass 3, all invisible to a green suite. A keyword's halves can live in DIFFERENT CR windows — Saboteur's ignore-Sentinel is a CR 3.2 restriction check while its shield-defeat is a CR 3.3 Begin-attack trigger; the shield half sat in the damage step, so an attacker that died mid-Begin-attack left the Shields up (and any NEW attack entry point must re-do the whole ceremony — the Maul two-defender path had no shield-defeat at all). A helper handed mzIDs minted for another seat must resolve them in THAT seat's frame, or every UID comparison misses and the pool silently empties. And "becomes unattached" ≠ "is defeated": wire the observer into defeat, MOVE, bounce, host-leaves-play and capture — Traitorous' control-revert lived only in the defeat chokepoint, so moving it left the host permanently stolen. See the `swusim-implement-card` "More recurring bug shapes (SOR pass 3 …)" block. |
| Shipping a card that can target ITSELF from the discard, or a section whose seed silently never happened | Two shapes from the JTL axis pass. (1) **An event sits in its owner's DISCARD, un-flagged, while its own When Played resolves** — `ActivateCard` appends it before dispatching — so any "another card in a discard pile" effect must exclude itself explicitly. JTL_205 Commence Patrol offered itself and self-recycled into a free X-Wing. The in-flight-event family's usual `empty($o->removed)` filter does NOT catch this one (the hand versions are flagged, the discard version is not); exclude the LAST live entry only, so a second copy stays targetable. (2) **An unknown `CommonSetup` key is silently dropped** — `myDiscardCardIds` is not a key (`discardCardIds` / `theirDiscardCardIds` are), so its section seeded nothing and was green for months *asserting the bug*. Assert the seed itself (a count or CARDID) whenever a section's premise depends on a seeded zone. See the `swusim-implement-card` "JTL axis pass" block. |
| Testing the BRANCH but never the OFFER, and the happy damage path but never the others | Two axes a batch routinely ships without, both cheap: (1) for any OPTIONCHOOSE or target pool, ONE section that leaves the decision pending and asserts the offer itself (`P1OPTIONHAS`/`P1OPTIONNOT`, `P1SELECTABLEEXACT`, `P1DECISIONTOOLTIP` for a computed amount) — answering an option proves the branch works while a stray/missing option passes every branch test; (2) for any "when this unit deals damage to X" trigger, enumerate EVERY path it can reach — direct combat, Overwhelm excess, **indirect**, ability damage — since indirect bypasses `SWUCombatDamage` entirely and needs its own hook (the JTL_177 Stay on Target bug, 2026-08-07). Also: a card reading "space/ground unit" needs a MOVED-arena case (JTL_096 Blue Leader), and "when YOU do X" needs the OPPONENT-does-it negative, which is NOT the same test as "you don't control the source". See the `swusim-implement-card` "More recurring bug shapes (JTL re-validation #2 …)" block. |
| Building a per-card switch whose DEFAULT contradicts the rules | The single most expensive shape of the LAW pass. `SWUGetUpgradeValidTargets` defaulted to FRIENDLY-ONLY hosts and carried a 32-case group whose only job was to restore the CR 2.e default ("no printed controller restriction → any unit"). That made it an **allowlist**: 52 upgrades nobody had reported were silently friendly-only, which INVERTED whole cards (Kill Switch, Targeted For Removal, Perilous Position are pure drawbacks playable only on your OWN units). **Set the default to the rules-correct answer and put only RESTRICTIONS in the switch** — inverting it fixed all 52 at once, deleted 32 cases and cost 14 existing sections one extra answer. Whenever you add a per-card switch, ask "what happens to a card that isn't listed?"; if the answer is wrong, the default is the bug. ⛔ And a `case` carrying its OWN body must go AFTER a completed body, never between the bare labels of a fall-through group — inserting one mid-chain silently re-points every label above it (8988/0 → 8933/55, diagnosed only by reverting and bisecting). |
| Shipping a "fizzle-only optional" — an offer that can only waste something | Two bugs in one pass, one state-corrupting. An optional COST, or an optional targeted clause with no legal target, must not be offered AT ALL: LAW_257's "you may pay 1, if you do give Experience to ANOTHER unit" was offered with no other unit in play and answering YES **spent the resource and gave nothing**; LAW_065's granted attack was offered with an EMPTY enemy board and choosing an attacker left it **READY** (the attack setup readies the attacker for "even if it's exhausted", then aborts without restoring). Every "you may pay N" and every optional targeted clause needs a no-legal-target section that asserts the STATE (resource still ready / attacker still exhausted), not merely that nothing visible happened. |
| Shipping a GRANT with no revocation test, or an aura that STAMPS instead of recomputing | Two one-line negatives that six LAW cards were missing between them. (1) An ability granted BY an upgrade must die with it — play Confiscate on your own upgrade, then take the action; a grant registered once on the host and never revoked looks identical in every other section. (2) An aura must RECOMPUTE: defeat its source and assert the bonus is gone (Motti's leader goes 6/9 → back to 4/7). Also remember a granted ability is controlled by the **HOST's** controller (CR 2.e), so Fulcrum on an enemy unit buffs **their** Rebels — the enemy-host section is the only thing that settles the direction. |
