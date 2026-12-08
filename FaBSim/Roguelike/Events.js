(() => {
    'use strict';

    window.createFaBRoguelikeEvents = function (content, random = Math.random) {
        const legacy = content.legacy;
        const roll = (min, max) => min + Math.floor(random() * (max - min + 1));
        const pick = (items, count) => {
            const pool = [...items];
            return Array.from({length: Math.min(count, pool.length)}, () => pool.splice(roll(0, pool.length - 1), 1)[0]);
        };
        const event = (id, details = {}) => ({kind: 'event', id, ...details});
        const selection = (mode, stock, reroll = null) => ({kind: 'cards', mode, stock: [...new Set(stock)], reroll});
        const add = (items) => items.map(id => selection('add', [id]));
        const heal = (run, amount, cap = 99) => Math.max(run.health, Math.min(run.health + amount, cap));
        const hurt = (run, amount) => Math.max(1, run.health - amount);
        const leave = ['Leave', () => ({})];
        const rewardSlots = ['Class', 'Class', 'Talent', 'Generic'];
        const shopSlots = ['Class', 'Class', 'Talent', 'Equipment:Common', 'Equipment', 'Generic', 'Generic', 'Power'];
        const openingQuery = {slots: ['Power', 'Power', 'Power'], rarity: 'Common', opening: true};
        const canCollect = (run, id) => {
            if (id === 'rogue604') return !run.powers.includes(id);
            if (id === 'rogue611') return !run.powers.some(power => /^rogue61[1-6]$/.test(power));
            return true;
        };

        function cardPool(run, type, rarity, slot, any) {
            const tag = run.allWeapons ? 'AllWeps' : legacy.backgroundTags[run.background];
            if (type === 'Talent' && !any && !['fai', 'lexi'].includes(run.hero)) type = 'Class';
            if (type === 'Power') {
                return Object.entries(legacy.powers).filter(([, row]) => row.offered && (!rarity || row.rarity === rarity)).map(([id]) => id);
            }
            return legacy.pools[type].filter(([, ...tags]) => {
                if (rarity && !tags.includes(rarity)) return false;
                if (type === 'Equipment') return (!slot || tags.includes(slot)) && (any || tags.includes('Generic') || tags.some(item => item.toLowerCase() === run.hero));
                return any || type === 'Generic' || tags.includes(tag);
            }).map(([id]) => id);
        }

        function sample(run, slots, rarity = '', any = false, opening = false) {
            const stock = [];
            let chance = run.majesticChance;
            for (const entry of slots) {
                const [type, specified, slot] = entry.split(':');
                let tier = specified || rarity;
                if (!tier && type !== 'Equipment') {
                    const die = roll(1, 100);
                    if (type === 'Power') tier = die >= 95 ? 'Majestic' : die >= 75 ? 'Rare' : 'Common';
                    else if (die <= chance) { tier = 'Majestic'; chance = 1; }
                    else if (die >= 75) { tier = 'Rare'; chance += 3; }
                    else { tier = 'Common'; chance += 1; }
                }
                const exclude = id => content.cardNames[id] && !stock.includes(id)
                    && (!opening || id !== 'rogue604')
                    && canCollect(run, id);
                const candidates = cardPool(run, type, tier, slot, any).filter(exclude);
                const fallback = candidates.length || opening ? candidates : cardPool(run, type, '', slot, any).filter(exclude);
                if (fallback.length) stock.push(pick(fallback, 1)[0]);
            }
            run.majesticChance = chance;
            return stock;
        }

        function offer(run, query) {
            if (query.mode) return selection(query.mode, pick([...new Set(run.deck)], query.all ? run.deck.length : 4), query);
            return selection('add', sample(run, query.slots, query.rarity, query.any, query.opening), query.reroll === false ? null : query);
        }

        function openingOffer(run) {
            return {...offer(run, openingQuery), mandatory: true, openingReward: true};
        }

        const handSlots = ['Hand', 'Off-Hand', 'Two hands'];

        function equipGear(gear, card, replace = true) {
            const slot = content.gearSlots[card];
            if (!slot) return gear;
            let next;
            if (slot === 'Two hands') {
                next = gear.filter(id => !handSlots.includes(content.gearSlots[id]));
            } else if (handSlots.includes(slot)) {
                next = gear.filter(id => content.gearSlots[id] !== 'Two hands'
                    && (slot !== 'Off-Hand' || content.gearSlots[id] !== 'Off-Hand'));
                const held = next.filter(id => handSlots.includes(content.gearSlots[id]));
                if (held.length >= 2) next.splice(next.lastIndexOf(held.at(-1)), 1);
            } else {
                next = gear.filter(id => content.gearSlots[id] !== slot);
            }
            return replace || next.length === gear.length ? [...next, card] : gear;
        }

        function take(run, card) {
            if (!canCollect(run, card)) return run;
            if (legacy.powers[card]) return {...run, powers: [...run.powers, card]};
            if (content.gearSlots[card]) {
                return {...run, inventory: [...run.inventory, card],
                    gear: run.battle ? run.gear : equipGear(run.gear, card, false)};
            }
            return {...run, deck: [...run.deck, card]};
        }

        function choose(run, frame, card) {
            if (card === 'skip' || frame.mode === 'pitchCard') return run;
            if (frame.mode === 'add') return take(run, card);
            if (frame.mode === 'duplicate') return {...run, deck: [...run.deck, card, card]};
            if (frame.mode === 'copy') return {...run, deck: [...run.deck, card]};
            const deck = [...run.deck];
            if (frame.mode === 'pitchColor') {
                const index = deck.indexOf(frame.original);
                if (index >= 0 && content.pitchVariants?.[frame.original]?.includes(card)) deck[index] = card;
                return {...run, deck};
            }
            if (frame.mode === 'removeAll') return {...run, deck: deck.filter(id => id !== card)};
            const index = deck.indexOf(card);
            if (index >= 0) deck.splice(index, 1);
            return {...run, deck};
        }

        function crossroads(run) {
            const die = roll(1, 100);
            const ids = pick(legacy.eventTiers[die > 90 ? 2 : die > 70 ? 1 : 0], 2);
            if (run.cleansed) ids.unshift(238);
            return {kind: 'crossroads', ids};
        }

        function market(run, id) {
            const slots = {211: Array(6).fill('Equipment'), 213: Array(4).fill('Power')}[id] || shopSlots;
            return {id, stock: sample(run, slots), removing: false};
        }

        function price(id, card) {
            const base = content.prices[card];
            return id === 211 ? base / 2 : base - ({213: 2, 230: 1}[id] || 0);
        }

        const outcome = (text, changes = {}, art) => ({...changes, feedback: {text, art}});
        const recover = (run, amount, intro, changes = {}) => {
            const health = heal(run, amount);
            const recovered = health - run.health;
            return outcome(`${intro} ${recovered ? `You recover ${recovered} life.` : 'Your life is already full.'}`, {...changes, health});
        };
        const regionalEvents = {
            forward_camp: {
                name: 'Scarborough’s Forward Camp',
                art: 'seek_horizon_red',
                text: 'A field medic tends the expedition’s wounded. Scarborough has left his notes beside a trail map.',
                scoutingResult: 'Scarborough’s notes reveal what to expect on the trails',
                choices: run => [
                    ['Pay 2 gold to recover 5 life', () => recover(run, 5, 'The field medic dresses your wounds for 2 gold.', {gold: run.gold - 2}), run.gold >= 2],
                    ['Study the expedition notes', () => ({scouted: true, feedback: {scouting: true}})]
                ]
            },
            bloodroot_ford: {
                name: 'Bloodroot Ford',
                art: 'barraging_brawnhide_red',
                text: 'The water will wash your scent away. On the dry bank, a dropped pack lies among the tracks.',
                choices: run => [
                    ['Wade across and wash away your scent', () => outcome('The current washes away your scent. If you fight the Brawnhide, its first attack has 2 less power.', {washedScent: true})],
                    ['Search for supplies on the dry bank', () => roll(1, 3) === 1
                        ? outcome('The pack is empty. You leave the bank without any supplies.', {}, null)
                        : outcome('You find 3 gold in the abandoned pack.', {gold: run.gold + 3}, 'gold')]
                ]
            },
            haldor_warren: {
                name: 'Haldor Root Warren',
                art: 'evergreen_red',
                text: 'The high roots leave a sheltered hollow large enough to sleep in or sort your pack.',
                choices: run => [
                    ['Rest and recover 4 life', () => recover(run, 4, 'You rest in the shelter of the roots.')],
                    ['Remove a card from your deck', () => outcome('You make room in your pack. Choose a card to leave behind.',
                        {steps: [offer(run, {mode: 'remove', all: true})]}), run.deck.length > 1]
                ]
            },
            wintergold: {
                name: 'Wintergold in Bloom',
                art: 'spring_tidings_yellow',
                text: 'A rare blue flower catches the light. Its petals wilt as soon as they leave the stem.',
                choices: run => [
                    ['Use the flower to recover 6 life', () => recover(run, 6, 'You use the Wintergold before it wilts.')],
                    ['Recover 2 life and pack a Sigil of Solace', () => recover(run, 2, 'You add a Sigil of Solace to your deck.',
                        {deck: [...run.deck, 'sigil_of_solace_red']})]
                ]
            },
            hunters_supply: {
                name: 'The Hunters’ Supply Cache',
                art: 'seek_horizon_red',
                text: 'A camp quartermaster has spare cards and equipment to trade before the last push.',
                choices: run => [
                    ['Browse the supplies', () => ({market: market(run, 8)})],
                    ['Change a card’s pitch color', () => ({steps: [pitchCardOffer(run)]}), pitchCards(run).length > 0]
                ]
            },
            trapped_pathway: {
                name: 'Trapped Pathway',
                art: 'pitfall_trap_yellow',
                text: 'A tripwire crosses the shortcut. You can see a purse hanging just beyond it.',
                choices: run => [
                    ['Take the long way around', () => outcome('You skirt the tripwire and reach the clearing safely.', {}, null)],
                    ['Cross the tripwire for 5 gold (lose 3 life)', () => outcome(
                        'The trap snaps shut behind you. You lose 3 life and recover 5 gold from the purse.',
                        {health: hurt(run, 3), gold: run.gold + 5}, 'gold'), run.health > 3]
                ]
            },
            boneyard_tribute: {
                name: 'The Boneyard Tribute',
                art: 'visit_the_boneyard_blue',
                text: 'Chief Ruk’utan watches from the ribs of a fallen beast. His shaman asks for a tribute before you cross the clearing.',
                choices: run => [
                    ['Pay 2 gold for safe passage and recover 3 life', () => recover(run, 3, 'The shaman accepts 2 gold and gives you a place to rest.', {gold: run.gold - 2}), run.gold >= 2],
                    ['Offer a card for a blessing', () => outcome('Choose a card to give up. In return, the shaman will offer you a rare power.', {steps: [
                        {...offer(run, {mode: 'remove', all: true}), reroll: null, mandatory: true},
                        offer(run, {slots: ['Power', 'Power', 'Power'], rarity: 'Rare'})
                    ]}), run.deck.length > 1]
                ]
            }
        };

        const pitchCards = run => [...new Set(run.deck)].filter(id => content.pitchVariants?.[id]?.length);
        const pitchCardOffer = run => selection('pitchCard', pitchCards(run));
        const pitchColorOffer = card => ({...selection('pitchColor', content.pitchVariants[card]), original: card});

        function actions(run, frame) {
            const {id, level = 0} = frame;
            const reward = (rarity = '', any = false) => offer(run, {slots: rewardSlots, rarity, any});
            const power = (rarity = '', count = 3) => offer(run, {slots: Array(count).fill('Power'), rarity});
            const equipment = (rarity = '', slot = '') => offer(run, {slots: [`Equipment:${rarity}:${slot}`], reroll: !slot});
            const remove = (all = false, every = false, mandatory = false) =>
                ({...offer(run, {mode: all ? 'removeAll' : 'remove', all: every}), mandatory});
            const copy = (mode = 'copy') => offer(run, {mode});
            const grant = (...steps) => ({steps});
            const after = (changes, ...steps) => ({...changes, steps});
            if (id >= 217 && id <= 228) {
                const ornate = id >= 223;
                const color = (id - 217) % 6;
                return [['Open the chest', () => {
                    if (color === 0) return {gold: run.gold + (ornate ? roll(14, 20) : roll(4, 10))};
                    if (color === 1) return ornate ? grant(equipment('Legendary')) : grant(equipment(), equipment());
                    if (color === 5) return grant(power(ornate ? 'Majestic' : 'Common', ornate ? 2 : 3));
                    const type = ['Class', 'Talent', 'Generic'][color - 2];
                    return grant(offer(run, {slots: Array(ornate ? 3 : 4).fill(type), rarity: ornate ? 'Majestic' : ''}));
                }], leave];
            }
            switch (id) {
                case 7: return [['Rest', () => ({health: heal(run, 10, 20)})], ['Reflect', () => grant(remove(false, true))], leave];
                case 8: case 211: case 213: case 230: return [['Browse the wares', () => ({market: market(run, id)})], leave];
                case 10: return [['Search the treasure', () => grant(power())]];
                case 201: return [['Loot the battlefield', () => after({gold: run.gold + 1}, ...add(['ironrot_helm']))],
                    ['Pay respects', () => after({health: heal(run, 2)}, ...add(['remembrance_yellow']))]];
                case 202: return [['Search', () => grant(reward(), reward())], leave];
                case 203: return [['Enter the stream', () => ({health: roll(1, 10) <= 3 ? hurt(run, 3) : heal(run, 5, 20)})], leave];
                case 204: return [['Forge equipment', () => grant(...['Legs', 'Arms', 'Chest', 'Head'].map(slot => equipment('Common', slot)))],
                    ['Commission legendary equipment', () => grant(equipment('Legendary'))], leave];
                case 205:
                    if (level) {
                        const blessing = ['Common', 'Rare', 'Majestic'][level - 1];
                        return [[`Receive a ${blessing.toLowerCase()} blessing`, () => grant(reward(blessing))],
                            ...(level < 3 && run.deck.length ? [['Make another offering', () => grant(remove(false, false, true), event(205, {level: level + 1}))]] : [])];
                    }
                    return [['Make an offering', () => grant(remove(false, false, true), event(205, {level: 1})), run.deck.length > 0],
                        ['Quietly pray', () => ({health: heal(run, 7)})], leave];
                case 206: return [['Offer 1 life', () => after({health: hurt(run, 1)}, roll(1, 4) === 3 ? power() : event(206)), run.health > 1], leave];
                case 208: return [['Trade 1 gold for the stone', () => after({gold: run.gold - 1}, ...add(pick(legacy.special.gem, 1))), run.gold >= 1], leave];
                case 210: return [['Leave the gold behind', () => ({gold: 0})],
                    ['Retrieve your coins', () => ({gold: run.gold + 4, health: hurt(run, 4)}), run.health >= 5]];
                case 212: return [['Show the master a card', () => grant(copy('duplicate'))], leave];
                case 214: return [['Tell your story', () => grant(remove())], ['Hear his story', () => grant(reward())],
                    ['Sit peacefully', () => grant(remove(), reward())], leave];
                case 215: return [['Spar briefly', () => grant(copy())], ['Spar until nightfall', () => after({health: hurt(run, 4)}, copy(), copy()), run.health >= 5], leave];
                case 216: {
                    const [own, ...others] = legacy.special.specialization[run.hero];
                    return [['Your face', () => grant(...add([own, own]))], ['The face of another', () => {
                        const [card] = pick(others, 1);
                        return grant(...add([card, card]));
                    }]];
                }
                case 229: return [['Join the dice game', () => {
                    const wager = Math.min(run.gold, roll(4, 8));
                    const won = roll(0, 3);
                    return outcome(`You wager ${wager} gold and win ${won} ${won === 1 ? 'reroll' : 'rerolls'}.`,
                        {gold: run.gold - wager, rerolls: run.rerolls + won});
                }], leave];
                case 231: return [['Make an offering', () => grant(remove(true, false, true))]];
                case 232: return [['Stare into the mirror', () => ({deck: [...run.deck, ...run.deck]})],
                    ['Shatter the mirror and replace your deck', () => after({deck: []}, ...Array.from({length: 4}, () => reward('Majestic')))], leave];
                case 233: return [['Salvage the weapons', () => after({allWeapons: run.hero === 'dorinthea'}, ...add(legacy.special.weapon[run.hero]))],
                    ['Lay the dead to rest', () => grant(...add(['sigil_of_solace_red']))]];
                case 234: return [['Search the library', () => grant(reward('', true), reward('', true))], ['Donate a card', () => grant(remove())],
                    ['Change a card’s pitch color', () => grant(pitchCardOffer(run)), pitchCards(run).length > 0], leave];
                case 235: return [['Take a bite', () => after({health: hurt(run, level + 1)}, remove(), event(235, {level: level + 1})), run.health > level + 1],
                    ['Save some for later', () => grant(...add(['mutated_mass_blue', 'mutated_mass_blue'])), level === 0], leave];
                case 236: return [['Rest by the sigil', () => ({rerolls: 20})], ['Take the sigil', () => grant(...add(Array(3).fill('sigil_of_solace_red')))]];
                case 237: return [['Cleanse yourself', () => ({cleansed: true})], leave];
                case 238: return [['Let the waters wash over you', () => grant(power('Rare'))], leave];
                default: return [leave];
            }
        }

        return {pick, offer, openingOffer, take, canCollect, equipGear, choose, crossroads, market, price, actions, event, rewardSlots, regionalEvents, pitchColorOffer};
    };
})();
