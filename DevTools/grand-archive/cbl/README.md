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
Lineage is enforced for her level 2/3 upgrades. Level 3's abilities remain unfinished.

Eight additional cards are authored in the hosted database and their exact definitions
are tracked in `abilities-core.json`: Cafe Host, Orphanage Caretaker, Essence Accumulator,
Morbid Curiosity, System Recovery, Waveform Barrier, First Mistake, and Bitter Union.
Focused checks exercise both seats, token summons, effective Program subtypes, scavenge
boundaries, optional draws, floating memory, and prevention across multiple damage events.
This validates their authored effects; it does not establish full CBL support. In particular,
Elysian Aura still needs engine support. Active Memory now works for materialization payments: generated keyword detection, affordability, optional sacrifice payments, and bot payment selection. Other memory-cost entry points still need auditing.

Validation: 84 Casella checks, 7 Empower compiler checks, 72 authored singing-card checks, 34 Premiere checks, 50 Re:Spark checks, 56 singing lifecycle checks, 56 aria-cost checks, 42 Active Memory checks, 160 core-card checks, 31 Song deck checks (generated poll privacy, old saves,
save/load and saved versions), 740 bot decision checks, 23 scavenge checks, and 24 game-over
checks pass. Earlier Song-panel smoke checks passed in Chromium, Firefox and WebKit at
mobile and laptop sizes.

The latest hosted audit reports **18/178 cards with authored code, 160 without code**.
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
Their abilities still need authoring. They remain outside the core-set 178-card count.

## Verified sources

- [Official Casella level 1](https://index.gatcg.com/edition/casella-volant-songstress-cbl): unlocks an unordered private deck of at most four different Songs; optional Empower replacement.
- [Official Angel in Disguise rulings](https://index.gatcg.com/edition/angel-in-disguise-cbl): On Premiere triggers on activation and resolves before the card; numeric cost increases add aria costs, reserve-symbol increases add reserve costs.
- [Official Casella's Prelude](https://index.gatcg.com/edition/casellas-prelude-cbl): singing copies a Song and turns the original face up.

Do not infer set legality from availability in the API. Keep format legality separate
from metadata import and implementation coverage.

## Song ability validation

```sh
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
