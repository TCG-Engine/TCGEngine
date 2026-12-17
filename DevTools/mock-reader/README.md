# Mock-card reader

Reads a **full card render** (units, pilot units, events, upgrades, token units, bases, leaders — both leader front layouts) and pre-fills the
mock-card form in `zzPreviewTool.php` ("From image"). Offline: Apple's Vision text recognition via the Mac's own `swift`, nothing to install.
**macOS only** — elsewhere the builder still works by hand.

## Use it

```sh
python3 DevTools/mock-reader/serve.py          # starts the helper on http://127.0.0.1:5810 — leave it running
```

Open `http://localhost:3400/TCGEngine/zzPreviewTool.php?rootName=SWUSim` → **From image**: pick the card kind, choose the image, **drag / zoom
it onto the guides** (they are the reader's own zones — the closer your card's printed frame sits on them, the better it reads), pick the set
and number (`MOB1` → **Next free**), **Read image**, fix whatever is marked (amber < 0.8, red < 0.5), **Create Mock**, then **Regenerate**.
A leader needs its **back** too (SKY-layout fronts print power/HP only on the back). If the helper is not running the page says how to start it.

`MOB1_` cards are **scenario-only**: scenarios can use them; no pool, deck, SWUDeck page or pasted deck can (`AppCore/SWU/ScenarioOnlySets.php`).

## What it reads well / badly

Text (names, traits, headers, rules) and the cost / power / HP digits (a classifier trained on the official corpus) are reliable. Weak: the
pre-SKY leader `N/M` badge (~70%), small italic subtitles, the Piloting `[cost aspects]` icons, icons inside rules text (they drop out —
rules text is never reported above 0.7), aspects and rarity (not read yet — pick them). The footer's set/number is only a **suggestion**.

## Tools

| | |
|---|---|
| `python3 DevTools/mock-reader/score.py [--kind …] [--limit 40] [--check] [--write-baseline]` | accuracy vs the official card images (per field); `--check` fails if the overall score drops > 3 points below `baseline.json` |
| `python3 DevTools/mock-reader/build-templates.py` | rebuild `templates.json` (digit glyphs) from the official corpus; cards with `crc32(id) % 5 == 0` are held out |
| `python3 DevTools/mock-reader/capture-fixtures.py [--kind=K] ID…` | save Vision output as test fixtures |
| `python3 DevTools/mock-reader/draw-zones.py out.png ID:kind …` | draw `zones.json` over card images, to look at the alignment |
| `python3 -m unittest discover -s DevTools/mock-reader/tests` / `node --test DevTools/mock-reader/tests/framing.test.mjs` | the tests (no Vision needed) |

`zones.json` is the single source of truth for the zone rectangles — the parser and the page's guides both read it.
After a mutate-and-restore of a `.py` file, `touch` it (a same-second restore leaves a stale `.pyc`).
