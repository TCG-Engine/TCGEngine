# SetupScenario_PlacesUnitsResourcesDamageAndTokens
#// Scenarios (docs/superpowers/specs/2026-12-15-swusim-scenarios-design.md): the setupScenario steps run once, after the decks
#// load and before the opening hands. A placed unit is put into play (not played) and leaves its seat's deck; addResources moves
#// the top cards of the deck to the resources; damageBase adds base damage; addToken creates token units.
## GIVEN
CommonSetup: yrw/grw
SkipPreGame: true
WithScenarioDir: scenarios/fixtures
WithScenario: setup-steps
WithScenarioSetup: true
WithP1Deck: [SOR_095 SOR_095 SOR_240 SOR_240 SOR_098 SOR_098]
WithP2Deck: [SOR_225 SOR_225 SOR_098]
## WHEN
## EXPECT
P1GROUNDCOUNT:3
P1GROUNDARENAUNIT:0:CARDID:SOR_095
P1GROUNDARENAUNIT:0:DAMAGE:2
P1GROUNDARENAUNIT:0:EXHAUSTED
P1GROUNDARENAUNIT:1:CARDID:TWI_T01
P1GROUNDARENAUNIT:2:CARDID:TWI_T01
P2SPACECOUNT:1
P2SPACEARENAUNIT:0:CARDID:SOR_225
P2SPACEARENAUNIT:0:READY
P1RESCOUNT:2
P1DECKCOUNT:3
P2BASEDMG:5
P2DECKCOUNT:2

---

# SetupScenario_AbsentMeansNothingHappens
#// Control: the SAME state without WithScenarioSetup is untouched — no unit, no resource, no base damage.
## GIVEN
CommonSetup: yrw/grw
SkipPreGame: true
WithScenarioDir: scenarios/fixtures
WithScenario: setup-steps
WithP1Deck: [SOR_095 SOR_095 SOR_240 SOR_240 SOR_098 SOR_098]
WithP2Deck: [SOR_225 SOR_225 SOR_098]
## WHEN
## EXPECT
P1GROUNDCOUNT:0
P1RESCOUNT:0
P1DECKCOUNT:6
P2BASEDMG:0
