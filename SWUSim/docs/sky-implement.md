# SKY — Next Core Set (PREVIEW) — Implementation Status

**⚠ PREVIEW SET.** The SKY cards are mock entries in `AppCore/SWU/CardMocks.php` (21 at 2026-12-05), not official data. SKY is legal ONLY in
the `*-preview` formats (`AppCore/SWU/Formats.php` `$previewSets`; `AppCore/SWU/PreviewSets.php`) and in Open (the `*` pool). It is NOT in the
Twin Suns / Team Suns / Dualing Suns standard pools (owner, 2026-12-05). Games that can hold a preview-set card write NO SWU-PGN
(`Recorder.php` `SwuPgnRecShouldRecord`) until the spec owner settles how a purge is recorded.

Design + plan: `docs/superpowers/specs/2026-12-05-swusim-sky-purged-bolster-inherit-design.md`,
`docs/superpowers/plans/2026-12-05-swusim-sky-purged-bolster-inherit.md`.

## New mechanics (built)

| Mechanic | Where | Notes |
|---|---|---|
| **Purged zone** (per seat, public, permanent) | `Schemas/SWUSim/GameSchema.txt`; `SWUPurgeFromDiscard()` in `Custom/CardHelpers.php` (the ONLY writer) | In the undo `Versions=` list. Board: pile to the right of Discard on desktop, phone, Twin Suns tiles + table bars. ⚠ A new per-seat zone moved the client payload stride 31→32 (`swuReadSeatBlock`) and is positional in the saved gamestate. `Core/DeterministicRNG.php` skips an EMPTY `*Purged` zone so existing shuffle streams are unchanged. |
| **Inherit \<trait\>** | `SWUQueueInherit()` / `SWUInheritPool()` / handler `SWU_INHERIT_PICK` in `CardHelpers.php` | Optional pick from your OWN discard by trait; payoff runs only after a card was purged. "Another" = pass the source's raw discard index. |
| **Bolster N** | generated value keyword (`Data/ProcessKeywordsSWU.php`); `SWUCollectBolsterTriggers()` + `_SWUBolsterDispatch()` + `SWU_BOLSTER_RESOLVE` in `GameLogic.php` | A triggered ability ordered in the entry window. Doors: `CollectEntryTriggers` (play/deploy/Smuggle/freed captives), `_SWUCreateOneToken` (+ `_SWUTokenBatchBegin/End` — one instruction = one window), `DoRescueUnit`. NOT a Pilot (owner). Stacks additively like Raid. `'BOLSTER'` is in `$turnEffectRegistry` for a future grant. |

## Cards done (5 + keyword/regroup bits)

SKY_212 Luke (See You Around, Kid) · SKY_067 Luke (Like My Father Before Me) · SKY_167 The Skywalker Lightsaber · SKY_215 Leia Organa ·
SKY_044 Thrawn's Legionnaire. Tests: `Tests/Cases/{keywords/Bolster,keywords/Inherit,core/Purged}.md`, `Tests/Cases/sky/`.
Bot: default rules `bolster` / `inherit` in `Custom/BotRules.php`; smoke decks in `SWUSim/BotFixtures/sky-previews/`.

## Open

- **SKY_014 Rey (leader)** — her deployed side "uses the When Played / On Attack abilities of the inherited card": running ANOTHER card's abilities as
  her own. Not built; needs its own design. (Her front side has no Inherit.)
- The other previews with no new mechanic (SKY_003 Kylo Ren leader, 046 Albrekh, 049 Supporting UA-TT, 053 Kylo Ren's Lightsaber, 058 Anakin,
  098 Hux, 139 Bash, 149 Vader, 154 Anakin, 165 Mace, 206 Aayla, 210 Ezra, 250 Kylo Ren's Helmet) — normal `swusim-implement-card` work.
  SKY_053 / SKY_250 print "Attach to a non-Vehicle unit": add them to the non-Vehicle group in `SWUGetUpgradeValidTargets` (as SKY_167 is).
- **Bolster × the host's When Defeated (combat rescue):** the engine frees a captive AFTER the host's When Defeated batch is queued (CR: not in
  play at the moment of defeat), so a Bolster offer for a rescued captive resolves AFTER the host's When Defeated abilities, not interleaved.
- No Purged representation in SWU-PGN (see above). A card that returns something FROM Purged would need `SWUPurgeFromDiscard`'s inverse.
- Deploy: regenerate the engine (schema + card + keyword generators) on the server; saved gamestates written before the regen lack the 4 Purged
  lines (positional format) — deploy when no games are in flight.
