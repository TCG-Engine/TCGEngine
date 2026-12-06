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

## Cards done (19 + keyword/regroup bits)

SKY_212 Luke (See You Around, Kid) · SKY_067 Luke (Like My Father Before Me) · SKY_167 The Skywalker Lightsaber · SKY_215 Leia Organa ·
SKY_044 Thrawn's Legionnaire · SKY_049 Supporting UA-TT · SKY_058 Anakin (Small Fry) · SKY_165 Mace Windu · SKY_206 Aayla Secura (`SWU_SKY206_READY`, spent in `_SWUPlayedUnitEntry`) · SKY_139 Bash · SKY_154 Anakin (I'm Taking Him Now!) · SKY_149 Darth Vader (passives in `ObjectCurrentPowerRaw` + `HasConditionalKeyword_Saboteur`; no card file) · SKY_098 General Hux (HP in `ObjectCurrentHP`, Overwhelm in `HasConditionalKeyword_Overwhelm`, no-bases in `SWUGetValidAttackTargets` via `_SWUSky098CantAttackBases`; no card file) · SKY_210 Ezra Bridger (Follow the Light) · SKY_046 Albrekh (per-CARD charge: `$oneShotPlayCharges` rows now take an optional `flagFor`, see `_SWUChargeFlag` / `_SWUSky046Flag`) · SKY_053 Kylo Ren's Lightsaber (defender's "may" offered at the combat commit by `Sky053DefendOffer` inside `_SWUOfferCombatPreventions`; `SKY_053` marker read by `SWUCombatDamage` AND Maul's `_SWUMaulDoubleCombat`; attach rule in `SWUGetUpgradeValidTargets`) · SKY_250 Kylo Ren's Helmet (live discard grant in `SWUDiscardOwnGrants` via `_SWUSky250Hosts`; Kylo-only host pool via `gSky250Action` set by `SWUPlayFromDiscard`) · SKY_003 Kylo Ren leader (front Action = Mace-style attack with the `SWU_HP_AS_DAMAGE` marker; deployed passive offered to the TEAM's Kylo controller at the combat commit by `Sky003AttackOffer`; the marker is now read by Maul's resolver too) · SKY_014 Rey (front = Lando-shaped play + top-3 Jedi discard; deployed = `SWUQueueInherit` then the inherited card's abilities are USED with Rey as the unit: `OnWhenPlayed` for When Played, `SWUUseOnAttackAbility` for On Attack; the purged card reaches the payoff via `$GLOBALS['gInheritedCardID']`). Tests: `Tests/Cases/{keywords/Bolster,keywords/Inherit,core/Purged}.md`, `Tests/Cases/sky/`.
Bot: default rules `bolster` / `inherit` in `Custom/BotRules.php`; smoke decks in `SWUSim/BotFixtures/sky-previews/`.

## Open

- **Bolster × the host's When Defeated (combat rescue):** the engine frees a captive AFTER the host's When Defeated batch is queued (CR: not in
  play at the moment of defeat), so a Bolster offer for a rescued captive resolves AFTER the host's When Defeated abilities, not interleaved.
- No Purged representation in SWU-PGN (see above). A card that returns something FROM Purged would need `SWUPurgeFromDiscard`'s inverse.
- Deploy: regenerate the engine (schema + card + keyword generators) on the server; saved gamestates written before the regen lack the 4 Purged
  lines (positional format) — deploy when no games are in flight.
