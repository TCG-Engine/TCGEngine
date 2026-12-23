// node DevTools/FaB/sim-savage-lands.cjs [seed-count] [hero ...]
// FIRST_SEED sets the starting seed. CAUTIOUS=1 skips hunts and prefers the first available route.
// ALT_BACKGROUNDS=1 tests every background except the primary one for each selected hero.
// SKIP_WARD=1 prioritizes random stock and refreshes the first shop once if no useful item fits.
// FLANK=1 selects Collector and Veteran and can take the trapped pathway.
// BRANCHES>1 is a separate coverage diagnostic. Explore alternative shuffles from the
// same checkpoint after losses. Never include these conditional paths in clear rates.
const {spawn, execFileSync} = require('node:child_process');
const {readFileSync} = require('node:fs');
const {runInNewContext} = require('node:vm');
const content = JSON.parse(execFileSync('php', ['-r',
    "require 'FaBSim/GeneratedCode/GeneratedCardDictionaries.php'; require 'FaBSim/Roguelike/Content.php'; echo json_encode(FaBRoguelikeClientContent(), JSON_THROW_ON_ERROR);"],
    {env: {...process.env, FAB_ROGUELIKE_CONTENT_PACK_1: '1'}}));
const window = {};
runInNewContext(readFileSync('FaBSim/Roguelike/Events.js', 'utf8'), {window});
const backgrounds = {bravo: 'everfest_showman', fai: 'travelling_duo', lexi: 'roadside_bandit',
    kano: 'aether_apprentice', dash: 'metrix_racer', dorinthea: 'lowly_solanian', arakni: 'doctor'};
const act = content.world.regions.savage_lands.act;

function fight(input) {
    return new Promise((resolve, reject) => {
        const php = spawn('php', ['DevTools/FaB/test-savage-lands-matches.php', '--campaign-battle'], {windowsHide: true});
        let output = '';
        php.stdout.on('data', bytes => output += bytes);
        php.stderr.on('data', bytes => output += bytes);
        php.on('error', reject);
        php.on('close', code => {
            try {
                if (code) throw new Error(output);
                resolve(JSON.parse(output));
            } catch (err) { reject(new Error(input.opponent + ' ' + err.message + ' ' + output.slice(0, 150))); }
        });
        php.stdin.end(JSON.stringify(input));
    });
}

async function campaign(hero, seed, background) {
    let state = seed;
    const events = window.createFaBRoguelikeEvents(content, () =>
        (state = (Math.imul(state, 1664525) + 1013904223) >>> 0) / 4294967296);
    const starter = content.heroes[hero];
    let run = {hero, background, health: starter.startHealth, ...events.starterLoadout(hero, background, 'savage_lands'),
        powers: [], gold: 3, rerolls: 2, majesticChance: 1, act: 'savage_lands', campaign: 'savage_lands'};
    const branches = Number(process.env.BRANCHES || 1);
    const flank = process.env.FLANK === '1';
    run.healPrice = run.removePrice = 1;
    const log = {hero, background, seed, branches, flank, start: run.health, fights: [], purchases: [], shops: [], travel: [], rewards: []};
    const route = act.rounds.map(pool => Object.keys(pool).length === 3 ? events.pick(Object.keys(pool), 2) : Object.keys(pool));
    const hunts = events.pick(Object.keys(act.detours[3]), 2);
    const cautious = process.env.CAUTIOUS === '1';
    const priority = cautious ? ['rogue605', 'rogue603', 'rogue609', 'rogue602', 'rogue610']
        : ['rogue609', 'rogue605', 'rogue603', 'rogue602', 'rogue610'];
    let opening = events.openingOffer(run);
    while (run.rerolls && !priority.slice(0, cautious ? 2 : 3).some(id => opening.stock.includes(id))) {
        --run.rerolls;
        opening = events.openingOffer(run);
    }
    log.opening = priority.find(id => opening.stock.includes(id)) || opening.stock[0];
    run = events.take(run, log.opening);
    function travel(id, choice = 0) {
        const [, resolve, available] = events.regionalEvents[id].choices(run)[choice];
        if (available === false) throw new Error('Unavailable event ' + id);
        const {feedback, steps, market, ...changes} = resolve();
        run = {...run, ...changes};
        log.travel.push([id, run.health, run.gold]);
        if (market) shop(market);
    }

    function shop(market) {
        run.market = market;
        const visit = {round: run.round + 1, gold: run.gold, health: run.health, stock: market.stock,
            sale: market.sale, purchases: []};
        function buy(id, next) {
            const cost = run.gold - next.gold;
            if (cost <= 0 || next.gold < 0) throw new Error('Invalid shop charge');
            log.purchases.push([id, cost]);
            visit.purchases.push([id, cost]);
            run = next;
        }
        const final = run.round === 6;
        const fixed = id => {
            const item = events.lastFire(run).find(item => item.id === id);
            if (item && item.cost <= run.gold) buy(id, events.buyAtFire(run, null, id));
        };
        if (process.env.SKIP_WARD !== '1') fixed('rogue709');
        while (run.gold >= run.healPrice && run.health < starter.startHealth) buy('heal', events.healAtMarket(run));
        if (final) {
            fixed('medic');
            fixed('rogue701');
            fixed('rogue706');
        }
        function useful(card) {
            if (run.inventory.includes(card) || run.powers.includes(card) || !events.canCollect(run, card)) return false;
            const slot = content.gearSlots[card];
            return content.legacy.powers[card] || (['Head', 'Arms', 'Legs'].includes(slot)
                && !run.gear.some(id => content.gearSlots[id] === slot));
        }
        if ((final || (run.round === 3 && process.env.SKIP_WARD === '1')) && run.gold >= 6
            && !run.market.stock.some(id => useful(id) && events.shopPrice(run.market, id) <= run.gold)) {
            buy('reroll', events.rerollMarket(run));
            market = run.market;
            visit.refreshed = market.stock;
            visit.refreshedSale = market.sale;
        }
        for (const card of run.market.stock) {
            if (!useful(card) || events.shopPrice(run.market, card) > run.gold) continue;
            buy(card, events.purchase(run, card));
        }
        // The first two slots are class cards. Only buy a discounted one or spend leftover boss gold.
        const card = run.market.stock.find(id => market.stock.slice(0, 2).includes(id)
            && (final || id === run.market.sale) && events.shopPrice(run.market, id) <= run.gold);
        if (card) buy(card, events.purchase(run, card));
        visit.left = run.gold;
        visit.after = run.health;
        log.shops.push(visit);
        run = events.leaveMarket(run);
    }
    async function battle(opponent, enemy, final = false) {
        let losses = 0;
        for (let retry = 0; retry < branches + 2; ++retry) {
            const outcome = await fight({...run, opponent, seed: seed * 10000 + log.fights.length * 1000});
            log.fights.push([opponent, run.health, outcome.health, outcome.winner, outcome.turns]);
            if (outcome.winner === 5) continue;
            if (outcome.winner !== 1) {
                if (++losses < branches) continue;
                return false;
            }
            run.health = Math.max(1, Math.min(99, outcome.health));
            const recovery = events.trailRecovery(run, run.health, opponent);
            if (recovery) {
                run.health += recovery;
                log.travel.push(['rations', run.health, run.gold]);
            }
            if (!final) {
                run.gold += enemy.gold ?? 3;
                const card = enemy.reward || events.offer(run, {slots: events.rewardSlots}).stock[0];
                if (card) {
                    log.rewards.push(card);
                    run = events.take(run, card);
                }
            }
            return true;
        }
        throw new Error('Repeated draw against ' + opponent);
    }
    try {
        for (let round = 0; round < act.rounds.length; ++round) {
            run.round = round;
            const opponent = flank && [4, 5].includes(round) ? route[round][1] :
                cautious ? route[round][0] : route[round][(seed + round) % route[round].length];
            if (round === 0) travel('forward_camp');
            if (round === 3) travel('wintergold');
            if (round === 4) travel('hunters_supply');
            if (round === 6 && run.gold >= 2 && !(flank && run.gold < 5 && run.health > 3)) travel('boneyard_tribute');
            else if (round === 6 && flank && run.health > 3) travel('trapped_pathway', 1);
            if (events.merchantAt(run)) shop(events.merchantMarket(run));
            if (!cautious && round === 3 && seed % 4 === 0 && run.health >= 16) {
                const hunt = hunts[0];
                if (!await battle(hunt, act.detours[round][hunt])) break;
            }
            if (!await battle(opponent, act.rounds[round][opponent], round === 6)) break;
            if (round === 6) {
                if (branches === 1) log.cleared = true;
                else log.pathComplete = true;
            }
        }
    } catch (e) { log.error = e.message; process.exitCode = 1; }
    log.gold = run.gold;
    log.powers = run.powers;
    console.log(JSON.stringify(log));
}

const heroes = process.argv.length > 3 ? process.argv.slice(3) : Object.keys(content.heroes);
const jobs = [];
for (let i = 0; i < Number(process.argv[2] || 4); ++i) {
    for (const hero of heroes) {
        const builds = process.env.ALT_BACKGROUNDS === '1'
            ? Object.keys(content.heroes[hero].backgrounds).filter(id => id !== backgrounds[hero])
            : [backgrounds[hero]];
        for (const build of builds) jobs.push([hero, i + Number(process.env.FIRST_SEED || 1), build]);
    }
}
async function worker() {
    while (jobs.length) await campaign(...jobs.shift());
}
Promise.all(Array.from({length: 3}, worker)).catch(e => { console.error(e); process.exitCode = 1; });
