# OCR fixtures

Saved Apple-Vision output (`ocr.swift`) so the parser is tested WITHOUT Vision. `<id>.ocr.json` = a full-image read; `<id>.<zone>.ocr.json`
= a `--crop` + `--scale 4` re-read of that zone (kept as evidence — see below). Regenerate with `capture-fixtures.py` (macOS only).

| fixture | what it is |
|---|---|
| SOR_095 | unit (Battlefield Marine) |
| JTL_034 | **pilot unit** (Interceptor Ace) |
| SOR_235 | event (traits line under the title, rules near the top) |
| SOR_053 | upgrade (name/traits + `+N` boxes along the bottom) |
| TWI_T01 | token unit (stats at the bottom) |
| SOR_022 | base |
| SOR_009 / SOR_009_back | pre-SKY leader front (`3/6` in the Epic Action box) / its back |
| SKY_003 / SKY_003_back | SKY leader front (gold cost badge) / its back (mock art) |

## Measured Vision weaknesses (why numbers are NOT read with Vision)

- A lone stylised digit in a coloured circle is read unreliably: the full pass read some HP digits but never the power digit; `--crop`/`--scale`
  re-reads returned `[]` for unit power/HP (`SOR_095.power`, `.hp`), and the SKY badge `6` came back as `L9Z/S` (the crop also catches the footer).
  Binarising the glyph (black on white, enlarged) made it worse.
- Footer digits slip: `095` read as `085`, `252` as `262`. Text lines (names, traits, rules, headers) are reliable.
- Vision DOES read `+N` boxes, `N/M` pairs and big numbers in wide boxes (`+2`, `3/6`, `25`, `7`), and the header/name/trait/rules text.

So: **text → Vision**; **cost / power / HP digits → `digits.py`** (glyph templates built from the official corpus; 300/300 exact on a held-out
sample of units in the prototype).
