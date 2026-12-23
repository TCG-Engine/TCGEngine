# Savage Lands dialogue review

Higher scores mean more awkward. This is an editorial judgment about how the writing sounds in play. It cannot establish authorship. **9–10** breaks the scene or misdirects the player. **7–8** needs a rewrite. **5–6** merits a second look. **3–4** is optional polish. **1–2** is worth keeping.

The 98 passages include 20 encounters, optional hunts, map stories, merchant speech, travel outcomes, combat tips and three shared tavern prompts. Tips are scored for readability as instructions. Each passage appears once, highest score first. Static event text is quoted before the variable life-restored message. Button labels, card text and generic system notices are outside this review.

This review preserves the original wording. All 18 suggested edits have since been applied. See the [revised passages and new ratings](SavageLandsDialogueReassessment.md).

Sources include [encounters and map](World.json), [events and traders](Events.js), [shop dialogue](Run.js) and [shared opening](Dialogue.json). Opening fights use their Savage Lands overrides.

[Rewrite first](#rewrite-first) · [Second look](#second-look) · [Optional polish](#optional-polish) · [Keep](#keep)

## Rewrite first

### 1. Shared tavern · background · 9/10

> You approach the man in the corner. He greets you pleasantly. You have just finished a contract, which bounty are you removing from the board?

The man asks which bounty you finished while the screen asks for a background. The comma splice makes the change of subject even harder to follow.

**Suggested edit**

The man in the corner pulls out a chair. “So, what did you do before you started taking contracts?”

### 2. Trapped Pathway · 9/10

> A purse hangs just beyond a tripwire. Take the shortcut and you’ll have time to change the pitch color of one eligible card.

The tripwire and purse make sense together. The sudden promise of time to edit a card sounds like an excuse for a reward, and some decks have no eligible card.

**Suggested edit**

A purse hangs from a branch beside the shortcut. A thin cord runs across the path at ankle height.

Put the optional pitch change on the choice itself.

### 3. Shared tavern · hero · 8/10

> A woman at a nearby table calls you over and asks you your name. You are in high spirits today, and give it freely.

“Asks you your name” trips the tongue. “In high spirits” invents a mood to explain an ordinary introduction.

**Suggested edit**

A woman waves you over to her table. “What do they call you?”

### 4. Bloodroot Ford · 8/10

> Wash away your scent to weaken the first attack from either the Woottonhog or Brawnhide by 2. The pack on the bank has a two-in-three chance of holding 3 gold.

The narrator knows the exact odds of finding coins in an unopened pack. It reads like a probability table mid-scene.

**Suggested edit**

The current runs shallow here. On the dry bank, someone’s left a pack in the reeds.

Keep the odds and attack penalty on the choices.

### 5. Shared tavern · welcome · 7/10

> Blackjack's Tavern is a lively space. You have been here many times before, and you come today with a purpose. What will you do?

“A lively space” and “with a purpose” could describe almost any tavern. The final question competes with the name prompt that follows.

**Suggested edit**

It’s standing room only at Blackjack’s tonight. You spot an empty chair by the fire.

### 6. Scarborough’s Forward Camp · 7/10

> A pot of bitter tea steams beside Scarborough’s field notes. The tea can raise your life above your starting total. Studying the notes reveals the opening threats and gives you one reward reroll.

The tea and notes are a good image. The next two sentences turn into a tutorial, then the choices and result repeat it.

**Suggested edit**

A pot of bitter tea steams beside Scarborough’s field notes. A muddy thumbprint marks a sketch of the riverbank.

Move the overheal and scouting details to the choices.

### 7. The Hunters’ Supply Cache · 7/10

> The quartermaster waves you over. “Need supplies? Or would you rather sit a spell and sort out that deck?”

“Sit a spell” gives the speaker a folksy voice that disappears in the other lines. “Sort out that deck” sounds like a menu option.

**Suggested edit**

The quartermaster pats the bench. “Want to see what’s left in the chest? Or shall we go through your cards?”

### 8. Last Fire Trader · 7/10

> “Once you cross that clearing, you’re on your own. Best check your gear here.”

The last trader warns that you’ll be alone after crossing the clearing, but the danger is in the clearing. “Best” also echoes the High Roller.

**Suggested edit**

“Check your straps before you step out there. That beast is quicker than it looks.”

### 9. R3 · Togark the Wrangler · intro · 7/10

> Togark holds up a hand. “One more step and you’ll bring that whole bank down on us.”

Togark warns you about a collapsing bank and then fights you. His victory line makes him sound like a helpful guide. Give him a reason to bar the way.

**Suggested edit**

Togark draws his bow. “This bank’s about to give. Turn back.”

## Second look

### 10. Hunt · Suraj the Oracle · tip · 6/10

> Suraj starts with five cards and Sink Below in arsenal. On his first turn he can swap cards in hand for Destructive Deliberation and Zap. His first attack that turn has go again. He draws up to four cards that turn and three thereafter.

Four sentences cover setup, a swap, go again and changing hand sizes. Three references to “that turn” make the timeline hard to track.

**Suggested edit**

Suraj starts with five cards and Sink Below in arsenal. On turn one he can swap cards for Destructive Deliberation and Zap. His first attack that turn gets go again. He draws up to four at the end of that turn, then three on later turns.

### 11. R2 · The Hide Tanner · victory · 6/10

> The knife sticks in a post beside you. You slip between the hides while the Tanner works it loose.

Rhinar already has a weapon stuck in wood while you escape. The knife also appears to have moved from hand to post by itself.

**Suggested edit**

The Tanner lunges. You pull a hide off the rack and throw it over the blade.

### 12. Lost Camp Outfitter · 6/10

> “I’ll follow the hunters to the cache. Anything left in this chest goes with me.”

The missing hunters are the reason you’re here, so “follow the hunters” raises a question about who knows where they are. The important point is that stock carries over.

**Suggested edit**

“I’m hauling this chest up to the cache. If it’s still in here when you get there, it’s yours to buy.”

### 13. R6 · The Gougemoor High Roller · victory · 6/10

> The High Roller nudges the purse toward you with one boot. “Best keep moving. I can hear it from here.”

“It” has no clear referent if you missed the map text. “Best keep moving” is a stock warning. Let a sound interrupt the bet.

**Suggested edit**

The High Roller slides you the purse. A bellow carries across the clearing. “Hear that? He’s close.”

### 14. R4 · Hecklers at Dawn · victory · 6/10

> The raiders vanish into the undergrowth. A trail of broken arrows leads out of camp.

Broken arrows lead out of camp immediately before another planted arrow points uphill. Two consecutive clues do the same job.

**Suggested edit**

The last raider ducks into the brush. In the sudden quiet you hear someone shouting uphill.

### 15. The Hunters’ Supply Cache · 6/10

> The quartermaster deals out your cards while you rest.

Dealing cards implies a game. The player is deciding which card to adjust, so make the gesture fit.

**Suggested edit**

The quartermaster spreads your cards across the bench. “Which one’s giving you trouble?”

### 16. The Boneyard Tribute · 6/10

> The shaman fans out cards from your deck. “Give me one, and I’ll show you what I can offer.”

“Show you what I can offer” sounds like a shopkeeper taking payment before showing the goods. A sacrifice deserves a distinctive voice.

**Suggested edit**

The shaman fans out a few of your cards. “Leave one here. Take a blessing in its place.”

### 17. R1 · Belcher · intro · 6/10

> The reeds part. Belcher gulps down a lungful of air until its cheeks bulge.

“Gulps down a lungful of air” piles swallowing and breathing into a single ungainly image.

**Suggested edit**

The reeds part. Belcher’s cheeks swell until you can see the veins.

### 18. R4 · Strix at the Kill · tip · 6/10

> The flock’s first attack each turn gets +1 power. Once the flock has attacked, deal 4 damage at once or land three hits in one turn to scatter it. Scattering strips away the bonus and go again.

“Once”, “at once” and “in one turn” are three different timing instructions in one sentence.

**Suggested edit**

After the flock attacks, scatter it with a single blow for 4 or more damage or with three hits in one turn. It loses the power bonus and go again.

| Rank | Score | Scene | Current text | Review note |
|---:|---:|---|---|---|
| 19 | 5/10 | R5 · The Boneyard Keeper · tip | The Keeper draws up to three cards. Force a second block to weaken the reply. Watch for clashes even when your attack gets through. | “Weaken the reply” sounds like a chess annotation. Say why blocking matters. |
| 20 | 5/10 | R1 · Stony Woottonhog · victory | The woottonhog splashes back into the river. In the mud beneath its tracks you find a bootprint. | A print beneath the animal’s tracks would be partly obscured. The precise placement distracts from finding the hunters. |
| 21 | 5/10 | R3 · Avalanche Caller · victory | You dig out the end of the rope. Someone cut it. Bootprints lead down toward the camp. | “Someone cut it” suggests sabotage that the story never resolves. Keep the cut rope if you intend a mystery. |
| 22 | 5/10 | R5 · The Boneyard Keeper · victory | The Keeper plants the shield in the dust. There’s just enough room to squeeze past. | The shield blocked a narrow gap. Planting it in the dust doesn’t tell us how the gap opened. |
| 23 | 5/10 | Hunt · Rek’vas Venomscale · victory | The venomscale lies still. You peel a length of shed skin from the rocks. | A motionless snake and a shed skin leave two competing pictures. Picking up the skin also sounds like an item reward. |
| 24 | 5/10 | R5 · The Claw Collector · victory | A broken claw spins in the dirt. The Collector stoops to pick it up and you make for the firelight. | Another opponent looks away just long enough for you to slip past. The spinning claw is the stronger half. |
| 25 | 5/10 | R6 · The Bonebreaker Veteran · intro | The Veteran rolls a handful of bones beside the fire. “Still time to turn back.” | Rolling bones suits the Veteran. The warning could come from almost any late-game opponent. |
| 26 | 5/10 | The Boneyard Tribute | Chief Ruk’utan watches from the ribs of a fallen beast. His shaman asks for a tribute before you cross the clearing. | A named chief appears for one transaction and never speaks. The shaman does all the work. |
| 27 | 5/10 | Wintergold in Bloom | You add a Sigil of Solace to your deck. | The setup promised a sigil drawn in flower ink. This payoff reports only a deck update. |
| 28 | 5/10 | R7 · Stampede Alpha · tip | The Alpha’s first attack gets +3 power on its first turn and every other turn after that. At 12 life or less, it charges every turn. Hit it on your turn to cancel the next turn’s bonus, even if that hit brings it to 12 life or less. | “First attack”, “first turn” and “every other turn after that” slow down an important boss instruction. |
| 29 | 5/10 | R2 · Scarbit Pair · tip | Above 6 life, the pair’s first attack each turn gets +1 power. Keep that attack to 1 damage or less to deny go again and a free blue Wounding Blow. The pair flees if it starts a turn with no cards in hand, deck, arsenal or pitch. | The opening life threshold could refer to either side. Name the pair before stating the threshold. |
| 30 | 5/10 | R4 · Hecklers at Dawn · tip | The raiders start with Head Jab face up in arsenal. Their opening attack gets +1 power and inflicts Bloodrot Pox on hit. The first time they attack twice in a turn, the second attack gets the same effect. | “The same effect” asks players to work out whether both the bonus and the disease apply. |
| 31 | 5/10 | R4 · The Showboating Guardian · tip | Fully block the Guardian’s first attack each turn and the crowd boos. Each boo gives the Guardian a Vigor token. | “Each boo” sounds like individual spectators generate tokens. Tie each trigger to the fully blocked attack. |
| 32 | 5/10 | Bloodroot Ford | If you fight the Woottonhog or Brawnhide, its first attack has 2 less power. | The result repeats the earlier tooltip without showing the river or either animal reacting. |

## Optional polish

| Rank | Score | Scene | Current text | Review note |
|---:|---:|---|---|---|
| 33 | 4/10 | Map · round 5 | Someone has wedged an arrow between the ribs of a dead beast. The painted shaft bears the hunters’ mark. The tip points uphill. | Clear arrow clue, though “Someone has” and three short statements make it feel staged. |
| 34 | 4/10 | Map · round 7 | The wounded hunters huddle on a narrow ledge. Below them, the Stampede Alpha paws the dirt. | Repeats most of the lookout’s report. Naming the Alpha earns the line its place. |
| 35 | 4/10 | R1 · Belcher · threat | Belcher adds Gore Belching to hand each turn. The first attack that hits each turn gets go again. | “Adds Gore Belching to hand” is clipped even for rules text. “To its hand” reads more smoothly. |
| 36 | 4/10 | R6 · The Bonebreaker Veteran · tip | The Veteran starts with Cast Bones in hand. Count the Might tokens to see how much extra power the next turn’s first attack will have. | The stacked possessives in “next turn’s first attack” make the advice slower to read. |
| 37 | 4/10 | Hunt · Boneseer · tip | At the start of each of her turns, the Boneseer reveals three cards. She keeps one, pitches one and puts the last on the bottom of her deck. Defend with a non-Illusionist attack action with 6 or more power to break Phantasm. | The first two sentences explain the reveal well. Phantasm adds a separate lesson worth its own line. |
| 38 | 4/10 | R2 · The Hide Tanner · tip | The first time the Tanner randomly discards a card with 6 or more power, the gloves break and grant two Might tokens for the next turn. | A long condition before the subject, and “the gloves” arrive without introduction. |
| 39 | 4/10 | R6 · The Gougemoor High Roller · tip | The High Roller wagers on the first attack each turn. If it hits, the High Roller wins the token. Stop all the damage to win it yourself. | Repeats the full title twice in close succession. A pronoun would work. |
| 40 | 4/10 | R4 · Hecklers at Dawn · threat | Dusk — Starting on the raiders’ sixth turn, you take 1 damage at the start of each of their turns. | “Starting” and “at the start” echo each other. “From turn six onward” would cut the repetition. |
| 41 | 4/10 | R4 · Strix at the Kill · threat | Dusk — Starting on the flock’s sixth turn, you take 1 damage at the start of each of its turns. | The same repeated start wording as the raiders. Keep both Dusk reminders parallel. |
| 42 | 4/10 | R4 · Strix at the Kill · victory | The last strix drags its prize into the brush. You skirt the carcass and pick up the trail. | “Pick up the trail” is familiar connective tissue after a more vivid escape. |
| 43 | 4/10 | R1 · Barraging Brawnhide · victory | The brawnhide crashes through the brush. A strip of cloth in the thorns bears the hunters’ mark. | Another scrap bearing the hunters’ mark. Works alone, but the arrow clue later uses nearly the same wording. |
| 44 | 4/10 | R2 · Scarbit Pair · victory | The first scarbit dives into the brush. Its partner follows close behind. | Clear retreat. The pair’s coordinated entrance has more personality than this exit. |
| 45 | 4/10 | R7 · Stampede Alpha · intro | One of the hunters tries to climb down. The Alpha drops its head and the hunter scrambles back up. | The same hunter is named twice in a short sentence. The physical action still reads clearly. |
| 46 | 4/10 | Haldor Root Warren | You rest in the shelter of the roots. | Echoes the preceding description of shelter and repeats the chosen action. |
| 47 | 4/10 | Scarborough’s Forward Camp | Scarborough’s notes reveal the opening threats. You gain one reward reroll. | Accurate result, though “opening threats” repeats the prompt verbatim. |
| 48 | 4/10 | The Boneyard Tribute | The shaman accepts 2 gold and gives you a place to rest. | Plain transaction. A specific resting spot would connect the shaman to the giant ribs. |
| 49 | 4/10 | Trapped Pathway | A snare catches your ankle. You cut yourself free and pocket the purse. You lose 3 life and gain 5 gold. | The change from snare to accounting is abrupt. Separate the life and gold result visually. |
| 50 | 4/10 | Trapped Pathway | You skirt the tripwire and reach the clearing safely. | Reaching the clearing safely slightly oversells what amounts to avoiding one trap. |
| 51 | 4/10 | R5 · The Claw Collector · intro | The Collector runs a thumb along the string of claws at his belt. “Room for one more.” | The trophy collector’s threat is predictable, but the string of claws gives it a concrete meaning. |
| 52 | 4/10 | Hunt · Rek’vas Venomscale · intro | The trail of scales ends at the river. A bright hood opens between the stones. | “A bright hood opens” could briefly suggest clothing. One movement from the snake would clarify it. |
| 53 | 3/10 | Arrival | A Gougemoor hunting party went upriver and never came back. You find their landing place by the deep ruts where they dragged their boats ashore. Something has trampled the bank since then. | Familiar missing-party premise, grounded by the ruts left by the boats. |
| 54 | 3/10 | Map · round 2 | Beside a rack of half-cured hides, two sets of claw marks cut across the hunters’ trail. | Two clues economically set up two routes. “Beside” and “across” make the sentence slightly crowded. |
| 55 | 3/10 | Map · round 3 | A rope stretches across the river. On this bank, a second trail climbs into the rocks. | Clear geography. “On this bank” is a touch formal. |
| 56 | 3/10 | R1 · Stony Woottonhog · intro | A snout breaks the surface beside the bank. The woottonhog heaves itself out of the mud, straight at you. | “Beside the bank” is slightly redundant. The charge is easy to picture. |
| 57 | 3/10 | R1 · Barraging Brawnhide · intro | A brawnhide steps onto the trail and lowers its horns. The path is too narrow to get around it. | Straightforward obstacle. The second sentence gives a credible reason to fight. |
| 58 | 3/10 | R3 · Togark the Wrangler · victory | Togark lowers his bow. “Look for the tents past the bend. That’s where I lost their trail.” | Natural directions and a useful lead. The slight tension is with his introduction. |
| 59 | 3/10 | R3 · Avalanche Caller · threat | Rockslide — Once per turn, the Caller can pay 1 resource to add 1 Rubble before attacking. The pass starts at 1 Rubble. At 3, an avalanche deals 2 damage and clears all Rubble. | Several numbers, but the avalanche sequence follows a clear order. |
| 60 | 3/10 | R3 · Togark the Wrangler · tip | Togark starts with Boulder Trap face up in arsenal. Attack at base power to protect your equipment, or wait for the trap to expire at the start of his second turn. | Good player advice. “Attack at base power” is a little technical for newcomers. |
| 61 | 3/10 | R5 · The Claw Collector · tip | Watch what the Collector discards on Wild Ride. Save a block for Mandible Claw, which gets +1 power after another attack that turn. | The advice is useful. Naming two cards in sequence adds some reading effort. |
| 62 | 3/10 | Hunt · Rek’vas Venomscale · tip | On the venomscale’s second turn and every other turn after that, its first attack inflicts Bloodrot Pox on hit. | Accurate cadence, though “on its second turn and every other turn after that” is wordy. |
| 63 | 3/10 | R1 · Stony Woottonhog · threat | Stony Woottonhog gets +1 power if fewer than two non-equipment cards defend. Equipment alone won’t stop the bonus. | Repeats the defense condition in plain language, which helps new players. |
| 64 | 3/10 | R1 · Barraging Brawnhide · threat | Big Horn can go again if fewer than two non-equipment cards defend. | Concise effect, with a slightly stiff rules construction. |
| 65 | 3/10 | R4 · The Showboating Guardian · victory | The Guardian bows to the crowd. Someone in the front row yells, “Let’s see that again!” | A plausible heckle, even if the crowd’s attitude after the loss is ambiguous. |
| 66 | 3/10 | R5 · The Boneyard Keeper · intro | A broad shield bars the gap between two ribs. The Keeper drums a challenge on its rim. | “Drums a challenge” is familiar fantasy narration. Shield and ribs make a clear silhouette. |
| 67 | 3/10 | R6 · The Gougemoor High Roller · intro | “Care to bet on the first swing?” The High Roller pushes a purse into the circle of firelight. | A short wager that sets up the mechanic. “Circle of firelight” is a little ornate. |
| 68 | 3/10 | R7 · Stampede Alpha · victory | The Alpha bolts into the trees. You toss a rope up to the ledge. The hunters tie it off and help the wounded down one by one. By dusk, the whole party is on the trail home. | The rope rescue pays off the ledge and the Veteran’s gift. The last sentence is conventional but gives closure. |
| 69 | 3/10 | Hunt · Rhinar · victory | Rhinar’s club sticks fast in the trunk. You’re halfway down the trail before he wrenches it free. | The club getting stuck is plausible. Keep this version of the escape and vary the Tanner’s. |
| 70 | 3/10 | Scarborough’s Forward Camp | You pay 2 gold and drain the cup. | The payment is already on the button, but “drain the cup” gives the action a satisfying finish. |
| 71 | 3/10 | Bloodroot Ford | You find 3 gold in the abandoned pack. | Plain and easy to scan. The pack was already established. |
| 72 | 3/10 | Haldor Root Warren | You empty your pack onto the dry ground. Choose a card to leave behind. | Moving from pack to card is a visible game convention. The instruction is clear. |
| 73 | 3/10 | Wintergold in Bloom | Wintergold grows along the stream. You can crush all the petals into a poultice or save a few to ink a Sigil of Solace. | Flower ink is unusual, but it makes the two uses of the petals memorable. |
| 74 | 3/10 | Quartermaster · removal | “Leave it here. Someone on the next patrol will have a use for it.” | Sounds like someone used to finding a second use for discarded gear. Slightly long for a removal prompt. |
| 75 | 3/10 | Opening power | Take one power with you into the Savage Lands. | A direct instruction suited to a reward screen. |
| 76 | 3/10 | Hunt · Kayo, Berserker Runt · tip | Kayo’s biggest attacks can have their power halved or doubled. | Plain warning that gives the player the important range without getting in the way. |

## Keep

| Rank | Score | Scene | Current text | Review note |
|---:|---:|---|---|---|
| 77 | 2/10 | Map · round 4 | A cooking pot hangs over cold ashes. Somewhere beyond the tents, a crowd roars. | Cold ashes and a roaring crowd set up the contrast between the routes. |
| 78 | 2/10 | Map · round 6 | A lookout waves you over to the fire. “They’re on the ledge above the clearing. Every time we try to get them down, that beast charges.” | The lookout identifies the immediate danger in words someone trying a rescue might use. |
| 79 | 2/10 | R1 · Belcher · victory | Belcher coughs up a mouthful of mud and staggers back into the reeds. | The mouthful of mud neatly pays off the swollen cheeks. |
| 80 | 2/10 | R2 · The Hide Tanner · intro | “Mind the hides.” The Tanner tests the edge of a skinning knife against a thumbnail. | A dry warning and a practical gesture establish the Tanner quickly. |
| 81 | 2/10 | R3 · Avalanche Caller · intro | The hunters’ rope disappears under a slab of stone. A hammer strikes the rock overhead. Pebbles bounce off your boots. | The hammer and falling pebbles let the player infer the danger. |
| 82 | 2/10 | R4 · Hecklers at Dawn · intro | “Lost something?” A raider steps out of a tent. Another laughs behind you. | A taunt from the front and laughter from behind stage the ambush efficiently. |
| 83 | 2/10 | Hunt · Boneseer · victory | The shadow sinks back under your feet. The Boneseer pockets her bones. | Both images from the introduction resolve in reverse order. |
| 84 | 2/10 | R6 · The Bonebreaker Veteran · victory | The Veteran hands you a coil of rope. “They’ll need this up there.” | The rope tells us the Veteran cares about the hunters without a speech. |
| 85 | 2/10 | Hunt · Rhinar · intro | A bone club splinters the tree beside your head. Rhinar hauls it back for another swing. | The near miss establishes Rhinar’s strength immediately. |
| 86 | 2/10 | Hunt · Rhinar · threat | Rhinar’s Intimidate can temporarily banish cards from your hand before you can defend. | Clear warning with a specific consequence. |
| 87 | 2/10 | Bloodroot Ford | The pack holds nothing but wet leaves. | Wet leaves are a small, believable disappointment. |
| 88 | 2/10 | Haldor Root Warren | The roots arch over a dry hollow. There’s time to rest here or lighten your pack. | The hollow explains both choices without spelling out the menu. |
| 89 | 2/10 | Wintergold in Bloom | You crush the petals and rub the juice into your cuts. | Specific action that follows naturally from gathering flowers. |
| 90 | 2/10 | Quartermaster · shop | The quartermaster opens a dented chest. “Take a look. If you need stitches, the healer’s in the next tent.” | The dented chest and directions to the healer sound practical and lived-in. |
| 91 | 1/10 | R2 · Scarbit Pair · intro | One scarbit backs away, teeth bared. Behind you, its partner snaps a twig. | One snapped twig changes how you read the first animal’s retreat. |
| 92 | 1/10 | R4 · Strix at the Kill · intro | A strix pulls a strip of meat from the carcass. At the sound of your footsteps, every head in the flock turns. | One feeding bird becomes a whole flock in a single beat. |
| 93 | 1/10 | R4 · The Showboating Guardian · intro | The Guardian climbs onto the rail and cups a hand to one ear. The crowd knows its cue. | “The crowd knows its cue” tells us exactly what kind of fighter this is. |
| 94 | 1/10 | Hunt · Boneseer · intro | The Boneseer rolls three bones on a flat stone. A second shadow rises out of yours. | A second shadow emerging from yours is eerie and easy to picture. |
| 95 | 1/10 | Hunt · Kayo, Berserker Runt · intro | Kayo draws a line in the ash with one claw. “Go on. Step over it.” | The line in the ash makes the challenge physical. The dare sounds spontaneous. |
| 96 | 1/10 | Hunt · Kayo, Berserker Runt · victory | Kayo laughs and scuffs out the line with his heel. | Scuffing out the line resolves the dare without explaining the joke. |
| 97 | 1/10 | Hunt · Suraj the Oracle · intro | “Duck,” says Suraj. A spark jumps from his fingertips. | A one-word warning sets up the whole exchange. |
| 98 | 1/10 | Hunt · Suraj the Oracle · victory | Suraj rubs a singed eyebrow. “I should have ducked, too.” | The singed eyebrow and the Oracle’s failed prediction make a clean punchline. |
