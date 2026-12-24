// Run from the repository root with node --test DevTools/FaB/test-roguelike-events.cjs.
const assert = require('node:assert/strict');
const {execFileSync} = require('node:child_process');
const {readFileSync} = require('node:fs');
const {test} = require('node:test');
const {runInNewContext} = require('node:vm');

function loadCatalog(packEnabled) {
    const env = {...process.env};
    if (packEnabled === undefined) delete env.FAB_ROGUELIKE_CONTENT_PACK_1;
    else env.FAB_ROGUELIKE_CONTENT_PACK_1 = packEnabled ? '1' : '0';
    return execFileSync('php', ['-r',
        "require 'FaBSim/GeneratedCode/GeneratedCardDictionaries.php'; require 'FaBSim/Roguelike/Content.php'; echo json_encode(FaBRoguelikeClientContent(), JSON_THROW_ON_ERROR);"],
    {encoding: 'utf8', env});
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
    assert.match(choices('forward_camp')[0][3], /above your starting total/);
    assert.equal(choices('forward_camp')[1][1]().scouted, true);
    assert.equal(choices('forward_camp')[1][1]().rerolls, run.rerolls + 1);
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
    const larger = {...run, deck: [...run.deck, 'zap_red', 'nimby_red', 'scar_for_a_scar_red']};
    const sacrifice = regionalEvents.boneyard_tribute.choices(larger)[1][1]().steps[0];
    assert.equal(sacrifice.stock.length, 4);
    assert.equal(sacrifice.reroll, null);
    const tune = choices('hunters_supply')[1][1]();
    assert.equal(tune.health, run.health + 3);
    assert.equal(tune.steps[0].mode, 'pitchCard');
    assert.equal(blessing.stock.length, 3);
    assert.ok(blessing.stock.every(id => content.legacy.powers[id].rarity === 'Rare'));
    const [safeRoute, shortcut] = choices('trapped_pathway');
    assert.equal(safeRoute[1]().health, undefined);
    assert.equal(safeRoute[1]().gold, undefined);
    assert.equal(shortcut[1]().health, run.health - 3);
    assert.equal(shortcut[1]().gold, run.gold + 5);
    assert.equal(shortcut[1]().steps[0].mode, 'pitchCard');
    assert.match(shortcut[3], /pitch color/);
    const noPitch = regionalEvents.trapped_pathway.choices({...run, deck: []})[1];
    assert.equal(noPitch[3], '');
    assert.equal(noPitch[1]().steps.length, 0);
    assert.equal(regionalEvents.trapped_pathway.choices({...run, health: 3})[1][2], false);
});

test('Savage trail recovery covers both routes, excludes hunts and caps at starting life', () => {
    const events = createEvents(content, () => 0.3);
    const act = content.world.regions.savage_lands.act;
    for (const [hero, {startHealth}] of Object.entries(content.heroes)) {
        for (const [round, encounters] of act.rounds.entries()) {
            const run = {hero, round, act: 'savage_lands', campaign: 'savage_lands'};
            const amount = [0, 0, 0, 4, 6, 4, 0][round];
            for (const id of Object.keys(encounters)) {
                assert.equal(events.trailRecovery(run, 1, id), amount);
                assert.equal(events.trailRecovery(run, startHealth - 1, id), Math.min(1, amount));
                assert.equal(events.trailRecovery(run, startHealth + 1, id), 0);
                assert.equal(events.trailRecovery({...run, campaign: undefined}, 1, id), 0);
            }
            for (const id of Object.keys(act.detours[round] ?? {})) {
                assert.equal(events.trailRecovery(run, 1, id), 0);
            }
        }
    }
});

test('Savage expedition supplies work with every background and only heal after round one', () => {
    const events = createEvents(content, () => 0.3);
    for (const [hero, starter] of Object.entries(content.heroes)) {
        const expanded = ['dash', 'lexi'].includes(hero);
        const supplied = expanded || hero === 'kano';
        for (const [background, build] of Object.entries(starter.backgrounds)) {
            const base = events.starterLoadout(hero, background, 'solana_frontier');
            const kit = events.starterLoadout(hero, background, 'savage_lands');
            assert.deepEqual([...base.deck], [...starter.core, ...build.cards]);
            assert.equal(kit.deck.length, base.deck.length + (expanded ? 10 : supplied ? 4 : 0));
            assert.deepEqual([...base.gear], [...build.gear, 'ironrot_plate']);
            const armor = expanded ? ['ironrot_plate', 'ironrot_helm', 'ironrot_gauntlet', 'ironrot_legs']
                : hero === 'kano' ? [] : ['ironrot_plate'];
            assert.deepEqual([...kit.gear], [...build.gear, ...armor]);
            if (expanded) {
                assert.ok(kit.gear.includes('ironrot_legs'));
                assert.equal(kit.deck.slice(base.deck.length).filter(card => card.endsWith('_blue')).length, 3);
            }
            assert.ok([...kit.deck, ...kit.gear].every(id => content.cardNames[id]));
            assert.deepEqual(kit.inventory, kit.gear);
            const state = {...kit, hero, background, round: 0, campaign: 'savage_lands', act: 'savage_lands'};
            assert.equal(events.trailRecovery({...state, rations: undefined}, 1), 0);
            assert.equal(base.rations, undefined);
            assert.equal(events.trailRecovery(state, 1), supplied ? 4 : 0);
            assert.equal(events.trailRecovery(state, starter.startHealth - 1), supplied ? 1 : 0);
            assert.equal(events.trailRecovery(state, starter.startHealth + 1), 0);
            assert.equal(events.trailRecovery({...state, round: 1}, 1), 0);
            assert.equal(events.trailRecovery({...state, campaign: undefined}, 1), 0);
        }
    }
    for (const die of [0, .2, .4, .6, .8, .99]) {
        const offer = createEvents(content, () => die).openingOffer({...starter(), hero: 'kano', campaign: 'savage_lands'});
        assert.equal(offer.stock.length, 3);
        assert.ok(offer.stock.every(id => !['rogue601', 'rogue605', 'rogue611'].includes(id)));
    }
});

test('Merchants keep purchases across the hunt, cache and reload, with separate final stock', () => {
    const events = createEvents(content, () => 0);
    let run = {...starter(), act: 'savage_lands', campaign: 'savage_lands', round: 3, gold: 40, healPrice: 1};
    assert.equal(events.lastFire(run, 'rogue034').length, 0);
    assert.equal(events.merchantAt({...run, campaign: undefined}), undefined);
    assert.equal(events.merchantAt({...run, round: 5}), undefined);
    run.market = events.merchantMarket(run);
    const first = run.market;
    assert.equal(first.stock.length, 8);
    assert.equal(events.shopPrice(first, first.sale), Math.ceil(content.prices[first.sale] / 2));
    assert.throws(() => events.purchase({...run, gold: 0}, first.sale));
    run = events.purchase(run, first.sale);
    assert.equal(run.gold, 40 - events.shopPrice(first, first.sale));
    assert.throws(() => events.purchase(run, first.sale));
    run = events.rerollMarket(run);
    assert.ok(run.market.stock.every(id => !first.stock.slice(1).includes(id)));
    assert.equal(run.gold, 38 - events.shopPrice(first, first.sale));
    assert.equal(run.majesticChance, 1);
    assert.throws(() => events.rerollMarket({...run, gold: 1}));
    assert.equal(events.lastFire(run)[0].cost, 6);
    assert.match(events.lastFire(run)[0].description, /Limited to 4 uses per fight/);
    assert.doesNotMatch(events.powerText({...run, act: null}, 'rogue709'), /Limited/);
    run = events.buyAtFire(run, null, 'rogue709');
    assert.ok(run.powers.includes('rogue709'));
    assert.throws(() => events.buyAtFire(run, null, 'rogue709'));
    run = events.healAtMarket(run);
    assert.equal(run.health, 17);
    assert.equal(run.healPrice, 2);
    const saved = JSON.parse(JSON.stringify(events.leaveMarket(run)));
    assert.deepEqual(events.merchantMarket(saved), saved.savedMerchant);
    saved.round = 4;
    assert.deepEqual(events.regionalEvents.hunters_supply.choices(saved)[0][1]().market, saved.savedMerchant);
    saved.round = 6;
    saved.market = events.merchantMarket(saved);
    assert.equal(saved.market.merchant, 6);
    assert.equal(events.lastFire(saved).length, 3);
    const bought = events.buyAtFire({...saved, gold: 9}, null, 'rogue701');
    assert.equal(bought.gold, 6);
    assert.throws(() => events.buyAtFire(bought, null, 'rogue701'));
    assert.throws(() => events.buyAtFire({...bought, gold: 1}, null, 'rogue706'));
    const hunt = events.buyAtFire(bought, null, 'rogue706');
    assert.equal(hunt.gold, 4);
    const healed = events.buyAtFire(hunt, null, 'medic');
    assert.equal(healed.gold, 0);
    assert.equal(healed.health, 22);
    assert.equal(events.lastFire({...healed, gold: 99}).length, 0);
    assert.equal(events.buyAtFire({...saved, health: 98}, null, 'medic').health, 99);
    assert.equal(events.lastFire({...saved, market: null, campaign: undefined}, 'rogue040').length, 3);
});

test('Merchant assortment follows every starting build and reserves guaranteed powers', () => {
    const events = createEvents(content, () => .5);
    for (const [hero, starter] of Object.entries(content.heroes)) {
        for (const background of Object.keys(starter.backgrounds)) {
            const run = {hero, background, ...events.starterLoadout(hero, background, 'savage_lands'),
                act: 'savage_lands', campaign: 'savage_lands', round: 3, powers: ['rogue605'], majesticChance: 1};
            const shop = events.merchantMarket(run);
            assert.equal(shop.sale, null);
            assert.equal(new Set(shop.stock).size, 8, background);
            assert.ok(shop.stock.every(id => content.cardNames[id] && events.shopPrice(shop, id) > 0));
            assert.ok(shop.stock.every(id => !['rogue605','rogue709','rogue701','rogue706'].includes(id)));
            assert.equal(shop.stock.filter(id => content.gearSlots[id]).length, 2);
            assert.equal(shop.stock.filter(id => content.legacy.powers[id]).length, 1);
            const tag = content.legacy.backgroundTags[background];
            assert.ok(shop.stock.slice(0, 2).every(id => content.legacy.pools.Class.some(row => row[0] === id && row.includes(tag))));
        }
    }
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

test('Content Pack 1 is available by default without an environment override', () => {
    const released = JSON.parse(loadCatalog());
    assert.ok(released.heroes.kano && released.heroes.dash);
    assert.equal(released.world.regions.savage_lands.act.rounds.length, 7);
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
