// Run from the repository root with node --test DevTools/FaB/test-roguelike-events.cjs.
const assert = require('node:assert/strict');
const {execFileSync} = require('node:child_process');
const {readFileSync} = require('node:fs');
const {test} = require('node:test');
const {runInNewContext} = require('node:vm');

const catalog = execFileSync('php', ['-r',
    "require 'FaBSim/GeneratedCode/GeneratedCardDictionaries.php'; require 'FaBSim/Roguelike/Content.php'; echo json_encode(FaBRoguelikeClientContent(), JSON_THROW_ON_ERROR);"],
{encoding: 'utf8'});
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
        }
        append(...children) { this.children.push(...children); }
        setAttribute(name, value) { this.attributes.set(name, value); }
        replaceChildren(...children) { this.textContent = ''; this.children = children; }
        addEventListener(type, listener) { this.events[type] = listener; }
        querySelectorAll(tag) {
            return this.children.flatMap(child => [...(child.tag === tag ? [child] : []), ...child.querySelectorAll(tag)]);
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
