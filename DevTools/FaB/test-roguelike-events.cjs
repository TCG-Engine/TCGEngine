// Run from the repository root with node --test DevTools/FaB/test-roguelike-events.cjs.
const assert = require('node:assert/strict');
const {execFileSync} = require('node:child_process');
const {readFileSync} = require('node:fs');
const {test} = require('node:test');
const {runInNewContext} = require('node:vm');

function loadCatalog(packEnabled) {
    return execFileSync('php', ['-r',
        "require 'FaBSim/GeneratedCode/GeneratedCardDictionaries.php'; require 'FaBSim/Roguelike/Content.php'; echo json_encode(FaBRoguelikeClientContent(), JSON_THROW_ON_ERROR);"],
    {encoding: 'utf8', env: {...process.env, FAB_ROGUELIKE_CONTENT_PACK_1: packEnabled ? '1' : '0'}});
}
const catalog = loadCatalog(true);
const content = JSON.parse(catalog);
const eventScript = readFileSync('FaBSim/Roguelike/Events.js', 'utf8');
const browser = {};
runInNewContext(eventScript, {window: browser});
const createEvents = browser.createFaBRoguelikeEvents;

function starter() {
    return {hero: 'fai', background: 'travelling_duo', health: 12, gold: 14, rerolls: 2,
        majesticChance: 1, deck: ['head_jab_red', 'leg_tap_blue', 'snatch_red', 'snatch_red', 'blaze_headlong_red'],
        gear: [], inventory: [], powers: [], cleansed: false};
}

test('opening offers and rerolls can include Bloodstone and exclude Rare, Majestic and Cypher', () => {
    let bloodstoneOffered = false;
    for (const die of [0, .2, .6, .95, .999]) {
        const events = createEvents(content, () => die);
        const run = starter();
        const opening = events.openingOffer(run);
        for (const frame of [opening, events.offer(run, opening.reroll)]) {
            assert.equal(frame.stock.length, 3);
            for (const id of frame.stock) {
                assert.equal(content.legacy.powers[id].rarity, 'Common');
                assert.notEqual(id, 'rogue604');
                if (id === 'rogue611') bloodstoneOffered = true;
            }
        }
    }
    assert(bloodstoneOffered);
    const events = createEvents(content, () => 0);
    const run = starter();
    const offer = {slots: Array(20).fill('Power'), rarity: 'Common'};
    const stock = events.offer(run, offer).stock;
    assert(stock.includes('rogue604') && stock.includes('rogue611'));
    run.powers = ['rogue604', 'rogue616'];
    const remaining = events.offer(run, offer).stock;
    assert(!remaining.includes('rogue604') && !remaining.includes('rogue611'));
});

test('pitch changes replace one copy and dice outcomes describe the actual wager', () => {
    const events = createEvents(content, () => 0);
    const run = {...starter(), gold: 2};
    const gambler = events.actions(run, {id: 229})[0][1]();
    assert.equal(gambler.gold, 0);
    assert.equal(gambler.rerolls, 2);
    assert.match(gambler.feedback.text, /2 gold.*0 rerolls/);
    const select = events.actions(run, {id: 234}).find(([label]) => label.includes('pitch color'))[1]().steps[0];
    assert(select.stock.includes('snatch_red'));
    assert(select.stock.every(id => content.pitchVariants[id].length));
    const colors = events.pitchColorOffer('snatch_red');
    assert(colors.stock.includes('snatch_blue'));
    const updated = events.choose(run, colors, 'snatch_blue');
    assert.equal(updated.deck.length, run.deck.length);
    assert.equal(updated.deck.filter(id => id === 'snatch_red').length, 1);
    assert.equal(updated.deck.filter(id => id === 'snatch_blue').length, 1);
    assert.equal(events.choose(run, colors, 'leg_tap_blue').deck.join(','), run.deck.join(','));
});

test('all legacy event actions produce known cards and follow-up events', () => {
    let checked = 0;
    for (const die of [0.01, 0.51, 0.95]) {
        const events = createEvents(content, () => die);
        for (const rawId of Object.keys(content.legacy.events)) {
            const id = Number(rawId);
            for (const [label, effect, available = true] of events.actions(starter(), {id})) {
                if (!available) continue;
                const result = effect();
                const steps = result.steps || [];
                if (result.market) steps.push({kind: 'cards', stock: result.market.stock});
                for (const step of steps) {
                    if (step.kind === 'event') assert(content.legacy.events[step.id]);
                    else {
                        assert(step.stock.length, `${id} ${label} yielded an empty pool`);
                        for (const card of step.stock) assert(content.cardNames[card], `${id} ${label} yielded unknown ${card}`);
                    }
                }
                ++checked;
            }
        }
    }
    assert(checked > 200);
});

test('Savage Lands travel choices change life, gold, decks, and the next fight', () => {
    const {regionalEvents} = createEvents(content, () => .5);
    const run = starter();
    const choices = id => regionalEvents[id].choices(run);
    assert.equal(choices('forward_camp')[0][1]().gold, 12);
    assert.equal(choices('forward_camp')[0][1]().health, 17);
    assert.equal(choices('forward_camp')[1][1]().scouted, true);
    assert.equal(choices('forward_camp')[1][1]().feedback.scouting, true);
    assert.equal(choices('bloodroot_ford')[0][1]().washedScent, true);
    const foundGold = choices('bloodroot_ford')[1][1]();
    assert.equal(foundGold.gold, 17);
    assert.equal(foundGold.feedback.art, 'gold');
    const emptyFord = createEvents(content, () => 0).regionalEvents.bloodroot_ford;
    const emptyPack = emptyFord.choices(run)[1][1]();
    assert.equal(emptyPack.gold, undefined);
    assert.equal(emptyPack.feedback.art, null);
    assert.equal(choices('haldor_warren')[0][1]().health, 16);
    assert.equal(choices('haldor_warren')[1][1]().steps[0].mode, 'remove');
    assert.equal(choices('wintergold')[0][1]().health, 18);
    const poultice = choices('wintergold')[1][1]();
    assert.equal(poultice.health, 14);
    assert.equal(poultice.deck.at(-1), 'sigil_of_solace_red');
    assert.match(poultice.feedback.text, /recover 2 life/);
    assert.equal(choices('boneyard_tribute')[0][1]().health, 15);
    const [tribute, blessing] = choices('boneyard_tribute')[1][1]().steps;
    assert.equal(tribute.mode, 'remove');
    assert.equal(tribute.mandatory, true);
    assert.equal(blessing.stock.length, 3);
    assert.ok(blessing.stock.every(id => content.legacy.powers[id].rarity === 'Rare'));
    const [safeRoute, shortcut] = choices('trapped_pathway');
    assert.equal(safeRoute[1]().health, undefined);
    assert.equal(safeRoute[1]().gold, undefined);
    assert.equal(shortcut[1]().health, run.health - 3);
    assert.equal(shortcut[1]().gold, run.gold + 5);
    assert.equal(regionalEvents.trapped_pathway.choices({...run, health: 3})[1][2], false);
});

test('original shops, rarities, and deck-changing events', () => {
    const events = createEvents(content, () => 0.5);
    const run = starter();
    const stock = events.market(run, 8).stock;
    assert.equal(stock.length, 8);
    assert.equal(stock.filter(card => content.gearSlots[card]).length, 2);
    assert.equal(stock.filter(card => content.legacy.powers[card]).length, 1);
    assert.equal(events.market(run, 211).stock.length, 6);
    assert.equal(events.market(run, 213).stock.length, 4);
    const [shatter] = events.actions(run, {id: 232}).filter(([label]) => label.startsWith('Shatter'));
    const reset = shatter[1]();
    assert.equal(reset.deck.length, 0);
    assert.equal(reset.steps.length, 4);
    for (const frame of reset.steps) assert.equal(frame.reroll.rarity, 'Majestic');
    assert.equal(events.choose(run, {mode: 'removeAll'}, 'snatch_red').deck.length, 3);
    assert.equal(events.choose(run, {mode: 'duplicate'}, 'snatch_red').deck.length, 7);
    assert.equal(events.take(run, 'rogue802').powers[0], 'rogue802');
    assert.equal(events.take(run, 'ironrot_helm').inventory[0], 'ironrot_helm');
    assert.equal(events.crossroads({...run, cleansed: true}).ids[0], 238);
});

test("Kano's backgrounds receive Wizard rewards and event choices", () => {
    const hero = content.heroes.kano;
    assert.equal(hero.startHealth, 15);
    const wizardCards = new Set(content.legacy.pools.Class.filter(row => row.includes('Kano')).map(([card]) => card));
    for (const [background, loadout] of Object.entries(hero.backgrounds)) {
        const run = {...starter(), hero: 'kano', background, deck: [...hero.core, ...loadout.cards]};
        for (const die of [0, 0.5, 0.99]) {
            const events = createEvents(content, () => die);
            const reward = events.offer(run, {slots: events.rewardSlots});
            assert.equal(reward.stock.length, 4);
            assert(reward.stock.slice(0, 3).every(card => wizardCards.has(card)), background);
            const stock = events.market(run, 8).stock;
            assert.equal(stock.length, 8);
            assert(stock.slice(0, 3).every(card => wizardCards.has(card)), background);

            const [ownFace, otherFace] = events.actions(run, {id: 216});
            assert(ownFace[1]().steps.every(step => step.stock[0] === 'blazing_aether_red'));
            assert(otherFace[1]().steps.every(step => content.cardNames[step.stock[0]]));
            const [salvage] = events.actions(run, {id: 233});
            const weapons = salvage[1]().steps.map(step => step.stock[0]);
            assert(weapons.includes(loadout.gear[0]));
            assert(weapons.every(card => content.gearSlots[card] === 'Two hands'));
        }
    }
    const events = createEvents(content, () => 0.99);
    const equipment = {slots: ['Equipment:Legendary:Legs']};
    assert(events.offer({...starter(), hero: 'kano', background: 'tide_seer'}, equipment).stock.includes('storm_striders'));
    assert(!events.offer(starter(), equipment).stock.includes('storm_striders'));
});

test("Dash's backgrounds receive Mechanologist rewards and event choices", () => {
    const hero = content.heroes.dash;
    assert.equal(hero.startHealth, 20);
    const mechCards = new Set(content.legacy.pools.Class.filter(row => row.includes('Dash')).map(([card]) => card));
    for (const [background, loadout] of Object.entries(hero.backgrounds)) {
        const run = {...starter(), hero: 'dash', background, deck: [...hero.core, ...loadout.cards]};
        assert.equal(run.deck.length, 13);
        for (const die of [0, 0.5, 0.99]) {
            const events = createEvents(content, () => die);
            const reward = events.offer(run, {slots: events.rewardSlots});
            assert.equal(reward.stock.length, 4);
            assert(reward.stock.slice(0, 3).every(card => mechCards.has(card)), background);
            const stock = events.market(run, 8).stock;
            assert.equal(stock.length, 8);
            assert(stock.slice(0, 3).every(card => mechCards.has(card)), background);
            const [ownFace] = events.actions(run, {id: 216});
            assert.deepEqual(Array.from(ownFace[1]().steps, step => step.stock[0]), ['spark_of_genius_yellow', 'spark_of_genius_yellow']);
            const [salvage] = events.actions(run, {id: 233});
            assert(salvage[1]().steps.some(step => step.stock.includes(loadout.gear[0])));
        }
    }
});

test('Content Pack 1 disabled excludes its heroes and their reward and event entries', () => {
    const base = JSON.parse(loadCatalog(false));
    assert(!base.heroes.kano);
    assert(!base.legacy.backgroundTags.aether_apprentice);
    assert(!base.legacy.special.specialization.kano);
    assert(!base.legacy.special.weapon.kano);
    assert(!base.legacy.pools.Class.some(row => row.includes('Kano')));
    assert(!base.legacy.pools.Equipment.some(row => row.includes('Kano')));
    assert(!base.cardNames.blazing_aether_red);
    assert(!base.gearSlots.storm_striders);
    assert(!base.heroes.dash);
    assert(!base.legacy.backgroundTags.workshop_tinkerer);
    assert(!base.legacy.special.specialization.dash);
    assert(!base.legacy.special.weapon.dash);
    assert(!base.legacy.pools.Class.some(row => row.includes('Dash')));
    assert(!base.legacy.pools.Equipment.some(row => row.includes('Dash')));
    assert(!base.cardNames.spark_of_genius_yellow);
    assert(!base.gearSlots.teklo_foundry_heart);
});

test('converts a browser save from the combat-only port', async () => {
    const old = {id: 'a'.repeat(32), hero: 'fai', background: 'travelling_duo', gold: 7, round: 1, health: 12,
        route: content.rounds.map(Object.keys), battle: null, result: '', market: null, offers: ['leg_tap_blue', 'skip'],
        rewards: ['snatch_red'], removed: ['head_jab_blue'], purchases: [], rerolls: 2};
    const storage = new Map([['FaBSim:roguelike:v1', JSON.stringify(old)]]);
    class Node {
        constructor(tag) {
            this.tag = tag;
            this.children = [];
            this.events = {};
            this.attributes = new Map();
            this.dataset = {};
            this.style = {};
            this.classList = new Set();
            this.classList.remove = this.classList.delete;
            this.classList.contains = this.classList.has;
        }
        append(...children) { this.children.push(...children); }
        setAttribute(name, value) { this.attributes.set(name, value); }
        replaceChildren(...children) { this.textContent = ''; this.children = children; }
        addEventListener(type, listener) { this.events[type] = listener; }
        querySelectorAll(tag) {
            return this.children.flatMap(child => [...(child.tag === tag ? [child] : []), ...(child.querySelectorAll?.(tag) ?? [])]);
        }
    }
    const events = {};
    const view = new Node('div');
    const status = new Node('p');
    runInNewContext(readFileSync('FaBSim/Roguelike/Run.js', 'utf8'), {
        window: {...browser, addEventListener: (type, listener) => { events[type] = listener; }},
        document: {getElementById: id => ({'fab-run-content': {textContent: catalog}, 'fab-run-view': view, 'fab-run-status': status})[id],
            createElement: tag => new Node(tag)},
        localStorage: {getItem: key => storage.get(key) ?? null, setItem: (key, value) => storage.set(key, value)},
    });
    await events.pageshow();
    assert.equal(status.textContent, undefined);
    await view.querySelectorAll('button').find(node => node.textContent === 'Skip').events.click();
    const converted = JSON.parse(storage.get('FaBSim:roguelike:v1'));
    assert.equal(converted.round, 2);
    assert.equal(converted.deck.includes('head_jab_blue'), false);
    assert(converted.deck.includes('snatch_red'));
    assert.equal(converted.travel[0].kind, 'crossroads');
});
