# CBL implementation

Status: metadata, generated aria costs, Song deck storage/imports/validation/sideboarding,
board display, privacy filtering, and saved-version restoration are implemented.
Aria affordability and payment now use the normal activation flow, with numeric modifiers
charged in aria and reserve-specific framework modifiers charged separately. The singing
activation helper now creates a paid temporary copy, preserves target selection across
save/load, reveals the original on activation, and records first-performance state.
Copies disappear when negated instead of entering a physical zone. On Premiere now queues
an independent, responseable trigger after costs complete; it resolves before the Song,
survives save/load, and can be negated independently. Re:Spark is authored in the hosted
database (`abilities-songs.json`): Premiere draws then discards; champion damage scales
from 3 to 5 using completed activations, including negated ones. Casella's Prelude and
Casella's Poise now offer optional singing through their authored resolution/Enter abilities,
respecting the Casella lineage bonus, element requirements and aria affordability. Songs
are activated through singing abilities, not unrestricted Song-zone clicks. Casella's
level 1 and level 2 abilities are now authored: Empower can become aria instead, and
level 2 checks its five-aria draw after that choice. The replacement applies to older
Empower effects too, with generated awaits and ordered native continuations. Casella
Lineage is enforced for her level 2/3 upgrades. Level 3 is now authored too: her Enter
recovers for face-up arcane cards in her banishment, and her singing ability pays three
reserve plus a chosen non-Spirit inner-lineage champion before offering the Song choice.
This ability does not rest Casella and has no once-per-turn limit. Lineage payment
preserves provenance and survives save/load; banishing level 1 removes its inherited effect.

Eight additional cards are authored in the hosted database and their exact definitions
are tracked in `abilities-core.json`: Cafe Host, Orphanage Caretaker, Essence Accumulator,
Morbid Curiosity, System Recovery, Waveform Barrier, First Mistake, and Bitter Union.
Focused checks exercise both seats, token summons, effective Program subtypes, scavenge
boundaries, optional draws, floating memory, and prevention across multiple damage events.
All three core CBL Songs now have authored abilities. Angel in Disguise declares its
Premiere target before responses, honors spell targeting protection, returns regalia to
its owner, and checks Finale at resolution. Sweet Pink Parfait declares a player target
independently of its Premiere graveyard targets; targets must come from one graveyard.
Stable graveyard identities survive save/load and invalidate on departure, so a fresh
same-name card cannot replace a departed target. The opponent's Food choice is not a
target, and successful control transfer preserves the object's owner and identity.

This validates their authored effects; it does not establish full CBL support. In particular,
Elysian Aura still needs engine support. Active Memory now works for materialization payments: generated keyword detection, affordability, optional sacrifice payments, and bot payment selection. Other memory-cost entry points still need auditing.

Flaring Cadenza and Forese’s Confession now empower before offering singing, including
Casella’s optional aria replacement. Spellweaver Mentor and Stirred Sentiments have
authored Enter abilities; Stirred Sentiments retains generated Active Memory.

Validation: 46 Song-support checks, 78 remaining-Song checks, 102 Casella level 3 checks, 84 Casella checks, 7 Empower compiler checks, 72 authored singing-card checks, 34 Premiere checks, 50 Re:Spark checks, 56 singing lifecycle checks, 56 aria-cost checks, 42 Active Memory checks, 160 core-card checks, 31 Song deck checks (generated poll privacy, old saves,
save/load and saved versions), 740 bot decision checks, 23 scavenge checks, and 24 game-over
checks pass. Earlier Song-panel smoke checks passed in Chromium, Firefox and WebKit at
mobile and laptop sizes.

The latest hosted audit reports **177/178 cards with authored code, one supported by
the generated Active Memory keyword, and zero remaining authoring gaps**.
`audit-cbl.php --apply` refreshes the local report without writing to the hosted database
and verifies that the core and Song definitions still match the tested code.

The catalog contains 178 distinct CBL card identities from the official API snapshot
captured by FanOfIn.Site on 2026-12-05. Import adds 172 identities and updates six
existing identities with official metadata and editions. The hosted ability audit on
2026-12-08 found five cards with existing code; those still need review against CBL:
Backup Charger, Delicious Pastry, Fractal of Mana, Gentle Respite, and Powercell.
There were initially 173 cards without code. `coverage.json` now records the refreshed
audit; authored coverage is not an assertion that every related mechanic is complete.

## Import

Run from the repository root:

```sh
php DevTools/grand-archive/import-cbl.php
php DevTools/grand-archive/import-cbl.php --apply
DEVENV=true php -d memory_limit=1G zzCardCodeGenerator.php rootName=GrandArchiveSim downloadImages=0
php Data/ProcessKeywordsGA.php
php DevTools/grand-archive/test-cbl-catalog.php
DEVENV=true php -d memory_limit=1G zzGameCodeGenerator.php rootName=GrandArchiveSim
php DevTools/grand-archive/test-ga-song-deck.php
php DevTools/AuthorCardCode.php DevTools/grand-archive/cbl/abilities-core.json
# Apply only new, matching-preview definitions; the tool refuses differing existing code.
php DevTools/AuthorCardCode.php DevTools/grand-archive/cbl/abilities-core.json --apply
DEVENV=true php -d memory_limit=1G zzGameCodeGenerator.php rootName=GrandArchiveSim
php DevTools/grand-archive/test-cbl-core.php
php DevTools/grand-archive/test-ga-active-memory.php
php DevTools/grand-archive/test-ga-aria-cost.php
php DevTools/grand-archive/audit-cbl.php --apply
```

The importer updates generator input only. The normal generator creates card dictionaries
and initializes editor records through the configured card repository. It does not author
abilities. Artwork is not downloaded by these commands. Repeated imports are idempotent.

## Implementation order

User priority: Casella and Song decks first, followed by the rest of CBL.

1. Song deck round trip: text and supported external imports, validation, saved match
   decks, sideboarding, game creation, replay and bot observations. Do not silently put
   Song cards in the main deck. Preserve existing deck formats and old saved games.
2. Song zone in GameSchema: unordered and private; owner can inspect it; face-up
   Songs become public. Cover both board polling and popup requests, including spectators.
   Regenerate accessors, parser and UI; do not edit generated files manually.
3. Aria costs and singing: preserve the official `cost.type = aria`, enforce affordability,
   copy into the normal activation flow, pay costs, and turn the original face up.
   Numeric cost increases and reserve-symbol additional costs have different currencies.
4. On Premiere: queue a separate activation trigger that resolves before the Song.
   Preserve first-performance state across responses, negation, save/load and repeated singing.
   Finale checks the number of face-up Songs at the appropriate resolution point.
5. Casella lineage and optional Empower-to-aria replacement: the choice must resolve
   before subsequent instructions (especially level 2's five-aria draw check).
6. Author Casella, CBL Songs and singing support cards in the hosted database, with
   fixtures for costs, declined choices, repeat performances, target protection and hidden data.
7. Beatrice/compiled cards and remaining mechanics, then remaining CBL abilities.
8. Refresh coverage from the hosted database and run focused fixtures and broad regressions.

The core CBL set contains only three Songs: Angel in Disguise, Re:Spark, and Sweet
Pink Parfait. Casella's associated products contain four more (Aiss Yustera,
Chromatic, Let My Thunder Be Heard, Skyward Requiem). Those four official identities
are now imported from `supplemental-songs.json`, with generated aria costs verified.
All four supplemental Songs are now authored. These four remain
outside the core-set 178-card count.

## Verified sources

- [Official Casella level 1](https://index.gatcg.com/edition/casella-volant-songstress-cbl): unlocks an unordered private deck of at most four different Songs; optional Empower replacement.
- [Official Angel in Disguise rulings](https://index.gatcg.com/edition/angel-in-disguise-cbl): On Premiere triggers on activation and resolves before the card; numeric cost increases add aria costs, reserve-symbol increases add reserve costs.
- [Official Casella's Prelude](https://index.gatcg.com/edition/casellas-prelude-cbl): singing copies a Song and turns the original face up.

Do not infer set legality from availability in the API. Keep format legality separate
from metadata import and implementation coverage.

## Song ability validation

```sh
php DevTools/grand-archive/test-ga-cbl-song-support.php
php DevTools/grand-archive/test-ga-cbl-songs.php
php DevTools/grand-archive/test-ga-casella3.php
php DevTools/grand-archive/test-ga-casella.php
php DevTools/grand-archive/test-ga-empower-codegen.php
php DevTools/grand-archive/test-ga-singing-cards.php
php DevTools/grand-archive/test-ga-premiere.php
php DevTools/grand-archive/test-ga-respark.php
php DevTools/grand-archive/test-ga-singing.php
php DevTools/grand-archive/test-ga-aria-cost.php
```

The lifecycle and cost suites isolate target profiles; the Re:Spark suite exercises the
actual hosted target declaration, generated Premiere continuation, damage resolution,
repeat singing, and negated-activation counting for both seats.

Casella's Encore is authored with optional Casella-bonus singing and the existing
three-reserve Ephemerate path. Hydromantic Clarity counts live water cards in its
controller's graveyard, caps Empower at four, and supports Casella's aria replacement;
its generated Floating Memory remains conditional on Class Bonus. The Song support
suite now covers 84 checks, including both seats and zero/count/cost boundaries.

Harmonious Fractal is authored: Harmonize queues glimpse 3, then recover 3 after
the Glimpse choice completes. Recovery also works with an empty deck. Its generated
Reservable keyword uses the existing reserve-payment system. The Song support suite
now covers 108 checks, including both seats and ability suppression.

Coruscant IEM is authored with its banish-self activation cost, Casella bonus and
face-up fire Song requirement. It deals three damage to its controller's champion
before optional singing; the ability can be used while rested. The Song support
suite now has 168 checks covering both seats and invalid activation attempts.

Scherzo Con Brio is authored with declared unit targeting, four damage, and optional
Casella singing after damage. A fizzled or protected target prevents the remaining
resolution. Kindle 6 is registered with the existing activation payment system and
does not require Casella. The Song support suite now has 208 checks, including both
seats, optional singing, missing bonus, protected targets, and Kindle count limits.

Blistering Haze is authored with an opponent-player target, the existing until-end-
of-turn recovery lock, and Class Bonus Empower 2 (including Casella's replacement).
Champion shroud does not block the player target. The Song support suite now has
252 checks, including both seats, recovery scope and expiration, missing Class
Bonus, optional aria replacement, and invalid player selection.

Empowering Vortex is authored with its mode declared before responses. Suppress
requires a legal ally target and uses the existing owner-return timing; Empower 3
requires no target and supports Casella's optional aria replacement. The Song
support suite now has 310 checks, including both seats, own/opposing/stolen allies,
spell protection, end-phase return, and non-Casella Empower resolution.

Vocal Warm Up is authored with champion-targeted entry damage and a Class Bonus
activation costing four reserve plus sacrificing itself. Empower 2 completes before
the memory draw, including Casella's replacement choice. Rested sources may activate;
missing Class Bonus, insufficient reserve, and ability suppression prevent activation.
The Song support suite now has 388 checks, including both seats and actual payment.

Kizuna AI, Virtual Artist is authored with optional Casella-bonus entry singing
and a separate activation-time buff trigger for the controller's unlockable Songs.
The trigger compares printed aria cost with buff counters, checks that threshold
again on resolution, and follows the original field object's identity. Negating
the Song does not remove the trigger. The Song support suite now has 450 checks,
including both seats, equal/exceeded thresholds, suppression, source replacement,
non-Song activations, opposing activations, and actual Song payment/negation.

Songstress' Incantation is authored with a champion-only opposing material-deck
lock, a generated +1 memory cost modifier, and optional Casella-bonus singing.
Each copy lasts until its caster's next turn begins. Actual materialization has
an object-scoped departure exception; effect-driven level-up and ordinary moves
do not. Existing Magistrate restrictions still apply. The dedicated
`test-ga-songstress.php` has 166 checks covering both seats/viewers, materialize
phases, payment, source-zone vetoes, duration, stacked costs, and singing.

Validation note: the older `DevTools/test-ga-phase-d-boundaries.php` passes its
Magistrate departure checks but currently stops later at an absent generated
`tf5f2n38g0:0:OnAttack-1` handler; the full legacy suite is not passing.

Scherzo Prestissimo is authored with a Class Bonus reserve discount, independent
mode declarations (including repeated selections), optional per-mode ally targets,
and printed-order resolution of damage, Empower, then memory draws. An arcane
entry event is recorded in the turn index; removing that card from banishment does
not lose the bonus, while hidden/non-arcane/opponent entries do not qualify.
`test-ga-prestissimo.php` passes 158 checks, including all mode pairs, actual modal
activation declarations, repeated damage/Empower/draw, partial/complete target
invalidation, spellshroud on this Skill's targets, and normal/aria Empower.

Skyward Requiem is authored in `abilities-songs.json`: Premiere empowers two with
Casella's optional aria replacement, and resolution optionally removes three aria
to draw one card into memory. Payment rechecks the live champion after the choice.
`test-ga-requiem.php` passes 122 checks across both seats, payment boundaries,
declined choices, normal Empower, and actual first/repeated singing. Premiere can
fund the later payment and only triggers on the first singing. The related suites
listed above plus Premiere pass 1,342 checks in this validation run. The hosted
definition matches the tested file; supplemental Songs do not change core coverage.

Aiss Yustera is authored in `abilities-songs.json`. Premiere grants a generated
activation-cost modifier for the next ally this turn; cost previews preserve it,
non-allies and opposing activations cannot consume it, and multiple grants stack.
Resolution scavenges seven for an ally only at influence seven or less.
`test-ga-aiss-yustera.php` passes 118 checks covering both seats, influence and
scavenge boundaries, expiration, stacking, and independent Premiere resolution
when the Song is negated. Together with the related Song/core suites, 1,460 checks
pass. The hosted definition matches the tested file. Two supplemental Songs remain.

Chromatic is authored in `abilities-songs.json`. Premiere offers a non-targeting,
optional buff choice for each non-exalted element, on either player's field;
multi-element allies can receive multiple counters. Its separately declared,
optional ally target receives three points of damage prevention for the turn.
Chromatic is a Skill, so spell-targeting protection does not block either effect.
`test-ga-chromatic.php` passes 146 checks, including both seats, all non-exalted
elements, excluded Exalted-only allies, removed objects, declined choices,
multiple damage events, actual singing, aria payment, and repeat performances.
The hosted definition matches the tested source. All eleven related Song/core
suites pass 1,606 checks. Let My Thunder Be Heard is the last supplemental Song;
core-set coverage remains 36/178 because these Songs are outside that catalog.

Let My Thunder Be Heard is authored in the hosted database. Premiere uses one
optional multi-select to banish up to three memory cards, drawing only for
successful moves. Finale checks four face-up Songs at resolution and grants
existing controlled allies a turn bonus equal to visible arcane banishment cards,
capped at six. Repeated bonuses stack and expire normally; later allies do not
inherit the bonus. `test-ga-thunder.php` passes 232 checks across both seats,
including empty/declined/partial selections, departed cards, hidden and removed
banishment cards, Finale boundaries, stacking, expiration, and actual first and
repeat singing. All twelve related suites pass 1,838 checks. Hosted definitions
match the tested source. All four supplemental Songs are authored; remaining
core CBL coverage is still 36/178, with Beatrice/compiled mechanics next.

Instantiation is authored in the hosted database. Its modal resolution either
summons a rested Powercell or compiles one Program from hand/memory and draws
into memory only after a successful banishment. Keyword generation now honors
Beatrice Bonus, including its conditional Floating Memory.

`Custom/CompiledCards.php` supplies the compiled-status foundation. Status persists
across turns, is serialized in banishment counters, and clears on departure through
the schema's BeforeRemove hook. Compiled cards use the existing banishment
activation pipeline with normal element, prerequisite, timing, and reserve checks;
face-down cards remain unavailable. Highlights, response choices, and bot legal
actions recognize this permission. Compiling alone does not grant fast activation.
Beatrice's level-2 inherited fast-activation grant is still pending with her abilities.

`test-ga-compiled.php` passes 116 checks across both seats, including both modes,
invalid/departed choices, Beatrice-only Floating Memory, turn persistence, departure
and rebanishment, affordability, response eligibility, bot selection, and a real
three-reserve activation that resolves the compiled ally onto the field. The prior
1,838 CBL/Song checks and 740 bot checks also pass (2,694 total in this run).
Hosted Instantiation matches the tracked definition. Core coverage is now 37/178,
with 141 cards lacking authored code. Next: Beatrice's champion abilities and the
other compile consumers, followed by linked Program support and remaining CBL.

Beatrice's three champion levels, CPU Bot, Decompile Program, and Servitor are
now authored in the hosted database. Program Architect compiles up to two Programs
from hand/memory and draws only for successful moves. Its inherited Enter triggers
again when Beatrice levels up; Cybernetic Catalyst's own sacrifice Enter and the
inherited Enter use the existing trigger-order chooser. Ordered Enter entries
retain the entering champion's unique identity. Catalyst grants fast activation to
compiled cards while its inherited ability is active, without waiving costs or
element requirements. Beatrice Lineage gates both higher levels.

Master Directive pays two reserve, rests, and moves a compiled card to graveyard
before its ability reaches the response window. Resolution summons two Servitors,
then checks seven Automaton allies and buffs only those controlled allies. Servitor's
linked power/life bonus uses the generated static-property modifier. CPU Bot checks
Beatrice Bonus and an empty compiled-card pool; Decompile Program requires a
compiled Program as an additional cost and checks influence at resolution.

`test-ga-beatrice.php` passes 212 checks across both seats, including actual
materialization and inherited resolution, both Enter orders, optional sacrifices,
conditional fast activation and suppression, CPU gating, full activated/card cost
flows, invalid-payment retry, the seven-Automaton boundary, and Servitor link loss.
The compiled, CBL/Song, and bot suites remain green: 2,906 checks in this run.
All six hosted definitions exactly match the tracked source; core coverage is now
43/178 authored, with 135 lacking authored code. Core CBL cards mentioning compiled
cards now have authored implementations. This is not full Beatrice-deck completion:
linked Program card effects and the other remaining CBL abilities are next.

First linked-Program batch authored: Protocol/FREEZE, IMMUNE, MEMORY, VIGOR,
and UPGRADE. Their ActivationTargets macros require an Automaton ally on either
field. Declarations carry the target's unique identity through payment, responses,
and field entry; a departed or no-longer-eligible host makes activation fizzle.
Continuous modifiers apply to opposing linked allies as well as controlled allies.
FREEZE blocks both phase and explicit wake-up; MEMORY's active memory requires a
live Automaton link and works through ordinary materialization payment.

`Custom/ProgramLinks.php` handles direct-entry link choices and broken-link cleanup.
The official Link rules require direct entry to choose a host, and a broken/illegal
link to sacrifice the linking object:
https://rules.gatcg.com/glossary/keywords-and-abilities
Ally links now record host unique IDs. Removing one of two same-name attachments
preserves the surviving link. Attachment cleanup exposed a stale field index in
DoAllyDestroyed; it now re-resolves the original object by unique ID after leave-field
processing before moving it, preventing a surviving attachment from being missed.

`test-ga-program-links.php` passes 520 checks covering both seats, opposing hosts,
conditional keywords/stats, suppression, direct entry, actual reserve-paying
activations, target departure, materialization payment, wake-up, duplicate links,
and loss of the host's Automaton subtype. The Beatrice fixture now uses UPGRADE
instead of MEMORY to isolate Servitor's own life bonus. CBL/Song, compiled,
Beatrice, bot, active-memory, champion-defeat, and combat regression checks all pass:
3,504 checks in this run. All five hosted definitions match the tracked source.
Core coverage is 48/178 authored, with 130 lacking code. Remaining linked Protocols:
AWAKEN, BLITZ, FORCE, OVERHEAT, SCALE, and SELFDESTRUCT. Contrapasso Sequence and
other CBL cards remain separate follow-up work.

### Remaining linked Programs

Authored Protocol/AWAKEN, BLITZ, FORCE, OVERHEAT, SCALE, and SELFDESTRUCT in
`abilities-core.json` and the hosted database. All eleven CBL Automaton Ally Link
Programs now have authored abilities.

- AWAKEN tracks the host's first attack each turn, including attacks before the
  Program arrived. Its controller may sacrifice a Powercell object to wake that
  same ally; FREEZE still prevents waking.
- BLITZ counts individual linked objects, grants a stacking turn power bonus,
  and records an independent delayed sacrifice for its controller's next end
  phase. Removing the Program does not cancel that delayed ability.
- FORCE applies its class discount and bypasses prevention for the linked ally's
  combat damage, including when the Program and ally have different controllers.
- OVERHEAT and SELFDESTRUCT grant abilities to the ally. Their triggers use the
  ally's controller and survive link cleanup; suppression and multiple copies
  are covered. SELFDESTRUCT's activated ability pays two reserve and rests.
- SCALE offers an explicit choice between sacrificing Neos Essence and paying
  reserve. The alternative requires Beatrice Bonus and works with an empty hand.

`ProgramLinks.php` owns link-specific events; saved `GrantedAbility` macros
resolve the granted effects without accidentally firing on the Program's own
attack or death. No generated files were edited.

Validation: `test-ga-program-combat.php` passes the existing 520 link checks plus
358 additional checks. The related CBL, Song, Beatrice, compiled-card, combat,
active-memory, champion-defeat, and bot-decision suites bring the run to **3,862
passing checks**. PHP lint and `git diff --check` also pass. Hosted definitions
were checked against the tested source after regeneration.

Coverage is **54/178** core identities with authored code, **124 remaining**;
this measures authored coverage, not exhaustive mechanics completeness.
Next Program target: Contrapasso Sequence and its cascade-based delayed board
restriction, followed by the remaining CBL Automaton support cards.

### Contrapasso and Automaton support batch

Authored 18 more core identities in `abilities-core.json` and the hosted DB:
Contrapasso Sequence; Ciriatto, Turbine Overdroid; Cognoid Cycler, Energizer, and
Revitalizer; Construct Slime; Deploy the Future; Evil Claw-Malacoda;
Hydrocycler Droid; Hydrofilter Biroid; HyperRAM Hydroid; Incinerator Drone;
Progenerator Overseer; RAM Droid; Sting Prowler; Stratum, Affluent Heights;
Windshield Crawler; and Parallelization Barrier.

`Custom/CBLAutomatons.php` supplies the shared link-event and cascade support.
Contrapasso counts the union of controlled Automaton/Program objects (not twice
for an object with both subtypes). Cascade steps are captured when triggered,
including negated triggers; the history is per field identity in MacroGameIndex,
not a removable counter. Step 100 leaves a persistent, cumulative entry-debuff
rule for both players even after Contrapasso leaves. This follows the
[official Cascade rules](https://rules.gatcg.com/glossary/keywords-and-abilities#cascade).

Cognoid affordability and payment permit only live, sacrificable active-memory
objects. Ordinary memory, floating memory, and refinement cannot pay their
memory cost. Invalid selections re-prompt instead of falling through to random
memory payment. Ciriatto grants active memory only to controlled Powercell
objects while its class bonus is active. HyperRAM's freshly created graveyard
card cannot also pay the same cost: legal payments are captured before sacrifice.

Program-link triggers belong to the linked ally's controller. Hydrofilter's
scavenged card goes directly to the graveyard. Malacoda snapshots the number of
linked Programs before death removes its links. Deploy suppresses Enter abilities
without suppressing other continuous abilities. Windshield prevention is bypassed
by unpreventable damage.

`test-ga-cbl-automatons.php`: **178 checks**, including actual Program activation
with either player's Hydrocycler, both seats, cascade 99/100, negation, permanent
effect stacking, materialization payment, suppression, and link/death behavior.
Together with the existing related suites, **4,040 checks pass**. The Song fixture
now uses Cognoid Revitalizer as its expensive regalia because newly authored
Cognoid Cycler has an Enter trigger. Generated PHP lint and diff checks pass.
Hosted definitions were verified against the tested source after regeneration.

Coverage: **72/178** core identities authored, **106 remaining**. Authored coverage
is not a claim of exhaustive mechanics completeness.

The following related support cards were completed in the next batch: Automaton Processor,
Auxiliary Power, Capacitor Core, ElecTech Slime, Essence Cultivation, Essence
Harvester, Evil Claw-Calcabrina, Geryon, Paradox Synthesis, Gustfront Birdroid,
Limbus, District Outskirts, Machinist's Ward, Pyroshot Rover, Rocketflare Drone,
Sordelle's Optimization, Torchlock Drone, and Unstable Bot. Backup Charger and
Powercell already have authored implementations and are outside that open list.


### Remaining Automaton support batch

All 16 listed support cards are authored in the hosted database and tracked in
`abilities-core.json`: Automaton Processor, Auxiliary Power, Capacitor Core,
ElecTech Slime, Essence Cultivation, Essence Harvester, Evil Claw-Calcabrina,
Geryon, Paradox Synthesis, Gustfront Birdroid, Limbus, District Outskirts,
Machinist's Ward, Pyroshot Rover, Rocketflare Drone, Sordelle's Optimization,
Torchlock Drone, and Unstable Bot.

- Targeted Automaton triggers declare their targets before responses, including
  triggers created during another effect's resolution. Targets are checked again
  on resolution, and a departed source does not erase an already declared trigger.
- Geryon and Torchlock track cascade per field identity, advancing when activated
  or triggered even if negated. Geryon's third step preserves the Essence's
  existing types and abilities while giving it Ally type and base 9 power/life.
- Capacitor covers every Automaton ally in the next simultaneous entry. Beatrice,
  Malacoda, and Overseer use the grouped summon path; multiple Capacitors stack.
- Processor supports either player's ally and composes with subtype overrides.
  ElecTech establishes its granted link before the arriving object's Enter effects.
- Cultivation pays reserve plus the optional Neos banishment, including the option
  to banish when Neos is already enabled. Harvester's hand ability discards itself
  and pays two reserve; ordinary activation requires an Essence sacrifice.
- Limbus resolves both players' sacrifices in one Enter ability and modifies both
  boards. Ward's class discount depends on the actual declared Automaton target.
  Optimization suppresses Powercell activated abilities without removing Active Memory.

Omnishroud also blocks non-Spell targets, while Spellshroud permits non-Spell
abilities. The Chromatic fixture now distinguishes those protections, following
[the official keyword rules](https://rules.gatcg.com/glossary/keywords-and-abilities#omnishroud).

Validation: `test-ga-cbl-support.php` passes **264 additional checks** after its
178-check Automaton prerequisite suite. The related CBL, Song, Program, combat,
and bot suites total **4,310 passing checks**. Hosted definitions for all 16 and
the two updated grouped-summon cards match the tested source exactly. Codegen completed; it still reports the existing undefined `$rootName` warning
in the generator's listener emitter. The generated runtime and all 32 changed/new
PHP files checked lint successfully; `git diff --check` passes.

Coverage: **88/178** core identities authored, **90 remaining**. This is authored
coverage, not a claim that the entire set or every related mechanic is complete.


## Song scaling and Surgeblade

Authored and verified against the hosted database:

- **Amped Bandmate**: Casella bonus adds power for each live face-up Song in its controller’s Song deck; printed Intercept and Vigor remain available.
- **Thunderbolt Oratorio**: declares one unit target before resolution and deals separate 3-damage instances for each live face-up Song. Rechecks target identity and legality for each hit.
- **Transient Surgeblade**: class-bonus Enter rolls one D6 and adds that many static counters, with the roll shown in the flash message.

`test-ga-cbl-song-scaling.php` adds **114 checks** across both seats: Song counts, hidden/removed/opposing Songs, Casella/class bonus requirements, suppression, separate damage instances, prevention, Spellshroud/Omnishroud, and counter bounds. Together with the Automaton, support, Thunder, and Chromatic fixtures, **940 distinct checks pass** (the shared Automaton fixture runs twice). Hosted definitions match the tested source; regeneration completed with the previously documented generator warning.

Latest coverage: **91/178 authored**, **87 still lacking authored code**.


## Continued CBL batches — 2026-12-14

Completed **29 more card identities**, authored in the hosted database and matched
against `abilities-core.json` by `audit-cbl.php --apply`:

| Batch | Cards |
| --- | --- |
| Aenean and utility spells (9) | Aenean Guiding Breeze; Aenean Immolation; Aenean Splintering Rime; Aenean Whirled Ward; Aerodrift; Curious Prodigy; Prismatic Bolt; Cremate; Phlebotomize |
| Defense and activation triggers (7) | Aenean Frostbite; Deflect Projectiles; Spellshield: Double; Preemptive Ward; Salvation in Ruin; Divergent Horizon; Amped Striker |
| Recycling and ally support (7) | Curious Synthesizer; In Vitro Nostalgia; Request Refund; Enhancing Bubble; Blood Offering; Ciacco, Cerberus Butcher; Limpid Bladehand |
| Performers and draw effects (4) | Blistering Insight; Vitrifying Ballad; Shockbreaker Escort; Enthusiastic Concertgoers |
| Final pair (2) | Lightning’s Premonition; Heated Ravager |

Runtime support is in `Custom/CBLSpells.php`, with focused integrations in the
Grand Archive cost, damage, entry-trigger, keyword, and combat paths. Key cases:

- Aenean level thresholds include Elysian Aura and Empower; multiple Auras do not
  stack. Suppressing abilities does not erase an Elysian subtype.
- Targeted effects declare their targets before responses. Splintering Rime
  supports multiple targets or no targets; its later mass rest is not targeted.
- Frostbite applies to the next Spell damage instance, including unpreventable
  damage. Deflect only spends its prevention budget on distant field sources.
- Amped Striker’s repeated bonuses stack on its next attack and expire afterward.
  Heated Ravager snapshots the defending controller and requires an actual draw.
- Curious Synthesizer discounts survive previews and are consumed by the next
  qualifying activation after payment. Exalted Resonance checks another player's
  enabled elements without enabling unrelated Exalted cards.
- Self-banish uses the resolving Action's graveyard identity. In Vitro Nostalgia
  recycles older copies correctly when played normally or via Ephemerate.
- Blood Offering lets the opponent choose their own sacrifice without targeting
  allies. Request Refund returns stolen objects to their owner's memory.
- Enhancing Bubble preserves the target identity across its optional banishment.
- Blistering Insight pays unpreventable damage as an additional activation cost,
  including free activations. Damage triggers wait until all costs are paid;
  lethal cost damage declares the winner.
- Concertgoers creates two token copies without recursion. Enter triggers retain
  token status so a departed original still resolves correctly.

### Validation

The five new fixture files add **820 checks**, all exercised from both player
seats. `test-ga-cbl-finalpair.php` imports the preceding four fixtures and their
178-check Automaton prerequisite. Their individual new counts are:

| Fixture | New checks |
| --- | ---: |
| `test-ga-cbl-spells.php` | 294 |
| `test-ga-cbl-defense.php` | 172 |
| `test-ga-cbl-utility.php` | 114 |
| `test-ga-cbl-performers.php` | 134 |
| `test-ga-cbl-finalpair.php` | 106 |

The combined **26-script regression passes 5,482 distinct checks** after excluding
repeated prerequisite summaries. This includes existing Song, Program, Beatrice,
compiled-card, damage/combat, DTR Alter, element, scavenge, aria-cost, champion
loss, and 740 bot-decision checks. No runtime warnings occurred in these tests.
Regeneration completed; the previously documented shared-generator `$rootName`
warning remains separate from runtime validation.

Coverage is now **120/178 authored; 58 still without authored code**. This count
measures authored definitions, not exhaustive proof of every interaction. Current
changes, including the earlier CBL batches, remain uncommitted.

Next useful group: target-on-enter support for Charred Reminder, Exia Elemental,
Libero Shredder, Lapith, and Mole’s Mark, followed by the remaining VelTech cards.
Keep entry target declarations before the response window; do not implement
these as resolution-time target prompts. The exact remaining list is in
`coverage.json` under `needs-authoring`.


## Entry declarations and continued support — 2026-12-14

Completed **16 additional card identities**, saved to the hosted database and
verified against `abilities-core.json`. Current coverage is **136/178 authored;
42 remain without authored code**. Earlier counts above describe prior batches.

| Batch | Cards |
| --- | --- |
| Targeted entries | Charred Reminder; Libero Shredder |
| Equipment and Fractal | Galvanic Necklace; PlasmaTech Pistol; Pericardium Fractal |
| Spell damage | Exia Elemental; Bianca, Opulent Portress |
| Activated abilities | Half Angel's Echo; Pocket Incinerator; Twirling Performer |
| VelTech recovery | VelTech Technician; VelTech Salesperson |
| End-phase abilities | Vaporwave Anointer; Idyll Quarter |
| Attack support | Mechanized Showdown; Windswept Slash |

`EnterTargets` is now a schema-authored declaration macro. Opted-in Enter triggers
choose their targets before the response window, retain the normal Enter trigger
classification, and recheck target legality at resolution. Mandatory triggers
without legal targets are removed. Charred Reminder is itself a Spell source;
Exia's entry explicitly acts as a Spell. Libero's optional destruction remains
non-Spell and retriggering it makes a fresh declaration.

Other supported interactions include:

- Exia counts actual damage after prevention, including unpreventable damage;
  multiple damage instances stack its power bonus until end of turn.
- Bianca protects other controlled objects, rounds prevention upward, and respects
  suppression and unpreventable damage.
- Pericardium branches at 14/15/16 damage and grants an Aenean Spell discount at 15.
  Galvanic Necklace receives its counters on entry, not on Enter retriggers.
  PlasmaTech Pistol grants stacking ranged while linked and unsuppressed.
- Activated utility cards pay their printed costs without an implicit rest cost.
  Half Angel's Echo counts only face-up Songs; Twirling uses the current turn's
  Harmony/Melody activation history.
- Technician pays both reserve costs before offering its optional return. Salesperson
  reveals VelTech items in hand/memory without moving them, then scavenges.
- Idyll stops triggering only after a successful scavenge and retains siegeable.
  Vaporwave's mill is optional for both its own end phase and music activations.
- Showdown's attack restriction survives ability suppression and expires at turn
  end. Windswept uses the attack card's imbued state, with live activation tests for
  one versus two revealed wind cards.

### Validation

Seven new fixture files add **478 checks**, exercised from both player seats:

| Fixture suffix (`test-ga-cbl-*.php`) | New checks |
| --- | ---: |
| `entry` | 50 |
| `equipment` | 110 |
| `elemental` | 66 |
| `activated` | 90 |
| `veltech` | 64 |
| `endstep` | 48 |
| `attack` | 50 |

The final fixture imports the preceding fixtures and their earlier prerequisites.
The broader 26-script regression passes **5,960 distinct checks**, excluding
repeated prerequisite summaries. Hosted audit confirms the authored definitions
match the tested source. PHP lint and `git diff --check` pass. The existing shared
code-generator `$rootName` warning remains unchanged.

All changes remain uncommitted. Remaining work is recorded in `coverage.json` as
`needs-authoring`; next targets include Lapith, Mole's Mark, Charon, and the
remaining delayed effects, reserve-payment mechanics, and trigger negation cards.


### Charon and Blighthearted Sojourn

Both cards are authored in the hosted database and verified against
`abilities-core.json`. Coverage is now **138/178 authored; 40 remain**.

- **Charon, Limbus Operator:** Cascade steps 1/3 glimpse two; 2/4 scavenge two
  for a Fractal. Cascade advances when the Enter trigger is created, including
  triggers subsequently negated. Own Fractal entries create a separate,
  responseable trigger that retriggers Enter when resolved. This includes
  Fractals without an Enter ability. Suppression prevents new triggers, and an
  already queued Enter retains its step after Charon leaves the field.
- **Blighthearted Sojourn:** Omnishroud; own Aenean Spell activation with an
  Elysian object queues a training counter. Its activated ability requires
  Dante, at least three training counters, and payment of two reserve plus
  sacrificing Sojourn; it empowers six and recovers six. No rest cost.

Validation: `test-ga-cbl-charon.php` adds 44 checks and
`test-ga-cbl-sojourn.php` adds 78, both covering both seats. All 26 regression
entry points pass, as do PHP syntax and whitespace checks. Hosted definitions
match the tested source. Changes remain uncommitted.


### Final 40-card batch

All 40 entries from the previous audit are accounted for: **39 cards now have
hosted ability definitions**, and **Neos Essence** already has working generated
Active Memory support. The audit now reports keyword-only support separately;
no placeholder ability was added just to increase the authored count.

The batch includes the three Dissonant Spirits; Cinders of Conflict, Stoke the
Flames, VelTech Deadeye, Rippling Songwarden, Rising Amplitude, Ignitive
Synthwright, Multistroke Flash, and Elysian Test Subject; Avarita's Mire, Ice
Cream Sundae, Tributary Stifle, Stratus Deflector, and FilmTech S; Lapith,
Mole's Mark, Sinister Divulgence, Memory Extraction, Leviathan Irruption, and
Embertrail Executioner; Elysian Vector Manifestor, Maundy, Mindfrost, and Spirit
of Trials; Unfettered Optimism, Unbidden Transfusion, Twinsicle, Voracious
Trainee, and Klutzy Waiter; Purging Interference, Urgent Evacuation, Salvation's
Dominion, Condense Aura, Spellbreaking Clash, Trial Wayfinder, Cocytean Relic,
and Lucan.

Supporting engine work covers source-independent delayed triggers, opponent
choices, declared On Kill targets, trigger negation without duplicating the
source card, reduced recollection choices, starting Trial selection, floating-
memory-only materialization, optional champion-rest payment, static-counter
reserve payments, and additional reserve costs on regalia abilities. Trial
Wayfinder is available from the material deck in the match UI and bot legal
actions. Aenean Progression uses persistent resolution history across both
Progression cards, without double-charging the legacy Repudiation modifier.

Validation: **958 additional focused checks** across the new fixture chain,
covering both seats and live payment/activation continuations. Run the whole
chain with:

```sh
php DevTools/grand-archive/test-ga-cbl-final-interactions.php
php DevTools/grand-archive/test-ga-active-memory.php
php DevTools/grand-archive/audit-cbl.php --apply
```

All **26 broader regression entry points pass without PHP diagnostics**. PHP
syntax checks pass for all 60 changed/new PHP files. The pre-existing generator
warning about `$rootName` remains unchanged. Hosted definitions match the
tracked definitions after regeneration. This closes the 40-card authoring
backlog; it does not claim exhaustive verification of every cross-set interaction.
Changes remain uncommitted.
