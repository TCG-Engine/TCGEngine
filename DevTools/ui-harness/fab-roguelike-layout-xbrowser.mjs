// Run from the repo root. ENGINES can select a comma-separated subset.
import assert from 'node:assert/strict';
import { execFileSync } from 'node:child_process';
import { mkdtempSync, unlinkSync, readdirSync, rmdirSync } from 'node:fs';
import { tmpdir } from 'node:os';
import { join, resolve } from 'node:path';
import { chromium, firefox, webkit } from 'playwright';

const root = process.cwd();
const sessionPath = mkdtempSync(join(tmpdir(), 'fab-roguelike-'));
let html;
try {
    html = execFileSync('php', ['-d', `session.save_path="${sessionPath}"`, '-r',
        "$_SERVER['DOCUMENT_ROOT'] = dirname(getcwd()); require 'SharedUI/Sites/FaBSim/Roguelike.php';"
    ], { encoding: 'utf8' });
} finally {
    for (const entry of readdirSync(sessionPath)) unlinkSync(join(sessionPath, entry));
    rmdirSync(sessionPath);
}

const engines = { chromium, firefox, webkit };
const origin = 'https://fab-roguelike.test';
const path = '/TCGEngine/SharedUI/Sites/FaBSim/Roguelike.php';
const powers = ['rogue604', 'rogue603', 'rogue707'];
const rewards = ['flying_kick_yellow', 'salt_the_wound_yellow', 'phoenix_flame_red', 'wounding_blow_red'];
const deckChoices = ['head_jab_blue', 'fyendals_fighting_spirit_red', 'brand_with_cinderclaw_red', 'rise_up_red'];
const marketStock = ['engulfing_flamewave_red', 'flex_claws_blue', 'breaking_point_red', 'hope_merchants_hood',
    'arcanite_skullcap', 'whisper_of_the_oracle_yellow', 'fyendals_fighting_spirit_blue', 'rogue603'];
const opponents = ['rogue027', 'rogue014', 'rogue020'];
const saveKey = 'FaBSim:roguelike:v1';
const run = {
    id: 'a'.repeat(32), hero: 'fai', background: 'travelling_duo', health: 20, gold: 20,
    round: 0, rerolls: 2, majesticChance: 1, deck: ['head_jab_red'], gear: [], inventory: [],
    powers: [], market: null, route: [opponents], travel: [{
        kind: 'cards', mode: 'add', stock: powers, mandatory: true, reroll: { slots: ['Power', 'Power', 'Power'] }
    }]
};

async function loadRun(page, state) {
    await page.goto(origin + path);
    await page.evaluate(({ saveKey, state }) => localStorage.setItem(saveKey, JSON.stringify(state)), { saveKey, state });
    await page.reload();
}

async function layoutErrors(cards) {
    return cards.evaluateAll(buttons => {
        const panel = document.querySelector('.fab-run .fab-panel').getBoundingClientRect();
        const fits = (inner, outer) => inner.left >= outer.left - 1 && inner.right <= outer.right + 1
            && inner.top >= outer.top - 1 && inner.bottom <= outer.bottom + 1;
        const errors = [];
        if (document.documentElement.scrollWidth > innerWidth) errors.push(`page width ${document.documentElement.scrollWidth}`);
        for (const button of buttons) {
            const bounds = button.getBoundingClientRect();
            if (!fits(bounds, panel)) errors.push(`button outside panel: ${button.textContent}`);
            for (const element of button.querySelectorAll('img, strong, small, .fab-run-card-price')) {
                const range = document.createRange();
                range.selectNodeContents(element);
                if (!fits(element.getBoundingClientRect(), bounds) || [...range.getClientRects()].some(rect => !fits(rect, bounds))) {
                    errors.push(`${element.tagName} outside its button: ${button.textContent}`);
                }
            }
        }
        return errors;
    });
}

for (const name of (process.env.ENGINES || 'chromium,firefox,webkit').split(',')) {
    const executablePath = name === 'chromium' ? process.env.CHROMIUM_EXECUTABLE : undefined;
    const browser = await engines[name].launch({ executablePath });
    try {
        const page = await browser.newPage();
        const routeRequest = async route => {
            const url = new URL(route.request().url());
            if (url.origin !== origin) return route.abort();
            if (url.pathname === path) return route.fulfill({ contentType: 'text/html', body: html });
            if (url.pathname.endsWith('/Roguelike/api.php')) {
                const request = route.request().postDataJSON();
                return route.fulfill({ json: request.action === 'status'
                    ? { winner: request.gameName === '998' ? 0 : 1, health: 14 } : { gameName: '123', authKey: 'test' } });
            }
            if (url.pathname === '/TCGEngine/NextTurn.php') return route.fulfill({ body: 'Match ready' });
            try {
                await route.fulfill({ path: resolve(root, url.pathname.slice('/TCGEngine/'.length)) });
            } catch (error) {
                if (error.code !== 'ENOENT') throw error;
                await route.fulfill({ status: 404 });
            }
        };
        await page.route('**/*', routeRequest);
        for (const width of [1280, 768, 390, 320]) {
            await page.setViewportSize({ width, height: 850 });
            for (const market of [false, true]) {
                await loadRun(page, market ? { ...run, round: 3, health: 6, healPrice: 1, removePrice: 1,
                    travel: [], market: { id: 8, stock: marketStock } } : run);
                const cards = page.locator('.fab-run-image-choice');
                await cards.last().waitFor();
                await cards.locator('img').evaluateAll(images => Promise.all(images.map(image => image.decode())));
                assert.equal(await cards.count(), market ? 8 : 3);
                await cards.first().hover();
                assert.equal(await cards.first().evaluate(button => getComputedStyle(button).transform), 'none');
                assert.deepEqual(await layoutErrors(cards), [], `${name} at ${width}px (${market ? 'market' : 'reward'})`);
                if (market) {
                    assert.deepEqual(await cards.locator('.fab-run-card-price').allTextContents(),
                        ['4 gold', '4 gold', '2 gold', '4 gold', '12 gold', '2 gold', '2 gold', '6 gold']);
                    const widths = await cards.evaluateAll(items => items.map(item => item.getBoundingClientRect().width));
                    assert.ok(Math.max(...widths) - Math.min(...widths) <= 1);
                    const services = page.locator('.fab-run-actions > button');
                    assert.equal(await services.count(), 3);
                    assert.deepEqual(await layoutErrors(services), [], `${name} market services at ${width}px`);
                    if (process.env.SHOTS_DIR && [1280, 390].includes(width)) {
                        await page.locator('.fab-run').screenshot({ path: join(process.env.SHOTS_DIR, `fab-market-${name}-${width}.png`) });
                    }
                    await page.getByRole('button', { name: 'Engulfing Flamewave · Red 4 gold', exact: true }).press('Enter');
                    assert.equal(await cards.count(), 7);
                    const purchased = await page.evaluate(key => JSON.parse(localStorage.getItem(key)), saveKey);
                    assert.equal(purchased.deck.at(-1), marketStock[0]);
                    assert.equal(purchased.gold, 16);

                    await page.locator('.fab-run-actions').getByRole('button', { name: /Remove a card/ }).click();
                    await page.getByText('Choose a card to remove for 1 gold.', { exact: true }).waitFor();
                    assert.equal(await cards.count(), 2);
                    await cards.locator('img').evaluateAll(images => Promise.all(images.map(image => image.decode())));
                    await page.getByRole('button', { name: 'Head Jab · Red', exact: true }).click();
                    const removed = await page.evaluate(key => JSON.parse(localStorage.getItem(key)), saveKey);
                    assert.deepEqual(removed.deck, [marketStock[0]]);
                    assert.equal(removed.gold, 15);
                    assert.equal(removed.market.removing, false);
                } else {
                    assert.equal(await page.locator('.fab-run-actions').getByRole('button', { name: 'Reroll (2 left)' }).count(), 1);
                    await cards.first().click();
                    assert.equal(await page.evaluate(key => JSON.parse(localStorage.getItem(key)).powers[0], saveKey), powers[0]);
                }
            }

            const rewardState = { ...run, travel: [], rewardFrame: { mode: 'add', stock: rewards,
                reroll: { slots: ['Class', 'Class', 'Talent', 'Generic'] } } };
            await loadRun(page, rewardState);
            const rewardCards = page.locator('.fab-run-image-choice');
            const firstReward = rewardCards.getByRole('img', { name: 'Flying Kick · Yellow', exact: true });
            const flyingKick = page.getByRole('button', { name: 'Flying Kick · Yellow', exact: true });
            await firstReward.waitFor();
            assert.equal(await rewardCards.count(), 4);
            assert.deepEqual(await rewardCards.allTextContents(), ['', '', '', '']);
            await rewardCards.locator('img').evaluateAll(images => Promise.all(images.map(image => image.decode())));
            await firstReward.hover();
            if (width === 1280) {
                const preview = page.locator('#cardDetail img');
                await preview.waitFor();
                const [card, enlarged] = await Promise.all([firstReward.boundingBox(), preview.boundingBox()]);
                assert.ok(enlarged.width > card.width * 2);
                assert.ok(enlarged.x > card.x + card.width);
                assert.ok(enlarged.y >= 0 && enlarged.y + enlarged.height <= 850);
                assert.match(await preview.getAttribute('src'), /WebpImages\/flying_kick_yellow\.webp$/);
                await page.mouse.move(0, 0);
                await preview.waitFor({state: 'hidden'});
                await page.locator('.fab-run-back').focus();
                await page.keyboard.press('Tab');
                await preview.waitFor();
                await page.keyboard.press('Escape');
                await preview.waitFor({state: 'hidden'});
                assert.deepEqual(await page.evaluate(key => JSON.parse(localStorage.getItem(key)).deck, saveKey), run.deck);
            }
            assert.equal(await flyingKick.evaluate(button => getComputedStyle(button).backgroundColor), 'rgba(0, 0, 0, 0)');
            assert.deepEqual(await layoutErrors(rewardCards), [], `${name} card rewards at ${width}px`);
            const actions = page.locator('.fab-run-actions');
            const skip = actions.getByRole('button', { name: 'Skip', exact: true });
            const reroll = actions.getByRole('button', { name: 'Reroll (2 left)', exact: true });
            assert.equal(await skip.count(), 1);
            assert.equal(await reroll.count(), 1);
            if (process.env.SHOTS_DIR && [1280, 390].includes(width)) {
                await page.locator('.fab-run').screenshot({ path: join(process.env.SHOTS_DIR, `fab-roguelike-${name}-${width}.png`) });
            }
            await flyingKick.press('Enter');
            assert.equal(await page.evaluate(key => JSON.parse(localStorage.getItem(key)).deck.at(-1), saveKey), rewards[0]);

            if (width === 1280) {
                await page.route('**/WebpImages/flying_kick_yellow.webp', route => route.abort());
                await loadRun(page, rewardState);
                await page.locator('.fab-run-card-choices').getByText('Flying Kick · Yellow', { exact: true }).waitFor();
                await page.unroute('**/WebpImages/flying_kick_yellow.webp');
                await reroll.click();
                assert.equal(await actions.getByRole('button', { name: 'Reroll (1 left)', exact: true }).count(), 1);
                await skip.click();
                assert.deepEqual(await page.evaluate(key => JSON.parse(localStorage.getItem(key)).deck, saveKey), run.deck);
            }

            await loadRun(page, { ...run, travel: [] });
            const routes = page.locator('.fab-run-route');
            const ferry = routes.first();
            await ferry.waitFor();
            assert.equal(await routes.count(), opponents.length);
            const portraits = routes.locator('img');
            assert.equal(await portraits.count(), opponents.length);
            await portraits.evaluateAll(images => Promise.all(images.map(image => image.decode())));
            const portrait = ferry.locator('img');
            const beforeHover = await portrait.boundingBox();
            await portrait.hover();
            assert.deepEqual(await portrait.boundingBox(), beforeHover);
            assert.doesNotMatch(await ferry.evaluate(button => getComputedStyle(button).backgroundImage), /url\(/);
            const copy = await ferry.locator('.fab-run-button-copy').boundingBox();
            assert.ok(copy.x + copy.width <= beforeHover.x);
            assert.deepEqual(await layoutErrors(routes), [], `${name} encounter hover at ${width}px`);
            if (process.env.SHOTS_DIR && [1280, 390].includes(width)) {
                await page.locator('.fab-run').screenshot({ path: join(process.env.SHOTS_DIR, `fab-encounter-${name}-${width}.png`) });
            }

            const back = page.locator('.fab-run-back');
            await back.hover();
            await back.focus();
            await page.keyboard.press('Tab');
            assert.ok(await ferry.evaluate(button => button.matches(':focus-visible') && getComputedStyle(button).outlineStyle === 'solid'));
            assert.deepEqual(await layoutErrors(routes), [], `${name} encounter focus at ${width}px`);
            await page.keyboard.press('Enter');
            const introduction = page.getByText(/Partway across the lake, your ferry gets boarded by a feisty pirate/);
            await introduction.waitFor();
            if (width === 1280) {
                await page.getByRole('button', { name: 'Back', exact: true }).click();
                await ferry.click();
                await page.reload();
                await introduction.waitFor();
            }
            const start = page.waitForRequest(request => new URL(request.url()).pathname.endsWith('/Roguelike/api.php'));
            await page.getByRole('button', { name: 'Play Encounter', exact: true }).press('Enter');
            assert.equal((await start).postDataJSON().opponent, opponents[0]);
            await page.waitForURL('**/NextTurn.php?*');
            await page.goto(origin + path);
            const victory = page.getByText('You made sure the ferry made it to the other side safely, and defeated the pirate.', { exact: true });
            await victory.waitFor();
            await reroll.click();
            await page.reload();
            await victory.waitFor();
            await skip.click();
            await victory.waitFor({ state: 'detached' });

            await loadRun(page, null);
            const setupCards = page.locator('.fab-run-image-choice');
            const chooseHero = page.getByRole('heading', { name: 'Choose a hero' });
            const chooseBounty = page.getByRole('heading', { name: 'Choose a bounty' });
            const chooseBackground = page.getByRole('heading', { name: 'Choose a background to begin' });
            const chooseFai = page.getByRole('button', { name: 'Fai', exact: true });
            const chooseIra = page.getByRole('button', { name: 'The bounty for Ira', exact: true });
            const chooseBack = page.getByRole('button', { name: 'Back', exact: true });
            await page.getByText(/Blackjack's Tavern is a lively space/).waitFor();
            assert.equal(await setupCards.count(), 5);
            await setupCards.locator('img').evaluateAll(images => Promise.all(images.map(image => image.decode())));
            assert.deepEqual(await layoutErrors(setupCards), [], `${name} hero choices at ${width}px`);
            await chooseFai.press('Enter');
            assert.ok(await chooseBounty.evaluate(heading => heading === document.activeElement));
            assert.equal(await chooseHero.count(), 0);
            assert.equal(await setupCards.count(), 1);
            await setupCards.locator('img').evaluateAll(images => Promise.all(images.map(image => image.decode())));
            assert.deepEqual(await layoutErrors(setupCards), [], `${name} bounty choice at ${width}px`);
            if (process.env.SHOTS_DIR && [1280, 390].includes(width)) {
                await page.locator('.fab-run').screenshot({ path: join(process.env.SHOTS_DIR, `fab-setup-${name}-${width}.png`) });
            }
            await chooseIra.click();
            assert.ok(await chooseBackground.evaluate(heading => heading === document.activeElement));
            assert.equal(await chooseBounty.count(), 0);
            const backgrounds = page.locator('.fab-run-backgrounds > button');
            assert.equal(await backgrounds.count(), 3);
            const duo = page.getByRole('button', { name: 'The Travelling Duo', exact: true });
            assert.equal(await duo.getByText('2× Harmonized Kodachi', { exact: false }).count(), 1);
            assert.equal(await duo.getByText('Lava Burst · Red', { exact: false }).count(), 1);
            assert.equal(await backgrounds.getByText('Cards added to your deck', { exact: true }).count(), 3);
            await backgrounds.locator('img').evaluateAll(images => Promise.all(images.map(image => image.decode())));
            assert.deepEqual(await layoutErrors(backgrounds), [], `${name} background choices at ${width}px`);
            if (process.env.SHOTS_DIR && [1280, 390].includes(width)) {
                await page.locator('.fab-run').screenshot({ path: join(process.env.SHOTS_DIR, `fab-backgrounds-${name}-${width}.png`) });
            }
            if (width === 1280) {
                await chooseBack.click();
                await chooseBack.click();
                await chooseHero.waitFor();
                await chooseFai.click();
                await chooseIra.click();
            }
            await duo.press('Enter');
            await page.getByText(/The man smiles and hands you your reward/).waitFor();
            const newRun = await page.evaluate(key => JSON.parse(localStorage.getItem(key)), saveKey);
            assert.equal(newRun.hero, 'fai');
            assert.equal(newRun.health, 20);
            assert.equal(newRun.background, 'travelling_duo');
            assert.equal(newRun.archiveFight, null);
            assert.equal(await setupCards.count(), 3);

            const [targetCard, ...otherCards] = deckChoices;
            const startingDeck = [...deckChoices, targetCard];
            for (const [mode, expected] of [
                ['copy', [...startingDeck, targetCard]], ['duplicate', [...startingDeck, targetCard, targetCard]],
                ['remove', [...otherCards, targetCard]], ['removeAll', otherCards]
            ]) {
                const mandatory = mode === 'removeAll';
                await loadRun(page, { ...run, deck: startingDeck, travel: [{ kind: 'cards', mode, stock: deckChoices, mandatory }] });
                const options = page.locator('.fab-run-image-choice');
                assert.deepEqual(await options.allTextContents(), ['', '', '', '']);
                await options.locator('img').evaluateAll(images => Promise.all(images.map(image => image.decode())));
                assert.deepEqual(await layoutErrors(options), [], `${name} ${mode} choices at ${width}px`);
                assert.equal(await skip.count(), mandatory ? 0 : 1);
                await page.getByRole('button', { name: 'Head Jab · Blue', exact: true }).press('Enter');
                const deck = await page.evaluate(key => JSON.parse(localStorage.getItem(key)).deck, saveKey);
                assert.deepEqual(deck, expected);
            }
        }

        const touchPage = await browser.newPage({hasTouch: true, viewport: {width: 390, height: 700}});
        await touchPage.route('**/*', routeRequest);
        await loadRun(touchPage, run);
        const touchCard = touchPage.locator('.fab-run-image-choice img').first();
        const touchPreview = touchPage.locator('#cardDetail img');
        await touchCard.evaluate(image => {
            const {x, y} = image.getBoundingClientRect();
            const press = new Event('touchstart', {bubbles: true, cancelable: true});
            Object.defineProperty(press, 'changedTouches', {value: [{clientX: x + 10, clientY: y + 10}]});
            image.dispatchEvent(press);
        });
        await touchPreview.waitFor();
        await touchCard.evaluate(image => {
            image.dispatchEvent(new Event('touchend', {bubbles: true, cancelable: true}));
            image.closest('button').click();
        });
        const enlarged = await touchPreview.boundingBox();
        assert.ok(enlarged.x > 0 && enlarged.x + enlarged.width <= 390);
        assert.ok(enlarged.y > 0 && enlarged.y + enlarged.height <= 700);
        assert.deepEqual(await touchPage.evaluate(key => JSON.parse(localStorage.getItem(key)).powers, saveKey), []);
        await touchPage.getByRole('button', {name: 'Close card preview'}).tap();
        await touchPreview.waitFor({state: 'hidden'});
        await touchCard.tap();
        assert.equal(await touchPage.evaluate(key => JSON.parse(localStorage.getItem(key)).powers[0], saveKey), powers[0]);
        await touchPage.close();

        await loadRun(page, null);
        await page.getByRole('button', { name: 'Arakni', exact: true }).click();
        await page.getByRole('button', { name: 'The bounty for Ira', exact: true }).click();
        const weapons = page.locator('.fab-run-backgrounds img');
        assert.deepEqual(await weapons.evaluateAll(images => images.map(image => image.src.split('/').at(-1))),
            ['scale_peeler.webp', 'nerve_scalpel.webp', 'orbitoclast.webp']);
        await page.getByRole('button', { name: 'The Doctor', exact: true }).click();
        const arakniRun = await page.evaluate(key => JSON.parse(localStorage.getItem(key)), saveKey);
        assert.equal(arakniRun.archiveFight, null);
        assert.equal(arakniRun.health, 19);
        assert.deepEqual(arakniRun.gear, ['spiders_bite', 'nerve_scalpel', 'ironrot_plate']);
        await page.locator('.fab-run-image-choice').first().click();
        await page.locator('.fab-run-route').first().click();
        const arakniEncounter = page.waitForRequest(request => request.url().endsWith('/Roguelike/api.php'));
        await page.getByRole('button', { name: 'Play Encounter', exact: true }).click();
        assert.equal((await arakniEncounter).postDataJSON().health, 19);
        await page.waitForURL('**/NextTurn.php?*');

        await loadRun(page, { ...arakniRun, health: 18, travel: [], market: { id: 8, stock: [] } });
        await page.getByRole('button', { name: 'Visit the healer 1 gold · Recover 1 health', exact: true }).click();
        assert.equal(await page.evaluate(key => JSON.parse(localStorage.getItem(key)).health, saveKey), 19);
        assert.equal(await page.getByRole('button', { name: /Visit the healer/ }).count(), 0);

        await loadRun(page, { ...run, archiveFight: 'rogue001', travel: [] });
        await page.getByRole('button', { name: /Fight Woottonhog/ }).click();
        await page.getByText("You're attacked by a Woottonhog.", { exact: true }).waitFor();

        await loadRun(page, { ...run, round: 3, travel: [{ kind: 'cave' }] });
        await page.getByRole('button', { name: /Explore the cave/ }).click();
        await page.getByText(/As you enter the cave, you find a great beast/).waitFor();
        await loadRun(page, { ...run, round: 6, travel: [], battle: { opponent: 'rogue008' } });
        await page.getByText('You defeated Ira.', { exact: true }).waitFor();

        await loadRun(page, { ...run, health: 12, travel: [],
            battle: { gameName: '998', authKey: 'old', opponent: opponents[0] } });
        await page.getByText('Restart encounter', { exact: true }).click();
        const restartRequest = page.waitForRequest(request => request.url().endsWith('/Roguelike/api.php')
            && request.postDataJSON()?.action === 'start');
        await page.getByRole('button', {name: 'Start fight over'}).click();
        const setup = (await restartRequest).postDataJSON();
        assert.equal(setup.opponent, opponents[0]);
        assert.equal(setup.health, 12);
        assert.deepEqual(setup.deck, run.deck);
        await page.waitForURL('**/NextTurn.php?*');
        const restarted = await page.evaluate(key => JSON.parse(localStorage.getItem(key)), saveKey);
        assert.equal(restarted.battle.gameName, '123');
        assert.equal(restarted.round, 0);
        console.log(`${name}: hover, keyboard and touch previews passed, along with campaign layout and choices`);
    } finally {
        await browser.close();
    }
}
